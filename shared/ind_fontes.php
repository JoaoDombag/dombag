<?php
declare(strict_types=1);

// ══════════════════════════════════════════════════════════════════════════════
//  DOMBAG — Indicadores Comerciais: fontes de dados
//
//  Uma fonte só lê e devolve linhas no formato de IND_ENTIDADES
//  (shared/ind_gravacao.php): [entidade => [nº da linha => [campo => valor]]].
//  Quem grava é indGravarCarga. Para trocar de fonte (API, outro banco), basta
//  uma função nova que devolva o mesmo formato.
//
//    indFonteYzidro  banco do Yzidro (PostgreSQL, usuário só de consulta)
//    indFonteCsv     arquivo CSV com o mapeamento de colunas escolhido na tela
// ══════════════════════════════════════════════════════════════════════════════

require_once __DIR__ . '/ind_gravacao.php';

const IND_YZIDRO_PEDIDOS_DESDE = '2025-01-01';

function indPgLinhas($pg, string $sql, array $params = []): array
{
    $r = @pg_query_params($pg, $sql, $params);
    if (!$r) {
        throw new RuntimeException('Consulta ao Yzidro falhou: ' . pg_last_error($pg));
    }
    $l = pg_fetch_all($r) ?: [];
    pg_free_result($r);
    return $l;
}

/** Numera as linhas a partir de 1 (a "linha" mostrada nos erros). */
function indNumerar(array $linhas): array
{
    return $linhas ? array_combine(range(1, count($linhas)), $linhas) : [];
}

/**
 * Lê do Yzidro empresas, vendedores, clientes, negócios e pedidos (desde $desde).
 * Só SELECT. Mesmas regras da consulta de prospecções do MCP do Yzidro:
 * última interação = data do último item do negócio, ou a abertura sem item;
 * empresa do negócio = empresa do funcionário do usuário responsável.
 */
