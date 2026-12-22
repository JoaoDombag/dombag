<?php
declare(strict_types=1);

// ══════════════════════════════════════════════════════════════════════
//  DOMBAG — Peças de tela dos widgets do Dashboard
//  Todo widget monta o HTML com estas funções, para que todos tenham a
//  mesma cara e tudo seja clicável: o KPI inteiro é um link, cada linha de
//  lista é um link e cada barra de gráfico pode abrir uma tela filtrada.
// ══════════════════════════════════════════════════════════════════════

function dwE($v): string
{
    return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
}

function dwNum(float $v, int $casas = 0): string
{
    return number_format($v, $casas, ',', '.');
}

function dwMoeda(float $v): string
{
    return ($v < 0 ? '−' : '') . 'R$ ' . number_format(abs($v), 2, ',', '.');
}

// R$ 1,25 mi · R$ 350 mil · R$ 820 — para caber no KPI
function dwMoedaCurta(float $v): string
{
    $a = abs($v);
    $s = $v < 0 ? '−' : '';
    if ($a >= 1e6) return $s . 'R$ ' . number_format($a / 1e6, 2, ',', '.') . ' mi';
    if ($a >= 1e4) return $s . 'R$ ' . number_format($a / 1e3, 0, ',', '.') . ' mil';
    return $s . 'R$ ' . number_format($a, 0, ',', '.');
}

function dwPlural(float $n, string $um, string $varios): string
{
    return abs($n) == 1 ? $um : $varios;
}

function dwData(?string $d, string $fmt = 'd/m'): string
{
    $t = $d ? strtotime($d) : false;
    return $t ? date($fmt, $t) : '—';
}

function dwDiaSemana(string $d): string
{
    return ['dom', 'seg', 'ter', 'qua', 'qui', 'sex', 'sáb'][(int) date('w', strtotime($d))];
}

function dwSvg(string $inner, int $tam = 15): string
{
    return '<svg width="' . $tam . '" height="' . $tam . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $inner . '</svg>';
}

/**
 * Cartão de KPI, todo clicável.
 * $o: label, valor, sub (HTML), cor (blue|teal|amber|red), href, icon (SVG interno),
 *     title, meta (0–100+, barra de progresso), delta (variação em %), delta_rotulo,
 *     delta_inverso (true = subir é ruim).
 */
function dwKpi(array $o): string
{
    $cor  = $o['cor'] ?? 'blue';
    $href = $o['href'] ?? null;
    $tag  = $href ? 'a' : 'div';
    $attr = $href ? ' href="' . dwE($href) . '"' : '';
    if (!empty($o['title'])) $attr .= ' title="' . dwE($o['title']) . '"';

    $delta = '';
    if (isset($o['delta']) && $o['delta'] !== null) {
        $d = (float) $o['delta'];
        $bom = !empty($o['delta_inverso']) ? $d <= 0 : $d >= 0;
        $delta = '<span class="dw-delta ' . ($bom ? 'up' : 'down') . '">' . ($d >= 0 ? '▲' : '▼') . ' '
            . dwNum(abs($d), abs($d) < 10 ? 1 : 0) . '%</span>'
            . (!empty($o['delta_rotulo']) ? ' <span class="dw-delta-r">' . dwE($o['delta_rotulo']) . '</span>' : '');
    }
    $meta = '';
    if (isset($o['meta']) && $o['meta'] !== null) {
        $p = max(0, (float) $o['meta']);
        $meta = '<div class="kpi-meta-bar"><div class="kpi-meta-fill' . ($p >= 100 ? ' ok' : '') . '" style="width:' . min(100, round($p)) . '%"></div></div>';
    }
    return '<' . $tag . ' class="kpi-card dw-kpi ' . dwE($cor) . '"' . $attr . '>'
        . '<div class="kpi-header"><span class="kpi-label">' . dwE($o['label'] ?? '') . '</span>'
        . (!empty($o['icon']) ? '<div class="kpi-icon">' . dwSvg($o['icon']) . '</div>' : '') . '</div>'
        . '<div class="kpi-value' . (mb_strlen(strip_tags((string) ($o['valor'] ?? ''))) > 9 ? ' dw-kpi-longo' : '') . '">' . ($o['valor'] ?? '—') . '</div>'
        . $meta
        . '<div class="kpi-footer">' . $delta . ($delta && !empty($o['sub']) ? ' · ' : '') . ($o['sub'] ?? '') . '</div>'
        . '</' . $tag . '>';
}

