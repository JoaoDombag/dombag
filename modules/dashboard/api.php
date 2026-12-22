<?php
declare(strict_types=1);

// ══════════════════════════════════════════════════════════════════════
//  DOMBAG — Dashboard: endpoint dos widgets
//
//  GET  ?w=<chave>&t=<tamanho>   → {ok, html, em}   um widget por chamada
//  GET  ?w=_aviso                → {ok, html}       aviso de defeitos do topo
//  POST acao=salvar  layout=JSON → {ok, layout}     ordem e tamanhos do usuário
//  POST acao=remover w=<chave>   → {ok, layout}
//  POST acao=restaurar           → {ok}
//
//  Cada widget vem numa requisição própria: o painel abre na hora, cada
//  bloco aparece quando fica pronto e um erro só afeta o próprio bloco.
//  Por ser api.php, o auth.php não confere a página; a permissão é a do
//  widget (dashWidgetPermitido).
// ══════════════════════════════════════════════════════════════════════
require_once $_SERVER['DOCUMENT_ROOT'] . '/config/config.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/modules/login/auth.php';
require_once __DIR__ . '/dashboard_widgets.php';
require_once __DIR__ . '/dashboard_dados.php';
require_once __DIR__ . '/dashboard_ui.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

$uid = usuCodigo();
// Libera a sessão: sem isso o PHP atende os widgets um de cada vez
session_write_close();

function dashResponder(array $r, int $status = 200): never
{
    http_response_code($status);
    echo json_encode($r, JSON_UNESCAPED_UNICODE);
    exit;
}

// ── Gravação do layout ────────────────────────────────────────────────
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    try {
        switch ((string) ($_POST['acao'] ?? '')) {
            case 'salvar':
                $lista = json_decode((string) ($_POST['layout'] ?? '[]'), true);
                if (!is_array($lista)) {
                    dashResponder(['ok' => false, 'erro' => 'Layout inválido.'], 400);
                }
                $lista = array_values(array_filter(dashNormalizarLayout($lista), fn ($i) => dashWidgetPermitido($i['k'], $uid)));
                dashResponder(['ok' => true, 'layout' => dashSalvarLayout($uid, $lista)]);
            case 'remover':
                $w = (string) ($_POST['w'] ?? '');
                $lista = array_values(array_filter(dashLayoutDoUsuario($uid), fn ($i) => $i['k'] !== $w));
                dashResponder(['ok' => true, 'layout' => dashSalvarLayout($uid, $lista)]);
            case 'restaurar':
                dashRestaurarPadrao($uid);
                dashResponder(['ok' => true]);
        }
    } catch (Throwable $e) {
        error_log('[DASHBOARD] ' . $e->getMessage());
        dashResponder(['ok' => false, 'erro' => 'Não foi possível salvar.'], 500);
    }
    dashResponder(['ok' => false, 'erro' => 'Ação desconhecida.'], 400);
}

$chave = (string) ($_GET['w'] ?? '');

// ── Aviso de defeitos pendentes (topo, fora da grade) ───────────────────
if ($chave === '_aviso') {
    if (!dashAvisoDefeitosAtivo($uid) || !($pg = dbPG())) {
        dashResponder(['ok' => true, 'html' => '']);
    }
    $d = dashCache('defeitos_pendentes', 120, fn () => dashDefeitosPendentes($pg));
    if ($d['bags'] <= 0) {
        dashResponder(['ok' => true, 'html' => '']);
    }
    $hoje = date('Y-m-d');
    $dias = (int) floor((strtotime($hoje) - strtotime($d['desde'])) / 86400);
    $link = '/relatorios/defeitos?' . http_build_query(['data_ini' => $d['desde'], 'data_fim' => $hoje]);
    $ops = '';
    foreach (array_slice($d['lista'], 0, 6) as $o) {
        // A O.P abre na Rastreabilidade (o Relatório de Defeitos não filtra por O.P)
        $ops .= '<a class="dash-alerta-op" href="' . dwE('/pcp/rastreabilidade?' . http_build_query(['campo' => 'op', 'q' => $o['op']])) . '"'
            . ' title="' . dwE($o['cliente'] . ' — primeiro defeito pendente em ' . dwData($o['desde'], 'd/m/Y')) . '">O.P ' . dwE($o['op'])
            . ($o['cliente'] !== '' ? ' · ' . dwE(mb_strimwidth($o['cliente'], 0, 22, '…')) : '') . ' · <b>' . dwNum($o['bags']) . '</b></a>';
    }
    if ($d['ops'] > 6) {
        $ops .= '<a class="dash-alerta-op" href="' . dwE($link) . '">+ ' . ($d['ops'] - 6) . ' O.Ps</a>';
    }
    $html = '<div class="dash-alerta" role="alert">'
        . '<span class="dash-alerta-ico">' . dwSvg('<path d="M10.29 3.86 1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/>', 22) . '</span>'
        . '<div class="dash-alerta-main">'
        . '<div class="dash-alerta-t">' . dwNum($d['bags']) . ' ' . dwPlural($d['bags'], 'bag', 'bags') . ' com defeito aguardando correção</div>'
        . '<div class="dash-alerta-s">em <b>' . dwNum($d['ops']) . '</b> ' . dwPlural($d['ops'], 'O.P', 'O.Ps')
        . ' · <b>' . dwNum($d['recentes']) . '</b> nos últimos 7 dias'
        . ' · o mais antigo é de <b>' . dwData($d['desde'], 'd/m/Y') . '</b>' . ($dias > 0 ? ' (há ' . $dias . ' ' . dwPlural($dias, 'dia', 'dias') . ')' : '') . '</div>'
        . '<div class="dash-alerta-ops">' . $ops . '</div>'
        . '</div>'
        . '<a class="dash-alerta-a" href="' . dwE($link) . '">Ver no Relatório de Defeitos →</a>'
        . '</div>';
    dashResponder(['ok' => true, 'html' => $html]);
}

// ── Um widget ─────────────────────────────────────────────────────────
$w = dashCarregarWidget($chave);
if (!$w) {
    dashResponder(['ok' => false, 'erro' => 'Widget não existe.'], 404);
}
if (!dashWidgetPermitido($chave, $uid)) {
    dashResponder(['ok' => false, 'erro' => 'Sem permissão para este widget.'], 403);
}

$tamanho = (string) ($_GET['t'] ?? '');
$ctx = [
    'uid'     => $uid,
    'admin'   => dashAcesso($uid)['admin'],
    'tamanho' => in_array($tamanho, $w['tamanhos'], true) ? $tamanho : $w['tamanho'],
    'hoje'    => date('Y-m-d'),
    'pg'      => $w['erp'] ? dbPG() : null,
];

try {
    if ($w['erp'] && !$ctx['pg']) {
        $html = dwPainel(dwE($w['label']), dwSemErp(), $w['pagina']);
    } else {
        $html = (string) ($w['render'])($ctx);
    }
    dashResponder(['ok' => true, 'html' => $html, 'em' => date('H:i')]);
} catch (Throwable $e) {
    error_log('[DASHBOARD] ' . $chave . ': ' . $e->getMessage());
    dashResponder(['ok' => false, 'erro' => 'Não foi possível carregar agora.'], 500);
}
