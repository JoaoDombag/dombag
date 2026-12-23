<?php
declare(strict_types=1);

// ══════════════════════════════════════════════════════════════════════════════
//  DOMBAG — Indicadores Comerciais: consultas (MySQL, tabelas da importação)
//
//  $f (filtro) = [
//    'ini', 'fim'  período Y-m-d
//    'hoje'        data de referência dos "parados" (Y-m-d)
//    'emp'         empresa ou null
//    're'          int[] representantes, ou null = todos (só diretoria)
//    'funil'       funil ou null (não se aplica a pedidos)
//  ]
//  Quem chama monta 're' pelo perfil: o vendedor recebe só os próprios códigos
//  (lista vazia = não vê nada), nunca null.
//
//  Regras (shared/ind_regras.php):
//    Novos negócios ......... DATA_INICIO no período
//    Abertos ................ situação aberto hoje (período não se aplica)
//    Taxa de ganho .......... ganhos / (ganhos + perdidos) com DATA_FIM no período
//    Ciclo .................. DATA_FIM − DATA_INICIO dos ganhos com DATA_FIM no período
//    Parados ................ abertos sem interação há 7, 15, 30 ou 60 dias
//    Sem cliente ............ última interação no período e sem cliente
//    Orçado ................. pedidos com status 29 pela emissão
//    Faturado ............... pedidos com status 14 pela emissão; devolução negativa
//  Orçado e faturado nunca são somados.
// ══════════════════════════════════════════════════════════════════════════════

require_once __DIR__ . '/ind_regras.php';

/** Condições comuns de negócio: empresa, vendedor e funil. */
function indWhereNeg(array $f, string $a = 'N'): array
{
    $w = [];
    $p = [];
    if (!empty($f['emp'])) {
        $w[] = "$a.EMP_CODIGO = ?";
        $p[] = (int) $f['emp'];
    }
    if ($f['re'] !== null) {
        if (!$f['re']) {
            $w[] = '1 = 0';
        } else {
            $w[] = "$a.RE_CODIGO IN (" . implode(',', array_map('intval', $f['re'])) . ')';
        }
    }
    if (!empty($f['funil'])) {
        $w[] = "$a.FUNIL_ID = ?";
        $p[] = (int) $f['funil'];
    }
    return [$w ? ' AND ' . implode(' AND ', $w) : '', $p];
}

/** Condições comuns de pedido: empresa e vendedor. */
function indWherePed(array $f, string $a = 'P'): array
{
    $w = [];
    $p = [];
    if (!empty($f['emp'])) {
        $w[] = "$a.EMP_CODIGO = ?";
        $p[] = (int) $f['emp'];
    }
    if ($f['re'] !== null) {
        $w[] = $f['re'] ? "$a.RE_CODIGO IN (" . implode(',', array_map('intval', $f['re'])) . ')' : '1 = 0';
    }
    return [$w ? ' AND ' . implode(' AND ', $w) : '', $p];
}

function indQ(PDO $pdo, string $sql, array $p = []): array
{
    $st = $pdo->prepare($sql);
    $st->execute($p);
    return array_map(fn($l) => array_change_key_case($l, CASE_LOWER), $st->fetchAll(PDO::FETCH_ASSOC));
}

/** Data de hoje − N dias. */
function indMenosDias(string $hoje, int $n): string
{
    return (new DateTimeImmutable($hoje))->modify("-{$n} days")->format('Y-m-d');
}

