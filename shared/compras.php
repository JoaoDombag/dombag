<?php
declare(strict_types=1);

// ══════════════════════════════════════════════════════════════════════════════
//  DOMBAG — Módulo Compras (regras e acesso a dados)
//
//  Fluxo da requisição:
//    requisitada → cotacao → aprovacao → aprovada → recebida
//    (cancelada e reprovada encerram; "devolver" volta da aprovação à cotação)
//
//  Papéis:
//    solicitante  quem abriu a requisição (qualquer usuário logado)
//    comprador    administrador ou grupo com permissão em /compras/cotacoes
//    aprovador    administrador ou usuário escolhido em WhatsApp → Parâmetros do
//                 WhatsApp →
//                 Aprovação de Compras (recebe a mensagem e aprova pelo link)
//
//  O Yzidro é só leitura: o comprador lança a nota lá (Compras → entrada) e
//  depois vincula a entrada (COMPRA.CMP_CODIGO) à requisição aqui.
// ══════════════════════════════════════════════════════════════════════════════

const CMP_STATUS = [
    'requisitada' => ['Aguardando comprador', 'info'],
    'cotacao'     => ['Em cotação', 'warn'],
    'aprovacao'   => ['Aguardando aprovação', 'warn'],
    'aprovada'    => ['Aprovada · aguardando nota', 'ok'],
    'recebida'    => ['Entrada vinculada', 'ok'],
    'reprovada'   => ['Reprovada', 'danger'],
    'cancelada'   => ['Cancelada', 'danger'],
];
const CMP_PRIORIDADES = ['normal' => 'Normal', 'urgente' => 'Urgente'];
const CMP_PERMISSAO_COMPRADOR = '/compras/cotacoes';
const CMP_ANEXO_EXT = ['pdf', 'png', 'jpg', 'jpeg', 'webp', 'xls', 'xlsx', 'doc', 'docx'];
const CMP_ANEXO_MAX = 10 * 1024 * 1024;
// Entradas sugeridas: notas lançadas a partir de N dias antes da aprovação
const CMP_JANELA_ENTRADA = 15;

// ── Regras puras (testadas em tests/compras/compras_test.php) ─────────────────

/** Número digitado em pt-BR ("1.234,56", "1234.5", "10") → float. */
function cmpNumero($v): float
{
    $s = trim((string) $v);
    if ($s === '') return 0.0;
    $s = preg_replace('/[^\d,.\-]/', '', $s) ?? '';
    if (str_contains($s, ',')) {
        $s = str_replace('.', '', $s);
        $s = str_replace(',', '.', $s);
    } elseif (substr_count($s, '.') > 1 || preg_match('/^-?[1-9]\d{0,2}\.\d{3}$/', $s)) {
        // "1.234.567" e "1.000" são milhar em pt-BR; "12.5" e "0.250" são decimais
        $s = str_replace('.', '', $s);
    }
    return is_numeric($s) ? (float) $s : 0.0;
}

function cmpSoDigitos(?string $s): string
{
    return preg_replace('/\D+/', '', (string) $s) ?? '';
}

/** Papéis de quem está vendo esta requisição. */
function cmpPapel(array $req, int $eu, bool $comprador, bool $admin, bool $aprovador = false): array
{
    return [
        'solicitante' => (int) $req['REQ_USU_CODIGO'] === $eu,
        'comprador'   => $comprador || $admin,
        'admin'       => $admin,
        'aprovador'   => $aprovador || $admin,
    ];
}

/** Pode abrir a requisição? Solicitante, comprador, aprovador e administrador. */
function cmpPodeVer(array $papel): bool
{
    return $papel['solicitante'] || $papel['comprador'] || $papel['admin'] || !empty($papel['aprovador']);
}

/**
 * Vê preços (orçamentos, anexos, total e itens da nota)? Só comprador e
 * administrador. A requisição é feita por usuários comuns, que acompanham a
 * etapa, o fornecedor escolhido e a nota, sem valores.
 */
function cmpVeValores(array $papel): bool
{
    return $papel['comprador'] || $papel['admin'] || !empty($papel['aprovador']);
}

/** Detalhe do histórico que quem não vê valores pode ler ('' = esconder). */
function cmpDetalheVisivel(string $acao, string $detalhe, bool $veValores): string
{
    if ($veValores) return $detalhe;
    return in_array($acao, ['Requisição cancelada', 'Compra reprovada'], true) ? $detalhe : '';
}

/**
 * Ações liberadas para o papel no status atual.
 * editar · cancelar · orcamento · enviar · aprovar · devolver · reprovar · vincular
 */
function cmpAcoes(string $status, array $papel): array
{
    $a = [];
    $comp = $papel['comprador'];
    if ($status === 'requisitada' && ($papel['solicitante'] || $comp)) {
        $a[] = 'editar';
    }
    if (($status === 'requisitada' && $papel['solicitante'])
        || ($comp && in_array($status, ['requisitada', 'cotacao', 'aprovacao', 'aprovada'], true))) {
        $a[] = 'cancelar';
    }
    if ($comp && in_array($status, ['requisitada', 'cotacao'], true)) {
        $a[] = 'orcamento';
    }
    if ($comp && $status === 'cotacao') {
        $a[] = 'enviar';
    }
    if (!empty($papel['aprovador']) && $status === 'aprovacao') {
        array_push($a, 'aprovar', 'devolver', 'reprovar');
    }
    if ($comp && in_array($status, ['aprovada', 'recebida'], true)) {
        $a[] = 'vincular';
    }
    return $a;
}

/** Itens da requisição a partir dos campos item_*[] do formulário. */
function cmpLerItens(array $post): array
{
    $itens = [];
    $desc  = (array) ($post['item_desc'] ?? []);
    foreach ($desc as $i => $d) {
        $d = trim((string) $d);
        $qtd = cmpNumero($post['item_qtd'][$i] ?? '');
        if ($d === '' && $qtd <= 0) continue;
        $itens[] = [
            'descricao' => mb_substr($d, 0, 200),
            'qtd'       => round($qtd, 3),
            'unidade'   => mb_strtoupper(mb_substr(trim((string) ($post['item_un'][$i] ?? '')), 0, 10)),
            'pro'       => max(0, (int) ($post['item_pro'][$i] ?? 0)),
            'obs'       => mb_substr(trim((string) ($post['item_obs'][$i] ?? '')), 0, 300),
        ];
    }
    return $itens;
}

/** Valida a requisição. Retorna [dados, erros]. */
function cmpValidarRequisicao(array $post, string $hoje): array
{
    $erros = [];
    $itens = cmpLerItens($post);
    if (!$itens) {
        $erros[] = 'Informe pelo menos um item.';
    }
    foreach ($itens as $n => $it) {
        if ($it['descricao'] === '') $erros[] = 'O item ' . ($n + 1) . ' está sem descrição.';
        if ($it['qtd'] <= 0) $erros[] = 'O item ' . ($n + 1) . ' está sem quantidade.';
    }
    $just = trim((string) ($post['justificativa'] ?? ''));
    if ($just === '') {
        $erros[] = 'Explique para que é a compra.';
    }
    $nec = trim((string) ($post['necessidade'] ?? ''));
    if ($nec !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $nec)) {
        $erros[] = 'Data de necessidade inválida.';
        $nec = '';
    } elseif ($nec !== '' && $nec < $hoje) {
        $erros[] = 'A data de necessidade já passou.';
    }
    $prio = (string) ($post['prioridade'] ?? 'normal');
    return [[
        'setor'         => mb_substr(trim((string) ($post['setor'] ?? '')), 0, 100),
        'necessidade'   => $nec !== '' ? $nec : null,
        'prioridade'    => isset(CMP_PRIORIDADES[$prio]) ? $prio : 'normal',
        'justificativa' => mb_substr($just, 0, 5000),
        'itens'         => $itens,
    ], array_values(array_unique($erros))];
}

