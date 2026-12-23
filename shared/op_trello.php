<?php
declare(strict_types=1);

// ══════════════════════════════════════════════════════════════════════════════
//  DOMBAG — Arte da OP vinda do Trello
//  Usado pela impressão da OP (modules/pcp/op_impressao.php).
//
//  Regra: o cartão do pedido tem o número do pedido no título. O sistema busca
//  esse cartão nos quadros do Trello (credenciais em PARAMETROS: trello_api_key
//  e trello_token), escolhe a imagem da prova anexada e guarda uma cópia em
//  uploads/op_arte (pasta fechada ao acesso direto; a imagem sai pela tela).
//  Cache em OP_ARTE, por pedido: a busca no Trello é refeita no máximo a cada
//  OPT_REVALIDAR segundos; se o Trello falhar, vale a cópia guardada.
//  Os dados da prova (cores, Pantones, áreas) são lidos uma vez pela IA do
//  sistema e ficam em OPA_DADOS até o anexo mudar.
// ══════════════════════════════════════════════════════════════════════════════

const OPT_REVALIDAR = 600;
const OPT_PASTA     = '/uploads/op_arte';

function optCredenciais(PDO $pdo): array
{
    $c = ['key' => '', 'token' => ''];
    $st = $pdo->query("SELECT PAR_CHAVE, PAR_VALOR FROM PARAMETROS WHERE PAR_CHAVE IN ('trello_api_key', 'trello_token')");
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $r = array_change_key_case($r, CASE_UPPER);
        if ($r['PAR_CHAVE'] === 'trello_api_key') $c['key'] = trim((string) $r['PAR_VALOR']);
        if ($r['PAR_CHAVE'] === 'trello_token') $c['token'] = trim((string) $r['PAR_VALOR']);
    }
    return $c;
}

/** Chamada à API do Trello com a autorização no cabeçalho (exigida para baixar anexos). */
function optReq(string $url, array $cred, bool $binario = false, int $timeout = 12): array
{
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_MAXREDIRS      => 4,
        CURLOPT_TIMEOUT        => $timeout,
        CURLOPT_CONNECTTIMEOUT => 6,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_HTTPHEADER     => [
            'Accept: ' . ($binario ? '*/*' : 'application/json'),
            'Authorization: OAuth oauth_consumer_key="' . $cred['key'] . '", oauth_token="' . $cred['token'] . '"',
        ],
    ]);
    $corpo = curl_exec($ch);
    $cod = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $mime = (string) curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
    curl_close($ch);
    if ($corpo === false || $cod >= 400 || $cod === 0) return ['ok' => false, 'cod' => $cod];
    return ['ok' => true, 'cod' => $cod, 'mime' => $mime, 'corpo' => $binario ? $corpo : json_decode((string) $corpo, true)];
}

/** Cartão cujo título tem o número do pedido (número inteiro, não parte de outro número). */
function optCartao(int $pedido, array $cred): ?array
{
    $q = http_build_query([
        'query' => (string) $pedido, 'modelTypes' => 'cards', 'partial' => 'false', 'cards_limit' => 50,
        'card_fields' => 'name,closed,dateLastActivity,shortUrl,idBoard',
    ]);
    $r = optReq('https://api.trello.com/1/search?' . $q, $cred);
    if (!$r['ok']) throw new RuntimeException('o Trello não respondeu à busca');
    $achados = [];
    foreach (($r['corpo']['cards'] ?? []) as $c) {
        if (preg_match('/(?<!\d)' . $pedido . '(?!\d)/', (string) ($c['name'] ?? ''))) $achados[] = $c;
    }
    if (!$achados) return null;
    usort($achados, static fn ($a, $b) => [(int) !empty($a['closed']), $b['dateLastActivity'] ?? ''] <=> [(int) !empty($b['closed']), $a['dateLastActivity'] ?? '']);
    return $achados[0];
}

/** Imagem da prova entre os anexos: nome com código de prova (ex.: CM-S45X85-01) ou "prova"; senão a imagem mais recente. */
function optEscolherAnexo(array $anexos): ?array
{
    $img = array_values(array_filter($anexos, static function ($a) {
        $nome = strtolower((string) ($a['name'] ?? ''));
        $mime = strtolower((string) ($a['mimeType'] ?? ''));
        return str_starts_with($mime, 'image/') || preg_match('/\.(jpe?g|png|webp)$/', $nome);
    }));
    if (!$img) return null;
    usort($img, static function ($a, $b) {
        $pa = optPareceProva((string) ($a['name'] ?? ''));
        $pb = optPareceProva((string) ($b['name'] ?? ''));
        return [$pb, (string) ($b['date'] ?? '')] <=> [$pa, (string) ($a['date'] ?? '')];
    });
    return $img[0];
}

