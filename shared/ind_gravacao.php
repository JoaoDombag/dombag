<?php
declare(strict_types=1);

// ══════════════════════════════════════════════════════════════════════════════
//  DOMBAG — Indicadores Comerciais: regra de gravação
//
//  Recebe linhas já lidas de qualquer fonte (Yzidro, CSV; API ou outro banco
//  depois: ver shared/ind_fontes.php), confere cada uma e grava tudo numa
//  transação só. Uma linha com problema cancela a carga inteira, e as linhas
//  com problema voltam para a tela. Reimportar atualiza pela chave única, sem
//  duplicar. A cada carga a etapa do negócio é comparada com a gravada, e a
//  mudança vai para CRM_ETAPAS_HISTORICO.
//
//  O Yzidro nunca é alterado: aqui só se grava no MySQL do sistema.
// ══════════════════════════════════════════════════════════════════════════════

require_once __DIR__ . '/ind_regras.php';

/*
 * Campos de cada entidade. Tipos: int, str:N (tamanho), date, dec, bool, sit.
 * 'req' = obrigatório; 'apelidos' = nomes de coluna de CSV reconhecidos;
 * 'nulo' = decimal que fica vazio ("não disponível") em vez de zero.
 */
const IND_ENTIDADES = [
    'empresas' => [
        'rotulo' => 'Empresas',
        'tabela' => 'COM_EMPRESAS',
        'chave'  => ['emp_codigo'],
        'campos' => [
            'emp_codigo' => ['col' => 'EMP_CODIGO', 'tipo' => 'int', 'req' => true, 'rotulo' => 'Código da empresa', 'apelidos' => ['empresa', 'emp']],
            'nome'       => ['col' => 'NOME', 'tipo' => 'str:150', 'rotulo' => 'Nome', 'apelidos' => ['emp_nome', 'razao_social']],
        ],
    ],
    'vendedores' => [
        'rotulo' => 'Vendedores (representantes)',
        'tabela' => 'COM_VENDEDORES',
        'chave'  => ['re_codigo'],
        'campos' => [
            're_codigo'      => ['col' => 'RE_CODIGO', 'tipo' => 'int', 'req' => true, 'rotulo' => 'Código do representante', 'apelidos' => ['representante_id', 'cod_vendedor', 'vendedor_id']],
            'nome'           => ['col' => 'NOME', 'tipo' => 'str:150', 'rotulo' => 'Nome', 'apelidos' => ['re_nome', 'vendedor', 'representante']],
            'usu_codigo_erp' => ['col' => 'USU_CODIGO_ERP', 'tipo' => 'int', 'rotulo' => 'Usuário do Yzidro', 'apelidos' => ['usu_codigo']],
            'bloqueado'      => ['col' => 'BLOQUEADO', 'tipo' => 'bool', 'rotulo' => 'Bloqueado', 'apelidos' => ['re_bloqueio']],
        ],
    ],
    'clientes' => [
        'rotulo' => 'Clientes',
        'tabela' => 'COM_CLIENTES',
        'chave'  => ['cli_codigo'],
        'campos' => [
            'cli_codigo'    => ['col' => 'CLI_CODIGO', 'tipo' => 'int', 'req' => true, 'rotulo' => 'Código do cliente', 'apelidos' => ['codigo', 'cliente_id', 'cod_cliente']],
            'nome'          => ['col' => 'NOME', 'tipo' => 'str:200', 'rotulo' => 'Nome', 'apelidos' => ['cli_nome', 'razao_social', 'cliente']],
            'fantasia'      => ['col' => 'FANTASIA', 'tipo' => 'str:200', 'rotulo' => 'Nome fantasia', 'apelidos' => ['cli_nome_fantasia', 'nome_fantasia']],
            'status'        => ['col' => 'STATUS', 'tipo' => 'str:20', 'rotulo' => 'Status', 'apelidos' => ['situacao']],
            'uf'            => ['col' => 'UF', 'tipo' => 'str:2', 'rotulo' => 'UF', 'apelidos' => ['estado']],
            'cidade'        => ['col' => 'CIDADE', 'tipo' => 'str:120', 'rotulo' => 'Cidade', 'apelidos' => ['cli_cidade', 'municipio']],
            'regiao'        => ['col' => 'REGIAO', 'tipo' => 'str:120', 'rotulo' => 'Região', 'apelidos' => []],
            'segmento'      => ['col' => 'SEGMENTO', 'tipo' => 'str:120', 'rotulo' => 'Segmento', 'apelidos' => []],
            're_codigo'     => ['col' => 'RE_CODIGO', 'tipo' => 'int', 'rotulo' => 'Código do representante', 'apelidos' => ['cod_vendedor']],
            'representante' => ['col' => 'REPRESENTANTE', 'tipo' => 'str:150', 'rotulo' => 'Representante', 'apelidos' => ['vendedor']],
            'data_cadastro' => ['col' => 'DATA_CADASTRO', 'tipo' => 'date', 'rotulo' => 'Data de cadastro', 'apelidos' => ['cli_data_inc', 'cadastro']],
        ],
    ],
    'negocios' => [
        'rotulo' => 'Negócios do CRM',
        'tabela' => 'CRM_NEGOCIOS',
        'chave'  => ['ppc_codigo'],
        'campos' => [
            'ppc_codigo'       => ['col' => 'PPC_CODIGO', 'tipo' => 'int', 'req' => true, 'rotulo' => 'Código do negócio', 'apelidos' => ['negocio', 'negocio_id', 'codigo']],
            'emp_codigo'       => ['col' => 'EMP_CODIGO', 'tipo' => 'int', 'rotulo' => 'Empresa', 'apelidos' => ['empresa', 'empresa_id']],
            'cli_codigo'       => ['col' => 'CLI_CODIGO', 'tipo' => 'int', 'rotulo' => 'Código do cliente', 'apelidos' => ['cliente_id', 'cod_cliente']],
            'cli_nome'         => ['col' => 'CLI_NOME', 'tipo' => 'str:200', 'rotulo' => 'Cliente', 'apelidos' => ['cliente']],
            'contato_id'       => ['col' => 'CONTATO_ID', 'tipo' => 'int', 'rotulo' => 'Código do contato', 'apelidos' => ['con_codigo']],
            'contato'          => ['col' => 'CONTATO', 'tipo' => 'str:150', 'rotulo' => 'Contato', 'apelidos' => ['con_nome']],
            'funil_id'         => ['col' => 'FUNIL_ID', 'tipo' => 'int', 'rotulo' => 'Código do funil', 'apelidos' => ['fun_codigo']],
            'funil'            => ['col' => 'FUNIL', 'tipo' => 'str:100', 'rotulo' => 'Funil', 'apelidos' => ['fun_descricao']],
            'epp_codigo'       => ['col' => 'EPP_CODIGO', 'tipo' => 'int', 'rotulo' => 'Código da etapa', 'apelidos' => ['etapa_id']],
            'etapa'            => ['col' => 'ETAPA', 'tipo' => 'str:120', 'req' => true, 'rotulo' => 'Etapa', 'apelidos' => ['epp_descricao']],
            'situacao'         => ['col' => 'SITUACAO', 'tipo' => 'sit', 'rotulo' => 'Situação', 'apelidos' => ['status']],
            'data_inicio'      => ['col' => 'DATA_INICIO', 'tipo' => 'date', 'rotulo' => 'Data de início', 'apelidos' => ['ppc_prospeccao_inicio', 'inicio', 'abertura']],
            'data_fim'         => ['col' => 'DATA_FIM', 'tipo' => 'date', 'rotulo' => 'Data de encerramento', 'apelidos' => ['ppc_prospeccao_fim', 'fim', 'encerramento']],
            'retorno'          => ['col' => 'RETORNO', 'tipo' => 'date', 'rotulo' => 'Retorno', 'apelidos' => ['ppc_retorno']],
            'ultima_interacao' => ['col' => 'ULTIMA_INTERACAO', 'tipo' => 'date', 'rotulo' => 'Última interação', 'apelidos' => []],
            'usu_codigo'       => ['col' => 'USU_CODIGO', 'tipo' => 'int', 'rotulo' => 'Usuário responsável (Yzidro)', 'apelidos' => []],
            'usuario'          => ['col' => 'USUARIO', 'tipo' => 'str:150', 'rotulo' => 'Responsável', 'apelidos' => ['responsavel']],
            're_codigo'        => ['col' => 'RE_CODIGO', 'tipo' => 'int', 'rotulo' => 'Código do representante', 'apelidos' => []],
            'valor'            => ['col' => 'VALOR', 'tipo' => 'dec', 'nulo' => true, 'rotulo' => 'Valor do negócio', 'apelidos' => []],
            'motivo_perda'     => ['col' => 'MOTIVO_PERDA', 'tipo' => 'str:150', 'rotulo' => 'Motivo da perda', 'apelidos' => []],
            'ven_cod_pedido'   => ['col' => 'VEN_COD_PEDIDO', 'tipo' => 'int', 'rotulo' => 'Pedido vinculado', 'apelidos' => []],
        ],
    ],
    'pedidos' => [
        'rotulo' => 'Pedidos e orçamentos',
        'tabela' => 'COM_PEDIDOS',
        'chave'  => ['emp_codigo', 'ped_numero'],
        'campos' => [
            'emp_codigo'    => ['col' => 'EMP_CODIGO', 'tipo' => 'int', 'req' => true, 'rotulo' => 'Empresa', 'apelidos' => ['empresa', 'empresa_id']],
            'ped_numero'    => ['col' => 'PED_NUMERO', 'tipo' => 'int', 'req' => true, 'rotulo' => 'Número do pedido', 'apelidos' => ['numero', 'pedido', 'ven_cod_pedido', 'pedido_id']],
            'cli_codigo'    => ['col' => 'CLI_CODIGO', 'tipo' => 'int', 'rotulo' => 'Código do cliente', 'apelidos' => ['cliente_id', 'cod_cliente']],
            're_codigo'     => ['col' => 'RE_CODIGO', 'tipo' => 'int', 'rotulo' => 'Código do representante', 'apelidos' => ['representante_id', 'cod_vendedor']],
            'representante' => ['col' => 'REPRESENTANTE', 'tipo' => 'str:150', 'rotulo' => 'Representante', 'apelidos' => ['vendedor', 're_nome']],
            'emissao'       => ['col' => 'EMISSAO', 'tipo' => 'date', 'req' => true, 'rotulo' => 'Emissão', 'apelidos' => ['ven_data', 'data_emissao', 'dataemissao']],
            'faturamento'   => ['col' => 'FATURAMENTO', 'tipo' => 'date', 'rotulo' => 'Faturamento', 'apelidos' => ['data_faturamento', 'datafatura']],
            'status'        => ['col' => 'STATUS', 'tipo' => 'int', 'req' => true, 'rotulo' => 'Status (código)', 'apelidos' => ['est_codigo', 'cod_estado', 'status_id']],
            'operacao'      => ['col' => 'OPERACAO', 'tipo' => 'str:2', 'rotulo' => 'Operação (V, O, D)', 'apelidos' => ['ven_status', 'operacao_pedido']],
            'valor'         => ['col' => 'VALOR', 'tipo' => 'dec', 'req' => true, 'rotulo' => 'Valor', 'apelidos' => ['ven_total', 'total', 'valor_total']],
            'desconto'      => ['col' => 'DESCONTO', 'tipo' => 'dec', 'rotulo' => 'Desconto', 'apelidos' => ['ven_desconto']],
            'custo'         => ['col' => 'CUSTO', 'tipo' => 'dec', 'nulo' => true, 'rotulo' => 'Custo', 'apelidos' => []],
            'motivo_recusa' => ['col' => 'MOTIVO_RECUSA', 'tipo' => 'str:300', 'rotulo' => 'Motivo da recusa', 'apelidos' => ['ven_motivo_recusa_orcamento']],
        ],
    ],
    'pedido_itens' => [
        'rotulo' => 'Itens dos pedidos',
        'tabela' => 'COM_PEDIDO_ITENS',
        'chave'  => ['emp_codigo', 'ped_numero', 'ite_seq'],
        'campos' => [
            'emp_codigo' => ['col' => 'EMP_CODIGO', 'tipo' => 'int', 'req' => true, 'rotulo' => 'Empresa', 'apelidos' => ['empresa']],
            'ped_numero' => ['col' => 'PED_NUMERO', 'tipo' => 'int', 'req' => true, 'rotulo' => 'Número do pedido', 'apelidos' => ['pedido', 'numero']],
            'ite_seq'    => ['col' => 'ITE_SEQ', 'tipo' => 'int', 'req' => true, 'rotulo' => 'Item (sequência)', 'apelidos' => ['ite_codigo', 'item', 'sequencia']],
            'pro_codigo' => ['col' => 'PRO_CODIGO', 'tipo' => 'int', 'rotulo' => 'Código do produto', 'apelidos' => ['cod_produto', 'prod_codigo']],
            'produto'    => ['col' => 'PRODUTO', 'tipo' => 'str:200', 'rotulo' => 'Produto', 'apelidos' => ['descricao']],
            'quantidade' => ['col' => 'QUANTIDADE', 'tipo' => 'dec', 'rotulo' => 'Quantidade', 'apelidos' => ['qtd']],
            'valor'      => ['col' => 'VALOR', 'tipo' => 'dec', 'rotulo' => 'Valor', 'apelidos' => ['total_produto', 'total']],
            'desconto'   => ['col' => 'DESCONTO', 'tipo' => 'dec', 'rotulo' => 'Desconto', 'apelidos' => []],
            'custo'      => ['col' => 'CUSTO', 'tipo' => 'dec', 'nulo' => true, 'rotulo' => 'Custo', 'apelidos' => []],
        ],
    ],
];