function indFonteYzidro($pg, string $desde = IND_YZIDRO_PEDIDOS_DESDE): array
{
    $lotes = [];

    $lotes['empresas'] = indNumerar(indPgLinhas($pg, "
        SELECT EMP_CODIGO AS emp_codigo, TRIM(COALESCE(NULLIF(EMP_NOME, ''), EMP_NOMEFANTASIA)) AS nome
          FROM EMPRESA ORDER BY EMP_CODIGO"));

    $lotes['vendedores'] = indNumerar(indPgLinhas($pg, "
        SELECT RE_CODIGO AS re_codigo, TRIM(RE_NOME) AS nome, USU_CODIGO AS usu_codigo_erp,
               CASE WHEN RE_BLOQUEIO = 'Y' THEN '1' ELSE '0' END AS bloqueado
          FROM REPRESENTANTES ORDER BY RE_CODIGO"));

    $lotes['clientes'] = indNumerar(indPgLinhas($pg, "
        SELECT C.CLI_CODIGO AS cli_codigo, TRIM(C.CLI_NOME) AS nome, TRIM(COALESCE(C.CLI_NOME_FANTASIA, '')) AS fantasia,
               CASE COALESCE(C.CLI_BLOQUEIO, 'N') WHEN 'N' THEN 'ativo' WHEN 'A' THEN 'com aviso' ELSE 'bloqueado' END AS status,
               LEFT(TRIM(COALESCE(ES.DESCRICAO, '')), 2) AS uf, TRIM(COALESCE(CI.CI_DESCRICAO, C.CLI_CIDADE, '')) AS cidade,
               TRIM(COALESCE(RG.RE_DESCRICAO, '')) AS regiao, TRIM(COALESCE(SG.SGC_DESCRICAO, '')) AS segmento,
               C.RE_CODIGO AS re_codigo, TRIM(COALESCE(R.RE_NOME, '')) AS representante,
               C.CLI_DATA_INC::date AS data_cadastro
          FROM CLIENTES C
          LEFT JOIN CIDADE CI ON CI.CI_CODIGO = C.CI_CODIGO_PK
          LEFT JOIN ESTADO ES ON ES.ES_CODIGO = CI.ES_CODIGO
          LEFT JOIN REGIAO RG ON RG.RE_CODIGO = C.REG_CODIGO
          LEFT JOIN SEGMENTO_CLIENTE SG ON SG.SGC_CODIGO = C.SGC_CODIGO
          LEFT JOIN REPRESENTANTES R ON R.RE_CODIGO = C.RE_CODIGO
         ORDER BY C.CLI_CODIGO"));

    $neg = indPgLinhas($pg, "
        SELECT P.PPC_CODIGO AS ppc_codigo, F.EMP_CODIGO AS emp_codigo, NULLIF(P.CLI_CODIGO, 0) AS cli_codigo,
               TRIM(COALESCE(C.CLI_NOME, '')) AS cli_nome, P.CON_CODIGO AS contato_id, TRIM(COALESCE(CT.CON_NOME, '')) AS contato,
               P.FUN_CODIGO AS funil_id, TRIM(COALESCE(FN.FUN_DESCRICAO, '')) AS funil,
               P.EPP_CODIGO AS epp_codigo, TRIM(COALESCE(E.EPP_DESCRICAO, '')) AS etapa,
               COALESCE(E.EPP_ETAPA_PERDA, 'N') AS epp_perda, COALESCE(E.EPP_CLASSIFICACAO, '') AS epp_classificacao,
               P.PPC_PROSPECCAO_INICIO AS data_inicio, P.PPC_PROSPECCAO_FIM AS data_fim, P.PPC_RETORNO AS retorno,
               COALESCE(I.ULTIMA, P.PPC_PROSPECCAO_INICIO) AS ultima_interacao,
               P.USU_CODIGO AS usu_codigo, TRIM(COALESCE(F.FU_NOME, U.USU_LOGIN, '')) AS usuario,
               CASE WHEN P.PPC_VALOR_PRODUTO IS NULL AND P.PPC_VALOR_SERVICO IS NULL THEN NULL
                    ELSE COALESCE(P.PPC_VALOR_PRODUTO, 0) + COALESCE(P.PPC_VALOR_SERVICO, 0) END AS valor,
               TRIM(COALESCE(M.MPP_DESCRICAO, '')) AS motivo_perda, NULLIF(P.VEN_COD_PEDIDO, 0) AS ven_cod_pedido
          FROM PROSPECCAO P
          LEFT JOIN (SELECT PPC_CODIGO, MAX(IPP_DATA) AS ULTIMA FROM PROSPECCAO_ITENS GROUP BY PPC_CODIGO) I ON I.PPC_CODIGO = P.PPC_CODIGO
          LEFT JOIN PROSPECCAO_ETAPAS E ON E.EPP_CODIGO = P.EPP_CODIGO
          LEFT JOIN FUNIL FN ON FN.FUN_CODIGO = P.FUN_CODIGO
          LEFT JOIN CLIENTES C ON C.CLI_CODIGO = P.CLI_CODIGO
          LEFT JOIN CONTATOS CT ON CT.CON_CODIGO = P.CON_CODIGO
          LEFT JOIN USUARIO U ON U.USU_CODIGO = P.USU_CODIGO
          LEFT JOIN FUNCIONARIO F ON F.FU_CODIGO = U.FU_CODIGO
          LEFT JOIN MOTIVO_PERDA_PROSPECCAO M ON M.MPP_CODIGO = P.MPP_CODIGO
         ORDER BY P.PPC_CODIGO");
    foreach ($neg as &$n) {
        $n['etapa_tipo'] = indTipoEtapa((string) $n['etapa'], (string) $n['epp_perda'], (string) $n['epp_classificacao']);
        unset($n['epp_perda'], $n['epp_classificacao']);
    }
    unset($n);
    $lotes['negocios'] = indNumerar($neg);

    $lotes['pedidos'] = indNumerar(indPgLinhas($pg, "
        SELECT V.EMP_CODIGO AS emp_codigo, V.VEN_COD_PEDIDO AS ped_numero, NULLIF(V.CLI_CODIGO, 0) AS cli_codigo,
               NULLIF(V.RE_CODIGO, 0) AS re_codigo, TRIM(COALESCE(R.RE_NOME, '')) AS representante,
               V.VEN_DATA::date AS emissao,
               CASE WHEN V.EST_CODIGO = 14 THEN COALESCE(V.VEN_DATA_HORA_FATURAMENTO, V.DATA_FINALIZA)::date END AS faturamento,
               V.EST_CODIGO AS status, COALESCE(V.VEN_STATUS, '') AS operacao,
               COALESCE(V.VEN_TOTAL, 0) AS valor, COALESCE(V.VEN_DESCONTO, 0) AS desconto,
               LEFT(TRIM(COALESCE(V.VEN_MOTIVO_RECUSA_ORCAMENTO::text, '')), 300) AS motivo_recusa
          FROM VENDAS V
          LEFT JOIN REPRESENTANTES R ON R.RE_CODIGO = V.RE_CODIGO
         WHERE V.VEN_DATA >= $1::date AND V.EMP_CODIGO IS NOT NULL AND V.VEN_DATA IS NOT NULL AND V.EST_CODIGO IS NOT NULL
         ORDER BY V.EMP_CODIGO, V.VEN_COD_PEDIDO", [$desde]));

    return $lotes;
}

// ── CSV ───────────────────────────────────────────────────────────────────────

const IND_CSV_MAX_BYTES  = 15 * 1024 * 1024;
const IND_CSV_MAX_LINHAS = 200000;

/**
 * Pasta dos CSVs enviados: fora do repositório e da pasta do site (em produção,
 * ~/dombag_privado/importacoes), ao lado do dombag.env.php. Pode ser trocada
 * por DOMBAG_PRIVADO_DIR no dombag.env.php.
 */
function indPastaCsv(): string
{
    $base = dombagEnv('DOMBAG_PRIVADO_DIR') ?: dirname(__DIR__, 2) . '/dombag_privado';
    $dir = rtrim($base, '/\\') . '/importacoes';
    if (!is_dir($dir) && !@mkdir($dir, 0700, true) && !is_dir($dir)) {
        throw new RuntimeException('Não foi possível criar a pasta privada dos arquivos de importação.');
    }
    $ht = dirname($dir) . '/.htaccess';
    if (!is_file($ht)) {
        @file_put_contents($ht, "Require all denied\nDeny from all\n");   // se um dia cair dentro de uma pasta pública
    }
    return $dir;
}

/**
 * Confere o arquivo enviado ($_FILES[...]) e guarda na pasta privada.
 * Devolve o nome interno (aleatório). Lança exceção com texto para a tela.
 */
function indGuardarUpload(array $f): string
{
    if (($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        throw new RuntimeException(($f['error'] ?? 0) === UPLOAD_ERR_INI_SIZE || ($f['error'] ?? 0) === UPLOAD_ERR_FORM_SIZE
            ? 'Arquivo grande demais.' : 'Escolha um arquivo CSV.');
    }
    if (!is_uploaded_file((string) $f['tmp_name']) && PHP_SAPI !== 'cli') {
        throw new RuntimeException('Envio inválido.');
    }
    $ext = strtolower(pathinfo((string) $f['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, ['csv', 'txt'], true)) {
        throw new RuntimeException('Envie um arquivo .csv (no Excel: Salvar como → CSV).');
    }
    $tam = (int) filesize((string) $f['tmp_name']);
    if ($tam <= 0 || $tam > IND_CSV_MAX_BYTES) {
        throw new RuntimeException('O arquivo precisa ter até ' . (IND_CSV_MAX_BYTES / 1024 / 1024) . ' MB.');
    }
    $amostra = (string) file_get_contents((string) $f['tmp_name'], false, null, 0, 65536);
    if (str_contains($amostra, "\0") || preg_match('/^(PK\x03\x04|%PDF|\xD0\xCF\x11\xE0)/', $amostra)) {
        throw new RuntimeException('Isso não é um CSV de texto (planilha .xlsx ou PDF?). Salve como CSV e envie de novo.');
    }
    if (function_exists('finfo_open')) {
        $mime = (string) finfo_file(finfo_open(FILEINFO_MIME_TYPE), (string) $f['tmp_name']);
        if ($mime !== '' && !str_starts_with($mime, 'text/') && !in_array($mime, ['application/csv', 'application/vnd.ms-excel', 'application/octet-stream'], true)) {
            throw new RuntimeException('Tipo de arquivo não aceito (' . $mime . ').');
        }
    }
    $nome = bin2hex(random_bytes(16)) . '.csv';
    $destino = indPastaCsv() . '/' . $nome;
    $ok = PHP_SAPI === 'cli' ? copy((string) $f['tmp_name'], $destino) : move_uploaded_file((string) $f['tmp_name'], $destino);
    if (!$ok) {
        throw new RuntimeException('Não foi possível guardar o arquivo.');
    }
    @chmod($destino, 0600);
    return $nome;
}

/** Caminho de um CSV guardado; recusa qualquer nome que não seja o gerado por indGuardarUpload. */
function indCaminhoCsv(string $nome): string
{
    if (!preg_match('/^[a-f0-9]{32}\.csv$/', $nome)) {
        throw new RuntimeException('Arquivo inválido.');
    }
    $c = indPastaCsv() . '/' . $nome;
    if (!is_file($c)) {
        throw new RuntimeException('O arquivo não está mais disponível. Envie de novo.');
    }
    return $c;
}

/** Lê o CSV: ['cabecalho' => [...], 'linhas' => [nº da linha no arquivo => [células]], 'delimitador']. */
function indLerCsv(string $caminho, ?int $limite = null): array
{
    $texto = indParaUtf8((string) file_get_contents($caminho));
    $texto = str_replace(["\r\n", "\r"], "\n", $texto);
    $prim = strtok($texto, "\n");
    $delim = indCsvDelimitador((string) $prim);
    $h = fopen('php://memory', 'r+');
    fwrite($h, $texto);
    rewind($h);
    $cab = fgetcsv($h, 0, $delim, '"', '');
    if (!$cab || (count($cab) === 1 && trim((string) $cab[0]) === '')) {
        fclose($h);
        throw new RuntimeException('O arquivo está vazio.');
    }
    $cab = array_map(fn($c) => trim((string) $c), $cab);
    $linhas = [];
    $n = 1;
    while (($l = fgetcsv($h, 0, $delim, '"', '')) !== false) {
        $n++;
        if ($l === [null] || (count($l) === 1 && trim((string) $l[0]) === '')) {
            continue;   // linha em branco
        }
        $linhas[$n] = $l;
        if (count($linhas) > IND_CSV_MAX_LINHAS) {
            fclose($h);
            throw new RuntimeException('O arquivo tem mais de ' . number_format(IND_CSV_MAX_LINHAS, 0, ',', '.') . ' linhas. Divida em partes.');
        }
        if ($limite !== null && count($linhas) >= $limite) {
            break;
        }
    }
    fclose($h);
    return ['cabecalho' => $cab, 'linhas' => $linhas, 'delimitador' => $delim];
}

/**
 * Fonte CSV: aplica o mapeamento [campo => índice da coluna] às linhas.
 * Devolve [entidade => [nº da linha => [campo => texto]]].
 */
function indFonteCsv(string $caminho, string $entidade, array $mapa): array
{
    if (!isset(IND_ENTIDADES[$entidade])) {
        throw new RuntimeException('Tipo de dado inválido.');
    }
    $csv = indLerCsv($caminho);
    $saida = [];
    foreach ($csv['linhas'] as $n => $cel) {
        $linha = [];
        foreach ($mapa as $campo => $i) {
            if (isset(IND_ENTIDADES[$entidade]['campos'][$campo]) && $i !== null && $i !== '') {
                $linha[$campo] = $cel[(int) $i] ?? '';
            }
        }
        $saida[$n] = $linha;
    }
    return [$entidade => $saida];
}
