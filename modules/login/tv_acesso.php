<?php

// ══════════════════════════════════════════════════════════════════════════════
//  DOMBAG — Acesso automático da TV da fábrica
//
//  /?tv=<chave> ou /pcp/tv?token=<chave> entra com o usuário que já existe para
//  a TV (TV_USER_LOGIN, padrão BI) e redireciona para a mesma página sem a
//  chave na URL. Exceção: /pcp/tv=<chave> abre o painel ali mesmo, com a chave
//  na barra, para o favorito da TV guardá-la (ver tvChaveNoCaminho). O log fica em TV_ACESSO_LOG (migrations/2026_12_02_01_tv_acesso.php).
//
//  Configuração (variável de ambiente ou ~/dombag.env.php, ver
//  config/dombag.env.example.php):
//    TV_ACCESS_KEY     chave; vazia desliga o recurso
//    TV_USER_LOGIN     login do usuário da TV (padrão BI); precisa estar ativo,
//                      não ser administrador e ter acesso ao Agendamento ou à TV
//    TV_ALLOWED_IPS    IPs ou faixas CIDR da empresa, separados por vírgula
//    TV_SESSION_DAYS   validade do cookie do aparelho, renovada enquanto a TV
//                      usa o painel (padrão 30)
//
//  O cookie do aparelho (dombag_tv) é assinado com a chave: devolve a sessão
//  depois de um deploy, que apaga config/sessions, sem a chave voltar à URL.
//  Trocar a chave invalida esse cookie e as sessões abertas da TV.
//  A sessão aberta pela chave só abre /pcp/tv, só com GET; o resto volta para o
//  painel. Quem entra com o mesmo usuário pelo formulário não é afetado.
// ══════════════════════════════════════════════════════════════════════════════

const TV_COOKIE           = 'dombag_tv';
const TV_FALHAS_MAX       = 5;   // tentativas com chave errada por IP…
const TV_FALHAS_JANELA    = 15;  // …a cada N minutos
const TV_SCRIPTS_LIBERADOS = ['modules/pcp/agendamento_tv.php'];

function tvChave(): string
{
    return (string) dombagEnv('TV_ACCESS_KEY', '');
}

function tvLogin(): string
{
    return (string) dombagEnv('TV_USER_LOGIN', 'BI');
}

function tvDias(): int
{
    $d = (int) dombagEnv('TV_SESSION_DAYS', '30');
    return max(1, min(365, $d));
}

// HostGator atende direto pelo Apache (sem Cloudflare ou proxy na frente), então
// REMOTE_ADDR é o IP real. X-Forwarded-For não é usado: o cliente escreve o que quiser nele.
function tvIp(): string
{
    return (string) ($_SERVER['REMOTE_ADDR'] ?? '');
}

function tvIpPermitido(string $ip): bool
{
    $bin = @inet_pton($ip);
    if ($bin === false) {
        return false;
    }
    foreach (explode(',', (string) dombagEnv('TV_ALLOWED_IPS', '')) as $item) {
        $item = trim($item);
        if ($item === '') {
            continue;
        }
        [$rede, $bits] = array_pad(explode('/', $item, 2), 2, null);
        $redeBin = @inet_pton(trim($rede));
        if ($redeBin === false || strlen($redeBin) !== strlen($bin)) {
            continue;
        }
        $bits = $bits === null ? strlen($bin) * 8 : (int) $bits;
        $bytes = intdiv($bits, 8);
        $resto = $bits % 8;
        if (substr($bin, 0, $bytes) !== substr($redeBin, 0, $bytes)) {
            continue;
        }
        if ($resto === 0) {
            return true;
        }
        $mascara = (0xFF << (8 - $resto)) & 0xFF;
        if ((ord($bin[$bytes]) & $mascara) === (ord($redeBin[$bytes]) & $mascara)) {
            return true;
        }
    }
    return false;
}

// Impressão da chave guardada na sessão: trocar a chave derruba a sessão.
function tvImpressao(string $chave): string
{
    return hash_hmac('sha256', 'dombag-tv-sessao', $chave);
}

function tvAssinatura(string $chave, int $usu, int $expira): string
{
    return hash_hmac('sha256', "dombag-tv-dispositivo|{$usu}|{$expira}", $chave);
}

function tvCookieOpcoes(int $expira): array
{
    return [
        'expires'  => $expira,
        'path'     => '/',
        'secure'   => APP_ENV === 'production',
        'httponly' => true,
        'samesite' => 'Lax',
    ];
}

function tvGravarCookie(string $chave, int $usu): void
{
    $expira = time() + tvDias() * 86400;
    setcookie(TV_COOKIE, $usu . '.' . $expira . '.' . tvAssinatura($chave, $usu, $expira), tvCookieOpcoes($expira));
    $_SESSION['tv_cookie_em'] = time();
}

