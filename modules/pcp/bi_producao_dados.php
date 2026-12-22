<?php
declare(strict_types=1);
require_once __DIR__ . '/producao_tipo.php';
require_once __DIR__ . '/bi_individual_dados.php';
require_once __DIR__ . '/bi_eficiencia_dados.php';
require_once dirname(__DIR__) . '/dashboard/dashboard_dados.php';

// ══════════════════════════════════════════════════════════════════════
//  DOMBAG — Dados do BI da Produção (/pcp/bi), ERP Yzidro somente leitura
//
//  Regras (as mesmas do Dashboard e do Painel de Funcionários):
//   - Bag pronto = Análise (ATP 7) de produto do grupo bag (GRP 6). A Análise
//     também analisa sacaria, que não é bag pronto.
//   - Sacaria pronta = prodProntaSql (Análise ou Corte de sacaria, ou o
//     fechamento da OP enquanto não há Corte apontado).
//   - Ritmo por hora = leituras das peças (OP_ITENS_ATIVIDADES_COMPONENTES),
//     cada leitura é uma peça com a hora em que foi lida. Na Análise de bag
//     a soma das leituras do dia bate com o total apontado.
//   - Parada = pausa com motivo, fora de apontar/corrigir defeito (1 e 2) e
//     das pausas produtivas; pausa sem motivo é intervalo ou fim de turno.
//
//  O painel é feito de blocos (BIP_BLOCOS). Cada bloco diz de quais partes
//  de dados precisa; a atualização só consulta as partes dos blocos ligados.
// ══════════════════════════════════════════════════════════════════════

const BIP_META_MES_CHAVE = 'meta_producao';      // bags no mês (o mesmo do Dashboard)
const BIP_JANELA_DIAS = 21;                      // série de dias e o "último dia com produção"

// Blocos do painel: linha (kpi, meio, baixo), peso na linha, padrão e as partes de dados
const BIP_BLOCOS = [
    'k_hoje'     => ['titulo' => 'Bags hoje x meta do dia',       'linha' => 'kpi',   'peso' => 1, 'padrao' => true,  'partes' => ['pronto']],
    'k_ritmo'    => ['titulo' => 'Ritmo da última hora',          'linha' => 'kpi',   'peso' => 1, 'padrao' => true,  'partes' => ['hora']],
    'k_mes'      => ['titulo' => 'Bags no mês x meta',            'linha' => 'kpi',   'peso' => 1, 'padrao' => true,  'partes' => ['pronto']],
    'k_meta'     => ['titulo' => 'Meta do mês: quanto falta',     'linha' => 'kpi',   'peso' => 1, 'padrao' => true,  'partes' => ['pronto']],
    'k_sacaria'  => ['titulo' => 'Sacarias prontas',              'linha' => 'kpi',   'peso' => 1, 'padrao' => true,  'partes' => ['pronto']],
    'k_agora'    => ['titulo' => 'Produzindo agora',              'linha' => 'kpi',   'peso' => 1, 'padrao' => true,  'partes' => ['agora']],
    'k_defeitos' => ['titulo' => 'Defeitos hoje',                 'linha' => 'kpi',   'peso' => 1, 'padrao' => true,  'partes' => ['defeitos', 'pronto']],
    'hora'       => ['titulo' => 'Ritmo de hoje, hora a hora',    'linha' => 'meio',  'peso' => 7, 'padrao' => true,  'partes' => ['hora']],
    'etapas'     => ['titulo' => 'Etapas hoje',                   'linha' => 'meio',  'peso' => 5, 'padrao' => true,  'partes' => ['etapas']],
    'ops'        => ['titulo' => 'OPs em produção',               'linha' => 'baixo', 'peso' => 5, 'padrao' => true,  'partes' => ['ops']],
    'pessoas'    => ['titulo' => 'Produção por pessoa hoje',      'linha' => 'baixo', 'peso' => 4, 'padrao' => true,  'partes' => ['pessoas']],
    'dias'       => ['titulo' => 'Bags por dia',                  'linha' => 'baixo', 'peso' => 3, 'padrao' => true,  'partes' => ['pronto']],
    'mensal'     => ['titulo' => 'Bags por mês no ano',           'linha' => 'baixo', 'peso' => 3, 'padrao' => false, 'partes' => ['mensal']],
];

