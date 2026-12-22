<?php
// Bags prontos (lidos na Análise) hoje, comparados com o último dia com produção.
return [
    'label'     => 'Bags produzidos hoje',
    'desc'      => 'Bags analisados hoje e no último dia com produção. Clique para ver o relatório do dia.',
    'secao'     => 'Produção',
    'icon'      => '<path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/>',
    'pagina'    => '/pcp/bi',
    'tamanho'   => 'kpi',
    'tamanhos'  => ['kpi', 'p'],
    'padrao'    => true,
    'ordem'     => 10,
    'erp'       => true,
    'atualizar' => 120,
    'render'    => static function (array $c): string {
        $dias = dashProntoJanela($c['pg']);
        $hoje = (float) ($dias[$c['hoje']][PROD_TIPO_BAG] ?? 0);
        $ant = null;
        $antQ = 0.0;
        foreach ($dias as $d => $q) {
            $v = (float) ($q[PROD_TIPO_BAG] ?? 0);
            if ($d < $c['hoje'] && $v > 0 && ($ant === null || $d > $ant)) {
                $ant = $d;
                $antQ = $v;
            }
        }
        return dwKpi([
            'label' => 'Bags produzidos hoje',
            'valor' => dwNum($hoje),
            'cor'   => $hoje > 0 ? 'teal' : 'amber',
            'icon'  => '<path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/>',
            'delta' => $ant && $antQ > 0 && $hoje > 0 ? ($hoje - $antQ) / $antQ * 100 : null,
            'delta_rotulo' => $ant ? 'vs ' . dwData($ant) : '',
            'sub'   => $ant ? ($hoje > 0 ? '' : dwData($ant) . ': <b>' . dwNum($antQ) . '</b>') : 'bags analisados',
            'href'  => dwLink($c, '/relatorios/producao?data=' . $c['hoje'], '/pcp/bi'),
            'title' => 'Bags lidos na Análise (etapa final do bag)',
        ]);
    },
];
