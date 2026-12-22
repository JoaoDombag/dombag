<?php
// Lançamentos do extrato sem par no Yzidro (pago ou recebido no banco sem baixa).
return [
    'label'     => 'Extrato sem baixa',
    'desc'      => 'Lançamentos dos últimos 15 dias (o histórico da Conciliação) que o banco registrou e o Yzidro ainda não tem (status "Transação não encontrada"). Clique para a Conciliação Bancária.',
    'secao'     => 'Financeiro',
    'icon'      => '<path d="M3 3v18h18"/><path d="m19 9-5 5-4-4-3 3"/>',
    'pagina'    => '/financeiro/conciliacao-bancaria',
    'admin'     => true,
    'tamanho'   => 'kpi',
    'tamanhos'  => ['kpi', 'p'],
    'padrao'    => true,
    'ordem'     => 84,
    'erp'       => true,
    'atualizar' => 600,
    'render'    => static function (array $c): string {
        $p = dashCache('extrato_pend15_' . $c['hoje'], 300, fn () => dashExtratoPendente($c['pg'], 15));
        return dwKpi([
            'label' => 'Extrato sem baixa (15 dias)',
            'valor' => dwNum($p['n']),
            'cor'   => $p['n'] > 0 ? 'amber' : 'teal',
            'icon'  => '<path d="M3 3v18h18"/><path d="m19 9-5 5-4-4-3 3"/>',
            'sub'   => $p['n'] > 0 ? dwMoedaCurta($p['valor']) . ' · desde ' . dwData($p['desde']) : 'tudo conciliado',
            'href'  => '/financeiro/conciliacao-bancaria',
        ]);
    },
];
