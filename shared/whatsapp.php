<?php
declare(strict_types=1);

// ══════════════════════════════════════════════════════════════════════════════
//  DOMBAG — WhatsApp Cloud API (Meta) pelo servidor
//  Usado pela tela Teste WhatsApp API e pelos alertas automáticos (ex.: queda
//  de access point). O token nunca vai para o navegador.
//  Credenciais, nesta ordem: Parâmetros do Sistema, aba WhatsApp (PARAMETROS
//  wa.*, token criptografado); config/whatsapp.local.php (fora do git; modelo
//  em config/whatsapp.local.example.php); dombag.env.php / ambiente.
// ══════════════════════════════════════════════════════════════════════════════

if (!defined('WA_GRAPH_VERSION')) {
    define('WA_GRAPH_VERSION', 'v21.0');
    define('WA_GRAPH_URL', 'https://graph.facebook.com/' . WA_GRAPH_VERSION);
    // Campo => chave em PARAMETROS
    define('WA_CHAVES_TELA', ['WA_TOKEN' => 'wa.token', 'WA_PHONE_NUMBER_ID' => 'wa.phone_number_id', 'WA_WABA_ID' => 'wa.waba_id']);
}

// Valores salvos na aba WhatsApp de Parâmetros (token já decifrado).
// Token que não decifra (salvo com outra chave de criptografia) volta como null.
function waConfigTela(): array
{
    $saida = array_fill_keys(array_keys(WA_CHAVES_TELA), '');
    try {
        $st = dbPDO()->prepare('SELECT PAR_CHAVE, PAR_VALOR FROM PARAMETROS WHERE PAR_CHAVE IN (?, ?, ?)');
        $st->execute(array_values(WA_CHAVES_TELA));
        $linhas = $st->fetchAll(PDO::FETCH_KEY_PAIR);
    } catch (Throwable) {
        return $saida;                                  // sem banco/tabela: só o arquivo
    }
    foreach (WA_CHAVES_TELA as $k => $chave) {
        $v = trim((string) ($linhas[$chave] ?? ''));
        if ($k === 'WA_TOKEN' && $v !== '') {
            $v = dombagDecifrar($v);
        }
        $saida[$k] = $v;
    }
    return $saida;
}

// Valores em uso e de onde vem cada um: 'tela', 'arquivo', 'ambiente' ou '' (nenhum).
function waCarregar(bool $recarregar = false): array
{
    static $memo = null;
    if ($memo !== null && !$recarregar) {
        return $memo;
    }
    $tela  = waConfigTela();
    $arq   = dirname(__DIR__) . '/config/whatsapp.local.php';
    $dados = is_file($arq) ? include $arq : [];
    $dados = is_array($dados) ? $dados : [];
    $cfg = $origens = [];
    foreach (array_keys(WA_CHAVES_TELA) as $k) {
        $t = (string) ($tela[$k] ?? '');
        $a = trim((string) ($dados[$k] ?? ''));
        $e = trim((string) (dombagEnv($k) ?? ''));
        [$cfg[$k], $origens[$k]] = $t !== '' ? [$t, 'tela'] : ($a !== '' ? [$a, 'arquivo'] : ($e !== '' ? [$e, 'ambiente'] : ['', '']));
    }
    return $memo = ['cfg' => $cfg, 'origens' => $origens];
}

function waConfig(): array
{
    return waCarregar()['cfg'];
}

function waConfigOrigens(): array
{
    return waCarregar()['origens'];
}

// Confere o token e o número na Meta (só leitura, não envia mensagem).
function waTestarConexao(): array
{
    $cfg = waConfig();
    if ($cfg['WA_TOKEN'] === '') {
        return ['ok' => false, 'msg' => 'Nenhum token configurado.'];
    }
    if ($cfg['WA_PHONE_NUMBER_ID'] === '') {
        return ['ok' => false, 'msg' => 'Falta o ID do número de telefone.'];
    }
    $r = waGraph('GET', '/' . rawurlencode($cfg['WA_PHONE_NUMBER_ID']), null,
                 ['fields' => 'display_phone_number,verified_name,quality_rating']);
    if ($r['ok']) {
        $d = $r['resposta'];
        return ['ok' => true, 'msg' => 'Conectado. Número ' . ($d['display_phone_number'] ?? '?')
            . (!empty($d['verified_name']) ? ' (' . $d['verified_name'] . ')' : '')
            . (!empty($d['quality_rating']) ? ', qualidade ' . $d['quality_rating'] : '') . '.'];
    }
    return ['ok' => false, 'msg' => waErroTexto($r)];
}

