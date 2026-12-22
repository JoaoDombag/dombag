<?php
declare(strict_types=1);
require_once $_SERVER['DOCUMENT_ROOT'] . '/config/config.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/modules/login/auth.php';
require_once __DIR__ . '/bi_producao_dados.php';
require_once dirname(__DIR__) . '/dashboard/dashboard_widgets.php';

// ══════════════════════════════════════════════════════════════════════
//  DOMBAG — BI da Produção (/pcp/bi)
//  Painel ao vivo para TV ou monitor: cabe inteiro na tela, sem rolagem, e
//  se atualiza a cada 15 segundos. Feito de blocos (BIP_BLOCOS em
//  bi_producao_dados.php; desenho de cada um em public/js/bi_producao.js).
//  Cada pessoa escolhe os blocos em Personalizar (fica no navegador). No
//  computador, cada número leva à tela de origem já filtrada.
// ══════════════════════════════════════════════════════════════════════

$bipPdo = dbPDO();

// ── Salvar metas ──────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['acao'] ?? '') === 'salvar_metas') {
    header('Content-Type: application/json; charset=utf-8');
    $num = static fn (string $k) => max(0.0, (float) str_replace(',', '.', (string) ($_POST[$k] ?? '0')));
    try {
        bipSalvarParametro($bipPdo, BIP_META_MES_CHAVE, round($num('meta_mes')));
        bipSalvarParametro($bipPdo, BII_META_CHAVE, round($num('meta_dia')));
        echo json_encode(['ok' => true]);
    } catch (Throwable $e) {
        error_log('[BI PRODUCAO] ' . $e->getMessage());
        echo json_encode(['ok' => false, 'erro' => 'Não foi possível salvar as metas.']);
    }
    exit;
}

