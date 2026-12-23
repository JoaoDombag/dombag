<?php
declare(strict_types=1);
require_once $_SERVER['DOCUMENT_ROOT'] . '/config/config.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/modules/login/auth.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/modules/pcp/producao_tipo.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/modules/pcp/etapa_cores.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/modules/dashboard/dashboard_widgets.php';

// ══════════════════════════════════════════════════════════════
//  DOMBAG — Painel de OPs (Ordens de Produção)
//  Fonte: PostgreSQL ERP Yzidro (VW_ORDEM_PRODUCAO + apontamentos), cruzado
//  com o Planejamento de OPs (MySQL: PCP_PROGRAMACAO + PCP_AGENDA).
//  Somente leitura.
// ══════════════════════════════════════════════════════════════

// Divergências entre o plano e o Yzidro: chave => [rótulo curto, explicação]
const POP_ALERTAS = [
    'atraso'       => ['Passou da Entrega Esperada', 'A Entrega Esperada do Planejamento de OPs já passou e a OP não terminou no Yzidro.'],
    'sem_producao' => ['Plano sem produção', 'O início da produção planejado já passou e o Yzidro não tem nenhum apontamento da OP.'],
    'finalizada'   => ['Finalizada no Yzidro', 'A OP já foi finalizada ou o pedido já foi faturado no Yzidro, mas continua em aberto no Planejamento de OPs (falta Marcar como Finalizado).'],
    'fora'         => ['Produzindo fora do plano', 'A OP tem apontamento no Yzidro nos últimos 7 dias (ou em andamento agora) e não está no Planejamento de OPs.'],
];
const POP_DIAS_FORA_PLANO = 7;

