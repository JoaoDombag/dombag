<?php
declare(strict_types=1);

// ══════════════════════════════════════════════════════════════════════════════
//  DOMBAG — Precificação 2027 (sacaria e big bag): consultas ao Yzidro
//
//  A calculadora (public/js/precificacao/) foi trazida do site da Alessa
//  (dez/2026). Lá ela lia o Yzidro pelo conector MCP; aqui lê direto do banco,
//  somente leitura, com as mesmas regras:
//    • estoque da DON CASCO (empresa 1) no local AUXILIAR (1), que é o total
//      da empresa e é o mesmo saldo que o MCP devolve;
//    • valor do estoque = saldo × PRO_PRECO_CUSTO (bate com o MCP ao centavo);
//    • compra = ITENS_COMPRA das entradas finalizadas: quantidade na unidade
//      do estoque (ITE_QTD_UP), total dos produtos (ITE_TOTAL), ICMS, PIS e
//      Cofins; preço unitário = total ÷ quantidade;
//    • consumo real = OP_ITENS_CONSUMIDOS com lote (é o que a produção baixa
//      por lote: tecidos e fios) ÷ OP_ITENS_PRODUZIDOS do produto.
// ══════════════════════════════════════════════════════════════════════════════

const PZ_EMPRESA = 1;
const PZ_LOCAL_TOTAL = 1;   // AUXILIAR: total da empresa
// Grupos de matéria-prima usados na composição (mesma lista do site)
const PZ_GRUPOS_MAT = ['TECIDOS', 'PROCOPIO', 'EMBRASA', 'ZARA', 'ALÇA', 'LINER', 'LINHA', 'TINTA', 'GERAL'];
const PZ_GRUPOS_CATALOGO = ['TECIDOS', 'PROCOPIO', 'EMBRASA', 'ZARA', 'ALÇA', 'LINER', 'LINHA', 'TINTA', 'GERAL', 'SACARIA', 'BIG BAG'];
const PZ_CACHE_MIN = 30;    // a base é remontada no máximo a cada 30 minutos

function pzPg($pg, string $sql, array $par = []): array
{
    if (!$pg) throw new RuntimeException('Sem conexão com o Yzidro.');
    $r = @pg_query_params($pg, $sql, $par);
    if (!$r) throw new RuntimeException('Erro no Yzidro: ' . pg_last_error($pg));
    $l = pg_fetch_all($r) ?: [];
    pg_free_result($r);
    return $l;
}

/** Lista de textos para um parâmetro text[] do Postgres. */
function pzArrayTexto(array $v): string
{
    return '{' . implode(',', array_map(static fn ($s) => '"' . str_replace(['\\', '"'], ['\\\\', '\\"'], (string) $s) . '"', $v)) . '}';
}

/** Uma linha de compra no formato que a calculadora usa. */
function pzCompra(array $l): array
{
    $q = (float) $l['q'];
    $tp = (float) $l['tp'];
    $ic = (float) $l['icms'];
    $pc = (float) $l['pis'] + (float) $l['cofins'];
    return [
        'id'         => (int) $l['cmp_codigo'],
        'nf'         => trim((string) $l['nf']) !== '' ? trim((string) $l['nf']) : (string) $l['cmp_codigo'],
        'data'       => substr((string) $l['data'], 0, 10),
        'q'          => $q,
        'unit'       => $q > 0 ? round($tp / $q, 6) : 0.0,
        'icms'       => $tp > 0 ? round($ic / $tp, 4) : 0.0,
        'pc'         => $tp > 0 ? round($pc / $tp, 4) : 0.0,
        'semCredito' => $ic == 0.0 && $pc == 0.0,
    ];
}

const PZ_SQL_COMPRAS = "
    SELECT I.PRO_CODIGO, C.CMP_CODIGO, C.CMP_DATA AS DATA,
           COALESCE(NULLIF(TRIM(C.NUMERO_FORNECEDOR), ''), NULLIF(TRIM(C.NF_NUMERO), ''), C.CMP_NUM_NOTA::text, '') AS NF,
           SUM(COALESCE(I.ITE_QTD_UP, I.ITE_QTD, 0)) AS Q,
           SUM(COALESCE(I.ITE_TOTAL, 0)) AS TP,
           SUM(COALESCE(I.ITE_VALOR_ICMS, 0)) AS ICMS,
           SUM(COALESCE(I.ITE_VALOR_PIS, 0)) AS PIS,
           SUM(COALESCE(I.ITE_VALOR_COFINS, 0)) AS COFINS
      FROM COMPRA C
      JOIN ITENS_COMPRA I ON I.CMP_CODIGO = C.CMP_CODIGO
      JOIN PRODUTO P ON P.PRO_CODIGO = I.PRO_CODIGO
      LEFT JOIN GRUPOS G ON G.GRP_CODIGO = P.GRP_CODIGO
     WHERE C.EMP_CODIGO = 1 AND C.FINALIZADO = 'Y'
       AND C.CMP_DATA >= $1::date AND C.CMP_DATA < ($2::date + 1)";

