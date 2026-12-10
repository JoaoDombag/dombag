<?php
declare(strict_types=1);
require_once $_SERVER['DOCUMENT_ROOT'] . '/config/config.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/modules/login/auth.php';
require_once __DIR__ . '/bi_individual_dados.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/shared/filtro_atividades.php';

// ══════════════════════════════════════════════════════════════
//  DOMBAG — BI Individual: total de bags prontos no dia (Análise) x meta
//  TOTAL da equipe, e ao lado a produção de cada funcionário na sua etapa
//  e unidade (bags ou sacarias), em painel para TV
//  Fonte: PostgreSQL ERP Yzidro (somente leitura) + meta local (MySQL)
// ══════════════════════════════════════════════════════════════

function biiEscape($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

// ── Dia selecionado no filtro (?data=YYYY-MM-DD). Padrão: hoje. ──────────────
function biiDia(): string
{
    $d = trim((string) ($_GET['data'] ?? ''));
    if ($d !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $d)) {
        $t = DateTime::createFromFormat('Y-m-d', $d);
        if ($t && $t->format('Y-m-d') === $d) {
            return $d;
        }
    }
    return date('Y-m-d');
}

function biiDiaLabel(string $dia): string
{
    return $dia === date('Y-m-d') ? 'HOJE' : date('d/m', strtotime($dia));
}

function biiBuildPayload($pg, PDO $pdo, string $dia): array
{
    return [
        'meta'          => biiFetchMeta($pdo),
        'funcionarios'  => biiFetchProducaoPorFuncionario($pg, $dia),
        'dia'           => $dia,
        'dia_label'     => biiDiaLabel($dia),
        'atualizado_em' => date('H:i:s'),
    ];
}

$pdo = dbPDO();
$pg  = dbPG();
$dia = biiDia();

// ── AJAX: salvar meta total do dia ─────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save_meta') {
    header('Content-Type: application/json; charset=utf-8');
    $valor = max(0.0, (float) str_replace(',', '.', (string) ($_POST['meta'] ?? '0')));
    try {
        biiSaveMeta($pdo, $valor);
        echo json_encode(['ok' => true, 'meta' => $valor]);
    } catch (Throwable $e) {
        echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
    }
    exit;
}

// ── AJAX: atualizar dados (polling em tempo real) ─────────────────────────────
if (($_GET['action'] ?? '') === 'refresh') {
    header('Content-Type: application/json; charset=utf-8');
    if (!$pg) {
        echo json_encode(['error' => 'Não foi possível conectar ao banco de dados do ERP (PostgreSQL).']);
        exit;
    }
    try {
        echo json_encode(biiBuildPayload($pg, $pdo, $dia), JSON_UNESCAPED_UNICODE);
    } catch (Throwable $e) {
        echo json_encode(['error' => $e->getMessage()]);
    }
    exit;
}

