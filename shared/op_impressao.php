<?php
declare(strict_types=1);

// ══════════════════════════════════════════════════════════════════════════════
//  DOMBAG — Impressão da OP (dados e regras)
//  Tela: modules/pcp/op_impressao.php (/pcp/painel-ops/imprimir?op=N)
//
//  Tudo vem do Yzidro, só leitura:
//    PRODUCAO + IMPORT_VENDA_OP (pedido; VENDA_REF numérico de reserva)
//    ITENS_PRODUCAO                 itens da OP
//    ITENS_COMPOSICAO_PRODUCAO      composição da OP (ITE_QTD por unidade, ITE_QTD_PREVISTA total),
//                                   ligada ao item por ITE_CODIGO_ITENS_PRODUCAO
//    OP_ITENS_ETAPAS.ICP_CODIGO     etapa de cada material (corte do corpo, impressão...)
//    OP_ITENS_CONSUMIDOS / _PRODUZIDOS   consumo real das OPs anteriores do mesmo produto
//
//  O que o Yzidro não guarda (medidas de corte, costura do fundo, boca, válvulas)
//  sai do nome do produto e das regras da ficha técnica da Precificação
//  (public/js/precificacao/ficha.js e nome.js). O que é padrão vai marcado como
//  estimado ('est' => true) e a folha mostra um asterisco.
//  Valores (preço, custo, mão de obra, comissão, frete) nunca entram.
// ══════════════════════════════════════════════════════════════════════════════

const OPI_GRP_SACARIA   = 5;
const OPI_GRP_BAG       = 6;
const OPI_GRP_FORA      = [1, 18];      // GERAL (mão de obra, frete) e ESCRITÓRIO (comissão)
const OPI_HIST_OPS      = 6;            // OPs anteriores do mesmo produto no histórico
const OPI_GRAM_LAM_LEVE = 61;           // g/m² dos laminados leves (medido nas fichas de sacaria)
const OPI_DENS_PE       = 920;          // kg/m³ do polietileno do liner

// Etapas do Yzidro (ETAPA_PRODUCAO.EP_CODIGO) por papel na folha
const OPI_EP_CORTE      = [1, 2, 3, 4, 12, 16, 19, 20, 21, 22, 23];
const OPI_EP_IMPRESSAO  = [6, 11];
const OPI_EP_COSTURA    = [7, 8, 9, 10, 17, 18];
const OPI_EP_NOMES = [
    1 => 'Corpo', 2 => 'Tampa', 3 => 'Fundo', 4 => 'Alças', 5 => 'Análise', 6 => 'Impressão',
    7 => 'Costura alça', 8 => 'Costura acessório', 9 => 'Costura fundo', 10 => 'Costura tampa',
    11 => 'Impressão', 12 => 'Corte', 13 => 'Ilhós', 14 => 'Valvuladeira', 15 => 'Alça', 16 => 'Liner',
    17 => 'Flap', 18 => 'Corpo travado', 19 => 'Trava (tecido)', 20 => 'Trava (rede)',
    21 => 'Válvula superior', 22 => 'Válvula inferior', 23 => 'Saia',
];
// Máquina sugerida por etapa (CENTRO_TRABALHO ativos)
const OPI_EP_MAQUINA = [
    1 => 'Corte Bag Máq 01, 02 ou 03', 2 => 'Corte Bag Máq 01', 3 => 'Corte Bag Máq 01', 4 => 'Corte de Alça',
    12 => 'Corte Sacaria 1, 2 ou 3', 16 => 'Corte Liner', 6 => 'Impressão Bag',
];

// Cor de tela aproximada dos Pantones mais usados (só para identificar; vale o Pantone)
const OPI_PANTONE = [
    'PRETO' => '#1a1a1a', 'BLACK' => '#1a1a1a', 'BRANCO' => '#ffffff', '187' => '#a6192e', '1235' => '#ffb81c',
    '485' => '#da291c', '032' => '#ef3340', '186' => '#c8102e', '199' => '#d50032', '286' => '#0033a0',
    '293' => '#003da5', '300' => '#005eb8', '072' => '#10069f', 'REFLEX' => '#001489', 'PROCESS BLUE' => '#0085ca',
    '354' => '#00b140', '355' => '#009639', '348' => '#00843d', '109' => '#ffd100', '116' => '#ffcd00',
    '021' => '#fe5000', '151' => '#ff8200', '165' => '#ff6720', '2925' => '#009cde', '7406' => '#f1c400',
    '469' => '#693f23', '4625' => '#4f2c1d', 'CINZA' => '#8a8d8f', 'COOL GRAY' => '#8a8d8f',
];

// ── Utilidades ────────────────────────────────────────────────────────────────

function opiPg($pg, string $sql, array $params = []): array
{
    $res = pg_query_params($pg, $sql, $params);
    if (!$res) throw new RuntimeException('Erro no Yzidro: ' . pg_last_error($pg));
    $linhas = pg_fetch_all($res) ?: [];
    pg_free_result($res);
    return $linhas;
}

function opiNum(float $v, int $d = 0): string
{
    return number_format($v, $d, ',', '.');
}

/** Número com até $d casas, sem zeros à direita (2,5 · 0,13 · 3). */
function opiNumCurto(float $v, int $d = 3): string
{
    $s = number_format($v, $d, ',', '.');
    return str_contains($s, ',') ? rtrim(rtrim($s, '0'), ',') : $s;
}

function opiData(?string $v): string
{
    $v = trim((string) $v);
    if ($v === '') return '';
    $ts = strtotime(substr($v, 0, 10));
    return $ts ? date('d/m/Y', $ts) : '';
}

function opiMediana(array $v): ?float
{
    $v = array_values(array_filter($v, static fn ($x) => $x !== null));
    if (!$v) return null;
    sort($v);
    $n = count($v);
    return $n % 2 ? (float) $v[intdiv($n, 2)] : ($v[$n / 2 - 1] + $v[$n / 2]) / 2;
}

