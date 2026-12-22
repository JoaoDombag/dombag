<?php
// Agenda de produção dos próximos 7 dias (PCP_AGENDA) e o andamento de hoje.
return [
    'label'     => 'Agenda de produção',
    'desc'      => 'Pedidos agendados nos próximos 7 dias e quanto do agendado de hoje já ficou pronto. Clique no dia ou no pedido para abrir o calendário.',
    'secao'     => 'Planejamento',
    'icon'      => '<rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/><path d="m9 16 2 2 4-4"/>',
    'pagina'    => '/pcp/agendamento',
    'tamanho'   => 'm',
    'tamanhos'  => ['p', 'm', 'g', 'total'],
    'padrao'    => true,
    'ordem'     => 200,
    'erp'       => true,
    'atualizar' => 300,
    'render'    => static function (array $c): string {
        $ini = $c['hoje'];
        $fim = date('Y-m-d', strtotime('+6 days'));
        $slots = dashCache('agenda_' . $ini, 120, fn () => dashAgenda(dbPDO(), $c['pg'], $ini, $fim));
        $porDia = [];
        foreach ($slots as $s) {
            $porDia[$s['dia']][] = $s;
        }
        $pills = [];
        for ($d = $ini; $d <= $fim; $d = date('Y-m-d', strtotime($d . ' +1 day'))) {
            $n = count(array_unique(array_column($porDia[$d] ?? [], 'prg')));
            $pills[] = [($d === $ini ? 'hoje' : dwDiaSemana($d) . ' ' . dwData($d)), (string) $n,
                '/pcp/agendamento?mes=' . substr($d, 0, 7), $d === $ini ? 'blue' : ($n ? '' : 'mudo')];
        }
        // Lista: hoje; sem nada hoje, o próximo dia com agenda
        $dia = isset($porDia[$ini]) ? $ini : (array_key_first($porDia) ?? null);
        $h = '';
        foreach ($dia ? $porDia[$dia] : [] as $s) {
            $un = prodUnidade($s['tipo']);
            $pct = $s['qtd'] > 0 ? $s['feito'] / $s['qtd'] * 100 : null;
            $h .= dwLinha([
                'href'   => '/pcp/agendamento?' . http_build_query(['mes' => substr($s['dia'], 0, 7), 'busca' => $s['op']]),
                'num'    => $s['pedido'] !== '' ? 'Ped. ' . $s['pedido'] : 'O.P ' . $s['op'],
                'titulo' => $s['cliente'] ?: '—',
                'sub'    => ($s['tipo'] === PROD_TIPO_BAG ? 'Big Bag' : 'Sacaria') . ' · O.P ' . $s['op'],
                'pct'    => $dia === $ini ? $pct : null,
                'valor'  => $dia === $ini ? dwNum($s['feito']) . ' / ' . dwNum($s['qtd']) : dwNum($s['qtd']),
                'valor_sub' => $un,
            ]);
        }
        $titLista = $dia === null ? '' : '<div class="dw-sub">' . ($dia === $ini ? 'Hoje' : 'Nada para hoje · próximo: ' . dwDiaSemana($dia) . ' ' . dwData($dia)) . '</div>';
        return dwPainel('Agenda de produção — 7 dias',
            dwPilulas($pills) . $titLista . ($h ?: dwVazio('Nenhum pedido agendado nos próximos 7 dias.')),
            '/pcp/agendamento', 'Calendário');
    },
];