// Mensagem legível de uma resposta de erro da Graph API.
function waErroTexto(array $r): string
{
    $erro = $r['resposta']['error'] ?? [];
    $msg  = $erro['message'] ?? $r['resposta']['erro_curl'] ?? ('HTTP ' . $r['status']);
    // 190 = token inválido ou vencido (o token temporário do painel da Meta dura 24 h)
    if ((int) ($erro['code'] ?? 0) === 190 || $r['status'] === 401) {
        $msg = 'Token da WhatsApp Cloud API inválido ou vencido (' . $msg . '). Gere um token permanente de usuário do sistema e cole em Parâmetros, aba WhatsApp.';
    } elseif (isset($erro['code'])) {
        $msg .= ' (código ' . $erro['code'] . ')';
    }
    return mb_substr((string) $msg, 0, 250);
}

// Chamada à Graph API. Devolve método, caminho (sem token), status HTTP e o JSON.
function waGraph(string $metodo, string $caminho, ?array $corpo = null, array $query = []): array
{
    $cfg = waConfig();
    $url = WA_GRAPH_URL . $caminho . ($query ? '?' . http_build_query($query) : '');
    $ch  = curl_init($url);
    $opts = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 25,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_HTTPHEADER     => ['Authorization: Bearer ' . $cfg['WA_TOKEN'], 'Content-Type: application/json'],
        CURLOPT_CUSTOMREQUEST  => $metodo,
    ];
    if ($corpo !== null) {
        $opts[CURLOPT_POSTFIELDS] = json_encode($corpo, JSON_UNESCAPED_UNICODE);
    }
    curl_setopt_array($ch, $opts);
    $resp   = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $erro   = $resp === false ? curl_error($ch) : '';

    $json = is_string($resp) ? json_decode($resp, true) : null;
    return [
        'ok'       => $erro === '' && $status >= 200 && $status < 300,
        'metodo'   => $metodo,
        'endpoint' => WA_GRAPH_VERSION . $caminho . ($query ? '?' . urldecode(http_build_query($query)) : ''),
        'status'   => $status,
        'enviado'  => $corpo,
        'resposta' => $erro !== '' ? ['erro_curl' => $erro] : ($json ?? ['resposta_bruta' => (string) $resp]),
    ];
}

// Envia um aviso. Sem modelo: texto livre (a Meta só entrega se o número
// falou com a empresa nas últimas 24 h). Com modelo: o texto vai como o
// parâmetro {{1}} do corpo do modelo aprovado.
// Devolve '' se deu certo ou a mensagem de erro.
function waEnviarAviso(string $numero, string $texto, string $modelo = '', string $idioma = 'pt_BR'): string
{
    $cfg = waConfig();
    if ($cfg['WA_TOKEN'] === '' || $cfg['WA_PHONE_NUMBER_ID'] === '') {
        return 'WhatsApp Cloud API não configurada (Parâmetros, aba WhatsApp).';
    }
    $numero = preg_replace('/\D/', '', $numero) ?? '';
    if (!preg_match('/^\d{12,15}$/', $numero)) {
        return "Número inválido: {$numero}";
    }
    $caminho = '/' . rawurlencode($cfg['WA_PHONE_NUMBER_ID']) . '/messages';
    $texto_livre = ['messaging_product' => 'whatsapp', 'to' => $numero, 'type' => 'text', 'text' => ['body' => $texto]];
    if ($modelo !== '') {
        // Parâmetro de modelo não aceita quebra de linha, tab nem mais de 4 espaços seguidos
        $param = trim(preg_replace('/\s+/u', ' ', $texto) ?? $texto);
        $corpo = ['messaging_product' => 'whatsapp', 'to' => $numero, 'type' => 'template',
                  'template' => ['name' => $modelo, 'language' => ['code' => $idioma ?: 'pt_BR'],
                                 'components' => [['type' => 'body', 'parameters' => [['type' => 'text', 'text' => $param]]]]]];
        $r = waGraph('POST', $caminho, $corpo);
        if ($r['ok']) {
            return '';
        }
        // Modelo inexistente, ainda em análise ou com parâmetros diferentes: tenta como
        // texto livre, que chega se a janela de 24 h estiver aberta.
        if (!in_array((int) ($r['resposta']['error']['code'] ?? 0), WA_ERROS_MODELO, true)) {
            return waErroTexto($r);
        }
        $erroModelo = waErroTexto($r);
        $r = waGraph('POST', $caminho, $texto_livre);
        return $r['ok'] ? '' : 'Modelo: ' . $erroModelo . ' Texto livre: ' . waErroTexto($r);
    }
    $r = waGraph('POST', $caminho, $texto_livre);
    return $r['ok'] ? '' : waErroTexto($r);
}

