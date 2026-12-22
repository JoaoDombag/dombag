<?php
declare(strict_types=1);

// Regras do módulo Compras. Rodar com: php tests/compras/compras_test.php

require_once __DIR__ . '/../../shared/compras.php';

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

echo "Números digitados\n";
confere('milhar e vírgula', cmpNumero('1.234,56'), 1234.56);
confere('com R$', cmpNumero('R$ 66.270,00'), 66270.0);
confere('ponto decimal', cmpNumero('12.5'), 12.5);
confere('milhares com ponto', cmpNumero('1.234.567'), 1234567.0);
confere('inteiro', cmpNumero('10'), 10.0);
confere('mil com ponto', cmpNumero('1.000'), 1000.0);
confere('zero vírgula com ponto', cmpNumero('0.250'), 0.25);
confere('vazio', cmpNumero(''), 0.0);
confere('texto', cmpNumero('abc'), 0.0);

echo "Papéis e ações por etapa\n";
$req = ['REQ_USU_CODIGO' => 5];
$solic = cmpPapel($req, 5, false, false);
$comp  = cmpPapel($req, 7, true, false);
$admin = cmpPapel($req, 9, false, true);
$outro = cmpPapel($req, 8, false, false);
confere('outro usuário não vê', cmpPodeVer($outro), false);
confere('solicitante vê', cmpPodeVer($solic), true);
confere('administrador é comprador', $admin['comprador'], true);
confere('solicitante: requisitada', cmpAcoes('requisitada', $solic), ['editar', 'cancelar']);
confere('solicitante: em cotação não mexe', cmpAcoes('cotacao', $solic), []);
confere('comprador: requisitada', cmpAcoes('requisitada', $comp), ['editar', 'cancelar', 'orcamento']);
confere('comprador: cotação', cmpAcoes('cotacao', $comp), ['cancelar', 'orcamento', 'enviar']);
confere('comprador não aprova', cmpAcoes('aprovacao', $comp), ['cancelar']);
confere('admin aprova', cmpAcoes('aprovacao', $admin), ['cancelar', 'aprovar', 'devolver', 'reprovar']);
confere('comprador vincula na aprovada', cmpAcoes('aprovada', $comp), ['cancelar', 'vincular']);
confere('recebida: só vincular mais', cmpAcoes('recebida', $comp), ['vincular']);
confere('cancelada: nada', cmpAcoes('cancelada', $admin), []);
confere('reprovada: nada', cmpAcoes('reprovada', $comp), []);

echo "Quem vê valores\n";
confere('solicitante comum não vê', cmpVeValores($solic), false);
confere('comprador vê', cmpVeValores($comp), true);
confere('administrador vê', cmpVeValores($admin), true);
confere('detalhe da aprovação escondido', cmpDetalheVisivel('Compra aprovada', 'Casa das Agulhas · R$ 890,00', false), '');
confere('detalhe do orçamento escondido', cmpDetalheVisivel('Orçamento incluído', 'X · R$ 1,00', false), '');
confere('motivo da reprovação aparece', cmpDetalheVisivel('Compra reprovada', 'Sem verba', false), 'Sem verba');
confere('motivo do cancelamento aparece', cmpDetalheVisivel('Requisição cancelada', 'Duplicada', false), 'Duplicada');
confere('comprador vê o detalhe', cmpDetalheVisivel('Compra aprovada', 'R$ 1,00', true), 'R$ 1,00');

echo "Aprovador escolhido em Parâmetros\n";
$aprov = cmpPapel($req, 6, false, false, true);
confere('aprovador vê a requisição', cmpPodeVer($aprov), true);
confere('aprovador vê valores', cmpVeValores($aprov), true);
confere('aprovador aprova', cmpAcoes('aprovacao', $aprov), ['aprovar', 'devolver', 'reprovar']);
confere('aprovador não cota', cmpAcoes('cotacao', $aprov), []);
confere('admin é aprovador', $admin['aprovador'], true);
confere('comprador não é aprovador', $comp['aprovador'], false);

echo "Mensagem de aprovação\n";
$rq = ['REQ_CODIGO' => 12, 'SOLICITANTE' => 'Maria', 'REQ_PRIORIDADE' => 'urgente',
       'ITENS' => [['RQI_DESCRICAO' => 'Agulha DBx1'], ['RQI_DESCRICAO' => 'Linha']]];
