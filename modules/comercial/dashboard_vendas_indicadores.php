<?php
declare(strict_types=1);

// ══════════════════════════════════════════════════════════════
//  DOMBAG — Dashboard de Vendas: seção "Indicadores do CRM" (#indicadores)
//
//  Lê as tabelas locais da importação (shared/ind_consultas.php), nunca o
//  Yzidro direto. Cada número abre os registros que o formam (?ind_det=) e
//  exporta em CSV (?ind_csv=). O escopo vem do Dashboard: o vendedor recebe
//  só os próprios representantes em $f['re'] e o servidor confere de novo o
//  recorte do ranking (?rv=).
// ══════════════════════════════════════════════════════════════

require_once $_SERVER['DOCUMENT_ROOT'] . '/shared/ind_consultas.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/shared/ind_gravacao.php';

/** Filtro da seção a partir do período e do escopo do Dashboard. */
function indDvFiltro(string $ini, string $fim, ?array $re): array
{
    $emp   = (int) ($_GET['emp'] ?? 0);
    $funil = (int) ($_GET['funil'] ?? 0);
    return [
        'ini' => $ini, 'fim' => $fim,
        'hoje' => (new DateTimeImmutable('now', new DateTimeZone('America/Sao_Paulo')))->format('Y-m-d'),
        'emp' => $emp > 0 ? $emp : null,
        're' => $re,
        'funil' => $funil > 0 ? $funil : null,
    ];
}

/** Recorte de vendedor pedido pelo ranking, só se estiver no escopo. False = fora do escopo. */
function indDvRecorte(array $f): int|false|null
{
    if (!isset($_GET['rv']) || $_GET['rv'] === '') {
        return null;
    }
    $rv = (int) $_GET['rv'];
    if ($f['re'] === null) {
        return $rv;   // diretoria: qualquer um, inclusive 0 = sem representante
    }
    return $rv > 0 && in_array($rv, $f['re'], true) ? $rv : false;
}

/** ?ind_det= (JSON) e ?ind_csv= (arquivo). Respondem e encerram. */
function indDvEndpoints(array $f): void
{
    $det = isset($_GET['ind_det']);
    $csv = isset($_GET['ind_csv']);
    if (!$det && !$csv) {
        return;
    }
    $chave = (string) ($det ? $_GET['ind_det'] : $_GET['ind_csv']);
    $rv = indDvRecorte($f);
    $d = null;
    if ($rv !== false) {
        try {
            $d = indDetalhe(dbPDO(), $f, $chave, $rv);
        } catch (Throwable $ex) {
            error_log('[INDICADORES] detalhe: ' . $ex->getMessage());
            if ($det) {
                header('Content-Type: application/json; charset=utf-8');
                exit(json_encode(['ok' => false, 'msg' => 'Não foi possível ler os registros agora.'], JSON_UNESCAPED_UNICODE));
            }
            http_response_code(500);
            exit('Não foi possível ler os registros agora.');
        }
    }
    if ($d === null) {
        http_response_code(404);
        if ($det) {
            header('Content-Type: application/json; charset=utf-8');
            exit(json_encode(['ok' => false, 'msg' => 'Indicador não encontrado.'], JSON_UNESCAPED_UNICODE));
        }
        exit('Indicador não encontrado.');
    }
    if ($det) {
        header('Content-Type: application/json; charset=utf-8');
        exit(json_encode(['ok' => true] + $d, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE));
    }
    $nome = 'indicadores-' . preg_replace('/[^a-z0-9_-]+/', '-', strtolower($chave)) . '-' . str_replace([' ', ':', '-'], '', indAgora()) . '.csv';
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $nome . '"');
    header('X-Content-Type-Options: nosniff');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, [$d['titulo'] . ' · ' . indFmtData($f['ini']) . ' a ' . indFmtData($f['fim'])], ';', '"', '');
    fputcsv($out, array_values($d['colunas']), ';', '"', '');
    foreach ($d['linhas'] as $l) {
        $cel = [];
        foreach (array_keys($d['colunas']) as $k) {
            $v = $l[$k] ?? '';
            $cel[] = is_float($v) ? number_format($v, 2, ',', '') : indCelulaCsv($v);
        }
        fputcsv($out, $cel, ';', '"', '');
    }
    fclose($out);
    exit;
}

