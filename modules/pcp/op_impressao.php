<?php
declare(strict_types=1);
require_once $_SERVER['DOCUMENT_ROOT'] . '/config/config.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/modules/login/auth.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/shared/op_impressao.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/shared/op_trello.php';

// ══════════════════════════════════════════════════════════════════════════════
//  DOMBAG — Impressão da OP  (/pcp/painel-ops/imprimir?op=N)
//  Aberta pelo Painel de OPs; a permissão do Painel cobre esta página.
//  Folhas A4: OP e materiais, ficha de corte (sacaria) ou ficha técnica, plano de
//  corte e costura (big bag), impressão com a arte do Trello, qualidade/análise.
//  OP com mais de um produto: cada produto é impresso separado. Sem &item=N a
//  tela mostra os produtos para escolher; com ele, só as folhas daquele produto.
//  Ações: ?arte=1 (imagem da prova), ?recarregar=1 (busca o Trello de novo),
//  POST acao=ler_prova (IA lê os dados da prova).
// ══════════════════════════════════════════════════════════════════════════════

$opNum = (int) ($_GET['op'] ?? $_POST['op'] ?? 0);
$pdo = dbPDO();

function opH($v): string { return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); }

// ── Imagem da prova (servida pela tela: a pasta não abre direto) ──────────────
if (isset($_GET['arte'])) {
    $ped = (int) ($_GET['pedido'] ?? 0);
    $cache = $ped ? optCache($pdo, $ped) : null;
    if (!optArteValida($cache)) { http_response_code(404); exit; }
    $arq = optArquivo($cache);
    header('Content-Type: ' . ($cache['OPA_MIME'] ?: 'image/jpeg'));
    header('Cache-Control: private, max-age=3600');
    readfile($arq);
    exit;
}

