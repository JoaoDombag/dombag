<?php
// Valor dos pedidos finalizados no mês (sem IPI), comparado com os mesmos dias do mês anterior.
return [
    'label'     => 'Pedidos finalizados (R$)',
    'desc'      => 'Valor dos pedidos finalizados no mês, sem IPI, comparado com os mesmos dias do mês anterior. Não é o total de NF-e.',
    'secao'     => 'Saída',
    'icon'      => '<line x1="12" y1="1" x2="12" y2="23"/><path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/>',
    'pagina'    => '/relatorios/historico-faturamento',
    'tamanho'   => 'kpi',
    'tamanhos'  => ['kpi', 'p'],
    'padrao'    => true,
    'ordem'     => 60,
    'erp'       => true,
    'atualizar' => 300,
    'render'    => static function (array $c): string {
        require_once $_SERVER['DOCUMENT_ROOT'] . '/modules/comercial/dashboard_vendas_dados.php';
        $ini = date('Y-m-01');
        $atual = array_filter(dashSaidasJanela($c['pg']), fn ($s) => $s['dia'] >= $ini);
        $t = dashSomaSaidas($atual);
        [$iniA, $fimA] = dvPeriodoAnterior($ini, $c['hoje']);
        $ant = dashCache('finalizado_' . $iniA . '_' . $fimA, 3600, fn () => dvFinalizado($c['pg'], $iniA, $fimA, null));
        $hoje = dashSomaSaidas(array_filter($atual, fn ($s) => $s['dia'] === $c['hoje']));
        return dwKpi([
            'label' => 'Finalizado no mês',
            'valor' => dwMoedaCurta($t['valor']),
            'cor'   => 'teal',
            'icon'  => '<line x1="12" y1="1" x2="12" y2="23"/><path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/>',
            'delta' => $ant['valor'] > 0 ? ($t['valor'] - $ant['valor']) / $ant['valor'] * 100 : null,
            'delta_rotulo' => 'vs ' . dwData($iniA) . '–' . dwData($fimA),
            'sub'   => $hoje['valor'] != 0 ? dwMoedaCurta($hoje['valor']) . ' hoje' : 'nada hoje',
            'title' => dwMoeda($t['valor']) . ' — valor dos pedidos finalizados no ERP, sem IPI. Não é o total de NF-e autorizadas.',
            'href'  => '/relatorios/historico-faturamento?' . http_build_query(['data_ini' => $ini, 'data_fim' => $c['hoje']]),
        ]);
    },
];
