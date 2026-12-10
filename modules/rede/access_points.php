<?php
declare(strict_types=1);
require_once $_SERVER['DOCUMENT_ROOT'] . '/config/config.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/modules/login/auth.php';

// ══════════════════════════════════════════════════════════════════════════════
//  DOMBAG — Access Points (só administradores)
//  Status, clientes conectados, tráfego e quedas dos APs Grandstream, lidos do
//  GWN.Cloud. Coleta, gravação e alertas: shared/gwn.php. A coleta roda pelo
//  cron (cron/gwn_monitor.php) e também aqui, ao abrir e a cada minuto.
// ══════════════════════════════════════════════════════════════════════════════

// Tabelas GWN_* para quem já estava logado quando a página foi publicada
if (empty($_SESSION['gwn_mig_ok'])) {
    require_once $_SERVER['DOCUMENT_ROOT'] . '/config/migrations.php';
    ob_start();
    unset($_SESSION['mig_ok']);
    rodarMigrations();
    ob_end_clean();
    $_SESSION['gwn_mig_ok'] = 1;
}
require_once $_SERVER['DOCUMENT_ROOT'] . '/shared/gwn.php';

// ── Só administradores ────────────────────────────────────────────────────────
$st = dbPDO()->prepare('SELECT USU_ADMIN FROM USUARIOS WHERE USU_CODIGO = :c');
$st->execute([':c' => usuCodigo()]);
$ehAjax = $_SERVER['REQUEST_METHOD'] === 'POST';
if (empty($st->fetchColumn())) {
    http_response_code(403);
    if ($ehAjax) {
        header('Content-Type: application/json; charset=utf-8');
        exit(json_encode(['ok' => false, 'erro' => 'Acesso negado.']));
    }
    include $_SERVER['DOCUMENT_ROOT'] . '/shared/403.php';
    exit;
}
if (empty($_SESSION['ap_csrf'])) {
    $_SESSION['ap_csrf'] = bin2hex(random_bytes(32));
}

// ── Ações (AJAX, POST com CSRF) ───────────────────────────────────────────────
if ($ehAjax) {
    header('Content-Type: application/json; charset=utf-8');
    $resp = static fn (array $r) => exit(json_encode($r, JSON_UNESCAPED_UNICODE));
    if (!hash_equals($_SESSION['ap_csrf'], (string) ($_POST['csrf'] ?? ''))) {
        $resp(['ok' => false, 'erro' => 'Sessão expirada. Recarregue a página.']);
    }
    try {
        switch ((string) ($_POST['acao'] ?? '')) {
            case 'atualizar':
                $erro = gwnMonitorar();
                $resp(['ok' => $erro === '', 'erro' => $erro, 'coleta_em' => gwnParam('coleta_em')]);

            case 'salvar':
                $url = trim((string) ($_POST['url'] ?? ''));
                if (!preg_match('#^https://[a-z0-9.-]+(:\d+)?$#i', rtrim($url, '/'))) {
                    $resp(['ok' => false, 'erro' => 'Endereço do servidor inválido (ex.: https://www.gwn.cloud).']);
                }
                $minutos = (int) ($_POST['alerta_minutos'] ?? GWN_ALERTA_MIN);
                if ($minutos < 1 || $minutos > 240) {
                    $resp(['ok' => false, 'erro' => 'Minutos para avisar: de 1 a 240.']);
                }
                $numeros = [];
                foreach (preg_split('/[,;\n]+/', (string) ($_POST['alerta_numeros'] ?? '')) ?: [] as $n) {
                    $n = preg_replace('/\D/', '', $n) ?? '';
                    if ($n === '') {
                        continue;
                    }
                    if (!preg_match('/^\d{12,15}$/', $n)) {
                        $resp(['ok' => false, 'erro' => "Número inválido: {$n}. Use 55 + DDD + número (ex.: 5514999998888)."]);
                    }
                    $numeros[] = $n;
                }
                $modelo = trim((string) ($_POST['alerta_modelo'] ?? ''));
                if ($modelo !== '' && !preg_match('/^[a-z0-9_]{1,512}$/', $modelo)) {
                    $resp(['ok' => false, 'erro' => 'Nome do modelo: só letras minúsculas, números e _.']);
                }
                $appId   = trim((string) ($_POST['app_id'] ?? ''));
                $segredo = trim((string) ($_POST['secret'] ?? ''));
                $mudouCred = $appId !== gwnParam('app_id') || $segredo !== '' || rtrim($url, '/') !== gwnConfig()['url'];
                gwnSalvarParam('url', rtrim($url, '/'));
                gwnSalvarParam('app_id', $appId);
                if ($segredo !== '') {
                    gwnSalvarParam('secret', dombagCifrar($segredo));
                } elseif (!empty($_POST['limpar_secret'])) {
                    gwnSalvarParam('secret', '');
                }
                if ($mudouCred) {
                    gwnSalvarParam('token', '');
                    gwnSalvarParam('token_exp', '0');
                }
                gwnSalvarParam('alerta_numeros', implode(',', $numeros));
                gwnSalvarParam('alerta_minutos', (string) $minutos);
                gwnSalvarParam('alerta_modelo', $modelo);
                gwnSalvarParam('alerta_idioma', preg_replace('/[^A-Za-z_]/', '', (string) ($_POST['alerta_idioma'] ?? 'pt_BR')) ?: 'pt_BR');
                $erro = gwnConfigurado() ? gwnMonitorar() : '';
                $resp(['ok' => true, 'aviso' => $erro]);

            case 'testar_alerta':
                $cfg = gwnConfig();
                $numeros = array_filter(explode(',', $cfg['alerta_numeros']));
                if (!$numeros) {
                    $resp(['ok' => false, 'erro' => 'Cadastre ao menos um número para os avisos e salve.']);
                }
                $falhas = [];
                foreach ($numeros as $n) {
                    $e = waEnviarAviso($n, '🔔 Teste do aviso de queda dos access points — Sistema Dombag.', $cfg['alerta_modelo'], $cfg['alerta_idioma']);
                    if ($e !== '') {
                        $falhas[] = "{$n}: {$e}";
                    }
                }
                $resp($falhas ? ['ok' => false, 'erro' => implode("\n", $falhas)] : ['ok' => true]);

            case 'modelos':
                // Modelos da conta para o campo "Modelo de mensagem": só os de 1 parâmetro servem
                [$lista, $erro] = waModelos();
                $lista = array_values(array_filter($lista, static fn ($m) => $m['params'] === 1));
                $resp(['ok' => $erro === '', 'erro' => $erro, 'modelos' => $lista, 'padrao' => WA_MODELO_ALERTA['name']]);

            case 'criar_modelo':
                [$status, $erro] = waCriarModeloAlerta();
                if ($erro !== '') {
                    $resp(['ok' => false, 'erro' => $erro]);
                }
                // Já passa a usar: enquanto a Meta analisa, o aviso sai como texto livre
                gwnSalvarParam('alerta_modelo', WA_MODELO_ALERTA['name']);
                gwnSalvarParam('alerta_idioma', WA_MODELO_ALERTA['language']);
                $resp(['ok' => true, 'status' => $status, 'nome' => WA_MODELO_ALERTA['name'], 'idioma' => WA_MODELO_ALERTA['language']]);
        }
        $resp(['ok' => false, 'erro' => 'Ação desconhecida.']);
    } catch (Throwable $e) {
        error_log('[ACCESS POINTS] ' . $e->getMessage());
        $resp(['ok' => false, 'erro' => $e->getMessage()]);
    }
}

