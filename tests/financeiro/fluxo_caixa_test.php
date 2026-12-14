<?php
declare(strict_types=1);

// Regras do Fluxo de Caixa. Rodar com: php tests/financeiro/fluxo_caixa_test.php

require_once __DIR__ . '/../../shared/fluxo_caixa.php';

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

$dias = ['2026-12-14', '2026-12-15', '2026-12-16'];
$eventos = [
    ['data' => '2026-12-14', 'tipo' => 'receber', 'valor' => 100.0],
    ['data' => '2026-12-15', 'tipo' => 'pagar', 'valor' => 300.0],
    ['data' => '2026-12-15', 'tipo' => 'agendado', 'valor' => 50.0],
    ['data' => '2026-12-16', 'tipo' => 'prov_outros', 'valor' => 40.0],
    ['data' => '2026-12-01', 'tipo' => 'pagar_venc', 'valor' => 20.0],
    ['data' => '2026-12-02', 'tipo' => 'receber_venc', 'valor' => 70.0],
    ['data' => '2026-12-20', 'tipo' => 'pagar', 'valor' => 999.0],
];
$tudo = array_fill_keys(array_keys(FCX_TIPOS), true);

$p = fcxProjetar(200.0, $eventos, $dias, ['receber_venc' => false] + $tudo, 0.0);
confere('saldo dia a dia', array_column($p['dias'], 'saldo'), [280.0, -70.0, -110.0]);
confere('vencido entra hoje', $p['dias'][0]['tipos'], ['receber' => 100.0, 'pagar_venc' => 20.0]);
confere('evento depois do período fica fora', $p['saidas'], 410.0);
confere('menor saldo e dia', [$p['minimo'], $p['dia_minimo']], [-110.0, '2026-12-16']);
confere('dias críticos abaixo de zero', $p['criticos'], ['2026-12-15', '2026-12-16']);

$sem = fcxProjetar(200.0, $eventos, $dias, ['prov_outros' => false, 'pagar_venc' => false] + $tudo, 0.0);
confere('opções tiram provisionado e vencido, incluem receber vencido', array_column($sem['dias'], 'saldo'), [370.0, 20.0, 20.0]);

$min = fcxProjetar(200.0, $eventos, $dias, $tudo, 300.0);
confere('saldo mínimo define o dia crítico', [$min['dias'][0]['saldo'], $min['criticos']], [350.0, ['2026-12-15', '2026-12-16']]);

echo $falhas ? "\n{$falhas} falha(s)\n" : "\nTodos os testes passaram.\n";
exit($falhas ? 1 : 0);
