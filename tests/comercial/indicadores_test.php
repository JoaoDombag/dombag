<?php
declare(strict_types=1);

// Regras dos Indicadores Comerciais.
// Rodar com: HTTP_HOST=localhost php tests/comercial/indicadores_test.php
// As regras puras rodam sempre. A gravação e as consultas usam o MySQL LOCAL
// (só com HTTP_HOST=localhost), com códigos de teste que são apagados no fim.

$_SERVER['DOCUMENT_ROOT'] = dirname(__DIR__, 2);
if ((getenv('HTTP_HOST') ?: '') === 'localhost') {
    $_SERVER['HTTP_HOST'] = 'localhost';
    require_once __DIR__ . '/../../config/config.php';   // antes de qualquer saída (mexe na sessão)
}
require_once __DIR__ . '/../../shared/ind_regras.php';
require_once __DIR__ . '/../../shared/ind_gravacao.php';

$falhas = 0;
function confere(string $nome, $obtido, $esperado): void
{
    global $falhas;
    if ($obtido === $esperado) {
        echo "  ok  {$nome}\n";
        return;
    }
    $falhas++;
    echo "  FALHOU  {$nome}: obtido " . var_export($obtido, true) . ', esperado ' . var_export($esperado, true) . "\n";
}

echo "Tipo da etapa\n";
confere('cadastro: perda Y', indTipoEtapa('08 - NEGOCIO PERDIDO', 'Y', 'R'), 'P');
confere('cadastro: resultado sem perda = ganho', indTipoEtapa('04 - NEGOCIO GANHO', 'N', 'R'), 'G');
confere('cadastro: intermediária', indTipoEtapa('02 - QUALIFICAÇÃO', 'N', 'Q'), '');
confere('CSV: pelo nome (ganho)', indTipoEtapa('04 - NEGOCIO GANHO'), 'G');
confere('CSV: pelo nome (perdido)', indTipoEtapa('08 - Negócio perdido'), 'P');
confere('CSV: pelo nome (outra)', indTipoEtapa('05 - VISITA'), '');

echo "Situação do negócio\n";
confere('sem encerramento = aberto, mesmo na etapa de ganho', indSituacao(null, 'G'), 'aberto');
confere('encerrado na perda = perdido', indSituacao('2026-12-01', 'P'), 'perdido');
confere('encerrado no ganho = ganho', indSituacao('2026-12-01', 'G'), 'ganho');
confere('encerrado em etapa intermediária', indSituacao('2026-12-01', ''), 'encerrado_sem_resultado');
confere('CSV "Perdido"', indNormalizarSituacao('Perdido'), 'perdido');
confere('CSV "encerrado sem resultado"', indNormalizarSituacao('encerrado sem resultado'), 'encerrado_sem_resultado');
confere('CSV situação inválida', indNormalizarSituacao('cancelado'), null);

echo "Pendências (nunca corrige)\n";
confere('etapa de ganho aberta', indPendencias(['situacao' => 'aberto', 'etapa_tipo' => 'G', 'cli_codigo' => 5]), ['ganho_aberto']);
confere('etapa de perda aberta e sem cliente', indPendencias(['situacao' => 'aberto', 'etapa_tipo' => 'P', 'cli_codigo' => null]), ['perdido_aberto', 'sem_cliente']);
confere('ganho encerrado: nada', indPendencias(['situacao' => 'ganho', 'etapa_tipo' => 'G', 'cli_codigo' => 5]), []);
confere('encerrado sem resultado', indPendencias(['situacao' => 'encerrado_sem_resultado', 'etapa_tipo' => '', 'cli_codigo' => 5]), ['sem_resultado']);

echo "Taxa de ganho\n";
confere('3 ganhos e 1 perdido = 75%', indTaxaGanho(3, 1), 0.75);
confere('sem encerrados = não disponível', indTaxaGanho(0, 0), null);
confere('só perdidos = 0%', indTaxaGanho(0, 4), 0.0);

echo "Ciclo de venda\n";
confere('dias entre datas', indDiasEntre('2026-12-01', '2026-12-11'), 10);
confere('mesmo dia = 0', indDiasEntre('2026-12-01', '2026-12-01'), 0);
confere('fim antes do início = ignorado', indDiasEntre('2026-12-11', '2026-12-01'), null);
confere('sem data = ignorado', indDiasEntre(null, '2026-12-01'), null);
confere('média', indMedia([2, 4, 9]), 5.0);
confere('mediana ímpar', indMediana([9, 2, 4]), 4.0);
confere('mediana par', indMediana([1, 2, 10, 20]), 6.0);
confere('média vazia = não disponível', indMedia([]), null);
confere('mediana vazia = não disponível', indMediana([]), null);

