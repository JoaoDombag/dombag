<?php
declare(strict_types=1);

// ══════════════════════════════════════════════════════════════
//  DOMBAG — Dados do BI de Eficiência da Produção (OEE)
//  Fonte: PostgreSQL ERP Yzidro (somente leitura) + metas locais (MySQL).
//
//  OEE = Disponibilidade × Desempenho × Qualidade, por atividade:
//    Disponibilidade = produzindo ÷ (produzindo + setup + pausas com motivo)
//                      (OP_ITENS_ATIVIDADES_LOGS: EP, S e P)
//    Desempenho      = produzido ÷ (horas produzindo × ritmo da meta)
//                      A meta é DIÁRIA e POR PESSOA (peças que uma pessoa deve
//                      fazer num dia naquela atividade), cadastrada na própria
//                      tela (PARAMETROS 'oee_meta_dia_atp_<código>'). O ritmo é
//                      meta diária ÷ jornada (PARAMETROS 'oee_jornada_horas',
//                      padrão 8,8 h = 44 h semanais): quem trabalhou meio dia é
//                      comparado com meia meta. Atividade sem meta fica fora do OEE.
//    Qualidade       = (produzido − peças com defeito) ÷ produzido
//                      O defeito é lançado na Análise, mas o ERP guarda a
//                      atividade que o gerou (OIA_CODIGO → OP_ITENS_ATIVIDADES)
//                      e quem gerou (FU_CODIGO_GEROU): cada defeito pesa na
//                      atividade e na pessoa de origem. Conta por peça (NSU),
//                      corrigida ou não (OEE mede o que saiu bom de primeira),
//                      e entra no período pela data do primeiro defeito.
//
//  Tempo: cada trecho do log é cortado na meia-noite do dia em que começou
//  (apontamento esquecido aberto não vira 20 horas). Pausa SEM motivo é
//  intervalo ou fim de turno e não conta; pausa marcada como produtiva no
//  ERP (ex.: Produção acessório) também não conta como parada.
//  O filtro de atividades é feito no navegador: o servidor manda as linhas
//  por período x pessoa x atividade x produto e a tela soma só as marcadas.
//
//  Produto (bag ou sacaria) vem do grupo do PRODUTO apontado, não da atividade:
//  a mesma Análise faz bags e sacarias, com ritmos muito diferentes. Por isso a
//  meta é por atividade E produto (chave '<atp>-BAG' / '<atp>-SACARIA') e a
//  pessoa que fez os dois aparece duas vezes, uma em cada produto.
// ══════════════════════════════════════════════════════════════

require_once __DIR__ . '/producao_tipo.php';

const BEF_META_PREFIXO = 'oee_meta_dia_atp_'; // + <atp>_bag ou <atp>_sacaria
const BEF_TIPOS = [PROD_TIPO_BAG, PROD_TIPO_SACARIA];
const BEF_JORNADA_CHAVE = 'oee_jornada_horas';
const BEF_JORNADA_PADRAO = 8.8; // 44 horas semanais, segunda a sexta
// Sugestão de meta: ritmo da atividade nos últimos 30 dias, se houver dados
// suficientes (com 2 horas de apontamento o ritmo sai torto).
const BEF_SUG_DIAS = 30;
const BEF_SUG_MIN_HORAS = 8;
const BEF_SUG_MIN_APONT = 20;

// ── Jornada de um dia (horas), para transformar a meta diária em ritmo ────────
function befJornada(PDO $pdo): float
{
    try {
        $st = $pdo->prepare('SELECT PAR_VALOR FROM PARAMETROS WHERE PAR_CHAVE = :k');
        $st->execute([':k' => BEF_JORNADA_CHAVE]);
        $v = (float) $st->fetchColumn();
        return $v > 0 && $v <= 24 ? $v : BEF_JORNADA_PADRAO;
    } catch (Throwable) {
        return BEF_JORNADA_PADRAO;
    }
}

