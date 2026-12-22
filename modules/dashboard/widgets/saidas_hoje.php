<?php
// Lista dos pedidos que saíram hoje.
return [
    'label'     => 'Saídas de hoje',
    'desc'      => 'Lista dos pedidos finalizados hoje, com cliente, quantidades e valor. Clique no pedido para abri-lo no Histórico.',
    'secao'     => 'Saída',
    'icon'      => '<rect x="3" y="3" width="18" height="18" rx="2"/><path d="M3 9h18M3 15h18M9 3v18"/>',
    'pagina'    => '/relatorios/historico-faturamento',
    'tamanho'   => 'm',
    'tamanhos'  => ['p', 'm', 'g', 'total'],
    'padrao'    => true,
    'ordem'     => 120,
    'erp'       => true,
    'atualizar' => 180,
    'render'    => static function (array $c): string {
        $hoje = array_values(array_filter(dashSaidasJanela($c['pg']), fn ($s) => $s['dia'] === $c['hoje']));
        $h = '';
        foreach ($hoje as $s) {
            $h .= dwLinha([
                'href'   => '/relatorios/historico-faturamento?' . http_build_query(['data_ini' => $c['hoje'], 'data_fim' => $c['hoje'], 'pedido' => $s['pedido']]),
                'num'    => $s['pedido'],
                'titulo' => $s['cliente'] ?: '—',
                'title'  => $s['cliente'],
                'badge'  => $s['devolucao'] ? 'DEV' : null,
                'badge_cor' => 'red',
                'sub'    => implode(' · ', array_filter([
                    $s['bag'] != 0 ? dwNum($s['bag']) . ' bags' : '',
                    $s['sac'] != 0 ? dwNum($s['sac']) . ' sacarias' : '',
                    $s['bag'] == 0 && $s['sac'] == 0 ? dwNum($s['pecas']) . ' peças' : '',
                ])),
                'valor'  => dwMoeda($s['valor']),
            ]);
        }
        if (!$h) {
            $ultima = dashCache('ultima_saida_' . $c['hoje'], 600, fn () => dashUltimaSaida($c['pg']));
            $h = dwVazio('Nenhum pedido saiu hoje ainda.' . ($ultima ? '<br><a class="panel-action" href="' . dwE('/relatorios/historico-faturamento?' . http_build_query(['data_ini' => $ultima, 'data_fim' => $ultima])) . '">Última saída em ' . dwData($ultima, 'd/m/Y') . ' →</a>' : ''));
        }
        return dwPainel('Saídas de hoje <span class="dw-cont">' . count($hoje) . '</span>', $h,
            '/relatorios/historico-faturamento?' . http_build_query(['data_ini' => $c['hoje'], 'data_fim' => $c['hoje']]), 'Histórico');
    },
];
