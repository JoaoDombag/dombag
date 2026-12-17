<?php
declare(strict_types=1);

// ══════════════════════════════════════════════════════════════════════════════
//  DOMBAG — CRM de Vendas: retentativa dos eventos do WhatsApp — cron do cPanel
//
//  cPanel → Cron Jobs → a cada 5 minutos (*/5 * * * *):
//    /usr/local/bin/php /home/<usuário>/sistemadombag.com/cron/crm_webhook.php >/dev/null 2>&1
//
//  Processa o que o webhook gravou e não conseguiu processar na hora (até 5
//  tentativas por payload) e apaga os payloads já processados há mais de 30 dias
//  (as mensagens continuam em CRM_WA_MENSAGEM).
//  Teste local: HTTP_HOST=localhost php cron/crm_webhook.php (sem o
//  HTTP_HOST o config.php usa o banco de PRODUÇÃO).
// ══════════════════════════════════════════════════════════════════════════════

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$_SERVER['DOCUMENT_ROOT'] = dirname(__DIR__);
if (getenv('HTTP_HOST')) {
    $_SERVER['HTTP_HOST'] = getenv('HTTP_HOST');
}
require_once $_SERVER['DOCUMENT_ROOT'] . '/config/config.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/config/migrations.php';
rodarMigrations();
require_once $_SERVER['DOCUMENT_ROOT'] . '/shared/crm_whatsapp.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/shared/crm_webhook.php';

$n = wwhProcessarFila(5000);
$limite = (new DateTimeImmutable('now', new DateTimeZone('America/Sao_Paulo')))->modify('-30 days')->format('Y-m-d H:i:s');
$st = dbPDO()->prepare('DELETE FROM CRM_WA_WEBHOOK_LOG WHERE WWL_PROCESSADO = 1 AND WWL_RECEBIDO_EM < ?');
$st->execute([$limite]);
echo date('Y-m-d H:i:s') . " processados: {$n}; antigos apagados: " . $st->rowCount() . "\n";
