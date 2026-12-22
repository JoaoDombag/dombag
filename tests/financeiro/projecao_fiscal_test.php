<?php
declare(strict_types=1);

// Regras da Projeção Fiscal. Rodar com: php tests/financeiro/projecao_fiscal_test.php

require_once __DIR__ . '/../../shared/projecao_fiscal.php';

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

echo "Marcos\n";
confere('dezembro', pfMarcos('2026-12'), ['2026-12-10', '2026-12-20', '2026-12-31']);
confere('fevereiro', pfMarcos('2027-02')[2], '2027-02-28');
confere('mês anterior em janeiro', pfMesAnterior('2027-01'), '2026-12');

echo "Apuração sem compensar tributos\n";
$ap = pfApurar(['ICMS' => 100.0, 'PIS' => 0.0], ['ICMS' => 150.0, 'PIS' => 10.0, 'IPI' => 5.0], ['ICMS' => 20.0, 'PIS' => 30.0]);
confere('ICMS a pagar', $ap['ICMS']['a_pagar'], 30.0);
confere('PIS credor', $ap['PIS']['credor'], 20.0);
confere('crédito de PIS não abate IPI', $ap['IPI']['a_pagar'], 5.0);
confere('COFINS zerado', $ap['COFINS']['saldo'], 0.0);

echo "Credor que passa para o mês seguinte\n";
confere('devedor não vira crédito', pfCredorDoSaldo(['ICMS' => 70356.11, 'IPI' => -296322.57]), ['ICMS' => 70356.11, 'IPI' => 0.0, 'PIS' => 0.0, 'COFINS' => 0.0]);

echo "Taxas\n";
confere('taxa', pfTaxas(['ICMS' => 10.0, 'IPI' => 5.0], 100.0)['ICMS'], 0.1);
confere('sem base', pfTaxas(['ICMS' => 10.0], 0.0)['ICMS'], 0.0);

echo "Marco: realizado até hoje + estimativa até o marco\n";
$real = [
    'debitos'  => ['2026-12-02' => ['ICMS' => 50.0], '2026-12-14' => ['ICMS' => 30.0]],
    'creditos' => ['2026-12-05' => ['ICMS' => 40.0]],
];
$futuro = ['vendas' => ['2026-12-14' => 100.0, '2026-12-18' => 200.0, '2026-12-28' => 500.0], 'compras' => ['2026-12-19' => 1000.0]];
$taxas = ['debito' => ['ICMS' => 0.1, 'IPI' => 0, 'PIS' => 0, 'COFINS' => 0], 'credito' => ['ICMS' => 0.05, 'IPI' => 0, 'PIS' => 0, 'COFINS' => 0]];
$hoje = '2026-12-14';
$m10 = pfMarco('2026-12-10', $hoje, ['ICMS' => 0.0], $real, $futuro, $taxas);
confere('dia 10 já passou: só realizado', [$m10['passado'], $m10['apuracao']['ICMS']['debitos'], $m10['apuracao']['ICMS']['creditos']], [true, 50.0, 40.0]);
$m20 = pfMarco('2026-12-20', $hoje, ['ICMS' => 0.0], $real, $futuro, $taxas);
confere('dia 20: débito real 80 + estimado 30', $m20['apuracao']['ICMS']['debitos'], 110.0);
confere('dia 20: crédito real 40 + estimado 50', $m20['apuracao']['ICMS']['creditos'], 90.0);
$mf = pfMarco('2026-12-31', $hoje, ['ICMS' => 25.0], $real, $futuro, $taxas);
confere('fechamento com credor inicial', $mf['apuracao']['ICMS']['a_pagar'], 45.0);

echo "Número digitado\n";
confere('pt-BR', pfNumero('70.356,11'), 70356.11);
confere('ponto decimal', pfNumero('296322.57'), 296322.57);
confere('com R$', pfNumero('R$ 1.000,00'), 1000.0);
confere('vazio', pfNumero(''), 0.0);

echo $falhas ? "\n{$falhas} falha(s).\n" : "\nTodos os testes passaram.\n";
exit($falhas ? 1 : 0);
