<?php
// Pedidos que saíram no mês, com bags e sacarias.
return [
    'label'     => 'Saída do mês',
    'desc'      => 'Pedidos finalizados no mês, com bags e sacarias. Clique para o Histórico do mês.',
    'secao'     => 'Saída',
    'icon'      => '<rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/>',
    'pagina'    => '/relatorios/historico-faturamento',
    'tamanho'   => 'kpi',
    'tamanhos'  => ['kpi', 'p'],
    'padrao'    => true,
    'ordem'     => 50,
    'erp'       => true,
    'atualizar' => 300,
    'render'    => static function (array $c): string {
        $mes = array_filter(dashSaidasJanela($c['pg']), fn ($s) => $s['dia'] >= date('Y-m-01'));
        $t = dashSomaSaidas($mes);
        return dwKpi([
            'label' => 'Saída do mês',
            'valor' => dwNum($t['pedidos']),
            'cor'   => 'blue',
            'icon'  => '<rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/>',
            'sub'   => 'pedidos · <b>' . dwNum($t['bag']) . '</b> bags · <b>' . dwNum($t['sac']) . '</b> sacarias',
            'href'  => '/relatorios/historico-faturamento?' . http_build_query(['data_ini' => date('Y-m-01'), 'data_fim' => $c['hoje']]),
        ]);
    },
];
