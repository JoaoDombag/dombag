<?php
declare(strict_types=1);

// Dashboard modular: catálogo de widgets, layout do usuário e peças de tela.
// Não consulta banco. Rodar com: php tests/dashboard/dashboard_test.php

$_SERVER['DOCUMENT_ROOT'] = realpath(__DIR__ . '/../..');
require_once __DIR__ . '/../../modules/dashboard/dashboard_widgets.php';
require_once __DIR__ . '/../../modules/dashboard/dashboard_ui.php';
require_once __DIR__ . '/../../modules/dashboard/dashboard_dados.php';

$falhas = 0;
function confere(string $nome, $obtido, $esperado): void
{
    global $falhas;
    if ($obtido === $esperado) {
        echo "  ok  {$nome}\n";
        return;
    }
    $falhas++;
    echo "  FALHOU  {$nome}: obtido " . var_export($obtido, true) . ', esperado ' . var_export($esperado, true) . "\n";
}

echo "Catálogo (um arquivo por widget)\n";
$cat = dashCatalogo();
confere('acha os widgets da pasta', count($cat) >= 20, true);
require $_SERVER['DOCUMENT_ROOT'] . '/config/pages.php';
$hrefs = array_column($DOMBAG_PAGINAS, 'href');
foreach ($cat as $k => $w) {
    $erros = [];
    if (!isset(DASH_TAMANHOS[$w['tamanho']])) $erros[] = 'tamanho';
    if (array_diff($w['tamanhos'], array_keys(DASH_TAMANHOS))) $erros[] = 'tamanhos';
    if (!in_array($w['tamanho'], $w['tamanhos'], true)) $erros[] = 'padrão fora dos tamanhos';
    if (!in_array($w['secao'], DASH_SECOES, true)) $erros[] = 'seção';
    if ($w['pagina'] !== null && !in_array($w['pagina'], $hrefs, true)) $erros[] = 'página fora do config/pages.php';
    if (!is_callable(dashCarregarWidget($k)['render'] ?? null)) $erros[] = 'render';
    if ($w['desc'] === '') $erros[] = 'descrição';
    confere("widget {$k}", $erros, []);
}
$ordens = array_values(array_column($cat, 'ordem'));
$ordenadas = $ordens;
sort($ordenadas);
confere('ordenado por ordem', $ordens, $ordenadas);
confere('chave inválida não carrega', dashCarregarWidget('../config'), null);
confere('arquivo inexistente', dashCarregarWidget('nao_existe'), null);

echo "Layout salvo\n";
confere('lista antiga (só chaves) e aliases', dashNormalizarLayout(['kpi_producao', 'grafico_14dias']), [
    ['k' => 'prod_bags_hoje', 't' => 'kpi'],
    ['k' => 'prod_bags_mes', 't' => 'kpi'],
    ['k' => 'prod_agora', 't' => 'kpi'],
    ['k' => 'grafico_14dias', 't' => 'g'],
]);
confere('kpi_saida vira três KPIs', array_column(dashNormalizarLayout(['kpi_saida']), 'k'), ['saida_hoje', 'saida_mes', 'saida_valor_mes']);
confere('chave desconhecida sai', dashNormalizarLayout(['xyz', ['k' => 'saidas_hoje', 't' => 'm']]), [['k' => 'saidas_hoje', 't' => 'm']]);
confere('tamanho não permitido volta ao padrão', dashNormalizarLayout([['k' => 'prod_agora', 't' => 'total']]), [['k' => 'prod_agora', 't' => 'kpi']]);
confere('repetido entra uma vez', count(dashNormalizarLayout(['saidas_hoje', 'saidas_hoje'])), 1);
confere('tamanho escolhido fica', dashNormalizarLayout([['k' => 'grafico_14dias', 't' => 'total']])[0]['t'], 'total');

echo "Peças de tela\n";
confere('moeda curta milhão', dwMoedaCurta(1250000), 'R$ 1,25 mi');
confere('moeda curta mil', dwMoedaCurta(352400), 'R$ 352 mil');
confere('moeda curta pequena', dwMoedaCurta(820.4), 'R$ 820');
confere('moeda curta negativa', dwMoedaCurta(-15000), '−R$ 15 mil');
$k = dwKpi(['label' => 'A <b>', 'valor' => '10', 'href' => '/x?a=1&b=2', 'delta' => -12.5]);
confere('KPI com link é <a>', str_starts_with($k, '<a class="kpi-card'), true);
confere('KPI escapa o rótulo', str_contains($k, 'A &lt;b&gt;'), true);
confere('KPI escapa o link', str_contains($k, 'href="/x?a=1&amp;b=2"'), true);
confere('delta negativo em vermelho', str_contains($k, 'dw-delta down'), true);
confere('delta inverso', str_contains(dwKpi(['label' => 'x', 'valor' => '1', 'delta' => 5, 'delta_inverso' => true]), 'dw-delta down'), true);
confere('KPI sem link é <div>', str_starts_with(dwKpi(['label' => 'x', 'valor' => '1']), '<div'), true);
confere('linha com link', str_starts_with(dwLinha(['href' => '/a', 'titulo' => 't']), '<a class="dash-row dw-link"'), true);
confere('linha sem link', str_starts_with(dwLinha(['titulo' => 't']), '<div class="dash-row"'), true);
$g = dwGrafico(['tipo' => 'bar', 'labels' => ['a'], 'series' => [['S', [1], '--teal']], 'links' => ['/z']]);
confere('gráfico leva a configuração', json_decode(html_entity_decode(preg_replace('/.*data-chart="([^"]*)".*/s', '$1', $g)), true)['links'], ['/z']);

echo "Cache\n";
$n = 0;
$chave = 'teste_' . uniqid();
dashCache($chave, 60, function () use (&$n) { $n++; return ['v' => 1]; });
confere('segunda leitura vem do cache', dashCache($chave, 60, function () use (&$n) { $n++; return ['v' => 2]; }), ['v' => 1]);
confere('calculou uma vez', $n, 1);
$chave2 = 'teste_' . uniqid();
try { dashCache($chave2, 60, function () { throw new RuntimeException('x'); }); } catch (RuntimeException) {}
confere('erro não fica no cache', dashCache($chave2, 60, fn () => 'ok'), 'ok');

echo $falhas ? "\n{$falhas} falha(s)\n" : "\nTudo certo\n";
exit($falhas ? 1 : 0);
