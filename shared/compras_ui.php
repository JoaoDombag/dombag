<?php
declare(strict_types=1);

// ══════════════════════════════════════════════════════════════════════════════
//  DOMBAG — Módulo Compras: peças de tela comuns à lista e ao detalhe
// ══════════════════════════════════════════════════════════════════════════════

require_once __DIR__ . '/compras.php';

/** Token CSRF das telas de compras. */
function cmpCsrf(): string
{
    if (empty($_SESSION['cmp_csrf'])) {
        $_SESSION['cmp_csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['cmp_csrf'];
}

/** Cabeçalho HTML comum (CSS do sistema, ícone, token e script do módulo). */
function cmpHead(string $titulo): string
{
    ob_start();
    $e = static fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
    ?>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="cmp-csrf" content="<?= $e(cmpCsrf()) ?>">
<title><?= $e($titulo) ?> | DOMBAG</title>
<link rel="stylesheet" href="/public/css/unified_admin.css?v=20261210">
<?php require_once $_SERVER['DOCUMENT_ROOT'] . '/shared/app_icone.php'; appHeadTags(); ?>
<?= cmpCss() ?>
<script src="/public/js/compras.js?v=20261217" defer></script>
<?php
    return (string) ob_get_clean();
}

/** Janela do formulário da requisição (nova ou alteração). */
function cmpDialogRequisicao(): string
{
    ob_start();
    ?>
<dialog class="cmp-dlg" id="dlg-req" aria-labelledby="dlg-req-titulo">
  <form class="cmp-form" id="form-req" novalidate>
    <div class="inteiro"><b id="dlg-req-titulo">Nova requisição de compra</b>
      <div class="cmp-muted">O comprador recebe a requisição, faz os orçamentos e manda para o administrador aprovar.</div></div>
    <input type="hidden" name="id">
    <div class="inteiro">
      <div class="cmp-itens" id="req-itens"></div>
      <button type="button" class="btn-secondary" id="req-mais" style="margin-top:8px;">+ Outro item</button>
    </div>
    <div class="field inteiro"><label for="req-just">Para que é a compra? *</label>
      <textarea name="justificativa" id="req-just" maxlength="5000" required placeholder="Ex.: reposição de linha para a costura da alça; a caixa atual acaba na sexta"></textarea></div>
    <div class="field"><label for="req-setor">Setor</label><input type="text" name="setor" id="req-setor" maxlength="100" placeholder="Ex.: Costura, Manutenção, Escritório"></div>
    <div class="field"><label for="req-nec">Precisa até</label><input type="date" name="necessidade" id="req-nec"></div>
    <div class="field"><label for="req-prio">Prioridade</label><select name="prioridade" id="req-prio">
      <?php foreach (CMP_PRIORIDADES as $k => $rot): ?><option value="<?= $k ?>"><?= $rot ?></option><?php endforeach; ?></select></div>
    <div class="inteiro cmp-muted" id="req-msg" role="status" aria-live="polite"></div>
  </form>
  <div class="cmp-rodape">
    <button class="btn-secondary" type="button" onclick="document.getElementById('dlg-req').close()">Cancelar</button>
    <button class="btn-primary" type="submit" form="form-req">Salvar requisição</button>
  </div>
</dialog>
<?php
    return (string) ob_get_clean();
}
