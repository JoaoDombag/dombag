<?php
// Fluxo de caixa projetado para 30 dias, com as opções padrão da tela Fluxo de Caixa.
return [
    'label'     => 'Fluxo de caixa — 30 dias',
    'desc'      => 'Saldo projetado dia a dia nos próximos 30 dias (mesma conta e opções padrão do Fluxo de Caixa), entradas, saídas e o menor saldo.',
    'secao'     => 'Financeiro',
    'icon'      => '<polyline points="22 7 13.5 15.5 8.5 10.5 2 17"/><polyline points="16 7 22 7 22 13"/>',
    'pagina'    => '/financeiro/fluxo-caixa',
    'admin'     => true,
    'tamanho'   => 'g',
    'tamanhos'  => ['m', 'g', 'total'],
    'padrao'    => true,
    'ordem'     => 420,
    'erp'       => true,
    'atualizar' => 900,
    'render'    => static function (array $c): string {
        require_once $_SERVER['DOCUMENT_ROOT'] . '/shared/fluxo_caixa.php';
        $proj = dashCache('fluxo30_' . $c['hoje'], 300, function () use ($c) {
            $dias = [];
            for ($i = 0; $i < 30; $i++) $dias[] = date('Y-m-d', strtotime($c['hoje'] . " +{$i} days"));
            $dados = fcxDados($c['pg'], $c['hoje'], end($dias));
            $saldo = round(array_sum(array_column($dados['contas'], 'saldo')), 2);
            // Padrão da tela: certos + provisionados + a pagar vencido; a receber vencido fica fora
            $incluir = ['receber' => true, 'cheque' => true, 'pagar' => true, 'agendado' => true,
                        'prov_compra' => true, 'prov_outros' => true, 'pagar_venc' => true, 'receber_venc' => false];
            return ['inicial' => $saldo] + fcxProjetar($saldo, $dados['eventos'], $dias, $incluir);
        });
        $labels = $saldos = $ent = $sai = [];
        foreach ($proj['dias'] as $d) {
            $labels[] = dwDiaSemana($d['data']) . ' ' . dwData($d['data']);
            $saldos[] = $d['saldo'];
            $ent[] = $d['entradas'];
            $sai[] = -$d['saidas'];
        }
        return dwPainel('Fluxo de caixa — próximos 30 dias',
            dwPilulas([
                ['saldo hoje', dwMoedaCurta($proj['inicial']), null, ''],
                ['entradas', dwMoedaCurta($proj['entradas']), null, 'teal'],
                ['saídas', dwMoedaCurta($proj['saidas']), null, 'amber'],
                ['menor saldo · ' . dwData($proj['dia_minimo']), dwMoedaCurta($proj['minimo']), null, $proj['minimo'] < 0 ? 'red' : ''],
                ['saldo em 30 dias', dwMoedaCurta($proj['final']), null, $proj['final'] < 0 ? 'red' : 'blue'],
            ])
            . dwGrafico([
                'tipo'     => 'bar',
                'labels'   => $labels,
                'series'   => [['Saldo do dia', $saldos, '--blue-light', 'line'], ['Entradas', $ent, '--teal'], ['Saídas', $sai, '--amber']],
                'empilhado'=> true,
                'links'    => '/financeiro/fluxo-caixa',
                'formato'  => 'moeda',
            ], 230),
            '/financeiro/fluxo-caixa', 'Fluxo de Caixa');
    },
];
