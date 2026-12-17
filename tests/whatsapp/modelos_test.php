<?php
declare(strict_types=1);

// Modelos de mensagem do WhatsApp: validação do formulário e leitura dos
// modelos da Meta. Não chama a Graph API.
// Rodar com: php tests/whatsapp/modelos_test.php

$_SERVER['DOCUMENT_ROOT'] = dirname(__DIR__, 2);
require_once __DIR__ . '/../../shared/whatsapp_modelos.php';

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
// Algum erro contém o trecho?
function temErro(array $erros, string $trecho): bool
{
    foreach ($erros as $e) {
        if (str_contains($e, $trecho)) {
            return true;
        }
    }
    return false;
}

$base = ['nome' => 'aviso_pedido', 'idioma' => 'pt_BR', 'categoria' => 'UTILITY',
         'corpo' => 'Olá, {{1}}! Seu pedido {{2}} está pronto.', 'ex_corpo' => ['Maria', '4154']];

// ── Modelo válido ─────────────────────────────────────────────────────────────
[$comp, $erros] = wamMontar($base + ['cabecalho' => 'Pedido {{1}}', 'ex_cabecalho' => '4154', 'rodape' => 'Dom Bag',
    'respostas' => ['Ok', '', 'Ligar depois'], 'site_texto' => 'Ver site', 'site_url' => 'https://dombag.com.br'], true);
confere('modelo completo sem erros', $erros, []);
confere('componentes na ordem', array_column($comp, 'type'), ['HEADER', 'BODY', 'FOOTER', 'BUTTONS']);
confere('exemplo do cabeçalho', $comp[0]['example'], ['header_text' => ['4154']]);
confere('exemplos do corpo', $comp[1]['example'], ['body_text' => [['Maria', '4154']]]);
confere('botões: respostas vazias saem', array_column($comp[3]['buttons'], 'type'), ['QUICK_REPLY', 'QUICK_REPLY', 'URL']);

[$comp, $erros] = wamMontar(['categoria' => 'MARKETING', 'corpo' => 'Texto sem variável.'], false);
confere('edição não pede nome nem idioma', $erros, []);
confere('sem variável não manda exemplo', isset($comp[0]['example']), false);

// ── Erros ─────────────────────────────────────────────────────────────────────
$erro = static fn (array $mudar, bool $novo = true) => wamMontar(array_merge($base, $mudar), $novo)[1];
confere('nome com maiúscula', temErro($erro(['nome' => 'Aviso_Pedido']), 'Nome:'), true);
confere('nome com espaço', temErro($erro(['nome' => 'aviso pedido']), 'Nome:'), true);
confere('nome começando com número', temErro($erro(['nome' => '1aviso']), 'Nome:'), true);
confere('categoria inválida', temErro($erro(['categoria' => 'AUTHENTICATION']), 'categoria'), true);
confere('corpo vazio', temErro($erro(['corpo' => '  ']), 'Escreva o texto'), true);
confere('variável no começo', temErro($erro(['corpo' => '{{1}}, seu pedido {{2}} saiu.']), 'começo nem no fim'), true);
confere('variável no fim', temErro($erro(['corpo' => 'Seu pedido {{1}} saiu para {{2}}']), 'começo nem no fim'), true);
confere('variável seguida de ponto final é aceita', $erro(['corpo' => 'Seu pedido {{1}} saiu para {{2}}.']), []);
confere('variável pulando número', temErro($erro(['corpo' => 'Pedido {{1}} e {{3}} prontos.']), 'em sequência'), true);
confere('variável com nome', temErro($erro(['corpo' => 'Olá {{nome}}, tudo certo.']), 'numeradas'), true);
confere('exemplo faltando', temErro($erro(['ex_corpo' => ['Maria']]), '{{2}}'), true);
confere('cabeçalho com 2 variáveis', temErro($erro(['cabecalho' => '{{1}} e {{2}}', 'ex_cabecalho' => 'x']), 'no máximo uma'), true);
confere('cabeçalho sem exemplo', temErro($erro(['cabecalho' => 'Pedido {{1}}']), 'Cabeçalho: preencha'), true);
confere('cabeçalho longo', temErro($erro(['cabecalho' => str_repeat('a', 61)]), 'Cabeçalho: até'), true);
confere('rodapé com variável', temErro($erro(['rodape' => 'Até {{1}}']), 'Rodapé: não aceita'), true);
confere('corpo longo', temErro($erro(['corpo' => str_repeat('a', 1025)]), 'Mensagem: até'), true);
confere('quatro respostas', temErro($erro(['respostas' => ['a', 'b', 'c', 'd']]), 'No máximo 3'), true);
confere('botão de site sem https', temErro($erro(['site_texto' => 'Site', 'site_url' => 'dombag.com.br']), 'https://'), true);
confere('botão de site sem texto', temErro($erro(['site_url' => 'https://dombag.com.br']), 'texto do botão'), true);

// ── Leitura de um modelo da Meta ──────────────────────────────────────────────
$m = wamNormalizar(['id' => '1', 'name' => 'aviso', 'language' => 'pt_BR', 'status' => 'APPROVED', 'category' => 'UTILITY',
    'rejected_reason' => 'NONE', 'components' => [
        ['type' => 'HEADER', 'format' => 'TEXT', 'text' => 'Pedido {{1}}', 'example' => ['header_text' => ['4154']]],
        ['type' => 'BODY', 'text' => 'Olá {{1}}, pedido {{2}} pronto.', 'example' => ['body_text' => [['Ana', '9']]]],
        ['type' => 'FOOTER', 'text' => 'Dom Bag'],
        ['type' => 'BUTTONS', 'buttons' => [['type' => 'QUICK_REPLY', 'text' => 'Ok'], ['type' => 'URL', 'text' => 'Site', 'url' => 'https://a.b']]],
    ]]);
confere('lê variáveis do corpo', $m['vars_corpo'], [1, 2]);
confere('lê variável do cabeçalho', $m['vars_cab'], [1]);
confere('lê exemplos', $m['ex_corpo'], ['Ana', '9']);
confere('motivo NONE vira vazio', $m['motivo'], '');
confere('aprovado com texto é editável', $m['editavel'], true);

$m = wamNormalizar(['id' => '2', 'name' => 'img', 'status' => 'APPROVED', 'components' => [
    ['type' => 'HEADER', 'format' => 'IMAGE'], ['type' => 'BODY', 'text' => 'Oi'],
    ['type' => 'BUTTONS', 'buttons' => [['type' => 'PHONE_NUMBER', 'text' => 'Ligar', 'phone_number' => '+55']]]]]);
confere('imagem e telefone não são editáveis aqui', $m['editavel'], false);
confere('explica por que não edita', $m['nao_editavel'], 'cabeçalho com image, botão de telefone');

$m = wamNormalizar(['id' => '3', 'name' => 'x', 'status' => 'PENDING', 'components' => [['type' => 'BODY', 'text' => 'Oi']]]);
confere('em análise não edita', $m['editavel'], false);

echo $falhas ? "\n{$falhas} falha(s)\n" : "\nTodos os testes passaram.\n";
exit($falhas ? 1 : 0);