function tvApagarCookie(): void
{
    setcookie(TV_COOKIE, '', tvCookieOpcoes(time() - 3600));
}

function tvLog(string $resultado, string $origem): void
{
    try {
        dbPDO()->prepare('INSERT INTO TV_ACESSO_LOG (TAL_IP, TAL_RESULTADO, TAL_ORIGEM, TAL_USER_AGENT) VALUES (?, ?, ?, ?)')
            ->execute([tvIp(), $resultado, $origem, mb_substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255)]);
        if ($resultado === 'sucesso' && random_int(1, 50) === 1) {
            dbPDO()->exec('DELETE FROM TV_ACESSO_LOG WHERE TAL_DATA_HORA < NOW() - INTERVAL 180 DAY');
        }
    } catch (Throwable $e) {
        error_log('[TV] log: ' . $e->getMessage());
    }
}

function tvFalhasRecentes(): int
{
    try {
        $st = dbPDO()->prepare("SELECT COUNT(*) FROM TV_ACESSO_LOG
                                 WHERE TAL_IP = ? AND TAL_RESULTADO <> 'sucesso'
                                   AND TAL_DATA_HORA > NOW() - INTERVAL " . TV_FALHAS_JANELA . ' MINUTE');
        $st->execute([tvIp()]);
        return (int) $st->fetchColumn();
    } catch (Throwable) {
        return PHP_INT_MAX; // sem log não há limite confiável: não entra
    }
}

function tvScriptAtual(): string
{
    return ltrim(str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? ''), '/');
}

// Chave enviada na URL: ?tv= em qualquer página, ?token= só no painel.
function tvChaveDaUrl(): ?string
{
    if (isset($_GET['tv']) && is_string($_GET['tv'])) {
        return $_GET['tv'];
    }
    if (isset($_GET['token']) && is_string($_GET['token']) && in_array(tvScriptAtual(), TV_SCRIPTS_LIBERADOS, true)) {
        return $_GET['token'];
    }
    return null;
}

// /pcp/tv=<chave>: a chave fica na barra de endereço de propósito. O navegador
// da TV não edita favoritos, então o favorito precisa ser salvo já com ela, e
// a página abre ali mesmo, sem redirecionar.
function tvChaveNoCaminho(): bool
{
    return str_starts_with((string) ($_SERVER['REQUEST_URI'] ?? ''), '/pcp/tv=');
}

// Painel sem a chave, mantendo os outros parâmetros (ex.: ?mes=). O caminho é
// fixo porque em /pcp/tv=<chave> a chave faz parte dele (rota do .htaccess).
function tvUrlLimpa(): string
{
    $params = $_GET;
    unset($params['tv'], $params['token']);
    return '/pcp/tv' . ($params ? '?' . http_build_query($params) : '');
}

