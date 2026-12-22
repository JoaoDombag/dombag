<?php
declare(strict_types=1);

// ══════════════════════════════════════════════════════════════════════════════
//  DOMBAG — Projeção Fiscal (só leitura do Yzidro)
//
//  Regra do PDF "Otimização dos processos no Yzidro" (10/12/2026): a cada dez
//  dias (dias 10, 20 e fechamento) atualizar o saldo credor por tributo,
//  cruzar NFs de saída autorizadas e entradas, separar pendências, estimar o
//  faturamento e as compras que faltam e projetar o imposto do fechamento.
//  Não compensar o crédito de um tributo com outro.
//
//  Fontes no Yzidro (empresa 1):
//    Débito  = NOTA série 2, NF_ESTADONFE 100, ENTRADA_SAIDA 'S', por emissão:
//              VALOR_ICMS, TOTAL_IPI, NF_TOTAL_PIS, NF_TOTAL_COFINS.
//              (A série 5 é o pedido finalizado, nunca transmitido: fora.)
//    Crédito = COMPRA FINALIZADO 'Y', por CMP_DATA (entrada), mesmos campos;
//              e NOTA série 2 autorizada de entrada (devolução emitida por nós).
//    Futuro  = pedidos de venda em carteira com saída prevista (DATA_FINALIZA)
//              até o fim do mês × débito médio dos 3 meses fechados anteriores;
//              pedidos de compra abertos com entrega prevista no mês × crédito
//              médio. É estimativa, separada do realizado na tela.
//  Saldo do mês anterior: FIN_SALDO_FISCAL (MySQL), informado pela
//  contabilidade. Sem ele, usa o fechamento calculado do mês anterior.
// ══════════════════════════════════════════════════════════════════════════════

const PF_EMPRESA  = 1;
const PF_TRIBUTOS = ['ICMS', 'IPI', 'PIS', 'COFINS'];
const PF_MESES_TAXA = 3;
const PF_PROFUNDIDADE = 3;   // meses para trás que o saldo pode ser calculado

/** Dias 10, 20 e o último dia do mês. */
function pfMarcos(string $mes): array
{
    return [$mes . '-10', $mes . '-20', date('Y-m-t', strtotime($mes . '-01'))];
}

function pfMesAnterior(string $mes): string
{
    return date('Y-m', strtotime($mes . '-01 -1 month'));
}

function pfZeros(): array { return array_fill_keys(PF_TRIBUTOS, 0.0); }

/**
 * Apuração por tributo, sem compensar um com outro.
 * saldo = credor inicial + créditos − débitos; negativo é imposto a pagar.
 */
function pfApurar(array $credorInicial, array $debitos, array $creditos): array
{
    $r = [];
    foreach (PF_TRIBUTOS as $t) {
        $saldo = round(($credorInicial[$t] ?? 0) + ($creditos[$t] ?? 0) - ($debitos[$t] ?? 0), 2);
        $r[$t] = [
            'inicial'  => round($credorInicial[$t] ?? 0, 2),
            'debitos'  => round($debitos[$t] ?? 0, 2),
            'creditos' => round($creditos[$t] ?? 0, 2),
            'saldo'    => $saldo,
            'a_pagar'  => $saldo < 0 ? -$saldo : 0.0,
            'credor'   => $saldo > 0 ? $saldo : 0.0,
        ];
    }
    return $r;
}

/** Taxa média por tributo: imposto ÷ valor das notas. */
function pfTaxas(array $impostos, float $base): array
{
    $r = pfZeros();
    if ($base <= 0) return $r;
    foreach (PF_TRIBUTOS as $t) $r[$t] = ($impostos[$t] ?? 0) / $base;
    return $r;
}

/** Soma por tributo dos lançamentos com data até $ate (inclusive). */
function pfSomarAte(array $porDia, string $ate): array
{
    $r = pfZeros();
    foreach ($porDia as $dia => $v) {
        if ($dia > $ate) continue;
        foreach (PF_TRIBUTOS as $t) $r[$t] += $v[$t] ?? 0;
    }
    return $r;
}

