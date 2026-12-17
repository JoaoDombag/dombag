<?php
declare(strict_types=1);

// ══════════════════════════════════════════════════════════════
//  DOMBAG — Dashboard de Vendas: consultas ao ERP Yzidro (PostgreSQL)
//
//  Vendido   = pedido de venda (VEN_STATUS 'V') emitido no período (VEN_DATA),
//              fora Em Digitação (2) e Cancelado (13). Valor = VEN_TOTAL.
//  Finalizado = mesmos critérios do Histórico de Pedidos Finalizados:
//              EST_CODIGO 14, modelos 2,3,9,10,11,12 fora, pela DATA_FINALIZA,
//              devolução (VEN_STATUS 'D') com sinal negativo. Não é NF-e.
//  Orçamento = VEN_STATUS 'O' emitido no período, fora 2 e 13.
//  Carteira  = pedido de venda ainda não finalizado (fora 2, 13 e 14) emitido
//              nos últimos 12 meses; pedidos mais antigos parados em "Aprovado"
//              são resíduo do ERP e ficam de fora.
//
//  $re: códigos de representante (int[]) ou null = todos.
// ══════════════════════════════════════════════════════════════

const DV_WHERE_VENDIDO = "V.EMP_CODIGO = 1
       AND V.VEN_STATUS = 'V'
       AND V.EST_CODIGO NOT IN (2, 13)";

const DV_WHERE_FINALIZADO = "V.EMP_CODIGO = 1
       AND V.EST_CODIGO IN (14)
       AND V.VEN_MODELO_VENDA NOT IN (2, 3, 9, 10, 11, 12)";

const DV_SINAL = "CASE WHEN V.VEN_STATUS = 'D' THEN -1 ELSE 1 END";

// Mesma regra de Bag/Sacaria do Histórico de Pedidos Finalizados.
const DV_TIPO_PRODUTO = "CASE WHEN UPPER(VV.PRODUTO) LIKE '%SACARIA%' OR UPPER(VV.PRODUTO) LIKE '%SACO%' THEN 'Sacaria'
            WHEN UPPER(VV.PRODUTO) LIKE '%BIG BAG%' OR UPPER(VV.PRODUTO) LIKE '%BIGBAG%'
              OR UPPER(VV.PRODUTO) ~ '(^|[^A-Z])BAG([^A-Z]|$)' THEN 'Bag'
            ELSE 'Outros' END";

function dvConsulta($pg, string $sql, array $params): array
{
    $r = @pg_query_params($pg, $sql, $params);
    if (!$r) {
        throw new RuntimeException('Não foi possível consultar o ERP: ' . pg_last_error($pg));
    }
    $linhas = pg_fetch_all($r) ?: [];
    pg_free_result($r);
    return $linhas;
}

function dvPGArray(?array $ints): ?string
{
    return $ints === null ? null : '{' . implode(',', array_map('intval', $ints)) . '}';
}

// Representantes que limitam o usuário (shared/representante.php).
function dvRepresentantesDoUsuario($pg, int $uid): array
{
    require_once $_SERVER['DOCUMENT_ROOT'] . '/shared/representante.php';
    return repDoUsuario($pg, $uid);
}

