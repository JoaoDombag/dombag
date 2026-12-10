<?php
require_once $_SERVER['DOCUMENT_ROOT'] . '/config/config.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/modules/login/auth.php';

// ══════════════════════════════════════════════════
//  DOMBAG — Console SQL (somente administradores)
// ══════════════════════════════════════════════════

try {
    $__pdo  = dbPDO();
    $__row  = $__pdo->prepare('SELECT USU_ADMIN FROM USUARIOS WHERE USU_CODIGO = :c');
    $__row->execute([':c' => (int)($_SESSION['usu_codigo'] ?? 0)]);
    if (!$__row->fetchColumn()) {
        http_response_code(403);
        include $_SERVER['DOCUMENT_ROOT'] . '/shared/403.php';
        exit;
    }
} catch (Throwable) {
    http_response_code(403);
    exit('Acesso negado.');
}

$pdo     = dbPDO();
$result  = null;   // ['type' => 'rows'|'affected'|'error', ...]
$sql_in  = '';
$resetMsg = null;  // ['ok' => bool, 'msg' => string]

$action = $_POST['action'] ?? '';

// ── Reset da base ─────────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'reset') {
    $confirm = trim($_POST['confirm'] ?? '');
    if ($confirm !== 'RESETAR') {
        $resetMsg = ['ok' => false, 'msg' => 'Digite RESETAR para confirmar.'];
    } else {
        try {
            $todasTabelas = $pdo->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);
            $manter       = array_intersect($_POST['manter'] ?? [], $todasTabelas);
            $tables       = array_diff($todasTabelas, $manter);

            $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
            foreach ($tables as $t) {
                $pdo->exec("DROP TABLE IF EXISTS `{$t}`");
            }
            $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
            unset($_SESSION['mig_ok']);
            $resetMsg = ['ok' => true, 'msg' => count($tables) . ' tabela(s) removida(s), ' . count($manter) . ' mantida(s). Faça logout e login para re-rodar as migrations.'];
        } catch (Throwable $e) {
            $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
            $resetMsg = ['ok' => false, 'msg' => $e->getMessage()];
        }
    }
}

// ── Lista de tabelas para a Zona de Perigo ──────────────────────────────────────
$tabelasReset = $pdo->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);
sort($tabelasReset);

// ── Console SQL ───────────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === '') {
    $sql_in = trim($_POST['sql'] ?? '');

    if ($sql_in === '') {
        $result = ['type' => 'error', 'msg' => 'Informe o SQL a executar.'];
    } else {
        try {
            $stmt = $pdo->query($sql_in);

            // Se retornou linhas (SELECT / SHOW / DESCRIBE / EXPLAIN …)
            if ($stmt && $stmt->columnCount() > 0) {
                $rows    = $stmt->fetchAll(PDO::FETCH_ASSOC);
                $cols    = $rows ? array_keys($rows[0]) : [];
                $result  = ['type' => 'rows', 'cols' => $cols, 'rows' => $rows];
            } else {
                $affected = $stmt ? $stmt->rowCount() : $pdo->exec($sql_in);
                $result   = ['type' => 'affected', 'count' => (int)$affected];
            }
        } catch (PDOException $ex) {
            $result = ['type' => 'error', 'msg' => $ex->getMessage()];
        }
    }
}
?>
<!DOCTYPE html>
<html lang="pt-br" data-theme="<?= htmlspecialchars(dombagTema()) ?>">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Console SQL | DOMBAG</title>
  <link rel="stylesheet" href="/public/css/unified_admin.css?v=20261210">
<?php require_once $_SERVER['DOCUMENT_ROOT'] . '/shared/app_icone.php'; appHeadTags(); ?>
  <style>
.content{display:flex;flex-direction:column;gap:18px;}
/* celular: .content vira display:block (unified_admin.css) e o gap some */
@media(max-width:768px){ .content > * + * { margin-top:18px; } }

.warn-box{background:rgba(239,68,68,.07);border:1px solid rgba(239,68,68,.2);border-radius:8px;padding:11px 16px;font-size:12px;color:rgba(252,165,165,.85);display:flex;align-items:flex-start;gap:8px;line-height:1.5;}

