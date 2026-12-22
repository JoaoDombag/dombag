<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/pcp/producao_tipo.php';

// ══════════════════════════════════════════════════════════════════════
//  DOMBAG — Dados do Dashboard (ERP Yzidro, somente leitura)
//  Produção = peça pronta (prodProntaSql em producao_tipo.php), mesma regra
//  do BI da Produção e do Agendamento. Saída = VENDAS finalizadas (DATA_FINALIZA), mesma regra
//  do relatório Histórico de Faturamento (EST 14, modelos de venda reais).
// ══════════════════════════════════════════════════════════════════════

// Filtro de "saída real" — idêntico ao do Histórico de Faturamento
const DASH_SAIDA_WHERE = "V.EMP_CODIGO = 1
       AND V.EST_CODIGO IN (14)
       AND V.VEN_MODELO_VENDA NOT IN (2, 3, 9, 10, 11, 12)";

function dashPgAll($pg, string $sql, array $params = []): array
{
    $res = $params ? @pg_query_params($pg, $sql, $params) : @pg_query($pg, $sql);
    if (!$res) {
        error_log('[DASHBOARD] ' . pg_last_error($pg));
        return [];
    }
    $rows = pg_fetch_all($res) ?: [];
    pg_free_result($res);
    return $rows;
}

