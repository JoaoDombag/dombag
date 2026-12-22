<?php
// Access points da fábrica (última leitura do GWN.Cloud, gravada em GWN_AP pelo cron).
return [
    'label'     => 'Access Points',
    'desc'      => 'Status de cada access point da fábrica (GWN.Cloud), clientes conectados e há quanto tempo está no ar ou fora.',
    'secao'     => 'Rede',
    'icon'      => '<path d="M5 12.55a11 11 0 0 1 14.08 0"/><path d="M1.42 9a16 16 0 0 1 21.16 0"/><path d="M8.53 16.11a6 6 0 0 1 6.95 0"/><line x1="12" y1="20" x2="12.01" y2="20"/>',
    'pagina'    => '/rede/access-points',
    'tamanho'   => 'p',
    'tamanhos'  => ['p', 'm', 'g'],
    'padrao'    => false,
    'ordem'     => 600,
    'erp'       => false,
    'atualizar' => 120,
    'render'    => static function (array $c): string {
        $aps = [];
        $coleta = '';
        try {
            $aps = dbPDO()->query('SELECT GAP_NOME, GAP_MAC, GAP_IP, GAP_ONLINE, GAP_STATUS_DESDE, GAP_UPTIME, GAP_CLIENTES FROM GWN_AP ORDER BY GAP_ONLINE, GAP_NOME')->fetchAll();
            $coleta = (string) (dbPDO()->query("SELECT PAR_VALOR FROM PARAMETROS WHERE PAR_CHAVE = 'gwn.coleta_em'")->fetchColumn() ?: '');
        } catch (Throwable) {}   // tabelas ainda não criadas
        $dur = static function (?int $s): string {
            if ($s === null || $s < 0) return '—';
            $d = intdiv($s, 86400); $h = intdiv($s % 86400, 3600); $m = intdiv($s % 3600, 60);
            return $d > 0 ? "{$d}d {$h}h" : ($h > 0 ? "{$h}h{$m}m" : "{$m} min");
        };
        $on = count(array_filter($aps, fn ($a) => (int) $a['GAP_ONLINE'] === 1));
        $h = '';
        foreach ($aps as $a) {
            $ok = (int) $a['GAP_ONLINE'] === 1;
            $desde = $a['GAP_STATUS_DESDE'] ? time() - strtotime($a['GAP_STATUS_DESDE']) : null;
            $h .= dwLinha([
                'href'   => '/rede/access-points',
                'num'    => $ok ? '●' : '○',
                'titulo' => $a['GAP_NOME'] ?: $a['GAP_MAC'],
                'badge'  => $ok ? null : 'Offline',
                'badge_cor' => 'red',
                'sub'    => ($ok ? 'Online há ' . dwE($dur($a['GAP_UPTIME'] !== null ? (int) $a['GAP_UPTIME'] : $desde)) : 'Fora há ' . dwE($dur($desde))) . ($a['GAP_IP'] ? ' · ' . dwE($a['GAP_IP']) : ''),
                'valor'  => $ok ? (string) (int) $a['GAP_CLIENTES'] : '—',
                'valor_sub' => 'clientes',
            ]);
        }
        return dwPainel('Access Points <span class="dw-cont' . ($on < count($aps) ? ' alerta' : '') . '">' . $on . '/' . count($aps) . '</span>'
            . ($coleta !== '' ? ' <span class="dw-hora">· ' . date('H:i', strtotime($coleta)) . '</span>' : ''),
            $h ?: dwVazio('Nenhum access point lido ainda. <a class="panel-action" href="/rede/access-points">Configurar →</a>'),
            '/rede/access-points', 'Detalhes');
    },
];