function befSalvarJornada(PDO $pdo, float $horas): void
{
    if ($horas <= 0 || $horas > 24) {
        throw new InvalidArgumentException('Jornada deve ficar entre 0 e 24 horas.');
    }
    $pdo->prepare('INSERT INTO PARAMETROS (PAR_CHAVE, PAR_VALOR) VALUES (:k, :v)
                   ON DUPLICATE KEY UPDATE PAR_VALOR = VALUES(PAR_VALOR)')
        ->execute([':k' => BEF_JORNADA_CHAVE, ':v' => (string) round($horas, 4)]);
}

// ── Metas por atividade e produto (peças por pessoa por dia) ─────────────────
// Chave da tela: '<atp>-BAG' ou '<atp>-SACARIA'.
function befChaveMeta(int $atp, string $tipo): string
{
    return $atp . '-' . $tipo;
}

// '7-SACARIA' => [7, 'SACARIA']; chave inválida => null
function befLeChaveMeta(string $k): ?array
{
    if (!preg_match('/^(\d+)-(BAG|SACARIA)$/', $k, $m) || (int) $m[1] <= 0) {
        return null;
    }
    return [(int) $m[1], $m[2]];
}

function befMetas(PDO $pdo): array
{
    $metas = $antigas = [];
    try {
        $st = $pdo->prepare('SELECT PAR_CHAVE, PAR_VALOR FROM PARAMETROS WHERE PAR_CHAVE LIKE :p');
        $st->execute([':p' => BEF_META_PREFIXO . '%']);
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $v = (float) $r['PAR_VALOR'];
            if ($v <= 0 || !preg_match('/^(\d+)(?:_(bag|sacaria))?$/', substr($r['PAR_CHAVE'], strlen(BEF_META_PREFIXO)), $m)) {
                continue;
            }
            if (empty($m[2])) {
                $antigas[(int) $m[1]] = $v; // meta de antes da divisão por produto: vale para bag
            } else {
                $metas[befChaveMeta((int) $m[1], strtoupper($m[2]))] = $v;
            }
        }
    } catch (Throwable) {
        return [];
    }
    foreach ($antigas as $atp => $v) {
        $metas[befChaveMeta($atp, PROD_TIPO_BAG)] ??= $v;
    }
    return $metas;
}

// $metas: '<atp>-<TIPO>' => valor; valor <= 0 apaga a meta.
function befSalvarMetas(PDO $pdo, array $metas): void
{
    $ins = $pdo->prepare('INSERT INTO PARAMETROS (PAR_CHAVE, PAR_VALOR) VALUES (:k, :v)
                          ON DUPLICATE KEY UPDATE PAR_VALOR = VALUES(PAR_VALOR)');
    $del = $pdo->prepare('DELETE FROM PARAMETROS WHERE PAR_CHAVE = :k');
    foreach ($metas as $chave => $valor) {
        $c = befLeChaveMeta((string) $chave);
        if (!$c) {
            continue;
        }
        [$atp, $tipo] = $c;
        if ($tipo === PROD_TIPO_BAG) {
            $del->execute([':k' => BEF_META_PREFIXO . $atp]); // chave antiga, sem produto
        }
        $k = BEF_META_PREFIXO . $atp . '_' . strtolower($tipo);
        $valor = round((float) $valor, 2);
        if ($valor > 0) {
            $ins->execute([':k' => $k, ':v' => (string) $valor]);
        } else {
            $del->execute([':k' => $k]);
        }
    }
}

// Produto do apontamento pelo grupo do produto (sacaria ou, no resto, bag)
function befTipoSql(string $grp): string
{
    return "CASE WHEN {$grp} = " . PROD_GRP_SACARIA . " THEN '" . PROD_TIPO_SACARIA . "' ELSE '" . PROD_TIPO_BAG . "' END";
}

// Duração de um trecho do log, cortada na meia-noite do dia de início.
function befDuracaoSql(string $l = 'L'): string
{
    return "GREATEST(EXTRACT(EPOCH FROM (
                LEAST(COALESCE({$l}.OIAL_DATA_HORA_FIM, LOCALTIMESTAMP),
                      DATE_TRUNC('day', {$l}.OIAL_DATA_HORA_INICIO) + INTERVAL '1 day')
                - {$l}.OIAL_DATA_HORA_INICIO)), 0)";
}

