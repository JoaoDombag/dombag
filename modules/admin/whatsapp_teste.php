<?php
declare(strict_types=1);
require_once $_SERVER['DOCUMENT_ROOT'] . '/config/config.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/modules/login/auth.php';

// ══════════════════════════════════════════════════════════════════════════════
//  DOMBAG — Teste da WhatsApp Cloud API (só administradores)
//  Usada para gravar os vídeos da Análise do App da Meta: envia o template
//  hello_world e texto livre, cria e lista modelos de mensagem.
//  Todas as chamadas à Graph API saem daqui, pelo servidor (cURL); o token
//  nunca vai para o navegador. Credenciais em config/whatsapp.local.php
//  (fora do git; modelo em config/whatsapp.local.example.php).
// ══════════════════════════════════════════════════════════════════════════════

const WA_GRAPH_VERSION = 'v21.0';
const WA_GRAPH_URL     = 'https://graph.facebook.com/' . WA_GRAPH_VERSION;

// ── Só administradores ────────────────────────────────────────────────────────
$st = dbPDO()->prepare('SELECT USU_ADMIN FROM USUARIOS WHERE USU_CODIGO = :c');
$st->execute([':c' => usuCodigo()]);
$ehAdmin = !empty($st->fetchColumn());

$ehAjax = $_SERVER['REQUEST_METHOD'] === 'POST';
if (!$ehAdmin) {
    http_response_code(403);
    if ($ehAjax) {
        header('Content-Type: application/json; charset=utf-8');
        exit(json_encode(['ok' => false, 'erro' => 'Acesso negado.']));
    }
    exit('Acesso negado.');
}

if (empty($_SESSION['wa_csrf'])) {
    $_SESSION['wa_csrf'] = bin2hex(random_bytes(32));
}

// ── Credenciais: config/whatsapp.local.php; na falta, dombag.env.php / ambiente ─
function waConfig(): array
{
    static $cfg = null;
    if ($cfg !== null) {
        return $cfg;
    }
    $arq   = $_SERVER['DOCUMENT_ROOT'] . '/config/whatsapp.local.php';
    $dados = is_file($arq) ? include $arq : [];
    $dados = is_array($dados) ? $dados : [];
    $cfg = [];
    foreach (['WA_TOKEN', 'WA_PHONE_NUMBER_ID', 'WA_WABA_ID'] as $k) {
        $v = trim((string) ($dados[$k] ?? ''));
        $cfg[$k] = $v !== '' ? $v : trim((string) (dombagEnv($k) ?? ''));
    }
    return $cfg;
}

// ── Chamada à Graph API pelo servidor ─────────────────────────────────────────
//  Devolve o que a tela mostra: método, caminho (sem token), status HTTP e o JSON.
function waGraph(string $metodo, string $caminho, ?array $corpo = null, array $query = []): array
{
    $cfg = waConfig();
    $url = WA_GRAPH_URL . $caminho . ($query ? '?' . http_build_query($query) : '');
    $ch  = curl_init($url);
    $opts = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 25,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_HTTPHEADER     => ['Authorization: Bearer ' . $cfg['WA_TOKEN'], 'Content-Type: application/json'],
        CURLOPT_CUSTOMREQUEST  => $metodo,
    ];
    if ($corpo !== null) {
        $opts[CURLOPT_POSTFIELDS] = json_encode($corpo, JSON_UNESCAPED_UNICODE);
    }
    curl_setopt_array($ch, $opts);
    $resp   = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $erro   = $resp === false ? curl_error($ch) : '';

    $json = is_string($resp) ? json_decode($resp, true) : null;
    return [
        'ok'       => $erro === '' && $status >= 200 && $status < 300,
        'metodo'   => $metodo,
        'endpoint' => WA_GRAPH_VERSION . $caminho . ($query ? '?' . urldecode(http_build_query($query)) : ''),
        'status'   => $status,
        'enviado'  => $corpo,
        'resposta' => $erro !== '' ? ['erro_curl' => $erro] : ($json ?? ['resposta_bruta' => (string) $resp]),
    ];
}