.sql-textarea{
  width:100%;background:rgba(0,0,0,.3);border:1px solid var(--border);
  border-radius:8px;padding:14px 16px;font-size:13.5px;
  font-family:'Cascadia Code','Fira Code','Consolas',monospace;
  color:var(--text-primary);outline:none;resize:vertical;min-height:160px;
  transition:border-color .15s;line-height:1.6;
}
.sql-textarea:focus{border-color:rgba(12,183,242,.55);}
.sql-textarea::placeholder{color:var(--text-muted);}

.form-row{display:flex;align-items:center;gap:10px;flex-wrap:wrap;}
.hint{font-size:11.5px;color:var(--text-muted);}

/* resultado */
.result-box{border-radius:10px;overflow:hidden;border:1px solid var(--border);}
.result-header{padding:10px 18px;display:flex;align-items:center;gap:8px;font-size:12px;font-weight:700;border-bottom:1px solid var(--border);}
.result-header.ok {background:rgba(0,201,167,.08);color:var(--teal);}
.result-header.err{background:rgba(239,68,68,.08);color:var(--red);}
.result-header.info{background:rgba(12,183,242,.08);color:var(--blue-light);}
.result-body{}

.res-table{width:100%;border-collapse:collapse;font-size:12.5px;}
.res-table th{padding:9px 14px;text-align:left;font-size:10.5px;font-weight:700;letter-spacing:.5px;text-transform:uppercase;color:var(--text-muted);background:var(--tooltip-bg);border-bottom:1px solid var(--border);white-space:nowrap;position:sticky;top:0;z-index:2;}
.res-table td{padding:9px 14px;border-bottom:1px solid rgba(255,255,255,.04);color:var(--text-primary);font-variant-numeric:tabular-nums;white-space:pre;}
.res-table tbody tr:last-child td{border-bottom:none;}
.res-table tbody tr:hover td{background:rgba(255,255,255,.025);}
.null-val{color:var(--text-muted);font-style:italic;}

.affected-num{font-size:28px;font-weight:700;letter-spacing:-1px;color:var(--teal);padding:20px 20px 8px;}
.affected-sub{font-size:12px;color:var(--text-muted);padding:0 20px 18px;}
.error-msg{padding:14px 18px;font-size:13px;font-family:'Cascadia Code','Fira Code',monospace;line-height:1.6;color:var(--red);}

.file-hint{font-size:11.5px;color:var(--text-muted);display:flex;align-items:center;gap:6px;}
.file-hint code{font-size:11px;background:rgba(255,255,255,.06);padding:2px 7px;border-radius:4px;color:var(--text-primary);}

/* Zona de perigo */
.danger-zone{border:1px solid rgba(239,68,68,.3);border-radius:10px;overflow:hidden;}
.danger-zone .panel-header{background:rgba(239,68,68,.07);border-bottom:1px solid rgba(239,68,68,.2);}
.danger-zone .panel-title{color:var(--red);}
.danger-body{padding:20px;display:flex;flex-direction:column;gap:14px;}
.danger-desc{font-size:12.5px;color:var(--text-muted);line-height:1.6;}
.danger-desc strong{color:rgba(252,165,165,.9);}
.danger-form{display:flex;align-items:center;gap:10px;flex-wrap:wrap;}
.danger-input{background:rgba(0,0,0,.3);border:1px solid rgba(239,68,68,.3);border-radius:7px;padding:9px 14px;font-size:13px;font-family:'Cascadia Code','Fira Code',monospace;color:var(--text-primary);outline:none;width:180px;transition:border-color .15s;}
.danger-input:focus{border-color:rgba(239,68,68,.7);}
.danger-input::placeholder{color:var(--text-muted);font-family:inherit;}
.btn-danger{display:inline-flex;align-items:center;gap:6px;padding:9px 18px;background:rgba(239,68,68,.15);border:1px solid rgba(239,68,68,.35);border-radius:7px;color:var(--red);font-size:13px;font-weight:600;cursor:pointer;transition:background .15s,border-color .15s;}
.btn-danger:hover{background:rgba(239,68,68,.25);border-color:rgba(239,68,68,.55);}
.reset-msg{padding:10px 16px;border-radius:7px;font-size:12.5px;}
.reset-msg.ok {background:rgba(0,201,167,.1);color:var(--teal);border:1px solid rgba(0,201,167,.2);}
.reset-msg.err{background:rgba(239,68,68,.1);color:var(--red);border:1px solid rgba(239,68,68,.2);}

