<?php
// Vendido (emissão) x finalizado (saída), mês a mês, nos últimos 12 meses.
return [
    'label'     => 'Vendas — 12 meses',
    'desc'      => 'Vendido x finalizado mês a mês nos últimos 12 meses. Clique num mês para abrir o Dashboard de Vendas naquele período.',
    'secao'     => 'Vendas',
    'icon'      => '<polyline points="22 12 18 12 15 21 9 3 6 12 2 12"/>',
    'pagina'    => '/dashboard-vendas',
    'tamanho'   => 'g',
    'tamanhos'  => ['m', 'g', 'total'],
    'padrao'    => true,
    'ordem'     => 300,
    'erp'       => true,
    'atualizar' => 1800,
    'render'    => static function (array $c): string {
        $re = dashVendasEscopo($c);
        $s = dashCache('serie12_' . dashVendasChave($re) . '_' . $c['hoje'], 900, fn () => dvSerieMensal($c['pg'], $c['hoje'], $re));
        $links = [];
        $m = new DateTimeImmutable(date('Y-m-01', strtotime('-11 months', strtotime(date('Y-m-01')))));
        foreach ($s['labels'] as $_) {
            $links[] = '/dashboard-vendas?' . http_build_query(['data_ini' => $m->format('Y-m-01'), 'data_fim' => min($m->format('Y-m-t'), $c['hoje'])]);
            $m = $m->modify('+1 month');
        }
        $n = count($s['vendido']);
        $mediaV = $n > 1 ? array_sum(array_slice($s['vendido'], 0, -1)) / ($n - 1) : 0;
        return dwPainel('Vendido x Finalizado — 12 meses',
            dwPilulas([
                ['vendido em 12 meses', dwMoedaCurta(array_sum($s['vendido'])), '/dashboard-vendas?' . http_build_query(['data_ini' => date('Y-m-01', strtotime('-11 months', strtotime(date('Y-m-01')))), 'data_fim' => $c['hoje']]), 'blue'],
                ['finalizado em 12 meses', dwMoedaCurta(array_sum($s['finalizado'])), null, 'teal'],
                ['média mensal vendida (11 meses fechados)', dwMoedaCurta($mediaV), null, ''],
            ])
            . dwGrafico([
                'tipo'    => 'bar',
                'labels'  => $s['labels'],
                'series'  => [['Vendido', $s['vendido'], '--blue-light'], ['Finalizado', $s['finalizado'], '--teal']],
                'links'   => $links,
                'formato' => 'moeda',
            ], 230),
            '/dashboard-vendas', 'Dashboard de Vendas');
    },
];