// ── Ações (AJAX, POST com CSRF) ───────────────────────────────────────────────
if ($ehAjax) {
    header('Content-Type: application/json; charset=utf-8');
    $falha = static fn (string $msg) => exit(json_encode(['ok' => false, 'erro' => $msg], JSON_UNESCAPED_UNICODE));

    if (!hash_equals($_SESSION['wa_csrf'], (string) ($_POST['csrf'] ?? ''))) {
        $falha('Sessão expirada. Recarregue a página e tente de novo.');
    }
    $cfg  = waConfig();
    $acao = (string) ($_POST['acao'] ?? '');
    $precisa = in_array($acao, ['hello_world', 'texto'], true) ? ['WA_TOKEN', 'WA_PHONE_NUMBER_ID'] : ['WA_TOKEN', 'WA_WABA_ID'];
    $faltam = array_filter($precisa, static fn ($k) => $cfg[$k] === '');
    if ($faltam) {
        $falha('Configure ' . implode(', ', $faltam) . ' em config/whatsapp.local.php.');
    }

    switch ($acao) {
        case 'hello_world':
        case 'texto':
            $numero = preg_replace('/\D/', '', (string) ($_POST['numero'] ?? ''));
            if (!preg_match('/^\d{12,15}$/', $numero)) {
                $falha('Número de destino inválido. Use 55 + DDD + número, só dígitos (ex.: 5514999998888).');
            }
            if ($acao === 'hello_world') {
                $corpo = ['messaging_product' => 'whatsapp', 'to' => $numero, 'type' => 'template',
                          'template' => ['name' => 'hello_world', 'language' => ['code' => 'en_US']]];
            } else {
                $texto = trim((string) ($_POST['texto'] ?? ''));
                if ($texto === '' || mb_strlen($texto) > 4096) {
                    $falha('Escreva o texto da mensagem (até 4.096 caracteres).');
                }
                $corpo = ['messaging_product' => 'whatsapp', 'to' => $numero, 'type' => 'text', 'text' => ['body' => $texto]];
            }
            echo json_encode(waGraph('POST', '/' . rawurlencode($cfg['WA_PHONE_NUMBER_ID']) . '/messages', $corpo), JSON_UNESCAPED_UNICODE);
            exit;

        case 'criar_modelo':
            $nome      = trim((string) ($_POST['nome'] ?? ''));
            $categoria = (string) ($_POST['categoria'] ?? '');
            $idioma    = trim((string) ($_POST['idioma'] ?? ''));
            $texto     = trim((string) ($_POST['corpo'] ?? ''));
            if (!preg_match('/^[a-z0-9_]{1,512}$/', $nome)) {
                $falha('Nome do modelo: só letras minúsculas, números e _ (ex.: aviso_pedido).');
            }
            if (!in_array($categoria, ['UTILITY', 'MARKETING'], true)) {
                $falha('Escolha a categoria UTILITY ou MARKETING.');
            }
            if (!preg_match('/^[a-z]{2}(_[A-Z]{2})?$/', $idioma)) {
                $falha('Idioma inválido (ex.: pt_BR).');
            }
            if ($texto === '' || mb_strlen($texto) > 1024) {
                $falha('Escreva o texto do corpo (até 1.024 caracteres).');
            }
            $corpo = ['name' => $nome, 'language' => $idioma, 'category' => $categoria,
                      'components' => [['type' => 'BODY', 'text' => $texto]]];
            echo json_encode(waGraph('POST', '/' . rawurlencode($cfg['WA_WABA_ID']) . '/message_templates', $corpo), JSON_UNESCAPED_UNICODE);
            exit;

        case 'listar_modelos':
            echo json_encode(waGraph('GET', '/' . rawurlencode($cfg['WA_WABA_ID']) . '/message_templates', null,
                ['fields' => 'name,status,category,language', 'limit' => 100]), JSON_UNESCAPED_UNICODE);
            exit;
    }
    $falha('Ação desconhecida.');
}

