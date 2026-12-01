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
  :root { --fundo:#f5f7fb; --papel:#ffffff; --texto:#1c2533; --suave:#5b6779; --borda:#dfe4ec; --destaque:#1f4fbf; }
  @media (prefers-color-scheme: dark) {
    :root { --fundo:#0d1726; --papel:#13213a; --texto:#e6ebf3; --suave:#9aa8bd; --borda:#24364f; --destaque:#7db3ff; }
  }
  * { box-sizing: border-box; }
  body { margin:0; background:var(--fundo); color:var(--texto); font-family:'Segoe UI', system-ui, -apple-system, Roboto, Arial, sans-serif; font-size:16px; line-height:1.65; }
  .topo { background:var(--papel); border-bottom:1px solid var(--borda); }
  .topo-in, main, .rodape-in { max-width:820px; margin:0 auto; padding:0 16px; }
  .topo-in { display:flex; align-items:center; justify-content:space-between; gap:12px; min-height:60px; flex-wrap:wrap; }
  .marca { font-weight:800; letter-spacing:.04em; color:var(--texto); text-decoration:none; }
  .topo nav { display:flex; gap:4px; flex-wrap:wrap; }
  .topo nav a { color:var(--suave); text-decoration:none; font-size:14px; padding:10px 12px; border-radius:8px; }
  .topo nav a:hover, .topo nav a[aria-current] { color:var(--destaque); background:rgba(31,79,191,.08); }
  main { padding-top:28px; padding-bottom:40px; }
  article { background:var(--papel); border:1px solid var(--borda); border-radius:12px; padding:28px 32px; overflow-wrap:anywhere; }
  h1 { font-size:26px; line-height:1.25; margin:0 0 6px; }
  .atualizado { color:var(--suave); font-size:14px; margin:0 0 24px; }
  h2 { font-size:19px; margin:32px 0 8px; padding-top:4px; scroll-margin-top:16px; }
  h3 { font-size:16px; margin:20px 0 6px; }
  p, ul, ol { margin:0 0 12px; }
  ul, ol { padding-left:22px; }
  li { margin-bottom:6px; }
  a { color:var(--destaque); }
  .caixa { border-left:4px solid var(--destaque); background:rgba(31,79,191,.06); padding:12px 16px; border-radius:0 8px 8px 0; margin:12px 0 16px; }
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
    <a class="marca" href="/login"><?= PUBLICO_EMPRESA ?></a>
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
