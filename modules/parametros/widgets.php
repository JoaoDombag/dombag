<?php
declare(strict_types=1);
require_once $_SERVER['DOCUMENT_ROOT'] . '/config/config.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/modules/login/auth.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/modules/dashboard/dashboard_widgets.php';

// ══════════════════════════════════════════════════════════════════════════════
//  DOMBAG — Widgets do Dashboard (preferências pessoais de cada usuário)
//  O catálogo, as permissões e o armazenamento ficam em dashboard_widgets.php.
// ══════════════════════════════════════════════════════════════════════════════

$uid = (int)($_SESSION['usu_codigo'] ?? 0);

function widgetPermitido(string $key): bool {
    global $uid;
    return dashWidgetPermitido($key, $uid);
}

// ── Definição de todos os widgets disponíveis ─────────────────────────────────
$todosWidgets = [];
foreach (DASH_WIDGETS as $k => $d) {
    $todosWidgets[] = ['key' => $k, 'label' => $d['label'], 'desc' => $d['desc'], 'icon' => $d['icon']];
}

$activos = dashWidgetsDoUsuario($uid);

// Aviso de defeitos pendentes: a pessoa só escolhe se o admin deixou ("escolhe")
$avisoPermitido = dashAvisoDefeitosPermitido($uid);
$avisoRegra     = dashAvisoRegra($uid);
$avisoLigado    = dashAvisoPreferencia($uid);
$msg     = '';
$msgType = '';

// ── POST: salvar (PRG — F5 não reenvia) ───────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $allKeys  = array_column($todosWidgets, 'key');
    $checked  = array_keys(array_filter($_POST['widget'] ?? [], fn($v) => $v === '1'));
    // Respeita a ordem do drag-and-drop se enviada
    $orderRaw = json_decode($_POST['order'] ?? '[]', true);
    $order    = (is_array($orderRaw) && count($orderRaw)) ? $orderRaw : $allKeys;
    if (isset($_POST['restaurar'])) {
        $novosActivos = DASH_WIDGETS_PADRAO;
    } else {
        // Só keys válidas, na ordem do drag, apenas as marcadas
        $novosActivos = array_values(array_filter(
            $order,
            fn($k) => in_array($k, $checked, true) && in_array($k, $allKeys, true)
        ));
    }

    try {
        dashSalvarWidgets($uid, $novosActivos);
        if ($avisoPermitido && $avisoRegra === 'escolhe') {
            dashSalvarAvisoPreferencia($uid, !isset($_POST['restaurar']) && ($_POST['aviso_defeitos'] ?? '') === '1');
        }
        $_SESSION['widgets_flash'] = 'Preferências salvas com sucesso.';
        header('Location: /dashboard/widgets');
        exit;
    } catch (Throwable $e) {
        $msg     = 'Erro ao salvar: ' . $e->getMessage();
        $msgType = 'err';
    }
} elseif (!empty($_SESSION['widgets_flash'])) {
    $msg     = $_SESSION['widgets_flash'];
    $msgType = 'ok';
    unset($_SESSION['widgets_flash']);
}

function esc($v): string { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
?>
<!DOCTYPE html>
<html lang="pt-br" data-theme="<?= htmlspecialchars(dombagTema()) ?>">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Widgets do Dashboard | DOMBAG</title>
<link rel="stylesheet" href="/public/css/unified_admin.css?v=20261210">
<?php require_once $_SERVER['DOCUMENT_ROOT'] . '/shared/app_icone.php'; appHeadTags(); ?>
<style>
.tip { font-size:12px; color:var(--text-muted); margin-bottom:20px; line-height:1.6; }

.widgets-grid {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(280px, 1fr));
  gap: 12px;
}

.widget-card {
  background: var(--card-bg);
  border: 1px solid var(--border);
  border-radius: var(--radius);
  padding: 16px 18px;
  display: flex;
  align-items: center;
  gap: 14px;
  cursor: pointer;
  transition: border-color .15s, background .15s;
  user-select: none;
}
.widget-card:hover { background: var(--card-hover); }
.widget-card.active { border-color: rgba(12,183,242,.45); }
.widget-card.inactive { opacity: .55; }

.widget-icon {
  width: 38px; height: 38px;
  border-radius: 9px;
  background: rgba(12,183,242,.1);
  display: flex; align-items: center; justify-content: center;
  flex-shrink: 0;
  color: var(--blue-light);
  transition: background .15s;
}
.widget-card.active .widget-icon { background: rgba(12,183,242,.18); }

.widget-info { flex: 1; min-width: 0; }
.widget-label { font-size: 13px; font-weight: 600; color: var(--text-primary); }
.widget-desc  { font-size: 11.5px; color: var(--text-muted); margin-top: 3px; line-height: 1.4; }

