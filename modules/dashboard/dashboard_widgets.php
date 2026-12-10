<?php
declare(strict_types=1);

// ══════════════════════════════════════════════════════════════════════
//  DOMBAG — Catálogo de widgets do Dashboard + preferências por usuário
//  Usado por modules/dashboard/dashboard.php e modules/parametros/widgets.php
// ══════════════════════════════════════════════════════════════════════

// Preferências salvas em PARAMETROS['dashboard_widgets_v2_<usuário>'] (lista
// ordenada de chaves). O "v2" separa das preferências do dashboard antigo,
// cujos widgets liam tabelas locais que pararam de ser alimentadas.
const DASH_WIDGETS_PREFIXO = 'dashboard_widgets_v2_';

// key => [rótulo, descrição, ícone SVG, página exigida, grupo de menu]
const DASH_WIDGETS = [
    'kpi_producao' => [
        'label' => 'KPIs — Produção',
        'desc'  => 'Bags produzidos (analisados) hoje vs. dia anterior, bags do mês x meta e quem está produzindo agora',
        'icon'  => '<path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/>',
        'pagina' => '/pcp/bi', 'menu' => 'producao',
    ],
    'kpi_saida' => [
        'label' => 'KPIs — Saída',
        'desc'  => 'Pedidos que saíram hoje e no mês (bags e sacaria) e valor dos pedidos finalizados',
        'icon'  => '<rect x="1" y="3" width="15" height="13"/><polygon points="16 8 20 8 23 11 23 16 16 16 16 8"/><circle cx="5.5" cy="18.5" r="2.5"/><circle cx="18.5" cy="18.5" r="2.5"/>',
        'pagina' => '/relatorios/historico-faturamento', 'menu' => 'relatorios',
    ],
    'grafico_14dias' => [
        'label' => 'Produção x Saída — 14 Dias',
        'desc'  => 'Gráfico diário de bags produzidos x bags que saíram',
        'icon'  => '<line x1="18" y1="20" x2="18" y2="10"/><line x1="12" y1="20" x2="12" y2="4"/><line x1="6" y1="20" x2="6" y2="14"/><line x1="2" y1="20" x2="22" y2="20"/>',
        'pagina' => '/pcp/bi', 'menu' => 'producao',
    ],
    'ops_produzindo' => [
        'label' => 'O.Ps em Produção Agora',
        'desc'  => 'O.Ps com apontamento aberto: cliente, pessoas e quanto já foi lido do pedido',
        'icon'  => '<rect x="2" y="3" width="20" height="14" rx="2"/><path d="M8 21h8M12 17v4"/>',
        'pagina' => '/pcp/bi', 'menu' => 'producao',
    ],
    'saidas_hoje' => [
        'label' => 'Saídas de Hoje',
        'desc'  => 'Lista dos pedidos que saíram hoje, com cliente, quantidades e valor',
        'icon'  => '<rect x="3" y="3" width="18" height="18" rx="2"/><path d="M3 9h18M3 15h18M9 3v18"/>',
        'pagina' => '/relatorios/historico-faturamento', 'menu' => 'relatorios',
    ],
    'access_points' => [
        'label' => 'Access Points',
        'desc'  => 'Status de cada access point da fábrica (GWN.Cloud), clientes conectados e há quanto tempo está no ar ou fora',
        'icon'  => '<path d="M5 12.55a11 11 0 0 1 14.08 0"/><path d="M1.42 9a16 16 0 0 1 21.16 0"/><path d="M8.53 16.11a6 6 0 0 1 6.95 0"/><line x1="12" y1="20" x2="12.01" y2="20"/>',
        'pagina' => '/rede/access-points', 'menu' => 'grupo:rede',
    ],
    'trello_geral' => [
        'label' => 'Trello — Visão Geral',
        'desc'  => 'Cards por lista com indicadores de vencidos e prazos de hoje',
        'icon'  => '<rect x="3" y="3" width="7" height="18" rx="2"/><rect x="14" y="3" width="7" height="11" rx="2"/>',
        'pagina' => '/trello', 'menu' => 'trello',
    ],
    'trello_atividade' => [
        'label' => 'Trello — Atividade',
        'desc'  => 'Movimentos recentes de cards entre listas do board',
        'icon'  => '<polyline points="22 12 18 12 15 21 9 3 6 12 2 12"/>',
        'pagina' => '/trello', 'menu' => 'trello',
    ],
];

// Sem preferência salva: os de produção e saída (Trello só se a pessoa ligar)
const DASH_WIDGETS_PADRAO = ['kpi_producao', 'kpi_saida', 'grafico_14dias', 'ops_produzindo', 'saidas_hoje'];

// Admin, permissões do grupo e menus desativados — carregados uma vez
function dashAcesso(int $uid): array
{
    static $cache = [];
    if (isset($cache[$uid])) {
        return $cache[$uid];
    }
    $a = ['admin' => false, 'perms' => [], 'desativados' => []];
    try {
        $pdo = dbPDO();
        $st = $pdo->prepare('SELECT USU_ADMIN, GRU_CODIGO FROM USUARIOS WHERE USU_CODIGO = :c');
        $st->execute([':c' => $uid]);
        if ($u = $st->fetch(PDO::FETCH_ASSOC)) {
            $a['admin'] = !empty($u['USU_ADMIN']);
            if (!$a['admin'] && !empty($u['GRU_CODIGO'])) {
                $sp = $pdo->prepare('SELECT PAC_PAGINA FROM PERMISSAO_ACESSO WHERE PAC_GRU_CODIGO = :g');
                $sp->execute([':g' => (int) $u['GRU_CODIGO']]);
                $a['perms'] = $sp->fetchAll(PDO::FETCH_COLUMN);
            }
        }
        if ($v = $pdo->query("SELECT PAR_VALOR FROM PARAMETROS WHERE PAR_CHAVE = 'sidebar_menus_desativados'")->fetchColumn()) {
            $a['desativados'] = json_decode($v, true) ?? [];
        }
    } catch (Throwable) {}
    return $cache[$uid] = $a;
}