/** Valor × taxa, somando o que tem data em [$de, $ate]. */
function pfEstimarAte(array $valorPorDia, array $taxas, string $de, string $ate): array
{
    $total = 0.0;
    foreach ($valorPorDia as $dia => $v) if ($dia >= $de && $dia <= $ate) $total += $v;
    $r = pfZeros();
    foreach (PF_TRIBUTOS as $t) $r[$t] = $total * ($taxas[$t] ?? 0);
    return $r;
}

function pfSomar(array $a, array $b): array
{
    $r = pfZeros();
    foreach (PF_TRIBUTOS as $t) $r[$t] = ($a[$t] ?? 0) + ($b[$t] ?? 0);
    return $r;
}

/**
 * Situação de cada marco: realizado até o dia (ou até hoje, se o marco é
 * futuro) mais a estimativa do que falta até o marco.
 *
 * @param array  $real    ['debitos' => [dia => [trib => v]], 'creditos' => [...]]
 * @param array  $futuro  ['vendas' => [dia => valor], 'compras' => [dia => valor]]
 * @param array  $taxas   ['debito' => [trib => taxa], 'credito' => [...]]
 */
function pfMarco(string $marco, string $hoje, array $credorInicial, array $real, array $futuro, array $taxas): array
{
    $ateReal = min($marco, $hoje);
    $debReal = pfSomarAte($real['debitos'], $ateReal);
    $creReal = pfSomarAte($real['creditos'], $ateReal);
    $debEst = $creEst = pfZeros();
    if ($marco >= $hoje) {
        $debEst = pfEstimarAte($futuro['vendas'], $taxas['debito'], $hoje, $marco);
        $creEst = pfEstimarAte($futuro['compras'], $taxas['credito'], $hoje, $marco);
    }
    return [
        'data'        => $marco,
        'passado'     => $marco < $hoje,
        'deb_real'    => $debReal,
        'cre_real'    => $creReal,
        'deb_est'     => $debEst,
        'cre_est'     => $creEst,
        'apuracao'    => pfApurar($credorInicial, pfSomar($debReal, $debEst), pfSomar($creReal, $creEst)),
    ];
}

/** Credor que passa para o mês seguinte: só o saldo positivo de cada tributo. */
function pfCredorDoSaldo(array $saldos): array
{
    $r = pfZeros();
    foreach (PF_TRIBUTOS as $t) $r[$t] = max(0.0, (float) ($saldos[$t] ?? 0));
    return $r;
}

// ── Consultas ─────────────────────────────────────────────────────────────────

function pfPg($pg, string $sql, array $params = []): array
{
    $res = pg_query_params($pg, $sql, $params);
    if (!$res) throw new RuntimeException('Erro no Yzidro: ' . pg_last_error($pg));
    $linhas = pg_fetch_all($res) ?: [];
    pg_free_result($res);
    return $linhas;
}

/** Saldos informados (MySQL): [mes => [trib => ['valor','fonte','atualizado']]]. */
function pfSaldosInformados(PDO $my): array
{
    $r = [];
    foreach ($my->query('SELECT FSF_MES, FSF_TRIBUTO, FSF_VALOR, FSF_FONTE, FSF_ATUALIZADO FROM FIN_SALDO_FISCAL')->fetchAll(PDO::FETCH_ASSOC) as $l) {
        $r[$l['FSF_MES']][$l['FSF_TRIBUTO']] = ['valor' => (float) $l['FSF_VALOR'], 'fonte' => (string) $l['FSF_FONTE'], 'atualizado' => $l['FSF_ATUALIZADO']];
    }
    return $r;
}

