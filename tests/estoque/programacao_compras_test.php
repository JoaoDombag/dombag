<?php
declare(strict_types=1);

// Regras da Programação de Compras. Rodar com: php tests/estoque/programacao_compras_test.php

require_once __DIR__ . '/../../shared/programacao_compras.php';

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

$dias = ['2026-12-09', '2026-12-10', '2026-12-11', '2026-12-12', '2026-12-13', '2026-12-14', '2026-12-15'];

// O exemplo do pedido: estoque cai, fica negativo em 12/12 e a compra chega em 15/12
$p = pcProjetar(6500.0, array_fill_keys($dias, 1500.0), ['2026-12-15' => 9000.0], $dias);
confere('saldo dia a dia', $p['serie'], [5000.0, 3500.0, 2000.0, 500.0, -1000.0, -2500.0, 5000.0]);
confere('ruptura no primeiro dia negativo', $p['ruptura'], '2026-12-13');
confere('compra prevista depois da ruptura', $p['proxima_compra'], '2026-12-15');
confere('volta a ficar positivo', $p['volta'], '2026-12-15');
confere('maior falta: consumo do dia antes da compra', $p['comprar'], 4000.0);

$ok = pcProjetar(100.0, ['2026-12-10' => 50.0], [], $dias);
confere('sem ruptura', [$ok['ruptura'], $ok['comprar'], $ok['proxima_compra']], [null, 0.0, null]);

$cedo = pcProjetar(0.0, ['2026-12-09' => 10.0], ['2026-12-09' => 50.0], $dias);
confere('mesmo dia: consumo antes da compra', [$cedo['ruptura'], $cedo['falta_ruptura'], $cedo['proxima_compra'], $cedo['volta']], ['2026-12-09', 10.0, '2026-12-09', '2026-12-09']);

confere('consumo 3 dias antes da saída', pcDiaConsumo('2026-12-20', '2026-12-14'), '2026-12-17');
confere('saída próxima ou vencida: hoje', [pcDiaConsumo('2026-12-15', '2026-12-14'), pcDiaConsumo('2026-12-01', '2026-12-14')], ['2026-12-14', '2026-12-14']);
confere('sem saída: hoje', pcDiaConsumo(null, '2026-12-14'), '2026-12-14');

$ops = [['dia' => '2026-12-17', 'qtd' => 300.0], ['dia' => '2026-12-20', 'qtd' => 100.0]];
confere('reserva igual às OPs', pcDistribuirReserva(400.0, $ops, '2026-12-14')['consumo'], ['2026-12-17' => 300.0, '2026-12-20' => 100.0]);
confere('reserva menor: OPs proporcionais, sem passar da reserva', pcDistribuirReserva(200.0, $ops, '2026-12-14')['consumo'], ['2026-12-17' => 150.0, '2026-12-20' => 50.0]);
$mais = pcDistribuirReserva(500.0, $ops, '2026-12-14');
confere('reserva maior: o resto sai hoje', [$mais['consumo'], $mais['sem_op']], [['2026-12-17' => 300.0, '2026-12-20' => 100.0, '2026-12-14' => 100.0], 100.0]);
confere('reserva negativa conta zero', pcDistribuirReserva(-5.0, $ops, '2026-12-14')['consumo'], ['2026-12-17' => 0.0, '2026-12-20' => 0.0]);

confere('conferência', [pcConferencia(-1, 0, 0), pcConferencia(10, 9, 0), pcConferencia(10, 10, 5), pcConferencia(10, 10, 0)],
    ['Revisar reserva negativa', 'Validar reserva × OP', 'Validar OP sem data', 'Quantidades compatíveis']);
$base = ['conferencia' => 'Quantidades compatíveis', 'ruptura' => '2026-12-14', 'qtd_atrasada' => 0.0, 'qtd_sem_previsao' => 0.0, 'estoque_futuro' => 539.0];
confere('ruptura com saldo futuro positivo: antecipar', pcAcao($base), 'Antecipar entrega ou reprogramar');
confere('estoque futuro negativo: comprar', pcAcao(['estoque_futuro' => -10.0] + $base), 'Comprar e verificar prazo');
confere('compra atrasada: cobrar', pcAcao(['qtd_atrasada' => 5.0] + $base), 'Cobrar fornecedor e reavaliar');
confere('dados divergentes vêm primeiro', pcAcao(['conferencia' => 'Validar OP sem data', 'qtd_atrasada' => 5.0] + $base), 'Validar consumo antes de comprar');
confere('sem ruptura: acompanhar', pcAcao(['ruptura' => null] + $base), 'Acompanhar');

confere('mesma unidade', pcQtdNaUnidade(500.0, 2000.0, 14285720.0, 'MT', 'MT', 'MT'), 500.0);
confere('compra em KG, estoque em MT', pcQtdNaUnidade(2000.0, 2000.0, 14285720.0, 'KG', 'MT', 'MT'), 14285720.0);
confere('unidade que não converte', pcQtdNaUnidade(500.0, 500.0, 500.0, 'KG', 'KG', 'MT'), null);

echo $falhas ? "\n{$falhas} falha(s)\n" : "\nTodos os testes passaram.\n";
exit($falhas ? 1 : 0);