function optPareceProva(string $nome): bool
{
    return (bool) preg_match('/^[A-Z]{1,5}-[A-Z]?\d{1,3}X?\d*|PROVA/i', $nome);
}

function optCache(PDO $pdo, int $pedido): ?array
{
    $st = $pdo->prepare('SELECT * FROM OP_ARTE WHERE OPA_PEDIDO = ?');
    $st->execute([$pedido]);
    $r = $st->fetch(PDO::FETCH_ASSOC);
    return $r ? array_change_key_case($r, CASE_UPPER) : null;
}

function optArquivo(?array $cache): string
{
    $nome = basename((string) ($cache['OPA_ARQUIVO'] ?? ''));
    return $nome === '' ? '' : $_SERVER['DOCUMENT_ROOT'] . OPT_PASTA . '/' . $nome;
}

function optPasta(): string
{
    $dir = $_SERVER['DOCUMENT_ROOT'] . OPT_PASTA;
    if (!is_dir($dir)) @mkdir($dir, 0775, true);
    if (!is_file($dir . '/.htaccess')) @file_put_contents($dir . '/.htaccess', "Require all denied\nDeny from all\n");
    return $dir;
}

/**
 * Arte do pedido. Devolve ['ok' => bool, 'cache' => linha de OP_ARTE ou null, 'aviso' => texto].
 * $forcar refaz a busca no Trello mesmo dentro do prazo do cache.
 */
function optArte(PDO $pdo, int $pedido, bool $forcar = false): array
{
    if ($pedido <= 0) return ['ok' => false, 'cache' => null, 'aviso' => 'A OP não tem pedido de venda, então não há cartão no Trello.'];
    $cache = optCache($pdo, $pedido);
    $temArquivo = $cache && is_file(optArquivo($cache));
    $recente = $cache && strtotime((string) $cache['OPA_BUSCADO_EM']) > time() - OPT_REVALIDAR;
    if (!$forcar && $recente && ($temArquivo || empty($cache['OPA_ANEXO_ID']))) {
        return ['ok' => $temArquivo, 'cache' => $cache, 'aviso' => $temArquivo ? '' : (string) ($cache['OPA_AVISO'] ?? '')];
    }

    $cred = optCredenciais($pdo);
    if ($cred['key'] === '' || $cred['token'] === '') {
        return ['ok' => $temArquivo, 'cache' => $cache, 'aviso' => 'O Trello não está configurado (Parâmetros → Integrações).'];
    }
    try {
        $cartao = optCartao($pedido, $cred);
        if (!$cartao) {
            optGravar($pdo, $pedido, ['OPA_CARD_ID' => '', 'OPA_CARD_NOME' => '', 'OPA_CARD_URL' => '', 'OPA_ANEXO_ID' => '', 'OPA_ANEXO_NOME' => '',
                'OPA_ARQUIVO' => '', 'OPA_MIME' => '', 'OPA_DADOS' => null, 'OPA_AVISO' => 'Nenhum cartão do Trello tem o pedido ' . $pedido . ' no título.']);
            return ['ok' => false, 'cache' => optCache($pdo, $pedido), 'aviso' => 'Nenhum cartão do Trello tem o pedido ' . $pedido . ' no título.'];
        }
        $an = optReq('https://api.trello.com/1/cards/' . rawurlencode((string) $cartao['id']) . '/attachments?fields=id,name,mimeType,bytes,date,url,isUpload', $cred);
        if (!$an['ok']) throw new RuntimeException('o Trello não devolveu os anexos do cartão');
        $anexo = optEscolherAnexo(is_array($an['corpo']) ? $an['corpo'] : []);
        $base = ['OPA_CARD_ID' => (string) $cartao['id'], 'OPA_CARD_NOME' => mb_substr((string) $cartao['name'], 0, 250), 'OPA_CARD_URL' => (string) ($cartao['shortUrl'] ?? '')];
        if (!$anexo) {
            optGravar($pdo, $pedido, $base + ['OPA_ANEXO_ID' => '', 'OPA_ANEXO_NOME' => '', 'OPA_ARQUIVO' => '', 'OPA_MIME' => '', 'OPA_DADOS' => null,
                'OPA_AVISO' => 'O cartão "' . $base['OPA_CARD_NOME'] . '" não tem imagem anexada.']);
            return ['ok' => false, 'cache' => optCache($pdo, $pedido), 'aviso' => 'O cartão do pedido não tem imagem anexada.'];
        }
        if ($temArquivo && $cache['OPA_ANEXO_ID'] === (string) $anexo['id']) {
            optGravar($pdo, $pedido, $base + ['OPA_AVISO' => '']);
            return ['ok' => true, 'cache' => optCache($pdo, $pedido), 'aviso' => ''];
        }
        $arq = optReq((string) $anexo['url'], $cred, true, 30);
        if (!$arq['ok'] || strlen((string) $arq['corpo']) < 200) throw new RuntimeException('não foi possível baixar o anexo do cartão');
        $ext = preg_match('/\.(jpe?g|png|webp)$/i', (string) $anexo['name'], $m) ? strtolower($m[1]) : 'jpg';
        $nomeArq = $pedido . '_' . preg_replace('/[^a-z0-9]/i', '', (string) $anexo['id']) . '.' . $ext;
        $dir = optPasta();
        if (file_put_contents($dir . '/' . $nomeArq, $arq['corpo']) === false) throw new RuntimeException('não foi possível gravar a arte em ' . OPT_PASTA);
        if ($temArquivo && basename(optArquivo($cache)) !== $nomeArq) @unlink(optArquivo($cache));
        $mime = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'][$ext];
        optGravar($pdo, $pedido, $base + ['OPA_ANEXO_ID' => (string) $anexo['id'], 'OPA_ANEXO_NOME' => mb_substr((string) $anexo['name'], 0, 250),
            'OPA_ARQUIVO' => $nomeArq, 'OPA_MIME' => $mime, 'OPA_DADOS' => null, 'OPA_LIDO_EM' => null, 'OPA_AVISO' => '']);
        return ['ok' => true, 'cache' => optCache($pdo, $pedido), 'aviso' => ''];
    } catch (Throwable $e) {
        error_log('[OP_ARTE] pedido ' . $pedido . ': ' . $e->getMessage());
        return ['ok' => $temArquivo, 'cache' => $cache, 'aviso' => 'Não foi possível consultar o Trello agora (' . $e->getMessage() . ')' . ($temArquivo ? '; mostrando a arte guardada.' : '.')];
    }
}

