<?php
declare(strict_types=1);
require_once $_SERVER['DOCUMENT_ROOT'] . '/config/config.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/modules/login/auth.php';

// ══════════════════════════════════════════════════════════════════════════════
//  DOMBAG — Conferência de Pagamentos (só administradores)
//  Contas a pagar do Yzidro × extrato e saldos dos bancos. Regras e consultas:
//  shared/financeiro_conferencia.php. Só leitura: nada é gravado no Yzidro.
// ══════════════════════════════════════════════════════════════════════════════

$st = dbPDO()->prepare('SELECT USU_ADMIN FROM USUARIOS WHERE USU_CODIGO = :c');
$st->execute([':c' => usuCodigo()]);
if (empty($st->fetchColumn())) {
    http_response_code(403);
    include $_SERVER['DOCUMENT_ROOT'] . '/shared/403.php';
    exit;
}

require_once $_SERVER['DOCUMENT_ROOT'] . '/shared/financeiro_conferencia.php';

$hoje = date('Y-m-d');
$erro = '';
$d    = null;
try {
    $pg = dbPG();
    if (!$pg) throw new RuntimeException('Sem conexão com o Yzidro.');
    $d = finConferencia($pg, $hoje);
} catch (Throwable $e) {
    $erro = $e->getMessage();
}

function fcEsc($v): string { return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); }
function fcMoney(float $v): string { return 'R$ ' . number_format($v, 2, ',', '.'); }
function fcData(string $d): string { return date('d/m', strtotime($d)); }
function fcDataHora(?string $d): string { return $d ? date('d/m H:i', strtotime($d)) : '—'; }
function fcDiaSemana(string $d): string { return ['dom', 'seg', 'ter', 'qua', 'qui', 'sex', 'sáb'][(int) date('w', strtotime($d))]; }
function fcTitulo(array $t): string
{
    $p = $t['parcela'] ? ' · parc. ' . $t['parcela'] . ($t['parcelas'] ? '/' . $t['parcelas'] : '') : '';
    $doc = $t['documento'] !== '' ? ' · doc. ' . $t['documento'] : '';
    return 'Título ' . $t['cp'] . $p . $doc;
}

