<?php
// Maiores clientes do mês pelo valor vendido.
return [
    'label'     => 'Maiores clientes do mês',
    'desc'      => 'Os 8 clientes com mais valor em pedidos emitidos no mês. Representante vê só os seus.',
    'secao'     => 'Vendas',
    'icon'      => '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>',
    'pagina'    => '/dashboard-vendas',
    'tamanho'   => 'p',
    'tamanhos'  => ['p', 'm', 'g'],
    'padrao'    => true,
    'ordem'     => 310,
    'erp'       => true,
    'atualizar' => 1800,
    'render'    => static function (array $c): string {
        $re = dashVendasEscopo($c);
        $ini = date('Y-m-01');
        $top = dashCache('topcli_' . dashVendasChave($re) . "_{$ini}_{$c['hoje']}", 600, fn () => dvTopClientes($c['pg'], $ini, $c['hoje'], $re, 8));
        $max = $top ? max(array_map(fn ($l) => (float) $l['valor'], $top)) : 0;
        $podeHist = dwLink($c, '/relatorios/historico-faturamento') !== null;
        $h = '';
        foreach ($top as $i => $l) {
            $h .= dwLinha([
                // Abre os pedidos do cliente que já saíram (o Dashboard de Vendas não filtra cliente)
                'href'   => $podeHist ? '/relatorios/historico-faturamento?' . http_build_query(['cliente' => $l['nome'], 'data_ini' => date('Y-m-01', strtotime('-11 months')), 'data_fim' => $c['hoje']]) : '/dashboard-vendas',
                'num'    => ($i + 1) . 'º',
                'titulo' => $l['nome'],
                'title'  => $l['nome'],
                'sub'    => dwE(trim($l['cidade']) ?: '') . (trim($l['cidade']) !== '' ? ' · ' : '') . (int) $l['pedidos'] . ' ' . dwPlural((int) $l['pedidos'], 'pedido', 'pedidos'),
                'pct'    => $max > 0 ? (float) $l['valor'] / $max * 100 : null,
                'valor'  => dwMoedaCurta((float) $l['valor']),
            ]);
        }
        return dwPainel('Maiores clientes do mês', $h ?: dwVazio('Nenhum pedido emitido neste mês.'), '/dashboard-vendas', 'Vendas');
    },
];
