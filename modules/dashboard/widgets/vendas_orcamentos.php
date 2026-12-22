<?php
// Orçamentos emitidos no mês.
return [
    'label'     => 'Orçamentos no mês',
    'desc'      => 'Quantidade e valor dos orçamentos emitidos no mês no ERP.',
    'secao'     => 'Vendas',
    'icon'      => '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/>',
    'pagina'    => '/dashboard-vendas',
    'tamanho'   => 'kpi',
    'tamanhos'  => ['kpi', 'p'],
    'padrao'    => true,
    'ordem'     => 82,
    'erp'       => true,
    'atualizar' => 600,
    'render'    => static function (array $c): string {
        $re = dashVendasEscopo($c);
        $ini = date('Y-m-01');
        $o = dashCache('orcamentos_' . dashVendasChave($re) . "_{$ini}_{$c['hoje']}", 300, fn () => dvOrcamentos($c['pg'], $ini, $c['hoje'], $re));
        return dwKpi([
            'label' => 'Orçamentos no mês',
            'valor' => dwNum($o['qtd']),
            'cor'   => 'blue',
            'icon'  => '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/>',
            'sub'   => dwMoedaCurta($o['valor']) . ' orçados',
            'href'  => '/dashboard-vendas',
        ]);
    },
];