/** Link http(s) válido ou '' (vazio). null = inválido. */
function cmpLink(string $v): ?string
{
    $v = trim($v);
    if ($v === '') return '';
    if (!preg_match('#^https?://#i', $v)) $v = 'https://' . $v;
    if (mb_strlen($v) > 500 || !filter_var($v, FILTER_VALIDATE_URL) || !preg_match('#^https?://[^/\s]+\.[^/\s]+#i', $v)) return null;
    return $v;
}

/**
 * Valida um orçamento. Retorna [dados, erros].
 * $itensReq = itens da requisição (RQI_CODIGO, RQI_QTD) para o preço por item:
 * com "por_item", o valor dos itens é a soma de preço unitário × quantidade
 * (item em branco = o fornecedor não cotou).
 */
function cmpValidarOrcamento(array $post, array $itensReq = []): array
{
    $erros = [];
    $forn  = mb_substr(trim((string) ($post['fornecedor'] ?? '')), 0, 150);
    if ($forn === '') $erros[] = 'Informe o fornecedor.';
    $porItem = !empty($post['por_item']);
    $precos  = [];
    if ($porItem) {
        $valor = 0.0;
        foreach ($itensReq as $it) {
            $rqi = (int) $it['RQI_CODIGO'];
            $bruto = trim((string) ($post['item_preco'][$rqi] ?? ''));
            if ($bruto === '') continue;
            $unit = round(cmpNumero($bruto), 4);
            if ($unit <= 0) continue;
            $total = round($unit * (float) $it['RQI_QTD'], 2);
            $precos[$rqi] = ['unit' => $unit, 'total' => $total];
            $valor += $total;
        }
        $valor = round($valor, 2);
        if (!$precos) $erros[] = 'Informe o preço de pelo menos um item.';
    } else {
        $valor = round(cmpNumero($post['valor'] ?? ''), 2);
        if ($valor <= 0) $erros[] = 'Informe o valor dos itens.';
    }
    $link = cmpLink((string) ($post['link'] ?? ''));
    if ($link === null) {
        $erros[] = 'O link não parece um endereço de site (ex.: https://loja.com.br/produto).';
        $link = '';
    }
    $frete = round(max(0, cmpNumero($post['frete'] ?? '')), 2);
    $prazo = trim((string) ($post['prazo'] ?? ''));
    if ($prazo !== '' && (!ctype_digit($prazo) || (int) $prazo > 365)) {
        $erros[] = 'Prazo de entrega em dias (0 a 365).';
    }
    $val = trim((string) ($post['validade'] ?? ''));
    if ($val !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $val)) {
        $erros[] = 'Validade inválida.';
        $val = '';
    }
    $cnpj = cmpSoDigitos($post['cnpj'] ?? '');
    if ($cnpj !== '' && !in_array(strlen($cnpj), [11, 14], true)) {
        $erros[] = 'CNPJ/CPF do fornecedor incompleto.';
    }
    return [[
        'for_codigo' => max(0, (int) ($post['for_codigo'] ?? 0)),
        'fornecedor' => $forn,
        'cnpj'       => $cnpj,
        'valor'      => $valor,
        'frete'      => $frete,
        'prazo'      => $prazo === '' ? null : (int) $prazo,
        'pagamento'  => mb_substr(trim((string) ($post['pagamento'] ?? '')), 0, 100),
        'validade'   => $val !== '' ? $val : null,
        'obs'        => mb_substr(trim((string) ($post['obs'] ?? '')), 0, 5000),
        'recomendado' => !empty($post['recomendado']),
        'link'       => $link,
        'por_item'   => $porItem,
        'itens'      => $precos,
    ], $erros];
}

/** Pode mandar para aprovação? null = pode; senão o motivo. */
function cmpMotivoNaoEnviar(array $orcamentos): ?string
{
    if (!$orcamentos) {
        return 'Cadastre pelo menos um orçamento antes de enviar para aprovação.';
    }
    $rec = array_filter($orcamentos, static fn ($o) => !empty($o['ORC_RECOMENDADO']));
    if (count($rec) !== 1) {
        return 'Marque qual orçamento você recomenda (um só).';
    }
    return null;
}

/**
 * Comparativo item a item. $precos = [ORC_CODIGO => [RQI_CODIGO => ['unit','total']]].
 * Cada linha: item, preço por orçamento (null = não cotou) e os orçamentos
 * com o menor preço unitário daquele item.
 */
function cmpComparativo(array $itens, array $orcamentos, array $precos): array
{
    $linhas = [];
    foreach ($itens as $it) {
        $rqi = (int) $it['RQI_CODIGO'];
        $por = [];
        foreach ($orcamentos as $o) {
            $oc = (int) $o['ORC_CODIGO'];
            $por[$oc] = empty($o['ORC_POR_ITEM']) ? null : ($precos[$oc][$rqi] ?? null);
        }
        $cotados = array_filter($por);
        $menor = $cotados ? min(array_column($cotados, 'unit')) : null;
        $linhas[] = [
            'item'   => $it,
            'precos' => $por,
            'menor'  => $menor === null ? [] : array_keys(array_filter($cotados, static fn ($p) => abs($p['unit'] - $menor) < 0.00005)),
        ];
    }
    return $linhas;
}

/** Orçamento cobre todos os itens? (só total conta como completo) */
function cmpOrcamentoCompleto(array $o, int $nItens, array $precos): bool
{
    return empty($o['ORC_POR_ITEM']) || count($precos[(int) $o['ORC_CODIGO']] ?? []) >= $nItens;
}

/** Total do orçamento (itens + frete). */
function cmpTotalOrcamento(array $o): float
{
    return round((float) $o['ORC_VALOR'] + (float) $o['ORC_FRETE'], 2);
}

/**
 * Ordena entradas candidatas: primeiro as do fornecedor aprovado (código ou
 * CNPJ), depois pela diferença de valor para o orçamento aprovado.
 * Cada entrada: ['cmp_codigo','for_codigo','for_cnpj','total', ...].
 */
function cmpOrdenarEntradas(array $entradas, ?array $orc): array
{
    $esperado = $orc ? cmpTotalOrcamento($orc) : 0.0;
    $forCod   = $orc ? (int) $orc['FOR_CODIGO'] : 0;
    $cnpj     = $orc ? cmpSoDigitos($orc['ORC_CNPJ']) : '';
    foreach ($entradas as &$e) {
        $mesmo = ($forCod > 0 && (int) $e['for_codigo'] === $forCod)
              || ($cnpj !== '' && cmpSoDigitos($e['for_cnpj'] ?? '') === $cnpj);
        $e['mesmo_fornecedor'] = $mesmo;
        $e['diferenca'] = $esperado > 0 ? round((float) $e['total'] - $esperado, 2) : null;
    }
    unset($e);
    usort($entradas, static function ($a, $b) {
        if ($a['mesmo_fornecedor'] !== $b['mesmo_fornecedor']) return $a['mesmo_fornecedor'] ? -1 : 1;
        $da = $a['diferenca'] === null ? PHP_FLOAT_MAX : abs($a['diferenca']);
        $db = $b['diferenca'] === null ? PHP_FLOAT_MAX : abs($b['diferenca']);
        return $da <=> $db ?: ((int) $b['cmp_codigo'] <=> (int) $a['cmp_codigo']);
    });
    return $entradas;
}

/** Nome seguro para gravar o anexo; null se a extensão não for aceita. */
function cmpNomeAnexo(string $original, int $req): ?string
{
    $ext = strtolower(pathinfo($original, PATHINFO_EXTENSION));
    if (!in_array($ext, CMP_ANEXO_EXT, true)) return null;
    return 'req' . $req . '_' . bin2hex(random_bytes(8)) . '.' . $ext;
}

