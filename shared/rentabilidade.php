<?php
declare(strict_types=1);

// ══════════════════════════════════════════════════════════════════════════════
//  DOMBAG — Rentabilidade mensal por pedido (só leitura do Yzidro)
//
//  Metodologia aprovada no PDF "Otimização dos processos no Yzidro" (10/12/2026):
//    custo fixo mensal R$ 420.000 rateado pela receita sem IPI;
//    imposto gerencial 21,25% sobre (venda sem IPI − CMV), se positivo;
//    carga efetiva esperada 9% a 11% da venda; margem líquida alvo 8%.
//    Pedidos com fonte incompleta são apontados, sem estimar valores.
//
//  Fontes (empresa 1):
//    Receita  = pedidos finalizados (Histórico): VENDAS EST_CODIGO 14, modelos
//               2,3,9,10,11,12 fora, pela DATA_FINALIZA; VEN_TOTAL já é sem IPI
//               (o IPI só nasce na NF-e). Devolução (VEN_STATUS 'D') negativa.
//    CMV      = consumo das OPs do pedido (PRODUCAO.VENDA_REF): materiais e
//               embalagens (PRO_TIPO M/E) × AN_CUSTO_PRODUTO do movimento de
//               estoque não auxiliar. Mesma regra do relatório dinâmico 22 do
//               Yzidro ("Pedidos X CMV X Comissão X Frete..."), sem a junção com
//               ITENS_VENDA que lá multiplica os valores pelo número de itens.
//    Comissão = serviço 180 consumido na OP × preço de custo.
//    Frete    = serviço 231 consumido na OP × preço de custo.
//    NF-e     = casamento pedido × NF-e de venda autorizada por cliente + valor
//               sem IPI em até 10 dias (a mesma regra do Assistente), porque o
//               Yzidro não liga o pedido à nota.
// ══════════════════════════════════════════════════════════════════════════════

const RT_EMPRESA      = 1;
const RT_PRODUTO_COMISSAO = 180;
const RT_PRODUTO_FRETE    = 231;
const RT_CONCILIA_DIAS    = 10;
const RT_PADRAO = [
    'custo_fixo'  => 420000.0,
    'imposto'     => 0.2125,
    'alvo'        => 0.08,
    'carga_min'   => 0.09,
    'carga_max'   => 0.11,
];

/** Imposto gerencial: % sobre a diferença positiva entre venda e CMV. */
function rtImposto(float $receita, float $cmv, float $aliquota): float
{
    return round(max(0.0, $receita - $cmv) * $aliquota, 2);
}

/**
 * Preço-alvo: a receita que dá a margem líquida alvo, mantendo o CMV e o frete
 * em reais e a comissão e o custo fixo como % da receita.
 *   R = (CMV × (1 − imposto) + frete) / (1 − comissão% − custo fixo% − imposto − alvo)
 * Vale quando R ≥ CMV (o imposto incide). Sem solução, devolve null.
 */
function rtPrecoAlvo(float $receita, float $cmv, float $comissao, float $frete, float $taxaFixo, array $p): ?float
{
    if ($receita <= 0) return null;
    $c = $comissao / $receita;
    $den = 1 - $c - $taxaFixo - $p['imposto'] - $p['alvo'];
    if ($den <= 0) return null;
    $r = ($cmv * (1 - $p['imposto']) + $frete) / $den;
    if ($r < $cmv) {
        // Abaixo do CMV não há imposto: R = (CMV + frete) / (1 − c − f − alvo)
        $den2 = 1 - $c - $taxaFixo - $p['alvo'];
        if ($den2 <= 0) return null;
        $r = ($cmv + $frete) / $den2;
    }
    return round($r, 2);
}

/**
 * Resultado de um pedido. $taxaFixo = custo fixo ÷ receita do mês.
 * Pedido incompleto não recebe valores calculados.
 */