// ── Atualização (a tela pede só os blocos ligados) ────────────────────────
if (($_GET['acao'] ?? '') === 'dados') {
    session_write_close();
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    $pg = dbPG();
    if (!$pg) {
        echo json_encode(['erro' => 'Sem conexão com o ERP (Yzidro). Tentando de novo…'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    try {
        echo json_encode(bipDados($pg, $bipPdo, bipBlocosPedidos($_GET['blocos'] ?? '')), JSON_UNESCAPED_UNICODE);
    } catch (Throwable $e) {
        error_log('[BI PRODUCAO] ' . $e->getMessage());
        echo json_encode(['erro' => 'Não foi possível ler o ERP agora. Tentando de novo…'], JSON_UNESCAPED_UNICODE);
    }
    exit;
}

// Telas para onde os números levam: só as que o usuário pode abrir
$bipUid = usuCodigo();
$bipDestinos = [];
foreach (['/relatorios/producao', '/pcp/tempo-real', '/pcp/painel-funcionarios', '/relatorios/defeitos',
          '/pcp/rastreabilidade', '/pcp/painel-ops', '/pcp/bi-individual', '/pcp/bi-eficiencia', '/pcp/agendamento'] as $bipP) {
    if (dashPaginaPermitida($bipP, null, $bipUid)) {
        $bipDestinos[] = $bipP;
    }
}
$bipLinhas = ['kpi' => [], 'meio' => [], 'baixo' => []];
foreach (BIP_BLOCOS as $bipK => $bipB) {
    $bipLinhas[$bipB['linha']][$bipK] = $bipB;
}
$bipConfig = [
    'blocos'   => array_map(static fn ($b) => ['titulo' => $b['titulo'], 'linha' => $b['linha'], 'padrao' => $b['padrao']], BIP_BLOCOS),
    'destinos' => $bipDestinos,
];
?>
<!DOCTYPE html>
<html lang="pt-br" data-theme="<?= htmlspecialchars(dombagTema(), ENT_QUOTES, 'UTF-8') ?>">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>BI da Produção | DOMBAG</title>
<link rel="stylesheet" href="/public/css/unified_admin.css?v=20261210">
<link rel="stylesheet" href="/public/css/dashboard.css?v=20261222c">
<link rel="stylesheet" href="/public/css/bi_producao.css?v=20261222d">
<script src="https://cdnjs.cloudflare.com/ajax/libs/Chart.js/4.4.1/chart.umd.min.js"></script>
<?php require_once $_SERVER['DOCUMENT_ROOT'] . '/shared/app_icone.php'; appHeadTags(); ?>
</head>
<body>
<div class="app-wrapper">
  <?php include $_SERVER['DOCUMENT_ROOT'] . '/shared/sidebar.php'; ?>

  <div class="main">
    <header class="topbar">
      <div class="topbar-left">
        <div class="page-title">
          <h1>BI da Produção</h1>
          <p>Ao vivo, dos apontamentos do Yzidro · atualiza a cada 15 segundos</p>
        </div>
      </div>
      <div class="topbar-actions">
        <span class="bip-vivo" id="bipVivo"><span class="dash-live"></span><span id="bipVivoTxt">Ao vivo</span></span>
        <span class="last-update">Atualizado às <span id="bipAtualizado">--:--:--</span></span>
        <button type="button" class="btn-secondary" id="bipBtnMetas">
          <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><circle cx="12" cy="12" r="6"/><circle cx="12" cy="12" r="2"/></svg>
          <span>Metas</span>
        </button>
        <button type="button" class="btn-secondary" id="bipBtnPersonalizar">
          <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/></svg>
          <span>Personalizar</span>
        </button>
        <button type="button" class="btn-secondary" id="bipBtnTela">
          <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M8 3H5a2 2 0 0 0-2 2v3"/><path d="M21 8V5a2 2 0 0 0-2-2h-3"/><path d="M3 16v3a2 2 0 0 0 2 2h3"/><path d="M16 21h3a2 2 0 0 0 2-2v-3"/></svg>
          <span id="bipBtnTelaTxt">Tela cheia</span>
        </button>
      </div>
    </header>

    <button type="button" class="bip-sair-tela" id="bipSairTela" title="Sair da tela cheia" aria-label="Sair da tela cheia">
      <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M8 3v3a2 2 0 0 1-2 2H3"/><path d="M21 8h-3a2 2 0 0 1-2-2V3"/><path d="M3 16h3a2 2 0 0 1 2 2v3"/><path d="M16 21v-3a2 2 0 0 1 2-2h3"/></svg>
    </button>

    <div class="content" id="bipArea">
      <div id="bipPainel">
        <div class="bip-erro alert-error" id="bipErro" hidden></div>
        <?php foreach ($bipLinhas as $bipLinha => $bipBlocos): ?>
          <div class="bip-linha bip-linha-<?= $bipLinha ?>" data-linha="<?= $bipLinha ?>">
            <?php foreach ($bipBlocos as $bipK => $bipB): ?>
              <section class="bip-bloco" data-b="<?= $bipK ?>" style="flex:<?= (int) $bipB['peso'] ?> 1 0" hidden>
                <div class="bip-corpo"><div class="dw-esqueleto"></div></div>
              </section>
            <?php endforeach; ?>
          </div>
        <?php endforeach; ?>
      </div>
    </div>
  </div>
</div>

<!-- Personalizar: quais blocos aparecem (fica salvo neste navegador) -->
<div class="bip-modal-fundo" id="bipModalBlocos" hidden>
  <div class="bip-modal" role="dialog" aria-modal="true" aria-labelledby="bipModalBlocosTit">
    <h3 id="bipModalBlocosTit">Personalizar o BI</h3>
    <p>Escolha o que aparece no painel. Fica salvo neste navegador: a TV da fábrica e o seu computador podem mostrar blocos diferentes.</p>
    <div id="bipOpcoes"></div>
    <div class="bip-modal-acoes">
      <button type="button" class="bip-btn-link" id="bipBlocosPadrao">Voltar ao padrão</button>
      <span></span>
      <button type="button" class="btn-secondary" data-fechar>Cancelar</button>
      <button type="button" class="btn-primary" id="bipBlocosSalvar">Salvar</button>
    </div>
  </div>
</div>

<!-- Metas -->
<div class="bip-modal-fundo" id="bipModalMetas" hidden>
  <form class="bip-modal" id="bipFormMetas" role="dialog" aria-modal="true" aria-labelledby="bipModalMetasTit">
    <h3 id="bipModalMetasTit">Metas de produção</h3>
    <p>Valem para todos: este painel, o Dashboard e o BI Individual.</p>
    <label class="bip-campo">
      <span>Meta do mês (bags analisados)</span>
      <input type="number" min="0" step="1" name="meta_mes" id="bipMetaMes" inputmode="numeric">
    </label>
    <label class="bip-campo">
      <span>Meta do dia da equipe (bags analisados)</span>
      <input type="number" min="0" step="1" name="meta_dia" id="bipMetaDia" inputmode="numeric" placeholder="automática">
      <small id="bipMetaDiaDica">Deixe 0 para usar a meta do mês dividida pelos dias úteis.</small>
    </label>
    <p class="bip-modal-nota" id="bipMetaHoraTxt"></p>
    <div class="bip-modal-erro" id="bipMetasErro" hidden></div>
    <div class="bip-modal-acoes">
      <span></span><span></span>
      <button type="button" class="btn-secondary" data-fechar>Cancelar</button>
      <button type="submit" class="btn-primary">Salvar metas</button>
    </div>
  </form>
</div>

<script>
window.DW_TELAS = <?= json_encode(dashNomesTelas(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) ?>;
window.BIP_CONFIG = <?= json_encode($bipConfig, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) ?>;
</script>
<script src="/public/js/ir_para.js?v=20261222"></script>
<script src="/public/js/bi_producao.js?v=20261222d"></script>
</body>
</html>
