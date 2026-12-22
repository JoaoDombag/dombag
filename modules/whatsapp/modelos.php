<?php
declare(strict_types=1);
require_once $_SERVER['DOCUMENT_ROOT'] . '/config/config.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/modules/login/auth.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/shared/whatsapp_modelos.php';

// ══════════════════════════════════════════════════════════════════════════════
//  DOMBAG — Cadastro de modelos de mensagem do WhatsApp (/whatsapp/modelos)
//  Lista, cria, edita, testa e exclui os modelos da conta do WhatsApp Business.
//  Regras e chamadas à Meta: shared/whatsapp_modelos.php. Acesso pela tela de
//  Permissões (administrador sempre entra).
// ══════════════════════════════════════════════════════════════════════════════

if (empty($_SESSION['wam_csrf'])) {
    $_SESSION['wam_csrf'] = bin2hex(random_bytes(32));
}

// ── Ações (AJAX, POST com CSRF) ───────────────────────────────────────────────
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    header('Content-Type: application/json; charset=utf-8');
    $resp = static fn (array $d) => exit(json_encode($d, JSON_UNESCAPED_UNICODE));
    if (!hash_equals($_SESSION['wam_csrf'], (string) ($_POST['csrf'] ?? ''))) {
        $resp(['ok' => false, 'erros' => ['Sessão expirada. Recarregue a página e tente de novo.']]);
    }
    // Busca o modelo na conta (nunca confia no que veio do navegador)
    $modeloPorId = static function (string $id): ?array {
        [$lista] = wamListar();
        foreach ($lista as $m) {
            if ($m['id'] === $id) {
                return $m;
            }
        }
        return null;
    };

    switch ((string) ($_POST['acao'] ?? '')) {
        case 'listar':
            [$lista, $erro] = wamListar();
            $resp(['ok' => $erro === '', 'modelos' => $lista, 'erros' => $erro !== '' ? [$erro] : []]);

        case 'salvar':
            $id = trim((string) ($_POST['id'] ?? ''));
            if ($id === '') {
                [$status, $erros] = wamCriar($_POST);
                $resp(['ok' => !$erros, 'erros' => $erros, 'status' => $status]);
            }
            $m = $modeloPorId($id);
            if (!$m) {
                $resp(['ok' => false, 'erros' => ['Modelo não encontrado na conta. Atualize a lista.']]);
            }
            if (!$m['editavel']) {
                $resp(['ok' => false, 'erros' => ['Este modelo não pode ser editado aqui (' . $m['nao_editavel'] . ').']]);
            }
            $erros = wamEditar($id, $_POST, $m['status']);
            $resp(['ok' => !$erros, 'erros' => $erros]);

        case 'excluir':
            $m = $modeloPorId(trim((string) ($_POST['id'] ?? '')));
            if (!$m) {
                $resp(['ok' => false, 'erros' => ['Modelo não encontrado na conta. Atualize a lista.']]);
            }
            $erro = wamExcluir($m['id'], $m['nome']);
            $resp(['ok' => $erro === '', 'erros' => $erro !== '' ? [$erro] : []]);

        case 'testar':
            $m = $modeloPorId(trim((string) ($_POST['id'] ?? '')));
            if (!$m) {
                $resp(['ok' => false, 'erros' => ['Modelo não encontrado na conta. Atualize a lista.']]);
            }
            if ($m['status'] !== 'APPROVED') {
                $resp(['ok' => false, 'erros' => ['Só dá para enviar modelo aprovado pela Meta.']]);
            }
            $erro = wamEnviarTeste((string) ($_POST['numero'] ?? ''), $m, (string) ($_POST['valor_cab'] ?? ''), (array) ($_POST['valores'] ?? []));
            $resp(['ok' => $erro === '', 'erros' => $erro !== '' ? [$erro] : []]);
    }
    $resp(['ok' => false, 'erros' => ['Ação desconhecida.']]);
}