function opiSemAcento(string $s): string
{
    $s = mb_strtoupper($s, 'UTF-8');
    return strtr($s, ['Á' => 'A', 'À' => 'A', 'Â' => 'A', 'Ã' => 'A', 'É' => 'E', 'Ê' => 'E', 'Í' => 'I',
        'Ó' => 'O', 'Ô' => 'O', 'Õ' => 'O', 'Ú' => 'U', 'Ç' => 'C']);
}

// ── Observação do pedido: só o que serve à fábrica ────────────────────────────

/**
 * Tira da observação do pedido valores e assuntos financeiros/fiscais.
 * Devolve ['linhas' => [...], 'cliche' => 'CM S45X85-01' ou ''].
 */
function opiObsProducao(string $obs): array
{
    $t = opiSemAcento(str_replace("\r", '', $obs));
    $cliche = '';
    if (preg_match('/CLICH[E]\s*(?:N[O°º.]?\s*)?([A-Z]{1,5}[\s-]?[A-Z]?\d[A-Z0-9X-]{2,20})/', $t, $m)) {
        $cliche = trim($m[1]);
    }
    $fin = '/R\$|\$|\d{1,3}(?:\.\d{3})*,\d{2}\b|\b(PAGO|PAGAR|PAGAMENTO|AVISTA|A VISTA|ENTRADA|PARCELA|BOLETO|RECIBO|IPI|ICMS|ISENCAO|ISENTO|NOTA FISCAL|\bNF\b|FATURA|DESCONTO|VALOR|PRECO|COMISSAO|DIAS? DDL|\d+\s*DIAS\s*(?:DDL|BOLETO))\b/';
    $linhas = [];
    foreach (explode("\n", $t) as $l) {
        $l = trim(preg_replace('/\s+/', ' ', $l));
        if ($l === '' || preg_match($fin, $l)) continue;
        $linhas[] = $l;
    }
    return ['linhas' => $linhas, 'cliche' => $cliche];
}

// ── Leitura do nome dos produtos ──────────────────────────────────────────────

/** Sacaria: "SACARIA 45X85 COM IMPRESSAO LAM BRANCA (CILINDRO 89)". */
function opiNomeSacaria(string $nome): array
{
    $t = opiSemAcento($nome);
    $r = ['L' => 0, 'C' => 0, 'corte' => 0, 'cilindro' => 0, 'extra' => 4, 'valvulada' => false,
          'impressa' => false, 'tecido' => '', 'cor' => '', 'corte_est' => false];
    if (preg_match('/(\d{2,3})\s*X\s*(\d{2,3})/', $t, $m)) { $r['L'] = (int) $m[1]; $r['C'] = (int) $m[2]; }
    $r['valvulada'] = (bool) preg_match('/VALVULAD|VALVULA\b/', $t);
    $r['impressa']  = (bool) preg_match('/COM IMPRESS|IMPRESSA\b|IMPRESSO\b/', $t) && !preg_match('/SEM IMPRESS/', $t);
    if (preg_match('/\bCILINDRO\s*(\d{2,3})/', $t, $m)) $r['cilindro'] = (int) $m[1];
    if (preg_match('/\bCORTE\s*(\d{2,3})/', $t, $m)) $r['corte'] = (int) $m[1];
    elseif ($r['cilindro']) $r['corte'] = $r['cilindro'];
    if ($r['valvulada']) $r['extra'] = 16;
    if (!$r['corte'] && $r['C']) { $r['corte'] = $r['C'] + $r['extra']; $r['corte_est'] = true; }
    elseif ($r['corte'] && $r['C']) $r['extra'] = $r['corte'] - $r['C'];
    $r['tecido'] = preg_match('/\bLAM/', $t) ? 'Laminado' : (preg_match('/\bCONV/', $t) ? 'Convencional' : '');
    $r['cor'] = preg_match('/TRANSP/', $t) ? 'Transparente' : (preg_match('/CARIJ/', $t) ? 'Carijó' : (preg_match('/BRANC/', $t) ? 'Branco' : ''));
    return $r;
}

/** Big bag: "BIG BAG CDB6 190G 90X90X150 COM IMPRESSAO C/ LINER". Regras de public/js/precificacao/nome.js. */
function opiNomeBag(string $nome): array
{
    $t = opiSemAcento($nome);
    $r = ['modelo' => 0, 'L' => 0, 'C' => 0, 'A' => 0, 'gram' => 0, 'tampa' => false, 'saia' => false,
          'vs' => false, 'vi' => false, 'liner' => false, 'travado' => false, 'impressa' => false];
    if (preg_match('/\bCDB\s*([1-6])\b/', $t, $m)) $r['modelo'] = (int) $m[1];
    if (preg_match('/(\d{2,3})\s*X\s*(\d{2,3})\s*X\s*(\d{2,3})/', $t, $m)) { $r['L'] = (int) $m[1]; $r['C'] = (int) $m[2]; $r['A'] = (int) $m[3]; }
    if (preg_match('/\b(\d{3})\s*G\b/', $t, $m)) $r['gram'] = (int) $m[1];
    $m6 = $r['modelo'];
    $r['tampa'] = in_array($m6, [5, 6], true) || (bool) preg_match('/FECHADO|TAMPA/', $t);
    $r['saia']  = in_array($m6, [2, 4], true) || (bool) preg_match('/\bSAIA\b/', $t);
    $r['vs']    = in_array($m6, [5, 6], true);
    $r['vi']    = in_array($m6, [3, 4, 6], true);
    if ($r['vs'] && !$r['saia']) $r['tampa'] = true;
    $r['liner']   = (bool) preg_match('/LINER/', $t);
    $r['travado'] = (bool) preg_match('/TRAVAD/', $t);
    $r['impressa'] = (bool) preg_match('/COM IMPRESS/', $t) && !preg_match('/SEM IMPRESS/', $t);
    return $r;
}

