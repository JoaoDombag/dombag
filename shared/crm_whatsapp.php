<?php
declare(strict_types=1);

// ══════════════════════════════════════════════════════════════════════════════
//  DOMBAG — CRM de Vendas: WhatsApp Business do vendedor em COEXISTÊNCIA
//  Tela: /crm/conectar (o próprio vendedor conecta). Eventos: shared/crm_webhook.php.
//  Guia de configuração: docs/crm-whatsapp.md.
//
//  Conexão pelo Cadastro Incorporado padrão de coexistência (login do Facebook,
//  que já mostra o QR Code), com o app no modo Ativo. A Meta confirmou em
//  18/12/2026 que o beta "login do app" não é necessário (ele só dispensa a
//  conta do Facebook). O número tem de ficar num portfólio DIFERENTE do
//  portfólio Dom Bag, que é o dono do app.
//
//  REGRA CRÍTICA: o número do vendedor continua funcionando no app WhatsApp
//  Business do celular. O sistema só recebe cópia. Por isso este arquivo:
//    - só usa o Cadastro Incorporado com featureType 'whatsapp_business_app_onboarding';
//    - só aceita a conclusão FINISH_WHATSAPP_BUSINESS_APP_ONBOARDING, ou FINISH
//      com is_wa_login_user = true (login do app, beta) — aprovado pela TI em 14/12/2026;
//    - NUNCA chama /register, /deregister, verificação em duas etapas, envio de
//      mensagens nem DELETE subscribed_apps. wcxGraph() recusa qualquer chamada
//      fora da lista WCX_CHAMADAS (aprovada pela TI em 14/12/2026).
//  Desconectar de verdade só pelo celular do vendedor: Configurações → Conta →
//  Plataforma Comercial → Desconectar conta (a Meta não oferece API para isso).
//
//  Configuração no dombag.env.php (fora da pasta do site): META_APP_ID,
//  META_APP_SECRET, META_CONFIG_ID, META_GRAPH_VERSION, WA_WEBHOOK_VERIFY_TOKEN.
//  O token de cada conexão é gravado com dombagCifrar (chave DOMBAG_CHAVE_APP).
// ══════════════════════════════════════════════════════════════════════════════

require_once $_SERVER['DOCUMENT_ROOT'] . '/config/config_ia.php';   // dombagCifrar / dombagDecifrar

const WCX_EVENTO_OK      = 'FINISH_WHATSAPP_BUSINESS_APP_ONBOARDING';
const WCX_FEATURE_TYPE   = 'whatsapp_business_app_onboarding';
const WCX_FLUXO_ERRADO   = 'Conexão feita pelo fluxo errado — não conclua, fale com a TI';
const WCX_PRAZO_SYNC_H   = 24;    // horas para pedir contatos e histórico (regra da Meta)
const WCX_INATIVO_AVISO  = 10;    // dias sem mensagem enviada pelo app: alerta amarelo
const WCX_INATIVO_RISCO  = 13;    // idem, vermelho (a Meta desconecta com ~14 dias de celular inativo)
const WCX_PARAM_LIBERADO = 'crm.wa_liberado';

// Únicas chamadas à Graph API permitidas para os números dos vendedores.
// [método, caminho (regex), o que faz]
const WCX_CHAMADAS = [
    ['GET',  '#^/oauth/access_token$#',   'troca o código da Meta pelo token (só leitura)'],
    ['POST', '#^/\d{5,25}/subscribed_apps$#', 'inscreve o app na conta para receber os eventos'],
    ['POST', '#^/\d{5,25}/smb_app_data$#',    'pede a cópia dos contatos ou do histórico (uma vez cada)'],
    ['GET',  '#^/\d{5,25}$#',              'lê o número e o nome (só leitura)'],
    ['GET',  '#^/\d{5,25}/phone_numbers$#', 'lê o número da conta, se a Meta não o informar (só leitura)'],
];