$rec = ['ORC_FORNECEDOR' => 'Casa das Agulhas', 'ORC_VALOR' => 890, 'ORC_FRETE' => 10];
confere('texto completo', cmpTextoAprovacao($rq, $rec, 2, 'Ana', 'https://x/compras/requisicao?id=12'),
    'a compra nº 12 (Agulha DBx1 e mais 1 item(ns), pedida por Maria) aguarda a sua aprovação. Ana recomenda Casa das Agulhas por R$ 900,00, entre 2 orçamentos. URGENTE. Para aprovar, acesse https://x/compras/requisicao?id=12');
$t = cmpTextoAprovacao(['REQ_CODIGO' => 3, 'SOLICITANTE' => "Jo\não", 'ITENS' => [['RQI_DESCRICAO' => "Fita\t crepe"]]], null, 0, '', 'L');
confere('sem quebra de linha', $t, 'a compra nº 3 (Fita crepe, pedida por Jo ão) aguarda a sua aprovação. Para aprovar, acesse L');

echo "Mensagem de aprovação (modelo próprio)\n";
$rqm = ['REQ_CODIGO' => 7, 'SOLICITANTE' => "Maria\nSouza", 'REQ_PRIORIDADE' => 'urgente', 'ITENS' => [
    ['RQI_DESCRICAO' => 'Agulha', 'RQI_QTD' => 1000, 'RQI_UNIDADE' => 'UN'], ['RQI_DESCRICAO' => 'Linha', 'RQI_QTD' => 10, 'RQI_UNIDADE' => 'CX'],
    ['RQI_DESCRICAO' => 'Fita', 'RQI_QTD' => 2.5, 'RQI_UNIDADE' => ''], ['RQI_DESCRICAO' => 'Cola', 'RQI_QTD' => 1, 'RQI_UNIDADE' => 'L']]];
$pm = cmpParamsAprovacao($rqm, $rec, 3, 'https://x/compras/requisicao?id=7');
confere('8 variáveis', count($pm), 8);
confere('número', $pm[0], '7');
confere('itens com quantidade e resto', $pm[1], 'Agulha (1.000 UN), Linha (10 CX), Fita (2,5) e mais 1');
confere('solicitante em uma linha', $pm[2], 'Maria Souza');
confere('urgente destacado', $pm[3], '🔴 URGENTE');
confere('fornecedor e valor', [$pm[4], $pm[5], $pm[6]], ['Casa das Agulhas', 'R$ 900,00', '3']);
confere('nenhuma variável com quebra de linha', array_filter($pm, fn($v) => preg_match('/[\r\n\t]/', $v)), []);
$corpoModelo = CMP_MODELO_APROVACAO['components'][0]['text'];
preg_match_all('/\{\{(\d+)\}\}/', $corpoModelo, $mm);
confere('modelo usa {{1}} a {{8}} em sequência', array_map('intval', $mm[1]), range(1, 8));
confere('modelo não começa nem termina com variável', (bool) preg_match('/^\{\{|\}\}\s*$/', $corpoModelo), false);
confere('exemplo tem 8 valores', count(CMP_MODELO_APROVACAO['components'][0]['example']['body_text'][0]), 8);
$livre = cmpTextoAprovacaoLivre($pm);
confere('texto livre sem variável sobrando', str_contains($livre, '{{'), false);
confere('texto livre em várias linhas', substr_count($livre, "\n") > 8, true);
confere('texto livre traz o link', str_contains($livre, "acesse:\nhttps://x/compras/requisicao?id=7"), true);
confere('item longo cortado', mb_strlen(cmpLinha(str_repeat('a', 400), 300)), 300);

