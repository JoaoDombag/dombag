<?php
declare(strict_types=1);
require_once $_SERVER['DOCUMENT_ROOT'] . '/config/config.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/modules/login/auth.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/shared/crm_dados.php';
crmSoAdmin(usuCodigo());   // vendedor: painel WhatsApp no Dashboard de Vendas

// ══════════════════════════════════════════════════════════════════════════════
//  DOMBAG — CRM: Funil de oportunidades (/crm/funil)
//  Quadro por etapa (Prospecção → Ganho/Perdido). Cada vendedor vê e mexe nas
//  próprias oportunidades; o administrador escolhe o vendedor.
// ══════════════════════════════════════════════════════════════════════════════

$eu = usuCodigo();
if (empty($_SESSION['crm_csrf'])) {
    $_SESSION['crm_csrf'] = bin2hex(random_bytes(32));
}

// ── Busca de clientes do ERP (formulário) ─────────────────────────────────────
if (($_GET['acao'] ?? '') === 'clientes') {
    header('Content-Type: application/json; charset=utf-8');
    try {
        echo json_encode(crmBuscarClientes(dbPG(), (string) ($_GET['q'] ?? '')), JSON_UNESCAPED_UNICODE);
    } catch (Throwable $ex) {
        echo '[]';
    }
    exit;
}

// ── Ações (AJAX, POST com CSRF) ───────────────────────────────────────────────
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    header('Content-Type: application/json; charset=utf-8');
    $resp = static fn (array $d) => exit(json_encode($d, JSON_UNESCAPED_UNICODE));
    if (!hash_equals($_SESSION['crm_csrf'], (string) ($_POST['csrf'] ?? ''))) {
        $resp(['ok' => false, 'msg' => 'Sessão expirada. Recarregue a página e tente de novo.']);
    }
    try {
        $alvo  = crmAlvo($eu);
        $admin = $alvo['admin'];
        $id    = (int) ($_POST['id'] ?? 0);
        $o     = $id > 0 ? crmOportunidade($id) : null;
        if ($id > 0 && !crmPodeEditar($o, $eu, $admin)) {
            $resp(['ok' => false, 'msg' => 'Oportunidade não encontrada.']);
        }
        switch ((string) ($_POST['acao'] ?? '')) {
            case 'salvar':
                [$d, $erros] = crmValidarOportunidade($_POST);
                if ($erros) {
                    $resp(['ok' => false, 'msg' => implode(' ', $erros)]);
                }
                $novo = crmSalvarOportunidade($id, $alvo['uid'], $d);
                $resp(['ok' => true, 'msg' => 'Oportunidade salva.', 'id' => $novo]);
            case 'mover':
                $etapa = (string) ($_POST['etapa'] ?? '');
                if (!$o || !isset(CRM_ETAPAS[$etapa])) {
                    $resp(['ok' => false, 'msg' => 'Etapa inválida.']);
                }
                crmMoverOportunidade($id, $etapa);
                $resp(['ok' => true]);
            case 'excluir':
                if (!$o) {
                    $resp(['ok' => false, 'msg' => 'Oportunidade não encontrada.']);
                }
                crmExcluirOportunidade($id);
                $resp(['ok' => true, 'msg' => 'Oportunidade excluída.']);
        }
        $resp(['ok' => false, 'msg' => 'Ação desconhecida.']);
    } catch (Throwable $ex) {
        error_log('[CRM FUNIL] ' . $ex->getMessage());
        $resp(['ok' => false, 'msg' => 'Erro ao salvar. Tente de novo.']);
    }
}

