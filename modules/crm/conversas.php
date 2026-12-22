<?php
declare(strict_types=1);
require_once $_SERVER['DOCUMENT_ROOT'] . '/config/config.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/modules/login/auth.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/shared/whatsapp.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/shared/crm_dados.php';
crmSoAdmin(usuCodigo());   // vendedor: painel WhatsApp no Dashboard de Vendas

// ══════════════════════════════════════════════════════════════════════════════
//  DOMBAG — CRM: Conversas (/crm/conversas)
//  Histórico das conversas do WhatsApp do vendedor, SÓ LEITURA (responder pelo
//  sistema exigiria a chamada /messages da Meta, que não está aprovada).
// ══════════════════════════════════════════════════════════════════════════════

$e  = static fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$erro = '';
$alvo = ['uid' => usuCodigo(), 'admin' => false, 'nome' => '', 'vendedores' => []];
$con = null;
try {
    $alvo = crmAlvo(usuCodigo());
    $con  = wcxConexao($alvo['uid']);
} catch (Throwable $ex) {
    error_log('[CRM] ' . $ex->getMessage());
    $erro = 'Não foi possível ler os dados do CRM. Entre de novo no sistema para concluir a atualização do banco e recarregue.';
}
$qsUsu = $alvo['admin'] ? ['usu' => $alvo['uid']] : [];
$q     = trim((string) ($_GET['q'] ?? ''));
$lista = $atual = null;
$msgs  = [];
if ($con && $erro === '') {
    $wcx   = (int) $con['WCX_CODIGO'];
    $lista = array_values(array_filter(crmContatos($wcx, $q, false, 300), fn($r) => (int) $r['MSGS'] > 0));
    $wct   = (int) ($_GET['wct'] ?? ($lista[0]['WCT_CODIGO'] ?? 0));
    $atual = $wct ? crmContato($wcx, $wct) : null;   // contato de outra conexão: não acha
    $msgs  = $atual ? crmMensagens($wcx, (int) $atual['WCT_CODIGO']) : [];
}
$dia = static fn (string $d) => date('d/m/Y', strtotime($d));
?>
<!DOCTYPE html>
<html lang="pt-br" data-theme="<?= $e(dombagTema()) ?>">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>CRM · Conversas | DOMBAG</title>
<link rel="stylesheet" href="/public/css/unified_admin.css?v=20261210">
<?php require_once $_SERVER['DOCUMENT_ROOT'] . '/shared/app_icone.php'; appHeadTags(); ?>
<?= crmCss() ?>
<style>
  .cv-grade { display: grid; grid-template-columns: minmax(240px, 320px) minmax(0, 1fr); gap: 14px; align-items: start; }
  .cv-lista { max-height: calc(100vh - 230px); overflow-y: auto; }
  .cv-lista a { display: block; padding: 10px 14px; border-bottom: 1px solid var(--border); text-decoration: none; color: var(--text); min-height: 44px; }
  .cv-lista a:hover { background: rgba(127,127,127,.08); }
  .cv-lista a.ativa { background: rgba(24,119,242,.12); }
  .cv-lista b { font-size: 13px; font-weight: 600; display: block; }
  .cv-lista span { font-size: 11.5px; color: var(--text-muted); }
  .cv-topo { padding: 12px 16px; border-bottom: 1px solid var(--border); }
  .cv-msgs { padding: 14px 16px; display: flex; flex-direction: column; gap: 6px; max-height: calc(100vh - 290px); overflow-y: auto; }
  .cv-dia { align-self: center; font-size: 11px; color: var(--text-muted); background: rgba(127,127,127,.12); padding: 2px 10px; border-radius: 10px; margin: 8px 0 2px; }
  .cv-bal { max-width: 75%; padding: 7px 11px; border-radius: 10px; font-size: 13px; line-height: 1.45; white-space: pre-wrap; word-wrap: break-word; }
  .cv-bal.entrada { align-self: flex-start; background: rgba(127,127,127,.14); border-top-left-radius: 2px; }
  .cv-bal.saida { align-self: flex-end; background: rgba(0,201,167,.16); border-top-right-radius: 2px; }
  .cv-bal small { display: block; font-size: 10.5px; color: var(--text-muted); margin-top: 3px; text-align: right; }
  .cv-bal i { color: var(--text-muted); }
  @media (max-width: 800px) { .cv-grade { grid-template-columns: 1fr; } .cv-lista { max-height: 260px; } .cv-msgs { max-height: none; } }
