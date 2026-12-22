<?php
// O.Ps com apontamento aberto agora: cliente, pessoas, etapas e quanto já ficou pronto.
return [
    'label'     => 'O.Ps em produção agora',
    'desc'      => 'O.Ps com apontamento aberto: cliente, pessoas, etapas e quanto do pedido já ficou pronto. Clique na O.P para a Rastreabilidade.',
    'secao'     => 'Produção',
    'icon'      => '<rect x="2" y="3" width="20" height="14" rx="2"/><path d="M8 21h8M12 17v4"/>',
    'pagina'    => '/pcp/bi',
    'tamanho'   => 'm',
    'tamanhos'  => ['p', 'm', 'g', 'total'],
    'padrao'    => true,
    'ordem'     => 110,
    'erp'       => true,
    'atualizar' => 120,
    'render'    => static function (array $c): string {
        $ops = dashCache('ops_ativas', 60, fn () => dashOpsAtivas($c['pg']));
        $podeRastro = dwLink($c, '/pcp/rastreabilidade') !== null;
        $h = '';
        foreach ($ops as $o) {
            $pct = $o['pedido'] > 0 ? $o['lido'] / $o['pedido'] * 100 : null;
            $h .= dwLinha([
                'href'  => $podeRastro ? '/pcp/rastreabilidade?' . http_build_query(['campo' => 'op', 'q' => $o['op']]) : null,
                'num'   => 'O.P ' . $o['op'],
                'vivo'  => true,
                'titulo' => $o['cliente'] ?: '—',
                'title' => $o['cliente'],
                'sub'   => dwE($o['produto']) . ' · ' . $o['funcs'] . ' ' . dwPlural($o['funcs'], 'pessoa', 'pessoas') . ($o['etapas'] !== '' ? ' · ' . dwE($o['etapas']) : ''),
                'pct'   => $pct,
                'valor' => $pct !== null ? dwNum($pct) . '%' : '—',
                'valor_sub' => dwNum($o['lido']) . ' / ' . ($o['pedido'] > 0 ? dwNum($o['pedido']) : '—') . ' ' . dwE($o['unidade']),
            ]);
        }
        return dwPainel('O.Ps em produção agora <span class="dw-cont">' . count($ops) . '</span>',
            $h ?: dwVazio('Nenhuma O.P com apontamento em aberto.'),
            dwLink($c, '/pcp/painel-ops', '/pcp/bi'), 'Painel de OPs');
    },
];
