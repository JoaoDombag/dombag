<?php
declare(strict_types=1);
require_once $_SERVER['DOCUMENT_ROOT'] . '/config/config.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/modules/login/auth.php';

// ══════════════════════════════════════════════════════════════════════════════
//  DOMBAG — Fluxo de Caixa (só administradores)
//  Saldo dos bancos + receber − pagar, dia a dia, com dias críticos e saldo mínimo.
//  Regras e consultas: shared/fluxo_caixa.php. Só leitura do Yzidro.
// ══════════════════════════════════════════════════════════════════════════════

$st = dbPDO()->prepare('SELECT USU_ADMIN FROM USUARIOS WHERE USU_CODIGO = :c');
$st->execute([':c' => usuCodigo()]);
if (empty($st->fetchColumn())) {
    http_response_code(403);
    include $_SERVER['DOCUMENT_ROOT'] . '/shared/403.php';
    exit;
}

require_once $_SERVER['DOCUMENT_ROOT'] . '/shared/fluxo_caixa.php';

$periodo = (int) ($_GET['dias'] ?? 30);
if (!in_array($periodo, [15, 30, 60, 90], true)) $periodo = 30;
$minimo = (float) str_replace(['.', ','], ['', '.'], (string) ($_GET['minimo'] ?? '0'));

// Opções: o que é certo entra sempre; vencidos e provisionados o usuário escolhe
$opcionais = [
    'prov_compra'  => ['Provisionado de pedido de compra', true],
    'prov_outros'  => ['Outros provisionados', true],
    'pagar_venc'   => ['A pagar vencido (entra hoje)', true],
    'receber_venc' => ['A receber vencido (entra hoje)', false],
];
$enviado = isset($_GET['f']);
$incluir = ['receber' => true, 'cheque' => true, 'pagar' => true, 'agendado' => true];
foreach ($opcionais as $tipo => [, $padrao]) {
    $incluir[$tipo] = $enviado ? in_array($tipo, (array) ($_GET['inc'] ?? []), true) : $padrao;
}

$hoje = date('Y-m-d');
$dias = [];
for ($i = 0; $i < $periodo; $i++) $dias[] = date('Y-m-d', strtotime($hoje . " +{$i} days"));

$erro = '';
$dados = null;
$proj = null;
try {
    $pg = dbPG();
    if (!$pg) throw new RuntimeException('Sem conexão com o Yzidro.');
    $dados = fcxDados($pg, $hoje, end($dias));
    $saldoInicial = round(array_sum(array_column($dados['contas'], 'saldo')), 2);
    $proj = fcxProjetar($saldoInicial, $dados['eventos'], $dias, $incluir, $minimo);
} catch (Throwable $e) {
    $erro = $e->getMessage();
}

function fxEsc($v): string { return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); }
function fxMoney(float $v): string { return ($v < 0 ? '−' : '') . 'R$ ' . number_format(abs($v), 2, ',', '.'); }
function fxData(string $d): string { return date('d/m', strtotime($d)); }
function fxSemana(string $d): string { return ['dom', 'seg', 'ter', 'qua', 'qui', 'sex', 'sáb'][(int) date('w', strtotime($d))]; }