/** Débitos e créditos realizados por dia entre $ini e $fim. */
function pfRealizado($pg, string $ini, string $fim): array
{
    $cols = "SUM(COALESCE(N.VALOR_ICMS,0)) AS ICMS, SUM(COALESCE(N.TOTAL_IPI,0)) AS IPI,
             SUM(COALESCE(N.NF_TOTAL_PIS,0)) AS PIS, SUM(COALESCE(N.NF_TOTAL_COFINS,0)) AS COFINS";
    $deb = $cre = [];
    $ler = static function (array $l): array {
        return ['ICMS' => (float) $l['icms'], 'IPI' => (float) $l['ipi'], 'PIS' => (float) $l['pis'], 'COFINS' => (float) $l['cofins']];
    };
    foreach (pfPg($pg, "
        SELECT N.ENTRADA_SAIDA, N.NF_DATA_EMISSAO::date AS DIA, $cols
          FROM NOTA N
         WHERE N.EMP_CODIGO = $1 AND N.NF_SERIE = '2' AND N.NF_ESTADONFE = 100
           AND N.NF_DATA_EMISSAO >= $2::date AND N.NF_DATA_EMISSAO < ($3::date + 1)
         GROUP BY 1, 2", [PF_EMPRESA, $ini, $fim]) as $l) {
        $dia = substr((string) $l['dia'], 0, 10);
        if ($l['entrada_saida'] === 'E') $cre[$dia] = pfSomar($cre[$dia] ?? pfZeros(), $ler($l));
        else $deb[$dia] = pfSomar($deb[$dia] ?? pfZeros(), $ler($l));
    }
    foreach (pfPg($pg, "
        SELECT N.CMP_DATA::date AS DIA, $cols
          FROM COMPRA N
         WHERE N.EMP_CODIGO = $1 AND N.FINALIZADO = 'Y'
           AND N.CMP_DATA >= $2::date AND N.CMP_DATA < ($3::date + 1)
         GROUP BY 1", [PF_EMPRESA, $ini, $fim]) as $l) {
        $dia = substr((string) $l['dia'], 0, 10);
        $cre[$dia] = pfSomar($cre[$dia] ?? pfZeros(), $ler($l));
    }
    return ['debitos' => $deb, 'creditos' => $cre];
}

/** Taxas médias dos PF_MESES_TAXA meses fechados antes de $mes. */
function pfTaxasMedias($pg, string $mes): array
{
    $ini = date('Y-m-01', strtotime($mes . '-01 -' . PF_MESES_TAXA . ' months'));
    $fim = date('Y-m-d', strtotime($mes . '-01 -1 day'));
    $s = pfPg($pg, "
        SELECT SUM(TOTAL_NOTA) AS BASE, SUM(COALESCE(VALOR_ICMS,0)) AS ICMS, SUM(COALESCE(TOTAL_IPI,0)) AS IPI,
               SUM(COALESCE(NF_TOTAL_PIS,0)) AS PIS, SUM(COALESCE(NF_TOTAL_COFINS,0)) AS COFINS
          FROM NOTA
         WHERE EMP_CODIGO = $1 AND NF_SERIE = '2' AND NF_ESTADONFE = 100 AND ENTRADA_SAIDA = 'S'
           AND NF_DATA_EMISSAO >= $2::date AND NF_DATA_EMISSAO < ($3::date + 1)", [PF_EMPRESA, $ini, $fim])[0];
    $e = pfPg($pg, "
        SELECT SUM(CMP_TOTAL_NOTA) AS BASE, SUM(COALESCE(VALOR_ICMS,0)) AS ICMS, SUM(COALESCE(TOTAL_IPI,0)) AS IPI,
               SUM(COALESCE(NF_TOTAL_PIS,0)) AS PIS, SUM(COALESCE(NF_TOTAL_COFINS,0)) AS COFINS
          FROM COMPRA
         WHERE EMP_CODIGO = $1 AND FINALIZADO = 'Y'
           AND CMP_DATA >= $2::date AND CMP_DATA < ($3::date + 1)", [PF_EMPRESA, $ini, $fim])[0];
    $imp = static fn ($l) => ['ICMS' => (float) $l['icms'], 'IPI' => (float) $l['ipi'], 'PIS' => (float) $l['pis'], 'COFINS' => (float) $l['cofins']];
    return [
        'de' => $ini, 'ate' => $fim,
        'debito' => pfTaxas($imp($s), (float) $s['base']), 'base_venda' => (float) $s['base'],
        'credito' => pfTaxas($imp($e), (float) $e['base']), 'base_compra' => (float) $e['base'],
    ];
}

/** Pedidos de venda em carteira e pedidos de compra abertos com data no período. */
function pfFuturo($pg, string $de, string $ate, bool $vencidos): array
{
    $vendas = pfPg($pg, "
        SELECT V.VEN_COD_PEDIDO, V.DATA_FINALIZA::date AS SAIDA, V.VEN_TOTAL, C.CLI_NOME
          FROM VENDAS V LEFT JOIN CLIENTES C ON C.CLI_CODIGO = V.CLI_CODIGO
         WHERE V.EMP_CODIGO = $1 AND V.VEN_STATUS = 'V' AND V.EST_CODIGO NOT IN (2, 13, 14)
           AND V.VEN_DATA >= CURRENT_DATE - INTERVAL '12 months'
           AND (V.DATA_FINALIZA::date BETWEEN $2::date AND $3::date
                OR ($4 AND (V.DATA_FINALIZA IS NULL OR V.DATA_FINALIZA::date < $2::date)))
         ORDER BY 2 NULLS FIRST, 1", [PF_EMPRESA, $de, $ate, $vencidos ? 'true' : 'false']);
    $compras = pfPg($pg, "
        SELECT P.PE_CODIGO, P.PE_NUM, P.PE_DATA_ENTREGA::date AS ENTREGA, F.FOR_NOME,
               SUM(CASE WHEN I.ITE_QTD > 0 THEN I.ITE_TOTAL * GREATEST(I.ITE_QTD - COALESCE(I.ITE_QTD_ENTREGUE, 0), 0) / I.ITE_QTD ELSE 0 END) AS VALOR
          FROM PEDIDO P
          JOIN ITENS_PEDIDO I ON I.PE_CODIGO = P.PE_CODIGO
          LEFT JOIN FORNECEDOR F ON F.FOR_CODIGO = P.FOR_CODIGO
         WHERE P.EMP_CODIGO = $1 AND P.PE_STATUS = 1
           AND P.PE_DATA_ENTREGA::date BETWEEN $2::date AND $3::date
         GROUP BY 1, 2, 3, 4
        HAVING SUM(CASE WHEN I.ITE_QTD > 0 THEN I.ITE_TOTAL * GREATEST(I.ITE_QTD - COALESCE(I.ITE_QTD_ENTREGUE, 0), 0) / I.ITE_QTD ELSE 0 END) > 0
         ORDER BY 3, 1", [PF_EMPRESA, $de, $ate]);
    $vPorDia = $cPorDia = [];
    $listaV = $listaC = [];
    foreach ($vendas as $v) {
        $saida = $v['saida'] ? substr((string) $v['saida'], 0, 10) : null;
        $dia = ($saida === null || $saida < $de) ? $de : $saida;   // vencido ou sem data conta no primeiro dia
        $vPorDia[$dia] = ($vPorDia[$dia] ?? 0) + (float) $v['ven_total'];
        $listaV[] = ['pedido' => (int) $v['ven_cod_pedido'], 'saida' => $saida, 'dia' => $dia, 'valor' => round((float) $v['ven_total'], 2), 'cliente' => trim((string) $v['cli_nome'])];
    }
    foreach ($compras as $c) {
        $dia = substr((string) $c['entrega'], 0, 10);
        $cPorDia[$dia] = ($cPorDia[$dia] ?? 0) + (float) $c['valor'];
        $listaC[] = ['pedido' => (int) $c['pe_codigo'], 'numero' => trim((string) $c['pe_num']), 'entrega' => $dia, 'valor' => round((float) $c['valor'], 2), 'fornecedor' => trim((string) $c['for_nome'])];
    }
    return ['vendas' => $vPorDia, 'compras' => $cPorDia, 'lista_vendas' => $listaV, 'lista_compras' => $listaC];
}

/** Valor da carteira com saída vencida ou sem data (fora quando não incluída). */
function pfCarteiraVencida($pg, string $de): array
{
    $l = pfPg($pg, "
        SELECT COUNT(*) AS N, COALESCE(SUM(V.VEN_TOTAL), 0) AS VALOR
          FROM VENDAS V
         WHERE V.EMP_CODIGO = $1 AND V.VEN_STATUS = 'V' AND V.EST_CODIGO NOT IN (2, 13, 14)
           AND V.VEN_DATA >= CURRENT_DATE - INTERVAL '12 months'
           AND (V.DATA_FINALIZA IS NULL OR V.DATA_FINALIZA::date < $2::date)", [PF_EMPRESA, $de])[0];
    return ['n' => (int) $l['n'], 'valor' => round((float) $l['valor'], 2)];
}

/** Notas do mês, para conferência. */
function pfNotas($pg, string $ini, string $fim): array
{
    $saidas = pfPg($pg, "
        SELECT N.NF_CODIGO, COALESCE(NULLIF(TRIM(N.NF_NUMERO::text), ''), N.NUMERO_NOTA_EMITIDA::text) AS NUMERO, N.NF_DATA_EMISSAO::date AS DIA, N.ENTRADA_SAIDA, C.CLI_NOME AS NOME,
               N.TOTAL_NOTA AS TOTAL, N.VALOR_ICMS AS ICMS, N.TOTAL_IPI AS IPI, N.NF_TOTAL_PIS AS PIS, N.NF_TOTAL_COFINS AS COFINS
          FROM NOTA N LEFT JOIN CLIENTES C ON C.CLI_CODIGO = N.CLI_CODIGO
         WHERE N.EMP_CODIGO = $1 AND N.NF_SERIE = '2' AND N.NF_ESTADONFE = 100
           AND N.NF_DATA_EMISSAO >= $2::date AND N.NF_DATA_EMISSAO < ($3::date + 1)
         ORDER BY N.NF_DATA_EMISSAO DESC, N.NF_NUMERO DESC", [PF_EMPRESA, $ini, $fim]);
    $entradas = pfPg($pg, "
        SELECT N.CMP_CODIGO, COALESCE(NULLIF(TRIM(N.NF_NUMERO::text), ''), N.NUMERO_FORNECEDOR::text, N.CMP_NUM_NOTA::text) AS NUMERO, N.CMP_DATA::date AS DIA,
               F.FOR_NOME AS NOME, N.CMP_TOTAL_NOTA AS TOTAL, N.VALOR_ICMS AS ICMS, N.TOTAL_IPI AS IPI,
               N.NF_TOTAL_PIS AS PIS, N.NF_TOTAL_COFINS AS COFINS
          FROM COMPRA N LEFT JOIN FORNECEDOR F ON F.FOR_CODIGO = N.FOR_CODIGO
         WHERE N.EMP_CODIGO = $1 AND N.FINALIZADO = 'Y'
           AND N.CMP_DATA >= $2::date AND N.CMP_DATA < ($3::date + 1)
         ORDER BY N.CMP_DATA DESC, N.CMP_CODIGO DESC", [PF_EMPRESA, $ini, $fim]);
    $pend = [];
    foreach (pfPg($pg, "
        SELECT N.NF_CODIGO, COALESCE(NULLIF(TRIM(N.NF_NUMERO::text), ''), N.NUMERO_NOTA_EMITIDA::text) AS NF_NUMERO, N.NF_DATA_EMISSAO::date AS DIA, N.NF_ESTADONFE, N.NF_DESC_EST_NFE, C.CLI_NOME, N.TOTAL_NOTA
          FROM NOTA N LEFT JOIN CLIENTES C ON C.CLI_CODIGO = N.CLI_CODIGO
         WHERE N.EMP_CODIGO = $1 AND COALESCE(N.NF_SERIE, '') <> '5'
           AND COALESCE(N.NF_ESTADONFE, 0) NOT IN (100, 101, 102)
           AND N.NF_DATA_EMISSAO >= $2::date AND N.NF_DATA_EMISSAO < ($3::date + 1)
         ORDER BY 3 DESC", [PF_EMPRESA, $ini, $fim]) as $l) {
        $pend[] = ['tipo' => 'Saída não autorizada', 'data' => substr((string) $l['dia'], 0, 10), 'numero' => (string) $l['nf_numero'],
            'nome' => trim((string) $l['cli_nome']), 'valor' => round((float) $l['total_nota'], 2),
            'detalhe' => trim((string) ($l['nf_desc_est_nfe'] ?: 'Estado ' . $l['nf_estadonfe']))];
    }
    foreach (pfPg($pg, "
        SELECT N.CMP_CODIGO, COALESCE(N.NUMERO_FORNECEDOR::text, N.CMP_NUM_NOTA::text) AS CMP_NUM_NOTA, N.CMP_DATA::date AS DIA, F.FOR_NOME, N.CMP_TOTAL_NOTA
          FROM COMPRA N LEFT JOIN FORNECEDOR F ON F.FOR_CODIGO = N.FOR_CODIGO
         WHERE N.EMP_CODIGO = $1 AND COALESCE(N.FINALIZADO, 'N') NOT IN ('Y', 'C')
           AND N.CMP_DATA >= $2::date AND N.CMP_DATA < ($3::date + 1)
         ORDER BY 3 DESC", [PF_EMPRESA, $ini, $fim]) as $l) {
        $pend[] = ['tipo' => 'Entrada em digitação', 'data' => substr((string) $l['dia'], 0, 10), 'numero' => (string) $l['cmp_num_nota'],
            'nome' => trim((string) $l['for_nome']), 'valor' => round((float) $l['cmp_total_nota'], 2), 'detalhe' => 'Compra ' . $l['cmp_codigo'] . ' não finalizada: o crédito ainda não conta'];
    }
    foreach (pfPg($pg, "
        SELECT D.NFD_NUMERO, D.NFD_EMISSAO::date AS DIA, D.NFD_RAZAO_EMIT, D.NFD_TOTAL
          FROM NFE_DESTINADA D
         WHERE D.EMP_CODIGO = $1 AND D.NFD_TIPO_OP = 'S' AND D.NFD_SIT_NFE = '1'
           AND D.NFD_EMISSAO >= $2::date AND D.NFD_EMISSAO < ($3::date + 1)
           AND NOT EXISTS (SELECT 1 FROM COMPRA C WHERE C.CMP_CHAVE_ACESSO = D.NFD_CHAVE)
         ORDER BY 2 DESC", [PF_EMPRESA, $ini, $fim]) as $l) {
        $pend[] = ['tipo' => 'NF-e recebida sem entrada', 'data' => substr((string) $l['dia'], 0, 10), 'numero' => (string) $l['nfd_numero'],
            'nome' => trim((string) $l['nfd_razao_emit']), 'valor' => round((float) $l['nfd_total'], 2), 'detalhe' => 'Emitida contra a empresa e não lançada em Compras'];
    }
    $ultimaDestinada = pfPg($pg, "SELECT MAX(NFD_EMISSAO)::date AS D FROM NFE_DESTINADA WHERE EMP_CODIGO = $1", [PF_EMPRESA])[0]['d'] ?? null;

    $map = static fn ($l, string $tipo) => [
        'tipo' => $tipo, 'numero' => trim((string) ($l['numero'] ?? '')), 'data' => substr((string) $l['dia'], 0, 10),
        'nome' => trim((string) $l['nome']), 'total' => round((float) $l['total'], 2),
        'ICMS' => round((float) $l['icms'], 2), 'IPI' => round((float) $l['ipi'], 2), 'PIS' => round((float) $l['pis'], 2), 'COFINS' => round((float) $l['cofins'], 2),
    ];
    $listaS = $listaE = [];
    foreach ($saidas as $l) {
        if ($l['entrada_saida'] === 'E') $listaE[] = $map($l, 'Devolução (NF própria)');
        else $listaS[] = $map($l, 'Saída');
    }
    foreach ($entradas as $l) $listaE[] = $map($l, 'Compra');
    usort($listaE, static fn ($a, $b) => strcmp($b['data'], $a['data']));
    return ['saidas' => $listaS, 'entradas' => $listaE, 'pendencias' => $pend, 'ultima_destinada' => $ultimaDestinada ? substr((string) $ultimaDestinada, 0, 10) : null];
}

/**
 * Credor no início de $mes: o saldo informado do mês anterior ou, sem ele,
 * o fechamento calculado do mês anterior (até PF_PROFUNDIDADE meses).
 * @return array{credor: array, origem: string, fonte: string, devedor: array}
 */
function pfSaldoInicial($pg, array $informados, string $mes, int $nivel = 0): array
{
    $ant = pfMesAnterior($mes);
    if (!empty($informados[$ant])) {
        $saldos = $devedor = pfZeros();
        $fontes = [];
        foreach (PF_TRIBUTOS as $t) {
            $v = $informados[$ant][$t]['valor'] ?? 0.0;
            $saldos[$t] = $v;
            $devedor[$t] = $v < 0 ? -$v : 0.0;
            if (!empty($informados[$ant][$t]['fonte'])) $fontes[] = $informados[$ant][$t]['fonte'];
        }
        return ['credor' => pfCredorDoSaldo($saldos), 'devedor' => $devedor, 'origem' => 'informado', 'mes' => $ant, 'fonte' => implode(' · ', array_unique($fontes))];
    }
    if ($nivel >= PF_PROFUNDIDADE) {
        return ['credor' => pfZeros(), 'devedor' => pfZeros(), 'origem' => 'sem_saldo', 'mes' => $ant, 'fonte' => ''];
    }
    $antes = pfSaldoInicial($pg, $informados, $ant, $nivel + 1);
    if ($antes['origem'] === 'sem_saldo') {
        return ['credor' => pfZeros(), 'devedor' => pfZeros(), 'origem' => 'sem_saldo', 'mes' => $ant, 'fonte' => ''];
    }
    [, , $fim] = pfMarcos($ant);
    $real = pfRealizado($pg, $ant . '-01', $fim);
    $ap = pfApurar($antes['credor'], pfSomarAte($real['debitos'], $fim), pfSomarAte($real['creditos'], $fim));
    $saldos = $devedor = pfZeros();
    foreach (PF_TRIBUTOS as $t) { $saldos[$t] = $ap[$t]['saldo']; $devedor[$t] = $ap[$t]['a_pagar']; }
    return ['credor' => pfCredorDoSaldo($saldos), 'devedor' => $devedor, 'origem' => 'calculado', 'mes' => $ant, 'fonte' => $antes['fonte'], 'base' => $antes['mes']];
}

/** Tudo o que a tela precisa para $mes. */
function pfDados($pg, PDO $my, string $mes, string $hoje, bool $vencidos): array
{
    [, , $fimMes] = $marcos = pfMarcos($mes);
    $iniMes = $mes . '-01';
    $informados = pfSaldosInformados($my);
    $inicial = pfSaldoInicial($pg, $informados, $mes);
    $real = pfRealizado($pg, $iniMes, $fimMes);
    $taxas = pfTaxasMedias($pg, $mes);
    $mesAtual = substr($hoje, 0, 7) === $mes;
    $futuro = ['vendas' => [], 'compras' => [], 'lista_vendas' => [], 'lista_compras' => []];
    if ($fimMes >= $hoje) {
        $de = max($hoje, $iniMes);
        $futuro = pfFuturo($pg, $de, $fimMes, $vencidos && $mesAtual);
    }
    $refHoje = $fimMes < $hoje ? $fimMes : ($iniMes > $hoje ? $iniMes : $hoje);
    $resultado = [];
    foreach ($marcos as $m) $resultado[] = pfMarco($m, $refHoje, $inicial['credor'], $real, $futuro, $taxas);
    return [
        'mes'        => $mes,
        'marcos'     => $resultado,
        'inicial'    => $inicial,
        'informados' => $informados,
        'taxas'      => $taxas,
        'futuro'     => $futuro,
        'vencida'    => $mesAtual ? pfCarteiraVencida($pg, $hoje) : ['n' => 0, 'valor' => 0.0],
        'notas'      => pfNotas($pg, $iniMes, $fimMes),
    ];
}

/**
 * Grava o saldo de fim de mês informado pela contabilidade.
 * $valores: [trib => float] (positivo credor, negativo devedor).
 */
function pfSalvarSaldo(PDO $my, string $mes, array $valores, string $fonte, int $usuario): void
{
    if (!preg_match('/^\d{4}-\d{2}$/', $mes)) throw new InvalidArgumentException('Mês inválido.');
    $st = $my->prepare('INSERT INTO FIN_SALDO_FISCAL (FSF_MES, FSF_TRIBUTO, FSF_VALOR, FSF_FONTE, FSF_USU_CODIGO, FSF_ATUALIZADO)
                        VALUES (:m, :t, :v, :f, :u, NOW())
                        ON DUPLICATE KEY UPDATE FSF_VALOR = VALUES(FSF_VALOR), FSF_FONTE = VALUES(FSF_FONTE),
                                                FSF_USU_CODIGO = VALUES(FSF_USU_CODIGO), FSF_ATUALIZADO = NOW()');
    foreach (PF_TRIBUTOS as $t) {
        if (!array_key_exists($t, $valores)) continue;
        $st->execute([':m' => $mes, ':t' => $t, ':v' => round((float) $valores[$t], 2), ':f' => mb_substr(trim($fonte), 0, 200), ':u' => $usuario]);
    }
}

/** "1.234,56" ou "1234.56" → float. */
function pfNumero(string $s): float
{
    $s = trim(str_replace(['R$', ' '], '', $s));
    if ($s === '') return 0.0;
    if (str_contains($s, ',')) $s = str_replace(['.', ','], ['', '.'], $s);
    return (float) $s;
}