/**
 * Base de estoque: materiais com saldo e as 4 últimas entradas dos últimos
 * 2 meses de cada material (com ou sem saldo). Mesmo formato do base.json.
 */
function pzMontarBase($pg, ?string $hoje = null): array
{
    $hoje = $hoje ?? date('Y-m-d');
    $ini = date('Y-m-d', strtotime($hoje . ' -2 months'));
    $grupos = pzArrayTexto(PZ_GRUPOS_MAT);

    $mapa = [];
    foreach (pzPg($pg, "
        SELECT P.PRO_CODIGO, TRIM(P.PRO_DESCRICAO) AS NOME, TRIM(COALESCE(G.GRP_DESCRICAO, 'GERAL')) AS GRUPO,
               ELS.ELS_UP_SALDO AS SALDO, COALESCE(P.PRO_PRECO_CUSTO, 0) AS CUSTO
          FROM ESTOQUE_LOCAIS_SALDO ELS
          JOIN PRODUTO P ON P.PRO_CODIGO = ELS.PRO_CODIGO
          JOIN PRODUTO_X_EMPRESA PXE ON PXE.PRO_CODIGO = P.PRO_CODIGO AND PXE.EMP_CODIGO = 1
          LEFT JOIN GRUPOS G ON G.GRP_CODIGO = P.GRP_CODIGO
         WHERE ELS.ELC_CODIGO = 1 AND ELS.ELS_UP_SALDO > 0
           AND TRIM(G.GRP_DESCRICAO) = ANY($1::text[])", [$grupos]) as $l) {
        $id = (int) $l['pro_codigo'];
        $saldo = (float) $l['saldo'];
        $mapa[$id] = ['id' => $id, 'nome' => (string) $l['nome'], 'grupo' => (string) $l['grupo'],
                      'saldo' => $saldo, 'valor' => round($saldo * (float) $l['custo'], 2), 'compras' => []];
    }

    $sql = str_replace('SELECT I.PRO_CODIGO,', "SELECT I.PRO_CODIGO, TRIM(P.PRO_DESCRICAO) AS NOME, TRIM(COALESCE(G.GRP_DESCRICAO, 'GERAL')) AS GRUPO,", PZ_SQL_COMPRAS)
         . ' AND TRIM(G.GRP_DESCRICAO) = ANY($3::text[])
           GROUP BY I.PRO_CODIGO, P.PRO_DESCRICAO, G.GRP_DESCRICAO, C.CMP_CODIGO, C.CMP_DATA, C.NUMERO_FORNECEDOR, C.NF_NUMERO, C.CMP_NUM_NOTA';
    foreach (pzPg($pg, $sql, [$ini, $hoje, $grupos]) as $l) {
        if ((float) $l['q'] <= 0) continue;
        $id = (int) $l['pro_codigo'];
        if (!isset($mapa[$id])) {
            $mapa[$id] = ['id' => $id, 'nome' => (string) $l['nome'], 'grupo' => (string) $l['grupo'], 'saldo' => 0.0, 'valor' => 0.0, 'compras' => []];
        }
        $mapa[$id]['compras'][] = pzCompra($l);
    }
    foreach ($mapa as &$it) {
        usort($it['compras'], static fn ($a, $b) => $b['id'] <=> $a['id']);
        $it['compras'] = array_slice($it['compras'], 0, 4);
    }
    unset($it);
    $itens = array_values($mapa);
    usort($itens, static fn ($a, $b) => strcmp($a['nome'], $b['nome']));

    return [
        'em'    => (int) round(microtime(true) * 1000),
        'dia'   => $hoje,
        'fonte' => 'Yzidro (DON CASCO): estoque com saldo positivo + última compra de ' . date('d/m', strtotime($ini)) . ' a ' . date('d/m/Y', strtotime($hoje)),
        'itens' => $itens,
    ];
}

/** Base guardada em arquivo temporário por até PZ_CACHE_MIN minutos. */
function pzBase($pg, bool $nova = false): array
{
    $arq = rtrim(sys_get_temp_dir(), '/\\') . DIRECTORY_SEPARATOR . 'dombag_precificacao_base.json';
    if (!$nova && is_file($arq) && filemtime($arq) > time() - PZ_CACHE_MIN * 60) {
        $b = json_decode((string) file_get_contents($arq), true);
        if (is_array($b) && !empty($b['itens']) && ($b['dia'] ?? '') === date('Y-m-d')) return $b;
    }
    $b = pzMontarBase($pg);
    @file_put_contents($arq, json_encode($b, JSON_UNESCAPED_UNICODE), LOCK_EX);
    return $b;
}

/** Um material fora da base: saldo, custo e entradas dos últimos 6 meses. */
function pzItem($pg, int $cod, ?string $hoje = null): ?array
{
    $hoje = $hoje ?? date('Y-m-d');
    $p = pzPg($pg, "
        SELECT TRIM(P.PRO_DESCRICAO) AS NOME, COALESCE(P.PRO_PRECO_CUSTO, 0) AS CUSTO,
               COALESCE((SELECT ELS.ELS_UP_SALDO FROM ESTOQUE_LOCAIS_SALDO ELS WHERE ELS.PRO_CODIGO = P.PRO_CODIGO AND ELS.ELC_CODIGO = 1), 0) AS SALDO
          FROM PRODUTO P WHERE P.PRO_CODIGO = $1", [$cod]);
    if (!$p) return null;
    $saldo = (float) $p[0]['saldo'];
    $ini = date('Y-m-01', strtotime(date('Y-m-01', strtotime($hoje)) . ' -6 months'));
    $compras = [];
    foreach (pzPg($pg, PZ_SQL_COMPRAS . ' AND I.PRO_CODIGO = $3
            GROUP BY I.PRO_CODIGO, C.CMP_CODIGO, C.CMP_DATA, C.NUMERO_FORNECEDOR, C.NF_NUMERO, C.CMP_NUM_NOTA
            ORDER BY C.CMP_CODIGO DESC LIMIT 50', [$ini, $hoje, $cod]) as $l) {
        if ((float) $l['q'] > 0) $compras[] = pzCompra($l);
    }
    return ['cod' => $cod, 'nome' => (string) $p[0]['nome'], 'saldo' => $saldo,
            'valor' => $saldo > 0 ? round($saldo * (float) $p[0]['custo'], 2) : 0.0, 'compras' => $compras];
}

/** Produtos de um ou mais grupos, com o saldo (lista para escolher). */
function pzCatalogo($pg, array $grupos): array
{
    $grupos = array_values(array_intersect($grupos, PZ_GRUPOS_CATALOGO));
    if (!$grupos) return [];
    return array_map(static fn ($l) => ['id' => (int) $l['pro_codigo'], 'nome' => (string) $l['nome'], 'grupo' => (string) $l['grupo'], 'saldo' => (float) $l['saldo']],
        pzPg($pg, "
        SELECT P.PRO_CODIGO, TRIM(P.PRO_DESCRICAO) AS NOME, TRIM(G.GRP_DESCRICAO) AS GRUPO,
               COALESCE(ELS.ELS_UP_SALDO, 0) AS SALDO
          FROM PRODUTO P
          JOIN PRODUTO_X_EMPRESA PXE ON PXE.PRO_CODIGO = P.PRO_CODIGO AND PXE.EMP_CODIGO = 1
          JOIN GRUPOS G ON G.GRP_CODIGO = P.GRP_CODIGO
          LEFT JOIN ESTOQUE_LOCAIS_SALDO ELS ON ELS.PRO_CODIGO = P.PRO_CODIGO AND ELS.ELC_CODIGO = 1
         WHERE TRIM(G.GRP_DESCRICAO) = ANY($1::text[]) AND COALESCE(PXE.PXE_BLOQUEIO, 'N') <> 'Y'
         ORDER BY P.PRO_DESCRICAO", [pzArrayTexto($grupos)]));
}

/** Busca de produto pelo nome (todas as palavras) ou pelo código. */
function pzProdutos($pg, string $q): array
{
    $pal = array_values(array_filter(preg_split('/\s+/', mb_strtoupper(trim($q))) ?: [], static fn ($w) => $w !== ''));
    if (!$pal) return [];
    $where = [];
    $par = [];
    foreach (array_slice($pal, 0, 6) as $w) {
        $par[] = '%' . $w . '%';
        $n = count($par);
        $where[] = ctype_digit($w) ? "(UPPER(P.PRO_DESCRICAO) LIKE \$$n OR P.PRO_CODIGO::text = " . "'" . $w . "')" : "UPPER(P.PRO_DESCRICAO) LIKE \$$n";
    }
    return array_map(static fn ($l) => ['id' => (int) $l['pro_codigo'], 'nome' => (string) $l['nome'], 'un' => (string) $l['un']],
        pzPg($pg, "SELECT P.PRO_CODIGO, TRIM(P.PRO_DESCRICAO) AS NOME, TRIM(COALESCE(P.PRO_UNIDADE, '')) AS UN
                     FROM PRODUTO P JOIN PRODUTO_X_EMPRESA PXE ON PXE.PRO_CODIGO = P.PRO_CODIGO AND PXE.EMP_CODIGO = 1
                    WHERE " . implode(' AND ', $where) . ' ORDER BY P.PRO_DESCRICAO LIMIT 20', $par));
}

/**
 * Consumo real: as 3 OPs mais recentes (6 meses) com produção apontada do
 * produto e o que foi baixado com lote nos apontamentos desse produto.
 */
function pzConsumo($pg, int $id, ?string $hoje = null): array
{
    $hoje = $hoje ?? date('Y-m-d');
    $ini = date('Y-m-01', strtotime(date('Y-m-01', strtotime($hoje)) . ' -6 months'));
    $ops = pzPg($pg, "
        SELECT PR.PROD_CODIGO, PR.PROD_DATA, PR.DATA_FINALIZA, SUM(OIP.OIP_QTD_UP) AS QP
          FROM OP_ITENS_PRODUZIDOS OIP
          JOIN PRODUCAO PR ON PR.PROD_CODIGO = OIP.PROD_CODIGO
         WHERE OIP.PRO_CODIGO = $1 AND PR.EMP_CODIGO = 1
           AND PR.PROD_DATA >= $2::date AND PR.PROD_DATA < ($3::date + 1)
         GROUP BY PR.PROD_CODIGO, PR.PROD_DATA, PR.DATA_FINALIZA
        HAVING SUM(OIP.OIP_QTD_UP) > 0
         ORDER BY PR.PROD_DATA DESC, PR.PROD_CODIGO DESC
         LIMIT 3", [$id, $ini, $hoje]);
    if (!$ops) return ['ops' => [], 'prodTot' => 0.0, 'itens' => []];
    $codigos = array_map(static fn ($o) => (int) $o['prod_codigo'], $ops);
    $tot = [];
    foreach (pzPg($pg, "
        SELECT OIC.PRO_CODIGO, TRIM(P.PRO_DESCRICAO) AS NOME, TRIM(COALESCE(P.PRO_UNIDADE, '')) AS UN, SUM(OIC.OIC_QTD_UP) AS Q
          FROM OP_ITENS_CONSUMIDOS OIC
          JOIN OP_ITENS_PRODUZIDOS OIP ON OIP.OIP_CODIGO = OIC.OIP_CODIGO AND OIP.PRO_CODIGO = $1
          JOIN PRODUTO P ON P.PRO_CODIGO = OIC.PRO_CODIGO
         WHERE OIC.PROD_CODIGO = ANY($2::int[]) AND OIC.LT_CODIGO IS NOT NULL
         GROUP BY OIC.PRO_CODIGO, P.PRO_DESCRICAO, P.PRO_UNIDADE
         ORDER BY Q DESC", [$id, '{' . implode(',', $codigos) . '}']) as $l) {
        $tot[] = ['id' => (int) $l['pro_codigo'], 'nome' => (string) $l['nome'], 'un' => (string) $l['un'], 'q' => (float) $l['q']];
    }
    $lista = array_map(static fn ($o) => ['op' => (int) $o['prod_codigo'], 'qp' => (float) $o['qp'],
                                          'data' => substr((string) ($o['data_finaliza'] ?: $o['prod_data']), 0, 10)], $ops);
    return ['ops' => $lista, 'prodTot' => array_sum(array_column($lista, 'qp')), 'itens' => $tot];
}

// ── Leitura da ficha técnica com a IA configurada no sistema ─────────────────

/** Provedor de IA disponível para ler a ficha ('gemini', 'anthropic' ou ''). */
function pzIaProvedor(): string
{
    $p = strtolower((string) dombagConfig('CHAT_PROVEDOR', ''));
    if ($p === 'gemini' && dombagConfig('GEMINI_API_KEY')) return 'gemini';
    if ($p === 'anthropic' && dombagConfig('ANTHROPIC_API_KEY')) return 'anthropic';
    if (dombagConfig('GEMINI_API_KEY')) return 'gemini';
    if (dombagConfig('ANTHROPIC_API_KEY')) return 'anthropic';
    return '';
}

function pzHttpJson(string $url, array $cab, array $corpo): array
{
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => json_encode($corpo, JSON_UNESCAPED_UNICODE),
        CURLOPT_HTTPHEADER     => array_merge(['Content-Type: application/json'], $cab),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 90,
        CURLOPT_CONNECTTIMEOUT => 15,
    ]);
    $txt = curl_exec($ch);
    $cod = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    curl_close($ch);
    if ($txt === false) throw new RuntimeException('falha de conexão com a IA: ' . $err);
    $j = json_decode((string) $txt, true);
    if ($cod >= 400 || !is_array($j)) {
        $msg = is_array($j) ? (string) ($j['error']['message'] ?? '') : '';
        throw new RuntimeException('a IA recusou a leitura (HTTP ' . $cod . ')' . ($msg !== '' ? ': ' . mb_substr($msg, 0, 200) : ''));
    }
    return $j;
}

/** Tira o objeto JSON da resposta (às vezes vem entre ```json ... ```). */
function pzExtrairJson(string $t): array
{
    $t = trim($t);
    if (preg_match('/\{.*\}/s', $t, $m)) $t = $m[0];
    $o = json_decode($t, true);
    if (!is_array($o)) throw new RuntimeException('a IA não devolveu a ficha em JSON');
    return $o;
}

/**
 * Lê a ficha: $imagens = lista de ['mime' => 'image/jpeg', 'b64' => '...'].
 * Usa o mesmo provedor e as mesmas chaves do Assistente.
 */
function pzLerFicha(string $prompt, array $imagens): array
{
    $prov = pzIaProvedor();
    if ($prov === 'gemini') {
        $partes = [['text' => $prompt]];
        foreach ($imagens as $im) $partes[] = ['inline_data' => ['mime_type' => $im['mime'], 'data' => $im['b64']]];
        $base = rtrim((string) (dombagConfig('GEMINI_BASE_URL') ?: 'https://generativelanguage.googleapis.com/v1beta'), '/');
        $modelos = array_values(array_unique(array_filter(array_merge(
            [(string) dombagConfig('GEMINI_MODEL', 'gemini-3.6-flash')],
            array_map('trim', explode(',', (string) dombagConfig('GEMINI_MODEL_RESERVA', 'gemini-3.5-flash')))))));
        $ultimo = null;
        foreach ($modelos as $m) {
            try {
                $j = pzHttpJson($base . '/models/' . rawurlencode($m) . ':generateContent', ['x-goog-api-key: ' . dombagConfig('GEMINI_API_KEY')], [
                    'contents'         => [['role' => 'user', 'parts' => $partes]],
                    'generationConfig' => ['responseMimeType' => 'application/json', 'temperature' => 0],
                ]);
                $txt = '';
                foreach ($j['candidates'][0]['content']['parts'] ?? [] as $p) $txt .= (string) ($p['text'] ?? '');
                return pzExtrairJson($txt);
            } catch (Throwable $e) { $ultimo = $e; }
        }
        throw $ultimo ?? new RuntimeException('nenhum modelo do Gemini configurado');
    }
    if ($prov === 'anthropic') {
        $conteudo = [];
        foreach ($imagens as $im) $conteudo[] = ['type' => 'image', 'source' => ['type' => 'base64', 'media_type' => $im['mime'], 'data' => $im['b64']]];
        $conteudo[] = ['type' => 'text', 'text' => $prompt];
        $base = rtrim((string) (dombagConfig('ANTHROPIC_BASE_URL') ?: 'https://api.anthropic.com'), '/');
        $j = pzHttpJson($base . '/v1/messages', ['x-api-key: ' . dombagConfig('ANTHROPIC_API_KEY'), 'anthropic-version: 2023-06-01'], [
            'model'      => (string) dombagConfig('CLAUDE_MODEL', 'claude-sonnet-5-5'),
            'max_tokens' => 4000,
            'messages'   => [['role' => 'user', 'content' => $conteudo]],
        ]);
        $txt = '';
        foreach ($j['content'] ?? [] as $b) if (($b['type'] ?? '') === 'text') $txt .= (string) $b['text'];
        return pzExtrairJson($txt);
    }
    throw new RuntimeException('nenhuma IA configurada no sistema');
}
