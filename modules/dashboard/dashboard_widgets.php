<?php
declare(strict_types=1);

// ══════════════════════════════════════════════════════════════════════
//  DOMBAG — Catálogo de widgets do Dashboard + preferências por usuário
//
//  Cada widget é um arquivo em modules/dashboard/widgets/<chave>.php que
//  devolve um array (ver widgets/LEIA-ME.md). Para criar um widget novo basta
//  criar o arquivo: o Dashboard, a tela Widgets e as permissões o encontram.
//
//  Permissão: o widget declara a página de onde vêm os dados ('pagina').
//  O usuário vê o widget se pode abrir essa página (grupo e "Menus Ativos"
//  vêm de config/pages.php). Página pública (ex.: /compras) vale para todos.
// ══════════════════════════════════════════════════════════════════════

// Preferências em PARAMETROS['dashboard_widgets_v2_<usuário>']: lista ordenada
// de {"k": chave, "t": tamanho}. Listas antigas (só chaves) continuam valendo.
const DASH_WIDGETS_PREFIXO = 'dashboard_widgets_v2_';

// Tamanho = colunas numa grade de 12 (no celular tudo ocupa a largura toda,
// menos o KPI, que fica dois por linha).
const DASH_TAMANHOS = [
    'kpi'   => ['KPI', 3],
    'p'     => ['Pequeno', 4],
    'm'     => ['Médio', 6],
    'g'     => ['Grande', 8],
    'total' => ['Largura total', 12],
];

// Seções da tela Widgets, na ordem
const DASH_SECOES = ['Produção', 'Planejamento', 'Saída', 'Vendas', 'Compras', 'Financeiro', 'CRM', 'Rede', 'Trello'];

// Widgets antigos que viraram vários (preferência salva antes da reformulação)
const DASH_WIDGETS_ALIAS = [
    'kpi_producao' => ['prod_bags_hoje', 'prod_bags_mes', 'prod_agora'],
    'kpi_saida'    => ['saida_hoje', 'saida_mes', 'saida_valor_mes'],
];

/**
 * Catálogo: chave => definição (sem o render, que só o endpoint carrega).
 * Ordenado por 'ordem'.
 */
function dashCatalogo(): array
{
    static $cat = null;
    if ($cat !== null) {
        return $cat;
    }
    $cat = [];
    foreach (glob(__DIR__ . '/widgets/*.php') ?: [] as $arq) {
        $chave = basename($arq, '.php');
        if (!preg_match('/^[a-z0-9_]+$/', $chave)) {
            continue;
        }
        $w = dashCarregarWidget($chave);
        if ($w) {
            unset($w['render']);
            $cat[$chave] = $w;
        }
    }
    uasort($cat, static fn ($a, $b) => $a['ordem'] <=> $b['ordem']);
    return $cat;
}

/** Definição completa (com render) de um widget, ou null. */
function dashCarregarWidget(string $chave): ?array
{
    static $cache = [];
    if (array_key_exists($chave, $cache)) {
        return $cache[$chave];
    }
    $arq = __DIR__ . '/widgets/' . $chave . '.php';
    if (!preg_match('/^[a-z0-9_]+$/', $chave) || !is_file($arq)) {
        return $cache[$chave] = null;
    }
    $w = require $arq;
    if (!is_array($w) || empty($w['label']) || !isset($w['render']) || !is_callable($w['render'])) {
        error_log('[DASHBOARD] Widget inválido: ' . $chave);
        return $cache[$chave] = null;
    }
    $w += [
        'desc'      => '',
        'secao'     => 'Outros',
        'icon'      => '<rect x="3" y="3" width="18" height="18" rx="2"/>',
        'pagina'    => null,     // null = todos os logados
        'admin'     => false,    // true = só administrador, além da página
        'tamanho'   => 'm',
        'tamanhos'  => null,     // null = todos
        'padrao'    => false,
        'ordem'     => 500,
        'erp'       => false,
        'atualizar' => 0,        // segundos; 0 = só ao abrir ou no botão
    ];
    $w['tamanhos'] = $w['tamanhos'] ?: array_keys(DASH_TAMANHOS);
    if (!in_array($w['tamanho'], $w['tamanhos'], true)) {
        $w['tamanho'] = $w['tamanhos'][0];
    }
    $w['chave'] = $chave;
    return $cache[$chave] = $w;
}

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

