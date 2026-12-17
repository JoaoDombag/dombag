<?php
declare(strict_types=1);

// ══════════════════════════════════════════════════════════════════════════════
//  DOMBAG — WhatsApp Cloud API (Meta) pelo servidor
//  Usado pela tela Teste WhatsApp API e pelos alertas automáticos (ex.: queda
//  de access point). O token nunca vai para o navegador.
//  Credenciais só em Parâmetros do Sistema, aba WhatsApp (PARAMETROS wa.*,
//  token criptografado). Nada de arquivo de configuração.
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

// Valores em uso: os da aba WhatsApp. Token ilegível conta como não configurado.
function waConfig(bool $recarregar = false): array
{
    static $memo = null;
    if ($memo === null || $recarregar) {
        $memo = array_map(static fn($v) => (string) $v, waConfigTela());
    }
    return $memo;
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
                 ['fields' => 'display_phone_number,verified_name,quality_rating,status,code_verification_status,name_status']);
    if (!$r['ok']) {
        return ['ok' => false, 'msg' => waErroTexto($r)];
    }
    $d      = $r['resposta'];
    $numero = ($d['display_phone_number'] ?? '?') . (!empty($d['verified_name']) ? ' (' . $d['verified_name'] . ')' : '');
    // Número adicionado na Meta mas não registrado na Cloud API: não envia nada
    if (($d['status'] ?? '') !== 'CONNECTED') {
        $falta = ($d['code_verification_status'] ?? '') !== 'VERIFIED'
            ? 'confirme o código por SMS ou ligação no Gerenciador do WhatsApp e depois registre o número em Registrar o número, logo abaixo dos IDs'
            : 'registre o número em Registrar o número, logo abaixo dos IDs';
        return ['ok' => false, 'registrar' => true,
                'msg' => 'Token e IDs certos, mas o número ' . $numero . ' ainda não está ativo na Cloud API (status '
                    . ($d['status'] ?? '?') . '): ' . $falta . '.'];
    }
    return ['ok' => true, 'msg' => 'Conectado. Número ' . $numero
        . (!empty($d['quality_rating']) ? ', qualidade ' . $d['quality_rating'] : '') . '.'];
}

// Registra o número salvo na Cloud API (passo único depois de adicioná-lo e
// confirmar o código na Meta). O PIN é a verificação em duas etapas do número:
// na primeira vez define o PIN; se o número já tem um, precisa ser o mesmo.
function waRegistrarNumero(string $pin): array
{
    $cfg = waConfig();
    if ($cfg['WA_TOKEN'] === '' || $cfg['WA_PHONE_NUMBER_ID'] === '') {
        return ['ok' => false, 'msg' => 'Salve antes o token e o ID do número de telefone.'];
    }
    if (!preg_match('/^\d{6}$/', $pin)) {
        return ['ok' => false, 'msg' => 'O PIN tem 6 números.'];
    }
    $r = waGraph('POST', '/' . rawurlencode($cfg['WA_PHONE_NUMBER_ID']) . '/register', ['messaging_product' => 'whatsapp', 'pin' => $pin]);
    if (!$r['ok']) {
        return ['ok' => false, 'msg' => 'A Meta recusou o registro: ' . waErroTexto($r)];
    }
    // Liga o app à conta (necessário para receber status e respostas no futuro)
    if ($cfg['WA_WABA_ID'] !== '') {
        waGraph('POST', '/' . rawurlencode($cfg['WA_WABA_ID']) . '/subscribed_apps');
    }
    $t = waTestarConexao();
    return ['ok' => true, 'msg' => 'Número registrado. ' . ($t['ok'] ? $t['msg'] : 'A Meta pode levar alguns minutos para mostrar o número como conectado.')];
}

// Mensagem legível de uma resposta de erro da Graph API.
function waErroTexto(array $r): string
{
    $erro = $r['resposta']['error'] ?? [];
    $msg  = $erro['message'] ?? $r['resposta']['erro_curl'] ?? ('HTTP ' . $r['status']);
    // 190 = token inválido ou vencido (o token temporário do painel da Meta dura 24 h)
    if ((int) ($erro['code'] ?? 0) === 190 || $r['status'] === 401) {
        $msg = 'Token da WhatsApp Cloud API inválido ou vencido (' . $msg . '). Gere um token permanente de usuário do sistema e cole em WhatsApp → Parâmetros do WhatsApp.';
    } elseif (isset($erro['code'])) {
        $msg .= ' (código ' . $erro['code'] . ')';
    }
    return mb_substr((string) $msg, 0, 250);
}

// Chamada à Graph API. Devolve método, caminho (sem token), status HTTP e o JSON.
// $token: outro token no lugar do salvo ('' = sem cabeçalho de autorização).
function waGraph(string $metodo, string $caminho, ?array $corpo = null, array $query = [], ?string $token = null): array
{
    $token ??= waConfig()['WA_TOKEN'];
    $url = WA_GRAPH_URL . $caminho . ($query ? '?' . http_build_query($query) : '');
    $ch  = curl_init($url);
    $opts = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 25,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_HTTPHEADER     => array_merge($token !== '' ? ['Authorization: Bearer ' . $token] : [], ['Content-Type: application/json']),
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
        'endpoint' => WA_GRAPH_VERSION . $caminho . ($query ? '?' . urldecode(http_build_query(array_diff_key($query, ['client_secret' => 1, 'code' => 1]))) : ''),
        'status'   => $status,
        'enviado'  => $corpo,
        'resposta' => $erro !== '' ? ['erro_curl' => $erro] : ($json ?? ['resposta_bruta' => (string) $resp]),
    ];
}