/**
 * Texto da mensagem de aprovação (vai como o {{1}} do modelo alerta_sistema,
 * então numa linha só e sem quebra).
 */
function cmpTextoAprovacao(array $req, ?array $orcRec, int $nOrc, string $comprador, string $link): string
{
    $itens = $req['ITENS'] ?? [];
    $oque  = $itens ? (string) $itens[0]['RQI_DESCRICAO'] . (count($itens) > 1 ? ' e mais ' . (count($itens) - 1) . ' item(ns)' : '') : 'itens';
    $t = 'a compra nº ' . (int) $req['REQ_CODIGO'] . ' (' . $oque . ', pedida por ' . trim((string) ($req['SOLICITANTE'] ?? '')) . ')'
       . ' aguarda a sua aprovação';
    if ($orcRec) {
        $t .= '. ' . ($comprador !== '' ? $comprador : 'O comprador') . ' recomenda ' . $orcRec['ORC_FORNECEDOR'] . ' por ' . cmpMoeda(cmpTotalOrcamento($orcRec))
            . ($nOrc > 1 ? ', entre ' . $nOrc . ' orçamentos' : '');
    }
    if (($req['REQ_PRIORIDADE'] ?? '') === 'urgente') {
        $t .= '. URGENTE';
    }
    $t .= '. Para aprovar, acesse ' . $link;
    return trim(preg_replace('/\s+/u', ' ', $t) ?? $t);
}

// Modelo próprio da mensagem de aprovação, com o resumo em várias linhas.
// A Meta não aceita quebra de linha dentro de variável: o layout fica no corpo
// fixo do modelo e cada dado entra numa variável de uma linha só.
const CMP_MODELO_APROVACAO = [
    'name'       => 'aprovacao_compra',
    'language'   => 'pt_BR',
    'category'   => 'UTILITY',
    'components' => [
        [
            'type'    => 'BODY',
            'text'    => "🛒 *Compra aguardando a sua aprovação*\n\n"
                       . "📋 *Requisição nº {{1}}*\n"
                       . "📦 Itens: {{2}}\n"
                       . "👤 Pedida por: {{3}}\n"
                       . "⚡ Prioridade: {{4}}\n\n"
                       . "🏷️ Fornecedor recomendado: *{{5}}*\n"
                       . "💰 Valor total: *{{6}}*\n"
                       . "📊 Orçamentos recebidos: {{7}}\n\n"
                       . "👉 Para ver os orçamentos e aprovar, acesse:\n{{8}}\n\n"
                       . "Mensagem automática do sistema.",
            'example' => ['body_text' => [[
                '12', 'Agulha DBx1 nº 22 (1.000 UN), Linha 20/6 (10 CX)', 'Maria Souza', 'Normal',
                'Casa das Agulhas', 'R$ 890,00', '2', 'https://sistema.dombag.com.br/compras/requisicao?id=12',
            ]]],
        ],
        ['type' => 'FOOTER', 'text' => 'Dom Bag Embalagens Industriais'],
    ],
];

/** Uma linha limpa para variável de modelo (sem quebra, tab nem espaços seguidos). */
function cmpLinha(string $s, int $max = 200): string
{
    $s = trim(preg_replace('/\s+/u', ' ', $s) ?? $s);
    return mb_strlen($s) > $max ? rtrim(mb_substr($s, 0, $max - 1)) . '…' : $s;
}

/**
 * Valores das 8 variáveis do modelo CMP_MODELO_APROVACAO, na ordem.
 * Itens: até 3 com a quantidade; o resto vira "e mais N".
 */
function cmpParamsAprovacao(array $req, ?array $orcRec, int $nOrc, string $link): array
{
    $itens = $req['ITENS'] ?? [];
    $partes = [];
    foreach (array_slice($itens, 0, 3) as $it) {
        $q = isset($it['RQI_QTD']) ? (str_contains(cmpQtd($it['RQI_QTD']), ',') ? rtrim(rtrim(cmpQtd($it['RQI_QTD']), '0'), ',') : cmpQtd($it['RQI_QTD'])) . (trim((string) ($it['RQI_UNIDADE'] ?? '')) !== '' ? ' ' . trim((string) $it['RQI_UNIDADE']) : '') : '';
        $partes[] = trim((string) $it['RQI_DESCRICAO']) . ($q !== '' ? " ({$q})" : '');
    }
    $oque = $partes ? implode(', ', $partes) . (count($itens) > 3 ? ' e mais ' . (count($itens) - 3) : '') : '—';
    $prio = CMP_PRIORIDADES[$req['REQ_PRIORIDADE'] ?? 'normal'] ?? 'Normal';
    return [
        (string) (int) $req['REQ_CODIGO'],
        cmpLinha($oque, 300),
        cmpLinha((string) ($req['SOLICITANTE'] ?? '') ?: '—', 80),
        $prio === 'Urgente' ? '🔴 URGENTE' : $prio,
        cmpLinha($orcRec ? (string) $orcRec['ORC_FORNECEDOR'] : '—', 100),
        $orcRec ? cmpMoeda(cmpTotalOrcamento($orcRec)) : '—',
        (string) max(0, $nOrc),
        $link,
    ];
}

/** O mesmo layout do modelo, em texto livre (usado quando a Meta aceita texto livre). */
function cmpTextoAprovacaoLivre(array $params): string
{
    $corpo = CMP_MODELO_APROVACAO['components'][0]['text'];
    foreach ($params as $i => $v) {
        $corpo = str_replace('{{' . ($i + 1) . '}}', $v, $corpo);
    }
    return $corpo . "\n_" . CMP_MODELO_APROVACAO['components'][1]['text'] . '_';
}

/** Endereço do site (https em produção), para montar o link da mensagem. */
function cmpBaseUrl(): string
{
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
    $host  = preg_replace('/[^A-Za-z0-9.\-:]/', '', (string) ($_SERVER['HTTP_HOST'] ?? 'localhost')) ?: 'localhost';
    return ($https ? 'https' : 'http') . '://' . $host;
}

// ── Aprovadores e aviso por WhatsApp (PARAMETROS compras.aprov.*) ─────────────

function cmpParam(string $chave, string $padrao = ''): string
{
    try {
        $st = dbPDO()->prepare('SELECT PAR_VALOR FROM PARAMETROS WHERE PAR_CHAVE = ?');
        $st->execute(['compras.aprov.' . $chave]);
        $v = $st->fetchColumn();
        return $v === false || $v === null ? $padrao : (string) $v;
    } catch (Throwable) {
        return $padrao;
    }
}

function cmpSalvarParam(string $chave, string $valor): void
{
    dbPDO()->prepare('INSERT INTO PARAMETROS (PAR_CHAVE, PAR_VALOR) VALUES (?, ?) ON DUPLICATE KEY UPDATE PAR_VALOR = VALUES(PAR_VALOR)')
        ->execute(['compras.aprov.' . $chave, $valor]);
}

/** ['ativo' => aviso ligado, 'usuarios' => [USU_CODIGO, ...] que aprovam]. */
function cmpAprovConfig(): array
{
    return [
        'ativo'    => cmpParam('ativo', '0') === '1',
        'usuarios' => array_values(array_filter(array_map('intval', explode(',', cmpParam('usuarios'))))),
    ];
}

/**
 * Valida e grava a seção Aprovação de Compras (Parâmetros → WhatsApp).
 * $telefones = [USU_CODIGO => telefone] dos usuários ativos. Devolve os erros.
 */
