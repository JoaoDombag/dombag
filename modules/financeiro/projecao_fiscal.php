<?php
declare(strict_types=1);
require_once $_SERVER['DOCUMENT_ROOT'] . '/config/config.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/modules/login/auth.php';

// ══════════════════════════════════════════════════════════════════════════════
//  DOMBAG — Projeção Fiscal (só administradores)
//  ICMS, IPI, PIS e COFINS do mês nos dias 10, 20 e fechamento: notas do
//  Yzidro + carteira e compras previstas, a partir do saldo da contabilidade.
//  Regras e consultas: shared/projecao_fiscal.php. Só leitura do Yzidro.
// ══════════════════════════════════════════════════════════════════════════════

$st = dbPDO()->prepare('SELECT USU_ADMIN FROM USUARIOS WHERE USU_CODIGO = :c');
$st->execute([':c' => usuCodigo()]);
if (empty($st->fetchColumn())) {
    http_response_code(403);
    include $_SERVER['DOCUMENT_ROOT'] . '/shared/403.php';
    exit;
}

require_once $_SERVER['DOCUMENT_ROOT'] . '/shared/projecao_fiscal.php';

if (empty($_SESSION['pf_csrf'])) $_SESSION['pf_csrf'] = bin2hex(random_bytes(32));

$hoje = date('Y-m-d');
$mesAtual = substr($hoje, 0, 7);
$mesMax = date('Y-m', strtotime($mesAtual . '-01 +1 month'));
$mes = (string) ($_POST['mes'] ?? $_GET['mes'] ?? $mesAtual);
if (!preg_match('/^\d{4}-\d{2}$/', $mes) || $mes > $mesMax) $mes = $mesAtual;
$vencidos = !empty($_GET['vencidos']);

// Gravar o saldo informado do mês anterior
$msg = '';
$erro = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!hash_equals($_SESSION['pf_csrf'], (string) ($_POST['csrf'] ?? ''))) throw new RuntimeException('Sessão expirada. Recarregue a página.');
        $valores = [];
        foreach (PF_TRIBUTOS as $t) {
            $v = abs(pfNumero((string) ($_POST['valor'][$t] ?? '0')));
            $valores[$t] = (($_POST['sit'][$t] ?? 'C') === 'D') ? -$v : $v;
        }
        $fonte = trim((string) ($_POST['fonte'] ?? ''));
        if ($fonte === '') throw new RuntimeException('Informe de onde vem o saldo (ex.: Fechamento 11/2026 da Integrale).');
        pfSalvarSaldo(dbPDO(), pfMesAnterior($mes), $valores, $fonte, usuCodigo());
        header('Location: ?' . http_build_query(['mes' => $mes, 'salvo' => 1]));
        exit;
    } catch (Throwable $e) {
        $erro = $e->getMessage();
    }
}
if (!empty($_GET['salvo'])) $msg = 'Saldo gravado.';

$r = null;
try {
    $pg = dbPG();
    if (!$pg) throw new RuntimeException('Sem conexão com o Yzidro.');
    $r = pfDados($pg, dbPDO(), $mes, $hoje, $vencidos);
} catch (Throwable $e) {
    $erro = $erro ?: $e->getMessage();
}

