<?php
// ══════════════════════════════════════════════════════════════
//  DOMBAG — Janela "O que mudou"
//  Incluída no fim de shared/sidebar.php, então aparece na primeira tela que
//  a pessoa abrir depois de uma atualização. Conteúdo: config/novidades.php.
//  Fechar (botão, Esc, clique fora ou um link da lista) grava a versão vista
//  em USUARIOS.USU_NOVIDADES_VISTA pela /api/novidades.
//  Usa $_uri, $_script e sb_can() de sidebar.php.
// ══════════════════════════════════════════════════════════════

require_once $_SERVER['DOCUMENT_ROOT'] . '/config/novidades.php';

$__nv_ultima = novidadesUltima();
$__nv_uri    = $_uri ?? strtok($_SERVER['REQUEST_URI'] ?? '', '?');
$__nv_script = $_script ?? str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');

// Painéis de TV ficam sem ninguém para fechar a janela
$__nv_tela_tv = (bool) preg_match('#^/pcp/(bi|bi-individual|tv)$#', $__nv_uri)
             || (bool) preg_match('#/modules/pcp/(bi_|agendamento_tv)#', $__nv_script);

if (empty($_SESSION['usu_codigo']) || $__nv_ultima === '' || $__nv_tela_tv) {
    return;
}

// A versão vista fica na sessão para não consultar o banco a cada tela
if (!array_key_exists('novidades_vista', $_SESSION)) {
    try {
        $__nv_st = dbPDO()->prepare('SELECT USU_NOVIDADES_VISTA FROM USUARIOS WHERE USU_CODIGO = :c');
        $__nv_st->execute([':c' => (int) $_SESSION['usu_codigo']]);
        $__nv_val = $__nv_st->fetchColumn();
        $_SESSION['novidades_vista'] = is_string($__nv_val) ? $__nv_val : '';
    } catch (Throwable) {
        return; // coluna ainda não criada: tenta de novo na próxima tela
    }
}
$__nv_vista = (string) $_SESSION['novidades_vista'];

if (strcmp($__nv_vista, $__nv_ultima) >= 0) {
    return;
}

$__nv_pode  = function_exists('sb_can') ? 'sb_can' : static fn (): bool => false;
$__nv_lista = novidadesPendentes($__nv_vista, $__nv_pode);
if (!$__nv_lista) {
    // Nada que esta pessoa possa ver: não procura de novo nesta sessão
    $_SESSION['novidades_vista'] = $__nv_ultima;
    return;
}

if (empty($_SESSION['novidades_csrf'])) {
    $_SESSION['novidades_csrf'] = bin2hex(random_bytes(32));
}
$__nv_h = static fn (string $t): string => htmlspecialchars($t, ENT_QUOTES, 'UTF-8');
$__nv_varias = count($__nv_lista) > 1;