// Ordem de gravação: vendedores antes dos negócios (o representante do
// negócio sai do usuário do Yzidro ligado ao representante).
const IND_ORDEM_GRAVACAO = ['empresas', 'vendedores', 'clientes', 'negocios', 'pedidos', 'pedido_itens'];

/** Agora em Brasília, Y-m-d H:i:s. */
function indAgora(): string
{
    return (new DateTimeImmutable('now', new DateTimeZone('America/Sao_Paulo')))->format('Y-m-d H:i:s');
}

/**
 * Sugestão de mapeamento: coluna do CSV → campo da entidade, pelo nome igual
 * ao campo ou por um dos apelidos. Devolve [campo => índice da coluna].
 */
function indSugerirMapa(string $entidade, array $cabecalho): array
{
    $mapa = [];
    $chaves = array_map('indChaveColuna', $cabecalho);
    foreach (IND_ENTIDADES[$entidade]['campos'] as $campo => $def) {
        foreach (array_merge([$campo], $def['apelidos']) as $nome) {
            $i = array_search($nome, $chaves, true);
            if ($i !== false && !in_array($i, $mapa, true)) {
                $mapa[$campo] = $i;
                break;
            }
        }
    }
    return $mapa;
}

/**
 * Confere e converte uma linha (campo => texto ou valor já tipado).
 * Devolve [dados, erros]; erros = lista de textos para a tela.
 */
