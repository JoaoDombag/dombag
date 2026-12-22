<?php
// Suporta tanto URLs amigáveis quanto URLs físicas
$_uri = strtok($_SERVER['REQUEST_URI'] ?? '', '?');
$_script = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');

// ── Board ID do Trello (para notificações) ────────────────────────────────────
$_sb_trello_board = '';
try {
    $__pdo_ntf = dbPDO();
    $__st_ntf  = $__pdo_ntf->query("SELECT PAR_VALOR FROM PARAMETROS WHERE PAR_CHAVE = 'trello_default_board'");
    $_sb_trello_board = (string)($__st_ntf->fetchColumn() ?: '');
} catch (Throwable) {}

// ── Permissões do usuário logado ──────────────────────────────────────────────
$_sb_admin = false;
$_sb_perms = []; // páginas liberadas; vazio = sem acesso (exceto admin)

if (!empty($_SESSION['usu_codigo'])) {
    try {
        $__pdo = dbPDO();
        $__u = $__pdo->prepare('SELECT USU_ADMIN, GRU_CODIGO FROM USUARIOS WHERE USU_CODIGO = :c');
        $__u->execute([':c' => (int)$_SESSION['usu_codigo']]);
        $__row = $__u->fetch(PDO::FETCH_ASSOC);
        if ($__row) {
            $_sb_admin = !empty($__row['USU_ADMIN']);
            if (!$_sb_admin && $__row['GRU_CODIGO']) {
                $__p = $__pdo->prepare('SELECT PAC_PAGINA FROM PERMISSAO_ACESSO WHERE PAC_GRU_CODIGO = :g');
                $__p->execute([':g' => (int)$__row['GRU_CODIGO']]);
                $_sb_perms = array_column($__p->fetchAll(PDO::FETCH_ASSOC), 'PAC_PAGINA');
            }
        }
    } catch (Throwable) {}
}

// Páginas sempre visíveis na sidebar para qualquer usuário autenticado
$__sb_always_visible = ['/dashboard', '/dashboard/widgets', '/minha-senha', '/modules/parametros/parametros.php', '/documentacao', '/compras'];  // /compras: requisição de compra é de todos

function sb_can(string $href): bool {
    global $_sb_admin, $_sb_perms, $__sb_always_visible;
    if ($_sb_admin) return true;
    if (in_array($href, $__sb_always_visible, true)) return true;
    // Telas liberadas pela permissão de outra (mesma cobertura de login/auth.php)
    $cobertura = ['/pcp/tv' => '/pcp/agendamento'];
    if (isset($cobertura[$href]) && in_array($cobertura[$href], $_sb_perms, true)) return true;
    return in_array($href, $_sb_perms, true);
}

// ── Menus desativados pelo administrador ──────────────────────────────────────
$_sb_desativados = [];
try {
    $__cfg = (isset($__pdo) ? $__pdo : dbPDO())->prepare(
        "SELECT PAR_VALOR FROM PARAMETROS WHERE PAR_CHAVE = 'sidebar_menus_desativados'"
    );
    $__cfg->execute();
    $__val = $__cfg->fetchColumn();
    if ($__val) $_sb_desativados = json_decode($__val, true) ?? [];
} catch (Throwable) {}

function sb_ativo(string $key): bool {
    global $_sb_desativados;
    return !in_array($key, $_sb_desativados, true);
}

function nav_active(string $path): string
{
    global $_uri, $_script;
    $p = strtok($path, '?');
    if ($_uri === $p || $_script === $p) {
        return 'active';
    }
    if (str_ends_with($_script, ltrim($p, '/'))) {
        return 'active';
    }
    return '';
}

function group_open(array $paths): string
{
    global $_uri, $_script;
    foreach ($paths as $p) {
        $p = strtok($p, '?');
        if ($_uri === $p || $_script === $p) {
            return 'open';
        }
        if (str_ends_with($_script, ltrim($p, '/'))) {
            return 'open';
        }
    }
    return '';
}

// ── Monta $grupos e $standalone_paginas a partir do registro central ──────────
require_once $_SERVER['DOCUMENT_ROOT'] . '/config/pages.php';

$grupos = [];
foreach ($DOMBAG_GRUPOS as $gkey => $gdef) {
    $grupos[$gkey] = [
        'label'      => $gdef['label'],
        'tooltip'    => $gdef['tooltip'],
        'icon'       => $gdef['icon'],
        'admin_only' => $gdef['admin_only'] ?? false,
        'itens'      => [],
    ];
}
foreach ($DOMBAG_PAGINAS as $_pag) {
    if (!isset($_pag['grupo']) || $_pag['grupo'] === null) continue;
    if (empty($_pag['menu'])) continue;
    $gkey = $_pag['grupo'];
    if (!isset($grupos[$gkey])) continue;
    $item = ['label' => $_pag['label'], 'href' => $_pag['href']];
    if (!empty($_pag['admin_only'])) $item['admin_only'] = true;
    $grupos[$gkey]['itens'][] = $item;
}

// Itens standalone (topo do sidebar, grupo=null, menu=true)
$standalone_paginas = array_values(
    array_filter($DOMBAG_PAGINAS, fn($p) => $p['grupo'] === null && !empty($p['menu']))
);
unset($_pag, $gkey, $item);
?>

<style>
/* Sidebar sempre no Azul Escuro da marca, com o logo branco, nos dois temas.
   Cores em --sb-* (public/css/unified_admin.css). */
.sidebar {
  width: var(--sidebar-w);
  min-width: var(--sidebar-w);
  background: var(--sb-bg);
  border-right: 1px solid var(--sb-border);
  color: var(--sb-text);
  display: flex;
  flex-direction: column;
  flex-shrink: 0;
  transition: width var(--transition), min-width var(--transition);
  overflow: hidden;
  position: relative;
  z-index: 30;
}

