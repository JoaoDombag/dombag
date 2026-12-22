<?php
// Vendido no mês (pedidos emitidos), comparado com os mesmos dias do mês anterior.
// Representante vê só os próprios pedidos, como no Dashboard de Vendas.
return [
    'label'     => 'Vendido no mês',
    'desc'      => 'Valor dos pedidos de venda emitidos no mês, comparado com os mesmos dias do mês anterior. Representante vê só os seus.',
    'secao'     => 'Vendas',
    'icon'      => '<circle cx="8" cy="21" r="1"/><circle cx="19" cy="21" r="1"/><path d="M2.05 2.05h2l2.66 12.42a2 2 0 0 0 2 1.58h9.78a2 2 0 0 0 1.95-1.57l1.65-7.43H5.12"/>',
    'pagina'    => '/dashboard-vendas',
    'tamanho'   => 'kpi',
    'tamanhos'  => ['kpi', 'p'],
    'padrao'    => true,
    'ordem'     => 70,
    'erp'       => true,
    'atualizar' => 600,
    'render'    => static function (array $c): string {
        $re = dashVendasEscopo($c);
        $ini = date('Y-m-01');
        [$iniA, $fimA] = dvPeriodoAnterior($ini, $c['hoje']);
        $k = dashVendasChave($re);
        $v = dashCache("vendido_{$k}_{$ini}_{$c['hoje']}", 300, fn () => dvVendido($c['pg'], $ini, $c['hoje'], $re));
        $a = dashCache("vendido_{$k}_{$iniA}_{$fimA}", 3600, fn () => dvVendido($c['pg'], $iniA, $fimA, $re));
        return dwKpi([
            'label' => 'Vendido no mês',
            'valor' => dwMoedaCurta($v['valor']),
            'cor'   => 'blue',
            'icon'  => '<circle cx="8" cy="21" r="1"/><circle cx="19" cy="21" r="1"/><path d="M2.05 2.05h2l2.66 12.42a2 2 0 0 0 2 1.58h9.78a2 2 0 0 0 1.95-1.57l1.65-7.43H5.12"/>',
            'delta' => $a['valor'] > 0 ? ($v['valor'] - $a['valor']) / $a['valor'] * 100 : null,
            'delta_rotulo' => 'vs ' . dwData($iniA) . '–' . dwData($fimA),
            'sub'   => '<b>' . dwNum($v['pedidos']) . '</b> ' . dwPlural($v['pedidos'], 'pedido', 'pedidos') . ' · <b>' . dwNum($v['clientes']) . '</b> ' . dwPlural($v['clientes'], 'cliente', 'clientes'),
            'title' => dwMoeda($v['valor']) . ' — pedidos de venda emitidos no mês (fora digitação e cancelados). Valor de pedido, não de NF-e.',
            'href'  => '/dashboard-vendas',
        ]);
    },
];
