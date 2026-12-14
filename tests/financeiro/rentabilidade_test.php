<?php
declare(strict_types=1);

// Regras da Rentabilidade Mensal. Rodar com: php tests/financeiro/rentabilidade_test.php

require_once __DIR__ . '/../../shared/rentabilidade.php';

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

$p = RT_PADRAO;
function ped(array $x): array
{
    return $x + ['pedido' => 1, 'data' => '2026-11-10', 'cli' => 1, 'cliente' => 'C', 'representante' => 'R', 'tipo' => 'BIG BAG', 'qtd' => 100.0,
        'receita' => 1000.0, 'devolucao' => false, 'cmv' => 400.0, 'comissao' => 30.0, 'frete' => 20.0, 'ops' => 1, 'ops_abertas' => 0, 'nfe' => ['numero' => '1']];
}

echo "Imposto gerencial\n";
confere('21,25% sobre venda − CMV', rtImposto(1000.0, 400.0, 0.2125), 127.5);
confere('CMV maior que a venda: zero', rtImposto(1000.0, 1200.0, 0.2125), 0.0);

echo "Pedido calculado\n";
$x = rtCalcular(ped([]), 0.10, $p);
confere('MC = 1000 − 400 − 30 − 20 − 127,50', $x['mc'], 422.5);
confere('custo fixo 10% da receita', $x['fixo'], 100.0);
confere('resultado', $x['resultado'], 322.5);
confere('margem', round($x['margem'], 4), 0.3225);
confere('já acima do alvo: preço-alvo menor que a receita', $x['preco_alvo'] < 1000.0, true);

echo "Preço-alvo dá a margem alvo\n";
$y = rtCalcular(ped(['receita' => 500.0, 'comissao' => 15.0]), 0.10, $p);
$alvo = $y['preco_alvo'];
$z = rtCalcular(ped(['receita' => $alvo, 'comissao' => round(15.0 / 500.0 * $alvo, 2)]), 0.10, $p);
confere('margem no preço-alvo ≈ 8%', round($z['margem'], 3), 0.08);
confere('ajuste positivo', $y['ajuste'] > 0, true);

echo "Fontes incompletas não são estimadas\n";
confere('sem OP', rtCalcular(ped(['ops' => 0, 'cmv' => 0.0]), 0.1, $p)['incompleto'], 'Sem OP');
confere('OP aberta', rtIncompleto(ped(['ops_abertas' => 1])), 'OP não finalizada');
confere('sem consumo', rtIncompleto(ped(['cmv' => 0.0])), 'Sem consumo na OP');
confere('devolução', rtIncompleto(ped(['devolucao' => true, 'receita' => -500.0])), 'Devolução');
confere('incompleto fica sem resultado', rtCalcular(ped(['ops' => 0]), 0.1, $p)['resultado'], null);

echo "Avisos\n";
confere('sem comissão, frete e NF-e', rtAvisos(ped(['comissao' => 0.0, 'frete' => 0.0, 'nfe' => null])), ['Sem comissão na OP', 'Sem frete na OP', 'Sem NF-e']);
confere('CMV maior que a venda', rtAvisos(ped(['cmv' => 1500.0])), ['CMV maior que a venda']);

echo "Casar pedido × NF-e\n";
$peds = [ped(['pedido' => 1, 'cli' => 7, 'receita' => 500.0, 'data' => '2026-11-10']), ped(['pedido' => 2, 'cli' => 7, 'receita' => 500.0, 'data' => '2026-11-20']), ped(['pedido' => 3, 'cli' => 8, 'receita' => 300.0])];
$nfes = [['cli' => 7, 'sem_ipi' => 500.0, 'data' => '2026-11-19'], ['cli' => 8, 'sem_ipi' => 299.0, 'data' => '2026-11-10'], ['cli' => 7, 'sem_ipi' => 500.0, 'data' => '2026-11-11']];
$par = rtCasarNfe($peds, $nfes); ksort($par);
confere('mais próximo primeiro, um para um, valor exato', $par, [0 => 2, 1 => 0]);

echo "Totais e grupos\n";
$lista = [];
foreach ([ped([]), ped(['pedido' => 2, 'ops' => 0, 'cmv' => 0.0, 'receita' => 200.0, 'representante' => 'S'])] as $q) { $q['avisos'] = rtAvisos($q); $lista[] = rtCalcular($q, 0.1, $p); }
$t = rtTotais($lista, $p);
confere('receita total inclui incompletos', $t['receita_total'], 1200.0);
confere('resultado só dos completos', $t['resultado'], 322.5);
confere('carga 12,75% fora da faixa', $t['carga_ok'], false);
$g = rtAgrupar($lista, 'representante');
confere('grupo do incompleto', [$g[1]['nome'], $g[1]['incompletos'], $g[1]['receita']], ['S', 1, 0.0]);

echo $falhas ? "\n{$falhas} falha(s).\n" : "\nTodos os testes passaram.\n";
exit($falhas ? 1 : 0);