echo "Validação da requisição\n";
$post = [
    'item_desc' => ['Linha de costura 20/6', '', 'Agulha'], 'item_qtd' => ['10', '', '1.000'],
    'item_un' => ['cx', '', 'un'], 'item_pro' => ['321', '', ''], 'item_obs' => ['branca', '', ''],
    'justificativa' => 'Reposição', 'necessidade' => '2026-12-20', 'prioridade' => 'urgente', 'setor' => 'Costura',
];
[$d, $erros] = cmpValidarRequisicao($post, '2026-12-17');
confere('sem erros', $erros, []);
confere('linha vazia some', count($d['itens']), 2);
confere('unidade em maiúscula', $d['itens'][0]['unidade'], 'CX');
confere('produto do ERP', $d['itens'][0]['pro'], 321);
confere('quantidade pt-BR', $d['itens'][1]['qtd'], 1000.0);
confere('prioridade', $d['prioridade'], 'urgente');
[, $erros] = cmpValidarRequisicao(['item_desc' => ['X'], 'item_qtd' => ['0'], 'justificativa' => ''], '2026-12-17');
confere('sem quantidade e sem justificativa', $erros, ['O item 1 está sem quantidade.', 'Explique para que é a compra.']);
[, $erros] = cmpValidarRequisicao(['justificativa' => 'x'], '2026-12-17');
confere('sem itens', $erros, ['Informe pelo menos um item.']);
[$d, $erros] = cmpValidarRequisicao(array_merge($post, ['necessidade' => '2026-12-01', 'prioridade' => 'xx']), '2026-12-17');
confere('data passada', $erros, ['A data de necessidade já passou.']);
confere('prioridade inválida vira normal', $d['prioridade'], 'normal');

echo "Validação do orçamento\n";
[$o, $erros] = cmpValidarOrcamento(['fornecedor' => 'Multi Fitas', 'valor' => '12.503,04', 'frete' => '150', 'prazo' => '7',
    'cnpj' => '11.425.462/0001-77', 'recomendado' => '1']);
confere('orçamento ok', $erros, []);
confere('valor', $o['valor'], 12503.04);
confere('cnpj só dígitos', $o['cnpj'], '11425462000177');
confere('prazo', $o['prazo'], 7);
confere('recomendado', $o['recomendado'], true);
[, $erros] = cmpValidarOrcamento(['fornecedor' => '', 'valor' => '0', 'prazo' => 'abc', 'cnpj' => '123']);
confere('orçamento inválido', $erros, ['Informe o fornecedor.', 'Informe o valor dos itens.', 'Prazo de entrega em dias (0 a 365).', 'CNPJ/CPF do fornecedor incompleto.']);

echo "Orçamento por item e link\n";
$itensReq = [['RQI_CODIGO' => 11, 'RQI_QTD' => 100], ['RQI_CODIGO' => 12, 'RQI_QTD' => 12], ['RQI_CODIGO' => 13, 'RQI_QTD' => 2]];
[$o, $erros] = cmpValidarOrcamento(['fornecedor' => 'A', 'por_item' => '1', 'valor' => '999',
    'item_preco' => [11 => '0,0545', 12 => '25,50', 13 => '']], $itensReq);
confere('por item sem erros', $erros, []);
confere('valor é a soma (ignora o digitado)', $o['valor'], 311.45);
confere('item em branco fica de fora', array_keys($o['itens']), [11, 12]);
confere('preço unitário com 4 casas', $o['itens'][11], ['unit' => 0.0545, 'total' => 5.45]);
[, $erros] = cmpValidarOrcamento(['fornecedor' => 'A', 'por_item' => '1', 'item_preco' => [11 => '', 12 => '0']], $itensReq);
confere('por item sem nenhum preço', $erros, ['Informe o preço de pelo menos um item.']);
[, $erros] = cmpValidarOrcamento(['fornecedor' => 'A', 'por_item' => '1', 'item_preco' => [99 => '5']], $itensReq);
confere('item de outra requisição é ignorado', $erros, ['Informe o preço de pelo menos um item.']);
confere('link com https', cmpLink('https://loja.com.br/p?id=1'), 'https://loja.com.br/p?id=1');
confere('link sem protocolo ganha https', cmpLink('www.mercadolivre.com.br/agulha'), 'https://www.mercadolivre.com.br/agulha');
confere('link vazio', cmpLink('  '), '');
confere('javascript recusado', cmpLink('javascript:alert(1)'), null);
confere('texto sem domínio recusado', cmpLink('proposta do joão'), null);
[$o, $erros] = cmpValidarOrcamento(['fornecedor' => 'A', 'valor' => '10', 'link' => 'ftp://x.com']);
confere('link inválido acusa erro', $erros, ['O link não parece um endereço de site (ex.: https://loja.com.br/produto).']);
confere('preço unitário', cmpMoedaUnit(0.0545), 'R$ 0,0545');
confere('preço redondo com 2 casas', cmpMoedaUnit(25.5), 'R$ 25,50');

