<?php
declare(strict_types=1);
require_once $_SERVER['DOCUMENT_ROOT'] . '/config/config.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/modules/login/auth.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/modules/pcp/agendamento_dados.php';

// ══════════════════════════════════════════════════════════════
//  DOMBAG — Kanban de Produção
//  Board por etapa de produção, alimentado pela mesma tabela local
//  usada na Reunião de Planejamento (PCP_PROGRAMACAO + ETAPA_PRODUCAO).
//  Arrastar um card entre colunas atualiza a etapa do pedido.
// ══════════════════════════════════════════════════════════════

function kbEscape($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function kbFmtDate(?string $value): string
{
    $value = trim((string) $value);
    if ($value === '') {
        return '—';
    }
    $ts = strtotime($value);
    return $ts ? date('d/m/Y', $ts) : $value;
}

function kbRenderCard(array $card): void
{
    ?>
    <div class="kb-card<?= $card['ATRASADO'] ? ' atrasado' : '' ?>" draggable="true" data-prg="<?= (int) $card['PRG_CODIGO'] ?>">
      <div class="kb-card-top">
        <span class="kb-card-cod">OP <?= kbEscape($card['PROD_CODIGO']) ?></span>
        <?php if ($card['ATRASADO']): ?><span class="status-pill danger">Atrasado</span><?php endif; ?>
      </div>
      <div class="kb-card-cliente" title="<?= kbEscape($card['CLI_NOME'] ?? '—') ?>"><?= kbEscape($card['CLI_NOME'] ?? '—') ?></div>
      <div class="kb-card-ref"><?= kbEscape($card['VENDA_REF'] ?: ($card['VEN_COD_PEDIDO'] ?: '—')) ?></div>
      <div class="kb-card-date">
        <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
        <?= kbEscape(kbFmtDate($card['DATA_PREVIA_PRODUCAO'] ?? '')) ?>
      </div>
      <?php foreach (agProgressoLinhas($card['PROGRESSO']) as $linha): ?>
        <div class="kb-card-progresso"><?= kbEscape($linha) ?></div>
      <?php endforeach; ?>
      <a class="panel-action" draggable="false" href="<?= kbEscape(agLinkCalendario((int) $card['PROD_CODIGO'], $card['PROGRESSO'])) ?>">Ver no calendário</a>
    </div>
    <?php
}

$pdo = dbPDO();

// ── AJAX: mover card (atualizar etapa) ────────────────────────────────────────
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && ($_POST['action'] ?? '') === 'atualizar_etapa') {
    header('Content-Type: application/json; charset=utf-8');
    $prgCodigo = (int) ($_POST['prg_codigo'] ?? 0);
    $etpCodigo = (int) ($_POST['etp_codigo'] ?? 0);
    try {
        if (!$prgCodigo || !$etpCodigo) {
            throw new RuntimeException('Dados inválidos.');
        }
        $chk = $pdo->prepare('SELECT COUNT(*) FROM ETAPA_PRODUCAO WHERE ETP_CODIGO = ?');
        $chk->execute([$etpCodigo]);
        if (!(int) $chk->fetchColumn()) {
            throw new RuntimeException('Etapa de produção inválida.');
        }
        $stmt = $pdo->prepare('UPDATE PCP_PROGRAMACAO SET ETP_CODIGO = ? WHERE PRG_CODIGO = ? AND PRG_FINALIZADO = 0');
        $stmt->execute([$etpCodigo, $prgCodigo]);
        echo json_encode(['ok' => $stmt->rowCount() > 0]);
    } catch (Throwable $e) {
        echo json_encode(['error' => $e->getMessage()]);
    }
    exit;
}

// ── Etapas (colunas do board) ──────────────────────────────────────────────────
try {
    require_once $_SERVER['DOCUMENT_ROOT'] . '/modules/pcp/etapa_cores.php';
    $etapas = etpListar($pdo) ?: $pdo->query('SELECT ETP_CODIGO, ETP_DESCRICAO FROM ETAPA_PRODUCAO ORDER BY ETP_CODIGO')
                  ->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable) {
    $etapas = [];
}

