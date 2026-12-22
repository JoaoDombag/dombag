<?php
declare(strict_types=1);

// ══════════════════════════════════════════════════════════════════════════════
//  DOMBAG — CRM: conexão do WhatsApp na própria tela do CRM
//  Usado por /crm (o vendedor conecta ali mesmo, sem sair da página) e por
//  /crm/conectar (painel do administrador com todos os números).
//  Regras e chamadas permitidas à Meta: shared/crm_whatsapp.php.
// ══════════════════════════════════════════════════════════════════════════════

require_once $_SERVER['DOCUMENT_ROOT'] . '/shared/crm_dados.php';

// Ações por AJAX (POST com CSRF). Responde e encerra; sem ação conhecida, volta.
function crmConectarPost(int $eu, bool $admin): void
{
    $acao = (string) ($_POST['acao'] ?? '');
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST' || !in_array($acao, ['concluir', 'sincronizar', 'verificar', 'desconectar', 'liberar'], true)) {
        return;
    }
    header('Content-Type: application/json; charset=utf-8');
    $resp = static fn (array $d) => exit(json_encode($d, JSON_UNESCAPED_UNICODE));
    if (!hash_equals((string) ($_SESSION['crm_csrf'] ?? ''), (string) ($_POST['csrf'] ?? ''))) {
        $resp(['ok' => false, 'msg' => 'Sessão expirada. Recarregue a página e tente de novo.']);
    }
    // Cada um mexe só no próprio número; o administrador, em qualquer um.
    $uid = $admin && (int) ($_POST['usu'] ?? 0) > 0 ? (int) $_POST['usu'] : $eu;
    try {
        switch ($acao) {
            case 'concluir':
                $dados = json_decode((string) ($_POST['sessao'] ?? ''), true);
                // Conectar é sempre do próprio número (o QR é lido no celular de quem está na tela).
                $resp(wcxConcluir($eu, $admin, trim((string) ($_POST['evento'] ?? '')), is_array($dados) ? $dados : [],
                                  trim((string) ($_POST['code'] ?? ''))));
            case 'sincronizar':
                $resp(wcxSincronizar($uid));
            case 'verificar':
                $resp(wcxVerificar($uid));
            case 'desconectar':
                $resp(wcxDesconectar($uid));
            case 'liberar':
                if (!$admin) {
                    $resp(['ok' => false, 'msg' => 'Só o administrador libera os vendedores.']);
                }
                $sim = ($_POST['sim'] ?? '') === '1';
                if ($sim && !(int) dbPDO()->query("SELECT COUNT(*) FROM CRM_WA_CONEXAO WHERE WCX_TESTE = 1 AND WCX_STATUS = 'conectado'")->fetchColumn()) {
                    $resp(['ok' => false, 'msg' => 'Conecte e confira o número de teste antes de liberar os vendedores.']);
                }
                wcxLiberar($sim);
                $resp(['ok' => true, 'msg' => $sim ? 'Vendedores liberados para conectar.' : 'Voltou para o modo de teste.']);
        }
    } catch (Throwable $ex) {
        error_log('[CRM CONECTAR] ' . $ex->getMessage());
        $resp(['ok' => false, 'msg' => 'Erro: ' . $ex->getMessage()]);
    }
}