/** Cartões da Fase 1. */
function indCartoes(PDO $pdo, array $f): array
{
    [$w, $p] = indWhereNeg($f);

    $novos = (int) indQ($pdo, "SELECT COUNT(*) AS n FROM CRM_NEGOCIOS N WHERE N.DATA_INICIO BETWEEN ? AND ?$w",
        array_merge([$f['ini'], $f['fim']], $p))[0]['n'];
    $abertos = (int) indQ($pdo, "SELECT COUNT(*) AS n FROM CRM_NEGOCIOS N WHERE N.SITUACAO = 'aberto'$w", $p)[0]['n'];

    $enc = indQ($pdo, "SELECT N.SITUACAO AS sit, N.DATA_INICIO AS ini, N.DATA_FIM AS fim FROM CRM_NEGOCIOS N
                        WHERE N.SITUACAO IN ('ganho', 'perdido') AND N.DATA_FIM BETWEEN ? AND ?$w",
        array_merge([$f['ini'], $f['fim']], $p));
    $ganhos = $perdidos = 0;
    $ciclos = [];
    foreach ($enc as $l) {
        if ($l['sit'] === 'ganho') {
            $ganhos++;
            $d = indDiasEntre($l['ini'], $l['fim']);
            if ($d !== null) {
                $ciclos[] = $d;
            }
        } else {
            $perdidos++;
        }
    }

    $par = indParados($pdo, $f);
    return [
        'novos' => $novos,
        'abertos' => $abertos,
        'ganhos' => $ganhos,
        'perdidos' => $perdidos,
        'taxa' => indTaxaGanho($ganhos, $perdidos),
        'ciclo_media' => indMedia($ciclos),
        'ciclo_mediana' => indMediana($ciclos),
        'ciclo_n' => count($ciclos),
        'parados' => $par,
    ];
}

/** Abertos sem interação por faixa: [7 => n, 15 => n, 30 => n, 60 => n, 'total' => n]. */
function indParados(PDO $pdo, array $f): array
{
    [$w, $p] = indWhereNeg($f);
    $l = indQ($pdo, "SELECT DATEDIFF(?, N.ULTIMA_INTERACAO) AS dias FROM CRM_NEGOCIOS N
                      WHERE N.SITUACAO = 'aberto' AND N.ULTIMA_INTERACAO <= ?$w",
        array_merge([$f['hoje'], indMenosDias($f['hoje'], 7)], $p));
    $out = [7 => 0, 15 => 0, 30 => 0, 60 => 0, 'total' => 0];
    foreach ($l as $x) {
        $fx = indFaixaParado((int) $x['dias']);
        if ($fx !== null) {
            $out[$fx]++;
            $out['total']++;
        }
    }
    return $out;
}