// Chaves em PARAMETROS (Parâmetros do Sistema → aba WhatsApp → CRM de Vendas).
// A chave secreta e o token de verificação são guardados criptografados.
const WCX_PARAMS = [
    'app_id'       => 'crm.meta_app_id',
    'app_secret'   => 'crm.meta_app_secret',
    'config_id'    => 'crm.meta_config_id',
    'versao'       => 'crm.meta_graph_versao',
    'verify_token' => 'crm.wa_verify_token',
];
const WCX_PARAMS_CIFRADOS = ['app_secret', 'verify_token'];
const WCX_ROTULOS = [
    'app_id'       => 'ID do app',
    'app_secret'   => 'Chave secreta do app',
    'config_id'    => 'ID da configuração',
    'verify_token' => 'Token de verificação do webhook',
];

// O que está gravado na tela. Valor cifrado que este servidor não consegue ler volta null.
function wcxConfigTela(): array
{
    $saida = array_fill_keys(array_keys(WCX_PARAMS), '');
    try {
        $in = implode(',', array_fill(0, count(WCX_PARAMS), '?'));
        $st = dbPDO()->prepare("SELECT PAR_CHAVE, PAR_VALOR FROM PARAMETROS WHERE PAR_CHAVE IN ($in)");
        $st->execute(array_values(WCX_PARAMS));
        $linhas = $st->fetchAll(PDO::FETCH_KEY_PAIR);
    } catch (Throwable) {
        return $saida;
    }
    foreach (WCX_PARAMS as $k => $chave) {
        $v = trim((string) ($linhas[$chave] ?? ''));
        if ($v !== '' && in_array($k, WCX_PARAMS_CIFRADOS, true)) {
            $v = dombagDecifrar($v);
        }
        $saida[$k] = $v;
    }
    return $saida;
}

// Valores em uso: os de Parâmetros; o dombag.env.php só vale para o que a tela não tiver.
function wcxConfig(): array
{
    $t   = wcxConfigTela();
    $env = ['app_id' => 'META_APP_ID', 'app_secret' => 'META_APP_SECRET', 'config_id' => 'META_CONFIG_ID',
            'versao' => 'META_GRAPH_VERSION', 'verify_token' => 'WA_WEBHOOK_VERIFY_TOKEN'];
    $c = [];
    foreach ($env as $k => $nome) {
        $v   = trim((string) ($t[$k] ?? ''));
        $c[$k] = $v !== '' ? $v : trim((string) dombagEnv($nome, ''));
    }
    $c['versao'] = preg_match('/^v\d{2,3}\.0$/', $c['versao']) ? $c['versao'] : 'v27.0';
    return $c;
}