/** Tecido: "TEC TUBULAR 90X90X160G", "TEC PLANO 100X160G", "TEC LAMINADO 65 - LEVE - BRANCO". */
function opiNomeTecido(string $nome): array
{
    $t = opiSemAcento($nome);
    $r = ['tipo' => '', 'largura' => 0, 'perimetro' => 0, 'gram' => 0, 'dims' => ''];
    if (preg_match('/TUBULAR\s*(\d{2,3})\s*X\s*(\d{2,3})(?:\s*X\s*(\d{2,3})\s*G)?/', $t, $m)) {
        $r['tipo'] = 'tubular';
        $r['dims'] = $m[1] . 'x' . $m[2];
        $r['perimetro'] = 2 * ((int) $m[1] + (int) $m[2]);
        $r['largura'] = intdiv($r['perimetro'], 2);
        if (!empty($m[3])) $r['gram'] = (int) $m[3];
    } elseif (preg_match('/PLANO\s*(\d{2,3})(?:\s*X\s*(\d{2,3})\s*G)?/', $t, $m)) {
        $r['tipo'] = 'plano';
        $r['largura'] = (int) $m[1];
        if (!empty($m[2])) $r['gram'] = (int) $m[2];
    } elseif (preg_match('/(LAMINADO|CONVENCIONAL|CARIJO)\s*(\d{2,3})/', $t, $m)) {
        $r['tipo'] = 'tubo';
        $r['largura'] = (int) $m[2];
        if (preg_match('/LEVE/', $t)) $r['gram'] = OPI_GRAM_LAM_LEVE;
    }
    if (!$r['gram'] && preg_match('/(\d{2,3})\s*G\b/', $t, $m)) $r['gram'] = (int) $m[1];
    return $r;
}

/** Papel de um material na OP, pela etapa e pelo nome. */
function opiPapel(array $m, int $grpItem): string
{
    $ep = (int) ($m['ep'] ?? 0);
    $n = opiSemAcento((string) $m['nome']);
    if (str_starts_with($n, 'TINTA')) return 'tinta';
    if (str_contains($n, 'SOLVENTE')) return 'solvente';
    if (str_starts_with($n, 'FIO') || str_starts_with($n, 'LINHA')) return 'fio';
    if (str_contains($n, 'FITILHO')) return 'fitilho';
    if (str_contains($n, 'CADARCO')) return 'cadarco';
    if (str_contains($n, 'PORTA ETIQUETA')) return 'porta';
    if (str_contains($n, 'ETIQUETA')) return 'etiqueta';
    if (str_contains($n, 'SACOS PLASTICO') || str_contains($n, 'SACO PLASTICO')) return 'embalagem';
    if ($grpItem === OPI_GRP_BAG && $ep === 12) return 'valvula';
    if (in_array($ep, OPI_EP_CORTE, true)) return 'peca';
    if (str_starts_with($n, 'TEC')) return $grpItem === OPI_GRP_BAG ? 'peca' : 'tecido';
    if (str_contains($n, 'LINER')) return 'peca';
    if (str_starts_with($n, 'ALCA')) return 'peca';
    return 'outro';
}

// ── Busca no Yzidro ───────────────────────────────────────────────────────────

