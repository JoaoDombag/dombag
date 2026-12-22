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

// ── Catálogo (um arquivo por widget em modules/dashboard/widgets) ────────────
$catalogo = dashCatalogo();
$layout   = dashLayoutDoUsuario($uid);
$ativos   = array_column($layout, 't', 'k');      // chave => tamanho

// Aviso de defeitos pendentes: a pessoa só escolhe se o admin deixou ("escolhe")
$avisoPermitido = dashAvisoDefeitosPermitido($uid);
$avisoRegra     = dashAvisoRegra($uid);
$avisoLigado    = dashAvisoPreferencia($uid);
$msg     = '';
$msgType = '';

// ── POST: salvar (PRG — F5 não reenvia) ───────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (isset($_POST['restaurar'])) {
            dashRestaurarPadrao($uid);
        } else {
            $marcados = array_keys(array_filter($_POST['widget'] ?? [], fn($v) => $v === '1'));
            $tam = (array) ($_POST['tam'] ?? []);
            // Mantém a ordem do painel; os recém-ligados entram no fim
            $novo = [];
            foreach (array_merge(array_keys($ativos), array_keys($catalogo)) as $k) {
                if (in_array($k, $marcados, true) && !isset($novo[$k]) && dashWidgetPermitido($k, $uid)) {
                    $novo[$k] = ['k' => $k, 't' => (string) ($tam[$k] ?? $ativos[$k] ?? '')];
                }
            }
            dashSalvarLayout($uid, array_values($novo));
        }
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

// Seções na ordem do menu; widgets sem permissão vão para o fim da seção
$porSecao = [];
foreach ($catalogo as $k => $w) {
    $porSecao[$w['secao']][$k] = $w;
}
uksort($porSecao, fn($a, $b) => (array_search($a, DASH_SECOES, true) === false ? 99 : array_search($a, DASH_SECOES, true))
                              <=> (array_search($b, DASH_SECOES, true) === false ? 99 : array_search($b, DASH_SECOES, true)));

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

.widget-card.bloqueado { opacity:.35; cursor:not-allowed; }
.widget-card.bloqueado:hover { background: var(--card-bg); }

@media(max-width:600px) { .widgets-grid { grid-template-columns: 1fr; } }

.sec-titulo { font-size:11px; font-weight:700; text-transform:uppercase; letter-spacing:.06em; color:var(--text-muted); margin:0 2px 10px; }
.aviso-card { margin-bottom:24px; max-width:640px; }
.aviso-card .widget-icon { background:rgba(240,166,56,.12); color:var(--amber, #f0a638); }
.widgets-grid { margin-bottom:22px; }
.widget-extra { font-size:9.5px; font-weight:700; text-transform:uppercase; letter-spacing:.05em; color:var(--text-muted); border:1px solid var(--border); border-radius:6px; padding:0 5px; margin-left:4px; vertical-align:1px; }
.widget-tam { display:inline-flex; align-items:center; gap:6px; margin-top:8px; font-size:11px; color:var(--text-muted); }
.widget-tam select { font:inherit; font-size:11.5px; background:var(--card-bg); color:var(--text-primary); border:1px solid var(--border); border-radius:6px; padding:3px 6px; min-height:28px; }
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
        <button type="submit" form="formWidgets" name="restaurar" value="1" class="btn-secondary" title="Volta para o painel padrão do seu acesso" onclick="return confirm('Voltar o painel para o padrão? A ordem e os tamanhos que você escolheu serão perdidos.')">Restaurar padrão</button>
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
        As preferências são pessoais: cada usuário monta o próprio painel.<br>
        Ligue os widgets que quer ver e escolha o tamanho. A ordem se ajusta no próprio Dashboard, em <b>Editar painel</b> (arrastando os blocos).
        Widgets com cadeado dependem de uma tela que o seu grupo não acessa.
      </p>

      <form method="POST" id="formWidgets">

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
        <?php endif; ?>
        <?php foreach ($porSecao as $secao => $lista): ?>
        <div class="sec-titulo"><?= esc($secao) ?></div>
        <div class="widgets-grid">
          <?php foreach ($lista as $k => $w):
            $bloq = !dashWidgetPermitido($k, $uid);
            $on   = isset($ativos[$k]) && !$bloq;
            $tAtual = $ativos[$k] ?? $w['tamanho']; ?>
          <div class="widget-card <?= $on ? 'active' : 'inactive' ?> <?= $bloq ? 'bloqueado' : '' ?>"
               <?= $bloq ? '' : 'onclick="toggleWidget(this)"' ?>>
            <div class="widget-icon">
              <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                <?= $bloq ? '<rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/>' : $w['icon'] ?>
              </svg>
            </div>
            <div class="widget-info">
              <div class="widget-label"><?= esc($w['label']) ?><?= $w['padrao'] ? '' : ' <span class="widget-extra">extra</span>' ?></div>
              <div class="widget-desc"><?= $bloq ? 'Sem permissão de acesso.' : esc($w['desc']) ?></div>
              <?php if (!$bloq && count($w['tamanhos']) > 1): ?>
              <label class="widget-tam" onclick="event.stopPropagation()">Tamanho
                <select name="tam[<?= esc($k) ?>]">
                  <?php foreach ($w['tamanhos'] as $t): ?>
                    <option value="<?= esc($t) ?>" <?= $t === $tAtual ? 'selected' : '' ?>><?= esc(DASH_TAMANHOS[$t][0]) ?></option>
                  <?php endforeach; ?>
                </select>
              </label>
              <?php endif; ?>
            </div>
            <?php if ($bloq): ?>
            <span style="font-size:10px;color:var(--text-muted);white-space:nowrap;flex-shrink:0;">Bloqueado</span>
            <?php else: ?>
            <label class="widget-toggle" onclick="event.stopPropagation()">
              <input type="checkbox" name="widget[<?= esc($k) ?>]" value="1" <?= $on ? 'checked' : '' ?> onchange="syncCard(this)">
              <span class="toggle-track"><span class="toggle-thumb"></span></span>
            </label>
            <?php endif; ?>
          </div>
          <?php endforeach; ?>
        </div>
        <?php endforeach; ?>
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
  document.querySelectorAll('#formWidgets .widgets-grid .widget-card').forEach(card => {
    const chk = card.querySelector('input[type=checkbox]');
    if (!chk) return;
    chk.checked = on;
    syncCard(chk);
  });
}

const alertEl = document.getElementById('alertMsg');
if (alertEl) setTimeout(() => {
  alertEl.style.transition = 'opacity .4s';
  alertEl.style.opacity = '0';
  setTimeout(() => alertEl.remove(), 400);
}, 4000);
</script>
</body>
</html>