function indNormalizarLinha(string $entidade, array $bruto): array
{
    $dados = [];
    $erros = [];
    foreach (IND_ENTIDADES[$entidade]['campos'] as $campo => $def) {
        $v = $bruto[$campo] ?? null;
        $vazio = $v === null || (is_string($v) && trim($v) === '');
        if ($vazio) {
            if (!empty($def['req'])) {
                $erros[] = $def['rotulo'] . ' é obrigatório.';
            }
            $dados[$campo] = match (true) {
                $def['tipo'] === 'bool' => 0,
                str_starts_with($def['tipo'], 'str') => '',
                $def['tipo'] === 'dec' && empty($def['nulo']) => 0.0,
                default => null,
            };
            continue;
        }
        $txt = is_string($v) ? trim($v) : $v;
        switch (true) {
            case $def['tipo'] === 'int':
                $x = is_int($txt) ? $txt : indParseInt((string) $txt);
                if ($x === false) {
                    $erros[] = $def['rotulo'] . ' não é um número inteiro: "' . mb_substr((string) $txt, 0, 40) . '".';
                }
                $dados[$campo] = $x === false ? null : $x;
                break;
            case $def['tipo'] === 'dec':
                $x = is_float($txt) || is_int($txt) ? (float) $txt : indParseDecimal((string) $txt);
                if ($x === false) {
                    $erros[] = $def['rotulo'] . ' não é um valor: "' . mb_substr((string) $txt, 0, 40) . '".';
                }
                $dados[$campo] = $x === false ? null : $x;
                break;
            case $def['tipo'] === 'date':
                $x = indParseData((string) $txt);
                if ($x === false) {
                    $erros[] = $def['rotulo'] . ' não é uma data (use dd/mm/aaaa): "' . mb_substr((string) $txt, 0, 40) . '".';
                }
                $dados[$campo] = $x === false ? null : $x;
                break;
            case $def['tipo'] === 'bool':
                $dados[$campo] = in_array(mb_strtolower((string) $txt), ['1', 's', 'sim', 'y', 'yes', 'true', 'bloqueado'], true) ? 1 : 0;
                break;
            case $def['tipo'] === 'sit':
                $x = indNormalizarSituacao((string) $txt);
                if ($x === null) {
                    $erros[] = 'Situação desconhecida: "' . mb_substr((string) $txt, 0, 40) . '" (use aberto, ganho, perdido ou encerrado sem resultado).';
                }
                $dados[$campo] = $x;
                break;
            default:   // str:N
                $max = (int) substr($def['tipo'], 4);
                $dados[$campo] = mb_substr(preg_replace('/\s+/u', ' ', (string) $txt), 0, $max);
        }
    }
    // Campos calculados que a fonte pode trazer prontos
    if ($entidade === 'negocios') {
        $dados['etapa_tipo'] = isset($bruto['etapa_tipo']) && in_array($bruto['etapa_tipo'], ['G', 'P', ''], true)
            ? $bruto['etapa_tipo'] : indTipoEtapa((string) $dados['etapa']);
        $calc = indSituacao($dados['data_fim'], $dados['etapa_tipo']);
        if ($dados['situacao'] === null) {
            $dados['situacao'] = $calc;
        }
        if ($dados['situacao'] === 'aberto' && $dados['data_fim'] !== null) {
            $erros[] = 'Situação "aberto" com data de encerramento preenchida.';
        }
        if ($dados['situacao'] !== 'aberto' && $dados['data_fim'] === null) {
            $erros[] = 'Situação "' . $dados['situacao'] . '" sem data de encerramento.';
        }
        if ($dados['ultima_interacao'] === null) {
            $dados['ultima_interacao'] = $dados['data_inicio'];   // sem interação: vale a abertura
        }
    }
    if ($entidade === 'pedidos') {
        $dados['operacao'] = strtoupper((string) $dados['operacao']);
    }
    return [$dados, $erros];
}

