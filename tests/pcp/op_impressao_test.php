<?php
declare(strict_types=1);

// Impressão da OP: regras de leitura do nome, da observação e da prova.
// Rodar com: php tests/pcp/op_impressao_test.php  (não acessa banco)

require_once __DIR__ . '/../../shared/op_impressao.php';
require_once __DIR__ . '/../../shared/op_trello.php';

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

echo "Observação do pedido\n";
$o = opiObsProducao("CLICHE CM S45X85-01 2.000,00 EMITIR RECIBO E BOLETOS SEPARADOS / PEDIDO TEM QUE SER ENVIADO COM 30 DIAS");
confere('clichê lido', $o['cliche'], 'CM S45X85-01');
confere('valor do clichê fora da OP', str_contains(implode(' ', $o['linhas']), '2.000'), false);
$o = opiObsProducao("PEDIDO URGENTE\nIPI 3,25% DESTACADO NA NOTA");
confere('linha fiscal fora da OP', $o['linhas'], ['PEDIDO URGENTE']);

echo "Nome da sacaria\n";
$s = opiNomeSacaria('SACARIA 45X85 COM IMPRESSAO LAM BRANCA (CILINDRO 89)');
confere('largura', $s['L'], 45);
confere('comprimento útil', $s['C'], 85);
confere('corte = cilindro', $s['corte'], 89);
$s = opiNomeSacaria('SACARIA 50X80 SEM IMPRESSAO LAM BRANCA (CORTE 84)');
confere('corte do nome', $s['corte'], 84);
confere('dobra do fundo', $s['extra'], 4);

echo "Nome do big bag\n";
$b = opiNomeBag('BIG BAG CDB6 190G 90X90X150 COM IMPRESSAO C/ LINER SANTA ISABEL');
confere('modelo', $b['modelo'], 6);
confere('dimensões', [$b['L'], $b['C'], $b['A']], [90, 90, 150]);
confere('gramatura do nome', $b['gram'], 190);
confere('CDB6 tem tampa', $b['tampa'], true);
confere('CDB6 tem válvula superior', $b['vs'], true);
confere('CDB6 tem válvula de descarga', $b['vi'], true);
confere('CDB6 sem saia', $b['saia'], false);
$b = opiNomeBag('BIG BAG CDB2 90X90X120');
confere('CDB2 tem saia', $b['saia'], true);
confere('CDB2 sem tampa', $b['tampa'], false);

echo "Nome do tecido\n";
$t = opiNomeTecido('TEC TUBULAR 90X90X160G');
confere('tubular', $t['tipo'], 'tubular');
confere('gramatura do tecido', $t['gram'], 160);

echo "Mediana\n";
confere('mediana par', round((float) opiMediana([0.055, 0.055, 0.052, 0.0853, 0.06, 0.059, 0.0597, 0.0521]), 4), 0.057);
confere('mediana vazia', opiMediana([]), null);

echo "Pantone\n";
confere('187C tem cor', opiCorPantone('187C') !== '', true);
confere('número solto não casa com outro', opiCorPantone('1187C') === opiCorPantone('187C'), false);

echo "Conferência da prova\n";
$it = ['sac' => opiNomeSacaria('SACARIA 45X85 COM IMPRESSAO LAM BRANCA (CILINDRO 89)'), 'nome' => 'SACARIA 45X85 COM IMPRESSAO LAM BRANCA (CILINDRO 89)', 'tipo' => 'sacaria'];
$prova = ['tamanho' => '45 x 85', 'aprovado_por' => '',
    'faces' => [['nome' => 'Frente', 'area' => '42 x 67', 'margem_lateral_cm' => 1.5, 'margem_topo_cm' => 9, 'margem_base_cm' => 9, 'pantones' => ['Preto']]]];
$c = opiConferirProva($prova, $it);
$por = array_column($c, 3, 0);
confere('tamanho bate', $por['Tamanho'] ?? null, true);
confere('margens da frente fecham a largura', $por['Frente (largura)'] ?? null, true);
confere('aprovação vazia vira aviso', $por['Aprovado por'] ?? null, false);
$prova['tamanho'] = '50 x 80';
$por = array_column(opiConferirProva($prova, $it), 3, 0);
confere('tamanho diferente vira aviso', $por['Tamanho'] ?? null, false);

echo "Um produto por impressão\n";
$itemSac = static fn (int $n, bool $imp) => ['n' => $n, 'tipo' => 'sacaria', 'tem_impressao' => $imp];
$op = ['itens' => [$itemSac(1, false), $itemSac(2, true)], 'tem_impressao' => true, 'tem_bag' => false];
$so = opiSoItem($op, 2);
confere('só o item escolhido', array_column($so['itens'], 'n'), [2]);
confere('total de itens da OP guardado', $so['total_itens'], 2);
confere('folhas do item com impressão', array_column($so['folhas'], 0), ['op', 'impressao', 'corte', 'qualidade']);
$so = opiSoItem($op, 1);
confere('item sem impressão não tem folha de impressão', array_column($so['folhas'], 0), ['op', 'corte', 'qualidade']);
confere('item inexistente', opiSoItem($op, 9), null);

echo "Anexos do Trello\n";
$c = optCandidatos([
    ['id' => 'a', 'name' => 'image.png', 'date' => '2026-12-20'],
    ['id' => 'b', 'name' => 'PROVA-CONTRATUAL-RP-S60X85-02.png', 'date' => '2026-12-16'],
    ['id' => 'c', 'name' => 'image.png', 'date' => '2026-12-17'],
    ['id' => 'd', 'name' => 'pedido.pdf', 'mimeType' => 'application/pdf', 'date' => '2026-12-21'],
]);
confere('prova pelo nome vem primeiro, depois as mais recentes; pdf fora', array_column($c, 'id'), ['b', 'a', 'c']);
confere('sem arte guardada não é válida', optArteValida(null), false);

echo $falhas ? "\n{$falhas} falha(s)\n" : "\nTodos os testes passaram.\n";
exit($falhas ? 1 : 0);