// Representantes com pedido de venda nos últimos 2 anos (para o filtro).
function dvRepresentantesAtivos($pg): array
{
    return dvConsulta($pg, "SELECT DISTINCT R.RE_CODIGO AS re_codigo, R.RE_NOME AS re_nome
                              FROM VENDAS V JOIN REPRESENTANTES R ON R.RE_CODIGO = V.RE_CODIGO
                             WHERE " . DV_WHERE_VENDIDO . " AND V.VEN_DATA >= CURRENT_DATE - INTERVAL '2 years'
                             ORDER BY R.RE_NOME", []);
}

// Período de comparação.
// Começando no dia 1: os mesmos dias, N meses antes (N = meses abrangidos).
//   01/12–14/12 → 01/11–14/11; novembro inteiro → outubro inteiro; 01/01–14/12 → ano anterior.
// Senão: o mesmo número de dias, terminando na véspera do início.
function dvPeriodoAnterior(string $ini, string $fim): array
{
    $i = new DateTimeImmutable($ini);
    $f = new DateTimeImmutable($fim);
    if ($i->format('j') === '1') {
        $meses = ((int) $f->format('Y') - (int) $i->format('Y')) * 12 + (int) $f->format('n') - (int) $i->format('n') + 1;
        $iniAnt = $i->modify("-{$meses} months");
        $mesFim = $f->modify('first day of this month')->modify("-{$meses} months");
        $fimMes = $f->format('Y-m-d') === $f->modify('last day of this month')->format('Y-m-d');
        $dia    = min((int) $f->format('j'), (int) $mesFim->format('t'));
        $fimAnt = $fimMes ? $mesFim->modify('last day of this month') : $mesFim->setDate((int) $mesFim->format('Y'), (int) $mesFim->format('n'), $dia);
        return [$iniAnt->format('Y-m-d'), $fimAnt->format('Y-m-d')];
    }
    $dias = (int) $i->diff($f)->days + 1;
    $fimAnt = $i->modify('-1 day');
    return [$fimAnt->modify('-' . ($dias - 1) . ' days')->format('Y-m-d'), $fimAnt->format('Y-m-d')];
}

function dvVendido($pg, string $ini, string $fim, ?array $re): array
{
    $l = dvConsulta($pg, "
        SELECT COUNT(*)                         AS pedidos
              ,COALESCE(SUM(V.VEN_TOTAL), 0)    AS valor
              ,COUNT(DISTINCT V.CLI_CODIGO)     AS clientes
          FROM VENDAS V
         WHERE " . DV_WHERE_VENDIDO . "
           AND V.VEN_DATA >= $1::date AND V.VEN_DATA < $2::date + 1
           AND ($3::int[] IS NULL OR V.RE_CODIGO = ANY($3::int[]))
    ", [$ini, $fim, dvPGArray($re)])[0] ?? [];
    return ['pedidos' => (int) ($l['pedidos'] ?? 0), 'valor' => (float) ($l['valor'] ?? 0), 'clientes' => (int) ($l['clientes'] ?? 0)];
}

function dvFinalizado($pg, string $ini, string $fim, ?array $re): array
{
    $l = dvConsulta($pg, "
        SELECT COUNT(*)                                         AS pedidos
              ,COALESCE(SUM(" . DV_SINAL . " * V.VEN_TOTAL), 0) AS valor
          FROM VENDAS V
         WHERE " . DV_WHERE_FINALIZADO . "
           AND V.DATA_FINALIZA >= $1::date AND V.DATA_FINALIZA < $2::date + 1
           AND ($3::int[] IS NULL OR V.RE_CODIGO = ANY($3::int[]))
    ", [$ini, $fim, dvPGArray($re)])[0] ?? [];
    return ['pedidos' => (int) ($l['pedidos'] ?? 0), 'valor' => (float) ($l['valor'] ?? 0)];
}

function dvOrcamentos($pg, string $ini, string $fim, ?array $re): array
{
    $l = dvConsulta($pg, "
        SELECT COUNT(*) AS qtd, COALESCE(SUM(V.VEN_TOTAL), 0) AS valor
          FROM VENDAS V
         WHERE V.EMP_CODIGO = 1 AND V.VEN_STATUS = 'O' AND V.EST_CODIGO NOT IN (2, 13)
           AND V.VEN_DATA >= $1::date AND V.VEN_DATA < $2::date + 1
           AND ($3::int[] IS NULL OR V.RE_CODIGO = ANY($3::int[]))
    ", [$ini, $fim, dvPGArray($re)])[0] ?? [];
    return ['qtd' => (int) ($l['qtd'] ?? 0), 'valor' => (float) ($l['valor'] ?? 0)];
}

function dvCarteira($pg, ?array $re): array
{
    $l = dvConsulta($pg, "
        SELECT COUNT(*) AS pedidos, COALESCE(SUM(V.VEN_TOTAL), 0) AS valor
          FROM VENDAS V
         WHERE " . DV_WHERE_VENDIDO . " AND V.EST_CODIGO <> 14
           AND V.VEN_DATA >= CURRENT_DATE - INTERVAL '12 months'
           AND ($1::int[] IS NULL OR V.RE_CODIGO = ANY($1::int[]))
    ", [dvPGArray($re)])[0] ?? [];
    return ['pedidos' => (int) ($l['pedidos'] ?? 0), 'valor' => (float) ($l['valor'] ?? 0)];
}

// Últimos 12 meses (incluindo o mês de $fim): vendido por emissão e finalizado por saída.
function dvSerieMensal($pg, string $fim, ?array $re): array
{
    $ultimo   = (new DateTimeImmutable($fim))->modify('first day of this month');
    $primeiro = $ultimo->modify('-11 months');
    $ate      = $ultimo->modify('last day of this month')->format('Y-m-d');
    $params   = [$primeiro->format('Y-m-d'), $ate, dvPGArray($re)];

    $vend = dvConsulta($pg, "
        SELECT TO_CHAR(V.VEN_DATA, 'YYYY-MM') AS mes, COALESCE(SUM(V.VEN_TOTAL), 0) AS valor
          FROM VENDAS V
         WHERE " . DV_WHERE_VENDIDO . "
           AND V.VEN_DATA >= $1::date AND V.VEN_DATA < $2::date + 1
           AND ($3::int[] IS NULL OR V.RE_CODIGO = ANY($3::int[]))
         GROUP BY 1", $params);
    $fin = dvConsulta($pg, "
        SELECT TO_CHAR(V.DATA_FINALIZA, 'YYYY-MM') AS mes, COALESCE(SUM(" . DV_SINAL . " * V.VEN_TOTAL), 0) AS valor
          FROM VENDAS V
         WHERE " . DV_WHERE_FINALIZADO . "
           AND V.DATA_FINALIZA >= $1::date AND V.DATA_FINALIZA < $2::date + 1
           AND ($3::int[] IS NULL OR V.RE_CODIGO = ANY($3::int[]))
         GROUP BY 1", $params);

    $mapV = array_column($vend, 'valor', 'mes');
    $mapF = array_column($fin, 'valor', 'mes');
    $nomes = ['jan', 'fev', 'mar', 'abr', 'mai', 'jun', 'jul', 'ago', 'set', 'out', 'nov', 'dez'];
    $serie = ['labels' => [], 'vendido' => [], 'finalizado' => []];
    for ($m = $primeiro; $m <= $ultimo; $m = $m->modify('+1 month')) {
        $k = $m->format('Y-m');
        $serie['labels'][]     = $nomes[(int) $m->format('n') - 1] . '/' . $m->format('y');
        $serie['vendido'][]    = round((float) ($mapV[$k] ?? 0), 2);
        $serie['finalizado'][] = round((float) ($mapF[$k] ?? 0), 2);
    }
    return $serie;
}

function dvPorRepresentante($pg, string $ini, string $fim, ?array $re): array
{
    return dvConsulta($pg, "
        SELECT COALESCE(R.RE_NOME, '(sem representante)') AS nome
              ,COUNT(*)                                   AS pedidos
              ,COUNT(DISTINCT V.CLI_CODIGO)               AS clientes
              ,COALESCE(SUM(V.VEN_TOTAL), 0)              AS valor
          FROM VENDAS V
          LEFT JOIN REPRESENTANTES R ON R.RE_CODIGO = V.RE_CODIGO
         WHERE " . DV_WHERE_VENDIDO . "
           AND V.VEN_DATA >= $1::date AND V.VEN_DATA < $2::date + 1
           AND ($3::int[] IS NULL OR V.RE_CODIGO = ANY($3::int[]))
         GROUP BY 1 ORDER BY 4 DESC", [$ini, $fim, dvPGArray($re)]);
}

function dvTopClientes($pg, string $ini, string $fim, ?array $re, int $limite = 10): array
{
    return dvConsulta($pg, "
        SELECT COALESCE(NULLIF(C.CLI_NOME_FANTASIA, ''), C.CLI_NOME, '(sem cliente)') AS nome
              ,COALESCE(C.CLI_CIDADE, '')    AS cidade
              ,COUNT(*)                      AS pedidos
              ,COALESCE(SUM(V.VEN_TOTAL), 0) AS valor
          FROM VENDAS V
          LEFT JOIN CLIENTES C ON C.CLI_CODIGO = V.CLI_CODIGO
         WHERE " . DV_WHERE_VENDIDO . "
           AND V.VEN_DATA >= $1::date AND V.VEN_DATA < $2::date + 1
           AND ($3::int[] IS NULL OR V.RE_CODIGO = ANY($3::int[]))
         GROUP BY V.CLI_CODIGO, 1, 2 ORDER BY 4 DESC LIMIT $4", [$ini, $fim, dvPGArray($re), $limite]);
}

// Bag x Sacaria pelos itens do pedido (valor dos itens, sem frete e impostos destacados).
function dvPorTipo($pg, string $ini, string $fim, ?array $re): array
{
    $linhas = dvConsulta($pg, "
        SELECT " . DV_TIPO_PRODUTO . "                AS tipo
              ,COUNT(DISTINCT V.VEN_COD_PEDIDO)      AS pedidos
              ,COALESCE(SUM(VV.QTD), 0)              AS pecas
              ,COALESCE(SUM(VV.TOTAL_PRODUTO), 0)    AS valor
          FROM VENDAS V
          JOIN VW_VENDAS VV ON VV.PEDIDO = V.VEN_COD_PEDIDO AND VV.EMP_CODIGO = 1 AND VV.OPERACAO_PEDIDO = 'V'
         WHERE " . DV_WHERE_VENDIDO . "
           AND V.VEN_DATA >= $1::date AND V.VEN_DATA < $2::date + 1
           AND ($3::int[] IS NULL OR V.RE_CODIGO = ANY($3::int[]))
         GROUP BY 1", [$ini, $fim, dvPGArray($re)]);
    $out = [];
    foreach (['Bag', 'Sacaria', 'Outros'] as $t) {
        $out[$t] = ['pedidos' => 0, 'pecas' => 0.0, 'valor' => 0.0];
    }
    foreach ($linhas as $l) {
        $out[$l['tipo']] = ['pedidos' => (int) $l['pedidos'], 'pecas' => (float) $l['pecas'], 'valor' => (float) $l['valor']];
    }
    return $out;
}