// ── Telefone dos usuários (USUARIOS.USU_TELEFONE) ─────────────────────────────
// Guarda só dígitos com o código do país. Número brasileiro digitado sem o 55
// (DDD + 8 ou 9 dígitos) ganha o 55. '' = em branco; null = inválido.
function waTelefoneNormalizar(string $telefone): ?string
{
    $d = preg_replace('/\D/', '', $telefone) ?? '';
    if ($d === '') {
        return '';
    }
    $comPais = str_starts_with(ltrim($telefone), '+');  // +1 555... já traz o país
    $d = ltrim($d, '0');                                // 0 de discagem (041...)
    if (!$comPais && (strlen($d) === 10 || strlen($d) === 11)) {
        $d = '55' . $d;
    }
    if (str_starts_with($d, '55')) {
        return preg_match('/^55[1-9]\d{9,10}$/', $d) ? $d : null;
    }
    return preg_match('/^[1-9]\d{10,14}$/', $d) ? $d : null;
}

// 5541999998888 → (41) 99999-8888; estrangeiro → +dígitos.
function waTelefoneFormatar(string $telefone): string
{
    $d = preg_replace('/\D/', '', $telefone) ?? '';
    if (preg_match('/^55(\d{2})(\d{4,5})(\d{4})$/', $d, $m)) {
        return "({$m[1]}) {$m[2]}-{$m[3]}";
    }
    return $d === '' ? '' : '+' . $d;
}

// Envia um aviso. Sem modelo: texto livre (a Meta só entrega se o número
// falou com a empresa nas últimas 24 h). Com modelo: o texto vai como o
// parâmetro {{1}} do corpo do modelo aprovado.
// Devolve '' se deu certo ou a mensagem de erro.
function waEnviarAviso(string $numero, string $texto, string $modelo = '', string $idioma = 'pt_BR', string $textoLivre = ''): string
{
    $cfg = waConfig();
    if ($cfg['WA_TOKEN'] === '' || $cfg['WA_PHONE_NUMBER_ID'] === '') {
        return 'WhatsApp Cloud API não configurada (menu WhatsApp → Parâmetros do WhatsApp).';
    }
    $numero = preg_replace('/\D/', '', $numero) ?? '';
    if (!preg_match('/^\d{11,15}$/', $numero)) {
        return "Número inválido: {$numero}";
    }
    $caminho = '/' . rawurlencode($cfg['WA_PHONE_NUMBER_ID']) . '/messages';
    // $textoLivre: versão do texto para o envio sem modelo (pode ter várias linhas)
    $texto_livre = ['messaging_product' => 'whatsapp', 'to' => $numero, 'type' => 'text', 'text' => ['body' => $textoLivre !== '' ? $textoLivre : $texto]];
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

// Envia um modelo com várias variáveis no corpo, sem cair para texto livre.
// Devolve [erro, código da Graph API] ('' = enviado), para quem chama decidir
// o que fazer quando o modelo não existe ou não está aprovado (WA_ERROS_MODELO).
function waEnviarModelo(string $numero, string $modelo, string $idioma, array $params): array
{
    $cfg = waConfig();
    if ($cfg['WA_TOKEN'] === '' || $cfg['WA_PHONE_NUMBER_ID'] === '') {
        return ['WhatsApp Cloud API não configurada (menu WhatsApp → Parâmetros do WhatsApp).', 0];
    }
    $numero = preg_replace('/\D/', '', $numero) ?? '';
    if (!preg_match('/^\d{11,15}$/', $numero)) {
        return ["Número inválido: {$numero}", 0];
    }
    $p = [];
    foreach ($params as $v) {
        $v = trim(preg_replace('/\s+/u', ' ', (string) $v) ?? (string) $v);
        $p[] = ['type' => 'text', 'text' => $v !== '' ? $v : '—'];
    }
    $r = waGraph('POST', '/' . rawurlencode($cfg['WA_PHONE_NUMBER_ID']) . '/messages', [
        'messaging_product' => 'whatsapp', 'to' => $numero, 'type' => 'template',
        'template' => ['name' => $modelo, 'language' => ['code' => $idioma ?: 'pt_BR'],
                       'components' => [['type' => 'body', 'parameters' => $p]]],
    ]);
    return $r['ok'] ? ['', 0] : [waErroTexto($r), (int) ($r['resposta']['error']['code'] ?? 0)];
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
        return [[], 'Configure o token e o ID da conta do WhatsApp Business em WhatsApp → Parâmetros do WhatsApp.'];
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
    return waCriarModelo(WA_MODELO_ALERTA);
}

// Cria um modelo do sistema ($def no formato da Graph API). Devolve [status, erro].
// Se já existe, devolve o status atual sem erro.
function waCriarModelo(array $def): array
{
    [$lista, $erro] = waModelos();
    if ($erro !== '') {
        return ['', $erro];
    }
    foreach ($lista as $m) {
        if ($m['name'] === $def['name'] && $m['language'] === $def['language']) {
            return [$m['status'], ''];
        }
    }
    $r = waGraph('POST', '/' . rawurlencode(waConfig()['WA_WABA_ID']) . '/message_templates', $def);
    if (!$r['ok']) {
        return ['', waErroTexto($r)];
    }
    return [strtoupper((string) ($r['resposta']['status'] ?? 'PENDING')), ''];
}
