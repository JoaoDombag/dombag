<?php
declare(strict_types=1);
require_once $_SERVER['DOCUMENT_ROOT'] . '/config/config.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/modules/login/auth.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/modules/pcp/agendamento_dados.php';

// ══════════════════════════════════════════════════════════════
//  DOMBAG — Status das OPs
//  Fonte: MySQL local (PCP_PROGRAMACAO + ETAPA_PRODUCAO)
//  Situação local de cada OP programada. O andamento vem do ERP e do
//  Agendamento; sem ERP a coluna fica vazia e o restante continua.
// ══════════════════════════════════════════════════════════════

function soEscape($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function soFmtDate(?string $value): string
{
    $value = trim((string) $value);
    if ($value === '') {
        return '—';
    }
    $ts = strtotime($value);
    return $ts ? date('d/m/Y', $ts) : $value;
}

function soFmtDateTime(?string $value): string
{
    $value = trim((string) $value);
    if ($value === '') {
        return '—';
    }
    $ts = strtotime($value);
    return $ts ? date('d/m/Y H:i', $ts) : $value;
}

$pdo = dbPDO();

// ── Etapas cadastradas (para filtro e KPIs) ───────────────────────────────────
try {
    $etapas = $pdo->query('SELECT ETP_CODIGO, ETP_DESCRICAO FROM ETAPA_PRODUCAO ORDER BY ETP_CODIGO')
                  ->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable) {
    $etapas = [];
}

// ── KPIs: quantidade de OPs ativas por etapa + total finalizadas ─────────────
try {
    $kpiEtapas = $pdo->query('
        SELECT e.ETP_CODIGO, e.ETP_DESCRICAO, COUNT(p.PRG_CODIGO) AS QTD
          FROM ETAPA_PRODUCAO e
          LEFT JOIN PCP_PROGRAMACAO p ON p.ETP_CODIGO = e.ETP_CODIGO AND p.PRG_FINALIZADO = 0
         GROUP BY e.ETP_CODIGO, e.ETP_DESCRICAO
         ORDER BY e.ETP_CODIGO
    ')->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable) {
    $kpiEtapas = [];
}
try {
    $totalFinalizadas = (int) $pdo->query('SELECT COUNT(*) FROM PCP_PROGRAMACAO WHERE PRG_FINALIZADO = 1')->fetchColumn();
} catch (Throwable) {
    $totalFinalizadas = 0;
}
$totalAtivas = array_sum(array_column($kpiEtapas, 'QTD'));

// ── Filtros ────────────────────────────────────────────────────────────────
$filtroStatus  = trim((string) ($_GET['status'] ?? ''));      // '', 'FINALIZADO' ou ETP_CODIGO
$filtroCliente = trim((string) ($_GET['cliente'] ?? ''));
$filtroCodOp   = trim((string) ($_GET['cod_op'] ?? ''));
$incluirFin    = ($_GET['incluir_fin'] ?? '') === '1' || $filtroStatus === 'FINALIZADO';

$where  = [];
$params = [];

if ($filtroStatus === 'FINALIZADO') {
    $where[] = 'p.PRG_FINALIZADO = 1';
} elseif ($filtroStatus !== '') {
    $where[] = 'p.ETP_CODIGO = :etp AND p.PRG_FINALIZADO = 0';
    $params[':etp'] = (int) $filtroStatus;
} elseif (!$incluirFin) {
    $where[] = 'p.PRG_FINALIZADO = 0';
}

if ($filtroCliente !== '') {
    $where[] = 'p.CLI_NOME LIKE :cliente';
    $params[':cliente'] = '%' . $filtroCliente . '%';
}
if ($filtroCodOp !== '') {
    $where[] = 'p.PROD_CODIGO = :cod_op';
    $params[':cod_op'] = (int) $filtroCodOp;
}

$sql = '
    SELECT p.PRG_CODIGO, p.PROD_CODIGO, p.VENDA_REF, p.VEN_COD_PEDIDO, p.CLI_CODIGO, p.CLI_NOME,
           p.DATA_ENTREGA_ESPERADA, p.DATA_PREVIA_PRODUCAO, p.DATA_FINALIZACAO,
           p.PRG_ADICIONADO_EM, p.PRG_ADICIONADO_POR, p.PRG_FINALIZADO,
           p.ETP_CODIGO, e.ETP_DESCRICAO
      FROM PCP_PROGRAMACAO p
      LEFT JOIN ETAPA_PRODUCAO e ON e.ETP_CODIGO = p.ETP_CODIGO
';
if ($where) {
    $sql .= ' WHERE ' . implode(' AND ', $where);
}
$sql .= ' ORDER BY p.PRG_FINALIZADO ASC, p.PRG_ADICIONADO_EM DESC LIMIT 500';

$error = '';
$ops = [];
try {
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $ops = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    $error = $e->getMessage();
}

$activeFiltersCount = count(array_filter([$filtroStatus, $filtroCliente, $filtroCodOp], fn ($v) => $v !== ''));

// Paleta cíclica para as etapas (não há uma cor fixa por etapa, pois são cadastráveis)
$etapaCores = ['info', 'ok', 'warn', 'danger'];

$abertas = array_filter($ops, static fn ($o) => (int) $o['PRG_FINALIZADO'] !== 1);
$progresso = agProgresso($pdo, dbPG(), array_column($abertas, 'PROD_CODIGO', 'PRG_CODIGO'));

$hoje = date('Y-m-d');
$totalAtrasados = 0;
foreach ($ops as &$op) {
    $prevista = trim((string) ($op['DATA_PREVIA_PRODUCAO'] ?? ''));
    $op['PROGRESSO'] = $progresso[(int) $op['PRG_CODIGO']] ?? null;
    // Pedido já todo produzido não está atrasado, só falta finalizar na Reunião
    $op['ATRASADO'] = (int) $op['PRG_FINALIZADO'] !== 1 && $prevista !== '' && substr($prevista, 0, 10) < $hoje
        && empty($op['PROGRESSO']['concluido']);
    if ($op['ATRASADO']) {
        $totalAtrasados++;
    }
}
unset($op);
?>
<!DOCTYPE html>
<html lang="pt-br" data-theme="<?= htmlspecialchars(dombagTema()) ?>">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Status das OPs | DOMBAG</title>
<link rel="stylesheet" href="/public/css/unified_admin.css?v=20261210">
<?php require_once $_SERVER['DOCUMENT_ROOT'] . '/shared/app_icone.php'; appHeadTags(); ?>
<style>
  .so-andamento { min-width: 190px; font-size: 12px; line-height: 1.5; }
  .so-andamento a { font-weight: 600; white-space: nowrap; }
  .kpi-grid-auto { display: grid; grid-template-columns: repeat(auto-fit, minmax(190px, 1fr)); gap: 14px; margin-bottom: 20px; }

  .filter-card { background: var(--card-bg); border: 1px solid var(--border); border-radius: var(--radius); padding: 16px 18px; margin-bottom: 16px; }
  .filter-card-head { display: flex; align-items: center; justify-content: space-between; gap: 12px; cursor: pointer; user-select: none; }
  .filter-card-head h2 { font-size: 13px; font-weight: 600; display: flex; align-items: center; gap: 8px; }
  .filter-count-badge { font-size: 10.5px; font-weight: 700; padding: 2px 9px; border-radius: 20px; background: rgba(12,183,242,.12); color: var(--blue-light); }
  .filter-toggle-btn { width: 30px; height: 30px; border-radius: 8px; border: 1px solid var(--border); background: transparent; color: var(--text-muted); cursor: pointer; display: flex; align-items: center; justify-content: center; transition: background .15s, color .15s, transform .2s; flex-shrink: 0; }
  .filter-toggle-btn:hover { background: var(--card-hover); color: var(--text-primary); }
  .filter-toggle-btn svg { transition: transform .2s ease; }
  .filter-card.collapsed .filter-toggle-btn svg { transform: rotate(-90deg); }
  .filter-card-body { overflow: hidden; max-height: 200px; opacity: 1; margin-top: 16px; transition: max-height .25s ease, opacity .2s ease, margin .25s ease; }
  .filter-card.collapsed .filter-card-body { max-height: 0; opacity: 0; margin-top: 0; }
  .filter-grid { display: grid; grid-template-columns: minmax(200px,1fr) minmax(150px,1fr) 150px; gap: 16px; align-items: end; }
  .filter-field { display: flex; flex-direction: column; gap: 6px; min-width: 0; }
  .filter-field label { font-size: 11px; font-weight: 600; text-transform: uppercase; letter-spacing: .05em; color: var(--text-muted); }
  .filter-field input, .filter-field select { height: 36px; padding: 0 10px; font-size: 12.5px; font-family: 'Encode Sans', 'Segoe UI', sans-serif; width: 100%; min-width: 0; }
  .filter-field select option { background: var(--blue-mid); }
  .filter-actions { margin-top: 16px; display: flex; gap: 12px; align-items: center; }
  .filter-check { display: flex; align-items: center; gap: 7px; font-size: 12.5px; color: var(--text-muted); cursor: pointer; }
  @media (max-width: 900px) { .filter-grid { grid-template-columns: 1fr 1fr; } }

  .so-cod { color: var(--text-muted); font-size: 11px; }
  .so-empty-row td { text-align: center; padding: 28px 16px; color: var(--text-muted); font-size: 12.5px; }
  .so-row-atrasado td:first-child { border-left: 3px solid var(--red); }
</style>
</head>
<body>
<div class="app-wrapper">
  <?php include $_SERVER['DOCUMENT_ROOT'] . '/shared/sidebar.php'; ?>

  <div class="main">
    <header class="topbar">
      <div class="topbar-left">
        <div class="page-title">
          <h1>Status das OPs</h1>
          <p>Situação e andamento das OPs programadas</p>
        </div>
      </div>
      <div class="topbar-actions">
        <a href="/pcp/agendamento" class="btn-secondary">
          <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" style="vertical-align:-2px;margin-right:5px;"><rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
          Agendamento de Produção
        </a>
        <a href="/pcp/kanban" class="btn-secondary">
          <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" style="vertical-align:-2px;margin-right:5px;"><rect x="3" y="3" width="7" height="18" rx="1.5"/><rect x="14" y="3" width="7" height="11" rx="1.5"/></svg>
          Kanban de Produção
        </a>
        <a href="/pcp/reuniao" class="btn-secondary">
          <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" style="vertical-align:-2px;margin-right:5px;"><line x1="19" y1="12" x2="5" y2="12"/><polyline points="12 19 5 12 12 5"/></svg>
          Reunião de Planejamento
        </a>
      </div>
    </header>

    <div class="content">

      <?php if ($error !== ''): ?>
        <div class="alert-error">
          <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
          <?= soEscape($error) ?>
        </div>
      <?php endif; ?>

      <!-- KPIs: uma por etapa + finalizadas -->
      <div class="kpi-grid-auto">
        <div class="kpi-card blue">
          <div class="kpi-header">
            <span class="kpi-label">Total ativas</span>
            <div class="kpi-icon"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/></svg></div>
          </div>
          <div class="kpi-value"><?= number_format($totalAtivas, 0, ',', '.') ?></div>
          <div class="kpi-footer">OPs em programação</div>
        </div>
        <?php foreach ($kpiEtapas as $i => $ke): ?>
        <div class="kpi-card teal">
          <div class="kpi-header">
            <span class="kpi-label"><?= soEscape($ke['ETP_DESCRICAO']) ?></span>
            <div class="kpi-icon"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"/></svg></div>
          </div>
          <div class="kpi-value"><?= number_format((int) $ke['QTD'], 0, ',', '.') ?></div>
          <div class="kpi-footer">OPs nesta etapa</div>
        </div>
        <?php endforeach; ?>
        <div class="kpi-card amber">
          <div class="kpi-header">
            <span class="kpi-label">Finalizadas</span>
            <div class="kpi-icon"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><polyline points="20 6 9 17 4 12"/></svg></div>
          </div>
          <div class="kpi-value"><?= number_format($totalFinalizadas, 0, ',', '.') ?></div>
          <div class="kpi-footer">total histórico</div>
        </div>
      </div>

      <!-- Filtros -->
      <div class="filter-card" id="filterCard">
        <div class="filter-card-head" id="filterCardHead">
          <h2>
            Filtros
            <?php if ($activeFiltersCount > 0): ?>
              <span class="filter-count-badge"><?= $activeFiltersCount ?> ativo<?= $activeFiltersCount !== 1 ? 's' : '' ?></span>
            <?php endif; ?>
          </h2>
          <button type="button" class="filter-toggle-btn" id="filterToggleBtn" title="Minimizar filtros">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="6 9 12 15 18 9"/></svg>
          </button>
        </div>
        <div class="filter-card-body" id="filterCardBody">
        <form method="get" action="/pcp/status-ops">
          <div class="filter-grid">
            <div class="filter-field">
              <label for="status">Status</label>
              <select id="status" name="status">
                <option value="">Todos (ativas)</option>
                <?php foreach ($etapas as $etp): ?>
                <option value="<?= (int) $etp['ETP_CODIGO'] ?>" <?= $filtroStatus === (string) $etp['ETP_CODIGO'] ? 'selected' : '' ?>>
                  <?= soEscape($etp['ETP_DESCRICAO']) ?>
                </option>
                <?php endforeach; ?>
                <option value="FINALIZADO" <?= $filtroStatus === 'FINALIZADO' ? 'selected' : '' ?>>Finalizado</option>
              </select>
            </div>
            <div class="filter-field">
              <label for="cliente">Cliente</label>
              <input type="text" id="cliente" name="cliente" value="<?= soEscape($filtroCliente) ?>" placeholder="Nome do cliente">
            </div>
            <div class="filter-field">
              <label for="cod_op">Cód. OP</label>
              <input type="number" id="cod_op" name="cod_op" value="<?= soEscape($filtroCodOp) ?>" placeholder="Ex.: 3066">
            </div>
          </div>
          <div class="filter-actions">
            <button type="submit" class="btn-refresh">Filtrar</button>
            <a href="/pcp/status-ops" class="icon-btn" title="Limpar filtros" style="text-decoration:none;width:auto;padding:0 12px;font-size:13px;font-weight:600;">Limpar</a>
            <label class="filter-check">
              <input type="checkbox" name="incluir_fin" value="1" <?= $incluirFin ? 'checked' : '' ?> onchange="this.form.submit()">
              Incluir finalizadas na lista
            </label>
          </div>
        </form>
        </div>
      </div>

      <!-- Tabela -->
      <div class="panel-table">
        <div class="panel-header">
          <span class="panel-title">OPs Programadas</span>
          <span class="source-badge" style="background:rgba(0,201,167,.12);color:var(--teal);">SQL LOCAL</span>
          <?php if ($totalAtrasados > 0): ?>
          <span class="status-pill danger"><?= $totalAtrasados ?> atrasado<?= $totalAtrasados !== 1 ? 's' : '' ?></span>
          <?php endif; ?>
        </div>
        <div class="table-wrap">
          <table class="tabela-cards">
            <thead>
              <tr>
                <th data-destaque>Status</th>
                <th data-destaque="titulo">Cód. OP</th>
                <th data-destaque>Cliente</th>
                <th>Pedido / Venda Ref.</th>
                <th>Entrega Esperada</th>
                <th>Prévia de Produção</th>
                <th data-destaque>Andamento</th>
                <th>Finalização</th>
                <th>Adicionado em</th>
                <th>Adicionado por</th>
              </tr>
            </thead>
            <tbody>
              <?php if (!$ops): ?>
                <tr class="so-empty-row"><td colspan="10">Nenhuma OP encontrada com os filtros informados.</td></tr>
              <?php else: ?>
                <?php foreach ($ops as $row):
                    $cor = $etapaCores[((int) ($row['ETP_CODIGO'] ?? 0)) % count($etapaCores)];
                    $finalizada = (int) $row['PRG_FINALIZADO'] === 1;
                ?>
                  <tr class="<?= $row['ATRASADO'] ? 'so-row-atrasado' : '' ?>">
                    <td>
                      <?php if ($finalizada): ?>
                        <span class="status-pill ok">Finalizado</span>
                      <?php else: ?>
                        <span class="status-pill <?= $cor ?>"><?= soEscape($row['ETP_DESCRICAO'] ?? 'Sem etapa') ?></span>
                      <?php endif; ?>
                    </td>
                    <td class="so-cod"><?= soEscape($row['PROD_CODIGO']) ?></td>
                    <td><?= soEscape($row['CLI_NOME'] ?? '—') ?> <span class="so-cod">(<?= soEscape($row['CLI_CODIGO'] ?? '—') ?>)</span></td>
                    <td><?= soEscape($row['VENDA_REF'] ?: ($row['VEN_COD_PEDIDO'] ?: '—')) ?></td>
                    <td><?= soEscape(soFmtDate($row['DATA_ENTREGA_ESPERADA'] ?? '')) ?></td>
                    <td>
                      <?= soEscape(soFmtDate($row['DATA_PREVIA_PRODUCAO'] ?? '')) ?>
                      <?php if ($row['ATRASADO']): ?><span class="status-pill danger">Atrasado</span><?php endif; ?>
                    </td>
                    <td class="so-andamento">
                      <?php foreach (agProgressoLinhas($row['PROGRESSO']) as $linha): ?><div><?= soEscape($linha) ?></div><?php endforeach; ?>
                      <?php if (!$finalizada): ?>
                        <a class="panel-action" href="<?= soEscape(agLinkCalendario((int) $row['PROD_CODIGO'], $row['PROGRESSO'])) ?>">Ver no calendário</a>
                      <?php endif; ?>
                    </td>
                    <td><?= soEscape(soFmtDate($row['DATA_FINALIZACAO'] ?? '')) ?></td>
                    <td class="td-nowrap"><?= soEscape(soFmtDateTime($row['PRG_ADICIONADO_EM'] ?? '')) ?></td>
                    <td class="td-muted"><?= soEscape($row['PRG_ADICIONADO_POR'] ?? '—') ?></td>
                  </tr>
                <?php endforeach; ?>
              <?php endif; ?>
            </tbody>
          </table>
        </div>
      </div>

    </div><!-- /content -->
  </div><!-- /main -->
</div><!-- /app-wrapper -->

<script>
function soSetupCollapsible(cardId, headId, toggleId, storageKey) {
  const card = document.getElementById(cardId);
  const head = document.getElementById(headId);
  const toggle = document.getElementById(toggleId);
  if (!card || !head || !toggle) return;
  function setCollapsed(collapsed) {
    card.classList.toggle('collapsed', collapsed);
    localStorage.setItem(storageKey, collapsed ? '1' : '0');
  }
  setCollapsed(localStorage.getItem(storageKey) === '1');
  head.addEventListener('click', () => setCollapsed(!card.classList.contains('collapsed')));
}
soSetupCollapsible('filterCard', 'filterCardHead', 'filterToggleBtn', 'so_filtros_colapsados');
</script>
</body>
</html>
