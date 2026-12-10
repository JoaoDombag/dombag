<?php
require_once $_SERVER['DOCUMENT_ROOT'] . '/config/config.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/modules/login/auth.php';
// ══════════════════════════════════════════════════
//  DOMBAG — CRM: Sincronizar WhatsApp dos Vendedores
//  Só cuida da conexão (QR Code) de cada vendedor com o serviço
//  Node.js (whatsapp-service/, via whatsapp-web.js). A sincronização
//  de contatos em si acontece em /modules/crm/whatsapp_contatos.php.
// ══════════════════════════════════════════════════

// WHATS_SERVICE_URL vem de config/config.php (ajustável por ambiente).
// Lista de vendedores vem do ERP (Postgres, somente leitura): representantes
// com USU_CODIGO vinculado.
$vendedores = crmVendedoresRepresentantes();
?>
<!DOCTYPE html>
<html lang="pt-br" data-theme="<?= htmlspecialchars(dombagTema()) ?>">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Sincronizar WhatsApp | DOMBAG</title>
  <link rel="stylesheet" href="/public/css/unified_admin.css?v=20261210">
  <?php require_once $_SERVER['DOCUMENT_ROOT'] . '/shared/app_icone.php'; appHeadTags(); ?>
  <style>
    *, *::before, *::after { margin: 0; padding: 0; box-sizing: border-box; }
    body { font-family: 'Encode Sans', 'Segoe UI', system-ui, sans-serif; background: var(--blue-deep); color: var(--text-primary); overflow: hidden; height: 100vh; }
    .app-wrapper { display: flex; height: 100vh; overflow: hidden; }
    .main { flex: 1; display: flex; flex-direction: column; overflow: hidden; min-width: 0; }

    .topbar { padding: 14px 24px; border-bottom: 1px solid var(--border); display: flex; align-items: center; justify-content: space-between; background: var(--blue-mid); flex-shrink: 0; gap: 12px; }
    .page-title h1 { font-size: 17px; font-weight: 600; letter-spacing: -.2px; }
    .page-title p  { font-size: 11.5px; color: var(--text-muted); margin-top: 1px; }

    .content { flex: 1; overflow-y: auto; padding: 24px; display: flex; flex-direction: column; gap: 20px; }
    /* celular: .content vira display:block (unified_admin.css) e o gap some */
    @media(max-width:768px){ .content > * + * { margin-top:20px; } }

    .conn-hint { font-size: 11px; color: var(--text-muted); }
    .conn-hint a { color: inherit; text-decoration: underline; }

    .panel { background: var(--card-bg); border: 1px solid var(--border); border-radius: var(--radius); overflow: hidden; }
    .panel-head { padding: 14px 20px; border-bottom: 1px solid var(--border); display: flex; align-items: center; justify-content: space-between; }
    .panel-head h2 { font-size: 14px; font-weight: 600; }
    .count-badge { font-size: 11px; font-weight: 700; padding: 3px 10px; border-radius: 20px; background: rgba(12,183,242,.12); color: var(--blue-light); }

    .vendedores-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(260px, 1fr)); gap: 14px; padding: 18px 20px; }
    .vend-card { border: 1px solid var(--border); border-radius: 10px; padding: 14px; display: flex; flex-direction: column; gap: 10px; background: var(--tooltip-bg); }
    .vend-head { display: flex; align-items: center; justify-content: space-between; gap: 8px; }
    .vend-nome { font-size: 13.5px; font-weight: 600; }
    .status-pill { font-size: 10.5px; font-weight: 700; padding: 3px 9px; border-radius: 20px; text-transform: uppercase; letter-spacing: .3px; white-space: nowrap; }
    .st-off  { background: rgba(148,163,184,.15); color: #94a3b8; }
    .st-wait { background: rgba(234,179,8,.15); color: #eab308; }
    .st-on   { background: rgba(34,197,94,.15); color: #22c55e; }
    .st-err  { background: rgba(239,68,68,.15); color: #ef4444; }

    .vend-actions { display: flex; gap: 8px; }
    .btn-sm { flex: 1; font-size: 11.5px; font-weight: 600; padding: 7px 10px; border-radius: 6px; border: 1px solid var(--border); background: transparent; color: var(--text-primary); cursor: pointer; transition: background .12s; }
    .btn-sm:hover { background: rgba(255,255,255,.06); }
    .btn-sm.primary { background: var(--blue-accent); border-color: var(--blue-accent); color: #fff; }
    .btn-sm.primary:hover { background: #0090bd; }
    .btn-sm.danger { color: #ef4444; }
    .btn-sm:disabled { opacity: .5; cursor: not-allowed; }

    /* Modal QR */
    .modal-backdrop { position: fixed; inset: 0; background: rgba(0,0,0,.55); display: none; align-items: center; justify-content: center; z-index: 50; }
    .modal-backdrop.open { display: flex; }
    .modal-box { background: var(--card-bg); border: 1px solid var(--border); border-radius: 12px; padding: 24px; width: 340px; text-align: center; }
    .modal-box h3 { font-size: 14.5px; margin-bottom: 4px; }
    .modal-box p { font-size: 12px; color: var(--text-muted); margin-bottom: 16px; }
    .qr-frame { width: 220px; height: 220px; margin: 0 auto 16px; border-radius: 8px; background: #fff; display: flex; align-items: center; justify-content: center; overflow: hidden; }
    .qr-frame img { width: 100%; height: 100%; object-fit: contain; }
    .qr-status { font-size: 12px; color: var(--text-muted); margin-bottom: 14px; }
    .modal-close { font-size: 12px; font-weight: 600; padding: 8px 16px; border-radius: 6px; border: 1px solid var(--border); background: transparent; color: var(--text-primary); cursor: pointer; }
  </style>
</head>
<body>
<div class="app-wrapper">
  <?php include $_SERVER['DOCUMENT_ROOT'] . '/shared/sidebar.php'; ?>
  <div class="main">

    <header class="topbar">
      <div class="page-title">
        <h1>Sincronizar WhatsApp dos Vendedores</h1>
        <p>Conecta a sessão do WhatsApp Web de cada vendedor — necessário antes de sincronizar contatos</p>
      </div>
    </header>

    <div class="content">

      <p class="conn-hint">Serviço Node.js: <?= htmlspecialchars(WHATS_SERVICE_URL) ?></p>

      <div class="panel">
        <div class="panel-head">
          <h2>Vendedores</h2>
          <span class="count-badge"><?= count($vendedores) ?></span>
        </div>
        <div class="vendedores-grid">
          <?php foreach ($vendedores as $v): ?>
          <div class="vend-card" data-usu="<?= (int)$v['usu_codigo'] ?>">
            <div class="vend-head">
              <span class="vend-nome"><?= htmlspecialchars($v['nome']) ?></span>
              <span class="status-pill st-off" data-status-pill>Desconectado</span>
            </div>
            <div class="vend-actions">
              <button class="btn-sm primary" data-action="conectar">Conectar</button>
              <button class="btn-sm danger" data-action="desconectar" disabled>Desconectar</button>
            </div>
          </div>
          <?php endforeach; ?>
        </div>
      </div>

    </div>
  </div>
</div>

<div class="modal-backdrop" id="qrModal">
  <div class="modal-box">
    <h3>Conectar WhatsApp</h3>
    <p>Abra o WhatsApp no celular do vendedor → Aparelhos conectados → Conectar um aparelho, e aponte a câmera para o QR Code.</p>
    <div class="qr-frame" id="qrFrame"><span style="color:#888;font-size:12px;">Gerando QR Code…</span></div>
    <div class="qr-status" id="qrStatus">Aguardando leitura…</div>
    <button class="modal-close" onclick="fecharModal()">Fechar</button>
  </div>
</div>

<script>
const SERVICE_URL = <?= json_encode(WHATS_SERVICE_URL) ?>;
let pollTimer = null;

const statusLabels = {
  desconectado: ['Desconectado', 'st-off'],
  aguardando_qr: ['Aguardando QR Code', 'st-wait'],
  conectado: ['Conectado', 'st-on'],
  falha_autenticacao: ['Falha de autenticação', 'st-err'],
};

function fecharModal() {
  document.getElementById('qrModal').classList.remove('open');
  if (pollTimer) clearInterval(pollTimer);
  pollTimer = null;
}

function atualizarCard(card, status) {
  const [label, cls] = statusLabels[status] || statusLabels.desconectado;
  const pill = card.querySelector('[data-status-pill]');
  pill.textContent = label;
  pill.className = 'status-pill ' + cls;
  card.querySelector('[data-action="desconectar"]').disabled = status !== 'conectado';
}

async function consultarStatusInicial(usu, card) {
  try {
    const r = await fetch(`${SERVICE_URL}/session/${usu}/status`);
    const data = await r.json();
    atualizarCard(card, data.status || 'desconectado');
  } catch (e) {
    atualizarCard(card, 'desconectado');
  }
}

async function conectar(usu, card) {
  document.getElementById('qrFrame').innerHTML = '<span style="color:#888;font-size:12px;">Gerando QR Code…</span>';
  document.getElementById('qrStatus').textContent = 'Iniciando sessão…';
  document.getElementById('qrModal').classList.add('open');

  try {
    await fetch(`${SERVICE_URL}/session/${usu}/start`, { method: 'POST' });
  } catch (e) {
    document.getElementById('qrStatus').textContent = 'Não foi possível falar com o serviço Node.js em ' + SERVICE_URL + '. Ele está rodando?';
    return;
  }

  if (pollTimer) clearInterval(pollTimer);
  pollTimer = setInterval(() => pollStatus(usu, card), 2000);
  pollStatus(usu, card);
}

async function pollStatus(usu, card) {
  try {
    const r = await fetch(`${SERVICE_URL}/session/${usu}/status`);
    const data = await r.json();
    const status = data.status || 'desconectado';
    const qr = data.qr;

    atualizarCard(card, status);

    if (status === 'aguardando_qr' && qr) {
      document.getElementById('qrFrame').innerHTML = `<img src="${qr}" alt="QR Code">`;
      document.getElementById('qrStatus').textContent = 'Aguardando leitura…';
    } else if (status === 'conectado') {
      document.getElementById('qrStatus').textContent = 'Conectado! Pode fechar esta janela.';
      clearInterval(pollTimer);
      pollTimer = null;
    } else if (status === 'falha_autenticacao') {
      document.getElementById('qrStatus').textContent = 'Falha de autenticação. Tente novamente.';
      clearInterval(pollTimer);
      pollTimer = null;
    }
  } catch (e) {
    document.getElementById('qrStatus').textContent = 'Erro ao consultar status do serviço.';
  }
}

async function desconectar(usu, card, btn) {
  if (!confirm('Desconectar o WhatsApp deste vendedor?')) return;
  btn.disabled = true;
  try {
    await fetch(`${SERVICE_URL}/session/${usu}/logout`, { method: 'POST' });
    atualizarCard(card, 'desconectado');
  } catch (e) {
    alert('Não foi possível falar com o serviço Node.js em ' + SERVICE_URL);
  } finally {
    btn.disabled = false;
  }
}

document.querySelectorAll('.vend-card').forEach((card) => {
  const usu = card.dataset.usu;
  card.querySelector('[data-action="conectar"]').addEventListener('click', () => conectar(usu, card));
  card.querySelector('[data-action="desconectar"]').addEventListener('click', (e) => desconectar(usu, card, e.target));
  consultarStatusInicial(usu, card);
});
</script>
</body>
</html>