function cmpSalvarAprovConfig(bool $ativo, array $usuarios, array $telefones): array
{
    $escolhidos = [];
    foreach ($usuarios as $u) {
        $u = (int) $u;
        if (array_key_exists($u, $telefones)) $escolhidos[$u] = $u;
    }
    $semTel = array_filter($escolhidos, static fn ($u) => trim((string) $telefones[$u]) === '');
    if ($ativo && !$escolhidos) {
        return ['Para avisar a aprovação de compras, escolha ao menos um usuário.'];
    }
    if ($ativo && $semTel) {
        return ['Na Aprovação de Compras, todo usuário escolhido precisa de telefone no cadastro para receber a mensagem.'];
    }
    cmpSalvarParam('ativo', $ativo ? '1' : '0');
    cmpSalvarParam('usuarios', implode(',', $escolhidos));
    return [];
}

/** Pode aprovar compras? Administrador ou escolhido em Parâmetros. */
function cmpEhAprovador(int $uid): bool
{
    return cmpEhAdmin($uid) || in_array($uid, cmpAprovConfig()['usuarios'], true);
}

/**
 * Manda a mensagem de aprovação para os aprovadores escolhidos.
 * Devolve [resumo para o histórico e para a tela, deu certo para alguém].
 */
function cmpAvisarAprovadores(array $req): array
{
    $cfg = cmpAprovConfig();
    if (!$cfg['ativo']) {
        return ['Aviso por WhatsApp desligado (WhatsApp → Parâmetros do WhatsApp → Aprovação de Compras).', false];
    }
    if (!$cfg['usuarios']) {
        return ['Nenhum aprovador escolhido em WhatsApp → Parâmetros do WhatsApp para receber a mensagem.', false];
    }
    require_once __DIR__ . '/whatsapp.php';
    $orcRec = null;
    foreach ($req['ORCAMENTOS'] as $o) {
        if (!empty($o['ORC_RECOMENDADO'])) $orcRec = $o;
    }
    $link   = cmpBaseUrl() . '/compras/requisicao?id=' . (int) $req['REQ_CODIGO'];
    $texto  = cmpTextoAprovacao($req, $orcRec, count($req['ORCAMENTOS']), (string) ($req['COMPRADOR_NOME'] ?? ''), $link);
    $params = cmpParamsAprovacao($req, $orcRec, count($req['ORCAMENTOS']), $link);
    $livre  = cmpTextoAprovacaoLivre($params);
    $simples = false;
    $in = implode(',', array_fill(0, count($cfg['usuarios']), '?'));
    $st = dbPDO()->prepare("SELECT USU_CODIGO, USU_NOME, COALESCE(USU_TELEFONE, '') AS TEL FROM USUARIOS WHERE USU_CODIGO IN ($in)");
    $st->execute($cfg['usuarios']);
    $ok = [];
    $falhas = [];
    foreach ($st->fetchAll() as $u) {
        if (trim((string) $u['TEL']) === '') {
            $falhas[] = $u['USU_NOME'] . ': sem telefone no cadastro';
            continue;
        }
        // 1º o modelo próprio (várias linhas); se ainda não existe ou não foi
        // aprovado na Meta, o alerta_sistema de uma linha e, por fim, texto livre.
        [$erro, $cod] = waEnviarModelo((string) $u['TEL'], CMP_MODELO_APROVACAO['name'], CMP_MODELO_APROVACAO['language'], $params);
        if ($erro !== '' && in_array($cod, WA_ERROS_MODELO, true)) {
            $simples = true;
            $erro = waEnviarAviso((string) $u['TEL'], $texto, WA_MODELO_ALERTA['name'], WA_MODELO_ALERTA['language'], $livre);
        }
        if ($erro === '') $ok[] = $u['USU_NOME'];
        else $falhas[] = $u['USU_NOME'] . ': ' . $erro;
    }
    $resumo = ($ok ? 'Mensagem de aprovação enviada pelo WhatsApp para ' . implode(', ', $ok) . '.' : 'A mensagem de aprovação não foi enviada.')
            . ($falhas ? ' Falhou: ' . implode(' | ', $falhas) . '.' : '')
            . ($ok && $simples ? ' Foi no formato simples: o modelo ' . CMP_MODELO_APROVACAO['name'] . ' ainda não está aprovado na Meta.' : '');
    return [mb_substr($resumo, 0, 2000), (bool) $ok];
}

// ── Papéis (MySQL) ────────────────────────────────────────────────────────────

function cmpEhAdmin(int $uid): bool
{
    $st = dbPDO()->prepare('SELECT USU_ADMIN FROM USUARIOS WHERE USU_CODIGO = ?');
    $st->execute([$uid]);
    return !empty($st->fetchColumn());
}

