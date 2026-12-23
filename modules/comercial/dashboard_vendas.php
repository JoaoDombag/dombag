<?php
declare(strict_types=1);
require_once $_SERVER['DOCUMENT_ROOT'] . '/config/config.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/modules/login/auth.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/modules/pcp/pcp_engine.php';
require_once __DIR__ . '/dashboard_vendas_dados.php';
require_once __DIR__ . '/dashboard_vendas_indicadores.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/shared/crm_dados.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/shared/crm_conectar_ui.php';

// ══════════════════════════════════════════════════════════════
//  DOMBAG — Dashboard de Vendas (/dashboard-vendas, menu Vendas)
//  Fonte: VENDAS, CLIENTES, REPRESENTANTES e VW_VENDAS do ERP Yzidro.
//  Critérios de cada número em dashboard_vendas_dados.php.
//  Usuário não administrador ligado a representante (Cadastro de Usuários,
//  grupo Representante; ver shared/representante.php) vê só os próprios pedidos.
//  Seção Indicadores do CRM (#indicadores): dashboard_vendas_indicadores.php,
//  com os dados importados do Yzidro (tabelas locais, ver /crm/importar).
//  Seção WhatsApp (#whatsapp): o vendedor conecta o próprio WhatsApp Business e vê
//  os últimos contatos, a busca do último contato e as conversas por dia, sem o
//  texto das mensagens. As conversas completas ficam no CRM, só do administrador.
// ══════════════════════════════════════════════════════════════

// ── WhatsApp do vendedor (CRM) ───────────────────────────────────────────────
if (empty($_SESSION['crm_csrf'])) {
    $_SESSION['crm_csrf'] = bin2hex(random_bytes(32));
}
$waAdmin = false;
$waAlvo  = ['uid' => usuCodigo(), 'admin' => false, 'nome' => '', 'vendedores' => []];
$waCon   = null;
$waErro  = '';
try {
    $waAdmin = crmEhAdmin(usuCodigo());
    crmConectarPost(usuCodigo(), $waAdmin);   // ações da conexão (AJAX); responde e encerra
    $waAlvo = crmAlvo(usuCodigo());           // o administrador escolhe o vendedor (?usu=)
    $waCon  = wcxConexao($waAlvo['uid']);
} catch (Throwable $ex) {
    error_log('[DASH VENDAS WA] ' . $ex->getMessage());
    $waErro = 'Não foi possível ler os dados do WhatsApp. Entre de novo no sistema e recarregue a página.';
}
$waWcx = $waCon && $waCon['WCX_STATUS'] !== 'nao_conectado' ? (int) $waCon['WCX_CODIGO'] : 0;
// Busca do último contato (AJAX): só nome, telefone, cliente e datas
if (isset($_GET['wa_busca'])) {
    header('Content-Type: application/json; charset=utf-8');
    $linhas = [];
    try {
        if ($waErro === '' && $waWcx) {
            $linhas = array_map('crmLinhaPainel', crmBuscarContato($waWcx, (string) $_GET['wa_busca']));
        }
    } catch (Throwable $ex) {
        error_log('[DASH VENDAS WA] busca: ' . $ex->getMessage());
        exit(json_encode(['ok' => false, 'msg' => 'Não foi possível buscar agora. Tente de novo.'], JSON_UNESCAPED_UNICODE));
    }
    exit(json_encode(['ok' => true, 'linhas' => $linhas], JSON_UNESCAPED_UNICODE));
}

function dvE($v): string
{
    return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
}
function dvMoeda(float $v): string
{
    return 'R$ ' . number_format($v, 2, ',', '.');
}
// R$ 1,2 mi / R$ 850 mil, para os números grandes dos cartões
function dvMoedaCurta(float $v): string
{
    $a = abs($v);
    if ($a >= 1e6) return 'R$ ' . number_format($v / 1e6, 2, ',', '.') . ' mi';
    if ($a >= 1e4) return 'R$ ' . number_format($v / 1e3, 0, ',', '.') . ' mil';
    return dvMoeda($v);
}
function dvNum(float $v): string
{
    return number_format($v, 0, ',', '.');
}
function dvData(string $ymd): string
{
    return date('d/m/Y', strtotime($ymd));
}
function dvVariacao(float $atual, float $anterior): string
{
    if ($anterior <= 0) return '';
    $p = ($atual - $anterior) / $anterior * 100;
    $cls = $p >= 0 ? 'up' : 'down';
    return '<span class="' . $cls . '">' . ($p >= 0 ? '▲' : '▼') . ' ' . number_format(abs($p), 0, ',', '.') . '%</span>';
}
function dvSanitizeDate(?string $v): string
{
    $d = DateTime::createFromFormat('Y-m-d', trim((string) $v));
    return $d ? $d->format('Y-m-d') : '';
}

// ── Período ──────────────────────────────────────────────────────────────────
$hoje = new DateTimeImmutable('today');
$ini  = dvSanitizeDate($_GET['data_ini'] ?? '') ?: $hoje->modify('first day of this month')->format('Y-m-d');
$fim  = dvSanitizeDate($_GET['data_fim'] ?? '') ?: $hoje->format('Y-m-d');
if ($ini > $fim) {
    [$ini, $fim] = [$fim, $ini];
}
$atalhos = [
    'Este mês'    => [$hoje->modify('first day of this month'), $hoje],
    'Mês passado' => [$hoje->modify('first day of last month'), $hoje->modify('last day of last month')],
    'Últimos 90 dias' => [$hoje->modify('-89 days'), $hoje],
    'Este ano'    => [$hoje->setDate((int) $hoje->format('Y'), 1, 1), $hoje],
];

