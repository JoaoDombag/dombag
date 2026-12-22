<?php
declare(strict_types=1);

// ══════════════════════════════════════════════════════════════════════════════
//  DOMBAG — Alerta de apontamento em aberto (WhatsApp)
//  Configurado em Parâmetros do Sistema, aba WhatsApp. Enviado pelo
//  cron/alerta_apontamento.php: a cada execução, se já passou a frequência
//  desde o último envio e há apontamentos abertos há mais de X horas no ERP,
//  manda UMA mensagem com a lista para cada usuário escolhido (pelo telefone
//  do cadastro de usuários).
//  Apontamento em aberto = OP_ITENS_ATIVIDADES_APONTADAS sem data/hora de fim
//  (não excluído nem cancelado). As datas do ERP são -03 sem fuso: as contas
//  ficam no Postgres (LOCALTIMESTAMP), nunca no relógio do PHP.
// ══════════════════════════════════════════════════════════════════════════════

require_once __DIR__ . '/whatsapp.php';
require_once dirname(__DIR__) . '/modules/pcp/producao_tipo.php';

const AAP_FREQUENCIAS = [
    30   => 'A cada 30 minutos',
    60   => 'A cada 1 hora',
    120  => 'A cada 2 horas',
    240  => 'A cada 4 horas',
    480  => 'A cada 8 horas',
    1440 => 'Uma vez por dia',
];
const AAP_HORAS_PADRAO = 4;
const AAP_HORAS_MAX    = 168;      // 1 semana
const AAP_MAX_LISTA    = 10;       // apontamentos citados na mensagem

function aapParam(string $chave, string $padrao = ''): string
{
    try {
        $st = dbPDO()->prepare('SELECT PAR_VALOR FROM PARAMETROS WHERE PAR_CHAVE = ?');
        $st->execute(['wa.apont.' . $chave]);
        $v = $st->fetchColumn();
        return $v === false || $v === null ? $padrao : (string) $v;
    } catch (Throwable) {
        return $padrao;
    }
}

function aapSalvarParam(string $chave, string $valor): void
{
    dbPDO()->prepare('INSERT INTO PARAMETROS (PAR_CHAVE, PAR_VALOR) VALUES (?, ?) ON DUPLICATE KEY UPDATE PAR_VALOR = VALUES(PAR_VALOR)')
        ->execute(['wa.apont.' . $chave, $valor]);
}

function aapConfig(): array
{
    $freq = (int) aapParam('frequencia_min', '120');
    return [
        'ativo'      => aapParam('ativo', '0') === '1',
        'horas'      => max(1, min(AAP_HORAS_MAX, (int) aapParam('horas', (string) AAP_HORAS_PADRAO))),
        'frequencia' => isset(AAP_FREQUENCIAS[$freq]) ? $freq : 120,
        'usuarios'   => array_values(array_filter(array_map('intval', explode(',', aapParam('usuarios'))))),
    ];
}

// Valida e grava. Devolve a lista de erros (vazia = gravou).
function aapSalvarConfig(bool $ativo, string $horas, string $frequencia, array $usuarios): array
{
    $erros = [];
    $h = filter_var($horas, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => AAP_HORAS_MAX]]);
    if ($h === false) {
        $erros[] = 'Em "Alertar apontamentos com mais de", informe de 1 a ' . AAP_HORAS_MAX . ' horas.';
    }
    if (!isset(AAP_FREQUENCIAS[(int) $frequencia])) {
        $erros[] = 'Frequência inválida.';
    }
    $validos = array_column(aapUsuarios(), 'USU_TELEFONE', 'USU_CODIGO');
    $escolhidos = [];
    foreach ($usuarios as $u) {
        $u = (int) $u;
        if (isset($validos[$u]) && $validos[$u] !== '') {
            $escolhidos[$u] = $u;
        }
    }
    if ($ativo && !$escolhidos) {
        $erros[] = 'Para ligar o alerta, escolha ao menos um usuário com telefone cadastrado.';
    }
    if ($erros) {
        return $erros;
    }
    aapSalvarParam('ativo', $ativo ? '1' : '0');
    aapSalvarParam('horas', (string) $h);
    aapSalvarParam('frequencia_min', (string) (int) $frequencia);
    aapSalvarParam('usuarios', implode(',', $escolhidos));
    return [];
}

