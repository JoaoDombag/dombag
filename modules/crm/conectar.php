<?php
declare(strict_types=1);
require_once $_SERVER['DOCUMENT_ROOT'] . '/config/config.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/modules/login/auth.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/shared/whatsapp.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/shared/crm_conectar_ui.php';

// ══════════════════════════════════════════════════════════════════════════════
//  DOMBAG — CRM: Números do WhatsApp (/crm/conectar, só administrador)
//  Situação do número de cada vendedor, etapa de teste e liberação dos
//  vendedores. Cada um conecta o próprio número no Dashboard de Vendas (painel Meu WhatsApp).
// ══════════════════════════════════════════════════════════════════════════════

$eu = usuCodigo();
if (!crmEhAdmin($eu)) {
    header('Location: /dashboard-vendas#whatsapp');   // vendedor: conecta no painel WhatsApp do Dashboard de Vendas
    exit;
}
if (empty($_SESSION['crm_csrf'])) {
    $_SESSION['crm_csrf'] = bin2hex(random_bytes(32));
}
crmConectarPost($eu, true);

$e    = static fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$host = $_SERVER['HTTP_HOST'] ?? '';
$cfg  = wcxConfig();
$falta = wcxFaltando();
$erro = '';
$alvo = ['uid' => $eu, 'admin' => true, 'nome' => '', 'vendedores' => []];
$todos = [];
$liberado = false;
try {
    $alvo     = crmAlvo($eu);
    $liberado = wcxLiberado();
    $todos    = wcxLista($eu);
} catch (Throwable $ex) {
    error_log('[CRM CONECTAR] ' . $ex->getMessage());
    $erro = 'Não foi possível ler as conexões. Entre de novo no sistema para concluir a atualização do banco e recarregue.';
}
$testeOk = (bool) array_filter($todos, fn($r) => $r['TESTE'] && ($r['WCX_STATUS'] ?? '') === 'conectado');
?>
<!DOCTYPE html>
<html lang="pt-br" data-theme="<?= $e(dombagTema()) ?>">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>CRM · Números do WhatsApp | DOMBAG</title>
<link rel="stylesheet" href="/public/css/unified_admin.css?v=20261210">
<?php require_once $_SERVER['DOCUMENT_ROOT'] . '/shared/app_icone.php'; appHeadTags(); ?>
<?= crmCss() ?>
<?= crmConectarCss() ?>
</head>
<body>
<div class="app-wrapper">
  <?php include $_SERVER['DOCUMENT_ROOT'] . '/shared/sidebar.php'; ?>
  <div class="main">
    <header class="topbar">
      <div class="topbar-left"><div class="page-title">
        <h1>CRM · Números do WhatsApp</h1>
        <p>Situação do WhatsApp de cada vendedor. Cada um conecta o próprio número na tela principal do CRM.</p>
      </div></div>
    </header>
    <div class="content">
      <?= crmAbas('/crm/conectar', $alvo) ?>
      <?php if ($erro !== ''): ?>
        <div class="crm-aviso alert-err"><?= $e($erro) ?></div>
      <?php else: ?>
        <div class="panel">
          <div class="cx-corpo">
            <div class="cx-msg-geral" id="cx-msg"></div>
            <?php if ($falta): ?>
              <div class="cx-msg-geral mostra alert-warn">Falta configurar <?= $e(implode(', ', $falta)) ?> em <a href="/whatsapp/parametros#crm-wa">WhatsApp → Parâmetros do WhatsApp → CRM de Vendas</a>.</div>
            <?php endif; ?>
            <div style="display:flex;gap:12px;align-items:center;justify-content:space-between;flex-wrap:wrap;">
              <?php if (!$liberado): ?>
                <div class="cx-texto"><b>Etapa de teste.</b> Conecte o seu número em <a href="/crm">Meus contatos</a> (painel Meu WhatsApp), confira os contatos e as conversas, e só então libere os vendedores.</div>
                <button class="btn-primary" type="button" onclick="cxLiberar(1)" <?= $testeOk ? '' : 'disabled title="Conecte o número de teste antes"' ?>>Teste concluído, liberar vendedores</button>
              <?php else: ?>
                <div class="cx-texto">Vendedores liberados para conectar.</div>
                <button class="btn-secondary" type="button" onclick="cxLiberar(0)">Voltar ao modo de teste</button>
              <?php endif; ?>
            </div>
            <?php foreach ($todos as $r): ?>
              <?= crmConectarBloco($r, (int) $r['USU_CODIGO'], (string) $r['USU_NOME']) ?>
            <?php endforeach; ?>
            <?php if (!array_filter($todos, fn($r) => !$r['TESTE'])): ?><div class="cx-texto">Nenhum vendedor no grupo Representante ainda.</div><?php endif; ?>
            <div class="cx-texto">
              Painel da Meta — webhook: <code>https://<?= $e($host) ?>/webhooks/whatsapp</code>; campos: <code>messages</code>, <code>smb_message_echoes</code>,
              <code>history</code>, <code>smb_app_state_sync</code>, <code>account_update</code>; Graph API <code><?= $e($cfg['versao']) ?></code>. Guia: <code>docs/crm-whatsapp.md</code>.
            </div>
          </div>
        </div>
      <?php endif; ?>
    </div>
  </div>
</div>
<?= crmConectarJs() ?>
</body>
</html>
