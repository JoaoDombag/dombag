<?php
declare(strict_types=1);
require_once $_SERVER['DOCUMENT_ROOT'] . '/config/config.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/modules/login/auth.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/shared/whatsapp.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/shared/crm_dados.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/shared/crm_conectar_ui.php';
crmSoAdmin(usuCodigo());   // vendedor: painel WhatsApp no Dashboard de Vendas

// ══════════════════════════════════════════════════════════════════════════════
//  DOMBAG — CRM: Meus contatos (/crm)
//  Contatos do WhatsApp do vendedor com a última mensagem enviada e recebida e o
//  cliente do ERP ligado pelo telefone. Busca e CSV. Regras: shared/crm_dados.php.
//  O vendedor conecta o WhatsApp aqui mesmo (painel Meu WhatsApp, shared/crm_conectar_ui.php).
// ══════════════════════════════════════════════════════════════════════════════

if (empty($_SESSION['crm_csrf'])) {
    $_SESSION['crm_csrf'] = bin2hex(random_bytes(32));
}
$euAdmin = false;
try {
    $euAdmin = crmEhAdmin(usuCodigo());
    crmConectarPost(usuCodigo(), $euAdmin);   // ações da conexão (AJAX); responde e encerra
} catch (Throwable $ex) {
    error_log('[CRM] ' . $ex->getMessage());
}

$e    = static fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$dt   = static fn ($v) => $v ? date('d/m/Y H:i', strtotime((string) $v)) : '';
$fone = static fn (?string $wa) => $wa ? waTelefoneFormatar($wa) : '';

$erro = '';
$aviso = '';
$alvo = ['uid' => usuCodigo(), 'admin' => false, 'nome' => '', 'vendedores' => []];
$con = null;
try {
    $alvo = crmAlvo(usuCodigo());
    $con  = wcxConexao($alvo['uid']);
} catch (Throwable $ex) {
    error_log('[CRM] ' . $ex->getMessage());
    $erro = 'Não foi possível ler os dados do CRM. Entre de novo no sistema para concluir a atualização do banco e recarregue.';
}
$q   = trim((string) ($_GET['q'] ?? ''));
$cli = ($_GET['cli'] ?? '') === '1';