// ── Tela ──────────────────────────────────────────────────────────────────────
[$modelos, $erroLista] = wamListar();
$h = static fn ($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');

// Telefone do usuário logado, para sugerir no envio de teste
$meuTelefone = '';
try {
    $st = dbPDO()->prepare('SELECT USU_TELEFONE FROM USUARIOS WHERE USU_CODIGO = ?');
    $st->execute([usuCodigo()]);
    $meuTelefone = waTelefoneFormatar((string) ($st->fetchColumn() ?: ''));
} catch (Throwable) {
}

$jsDados = json_encode([
    'modelos'    => $modelos,
    'erro'       => $erroLista,
    'csrf'       => $_SESSION['wam_csrf'],
    'status'     => WAM_STATUS,
    'categorias' => WAM_CATEGORIAS,
    'idiomas'    => WAM_IDIOMAS,
    'telefone'   => $meuTelefone,
    'limites'    => ['corpo' => WAM_MAX_CORPO, 'cabecalho' => WAM_MAX_CABECALHO, 'rodape' => WAM_MAX_RODAPE, 'botao' => WAM_MAX_BOTAO],
], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP);
?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Modelos de Mensagem WhatsApp | DOMBAG</title>
<link rel="stylesheet" href="/public/css/unified_admin.css?v=20261210">
<?php require_once $_SERVER['DOCUMENT_ROOT'] . '/shared/app_icone.php'; appHeadTags(); ?>
<style>
  .content > .wm-barra, .content > .wm-alerta { flex-shrink: 0; }
  .wm-barra { display: flex; flex-wrap: wrap; align-items: center; gap: 10px 14px; margin-bottom: 14px; }
  .wm-barra .search-box { width: 280px; max-width: 100%; }
  .wm-chips { display: flex; flex-wrap: wrap; gap: 6px; }
  .wm-chips button { font: inherit; font-size: 12px; font-weight: 600; padding: 5px 12px; min-height: 34px; border-radius: 999px; border: 1px solid var(--border); background: transparent; color: var(--text-muted); cursor: pointer; }
  .wm-chips button:hover { background: var(--card-hover); color: var(--text-primary); }
  .wm-chips button.ativo { background: rgba(12,183,242,.16); border-color: rgba(12,183,242,.5); color: var(--text-primary); }
  .wm-chips b { margin-left: 4px; font-variant-numeric: tabular-nums; }
  .wm-alerta { padding: 12px 16px; margin-bottom: 14px; border-radius: var(--radius); font-size: 13px; line-height: 1.5; background: rgba(239,68,68,.08); border: 1px solid rgba(239,68,68,.25); }
  .wm-alerta a { color: var(--blue-light); }

  .wm-nome { font-weight: 700; color: var(--text-primary); font-family: Consolas, 'Courier New', monospace; font-size: 12.5px; }
  .wm-texto { color: var(--text-muted); font-size: 12px; max-width: 520px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
  .wm-motivo { font-size: 11px; color: var(--red); margin-top: 3px; }
  .wm-acoes { display: flex; gap: 6px; justify-content: flex-end; white-space: nowrap; }
  .wm-acoes button { font: inherit; font-size: 12px; font-weight: 600; padding: 5px 11px; min-height: 32px; border-radius: 7px; border: 1px solid var(--border); background: transparent; color: var(--text-primary); cursor: pointer; }
  .wm-acoes button:hover { background: var(--card-hover); }
  .wm-acoes button.perigo { color: var(--red); }
  .wm-acoes button:disabled { opacity: .4; cursor: not-allowed; }
  tr.wm-linha { cursor: pointer; }
  tr.wm-linha:hover td { background: var(--card-hover); }

  /* ── Editor (painel lateral): formulário + prévia ───────────────────────── */
  .wm-overlay { position: fixed; inset: 0; background: rgba(0,0,0,.55); opacity: 0; pointer-events: none; transition: opacity .2s; z-index: 300; }
  .wm-overlay.open { opacity: 1; pointer-events: all; }
  .wm-drawer { position: fixed; top: 0; right: 0; height: 100vh; width: 980px; max-width: calc(100vw - 24px); background: var(--modal-bg); border-left: 1px solid var(--border); box-shadow: -12px 0 40px rgba(0,0,0,.45); transform: translateX(100%); transition: transform .25s ease; z-index: 301; display: flex; flex-direction: column; }
  .wm-drawer.open { transform: translateX(0); }
  .wm-drawer-head { padding: 16px 20px; border-bottom: 1px solid var(--border); display: flex; align-items: center; justify-content: space-between; gap: 10px; flex-shrink: 0; }
  .wm-drawer-head h2 { font-size: 15px; font-weight: 700; }
  .wm-drawer-head p { font-size: 11.5px; color: var(--text-muted); margin-top: 2px; }
  .wm-fechar { width: 34px; height: 34px; border-radius: 8px; border: 1px solid var(--border); background: transparent; color: var(--text-muted); cursor: pointer; display: flex; align-items: center; justify-content: center; }
  .wm-drawer-body { flex: 1; min-height: 0; display: grid; grid-template-columns: minmax(0, 1fr) 340px; }
  .wm-form { padding: 18px 20px; overflow-y: auto; display: flex; flex-direction: column; gap: 14px; }
  .wm-previa { padding: 18px 20px; overflow-y: auto; border-left: 1px solid var(--border); background: rgba(0,0,0,.12); }
  @media (max-width: 860px) { .wm-drawer-body { grid-template-columns: 1fr; overflow-y: auto; } .wm-form, .wm-previa { overflow: visible; } .wm-previa { border-left: none; border-top: 1px solid var(--border); } }
  /* padding à direita: o botão flutuante do Assistente fica no canto */
  .wm-drawer-pe { padding: 12px 96px 12px 20px; border-top: 1px solid var(--border); display: flex; gap: 10px; justify-content: flex-end; align-items: center; flex-shrink: 0; }
  .wm-drawer-pe .wm-msg { margin-right: auto; font-size: 12.5px; }
  .wm-sec { font-size: 11px; font-weight: 700; letter-spacing: .06em; text-transform: uppercase; color: var(--text-muted); margin-top: 4px; }
  .wm-dica { font-size: 11.5px; color: var(--text-muted); line-height: 1.45; }
  .wm-conta { font-size: 11px; color: var(--text-muted); text-align: right; font-variant-numeric: tabular-nums; }
  .wm-conta.excedeu { color: var(--red); font-weight: 700; }
  .field textarea { min-height: 140px; resize: vertical; font-family: inherit; line-height: 1.5; }
  .wm-var-btn { align-self: flex-start; font: inherit; font-size: 12px; font-weight: 600; padding: 5px 11px; min-height: 32px; border-radius: 7px; border: 1px dashed rgba(12,183,242,.5); background: transparent; color: var(--blue-light); cursor: pointer; }
  .wm-exemplos { display: grid; grid-template-columns: repeat(auto-fill, minmax(200px, 1fr)); gap: 10px; }
  .wm-exemplos .field label code { font-size: 11px; color: var(--blue-light); }
  .wm-botoes { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 10px; }
  @media (max-width: 640px) { .wm-botoes { grid-template-columns: 1fr; } }
  .wm-erros { border: 1px solid rgba(239,68,68,.4); background: rgba(239,68,68,.08); border-radius: 8px; padding: 10px 14px; font-size: 12.5px; line-height: 1.5; }
  .wm-erros ul { margin: 4px 0 0 18px; }
  .wm-aviso { border: 1px solid rgba(245,158,11,.4); background: rgba(245,158,11,.08); border-radius: 8px; padding: 10px 14px; font-size: 12.5px; line-height: 1.5; }

  /* Prévia no estilo do WhatsApp */
  .wm-tela { background: #0b141a; border-radius: 12px; padding: 16px 12px 18px; min-height: 260px; }
  :root[data-theme="claro"] .wm-tela { background: #efeae2; }
  .wm-bolha { background: #202c33; color: #e9edef; border-radius: 0 8px 8px 8px; padding: 7px 9px 6px; max-width: 290px; font-size: 13.5px; line-height: 1.4; box-shadow: 0 1px 1px rgba(0,0,0,.3); word-wrap: break-word; }
  :root[data-theme="claro"] .wm-bolha { background: #fff; color: #111b21; }
  .wm-bolha-cab { font-weight: 700; margin-bottom: 4px; }
  .wm-bolha-corpo { white-space: pre-wrap; }
  .wm-bolha-rod { color: #8696a0; font-size: 12px; margin-top: 4px; }
  .wm-bolha-hora { color: #8696a0; font-size: 11px; text-align: right; margin-top: 2px; }
  .wm-bolha-btn { background: #202c33; color: #53bdeb; text-align: center; border-radius: 8px; padding: 8px; margin-top: 3px; max-width: 290px; font-size: 13.5px; font-weight: 500; }
  :root[data-theme="claro"] .wm-bolha-btn { background: #fff; color: #027eb5; }
  .wm-var { background: rgba(83,189,235,.18); color: #53bdeb; border-radius: 4px; padding: 0 3px; }
  .wm-previa-leg { font-size: 11px; color: var(--text-muted); margin-top: 10px; line-height: 1.45; }

  .modal-box { max-width: 460px; width: calc(100vw - 32px); }
  .modal-box .field { margin-top: 12px; }
  .wm-res { margin-top: 12px; font-size: 12.5px; line-height: 1.5; }
  .wm-res.ok { color: var(--teal); }
  .wm-res.err { color: var(--red); }
</style>
</head>
<body>
<div class="app-wrapper">
  <?php include $_SERVER['DOCUMENT_ROOT'] . '/shared/sidebar.php'; ?>
  <div class="main">
    <header class="topbar">
      <div class="topbar-left">
        <div class="page-title">
          <h1>Modelos de Mensagem do WhatsApp</h1>
          <p>Modelos da conta do WhatsApp Business: a Meta aprova cada um antes do uso</p>
        </div>
      </div>
      <div class="topbar-actions">
        <button type="button" class="btn-secondary" id="wmAtualizar">Atualizar</button>
        <button type="button" class="btn-primary" id="wmNovo">
          <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
          Novo modelo
        </button>
      </div>
    </header>

    <div class="content">
      <div class="wm-alerta" id="wmErroLista" hidden></div>

      <div class="wm-barra">
        <label class="search-box">
          <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
          <input type="search" id="wmBusca" placeholder="Buscar por nome ou texto" aria-label="Buscar modelo">
        </label>
        <div class="wm-chips" id="wmChips" role="group" aria-label="Filtrar por status"></div>
      </div>

      <div class="panel-table">
        <div class="panel-header">
          <span class="panel-title">Modelos</span>
          <span class="source-badge src-erp">Meta</span>
        </div>
        <div class="table-wrap">
          <table>
            <thead>
              <tr>
                <th>Nome</th>
                <th>Mensagem</th>
                <th>Categoria</th>
                <th>Idioma</th>
                <th>Status</th>
                <th style="text-align:right;">Ações</th>
              </tr>
            </thead>
            <tbody id="wmTabela"></tbody>
          </table>
        </div>
      </div>
    </div>
  </div>
</div>

<!-- Editor -->
<div class="wm-overlay" id="wmOverlay"></div>
<aside class="wm-drawer" id="wmDrawer" aria-labelledby="wmTitulo">
  <div class="wm-drawer-head">
    <div>
      <h2 id="wmTitulo">Novo modelo</h2>
      <p id="wmSubtitulo">Ao salvar, o modelo vai para análise da Meta.</p>
    </div>
    <button type="button" class="wm-fechar" id="wmFechar" title="Fechar" aria-label="Fechar">
      <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
    </button>
  </div>
  <div class="wm-drawer-body">
    <form class="wm-form" id="wmForm" autocomplete="off">
      <input type="hidden" name="id" id="fId">
      <div class="wm-aviso" id="wmAvisoEdicao" hidden></div>
      <div class="wm-erros" id="wmErros" hidden></div>

      <div class="field">
        <label for="fNome">Nome do modelo</label>
        <input type="text" id="fNome" name="nome" maxlength="512" placeholder="ex.: aviso_pedido_pronto">
        <div class="wm-dica">Só letras minúsculas sem acento, números e _ . Não muda depois de criado.</div>
      </div>
      <div class="field-row">
        <div class="field">
          <label for="fCategoria">Categoria</label>
          <select id="fCategoria" name="categoria"></select>
        </div>
        <div class="field">
          <label for="fIdioma">Idioma</label>
          <select id="fIdioma" name="idioma"></select>
        </div>
      </div>
      <div class="wm-dica">Utilidade: avisos sobre pedido, entrega, cobrança ou alerta do sistema. Marketing: promoções e novidades (a Meta cobra mais e o cliente pode bloquear).</div>

      <div class="wm-sec">Cabeçalho (opcional)</div>
      <div class="field">
        <input type="text" id="fCabecalho" name="cabecalho" maxlength="60" placeholder="ex.: Pedido {{1}}" aria-label="Cabeçalho">
        <div class="wm-conta" id="cCabecalho"></div>
      </div>
      <div class="field" id="boxExCab" hidden>
        <label for="fExCab">Exemplo para <code>{{1}}</code> do cabeçalho</label>
        <input type="text" id="fExCab" name="ex_cabecalho" placeholder="ex.: 4154">
      </div>

      <div class="wm-sec">Mensagem</div>
      <div class="field">
        <textarea id="fCorpo" name="corpo" maxlength="1024" placeholder="ex.: Olá, {{1}}! Seu pedido {{2}} está pronto para retirada." aria-label="Mensagem"></textarea>
        <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;">
          <button type="button" class="wm-var-btn" id="wmAddVar">+ Variável</button>
          <div class="wm-conta" id="cCorpo"></div>
        </div>
        <div class="wm-dica">Variáveis são as partes que mudam em cada envio: {{1}}, {{2}}... A Meta não aceita variável no começo nem no fim do texto. Use *negrito*, _itálico_ e ~riscado~ como no WhatsApp.</div>
      </div>
      <div id="boxExCorpo" hidden>
        <div class="wm-dica" style="margin-bottom:6px;">Exemplos das variáveis (a Meta usa para aprovar o modelo):</div>
        <div class="wm-exemplos" id="wmExemplos"></div>
      </div>

      <div class="wm-sec">Rodapé (opcional)</div>
      <div class="field">
        <input type="text" id="fRodape" name="rodape" maxlength="60" placeholder="ex.: Dom Bag Embalagens Industriais" aria-label="Rodapé">
        <div class="wm-conta" id="cRodape"></div>
      </div>

      <div class="wm-sec">Botões (opcional)</div>
      <div class="wm-dica">Respostas rápidas: o cliente toca e a resposta volta como mensagem.</div>
      <div class="wm-botoes">
        <input type="text" name="respostas[]" maxlength="25" placeholder="Resposta 1" aria-label="Botão de resposta 1">
        <input type="text" name="respostas[]" maxlength="25" placeholder="Resposta 2" aria-label="Botão de resposta 2">
        <input type="text" name="respostas[]" maxlength="25" placeholder="Resposta 3" aria-label="Botão de resposta 3">
      </div>
      <div class="field-row">
        <div class="field">
          <label for="fSiteTexto">Botão de site: texto</label>
          <input type="text" id="fSiteTexto" name="site_texto" maxlength="25" placeholder="ex.: Ver site">
        </div>
        <div class="field">
          <label for="fSiteUrl">Link</label>
          <input type="url" id="fSiteUrl" name="site_url" placeholder="https://dombag.com.br">
        </div>
      </div>
    </form>

    <div class="wm-previa">
      <div class="wm-sec" style="margin:0 0 10px;">Prévia</div>
      <div class="wm-tela"><div id="wmPrevia"></div></div>
      <div class="wm-previa-leg">As variáveis aparecem com o exemplo preenchido. No envio, cada uma recebe o valor do momento.</div>
    </div>
  </div>
  <div class="wm-drawer-pe">
    <span class="wm-msg" id="wmMsg" aria-live="polite"></span>
    <button type="button" class="btn-secondary" id="wmCancelar">Cancelar</button>
    <button type="button" class="btn-primary" id="wmSalvar">Enviar para aprovação</button>
  </div>
</aside>

<!-- Excluir -->
<div class="modal-overlay" id="wmModalExcluir">
  <div class="modal-box" role="dialog" aria-modal="true" aria-labelledby="wmExcluirTit">
    <h3 id="wmExcluirTit">Excluir modelo</h3>
    <p id="wmExcluirTxt"></p>
    <div class="wm-res err" id="wmExcluirRes" hidden></div>
    <div class="modal-actions">
      <button type="button" class="btn-secondary" data-fechar>Cancelar</button>
      <button type="button" class="btn-primary" id="wmExcluirOk" style="background:var(--red);">Excluir</button>
    </div>
  </div>
</div>

<!-- Enviar teste -->
<div class="modal-overlay" id="wmModalTeste">
  <div class="modal-box" role="dialog" aria-modal="true" aria-labelledby="wmTesteTit">
    <h3 id="wmTesteTit">Enviar teste</h3>
    <p id="wmTesteTxt"></p>
    <form id="wmTesteForm" autocomplete="off">
      <div class="field">
        <label for="tNumero">WhatsApp de destino</label>
        <input type="tel" id="tNumero" name="numero" placeholder="(14) 99999-8888">
      </div>
      <div id="tVars"></div>
    </form>
    <div class="wm-res" id="wmTesteRes" hidden></div>
    <div class="modal-actions">
      <button type="button" class="btn-secondary" data-fechar>Fechar</button>
      <button type="button" class="btn-primary" id="wmTesteOk">Enviar</button>
    </div>
  </div>
</div>

<script>
(function () {
  const D = <?= $jsDados ?>;
  let modelos = D.modelos || [];
  let filtroStatus = '';
  let editando = null;   // modelo em edição (null = novo)

  const $ = id => document.getElementById(id);
  const esc = v => String(v ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
  const stInfo = s => D.status[s] || [s || '—', 'info'];

  // ── Lista ──────────────────────────────────────────────────────────────────
  const GRUPOS = [
    ['', 'Todos', () => true],
    ['APPROVED', 'Aprovados', m => m.status === 'APPROVED'],
    ['PENDING', 'Em análise', m => m.status === 'PENDING' || m.status === 'IN_APPEAL'],
    ['REJECTED', 'Rejeitados', m => m.status === 'REJECTED'],
    ['OUTROS', 'Pausados ou desativados', m => !['APPROVED', 'PENDING', 'IN_APPEAL', 'REJECTED'].includes(m.status)],
  ];

  function renderLista() {
    $('wmErroLista').hidden = !D.erro;
    $('wmErroLista').innerHTML = D.erro ? esc(D.erro) + (D.erro.includes('Parâmetros') ? ' <a href="/modules/parametros/parametros.php">Abrir Parâmetros</a>' : '') : '';

    $('wmChips').innerHTML = GRUPOS.map(([k, rot, f]) => {
      const n = modelos.filter(f).length;
      return (k === '' || n) ? `<button type="button" data-st="${k}" class="${filtroStatus === k ? 'ativo' : ''}">${rot}<b>${n}</b></button>` : '';
    }).join('');
    $('wmChips').querySelectorAll('button').forEach(b => b.addEventListener('click', () => { filtroStatus = b.dataset.st; renderLista(); }));

    const busca = $('wmBusca').value.trim().toLowerCase();
    const fGrupo = GRUPOS.find(g => g[0] === filtroStatus)[2];
    const lista = modelos.filter(fGrupo).filter(m => !busca || (m.nome + ' ' + m.corpo).toLowerCase().includes(busca));

    if (!lista.length) {
      $('wmTabela').innerHTML = `<tr><td colspan="6"><div class="empty-state"><p>${modelos.length ? 'Nenhum modelo com esse filtro.' : (D.erro ? 'Não foi possível ler os modelos da conta.' : 'Nenhum modelo cadastrado. Clique em Novo modelo.')}</p></div></td></tr>`;
      return;
    }
    $('wmTabela').innerHTML = lista.map(m => {
      const [rot, cls] = stInfo(m.status);
      const i = modelos.indexOf(m);
      return `<tr class="wm-linha" data-i="${i}">
        <td><div class="wm-nome">${esc(m.nome)}</div></td>
        <td><div class="wm-texto" title="${esc(m.corpo)}">${esc(m.corpo)}</div>${m.motivo ? `<div class="wm-motivo">Motivo da recusa: ${esc(m.motivo)}</div>` : ''}</td>
        <td>${esc(D.categorias[m.categoria] || m.categoria)}</td>
        <td>${esc(m.idioma)}</td>
        <td><span class="status-pill ${cls}">${esc(rot)}</span></td>
        <td><div class="wm-acoes">
          <button type="button" data-acao="editar" data-i="${i}">${m.editavel ? 'Editar' : 'Ver'}</button>
          <button type="button" data-acao="testar" data-i="${i}" ${m.status === 'APPROVED' ? '' : 'disabled title="Só modelo aprovado pode ser enviado"'}>Testar</button>
          <button type="button" class="perigo" data-acao="excluir" data-i="${i}">Excluir</button>
        </div></td>
      </tr>`;
    }).join('');
  }

  $('wmTabela').addEventListener('click', e => {
    const b = e.target.closest('button[data-acao]');
    const linha = e.target.closest('tr.wm-linha');
    if (!linha) return;
    const m = modelos[+(b ? b.dataset.i : linha.dataset.i)];
    const acao = b ? b.dataset.acao : 'editar';
    if (acao === 'editar') abrirEditor(m);
    if (acao === 'testar') abrirTeste(m);
    if (acao === 'excluir') abrirExcluir(m);
  });
  $('wmBusca').addEventListener('input', renderLista);

  function post(dados) {
    const fd = dados instanceof FormData ? dados : new FormData();
    if (!(dados instanceof FormData)) Object.entries(dados).forEach(([k, v]) => fd.append(k, v));
    fd.append('csrf', D.csrf);
    return fetch(location.pathname, { method: 'POST', body: fd })
      .then(r => r.json())
      .catch(() => ({ ok: false, erros: ['Falha de comunicação com o servidor.'] }));
  }

  function atualizar() {
    $('wmAtualizar').disabled = true;
    return post({ acao: 'listar' }).then(r => {
      $('wmAtualizar').disabled = false;
      D.erro = r.ok ? '' : (r.erros || []).join(' ');
      if (r.ok) modelos = r.modelos;
      renderLista();
    });
  }
  $('wmAtualizar').addEventListener('click', atualizar);

  // ── Editor ─────────────────────────────────────────────────────────────────
  const form = $('wmForm');
  $('fCategoria').innerHTML = Object.entries(D.categorias).map(([k, v]) => `<option value="${k}">${esc(v)}</option>`).join('');
  $('fIdioma').innerHTML = Object.entries(D.idiomas).map(([k, v]) => `<option value="${k}">${esc(v)}</option>`).join('');
  const varsDe = t => [...new Set([...String(t).matchAll(/\{\{\s*(\d+)\s*\}\}/g)].map(x => +x[1]))].sort((a, b) => a - b);

  function abrirEditor(m) {
    editando = m || null;
    form.reset();
    $('fId').value = m ? m.id : '';
    $('wmErros').hidden = true;
    $('wmMsg').textContent = '';
    const exemplosAnt = m ? (m.ex_corpo || []) : [];
    if (m) {
      $('fNome').value = m.nome;
      $('fCategoria').value = m.categoria in D.categorias ? m.categoria : 'UTILITY';
      $('fIdioma').value = m.idioma in D.idiomas ? m.idioma : 'pt_BR';
      $('fCabecalho').value = m.cabecalho.formato === 'TEXT' ? m.cabecalho.texto : '';
      $('fExCab').value = m.cabecalho.exemplo || '';
      $('fCorpo').value = m.corpo;
      $('fRodape').value = m.rodape;
      form.querySelectorAll('[name="respostas[]"]').forEach((el, i) => { el.value = m.respostas[i] || ''; });
      $('fSiteTexto').value = m.site.texto;
      $('fSiteUrl').value = m.site.url;
    } else {
      $('fIdioma').value = 'pt_BR';
    }
    // Novo: tudo liberado. Edição: nome e idioma fixos; categoria fixa depois de
    // aprovado. Modelo que não dá para editar aqui: só leitura.
    const somenteLeitura = !!m && !m.editavel;
    form.querySelectorAll('input:not([type=hidden]), textarea, select').forEach(el => { el.disabled = somenteLeitura; });
    if (m) {
      $('fNome').disabled = true;
      $('fIdioma').disabled = true;
      if (m.status === 'APPROVED') $('fCategoria').disabled = true;
    }
    $('wmAddVar').disabled = somenteLeitura;
    $('wmSalvar').hidden = somenteLeitura;

    const aviso = $('wmAvisoEdicao');
    if (somenteLeitura) {
      aviso.hidden = false;
      aviso.textContent = `Só leitura: ${m.nao_editavel}. ` + (m.status === 'PENDING' || m.status === 'IN_APPEAL'
        ? 'Espere a Meta terminar a análise para editar.'
        : 'Edite no Gerenciador do WhatsApp da Meta (business.facebook.com).');
    } else if (m && m.status === 'APPROVED') {
      aviso.hidden = false;
      aviso.textContent = 'Este modelo está aprovado. Ao salvar, ele volta para análise da Meta (aceita 1 edição por dia e 10 por mês) e a categoria não muda.';
    } else {
      aviso.hidden = true;
    }

    $('wmTitulo').textContent = m ? m.nome : 'Novo modelo';
    $('wmSubtitulo').textContent = m ? `${D.idiomas[m.idioma] || m.idioma} · ${stInfo(m.status)[0]}` : 'Ao salvar, o modelo vai para análise da Meta.';
    $('wmSalvar').textContent = m ? 'Salvar e reenviar para análise' : 'Enviar para aprovação';
    atualizarExemplos(exemplosAnt);
    atualizarPrevia();
    $('wmDrawer').classList.add('open');
    $('wmOverlay').classList.add('open');
    setTimeout(() => (m ? $('fCorpo') : $('fNome')).focus(), 250);
  }
  function fecharEditor() {
    $('wmDrawer').classList.remove('open');
    $('wmOverlay').classList.remove('open');
  }
  $('wmNovo').addEventListener('click', () => abrirEditor(null));
  $('wmFechar').addEventListener('click', fecharEditor);
  $('wmCancelar').addEventListener('click', fecharEditor);
  $('wmOverlay').addEventListener('click', fecharEditor);

  // Nome: digitação vira o formato aceito pela Meta
  $('fNome').addEventListener('input', e => {
    const el = e.target;
    el.value = el.value.normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase().replace(/[\s-]+/g, '_').replace(/[^a-z0-9_]/g, '');
  });

  // Campos de exemplo, um por variável da mensagem (mantém o que já foi digitado)
  function atualizarExemplos(iniciais) {
    const atuais = [...$('wmExemplos').querySelectorAll('input')].reduce((o, el) => (o[el.dataset.n] = el.value, o), {});
    const vars = varsDe($('fCorpo').value);
    $('boxExCorpo').hidden = !vars.length;
    $('wmExemplos').innerHTML = vars.map(n => {
      const v = atuais[n] ?? (iniciais ? iniciais[n - 1] : '') ?? '';
      return `<div class="field"><label>Exemplo de <code>{{${n}}}</code></label>
        <input type="text" name="ex_corpo[${n - 1}]" data-n="${n}" value="${esc(v)}" ${$('fCorpo').disabled ? 'disabled' : ''}></div>`;
    }).join('');
    $('wmExemplos').querySelectorAll('input').forEach(el => el.addEventListener('input', atualizarPrevia));
    $('boxExCab').hidden = !varsDe($('fCabecalho').value).length;
  }

  $('wmAddVar').addEventListener('click', () => {
    const ta = $('fCorpo');
    const n = (varsDe(ta.value).pop() || 0) + 1;
    const ini = ta.selectionStart ?? ta.value.length, fim = ta.selectionEnd ?? ini;
    ta.value = ta.value.slice(0, ini) + `{{${n}}}` + ta.value.slice(fim);
    ta.focus();
    ta.selectionStart = ta.selectionEnd = ini + String(n).length + 4;
    atualizarExemplos();
    atualizarPrevia();
  });

  function contador(campo, alvo, max) {
    const n = $(campo).value.length;
    $(alvo).textContent = `${n}/${max}`;
    $(alvo).classList.toggle('excedeu', n > max);
  }

  // Formatação do WhatsApp (*negrito*, _itálico_, ~riscado~) e variáveis com o exemplo
  function formatarZap(texto, exemplos) {
    let t = esc(texto);
    t = t.replace(/\{\{\s*(\d+)\s*\}\}/g, (_, n) => `<span class="wm-var">${esc(exemplos[n] || '{{' + n + '}}')}</span>`);
    t = t.replace(/\*([^*\n]+)\*/g, '<b>$1</b>').replace(/(^|\W)_([^_\n]+)_(?=\W|$)/g, '$1<i>$2</i>').replace(/~([^~\n]+)~/g, '<s>$1</s>');
    return t;
  }

  function atualizarPrevia() {
    contador('fCorpo', 'cCorpo', D.limites.corpo);
    contador('fCabecalho', 'cCabecalho', D.limites.cabecalho);
    contador('fRodape', 'cRodape', D.limites.rodape);
    const exCorpo = {};
    $('wmExemplos').querySelectorAll('input').forEach(el => { if (el.value) exCorpo[el.dataset.n] = el.value; });
    const cab = $('fCabecalho').value.trim();
    const corpo = $('fCorpo').value.trim();
    const rod = $('fRodape').value.trim();
    const respostas = [...form.querySelectorAll('[name="respostas[]"]')].map(el => el.value.trim()).filter(Boolean);
    const site = $('fSiteTexto').value.trim();
    const hora = new Date().toLocaleTimeString('pt-BR', { hour: '2-digit', minute: '2-digit' });
    $('wmPrevia').innerHTML = `
      <div class="wm-bolha">
        ${cab ? `<div class="wm-bolha-cab">${formatarZap(cab, { 1: $('fExCab').value })}</div>` : ''}
        <div class="wm-bolha-corpo">${corpo ? formatarZap(corpo, exCorpo) : '<span style="opacity:.5">Escreva a mensagem…</span>'}</div>
        ${rod ? `<div class="wm-bolha-rod">${esc(rod)}</div>` : ''}
        <div class="wm-bolha-hora">${hora}</div>
      </div>
      ${respostas.map(r => `<div class="wm-bolha-btn">↩ ${esc(r)}</div>`).join('')}
      ${site ? `<div class="wm-bolha-btn">↗ ${esc(site)}</div>` : ''}`;
  }

  form.addEventListener('input', e => {
    if (e.target.id === 'fCorpo' || e.target.id === 'fCabecalho') atualizarExemplos();
    atualizarPrevia();
  });
  form.addEventListener('submit', e => e.preventDefault());

  $('wmSalvar').addEventListener('click', () => {
    const fd = new FormData();
    // FormData ignora campos desabilitados: nome, idioma e categoria vêm do modelo na edição
    form.querySelectorAll('input[name], textarea[name], select[name]').forEach(el => fd.append(el.name, el.value));
    fd.append('acao', 'salvar');
    $('wmSalvar').disabled = true;
    $('wmMsg').textContent = 'Enviando para a Meta…';
    $('wmErros').hidden = true;
    post(fd).then(r => {
      $('wmSalvar').disabled = false;
      if (!r.ok) {
        $('wmMsg').textContent = '';
        $('wmErros').hidden = false;
        $('wmErros').innerHTML = '<b>Não foi possível salvar:</b><ul>' + (r.erros || []).map(x => `<li>${esc(x)}</li>`).join('') + '</ul>';
        $('wmErros').scrollIntoView({ block: 'nearest' });
        return;
      }
      fecharEditor();
      atualizar();
    });
  });

  // ── Excluir ────────────────────────────────────────────────────────────────
  let excluindo = null;
  function abrirExcluir(m) {
    excluindo = m;
    $('wmExcluirTxt').innerHTML = `Excluir <b>${esc(m.nome)}</b> (${esc(m.idioma)}) da conta do WhatsApp Business? Mensagens que já usam este modelo deixam de ser enviadas, e a Meta não deixa criar outro modelo com o mesmo nome por 30 dias.`;
    $('wmExcluirRes').hidden = true;
    $('wmModalExcluir').classList.add('open');
  }
  $('wmExcluirOk').addEventListener('click', () => {
    $('wmExcluirOk').disabled = true;
    post({ acao: 'excluir', id: excluindo.id }).then(r => {
      $('wmExcluirOk').disabled = false;
      if (!r.ok) {
        $('wmExcluirRes').hidden = false;
        $('wmExcluirRes').textContent = (r.erros || []).join(' ');
        return;
      }
      $('wmModalExcluir').classList.remove('open');
      atualizar();
    });
  });

  // ── Enviar teste ───────────────────────────────────────────────────────────
  let testando = null;
  function abrirTeste(m) {
    testando = m;
    $('wmTesteTxt').innerHTML = `Envia <b>${esc(m.nome)}</b> para o número abaixo${m.vars_cab.length || m.vars_corpo.length ? ', com os valores das variáveis' : ''}.`;
    $('tNumero').value = D.telefone || '';
    const campos = [];
    if (m.vars_cab.length) campos.push(`<div class="field"><label>Cabeçalho <code>{{1}}</code></label><input type="text" name="valor_cab" value="${esc(m.cabecalho.exemplo)}"></div>`);
    m.vars_corpo.forEach((n, i) => campos.push(`<div class="field"><label>Mensagem <code>{{${n}}}</code></label><input type="text" name="valores[${i}]" value="${esc((m.ex_corpo || [])[n - 1] || '')}"></div>`));
    $('tVars').innerHTML = campos.join('');
    $('wmTesteRes').hidden = true;
    $('wmModalTeste').classList.add('open');
    setTimeout(() => $('tNumero').focus(), 200);
  }
  $('wmTesteOk').addEventListener('click', () => {
    const fd = new FormData($('wmTesteForm'));
    fd.append('acao', 'testar');
    fd.append('id', testando.id);
    $('wmTesteOk').disabled = true;
    const res = $('wmTesteRes');
    res.hidden = false;
    res.className = 'wm-res';
    res.textContent = 'Enviando…';
    post(fd).then(r => {
      $('wmTesteOk').disabled = false;
      res.className = 'wm-res ' + (r.ok ? 'ok' : 'err');
      res.textContent = r.ok ? 'Enviado. A mensagem deve chegar em alguns segundos.' : (r.erros || []).join(' ');
    });
  });
  $('wmTesteForm').addEventListener('submit', e => { e.preventDefault(); $('wmTesteOk').click(); });

  // Modais: fechar pelo botão, pelo fundo ou Esc
  document.querySelectorAll('.modal-overlay').forEach(ov => {
    ov.addEventListener('click', e => { if (e.target === ov || e.target.hasAttribute('data-fechar')) ov.classList.remove('open'); });
  });
  document.addEventListener('keydown', e => {
    if (e.key !== 'Escape') return;
    const aberto = document.querySelector('.modal-overlay.open');
    if (aberto) aberto.classList.remove('open'); else fecharEditor();
  });

  renderLista();
})();
</script>
</body>
</html>
