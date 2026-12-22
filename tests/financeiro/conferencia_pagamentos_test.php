<?php
declare(strict_types=1);

// Regras da Conferência de Pagamentos. Rodar com: php tests/financeiro/conferencia_pagamentos_test.php

require_once __DIR__ . '/../../shared/financeiro_conferencia.php';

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

function titulo(int $cp, float $valor, string $venc, array $mais = []): array
{
    return $mais + [
        'cp' => $cp, 'parcela' => 1, 'parcelas' => 1, 'vencimento' => $venc, 'valor' => $valor,
        'for_codigo' => 10, 'fornecedor' => 'FORNECEDOR', 'cnpj' => '07106525000155',
        'documento' => '', 'complemento' => '', 'provisionado' => false, 'cod_barras' => '',
    ];
}

// ── Código de barras ──────────────────────────────────────────────────────────
confere('convênio com valor (48 dígitos)', finValorCodigoBarras('826000000024129410722026612230511109001440410015'), 212.94);
confere('boleto bancário sem valor (44)', finValorCodigoBarras('0019' . '1' . '9999' . '0000000000' . str_repeat('0', 25)), null);
confere('boleto bancário com valor (44)', finValorCodigoBarras('0019' . '1' . '9999' . '0000150050' . str_repeat('0', 25)), 1500.50);
confere('linha digitável (47)', finValorCodigoBarras('00190.00009 01234.567890 12345.678901 1 99990000150050'), 1500.50);
confere('convênio sem valor em reais', finValorCodigoBarras('8170000000' . str_repeat('1', 34)), null);
confere('vazio', finValorCodigoBarras(''), null);

// ── Pagos sem baixa ───────────────────────────────────────────────────────────
$titulos = [
    titulo(1, 14526.50, '2026-12-19'),
    titulo(2, 1000.00, '2026-12-15', ['cnpj' => '11111111000111', 'for_codigo' => 20]),
];
$debitos = [
    ['codigo' => 1, 'data' => '2026-12-14 07:27', 'valor' => 14526.50, 'cnpj' => '07.106.525/0001-55'],
    ['codigo' => 2, 'data' => '2026-12-14 07:28', 'valor' => 1050.00, 'cnpj' => '11111111000111'],
    ['codigo' => 3, 'data' => '2026-12-14 07:29', 'valor' => 300.00, 'cnpj' => '99999999000199'],
    ['codigo' => 4, 'data' => '2026-12-14 07:30', 'valor' => 14526.50, 'cnpj' => '07106525000155'],
];
$c = finCasarDebitos($debitos, $titulos);
confere('mesmo valor e CNPJ: dar baixa', [$c[0]['situacao'], $c[0]['titulo']['cp']], ['baixar', 1]);
confere('mesmo CNPJ e data, outro valor: divergente', [$c[1]['situacao'], $c[1]['titulo']['cp']], ['divergente', 2]);
confere('CNPJ sem título: sem título', $c[2]['situacao'], 'sem_titulo');
confere('título já usado não casa de novo', $c[3]['situacao'], 'sem_titulo');
$longe = finCasarDebitos([['codigo' => 5, 'data' => '2026-11-01', 'valor' => 999.0, 'cnpj' => '11111111000111']], $titulos);
confere('outro valor e data longe: sem título', $longe[0]['situacao'], 'sem_titulo');

// ── Duplicidades ──────────────────────────────────────────────────────────────
$dup = finDuplicidades([
    titulo(10, 500.0, '2026-12-20'),
    titulo(11, 500.0, '2026-12-20'),
    titulo(12, 500.0, '2026-12-20', ['parcela' => 2]),            // outro título, mesmo valor
    titulo(20, 800.0, '2026-12-21', ['parcela' => 1]),
    titulo(20, 800.0, '2026-12-21', ['parcela' => 2]),            // parcelas do mesmo título
    titulo(30, 900.0, '2026-12-22', ['provisionado' => true]),
    titulo(31, 900.0, '2026-12-22', ['provisionado' => true]),    // provisão repetida é de propósito
    titulo(40, 1234.56, '2026-12-23', ['cnpj' => '22222222000122', 'for_codigo' => 40]),
    titulo(50, 77.0, '2026-12-23', ['cnpj' => '33333333000133', 'for_codigo' => 50]),
], [
    ['data' => '2026-12-20 10:00', 'valor' => 1234.56, 'cnpj' => '22222222000122', 'conta' => 'BB', 'descricao' => 'BOLETO'],
], [
    ['cp' => 51, 'parcela' => 1, 'data' => '2026-12-22', 'valor' => 77.0, 'cnpj' => '33333333000133'],
]);
confere('tipos achados', array_column($dup, 'tipo'), ['repetido', 'ja_pago_banco', 'ja_baixado']);
confere('repetido junta os três títulos', array_column($dup[0]['titulos'], 'cp'), [10, 11, 12]);

// ── Conta sugerida ────────────────────────────────────────────────────────────
$s = finSugerirContas([
    titulo(1, 100.0, '2026-12-15'),
    titulo(2, 700.0, '2026-12-14'),
    titulo(3, 5000.0, '2026-12-16'),
], [
    ['cb' => 11, 'nome' => 'BB', 'saldo' => 1000.0],
    ['cb' => 15, 'nome' => 'SICOOB', 'saldo' => 400.0],
]);
confere('ordem por vencimento', array_column($s['titulos'], 'cp'), [2, 1, 3]);
confere('conta com mais saldo restante', array_column($s['titulos'], 'conta_sugerida'), [11, 15, null]);
confere('o que não cabe vai para Faltam', $s['sem_saldo'], 5000.0);
confere('sobra por conta', array_column($s['contas'], 'restante'), [300.0, 300.0]);

echo $falhas ? "\n{$falhas} falha(s)\n" : "\nTodos os testes passaram.\n";
exit($falhas ? 1 : 0);
