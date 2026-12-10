<?php

require_once $_SERVER['DOCUMENT_ROOT'] . '/config/config.php';
// ══════════════════════════════════════════════════
//  DOMBAG — Logout
//  Acesse diretamente: /logout.php
// ══════════════════════════════════════════════════

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Destroi a sessão completamente
$_SESSION = [];

if (ini_get('session.use_cookies')) {
    $p = session_get_cookie_params();
    setcookie(
        session_name(),
        '',
        time() - 42000,
        $p['path'],
        $p['domain'],
        $p['secure'],
        $p['httponly']
    );
}

session_destroy();

// Cookie do aparelho da TV (modules/login/tv_acesso.php): sair desliga o auto-login
if (isset($_COOKIE['dombag_tv'])) {
    setcookie('dombag_tv', '', ['expires' => time() - 3600, 'path' => '/', 'secure' => APP_ENV === 'production', 'httponly' => true, 'samesite' => 'Lax']);
}

// Redireciona para o login
header('Location: /login?saiu=1');
exit;