// ── Quem é o usuário ─────────────────────────────────────────────────────────
$admin = false;
try {
    $st = dbPDO()->prepare('SELECT USU_ADMIN FROM USUARIOS WHERE USU_CODIGO = :c');
    $st->execute([':c' => usuCodigo()]);
    $admin = !empty($st->fetchColumn());
} catch (Throwable) {
}

$error = '';
$pg = pcpGetPG();
$dados = null;
$reSel = (int) ($_GET['re'] ?? 0);
$opcoesRe = [];
$soProprios = false;
$indF = null;   // filtro dos Indicadores do CRM (escopo igual ao do resto da página)

if (!$pg) {
    $error = 'Não foi possível conectar ao ERP. Tente de novo em instantes.';
    $indF = indDvFiltro($ini, $fim, $admin ? ((int) ($_GET['re'] ?? 0) > 0 ? [(int) $_GET['re']] : null) : []);
    indDvEndpoints($indF);   // sem o ERP não há como saber o representante: o vendedor não vê nada
} else {
    try {
        $meus = $admin ? [] : dvRepresentantesDoUsuario($pg, usuCodigo());
        if ($meus) {
            // Representante: só os próprios pedidos
            $soProprios = true;
            $opcoesRe = $meus;
            $codMeus = array_map(fn($r) => (int) $r['re_codigo'], $meus);
            $re = in_array($reSel, $codMeus, true) ? [$reSel] : $codMeus;
            if (!in_array($reSel, $codMeus, true)) $reSel = 0;
        } else {
            $opcoesRe = dvRepresentantesAtivos($pg);
            $re = $reSel > 0 ? [$reSel] : null;
        }
        $indF = indDvFiltro($ini, $fim, $re);
        indDvEndpoints($indF);   // ?ind_det= / ?ind_csv=: responde e encerra

        [$iniAnt, $fimAnt] = dvPeriodoAnterior($ini, $fim);
        $dados = [
            'vendido'    => dvVendido($pg, $ini, $fim, $re),
            'anterior'   => dvVendido($pg, $iniAnt, $fimAnt, $re),
            'finalizado' => dvFinalizado($pg, $ini, $fim, $re),
            'orcamentos' => dvOrcamentos($pg, $ini, $fim, $re),
            'carteira'   => dvCarteira($pg, $re),
            'serie'      => dvSerieMensal($pg, $fim, $re),
            'reps'       => dvPorRepresentante($pg, $ini, $fim, $re),
            'clientes'   => dvTopClientes($pg, $ini, $fim, $re),
            'tipo'       => dvPorTipo($pg, $ini, $fim, $re),
            'ant_label'  => dvData($iniAnt) . ' a ' . dvData($fimAnt),
        ];
    } catch (Throwable $e) {
        error_log('[DASH VENDAS] ' . $e->getMessage());
        $error = 'Não foi possível consultar as vendas no ERP. Tente de novo em instantes.';
        if ($indF === null) {
            $indF = indDvFiltro($ini, $fim, $admin ? null : []);
            indDvEndpoints($indF);
        }
    }
    if ($waWcx) {
        try {
            crmVincularContatos(dbPDO(), $pg, $waWcx);   // liga contato ↔ cliente do ERP pelo telefone
        } catch (Throwable $ex) {
            error_log('[DASH VENDAS WA] vínculo ERP: ' . $ex->getMessage());
        }
    }
    pg_close($pg);
}

$waResumo  = null;
$waUltimos = [];
if ($waWcx) {
    try {
        $waResumo  = crmResumoPeriodo($waWcx, $ini, $fim);
        $waUltimos = array_map('crmLinhaPainel', crmContatos($waWcx, '', false, 15));
    } catch (Throwable $ex) {
        error_log('[DASH VENDAS WA] ' . $ex->getMessage());
        $waErro = 'Não foi possível ler os dados do WhatsApp. Tente de novo em instantes.';
    }
}
$waOutro = $waAlvo['uid'] !== usuCodigo();

