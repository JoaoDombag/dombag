<?php
declare(strict_types=1);

// ══════════════════════════════════════════════════════════════════════════════
//  DOMBAG — Conferência de Pagamentos (só administradores)
//  Tela: modules/financeiro/conferencia_pagamentos.php (/financeiro/conferencia-pagamentos)
//
//  Fonte: Yzidro (PostgreSQL), só leitura.
//    CONTAS_PAGAR    títulos. CP_STATUS 0 A pagar, 1 Provisionado, 2 Pago.
//                    CP_TIPO 'D' é a dívida; 'C' é crédito do fornecedor (fica fora).
//    CONTAS          contas bancárias. CB_SALDO_ATUAL_API é o saldo que o Yzidro lê
//                    do banco (Open Finance) e CB_ULTIMA_CONSULTA_EXTRATO, quando leu.
//    EXTRATO_BANCARIO lançamentos lidos do banco. EXT_STATUS 2 Conciliado;
//                    3 Transação não encontrada no Yzidro (pago no banco, sem baixa).
//    BAIXA_CPAGAR    baixas dos títulos.
//
//  O DDA não existe no Yzidro: a conferência DDA × Yzidro espera uma fonte
//  (arquivo ou API do banco). O valor do boleto vem do código de barras do
//  título, quando preenchido, e do valor pago no extrato.
// ══════════════════════════════════════════════════════════════════════════════

const FIN_EMPRESA        = 1;   // DON CASCO: a empresa das contas lidas pelo banco
const FIN_DIAS_FUTUROS   = 7;   // Vencimentos futuros: próximos sete dias
const FIN_DIAS_PASSADOS  = 30;  // Extrato, baixas e vencidos: últimos 30 dias
const FIN_TOLERANCIA     = 0.01;
const FIN_JANELA_DIAS    = 5;   // Débito e vencimento a até 5 dias são o mesmo pagamento

/** Só os dígitos (CNPJ, CPF, código de barras). */
function finDigitos(?string $s): string
{
    return preg_replace('/\D+/', '', (string) $s) ?? '';
}

/**
 * Valor de um boleto pelo código de barras (44) ou pela linha digitável (47 ou 48).
 * Boleto bancário: valor nas 10 últimas posições do campo livre de valor.
 * Convênio (começa com 8): só quando o 3º dígito diz que é valor em reais (6 ou 8).
 * Devolve null quando o código não traz valor (ou é inválido).
 */
function finValorCodigoBarras(?string $codigo): ?float
{
    $d = finDigitos($codigo);
    $n = strlen($d);

    if ($n === 48 && $d[0] === '8') {
        // Linha digitável de convênio: 4 blocos de 11 dígitos + 1 dígito verificador
        $d = substr($d, 0, 11) . substr($d, 12, 11) . substr($d, 24, 11) . substr($d, 36, 11);
        $n = 44;
    }
    if ($n === 44 && $d[0] === '8') {
        if (!in_array($d[2], ['6', '8'], true)) return null;
        $v = (int) substr($d, 4, 11) / 100;
        return $v > 0 ? $v : null;
    }
    if ($n === 47) {
        $v = (int) substr($d, 37, 10) / 100;
        return $v > 0 ? $v : null;
    }
    if ($n === 44) {
        $v = (int) substr($d, 9, 10) / 100;
        return $v > 0 ? $v : null;
    }
    return null;
}

function finDiasEntre(string $a, string $b): int
{
    return (int) abs((strtotime(substr($a, 0, 10)) - strtotime(substr($b, 0, 10))) / 86400);
}

/**
 * Pagamentos realizados sem baixa (débitos "não encontrados no Yzidro"):
 * procura o título aberto do mesmo fornecedor (CNPJ) com vencimento perto.
 *   baixar      mesmo valor: é só dar a baixa nesse título
 *   divergente  mesmo fornecedor e data, valor diferente (juros, desconto ou outro boleto)
 *   sem_titulo  nada aberto desse fornecedor: lançar no Yzidro ou conferir
 * Cada título é usado uma vez.
 *
 * @param array<int,array> $debitos  [codigo, data, valor, cnpj, ...] valor positivo
 * @param array<int,array> $titulos  [cp, parcela, vencimento, valor, cnpj, ...]
 * @return array<int,array> o débito com 'situacao' e 'titulo' (ou null)
 */