/**
 * Grava uma carga. $lotes = [entidade => [nº da linha => [campo => valor]]].
 * $meta = ['fonte' => 'yzidro'|'csv', 'arquivo' => '', 'usu' => int].
 * Devolve ['ok', 'imp_id', 'lidos', 'gravados', 'novos', 'alterados', 'etapas', 'erros' => [[entidade, linha, texto]], 'mensagem'].
 */
function indGravarCarga(PDO $pdo, array $lotes, array $meta): array
{
    $inicio = indAgora();
    $entidades = array_values(array_filter(IND_ORDEM_GRAVACAO, fn($e) => isset($lotes[$e])));
    $pdo->prepare('INSERT INTO COM_IMPORTACOES (FONTE, ENTIDADES, ARQUIVO, INICIO, STATUS, USU_CODIGO) VALUES (?, ?, ?, ?, ?, ?)')
        ->execute([$meta['fonte'] ?? '', implode(',', $entidades), mb_substr((string) ($meta['arquivo'] ?? ''), 0, 200), $inicio, 'rodando', (int) ($meta['usu'] ?? 0)]);
    $impId = (int) $pdo->lastInsertId();

    $res = ['ok' => false, 'imp_id' => $impId, 'lidos' => 0, 'gravados' => 0, 'novos' => 0, 'alterados' => 0,
            'etapas' => 0, 'erros' => [], 'mensagem' => '', 'por_entidade' => []];

    // 1) Confere tudo antes de gravar
    $limpos = [];
    foreach ($entidades as $ent) {
        $chaves = [];
        foreach ($lotes[$ent] as $linha => $bruto) {
            $res['lidos']++;
            [$d, $erros] = indNormalizarLinha($ent, $bruto);
            $k = implode('|', array_map(fn($c) => (string) $d[$c], IND_ENTIDADES[$ent]['chave']));
            if (!$erros && isset($chaves[$k])) {
                $erros[] = 'Registro repetido no arquivo (mesma chave da linha ' . $chaves[$k] . ').';
            }
            $chaves[$k] = $linha;
            foreach ($erros as $e) {
                $res['erros'][] = [$ent, $linha, $e];
            }
            $limpos[$ent][$linha] = $d;
        }
    }

    if ($res['erros']) {
        $res['mensagem'] = count($res['erros']) . ' problema(s) encontrado(s). Nada foi gravado.';
        indFecharImportacao($pdo, $impId, 'erro', $res);
        return $res;
    }
    if ($res['lidos'] === 0) {
        $res['mensagem'] = 'Nenhuma linha para importar.';
        indFecharImportacao($pdo, $impId, 'erro', $res);
        return $res;
    }

    // 2) Grava numa transação só
    $agora = indAgora();
    try {
        $pdo->beginTransaction();
        foreach ($entidades as $ent) {
            $r = indGravarEntidade($pdo, $ent, $limpos[$ent] ?? [], $impId, $agora);
            $res['por_entidade'][$ent] = $r;
            $res['gravados']  += $r['gravados'];
            $res['novos']     += $r['novos'];
            $res['alterados'] += $r['alterados'];
            $res['etapas']    += $r['etapas'];
        }
        $pdo->commit();
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('[INDICADORES] carga ' . $impId . ': ' . $ex->getMessage());
        $res['gravados'] = $res['novos'] = $res['alterados'] = $res['etapas'] = 0;
        $res['mensagem'] = 'A gravação falhou e a carga foi desfeita: ' . mb_substr($ex->getMessage(), 0, 300);
        indFecharImportacao($pdo, $impId, 'erro', $res);
        return $res;
    }

    $res['ok'] = true;
    $res['mensagem'] = $res['gravados'] . ' registro(s) gravado(s): ' . $res['novos'] . ' novo(s), '
        . $res['alterados'] . ' já existente(s) atualizado(s)' . ($res['etapas'] ? ', ' . $res['etapas'] . ' mudança(s) de etapa' : '') . '.';
    indFecharImportacao($pdo, $impId, 'ok', $res);
    return $res;
}

