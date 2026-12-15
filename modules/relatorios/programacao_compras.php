<?php
declare(strict_types=1);
require_once $_SERVER['DOCUMENT_ROOT'] . '/config/config.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/modules/login/auth.php';

// ══════════════════════════════════════════════════════════════════════════════
//  DOMBAG — Programação de Compras (só administradores)
//  Estoque de matéria-prima projetado dia a dia: mostra a ruptura antes de a
//  compra chegar, que o Estoque Futuro não mostra. Regras: shared/programacao_compras.php
// ══════════════════════════════════════════════════════════════════════════════

$st = dbPDO()->prepare('SELECT USU_ADMIN FROM USUARIOS WHERE USU_CODIGO = :c');
$st->execute([':c' => usuCodigo()]);
if (empty($st->fetchColumn())) {
    http_response_code(403);
    include $_SERVER['DOCUMENT_ROOT'] . '/shared/403.php';
    exit;
}

require_once $_SERVER['DOCUMENT_ROOT'] . '/shared/programacao_compras.php';

$horizonte = (int) ($_GET['dias'] ?? 30);
if (!in_array($horizonte, [15, 30, 60, 90], true)) $horizonte = 30;
$hoje = date('Y-m-d');

$erro = '';
$r = null;
try {
    $pg = dbPG();
    if (!$pg) throw new RuntimeException('Sem conexão com o Yzidro.');
    $r = pcProgramacao($pg, $hoje, $horizonte);
} catch (Throwable $e) {
    $erro = $e->getMessage();
}

function pcEsc($v): string { return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); }

