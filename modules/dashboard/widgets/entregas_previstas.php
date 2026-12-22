<?php
// Pedidos planejados com entrega esperada atrasada, hoje ou nos próximos 7 dias.
return [
    'label'     => 'Entregas previstas',
    'desc'      => 'Pedidos com entrega esperada atrasada ou nos próximos 7 dias e quanto de cada um já foi produzido. Pedido todo produzido não conta como atrasado.',
    'secao'     => 'Planejamento',
    'icon'      => '<rect x="1" y="3" width="15" height="13"/><polygon points="16 8 20 8 23 11 23 16 16 16 16 8"/><circle cx="5.5" cy="18.5" r="2.5"/><circle cx="18.5" cy="18.5" r="2.5"/>',
    'pagina'    => '/pcp/agendamento',
    'tamanho'   => 'm',
    'tamanhos'  => ['p', 'm', 'g', 'total'],
    'padrao'    => true,
    'ordem'     => 210,
    'erp'       => true,
    'atualizar' => 600,
    'render'    => static function (array $c): string {
        require_once $_SERVER['DOCUMENT_ROOT'] . '/modules/pcp/agendamento_dados.php';
        $db = dbPDO();
        $ate = date('Y-m-d', strtotime('+7 days'));
        $lista = dashEntregas($db, $ate);
        $prog = agProgresso($db, $c['pg'], array_column($lista, 'PROD_CODIGO', 'PRG_CODIGO'));
        $atr = $hj = $prox = 0;
        $linhas = '';
        foreach ($lista as $e) {
            $p = $prog[(int) $e['PRG_CODIGO']] ?? null;
            $data = substr((string) $e['DATA_ENTREGA_ESPERADA'], 0, 10);
            $concluido = !empty($p['concluido']);
            if ($data < $c['hoje'] && $concluido) {
                continue;   // atrasada no papel, mas já produzida
            }
            if ($data < $c['hoje']) { $atr++; $badge = 'Atrasada'; $cor = 'red'; }
            elseif ($data === $c['hoje']) { $hj++; $badge = 'Hoje'; $cor = 'amber'; }
            else { $prox++; $badge = $concluido ? 'Produzido' : ''; $cor = 'teal'; }
            $tot = $feito = 0.0;
            foreach ($p['tipos'] ?? [] as $t) { $tot += $t['total']; $feito += $t['produzido']; }
            $linhas .= dwLinha([
                'href'   => agLinkCalendario((int) $e['PROD_CODIGO'], $p),
                'num'    => trim((string) $e['VENDA_REF']) !== '' ? 'Ped. ' . trim((string) $e['VENDA_REF']) : 'O.P ' . $e['PROD_CODIGO'],
                'titulo' => trim((string) $e['CLI_NOME']) ?: '—',
                'badge'  => $badge ?: null,
                'badge_cor' => $cor,
                'sub'    => dwE(implode(' · ', agProgressoLinhas($p)) ?: 'O.P ' . $e['PROD_CODIGO']),
                'pct'    => $tot > 0 ? $feito / $tot * 100 : null,
                'valor'  => dwDiaSemana($data) . ' ' . dwData($data),
                'valor_sub' => 'entrega',
            ]);
        }
        return dwPainel('Entregas previstas',
            dwPilulas([
                ['atrasadas', (string) $atr, null, $atr ? 'red' : 'mudo'],
                ['para hoje', (string) $hj, null, $hj ? 'amber' : 'mudo'],
                ['próximos 7 dias', (string) $prox, null, ''],
            ]) . ($linhas ?: dwVazio('Nenhuma entrega prevista para os próximos 7 dias.')),
            dwLink($c, '/pcp/reuniao', '/pcp/agendamento'), 'Reunião de Planejamento');
    },
];
