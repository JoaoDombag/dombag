<?php
declare(strict_types=1);

// ══════════════════════════════════════════════════════════════════════════════
//  DOMBAG — Conciliação diária por banco (só leitura do Yzidro)
//
//  O que o Yzidro guarda:
//    CONTAS.CB_SALDO_ATUAL_API   saldo que o banco informa agora (Open Finance)
//    CONTAS.CB_SALDO_INICIAL_OF  saldo no início do extrato (CB_DATA_INICIAL_OF)
//    EXTRATO_BANCARIO            linhas do extrato. EXT_STATUS 2 = conciliada com
//                                um lançamento do caixa (CX_CODIGO), 3 = "não
//                                encontrada no Yzidro". EXT_AGRUPADOR 'Y' é a
//                                linha que soma um grupo: as linhas do grupo já
//                                estão no extrato, então ela fica fora das somas.
//    CAIXA                       lançamentos da conta. CX_CONCILIADO 'Y' quando
//                                ligado ao extrato. Saldo como sp_saldo_conta.
//
//  Conta que fecha (conferida no banco em 14/12/2026, ao centavo):
//    saldo do extrato = saldo conciliado no Yzidro + linhas do banco pendentes
//  e, hoje, saldo informado pelo banco = saldo do extrato. A sobra de cada uma
//  das duas contas é a divergência a explicar.
// ══════════════════════════════════════════════════════════════════════════════

const CBC_EMPRESA    = 1;
const CBC_JANELA     = 3;      // dias entre banco e Yzidro para achar o par
const CBC_HISTORICO  = 15;     // dias na tabela de histórico
const CBC_TOLERANCIA = 0.01;

/** Nome curto do banco: "BANCO DO BRASIL" → "BB". */
function cbcNomeBanco(string $nome): string
{
    $n = mb_strtoupper(trim($nome));
    $curtos = ['BANCO DO BRASIL' => 'BB', 'CAIXA ECONOMICA FEDERAL' => 'Caixa', 'SANTANDER' => 'Santander', 'BRADESCO' => 'Bradesco', 'ITAU' => 'Itaú', 'SICOOB' => 'Sicoob', 'SICREDI' => 'Sicredi'];
    foreach ($curtos as $k => $v) if (str_contains($n, $k)) return $v;
    return $n === '' ? 'Banco' : mb_convert_case(mb_strtolower($n), MB_CASE_TITLE);
}

function cbcDigitos(?string $s): string { return preg_replace('/\D+/', '', (string) $s) ?? ''; }

/** CNPJ/CPF da linha: o campo do banco ou, vazio, o número escrito na descrição. */
function cbcCnpjDaLinha(?string $campo, string $descricao): string
{
    $d = cbcDigitos($campo);
    if (strlen($d) === 14 || strlen($d) === 11) return $d;
    if (preg_match('/\d{2}\.\d{3}\.\d{3}\/\d{4}-\d{2}|\d{3}\.\d{3}\.\d{3}-\d{2}|(?<!\d)\d{14}(?!\d)/', $descricao, $m)) return cbcDigitos($m[0]);
    return '';
}

/** Texto sem acento, em maiúsculas, só letras e números. */
function cbcNormalizar(string $s): string
{
    $s = strtr(mb_strtoupper($s), ['Á'=>'A','À'=>'A','Â'=>'A','Ã'=>'A','É'=>'E','Ê'=>'E','Í'=>'I','Ó'=>'O','Ô'=>'O','Õ'=>'O','Ú'=>'U','Ç'=>'C']);
    return trim(preg_replace('/[^A-Z0-9]+/', ' ', $s) ?? '');
}

