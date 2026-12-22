<?php
require_once $_SERVER['DOCUMENT_ROOT'] . '/config/config.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/config/migrations.php';

$__sess_lifetime = 30 * 24 * 60 * 60;
session_set_cookie_params([
    'lifetime' => $__sess_lifetime,
    'path'     => '/',
    'secure'   => false,
    'httponly' => true,
    'samesite' => 'Lax',
]);
ini_set('session.gc_maxlifetime', (string) $__sess_lifetime);
session_start();

// Garante que o schema existe antes de qualquer query
rodarMigrations();

// TV da fábrica: /?tv=<chave> entra sem usuário e senha (modules/login/tv_acesso.php)
require_once __DIR__ . '/tv_acesso.php';
tvAutoLogin();

// Sessão da TV que abriu o login de propósito (ex.: computador que abriu o
// endereço da TV): sai do modo TV, apaga o cookie do aparelho e mostra o
// formulário, para dar para entrar com outro usuário.
if (!empty($_SESSION['usu_tv']) && tvChaveDaUrl() === null) {
    tvEncerrarSessao();
    session_start();
    session_regenerate_id(true);
}

// Já logado? Redireciona
if (!empty($_SESSION['usu_codigo'])) {
    header('Location: /dashboard');
    exit;
}

$erro = '';
$login_val = '';

// ── Token CSRF ────────────────────────────────────
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// ── Processa POST ─────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'] ?? '')) {
        $erro = 'Requisição inválida. Recarregue a página.';
    } else {
        // Conta tentativas (anti brute-force simples)
        $_SESSION['login_tent'] = ($_SESSION['login_tent'] ?? 0) + 1;

        if ($_SESSION['login_tent'] > 8) {
            $erro = 'Muitas tentativas incorretas. Aguarde alguns minutos.';
        } else {
            $login = trim($_POST['login'] ?? '');
            $senha = $_POST['senha'] ?? '';
            $login_val = htmlspecialchars($login);

            if ($login === '' || $senha === '') {
                $erro = 'Preencha usuário e senha.';
            } else {
                try {
                    $pdo = dbPDO();
                    $stmt = $pdo->prepare(
                        'SELECT USU_CODIGO, USU_NOME, USU_SENHA
                         FROM USUARIOS WHERE USU_LOGIN = :login LIMIT 1'
                    );
                    $stmt->execute([':login' => $login]);
                    $user = $stmt->fetch(PDO::FETCH_ASSOC);

                    if ($user && password_verify($senha, $user['USU_SENHA'])) {
                        session_regenerate_id(true);
                        $_SESSION['usu_codigo'] = $user['USU_CODIGO'];
                        $_SESSION['usu_nome'] = $user['USU_NOME'];
                        $_SESSION['usu_login'] = $login;
                        $_SESSION['login_tent'] = 0;
                        unset($_SESSION['csrf_token']);
                        // Volta para a tela que a pessoa tentou abrir antes do login (só endereço deste site)
                        $volta = (string) ($_SESSION['login_volta'] ?? '');
                        unset($_SESSION['login_volta']);
                        header('Location: ' . (preg_match('#^/(?![/\\\\])[^\s]*$#', $volta) ? $volta : '/dashboard'));
                        exit;
                    } else {
                        $erro = 'Usuário ou senha incorretos.';
                    }
                } catch (PDOException $e) {
                    $erro = 'Erro de conexão com o banco de dados.';
                    error_log('[LOGIN] PDOException: ' . $e->getMessage());
                    echo '<script>console.error(' . json_encode('[LOGIN] ' . $e->getMessage()) . ')</script>';
                }
            }
        }
    }
    // Regenera token após cada tentativa
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
?>
<!DOCTYPE html>
<html lang="pt-br" data-theme="<?= htmlspecialchars(dombagTema()) ?>">
<head>
<meta charset="UTF-8">
<meta name="facebook-domain-verification" content="v7zcvle4a6fq5mb7pervgbspuvswxe" />
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>DOMBAG — Entrar</title>
<?php require_once $_SERVER['DOCUMENT_ROOT'] . '/shared/app_icone.php'; appHeadTags(); ?>
<style>
/* Identidade visual (Guia, dez/2026): fundo Azul Escuro, logo V1 em cor sobre branco,
   mascote de braços abertos (recepção) e família Encode Sans. */
