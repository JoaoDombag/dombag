<?php
declare(strict_types=1);
require_once $_SERVER['DOCUMENT_ROOT'] . '/config/config.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/modules/login/auth.php';
require_once __DIR__ . '/bi_eficiencia_dados.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/shared/filtro_atividades.php';

// ══════════════════════════════════════════════════════════════
//  DOMBAG — BI de Eficiência da Produção (OEE)
//  OEE = Disponibilidade × Desempenho × Qualidade. O índice é POR PESSOA:
//  a atividade só agrupa (média das pessoas dela) e o total é a média das
//  pessoas, com uma meta diária por pessoa para cada atividade E produto
//  (bag ou sacaria, pelo grupo do produto apontado; botão Metas; o ritmo é
//  meta ÷ jornada). Quem fez bag e sacaria aparece uma vez em cada produto. Cálculo em bi_eficiencia_dados.php. As atividades exibidas vêm da
//  caixa "Atividades" da topbar.
// ══════════════════════════════════════════════════════════════

function befEsc($v): string
{
    return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
}

function befData(string $campo, string $padrao): string
{
    $d = trim((string) ($_GET[$campo] ?? ''));
    $t = preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) ? DateTime::createFromFormat('Y-m-d', $d) : false;
    return $t && $t->format('Y-m-d') === $d ? $d : $padrao;
}

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}
$_SESSION['bef_csrf'] ??= bin2hex(random_bytes(16));

$hoje = date('Y-m-d');
$fim  = min(befData('fim', $hoje), $hoje);
$ini  = min(befData('ini', $fim), $fim);
// No máximo 92 dias por consulta
if (strtotime($fim) - strtotime($ini) > 91 * 86400) {
    $ini = date('Y-m-d', strtotime($fim . ' -91 days'));
}

$pdo = dbPDO();
$pg  = dbPG();

// ── AJAX: salvar metas por atividade ──────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'salvar_metas') {
    header('Content-Type: application/json; charset=utf-8');
    if (!hash_equals($_SESSION['bef_csrf'], (string) ($_POST['csrf'] ?? ''))) {
        http_response_code(403);
        echo json_encode(['ok' => false, 'error' => 'Sessão expirada. Recarregue a página.']);
        exit;
    }
    $metas = [];
    foreach ((array) ($_POST['metas'] ?? []) as $chave => $valor) {
        $v = str_replace(',', '.', trim((string) $valor));
        if (befLeChaveMeta((string) $chave) && ($v === '' || is_numeric($v))) {
            $metas[(string) $chave] = $v === '' ? 0.0 : min(1000000.0, max(0.0, (float) $v));
        }
    }
    $jornada = (float) str_replace(',', '.', (string) ($_POST['jornada'] ?? ''));
    try {
        if ($jornada > 0) {
            befSalvarJornada($pdo, $jornada);
        }
        befSalvarMetas($pdo, $metas);
        echo json_encode(['ok' => true, 'metas' => (object) befMetas($pdo), 'jornada' => befJornada($pdo)]);
    } catch (Throwable $e) {
        echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
    }
    exit;
}

if (($_GET['action'] ?? '') === 'dados') {
    header('Content-Type: application/json; charset=utf-8');
    if (!$pg) {
        echo json_encode(['error' => 'Não foi possível conectar ao banco de dados do ERP (PostgreSQL).']);
        exit;
    }
    try {
        echo json_encode(befPayload($pg, $pdo, $ini, $fim), JSON_UNESCAPED_UNICODE);
    } catch (Throwable $e) {
        echo json_encode(['error' => $e->getMessage()]);
    }
    exit;
}