// ── IA lê os dados da prova ────────────────────────────────────────────────────
if (($_POST['acao'] ?? '') === 'ler_prova') {
    header('Content-Type: application/json; charset=utf-8');
    try {
        $dados = optLerProva($pdo, (int) ($_POST['pedido'] ?? 0));
        echo json_encode(['ok' => true, 'dados' => $dados], JSON_UNESCAPED_UNICODE);
    } catch (Throwable $e) {
        $ped = (int) ($_POST['pedido'] ?? 0);
        if ($ped) $pdo->prepare('UPDATE OP_ARTE SET OPA_DADOS = ?, OPA_LIDO_EM = NOW() WHERE OPA_PEDIDO = ?')
            ->execute([json_encode(['erro' => $e->getMessage()], JSON_UNESCAPED_UNICODE), $ped]);
        echo json_encode(['ok' => false, 'erro' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
    }
    exit;
}

// ── Dados ──────────────────────────────────────────────────────────────────────
$erro = '';
$op = null;
if ($opNum <= 0) {
    $erro = 'Informe o número da OP.';
} else {
    $pg = dbPG();
    if (!$pg) {
        $erro = 'Sem conexão com o Yzidro agora. Tente de novo em instantes.';
    } else {
        try {
            $raw = opiBuscar($pg, $opNum);
            if (!$raw) $erro = 'A OP ' . $opNum . ' não existe no Yzidro.';
            else $op = opiMontar($raw, date('Y-m-d'));
        } catch (Throwable $e) {
            error_log('[OP_IMPRESSAO] ' . $e->getMessage());
            $erro = 'Não foi possível ler a OP no Yzidro: ' . $e->getMessage();
        }
    }
}

// Um produto por impressão: com mais de um item na OP, escolher qual
$itemSel = (int) ($_GET['item'] ?? 0);
$escolher = null;      // itens para a tela de escolha
if ($op && count($op['itens']) > 1) {
    $so = $itemSel ? opiSoItem($op, $itemSel) : null;
    if ($so) {
        $op = $so;
    } else {
        $escolher = $op;
        $op = null;
    }
} elseif ($op && $op['itens']) {
    $itemSel = $op['itens'][0]['n'];
}
$urlOp = $op ? '/pcp/painel-ops/imprimir?op=' . $op['op'] . (!empty($op['total_itens']) ? '&item=' . $itemSel : '') : '';

$arte = ['ok' => false, 'cache' => null, 'aviso' => ''];
$prova = null;
$iaOk = false;
if ($op && $op['tem_impressao']) {
    if (isset($_GET['recarregar'])) {
        optArte($pdo, $op['pedido'], true);
        header('Location: ' . $urlOp);
        exit;
    }
    try {
        $arte = optArte($pdo, $op['pedido']);
    } catch (Throwable $e) {
        error_log('[OP_IMPRESSAO] arte: ' . $e->getMessage());
        $arte['aviso'] = ($e instanceof PDOException && $e->getCode() === '42S02')
            ? 'A tabela da arte ainda não existe: rode a migration 2026_12_23_02_op_arte em Admin → Migrations.'
            : 'Não foi possível buscar a arte no Trello agora.';
    }
    $prova = $arte['ok'] ? optDados($arte['cache']) : null;
    require_once $_SERVER['DOCUMENT_ROOT'] . '/shared/precificacao.php';
    $iaOk = pzIaProvedor() !== '';
}
$provaOk = $prova && empty($prova['erro']);
$corte = 100.0;
if ($arte['ok']) {
    $pct = (float) ($prova['rodape_inicio_pct'] ?? 0);
    if ($provaOk && $pct >= 50 && $pct <= 98) $corte = $pct;
    elseif (optPareceProva((string) ($arte['cache']['OPA_ANEXO_NOME'] ?? ''))) $corte = 87.0;
}

// ── Desenhos ───────────────────────────────────────────────────────────────────

function opSvgSaco(array $it, ?array $face): string
{
    $s = $it['sac'];
    $K = 2.3; $W = 300; $Hh = 300;
    $w = $s['L'] * $K; $h = $s['corte'] * $K; $x0 = ($W - $w) / 2 + 10; $y0 = 38; $y1 = $y0 + $h; $dob = max(0, $s['extra']) * $K;
    $id = 'a' . $it['n'];
    $seta = static fn ($a, $b, $c, $d) => "<line x1='$a' y1='$b' x2='$c' y2='$d' stroke='#324A78' stroke-width='1' marker-start='url(#$id)' marker-end='url(#$id)'/>";
    $area = '';
    if ($face && preg_match('/(\d+(?:[.,]\d+)?)\s*[xX×]\s*(\d+(?:[.,]\d+)?)/', (string) ($face['area'] ?? ''), $m) && isset($face['margem_lateral_cm'], $face['margem_topo_cm'])) {
        $aL = (float) str_replace(',', '.', $m[1]); $aA = (float) str_replace(',', '.', $m[2]);
        $ax = $x0 + (float) $face['margem_lateral_cm'] * $K; $ay = $y0 + (float) $face['margem_topo_cm'] * $K;
        $area = "<rect x='$ax' y='$ay' width='" . ($aL * $K) . "' height='" . ($aA * $K) . "' fill='#a6192e' fill-opacity='.12' stroke='#a6192e' stroke-width='1.2' stroke-dasharray='5 3'/>"
              . "<text x='" . ($x0 + $w / 2) . "' y='" . ($ay + $aA * $K / 2) . "' text-anchor='middle' font-size='12' font-weight='700' fill='#a6192e'>área impressa</text>"
              . "<text x='" . ($x0 + $w / 2) . "' y='" . ($ay + $aA * $K / 2 + 15) . "' text-anchor='middle' font-size='12' fill='#a6192e'>" . opH(opiNumCurto($aL, 1) . ' x ' . opiNumCurto($aA, 1)) . " cm</text>";
    } elseif (!$it['tem_impressao']) {
        $area = "<text x='" . ($x0 + $w / 2) . "' y='" . ($y0 + ($h - $dob) / 2 + 4) . "' text-anchor='middle' font-size='12' fill='#8a93a5'>sem impressão</text>";
    } else {
        $area = "<text x='" . ($x0 + $w / 2) . "' y='" . ($y0 + ($h - $dob) / 2 + 4) . "' text-anchor='middle' font-size='12' fill='#a6192e'>impresso (ver arte)</text>";
    }
    $boca = $s['valvulada'] ? 'válvula na boca*' : 'boca aberta*';
    $fundo = $s['valvulada'] ? 'fundo: costura simples*' : 'fundo: dobra ' . $s['extra'] . ' cm + costura simples*';
    $mx = $x0 + $w / 2; $ml = $y0 + ($h - $dob) / 2; $mr = $y0 + $h / 2;
    return "<svg viewBox='0 0 $W $Hh' role='img' aria-label='Desenho do saco'>
  <defs><marker id='$id' viewBox='0 0 8 8' refX='4' refY='4' markerWidth='7' markerHeight='7' orient='auto-start-reverse'><path d='M0,1 L4,4 L0,7' fill='none' stroke='#324A78' stroke-width='1.2'/></marker></defs>
  <rect x='$x0' y='$y0' width='$w' height='$h' fill='#f3f5f8' stroke='#324A78' stroke-width='1.6'/>
  <rect x='$x0' y='" . ($y1 - $dob) . "' width='$w' height='$dob' fill='#dde5f1'/>
  <line x1='$x0' y1='" . ($y1 - $dob) . "' x2='" . ($x0 + $w) . "' y2='" . ($y1 - $dob) . "' stroke='#324A78' stroke-width='.8' stroke-dasharray='2 3'/>
  <line x1='" . ($x0 + 3) . "' y1='" . ($y1 - $dob / 2) . "' x2='" . ($x0 + $w - 3) . "' y2='" . ($y1 - $dob / 2) . "' stroke='#007aa0' stroke-width='1.2' stroke-dasharray='4 2.5'/>
  $area
  " . $seta($x0, $y0 - 16, $x0 + $w, $y0 - 16) . "<text x='$mx' y='" . ($y0 - 21) . "' text-anchor='middle' font-size='13' font-weight='700' fill='#14213d'>{$s['L']} cm (tubular)</text>
  " . $seta($x0 - 14, $y0, $x0 - 14, $y1 - $dob) . "<text x='" . ($x0 - 20) . "' y='$ml' text-anchor='middle' font-size='13' font-weight='700' fill='#14213d' transform='rotate(-90 " . ($x0 - 20) . " $ml)'>{$s['C']} cm útil</text>
  " . $seta($x0 + $w + 14, $y0, $x0 + $w + 14, $y1) . "<text x='" . ($x0 + $w + 22) . "' y='$mr' text-anchor='middle' font-size='13' font-weight='700' fill='#007aa0' transform='rotate(90 " . ($x0 + $w + 22) . " $mr)'>corte {$s['corte']} cm</text>
  <text x='$mx' y='" . ($y0 + 14) . "' text-anchor='middle' font-size='12' fill='#55627a'>$boca</text>
  <text x='$mx' y='" . ($y1 + 16) . "' text-anchor='middle' font-size='12' fill='#55627a'>$fundo</text>
</svg>";
}

function opSvgBag(array $it): string
{
    $b = $it['bag'];
    $k = 1.5; $L = max(40, $b['L']) * $k; $A = max(40, $b['A']) * $k; $x0 = 60; $y0 = 120; $x1 = $x0 + $L; $y1 = $y0 + $A; $vw = 40 * $k; $vh = 50 * $k; $cx = $x0 + $L / 2;
    $cos = static fn ($a, $c, $y) => "<line x1='$a' y1='$y' x2='$c' y2='$y' stroke='#007aa0' stroke-width='.9' stroke-dasharray='3 2'/>";
    $lab = static fn ($t, $px, $py, $ly) => "<line x1='$px' y1='$py' x2='219' y2='" . ($ly - 4) . "' stroke='#8a93a5' stroke-width='.7'/><circle cx='$px' cy='$py' r='2' fill='#324A78'/><text x='222' y='$ly' font-size='11.5' fill='#14213d'>" . opH($t) . "</text>";
    $alca = static function ($x) use ($y0, $k) {
        return "<path d='M$x " . ($y0 + 30 * $k) . " V" . ($y0 - 16) . " Q$x " . ($y0 - 40) . ' ' . ($x + 14) . ' ' . ($y0 - 40) . ' Q' . ($x + 28) . ' ' . ($y0 - 40) . ' ' . ($x + 28) . ' ' . ($y0 - 16) . " V$y0' fill='none' stroke='#6b7fa8' stroke-width='9' stroke-linecap='round'/>"
             . "<rect x='" . ($x - 5) . "' y='" . ($y0 + 4) . "' width='10' height='" . (30 * $k - 6) . "' fill='none' stroke='#007aa0' stroke-width='.9'/>";
    };
    $p = "<svg viewBox='0 0 390 " . ($y1 + 110) . "' role='img' aria-label='Desenho do big bag'>
  <defs><marker id='bg$it[n]' viewBox='0 0 8 8' refX='4' refY='4' markerWidth='7' markerHeight='7' orient='auto-start-reverse'><path d='M0,1 L4,4 L0,7' fill='none' stroke='#324A78' stroke-width='1.2'/></marker></defs>";
    $labs = [];
    if ($b['vs']) {
        $p .= "<rect x='" . ($cx - $vw / 2) . "' y='" . ($y0 - $vh) . "' width='$vw' height='$vh' fill='#fff' stroke='#324A78' stroke-width='1.3'/>"
            . "<line x1='" . ($cx - $vw / 2 - 4) . "' y1='" . ($y0 - $vh + 16) . "' x2='" . ($cx + $vw / 2 + 4) . "' y2='" . ($y0 - $vh + 16) . "' stroke='#b4540a' stroke-width='2.4'/>";
        $labs[] = ['Válvula superior Ø40 × 50*', $cx + $vw / 2, $y0 - $vh + 30];
    }
    $p .= "<rect x='$x0' y='$y0' width='$L' height='$A' fill='#f4f2ec' stroke='#324A78' stroke-width='1.6'/>";
    if ($b['tem_liner']) { $p .= "<rect x='" . ($x0 + 7) . "' y='" . ($y0 + 7) . "' width='" . ($L - 14) . "' height='" . ($A - 14) . "' fill='none' stroke='#8a93a5' stroke-width='.8' stroke-dasharray='6 4'/>"; }
    $p .= ($b['tampa'] ? $cos($x0 + 3, $x1 - 3, $y0 + 4) . $cos($x0 + 3, $x1 - 3, $y0 + 8) : $cos($x0 + 3, $x1 - 3, $y0 + 5)) . $cos($x0 + 3, $x1 - 3, $y1 - 4) . $cos($x0 + 3, $x1 - 3, $y1 - 8);
    if ($it['tem_impressao']) {
        $p .= "<rect x='" . ($x0 + 22) . "' y='" . ($y0 + 62) . "' width='" . ($L - 44) . "' height='" . max(30, $A - 150) . "' fill='#a6192e' fill-opacity='.08' stroke='#a6192e' stroke-width='1' stroke-dasharray='5 3'/>"
            . "<text x='$cx' y='" . ($y0 + 62 + max(30, $A - 150) / 2 + 4) . "' text-anchor='middle' font-size='11' fill='#a6192e'>impressão</text>";
    }
    if ($b['porta']) { $p .= "<rect x='" . ($x1 - 26) . "' y='" . ($y1 - 46) . "' width='16' height='32' fill='#fff' stroke='#324A78'/>"; }
    $p .= $alca($x0 + 6) . $alca($x1 - 34);
    if ($b['vi']) {
        $p .= "<rect x='" . ($cx - $vw / 2) . "' y='$y1' width='$vw' height='$vh' fill='#fff' stroke='#324A78' stroke-width='1.3' stroke-dasharray='5 3'/>"
            . "<line x1='" . ($cx - $vw / 2 - 4) . "' y1='" . ($y1 + 18) . "' x2='" . ($cx + $vw / 2 + 4) . "' y2='" . ($y1 + 18) . "' stroke='#b4540a' stroke-width='2.4'/>"
            . "<line x1='" . ($cx - $vw / 2 - 4) . "' y1='" . ($y1 + $vh - 16) . "' x2='" . ($cx + $vw / 2 + 4) . "' y2='" . ($y1 + $vh - 16) . "' stroke='#b4540a' stroke-width='2.4'/>";
    }
    $p .= "<line x1='" . ($x0 - 16) . "' y1='$y0' x2='" . ($x0 - 16) . "' y2='$y1' stroke='#324A78' marker-start='url(#bg$it[n])' marker-end='url(#bg$it[n])'/>"
        . "<text x='" . ($x0 - 22) . "' y='" . ($y0 + $A / 2) . "' text-anchor='middle' font-size='13' font-weight='700' fill='#14213d' transform='rotate(-90 " . ($x0 - 22) . ' ' . ($y0 + $A / 2) . ")'>{$b['A']} cm</text>"
        . "<line x1='$x0' y1='" . ($y0 + 152) . "' x2='$x1' y2='" . ($y0 + 152) . "' stroke='#324A78' marker-start='url(#bg$it[n])' marker-end='url(#bg$it[n])'/>"
        . "<text x='$cx' y='" . ($y0 + 168) . "' text-anchor='middle' font-size='13' font-weight='700' fill='#14213d'>{$b['L']} cm</text>";
    if ($b['alca_cm']) $labs[] = ['Alça ' . ($b['alca_larg'] ? $b['alca_larg'] . ' mm · ' : '') . ($b['carga'] ? opiNum($b['carga']) . ' kg · ' : '') . opiNum($b['alca_cm']) . ' cm', $x1 - 6, $y0 - 40];
    $labs[] = [$b['tampa'] ? 'Tampa, costura dupla*' : 'Topo aberto, bainha*', $x1 - 4, $y0 + 6];
    $labs[] = ['Fixação 30 cm, caixa com X*', $x1 - 34, $y0 + 30];
    $labs[] = ['Corpo ' . ($b['gram_tecido'] ? $b['gram_tecido'] . ' g' : ''), $x1 - 2, $y0 + 110];
    if ($b['tem_liner']) $labs[] = ['Liner', $x1 - 7, $y0 + 150];
    if ($b['porta']) $labs[] = ['Porta-etiqueta', $x1 - 18, $y1 - 30];
    $labs[] = ['Fundo, costura dupla*', $x1 - 4, $y1 - 6];
    if ($b['vi']) $labs[] = ['Válvula de descarga Ø40 × 50*', $cx + $vw / 2, $y1 + 40];
    $ly = 22;
    $passo = max(22, ($y1 + 90 - 22) / max(1, count($labs)));
    foreach ($labs as $l) { $p .= $lab($l[0], $l[1], $l[2], (int) $ly); $ly += $passo; }
    return $p . '</svg>';
}

// ── Pedaços de HTML ────────────────────────────────────────────────────────────

function opCab(array $op, string $t, string $s, int $f, int $tot): string
{
    return "<header class='cab'><img src='/public/img/marca/logo-iso.png' alt='Dom Bag Embalagens Industriais'>"
        . "<div class='meio'><div class='t'>" . opH($t) . "</div><div class='s'>" . opH($s) . " · folha $f de $tot</div></div>"
        . "<div class='op'><div class='n'>OP {$op['op']}</div><svg class='bc' data-op='{$op['op']}' aria-label='Código de barras da OP'></svg></div></header>";
}

function opRod(array $op, string $x = ''): string
{
    return "<footer class='rod'><span>OP {$op['op']}" . ($op['pedido'] ? ' · pedido ' . $op['pedido'] : '') . opH($x) . "</span><span>Impresso em " . date('d/m/Y H:i') . ' · fonte: Yzidro' . ($op['tem_impressao'] ? ' e Trello' : '') . '</span></footer>';
}

function opQtdMat(array $m, float $q): string
{
    $un = $m['un'];
    if ($un === 'KG') return opiNum($q, $q < 10 ? 2 : 1) . ' kg';
    if ($un === 'MT' || $un === 'M') {
        $t = opiNum($q) . ' m';
        if ($m['fator'] > 0 && $m['un2'] === 'KG' && $q >= 100) $t .= ' (≈ ' . opiNum($q / $m['fator'], 2) . ' kg)';
        return $t;
    }
    return opiNumCurto($q, 2) . ' ' . strtolower($un);
}

function opAlertas(array $al): string
{
    return implode('', array_map(static fn ($a) => "<div class='alerta'><b>" . opH($a[0]) . ":</b> " . opH($a[1]) . '</div>', $al));
}

function opLinhas(int $cols, int $n): string
{
    return str_repeat('<tr>' . str_repeat('<td></td>', $cols) . '</tr>', $n);
}

function opBarras(array $c, int $casasG = 1): string
{
    $prev = $c['mat']['por'];
    $max = max($prev, ...array_column($c['serie'], 'v')) * 1.08 ?: 1;
    $kg = $c['mat']['un'] === 'KG';
    $fmt = static fn ($v) => $kg && $prev < 0.5 ? opiNumCurto($v * 1000, $casasG) . ' g' : opiNumCurto($v, 3) . ' ' . strtolower($c['mat']['un']);
    $h = '';
    foreach ($c['serie'] as $s) {
        $h .= "<div class='barra'><span>OP {$s['op']}</span><span class='tr'><i class='" . ($s['v'] > $prev * 1.1 ? 'alto' : '') . "' style='width:" . round($s['v'] / $max * 100, 1) . "%'></i><em style='left:" . round($prev / $max * 100, 1) . "%'></em></span><span class='v'>" . $fmt($s['v']) . '</span></div>';
    }
    $nota = $c['sem_baixa'] ? 'sem baixa nessas OPs' : ($c['igual_ficha'] ? 'baixa sempre igual à ficha: sem pesagem' : ($c['mediana'] !== null ? 'mediana ' . $fmt($c['mediana']) : ''));
    return $h . "<div class='leg'><i style='background:var(--sky)'></i>ficha " . $fmt($prev) . ($nota ? ' · ' . opH($nota) : '') . '</div>';
}

function opArte(array $op, array $arte, float $corte, ?array $prova, bool $iaOk): string
{
    if (!$arte['ok']) {
        $av = $arte['aviso'] ?: 'Sem arte do Trello para o pedido ' . $op['pedido'] . '.';
        return "<div class='vazio'><div><b>Arte não encontrada</b>" . opH($av) . ' Cole a arte aprovada aqui antes de liberar a impressão.</div></div>';
    }
    $c = $arte['cache'];
    $src = '/pcp/painel-ops/imprimir?arte=1&pedido=' . $op['pedido'] . '&v=' . rawurlencode((string) $c['OPA_ANEXO_ID']);
    $img = "<img src='" . opH($src) . "' alt='Prova da arte do pedido {$op['pedido']}'>";
    $sz = @getimagesize(optArquivo($c));
    $caixa = ($corte < 100 && $sz && $sz[0] > 0 && $sz[1] > 0)
        ? "<div class='crop' style='aspect-ratio:" . $sz[0] . ' / ' . round($sz[1] * $corte / 100, 1) . ';--ar:' . round($sz[0] / ($sz[1] * $corte / 100), 4) . "'>$img</div>"
        : $img;
    if (!$sz) $corte = 100;
    $leg = 'Anexo "' . $c['OPA_ANEXO_NOME'] . '" do cartão "' . $c['OPA_CARD_NOME'] . '" no Trello' . ($corte < 100 ? ', sem o rodapé com orçamento e vendedor' : '') . '.';
    return "<figure class='arte'>$caixa<figcaption>" . opH($leg) . '</figcaption></figure>';
}

// ── Folhas ─────────────────────────────────────────────────────────────────────

function opFolhaOp(array $op, int $f, int $tot, ?array $prova): string
{
    $h = "<article class='folha'>" . opCab($op, 'Ordem de Produção', 'Emitida em ' . $op['emissao'], $f, $tot);
    $h .= "<h2>Pedido e cliente</h2><div class='campos'>"
        . "<div class='big'><span>Cliente</span><b>" . opH($op['cliente'] ?: '—') . '</b></div>'
        . '<div><span>Cidade</span><b>' . opH($op['cidade'] ?: '—') . '</b></div>'
        . "<div class='big'><span>Pedido</span><b>" . ($op['pedido'] ?: '—') . '</b></div>'
        . '<div><span>Data do pedido</span><b>' . opH($op['data_ped'] ?: '—') . '</b></div>'
        . "<div class='big" . ($op['vencida'] ? ' venc' : '') . "'><span>Saída " . ($op['faturado'] ? '(faturado)' : 'prevista' . ($op['vencida'] ? ' · vencida' : '')) . '</span><b>' . opH($op['saida'] ?: '—') . '</b></div>'
        . ($op['cliche'] ? '<div><span>Clichê</span><b>' . opH($op['cliche']) . '</b></div>' : '')
        . ($op['lote_cli'] ? '<div><span>Lote do cliente</span><b>' . opH($op['lote_cli']) . '</b></div>' : '')
        . ($op['obs'] ? "<div style='grid-column:1/-1'><span>Observação do pedido</span><b>" . opH(implode(' · ', $op['obs'])) . '</b></div>' : '')
        . '</div>';

    $h .= "<h2>" . (!empty($op['total_itens']) ? "Produto desta impressão <span class='r'>item {$op['itens'][0]['n']} de {$op['total_itens']} da OP</span>" : 'Itens a produzir') . "</h2><div class='scroll'><table class='stack'><thead><tr><th>Item</th><th>Código</th><th>Produto</th><th class='n'>Quantidade</th><th class='n'>Fardos</th></tr></thead><tbody>";
    foreach ($op['itens'] as $it) {
        $h .= "<tr><td>{$it['n']}</td><td>{$it['cod']}</td><td>" . opH($it['nome']) . "</td><td class='n'>" . opiNum($it['qtd']) . " un</td><td class='n'>" . (isset($it['fardos']) ? $it['fardos'] . ' de ' . $it['sac']['fardo'] : '—') . '</td></tr>';
    }
    $h .= '</tbody></table></div>';

    // Roteiro pelas etapas da OP
    $eps = [];
    foreach ($op['itens'] as $it) foreach ($it['mats'] as $m) if ($m['ep']) $eps[$m['ep']] = true;
    $pecas = array_unique(array_map(static fn ($e) => mb_strtolower(OPI_EP_NOMES[$e] ?? ''), array_keys(array_intersect_key($eps, array_flip(OPI_EP_CORTE)))));
    $rota = [['Separação', 'Materiais da lista abaixo', false]];
    $temImp = $op['tem_impressao'];
    if ($op['tem_bag']) {
        $nomesPecas = [];
        foreach ($op['itens'] as $it) foreach (($it['pecas'] ?? []) as $pc) $nomesPecas[] = mb_strtolower($pc['nome']);
        $rota[] = ['Corte', 'Peças: ' . implode(', ', array_unique($nomesPecas ?: array_filter($pecas))), false];
        $rota[] = ['Impressão', $temImp ? 'Impressão Bag' : 'Produto sem impressão', !$temImp];
        foreach ([7, 9, 10, 8, 17, 18] as $e) if (isset($eps[$e])) $rota[] = [OPI_EP_NOMES[$e], '', false];
        $rota[] = ['Análise', 'Leitura do NSU de cada bag', false];
    } else {
        if ($temImp) $rota[] = ['Impressão', 'Antes do corte', false];
        $rota[] = ['Corte e costura', 'Corte e costura do fundo · Corte Sacaria', false];
        if (!$temImp) $rota[] = ['Impressão', 'Produto sem impressão', true];
        $rota[] = ['Inspeção e fardos', 'Amostra por fardo', false];
    }
    $h .= "<h2>Roteiro</h2><div class='rota'>" . implode('', array_map(static fn ($r) => "<div class='" . ($r[2] ? 'na' : '') . "'><b>" . opH($r[0]) . '</b>' . opH($r[2] ? 'Não se aplica' : $r[1]) . '</div>', $rota)) . '</div>';

    // Separação: materiais somados entre os itens
    $mats = [];
    foreach ($op['itens'] as $it) foreach ($it['mats'] as $m) {
        $k = $m['cod'];
        if (!isset($mats[$k])) $mats[$k] = ['m' => $m, 'q' => 0.0, 'para' => []];
        $mats[$k]['q'] += $m['total'];
        $mats[$k]['para'][] = count($op['itens']) > 1 ? $it['curto'] : (OPI_EP_NOMES[$m['ep']] ?? '');
    }
    $h .= "<h2>Separação de materiais <span class='r'>almoxarifado</span></h2><div class='scroll'><table class='stack'><thead><tr><th>Código</th><th>Material</th><th>Para</th><th class='n'>Previsto</th><th>Lote entregue</th><th class='n'>Qtd entregue</th><th>Visto</th></tr></thead><tbody>";
    foreach ($mats as $x) {
        $para = implode(', ', array_unique(array_filter($x['para'])));
        $h .= "<tr><td>{$x['m']['cod']}</td><td>" . opH($x['m']['nome']) . '</td><td>' . opH($para) . "</td><td class='n'>" . opQtdMat($x['m'], $x['q']) . '</td><td>' . ($x['m']['lote'] ? '' : '<span class="td-muted">sem lote</span>') . '</td><td></td><td></td></tr>';
    }
    if ($temImp && !array_filter($mats, static fn ($x) => $x['m']['papel'] === 'tinta')) {
        $pant = [];
        foreach (($prova['faces'] ?? []) as $fc) foreach (($fc['pantones'] ?? []) as $p) if (trim((string) $p) !== '') $pant[trim((string) $p)] = true;
        $lista = $pant ? array_keys($pant) : ['cores da prova'];
        foreach ($lista as $p) $h .= '<tr><td>—</td><td>TINTA ' . opH(mb_strtoupper($p)) . "</td><td>Impressão</td><td class='n'>sem previsão</td><td></td><td></td><td></td></tr>";
    }
    $h .= '</tbody></table></div>';

    $al = $op['alertas'];
    foreach ($op['itens'] as $it) foreach ($it['alertas'] as $a) $al[] = [$a[0] . (count($op['itens']) > 1 ? ' (' . $it['curto'] . ')' : ''), $a[1]];
    $h .= opAlertas($al);

    $h .= "<h2>Liberação</h2><div class='campos'><div><span>Data de início programada</span><b>&nbsp;</b></div>"
        . ($temImp ? "<div><span>Arte e clichê</span><b><span class='cx'></span>Na fábrica <span class='cx'></span>Falta</b></div>" : '')
        . "<div><span>Liberado pelo PCP</span><b>&nbsp;</b></div></div>";
    return $h . opRod($op) . '</article>';
}

function opFolhaImpressao(array $op, array $it, int $f, int $tot, array $arte, float $corte, ?array $prova, bool $iaOk): string
{
    $provaOk = $prova && empty($prova['erro']);
    $bag = $it['tipo'] === 'bag';
    $maq = $bag ? 'Impressão Bag' : (!empty($it['sac']['cilindro']) ? 'Flexo' : '');
    $faces = $provaOk ? ($prova['faces'] ?? []) : [];
    $nFaces = $faces ? count($faces) : ($it['faces_hist']['faces'] ?? 0);
    $solv = opiAchar($it['mats'], 'solvente');
    $h = "<article class='folha'>" . opCab($op, 'Ficha de impressão', $it['nome'], $f, $tot);
    $h .= "<div class='campos'>"
        . "<div class='big'><span>Máquina</span><b>" . opH($maq ?: '______') . ($maq === 'Flexo' ? "<span class='est'>*</span>" : '') . '</b></div>'
        . (!empty($it['sac']['cilindro']) ? "<div class='big'><span>Cilindro</span><b>{$it['sac']['cilindro']} cm</b></div>" : '')
        . "<div class='big'><span>Cores (frente x verso)</span><b>" . opH($provaOk && ($prova['cores'] ?? '') !== '' ? $prova['cores'] : '______') . '</b></div>'
        . "<div class='big'><span>Faces</span><b>" . ($nFaces ?: '______') . (!$faces && $nFaces ? "<span class='est'>*</span>" : '') . '</b></div>'
        . "<div class='big'><span>Quantidade</span><b>" . opiNum($it['qtd']) . ' un</b></div></div>';

    $h .= "<h2>Arte aprovada <span class='r'>" . ($arte['ok'] ? 'cartão do pedido ' . $op['pedido'] . ' no Trello' : 'Trello') . '</span></h2>' . opArte($op, $arte, $corte, $prova, $iaOk);

    if ($faces) {
        $h .= "<div class='faces'>";
        foreach ($faces as $fc) {
            $pant = array_values(array_filter(array_map('trim', array_map('strval', $fc['pantones'] ?? []))));
            $marg = [];
            if (isset($fc['margem_lateral_cm'])) $marg[] = opiNumCurto((float) $fc['margem_lateral_cm'], 1) . ' cm nas laterais';
            if (isset($fc['margem_topo_cm'])) $marg[] = opiNumCurto((float) $fc['margem_topo_cm'], 1) . ' cm em cima';
            if (isset($fc['margem_base_cm'])) $marg[] = opiNumCurto((float) $fc['margem_base_cm'], 1) . ' cm embaixo';
            $h .= "<div class='face'><h3>" . opH(($fc['nome'] ?? 'Face') . ' · ' . count($pant) . (count($pant) === 1 ? ' cor' : ' cores')) . '</h3>'
                . (($fc['area'] ?? '') !== '' ? '<p>Área impressa <b>' . opH($fc['area']) . '</b></p>' : '')
                . ($marg ? '<p>Margens: <b>' . opH(implode(', ', $marg)) . '</b></p>' : '')
                . "<div class='pant'>" . implode('', array_map(static function ($p) {
                    $cor = opiCorPantone($p);
                    return '<span>' . ($cor ? "<i style='background:" . opH($cor) . "'></i>" : "<i class='sem'></i>") . 'Pantone ' . opH($p) . '</span>';
                }, $pant)) . '</div></div>';
        }
        $h .= "</div><p class='obs'>Dados lidos da prova pela IA do sistema" . ($arte['cache']['OPA_LIDO_EM'] ?? '' ? ' em ' . opH(date('d/m/Y H:i', strtotime((string) $arte['cache']['OPA_LIDO_EM']))) : '') . '. Amostras de cor aproximadas; a cor vale pelo Pantone.' . ($maq === 'Flexo' ? " <span class='est'>*</span> Máquina deduzida do cilindro no nome do produto." : '') . '</p>';
        $conf = opiConferirProva($prova, $it);
        if ($conf) {
            $h .= "<h2>Conferência da prova com o produto</h2><div class='conf'>" . implode('', array_map(static fn ($c) => "<div class='" . ($c[3] ? 'ok' : 'no') . "'><span>" . opH($c[0]) . '</span><b>' . opH($c[1]) . '</b> · ' . opH($c[2]) . '</div>', $conf)) . '</div>';
        }
    } else {
        $msg = !$arte['ok'] ? '' : ($prova && !empty($prova['erro']) ? 'A IA não conseguiu ler a prova (' . $prova['erro'] . '). Preencha à mão.' : ($iaOk ? 'Lendo os dados da prova com a IA do sistema…' : 'Nenhuma IA configurada no sistema: preencha à mão.'));
        $h .= "<h2>Dados da prova</h2>" . ($msg ? "<p class='obs' id='provaStatus'>" . opH($msg) . '</p>' : '')
            . "<div class='campos'><div><span>Prova (código)</span><b>" . opH($op['cliche'] ?: '') . "&nbsp;</b></div><div><span>Faces impressas</span><b>&nbsp;</b></div><div><span>Cores por face</span><b>&nbsp;</b></div>"
            . "<div><span>Pantones</span><b>&nbsp;</b></div><div><span>Área impressa</span><b>&nbsp;</b></div><div><span>Distância do topo</span><b>&nbsp;</b></div></div>";
        if (isset($it['faces_hist'])) {
            $fh = $it['faces_hist'];
            $h .= "<p class='obs'>" . ($fh['faces'] ? "<span class='est'>*</span> " : '') . "Na OP {$fh['op']}, do mesmo produto, foram apontadas " . opiNum($fh['imp']) . ' impressões para ' . opiNum($fh['un']) . ' peças' . ($fh['faces'] ? '' : ': o apontamento não mostra quantas faces são impressas') . '.</p>';
        }
    }

    $h .= "<h2>Acerto da máquina</h2><div class='campos'>"
        . "<div><span>Clichê" . ($op['cliche'] ? ' ' . opH($op['cliche']) : '') . "</span><b><span class='cx'></span>Montado</b></div>"
        . "<div><span>Cor e registro iguais à prova</span><b><span class='cx'></span>OK</b></div>"
        . "<div><span>1ª peça aprovada por</span><b>&nbsp;</b></div>"
        . ($solv ? '<div><span>Solvente previsto</span><b>' . opQtdMat($solv, $solv['total']) . '</b></div>' : '') . '</div>';
    $h .= "<h2>Apontamento da impressão</h2><div class='scroll'><table class='stack em-branco'><thead><tr><th>Data</th><th>Operador</th><th>Lote da bobina</th><th>Face</th><th class='n'>Peças impressas</th><th class='n'>Perda no acerto</th><th class='n'>Solvente (kg)</th><th>Visto</th></tr></thead><tbody>" . opLinhas(8, 5) . '</tbody></table></div>';
    return $h . opRod($op, ' · item ' . $it['n']) . '</article>';
}

function opFolhaCorte(array $op, array $it, int $f, int $tot, ?array $prova): string
{
    $s = $it['sac'] ?? null;
    $nItens = $op['total_itens'] ?? count($op['itens']);
    $h = "<article class='folha'>" . opCab($op, 'Ficha de corte' . ($nItens > 1 ? " · item {$it['n']} de $nItens" : ''), $it['nome'], $f, $tot);
    $tec = $s['tecido_mat'] ?? null;
    $h .= "<div class='campos'><div class='big'><span>Produto</span><b>{$it['cod']}" . ($s ? ' · ' . opH($it['curto']) : '') . '</b></div>'
        . "<div class='big'><span>Quantidade</span><b>" . opiNum($it['qtd']) . ' un</b></div>'
        . (isset($it['fardos']) ? "<div class='big'><span>Fardos de {$s['fardo']}</span><b>{$it['fardos']}</b></div>" : '')
        . ($tec ? "<div class='big'><span>Tecido previsto</span><b>" . opQtdMat($tec, $tec['total']) . '</b></div>' : '') . '</div>';

    if ($s && $s['L'] && $s['corte']) {
        $face = ($prova && empty($prova['erro'])) ? ($prova['faces'][0] ?? null) : null;
        $fio = $s['fio_mat'];
        $h .= "<h2>Especificação de corte</h2><div class='ficha'><div class='desenho'>" . opSvgSaco($it, $face) . '</div><div>'
            . "<table class='spec'><tbody>"
            . ($tec ? '<tr><td>Tecido</td><td><b>' . $tec['cod'] . ' · ' . opH($tec['nome']) . '</b></td></tr>' : '')
            . "<tr><td>Largura do tubular</td><td><b>{$s['L']} cm</b></td></tr>"
            . "<tr><td>Comprimento útil</td><td><b>{$s['C']} cm</b></td></tr>"
            . "<tr><td>Comprimento de corte</td><td><b>{$s['corte']} cm</b>" . ($s['cilindro'] ? " = cilindro {$s['cilindro']}" : '') . ($s['corte_est'] ? "<span class='est'>*</span>" : '') . '</td></tr>'
            . ($s['gram_calc'] ? '<tr><td>Gramatura</td><td><b>≈ ' . opiNum($s['gram_calc']) . ' g/m²</b>, calculada pelo peso da ficha</td></tr>' : '')
            . ($tec && $tec['un'] === 'KG' ? '<tr><td>Tecido por saco</td><td><b>' . opiNumCurto($tec['por'] * 1000, 1) . ' g</b></td></tr>' : '')
            . '<tr><td>Fundo</td><td><b>' . ($s['valvulada'] ? 'Costura simples' : 'Dobra de ' . $s['extra'] . ' cm, costura simples') . "</b><span class='est'>*</span></td></tr>"
            . '<tr><td>Boca</td><td><b>' . ($s['valvulada'] ? 'Valvulada' : 'Aberta') . "</b><span class='est'>*</span></td></tr>"
            . ($fio ? '<tr><td>Fio de costura</td><td><b>' . $fio['cod'] . ' · ' . opH($fio['nome']) . '</b>, ' . opiNumCurto($fio['por'], 2) . ' m por saco</td></tr>' : '')
            . "</tbody></table><p class='obs'><span class='est'>*</span> Não cadastrado no Yzidro; padrão da ficha técnica.</p></div></div>";
        $h .= '<h2>Impressão</h2>';
        if ($it['tem_impressao']) {
            $topo = isset($face['margem_topo_cm']) ? opiNumCurto((float) $face['margem_topo_cm'], 1) . ' cm da boca' : 'na posição da prova';
            $h .= "<div class='imp' style='border-style:solid;border-color:var(--line)'><span class='selo'>Saco impresso · cortar no registro da arte</span><p class='obs' style='margin:2px 0 0'>Corte de {$s['corte']} cm" . ($s['cilindro'] ? " = repetição do cilindro {$s['cilindro']}" : '') . '. A arte fica a ' . opH($topo) . '. Arte, cores e conferência na folha de impressão.</p></div>';
        } else {
            $h .= "<div class='imp'><span class='selo'>Sem impressão · não passar na Carimbadeira nem na Flexo</span></div>";
        }
    } else {
        $h .= "<h2>Materiais do item</h2><div class='scroll'><table class='stack'><thead><tr><th>Código</th><th>Material</th><th>Etapa</th><th class='n'>Por unidade</th><th class='n'>Total</th></tr></thead><tbody>";
        foreach ($it['mats'] as $m) $h .= "<tr><td>{$m['cod']}</td><td>" . opH($m['nome']) . '</td><td>' . opH(OPI_EP_NOMES[$m['ep']] ?? '') . "</td><td class='n'>" . opiNumCurto($m['por'], 4) . ' ' . strtolower($m['un']) . "</td><td class='n'>" . opQtdMat($m, $m['total']) . '</td></tr>';
        $h .= '</tbody></table></div>';
    }

    $cons = array_values(array_filter($it['consumo'], static fn ($c) => in_array($c['mat']['papel'], ['tecido', 'peca'], true)));
    $h .= '<h2>Consumo de tecido</h2>';
    if ($cons) {
        $h .= "<div class='cons'><h3 style='margin-top:0'>Por unidade nas OPs anteriores</h3>" . opBarras($cons[0]) . '</div>';
    } else {
        $h .= "<div class='cons'><p class='obs' style='margin:0'>Primeira OP deste produto: ainda não há consumo anterior para comparar. Pese as bobinas, porque este apontamento vira a base das próximas OPs.</p></div>";
    }
    $h .= opAlertas(array_filter($it['alertas'], static fn ($a) => $a[0] !== 'Composição sem tinta'));
    if ($it['abertas']) {
        $h .= "<p class='obs'>OPs abertas do mesmo produto: " . opH(implode(', ', array_map(static fn ($a) => $a['op'] . ' (' . opiNum($a['qtd']) . ')', $it['abertas']))) . '. Vale cortar em sequência, com a mesma regulagem.</p>';
    }
    $h .= "<h2>Apontamento do corte <span class='r'>pese cada bobina antes e depois</span></h2><div class='scroll'><table class='stack em-branco'><thead><tr><th>Data</th><th>Máquina</th><th>Operador</th><th>Lote da bobina</th><th class='n'>Peso inicial (kg)</th><th class='n'>Peso final (kg)</th><th class='n'>Peças cortadas</th><th>Visto</th></tr></thead><tbody>" . opLinhas(8, 6) . "</tbody><tfoot><tr><td colspan='4'>Total</td><td></td><td></td><td></td><td></td></tr></tfoot></table></div>"
        . "<p class='obs'>Gasto da bobina = peso inicial − peso final. Gramas por peça = gasto × 1000 ÷ peças cortadas.</p>";
    return $h . opRod($op, ' · item ' . $it['n']) . '</article>';
}

function opFolhaBagFicha(array $op, array $it, int $f, int $tot): string
{
    $b = $it['bag'];
    $partes = [];
    if ($b['tampa']) $partes[] = 'tampa' . ($b['vs'] ? ' com válvula superior' : '');
    if ($b['saia']) $partes[] = 'saia';
    if ($b['vi']) $partes[] = 'válvula de descarga';
    $h = "<article class='folha'>" . opCab($op, 'Ficha técnica do big bag', $it['nome'], $f, $tot);
    $h .= "<div class='campos'><div class='big'><span>Modelo</span><b>" . ($b['modelo'] ? 'CDB' . $b['modelo'] : '—') . '</b></div>'
        . "<div class='big'><span>Dimensões</span><b>{$b['L']} × {$b['C']} × {$b['A']} cm</b></div>"
        . "<div class='big'><span>Carga nominal</span><b>" . ($b['carga'] ? opiNum($b['carga']) . ' kg' : '—') . '</b></div>'
        . "<div class='big'><span>Quantidade</span><b>" . opiNum($it['qtd']) . ' un</b></div></div>';
    $linhas = [
        ['Modelo', $partes ? ucfirst(implode(', ', $partes)) : 'Topo aberto, fundo fechado', ''],
        ['Volume', opiNum($b['volume'], 2) . ' m³', ''],
        ['Fator de segurança', '5:1' . ($b['carga'] ? ' · ruptura ' . opiNum($b['carga'] * 5) . ' kg' : ''), '*'],
        ['Tecido', ($b['gram_tecido'] ? $b['gram_tecido'] . ' g/m²' : '—'), ''],
        ['Tampa', $b['tampa'] ? 'Costura dupla' . ($b['vs'] ? ', válvula Ø 40 × 50 cm' : '') : 'Não tem', $b['tampa'] ? '*' : ''],
        ['Fundo', 'Costura dupla' . ($b['vi'] ? ', válvula de descarga Ø 40 × 50 cm, 2 amarrações' : ''), '*'],
        ['Alças', $b['alca_cm'] ? '4 de ' . opiNum($b['alca_cm']) . ' cm' . ($b['alca_larg'] ? ', ' . $b['alca_larg'] . ' mm' : '') . ($b['carga'] ? ', ' . opiNum($b['carga']) . ' kg' : '') . ', fixação 30 cm em caixa com X' : '—', '*'],
        ['Liner', $b['tem_liner'] ? 'Sim' : 'Não', ''],
        ['Identificação', ($b['porta'] ? 'Porta-etiqueta e ' : '') . 'etiqueta com NSU', ''],
    ];
    $h .= "<h2>Desenho</h2><div class='ficha meio2'><div class='desenho'>" . opSvgBag($it) . "</div><div><table class='spec'><tbody>"
        . implode('', array_map(static fn ($l) => '<tr><td>' . opH($l[0]) . '</td><td><b>' . opH($l[1]) . '</b>' . ($l[2] ? "<span class='est'>*</span>" : '') . '</td></tr>', $linhas))
        . "</tbody></table><p class='obs'><span class='est'>*</span> Não cadastrado no Yzidro; padrão da ficha técnica. Modelo lido da sigla CDB do nome do produto.</p></div></div>";
    $h .= opAlertas(array_filter($it['alertas'], static fn ($a) => $a[0] === 'Gramatura'));
    return $h . opRod($op) . '</article>';
}

function opFolhaBagCorte(array $op, array $it, int $f, int $tot): string
{
    $h = "<article class='folha'>" . opCab($op, 'Plano de corte', count($it['pecas']) . ' peças por bag', $f, $tot);
    $h .= "<h2>Peças</h2><div class='scroll'><table class='stack'><thead><tr><th>Peça</th><th>Material</th><th>Medida de corte</th><th class='n'>Por bag</th><th class='n'>Material por bag</th><th class='n'>Total previsto</th><th>Máquina</th></tr></thead><tbody>";
    foreach ($it['pecas'] as $p) {
        $m = $p['mat'];
        $h .= '<tr><td><b>' . opH($p['nome']) . '</b></td><td>' . $m['cod'] . ' · ' . opH($m['nome']) . '</td><td>' . opH($p['medida'] ?: '—') . "</td><td class='n'>{$p['qtd']}</td><td class='n'>" . opiNumCurto($m['por'], 4) . ' ' . strtolower($m['un']) . "</td><td class='n'>" . opQtdMat($m, $m['total']) . '</td><td>' . opH($p['maq']) . '</td></tr>';
    }
    $h .= "</tbody></table></div><p class='obs'>≈ medida calculada pelo peso da composição e pela gramatura do tecido. Confirme na primeira peça e anote abaixo.</p>";
    $cons = array_values(array_filter($it['consumo'], static fn ($c) => $c['mat']['un'] === 'KG' && in_array($c['mat']['papel'], ['peca', 'valvula'], true)));
    if ($cons) {
        $h .= "<h2>Consumo nas OPs anteriores <span class='r'>por bag</span></h2><div class='check'>";
        foreach (array_slice($cons, 0, 4) as $c) $h .= "<div class='cons'><h3 style='margin-top:0'>" . opH($c['mat']['nome']) . '</h3>' . opBarras($c) . '</div>';
        $h .= '</div>';
    }
    $h .= opAlertas(array_filter($it['alertas'], static fn ($a) => $a[0] !== 'Gramatura'));
    $h .= "<h2>Medidas conferidas na primeira peça</h2><div class='campos'>" . implode('', array_map(static fn ($p) => '<div><span>' . opH($p['nome']) . '</span><b>&nbsp;</b></div>', $it['pecas'])) . '<div><span>Conferido por</span><b>&nbsp;</b></div></div>';
    $h .= "<h2>Apontamento do corte <span class='r'>pese cada bobina antes e depois</span></h2><div class='scroll'><table class='stack em-branco'><thead><tr><th>Data</th><th>Peça</th><th>Máquina</th><th>Operador</th><th>Lote</th><th class='n'>Peso inicial</th><th class='n'>Peso final</th><th class='n'>Peças</th></tr></thead><tbody>" . opLinhas(8, 7) . '</tbody></table></div>';
    return $h . opRod($op) . '</article>';
}

function opFolhaBagCostura(array $op, array $it, int $f, int $tot): string
{
    $b = $it['bag'];
    $h = "<article class='folha'>" . opCab($op, 'Costura e montagem', 'Fio por etapa e apontamento', $f, $tot);
    $h .= "<h2>Fio por etapa</h2><div class='scroll'><table class='stack'><thead><tr><th>Etapa</th><th>Fio</th><th class='n'>Por bag</th><th class='n'>Total</th></tr></thead><tbody>";
    foreach ($it['costuras'] as $c) $h .= '<tr><td><b>' . opH($c['etapa']) . '</b></td><td>' . $c['mat']['cod'] . ' · ' . opH($c['mat']['nome']) . "</td><td class='n'>" . opiNumCurto($c['mat']['por'], 2) . ' ' . strtolower($c['mat']['un']) . "</td><td class='n'>" . opQtdMat($c['mat'], $c['mat']['total']) . '</td></tr>';
    $h .= "</tbody></table></div><p class='obs'>Metros convertidos em kg pelo fator do cadastro de cada fio." . ($b['amarracoes'] ? ' Cadarço: ' . $b['amarracoes'] . ' amarrações por bag.' : '') . '</p>';
    $conf = [];
    foreach ($it['costuras'] as $c) {
        $e = $c['etapa'];
        $txt = match (true) {
            str_contains($e, 'alça') => 'Alças a 30 cm no corpo*, caixa com X, todas no mesmo nível',
            str_contains($e, 'fundo') => 'Costura dupla*' . ($b['vi'] ? ', válvula de descarga centrada e amarrada' : ''),
            str_contains($e, 'tampa') => 'Costura dupla*' . ($b['vs'] ? ', válvula superior centrada e amarrada' : ''),
            default => 'Conforme a ficha técnica',
        };
        $conf[] = "<div><span>" . opH($e) . '</span><b>' . opH($txt) . '</b></div>';
    }
    $h .= "<h2>O que conferir em cada etapa</h2><div class='conf'>" . implode('', $conf) . '</div>';
    foreach ($it['costuras'] as $c) {
        $h .= '<h2>Apontamento · ' . opH($c['etapa']) . "</h2><div class='scroll'><table class='stack em-branco'><thead><tr><th>Data</th><th>Costureira</th><th>Lote do fio</th><th class='n'>Bags</th><th class='n'>Defeitos</th><th>Visto</th></tr></thead><tbody>" . opLinhas(6, 4) . '</tbody></table></div>';
    }
    return $h . opRod($op) . '</article>';
}

function opFolhaFinal(array $op, int $f, int $tot): string
{
    $bag = $op['tem_bag'];
    $ok = "<span class='cx'></span>OK<span class='cx'></span>NC";
    $h = "<article class='folha'>" . opCab($op, $bag ? 'Análise e expedição' : 'Qualidade e enfardamento', $bag ? 'Análise de cada bag, defeitos e fechamento' : 'Inspeção, defeitos, fardos e fechamento', $f, $tot);
    $pontos = [];
    foreach ($op['itens'] as $it) {
        if ($it['tipo'] === 'bag') {
            $b = $it['bag'];
            $pontos = array_merge($pontos, [['Medidas', "{$b['L']} × {$b['C']} × {$b['A']} cm"], ['Alças', '4, fixação 30 cm'], ['Costuras', 'Dupla, sem pontos soltos']]);
            if ($b['vs'] || $b['vi']) $pontos[] = ['Válvulas', 'Ø 40 × 50 cm, cadarço amarrado'];
            if ($b['tem_liner']) $pontos[] = ['Liner', 'Inteiro, sem furo'];
            if ($it['tem_impressao']) $pontos[] = ['Impressão', 'Igual à prova'];
            if ($b['porta']) $pontos[] = ['Porta-etiqueta', 'Costurado, com documento'];
            $pontos[] = ['Etiqueta', 'NSU lido no sistema'];
        } elseif (isset($it['sac'])) {
            $s = $it['sac'];
            $pontos[] = ['Medidas (' . $it['curto'] . ')', $s['L'] . ' cm de largura, corte ' . $s['corte'] . ' cm'];
        }
    }
    if (!$bag) {
        if ($op['tem_impressao']) { $pontos[] = ['Impressão', 'Cores e registro iguais à prova']; $pontos[] = ['Posição da arte', 'Margens da prova']; }
        $pontos = array_merge($pontos, [['Costura do fundo', 'Contínua, sem pontos soltos'], ['Tecido', 'Sem furo, mancha ou fio puxado'], ['Boca', 'Corte reto, sem desfiar'], ['Contagem do fardo', 'Quantidade do fardo']]);
    }
    $h .= '<h2>' . ($bag ? 'Análise <span class="r">cada bag, com leitura do NSU</span>' : 'Inspeção por amostra <span class="r">a cada fardo</span>') . "</h2><div class='scroll'><table class='stack'><thead><tr><th>Ponto</th><th>Padrão</th><th>Tolerância</th><th>Resultado</th></tr></thead><tbody>";
    foreach ($pontos as $p) $h .= '<tr><td>' . opH($p[0]) . '</td><td>' . opH($p[1]) . "</td><td></td><td>$ok</td></tr>";
    $h .= '</tbody></table></div>';
    $h .= "<h2>Defeitos e descarte</h2><div class='scroll'><table class='stack em-branco'><thead><tr><th>Data</th><th>" . ($bag ? 'NSU' : 'Item') . "</th><th>Etapa</th><th>Defeito</th><th class='n'>Peças</th><th>Destino</th><th>Responsável</th></tr></thead><tbody>" . opLinhas(7, 4) . "</tbody></table></div><p class='obs'>Destino: corrigida, descartada ou reaproveitada. Conte por peça, como no apontamento de defeitos do sistema.</p>";
    if ($bag) {
        $h .= "<h2>Embalagem <span class='r'>bags por volume: ______</span></h2><div class='fardos'>" . str_repeat("<div><b>Volume</b>Qtd:<br>Conf.:</div>", 12) . '</div>';
    } else {
        $h .= '<h2>Enfardamento</h2>';
        foreach ($op['itens'] as $it) {
            if (!isset($it['fardos'])) continue;
            $h .= '<h3>Item ' . $it['n'] . ' · ' . opH($it['curto']) . ' · fardos de ' . $it['sac']['fardo'] . "</h3><div class='fardos'>";
            for ($i = 1; $i <= min(60, $it['fardos']); $i++) $h .= "<div><b>Fardo $i</b>Qtd:<br>Conf.:</div>";
            $h .= '</div>';
        }
    }
    $h .= "<h2>Fechamento da OP</h2><div class='scroll'><table class='stack em-branco'><thead><tr><th>Item</th><th class='n'>Pedido</th><th class='n'>" . ($bag ? 'Analisados' : 'Produzido') . "</th><th class='n'>Defeitos</th><th class='n'>Tecido gasto (kg)</th><th>Lote final no Yzidro</th></tr></thead><tbody>";
    foreach ($op['itens'] as $it) $h .= '<tr><td>' . $it['n'] . ' · ' . opH($it['curto']) . "</td><td class='n'>" . opiNum($it['qtd']) . '</td><td></td><td></td><td></td><td></td></tr>';
    $h .= "</tbody></table></div><div class='ass'><div>Produção</div><div>Qualidade</div><div>PCP · fechamento no Yzidro</div></div>";
    return $h . opRod($op) . '</article>';
}

// ── Página ─────────────────────────────────────────────────────────────────────
$folhasHtml = '';
if ($op) {
    $tot = count($op['folhas']);
    foreach ($op['folhas'] as $i => [$tipo, $idx]) {
        $f = $i + 1;
        $it = $idx !== null ? $op['itens'][$idx] : null;
        $folhasHtml .= match ($tipo) {
            'op'          => opFolhaOp($op, $f, $tot, $provaOk ? $prova : null),
            'impressao'   => opFolhaImpressao($op, $it, $f, $tot, $arte, $corte, $prova, $iaOk),
            'corte'       => opFolhaCorte($op, $it, $f, $tot, $prova),
            'bag_ficha'   => opFolhaBagFicha($op, $it, $f, $tot),
            'bag_corte'   => opFolhaBagCorte($op, $it, $f, $tot),
            'bag_costura' => opFolhaBagCostura($op, $it, $f, $tot),
            default       => opFolhaFinal($op, $f, $tot),
        };
    }
}
$lerProva = $op && $arte['ok'] && $prova === null && $iaOk;
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= $op ? 'OP ' . $op['op'] . (!empty($op['total_itens']) ? ' · item ' . $itemSel : '') . ' · impressão' : ($escolher ? 'OP ' . $escolher['op'] . ' · escolha o produto' : 'Impressão da OP') ?></title>
<link rel="icon" href="/favicon.ico">
<style>
@font-face { font-family:'Encode Sans'; src:url('/public/fonts/EncodeSans-Regular.ttf') format('truetype'); font-weight:400; }
@font-face { font-family:'Encode Sans'; src:url('/public/fonts/EncodeSans-SemiBold.ttf') format('truetype'); font-weight:600; }
@font-face { font-family:'Encode Sans'; src:url('/public/fonts/EncodeSans-Bold.ttf') format('truetype'); font-weight:700 900; }
@font-face { font-family:'Encode Sans Condensed'; src:url('/public/fonts/EncodeSans_Condensed-Medium.ttf') format('truetype'); font-weight:400 700; }
:root{--navy:#324A78;--sky:#0CB7F2;--teal:#007aa0;--ink:#14213d;--mute:#55627a;--line:#c9d1de;--soft:#eef2f8;--warn:#b4540a;--warnbg:#fff4e5;--okc:#1f7a4d}
*{box-sizing:border-box;min-width:0}
html,body{margin:0}
body{background:#324A78;color:var(--ink);font:15px/1.45 'Encode Sans',Arial,sans-serif;-webkit-print-color-adjust:exact;print-color-adjust:exact}
.barra-acoes{position:sticky;top:0;z-index:5;display:flex;flex-wrap:wrap;gap:8px;align-items:center;justify-content:center;padding:10px 16px;background:#24385e;color:#fff}
.barra-acoes a,.barra-acoes button{font:600 14px 'Encode Sans',Arial,sans-serif;color:#fff;background:transparent;border:1px solid rgba(255,255,255,.35);border-radius:6px;padding:9px 14px;min-height:40px;text-decoration:none;cursor:pointer}
.barra-acoes .pri{background:#007aa0;border-color:#007aa0}
.barra-acoes a:hover,.barra-acoes button:hover{background:rgba(255,255,255,.12)}
.barra-acoes .aviso{font-size:13px;color:#ffd9a8}
.wrap{max-width:860px;margin:0 auto;padding:24px max(12px,3vw) 60px}
.erro{background:#fff;padding:28px;border-radius:4px;font-size:16px}
.escolha{background:#fff;border-radius:4px;padding:clamp(18px,4vw,32px);max-width:720px;margin:0 auto}
.escolha h1{margin:0 0 6px;color:var(--navy);font-size:clamp(20px,3vw,26px)}
.escolha p{margin:0 0 14px;color:var(--mute)}
.escolha .aviso-esc{color:var(--warn)}
.escolha ul{list-style:none;margin:0;padding:0;display:grid;gap:10px}
.escolha li a{display:grid;grid-template-columns:auto minmax(0,1fr) auto;gap:4px 14px;align-items:center;padding:14px 16px;border:1.5px solid var(--line);border-radius:6px;color:var(--ink);text-decoration:none;min-height:44px}
.escolha li a:hover,.escolha li a:focus-visible{border-color:var(--teal);background:#f3f9fc}
.escolha .n{grid-row:span 2;font-weight:800;color:var(--navy);font-size:15px;white-space:nowrap}
.escolha .nome{font-size:15px}
.escolha .tags{grid-column:2;font-size:13px;color:var(--mute)}
.escolha .ir{grid-row:1 / span 2;grid-column:3;font-weight:700;color:var(--teal);white-space:nowrap}
.escolha .cli{margin:14px 0 0;font-size:13px}
@media(max-width:560px){.escolha li a{grid-template-columns:minmax(0,1fr)}.escolha .n,.escolha .ir,.escolha .tags{grid-row:auto;grid-column:auto}}
.folha{background:#fff;width:100%;max-width:210mm;margin:0 auto 26px;padding:clamp(14px,3.2vw,12mm) clamp(14px,3.2vw,11mm);box-shadow:0 10px 30px rgba(0,0,0,.28);border-radius:2px}
.cab{display:grid;grid-template-columns:auto minmax(0,1fr) auto;gap:14px;align-items:center;border-bottom:3px solid var(--navy);padding-bottom:10px;margin-bottom:12px}
.cab img{height:34px;width:auto;display:block}
.cab .t{font-weight:800;color:var(--navy);font-size:clamp(17px,2.6vw,22px);line-height:1.1}
.cab .s{color:var(--mute);font-size:13px}
.cab .op{text-align:right}
.cab .op .n{font-size:clamp(26px,4vw,34px);font-weight:800;color:var(--navy);line-height:1}
.cab svg{display:block;margin-left:auto;max-width:150px;height:38px}
@media(max-width:560px){.cab{grid-template-columns:minmax(0,1fr) auto}.cab .meio{grid-column:1/-1;order:3}.cab img{height:26px}}
h2{font-size:14px;margin:16px 0 6px;color:#fff;background:var(--navy);padding:5px 9px;border-radius:3px;font-weight:700}
h2 .r{float:right;font-weight:500;color:#cfe0f5}
h3{font-size:14px;margin:12px 0 4px;color:var(--navy)}
.campos{display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));border:1px solid var(--line);border-radius:3px}
.campos>div{padding:6px 9px;border-right:1px solid var(--line);border-bottom:1px solid var(--line)}
.campos>div>span{display:block;font-size:13px;color:var(--mute)}
.campos b{font-size:15px}
.campos .big b{font-size:19px;color:var(--navy)}
.campos .venc b{color:var(--warn)}
.scroll{overflow-x:auto}
table{width:100%;border-collapse:collapse;font-size:13.5px}
th{background:var(--soft);color:var(--navy);text-align:left;font:700 13px 'Encode Sans Condensed','Encode Sans',Arial,sans-serif;padding:5px 7px;border:1px solid var(--line)}
td{padding:5px 7px;border:1px solid var(--line);vertical-align:top}
td.n,th.n{text-align:right;font-variant-numeric:tabular-nums;white-space:nowrap}
tfoot td{background:var(--soft);font-weight:700}
.em-branco td{height:30px}
.td-muted{color:var(--mute);font-size:12.5px}
.obs{font-size:13px;color:var(--mute);margin:5px 0 0}
.est{color:var(--teal);font-weight:700}
.rota{display:grid;grid-template-columns:repeat(auto-fit,minmax(118px,1fr));gap:6px;margin-top:4px}
.rota div{border:1.5px solid var(--navy);border-radius:4px;padding:7px 8px;font-size:13px}
.rota div b{display:block;font-size:14px;color:var(--navy)}
.rota div.na{border-style:dashed;border-color:#a9b3c4;color:#7d879a}
.rota div.na b{color:#7d879a;text-decoration:line-through}
.ficha{display:grid;grid-template-columns:minmax(0,5fr) minmax(0,6fr);gap:14px;align-items:start}
.ficha.meio2{grid-template-columns:minmax(0,1fr) minmax(0,1fr)}
@media(max-width:620px){.ficha,.ficha.meio2{grid-template-columns:minmax(0,1fr)}}
.desenho{border:1px solid var(--line);border-radius:3px;padding:6px;background:#fbfcfe}
.desenho svg{width:100%;height:auto;display:block}
.spec td:first-child{color:var(--mute);width:40%}
.cons{border:1px solid var(--line);border-radius:3px;padding:8px 10px}
.barra{display:grid;grid-template-columns:52px minmax(0,1fr) 64px;align-items:center;gap:8px;font-size:13px;margin:3px 0}
.barra .tr{height:12px;background:var(--soft);border-radius:2px;position:relative}
.barra .tr i{position:absolute;inset:0 auto 0 0;background:var(--navy);border-radius:2px}
.barra .tr i.alto{background:var(--warn)}
.barra .tr em{position:absolute;top:-3px;bottom:-3px;width:2px;background:var(--sky)}
.barra .v{text-align:right;font-variant-numeric:tabular-nums}
.leg{font-size:13px;color:var(--mute);margin-top:4px}
.leg i{display:inline-block;width:10px;height:10px;vertical-align:-1px;margin-right:4px}
.alerta{background:var(--warnbg);border-left:4px solid var(--warn);padding:7px 10px;font-size:13.5px;margin-top:8px;border-radius:2px}
.alerta b{color:var(--warn)}
.imp{border:1.5px dashed #a9b3c4;border-radius:4px;padding:8px 10px}
.selo{display:inline-block;background:var(--navy);color:#fff;font-weight:700;padding:3px 10px;border-radius:3px;font-size:13px;margin-bottom:4px}
.arte{border:1px solid var(--line);border-radius:3px;padding:6px;margin:0}
.arte img{width:100%;height:auto;display:block}
.arte figcaption{font-size:13px;color:var(--mute);margin-top:5px}
.crop{overflow:hidden}
.vazio{border:2px dashed #a9b3c4;border-radius:4px;min-height:200px;display:grid;place-items:center;text-align:center;padding:16px;color:var(--mute);font-size:14px;background:#f8fafc}
.vazio b{display:block;color:var(--navy);font-size:16px;margin-bottom:4px}
.faces{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:10px;margin-top:8px}
.face{border:1px solid var(--line);border-radius:3px;padding:8px 10px}
.face h3{margin:0 0 4px}
.face p{margin:2px 0;font-size:13.5px}
.pant{display:flex;flex-wrap:wrap;gap:6px;margin-top:6px}
.pant span{display:inline-flex;align-items:center;gap:6px;border:1px solid var(--line);border-radius:3px;padding:3px 8px 3px 3px;font-size:13px;font-weight:600}
.pant i{width:22px;height:22px;border-radius:2px;display:block;border:1px solid rgba(0,0,0,.15)}
.pant i.sem{background:repeating-linear-gradient(45deg,#fff 0 4px,#e5e8ee 4px 8px)}
.conf{display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:6px}
.conf div{border:1px solid var(--line);border-radius:3px;padding:6px 9px;font-size:13.5px}
.conf div span{display:block;color:var(--mute);font-size:13px}
.conf .ok b::before{content:'✓ ';color:var(--okc)}
.conf .no{border-color:var(--warn);background:var(--warnbg)}
.conf .no b::before{content:'! ';color:var(--warn)}
.check{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1fr);gap:10px}
@media(max-width:620px){.check{grid-template-columns:minmax(0,1fr)}}
.cx{display:inline-block;width:13px;height:13px;border:1.5px solid var(--ink);border-radius:2px;vertical-align:-2px;margin:0 3px 0 8px}
.fardos{display:grid;grid-template-columns:repeat(6,minmax(0,1fr));gap:5px}
.fardos div{border:1px solid var(--line);border-radius:3px;padding:4px 6px;font-size:13px;min-height:52px}
.fardos div b{display:block;color:var(--navy)}
@media(max-width:560px){.fardos{grid-template-columns:repeat(3,minmax(0,1fr))}}
.ass{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:16px;margin-top:26px}
.ass div{border-top:1px solid var(--ink);padding-top:4px;font-size:13px;color:var(--mute);text-align:center}
.rod{display:flex;justify-content:space-between;flex-wrap:wrap;gap:6px;border-top:1px solid var(--line);margin-top:14px;padding-top:6px;font-size:12.5px;color:var(--mute)}
@media(max-width:600px){table{font-size:13px}.stack thead{display:none}.stack tr{display:grid;padding-block:6px;border-bottom:1px solid var(--line)}.stack td{display:flow-root;border:0;padding:3px 0;padding-inline-start:8.5em;text-align:start}.stack td::before{content:attr(data-l);float:inline-start;width:8em;margin-inline-start:-8.5em;white-space:normal;color:var(--mute)}.stack td:empty{display:none}}
@media print{
  @page{size:A4;margin:8mm}
  body{background:#fff;font-size:10.5px;line-height:1.3}
  .barra-acoes{display:none}
  .wrap{padding:0;max-width:none}
  .folha{box-shadow:none;margin:0;padding:0;max-width:none;break-after:page}
  .folha:last-child{break-after:auto}
  .cab{padding-bottom:5px;margin-bottom:6px;border-bottom-width:2px}
  .cab img{height:26px}
  .cab .t{font-size:16px}
  .cab .s,.obs,.rod,.leg,.campos>div>span,.conf div span{font-size:9.5px}
  .cab .op .n{font-size:24px}
  .cab svg{height:28px}
  h2{font-size:11px;margin:8px 0 4px;padding:3px 7px;break-after:avoid}
  h3{font-size:11px;margin:6px 0 3px}
  .campos>div{padding:3px 7px}
  .campos b{font-size:11px}
  .campos .big b{font-size:14px}
  table{font-size:10px}
  th{font-size:9.5px;padding:2px 5px}
  td{padding:2px 5px}
  .em-branco td{height:19px}
  .rota div{padding:4px 6px;font-size:9.5px}
  .rota div b{font-size:10.5px}
  .alerta{font-size:10px;padding:3px 8px;margin-top:4px}
  .desenho svg{max-height:82mm}
  .arte>img{max-height:100mm;width:auto;max-width:100%;margin:0 auto}
  .crop{width:min(100%,calc(100mm * var(--ar)));margin:0 auto}
  .arte figcaption{font-size:9.5px;margin-top:3px}
  .campos{grid-template-columns:repeat(auto-fit,minmax(105px,1fr))}
  .barra{font-size:9.5px;margin:1px 0;grid-template-columns:44px minmax(0,1fr) 54px}
  .barra .tr{height:8px}
  .cons{padding:4px 8px}
  .face{padding:4px 8px}
  .face p,.conf div{font-size:10px}
  .pant span{font-size:9.5px;padding:1px 6px 1px 2px}
  .pant i{width:14px;height:14px}
  .conf div{padding:3px 7px}
  .fardos div{min-height:34px;font-size:9.5px;padding:2px 5px}
  .ass{margin-top:16px}
  .rod{margin-top:8px;padding-top:4px}
  .ficha,.cons,.imp,.arte,.faces,.conf,.alerta,.rota,tr{break-inside:avoid}
}
</style>
</head>
<body>
<div class="barra-acoes">
  <a href="/pcp/painel-ops">← Painel de OPs</a>
  <?php if ($op && !empty($op['total_itens'])): ?>
    <a href="/pcp/painel-ops/imprimir?op=<?= $op['op'] ?>">Outro produto da OP</a>
  <?php endif; ?>
  <?php if ($op): ?>
    <button type="button" class="pri" onclick="window.print()">Imprimir</button>
    <?php if ($op['tem_impressao']): ?>
      <a href="<?= opH($urlOp) ?>&recarregar=1" title="Busca o cartão do pedido no Trello de novo">Buscar a arte de novo</a>
      <?php if (!empty($arte['cache']['OPA_CARD_URL'])): ?><a href="<?= opH($arte['cache']['OPA_CARD_URL']) ?>" target="_blank" rel="noopener">Abrir o cartão no Trello</a><?php endif; ?>
      <?php if ($arte['ok'] && $iaOk && $prova !== null): ?><button type="button" id="btnLerProva">Ler a prova de novo</button><?php endif; ?>
      <?php if ($arte['ok'] && $arte['aviso']): ?><span class="aviso"><?= opH($arte['aviso']) ?></span><?php endif; ?>
    <?php endif; ?>
  <?php endif; ?>
</div>
<div class="wrap">
<?php if ($erro): ?>
  <div class="erro"><?= opH($erro) ?></div>
<?php elseif ($escolher): ?>
  <section class="escolha">
    <h1>OP <?= $escolher['op'] ?> · escolha o produto</h1>
    <p>Esta OP tem <?= count($escolher['itens']) ?> produtos. Cada produto é impresso separado, com os próprios materiais, corte, impressão e fechamento.</p>
    <?php if ($itemSel): ?><p class="aviso-esc">O item <?= $itemSel ?> não existe nesta OP. Escolha um dos produtos abaixo.</p><?php endif; ?>
    <ul>
      <?php foreach ($escolher['itens'] as $it): ?>
        <li><a href="/pcp/painel-ops/imprimir?op=<?= $escolher['op'] ?>&item=<?= $it['n'] ?>">
          <span class="n">Item <?= $it['n'] ?></span>
          <span class="nome"><b><?= $it['cod'] ?></b> · <?= opH($it['nome']) ?></span>
          <span class="tags"><?= opiNum($it['qtd']) ?> un · <?= $it['tipo'] === 'bag' ? 'Big bag' : 'Sacaria' ?> · <?= $it['tem_impressao'] ? 'com impressão' : 'sem impressão' ?></span>
          <span class="ir">Imprimir este produto →</span>
        </a></li>
      <?php endforeach; ?>
    </ul>
    <p class="cli"><?= opH($escolher['cliente']) ?><?= $escolher['pedido'] ? ' · pedido ' . $escolher['pedido'] : '' ?><?= $escolher['saida'] ? ' · saída ' . opH($escolher['saida']) : '' ?></p>
  </section>
<?php else: ?>
  <?= $folhasHtml ?>
<?php endif; ?>
</div>
<script src="https://cdnjs.cloudflare.com/ajax/libs/jsbarcode/3.11.6/JsBarcode.all.min.js"></script>
<script>
{
  try { document.querySelectorAll('svg.bc').forEach(s => JsBarcode(s, s.dataset.op, {format:'CODE128', height:30, width:1.6, margin:0, displayValue:false, lineColor:'#14213d'})); } catch (e) {}
  // Etiquetas das tabelas no celular (as tabelas já vêm prontas do servidor)
  document.querySelectorAll('.stack td').forEach(c => { let i = 0, p = c; while ((p = p.previousElementSibling)) i += p.colSpan; c.dataset.l = c.closest('table').rows[0].cells[i]?.textContent || ''; });
  const pedido = <?= (int) ($op['pedido'] ?? 0) ?>, op = <?= (int) ($op['op'] ?? 0) ?>;
  async function lerProva() {
    const st = document.getElementById('provaStatus');
    if (st) st.textContent = 'Lendo os dados da prova com a IA do sistema…';
    try {
      const r = await fetch('/pcp/painel-ops/imprimir', { method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body: new URLSearchParams({ acao: 'ler_prova', op, pedido }) });
      const j = await r.json();
      if (j.ok) { location.reload(); return; }
      if (st) st.textContent = 'A IA não conseguiu ler a prova (' + (j.erro || 'erro') + '). Preencha à mão.';
    } catch (e) {
      if (st) st.textContent = 'Não foi possível ler a prova agora. Preencha à mão.';
    }
  }
  document.getElementById('btnLerProva')?.addEventListener('click', lerProva);
  <?php if ($lerProva): ?>lerProva();<?php endif; ?>
}
</script>
</body>
</html>