// CTEs APONT (apontamentos do intervalo) e TEMPO (segundos por apontamento).
function befBaseCte(string $ini, string $fim): string
{
    $d = befDuracaoSql('L');
    return "
        WITH APONT AS (
            SELECT A.OIAP_CODIGO, A.FU_CODIGO, A.ATP_CODIGO, A.PRO_CODIGO, A.OIAP_DATA_HORA_INICIO,
                   COALESCE(A.OIAP_QTD_PRODUZIDA, 0) AS QTD, " . befTipoSql('P.GRP_CODIGO') . " AS TIPO
              FROM OP_ITENS_ATIVIDADES_APONTADAS A
              LEFT JOIN PRODUTO P ON P.PRO_CODIGO = A.PRO_CODIGO
             WHERE NOT A.OIAP_EXCLUIDO
               AND TRIM(A.OIAP_STATUS) <> 'C'
               AND A.FU_CODIGO IS NOT NULL
               AND A.OIAP_DATA_HORA_INICIO >= {$ini}::date
               AND A.OIAP_DATA_HORA_INICIO <  {$fim}::date + 1
        ),
        TEMPO AS (
            SELECT L.OIAP_CODIGO
                  ,SUM(CASE WHEN TRIM(L.OIAL_STATUS) = 'EP' THEN {$d} ELSE 0 END) AS SEG_EP
                  ,SUM(CASE WHEN TRIM(L.OIAL_STATUS) = 'S'  THEN {$d} ELSE 0 END) AS SEG_SETUP
                  ,SUM(CASE WHEN TRIM(L.OIAL_STATUS) = 'P' AND L.MPP_CODIGO IS NOT NULL
                             AND COALESCE(M.MPP_PAUSA_PRODUTIVA, 'N') <> 'Y' THEN {$d} ELSE 0 END) AS SEG_PAUSA
              FROM OP_ITENS_ATIVIDADES_LOGS L
              JOIN APONT ON APONT.OIAP_CODIGO = L.OIAP_CODIGO
              LEFT JOIN MOTIVO_PAUSA_PRODUCAO M ON M.MPP_CODIGO = L.MPP_CODIGO
             WHERE NOT L.OIAL_EXCLUIDO
             GROUP BY L.OIAP_CODIGO
        )";
}

function befConsulta($pg, string $sql): array
{
    $res = @pg_query($pg, $sql);
    if (!$res) {
        throw new RuntimeException('Não foi possível consultar a eficiência: ' . pg_last_error($pg));
    }
    $rows = pg_fetch_all($res) ?: [];
    pg_free_result($res);
    return $rows;
}

