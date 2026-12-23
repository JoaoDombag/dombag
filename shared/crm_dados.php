<?php
declare(strict_types=1);

// ══════════════════════════════════════════════════════════════════════════════
//  DOMBAG — CRM de Vendas: dados das telas (/crm, /crm/conversas,
//  /crm/sem-contato, /crm/funil, só administrador) e do painel WhatsApp do
//  vendedor no Dashboard de Vendas (/dashboard-vendas). A conexão do WhatsApp fica em
//  shared/crm_whatsapp.php e os eventos da Meta em shared/crm_webhook.php.
//
//  Quem vê o quê: o vendedor vê só o painel do Dashboard de Vendas (últimos
//  contatos, busca e conversas por dia, sem o texto das mensagens); as telas do
//  CRM, com as conversas completas, são do administrador, que escolhe o vendedor (?usu=).
//  Contato ↔ cliente do ERP: pelo telefone (DDD + 8 últimos dígitos, para casar
//  números com e sem o 9 na frente), comparado com celular, telefone e telefone
//  da empresa do cliente e com os telefones dos contatos do cliente no Yzidro.
// ══════════════════════════════════════════════════════════════════════════════

require_once $_SERVER['DOCUMENT_ROOT'] . '/shared/crm_whatsapp.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/shared/whatsapp.php';   // waTelefoneFormatar
require_once $_SERVER['DOCUMENT_ROOT'] . '/shared/representante.php';

const CRM_ETAPAS = [
    'prospeccao' => 'Prospecção',
    'contato'    => 'Contato',
    'orcamento'  => 'Orçamento',
    'negociacao' => 'Negociação',
    'ganho'      => 'Ganho',
    'perdido'    => 'Perdido',
];

// ── Usuário e escopo ──────────────────────────────────────────────────────────
function crmEhAdmin(int $uid): bool
{
    $st = dbPDO()->prepare('SELECT USU_ADMIN FROM USUARIOS WHERE USU_CODIGO = ?');
    $st->execute([$uid]);
    return !empty($st->fetchColumn());
}

// Vendedores que o administrador pode escolher: grupo Representante + quem tem conexão.
function crmVendedores(): array
{
    $sql = "SELECT DISTINCT U.USU_CODIGO, U.USU_NOME
              FROM USUARIOS U
              LEFT JOIN GRUPO_USUARIO G ON G.GRU_CODIGO = U.GRU_CODIGO
              LEFT JOIN CRM_WA_CONEXAO C ON C.USU_CODIGO = U.USU_CODIGO
              LEFT JOIN CRM_OPORTUNIDADE O ON O.USU_CODIGO = U.USU_CODIGO
             WHERE (G.GRU_CHAVE = 'representante' AND COALESCE(U.USU_ATIVO, 1) = 1)
                OR C.WCX_CODIGO IS NOT NULL OR O.OPO_CODIGO IS NOT NULL
             ORDER BY U.USU_NOME";
    return array_map(fn($r) => ['USU_CODIGO' => (int) $r['USU_CODIGO'], 'USU_NOME' => (string) $r['USU_NOME']],
                     array_map(fn($r) => array_change_key_case($r, CASE_UPPER), dbPDO()->query($sql)->fetchAll(PDO::FETCH_ASSOC)));
}

// De quem são os dados da tela: o próprio usuário, ou o escolhido pelo admin.
// ['uid', 'admin', 'nome', 'vendedores' (só para admin)]
function crmAlvo(int $eu): array
{
    $admin = crmEhAdmin($eu);
    $uid   = $eu;
    $vend  = [];
    if ($admin) {
        $vend = crmVendedores();
        $pedido = (int) ($_GET['usu'] ?? $_POST['usu'] ?? 0);
        $ids = array_column($vend, 'USU_CODIGO');
        if ($pedido > 0 && ($pedido === $eu || in_array($pedido, $ids, true))) {
            $uid = $pedido;
        }
    }
    $st = dbPDO()->prepare('SELECT USU_NOME FROM USUARIOS WHERE USU_CODIGO = ?');
    $st->execute([$uid]);
    return ['uid' => $uid, 'admin' => $admin, 'nome' => (string) $st->fetchColumn(), 'vendedores' => $vend];
}

