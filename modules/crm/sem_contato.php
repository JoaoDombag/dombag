<?php
declare(strict_types=1);
require_once $_SERVER['DOCUMENT_ROOT'] . '/config/config.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/modules/login/auth.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/shared/crm_dados.php';
crmSoAdmin(usuCodigo());   // vendedor: painel WhatsApp no Dashboard de Vendas

// ══════════════════════════════════════════════════════════════════════════════
//  DOMBAG — CRM: Clientes sem contato (/crm/sem-contato)
//  Clientes que compraram do representante do vendedor nos últimos 12 meses e
//  estão há 30/60/90 dias sem mensagem no WhatsApp dele (ou nunca tiveram).
// ══════════════════════════════════════════════════════════════════════════════

$e     = static fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$moeda = static fn ($v) => 'R$ ' . number_format((float) $v, 2, ',', '.');
$dias  = in_array((int) ($_GET['dias'] ?? 30), [15, 30, 60, 90], true) ? (int) ($_GET['dias'] ?? 30) : 30;
$erro = $aviso = '';
$linhas = [];
$alvo = ['uid' => usuCodigo(), 'admin' => false, 'nome' => '', 'vendedores' => []];
try {
    $alvo = crmAlvo(usuCodigo());
    [$linhas, $aviso] = crmSemContato(dbPG(), $alvo['uid'], $dias);
} catch (Throwable $ex) {
    error_log('[CRM] sem contato: ' . $ex->getMessage());
    $erro = 'Não foi possível montar a lista: ' . $ex->getMessage();
}
$qsUsu = $alvo['admin'] ? ['usu' => $alvo['uid']] : [];

if (($_GET['csv'] ?? '') === '1' && $erro === '') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="crm_sem_contato_' . $dias . 'd_' . date('Ymd') . '.csv"');
    $f = fopen('php://output', 'w');
    fwrite($f, "\xEF\xBB\xBF");
    fputcsv($f, ['Código', 'Cliente', 'Cidade', 'Telefone no ERP', 'Última compra', 'Pedidos (12 meses)', 'Valor (12 meses)', 'Última mensagem', 'Dias sem mensagem'], ';');
    foreach ($linhas as $l) {
        fputcsv($f, crmCsv([$l['cli_codigo'], $l['nome'], $l['cidade'], $l['telefone'], date('d/m/Y', strtotime((string) $l['ult_compra'])),
                     $l['pedidos'], number_format((float) $l['valor'], 2, ',', ''), $l['ult_msg'] ? date('d/m/Y', strtotime((string) $l['ult_msg'])) : 'nunca',
                     $l['dias'] ?? '']), ';');
    }
    fclose($f);
    exit;
}
?>
<!DOCTYPE html>
<html lang="pt-br" data-theme="<?= $e(dombagTema()) ?>">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>CRM · Clientes sem contato | DOMBAG</title>
<link rel="stylesheet" href="/public/css/unified_admin.css?v=20261210">
<?php require_once $_SERVER['DOCUMENT_ROOT'] . '/shared/app_icone.php'; appHeadTags(); ?>
<?= crmCss() ?>
</head>
<body>
<div class="app-wrapper">
  <?php include $_SERVER['DOCUMENT_ROOT'] . '/shared/sidebar.php'; ?>
  <div class="main">
    <header class="topbar">
      <div class="topbar-left"><div class="page-title">
        <h1>CRM · Clientes sem contato</h1>
        <p>Quem comprou nos últimos 12 meses e está sem conversa no WhatsApp<?= $alvo['admin'] && $alvo['uid'] !== usuCodigo() ? ' de ' . $e($alvo['nome']) : '' ?>.</p>
      </div></div>
    </header>
    <div class="content">
      <?= crmAbas('/crm/sem-contato', $alvo) ?>
      <?php if ($erro !== ''): ?>
        <div class="crm-aviso alert-err"><?= $e($erro) ?></div>
      <?php else: ?>
        <?php if ($aviso !== ''): ?><div class="crm-aviso alert-warn"><?= $e($aviso) ?></div><?php endif; ?>
        <div class="panel">
          <form class="crm-filtros" method="get">
            <?php if ($alvo['admin']): ?><input type="hidden" name="usu" value="<?= (int) $alvo['uid'] ?>"><?php endif; ?>
            <div class="field"><label for="dias">Sem mensagem há pelo menos</label>
              <select id="dias" name="dias" onchange="this.form.submit()">
                <?php foreach ([15, 30, 60, 90] as $d): ?><option value="<?= $d ?>" <?= $d === $dias ? 'selected' : '' ?>><?= $d ?> dias</option><?php endforeach; ?>
              </select></div>
            <a class="btn-secondary" href="?<?= $e(http_build_query($qsUsu + ['dias' => $dias, 'csv' => 1])) ?>">Exportar CSV</a>
            <span class="crm-muted" style="align-self:center;"><?= count($linhas) ?> cliente(s)</span>
          </form>
        </div>
        <div class="panel" style="margin-top:14px;">
          <div class="table-wrap">
            <table>
              <thead><tr><th>Cliente</th><th>Cidade</th><th>Telefone no ERP</th><th>Última compra</th><th style="text-align:right;">Pedidos</th><th style="text-align:right;">Valor (12 meses)</th><th>Última mensagem</th></tr></thead>
              <tbody>
              <?php if (!$linhas): ?><tr><td colspan="7" class="crm-muted">Nenhum cliente nessa situação.</td></tr><?php endif; ?>
              <?php foreach ($linhas as $l): ?>
                <tr>
                  <td><span class="crm-tag cli"><?= (int) $l['cli_codigo'] ?></span> <?= $e($l['nome']) ?></td>
                  <td><?= $e($l['cidade']) ?></td>
                  <td><?= $e($l['telefone']) ?: '<span class="crm-muted">—</span>' ?></td>
                  <td><?= $e(date('d/m/Y', strtotime((string) $l['ult_compra']))) ?></td>
                  <td style="text-align:right;"><?= (int) $l['pedidos'] ?></td>
                  <td style="text-align:right;"><?= $e($moeda($l['valor'])) ?></td>
                  <td><?= $l['ult_msg'] ? $e(date('d/m/Y', strtotime((string) $l['ult_msg']))) . ' <span class="crm-muted">(' . (int) $l['dias'] . ' dias)</span>' : '<span class="crm-tag fora">nunca</span>' ?></td>
                </tr>
              <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        </div>
      <?php endif; ?>
    </div>
  </div>
</div>
</body>
</html>
