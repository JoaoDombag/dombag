<?php
declare(strict_types=1);

// ══════════════════════════════════════════════════════════════════════════════
//  DOMBAG — Programação de Compras (só administradores)
//  Tela: modules/relatorios/programacao_compras.php (/relatorios/programacao-compras)
//
//  Regras decididas pela gestão (documento "Otimização dos processos no Yzidro",
//  10/12/2026, e o SQL de estoque futuro com ruptura que o acompanha):
//    Escopo      empresa 1; locais 8, 7 e 2; grupos 4, 7, 14, 20 e 23.
//    Consumo     3 dias corridos antes da saída prevista do pedido no Yzidro
//                (VENDAS.DATA_FINALIZA = VW_VENDAS_SIMPLES.DATAFATURA). Saída vencida
//                ou sem data: consumo imediato (hoje). Não depende do Agendamento.
//    Reserva     a reserva do estoque é a demanda total. Ela é distribuída pelas
//                datas das OPs abertas na proporção do previsto em cada OP
//                (ITENS_COMPOSICAO_PRODUCAO.ITE_QTD_PREVISTA), sem passar da reserva;
//                o que a reserva tem a mais que as OPs entra hoje. Reserva e OP
//                nunca são descontadas duas vezes.
//    Compras     saldo = pedido − entregue, sem filtro de ano. Compra vencida ou sem
//                previsão fica fora da projeção dia a dia (aparece como alerta).
//                Transporte adicional: 0 dia.
//    Mesmo dia   o consumo vem antes do recebimento, por prudência.
// ══════════════════════════════════════════════════════════════════════════════

const PC_EMPRESA         = 1;
const PC_GRUPOS          = [4, 7, 14, 20, 23];
const PC_LOCAIS          = [8, 7, 2];
const PC_DIAS_ANTES      = 3;
const PC_DIAS_TRANSPORTE = 0;
const PC_TOLERANCIA      = 0.01;

/**
 * Projeção de um material. No mesmo dia o consumo sai antes da compra entrar:
 * a ruptura e o menor saldo olham o saldo depois do consumo, antes da entrada.
 * @param array<string,float> $consumo  'AAAA-MM-DD' => quantidade
 * @param array<string,float> $entradas 'AAAA-MM-DD' => quantidade
 * @param string[] $dias  horizonte em ordem, começando hoje
 * @return array{serie: float[], ruptura: ?string, falta_ruptura: float, minimo: float,
 *               dia_minimo: string, proxima_compra: ?string, comprar: float, volta: ?string}
 *   serie           saldo no fim de cada dia
 *   ruptura         primeiro dia em que o consumo deixa o saldo abaixo de zero
 *   falta_ruptura   quanto falta nesse dia
 *   proxima_compra  primeira entrada no dia da ruptura ou depois
 *   volta           dia em que o saldo do fim do dia volta a ficar >= 0
 *   comprar         maior falta no período (0 se nunca fica negativo)
 */
function pcProjetar(float $estoque, array $consumo, array $entradas, array $dias): array
{
    $saldo = $estoque;
    $serie = [];
    $ruptura = null;
    $faltaRuptura = 0.0;
    $volta = null;
    $minimo = $estoque;
    $diaMin = $dias[0] ?? '';
    foreach ($dias as $d) {
        $saldo = round($saldo - ($consumo[$d] ?? 0.0), 4);
        if ($saldo < -0.001 && $ruptura === null) {
            $ruptura = $d;
            $faltaRuptura = -$saldo;
        }
        if ($saldo < $minimo) {
            $minimo = $saldo;
            $diaMin = $d;
        }
        $saldo = round($saldo + ($entradas[$d] ?? 0.0), 4);
        $serie[] = $saldo;
        if ($ruptura !== null && $volta === null && $saldo >= 0) $volta = $d;
    }
    $proxima = null;
    if ($ruptura !== null) {
        foreach ($dias as $d) {
            if ($d >= $ruptura && ($entradas[$d] ?? 0) > 0) {
                $proxima = $d;
                break;
            }
        }
    }
    return [
        'serie'          => $serie,
        'ruptura'        => $ruptura,
        'falta_ruptura'  => round($faltaRuptura, 3),
        'minimo'         => $minimo,
        'dia_minimo'     => $diaMin,
        'proxima_compra' => $proxima,
        'volta'          => $volta,
        'comprar'        => $minimo < 0 ? round(-$minimo, 3) : 0.0,
    ];
}