.keep-tables{border:1px solid var(--border);border-radius:8px;padding:12px 14px;margin-bottom:4px;}
.keep-tables-header{display:flex;align-items:center;justify-content:space-between;font-size:11.5px;font-weight:600;color:var(--text-muted);margin-bottom:10px;}
.keep-tables-actions a{color:var(--blue-light);text-decoration:none;font-weight:600;}
.keep-tables-actions a:hover{text-decoration:underline;}
.keep-tables-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(190px,1fr));gap:6px 14px;max-height:220px;overflow-y:auto;}
.keep-table-opt{display:flex;align-items:center;gap:7px;font-size:12.5px;color:var(--text-primary);cursor:pointer;}
.keep-table-opt input{accent-color:var(--teal);width:14px;height:14px;flex-shrink:0;}
  </style>
</head>
<body>
<div class="app-wrapper">
  <?php include $_SERVER['DOCUMENT_ROOT'] . '/shared/sidebar.php'; ?>
  <div class="main">

    <header class="topbar">
      <div class="topbar-left">
        <div class="page-title">
          <h1>Console SQL</h1>
          <p>Execute SQL diretamente no banco de dados — somente administradores</p>
        </div>
      </div>
    </header>

    <div class="content">

      <!-- Aviso -->
      <div class="warn-box">
        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" style="flex-shrink:0;margin-top:1px"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
        <span>Comandos executados aqui <strong>não são reversíveis</strong>. Para registar alterações de estrutura, guarde o SQL em <code>atualizabd.sql</code> na raiz do projeto.</span>
      </div>

      <!-- Formulário -->
      <div class="panel">
        <div class="panel-header">
          <span class="panel-title">SQL</span>
          <span class="file-hint">
            <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/></svg>
            histórico em <code>atualizabd.sql</code>
          </span>
        </div>
        <div style="padding:20px;">
          <form method="POST" id="sqlForm">
            <textarea
              class="sql-textarea"
              name="sql"
              id="sqlInput"
              spellcheck="false"
              autocomplete="off"
              placeholder="SELECT * FROM MAQUINAS LIMIT 10;