$error = '';
$payload = null;
$sugestoes = [];
$combinacoes = [];
if (!$pg) {
    $error = 'Não foi possível conectar ao banco de dados do ERP (PostgreSQL).';
} else {
    try {
        $payload = befPayload($pg, $pdo, $ini, $fim);
        $sugestoes = befSugestoes($pg);
        $combinacoes = befCombinacoes($pg);
    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
}
$listaAtividades = filtroAtividadesLista($pg);
?>
<!DOCTYPE html>
<html lang="pt-br" data-theme="<?= befEsc(dombagTema()) ?>">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>BI de Eficiência | DOMBAG</title>
<link rel="stylesheet" href="/public/css/unified_admin.css?v=20261210">
<?php require_once $_SERVER['DOCUMENT_ROOT'] . '/shared/app_icone.php'; appHeadTags(); ?>
<style>
  :root { --ef-bom: #22c55e; --ef-atencao: #f59e0b; --ef-baixo: #ef4444; --ef-barra: #0cb7f2; }
  .content { overflow-y: auto; gap: 18px; }
  .content > * { flex-shrink: 0; }

  /* Período */
  .ef-periodo { display: inline-flex; align-items: center; gap: 6px; flex-wrap: wrap; }
  .ef-periodo select, .ef-periodo input { background: var(--card-bg); color: var(--text-primary); border: 1px solid var(--border); border-radius: 8px; padding: 6px 8px; font: inherit; font-size: 12.5px; color-scheme: dark; }
  :root[data-theme="claro"] .ef-periodo select, :root[data-theme="claro"] .ef-periodo input { color-scheme: light; }
  .ef-periodo select option { background: var(--modal-bg, #22365d); }
  .ef-datas { display: inline-flex; align-items: center; gap: 4px; font-size: 12px; color: var(--text-muted); }
  .ef-datas[hidden] { display: none; }

  /* OEE em destaque + os três fatores */
  .ef-topo { display: grid; grid-template-columns: minmax(260px, 1.15fr) repeat(3, minmax(0, 1fr)); gap: 14px; }
  .ef-oee { background: var(--card-bg); border: 1px solid var(--border); border-radius: var(--radius); padding: 18px 20px; display: flex; align-items: center; gap: 18px; }
  .ef-anel { flex: 0 0 auto; width: 112px; height: 112px; }
  .ef-anel svg { width: 100%; height: 100%; display: block; }
  .ef-oee-txt { min-width: 0; }
  .ef-oee-txt .kpi-label { display: block; margin-bottom: 6px; }
  .ef-oee-formula { font-size: 12px; color: var(--text-muted); margin-top: 8px; line-height: 1.5; }
  .ef-fator .kpi-value small { font-size: 13px; font-weight: 600; color: var(--text-muted); letter-spacing: 0; }
  .ef-fator .ef-mini { height: 6px; border-radius: 3px; background: var(--card-hover); overflow: hidden; margin: 8px 0 8px; }
  .ef-fator .ef-mini > i { display: block; height: 100%; border-radius: 3px; background: var(--ef-barra); }
  .ef-selo { display: inline-flex; align-items: center; gap: 5px; font-size: 11.5px; font-weight: 700; padding: 2px 9px; border-radius: 20px; white-space: nowrap; }
  .ef-selo::before { content: ''; width: 7px; height: 7px; border-radius: 50%; background: currentColor; }
  .ef-selo.bom { color: var(--ef-bom); background: rgba(34,197,94,.13); }
  .ef-selo.atencao { color: var(--ef-atencao); background: rgba(245,158,11,.13); }
  .ef-selo.baixo { color: var(--ef-baixo); background: rgba(239,68,68,.13); }
  .ef-selo.sem { color: var(--text-muted); background: var(--card-hover); }
  .ef-prod { display: inline-block; font-size: 10.5px; font-weight: 700; letter-spacing: .3px; text-transform: uppercase; padding: 1px 7px; border-radius: 10px; margin-left: 6px; vertical-align: 1px; border: 1px solid var(--border); color: var(--text-secondary, var(--text-muted)); }
  .ef-prod.sacaria { border-style: dashed; }
  .ef-meta-sec { font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: .4px; color: var(--text-muted); padding: 12px 0 4px; }

  .ef-aviso { display: flex; align-items: center; justify-content: space-between; gap: 12px; flex-wrap: wrap; padding: 11px 16px; border-radius: var(--radius); border: 1px solid rgba(245,158,11,.35); background: rgba(245,158,11,.08); font-size: 13px; }
  .ef-aviso[hidden] { display: none; }
  .ef-aviso b { color: var(--ef-atencao); }

  .panel-body { padding: 14px 18px 16px; }
  .ef-sub { font-size: 12px; color: var(--text-muted); font-weight: 500; }
  .ef-duas { display: grid; grid-template-columns: minmax(0, 1.9fr) minmax(0, 1fr); gap: 18px; align-items: start; }
  .ef-btn-link { font: inherit; font-size: 12px; font-weight: 600; color: var(--blue-light); background: none; border: 0; padding: 4px 0; cursor: pointer; }
  .ef-btn-link:hover { color: var(--blue-light); text-decoration: underline; }

  /* Gráfico */
  .ef-grafico { position: relative; }
  .ef-grafico svg { display: block; width: 100%; height: 240px; overflow: visible; }
  .ef-grafico .eixo text { font-size: 11px; fill: var(--text-muted); }
  .ef-grafico .grade { stroke: var(--border); stroke-width: 1; }
  .ef-grafico .ref { stroke: var(--text-muted); stroke-width: 1.5; stroke-dasharray: 5 4; }
  .ef-grafico .barra { fill: var(--ef-barra); }
  .ef-grafico .alvo { fill: transparent; }
  .ef-grafico .alvo:hover + .barra { fill: #5fd0f7; }
  .ef-tip { position: absolute; pointer-events: none; z-index: 5; background: var(--tooltip-bg, #1f3156); color: #eef2f8; border: 1px solid rgba(255,255,255,.12); border-radius: 8px; padding: 8px 10px; font-size: 12px; line-height: 1.5; white-space: nowrap; box-shadow: var(--shadow); transform: translate(-50%, -100%); }
  .ef-tip b { font-size: 13px; }
  .ef-vazio { padding: 30px 10px; text-align: center; color: var(--text-muted); font-size: 13px; }

  /* Tabelas */
  .ef-tabela { width: 100%; border-collapse: collapse; font-size: 13px; }
  .ef-tabela th { text-align: left; font-size: 11px; font-weight: 600; color: var(--text-muted); text-transform: uppercase; letter-spacing: .04em; padding: 8px 10px; border-bottom: 1px solid var(--border); white-space: nowrap; }
  .ef-tabela td { padding: 9px 10px; border-bottom: 1px solid var(--border); vertical-align: middle; }
  .ef-tabela tr:last-child td { border-bottom: 0; }
  .ef-tabela .num { text-align: right; white-space: nowrap; font-variant-numeric: tabular-nums; }
  .ef-tabela .nome { font-weight: 600; }
  .ef-tabela .det { display: block; font-size: 11.5px; color: var(--text-muted); font-weight: 400; margin-top: 2px; }
  .ef-oee-cel { display: flex; align-items: center; gap: 8px; min-width: 130px; }
  .ef-pm { display: flex; flex-direction: column; gap: 4px; min-width: 150px; }
  .ef-pm-txt { display: flex; justify-content: space-between; gap: 8px; font-size: 12px; white-space: nowrap; }
  .ef-pm-txt b { font-weight: 700; }
  .ef-pm .ef-oee-barra { flex: none; height: 6px; }
  .ef-pm .ef-oee-barra::after { display: none; }
  .ef-pm small { font-size: 10.5px; color: var(--text-muted); }
  .ef-oee-barra { position: relative; flex: 1; height: 8px; background: var(--card-hover); border-radius: 4px; overflow: hidden; }
  .ef-oee-barra > i { position: absolute; left: 0; top: 0; bottom: 0; border-radius: 4px; }
  .ef-oee-barra > i.bom { background: var(--ef-bom); }
  .ef-oee-barra > i.atencao { background: var(--ef-atencao); }
  .ef-oee-barra > i.baixo { background: var(--ef-baixo); }
  .ef-oee-barra::after { content: ''; position: absolute; left: 85%; top: -2px; bottom: -2px; width: 2px; background: var(--text-muted); opacity: .7; } /* 85% = classe mundial */
  .ef-oee-cel b { min-width: 40px; text-align: right; font-variant-numeric: tabular-nums; }
  .ef-muted { color: var(--text-muted); }
  .ef-acima { color: var(--ef-atencao); font-weight: 700; cursor: help; }
  /* Linha da atividade (grupo) e pessoas dentro dela */
  .ef-tabela tr.ef-grupo td { background: var(--card-hover); font-weight: 700; border-top: 2px solid var(--border); }
  .ef-tabela tr.ef-grupo .det { font-weight: 500; }
  .ef-tabela tr.ef-pes td:first-child { padding-left: 28px; font-weight: 500; }
  @media (max-width: 768px) { .ef-tabela tr.ef-pes td:first-child { padding-left: 0; } body table.tabela-cards tr.ef-grupo { background: var(--card-hover); } }

  /* Pausas por motivo */
  .ef-pausa { display: grid; grid-template-columns: minmax(0, 1fr) auto; gap: 3px 10px; padding: 7px 0; border-bottom: 1px solid var(--border); font-size: 13px; }
  .ef-pausa:last-child { border-bottom: 0; }
  .ef-pausa .tempo { font-weight: 700; font-variant-numeric: tabular-nums; }
  .ef-pausa .trilho { grid-column: 1 / -1; height: 6px; border-radius: 3px; background: var(--card-hover); overflow: hidden; }
  .ef-pausa .trilho > i { display: block; height: 100%; border-radius: 3px; background: var(--ef-atencao); }
  .ef-pausa.produtiva .trilho > i { background: var(--text-muted); }
  .ef-pausa small { color: var(--text-muted); font-size: 11.5px; }

  .ef-nota { font-size: 12px; color: var(--text-muted); line-height: 1.6; padding: 0 2px 8px; }
  .ef-nota b { color: var(--text-primary); font-weight: 600; }

  /* Janela de metas */
  .ef-modal-fundo { position: fixed; inset: 0; z-index: 2000; background: rgba(3,8,20,.6); display: flex; align-items: center; justify-content: center; padding: 16px; }
  .ef-modal-fundo[hidden] { display: none; }
  .ef-modal { background: var(--modal-bg, #22365d); color: var(--text-primary); border: 1px solid var(--border); border-radius: 14px; box-shadow: 0 24px 60px rgba(0,0,0,.45); width: min(640px, 100%); max-height: calc(100vh - 32px); display: flex; flex-direction: column; }
  .ef-modal header { padding: 16px 20px 12px; border-bottom: 1px solid var(--border); }
  .ef-modal header h2 { font-size: 16px; font-weight: 700; }
  .ef-modal header p { font-size: 12.5px; color: var(--text-muted); margin-top: 4px; line-height: 1.5; }
  .ef-modal .corpo { padding: 6px 20px; overflow-y: auto; }
  .ef-modal footer { padding: 12px 20px 16px; border-top: 1px solid var(--border); display: flex; align-items: center; gap: 8px; flex-wrap: wrap; }
  .ef-modal footer .esp { flex: 1; }
  .ef-meta-linha { display: grid; grid-template-columns: minmax(0, 1fr) 120px 130px; gap: 10px; align-items: center; padding: 9px 0; border-bottom: 1px solid var(--border); font-size: 13px; }
  .ef-meta-linha:last-child { border-bottom: 0; }
  .ef-meta-linha.cab { font-size: 11px; font-weight: 600; color: var(--text-muted); text-transform: uppercase; letter-spacing: .04em; }
  .ef-meta-linha .sug { text-align: right; color: var(--text-muted); font-variant-numeric: tabular-nums; }
  .ef-meta-linha .sug button { font: inherit; color: var(--blue-light); background: none; border: 0; cursor: pointer; padding: 2px 0; }
  .ef-meta-linha input { width: 100%; background: var(--card-bg); color: var(--text-primary); border: 1px solid var(--border); border-radius: 8px; padding: 7px 9px; font: inherit; text-align: right; }
  .ef-meta-linha input:focus { outline: 2px solid var(--teal); outline-offset: 0; }
  .ef-meta-un { display: block; font-size: 11.5px; color: var(--text-muted); font-weight: 400; }
  .ef-modal-erro { color: var(--ef-baixo); font-size: 12.5px; }
  .ef-jornada { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; margin-top: 12px; font-size: 13px; font-weight: 600; }
  .ef-jornada input { width: 80px; background: var(--card-bg); color: var(--text-primary); border: 1px solid var(--border); border-radius: 8px; padding: 6px 9px; font: inherit; font-weight: 400; text-align: right; }
  .ef-jornada span { font-size: 12px; font-weight: 400; color: var(--text-muted); }

  @media (max-width: 1200px) {
    .topbar { flex-wrap: wrap; row-gap: 8px; height: auto; }
    .topbar-actions { flex-wrap: wrap; row-gap: 8px; }
    .ef-duas { grid-template-columns: minmax(0, 1fr); }
    .ef-topo { grid-template-columns: repeat(3, minmax(0, 1fr)); }
    .ef-oee { grid-column: 1 / -1; }
  }
  @media (max-width: 768px) {
    /* O sistema esconde a topbar no celular; aqui ela tem o período e as atividades */
    html body header.topbar#efTopbar { display: flex !important; }
    #efTopbar .page-title p { display: none; }
    .topbar-actions { width: 100%; }
    .ef-periodo { width: 100%; }
    .ef-periodo select { flex: 1; }
    .last-update { display: none; }
    .ef-topo { grid-template-columns: minmax(0, 1fr); }
    .ef-anel { width: 92px; height: 92px; }
    .ef-grafico svg { height: 200px; }
    .ef-oee-cel { min-width: 0; }
    .ef-meta-linha { grid-template-columns: minmax(0, 1fr) 110px; }
    .ef-meta-linha .sug { grid-column: 1; grid-row: 2; text-align: left; font-size: 12px; }
    .ef-meta-linha.cab .sug { display: none; }
    .ef-meta-linha input { grid-row: 1 / 3; grid-column: 2; min-height: 44px; }
  }
</style>
</head>
<body>
<div class="app-wrapper">
  <?php include $_SERVER['DOCUMENT_ROOT'] . '/shared/sidebar.php'; ?>

  <div class="main">
    <header class="topbar" id="efTopbar">
      <div class="topbar-left">
        <div class="page-title">
          <h1>BI de Eficiência</h1>
          <p>OEE da produção: disponibilidade × desempenho contra a meta de cada atividade × qualidade</p>
        </div>
      </div>
      <div class="topbar-actions">
        <span class="ef-periodo">
          <select id="efPreset" aria-label="Período">
            <option value="hoje">Hoje</option>
            <option value="ontem">Ontem</option>
            <option value="7">Últimos 7 dias</option>
            <option value="30">Últimos 30 dias</option>
            <option value="mes">Este mês</option>
            <option value="custom">Escolher datas…</option>
          </select>
          <span class="ef-datas" id="efDatas" hidden>
            <input type="date" id="efIni" value="<?= befEsc($ini) ?>" max="<?= $hoje ?>" aria-label="Data inicial">
            até
            <input type="date" id="efFim" value="<?= befEsc($fim) ?>" max="<?= $hoje ?>" aria-label="Data final">
          </span>
        </span>
        <?php filtroAtividadesRender($listaAtividades); ?>
        <button type="button" class="btn-secondary" id="efBtnMetas" title="Meta diária por pessoa de cada atividade">
          <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><circle cx="12" cy="12" r="5"/><circle cx="12" cy="12" r="1.5"/></svg>
          Metas
        </button>
        <span class="last-update">Atualizado às <span id="efAtualizado"><?= befEsc($payload['atualizado_em'] ?? date('H:i:s')) ?></span></span>
      </div>
    </header>

    <div class="content">
      <?php if ($error !== ''): ?>
        <div class="alert-error"><?= befEsc($error) ?></div>
      <?php endif; ?>

      <div class="ef-aviso" id="efAvisoMeta" hidden>
        <span id="efAvisoMetaTxt"></span>
        <button type="button" class="ef-btn-link" data-abre-metas>Definir metas</button>
      </div>

      <div class="ef-topo">
        <div class="ef-oee">
          <div class="ef-anel" id="efAnel"></div>
          <div class="ef-oee-txt">
            <span class="kpi-label">OEE</span>
            <span id="efOeeSelo" class="ef-selo sem">—</span>
            <div class="ef-oee-formula" id="efOeeFormula">Disponibilidade × Desempenho × Qualidade</div>
          </div>
        </div>
        <div class="kpi-card blue ef-fator">
          <div class="kpi-header"><span class="kpi-label">Disponibilidade</span></div>
          <div class="kpi-value" id="efDisp">—</div>
          <div class="ef-mini"><i id="efDispBarra" style="width:0"></i></div>
          <div class="kpi-footer" id="efDispTxt">produzindo ÷ tempo apontado</div>
        </div>
        <div class="kpi-card teal ef-fator">
          <div class="kpi-header"><span class="kpi-label">Desempenho</span></div>
          <div class="kpi-value" id="efDesemp">—</div>
          <div class="ef-mini"><i id="efDesempBarra" style="width:0"></i></div>
          <div class="kpi-footer" id="efDesempTxt">produzido ÷ meta no tempo produzindo</div>
        </div>
        <div class="kpi-card amber ef-fator">
          <div class="kpi-header"><span class="kpi-label">Qualidade</span></div>
          <div class="kpi-value" id="efQual">—</div>
          <div class="ef-mini"><i id="efQualBarra" style="width:0"></i></div>
          <div class="kpi-footer" id="efQualTxt">peças sem defeito ÷ produzido</div>
        </div>
      </div>

      <div class="panel">
        <div class="panel-header">
          <span class="panel-title" id="efGrafTitulo">OEE</span>
          <span class="ef-sub">linha tracejada = 85% (OEE de classe mundial)</span>
        </div>
        <div class="panel-body"><div class="ef-grafico" id="efGrafico"></div></div>
      </div>

      <div class="panel">
        <div class="panel-header"><span class="panel-title">OEE por atividade e pessoa</span><span class="ef-sub">cada atividade, separada em bag e sacaria, mostra a média das pessoas que trabalharam nela · <button type="button" class="ef-btn-link" data-abre-metas>Editar metas</button></span></div>
        <div class="panel-body" style="padding-top:4px">
          <div class="table-wrap"><table class="ef-tabela tabela-cards" id="efTabAtiv">
            <thead><tr><th data-destaque>Atividade / pessoa</th><th class="num">Produzido</th><th class="num">Horas prod.</th><th class="num">Ritmo /h</th><th class="num">Meta /dia</th><th>Produção × meta</th><th class="num">Disp.</th><th class="num">Desemp.</th><th class="num">Qualid.</th><th>OEE</th></tr></thead>
            <tbody></tbody>
          </table></div>
        </div>
      </div>

      <div class="ef-duas">
        <div class="panel">
          <div class="panel-header"><span class="panel-title">Ranking de pessoas</span><span class="ef-sub">OEE de cada pessoa por produto: quem fez bag e sacaria aparece duas vezes</span></div>
          <div class="panel-body" style="padding-top:4px">
            <div class="table-wrap"><table class="ef-tabela tabela-cards" id="efTabPessoas">
              <thead><tr><th data-destaque>Pessoa</th><th class="num">Horas prod.</th><th>Produção × meta</th><th class="num">Disp.</th><th class="num">Desemp.</th><th class="num">Qualid.</th><th class="num">Defeitos</th><th>OEE</th></tr></thead>
              <tbody></tbody>
            </table></div>
          </div>
        </div>
        <div class="panel">
          <div class="panel-header"><span class="panel-title">Pausas por motivo</span><span class="ef-sub" id="efPausaTotal"></span></div>
          <div class="panel-body" id="efPausas"></div>
        </div>
      </div>

      <p class="ef-nota">
        <b>O índice é por pessoa.</b> Bag e sacaria são separados pelo produto apontado, não pela atividade: cada um tem a sua meta, e quem fez os dois aparece uma vez em cada produto. Cada pessoa tem o seu OEE em cada atividade; a atividade só agrupa: o OEE dela é a média das pessoas que trabalharam nela,
        e o OEE geral é a média das pessoas, cada uma com o seu OEE em todas as atividades com meta. Quem teve menos de 1 hora produzindo no período não aparece nas listas nem entra na média.
        <b>OEE</b> = Disponibilidade × Desempenho × Qualidade. 85% é a referência de classe mundial.
        Numa pessoa que fez mais de uma atividade, cada peça vale o tempo da meta (jornada ÷ meta diária), para juntar bags e sacarias.
        <b>Disponibilidade</b> = tempo produzindo ÷ (produzindo + setup + pausas com motivo). Pausa sem motivo (intervalo ou fim de turno) não conta,
        e cada trecho de tempo é cortado na meia-noite, para um apontamento esquecido aberto não virar horas.
        <b>Desempenho</b> = produzido ÷ (horas produzindo × ritmo da meta). A meta é diária e por pessoa; o ritmo é a meta ÷ a jornada (<span id="efJornadaNota"></span>), então meio dia de trabalho vale meia meta. Acima de 100% indica meta abaixo do ritmo real.
        <b>Produção × meta</b> = produzido ÷ (meta diária × dias em que a pessoa trabalhou na atividade). Hoje conta o dia inteiro: a barra mostra quanto da meta do dia já foi feito. Diferente do Desempenho, aqui pausas, setup e tempo sem apontamento também pesam.
        <b>Qualidade</b> = peças sem defeito ÷ produzido. O defeito é lançado na Análise, mas pesa na atividade e na pessoa que o geraram, conforme o ERP;
        conta por peça, corrigida ou não, e entra no período pela data do defeito. Atividade sem meta fica fora do OEE.
      </p>
    </div><!-- /content -->
  </div><!-- /main -->
</div>

<!-- Metas por atividade -->
<div class="ef-modal-fundo" id="efModalMetas" hidden>
  <div class="ef-modal" role="dialog" aria-modal="true" aria-labelledby="efMetasTitulo">
    <header>
      <h2 id="efMetasTitulo">Metas por atividade e produto</h2>
      <p>Quantas peças <b>uma pessoa</b> deve fazer <b>num dia</b> em cada atividade, separado em bag e sacaria (o produto vem do grupo do produto apontado). O ritmo da meta é ela dividida pela jornada,
        então quem trabalhou meio dia é comparado com meia meta. É a base do Desempenho do OEE. Deixe em branco para tirar a atividade do OEE.
        A sugestão é o ritmo dos últimos <?= BEF_SUG_DIAS ?> dias numa jornada inteira.</p>
      <label class="ef-jornada">Jornada de um dia
        <input type="text" inputmode="decimal" id="efJornada" autocomplete="off">
        <span>horas (ex.: 8:48 ou 8,8)</span>
      </label>
    </header>
    <div class="corpo" id="efMetasCorpo"></div>
    <footer>
      <button type="button" class="ef-btn-link" id="efMetasSugerir">Usar a sugestão nas vazias</button>
      <span class="esp"></span>
      <span class="ef-modal-erro" id="efMetasErro"></span>
      <button type="button" class="btn-secondary" id="efMetasCancelar">Cancelar</button>
      <button type="button" class="btn-primary" id="efMetasSalvar">Salvar metas</button>
    </footer>
  </div>
</div>

<script>
var EF = <?= json_encode($payload, JSON_UNESCAPED_UNICODE) ?>;
var EF_SUGESTOES = <?= json_encode((object) $sugestoes) ?>; // '<atp>-<TIPO>' => peças por hora
var EF_COMBOS = <?= json_encode($combinacoes) ?>;           // atividade × produto dos últimos 90 dias
var EF_CSRF = <?= json_encode($_SESSION['bef_csrf']) ?>;
var EF_PESSOA_MIN_SEG = 3600;
var EF_CLASSE_MUNDIAL = 0.85;
var EF_INI = <?= json_encode($ini) ?>, EF_FIM = <?= json_encode($fim) ?>, EF_HOJE = <?= json_encode($hoje) ?>;

function efFmt(n, c) { return Number(n || 0).toLocaleString('pt-BR', { minimumFractionDigits: c || 0, maximumFractionDigits: c || 0 }); }
function efEsc(v) { return String(v == null ? '' : v).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;'); }
function efHoras(seg) {
  var m = Math.round(seg / 60);
  if (m < 60) return m + ' min';
  return Math.floor(m / 60) + 'h' + (m % 60 ? String(m % 60).padStart(2, '0') : '');
}
function efPct(v) { return v == null ? '—' : efFmt(v * 100, 0) + '%'; }
// Qualidade costuma ficar entre 97% e 100%: com uma casa decimal a diferença aparece
function efPctQ(v) { return v == null ? '—' : efFmt(Math.floor(v * 1000) / 10, 1) + '%'; }
function efStatus(v) { return v == null ? 'sem' : v >= EF_CLASSE_MUNDIAL ? 'bom' : v >= 0.6 ? 'atencao' : 'baixo'; }
var EF_STATUS_TXT = { bom: 'Classe mundial', atencao: 'Pode melhorar', baixo: 'Baixo', sem: 'Sem meta' };
function efCelOee(v, semTxt) {
  if (v == null) return '<span class="ef-muted">' + (semTxt || 'sem meta') + '</span>';
  var s = efStatus(v);
  return '<span class="ef-oee-cel" title="' + EF_STATUS_TXT[s] + '"><span class="ef-oee-barra"><i class="' + s + '" style="width:' + Math.min(100, v * 100) + '%"></i></span><b>' + efPct(v) + '</b></span>';
}
// Desempenho acima de 110%: a meta provavelmente está baixa
function efCelDesemp(v) {
  if (v == null) return '<span class="ef-muted">—</span>';
  return v > 1.1 ? '<span class="ef-acima" title="Acima da meta: confira se a meta não está baixa">' + efPct(v) + '</span>' : efPct(v);
}

// ── Período: presets mudam ini/fim e recarregam ──────────────────────────────
(function () {
  var sel = document.getElementById('efPreset'), datas = document.getElementById('efDatas');
  function iso(d) { return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0'); }
  var hoje = new Date(EF_HOJE + 'T12:00:00');
  function menos(n) { var d = new Date(hoje); d.setDate(d.getDate() - n); return iso(d); }
  var presets = { hoje: [EF_HOJE, EF_HOJE], ontem: [menos(1), menos(1)], '7': [menos(6), EF_HOJE], '30': [menos(29), EF_HOJE], mes: [EF_HOJE.slice(0, 8) + '01', EF_HOJE] };
  var atual = 'custom';
  Object.keys(presets).forEach(function (k) { if (presets[k][0] === EF_INI && presets[k][1] === EF_FIM && atual === 'custom') atual = k; });
  sel.value = atual;
  datas.hidden = atual !== 'custom';
  function vai(ini, fim) {
    var p = new URLSearchParams(location.search);
    p.delete('ini'); p.delete('fim');
    if (!(ini === EF_HOJE && fim === EF_HOJE)) { p.set('ini', ini); p.set('fim', fim); }
    var q = p.toString();
    location.href = location.pathname + (q ? '?' + q : '');
  }
  sel.addEventListener('change', function () {
    if (sel.value === 'custom') { datas.hidden = false; document.getElementById('efIni').focus(); return; }
    vai(presets[sel.value][0], presets[sel.value][1]);
  });
  ['efIni', 'efFim'].forEach(function (id) {
    document.getElementById(id).addEventListener('change', function () {
      var i = document.getElementById('efIni').value, f = document.getElementById('efFim').value;
      if (i && f) vai(i <= f ? i : f, i <= f ? f : i);
    });
  });
})();

// ── Somas: tempo, produção e defeitos das atividades marcadas ────────────────
// "m" = só atividades com meta (o que entra no OEE). Cada atividade tem sua
// unidade (bags, sacarias), então juntar atividades é feito em tempo: uma peça
// vale 1/meta horas ("horas de meta"). Assim 100 mil sacarias não diluem os
// defeitos dos bags, e OEE = horas de meta das peças boas ÷ tempo apontado.
function efVisivel(atp) { return !!(EF.atividades[atp]) && window.FiltroAtividades.visivel(atp); }
// Produto (bag ou sacaria) vem do grupo do produto apontado, não da atividade
var EF_PRODUTO = { BAG: 'Bag', SACARIA: 'Sacaria' };
function efK(atp, tipo) { return atp + '-' + tipo; }
function efProdTag(tipo) { return '<span class="ef-prod ' + String(tipo).toLowerCase() + '">' + (EF_PRODUTO[tipo] || tipo) + '</span>'; }
function efUnidade(atp, tipo) {
  if (tipo === 'SACARIA') return atp === 7 ? 'sacarias analisadas' : 'sacarias';
  return atp === 7 ? 'bags analisados' : 'bags';
}
function efMetaDia(atp, tipo) { return Number(EF.metas[efK(atp, tipo)] || 0); } // peças por pessoa por dia
function efMeta(atp, tipo) { var d = efMetaDia(atp, tipo); return d && EF.jornada > 0 ? d / EF.jornada : 0; } // ritmo: peças por hora
function efNovo() { return { qtd: 0, ep: 0, setup: 0, pausa: 0, def: 0, desc: 0, mEp: 0, mSetup: 0, mPausa: 0, mDef: 0, mDesc: 0, hMeta: 0, hMetaDef: 0 }; }
function efSomaLinha(a, l) {
  a.qtd += l.qtd; a.ep += l.seg_ep; a.setup += l.seg_setup; a.pausa += l.seg_pausa;
  var meta = efMeta(l.atp, l.tipo);
  if (meta) { a.mEp += l.seg_ep; a.mSetup += l.seg_setup; a.mPausa += l.seg_pausa; a.hMeta += l.qtd / meta; }
  return a;
}
function efSomaDefeito(a, d) {
  a.def += d.pecas; a.desc += d.descartadas;
  var meta = efMeta(d.atp, d.tipo);
  if (meta) { a.mDef += d.pecas; a.mDesc += d.descartadas; a.hMetaDef += d.pecas / meta; }
  return a;
}
// soMeta: só atividades com meta (OEE). Sem soMeta (linha de uma atividade):
// disponibilidade e qualidade saem mesmo sem meta.
function efFatores(a, soMeta) {
  var ep = soMeta ? a.mEp : a.ep, setup = soMeta ? a.mSetup : a.setup, pausa = soMeta ? a.mPausa : a.pausa;
  var t = ep + setup + pausa;
  var disp = t > 0 ? ep / t : null;
  var desemp = a.mEp > 0 ? a.hMeta / (a.mEp / 3600) : null;
  var qual = soMeta
    ? (a.hMeta > 0 ? Math.max(0, 1 - a.hMetaDef / a.hMeta) : null)
    : (a.qtd > 0 ? Math.max(0, 1 - a.def / a.qtd) : null);
  var oee = disp != null && desemp != null && qual != null ? disp * desemp * qual : null;
  return { disp: disp, desemp: desemp, qual: qual, oee: oee };
}

// ── Índice por pessoa: a atividade só agrupa ─────────────────────────────────
// Cada pessoa tem o seu OEE em cada atividade (pessoa × atividade) e o seu OEE
// geral (todas as atividades com meta que ela fez). O OEE de uma atividade é a
// média simples das pessoas dela; o da fábrica, a média das pessoas. Quem teve
// pouco tempo produzindo (1 hora no período, 15 minutos numa hora do gráfico)
// não aparece nem entra na média. Bag e sacaria são separados: a pessoa que fez
// os dois conta como duas entradas (uma por produto).
function efMontaPessoas(linhas, defeitos) {
  var pa = {}, pt = {};
  linhas.forEach(function (l) {
    var k = l.fu + '|' + l.atp + '|' + l.tipo, kp = l.fu + '|' + l.tipo;
    pa[k] = pa[k] || { fu: l.fu, atp: l.atp, tipo: l.tipo, a: efNovo() };
    efSomaLinha(pa[k].a, l);
    pt[kp] = pt[kp] || { fu: l.fu, tipo: l.tipo, a: efNovo(), atv: {} };
    efSomaLinha(pt[kp].a, l);
    pt[kp].atv[l.atp] = (pt[kp].atv[l.atp] || 0) + l.qtd;
  });
  // Defeito pesa em quem gerou, na atividade de origem e no produto da peça
  defeitos.forEach(function (d) {
    var k = d.fu + '|' + d.atp + '|' + d.tipo, kp = d.fu + '|' + d.tipo;
    if (pa[k]) efSomaDefeito(pa[k].a, d);
    if (pt[kp]) efSomaDefeito(pt[kp].a, d);
  });
  function valores(o) { return Object.keys(o).map(function (k) { return o[k]; }); }
  return { pa: valores(pa), pt: valores(pt) };
}
// temMeta: a pessoa tem tempo em atividade com meta (senão sai só disponibilidade e qualidade)
function efPessoaFatores(p, minSeg, temMeta) {
  p.f = efFatores(p.a, temMeta);
  if (!temMeta) { p.f.desemp = null; p.f.oee = null; }
  p.semMeta = !temMeta;
  p.pouco = (temMeta ? p.a.mEp : p.a.ep) < minSeg;
  return p;
}
// Média simples das pessoas que contam (tempo suficiente), fator a fator
function efMedia(pessoas) {
  var c = pessoas.filter(function (p) { return !p.pouco; });
  function m(k) {
    var v = c.filter(function (p) { return p.f[k] != null; });
    return v.length ? v.reduce(function (t, p) { return t + p.f[k]; }, 0) / v.length : null;
  }
  return { n: c.filter(function (p) { return p.f.oee != null; }).length, disp: m('disp'), desemp: m('desemp'), qual: m('qual'), oee: m('oee') };
}
function efOrdenaPessoas(lista) {
  return lista.sort(function (x, y) {
    var gx = x.semMeta ? 2 : x.pouco ? 1 : 0, gy = y.semMeta ? 2 : y.pouco ? 1 : 0;
    if (gx !== gy) return gx - gy;
    return ((y.f.oee != null ? y.f.oee : -1) - (x.f.oee != null ? x.f.oee : -1)) || (y.a.ep - x.a.ep);
  });
}
function efNome(fu) { return EF.pessoas[fu] || ('#' + fu); }

function efRender() {
  if (!EF) return;
  var linhas = EF.linhas.filter(function (l) { return efVisivel(l.atp); });
  var defeitos = EF.defeitos.filter(function (d) { return efVisivel(d.atp); });
  var tot = linhas.reduce(efSomaLinha, efNovo());
  defeitos.reduce(efSomaDefeito, tot);
  var dados = efMontaPessoas(linhas, defeitos);
  dados.pt.forEach(function (p) { efPessoaFatores(p, EF_PESSOA_MIN_SEG, p.a.mEp > 0); });
  var f = efMedia(dados.pt);

  // Atividades marcadas, com produção no período, sem meta
  var semMeta = {};
  linhas.forEach(function (l) { if (!efMeta(l.atp, l.tipo)) semMeta[efK(l.atp, l.tipo)] = l; });
  var nomesSem = Object.keys(semMeta).map(function (k) { var l = semMeta[k]; return EF.atividades[l.atp].etapa + ' (' + EF_PRODUTO[l.tipo].toLowerCase() + ')'; });
  var aviso = document.getElementById('efAvisoMeta');
  aviso.hidden = !nomesSem.length;
  document.getElementById('efAvisoMetaTxt').innerHTML = nomesSem.length
    ? '<b>' + nomesSem.length + (nomesSem.length === 1 ? ' atividade sem meta' : ' atividades sem meta') + '</b> fica' + (nomesSem.length === 1 ? '' : 'm') + ' fora do OEE: ' + efEsc(nomesSem.join(', ')) + '.'
    : '';

  // OEE geral = média das pessoas
  var st = efStatus(f.oee);
  efAnel(document.getElementById('efAnel'), f.oee, st);
  var selo = document.getElementById('efOeeSelo');
  var acima = f.oee != null && f.oee > 1;
  selo.className = 'ef-selo ' + (acima ? 'atencao' : st);
  selo.textContent = acima ? 'Acima de 100%: confira as metas' : EF_STATUS_TXT[st];
  document.getElementById('efOeeFormula').textContent = f.oee == null
    ? 'Defina a meta das atividades marcadas para calcular o OEE.'
    : 'média de ' + f.n + (f.n === 1 ? ' pessoa' : ' pessoas') + ' com 1 hora ou mais produzindo';
  function fator(id, v, txt) {
    document.getElementById(id).textContent = id === 'efQual' ? efPctQ(v) : efPct(v);
    document.getElementById(id + 'Barra').style.width = (v == null ? 0 : Math.min(100, v * 100)) + '%';
    document.getElementById(id + 'Txt').textContent = txt;
  }
  fator('efDisp', f.disp, 'média das pessoas · parado ' + efHoras(tot.mSetup + tot.mPausa) + ' no total');
  var nMeta = {}; linhas.forEach(function (l) { if (efMeta(l.atp, l.tipo)) nMeta[efK(l.atp, l.tipo)] = 1; });
  var nm = Object.keys(nMeta).length;
  fator('efDesemp', f.desemp, nm ? 'média das pessoas contra a meta diária' : 'nenhuma atividade com meta');
  fator('efQual', f.qual, efFmt(tot.mDef) + (tot.mDef === 1 ? ' peça com defeito' : ' peças com defeito') + (tot.mDesc ? ' · ' + efFmt(tot.mDesc) + (tot.mDesc === 1 ? ' descartada' : ' descartadas') : ''));

  document.getElementById('efJornadaNota').textContent = efJornadaTxt(EF.jornada) + ' por dia';
  efRenderGrafico(linhas, defeitos);
  var diasMeta = efDiasMeta(linhas);
  efRenderAtividades(dados.pa, diasMeta);
  efRenderPausas();
  efRenderPessoas(dados.pt, diasMeta);
}

function efAnel(box, v, st) {
  var r = 46, c = 2 * Math.PI * r, p = v == null ? 0 : Math.max(0, Math.min(1, v));
  var cor = { bom: 'var(--ef-bom)', atencao: 'var(--ef-atencao)', baixo: 'var(--ef-baixo)', sem: 'var(--text-muted)' }[st];
  box.innerHTML = '<svg viewBox="0 0 112 112" role="img" aria-label="OEE ' + efPct(v) + '">'
    + '<circle cx="56" cy="56" r="' + r + '" fill="none" stroke="var(--card-hover)" stroke-width="11"/>'
    + (p > 0 ? '<circle cx="56" cy="56" r="' + r + '" fill="none" stroke="' + cor + '" stroke-width="11" stroke-linecap="round" stroke-dasharray="' + (c * p).toFixed(1) + ' ' + c.toFixed(1) + '" transform="rotate(-90 56 56)"/>' : '')
    + '<text x="56" y="57" text-anchor="middle" dominant-baseline="central" fill="var(--text-primary)" font-size="' + (v == null ? 18 : 25) + '" font-weight="800">' + efPct(v) + '</text>'
    + '</svg>';
}

// ── Gráfico: OEE médio das pessoas por hora (um dia) ou por dia ──────────────
function efRotuloPer(p) { return EF.um_dia ? p + 'h' : p.slice(8, 10) + '/' + p.slice(5, 7); }
function efRenderGrafico(linhas, defeitos) {
  var box = document.getElementById('efGrafico');
  document.getElementById('efGrafTitulo').textContent = EF.um_dia ? 'OEE médio das pessoas por hora' : 'OEE médio das pessoas por dia';
  var minSeg = EF.um_dia ? 15 * 60 : EF_PESSOA_MIN_SEG;
  var lp = {}, dp = {};
  linhas.forEach(function (l) { (lp[l.per] = lp[l.per] || []).push(l); });
  defeitos.forEach(function (d) { (dp[d.per] = dp[d.per] || []).push(d); });
  var pts = EF.periodos.map(function (p) {
    if (!lp[p]) return { per: p, v: null };
    var pt = efMontaPessoas(lp[p], dp[p] || []).pt;
    pt.forEach(function (x) { efPessoaFatores(x, minSeg, x.a.mEp > 0); });
    var f = efMedia(pt);
    return { per: p, f: f, v: f.oee };
  });
  if (!pts.some(function (p) { return p.v != null; })) {
    box.innerHTML = '<div class="ef-vazio">Sem pessoas com tempo suficiente em atividades com meta.</div>';
    return;
  }
  var W = Math.max(box.clientWidth, 300), H = box.clientWidth < 500 ? 200 : 240;
  var m = { t: 14, r: 10, b: 26, l: 40 };
  var maxV = Math.max(1, Math.min(1.5, Math.max.apply(null, pts.map(function (p) { return p.v || 0; })) * 1.08));
  var iw = W - m.l - m.r, ih = H - m.t - m.b, n = pts.length, passo = iw / n;
  var bw = Math.max(3, Math.min(42, passo - 2));
  function y(v) { return m.t + ih - (Math.min(v, maxV) / maxV) * ih; }
  var s = '<svg viewBox="0 0 ' + W + ' ' + H + '" role="img" aria-label="OEE médio por período">';
  [0, 0.25, 0.5, 0.75, 1, 1.25, 1.5].filter(function (g) { return g <= maxV; }).forEach(function (g) {
    s += '<line class="grade" x1="' + m.l + '" x2="' + (W - m.r) + '" y1="' + y(g) + '" y2="' + y(g) + '"/>';
    s += '<g class="eixo"><text x="' + (m.l - 6) + '" y="' + (y(g) + 4) + '" text-anchor="end">' + (g * 100) + '%</text></g>';
  });
  var cada = Math.ceil(n / Math.max(1, Math.floor(iw / 46)));
  pts.forEach(function (p, i) {
    var cx = m.l + passo * i + passo / 2;
    if (i % cada === 0) s += '<g class="eixo"><text x="' + cx + '" y="' + (H - 8) + '" text-anchor="middle">' + efRotuloPer(p.per) + '</text></g>';
    if (p.v == null) return;
    var yt = y(p.v), h = m.t + ih - yt, r = Math.min(4, bw / 2, h);
    var x0 = cx - bw / 2, x1 = cx + bw / 2, yb = m.t + ih;
    s += '<rect class="alvo" data-i="' + i + '" x="' + (cx - passo / 2) + '" y="' + m.t + '" width="' + passo + '" height="' + ih + '"/>';
    s += '<path class="barra" d="M' + x0 + ',' + yb + 'V' + (yt + r) + 'Q' + x0 + ',' + yt + ' ' + (x0 + r) + ',' + yt + 'H' + (x1 - r) + 'Q' + x1 + ',' + yt + ' ' + x1 + ',' + (yt + r) + 'V' + yb + 'Z"/>';
  });
  s += '<line class="ref" x1="' + m.l + '" x2="' + (W - m.r) + '" y1="' + y(EF_CLASSE_MUNDIAL) + '" y2="' + y(EF_CLASSE_MUNDIAL) + '"/>';
  s += '</svg><div class="ef-tip" hidden></div>';
  box.innerHTML = s;
  var tip = box.querySelector('.ef-tip');
  box.querySelectorAll('.alvo').forEach(function (r) {
    r.addEventListener('mouseenter', function () {
      var p = pts[+r.dataset.i];
      tip.innerHTML = '<b>' + efRotuloPer(p.per) + ' · OEE ' + efPct(p.v) + '</b> <span style="opacity:.75">média de ' + p.f.n + (p.f.n === 1 ? ' pessoa' : ' pessoas') + '</span><br>'
        + 'Disponibilidade ' + efPct(p.f.disp) + '<br>Desempenho ' + efPct(p.f.desemp) + '<br>Qualidade ' + efPctQ(p.f.qual);
      var bx = box.getBoundingClientRect(), rr = r.getBoundingClientRect();
      tip.style.left = Math.min(Math.max(rr.left - bx.left + rr.width / 2, 110), bx.width - 110) + 'px';
      tip.hidden = false;
      // não deixa a caixa passar do topo do gráfico (barra alta cortava o título)
      var topo = y(Math.min(p.v, maxV)) / H * box.querySelector('svg').getBoundingClientRect().height - 6;
      tip.style.top = Math.max(topo, tip.offsetHeight + 4) + 'px';
    });
    r.addEventListener('mouseleave', function () { tip.hidden = true; });
  });
}

// ── Produção × meta do período ───────────────────────────────────────────────
// Meta do período = meta diária cheia × dias em que a pessoa trabalhou na
// atividade (cada dia com apontamento conta 1). Hoje também conta o dia
// inteiro: a barra mostra quanto da meta do dia já foi feito.
// Devolve 'fu|atp|tipo' => dias.
function efDiasMeta(linhas) {
  var vistos = {}, dias = {};
  linhas.forEach(function (l) {
    var k = l.fu + '|' + l.atp + '|' + l.tipo, kd = k + '|' + (EF.um_dia ? EF.ini : l.per);
    if (vistos[kd]) return;
    vistos[kd] = 1;
    dias[k] = (dias[k] || 0) + 1;
  });
  return dias;
}
function efCelProdMeta(qtd, meta, dias) {
  if (!(meta > 0)) return '<span class="ef-muted">—</span>';
  var pct = qtd / meta, st = pct >= 1 ? 'bom' : pct >= 0.8 ? 'atencao' : 'baixo';
  return '<div class="ef-pm" title="Produzido ÷ (meta diária × dias trabalhados na atividade)">'
    + '<div class="ef-pm-txt"><span>' + efFmt(qtd) + ' de ' + efFmt(meta) + '</span><b>' + efPct(pct) + '</b></div>'
    + '<span class="ef-oee-barra"><i class="' + st + '" style="width:' + Math.min(100, pct * 100) + '%"></i></span>'
    + (dias != null && !EF.um_dia ? '<small>' + dias + (dias === 1 ? ' dia' : ' dias') + ' × ' + efFmt(meta / dias) + '</small>' : '')
    + '</div>';
}

// ── OEE por atividade e pessoa: a atividade agrupa as pessoas ────────────────
function efRenderAtividades(pa, diasMeta) {
  var grupos = {};
  pa.forEach(function (p) { var k = efK(p.atp, p.tipo); (grupos[k] = grupos[k] || []).push(efPessoaFatores(p, EF_PESSOA_MIN_SEG, efMeta(p.atp, p.tipo) > 0)); });
  // Bag antes de sacaria; dentro do produto, na ordem da fábrica
  var atps = Object.keys(grupos).sort(function (x, y) {
    var px = grupos[x][0], py = grupos[y][0];
    return (px.tipo === py.tipo ? 0 : px.tipo === 'BAG' ? -1 : 1) || (EF.atividades[px.atp].ordem - EF.atividades[py.atp].ordem);
  });
  var tb = document.querySelector('#efTabAtiv tbody');
  if (!atps.length) { tb.innerHTML = '<tr><td colspan="10" class="ef-vazio tm-larga">Nenhuma atividade marcada teve apontamento no período.</td></tr>'; return; }
  function ritmo(a) { return a.ep > 0 ? efFmt(a.qtd / (a.ep / 3600), 1) : '—'; }
  tb.innerHTML = atps.map(function (k) {
    var atp = grupos[k][0].atp, tipo = grupos[k][0].tipo;
    var pessoas = efOrdenaPessoas(grupos[k]), at = EF.atividades[atp], meta = efMeta(atp, tipo);
    var soma = pessoas.reduce(function (t, p) { t.qtd += p.a.qtd; t.ep += p.a.ep; t.def += p.a.def; return t; }, { qtd: 0, ep: 0, def: 0 });
    var md = efMedia(pessoas);
    var metaDia = efMetaDia(atp, tipo);
    pessoas.forEach(function (p) { p.dias = diasMeta[p.fu + '|' + p.atp + '|' + p.tipo] || 0; p.metaPer = metaDia * p.dias; });
    var somaMeta = pessoas.reduce(function (t, p) { return t + p.metaPer; }, 0);
    var curtas = pessoas.filter(function (p) { return p.pouco; }).length;
    pessoas = pessoas.filter(function (p) { return !p.pouco; });
    var np = pessoas.length;
    var cab = '<tr class="ef-grupo">'
      + '<td class="nome tm-titulo" data-label="Atividade">' + efEsc(at.etapa) + efProdTag(tipo) + '<span class="det">' + np + (np === 1 ? ' pessoa' : ' pessoas') + (curtas ? ' (+' + curtas + ' com menos de 1 hora, fora da lista)' : '') + ' · ' + efEsc(efUnidade(atp, tipo)) + (soma.def ? ' · ' + efFmt(soma.def) + ' com defeito' : '') + (md.n ? ' · média de ' + md.n : '') + '</span></td>'
      + '<td class="num" data-label="Produzido">' + efFmt(soma.qtd) + '</td>'
      + '<td class="num" data-label="Horas prod.">' + efHoras(soma.ep) + '</td>'
      + '<td class="num" data-label="Ritmo /h">' + ritmo(soma) + '</td>'
      + '<td class="num" data-label="Meta /dia">' + (meta ? efFmt(efMetaDia(atp, tipo)) + '<span class="det">' + efFmt(meta, 1) + '/h</span>' : '<button type="button" class="ef-btn-link" data-abre-metas>definir</button>') + '</td>'
      + '<td data-label="Produção × meta">' + efCelProdMeta(soma.qtd, somaMeta, null) + '</td>'
      + '<td class="num" data-label="Disp.">' + efPct(md.disp) + '</td>'
      + '<td class="num" data-label="Desemp.">' + efCelDesemp(md.desemp) + '</td>'
      + '<td class="num" data-label="Qualid.">' + efPctQ(md.qual) + '</td>'
      + '<td data-label="OEE">' + efCelOee(md.oee, meta ? 'ninguém com 1 hora' : 'sem meta') + '</td>'
      + '</tr>';
    return cab + pessoas.map(function (p) {
      var oee = p.semMeta ? '<span class="ef-muted">sem meta</span>' : efCelOee(p.f.oee);
      return '<tr class="ef-pes">'
        + '<td class="tm-titulo" data-label="Pessoa">' + efEsc(efNome(p.fu)) + (p.a.def ? '<span class="det">' + efFmt(p.a.def) + (p.a.def === 1 ? ' peça com defeito' : ' peças com defeito') + '</span>' : '') + '</td>'
        + '<td class="num" data-label="Produzido">' + efFmt(p.a.qtd) + '</td>'
        + '<td class="num" data-label="Horas prod.">' + efHoras(p.a.ep) + '</td>'
        + '<td class="num" data-label="Ritmo /h">' + ritmo(p.a) + '</td>'
        + '<td class="num" data-label="Meta /dia"></td>'
        + '<td data-label="Produção × meta">' + efCelProdMeta(p.a.qtd, p.metaPer, p.dias) + '</td>'
        + '<td class="num" data-label="Disp.">' + efPct(p.f.disp) + '</td>'
        + '<td class="num" data-label="Desemp.">' + efCelDesemp(p.f.desemp) + '</td>'
        + '<td class="num" data-label="Qualid.">' + efPctQ(p.f.qual) + '</td>'
        + '<td data-label="OEE">' + oee + '</td>'
        + '</tr>';
    }).join('');
  }).join('');
}

// ── Pausas por motivo ────────────────────────────────────────────────────────
function efRenderPausas() {
  var por = {};
  EF.pausas.filter(function (p) { return efVisivel(p.atp); }).forEach(function (p) {
    var k = p.motivo;
    por[k] = por[k] || { motivo: p.motivo, produtiva: p.produtiva, vezes: 0, seg: 0 };
    por[k].vezes += p.vezes; por[k].seg += p.seg;
  });
  var lista = Object.keys(por).map(function (k) { return por[k]; }).sort(function (a, b) { return b.seg - a.seg; });
  var box = document.getElementById('efPausas');
  var parada = lista.filter(function (p) { return !p.produtiva; }).reduce(function (t, p) { return t + p.seg; }, 0);
  document.getElementById('efPausaTotal').textContent = lista.length ? efHoras(parada) + ' paradas' : '';
  if (!lista.length) { box.innerHTML = '<div class="ef-vazio">Nenhuma pausa com motivo nas atividades marcadas.</div>'; return; }
  var maior = lista[0].seg || 1;
  box.innerHTML = lista.map(function (p) {
    return '<div class="ef-pausa' + (p.produtiva ? ' produtiva' : '') + '">'
      + '<span>' + efEsc(p.motivo.charAt(0) + p.motivo.slice(1).toLowerCase()) + ' <small>' + p.vezes + (p.vezes === 1 ? ' vez' : ' vezes') + (p.produtiva ? ' · pausa produtiva, não conta como parada' : '') + '</small></span>'
      + '<span class="tempo">' + efHoras(p.seg) + '</span>'
      + '<span class="trilho"><i style="width:' + (p.seg / maior * 100) + '%"></i></span>'
      + '</div>';
  }).join('');
}

// ── Ranking de pessoas: OEE de cada uma em todas as atividades com meta ──────
function efRenderPessoas(pt, diasMeta) {
  // quem produziu menos de 1 hora no período não aparece (porcentagem sem sentido)
  var lista = efOrdenaPessoas(pt.filter(function (p) { return !p.pouco; }));
  var tb = document.querySelector('#efTabPessoas tbody');
  if (!lista.length) { tb.innerHTML = '<tr><td colspan="8" class="ef-vazio tm-larga">Ninguém produziu 1 hora ou mais nas atividades marcadas no período.</td></tr>'; return; }
  tb.innerHTML = lista.map(function (p) {
    var det = Object.keys(p.atv).map(Number)
      .sort(function (x, y) { return EF.atividades[x].ordem - EF.atividades[y].ordem; })
      .map(function (atp) { return efFmt(p.atv[atp]) + ' ' + efUnidade(atp, p.tipo) + ' em ' + EF.atividades[atp].etapa.toLowerCase(); }).join(' · ');
    var mostra = !p.semMeta;
    // Produção × meta da pessoa no produto: soma das atividades com meta, cada
    // peça pesando 1/meta diária (bags de etapas diferentes não se somam direto)
    var diasM = 0, feitoDias = 0;
    Object.keys(p.atv).forEach(function (atp) {
      var md = efMetaDia(Number(atp), p.tipo);
      if (!md) return;
      diasM += diasMeta[p.fu + '|' + atp + '|' + p.tipo] || 0;
      feitoDias += p.atv[atp] / md;
    });
    var pm = diasM > 0
      ? efCelProdMeta(feitoDias, diasM, null).replace(/<span>[^<]*<\/span>/, '<span>' + efFmt(feitoDias, 1) + ' de ' + diasM + (diasM === 1 ? ' dia' : ' dias') + ' de meta</span>')
      : '<span class="ef-muted">—</span>';
    return '<tr>'
      + '<td class="nome tm-titulo" data-label="Pessoa">' + efEsc(efNome(p.fu)) + efProdTag(p.tipo) + '<span class="det">' + efEsc(det) + '</span></td>'
      + '<td class="num" data-label="Horas prod.">' + efHoras(p.a.ep) + '</td>'
      + '<td data-label="Produção × meta">' + pm + '</td>'
      + '<td class="num" data-label="Disp.">' + (mostra ? efPct(p.f.disp) : '—') + '</td>'
      + '<td class="num" data-label="Desemp.">' + (mostra ? efCelDesemp(p.f.desemp) : '—') + '</td>'
      + '<td class="num" data-label="Qualid.">' + (mostra ? efPctQ(p.f.qual) : '—') + '</td>'
      + '<td class="num" data-label="Defeitos">' + (p.a.mDef ? efFmt(p.a.mDef) : '—') + '</td>'
      + '<td data-label="OEE">' + (p.semMeta ? '<span class="ef-muted">só atividades sem meta</span>' : efCelOee(p.f.oee)) + '</td>'
      + '</tr>';
  }).join('');
}

// ── Janela de metas ──────────────────────────────────────────────────────────
var efModal = document.getElementById('efModalMetas');
function efAtividadesParaMeta() {
  var nomes = {};
  (window.FiltroAtividades.lista || []).forEach(function (a) { nomes[a.atp] = a; });
  Object.keys(EF ? EF.atividades : {}).forEach(function (k) { nomes[k] = nomes[k] || EF.atividades[k]; });
  var mapa = {};
  function poe(atp, tipo) {
    atp = Number(atp);
    var a = nomes[atp] || { etapa: 'Atividade ' + atp, ordem: 999 };
    mapa[efK(atp, tipo)] = { atp: atp, tipo: tipo, k: efK(atp, tipo), etapa: a.etapa, ordem: a.ordem };
  }
  EF_COMBOS.forEach(function (c) { poe(c.atp, c.tipo); });
  (EF ? EF.linhas : []).forEach(function (l) { poe(l.atp, l.tipo); });
  Object.keys(EF ? EF.metas : {}).forEach(function (k) { var m = k.split('-'); poe(m[0], m[1]); });
  return Object.keys(mapa).map(function (k) { return mapa[k]; }).sort(function (x, y) {
    return (x.tipo === y.tipo ? 0 : x.tipo === 'BAG' ? -1 : 1) || (x.ordem - y.ordem);
  });
}
// Jornada em horas: "8:48", "8h48", "8,8" ou "8.8"
function efLeJornada(txt) {
  var t = String(txt || '').trim().toLowerCase().replace('h', ':');
  var m = t.match(/^(\d{1,2}):(\d{1,2})$/);
  if (m) return Number(m[1]) + Number(m[2]) / 60;
  var n = Number(t.replace(',', '.'));
  return n > 0 ? n : NaN;
}
function efJornadaTxt(h) {
  var min = Math.round(h * 60);
  return Math.floor(min / 60) + ':' + String(min % 60).padStart(2, '0');
}
// Jornada digitada na janela (se válida); senão a salva
function efJornadaAtual() {
  var j = efLeJornada(document.getElementById('efJornada').value);
  return j > 0 && j <= 24 ? j : EF.jornada;
}
// Sugestão diária: ritmo dos últimos 30 dias × jornada, arredondado
function efSugestaoDia(k) {
  var r = EF_SUGESTOES[k];
  return r ? Math.round(r * efJornadaAtual()) : 0;
}
function efAbreMetas() {
  document.getElementById('efJornada').value = efJornadaTxt(EF.jornada);
  var lista = efAtividadesParaMeta();
  document.getElementById('efMetasErro').textContent = '';
  document.getElementById('efMetasCorpo').innerHTML =
    '<div class="ef-meta-linha cab"><span>Atividade</span><span class="sug">Sugestão (30 dias)</span><span style="text-align:right">Meta por pessoa/dia</span></div>'
    + lista.map(function (a, i) {
      var sug = efSugestaoDia(a.k), meta = efMetaDia(a.atp, a.tipo);
      var sec = i === 0 || lista[i - 1].tipo !== a.tipo ? '<div class="ef-meta-sec">' + EF_PRODUTO[a.tipo] + '</div>' : '';
      return sec + '<div class="ef-meta-linha">'
        + '<label for="efMeta' + a.k + '">' + efEsc(a.etapa) + '<span class="ef-meta-un">' + efEsc(efUnidade(a.atp, a.tipo)) + ' por pessoa por dia</span></label>'
        + '<span class="sug">' + (sug ? '<button type="button" data-sug="' + a.k + '" title="Usar como meta (' + efFmt(EF_SUGESTOES[a.k], 1) + ' por hora)">' + efFmt(sug) + '/dia</button>' : 'sem dados') + '</span>'
        + '<input type="text" inputmode="decimal" id="efMeta' + a.k + '" data-k="' + a.k + '" value="' + (meta ? String(meta).replace('.', ',') : '') + '" placeholder="sem meta" autocomplete="off">'
        + '</div>';
    }).join('');
  efModal.hidden = false;
  var primeiro = efModal.querySelector('input'); if (primeiro) primeiro.focus();
}
function efFechaMetas() { efModal.hidden = true; }
document.addEventListener('click', function (e) { if (e.target.closest('[data-abre-metas]')) efAbreMetas(); });
document.getElementById('efBtnMetas').addEventListener('click', efAbreMetas);
document.getElementById('efMetasCancelar').addEventListener('click', efFechaMetas);
efModal.addEventListener('click', function (e) {
  if (e.target === efModal) { efFechaMetas(); return; }
  var b = e.target.closest('[data-sug]');
  if (b) document.getElementById('efMeta' + b.dataset.sug).value = String(efSugestaoDia(b.dataset.sug));
});
document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && !efModal.hidden) efFechaMetas(); });
// Mudar a jornada atualiza as sugestões na hora
document.getElementById('efJornada').addEventListener('input', function () {
  efModal.querySelectorAll('[data-sug]').forEach(function (b) { b.textContent = efFmt(efSugestaoDia(b.dataset.sug)) + '/dia'; });
});
document.getElementById('efMetasSugerir').addEventListener('click', function () {
  efModal.querySelectorAll('input[data-k]').forEach(function (i) {
    var s = efSugestaoDia(i.dataset.k);
    if (!i.value.trim() && s) i.value = String(s);
  });
});
document.getElementById('efMetasSalvar').addEventListener('click', function () {
  var jornada = efLeJornada(document.getElementById('efJornada').value);
  var corpo = new URLSearchParams({ action: 'salvar_metas', csrf: EF_CSRF, jornada: String(jornada) });
  var erro = !(jornada > 0 && jornada <= 24) ? 'Jornada inválida: use algo como 8:48 ou 8,8.' : '';
  efModal.querySelectorAll('input[data-k]').forEach(function (i) {
    // "1.200,5" ou "12,5" (vírgula decimal) e "12.5" (ponto decimal)
    var v = i.value.trim();
    v = v.indexOf(',') >= 0 ? v.replace(/\./g, '').replace(',', '.') : v;
    if (v !== '' && !(Number(v) >= 0)) erro = 'Meta inválida em ' + i.closest('.ef-meta-linha').querySelector('label').firstChild.textContent + '.';
    corpo.append('metas[' + i.dataset.k + ']', v);
  });
  var msg = document.getElementById('efMetasErro');
  if (erro) { msg.textContent = erro; return; }
  var btn = this; btn.disabled = true; msg.textContent = '';
  fetch(location.pathname, { method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body: corpo.toString() })
    .then(function (r) { return r.json(); })
    .then(function (d) {
      btn.disabled = false;
      if (!d.ok) { msg.textContent = d.error || 'Não foi possível salvar.'; return; }
      EF.metas = d.metas;
      EF.jornada = d.jornada;
      efFechaMetas();
      efRender();
    })
    .catch(function () { btn.disabled = false; msg.textContent = 'Falha de conexão. Tente de novo.'; });
});

window.FiltroAtividades.aoMudar(efRender);
var efLarg = 0;
window.addEventListener('resize', function () {
  var w = document.getElementById('efGrafico').clientWidth;
  if (Math.abs(w - efLarg) > 20) { efLarg = w; efRender(); }
});
efRender();
efLarg = document.getElementById('efGrafico').clientWidth;

// Período que inclui hoje: atualiza a cada minuto
if (EF && EF_FIM === EF_HOJE) {
  setInterval(function () {
    if (!efModal.hidden) return; // não mexe na tela com a janela de metas aberta
    fetch(location.pathname + '?action=dados&ini=' + EF_INI + '&fim=' + EF_FIM, { headers: { 'X-Requested-With': 'XMLHttpRequest' } })
      .then(function (r) { return r.json(); })
      .then(function (d) {
        if (d.error) return;
        EF = d;
        efRender();
        document.getElementById('efAtualizado').textContent = d.atualizado_em;
      })
      .catch(function () {});
  }, 60000);
}
</script>
</body>
</html>