function finCasarDebitos(array $debitos, array $titulos): array
{
    $usados = [];
    $saida  = [];
    foreach ($debitos as $deb) {
        $cnpj = finDigitos($deb['cnpj'] ?? '');
        $melhor = null;
        $melhorNota = null;
        if ($cnpj !== '') {
            foreach ($titulos as $i => $t) {
                if (isset($usados[$i]) || finDigitos($t['cnpj'] ?? '') !== $cnpj) continue;
                $dias = finDiasEntre($deb['data'], $t['vencimento']);
                $igual = abs($t['valor'] - $deb['valor']) <= FIN_TOLERANCIA;
                if (!$igual && $dias > FIN_JANELA_DIAS) continue;
                // Mesmo valor vence qualquer diferença de data; depois, a data mais perto
                $nota = ($igual ? 0 : 1000) + $dias;
                if ($melhorNota === null || $nota < $melhorNota) {
                    $melhor = $i;
                    $melhorNota = $nota;
                }
            }
        }
        if ($melhor === null) {
            $saida[] = $deb + ['situacao' => 'sem_titulo', 'titulo' => null];
            continue;
        }
        $usados[$melhor] = true;
        $t = $titulos[$melhor];
        $saida[] = $deb + [
            'situacao' => abs($t['valor'] - $deb['valor']) <= FIN_TOLERANCIA ? 'baixar' : 'divergente',
            'titulo'   => $t,
        ];
    }
    return $saida;
}

/**
 * Títulos abertos que podem ser pagos duas vezes:
 *   repetido       títulos diferentes do mesmo fornecedor com o mesmo valor e o mesmo
 *                  vencimento, ou com o mesmo documento e parcela (provisionados ficam fora:
 *                  provisão repetida é de propósito)
 *   ja_pago_banco  débito já conciliado no extrato, do mesmo fornecedor e valor,
 *                  a até 5 dias do vencimento: a conciliação foi para outro título
 *   ja_baixado     baixa recente de outro título do mesmo fornecedor e valor
 *
 * @param array<int,array> $titulos  abertos
 * @param array<int,array> $debitos  débitos do extrato já conciliados
 * @param array<int,array> $baixas   [cp, parcela, data, valor, cnpj]
 * @return array<int,array> [tipo, titulos (2 ou mais), outro (débito ou baixa, ou null)]
 */
function finDuplicidades(array $titulos, array $debitos, array $baixas): array
{
    $achados = [];
    $emGrupo = [];

    $grupos = [];
    foreach ($titulos as $i => $t) {
        if ($t['provisionado']) continue;
        $grupos['v|' . $t['for_codigo'] . '|' . number_format($t['valor'], 2, '.', '') . '|' . $t['vencimento']][] = $i;
        if (($t['documento'] ?? '') !== '') {
            $grupos['d|' . $t['for_codigo'] . '|' . $t['documento'] . '|' . $t['parcela']][] = $i;
        }
    }
    foreach ($grupos as $idx) {
        $cps = array_unique(array_map(static fn ($i) => $titulos[$i]['cp'], $idx));
        if (count($cps) < 2) continue;              // parcelas do mesmo título não são duplicidade
        $chave = implode(',', $idx);
        if (isset($emGrupo[$chave])) continue;      // mesmo grupo achado pelo valor e pelo documento
        $emGrupo[$chave] = true;
        foreach ($idx as $i) $emGrupo['t' . $i] = true;
        $achados[] = ['tipo' => 'repetido', 'titulos' => array_map(static fn ($i) => $titulos[$i], $idx), 'outro' => null];
    }

    foreach ($titulos as $i => $a) {
        $ca = finDigitos($a['cnpj'] ?? '');
        if ($ca === '' || isset($emGrupo['t' . $i])) continue;
        foreach ($debitos as $d) {
            if (finDigitos($d['cnpj'] ?? '') === $ca && abs($d['valor'] - $a['valor']) <= FIN_TOLERANCIA
                && finDiasEntre($d['data'], $a['vencimento']) <= FIN_JANELA_DIAS) {
                $achados[] = ['tipo' => 'ja_pago_banco', 'titulos' => [$a], 'outro' => $d];
                continue 2;
            }
        }
        foreach ($baixas as $bx) {
            if (finDigitos($bx['cnpj'] ?? '') === $ca && abs($bx['valor'] - $a['valor']) <= FIN_TOLERANCIA
                && finDiasEntre($bx['data'], $a['vencimento']) <= FIN_JANELA_DIAS
                && !($bx['cp'] === $a['cp'] && $bx['parcela'] === $a['parcela'])) {
                $achados[] = ['tipo' => 'ja_baixado', 'titulos' => [$a], 'outro' => $bx];
                continue 2;
            }
        }
    }
    return $achados;
}