// Resumo do topo: quantos itens de cada tipo ("2 novidades · 1 melhoria")
$__nv_conta = [];
foreach ($__nv_lista as $__nv_v) {
    foreach ($__nv_v['itens'] as $__nv_i) {
        $__nv_conta[$__nv_i['tipo']] = ($__nv_conta[$__nv_i['tipo']] ?? 0) + 1;
    }
}
$__nv_plural = ['novo' => ['novidade', 'novidades'], 'melhoria' => ['melhoria', 'melhorias'], 'correcao' => ['correção', 'correções']];
// Ícone de cada tipo (conteúdo do <svg>)
$__nv_icone = [
    'novo'     => '<path d="M12 3l1.9 5.1L19 10l-5.1 1.9L12 17l-1.9-5.1L5 10l5.1-1.9z"/><path d="M19 15l.8 2.2L22 18l-2.2.8L19 21l-.8-2.2L16 18l2.2-.8z"/>',
    'melhoria' => '<polyline points="22 7 13.5 15.5 8.5 10.5 2 17"/><polyline points="16 7 22 7 22 13"/>',
    'correcao' => '<path d="M14.7 6.3a1 1 0 0 0 0 1.4l1.6 1.6a1 1 0 0 0 1.4 0l3.77-3.77a6 6 0 0 1-7.94 7.94l-6.91 6.91a2.12 2.12 0 0 1-3-3l6.91-6.91a6 6 0 0 1 7.94-7.94l-3.76 3.76z"/>',
];
$__nv_n = 0; // ordem dos itens, para a entrada em sequência
?>
<style>
  .nv-fundo {
    position: fixed; inset: 0; z-index: 9500; display: flex; align-items: center; justify-content: center;
    padding: 16px; background: rgba(4,10,24,.62); backdrop-filter: blur(4px);
    animation: nv-entra .2s ease-out both;
  }
  .nv-janela {
    position: relative; display: flex; flex-direction: column; width: 100%; max-width: 600px; max-height: calc(100vh - 32px);
    background: var(--modal-bg, #152845); color: var(--text-primary); border: 1px solid var(--border);
    border-radius: 18px; box-shadow: 0 30px 80px rgba(0,0,0,.45), 0 0 0 1px rgba(255,255,255,.03) inset;
    overflow: hidden; animation: nv-sobe .32s cubic-bezier(.2,.8,.2,1) both;
  }

  /* Topo em destaque */
  .nv-topo {
    position: relative; flex-shrink: 0; padding: 26px 64px 22px 26px; overflow: hidden;
    background:
      radial-gradient(120% 140% at 100% 0%, rgba(0,201,167,.22) 0%, transparent 55%),
      linear-gradient(135deg, rgba(45,106,255,.28) 0%, rgba(45,106,255,.08) 60%, transparent 100%);
    border-bottom: 1px solid var(--border);
  }
  .nv-topo::after {
    content: ''; position: absolute; right: -40px; bottom: -60px; width: 180px; height: 180px; border-radius: 50%;
    border: 24px solid rgba(45,106,255,.10); pointer-events: none;
  }
  .nv-selo {
    display: inline-flex; align-items: center; gap: 7px; padding: 4px 10px 4px 6px; border-radius: 999px;
    background: rgba(45,106,255,.16); color: var(--blue-light); font-size: 11px; font-weight: 700; letter-spacing: .8px; text-transform: uppercase;
  }
  .nv-selo span { display: flex; width: 20px; height: 20px; border-radius: 50%; align-items: center; justify-content: center;
                  background: var(--blue-light); color: #fff; }
  .nv-topo h2 { position: relative; z-index: 1; margin-top: 12px; font-size: 22px; line-height: 1.25; font-weight: 750; letter-spacing: -.3px; }
  .nv-resumo { position: relative; z-index: 1; display: flex; flex-wrap: wrap; gap: 6px; margin-top: 12px; }
  .nv-resumo span {
    display: inline-flex; align-items: center; gap: 6px; padding: 3px 10px; border-radius: 999px; font-size: 12px; font-weight: 600;
    background: rgba(127,140,160,.14); color: var(--text-muted);
  }
  .nv-resumo i { width: 7px; height: 7px; border-radius: 50%; background: currentColor; }
  .nv-resumo .nv-r-novo     { color: var(--teal); background: rgba(0,201,167,.12); }
  .nv-resumo .nv-r-melhoria { color: var(--blue-light); background: rgba(45,106,255,.12); }
  .nv-resumo .nv-r-correcao { color: var(--amber); background: rgba(245,158,11,.13); }
  .nv-fechar {
    position: absolute; top: 14px; right: 14px; z-index: 2; width: 38px; height: 38px; border-radius: 10px; border: 0; cursor: pointer;
    display: flex; align-items: center; justify-content: center; background: rgba(127,140,160,.12); color: var(--text-muted);
  }
  .nv-fechar:hover { background: rgba(127,140,160,.22); color: var(--text-primary); }

  /* Lista */
  .nv-lista { flex: 1 1 auto; overflow-y: auto; padding: 14px 22px 10px; -webkit-overflow-scrolling: touch; }
  .nv-versao + .nv-versao { margin-top: 10px; }
  .nv-versao h3 {
    display: flex; align-items: center; gap: 10px; padding: 8px 2px 8px; font-size: 12px; font-weight: 600; color: var(--text-muted);
  }
  .nv-versao h3 b { color: var(--text-primary); font-weight: 700; }
  .nv-versao h3::after { content: ''; flex: 1; height: 1px; background: var(--border); }
  .nv-item {
    display: flex; align-items: flex-start; gap: 14px; padding: 13px 14px; margin-bottom: 8px; border-radius: 12px;
    background: var(--card-bg, rgba(255,255,255,.03)); border: 1px solid var(--border);
    animation: nv-item .35s cubic-bezier(.2,.8,.2,1) both; animation-delay: calc(80ms + var(--i, 0) * 55ms);
    transition: border-color .15s, transform .15s;
  }
  .nv-item:hover { border-color: rgba(45,106,255,.35); }
  .nv-ico { flex-shrink: 0; width: 36px; height: 36px; border-radius: 10px; display: flex; align-items: center; justify-content: center; }
  .nv-ico-novo     { background: rgba(0,201,167,.14);  color: var(--teal); }
  .nv-ico-melhoria { background: rgba(45,106,255,.15); color: var(--blue-light); }
  .nv-ico-correcao { background: rgba(245,158,11,.15); color: var(--amber); }
  .nv-corpo { flex: 1; min-width: 0; }
  .nv-tipo { display: block; font-size: 10.5px; font-weight: 800; letter-spacing: .9px; text-transform: uppercase; margin-bottom: 3px; }
  .nv-tipo-novo { color: var(--teal); } .nv-tipo-melhoria { color: var(--blue-light); } .nv-tipo-correcao { color: var(--amber); }
  .nv-texto { font-size: 13.5px; line-height: 1.55; color: var(--text-primary); }
  .nv-midia {
    display: block; width: 100%; margin-top: 10px; padding: 0; border: 1px solid var(--border); border-radius: 10px;
    overflow: hidden; background: var(--blue-deep, #0b1628); cursor: zoom-in; position: relative;
  }
  .nv-midia img { display: block; width: 100%; height: auto; max-height: 240px; object-fit: cover; object-position: top center; }
  .nv-midia::after {
    content: 'Ampliar'; position: absolute; right: 8px; bottom: 8px; padding: 3px 9px; border-radius: 6px;
    font-size: 11px; font-weight: 700; color: #fff; background: rgba(4,10,24,.7); opacity: 0; transition: opacity .15s;
  }
  .nv-midia:hover::after, .nv-midia:focus-visible::after { opacity: 1; }
  .nv-zoom {
    position: fixed; inset: 0; z-index: 9600; display: flex; align-items: center; justify-content: center; padding: 20px;
    background: rgba(4,10,24,.88); cursor: zoom-out; animation: nv-entra .15s ease-out both;
  }
  .nv-zoom img { max-width: min(1100px, 100%); max-height: 100%; border-radius: 12px; box-shadow: 0 20px 60px rgba(0,0,0,.6); }
  .nv-abrir {
    display: inline-flex; align-items: center; gap: 5px; margin-top: 8px; padding: 5px 11px; border-radius: 8px;
    font-size: 12.5px; font-weight: 600; text-decoration: none; color: var(--blue-light); background: rgba(45,106,255,.10);
  }
  .nv-abrir:hover { background: rgba(45,106,255,.18); }
  .nv-abrir svg { transition: transform .15s; }
  .nv-abrir:hover svg { transform: translateX(2px); }

  /* Rodapé */
  .nv-acoes {
    display: flex; flex-shrink: 0; gap: 10px; justify-content: flex-end; align-items: center;
    padding: 14px 22px 18px; border-top: 1px solid var(--border);
  }
  .nv-acoes a { margin-right: auto; font-size: 13px; color: var(--text-muted); text-underline-offset: 3px; }
  .nv-acoes a:hover { color: var(--text-primary); }
  .nv-acoes button {
    min-height: 42px; padding: 0 26px; border: 0; border-radius: 10px; cursor: pointer;
    background: linear-gradient(135deg, var(--blue-light), var(--blue-accent)); color: #fff;
    font-size: 14px; font-weight: 700; font-family: inherit; box-shadow: 0 6px 18px rgba(45,106,255,.35);
    transition: transform .15s, box-shadow .15s;
  }
  .nv-acoes button:hover { transform: translateY(-1px); box-shadow: 0 10px 24px rgba(45,106,255,.45); }
  .nv-janela :focus-visible { outline: 2px solid var(--blue-light); outline-offset: 2px; }

  @keyframes nv-entra { from { opacity: 0; } }
  @keyframes nv-sobe  { from { opacity: 0; transform: translateY(18px) scale(.97); } }
  @keyframes nv-item  { from { opacity: 0; transform: translateY(8px); } }
  @media (max-width: 520px) {
    .nv-fundo { align-items: flex-end; padding: 0; }
    .nv-janela { max-width: none; max-height: 90vh; border-radius: 18px 18px 0 0; }
    .nv-topo { padding: 22px 60px 18px 18px; }
    .nv-topo h2 { font-size: 19px; }
    .nv-lista { padding: 12px 14px 8px; }
    .nv-item { gap: 12px; padding: 12px; }
    .nv-acoes { flex-direction: column-reverse; align-items: stretch; padding: 12px 16px 18px; }
    .nv-acoes a { margin: 0; text-align: center; padding: 10px 0; }
    .nv-acoes button { min-height: 48px; }
    .nv-fechar { width: 44px; height: 44px; top: 10px; right: 10px; }
  }
  @media (prefers-reduced-motion: reduce) { .nv-fundo, .nv-janela, .nv-item { animation: none; } }
</style>

<div class="nv-fundo" id="nvFundo"
     data-csrf="<?= $__nv_h($_SESSION['novidades_csrf']) ?>"
     data-versao="<?= $__nv_h($__nv_lista[0]['versao']) ?>">
  <div class="nv-janela" role="dialog" aria-modal="true" aria-labelledby="nvTitulo">
    <div class="nv-topo">
      <button type="button" class="nv-fechar" id="nvFechar" aria-label="Fechar">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
      </button>
      <div class="nv-selo">
        <span><svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3l1.9 5.1L19 10l-5.1 1.9L12 17l-1.9-5.1L5 10l5.1-1.9z"/></svg></span>
        <?= $__nv_varias ? count($__nv_lista) . ' atualizações' : 'Atualização de ' . $__nv_h($__nv_lista[0]['data']) ?>
      </div>
      <h2 id="nvTitulo"><?= $__nv_varias ? 'O que mudou desde a sua última visita' : $__nv_h($__nv_lista[0]['titulo'] ?: 'O que mudou') ?></h2>
      <div class="nv-resumo">
        <?php foreach (['novo', 'melhoria', 'correcao'] as $__nv_t): if (empty($__nv_conta[$__nv_t])) continue; ?>
          <span class="nv-r-<?= $__nv_t ?>"><i></i><?= $__nv_conta[$__nv_t] ?> <?= $__nv_plural[$__nv_t][$__nv_conta[$__nv_t] > 1 ? 1 : 0] ?></span>
        <?php endforeach; ?>
      </div>
    </div>

    <div class="nv-lista">
      <?php foreach ($__nv_lista as $__nv_v): ?>
        <section class="nv-versao">
          <?php if ($__nv_varias): ?>
            <h3><span><b><?= $__nv_h($__nv_v['data']) ?></b><?= $__nv_v['titulo'] !== '' ? ' · ' . $__nv_h($__nv_v['titulo']) : '' ?></span></h3>
          <?php endif; ?>
          <?php foreach ($__nv_v['itens'] as $__nv_i): $__nv_t = $__nv_h($__nv_i['tipo']); ?>
            <div class="nv-item" style="--i:<?= $__nv_n++ ?>">
              <span class="nv-ico nv-ico-<?= $__nv_t ?>" aria-hidden="true">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><?= $__nv_icone[$__nv_i['tipo']] ?? $__nv_icone['novo'] ?></svg>
              </span>
              <div class="nv-corpo">
                <span class="nv-tipo nv-tipo-<?= $__nv_t ?>"><?= $__nv_h($__nv_i['rotulo']) ?></span>
                <div class="nv-texto"><?= $__nv_h($__nv_i['texto']) ?></div>
                <?php if (!empty($__nv_i['midia'])): ?>
                  <button type="button" class="nv-midia" data-nv-zoom="<?= $__nv_h($__nv_i['midia']) ?>" aria-label="Ampliar demonstração">
                    <img src="<?= $__nv_h($__nv_i['midia']) ?>" alt="Demonstração: <?= $__nv_h($__nv_i['texto']) ?>" loading="lazy">
                  </button>
                <?php endif; ?>
                <?php if ($__nv_i['href'] !== null && $__nv_i['href'] !== $__nv_uri): ?>
                  <a class="nv-abrir" href="<?= $__nv_h($__nv_i['href']) ?>" data-nv-fecha>Abrir
                    <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><line x1="5" y1="12" x2="19" y2="12"/><polyline points="12 5 19 12 12 19"/></svg>
                  </a>
                <?php endif; ?>
              </div>
            </div>
          <?php endforeach; ?>
        </section>
      <?php endforeach; ?>
    </div>

    <div class="nv-acoes">
      <a href="/documentacao#novidades" data-nv-fecha>Ver todas as novidades</a>
      <button type="button" id="nvOk">Entendi</button>
    </div>
  </div>
</div>

<script>
(function () {
  var fundo = document.getElementById('nvFundo');
  if (!fundo) return;
  var anterior = document.activeElement;
  var gravado = false;

  function gravar() {
    if (gravado) return;
    gravado = true;
    var dados = new URLSearchParams({ csrf: fundo.dataset.csrf, versao: fundo.dataset.versao });
    // keepalive: continua enviando mesmo se a pessoa sair da tela por um link da lista
    fetch('/api/novidades', { method: 'POST', body: dados, credentials: 'same-origin', keepalive: true })
      .catch(function () {});
  }
  function fechar() {
    gravar();
    fundo.remove();
    document.removeEventListener('keydown', teclas, true);
    if (anterior && anterior.focus) anterior.focus();
  }
  // GIF ampliado por cima da janela; Esc ou clique fecha só a ampliação
  var zoom = null;
  function fecharZoom() { if (zoom) { zoom.remove(); zoom = null; } }
  fundo.querySelectorAll('[data-nv-zoom]').forEach(function (b) {
    b.addEventListener('click', function () {
      zoom = document.createElement('div');
      zoom.className = 'nv-zoom';
      var img = document.createElement('img');
      img.src = b.dataset.nvZoom;
      img.alt = b.querySelector('img').alt;
      zoom.appendChild(img);
      zoom.addEventListener('click', fecharZoom);
      document.body.appendChild(zoom);
    });
  });
  function teclas(e) {
    if (e.key === 'Escape' && zoom) { e.preventDefault(); fecharZoom(); return; }
    if (e.key === 'Escape') { e.preventDefault(); fechar(); return; }
    if (e.key !== 'Tab') return;
    // Mantém o Tab dentro da janela
    var focaveis = fundo.querySelectorAll('a[href], button');
    var primeiro = focaveis[0], ultimo = focaveis[focaveis.length - 1];
    if (e.shiftKey && document.activeElement === primeiro) { e.preventDefault(); ultimo.focus(); }
    else if (!e.shiftKey && document.activeElement === ultimo) { e.preventDefault(); primeiro.focus(); }
  }

  document.getElementById('nvOk').addEventListener('click', fechar);
  document.getElementById('nvFechar').addEventListener('click', fechar);
  fundo.addEventListener('click', function (e) { if (e.target === fundo) fechar(); });
  fundo.querySelectorAll('[data-nv-fecha]').forEach(function (a) { a.addEventListener('click', gravar); });
  document.addEventListener('keydown', teclas, true);
  document.getElementById('nvOk').focus();
}());
</script>