// ── Dados da tela (do banco: última coleta) ──────────────────────────────────
function apE($v): string { return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); }

$pdo        = dbPDO();
$cfg        = gwnConfig();
$config_ok  = gwnConfigurado();
$coletaEm   = gwnParam('coleta_em');
$ultimoErro = gwnParam('ultimo_erro');
$diag       = gwnParam('diagnostico');
$clientes   = json_decode(gwnParam('clientes', '[]'), true) ?: [];
$aps        = $pdo->query('SELECT * FROM GWN_AP ORDER BY GAP_NOME, GAP_MAC')->fetchAll();
$hoje       = date('Y-m-d');
$dias7      = date('Y-m-d', strtotime('-6 days'));

// Clientes por hora (24 h) para o mini gráfico de cada AP
$spark = [];
$st = $pdo->prepare('SELECT GAL_MAC, GAL_DATA_HORA, GAL_CLIENTES FROM GWN_AP_LEITURA
                    WHERE GAL_DATA_HORA >= ? ORDER BY GAL_DATA_HORA');
$st->execute([date('Y-m-d H:i:s', time() - 86400)]);
foreach ($st->fetchAll() as $r) {
    $spark[$r['GAL_MAC']][] = [strtotime($r['GAL_DATA_HORA']), (int) $r['GAL_CLIENTES']];
}

// Tráfego por dia (7 dias)
$usoDia = gwnUsoPorDia($dias7 . ' 00:00:00');

// Quedas: lista e tempo offline nos últimos 7 dias
$eventos = $pdo->query('SELECT * FROM GWN_AP_EVENTO ORDER BY GAE_INICIO DESC LIMIT 40')->fetchAll();
$ini7 = strtotime('-7 days');
$offline7 = [];
$quedas7  = 0;
$st = $pdo->prepare('SELECT GAE_MAC, GAE_INICIO, GAE_FIM FROM GWN_AP_EVENTO WHERE GAE_FIM IS NULL OR GAE_FIM >= ?');
$st->execute([date('Y-m-d H:i:s', $ini7)]);
foreach ($st->fetchAll() as $r) {
    $a = max($ini7, strtotime($r['GAE_INICIO']));
    $b = $r['GAE_FIM'] ? strtotime($r['GAE_FIM']) : time();
    $offline7[$r['GAE_MAC']] = ($offline7[$r['GAE_MAC']] ?? 0) + max(0, $b - $a);
    if (strtotime($r['GAE_INICIO']) >= $ini7) {
        $quedas7++;
    }
}
// Disponibilidade: só desde a primeira leitura do AP (nos 7 dias)
$primeira = [];
foreach ($pdo->query('SELECT GAL_MAC, MIN(GAL_DATA_HORA) D FROM GWN_AP_LEITURA GROUP BY GAL_MAC')->fetchAll() as $r) {
    $primeira[$r['GAL_MAC']] = max($ini7, strtotime($r['D']));
}
$disp = static function (string $mac) use ($primeira, $offline7): ?float {
    if (!isset($primeira[$mac])) {
        return null;
    }
    $janela = time() - $primeira[$mac];
    return $janela < 600 ? null : max(0.0, 100 - ($offline7[$mac] ?? 0) / $janela * 100);
};

$online   = count(array_filter($aps, fn ($a) => (int) $a['GAP_ONLINE'] === 1));
$totalCli = count($clientes);
$velha    = $coletaEm !== '' && time() - strtotime($coletaEm) > 15 * 60;

function apSpark(array $pts): string
{
    if (count($pts) < 2) {
        return '';
    }
    $w = 260; $h = 44;
    $t0 = time() - 86400; $max = max(1, max(array_column($pts, 1)));
    $xy = array_map(fn ($p) => round(max(0, $p[0] - $t0) / 86400 * $w, 1) . ',' . round($h - 3 - $p[1] / $max * ($h - 8), 1), $pts);
    $ult = end($pts);
    return '<svg class="ap-spark" viewBox="0 0 ' . $w . ' ' . $h . '" preserveAspectRatio="none" role="img" aria-label="Clientes nas últimas 24 horas, máximo ' . $max . '">'
         . '<polyline points="' . implode(' ', $xy) . '" fill="none" stroke="currentColor" stroke-width="1.6" vector-effect="non-scaling-stroke" stroke-linejoin="round"/>'
         . '</svg><div class="ap-spark-leg"><span>24 h atrás</span><span>máx. ' . $max . ' · agora ' . $ult[1] . '</span></div>';
}
?>
<!DOCTYPE html>
<html lang="pt-br" data-theme="<?= apE(dombagTema()) ?>">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Access Points | DOMBAG</title>
  <link rel="stylesheet" href="/public/css/unified_admin.css?v=20261210">
  <?php require_once $_SERVER['DOCUMENT_ROOT'] . '/shared/app_icone.php'; appHeadTags(); ?>
  <style>
    *, *::before, *::after { margin: 0; padding: 0; box-sizing: border-box; }
    body { font-family: 'Encode Sans', 'Segoe UI', system-ui, sans-serif; background: var(--blue-deep); color: var(--text-primary); overflow: hidden; height: 100vh; }
    .app-wrapper { display: flex; height: 100vh; overflow: hidden; }
    .main { flex: 1; display: flex; flex-direction: column; overflow: hidden; min-width: 0; }
    .topbar { padding: 14px 24px; border-bottom: 1px solid var(--border); display: flex; align-items: center; justify-content: space-between; background: var(--blue-mid); flex-shrink: 0; gap: 12px; }
    .page-title h1 { font-size: 17px; font-weight: 600; letter-spacing: -.2px; }
    .page-title p  { font-size: 11.5px; color: var(--text-muted); margin-top: 1px; }
    .content { flex: 1; min-height: 0; overflow-y: auto; padding: 24px; display: flex; flex-direction: column; gap: 18px; }
    /* Sem isto os painéis encolhem para caber na altura da tela (e cortam) em vez de rolar */
    .content > * { flex-shrink: 0; }

    .btn { display: inline-flex; align-items: center; gap: 7px; padding: 8px 14px; border-radius: 8px; border: 1px solid var(--border); background: var(--card-bg); color: var(--text-primary); font: inherit; font-size: 12.5px; font-weight: 600; cursor: pointer; min-height: 36px; }
    .btn:hover { background: var(--card-hover); }
    .btn-pri { background: var(--blue-accent); border-color: var(--blue-accent); color: #fff; }
    .btn-pri:hover { background: var(--blue-accent-hover); }
    .btn[disabled] { opacity: .6; cursor: default; }
    .btn .gira { animation: gira 1s linear infinite; }
    @keyframes gira { to { transform: rotate(360deg); } }

    .alert { border-radius: 8px; padding: 10px 16px; font-size: 12.5px; line-height: 1.45; }
    .alert-err  { background: rgba(239,68,68,.1); border: 1px solid rgba(239,68,68,.25); color: var(--red); }
    .alert-warn { background: rgba(245,158,11,.1); border: 1px solid rgba(245,158,11,.25); color: var(--amber); }
    .alert-info { background: rgba(12,183,242,.08); border: 1px solid rgba(12,183,242,.2); color: var(--text-primary); }

    /* KPIs */
    .kpis { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 14px; }
    .kpi { background: var(--card-bg); border: 1px solid var(--border); border-radius: var(--radius); padding: 14px 18px; }
    .kpi-l { font-size: 11px; color: var(--text-muted); font-weight: 600; text-transform: uppercase; letter-spacing: .6px; }
    .kpi-v { font-size: 24px; font-weight: 700; margin-top: 4px; font-variant-numeric: tabular-nums; }
    .kpi-v small { font-size: 13px; color: var(--text-muted); font-weight: 600; }
    .kpi-v.ok { color: var(--teal); } .kpi-v.ruim { color: var(--red); }

    /* Cards dos APs */
    .aps { display: grid; grid-template-columns: repeat(auto-fill, minmax(300px, 1fr)); gap: 14px; }
    .ap { background: var(--card-bg); border: 1px solid var(--border); border-radius: var(--radius); padding: 16px 18px; display: flex; flex-direction: column; gap: 12px; border-top: 3px solid var(--teal); }
    .ap.off { border-top-color: var(--red); }
    .ap-cab { display: flex; justify-content: space-between; align-items: flex-start; gap: 10px; }
    .ap-nome { font-size: 15px; font-weight: 700; }
    .ap-sub { font-size: 11.5px; color: var(--text-muted); margin-top: 2px; }
    .pill { display: inline-flex; align-items: center; gap: 6px; font-size: 11px; font-weight: 700; padding: 3px 10px; border-radius: 20px; white-space: nowrap; }
    .pill::before { content: ''; width: 7px; height: 7px; border-radius: 50%; background: currentColor; }
    .pill.on  { background: rgba(0,201,167,.12); color: var(--teal); }
    .pill.off { background: rgba(239,68,68,.12); color: var(--red); }
    .ap-estado { font-size: 13px; }
    .ap-estado b { font-variant-numeric: tabular-nums; }
    .ap-dados { display: grid; grid-template-columns: 1fr 1fr; gap: 8px 14px; }
    .ap-dados div { min-width: 0; }
    .ap-dados dt { font-size: 10.5px; color: var(--text-muted); text-transform: uppercase; letter-spacing: .5px; font-weight: 600; }
    .ap-dados dd { font-size: 13px; font-weight: 600; margin-top: 1px; font-variant-numeric: tabular-nums; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .ap-spark { width: 100%; height: 44px; color: var(--blue-light); display: block; }
    .ap-spark-leg { display: flex; justify-content: space-between; font-size: 10.5px; color: var(--text-muted); margin-top: 2px; }

    /* Painéis com tabela */
    .panel { background: var(--card-bg); border: 1px solid var(--border); border-radius: var(--radius); overflow: hidden; }
    .panel-head { padding: 12px 18px; border-bottom: 1px solid var(--border); display: flex; align-items: center; justify-content: space-between; gap: 12px; flex-wrap: wrap; }
    .panel-head h2 { font-size: 14px; font-weight: 600; }
    .panel-head p { font-size: 11.5px; color: var(--text-muted); }
    .count-badge { font-size: 11px; font-weight: 700; padding: 3px 10px; border-radius: 20px; background: rgba(12,183,242,.12); color: var(--blue-light); }
    .table-wrap { overflow-x: auto; max-height: 460px; overflow-y: auto; }
    .tab { width: 100%; border-collapse: collapse; }
    .tab th { padding: 9px 14px; text-align: left; font-size: 10px; font-weight: 700; color: var(--text-muted); letter-spacing: .7px; text-transform: uppercase; border-bottom: 1px solid var(--border); background: var(--tooltip-bg); position: sticky; top: 0; z-index: 1; white-space: nowrap; }
    .tab td { padding: 10px 14px; font-size: 13px; border-bottom: 1px solid var(--border); vertical-align: middle; }
    .tab tr:last-child td { border-bottom: none; }
    .tab .num { text-align: right; font-variant-numeric: tabular-nums; white-space: nowrap; }
    .tab .sub { font-size: 11px; color: var(--text-muted); }
    .vazio { padding: 28px 18px; text-align: center; color: var(--text-muted); font-size: 13px; }
    .sinal { font-weight: 700; font-variant-numeric: tabular-nums; }
    .sinal.bom { color: var(--teal); } .sinal.medio { color: var(--amber); } .sinal.fraco { color: var(--red); }
    .busca { padding: 7px 12px; border-radius: 8px; border: 1px solid var(--border); background: var(--blue-deep); color: var(--text-primary); font: inherit; font-size: 12.5px; min-width: 220px; min-height: 36px; }
    .tag { font-size: 10.5px; font-weight: 700; padding: 2px 8px; border-radius: 10px; background: rgba(122,144,176,.15); color: var(--text-muted); white-space: nowrap; }
    .tag.ok { background: rgba(0,201,167,.12); color: var(--teal); }
    .tag.err { background: rgba(239,68,68,.12); color: var(--red); }

    /* Configuração e diagnóstico */
    details.panel > summary { list-style: none; cursor: pointer; padding: 12px 18px; font-size: 14px; font-weight: 600; display: flex; justify-content: space-between; align-items: center; }
    details.panel > summary::-webkit-details-marker { display: none; }
    details.panel > summary::after { content: '▾'; color: var(--text-muted); transition: transform .15s; }
    details.panel[open] > summary::after { transform: rotate(180deg); }
    details.panel[open] > summary { border-bottom: 1px solid var(--border); }
    .cfg { padding: 16px 18px; display: grid; grid-template-columns: 1fr 1fr; gap: 14px 18px; }
    .cfg h3 { grid-column: 1 / -1; font-size: 12px; text-transform: uppercase; letter-spacing: .6px; color: var(--text-muted); margin-top: 4px; }
    .cfg label { display: flex; flex-direction: column; gap: 5px; font-size: 12px; font-weight: 600; }
    .cfg label.larga { grid-column: 1 / -1; }
    .modelo-linha { display: flex; gap: 8px; align-items: stretch; }
    .modelo-linha select { flex: 1; min-width: 0; }
    .modelo-linha .btn { white-space: nowrap; }
    .cfg input, .cfg select, .cfg textarea { padding: 8px 10px; border-radius: 8px; border: 1px solid var(--border); background: var(--blue-deep); color: var(--text-primary); font: inherit; font-size: 13px; font-weight: 400; min-height: 36px; }
    .cfg .ajuda { font-size: 11.5px; color: var(--text-muted); font-weight: 400; line-height: 1.45; }
    .cfg .ajuda code, .alert code { font-size: 11px; background: rgba(122,144,176,.15); padding: 1px 5px; border-radius: 4px; }
    .cfg .chk { flex-direction: row; align-items: center; gap: 6px; font-weight: 400; }
    .cfg-acoes { grid-column: 1 / -1; display: flex; gap: 10px; flex-wrap: wrap; align-items: center; }
    #cfgMsg { font-size: 12.5px; white-space: pre-line; }
    #cfgMsg.ok { color: var(--teal); } #cfgMsg.err { color: var(--red); }
    .diag { padding: 16px 18px; display: grid; gap: 10px; }
    .diag pre { background: var(--blue-deep); border: 1px solid var(--border); border-radius: 8px; padding: 12px; font-size: 11.5px; overflow: auto; max-height: 360px; white-space: pre; }

    @media (max-width: 900px) { .kpis { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
    @media (max-width: 768px) {
      body { overflow-x: hidden; overflow-y: auto; height: auto; }
      .app-wrapper { height: auto; min-height: 100vh; overflow: visible; }
      .main { height: auto; overflow: visible; padding-top: 52px; }
      .content { padding: 14px; overflow: visible; }
      .topbar { padding: 10px 14px; }
      .cfg { grid-template-columns: 1fr; }
      .table-wrap { max-height: none; }
      .busca { min-width: 0; width: 100%; }
    }
  </style>
</head>
<body>
<div class="app-wrapper">
  <?php include $_SERVER['DOCUMENT_ROOT'] . '/shared/sidebar.php'; ?>
  <div class="main">

    <header class="topbar">
      <div class="page-title">
        <h1>Access Points</h1>
        <p>GWN.Cloud<?= $coletaEm !== '' ? ' · última leitura ' . date('d/m H:i', strtotime($coletaEm)) : '' ?></p>
      </div>
      <?php if ($config_ok): ?>
      <button class="btn btn-pri" id="btnAtualizar" type="button" onclick="atualizar(true)">
        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 12a9 9 0 1 1-3-6.7L21 8"/><path d="M21 3v5h-5"/></svg>
        Atualizar
      </button>
      <?php endif; ?>
    </header>

    <div class="content">

      <?php if (!$config_ok): ?>
        <div class="alert alert-info">
          Para começar, no <b>GWN.Cloud</b> abra <b>Sistema → API Developer</b>, ligue o modo desenvolvedor e copie o <b>APP ID</b> e a <b>Secret Key</b> para a Configuração abaixo.
        </div>
      <?php endif; ?>
      <?php if ($ultimoErro !== ''): ?>
        <div class="alert alert-err"><b>Falha na última leitura:</b> <?= apE($ultimoErro) ?></div>
      <?php elseif ($velha): ?>
        <div class="alert alert-warn">A última leitura foi há mais de 15 minutos. Confira se o cron <code>cron/gwn_monitor.php</code> está agendado no cPanel; sem ele, os avisos de queda só saem com esta tela aberta.</div>
      <?php endif; ?>

      <?php if ($aps): ?>
      <div class="kpis">
        <div class="kpi"><div class="kpi-l">APs online</div><div class="kpi-v <?= $online === count($aps) ? 'ok' : 'ruim' ?>"><?= $online ?> <small>de <?= count($aps) ?></small></div></div>
        <div class="kpi"><div class="kpi-l">Clientes conectados</div><div class="kpi-v"><?= $totalCli ?></div></div>
        <div class="kpi"><div class="kpi-l">Quedas em 7 dias</div><div class="kpi-v <?= $quedas7 ? 'ruim' : 'ok' ?>"><?= $quedas7 ?></div></div>
        <div class="kpi"><div class="kpi-l">Tempo offline em 7 dias</div><div class="kpi-v"><?= apE(gwnDuracao(array_sum($offline7))) ?></div></div>
      </div>

      <div class="aps">
        <?php foreach ($aps as $a):
            $mac = $a['GAP_MAC'];
            $on  = (int) $a['GAP_ONLINE'] === 1;
            $desde = $a['GAP_STATUS_DESDE'] ? time() - strtotime($a['GAP_STATUS_DESDE']) : null;
            $usoHoje = $a['GAP_USO_HOJE'] !== null ? (int) $a['GAP_USO_HOJE'] : ($usoDia[$mac][$hoje] ?? null);
            $d = $disp($mac); ?>
        <div class="ap<?= $on ? '' : ' off' ?>">
          <div class="ap-cab">
            <div>
              <div class="ap-nome"><?= apE($a['GAP_NOME'] ?: $mac) ?></div>
              <div class="ap-sub"><?= apE(trim($a['GAP_MODELO'] . ($a['GAP_REDE'] !== '' ? ' · rede ' . $a['GAP_REDE'] : ''), ' ·')) ?: '&nbsp;' ?></div>
            </div>
            <span class="pill <?= $on ? 'on' : 'off' ?>"><?= $on ? 'Online' : 'Offline' ?></span>
          </div>
          <div class="ap-estado">
            <?php if ($on): ?>
              No ar há <b><?= apE(gwnDuracao($a['GAP_UPTIME'] !== null ? (int) $a['GAP_UPTIME'] : $desde)) ?></b>
            <?php else: ?>
              Fora do ar há <b><?= apE(gwnDuracao($desde)) ?></b><?= $a['GAP_ULTIMO_ONLINE'] ? ' · visto online em ' . date('d/m H:i', strtotime($a['GAP_ULTIMO_ONLINE'])) : '' ?>
            <?php endif; ?>
          </div>
          <dl class="ap-dados">
            <div><dt>IP</dt><dd><?= apE($a['GAP_IP'] ?: '—') ?></dd></div>
            <div><dt>Clientes</dt><dd><?= $on ? (int) $a['GAP_CLIENTES'] : '—' ?></dd></div>
            <div><dt>Uso hoje<?= $a['GAP_USO_HOJE'] === null ? ' (aprox.)' : '' ?></dt><dd><?= apE(gwnTamanho($usoHoje)) ?></dd></div>
            <div><dt>Disponib. 7 dias</dt><dd><?= $d === null ? '—' : apE(number_format($d, $d >= 99.95 || $d < 10 ? 0 : 1, ',', '.') . '%') ?></dd></div>
            <div><dt>MAC</dt><dd><?= apE($mac) ?></dd></div>
            <div><dt>Firmware</dt><dd><?= apE($a['GAP_FIRMWARE'] ?: '—') ?></dd></div>
          </dl>
          <div><?= apSpark($spark[$mac] ?? []) ?></div>
        </div>
        <?php endforeach; ?>
      </div>

      <div class="panel">
        <div class="panel-head">
          <div><h2>Clientes conectados</h2><p>Tablets, coletores e demais aparelhos na última leitura</p></div>
          <div style="display:flex;gap:10px;align-items:center;flex-wrap:wrap;">
            <input class="busca" id="buscaCli" type="search" placeholder="Buscar nome, IP, MAC ou AP" oninput="filtrarClientes(this.value)" aria-label="Buscar cliente">
            <span class="count-badge" id="contaCli"><?= $totalCli ?></span>
          </div>
        </div>
        <?php if (!$clientes): ?>
          <div class="vazio">Nenhum cliente conectado na última leitura.</div>
        <?php else: ?>
        <div class="table-wrap">
          <table class="tab tabela-cards" id="tabCli">
            <thead><tr>
              <th data-destaque="titulo">Dispositivo</th><th data-destaque>IP</th><th data-destaque>Access point</th>
              <th>Rede (SSID)</th><th class="num" data-destaque>Sinal</th><th class="num">Tráfego</th><th class="num">Conectado há</th>
            </tr></thead>
            <tbody>
            <?php foreach ($clientes as $c):
                $r = $c['rssi'];
                $cls = $r === null ? '' : ($r >= -60 ? 'bom' : ($r >= -70 ? 'medio' : 'fraco')); ?>
              <tr data-busca="<?= apE(mb_strtolower($c['nome'] . ' ' . $c['ip'] . ' ' . $c['mac'] . ' ' . $c['ap_nome'] . ' ' . $c['ssid'])) ?>">
                <td><div><?= apE($c['nome'] ?: 'Sem nome') ?></div><div class="sub"><?= apE($c['mac']) ?></div></td>
                <td><?= apE($c['ip'] ?: '—') ?></td>
                <td><?= apE($c['ap_nome'] ?: '—') ?></td>
                <td><?= $c['cabo'] ? '<span class="tag">cabo</span>' : apE($c['ssid'] ?: '—') ?></td>
                <td class="num"><?= $r === null ? '—' : '<span class="sinal ' . $cls . '">' . $r . ' dBm</span>' ?></td>
                <td class="num"><?= apE(gwnTamanho($c['bytes'] ?: null)) ?></td>
                <td class="num"><?= apE(gwnDuracao($c['conectado'])) ?></td>
              </tr>
            <?php endforeach; ?>
            </tbody>
          </table>
        </div>
        <?php endif; ?>
      </div>

      <div class="panel">
        <div class="panel-head"><div><h2>Tráfego por dia</h2><p>Últimos 7 dias, somando o que cada AP trafegou entre as leituras (aproximado)</p></div></div>
        <div class="table-wrap">
          <table class="tab tabela-cards">
            <thead><tr><th data-destaque="titulo">Access point</th>
              <?php for ($i = 6; $i >= 0; $i--): $dia = date('Y-m-d', strtotime("-{$i} days")); ?>
                <th class="num"<?= $i === 0 ? ' data-destaque' : '' ?>><?= $i === 0 ? 'Hoje' : date('d/m', strtotime($dia)) ?></th>
              <?php endfor; ?>
            </tr></thead>
            <tbody>
            <?php foreach ($aps as $a): ?>
              <tr><td><?= apE($a['GAP_NOME'] ?: $a['GAP_MAC']) ?></td>
              <?php for ($i = 6; $i >= 0; $i--): $dia = date('Y-m-d', strtotime("-{$i} days"));
                  $v = $usoDia[$a['GAP_MAC']][$dia] ?? null;
                  if ($i === 0 && $a['GAP_USO_HOJE'] !== null) { $v = (int) $a['GAP_USO_HOJE']; } ?>
                <td class="num"><?= apE(gwnTamanho($v)) ?></td>
              <?php endfor; ?>
              </tr>
            <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>

      <div class="panel">
        <div class="panel-head"><div><h2>Quedas</h2><p>Cada vez que um AP ficou offline (últimas 40)</p></div></div>
        <?php if (!$eventos): ?>
          <div class="vazio">Nenhuma queda registrada.</div>
        <?php else: ?>
        <div class="table-wrap">
          <table class="tab tabela-cards">
            <thead><tr><th data-destaque="titulo">Access point</th><th data-destaque>Caiu</th><th>Voltou</th><th class="num" data-destaque>Duração</th><th>Aviso no WhatsApp</th></tr></thead>
            <tbody>
            <?php foreach ($eventos as $ev):
                $dur = ($ev['GAE_FIM'] ? strtotime($ev['GAE_FIM']) : time()) - strtotime($ev['GAE_INICIO']); ?>
              <tr>
                <td><?= apE($ev['GAE_NOME']) ?></td>
                <td><?= date('d/m/Y H:i', strtotime($ev['GAE_INICIO'])) ?></td>
                <td><?= $ev['GAE_FIM'] ? date('d/m/Y H:i', strtotime($ev['GAE_FIM'])) : '<span class="tag err">ainda offline</span>' ?></td>
                <td class="num"><?= apE(gwnDuracao($dur)) ?></td>
                <td>
                  <?php if ($ev['GAE_ALERTA_ERRO'] !== ''): ?><span class="tag err" title="<?= apE($ev['GAE_ALERTA_ERRO']) ?>">falhou</span>
                  <?php elseif ((int) $ev['GAE_ALERTA_QUEDA']): ?><span class="tag ok">enviado<?= (int) $ev['GAE_ALERTA_VOLTA'] ? ' (queda e volta)' : '' ?></span>
                  <?php else: ?><span class="tag" title="Só avisa depois de <?= (int) $cfg['alerta_minutos'] ?> min offline, se houver número cadastrado">não enviado</span><?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
            </tbody>
          </table>
        </div>
        <?php endif; ?>
      </div>
      <?php elseif ($config_ok): ?>
        <div class="panel"><div class="vazio">Nenhum access point lido ainda. Clique em <b>Atualizar</b>.</div></div>
      <?php endif; ?>

      <details class="panel" id="cfgBox"<?= $config_ok ? '' : ' open' ?>>
        <summary>Configuração</summary>
        <form class="cfg" id="cfgForm" onsubmit="salvar(event)">
          <h3>Conexão com o GWN.Cloud</h3>
          <label>Servidor
            <select name="url">
              <?php $temUrl = false; foreach (GWN_SERVIDORES as $u => $rot): $temUrl = $temUrl || $u === $cfg['url']; ?>
                <option value="<?= apE($u) ?>"<?= $u === $cfg['url'] ? ' selected' : '' ?>><?= apE($rot) ?></option>
              <?php endforeach; if (!$temUrl): ?>
                <option value="<?= apE($cfg['url']) ?>" selected><?= apE($cfg['url']) ?></option>
              <?php endif; ?>
            </select>
            <span class="ajuda">O mesmo endereço em que você entra no painel do GWN.Cloud.</span>
          </label>
          <label>APP ID
            <input name="app_id" value="<?= apE($cfg['app_id']) ?>" autocomplete="off" spellcheck="false">
          </label>
          <label class="larga">Secret Key
            <input name="secret" type="password" autocomplete="new-password" placeholder="<?= $cfg['secret'] !== '' ? 'Atual: ' . apE(dombagMascarar($cfg['secret'])) . ' — em branco mantém' : 'Cole a Secret Key' ?>">
            <span class="ajuda">GWN.Cloud → Sistema → API Developer. Fica gravada criptografada no banco.</span>
            <?php if ($cfg['secret'] !== ''): ?><span class="chk ajuda"><input type="checkbox" name="limpar_secret" value="1" style="min-height:0"> Remover a Secret Key salva</span><?php endif; ?>
          </label>

          <h3>Aviso de queda no WhatsApp</h3>
          <label class="larga">Números que recebem o aviso
            <textarea name="alerta_numeros" rows="2" placeholder="5514999998888, 5514988887777"><?= apE(str_replace(',', ', ', $cfg['alerta_numeros'])) ?></textarea>
            <span class="ajuda">55 + DDD + número, separados por vírgula. Vazio = sem aviso (as quedas continuam registradas aqui).</span>
          </label>
          <label>Avisar depois de quantos minutos offline
            <input name="alerta_minutos" type="number" min="1" max="240" value="<?= (int) $cfg['alerta_minutos'] ?>">
            <span class="ajuda">Evita aviso por queda de poucos segundos. Quando o AP volta, sai um segundo aviso.</span>
          </label>
          <label>Modelo de mensagem
            <span class="modelo-linha">
              <select name="alerta_modelo" id="selModelo">
                <option value="">Sem modelo (texto livre)</option>
                <?php if ($cfg['alerta_modelo'] !== ''): ?>
                <option value="<?= apE($cfg['alerta_modelo']) ?>" data-idioma="<?= apE($cfg['alerta_idioma']) ?>" selected><?= apE($cfg['alerta_modelo'] . ' (' . $cfg['alerta_idioma'] . ')') ?></option>
                <?php endif; ?>
              </select>
              <button class="btn" type="button" id="btnCriarModelo" onclick="criarModelo(this)" hidden>Criar modelo de alerta</button>
            </span>
            <span class="ajuda" id="modeloInfo">Sem modelo, o WhatsApp só entrega se o número conversou com a empresa nas últimas 24 h. Com um modelo aprovado, o aviso chega sempre.</span>
          </label>
          <input type="hidden" name="alerta_idioma" value="<?= apE($cfg['alerta_idioma']) ?>">

          <div class="cfg-acoes">
            <button class="btn btn-pri" type="submit" id="btnSalvar">Salvar e testar conexão</button>
            <button class="btn" type="button" onclick="testarAviso(this)">Enviar aviso de teste</button>
            <span id="cfgMsg" role="status"></span>
          </div>
          <p class="ajuda" style="grid-column:1/-1">
            Para o aviso sair mesmo com esta tela fechada, agende no cPanel (Cron Jobs, a cada 5 minutos):<br>
            <code>/usr/local/bin/php ~/sistemadombag.com/cron/gwn_monitor.php &gt;/dev/null 2&gt;&amp;1</code>
          </p>
        </form>
      </details>

      <?php if ($diag !== ''): ?>
      <details class="panel">
        <summary>Diagnóstico</summary>
        <div class="diag">
          <p class="ajuda" style="font-size:12px;color:var(--text-muted)">Primeira linha de cada lista, como o GWN.Cloud devolveu na última leitura. Use para conferir os campos se algum dado aparecer vazio.</p>
          <pre><?= apE($diag) ?></pre>
        </div>
      </details>
      <?php endif; ?>

    </div>
  </div>
</div>

<script>
const CSRF = <?= json_encode($_SESSION['ap_csrf']) ?>;
const CONFIGURADO = <?= $config_ok ? 'true' : 'false' ?>;
const COLETA_EM = <?= json_encode($coletaEm) ?>;
const TEM_ERRO = <?= $ultimoErro !== '' ? 'true' : 'false' ?>;

async function post(dados) {
  const fd = new FormData();
  fd.append('csrf', CSRF);
  for (const [k, v] of Object.entries(dados)) fd.append(k, v);
  const r = await fetch(location.pathname, { method: 'POST', body: fd, credentials: 'same-origin' });
  return r.json();
}

let atualizando = false;
async function atualizar(manual) {
  if (atualizando) return;
  atualizando = true;
  const b = document.getElementById('btnAtualizar');
  if (b) { b.disabled = true; b.querySelector('svg').classList.add('gira'); }
  try {
    const r = await post({ acao: 'atualizar' });
    // Recarrega se houve leitura nova (ou falha a mostrar) e a pessoa não está mexendo na tela
    // (falha já exibida não recarrega, senão a tela entra em ciclo)
    const ocupado = !manual && (document.getElementById('cfgBox').open || document.getElementById('buscaCli')?.value);
    const novo = r.ok ? r.coleta_em !== COLETA_EM : !TEM_ERRO;
    if ((manual || novo) && !ocupado) location.reload();
  } catch (e) {
    if (manual) alert('Não foi possível atualizar: ' + e.message);
  } finally {
    atualizando = false;
    if (b) { b.disabled = false; b.querySelector('svg').classList.remove('gira'); }
  }
}

if (CONFIGURADO) {
  const idade = COLETA_EM ? (Date.now() - new Date(COLETA_EM.replace(' ', 'T')).getTime()) / 1000 : 9999;
  if (idade > 60) atualizar(false);
  setInterval(() => { if (document.visibilityState === 'visible') atualizar(false); }, 60000);
}

function filtrarClientes(q) {
  q = q.trim().toLowerCase();
  let n = 0;
  document.querySelectorAll('#tabCli tbody tr').forEach(tr => {
    const v = !q || tr.dataset.busca.includes(q);
    tr.hidden = !v;
    if (v) n++;
  });
  document.getElementById('contaCli').textContent = n;
}

function msg(texto, ok) {
  const m = document.getElementById('cfgMsg');
  m.textContent = texto;
  m.className = ok ? 'ok' : 'err';
}

async function salvar(ev) {
  ev.preventDefault();
  const b = document.getElementById('btnSalvar');
  b.disabled = true;
  msg('Salvando e lendo o GWN.Cloud…', true);
  try {
    const dados = Object.fromEntries(new FormData(ev.target).entries());
    const r = await post({ acao: 'salvar', ...dados });
    if (!r.ok) { msg(r.erro, false); return; }
    if (r.aviso) { msg('Salvo, mas a leitura falhou: ' + r.aviso, false); return; }
    msg('Salvo. Conexão OK.', true);
    setTimeout(() => location.reload(), 700);
  } catch (e) {
    msg('Erro: ' + e.message, false);
  } finally {
    b.disabled = false;
  }
}

// ── Modelo de mensagem: lista os modelos da conta (1 parâmetro) ──────────────
const STATUS_MODELO = { APPROVED: 'aprovado', PENDING: 'em análise na Meta', REJECTED: 'recusado', PAUSED: 'pausado', DISABLED: 'desativado', IN_APPEAL: 'em recurso' };
const selModelo = document.getElementById('selModelo');
let modelosCarregados = false;

function sincronizarIdioma() {
  const op = selModelo.selectedOptions[0];
  document.querySelector('#cfgForm [name="alerta_idioma"]').value = (op && op.dataset.idioma) || 'pt_BR';
  const info = document.getElementById('modeloInfo');
  if (!op || !op.value) {
    info.textContent = 'Sem modelo, o WhatsApp só entrega se o número conversou com a empresa nas últimas 24 h. Com um modelo aprovado, o aviso chega sempre.';
  } else if (op.dataset.status && op.dataset.status !== 'APPROVED') {
    info.textContent = 'Modelo ' + (STATUS_MODELO[op.dataset.status] || op.dataset.status.toLowerCase()) + '. Até ser aprovado, o aviso sai como texto livre (chega só dentro da janela de 24 h).';
  } else {
    info.textContent = op.dataset.corpo ? 'Texto do modelo: ' + op.dataset.corpo : 'O aviso vai no parâmetro do modelo e chega sempre.';
  }
}
selModelo.addEventListener('change', sincronizarIdioma);

async function carregarModelos() {
  if (modelosCarregados) return;
  modelosCarregados = true;
  const info = document.getElementById('modeloInfo');
  try {
    const r = await post({ acao: 'modelos' });
    if (!r.ok) { info.textContent = 'Não foi possível listar os modelos: ' + r.erro; modelosCarregados = false; return; }
    const atual = selModelo.value, idiomaAtual = selModelo.selectedOptions[0]?.dataset.idioma || '';
    selModelo.querySelectorAll('option:not([value=""])').forEach(o => o.remove());
    let achou = false;
    r.modelos.forEach(m => {
      const o = new Option(m.name + ' (' + m.language + ')' + (m.status !== 'APPROVED' ? ' — ' + (STATUS_MODELO[m.status] || m.status.toLowerCase()) : ''), m.name);
      o.dataset.idioma = m.language; o.dataset.status = m.status; o.dataset.corpo = m.corpo;
      if (m.name === atual && (!idiomaAtual || m.language === idiomaAtual)) { o.selected = true; achou = true; }
      selModelo.add(o);
    });
    if (atual && !achou) {
      // Salvo na tela, mas não existe na conta: mantém visível para a pessoa trocar
      const o = new Option(atual + ' — não existe na conta', atual);
      o.dataset.idioma = idiomaAtual || 'pt_BR'; o.dataset.status = 'INEXISTENTE'; o.selected = true;
      selModelo.add(o);
    }
    document.getElementById('btnCriarModelo').hidden = r.modelos.some(m => m.name === r.padrao);
    sincronizarIdioma();
  } catch (e) {
    info.textContent = 'Não foi possível listar os modelos: ' + e.message;
    modelosCarregados = false;
  }
}
document.getElementById('cfgBox').addEventListener('toggle', e => { if (e.target.open) carregarModelos(); });
if (document.getElementById('cfgBox').open) carregarModelos();

async function criarModelo(b) {
  b.disabled = true;
  msg('Criando o modelo na Meta…', true);
  try {
    const r = await post({ acao: 'criar_modelo' });
    if (!r.ok) { msg(r.erro, false); return; }
    msg(r.status === 'APPROVED'
      ? 'Modelo ' + r.nome + ' aprovado e selecionado.'
      : 'Modelo ' + r.nome + ' criado e selecionado. A Meta costuma aprovar em alguns minutos; até lá o aviso sai como texto livre.', true);
    modelosCarregados = false;
    await carregarModelos();
    for (const o of selModelo.options) { if (o.value === r.nome && o.dataset.idioma === r.idioma) o.selected = true; }
    sincronizarIdioma();
  } catch (e) {
    msg('Erro: ' + e.message, false);
  } finally {
    b.disabled = false;
  }
}

async function testarAviso(b) {
  b.disabled = true;
  msg('Enviando…', true);
  try {
    const r = await post({ acao: 'testar_alerta' });
    msg(r.ok ? 'Aviso de teste enviado. Confira o WhatsApp.' : r.erro, r.ok);
  } catch (e) {
    msg('Erro: ' + e.message, false);
  } finally {
    b.disabled = false;
  }
}
</script>
</body>
</html>