/** Dia do consumo: 3 dias antes da saída, nunca antes de hoje; sem saída, hoje. */
function pcDiaConsumo(?string $saida, string $hoje): string
{
    if ($saida === null || $saida === '') return $hoje;
    $d = date('Y-m-d', strtotime($saida . ' -' . PC_DIAS_ANTES . ' days'));
    return $d < $hoje ? $hoje : $d;
}

/**
 * Distribui a reserva (demanda total) pelas OPs.
 * @param float $reserva  ELS_UP_RESERVADO do material
 * @param array<int,array{dia:string,qtd:float}> $ops  previsto de cada OP e o dia do consumo
 * @return array{consumo: array<string,float>, sem_op: float, qtd_op: float}
 *   consumo  por dia: previsto × min(1, reserva ÷ previsto total)
 *   sem_op   reserva a mais que as OPs, consumida hoje
 */
function pcDistribuirReserva(float $reserva, array $ops, string $hoje): array
{
    $reserva = max($reserva, 0.0);
    $qtdOp = array_sum(array_column($ops, 'qtd'));
    $fator = $qtdOp > 0 ? min(1.0, $reserva / $qtdOp) : 0.0;
    $consumo = [];
    foreach ($ops as $o) {
        if ($o['qtd'] <= 0) continue;
        $consumo[$o['dia']] = ($consumo[$o['dia']] ?? 0.0) + $o['qtd'] * $fator;
    }
    $semOp = max($reserva - $qtdOp, 0.0);
    if ($semOp > 0) $consumo[$hoje] = ($consumo[$hoje] ?? 0.0) + $semOp;
    return ['consumo' => $consumo, 'sem_op' => round($semOp, 3), 'qtd_op' => round($qtdOp, 3)];
}

/** Conferência dos dados, como no SQL de 10/12. */
function pcConferencia(float $reserva, float $qtdOp, float $qtdOpSemData): string
{
    if ($reserva < 0) return 'Revisar reserva negativa';
    if (abs($reserva - $qtdOp) > PC_TOLERANCIA) return 'Validar reserva × OP';
    if ($qtdOpSemData > 0) return 'Validar OP sem data';
    return 'Quantidades compatíveis';
}

/**
 * Ação recomendada, na ordem do SQL de 10/12. "Antecipar" quando há compra com
 * data depois da ruptura: negociar a entrega em vez de comprar de novo.
 */
function pcAcao(array $m): string
{
    if ($m['conferencia'] !== 'Quantidades compatíveis') return 'Validar consumo antes de comprar';
    if ($m['ruptura'] !== null && $m['qtd_atrasada'] > 0) return 'Cobrar fornecedor e reavaliar';
    if ($m['estoque_futuro'] < 0) return 'Comprar e verificar prazo';
    if ($m['ruptura'] !== null && $m['qtd_sem_previsao'] > 0) return 'Confirmar data de entrega';
    if ($m['ruptura'] !== null) return 'Antecipar entrega ou reprogramar';
    return 'Acompanhar';
}

/** Quantidade pendente do item de compra na unidade do estoque, ou null se não dá para converter. */
function pcQtdNaUnidade(float $pendente, float $qtd, float $qtdUp, string $un, string $unUp, string $unProduto): ?float
{
    $unProduto = strtoupper(trim($unProduto));
    if (strtoupper(trim($un)) === $unProduto) return $pendente;
    if (strtoupper(trim($unUp)) === $unProduto && $qtd > 0) return $pendente * $qtdUp / $qtd;
    return null;
}

