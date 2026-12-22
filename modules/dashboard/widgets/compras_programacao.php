<?php
// Materiais com risco de faltar nos próximos 30 dias (Programação de Compras).
return [
    'label'     => 'Materiais em risco',
    'desc'      => 'Materiais da Programação de Compras que precisam de ação nos próximos 30 dias: ruptura prevista, compra atrasada ou consumo a validar.',
    'secao'     => 'Compras',
    'icon'      => '<path d="M21 8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16Z"/><path d="m3.3 7 8.7 5 8.7-5"/><path d="M12 22V12"/>',
    'pagina'    => '/relatorios/programacao-compras',
    'tamanho'   => 'p',
    'tamanhos'  => ['p', 'm', 'g'],
    'padrao'    => true,
    'ordem'     => 430,
    'erp'       => true,
    'atualizar' => 1800,
    'render'    => static function (array $c): string {
        require_once $_SERVER['DOCUMENT_ROOT'] . '/shared/programacao_compras.php';
        $mats = dashCache('programacao_' . $c['hoje'], 900, function () use ($c) {
            // Guarda só o que o widget usa: a programação completa é grande
            return array_map(static fn ($m) => [
                'produto' => (string) $m['produto'], 'unidade' => (string) $m['unidade'], 'acao' => (string) $m['acao'],
                'ruptura' => $m['ruptura'], 'necessidade' => (float) $m['necessidade'],
            ], array_values(array_filter(pcProgramacao($c['pg'], $c['hoje'], 30)['materiais'], static fn ($m) => $m['acao'] !== 'Acompanhar')));
        });
        $porAcao = array_count_values(array_column($mats, 'acao'));
        arsort($porAcao);
        $pills = [];
        foreach (array_slice($porAcao, 0, 3, true) as $acao => $n) {
            $pills[] = [$acao, (string) $n, '/relatorios/programacao-compras', str_starts_with($acao, 'Comprar') || str_starts_with($acao, 'Cobrar') ? 'red' : 'amber'];
        }
        $h = '';
        foreach (array_slice(array_filter($mats, fn ($m) => $m['ruptura'] !== null), 0, 5) as $m) {
            $h .= dwLinha([
                'href'   => '/relatorios/programacao-compras',
                'titulo' => $m['produto'],
                'title'  => $m['produto'],
                'sub'    => dwE($m['acao']) . ($m['necessidade'] > 0 ? ' · faltam ' . dwNum($m['necessidade'], 1) . ' ' . dwE($m['unidade']) : ''),
                'valor'  => dwDiaSemana($m['ruptura']) . ' ' . dwData($m['ruptura']),
                'valor_sub' => 'ruptura',
            ]);
        }
        return dwPainel('Materiais em risco <span class="dw-cont">' . count($mats) . '</span>',
            ($pills ? dwPilulas($pills) : '') . ($h ?: dwVazio($mats ? 'Sem ruptura prevista em 30 dias.' : 'Nenhum material pede ação agora.')),
            '/relatorios/programacao-compras', 'Programação');
    },
];