$foraTotal = [];
if ($dados) {
    foreach ($dados['eventos'] as $e) {
        if (empty($incluir[$e['tipo']])) $foraTotal[$e['tipo']] = ($foraTotal[$e['tipo']] ?? 0) + $e['valor'];
    }
}
?>
<!DOCTYPE html>
<html lang="pt-br" data-theme="<?= htmlspecialchars(dombagTema()) ?>">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Fluxo de Caixa | DOMBAG</title>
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
.alert-err{background:rgba(239,68,68,.1);border:1px solid rgba(239,68,68,.25);color:var(--red);border-radius:8px;padding:10px 16px;font-size:12.5px;}
.opcoes{display:flex;flex-wrap:wrap;gap:10px 18px;align-items:center;background:var(--card-bg);border:1px solid var(--border);border-radius:var(--radius);padding:12px 16px;font-size:12.5px;flex-shrink:0;}
.opcoes label{display:inline-flex;align-items:center;gap:6px;cursor:pointer;}
.opcoes select,.opcoes input[type=text]{height:32px;padding:0 10px;font-size:12.5px;font-family:inherit;background:var(--blue-deep);border:1px solid var(--border);border-radius:7px;color:var(--text-primary);}
.opcoes input[type=text]{width:130px;text-align:right;}
.btn-primary{background:var(--blue-accent);color:#fff;border:none;padding:8px 16px;border-radius:7px;font-size:13px;font-weight:600;font-family:inherit;cursor:pointer;margin-left:auto;}
.btn-primary:hover{background:var(--blue-accent-hover);}
.kpi-row{display:grid;grid-template-columns:repeat(6,1fr);gap:12px;flex-shrink:0;}
.kpi{background:var(--card-bg);border:1px solid var(--border);border-radius:var(--radius);padding:13px 16px;}
.kpi-lbl{font-size:11px;color:var(--text-muted);font-weight:500;margin-bottom:6px;}
.kpi-val{font-size:18px;font-weight:700;letter-spacing:-.4px;white-space:nowrap;}
.kpi-sub{font-size:11px;color:var(--text-muted);margin-top:2px;}
.pos{color:#22c55e;} .neg{color:var(--red);}
.panel{background:var(--card-bg);border:1px solid var(--border);border-radius:var(--radius);overflow:hidden;flex-shrink:0;}
.panel-header{padding:12px 16px;border-bottom:1px solid var(--border);display:flex;align-items:baseline;justify-content:space-between;gap:10px;flex-wrap:wrap;}
.panel-title{font-size:13.5px;font-weight:600;}
.panel-sub{font-size:11.5px;color:var(--text-muted);}
.grafico{padding:10px 14px 6px;}
.grafico svg{width:100%;height:280px;display:block;}
.legenda{display:flex;gap:16px;justify-content:center;font-size:11.5px;color:var(--text-muted);padding-bottom:10px;flex-wrap:wrap;}
.legenda i{display:inline-block;width:10px;height:10px;border-radius:2px;margin-right:5px;vertical-align:middle;}
.table-wrap{overflow:auto;max-height:520px;}
table{width:100%;border-collapse:collapse;}
th{padding:8px 12px;text-align:left;font-size:10px;font-weight:700;color:var(--text-muted);letter-spacing:.07em;text-transform:uppercase;border-bottom:1px solid var(--border);background:var(--tooltip-bg);white-space:nowrap;position:sticky;top:0;z-index:1;}
td{padding:8px 12px;font-size:12.5px;border-bottom:1px solid var(--border);}
.num{text-align:right;white-space:nowrap;}
.muted{color:var(--text-muted);font-size:11.5px;}
tr.dia{cursor:pointer;}
tr.dia:hover td{background:var(--card-hover);}
tr.dia.critico td{background:rgba(239,68,68,.06);}
tr.dia.aberto td{background:rgba(12,183,242,.08);}
tr.det td{background:var(--blue-deep);padding:0;}
.det-lista{padding:8px 16px 12px 40px;}
.det-lista table td{font-size:12px;padding:6px 10px;}
.pill{display:inline-flex;align-items:center;padding:2px 8px;border-radius:999px;font-size:10.5px;font-weight:600;white-space:nowrap;}
.p-ent{background:rgba(34,197,94,.12);color:#22c55e;}
.p-sai{background:rgba(239,68,68,.12);color:var(--red);}
.p-ag{background:rgba(12,183,242,.12);color:var(--blue-light);}
.p-prov{background:rgba(148,163,184,.14);color:var(--text-muted);}
.p-crit{background:rgba(239,68,68,.14);color:var(--red);}
.contas{display:grid;grid-template-columns:repeat(auto-fill,minmax(210px,1fr));gap:10px;padding:14px 16px;}
.conta{border:1px solid var(--border);border-radius:9px;padding:10px 12px;}
.conta b{display:block;font-size:15px;margin-top:3px;}
.tip{position:fixed;pointer-events:none;background:var(--tooltip-bg);border:1px solid var(--border);border-radius:8px;padding:7px 10px;font-size:11.5px;display:none;z-index:50;white-space:nowrap;}
@media(max-width:1300px){.kpi-row{grid-template-columns:repeat(3,1fr);}}
@media(max-width:700px){.kpi-row{grid-template-columns:1fr 1fr;}.content{padding:14px;}}
</style>
</head>
<body>
<div class="app-wrapper">
  <?php include $_SERVER['DOCUMENT_ROOT'] . '/shared/sidebar.php'; ?>
  <div class="main">
    <header class="topbar">
      <div class="page-title">
        <h1>Fluxo de Caixa</h1>
        <p>Saldo dos bancos + a receber − a pagar, dia a dia · Yzidro · somente leitura</p>
      </div>
    </header>

    <div class="content">
      <form class="opcoes" method="get">
        <input type="hidden" name="f" value="1">
        <select name="dias" aria-label="Período">
          <?php foreach ([15, 30, 60, 90] as $p): ?>
          <option value="<?= $p ?>" <?= $p === $periodo ? 'selected' : '' ?>>Próximos <?= $p ?> dias</option>
          <?php endforeach; ?>
        </select>
        <?php foreach ($opcionais as $tipo => [$rotulo]): ?>
        <label><input type="checkbox" name="inc[]" value="<?= $tipo ?>" <?= $incluir[$tipo] ? 'checked' : '' ?>> <?= fxEsc($rotulo) ?></label>
        <?php endforeach; ?>
        <label>Saldo mínimo <input type="text" name="minimo" inputmode="decimal" value="<?= fxEsc(number_format($minimo, 2, ',', '.')) ?>"></label>
        <button class="btn-primary" type="submit">Atualizar</button>
      </form>

      <?php if ($erro !== ''): ?>
      <div class="alert-err"><?= fxEsc($erro) ?></div>
      <?php else:
        $crit = $proj['criticos']; ?>

      <div class="kpi-row">
        <div class="kpi"><div class="kpi-lbl">Saldo nos bancos hoje</div><div class="kpi-val <?= $saldoInicial < 0 ? 'neg' : '' ?>"><?= fxMoney($saldoInicial) ?></div><div class="kpi-sub"><?= count($dados['contas']) ?> contas lidas do banco</div></div>
        <div class="kpi"><div class="kpi-lbl">Entradas no período</div><div class="kpi-val pos"><?= fxMoney($proj['entradas']) ?></div><div class="kpi-sub">a receber e cheques</div></div>
        <div class="kpi"><div class="kpi-lbl">Saídas no período</div><div class="kpi-val neg"><?= fxMoney($proj['saidas']) ?></div><div class="kpi-sub">a pagar, agendado e provisionado</div></div>
        <div class="kpi"><div class="kpi-lbl">Saldo em <?= fxData(end($dias)) ?></div><div class="kpi-val <?= $proj['final'] < 0 ? 'neg' : '' ?>"><?= fxMoney($proj['final']) ?></div><div class="kpi-sub">fim do período</div></div>
        <div class="kpi"><div class="kpi-lbl">Menor saldo</div><div class="kpi-val <?= $proj['minimo'] < $minimo ? 'neg' : '' ?>"><?= fxMoney($proj['minimo']) ?></div><div class="kpi-sub">em <?= fxSemana($proj['dia_minimo']) ?> <?= fxData($proj['dia_minimo']) ?></div></div>
        <div class="kpi"><div class="kpi-lbl">Dias críticos</div><div class="kpi-val <?= $crit ? 'neg' : 'pos' ?>"><?= count($crit) ?></div><div class="kpi-sub"><?= $crit ? 'primeiro em ' . fxData($crit[0]) . ' · abaixo de ' . fxMoney($minimo) : 'nenhum abaixo de ' . fxMoney($minimo) ?></div></div>
      </div>

      <section class="panel">
        <div class="panel-header">
          <span class="panel-title">Saldo projetado</span>
          <span class="panel-sub">Barras: entradas e saídas do dia · linha: saldo no fim do dia</span>
        </div>
        <div class="grafico" id="grafico"></div>
        <div class="legenda">
          <span><i style="background:#22c55e"></i>Entradas</span>
          <span><i style="background:#ef4444"></i>Saídas</span>
          <span><i style="background:#3b82f6"></i>Saldo</span>
          <span><i style="background:#f59e0b"></i>Saldo mínimo</span>
        </div>
      </section>

      <section class="panel">
        <div class="panel-header">
          <span class="panel-title">Dia a dia</span>
          <span class="panel-sub">Clique num dia para ver os lançamentos. Vencidos incluídos entram hoje.</span>
        </div>
        <div class="table-wrap">
          <table id="tblDias">
            <thead><tr><th>Dia</th><th class="num">Entradas</th><th class="num">A pagar</th><th class="num">Agendado no banco</th><th class="num">Provisionado</th><th class="num">Saídas</th><th class="num">Saldo</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($proj['dias'] as $p):
              $t = $p['tipos'];
              $prov = ($t['prov_compra'] ?? 0) + ($t['prov_outros'] ?? 0);
              $pagar = ($t['pagar'] ?? 0) + ($t['pagar_venc'] ?? 0); ?>
              <tr class="dia<?= $p['critico'] ? ' critico' : '' ?>" data-dia="<?= $p['data'] ?>">
                <td><?= fxSemana($p['data']) ?> <?= fxData($p['data']) ?><?= $p['data'] === $hoje ? ' <span class="muted">· hoje</span>' : '' ?></td>
                <td class="num pos"><?= $p['entradas'] ? fxMoney($p['entradas']) : '—' ?></td>
                <td class="num"><?= $pagar ? fxMoney($pagar) : '—' ?></td>
                <td class="num"><?= !empty($t['agendado']) ? fxMoney($t['agendado']) : '—' ?></td>
                <td class="num"><?= $prov ? fxMoney($prov) : '—' ?></td>
                <td class="num neg"><?= $p['saidas'] ? fxMoney($p['saidas']) : '—' ?></td>
                <td class="num" style="font-weight:700;<?= $p['saldo'] < 0 ? 'color:var(--red)' : '' ?>"><?= fxMoney($p['saldo']) ?></td>
                <td><?= $p['critico'] ? '<span class="pill p-crit">Crítico</span>' : '' ?></td>
              </tr>
            <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </section>

      <?php if ($foraTotal): ?>
      <section class="panel">
        <div class="panel-header"><span class="panel-title">Fora da conta</span><span class="panel-sub">Marque nas opções acima para incluir</span></div>
        <div class="contas">
          <?php foreach ($foraTotal as $tipo => $v): ?>
          <div class="conta"><span class="muted"><?= fxEsc(FCX_TIPOS[$tipo][0]) ?></span><b><?= fxMoney($v) ?></b></div>
          <?php endforeach; ?>
        </div>
      </section>
      <?php endif; ?>

      <section class="panel">
        <div class="panel-header"><span class="panel-title">Saldo inicial por conta</span><span class="panel-sub">Lido do banco pelo Yzidro</span></div>
        <div class="contas">
          <?php foreach ($dados['contas'] as $c): ?>
          <div class="conta"><span class="muted"><?= fxEsc($c['nome']) ?></span><b class="<?= $c['saldo'] < 0 ? 'neg' : '' ?>"><?= fxMoney($c['saldo']) ?></b><span class="muted">em <?= $c['lido_em'] ? date('d/m H:i', strtotime($c['lido_em'])) : '—' ?></span></div>
          <?php endforeach; ?>
        </div>
      </section>
      <?php endif; ?>
    </div>
  </div>
</div>
<div class="tip" id="tip"></div>

<?php if ($proj): ?>
<script>
var FX = <?= json_encode([
    'dias'    => $proj['dias'],
    'minimo'  => $minimo,
    'hoje'    => $hoje,
    'incluir' => $incluir,
    'tipos'   => FCX_TIPOS,
    'eventos' => $dados['eventos'],
], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;

function money(v) { return (v < 0 ? '−' : '') + 'R$ ' + Math.abs(v).toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); }
function curto(v) {
  var a = Math.abs(v), s = v < 0 ? '−' : '';
  if (a >= 1e6) return s + (a / 1e6).toLocaleString('pt-BR', { maximumFractionDigits: 1 }) + ' mi';
  if (a >= 1e3) return s + (a / 1e3).toLocaleString('pt-BR', { maximumFractionDigits: 0 }) + ' mil';
  return s + a.toLocaleString('pt-BR', { maximumFractionDigits: 0 });
}
function dm(s) { return s.slice(8, 10) + '/' + s.slice(5, 7); }
function esc(s) { var d = document.createElement('div'); d.textContent = s == null ? '' : String(s); return d.innerHTML; }

(function grafico() {
  var D = FX.dias, n = D.length, W = 1000, H = 280, L = 70, R = 12, T = 12, B = 28;
  var vals = [0, FX.minimo];
  D.forEach(function (d) { vals.push(d.saldo, d.entradas, -d.saidas); });
  var max = Math.max.apply(null, vals), min = Math.min.apply(null, vals);
  var bruto = (max - min) / 5 || 1, mag = Math.pow(10, Math.floor(Math.log10(bruto))), r = bruto / mag;
  var step = (r <= 1 ? 1 : r <= 2 ? 2 : r <= 2.5 ? 2.5 : r <= 5 ? 5 : 10) * mag;
  max = Math.ceil(max / step) * step; min = Math.floor(min / step) * step;
  var bw = (W - L - R) / n;
  var x = function (i) { return L + bw * i + bw / 2; };
  var y = function (v) { return T + (max - v) * (H - T - B) / (max - min); };
  var g = '';
  D.forEach(function (d, i) { if (d.critico) g += '<rect x="' + (L + bw * i) + '" y="' + T + '" width="' + bw + '" height="' + (H - T - B) + '" fill="#ef4444" fill-opacity=".07"/>'; });
  for (var v = max; v >= min - step / 2; v -= step) {
    g += '<line x1="' + L + '" x2="' + (W - R) + '" y1="' + y(v) + '" y2="' + y(v) + '" stroke="currentColor" stroke-opacity=".1" stroke-dasharray="3 4"/>';
    g += '<text x="' + (L - 8) + '" y="' + (y(v) + 4) + '" text-anchor="end" font-size="11" fill="currentColor" fill-opacity=".6">' + curto(v) + '</text>';
  }
  g += '<line x1="' + L + '" x2="' + (W - R) + '" y1="' + y(0) + '" y2="' + y(0) + '" stroke="currentColor" stroke-opacity=".35"/>';
  var w = Math.max(2, Math.min(18, bw * 0.32));
  D.forEach(function (d, i) {
    if (d.entradas > 0) g += '<rect x="' + (x(i) - w - 1) + '" y="' + y(d.entradas) + '" width="' + w + '" height="' + (y(0) - y(d.entradas)) + '" fill="#22c55e" rx="1.5"/>';
    if (d.saidas > 0) g += '<rect x="' + (x(i) + 1) + '" y="' + y(0) + '" width="' + w + '" height="' + (y(-d.saidas) - y(0)) + '" fill="#ef4444" rx="1.5"/>';
  });
  if (FX.minimo !== 0) g += '<line x1="' + L + '" x2="' + (W - R) + '" y1="' + y(FX.minimo) + '" y2="' + y(FX.minimo) + '" stroke="#f59e0b" stroke-width="1.5" stroke-dasharray="6 4"/>';
  g += '<polyline points="' + D.map(function (d, i) { return x(i) + ',' + y(d.saldo); }).join(' ') + '" fill="none" stroke="#3b82f6" stroke-width="2.4" stroke-linejoin="round"/>';
  D.forEach(function (d, i) { g += '<circle cx="' + x(i) + '" cy="' + y(d.saldo) + '" r="' + (n > 40 ? 2 : 3) + '" fill="' + (d.critico ? '#ef4444' : '#3b82f6') + '"/>'; });
  var passo = Math.max(1, Math.ceil(n / 12));
  for (var j = 0; j < n; j += passo) g += '<text x="' + x(j) + '" y="' + (H - 8) + '" text-anchor="middle" font-size="11" fill="currentColor" fill-opacity=".6">' + dm(D[j].data) + '</text>';
  D.forEach(function (d, i) { g += '<rect class="hit" data-i="' + i + '" x="' + (L + bw * i) + '" y="' + T + '" width="' + bw + '" height="' + (H - T - B) + '" fill="transparent"/>'; });
  var el = document.getElementById('grafico');
  el.innerHTML = '<svg viewBox="0 0 ' + W + ' ' + H + '" preserveAspectRatio="none" role="img" aria-label="Saldo projetado">' + g + '</svg>';
  var tip = document.getElementById('tip');
  el.querySelectorAll('.hit').forEach(function (r) {
    r.addEventListener('mousemove', function (ev) {
      var d = D[+r.dataset.i];
      tip.innerHTML = '<b>' + dm(d.data) + '</b><br>Entradas: ' + money(d.entradas) + '<br>Saídas: ' + money(d.saidas) + '<br>Saldo: <b>' + money(d.saldo) + '</b>' + (d.critico ? '<br><span style="color:#ef4444">Abaixo do saldo mínimo</span>' : '');
      tip.style.display = 'block'; tip.style.left = (ev.clientX + 14) + 'px'; tip.style.top = (ev.clientY + 14) + 'px';
    });
    r.addEventListener('mouseleave', function () { tip.style.display = 'none'; });
    r.addEventListener('click', function () { abrir(D[+r.dataset.i].data, true); });
  });
})();

function abrir(dia, rolar) {
  var tr = document.querySelector('tr.dia[data-dia="' + dia + '"]');
  var prox = tr.nextElementSibling;
  if (prox && prox.classList.contains('det')) { prox.remove(); tr.classList.remove('aberto'); return; }
  var ultimo = FX.dias[FX.dias.length - 1].data;
  var evs = FX.eventos.filter(function (e) {
    if (!FX.incluir[e.tipo]) return false;
    var d = e.data < FX.hoje ? FX.hoje : e.data;
    return d === dia && d <= ultimo;
  });
  var h = '<div class="det-lista">';
  if (!evs.length) h += '<span class="muted">Nenhum lançamento neste dia.</span>';
  else {
    h += '<table><tbody>';
    evs.forEach(function (e) {
      var t = FX.tipos[e.tipo], ent = t[1] === 'entrada';
      var cls = ent ? 'p-ent' : (e.tipo === 'agendado' ? 'p-ag' : (e.tipo.indexOf('prov') === 0 ? 'p-prov' : 'p-sai'));
      h += '<tr><td><span class="pill ' + cls + '">' + esc(t[0]) + '</span></td><td>' + esc(e.nome) + '<div class="muted">' + esc(e.detalhe) + (e.data !== dia ? ' · venceu ' + dm(e.data) : '') + '</div></td>' +
           '<td class="num ' + (ent ? 'pos' : 'neg') + '">' + (ent ? '+' : '−') + money(e.valor).replace('−', '') + '</td></tr>';
    });
    h += '</tbody></table>';
  }
  h += '</div>';
  var det = document.createElement('tr');
  det.className = 'det';
  det.innerHTML = '<td colspan="8">' + h + '</td>';
  tr.after(det);
  tr.classList.add('aberto');
  if (rolar) tr.scrollIntoView({ behavior: 'smooth', block: 'center' });
}
document.querySelectorAll('tr.dia').forEach(function (tr) { tr.addEventListener('click', function () { abrir(tr.dataset.dia, false); }); });
</script>
<?php endif; ?>
</body>
</html>
