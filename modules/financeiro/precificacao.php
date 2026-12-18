<?php
declare(strict_types=1);
require_once $_SERVER['DOCUMENT_ROOT'] . '/config/config.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/modules/login/auth.php';

// ══════════════════════════════════════════════════════════════════════════════
//  DOMBAG — Precificação 2027 · Sacaria e Big Bag (só administradores)
//  Preço de venda de 2027 com CBS/IBS por fora, ICMS por dentro e IPI, a partir
//  da composição do produto, do custo do Yzidro e da margem desejada.
//  A calculadora fica em precificacao_app.php (aberta aqui dentro, com o menu
//  do sistema em volta); os dados em precificacao_api.php.
// ══════════════════════════════════════════════════════════════════════════════

$st = dbPDO()->prepare('SELECT USU_ADMIN FROM USUARIOS WHERE USU_CODIGO = :c');
$st->execute([':c' => usuCodigo()]);
if (empty($st->fetchColumn())) {
    http_response_code(403);
    include $_SERVER['DOCUMENT_ROOT'] . '/shared/403.php';
    exit;
}
?>
<!DOCTYPE html>
<html lang="pt-br" data-theme="<?= htmlspecialchars(dombagTema()) ?>">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Precificação 2027 | DOMBAG</title>
<link rel="stylesheet" href="/public/css/unified_admin.css?v=20261210">
<?php require_once $_SERVER['DOCUMENT_ROOT'] . '/shared/app_icone.php'; appHeadTags(); ?>
<style>
*,*::before,*::after{margin:0;padding:0;box-sizing:border-box;}
body{font-family:'Encode Sans','Segoe UI',system-ui,sans-serif;background:var(--blue-deep);color:var(--text-primary);overflow:hidden;height:100vh;}
.app-wrapper{display:flex;height:100vh;overflow:hidden;}
.main{flex:1;display:flex;flex-direction:column;overflow:hidden;min-width:0;}
.topbar{padding:14px 24px;border-bottom:1px solid var(--border);display:flex;align-items:center;justify-content:space-between;background:var(--blue-mid);flex-shrink:0;gap:12px;flex-wrap:wrap;}
.page-title h1{font-size:17px;font-weight:600;letter-spacing:-.2px;}
.page-title p{font-size:11.5px;color:var(--text-muted);margin-top:1px;}
.calc{flex:1;border:0;width:100%;min-height:0;display:block;background:var(--blue-deep);}
</style>
</head>
<body>
<div class="app-wrapper">
  <?php include $_SERVER['DOCUMENT_ROOT'] . '/shared/sidebar.php'; ?>
  <div class="main">
    <header class="topbar">
      <div class="page-title">
        <h1>Precificação 2027</h1>
        <p>Sacaria e big bag com CBS/IBS, ICMS e IPI · custo do Yzidro · somente leitura do ERP</p>
      </div>
    </header>
    <iframe class="calc" id="pzCalc" src="/financeiro/precificacao/app" title="Calculadora de preço 2027"></iframe>
  </div>
</div>
<script>
// O botão "Modo claro" da sidebar troca o tema aqui; a calculadora acompanha.
window.addEventListener('dombag:tema', function (e) {
  var f = document.getElementById('pzCalc'), t = e.detail && e.detail.tema;
  if (f && f.contentWindow) f.contentWindow.postMessage({ pzTema: t === 'claro' ? 'light' : 'dark' }, location.origin);
});
</script>
</body>
</html>