function rtCalcular(array $ped, float $taxaFixo, array $p): array
{
    $ped['incompleto'] = rtIncompleto($ped);
    if ($ped['incompleto']) {
        foreach (['imposto', 'mc', 'mc_pct', 'fixo', 'resultado', 'margem', 'preco_alvo', 'ajuste'] as $k) $ped[$k] = null;
        return $ped;
    }
    $r = $ped['receita'];
    $ped['imposto'] = rtImposto($r, $ped['cmv'], $p['imposto']);
    $ped['mc'] = round($r - $ped['cmv'] - $ped['comissao'] - $ped['frete'] - $ped['imposto'], 2);
    $ped['mc_pct'] = $r > 0 ? $ped['mc'] / $r : null;
    $ped['fixo'] = round($r * $taxaFixo, 2);
    $ped['resultado'] = round($ped['mc'] - $ped['fixo'], 2);
    $ped['margem'] = $r > 0 ? $ped['resultado'] / $r : null;
    $ped['preco_alvo'] = rtPrecoAlvo($r, $ped['cmv'], $ped['comissao'], $ped['frete'], $taxaFixo, $p);
    $ped['ajuste'] = $ped['preco_alvo'] !== null && $r > 0 ? $ped['preco_alvo'] / $r - 1 : null;
    return $ped;
}

/** Motivo para não calcular o pedido, ou '' se as fontes estão completas. */
function rtIncompleto(array $ped): string
{
    if ($ped['devolucao']) return 'Devolução';
    if ($ped['ops'] === 0) return 'Sem OP';
    if ($ped['ops_abertas'] > 0) return 'OP não finalizada';
    if ($ped['cmv'] <= 0) return 'Sem consumo na OP';
    return '';
}

/** Avisos que não impedem o cálculo, mas precisam de conferência. */
function rtAvisos(array $ped): array
{
    $a = [];
    if (!$ped['devolucao'] && $ped['ops'] > 0) {
        if ($ped['comissao'] <= 0) $a[] = 'Sem comissão na OP';
        if ($ped['frete'] <= 0) $a[] = 'Sem frete na OP';
    }
    if (!$ped['devolucao'] && $ped['nfe'] === null) $a[] = 'Sem NF-e';
    if ($ped['cmv'] > 0 && $ped['receita'] > 0 && $ped['cmv'] >= $ped['receita']) $a[] = 'CMV maior que a venda';
    return $a;
}

/**
 * Casa pedidos e NF-e: mesmo cliente, mesmo valor sem IPI, até $dias de
 * distância, um para um, a data mais próxima primeiro.
 * @return array [índice do pedido => índice da NF-e]
 */
function rtCasarNfe(array $pedidos, array $nfes, int $dias = RT_CONCILIA_DIAS): array
{
    $cand = [];
    foreach ($nfes as $j => $n) {
        foreach ($pedidos as $i => $p) {
            if ($p['devolucao'] || $p['cli'] !== $n['cli'] || abs($p['receita'] - $n['sem_ipi']) >= 0.01) continue;
            $d = (int) round(abs(strtotime($p['data']) - strtotime($n['data'])) / 86400);
            if ($d <= $dias) $cand[] = [$d, $i, $j];
        }
    }
    sort($cand);
    $par = $usadoN = [];
    foreach ($cand as [, $i, $j]) {
        if (isset($par[$i]) || isset($usadoN[$j])) continue;
        $par[$i] = $j;
        $usadoN[$j] = true;
    }
    return $par;
}

/** Soma por grupo (representante, tipo ou cliente) só dos pedidos completos. */
function rtAgrupar(array $pedidos, string $chave): array
{
    $g = [];
    foreach ($pedidos as $p) {
        $k = $p[$chave] !== '' ? $p[$chave] : '(sem)';
        $g[$k] ??= ['nome' => $k, 'pedidos' => 0, 'receita' => 0.0, 'cmv' => 0.0, 'comissao' => 0.0, 'frete' => 0.0, 'imposto' => 0.0, 'mc' => 0.0, 'fixo' => 0.0, 'resultado' => 0.0, 'incompletos' => 0, 'receita_incompleta' => 0.0];
        if ($p['incompleto']) {
            $g[$k]['incompletos']++;
            $g[$k]['receita_incompleta'] += $p['receita'];
            continue;
        }
        $g[$k]['pedidos']++;
        foreach (['receita', 'cmv', 'comissao', 'frete', 'imposto', 'mc', 'fixo', 'resultado'] as $c) $g[$k][$c] += $p[$c];
    }
    foreach ($g as &$x) $x['margem'] = $x['receita'] > 0 ? $x['resultado'] / $x['receita'] : null;
    unset($x);
    uasort($g, static fn ($a, $b) => $b['receita'] <=> $a['receita']);
    return array_values($g);
}