// O usuário pode ver o widget? (menu desativado vale até pra admin)
function dashWidgetPermitido(string $key, int $uid): bool
{
    if (!isset(DASH_WIDGETS[$key])) {
        return false;
    }
    $a = dashAcesso($uid);
    $w = DASH_WIDGETS[$key];
    if (in_array($w['menu'], $a['desativados'], true)) {
        return false;
    }
    return $a['admin'] || in_array($w['pagina'], $a['perms'], true);
}

// Lista ordenada dos widgets ativos do usuário (padrão se nunca personalizou)
function dashWidgetsDoUsuario(int $uid): array
{
    try {
        $st = dbPDO()->prepare('SELECT PAR_VALOR FROM PARAMETROS WHERE PAR_CHAVE = :k');
        $st->execute([':k' => DASH_WIDGETS_PREFIXO . $uid]);
        $v = $st->fetchColumn();
        if ($v !== false) {
            $lista = json_decode((string) $v, true);
            return is_array($lista) ? array_values(array_filter($lista, fn ($k) => isset(DASH_WIDGETS[$k]))) : [];
        }
    } catch (Throwable) {}
    return DASH_WIDGETS_PADRAO;
}

function dashSalvarWidgets(int $uid, array $lista): void
{
    $lista = array_values(array_unique(array_filter($lista, fn ($k) => isset(DASH_WIDGETS[$k]))));
    dbPDO()->prepare('
        INSERT INTO PARAMETROS (PAR_CHAVE, PAR_VALOR) VALUES (:k, :v)
        ON DUPLICATE KEY UPDATE PAR_VALOR = VALUES(PAR_VALOR)
    ')->execute([':k' => DASH_WIDGETS_PREFIXO . $uid, ':v' => json_encode($lista)]);
}

// O usuário pode abrir a página? Usado por avisos que não são widgets (ex.:
// defeitos pendentes). $grupo é o grupo do menu em config/pages.php; os
// Menus Ativos guardam "grupo:<grupo>" e o href da página.
function dashPaginaPermitida(string $pagina, string $grupo, int $uid): bool
{
    $a = dashAcesso($uid);
    if (in_array($pagina, $a['desativados'], true) || in_array('grupo:' . $grupo, $a['desativados'], true)) {
        return false;
    }
    return $a['admin'] || in_array($pagina, $a['perms'], true);
}

// ── Aviso de defeitos pendentes: regra do administrador + escolha do usuário ──
//  Regra (Parâmetros do Sistema, aba Avisos, só admin): PARAMETROS['aviso_defeitos_regra_<uid>']
//    escolhe = o usuário liga/desliga em Widgets (padrão) · sempre · nunca
//  Escolha do usuário (Widgets): PARAMETROS['aviso_defeitos_pref_<uid>'] '1'/'0', padrão desligado (a pessoa liga se quiser).
//  Em qualquer caso, só aparece para quem tem acesso ao Relatório de Defeitos.
const DASH_AVISO_REGRAS = [
    'escolhe' => 'O usuário escolhe',
    'sempre'  => 'Sempre vê',
    'nunca'   => 'Nunca vê',
];

function dashParametro(string $chave): ?string
{
    try {
        $st = dbPDO()->prepare('SELECT PAR_VALOR FROM PARAMETROS WHERE PAR_CHAVE = :k');
        $st->execute([':k' => $chave]);
        $v = $st->fetchColumn();
        return $v === false ? null : (string) $v;
    } catch (Throwable) {
        return null;
    }
}

function dashSalvarParametro(string $chave, string $valor): void
{
    dbPDO()->prepare('
        INSERT INTO PARAMETROS (PAR_CHAVE, PAR_VALOR) VALUES (:k, :v)
        ON DUPLICATE KEY UPDATE PAR_VALOR = VALUES(PAR_VALOR)
    ')->execute([':k' => $chave, ':v' => $valor]);
}

function dashAvisoRegra(int $uid): string
{
    $v = dashParametro('aviso_defeitos_regra_' . $uid);
    return isset(DASH_AVISO_REGRAS[$v]) ? $v : 'escolhe';
}

function dashSalvarAvisoRegra(int $uid, string $regra): void
{
    dashSalvarParametro('aviso_defeitos_regra_' . $uid, isset(DASH_AVISO_REGRAS[$regra]) ? $regra : 'escolhe');
}

function dashAvisoPreferencia(int $uid): bool
{
    return dashParametro('aviso_defeitos_pref_' . $uid) === '1';
}

function dashSalvarAvisoPreferencia(int $uid, bool $ligado): void
{
    dashSalvarParametro('aviso_defeitos_pref_' . $uid, $ligado ? '1' : '0');
}

function dashAvisoDefeitosPermitido(int $uid): bool
{
    return dashPaginaPermitida('/relatorios/defeitos', 'conferencia', $uid);
}

// O aviso aparece no Dashboard deste usuário?
function dashAvisoDefeitosAtivo(int $uid): bool
{
    if (!dashAvisoDefeitosPermitido($uid)) {
        return false;
    }
    $regra = dashAvisoRegra($uid);
    return $regra === 'sempre' || ($regra === 'escolhe' && dashAvisoPreferencia($uid));
}
