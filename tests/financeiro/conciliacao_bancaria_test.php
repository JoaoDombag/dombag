<?php
declare(strict_types=1);

// Regras da Conciliação Bancária. Rodar com: php tests/financeiro/conciliacao_bancaria_test.php

require_once __DIR__ . '/../../shared/conciliacao_bancaria.php';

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

echo "Nome do banco\n";
confere('BB', cbcNomeBanco('BANCO DO BRASIL'), 'BB');
confere('Santander', cbcNomeBanco('SANTANDER'), 'Santander');
confere('desconhecido', cbcNomeBanco('BANCO INTER'), 'Banco Inter');

echo "CNPJ da linha do banco\n";
confere('campo preenchido', cbcCnpjDaLinha('11.425.462/0001-77', ''), '11425462000177');
confere('CNPJ na descrição', cbcCnpjDaLinha('', 'Pix - Enviado (09.128.227/0001-91)'), '09128227000191');
confere('CPF na descrição', cbcCnpjDaLinha(null, 'Pix - Enviado (130.799.238-20)'), '13079923820');
confere('sem número', cbcCnpjDaLinha('', 'Tarifa Pix Enviado'), '');

echo "Nome na descrição\n";
confere('palavra distintiva', cbcNomeNaDescricao('LAHUMAN TECNOLOGIA EM TELAS', 'Pagamento de Boleto LAHUMAN INDUSTRIA E'), true);
confere('pula palavras comuns', cbcNomeNaDescricao('COMERCIO DE GAS BOLINI LTDA', 'Boleto J.A. BOLINI'), true);
confere('nome diferente', cbcNomeNaDescricao('PEDAGIO', 'Tarifa Pix Enviado'), false);

echo "Casar banco × Yzidro\n";
$banco = [
    ['id' => 1, 'cb' => 11, 'data' => '2026-12-11', 'valor' => 3433.34, 'cnpj' => ''],
    ['id' => 2, 'cb' => 11, 'data' => '2026-12-11', 'valor' => -10.00, 'cnpj' => ''],
    ['id' => 3, 'cb' => 58, 'data' => '2026-12-14', 'valor' => -500.00, 'cnpj' => 'A'],
    ['id' => 4, 'cb' => 58, 'data' => '2026-12-14', 'valor' => -500.00, 'cnpj' => 'B'],
];
$yzidro = [
    ['id' => 10, 'cb' => 11, 'data' => '2026-12-11', 'valor' => 3433.34, 'cnpj' => ''],
    ['id' => 11, 'cb' => 15, 'data' => '2026-12-11', 'valor' => -10.00, 'cnpj' => ''],   // outra conta
    ['id' => 12, 'cb' => 58, 'data' => '2026-12-13', 'valor' => -500.00, 'cnpj' => 'B'],
    ['id' => 13, 'cb' => 58, 'data' => '2026-12-01', 'valor' => -500.00, 'cnpj' => 'A'],  // longe demais
    ['id' => 14, 'cb' => 11, 'data' => '2026-12-11', 'valor' => -3433.34, 'cnpj' => ''], // sinal trocado
];
$c = cbcCasar($banco, $yzidro);
$pares = array_map(static fn ($p) => $p['banco']['id'] . '-' . $p['yzidro']['id'], $c['pares']);
sort($pares);
confere('pares', $pares, ['1-10', '4-12']);
confere('só no banco', array_column($c['so_banco'], 'id'), [2, 3]);
confere('só no Yzidro', array_column($c['so_yzidro'], 'id'), [11, 13, 14]);
confere('dias entre os dois', $c['pares'][array_search('4-12', array_map(static fn ($p) => $p['banco']['id'] . '-' . $p['yzidro']['id'], $c['pares']), true)]['dias'], 1);

echo "Sugestão de título\n";
$titulos = [
    ['tipo' => 'pagar', 'titulo' => 29372, 'parcela' => 1, 'vencimento' => '2026-12-08', 'valor' => 680.0, 'cnpj' => '13079923820', 'nome' => 'EDVALDO ROBERTO MARTINS'],
    ['tipo' => 'pagar', 'titulo' => 29550, 'parcela' => 1, 'vencimento' => '2026-12-10', 'valor' => 10.0, 'cnpj' => '', 'nome' => 'PEDAGIO'],
    ['tipo' => 'pagar', 'titulo' => 29029, 'parcela' => 2, 'vencimento' => '2026-12-09', 'valor' => 4403.78, 'cnpj' => '', 'nome' => 'LAHUMAN TECNOLOGIA'],
    ['tipo' => 'receber', 'titulo' => 9467, 'parcela' => 1, 'vencimento' => '2026-12-10', 'valor' => 680.0, 'cnpj' => '13079923820', 'nome' => 'CLIENTE'],
];
$s = cbcSugerirTitulo(['data' => '2026-12-08', 'valor' => -680.0, 'cnpj' => '13079923820', 'descricao' => 'Pix'], $titulos);
confere('mesmo CNPJ e valor', [$s['titulo'] ?? null, $s['certeza'] ?? null], [29372, 'certa']);
confere('saída não sugere a receber', $s['tipo'] ?? null, 'pagar');
confere('tarifa sem nome não sugere', cbcSugerirTitulo(['data' => '2026-12-11', 'valor' => -10.0, 'cnpj' => '', 'descricao' => 'Tarifa Pix Enviado'], $titulos), null);
$s = cbcSugerirTitulo(['data' => '2026-12-09', 'valor' => -4403.78, 'cnpj' => '', 'descricao' => 'Pagamento de Boleto LAHUMAN INDUSTRIA'], $titulos);
confere('valor e nome = possível', [$s['titulo'] ?? null, $s['certeza'] ?? null], [29029, 'possivel']);
confere('valor e nome, mas vencimento longe', cbcSugerirTitulo(['data' => '2026-11-01', 'valor' => -4403.78, 'cnpj' => '', 'descricao' => 'LAHUMAN'], $titulos), null);

echo "Conferência de saldo\n";
confere('fecha', cbcConferirSaldo(5025.30, 5025.30, -53901.21, 58926.51), ['nao_importado' => 0.0, 'sem_explicacao' => 0.0, 'conferido' => true]);
confere('extrato atrasado', cbcConferirSaldo(2750.95, 55214.12, 65779.31, -10565.19), ['nao_importado' => -52463.17, 'sem_explicacao' => 0.0, 'conferido' => false]);
confere('dia passado sem saldo do banco', cbcConferirSaldo(null, 100.0, 60.0, 30.0), ['nao_importado' => null, 'sem_explicacao' => 10.0, 'conferido' => false]);

echo $falhas ? "\n{$falhas} falha(s).\n" : "\nTodos os testes passaram.\n";
exit($falhas ? 1 : 0);
