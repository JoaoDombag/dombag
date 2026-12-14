<?php
declare(strict_types=1);

// ══════════════════════════════════════════════════════════════════════════════
//  DOMBAG — Fluxo de Caixa (só administradores)
//  Tela: modules/financeiro/fluxo_caixa.php (/financeiro/fluxo-caixa)
//
//  Saldo inicial: soma do saldo que o Yzidro lê dos bancos (CONTAS.CB_SALDO_ATUAL_API),
//  empresa 1. Dia a dia, de hoje até o fim do período:
//    Entradas  receber   CONTAS_RECEBER em aberto, no vencimento
//              cheque    CAIXA crédito com vencimento futuro (cheque pré a compensar)
//    Saídas    pagar     CONTAS_PAGAR em aberto, status 0 (A pagar)
//              prov_compra  status 1 (Provisionado) gerado por pedido de compra
//                        (CP.PE_CODIGO): a parcela da condição de pagamento
//              prov_outros  status 1 sem pedido de compra (despesas previstas)
//              agendado  CAIXA débito com vencimento futuro numa conta de banco:
//                        título já baixado no Yzidro com data de pagamento futura,
//                        isto é, pagamento agendado que ainda não saiu do banco
//    Vencidos (até 90 dias): a pagar (só status 0) e a receber. Por opção entram hoje.
//  Regra igual à da visão VW_FLUXO_CAIXA_PREV do Yzidro, separando o que é agendado.
// ══════════════════════════════════════════════════════════════════════════════

const FCX_EMPRESA       = 1;
const FCX_DIAS_VENCIDOS = 90;

const FCX_TIPOS = [
    'receber'     => ['A receber', 'entrada'],
    'cheque'      => ['Cheques a compensar', 'entrada'],
    'receber_venc'=> ['A receber vencido', 'entrada'],
    'pagar'       => ['A pagar', 'saida'],
    'pagar_venc'  => ['A pagar vencido', 'saida'],
    'agendado'    => ['Agendado no banco', 'saida'],
    'prov_compra' => ['Provisionado: pedido de compra', 'saida'],
    'prov_outros' => ['Provisionado: outros', 'saida'],
];

/**
 * Projeção dia a dia.
 * @param array<int,array{data:string,tipo:string,valor:float}> $eventos  valor positivo
 * @param string[] $dias  período, começando hoje
 * @param array<string,bool> $incluir  tipo => entra na conta (vencidos e provisionados são opcionais)
 * @return array{dias: array, entradas: float, saidas: float, final: float, minimo: float,
 *               dia_minimo: string, criticos: string[]}
 *   Evento antes de hoje (vencido) cai em hoje. Depois do período fica de fora.
 *   Dia crítico: saldo do fim do dia abaixo do saldo mínimo.
 */
function fcxProjetar(float $saldoInicial, array $eventos, array $dias, array $incluir, float $saldoMinimo = 0.0): array
{
    $hoje = $dias[0];
    $ultimo = end($dias);
    $porDia = [];
    foreach ($dias as $d) {
        $porDia[$d] = ['data' => $d, 'entradas' => 0.0, 'saidas' => 0.0, 'tipos' => [], 'saldo' => 0.0, 'critico' => false];
    }
    foreach ($eventos as $e) {
        if (empty($incluir[$e['tipo']])) continue;
        $d = $e['data'] < $hoje ? $hoje : $e['data'];
        if ($d > $ultimo) continue;
        $lado = FCX_TIPOS[$e['tipo']][1];
        $porDia[$d][$lado === 'entrada' ? 'entradas' : 'saidas'] += $e['valor'];
        $porDia[$d]['tipos'][$e['tipo']] = ($porDia[$d]['tipos'][$e['tipo']] ?? 0.0) + $e['valor'];
    }
    $saldo = $saldoInicial;
    $minimo = null;
    $diaMin = $hoje;
    $criticos = [];
    $entradas = $saidas = 0.0;
    foreach ($porDia as $d => &$p) {
        $saldo = round($saldo + $p['entradas'] - $p['saidas'], 2);
        $p['entradas'] = round($p['entradas'], 2);
        $p['saidas'] = round($p['saidas'], 2);
        $p['tipos'] = array_map(static fn ($v) => round($v, 2), $p['tipos']);
        $p['saldo'] = $saldo;
        $p['critico'] = $saldo < $saldoMinimo;
        if ($p['critico']) $criticos[] = $d;
        if ($minimo === null || $saldo < $minimo) {
            $minimo = $saldo;
            $diaMin = $d;
        }
        $entradas += $p['entradas'];
        $saidas += $p['saidas'];
    }
    unset($p);
    return [
        'dias'       => array_values($porDia),
        'entradas'   => round($entradas, 2),
        'saidas'     => round($saidas, 2),
        'final'      => $saldo,
        'minimo'     => $minimo ?? $saldoInicial,
        'dia_minimo' => $diaMin,
        'criticos'   => $criticos,
    ];
}

