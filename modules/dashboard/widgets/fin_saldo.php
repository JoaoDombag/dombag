<?php
// Saldo das contas lido pelo banco (Open Finance), o mesmo do Fluxo de Caixa.
return [
    'label'     => 'Saldo em banco',
    'desc'      => 'Soma do saldo das contas lido pelo banco (Open Finance), o mesmo ponto de partida do Fluxo de Caixa.',
    'secao'     => 'Financeiro',
    'icon'      => '<rect x="2" y="5" width="20" height="14" rx="2"/><path d="M2 10h20"/><path d="M6 15h4"/>',
    'pagina'    => '/financeiro/fluxo-caixa',
    'admin'     => true,
    'tamanho'   => 'kpi',
    'tamanhos'  => ['kpi', 'p'],
    'padrao'    => true,
    'ordem'     => 83,
    'erp'       => true,
    'atualizar' => 300,
    'render'    => static function (array $c): string {
        $contas = dashCache('saldos_bancos', 120, fn () => dashSaldosBancos($c['pg']));
        $total = array_sum(array_column($contas, 'saldo'));
        $lido = max(array_map(fn ($x) => (string) $x['lido_em'], $contas) ?: ['']);
        return dwKpi([
            'label' => 'Saldo em banco',
            'valor' => dwMoedaCurta($total),
            'cor'   => $total < 0 ? 'red' : 'teal',
            'icon'  => '<rect x="2" y="5" width="20" height="14" rx="2"/><path d="M2 10h20"/><path d="M6 15h4"/>',
            'sub'   => count($contas) . ' ' . dwPlural(count($contas), 'conta', 'contas') . ($lido !== '' ? ' · lido às ' . date('H:i', strtotime($lido)) : ''),
            'title' => implode("\n", array_map(fn ($x) => $x['nome'] . ': ' . dwMoeda($x['saldo']), $contas)),
            'href'  => '/financeiro/fluxo-caixa',
        ]);
    },
];