// ── Telefones e vínculo com o ERP ─────────────────────────────────────────────
// Chave de comparação: DDD + 8 últimos dígitos. null se não der para comparar.
function crmTelChave(?string $tel): ?string
{
    $d = preg_replace('/\D+/', '', (string) $tel) ?? '';
    if (strlen($d) >= 12 && str_starts_with($d, '55')) {
        $d = substr($d, 2);
    }
    $d = ltrim($d, '0');
    if (strlen($d) < 10 || strlen($d) > 11) {
        return null;   // sem DDD ou número estranho
    }
    return substr($d, 0, 2) . substr($d, -8);
}

// Telefone → cliente do ERP. Telefones do próprio cliente valem mais que os dos contatos.
function crmMapaTelefonesERP($pg): array
{
    static $cache = null;
    if ($cache !== null) {
        return $cache;
    }
    $mapa = [];
    $add = static function (array $r, array $cols, bool $sobrescreve) use (&$mapa): void {
        foreach ($cols as $c) {
            $k = crmTelChave($r[$c] ?? null);
            if ($k !== null && ($sobrescreve || !isset($mapa[$k]))) {
                $mapa[$k] = [(int) $r['cli_codigo'], (string) $r['nome']];
            }
        }
    };
    $r = @pg_query($pg, "SELECT C.CLI_CODIGO AS cli_codigo, COALESCE(NULLIF(C.CLI_NOME_FANTASIA, ''), C.CLI_NOME) AS nome,
                                T.CON_CELULAR AS con_celular, T.CON_TELEFONE1 AS con_telefone1, T.CON_TELEFONE2 AS con_telefone2
                           FROM CONTATOS T JOIN CLIENTES C ON C.CLI_CODIGO = T.CLI_CODIGO");
    if (!$r) {
        throw new RuntimeException('Não foi possível ler os contatos do ERP: ' . pg_last_error($pg));
    }
    foreach (pg_fetch_all($r) ?: [] as $l) {
        $add($l, ['con_celular', 'con_telefone1', 'con_telefone2'], false);
    }
    $r = @pg_query($pg, "SELECT CLI_CODIGO AS cli_codigo, COALESCE(NULLIF(CLI_NOME_FANTASIA, ''), CLI_NOME) AS nome,
                                CLI_CELULAR AS cli_celular, CLI_TELEFONE AS cli_telefone, CLI_EMP_FONE AS cli_emp_fone
                           FROM CLIENTES");
    if (!$r) {
        throw new RuntimeException('Não foi possível ler os clientes do ERP: ' . pg_last_error($pg));
    }
    foreach (pg_fetch_all($r) ?: [] as $l) {
        $add($l, ['cli_celular', 'cli_telefone', 'cli_emp_fone'], true);
    }
    return $cache = $mapa;
}

// Atualiza o cliente do ERP ligado a cada contato da conexão. Devolve quantos mudaram.
function crmVincularContatos(PDO $pdo, $pg, int $wcx): int
{
    $mapa = crmMapaTelefonesERP($pg);
    $st = $pdo->prepare('SELECT WCT_CODIGO, WCT_WA_ID, WCT_CLI_CODIGO, WCT_CLI_NOME FROM CRM_WA_CONTATO WHERE WCX_CODIGO = ?');
    $st->execute([$wcx]);
    $upd = $pdo->prepare('UPDATE CRM_WA_CONTATO SET WCT_CLI_CODIGO = ?, WCT_CLI_NOME = ? WHERE WCT_CODIGO = ?');
    $n = 0;
    foreach ($st->fetchAll(PDO::FETCH_NUM) as [$id, $wa, $cli, $nome]) {
        $k = crmTelChave($wa);
        [$novoCli, $novoNome] = $k !== null && isset($mapa[$k]) ? $mapa[$k] : [null, ''];
        if ((int) $cli !== (int) $novoCli || (string) $nome !== $novoNome) {
            $upd->execute([$novoCli, mb_substr($novoNome, 0, 150), $id]);
            $n++;
        }
    }
    return $n;
}

// ── Contatos e conversas ──────────────────────────────────────────────────────
function crmNomeContato(array $r): string
{
    foreach (['WCT_NOME', 'WCT_PERFIL', 'WCT_CLI_NOME'] as $c) {
        if ((string) ($r[$c] ?? '') !== '') {
            return (string) $r[$c];
        }
    }
    return '(sem nome)';
}

function crmContatos(int $wcx, string $busca = '', bool $soClientes = false, ?int $limite = 1000): array
{
    $sql = "SELECT C.*, (SELECT COUNT(*) FROM CRM_WA_MENSAGEM M WHERE M.WCT_CODIGO = C.WCT_CODIGO) AS MSGS
              FROM CRM_WA_CONTATO C WHERE C.WCX_CODIGO = ?";
    $par = [$wcx];
    if ($busca !== '') {
        $like = '%' . $busca . '%';
        $dig  = preg_replace('/\D+/', '', $busca);
        $sql .= ' AND (C.WCT_NOME LIKE ? OR C.WCT_PERFIL LIKE ? OR C.WCT_CLI_NOME LIKE ?' . ($dig !== '' ? ' OR C.WCT_WA_ID LIKE ?' : '') . ')';
        array_push($par, $like, $like, $like);
        if ($dig !== '') {
            $par[] = '%' . $dig . '%';
        }
    }
    if ($soClientes) {
        $sql .= ' AND C.WCT_CLI_CODIGO IS NOT NULL';
    }
    $sql .= ' ORDER BY C.WCT_ULT_MSG IS NULL, C.WCT_ULT_MSG DESC, C.WCT_NOME' . ($limite ? ' LIMIT ' . (int) $limite : '');
    $st = dbPDO()->prepare($sql);
    $st->execute($par);
    return array_map(fn($r) => array_change_key_case($r, CASE_UPPER), $st->fetchAll(PDO::FETCH_ASSOC));
}

function crmContato(int $wcx, int $wct): ?array
{
    $st = dbPDO()->prepare('SELECT * FROM CRM_WA_CONTATO WHERE WCX_CODIGO = ? AND WCT_CODIGO = ?');
    $st->execute([$wcx, $wct]);
    $r = $st->fetch(PDO::FETCH_ASSOC);
    return $r ? array_change_key_case($r, CASE_UPPER) : null;
}

// Mensagens de um contato, da mais antiga para a mais nova (as últimas $limite).
function crmMensagens(int $wcx, int $wct, int $limite = 500): array
{
    $st = dbPDO()->prepare('SELECT * FROM (SELECT WMS_CODIGO, WMS_DIRECAO, WMS_TIPO, WMS_TEXTO, WMS_DATA, WMS_ORIGEM, WMS_STATUS
                                             FROM CRM_WA_MENSAGEM WHERE WCX_CODIGO = ? AND WCT_CODIGO = ?
                                            ORDER BY WMS_DATA DESC, WMS_CODIGO DESC LIMIT ' . max(1, $limite) . ') X
                             ORDER BY WMS_DATA, WMS_CODIGO');
    $st->execute([$wcx, $wct]);
    return array_map(fn($r) => array_change_key_case($r, CASE_UPPER), $st->fetchAll(PDO::FETCH_ASSOC));
}

// ── Painel do vendedor (Dashboard de Vendas) ─────────────────────────────────
// O vendedor vê só números e datas: últimos contatos, busca do último contato e
// conversas por dia. O texto das conversas fica só com o administrador (/crm/conversas).

// Telas do CRM: só administrador. O vendedor vai para o painel no Dashboard de Vendas.
function crmSoAdmin(int $eu): bool
{
    if (crmEhAdmin($eu)) {
        return true;
    }
    header('Location: /dashboard-vendas#whatsapp');
    exit;
}

// Conversas por dia no período: contatos diferentes com mensagem no dia, recebidas e enviadas.
// ['dias' => [Y-m-d => ['conversas','recebidas','enviadas']], 'conversas' (contatos no período), 'contatos' (total), 'recebidas', 'enviadas']
function crmResumoPeriodo(int $wcx, string $ini, string $fim): array
{
    $ate = date('Y-m-d', strtotime($fim . ' +1 day'));
    $dias = [];
    for ($d = $ini; $d <= $fim; $d = date('Y-m-d', strtotime($d . ' +1 day'))) {
        $dias[$d] = ['conversas' => 0, 'recebidas' => 0, 'enviadas' => 0];
    }
    $st = dbPDO()->prepare("SELECT DATE(WMS_DATA) AS DIA, COUNT(DISTINCT WCT_CODIGO) AS CONVERSAS,
                                   SUM(WMS_DIRECAO = 'entrada') AS RECEBIDAS, SUM(WMS_DIRECAO = 'saida') AS ENVIADAS
                              FROM CRM_WA_MENSAGEM
                             WHERE WCX_CODIGO = ? AND WMS_DATA >= ? AND WMS_DATA < ?
                             GROUP BY DATE(WMS_DATA)");
    $st->execute([$wcx, $ini, $ate]);
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $r = array_change_key_case($r, CASE_UPPER);
        if (isset($dias[$r['DIA']])) {
            $dias[$r['DIA']] = ['conversas' => (int) $r['CONVERSAS'], 'recebidas' => (int) $r['RECEBIDAS'], 'enviadas' => (int) $r['ENVIADAS']];
        }
    }
    $t = dbPDO()->prepare('SELECT COUNT(DISTINCT WCT_CODIGO) FROM CRM_WA_MENSAGEM WHERE WCX_CODIGO = ? AND WMS_DATA >= ? AND WMS_DATA < ?');
    $t->execute([$wcx, $ini, $ate]);
    $conversas = (int) $t->fetchColumn();
    $t = dbPDO()->prepare('SELECT COUNT(*) FROM CRM_WA_CONTATO WHERE WCX_CODIGO = ?');
    $t->execute([$wcx]);
    return ['dias' => $dias, 'conversas' => $conversas, 'contatos' => (int) $t->fetchColumn(),
            'recebidas' => array_sum(array_column($dias, 'recebidas')), 'enviadas' => array_sum(array_column($dias, 'enviadas'))];
}

// Busca do último contato por nome, cliente ou número. Número com DDD também acha
// o contato salvo com ou sem o 9 (compara DDD + 8 últimos dígitos).
function crmBuscarContato(int $wcx, string $q, int $limite = 20): array
{
    $q = trim($q);
    $dig = preg_replace('/\D+/', '', $q) ?? '';
    if (mb_strlen($q) < 3) {
        return [];
    }
    $cond = ['C.WCT_NOME LIKE ?', 'C.WCT_PERFIL LIKE ?', 'C.WCT_CLI_NOME LIKE ?'];
    $like = '%' . $q . '%';
    $par = [$wcx, $like, $like, $like];
    if (strlen($dig) >= 4) {
        $cond[] = 'C.WCT_WA_ID LIKE ?';
        $par[] = '%' . $dig . '%';
    }
    $chave = crmTelChave($dig);
    if ($chave !== null) {
        $cond[] = '(C.WCT_WA_ID LIKE ? AND RIGHT(C.WCT_WA_ID, 8) = ?)';
        array_push($par, '55' . substr($chave, 0, 2) . '%', substr($chave, -8));
    }
    $st = dbPDO()->prepare('SELECT C.*, (SELECT COUNT(*) FROM CRM_WA_MENSAGEM M WHERE M.WCT_CODIGO = C.WCT_CODIGO) AS MSGS
                              FROM CRM_WA_CONTATO C WHERE C.WCX_CODIGO = ? AND (' . implode(' OR ', $cond) . ')
                             ORDER BY C.WCT_ULT_MSG IS NULL, C.WCT_ULT_MSG DESC, C.WCT_NOME LIMIT ' . max(1, $limite));
    $st->execute($par);
    return array_map(fn($r) => array_change_key_case($r, CASE_UPPER), $st->fetchAll(PDO::FETCH_ASSOC));
}

// Linha de contato para o painel: só nome, telefone, cliente e datas (nunca o texto).
function crmLinhaPainel(array $r): array
{
    $dt = static fn ($v) => $v ? date('d/m/Y H:i', strtotime((string) $v)) : '';
    return ['wct' => (int) $r['WCT_CODIGO'], 'nome' => crmNomeContato($r),
            'tel' => $r['WCT_WA_ID'] ? waTelefoneFormatar((string) $r['WCT_WA_ID']) : '',
            'cli' => $r['WCT_CLI_CODIGO'] ? (int) $r['WCT_CLI_CODIGO'] : null, 'cli_nome' => (string) $r['WCT_CLI_NOME'],
            'ult' => $dt($r['WCT_ULT_MSG']), 'entrada' => $dt($r['WCT_ULT_ENTRADA']), 'saida' => $dt($r['WCT_ULT_SAIDA']),
            'msgs' => (int) ($r['MSGS'] ?? 0)];
}

// Rótulo de mensagens sem texto (mídia etc.).
function crmTipoTexto(string $tipo): string
{
    return match ($tipo) {
        'image' => '📷 Foto', 'video' => '🎥 Vídeo', 'audio' => '🎤 Áudio', 'document' => '📄 Documento',
        'sticker' => 'Figurinha', 'location' => '📍 Localização', 'contacts' => '👤 Contato',
        'reaction' => 'Reação', 'media_placeholder' => '📎 Mídia (arquivo não copiado)',
        'revoke' => 'Mensagem apagada', 'edit' => 'Mensagem editada',
        'unsupported' => 'Mensagem não suportada', default => $tipo !== '' ? $tipo : 'Mensagem',
    };
}

// ── Clientes sem contato ──────────────────────────────────────────────────────
// Clientes que compraram do(s) representante(s) do usuário nos últimos 12 meses,
// com a última mensagem no WhatsApp desse usuário. Filtra quem está há $dias sem
// mensagem (ou nunca teve). Devolve [linhas, aviso].
function crmSemContato($pg, int $uid, int $dias): array
{
    $reps = array_values(array_filter(array_map(fn($r) => (int) $r['re_codigo'], repDoUsuario($pg, $uid))));
    if (!$reps) {
        return [[], 'Este usuário não está ligado a um representante do Yzidro. Escolha o representante no Cadastro de Usuários.'];
    }
    $r = @pg_query_params($pg, "
        SELECT V.CLI_CODIGO AS cli_codigo
              ,COALESCE(NULLIF(C.CLI_NOME_FANTASIA, ''), C.CLI_NOME, '(sem nome)') AS nome
              ,COALESCE(C.CLI_CIDADE, '') AS cidade
              ,COALESCE(NULLIF(C.CLI_CELULAR, ''), NULLIF(C.CLI_TELEFONE, ''), C.CLI_EMP_FONE, '') AS telefone
              ,MAX(V.VEN_DATA) AS ult_compra
              ,COUNT(*) AS pedidos
              ,COALESCE(SUM(V.VEN_TOTAL), 0) AS valor
          FROM VENDAS V
          JOIN CLIENTES C ON C.CLI_CODIGO = V.CLI_CODIGO
         WHERE V.EMP_CODIGO = 1 AND V.VEN_STATUS = 'V' AND V.EST_CODIGO NOT IN (2, 13)
           AND V.VEN_DATA >= CURRENT_DATE - INTERVAL '12 months'
           AND V.RE_CODIGO = ANY($1::int[])
         GROUP BY V.CLI_CODIGO, 2, 3, 4", ['{' . implode(',', $reps) . '}']);
    if (!$r) {
        throw new RuntimeException('Não foi possível consultar os clientes no ERP: ' . pg_last_error($pg));
    }
    $clientes = pg_fetch_all($r) ?: [];

    // Última mensagem por cliente, nas conversas deste usuário
    $ult = [];
    $c = wcxConexao($uid);
    if ($c) {
        crmVincularContatos(dbPDO(), $pg, (int) $c['WCX_CODIGO']);
        $st = dbPDO()->prepare('SELECT WCT_CLI_CODIGO, MAX(WCT_ULT_MSG) FROM CRM_WA_CONTATO
                                 WHERE WCX_CODIGO = ? AND WCT_CLI_CODIGO IS NOT NULL GROUP BY WCT_CLI_CODIGO');
        $st->execute([$c['WCX_CODIGO']]);
        $ult = $st->fetchAll(PDO::FETCH_KEY_PAIR);
    }
    $limite = strtotime(wcxAgora()) - $dias * 86400;
    $out = [];
    foreach ($clientes as $l) {
        $u = $ult[(int) $l['cli_codigo']] ?? null;
        if ($u !== null && strtotime((string) $u) >= $limite) {
            continue;
        }
        $l['ult_msg'] = $u;
        $l['dias'] = $u !== null ? intdiv(strtotime(wcxAgora()) - strtotime((string) $u), 86400) : null;
        $out[] = $l;
    }
    // Quem nunca teve conversa primeiro; depois, o mais antigo; empate pelo valor comprado
    usort($out, fn($a, $b) => [$a['ult_msg'] !== null, $a['ult_msg'] ?? '', -(float) $a['valor']]
                          <=> [$b['ult_msg'] !== null, $b['ult_msg'] ?? '', -(float) $b['valor']]);
    return [$out, $c ? '' : 'O WhatsApp deste usuário ainda não está conectado: todos os clientes aparecem como sem conversa.'];
}

// ── Funil de oportunidades ────────────────────────────────────────────────────
function crmOportunidades(int $uid): array
{
    $st = dbPDO()->prepare('SELECT * FROM CRM_OPORTUNIDADE WHERE USU_CODIGO = ?
                             ORDER BY OPO_ETAPA, OPO_PREVISAO IS NULL, OPO_PREVISAO, OPO_ATUALIZADO_EM DESC');
    $st->execute([$uid]);
    return array_map(fn($r) => array_change_key_case($r, CASE_UPPER), $st->fetchAll(PDO::FETCH_ASSOC));
}

function crmOportunidade(int $id): ?array
{
    $st = dbPDO()->prepare('SELECT * FROM CRM_OPORTUNIDADE WHERE OPO_CODIGO = ?');
    $st->execute([$id]);
    $r = $st->fetch(PDO::FETCH_ASSOC);
    return $r ? array_change_key_case($r, CASE_UPPER) : null;
}

// Pode mexer: o dono ou um administrador.
function crmPodeEditar(?array $o, int $eu, bool $admin): bool
{
    return $o !== null && ($admin || (int) $o['USU_CODIGO'] === $eu);
}

// Validação do formulário (pura, coberta pelos testes). Devolve [dados, erros].
function crmValidarOportunidade(array $in): array
{
    $erros = [];
    $titulo  = trim((string) ($in['titulo'] ?? ''));
    $cliente = trim((string) ($in['cliente'] ?? ''));
    $cli     = (int) ($in['cli_codigo'] ?? 0);
    $etapa   = (string) ($in['etapa'] ?? 'prospeccao');
    $valorTx = str_replace(['R$', ' ', '.'], '', trim((string) ($in['valor'] ?? '0')));
    $valor   = $valorTx === '' ? 0.0 : (is_numeric(str_replace(',', '.', $valorTx)) ? (float) str_replace(',', '.', $valorTx) : -1.0);
    $prev    = trim((string) ($in['previsao'] ?? ''));
    if ($titulo === '') {
        $erros[] = 'Informe o que está sendo negociado.';
    }
    if ($cliente === '' && $cli <= 0) {
        $erros[] = 'Informe o cliente.';
    }
    if (!isset(CRM_ETAPAS[$etapa])) {
        $erros[] = 'Etapa inválida.';
    }
    if ($valor < 0 || $valor > 999999999) {
        $erros[] = 'Valor inválido.';
    }
    if ($prev !== '' && !DateTimeImmutable::createFromFormat('!Y-m-d', $prev)) {
        $erros[] = 'Data de previsão inválida.';
    }
    return [[
        'titulo' => mb_substr($titulo, 0, 150), 'cliente' => mb_substr($cliente, 0, 150), 'cli_codigo' => $cli > 0 ? $cli : null,
        'etapa' => $etapa, 'valor' => round(max(0, $valor), 2), 'previsao' => $prev !== '' ? $prev : null,
        'notas' => mb_substr(trim((string) ($in['notas'] ?? '')), 0, 5000),
        'motivo_perda' => mb_substr(trim((string) ($in['motivo_perda'] ?? '')), 0, 200),
    ], $erros];
}

function crmSalvarOportunidade(int $id, int $dono, array $d): int
{
    $pdo = dbPDO();
    $agora = wcxAgora();
    $fechado = in_array($d['etapa'], ['ganho', 'perdido'], true) ? $agora : null;
    if ($id > 0) {
        $pdo->prepare('UPDATE CRM_OPORTUNIDADE SET CLI_CODIGO = ?, OPO_CLIENTE = ?, OPO_TITULO = ?, OPO_VALOR = ?, OPO_ETAPA = ?,
                              OPO_PREVISAO = ?, OPO_NOTAS = ?, OPO_MOTIVO_PERDA = ?, OPO_ATUALIZADO_EM = ?,
                              OPO_FECHADO_EM = IF(? IS NULL, NULL, COALESCE(OPO_FECHADO_EM, ?))
                        WHERE OPO_CODIGO = ?')
            ->execute([$d['cli_codigo'], $d['cliente'], $d['titulo'], $d['valor'], $d['etapa'], $d['previsao'], $d['notas'],
                       $d['etapa'] === 'perdido' ? $d['motivo_perda'] : '', $agora, $fechado, $fechado, $id]);
        return $id;
    }
    $pdo->prepare('INSERT INTO CRM_OPORTUNIDADE (USU_CODIGO, CLI_CODIGO, OPO_CLIENTE, OPO_TITULO, OPO_VALOR, OPO_ETAPA, OPO_PREVISAO,
                          OPO_NOTAS, OPO_MOTIVO_PERDA, OPO_CRIADO_EM, OPO_ATUALIZADO_EM, OPO_FECHADO_EM)
                   VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
        ->execute([$dono, $d['cli_codigo'], $d['cliente'], $d['titulo'], $d['valor'], $d['etapa'], $d['previsao'], $d['notas'],
                   $d['etapa'] === 'perdido' ? $d['motivo_perda'] : '', $agora, $agora, $fechado]);
    return (int) $pdo->lastInsertId();
}

function crmMoverOportunidade(int $id, string $etapa): void
{
    $agora = wcxAgora();
    $fechado = in_array($etapa, ['ganho', 'perdido'], true) ? $agora : null;
    dbPDO()->prepare('UPDATE CRM_OPORTUNIDADE SET OPO_ETAPA = ?, OPO_ATUALIZADO_EM = ?,
                             OPO_FECHADO_EM = IF(? IS NULL, NULL, COALESCE(OPO_FECHADO_EM, ?))
                       WHERE OPO_CODIGO = ?')->execute([$etapa, $agora, $fechado, $fechado, $id]);
}

function crmExcluirOportunidade(int $id): void
{
    dbPDO()->prepare('DELETE FROM CRM_OPORTUNIDADE WHERE OPO_CODIGO = ?')->execute([$id]);
}

// Busca de clientes do ERP para o formulário (nome, fantasia ou código).
function crmBuscarClientes($pg, string $q): array
{
    $q = trim($q);
    if (mb_strlen($q) < 2) {
        return [];
    }
    $r = @pg_query_params($pg, "SELECT CLI_CODIGO AS cli_codigo, COALESCE(NULLIF(CLI_NOME_FANTASIA, ''), CLI_NOME) AS nome,
                                       COALESCE(CLI_CIDADE, '') AS cidade
                                  FROM CLIENTES
                                 WHERE CLI_NOME ILIKE $1 OR CLI_NOME_FANTASIA ILIKE $1 OR CLI_CODIGO::text = $2
                                 ORDER BY 2 LIMIT 20", ['%' . $q . '%', $q]);
    return $r ? (pg_fetch_all($r) ?: []) : [];
}

// Célula de CSV sem virar fórmula no Excel (nome de contato vem de fora).
function crmCsv(array $linha): array
{
    return array_map(static fn($v) => is_string($v) && $v !== '' && strpbrk($v[0], '=+-@') !== false ? "'" . $v : $v, $linha);
}

// ── Navegação comum das telas do CRM ──────────────────────────────────────────
function crmAbas(string $atual, array $alvo): string
{
    $q = $alvo['admin'] && $alvo['uid'] ? '?usu=' . $alvo['uid'] : '';
    $abas = ['/crm' => 'Meus contatos', '/crm/conversas' => 'Conversas', '/crm/sem-contato' => 'Clientes sem contato',
             '/crm/funil' => 'Funil'];
    if ($alvo['admin']) {
        $abas['/crm/conectar'] = 'Números (admin)';   // o vendedor conecta o próprio número em /crm
        $abas['/crm/importar'] = 'Importação';        // dados dos Indicadores Comerciais
    }
    $h = '<nav class="crm-abas">';
    foreach ($abas as $href => $rot) {
        $h .= '<a href="' . $href . $q . '"' . ($href === $atual ? ' class="ativa"' : '') . '>' . htmlspecialchars($rot) . '</a>';
    }
    if ($alvo['admin'] && $alvo['vendedores']) {
        $h .= '<form method="get" class="crm-vend"><label for="crm-usu">Vendedor</label><select id="crm-usu" name="usu" onchange="this.form.submit()">';
        $temEu = false;
        foreach ($alvo['vendedores'] as $v) {
            $temEu = $temEu || $v['USU_CODIGO'] === usuCodigo();
            $h .= '<option value="' . $v['USU_CODIGO'] . '"' . ($v['USU_CODIGO'] === $alvo['uid'] ? ' selected' : '') . '>' . htmlspecialchars($v['USU_NOME']) . '</option>';
        }
        if (!$temEu) {
            $h .= '<option value="' . usuCodigo() . '"' . (usuCodigo() === $alvo['uid'] ? ' selected' : '') . '>Eu (teste)</option>';
        }
        $h .= '</select></form>';
    }
    return $h . '</nav>';
}

// CSS comum das telas do CRM.
function crmCss(): string
{
    return '<style>
  .content { overflow-y: auto; overflow-x: hidden; }
  .content > * { flex-shrink: 0; }
  .crm-abas { display: flex; flex-wrap: wrap; gap: 6px; align-items: center; margin-bottom: 14px; }
  .crm-abas a { padding: 8px 14px; border-radius: 8px; font-size: 13px; font-weight: 600; color: var(--text-muted); text-decoration: none; border: 1px solid var(--border); }
  .crm-abas a:hover { color: var(--text); }
  .crm-abas a.ativa { background: var(--accent, #1877f2); border-color: transparent; color: #fff; }
  .crm-vend { margin-left: auto; display: flex; gap: 8px; align-items: center; font-size: 12.5px; color: var(--text-muted); }
  .crm-vend select { min-height: 36px; }
  .crm-filtros { display: flex; flex-wrap: wrap; gap: 10px; align-items: flex-end; padding: 14px 18px; }
  .crm-filtros .field { min-width: 200px; }
  .crm-muted { color: var(--text-muted); font-size: 12px; }
  .crm-aviso { font-size: 12.5px; border-radius: 8px; padding: 10px 14px; margin-bottom: 14px; }
  .crm-tag { font-size: 10.5px; font-weight: 700; padding: 2px 8px; border-radius: 20px; white-space: nowrap; }
  .crm-tag.cli { background: rgba(0,201,167,.12); color: var(--teal); }
  .crm-tag.fora { background: rgba(239,68,68,.12); color: var(--red); }
  @media (max-width: 700px) { .crm-vend { margin-left: 0; width: 100%; } }
</style>';
}