// ── Números do quadro ─────────────────────────────────────────────────────────
$q = [];
if ($d) {
    $divergentesExtrato = array_values(array_filter($d['pagos_sem_baixa'], fn ($p) => $p['situacao'] === 'divergente'));
    $qtdDiv = count($divergentesExtrato) + count($d['boleto_divergente']);
    $saldoTotal = array_sum(array_column($d['contas'], 'saldo'));
    $total7 = array_sum(array_column($d['dias'], 'total'));
    $qtd7 = array_sum(array_column($d['dias'], 'qtd'));
    $semBaixa = count($d['pagos_sem_baixa']);
    $comTitulo = count(array_filter($d['pagos_sem_baixa'], fn ($p) => $p['titulo'] !== null));
    $q = [
        ['DDA × Yzidro', 'Identificar boletos não lançados', 'cinza', 'Sem fonte do DDA', 'O DDA não está no Yzidro. Falta definir de onde ler: arquivo ou API do banco.', '#dda'],
        ['Valor do boleto × parcela', 'Identificar divergências', $qtdDiv ? 'amarelo' : 'verde', $qtdDiv ? $qtdDiv . ' divergência(s)' : 'Sem divergência', 'Boleto pago com valor diferente da parcela e código de barras com outro valor.', '#divergencias'],
        ['Pagamentos já agendados', 'Evitar duplicidades', count($d['duplicidades']) ? 'vermelho' : 'verde', count($d['duplicidades']) ? count($d['duplicidades']) . ' possível(is)' : 'Nenhuma', 'Títulos repetidos e títulos abertos que já saíram do banco.', '#duplicidades'],
        ['Saldo dos bancos', 'Sugerir de qual conta pagar', $d['sem_saldo'] > 0 ? 'vermelho' : 'verde', fcMoney($saldoTotal), $d['sem_saldo'] > 0 ? 'Faltam ' . fcMoney($d['sem_saldo']) . ' para os próximos sete dias.' : 'O saldo cobre os próximos sete dias.', '#saldos'],
        ['Vencimentos futuros', 'Organizar os próximos sete dias', 'azul', fcMoney($total7), $qtd7 . ' título(s) de hoje até ' . fcData(end($d['dias'])['data']) . '.', '#vencimentos'],
        ['Pagamentos realizados', 'Preparar a conferência das baixas', $semBaixa ? 'amarelo' : 'verde', $semBaixa ? $semBaixa . ' sem baixa' : 'Tudo baixado', $semBaixa ? $comTitulo . ' com título encontrado no Yzidro.' : 'Todo débito do extrato está conciliado.', '#realizados'],
    ];
}
$rotuloSit = ['baixar' => 'Dar baixa', 'divergente' => 'Valor diferente', 'sem_titulo' => 'Sem título'];
?>
<!DOCTYPE html>
<html lang="pt-br" data-theme="<?= htmlspecialchars(dombagTema()) ?>">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Conferência de Pagamentos | DOMBAG</title>
<link rel="stylesheet" href="/public/css/unified_admin.css?v=20261210">
<?php require_once $_SERVER['DOCUMENT_ROOT'] . '/shared/app_icone.php'; appHeadTags(); ?>
<style>
*,*::before,*::after{margin:0;padding:0;box-sizing:border-box;}
body{font-family:'Encode Sans','Segoe UI',system-ui,sans-serif;background:var(--blue-deep);color:var(--text-primary);overflow:hidden;height:100vh;}
.app-wrapper{display:flex;height:100vh;overflow:hidden;}
.main{flex:1;display:flex;flex-direction:column;overflow:hidden;min-width:0;}
.topbar{padding:14px 24px;border-bottom:1px solid var(--border);display:flex;align-items:center;justify-content:space-between;background:var(--blue-mid);flex-shrink:0;gap:12px;}
.page-title h1{font-size:17px;font-weight:600;letter-spacing:-.2px;}
.page-title p{font-size:11.5px;color:var(--text-muted);margin-top:1px;}
.btn-primary{background:var(--blue-accent);color:#fff;border:none;padding:8px 16px;border-radius:7px;font-size:13px;font-weight:600;font-family:inherit;cursor:pointer;display:inline-flex;align-items:center;gap:6px;white-space:nowrap;}
.btn-primary:hover{background:var(--blue-accent-hover);}
.content{flex:1;overflow:auto;padding:24px;display:flex;flex-direction:column;gap:20px;}
.alert-err{background:rgba(239,68,68,.1);border:1px solid rgba(239,68,68,.25);color:var(--red);border-radius:8px;padding:10px 16px;font-size:12.5px;}
.panel{background:var(--card-bg);border:1px solid var(--border);border-radius:var(--radius);overflow:hidden;scroll-margin-top:12px;flex-shrink:0;}
.panel-header{padding:13px 18px;border-bottom:1px solid var(--border);display:flex;align-items:baseline;justify-content:space-between;gap:10px;flex-wrap:wrap;}
.panel-title{font-size:14px;font-weight:600;}
.panel-sub{font-size:11.5px;color:var(--text-muted);}
.panel-body{padding:16px 18px;}
.table-wrap{overflow:auto;max-height:440px;}
table{width:100%;border-collapse:collapse;}
th{padding:9px 14px;text-align:left;font-size:10px;font-weight:700;color:var(--text-muted);letter-spacing:.07em;text-transform:uppercase;border-bottom:1px solid var(--border);background:var(--tooltip-bg);white-space:nowrap;position:sticky;top:0;z-index:1;}
td{padding:9px 14px;font-size:12.5px;border-bottom:1px solid var(--border);vertical-align:top;}
tr:last-child td{border-bottom:none;}
.num{text-align:right;white-space:nowrap;}
.muted{color:var(--text-muted);font-size:11.5px;}
.vazio{padding:28px;text-align:center;color:var(--text-muted);font-size:13px;}
.pill{display:inline-flex;align-items:center;padding:2px 9px;border-radius:999px;font-size:11px;font-weight:600;white-space:nowrap;}
.p-verde{background:rgba(34,197,94,.12);color:#22c55e;}
.p-amarelo{background:rgba(245,158,11,.14);color:var(--amber);}
.p-vermelho{background:rgba(239,68,68,.12);color:var(--red);}
.p-azul{background:rgba(12,183,242,.12);color:var(--blue-light);}
.p-cinza{background:rgba(148,163,184,.14);color:var(--text-muted);}
/* Quadro */
.quadro td:first-child{font-weight:600;}
.quadro a{color:inherit;text-decoration:none;}
.quadro tr[data-href]{cursor:pointer;}
.quadro tr[data-href]:hover td{background:var(--card-hover);}
/* Saldos */
.contas{display:grid;grid-template-columns:repeat(auto-fill,minmax(230px,1fr));gap:12px;}
.conta{border:1px solid var(--border);border-radius:10px;padding:14px;}
.conta-nome{font-size:12.5px;font-weight:600;margin-bottom:6px;}
.conta-saldo{font-size:20px;font-weight:700;letter-spacing:-.5px;}
.conta-linha{display:flex;justify-content:space-between;font-size:11.5px;color:var(--text-muted);margin-top:4px;}
.barra{height:6px;border-radius:4px;background:var(--border);overflow:hidden;margin-top:8px;}
.barra span{display:block;height:100%;background:var(--blue-light);}
.falta{margin-top:12px;font-size:12.5px;color:var(--red);}
/* Dias */
.dias{display:grid;grid-template-columns:repeat(8,1fr);gap:8px;margin-bottom:14px;}
.dia{border:1px solid var(--border);border-radius:9px;padding:10px;cursor:pointer;background:transparent;color:inherit;font-family:inherit;text-align:left;}
.dia:hover{background:var(--card-hover);}
.dia.ativo{border-color:var(--blue-light);box-shadow:0 0 0 1px var(--blue-light) inset;}
.dia-nome{font-size:11px;color:var(--text-muted);text-transform:uppercase;letter-spacing:.05em;}
.dia-valor{font-size:14px;font-weight:700;margin-top:4px;}
.dia-qtd{font-size:11px;color:var(--text-muted);margin-top:2px;}
.sem-conta{color:var(--red);font-weight:600;}
details summary{cursor:pointer;font-size:12.5px;color:var(--text-muted);padding:12px 18px;}
@media(max-width:1100px){.dias{grid-template-columns:repeat(4,1fr);}}
@media(max-width:640px){.dias{grid-template-columns:repeat(2,1fr);}.content{padding:14px;}}
</style>
</head>
<body>
<div class="app-wrapper">
  <?php include $_SERVER['DOCUMENT_ROOT'] . '/shared/sidebar.php'; ?>
  <div class="main">
    <header class="topbar">
      <div class="page-title">
        <h1>Conferência de Pagamentos</h1>
        <p>Contas a pagar do Yzidro × extrato e saldo dos bancos · somente leitura</p>
      </div>
      <button class="btn-primary" onclick="location.reload()">Atualizar</button>
    </header>

    <div class="content">
      <?php if ($erro !== ''): ?>
      <div class="alert-err"><?= fcEsc($erro) ?></div>
      <?php else: ?>

      <!-- Quadro das conferências -->
      <section class="panel">
        <div class="panel-header">
          <span class="panel-title">Conferências</span>
          <span class="panel-sub">Saldos lidos do banco pelo Yzidro em <?= fcDataHora($d['contas'][0]['lido_em'] ?? null) ?></span>
        </div>
        <div class="table-wrap" style="max-height:none;">
          <table class="quadro tabela-cards">
            <thead><tr><th data-destaque>Conferência</th><th>Objetivo</th><th data-destaque>Situação</th><th>Detalhe</th></tr></thead>
            <tbody>
              <?php foreach ($q as [$nome, $obj, $cor, $sit, $det, $href]): ?>
              <tr data-href="<?= fcEsc($href) ?>">
                <td><a href="<?= fcEsc($href) ?>"><?= fcEsc($nome) ?></a></td>
                <td><?= fcEsc($obj) ?></td>
                <td><span class="pill p-<?= $cor ?>"><?= fcEsc($sit) ?></span></td>
                <td class="muted"><?= fcEsc($det) ?></td>
              </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </section>

      <!-- Saldo dos bancos -->
      <section class="panel" id="saldos">
        <div class="panel-header">
          <span class="panel-title">Saldo dos bancos</span>
          <span class="panel-sub">Sugestão: cada título dos próximos sete dias vai para a conta com mais saldo restante</span>
        </div>
        <div class="panel-body">
          <div class="contas">
            <?php foreach ($d['contas'] as $c):
              $pct = $c['saldo'] > 0 ? min(100, $c['comprometido'] / $c['saldo'] * 100) : 0; ?>
            <div class="conta">
              <div class="conta-nome"><?= fcEsc($c['nome']) ?></div>
              <div class="conta-saldo" style="<?= $c['saldo'] < 0 ? 'color:var(--red)' : '' ?>"><?= fcMoney($c['saldo']) ?></div>
              <div class="barra"><span style="width:<?= round($pct) ?>%"></span></div>
              <div class="conta-linha"><span>Sugerido pagar</span><span><?= fcMoney($c['comprometido']) ?></span></div>
              <div class="conta-linha"><span>Sobra</span><span><?= fcMoney($c['restante']) ?></span></div>
              <div class="conta-linha"><span>Lido do banco</span><span><?= fcDataHora($c['lido_em']) ?></span></div>
            </div>
            <?php endforeach; ?>
          </div>
          <?php if ($d['sem_saldo'] > 0): ?>
          <div class="falta">Faltam <?= fcMoney($d['sem_saldo']) ?> para pagar tudo o que vence até <?= fcData(end($d['dias'])['data']) ?>. Os títulos sem conta estão marcados em Vencimentos futuros. Provisionados contam como despesa prevista.</div>
          <?php endif; ?>
        </div>
      </section>

      <!-- Vencimentos futuros -->
      <section class="panel" id="vencimentos">
        <div class="panel-header">
          <span class="panel-title">Vencimentos futuros</span>
          <span class="panel-sub">Títulos abertos de hoje a <?= fcData(end($d['dias'])['data']) ?>. Clique num dia para filtrar.</span>
        </div>
        <div class="panel-body" style="padding-bottom:0;">
          <div class="dias">
            <?php foreach ($d['dias'] as $dia): ?>
            <button type="button" class="dia" data-dia="<?= $dia['data'] ?>">
              <div class="dia-nome"><?= fcDiaSemana($dia['data']) ?> <?= fcData($dia['data']) ?><?= $dia['data'] === $hoje ? ' · hoje' : '' ?></div>
              <div class="dia-valor"><?= fcMoney($dia['total']) ?></div>
              <div class="dia-qtd"><?= $dia['qtd'] ?> título(s)<?= $dia['provisionado'] > 0 ? ' · ' . fcMoney($dia['provisionado']) . ' provisionado' : '' ?></div>
            </button>
            <?php endforeach; ?>
          </div>
        </div>
        <div class="table-wrap">
          <table class="tabela-cards" id="tblVenc">
            <thead><tr><th data-destaque>Vencimento</th><th data-destaque>Fornecedor</th><th>Título</th><th data-destaque class="num">Valor</th><th>Pagar pela conta</th></tr></thead>
            <tbody>
            <?php foreach ($d['proximos'] as $t): ?>
              <tr data-dia="<?= $t['vencimento'] ?>">
                <td><?= fcDiaSemana($t['vencimento']) ?> <?= fcData($t['vencimento']) ?></td>
                <td><?= fcEsc($t['fornecedor']) ?><?php if ($t['complemento'] !== ''): ?><div class="muted"><?= fcEsc($t['complemento']) ?></div><?php endif; ?></td>
                <td class="muted"><?= fcEsc(fcTitulo($t)) ?><?php if ($t['provisionado']): ?> <span class="pill p-cinza">Provisionado</span><?php endif; ?></td>
                <td class="num"><?= fcMoney($t['valor']) ?></td>
                <td><?= $t['conta_sugerida'] !== null ? fcEsc($d['nome_conta'][$t['conta_sugerida']]) : '<span class="sem-conta">Sem saldo</span>' ?></td>
              </tr>
            <?php endforeach; ?>
            <?php if (!$d['proximos']): ?><tr><td colspan="5" class="vazio">Nada vence nos próximos sete dias.</td></tr><?php endif; ?>
            </tbody>
          </table>
        </div>
        <?php if ($d['vencidos']): ?>
        <details>
          <summary><?= count($d['vencidos']) ?> título(s) vencido(s) nos últimos 30 dias ainda em aberto · <?= fcMoney(array_sum(array_column($d['vencidos'], 'valor'))) ?></summary>
          <div class="table-wrap">
            <table class="tabela-cards">
              <thead><tr><th data-destaque>Vencimento</th><th data-destaque>Fornecedor</th><th>Título</th><th data-destaque class="num">Valor</th></tr></thead>
              <tbody>
              <?php foreach ($d['vencidos'] as $t): ?>
                <tr>
                  <td><?= fcData($t['vencimento']) ?></td>
                  <td><?= fcEsc($t['fornecedor']) ?><?php if ($t['complemento'] !== ''): ?><div class="muted"><?= fcEsc($t['complemento']) ?></div><?php endif; ?></td>
                  <td class="muted"><?= fcEsc(fcTitulo($t)) ?><?php if ($t['provisionado']): ?> <span class="pill p-cinza">Provisionado</span><?php endif; ?></td>
                  <td class="num"><?= fcMoney($t['valor']) ?></td>
                </tr>
              <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        </details>
        <?php endif; ?>
      </section>

      <!-- Pagamentos realizados -->
      <section class="panel" id="realizados">
        <div class="panel-header">
          <span class="panel-title">Pagamentos realizados sem baixa</span>
          <span class="panel-sub">Débitos dos últimos 30 dias que o Yzidro marcou como "Transação não encontrada no Yzidro"</span>
        </div>
        <div class="table-wrap">
          <table class="tabela-cards">
            <thead><tr><th data-destaque>Data</th><th>Conta</th><th data-destaque>Lançamento no banco</th><th data-destaque class="num">Valor</th><th>O que fazer</th><th>Título no Yzidro</th></tr></thead>
            <tbody>
            <?php foreach ($d['pagos_sem_baixa'] as $p): $t = $p['titulo']; ?>
              <tr>
                <td><?= fcDataHora($p['data']) ?></td>
                <td class="muted"><?= fcEsc($p['conta']) ?></td>
                <td><?= fcEsc($p['descricao']) ?></td>
                <td class="num"><?= fcMoney($p['valor']) ?></td>
                <td><span class="pill <?= ['baixar' => 'p-verde', 'divergente' => 'p-amarelo', 'sem_titulo' => 'p-cinza'][$p['situacao']] ?>"><?= $rotuloSit[$p['situacao']] ?></span></td>
                <td><?php if ($t): ?><?= fcEsc($t['fornecedor']) ?><div class="muted"><?= fcEsc(fcTitulo($t)) ?> · vence <?= fcData($t['vencimento']) ?> · <?= fcMoney($t['valor']) ?></div><?php else: ?><span class="muted">Nenhum título aberto desse CNPJ: lançar ou conferir no Yzidro</span><?php endif; ?></td>
              </tr>
            <?php endforeach; ?>
            <?php if (!$d['pagos_sem_baixa']): ?><tr><td colspan="6" class="vazio">Todo débito do extrato está conciliado no Yzidro.</td></tr><?php endif; ?>
            </tbody>
          </table>
        </div>
      </section>

      <!-- Duplicidades -->
      <section class="panel" id="duplicidades">
        <div class="panel-header">
          <span class="panel-title">Possíveis duplicidades</span>
          <span class="panel-sub">Antes de agendar, confira estes títulos abertos</span>
        </div>
        <div class="table-wrap">
          <table class="tabela-cards">
            <thead><tr><th data-destaque>Motivo</th><th data-destaque>Fornecedor</th><th>Títulos abertos</th><th data-destaque class="num">Valor</th><th>Já pago em</th></tr></thead>
            <tbody>
            <?php foreach ($d['duplicidades'] as $x): $t0 = $x['titulos'][0]; $o = $x['outro']; ?>
              <tr>
                <td><span class="pill p-vermelho"><?= ['repetido' => 'Título repetido', 'ja_pago_banco' => 'Já saiu do banco', 'ja_baixado' => 'Já baixado'][$x['tipo']] ?></span></td>
                <td><?= fcEsc($t0['fornecedor']) ?></td>
                <td class="muted"><?php foreach ($x['titulos'] as $t): ?><div><?= fcEsc(fcTitulo($t)) ?> · vence <?= fcData($t['vencimento']) ?></div><?php endforeach; ?></td>
                <td class="num"><?= fcMoney($t0['valor']) ?></td>
                <td class="muted"><?php
                  if ($x['tipo'] === 'ja_pago_banco') echo fcEsc($o['conta']) . ' · ' . fcDataHora($o['data']) . '<div>' . fcEsc($o['descricao']) . '</div>';
                  elseif ($x['tipo'] === 'ja_baixado') echo 'Baixa do título ' . (int) $o['cp'] . ' parc. ' . (int) $o['parcela'] . ' em ' . fcData($o['data']);
                  else echo '—';
                ?></td>
              </tr>
            <?php endforeach; ?>
            <?php if (!$d['duplicidades']): ?><tr><td colspan="5" class="vazio">Nenhuma duplicidade encontrada.</td></tr><?php endif; ?>
            </tbody>
          </table>
        </div>
      </section>

      <!-- Valor do boleto × parcela -->
      <section class="panel" id="divergencias">
        <div class="panel-header">
          <span class="panel-title">Valor do boleto × parcela</span>
          <span class="panel-sub"><?= $d['titulos_com_barras'] ?> de <?= $d['qtd_titulos'] ?> títulos do período têm código de barras no Yzidro</span>
        </div>
        <div class="table-wrap">
          <table class="tabela-cards">
            <thead><tr><th data-destaque>Origem</th><th data-destaque>Fornecedor</th><th>Título</th><th class="num">Parcela</th><th data-destaque class="num">Boleto</th><th class="num">Diferença</th></tr></thead>
            <tbody>
            <?php foreach ($divergentesExtrato as $p): $t = $p['titulo']; ?>
              <tr>
                <td>Pago no banco em <?= fcData($p['data']) ?><div class="muted"><?= fcEsc($p['conta']) ?></div></td>
                <td><?= fcEsc($t['fornecedor']) ?></td>
                <td class="muted"><?= fcEsc(fcTitulo($t)) ?> · vence <?= fcData($t['vencimento']) ?></td>
                <td class="num"><?= fcMoney($t['valor']) ?></td>
                <td class="num"><?= fcMoney($p['valor']) ?></td>
                <td class="num"><?= fcMoney($p['valor'] - $t['valor']) ?></td>
              </tr>
            <?php endforeach; ?>
            <?php foreach ($d['boleto_divergente'] as $t): ?>
              <tr>
                <td>Código de barras</td>
                <td><?= fcEsc($t['fornecedor']) ?></td>
                <td class="muted"><?= fcEsc(fcTitulo($t)) ?> · vence <?= fcData($t['vencimento']) ?></td>
                <td class="num"><?= fcMoney($t['valor']) ?></td>
                <td class="num"><?= fcMoney($t['valor_boleto']) ?></td>
                <td class="num"><?= fcMoney($t['diferenca']) ?></td>
              </tr>
            <?php endforeach; ?>
            <?php if (!$divergentesExtrato && !$d['boleto_divergente']): ?><tr><td colspan="6" class="vazio">Nenhuma divergência entre boleto e parcela.</td></tr><?php endif; ?>
            </tbody>
          </table>
        </div>
      </section>

      <!-- DDA -->
      <section class="panel" id="dda">
        <div class="panel-header"><span class="panel-title">DDA × Yzidro</span><span class="pill p-cinza">Sem fonte do DDA</span></div>
        <div class="panel-body muted" style="font-size:12.5px;line-height:1.6;">
          Os boletos do DDA não chegam ao Yzidro: ele lê o saldo e o extrato do banco, mas não a lista de boletos emitidos contra a empresa.
          Para achar boleto não lançado, é preciso definir de onde virá o DDA (arquivo exportado do internet banking ou API do banco).
          Até lá, um boleto pago sem título aparece em Pagamentos realizados sem baixa, como "Sem título".
        </div>
      </section>

      <?php endif; ?>
    </div>
  </div>
</div>
<script>
document.querySelectorAll('.quadro tr[data-href]').forEach(function (tr) {
  tr.addEventListener('click', function () { location.hash = tr.dataset.href; });
});
(function () {
  var botoes = document.querySelectorAll('.dia[data-dia]');
  var linhas = document.querySelectorAll('#tblVenc tbody tr[data-dia]');
  var ativo = null;
  botoes.forEach(function (b) {
    b.addEventListener('click', function () {
      ativo = ativo === b.dataset.dia ? null : b.dataset.dia;
      botoes.forEach(function (x) { x.classList.toggle('ativo', x.dataset.dia === ativo); });
      linhas.forEach(function (tr) { tr.style.display = !ativo || tr.dataset.dia === ativo ? '' : 'none'; });
    });
  });
})();
</script>
</body>
</html>
