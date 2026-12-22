<?php
// Requisições de compra que esperam por você: suas em andamento, a cotar,
// a aprovar e aguardando nota, conforme o seu papel no módulo Compras.
return [
    'label'     => 'Compras — pendências',
    'desc'      => 'Requisições de compra que esperam por você: as suas em andamento e, para comprador e aprovador, as que estão a cotar, a aprovar e aguardando nota.',
    'secao'     => 'Compras',
    'icon'      => '<path d="M6 2 3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4Z"/><path d="M3 6h18"/><path d="M16 10a4 4 0 0 1-8 0"/>',
    'pagina'    => '/compras',
    'tamanho'   => 'p',
    'tamanhos'  => ['p', 'm', 'g'],
    'padrao'    => true,
    'ordem'     => 105,
    'erp'       => false,
    'atualizar' => 300,
    'render'    => static function (array $c): string {
        require_once $_SERVER['DOCUMENT_ROOT'] . '/shared/compras.php';
        $uid = (int) $c['uid'];
        $n = cmpContagens($uid);
        $comprador = cmpEhComprador($uid);
        $aprovador = cmpEhAprovador($uid);
        $pills = [['minhas em andamento', (string) ($n['minhas'] ?? 0), '/compras?aba=minhas', '']];
        if ($aprovador) $pills[] = ['para aprovar', (string) ($n['aprovar'] ?? 0), '/compras?aba=aprovar', ($n['aprovar'] ?? 0) ? 'amber' : 'mudo'];
        if ($comprador) {
            $pills[] = ['a cotar', (string) ($n['cotar'] ?? 0), '/compras/cotacoes?aba=cotar', ($n['cotar'] ?? 0) ? 'blue' : 'mudo'];
            $pills[] = ['aguardando nota', (string) ($n['nota'] ?? 0), '/compras/cotacoes?aba=nota', ''];
        }
        // A lista mostra o que mais pede ação de quem vê
        $aba = $aprovador && ($n['aprovar'] ?? 0) ? 'aprovar' : ($comprador && ($n['cotar'] ?? 0) ? 'cotar' : 'minhas');
        $lista = cmpListar($aba, $uid);
        if ($aba === 'minhas') {
            $lista = array_filter($lista, fn ($r) => in_array($r['REQ_STATUS'], ['requisitada', 'cotacao', 'aprovacao', 'aprovada'], true));
        }
        $h = '';
        foreach (array_slice($lista, 0, 5) as $r) {
            $itens = (int) $r['N_ITENS'];
            $h .= dwLinha([
                'href'   => '/compras/requisicao?id=' . (int) $r['REQ_CODIGO'],
                'num'    => '#' . $r['REQ_CODIGO'],
                'titulo' => (string) ($r['PRIMEIRO_ITEM'] ?: 'Requisição ' . $r['REQ_CODIGO']) . ($itens > 1 ? ' +' . ($itens - 1) : ''),
                'badge'  => $r['REQ_PRIORIDADE'] === 'urgente' ? 'Urgente' : null,
                'badge_cor' => 'red',
                'sub'    => dwE(trim((string) $r['SOLICITANTE']) . ($r['REQ_SETOR'] ? ' · ' . $r['REQ_SETOR'] : '')),
                'valor'  => dwE(CMP_STATUS[$r['REQ_STATUS']][0] ?? $r['REQ_STATUS']),
                'valor_sub' => dwData(substr((string) $r['REQ_CRIADO'], 0, 10)),
            ]);
        }
        $tit = ['aprovar' => 'Aguardando sua aprovação', 'cotar' => 'A cotar', 'minhas' => 'Suas requisições em andamento'][$aba];
        return dwPainel('Compras',
            dwPilulas($pills) . '<div class="dw-sub">' . $tit . '</div>'
            . ($h ?: dwVazio('Nenhuma requisição em andamento. <a class="panel-action" href="/compras">Fazer uma requisição →</a>')),
            ['aprovar' => '/compras?aba=aprovar', 'cotar' => '/compras/cotacoes?aba=cotar', 'minhas' => '/compras'][$aba], 'Requisições');
    },
];