function indDvE($v): string
{
    return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
}

function indDvNum(?int $n): string
{
    return $n === null ? 'não disponível' : number_format($n, 0, ',', '.');
}

function indDvMoedaCurta(float $v): string
{
    $a = abs($v);
    if ($a >= 1e6) return 'R$ ' . number_format($v / 1e6, 2, ',', '.') . ' mi';
    if ($a >= 1e4) return 'R$ ' . number_format($v / 1e3, 0, ',', '.') . ' mil';
    return 'R$ ' . number_format($v, 2, ',', '.');
}

/** Número clicável que abre os registros. */
function indDvLink(string $texto, string $chave, ?int $rv = null, string $titulo = ''): string
{
    return '<button type="button" class="ind-num" data-ind="' . indDvE($chave) . '"' . ($rv !== null ? ' data-rv="' . $rv . '"' : '')
        . ($titulo !== '' ? ' title="' . indDvE($titulo) . '"' : '') . '>' . indDvE($texto) . '</button>';
}

/** HTML da seção. $admin: mostra o atalho para a importação. */
function indDvSecao(array $f, bool $admin): string
{
    $pdo = dbPDO();
    $atual = indUltimaAtualizacao($pdo);
    ob_start();
    ?>
<section class="ind" id="indicadores" aria-labelledby="ind-titulo">
  <div class="ind-topo">
    <h2 class="ind-titulo" id="ind-titulo">Indicadores do CRM</h2>
    <span class="ind-atual"><?= $atual ? 'Dados atualizados em ' . indDvE(indFmtDataHora($atual['fim'])) . ' · fonte: ' . ($atual['fonte'] === 'csv' ? 'arquivo CSV' : 'Yzidro') : 'Dados atualizados em: não disponível' ?></span>
    <?php if ($admin): ?><a class="ind-link-imp" href="/crm/importar">Importação</a><?php endif; ?>
  </div>
  <?php
    if (!$atual) {
        echo '<div class="panel"><div class="dv-vazio">Indicadores não disponíveis: nenhuma carga de dados foi concluída ainda.'
            . ($admin ? ' Rode a primeira em <a href="/crm/importar">CRM → Importação</a>.' : '') . '</div></div></section>';
        return (string) ob_get_clean();
    }
    try {
        $c   = indCartoes($pdo, $f);
        $fun = indFunilEtapas($pdo, $f);
        $mes = indNovosPorMes($pdo, $f);
        $rk  = indRanking($pdo, $f);
        $pen = indContarPendencias($pdo, $f);
        $tot = indTotaisPedidos($pdo, $f);
    } catch (Throwable $ex) {
        error_log('[INDICADORES] seção: ' . $ex->getMessage());
        echo '<div class="alert-error">Não foi possível calcular os indicadores agora. Tente de novo em instantes.</div></section>';
        return (string) ob_get_clean();
    }
    $taxaTxt = indFmtPct($c['taxa']);
  ?>
  <p class="dv-aviso">Período pela data de cada regra: novos pela abertura, taxa e ciclo pelo encerramento, pedidos pela emissão. Abertos e parados são o retrato de hoje. Clique em um número para ver os registros e exportar.<?= $f['funil'] ? ' O filtro de funil não se aplica aos pedidos.' : '' ?></p>

  <div class="ind-cartoes">
    <div class="kpi-card blue">
      <div class="kpi-header"><span class="kpi-label">Novos negócios</span></div>
      <div class="kpi-value"><?= indDvLink(indDvNum($c['novos']), 'novos') ?></div>
      <div class="kpi-footer">abertos no período</div>
    </div>
    <div class="kpi-card teal">
      <div class="kpi-header"><span class="kpi-label">Negócios abertos</span></div>
      <div class="kpi-value"><?= indDvLink(indDvNum($c['abertos']), 'abertos') ?></div>
      <div class="kpi-footer">hoje, em todas as etapas</div>
    </div>
    <div class="kpi-card blue">
      <div class="kpi-header"><span class="kpi-label">Taxa de ganho</span></div>
      <div class="kpi-value<?= $c['taxa'] === null ? ' ind-nd' : '' ?>"><?= indDvE($taxaTxt) ?></div>
      <div class="kpi-footer"><?= indDvLink(indDvNum($c['ganhos']) . ' ganhos', 'ganhos') ?> · <?= indDvLink(indDvNum($c['perdidos']) . ' perdidos', 'perdidos') ?></div>
    </div>
    <div class="kpi-card teal">
      <div class="kpi-header"><span class="kpi-label">Ciclo de venda</span></div>
      <div class="kpi-value<?= $c['ciclo_media'] === null ? ' ind-nd' : '' ?>"><?= $c['ciclo_media'] === null ? 'não disponível' : indDvLink(indFmtDias($c['ciclo_media']), 'ciclo', null, 'Média; clique para ver os ganhos') ?></div>
      <div class="kpi-footer">média · mediana <b><?= indDvE(indFmtDias($c['ciclo_mediana'])) ?></b> · <?= indDvNum($c['ciclo_n']) ?> ganhos</div>
    </div>
    <div class="kpi-card amber">
      <div class="kpi-header"><span class="kpi-label">Negócios parados</span></div>
      <div class="kpi-value"><?= indDvLink(indDvNum($c['parados']['total']), 'parados') ?></div>
      <div class="kpi-footer ind-faixas">
        <?php foreach ([7 => '7–14 d', 15 => '15–29 d', 30 => '30–59 d', 60 => '60+ d'] as $fx => $rot): ?>
          <?= indDvLink($rot . ': ' . indDvNum($c['parados'][$fx]), 'parados-' . $fx) ?>
        <?php endforeach; ?>
      </div>
    </div>
  </div>

  <div class="dv-grade-2">
    <div class="panel">
      <div class="panel-header"><span class="panel-title">Funil por etapa <span class="dv-sub">· negócios abertos hoje</span></span></div>
      <?php if (!$fun): ?>
        <div class="dv-vazio">Nenhum negócio aberto com estes filtros.</div>
      <?php else: ?>
        <div class="ind-grafico" style="height:<?= max(240, 44 * count($fun) + 40) ?>px"><canvas id="indFunil" role="img" aria-label="Negócios abertos por etapa do funil"></canvas></div>
        <details class="ind-tabela-vista"><summary>Ver em tabela</summary>
          <table class="dv-tabela"><thead><tr><th>Funil</th><th>Etapa</th><th class="r">Abertos</th></tr></thead><tbody>
          <?php foreach ($fun as $e): ?>
            <tr><td><?= indDvE($e['funil'] ?: 'Funil ' . $e['funil_id']) ?></td><td><?= indDvE($e['etapa']) ?><?= $e['tipo'] === 'G' || $e['tipo'] === 'P' ? ' <span class="ind-alerta">inconsistente</span>' : '' ?></td>
                <td class="r"><?= indDvLink(indDvNum((int) $e['n']), 'etapa-' . (int) $e['funil_id'] . '-' . (int) $e['epp']) ?></td></tr>
          <?php endforeach; ?>
          </tbody></table>
        </details>
      <?php endif; ?>
    </div>
    <div class="panel">
      <div class="panel-header"><span class="panel-title">Novos negócios por mês <span class="dv-sub">· 12 meses até o fim do período</span></span></div>
      <div class="ind-grafico" style="height:260px"><canvas id="indMeses" role="img" aria-label="Novos negócios por mês"></canvas></div>
      <details class="ind-tabela-vista"><summary>Ver em tabela</summary>
        <table class="dv-tabela"><thead><tr><th>Mês</th><th class="r">Novos</th></tr></thead><tbody>
        <?php foreach ($mes as $m): ?><tr><td><?= indDvE($m['rotulo']) ?></td><td class="r"><?= indDvLink(indDvNum($m['n']), 'mes-' . $m['mes']) ?></td></tr><?php endforeach; ?>
        </tbody></table>
      </details>
    </div>
  </div>

  <?php $rkPed = array_values(array_filter($rk, fn($r) => $r['orc_qtd'] || $r['fat_qtd'])); ?>
  <div class="panel" style="margin-bottom:16px">
    <div class="panel-header">
      <span class="panel-title">Orçado x faturado por vendedor <span class="dv-sub">· pela emissão; orçamento = status 29, faturado = status 14 (devolução negativa). Nunca somados.</span></span>
    </div>
    <div class="ind-totais">
      <span>Orçado: <?= indDvLink(indDvMoedaCurta($tot['orc_valor']), 'orcado', null, indFmtMoeda($tot['orc_valor'])) ?> · <?= indDvNum($tot['orc_qtd']) ?> orçamentos</span>
      <span>Faturado: <?= indDvLink(indDvMoedaCurta($tot['fat_valor']), 'faturado', null, indFmtMoeda($tot['fat_valor'])) ?> · <?= indDvNum($tot['fat_qtd']) ?> pedidos</span>
    </div>
    <?php if (!$rkPed): ?>
      <div class="dv-vazio">Nenhum orçamento ou pedido faturado no período.</div>
    <?php else: ?>
      <div class="ind-grafico" style="height:<?= max(220, 46 * count($rkPed) + 60) ?>px"><canvas id="indOrcFat" role="img" aria-label="Orçado e faturado por vendedor"></canvas></div>
    <?php endif; ?>
  </div>

  <div class="dv-grade">
    <div class="panel">
      <div class="panel-header"><span class="panel-title">Ranking de vendedores <span class="dv-sub">· pelo faturado</span></span></div>
      <?php if (!$rk): ?>
        <div class="dv-vazio">Nenhum negócio ou pedido no período.</div>
      <?php else: ?>
      <div class="table-wrap">
        <table class="dv-tabela ind-rank">
          <thead><tr><th class="pos">#</th><th>Vendedor</th><th class="r">Novos</th><th class="r">Ganhos</th><th class="r esconde-cel">Perdidos</th><th class="r">Taxa</th><th class="r esconde-cel">Ciclo médio</th><th class="r esconde-cel">Orçado</th><th class="r">Faturado</th></tr></thead>
          <tbody>
          <?php foreach ($rk as $i => $r): $rv = (int) $r['re']; ?>
            <tr>
              <td class="pos"><?= $i + 1 ?></td>
              <td class="dv-nome"><?= indDvE($r['nome']) ?></td>
              <td class="r"><?= indDvLink(indDvNum($r['novos']), 'novos', $rv) ?></td>
              <td class="r"><?= indDvLink(indDvNum($r['ganhos']), 'ganhos', $rv) ?></td>
              <td class="r esconde-cel"><?= indDvLink(indDvNum($r['perdidos']), 'perdidos', $rv) ?></td>
              <td class="r<?= $r['taxa'] === null ? ' ind-nd' : '' ?>"><?= indDvE(indFmtPct($r['taxa'])) ?></td>
              <td class="r esconde-cel<?= $r['ciclo_media'] === null ? ' ind-nd' : '' ?>" title="mediana: <?= indDvE(indFmtDias($r['ciclo_mediana'])) ?>"><?= indDvE(indFmtDias($r['ciclo_media'])) ?></td>
              <td class="r esconde-cel"><?= indDvLink(indDvMoedaCurta($r['orc_valor']), 'orcado', $rv, indFmtMoeda($r['orc_valor'])) ?></td>
              <td class="r"><?= indDvLink(indDvMoedaCurta($r['fat_valor']), 'faturado', $rv, indFmtMoeda($r['fat_valor'])) ?></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <?php endif; ?>
    </div>

    <div class="panel">
      <div class="panel-header"><span class="panel-title">Pendências <span class="dv-sub">· para corrigir no Yzidro</span></span></div>
      <ul class="ind-pend">
        <li><span>Parados há 7 dias ou mais</span><?= indDvLink(indDvNum($pen['parados']), 'parados') ?></li>
        <li><span>Sem cliente vinculado <small>(interação no período: <?= indDvNum($pen['interacao_periodo']) ?>)</small></span><?= indDvLink(indDvNum($pen['sem_cliente']), 'sem_cliente') ?></li>
        <li><span>Etapa "Negócio ganho" ainda aberto</span><?= indDvLink(indDvNum($pen['ganho_aberto']), 'ganho_aberto') ?></li>
        <li><span>Etapa "Negócio perdido" ainda aberto</span><?= indDvLink(indDvNum($pen['perdido_aberto']), 'perdido_aberto') ?></li>
        <li><span>Encerrado sem resultado <small>(fora da etapa de ganho ou perda, no período)</small></span><?= indDvLink(indDvNum($pen['sem_resultado']), 'sem_resultado') ?></li>
      </ul>
      <p class="dv-aviso" style="margin:0;padding:0 16px 14px">O sistema não corrige esses negócios: a correção é feita no CRM do Yzidro e aparece na próxima carga.</p>
    </div>
  </div>

  <div class="ind-modal" id="indModal" hidden role="dialog" aria-modal="true" aria-labelledby="indModalTitulo">
    <div class="ind-modal-caixa">
      <div class="ind-modal-topo">
        <h3 id="indModalTitulo">Registros</h3>
        <a class="btn-secondary" id="indCsv" href="#">Exportar CSV</a>
        <button type="button" class="ind-fechar" id="indFechar" aria-label="Fechar">×</button>
      </div>
      <div class="ind-modal-info" id="indModalInfo"></div>
      <div class="ind-modal-corpo table-wrap" id="indModalCorpo"></div>
    </div>
  </div>
</section>
<?php
    $dadosJs = [
        'funil' => array_map(fn($e) => ['rotulo' => [$e['etapa'], indNomeProprio($e['funil'] ?: 'Funil ' . $e['funil_id'])], 'n' => (int) $e['n'],
                                         'chave' => 'etapa-' . (int) $e['funil_id'] . '-' . (int) $e['epp'], 'inconsistente' => in_array($e['tipo'], ['G', 'P'], true)], $fun),
        'meses' => $mes,
        'orcfat' => array_map(fn($r) => ['nome' => $r['nome'], 're' => (int) $r['re'], 'orc' => $r['orc_valor'], 'fat' => $r['fat_valor']], $rkPed),
    ];
    echo '<script>window.IND_DADOS = ' . json_encode($dadosJs, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_INVALID_UTF8_SUBSTITUTE) . ';</script>';
    return (string) ob_get_clean();
}

