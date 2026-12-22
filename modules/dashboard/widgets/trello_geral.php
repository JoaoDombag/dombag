<?php
// Trello — Visão geral: o painel chega vazio e o dashboard.js lê a API do Trello no navegador.
return [
    'label'     => 'Trello — Visão geral',
    'desc'      => 'Cards abertos por lista, vencidos e com prazo hoje no board padrão do Trello.',
    'secao'     => 'Trello',
    'icon'      => '<rect x="3" y="3" width="7" height="18" rx="2"/><rect x="14" y="3" width="7" height="11" rx="2"/>',
    'pagina'    => '/trello',
    'tamanho'   => 'g',
    'tamanhos'  => ['p', 'm', 'g', 'total'],
    'padrao'    => false,
    'ordem'     => 700,
    'erp'       => false,
    'atualizar' => 600,
    'render'    => static function (array $c): string {
        $board = trim((string) (dashParametro('trello_default_board') ?? ''));
        return '<div class="dw-trello" data-trello="geral" data-board="' . dwE($board) . '">'
            . dwPainel('Trello — Visão geral', '<div class="empty-row">Carregando…</div>', '/trello', 'Ver board') . '</div>';
    },
];