$e     = static fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$moeda = static fn ($v) => 'R$ ' . number_format((float) $v, 2, ',', '.');
$erro  = '';
$alvo  = ['uid' => $eu, 'admin' => false, 'nome' => '', 'vendedores' => []];
$ops   = [];
try {
    $alvo = crmAlvo($eu);
    $ops  = crmOportunidades($alvo['uid']);
} catch (Throwable $ex) {
    error_log('[CRM FUNIL] ' . $ex->getMessage());
    $erro = 'Não foi possível ler o funil. Entre de novo no sistema para concluir a atualização do banco e recarregue.';
}
$porEtapa = array_fill_keys(array_keys(CRM_ETAPAS), []);
foreach ($ops as $o) {
    $porEtapa[$o['OPO_ETAPA']][] = $o;
}
$hoje = date('Y-m-d');
?>
<!DOCTYPE html>
<html lang="pt-br" data-theme="<?= $e(dombagTema()) ?>">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>CRM · Funil | DOMBAG</title>
<link rel="stylesheet" href="/public/css/unified_admin.css?v=20261210">
<?php require_once $_SERVER['DOCUMENT_ROOT'] . '/shared/app_icone.php'; appHeadTags(); ?>
<?= crmCss() ?>
<style>
  .fn-topo { display: flex; justify-content: space-between; align-items: center; gap: 10px; flex-wrap: wrap; margin-bottom: 12px; }
  .fn-quadro { display: grid; grid-template-columns: repeat(6, minmax(220px, 1fr)); gap: 12px; overflow-x: auto; padding-bottom: 8px; scroll-snap-type: x mandatory; }
  .fn-col { background: rgba(127,127,127,.06); border: 1px solid var(--border); border-radius: 10px; display: flex; flex-direction: column; min-height: 200px; scroll-snap-align: start; }
  .fn-col.sobre { outline: 2px dashed var(--accent, #1877f2); }
  .fn-col-topo { padding: 10px 12px; border-bottom: 1px solid var(--border); }
  .fn-col-topo b { font-size: 13px; }
  .fn-col-topo span { display: block; font-size: 11.5px; color: var(--text-muted); }
  .fn-cards { padding: 8px; display: flex; flex-direction: column; gap: 8px; flex: 1; }
  .fn-card { background: var(--card, var(--bg-card, #fff1)); border: 1px solid var(--border); border-radius: 8px; padding: 9px 10px; cursor: grab; font-size: 12.5px; }
  .fn-card:active { cursor: grabbing; }
  .fn-card b { display: block; font-size: 13px; margin-bottom: 2px; }
  .fn-card .v { font-weight: 700; color: var(--teal); }
  .fn-card .atraso { color: var(--red); font-weight: 600; }
  .fn-card select { margin-top: 6px; width: 100%; min-height: 32px; font-size: 12px; }
  dialog.fn-dlg { border: 1px solid var(--border); border-radius: 12px; padding: 0; width: min(560px, 94vw); background: var(--bg, #1b2330); color: var(--text); }
  dialog.fn-dlg::backdrop { background: rgba(0,0,0,.5); }
  .fn-form { padding: 18px 20px; display: grid; grid-template-columns: 1fr 1fr; gap: 12px; }
  .fn-form .inteiro { grid-column: 1 / -1; }
  .fn-form textarea { min-height: 90px; width: 100%; }
  .fn-sug { position: relative; }
  .fn-sug ul { position: absolute; left: 0; right: 0; top: 100%; z-index: 5; list-style: none; margin: 2px 0 0; padding: 0; background: var(--bg, #1b2330); border: 1px solid var(--border); border-radius: 8px; max-height: 220px; overflow-y: auto; }
  .fn-sug li { padding: 8px 10px; cursor: pointer; font-size: 12.5px; }
  .fn-sug li:hover { background: rgba(127,127,127,.12); }
  .fn-rodape { display: flex; gap: 8px; justify-content: space-between; padding: 0 20px 18px; flex-wrap: wrap; }
  @media (max-width: 1100px) { .fn-quadro { grid-template-columns: repeat(6, 78vw); } }
  @media (max-width: 600px) { .fn-form { grid-template-columns: 1fr; } }
</style>
</head>
<body>
<div class="app-wrapper">
  <?php include $_SERVER['DOCUMENT_ROOT'] . '/shared/sidebar.php'; ?>
  <div class="main">
    <header class="topbar">
      <div class="topbar-left"><div class="page-title">
        <h1>CRM · Funil de oportunidades</h1>
        <p>Negociações em andamento<?= $alvo['admin'] && $alvo['uid'] !== $eu ? ' de ' . $e($alvo['nome']) : '' ?>. Arraste o cartão para mudar de etapa.</p>
      </div></div>
    </header>
    <div class="content">
      <?= crmAbas('/crm/funil', $alvo) ?>
      <?php if ($erro !== ''): ?>
        <div class="crm-aviso alert-err"><?= $e($erro) ?></div>
      <?php else: ?>
        <div class="fn-topo">
          <div class="crm-muted" id="fn-msg"></div>
          <button class="btn-primary" type="button" onclick="abrir(0)">Nova oportunidade</button>
        </div>
        <div class="fn-quadro">
          <?php foreach (CRM_ETAPAS as $k => $rot):
              $lista = $porEtapa[$k];
              $soma  = array_sum(array_map(fn($o) => (float) $o['OPO_VALOR'], $lista)); ?>
            <div class="fn-col" data-etapa="<?= $e($k) ?>">
              <div class="fn-col-topo"><b><?= $e($rot) ?></b><span><?= count($lista) ?> · <?= $e($moeda($soma)) ?></span></div>
              <div class="fn-cards">
                <?php foreach ($lista as $o):
                    $atrasada = $o['OPO_PREVISAO'] && $o['OPO_PREVISAO'] < $hoje && !in_array($k, ['ganho', 'perdido'], true); ?>
                  <div class="fn-card" draggable="true" data-id="<?= (int) $o['OPO_CODIGO'] ?>" onclick="abrir(<?= (int) $o['OPO_CODIGO'] ?>)">
                    <b><?= $e($o['OPO_TITULO']) ?></b>
                    <div><?= $o['CLI_CODIGO'] ? '<span class="crm-tag cli">' . (int) $o['CLI_CODIGO'] . '</span> ' : '' ?><?= $e($o['OPO_CLIENTE']) ?></div>
                    <div><span class="v"><?= $e($moeda($o['OPO_VALOR'])) ?></span>
                      <?php if ($o['OPO_PREVISAO']): ?> · <span class="<?= $atrasada ? 'atraso' : '' ?>"><?= $e(date('d/m/Y', strtotime((string) $o['OPO_PREVISAO']))) ?></span><?php endif; ?></div>
                    <select aria-label="Mudar etapa" onclick="event.stopPropagation()" onchange="mover(<?= (int) $o['OPO_CODIGO'] ?>, this.value)">
                      <?php foreach (CRM_ETAPAS as $k2 => $r2): ?><option value="<?= $e($k2) ?>" <?= $k2 === $k ? 'selected' : '' ?>><?= $e($r2) ?></option><?php endforeach; ?>
                    </select>
                  </div>
                <?php endforeach; ?>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>
  </div>
</div>

<dialog class="fn-dlg" id="dlg">
  <form class="fn-form" id="fn-form" onsubmit="salvar(event)">
    <div class="inteiro"><b id="dlg-titulo">Nova oportunidade</b></div>
    <input type="hidden" name="id" id="f-id">
    <input type="hidden" name="cli_codigo" id="f-cli">
    <div class="field inteiro"><label for="f-titulo">O que está sendo negociado *</label><input type="text" name="titulo" id="f-titulo" maxlength="150" required placeholder="Ex.: 2.000 big bags 90x90x120"></div>
    <div class="field inteiro fn-sug"><label for="f-cliente">Cliente *</label>
      <input type="text" name="cliente" id="f-cliente" maxlength="150" autocomplete="off" placeholder="Digite para buscar no ERP, ou o nome de um cliente novo">
      <ul id="f-sug" hidden></ul></div>
    <div class="field"><label for="f-valor">Valor (R$)</label><input type="text" name="valor" id="f-valor" inputmode="decimal" placeholder="0,00"></div>
    <div class="field"><label for="f-prev">Previsão de fechamento</label><input type="date" name="previsao" id="f-prev"></div>
    <div class="field"><label for="f-etapa">Etapa</label><select name="etapa" id="f-etapa">
      <?php foreach (CRM_ETAPAS as $k => $rot): ?><option value="<?= $e($k) ?>"><?= $e($rot) ?></option><?php endforeach; ?></select></div>
    <div class="field" id="f-perda-box"><label for="f-perda">Motivo da perda</label><input type="text" name="motivo_perda" id="f-perda" maxlength="200"></div>
    <div class="field inteiro"><label for="f-notas">Anotações</label><textarea name="notas" id="f-notas" maxlength="5000"></textarea></div>
    <div class="inteiro crm-muted" id="dlg-msg"></div>
  </form>
  <div class="fn-rodape">
    <button class="btn-perigo btn-secondary" type="button" id="b-excluir" onclick="excluir()" style="color:var(--red);">Excluir</button>
    <span style="display:flex;gap:8px;margin-left:auto;">
      <button class="btn-secondary" type="button" onclick="document.getElementById('dlg').close()">Cancelar</button>
      <button class="btn-primary" type="submit" form="fn-form">Salvar</button>
    </span>
  </div>
</dialog>

<script>
const CSRF = <?= json_encode($_SESSION['crm_csrf']) ?>;
const USU  = <?= json_encode($alvo['admin'] ? $alvo['uid'] : 0) ?>;
const OPS  = <?= json_encode(array_column(array_map(fn($o) => [
    'id' => (int) $o['OPO_CODIGO'], 'titulo' => $o['OPO_TITULO'], 'cliente' => $o['OPO_CLIENTE'], 'cli' => $o['CLI_CODIGO'],
    'valor' => number_format((float) $o['OPO_VALOR'], 2, ',', '.'), 'previsao' => $o['OPO_PREVISAO'], 'etapa' => $o['OPO_ETAPA'],
    'notas' => $o['OPO_NOTAS'], 'perda' => $o['OPO_MOTIVO_PERDA']], $ops), null, 'id'), JSON_UNESCAPED_UNICODE) ?>;
const dlg = document.getElementById('dlg');
const $ = id => document.getElementById(id);

async function post(dados) {
  const corpo = new URLSearchParams({ csrf: CSRF, ...dados });
  if (USU) corpo.set('usu', USU);
  const r = await fetch(location.pathname + location.search, { method: 'POST', body: corpo });
  try { return await r.json(); } catch (e) { return { ok: false, msg: 'Resposta inválida do servidor (HTTP ' + r.status + ').' }; }
}
function perdaVisivel() { $('f-perda-box').style.visibility = $('f-etapa').value === 'perdido' ? 'visible' : 'hidden'; }
$('f-etapa').addEventListener('change', perdaVisivel);

function abrir(id) {
  const o = OPS[id] || { id: 0, titulo: '', cliente: '', cli: '', valor: '', previsao: '', etapa: 'prospeccao', notas: '', perda: '' };
  $('dlg-titulo').textContent = id ? 'Editar oportunidade' : 'Nova oportunidade';
  $('f-id').value = o.id || ''; $('f-titulo').value = o.titulo; $('f-cliente').value = o.cliente; $('f-cli').value = o.cli || '';
  $('f-valor').value = o.valor; $('f-prev').value = o.previsao || ''; $('f-etapa').value = o.etapa; $('f-notas').value = o.notas || '';
  $('f-perda').value = o.perda || ''; $('dlg-msg').textContent = ''; $('b-excluir').style.display = id ? '' : 'none';
  perdaVisivel(); dlg.showModal(); $('f-titulo').focus();
}
async function salvar(ev) {
  ev.preventDefault();
  const j = await post({ acao: 'salvar', ...Object.fromEntries(new FormData($('fn-form'))) });
  if (!j.ok) { $('dlg-msg').style.color = 'var(--red)'; $('dlg-msg').textContent = j.msg; return; }
  location.reload();
}
async function excluir() {
  if (!confirm('Excluir esta oportunidade?')) return;
  const j = await post({ acao: 'excluir', id: $('f-id').value });
  if (j.ok) location.reload(); else { $('dlg-msg').textContent = j.msg; }
}
async function mover(id, etapa) {
  const j = await post({ acao: 'mover', id, etapa });
  if (j.ok) location.reload(); else $('fn-msg').textContent = j.msg;
}

// Arrastar e soltar entre as colunas
let arrastando = 0;
document.querySelectorAll('.fn-card').forEach(c => c.addEventListener('dragstart', ev => { arrastando = +c.dataset.id; ev.dataTransfer.effectAllowed = 'move'; }));
document.querySelectorAll('.fn-col').forEach(col => {
  col.addEventListener('dragover', ev => { ev.preventDefault(); col.classList.add('sobre'); });
  col.addEventListener('dragleave', () => col.classList.remove('sobre'));
  col.addEventListener('drop', ev => {
    ev.preventDefault(); col.classList.remove('sobre');
    if (arrastando && OPS[arrastando] && OPS[arrastando].etapa !== col.dataset.etapa) mover(arrastando, col.dataset.etapa);
  });
});

// Busca de cliente no ERP
let tBusca = null;
$('f-cliente').addEventListener('input', () => {
  $('f-cli').value = '';
  clearTimeout(tBusca);
  const q = $('f-cliente').value.trim();
  if (q.length < 2) { $('f-sug').hidden = true; return; }
  tBusca = setTimeout(async () => {
    const r = await fetch(location.pathname + '?acao=clientes&q=' + encodeURIComponent(q));
    const lista = await r.json().catch(() => []);
    const ul = $('f-sug'); ul.innerHTML = '';
    lista.forEach(c => {
      const li = document.createElement('li');
      li.textContent = c.cli_codigo + ' · ' + c.nome + (c.cidade ? ' (' + c.cidade + ')' : '');
      li.onclick = () => { $('f-cliente').value = c.nome; $('f-cli').value = c.cli_codigo; ul.hidden = true; };
      ul.appendChild(li);
    });
    ul.hidden = !lista.length;
  }, 300);
});
</script>
</body>
</html>
