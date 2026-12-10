<?php
declare(strict_types=1);

// ══════════════════════════════════════════════════════════════════════
//  DOMBAG — Layout das páginas públicas (sem login)
//  Usado por privacidade.php e termos.php. Não inclui auth.php, sessão
//  nem config.php: as páginas precisam abrir para qualquer visitante,
//  inclusive os revisores da Meta.
// ══════════════════════════════════════════════════════════════════════

const PUBLICO_EMPRESA    = 'DOM BAG LTDA';
const PUBLICO_CNPJ       = '48.253.128/0001-93';
const PUBLICO_ENDERECO   = 'Rua José Bonifácio, 65, Sala B, Centro, Bariri/SP, CEP 17250-085';
const PUBLICO_EMAIL      = 'joao@dombag.com.br';
const PUBLICO_ATUALIZADO = '1º de dezembro de 2026';

function publicoTopo(string $titulo, string $descricao): void
{
    header('Content-Type: text/html; charset=utf-8');
    $t = htmlspecialchars($titulo, ENT_QUOTES, 'UTF-8');
    $d = htmlspecialchars($descricao, ENT_QUOTES, 'UTF-8');
    ?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= $t ?> | <?= PUBLICO_EMPRESA ?></title>
<meta name="description" content="<?= $d ?>">
<style>
  @font-face{font-family:'Encode Sans';src:url('/public/fonts/EncodeSans-Regular.ttf') format('truetype');font-weight:400;font-display:swap;}
@font-face{font-family:'Encode Sans';src:url('/public/fonts/EncodeSans-SemiBold.ttf') format('truetype');font-weight:600;font-display:swap;}
@font-face{font-family:'Encode Sans';src:url('/public/fonts/EncodeSans-Bold.ttf') format('truetype');font-weight:700 900;font-display:swap;}
@font-face{font-family:'Encode Sans SemiExpanded';src:url('/public/fonts/EncodeSansSemiExpanded-ExtraBold.ttf') format('truetype');font-weight:700 900;font-display:swap;}
  :root { --fundo:#f3f6fb; --papel:#ffffff; --texto:#14213d; --suave:#55627a; --borda:#dbe2ee; --destaque:#324A78; --tinta:rgba(50,74,120,.08); }
  @media (prefers-color-scheme: dark) {
    :root { --fundo:#172440; --papel:#1f3156; --texto:#eef2f8; --suave:#93a5c4; --borda:#2c4470; --destaque:#0CB7F2; --tinta:rgba(12,183,242,.10); }
  }
  * { box-sizing: border-box; }
  body { margin:0; background:var(--fundo); color:var(--texto); font-family:'Encode Sans','Segoe UI', system-ui, -apple-system, Roboto, Arial, sans-serif; font-size:16px; line-height:1.65; }
  .topo { background:var(--papel); border-bottom:1px solid var(--borda); }
  .topo-in, main, .rodape-in { max-width:820px; margin:0 auto; padding:0 16px; }
  .topo-in { display:flex; align-items:center; justify-content:space-between; gap:12px; min-height:60px; flex-wrap:wrap; }
  .marca { font-weight:800; letter-spacing:.04em; color:var(--texto); text-decoration:none; }
  .topo nav { display:flex; gap:4px; flex-wrap:wrap; }
  .topo nav a { color:var(--suave); text-decoration:none; font-size:14px; padding:10px 12px; border-radius:8px; }
  .topo nav a:hover, .topo nav a[aria-current] { color:var(--destaque); background:var(--tinta); }
  main { padding-top:28px; padding-bottom:40px; }
  article { background:var(--papel); border:1px solid var(--borda); border-radius:12px; padding:28px 32px; overflow-wrap:anywhere; }
  h1, h2 { font-family:'Encode Sans SemiExpanded','Encode Sans',sans-serif; }
  .topo { border-top:4px solid #324A78; }
  .marca img { display:block; height:30px; width:auto; }
  h1 { font-size:26px; line-height:1.25; margin:0 0 6px; }
  .atualizado { color:var(--suave); font-size:14px; margin:0 0 24px; }
  h2 { font-size:19px; margin:32px 0 8px; padding-top:4px; scroll-margin-top:16px; }
  h3 { font-size:16px; margin:20px 0 6px; }
  p, ul, ol { margin:0 0 12px; }
  ul, ol { padding-left:22px; }
  li { margin-bottom:6px; }
  a { color:var(--destaque); }
  .caixa { border-left:4px solid var(--destaque); background:var(--tinta); padding:12px 16px; border-radius:0 8px 8px 0; margin:12px 0 16px; }
  .rodape { border-top:1px solid var(--borda); background:var(--papel); color:var(--suave); font-size:13.5px; }
  .rodape-in { padding-top:18px; padding-bottom:22px; text-align:center; }
  .rodape a { color:var(--suave); }
  @media (max-width:600px) {
    article { padding:20px 16px; border-radius:10px; }
    h1 { font-size:22px; }
    main { padding-top:16px; }
  }
</style>
</head>
<body>
<header class="topo">
  <div class="topo-in">
    <a class="marca" href="/login" title="<?= PUBLICO_EMPRESA ?>">
      <picture>
        <source srcset="/public/img/marca/logo-horizontal-branco.png" media="(prefers-color-scheme: dark)">
        <img src="/public/img/marca/logo-horizontal.png" width="153" height="30" alt="<?= PUBLICO_EMPRESA ?>">
      </picture>
    </a>
    <nav aria-label="Páginas legais">
      <a href="/privacidade"<?= $titulo === 'Política de Privacidade' ? ' aria-current="page"' : '' ?>>Privacidade</a>
      <a href="/termos"<?= $titulo === 'Termos de Serviço' ? ' aria-current="page"' : '' ?>>Termos de Serviço</a>
    </nav>
  </div>
</header>
<main>
<article>
  <h1><?= $t ?></h1>
  <p class="atualizado">Última atualização: <?= PUBLICO_ATUALIZADO ?></p>
<?php
}

function publicoRodape(): void
{
    ?>
</article>
</main>
<footer class="rodape">
  <div class="rodape-in">
    <?= PUBLICO_EMPRESA ?> — CNPJ <?= PUBLICO_CNPJ ?><br>
    <?= PUBLICO_ENDERECO ?><br>
    Contato: <a href="mailto:<?= PUBLICO_EMAIL ?>"><?= PUBLICO_EMAIL ?></a>
    · <a href="/privacidade">Política de Privacidade</a> · <a href="/termos">Termos de Serviço</a>
  </div>
</footer>
</body>
</html>
<?php
}
