<?php
declare(strict_types=1);

// Regras do servidor da Precificação 2027. Rodar com: php tests/financeiro/precificacao_test.php
// (o cálculo do preço fica em public/js/precificacao/motor.js, igual ao do site original)

require_once __DIR__ . '/../../shared/precificacao.php';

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

echo "Linha de compra (NF 16832 do porta-etiqueta 470)\n";
$c = pzCompra(['cmp_codigo' => '2201', 'nf' => '16832', 'data' => '2026-12-09 00:00:00', 'q' => '16000', 'tp' => '2000.00', 'icms' => '360.00', 'pis' => '27.06', 'cofins' => '124.64']);
confere('preço unitário = total ÷ quantidade', $c['unit'], 0.125);
confere('ICMS sobre o total', $c['icms'], 0.18);
confere('PIS + Cofins sobre o total', $c['pc'], 0.0759);
confere('com crédito', $c['semCredito'], false);
confere('número da nota', $c['nf'], '16832');
confere('data', $c['data'], '2026-12-09');

echo "Compra na unidade do estoque (MI → UN)\n";
$c = pzCompra(['cmp_codigo' => '2016', 'nf' => '16478', 'data' => '2026-09-18', 'q' => '21316', 'tp' => '2664.50', 'icms' => '479.61', 'pis' => '36.05', 'cofins' => '166.05']);
confere('preço por unidade do estoque', $c['unit'], 0.125);

echo "Nota sem crédito e sem número\n";
$c = pzCompra(['cmp_codigo' => '2161', 'nf' => ' ', 'data' => '2026-11-25', 'q' => '6', 'tp' => '1677', 'icms' => '0', 'pis' => '0', 'cofins' => '0']);
confere('sem crédito', $c['semCredito'], true);
confere('sem número usa a entrada', $c['nf'], '2161');
$c = pzCompra(['cmp_codigo' => '1', 'nf' => '1', 'data' => '', 'q' => '0', 'tp' => '0', 'icms' => '0', 'pis' => '0', 'cofins' => '0']);
confere('quantidade zero não divide por zero', $c['unit'], 0.0);

echo "Lista para o Postgres\n";
confere('grupos com acento e espaço', pzArrayTexto(['ALÇA', 'BIG BAG']), '{"ALÇA","BIG BAG"}');
confere('aspas escapadas', pzArrayTexto(['A"B']), '{"A\\"B"}');

echo "Resposta da IA\n";
confere('JSON puro', pzExtrairJson('{"largura":0.9}'), ['largura' => 0.9]);
confere('JSON entre crases', pzExtrairJson("```json\n{\"tampa\":true}\n```"), ['tampa' => true]);
$erro = '';
try { pzExtrairJson('não sei'); } catch (RuntimeException $e) { $erro = $e->getMessage(); }
confere('texto sem JSON é erro', $erro, 'a IA não devolveu a ficha em JSON');

echo $falhas ? "\n{$falhas} teste(s) falharam.\n" : "\nTodos os testes passaram.\n";
exit($falhas ? 1 : 0);
