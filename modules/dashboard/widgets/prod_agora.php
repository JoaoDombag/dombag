<?php
// Quem está com apontamento aberto agora, e em quantas O.Ps.
return [
    'label'     => 'Produzindo agora',
    'desc'      => 'Funcionários com apontamento aberto e em quantas O.Ps. Clique para a Produção em Tempo Real.',
    'secao'     => 'Produção',
    'icon'      => '<path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>',
    'pagina'    => '/pcp/bi',
    'tamanho'   => 'kpi',
    'tamanhos'  => ['kpi', 'p'],
    'padrao'    => true,
    'ordem'     => 30,
    'erp'       => true,
    'atualizar' => 60,
    'render'    => static function (array $c): string {
        $a = dashCache('produzindo_agora', 30, fn () => dashProduzindoAgora($c['pg']));
        return dwKpi([
            'label' => 'Produzindo agora',
            'valor' => dwNum($a['funcionarios']),
            'cor'   => $a['funcionarios'] > 0 ? 'teal' : 'amber',
            'icon'  => '<path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>',
            'sub'   => dwPlural($a['funcionarios'], 'funcionário', 'funcionários') . ' em <b>' . dwNum($a['ops']) . '</b> ' . dwPlural($a['ops'], 'O.P', 'O.Ps'),
            'href'  => dwLink($c, '/pcp/tempo-real', '/pcp/bi-individual') ?? '/pcp/bi',
        ]);
    },
];