/** A primeira palavra do nome que distingue a empresa aparece na descrição do banco? */
function cbcNomeNaDescricao(string $nome, string $descricao): bool
{
    $comuns = ['LTDA','EIRELI','COMERCIO','INDUSTRIA','IND','COM','IMPORTACAO','EXPORTACAO','EMBALAGENS','SERVICOS','TRANSPORTES','DISTRIBUIDORA','EMPRESA','BRASIL','PRODUTOS'];
    $desc = ' ' . cbcNormalizar($descricao) . ' ';
    foreach (explode(' ', cbcNormalizar($nome)) as $p) {
        if (strlen($p) < 4 || ctype_digit($p) || in_array($p, $comuns, true)) continue;
        return str_contains($desc, ' ' . $p . ' ');
    }
    return false;
}

function cbcDias(string $a, string $b): int
{
    return (int) round(abs(strtotime($a) - strtotime($b)) / 86400);
}

/**
 * Casa linhas do banco pendentes com lançamentos do Yzidro ainda não conciliados:
 * mesma conta, mesmo valor com o mesmo sinal, até $janela dias de distância.
 * Vence o par de data mais próxima; no empate, o de mesmo CNPJ.
 *
 * @param array $banco   [{id,cb,data,valor,cnpj,...}]  valor com sinal (+ entrada)
 * @param array $yzidro  [{id,cb,data,valor,cnpj,...}]  valor com sinal (+ entrada)
 * @return array{pares: array, so_banco: array, so_yzidro: array}
 */
function cbcCasar(array $banco, array $yzidro, int $janela = CBC_JANELA): array
{
    $candidatos = [];
    foreach ($banco as $i => $b) {
        foreach ($yzidro as $j => $y) {
            if ($b['cb'] !== $y['cb'] || abs($b['valor'] - $y['valor']) > CBC_TOLERANCIA) continue;
            $d = cbcDias($b['data'], $y['data']);
            if ($d > $janela) continue;
            $mesmoCnpj = $b['cnpj'] !== '' && $b['cnpj'] === $y['cnpj'];
            $candidatos[] = [$d, $mesmoCnpj ? 0 : 1, $i, $j];
        }
    }
    sort($candidatos);
    $usadoB = $usadoY = [];
    $pares = [];
    foreach ($candidatos as [$d, , $i, $j]) {
        if (isset($usadoB[$i]) || isset($usadoY[$j])) continue;
        $usadoB[$i] = $usadoY[$j] = true;
        $pares[] = ['banco' => $banco[$i], 'yzidro' => $yzidro[$j], 'dias' => $d];
    }
    return [
        'pares'     => $pares,
        'so_banco'  => array_values(array_diff_key($banco, $usadoB)),
        'so_yzidro' => array_values(array_diff_key($yzidro, $usadoY)),
    ];
}

/**
 * Sugere um título em aberto para a linha do banco que não tem lançamento:
 * saída procura contas a pagar, entrada procura contas a receber.
 * Mesmo CNPJ e mesmo valor = "certa". Sem CNPJ igual: mesmo valor, nome da
 * empresa na descrição do banco e vencimento até 10 dias = "possível", se for
 * um só. Valor sozinho não basta (tarifas de R$ 10 casariam com qualquer coisa).
 *
 * @param array $linha    {data,valor,cnpj,descricao}
 * @param array $titulos  [{tipo:'pagar'|'receber',titulo,parcela,vencimento,valor,cnpj,nome}]
 */
function cbcSugerirTitulo(array $linha, array $titulos): ?array
{
    $tipo = $linha['valor'] < 0 ? 'pagar' : 'receber';
    $valor = abs($linha['valor']);
    $mesmoValor = array_values(array_filter($titulos, static fn ($t) =>
        $t['tipo'] === $tipo && abs($t['valor'] - $valor) <= CBC_TOLERANCIA));
    if (!$mesmoValor) return null;
    if ($linha['cnpj'] !== '') {
        $porCnpj = array_values(array_filter($mesmoValor, static fn ($t) => $t['cnpj'] === $linha['cnpj']));
        if ($porCnpj) {
            usort($porCnpj, static fn ($a, $b) => cbcDias($a['vencimento'], $linha['data']) <=> cbcDias($b['vencimento'], $linha['data']));
            return $porCnpj[0] + ['certeza' => 'certa'];
        }
    }
    $perto = array_values(array_filter($mesmoValor, static fn ($t) =>
        cbcDias($t['vencimento'], $linha['data']) <= 10 && cbcNomeNaDescricao($t['nome'], $linha['descricao'] ?? '')));
    return count($perto) === 1 ? $perto[0] + ['certeza' => 'possivel'] : null;
}