// Ritmo de cada atividade × produto nos últimos 30 dias (peças por hora produzindo).
// A tela multiplica pela jornada para sugerir a meta diária.
function befSugestoes($pg): array
{
    $ini = pg_escape_literal($pg, date('Y-m-d', strtotime('-' . BEF_SUG_DIAS . ' days')));
    $fim = pg_escape_literal($pg, date('Y-m-d', strtotime('-1 day')));
    $rows = befConsulta($pg, befBaseCte($ini, $fim) . "
        SELECT A.ATP_CODIGO, A.TIPO, SUM(A.QTD) AS QTD, SUM(COALESCE(T.SEG_EP, 0)) AS SEG_EP, COUNT(*) AS APONT
          FROM APONT A
          LEFT JOIN TEMPO T ON T.OIAP_CODIGO = A.OIAP_CODIGO
         GROUP BY 1, 2
    ");
    $sug = [];
    foreach ($rows as $r) {
        $h = (float) $r['seg_ep'] / 3600;
        if ($h >= BEF_SUG_MIN_HORAS && (int) $r['apont'] >= BEF_SUG_MIN_APONT && (float) $r['qtd'] > 0) {
            $sug[befChaveMeta((int) $r['atp_codigo'], $r['tipo'])] = round((float) $r['qtd'] / $h, 1);
        }
    }
    return $sug;
}

// Peças com defeito por período x quem gerou x atividade de origem.
function befDefeitos($pg, string $iniL, string $fimL, string $perSql): array
{
    return befConsulta($pg, "
        WITH DEF AS (
            SELECT COALESCE(NULLIF(TRIM(O.OIAD_NSU), ''), 'ID' || O.OIAD_CODIGO) AS PECA
                  ,O.OIAD_DATA_HORA
                  ,COALESCE(O.FU_CODIGO_GEROU, O.FU_CODIGO_APONTOU) AS FU
                  ,COALESCE(OIA.ATP_CODIGO, A.ATP_CODIGO) AS ATP
                  ,TRIM(DF.DF_PERMITE_CORRECAO) = 'N' AS DESCARTE
                  ,GREATEST(COALESCE(O.OIAD_QUANTIDADE, 1), 1) AS QTD
                  ," . befTipoSql('P.GRP_CODIGO') . " AS TIPO
              FROM OP_ITENS_ATIVIDADES_DEFEITOS O
              JOIN OP_ITENS_ATIVIDADES_APONTADAS A ON A.OIAP_CODIGO = O.OIAP_CODIGO
              LEFT JOIN PRODUTO P ON P.PRO_CODIGO = A.PRO_CODIGO
              JOIN DEFEITOS_FABRICACAO DF ON DF.DF_CODIGO = O.DF_CODIGO
              LEFT JOIN OP_ITENS_ATIVIDADES OIA ON OIA.OIA_CODIGO = O.OIA_CODIGO
             WHERE NOT A.OIAP_EXCLUIDO
               AND O.OIAD_DATA_HORA >= {$iniL}::date
               AND O.OIAD_DATA_HORA <  {$fimL}::date + 1
        ),
        PECAS AS (
            SELECT PECA, FU, ATP, TIPO, MIN(OIAD_DATA_HORA) AS PRIMEIRO, MAX(QTD) AS QTD, BOOL_OR(DESCARTE) AS DESCARTE
              FROM DEF
             GROUP BY PECA, FU, ATP, TIPO
        )
        SELECT " . str_replace('A.OIAP_DATA_HORA_INICIO', 'PRIMEIRO', $perSql) . " AS PER, FU, ATP, TIPO
              ,SUM(QTD) AS PECAS
              ,COALESCE(SUM(QTD) FILTER (WHERE DESCARTE), 0) AS DESCARTADAS
          FROM PECAS
         WHERE FU IS NOT NULL AND ATP IS NOT NULL
         GROUP BY 1, 2, 3, 4
    ");
}

// Um dia, por hora: cada trecho do log é dividido pelas horas que ocupou de fato
// (um apontamento das 7h às 11h vale para 7h, 8h, 9h e 10h, não só para 7h).
// As peças do apontamento são repartidas pelo tempo produzindo em cada hora;
// sem tempo produzindo, ficam na hora de início.
function befLinhasPorHora($pg, string $iniL, string $fimL): array
{
    return befConsulta($pg, befBaseCte($iniL, $fimL) . ",
        TRECHO AS (
            SELECT L.OIAP_CODIGO
                  ,L.OIAL_DATA_HORA_INICIO AS INI
                  ,LEAST(COALESCE(L.OIAL_DATA_HORA_FIM, LOCALTIMESTAMP),
                         DATE_TRUNC('day', L.OIAL_DATA_HORA_INICIO) + INTERVAL '1 day') AS FIM
                  ,CASE WHEN TRIM(L.OIAL_STATUS) = 'EP' THEN 'EP'
                        WHEN TRIM(L.OIAL_STATUS) = 'S'  THEN 'S'
                        WHEN TRIM(L.OIAL_STATUS) = 'P' AND L.MPP_CODIGO IS NOT NULL
                             AND COALESCE(M.MPP_PAUSA_PRODUTIVA, 'N') <> 'Y' THEN 'P' END AS TIPO
              FROM OP_ITENS_ATIVIDADES_LOGS L
              JOIN APONT ON APONT.OIAP_CODIGO = L.OIAP_CODIGO
              LEFT JOIN MOTIVO_PAUSA_PRODUCAO M ON M.MPP_CODIGO = L.MPP_CODIGO
             WHERE NOT L.OIAL_EXCLUIDO
        ),
        HORA AS (
            SELECT T.OIAP_CODIGO, H.H
                  ,SUM(CASE WHEN T.TIPO = 'EP' THEN S.SEG ELSE 0 END) AS SEG_EP
                  ,SUM(CASE WHEN T.TIPO = 'S'  THEN S.SEG ELSE 0 END) AS SEG_SETUP
                  ,SUM(CASE WHEN T.TIPO = 'P'  THEN S.SEG ELSE 0 END) AS SEG_PAUSA
              FROM TRECHO T
              CROSS JOIN LATERAL GENERATE_SERIES(DATE_TRUNC('hour', T.INI), T.FIM - INTERVAL '1 microsecond', INTERVAL '1 hour') AS H(H)
              CROSS JOIN LATERAL (SELECT EXTRACT(EPOCH FROM LEAST(T.FIM, H.H + INTERVAL '1 hour') - GREATEST(T.INI, H.H)) AS SEG) S
             WHERE T.TIPO IS NOT NULL AND T.FIM > T.INI
               AND H.H >= {$iniL}::date AND H.H < {$fimL}::date + 1
             GROUP BY 1, 2
        ),
        PARTE AS (
            SELECT A.OIAP_CODIGO, A.FU_CODIGO, A.ATP_CODIGO, A.TIPO, H.H, H.SEG_EP, H.SEG_SETUP, H.SEG_PAUSA
                  ,CASE WHEN COALESCE(T.SEG_EP, 0) > 0 THEN A.QTD * H.SEG_EP / T.SEG_EP
                        WHEN H.H = DATE_TRUNC('hour', A.OIAP_DATA_HORA_INICIO) THEN A.QTD ELSE 0 END AS QTD
              FROM APONT A
              JOIN HORA H ON H.OIAP_CODIGO = A.OIAP_CODIGO
              LEFT JOIN TEMPO T ON T.OIAP_CODIGO = A.OIAP_CODIGO
            UNION ALL
            -- apontamento sem nenhum log: as peças ficam na hora de início
            SELECT A.OIAP_CODIGO, A.FU_CODIGO, A.ATP_CODIGO, A.TIPO, DATE_TRUNC('hour', A.OIAP_DATA_HORA_INICIO), 0, 0, 0, A.QTD
              FROM APONT A
             WHERE NOT EXISTS (SELECT 1 FROM HORA H WHERE H.OIAP_CODIGO = A.OIAP_CODIGO)
        )
        SELECT TO_CHAR(H, 'HH24') AS PER, FU_CODIGO, ATP_CODIGO, TIPO
              ,SUM(QTD) AS QTD, SUM(SEG_EP) AS SEG_EP, SUM(SEG_SETUP) AS SEG_SETUP, SUM(SEG_PAUSA) AS SEG_PAUSA
              ,COUNT(DISTINCT OIAP_CODIGO) AS APONT
          FROM PARTE
         GROUP BY 1, 2, 3, 4
    ");
}

// Atividade × produto apontados nos últimos 90 dias (linhas da janela de metas)
function befCombinacoes($pg): array
{
    $rows = befConsulta($pg, "
        SELECT DISTINCT A.ATP_CODIGO, " . befTipoSql('P.GRP_CODIGO') . " AS TIPO
          FROM OP_ITENS_ATIVIDADES_APONTADAS A
          LEFT JOIN PRODUTO P ON P.PRO_CODIGO = A.PRO_CODIGO
         WHERE NOT A.OIAP_EXCLUIDO AND A.FU_CODIGO IS NOT NULL
           AND A.OIAP_DATA_HORA_INICIO >= CURRENT_DATE - 90");
    return array_map(static fn ($r) => ['atp' => (int) $r['atp_codigo'], 'tipo' => $r['tipo']], $rows);
}

// Payload completo do BI para o período [ini, fim].
function befPayload($pg, PDO $pdo, string $ini, string $fim): array
{
    $iniL = pg_escape_literal($pg, $ini);
    $fimL = pg_escape_literal($pg, $fim);
    $umDia = $ini === $fim;
    // Um dia: por hora. Vários: por dia.
    $per = $umDia
        ? "TO_CHAR(A.OIAP_DATA_HORA_INICIO, 'HH24')"
        : "TO_CHAR(A.OIAP_DATA_HORA_INICIO::date, 'YYYY-MM-DD')";

    $linhas = $umDia ? befLinhasPorHora($pg, $iniL, $fimL) : befConsulta($pg, befBaseCte($iniL, $fimL) . "
        SELECT {$per} AS PER, A.FU_CODIGO, A.ATP_CODIGO, A.TIPO
              ,SUM(A.QTD)                       AS QTD
              ,SUM(COALESCE(T.SEG_EP, 0))       AS SEG_EP
              ,SUM(COALESCE(T.SEG_SETUP, 0))    AS SEG_SETUP
              ,SUM(COALESCE(T.SEG_PAUSA, 0))    AS SEG_PAUSA
              ,COUNT(*)                         AS APONT
          FROM APONT A
          LEFT JOIN TEMPO T ON T.OIAP_CODIGO = A.OIAP_CODIGO
         GROUP BY 1, 2, 3, 4
    ");
    $defeitos = befDefeitos($pg, $iniL, $fimL, $per);

    // Pausas com motivo, por atividade (o filtro da tela soma só as marcadas)
    $d = befDuracaoSql('L');
    $pausas = befConsulta($pg, befBaseCte($iniL, $fimL) . "
        SELECT A.ATP_CODIGO, L.MPP_CODIGO, TRIM(M.MPP_DESCRICAO) AS MOTIVO
              ,COALESCE(M.MPP_PAUSA_PRODUTIVA, 'N') = 'Y' AS PRODUTIVA
              ,COUNT(*) AS VEZES, SUM({$d}) AS SEG
          FROM OP_ITENS_ATIVIDADES_LOGS L
          JOIN APONT A ON A.OIAP_CODIGO = L.OIAP_CODIGO
          LEFT JOIN MOTIVO_PAUSA_PRODUCAO M ON M.MPP_CODIGO = L.MPP_CODIGO
         WHERE NOT L.OIAL_EXCLUIDO
           AND TRIM(L.OIAL_STATUS) = 'P'
           AND L.MPP_CODIGO IS NOT NULL
         GROUP BY 1, 2, 3, 4
    ");

    // Nomes de pessoas e atividades presentes (apontamentos e defeitos)
    $fus  = array_values(array_unique(array_merge(
        array_map(static fn ($r) => (int) $r['fu_codigo'], $linhas),
        array_map(static fn ($r) => (int) $r['fu'], $defeitos)
    )));
    $atps = array_values(array_unique(array_merge(
        array_map(static fn ($r) => (int) $r['atp_codigo'], $linhas),
        array_map(static fn ($r) => (int) $r['atp'], $defeitos)
    )));
    $pessoas = [];
    if ($fus) {
        foreach (befConsulta($pg, 'SELECT FU_CODIGO, FU_NOME FROM FUNCIONARIO WHERE FU_CODIGO IN (' . implode(',', $fus) . ')') as $r) {
            $pessoas[(int) $r['fu_codigo']] = trim((string) $r['fu_nome']);
        }
    }
    $atividades = [];
    if ($atps) {
        $tipos = befConsulta($pg, "
            SELECT A.ATP_CODIGO, MODE() WITHIN GROUP (ORDER BY P.GRP_CODIGO) AS GRP
              FROM OP_ITENS_ATIVIDADES_APONTADAS A JOIN PRODUTO P ON P.PRO_CODIGO = A.PRO_CODIGO
             WHERE A.ATP_CODIGO IN (" . implode(',', $atps) . ") AND A.OIAP_DATA_HORA_INICIO >= CURRENT_DATE - 90
             GROUP BY 1");
        $grp = array_column($tipos, 'grp', 'atp_codigo');
        foreach (befConsulta($pg, 'SELECT ATP_CODIGO, TRIM(ATP_DESCRICAO) AS ETAPA FROM ATIVIDADE_PRODUCAO WHERE ATP_CODIGO IN (' . implode(',', $atps) . ')') as $r) {
            $atp = (int) $r['atp_codigo'];
            $tipo = match ((int) ($grp[$atp] ?? 0)) {
                PROD_GRP_BAG     => PROD_TIPO_BAG,
                PROD_GRP_SACARIA => PROD_TIPO_SACARIA,
                default          => null,
            };
            $atividades[$atp] = [
                'atp' => $atp, 'etapa' => prodEtapaNome($r['etapa']) ?: ('Atividade ' . $atp),
                'tipo' => $tipo, 'unidade' => $atp === PROD_ATP_BAG_PRONTO ? 'bags analisados' : prodUnidade($tipo),
                'ordem' => prodAtpOrdem($atp),
            ];
        }
    }

    // Eixo do gráfico: todas as horas com apontamento (um dia) ou todos os dias do período
    $periodos = [];
    if ($umDia) {
        $horas = array_map(static fn ($r) => (int) $r['per'], $linhas);
        if ($horas) {
            for ($h = min($horas); $h <= max($horas); $h++) {
                $periodos[] = sprintf('%02d', $h);
            }
        }
    } else {
        for ($t = strtotime($ini); $t <= strtotime($fim); $t += 86400) {
            $periodos[] = date('Y-m-d', $t);
        }
    }

    $num = static fn (array $r, array $campos) => array_map(static fn ($c) => (float) $r[$c], array_combine($campos, $campos));
    return [
        'ini'           => $ini,
        'fim'           => $fim,
        'um_dia'        => $umDia,
        'periodos'      => $periodos,
        'metas'         => (object) befMetas($pdo),   // '<atp>-<TIPO>' => peças por pessoa por dia
        'jornada'       => befJornada($pdo),          // horas por dia
        'atividades'    => (object) $atividades,
        'pessoas'       => (object) $pessoas,
        'linhas'        => array_map(static fn ($r) => [
            'per' => $r['per'], 'fu' => (int) $r['fu_codigo'], 'atp' => (int) $r['atp_codigo'], 'tipo' => $r['tipo'],
        ] + $num($r, ['qtd', 'seg_ep', 'seg_setup', 'seg_pausa', 'apont']), $linhas),
        'defeitos'      => array_map(static fn ($r) => [
            'per' => $r['per'], 'fu' => (int) $r['fu'], 'atp' => (int) $r['atp'], 'tipo' => $r['tipo'],
            'pecas' => (float) $r['pecas'], 'descartadas' => (float) $r['descartadas'],
        ], $defeitos),
        'pausas'        => array_map(static fn ($r) => [
            'atp' => (int) $r['atp_codigo'], 'motivo' => $r['motivo'] ?: ('Motivo ' . $r['mpp_codigo']),
            'produtiva' => in_array($r['produtiva'], ['t', true, 1, '1'], true),
            'vezes' => (int) $r['vezes'], 'seg' => (float) $r['seg'],
        ], $pausas),
        'atualizado_em' => date('H:i:s'),
    ];
}
