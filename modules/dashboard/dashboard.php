<?php
// ══════════════════════════════════════════════════════════════════════
//  DOMBAG — Dashboard (Painel de Controle)
//
//  Inteiramente modular: cada widget é um arquivo em widgets/ e chega pela
//  api.php numa requisição própria. Esta página só monta a grade com o
//  layout do usuário (ordem e tamanho) e o dashboard.js preenche cada bloco.
//  Tudo é clicável: KPI, linha de lista, pílula e barra de gráfico abrem a
//  tela de origem já filtrada.
//
//  Personalizar: botão "Editar painel" (arrastar, mudar tamanho, remover)
//  ou a tela /dashboard/widgets (catálogo para ligar e desligar).
// ══════════════════════════════════════════════════════════════════════
require_once $_SERVER['DOCUMENT_ROOT'] . '/config/config.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/modules/login/auth.php';
require_once __DIR__ . '/dashboard_widgets.php';

$dashUid = usuCodigo();
$dashCatalogo = dashCatalogo();
$dashLayout = array_values(array_filter(dashLayoutDoUsuario($dashUid), fn ($w) => dashWidgetPermitido($w['k'], $dashUid)));
$dashAviso = dashAvisoDefeitosAtivo($dashUid);

function dashE($v): string { return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); }
?>
<!DOCTYPE html>
<html lang="pt-br" data-theme="<?= dashE(dombagTema()) ?>">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Dashboard | DOMBAG</title>
  <link rel="stylesheet" href="/public/css/unified_admin.css?v=20261210">
  <link rel="stylesheet" href="/public/css/dashboard.css?v=20261222b">
  <?php require_once $_SERVER['DOCUMENT_ROOT'] . '/shared/app_icone.php'; appHeadTags(); ?>
  <script src="https://cdnjs.cloudflare.com/ajax/libs/Chart.js/4.4.1/chart.umd.min.js"></script>
</head>
<body>
<div class="app-wrapper">

  <?php include $_SERVER['DOCUMENT_ROOT'] . '/shared/sidebar.php'; ?>

  <div class="main">

    <header class="topbar">
      <div class="topbar-left">
        <div class="page-title">
          <h1>Painel de Controle</h1>
          <p id="topbar-date"></p>
        </div>
      </div>
      <div class="topbar-actions">
        <span class="dw-normal greeting">Olá, <strong><?= dashE(usuNome()) ?></strong></span>
        <button type="button" class="btn-secondary dw-normal" id="dwAtualizar" title="Atualizar todos os widgets">
          <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M21 12a9 9 0 1 1-3-6.7L21 8"/><path d="M21 3v5h-5"/></svg>
          <span class="dw-btn-txt">Atualizar</span>
        </button>
        <button type="button" class="btn-secondary dw-normal" id="dwEditar" title="Reordenar, mudar tamanho e remover widgets">
          <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/></svg>
          <span class="dw-btn-txt">Editar painel</span>
        </button>
        <a href="/dashboard/widgets" class="btn-secondary dw-edicao" style="text-decoration:none;">+ Adicionar widgets</a>
        <button type="button" class="btn-secondary dw-edicao" id="dwCancelar">Cancelar</button>
        <button type="button" class="btn-primary dw-edicao" id="dwConcluir">Salvar painel</button>
        <a href="/logout" class="icon-btn dw-normal" title="Sair" style="text-decoration:none;">
          <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>
        </a>
      </div>
    </header>

    <div class="content">
      <div class="dw-dica dw-edicao">
        Arraste os blocos pela alça (ou use ◀ ▶) para reordenar, escolha o tamanho e remova o que não usa. Depois clique em <b>Salvar painel</b>.
      </div>

      <?php if ($dashAviso): ?><div id="dwAviso" data-w="_aviso"></div><?php endif; ?>

      <?php if (!$dashLayout): ?>
        <div class="panel"><div class="empty-row">Seu painel está vazio. <a href="/dashboard/widgets" style="color:var(--blue-light);">Escolher widgets →</a></div></div>
      <?php endif; ?>

      <div class="dw-grid" id="dwGrid">
        <?php foreach ($dashLayout as $dwItem):
            $dwDef = $dashCatalogo[$dwItem['k']]; ?>
          <section class="dw dw-t-<?= dashE($dwItem['t']) ?>" data-w="<?= dashE($dwItem['k']) ?>" data-t="<?= dashE($dwItem['t']) ?>"
                   data-refresh="<?= (int) $dwDef['atualizar'] ?>" data-tamanhos="<?= dashE(json_encode($dwDef['tamanhos'])) ?>"
                   aria-label="<?= dashE($dwDef['label']) ?>">
            <div class="dw-ferr">
              <span class="dw-alca" title="Arrastar">⠿</span>
              <span class="dw-nome"><?= dashE($dwDef['label']) ?></span>
              <button type="button" class="dw-mover" data-dir="-1" title="Mover para trás">◀</button>
              <button type="button" class="dw-mover" data-dir="1" title="Mover para frente">▶</button>
              <select class="dw-tam" aria-label="Tamanho">
                <?php foreach ($dwDef['tamanhos'] as $dwT): ?>
                  <option value="<?= dashE($dwT) ?>" <?= $dwT === $dwItem['t'] ? 'selected' : '' ?>><?= dashE(DASH_TAMANHOS[$dwT][0]) ?></option>
                <?php endforeach; ?>
              </select>
              <button type="button" class="dw-remover" title="Remover do painel">✕</button>
            </div>
            <button type="button" class="dw-refresh" title="Atualizar este widget">
              <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><path d="M21 12a9 9 0 1 1-3-6.7L21 8"/><path d="M21 3v5h-5"/></svg>
              <span class="dw-em"></span>
            </button>
            <div class="dw-conteudo"><div class="dw-esqueleto"></div></div>
          </section>
        <?php endforeach; ?>
      </div>
    </div><!-- /content -->

  </div><!-- /main -->
</div><!-- /app-wrapper -->

<script>window.DW_TELAS = <?= json_encode(dashNomesTelas(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) ?>;</script>
<script src="/public/js/ir_para.js?v=20261222"></script>
<script src="/public/js/dashboard.js?v=20261222c"></script>
</body>
</html>
