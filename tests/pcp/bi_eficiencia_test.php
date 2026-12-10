<?php
declare(strict_types=1);

// BI de Eficiência contra o ERP (somente leitura).
// Rodar com: HTTP_HOST=localhost php tests/pcp/bi_eficiencia_test.php
// Sem HTTP_HOST=localhost o config aponta para o banco de produção.

$_SERVER['HTTP_HOST']     = $_SERVER['HTTP_HOST'] ?? (getenv('HTTP_HOST') ?: 'localhost');
$_SERVER['DOCUMENT_ROOT'] = dirname(__DIR__, 2);
require_once dirname(__DIR__, 2) . '/config/config.php';
require_once dirname(__DIR__, 2) . '/modules/pcp/bi_eficiencia_dados.php';
require_once dirname(__DIR__, 2) . '/shared/filtro_atividades.php';

$falhas = 0;
function confere(string $nome, bool $ok, string $detalhe = ''): void
{
    global $falhas;
    if ($ok) {
        echo "  ok  {$nome}\n";
        return;
    }
    $falhas++;
    echo "  FALHOU  {$nome}" . ($detalhe !== '' ? ": {$detalhe}" : '') . "\n";
}

$pg = dbPG();
if (!$pg) {
    echo "Sem conexão com o ERP: testes pulados.\n";
    exit(0);
}

// Duração cortada na meia-noite: um log aberto desde 10h de ontem vale 14h, não 24h+
$res = pg_query($pg, "SELECT " . str_replace('L.', 'X.', befDuracaoSql('X')) . " AS SEG
    FROM (SELECT (CURRENT_DATE - 1 + TIME '10:00')::timestamp AS OIAL_DATA_HORA_INICIO, NULL::timestamp AS OIAL_DATA_HORA_FIM) X");
confere('log esquecido aberto para na meia-noite', abs((float) pg_fetch_result($res, 0, 'seg') - 14 * 3600) < 1);

$fim = date('Y-m-d', strtotime('-1 day'));
$ini = date('Y-m-d', strtotime('-7 days'));
$pdo = dbPDO();
$p = befPayload($pg, $pdo, $ini, $fim);

confere('vários dias agrupa por dia', !$p['um_dia'] && count($p['periodos']) === 7);
$atvs = (array) $p['atividades'];
$pessoas = (array) $p['pessoas'];
confere('toda linha tem atividade conhecida', !array_filter($p['linhas'], static fn ($l) => !isset($atvs[$l['atp']])));
confere('toda linha tem pessoa conhecida', !array_filter($p['linhas'], static fn ($l) => !isset($pessoas[$l['fu']])));
confere('linhas no eixo do gráfico', !array_filter($p['linhas'], static fn ($l) => !in_array($l['per'], $p['periodos'], true)));
// Cada apontamento começa num dia e é cortado na meia-noite: no máximo 24h por apontamento
confere('tempo nunca passa de 24h por apontamento', !array_filter($p['linhas'],
    static fn ($l) => $l['seg_ep'] + $l['seg_setup'] + $l['seg_pausa'] > 86400 * $l['apont'] + 1));
confere('metas positivas', !array_filter((array) $p['metas'], static fn ($r) => $r <= 0));
confere('sugestões positivas', !array_filter(befSugestoes($pg), static fn ($r) => $r <= 0));
$atvsDef = array_filter($p['defeitos'], static fn ($d) => !isset($atvs[$d['atp']]));
confere('defeito tem atividade de origem conhecida', !$atvsDef);
confere('defeito tem pessoa conhecida', !array_filter($p['defeitos'], static fn ($d) => !isset($pessoas[$d['fu']])));
confere('descartadas não passam das peças com defeito', !array_filter($p['defeitos'], static fn ($d) => $d['descartadas'] > $d['pecas']));
confere('defeitos no eixo do gráfico', !array_filter($p['defeitos'], static fn ($d) => !in_array($d['per'], $p['periodos'], true)));

// Metas: salvar, ler e apagar (chave de teste numa atividade que não existe)
befSalvarMetas($pdo, ['999999-SACARIA' => 12.5, '999999-BAG' => 30]);
$m = befMetas($pdo);
confere('meta salva e lida por produto', ($m['999999-SACARIA'] ?? null) === 12.5 && ($m['999999-BAG'] ?? null) === 30.0);
befSalvarMetas($pdo, ['999999-SACARIA' => 0, '999999-BAG' => 0, '999999' => 5, 'x-BAG' => 5]);
$m = befMetas($pdo);
confere('meta zerada é apagada e chave inválida ignorada', !isset($m['999999-SACARIA']) && !isset($m['999999-BAG']) && !isset($m['999999']));
// Meta antiga, sem produto, vale para bag
$pdo->prepare("INSERT INTO PARAMETROS (PAR_CHAVE, PAR_VALOR) VALUES ('oee_meta_dia_atp_999999', '40')")->execute();
confere('meta antiga vale para bag', (befMetas($pdo)['999999-BAG'] ?? null) === 40.0);
befSalvarMetas($pdo, ['999999-BAG' => 0]);
confere('salvar a meta de bag apaga a chave antiga', !isset(befMetas($pdo)['999999-BAG']));
confere('toda linha tem produto', !array_filter($p['linhas'], static fn ($l) => !in_array($l['tipo'], BEF_TIPOS, true)));
confere('todo defeito tem produto', !array_filter($p['defeitos'], static fn ($d) => !in_array($d['tipo'], BEF_TIPOS, true)));
confere('combinações atividade × produto', !array_filter(befCombinacoes($pg), static fn ($c) => !in_array($c['tipo'], BEF_TIPOS, true)));
confere('payload traz a jornada', $p['jornada'] > 0 && $p['jornada'] <= 24);

// Jornada: grava, lê e volta ao valor de antes
$antes = befJornada($pdo);
befSalvarJornada($pdo, 9.0);
confere('jornada salva e lida', befJornada($pdo) === 9.0);
befSalvarJornada($pdo, $antes);
confere('jornada volta ao valor anterior', befJornada($pdo) === $antes);
$recusou = false;
try { befSalvarJornada($pdo, 30); } catch (InvalidArgumentException) { $recusou = true; }
confere('jornada acima de 24h é recusada', $recusou);
confere('análise mede bags analisados', !isset($atvs[PROD_ATP_BAG_PRONTO]) || $atvs[PROD_ATP_BAG_PRONTO]['unidade'] === 'bags analisados');
confere('pausa sem motivo fica de fora', !array_filter($p['pausas'], static fn ($x) => $x['motivo'] === ''));

$um = befPayload($pg, $pdo, $fim, $fim);
confere('um dia agrupa por hora', $um['um_dia'] && !array_filter($um['linhas'], static fn ($l) => !preg_match('/^\d{2}$/', $l['per'])));

$lista = filtroAtividadesLista($pg);
confere('lista da caixa de atividades em ordem da fábrica', $lista === [] || array_column($lista, 'ordem') === (function ($o) { sort($o); return $o; })(array_column($lista, 'ordem')));

echo $falhas ? "\n{$falhas} falha(s).\n" : "\nTudo certo\n";
exit($falhas ? 1 : 0);