// ── Planejamento de OPs (MySQL): um registro por OP; o aberto vale sobre os finalizados ──
function popFetchPlano(): array
{
    $pdo = dbPDO();
    $rows = $pdo->query('
        SELECT p.PRG_CODIGO, p.PROD_CODIGO, p.PRG_FINALIZADO, p.DATA_ENTREGA_ESPERADA, p.DATA_INICIO_PRODUCAO,
               p.ETP_CODIGO, e.ETP_DESCRICAO,
               (SELECT COUNT(DISTINCT a.AGD_DATA) FROM PCP_AGENDA a WHERE a.PRG_CODIGO = p.PRG_CODIGO) AS DIAS_AGENDADOS,
               (SELECT MIN(a.AGD_DATA) FROM PCP_AGENDA a WHERE a.PRG_CODIGO = p.PRG_CODIGO AND a.AGD_DATA >= CURDATE()) AS PROXIMO_DIA
          FROM PCP_PROGRAMACAO p
          LEFT JOIN ETAPA_PRODUCAO e ON e.ETP_CODIGO = p.ETP_CODIGO
         ORDER BY p.PRG_FINALIZADO DESC, p.PRG_CODIGO
    ')->fetchAll(PDO::FETCH_ASSOC);

    $cores = array_column(etpListar($pdo), 'ETP_COR', 'ETP_CODIGO');
    $plano = [];
    foreach ($rows as $r) {
        $r = array_change_key_case($r, CASE_LOWER);
        $plano[(int) $r['prod_codigo']] = [
            'prg_codigo'     => (int) $r['prg_codigo'],
            'aberto'         => (int) $r['prg_finalizado'] === 0,
            'entrega_esp'    => $r['data_entrega_esperada'] ?: null,
            'inicio'         => $r['data_inicio_producao'] ?: null,
            'etapa'          => $r['etp_descricao'] ?: null,
            'etapa_cor'      => $cores[(int) $r['etp_codigo']] ?? ETP_COR_PADRAO,
            'dias_agendados' => (int) $r['dias_agendados'],
            'proximo_dia'    => $r['proximo_dia'] ?: null,
        ];
    }
    return $plano;
}

// CTE PLANO com os valores do MySQL, para o Postgres cruzar com as OPs
function popPlanoCte(array $plano, array &$params): string
{
    if (!$plano) {
        return 'PLANO AS (SELECT NULL::int AS COD, FALSE AS ABERTO, NULL::date AS ENTREGA_ESP, NULL::date AS INICIO WHERE FALSE)';
    }
    $valores = [];
    foreach ($plano as $cod => $p) {
        $params[] = $cod;
        $a = count($params);
        $params[] = $p['aberto'] ? 't' : 'f';
        $params[] = $p['entrega_esp'];
        $params[] = $p['inicio'];
        $valores[] = '($' . $a . '::int, $' . ($a + 1) . '::boolean, $' . ($a + 2) . '::date, $' . ($a + 3) . '::date)';
    }
    return 'PLANO (COD, ABERTO, ENTREGA_ESP, INICIO) AS (VALUES ' . implode(', ', $valores) . ')';
}

function popEscape($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function popSanitizeDate(?string $value): string
{
    $value = trim((string) $value);
    if ($value === '') {
        return '';
    }
    $dt = DateTime::createFromFormat('Y-m-d', $value);
    return $dt ? $dt->format('Y-m-d') : '';
}

function popFmtDate(?string $value): string
{
    $value = trim((string) $value);
    if ($value === '') {
        return '—';
    }
    $ts = strtotime($value);
    return $ts ? date('d/m/Y', $ts) : $value;
}

function popFmtDateTime(?string $value): string
{
    $value = trim((string) $value);
    if ($value === '') {
        return '—';
    }
    $ts = strtotime($value);
    return $ts ? date('d/m/Y H:i', $ts) : $value;
}

function popStatusLabel(string $status): array
{
    $map = [
        'PENDENTE'    => ['Pendente', 'warn'],
        'EM_PRODUCAO' => ['Em Produção', 'ok'],
        'ATRASADA'    => ['Atrasada', 'danger'],
        'FINALIZADA'  => ['Finalizada', 'info'],
    ];
    return $map[$status] ?? [$status, 'info'];
}

function popBaseUrl(): string
{
    return '/pcp/painel-ops';
}

// ── Consulta principal ──────────────────────────────────────────────────────
// Filtro Planejamento: situação no plano ou uma divergência
function popWherePlanejamento(string $planejamento): string
{
    $alertas = ['atraso' => 'AL_ATRASO', 'sem_producao' => 'AL_SEM_PRODUCAO', 'finalizada' => 'AL_FINALIZADA', 'fora' => 'AL_FORA'];
    if (isset($alertas[$planejamento])) {
        return $alertas[$planejamento] . ' = 1';
    }
    return match ($planejamento) {
        'plano'       => 'NO_PLANO = 1',
        'fora_plano'  => 'NO_PLANO = 0',
        'divergencia' => '(AL_ATRASO + AL_SEM_PRODUCAO + AL_FINALIZADA + AL_FORA) > 0',
        default       => '',
    };
}

function popFetchOPs($pg, array $filters, array $plano): array
{
    [$baseSql, $params] = popBuildBaseCte($filters, $plano);

    $where = [];
    if ($filters['status'] !== '') {
        $params[] = $filters['status'];
        $where[] = 'STATUS_CALC = $' . count($params);
    }
    if (($w = popWherePlanejamento($filters['planejamento'])) !== '') {
        $where[] = $w;
    }
    $whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';
    // Olhando o plano, a ordem é a da entrega esperada, como no Planejamento de OPs
    $ordem = $filters['planejamento'] !== ''
        ? 'ENTREGA_ESP NULLS LAST, DATA_EMISSAO DESC, COD_PRODUCAO DESC'
        : 'DATA_EMISSAO DESC, COD_PRODUCAO DESC';

    $sql = "
        {$baseSql}
        SELECT * FROM CALC
        {$whereSql}
        ORDER BY {$ordem}
        LIMIT 1000
    ";

    $res = @pg_query_params($pg, $sql, $params);
    if (!$res) {
        throw new RuntimeException('Não foi possível consultar as OPs: ' . pg_last_error($pg));
    }
    $rows = pg_fetch_all($res) ?: [];
    pg_free_result($res);
    return $rows;
}

// Contagem por status (com o filtro Planejamento) e de cada divergência (sem ele)
function popFetchContagens($pg, array $filters, array $plano): array
{
    $out = [
        'status'  => ['PENDENTE' => 0, 'EM_PRODUCAO' => 0, 'ATRASADA' => 0, 'FINALIZADA' => 0],
        'alertas' => array_fill_keys(array_keys(POP_ALERTAS), 0),
        'plano'   => 0,
    ];

    [$baseSql, $params] = popBuildBaseCte($filters, $plano);
    $w = popWherePlanejamento($filters['planejamento']);
    $sql = "
        {$baseSql}
        SELECT STATUS_CALC, COUNT(*) AS QTD FROM CALC " . ($w !== '' ? "WHERE {$w}" : '') . " GROUP BY STATUS_CALC
    ";
    $res = @pg_query_params($pg, $sql, $params);
    if ($res) {
        foreach (pg_fetch_all($res) ?: [] as $r) {
            $out['status'][$r['status_calc']] = (int) $r['qtd'];
        }
        pg_free_result($res);
    }

    [$baseSql, $params] = popBuildBaseCte($filters, $plano);
    $sql = "
        {$baseSql}
        SELECT SUM(AL_ATRASO) AS ATRASO, SUM(AL_SEM_PRODUCAO) AS SEM_PRODUCAO,
               SUM(AL_FINALIZADA) AS FINALIZADA, SUM(AL_FORA) AS FORA, SUM(NO_PLANO) AS PLANO
          FROM CALC
    ";
    $res = @pg_query_params($pg, $sql, $params);
    if ($res) {
        $r = pg_fetch_assoc($res) ?: [];
        foreach (array_keys(POP_ALERTAS) as $k) {
            $out['alertas'][$k] = (int) ($r[$k] ?? 0);
        }
        $out['plano'] = (int) ($r['plano'] ?? 0);
        pg_free_result($res);
    }
    return $out;
}

// ── Monta a CTE base (filtros de emissão/cliente/produto/cód. OP) + cálculo de status ──
// As OPs em aberto no Planejamento de OPs entram mesmo emitidas fora do período.
function popBuildBaseCte(array $filters, array $plano): array
{
    $params = [];
    $planoCte = popPlanoCte($plano, $params);
    $extras = [];
    $periodo = [];

    if ($filters['emissao_ini'] !== '') {
        $params[] = $filters['emissao_ini'];
        $periodo[] = 'V.DATA_EMISSAO >= $' . count($params);
    }
    if ($filters['emissao_fim'] !== '') {
        $params[] = $filters['emissao_fim'];
        $periodo[] = 'V.DATA_EMISSAO <= $' . count($params) . "::date + interval '1 day'";
    }
    if ($periodo) {
        $extras[] = '((' . implode(' AND ', $periodo) . ') OR V.COD_PRODUCAO IN (SELECT COD FROM PLANO WHERE ABERTO))';
    }
    if ($filters['cod_op'] !== '') {
        $params[] = (int) $filters['cod_op'];
        $extras[] = 'V.COD_PRODUCAO = $' . count($params);
    }
    if ($filters['cliente'] !== '') {
        $params[] = '%' . $filters['cliente'] . '%';
        $extras[] = 'V.CLIENTE ILIKE $' . count($params);
    }
    if ($filters['produto'] !== '') {
        $params[] = '%' . $filters['produto'] . '%';
        $extras[] = 'V.PRODUTO ILIKE $' . count($params);
    }

    $where = $extras ? ('WHERE ' . implode("\n      AND ", $extras)) : '';

    $sql = "
        WITH {$planoCte},
        BASE AS (
           -- Entrega = saída do pedido no Yzidro (VENDAS.DATA_FINALIZA: real com FATURADO = 'Y',
           -- previsão antes disso), como no Planejamento de OPs. Sem pedido, a entrega da OP.
           SELECT V.COD_PRODUCAO, V.COD_PRODUTO, V.DATA_EMISSAO
                 ,COALESCE(VE.DATA_FINALIZA::date, V.DATA_ENTREGA::date)      AS DATA_ENTREGA
                 ,V.DATA_FINALIZA
                 ,V.COD_CLIENTE, V.CLIENTE, V.PRODUTO, V.UNIDADE, V.TAMANHO, V.VENDA_REF
                 ,V.QTD_PEDIDO, V.VALOR_UNIT, V.TOTAL_PRODUTOS
                 -- Prontos = etapa final do tipo (producao_tipo.php). Sacaria
                 -- sem Corte apontado segue pelo fechamento confirmado da OP.
                 ,CASE WHEN NOT EXISTS (
                           SELECT 1 FROM OP_ITENS_ATIVIDADES_APONTADAS C
                            WHERE C.PROD_CODIGO = V.COD_PRODUCAO AND C.PRO_CODIGO = V.COD_PRODUTO
                              AND C.ATP_CODIGO = " . PROD_ATP_SACARIA_PRONTA . "
                              AND NOT C.OIAP_EXCLUIDO AND TRIM(C.OIAP_STATUS) <> 'C')
                         AND (SELECT P.GRP_CODIGO FROM PRODUTO P WHERE P.PRO_CODIGO = V.COD_PRODUTO) = " . PROD_GRP_SACARIA . "
                       THEN COALESCE((
                           SELECT SUM(I.OIP_QTD) FROM OP_ITENS_PRODUZIDOS I
                            WHERE I.PROD_CODIGO = V.COD_PRODUCAO AND I.PRO_CODIGO = V.COD_PRODUTO
                              AND TRIM(I.OIP_STATUS) = 'F'), 0)
                       ELSE COALESCE((
                           SELECT SUM(A.OIAP_QTD_PRODUZIDA)
                             FROM OP_ITENS_ATIVIDADES_APONTADAS A
                            WHERE A.PROD_CODIGO = V.COD_PRODUCAO
                              AND A.PRO_CODIGO  = V.COD_PRODUTO
                              AND " . prodProntoSql('A') . "
                              AND NOT A.OIAP_EXCLUIDO
                              AND TRIM(A.OIAP_STATUS) <> 'C'), 0)
                  END                                                          AS QTD_PRODUZIDA_REAL
                 ,(SELECT COUNT(*) FROM OP_ITENS_ATIVIDADES_APONTADAS A
                    WHERE A.PROD_CODIGO = V.COD_PRODUCAO AND A.PRO_CODIGO = V.COD_PRODUTO
                      AND NOT A.OIAP_EXCLUIDO AND TRIM(A.OIAP_STATUS) <> 'C') AS QTD_APONTAMENTOS
                 ,(SELECT P.GRP_CODIGO FROM PRODUTO P WHERE P.PRO_CODIGO = V.COD_PRODUTO) AS GRP_CODIGO
                 ,(SELECT MAX(A.OIAP_DATA_HORA_INICIO) FROM OP_ITENS_ATIVIDADES_APONTADAS A
                    WHERE A.PROD_CODIGO = V.COD_PRODUCAO AND A.PRO_CODIGO = V.COD_PRODUTO
                      AND NOT A.OIAP_EXCLUIDO AND TRIM(A.OIAP_STATUS) <> 'C') AS ULT_APONTAMENTO
                 -- Dia do primeiro apontamento da OP: o início sugerido ao planejar
                 ,(SELECT MIN(A.OIAP_DATA_HORA_INICIO)::date FROM OP_ITENS_ATIVIDADES_APONTADAS A
                    WHERE A.PROD_CODIGO = V.COD_PRODUCAO
                      AND NOT A.OIAP_EXCLUIDO AND TRIM(A.OIAP_STATUS) <> 'C') AS PRIMEIRO_APONTAMENTO
                 -- Pedido de venda da OP (VENDA_REF), como no Planejamento de OPs
                 ,COALESCE(TRIM(VE.FATURADO) = 'Y', FALSE)                     AS PED_FATURADO
                 ,VE.DATA_FINALIZA                                             AS PED_SAIDA
             FROM VW_ORDEM_PRODUCAO V
             LEFT JOIN VENDAS VE ON VE.EMP_CODIGO = V.EMP_CODIGO
                                AND VE.VEN_COD_PEDIDO = CASE WHEN TRIM(V.VENDA_REF) ~ '^[0-9]+$' THEN TRIM(V.VENDA_REF)::int END
             {$where}
        ),
        PREV AS (
           SELECT B.*
                 ,AT.QTD_ATIVOS                                                AS AT_QTD_ATIVOS
                 ,CASE WHEN PL.ABERTO THEN 1 ELSE 0 END                        AS NO_PLANO
                 ,CASE WHEN PL.ABERTO THEN PL.ENTREGA_ESP END                  AS ENTREGA_ESP
                 ,CASE WHEN PL.ABERTO THEN PL.INICIO END                       AS INICIO_PLANO
                 ,(B.DATA_FINALIZA IS NOT NULL OR B.PED_FATURADO)              AS TERMINOU
                 ,COALESCE(AT.QTD_ATIVOS, 0) > 0
                    OR B.ULT_APONTAMENTO >= CURRENT_DATE - " . POP_DIAS_FORA_PLANO . " AS PRODUZINDO
             FROM BASE B
             LEFT JOIN PLANO PL ON PL.COD = B.COD_PRODUCAO
             LEFT JOIN LATERAL (
                  SELECT COUNT(*)                                    AS QTD_ATIVOS
                    FROM OP_ITENS_ATIVIDADES_APONTADAS IAA
                   INNER JOIN CENTRO_TRABALHO CT ON CT.CT_CODIGO = IAA.CT_CODIGO
                   INNER JOIN FUNCIONARIO     F  ON F.FU_CODIGO  = IAA.FU_CODIGO
                   WHERE IAA.PROD_CODIGO = B.COD_PRODUCAO
                     AND IAA.PRO_CODIGO  = B.COD_PRODUTO
                     AND NOT IAA.OIAP_EXCLUIDO
                     AND IAA.OIAP_DATA_HORA_FIM IS NULL
             ) AT ON TRUE
        ),
        -- Status: a entrega que vale é a Entrega Esperada do plano; sem plano, a saída do pedido.
        -- Pedido faturado já saiu: conta como finalizado, como na TV do Agendamento.
        -- AL_*: divergências entre o Planejamento de OPs e o Yzidro (POP_ALERTAS).
        CALC AS (
           SELECT R.*
                 ,CASE
                    WHEN R.TERMINOU THEN 'FINALIZADA'
                    WHEN COALESCE(R.AT_QTD_ATIVOS, 0) > 0 THEN 'EM_PRODUCAO'
                    WHEN R.QTD_PRODUZIDA_REAL > 0 OR R.QTD_APONTAMENTOS > 0 THEN 'EM_PRODUCAO'
                    WHEN COALESCE(R.ENTREGA_ESP, R.DATA_ENTREGA) < CURRENT_DATE THEN 'ATRASADA'
                    ELSE 'PENDENTE'
                  END                                                          AS STATUS_CALC
                 ,CASE WHEN R.NO_PLANO = 1 AND NOT R.TERMINOU AND R.ENTREGA_ESP < CURRENT_DATE
                            AND R.QTD_PRODUZIDA_REAL < R.QTD_PEDIDO THEN 1 ELSE 0 END AS AL_ATRASO
                 ,CASE WHEN R.NO_PLANO = 1 AND NOT R.TERMINOU AND R.INICIO_PLANO < CURRENT_DATE
                            AND R.QTD_APONTAMENTOS = 0 AND R.QTD_PRODUZIDA_REAL = 0 THEN 1 ELSE 0 END AS AL_SEM_PRODUCAO
                 ,CASE WHEN R.NO_PLANO = 1 AND R.TERMINOU THEN 1 ELSE 0 END    AS AL_FINALIZADA
                 ,CASE WHEN R.NO_PLANO = 0 AND R.DATA_FINALIZA IS NULL AND R.PRODUZINDO
                            AND R.COD_PRODUCAO NOT IN (SELECT COD FROM PLANO) THEN 1 ELSE 0 END AS AL_FORA
             FROM PREV R
        )
    ";

    return [$sql, $params];
}

// ── Todos os apontamentos (histórico completo) de uma OP+produto ─────────────
function popFetchApontamentosOP($pg, int $codProducao, int $codProduto): array
{
    $sql = "
        SELECT IAA.OIAP_CODIGO, IAA.OIAP_STATUS, IAA.OIAP_DATA_HORA_INICIO, IAA.OIAP_DATA_HORA_FIM
              ,IAA.OIAP_QTD_PRODUZIDA, F.FU_CODIGO, F.FU_NOME, CT.CT_CODIGO, CT.CT_DESCRICAO
              ,TRIM(ATP.ATP_DESCRICAO) AS ETAPA
          FROM OP_ITENS_ATIVIDADES_APONTADAS IAA
         INNER JOIN FUNCIONARIO     F  ON F.FU_CODIGO  = IAA.FU_CODIGO
         INNER JOIN CENTRO_TRABALHO CT ON CT.CT_CODIGO = IAA.CT_CODIGO
          LEFT JOIN ATIVIDADE_PRODUCAO ATP ON ATP.ATP_CODIGO = IAA.ATP_CODIGO
         WHERE IAA.PROD_CODIGO = $1
           AND IAA.PRO_CODIGO  = $2
           AND NOT IAA.OIAP_EXCLUIDO
         ORDER BY IAA.OIAP_DATA_HORA_INICIO DESC
    ";
    $res = @pg_query_params($pg, $sql, [$codProducao, $codProduto]);
    if (!$res) {
        return [];
    }
    $rows = pg_fetch_all($res) ?: [];
    pg_free_result($res);
    foreach ($rows as &$r) {
        $r['etapa'] = prodEtapaNome($r['etapa'] ?? '');
    }
    unset($r);
    return $rows;
}

// ── Filtros da requisição ────────────────────────────────────────────────────
$filters = [
    'emissao_ini' => popSanitizeDate($_GET['emissao_ini'] ?? date('Y-m-d', strtotime('-90 days'))),
    'emissao_fim' => popSanitizeDate($_GET['emissao_fim'] ?? date('Y-m-d')),
    'status'      => trim((string) ($_GET['status'] ?? '')),
    'cod_op'      => trim((string) ($_GET['cod_op'] ?? '')),
    'cliente'     => trim((string) ($_GET['cliente'] ?? '')),
    'produto'     => trim((string) ($_GET['produto'] ?? '')),
    'planejamento' => trim((string) ($_GET['planejamento'] ?? '')),
];
if (!in_array($filters['planejamento'], ['', 'plano', 'fora_plano', 'divergencia', 'atraso', 'sem_producao', 'finalizada', 'fora'], true)) {
    $filters['planejamento'] = '';
}

$pg = dbPG();

// ── AJAX: histórico completo de apontamentos de uma OP (painel lateral) ──────
if (($_GET['action'] ?? '') === 'detalhe_op') {
    header('Content-Type: application/json; charset=utf-8');
    if (!$pg) {
        echo json_encode(['error' => 'Não foi possível conectar ao banco de dados do ERP (PostgreSQL).']);
        exit;
    }
    $codProducao = (int) ($_GET['cod_producao'] ?? 0);
    $codProduto = (int) ($_GET['cod_produto'] ?? 0);
    try {
        $apontamentos = ($codProducao > 0 && $codProduto > 0) ? popFetchApontamentosOP($pg, $codProducao, $codProduto) : [];
        echo json_encode(['apontamentos' => $apontamentos], JSON_UNESCAPED_UNICODE);
    } catch (Throwable $e) {
        echo json_encode(['error' => $e->getMessage()]);
    }
    exit;
}

$error = '';
$avisoPlano = '';
$ops = [];
$contagens = ['PENDENTE' => 0, 'EM_PRODUCAO' => 0, 'ATRASADA' => 0, 'FINALIZADA' => 0];
$alertasQtd = array_fill_keys(array_keys(POP_ALERTAS), 0);
$noPlanoQtd = 0;

// Sem o plano a tela continua, só com os dados do Yzidro
$plano = [];
try {
    $plano = popFetchPlano();
} catch (Throwable $e) {
    error_log('[PAINEL_OPS] ' . $e->getMessage());
    $avisoPlano = 'Não foi possível ler o Planejamento de OPs; a tela mostra só os dados do Yzidro.';
}

if (!$pg) {
    $error = 'Não foi possível conectar ao banco de dados do ERP (PostgreSQL).';
} else {
    try {
        $ops = popFetchOPs($pg, $filters, $plano);
        $c = popFetchContagens($pg, $filters, $plano);
        $contagens = $c['status'];
        $alertasQtd = $c['alertas'];
        $noPlanoQtd = $c['plano'];
    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
}

// Dados do plano de cada linha, para a tabela e o painel lateral
foreach ($ops as &$row) {
    $planoOp = $plano[(int) $row['cod_producao']] ?? null;
    $row['plano'] = $planoOp;
    $row['alertas'] = array_values(array_filter(
        array_keys(POP_ALERTAS),
        static fn ($k) => (int) ($row['al_' . $k] ?? 0) === 1
    ));
    $row['link_calendario'] = $planoOp && $planoOp['aberto']
        ? '/pcp/agendamento?' . http_build_query(['mes' => substr($planoOp['proximo_dia'] ?? date('Y-m-d'), 0, 7), 'busca' => (int) $row['cod_producao']])
        : '';
}
unset($row);

$activeFiltersCount = count(array_filter([
    $filters['status'], $filters['cod_op'], $filters['cliente'], $filters['produto'], $filters['planejamento'],
], fn ($v) => $v !== ''));
$totalOPs = array_sum($contagens);
$totalAlertas = array_sum($alertasQtd);
// Planejar daqui grava pelo Planejamento de OPs: só para quem pode abrir aquela tela
$podePlanejar = dashPaginaPermitida('/pcp/reuniao', null, usuCodigo());

// Link da tela trocando filtros e mantendo os outros
function popLinkFiltro(array $filters, array $troca): string
{
    $q = array_filter(array_merge($filters, $troca), static fn ($v) => $v !== '');
    return popBaseUrl() . ($q ? '?' . http_build_query($q) : '');
}
function popLinkPlanejamento(array $filters, string $valor): string
{
    return popLinkFiltro($filters, ['planejamento' => $valor]);
}
// KPI de status: clicar filtra; clicar de novo no ativo tira o filtro
function popLinkStatus(array $filters, string $status): string
{
    return popLinkFiltro($filters, ['status' => $filters['status'] === $status ? '' : $status]);
}
?>
<!DOCTYPE html>
<html lang="pt-br" data-theme="<?= htmlspecialchars(dombagTema()) ?>">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Painel de OPs | DOMBAG</title>
<link rel="stylesheet" href="/public/css/unified_admin.css?v=20261210">
<?php require_once $_SERVER['DOCUMENT_ROOT'] . '/shared/app_icone.php'; appHeadTags(); ?>
<style>
  .kpi-grid-4 { display: grid; grid-template-columns: repeat(5, 1fr); gap: 14px; margin-bottom: 20px; }
  @media (max-width: 1100px) { .kpi-grid-4 { grid-template-columns: repeat(3, 1fr); } }
  @media (max-width: 700px) { .kpi-grid-4 { grid-template-columns: repeat(2, 1fr); } }
  a.kpi-card { text-decoration: none; color: inherit; cursor: pointer; transition: transform .15s, box-shadow .15s; }
  a.kpi-card:hover { transform: translateY(-2px); box-shadow: 0 6px 18px rgba(0,0,0,.25); }
  a.kpi-card.ativo { outline: 2px solid var(--blue-light); outline-offset: -2px; }

  .filter-card { background: var(--card-bg); border: 1px solid var(--border); border-radius: var(--radius); padding: 16px 18px; margin-bottom: 16px; }
  .filter-card-head { display: flex; align-items: center; justify-content: space-between; gap: 12px; cursor: pointer; user-select: none; }
  .filter-card-head h2 { font-size: 13px; font-weight: 600; display: flex; align-items: center; gap: 8px; }
  .filter-count-badge { font-size: 10.5px; font-weight: 700; padding: 2px 9px; border-radius: 20px; background: rgba(12,183,242,.12); color: var(--blue-light); }
  .filter-toggle-btn { width: 30px; height: 30px; border-radius: 8px; border: 1px solid var(--border); background: transparent; color: var(--text-muted); cursor: pointer; display: flex; align-items: center; justify-content: center; transition: background .15s, color .15s, transform .2s; flex-shrink: 0; }
  .filter-toggle-btn:hover { background: var(--card-hover); color: var(--text-primary); }
  .filter-toggle-btn svg { transition: transform .2s ease; }
  .filter-card.collapsed .filter-toggle-btn svg { transform: rotate(-90deg); }
  .filter-card-body { overflow: hidden; max-height: 300px; opacity: 1; margin-top: 16px; transition: max-height .25s ease, opacity .2s ease, margin .25s ease; }
  .filter-card.collapsed .filter-card-body { max-height: 0; opacity: 0; margin-top: 0; }
  .filter-grid { display: grid; grid-template-columns: 140px 140px 140px 200px 110px minmax(180px,1fr) minmax(160px,1fr); gap: 16px; align-items: end; }
  .filter-field { display: flex; flex-direction: column; gap: 6px; min-width: 0; }
  .filter-field label { font-size: 11px; font-weight: 600; text-transform: uppercase; letter-spacing: .05em; color: var(--text-muted); }
  .filter-field input, .filter-field select { height: 36px; padding: 0 10px; font-size: 12.5px; font-family: 'Encode Sans', 'Segoe UI', sans-serif; width: 100%; min-width: 0; }
  .filter-field select option { background: var(--blue-mid); }
  .filter-actions { margin-top: 16px; display: flex; gap: 12px; }
  @media (max-width: 1300px) { .filter-grid { grid-template-columns: repeat(3, 1fr); } }
  @media (max-width: 700px) { .filter-grid { grid-template-columns: 1fr 1fr; } }

  .pop-cod { color: var(--text-muted); font-size: 11px; white-space: nowrap; }
  .pop-imprimir { display: inline-flex; align-items: center; justify-content: center; width: 26px; height: 26px; margin-left: 4px; vertical-align: middle; border-radius: 6px; color: var(--blue-light); border: 1px solid transparent; }
  .pop-imprimir:hover, .pop-imprimir:focus-visible { border-color: var(--blue-light); background: rgba(12,183,242,.12); }
  .pop-drawer-print { display: inline-flex; align-items: center; gap: 6px; margin-left: auto; padding: 7px 12px; border-radius: 8px; background: var(--blue-accent, #007aa0); color: #fff; font-size: 13px; font-weight: 700; text-decoration: none; white-space: nowrap; }
  .pop-drawer-print:hover { filter: brightness(1.1); }

  /* Planejamento de OPs x Yzidro */
  .pop-alertas-bar { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; margin-bottom: 16px; font-size: 12px; color: var(--text-muted); }
  .pop-alerta-link { display: inline-flex; align-items: center; gap: 6px; padding: 5px 11px; border-radius: 20px; border: 1px solid rgba(245,158,11,.35); background: rgba(245,158,11,.08); color: var(--text-primary); text-decoration: none; font-weight: 600; }
  .pop-alerta-link b { color: var(--amber, #f59e0b); }
  .pop-alerta-link.ativo { border-color: var(--amber, #f59e0b); background: rgba(245,158,11,.2); }
  .pop-alerta-link.zero { opacity: .55; }
  .pop-alerta { display: inline-block; margin-top: 4px; padding: 2px 7px; border-radius: 6px; font-size: 10.5px; font-weight: 600; background: rgba(245,158,11,.14); color: var(--amber, #f59e0b); white-space: nowrap; }
  .pop-plano { display: flex; flex-direction: column; gap: 2px; font-size: 11.5px; min-width: 150px; }
  .pop-etapa { display: inline-flex; align-items: center; gap: 6px; font-weight: 600; color: var(--text-primary); }
  .pop-etapa i { width: 9px; height: 9px; border-radius: 50%; flex-shrink: 0; }
  .pop-plano small { color: var(--text-muted); font-size: 11px; }
  .pop-drawer-links { display: flex; gap: 8px; flex-wrap: wrap; margin-top: 10px; }
  .pop-drawer-links a { font-size: 12px; font-weight: 600; color: var(--blue-light); text-decoration: none; }
  .pop-drawer-alerta { padding: 9px 11px; border-radius: 8px; background: rgba(245,158,11,.1); border: 1px solid rgba(245,158,11,.3); font-size: 12px; margin-bottom: 8px; color: var(--text-primary); }
  .pop-drawer-alerta b { display: block; color: var(--amber, #f59e0b); margin-bottom: 2px; }
  .pop-planejar-btn { margin-top: 6px; padding: 4px 10px; border-radius: 6px; border: 1px solid var(--blue-light); background: rgba(12,183,242,.12); color: var(--blue-light); font-size: 11px; font-weight: 700; cursor: pointer; font-family: inherit; }
  .pop-planejar-btn:hover { background: rgba(12,183,242,.25); }
  .pop-modal-overlay { position: fixed; inset: 0; background: rgba(0,0,0,.55); display: none; align-items: center; justify-content: center; z-index: 400; padding: 16px; }
  .pop-modal-overlay.open { display: flex; }
  .pop-modal { background: var(--modal-bg, #152845); border: 1px solid var(--border); border-radius: var(--radius); width: 420px; max-width: 100%; padding: 20px; box-shadow: 0 16px 48px rgba(0,0,0,.45); }
  .pop-modal h3 { font-size: 15px; margin-bottom: 4px; color: var(--text-primary); }
  .pop-modal p { font-size: 12px; color: var(--text-muted); margin-bottom: 14px; }
  .pop-modal .filter-field { margin-bottom: 12px; }
  .pop-modal .filter-field small { font-size: 11px; color: var(--text-muted); }
  .pop-modal-acoes { display: flex; justify-content: flex-end; gap: 10px; margin-top: 6px; }
  .pop-row { cursor: pointer; }
  .pop-row:hover { background: var(--card-hover); }

  .pop-bar-wrap { display: flex; align-items: center; gap: 8px; min-width: 140px; }
  .pop-bar-bg { flex: 1; height: 6px; background: rgba(255,255,255,.07); border-radius: 3px; overflow: hidden; }
  .pop-bar-fill { height: 100%; border-radius: 3px; background: linear-gradient(90deg,#00c9a7,#00e5bf); }
  .pop-bar-fill.over { background: linear-gradient(90deg,#f59e0b,#fbbf24); }
  .pop-bar-pct { font-size: 11px; color: var(--text-muted); font-variant-numeric: tabular-nums; white-space: nowrap; }

  .pop-empty-row td { text-align: center; padding: 28px 16px; color: var(--text-muted); font-size: 12.5px; }

  /* ── Painel lateral (drawer) ─────────────────────────────────────────────── */
  .pop-drawer-overlay { position: fixed; inset: 0; background: rgba(0,0,0,.55); opacity: 0; pointer-events: none; transition: opacity .2s ease; z-index: 300; }
  .pop-drawer-overlay.open { opacity: 1; pointer-events: all; }
  .pop-drawer { position: fixed; top: 0; right: 0; height: 100vh; width: 400px; max-width: calc(100vw - 24px); background: var(--modal-bg); border-left: 1px solid var(--border); box-shadow: -12px 0 40px rgba(0,0,0,.45); transform: translateX(100%); transition: transform .25s ease; z-index: 301; display: flex; flex-direction: column; }
  .pop-drawer.open { transform: translateX(0); }
  .pop-drawer-head { padding: 18px 20px; border-bottom: 1px solid var(--border); display: flex; align-items: flex-start; justify-content: space-between; gap: 10px; flex-shrink: 0; }
  .pop-drawer-title { font-size: 15px; font-weight: 700; color: var(--text-primary); }
  .pop-drawer-sub { font-size: 11.5px; color: var(--text-muted); margin-top: 3px; }
  .pop-drawer-close { width: 30px; height: 30px; border-radius: 8px; border: 1px solid var(--border); background: transparent; color: var(--text-muted); cursor: pointer; display: flex; align-items: center; justify-content: center; flex-shrink: 0; }
  .pop-drawer-close:hover { background: var(--card-hover); color: var(--text-primary); }
  .pop-drawer-body { padding: 18px 20px; overflow-y: auto; flex: 1; }
  .pop-field-group { margin-bottom: 18px; }
  .pop-field-group-title { font-size: 10.5px; font-weight: 700; text-transform: uppercase; letter-spacing: .06em; color: var(--text-muted); margin-bottom: 8px; }
  .pop-field-row { display: flex; justify-content: space-between; align-items: center; gap: 10px; padding: 8px 0; border-bottom: 1px solid var(--border); }
  .pop-field-row:last-child { border-bottom: none; }
  .pop-field-label { font-size: 12px; color: var(--text-muted); }
  .pop-field-value { font-size: 12.5px; font-weight: 600; color: var(--text-primary); text-align: right; }
  .pop-progress { background: rgba(0,201,167,.08); border: 1px solid rgba(0,201,167,.25); border-radius: var(--radius); padding: 14px 16px; margin-bottom: 18px; }
  .pop-progress.over { background: rgba(245,158,11,.08); border-color: rgba(245,158,11,.25); }
  .pop-progress-header { display: flex; justify-content: space-between; align-items: baseline; margin-bottom: 8px; }
  .pop-progress-pct { font-size: 20px; font-weight: 700; color: var(--teal); }
  .pop-progress.over .pop-progress-pct { color: var(--amber); }
  .pop-progress-nums { font-size: 11.5px; color: var(--text-muted); margin-top: 6px; text-align: right; }

  .pop-apont-table { width: 100%; border-collapse: collapse; font-size: 11.5px; }
  .pop-apont-table th { text-align: left; padding: 7px 8px; color: var(--text-muted); font-weight: 600; font-size: 10px; text-transform: uppercase; border-bottom: 1px solid var(--border); white-space: nowrap; }
  .pop-apont-table td { padding: 7px 8px; border-bottom: 1px solid var(--border); color: var(--text-primary); }
  .pop-apont-table td.td-right { text-align: right; }
</style>
</head>
<body>
<div class="app-wrapper">
  <?php include $_SERVER['DOCUMENT_ROOT'] . '/shared/sidebar.php'; ?>

  <div class="main">
    <header class="topbar">
      <div class="topbar-left">
        <div class="page-title">
          <h1>Painel de OPs</h1>
          <p>Status e produção — dados do ERP</p>
        </div>
      </div>
    </header>

    <div class="content">

      <?php if ($error !== ''): ?>
        <div class="alert-error">
          <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
          <?= popEscape($error) ?>
        </div>
      <?php endif; ?>

      <!-- KPIs -->
      <div class="kpi-grid-4">
        <a class="kpi-card blue<?= $filters['status'] === '' && $filters['planejamento'] === '' ? ' ativo' : '' ?>" href="<?= popEscape(popLinkFiltro($filters, ['status' => '', 'planejamento' => ''])) ?>" title="Mostrar todas as OPs do período (tira os filtros de status e de planejamento)">
          <div class="kpi-header">
            <span class="kpi-label">Total no período</span>
            <div class="kpi-icon"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/></svg></div>
          </div>
          <div class="kpi-value"><?= number_format($totalOPs, 0, ',', '.') ?></div>
          <div class="kpi-footer">ordens de produção</div>
        </a>
        <a class="kpi-card amber<?= $filters['status'] === 'PENDENTE' ? ' ativo' : '' ?>" href="<?= popEscape(popLinkStatus($filters, 'PENDENTE')) ?>" title="<?= $filters['status'] === 'PENDENTE' ? 'Clique para tirar o filtro' : 'Mostrar só as OPs: Pendentes' ?>">
          <div class="kpi-header">
            <span class="kpi-label">Pendentes</span>
            <div class="kpi-icon"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg></div>
          </div>
          <div class="kpi-value"><?= number_format($contagens['PENDENTE'], 0, ',', '.') ?></div>
          <div class="kpi-footer">sem produção iniciada</div>
        </a>
        <a class="kpi-card teal<?= $filters['status'] === 'EM_PRODUCAO' ? ' ativo' : '' ?>" href="<?= popEscape(popLinkStatus($filters, 'EM_PRODUCAO')) ?>" title="<?= $filters['status'] === 'EM_PRODUCAO' ? 'Clique para tirar o filtro' : 'Mostrar só as OPs: Em Produção' ?>">
          <div class="kpi-header">
            <span class="kpi-label">Em Produção</span>
            <div class="kpi-icon"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><polygon points="5 3 19 12 5 21 5 3"/></svg></div>
          </div>
          <div class="kpi-value"><?= number_format($contagens['EM_PRODUCAO'], 0, ',', '.') ?></div>
          <div class="kpi-footer">com apontamento ou produção parcial</div>
        </a>
        <a class="kpi-card red<?= $filters['status'] === 'ATRASADA' ? ' ativo' : '' ?>" href="<?= popEscape(popLinkStatus($filters, 'ATRASADA')) ?>" title="<?= $filters['status'] === 'ATRASADA' ? 'Clique para tirar o filtro' : 'Mostrar só as OPs: Atrasadas' ?>">
          <div class="kpi-header">
            <span class="kpi-label">Atrasadas</span>
            <div class="kpi-icon"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/></svg></div>
          </div>
          <div class="kpi-value"><?= number_format($contagens['ATRASADA'], 0, ',', '.') ?></div>
          <div class="kpi-footer" title="Pela Entrega Esperada do Planejamento de OPs; sem plano, pela saída do pedido no Yzidro">entrega vencida, sem produção</div>
        </a>
        <a class="kpi-card amber<?= $filters['planejamento'] === 'divergencia' ? ' ativo' : '' ?>" href="<?= popEscape(popLinkPlanejamento($filters, $filters['planejamento'] === 'divergencia' ? '' : 'divergencia')) ?>" title="<?= $filters['planejamento'] === 'divergencia' ? 'Clique para tirar o filtro' : 'Mostrar só as OPs com divergência entre o Planejamento de OPs e o Yzidro' ?>">
          <div class="kpi-header">
            <span class="kpi-label">Plano x Yzidro</span>
            <div class="kpi-icon"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><polyline points="17 1 21 5 17 9"/><path d="M3 11V9a4 4 0 0 1 4-4h14"/><polyline points="7 23 3 19 7 15"/><path d="M21 13v2a4 4 0 0 1-4 4H3"/></svg></div>
          </div>
          <div class="kpi-value"><?= number_format($totalAlertas, 0, ',', '.') ?></div>
          <div class="kpi-footer">divergências · <?= number_format($noPlanoQtd, 0, ',', '.') ?> no planejamento</div>
        </a>
      </div>

      <?php if ($avisoPlano !== ''): ?>
        <div class="alert-error"><?= popEscape($avisoPlano) ?></div>
      <?php endif; ?>

      <!-- Divergências entre o Planejamento de OPs e o Yzidro -->
      <div class="pop-alertas-bar">
        <span>Plano x Yzidro:</span>
        <?php foreach (POP_ALERTAS as $alKey => [$alRot, $alExp]): ?>
          <a class="pop-alerta-link<?= $filters['planejamento'] === $alKey ? ' ativo' : '' ?><?= $alertasQtd[$alKey] === 0 ? ' zero' : '' ?>"
             href="<?= popEscape(popLinkPlanejamento($filters, $filters['planejamento'] === $alKey ? '' : $alKey)) ?>"
             title="<?= popEscape($alExp) ?>"><b><?= (int) $alertasQtd[$alKey] ?></b> <?= popEscape($alRot) ?></a>
        <?php endforeach; ?>
      </div>

      <!-- Filtros -->
      <div class="filter-card" id="filterCard">
        <div class="filter-card-head" id="filterCardHead">
          <h2>
            Filtros
            <?php if ($activeFiltersCount > 0): ?>
              <span class="filter-count-badge"><?= $activeFiltersCount ?> ativo<?= $activeFiltersCount !== 1 ? 's' : '' ?></span>
            <?php endif; ?>
          </h2>
          <button type="button" class="filter-toggle-btn" id="filterToggleBtn" title="Minimizar filtros">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="6 9 12 15 18 9"/></svg>
          </button>
        </div>
        <div class="filter-card-body" id="filterCardBody">
        <form method="get" action="<?= popEscape(popBaseUrl()) ?>">
          <div class="filter-grid">
            <div class="filter-field">
              <label for="emissao_ini">Emissão de</label>
              <input type="date" id="emissao_ini" name="emissao_ini" value="<?= popEscape($filters['emissao_ini']) ?>">
            </div>
            <div class="filter-field">
              <label for="emissao_fim">Emissão até</label>
              <input type="date" id="emissao_fim" name="emissao_fim" value="<?= popEscape($filters['emissao_fim']) ?>">
            </div>
            <div class="filter-field">
              <label for="status">Status</label>
              <select id="status" name="status">
                <option value="">Todos</option>
                <option value="PENDENTE" <?= $filters['status'] === 'PENDENTE' ? 'selected' : '' ?>>Pendente</option>
                <option value="EM_PRODUCAO" <?= $filters['status'] === 'EM_PRODUCAO' ? 'selected' : '' ?>>Em Produção</option>
                <option value="ATRASADA" <?= $filters['status'] === 'ATRASADA' ? 'selected' : '' ?>>Atrasada</option>
                <option value="FINALIZADA" <?= $filters['status'] === 'FINALIZADA' ? 'selected' : '' ?>>Finalizada</option>
              </select>
            </div>
            <div class="filter-field">
              <label for="planejamento">Planejamento</label>
              <select id="planejamento" name="planejamento">
                <?php foreach ([
                    ''             => 'Todas',
                    'plano'        => 'No Planejamento de OPs',
                    'fora_plano'   => 'Fora do planejamento',
                    'divergencia'  => 'Com divergência',
                ] + array_map(static fn ($a) => '· ' . $a[0], POP_ALERTAS) as $plVal => $plRot): ?>
                  <option value="<?= popEscape($plVal) ?>" <?= $filters['planejamento'] === $plVal ? 'selected' : '' ?>><?= popEscape($plRot) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="filter-field">
              <label for="cod_op">Cód. OP</label>
              <input type="number" id="cod_op" name="cod_op" value="<?= popEscape($filters['cod_op']) ?>" placeholder="Ex.: 3066">
            </div>
            <div class="filter-field">
              <label for="cliente">Cliente</label>
              <input type="text" id="cliente" name="cliente" value="<?= popEscape($filters['cliente']) ?>" placeholder="Nome do cliente">
            </div>
            <div class="filter-field">
              <label for="produto">Produto</label>
              <input type="text" id="produto" name="produto" value="<?= popEscape($filters['produto']) ?>" placeholder="Ex.: Big Bag">
            </div>
          </div>
          <div class="filter-actions">
            <button type="submit" class="btn-refresh">Filtrar</button>
            <a href="<?= popEscape(popBaseUrl()) ?>" class="icon-btn" title="Limpar filtros" style="text-decoration:none;width:auto;padding:0 12px;font-size:13px;font-weight:600;">Limpar</a>
          </div>
        </form>
        </div>
      </div>

      <!-- Tabela -->
      <div class="panel-table">
        <div class="panel-header">
          <span class="panel-title">Ordens de Produção</span>
          <span class="source-badge src-erp">ERP</span>
        </div>
        <div class="table-wrap">
          <table class="tabela-cards">
            <thead>
              <tr>
                <th>Status</th>
                <th data-destaque>Cód. OP</th>
                <th>Emissão</th>
                <th title="Saída do pedido no Yzidro: a real, se o pedido já foi faturado; senão, a previsão de saída">Entrega</th>
                <th title="Etapa, Entrega Esperada, início e dias agendados no Planejamento de OPs">Planejamento</th>
                <th data-destaque>Cliente</th>
                <th data-destaque>Produto</th>
                <th class="td-right">Qtd. Pedido</th>
                <th data-destaque>Progresso</th>
              </tr>
            </thead>
            <tbody>
              <?php if (!$ops): ?>
                <tr>
                  <td colspan="9">
                    <div class="td-muted" style="padding:24px;text-align:center;">Nenhuma OP encontrada com os filtros informados.</div>
                  </td>
                </tr>
              <?php else: ?>
                <?php foreach ($ops as $row):
                    $produzida = (float) ($row['qtd_produzida_real'] ?? 0);
                    $pedido = (float) ($row['qtd_pedido'] ?? 0);
                    $pct = $pedido > 0 ? round(($produzida / $pedido) * 100) : 0;
                    $over = $pct > 100;
                    $fillPct = min(100, $pct);
                    [$stLabel, $stClass] = popStatusLabel((string) ($row['status_calc'] ?? ''));
                ?>
                  <tr class="pop-row" data-op="<?= popEscape(json_encode($row, JSON_UNESCAPED_UNICODE)) ?>">
                    <td>
                      <span class="status-pill <?= $stClass ?>"><?= popEscape($stLabel) ?></span>
                      <?php foreach ($row['alertas'] as $alKey): ?>
                        <br><span class="pop-alerta" title="<?= popEscape(POP_ALERTAS[$alKey][1]) ?>"><?= popEscape(POP_ALERTAS[$alKey][0]) ?></span>
                      <?php endforeach; ?>
                      <?php if ($podePlanejar && in_array('fora', $row['alertas'], true)): ?>
                        <br><button type="button" class="pop-planejar-btn" data-planejar title="Adicionar esta OP ao Planejamento de OPs com as datas do Yzidro">+ Planejar</button>
                      <?php endif; ?>
                    </td>
                    <td class="pop-cod"><?= popEscape($row['cod_producao'] ?? '—') ?><?php if (!empty($row['cod_producao'])): ?>
                      <a class="pop-imprimir" href="/pcp/painel-ops/imprimir?op=<?= (int) $row['cod_producao'] ?>" target="_blank" rel="noopener" title="Imprimir a OP <?= (int) $row['cod_producao'] ?>" aria-label="Imprimir a OP <?= (int) $row['cod_producao'] ?>"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M6 9V2h12v7"/><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><rect x="6" y="14" width="12" height="8"/></svg></a>
                    <?php endif; ?></td>
                    <td><?= popEscape(popFmtDate($row['data_emissao'] ?? '')) ?></td>
                    <td title="<?= $row['data_entrega'] ? ($row['ped_faturado'] === 't' ? 'Saiu (pedido faturado no Yzidro)' : ($row['ped_saida'] ? 'Previsão de saída no Yzidro' : 'Entrega da OP no Yzidro (OP sem pedido)')) : '' ?>"><?= popEscape(popFmtDate($row['data_entrega'] ?? '')) ?></td>
                    <td>
                      <?php $pl = $row['plano']; if ($pl && $pl['aberto']): ?>
                        <div class="pop-plano">
                          <span class="pop-etapa"><i style="background:<?= popEscape($pl['etapa_cor']) ?>"></i><?= popEscape($pl['etapa'] ?? 'Sem etapa') ?></span>
                          <small>Esperada <?= popEscape(popFmtDate($pl['entrega_esp'])) ?> · Início <?= popEscape(popFmtDate($pl['inicio'])) ?></small>
                          <small><?= $pl['dias_agendados'] ? $pl['dias_agendados'] . ' dia' . ($pl['dias_agendados'] > 1 ? 's' : '') . ' agendado' . ($pl['dias_agendados'] > 1 ? 's' : '') : 'Falta agendar' ?></small>
                        </div>
                      <?php elseif ($pl): ?>
                        <span class="td-muted">Finalizada no plano</span>
                      <?php else: ?>
                        <span class="td-muted">Fora do planejamento</span>
                      <?php endif; ?>
                    </td>
                    <td><?= popEscape($row['cliente'] ?? '—') ?></td>
                    <td><?= popEscape($row['produto'] ?? '—') ?></td>
                    <td class="td-right"><?= number_format($pedido, 0, ',', '.') ?></td>
                    <td>
                      <div class="pop-bar-wrap">
                        <div class="pop-bar-bg"><div class="pop-bar-fill<?= $over ? ' over' : '' ?>" style="width:<?= $fillPct ?>%"></div></div>
                        <span class="pop-bar-pct"><?= $pct ?>%</span>
                      </div>
                    </td>
                  </tr>
                <?php endforeach; ?>
              <?php endif; ?>
            </tbody>
          </table>
        </div>
      </div>

    </div><!-- /content -->
  </div><!-- /main -->
</div><!-- /app-wrapper -->

<!-- Painel lateral de detalhes -->
<div class="pop-drawer-overlay" id="popDrawerOverlay"></div>
<div class="pop-drawer" id="popDrawer">
  <div class="pop-drawer-head">
    <div>
      <div class="pop-drawer-title" id="popDrawerTitle">—</div>
      <div class="pop-drawer-sub" id="popDrawerSub">—</div>
    </div>
    <a class="pop-drawer-print" id="popDrawerPrint" href="#" target="_blank" rel="noopener" title="Abre as folhas da OP para imprimir: materiais, corte, impressão com a arte do Trello e qualidade">
      <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M6 9V2h12v7"/><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><rect x="6" y="14" width="12" height="8"/></svg>
      Imprimir OP
    </a>
    <button type="button" class="pop-drawer-close" id="popDrawerClose" title="Fechar">
      <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
    </button>
  </div>
  <div class="pop-drawer-body" id="popDrawerBody"></div>
</div>

<?php if ($podePlanejar): ?>
<!-- Planejar OP que está produzindo fora do plano -->
<div class="pop-modal-overlay" id="popPlanejarOverlay">
  <form class="pop-modal" id="popPlanejarForm">
    <h3 id="popPlanejarTitulo">Planejar OP</h3>
    <p id="popPlanejarSub">Adiciona a OP ao Planejamento de OPs. As datas vêm do Yzidro; ajuste se precisar.</p>
    <input type="hidden" name="prod_codigo" id="popPlanejarOp">
    <div class="filter-field">
      <label for="popPlanejarEntrega">Entrega esperada</label>
      <input type="date" id="popPlanejarEntrega" name="data_entrega_esperada" required>
      <small id="popPlanejarEntregaOrigem"></small>
    </div>
    <div class="filter-field">
      <label for="popPlanejarInicio">Início da produção</label>
      <input type="date" id="popPlanejarInicio" name="data_inicio_producao">
      <small id="popPlanejarInicioOrigem"></small>
    </div>
    <div class="pop-modal-acoes">
      <button type="button" class="icon-btn" id="popPlanejarCancelar" style="width:auto;padding:0 14px;font-size:13px;font-weight:600;">Cancelar</button>
      <button type="submit" class="btn-refresh" id="popPlanejarSalvar">Adicionar ao planejamento</button>
    </div>
  </form>
</div>
<?php endif; ?>

<script>
const STATUS_MAP = {
  PENDENTE:    ['Pendente', 'warn'],
  EM_PRODUCAO: ['Em Produção', 'ok'],
  ATRASADA:    ['Atrasada', 'danger'],
  FINALIZADA:  ['Finalizada', 'info'],
};
const POP_ALERTAS = <?= json_encode(POP_ALERTAS, JSON_UNESCAPED_UNICODE) ?>;
const POP_PODE_PLANEJAR = <?= $podePlanejar ? 'true' : 'false' ?>;
const AT_STATUS_MAP = {
  A:  ['Em Andamento', 'info'],
  S:  ['Setup', 'warn'],   // preparando a máquina (impressão, corte)
  EP: ['Em Produção', 'ok'],
  P:  ['Pausado', 'warn'],
  F:  ['Finalizado', 'info'],
  C:  ['Cancelado', 'danger'],
};

function popEsc(v) {
  return String(v ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
}
function popFmtDate(v) {
  if (!v) return '—';
  // Data sem hora seria lida em UTC e mostraria o dia anterior
  const d = new Date(/^\d{4}-\d{2}-\d{2}$/.test(v) ? v + 'T00:00:00' : v.replace(' ', 'T'));
  if (isNaN(d.getTime())) return v;
  return d.toLocaleDateString('pt-BR');
}
function popFmtDateTime(v) {
  if (!v) return '—';
  const d = new Date(v.replace(' ', 'T'));
  if (isNaN(d.getTime())) return v;
  return d.toLocaleString('pt-BR', { day: '2-digit', month: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit' });
}
function popStatusPill(status) {
  const [label, cls] = STATUS_MAP[status] || [status || '—', 'info'];
  return `<span class="status-pill ${cls}">${label}</span>`;
}
function popAtStatusPill(status) {
  const s = (status || '').trim();
  if (!s) return '—';
  const [label, cls] = AT_STATUS_MAP[s] || [s, 'info'];
  return `<span class="status-pill ${cls}">${label}</span>`;
}

function popPlanoHtml(op) {
  const pl = op.plano;
  if (!pl) return '<div class="td-muted">Esta OP não está no Planejamento de OPs.</div>'
    + (POP_PODE_PLANEJAR && (op.alertas || []).includes('fora') ? '<button type="button" class="pop-planejar-btn" id="popPlanejarDrawer">+ Planejar com as datas do Yzidro</button>' : '');
  if (!pl.aberto) return '<div class="td-muted">Já foi marcada como finalizada no Planejamento de OPs.</div>';
  const dias = Number(pl.dias_agendados || 0);
  return `
    <div class="pop-field-row"><span class="pop-field-label">Etapa</span><span class="pop-field-value"><span class="pop-etapa"><i style="background:${popEsc(pl.etapa_cor)}"></i>${popEsc(pl.etapa || 'Sem etapa')}</span></span></div>
    <div class="pop-field-row"><span class="pop-field-label">Entrega Esperada</span><span class="pop-field-value">${popFmtDate(pl.entrega_esp)}</span></div>
    <div class="pop-field-row"><span class="pop-field-label">Início da produção</span><span class="pop-field-value">${popFmtDate(pl.inicio)}</span></div>
    <div class="pop-field-row"><span class="pop-field-label">Agendamento</span><span class="pop-field-value">${dias ? dias + (dias > 1 ? ' dias' : ' dia') + (pl.proximo_dia ? ' · próximo ' + popFmtDate(pl.proximo_dia) : '') : 'Falta agendar'}</span></div>
    <div class="pop-drawer-links">
      <a href="/pcp/reuniao">Abrir o Planejamento de OPs</a>
      ${op.link_calendario ? `<a href="${popEsc(op.link_calendario)}">Ver no calendário</a>` : ''}
    </div>`;
}

function abrirDetalheOP(op) {
  window.popOpAberta = op;
  document.getElementById('popDrawerTitle').textContent = 'OP ' + op.cod_producao;
  document.getElementById('popDrawerSub').textContent = op.produto || '—';
  document.getElementById('popDrawerPrint').href = '/pcp/painel-ops/imprimir?op=' + encodeURIComponent(op.cod_producao);

  const produzida = Number(op.qtd_produzida_real || 0);
  const pedido = Number(op.qtd_pedido || 0);
  const pct = pedido > 0 ? Math.round((produzida / pedido) * 100) : 0;
  const over = pct > 100;
  const sacaria = Number(op.grp_codigo) === <?= PROD_GRP_SACARIA ?>;

  document.getElementById('popDrawerBody').innerHTML = `
    <div class="pop-progress${over ? ' over' : ''}">
      <div class="pop-progress-header">
        <span class="pop-field-label">Progresso da OP</span>
        <span class="pop-progress-pct">${pedido > 0 ? pct + '%' : '—'}</span>
      </div>
      <div class="pop-bar-bg" style="height:8px;"><div class="pop-bar-fill${over ? ' over' : ''}" style="width:${Math.min(100, pct)}%"></div></div>
      <div class="pop-progress-nums">${sacaria ? 'Sacarias prontas' : 'Bags prontos'}: <strong>${produzida.toLocaleString('pt-BR')}</strong> / Pedido: <strong>${pedido.toLocaleString('pt-BR')}</strong></div>
      <div class="pop-progress-nums td-muted">${sacaria ? 'Conta o Corte; sem Corte apontado, o fechamento da OP no ERP.' : 'Conta a Análise, última etapa do bag.'}</div>
    </div>

    ${(op.alertas || []).map(k => POP_ALERTAS[k] ? `<div class="pop-drawer-alerta"><b>${popEsc(POP_ALERTAS[k][0])}</b>${popEsc(POP_ALERTAS[k][1])}</div>` : '').join('')}

    <div class="pop-field-group">
      <div class="pop-field-group-title">Planejamento de OPs</div>
      ${popPlanoHtml(op)}
    </div>

    <div class="pop-field-group">
      <div class="pop-field-group-title">Status</div>
      <div class="pop-field-row"><span class="pop-field-label">Situação</span><span class="pop-field-value">${popStatusPill(op.status_calc)}</span></div>
      <div class="pop-field-row"><span class="pop-field-label">Emissão</span><span class="pop-field-value">${popFmtDate(op.data_emissao)}</span></div>
      <div class="pop-field-row"><span class="pop-field-label">Entrega</span><span class="pop-field-value">${op.data_entrega ? popFmtDate(op.data_entrega) + (op.ped_faturado === 't' ? ' (saiu)' : (op.ped_saida ? ' (previsão de saída)' : ' (entrega da OP)')) : '—'}</span></div>
      <div class="pop-field-row"><span class="pop-field-label">Finalização</span><span class="pop-field-value">${popFmtDateTime(op.data_finaliza)}</span></div>
    </div>

    <div class="pop-field-group">
      <div class="pop-field-group-title">Cliente e Produto</div>
      <div class="pop-field-row"><span class="pop-field-label">Cliente</span><span class="pop-field-value">${popEsc(op.cliente)} (${popEsc(op.cod_cliente)})</span></div>
      <div class="pop-field-row"><span class="pop-field-label">Produto</span><span class="pop-field-value">${popEsc(op.produto)}</span></div>
      <div class="pop-field-row"><span class="pop-field-label">Tamanho</span><span class="pop-field-value">${popEsc(op.tamanho || '—')}</span></div>
      <div class="pop-field-row"><span class="pop-field-label">Unidade</span><span class="pop-field-value">${popEsc(op.unidade || '—')}</span></div>
      <div class="pop-field-row"><span class="pop-field-label">Pedido de Venda</span><span class="pop-field-value">${popEsc(op.venda_ref || '—')}</span></div>
    </div>

    <div class="pop-field-group">
      <div class="pop-field-group-title">Apontamentos (todos os funcionários)</div>
      <div id="popApontamentosList" class="pop-drawer-loading">Carregando...</div>
    </div>
  `;

  abrirDrawer();

  fetch(`?action=detalhe_op&cod_producao=${op.cod_producao}&cod_produto=${op.cod_produto}`, { headers: { 'X-Requested-With': 'XMLHttpRequest' } })
    .then(r => r.json())
    .then(data => {
      const el = document.getElementById('popApontamentosList');
      if (!el) return; // usuário já fechou/trocou o painel
      const lista = data.apontamentos || [];
      if (!lista.length) {
        el.innerHTML = '<div class="td-muted" style="padding:8px 0;">Nenhum apontamento registrado para esta OP.</div>';
        return;
      }
      el.className = '';
      el.innerHTML = `
        <div style="overflow-x:auto;">
          <table class="pop-apont-table">
            <thead><tr><th>Operador</th><th>Etapa</th><th>Centro de Trabalho</th><th>Status</th><th class="td-right">${sacaria ? 'Sacarias' : 'Bags'}</th><th>Início</th><th>Fim</th></tr></thead>
            <tbody>
              ${lista.map(a => `
                <tr>
                  <td>${popEsc(a.fu_nome)}</td>
                  <td>${popEsc(a.etapa || '—')}</td>
                  <td class="td-muted">${popEsc(a.ct_descricao)}</td>
                  <td>${popAtStatusPill(a.oiap_status)}</td>
                  <td class="td-right">${Number(a.oiap_qtd_produzida || 0).toLocaleString('pt-BR')}</td>
                  <td class="td-nowrap">${popFmtDateTime(a.oiap_data_hora_inicio)}</td>
                  <td class="td-nowrap">${popFmtDateTime(a.oiap_data_hora_fim)}</td>
                </tr>
              `).join('')}
            </tbody>
          </table>
        </div>
      `;
    })
    .catch(() => {
      const el = document.getElementById('popApontamentosList');
      if (el) el.innerHTML = '<div class="td-muted" style="padding:8px 0;">Erro ao carregar apontamentos.</div>';
    });
}

function abrirDrawer() {
  document.getElementById('popDrawer').classList.add('open');
  document.getElementById('popDrawerOverlay').classList.add('open');
}
function fecharDrawer() {
  document.getElementById('popDrawer').classList.remove('open');
  document.getElementById('popDrawerOverlay').classList.remove('open');
}
document.getElementById('popDrawerClose').addEventListener('click', fecharDrawer);
document.getElementById('popDrawerOverlay').addEventListener('click', fecharDrawer);
document.addEventListener('keydown', e => { if (e.key === 'Escape') fecharDrawer(); });

document.querySelectorAll('.pop-row').forEach(row => {
  row.addEventListener('click', e => {
    if (e.target.closest('a')) return;   // link de imprimir abre em outra aba
    let op = {};
    try { op = JSON.parse(row.dataset.op || '{}'); } catch (e) { op = {}; }
    abrirDetalheOP(op);
  });
});

function popSetupCollapsible(cardId, headId, toggleId, storageKey) {
  const card = document.getElementById(cardId);
  const head = document.getElementById(headId);
  const toggle = document.getElementById(toggleId);
  if (!card || !head || !toggle) return;
  function setCollapsed(collapsed) {
    card.classList.toggle('collapsed', collapsed);
    localStorage.setItem(storageKey, collapsed ? '1' : '0');
  }
  setCollapsed(localStorage.getItem(storageKey) === '1');
  head.addEventListener('click', () => setCollapsed(!card.classList.contains('collapsed')));
}
popSetupCollapsible('filterCard', 'filterCardHead', 'filterToggleBtn', 'pop_filtros_colapsados');

// ── Planejar OP produzindo fora do plano: grava pelo Planejamento de OPs ──────
// Entrega esperada = saída do pedido no Yzidro; início = dia do primeiro apontamento.
function popAbrirPlanejar(op) {
  const ov = document.getElementById('popPlanejarOverlay');
  if (!ov) return;
  const entrega = String(op.data_entrega || '').slice(0, 10);
  const inicio = String(op.primeiro_apontamento || '').slice(0, 10);
  document.getElementById('popPlanejarTitulo').textContent = 'Planejar OP ' + op.cod_producao;
  document.getElementById('popPlanejarSub').textContent = (op.cliente || '') + (op.venda_ref ? ' · Pedido ' + op.venda_ref : '');
  document.getElementById('popPlanejarOp').value = op.cod_producao;
  document.getElementById('popPlanejarEntrega').value = entrega;
  document.getElementById('popPlanejarInicio').value = inicio;
  document.getElementById('popPlanejarEntregaOrigem').textContent = entrega
    ? (op.ped_faturado === 't' ? 'Saída do pedido no Yzidro (já faturado)' : (op.ped_saida ? 'Previsão de saída do pedido no Yzidro' : 'Entrega da OP no Yzidro'))
    : 'O Yzidro não tem data de saída para este pedido: informe a data.';
  document.getElementById('popPlanejarInicioOrigem').textContent = inicio ? 'Dia do primeiro apontamento da OP no Yzidro' : '';
  const btn = document.getElementById('popPlanejarSalvar');
  btn.disabled = false;
  btn.textContent = 'Adicionar ao planejamento';
  ov.classList.add('open');
}
function popFecharPlanejar() {
  const ov = document.getElementById('popPlanejarOverlay');
  if (ov) ov.classList.remove('open');
}
if (document.getElementById('popPlanejarForm')) {
  document.getElementById('popPlanejarCancelar').addEventListener('click', popFecharPlanejar);
  document.getElementById('popPlanejarOverlay').addEventListener('click', e => { if (e.target.id === 'popPlanejarOverlay') popFecharPlanejar(); });
  document.addEventListener('keydown', e => { if (e.key === 'Escape') popFecharPlanejar(); });
  document.getElementById('popPlanejarForm').addEventListener('submit', e => {
    e.preventDefault();
    const btn = document.getElementById('popPlanejarSalvar');
    const body = new URLSearchParams(new FormData(e.target));
    body.set('action', 'adicionar');
    btn.disabled = true;
    btn.textContent = 'Adicionando...';
    fetch('/pcp/reuniao?action=adicionar', {
      method: 'POST',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded', 'X-Requested-With': 'XMLHttpRequest' },
      body: body.toString(),
    })
      .then(r => r.json())
      .then(data => {
        if (data.error) throw new Error(data.error);
        window.location.reload();
      })
      .catch(err => {
        alert(err && err.message && !/JSON/i.test(err.message) ? err.message : 'Não foi possível adicionar a OP ao Planejamento de OPs.');
        btn.disabled = false;
        btn.textContent = 'Adicionar ao planejamento';
      });
  });
  // Botão na linha (não abre o painel lateral) e no painel lateral
  document.querySelectorAll('[data-planejar]').forEach(b => b.addEventListener('click', e => {
    e.stopPropagation();
    let op = {};
    try { op = JSON.parse(b.closest('tr').dataset.op || '{}'); } catch (x) { op = {}; }
    popAbrirPlanejar(op);
  }));
  document.getElementById('popDrawerBody').addEventListener('click', e => {
    if (e.target.id === 'popPlanejarDrawer' && window.popOpAberta) { fecharDrawer(); popAbrirPlanejar(window.popOpAberta); }
  });
}
</script>
</body>
</html>