// Blocos pedidos pela tela (lista separada por vírgula); vazio = os padrão
function bipBlocosPedidos(?string $lista): array
{
    $pedidos = array_values(array_intersect(array_map('trim', explode(',', (string) $lista)), array_keys(BIP_BLOCOS)));
    if ($pedidos) {
        return $pedidos;
    }
    return array_keys(array_filter(BIP_BLOCOS, static fn ($b) => $b['padrao']));
}

function bipPartes(array $blocos): array
{
    $p = [];
    foreach ($blocos as $b) {
        foreach (BIP_BLOCOS[$b]['partes'] ?? [] as $parte) {
            $p[$parte] = true;
        }
    }
    return array_keys($p);
}

// ── Metas ─────────────────────────────────────────────────────────────────
function bipParametro(PDO $pdo, string $chave): float
{
    try {
        $st = $pdo->prepare('SELECT PAR_VALOR FROM PARAMETROS WHERE PAR_CHAVE = :k');
        $st->execute([':k' => $chave]);
        $v = $st->fetchColumn();
        return $v !== false ? (float) $v : 0.0;
    } catch (Throwable) {
        return 0.0;
    }
}

function bipSalvarParametro(PDO $pdo, string $chave, float $valor): void
{
    $pdo->prepare('INSERT INTO PARAMETROS (PAR_CHAVE, PAR_VALOR) VALUES (:k, :v)
                   ON DUPLICATE KEY UPDATE PAR_VALOR = VALUES(PAR_VALOR)')
        ->execute([':k' => $chave, ':v' => (string) $valor]);
}

// Dias úteis (segunda a sexta) de um mês: total e os que vêm depois de $hoje
function bipDiasUteis(string $hoje): array
{
    $ini = new DateTimeImmutable(substr($hoje, 0, 8) . '01');
    $fim = $ini->modify('last day of this month');
    $total = 0;
    $depois = 0;
    for ($d = $ini; $d <= $fim; $d = $d->modify('+1 day')) {
        if ((int) $d->format('N') <= 5) {
            $total++;
            if ($d->format('Y-m-d') > $hoje) {
                $depois++;
            }
        }
    }
    return ['total' => $total, 'depois' => $depois];
}

// Meta mensal, meta do dia e ritmo por hora. Meta do dia = a meta diária da
// equipe (BI Individual); sem ela, a meta do mês dividida pelos dias úteis.
function bipMetas(PDO $pdo, string $hoje): array
{
    $mes    = bipParametro($pdo, BIP_META_MES_CHAVE);
    $diaCfg = biiFetchMeta($pdo);
    $uteis  = bipDiasUteis($hoje);
    $dia    = $diaCfg > 0 ? $diaCfg : ($mes > 0 && $uteis['total'] > 0 ? round($mes / $uteis['total']) : 0.0);
    $jornada = befJornada($pdo);
    return [
        'mes'         => $mes,
        'dia'         => $dia,
        'dia_origem'  => $diaCfg > 0 ? 'equipe' : ($dia > 0 ? 'mes' : ''),
        'dia_config'  => $diaCfg,
        'jornada'     => $jornada,
        'hora'        => $dia > 0 ? $dia / $jornada : 0.0,
        'uteis_mes'   => $uteis['total'],
        'uteis_depois'=> $uteis['depois'],
    ];
}

// ── Data e hora do ERP (o PHP pode estar em outro fuso) ──────────────────
function bipAgoraErp($pg): array
{
    $r = dashPgAll($pg, "SELECT CURRENT_DATE::text AS hoje, EXTRACT(HOUR FROM LOCALTIMESTAMP)::int AS hora,
                                TO_CHAR(LOCALTIMESTAMP, 'HH24:MI:SS') AS agora");
    return [
        'hoje'  => $r[0]['hoje'] ?? date('Y-m-d'),
        'hora'  => (int) ($r[0]['hora'] ?? date('G')),
        'agora' => $r[0]['agora'] ?? date('H:i:s'),
    ];
}

// ── Peças prontas por dia (bag e sacaria) ─────────────────────────────────
function bipPronto($pg, string $hoje, array $metas): array
{
    $desde = min(substr($hoje, 0, 8) . '01', date('Y-m-d', strtotime($hoje . ' -' . BIP_JANELA_DIAS . ' days')));
    $dias = dashCache('bip_pronto_' . $desde, 15, fn () => dashProntoPorDia($pg, $desde));
    ksort($dias);
    $mesIni = substr($hoje, 0, 8) . '01';

    $bag = static fn (string $d) => (float) ($dias[$d][PROD_TIPO_BAG] ?? 0);
    $sac = static fn (string $d) => (float) ($dias[$d][PROD_TIPO_SACARIA] ?? 0);

    // Último dia com bag pronto antes de hoje: a referência do "ontem"
    $ref = null;
    foreach (array_reverse(array_keys($dias)) as $d) {
        if ($d < $hoje && $bag($d) > 0) {
            $ref = $d;
            break;
        }
    }
    $mesBag = $mesSac = $semHoje = 0.0;
    $trabalhados = 0;
    foreach ($dias as $d => $q) {
        if ($d < $mesIni || $d > $hoje) {
            continue;
        }
        $mesBag += $bag($d);
        $mesSac += $sac($d);
        if ($d < $hoje && $bag($d) > 0) {
            $semHoje += $bag($d);
            $trabalhados++;
        }
    }
    $hojeBag = $bag($hoje);
    $media = $trabalhados > 0 ? $semHoje / $trabalhados : 0.0;
    $hojeUtil = (int) date('N', strtotime($hoje)) <= 5;
    // Projeção: o que já foi feito + hoje (pelo menos a média, se for dia útil) + média nos dias úteis que faltam
    $projecao = $trabalhados > 0
        ? $semHoje + ($hojeUtil ? max($hojeBag, $media) : $hojeBag) + $media * $metas['uteis_depois']
        : 0.0;

    // Série dos últimos dias com produção (sábado e domingo só se produziram)
    $serie = [];
    for ($i = 13; $i >= 0; $i--) {
        $d = date('Y-m-d', strtotime($hoje . " -{$i} days"));
        $util = (int) date('N', strtotime($d)) <= 5;
        if (!$util && $bag($d) <= 0 && $sac($d) <= 0) {
            continue;
        }
        $serie[] = ['dia' => $d, 'bag' => $bag($d), 'sac' => $sac($d)];
    }

    return [
        'hoje_bag'     => $hojeBag,
        'hoje_sac'     => $sac($hoje),
        'ref_dia'      => $ref,
        'ref_bag'      => $ref ? $bag($ref) : 0.0,
        'mes_bag'      => $mesBag,
        'mes_sac'      => $mesSac,
        'media_dia'    => $media,
        'trabalhados'  => $trabalhados,
        'projecao_mes' => round($projecao),
        'serie'        => $serie,
    ];
}

// ── Bags analisados por hora: hoje e o último dia com produção ────────────
function bipHora($pg, string $hoje): array
{
    $rows = dashPgAll($pg, "
        WITH L AS (
            SELECT C.OIAC_DATA_HORA AS T
              FROM OP_ITENS_ATIVIDADES_COMPONENTES C
              JOIN OP_ITENS_ATIVIDADES_APONTADAS A ON A.OIAP_CODIGO = C.OIAP_CODIGO
              JOIN PRODUTO P ON P.PRO_CODIGO = A.PRO_CODIGO
             WHERE A.ATP_CODIGO = " . PROD_ATP_BAG_PRONTO . "
               AND P.GRP_CODIGO = " . PROD_GRP_BAG . "
               AND NOT C.OIAC_EXCLUIDO
               AND NOT A.OIAP_EXCLUIDO
               AND TRIM(A.OIAP_STATUS) <> 'C'
               AND C.OIAC_DATA_HORA >= \$1::date - " . BIP_JANELA_DIAS . "
               AND C.OIAC_DATA_HORA <  \$1::date + 1
        ),
        REF AS (SELECT MAX(T::date) AS D FROM L WHERE T::date < \$1::date)
        SELECT T::date::text AS dia, EXTRACT(HOUR FROM T)::int AS h, COUNT(*) AS n,
               COUNT(*) FILTER (WHERE T >= LOCALTIMESTAMP - interval '1 hour') AS n60
          FROM L
         WHERE T::date = \$1::date OR T::date = (SELECT D FROM REF)
         GROUP BY 1, 2
    ", [$hoje]);
    $hojeH = $refH = [];
    $ref = null;
    $ultimaHora = 0;
    foreach ($rows as $r) {
        if ($r['dia'] === $hoje) {
            $hojeH[(int) $r['h']] = (int) $r['n'];
            $ultimaHora += (int) $r['n60'];
        } else {
            $ref = $r['dia'];
            $refH[(int) $r['h']] = (int) $r['n'];
        }
    }
    return ['hoje' => $hojeH, 'ref' => $refH, 'ref_dia' => $ref, 'ultima_hora' => $ultimaHora];
}

// ── Etapas de hoje (atividade x tipo do produto) e paradas por motivo ─────
function bipEtapas($pg): array
{
    $rows = dashPgAll($pg, "
        SELECT A.ATP_CODIGO AS atp, " . prodTipoGrupoSql('P') . " AS tipo,
               TRIM(ATP.ATP_DESCRICAO) AS etapa,
               COALESCE(SUM(A.OIAP_QTD_PRODUZIDA), 0) AS qtd,
               COUNT(DISTINCT A.FU_CODIGO) AS pessoas,
               COUNT(DISTINCT A.FU_CODIGO) FILTER (WHERE A.OIAP_DATA_HORA_FIM IS NULL) AS agora,
               COUNT(DISTINCT A.PROD_CODIGO) AS ops
          FROM OP_ITENS_ATIVIDADES_APONTADAS A
          JOIN PRODUTO P ON P.PRO_CODIGO = A.PRO_CODIGO
          LEFT JOIN ATIVIDADE_PRODUCAO ATP ON ATP.ATP_CODIGO = A.ATP_CODIGO
         WHERE NOT A.OIAP_EXCLUIDO
           AND TRIM(A.OIAP_STATUS) <> 'C'
           AND A.OIAP_DATA_HORA_INICIO::date = CURRENT_DATE
         GROUP BY 1, 2, 3
    ");
    $hora = dashPgAll($pg, "
        SELECT A.ATP_CODIGO AS atp, " . prodTipoGrupoSql('P') . " AS tipo, COUNT(*) AS n
          FROM OP_ITENS_ATIVIDADES_COMPONENTES C
          JOIN OP_ITENS_ATIVIDADES_APONTADAS A ON A.OIAP_CODIGO = C.OIAP_CODIGO
          JOIN PRODUTO P ON P.PRO_CODIGO = A.PRO_CODIGO
         WHERE NOT C.OIAC_EXCLUIDO
           AND NOT A.OIAP_EXCLUIDO
           AND TRIM(A.OIAP_STATUS) <> 'C'
           AND C.OIAC_DATA_HORA >= LOCALTIMESTAMP - interval '1 hour'
         GROUP BY 1, 2
    ");
    $n60 = [];
    foreach ($hora as $h) {
        $n60[$h['atp'] . '|' . $h['tipo']] = (int) $h['n'];
    }
    $etapas = [];
    foreach ($rows as $r) {
        $atp = (int) $r['atp'];
        $tipo = $r['tipo'];
        $nome = $atp === PROD_ATP_BAG_PRONTO
            ? ($tipo === PROD_TIPO_SACARIA ? 'Análise de sacaria' : 'Análise de bag')
            : prodEtapaNome($r['etapa']);
        $etapas[] = [
            'atp'      => $atp,
            'tipo'     => $tipo,
            'nome'     => $nome !== '' ? $nome : 'Atividade ' . $atp,
            'unidade'  => prodUnidade($tipo),
            'qtd'      => (float) $r['qtd'],
            'pessoas'  => (int) $r['pessoas'],
            'agora'    => (int) $r['agora'],
            'ops'      => (int) $r['ops'],
            'ult_hora' => $n60[$atp . '|' . $tipo] ?? null,
            'pronto'   => $atp === PROD_ATP_BAG_PRONTO && $tipo === PROD_TIPO_BAG,
        ];
    }
    $ordemTipo = [PROD_TIPO_BAG => 0, PROD_TIPO_SACARIA => 1];
    usort($etapas, static fn ($a, $b) => (($ordemTipo[$a['tipo']] ?? 2) <=> ($ordemTipo[$b['tipo']] ?? 2))
        ?: (prodAtpOrdem($a['atp']) <=> prodAtpOrdem($b['atp'])));

    $dur = "GREATEST(LEAST(COALESCE(L.OIAL_DATA_HORA_FIM, LOCALTIMESTAMP), (L.OIAL_DATA_HORA_INICIO::date + 1)::timestamp)
                     - L.OIAL_DATA_HORA_INICIO, interval '0')";
    $paradas = dashPgAll($pg, "
        SELECT COALESCE(NULLIF(TRIM(M.MPP_DESCRICAO), ''), 'Motivo ' || M.MPP_CODIGO) AS motivo,
               SUM(EXTRACT(EPOCH FROM {$dur})) AS seg, COUNT(*) AS n,
               BOOL_OR(L.OIAL_DATA_HORA_FIM IS NULL) AS aberta
          FROM OP_ITENS_ATIVIDADES_LOGS L
          JOIN MOTIVO_PAUSA_PRODUCAO M ON M.MPP_CODIGO = L.MPP_CODIGO
          JOIN OP_ITENS_ATIVIDADES_APONTADAS A ON A.OIAP_CODIGO = L.OIAP_CODIGO
         WHERE NOT L.OIAL_EXCLUIDO
           AND NOT A.OIAP_EXCLUIDO
           AND TRIM(A.OIAP_STATUS) <> 'C'
           AND TRIM(L.OIAL_STATUS) = 'P'
           AND L.MPP_CODIGO NOT IN (1, 2)
           AND COALESCE(TRIM(M.MPP_PAUSA_PRODUTIVA), 'N') <> 'Y'
           AND L.OIAL_DATA_HORA_INICIO::date = CURRENT_DATE
         GROUP BY 1
         ORDER BY 2 DESC
    ");
    return [
        'lista'   => $etapas,
        'paradas' => array_map(static fn ($p) => [
            'motivo' => prodEtapaNome($p['motivo']),
            'seg'    => (float) $p['seg'],
            'n'      => (int) $p['n'],
            'aberta' => in_array($p['aberta'], ['t', true, 1, '1'], true),
        ], $paradas),
    ];
}

// ── Defeitos lançados hoje em bags (por peça) e pendentes de correção ─────
function bipDefeitos($pg): array
{
    $peca = "COALESCE(NULLIF(TRIM(O.OIAD_NSU), ''), 'ID' || O.OIAD_CODIGO)";
    $base = "FROM OP_ITENS_ATIVIDADES_DEFEITOS O
             JOIN OP_ITENS_ATIVIDADES_APONTADAS A ON A.OIAP_CODIGO = O.OIAP_CODIGO
             JOIN PRODUTO P ON P.PRO_CODIGO = A.PRO_CODIGO
             JOIN DEFEITOS_FABRICACAO DF ON DF.DF_CODIGO = O.DF_CODIGO
            WHERE NOT A.OIAP_EXCLUIDO
              AND P.GRP_CODIGO = " . PROD_GRP_BAG . "
              AND O.OIAD_DATA_HORA::date = CURRENT_DATE";
    $tot = dashPgAll($pg, "SELECT COUNT(DISTINCT {$peca}) AS pecas,
                                  COUNT(DISTINCT {$peca}) FILTER (WHERE O.OIAD_DATA_HORA_CORRECAO_FIM IS NOT NULL) AS corrigidas
                           {$base}");
    $top = dashPgAll($pg, "SELECT TRIM(DF.DF_DESCRICAO) AS defeito, COUNT(DISTINCT {$peca}) AS pecas
                           {$base} GROUP BY 1 ORDER BY 2 DESC LIMIT 3");
    $pend = dashCache('bip_def_pend', 120, fn () => dashDefeitosPendentes($pg));
    return [
        'hoje'       => (int) ($tot[0]['pecas'] ?? 0),
        'corrigidas' => (int) ($tot[0]['corrigidas'] ?? 0),
        'top'        => array_map(static fn ($t) => ['defeito' => prodEtapaNome($t['defeito']), 'pecas' => (int) $t['pecas']], $top),
        'pendentes'  => (float) ($pend['bags'] ?? 0),
        'pend_ops'   => (int) ($pend['ops'] ?? 0),
    ];
}

// ── Pessoas que produziram hoje (o mesmo do BI Individual) ────────────────
function bipPessoas($pg, string $hoje): array
{
    $lista = [];
    foreach (biiFetchProducaoPorFuncionario($pg, $hoje) as $f) {
        $principal = null;
        foreach ($f['atividades'] as $at) {
            if ($principal === null || $at['qtd'] > $principal['qtd']) {
                $principal = $at;
            }
        }
        $lista[] = [
            'fu'       => (int) $f['fu_codigo'],
            'nome'     => $f['nome'],
            'bags'     => (float) $f['bag_pronto'],
            // Quem não analisou bag aparece pela atividade em que mais produziu
            'qtd'      => $f['bag_pronto'] > 0 ? (float) $f['bag_pronto'] : (float) ($principal['qtd'] ?? 0),
            'unidade'  => $f['bag_pronto'] > 0 ? 'bags analisados' : ($principal['unidade'] ?? $f['unidade']),
            'etapa'    => $f['bag_pronto'] > 0 ? 'Análise de bag' : ($principal['etapa'] ?? ''),
            'atp'      => $f['bag_pronto'] > 0 ? PROD_ATP_BAG_PRONTO : (int) ($principal['atp'] ?? 0),
            'etapas'   => count($f['atividades']),
            'agora'    => (bool) $f['em_producao'],
        ];
    }
    usort($lista, static fn ($a, $b) => ($b['bags'] <=> $a['bags']) ?: ($b['qtd'] <=> $a['qtd']) ?: strcmp($a['nome'], $b['nome']));
    return $lista;
}

// ── Bags por mês no ano ───────────────────────────────────────────────────
function bipMensal($pg, string $hoje): array
{
    $rows = dashPgAll($pg, "
        SELECT EXTRACT(MONTH FROM A.OIAP_DATA_HORA_INICIO)::int AS mes, COALESCE(SUM(A.OIAP_QTD_PRODUZIDA), 0) AS qtd
          FROM OP_ITENS_ATIVIDADES_APONTADAS A
          JOIN PRODUTO P ON P.PRO_CODIGO = A.PRO_CODIGO
         WHERE NOT A.OIAP_EXCLUIDO
           AND TRIM(A.OIAP_STATUS) <> 'C'
           AND A.ATP_CODIGO = " . PROD_ATP_BAG_PRONTO . "
           AND P.GRP_CODIGO = " . PROD_GRP_BAG . "
           AND A.OIAP_DATA_HORA_INICIO >= date_trunc('year', \$1::date)
           AND A.OIAP_DATA_HORA_INICIO <  date_trunc('year', \$1::date) + interval '1 year'
         GROUP BY 1
    ", [$hoje]);
    $meses = array_fill(1, 12, 0.0);
    foreach ($rows as $r) {
        $meses[(int) $r['mes']] = (float) $r['qtd'];
    }
    return ['ano' => (int) substr($hoje, 0, 4), 'meses' => array_values($meses)];
}

// ── Monta o que os blocos ligados precisam ────────────────────────────────
function bipDados($pg, PDO $pdo, array $blocos): array
{
    $agora = bipAgoraErp($pg);
    $hoje = $agora['hoje'];
    $metas = bipMetas($pdo, $hoje);
    $d = ['hoje' => $hoje, 'hora_atual' => $agora['hora'], 'atualizado_em' => $agora['agora'], 'metas' => $metas];
    foreach (bipPartes($blocos) as $parte) {
        $d[$parte] = match ($parte) {
            'pronto'   => bipPronto($pg, $hoje, $metas),
            'hora'     => bipHora($pg, $hoje),
            'etapas'   => bipEtapas($pg),
            'ops'      => dashOpsAtivas($pg),
            'pessoas'  => bipPessoas($pg, $hoje),
            'defeitos' => bipDefeitos($pg),
            'agora'    => dashProduzindoAgora($pg),
            'mensal'   => bipMensal($pg, $hoje),
        };
    }
    return $d;
}