$error = '';
$payload = ['meta' => biiFetchMeta($pdo), 'funcionarios' => [], 'dia' => $dia, 'dia_label' => biiDiaLabel($dia), 'atualizado_em' => date('H:i:s')];
if (!$pg) {
    $error = 'Não foi possível conectar ao banco de dados do ERP (PostgreSQL).';
} else {
    try {
        $payload = biiBuildPayload($pg, $pdo, $dia);
    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
}
$listaAtividades = filtroAtividadesLista($pg);
?>
<!DOCTYPE html>
<html lang="pt-br" data-theme="escuro" data-tema-fixo>
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>BI Individual | DOMBAG</title>
<link rel="stylesheet" href="/public/css/unified_admin.css?v=20261210">
<?php require_once $_SERVER['DOCUMENT_ROOT'] . '/shared/app_icone.php'; appHeadTags(); ?>
<style>
  :root {
    --biz-bg: #0e1729;
    --biz-card: #172440;
    --biz-card2: #1f3156;
    --biz-border: rgba(255,255,255,.09);
    --biz-orange: #f0a638;
    --biz-teal: #22ffe4;
    --biz-teal-2: #12c9b4;
    --biz-blue: #0cb7f2;
    --biz-text: #eef2f8;
    --biz-muted: #93a5c4;
  }

  /* Painel de TV: #bizDashboard ocupa exatamente a área visível (JS:
     biApplyScale fixa largura/altura em px) e tudo dentro encolhe/cresce
     pra caber, sem rolagem nem corte. No celular vira página rolável. */
  .content { display: flex; align-items: flex-start; justify-content: center; overflow: hidden; min-width: 0; padding: 0; }
  @media (max-width: 768px) {
    .app-wrapper { height: 100vh !important; overflow: hidden !important; flex-direction: row !important; }
    .main { height: 100vh !important; overflow: hidden !important; }
    /* altura = o que sobra abaixo das barras (que podem ter 2-3 linhas) */
    .content { padding: 0 !important; overflow: hidden !important; height: auto !important; min-height: 0; flex: 1 1 auto !important; display: flex !important; }
  }

  #bizDashboard {
    display: flex; gap: 20px;
    background: var(--biz-bg);
    padding: 22px 24px; color: var(--biz-text); font-family: 'Encode Sans', 'Segoe UI', sans-serif;
    box-sizing: border-box; flex-shrink: 0; min-height: 0;
    /* fontes em cqw: relativas à largura do próprio painel (TV ou monitor) */
    container-type: inline-size;
  }

  .biz-card { background: var(--biz-card); border: 1px solid var(--biz-border); border-radius: 16px; padding: 18px 22px; box-shadow: 0 10px 24px -16px rgba(0,0,0,.5); min-width: 0; min-height: 0; display: flex; flex-direction: column; }
  .biz-card-head { display: flex; align-items: center; justify-content: space-between; gap: 10px; margin-bottom: 12px; padding-bottom: 10px; border-bottom: 1px solid var(--biz-border); flex: 0 0 auto; }
  .biz-card-head h2 { font-size: clamp(13px, 1cqw, 20px); font-weight: 800; letter-spacing: .05em; text-transform: uppercase; color: var(--biz-text); }
  .biz-count-badge { font-size: clamp(11px, .85cqw, 15px); font-weight: 800; padding: 3px 12px; border-radius: 20px; background: rgba(34,255,228,.18); color: var(--biz-teal); white-space: nowrap; }
  .biz-empty-msg { margin: auto; text-align: center; color: var(--biz-muted); font-size: clamp(13px, 1.2cqw, 20px); font-weight: 700; padding: 30px 0; }

  /* ══ Esquerda: TOTAL produzido x meta total ══════════════════════════════ */
  .biz-total { flex: 0 0 36%; }
  .biz-total.hit { border-color: rgba(12,183,242,.55); background: rgba(12,183,242,.09); box-shadow: 0 0 0 1px rgba(12,183,242,.3), 0 0 40px -10px rgba(12,183,242,.4); }
  .biz-ring-wrap { flex: 1 1 auto; min-height: 0; display: flex; padding: 4px 0; }
  .biz-ring-shape { margin: auto; aspect-ratio: 1 / 1; height: 100%; max-width: 100%; }
  .biz-ring-shape svg { width: 100%; height: 100%; display: block; overflow: visible; }
  .biz-total-foot { flex: 0 0 auto; text-align: center; }
  .biz-total-nums { font-size: clamp(14px, 1.3cqw, 24px); font-weight: 700; color: var(--biz-muted); }
  .biz-total-nums strong { font-size: clamp(34px, 4cqw, 76px); color: #fff; font-weight: 900; font-variant-numeric: tabular-nums; letter-spacing: -1px; }
  .biz-total-nums .meta { font-size: clamp(20px, 2cqw, 38px); color: var(--biz-text); font-weight: 800; }
  .biz-total-msg { margin-top: 6px; font-size: clamp(15px, 1.5cqw, 28px); font-weight: 800; color: var(--biz-text); }
  .biz-total.hit .biz-total-msg { color: var(--blue-light); }
  /* 3 indicadores sempre na mesma linha (grade de 3 colunas iguais) */
  .biz-total-stats { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 8px; margin-top: 12px; }
  .biz-stat { background: var(--biz-card2); border: 1px solid var(--biz-border); border-radius: 10px; padding: 8px 6px; min-width: 0; text-align: center; }
  .biz-stat b { display: block; font-size: clamp(18px, 1.7cqw, 32px); font-weight: 900; color: var(--biz-teal); font-variant-numeric: tabular-nums; line-height: 1.1; }
  .biz-stat span { display: block; font-size: clamp(9px, .75cqw, 14px); font-weight: 700; color: var(--biz-muted); text-transform: uppercase; letter-spacing: .03em; line-height: 1.2; }

  /* Meta total editável (lápis no cabeçalho do card) */
  .biz-head-right { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; justify-content: flex-end; }
  .biz-meta-btn { width: 26px; height: 26px; border-radius: 6px; border: 1px solid var(--biz-border); background: transparent; color: var(--biz-muted); cursor: pointer; display: flex; align-items: center; justify-content: center; flex-shrink: 0; }
  .biz-meta-btn:hover { background: rgba(255,255,255,.06); color: var(--biz-text); }
  .biz-meta-form { display: none; align-items: center; gap: 6px; }
  .biz-meta-form.open { display: flex; }
  .biz-meta-form input { width: 100px; background: var(--biz-card2); border: 1px solid var(--biz-border); border-radius: 6px; color: var(--biz-text); font: inherit; font-size: 13px; padding: 4px 8px; }
  .biz-meta-save, .biz-meta-cancel { font: inherit; font-size: 11px; font-weight: 700; padding: 5px 10px; border-radius: 6px; cursor: pointer; }
  .biz-meta-save { background: var(--biz-teal-2); color: #0e1729; border: 0; }
  .biz-meta-cancel { background: transparent; color: var(--biz-muted); border: 1px solid var(--biz-border); }
  body.biz-fs-fallback .biz-meta-btn, body.biz-fs-fallback .biz-meta-form { display: none !important; }

  /* ══ Direita: produção individual (uma linha por pessoa) ═════════════════ */
  .biz-ind { flex: 1 1 0; }
  /* As linhas dividem a altura do card igualmente (1fr); com muita gente
     a lista vira 2 colunas (JS define grid-template-columns). */
  .biz-ind-list { flex: 1 1 auto; min-height: 0; display: grid; grid-auto-rows: minmax(0, 1fr); gap: calc(8px * var(--biz-ind-esc, 1)) 18px; }
  .biz-ind-row { display: grid; grid-template-columns: minmax(0, 1fr) auto; align-items: center; align-content: center; gap: calc(4px * var(--biz-ind-esc, 1)) 16px;
                 background: var(--biz-card2); border: 1px solid var(--biz-border); border-radius: 10px; padding: calc(6px * var(--biz-ind-esc, 1)) 16px; min-height: 0; overflow: hidden; }
  .biz-ind-name { font-size: calc(clamp(14px, 1.35cqw, 26px) * var(--biz-ind-esc, 1)); font-weight: 800; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
  .biz-ind-qtd { grid-row: span 3; text-align: right; font-variant-numeric: tabular-nums; }
  .biz-ind-qtd b { display: block; font-size: calc(clamp(20px, 2.1cqw, 40px) * var(--biz-ind-esc, 1)); font-weight: 900; color: #fff; line-height: 1.05; }
  .biz-ind-qtd span { font-size: calc(clamp(10px, .85cqw, 15px) * var(--biz-ind-esc, 1)); font-weight: 700; color: var(--biz-muted); }
  .biz-ind-qtd span + span { display: block; }
  .biz-ind-bar { height: calc(clamp(6px, .55cqw, 11px) * var(--biz-ind-esc, 1)); background: rgba(255,255,255,.07); border-radius: 6px; overflow: hidden; }
  .biz-ind-fill { height: 100%; border-radius: 6px; background: linear-gradient(90deg, var(--biz-blue), var(--biz-teal)); transition: width .5s ease; }
  .biz-ind-op { display: flex; align-items: center; gap: 7px; min-width: 0; font-size: calc(clamp(11px, .95cqw, 17px) * var(--biz-ind-esc, 1)); font-weight: 700; color: var(--biz-teal); }
  .biz-ind-op > span:last-child { min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
  .biz-ind-op.off { color: var(--biz-muted); font-weight: 600; }

  /* ── Slides: uma atividade por vez, trocando sozinho ── */
  .biz-slide-titulo { color: var(--biz-teal); }
  .biz-slide-titulo:not(:empty)::before { content: '· '; color: var(--biz-muted); }
  .biz-slide-dots { display: flex; gap: 6px; }
  .biz-slide-dots button { width: 10px; height: 10px; padding: 0; border-radius: 50%; border: 0; cursor: pointer; background: rgba(255,255,255,.18); }
  .biz-slide-dots button.on { background: var(--biz-teal); }
  .biz-slide-trava { display: inline-flex; align-items: center; gap: 5px; font: inherit; font-size: clamp(11px, .8cqw, 14px); font-weight: 800; padding: 3px 10px; border-radius: 20px; cursor: pointer; border: 1px solid var(--biz-border); background: transparent; color: var(--biz-muted); }
  .biz-slide-trava:hover { color: var(--biz-text); }
  .biz-slide-trava.on { background: rgba(255,199,102,.16); border-color: rgba(255,199,102,.5); color: #ffc766; }
  .biz-slide-trava:focus-visible { outline: 2px solid var(--biz-teal); outline-offset: 2px; }
  .biz-slide-dots button:focus-visible { outline: 2px solid var(--biz-teal); outline-offset: 2px; }
  /* Barra fina embaixo da lista: quanto falta para a próxima atividade */
  .biz-slide-tempo { flex: 0 0 auto; height: 3px; margin-top: 8px; border-radius: 2px; background: rgba(255,255,255,.07); overflow: hidden; }
  .biz-slide-tempo > div { height: 100%; width: 0; background: var(--biz-teal); opacity: .6; }
  .biz-slide-tempo.corre > div { width: 100%; transition: width var(--biz-slide-ms, 12000ms) linear; }
  .biz-ind-list.entra { animation: bizSlideEntra .45s ease; }
  @keyframes bizSlideEntra { from { opacity: 0; transform: translateX(14px); } to { opacity: 1; transform: none; } }
  @media (prefers-reduced-motion: reduce) {
    .biz-ind-list.entra { animation: none; }
    .biz-slide-tempo.corre > div { transition: none; }
  }
  .biz-live-dot-sm { flex: 0 0 auto; width: 8px; height: 8px; border-radius: 50%; background: var(--biz-teal); animation: bizPulse 1.8s infinite; }

  /* ── Tela em pé ou estreita (retrato, tablet): o total vira uma faixa no
     topo — anel à esquerda, números à direita — e a lista ocupa o resto da
     altura. JS (biApplyScale) liga a classe bi-vertical pela proporção. ── */
  body.bi-vertical #bizDashboard { flex-direction: column; gap: 14px; }
  body.bi-vertical .biz-total { flex: 0 0 auto; display: grid; grid-template-columns: auto minmax(0, 1fr); column-gap: 24px; align-items: center; }
  body.bi-vertical .biz-total .biz-card-head { grid-column: 1 / -1; }
  body.bi-vertical .biz-ring-wrap { flex: none; width: clamp(130px, 24cqw, 300px); height: clamp(130px, 24cqw, 300px); padding: 0; }
  body.bi-vertical .biz-total-foot { text-align: left; }
  body.bi-vertical .biz-total-nums strong { font-size: clamp(32px, 6cqw, 70px); }
  body.bi-vertical .biz-total-msg { font-size: clamp(14px, 2.4cqw, 26px); }
  body.bi-vertical .biz-total-stats { max-width: 520px; }
  body.bi-vertical .biz-stat span { font-size: clamp(9px, 1.5cqw, 13px); }
  body.bi-vertical .biz-ind-name { font-size: calc(clamp(14px, 2.2cqw, 24px) * var(--biz-ind-esc, 1)); }
  body.bi-vertical .biz-ind-qtd b { font-size: calc(clamp(20px, 3.4cqw, 38px) * var(--biz-ind-esc, 1)); }
  body.bi-vertical .biz-ind-qtd span, body.bi-vertical .biz-ind-op { font-size: calc(clamp(11px, 1.6cqw, 16px) * var(--biz-ind-esc, 1)); }

  /* ── Topbar: quebra em 2 linhas assim que título + ações não cabem lado a
     lado (antes só no celular, e em tablet o título ficava sobre o "Ao vivo") ── */
  @media (max-width: 1200px) {
    .topbar { flex-wrap: wrap; row-gap: 8px; height: auto; }
    .topbar-left { min-width: 0; }
    .topbar-actions { flex-wrap: wrap; row-gap: 8px; }
  }
  .biz-btn-short { display: none; }
  @media (max-width: 768px) {
    .topbar { flex-wrap: wrap; row-gap: 8px; }
    .topbar-left { width: 100%; }
    .topbar-actions { width: 100%; flex-wrap: wrap; row-gap: 8px; column-gap: 8px; }
    .last-update { display: none; }
    .biz-date-filter { margin-left: auto; }
    .topbar-actions .btn-secondary { flex: 1 1 0; min-width: 0; justify-content: center; padding: 8px 10px; font-size: 12px; white-space: nowrap; overflow: hidden; }
    .biz-btn-long { display: none; }
    .biz-btn-short { display: inline; }
  }

  /* ── Celular (fora da tela cheia): página rolável, total em cima e a
     lista de pessoas embaixo. JS: biApplyScale liga a classe bi-mobile. ── */
  body.bi-mobile .content { overflow-y: auto !important; overflow-x: hidden !important; display: block !important; -webkit-overflow-scrolling: touch; }
  body.bi-mobile #bizDashboard { width: 100% !important; height: auto !important; flex-direction: column; padding: 12px; gap: 12px; }
  body.bi-mobile .biz-card { padding: 14px; }
  body.bi-mobile .biz-total, body.bi-mobile .biz-ind { flex: none; }
  body.bi-mobile .biz-ring-wrap { flex: none; }
  body.bi-mobile .biz-ring-shape { width: 190px; height: 190px; }
  body.bi-mobile .biz-total-nums strong { font-size: 36px; }
  /* Lista no celular: 1 coluna, linhas com altura do conteúdo. Os !important
     anulam o que o JS define pro painel de TV (linhas de altura fixa e fluxo
     por coluna) — sem isso as linhas ficavam com altura zero, empilhadas. */
  body.bi-mobile .biz-ind-list { grid-template-columns: 1fr !important; grid-template-rows: none !important; grid-auto-flow: row !important; grid-auto-rows: auto !important; --biz-ind-esc: 1 !important; flex: none; }
  body.bi-mobile .biz-ind-row { padding: 10px 12px; overflow: visible; }
  body.bi-mobile .biz-ind-name { font-size: 15px; }
  body.bi-mobile .biz-ind-qtd b { font-size: 24px; }
  body.bi-mobile .biz-ind-qtd span, body.bi-mobile .biz-ind-op { font-size: 12px; }
  body.bi-mobile .biz-total-msg { font-size: 15px; }
  body.bi-mobile .biz-stat b { font-size: 20px; }
  body.bi-mobile .biz-stat span { font-size: 9.5px; }

  .biz-fullscreen-btn { display: flex; align-items: center; gap: 7px; }
  /* Botão flutuante para sair da tela cheia quando o navegador não tem a API
     nativa (iPhone/fallback): a topbar some e não há Esc no celular. */
  .biz-fs-exit {
    display: none; position: fixed; top: 10px; right: 10px; z-index: 1000;
    width: 38px; height: 38px; border-radius: 50%; border: 1px solid rgba(255,255,255,.15);
    background: rgba(31,49,86,.75); color: #eef2f8; cursor: pointer;
    align-items: center; justify-content: center; opacity: .55;
  }
  .biz-fs-exit:hover, .biz-fs-exit:active { opacity: 1; }
  html:not(:fullscreen) body.biz-fs-fallback .biz-fs-exit { display: flex; }
  @media (max-width: 768px) { body.biz-fs-fallback .biz-fs-exit { display: flex; } }

  /* ── Topbar mais legível de longe (o painel fica numa TV) ── */
  .page-title h1 { font-size: 22px; font-weight: 800; }
  .page-title p { font-size: 14px; font-weight: 600; color: var(--biz-text); }
  .last-update { font-size: 14px; font-weight: 700; }

  /* ── Filtro de data discreto ── */
  .biz-date-filter { display: inline-flex; align-items: center; gap: 6px; font-size: 11px; color: var(--biz-muted); }
  .biz-date-filter input[type="date"] { background: var(--biz-card2); border: 1px solid var(--biz-border); border-radius: 8px; color: var(--biz-text); font: inherit; font-size: 12px; padding: 4px 8px; color-scheme: dark; }
  .biz-date-filter input[type="date"]:hover { border-color: rgba(34,255,228,.35); }
  .biz-date-nav { display: inline-flex; align-items: center; justify-content: center; width: 26px; height: 26px; background: var(--biz-card2); border: 1px solid var(--biz-border); border-radius: 8px; color: var(--biz-text); cursor: pointer; padding: 0; }
  .biz-date-nav:hover:not(:disabled) { border-color: rgba(34,255,228,.35); color: var(--biz-teal); }
  .biz-date-nav:disabled { opacity: .35; cursor: default; }
  .biz-date-reset { color: var(--biz-teal); text-decoration: none; font-weight: 600; }
  .biz-date-reset[hidden] { display: none; }

  /* ── Indicador "ao vivo" ── */
  .biz-live { display: inline-flex; align-items: center; gap: 6px; font-size: 13px; font-weight: 800; letter-spacing: .04em; text-transform: uppercase; color: var(--biz-teal); }
  .biz-live-dot { width: 7px; height: 7px; border-radius: 50%; background: var(--biz-teal); animation: bizPulse 1.8s infinite; }
  @keyframes bizPulse {
    0%   { box-shadow: 0 0 0 0 rgba(34,255,228,.55); }
    70%  { box-shadow: 0 0 0 7px rgba(34,255,228,0); }
    100% { box-shadow: 0 0 0 0 rgba(34,255,228,0); }
  }

  /* ── Tela cheia: esconde menus e barras, o painel ocupa a tela toda ── */
  html:fullscreen .sidebar, body.biz-fs-fallback .sidebar,
  html:fullscreen .topbar,  body.biz-fs-fallback .topbar { display: none !important; }
  html:fullscreen .mobile-topbar, body.biz-fs-fallback .mobile-topbar,
  html:fullscreen .mob-sub,       body.biz-fs-fallback .mob-sub,
  html:fullscreen .mob-scroll,    body.biz-fs-fallback .mob-scroll,
  html:fullscreen .mob-sub-backdrop, body.biz-fs-fallback .mob-sub-backdrop { display: none !important; }
  html:fullscreen .main, body.biz-fs-fallback .main { padding-top: 0 !important; }
  html:fullscreen .app-wrapper, body.biz-fs-fallback .app-wrapper { height: 100vh !important; overflow: hidden; }
  html:fullscreen .main,        body.biz-fs-fallback .main        { height: 100vh !important; overflow: hidden; }
  html:fullscreen .content,     body.biz-fs-fallback .content     { height: 100vh; padding: 0; align-items: center; overflow: hidden; }
</style>
</head>
<body>
<div class="app-wrapper">
  <?php include $_SERVER['DOCUMENT_ROOT'] . '/shared/sidebar.php'; ?>

  <div class="main">
    <header class="topbar">
      <div class="topbar-left">
        <div class="page-title">
          <h1>BI Individual</h1>
          <p>Bags produzidos (analisados) x meta do dia, e o que cada pessoa fez em cada atividade — atualização automática</p>
        </div>
      </div>
      <div class="topbar-actions">
        <span class="biz-live"><span class="biz-live-dot"></span>Ao vivo</span>
        <span class="biz-date-filter">
          <button type="button" class="biz-date-nav" id="biDataPrev" title="Dia anterior" aria-label="Dia anterior">
            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="15 18 9 12 15 6"/></svg>
          </button>
          <input type="date" id="biDataFiltro" value="<?= biiEscape($payload['dia']) ?>" max="<?= date('Y-m-d') ?>" title="Ver produção de outro dia">
          <button type="button" class="biz-date-nav" id="biDataNext" title="Próximo dia" aria-label="Próximo dia"<?= $dia === date('Y-m-d') ? ' disabled' : '' ?>>
            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="9 18 15 12 9 6"/></svg>
          </button>
          <a href="/pcp/bi-individual" class="biz-date-reset" id="biDataReset"<?= $dia === date('Y-m-d') ? ' hidden' : '' ?>>Hoje</a>
        </span>
        <?php filtroAtividadesRender($listaAtividades); ?>
        <span class="last-update">Atualizado às <span id="biUpdatedAt"><?= biiEscape($payload['atualizado_em']) ?></span></span>
        <a href="/pcp/bi" class="btn-secondary">
          <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"><rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/></svg>
          <span class="biz-btn-long">BI da Produção</span><span class="biz-btn-short">BI Produção</span>
        </a>
        <button type="button" class="btn-secondary biz-fullscreen-btn" id="biFullscreenBtn">
          <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M8 3H5a2 2 0 0 0-2 2v3"/><path d="M21 8V5a2 2 0 0 0-2-2h-3"/><path d="M3 16v3a2 2 0 0 0 2 2h3"/><path d="M16 21h3a2 2 0 0 0 2-2v-3"/></svg>
          <span id="biFullscreenLabel">Tela cheia</span>
        </button>
      </div>
    </header>

    <button type="button" class="biz-fs-exit" id="biFsExit" title="Sair da tela cheia" aria-label="Sair da tela cheia">
      <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M8 3v3a2 2 0 0 1-2 2H3"/><path d="M21 8h-3a2 2 0 0 1-2-2V3"/><path d="M3 16h3a2 2 0 0 1 2 2v3"/><path d="M16 21v-3a2 2 0 0 1 2-2h3"/></svg>
    </button>

    <div class="content">

      <?php if ($error !== ''): ?>
        <div class="alert-error">
          <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
          <?= biiEscape($error) ?>
        </div>
      <?php endif; ?>

      <div id="bizDashboard">

        <!-- Esquerda: total de bags produzidos no dia x meta total da equipe -->
        <div class="biz-card biz-total" id="biTotalCard">
          <div class="biz-card-head">
            <h2><span id="biTotalTitulo">Bags Produzidos</span> <span id="biDiaTitulo"><?= biiEscape($payload['dia_label']) ?></span></h2>
            <div class="biz-head-right">
              <button type="button" class="biz-meta-btn" id="biMetaEditBtn" title="Editar meta total do dia" aria-label="Editar meta total do dia">
                <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4 12.5-12.5z"/></svg>
              </button>
              <form class="biz-meta-form" id="biMetaForm">
                <input type="number" min="0" step="1" id="biMetaInput" value="<?= (int) $payload['meta'] ?>" title="Meta total de bags do dia">
                <button type="submit" class="biz-meta-save">Salvar</button>
                <button type="button" class="biz-meta-cancel" id="biMetaCancel">Cancelar</button>
              </form>
            </div>
          </div>
          <div class="biz-ring-wrap"><div class="biz-ring-shape"><svg id="biGaugeTotal"></svg></div></div>
          <div class="biz-total-foot">
            <div class="biz-total-nums"><strong id="biTotalQtd">0</strong><span id="biTotalMetaParte"> / <span class="meta" id="biMetaTxt">0</span></span> <span id="biTotalUn">bags</span></div>
            <div class="biz-total-msg" id="biTotalMsg"></div>
            <div class="biz-total-stats">
              <div class="biz-stat"><b id="biStatPessoas">0</b><span>pessoas</span></div>
              <div class="biz-stat"><b id="biStatAgora">0</b><span>produzindo agora</span></div>
              <div class="biz-stat"><b id="biStatOps">0</b><span>O.Ps no dia</span></div>
            </div>
          </div>
        </div>

        <!-- Direita: produção de cada pessoa (ranking), com a O.P ativa -->
        <div class="biz-card biz-ind">
          <div class="biz-card-head">
            <h2>Produção Individual <span class="biz-slide-titulo" id="biSlideTitulo"></span></h2>
            <div class="biz-head-right">
              <div class="biz-slide-dots" id="biSlideDots" aria-label="Atividades"></div>
              <button type="button" class="biz-slide-trava" id="biSlideTrava" aria-pressed="false" title="Travar nesta atividade"><svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/></svg><span>Travar</span></button>
              <span class="biz-count-badge" id="biFuncsCount">0</span>
            </div>
          </div>
          <div class="biz-ind-list" id="biIndList"></div>
          <div class="biz-slide-tempo" id="biSlideTempo" hidden><div></div></div>
        </div>

      </div>

    </div><!-- /content -->
  </div><!-- /main -->
</div><!-- /app-wrapper -->

<script>
function biFmt(n, casas) {
  return Number(n || 0).toLocaleString('pt-BR', { minimumFractionDigits: casas || 0, maximumFractionDigits: casas || 0 });
}
function biEsc(v) {
  return String(v ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
}
let biMetaAtual = <?= (float) $payload['meta'] ?>;
let biUltimosFuncs = [];
const biMqMobile = window.matchMedia('(max-width: 768px)');
function biIsKiosk() {
  return document.body.classList.contains('biz-fs-fallback') || !!biFsElement();
}
let biDiaLabel = <?= json_encode($payload['dia_label'], JSON_UNESCAPED_UNICODE) ?>;
const biDiaAtual = <?= json_encode($payload['dia']) ?>;

// ── Filtro de data: recarrega a página com ?data=YYYY-MM-DD (ou volta pra
// hoje). O padrão é sempre hoje — sem parâmetro na URL. ─────────────────────
const biDataInput = document.getElementById('biDataFiltro');
function biIrParaData(v) {
  const hoje = biDataInput ? biDataInput.max : '';
  window.location.href = (!v || v === hoje) ? '/pcp/bi-individual' : '/pcp/bi-individual?data=' + encodeURIComponent(v);
}
function biDeslocaDia(dias) {
  const d = new Date(biDiaAtual + 'T00:00:00');
  d.setDate(d.getDate() + dias);
  const iso = d.toISOString().slice(0, 10);
  if (biDataInput && iso > biDataInput.max) return; // não navega pro futuro
  biIrParaData(iso);
}
if (biDataInput) {
  biDataInput.addEventListener('change', () => biIrParaData(biDataInput.value));
}
document.getElementById('biDataPrev')?.addEventListener('click', () => biDeslocaDia(-1));
document.getElementById('biDataNext')?.addEventListener('click', () => biDeslocaDia(1));

// ── Anel de progresso do total: azul com brilho quando a equipe bate a meta ──
function biRenderGauge(svg, pct, hit, semMeta) {
  const clamped = Math.max(0, Math.min(100, pct));
  const r = 82, cx = 100, cy = 100, sw = 24;
  const circ = 2 * Math.PI * r;
  const dash = circ * (clamped / 100);
  const fg = clamped > 0
    ? `<circle cx="${cx}" cy="${cy}" r="${r}" fill="none" stroke="url(#biGradTotal)" stroke-width="${sw}"
         stroke-linecap="round" stroke-dasharray="${dash.toFixed(1)} ${(circ - dash).toFixed(1)}"
         transform="rotate(-90 ${cx} ${cy})" ${hit ? 'filter="url(#biGlowTotal)"' : ''}/>`
    : '';
  svg.setAttribute('viewBox', '0 0 200 200');
  svg.innerHTML = `
    <defs>
      <linearGradient id="biGradTotal" x1="0" y1="0" x2="1" y2="1">
        <stop offset="0%" stop-color="${hit ? '#0cb7f2' : '#0cb7f2'}"/>
        <stop offset="100%" stop-color="#22ffe4"/>
      </linearGradient>
      <filter id="biGlowTotal" x="-60%" y="-60%" width="220%" height="220%">
        <feGaussianBlur stdDeviation="5" result="blur"/>
        <feMerge><feMergeNode in="blur"/><feMergeNode in="SourceGraphic"/></feMerge>
      </filter>
    </defs>
    <circle cx="${cx}" cy="${cy}" r="${r}" fill="none" stroke="rgba(255,255,255,.08)" stroke-width="${sw}"/>
    ${fg}
    <text x="${cx}" y="${cy}" text-anchor="middle" dominant-baseline="central" fill="#eef2f8" font-size="${semMeta ? 22 : 46}" font-weight="900">${semMeta ? 'Defina a meta' : biFmt(pct, 0) + '%'}</text>
  `;
}

// ── Total do dia x meta total ────────────────────────────────────────────────
// Só bags prontos (Análise) entram no total: as outras etapas e a sacaria
// aparecem em cada pessoa, na sua unidade.
function biRenderTotal(funcs) {
  const sac = biTipo === 'SACARIA';
  document.getElementById('biTotalTitulo').textContent = sac ? 'Sacarias Prontas' : 'Bags Produzidos';
  document.getElementById('biTotalUn').textContent = sac ? 'sacarias cortadas' : 'bags';
  document.getElementById('biTotalMetaParte').hidden = sac;
  document.getElementById('biMetaEditBtn').hidden = sac;
  // Sacaria: pronta é a cortada (Corte); a meta do dia é de bags
  const total = sac
    ? funcs.reduce((s, f) => s + (f.atividades || []).filter(a => Number(a.atp) === BI_ATP_SAC_PRONTA).reduce((t, a) => t + Number(a.qtd || 0), 0), 0)
    : funcs.reduce((s, f) => s + Number(f.bag_pronto || 0), 0);
  const meta = sac ? 0 : biMetaAtual;
  const hit = meta > 0 && total >= meta;
  const pct = meta > 0 ? (total / meta) * 100 : 0;

  document.getElementById('biTotalCard').classList.toggle('hit', hit);
  biRenderGauge(document.getElementById('biGaugeTotal'), pct, hit, meta <= 0);
  document.getElementById('biTotalQtd').textContent = biFmt(total, 0);
  if (!biMetaForm.classList.contains('open')) {
    document.getElementById('biMetaTxt').textContent = meta > 0 ? biFmt(meta, 0) : '—';
  }
  document.getElementById('biTotalMsg').textContent = sac
    ? biResumoEtapas(funcs)
    : meta <= 0
    ? 'Clique no lápis para definir a meta do dia'
    : hit
      ? (total > meta ? `Meta batida — ${biFmt(total - meta, 0)} acima!` : 'Meta batida!')
      : `Faltam ${biFmt(meta - total, 0)} para a meta`;

  const ops = new Set();
  funcs.forEach(f => (f.atividades || []).forEach(a => (a.ops_detalhe || []).forEach(o => ops.add(o.op))));
  document.getElementById('biStatPessoas').textContent = funcs.length;
  document.getElementById('biStatAgora').textContent = funcs.filter(f => (f.atividades || []).some(a => a.em_producao)).length;
  document.getElementById('biStatOps').textContent = ops.size;
  return total;
}

// ── O.P ativa da pessoa (apontamento em aberto) — "O.P xxxx - cliente" ──────
function biFuncOpAtiva(f) {
  const ativas = (f.ops_detalhe || []).filter(o => o.em_producao);
  if (!ativas.length) {
    return '<div class="biz-ind-op off"><span>Nenhuma O.P ativa</span></div>';
  }
  const o = ativas[0];
  const mais = ativas.length > 1 ? ` (+${ativas.length - 1})` : '';
  return `<div class="biz-ind-op"><span class="biz-live-dot-sm"></span><span><strong>O.P ${o.op}</strong>${o.cliente ? ' - ' + biEsc(o.cliente) : ''}${mais}</span></div>`;
}

// ── Slides: uma atividade por vez (Impressão, Costura alça, Análise...) ─────
// Bag e sacaria são slides separados, pelo produto apontado (a Análise faz os
// dois: "Analisar big bag · Bag" e "Analisar big bag · Sacaria"). O slide é
// identificado por "atp-TIPO"; trava antiga ou ?atividade=7 (só o código)
// cai no primeiro slide daquela atividade, e ?atividade=7-SACARIA vai direto.
// Cada pessoa aparece no slide de cada atividade em que trabalhou, com a
// quantidade daquela atividade. Só a Análise é "produzido" (bag analisado);
// nas outras atividades o número é o que foi feito naquela etapa.
// Troca sozinho a cada BI_SLIDE_MS, a não ser que esteja travado numa
// atividade (botão no topo, ou ?atividade=CÓDIGO na URL para uma TV fixa).
// A atualização dos dados (15s) não reinicia a contagem nem troca o slide.
const BI_SLIDE_MS = 12000;
const BI_ATP_ANALISE = <?= (int) PROD_ATP_BAG_PRONTO ?>;
const BI_TRAVA_CHAVE = 'bii_trava_atividade';
const BI_ATP_SAC_PRONTA = <?= (int) PROD_ATP_SACARIA_PRONTA ?>;
const BI_PRODUTO = { BAG: 'Bag', SACARIA: 'Sacaria' };
function biChaveSlide(atp, tipo) { return atp + '-' + (tipo || ''); }
function biAtpDaChave(k) { return parseInt(String(k), 10); }

// Tipo: 'BAG', 'SACARIA' ou '' (os dois). Sai da caixa Atividades: com só
// atividades de sacaria marcadas, o total mostra as sacarias cortadas.
// ?tipo=bag|sacaria na URL fixa o tipo (links de TV antigos).
const BI_TIPO_URL = (function () {
  const t = (new URLSearchParams(location.search).get('tipo') || '').toUpperCase();
  return t === 'BAG' || t === 'SACARIA' ? t : '';
})();
let biTipo = BI_TIPO_URL;
function biCalculaTipo() {
  if (BI_TIPO_URL) return BI_TIPO_URL;
  const marcadas = (window.FiltroAtividades.lista || []).filter(a => window.FiltroAtividades.visivel(a.atp));
  return marcadas.length && marcadas.every(a => a.tipo === 'SACARIA') ? 'SACARIA' : '';
}

// Cada pessoa só com as atividades do tipo escolhido; quem não tem nenhuma sai
function biFiltraTipo(funcs) {
  if (!biTipo) return funcs;
  return funcs
    .map(f => Object.assign({}, f, { atividades: (f.atividades || []).filter(a => a.tipo === biTipo) }))
    .filter(f => f.atividades.length);
}

// "Impressão sacaria: 7.300 · Cortar sacaria: 0" — cada etapa na sua conta
function biResumoEtapas(funcs) {
  const porEtapa = new Map();
  funcs.forEach(f => (f.atividades || []).forEach(a => {
    const e = porEtapa.get(a.atp) || { etapa: a.etapa, ordem: Number(a.ordem), qtd: 0 };
    e.qtd += Number(a.qtd || 0);
    porEtapa.set(a.atp, e);
  }));
  const lista = [...porEtapa.values()].sort((x, y) => x.ordem - y.ordem);
  return lista.length ? lista.map(e => e.etapa + ': ' + biFmt(e.qtd, 0)).join(' · ') : 'Nenhuma sacaria apontada';
}

let biSlides = [];
let biSlideAtp = null;
let biSlideTimer = null;
let biTrava = null; // { atp, etapa } quando travado numa atividade

// Trava salva neste navegador; a URL (?atividade=7) tem prioridade
(function biLeTrava() {
  const daUrl = (new URLSearchParams(location.search).get('atividade') || '').trim().toUpperCase();
  if (biAtpDaChave(daUrl) > 0) {
    biTrava = { atp: daUrl, etapa: '' };
  } else {
    try { biTrava = JSON.parse(localStorage.getItem(BI_TRAVA_CHAVE) || 'null'); } catch (e) { biTrava = null; }
  }
  if (biTrava) biSlideAtp = String(biTrava.atp);
})();

function biSalvaTrava() {
  try {
    if (biTrava) localStorage.setItem(BI_TRAVA_CHAVE, JSON.stringify(biTrava));
    else localStorage.removeItem(BI_TRAVA_CHAVE);
  } catch (e) { /* sem armazenamento: vale só nesta tela */ }
}

function biMontaSlides(funcs) {
  const mapa = new Map();
  funcs.forEach(f => (f.atividades || []).forEach(a => {
    const k = biChaveSlide(a.atp, a.tipo);
    if (!mapa.has(k)) {
      mapa.set(k, { k: k, atp: Number(a.atp), tipo: a.tipo || '', etapa: a.etapa, unidade: a.unidade, ordem: Number(a.ordem), pessoas: [] });
    }
    const s = mapa.get(k), ja = s.pessoas.find(p => p.nome === f.nome);
    if (ja) { ja.qtd += Number(a.qtd || 0); ja.ops_detalhe = ja.ops_detalhe.concat(a.ops_detalhe || []); }
    else s.pessoas.push({ nome: f.nome, qtd: Number(a.qtd || 0), ops_detalhe: a.ops_detalhe || [] });
  }));
  const ordemTipo = { BAG: 0, SACARIA: 1 };
  const slides = [...mapa.values()].sort((x, y) => (x.ordem - y.ordem) || ((ordemTipo[x.tipo] ?? 2) - (ordemTipo[y.tipo] ?? 2)));
  slides.forEach(s => {
    s.pessoas.sort((x, y) => (y.qtd - x.qtd) || x.nome.localeCompare(y.nome));
    s.total = s.pessoas.reduce((t, p) => t + p.qtd, 0);
    s.titulo = s.etapa + (BI_PRODUTO[s.tipo] ? ' · ' + BI_PRODUTO[s.tipo] : '');
    // Só a Análise é produzido (bag ou sacaria analisados); nas outras etapas é o feito na etapa
    s.rotulo = s.atp === BI_ATP_ANALISE ? (s.tipo === 'SACARIA' ? 'sacarias analisadas' : 'bags analisados') : s.unidade + ' na etapa';
  });
  return slides;
}

// Chave "7-SACARIA" acha o slide exato; só "7" (trava antiga) acha o primeiro da atividade
function biSlideAtual() {
  const k = String(biSlideAtp);
  return biSlides.find(s => s.k === k) || (k.indexOf('-') < 0 ? biSlides.find(s => String(s.atp) === k) : null) || null;
}

// Caixa "Atividades" da topbar: só as marcadas viram slide. O total do dia
// (bags analisados x meta) não muda com ela.
function biFiltraAtividades(funcs) {
  return funcs
    .map(f => Object.assign({}, f, { atividades: (f.atividades || []).filter(a => window.FiltroAtividades.visivel(a.atp)) }))
    .filter(f => f.atividades.length);
}

function biRenderFuncs(todos) {
  biTipo = biCalculaTipo();
  const funcs = biFiltraTipo(todos);
  biRenderTotal(funcs);
  biSlides = biMontaSlides(biFiltraAtividades(funcs));
  // Travado numa atividade que foi desmarcada: solta a trava
  if (biTrava && !window.FiltroAtividades.visivel(biAtpDaChave(biTrava.atp))) {
    biTrava = null;
    biSalvaTrava();
    biSlideAtp = biSlides.length ? biSlides[0].k : null;
  }
  if (biTrava) {
    biSlideAtp = String(biTrava.atp);
    const s = biSlideAtual();
    if (s && biTrava.etapa !== s.titulo) { biTrava.etapa = s.titulo; biSalvaTrava(); }
  } else if (!biSlideAtual()) {
    biSlideAtp = biSlides.length ? biSlides[0].k : null;
  }
  biMostraSlide(false);
}

function biMostraTrava() {
  const btn = document.getElementById('biSlideTrava');
  btn.setAttribute('aria-pressed', biTrava ? 'true' : 'false');
  btn.classList.toggle('on', !!biTrava);
  btn.title = biTrava ? 'Destravar: voltar a passar as atividades' : 'Travar nesta atividade';
  btn.querySelector('span').textContent = biTrava ? 'Travado' : 'Travar';
  btn.hidden = !biTrava && biSlides.length < 1;
}

function biMostraSlide(trocou) {
  const list = document.getElementById('biIndList');
  const s = biSlideAtual();
  const idx = biSlides.indexOf(s);
  document.getElementById('biSlideTitulo').textContent = s ? s.titulo : (biTrava ? (biTrava.etapa || 'Atividade ' + biAtpDaChave(biTrava.atp)) : '');
  document.getElementById('biSlideDots').innerHTML = biSlides.length > 1 || biTrava
    ? biSlides.map((x, i) => `<button type="button" class="${i === idx ? 'on' : ''}" data-atp="${biEsc(x.k)}" title="${biEsc(x.titulo)}" aria-label="Mostrar ${biEsc(x.titulo)}"></button>`).join('')
    : '';
  document.getElementById('biSlideTempo').hidden = !!biTrava || biSlides.length < 2;
  biMostraTrava();

  if (!s) {
    document.getElementById('biFuncsCount').textContent = '0 pessoas';
    list.style.gridTemplateColumns = '1fr';
    list.style.gridTemplateRows = '';
    const quando = biDiaLabel === 'HOJE' ? 'hoje' : 'em ' + biEsc(biDiaLabel);
    list.innerHTML = biTrava
      ? `<div class="biz-empty-msg">Ninguém trabalhou nesta atividade ${quando}.</div>`
      : `<div class="biz-empty-msg">Ninguém produziu ${quando}.</div>`;
    return;
  }
  const n = s.pessoas.length;
  document.getElementById('biFuncsCount').textContent = `${n} ${n === 1 ? 'pessoa' : 'pessoas'} · ${biFmt(s.total, 0)} ${s.rotulo}`;
  // Barra proporcional a quem mais fez nesta atividade
  const maior = Math.max(1, ...s.pessoas.map(p => p.qtd));
  list.innerHTML = s.pessoas.map(p => {
    const part = s.total > 0 ? (p.qtd / s.total) * 100 : 0;
    return `
      <div class="biz-ind-row">
        <div class="biz-ind-name">${biEsc(p.nome)}</div>
        <div class="biz-ind-qtd"><b>${biFmt(p.qtd, 0)}</b><span>${biEsc(s.rotulo)} · ${biFmt(part, 0)}%</span></div>
        <div class="biz-ind-bar"><div class="biz-ind-fill" style="width:${(p.qtd / maior) * 100}%"></div></div>
        ${biFuncOpAtiva(p)}
      </div>`;
  }).join('');
  biAjustaLinhas(n);
  if (trocou) {
    list.classList.remove('entra');
    void list.offsetWidth; // reinicia a animação de entrada
    list.classList.add('entra');
  }
}

// Barra fina embaixo da lista: corre até a próxima troca
function biSlideTempoReinicia() {
  const barra = document.getElementById('biSlideTempo');
  barra.style.setProperty('--biz-slide-ms', BI_SLIDE_MS + 'ms');
  barra.classList.remove('corre');
  void barra.offsetWidth;
  barra.classList.add('corre');
}

function biSlideAgenda() {
  clearInterval(biSlideTimer);
  biSlideTimer = setInterval(biProximoSlide, BI_SLIDE_MS);
  biSlideTempoReinicia();
}

function biProximoSlide() {
  if (biTrava || biSlides.length < 2) return;
  const i = biSlides.indexOf(biSlideAtual());
  biSlideAtp = biSlides[(i + 1) % biSlides.length].k;
  biMostraSlide(true);
  biSlideTempoReinicia();
}

// Clicar numa bolinha vai direto para a atividade. Travado, a trava passa
// para a atividade escolhida; solto, recomeça a contagem.
document.getElementById('biSlideDots').addEventListener('click', e => {
  const b = e.target.closest('button[data-atp]');
  if (!b) return;
  biSlideAtp = b.dataset.atp;
  if (biTrava) {
    biTrava = { atp: biSlideAtp, etapa: (biSlideAtual() || {}).titulo || '' };
    biSalvaTrava();
  }
  biMostraSlide(true);
  if (!biTrava) biSlideAgenda();
});

// Travar / destravar na atividade que está na tela
document.getElementById('biSlideTrava').addEventListener('click', () => {
  if (biTrava) {
    biTrava = null;
    biSalvaTrava();
    if (!biSlideAtual()) biSlideAtp = biSlides.length ? biSlides[0].k : null;
    biMostraSlide(false);
    biSlideAgenda();
  } else if (biSlideAtual()) {
    biTrava = { atp: biSlideAtual().k, etapa: biSlideAtual().titulo };
    biSalvaTrava();
    clearInterval(biSlideTimer);
    biMostraSlide(false);
  }
});

// ── Grade da lista: colunas, escala e altura das linhas conforme o espaço ───
// Mais de 10 pessoas → 2 colunas (preenchidas coluna por coluna, pra ler o
// ranking de cima pra baixo). Nome e O.P nunca podem ser cortados: se não
// couberem, reduz a escala das fontes aos poucos, tentando também 2 colunas,
// até caber tudo sem rolagem. As linhas dividem a altura do card, mas nunca
// passam de ~110px: em tela alta (retrato) ou com pouca gente, sobra espaço
// embaixo em vez de linhas enormes e vazias. No celular o CSS ignora isto.
const BI_LINHA_MAX_H = 110;
const BI_ESCALA_MIN = 40; // %
function biGradeLista(list, cols, linhas, altura) {
  list.style.gridTemplateColumns = `repeat(${cols}, minmax(0, 1fr))`;
  list.style.gridTemplateRows = `repeat(${linhas}, ${altura})`;
  list.style.gridAutoFlow = cols > 1 ? 'column' : 'row';
}
function biListaCabe(list) {
  if (list.scrollHeight > list.clientHeight) return false;
  return ![...list.querySelectorAll('.biz-ind-name, .biz-ind-op > span:last-child')]
    .some(el => el.scrollWidth > el.clientWidth);
}
function biAjustaLinhas(n) {
  const list = document.getElementById('biIndList');
  if (!n) return;
  let cols = 2;
  procura:
  for (let esc = 100; esc >= BI_ESCALA_MIN; esc -= 5) {
    list.style.setProperty('--biz-ind-esc', esc / 100);
    for (cols = n > 10 ? 2 : 1; cols <= 2; cols++) {
      biGradeLista(list, cols, Math.ceil(n / cols), 'max-content');
      if (biListaCabe(list)) break procura;
    }
  }
  cols = Math.min(cols, 2);
  const linhas = Math.ceil(n / cols);
  const cabem = Math.floor((list.clientHeight || 0) / BI_LINHA_MAX_H);
  // Sobra altura: linhas de altura fixa (colunas equilibradas, espaço livre
  // embaixo). Senão: dividem a altura igualmente.
  biGradeLista(list, cols, linhas, cabem > linhas ? `${BI_LINHA_MAX_H}px` : 'minmax(0, 1fr)');
}

// ── Editar meta total (lápis no card do total) ───────────────────────────────
const biMetaForm = document.getElementById('biMetaForm');
const biMetaInput = document.getElementById('biMetaInput');
document.getElementById('biMetaEditBtn').addEventListener('click', () => {
  biMetaInput.value = Math.round(biMetaAtual);
  biMetaForm.classList.add('open');
  biMetaInput.focus();
  biMetaInput.select();
});
document.getElementById('biMetaCancel').addEventListener('click', () => {
  biMetaForm.classList.remove('open');
});
biMetaForm.addEventListener('submit', (e) => {
  e.preventDefault();
  const valor = Math.max(0, Number(biMetaInput.value || 0));
  fetch('', {
    method: 'POST',
    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
    body: 'action=save_meta&meta=' + encodeURIComponent(valor),
  })
    .then(r => r.json())
    .then(data => {
      biMetaForm.classList.remove('open');
      if (data.ok) {
        biMetaAtual = Number(data.meta);
        biRenderFuncs(biUltimosFuncs);
      }
    })
    .catch(() => { biMetaForm.classList.remove('open'); });
});

// ── Ajusta #bizDashboard ao espaço real de .content: no celular vira página
// rolável; no resto (inclusive tela cheia/TV) ocupa exatamente a área visível.
function biApplyScale() {
  const stage = document.getElementById('bizDashboard');
  const wrap = stage.parentElement; // .content
  const availW = wrap.clientWidth;
  const availH = wrap.clientHeight;
  if (!availW || !availH) return;

  // Celular fora da tela cheia (não zera o scroll — a atualização a cada 15s
  // não pode pular pro topo).
  const mobile = !biIsKiosk() && biMqMobile.matches;
  document.body.classList.toggle('bi-mobile', mobile);
  if (mobile) {
    document.body.classList.remove('bi-vertical');
    stage.style.width = '';
    stage.style.height = '';
    return;
  }
  // Tela em pé (retrato) ou estreita: total numa faixa no topo, lista embaixo
  document.body.classList.toggle('bi-vertical', availH > availW * 0.85 || availW < 900);
  stage.style.width = availW + 'px';
  stage.style.height = availH + 'px';
  wrap.scrollTop = 0;
  // A altura da lista mudou junto com o painel: recalcula as linhas
  biAjustaLinhas((biSlideAtual() || { pessoas: [] }).pessoas.length);
}
window.addEventListener('resize', biApplyScale);
biMqMobile.addEventListener('change', biApplyScale);
// Abrir ou recolher o menu lateral muda a área do painel sem redimensionar a janela
new ResizeObserver(() => requestAnimationFrame(biApplyScale)).observe(document.querySelector('.content'));

function biRenderAll(data) {
  biMetaAtual = Number(data.meta || 0);
  if (data.dia_label) biDiaLabel = data.dia_label;
  biUltimosFuncs = data.funcionarios || [];
  biRenderFuncs(biUltimosFuncs);
  const upd = document.getElementById('biUpdatedAt');
  if (upd) upd.textContent = data.atualizado_em || '';
  biApplyScale();
}

const BI_INITIAL = <?= json_encode($payload, JSON_UNESCAPED_UNICODE) ?>;
biRenderAll(BI_INITIAL);
if (!biTrava) biSlideAgenda();

window.FiltroAtividades.aoMudar(() => {
  const travado = !!biTrava;
  biRenderFuncs(biUltimosFuncs);
  biMostraSlide(true);
  if (travado && !biTrava) biSlideAgenda();
});

// ── Atualização periódica (tempo real) ────────────────────────────────────────
function biRefresh() {
  fetch('?action=refresh&data=' + encodeURIComponent(biDiaAtual), { headers: { 'X-Requested-With': 'XMLHttpRequest' } })
    .then(r => r.json())
    .then(data => {
      if (data.error) return;
      biRenderAll(data);
    })
    .catch(() => {});
}
setInterval(biRefresh, 15000);

// ── Tela cheia (Fullscreen API + fallback via classe CSS, pra funcionar
// mesmo se o navegador bloquear a API nativa) ───────────────────────────────
const biFsBtn = document.getElementById('biFullscreenBtn');
const biFsLabel = document.getElementById('biFullscreenLabel');

function biFsElement() {
  return document.fullscreenElement || document.webkitFullscreenElement || document.msFullscreenElement || null;
}
function biRequestFs(el) {
  const fn = el.requestFullscreen || el.webkitRequestFullscreen || el.msRequestFullscreen;
  return fn ? fn.call(el) : Promise.reject(new Error('Fullscreen API indisponível'));
}
function biExitFs() {
  const fn = document.exitFullscreen || document.webkitExitFullscreen || document.msExitFullscreen;
  return fn ? fn.call(document) : Promise.reject(new Error('Fullscreen API indisponível'));
}
function biSetFsState(active) {
  document.body.classList.toggle('biz-fs-fallback', active);
  biFsLabel.textContent = active ? 'Sair da tela cheia' : 'Tela cheia';
  requestAnimationFrame(biApplyScale);
  // A animação da tela cheia do sistema pode demorar mais que um frame
  setTimeout(biApplyScale, 300);
}

biFsBtn.addEventListener('click', () => {
  const active = document.body.classList.contains('biz-fs-fallback');
  if (!active) {
    biSetFsState(true);
    biRequestFs(document.documentElement).catch(() => {});
  } else {
    biSetFsState(false);
    if (biFsElement()) biExitFs().catch(() => {});
  }
});
document.getElementById('biFsExit').addEventListener('click', () => {
  biSetFsState(false);
  if (biFsElement()) biExitFs().catch(() => {});
});
['fullscreenchange', 'webkitfullscreenchange', 'MSFullscreenChange'].forEach(ev => {
  document.addEventListener(ev, () => {
    if (!biFsElement()) {
      biSetFsState(false);
    } else {
      requestAnimationFrame(biApplyScale);
    }
  });
});
</script>
</body>
</html>