/** Totais do mês. */
function rtTotais(array $pedidos, array $p): array
{
    $t = ['pedidos' => count($pedidos), 'receita_total' => 0.0, 'completos' => 0, 'receita' => 0.0, 'cmv' => 0.0, 'comissao' => 0.0,
          'frete' => 0.0, 'imposto' => 0.0, 'mc' => 0.0, 'fixo' => 0.0, 'resultado' => 0.0, 'incompletos' => 0, 'receita_incompleta' => 0.0,
          'avisos' => 0];
    foreach ($pedidos as $x) {
        $t['receita_total'] += $x['receita'];
        if ($x['avisos']) $t['avisos']++;
        if ($x['incompleto']) { $t['incompletos']++; $t['receita_incompleta'] += $x['receita']; continue; }
        $t['completos']++;
        foreach (['receita', 'cmv', 'comissao', 'frete', 'imposto', 'mc', 'fixo', 'resultado'] as $c) $t[$c] += $x[$c];
    }
    $t['mc_pct'] = $t['receita'] > 0 ? $t['mc'] / $t['receita'] : null;
    $t['margem'] = $t['receita'] > 0 ? $t['resultado'] / $t['receita'] : null;
    $t['carga'] = $t['receita'] > 0 ? $t['imposto'] / $t['receita'] : null;
    $t['carga_ok'] = $t['carga'] === null || ($t['carga'] >= $p['carga_min'] - 1e-9 && $t['carga'] <= $p['carga_max'] + 1e-9);
    return $t;
}

// ── Consultas ─────────────────────────────────────────────────────────────────

function rtPg($pg, string $sql, array $params = []): array
{
    $res = pg_query_params($pg, $sql, $params);
    if (!$res) throw new RuntimeException('Erro no Yzidro: ' . pg_last_error($pg));
    $linhas = pg_fetch_all($res) ?: [];
    pg_free_result($res);
    return $linhas;
}