/** Página de config/pages.php (grupo, publico, admin_only), ou null. */
function dashPaginas(): array
{
    static $mapa = null;
    if ($mapa === null) {
        $paginas = $GLOBALS['DOMBAG_PAGINAS'] ?? null;
        if (!is_array($paginas)) {
            require $_SERVER['DOCUMENT_ROOT'] . '/config/pages.php';
            $paginas = $DOMBAG_PAGINAS ?? [];
        }
        $mapa = array_column($paginas, null, 'href');
    }
    return $mapa;
}

function dashPaginaInfo(string $href): ?array
{
    return dashPaginas()[$href] ?? null;
}

// Nome de cada tela (href => label), para a etiqueta "Ir para ..." dos links do painel
function dashNomesTelas(): array
{
    $nomes = [];
    foreach (dashPaginas() as $href => $p) {
        if (!empty($p['label'])) {
            $nomes[$href] = (string) $p['label'];
        }
    }
    return $nomes;
}

// O usuário pode abrir a página? Menus Ativos guardam "grupo:<grupo>" e o href;
// menu desativado vale até para admin. Página pública vale para todos.
function dashPaginaPermitida(string $pagina, ?string $grupo, int $uid): bool
{
    $a = dashAcesso($uid);
    $info = dashPaginaInfo($pagina);
    $grupo ??= $info['grupo'] ?? null;
    if (in_array($pagina, $a['desativados'], true) || ($grupo && in_array('grupo:' . $grupo, $a['desativados'], true))) {
        return false;
    }
    if (!empty($info['admin_only']) && !$a['admin']) {
        return false;
    }
    return $a['admin'] || !empty($info['publico']) || in_array($pagina, $a['perms'], true);
}

// O usuário pode ver o widget?
function dashWidgetPermitido(string $key, int $uid): bool
{
    $w = dashCatalogo()[$key] ?? null;
    if (!$w) {
        return false;
    }
    if ($w['admin'] && !dashAcesso($uid)['admin']) {
        return false;
    }
    return $w['pagina'] === null || dashPaginaPermitida($w['pagina'], null, $uid);
}

/** Layout padrão de quem nunca personalizou: os marcados 'padrao' que ele pode ver. */
function dashLayoutPadrao(int $uid): array
{
    $lista = [];
    foreach (dashCatalogo() as $k => $w) {
        if ($w['padrao'] && dashWidgetPermitido($k, $uid)) {
            $lista[] = ['k' => $k, 't' => $w['tamanho']];
        }
    }
    return $lista;
}

/** Normaliza uma lista salva: aplica aliases, descarta chaves e tamanhos inválidos. */
function dashNormalizarLayout(array $lista): array
{
    $cat = dashCatalogo();
    $out = [];
    $vistos = [];
    foreach ($lista as $item) {
        $k = is_array($item) ? (string) ($item['k'] ?? '') : (string) $item;
        $t = is_array($item) ? (string) ($item['t'] ?? '') : '';
        foreach (DASH_WIDGETS_ALIAS[$k] ?? [$k] as $chave) {
            if (!isset($cat[$chave]) || isset($vistos[$chave])) {
                continue;
            }
            $vistos[$chave] = true;
            $out[] = ['k' => $chave, 't' => in_array($t, $cat[$chave]['tamanhos'], true) ? $t : $cat[$chave]['tamanho']];
        }
    }
    return $out;
}

/** Layout do usuário: [['k' => chave, 't' => tamanho], ...] na ordem da tela. */
function dashLayoutDoUsuario(int $uid): array
{
    $v = dashParametro(DASH_WIDGETS_PREFIXO . $uid);
    if ($v !== null) {
        $lista = json_decode($v, true);
        return is_array($lista) ? dashNormalizarLayout($lista) : [];
    }
    return dashLayoutPadrao($uid);
}

/** Só as chaves do layout (compatibilidade). */
function dashWidgetsDoUsuario(int $uid): array
{
    return array_column(dashLayoutDoUsuario($uid), 'k');
}

function dashSalvarLayout(int $uid, array $lista): array
{
    $lista = dashNormalizarLayout($lista);
    dashSalvarParametro(DASH_WIDGETS_PREFIXO . $uid, json_encode($lista));
    return $lista;
}

function dashRestaurarPadrao(int $uid): void
{
    dbPDO()->prepare('DELETE FROM PARAMETROS WHERE PAR_CHAVE = :k')->execute([':k' => DASH_WIDGETS_PREFIXO . $uid]);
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