-- ou --
ALTER TABLE tabela ADD COLUMN coluna VARCHAR(100) NULL;"
            ><?= htmlspecialchars($sql_in) ?></textarea>

            <div class="form-row" style="margin-top:12px;">
              <button type="submit" class="btn-primary" id="btnRun">
                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"><polygon points="5 3 19 12 5 21 5 3"/></svg>
                Executar
              </button>
              <button type="button" class="btn-secondary" onclick="document.getElementById('sqlInput').value='';document.getElementById('sqlInput').focus();">
                Limpar
              </button>
              <span class="hint">Ctrl + Enter para executar</span>
            </div>
          </form>
        </div>
      </div>

      <!-- Resultado -->
      <?php if ($result): ?>
      <div class="result-box">

        <?php if ($result['type'] === 'error'): ?>
          <div class="result-header err">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"><circle cx="12" cy="12" r="10"/><line x1="15" y1="9" x2="9" y2="15"/><line x1="9" y1="9" x2="15" y2="15"/></svg>
            Erro ao executar
          </div>
          <div class="error-msg"><?= htmlspecialchars($result['msg']) ?></div>

        <?php elseif ($result['type'] === 'affected'): ?>
          <div class="result-header ok">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"><polyline points="20 6 9 17 4 12"/></svg>
            Executado com sucesso
          </div>
          <div class="affected-num"><?= $result['count'] ?></div>
          <div class="affected-sub">linha<?= $result['count'] !== 1 ? 's' : '' ?> afetada<?= $result['count'] !== 1 ? 's' : '' ?></div>

        <?php elseif ($result['type'] === 'rows'): ?>
          <div class="result-header info">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><rect x="3" y="3" width="18" height="18" rx="2"/><path d="M3 9h18M3 15h18M9 3v18"/></svg>
            <?= count($result['rows']) ?> linha<?= count($result['rows']) !== 1 ? 's' : '' ?> retornada<?= count($result['rows']) !== 1 ? 's' : '' ?>
          </div>
          <?php if (empty($result['rows'])): ?>
            <div class="affected-sub" style="padding:18px 20px;">Nenhum resultado.</div>
          <?php else: ?>
          <div class="result-body table-wrap">
            <table class="res-table">
              <thead>
                <tr>
                  <?php foreach ($result['cols'] as $col): ?>
                  <th><?= htmlspecialchars($col) ?></th>
                  <?php endforeach; ?>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($result['rows'] as $row): ?>
                <tr>
                  <?php foreach ($row as $val): ?>
                  <td><?php if ($val === null): ?><span class="null-val">NULL</span><?php else: ?><?= htmlspecialchars((string)$val) ?><?php endif; ?></td>
                  <?php endforeach; ?>
                </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
          <?php endif; ?>

        <?php endif; ?>
      </div>
      <?php endif; ?>

      <!-- Zona de perigo -->
      <div class="danger-zone">
        <div class="panel-header">
          <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" style="color:var(--red)"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
          <span class="panel-title">Zona de Perigo</span>
        </div>
        <div class="danger-body">
          <p class="danger-desc">
            <strong>Resetar a base apaga todas as tabelas permanentemente.</strong>
            As migrations voltarão a rodar no próximo login, recriando a estrutura do zero.
            Todos os dados serão perdidos.
          </p>

          <?php if ($resetMsg): ?>
            <div class="reset-msg <?= $resetMsg['ok'] ? 'ok' : 'err' ?>">
              <?= htmlspecialchars($resetMsg['msg']) ?>
            </div>
          <?php endif; ?>

          <form method="POST" id="resetForm" onsubmit="return confirmReset(event)">
            <input type="hidden" name="action" value="reset">

            <?php if ($tabelasReset): ?>
            <div class="keep-tables">
              <div class="keep-tables-header">
                <span>Manter estas tabelas (não serão apagadas)</span>
                <span class="keep-tables-actions">
                  <a href="#" onclick="toggleTodas(true);return false;">marcar todas</a>
                  ·
                  <a href="#" onclick="toggleTodas(false);return false;">desmarcar todas</a>
                </span>
              </div>
              <div class="keep-tables-grid">
                <?php foreach ($tabelasReset as $t): ?>
                <label class="keep-table-opt">
                  <input type="checkbox" name="manter[]" value="<?= htmlspecialchars($t) ?>" class="manter-cb">
                  <?= htmlspecialchars($t) ?>
                </label>
                <?php endforeach; ?>
              </div>
            </div>
            <?php endif; ?>

            <div class="danger-form">
              <input
                type="text"
                name="confirm"
                class="danger-input"
                placeholder="Digite RESETAR"
                autocomplete="off"
                spellcheck="false"
                id="resetInput"
              >
              <button type="submit" class="btn-danger">
                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"><polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"/><path d="M10 11v6M14 11v6"/><path d="M9 6V4a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v2"/></svg>
                Resetar base
              </button>
            </div>
          </form>
        </div>
      </div>

    </div><!-- /content -->
  </div><!-- /main -->
</div><!-- /app-wrapper -->

<script>
// Ctrl+Enter executa
document.getElementById('sqlInput').addEventListener('keydown', function(e) {
  if ((e.ctrlKey || e.metaKey) && e.key === 'Enter') {
    e.preventDefault();
    document.getElementById('sqlForm').submit();
  }
});

// Foco automático no textarea
document.getElementById('sqlInput').focus();
const ta = document.getElementById('sqlInput');
ta.selectionStart = ta.selectionEnd = ta.value.length;

// Marcar/desmarcar todas as tabelas a manter
function toggleTodas(marcar) {
  document.querySelectorAll('.manter-cb').forEach(cb => cb.checked = marcar);
}

// Confirmação extra antes de resetar
function confirmReset(e) {
  const val = document.getElementById('resetInput').value.trim();
  if (val !== 'RESETAR') return true; // servidor valida também
  const mantidas = document.querySelectorAll('.manter-cb:checked').length;
  const msg = mantidas > 0
    ? `Tem certeza? Esta ação apaga todas as tabelas, exceto as ${mantidas} marcada(s) para manter. Não pode ser desfeita.`
    : 'Tem certeza? Esta ação apaga TODAS as tabelas e não pode ser desfeita.';
  return confirm(msg);
}
</script>
</body>
</html>
