<?php
declare(strict_types=1);

// ══════════════════════════════════════════════════════════════════════════════
//  DOMBAG — Indicadores Comerciais: carga do Yzidro — cron do cPanel
//
//  cPanel → Cron Jobs → a cada 30 minutos (*/30 * * * *):
//    /usr/local/bin/php /home/<usuário>/sistemadombag.com/cron/indicadores_comerciais.php >/dev/null 2>&1
//
//  Lê do Yzidro (só SELECT) empresas, vendedores, clientes, negócios do CRM e
//  pedidos desde 01/01/2025 e grava nas tabelas locais (shared/ind_gravacao.php).
//  A mudança de etapa é detectada a cada carga: quanto mais frequente, mais
//  preciso o histórico de etapas.
//  Teste local: HTTP_HOST=localhost php cron/indicadores_comerciais.php (sem o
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
require_once $_SERVER['DOCUMENT_ROOT'] . '/shared/ind_carga.php';

$r = indCargaYzidro(dbPDO(), 0);
echo indAgora() . ' ' . ($r['ok'] ? 'ok' : 'ERRO') . ': ' . $r['mensagem'] . "\n";
exit($r['ok'] ? 0 : 1);