/**
 * As duas conferências de saldo de uma conta.
 * @return array{nao_importado: ?float, sem_explicacao: float, conferido: bool}
 */
function cbcConferirSaldo(?float $saldoBanco, float $saldoExtrato, float $conciliado, float $pendente): array
{
    $naoImportado = $saldoBanco === null ? null : round($saldoBanco - $saldoExtrato, 2);
    $semExplicacao = round($saldoExtrato - $conciliado - $pendente, 2);
    return [
        'nao_importado'  => $naoImportado,
        'sem_explicacao' => $semExplicacao,
        'conferido'      => abs($semExplicacao) <= CBC_TOLERANCIA && ($naoImportado === null || abs($naoImportado) <= CBC_TOLERANCIA),
    ];
}

function cbcPg($pg, string $sql, array $params = []): array
{
    $res = pg_query_params($pg, $sql, $params);
    if (!$res) throw new RuntimeException('Erro no Yzidro: ' . pg_last_error($pg));
    $linhas = pg_fetch_all($res) ?: [];
    pg_free_result($res);
    return $linhas;
}

/**
 * Lê tudo o que a tela precisa para o dia $data.
 * @return array{data:string, contas:array, historico:array, pares:array, so_banco:array, so_yzidro:array, data_diferente:array}
 */