echo "Negócio parado\n";
confere('6 dias: não parado', indFaixaParado(6), null);
confere('7 dias: faixa 7', indFaixaParado(7), 7);
confere('14 dias: faixa 7', indFaixaParado(14), 7);
confere('15 dias: faixa 15', indFaixaParado(15), 15);
confere('45 dias: faixa 30', indFaixaParado(45), 30);
confere('200 dias: faixa 60', indFaixaParado(200), 60);
confere('limites da faixa 7', indLimitesFaixa(7), [7, 14]);
confere('limites da faixa 60', indLimitesFaixa(60), [60, null]);

echo "Faturamento\n";
confere('venda positiva', indValorFaturado('V', 100.0), 100.0);
confere('devolução sempre negativa', indValorFaturado('D', 100.0), -100.0);
confere('devolução já negativa continua negativa', indValorFaturado('D', -100.0), -100.0);

echo "Leitura de CSV\n";
confere('data dd/mm/aaaa', indParseData('23/12/2026'), '2026-12-23');
confere('data com hora', indParseData('23/12/2026 14:05'), '2026-12-23');
confere('data ISO', indParseData('2026-12-23'), '2026-12-23');
confere('data inválida', indParseData('31/02/2026'), false);
confere('data vazia', indParseData(''), null);
confere('decimal pt-BR', indParseDecimal('R$ 1.234.567,89'), 1234567.89);
confere('decimal ponto', indParseDecimal('1234.5'), 1234.5);
confere('decimal negativo', indParseDecimal('-30,10'), -30.1);
confere('decimal com milhar en', indParseDecimal('1,234.50'), 1234.5);
confere('decimal inválido', indParseDecimal('abc'), false);
confere('inteiro "12.0"', indParseInt('12.0'), 12);
confere('inteiro inválido', indParseInt('12a'), false);
confere('delimitador ;', indCsvDelimitador('a;b;c'), ';');
confere('delimitador ,', indCsvDelimitador('a,b,c'), ',');
confere('Windows-1252 vira UTF-8', indParaUtf8("NEG\xD3CIO"), 'NEGÓCIO');
confere('tira BOM', indParaUtf8("\xEF\xBB\xBFppc"), 'ppc');
confere('CSV sem fórmula', indCelulaCsv('=SOMA(A1)'), "'=SOMA(A1)");
confere('CSV número negativo continua número', indCelulaCsv('-12.5'), '-12.5');

echo "Mapeamento e conferência de linha\n";
$mapa = indSugerirMapa('negocios', ['emp_codigo', 'ppc_codigo', 'cli_codigo', 'ppc_prospeccao_inicio', 'ppc_prospeccao_fim', 'Etapa', 'Situação', 'ultima_interacao']);
confere('apelidos reconhecidos', [$mapa['ppc_codigo'], $mapa['data_inicio'], $mapa['data_fim'], $mapa['etapa'], $mapa['situacao']], [1, 3, 4, 5, 6]);
[$d, $e] = indNormalizarLinha('negocios', ['ppc_codigo' => '10', 'etapa' => '04 - NEGOCIO GANHO', 'data_inicio' => '01/12/2026', 'data_fim' => '']);
confere('situação calculada: aberto', $d['situacao'], 'aberto');
confere('etapa de ganho marcada', $d['etapa_tipo'], 'G');
confere('sem interação: vale a abertura', $d['ultima_interacao'], '2026-12-01');
confere('linha válida', $e, []);
[$d, $e] = indNormalizarLinha('negocios', ['ppc_codigo' => 'x', 'etapa' => '']);
confere('erros de código e etapa', count($e), 2);
[$d, $e] = indNormalizarLinha('negocios', ['ppc_codigo' => '1', 'etapa' => 'A', 'situacao' => 'ganho']);
confere('ganho sem encerramento é recusado', count($e), 1);
[$d, $e] = indNormalizarLinha('pedidos', ['emp_codigo' => '1', 'ped_numero' => '5', 'emissao' => '02/01/2026', 'status' => '14', 'valor' => '1.000,50', 'operacao' => 'd']);
confere('pedido válido', [$e, $d['valor'], $d['operacao']], [[], 1000.5, 'D']);

