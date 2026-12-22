<?php
// Pedidos que saíram hoje (finalizados no ERP), com bags e sacarias.
return [
    'label'     => 'Saída hoje',
    'desc'      => 'Pedidos finalizados hoje, com bags e sacarias. Clique para o Histórico do dia.',
    'secao'     => 'Saída',
    'icon'      => '<rect x="1" y="3" width="15" height="13"/><polygon points="16 8 20 8 23 11 23 16 16 16 16 8"/><circle cx="5.5" cy="18.5" r="2.5"/><circle cx="18.5" cy="18.5" r="2.5"/>',
    'pagina'    => '/relatorios/historico-faturamento',
    'tamanho'   => 'kpi',
    'tamanhos'  => ['kpi', 'p'],
    'padrao'    => true,
    'ordem'     => 40,
    'erp'       => true,
    'atualizar' => 180,
    'render'    => static function (array $c): string {
        $hoje = array_filter(dashSaidasJanela($c['pg']), fn ($s) => $s['dia'] === $c['hoje']);
        $t = dashSomaSaidas($hoje);
        return dwKpi([
            'label' => 'Saída hoje',
            'valor' => dwNum($t['pedidos']),
            'cor'   => $t['pedidos'] > 0 ? 'teal' : 'amber',
            'icon'  => '<rect x="1" y="3" width="15" height="13"/><polygon points="16 8 20 8 23 11 23 16 16 16 16 8"/><circle cx="5.5" cy="18.5" r="2.5"/><circle cx="18.5" cy="18.5" r="2.5"/>',
            'sub'   => dwPlural($t['pedidos'], 'pedido', 'pedidos') . ' · <b>' . dwNum($t['bag']) . '</b> bags · <b>' . dwNum($t['sac']) . '</b> sacarias',
            'href'  => '/relatorios/historico-faturamento?' . http_build_query(['data_ini' => $c['hoje'], 'data_fim' => $c['hoje']]),
        ]);
    },
];