function cbcDados($pg, string $data, string $hoje): array
{
    $inicioHist = date('Y-m-d', strtotime($data . ' -' . (CBC_HISTORICO - 1) . ' days'));
    $ehHoje = $data === $hoje;

    // Contas com Open Finance e extrato nos últimos 60 dias
    $contas = [];
    foreach (cbcPg($pg, "
        SELECT C.CB_CODIGO, C.CB_CONTA, B.BAN_NOME, C.CB_SALDO_ATUAL_API, C.CB_SALDO_INICIAL_OF,
               C.CB_DATA_INICIAL_OF, C.CB_ULTIMA_CONSULTA_EXTRATO,
               (SELECT MAX(E.EXT_DATA_HORA) FROM EXTRATO_BANCARIO E WHERE E.CB_CODIGO = C.CB_CODIGO) AS ULTIMA_LINHA
          FROM CONTAS C
          LEFT JOIN AGENCIA A ON A.AG_CODIGO = C.AG_CODIGO
          LEFT JOIN BANCOS B ON B.BAN_CODIGO = A.BAN_CODIGO
         WHERE C.EMP_CODIGO = $1 AND COALESCE(C.CB_BLOQUEADA, 'N') <> 'S'
           AND C.CB_DATA_INICIAL_OF IS NOT NULL
           AND EXISTS (SELECT 1 FROM EXTRATO_BANCARIO E WHERE E.CB_CODIGO = C.CB_CODIGO
                        AND E.EXT_DATA_HORA >= ($2::date - 60))
         ORDER BY C.CB_CODIGO", [CBC_EMPRESA, $data]) as $r) {
        $cb = (int) $r['cb_codigo'];
        $contas[$cb] = [
            'cb'            => $cb,
            'banco'         => cbcNomeBanco((string) $r['ban_nome']),
            'nome'          => trim((string) $r['cb_conta']),
            'saldo_banco'   => $ehHoje && $r['cb_saldo_atual_api'] !== null ? round((float) $r['cb_saldo_atual_api'], 2) : null,
            'inicial'       => round((float) $r['cb_saldo_inicial_of'], 2),
            'inicio'        => substr((string) $r['cb_data_inicial_of'], 0, 10),
            'lido_em'       => $r['cb_ultima_consulta_extrato'],
            'ultima_linha'  => $r['ultima_linha'] ? substr((string) $r['ultima_linha'], 0, 10) : null,
        ];
    }
    if (!$contas) return ['data' => $data, 'contas' => [], 'historico' => [], 'pares' => [], 'so_banco' => [], 'so_yzidro' => [], 'data_diferente' => []];
    $ids = '{' . implode(',', array_keys($contas)) . '}';

    // Extrato: saldo antes do histórico e movimento de cada dia (linha de grupo fora)
    $base = [];
    foreach (cbcPg($pg, "
        SELECT E.CB_CODIGO,
               SUM(E.EXT_VALOR) AS TOTAL,
               SUM(CASE WHEN E.EXT_STATUS = 3 THEN E.EXT_VALOR ELSE 0 END) AS PEND
          FROM EXTRATO_BANCARIO E JOIN CONTAS C ON C.CB_CODIGO = E.CB_CODIGO
         WHERE E.CB_CODIGO = ANY($1::int[]) AND COALESCE(E.EXT_AGRUPADOR, 'N') <> 'Y'
           AND E.EXT_DATA_HORA::date >= C.CB_DATA_INICIAL_OF AND E.EXT_DATA_HORA::date < $2::date
         GROUP BY 1", [$ids, $inicioHist]) as $r) {
        $base[(int) $r['cb_codigo']] = ['ext' => (float) $r['total'], 'pend' => (float) $r['pend']];
    }
    $mov = [];
    foreach (cbcPg($pg, "
        SELECT E.CB_CODIGO, E.EXT_DATA_HORA::date AS DIA,
               SUM(CASE WHEN E.EXT_VALOR > 0 THEN E.EXT_VALOR ELSE 0 END) AS ENTRADAS,
               SUM(CASE WHEN E.EXT_VALOR < 0 THEN -E.EXT_VALOR ELSE 0 END) AS SAIDAS,
               SUM(CASE WHEN E.EXT_STATUS = 3 THEN E.EXT_VALOR ELSE 0 END) AS PEND,
               SUM(CASE WHEN E.EXT_STATUS = 3 THEN 1 ELSE 0 END) AS PEND_N,
               COUNT(*) AS N
          FROM EXTRATO_BANCARIO E JOIN CONTAS C ON C.CB_CODIGO = E.CB_CODIGO
         WHERE E.CB_CODIGO = ANY($1::int[]) AND COALESCE(E.EXT_AGRUPADOR, 'N') <> 'Y'
           AND E.EXT_DATA_HORA::date >= GREATEST(C.CB_DATA_INICIAL_OF, $2::date) AND E.EXT_DATA_HORA::date <= $3::date
         GROUP BY 1, 2", [$ids, $inicioHist, $data]) as $r) {
        $mov[(int) $r['cb_codigo']][substr((string) $r['dia'], 0, 10)] = [
            'entradas' => (float) $r['entradas'], 'saidas' => (float) $r['saidas'],
            'pend' => (float) $r['pend'], 'pend_n' => (int) $r['pend_n'], 'n' => (int) $r['n'],
        ];
    }

    // Caixa: conciliado até a véspera do histórico e de cada dia; não conciliado por dia
    $sinal = "CASE WHEN CX.CX_TIPO = 'D' THEN -CX.CX_VALOR_MP ELSE CX.CX_VALOR_MP END";
    $baseCx = [];
    foreach (cbcPg($pg, "
        SELECT CX.CB_CODIGO, SUM($sinal) AS CONC
          FROM CAIXA CX
         WHERE CX.CB_CODIGO = ANY($1::int[]) AND COALESCE(CX.CX_AGRUPADO, 'N') = 'N'
           AND CX.CX_CONCILIADO = 'Y' AND CX.CX_VENCIMENTO < $2::date
         GROUP BY 1", [$ids, $inicioHist]) as $r) {
        $baseCx[(int) $r['cb_codigo']] = (float) $r['conc'];
    }
    $movCx = [];
    foreach (cbcPg($pg, "
        SELECT CX.CB_CODIGO, CX.CX_VENCIMENTO::date AS DIA,
               SUM(CASE WHEN CX.CX_CONCILIADO = 'Y' THEN $sinal ELSE 0 END) AS CONC,
               SUM(CASE WHEN CX.CX_CONCILIADO IS DISTINCT FROM 'Y' THEN $sinal ELSE 0 END) AS ABERTO,
               SUM(CASE WHEN CX.CX_CONCILIADO IS DISTINCT FROM 'Y' THEN 1 ELSE 0 END) AS ABERTO_N
          FROM CAIXA CX
         WHERE CX.CB_CODIGO = ANY($1::int[]) AND COALESCE(CX.CX_AGRUPADO, 'N') = 'N'
           AND CX.CX_VENCIMENTO >= $2::date AND CX.CX_VENCIMENTO < ($3::date + 1)
         GROUP BY 1, 2", [$ids, $inicioHist, $data]) as $r) {
        $movCx[(int) $r['cb_codigo']][substr((string) $r['dia'], 0, 10)] = [
            'conc' => (float) $r['conc'], 'aberto' => (float) $r['aberto'], 'aberto_n' => (int) $r['aberto_n'],
        ];
    }

    // Histórico dia a dia e saldos no fim de $data
    $historico = [];
    foreach ($contas as $cb => &$c) {
        $ext = $c['inicial'] + ($base[$cb]['ext'] ?? 0);
        $pend = $base[$cb]['pend'] ?? 0;
        $conc = $baseCx[$cb] ?? 0;
        for ($d = $inicioHist; $d <= $data; $d = date('Y-m-d', strtotime($d . ' +1 day'))) {
            $m = $mov[$cb][$d] ?? ['entradas' => 0, 'saidas' => 0, 'pend' => 0, 'pend_n' => 0, 'n' => 0];
            $x = $movCx[$cb][$d] ?? ['conc' => 0, 'aberto' => 0, 'aberto_n' => 0];
            if ($d >= $c['inicio']) {
                $ext += $m['entradas'] - $m['saidas'];
                $pend += $m['pend'];
            }
            $conc += $x['conc'];
            $conf = cbcConferirSaldo(null, $ext, $conc, $pend);
            $historico[$cb][] = [
                'data' => $d, 'linhas' => $m['n'], 'entradas' => round($m['entradas'], 2), 'saidas' => round($m['saidas'], 2),
                'saldo_extrato' => round($ext, 2), 'pend_n' => $m['pend_n'], 'pend' => round($m['pend'], 2),
                'aberto_n' => $x['aberto_n'], 'aberto' => round($x['aberto'], 2), 'sem_explicacao' => $conf['sem_explicacao'],
            ];
        }
        $c['saldo_extrato'] = round($ext, 2);
        $c['conciliado'] = round($conc, 2);
        $c['pendente'] = round($pend, 2);
        $c += cbcConferirSaldo($c['saldo_banco'], $c['saldo_extrato'], $c['conciliado'], $c['pendente']);
    }
    unset($c);

    // Linhas do banco pendentes até $data
    $banco = array_map(static fn ($r) => [
        'id' => (int) $r['ext_codigo'], 'cb' => (int) $r['cb_codigo'], 'data' => substr((string) $r['ext_data_hora'], 0, 10),
        'hora' => substr((string) $r['ext_data_hora'], 11, 5), 'valor' => round((float) $r['ext_valor'], 2),
        'cnpj' => cbcCnpjDaLinha($r['ext_cnpj_origem'], (string) $r['ext_descricao']), 'descricao' => trim((string) $r['ext_descricao']),
        'metodo' => trim((string) $r['ext_metodo_pagamento']),
    ], cbcPg($pg, "
        SELECT E.EXT_CODIGO, E.CB_CODIGO, E.EXT_DATA_HORA, E.EXT_VALOR, E.EXT_CNPJ_ORIGEM, E.EXT_DESCRICAO, E.EXT_METODO_PAGAMENTO
          FROM EXTRATO_BANCARIO E JOIN CONTAS C ON C.CB_CODIGO = E.CB_CODIGO
         WHERE E.CB_CODIGO = ANY($1::int[]) AND E.EXT_STATUS = 3 AND COALESCE(E.EXT_AGRUPADOR, 'N') <> 'Y'
           AND E.EXT_DATA_HORA::date >= C.CB_DATA_INICIAL_OF AND E.EXT_DATA_HORA::date <= $2::date
         ORDER BY E.EXT_DATA_HORA DESC, E.EXT_CODIGO", [$ids, $data]));

    // Lançamentos do Yzidro não conciliados até $data
    $yzidro = array_map(static fn ($r) => [
        'id' => (int) $r['cx_codigo'], 'cb' => (int) $r['cb_codigo'], 'data' => substr((string) $r['cx_vencimento'], 0, 10),
        'valor' => round((float) $r['valor'], 2), 'cnpj' => cbcDigitos($r['cnpj']),
        'descricao' => trim((string) ($r['cx_complemento'] ?: $r['cx_historico'])),
        'titulo' => $r['cp_codigo'] ? 'A pagar ' . $r['cp_codigo'] . ($r['cp_num_parcela'] ? '/' . $r['cp_num_parcela'] : '')
                  : ($r['cr_codigo'] ? 'A receber ' . $r['cr_codigo'] . ($r['cr_num_parcela'] ? '/' . $r['cr_num_parcela'] : '') : ''),
    ], cbcPg($pg, "
        SELECT CX.CX_CODIGO, CX.CB_CODIGO, CX.CX_VENCIMENTO, $sinal AS VALOR, CX.CX_COMPLEMENTO, CX.CX_HISTORICO,
               CX.CP_CODIGO, CX.CP_NUM_PARCELA, CX.CR_CODIGO, CX.CR_NUM_PARCELA,
               COALESCE(F.FOR_CNPJ, CL.CLI_CNPJ_CPF) AS CNPJ
          FROM CAIXA CX
          JOIN CONTAS C ON C.CB_CODIGO = CX.CB_CODIGO
          LEFT JOIN FORNECEDOR F ON F.FOR_CODIGO = CX.FOR_CODIGO
          LEFT JOIN CLIENTES CL ON CL.CLI_CODIGO = CX.CLI_CODIGO
         WHERE CX.CB_CODIGO = ANY($1::int[]) AND COALESCE(CX.CX_AGRUPADO, 'N') = 'N'
           AND CX.CX_CONCILIADO IS DISTINCT FROM 'Y'
           AND CX.CX_VENCIMENTO >= C.CB_DATA_INICIAL_OF AND CX.CX_VENCIMENTO < ($2::date + 1)
         ORDER BY CX.CX_VENCIMENTO DESC, CX.CX_CODIGO", [$ids, $data]));

    $casado = cbcCasar($banco, $yzidro);

    // Títulos em aberto para sugerir onde dar baixa
    $titulos = [];
    if ($casado['so_banco']) {
        foreach (cbcPg($pg, "
            SELECT CP.CP_CODIGO, CP.CP_NUM_PARCELA, CP.CP_VENCIMENTO::date AS VENC,
                   COALESCE(CP.CP_SALDO, CP.CP_VALOR_PARCELA) AS VALOR, F.FOR_CNPJ, F.FOR_NOME
              FROM CONTAS_PAGAR CP LEFT JOIN FORNECEDOR F ON F.FOR_CODIGO = CP.FOR_CODIGO
             WHERE CP.EMP_CODIGO = $1 AND COALESCE(CP.CP_BAIXA, 'N') <> 'Y' AND CP.CP_STATUS IN (0, 1)
               AND CP.CP_TIPO = 'D' AND COALESCE(CP.CP_SALDO, CP.CP_VALOR_PARCELA) > 0
               AND CP.CP_VENCIMENTO >= ($2::date - 120) AND CP.CP_VENCIMENTO < ($2::date + 31)", [CBC_EMPRESA, $data]) as $r) {
            $titulos[] = ['tipo' => 'pagar', 'titulo' => (int) $r['cp_codigo'], 'parcela' => (int) $r['cp_num_parcela'],
                'vencimento' => substr((string) $r['venc'], 0, 10), 'valor' => round((float) $r['valor'], 2),
                'cnpj' => cbcDigitos($r['for_cnpj']), 'nome' => trim((string) $r['for_nome'])];
        }
        foreach (cbcPg($pg, "
            SELECT CR.CR_CODIGO, CR.CR_NUM_PARCELA, CR.CR_VENCIMENTO::date AS VENC, CR.CR_SALDO_PARCELA AS VALOR,
                   CL.CLI_CNPJ_CPF, CL.CLI_NOME
              FROM CONTAS_RECEBER CR LEFT JOIN CLIENTES CL ON CL.CLI_CODIGO = CR.CLI_CODIGO
             WHERE CR.EMP_CODIGO = $1 AND TRIM(COALESCE(CR.CR_BAIXA, 'N')) <> 'Y' AND COALESCE(CR.CR_SALDO_PARCELA, 0) > 0
               AND CR.CR_VENCIMENTO >= ($2::date - 120) AND CR.CR_VENCIMENTO < ($2::date + 31)", [CBC_EMPRESA, $data]) as $r) {
            $titulos[] = ['tipo' => 'receber', 'titulo' => (int) $r['cr_codigo'], 'parcela' => (int) $r['cr_num_parcela'],
                'vencimento' => substr((string) $r['venc'], 0, 10), 'valor' => round((float) $r['valor'], 2),
                'cnpj' => cbcDigitos($r['cli_cnpj_cpf']), 'nome' => trim((string) $r['cli_nome'])];
        }
    }
    foreach ($casado['so_banco'] as &$b) $b['sugestao'] = cbcSugerirTitulo($b, $titulos);
    unset($b);

    // Conciliados com data diferente no período do histórico (mudam o saldo do dia)
    $dataDif = array_map(static fn ($r) => [
        'cb' => (int) $r['cb_codigo'], 'banco_data' => substr((string) $r['ext_data_hora'], 0, 10),
        'yzidro_data' => substr((string) $r['cx_vencimento'], 0, 10), 'valor' => round((float) $r['ext_valor'], 2),
        'descricao' => trim((string) $r['ext_descricao']),
    ], cbcPg($pg, "
        SELECT E.CB_CODIGO, E.EXT_DATA_HORA, CX.CX_VENCIMENTO, E.EXT_VALOR, E.EXT_DESCRICAO
          FROM EXTRATO_BANCARIO E JOIN CAIXA CX ON CX.CX_CODIGO = E.CX_CODIGO
         WHERE E.CB_CODIGO = ANY($1::int[]) AND E.EXT_STATUS = 2 AND COALESCE(E.EXT_AGRUPADOR, 'N') <> 'Y'
           AND E.EXT_CODIGO_AGRUPADOR IS NULL
           AND E.EXT_DATA_HORA::date <> CX.CX_VENCIMENTO::date
           AND (E.EXT_DATA_HORA::date BETWEEN $2::date AND $3::date OR CX.CX_VENCIMENTO::date BETWEEN $2::date AND $3::date)
         ORDER BY E.EXT_DATA_HORA DESC", [$ids, $inicioHist, $data]));

    return [
        'data'           => $data,
        'contas'         => array_values($contas),
        'historico'      => $historico,
        'pares'          => $casado['pares'],
        'so_banco'       => $casado['so_banco'],
        'so_yzidro'      => $casado['so_yzidro'],
        'data_diferente' => $dataDif,
    ];
}