// ── Modelos de mensagem ───────────────────────────────────────────────────────
// Modelo usado nos avisos automáticos: um parâmetro no meio do texto (a Meta
// recusa variável no começo ou no fim do corpo).
const WA_MODELO_ALERTA = [
    'name'       => 'alerta_sistema',
    'language'   => 'pt_BR',
    'category'   => 'UTILITY',
    'components' => [[
        'type'    => 'BODY',
        'text'    => 'Alerta do sistema Dom Bag: {{1}}. Mensagem automática.',
        'example' => ['body_text' => [['Access point AX3000 Bag está OFFLINE desde 13:46 (há 5 min)']]],
    ]],
];

// Códigos da Graph API ligados ao modelo (não existe, pausado, parâmetros errados...)
const WA_ERROS_MODELO = [132000, 132001, 132005, 132007, 132012, 132015, 132016];

// Modelos da conta: [['name','language','status','params'], ...]. params = nº de {{n}} no corpo.
// Devolve [lista, erro].
function waModelos(): array
{
    $cfg = waConfig();
    if ($cfg['WA_TOKEN'] === '' || $cfg['WA_WABA_ID'] === '') {
        return [[], 'Configure o token e o ID da conta do WhatsApp Business em Parâmetros, aba WhatsApp.'];
    }
    $r = waGraph('GET', '/' . rawurlencode($cfg['WA_WABA_ID']) . '/message_templates', null,
                 ['fields' => 'name,language,status,category,components', 'limit' => 200]);
    if (!$r['ok']) {
        return [[], waErroTexto($r)];
    }
    $lista = [];
    foreach ($r['resposta']['data'] ?? [] as $m) {
        $corpo = '';
        foreach ($m['components'] ?? [] as $c) {
            if (strtoupper((string) ($c['type'] ?? '')) === 'BODY') {
                $corpo = (string) ($c['text'] ?? '');
            }
        }
        preg_match_all('/\{\{\s*[^}]+\s*\}\}/', $corpo, $vars);
        $lista[] = [
            'name'     => (string) ($m['name'] ?? ''),
            'language' => (string) ($m['language'] ?? ''),
            'status'   => strtoupper((string) ($m['status'] ?? '')),
            'category' => (string) ($m['category'] ?? ''),
            'params'   => count(array_unique($vars[0])),
            'corpo'    => $corpo,
        ];
    }
    return [$lista, ''];
}

// Cria o modelo de alerta (WA_MODELO_ALERTA). Devolve [status, erro].
// Se já existe, devolve o status atual sem erro.
function waCriarModeloAlerta(): array
{
    [$lista, $erro] = waModelos();
    if ($erro !== '') {
        return ['', $erro];
    }
    foreach ($lista as $m) {
        if ($m['name'] === WA_MODELO_ALERTA['name'] && $m['language'] === WA_MODELO_ALERTA['language']) {
            return [$m['status'], ''];
        }
    }
    $r = waGraph('POST', '/' . rawurlencode(waConfig()['WA_WABA_ID']) . '/message_templates', WA_MODELO_ALERTA);
    if (!$r['ok']) {
        return ['', waErroTexto($r)];
    }
    return [strtoupper((string) ($r['resposta']['status'] ?? 'PENDING')), ''];
}