function tvBuscarUsuario(): ?array
{
    $st = dbPDO()->prepare('SELECT USU_CODIGO, USU_NOME, USU_LOGIN FROM USUARIOS
                             WHERE USU_LOGIN = ? AND USU_ATIVO = 1 AND COALESCE(USU_ADMIN, 0) = 0');
    $st->execute([tvLogin()]);
    return $st->fetch(PDO::FETCH_ASSOC) ?: null;
}

function tvAbrirSessao(array $u, string $chave): void
{
    session_regenerate_id(true);
    $_SESSION['usu_codigo']    = (int) $u['USU_CODIGO'];
    $_SESSION['usu_nome']      = $u['USU_NOME'];
    $_SESSION['usu_login']     = $u['USU_LOGIN'];
    $_SESSION['usu_tv']        = 1;
    $_SESSION['tv_impressao']  = tvImpressao($chave);
    $_SESSION['last_activity'] = time();
    tvGravarCookie($chave, (int) $u['USU_CODIGO']);
}

function tvGarantirTabelas(): void
{
    if (empty($_SESSION['mig_ok'])) {
        require_once $_SERVER['DOCUMENT_ROOT'] . '/config/migrations.php';
        ob_start();
        rodarMigrations();
        ob_end_clean();
    }
}

/**
 * Chamado com a sessão já iniciada (auth.php e login.php), antes de decidir se
 * manda para o login. Pode redirecionar e encerrar a requisição.
 */
function tvAutoLogin(): void
{
    $daUrl = tvChaveDaUrl();
    $chave = tvChave();

    // Já logado: a chave na URL só sai dela (uma pessoa logada não vira TV).
    if (!empty($_SESSION['usu_codigo'])) {
        if ($daUrl !== null && !(tvChaveNoCaminho() && !empty($_SESSION['usu_tv']))) {
            $paraPainel = !empty($_SESSION['usu_tv']) || in_array(tvScriptAtual(), TV_SCRIPTS_LIBERADOS, true);
            header('Location: ' . ($paraPainel ? tvUrlLimpa() : strtok((string) $_SERVER['REQUEST_URI'], '?')));
            exit;
        }
        return;
    }

    $cookie = $_COOKIE[TV_COOKIE] ?? null;
    if ($daUrl === null && !is_string($cookie)) {
        return;
    }
    if ($chave === '') {
        return; // recurso desligado: login normal
    }

    try {
        tvGarantirTabelas();

        // ── Chave na URL ─────────────────────────────────────────────────────
        if ($daUrl !== null) {
            $falhas = tvFalhasRecentes();
            if ($falhas >= TV_FALHAS_MAX) {
                return; // bloqueado por tentativas: nem grava, para o log não encher
            }
            if (!tvIpPermitido(tvIp())) {
                tvLog('ip_nao_permitido', 'url');
                return;
            }
            if (!hash_equals(hash('sha256', $chave), hash('sha256', $daUrl))) {
                tvLog('chave_invalida', 'url');
                return;
            }
            $u = tvBuscarUsuario();
            if (!$u) {
                tvLog('usuario_invalido', 'url');
                return;
            }
            tvAbrirSessao($u, $chave);
            tvLog('sucesso', 'url');
            if (tvChaveNoCaminho()) {
                return; // segue para o painel nesta mesma URL (ver tvChaveNoCaminho)
            }
            header('Location: ' . tvUrlLimpa());
            exit;
        }

        // ── Cookie do aparelho (sessão perdida, ex.: depois de um deploy) ────
        $partes = explode('.', $cookie);
        if (count($partes) !== 3 || !ctype_digit($partes[0]) || !ctype_digit($partes[1])) {
            tvApagarCookie();
            return;
        }
        if (tvFalhasRecentes() >= TV_FALHAS_MAX) {
            return;
        }
        [$usu, $expira, $assinatura] = [(int) $partes[0], (int) $partes[1], $partes[2]];
        if ($expira <= time() || !hash_equals(tvAssinatura($chave, $usu, $expira), $assinatura)) {
            tvApagarCookie(); // vencido ou assinado com chave antiga
            tvLog('cookie_invalido', 'cookie');
            return;
        }
        if (!tvIpPermitido(tvIp())) {
            tvLog('ip_nao_permitido', 'cookie'); // fora da empresa: guarda o cookie, mas não entra
            return;
        }
        $u = tvBuscarUsuario();
        if (!$u || (int) $u['USU_CODIGO'] !== $usu) {
            tvApagarCookie();
            tvLog('usuario_invalido', 'cookie');
            return;
        }
        tvAbrirSessao($u, $chave);
        tvLog('sucesso', 'cookie');
        if (!in_array(tvScriptAtual(), TV_SCRIPTS_LIBERADOS, true) && !tvEhRequisicaoDeDados()) {
            header('Location: /pcp/tv');
            exit;
        }
    } catch (Throwable $e) {
        error_log('[TV] auto-login: ' . $e->getMessage());
    }
}

function tvEhRequisicaoDeDados(): bool
{
    return ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'XMLHttpRequest' || ($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET';
}

function tvEncerrarSessao(): void
{
    $_SESSION = [];
    session_destroy();
    tvApagarCookie();
}

/**
 * Para sessões da TV, chamado pelo auth.php a cada requisição já logada:
 * confere chave e IP e prende a TV no painel, só leitura.
 */
function tvVigiarSessao(): void
{
    if (empty($_SESSION['usu_tv'])) {
        return;
    }

    $chave = tvChave();
    if ($chave === '' || !hash_equals(tvImpressao($chave), (string) ($_SESSION['tv_impressao'] ?? ''))
        || strcasecmp((string) ($_SESSION['usu_login'] ?? ''), tvLogin()) !== 0
        || !tvIpPermitido(tvIp())) {
        tvEncerrarSessao();
        if (tvEhRequisicaoDeDados()) {
            http_response_code(401);
            exit;
        }
        header('Location: /login');
        exit;
    }

    $liberado = in_array(tvScriptAtual(), TV_SCRIPTS_LIBERADOS, true);
    if (!$liberado || ($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
        if (tvEhRequisicaoDeDados()) {
            http_response_code(403);
            exit;
        }
        header('Location: /pcp/tv');
        exit;
    }

    // Renova o cookie do aparelho uma vez por dia enquanto a TV usa o painel.
    if (time() - (int) ($_SESSION['tv_cookie_em'] ?? 0) > 86400) {
        tvGravarCookie($chave, (int) $_SESSION['usu_codigo']);
    }
}