/** Tudo o que a tela precisa para o mês $mes ('YYYY-MM'). */
function rtDados($pg, string $mes, array $p): array
{
    $ini = $mes . '-01';
    $fim = date('Y-m-t', strtotime($ini));
    $d = RT_CONCILIA_DIAS;

    // Pedidos finalizados no mês (e na borda, para casar com NF-e)
    $linhas = rtPg($pg, "
        SELECT V.VEN_COD_PEDIDO, V.DATA_FINALIZA::date AS DATA, V.CLI_CODIGO, V.VEN_STATUS, COALESCE(V.VEN_TOTAL, 0) AS VALOR,
               COALESCE(NULLIF(C.CLI_NOME_FANTASIA, ''), C.CLI_NOME, '') AS CLIENTE, COALESCE(TRIM(R.RE_NOME), '') AS REPRESENTANTE,
               (SELECT COALESCE(SUM(IV.ITE_QTD), 0) FROM ITENS_VENDA IV WHERE IV.VEN_COD_PEDIDO = V.VEN_COD_PEDIDO) AS QTD,
               (SELECT STRING_AGG(DISTINCT G.GRP_DESCRICAO, ', ') FROM ITENS_VENDA IV
                  JOIN PRODUTO PR ON PR.PRO_CODIGO = IV.PRO_CODIGO LEFT JOIN GRUPOS G ON G.GRP_CODIGO = PR.GRP_CODIGO
                 WHERE IV.VEN_COD_PEDIDO = V.VEN_COD_PEDIDO) AS TIPO
          FROM VENDAS V
          LEFT JOIN CLIENTES C ON C.CLI_CODIGO = V.CLI_CODIGO
          LEFT JOIN REPRESENTANTES R ON R.RE_CODIGO = V.RE_CODIGO
         WHERE V.EMP_CODIGO = $1 AND V.EST_CODIGO = 14 AND V.VEN_MODELO_VENDA NOT IN (2, 3, 9, 10, 11, 12)
           AND V.DATA_FINALIZA >= ($2::date - $d) AND V.DATA_FINALIZA < ($3::date + 1 + $d)
         ORDER BY V.DATA_FINALIZA, V.VEN_COD_PEDIDO", [RT_EMPRESA, $ini, $fim]);

    $todos = [];
    foreach ($linhas as $l) {
        $dev = $l['ven_status'] === 'D';
        $todos[] = [
            'pedido' => (int) $l['ven_cod_pedido'], 'data' => substr((string) $l['data'], 0, 10), 'cli' => (int) $l['cli_codigo'],
            'cliente' => trim((string) $l['cliente']), 'representante' => (string) $l['representante'],
            'tipo' => trim((string) ($l['tipo'] ?? '')), 'qtd' => (float) $l['qtd'],
            'receita' => round(($dev ? -1 : 1) * (float) $l['valor'], 2), 'devolucao' => $dev,
            'cmv' => 0.0, 'comissao' => 0.0, 'frete' => 0.0, 'ops' => 0, 'ops_abertas' => 0, 'nfe' => null,
        ];
    }

    // NF-e de venda autorizadas na mesma janela
    $nfes = array_map(static fn ($n) => [
        'numero' => (string) $n['numero'], 'data' => substr((string) $n['data'], 0, 10), 'cli' => (int) $n['cli_codigo'],
        'sem_ipi' => round((float) $n['sem_ipi'], 2), 'ipi' => round((float) $n['ipi'], 2), 'cliente' => trim((string) $n['cliente']),
    ], rtPg($pg, "
        SELECT COALESCE(N.NUMERO_NOTA_EMITIDA::text, '') AS NUMERO, N.NF_DATA_EMISSAO::date AS DATA, N.CLI_CODIGO,
               COALESCE(N.NF_TOTAL, 0) AS SEM_IPI, COALESCE(N.TOTAL_IPI, 0) AS IPI,
               COALESCE(NULLIF(C.CLI_NOME_FANTASIA, ''), C.CLI_NOME, '') AS CLIENTE
          FROM NOTA N LEFT JOIN TIPO_OPERACAO TP ON TP.TO_CODIGO = N.TO_CODIGO
          LEFT JOIN CLIENTES C ON C.CLI_CODIGO = N.CLI_CODIGO
         WHERE N.EMP_CODIGO = $1 AND N.ENTRADA_SAIDA = 'S' AND N.NF_ESTADONFE = 100 AND TP.TO_DESCRICAO ILIKE 'VENDA%'
           AND N.NF_DATA_EMISSAO >= ($2::date - $d) AND N.NF_DATA_EMISSAO < ($3::date + 1 + $d)", [RT_EMPRESA, $ini, $fim]));
    foreach (rtCasarNfe($todos, $nfes) as $i => $j) $todos[$i]['nfe'] = $nfes[$j];

    // Só os pedidos do mês daqui em diante
    $pedidos = array_values(array_filter($todos, static fn ($x) => $x['data'] >= $ini && $x['data'] <= $fim));
    $nfesMes = array_values(array_filter($nfes, static fn ($n) => $n['data'] >= $ini && $n['data'] <= $fim));
    $casadasMes = [];
    foreach ($todos as $x) if ($x['nfe'] && $x['nfe']['data'] >= $ini && $x['nfe']['data'] <= $fim) $casadasMes[$x['nfe']['numero']] = true;

    // Consumo das OPs dos pedidos do mês
    if ($pedidos) {
        $refs = '{' . implode(',', array_map(static fn ($x) => '"' . $x['pedido'] . '"', $pedidos)) . '}';
        $porPed = [];
        foreach (rtPg($pg, "
            WITH OPS AS (
                SELECT P2.PROD_CODIGO, P2.VENDA_REF, COALESCE(P2.FINALIZADO, 'N') AS FINALIZADO
                  FROM PRODUCAO P2
                 WHERE P2.EMP_CODIGO = $1 AND P2.VENDA_REF = ANY($2::varchar[])
            ), MAT AS (
                SELECT OIC.PROD_CODIGO, SUM(OIC.OIC_QTD_UP * AE.AN_CUSTO_PRODUTO) AS CMV
                  FROM OP_ITENS_CONSUMIDOS OIC
                  JOIN OPS ON OPS.PROD_CODIGO = OIC.PROD_CODIGO
                  JOIN PRODUTO P ON P.PRO_CODIGO = OIC.PRO_CODIGO AND P.PRO_TIPO IN ('M', 'E')
                  JOIN ANDAMENTO_ESTOQUE AE ON AE.OIC_CODIGO = OIC.OIC_CODIGO AND NOT COALESCE(AE.AN_ESTOQUE_AX, FALSE)
                 GROUP BY 1
            ), SERV AS (
                SELECT OIC.PROD_CODIGO,
                       SUM(CASE WHEN P.PRO_CODIGO = $3 THEN OIC.OIC_QTD_UP * P.PRO_PRECO_CUSTO ELSE 0 END) AS COMISSAO,
                       SUM(CASE WHEN P.PRO_CODIGO = $4 THEN OIC.OIC_QTD_UP * P.PRO_PRECO_CUSTO ELSE 0 END) AS FRETE
                  FROM OP_ITENS_CONSUMIDOS OIC
                  JOIN OPS ON OPS.PROD_CODIGO = OIC.PROD_CODIGO
                  JOIN PRODUTO P ON P.PRO_CODIGO = OIC.PRO_CODIGO AND P.PRO_CODIGO IN ($3, $4)
                 GROUP BY 1
            )
            SELECT OPS.VENDA_REF, COUNT(*) AS OPS,
                   SUM(CASE WHEN OPS.FINALIZADO NOT IN ('Y', 'S', 'T', '1') THEN 1 ELSE 0 END) AS ABERTAS,
                   COALESCE(SUM(MAT.CMV), 0) AS CMV, COALESCE(SUM(SERV.COMISSAO), 0) AS COMISSAO, COALESCE(SUM(SERV.FRETE), 0) AS FRETE
              FROM OPS
              LEFT JOIN MAT ON MAT.PROD_CODIGO = OPS.PROD_CODIGO
              LEFT JOIN SERV ON SERV.PROD_CODIGO = OPS.PROD_CODIGO
             GROUP BY 1", [RT_EMPRESA, $refs, RT_PRODUTO_COMISSAO, RT_PRODUTO_FRETE]) as $l) {
            $porPed[(int) $l['venda_ref']] = $l;
        }
        foreach ($pedidos as &$x) {
            $l = $porPed[$x['pedido']] ?? null;
            if (!$l) continue;
            $x['ops'] = (int) $l['ops'];
            $x['ops_abertas'] = (int) $l['abertas'];
            $x['cmv'] = round((float) $l['cmv'], 2);
            $x['comissao'] = round((float) $l['comissao'], 2);
            $x['frete'] = round((float) $l['frete'], 2);
        }
        unset($x);
    }

    $receitaMes = array_sum(array_column($pedidos, 'receita'));
    $taxaFixo = $receitaMes > 0 ? $p['custo_fixo'] / $receitaMes : 0.0;
    foreach ($pedidos as &$x) {
        $x['avisos'] = rtAvisos($x);
        $x = rtCalcular($x, $taxaFixo, $p);
    }
    unset($x);
    usort($pedidos, static fn ($a, $b) => [$a['incompleto'] === '' ? 0 : 1, $a['margem'] ?? 0] <=> [$b['incompleto'] === '' ? 0 : 1, $b['margem'] ?? 0]);

    $nfeSemPedido = array_values(array_filter($nfesMes, static fn ($n) => !isset($casadasMes[$n['numero']])));

    return [
        'mes'       => $mes,
        'taxa_fixo' => $taxaFixo,
        'pedidos'   => $pedidos,
        'totais'    => rtTotais($pedidos, $p),
        'por_rep'   => rtAgrupar($pedidos, 'representante'),
        'por_tipo'  => rtAgrupar($pedidos, 'tipo'),
        'por_cli'   => rtAgrupar($pedidos, 'cliente'),
        'fontes'    => [
            'historico'      => round($receitaMes, 2),
            'historico_n'    => count($pedidos),
            'com_op'         => round(array_sum(array_map(static fn ($x) => $x['ops'] ? $x['receita'] : 0, $pedidos)), 2),
            'com_op_n'       => count(array_filter($pedidos, static fn ($x) => $x['ops'] > 0)),
            'cmv'            => round(array_sum(array_column($pedidos, 'cmv')), 2),
            'nfe_sem_ipi'    => round(array_sum(array_column($nfesMes, 'sem_ipi')), 2),
            'nfe_ipi'        => round(array_sum(array_column($nfesMes, 'ipi')), 2),
            'nfe_n'          => count($nfesMes),
            'pedido_sem_nfe' => count(array_filter($pedidos, static fn ($x) => !$x['devolucao'] && $x['nfe'] === null)),
            'nfe_sem_pedido' => $nfeSemPedido,
        ],
    ];
}
