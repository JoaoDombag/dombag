<?php
// Bags produzidos x bags que saíram, dia a dia, nos últimos 14 dias.
return [
    'label'     => 'Produção x Saída — 14 dias',
    'desc'      => 'Gráfico diário de bags produzidos e bags que saíram. Clique numa barra para abrir o dia.',
    'secao'     => 'Produção',
    'icon'      => '<line x1="18" y1="20" x2="18" y2="10"/><line x1="12" y1="20" x2="12" y2="4"/><line x1="6" y1="20" x2="6" y2="14"/><line x1="2" y1="20" x2="22" y2="20"/>',
    'pagina'    => '/pcp/bi',
    'tamanho'   => 'g',
    'tamanhos'  => ['m', 'g', 'total'],
    'padrao'    => true,
    'ordem'     => 100,
    'erp'       => true,
    'atualizar' => 300,
    'render'    => static function (array $c): string {
        $pronto = dashProntoJanela($c['pg']);
        $bagsSaida = [];
        foreach (dashSaidasJanela($c['pg']) as $s) {
            $bagsSaida[$s['dia']] = ($bagsSaida[$s['dia']] ?? 0) + $s['bag'];
        }
        $podeSaida = dwLink($c, '/relatorios/historico-faturamento') !== null;
        $labels = $prod = $saida = $linkP = $linkS = [];
        for ($i = 13; $i >= 0; $i--) {
            $d = date('Y-m-d', strtotime("-$i days"));
            $labels[] = dwDiaSemana($d) . ' ' . dwData($d);
            $prod[]   = round((float) ($pronto[$d][PROD_TIPO_BAG] ?? 0));
            $saida[]  = round((float) ($bagsSaida[$d] ?? 0));
            $linkP[]  = dwLink($c, '/relatorios/producao?data=' . $d, '/pcp/bi');
            $linkS[]  = $podeSaida ? '/relatorios/historico-faturamento?' . http_build_query(['data_ini' => $d, 'data_fim' => $d]) : null;
        }
        $totP = array_sum($prod);
        $totS = array_sum($saida);
        return dwPainel('Produção x Saída de Bags — 14 dias',
            dwPilulas([
                ['bags produzidos', dwNum($totP), '/pcp/bi', 'blue'],
                ['bags que saíram', dwNum($totS), $podeSaida ? '/relatorios/historico-faturamento?' . http_build_query(['data_ini' => date('Y-m-d', strtotime('-13 days')), 'data_fim' => $c['hoje']]) : null, 'teal'],
                ['saldo (produzido − saída)', dwNum($totP - $totS), null, $totP >= $totS ? '' : 'amber'],
            ])
            . dwGrafico([
                'tipo'   => 'bar',
                'labels' => $labels,
                'series' => [['Bags produzidos', $prod, '--blue-light'], ['Saída (bags)', $saida, '--teal']],
                'links'  => [$linkP, $linkS],
            ], 220),
            '/pcp/bi', 'BI da Produção');
    },
];