// Usuários ativos com o telefone do cadastro.
function aapUsuarios(): array
{
    try {
        return dbPDO()->query("
            SELECT USU_CODIGO, USU_NOME, USU_LOGIN, COALESCE(USU_TELEFONE, '') AS USU_TELEFONE
              FROM USUARIOS
             WHERE COALESCE(USU_ATIVO, 1) = 1
             ORDER BY USU_NOME
        ")->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable) {
        return [];
    }
}

// Apontamentos abertos há mais de $horas, do mais antigo para o mais novo.
// Devolve [lista, erro].
function aapApontamentosAbertos(int $horas): array
{
    $pg = dbPG();
    if (!$pg) {
        return [[], 'Sem conexão com o ERP.'];
    }
    $sql = "
        SELECT IAA.OIAP_CODIGO
              ,IAA.PROD_CODIGO
              ,TRIM(ATP.ATP_DESCRICAO)                                              AS ETAPA
              ,TRIM(F.FU_NOME)                                                      AS FUNCIONARIO
              ,TRIM(CT.CT_DESCRICAO)                                                AS CENTRO
              ,TO_CHAR(IAA.OIAP_DATA_HORA_INICIO, 'DD/MM HH24:MI')                  AS INICIO
              ,FLOOR(EXTRACT(EPOCH FROM LOCALTIMESTAMP - IAA.OIAP_DATA_HORA_INICIO) / 3600)::int AS HORAS
          FROM OP_ITENS_ATIVIDADES_APONTADAS IAA
          LEFT JOIN ATIVIDADE_PRODUCAO ATP ON ATP.ATP_CODIGO = IAA.ATP_CODIGO
          LEFT JOIN FUNCIONARIO        F   ON F.FU_CODIGO    = IAA.FU_CODIGO
          LEFT JOIN CENTRO_TRABALHO    CT  ON CT.CT_CODIGO   = IAA.CT_CODIGO
         WHERE NOT IAA.OIAP_EXCLUIDO
           AND IAA.OIAP_DATA_HORA_FIM IS NULL
           AND TRIM(COALESCE(IAA.OIAP_STATUS, '')) <> 'C'
           AND IAA.OIAP_DATA_HORA_INICIO <= LOCALTIMESTAMP - make_interval(hours => $1::int)
         ORDER BY IAA.OIAP_DATA_HORA_INICIO
    ";
    $res = @pg_query_params($pg, $sql, [$horas]);
    if (!$res) {
        return [[], 'Erro ao consultar o ERP: ' . pg_last_error($pg)];
    }
    $linhas = pg_fetch_all($res) ?: [];
    pg_free_result($res);
    foreach ($linhas as &$l) {
        $l['etapa'] = prodEtapaNome($l['etapa'] ?? '');
    }
    return [$linhas, ''];
}

// Texto em uma linha só: o modelo de mensagem da Meta não aceita quebra de linha no parâmetro.
function aapMontarTexto(array $lista, int $horas): string
{
    $n = count($lista);
    $partes = [];
    foreach (array_slice($lista, 0, AAP_MAX_LISTA) as $l) {
        $partes[] = 'O.P ' . $l['prod_codigo']
            . ($l['etapa'] !== '' ? ' · ' . $l['etapa'] : '')
            . ($l['funcionario'] ? ' · ' . $l['funcionario'] : '')
            . ' · desde ' . $l['inicio'] . ' (há ' . $l['horas'] . ' h)';
    }
    $texto = ($n === 1 ? '1 apontamento aberto' : "{$n} apontamentos abertos")
        . " há mais de {$horas} h: " . implode('; ', $partes)
        . ($n > AAP_MAX_LISTA ? '; e mais ' . ($n - AAP_MAX_LISTA) : '');
    return mb_substr($texto, 0, 900);
}

// Roda o alerta (chamado pelo cron). $forcar ignora a frequência.
// Devolve o resumo do que aconteceu (também gravado para a tela).
function aapExecutar(bool $forcar = false): string
{
    $cfg = aapConfig();
    if (!$cfg['ativo']) {
        return 'Alerta desligado.';
    }
    $ultimo = (int) aapParam('ultimo_envio_ts', '0');
    // 1 min de folga: o cron pode rodar alguns segundos antes da hora exata
    if (!$forcar && $ultimo > 0 && time() - $ultimo < $cfg['frequencia'] * 60 - 60) {
        return 'Ainda não deu a frequência.';
    }
    $pdo = dbPDO();
    if ((int) $pdo->query("SELECT GET_LOCK('dombag_alerta_apont', 0)")->fetchColumn() !== 1) {
        return 'Outra execução em andamento.';
    }
    try {
        [$lista, $erro] = aapApontamentosAbertos($cfg['horas']);
        if ($erro !== '') {
            aapSalvarParam('ultimo_resultado', date('d/m/Y H:i') . ' — ' . $erro);
            return $erro;
        }
        if (!$lista) {
            return 'Nenhum apontamento aberto há mais de ' . $cfg['horas'] . ' h.';
        }
        $texto = aapMontarTexto($lista, $cfg['horas']);
        $telefones = [];
        foreach (aapUsuarios() as $u) {
            if (in_array((int) $u['USU_CODIGO'], $cfg['usuarios'], true) && $u['USU_TELEFONE'] !== '') {
                $telefones[$u['USU_TELEFONE']] = $u['USU_NOME'];
            }
        }
        if (!$telefones) {
            aapSalvarParam('ultimo_resultado', date('d/m/Y H:i') . ' — Nenhum usuário escolhido tem telefone.');
            return 'Nenhum destinatário com telefone.';
        }
        $erros = [];
        foreach ($telefones as $tel => $nome) {
            $e = waEnviarAviso((string) $tel, $texto, WA_MODELO_ALERTA['name'], WA_MODELO_ALERTA['language']);
            if ($e !== '') {
                $erros[] = $nome . ': ' . $e;
            }
        }
        $ok = count($telefones) - count($erros);
        $resumo = date('d/m/Y H:i') . ' — ' . count($lista) . ' apontamento(s), enviado a ' . $ok . ' de ' . count($telefones)
                . ($erros ? '. Falhas: ' . implode(' | ', $erros) : '.');
        aapSalvarParam('ultimo_envio_ts', (string) time());
        aapSalvarParam('ultimo_resultado', mb_substr($resumo, 0, 1000));
        return $resumo;
    } finally {
        $pdo->query("SELECT RELEASE_LOCK('dombag_alerta_apont')");
    }
}