.sidebar.collapsed {
  width: var(--sidebar-w-col);
  min-width: var(--sidebar-w-col);
}

/* ── Cabeçalho: logo V1 branco (ou só o símbolo, recolhida) + botão de recolher ── */
.sidebar-head {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 8px;
  padding: 16px 12px 14px 18px;
  border-bottom: 1px solid var(--sb-border);
  min-height: 72px;
}
.sidebar.collapsed .sidebar-head {
  flex-direction: column;
  justify-content: center;
  gap: 10px;
  padding: 14px 0 12px;
}
.sidebar-logo { display: flex; align-items: center; flex-shrink: 0; border-radius: 6px; }
.sidebar-logo img { display: block; }
.sidebar-logo .logo-cheio   { width: 150px; height: auto; }   /* mínimo do guia: 120px */
.sidebar-logo .logo-simbolo { width: 34px; height: auto; display: none; }
.sidebar.collapsed .sidebar-logo .logo-cheio   { display: none; }
.sidebar.collapsed .sidebar-logo .logo-simbolo { display: block; }
.sidebar-logo:focus-visible { outline: 2px solid var(--sb-ativo); outline-offset: 4px; }

.sidebar-toggle-btn {
  width: 36px;
  height: 36px;
  min-width: 36px;
  border: none;
  border-radius: 10px;
  background: transparent;
  color: var(--sb-muted);
  display: flex;
  align-items: center;
  justify-content: center;
  cursor: pointer;
  transition: background .15s ease, color .15s ease;
}
.sidebar-toggle-btn:hover {
  background: var(--sb-hover);
  color: var(--sb-text);
}
.sidebar-toggle-btn:focus-visible { outline: 2px solid var(--sb-ativo); outline-offset: 2px; }

.nav-section {
  flex: 1;
  overflow-x: hidden;   /* tooltips da sidebar recolhida geravam rolagem lateral */
  overflow-y: auto;
  padding: 14px 10px 16px;
}
.nav-section::-webkit-scrollbar { width: 6px; }
.nav-section::-webkit-scrollbar-thumb {
  background: rgba(255,255,255,.22);
  border-radius: 999px;
}

.nav-sem-permissao {
  display: flex;
  align-items: flex-start;
  gap: 8px;
  margin: 12px 10px;
  padding: 10px 12px;
  border-radius: 10px;
  background: rgba(255,255,255,.06);
  color: var(--sb-muted);
  font-size: 11.5px;
  line-height: 1.5;
}
.sidebar.collapsed .nav-sem-permissao { display: none; }

.nav-label {
  padding: 0 12px;
  margin: 12px 0 8px;
  font-size: 10px;
  font-weight: 700;
  letter-spacing: .12em;
  text-transform: uppercase;
  color: var(--sb-muted);
  transition: opacity var(--transition), max-height var(--transition), margin var(--transition);
}
.sidebar.collapsed .nav-label {
  opacity: 0;
  max-height: 0;
  margin: 0;
  padding: 0;
  overflow: hidden;
}

.nav-item,
.nav-group-btn {
  width: 100%;
  display: flex;
  align-items: center;
  gap: 12px;
  min-height: 44px;
  padding: 10px 12px;
  margin-bottom: 4px;
  border: none;
  border-radius: 12px;
  background: transparent;
  color: var(--sb-muted);
  text-decoration: none;
  font-family: inherit;
  font-size: 13px;
  font-weight: 600;
  cursor: pointer;
  position: relative;
  transition: background .15s ease, color .15s ease;
}
.nav-item:hover,
.nav-group-btn:hover {
  background: var(--sb-hover);
  color: var(--sb-text);
}
.nav-item.active,
.nav-group.has-active > .nav-group-btn {
  background: var(--sb-ativo-bg);
  color: var(--sb-ativo);
}
/* Fio ciano à esquerda do item ativo (detalhe de destaque do guia) */
.nav-item.active::before,
.nav-group.has-active > .nav-group-btn::before {
  content: '';
  position: absolute;
  left: 0; top: 10px; bottom: 10px;
  width: 3px;
  border-radius: 0 3px 3px 0;
  background: var(--sb-ativo);
}
.nav-item:focus-visible,
.nav-group-btn:focus-visible,
.nav-sub-item:focus-visible { outline: 2px solid var(--sb-ativo); outline-offset: -2px; }

.nav-icon {
  width: 18px;
  min-width: 18px;
  height: 18px;
  display: flex;
  align-items: center;
  justify-content: center;
}

.nav-text,
.nav-sub-text {
  overflow: hidden;
  white-space: nowrap;
  transition: opacity var(--transition), max-width var(--transition);
  max-width: 180px;
}

.nav-arrow {
  width: 14px;
  height: 14px;
  margin-left: auto;
  opacity: .65;
  transition: transform var(--transition), opacity var(--transition), max-width var(--transition);
}
.nav-group.open > .nav-group-btn .nav-arrow {
  transform: rotate(180deg);
  opacity: 1;
}

.nav-sub {
  overflow: hidden;
  max-height: 0;
  opacity: 0;
  transition: max-height .25s ease, opacity .18s ease;
}
.nav-group.open > .nav-sub {
  max-height: 420px;
  opacity: 1;
}

.nav-sub-item {
  display: flex;
  align-items: center;
  gap: 10px;
  margin: 0 0 4px 34px;
  padding: 8px 12px;
  border-radius: 10px;
  color: var(--sb-muted);
  text-decoration: none;
  font-size: 12.5px;
  font-weight: 500;
  transition: background .15s ease, color .15s ease;
}
.nav-sub-item:hover {
  background: var(--sb-hover);
  color: var(--sb-text);
}
.nav-sub-item.active {
  background: var(--sb-ativo-bg);
  color: var(--sb-ativo);
  font-weight: 600;
}

