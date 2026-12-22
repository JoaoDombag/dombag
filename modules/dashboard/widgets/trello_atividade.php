<?php
// Trello — Atividade: o painel chega vazio e o dashboard.js lê a API do Trello no navegador.
return [
    'label'     => 'Trello — Atividade',
    'desc'      => 'Movimentos recentes de cards entre listas do board padrão do Trello.',
    'secao'     => 'Trello',
    'icon'      => '<polyline points="22 12 18 12 15 21 9 3 6 12 2 12"/>',
    'pagina'    => '/trello',
    'tamanho'   => 'p',
    'tamanhos'  => ['p', 'm', 'g', 'total'],
    'padrao'    => false,
    'ordem'     => 710,
    'erp'       => false,
    'atualizar' => 600,
    'render'    => static function (array $c): string {
        $board = trim((string) (dashParametro('trello_default_board') ?? ''));
        return '<div class="dw-trello" data-trello="atividade" data-board="' . dwE($board) . '">'
            . dwPainel('Trello — Atividade', '<div class="empty-row">Carregando…</div>', '/trello', 'Ver board') . '</div>';
    },
];