/* Toggle igual ao menus_ativos */
.widget-toggle { position: relative; display: inline-flex; align-items: center; flex-shrink: 0; }
.widget-toggle input[type=checkbox] { position: absolute; opacity: 0; width: 0; height: 0; }
.toggle-track {
  width: 36px; height: 20px; border-radius: 999px;
  background: rgba(255,255,255,.08); border: 1px solid var(--border);
  transition: background .2s, border-color .2s;
  display: flex; align-items: center; padding: 2px;
}
.toggle-thumb {
  width: 14px; height: 14px; border-radius: 999px;
  background: var(--text-muted); transition: transform .2s, background .2s;
}
.widget-toggle input:checked + .toggle-track { background: rgba(12,183,242,.25); border-color: rgba(12,183,242,.5); }
.widget-toggle input:checked + .toggle-track .toggle-thumb { transform: translateX(16px); background: #0cb7f2; }

/* Drag handle */
.drag-handle { display:flex; align-items:center; color:var(--text-muted); cursor:grab; padding:0 4px 0 0; flex-shrink:0; opacity:.45; transition:opacity .15s; }
.widget-card:hover .drag-handle { opacity:.8; }
.widget-card.bloqueado { opacity:.35; cursor:not-allowed; }
.widget-card.bloqueado:hover { background: var(--card-bg); }
.widget-card.bloqueado .drag-handle { display:none; }
.widget-card.dragging { opacity:.4; border-style:dashed; }
.widget-card.drag-over { border-color:rgba(12,183,242,.6); background:var(--card-hover); }

@media(max-width:600px) { .widgets-grid { grid-template-columns: 1fr; } }

.sec-titulo { font-size:11px; font-weight:700; text-transform:uppercase; letter-spacing:.06em; color:var(--text-muted); margin:0 2px 10px; }
.aviso-card { margin-bottom:24px; max-width:640px; }
.aviso-card .widget-icon { background:rgba(240,166,56,.12); color:var(--amber, #f0a638); }
.aviso-regra { font-size:10.5px; font-weight:600; color:var(--text-muted); white-space:nowrap; flex-shrink:0; text-align:right; }
</style>
</head>
<body>
<div class="app-wrapper">
  <?php include $_SERVER['DOCUMENT_ROOT'] . '/shared/sidebar.php'; ?>

  <div class="main">
    <header class="topbar">
      <div class="topbar-left">
        <div class="page-title">
          <h1>Widgets do Dashboard</h1>
          <p>Escolha o que aparece no seu painel de controle</p>
        </div>
      </div>
      <div class="topbar-actions">
        <button type="button" class="btn-secondary" onclick="toggleTodos(true)">Ativar todos</button>
        <button type="button" class="btn-secondary" onclick="toggleTodos(false)">Desativar todos</button>
        <button type="submit" form="formWidgets" name="restaurar" value="1" class="btn-secondary" title="Volta para os widgets de produção e saída">Restaurar padrão</button>
        <button type="submit" form="formWidgets" class="btn-primary">
          <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round">
            <path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z"/>
            <polyline points="17 21 17 13 7 13"/><polyline points="7 3 7 8 15 8"/>
          </svg>
          Salvar
        </button>
      </div>
    </header>

    <div class="content">

      <?php if ($msg): ?>
      <div class="alert <?= $msgType === 'ok' ? 'alert-ok' : 'alert-err' ?>" id="alertMsg">
        <?= $msgType === 'ok'
          ? '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"><polyline points="20 6 9 17 4 12"/></svg>'
          : '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>'
        ?>
        <?= esc($msg) ?>
      </div>
      <?php endif; ?>

      <p class="tip">
        As preferências são pessoais — cada usuário configura o seu próprio dashboard.<br>
        Clique num card para ativar ou desativar o widget correspondente.
      </p>

      <form method="POST" id="formWidgets">
        <input type="hidden" name="order" id="orderInput" value="<?= esc(json_encode(array_column($todosWidgets, 'key'))) ?>">

        <?php if ($avisoPermitido):
            $avisoEscolhe = $avisoRegra === 'escolhe';
            $avisoOn = $avisoEscolhe ? $avisoLigado : $avisoRegra === 'sempre'; ?>
        <div class="sec-titulo">Avisos</div>
        <div class="widget-card aviso-card <?= $avisoOn ? 'active' : 'inactive' ?> <?= $avisoEscolhe ? '' : 'bloqueado' ?>"
             <?= $avisoEscolhe ? 'onclick="toggleWidget(this)"' : '' ?>>
          <div class="widget-icon">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M10.29 3.86 1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
          </div>
          <div class="widget-info">
            <div class="widget-label">Defeitos aguardando correção</div>
            <div class="widget-desc">Aviso no topo do Dashboard quando há bags com defeito sem correção finalizada, com as O.Ps e link para o Relatório de Defeitos. Vem desligado.</div>
          </div>
          <?php if ($avisoEscolhe): ?>
          <label class="widget-toggle" onclick="event.stopPropagation()">
            <input type="checkbox" name="aviso_defeitos" value="1" <?= $avisoOn ? 'checked' : '' ?> onchange="syncCard(this)">
            <span class="toggle-track"><span class="toggle-thumb"></span></span>
          </label>
          <?php else: ?>
          <span class="aviso-regra" title="Definido pelo administrador em Parâmetros do Sistema, aba Avisos"><?= $avisoOn ? 'Sempre ligado' : 'Desligado' ?><br>pelo administrador</span>
          <?php endif; ?>
        </div>
        <div class="sec-titulo">Widgets</div>
        <?php endif; ?>
        <div class="widgets-grid" id="widgetsGrid">
          <?php
          // Exibe na ordem salva (ativos primeiro), depois os inativos
          $allKeys = array_column($todosWidgets, 'key');
          $todosByKey = array_column($todosWidgets, null, 'key');
          $ordered = array_merge(
              array_filter(array_map(fn($k) => $todosByKey[$k] ?? null, $activos)),
              array_filter($todosWidgets, fn($w) => !in_array($w['key'], $activos, true))
          );
          foreach ($ordered as $w):
            $on      = in_array($w['key'], $activos, true);
            $bloq    = !widgetPermitido($w['key']);
          ?>
          <div class="widget-card <?= $on && !$bloq ? 'active' : 'inactive' ?> <?= $bloq ? 'bloqueado' : '' ?>"
               data-key="<?= esc($w['key']) ?>"
               draggable="<?= $bloq ? 'false' : 'true' ?>"
               <?= $bloq ? '' : 'onclick="toggleWidget(this)"' ?>>
            <span class="drag-handle" onclick="event.stopPropagation()" title="Arrastar para reordenar">
              <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="9" cy="5" r="1" fill="currentColor"/><circle cx="15" cy="5" r="1" fill="currentColor"/><circle cx="9" cy="12" r="1" fill="currentColor"/><circle cx="15" cy="12" r="1" fill="currentColor"/><circle cx="9" cy="19" r="1" fill="currentColor"/><circle cx="15" cy="19" r="1" fill="currentColor"/></svg>
            </span>
            <div class="widget-icon">
              <?php if ($bloq): ?>
              <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                <rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/>
              </svg>
              <?php else: ?>
              <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                <?= $w['icon'] ?>
              </svg>
              <?php endif; ?>
            </div>
            <div class="widget-info">
              <div class="widget-label"><?= esc($w['label']) ?></div>
              <div class="widget-desc"><?= $bloq ? 'Sem permissão de acesso.' : esc($w['desc']) ?></div>
            </div>
            <?php if ($bloq): ?>
            <span style="font-size:10px;color:var(--text-muted);white-space:nowrap;flex-shrink:0;">Bloqueado</span>
            <?php else: ?>
            <label class="widget-toggle" onclick="event.stopPropagation()">
              <input type="checkbox"
                     name="widget[<?= esc($w['key']) ?>]"
                     value="1"
                     <?= $on ? 'checked' : '' ?>
                     onchange="syncCard(this)">
              <span class="toggle-track"><span class="toggle-thumb"></span></span>
            </label>
            <?php endif; ?>
          </div>
          <?php endforeach; ?>
        </div>
      </form>

    </div>
  </div>
</div>

<script>
function toggleWidget(card) {
  const chk = card.querySelector('input[type=checkbox]');
  chk.checked = !chk.checked;
  syncCard(chk);
}
function syncCard(chk) {
  const card = chk.closest('.widget-card');
  card.classList.toggle('active',   chk.checked);
  card.classList.toggle('inactive', !chk.checked);
}
function toggleTodos(on) {
  document.querySelectorAll('#widgetsGrid .widget-card').forEach(card => {
    const chk = card.querySelector('input[type=checkbox]');
    if (!chk) return;
    chk.checked = on;
    syncCard(chk);
  });
}

// ── Drag-and-drop para reordenar ──────────────────
(function() {
  const grid = document.getElementById('widgetsGrid');
  let dragged = null;

  grid.addEventListener('dragstart', e => {
    dragged = e.target.closest('.widget-card');
    if (!dragged) return;
    dragged.classList.add('dragging');
    e.dataTransfer.effectAllowed = 'move';
  });
  grid.addEventListener('dragend', e => {
    const card = e.target.closest('.widget-card');
    if (card) card.classList.remove('dragging');
    grid.querySelectorAll('.drag-over').forEach(c => c.classList.remove('drag-over'));
    updateOrder();
  });
  grid.addEventListener('dragover', e => {
    e.preventDefault();
    const target = e.target.closest('.widget-card');
    if (!target || target === dragged) return;
    grid.querySelectorAll('.drag-over').forEach(c => c.classList.remove('drag-over'));
    target.classList.add('drag-over');
    const box = target.getBoundingClientRect();
    const after = e.clientY > box.top + box.height / 2;
    grid.insertBefore(dragged, after ? target.nextSibling : target);
  });
  grid.addEventListener('dragleave', e => {
    const target = e.target.closest('.widget-card');
    if (target) target.classList.remove('drag-over');
  });
  grid.addEventListener('drop', e => { e.preventDefault(); });

  function updateOrder() {
    const keys = [...grid.querySelectorAll('.widget-card')].map(c => c.dataset.key);
    document.getElementById('orderInput').value = JSON.stringify(keys);
  }
})();

const alertEl = document.getElementById('alertMsg');
if (alertEl) setTimeout(() => {
  alertEl.style.transition = 'opacity .4s';
  alertEl.style.opacity = '0';
  setTimeout(() => alertEl.remove(), 400);
}, 4000);
</script>
</body>
</html>