@font-face{font-family:'Encode Sans';src:url('/public/fonts/EncodeSans-Regular.ttf') format('truetype');font-weight:400;font-display:swap;}
@font-face{font-family:'Encode Sans';src:url('/public/fonts/EncodeSans-SemiBold.ttf') format('truetype');font-weight:600;font-display:swap;}
@font-face{font-family:'Encode Sans';src:url('/public/fonts/EncodeSans-Bold.ttf') format('truetype');font-weight:700 900;font-display:swap;}
@font-face{font-family:'Encode Sans SemiExpanded';src:url('/public/fonts/EncodeSansSemiExpanded-ExtraBold.ttf') format('truetype');font-weight:700 900;font-display:swap;}
*,*::before,*::after{margin:0;padding:0;box-sizing:border-box;}
html,body{height:100%;width:100%;}
body{
  font-family:'Encode Sans', 'Segoe UI',system-ui,sans-serif;
  background:linear-gradient(160deg,#324A78 0%,#22365c 100%);
  color:#14213d;
  overflow:hidden;
}

/* ── Fundo animado ─────────────────────────────── */
.bg-deco{position:fixed;inset:0;pointer-events:none;z-index:0;}
.bg-deco::before{
  content:'';position:absolute;inset:0;
  background-image:
    linear-gradient(rgba(255,255,255,.04) 1px,transparent 1px),
    linear-gradient(90deg,rgba(255,255,255,.04) 1px,transparent 1px);
  background-size:52px 52px;
  animation:gridMove 32s linear infinite;
}
@keyframes gridMove{0%{background-position:0 0;}100%{background-position:52px 52px;}}
.bg-deco::after{
  content:'';position:absolute;
  left:50%;top:50%;transform:translate(-50%,-50%);
  width:900px;height:900px;
  background:radial-gradient(circle,rgba(12,183,242,.16) 0%,transparent 65%);
  border-radius:50%;
}

/* ── Layout ────────────────────────────────────── */
.page{
  display:flex;align-items:center;justify-content:center;gap:24px;
  height:100vh;
  padding:20px 16px;
  position:relative;z-index:1;
}

/* ── Card ──────────────────────────────────────── */
.form-card{
  background:#ffffff;
  border:none;
  border-radius:18px;
  box-shadow:0 32px 80px rgba(8,18,40,.45),0 8px 24px rgba(8,18,40,.25);
  width:100%;
  max-width:480px;
  overflow:hidden;
  animation:fadeUp .4s cubic-bezier(.4,0,.2,1) both;
}
@keyframes fadeUp{from{opacity:0;transform:translateY(16px);}to{opacity:1;transform:none;}}

/* ── Topo accent ───────────────────────────────── */
.card-top{
  padding:36px 44px 30px;
  position:relative;
}
/* Faixa com as três cores na proporção do guia (60/30/10), como no cartão de visita */
.card-top::after{
  content:'';position:absolute;left:0;right:0;bottom:0;height:4px;
  background:linear-gradient(90deg,#324A78 0 60%,#0CB7F2 60% 90%,#22FFE4 90% 100%);
}
.brand{
  display:flex;align-items:center;gap:10px;
  margin-bottom:26px;
}
.brand img{display:block;width:200px;height:auto;}
.card-title{font-family:'Encode Sans SemiExpanded','Encode Sans','Segoe UI',sans-serif;font-size:22px;font-weight:800;letter-spacing:-.2px;color:#324A78;}
.card-sub{font-size:13.5px;color:#55627a;margin-top:5px;line-height:1.5;}

/* Mascote de braços abertos: só onde há espaço ao lado do cartão */
.mascote{display:none;width:300px;height:auto;flex-shrink:0;filter:drop-shadow(0 24px 40px rgba(8,18,40,.35));animation:fadeUp .5s .1s cubic-bezier(.4,0,.2,1) both;}
@media(min-width:900px){.mascote{display:block;}}
@media(prefers-reduced-motion:reduce){.bg-deco::before,.form-card,.mascote,.alert-err{animation:none!important;}}

/* ── Corpo ─────────────────────────────────────── */
.card-body{padding:28px 44px 36px;}

/* ── Alerta de erro ────────────────────────────── */
.alert-err{
  background:#fef3f2;border:1px solid #fecdca;
  border-radius:10px;padding:11px 14px;
  font-size:13px;color:#b42318;
  display:flex;align-items:center;gap:8px;
  margin-bottom:22px;
  animation:errShake .35s ease;
}
@keyframes errShake{
  0%,100%{transform:none;}
  20%{transform:translateX(-4px);}
  40%{transform:translateX(4px);}
  60%{transform:translateX(-2px);}
  80%{transform:translateX(2px);}
}

/* ── Campos ────────────────────────────────────── */
.field{display:flex;flex-direction:column;gap:6px;margin-bottom:18px;}
.field label{
  font-size:10.5px;font-weight:700;
  letter-spacing:.7px;text-transform:uppercase;
  color:#55627a;
}
.input-wrap{position:relative;}
.input-ico{
  position:absolute;left:13px;top:50%;transform:translateY(-50%);
  color:#55627a;pointer-events:none;transition:color .2s;
}
.input-wrap:focus-within .input-ico{color:#0079a3;}
input[type=text],input[type=password]{
  width:100%;
  background:#f3f6fb;
  border:1px solid rgba(50,74,120,.18);
  border-radius:10px;
  padding:11px 40px 11px 40px;
  font-size:14px;font-family:'Encode Sans', 'Segoe UI',system-ui,sans-serif;
  color:#14213d;
  outline:none;
  transition:border-color .2s,background .2s,box-shadow .2s;
}
input::placeholder{color:#8a96ab;}
input:focus{
  border-color:#0079a3;
  background:#fff;
  box-shadow:0 0 0 3px rgba(12,183,242,.22);
}
input.has-error{border-color:rgba(239,68,68,.5)!important;background:rgba(239,68,68,.04)!important;}

/* ── Botão olho ────────────────────────────────── */
.btn-eye{
  position:absolute;right:12px;top:50%;transform:translateY(-50%);
  background:none;border:none;cursor:pointer;
  color:#8a96ab;padding:4px;transition:color .15s;line-height:0;
}
.btn-eye:hover{color:#0079a3;}

/* ── Botão submit ──────────────────────────────── */
.btn-login{
  width:100%;margin-top:10px;
  padding:13px 20px;
  background:#324A78;
  border:none;border-radius:10px;color:#fff;
  font-family:'Encode Sans', 'Segoe UI',system-ui,sans-serif;
  font-size:14px;font-weight:700;
  cursor:pointer;letter-spacing:.3px;
  transition:background .15s,transform .12s,box-shadow .15s;
  box-shadow:0 4px 16px rgba(50,74,120,.35);
  display:flex;align-items:center;justify-content:center;gap:8px;
}
.btn-login:hover{background:#263a62;transform:translateY(-1px);box-shadow:0 8px 24px rgba(50,74,120,.45);}
.btn-login:focus-visible{outline:3px solid #0CB7F2;outline-offset:2px;}
.btn-login:active{transform:none;}

/* ── Footer ────────────────────────────────────── */
.card-footer{
  padding:16px 44px;
  border-top:1px solid rgba(50,74,120,.10);
  background:#f3f6fb;
  text-align:center;
  font-size:12px;color:#55627a;
}

/* ── Responsivo ────────────────────────────────── */
@media(max-width:540px){
  .card-top,.card-body{padding-left:24px;padding-right:24px;}
  .card-footer{padding-left:24px;padding-right:24px;}
  .card-title{font-size:20px;}
  .form-card{border-radius:14px;}
}

/* ── Razão social (verificação da empresa na Meta) ── */
/* Página e rodapé dividem a altura da tela: só rola se o conteúdo não couber (celular deitado) */
body{overflow-y:auto;display:flex;flex-direction:column;min-height:100vh;min-height:100dvh;}
html,body{height:auto;}
.page{height:auto;min-height:0;flex:1 0 auto;}
.empresa-rodape{flex-shrink:0;}
.empresa-rodape{position:relative;z-index:1;padding:10px 16px 16px;text-align:center;font-size:12px;line-height:1.5;color:rgba(255,255,255,.78);}
.empresa-rodape a{color:inherit;text-decoration:underline;display:inline-block;padding:6px 2px;}
</style>
</head>
<body>

<div class="bg-deco"></div>

<?php if (APP_ENV === 'local'): ?>
<div style="
  position:fixed;top:12px;left:50%;transform:translateX(-50%);
  background:rgba(234,179,8,.15);border:1px solid rgba(234,179,8,.4);
  border-radius:999px;padding:5px 16px;
  font-size:11px;font-weight:700;letter-spacing:.8px;text-transform:uppercase;
  color:#fbbf24;white-space:nowrap;
  z-index:9999;backdrop-filter:blur(4px);
">
  &#9679; Ambiente local &mdash; banco: <?= htmlspecialchars(DB_NAME ?: '(não configurado)') ?>
</div>
<?php endif; ?>

<div class="page">
  <img class="mascote" src="/public/img/marca/mascote-bracos-abertos.webp" width="300" height="372" alt="">
  <div class="form-card">

    <div class="card-top">
      <div class="brand">
        <img src="/public/img/marca/logo-horizontal.png" width="200" height="39" alt="Dom Bag Embalagens Industriais">
      </div>
      <h2 class="card-title">Faça seu login</h2>
      <p class="card-sub">Insira suas credenciais para acessar o sistema.</p>
    </div>

    <div class="card-body">

      <?php if ($erro): ?>
      <div class="alert-err">
        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
        <?= htmlspecialchars($erro) ?>
      </div>
      <?php endif; ?>

      <form method="POST" action="/login" id="frmLogin" novalidate>
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">

        <div class="field">
          <label for="f_login">Usuário</label>
          <div class="input-wrap">
            <span class="input-ico">
              <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
            </span>
            <input type="text" id="f_login" name="login"
              placeholder="seu.usuario"
              value="<?= $login_val ?>"
              autocomplete="username" autofocus
              <?= $erro ? 'class="has-error"' : '' ?>>
          </div>
        </div>

        <div class="field">
          <label for="f_senha">Senha</label>
          <div class="input-wrap">
            <span class="input-ico">
              <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
            </span>
            <input type="password" id="f_senha" name="senha"
              placeholder="••••••••"
              autocomplete="current-password"
              <?= $erro ? 'class="has-error"' : '' ?>>
            <button type="button" class="btn-eye" onclick="toggleEye()" title="Mostrar senha">
              <svg id="eyeSvg" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round">
                <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/>
              </svg>
            </button>
          </div>
        </div>

        <button type="submit" class="btn-login" id="btnLogin">
          <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"><path d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4"/><polyline points="10 17 15 12 10 7"/><line x1="15" y1="12" x2="3" y2="12"/></svg>
          Entrar
        </button>
      </form>

    </div><!-- /card-body -->

    <div class="card-footer">
      DOMBAG &mdash; Gestão Industrial &copy; <?= date('Y') ?>
      <?php require_once $_SERVER['DOCUMENT_ROOT'] . '/shared/versao.php'; if ($__versao = dombagVersaoTexto()): ?><br><span style="opacity:.75"><?= $__versao ?></span><?php endif; ?>
    </div>

  </div>
</div>

<script>
function toggleEye() {
  const inp = document.getElementById('f_senha');
  const svg = document.getElementById('eyeSvg');
  if (inp.type === 'password') {
    inp.type = 'text';
    svg.innerHTML = `<path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"/><line x1="1" y1="1" x2="23" y2="23"/>`;
  } else {
    inp.type = 'password';
    svg.innerHTML = `<path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/>`;
  }
}

document.getElementById('f_login').addEventListener('keydown', e => {
  if (e.key === 'Enter') { e.preventDefault(); document.getElementById('f_senha').focus(); }
});

document.getElementById('frmLogin').addEventListener('submit', () => {
  const btn = document.getElementById('btnLogin');
  btn.innerHTML = `<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" style="animation:spin .7s linear infinite;"><polyline points="23 4 23 10 17 10"/><path d="M20.49 15a9 9 0 1 1-2.12-9.36L23 10"/></svg> Verificando…`;
  btn.style.opacity = '.75';
  btn.style.pointerEvents = 'none';
});
</script>
<style>@keyframes spin{to{transform:rotate(360deg);}}</style>
<footer class="empresa-rodape">
  DOM BAG LTDA — CNPJ 48.253.128/0001-93<br>
  Rua José Bonifácio, 65, Sala B — Centro — Bariri/SP — CEP 17250-085<br>
  Telefone: (11) 2189-0349<br>
  <a href="/privacidade">Política de Privacidade</a> · <a href="/termos">Termos de Serviço</a>
</footer>
</body>
</html>