</style>
</head>
<body>
<div class="app-wrapper">
  <?php include $_SERVER['DOCUMENT_ROOT'] . '/shared/sidebar.php'; ?>
  <div class="main">
    <header class="topbar">
      <div class="topbar-left"><div class="page-title">
        <h1>CRM · Conversas</h1>
        <p>Cópia das conversas do WhatsApp<?= $alvo['admin'] && $alvo['uid'] !== usuCodigo() ? ' de ' . $e($alvo['nome']) : '' ?>, só para leitura.</p>
      </div></div>
    </header>
    <div class="content">
      <?= crmAbas('/crm/conversas', $alvo) ?>
      <?php if ($erro !== ''): ?>
        <div class="crm-aviso alert-err"><?= $e($erro) ?></div>
      <?php elseif (!$con || $con['WCX_STATUS'] === 'nao_conectado'): ?>
        <div class="panel"><div style="padding:18px 20px;" class="crm-muted">O WhatsApp ainda não está conectado. Conecte em <a href="/crm">Meus contatos</a>, no painel Meu WhatsApp.</div></div>
      <?php else: ?>
        <div class="cv-grade">
          <div class="panel">
            <form method="get" style="padding:10px 12px;border-bottom:1px solid var(--border);">
              <?php if ($alvo['admin']): ?><input type="hidden" name="usu" value="<?= (int) $alvo['uid'] ?>"><?php endif; ?>
              <input type="search" name="q" value="<?= $e($q) ?>" placeholder="Buscar contato" aria-label="Buscar contato" style="width:100%;">
            </form>
            <div class="cv-lista">
              <?php if (!$lista): ?><div class="crm-muted" style="padding:14px;">Nenhuma conversa<?= $q !== '' ? ' para essa busca' : ' copiada ainda' ?>.</div><?php endif; ?>
              <?php foreach ($lista as $r): ?>
                <a href="?<?= $e(http_build_query($qsUsu + ['q' => $q ?: null, 'wct' => $r['WCT_CODIGO']])) ?>" class="<?= $atual && (int) $atual['WCT_CODIGO'] === (int) $r['WCT_CODIGO'] ? 'ativa' : '' ?>">
                  <b><?= $e(crmNomeContato($r)) ?></b>
                  <span><?= $r['WCT_ULT_MSG'] ? $e(date('d/m/Y H:i', strtotime((string) $r['WCT_ULT_MSG']))) : '' ?><?= $r['WCT_CLI_NOME'] !== '' ? ' · ' . $e($r['WCT_CLI_NOME']) : '' ?></span>
                </a>
              <?php endforeach; ?>
            </div>
          </div>

          <div class="panel">
            <?php if (!$atual): ?>
              <div class="crm-muted" style="padding:18px;">Escolha uma conversa.</div>
            <?php else: ?>
              <div class="cv-topo">
                <b><?= $e(crmNomeContato($atual)) ?></b>
                <span class="crm-muted"> · <?= $e($atual['WCT_WA_ID'] ? waTelefoneFormatar((string) $atual['WCT_WA_ID']) : 'telefone não informado') ?></span>
                <?php if ($atual['WCT_CLI_CODIGO']): ?> <span class="crm-tag cli">Cliente <?= (int) $atual['WCT_CLI_CODIGO'] ?> · <?= $e($atual['WCT_CLI_NOME']) ?></span><?php endif; ?>
              </div>
              <div class="cv-msgs" id="cv-msgs">
                <?php if (count($msgs) >= 500): ?><div class="cv-dia">Mostrando as 500 mensagens mais recentes</div><?php endif; ?>
                <?php $ultDia = ''; foreach ($msgs as $m):
                    $d = $dia((string) $m['WMS_DATA']);
                    if ($d !== $ultDia): $ultDia = $d; ?><div class="cv-dia"><?= $e($d) ?></div><?php endif; ?>
                  <div class="cv-bal <?= $m['WMS_DIRECAO'] === 'saida' ? 'saida' : 'entrada' ?>">
                    <?php if ((string) $m['WMS_TEXTO'] !== ''): ?><?= $e($m['WMS_TEXTO']) ?><?php if ($m['WMS_TIPO'] !== 'text'): ?><br><i><?= $e(crmTipoTexto((string) $m['WMS_TIPO'])) ?></i><?php endif; ?>
                    <?php else: ?><i><?= $e(crmTipoTexto((string) $m['WMS_TIPO'])) ?></i><?php endif; ?>
                    <small><?= $e(date('H:i', strtotime((string) $m['WMS_DATA']))) ?></small>
                  </div>
                <?php endforeach; ?>
              </div>
            <?php endif; ?>
          </div>
        </div>
      <?php endif; ?>
    </div>
  </div>
</div>
<script>const m = document.getElementById('cv-msgs'); if (m) m.scrollTop = m.scrollHeight;</script>
</body>
</html>
