<?php
require_once $_SERVER['DOCUMENT_ROOT'] . '/config/config.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/modules/login/auth.php';
// ══════════════════════════════════════════════════
//  DOMBAG — CRM: Contatos do WhatsApp
//  Sincroniza a agenda do WhatsApp Web de cada vendedor (via
//  whatsapp-service/, whatsapp-web.js) e mostra numa lista única, com
//  filtros, vendedor de origem e data do último contato.
//  O vendedor precisa estar conectado — ver Sincronizar WhatsApp.
// ══════════════════════════════════════════════════

// WHATS_SERVICE_URL vem de config/config.php (ajustável por ambiente).
// Lista de vendedores vem do ERP (Postgres, somente leitura): representantes
// com USU_CODIGO vinculado. Nada é gravado no banco por esta página — a
// lista de contatos sincronizados fica no localStorage deste navegador.
$vendedores = crmVendedoresRepresentantes();
?>
<!DOCTYPE html>
<html lang="pt-br" data-theme="<?= htmlspecialchars(dombagTema()) ?>">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Contatos do WhatsApp | DOMBAG</title>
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

    .sync-bar { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; }
    select, input[type=text] { background: var(--tooltip-bg); border: 1px solid var(--border); border-radius: 6px; padding: 8px 12px; font-size: 12.5px; color: var(--text-primary); }
    .status-pill { font-size: 10.5px; font-weight: 700; padding: 3px 9px; border-radius: 20px; text-transform: uppercase; letter-spacing: .3px; white-space: nowrap; }
    .st-off  { background: rgba(148,163,184,.15); color: #94a3b8; }
    .st-wait { background: rgba(234,179,8,.15); color: #eab308; }
    .st-on   { background: rgba(34,197,94,.15); color: #22c55e; }
    .st-err  { background: rgba(239,68,68,.15); color: #ef4444; }

    .btn { font-size: 12px; font-weight: 600; padding: 8px 14px; border-radius: 6px; border: 1px solid var(--border); background: transparent; color: var(--text-primary); cursor: pointer; transition: background .12s; white-space: nowrap; }
    .btn:hover { background: rgba(255,255,255,.06); }
    .btn.primary { background: var(--blue-accent); border-color: var(--blue-accent); color: #fff; }
    .btn.primary:hover { background: #0090bd; }
    .btn:disabled { opacity: .5; cursor: not-allowed; }

    .panel { background: var(--card-bg); border: 1px solid var(--border); border-radius: var(--radius); overflow: hidden; display: flex; flex-direction: column; flex: 1; min-height: 0; }
    .panel-head { padding: 14px 20px; border-bottom: 1px solid var(--border); display: flex; align-items: center; justify-content: space-between; flex-shrink: 0; }
    .panel-head h2 { font-size: 14px; font-weight: 600; }
    .count-badge { font-size: 11px; font-weight: 700; padding: 3px 10px; border-radius: 20px; background: rgba(12,183,242,.12); color: var(--blue-light); }

    .filtro-bar { padding: 12px 20px; border-bottom: 1px solid var(--border); display: flex; gap: 10px; align-items: center; flex-wrap: wrap; }
    .filtro-bar input[type=text] { flex: 1; min-width: 200px; }

    .table-wrap { overflow: auto; flex: 1; min-height: 0; }
    .contatos-table { width: 100%; border-collapse: collapse; }
    .contatos-table th { padding: 9px 16px; text-align: left; font-size: 10px; font-weight: 700; color: var(--text-muted); letter-spacing: .7px; text-transform: uppercase; border-bottom: 1px solid var(--border); background: var(--tooltip-bg); position: sticky; top: 0; cursor: pointer; user-select: none; }
    .contatos-table th:hover { color: var(--text-primary); }
    .contatos-table td { padding: 10px 16px; font-size: 13px; border-bottom: 1px solid var(--border); }
    .contatos-table tr:last-child td { border-bottom: none; }
    .tag-negocio { font-size: 10px; font-weight: 700; padding: 2px 7px; border-radius: 20px; background: rgba(12,183,242,.12); color: var(--blue-light); }
    .empty-state { text-align: center; padding: 40px 20px; color: var(--text-muted); font-size: 13px; }
  </style>
</head>
<body>
<div class="app-wrapper">
  <?php include $_SERVER['DOCUMENT_ROOT'] . '/shared/sidebar.php'; ?>
  <div class="main">

    <header class="topbar">
      <div class="page-title">
        <h1>Contatos do WhatsApp</h1>
        <p>Agenda de cada vendedor sincronizada num só lugar, com origem e último contato</p>
      </div>
    </header>

    <div class="content">

      <p class="conn-hint">Serviço Node.js: <?= htmlspecialchars(WHATS_SERVICE_URL) ?> · vendedor precisa estar conectado em <a href="/modules/crm/whatsapp_sincronizar.php">Sincronizar WhatsApp</a></p>

      <div class="sync-bar">
        <select id="vendedorSync">
          <?php foreach ($vendedores as $v): ?>
            <option value="<?= (int)$v['usu_codigo'] ?>" data-nome="<?= htmlspecialchars($v['nome'], ENT_QUOTES) ?>">
              <?= htmlspecialchars($v['nome']) ?>
            </option>
          <?php endforeach; ?>
        </select>
        <span class="status-pill st-off" id="statusPill">Desconectado</span>
        <button class="btn primary" id="btnSincronizar" disabled>Sincronizar Contatos</button>
      </div>

      <div class="panel">
        <div class="panel-head">
          <h2>Contatos <span style="font-weight:400;color:var(--text-muted);">(salvos neste navegador)</span></h2>
          <span class="count-badge" id="totalContatos">0</span>
        </div>
        <div class="filtro-bar">
          <select id="filtroVendedor">
            <option value="">Todos os vendedores</option>
            <?php foreach ($vendedores as $v): ?>
              <option value="<?= htmlspecialchars($v['nome'], ENT_QUOTES) ?>"><?= htmlspecialchars($v['nome']) ?></option>
            <?php endforeach; ?>
          </select>
          <select id="filtroTipo">
            <option value="">Todos os tipos</option>
            <option value="pessoa">Pessoa</option>
            <option value="negocio">Business</option>
          </select>
          <input type="text" id="filtroBusca" placeholder="Buscar por nome ou número…">
        </div>
        <div class="table-wrap">
          <div class="empty-state" id="contatosEmpty">Nenhum contato sincronizado ainda. Escolha um vendedor conectado acima e clique em "Sincronizar Contatos".</div>
          <table class="contatos-table" id="contatosTable" style="display:none;">
            <thead>
              <tr>
                <th data-sort="nome">Nome salvo</th>
                <th data-sort="numero">Número</th>
                <th data-sort="tipo">Tipo</th>
                <th data-sort="vendedorNome">Vendedor de Origem</th>
                <th data-sort="ultimoContato">Último Contato</th>
              </tr>
            </thead>
            <tbody id="contatosBody"></tbody>
          </table>
        </div>
      </div>

    </div>
  </div>
</div>

<script>
const SERVICE_URL = <?= json_encode(WHATS_SERVICE_URL) ?>;
const CONTATOS_KEY = 'crm_contatos_sincronizados';
let ordenacao = { campo: 'ultimoContato', dir: -1 };

const statusLabels = {
  desconectado: ['Desconectado', 'st-off'],
  aguardando_qr: ['Aguardando QR Code', 'st-wait'],
  conectado: ['Conectado', 'st-on'],
  falha_autenticacao: ['Falha de autenticação', 'st-err'],
};

function escapeHtml(s) {
  return String(s).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
}

function usuSelecionado() {
  const sel = document.getElementById('vendedorSync');
  return { usu: sel.value, nome: sel.selectedOptions[0].dataset.nome };
}

function aplicarStatus(status) {
  const [label, cls] = statusLabels[status] || statusLabels.desconectado;
  const pill = document.getElementById('statusPill');
  pill.textContent = label;
  pill.className = 'status-pill ' + cls;
  document.getElementById('btnSincronizar').disabled = status !== 'conectado';
}

async function consultarStatus() {
  const { usu } = usuSelecionado();
  try {
    const r = await fetch(`${SERVICE_URL}/session/${usu}/status`);
    const data = await r.json();
    aplicarStatus(data.status || 'desconectado');
  } catch (e) {
    aplicarStatus('desconectado');
  }
}

// ── Armazenamento local dos contatos sincronizados ────────────────────────────
// Chave: usu_codigo + numero. Cada sync atualiza "último contato" pra agora.
function contatosCarregar() {
  try {
    return JSON.parse(localStorage.getItem(CONTATOS_KEY) || '[]');
  } catch (e) {
    return [];
  }
}

function contatosSalvar(lista) {
  localStorage.setItem(CONTATOS_KEY, JSON.stringify(lista));
}

function contatosMesclar(usu, vendedorNome, recebidos) {
  const atuais = contatosCarregar();
  const porChave = new Map(atuais.map((c) => [`${c.vendedorUsu}|${c.numero}`, c]));

  for (const c of recebidos) {
    const chave = `${usu}|${c.numero}`;
    porChave.set(chave, {
      vendedorUsu: usu,
      vendedorNome,
      nome: c.nome,
      numero: c.numero,
      negocio: !!c.negocio,
      // Data da última mensagem trocada de verdade (vem do serviço, em
      // segundos); null quando o contato está só salvo na agenda e nunca
      // teve conversa.
      ultimoContato: c.ultimaConversa ? c.ultimaConversa * 1000 : null,
    });
  }

  const lista = [...porChave.values()];
  contatosSalvar(lista);
  return lista;
}

async function sincronizarContatos() {
  const { usu, nome } = usuSelecionado();
  const btn = document.getElementById('btnSincronizar');
  btn.disabled = true;
  btn.textContent = 'Sincronizando… (pode demorar um pouco)';

  try {
    const r = await fetch(`${SERVICE_URL}/session/${usu}/sync`, { method: 'POST' });
    const data = await r.json();
    if (data.ok) {
      contatosMesclar(usu, nome, data.contatos);
      renderContatos();
    } else {
      alert('Erro ao sincronizar: ' + (data.erro || 'desconhecido'));
    }
  } catch (e) {
    alert('Não foi possível falar com o serviço Node.js em ' + SERVICE_URL);
  } finally {
    btn.disabled = false;
    btn.textContent = 'Sincronizar Contatos';
  }
}

function formatarData(ts) {
  if (!ts) return '';
  return new Date(ts).toLocaleString('pt-BR', { day: '2-digit', month: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit' });
}

function renderContatos() {
  const filtroVendedor = document.getElementById('filtroVendedor').value;
  const filtroTipo = document.getElementById('filtroTipo').value;
  const busca = document.getElementById('filtroBusca').value.trim().toLowerCase();

  let lista = contatosCarregar().filter((c) => {
    if (filtroVendedor && c.vendedorNome !== filtroVendedor) return false;
    if (filtroTipo === 'negocio' && !c.negocio) return false;
    if (filtroTipo === 'pessoa' && c.negocio) return false;
    if (busca && !c.nome.toLowerCase().includes(busca) && !c.numero.includes(busca)) return false;
    return true;
  });

  lista.sort((a, b) => {
    let va = a[ordenacao.campo], vb = b[ordenacao.campo];
    if (ordenacao.campo === 'ultimoContato') { va = va || 0; vb = vb || 0; }
    if (va < vb) return -1 * ordenacao.dir;
    if (va > vb) return 1 * ordenacao.dir;
    return 0;
  });

  document.getElementById('totalContatos').textContent = lista.length;
  document.getElementById('contatosEmpty').style.display = lista.length ? 'none' : 'block';
  document.getElementById('contatosTable').style.display = lista.length ? 'table' : 'none';
  document.getElementById('contatosBody').innerHTML = lista.map((c) => `
    <tr>
      <td>${escapeHtml(c.nome)}</td>
      <td>${escapeHtml(c.numero)}</td>
      <td>${c.negocio ? '<span class="tag-negocio">Business</span>' : 'Pessoa'}</td>
      <td>${escapeHtml(c.vendedorNome)}</td>
      <td>${formatarData(c.ultimoContato)}</td>
    </tr>
  `).join('');
}

document.querySelectorAll('.contatos-table th[data-sort]').forEach((th) => {
  th.addEventListener('click', () => {
    const campo = th.dataset.sort;
    ordenacao.dir = ordenacao.campo === campo ? -ordenacao.dir : -1;
    ordenacao.campo = campo;
    renderContatos();
  });
});

document.getElementById('vendedorSync').addEventListener('change', consultarStatus);
document.getElementById('btnSincronizar').addEventListener('click', sincronizarContatos);
document.getElementById('filtroVendedor').addEventListener('change', renderContatos);
document.getElementById('filtroTipo').addEventListener('change', renderContatos);
document.getElementById('filtroBusca').addEventListener('input', renderContatos);

consultarStatus();
renderContatos();
</script>
</body>
</html>