// ── Pedidos ativos, agrupados por etapa ────────────────────────────────────────
$error = '';
$porEtapa = [];
$totalAtrasados = 0;
try {
    $rows = $pdo->query('
        SELECT PRG_CODIGO, PROD_CODIGO, VENDA_REF, VEN_COD_PEDIDO, CLI_NOME,
               DATA_ENTREGA_ESPERADA, DATA_PREVIA_PRODUCAO, ETP_CODIGO
          FROM PCP_PROGRAMACAO
         WHERE PRG_FINALIZADO = 0
         ORDER BY DATA_PREVIA_PRODUCAO IS NULL, DATA_PREVIA_PRODUCAO ASC
    ')->fetchAll(PDO::FETCH_ASSOC);

    $progresso = agProgresso($pdo, dbPG(), array_column($rows, 'PROD_CODIGO', 'PRG_CODIGO'));

    $hoje = date('Y-m-d');
    foreach ($rows as $row) {
        $etp = (int) ($row['ETP_CODIGO'] ?? 0);
        $row['PROGRESSO'] = $progresso[(int) $row['PRG_CODIGO']] ?? null;
        $prevista = trim((string) ($row['DATA_PREVIA_PRODUCAO'] ?? ''));
        // Pedido já todo produzido não está atrasado, só falta finalizar na Reunião
        $row['ATRASADO'] = $prevista !== '' && substr($prevista, 0, 10) < $hoje && empty($row['PROGRESSO']['concluido']);
        if ($row['ATRASADO']) {
            $totalAtrasados++;
        }
        $porEtapa[$etp][] = $row;
    }
} catch (Throwable $e) {
    $error = $e->getMessage();
}

$semEtapa = $porEtapa[0] ?? [];
unset($porEtapa[0]);
?>
<!DOCTYPE html>
<html lang="pt-br" data-theme="<?= htmlspecialchars(dombagTema()) ?>">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Kanban de Produção | DOMBAG</title>
<link rel="stylesheet" href="/public/css/unified_admin.css?v=20261210">
<?php require_once $_SERVER['DOCUMENT_ROOT'] . '/shared/app_icone.php'; appHeadTags(); ?>
<style>
  .kb-summary { display: flex; align-items: center; gap: 10px; margin-bottom: 16px; font-size: 12.5px; color: var(--text-muted); }
  .kb-summary .status-pill { font-size: 11.5px; }

  .kb-board { display: flex; gap: 14px; overflow-x: auto; padding-bottom: 8px; align-items: flex-start; }
  .kb-col {
    flex: 0 0 280px; width: 280px;
    background: var(--card-bg); border: 1px solid var(--border); border-radius: var(--radius);
    display: flex; flex-direction: column; max-height: calc(100vh - 210px);
  }
  .kb-col.drag-over { border-color: rgba(12,183,242,.6); background: var(--card-hover); }
  /* Celular: uma coluna por vez (a próxima aparece na borda) e a rolagem para em cada coluna */
  @media (max-width: 768px) {
    .kb-board { scroll-snap-type: x mandatory; -webkit-overflow-scrolling: touch; }
    .kb-col { flex-basis: calc(100% - 40px); width: calc(100% - 40px); scroll-snap-align: start; }
  }
  .kb-col-head {
    display: flex; align-items: center; justify-content: space-between; gap: 8px;
    padding: 12px 14px; border-bottom: 1px solid var(--border); flex-shrink: 0;
  }
  .kb-col-title { font-size: 12.5px; font-weight: 700; text-transform: uppercase; letter-spacing: .03em; color: var(--text-primary); }
  .kb-col-count { font-size: 10.5px; font-weight: 700; padding: 2px 8px; border-radius: 20px; background: rgba(12,183,242,.12); color: var(--blue-light); flex-shrink: 0; }
  .kb-col-body { padding: 10px; overflow-y: auto; flex: 1; min-height: 60px; display: flex; flex-direction: column; gap: 8px; }
  .kb-col-empty { text-align: center; color: var(--text-muted); font-size: 11.5px; padding: 18px 8px; }

  .kb-card {
    background: var(--card-hover); border: 1px solid var(--border); border-radius: 8px;
    padding: 10px 12px; cursor: grab; font-size: 12px; display: flex; flex-direction: column; gap: 5px;
  }
  .kb-card.dragging { opacity: .4; border-style: dashed; }
  .kb-card.atrasado { border-left: 3px solid var(--red); }
  .kb-card-progresso { color: var(--text-muted); font-size: 11px; }
  .kb-card-top { display: flex; justify-content: space-between; align-items: center; gap: 6px; }
  .kb-card-cod { color: var(--text-muted); font-size: 11px; }
  .kb-card-cliente { font-weight: 600; color: var(--text-primary); overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
  .kb-card-ref { color: var(--text-muted); font-size: 11px; }
  .kb-card-date { display: flex; align-items: center; gap: 5px; font-size: 11px; color: var(--text-muted); }
  .kb-card.atrasado .kb-card-date { color: var(--red); font-weight: 600; }
</style>
</head>
<body>
<div class="app-wrapper">
  <?php include $_SERVER['DOCUMENT_ROOT'] . '/shared/sidebar.php'; ?>

  <div class="main">
    <header class="topbar">
      <div class="topbar-left">
        <div class="page-title">
          <h1>Kanban de Produção</h1>
          <p>Arraste os cards entre colunas para atualizar a etapa</p>
        </div>
      </div>
      <div class="topbar-actions">
        <a href="/pcp/agendamento" class="btn-secondary">
          <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" style="vertical-align:-2px;margin-right:5px;"><rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
          Agendamento de Produção
        </a>
        <a href="/pcp/etapas" class="btn-secondary">
          <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" style="vertical-align:-2px;margin-right:5px;"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"/></svg>
          Etapas de Produção
        </a>
        <a href="/pcp/reuniao" class="btn-refresh">
          <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" style="vertical-align:-2px;margin-right:5px;"><line x1="19" y1="12" x2="5" y2="12"/><polyline points="12 19 5 12 12 5"/></svg>
          Reunião de Planejamento
        </a>
      </div>
    </header>

    <div class="content">

      <?php if ($error !== ''): ?>
        <div class="alert-error">
          <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
          <?= kbEscape($error) ?>
        </div>
      <?php endif; ?>

      <div class="kb-summary">
        <span>Total de pedidos ativos: <strong><?= count($rows ?? []) ?></strong></span>
        <?php if ($totalAtrasados > 0): ?>
          <span class="status-pill danger"><?= $totalAtrasados ?> atrasado<?= $totalAtrasados !== 1 ? 's' : '' ?></span>
        <?php endif; ?>
      </div>

      <div class="kb-board" id="kbBoard">
        <?php if ($semEtapa): ?>
        <div class="kb-col" data-etp="0">
          <div class="kb-col-head">
            <span class="kb-col-title">Sem etapa</span>
            <span class="kb-col-count"><?= count($semEtapa) ?></span>
          </div>
          <div class="kb-col-body" data-etp="0">
            <?php foreach ($semEtapa as $card): kbRenderCard($card); endforeach; ?>
          </div>
        </div>
        <?php endif; ?>

        <?php foreach ($etapas as $etp): $cards = $porEtapa[(int) $etp['ETP_CODIGO']] ?? []; ?>
        <div class="kb-col" data-etp="<?= (int) $etp['ETP_CODIGO'] ?>">
          <div class="kb-col-head"<?= !empty($etp['ETP_COR']) ? ' style="box-shadow:inset 0 3px 0 ' . kbEscape($etp['ETP_COR']) . '"' : '' ?>>
            <span class="kb-col-title"><?= kbEscape($etp['ETP_DESCRICAO']) ?></span>
            <span class="kb-col-count"><?= count($cards) ?></span>
          </div>
          <div class="kb-col-body" data-etp="<?= (int) $etp['ETP_CODIGO'] ?>">
            <?php if (!$cards): ?>
              <div class="kb-col-empty">Nenhum pedido nesta etapa.</div>
            <?php endif; ?>
            <?php foreach ($cards as $card): kbRenderCard($card); endforeach; ?>
          </div>
        </div>
        <?php endforeach; ?>
      </div>

    </div><!-- /content -->
  </div><!-- /main -->
</div><!-- /app-wrapper -->

<script>
(function() {
  const board = document.getElementById('kbBoard');
  let dragged = null;

  board.addEventListener('dragstart', e => {
    dragged = e.target.closest('.kb-card');
    if (!dragged) return;
    dragged.classList.add('dragging');
    e.dataTransfer.effectAllowed = 'move';
  });
  board.addEventListener('dragend', () => {
    if (dragged) dragged.classList.remove('dragging');
    document.querySelectorAll('.kb-col.drag-over').forEach(c => c.classList.remove('drag-over'));
    dragged = null;
  });
  board.querySelectorAll('.kb-col').forEach(col => {
    col.addEventListener('dragover', e => {
      e.preventDefault();
      col.classList.add('drag-over');
    });
    col.addEventListener('dragleave', e => {
      if (!col.contains(e.relatedTarget)) col.classList.remove('drag-over');
    });
    col.addEventListener('drop', e => {
      e.preventDefault();
      col.classList.remove('drag-over');
      if (!dragged) return;
      const novaEtapa = col.dataset.etp;
      const prgCodigo = dragged.dataset.prg;
      const etapaAnterior = dragged.closest('.kb-col-body').dataset.etp;
      if (novaEtapa === '0' || novaEtapa === etapaAnterior) return;

      const body = col.querySelector('.kb-col-body');
      const empty = body.querySelector('.kb-col-empty');
      if (empty) empty.remove();
      body.appendChild(dragged);
      atualizarContadores();

      fetch('?action=atualizar_etapa', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded', 'X-Requested-With': 'XMLHttpRequest' },
        body: 'action=atualizar_etapa&prg_codigo=' + encodeURIComponent(prgCodigo) + '&etp_codigo=' + encodeURIComponent(novaEtapa),
      })
        .then(r => r.json())
        .then(data => {
          if (data.error || !data.ok) {
            alert(data.error || 'Não foi possível mover o pedido.');
            window.location.reload();
          }
        })
        .catch(() => {
          alert('Erro ao mover o pedido.');
          window.location.reload();
        });
    });
  });

  function atualizarContadores() {
    board.querySelectorAll('.kb-col').forEach(col => {
      const body = col.querySelector('.kb-col-body');
      const count = body.querySelectorAll('.kb-card').length;
      col.querySelector('.kb-col-count').textContent = count;
    });
  }
})();
</script>
</body>
</html>