/**
 * Valor do boleto × parcela: código de barras do título com valor diferente
 * do saldo da parcela.
 */
function finDivergenciasBoleto(array $titulos): array
{
    $saida = [];
    foreach ($titulos as $t) {
        $v = finValorCodigoBarras($t['cod_barras'] ?? '');
        if ($v === null) continue;
        if (abs($v - $t['valor']) > FIN_TOLERANCIA) {
            $saida[] = $t + ['valor_boleto' => $v, 'diferenca' => round($v - $t['valor'], 2)];
        }
    }
    return $saida;
}

/**
 * De qual conta pagar: percorre os vencimentos em ordem (dia, maior valor primeiro)
 * e põe cada título na conta que tem mais saldo restante. Sem saldo em nenhuma,
 * o título fica sem conta e entra no total a cobrir.
 *
 * @param array<int,array> $titulos  vencendo de hoje até +7, ordenados
 * @param array<int,array> $contas   [cb, nome, saldo]
 * @return array{titulos: array, contas: array, sem_saldo: float}
 */
function finSugerirContas(array $titulos, array $contas): array
{
    $resta = [];
    foreach ($contas as $c) $resta[$c['cb']] = (float) $c['saldo'];

    usort($titulos, static fn ($a, $b) => [$a['vencimento'], -$a['valor']] <=> [$b['vencimento'], -$b['valor']]);

    $semSaldo = 0.0;
    foreach ($titulos as &$t) {
        $escolhida = null;
        foreach ($resta as $cb => $saldo) {
            if ($saldo + FIN_TOLERANCIA >= $t['valor'] && ($escolhida === null || $saldo > $resta[$escolhida])) {
                $escolhida = $cb;
            }
        }
        $t['conta_sugerida'] = $escolhida;
        if ($escolhida === null) {
            $semSaldo += $t['valor'];
        } else {
            $resta[$escolhida] -= $t['valor'];
        }
    }
    unset($t);

    $saidaContas = [];
    foreach ($contas as $c) {
        $saidaContas[] = $c + ['comprometido' => round((float) $c['saldo'] - $resta[$c['cb']], 2), 'restante' => round($resta[$c['cb']], 2)];
    }
    return ['titulos' => $titulos, 'contas' => $saidaContas, 'sem_saldo' => round($semSaldo, 2)];
}

// ── Leitura do Yzidro ─────────────────────────────────────────────────────────

/** @return array<int,array> */
function finPgLinhas($pg, string $sql, array $params = []): array
{
    $res = pg_query_params($pg, $sql, $params);
    if (!$res) throw new RuntimeException('Erro no Yzidro: ' . pg_last_error($pg));
    $linhas = pg_fetch_all($res) ?: [];
    pg_free_result($res);
    return $linhas;
}

/**
 * Tudo o que a tela precisa, já conferido.
 * @param string $hoje 'AAAA-MM-DD' (o teste fixa a data)
 */