function pfEsc($v): string { return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); }
function pfMoney(float $v): string { return ($v < 0 ? '−' : '') . 'R$ ' . number_format(abs($v), 2, ',', '.'); }
function pfData(string $d): string { return date('d/m', strtotime($d)); }
function pfPct(float $v): string { return number_format($v * 100, 2, ',', '.') . '%'; }
function pfNomeMes(string $mes): string
{
    $n = ['', 'janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho', 'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro'];
    return $n[(int) substr($mes, 5, 2)] . '/' . substr($mes, 0, 4);
}
$mesAnt = pfMesAnterior($mes);
$mesProx = date('Y-m', strtotime($mes . '-01 +1 month'));
$q = static fn (string $m) => '?' . http_build_query(['mes' => $m] + ($vencidos ? ['vencidos' => 1] : []));
?>
<!DOCTYPE html>
<html lang="pt-br" data-theme="<?= htmlspecialchars(dombagTema()) ?>">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Projeção Fiscal | DOMBAG</title>
<link rel="stylesheet" href="/public/css/unified_admin.css?v=20261210">
<?php require_once $_SERVER['DOCUMENT_ROOT'] . '/shared/app_icone.php'; appHeadTags(); ?>
<style>
*,*::before,*::after{margin:0;padding:0;box-sizing:border-box;}
body{font-family:'Encode Sans','Segoe UI',system-ui,sans-serif;background:var(--blue-deep);color:var(--text-primary);overflow:hidden;height:100vh;}
.app-wrapper{display:flex;height:100vh;overflow:hidden;}
.main{flex:1;display:flex;flex-direction:column;overflow:hidden;min-width:0;}
.topbar{padding:14px 24px;border-bottom:1px solid var(--border);display:flex;align-items:center;justify-content:space-between;background:var(--blue-mid);flex-shrink:0;gap:12px;flex-wrap:wrap;}
.page-title h1{font-size:17px;font-weight:600;letter-spacing:-.2px;}
.page-title p{font-size:11.5px;color:var(--text-muted);margin-top:1px;}
.content{flex:1;overflow:auto;padding:20px 24px;display:flex;flex-direction:column;gap:16px;}
.alert-err{background:rgba(239,68,68,.1);border:1px solid rgba(239,68,68,.25);color:var(--red);border-radius:8px;padding:10px 16px;font-size:12.5px;flex-shrink:0;}
.alert-ok{background:rgba(34,197,94,.1);border:1px solid rgba(34,197,94,.25);color:#22c55e;border-radius:8px;padding:10px 16px;font-size:12.5px;flex-shrink:0;}
.aviso{background:rgba(12,183,242,.07);border:1px solid rgba(12,183,242,.2);border-radius:8px;padding:10px 16px;font-size:12px;color:var(--text-muted);line-height:1.55;flex-shrink:0;}
.aviso b{color:var(--text-primary);font-weight:600;}
.aviso.amb{background:rgba(245,158,11,.08);border-color:rgba(245,158,11,.25);}
.opcoes{display:flex;flex-wrap:wrap;gap:10px 14px;align-items:center;background:var(--card-bg);border:1px solid var(--border);border-radius:var(--radius);padding:12px 16px;font-size:12.5px;flex-shrink:0;}
.opcoes label{display:inline-flex;align-items:center;gap:6px;cursor:pointer;}
.mes{font-size:14px;font-weight:700;min-width:130px;text-align:center;text-transform:capitalize;}
.btn{display:inline-flex;align-items:center;justify-content:center;min-width:32px;height:32px;padding:0 10px;border-radius:7px;border:1px solid var(--border);background:var(--blue-deep);color:var(--text-primary);text-decoration:none;font-size:13px;font-family:inherit;cursor:pointer;}
.btn:hover{background:var(--card-hover);}
.btn.off{opacity:.35;pointer-events:none;}
.btn-primary{background:var(--blue-accent);color:#fff;border:none;padding:8px 16px;border-radius:7px;font-size:13px;font-weight:600;font-family:inherit;cursor:pointer;}
.btn-primary:hover{background:var(--blue-accent-hover);}
.marcos{display:grid;grid-template-columns:repeat(3,1fr);gap:12px;flex-shrink:0;}
.marco{background:var(--card-bg);border:1px solid var(--border);border-radius:var(--radius);overflow:hidden;}
.marco.fech{border-color:rgba(12,183,242,.45);}
.marco-topo{padding:12px 16px;border-bottom:1px solid var(--border);display:flex;justify-content:space-between;align-items:baseline;gap:8px;}
.marco-titulo{font-size:13.5px;font-weight:700;}
.marco-total{padding:12px 16px 4px;}
.marco-total .lbl{font-size:11px;color:var(--text-muted);}
.marco-total .val{font-size:20px;font-weight:700;letter-spacing:-.4px;}
.marco table td,.marco table th{padding:7px 12px;}
.marco-tab{min-width:0;overflow-x:auto;}
.saldo-lbl{display:block;font-size:10.5px;font-weight:500;color:var(--text-muted);}
.pos{color:#22c55e;} .neg{color:var(--red);}
.pill{display:inline-flex;align-items:center;padding:2px 8px;border-radius:999px;font-size:10.5px;font-weight:600;white-space:nowrap;}
.p-real{background:rgba(34,197,94,.12);color:#22c55e;}
.p-proj{background:rgba(12,183,242,.12);color:var(--blue-light);}
.p-aviso{background:rgba(245,158,11,.14);color:#f59e0b;}
.p-cinza{background:rgba(148,163,184,.14);color:var(--text-muted);}
.panel{background:var(--card-bg);border:1px solid var(--border);border-radius:var(--radius);overflow:hidden;flex-shrink:0;}
.panel-header{padding:12px 16px;border-bottom:1px solid var(--border);display:flex;align-items:baseline;justify-content:space-between;gap:10px;flex-wrap:wrap;}
.panel-title{font-size:13.5px;font-weight:600;}
.panel-sub{font-size:11.5px;color:var(--text-muted);}
.duas{display:grid;grid-template-columns:1fr 1fr;gap:12px;flex-shrink:0;}
.duas .panel{height:100%;}
.form-saldo{padding:12px 16px;display:flex;flex-direction:column;gap:10px;}
.form-saldo .linha{display:grid;grid-template-columns:70px 110px 1fr;gap:8px;align-items:center;font-size:12.5px;}
.form-saldo input,.form-saldo select{height:32px;padding:0 10px;font-size:12.5px;font-family:inherit;background:var(--blue-deep);border:1px solid var(--border);border-radius:7px;color:var(--text-primary);width:100%;}
.form-saldo input.num{text-align:right;}
.abas{display:flex;gap:4px;flex-wrap:wrap;padding:10px 16px 0;}
.aba{background:none;border:1px solid transparent;border-bottom:none;color:var(--text-muted);font:inherit;font-size:12.5px;padding:8px 12px;border-radius:7px 7px 0 0;cursor:pointer;}
.aba.ativa{background:var(--blue-deep);border-color:var(--border);color:var(--text-primary);font-weight:600;}
.aba b{margin-left:4px;}
.lista{display:none;}
.lista.ativa{display:block;}
.lista-nota{padding:10px 16px;font-size:12px;color:var(--text-muted);border-bottom:1px solid var(--border);line-height:1.5;}
.table-wrap{overflow:auto;max-height:480px;}
table{width:100%;border-collapse:collapse;}
th{padding:8px 12px;text-align:left;font-size:10px;font-weight:700;color:var(--text-muted);letter-spacing:.07em;text-transform:uppercase;border-bottom:1px solid var(--border);background:var(--tooltip-bg);white-space:nowrap;position:sticky;top:0;z-index:1;}
td{padding:8px 12px;font-size:12.5px;border-bottom:1px solid var(--border);vertical-align:top;}
.num{text-align:right;white-space:nowrap;font-variant-numeric:tabular-nums;}
.muted{color:var(--text-muted);font-size:11.5px;}
.est{display:block;font-size:10.5px;color:var(--blue-light);}
.vazio{padding:22px 16px;text-align:center;color:var(--text-muted);font-size:12.5px;}
tfoot td{font-weight:700;background:var(--tooltip-bg);}
@media(max-width:1600px){.marcos{grid-template-columns:1fr;}.marco{display:flex;flex-wrap:wrap;}.marco-topo{flex:0 0 100%;}.marco-total{flex:0 0 220px;border-right:1px solid var(--border);}.marco-tab{flex:1 1 0;}}
@media(max-width:1200px){.duas{grid-template-columns:1fr;}}
@media(max-width:800px){.marco{display:block;}.marco-total{border-right:none;}}
@media(max-width:700px){.content{padding:14px;}}
</style>
</head>
<body>
<div class="app-wrapper">
  <?php include $_SERVER['DOCUMENT_ROOT'] . '/shared/sidebar.php'; ?>
  <div class="main">
    <header class="topbar">
      <div class="page-title">
        <h1>Projeção Fiscal</h1>
        <p>ICMS, IPI, PIS e COFINS nos dias 10, 20 e no fechamento · Yzidro · somente leitura</p>
      </div>
    </header>

    <div class="content">
      <form class="opcoes" method="get">
        <a class="btn" href="<?= pfEsc($q($mesAnt)) ?>" aria-label="Mês anterior">‹</a>
        <span class="mes"><?= pfEsc(pfNomeMes($mes)) ?></span>
        <a class="btn<?= $mesProx > $mesMax ? ' off' : '' ?>" href="<?= pfEsc($q($mesProx)) ?>" aria-label="Próximo mês">›</a>
        <?php if ($mes !== $mesAtual): ?><a class="btn" href="<?= pfEsc($q($mesAtual)) ?>">Mês atual</a><?php endif; ?>
        <input type="hidden" name="mes" value="<?= pfEsc($mes) ?>">
        <?php if ($mes === $mesAtual): ?>
        <label><input type="checkbox" name="vencidos" value="1" <?= $vencidos ? 'checked' : '' ?> onchange="this.form.submit()"> Incluir pedidos com saída vencida ou sem data (entram hoje)</label>
        <?php endif; ?>
      </form>

      <?php if ($msg): ?><div class="alert-ok"><?= pfEsc($msg) ?></div><?php endif; ?>
      <?php if ($erro !== ''): ?><div class="alert-err"><?= pfEsc($erro) ?></div><?php endif; ?>

      <?php if ($r):
        $ini = $r['inicial'];
        $dev = array_filter($ini['devedor'], static fn ($v) => $v > 0.005); ?>

      <div class="aviso">
        <b>Como é calculado:</b> saldo credor do fim de <?= pfEsc(pfNomeMes($mesAnt)) ?> + créditos das entradas − débitos das saídas, por tributo, sem compensar um tributo com outro.
        Débitos = NF-e de saída autorizadas no Yzidro; créditos = compras finalizadas no Yzidro (pela data de entrada) e devoluções com NF própria.
        Do dia de hoje até cada marco entra a <b>estimativa</b>: pedidos em carteira com saída prevista × débito médio de <?= pfEsc(pfNomeMes(substr($r['taxas']['de'], 0, 7))) ?> a <?= pfEsc(pfNomeMes(substr($r['taxas']['ate'], 0, 7))) ?>, e pedidos de compra com entrega prevista × crédito médio.
        Créditos que não vêm das notas (energia, fretes, ativo, ajustes da contabilidade) só entram pelo saldo informado; por isso a projeção tende a ficar acima do imposto real. Valide o aproveitamento com a contabilidade.
      </div>

      <?php if ($ini['origem'] === 'sem_saldo'): ?>
      <div class="aviso amb"><b>Sem saldo da contabilidade:</b> nenhum saldo informado para <?= pfEsc(pfNomeMes($mesAnt)) ?> nem para os meses anteriores. A projeção parte de zero. Informe o saldo abaixo.</div>
      <?php elseif ($ini['origem'] === 'calculado'): ?>
      <div class="aviso amb"><b>Saldo inicial calculado:</b> não há saldo informado para <?= pfEsc(pfNomeMes($mesAnt)) ?>. Ele foi calculado a partir do informado em <?= pfEsc(pfNomeMes($ini['base'] ?? $mesAnt)) ?> e das notas do Yzidro, sem os créditos que só a contabilidade tem. Quando o fechamento chegar, informe-o abaixo.</div>
      <?php endif; ?>

      <div class="marcos">
        <?php foreach ($r['marcos'] as $i => $m):
          $fech = $i === 2;
          $totalPagar = array_sum(array_column($m['apuracao'], 'a_pagar'));
          $temEst = array_sum($m['deb_est']) + array_sum($m['cre_est']) > 0.005; ?>
        <div class="marco<?= $fech ? ' fech' : '' ?>">
          <div class="marco-topo">
            <span class="marco-titulo"><?= $fech ? 'Fechamento' : 'Dia ' . substr($m['data'], 8, 2) ?> · <?= pfData($m['data']) ?></span>
            <span class="pill <?= $m['passado'] ? 'p-real' : 'p-proj' ?>"><?= $m['passado'] ? 'Realizado' : ($temEst ? 'Projetado' : 'Até hoje') ?></span>
          </div>
          <div class="marco-total">
            <div class="lbl">Imposto a pagar acumulado no mês</div>
            <div class="val <?= $totalPagar > 0 ? 'neg' : 'pos' ?>"><?= pfMoney($totalPagar) ?></div>
          </div>
          <div class="marco-tab table-wrap"><table>
            <thead><tr><th>Tributo</th><th class="num">Débitos</th><th class="num">Créditos</th><th class="num">Saldo no dia</th></tr></thead>
            <tbody>
            <?php foreach ($m['apuracao'] as $t => $a): ?>
              <tr>
                <td><b><?= $t ?></b><?= $a['inicial'] > 0 ? '<span class="saldo-lbl">credor inicial ' . pfMoney($a['inicial']) . '</span>' : '' ?></td>
                <td class="num"><?= pfMoney($a['debitos']) ?><?= $m['deb_est'][$t] > 0.005 ? '<span class="est">' . pfMoney($m['deb_est'][$t]) . ' estimado</span>' : '' ?></td>
                <td class="num"><?= pfMoney($a['creditos']) ?><?= $m['cre_est'][$t] > 0.005 ? '<span class="est">' . pfMoney($m['cre_est'][$t]) . ' estimado</span>' : '' ?></td>
                <td class="num"><b class="<?= $a['saldo'] < 0 ? 'neg' : 'pos' ?>"><?= pfMoney($a['saldo'] < 0 ? $a['a_pagar'] : $a['credor']) ?></b><span class="saldo-lbl"><?= $a['saldo'] < 0 ? 'a pagar' : 'credor' ?></span></td>
              </tr>
            <?php endforeach; ?>
            </tbody>
          </table></div>
        </div>
        <?php endforeach; ?>
      </div>

      <div class="duas">
        <section class="panel">
          <div class="panel-header">
            <span class="panel-title">Saldo do fim de <?= pfEsc(pfNomeMes($mesAnt)) ?></span>
            <span class="panel-sub"><?= $ini['origem'] === 'informado' ? 'Informado: ' . pfEsc($ini['fonte']) : 'Ainda não informado' ?></span>
          </div>
          <?php $inf = $r['informados'][$mesAnt] ?? []; ?>
          <form class="form-saldo" method="post">
            <input type="hidden" name="csrf" value="<?= pfEsc($_SESSION['pf_csrf']) ?>">
            <input type="hidden" name="mes" value="<?= pfEsc($mes) ?>">
            <?php foreach (PF_TRIBUTOS as $t):
              $v = (float) ($inf[$t]['valor'] ?? 0); ?>
            <div class="linha">
              <b><?= $t ?></b>
              <select name="sit[<?= $t ?>]" aria-label="Situação do <?= $t ?>">
                <option value="C" <?= $v >= 0 ? 'selected' : '' ?>>Credor</option>
                <option value="D" <?= $v < 0 ? 'selected' : '' ?>>Devedor</option>
              </select>
              <input class="num" type="text" inputmode="decimal" name="valor[<?= $t ?>]" value="<?= pfEsc(number_format(abs($v), 2, ',', '.')) ?>" aria-label="Valor do <?= $t ?>">
            </div>
            <?php endforeach; ?>
            <input type="text" name="fonte" maxlength="200" placeholder="De onde vem (ex.: Fechamento 11/2026 da Integrale)" value="<?= pfEsc($inf['ICMS']['fonte'] ?? '') ?>" aria-label="Fonte do saldo">
            <div class="muted">Credor passa para <?= pfEsc(pfNomeMes($mes)) ?>. Devedor é o imposto de <?= pfEsc(pfNomeMes($mesAnt)) ?> a pagar e não entra na conta deste mês.<?= !empty($inf) ? ' Última alteração: ' . date('d/m/Y H:i', strtotime((string) ($inf['ICMS']['atualizado'] ?? 'now'))) . '.' : '' ?></div>
            <div><button class="btn-primary" type="submit">Gravar saldo</button></div>
          </form>
        </section>

        <section class="panel">
          <div class="panel-header"><span class="panel-title">Bases da estimativa</span><span class="panel-sub"><?= pfData($r['taxas']['de']) ?> a <?= pfData($r['taxas']['ate']) ?></span></div>
          <div class="table-wrap"><table>
            <thead><tr><th>Tributo</th><th class="num">Débito médio nas saídas</th><th class="num">Crédito médio nas entradas</th></tr></thead>
            <tbody>
            <?php foreach (PF_TRIBUTOS as $t): ?>
              <tr><td><b><?= $t ?></b></td><td class="num"><?= pfPct($r['taxas']['debito'][$t]) ?></td><td class="num"><?= pfPct($r['taxas']['credito'][$t]) ?></td></tr>
            <?php endforeach; ?>
            </tbody>
            <tfoot><tr><td>Base</td><td class="num"><?= pfMoney($r['taxas']['base_venda']) ?></td><td class="num"><?= pfMoney($r['taxas']['base_compra']) ?></td></tr></tfoot>
          </table></div>
          <div class="lista-nota" style="border-bottom:none">
            Falta faturar no mês: <b><?= pfMoney(array_sum($r['futuro']['vendas'])) ?></b> em <?= count($r['futuro']['lista_vendas']) ?> pedidos. Falta receber de compras: <b><?= pfMoney(array_sum($r['futuro']['compras'])) ?></b> em <?= count($r['futuro']['lista_compras']) ?> pedidos.
            <?php if ($r['vencida']['n'] && !$vencidos): ?><br>Fora da conta: <?= $r['vencida']['n'] ?> pedidos em carteira com saída vencida ou sem data, <?= pfMoney($r['vencida']['valor']) ?>.<?php endif; ?>
            <?php if ($dev): ?><br>Imposto de <?= pfEsc(pfNomeMes($mesAnt)) ?> a pagar neste mês: <?php $p = []; foreach ($dev as $t => $v) $p[] = $t . ' ' . pfMoney($v); echo pfEsc(implode(' · ', $p)); ?>.<?php endif; ?>
          </div>
        </section>
      </div>

      <?php
        $n = $r['notas'];
        $abas = [
            'saidas' => ['Saídas do mês', count($n['saidas'])],
            'entradas' => ['Entradas do mês', count($n['entradas'])],
            'pend' => ['Pendências', count($n['pendencias'])],
            'carteira' => ['Carteira prevista', count($r['futuro']['lista_vendas'])],
            'compras' => ['Compras previstas', count($r['futuro']['lista_compras'])],
        ];
      ?>
      <section class="panel">
        <div class="panel-header"><span class="panel-title">Notas e previsões de <?= pfEsc(pfNomeMes($mes)) ?></span></div>
        <div class="abas">
          <?php $pri = true; foreach ($abas as $k => [$rot, $qtd]): ?>
          <button type="button" class="aba<?= $pri ? ' ativa' : '' ?>" data-lista="<?= $k ?>"><?= pfEsc($rot) ?> <b><?= $qtd ?></b></button>
          <?php $pri = false; endforeach; ?>
        </div>

        <?php foreach (['saidas' => 'Cliente', 'entradas' => 'Fornecedor'] as $k => $quem):
          $lista = $n[$k];
          $tot = ['total' => 0.0] + pfZeros();
          foreach ($lista as $l) { $tot['total'] += $l['total']; foreach (PF_TRIBUTOS as $t) $tot[$t] += $l[$t]; } ?>
        <div class="lista<?= $k === 'saidas' ? ' ativa' : '' ?>" id="l-<?= $k ?>">
          <?php if (!$lista): ?><div class="vazio">Nenhuma nota no mês.</div><?php else: ?>
          <div class="table-wrap"><table>
            <thead><tr><th>Data</th><th>NF</th><?= $k === 'entradas' ? '<th>Tipo</th>' : '' ?><th><?= $quem ?></th><th class="num">Total</th><?php foreach (PF_TRIBUTOS as $t): ?><th class="num"><?= $t ?></th><?php endforeach; ?></tr></thead>
            <tbody>
            <?php foreach ($lista as $l): ?>
              <tr><td><?= pfData($l['data']) ?></td><td><?= pfEsc($l['numero']) ?></td><?= $k === 'entradas' ? '<td class="muted">' . pfEsc($l['tipo']) . '</td>' : '' ?><td><?= pfEsc($l['nome']) ?></td><td class="num"><?= pfMoney($l['total']) ?></td>
                <?php foreach (PF_TRIBUTOS as $t): ?><td class="num"><?= $l[$t] ? pfMoney($l[$t]) : '<span class="muted">—</span>' ?></td><?php endforeach; ?></tr>
            <?php endforeach; ?>
            </tbody>
            <tfoot><tr><td colspan="<?= $k === 'entradas' ? 4 : 3 ?>">Total</td><td class="num"><?= pfMoney($tot['total']) ?></td><?php foreach (PF_TRIBUTOS as $t): ?><td class="num"><?= pfMoney($tot[$t]) ?></td><?php endforeach; ?></tr></tfoot>
          </table></div>
          <?php endif; ?>
        </div>
        <?php endforeach; ?>

        <div class="lista" id="l-pend">
          <div class="lista-nota">Notas que ainda não contam na apuração: saídas sem autorização da SEFAZ, entradas em digitação e NF-e emitidas contra a empresa que não foram lançadas em Compras.
            <?php if ($n['ultima_destinada'] && $n['ultima_destinada'] < $mes . '-01'): ?><br><span class="pill p-aviso">Atenção</span> O Yzidro não recebe NF-e destinadas da SEFAZ desde <?= date('d/m/Y', strtotime($n['ultima_destinada'])) ?>; notas de fornecedor não lançadas não aparecem aqui. Verifique a manifestação/download de NF-e no Yzidro.<?php endif; ?>
          </div>
          <?php if (!$n['pendencias']): ?><div class="vazio">Nenhuma pendência no mês.</div><?php else: ?>
          <div class="table-wrap"><table>
            <thead><tr><th>Tipo</th><th>Data</th><th>NF</th><th>Cliente / fornecedor</th><th class="num">Total</th><th>Situação</th></tr></thead>
            <tbody>
            <?php foreach ($n['pendencias'] as $p): ?>
              <tr><td><span class="pill p-aviso"><?= pfEsc($p['tipo']) ?></span></td><td><?= pfData($p['data']) ?></td><td><?= pfEsc($p['numero']) ?></td><td><?= pfEsc($p['nome']) ?></td><td class="num"><?= pfMoney($p['valor']) ?></td><td class="muted"><?= pfEsc($p['detalhe']) ?></td></tr>
            <?php endforeach; ?>
            </tbody>
          </table></div>
          <?php endif; ?>
        </div>

        <div class="lista" id="l-carteira">
          <div class="lista-nota">Pedidos de venda ainda não finalizados com saída prevista (data de faturamento no Yzidro) até o fim do mês. É a base do débito estimado.</div>
          <?php if (!$r['futuro']['lista_vendas']): ?><div class="vazio">Nenhum pedido em carteira para o restante do mês.</div><?php else: ?>
          <div class="table-wrap"><table>
            <thead><tr><th>Saída prevista</th><th>Pedido</th><th>Cliente</th><th class="num">Valor</th><?php foreach (PF_TRIBUTOS as $t): ?><th class="num"><?= $t ?> est.</th><?php endforeach; ?></tr></thead>
            <tbody>
            <?php foreach ($r['futuro']['lista_vendas'] as $v): ?>
              <tr><td><?= $v['saida'] ? pfData($v['saida']) : '<span class="muted">sem data</span>' ?><?= $v['saida'] !== $v['dia'] ? ' <span class="pill p-cinza">entra ' . pfData($v['dia']) . '</span>' : '' ?></td><td><?= $v['pedido'] ?></td><td><?= pfEsc($v['cliente']) ?></td><td class="num"><?= pfMoney($v['valor']) ?></td>
                <?php foreach (PF_TRIBUTOS as $t): ?><td class="num muted"><?= pfMoney($v['valor'] * $r['taxas']['debito'][$t]) ?></td><?php endforeach; ?></tr>
            <?php endforeach; ?>
            </tbody>
          </table></div>
          <?php endif; ?>
        </div>

        <div class="lista" id="l-compras">
          <div class="lista-nota">Pedidos de compra em aberto com entrega prevista até o fim do mês, pelo valor do que falta entregar. É a base do crédito estimado. Pedido atrasado fica fora.</div>
          <?php if (!$r['futuro']['lista_compras']): ?><div class="vazio">Nenhuma compra prevista para o restante do mês.</div><?php else: ?>
          <div class="table-wrap"><table>
            <thead><tr><th>Entrega</th><th>Pedido</th><th>Fornecedor</th><th class="num">A receber</th><?php foreach (PF_TRIBUTOS as $t): ?><th class="num"><?= $t ?> est.</th><?php endforeach; ?></tr></thead>
            <tbody>
            <?php foreach ($r['futuro']['lista_compras'] as $c): ?>
              <tr><td><?= pfData($c['entrega']) ?></td><td><?= $c['pedido'] ?><?= $c['numero'] !== '' && $c['numero'] !== (string) $c['pedido'] ? ' <span class="muted">nº ' . pfEsc($c['numero']) . '</span>' : '' ?></td><td><?= pfEsc($c['fornecedor']) ?></td><td class="num"><?= pfMoney($c['valor']) ?></td>
                <?php foreach (PF_TRIBUTOS as $t): ?><td class="num muted"><?= pfMoney($c['valor'] * $r['taxas']['credito'][$t]) ?></td><?php endforeach; ?></tr>
            <?php endforeach; ?>
            </tbody>
          </table></div>
          <?php endif; ?>
        </div>
      </section>
      <?php endif; ?>
    </div>
  </div>
</div>
<script>
document.querySelectorAll('.aba').forEach(function (a) {
  a.addEventListener('click', function () {
    document.querySelectorAll('.aba').forEach(function (x) { x.classList.toggle('ativa', x === a); });
    document.querySelectorAll('.lista').forEach(function (l) { l.classList.toggle('ativa', l.id === 'l-' + a.getAttribute('data-lista')); });
  });
});
</script>
</body>
</html>