$v = $dados['vendido'] ?? ['pedidos' => 0, 'valor' => 0.0, 'clientes' => 0];
$ticket = $v['pedidos'] > 0 ? $v['valor'] / $v['pedidos'] : 0.0;
$totalReps = array_sum(array_map(fn($r) => (float) $r['valor'], $dados['reps'] ?? []));
$qsBase = fn(array $extra) => '/dashboard-vendas?' . http_build_query(array_filter(array_merge(['re' => $reSel ?: null, 'emp' => $indF['emp'] ?? null, 'funil' => $indF['funil'] ?? null, 'usu' => $waOutro ? $waAlvo['uid'] : null], $extra)));
$indOpcoes = ['empresas' => [], 'funis' => []];
try {
    $indOpcoes = indOpcoesFiltro(dbPDO());
} catch (Throwable) {
    // tabelas ainda não criadas: os filtros ficam de fora
}
?>
<!DOCTYPE html>
<html lang="pt-br" data-theme="<?= dvE(dombagTema()) ?>">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Dashboard de Vendas | DOMBAG</title>
<link rel="stylesheet" href="/public/css/unified_admin.css?v=20261210">
<?php require_once $_SERVER['DOCUMENT_ROOT'] . '/shared/app_icone.php'; appHeadTags(); ?>
<script src="https://cdnjs.cloudflare.com/ajax/libs/Chart.js/4.4.1/chart.umd.min.js"></script>
<?= crmConectarCss() ?>
<?= indDvCss() ?>
<style>
  /* Página rola inteira (o .content padrão é overflow:hidden) */
  .content { overflow-y: auto; overflow-x: hidden; }
  .content > * { flex-shrink: 0; }

  .dv-filtros {
    background: var(--card-bg); border: 1px solid var(--border); border-radius: var(--radius);
    padding: 14px 18px; margin-bottom: 18px;
    display: flex; flex-wrap: wrap; align-items: flex-end; gap: 14px;
  }
  .dv-campo { display: flex; flex-direction: column; gap: 6px; }
  .dv-campo label {
    font-size: 11px; font-weight: 600; text-transform: uppercase;
    letter-spacing: .05em; color: var(--text-muted);
  }
  .dv-campo input, .dv-campo select { height: 36px; padding: 0 10px; font-size: 12.5px; font-family: inherit; }
  .dv-campo select { min-width: 240px; }
  .dv-atalhos { display: flex; flex-wrap: wrap; gap: 6px; margin-left: auto; }
  .dv-atalho {
    font-size: 12px; font-weight: 600; padding: 7px 12px; border-radius: 999px;
    border: 1px solid var(--border); color: var(--text-muted); text-decoration: none;
  }
  .dv-atalho:hover { color: var(--text-primary); background: var(--card-hover); }
  .dv-atalho.ativo { color: var(--blue-light); border-color: var(--blue-light); }

  .dv-aviso { font-size: 12px; color: var(--text-muted); margin: -6px 0 16px; }
  .dv-ancoras { display: flex; flex-wrap: wrap; gap: 4px 14px; margin-top: 6px; font-size: 12.5px; }
  .dv-ancoras a { color: var(--blue-light); font-weight: 600; text-decoration: none; }
  .dv-ancoras a:hover { text-decoration: underline; }
  .dv-campo select.dv-sel-curto { min-width: 180px; }
  .kpi-value.dv-moeda { font-size: 26px; }

  .dv-grade { display: grid; grid-template-columns: minmax(0, 2fr) minmax(0, 1fr); gap: 16px; margin-bottom: 16px; }
  .dv-grade-2 { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 16px; margin-bottom: 16px; }
  .dv-grafico { height: 290px; padding: 14px 16px 10px; }
  .dv-sub { font-size: 11.5px; color: var(--text-muted); font-weight: 400; }

  .dv-tipos { padding: 14px 18px; display: flex; flex-direction: column; gap: 16px; }
  .dv-tipo-linha { display: flex; justify-content: space-between; align-items: baseline; gap: 8px; }
  .dv-tipo-nome { font-size: 13px; font-weight: 600; }
  .dv-tipo-val { font-size: 13px; font-weight: 700; }
  .dv-tipo-info { font-size: 11.5px; color: var(--text-muted); margin-top: 3px; }
  .dv-barra { height: 6px; border-radius: 3px; background: var(--border); overflow: hidden; margin-top: 6px; }
  .dv-barra span { display: block; height: 100%; border-radius: 3px; background: var(--blue-light); }
  .dv-barra.sacaria span { background: var(--teal); }
  .dv-barra.outros span { background: var(--amber); }

  .dv-tabela { width: 100%; border-collapse: collapse; font-size: 13px; }
  .dv-tabela th {
    text-align: left; font-size: 11px; font-weight: 600; text-transform: uppercase; letter-spacing: .04em;
    color: var(--text-muted); padding: 9px 14px; border-bottom: 1px solid var(--border);
  }
  .dv-tabela td { padding: 9px 14px; border-bottom: 1px solid var(--border); vertical-align: middle; }
  .dv-tabela tr:last-child td { border-bottom: none; }
  .dv-tabela .r { text-align: right; white-space: nowrap; }
  .dv-tabela .pos { width: 28px; color: var(--text-muted); font-weight: 600; }
  .dv-nome { font-weight: 500; }
  .dv-cidade { font-size: 11.5px; color: var(--text-muted); }
  .dv-part { display: flex; align-items: center; gap: 8px; justify-content: flex-end; }
  .dv-part .dv-barra { width: 70px; margin: 0; }
  .dv-vazio { padding: 28px 18px; text-align: center; color: var(--text-muted); font-size: 13px; }

  /* Seção WhatsApp */
  .dv-wa { margin-top: 8px; padding-top: 18px; border-top: 1px solid var(--border); }
  .dv-wa-topo { display: flex; flex-wrap: wrap; align-items: center; gap: 10px 16px; margin-bottom: 14px; }
  .dv-wa-titulo { font-size: 16px; font-weight: 700; margin: 0; display: flex; align-items: center; gap: 8px; }
  .dv-wa-titulo svg { color: #25d366; }
  .dv-wa-vend { margin-left: auto; display: flex; flex-wrap: wrap; align-items: center; gap: 8px; font-size: 12.5px; color: var(--text-muted); }
  .dv-wa-vend select { height: 36px; padding: 0 10px; font-size: 12.5px; font-family: inherit; min-width: 200px; }
  .dv-wa-busca { padding: 14px 16px 6px; }
  .dv-wa-busca input { width: 100%; height: 38px; padding: 0 12px; font-size: 13px; font-family: inherit; }
  .dv-wa-dica { font-size: 11.5px; color: var(--text-muted); padding: 6px 16px 12px; }
  .dv-wa-res { max-height: 290px; overflow-y: auto; }
  .dv-wa-tag { font-size: 10.5px; font-weight: 700; padding: 2px 8px; border-radius: 20px; background: rgba(0,201,167,.12); color: var(--teal); white-space: nowrap; }
  .dv-wa-tel { font-size: 11.5px; color: var(--text-muted); }

  @media (max-width: 1100px) {
    .dv-grade, .dv-grade-2 { grid-template-columns: 1fr; }
  }
  @media (max-width: 768px) {
    .dv-atalhos { margin-left: 0; }
    .dv-campo, .dv-campo select { min-width: 0; width: 100%; }
    .dv-wa-vend { margin-left: 0; width: 100%; }
    .dv-wa-vend select { flex: 1; min-width: 0; }
    .dv-tabela .esconde-cel { display: none; }
  }
</style>
</head>
<body>
<div class="app-wrapper">
  <?php include $_SERVER['DOCUMENT_ROOT'] . '/shared/sidebar.php'; ?>

  <div class="main">
    <header class="topbar">
      <div class="topbar-left">
        <div class="page-title">
          <h1>Dashboard de Vendas</h1>
          <p>Pedidos de venda do ERP no período, pela data de emissão. Valores de pedido, não de NF-e.<?= $soProprios ? ' Mostrando só os seus pedidos.' : '' ?></p>
          <nav class="dv-ancoras" aria-label="Seções"><a href="#vendas">Vendas</a><a href="#indicadores">Indicadores do CRM</a><a href="#whatsapp">WhatsApp</a></nav>
        </div>
      </div>
    </header>

    <div class="content">

      <form class="dv-filtros" method="get" action="/dashboard-vendas">
        <div class="dv-campo">
          <label for="data_ini">De</label>
          <input type="date" id="data_ini" name="data_ini" value="<?= dvE($ini) ?>">
        </div>
        <div class="dv-campo">
          <label for="data_fim">Até</label>
          <input type="date" id="data_fim" name="data_fim" value="<?= dvE($fim) ?>">
        </div>
        <?php if (!$soProprios || count($opcoesRe) > 1): ?>
        <div class="dv-campo">
          <label for="re">Representante</label>
          <select id="re" name="re">
            <option value=""><?= $soProprios ? 'Todos os meus' : 'Todos' ?></option>
            <?php foreach ($opcoesRe as $o): ?>
              <option value="<?= (int) $o['re_codigo'] ?>" <?= (int) $o['re_codigo'] === $reSel ? 'selected' : '' ?>><?= dvE($o['re_nome']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <?php endif; ?>
        <?php if (count($indOpcoes['empresas']) > 1): ?>
        <div class="dv-campo">
          <label for="emp">Empresa <span class="dv-sub">(indicadores do CRM)</span></label>
          <select id="emp" name="emp" class="dv-sel-curto">
            <option value="">Todas</option>
            <?php foreach ($indOpcoes['empresas'] as $o): ?>
              <option value="<?= (int) $o['id'] ?>" <?= (int) $o['id'] === ($indF['emp'] ?? 0) ? 'selected' : '' ?>><?= dvE($o['nome']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <?php endif; ?>
        <?php if ($indOpcoes['funis']): ?>
        <div class="dv-campo">
          <label for="funil">Funil <span class="dv-sub">(indicadores do CRM)</span></label>
          <select id="funil" name="funil" class="dv-sel-curto">
            <option value="">Todos</option>
            <?php foreach ($indOpcoes['funis'] as $o): ?>
              <option value="<?= (int) $o['id'] ?>" <?= (int) $o['id'] === ($indF['funil'] ?? 0) ? 'selected' : '' ?>><?= dvE(mb_convert_case(mb_strtolower((string) $o['nome']), MB_CASE_TITLE) ?: 'Funil ' . $o['id']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <?php endif; ?>
        <?php if ($waOutro): ?><input type="hidden" name="usu" value="<?= (int) $waAlvo['uid'] ?>"><?php endif; ?>
        <button type="submit" class="btn-refresh">Filtrar</button>
        <div class="dv-atalhos">
          <?php foreach ($atalhos as $nome => [$a, $b]):
              $ai = $a->format('Y-m-d'); $bf = $b->format('Y-m-d'); ?>
            <a class="dv-atalho<?= ($ai === $ini && $bf === $fim) ? ' ativo' : '' ?>"
               href="<?= dvE($qsBase(['data_ini' => $ai, 'data_fim' => $bf])) ?>"><?= dvE($nome) ?></a>
          <?php endforeach; ?>
        </div>
      </form>

      <?php if ($error !== ''): ?>
        <div class="alert-error"><?= dvE($error) ?></div>
      <?php else: ?>

      <div class="kpi-grid" id="vendas">
        <div class="kpi-card blue">
          <div class="kpi-header">
            <span class="kpi-label">Vendido no período</span>
            <div class="kpi-icon"><svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><line x1="12" y1="1" x2="12" y2="23"/><path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/></svg></div>
          </div>
          <div class="kpi-value dv-moeda" title="<?= dvE(dvMoeda($v['valor'])) ?>"><?= dvE(dvMoedaCurta($v['valor'])) ?></div>
          <div class="kpi-footer">
            <?= dvVariacao($v['valor'], $dados['anterior']['valor']) ?>
            <span title="<?= dvE($dados['ant_label']) ?>">antes: <?= dvE(dvMoedaCurta($dados['anterior']['valor'])) ?></span>
          </div>
        </div>

        <div class="kpi-card teal">
          <div class="kpi-header">
            <span class="kpi-label">Pedidos de venda</span>
            <div class="kpi-icon"><svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/></svg></div>
          </div>
          <div class="kpi-value"><?= dvNum($v['pedidos']) ?></div>
          <div class="kpi-footer">
            <?= dvVariacao($v['pedidos'], $dados['anterior']['pedidos']) ?>
            ticket médio <b><?= dvE(dvMoedaCurta($ticket)) ?></b>
          </div>
        </div>

        <div class="kpi-card blue">
          <div class="kpi-header">
            <span class="kpi-label">Clientes atendidos</span>
            <div class="kpi-icon"><svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg></div>
          </div>
          <div class="kpi-value"><?= dvNum($v['clientes']) ?></div>
          <div class="kpi-footer">
            <?= dvVariacao($v['clientes'], $dados['anterior']['clientes']) ?>
            antes: <?= dvNum($dados['anterior']['clientes']) ?>
          </div>
        </div>

        <div class="kpi-card teal">
          <div class="kpi-header">
            <span class="kpi-label">Pedidos finalizados</span>
            <div class="kpi-icon"><svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><rect x="1" y="3" width="15" height="13"/><polygon points="16 8 20 8 23 11 23 16 16 16 16 8"/><circle cx="5.5" cy="18.5" r="2.5"/><circle cx="18.5" cy="18.5" r="2.5"/></svg></div>
          </div>
          <div class="kpi-value dv-moeda" title="<?= dvE(dvMoeda($dados['finalizado']['valor'])) ?>"><?= dvE(dvMoedaCurta($dados['finalizado']['valor'])) ?></div>
          <div class="kpi-footer"><?= dvNum($dados['finalizado']['pedidos']) ?> pedidos saíram no período</div>
        </div>
      </div>

      <div class="kpi-strip">
        <div class="kpi-mini c-amber">
          <div class="kpi-mini-icon"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg></div>
          <div>
            <div class="kpi-mini-val" title="<?= dvE(dvMoeda($dados['carteira']['valor'])) ?>"><?= dvE(dvMoedaCurta($dados['carteira']['valor'])) ?></div>
            <div class="kpi-mini-lbl">Carteira em aberto · <?= dvNum($dados['carteira']['pedidos']) ?> pedidos</div>
          </div>
        </div>
        <div class="kpi-mini c-blue">
          <div class="kpi-mini-icon"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M12 20h9"/><path d="M16.5 3.5a2.12 2.12 0 0 1 3 3L7 19l-4 1 1-4Z"/></svg></div>
          <div>
            <div class="kpi-mini-val" title="<?= dvE(dvMoeda($dados['orcamentos']['valor'])) ?>"><?= dvNum($dados['orcamentos']['qtd']) ?></div>
            <div class="kpi-mini-lbl">Orçamentos emitidos · <?= dvE(dvMoedaCurta($dados['orcamentos']['valor'])) ?></div>
          </div>
        </div>
        <div class="kpi-mini c-blue">
          <div class="kpi-mini-icon"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M21 8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16Z"/></svg></div>
          <div>
            <div class="kpi-mini-val"><?= dvNum($dados['tipo']['Bag']['pecas']) ?></div>
            <div class="kpi-mini-lbl">Bags vendidos (peças)</div>
          </div>
        </div>
        <div class="kpi-mini c-teal">
          <div class="kpi-mini-icon"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><rect x="4" y="3" width="16" height="18" rx="2"/><line x1="8" y1="8" x2="16" y2="8"/></svg></div>
          <div>
            <div class="kpi-mini-val"><?= dvNum($dados['tipo']['Sacaria']['pecas']) ?></div>
            <div class="kpi-mini-lbl">Sacaria vendida (peças)</div>
          </div>
        </div>
      </div>
      <p class="dv-aviso">Comparação com o período anterior de mesmo tamanho (<?= dvE($dados['ant_label']) ?>). Carteira: pedidos de venda dos últimos 12 meses ainda não finalizados, sem filtro de período.</p>

      <div class="dv-grade">
        <div class="panel">
          <div class="panel-header">
            <span class="panel-title">Vendido x finalizado por mês <span class="dv-sub">· últimos 12 meses</span></span>
          </div>
          <div class="dv-grafico"><canvas id="dvGrafico" aria-label="Vendido e finalizado por mês"></canvas></div>
        </div>

        <div class="panel">
          <div class="panel-header"><span class="panel-title">Bag x Sacaria <span class="dv-sub">· itens vendidos no período</span></span></div>
          <?php
            $somaTipo = array_sum(array_column($dados['tipo'], 'valor'));
            $temTipo = false;
          ?>
          <div class="dv-tipos">
            <?php foreach ($dados['tipo'] as $nome => $t):
                if ($nome === 'Outros' && $t['valor'] == 0) continue;
                $temTipo = $temTipo || $t['valor'] != 0;
                $pct = $somaTipo > 0 ? $t['valor'] / $somaTipo * 100 : 0; ?>
              <div>
                <div class="dv-tipo-linha">
                  <span class="dv-tipo-nome"><?= dvE($nome) ?></span>
                  <span class="dv-tipo-val"><?= dvE(dvMoedaCurta($t['valor'])) ?></span>
                </div>
                <div class="dv-barra <?= strtolower($nome) ?>"><span style="width:<?= round($pct, 1) ?>%"></span></div>
                <div class="dv-tipo-info"><?= number_format($pct, 0, ',', '.') ?>% do valor · <?= dvNum($t['pecas']) ?> peças · <?= dvNum($t['pedidos']) ?> pedidos</div>
              </div>
            <?php endforeach; ?>
            <?php if (!$temTipo): ?><div class="dv-vazio">Nenhum item vendido no período.</div><?php endif; ?>
          </div>
        </div>
      </div>

      <div class="dv-grade-2">
        <div class="panel">
          <div class="panel-header"><span class="panel-title">Vendas por representante</span></div>
          <?php if (empty($dados['reps'])): ?>
            <div class="dv-vazio">Nenhum pedido de venda no período.</div>
          <?php else: ?>
          <div class="table-wrap">
            <table class="dv-tabela">
              <thead><tr><th>Representante</th><th class="r esconde-cel">Pedidos</th><th class="r esconde-cel">Clientes</th><th class="r">Vendido</th><th class="r">Participação</th></tr></thead>
              <tbody>
              <?php foreach ($dados['reps'] as $r):
                  $pct = $totalReps > 0 ? (float) $r['valor'] / $totalReps * 100 : 0; ?>
                <tr>
                  <td class="dv-nome"><?= dvE(mb_convert_case(mb_strtolower((string) $r['nome']), MB_CASE_TITLE)) ?></td>
                  <td class="r esconde-cel"><?= dvNum((float) $r['pedidos']) ?></td>
                  <td class="r esconde-cel"><?= dvNum((float) $r['clientes']) ?></td>
                  <td class="r" title="<?= dvE(dvMoeda((float) $r['valor'])) ?>"><?= dvE(dvMoedaCurta((float) $r['valor'])) ?></td>
                  <td class="r"><div class="dv-part"><div class="dv-barra"><span style="width:<?= round($pct, 1) ?>%"></span></div><?= number_format($pct, 0, ',', '.') ?>%</div></td>
                </tr>
              <?php endforeach; ?>
              </tbody>
            </table>
          </div>
          <?php endif; ?>
        </div>

        <div class="panel">
          <div class="panel-header"><span class="panel-title">Maiores clientes <span class="dv-sub">· 10 que mais compraram no período</span></span></div>
          <?php if (empty($dados['clientes'])): ?>
            <div class="dv-vazio">Nenhum pedido de venda no período.</div>
          <?php else: ?>
          <div class="table-wrap">
            <table class="dv-tabela">
              <thead><tr><th class="pos">#</th><th>Cliente</th><th class="r esconde-cel">Pedidos</th><th class="r">Vendido</th></tr></thead>
              <tbody>
              <?php foreach ($dados['clientes'] as $i => $c): ?>
                <tr>
                  <td class="pos"><?= $i + 1 ?></td>
                  <td><div class="dv-nome"><?= dvE($c['nome']) ?></div><?php if ($c['cidade'] !== ''): ?><div class="dv-cidade"><?= dvE($c['cidade']) ?></div><?php endif; ?></td>
                  <td class="r esconde-cel"><?= dvNum((float) $c['pedidos']) ?></td>
                  <td class="r" title="<?= dvE(dvMoeda((float) $c['valor'])) ?>"><?= dvE(dvMoedaCurta((float) $c['valor'])) ?></td>
                </tr>
              <?php endforeach; ?>
              </tbody>
            </table>
          </div>
          <?php endif; ?>
        </div>
      </div>

      <?php endif; ?>

      <?php if ($indF !== null): ?><?= indDvSecao($indF, $admin) ?><?php endif; ?>

      <section class="dv-wa" id="whatsapp">
        <div class="dv-wa-topo">
          <h2 class="dv-wa-titulo">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12 2a10 10 0 0 0-8.6 15.1L2 22l5-1.3A10 10 0 1 0 12 2Zm0 18.2c-1.5 0-3-.4-4.3-1.2l-.3-.2-3 .8.8-2.9-.2-.3A8.2 8.2 0 1 1 12 20.2Zm4.5-6.1c-.2-.1-1.5-.7-1.7-.8-.2-.1-.4-.1-.6.1l-.8 1c-.1.2-.3.2-.5.1a6.7 6.7 0 0 1-3.3-2.9c-.3-.4.2-.4.7-1.3.1-.2 0-.3 0-.4l-.8-1.8c-.2-.5-.4-.4-.6-.4h-.5a1 1 0 0 0-.7.3 3 3 0 0 0-.9 2.2 5.2 5.2 0 0 0 1.1 2.7 11.8 11.8 0 0 0 4.5 4c1.7.7 2.3.8 3.2.6.5-.1 1.5-.6 1.7-1.2.2-.6.2-1.1.2-1.2-.1-.1-.3-.2-.5-.3Z"/></svg>
            WhatsApp<?= $waOutro ? ' de ' . dvE($waAlvo['nome']) : '' ?>
            <span class="dv-sub">· <?= dvE(dvData($ini)) ?> a <?= dvE(dvData($fim)) ?></span>
          </h2>
          <?php if ($waAlvo['admin']): ?>
          <form class="dv-wa-vend" method="get" action="/dashboard-vendas#whatsapp">
            <input type="hidden" name="data_ini" value="<?= dvE($ini) ?>">
            <input type="hidden" name="data_fim" value="<?= dvE($fim) ?>">
            <?php if ($reSel): ?><input type="hidden" name="re" value="<?= (int) $reSel ?>"><?php endif; ?>
            <label for="wa-usu">Vendedor</label>
            <select id="wa-usu" name="usu" onchange="this.form.submit()">
              <option value="<?= usuCodigo() ?>"<?= !$waOutro ? ' selected' : '' ?>>Eu</option>
              <?php foreach ($waAlvo['vendedores'] as $vd): if ($vd['USU_CODIGO'] === usuCodigo()) continue; ?>
                <option value="<?= $vd['USU_CODIGO'] ?>"<?= $vd['USU_CODIGO'] === $waAlvo['uid'] ? ' selected' : '' ?>><?= dvE($vd['USU_NOME']) ?></option>
              <?php endforeach; ?>
            </select>
            <a class="btn-secondary" href="/crm?usu=<?= (int) $waAlvo['uid'] ?>">Abrir no CRM</a>
          </form>
          <?php endif; ?>
        </div>

        <?php if ($waErro !== ''): ?>
          <div class="alert-error"><?= dvE($waErro) ?></div>
        <?php else: ?>
          <?php if (!$waOutro): ?><?= crmConectarMeu(usuCodigo(), $waAdmin) ?><?php endif; ?>

          <?php if (!$waWcx): ?>
            <?php if ($waOutro): ?><div class="panel"><div class="dv-vazio">O WhatsApp deste vendedor ainda não está conectado.</div></div><?php endif; ?>
          <?php elseif ($waResumo): ?>
            <?php if ($waCon['WCX_STATUS'] !== 'conectado'): ?>
              <div class="alert-warn" style="margin-bottom:14px;">O WhatsApp está <b><?= dvE(wcxSituacao($waCon)[0]) ?></b>: novas mensagens não chegam. Os números abaixo vão até a desconexão.</div>
            <?php endif; ?>
            <div class="kpi-strip">
              <div class="kpi-mini c-teal"><div><div class="kpi-mini-val"><?= dvNum($waResumo['conversas']) ?></div><div class="kpi-mini-lbl">Conversas no período (contatos)</div></div></div>
              <div class="kpi-mini c-blue"><div><div class="kpi-mini-val"><?= dvNum($waResumo['recebidas']) ?></div><div class="kpi-mini-lbl">Mensagens recebidas</div></div></div>
              <div class="kpi-mini c-blue"><div><div class="kpi-mini-val"><?= dvNum($waResumo['enviadas']) ?></div><div class="kpi-mini-lbl">Mensagens enviadas</div></div></div>
              <div class="kpi-mini c-amber"><div><div class="kpi-mini-val"><?= dvNum($waResumo['contatos']) ?></div><div class="kpi-mini-lbl">Contatos no WhatsApp</div></div></div>
            </div>

            <div class="dv-grade">
              <div class="panel">
                <div class="panel-header"><span class="panel-title">Conversas por dia <span class="dv-sub">· contatos diferentes com mensagem no dia</span></span></div>
                <div class="dv-grafico"><canvas id="dvWaGrafico" aria-label="Conversas no WhatsApp por dia"></canvas></div>
              </div>
              <div class="panel">
                <div class="panel-header"><span class="panel-title">Último contato com…</span></div>
                <div class="dv-wa-busca"><input type="search" id="waBusca" placeholder="Número, nome do contato ou cliente" autocomplete="off" aria-label="Buscar o último contato"></div>
                <div class="dv-wa-dica" id="waDica">Digite ao menos 3 letras ou números. Com o DDD, o número é achado com ou sem o 9.</div>
                <div class="dv-wa-res table-wrap" id="waRes"></div>
              </div>
            </div>

            <div class="panel">
              <div class="panel-header"><span class="panel-title">Últimos contatos <span class="dv-sub">· 15 conversas mais recentes</span></span></div>
              <?php if (!$waUltimos): ?>
                <div class="dv-vazio">Nenhum contato ainda. Depois de conectar, os contatos e o histórico chegam aos poucos.</div>
              <?php else: ?>
              <div class="table-wrap">
                <table class="dv-tabela">
                  <thead><tr><th>Contato</th><th class="esconde-cel">Cliente no ERP</th><th class="r">Última mensagem</th><th class="r esconde-cel">Recebida</th><th class="r esconde-cel">Enviada</th></tr></thead>
                  <tbody>
                  <?php foreach ($waUltimos as $c): ?>
                    <tr>
                      <td><div class="dv-nome"><?php if ($waAlvo['admin']): ?><a href="/crm/conversas?usu=<?= (int) $waAlvo['uid'] ?>&amp;wct=<?= $c['wct'] ?>"><?= dvE($c['nome']) ?></a><?php else: ?><?= dvE($c['nome']) ?><?php endif; ?></div>
                        <div class="dv-wa-tel"><?= dvE($c['tel']) ?></div></td>
                      <td class="esconde-cel"><?= $c['cli'] ? '<span class="dv-wa-tag">' . $c['cli'] . '</span> ' . dvE($c['cli_nome']) : '<span class="dv-cidade">—</span>' ?></td>
                      <td class="r"><?= dvE($c['ult']) ?: '—' ?></td>
                      <td class="r esconde-cel"><?= dvE($c['entrada']) ?></td>
                      <td class="r esconde-cel"><?= dvE($c['saida']) ?></td>
                    </tr>
                  <?php endforeach; ?>
                  </tbody>
                </table>
              </div>
              <?php endif; ?>
            </div>
            <p class="dv-aviso" style="margin-top:10px;"><?= $waAlvo['admin'] ? 'Clique no contato para ler a conversa no CRM. O vendedor vê só os números e as datas, sem o texto das mensagens.' : 'Aqui aparecem só os números e as datas. O texto das conversas fica com o administrador.' ?></p>
          <?php endif; ?>
        <?php endif; ?>
      </section>
    </div><!-- /content -->
  </div><!-- /main -->
</div><!-- /app-wrapper -->

<?php if ($dados): ?>
<script>
(function () {
  const ctx = document.getElementById('dvGrafico');
  if (!ctx || typeof Chart === 'undefined') return;
  const serie = <?= json_encode($dados['serie'], JSON_UNESCAPED_UNICODE) ?>;
  const moeda = v => 'R$ ' + Number(v).toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  const curto = v => v >= 1e6 ? (v / 1e6).toLocaleString('pt-BR', { maximumFractionDigits: 1 }) + ' mi'
                   : v >= 1e3 ? Math.round(v / 1e3).toLocaleString('pt-BR') + ' mil' : v;
  new Chart(ctx, {
    type: 'bar',
    data: {
      labels: serie.labels,
      datasets: [
        { label: 'Vendido (emissão)', data: serie.vendido, backgroundColor: 'rgba(12,183,242,.55)', borderColor: '#0cb7f2', borderWidth: 1, borderRadius: 4 },
        { label: 'Finalizado (saída)', data: serie.finalizado, backgroundColor: 'rgba(0,201,167,.6)', borderColor: '#00c9a7', borderWidth: 1, borderRadius: 4 },
      ]
    },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      plugins: {
        legend: { labels: { color: dombagCor('--text-muted'), boxWidth: 12, font: { size: 11 } } },
        tooltip: { callbacks: { label: c => ' ' + c.dataset.label + ': ' + moeda(c.raw) } }
      },
      scales: {
        x: { grid: { color: dombagCor('--border') }, ticks: { color: dombagCor('--text-muted'), font: { size: 11 } } },
        y: { grid: { color: dombagCor('--border') }, ticks: { color: dombagCor('--text-muted'), font: { size: 11 }, callback: curto } }
      }
    }
  });
})();
</script>
<?php endif; ?>
<?php if ($waResumo): ?>
<script>
(function () {
  const dias = <?= json_encode($waResumo['dias']) ?>;
  const ctx = document.getElementById('dvWaGrafico');
  if (ctx && typeof Chart !== 'undefined') {
    const chaves = Object.keys(dias);
    new Chart(ctx, {
      type: 'bar',
      data: {
        labels: chaves.map(d => d.slice(8, 10) + '/' + d.slice(5, 7)),
        datasets: [{ label: 'Conversas', data: chaves.map(d => dias[d].conversas), backgroundColor: 'rgba(37,211,102,.55)', borderColor: '#25d366', borderWidth: 1, borderRadius: 4 }]
      },
      options: {
        responsive: true, maintainAspectRatio: false,
        plugins: {
          legend: { display: false },
          tooltip: { callbacks: {
            title: i => { const d = chaves[i[0].dataIndex]; return d.slice(8, 10) + '/' + d.slice(5, 7) + '/' + d.slice(0, 4); },
            label: c => ' ' + c.raw + (c.raw === 1 ? ' conversa' : ' conversas'),
            afterLabel: c => { const x = dias[chaves[c.dataIndex]]; return ' ' + x.recebidas + ' recebidas · ' + x.enviadas + ' enviadas'; }
          } }
        },
        scales: {
          x: { grid: { display: false }, ticks: { color: dombagCor('--text-muted'), font: { size: 11 }, maxRotation: 0, autoSkip: true } },
          y: { beginAtZero: true, grid: { color: dombagCor('--border') }, ticks: { color: dombagCor('--text-muted'), font: { size: 11 }, precision: 0 } }
        }
      }
    });
  }

  // Busca do último contato
  const inp = document.getElementById('waBusca'), res = document.getElementById('waRes'), dica = document.getElementById('waDica');
  if (!inp) return;
  const usu = <?= $waOutro ? (int) $waAlvo['uid'] : 0 ?>;
  const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  let tempo = null, seq = 0;
  inp.addEventListener('input', () => {
    clearTimeout(tempo);
    const q = inp.value.trim();
    if (q.length < 3) { res.innerHTML = ''; dica.textContent = 'Digite ao menos 3 letras ou números. Com o DDD, o número é achado com ou sem o 9.'; return; }
    tempo = setTimeout(async () => {
      const meu = ++seq;
      dica.textContent = 'Buscando…';
      try {
        const r = await fetch(location.pathname + '?' + new URLSearchParams({ wa_busca: q, ...(usu ? { usu } : {}) }));
        const j = await r.json();
        if (meu !== seq) return;
        if (!j.ok) { dica.textContent = j.msg || 'Não foi possível buscar.'; res.innerHTML = ''; return; }
        if (!j.linhas.length) { dica.textContent = 'Nenhum contato encontrado para "' + q + '".'; res.innerHTML = ''; return; }
        dica.textContent = j.linhas.length >= 20 ? 'Mostrando os 20 mais recentes. Refine a busca.' : j.linhas.length + (j.linhas.length === 1 ? ' contato encontrado.' : ' contatos encontrados.');
        res.innerHTML = '<table class="dv-tabela"><thead><tr><th>Contato</th><th class="r">Último contato</th></tr></thead><tbody>'
          + j.linhas.map(c => '<tr><td><div class="dv-nome">'
              + <?php if ($waAlvo['admin']): ?>'<a href="/crm/conversas?' + new URLSearchParams({ usu: usu || <?= usuCodigo() ?>, wct: c.wct }) + '">' + esc(c.nome) + '</a>'<?php else: ?>esc(c.nome)<?php endif; ?> + '</div>'
              + '<div class="dv-wa-tel">' + esc(c.tel) + (c.cli ? ' · <span class="dv-wa-tag">' + c.cli + '</span> ' + esc(c.cli_nome) : '') + '</div></td>'
              + '<td class="r"><div class="dv-nome">' + (esc(c.ult) || '—') + '</div>'
              + '<div class="dv-wa-tel">' + (c.entrada ? 'recebida ' + esc(c.entrada) : '') + (c.entrada && c.saida ? '<br>' : '') + (c.saida ? 'enviada ' + esc(c.saida) : '') + '</div></td></tr>').join('')
          + '</tbody></table>';
      } catch (e) {
        if (meu === seq) { dica.textContent = 'Não foi possível buscar agora. Tente de novo.'; res.innerHTML = ''; }
      }
    }, 350);
  });
})();
</script>
<?php endif; ?>
<?= crmConectarJs() ?>
<?= indDvJs() ?>
</body>
</html>
