<?php
declare(strict_types=1);

// ══════════════════════════════════════════════════════════════════════════════
//  DOMBAG — Coleta dos access points (GWN.Cloud) pelo cron do cPanel
//
//  cPanel → Cron Jobs → a cada 5 minutos (*/5 * * * *):
//    /usr/local/bin/php /home/<usuário>/sistemadombag.com/cron/gwn_monitor.php >/dev/null 2>&1
//
//  É o que garante o alerta de queda mesmo sem ninguém com a tela aberta.
//  Só roda pela linha de comando; a pasta cron/ é bloqueada no .htaccess.
//  Teste local: HTTP_HOST=localhost php cron/gwn_monitor.php (sem o HTTP_HOST
//  o config.php usa o banco de PRODUÇÃO).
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
rodarMigrations();      // cria as tabelas GWN_* se o deploy for mais novo que o último login
require_once $_SERVER['DOCUMENT_ROOT'] . '/shared/gwn.php';

if (!gwnConfigurado()) {
    exit(0);            // ainda não configurado na tela: nada a fazer
}
$erro = gwnMonitorar();
if ($erro !== '') {
    fwrite(STDERR, '[GWN] ' . $erro . PHP_EOL);
    exit(1);
}
exit(0);