function pcPg($pg, string $sql, array $params = []): array
{
    $res = pg_query_params($pg, $sql, $params);
    if (!$res) throw new RuntimeException('Erro no Yzidro: ' . pg_last_error($pg));
    $linhas = pg_fetch_all($res) ?: [];
    pg_free_result($res);
    return $linhas;
}

/** Monta a programação de todos os materiais com reserva, OP ou compra. */
function pcProgramacao($pg, string $hoje, int $horizonte): array
{
    $grupos = '{' . implode(',', PC_GRUPOS) . '}';
    $locais = '{' . implode(',', PC_LOCAIS) . '}';
    $dias = [];
    for ($i = 0; $i < $horizonte; $i++) $dias[] = date('Y-m-d', strtotime($hoje . " +{$i} days"));
    $ultimo = end($dias);

    // ── Materiais, estoque e reserva ──────────────────────────────────────────
    $mat = [];
    foreach (pcPg($pg, "
        SELECT P.PRO_CODIGO, MAX(P.PRO_DESCRICAO) AS PRODUTO, MAX(P.PRO_UNIDADE) AS UNIDADE,
               COALESCE(SUM(ELS.ELS_UP_SALDO), 0) AS ESTOQUE,
               COALESCE(SUM(ELS.ELS_UP_RESERVADO), 0) AS RESERVA
          FROM PRODUTO P
          JOIN PRODUTO_X_EMPRESA PXE ON PXE.PRO_CODIGO = P.PRO_CODIGO AND PXE.EMP_CODIGO = $1
          LEFT JOIN ESTOQUE_LOCAIS_SALDO ELS ON ELS.PRO_CODIGO = P.PRO_CODIGO AND ELS.ELC_CODIGO = ANY($3::int[])
         WHERE P.GRP_CODIGO = ANY($2::int[])
         GROUP BY P.PRO_CODIGO", [PC_EMPRESA, $grupos, $locais]) as $r) {
        $mat[(int) $r['pro_codigo']] = [
            'codigo'   => (int) $r['pro_codigo'],
            'produto'  => trim((string) $r['produto']),
            'unidade'  => trim((string) $r['unidade']),
            'estoque'  => (float) $r['estoque'],
            'reserva'  => (float) $r['reserva'],
            'ops'      => [],
            'compras'  => [],
            'entradas' => [],
            'qtd_receber' => 0.0,
            'qtd_atrasada' => 0.0,
            'qtd_sem_previsao' => 0.0,
            'compra_sem_unidade' => 0,
        ];
    }

    // ── OPs abertas, a saída prevista do pedido e o previsto de cada material ──
    // Pedido da OP: vínculo gravado na geração da OP (IMPORT_VENDA_OP / IMPORT_OP_VENDA),
    // com VENDA_REF numérico de reserva. Saída = menor VENDAS.DATA_FINALIZA dos pedidos.
    foreach (pcPg($pg, "
        WITH OP_ABERTA AS (
            SELECT PR.PROD_CODIGO, PR.VENDA_REF, PR.CLI_CODIGO
              FROM PRODUCAO PR
             WHERE PR.EMP_CODIGO = $1 AND PR.DATA_FINALIZA IS NULL
               AND COALESCE(UPPER(TRIM(CAST(PR.FINALIZADO AS VARCHAR(20)))), '') NOT IN ('S', 'Y', 'T', '1', 'TRUE')
        ), OP_VENDA AS (
            SELECT I.PROD_CODIGO, I.VEN_COD_PEDIDO FROM IMPORT_VENDA_OP I JOIN OP_ABERTA O ON O.PROD_CODIGO = I.PROD_CODIGO
            UNION
            SELECT I.PROD_CODIGO, I.VEN_COD_PEDIDO FROM IMPORT_OP_VENDA I JOIN OP_ABERTA O ON O.PROD_CODIGO = I.PROD_CODIGO
             WHERE I.EMP_CODIGO = $1
            UNION
            SELECT O.PROD_CODIGO, CAST(TRIM(O.VENDA_REF) AS INTEGER) FROM OP_ABERTA O
             WHERE TRIM(O.VENDA_REF) ~ '^[0-9]+$'
               AND NOT EXISTS (SELECT 1 FROM IMPORT_VENDA_OP I WHERE I.PROD_CODIGO = O.PROD_CODIGO)
        ), OP_DATA AS (
            SELECT O.PROD_CODIGO, MIN(CAST(V.DATA_FINALIZA AS DATE)) AS SAIDA,
                   STRING_AGG(DISTINCT CAST(OV.VEN_COD_PEDIDO AS VARCHAR), ', ') AS PEDIDOS
              FROM OP_ABERTA O
              LEFT JOIN OP_VENDA OV ON OV.PROD_CODIGO = O.PROD_CODIGO
              LEFT JOIN VENDAS V ON V.VEN_COD_PEDIDO = OV.VEN_COD_PEDIDO AND V.EMP_CODIGO = $1
             GROUP BY O.PROD_CODIGO
        )
        SELECT ICP.PROD_CODIGO, ICP.PRO_CODIGO, SUM(COALESCE(ICP.ITE_QTD_PREVISTA, 0)) AS PREVISTO,
               OD.SAIDA, OD.PEDIDOS, C.CLI_NOME
          FROM ITENS_COMPOSICAO_PRODUCAO ICP
          JOIN OP_DATA OD ON OD.PROD_CODIGO = ICP.PROD_CODIGO
          JOIN OP_ABERTA O ON O.PROD_CODIGO = ICP.PROD_CODIGO
          LEFT JOIN CLIENTES C ON C.CLI_CODIGO = O.CLI_CODIGO
         WHERE COALESCE(ICP.ITE_QTD_PREVISTA, 0) > 0
         GROUP BY ICP.PROD_CODIGO, ICP.PRO_CODIGO, OD.SAIDA, OD.PEDIDOS, C.CLI_NOME", [PC_EMPRESA]) as $r) {
        $p = (int) $r['pro_codigo'];
        if (!isset($mat[$p])) continue;
        $saida = $r['saida'] ? substr((string) $r['saida'], 0, 10) : null;
        $mat[$p]['ops'][] = [
            'op'      => (int) $r['prod_codigo'],
            'pedido'  => (string) ($r['pedidos'] ?? ''),
            'cliente' => trim((string) ($r['cli_nome'] ?? '')),
            'saida'   => $saida,
            'dia'     => pcDiaConsumo($saida, $hoje),
            'qtd'     => round((float) $r['previsto'], 3),
        ];
    }

    // ── Compras em aberto (sem filtro de ano) ─────────────────────────────────
    foreach (pcPg($pg, "
        SELECT PE.PE_CODIGO, PE.PE_NUM, PE.PE_DATA, PE.PE_DATA_ENTREGA, IP.PRO_CODIGO,
               (IP.ITE_QTD - COALESCE(IP.ITE_QTD_ENTREGUE, 0)) AS PENDENTE, IP.ITE_QTD, IP.ITE_QTD_UP,
               COALESCE(IP.ITE_UNIDADE, '') AS UN, COALESCE(IP.ITE_UNIDADE_UP, '') AS UN_UP,
               F.FOR_NOME
          FROM PEDIDO PE
          JOIN ITENS_PEDIDO IP ON IP.PE_CODIGO = PE.PE_CODIGO
          LEFT JOIN FORNECEDOR F ON F.FOR_CODIGO = PE.FOR_CODIGO
         WHERE PE.EMP_CODIGO = $1 AND PE.PE_STATUS IN (1, 2)
           AND (IP.ITE_QTD - COALESCE(IP.ITE_QTD_ENTREGUE, 0)) > 0", [PC_EMPRESA]) as $r) {
        $p = (int) $r['pro_codigo'];
        if (!isset($mat[$p])) continue;
        $qtd = pcQtdNaUnidade((float) $r['pendente'], (float) $r['ite_qtd'], (float) $r['ite_qtd_up'], $r['un'], $r['un_up'], $mat[$p]['unidade']);
        if ($qtd === null) {
            $mat[$p]['compra_sem_unidade']++;
            continue;
        }
        $entrega = $r['pe_data_entrega']
            ? date('Y-m-d', strtotime(substr((string) $r['pe_data_entrega'], 0, 10) . ' +' . PC_DIAS_TRANSPORTE . ' days'))
            : null;
        $situacao = $entrega === null ? 'sem_previsao' : ($entrega < $hoje ? 'atrasada' : 'prevista');
        $mat[$p]['qtd_receber'] += $qtd;
        if ($situacao === 'atrasada') $mat[$p]['qtd_atrasada'] += $qtd;
        if ($situacao === 'sem_previsao') $mat[$p]['qtd_sem_previsao'] += $qtd;
        if ($situacao === 'prevista' && $entrega <= $ultimo) {
            $mat[$p]['entradas'][$entrega] = ($mat[$p]['entradas'][$entrega] ?? 0.0) + $qtd;
        }
        $mat[$p]['compras'][] = [
            'pedido'     => (int) $r['pe_codigo'],
            'numero'     => trim((string) ($r['pe_num'] ?? '')),
            'fornecedor' => trim((string) ($r['for_nome'] ?? '')),
            'emissao'    => substr((string) $r['pe_data'], 0, 10),
            'entrega'    => $entrega,
            'situacao'   => $situacao,
            'qtd'        => round($qtd, 3),
            'no_horizonte' => $situacao === 'prevista' && $entrega <= $ultimo,
        ];
    }

    // ── Projeção ──────────────────────────────────────────────────────────────
    $saida = [];
    foreach ($mat as $m) {
        if (!$m['ops'] && !$m['compras'] && abs($m['reserva']) <= PC_TOLERANCIA) continue;
        $dist = pcDistribuirReserva($m['reserva'], $m['ops'], $hoje);
        $consumo = array_filter($dist['consumo'], static fn ($d) => $d <= $ultimo, ARRAY_FILTER_USE_KEY);
        $proj = pcProjetar($m['estoque'], $consumo, $m['entradas'], $dias);

        $qtdOpSemData = array_sum(array_map(static fn ($o) => $o['saida'] === null ? $o['qtd'] : 0, $m['ops']));
        usort($m['compras'], static fn ($a, $b) => [$a['entrega'] ?? '9999', $a['pedido']] <=> [$b['entrega'] ?? '9999', $b['pedido']]);
        $m['qtd_op']          = $dist['qtd_op'];
        $m['reserva_sem_op']  = $dist['sem_op'];
        $m['qtd_op_sem_data'] = round($qtdOpSemData, 3);
        $m['estoque_futuro']  = round($m['estoque'] + $m['qtd_receber'] - $m['reserva'], 3);
        $m['necessidade']     = round(max(-$m['estoque_futuro'], 0), 3);
        $m['conferencia']     = pcConferencia($m['reserva'], $dist['qtd_op'], $qtdOpSemData);
        $m['consumo_total']   = round(array_sum($consumo), 3);
        $m['entrada_total']   = round(array_sum($m['entradas']), 3);
        $m['consumo_dia']     = array_map(static fn ($d) => round($consumo[$d] ?? 0, 3), $dias);
        $m['entrada_dia']     = array_map(static fn ($d) => round($m['entradas'][$d] ?? 0, 3), $dias);
        foreach ($m as $k => $v) if (is_float($v)) $m[$k] = round($v, 3);
        unset($m['entradas']);
        $m += $proj;
        $m['acao'] = pcAcao($m);
        $saida[] = $m;
    }
    usort($saida, static fn ($a, $b) =>
        [$a['ruptura'] === null, $a['ruptura'] ?? '', $a['estoque_futuro']] <=> [$b['ruptura'] === null, $b['ruptura'] ?? '', $b['estoque_futuro']]);

    return ['hoje' => $hoje, 'dias' => $dias, 'materiais' => $saida];
}