/** Painel com cabeçalho (título + link "Abrir →") e corpo. */
function dwPainel(string $titulo, string $corpo, ?string $href = null, string $acao = 'Abrir', string $extra = ''): string
{
    return '<div class="panel dw-panel">'
        . '<div class="panel-header"><span class="panel-title">' . $titulo . '</span>'
        . '<span class="dw-head-r">' . $extra
        . ($href ? '<a class="panel-action" href="' . dwE($href) . '">' . dwE($acao) . ' →</a>' : '')
        . '</span></div>'
        . '<div class="dw-body">' . $corpo . '</div>'
        . '</div>';
}

/**
 * Linha de lista, clicável.
 * $o: href, num (rótulo à esquerda), titulo, sub (HTML), valor, valor_sub, pct (barra),
 *     badge (texto), badge_cor (red|amber|teal|blue), vivo (bolinha pulsando), title.
 */
function dwLinha(array $o): string
{
    $href = $o['href'] ?? null;
    $tag  = $href ? 'a' : 'div';
    $attr = $href ? ' href="' . dwE($href) . '"' : '';
    $badge = !empty($o['badge'])
        ? '<span class="dw-badge ' . dwE($o['badge_cor'] ?? 'amber') . '">' . dwE($o['badge']) . '</span>' : '';
    $barra = '';
    if (isset($o['pct']) && $o['pct'] !== null) {
        $p = (float) $o['pct'];
        $barra = '<div class="dash-bar"><div class="dash-bar-fill' . ($p > 100 ? ' over' : ($p >= 100 ? ' ok' : '')) . '" style="width:' . min(100, max(0, round($p))) . '%"></div></div>';
    }
    return '<' . $tag . ' class="dash-row' . ($href ? ' dw-link' : '') . '"' . $attr . '>'
        . (isset($o['num']) ? '<span class="dash-num">' . (!empty($o['vivo']) ? '<span class="dash-live"></span>' : '') . dwE($o['num']) . '</span>' : '')
        . '<div class="dash-row-main">'
        . '<div class="dash-row-t"' . (!empty($o['title']) ? ' title="' . dwE($o['title']) . '"' : '') . '>' . dwE($o['titulo'] ?? '') . $badge . '</div>'
        . (isset($o['sub']) && $o['sub'] !== '' ? '<div class="dash-row-s">' . $o['sub'] . '</div>' : '')
        . $barra
        . '</div>'
        . (isset($o['valor']) ? '<div class="dash-row-r"><span class="dash-row-v">' . $o['valor'] . '</span>'
            . (isset($o['valor_sub']) ? '<span class="dash-row-s">' . $o['valor_sub'] . '</span>' : '') . '</div>' : '')
        . '</' . $tag . '>';
}

function dwVazio(string $msg): string
{
    return '<div class="empty-row">' . $msg . '</div>';
}

/** Pílulas-resumo clicáveis no alto de um painel: [[rótulo, valor, href, cor], ...] */
function dwPilulas(array $itens): string
{
    $h = '<div class="dw-pills">';
    foreach ($itens as [$rot, $val, $href, $cor]) {
        $tag = $href ? 'a' : 'div';
        $h .= '<' . $tag . ' class="dw-pill ' . dwE($cor ?? '') . '"' . ($href ? ' href="' . dwE($href) . '"' : '') . '>'
            . '<span class="dw-pill-v">' . $val . '</span><span class="dw-pill-l">' . dwE($rot) . '</span></' . $tag . '>';
    }
    return $h . '</div>';
}

/**
 * Gráfico Chart.js, montado pelo dashboard.js.
 * $cfg: tipo (bar|line), labels, series: [[rótulo, dados, cor (variável CSS ou hex), tipo opcional]],
 *       links: URL por posição (clicar na barra abre), formato: num|moeda, empilhado: bool.
 */
function dwGrafico(array $cfg, int $altura = 220): string
{
    return '<div class="chart-wrap" style="height:' . $altura . 'px"><canvas data-chart="'
        . dwE(json_encode($cfg, JSON_UNESCAPED_UNICODE)) . '"></canvas></div>';
}

/** Valor que não cabe na conta (ERP offline, sem permissão…) */
function dwSemErp(): string
{
    return dwVazio('⚠ ERP offline — sem dados agora. Tente atualizar em instantes.');
}

/**
 * Link só se o usuário pode abrir a tela; senão tenta $alt; senão null (sem link).
 * Assim nenhum clique do Dashboard leva a uma tela "sem permissão".
 */
function dwLink(array $c, string $href, ?string $alt = null): ?string
{
    $caminho = (string) parse_url($href, PHP_URL_PATH);
    if (dashPaginaPermitida($caminho, null, (int) $c['uid'])) {
        return $href;
    }
    return $alt !== null ? dwLink($c, $alt) : null;
}