function indDvCss(): string
{
    return <<<'CSS'
<style>
  .ind { margin-top: 8px; padding-top: 18px; border-top: 1px solid var(--border); margin-bottom: 18px; }
  .ind-topo { display: flex; flex-wrap: wrap; align-items: baseline; gap: 6px 14px; margin-bottom: 10px; }
  .ind-titulo { font-size: 16px; font-weight: 700; margin: 0; }
  .ind-atual { font-size: 12px; color: var(--text-muted); }
  .ind-link-imp { margin-left: auto; font-size: 12px; font-weight: 600; color: var(--blue-light); }
  .ind-cartoes { display: grid; grid-template-columns: repeat(5, minmax(0, 1fr)); gap: 14px; margin-bottom: 16px; }
  .ind-cartoes .kpi-value { font-size: 26px; }
  .ind-num { background: none; border: 0; padding: 0; font: inherit; color: inherit; cursor: pointer; text-decoration: underline dotted; text-underline-offset: 4px; text-decoration-thickness: 1px; }
  .ind-num:hover, .ind-num:focus-visible { color: var(--blue-light); }
  .ind-nd { font-size: 15px !important; color: var(--text-muted); font-weight: 600; }
  td.ind-nd { font-size: 12px !important; }
  .ind-faixas { display: flex; flex-wrap: wrap; gap: 4px 10px; }
  .ind-grafico { padding: 12px 16px 8px; position: relative; }
  .ind-tabela-vista { padding: 0 16px 12px; font-size: 12px; }
  .ind-tabela-vista summary { cursor: pointer; color: var(--text-muted); margin-bottom: 6px; }
  .ind-alerta { font-size: 10.5px; font-weight: 700; padding: 1px 7px; border-radius: 20px; background: rgba(239,68,68,.12); color: var(--red); }
  .ind-totais { display: flex; flex-wrap: wrap; gap: 6px 24px; padding: 12px 16px 0; font-size: 13px; }
  .ind-totais .ind-num { font-weight: 700; }
  .ind-pend { list-style: none; margin: 0; padding: 8px 16px; }
  .ind-pend li { display: flex; justify-content: space-between; align-items: center; gap: 10px; padding: 10px 0; border-bottom: 1px solid var(--border); font-size: 13px; }
  .ind-pend li:last-child { border-bottom: 0; }
  .ind-pend small { color: var(--text-muted); }
  .ind-pend .ind-num { font-weight: 700; font-size: 15px; }
  .ind-modal { position: fixed; inset: 0; z-index: 1000; background: rgba(0,0,0,.55); display: flex; align-items: center; justify-content: center; padding: 20px; }
  .ind-modal[hidden] { display: none; }
  .ind-modal-caixa { background: var(--modal-bg, #152845); border: 1px solid var(--border); border-radius: var(--radius); width: min(1200px, 100%); max-height: 90vh; display: flex; flex-direction: column; }
  .ind-modal-topo { display: flex; align-items: center; gap: 10px; padding: 14px 16px; border-bottom: 1px solid var(--border); }
  .ind-modal-topo h3 { margin: 0; font-size: 15px; flex: 1; }
  .ind-fechar { background: none; border: 0; color: var(--text-muted); font-size: 24px; cursor: pointer; line-height: 1; padding: 0 6px; }
  .ind-modal-info { font-size: 12px; color: var(--text-muted); padding: 8px 16px; }
  .ind-modal-corpo { overflow: auto; padding: 0 0 8px; }
  .ind-modal-corpo table { font-size: 12.5px; }
  .ind-modal-corpo td { white-space: nowrap; }
  .ind .kpi-footer { white-space: normal; flex-wrap: wrap; }
  .ind .kpi-card, .ind .panel { min-width: 0; }
  @media (max-width: 1300px) { .ind-cartoes { grid-template-columns: repeat(3, minmax(0, 1fr)); } }
  @media (max-width: 1100px) { .ind .dv-grade, .ind .dv-grade-2 { grid-template-columns: minmax(0, 1fr); } }
  @media (max-width: 768px) {
    .ind-cartoes { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    .ind-link-imp { margin-left: 0; }
    .ind-modal { padding: 0; }
    .ind-modal-caixa { max-height: 100vh; height: 100%; border-radius: 0; }
  }
  @media (min-width: 1800px) { .ind-cartoes .kpi-value { font-size: 32px; } .ind-pend li { font-size: 15px; } }
</style>
CSS;
}

function indDvJs(): string
{
    return <<<'JS'
<script>
(function () {
  const D = window.IND_DADOS;
  const modal = document.getElementById('indModal');
  if (!modal) return;
  const corpo = document.getElementById('indModalCorpo'), titulo = document.getElementById('indModalTitulo');
  const info = document.getElementById('indModalInfo'), csv = document.getElementById('indCsv');
  const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const moeda = v => 'R$ ' + Number(v).toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  const curto = v => Math.abs(v) >= 1e6 ? (v / 1e6).toLocaleString('pt-BR', { maximumFractionDigits: 1 }) + ' mi'
                   : Math.abs(v) >= 1e3 ? Math.round(v / 1e3).toLocaleString('pt-BR') + ' mil' : v;
  let ultimoFoco = null;

  function url(param, chave, rv) {
    const q = new URLSearchParams(location.search);
    ['ind_det', 'ind_csv', 'rv', 'wa_busca'].forEach(k => q.delete(k));
    q.set(param, chave);
    if (rv !== undefined && rv !== null && rv !== '') q.set('rv', rv);
    return location.pathname + '?' + q.toString();
  }

  async function abrir(chave, rv) {
    ultimoFoco = document.activeElement;
    titulo.textContent = 'Carregando…';
    info.textContent = '';
    corpo.innerHTML = '';
    csv.href = url('ind_csv', chave, rv);
    modal.hidden = false;
    document.getElementById('indFechar').focus();
    try {
      const r = await fetch(url('ind_det', chave, rv), { headers: { 'Accept': 'application/json' } });
      const j = await r.json();
      if (!j.ok) { titulo.textContent = j.msg || 'Não foi possível abrir.'; return; }
      titulo.textContent = j.titulo;
      const n = j.linhas.length;
      info.textContent = n === 0 ? 'Nenhum registro.' : n + (n === 1 ? ' registro' : ' registros') + (n >= 5000 ? ' (limite de 5.000 na tela; o CSV traz os mesmos)' : '') + '.';
      const cols = Object.keys(j.colunas);
      const vazias = cols.filter(k => j.linhas.every(l => l[k] === null || l[k] === ''));
      const usar = cols.filter(k => !vazias.includes(k));
      corpo.innerHTML = n === 0 ? '' : '<table class="dv-tabela"><thead><tr>' + usar.map(k => '<th' + (k === 'valor' || k === 'dias' || k === 'ciclo' ? ' class="r"' : '') + '>' + esc(j.colunas[k]) + '</th>').join('') + '</tr></thead><tbody>'
        + j.linhas.map(l => '<tr>' + usar.map(k => {
            const v = l[k];
            if (k === 'valor') return '<td class="r">' + esc(moeda(v)) + '</td>';
            if (k === 'dias' || k === 'ciclo') return '<td class="r">' + (v === null ? '' : esc(v)) + '</td>';
            return '<td>' + esc(v) + '</td>';
          }).join('') + '</tr>').join('') + '</tbody></table>';
    } catch (e) {
      titulo.textContent = 'Não foi possível abrir agora. Tente de novo.';
    }
  }
  function fechar() { modal.hidden = true; if (ultimoFoco) ultimoFoco.focus(); }

  document.addEventListener('click', e => {
    const b = e.target.closest('.ind-num');
    if (b) { abrir(b.dataset.ind, b.dataset.rv); return; }
    if (e.target === modal) fechar();
  });
  document.getElementById('indFechar').addEventListener('click', fechar);
  document.addEventListener('keydown', e => { if (e.key === 'Escape' && !modal.hidden) fechar(); });

  if (!D || typeof Chart === 'undefined') return;
  // Paleta validada (azul e laranja), passo próprio para cada tema
  const escuro = () => document.documentElement.getAttribute('data-theme') !== 'claro';
  const cor = () => escuro() ? { s1: '#338ced', s2: '#e76624' } : { s1: '#257de0', s2: '#f47230' };
  const eixo = () => ({ grid: { color: dombagCor('--border') }, ticks: { color: dombagCor('--text-muted'), font: { size: 11 } } });
  const graficos = [];

  const elF = document.getElementById('indFunil');
  if (elF && D.funil.length) {
    graficos.push(new Chart(elF, {
      type: 'bar',
      data: { labels: D.funil.map(x => [x.rotulo[0] + (x.inconsistente ? ' ⚠' : ''), x.rotulo[1]]), datasets: [{ label: 'Abertos', data: D.funil.map(x => x.n), borderRadius: 4, maxBarThickness: 22 }] },
      options: {
        indexAxis: 'y', responsive: true, maintainAspectRatio: false,
        plugins: { legend: { display: false }, tooltip: { callbacks: { label: c => ' ' + c.raw + (c.raw === 1 ? ' negócio' : ' negócios') + ' · clique para ver', afterLabel: c => D.funil[c.dataIndex].inconsistente ? ' Etapa final com o negócio aberto' : '' } } },
        scales: { x: Object.assign(eixo(), { beginAtZero: true, ticks: Object.assign(eixo().ticks, { precision: 0 }) }),
                  y: Object.assign(eixo(), { grid: { display: false }, ticks: Object.assign(eixo().ticks, {
                    // tela estreita: nomes encurtados (o nome inteiro fica na dica e na tabela)
                    callback: function (v) { const l = this.getLabelForValue(v); const max = this.chart.width < 560 ? 18 : 60;
                      return (Array.isArray(l) ? l : [l]).map(t => t.length > max ? t.slice(0, max - 1) + '…' : t); } }) }) },
        onClick: (ev, el) => { if (el.length) abrir(D.funil[el[0].index].chave); },
        onHover: (ev, el) => { ev.native.target.style.cursor = el.length ? 'pointer' : 'default'; }
      }
    }));
  }
  const elM = document.getElementById('indMeses');
  if (elM) {
    graficos.push(new Chart(elM, {
      type: 'bar',
      data: { labels: D.meses.map(x => x.rotulo), datasets: [{ label: 'Novos negócios', data: D.meses.map(x => x.n), borderRadius: 4, maxBarThickness: 34 }] },
      options: {
        responsive: true, maintainAspectRatio: false,
        plugins: { legend: { display: false }, tooltip: { callbacks: { label: c => ' ' + c.raw + (c.raw === 1 ? ' novo negócio' : ' novos negócios') } } },
        scales: { x: Object.assign(eixo(), { grid: { display: false } }), y: Object.assign(eixo(), { beginAtZero: true, ticks: Object.assign(eixo().ticks, { precision: 0 }) }) },
        onClick: (ev, el) => { if (el.length) abrir('mes-' + D.meses[el[0].index].mes); },
        onHover: (ev, el) => { ev.native.target.style.cursor = el.length ? 'pointer' : 'default'; }
      }
    }));
  }
  const elO = document.getElementById('indOrcFat');
  if (elO && D.orcfat.length) {
    graficos.push(new Chart(elO, {
      type: 'bar',
      data: { labels: D.orcfat.map(x => x.nome), datasets: [
        { label: 'Orçado (status 29)', data: D.orcfat.map(x => x.orc), borderRadius: 4, maxBarThickness: 16 },
        { label: 'Faturado (status 14)', data: D.orcfat.map(x => x.fat), borderRadius: 4, maxBarThickness: 16 } ] },
      options: {
        indexAxis: 'y', responsive: true, maintainAspectRatio: false,
        plugins: { legend: { labels: { color: dombagCor('--text-muted'), boxWidth: 12, font: { size: 11 } } },
                   tooltip: { callbacks: { label: c => ' ' + c.dataset.label + ': ' + moeda(c.raw) } } },
        scales: { x: Object.assign(eixo(), { beginAtZero: true, ticks: Object.assign(eixo().ticks, { callback: curto }) }), y: Object.assign(eixo(), { grid: { display: false } }) },
        onClick: (ev, el) => { if (el.length) abrir(el[0].datasetIndex === 1 ? 'faturado' : 'orcado', D.orcfat[el[0].index].re); },
        onHover: (ev, el) => { ev.native.target.style.cursor = el.length ? 'pointer' : 'default'; }
      }
    }));
  }
  function pintar() {
    const c = cor();
    graficos.forEach(g => {
      g.data.datasets.forEach((ds, i) => { ds.backgroundColor = i === 0 ? c.s1 : c.s2; ds.borderColor = dombagCor('--card-bg'); ds.borderWidth = 0; });
      ['x', 'y'].forEach(k => { g.options.scales[k].ticks.color = dombagCor('--text-muted'); if (g.options.scales[k].grid.display !== false) g.options.scales[k].grid.color = dombagCor('--border'); });
      if (g.options.plugins.legend.labels) g.options.plugins.legend.labels.color = dombagCor('--text-muted');
      g.update();
    });
  }
  pintar();
  window.addEventListener('dombag:tema', pintar);
})();
</script>
JS;
}
