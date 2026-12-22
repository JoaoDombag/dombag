<?php
// Sacarias prontas no mês (Corte apontado; sem Corte, o fechamento da OP).
return [
    'label'     => 'Sacarias no mês',
    'desc'      => 'Sacarias prontas no mês e hoje (Corte, ou fechamento da O.P quando não há Corte apontado).',
    'secao'     => 'Produção',
    'icon'      => '<path d="M6 2 3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4Z"/><path d="M3 6h18"/>',
    'pagina'    => '/pcp/bi',
    'tamanho'   => 'kpi',
    'tamanhos'  => ['kpi', 'p'],
    'padrao'    => true,
    'ordem'     => 25,
    'erp'       => true,
    'atualizar' => 300,
    'render'    => static function (array $c): string {
        $dias = dashProntoJanela($c['pg']);
        $mes = dashSomaPronto($dias, PROD_TIPO_SACARIA, date('Y-m-01'));
        $hoje = (float) ($dias[$c['hoje']][PROD_TIPO_SACARIA] ?? 0);
        return dwKpi([
            'label' => 'Sacarias no mês',
            'valor' => dwNum($mes),
            'cor'   => 'blue',
            'icon'  => '<path d="M6 2 3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4Z"/><path d="M3 6h18"/>',
            'sub'   => 'hoje: <b>' . dwNum($hoje) . '</b>',
            'href'  => dwLink($c, '/pcp/agendamento', '/pcp/bi'),
            'title' => 'A sacaria costuma ser lançada de uma vez no fechamento da O.P: a data é a do lançamento.',
        ]);
    },
];