function crmConectarCss(): string
{
    return '<style>
  .cx-corpo { padding: 16px 18px; display: flex; flex-direction: column; gap: 12px; }
  .cx-texto { font-size: 12.5px; color: var(--text-muted); line-height: 1.55; }
  .cx-texto ol, .cx-texto ul { margin: 6px 0 0 18px; display: flex; flex-direction: column; gap: 4px; }
  .cx-texto code { font-size: 11.5px; background: rgba(0,0,0,.18); padding: 1px 5px; border-radius: 4px; word-break: break-all; }
  .cx-linha { display: grid; grid-template-columns: minmax(0, 1fr) auto; gap: 8px 14px; align-items: center; border: 1px solid var(--border); border-radius: 10px; padding: 12px 14px; }
  .cx-nome { font-size: 13.5px; font-weight: 600; display: flex; gap: 8px; align-items: center; flex-wrap: wrap; }
  .cx-sub { font-size: 12px; color: var(--text-muted); margin-top: 2px; }
  .cx-msg:empty { display: none; }
  .cx-det, .cx-acoes, .cx-alerta { grid-column: 1 / -1; }
  .cx-det { display: flex; flex-wrap: wrap; gap: 4px 16px; font-size: 12px; color: var(--text-muted); }
  .cx-det b { color: var(--text); font-weight: 600; }
  .cx-acoes { display: flex; flex-wrap: wrap; gap: 8px; }
  .cx-acoes:empty { display: none; }
  .cx-alerta { font-size: 12px; font-weight: 600; border-radius: 6px; padding: 6px 10px; }
  .cx-alerta.amarelo { background: rgba(245,158,11,.12); color: var(--amber); }
  .cx-alerta.vermelho { background: rgba(239,68,68,.12); color: var(--red); }
  .cx-tag { font-size: 10.5px; font-weight: 700; padding: 2px 9px; border-radius: 20px; white-space: nowrap; }
  .cx-tag.ok { background: rgba(0,201,167,.12); color: var(--teal); }
  .cx-tag.falta { background: rgba(245,158,11,.12); color: var(--amber); }
  .cx-tag.nao { background: rgba(239,68,68,.12); color: var(--red); }
  .cx-tag.teste { background: rgba(99,102,241,.14); color: #818cf8; }
  .cx-msg-geral { font-size: 12.5px; border-radius: 8px; padding: 10px 14px; display: none; line-height: 1.5; }
  .cx-msg-geral.mostra { display: block; }
  .cx-duas { display: grid; grid-template-columns: 1fr 1fr; gap: 16px; }
  .btn-meta { background: #1877f2; color: #fff; border: none; border-radius: 8px; padding: 12px 18px; font-size: 14px; font-weight: 700; font-family: inherit; cursor: pointer; }
  .btn-meta:hover { background: #166fe5; }
  .btn-meta:disabled { opacity: .55; cursor: not-allowed; }
  .btn-perigo { background: transparent; color: var(--red); border: 1px solid rgba(239,68,68,.35); border-radius: 8px; padding: 8px 14px; font-size: 13px; font-weight: 600; font-family: inherit; cursor: pointer; }
  details.cx-ajuda summary { cursor: pointer; font-size: 12.5px; font-weight: 600; color: var(--text-muted); }
  @media (max-width: 800px) { .cx-duas { grid-template-columns: 1fr; } }
</style>';
}

// Texto curto da cópia (contatos ou histórico).
function crmSyncTexto(array $r, string $col): string
{
    $v = (string) ($r['WCX_SYNC_' . $col] ?? '');
    $t = match ($v) {
        'pendente' => 'não pedido', 'pedido' => 'pedido, aguardando a Meta', 'recebendo' => 'recebendo',
        'concluido' => 'concluído', 'recusado' => 'não compartilhado', 'erro' => 'erro', default => '—',
    };
    if ($col === 'HIST' && ($r['WCX_HIST_PROGRESSO'] ?? null) !== null && in_array($v, ['recebendo', 'concluido'], true)) {
        $t .= ' (' . (int) $r['WCX_HIST_PROGRESSO'] . '%)';
    }
    return $t;
}

// Situação de um número (o meu ou cada linha do painel do administrador).
function crmConectarBloco(array $r, int $uid, string $titulo): string
{
    $e = static fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
    [$rot, $cls, $det] = wcxSituacao($r);
    $con  = ($r['WCX_STATUS'] ?? '') === 'conectado';
    $dias = wcxDiasSemEco($r);
    $podeSync = $con && wcxDentroDoPrazo($r) && (!(int) $r['WCX_INSCRITO']
                || in_array($r['WCX_SYNC_CONTATOS'], ['pendente', 'erro'], true) || in_array($r['WCX_SYNC_HIST'], ['pendente', 'erro'], true));
    ob_start(); ?>
    <div class="cx-linha" id="cx-<?= $uid ?>">
      <div>
        <div class="cx-nome"><?= $e($titulo) ?><?= !empty($r['TESTE']) ? ' <span class="cx-tag teste">Número de teste</span>' : '' ?></div>
        <div class="cx-sub"><?php if ((string) ($r['WCX_PHONE_ID'] ?? '') !== ''): ?><b><?= $e($r['WCX_NUMERO'] ?: 'ID ' . $r['WCX_PHONE_ID']) ?></b><?= ($r['WCX_NOME'] ?? '') !== '' ? ' · ' . $e($r['WCX_NOME']) : '' ?><?php else: ?>Sem número conectado<?php endif; ?></div>
        <?php if ($det !== ''): ?><div class="cx-sub" style="color:var(--red);"><?= $e($det) ?></div><?php endif; ?>
        <?php if ($con && ($r['WCX_ERRO'] ?? '') !== ''): ?><div class="cx-sub" style="color:var(--amber);"><?= $e($r['WCX_ERRO']) ?></div><?php endif; ?>
        <div class="cx-sub cx-msg"></div>
      </div>
      <span class="cx-tag <?= $cls ?>"><?= $e($rot) ?></span>
      <?php if ($con): ?>
        <div class="cx-det">
          <span>Contatos: <b><?= $e(crmSyncTexto($r, 'CONTATOS')) ?></b></span>
          <span>Histórico: <b><?= $e(crmSyncTexto($r, 'HIST')) ?></b></span>
          <span>Último envio pelo app: <b><?= $r['WCX_ULT_ECO'] ? $e(date('d/m H:i', strtotime((string) $r['WCX_ULT_ECO']))) : 'nenhum ainda' ?></b></span>
          <?php if (($r['WCX_SYNC_ERRO'] ?? '') !== ''): ?><span style="color:var(--red);"><?= $e($r['WCX_SYNC_ERRO']) ?></span><?php endif; ?>
        </div>
        <?php if ($dias !== null && $dias >= WCX_INATIVO_AVISO): ?>
          <div class="cx-alerta <?= $dias >= WCX_INATIVO_RISCO ? 'vermelho' : 'amarelo' ?>"><?= $dias ?> dias sem mensagem enviada pelo app. A Meta desconecta quando o celular fica cerca de 14 dias sem abrir o WhatsApp Business: abra o app no celular.</div>
        <?php endif; ?>
      <?php endif; ?>
      <div class="cx-acoes">
        <?php if ($podeSync): ?><button class="btn-primary" type="button" onclick="cxAcao('sincronizar', <?= $uid ?>, 'Pedindo à Meta...')">Tentar de novo</button><?php endif; ?>
        <?php if ($con): ?>
          <button class="btn-secondary" type="button" onclick="cxAcao('verificar', <?= $uid ?>, 'Consultando a Meta...')">Verificar</button>
          <button class="btn-perigo" type="button" onclick="cxDesconectar(<?= $uid ?>)">Desconectar</button>
        <?php endif; ?>
      </div>
    </div>
    <?php return (string) ob_get_clean();
}

// Painel "Meu WhatsApp": sem conexão, o botão Conectar com os avisos;
// conectado, a situação e as ações. Tudo na própria tela do CRM.
function crmConectarMeu(int $eu, bool $admin): string
{
    $e     = static fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
    $meu   = wcxConexao($eu);
    $falta = wcxFaltando();
    $bloq  = wcxPodeConectar($admin);
    $con   = $meu && $meu['WCX_STATUS'] === 'conectado';
    ob_start(); ?>
    <div class="panel" style="margin-bottom:14px;">
      <div class="panel-header"><span class="panel-title">Meu WhatsApp</span></div>
      <div class="cx-corpo">
        <div class="cx-msg-geral" id="cx-msg"></div>
        <?php if ($meu && $meu['WCX_STATUS'] !== 'nao_conectado'): ?>
          <?= crmConectarBloco($meu + ['TESTE' => (int) $meu['WCX_TESTE'] === 1], $eu, 'Meu WhatsApp Business') ?>
        <?php endif; ?>

        <?php if (!$con): ?>
          <?php if ($falta): ?>
            <div class="cx-msg-geral mostra alert-warn">A conexão ainda não foi configurada pela TI<?php if ($admin): ?>: falta <?= $e(implode(', ', $falta)) ?> em <a href="/whatsapp/parametros#crm-wa">WhatsApp → Parâmetros do WhatsApp → CRM de Vendas</a><?php endif; ?>.</div>
          <?php elseif ($bloq): ?>
            <div class="cx-msg-geral mostra alert-warn"><?= $e($bloq) ?></div>
          <?php endif; ?>
          <div class="cx-texto">Conecte o seu WhatsApp Business ao CRM. <b>O celular continua funcionando normalmente</b>; o sistema recebe uma cópia dos contatos, do histórico de até 6 meses e das mensagens novas.</div>
          <div class="cx-msg-geral mostra alert-warn"><b>Aprove no celular e marque compartilhar histórico.</b> Essa escolha não pode ser mudada depois. Deixe o WhatsApp Business aberto no celular enquanto a cópia é feita.</div>
          <div><button class="btn-meta" type="button" onclick="cxConectar()" <?= $falta || $bloq ? 'disabled' : '' ?>>Conectar meu WhatsApp Business</button></div>
        <?php endif; ?>

        <details class="cx-ajuda" <?= $con ? '' : 'open' ?>>
          <summary>Antes de conectar e como conectar</summary>
          <div class="cx-duas" style="margin-top:10px;">
            <div class="cx-texto"><b>Antes de conectar</b>
              <ul>
                <li>Use o app <b>WhatsApp Business</b> (não o WhatsApp comum), <b>atualizado</b>.</li>
                <li>A janela da Meta pede para <b>entrar com o Facebook</b>. Na escolha do portfólio, use o portfólio indicado pela TI, <b>nunca o portfólio Dom Bag</b>: a Meta não aceita o portfólio dono do app.</li>
                <li>O número não pode estar ligado a uma Página do Facebook nem a outra conta comercial.</li>
                <li>Ao conectar, a Meta desconecta o <b>WhatsApp Web e o computador</b>; é só conectar de novo depois. O WhatsApp para Windows não funciona junto.</li>
                <li>Abra o WhatsApp Business no celular <b>pelo menos a cada 14 dias</b>, senão a Meta desconecta o CRM sem aviso.</li>
                <li>Grupos, ligações, listas de transmissão e mensagens temporárias ou de visualização única não vêm para o CRM.</li>
              </ul></div>
            <div class="cx-texto"><b>Como conectar</b>
              <ol>
                <li>Clique em <b>Conectar meu WhatsApp Business</b> e informe o número.</li>
                <li>A Meta manda uma mensagem para o seu WhatsApp e mostra um <b>QR Code</b>: siga a janela para ler o código com o celular.</li>
                <li>No WhatsApp Business, toque em <b>Conectar à Plataforma Comercial</b> e escolha <b>compartilhar o histórico</b>.</li>
                <li>Volte para a janela da Meta e conclua. Aqui aparece <b>Conectado</b> e os contatos chegam aos poucos.</li>
              </ol>
              <div style="margin-top:6px;">Se aparecer <b>"<?= $e(WCX_FLUXO_ERRADO) ?>"</b>, nada foi alterado no seu número: avise a TI.</div>
              <div style="margin-top:6px;"><b>Para desconectar:</b> no celular, WhatsApp Business → Configurações → Conta → Plataforma Comercial → Desconectar conta.</div></div>
          </div>
        </details>
      </div>
    </div>
    <?php return (string) ob_get_clean();
}

// Script da conexão (FB.login) e das ações. Usa a mesma URL da página para os POSTs.
function crmConectarJs(): string
{
    $cfg  = wcxConfig();
    $dados = ['csrf' => $_SESSION['crm_csrf'], 'app_id' => $cfg['app_id'], 'config_id' => $cfg['config_id'], 'versao' => $cfg['versao'],
              'pronto' => !wcxFaltando(), 'evento_ok' => WCX_EVENTO_OK, 'fluxo_errado' => WCX_FLUXO_ERRADO];
    ob_start(); ?>
<div id="fb-root"></div>
<script>
const CX = <?= json_encode($dados, JSON_UNESCAPED_UNICODE) ?>;
function cxMostrar(ok, texto) {
  const el = document.getElementById('cx-msg');
  if (!el) { alert(texto); return; }
  el.className = 'cx-msg-geral mostra ' + (ok ? 'alert-ok' : 'alert-err'); el.textContent = texto;
}
function cxMostrarDe(uid, ok, texto) {
  const el = document.querySelector('#cx-' + uid + ' .cx-msg');
  if (!el) { cxMostrar(ok, texto); return; }
  el.style.color = ok ? 'var(--teal)' : 'var(--red)'; el.textContent = texto;
}
async function cxPost(dados) {
  const r = await fetch(location.pathname, { method: 'POST', body: new URLSearchParams({ csrf: CX.csrf, ...dados }) });
  try { return await r.json(); } catch (e) { return { ok: false, msg: 'Resposta inválida do servidor (HTTP ' + r.status + ').' }; }
}
async function cxAcao(nome, uid, aguarde) {
  cxMostrarDe(uid, true, aguarde);
  const j = await cxPost({ acao: nome, usu: uid });
  cxMostrarDe(uid, j.ok, j.msg);
  if (j.ok && nome === 'sincronizar') setTimeout(() => location.reload(), 2500);
}
async function cxDesconectar(uid) {
  if (!confirm('Parar de usar este número no CRM?\n\nO celular continua funcionando. Para encerrar a cópia na Meta, desconecte no WhatsApp Business: Configurações → Conta → Plataforma Comercial → Desconectar conta.')) return;
  const j = await cxPost({ acao: 'desconectar', usu: uid });
  cxMostrarDe(uid, j.ok, j.msg);
  if (j.ok) setTimeout(() => location.reload(), 4000);
}
async function cxLiberar(sim) {
  if (sim && !confirm('Confirma que o número de teste recebeu contatos e conversas corretamente? Os vendedores ficam liberados para conectar.')) return;
  const j = await cxPost({ acao: 'liberar', sim: sim ? '1' : '0' });
  cxMostrar(j.ok, j.msg);
  if (j.ok) setTimeout(() => location.reload(), 900);
}

// ── Cadastro Incorporado da Meta (login do app WhatsApp Business, com QR) ────
// Só a conclusão de coexistência (evento_ok, ou FINISH com is_wa_login_user)
// segue para o servidor com o código; qualquer outra é registrada como erro
// sem chamar a Meta.
let cxAtivo = false, cxEvento = '', cxSessao = null, cxCodigo = null, cxFim = false, cxEspera = null;
function cxConclusaoOk() {
  if (!cxSessao || cxSessao.is_on_biz_app === false) return false;
  return cxEvento === CX.evento_ok || (cxEvento === 'FINISH' && (cxSessao.is_wa_login_user === true || cxSessao.is_wa_login_user === 'true'));
}
window.addEventListener('message', ev => {
  if (!/^https:\/\/([a-z0-9-]+\.)*facebook\.com$/.test(ev.origin)) return;
  let d; try { d = typeof ev.data === 'string' ? JSON.parse(ev.data) : ev.data; } catch (e) { return; }
  if (!d || d.type !== 'WA_EMBEDDED_SIGNUP' || !cxAtivo) return;
  if (d.event === 'CANCEL') { cxMostrar(false, 'Conexão cancelada na janela da Meta' + (d.data && d.data.current_step ? ' (etapa ' + d.data.current_step + ')' : '') + '.'); return; }
  if (d.event === 'ERROR')  { cxMostrar(false, 'A Meta informou um erro: ' + ((d.data && d.data.error_message) || 'sem detalhe') + '.'); return; }
  if (String(d.event).indexOf('FINISH') === 0) { cxEvento = String(d.event); cxSessao = d.data || {}; cxConcluir(); }
});
function cxConectar() {
  if (!CX.pronto) { cxMostrar(false, 'A conexão ainda não foi configurada pela TI.'); return; }
  if (location.protocol !== 'https:') { cxMostrar(false, 'A Meta só abre a conexão em página https. Use o endereço do sistema com https.'); return; }
  cxAtivo = true; cxEvento = ''; cxSessao = null; cxCodigo = null; cxFim = false; clearTimeout(cxEspera);
  cxMostrar(true, 'Siga as telas da Meta na janela que abriu. Aprove no celular e marque compartilhar histórico.');
  cxSdk(() => {
    FB.login(resp => {
      if (resp.authResponse && resp.authResponse.code) {
        cxCodigo = resp.authResponse.code;
        cxEspera = setTimeout(() => { if (!cxFim && !cxSessao) { cxSessao = {}; cxConcluir(); } }, 10000);
        cxConcluir();
      } else if (!cxSessao && !cxFim) {
        cxMostrar(false, 'A janela da Meta foi fechada antes de terminar.');
      }
    }, {
      config_id: CX.config_id,
      response_type: 'code',
      override_default_response_type: true,
      extras: { setup: {}, featureType: 'whatsapp_business_app_onboarding', sessionInfoVersion: '3' }
    });
  });
}
async function cxConcluir() {
  if (!cxSessao || cxFim) return;
  const ok = cxConclusaoOk();
  if (ok && !cxCodigo) return;              // espera o código do FB.login
  cxFim = true; clearTimeout(cxEspera);
  cxMostrar(ok, ok ? 'Salvando a conexão e pedindo contatos e histórico...' : CX.fluxo_errado + '.');
  // Fluxo errado: o código NÃO vai para o servidor; só o registro do erro.
  const j = await cxPost({ acao: 'concluir', evento: cxEvento, sessao: JSON.stringify(cxSessao), code: ok ? cxCodigo : '' });
  cxMostrar(j.ok, j.msg);
  cxAtivo = false;
  setTimeout(() => location.reload(), j.ok ? 4000 : 6000);
}
function cxSdk(pronto) {
  if (window.FB) { pronto(); return; }
  window.fbAsyncInit = () => { FB.init({ appId: CX.app_id, autoLogAppEvents: true, xfbml: false, version: CX.versao }); pronto(); };
  const s = document.createElement('script');
  s.src = 'https://connect.facebook.net/pt_BR/sdk.js';
  s.async = true; s.defer = true; s.crossOrigin = 'anonymous';
  s.onerror = () => cxMostrar(false, 'Não foi possível carregar o SDK da Meta (bloqueador de anúncios ou sem internet?).');
  document.head.appendChild(s);
}
</script>
    <?php return (string) ob_get_clean();
}