// ── Produção pronta por dia e tipo, desde uma data ───────────────────────
//  Regra de peça pronta em prodProntaSql: bag na Análise, sacaria no Corte
//  (ou no fechamento da OP enquanto não houver Corte apontado).
//  Devolve [dia => ['BAG' => x, 'SACARIA' => y]].
function dashProntoPorDia($pg, string $desde): array
{
    $rows = dashPgAll($pg, "
        SELECT dia, tipo, SUM(qtd) AS qtd
          FROM (" . prodProntaSql(fn (string $data) => "{$data} >= \$1::date") . ") X
         WHERE tipo IS NOT NULL
         GROUP BY 1, 2
    ", [$desde]);
    $dias = [];
    foreach ($rows as $r) {
        $dias[$r['dia']][$r['tipo']] = (float) $r['qtd'];
    }
    return $dias;
}

// Soma um tipo de dashProntoPorDia a partir de uma data
function dashSomaPronto(array $dias, string $tipo, string $desde): float
{
    $t = 0.0;
    foreach ($dias as $d => $q) {
        if ($d >= $desde) {
            $t += $q[$tipo] ?? 0.0;
        }
    }
    return $t;
}

// ── Quem/qual OP está produzindo agora (apontamento em aberto) ───────────
function dashProduzindoAgora($pg): array
{
    $r = dashPgAll($pg, "
        SELECT COUNT(DISTINCT FU_CODIGO) AS funcionarios, COUNT(DISTINCT PROD_CODIGO) AS ops
          FROM OP_ITENS_ATIVIDADES_APONTADAS
         WHERE NOT OIAP_EXCLUIDO
           AND TRIM(OIAP_STATUS) <> 'C'
           AND OIAP_DATA_HORA_FIM IS NULL
    ");
    return ['funcionarios' => (int) ($r[0]['funcionarios'] ?? 0), 'ops' => (int) ($r[0]['ops'] ?? 0)];
}

// ── OPs em produção agora: pronto x total do pedido (mesma base do BI) ───
//  "lido" conta só a etapa final do tipo; "etapas" diz o que está aberto.
function dashOpsAtivas($pg): array
{
    $rows = dashPgAll($pg, "
        WITH OA AS (
            SELECT IAA.PROD_CODIGO, IAA.PRO_CODIGO, MIN(IAA.CLI_CODIGO) AS CLI_CODIGO,
                   COUNT(DISTINCT IAA.FU_CODIGO) AS FUNCS,
                   STRING_AGG(DISTINCT TRIM(ATP.ATP_DESCRICAO), '|') AS ETAPAS
              FROM OP_ITENS_ATIVIDADES_APONTADAS IAA
              LEFT JOIN ATIVIDADE_PRODUCAO ATP ON ATP.ATP_CODIGO = IAA.ATP_CODIGO
             WHERE NOT IAA.OIAP_EXCLUIDO
               AND TRIM(IAA.OIAP_STATUS) <> 'C'
               AND IAA.OIAP_DATA_HORA_FIM IS NULL
             GROUP BY IAA.PROD_CODIGO, IAA.PRO_CODIGO
        )
        SELECT OA.PROD_CODIGO AS op, OA.FUNCS AS funcs, OA.ETAPAS AS etapas,
               COALESCE(P.PRO_DESCRICAO, '') AS produto,
               " . prodTipoGrupoSql('P') . " AS tipo,
               COALESCE(NULLIF(TRIM(C.CLI_NOME_FANTASIA), ''), C.CLI_NOME, '') AS cliente,
               COALESCE(VOP.QTD_PEDIDO, 0) AS pedido,
               COALESCE((SELECT SUM(I2.OIAP_QTD_PRODUZIDA)
                           FROM OP_ITENS_ATIVIDADES_APONTADAS I2
                          WHERE I2.PROD_CODIGO = OA.PROD_CODIGO AND I2.PRO_CODIGO = OA.PRO_CODIGO
                            AND " . prodProntoSql('I2') . "
                            AND NOT I2.OIAP_EXCLUIDO AND TRIM(I2.OIAP_STATUS) <> 'C'), 0) AS lido
          FROM OA
          LEFT JOIN PRODUTO           P   ON P.PRO_CODIGO     = OA.PRO_CODIGO
          LEFT JOIN CLIENTES          C   ON C.CLI_CODIGO     = OA.CLI_CODIGO
          LEFT JOIN VW_ORDEM_PRODUCAO VOP ON VOP.COD_PRODUCAO = OA.PROD_CODIGO AND VOP.COD_PRODUTO = OA.PRO_CODIGO
         ORDER BY OA.PROD_CODIGO
    ");
    return array_map(fn ($r) => [
        'op'      => (int) $r['op'],
        'funcs'   => (int) $r['funcs'],
        'produto' => $r['produto'],
        'tipo'    => $r['tipo'],
        'unidade' => prodUnidade($r['tipo']),
        'etapas'  => implode(', ', array_map('prodEtapaNome', explode('|', (string) $r['etapas']))),
        'cliente' => $r['cliente'],
        'pedido'  => (float) $r['pedido'],
        'lido'    => (float) $r['lido'],
    ], $rows);
}

// ── Saídas (pedidos finalizados) desde uma data, um registro por pedido ──
//  Peças vêm dos itens (VW_VENDAS.QTD), separadas em Bag e Sacaria pelo nome
//  do produto; sem itens, usa a quantidade do cabeçalho. Devolução ('D')
//  entra com sinal negativo — mesmas regras do Histórico de Faturamento.
function dashSaidasDesde($pg, string $desde): array
{
    $rows = dashPgAll($pg, "
        WITH S AS (
            SELECT V.VEN_COD_PEDIDO::TEXT AS pedido, V.DATA_FINALIZA::date AS dia, V.CLI_CODIGO,
                   CASE WHEN V.VEN_STATUS = 'D' THEN -1 ELSE 1 END AS sinal,
                   COALESCE(V.VEN_QUANTIDADE, 0) AS qtd_cab, COALESCE(V.VEN_TOTAL, 0) AS valor
              FROM VENDAS V
             WHERE " . DASH_SAIDA_WHERE . "
               AND V.DATA_FINALIZA >= $1::date
        ),
        IT AS (
            SELECT VV.PEDIDO::TEXT AS pedido,
                   SUM(COALESCE(VV.QTD, 0)) AS qtd,
                   SUM(CASE WHEN UPPER(VV.PRODUTO::TEXT) LIKE '%SACARIA%' THEN 0
                            WHEN UPPER(VV.PRODUTO::TEXT) ~ '(BIG ?BAG|\\mBAG\\M)' THEN COALESCE(VV.QTD, 0)
                            ELSE 0 END) AS bag,
                   SUM(CASE WHEN UPPER(VV.PRODUTO::TEXT) LIKE '%SACARIA%' THEN COALESCE(VV.QTD, 0) ELSE 0 END) AS sac
              FROM VW_VENDAS VV
             WHERE VV.EMP_CODIGO = 1 AND VV.OPERACAO_PEDIDO = 'V'
               AND VV.PEDIDO::TEXT IN (SELECT pedido FROM S)
             GROUP BY 1
        )
        SELECT S.pedido, S.dia, S.sinal, S.valor,
               COALESCE(NULLIF(IT.qtd, 0), S.qtd_cab) AS pecas,
               COALESCE(IT.bag, 0) AS bag, COALESCE(IT.sac, 0) AS sac,
               COALESCE(NULLIF(TRIM(C.CLI_NOME_FANTASIA), ''), C.CLI_NOME, '') AS cliente
          FROM S
          LEFT JOIN IT       ON IT.pedido   = S.pedido
          LEFT JOIN CLIENTES C ON C.CLI_CODIGO = S.CLI_CODIGO
         ORDER BY S.dia DESC, S.valor DESC
    ", [$desde]);
    return array_map(fn ($r) => [
        'pedido'  => $r['pedido'],
        'dia'     => $r['dia'],
        'devolucao' => (int) $r['sinal'] === -1,
        'cliente' => $r['cliente'],
        'pecas'   => (int) $r['sinal'] * (float) $r['pecas'],
        'bag'     => (int) $r['sinal'] * (float) $r['bag'],
        'sac'     => (int) $r['sinal'] * (float) $r['sac'],
        'valor'   => (int) $r['sinal'] * (float) $r['valor'],
    ], $rows);
}

// Soma uma lista de saídas: pedidos (sem contar devoluções), bags, sacaria, valor
function dashSomaSaidas(array $saidas): array
{
    $t = ['pedidos' => 0, 'bag' => 0.0, 'sac' => 0.0, 'pecas' => 0.0, 'valor' => 0.0];
    foreach ($saidas as $s) {
        $t['pedidos'] += $s['devolucao'] ? 0 : 1;
        $t['bag']     += $s['bag'];
        $t['sac']     += $s['sac'];
        $t['pecas']   += $s['pecas'];
        $t['valor']   += $s['valor'];
    }
    return $t;
}

// Último pedido que saiu antes de hoje (pra quando ainda não saiu nada hoje)
function dashUltimaSaida($pg): ?string
{
    $r = dashPgAll($pg, "SELECT MAX(V.DATA_FINALIZA)::date AS dia FROM VENDAS V WHERE " . DASH_SAIDA_WHERE . " AND V.DATA_FINALIZA < CURRENT_DATE");
    return $r[0]['dia'] ?? null;
}

// ── Bags com defeito aguardando correção (alerta do topo) ───────────────
//  Mesma regra do Relatório de Defeitos (rel_defeitos_dados.php): conta por
//  peça (NSU); pendente = tem defeito corrigível sem OIAD_DATA_HORA_CORRECAO_FIM;
//  peça com defeito "sem correção" é descarte e fica fora. Sem filtro de
//  período: vale tudo o que ainda está aberto. "desde" = primeiro defeito da
//  peça pendente mais antiga, usado no link para abrir o relatório já filtrado.
//  Defeito de OP cujo pedido já foi expedido (mesma regra de saída do
//  Histórico: DASH_SAIDA_WHERE, ligado por PRODUCAO.VENDA_REF) fica fora:
//  o bag já saiu da fábrica e não há mais o que corrigir.
function dashDefeitosPendentes($pg): array
{
    $rows = dashPgAll($pg, "
        WITH DEF AS (
            SELECT A.PROD_CODIGO, A.PRO_CODIGO,
                   COALESCE(NULLIF(TRIM(O.OIAD_NSU), ''), 'ID' || O.OIAD_CODIGO) AS PECA,
                   O.OIAD_QUANTIDADE, O.OIAD_DATA_HORA, O.OIAD_DATA_HORA_CORRECAO_FIM,
                   TRIM(DF.DF_PERMITE_CORRECAO) <> 'N' AS CORRIGIVEL
              FROM OP_ITENS_ATIVIDADES_DEFEITOS O
             INNER JOIN DEFEITOS_FABRICACAO DF ON DF.DF_CODIGO = O.DF_CODIGO
             INNER JOIN OP_ITENS_ATIVIDADES_APONTADAS A ON A.OIAP_CODIGO = O.OIAP_CODIGO
             WHERE NOT A.OIAP_EXCLUIDO
        ),
        PECAS AS (
            SELECT PROD_CODIGO, PRO_CODIGO, PECA,
                   MIN(OIAD_DATA_HORA) AS PRIMEIRO, MAX(OIAD_QUANTIDADE) AS QTD
              FROM DEF
             GROUP BY PROD_CODIGO, PRO_CODIGO, PECA
            HAVING NOT BOOL_OR(NOT CORRIGIVEL)
               AND BOOL_OR(CORRIGIVEL AND OIAD_DATA_HORA_CORRECAO_FIM IS NULL)
        )
        SELECT PC.PROD_CODIGO AS op,
               COALESCE(NULLIF(TRIM(C.CLI_NOME_FANTASIA), ''), C.CLI_NOME, '') AS cliente,
               SUM(PC.QTD) AS bags,
               SUM(PC.QTD) FILTER (WHERE PC.PRIMEIRO >= CURRENT_DATE - 6) AS recentes,
               MIN(PC.PRIMEIRO)::date AS desde
          FROM PECAS PC
          LEFT JOIN PRODUCAO PR ON PR.PROD_CODIGO = PC.PROD_CODIGO
          LEFT JOIN CLIENTES C  ON C.CLI_CODIGO   = PR.CLI_CODIGO
         WHERE NOT EXISTS (
                SELECT 1 FROM VENDAS V
                 WHERE TRIM(PR.VENDA_REF) ~ '^[0-9]+$'
                   AND V.VEN_COD_PEDIDO = TRIM(PR.VENDA_REF)::INTEGER
                   AND " . DASH_SAIDA_WHERE . "
               )
         GROUP BY PC.PROD_CODIGO, 2
         ORDER BY MAX(PC.PRIMEIRO) DESC
    ");
    $r = ['bags' => 0.0, 'recentes' => 0.0, 'ops' => count($rows), 'desde' => null, 'lista' => []];
    foreach ($rows as $o) {
        $r['bags']     += (float) $o['bags'];
        $r['recentes'] += (float) $o['recentes'];
        if ($r['desde'] === null || $o['desde'] < $r['desde']) {
            $r['desde'] = $o['desde'];
        }
        $r['lista'][] = ['op' => (int) $o['op'], 'cliente' => $o['cliente'], 'bags' => (float) $o['bags'], 'desde' => $o['desde']];
    }
    return $r;
}

// ══════════════════════════════════════════════════════════════════════
//  Cache curto entre widgets e usuários
//  Cada widget é carregado numa requisição própria; os que usam a mesma
//  consulta (ex.: produção por dia) e as atualizações automáticas de várias
//  telas abertas leem o resultado guardado em vez de ir ao ERP de novo.
//  Só guarda o que deu certo: exceção não fica no cache.
// ══════════════════════════════════════════════════════════════════════
function dashCache(string $chave, int $ttl, callable $fn)
{
    $dir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'dombag_dash';
    $arq = $dir . DIRECTORY_SEPARATOR . md5((defined('DB_NAME') ? DB_NAME : '') . '|' . $chave) . '.json';
    if ($ttl > 0 && is_file($arq) && filemtime($arq) > time() - $ttl) {
        $v = json_decode((string) @file_get_contents($arq), true);
        if (is_array($v) && array_key_exists('v', $v)) {
            return $v['v'];
        }
    }
    $valor = $fn();
    if ($ttl > 0) {
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        @file_put_contents($arq, json_encode(['v' => $valor]), LOCK_EX);
    }
    return $valor;
}

// Janela usada pelos widgets de produção e saída: do dia 1º do mês ou de 13 dias atrás
function dashDesdeJanela(): string
{
    return min(date('Y-m-01'), date('Y-m-d', strtotime('-13 days')));
}

function dashProntoJanela($pg): array
{
    $desde = dashDesdeJanela();
    return dashCache('pronto_' . $desde, 60, fn () => dashProntoPorDia($pg, $desde));
}

function dashSaidasJanela($pg): array
{
    $desde = dashDesdeJanela();
    return dashCache('saidas_' . $desde, 60, fn () => dashSaidasDesde($pg, $desde));
}

function dashMetaProducao(): float
{
    try {
        $v = dbPDO()->query("SELECT PAR_VALOR FROM PARAMETROS WHERE PAR_CHAVE = 'meta_producao'")->fetchColumn();
        return $v !== false ? (float) $v : 0.0;
    } catch (Throwable) {
        return 0.0;
    }
}

// ── Agenda de produção (PCP_AGENDA) entre duas datas ───────────────────
//  Um registro por pedido, tipo e dia, de pedidos não encerrados na Reunião.
//  'feito' = realizado marcado à mão ou, sem ele, o pronto do ERP no dia.
function dashAgenda(PDO $db, $pg, string $ini, string $fim): array
{
    $st = $db->prepare('
        SELECT a.AGD_CODIGO, a.PRG_CODIGO, a.PROD_CODIGO, a.AGD_TIPO, a.AGD_DATA, a.AGD_QTD, a.AGD_REALIZADO,
               p.VENDA_REF, p.CLI_NOME
          FROM PCP_AGENDA a
          JOIN PCP_PROGRAMACAO p ON p.PRG_CODIGO = a.PRG_CODIGO
         WHERE a.AGD_DATA BETWEEN ? AND ? AND p.PRG_FINALIZADO = 0
         ORDER BY a.AGD_DATA, a.AGD_QTD DESC');
    $st->execute([$ini, $fim]);
    $slots = $st->fetchAll(PDO::FETCH_ASSOC);

    $real = [];
    if ($pg && $slots) {
        $rows = dashPgAll($pg, "SELECT op, tipo, dia, SUM(qtd) AS qtd FROM (" . prodProntaSql(
            fn (string $data) => "{$data} >= \$1::date AND {$data} < \$2::date + 1"
        ) . ") X GROUP BY 1, 2, 3", [$ini, $fim]);
        foreach ($rows as $r) {
            $real[(int) $r['op']][$r['tipo']][$r['dia']] = (float) $r['qtd'];
        }
    }
    return array_map(static function ($s) use ($real) {
        $erp = $real[(int) $s['PROD_CODIGO']][$s['AGD_TIPO']][$s['AGD_DATA']] ?? 0.0;
        return [
            'prg'     => (int) $s['PRG_CODIGO'],
            'op'      => (int) $s['PROD_CODIGO'],
            'tipo'    => $s['AGD_TIPO'],
            'dia'     => $s['AGD_DATA'],
            'qtd'     => (float) $s['AGD_QTD'],
            'feito'   => $s['AGD_REALIZADO'] !== null ? (float) $s['AGD_REALIZADO'] : $erp,
            'pedido'  => trim((string) $s['VENDA_REF']),
            'cliente' => trim((string) $s['CLI_NOME']),
        ];
    }, $slots);
}

// ── Entregas previstas (PCP_PROGRAMACAO.DATA_ENTREGA_ESPERADA) até uma data ──
function dashEntregas(PDO $db, string $ate): array
{
    $st = $db->prepare('
        SELECT PRG_CODIGO, PROD_CODIGO, VENDA_REF, CLI_NOME, DATA_ENTREGA_ESPERADA
          FROM PCP_PROGRAMACAO
         WHERE PRG_FINALIZADO = 0 AND DATA_ENTREGA_ESPERADA IS NOT NULL AND DATA_ENTREGA_ESPERADA <= ?
         ORDER BY DATA_ENTREGA_ESPERADA, PRG_CODIGO');
    $st->execute([$ate]);
    return $st->fetchAll(PDO::FETCH_ASSOC);
}

// ── Saldo bancário lido pelo banco (Open Finance), como no Fluxo de Caixa ──
function dashSaldosBancos($pg): array
{
    return array_map(static fn ($r) => [
        'nome'    => (string) $r['cb_conta'],
        'saldo'   => (float) $r['cb_saldo_atual_api'],
        'lido_em' => $r['cb_ultima_consulta_extrato'],
    ], dashPgAll($pg, "
        SELECT CB_CONTA, CB_SALDO_ATUAL_API, CB_ULTIMA_CONSULTA_EXTRATO
          FROM CONTAS
         WHERE EMP_CODIGO = 1 AND COALESCE(CB_BLOQUEADA, 'N') <> 'Y' AND CB_SALDO_ATUAL_API IS NOT NULL
         ORDER BY CB_SALDO_ATUAL_API DESC"));
}

// ── Extrato sem par no Yzidro (EXT_STATUS 3) no histórico da Conciliação ──
//  Mesmas contas, janela (CBC_HISTORICO dias até hoje) e exclusões da tela
//  Conciliação Bancária: linha-total de grupo (EXT_AGRUPADOR 'Y') fica fora.
function dashExtratoPendente($pg, int $dias = 15): array
{
    $r = dashPgAll($pg, "
        SELECT COUNT(*) AS n, COALESCE(SUM(ABS(E.EXT_VALOR)), 0) AS valor,
               MIN(E.EXT_DATA_HORA)::date AS desde
          FROM EXTRATO_BANCARIO E
          JOIN CONTAS C ON C.CB_CODIGO = E.CB_CODIGO
         WHERE C.EMP_CODIGO = 1 AND COALESCE(C.CB_BLOQUEADA, 'N') <> 'S'
           AND C.CB_DATA_INICIAL_OF IS NOT NULL
           AND E.EXT_STATUS = 3
           AND COALESCE(E.EXT_AGRUPADOR, 'N') <> 'Y'
           AND E.EXT_DATA_HORA::date >= GREATEST(C.CB_DATA_INICIAL_OF, CURRENT_DATE - \$1::int)
           AND E.EXT_DATA_HORA::date <= CURRENT_DATE", [$dias - 1]);
    return ['n' => (int) ($r[0]['n'] ?? 0), 'valor' => (float) ($r[0]['valor'] ?? 0), 'desde' => $r[0]['desde'] ?? null];
}

// ── CRM: contatos cuja última mensagem foi recebida e ainda não respondida ──
function dashCrmSemResposta(int $dias = 7, int $limite = 8): array
{
    $st = dbPDO()->prepare("
        SELECT T.WCT_CODIGO, T.WCT_NOME, T.WCT_PERFIL, T.WCT_CLI_NOME, T.WCT_ULT_ENTRADA,
               X.USU_CODIGO, U.USU_NOME
          FROM CRM_WA_CONTATO T
          JOIN CRM_WA_CONEXAO X ON X.WCX_CODIGO = T.WCX_CODIGO
          LEFT JOIN USUARIOS U  ON U.USU_CODIGO = X.USU_CODIGO
         WHERE T.WCT_REMOVIDO = 0 AND X.WCX_TESTE = 0
           AND T.WCT_ULT_ENTRADA >= (NOW() - INTERVAL ? DAY)
           AND (T.WCT_ULT_SAIDA IS NULL OR T.WCT_ULT_SAIDA < T.WCT_ULT_ENTRADA)
         ORDER BY T.WCT_ULT_ENTRADA");
    $st->execute([$dias]);
    $todos = array_map(static fn ($r) => array_change_key_case($r, CASE_UPPER), $st->fetchAll(PDO::FETCH_ASSOC));
    return ['total' => count($todos), 'lista' => array_slice($todos, 0, $limite)];
}

// ── Vendas: representantes que limitam o usuário (null = vê tudo) ──────
//  Mesma regra do Dashboard de Vendas: admin vê tudo; representante, só os seus.
function dashVendasEscopo(array $c): ?array
{
    require_once $_SERVER['DOCUMENT_ROOT'] . '/modules/comercial/dashboard_vendas_dados.php';
    if ($c['admin']) {
        return null;
    }
    $meus = dvRepresentantesDoUsuario($c['pg'], (int) $c['uid']);
    return $meus ? array_map(static fn ($r) => (int) $r['re_codigo'], $meus) : null;
}

function dashVendasChave(?array $re): string
{
    return $re === null ? 'todos' : implode('-', $re);
}