.nav-dot {
  width: 6px;
  height: 6px;
  min-width: 6px;
  border-radius: 999px;
  background: currentColor;
  opacity: .42;
}
.nav-sub-item.active .nav-dot { opacity: 1; }

/* ── Estado colapsado ── */
.sidebar.collapsed .nav-item,
.sidebar.collapsed .nav-group-btn {
  justify-content: center;
  gap: 0;
  padding-inline: 0;
  min-height: 46px;
}
.sidebar.collapsed .nav-sub      { display: none !important; }
.sidebar.collapsed .nav-text,
.sidebar.collapsed .nav-sub-text,
.sidebar.collapsed .nav-arrow {
  max-width: 0;
  opacity: 0;
  overflow: hidden;
  margin: 0;
  padding: 0;
  border: 0;
}
.sidebar.collapsed .nav-icon { margin: 0; }

.sidebar-footer {
  padding: 10px;
  border-top: 1px solid var(--sb-border);
  flex-shrink: 0;
}
/* Data e commit do último deploy (shared/versao.php) */
.sidebar-versao { padding: 6px 12px 0; font-size: 11px; color: var(--sb-muted); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.sidebar.collapsed .sidebar-versao { display: none; }
.sidebar-logout {
  display: flex;
  align-items: center;
  gap: 12px;
  width: 100%;
  min-height: 44px;
  padding: 10px 12px;
  border-radius: 12px;
  background: transparent;
  color: var(--sb-muted);
  text-decoration: none;
  font-size: 13px;
  font-weight: 600;
  transition: background .15s ease, color .15s ease;
}
.sidebar-logout:hover {
  background: rgba(239,68,68,.16);
  color: #fecaca;
}
.sidebar.collapsed .sidebar-logout {
  justify-content: center;
  padding-inline: 0;
  gap: 0;   /* sem isso o espaço do texto escondido empurra o ícone para a esquerda */
}
.sidebar.collapsed .sidebar-logout .nav-text {
  max-width: 0;
  opacity: 0;
  overflow: hidden;
}

/* ── Botão de tema claro/escuro (grava no cookie dombag_tema) ── */
.sidebar-tema {
  display: flex;
  align-items: center;
  gap: 12px;
  width: 100%;
  min-height: 44px;
  padding: 10px 12px;
  margin-bottom: 2px;
  border: none;
  border-radius: 12px;
  background: transparent;
  color: var(--sb-muted);
  font-family: inherit;
  font-size: 13px;
  font-weight: 600;
  text-align: left;
  cursor: pointer;
  position: relative;
  transition: background .15s ease, color .15s ease;
}
.sidebar-tema:hover { background: var(--sb-hover); color: var(--sb-text); }
.sidebar-tema:focus-visible { outline: 2px solid var(--sb-ativo); outline-offset: -2px; }
.sidebar-tema .tema-sol  { display: none; }
:root[data-theme="claro"] .sidebar-tema .tema-sol  { display: block; }
:root[data-theme="claro"] .sidebar-tema .tema-lua  { display: none; }
/* Interruptor: trilho com bolinha; à direita = claro */
.tema-chave {
  margin-left: auto;
  width: 34px; height: 20px; min-width: 34px;
  border-radius: 999px;
  background: rgba(255,255,255,.18);
  position: relative;
  transition: background .2s ease;
}
.tema-chave::after {
  content: '';
  position: absolute; top: 3px; left: 3px;
  width: 14px; height: 14px; border-radius: 50%;
  background: #fff;
  transition: transform .2s ease;
}
:root[data-theme="claro"] .tema-chave { background: var(--marca-claro); }
:root[data-theme="claro"] .tema-chave::after { transform: translateX(14px); }
.sidebar.collapsed .sidebar-tema { justify-content: center; padding-inline: 0; }
.sidebar.collapsed .sidebar-tema .nav-text,
.sidebar.collapsed .sidebar-tema .tema-chave { display: none; }
/* Telas que só existem no escuro (BI) marcam <html data-tema-fixo>: sem botão */
:root[data-tema-fixo] .sidebar-tema { display: none; }

/* Tooltips no estado colapsado */
.sidebar.collapsed .nav-item::after,
.sidebar.collapsed .nav-group-btn::after,
.sidebar.collapsed .sidebar-tema::after {
  content: attr(data-tooltip);
  position: absolute;
  left: calc(var(--sidebar-w-col) + 10px);
  top: 50%;
  transform: translateY(-50%);
  padding: 7px 10px;
  border-radius: 10px;
  background: var(--sb-popup);
  border: 1px solid var(--sb-border);
  color: var(--sb-text);
  font-size: 12px;
  font-weight: 600;
  white-space: nowrap;
  pointer-events: none;
  opacity: 0;
  transition: opacity .15s ease;
  box-shadow: 0 12px 24px rgba(0,0,0,.18);
}
.sidebar.collapsed .nav-item::before,
.sidebar.collapsed .nav-group-btn::before { display: none; }
.sidebar.collapsed .nav-item:hover::after,
.sidebar.collapsed .nav-group-btn:hover::after,
.sidebar.collapsed .sidebar-tema:hover::after { opacity: 1; }

/* ── Botão sino ── */
.ntf-btn {
  display:flex;align-items:center;gap:12px;width:100%;min-height:44px;
  padding:10px 12px;border-radius:12px;background:transparent;border:none;
  color:var(--text-muted);font-size:13px;font-weight:600;
  font-family:'Encode Sans', 'Segoe UI',system-ui,sans-serif;cursor:pointer;
  transition:background .15s,color .15s;position:relative;text-align:left;
}
.ntf-btn:hover { background:var(--card-hover);color:var(--text-primary); }
.sidebar.collapsed .ntf-btn { justify-content:center;padding-inline:0; }
.sidebar.collapsed .ntf-btn .ntf-label { display:none; }
.ntf-icon-wrap { position:relative;flex-shrink:0;display:flex; }
.ntf-badge {
  display:none;position:absolute;top:-5px;right:-6px;
  background:var(--red);color:#fff;font-size:9px;font-weight:800;
  border-radius:10px;min-width:16px;height:16px;
  align-items:center;justify-content:center;padding:0 4px;line-height:1;
  border:2px solid var(--blue-mid,#1f3156);
}
.ntf-badge.visible { display:flex; }

/* ── Painel de notificações ── */
.ntf-panel {
  position:fixed;bottom:70px;
  left:calc(var(--sidebar-w) + 8px);
  width:320px;max-height:460px;
  background:#1f3156;border:1px solid rgba(255,255,255,.1);
  border-radius:12px;box-shadow:0 12px 40px rgba(0,0,0,.55);
  z-index:500;display:none;flex-direction:column;overflow:hidden;
  transition:left .25s;
}
.ntf-panel.open { display:flex; }
.sidebar.collapsed ~ .ntf-panel { left:calc(var(--sidebar-w-col) + 8px); }

.ntf-panel-head {
  padding:14px 16px;border-bottom:1px solid rgba(255,255,255,.07);
  display:flex;align-items:center;justify-content:space-between;
  font-size:13px;font-weight:700;flex-shrink:0;
}
.ntf-mark-btn {
  background:none;border:none;color:var(--blue-light);font-size:11px;
  cursor:pointer;font-family:inherit;padding:0;
}
.ntf-mark-btn:hover { text-decoration:underline; }

.ntf-list { overflow-y:auto;flex:1; }
.ntf-list::-webkit-scrollbar { width:3px; }
.ntf-list::-webkit-scrollbar-thumb { background:rgba(255,255,255,.1);border-radius:3px; }

.ntf-item {
  display:flex;gap:10px;padding:11px 14px;
  border-bottom:1px solid rgba(255,255,255,.04);transition:background .1s;
}
.ntf-item:hover { background:rgba(255,255,255,.03); }
.ntf-item.unread { background:rgba(12,183,242,.07); }
.ntf-item:last-child { border-bottom:none; }
.ntf-dot-col { padding-top:5px;flex-shrink:0; }
.ntf-dot { width:7px;height:7px;border-radius:50%;background:#0cb7f2; }
.ntf-dot.read { background:transparent; }
.ntf-body { flex:1;min-width:0; }
.ntf-card { font-size:12.5px;font-weight:600;color:var(--text-primary,#eef2f8);
            white-space:nowrap;overflow:hidden;text-overflow:ellipsis; }
.ntf-move { font-size:11.5px;color:var(--text-muted,#93a5c4);margin-top:2px; }
.ntf-move strong { color:var(--teal,#00c9a7); }
.ntf-time { font-size:10.5px;color:var(--text-muted,#93a5c4);margin-top:4px; }
.ntf-who  { font-size:10.5px;color:var(--text-muted,#93a5c4); }

.ntf-empty { padding:28px 16px;text-align:center;font-size:13px;color:var(--text-muted,#93a5c4); }

/* ── Toast ── */
.ntf-toast {
  position:fixed;bottom:24px;right:24px;z-index:900;
  background:#1f3156;border:1px solid rgba(12,183,242,.35);
  border-radius:10px;padding:12px 16px;max-width:300px;
  box-shadow:0 8px 28px rgba(0,0,0,.45);
  transform:translateY(16px);opacity:0;
  transition:transform .22s ease,opacity .22s ease;pointer-events:none;
}
.ntf-toast.in { transform:translateY(0);opacity:1; }
.ntf-toast-title { font-size:13px;font-weight:600;color:#eef2f8; }
.ntf-toast-sub   { font-size:11.5px;color:#93a5c4;margin-top:3px; }
</style>

<aside class="sidebar" id="sidebar">
  <div class="sidebar-head">
    <a class="sidebar-logo" href="/dashboard" title="Dom Bag — ir para o Dashboard">
      <img class="logo-cheio" src="/public/img/marca/logo-horizontal-branco.png" width="150" height="29" alt="Dom Bag Embalagens Industriais">
      <img class="logo-simbolo" src="/public/img/marca/simbolo-branco.png" width="34" height="18" alt="Dom Bag">
    </a>
    <button class="sidebar-toggle-btn" id="sidebarToggle" type="button" title="Recolher menu (Alt+B)" aria-label="Recolher ou expandir o menu">
      <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
        <line x1="4" y1="7"  x2="20" y2="7"/>
        <line x1="4" y1="12" x2="20" y2="12"/>
        <line x1="4" y1="17" x2="20" y2="17"/>
      </svg>
    </button>
  </div>

  <nav class="nav-section">

    <?php foreach ($standalone_paginas as $_sp):
        $_sp_key = 'standalone:' . ltrim(strtok($_sp['href'], '/'), '/');
        if (!sb_can($_sp['href'])) continue;
        if (!sb_ativo($_sp_key)) continue;
    ?>
    <a class="nav-item <?= nav_active($_sp['href']) ?>"
       href="<?= htmlspecialchars($_sp['href']) ?>"
       data-tooltip="<?= htmlspecialchars($_sp['label']) ?>">
      <span class="nav-icon">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
          <?= $_sp['icon'] ?? '' ?>
        </svg>
      </span>
      <span class="nav-text"><?= htmlspecialchars($_sp['label']) ?></span>
    </a>
    <?php endforeach; unset($_sp, $_sp_key); ?>
    
    <?php foreach ($grupos as $id => $grupo):
        if (!empty($grupo['admin_only']) && !$_sb_admin) continue;
        if (!sb_ativo('grupo:' . $id)) continue;
        $itens_vis = array_filter($grupo['itens'], fn($i) =>
            (empty($i['admin_only']) || $_sb_admin) && sb_can($i['href']) && sb_ativo($i['href'])
        );
        if (empty($itens_vis) && empty($grupo['admin_only'])) continue;
        if (empty($itens_vis)) continue;
        $hrefs = array_column($itens_vis, 'href');
        $openCls = group_open($hrefs);
        $activeCls = $openCls ? 'has-active' : '';
        ?>
    <div class="nav-group <?= $openCls ?> <?= $activeCls ?>" id="grp-<?= $id ?>">

      <button class="nav-group-btn"
              type="button"
              data-tooltip="<?= htmlspecialchars($grupo['tooltip']) ?>"
              onclick="sidebarToggleGroup('<?= $id ?>')">
        <span class="nav-icon">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
            <?= $grupo['icon'] ?>
          </svg>
        </span>
        <span class="nav-text"><?= htmlspecialchars($grupo['label']) ?></span>
        <svg class="nav-arrow" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
          <polyline points="6 9 12 15 18 9"/>
        </svg>
      </button>

      <div class="nav-sub">
        <?php foreach ($itens_vis as $item): ?>
        <a class="nav-sub-item <?= nav_active($item['href']) ?>"
           href="<?= htmlspecialchars($item['href']) ?>">
          <span class="nav-dot"></span>
          <span class="nav-sub-text"><?= htmlspecialchars($item['label']) ?></span>
        </a>
        <?php endforeach; ?>
      </div>

    </div>
    <?php endforeach; ?>

    <?php
    // Avisa usuários sem permissões atribuídas
    $__sb_tem_itens = sb_can('/produtos');
    if (!$__sb_tem_itens) {
        foreach ($grupos as $__g) {
            $__vis = array_filter($__g['itens'], fn($i) => sb_can($i['href']));
            if (!empty($__vis)) { $__sb_tem_itens = true; break; }
        }
    }
    if (!$_sb_admin && !$__sb_tem_itens): ?>
    <div class="nav-sem-permissao">
      <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" style="flex-shrink:0;">
        <circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/>
      </svg>
      <span class="nav-text">Sem permissões atribuídas. Contacte o administrador.</span>
    </div>
    <?php endif; ?>

  </nav>

  <div class="sidebar-footer">
    <?php $__tema_claro = dombagTema() === 'claro'; ?>
    <button type="button" class="sidebar-tema" id="sidebarTema" role="switch" data-tema-toggle
            aria-checked="<?= $__tema_claro ? 'true' : 'false' ?>"
            data-tooltip="<?= $__tema_claro ? 'Mudar para modo escuro' : 'Mudar para modo claro' ?>"
            title="Alternar entre modo claro e escuro">
      <span class="nav-icon">
        <svg class="tema-lua" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
          <path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"/>
        </svg>
        <svg class="tema-sol" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
          <circle cx="12" cy="12" r="4.5"/>
          <path d="M12 2v2M12 20v2M4.93 4.93l1.41 1.41M17.66 17.66l1.41 1.41M2 12h2M20 12h2M4.93 19.07l1.41-1.41M17.66 6.34l1.41-1.41"/>
        </svg>
      </span>
      <span class="nav-text">Modo claro</span>
      <span class="tema-chave" aria-hidden="true"></span>
    </button>
    <a href="/logout" class="sidebar-logout" title="Sair">
      <span class="nav-icon">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
          <path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/>
          <polyline points="16 17 21 12 16 7"/>
          <line x1="21" y1="12" x2="9" y2="12"/>
        </svg>
      </span>
      <span class="nav-text">Sair</span>
    </a>
    <?php require_once $_SERVER['DOCUMENT_ROOT'] . '/shared/versao.php'; if ($__versao = dombagVersaoTexto()): ?>
    <div class="sidebar-versao" title="Última atualização do sistema"><?= $__versao ?></div>
    <?php endif; ?>
  </div>
</aside>

<!-- ── Topbar mobile (visível apenas em telas pequenas) ─────────────────── -->
<nav class="mobile-topbar" id="mobileTopbar">
  <?php foreach ($standalone_paginas as $_spm):
    if (!sb_can($_spm['href'])) continue; ?>
  <a class="mob-item <?= nav_active($_spm['href']) ?>" href="<?= htmlspecialchars($_spm['href']) ?>" title="<?= htmlspecialchars($_spm['label']) ?>">
    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
      <?= $_spm['icon'] ?? '' ?>
    </svg>
    <span><?= htmlspecialchars($_spm['label']) ?></span>
  </a>
  <?php endforeach; unset($_spm); ?>
  <?php
  $_mob_grupos = [];
  foreach ($grupos as $id => $grupo):
    if (!empty($grupo['admin_only']) && !$_sb_admin) continue;
    if (!sb_ativo('grupo:' . $id)) continue;
    $itens_mob = array_values(array_filter($grupo['itens'], fn($i) =>
        (empty($i['admin_only']) || $_sb_admin) && sb_can($i['href']) && sb_ativo($i['href'])
    ));
    if (empty($itens_mob)) continue;
    $_mob_grupos[$id] = ['label' => $grupo['label'], 'itens' => $itens_mob];
    $hrefs = array_column($itens_mob, 'href');
    $isActive = group_open($hrefs) ? 'active' : '';
    ?>
  <button type="button" class="mob-item <?= $isActive ?>" data-mob-group="<?= $id ?>" title="<?= htmlspecialchars($grupo['label']) ?>">
    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
      <?= $grupo['icon'] ?>
    </svg>
    <span><?= htmlspecialchars($grupo['label']) ?></span>
  </button>
  <?php endforeach; ?>
  <button type="button" class="mob-item mob-tema" role="switch" data-tema-toggle
          aria-checked="<?= $__tema_claro ? 'true' : 'false' ?>" title="Alternar entre modo claro e escuro">
    <svg class="tema-lua" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
      <path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"/>
    </svg>
    <svg class="tema-sol" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
      <circle cx="12" cy="12" r="4.5"/>
      <path d="M12 2v2M12 20v2M4.93 4.93l1.41 1.41M17.66 17.66l1.41 1.41M2 12h2M20 12h2M4.93 19.07l1.41-1.41M17.66 6.34l1.41-1.41"/>
    </svg>
    <span>Modo claro</span>
  </button>
</nav>

<!-- Setas de rolagem da topbar mobile (com mouse não há como rolar na horizontal) -->
<button type="button" class="mob-scroll mob-scroll-l" id="mobScrollL" aria-label="Rolar menu para a esquerda">
  <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="15 18 9 12 15 6"/></svg>
</button>
<button type="button" class="mob-scroll mob-scroll-r" id="mobScrollR" aria-label="Rolar menu para a direita">
  <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="9 18 15 12 9 6"/></svg>
</button>

<!-- Painéis de subitens da topbar mobile (fora da nav para não serem cortados pelo overflow) -->
<div class="mob-sub-backdrop" id="mobSubBackdrop"></div>
<?php foreach ($_mob_grupos as $id => $mg): ?>
<div class="mob-sub" id="mob-sub-<?= $id ?>">
  <div class="mob-sub-title"><?= htmlspecialchars($mg['label']) ?></div>
  <?php foreach ($mg['itens'] as $item): ?>
  <a class="nav-sub-item <?= nav_active($item['href']) ?>" href="<?= htmlspecialchars($item['href']) ?>">
    <span class="nav-dot"></span>
    <span class="nav-sub-text"><?= htmlspecialchars($item['label']) ?></span>
  </a>
  <?php endforeach; ?>
</div>
<?php endforeach; unset($_mob_grupos, $mg, $item); ?>

<style>
/* ── Mobile Topbar ────────────────────────────────── */
.mobile-topbar {
  display: none;
  position: fixed;
  top: 0; left: 0; right: 0;
  height: 52px;
  background: var(--sb-bg);
  border-bottom: 1px solid var(--sb-border);
  z-index: 100;
  overflow-x: auto;
  overflow-y: hidden;
  white-space: nowrap;
  -webkit-overflow-scrolling: touch;
  scrollbar-width: none;
  align-items: center;
  box-shadow: 0 2px 12px rgba(0,0,0,.25);
}
.mobile-topbar::-webkit-scrollbar { display: none; }

.mob-item {
  display: inline-flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  gap: 3px;
  padding: 6px 10px;
  color: var(--sb-muted);
  text-decoration: none;
  font-size: 10px;
  font-weight: 600;
  height: 52px;
  white-space: nowrap;
  transition: color .15s, background .15s;
  flex: 1 0 auto;
}
/* Esmaece as bordas quando há itens escondidos para rolar */
.mobile-topbar.fade-r { -webkit-mask-image: linear-gradient(to right, #000 calc(100% - 36px), transparent); mask-image: linear-gradient(to right, #000 calc(100% - 36px), transparent); }
.mobile-topbar.fade-l { -webkit-mask-image: linear-gradient(to left, #000 calc(100% - 36px), transparent); mask-image: linear-gradient(to left, #000 calc(100% - 36px), transparent); }
.mobile-topbar.fade-l.fade-r { -webkit-mask-image: linear-gradient(to right, transparent, #000 36px, #000 calc(100% - 36px), transparent); mask-image: linear-gradient(to right, transparent, #000 36px, #000 calc(100% - 36px), transparent); }
.mob-item svg { flex-shrink: 0; }
.mob-item:hover { color: var(--sb-text); background: var(--sb-hover); }
.mob-item.active { color: var(--sb-ativo); background: var(--sb-ativo-bg); }
button.mob-item { border: none; background: transparent; font-family: inherit; cursor: pointer; }
button.mob-item.open { color: var(--sb-text); background: var(--sb-hover); }
.mob-tema .tema-sol { display: none; }
:root[data-theme="claro"] .mob-tema .tema-sol { display: block; }
:root[data-theme="claro"] .mob-tema .tema-lua { display: none; }
:root[data-tema-fixo] .mob-tema { display: none; }

/* Setas nas bordas: aparecem só quando há itens escondidos daquele lado */
.mob-scroll {
  display: none;
  position: fixed;
  top: 0;
  width: 28px; height: 52px;
  border: none; padding: 0;
  color: var(--sb-text);
  background: var(--sb-bg);
  align-items: center; justify-content: center;
  cursor: pointer;
  z-index: 102;
}
.mob-scroll-l { left: 0;  box-shadow: 6px 0 10px -4px rgba(0,0,0,.45); }
.mob-scroll-r { right: 0; box-shadow: -6px 0 10px -4px rgba(0,0,0,.45); }
.mob-scroll:hover { background: var(--sb-popup); }
@media (max-width: 768px) {
  .mob-scroll.show { display: flex; }
  .mob-scroll { width: 44px; }   /* área de toque mínima */
  .mob-item { font-size: 12px; }  /* rótulos legíveis (eram 10px) */
  .mob-sub-title { font-size: 12px; }
  /* /pcp/tv é a tela da TV da fábrica: fora do menu do celular */
  .mob-sub a[href="/pcp/tv"] { display: none; }
}

/* Painel de subitens (dropdown da topbar mobile) */
.mob-sub {
  display: none;
  position: fixed;
  top: 52px; left: 0; right: 0;
  max-height: calc(100vh - 72px);
  overflow-y: auto;
  padding: 10px 10px 8px;
  background: var(--sb-bg);
  border-bottom: 1px solid var(--sb-border);
  box-shadow: 0 12px 28px rgba(0,0,0,.45);
  z-index: 101;
}
.mob-sub.open { display: block; }
.mob-sub .nav-sub-item { margin-left: 0; padding: 11px 12px; font-size: 13px; }
.mob-sub .nav-sub-text { max-width: none; }
.mob-sub-title {
  padding: 2px 12px 8px;
  font-size: 10px;
  font-weight: 700;
  letter-spacing: .12em;
  text-transform: uppercase;
  color: var(--sb-muted);
}
.mob-sub-backdrop {
  display: none;
  position: fixed;
  inset: 52px 0 0 0;
  background: rgba(0,0,0,.35);
  z-index: 99;
}
.mob-sub-backdrop.open { display: block; }

@media (max-width: 768px) {
  .mobile-topbar { display: flex; }
}
@media (min-width: 769px) {
  .mob-sub, .mob-sub-backdrop { display: none !important; }
}
</style>

<script>
/* Cor do tema atual (variável CSS do unified_admin.css), para gráficos e canvas */
window.dombagCor = function (nome) {
  return getComputedStyle(document.documentElement).getPropertyValue(nome).trim();
};
/* Gráficos (Chart.js): fonte da marca e cores do tema; ao trocar o tema, recolore os abertos */
(function () {
  if (!window.Chart) return;
  Chart.defaults.font.family = "'Encode Sans', 'Segoe UI', system-ui, sans-serif";
  Chart.defaults.color = dombagCor('--text-muted');
  Chart.defaults.borderColor = dombagCor('--border');
  window.addEventListener('dombag:tema', function () {
    var muted = dombagCor('--text-muted'), borda = dombagCor('--border');
    Chart.defaults.color = muted; Chart.defaults.borderColor = borda;
    Object.values(Chart.instances || {}).forEach(function (c) {
      var o = c.options;
      Object.values(o.scales || {}).forEach(function (sc) {
        if (sc.ticks) sc.ticks.color = muted;
        if (sc.grid && sc.grid.display !== false) sc.grid.color = borda;
      });
      var pl = o.plugins || {};
      if (pl.legend && pl.legend.labels) pl.legend.labels.color = muted;
      if (pl.tooltip) {
        pl.tooltip.backgroundColor = dombagCor('--modal-bg');
        pl.tooltip.titleColor = dombagCor('--text-primary');
        pl.tooltip.bodyColor = muted;
      }
      c.update('none');
    });
  });
})();
(function () {
  'use strict';

  const SIDEBAR_KEY = 'dombag_sidebar_collapsed';
  const GROUPS_KEY  = 'dombag_groups_open';

  const sidebar = document.getElementById('sidebar');
  const btn     = document.getElementById('sidebarToggle');

  if (!sidebar) return;

  /* ── Restaura estado colapsado ── */
  if (localStorage.getItem(SIDEBAR_KEY) === 'true') {
    sidebar.classList.add('collapsed');
  }

  /* ── Persiste e lê estado dos grupos ── */
  function getStates() {
    try { return JSON.parse(localStorage.getItem(GROUPS_KEY) || '{}'); }
    catch (e) { return {}; }
  }
  function setStates(s) { localStorage.setItem(GROUPS_KEY, JSON.stringify(s)); }

  /* Sincroniza grupos com localStorage (sem fechar os que o PHP marcou como open) */
  const saved = getStates();
  document.querySelectorAll('.nav-group').forEach(function (g) {
    const id = g.id.replace('grp-', '');
    if (g.classList.contains('open')) {
      saved[id] = true;
    } else if (saved[id] === true) {
      g.classList.add('open');
    }
  });
  setStates(saved);

  /* ── Toggle de grupo (chamado pelo onclick inline) ── */
  window.sidebarToggleGroup = function (id) {
    /* Se a sidebar estiver colapsada, expande primeiro e depois abre o grupo */
    if (sidebar.classList.contains('collapsed')) {
      sidebar.classList.remove('collapsed');
      localStorage.setItem(SIDEBAR_KEY, 'false');
      setTimeout(function () { openGroup(id); }, 60);
      return;
    }
    const g = document.getElementById('grp-' + id);
    if (!g) return;
    const opening = !g.classList.contains('open');
    g.classList.toggle('open', opening);
    const s = getStates();
    s[id] = opening;
    setStates(s);
  };

  function openGroup(id) {
    const g = document.getElementById('grp-' + id);
    if (!g) return;
    g.classList.add('open');
    const s = getStates();
    s[id] = true;
    setStates(s);
  }

  /* ── Toggle da sidebar (botão) ── */
  if (btn) {
    btn.addEventListener('click', function () {
      const collapsed = sidebar.classList.toggle('collapsed');
      localStorage.setItem(SIDEBAR_KEY, collapsed ? 'true' : 'false');
    });
  }

  /* ── Dropdowns da topbar mobile ── */
  const mobBackdrop = document.getElementById('mobSubBackdrop');
  function closeMobSub() {
    document.querySelectorAll('.mob-sub.open').forEach(function (p) { p.classList.remove('open'); });
    document.querySelectorAll('.mob-item.open').forEach(function (b) { b.classList.remove('open'); });
    if (mobBackdrop) mobBackdrop.classList.remove('open');
  }
  document.querySelectorAll('[data-mob-group]').forEach(function (b) {
    b.addEventListener('click', function () {
      const panel = document.getElementById('mob-sub-' + b.dataset.mobGroup);
      const wasOpen = panel && panel.classList.contains('open');
      closeMobSub();
      if (!panel || wasOpen) return;
      panel.classList.add('open');
      b.classList.add('open');
      if (mobBackdrop) mobBackdrop.classList.add('open');
      b.scrollIntoView({ block: 'nearest', inline: 'nearest', behavior: 'smooth' });
    });
  });
  if (mobBackdrop) mobBackdrop.addEventListener('click', closeMobSub);
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape') closeMobSub(); });
  const mobBar = document.getElementById('mobileTopbar');
  function updateMobFade() {
    if (!mobBar) return;
    const max = mobBar.scrollWidth - mobBar.clientWidth;
    const temEsq = mobBar.scrollLeft > 4;
    const temDir = mobBar.scrollLeft < max - 4;
    mobBar.classList.toggle('fade-l', temEsq);
    mobBar.classList.toggle('fade-r', temDir);
    if (mobScrollL) mobScrollL.classList.toggle('show', temEsq);
    if (mobScrollR) mobScrollR.classList.toggle('show', temDir);
  }
  const mobScrollL = document.getElementById('mobScrollL');
  const mobScrollR = document.getElementById('mobScrollR');
  if (mobBar) {
    mobBar.addEventListener('scroll', updateMobFade, { passive: true });
    if (mobScrollL) mobScrollL.addEventListener('click', function () {
      mobBar.scrollBy({ left: -mobBar.clientWidth * 0.7, behavior: 'smooth' });
    });
    if (mobScrollR) mobScrollR.addEventListener('click', function () {
      mobBar.scrollBy({ left: mobBar.clientWidth * 0.7, behavior: 'smooth' });
    });
    /* Rodinha do mouse (vertical) rola a barra na horizontal */
    mobBar.addEventListener('wheel', function (e) {
      if (Math.abs(e.deltaY) <= Math.abs(e.deltaX)) return;
      if (mobBar.scrollWidth <= mobBar.clientWidth) return;
      e.preventDefault();
      mobBar.scrollLeft += e.deltaY;
    }, { passive: false });
    window.addEventListener('resize', updateMobFade);
    /* Abre já mostrando o item ativo */
    const act = mobBar.querySelector('.mob-item.active');
    if (act) mobBar.scrollLeft = act.offsetLeft - (mobBar.clientWidth - act.offsetWidth) / 2;
    updateMobFade();
  }

  /* ── Tema claro/escuro: troca na hora e grava no cookie (lido por dombagTema()) ── */
  function aplicarTema(tema) {
    const html = document.documentElement;
    html.classList.add('tema-trocando');
    html.setAttribute('data-theme', tema);
    document.cookie = 'dombag_tema=' + tema + '; path=/; max-age=31536000; SameSite=Lax';
    const claro = tema === 'claro';
    document.querySelectorAll('[data-tema-toggle]').forEach(function (b) {
      b.setAttribute('aria-checked', claro ? 'true' : 'false');
      b.setAttribute('data-tooltip', claro ? 'Mudar para modo escuro' : 'Mudar para modo claro');
    });
    setTimeout(function () { html.classList.remove('tema-trocando'); }, 250);
    /* Telas com gráficos podem redesenhar com as cores do tema novo */
    window.dispatchEvent(new CustomEvent('dombag:tema', { detail: { tema: tema } }));
  }
  document.querySelectorAll('[data-tema-toggle]').forEach(function (b) {
    b.addEventListener('click', function () {
      const atual = document.documentElement.getAttribute('data-theme') === 'claro' ? 'claro' : 'escuro';
      aplicarTema(atual === 'claro' ? 'escuro' : 'claro');
    });
  });

  /* ── Atalho Alt+B ── */
  document.addEventListener('keydown', function (e) {
    if (e.altKey && e.key.toLowerCase() === 'b') {
      const collapsed = sidebar.classList.toggle('collapsed');
      localStorage.setItem(SIDEBAR_KEY, collapsed ? 'true' : 'false');
    }
  });

})();
</script>

<script src="/public/js/tabelas-mobile.js?v=1" defer></script>

<?php // ── Chat com IA: só aparece com a chave do provedor (Gemini ou Claude) configurada ──
// Sem botão flutuante nas telas de BI e de Relatórios (área de leitura cheia);
// lá o assistente continua acessível pelo menu "Assistente IA".
$__chat_sem_botao = (bool) preg_match('#^/(pcp/bi(-individual)?|relatorios)(/|$)#', $_uri)
                 || (bool) preg_match('#/modules/(relatorios/|pcp/bi_)#', $_script);
if ((dombagConfig('GEMINI_API_KEY') || dombagConfig('ANTHROPIC_API_KEY')) && (!empty($DOMBAG_CHAT_PAGINA) || !$__chat_sem_botao)):
    if (empty($_SESSION['chat_csrf'])) {
        $_SESSION['chat_csrf'] = bin2hex(random_bytes(32));
    } ?>
<script src="/public/js/chat-widget.js?v=9" defer
        data-csrf="<?= htmlspecialchars($_SESSION['chat_csrf']) ?>"
        data-usuario="<?= (int) ($_SESSION['usu_codigo'] ?? 0) ?>"
        data-max="<?= (int) (dombagConfig('CHAT_MAX_CHARS') ?? 2000) ?>"
<?php if (!empty($DOMBAG_CHAT_PAGINA)): // página /assistente: chat ocupa a tela, sem botão flutuante ?>
        data-modo="pagina" data-alvo="#assistente-chat"
<?php endif; ?>></script>
<?php endif; ?>

<?php // ── Janela "O que mudou": aparece na primeira tela depois de uma atualização ──
include $_SERVER['DOCUMENT_ROOT'] . '/shared/novidades.php'; ?>