// ── Tela ──────────────────────────────────────────────────────────────────────
$cfg    = waConfig();
$faltam = array_keys(array_filter($cfg, static fn ($v) => $v === ''));
$h      = static fn ($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
?>
<!DOCTYPE html>
<html lang="pt-br" data-theme="<?= htmlspecialchars(dombagTema()) ?>">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Teste WhatsApp API | DOMBAG</title>
<link rel="stylesheet" href="/public/css/unified_admin.css?v=20261210">
<?php require_once $_SERVER['DOCUMENT_ROOT'] . '/shared/app_icone.php'; appHeadTags(); ?>
<style>
  .content { overflow-y: auto; }
  .content > * { flex-shrink: 0; }
  .wa-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 18px; align-items: start; }
  @media (max-width: 1100px) { .wa-grid { grid-template-columns: 1fr; } }
  .wa-config { display: flex; flex-wrap: wrap; gap: 8px 18px; align-items: center; padding: 12px 16px; margin-bottom: 18px;
               border: 1px solid var(--border); border-radius: var(--radius, 10px); background: var(--card-bg); font-size: 12.5px; color: var(--text-muted); }
  .wa-config b { color: var(--text-primary); }
  .wa-pill { display: inline-flex; align-items: center; gap: 6px; padding: 2px 10px; border-radius: 999px; font-size: 11.5px; font-weight: 600; }
  .wa-pill.ok  { background: rgba(0,201,167,.12); color: var(--teal); }
  .wa-pill.nao { background: rgba(239,68,68,.12); color: var(--red); }
  .wa-alerta { padding: 12px 16px; margin-bottom: 18px; border-radius: var(--radius, 10px); font-size: 13px; line-height: 1.55;
               background: rgba(239,68,68,.08); border: 1px solid rgba(239,68,68,.25); color: var(--text-primary); }
  .wa-alerta code { background: rgba(127,140,160,.18); padding: 1px 6px; border-radius: 4px; }
  .wa-sec { font-size: 11px; font-weight: 700; letter-spacing: .06em; text-transform: uppercase; color: var(--text-muted); margin: 6px 0 -2px; }
  .wa-dica { font-size: 11.5px; color: var(--text-muted); margin-top: 4px; line-height: 1.45; }
  .wa-acoes { display: flex; flex-wrap: wrap; gap: 10px; }
  .wa-acoes button { min-height: 40px; }
  .field textarea { min-height: 86px; resize: vertical; font-family: inherit; }
  .wa-divisor { height: 1px; background: var(--border); margin: 4px 0; }
  .wa-resultado { margin: 0 20px 18px; border-radius: 10px; overflow: hidden; border: 1px solid var(--border); }
  .wa-resultado[hidden] { display: none; }
  .wa-res-topo { display: flex; flex-wrap: wrap; align-items: center; gap: 8px 12px; padding: 9px 14px; font-size: 12px; font-weight: 600; }
  .wa-res-topo code { font-family: Consolas, 'Courier New', monospace; font-weight: 500; overflow-wrap: anywhere; }
  .wa-resultado.ok  { border-color: rgba(0,201,167,.45); }
  .wa-resultado.ok  .wa-res-topo { background: rgba(0,201,167,.12); color: var(--teal); }
  .wa-resultado.err { border-color: rgba(239,68,68,.5); }
  .wa-resultado.err .wa-res-topo { background: rgba(239,68,68,.12); color: var(--red); }
  .wa-resultado.wait .wa-res-topo { background: rgba(127,140,160,.12); color: var(--text-muted); }
  .wa-resultado pre { margin: 0; padding: 12px 14px; max-height: 340px; overflow: auto; font: 12px/1.5 Consolas, 'Courier New', monospace;
                      white-space: pre-wrap; word-break: break-word; background: rgba(0,0,0,.18); }
  .wa-resultado.ok pre  { color: #2fe0bd; }
  .wa-resultado.err pre { color: #ff8a8a; }
  :root[data-theme="claro"] .wa-resultado pre { background: #f5f7fb; }
  :root[data-theme="claro"] .wa-resultado.ok pre  { color: #08795f; }
  :root[data-theme="claro"] .wa-resultado.err pre { color: #b42318; }
  .wa-tabela { margin: 0 20px 14px; overflow-x: auto; }
  .wa-tabela table { width: 100%; border-collapse: collapse; font-size: 12.5px; }
  .wa-tabela th { text-align: left; font-size: 10.5px; text-transform: uppercase; letter-spacing: .05em; color: var(--text-muted); padding: 8px 10px; border-bottom: 1px solid var(--border); }
  .wa-tabela td { padding: 8px 10px; border-bottom: 1px solid var(--border); white-space: nowrap; }
  .wa-st { font-size: 11px; font-weight: 700; padding: 2px 8px; border-radius: 999px; background: rgba(127,140,160,.15); }
  .wa-st.APPROVED { background: rgba(0,201,167,.14); color: var(--teal); }
  .wa-st.PENDING, .wa-st.IN_APPEAL { background: rgba(245,158,11,.15); color: var(--amber); }
  .wa-st.REJECTED, .wa-st.DISABLED, .wa-st.PAUSED { background: rgba(239,68,68,.12); color: var(--red); }
  button[disabled] { opacity: .55; cursor: not-allowed; }
</style>
</head>
<body>
<div class="app-wrapper">
  <?php include $_SERVER['DOCUMENT_ROOT'] . '/shared/sidebar.php'; ?>
  <div class="main">
    <header class="topbar">
      <div class="topbar-left">
        <div class="page-title">
          <h1>Teste da WhatsApp Cloud API</h1>
          <p>Envio de mensagens e modelos pela Graph API <?= $h(WA_GRAPH_VERSION) ?> · só administradores</p>
        </div>
      </div>
    </header>

    <div class="content">
      <div class="wa-config">
        <span>Configuração:</span>
        <?php foreach (['WA_TOKEN' => 'Token', 'WA_PHONE_NUMBER_ID' => 'Phone number ID', 'WA_WABA_ID' => 'WABA ID'] as $k => $rot): ?>
          <span class="wa-pill <?= $cfg[$k] !== '' ? 'ok' : 'nao' ?>"><?= $cfg[$k] !== '' ? '✓' : '✗' ?> <?= $h($rot) ?></span>
        <?php endforeach; ?>
        <?php if ($cfg['WA_PHONE_NUMBER_ID'] !== ''): ?><span>Número remetente (ID): <b><?= $h($cfg['WA_PHONE_NUMBER_ID']) ?></b></span><?php endif; ?>
        <?php if ($cfg['WA_WABA_ID'] !== ''): ?><span>WABA: <b><?= $h($cfg['WA_WABA_ID']) ?></b></span><?php endif; ?>
      </div>

      <?php if ($faltam): ?>
      <div class="wa-alerta">
        Falta configurar <b><?= $h(implode(', ', $faltam)) ?></b>. Crie o arquivo <code>config/whatsapp.local.php</code>
        a partir de <code>config/whatsapp.local.example.php</code> e preencha os valores do App da Meta.
      </div>
      <?php endif; ?>

      <div class="wa-grid">
        <!-- ── 1) Enviar mensagem ─────────────────────────────────────────── -->
        <div class="panel">
          <div class="panel-header"><span class="panel-title">Enviar mensagem</span></div>
          <form class="form-body" id="formEnviar" autocomplete="off">
            <div class="field">
              <label for="waNumero">Número de destino</label>
              <input type="tel" id="waNumero" name="numero" placeholder="5514999998888" inputmode="numeric" maxlength="20" required>
              <div class="wa-dica">Formato 55 + DDD + número, só dígitos.</div>
            </div>
            <div class="wa-acoes">
              <button type="button" class="btn-primary" data-acao="hello_world">Enviar template hello_world</button>
            </div>
            <div class="wa-divisor"></div>
            <div class="field">
              <label for="waTexto">Texto livre</label>
              <textarea id="waTexto" name="texto" maxlength="4096" placeholder="Olá! Esta é uma mensagem de teste da Dom Bag."></textarea>
              <div class="wa-dica">Só é entregue se o destinatário mandou mensagem para este número nas últimas 24 horas.</div>
            </div>
            <div class="wa-acoes">
              <button type="button" class="btn-secondary" data-acao="texto">Enviar texto</button>
            </div>
          </form>
          <div class="wa-resultado" id="resEnviar" hidden aria-live="polite"></div>
        </div>

        <!-- ── 2) Criar modelo de mensagem ────────────────────────────────── -->
        <div class="panel">
          <div class="panel-header"><span class="panel-title">Criar modelo de mensagem</span></div>
          <form class="form-body" id="formModelo" autocomplete="off">
            <div class="field">
              <label for="waNome">Nome</label>
              <input type="text" id="waNome" name="nome" placeholder="aviso_pedido_pronto" maxlength="512" pattern="[a-z0-9_]+" required>
              <div class="wa-dica">Só letras minúsculas, números e _.</div>
            </div>
            <div class="field" style="display:grid;grid-template-columns:1fr 1fr;gap:12px;">
              <div>
                <label for="waCategoria">Categoria</label>
                <select id="waCategoria" name="categoria">
                  <option value="UTILITY">UTILITY</option>
                  <option value="MARKETING">MARKETING</option>
                </select>
              </div>
              <div>
                <label for="waIdioma">Idioma</label>
                <input type="text" id="waIdioma" name="idioma" value="pt_BR" maxlength="10" required>
              </div>
            </div>
            <div class="field">
              <label for="waCorpo">Texto do corpo</label>
              <textarea id="waCorpo" name="corpo" maxlength="1024" placeholder="Olá! Seu pedido na Dom Bag está pronto para retirada."></textarea>
            </div>
            <div class="wa-acoes">
              <button type="button" class="btn-primary" data-acao="criar_modelo">Criar modelo</button>
              <button type="button" class="btn-secondary" data-acao="listar_modelos">Listar modelos</button>
            </div>
          </form>
          <div class="wa-tabela" id="tabModelos" hidden></div>
          <div class="wa-resultado" id="resModelo" hidden aria-live="polite"></div>
        </div>
      </div>
    </div>
  </div>
</div>

<script>
(function () {
  const CSRF = <?= json_encode($_SESSION['wa_csrf']) ?>;
  const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

  function mostrar(caixa, r) {
    caixa.hidden = false;
    if (r === null) {
      caixa.className = 'wa-resultado wait';
      caixa.innerHTML = '<div class="wa-res-topo">Enviando…</div>';
      return;
    }
    const ok = !!r.ok;
    caixa.className = 'wa-resultado ' + (ok ? 'ok' : 'err');
    const topo = r.endpoint
      ? `${ok ? '✓ Sucesso' : '✗ Erro'} · HTTP ${r.status || '—'} · <code>${esc(r.metodo)} ${esc(r.endpoint)}</code>`
      : '✗ ' + esc(r.erro || 'Erro');
    const json = r.endpoint ? r.resposta : { erro: r.erro };
    caixa.innerHTML = `<div class="wa-res-topo">${topo}</div><pre>${esc(JSON.stringify(json, null, 2))}</pre>`;
  }

  function tabelaModelos(r) {
    const alvo = document.getElementById('tabModelos');
    const lista = r && r.ok && r.resposta && Array.isArray(r.resposta.data) ? r.resposta.data : null;
    if (!lista) { alvo.hidden = true; return; }
    alvo.hidden = false;
    alvo.innerHTML = lista.length
      ? '<table><thead><tr><th>Nome</th><th>Status</th><th>Categoria</th><th>Idioma</th></tr></thead><tbody>'
        + lista.map(m => `<tr><td>${esc(m.name)}</td><td><span class="wa-st ${esc(m.status)}">${esc(m.status)}</span></td><td>${esc(m.category)}</td><td>${esc(m.language)}</td></tr>`).join('')
        + '</tbody></table>'
      : '<p class="wa-dica" style="margin:0 0 6px;">Nenhum modelo nesta conta.</p>';
  }

  async function executar(botao) {
    const acao = botao.dataset.acao;
    const form = botao.closest('form');
    const caixa = document.getElementById(form.id === 'formEnviar' ? 'resEnviar' : 'resModelo');
    const dados = new FormData(form);
    dados.set('acao', acao);
    dados.set('csrf', CSRF);
    form.querySelectorAll('button').forEach(b => { b.disabled = true; });
    mostrar(caixa, null);
    let r;
    try {
      const resp = await fetch(location.pathname, { method: 'POST', body: dados, credentials: 'same-origin' });
      r = await resp.json();
    } catch (e) {
      r = { ok: false, erro: 'Falha de comunicação com o servidor: ' + e.message };
    }
    mostrar(caixa, r);
    if (acao === 'listar_modelos') tabelaModelos(r);
    form.querySelectorAll('button').forEach(b => { b.disabled = false; });
  }

  document.querySelectorAll('button[data-acao]').forEach(b => b.addEventListener('click', () => executar(b)));
  // Enter nos campos não envia o formulário sem querer
  document.querySelectorAll('#formEnviar, #formModelo').forEach(f => f.addEventListener('submit', e => e.preventDefault()));
})();
</script>
</body>
</html>
