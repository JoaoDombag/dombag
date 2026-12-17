<?php
declare(strict_types=1);

// ══════════════════════════════════════════════════════════════════════════════
//  DOMBAG — Alerta de apontamento em aberto pelo WhatsApp (cron do cPanel)
//
//  cPanel → Cron Jobs → a cada 5 minutos (*/5 * * * *):
//    /usr/local/bin/php /home/<usuário>/sistemadombag.com/cron/alerta_apontamento.php >/dev/null 2>&1
//
//  A regra (horas, frequência e quem recebe) fica em Parâmetros do Sistema,
//  aba WhatsApp. Este script só verifica se já deu a hora de avisar.
//  Só roda pela linha de comando; a pasta cron/ é bloqueada no .htaccess.
//  Teste local: HTTP_HOST=localhost php cron/alerta_apontamento.php (sem o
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
rodarMigrations();      // cria USUARIOS.USU_TELEFONE se o deploy for mais novo que o último login
require_once $_SERVER['DOCUMENT_ROOT'] . '/shared/alerta_apontamento.php';

$resumo = aapExecutar();
if (str_starts_with($resumo, 'Erro') || str_starts_with($resumo, 'Sem conexão')) {
    fwrite(STDERR, '[ALERTA_APONT] ' . $resumo . PHP_EOL);
    exit(1);
}
exit(0);