function cmpEhComprador(int $uid): bool
{
    if (cmpEhAdmin($uid)) return true;
    $st = dbPDO()->prepare('SELECT COUNT(*) FROM USUARIOS U
                              JOIN PERMISSAO_ACESSO P ON P.PAC_GRU_CODIGO = U.GRU_CODIGO
                             WHERE U.USU_CODIGO = ? AND P.PAC_PAGINA = ?');
    $st->execute([$uid, CMP_PERMISSAO_COMPRADOR]);
    return (int) $st->fetchColumn() > 0;
}

// ── Leitura (MySQL) ───────────────────────────────────────────────────────────

function cmpRequisicao(int $id): ?array
{
    $pdo = dbPDO();
    $st = $pdo->prepare('SELECT R.*, U.USU_NOME AS SOLICITANTE, C.USU_NOME AS COMPRADOR_NOME, A.USU_NOME AS APROVADOR_NOME
                           FROM COMPRA_REQUISICAO R
                           LEFT JOIN USUARIOS U ON U.USU_CODIGO = R.REQ_USU_CODIGO
                           LEFT JOIN USUARIOS C ON C.USU_CODIGO = R.REQ_COMPRADOR
                           LEFT JOIN USUARIOS A ON A.USU_CODIGO = R.REQ_APROVADOR
                          WHERE R.REQ_CODIGO = ?');
    $st->execute([$id]);
    $r = $st->fetch();
    if (!$r) return null;
    $q = static function (string $sql) use ($pdo, $id): array {
        $s = $pdo->prepare($sql);
        $s->execute([$id]);
        return $s->fetchAll();
    };
    $r['ITENS']       = $q('SELECT * FROM COMPRA_REQUISICAO_ITEM WHERE REQ_CODIGO = ? ORDER BY RQI_ORDEM, RQI_CODIGO');
    $r['ORCAMENTOS']  = $q('SELECT * FROM COMPRA_ORCAMENTO WHERE REQ_CODIGO = ? ORDER BY (ORC_VALOR + ORC_FRETE), ORC_CODIGO');
    $r['PRECOS'] = [];
    foreach ($q('SELECT I.ORC_CODIGO, I.RQI_CODIGO, I.OIT_PRECO_UNIT, I.OIT_TOTAL FROM COMPRA_ORCAMENTO_ITEM I
                   JOIN COMPRA_ORCAMENTO O ON O.ORC_CODIGO = I.ORC_CODIGO WHERE O.REQ_CODIGO = ?') as $l) {
        $r['PRECOS'][(int) $l['ORC_CODIGO']][(int) $l['RQI_CODIGO']] = ['unit' => (float) $l['OIT_PRECO_UNIT'], 'total' => (float) $l['OIT_TOTAL']];
    }
    $r['ENTRADAS']    = $q('SELECT E.*, U.USU_NOME FROM COMPRA_ENTRADA E LEFT JOIN USUARIOS U ON U.USU_CODIGO = E.CEN_USU_CODIGO
                             WHERE E.REQ_CODIGO = ? ORDER BY E.CEN_DATA, E.CEN_CODIGO');
    $r['HISTORICO']   = $q('SELECT H.*, U.USU_NOME FROM COMPRA_HISTORICO H LEFT JOIN USUARIOS U ON U.USU_CODIGO = H.USU_CODIGO
                             WHERE H.REQ_CODIGO = ? ORDER BY H.CHI_DATA DESC, H.CHI_CODIGO DESC');
    return $r;
}

/** Orçamento aprovado da requisição (ou null). */
function cmpOrcamentoAprovado(array $req): ?array
{
    foreach ($req['ORCAMENTOS'] as $o) {
        if ((int) $o['ORC_CODIGO'] === (int) $req['REQ_ORC_APROVADO']) return $o;
    }
    return null;
}

/**
 * Lista de requisições para as abas.
 * $aba: minhas | cotar | aprovar | nota | concluidas | todas
 */
function cmpListar(string $aba, int $eu, string $busca = ''): array
{
    $where = [];
    $par   = [];
    switch ($aba) {
        case 'minhas':     $where[] = 'R.REQ_USU_CODIGO = ?'; $par[] = $eu; break;
        case 'cotar':      $where[] = "R.REQ_STATUS IN ('requisitada','cotacao')"; break;
        case 'aprovar':    $where[] = "R.REQ_STATUS = 'aprovacao'"; break;
        case 'nota':       $where[] = "R.REQ_STATUS = 'aprovada'"; break;
        case 'concluidas': $where[] = "R.REQ_STATUS IN ('recebida','reprovada','cancelada')"; break;
    }
    $busca = trim($busca);
    if ($busca !== '') {
        $where[] = '(R.REQ_CODIGO = ? OR R.REQ_JUSTIFICATIVA LIKE ? OR R.REQ_SETOR LIKE ? OR U.USU_NOME LIKE ?
                     OR EXISTS (SELECT 1 FROM COMPRA_REQUISICAO_ITEM I WHERE I.REQ_CODIGO = R.REQ_CODIGO AND I.RQI_DESCRICAO LIKE ?)
                     OR EXISTS (SELECT 1 FROM COMPRA_ENTRADA E WHERE E.REQ_CODIGO = R.REQ_CODIGO AND (E.CEN_NOTA = ? OR E.CMP_CODIGO = ?)))';
        $like = '%' . $busca . '%';
        array_push($par, (int) $busca, $like, $like, $like, $like, $busca, (int) $busca);
    }
    $sql = 'SELECT R.REQ_CODIGO, R.REQ_CRIADO, R.REQ_STATUS, R.REQ_PRIORIDADE, R.REQ_NECESSIDADE, R.REQ_SETOR,
                   R.REQ_ATUALIZADO, U.USU_NOME AS SOLICITANTE,
                   (SELECT COUNT(*) FROM COMPRA_REQUISICAO_ITEM I WHERE I.REQ_CODIGO = R.REQ_CODIGO) AS N_ITENS,
                   (SELECT I.RQI_DESCRICAO FROM COMPRA_REQUISICAO_ITEM I WHERE I.REQ_CODIGO = R.REQ_CODIGO ORDER BY I.RQI_ORDEM, I.RQI_CODIGO LIMIT 1) AS PRIMEIRO_ITEM,
                   (SELECT COUNT(*) FROM COMPRA_ORCAMENTO O WHERE O.REQ_CODIGO = R.REQ_CODIGO) AS N_ORC,
                   (SELECT O.ORC_FORNECEDOR FROM COMPRA_ORCAMENTO O WHERE O.ORC_CODIGO = R.REQ_ORC_APROVADO) AS FORN_APROVADO,
                   (SELECT O.ORC_VALOR + O.ORC_FRETE FROM COMPRA_ORCAMENTO O WHERE O.ORC_CODIGO = R.REQ_ORC_APROVADO) AS VALOR_APROVADO,
                   (SELECT O.ORC_FORNECEDOR FROM COMPRA_ORCAMENTO O WHERE O.REQ_CODIGO = R.REQ_CODIGO AND O.ORC_RECOMENDADO = 1 LIMIT 1) AS FORN_RECOMENDADO,
                   (SELECT O.ORC_VALOR + O.ORC_FRETE FROM COMPRA_ORCAMENTO O WHERE O.REQ_CODIGO = R.REQ_CODIGO AND O.ORC_RECOMENDADO = 1 LIMIT 1) AS VALOR_RECOMENDADO,
                   (SELECT GROUP_CONCAT(E.CEN_NOTA SEPARATOR ", ") FROM COMPRA_ENTRADA E WHERE E.REQ_CODIGO = R.REQ_CODIGO) AS NOTAS
              FROM COMPRA_REQUISICAO R
              LEFT JOIN USUARIOS U ON U.USU_CODIGO = R.REQ_USU_CODIGO'
         . ($where ? ' WHERE ' . implode(' AND ', $where) : '')
         . " ORDER BY (R.REQ_PRIORIDADE = 'urgente' AND R.REQ_STATUS IN ('requisitada','cotacao','aprovacao','aprovada')) DESC,
                      R.REQ_CODIGO DESC LIMIT 300";
    $st = dbPDO()->prepare($sql);
    $st->execute($par);
    return $st->fetchAll();
}

/** Quantas requisições esperam cada papel (números das abas). */
function cmpContagens(int $eu): array
{
    $l = dbPDO()->prepare("SELECT
            SUM(REQ_USU_CODIGO = ? AND REQ_STATUS IN ('requisitada','cotacao','aprovacao','aprovada')) AS minhas,
            SUM(REQ_STATUS IN ('requisitada','cotacao')) AS cotar,
            SUM(REQ_STATUS = 'aprovacao') AS aprovar,
            SUM(REQ_STATUS = 'aprovada') AS nota
          FROM COMPRA_REQUISICAO");
    $l->execute([$eu]);
    return array_map('intval', array_change_key_case($l->fetch() ?: [], CASE_LOWER));
}

// ── Gravação (MySQL) ──────────────────────────────────────────────────────────

function cmpHistorico(int $req, int $uid, string $acao, string $detalhe = ''): void
{
    dbPDO()->prepare('INSERT INTO COMPRA_HISTORICO (REQ_CODIGO, USU_CODIGO, CHI_DATA, CHI_ACAO, CHI_DETALHE) VALUES (?, ?, NOW(), ?, ?)')
        ->execute([$req, $uid, $acao, $detalhe]);
}

/** Cria (id 0) ou altera a requisição e troca os itens. Retorna o código. */
function cmpSalvarRequisicao(int $id, int $uid, array $d): int
{
    $pdo = dbPDO();
    $pdo->beginTransaction();
    try {
        if ($id === 0) {
            $pdo->prepare("INSERT INTO COMPRA_REQUISICAO (REQ_USU_CODIGO, REQ_CRIADO, REQ_SETOR, REQ_NECESSIDADE, REQ_PRIORIDADE, REQ_JUSTIFICATIVA, REQ_STATUS, REQ_ATUALIZADO)
                           VALUES (?, NOW(), ?, ?, ?, ?, 'requisitada', NOW())")
                ->execute([$uid, $d['setor'], $d['necessidade'], $d['prioridade'], $d['justificativa']]);
            $id = (int) $pdo->lastInsertId();
            cmpHistorico($id, $uid, 'Requisição aberta');
        } else {
            $pdo->prepare('UPDATE COMPRA_REQUISICAO SET REQ_SETOR = ?, REQ_NECESSIDADE = ?, REQ_PRIORIDADE = ?, REQ_JUSTIFICATIVA = ?, REQ_ATUALIZADO = NOW()
                            WHERE REQ_CODIGO = ?')
                ->execute([$d['setor'], $d['necessidade'], $d['prioridade'], $d['justificativa'], $id]);
            $pdo->prepare('DELETE FROM COMPRA_REQUISICAO_ITEM WHERE REQ_CODIGO = ?')->execute([$id]);
            cmpHistorico($id, $uid, 'Requisição alterada');
        }
        $ins = $pdo->prepare('INSERT INTO COMPRA_REQUISICAO_ITEM (REQ_CODIGO, RQI_ORDEM, PRO_CODIGO, RQI_DESCRICAO, RQI_QTD, RQI_UNIDADE, RQI_OBS)
                              VALUES (?, ?, ?, ?, ?, ?, ?)');
        foreach ($d['itens'] as $n => $it) {
            $ins->execute([$id, $n, $it['pro'], $it['descricao'], $it['qtd'], $it['unidade'], $it['obs']]);
        }
        $pdo->commit();
    } catch (Throwable $ex) {
        $pdo->rollBack();
        throw $ex;
    }
    return $id;
}

/** Troca o status e registra no histórico. $extra = [COLUNA => valor]. */
function cmpMudarStatus(int $req, string $status, int $uid, string $acao, string $detalhe = '', array $extra = []): void
{
    $sets = ['REQ_STATUS = ?', 'REQ_ATUALIZADO = NOW()'];
    $par  = [$status];
    foreach ($extra as $col => $v) {
        if (!preg_match('/^REQ_[A-Z_]+$/', $col)) continue;
        $sets[] = $v === 'NOW()' ? "$col = NOW()" : "$col = ?";
        if ($v !== 'NOW()') $par[] = $v;
    }
    $par[] = $req;
    dbPDO()->prepare('UPDATE COMPRA_REQUISICAO SET ' . implode(', ', $sets) . ' WHERE REQ_CODIGO = ?')->execute($par);
    cmpHistorico($req, $uid, $acao, $detalhe);
}

function cmpSalvarOrcamento(int $req, int $orc, int $uid, array $d, ?array $anexo): int
{
    $pdo = dbPDO();
    $pdo->beginTransaction();
    try {
        if ($d['recomendado']) {
            $pdo->prepare('UPDATE COMPRA_ORCAMENTO SET ORC_RECOMENDADO = 0 WHERE REQ_CODIGO = ?')->execute([$req]);
        }
        $cols = [$d['for_codigo'], $d['fornecedor'], $d['cnpj'], $d['valor'], $d['frete'], $d['prazo'], $d['pagamento'],
                 $d['validade'], $d['obs'], $d['recomendado'] ? 1 : 0, $d['link'] ?? '', !empty($d['por_item']) ? 1 : 0];
        if ($orc === 0) {
            $pdo->prepare('INSERT INTO COMPRA_ORCAMENTO (FOR_CODIGO, ORC_FORNECEDOR, ORC_CNPJ, ORC_VALOR, ORC_FRETE, ORC_PRAZO_DIAS, ORC_PAGAMENTO,
                                ORC_VALIDADE, ORC_OBS, ORC_RECOMENDADO, ORC_LINK, ORC_POR_ITEM, REQ_CODIGO, ORC_USU_CODIGO, ORC_CRIADO)
                           VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())')
                ->execute(array_merge($cols, [$req, $uid]));
            $orc = (int) $pdo->lastInsertId();
            cmpHistorico($req, $uid, 'Orçamento incluído', $d['fornecedor'] . ' · ' . cmpMoeda($d['valor'] + $d['frete']));
        } else {
            $pdo->prepare('UPDATE COMPRA_ORCAMENTO SET FOR_CODIGO = ?, ORC_FORNECEDOR = ?, ORC_CNPJ = ?, ORC_VALOR = ?, ORC_FRETE = ?, ORC_PRAZO_DIAS = ?,
                                ORC_PAGAMENTO = ?, ORC_VALIDADE = ?, ORC_OBS = ?, ORC_RECOMENDADO = ?, ORC_LINK = ?, ORC_POR_ITEM = ?
                            WHERE ORC_CODIGO = ? AND REQ_CODIGO = ?')
                ->execute(array_merge($cols, [$orc, $req]));
            cmpHistorico($req, $uid, 'Orçamento alterado', $d['fornecedor'] . ' · ' . cmpMoeda($d['valor'] + $d['frete']));
        }
        $pdo->prepare('DELETE FROM COMPRA_ORCAMENTO_ITEM WHERE ORC_CODIGO = ?')->execute([$orc]);
        if (!empty($d['por_item'])) {
            $ins = $pdo->prepare('INSERT INTO COMPRA_ORCAMENTO_ITEM (ORC_CODIGO, RQI_CODIGO, OIT_PRECO_UNIT, OIT_TOTAL) VALUES (?, ?, ?, ?)');
            foreach ($d['itens'] as $rqi => $p) {
                $ins->execute([$orc, (int) $rqi, $p['unit'], $p['total']]);
            }
        }
        if ($anexo) {
            $pdo->prepare('UPDATE COMPRA_ORCAMENTO SET ORC_ARQUIVO = ?, ORC_ARQUIVO_NOME = ? WHERE ORC_CODIGO = ?')
                ->execute([$anexo['arquivo'], $anexo['nome'], $orc]);
        }
        // O primeiro orçamento tira a requisição da fila e marca quem está cotando
        $pdo->prepare("UPDATE COMPRA_REQUISICAO SET REQ_STATUS = 'cotacao', REQ_COMPRADOR = ?, REQ_ATUALIZADO = NOW()
                        WHERE REQ_CODIGO = ? AND REQ_STATUS = 'requisitada'")->execute([$uid, $req]);
        $pdo->commit();
    } catch (Throwable $ex) {
        $pdo->rollBack();
        throw $ex;
    }
    return $orc;
}

function cmpExcluirOrcamento(int $req, int $orc, int $uid): void
{
    $st = dbPDO()->prepare('SELECT ORC_FORNECEDOR, ORC_ARQUIVO FROM COMPRA_ORCAMENTO WHERE ORC_CODIGO = ? AND REQ_CODIGO = ?');
    $st->execute([$orc, $req]);
    $o = $st->fetch();
    if (!$o) return;
    dbPDO()->prepare('DELETE FROM COMPRA_ORCAMENTO WHERE ORC_CODIGO = ?')->execute([$orc]);
    dbPDO()->prepare('DELETE FROM COMPRA_ORCAMENTO_ITEM WHERE ORC_CODIGO = ?')->execute([$orc]);
    if ($o['ORC_ARQUIVO'] !== '') {
        @unlink(cmpDirAnexos() . '/' . basename($o['ORC_ARQUIVO']));
    }
    cmpHistorico($req, $uid, 'Orçamento excluído', (string) $o['ORC_FORNECEDOR']);
}

/** Vincula a entrada do Yzidro ($e vem de cmpEntrada, nunca do navegador). */
function cmpVincularEntrada(int $req, array $e, int $uid): void
{
    $pdo = dbPDO();
    $pdo->prepare('INSERT IGNORE INTO COMPRA_ENTRADA (REQ_CODIGO, CMP_CODIGO, CEN_NOTA, CEN_FORNECEDOR, CEN_DATA, CEN_TOTAL, CEN_USU_CODIGO, CEN_CRIADO)
                   VALUES (?, ?, ?, ?, ?, ?, ?, NOW())')
        ->execute([$req, (int) $e['cmp_codigo'], (string) $e['nota'], mb_substr((string) $e['for_nome'], 0, 150),
                   substr((string) $e['data'], 0, 10) ?: null, round((float) $e['total'], 2), $uid]);
    cmpMudarStatus($req, 'recebida', $uid, 'Entrada vinculada',
        'NF ' . $e['nota'] . ' · ' . $e['for_nome'] . ' · ' . cmpMoeda((float) $e['total']) . ' (entrada ' . $e['cmp_codigo'] . ' no Yzidro)');
}

function cmpDesvincularEntrada(int $req, int $cmp, int $uid): void
{
    $pdo = dbPDO();
    $st = $pdo->prepare('SELECT CEN_NOTA FROM COMPRA_ENTRADA WHERE REQ_CODIGO = ? AND CMP_CODIGO = ?');
    $st->execute([$req, $cmp]);
    $nota = $st->fetchColumn();
    if ($nota === false) return;
    $pdo->prepare('DELETE FROM COMPRA_ENTRADA WHERE REQ_CODIGO = ? AND CMP_CODIGO = ?')->execute([$req, $cmp]);
    $st = $pdo->prepare('SELECT COUNT(*) FROM COMPRA_ENTRADA WHERE REQ_CODIGO = ?');
    $st->execute([$req]);
    $resta = (int) $st->fetchColumn();
    cmpMudarStatus($req, $resta > 0 ? 'recebida' : 'aprovada', $uid, 'Entrada desvinculada', 'NF ' . $nota . ' (entrada ' . $cmp . ')');
}

/** Requisições que já usam cada entrada: [cmp => [req, ...]]. */
function cmpEntradasJaVinculadas(array $cmps): array
{
    $cmps = array_values(array_filter(array_map('intval', $cmps)));
    if (!$cmps) return [];
    $st = dbPDO()->prepare('SELECT CMP_CODIGO, REQ_CODIGO FROM COMPRA_ENTRADA WHERE CMP_CODIGO IN (' . implode(',', array_fill(0, count($cmps), '?')) . ')');
    $st->execute($cmps);
    $r = [];
    foreach ($st->fetchAll() as $l) $r[(int) $l['CMP_CODIGO']][] = (int) $l['REQ_CODIGO'];
    return $r;
}

// ── Anexos dos orçamentos ─────────────────────────────────────────────────────

/** Pasta dos anexos, fechada para acesso direto (só sai pela tela). */
function cmpDirAnexos(): string
{
    $dir = dirname(__DIR__) . '/uploads/compras';
    if (!is_dir($dir)) {
        mkdir($dir, 0755, true);
    }
    if (!is_file($dir . '/.htaccess')) {
        file_put_contents($dir . '/.htaccess', "<IfModule mod_authz_core.c>\n    Require all denied\n</IfModule>\n"
            . "<IfModule !mod_authz_core.c>\n    Order allow,deny\n    Deny from all\n</IfModule>\n");
    }
    return $dir;
}

/** Guarda o arquivo enviado. Retorna [anexo|null, erro|null]. */
function cmpGuardarAnexo(?array $f, int $req): array
{
    if (!$f || ($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) return [null, null];
    if ($f['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) return [null, 'Não foi possível receber o arquivo.'];
    if ($f['size'] > CMP_ANEXO_MAX) return [null, 'O arquivo passa de 10 MB.'];
    $nome = cmpNomeAnexo((string) $f['name'], $req);
    if ($nome === null) return [null, 'Envie PDF, imagem, planilha ou documento do Word.'];
    if (!move_uploaded_file($f['tmp_name'], cmpDirAnexos() . '/' . $nome)) return [null, 'Não foi possível gravar o arquivo.'];
    return [['arquivo' => $nome, 'nome' => mb_substr(basename((string) $f['name']), 0, 200)], null];
}

// ── Yzidro (somente leitura) ──────────────────────────────────────────────────

function cmpPg($pg, string $sql, array $par = []): array
{
    if (!$pg) throw new RuntimeException('Sem conexão com o Yzidro.');
    $r = @pg_query_params($pg, $sql, $par);
    if (!$r) throw new RuntimeException('Erro no Yzidro: ' . pg_last_error($pg));
    $l = pg_fetch_all($r) ?: [];
    pg_free_result($r);
    return $l;
}

function cmpBuscarProdutos($pg, string $q): array
{
    $q = trim($q);
    if (mb_strlen($q) < 2) return [];
    return cmpPg($pg, "SELECT PRO_CODIGO AS codigo, TRIM(PRO_DESCRICAO) AS descricao, TRIM(COALESCE(PRO_UNIDADE, '')) AS unidade
                         FROM PRODUTO
                        WHERE PRO_DESCRICAO ILIKE $1 OR PRO_CODIGO::text = $2 OR PRO_REFERENCIA ILIKE $2
                        ORDER BY 2 LIMIT 20", ['%' . $q . '%', $q]);
}

function cmpBuscarFornecedores($pg, string $q): array
{
    $q = trim($q);
    if (mb_strlen($q) < 2) return [];
    $dig = cmpSoDigitos($q);
    return cmpPg($pg, "SELECT FOR_CODIGO AS codigo, TRIM(FOR_NOME) AS nome, TRIM(COALESCE(FOR_NOMEFANTASIA, '')) AS fantasia,
                              TRIM(COALESCE(FOR_CNPJ, '')) AS cnpj, TRIM(COALESCE(FOR_CIDADE, '')) AS cidade
                         FROM FORNECEDOR
                        WHERE FOR_NOME ILIKE $1 OR FOR_NOMEFANTASIA ILIKE $1 OR FOR_CODIGO::text = $2
                           OR ($3 <> '' AND REGEXP_REPLACE(COALESCE(FOR_CNPJ, ''), '\D', '', 'g') LIKE $3 || '%')
                        ORDER BY 2 LIMIT 20", ['%' . $q . '%', $q, strlen($dig) >= 6 ? $dig : '']);
}

const CMP_SQL_ENTRADA = "SELECT C.CMP_CODIGO, C.CMP_DATA::date AS DATA, C.FINALIZADO, C.FOR_CODIGO,
               COALESCE(NULLIF(TRIM(C.NUMERO_FORNECEDOR), ''), NULLIF(TRIM(C.NF_NUMERO), ''), C.CMP_NUM_NOTA::text, '') AS NOTA,
               TRIM(COALESCE(F.FOR_NOME, '')) AS FOR_NOME, TRIM(COALESCE(F.FOR_CNPJ, '')) AS FOR_CNPJ,
               COALESCE(C.CMP_TOTAL_NOTA, C.CMP_TOTAL, 0) AS TOTAL, C.PE_CODIGO
          FROM COMPRA C LEFT JOIN FORNECEDOR F ON F.FOR_CODIGO = C.FOR_CODIGO";

/** Uma entrada do Yzidro, para gravar o vínculo. */
function cmpEntrada($pg, int $cmp): ?array
{
    $l = cmpPg($pg, CMP_SQL_ENTRADA . ' WHERE C.CMP_CODIGO = $1', [$cmp]);
    return $l[0] ?? null;
}

/**
 * Entradas para vincular. Sem busca: notas lançadas desde a aprovação (menos
 * a janela), do fornecedor aprovado quando ele tem código ou CNPJ.
 * Com busca: número da nota, código da entrada ou nome do fornecedor.
 */
function cmpEntradasCandidatas($pg, ?array $orc, string $desde, string $busca = ''): array
{
    $busca = trim($busca);
    if ($busca !== '') {
        $l = cmpPg($pg, CMP_SQL_ENTRADA . " WHERE COALESCE(C.FINALIZADO, 'N') <> 'C'
                 AND (TRIM(C.NUMERO_FORNECEDOR) = $1 OR TRIM(C.NF_NUMERO) = $1 OR C.CMP_CODIGO::text = $1 OR F.FOR_NOME ILIKE $2 OR F.FOR_NOMEFANTASIA ILIKE $2)
               ORDER BY C.CMP_DATA DESC, C.CMP_CODIGO DESC LIMIT 30", [$busca, '%' . $busca . '%']);
    } else {
        $forCod = $orc ? (int) $orc['FOR_CODIGO'] : 0;
        $cnpj   = $orc ? cmpSoDigitos($orc['ORC_CNPJ']) : '';
        $deData = date('Y-m-d', strtotime($desde . ' -' . CMP_JANELA_ENTRADA . ' days'));
        if ($forCod > 0 || $cnpj !== '') {
            $l = cmpPg($pg, CMP_SQL_ENTRADA . " WHERE COALESCE(C.FINALIZADO, 'N') <> 'C' AND C.CMP_DATA >= $1::date
                     AND (C.FOR_CODIGO = $2 OR ($3 <> '' AND REGEXP_REPLACE(COALESCE(F.FOR_CNPJ, ''), '\D', '', 'g') = $3))
                   ORDER BY C.CMP_DATA DESC LIMIT 30", [$deData, $forCod, $cnpj]);
        } else {
            $l = cmpPg($pg, CMP_SQL_ENTRADA . " WHERE COALESCE(C.FINALIZADO, 'N') <> 'C' AND C.CMP_DATA >= $1::date
                   ORDER BY C.CMP_DATA DESC LIMIT 30", [$deData]);
        }
    }
    return cmpOrdenarEntradas($l, $orc);
}

/** Itens da nota lançada no Yzidro. */
function cmpItensEntrada($pg, int $cmp): array
{
    return cmpPg($pg, "SELECT I.PRO_CODIGO, TRIM(COALESCE(P.PRO_DESCRICAO, '')) AS DESCRICAO, I.ITE_QTD AS QTD,
                              TRIM(COALESCE(I.ITE_UNIDADE, P.PRO_UNIDADE, '')) AS UNIDADE,
                              COALESCE(I.ITE_VALOR_UNIT, I.ITE_UNITARIO, 0) AS UNITARIO, COALESCE(I.ITE_TOTAL, 0) AS TOTAL
                         FROM ITENS_COMPRA I LEFT JOIN PRODUTO P ON P.PRO_CODIGO = I.PRO_CODIGO
                        WHERE I.CMP_CODIGO = $1 ORDER BY I.ITE_CODIGO NULLS LAST, I.PRO_CODIGO", [$cmp]);
}

// ── Apresentação ──────────────────────────────────────────────────────────────

function cmpMoeda($v): string
{
    return 'R$ ' . number_format((float) $v, 2, ',', '.');
}

/** Preço unitário: 2 a 4 casas (R$ 0,0545). */
function cmpMoedaUnit($v): string
{
    $v = (float) $v;
    $casas = abs($v * 100 - round($v * 100)) < 0.00001 ? 2 : 4;
    return 'R$ ' . number_format($v, $casas, ',', '.');
}

function cmpQtd($v): string
{
    $v = (float) $v;
    return number_format($v, floor($v) == $v ? 0 : 3, ',', '.');
}

function cmpData(?string $d, bool $hora = false): string
{
    if (!$d) return '';
    $t = strtotime($d);
    return $t ? date($hora ? 'd/m/Y H:i' : 'd/m/Y', $t) : '';
}

function cmpPill(string $status): string
{
    [$rot, $cls] = CMP_STATUS[$status] ?? [$status, 'info'];
    return '<span class="status-pill ' . $cls . '">' . htmlspecialchars($rot, ENT_QUOTES, 'UTF-8') . '</span>';
}

function cmpCss(): string
{
    return '<style>
  .content { overflow-y: auto; overflow-x: hidden; }
  .content > * { flex-shrink: 0; }
  .cmp-abas { display: flex; flex-wrap: wrap; gap: 6px; align-items: center; margin-bottom: 14px; }
  .cmp-abas a { padding: 8px 14px; border-radius: 8px; font-size: 13px; font-weight: 600; color: var(--text-muted); text-decoration: none; border: 1px solid var(--border); display: inline-flex; gap: 6px; align-items: center; min-height: 36px; }
  .cmp-abas a:hover { color: var(--text-primary); }
  .cmp-abas a.ativa { background: var(--blue-accent); border-color: transparent; color: #fff; }
  .cmp-abas .n { font-size: 11px; background: rgba(245,158,11,.2); color: var(--amber); border-radius: 20px; padding: 1px 7px; }
  .cmp-abas a.ativa .n { background: rgba(255,255,255,.25); color: #fff; }
  .cmp-muted { color: var(--text-muted); font-size: 12px; }
  .cmp-aviso { font-size: 12.5px; border-radius: 8px; padding: 10px 14px; margin-bottom: 14px; }
  .cmp-urg { font-size: 10.5px; font-weight: 700; padding: 2px 8px; border-radius: 20px; background: rgba(239,68,68,.14); color: var(--red); white-space: nowrap; }
  .cmp-linha { cursor: pointer; }
  .cmp-linha:hover td { background: var(--card-hover); }
  dialog.cmp-dlg { margin: auto; border: 1px solid var(--border); border-radius: 12px; padding: 0; width: min(760px, 96vw); background: var(--modal-bg); color: var(--text-primary); }
  dialog.cmp-dlg::backdrop { background: rgba(0,0,0,.55); }
  .cmp-form { padding: 18px 20px; display: grid; grid-template-columns: 1fr 1fr; gap: 12px; max-height: 76vh; overflow-y: auto; }
  .cmp-form .inteiro { grid-column: 1 / -1; }
  .cmp-form textarea { min-height: 80px; width: 100%; }
  .cmp-rodape { display: flex; gap: 8px; justify-content: flex-end; padding: 12px 20px 18px; flex-wrap: wrap; border-top: 1px solid var(--border); }
  .cmp-sug { position: relative; }
  .cmp-sug ul { position: absolute; left: 0; right: 0; top: 100%; z-index: 20; list-style: none; margin: 2px 0 0; padding: 0; background: var(--modal-bg); border: 1px solid var(--border); border-radius: 8px; max-height: 220px; overflow-y: auto; box-shadow: var(--shadow); }
  .cmp-sug li { padding: 8px 10px; cursor: pointer; font-size: 12.5px; }
  .cmp-sug li:hover, .cmp-sug li.foco { background: var(--card-hover); }
  .cmp-itens { display: flex; flex-direction: column; gap: 8px; }
  .cmp-item { display: grid; grid-template-columns: minmax(0,1fr) 110px 80px 36px; gap: 8px; align-items: start; }
  .cmp-item .obs { grid-column: 1 / -1; }
  .cmp-item + .cmp-item { border-top: 1px dashed var(--border); padding-top: 8px; }
  .cmp-item input { width: 100%; }
  .cmp-x { min-height: 36px; border-radius: 8px; border: 1px solid var(--border); background: transparent; color: var(--red); cursor: pointer; font-size: 16px; }
  @media (max-width: 640px) { .cmp-form { grid-template-columns: 1fr; } .cmp-item { grid-template-columns: 1fr 1fr 36px; } .cmp-item .desc { grid-column: 1 / -1; } }
</style>';
}

/** Abas das listas, conforme o papel. */
function cmpAbas(string $atual, array $n, bool $comprador, bool $admin, bool $aprovador = false): string
{
    $abas = ['minhas' => ['Minhas requisições', $n['minhas'] ?? 0, '/compras']];
    if ($comprador) {
        $abas['cotar'] = ['Para cotar', $n['cotar'] ?? 0, '/compras/cotacoes'];
    }
    if ($comprador || $admin || $aprovador) {
        $abas['aprovar'] = ['Aguardando aprovação', $n['aprovar'] ?? 0,
            $admin ? '/compras/aprovacao' : ($comprador ? '/compras/cotacoes?aba=aprovar' : '/compras?aba=aprovar')];
    }
    if ($comprador) {
        $abas['nota'] = ['Aguardando nota', $n['nota'] ?? 0, '/compras/cotacoes?aba=nota'];
        $abas['concluidas'] = ['Concluídas', 0, '/compras/cotacoes?aba=concluidas'];
        $abas['todas'] = ['Todas', 0, '/compras/cotacoes?aba=todas'];
    }
    $h = '<nav class="cmp-abas" aria-label="Listas de requisições">';
    foreach ($abas as $k => [$rot, $qtd, $href]) {
        $h .= '<a href="' . $href . '"' . ($k === $atual ? ' class="ativa" aria-current="page"' : '') . '>' . $rot
            . ($qtd > 0 ? ' <span class="n">' . $qtd . '</span>' : '') . '</a>';
    }
    return $h . '</nav>';
}