echo "Comparativo por item\n";
$its = [['RQI_CODIGO' => 11], ['RQI_CODIGO' => 12]];
$orcs = [['ORC_CODIGO' => 1, 'ORC_POR_ITEM' => 1], ['ORC_CODIGO' => 2, 'ORC_POR_ITEM' => 1], ['ORC_CODIGO' => 3, 'ORC_POR_ITEM' => 0]];
$pre = [1 => [11 => ['unit' => 2.0, 'total' => 200.0], 12 => ['unit' => 5.0, 'total' => 60.0]], 2 => [11 => ['unit' => 1.5, 'total' => 150.0]]];
$c = cmpComparativo($its, $orcs, $pre);
confere('menor do item 11', $c[0]['menor'], [2]);
confere('item 12 só um cotou', $c[1]['menor'], [1]);
confere('quem não cotou fica null', $c[1]['precos'][2], null);
confere('orçamento só com total fica null', $c[0]['precos'][3], null);
confere('por item com tudo cotado é completo', cmpOrcamentoCompleto($orcs[0], 2, $pre), true);
confere('por item faltando item é incompleto', cmpOrcamentoCompleto($orcs[1], 2, $pre), false);
confere('só total é completo', cmpOrcamentoCompleto($orcs[2], 2, $pre), true);

echo "Envio para aprovação\n";
confere('sem orçamento', cmpMotivoNaoEnviar([]), 'Cadastre pelo menos um orçamento antes de enviar para aprovação.');
confere('sem recomendado', cmpMotivoNaoEnviar([['ORC_RECOMENDADO' => 0]]), 'Marque qual orçamento você recomenda (um só).');
confere('com recomendado', cmpMotivoNaoEnviar([['ORC_RECOMENDADO' => 0], ['ORC_RECOMENDADO' => 1]]), null);

echo "Entradas sugeridas\n";
$orc = ['FOR_CODIGO' => 10, 'ORC_CNPJ' => '', 'ORC_VALOR' => 1000, 'ORC_FRETE' => 50];
$l = cmpOrdenarEntradas([
    ['cmp_codigo' => 1, 'for_codigo' => 99, 'for_cnpj' => '', 'total' => 1050],
    ['cmp_codigo' => 2, 'for_codigo' => 10, 'for_cnpj' => '', 'total' => 2000],
    ['cmp_codigo' => 3, 'for_codigo' => 10, 'for_cnpj' => '', 'total' => 1049.5],
], $orc);
confere('fornecedor aprovado primeiro, menor diferença', array_column($l, 'cmp_codigo'), [3, 2, 1]);
confere('diferença', $l[0]['diferenca'], -0.5);
$l = cmpOrdenarEntradas([['cmp_codigo' => 4, 'for_codigo' => 55, 'for_cnpj' => '11.425.462/0001-77', 'total' => 1]],
    ['FOR_CODIGO' => 0, 'ORC_CNPJ' => '11425462000177', 'ORC_VALOR' => 1, 'ORC_FRETE' => 0]);
confere('casa pelo CNPJ', $l[0]['mesmo_fornecedor'], true);
confere('sem orçamento não calcula diferença', cmpOrdenarEntradas([['cmp_codigo' => 1, 'for_codigo' => 1, 'total' => 5]], null)[0]['diferenca'], null);

echo "Anexos\n";
confere('pdf aceito', (bool) preg_match('/^req7_[0-9a-f]{16}\.pdf$/', (string) cmpNomeAnexo('Proposta Final.PDF', 7)), true);
confere('php recusado', cmpNomeAnexo('x.php', 7), null);
confere('sem extensão recusado', cmpNomeAnexo('arquivo', 7), null);

echo $falhas === 0 ? "\nTodos os testes passaram.\n" : "\n{$falhas} falha(s).\n";
exit($falhas === 0 ? 0 : 1);