function fcxPg($pg, string $sql, array $params = []): array
{
    $res = pg_query_params($pg, $sql, $params);
    if (!$res) throw new RuntimeException('Erro no Yzidro: ' . pg_last_error($pg));
    $linhas = pg_fetch_all($res) ?: [];
    pg_free_result($res);
    return $linhas;
}

/**
 * Lê contas e eventos do Yzidro.
 * @return array{contas: array, eventos: array}
 */
function fcxDados($pg, string $hoje, string $fim): array
{
    $desde = date('Y-m-d', strtotime($hoje . ' -' . FCX_DIAS_VENCIDOS . ' days'));

    $contas = array_map(static fn ($r) => [
        'cb'      => (int) $r['cb_codigo'],
        'nome'    => (string) $r['cb_conta'],
        'saldo'   => round((float) $r['cb_saldo_atual_api'], 2),
        'lido_em' => $r['cb_ultima_consulta_extrato'],
    ], fcxPg($pg, "
        SELECT CB_CODIGO, CB_CONTA, CB_SALDO_ATUAL_API, CB_ULTIMA_CONSULTA_EXTRATO
          FROM CONTAS
         WHERE EMP_CODIGO = $1 AND COALESCE(CB_BLOQUEADA, 'N') <> 'Y' AND CB_SALDO_ATUAL_API IS NOT NULL
         ORDER BY CB_SALDO_ATUAL_API DESC", [FCX_EMPRESA]));
    $nomeConta = array_column($contas, 'nome', 'cb');

    // Movimentos de hoje que o banco já registrou: o saldo lido já os inclui, então
    // título de hoje com o mesmo valor (pago ou recebido e ainda não conciliado) e
    // agendamento de hoje já debitado não entram de novo.
    $hojeBanco = ['C' => [], 'D' => [], 'conta' => []];
    foreach (fcxPg($pg, "
        SELECT CB_CODIGO, EXT_VALOR, EXT_STATUS FROM EXTRATO_BANCARIO
         WHERE EXT_ANULADO IS NULL AND CAST(EXT_DATA_HORA AS DATE) = $1", [$hoje]) as $r) {
        $v = number_format(abs((float) $r['ext_valor']), 2, '.', '');
        $lado = (float) $r['ext_valor'] < 0 ? 'D' : 'C';
        if ((int) $r['ext_status'] !== 2) $hojeBanco[$lado][$v] = ($hojeBanco[$lado][$v] ?? 0) + 1;
        if ($lado === 'D') $hojeBanco['conta'][$r['cb_codigo'] . '|' . $v] = ($hojeBanco['conta'][$r['cb_codigo'] . '|' . $v] ?? 0) + 1;
    }
    $jaNoBanco = static function (string $lado, float $valor) use (&$hojeBanco): bool {
        $v = number_format($valor, 2, '.', '');
        if (empty($hojeBanco[$lado][$v])) return false;
        $hojeBanco[$lado][$v]--;
        return true;
    };

    $eventos = [];

    // A pagar (status 0) e provisionados (status 1)
    foreach (fcxPg($pg, "
        SELECT CP.CP_CODIGO, CP.CP_NUM_PARCELA, CP.CP_TOTAL_PARCELA, CAST(CP.CP_VENCIMENTO AS DATE) AS VENC,
               COALESCE(CP.CP_SALDO, CP.CP_VALOR_PARCELA) AS VALOR, CP.CP_STATUS, CP.PE_CODIGO,
               CP.CP_NUM_DOCUMENTO, CP.CP_COMPLEMENTO, F.FOR_NOME
          FROM CONTAS_PAGAR CP
          LEFT JOIN FORNECEDOR F ON F.FOR_CODIGO = CP.FOR_CODIGO
         WHERE CP.EMP_CODIGO = $1 AND COALESCE(CP.CP_BAIXA, 'N') <> 'Y'
           AND CP.CP_STATUS IN (0, 1) AND CP.CP_TIPO = 'D'
           AND COALESCE(CP.CP_SALDO, CP.CP_VALOR_PARCELA) > 0
           AND CP.CP_VENCIMENTO >= $2 AND CP.CP_VENCIMENTO < ($3::date + 1)", [FCX_EMPRESA, $desde, $fim]) as $r) {
        $venc = (string) $r['venc'];
        $prov = (int) $r['cp_status'] === 1;
        if ($venc < $hoje) {
            if ($prov) continue;          // provisão vencida não é dívida
            $tipo = 'pagar_venc';
        } else {
            $tipo = $prov ? ($r['pe_codigo'] ? 'prov_compra' : 'prov_outros') : 'pagar';
            if ($venc === $hoje && !$prov && $jaNoBanco('D', (float) $r['valor'])) continue;
        }
        $parc = $r['cp_num_parcela'] ? ' · parc. ' . $r['cp_num_parcela'] . ($r['cp_total_parcela'] ? '/' . $r['cp_total_parcela'] : '') : '';
        $eventos[] = [
            'data'      => $venc,
            'tipo'      => $tipo,
            'valor'     => round((float) $r['valor'], 2),
            'nome'      => trim((string) ($r['for_nome'] ?? '')) ?: '(sem fornecedor)',
            'detalhe'   => 'Título ' . $r['cp_codigo'] . $parc
                . (trim((string) $r['cp_num_documento']) !== '' ? ' · doc. ' . trim((string) $r['cp_num_documento']) : '')
                . ($r['pe_codigo'] ? ' · pedido de compra ' . $r['pe_codigo'] : '')
                . (trim((string) $r['cp_complemento']) !== '' ? ' · ' . trim((string) $r['cp_complemento']) : ''),
        ];
    }

    // A receber
    foreach (fcxPg($pg, "
        SELECT CR.CR_CODIGO, CR.CR_NUM_PARCELA, CR.CR_TOTAL_PARCELA, CAST(CR.CR_VENCIMENTO AS DATE) AS VENC,
               CR.CR_SALDO_PARCELA AS VALOR, CR.VEN_COD_PEDIDO, CR.CB_CODIGO, C.CLI_NOME
          FROM CONTAS_RECEBER CR
          LEFT JOIN CLIENTES C ON C.CLI_CODIGO = CR.CLI_CODIGO
         WHERE CR.EMP_CODIGO = $1 AND TRIM(COALESCE(CR.CR_BAIXA, 'N')) <> 'Y'
           AND COALESCE(CR.CR_SALDO_PARCELA, 0) > 0
           AND CR.CR_VENCIMENTO >= $2 AND CR.CR_VENCIMENTO < ($3::date + 1)", [FCX_EMPRESA, $desde, $fim]) as $r) {
        $venc = (string) $r['venc'];
        if ($venc === $hoje && $jaNoBanco('C', (float) $r['valor'])) continue;
        $parc = $r['cr_num_parcela'] ? ' · parc. ' . $r['cr_num_parcela'] . ($r['cr_total_parcela'] ? '/' . $r['cr_total_parcela'] : '') : '';
        $eventos[] = [
            'data'    => $venc,
            'tipo'    => $venc < $hoje ? 'receber_venc' : 'receber',
            'valor'   => round((float) $r['valor'], 2),
            'nome'    => trim((string) ($r['cli_nome'] ?? '')) ?: '(sem cliente)',
            'detalhe' => 'Título ' . $r['cr_codigo'] . $parc . ($r['ven_cod_pedido'] ? ' · pedido ' . $r['ven_cod_pedido'] : '')
                . ($r['cb_codigo'] && isset($nomeConta[(int) $r['cb_codigo']]) ? ' · ' . $nomeConta[(int) $r['cb_codigo']] : ''),
        ];
    }

    // Lançamentos futuros de caixa: débito em conta de banco = pagamento agendado;
    // crédito = cheque pré a compensar. Mesmo filtro da VW_FLUXO_CAIXA_PREV (CB_SALDO = 0).
    // O de hoje entra só se ainda não apareceu no extrato do dia.
    foreach (fcxPg($pg, "
        SELECT CX.CX_CODIGO, CX.CX_TIPO, CAST(CX.CX_VENCIMENTO AS DATE) AS VENC, CX.CX_VALOR, CX.CB_CODIGO,
               CX.CX_COMPLEMENTO, CX.CX_HISTORICO, CX.CX_NUM_CHEQUE, C.CB_CONTA
          FROM CAIXA CX
          JOIN CONTAS C ON C.CB_CODIGO = CX.CB_CODIGO
         WHERE CX.EMP_CODIGO = $1 AND COALESCE(CX.CX_AGRUPADO, 'N') = 'N'
           AND CX.CX_TIPO IN ('C', 'D') AND C.CB_SALDO = 0
           AND CX.CX_VENCIMENTO > $2 AND CX.CX_VENCIMENTO < ($3::date + 1)", [FCX_EMPRESA, date('Y-m-d', strtotime($hoje . ' -1 day')), $fim]) as $r) {
        $debito = $r['cx_tipo'] === 'D';
        if ($debito && (string) $r['venc'] === $hoje) {
            $chave = $r['cb_codigo'] . '|' . number_format(abs((float) $r['cx_valor']), 2, '.', '');
            if (!empty($hojeBanco['conta'][$chave])) {
                $hojeBanco['conta'][$chave]--;
                continue;
            }
        }
        $hist = trim((string) $r['cx_historico']);
        $eventos[] = [
            'data'    => (string) $r['venc'],
            'tipo'    => $debito ? 'agendado' : 'cheque',
            'valor'   => round(abs((float) $r['cx_valor']), 2),
            'nome'    => trim((string) $r['cx_complemento']) ?: ($debito ? 'Pagamento agendado' : 'Cheque'),
            'detalhe' => trim((string) $r['cb_conta']) . ($hist !== '' ? ' · ' . $hist : '')
                . (trim((string) $r['cx_num_cheque']) !== '' ? ' · cheque ' . trim((string) $r['cx_num_cheque']) : ''),
        ];
    }

    usort($eventos, static fn ($a, $b) => [$a['data'], -$a['valor']] <=> [$b['data'], -$b['valor']]);
    return ['contas' => $contas, 'eventos' => $eventos];
}