function indFecharImportacao(PDO $pdo, int $impId, string $status, array $res): void
{
    $detalhe = json_encode([
        'erros' => array_slice($res['erros'], 0, 500),
        'por_entidade' => $res['por_entidade'],
        'novos' => $res['novos'], 'alterados' => $res['alterados'], 'etapas' => $res['etapas'],
    ], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    $pdo->prepare('UPDATE COM_IMPORTACOES SET FIM = ?, LIDOS = ?, GRAVADOS = ?, ERROS = ?, STATUS = ?, MENSAGEM = ?, DETALHE = ? WHERE IMP_ID = ?')
        ->execute([indAgora(), $res['lidos'], $res['gravados'], count($res['erros']), $status, mb_substr($res['mensagem'], 0, 500), $detalhe, $impId]);
}

/** Upsert de uma entidade. Para negócios, também o representante e o histórico de etapas. */
function indGravarEntidade(PDO $pdo, string $ent, array $linhas, int $impId, string $agora): array
{
    $def = IND_ENTIDADES[$ent];
    $r = ['gravados' => 0, 'novos' => 0, 'alterados' => 0, 'etapas' => 0];
    if (!$linhas) {
        return $r;
    }

    $campos = array_keys($def['campos']);
    $cols = array_map(fn($c) => $def['campos'][$c]['col'], $campos);
    if ($ent === 'negocios') {
        $campos[] = 'etapa_tipo';
        $cols[] = 'ETAPA_TIPO';
    }
    $temAtualizado = $ent !== 'pedido_itens' && $ent !== 'empresas';
    $extra = ['IMP_ID'];
    if ($temAtualizado) {
        $extra[] = 'ATUALIZADO_EM';
    }
    if ($ent === 'empresas') {
        $extra = [];
    }
    $todas = array_merge($cols, $extra);
    $chaveCols = array_map(fn($c) => $def['campos'][$c]['col'], $def['chave']);
    $upd = array_map(fn($c) => "`$c` = VALUES(`$c`)", array_diff($todas, $chaveCols));
    $sql = 'INSERT INTO `' . $def['tabela'] . '` (`' . implode('`, `', $todas) . '`) VALUES ('
         . implode(', ', array_fill(0, count($todas), '?')) . ') ON DUPLICATE KEY UPDATE ' . implode(', ', $upd);
    $st = $pdo->prepare($sql);

    // Negócios: etapa gravada antes desta carga e representante pelo usuário do Yzidro
    $etapasAntes = [];
    $repPorUsu = [];
    $hist = null;
    if ($ent === 'negocios') {
        foreach ($pdo->query('SELECT PPC_CODIGO, EPP_CODIGO, ETAPA FROM CRM_NEGOCIOS') as $l) {
            $etapasAntes[(int) $l['PPC_CODIGO']] = [$l['EPP_CODIGO'] === null ? null : (int) $l['EPP_CODIGO'], (string) $l['ETAPA']];
        }
        foreach ($pdo->query('SELECT RE_CODIGO, USU_CODIGO_ERP FROM COM_VENDEDORES WHERE USU_CODIGO_ERP IS NOT NULL ORDER BY BLOQUEADO DESC, RE_CODIGO') as $l) {
            $repPorUsu[(int) $l['USU_CODIGO_ERP']] = (int) $l['RE_CODIGO'];   // não bloqueado prevalece (vem por último)
        }
        $hist = $pdo->prepare('INSERT INTO CRM_ETAPAS_HISTORICO (PPC_CODIGO, EPP_ANTERIOR, ETAPA_ANTERIOR, EPP_NOVA, ETAPA_NOVA, DETECTADO_EM, IMP_ID) VALUES (?, ?, ?, ?, ?, ?, ?)');
    }

    foreach ($linhas as $d) {
        if ($ent === 'negocios') {
            if ($d['re_codigo'] === null && $d['usu_codigo'] !== null) {
                $d['re_codigo'] = $repPorUsu[$d['usu_codigo']] ?? null;
            }
            $ppc = (int) $d['ppc_codigo'];
            if (isset($etapasAntes[$ppc]) && indEtapaMudou($etapasAntes[$ppc], $d['epp_codigo'], (string) $d['etapa'])) {
                $hist->execute([$ppc, $etapasAntes[$ppc][0], $etapasAntes[$ppc][1], $d['epp_codigo'], $d['etapa'], $agora, $impId]);
                $r['etapas']++;
            }
        }
        $vals = array_map(fn($c) => is_bool($d[$c] ?? null) ? (int) $d[$c] : ($d[$c] ?? null), $campos);
        if ($ent !== 'empresas') {
            $vals[] = $impId;
        }
        if ($temAtualizado) {
            $vals[] = $agora;
        }
        $st->execute($vals);
        $n = $st->rowCount();   // 1 = novo, 2 = já existia (IMP_ID sempre muda, então nunca 0)
        $r['gravados']++;
        if ($n === 1) {
            $r['novos']++;
        } elseif ($n === 2) {
            $r['alterados']++;
        }
    }
    return $r;
}

/** A etapa mudou? Compara o código; sem código dos dois lados, o nome. */
function indEtapaMudou(array $antes, ?int $eppNovo, string $etapaNova): bool
{
    [$eppAntes, $etapaAntes] = $antes;
    if ($eppAntes !== null && $eppNovo !== null) {
        return $eppAntes !== $eppNovo;
    }
    return mb_strtoupper(trim($etapaAntes)) !== mb_strtoupper(trim($etapaNova));
}

/** Última carga concluída: ['fim' => 'Y-m-d H:i:s', 'fonte' => ...] ou null. */
function indUltimaAtualizacao(PDO $pdo): ?array
{
    try {
        $l = $pdo->query("SELECT FIM, FONTE FROM COM_IMPORTACOES WHERE STATUS = 'ok' ORDER BY FIM DESC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
        return $l ? ['fim' => (string) $l['FIM'], 'fonte' => (string) $l['FONTE']] : null;
    } catch (Throwable) {
        return null;   // tabela ainda não criada
    }
}