$contatos = [];
$tot = ['contatos' => 0, 'clientes' => 0, 'msgs' => 0];
if ($con && $erro === '') {
    $wcx = (int) $con['WCX_CODIGO'];
    try {
        crmVincularContatos(dbPDO(), dbPG(), $wcx);
    } catch (Throwable $ex) {
        error_log('[CRM] vínculo ERP: ' . $ex->getMessage());
        $aviso = 'O ERP não respondeu: a ligação dos contatos com os clientes pode estar desatualizada.';
    }
    $contatos = crmContatos($wcx, $q, $cli, ($_GET['csv'] ?? '') === '1' ? null : 1000);
    $t = dbPDO()->prepare('SELECT (SELECT COUNT(*) FROM CRM_WA_CONTATO WHERE WCX_CODIGO = ?),
                                  (SELECT COUNT(*) FROM CRM_WA_CONTATO WHERE WCX_CODIGO = ? AND WCT_CLI_CODIGO IS NOT NULL),
                                  (SELECT COUNT(*) FROM CRM_WA_MENSAGEM WHERE WCX_CODIGO = ?)');
    $t->execute([$wcx, $wcx, $wcx]);
    [$tot['contatos'], $tot['clientes'], $tot['msgs']] = array_map('intval', $t->fetch(PDO::FETCH_NUM));

    if (($_GET['csv'] ?? '') === '1') {
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="crm_contatos_' . preg_replace('/[^a-z0-9]+/i', '_', $alvo['nome']) . '_' . date('Ymd') . '.csv"');
        $f = fopen('php://output', 'w');
        fwrite($f, "\xEF\xBB\xBF");
        fputcsv($f, ['Vendedor', 'Contato', 'Telefone', 'Cliente no ERP', 'Código do cliente', 'Última mensagem', 'Última recebida', 'Última enviada', 'Mensagens', 'Na agenda'], ';');
        foreach ($contatos as $r) {
            fputcsv($f, crmCsv([$alvo['nome'], crmNomeContato($r), $fone($r['WCT_WA_ID']), $r['WCT_CLI_NOME'], $r['WCT_CLI_CODIGO'],
                         $dt($r['WCT_ULT_MSG']), $dt($r['WCT_ULT_ENTRADA']), $dt($r['WCT_ULT_SAIDA']), (int) $r['MSGS'],
                         $r['WCT_REMOVIDO'] ? 'Removido' : ($r['WCT_AGENDA'] ? 'Sim' : 'Não')]), ';');
        }
        fclose($f);
        exit;
    }
}
$qsUsu = $alvo['admin'] ? ['usu' => $alvo['uid']] : [];
?>
<!DOCTYPE html>
<html lang="pt-br" data-theme="<?= $e(dombagTema()) ?>">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>CRM · Meus contatos | DOMBAG</title>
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
        <h1>CRM · Meus contatos</h1>
        <p>Contatos do WhatsApp<?= $alvo['admin'] && $alvo['uid'] !== usuCodigo() ? ' de ' . $e($alvo['nome']) : '' ?>, com o último contato e o cliente do ERP.</p>
      </div></div>
    </header>
    <div class="content">
      <?= crmAbas('/crm', $alvo) ?>
      <?php if ($erro !== ''): ?>
        <div class="crm-aviso alert-err"><?= $e($erro) ?></div>
      <?php else: ?>
        <?php if ($alvo['uid'] === usuCodigo()): ?><?= crmConectarMeu(usuCodigo(), $euAdmin) ?><?php endif; ?>
      <?php endif; ?>
      <?php if ($erro !== ''): ?>
      <?php elseif (!$con || $con['WCX_STATUS'] === 'nao_conectado'): ?>
        <?php if ($alvo['uid'] !== usuCodigo()): ?>
          <div class="panel"><div style="padding:18px 20px;" class="crm-muted">O WhatsApp deste vendedor ainda não está conectado.</div></div>
        <?php endif; ?>
      <?php else: ?>
        <?php if ($con['WCX_STATUS'] !== 'conectado'): ?>
          <div class="crm-aviso alert-warn">O WhatsApp está <b><?= $e(wcxSituacao($con)[0]) ?></b>: novas mensagens não chegam. Os dados abaixo são até a desconexão.</div>
        <?php endif; ?>
        <?php if ($aviso !== ''): ?><div class="crm-aviso alert-warn"><?= $e($aviso) ?></div><?php endif; ?>

        <div class="panel">
          <form class="crm-filtros" method="get">
            <?php if ($alvo['admin']): ?><input type="hidden" name="usu" value="<?= (int) $alvo['uid'] ?>"><?php endif; ?>
            <div class="field"><label for="q">Buscar</label>
              <input type="search" id="q" name="q" value="<?= $e($q) ?>" placeholder="Nome, cliente ou telefone"></div>
            <label class="crm-muted" style="display:flex;gap:6px;align-items:center;min-height:40px;">
              <input type="checkbox" name="cli" value="1" <?= $cli ? 'checked' : '' ?>> Só clientes do ERP</label>
            <button class="btn-primary" type="submit">Filtrar</button>
            <a class="btn-secondary" href="?<?= $e(http_build_query($qsUsu + ['q' => $q, 'cli' => $cli ? 1 : null, 'csv' => 1])) ?>">Exportar CSV</a>
          </form>
        </div>

        <div class="kpi-strip" style="margin:14px 0;">
          <div class="kpi-mini c-blue"><div><div class="kpi-mini-val"><?= number_format($tot['contatos'], 0, ',', '.') ?></div><div class="kpi-mini-lbl">Contatos</div></div></div>
          <div class="kpi-mini c-blue"><div><div class="kpi-mini-val"><?= number_format($tot['clientes'], 0, ',', '.') ?></div><div class="kpi-mini-lbl">Ligados a clientes do ERP</div></div></div>
          <div class="kpi-mini c-blue"><div><div class="kpi-mini-val"><?= number_format($tot['msgs'], 0, ',', '.') ?></div><div class="kpi-mini-lbl">Mensagens copiadas</div></div></div>
        </div>

        <div class="panel">
          <div class="table-wrap">
            <table>
              <thead><tr><th>Contato</th><th>Telefone</th><th>Cliente no ERP</th><th>Última mensagem</th><th>Última recebida</th><th>Última enviada</th><th style="text-align:right;">Mensagens</th></tr></thead>
              <tbody>
              <?php if (!$contatos): ?>
                <tr><td colspan="7" class="crm-muted">Nenhum contato<?= $q !== '' || $cli ? ' para esse filtro' : ' ainda. Depois de conectar, os contatos e o histórico chegam aos poucos' ?>.</td></tr>
              <?php endif; ?>
              <?php foreach ($contatos as $r): ?>
                <tr>
                  <td><a href="/crm/conversas?<?= $e(http_build_query($qsUsu + ['wct' => $r['WCT_CODIGO']])) ?>"><?= $e(crmNomeContato($r)) ?></a>
                    <?= $r['WCT_REMOVIDO'] ? ' <span class="crm-tag fora">fora da agenda</span>' : '' ?></td>
                  <td><?= $e($fone($r['WCT_WA_ID'])) ?: '<span class="crm-muted">não informado</span>' ?></td>
                  <td><?= $r['WCT_CLI_CODIGO'] ? '<span class="crm-tag cli">' . (int) $r['WCT_CLI_CODIGO'] . '</span> ' . $e($r['WCT_CLI_NOME']) : '<span class="crm-muted">—</span>' ?></td>
                  <td><?= $e($dt($r['WCT_ULT_MSG'])) ?: '<span class="crm-muted">—</span>' ?></td>
                  <td><?= $e($dt($r['WCT_ULT_ENTRADA'])) ?></td>
                  <td><?= $e($dt($r['WCT_ULT_SAIDA'])) ?></td>
                  <td style="text-align:right;"><?= (int) $r['MSGS'] ?></td>
                </tr>
              <?php endforeach; ?>
              </tbody>
            </table>
          </div>
          <?php if (count($contatos) >= 1000): ?><div class="crm-muted" style="padding:10px 16px;">Mostrando os 1.000 mais recentes. O CSV traz todos.</div><?php endif; ?>
        </div>
      <?php endif; ?>
    </div>
  </div>
</div>
<?= crmConectarJs() ?>
</body>
</html>