/** Negócios abertos por funil e etapa (retrato de hoje). */
function indFunilEtapas(PDO $pdo, array $f): array
{
    [$w, $p] = indWhereNeg($f);
    return indQ($pdo, "SELECT COALESCE(N.FUNIL_ID, 0) AS funil_id, MAX(N.FUNIL) AS funil, COALESCE(N.EPP_CODIGO, 0) AS epp, N.ETAPA AS etapa,
                              MAX(N.ETAPA_TIPO) AS tipo, COUNT(*) AS n
                         FROM CRM_NEGOCIOS N
                        WHERE N.SITUACAO = 'aberto'$w
                        GROUP BY COALESCE(N.FUNIL_ID, 0), COALESCE(N.EPP_CODIGO, 0), N.ETAPA
                        ORDER BY funil_id, N.ETAPA", $p);
}

/** Novos negócios por mês: 12 meses terminando no mês de $f['fim']. */
function indNovosPorMes(PDO $pdo, array $f): array
{
    [$w, $p] = indWhereNeg($f);
    $ult = (new DateTimeImmutable($f['fim']))->modify('first day of this month');
    $pri = $ult->modify('-11 months');
    $l = indQ($pdo, "SELECT DATE_FORMAT(N.DATA_INICIO, '%Y-%m') AS mes, COUNT(*) AS n FROM CRM_NEGOCIOS N
                      WHERE N.DATA_INICIO BETWEEN ? AND ?$w GROUP BY 1",
        array_merge([$pri->format('Y-m-d'), $ult->modify('last day of this month')->format('Y-m-d')], $p));
    $map = array_column($l, 'n', 'mes');
    $nomes = ['jan', 'fev', 'mar', 'abr', 'mai', 'jun', 'jul', 'ago', 'set', 'out', 'nov', 'dez'];
    $out = [];
    for ($m = $pri; $m <= $ult; $m = $m->modify('+1 month')) {
        $out[] = ['mes' => $m->format('Y-m'), 'rotulo' => $nomes[(int) $m->format('n') - 1] . '/' . $m->format('y'), 'n' => (int) ($map[$m->format('Y-m')] ?? 0)];
    }
    return $out;
}

/** Nomes dos vendedores: [re_codigo => nome]. */
function indNomesVendedores(PDO $pdo): array
{
    $out = [];
    foreach (indQ($pdo, 'SELECT RE_CODIGO AS re, NOME AS nome FROM COM_VENDEDORES') as $l) {
        $out[(int) $l['re']] = indNomeProprio((string) $l['nome']);
    }
    return $out;
}

function indNomeProprio(string $s): string
{
    return mb_convert_case(mb_strtolower(trim($s)), MB_CASE_TITLE);
}

/**
 * Ranking de vendedores: negócios (novos, ganhos, perdidos, taxa, ciclo médio)
 * e pedidos (orçado e faturado, separados). Chave 0 = sem representante vinculado.
 */
function indRanking(PDO $pdo, array $f): array
{
    $nomes = indNomesVendedores($pdo);
    $r = [];
    $linha = function (int $re) use (&$r, $nomes) {
        if (!isset($r[$re])) {
            $r[$re] = ['re' => $re, 'nome' => $re ? ($nomes[$re] ?? 'Representante ' . $re) : 'Sem representante vinculado',
                       'novos' => 0, 'ganhos' => 0, 'perdidos' => 0, 'ciclos' => [],
                       'orc_qtd' => 0, 'orc_valor' => 0.0, 'fat_qtd' => 0, 'fat_valor' => 0.0];
        }
    };

    [$w, $p] = indWhereNeg($f);
    foreach (indQ($pdo, "SELECT COALESCE(N.RE_CODIGO, 0) AS re, COUNT(*) AS n FROM CRM_NEGOCIOS N
                          WHERE N.DATA_INICIO BETWEEN ? AND ?$w GROUP BY 1", array_merge([$f['ini'], $f['fim']], $p)) as $l) {
        $linha((int) $l['re']);
        $r[(int) $l['re']]['novos'] = (int) $l['n'];
    }
    foreach (indQ($pdo, "SELECT COALESCE(N.RE_CODIGO, 0) AS re, N.SITUACAO AS sit, N.DATA_INICIO AS ini, N.DATA_FIM AS fim
                           FROM CRM_NEGOCIOS N
                          WHERE N.SITUACAO IN ('ganho', 'perdido') AND N.DATA_FIM BETWEEN ? AND ?$w",
        array_merge([$f['ini'], $f['fim']], $p)) as $l) {
        $re = (int) $l['re'];
        $linha($re);
        if ($l['sit'] === 'ganho') {
            $r[$re]['ganhos']++;
            $d = indDiasEntre($l['ini'], $l['fim']);
            if ($d !== null) {
                $r[$re]['ciclos'][] = $d;
            }
        } else {
            $r[$re]['perdidos']++;
        }
    }

    [$wp, $pp] = indWherePed($f);
    foreach (indQ($pdo, "SELECT COALESCE(P.RE_CODIGO, 0) AS re, P.STATUS AS st, COUNT(*) AS n,
                                SUM(CASE WHEN P.OPERACAO = 'D' THEN -ABS(P.VALOR) ELSE P.VALOR END) AS v
                           FROM COM_PEDIDOS P
                          WHERE P.STATUS IN (?, ?) AND P.EMISSAO BETWEEN ? AND ?$wp
                          GROUP BY 1, 2", array_merge([IND_STATUS_ORCAMENTO, IND_STATUS_FATURADO, $f['ini'], $f['fim']], $pp)) as $l) {
        $re = (int) $l['re'];
        $linha($re);
        $k = (int) $l['st'] === IND_STATUS_FATURADO ? 'fat' : 'orc';
        $r[$re][$k . '_qtd'] = (int) $l['n'];
        $r[$re][$k . '_valor'] = round((float) $l['v'], 2);
    }

    foreach ($r as &$x) {
        $x['taxa'] = indTaxaGanho($x['ganhos'], $x['perdidos']);
        $x['ciclo_media'] = indMedia($x['ciclos']);
        $x['ciclo_mediana'] = indMediana($x['ciclos']);
        unset($x['ciclos']);
    }
    unset($x);
    usort($r, fn($a, $b) => [$b['fat_valor'], $b['ganhos'], $b['novos']] <=> [$a['fat_valor'], $a['ganhos'], $a['novos']]);
    return $r;
}

/** Totais de pedidos no período: orçado e faturado, separados. */
function indTotaisPedidos(PDO $pdo, array $f): array
{
    [$wp, $pp] = indWherePed($f);
    $out = ['orc_qtd' => 0, 'orc_valor' => 0.0, 'fat_qtd' => 0, 'fat_valor' => 0.0];
    foreach (indQ($pdo, "SELECT P.STATUS AS st, COUNT(*) AS n, SUM(CASE WHEN P.OPERACAO = 'D' THEN -ABS(P.VALOR) ELSE P.VALOR END) AS v
                           FROM COM_PEDIDOS P WHERE P.STATUS IN (?, ?) AND P.EMISSAO BETWEEN ? AND ?$wp GROUP BY 1",
        array_merge([IND_STATUS_ORCAMENTO, IND_STATUS_FATURADO, $f['ini'], $f['fim']], $pp)) as $l) {
        $k = (int) $l['st'] === IND_STATUS_FATURADO ? 'fat' : 'orc';
        $out[$k . '_qtd'] = (int) $l['n'];
        $out[$k . '_valor'] = round((float) $l['v'], 2);
    }
    return $out;
}

/** Pendências: contagens. */
function indContarPendencias(PDO $pdo, array $f): array
{
    [$w, $p] = indWhereNeg($f);
    $l = indQ($pdo, "SELECT
            SUM(N.SITUACAO = 'aberto' AND N.ETAPA_TIPO = 'G') AS ganho_aberto,
            SUM(N.SITUACAO = 'aberto' AND N.ETAPA_TIPO = 'P') AS perdido_aberto,
            SUM(N.SITUACAO = 'encerrado_sem_resultado' AND N.DATA_FIM BETWEEN ? AND ?) AS sem_resultado,
            SUM(N.CLI_CODIGO IS NULL AND N.ULTIMA_INTERACAO BETWEEN ? AND ?) AS sem_cliente,
            SUM(N.ULTIMA_INTERACAO BETWEEN ? AND ?) AS interacao_periodo
          FROM CRM_NEGOCIOS N WHERE 1 = 1$w",
        array_merge([$f['ini'], $f['fim'], $f['ini'], $f['fim'], $f['ini'], $f['fim']], $p))[0];
    return array_map('intval', $l) + ['parados' => indParados($pdo, $f)['total']];
}

/** Opções dos filtros: empresas e funis que existem nos dados. */
function indOpcoesFiltro(PDO $pdo): array
{
    return [
        'empresas' => indQ($pdo, 'SELECT EMP_CODIGO AS id, NOME AS nome FROM COM_EMPRESAS ORDER BY EMP_CODIGO'),
        'funis' => indQ($pdo, "SELECT FUNIL_ID AS id, MAX(FUNIL) AS nome FROM CRM_NEGOCIOS WHERE FUNIL_ID IS NOT NULL GROUP BY FUNIL_ID ORDER BY FUNIL_ID"),
    ];
}

// ── Registros que formam cada número ──────────────────────────────────────────

const IND_COLS_NEGOCIO = [
    'ppc' => 'Negócio', 'cliente' => 'Cliente', 'contato' => 'Contato', 'vendedor' => 'Vendedor', 'funil' => 'Funil',
    'etapa' => 'Etapa', 'situacao' => 'Situação', 'inicio' => 'Início', 'encerramento' => 'Encerramento',
    'interacao' => 'Última interação', 'dias' => 'Dias sem interação', 'ciclo' => 'Ciclo (dias)',
];
const IND_COLS_PEDIDO = [
    'empresa' => 'Empresa', 'pedido' => 'Pedido', 'emissao' => 'Emissão', 'cliente' => 'Cliente',
    'vendedor' => 'Vendedor', 'status' => 'Status', 'valor' => 'Valor (R$)',
];

/**
 * Lista do número clicado. $chave (validada aqui):
 *   novos | abertos | ganhos | perdidos | ciclo | parados | parados-7|15|30|60
 *   etapa-<funil>-<epp> | mes-AAAA-MM | orcado | faturado
 *   sem_cliente | ganho_aberto | perdido_aberto | sem_resultado
 * $rv: recorte por vendedor do ranking (0 = sem representante), já validado pelo escopo.
 * Devolve ['titulo', 'colunas' => [k => rótulo], 'linhas' => [[k => valor]]] ou null se a chave for inválida.
 */
function indDetalhe(PDO $pdo, array $f, string $chave, ?int $rv = null): ?array
{
    $per = [$f['ini'], $f['fim']];
    $negs = [
        'novos' => ['Novos negócios no período', 'N.DATA_INICIO BETWEEN ? AND ?', $per],
        'abertos' => ['Negócios abertos hoje', "N.SITUACAO = 'aberto'", []],
        'ganhos' => ['Negócios ganhos (encerrados no período)', "N.SITUACAO = 'ganho' AND N.DATA_FIM BETWEEN ? AND ?", $per],
        'perdidos' => ['Negócios perdidos (encerrados no período)', "N.SITUACAO = 'perdido' AND N.DATA_FIM BETWEEN ? AND ?", $per],
        'ciclo' => ['Ganhos usados no ciclo de venda', "N.SITUACAO = 'ganho' AND N.DATA_FIM BETWEEN ? AND ?", $per],
        'parados' => ['Negócios parados (7 dias ou mais sem interação)', "N.SITUACAO = 'aberto' AND N.ULTIMA_INTERACAO <= ?", [indMenosDias($f['hoje'], 7)]],
        'sem_cliente' => ['Negócios sem cliente vinculado (interação no período)', 'N.CLI_CODIGO IS NULL AND N.ULTIMA_INTERACAO BETWEEN ? AND ?', $per],
        'ganho_aberto' => ['Etapa de ganho com o negócio aberto', "N.SITUACAO = 'aberto' AND N.ETAPA_TIPO = 'G'", []],
        'perdido_aberto' => ['Etapa de perda com o negócio aberto', "N.SITUACAO = 'aberto' AND N.ETAPA_TIPO = 'P'", []],
        'sem_resultado' => ['Encerrados sem resultado (fora da etapa de ganho ou perda)', "N.SITUACAO = 'encerrado_sem_resultado' AND N.DATA_FIM BETWEEN ? AND ?", $per],
    ];

    $def = null;
    if (isset($negs[$chave])) {
        $def = $negs[$chave];
    } elseif (preg_match('/^parados-(7|15|30|60)$/', $chave, $m)) {
        [$min, $max] = indLimitesFaixa((int) $m[1]);
        $def = ['Parados de ' . $min . ($max ? ' a ' . $max . ' dias' : ' dias ou mais'), "N.SITUACAO = 'aberto' AND N.ULTIMA_INTERACAO <= ?"
            . ($max ? ' AND N.ULTIMA_INTERACAO >= ?' : ''), $max ? [indMenosDias($f['hoje'], $min), indMenosDias($f['hoje'], $max)] : [indMenosDias($f['hoje'], $min)]];
    } elseif (preg_match('/^etapa-(\d+)-(\d+)$/', $chave, $m)) {
        $def = ['Abertos na etapa', "N.SITUACAO = 'aberto' AND COALESCE(N.FUNIL_ID, 0) = ? AND COALESCE(N.EPP_CODIGO, 0) = ?", [(int) $m[1], (int) $m[2]]];
    } elseif (preg_match('/^mes-(\d{4})-(\d{2})$/', $chave, $m) && checkdate((int) $m[2], 1, (int) $m[1])) {
        $i = "{$m[1]}-{$m[2]}-01";
        $def = ['Novos negócios em ' . $m[2] . '/' . $m[1], 'N.DATA_INICIO BETWEEN ? AND ?', [$i, date('Y-m-t', strtotime($i))]];
    }

    $nomes = indNomesVendedores($pdo);
    $vend = fn($re, $usuario) => $re ? ($nomes[(int) $re] ?? 'Representante ' . $re) : ($usuario !== '' ? indNomeProprio($usuario) . ' (sem representante)' : '');

    if ($def) {
        [$titulo, $cond, $pc] = $def;
        [$w, $p] = indWhereNeg($f);
        if ($rv !== null) {
            $w .= $rv ? ' AND N.RE_CODIGO = ' . (int) $rv : ' AND N.RE_CODIGO IS NULL';
        }
        $rows = indQ($pdo, "SELECT N.* FROM CRM_NEGOCIOS N WHERE $cond$w ORDER BY N.ULTIMA_INTERACAO DESC, N.PPC_CODIGO DESC LIMIT 5000",
            array_merge($pc, $p));
        $linhas = [];
        foreach ($rows as $n) {
            $dias = $n['situacao'] === 'aberto' && $n['ultima_interacao'] ? indDiasEntre($n['ultima_interacao'], $f['hoje']) : null;
            $linhas[] = [
                'ppc' => (int) $n['ppc_codigo'],
                'cliente' => $n['cli_codigo'] ? $n['cli_codigo'] . ' · ' . $n['cli_nome'] : 'sem cliente',
                'contato' => $n['contato'],
                'vendedor' => $vend($n['re_codigo'], (string) $n['usuario']),
                'funil' => $n['funil'],
                'etapa' => $n['etapa'],
                'situacao' => IND_SITUACAO_ROTULO[$n['situacao']] ?? $n['situacao'],
                'inicio' => indFmtData($n['data_inicio']),
                'encerramento' => indFmtData($n['data_fim']),
                'interacao' => indFmtData($n['ultima_interacao']),
                'dias' => $dias,
                'ciclo' => $n['situacao'] === 'ganho' ? indDiasEntre($n['data_inicio'], $n['data_fim']) : null,
            ];
        }
        if (str_starts_with($chave, 'etapa-') && $rows) {
            $titulo .= ': ' . $rows[0]['etapa'] . ($rows[0]['funil'] !== '' ? ' (' . $rows[0]['funil'] . ')' : '');
        }
        return ['titulo' => $titulo, 'colunas' => IND_COLS_NEGOCIO, 'linhas' => $linhas];
    }

    if ($chave === 'orcado' || $chave === 'faturado') {
        $st = $chave === 'faturado' ? IND_STATUS_FATURADO : IND_STATUS_ORCAMENTO;
        [$wp, $pp] = indWherePed($f);
        if ($rv !== null) {
            $wp .= $rv ? ' AND P.RE_CODIGO = ' . (int) $rv : ' AND P.RE_CODIGO IS NULL';
        }
        $rows = indQ($pdo, "SELECT P.*, C.NOME AS cli_nome, E.NOME AS emp_nome FROM COM_PEDIDOS P
                              LEFT JOIN COM_CLIENTES C ON C.CLI_CODIGO = P.CLI_CODIGO
                              LEFT JOIN COM_EMPRESAS E ON E.EMP_CODIGO = P.EMP_CODIGO
                             WHERE P.STATUS = ? AND P.EMISSAO BETWEEN ? AND ?$wp
                             ORDER BY P.EMISSAO DESC, P.PED_NUMERO DESC LIMIT 5000", array_merge([$st], $per, $pp));
        $linhas = [];
        foreach ($rows as $x) {
            $linhas[] = [
                'empresa' => $x['emp_nome'] ?: (string) $x['emp_codigo'],
                'pedido' => (int) $x['ped_numero'],
                'emissao' => indFmtData($x['emissao']),
                'cliente' => $x['cli_codigo'] ? $x['cli_codigo'] . ' · ' . ($x['cli_nome'] ?? '') : '',
                'vendedor' => $vend($x['re_codigo'], (string) $x['representante']),
                'status' => (IND_STATUS_PEDIDO[(int) $x['status']] ?? $x['status']) . ($x['operacao'] === 'D' ? ' (devolução)' : ''),
                'valor' => round(indValorFaturado((string) $x['operacao'], (float) $x['valor']), 2),
            ];
        }
        return ['titulo' => $chave === 'faturado' ? 'Pedidos faturados (status 14) emitidos no período' : 'Orçamentos (status 29) emitidos no período',
                'colunas' => IND_COLS_PEDIDO, 'linhas' => $linhas];
    }
    return null;
}