function optGravar(PDO $pdo, int $pedido, array $campos): void
{
    $campos['OPA_BUSCADO_EM'] = date('Y-m-d H:i:s');
    $cols = array_keys($campos);
    $sql = 'INSERT INTO OP_ARTE (OPA_PEDIDO, ' . implode(', ', $cols) . ') VALUES (?' . str_repeat(', ?', count($cols)) . ')'
         . ' ON DUPLICATE KEY UPDATE ' . implode(', ', array_map(static fn ($c) => "$c = VALUES($c)", $cols));
    $pdo->prepare($sql)->execute(array_merge([$pedido], array_values($campos)));
}

/** Dados da prova já lidos pela IA (array) ou null. */
function optDados(?array $cache): ?array
{
    $j = $cache['OPA_DADOS'] ?? null;
    if (!$j) return null;
    $d = json_decode((string) $j, true);
    return is_array($d) ? $d : null;
}

/** Lê a prova com a IA do sistema e guarda o resultado. */
function optLerProva(PDO $pdo, int $pedido): array
{
    require_once $_SERVER['DOCUMENT_ROOT'] . '/shared/precificacao.php';
    require_once $_SERVER['DOCUMENT_ROOT'] . '/shared/op_impressao.php';
    $cache = optCache($pdo, $pedido);
    $arq = optArquivo($cache);
    if (!$cache || !is_file($arq)) throw new RuntimeException('a OP ainda não tem a arte do Trello');
    if (pzIaProvedor() === '') throw new RuntimeException('nenhuma IA configurada no sistema');
    $dados = pzLerFicha(opiPromptProva(), [['mime' => (string) $cache['OPA_MIME'], 'b64' => base64_encode((string) file_get_contents($arq))]]);
    $pdo->prepare('UPDATE OP_ARTE SET OPA_DADOS = ?, OPA_LIDO_EM = NOW() WHERE OPA_PEDIDO = ?')
        ->execute([json_encode($dados, JSON_UNESCAPED_UNICODE), $pedido]);
    return $dados;
}