// Grava a configuração vinda da tela. Secretos em branco mantêm o atual.
// Devolve a lista de erros (vazia = gravado).
function wcxSalvarConfig(array $in, bool $limparSecret = false, bool $limparToken = false): array
{
    $erros = [];
    $appId = trim((string) ($in['app_id'] ?? ''));
    $cfgId = trim((string) ($in['config_id'] ?? ''));
    $ver   = trim((string) ($in['versao'] ?? ''));
    $sec   = trim((string) ($in['app_secret'] ?? ''));
    $tok   = trim((string) ($in['verify_token'] ?? ''));
    if ($appId !== '' && !preg_match('/^\d{5,25}$/', $appId)) {
        $erros[] = 'O ID do app tem só números.';
    }
    if ($cfgId !== '' && !preg_match('/^\d{5,25}$/', $cfgId)) {
        $erros[] = 'O ID da configuração tem só números.';
    }
    if ($ver !== '' && !preg_match('/^v\d{2,3}\.0$/', $ver)) {
        $erros[] = 'A versão da Graph API é no formato v27.0.';
    }
    if ($sec !== '' && !preg_match('/^[a-f0-9]{32}$/i', $sec)) {
        $erros[] = 'A chave secreta do app tem 32 letras e números (Configurações do app → Básico → Chave secreta do app).';
    }
    if ($tok !== '' && !preg_match('/^[A-Za-z0-9_\-]{16,200}$/', $tok)) {
        $erros[] = 'O token de verificação precisa ter de 16 a 200 letras, números, "-" ou "_".';
    }
    if ($erros) {
        return $erros;
    }
    $pdo = dbPDO();
    $set = $pdo->prepare('INSERT INTO PARAMETROS (PAR_CHAVE, PAR_VALOR) VALUES (?, ?)
                          ON DUPLICATE KEY UPDATE PAR_VALOR = VALUES(PAR_VALOR)');
    $set->execute([WCX_PARAMS['app_id'], $appId]);
    $set->execute([WCX_PARAMS['config_id'], $cfgId]);
    $set->execute([WCX_PARAMS['versao'], $ver]);
    foreach (['app_secret' => [$sec, $limparSecret], 'verify_token' => [$tok, $limparToken]] as $k => [$v, $limpar]) {
        if ($limpar) {
            $set->execute([WCX_PARAMS[$k], '']);
        }
        if ($v !== '') {
            $set->execute([WCX_PARAMS[$k], dombagCifrar($v)]);
            if ((wcxConfigTela()[$k] ?? null) !== $v) {
                $erros[] = 'A ' . mb_strtolower(WCX_ROTULOS[$k]) . ' foi gravada, mas não pôde ser lida de volta.';
            }
        }
    }
    return $erros;
}

// O que falta configurar para o botão Conectar funcionar (rótulos da tela de Parâmetros).
function wcxFaltando(): array
{
    $c = wcxConfig();
    $falta = [];
    foreach (WCX_ROTULOS as $k => $rotulo) {
        if ($c[$k] === '') {
            $falta[] = $rotulo;
        }
    }
    return $falta;
}

// Data e hora de Brasília (o PHP do servidor pode estar em outro fuso).
function wcxAgora(): string
{
    return (new DateTimeImmutable('now', new DateTimeZone('America/Sao_Paulo')))->format('Y-m-d H:i:s');
}

function wcxDataUnix(int|string $ts): string
{
    $n = (int) $ts;
    return $n > 0 ? (new DateTimeImmutable('@' . $n))->setTimezone(new DateTimeZone('America/Sao_Paulo'))->format('Y-m-d H:i:s') : wcxAgora();
}

// ── Graph API (com a lista de chamadas permitidas) ────────────────────────────
function wcxChamadaPermitida(string $metodo, string $caminho, ?array $corpo = null): bool
{
    foreach (WCX_CHAMADAS as [$m, $re]) {
        if ($m === $metodo && preg_match($re, $caminho)) {
            if (str_ends_with($caminho, '/smb_app_data')) {
                return in_array($corpo['sync_type'] ?? '', ['smb_app_state_sync', 'history'], true)
                    && ($corpo['messaging_product'] ?? '') === 'whatsapp';
            }
            return true;
        }
    }
    return false;
}

function wcxGraph(string $metodo, string $caminho, ?array $corpo = null, array $query = [], string $token = ''): array
{
    if (!wcxChamadaPermitida($metodo, $caminho, $corpo)) {
        // Proteção do número do vendedor: nada fora da lista aprovada sai daqui.
        throw new LogicException("Chamada à Meta não permitida para números em coexistência: {$metodo} {$caminho}");
    }
    $cfg = wcxConfig();
    $url = 'https://graph.facebook.com/' . $cfg['versao'] . $caminho . ($query ? '?' . http_build_query($query) : '');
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
    $json   = is_string($resp) ? json_decode($resp, true) : null;
    return [
        'ok'       => $erro === '' && $status >= 200 && $status < 300,
        'status'   => $status,
        'resposta' => $erro !== '' ? ['erro_curl' => $erro] : (is_array($json) ? $json : []),
    ];
}

// Mensagem de erro da Meta, sem token nem segredo.
function wcxErroTexto(array $r): string
{
    $e   = $r['resposta']['error'] ?? [];
    $msg = (string) ($e['error_user_msg'] ?? $e['message'] ?? $r['resposta']['erro_curl'] ?? ('HTTP ' . $r['status']));
    if (isset($e['code'])) {
        $msg .= ' (código ' . $e['code'] . ')';
    }
    return mb_substr($msg, 0, 240);
}

// ── Leitura ───────────────────────────────────────────────────────────────────
function wcxLiberado(): bool
{
    try {
        $st = dbPDO()->prepare('SELECT PAR_VALOR FROM PARAMETROS WHERE PAR_CHAVE = ?');
        $st->execute([WCX_PARAM_LIBERADO]);
        return (string) $st->fetchColumn() === '1';
    } catch (Throwable) {
        return false;
    }
}

function wcxLiberar(bool $sim): void
{
    dbPDO()->prepare('INSERT INTO PARAMETROS (PAR_CHAVE, PAR_VALOR) VALUES (?, ?)
                      ON DUPLICATE KEY UPDATE PAR_VALOR = VALUES(PAR_VALOR)')->execute([WCX_PARAM_LIBERADO, $sim ? '1' : '0']);
}

function wcxEhVendedor(int $uid): bool
{
    $st = dbPDO()->prepare("SELECT 1 FROM USUARIOS U JOIN GRUPO_USUARIO G ON G.GRU_CODIGO = U.GRU_CODIGO AND G.GRU_CHAVE = 'representante'
                             WHERE U.USU_CODIGO = ? AND COALESCE(U.USU_ATIVO, 1) = 1");
    $st->execute([$uid]);
    return (bool) $st->fetchColumn();
}

// Linhas da tela: o número de teste (admin) e os vendedores ativos do grupo Representante.
function wcxLista(int $adminUid): array
{
    // C.* primeiro: o USU_CODIGO do usuário (depois) não pode ser trocado pelo NULL da conexão inexistente
    $sql = "SELECT C.*, U.USU_CODIGO, U.USU_NOME, COALESCE(U.USU_TELEFONE, '') AS USU_TELEFONE,
                   CASE WHEN G.GRU_CHAVE = 'representante' THEN 1 ELSE 0 END AS EH_VENDEDOR
              FROM USUARIOS U
              LEFT JOIN GRUPO_USUARIO G ON G.GRU_CODIGO = U.GRU_CODIGO
              LEFT JOIN CRM_WA_CONEXAO C ON C.USU_CODIGO = U.USU_CODIGO
             WHERE (G.GRU_CHAVE = 'representante' AND COALESCE(U.USU_ATIVO, 1) = 1)
                OR C.WCX_TESTE = 1 OR U.USU_CODIGO = ?
             ORDER BY CASE WHEN C.WCX_TESTE = 1 OR U.USU_CODIGO = ? THEN 0 ELSE 1 END, U.USU_NOME";
    $st = dbPDO()->prepare($sql);
    $st->execute([$adminUid, $adminUid]);
    $linhas = [];
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $r = array_change_key_case($r, CASE_UPPER);
        $r['USU_CODIGO'] = (int) $r['USU_CODIGO'];
        // Número de teste: conexão marcada como teste, ou o próprio admin (se não for vendedor)
        $r['TESTE'] = !(int) $r['EH_VENDEDOR'] && ((int) ($r['WCX_TESTE'] ?? 0) === 1 || $r['USU_CODIGO'] === $adminUid);
        if ($r['TESTE'] || (int) $r['EH_VENDEDOR']) {
            $linhas[] = $r;
        }
    }
    return $linhas;
}

function wcxConexao(int $uid): ?array
{
    $st = dbPDO()->prepare('SELECT * FROM CRM_WA_CONEXAO WHERE USU_CODIGO = ?');
    $st->execute([$uid]);
    $r = $st->fetch(PDO::FETCH_ASSOC);
    return $r ? array_change_key_case($r, CASE_UPPER) : null;
}

function wcxToken(array $c): string
{
    return (string) $c['WCX_TOKEN'] !== '' ? (string) (dombagDecifrar((string) $c['WCX_TOKEN']) ?? '') : '';
}

// Situação para a tela: [rótulo, classe, detalhe].
function wcxSituacao(array $r): array
{
    $st = (string) ($r['WCX_STATUS'] ?? '');
    $d  = static fn($v) => $v ? date('d/m', strtotime((string) $v)) : '';
    return match ($st) {
        'conectado'    => ['Conectado em ' . $d($r['WCX_CONECTADO_EM']), 'ok', ''],
        'desconectado' => ['Desconectado', 'nao', trim(($r['WCX_DESCONECTADO_EM'] ? 'em ' . $d($r['WCX_DESCONECTADO_EM']) . ' · ' : '') . $r['WCX_DESCONEXAO_MOTIVO'])],
        'erro'         => ['Erro', 'nao', (string) $r['WCX_ERRO']],
        default        => ['Não conectado', 'falta', ''],
    };
}

// Dias desde a última mensagem enviada pelo app (eco). Sem eco: desde a conexão.
// É só um sinal: a Meta não informa quando o celular foi aberto.
function wcxDiasSemEco(array $r, ?string $agora = null): ?int
{
    if (($r['WCX_STATUS'] ?? '') !== 'conectado') {
        return null;
    }
    $base = $r['WCX_ULT_ECO'] ?: $r['WCX_CONECTADO_EM'];
    if (!$base) {
        return null;
    }
    $seg = strtotime($agora ?? wcxAgora()) - strtotime((string) $base);
    return max(0, intdiv($seg, 86400));
}

// Ainda dentro das 24 h para pedir contatos e histórico?
function wcxDentroDoPrazo(array $r, ?string $agora = null): bool
{
    if (($r['WCX_STATUS'] ?? '') !== 'conectado' || !$r['WCX_CONECTADO_EM']) {
        return false;
    }
    return strtotime($agora ?? wcxAgora()) - strtotime((string) $r['WCX_CONECTADO_EM']) < WCX_PRAZO_SYNC_H * 3600;
}

// ── Conectar ──────────────────────────────────────────────────────────────────
// Confere o evento vindo da janela da Meta. Devolve null se for a conclusão da
// coexistência, ou a mensagem de erro. Pura (sem banco), coberta pelos testes.
function wcxValidarSessao(string $evento, array $dados): ?string
{
    $loginApp = $evento === 'FINISH' && (($dados['is_wa_login_user'] ?? null) === true || ($dados['is_wa_login_user'] ?? null) === 'true');
    if ($evento !== WCX_EVENTO_OK && !$loginApp) {
        return WCX_FLUXO_ERRADO;
    }
    if (array_key_exists('is_on_biz_app', $dados) && $dados['is_on_biz_app'] !== true && $dados['is_on_biz_app'] !== 'true') {
        return WCX_FLUXO_ERRADO;
    }
    return null;
}

// IDs da sessão (formato da versão 4: waba_id; da versão 5: messaging_account_ids).
function wcxIdsSessao(array $d): array
{
    $waba = (string) ($d['waba_id'] ?? '');
    if ($waba === '' && !empty($d['messaging_account_ids']) && is_array($d['messaging_account_ids'])) {
        $waba = (string) reset($d['messaging_account_ids']);
    }
    $ok = static fn(string $v) => preg_match('/^\d{5,25}$/', $v) ? $v : '';
    return ['waba_id' => $ok($waba), 'phone_id' => $ok((string) ($d['phone_number_id'] ?? '')), 'business_id' => $ok((string) ($d['business_id'] ?? ''))];
}

function wcxGravarErro(int $uid, string $erro, bool $teste): void
{
    dbPDO()->prepare("INSERT INTO CRM_WA_CONEXAO (USU_CODIGO, WCX_TESTE, WCX_STATUS, WCX_ERRO) VALUES (?, ?, 'erro', ?)
                      ON DUPLICATE KEY UPDATE WCX_STATUS = IF(WCX_STATUS = 'conectado', WCX_STATUS, 'erro'), WCX_ERRO = VALUES(WCX_ERRO)")
        ->execute([$uid, $teste ? 1 : 0, mb_substr($erro, 0, 255)]);
}

// Cada usuário conecta só o próprio número. Administrador sempre (número de
// teste); os demais só depois de a TI liberar.
function wcxPodeConectar(bool $ehAdmin): ?string
{
    return $ehAdmin || wcxLiberado() ? null
        : 'A TI ainda está testando a conexão. Assim que liberar, o botão Conectar aparece aqui.';
}

function wcxConcluir(int $uid, bool $ehAdmin, string $evento, array $dados, string $codigo): array
{
    if ($falta = wcxFaltando()) {
        return ['ok' => false, 'msg' => 'Falta configurar no dombag.env.php: ' . implode(', ', $falta) . '.'];
    }
    if ($bloqueio = wcxPodeConectar($ehAdmin)) {
        return ['ok' => false, 'msg' => $bloqueio];
    }
    $teste = $ehAdmin && !wcxEhVendedor($uid);

    // 1) Só a conclusão da coexistência. Qualquer outra: não chama a Meta.
    if ($erro = wcxValidarSessao($evento, $dados)) {
        wcxGravarErro($uid, $erro . ' (evento ' . mb_substr($evento, 0, 60) . ')', $teste);
        return ['ok' => false, 'msg' => $erro . '.', 'fluxo_errado' => true];
    }
    $ids = wcxIdsSessao($dados);
    if ($ids['waba_id'] === '' || $codigo === '') {
        wcxGravarErro($uid, 'A Meta não devolveu a conta ou o código.', $teste);
        return ['ok' => false, 'msg' => 'A Meta não devolveu a conta do WhatsApp ou o código. Refaça a conexão até o fim.'];
    }

    // 2) Código → token (só leitura)
    $cfg = wcxConfig();
    $r = wcxGraph('GET', '/oauth/access_token', null, ['client_id' => $cfg['app_id'], 'client_secret' => $cfg['app_secret'], 'code' => $codigo]);
    $token = (string) ($r['resposta']['access_token'] ?? '');
    if (!$r['ok'] || $token === '') {
        $m = 'A Meta não trocou o código pelo token: ' . wcxErroTexto($r);
        wcxGravarErro($uid, $m, $teste);
        return ['ok' => false, 'msg' => $m . ' O código vale 5 minutos; refaça a conexão.'];
    }

    // 3) Número e nome (só leitura). Sem phone_number_id na sessão, lê da conta.
    $phone = $ids['phone_id'];
    $numero = $nome = '';
    if ($phone === '') {
        $l = wcxGraph('GET', '/' . $ids['waba_id'] . '/phone_numbers', null, ['fields' => 'id,display_phone_number,verified_name'], $token);
        $nums = $l['resposta']['data'] ?? [];
        if (count($nums) === 1) {
            $phone  = (string) $nums[0]['id'];
            $numero = (string) ($nums[0]['display_phone_number'] ?? '');
            $nome   = (string) ($nums[0]['verified_name'] ?? '');
        }
    }
    if (!preg_match('/^\d{5,25}$/', $phone)) {
        wcxGravarErro($uid, 'A Meta não informou qual é o número conectado.', $teste);
        return ['ok' => false, 'msg' => 'A Meta não informou qual é o número conectado. Fale com a TI.'];
    }
    if ($numero === '') {
        $n = wcxGraph('GET', '/' . $phone, null, ['fields' => 'display_phone_number,verified_name'], $token);
        $numero = (string) ($n['resposta']['display_phone_number'] ?? '');
        $nome   = (string) ($n['resposta']['verified_name'] ?? '');
    }

    // 4) Número já ligado a outro usuário
    $st = dbPDO()->prepare("SELECT U.USU_NOME FROM CRM_WA_CONEXAO C JOIN USUARIOS U ON U.USU_CODIGO = C.USU_CODIGO
                             WHERE C.WCX_PHONE_ID = ? AND C.USU_CODIGO <> ? AND C.WCX_STATUS = 'conectado'");
    $st->execute([$phone, $uid]);
    if ($outro = $st->fetchColumn()) {
        wcxGravarErro($uid, 'Número já conectado a ' . $outro . '.', $teste);
        return ['ok' => false, 'msg' => 'Esse número já está conectado a ' . $outro . '. Desconecte lá antes.'];
    }

    // 5) Grava (reconectar o mesmo usuário atualiza a linha, não duplica)
    $agora = wcxAgora();
    dbPDO()->prepare("INSERT INTO CRM_WA_CONEXAO (USU_CODIGO, WCX_TESTE, WCX_BUSINESS_ID, WCX_WABA_ID, WCX_PHONE_ID, WCX_NUMERO, WCX_NOME,
                          WCX_TOKEN, WCX_STATUS, WCX_ERRO, WCX_INSCRITO, WCX_CONECTADO_EM, WCX_CONECTADO_POR, WCX_DESCONECTADO_EM,
                          WCX_DESCONEXAO_MOTIVO, WCX_SYNC_CONTATOS, WCX_SYNC_CONTATOS_EM, WCX_SYNC_CONTATOS_REQ, WCX_SYNC_HIST,
                          WCX_SYNC_HIST_EM, WCX_SYNC_HIST_REQ, WCX_SYNC_ERRO, WCX_HIST_FASE, WCX_HIST_PROGRESSO, WCX_ULT_ECO)
                      VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'conectado', '', 0, ?, ?, NULL, '', 'pendente', NULL, '', 'pendente', NULL, '', '', NULL, NULL, NULL)
                      ON DUPLICATE KEY UPDATE WCX_TESTE = VALUES(WCX_TESTE), WCX_BUSINESS_ID = VALUES(WCX_BUSINESS_ID),
                          WCX_WABA_ID = VALUES(WCX_WABA_ID), WCX_PHONE_ID = VALUES(WCX_PHONE_ID), WCX_NUMERO = VALUES(WCX_NUMERO),
                          WCX_NOME = VALUES(WCX_NOME), WCX_TOKEN = VALUES(WCX_TOKEN), WCX_STATUS = 'conectado', WCX_ERRO = '',
                          WCX_INSCRITO = 0, WCX_CONECTADO_EM = VALUES(WCX_CONECTADO_EM), WCX_CONECTADO_POR = VALUES(WCX_CONECTADO_POR),
                          WCX_DESCONECTADO_EM = NULL, WCX_DESCONEXAO_MOTIVO = '', WCX_SYNC_CONTATOS = 'pendente',
                          WCX_SYNC_CONTATOS_EM = NULL, WCX_SYNC_CONTATOS_REQ = '', WCX_SYNC_HIST = 'pendente', WCX_SYNC_HIST_EM = NULL,
                          WCX_SYNC_HIST_REQ = '', WCX_SYNC_ERRO = '', WCX_HIST_FASE = NULL, WCX_HIST_PROGRESSO = NULL, WCX_ULT_ECO = NULL")
        ->execute([$uid, $teste ? 1 : 0, $ids['business_id'] ?: null, $ids['waba_id'], $phone, $numero, $nome,
                   dombagCifrar($token), $agora, $uid]);

    // 6) Inscreve o app e pede contatos e histórico
    $s = wcxSincronizar($uid);
    $base = 'Número ' . ($numero ?: $phone) . ' conectado: o WhatsApp Business continua funcionando no celular normalmente.';
    return ['ok' => $s['ok'], 'msg' => $base . ' ' . $s['msg']];
}

// Inscreve o app na conta (se ainda não) e pede contatos e histórico, uma vez
// cada, dentro do prazo de 24 h. Pode ser chamada de novo se algo falhou.
function wcxSincronizar(int $uid): array
{
    $c = wcxConexao($uid);
    if (!$c || $c['WCX_STATUS'] !== 'conectado') {
        return ['ok' => false, 'msg' => 'Número não conectado.'];
    }
    $token = wcxToken($c);
    if ($token === '') {
        return ['ok' => false, 'msg' => 'O token salvo não pôde ser lido (chave de criptografia trocada?). Conecte de novo.'];
    }
    $pdo = dbPDO();
    $id  = (int) $c['WCX_CODIGO'];
    $msgs = [];
    $tudoOk = true;

    if (!(int) $c['WCX_INSCRITO']) {
        $r = wcxGraph('POST', '/' . $c['WCX_WABA_ID'] . '/subscribed_apps', null, [], $token);
        if (!$r['ok']) {
            $e = 'Não foi possível inscrever o app na conta: ' . wcxErroTexto($r);
            $pdo->prepare('UPDATE CRM_WA_CONEXAO SET WCX_SYNC_ERRO = ? WHERE WCX_CODIGO = ?')->execute([mb_substr($e, 0, 255), $id]);
            // Sem inscrição os dados da cópia não chegam: não pede a sincronização ainda.
            return ['ok' => false, 'msg' => $e . ' Use "Tentar de novo" dentro de 24 h.'];
        }
        $pdo->prepare('UPDATE CRM_WA_CONEXAO SET WCX_INSCRITO = 1 WHERE WCX_CODIGO = ?')->execute([$id]);
    }

    if (!wcxDentroDoPrazo($c)) {
        return ['ok' => false, 'msg' => 'Passaram as 24 h para pedir contatos e histórico. Para tentar de novo, o vendedor desconecta pelo celular e a conexão é refeita.'];
    }

    foreach ([['CONTATOS', 'smb_app_state_sync', 'Contatos'], ['HIST', 'history', 'Histórico']] as [$col, $tipo, $rot]) {
        if (in_array($c['WCX_SYNC_' . $col], ['pedido', 'recebendo', 'concluido', 'recusado'], true)) {
            continue;   // a Meta só aceita um pedido de cada
        }
        $r = wcxGraph('POST', '/' . $c['WCX_PHONE_ID'] . '/smb_app_data', ['messaging_product' => 'whatsapp', 'sync_type' => $tipo], [], $token);
        if ($r['ok']) {
            $pdo->prepare("UPDATE CRM_WA_CONEXAO SET WCX_SYNC_{$col} = 'pedido', WCX_SYNC_{$col}_EM = ?, WCX_SYNC_{$col}_REQ = ? WHERE WCX_CODIGO = ?")
                ->execute([wcxAgora(), mb_substr((string) ($r['resposta']['request_id'] ?? ''), 0, 80), $id]);
            $msgs[] = $rot . ': pedido aceito pela Meta.';
        } else {
            $tudoOk = false;
            $e = $rot . ': ' . wcxErroTexto($r);
            $pdo->prepare("UPDATE CRM_WA_CONEXAO SET WCX_SYNC_{$col} = 'erro', WCX_SYNC_ERRO = ? WHERE WCX_CODIGO = ?")->execute([mb_substr($e, 0, 255), $id]);
            $msgs[] = $e . '.';
        }
    }
    if ($tudoOk) {
        $pdo->prepare("UPDATE CRM_WA_CONEXAO SET WCX_SYNC_ERRO = '' WHERE WCX_CODIGO = ?")->execute([$id]);
    }
    return ['ok' => $tudoOk, 'msg' => $msgs ? implode(' ', $msgs) : 'Contatos e histórico já foram pedidos.'];
}

// Lê o número e o nome na Meta (só leitura) e atualiza a tela.
function wcxVerificar(int $uid): array
{
    $c = wcxConexao($uid);
    if (!$c || $c['WCX_STATUS'] !== 'conectado') {
        return ['ok' => false, 'msg' => 'Número não conectado.'];
    }
    $token = wcxToken($c);
    if ($token === '') {
        return ['ok' => false, 'msg' => 'O token salvo não pôde ser lido. Conecte de novo.'];
    }
    $r = wcxGraph('GET', '/' . $c['WCX_PHONE_ID'], null, ['fields' => 'display_phone_number,verified_name,quality_rating'], $token);
    if (!$r['ok']) {
        return ['ok' => false, 'msg' => 'A Meta não respondeu sobre o número: ' . wcxErroTexto($r)];
    }
    $numero = (string) ($r['resposta']['display_phone_number'] ?? $c['WCX_NUMERO']);
    $nome   = (string) ($r['resposta']['verified_name'] ?? $c['WCX_NOME']);
    dbPDO()->prepare('UPDATE CRM_WA_CONEXAO SET WCX_NUMERO = ?, WCX_NOME = ? WHERE WCX_CODIGO = ?')->execute([$numero, $nome, $c['WCX_CODIGO']]);
    $ult = $c['WCX_ULT_EVENTO'] ? ' Último evento recebido: ' . date('d/m H:i', strtotime((string) $c['WCX_ULT_EVENTO'])) . '.' : ' Nenhum evento recebido ainda.';
    return ['ok' => true, 'msg' => 'A Meta reconhece o número ' . $numero . ($nome !== '' ? ' (' . $nome . ')' : '') . '.' . $ult];
}

// Para de usar a conexão no sistema. NÃO chama a Meta: a desconexão de verdade
// é feita pelo vendedor no celular (a Meta não oferece API para isso).
function wcxDesconectar(int $uid): array
{
    $c = wcxConexao($uid);
    if (!$c) {
        return ['ok' => false, 'msg' => 'Não há conexão para esse usuário.'];
    }
    dbPDO()->prepare("UPDATE CRM_WA_CONEXAO SET WCX_TOKEN = NULL, WCX_STATUS = 'desconectado', WCX_DESCONECTADO_EM = ?,
                             WCX_DESCONEXAO_MOTIVO = 'Desconectado no sistema' WHERE WCX_CODIGO = ?")
        ->execute([wcxAgora(), $c['WCX_CODIGO']]);
    return ['ok' => true, 'msg' => 'O sistema parou de usar este número. Para encerrar a cópia na Meta, o vendedor abre o WhatsApp Business no celular → Configurações → Conta → Plataforma Comercial → Desconectar conta. O celular continua funcionando normalmente.'];
}
