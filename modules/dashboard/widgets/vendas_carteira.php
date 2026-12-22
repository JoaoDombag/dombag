<?php
// Carteira: pedidos de venda dos últimos 12 meses ainda não finalizados.
return [
    'label'     => 'Carteira em aberto',
    'desc'      => 'Pedidos de venda dos últimos 12 meses que ainda não saíram (mesmo critério do Dashboard de Vendas).',
    'secao'     => 'Vendas',
    'icon'      => '<path d="M20 7H4a2 2 0 0 0-2 2v10a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2V9a2 2 0 0 0-2-2Z"/><path d="M16 21V5a2 2 0 0 0-2-2h-4a2 2 0 0 0-2 2v16"/>',
    'pagina'    => '/dashboard-vendas',
    'tamanho'   => 'kpi',
    'tamanhos'  => ['kpi', 'p'],
    'padrao'    => true,
    'ordem'     => 81,
    'erp'       => true,
    'atualizar' => 600,
    'render'    => static function (array $c): string {
        $re = dashVendasEscopo($c);
        $cart = dashCache('carteira_' . dashVendasChave($re) . '_' . $c['hoje'], 300, fn () => dvCarteira($c['pg'], $re));
        return dwKpi([
            'label' => 'Carteira em aberto',
            'valor' => dwMoedaCurta($cart['valor']),
            'cor'   => 'amber',
            'icon'  => '<path d="M20 7H4a2 2 0 0 0-2 2v10a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2V9a2 2 0 0 0-2-2Z"/><path d="M16 21V5a2 2 0 0 0-2-2h-4a2 2 0 0 0-2 2v16"/>',
            'sub'   => '<b>' . dwNum($cart['pedidos']) . '</b> ' . dwPlural($cart['pedidos'], 'pedido ainda não saiu', 'pedidos ainda não saíram'),
            'title' => dwMoeda($cart['valor']) . ' — pedidos emitidos nos últimos 12 meses e ainda não finalizados',
            'href'  => '/dashboard-vendas',
        ]);
    },
];
