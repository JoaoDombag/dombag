<?php
declare(strict_types=1);

// ══════════════════════════════════════════════════════════════════════════════
//  DOMBAG — CRM de Vendas: webhook da Meta dos números dos vendedores (/webhooks/whatsapp)
//  Público (a Meta chama sem login). Segurança: a assinatura X-Hub-Signature-256
//  é conferida com a chave secreta do app ANTES de qualquer gravação.
//  GET  → verificação do endereço (hub.mode, hub.verify_token, hub.challenge).
//  POST → grava o payload bruto, responde 200 e processa a fila em seguida.
//  Regras de cada evento: shared/crm_webhook.php.
// ══════════════════════════════════════════════════════════════════════════════

require_once $_SERVER['DOCUMENT_ROOT'] . '/config/config.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/shared/crm_whatsapp.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/shared/crm_webhook.php';

header('Content-Type: text/plain; charset=utf-8');
header('Cache-Control: no-store');
$cfg = wcxConfig();

// ── Verificação do endereço (painel da Meta → Webhooks → Verificar e salvar) ──
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
    $modo      = (string) ($_GET['hub_mode'] ?? '');            // o PHP troca "hub.mode" por "hub_mode"
    $token     = (string) ($_GET['hub_verify_token'] ?? '');
    $challenge = (string) ($_GET['hub_challenge'] ?? '');
    if ($modo === 'subscribe' && $cfg['verify_token'] !== '' && hash_equals($cfg['verify_token'], $token) && $challenge !== '') {
        echo preg_replace('/[^A-Za-z0-9_\-]/', '', $challenge);
        exit;
    }
    http_response_code(403);
    echo 'Verificação recusada.';
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit;
}

// ── Evento ────────────────────────────────────────────────────────────────────
$corpo = (string) file_get_contents('php://input', false, null, 0, 4 * 1024 * 1024);   // a Meta manda até 3 MB
if (!wwhAssinaturaValida($corpo, $_SERVER['HTTP_X_HUB_SIGNATURE_256'] ?? null, $cfg['app_secret'])) {
    error_log('[WA WEBHOOK] assinatura inválida ou ausente (' . strlen($corpo) . ' bytes, IP ' . ($_SERVER['REMOTE_ADDR'] ?? '?') . ')');
    http_response_code(401);
    echo 'Assinatura inválida.';
    exit;
}

try {
    wwhGravarLog(dbPDO(), $corpo);
} catch (Throwable $e) {
    // Sem gravar, responde erro: a Meta tenta de novo por até 7 dias.
    error_log('[WA WEBHOOK] não gravou o payload: ' . $e->getMessage());
    http_response_code(500);
    echo 'Erro ao gravar.';
    exit;
}

// Responde 200 já, e processa depois de liberar a Meta.
http_response_code(200);
echo 'OK';
ignore_user_abort(true);
if (function_exists('fastcgi_finish_request')) {
    fastcgi_finish_request();
} elseif (function_exists('litespeed_finish_request')) {
    litespeed_finish_request();
} else {
    header('Connection: close');
    header('Content-Length: 2');
    while (ob_get_level() > 0) {
        ob_end_flush();
    }
    flush();
}

set_time_limit(120);
try {
    wwhProcessarFila(500);
} catch (Throwable $e) {
    error_log('[WA WEBHOOK] processamento: ' . $e->getMessage());   // o cron tenta de novo
}
