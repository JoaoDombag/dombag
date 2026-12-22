<?php
// Bags prontos no mês x meta (PARAMETROS meta_producao, definida no BI da Produção).
return [
    'label'     => 'Bags no mês x meta',
    'desc'      => 'Bags analisados no mês, o quanto da meta já foi feito e a média por dia com produção.',
    'secao'     => 'Produção',
    'icon'      => '<line x1="18" y1="20" x2="18" y2="10"/><line x1="12" y1="20" x2="12" y2="4"/><line x1="6" y1="20" x2="6" y2="14"/>',
    'pagina'    => '/pcp/bi',
    'tamanho'   => 'kpi',
    'tamanhos'  => ['kpi', 'p'],
    'padrao'    => true,
    'ordem'     => 20,
    'erp'       => true,
    'atualizar' => 300,
    'render'    => static function (array $c): string {
        $dias = dashProntoJanela($c['pg']);
        $mes = dashSomaPronto($dias, PROD_TIPO_BAG, date('Y-m-01'));
        $comProducao = count(array_filter($dias, static fn ($q, $d) => $d >= date('Y-m-01') && ($q[PROD_TIPO_BAG] ?? 0) > 0, ARRAY_FILTER_USE_BOTH));
        $media = $comProducao ? $mes / $comProducao : 0;
        $meta = dashMetaProducao();
        $pct = $meta > 0 ? $mes / $meta * 100 : null;
        return dwKpi([
            'label' => 'Bags no mês',
            'valor' => dwNum($mes),
            'cor'   => 'blue',
            'icon'  => '<line x1="18" y1="20" x2="18" y2="10"/><line x1="12" y1="20" x2="12" y2="4"/><line x1="6" y1="20" x2="6" y2="14"/>',
            'meta'  => $pct,
            'sub'   => ($pct !== null ? '<b>' . dwNum($pct) . '%</b> da meta de ' . dwNum($meta) : 'sem meta definida')
                     . ($media > 0 ? ' · média ' . dwNum($media) . '/dia' : ''),
            'href'  => '/pcp/bi',
        ]);
    },
];