echo "Arquivo CSV\n";
require_once __DIR__ . '/../../shared/ind_fontes.php';
$tmp = tempnam(sys_get_temp_dir(), 'ind') . '.csv';
file_put_contents($tmp, "ppc_codigo;Etapa;ppc_prospeccao_inicio;Cliente\r\n10;04 - NEGOCIO GANHO;01/12/2026;\"A; B\"\r\n\r\n11;02 - OR\xC7AMENTO;02/12/2026;C\r\n");
$csv = indLerCsv($tmp);
confere('separador ; detectado', $csv['delimitador'], ';');
confere('linha em branco ignorada, número da linha preservado', array_keys($csv['linhas']), [2, 4]);
$l = indFonteCsv($tmp, 'negocios', indSugerirMapa('negocios', $csv['cabecalho']));
confere('campo com ; entre aspas', $l['negocios'][2]['cli_nome'], 'A; B');
confere('acento do Excel (Windows-1252)', $l['negocios'][4]['etapa'], '02 - ORÇAMENTO');
@unlink($tmp);

// ── Gravação e consultas no MySQL local ───────────────────────────────────────
if ((getenv('HTTP_HOST') ?: '') !== 'localhost') {
    echo "\n(Gravação e consultas puladas: rode com HTTP_HOST=localhost para usar o MySQL local.)\n";
} else {
    require_once __DIR__ . '/../../config/migrations.php';
    rodarMigrations();
    require_once __DIR__ . '/../../shared/ind_consultas.php';
    $pdo = dbPDO();
    $B = 990000000;   // códigos de teste
    $limpar = function () use ($pdo, $B) {
        $pdo->exec("DELETE FROM CRM_NEGOCIOS WHERE PPC_CODIGO >= $B");
        $pdo->exec("DELETE FROM CRM_ETAPAS_HISTORICO WHERE PPC_CODIGO >= $B");
        $pdo->exec("DELETE FROM COM_PEDIDOS WHERE PED_NUMERO >= $B");
        $pdo->exec("DELETE FROM COM_VENDEDORES WHERE RE_CODIGO >= $B");
        $pdo->exec("DELETE FROM COM_IMPORTACOES WHERE ARQUIVO = 'teste-automatico'");
    };
    $limpar();

    echo "Gravação\n";
    $neg = fn(int $i, array $x = []) => $x + ['ppc_codigo' => $B + $i, 'etapa' => '01 - CONTATO', 'epp_codigo' => 1, 'data_inicio' => '2026-11-01',
        'usu_codigo' => $B, 'funil_id' => $B];
    $lotes = [
        'vendedores' => [1 => ['re_codigo' => $B, 'nome' => 'VENDEDOR TESTE', 'usu_codigo_erp' => $B]],
        'negocios' => [
            1 => $neg(1, ['ultima_interacao' => '2026-12-20', 'cli_codigo' => 1]),
            2 => $neg(2, ['etapa' => '04 - NEGOCIO GANHO', 'epp_codigo' => 4, 'data_fim' => '2026-12-11', 'cli_codigo' => 1]),   // ciclo 40
            3 => $neg(3, ['etapa' => '04 - NEGOCIO GANHO', 'epp_codigo' => 4, 'data_inicio' => '2026-12-01', 'data_fim' => '2026-12-11', 'cli_codigo' => 1]), // ciclo 10
            4 => $neg(4, ['etapa' => '05 - NEGOCIO PERDIDO', 'epp_codigo' => 5, 'data_fim' => '2026-12-05', 'cli_codigo' => 1]),
            5 => $neg(5, ['etapa' => '04 - NEGOCIO GANHO', 'epp_codigo' => 4, 'ultima_interacao' => '2026-11-01']),   // ganho aberto, sem cliente, parado 52 dias
            6 => $neg(6, ['etapa' => '01 - CONTATO', 'data_fim' => '2026-12-10', 'cli_codigo' => 1]),   // encerrado sem resultado
        ],
        'pedidos' => [
            1 => ['emp_codigo' => 1, 'ped_numero' => $B + 1, 'emissao' => '2026-12-02', 'status' => 14, 'operacao' => 'V', 'valor' => 1000, 're_codigo' => $B],
            2 => ['emp_codigo' => 2, 'ped_numero' => $B + 1, 'emissao' => '2026-12-03', 'status' => 14, 'operacao' => 'D', 'valor' => 200, 're_codigo' => $B],
            3 => ['emp_codigo' => 1, 'ped_numero' => $B + 2, 'emissao' => '2026-12-04', 'status' => 29, 'operacao' => 'O', 'valor' => 5000, 're_codigo' => $B],
        ],
    ];
    $r = indGravarCarga($pdo, $lotes, ['fonte' => 'csv', 'arquivo' => 'teste-automatico', 'usu' => 0]);
    confere('carga gravada', [$r['ok'], $r['novos']], [true, 10]);
    $re = (int) $pdo->query("SELECT RE_CODIGO FROM CRM_NEGOCIOS WHERE PPC_CODIGO = " . ($B + 1))->fetchColumn();
    confere('representante pelo usuário do Yzidro', $re, $B);
    confere('mesmo número em duas empresas = dois pedidos', (int) $pdo->query("SELECT COUNT(*) FROM COM_PEDIDOS WHERE PED_NUMERO = " . ($B + 1))->fetchColumn(), 2);

    $lotes['negocios'][1]['etapa'] = '02 - ORÇAMENTO';
    $lotes['negocios'][1]['epp_codigo'] = 2;
    $r = indGravarCarga($pdo, $lotes, ['fonte' => 'csv', 'arquivo' => 'teste-automatico', 'usu' => 0]);
    confere('reimportar não duplica', [$r['novos'], (int) $pdo->query("SELECT COUNT(*) FROM CRM_NEGOCIOS WHERE PPC_CODIGO >= $B")->fetchColumn()], [0, 6]);
    confere('mudança de etapa registrada', $r['etapas'], 1);
    $h = $pdo->query("SELECT ETAPA_ANTERIOR, ETAPA_NOVA FROM CRM_ETAPAS_HISTORICO WHERE PPC_CODIGO = " . ($B + 1))->fetch(PDO::FETCH_NUM);
    confere('histórico com etapa anterior e nova', $h, ['01 - CONTATO', '02 - ORÇAMENTO']);

    $ruim = $lotes;
    $ruim['negocios'][1]['etapa'] = '03 - NÃO DEVE GRAVAR';
    $ruim['negocios'][1]['epp_codigo'] = 3;
    $ruim['negocios'][7] = $neg(7, ['data_inicio' => '32/13/2026']);
    $r = indGravarCarga($pdo, $ruim, ['fonte' => 'csv', 'arquivo' => 'teste-automatico', 'usu' => 0]);
    confere('erro desfaz a carga inteira', [$r['ok'], $r['erros'][0][1] ?? null], [false, 7]);
    confere('nada mudou depois do erro', $pdo->query("SELECT ETAPA FROM CRM_NEGOCIOS WHERE PPC_CODIGO = " . ($B + 1))->fetchColumn(), '02 - ORÇAMENTO');
    confere('registro com erro não entrou', (int) $pdo->query("SELECT COUNT(*) FROM CRM_NEGOCIOS WHERE PPC_CODIGO = " . ($B + 7))->fetchColumn(), 0);

    echo "Consultas\n";
    $f = ['ini' => '2026-12-01', 'fim' => '2026-12-23', 'hoje' => '2026-12-23', 'emp' => null, 're' => [$B], 'funil' => null];
    $c = indCartoes($pdo, $f);
    confere('novos no período', $c['novos'], 1);
    confere('abertos', $c['abertos'], 2);
    confere('taxa de ganho 2/(2+1)', round((float) $c['taxa'], 4), round(2 / 3, 4));
    confere('ciclo média (40 e 10)', $c['ciclo_media'], 25.0);
    confere('ciclo mediana', $c['ciclo_mediana'], 25.0);
    confere('parados: um na faixa 30', [$c['parados'][30], $c['parados']['total']], [1, 1]);
    $p = indContarPendencias($pdo, $f);
    confere('pendências', [$p['ganho_aberto'], $p['sem_resultado'], $p['sem_cliente']], [1, 1, 0]);
    $t = indTotaisPedidos($pdo, $f);
    confere('faturado com devolução negativa', $t['fat_valor'], 800.0);
    confere('orçado separado do faturado', [$t['orc_qtd'], $t['orc_valor']], [1, 5000.0]);
    confere('filtro por empresa', indTotaisPedidos($pdo, ['emp' => 1] + $f)['fat_valor'], 1000.0);
    $vazio = indCartoes($pdo, ['re' => []] + $f);
    confere('vendedor sem representante não vê nada', [$vazio['abertos'], $vazio['taxa']], [0, null]);
    $sem = indCartoes($pdo, ['ini' => '2020-01-01', 'fim' => '2020-01-31'] + $f);
    confere('sem encerrados: taxa e ciclo não disponíveis', [$sem['taxa'], $sem['ciclo_media']], [null, null]);
    $d = indDetalhe($pdo, $f, 'parados-30');
    confere('detalhe dos parados', array_column($d['linhas'], 'ppc'), [$B + 5]);
    confere('detalhe com chave inválida', indDetalhe($pdo, $f, 'qualquer; DROP'), null);
    $rk = indRanking($pdo, $f);
    confere('ranking do vendedor', [$rk[0]['re'], $rk[0]['ganhos'], $rk[0]['fat_valor'], $rk[0]['orc_valor']], [$B, 2, 800.0, 5000.0]);

    $limpar();
}

echo $falhas ? "\n{$falhas} falha(s)\n" : "\nTudo certo.\n";
exit($falhas ? 1 : 0);