function opiBuscar($pg, int $op): ?array
{
    $cab = opiPg($pg, "
        SELECT PR.PROD_CODIGO, PR.PROD_DATA, PR.DATA_FINALIZA, PR.EMP_CODIGO, TRIM(COALESCE(PR.VENDA_REF, '')) AS VENDA_REF,
               PR.LOTE_CLIENTE, C.CLI_NOME, C.CLI_CIDADE,
               (SELECT MIN(I.VEN_COD_PEDIDO) FROM IMPORT_VENDA_OP I WHERE I.PROD_CODIGO = PR.PROD_CODIGO) AS PED_IMPORT
          FROM PRODUCAO PR
          LEFT JOIN CLIENTES C ON C.CLI_CODIGO = PR.CLI_CODIGO
         WHERE PR.PROD_CODIGO = $1", [$op]);
    if (!$cab) return null;
    $cab = $cab[0];
    $pedido = (int) ($cab['ped_import'] ?? 0);
    if (!$pedido && preg_match('/^\d+$/', (string) $cab['venda_ref'])) $pedido = (int) $cab['venda_ref'];

    $venda = null;
    if ($pedido) {
        $v = opiPg($pg, "SELECT VEN_DATA, DATA_FINALIZA, FATURADO, EST_CODIGO, VEN_OBS FROM VENDAS WHERE VEN_COD_PEDIDO = $1 LIMIT 1", [$pedido]);
        $venda = $v[0] ?? null;
    }

    $itens = opiPg($pg, "
        SELECT IP.ITE_CODIGO, IP.PRO_CODIGO, P.PRO_DESCRICAO, P.GRP_CODIGO, IP.ITE_QTD
          FROM ITENS_PRODUCAO IP
          JOIN PRODUTO P ON P.PRO_CODIGO = IP.PRO_CODIGO
         WHERE IP.PROD_CODIGO = $1
         ORDER BY IP.ITE_CODIGO", [$op]);

    $comp = opiPg($pg, "
        SELECT ICP.ICP_CODIGO, ICP.ITE_CODIGO_ITENS_PRODUCAO AS ITEM, ICP.ITE_CODIGO AS ACABADO, ICP.PRO_CODIGO,
               P.PRO_DESCRICAO, P.GRP_CODIGO, COALESCE(NULLIF(TRIM(ICP.ITE_UNIDADE), ''), P.PRO_UNIDADE) AS UNIDADE,
               ICP.ITE_QTD, ICP.ITE_QTD_PREVISTA, P.PRO_FATOR_CONVERSAO, P.PRO_SEGUNDA_UNIDADE, P.PRO_CONTROLA_LOTE,
               (SELECT MIN(E.EP_CODIGO) FROM OP_ITENS_ETAPAS E WHERE E.ICP_CODIGO = ICP.ICP_CODIGO) AS EP_CODIGO
          FROM ITENS_COMPOSICAO_PRODUCAO ICP
          JOIN PRODUTO P ON P.PRO_CODIGO = ICP.PRO_CODIGO
         WHERE ICP.PROD_CODIGO = $1 AND P.GRP_CODIGO <> ALL($2::int[])
         ORDER BY ICP.ICP_CODIGO", [$op, '{' . implode(',', OPI_GRP_FORA) . '}']);

    $produtos = array_values(array_unique(array_map(static fn ($i) => (int) $i['pro_codigo'], $itens)));
    $hist = $abertas = $faces = [];
    if ($produtos) {
        $arr = '{' . implode(',', $produtos) . '}';
        // OPs anteriores finalizadas do mesmo produto: produzido e consumido por material
        $ops = opiPg($pg, "
            SELECT X.PROD_CODIGO, X.PRO_CODIGO FROM (
              SELECT IP.PROD_CODIGO, IP.PRO_CODIGO,
                     ROW_NUMBER() OVER (PARTITION BY IP.PRO_CODIGO ORDER BY IP.PROD_CODIGO DESC) AS RN
                FROM ITENS_PRODUCAO IP
                JOIN PRODUCAO PR ON PR.PROD_CODIGO = IP.PROD_CODIGO
               WHERE IP.PRO_CODIGO = ANY($1::int[]) AND PR.PROD_CODIGO <> $2 AND PR.DATA_FINALIZA IS NOT NULL
            ) X WHERE X.RN <= " . OPI_HIST_OPS, [$arr, $op]);
        if ($ops) {
            $opsArr = '{' . implode(',', array_unique(array_map(static fn ($o) => (int) $o['prod_codigo'], $ops))) . '}';
            $prod = [];
            foreach (opiPg($pg, "SELECT PROD_CODIGO, PRO_CODIGO, SUM(OIP_QTD) AS Q FROM OP_ITENS_PRODUZIDOS
                                  WHERE PROD_CODIGO = ANY($1::int[]) GROUP BY 1, 2", [$opsArr]) as $r) {
                $prod[(int) $r['prod_codigo']][(int) $r['pro_codigo']] = (float) $r['q'];
            }
            $cons = [];
            foreach (opiPg($pg, "SELECT PROD_CODIGO, PRO_CODIGO_ACABADO, PRO_CODIGO, SUM(OIC_QTD) AS Q FROM OP_ITENS_CONSUMIDOS
                                  WHERE PROD_CODIGO = ANY($1::int[]) GROUP BY 1, 2, 3", [$opsArr]) as $r) {
                $cons[(int) $r['prod_codigo']][(int) $r['pro_codigo_acabado']][(int) $r['pro_codigo']] = (float) $r['q'];
            }
            // Impressão apontada por peça na OP (bag: uma por face)
            $imp = [];
            foreach (opiPg($pg, "SELECT PROD_CODIGO, PRO_CODIGO, SUM(OIAP_QTD_PRODUZIDA) AS Q FROM OP_ITENS_ATIVIDADES_APONTADAS
                                  WHERE PROD_CODIGO = ANY($1::int[]) AND ATP_CODIGO IN (4, 13) AND NOT OIAP_EXCLUIDO
                                    AND TRIM(OIAP_STATUS) <> 'C' GROUP BY 1, 2", [$opsArr]) as $r) {
                $imp[(int) $r['prod_codigo']][(int) $r['pro_codigo']] = (float) $r['q'];
            }
            foreach ($ops as $o) {
                $po = (int) $o['prod_codigo'];
                $pp = (int) $o['pro_codigo'];
                $un = $prod[$po][$pp] ?? 0.0;
                if ($un <= 0) continue;
                $hist[$pp][] = ['op' => $po, 'un' => $un, 'cons' => $cons[$po][$pp] ?? [], 'imp' => $imp[$po][$pp] ?? 0.0];
            }
            foreach ($hist as &$h) usort($h, static fn ($a, $b) => $a['op'] <=> $b['op']);
            unset($h);
        }
        foreach (opiPg($pg, "
            SELECT IP.PRO_CODIGO, IP.PROD_CODIGO, IP.ITE_QTD
              FROM ITENS_PRODUCAO IP
              JOIN PRODUCAO PR ON PR.PROD_CODIGO = IP.PROD_CODIGO
             WHERE IP.PRO_CODIGO = ANY($1::int[]) AND PR.PROD_CODIGO <> $2 AND PR.DATA_FINALIZA IS NULL
               AND COALESCE(UPPER(TRIM(CAST(PR.FINALIZADO AS VARCHAR(20)))), '') NOT IN ('S', 'Y', 'T', '1', 'TRUE')
               AND PR.PROD_DATA >= CURRENT_DATE - 120
             ORDER BY IP.PROD_CODIGO LIMIT 10", [$arr, $op]) as $r) {
            $abertas[(int) $r['pro_codigo']][] = ['op' => (int) $r['prod_codigo'], 'qtd' => (float) $r['ite_qtd']];
        }
    }

    return ['cab' => $cab, 'pedido' => $pedido, 'venda' => $venda, 'itens' => $itens, 'comp' => $comp,
            'hist' => $hist, 'abertas' => $abertas];
}

// ── Montagem das folhas ───────────────────────────────────────────────────────

/**
 * Monta o modelo da impressão a partir do que opiBuscar devolveu.
 * $hoje = 'AAAA-MM-DD' (para saber se a saída já passou).
 */
function opiMontar(array $raw, string $hoje): array
{
    $cab = $raw['cab'];
    $venda = $raw['venda'] ?? null;
    $obs = opiObsProducao((string) ($venda['ven_obs'] ?? ''));
    $saida = $venda ? substr((string) ($venda['data_finaliza'] ?? ''), 0, 10) : '';
    $faturado = strtoupper(trim((string) ($venda['faturado'] ?? ''))) === 'Y';

    $op = [
        'op'        => (int) $cab['prod_codigo'],
        'emissao'   => opiData($cab['prod_data'] ?? ''),
        'finalizada'=> opiData($cab['data_finaliza'] ?? ''),
        'pedido'    => (int) $raw['pedido'],
        'data_ped'  => opiData($venda['ven_data'] ?? ''),
        'saida'     => opiData($saida),
        'vencida'   => $saida !== '' && !$faturado && $saida < $hoje && empty($cab['data_finaliza']),
        'faturado'  => $faturado,
        'cliente'   => trim((string) ($cab['cli_nome'] ?? '')),
        'cidade'    => trim((string) ($cab['cli_cidade'] ?? '')),
        'lote_cli'  => trim((string) ($cab['lote_cliente'] ?? '')),
        'obs'       => $obs['linhas'],
        'cliche'    => $obs['cliche'],
        'itens'     => [],
        'alertas'   => [],
    ];

    $porItem = $porAcabado = [];
    foreach ($raw['comp'] as $c) {
        $porItem[(int) ($c['item'] ?: 0)][] = $c;
        $porAcabado[(int) $c['acabado']][] = $c;
    }

    $n = 0;
    foreach ($raw['itens'] as $it) {
        $n++;
        $grp = (int) $it['grp_codigo'];
        $qtd = (float) $it['ite_qtd'];
        $comp = $porItem[(int) $it['ite_codigo']] ?? ($porAcabado[(int) $it['pro_codigo']] ?? []);
        $mats = [];
        foreach ($comp as $c) {
            $m = [
                'cod' => (int) $c['pro_codigo'], 'nome' => trim((string) $c['pro_descricao']), 'grp' => (int) $c['grp_codigo'],
                'un' => strtoupper(trim((string) $c['unidade'])), 'por' => (float) $c['ite_qtd'],
                'total' => (float) $c['ite_qtd_prevista'] ?: (float) $c['ite_qtd'] * $qtd,
                'ep' => (int) ($c['ep_codigo'] ?? 0), 'fator' => (float) ($c['pro_fator_conversao'] ?? 0),
                'un2' => strtoupper(trim((string) ($c['pro_segunda_unidade'] ?? ''))), 'lote' => ($c['pro_controla_lote'] ?? '') === 'Y',
            ];
            $m['papel'] = opiPapel($m, $grp);
            $mats[] = $m;
        }
        $item = [
            'n' => $n, 'cod' => (int) $it['pro_codigo'], 'nome' => trim((string) $it['pro_descricao']), 'grp' => $grp,
            'tipo' => $grp === OPI_GRP_SACARIA ? 'sacaria' : ($grp === OPI_GRP_BAG ? 'bag' : 'outro'),
            'qtd' => $qtd, 'mats' => $mats, 'alertas' => [], 'hist' => $raw['hist'][(int) $it['pro_codigo']] ?? [],
            'abertas' => $raw['abertas'][(int) $it['pro_codigo']] ?? [],
        ];
        $item['tem_impressao'] = (bool) array_filter($mats, static fn ($m) => in_array($m['ep'], OPI_EP_IMPRESSAO, true));
        $item['curto'] = preg_match('/(\d{2,3}\s*X\s*\d{2,3}(?:\s*X\s*\d{2,3})?)/i', $item['nome'], $mm) ? strtolower(str_replace(' ', '', $mm[1])) : $item['nome'];

        if ($item['tipo'] === 'sacaria') opiMontarSacaria($item);
        elseif ($item['tipo'] === 'bag') opiMontarBag($item);
        opiConsumo($item);

        if ($item['tem_impressao'] && !array_filter($mats, static fn ($m) => $m['papel'] === 'tinta')) {
            $item['alertas'][] = ['Composição sem tinta', 'O produto tem impressão, mas a composição não tem tinta' . (array_filter($mats, static fn ($m) => $m['papel'] === 'solvente') ? ' (só solvente)' : '') . '. Separe as tintas pela prova.'];
        }
        $op['itens'][] = $item;
    }

    if ($op['vencida']) $op['alertas'][] = ['Saída vencida', 'A saída prevista do pedido (' . $op['saida'] . ') já passou e o pedido não foi faturado.'];
    $op['tem_impressao'] = (bool) array_filter($op['itens'], static fn ($i) => $i['tem_impressao']);
    $op['tem_bag'] = (bool) array_filter($op['itens'], static fn ($i) => $i['tipo'] === 'bag');
    $op['folhas'] = opiFolhas($op);
    return $op;
}

/**
 * A OP só com um dos produtos (item 'n'): cada produto é impresso separado.
 * Materiais, roteiro, folhas e fechamento passam a ser só desse produto.
 */
function opiSoItem(array $op, int $n): ?array
{
    $it = array_values(array_filter($op['itens'], static fn ($i) => $i['n'] === $n));
    if (!$it) return null;
    $op['total_itens'] = count($op['itens']);
    $op['itens'] = $it;
    $op['tem_impressao'] = $it[0]['tem_impressao'];
    $op['tem_bag'] = $it[0]['tipo'] === 'bag';
    $op['folhas'] = opiFolhas($op);
    return $op;
}

function opiAchar(array $mats, string $papel, ?int $ep = null): ?array
{
    foreach ($mats as $m) {
        if ($m['papel'] === $papel && ($ep === null || $m['ep'] === $ep)) return $m;
    }
    return null;
}

/** Sacaria: medidas do nome, tecido e fio da composição, gramatura pelo peso (regra da ficha.js). */
function opiMontarSacaria(array &$it): void
{
    $s = opiNomeSacaria($it['nome']);
    $tec = opiAchar($it['mats'], 'tecido') ?? opiAchar($it['mats'], 'peca');
    $fio = opiAchar($it['mats'], 'fio');
    $emb = opiAchar($it['mats'], 'embalagem');
    $s['tecido_mat'] = $tec;
    $s['fio_mat'] = $fio;
    $s['gram_calc'] = ($tec && $tec['un'] === 'KG' && $s['L'] && $s['corte'])
        ? $tec['por'] * 1000 / ($s['L'] / 100 * $s['corte'] / 100 * 2 * 1.02) : 0.0;
    $s['fardo'] = $emb && $emb['por'] > 0 ? (int) round(1 / $emb['por']) : 500;
    $it['fardos'] = (int) ceil($it['qtd'] / max(1, $s['fardo']));
    $it['impressa'] = $s['impressa'] || $it['tem_impressao'];
    $it['tem_impressao'] = $it['impressa'];
    $it['sac'] = $s;
}

/** Big bag: peças de corte, costuras e acessórios. Medidas de corte calculadas pelo peso. */
function opiMontarBag(array &$it): void
{
    $b = opiNomeBag($it['nome']);
    $amarr = ($b['vs'] && $b['tampa'] ? 1 : 0) + ($b['vi'] ? 2 : 0) + ($b['saia'] && !$b['tampa'] ? 1 : 0);
    $pecas = $costuras = [];
    $gramTec = 0;
    foreach ($it['mats'] as $m) {
        if ($m['papel'] === 'peca' || $m['papel'] === 'valvula') {
            $nomeP = $m['papel'] === 'valvula' ? ($b['vs'] && $b['vi'] ? 'Válvulas superior e inferior' : ($b['vi'] ? 'Válvula de descarga' : 'Válvula'))
                   : (OPI_EP_NOMES[$m['ep']] ?? ucfirst(mb_strtolower($m['nome'])));
            $p = ['nome' => $nomeP, 'mat' => $m, 'medida' => '', 'est' => false, 'qtd' => 1,
                  'maq' => OPI_EP_MAQUINA[$m['ep']] ?? ($m['ep'] === 12 ? 'Corte Sacaria' : '')];
            $tn = opiNomeTecido($m['nome']);
            $nomeM = opiSemAcento($m['nome']);
            if ($m['un'] === 'KG' && $tn['tipo'] === 'tubular' && $tn['perimetro'] && $tn['gram']) {
                $cm = $m['por'] / ($tn['perimetro'] / 100 * $tn['gram'] / 1000) * 100;
                $p['medida'] = 'Tubular ' . $tn['dims'] . ' (' . $tn['largura'] . ' cm deitado) × ≈ ' . opiNum($cm) . ' cm';
                $p['est'] = true;
                $gramTec = $gramTec ?: $tn['gram'];
            } elseif ($m['un'] === 'KG' && $tn['tipo'] === 'plano' && $tn['largura'] && $tn['gram']) {
                $cm = $m['por'] / ($tn['largura'] / 100 * $tn['gram'] / 1000) * 100;
                $p['medida'] = '≈ ' . $tn['largura'] . ' × ' . opiNum($cm) . ' cm';
                $p['est'] = true;
                $gramTec = $gramTec ?: $tn['gram'];
            } elseif ($m['papel'] === 'valvula' && $m['un'] === 'KG' && $tn['largura']) {
                $nv = ($b['vs'] ? 1 : 0) + ($b['vi'] ? 1 : 0) ?: 1;
                $p['qtd'] = $nv;
                $diam = 2 * $tn['largura'] / M_PI;
                $comp = $tn['gram'] ? $m['por'] / (2 * $tn['largura'] / 100 * $tn['gram'] / 1000) * 100 / $nv : 0;
                $p['medida'] = 'Tubo ' . $tn['largura'] . ' cm (Ø ≈ ' . opiNum($diam) . ')' . ($comp ? ' × ≈ ' . opiNum($comp) . ' cm cada' : '');
                $p['est'] = true;
            } elseif (str_contains($nomeM, 'LINER') && $m['un'] === 'KG' && preg_match('/(\d{2,3})\s*X\s*0?[,.](\d+)/', $nomeM, $mm)) {
                $larg = (int) $mm[1];
                $esp = (float) ('0.' . $mm[2]);                       // cm
                $cm = $m['por'] / (2 * $larg / 100 * $esp / 100 * OPI_DENS_PE) * 100;
                $p['medida'] = $larg . ' cm deitado × ≈ ' . opiNum($cm) . ' cm, ' . opiNum($esp * 10000) . ' micras';
                $p['est'] = true;
            } elseif ($m['ep'] === 4 || str_starts_with($nomeM, 'ALCA')) {
                $na = 4;
                $p['qtd'] = $na;
                $p['nome'] = 'Alças';
                $p['medida'] = $na . ' × ' . opiNum($m['por'] / $na * 100) . ' cm';
            }
            $pecas[] = $p;
        } elseif ($m['papel'] === 'cadarco') {
            $na = max(1, $amarr);
            $pecas[] = ['nome' => 'Cadarço', 'mat' => $m, 'medida' => $na . ' × ≈ ' . opiNum($m['por'] / $na * 100) . ' cm', 'est' => true, 'qtd' => $na, 'maq' => 'Na costura'];
        } elseif ($m['papel'] === 'fio') {
            $costuras[] = ['etapa' => OPI_EP_NOMES[$m['ep']] ?? 'Costura', 'mat' => $m];
        }
    }
    $b['amarracoes'] = $amarr;
    $b['gram_tecido'] = $gramTec;
    $b['volume'] = $b['L'] * $b['C'] * $b['A'] / 1e6;
    $alca = opiAchar($it['mats'], 'peca', 4);
    $b['carga'] = $alca && preg_match('/(\d{3,4})\s*KG/', opiSemAcento($alca['nome']), $mm) ? (int) $mm[1] : 0;
    $b['alca_larg'] = $alca && preg_match('/(\d{2,3})\s*MM/', opiSemAcento($alca['nome']), $mm) ? (int) $mm[1] : 0;
    $b['alca_cm'] = $alca ? $alca['por'] / 4 * 100 : 0;
    $b['porta'] = (bool) opiAchar($it['mats'], 'porta');
    $b['tem_liner'] = $b['liner'] || (bool) array_filter($it['mats'], static fn ($m) => $m['ep'] === 16);
    $it['bag'] = $b;
    $it['pecas'] = $pecas;
    $it['costuras'] = $costuras;
    $it['impressa'] = $b['impressa'] || $it['tem_impressao'];
    $it['tem_impressao'] = $it['impressa'];
    if ($b['gram'] && $gramTec && $b['gram'] !== $gramTec) {
        $it['alertas'][] = ['Gramatura', 'O nome do produto diz ' . $b['gram'] . ' g, mas os tecidos da composição são de ' . $gramTec . ' g. Confirme antes de cortar.'];
    }
    // Faces impressas: impressões apontadas ÷ bags na última OP com apontamento
    foreach (array_reverse($it['hist']) as $h) {
        if ($h['imp'] > 0 && $h['un'] > 0) {
            // Só 2 ou mais impressões por peça indicam as faces; 1 por peça pode ser só a contagem de bags
            $r = (int) round($h['imp'] / $h['un']);
            $it['faces_hist'] = ['faces' => $r >= 2 ? $r : 0, 'op' => $h['op'], 'imp' => $h['imp'], 'un' => $h['un']];
            break;
        }
    }
}

/** Consumo por unidade nas OPs anteriores e avisos de baixa sem pesagem ou acima da ficha. */
function opiConsumo(array &$it): void
{
    $hist = $it['hist'];
    $it['consumo'] = [];
    if (!$hist) return;
    $n = count($hist);
    // O mesmo material em mais de uma etapa (tecido plano de tampa e fundo) é baixado junto no Yzidro
    $porCod = [];
    foreach ($it['mats'] as $m) {
        if (!in_array($m['papel'], ['tecido', 'peca', 'valvula', 'fio', 'cadarco'], true) || $m['por'] <= 0) continue;
        if (isset($porCod[$m['cod']])) {
            $porCod[$m['cod']]['por'] += $m['por'];
            $porCod[$m['cod']]['total'] += $m['total'];
        } else {
            $porCod[$m['cod']] = $m;
        }
    }
    foreach ($porCod as $m) {
        $serie = [];
        foreach ($hist as $h) $serie[] = ['op' => $h['op'], 'v' => ($h['cons'][$m['cod']] ?? 0.0) / $h['un']];
        $vals = array_column($serie, 'v');
        $somaZero = array_sum($vals) <= 0;
        $iguais = !$somaZero && count(array_filter($vals, static fn ($v) => abs($v - $m['por']) <= $m['por'] * 0.005)) === $n;
        $med = opiMediana(array_values(array_filter($vals, static fn ($v) => $v > 0)));
        $c = ['mat' => $m, 'serie' => $serie, 'mediana' => $med, 'sem_baixa' => $somaZero, 'igual_ficha' => $iguais && $n > 1,
              'min' => $vals ? min($vals) : 0, 'max' => $vals ? max($vals) : 0];
        $it['consumo'][] = $c;
    }
    $semBaixa = array_values(array_filter($it['consumo'], static fn ($c) => $c['sem_baixa']));
    if ($semBaixa) {
        $nomes = array_unique(array_map(static fn ($c) => $c['mat']['papel'] === 'fio' ? 'fios' : mb_strtolower($c['mat']['nome']), $semBaixa));
        $it['alertas'][] = ['Sem baixa', 'Sem baixa de consumo nas últimas ' . $n . ' OPs: ' . implode(', ', $nomes) . '. Anote o que for gasto nesta OP.'];
    }
    foreach ($it['consumo'] as $c) {
        if ($c['mat']['un'] !== 'KG' || $c['sem_baixa'] || $c['igual_ficha'] || $c['mediana'] === null) continue;
        if ($c['mediana'] > $c['mat']['por'] * 1.05) {
            $pct = (int) round(($c['mediana'] / $c['mat']['por'] - 1) * 100);
            $it['alertas'][] = ['Consumo acima da ficha', mb_strtolower($c['mat']['nome']) . ': ' . ($n > 1 ? 'mediana de ' : '') . opiNumCurto($c['mediana'] * 1000, 1) . ' g por unidade nas últimas OPs, ' . $pct . '% acima da ficha (' . opiNumCurto($c['mat']['por'] * 1000, 1) . ' g). Para ' . opiNum($it['qtd']) . ' un dá ' . opiNum($c['mediana'] * $it['qtd'], 1) . ' kg, contra ' . opiNum($c['mat']['total'], 1) . ' kg previstos.'];
        }
    }
}

/** Sequência das folhas: [tipo, índice do item ou null]. */
function opiFolhas(array $op): array
{
    $f = [['op', null]];
    foreach ($op['itens'] as $i => $it) {
        if ($it['tipo'] === 'bag') {
            $f[] = ['bag_ficha', $i];
            $f[] = ['bag_corte', $i];
            if ($it['tem_impressao']) $f[] = ['impressao', $i];
            $f[] = ['bag_costura', $i];
        } else {
            if ($it['tem_impressao']) $f[] = ['impressao', $i];
            $f[] = ['corte', $i];
        }
    }
    $f[] = [$op['tem_bag'] ? 'bag_analise' : 'qualidade', null];
    return $f;
}

// ── Dados da prova (lidos pela IA) ────────────────────────────────────────────

/** Prompt da leitura da prova contratual do Marketing. */
function opiPromptProva(): string
{
    return 'Veja primeiro se esta imagem é uma "prova contratual" de impressão de sacaria ou big bag da Dom Bag: '
        . 'uma folha com o título PROVA CONTRATUAL e o desenho da arte com as cotas. Pedido de venda, nota, orçamento, foto, '
        . 'planilha ou qualquer outra coisa NÃO é prova: nesse caso devolva só {"e_prova":false}. '
        . 'Se for a prova, leia só o que está escrito e devolva um JSON, sem comentários, neste formato: '
        . '{"e_prova":true,"codigo":"","arte":"","data":"","tamanho":"","area_impressa":"","tecido":"","tipo":"","acabamento":"","cores":"",'
        . '"faces":[{"nome":"Frente","area":"","margem_lateral_cm":null,"margem_topo_cm":null,"margem_base_cm":null,"pantones":[""]}],'
        . '"aprovado_por":"","rodape_inicio_pct":null}. '
        . 'tecido: a opção marcada (Convencional ou Laminado). tipo: a opção marcada (Branco, Transparente ou Carijó). '
        . 'acabamento: a opção marcada (Boca aberta, Valvulado ou Sanfonado). cores: como escrito em "Cores (F x V)". '
        . 'faces: uma por face desenhada, com as medidas das cotas e os Pantones listados para aquela face (ex.: "Preto", "187 C"). '
        . 'aprovado_por: o texto do campo "Aprovado por", ou "" se estiver vazio. '
        . 'rodape_inicio_pct: a altura, em porcentagem do topo da imagem, onde começa a faixa de baixo com os Pantones, o aviso ao cliente, o orçamento e o vendedor. '
        . 'Não invente: campo que não aparece fica "" ou null. Não devolva valores em dinheiro nem nome de vendedor.';
}

/** Confere a prova lida com o produto do item. Lista de [rótulo, valor da prova, comparação, ok?]. */
function opiConferirProva(array $prova, array $it): array
{
    $r = [];
    $txt = static fn ($k) => trim((string) ($prova[$k] ?? ''));
    if ($txt('tamanho') !== '' && preg_match('/(\d{2,3})\s*[xX×]\s*(\d{2,3})/', $txt('tamanho'), $m)) {
        $L = $it['sac']['L'] ?? $it['bag']['L'] ?? 0;
        $C = $it['sac']['C'] ?? $it['bag']['A'] ?? 0;
        $ok = (int) $m[1] === (int) $L && (int) $m[2] === (int) $C;
        $r[] = ['Tamanho', $m[1] . ' x ' . $m[2] . ' cm', 'produto ' . $L . 'x' . $C, $ok];
    }
    if (isset($it['sac'])) {
        $s = $it['sac'];
        if ($txt('tecido') !== '' && $s['tecido'] !== '') {
            $r[] = ['Tecido', $txt('tecido'), 'produto ' . mb_strtolower($s['tecido']), stripos($txt('tecido'), mb_substr($s['tecido'], 0, 4)) !== false];
        }
        if ($txt('tipo') !== '' && $s['cor'] !== '') {
            $r[] = ['Cor do tecido', $txt('tipo'), 'produto ' . mb_strtolower($s['cor']), stripos(opiSemAcento($txt('tipo')), mb_substr(opiSemAcento($s['cor']), 0, 4)) !== false];
        }
        if ($txt('acabamento') !== '') {
            $valv = (bool) preg_match('/VALVUL/', opiSemAcento($txt('acabamento')));
            $r[] = ['Acabamento', $txt('acabamento'), $s['valvulada'] ? 'produto valvulado' : 'produto sem válvula', $valv === $s['valvulada']];
        }
    }
    foreach ($prova['faces'] ?? [] as $f) {
        $ml = $f['margem_lateral_cm'] ?? null;
        $mt = $f['margem_topo_cm'] ?? null;
        $mb = $f['margem_base_cm'] ?? $mt;
        if (!preg_match('/(\d+(?:[.,]\d+)?)\s*[xX×]\s*(\d+(?:[.,]\d+)?)/', (string) ($f['area'] ?? ''), $m)) continue;
        $aL = (float) str_replace(',', '.', $m[1]);
        $aA = (float) str_replace(',', '.', $m[2]);
        $L = $it['sac']['L'] ?? 0;
        $C = $it['sac']['C'] ?? 0;
        if ($ml !== null && $L) {
            $soma = 2 * (float) $ml + $aL;
            $r[] = [(string) ($f['nome'] ?? 'Face') . ' (largura)', opiNumCurto((float) $ml, 1) . ' + ' . opiNumCurto($aL, 1) . ' + ' . opiNumCurto((float) $ml, 1) . ' = ' . opiNumCurto($soma, 1) . ' cm', 'largura ' . $L . ' cm', abs($soma - $L) < 0.6];
        }
        if ($mt !== null && $C) {
            $soma = (float) $mt + $aA + (float) $mb;
            $r[] = [(string) ($f['nome'] ?? 'Face') . ' (altura)', opiNumCurto((float) $mt, 1) . ' + ' . opiNumCurto($aA, 1) . ' + ' . opiNumCurto((float) $mb, 1) . ' = ' . opiNumCurto($soma, 1) . ' cm', 'útil ' . $C . ' cm', abs($soma - $C) < 0.6];
        }
    }
    if (array_key_exists('aprovado_por', $prova)) {
        $ap = $txt('aprovado_por');
        $r[] = ['Aprovado por', $ap !== '' ? $ap : 'vazio na prova', $ap !== '' ? 'assinada' : 'confirmar com o comercial', $ap !== ''];
    }
    return $r;
}

function opiCorPantone(string $p): string
{
    $t = opiSemAcento($p);
    foreach (OPI_PANTONE as $k => $hex) {
        if (preg_match('/(?<![0-9])' . preg_quote((string) $k, '/') . '(?![0-9])/', $t)) return $hex;
    }
    return '';
}