function finConferencia($pg, string $hoje): array
{
    $ini = date('Y-m-d', strtotime($hoje . ' -' . FIN_DIAS_PASSADOS . ' days'));
    $fim = date('Y-m-d', strtotime($hoje . ' +' . FIN_DIAS_FUTUROS . ' days'));

    $contas = array_map(static fn ($r) => [
        'cb'         => (int) $r['cb_codigo'],
        'nome'       => (string) $r['cb_conta'],
        'saldo'      => (float) $r['cb_saldo_atual_api'],
        'lido_em'    => $r['cb_ultima_consulta_extrato'],
    ], finPgLinhas($pg, "
        SELECT CB_CODIGO, CB_CONTA, CB_SALDO_ATUAL_API, CB_ULTIMA_CONSULTA_EXTRATO
          FROM CONTAS
         WHERE EMP_CODIGO = $1 AND COALESCE(CB_BLOQUEADA, 'N') <> 'Y'
           AND CB_SALDO_ATUAL_API IS NOT NULL
         ORDER BY CB_SALDO_ATUAL_API DESC", [FIN_EMPRESA]));
    $nomeConta = array_column($contas, 'nome', 'cb');

    $titulos = array_map(static fn ($r) => [
        'cp'          => (int) $r['cp_codigo'],
        'parcela'     => (int) $r['cp_num_parcela'],
        'parcelas'    => (int) $r['cp_total_parcela'],
        'vencimento'  => substr((string) $r['cp_vencimento'], 0, 10),
        'valor'       => round((float) $r['valor'], 2),
        'for_codigo'  => (int) $r['for_codigo'],
        'fornecedor'  => trim((string) ($r['for_nome'] ?? '')) ?: '(sem fornecedor)',
        'cnpj'        => finDigitos($r['for_cnpj'] ?? ''),
        'documento'   => trim((string) ($r['cp_num_documento'] ?? '')),
        'complemento' => trim((string) ($r['cp_complemento'] ?? '')),
        'provisionado'=> (int) $r['cp_status'] === 1,
        'cod_barras'  => trim((string) ($r['cp_cod_barras'] ?? '')),
    ], finPgLinhas($pg, "
        SELECT CP.CP_CODIGO, CP.CP_NUM_PARCELA, CP.CP_TOTAL_PARCELA, CP.CP_VENCIMENTO, CP.FOR_CODIGO,
               COALESCE(CP.CP_SALDO, CP.CP_VALOR_PARCELA + COALESCE(CP.CP_ACRECIMO, 0) - COALESCE(CP.CP_ABATIMENTO, 0)) AS VALOR,
               CP.CP_STATUS, CP.CP_NUM_DOCUMENTO, CP.CP_COMPLEMENTO, CP.CP_COD_BARRAS,
               F.FOR_NOME, F.FOR_CNPJ
          FROM CONTAS_PAGAR CP
          LEFT JOIN FORNECEDOR F ON F.FOR_CODIGO = CP.FOR_CODIGO
         WHERE CP.EMP_CODIGO = $1
           AND COALESCE(CP.CP_BAIXA, 'N') <> 'Y'
           AND CP.CP_STATUS IN (0, 1)
           AND CP.CP_TIPO = 'D'
           AND CP.CP_VENCIMENTO >= $2 AND CP.CP_VENCIMENTO < ($3::date + 1)
           AND COALESCE(CP.CP_SALDO, CP.CP_VALOR_PARCELA) > 0
         ORDER BY CP.CP_VENCIMENTO, CP.CP_CODIGO, CP.CP_NUM_PARCELA", [FIN_EMPRESA, $ini, $fim]));

    $debitos = array_map(static fn ($r) => [
        'codigo'    => (int) $r['ext_codigo'],
        'cb'        => (int) $r['cb_codigo'],
        'conta'     => $nomeConta[(int) $r['cb_codigo']] ?? ('Conta ' . $r['cb_codigo']),
        'data'      => substr((string) $r['ext_data_hora'], 0, 16),
        'valor'     => round(abs((float) $r['ext_valor']), 2),
        'descricao' => trim((string) $r['ext_descricao']),
        'cnpj'      => finDigitos($r['ext_cnpj_origem'] ?? ''),
        'metodo'    => (string) ($r['ext_metodo_pagamento'] ?? ''),
        'pendente'  => (int) $r['ext_status'] === 3,
    ], finPgLinhas($pg, "
        SELECT E.EXT_CODIGO, E.CB_CODIGO, E.EXT_DATA_HORA, E.EXT_VALOR, E.EXT_DESCRICAO,
               E.EXT_CNPJ_ORIGEM, E.EXT_METODO_PAGAMENTO, E.EXT_STATUS
          FROM EXTRATO_BANCARIO E
          JOIN CONTAS C ON C.CB_CODIGO = E.CB_CODIGO AND C.EMP_CODIGO = $1
         WHERE E.EXT_VALOR < 0 AND E.EXT_ANULADO IS NULL
           AND E.EXT_DATA_HORA >= $2
         ORDER BY E.EXT_DATA_HORA DESC", [FIN_EMPRESA, $ini]));

    $baixas = array_map(static fn ($r) => [
        'cp'         => (int) $r['cp_codigo'],
        'parcela'    => (int) $r['cp_num_parcela'],
        'data'       => substr((string) $r['bcp_data_pagto'], 0, 10),
        'valor'      => round((float) $r['bcp_valor'], 2),
        'cnpj'       => finDigitos($r['for_cnpj'] ?? ''),
        'fornecedor' => trim((string) ($r['for_nome'] ?? '')),
    ], finPgLinhas($pg, "
        SELECT B.CP_CODIGO, B.CP_NUM_PARCELA, B.BCP_DATA_PAGTO, B.BCP_VALOR, F.FOR_CNPJ, F.FOR_NOME
          FROM BAIXA_CPAGAR B
          JOIN CONTAS_PAGAR CP ON CP.CP_CODIGO = B.CP_CODIGO AND CP.CP_NUM_PARCELA = B.CP_NUM_PARCELA
          LEFT JOIN FORNECEDOR F ON F.FOR_CODIGO = CP.FOR_CODIGO
         WHERE CP.EMP_CODIGO = $1 AND B.BCP_DATA_PAGTO >= $2", [FIN_EMPRESA, $ini]));

    $abertosFuturos = array_values(array_filter($titulos, static fn ($t) => $t['vencimento'] >= $hoje));
    $vencidos       = array_values(array_filter($titulos, static fn ($t) => $t['vencimento'] < $hoje));
    $pendentes      = array_values(array_filter($debitos, static fn ($d) => $d['pendente']));

    $sugestao = finSugerirContas($abertosFuturos, $contas);

    $dias = [];
    for ($i = 0; $i <= FIN_DIAS_FUTUROS; $i++) {
        $d = date('Y-m-d', strtotime($hoje . " +{$i} days"));
        $dias[$d] = ['data' => $d, 'total' => 0.0, 'qtd' => 0, 'provisionado' => 0.0];
    }
    foreach ($abertosFuturos as $t) {
        $dias[$t['vencimento']]['total'] += $t['valor'];
        $dias[$t['vencimento']]['qtd']++;
        if ($t['provisionado']) $dias[$t['vencimento']]['provisionado'] += $t['valor'];
    }

    return [
        'hoje'          => $hoje,
        'contas'        => $sugestao['contas'],
        'sem_saldo'     => $sugestao['sem_saldo'],
        'proximos'      => $sugestao['titulos'],
        'dias'          => array_values($dias),
        'vencidos'      => $vencidos,
        'pagos_sem_baixa' => finCasarDebitos($pendentes, $titulos),
        'duplicidades'  => finDuplicidades($titulos, array_values(array_filter($debitos, static fn ($d) => !$d['pendente'])), $baixas),
        'boleto_divergente' => finDivergenciasBoleto($titulos),
        'titulos_com_barras' => count(array_filter($titulos, static fn ($t) => finValorCodigoBarras($t['cod_barras']) !== null)),
        'qtd_titulos'   => count($titulos),
        'nome_conta'    => $nomeConta,
    ];
}