$materiais = $r['materiais'] ?? [];
$comRuptura = array_values(array_filter($materiais, fn ($m) => $m['ruptura'] !== null));
$semCompra = count(array_filter($comRuptura, fn ($m) => $m['proxima_compra'] === null));
$atrasadas = 0;
foreach ($materiais as $m) foreach ($m['compras'] as $c) if ($c['situacao'] !== 'prevista') $atrasadas++;
$validar = count(array_filter($materiais, fn ($m) => $m['conferencia'] !== 'Quantidades compatíveis'));
$primeira = $comRuptura[0]['ruptura'] ?? null;
?>
<!DOCTYPE html>
<html lang="pt-br" data-theme="<?= htmlspecialchars(dombagTema()) ?>">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Programação de Compras | DOMBAG</title>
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
.acoes{display:flex;gap:10px;align-items:center;}
.acoes select{height:34px;padding:0 10px;font-size:12.5px;font-family:inherit;background:var(--card-bg);border:1px solid var(--border);border-radius:7px;color:var(--text-primary);}
.btn-primary{background:var(--blue-accent);color:#fff;border:none;padding:8px 16px;border-radius:7px;font-size:13px;font-weight:600;font-family:inherit;cursor:pointer;}
.btn-primary:hover{background:var(--blue-accent-hover);}
.content{flex:1;overflow:hidden;padding:20px 24px;display:flex;flex-direction:column;gap:16px;min-height:0;}
.alert-err{background:rgba(239,68,68,.1);border:1px solid rgba(239,68,68,.25);color:var(--red);border-radius:8px;padding:10px 16px;font-size:12.5px;}
.aviso{background:rgba(245,158,11,.08);border:1px solid rgba(245,158,11,.25);border-radius:8px;padding:9px 14px;font-size:12px;color:var(--text-muted);}
.kpi-row{display:grid;grid-template-columns:repeat(4,1fr);gap:12px;flex-shrink:0;}
.kpi{background:var(--card-bg);border:1px solid var(--border);border-radius:var(--radius);padding:13px 16px;}
.kpi-lbl{font-size:11px;color:var(--text-muted);font-weight:500;margin-bottom:6px;}
.kpi-val{font-size:20px;font-weight:700;letter-spacing:-.5px;}
.kpi-sub{font-size:11px;color:var(--text-muted);margin-top:2px;}
.grade{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1.1fr);gap:16px;flex:1;min-height:0;}
.panel{background:var(--card-bg);border:1px solid var(--border);border-radius:var(--radius);overflow:hidden;display:flex;flex-direction:column;min-height:0;}
.panel-header{padding:12px 16px;border-bottom:1px solid var(--border);display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap;flex-shrink:0;}
.panel-title{font-size:13px;font-weight:600;}
.filtros{display:flex;gap:10px;align-items:center;font-size:12px;color:var(--text-muted);}
.filtros input[type=text]{height:30px;padding:0 10px;font-size:12.5px;font-family:inherit;background:var(--blue-deep);border:1px solid var(--border);border-radius:7px;color:var(--text-primary);min-width:180px;}
.table-wrap{overflow:auto;flex:1;min-height:0;}
table{width:100%;border-collapse:collapse;}
th{padding:8px 12px;text-align:left;font-size:10px;font-weight:700;color:var(--text-muted);letter-spacing:.07em;text-transform:uppercase;border-bottom:1px solid var(--border);background:var(--tooltip-bg);white-space:nowrap;position:sticky;top:0;z-index:1;}
td{padding:8px 12px;font-size:12.5px;border-bottom:1px solid var(--border);}
tr:last-child td{border-bottom:none;}
#tblMat tbody tr{cursor:pointer;}
#tblMat tbody tr:hover td{background:var(--card-hover);}
#tblMat tbody tr.sel td{background:rgba(12,183,242,.10);}
.num{text-align:right;white-space:nowrap;}
.muted{color:var(--text-muted);font-size:11.5px;}
.pill{display:inline-flex;align-items:center;padding:2px 9px;border-radius:999px;font-size:11px;font-weight:600;white-space:nowrap;}
.p-red{background:rgba(239,68,68,.12);color:var(--red);}
.p-green{background:rgba(34,197,94,.12);color:#22c55e;}
.p-amber{background:rgba(245,158,11,.14);color:var(--amber);}
.p-gray{background:rgba(148,163,184,.14);color:var(--text-muted);}
.neg{color:var(--red);font-weight:600;}
.detalhe{overflow:auto;padding:16px 18px;display:flex;flex-direction:column;gap:14px;}
.det-titulo{font-size:16px;font-weight:600;}
.grafico{border:1px solid var(--border);border-radius:12px;padding:14px 14px 10px;}
.grafico h3{font-size:14px;font-weight:600;}
.grafico .sub{font-size:11.5px;color:var(--text-muted);margin-top:2px;}
.grafico svg{width:100%;height:260px;display:block;margin-top:8px;}
.legenda{display:flex;gap:16px;justify-content:center;font-size:11.5px;color:var(--text-muted);margin-top:4px;}
.legenda i{display:inline-block;width:9px;height:9px;border-radius:50%;margin-right:5px;vertical-align:middle;}
.rodape{display:flex;justify-content:space-between;align-items:center;margin-top:10px;font-size:11.5px;color:var(--text-muted);gap:8px;flex-wrap:wrap;}
.resumo{display:grid;grid-template-columns:repeat(4,1fr);gap:10px;}
.resumo div{border:1px solid var(--border);border-radius:9px;padding:9px 11px;}
.resumo b{display:block;font-size:14px;margin-top:3px;}
.resumo span{font-size:11px;color:var(--text-muted);}
.sub-tab{font-size:12.5px;font-weight:600;margin-bottom:6px;}
.vazio{padding:28px;text-align:center;color:var(--text-muted);font-size:13px;}
.tip{position:fixed;pointer-events:none;background:var(--tooltip-bg);border:1px solid var(--border);border-radius:8px;padding:7px 10px;font-size:11.5px;display:none;z-index:50;white-space:nowrap;}
@media(max-width:1200px){.grade{grid-template-columns:1fr;}.content{overflow:auto;}.panel{min-height:420px;}}
@media(max-width:800px){.kpi-row,.resumo{grid-template-columns:1fr 1fr;}.content{padding:14px;}}
</style>
</head>
<body>
<div class="app-wrapper">
  <?php include $_SERVER['DOCUMENT_ROOT'] . '/shared/sidebar.php'; ?>
  <div class="main">
    <header class="topbar">
      <div class="page-title">
        <h1>Programação de Compras</h1>
        <p>Estoque de matéria-prima dia a dia: consumo das OPs abertas × entrega das compras · Yzidro</p>
      </div>
      <form class="acoes" method="get">
        <select name="dias" onchange="this.form.submit()" aria-label="Período">
          <?php foreach ([15, 30, 60, 90] as $h): ?>
          <option value="<?= $h ?>" <?= $h === $horizonte ? 'selected' : '' ?>>Próximos <?= $h ?> dias</option>
          <?php endforeach; ?>
        </select>
        <button class="btn-primary" type="submit">Atualizar</button>
      </form>
    </header>

    <div class="content">
      <?php if ($erro !== ''): ?>
      <div class="alert-err"><?= pcEsc($erro) ?></div>
      <?php else: ?>

      <div class="kpi-row">
        <div class="kpi"><div class="kpi-lbl">Materiais com ruptura</div><div class="kpi-val" style="color:var(--red)"><?= count($comRuptura) ?></div><div class="kpi-sub">de <?= count($materiais) ?> com consumo ou compra</div></div>
        <div class="kpi"><div class="kpi-lbl">Primeira ruptura</div><div class="kpi-val"><?= $primeira ? date('d/m', strtotime($primeira)) : '—' ?></div><div class="kpi-sub"><?= $primeira === $hoje ? 'hoje: o estoque já não cobre as OPs' : 'nos próximos ' . $horizonte . ' dias' ?></div></div>
        <div class="kpi"><div class="kpi-lbl">Ruptura sem compra</div><div class="kpi-val" style="color:var(--amber)"><?= $semCompra ?></div><div class="kpi-sub">nenhuma entrega prevista depois da ruptura</div></div>
        <div class="kpi"><div class="kpi-lbl">Compras atrasadas</div><div class="kpi-val"><?= $atrasadas ?></div><div class="kpi-sub">vencidas ou sem previsão: ficam fora do gráfico</div></div>
      </div>

      <div class="aviso">Consumo 3 dias antes da saída prevista do pedido no Yzidro (saída vencida ou sem data: hoje). A reserva é a demanda total, distribuída pelas OPs. No mesmo dia, o consumo vem antes da compra.<?php if ($validar > 0): ?> <b><?= $validar ?> material(is)</b> pedem validar o consumo antes de comprar (reserva diferente das OPs ou OP sem data).<?php endif; ?></div>

      <div class="grade">
        <section class="panel">
          <div class="panel-header">
            <span class="panel-title">Materiais</span>
            <div class="filtros">
              <input type="text" id="fBusca" placeholder="Buscar material…">
              <label><input type="checkbox" id="fRuptura" checked> Só com ruptura</label>
            </div>
          </div>
          <div class="table-wrap">
            <table id="tblMat">
              <thead><tr><th>Material</th><th class="num">Estoque</th><th>Ruptura</th><th class="num">Maior falta</th><th>Ação recomendada</th></tr></thead>
              <tbody></tbody>
            </table>
          </div>
        </section>

        <section class="panel">
          <div class="detalhe" id="detalhe"><div class="vazio">Escolha um material na lista.</div></div>
        </section>
      </div>
      <?php endif; ?>
    </div>
  </div>
</div>
<div class="tip" id="tip"></div>

<script>
var PC = <?= json_encode(['hoje' => $hoje, 'dias' => $r['dias'] ?? [], 'materiais' => $materiais], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;

function fmtQ(v) {
  var a = Math.abs(v), d = a >= 100 ? 0 : (a >= 10 ? 1 : 2);
  return v.toLocaleString('pt-BR', { minimumFractionDigits: 0, maximumFractionDigits: d });
}
function fmtCurto(v) {
  var a = Math.abs(v);
  if (a >= 1e6) return (v / 1e6).toLocaleString('pt-BR', { maximumFractionDigits: 1 }) + ' mi';
  if (a >= 1e3) return (v / 1e3).toLocaleString('pt-BR', { maximumFractionDigits: 1 }) + ' mil';
  return fmtQ(v);
}
function acaoCor(a) {
  if (a === 'Acompanhar') return 'p-green';
  if (a === 'Comprar e verificar prazo' || a === 'Cobrar fornecedor e reavaliar') return 'p-red';
  if (a === 'Validar consumo antes de comprar') return 'p-gray';
  return 'p-amber';
}
function dm(s) { return s ? s.slice(8, 10) + '/' + s.slice(5, 7) : '—'; }
function esc(s) { var d = document.createElement('div'); d.textContent = s == null ? '' : String(s); return d.innerHTML; }

var tbody = document.querySelector('#tblMat tbody');
var fBusca = document.getElementById('fBusca');
var fRuptura = document.getElementById('fRuptura');
var selecionado = null;

function desenharLista() {
  if (!tbody) return;
  var q = fBusca.value.trim().toLowerCase(), so = fRuptura.checked, html = '', n = 0;
  PC.materiais.forEach(function (m, i) {
    if (so && !m.ruptura) return;
    if (q && (m.produto + ' ' + m.codigo).toLowerCase().indexOf(q) < 0) return;
    n++;
    html += '<tr data-i="' + i + '"' + (selecionado === i ? ' class="sel"' : '') + '>' +
      '<td>' + esc(m.produto) + '<div class="muted">' + m.codigo + ' · ' + esc(m.unidade) + '</div></td>' +
      '<td class="num' + (m.estoque < 0 ? ' neg' : '') + '">' + fmtQ(m.estoque) + '</td>' +
      '<td>' + (m.ruptura ? '<span class="pill p-red">' + (m.ruptura === PC.hoje ? 'Hoje' : dm(m.ruptura)) + '</span>' : '<span class="pill p-green">Sem ruptura</span>') + '</td>' +
      '<td class="num">' + (m.comprar > 0 ? '<span class="neg">' + fmtQ(m.comprar) + '</span>' : '—') + '</td>' +
      '<td><span class="pill ' + acaoCor(m.acao) + '" style="white-space:normal">' + esc(m.acao) + '</span></td></tr>';
  });
  tbody.innerHTML = html || '<tr><td colspan="5" class="vazio">Nenhum material.</td></tr>';
}

function grafico(m) {
  var W = 640, H = 260, L = 64, R = 14, T = 14, B = 30;
  var s = m.serie, n = s.length;
  var vals = s.concat([0, m.estoque]);
  var max = Math.max.apply(null, vals), min = Math.min.apply(null, vals);
  if (max === min) { max += 1; min -= 1; }
  var pad = (max - min) * 0.08; max += pad; min -= pad;
  var x = function (i) { return L + (n <= 1 ? 0 : i * (W - L - R) / (n - 1)); };
  var y = function (v) { return T + (max - v) * (H - T - B) / (max - min); };
  var g = '';
  for (var k = 0; k <= 4; k++) {
    var v = max - k * (max - min) / 4;
    g += '<line x1="' + L + '" x2="' + (W - R) + '" y1="' + y(v) + '" y2="' + y(v) + '" stroke="currentColor" stroke-opacity=".12" stroke-dasharray="3 4"/>';
    g += '<text x="' + (L - 8) + '" y="' + (y(v) + 4) + '" text-anchor="end" font-size="11" fill="currentColor" fill-opacity=".6">' + fmtCurto(v) + '</text>';
  }
  var passo = Math.max(1, Math.ceil(n / 8));
  for (var j = 0; j < n; j += passo) {
    g += '<text x="' + x(j) + '" y="' + (H - 8) + '" text-anchor="middle" font-size="11" fill="currentColor" fill-opacity=".6">' + dm(PC.dias[j]) + '</text>';
  }
  // Limite de ruptura
  g += '<line x1="' + L + '" x2="' + (W - R) + '" y1="' + y(0) + '" y2="' + y(0) + '" stroke="#22c55e" stroke-width="2"/>';
  g += '<text x="' + (L - 8) + '" y="' + (y(0) + 4) + '" text-anchor="end" font-size="11" font-weight="600" fill="#22c55e">0</text>';
  // Trechos abaixo de zero
  var area = '';
  for (var i = 0; i < n; i++) if (s[i] < 0) area += '<rect x="' + (x(i) - (W - L - R) / Math.max(1, n - 1) / 2) + '" y="' + y(0) + '" width="' + ((W - L - R) / Math.max(1, n - 1)) + '" height="' + (y(Math.min(0, s[i])) - y(0)) + '" fill="#ef4444" fill-opacity=".08"/>';
  var pts = s.map(function (v, i) { return x(i) + ',' + y(v); }).join(' ');
  g = area + g + '<polyline points="' + pts + '" fill="none" stroke="#3b82f6" stroke-width="2.2" stroke-linejoin="round"/>';
  s.forEach(function (v, i) {
    var entrada = m.entrada_dia[i] > 0;
    g += '<circle cx="' + x(i) + '" cy="' + y(v) + '" r="' + (entrada ? 4.5 : (n > 40 ? 1.8 : 3)) + '" fill="' + (entrada ? '#22c55e' : '#3b82f6') + '"' + (entrada ? ' stroke="#fff" stroke-width="1.5"' : '') + '/>';
  });
  // Faixas invisíveis para o tooltip
  for (var t = 0; t < n; t++) {
    var w = (W - L - R) / Math.max(1, n - 1);
    g += '<rect class="hit" data-i="' + t + '" x="' + (x(t) - w / 2) + '" y="' + T + '" width="' + w + '" height="' + (H - T - B) + '" fill="transparent"/>';
  }
  return '<svg viewBox="0 0 ' + W + ' ' + H + '" preserveAspectRatio="none" role="img" aria-label="Estoque projetado de ' + esc(m.produto) + '">' + g + '</svg>';
}

function detalhe(i) {
  selecionado = i;
  var m = PC.materiais[i], el = document.getElementById('detalhe');
  var ops = m.ops.slice().sort(function (a, b) { return b.qtd - a.qtd; });
  var h = '<div><div class="det-titulo">' + esc(m.produto) + '</div><div class="muted">Código ' + m.codigo + ' · unidade ' + esc(m.unidade) + '</div></div>';
  h += '<div class="grafico"><h3>Projeção de estoque</h3><div class="sub">Saldo no fim de cada dia, em ' + esc(m.unidade) + '</div>' + grafico(m) +
       '<div class="legenda"><span><i style="background:#3b82f6"></i>Estoque projetado</span><span><i style="background:#22c55e"></i>Limite de ruptura / entrega de compra</span></div>' +
       '<div class="rodape"><span>' + (m.ruptura ? '<span class="pill p-red">Ruptura em ' + dm(m.ruptura) + '</span>' : '<span class="pill p-green">Sem ruptura no período</span>') + '</span>' +
       '<span>' + (m.proxima_compra ? 'Compra prevista para ' + dm(m.proxima_compra) + (m.volta ? '' : ' · não cobre a falta') : (m.ruptura ? 'Nenhuma compra prevista depois da ruptura' : '')) + '</span></div></div>';
  h += '<div class="resumo">' +
       '<div><span>Estoque hoje</span><b>' + fmtQ(m.estoque) + '</b></div>' +
       '<div><span>Consumo das OPs</span><b>' + fmtQ(m.consumo_total) + '</b></div>' +
       '<div><span>Compras no período</span><b>' + fmtQ(m.entrada_total) + '</b></div>' +
       '<div><span>' + (m.comprar > 0 ? 'Maior falta (ruptura ' + dm(m.ruptura) + ')' : 'Menor saldo') + '</span><b' + (m.comprar > 0 ? ' class="neg"' : '') + '>' + fmtQ(m.comprar > 0 ? m.comprar : m.minimo) + '</b></div></div>';
  h += '<div class="resumo">' +
       '<div><span>Reserva</span><b>' + fmtQ(m.reserva) + '</b></div>' +
       '<div><span>Previsto nas OPs</span><b>' + fmtQ(m.qtd_op) + '</b></div>' +
       '<div><span>Estoque futuro (Yzidro)</span><b' + (m.estoque_futuro < 0 ? ' class="neg"' : '') + '>' + fmtQ(m.estoque_futuro) + '</b></div>' +
       '<div><span>Necessidade líquida</span><b' + (m.necessidade > 0 ? ' class="neg"' : '') + '>' + fmtQ(m.necessidade) + '</b></div></div>';
  h += '<div class="aviso"><b>' + esc(m.acao) + '</b> · Conferência dos dados: ' + esc(m.conferencia) +
       (m.reserva_sem_op > 0 ? ' · ' + fmtQ(m.reserva_sem_op) + ' da reserva sem OP identificada, consumidos hoje' : '') +
       (m.qtd_op_sem_data > 0 ? ' · ' + fmtQ(m.qtd_op_sem_data) + ' em OPs sem data de saída, consumidos hoje' : '') +
       (m.qtd_atrasada > 0 ? ' · ' + fmtQ(m.qtd_atrasada) + ' em compras atrasadas' : '') +
       (m.qtd_sem_previsao > 0 ? ' · ' + fmtQ(m.qtd_sem_previsao) + ' em compras sem previsão' : '') + '</div>';
  if (m.compra_sem_unidade > 0) h += '<div class="aviso">' + m.compra_sem_unidade + ' item(ns) de compra em unidade que não converte para ' + esc(m.unidade) + ' ficaram fora.</div>';

  h += '<div><div class="sub-tab">Compras em aberto</div>';
  if (m.compras.length) {
    h += '<table><thead><tr><th>Pedido</th><th>Fornecedor</th><th>Entrega</th><th class="num">Quantidade</th></tr></thead><tbody>';
    m.compras.forEach(function (c) {
      h += '<tr><td>' + c.pedido + (c.numero ? '<div class="muted">nº ' + esc(c.numero) + '</div>' : '') + '</td><td>' + esc(c.fornecedor) + '<div class="muted">emitido ' + dm(c.emissao) + '</div></td>' +
           '<td>' + (c.entrega ? dm(c.entrega) : '<span class="pill p-gray">Sem previsão · fora do gráfico</span>') + (c.situacao === 'atrasada' ? ' <span class="pill p-amber">Atrasada · fora do gráfico</span>' : '') + (c.situacao === 'prevista' && !c.no_horizonte ? ' <span class="muted">depois do período</span>' : '') + '</td>' +
           '<td class="num">' + fmtQ(c.qtd) + '</td></tr>';
    });
    h += '</tbody></table>';
  } else h += '<div class="muted">Nenhum pedido de compra em aberto.</div>';
  h += '</div><div><div class="sub-tab">OPs que consomem (' + ops.length + ')</div>';
  if (ops.length) {
    h += '<table><thead><tr><th>OP</th><th>Pedido · cliente</th><th>Saída · consumo</th><th class="num">Previsto</th></tr></thead><tbody>';
    ops.forEach(function (o) {
      h += '<tr><td>' + o.op + '</td><td>' + esc(o.pedido || '—') + '<div class="muted">' + esc(o.cliente) + '</div></td><td>' + (o.saida ? dm(o.saida) + ' · consome ' + dm(o.dia) : '<span class="pill p-gray">Sem data · hoje</span>') + '</td><td class="num">' + fmtQ(o.qtd) + '</td></tr>';
    });
    h += '</tbody></table>';
  } else h += '<div class="muted">Nenhuma OP aberta consome este material.</div>';
  h += '</div>';
  el.innerHTML = h;
  el.scrollTop = 0;
  desenharLista();

  var tip = document.getElementById('tip');
  el.querySelectorAll('svg .hit').forEach(function (r) {
    r.addEventListener('mousemove', function (ev) {
      var k = +r.dataset.i;
      tip.innerHTML = '<b>' + dm(PC.dias[k]) + '</b><br>Saldo: ' + fmtQ(m.serie[k]) + ' ' + esc(m.unidade) +
        (m.consumo_dia[k] ? '<br>Consumo: −' + fmtQ(m.consumo_dia[k]) : '') + (m.entrada_dia[k] ? '<br>Compra: +' + fmtQ(m.entrada_dia[k]) : '');
      tip.style.display = 'block';
      tip.style.left = (ev.clientX + 14) + 'px';
      tip.style.top = (ev.clientY + 14) + 'px';
    });
    r.addEventListener('mouseleave', function () { tip.style.display = 'none'; });
  });
}

if (tbody) {
  tbody.addEventListener('click', function (ev) {
    var tr = ev.target.closest('tr[data-i]');
    if (tr) detalhe(+tr.dataset.i);
  });
  fBusca.addEventListener('input', desenharLista);
  fRuptura.addEventListener('change', desenharLista);
  desenharLista();
  var primeiro = tbody.querySelector('tr[data-i]');
  if (primeiro) detalhe(+primeiro.dataset.i);
}
</script>
</body>
</html>
