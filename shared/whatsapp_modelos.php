<?php
declare(strict_types=1);

// ══════════════════════════════════════════════════════════════════════════════
//  DOMBAG — Cadastro de modelos de mensagem do WhatsApp (Cloud API da Meta)
//  Tela: /whatsapp/modelos (modules/whatsapp/modelos.php).
//  Os modelos ficam na conta do WhatsApp Business (WABA), não no banco do
//  sistema: é a Meta que aprova o modelo e só entrega mensagem fora da janela
//  de 24 h por um modelo aprovado. Criar ou editar manda o modelo para análise
//  (status "Em análise"); a Meta responde em minutos ou horas.
//  O editor cobre o caso comum: cabeçalho em texto, corpo, rodapé, botões de
//  resposta rápida e um botão de site com link fixo. Modelo com imagem,
//  vídeo, documento, telefone ou link com variável aparece na lista e pode ser
//  testado e excluído, mas é editado no Gerenciador do WhatsApp da Meta.
// ══════════════════════════════════════════════════════════════════════════════

require_once __DIR__ . '/whatsapp.php';

const WAM_CATEGORIAS = ['UTILITY' => 'Utilidade', 'MARKETING' => 'Marketing'];
const WAM_IDIOMAS    = ['pt_BR' => 'Português (Brasil)', 'en_US' => 'Inglês (EUA)', 'es' => 'Espanhol'];
const WAM_STATUS     = [
    'APPROVED'         => ['Aprovado', 'ok'],
    'PENDING'          => ['Em análise', 'warn'],
    'IN_APPEAL'        => ['Em recurso', 'warn'],
    'REJECTED'         => ['Rejeitado', 'danger'],
    'PAUSED'           => ['Pausado', 'danger'],
    'DISABLED'         => ['Desativado', 'danger'],
    'LIMIT_EXCEEDED'   => ['Limite excedido', 'danger'],
    'PENDING_DELETION' => ['Sendo excluído', 'info'],
    'DELETED'          => ['Excluído', 'info'],
];
const WAM_MAX_CORPO      = 1024;
const WAM_MAX_CABECALHO  = 60;
const WAM_MAX_RODAPE     = 60;
const WAM_MAX_BOTAO      = 25;
const WAM_MAX_RESPOSTAS  = 3;

// Variáveis {{n}} de um texto, na ordem em que aparecem (sem repetir)
function wamVariaveis(string $texto): array
{
    preg_match_all('/\{\{\s*(\d+)\s*\}\}/', $texto, $m);
    return array_values(array_unique(array_map('intval', $m[1])));
}

// Lê um modelo da Graph API no formato da tela
function wamNormalizar(array $m): array
{
    $cab = ['formato' => '', 'texto' => '', 'exemplo' => ''];
    $corpo = '';
    $exCorpo = [];
    $rodape = '';
    $respostas = [];
    $site = ['texto' => '', 'url' => ''];
    $naoEditavel = [];

    foreach ($m['components'] ?? [] as $c) {
        $tipo = strtoupper((string) ($c['type'] ?? ''));
        if ($tipo === 'HEADER') {
            $cab['formato'] = strtoupper((string) ($c['format'] ?? 'TEXT'));
            $cab['texto']   = (string) ($c['text'] ?? '');
            $cab['exemplo'] = (string) ($c['example']['header_text'][0] ?? '');
            if ($cab['formato'] !== 'TEXT') {
                $naoEditavel[] = 'cabeçalho com ' . mb_strtolower($cab['formato']);
            }
        } elseif ($tipo === 'BODY') {
            $corpo   = (string) ($c['text'] ?? '');
            $exCorpo = array_map('strval', $c['example']['body_text'][0] ?? []);
        } elseif ($tipo === 'FOOTER') {
            $rodape = (string) ($c['text'] ?? '');
        } elseif ($tipo === 'BUTTONS') {
            foreach ($c['buttons'] ?? [] as $b) {
                $bt = strtoupper((string) ($b['type'] ?? ''));
                if ($bt === 'QUICK_REPLY') {
                    $respostas[] = (string) ($b['text'] ?? '');
                } elseif ($bt === 'URL' && $site['texto'] === '' && !str_contains((string) ($b['url'] ?? ''), '{{')) {
                    $site = ['texto' => (string) ($b['text'] ?? ''), 'url' => (string) ($b['url'] ?? '')];
                } else {
                    $naoEditavel[] = 'botão ' . mb_strtolower($bt === 'PHONE_NUMBER' ? 'de telefone' : ($bt === 'URL' ? 'de link com variável' : $bt));
                }
            }
        } else {
            $naoEditavel[] = 'componente ' . mb_strtolower($tipo);
        }
    }
    $status = strtoupper((string) ($m['status'] ?? ''));
    if (in_array($status, ['PENDING', 'IN_APPEAL', 'PENDING_DELETION', 'DELETED', 'DISABLED'], true)) {
        $naoEditavel[] = 'status ' . (WAM_STATUS[$status][0] ?? $status);
    }
    $motivo = (string) ($m['rejected_reason'] ?? '');

    return [
        'id'          => (string) ($m['id'] ?? ''),
        'nome'        => (string) ($m['name'] ?? ''),
        'idioma'      => (string) ($m['language'] ?? ''),
        'categoria'   => strtoupper((string) ($m['category'] ?? '')),
        'status'      => $status,
        'motivo'      => $motivo === 'NONE' ? '' : $motivo,
        'cabecalho'   => $cab,
        'corpo'       => $corpo,
        'ex_corpo'    => $exCorpo,
        'rodape'      => $rodape,
        'respostas'   => $respostas,
        'site'        => $site,
        'vars_cab'    => $cab['formato'] === 'TEXT' ? wamVariaveis($cab['texto']) : [],
        'vars_corpo'  => wamVariaveis($corpo),
        'editavel'    => !$naoEditavel,
        'nao_editavel'=> implode(', ', array_unique($naoEditavel)),
    ];
}

// Modelos da conta, em ordem de nome. Devolve [lista, erro].
function wamListar(): array
{
    $cfg = waConfig();
    if ($cfg['WA_TOKEN'] === '' || $cfg['WA_WABA_ID'] === '') {
        return [[], 'Configure o token e o ID da conta do WhatsApp Business em WhatsApp → Parâmetros do WhatsApp.'];
    }
    $lista = [];
    $query = ['fields' => 'id,name,status,category,language,components,rejected_reason', 'limit' => 100];
    $caminho = '/' . rawurlencode($cfg['WA_WABA_ID']) . '/message_templates';
    for ($pagina = 0; $pagina < 10; $pagina++) {          // até 1.000 modelos
        $r = waGraph('GET', $caminho, null, $query);
        if (!$r['ok']) {
            return [$lista, waErroTexto($r)];
        }
        foreach ($r['resposta']['data'] ?? [] as $m) {
            $lista[] = wamNormalizar($m);
        }
        $depois = $r['resposta']['paging']['cursors']['after'] ?? '';
        if ($depois === '' || empty($r['resposta']['paging']['next'])) {
            break;
        }
        $query['after'] = $depois;
    }
    usort($lista, static fn ($a, $b) => [$a['nome'], $a['idioma']] <=> [$b['nome'], $b['idioma']]);
    return [$lista, ''];
}

// Valida o formulário e monta os componentes da Graph API.
// $in: nome, idioma, categoria, cabecalho, ex_cabecalho, corpo, ex_corpo[], rodape, respostas[], site_texto, site_url
// Devolve [componentes, erros].
function wamMontar(array $in, bool $novo): array
{
    $erros = [];
    $txt = static fn ($k) => trim((string) ($in[$k] ?? ''));

    if ($novo) {
        if (!preg_match('/^[a-z][a-z0-9_]{0,511}$/', $txt('nome'))) {
            $erros[] = 'Nome: só letras minúsculas sem acento, números e _ , começando por letra (ex.: aviso_pedido_pronto).';
        }
        if (!isset(WAM_IDIOMAS[$txt('idioma')])) {
            $erros[] = 'Escolha o idioma.';
        }
    }
    if (!isset(WAM_CATEGORIAS[$txt('categoria')])) {
        $erros[] = 'Escolha a categoria.';
    }

    // Variáveis: só {{1}}, {{2}}... em sequência, a partir de 1
    $checaVars = static function (string $texto, string $onde, int $max) use (&$erros): array {
        if (preg_match('/\{\{(?!\s*\d+\s*\}\})[^}]*\}\}/', $texto)) {
            $erros[] = "{$onde}: use variáveis numeradas, como {{1}} e {{2}}.";
            return [];
        }
        $vars = wamVariaveis($texto);
        $ordenadas = $vars;
        sort($ordenadas);
        if ($ordenadas && $ordenadas !== range(1, count($ordenadas))) {
            $erros[] = "{$onde}: as variáveis precisam ser {{1}}, {{2}}... em sequência, sem pular número.";
        }
        if (count($vars) > $max) {
            $erros[] = $max === 1 ? "{$onde}: no máximo uma variável." : "{$onde}: no máximo {$max} variáveis.";
        }
        return $ordenadas;
    };

    $componentes = [];

    // Cabeçalho (texto, opcional, até 1 variável)
    $cab = $txt('cabecalho');
    if ($cab !== '') {
        if (mb_strlen($cab) > WAM_MAX_CABECALHO) {
            $erros[] = 'Cabeçalho: até ' . WAM_MAX_CABECALHO . ' caracteres.';
        }
        if (preg_match('/[\r\n]/', $cab)) {
            $erros[] = 'Cabeçalho: uma linha só.';
        }
        $c = ['type' => 'HEADER', 'format' => 'TEXT', 'text' => $cab];
        if ($checaVars($cab, 'Cabeçalho', 1)) {
            $ex = $txt('ex_cabecalho');
            if ($ex === '') {
                $erros[] = 'Cabeçalho: preencha o exemplo da variável {{1}} (a Meta exige para aprovar).';
            }
            $c['example'] = ['header_text' => [$ex]];
        }
        $componentes[] = $c;
    }

    // Corpo (obrigatório)
    $corpo = trim(str_replace("\r\n", "\n", (string) ($in['corpo'] ?? '')));
    if ($corpo === '') {
        $erros[] = 'Escreva o texto da mensagem.';
    } elseif (mb_strlen($corpo) > WAM_MAX_CORPO) {
        $erros[] = 'Mensagem: até ' . number_format(WAM_MAX_CORPO, 0, ',', '.') . ' caracteres.';
    }
    $c = ['type' => 'BODY', 'text' => $corpo];
    $vars = $checaVars($corpo, 'Mensagem', 100);
    if ($vars) {
        if (preg_match('/^\{\{\s*\d+\s*\}\}/', $corpo) || preg_match('/\{\{\s*\d+\s*\}\}\s*$/u', $corpo)) {
            $erros[] = 'Mensagem: a Meta não aceita variável no começo nem no fim do texto. Escreva algo antes e depois.';
        }
        $ex = array_map(static fn ($v) => trim((string) $v), (array) ($in['ex_corpo'] ?? []));
        $exemplos = [];
        foreach ($vars as $n) {
            $v = $ex[$n - 1] ?? '';
            if ($v === '') {
                $erros[] = "Mensagem: preencha o exemplo da variável {{{$n}}} (a Meta exige para aprovar).";
            }
            $exemplos[] = $v;
        }
        $c['example'] = ['body_text' => [$exemplos]];
    }
    $componentes[] = $c;

    // Rodapé (opcional, sem variável)
    $rod = $txt('rodape');
    if ($rod !== '') {
        if (mb_strlen($rod) > WAM_MAX_RODAPE) {
            $erros[] = 'Rodapé: até ' . WAM_MAX_RODAPE . ' caracteres.';
        }
        if (str_contains($rod, '{{')) {
            $erros[] = 'Rodapé: não aceita variável.';
        }
        $componentes[] = ['type' => 'FOOTER', 'text' => $rod];
    }

    // Botões: respostas rápidas e um botão de site com link fixo
    $botoes = [];
    $respostas = array_values(array_filter(array_map('trim', (array) ($in['respostas'] ?? [])), 'strlen'));
    if (count($respostas) > WAM_MAX_RESPOSTAS) {
        $erros[] = 'No máximo ' . WAM_MAX_RESPOSTAS . ' botões de resposta.';
    }
    foreach ($respostas as $r) {
        if (mb_strlen($r) > WAM_MAX_BOTAO) {
            $erros[] = "Botão \"{$r}\": até " . WAM_MAX_BOTAO . ' caracteres.';
        }
        $botoes[] = ['type' => 'QUICK_REPLY', 'text' => $r];
    }
    $siteTexto = $txt('site_texto');
    $siteUrl   = $txt('site_url');
    if ($siteTexto !== '' || $siteUrl !== '') {
        if ($siteTexto === '' || mb_strlen($siteTexto) > WAM_MAX_BOTAO) {
            $erros[] = 'Botão de site: escreva o texto do botão (até ' . WAM_MAX_BOTAO . ' caracteres).';
        }
        if (!preg_match('~^https?://[^\s{}]+$~i', $siteUrl)) {
            $erros[] = 'Botão de site: informe o link completo, começando com https://.';
        }
        $botoes[] = ['type' => 'URL', 'text' => $siteTexto, 'url' => $siteUrl];
    }
    if ($botoes) {
        $componentes[] = ['type' => 'BUTTONS', 'buttons' => $botoes];
    }

    return [$componentes, $erros];
}

// Cria o modelo na conta. Devolve [status, erros].
function wamCriar(array $in): array
{
    [$componentes, $erros] = wamMontar($in, true);
    if ($erros) {
        return ['', $erros];
    }
    $corpo = ['name' => trim((string) $in['nome']), 'language' => trim((string) $in['idioma']),
              'category' => trim((string) $in['categoria']), 'components' => $componentes];
    $r = waGraph('POST', '/' . rawurlencode(waConfig()['WA_WABA_ID']) . '/message_templates', $corpo);
    if (!$r['ok']) {
        return ['', [wamErroMeta($r)]];
    }
    return [strtoupper((string) ($r['resposta']['status'] ?? 'PENDING')), []];
}

// Edita um modelo existente (nome e idioma não mudam; a categoria só muda se
// ainda não foi aprovado). Modelo aprovado: a Meta aceita 1 edição por dia e
// 10 por mês, e ele volta para análise. Devolve erros (vazio = ok).
function wamEditar(string $id, array $in, string $statusAtual): array
{
    if (!preg_match('/^\d+$/', $id)) {
        return ['Modelo inválido.'];
    }
    [$componentes, $erros] = wamMontar($in, false);
    if ($erros) {
        return $erros;
    }
    $corpo = ['components' => $componentes];
    if ($statusAtual !== 'APPROVED') {
        $corpo['category'] = trim((string) $in['categoria']);
    }
    $r = waGraph('POST', '/' . $id, $corpo);
    return $r['ok'] ? [] : [wamErroMeta($r)];
}

// Exclui só este idioma do modelo (hsm_id). O nome fica bloqueado por 30 dias na Meta.
function wamExcluir(string $id, string $nome): string
{
    if (!preg_match('/^\d+$/', $id) || !preg_match('/^[a-z0-9_]+$/', $nome)) {
        return 'Modelo inválido.';
    }
    $r = waGraph('DELETE', '/' . rawurlencode(waConfig()['WA_WABA_ID']) . '/message_templates', null,
                 ['hsm_id' => $id, 'name' => $nome]);
    return $r['ok'] ? '' : wamErroMeta($r);
}

// Envia o modelo para um número, com os valores das variáveis. '' = enviado.
function wamEnviarTeste(string $numero, array $modelo, string $valorCab, array $valoresCorpo): string
{
    $cfg = waConfig();
    if ($cfg['WA_TOKEN'] === '' || $cfg['WA_PHONE_NUMBER_ID'] === '') {
        return 'WhatsApp Cloud API não configurada (menu WhatsApp → Parâmetros do WhatsApp).';
    }
    $numero = waTelefoneNormalizar($numero);
    if (!$numero) {
        return 'Número inválido. Informe DDD + número (ex.: 14 99999-8888).';
    }
    $limpa = static fn ($v) => trim(preg_replace('/\s+/u', ' ', (string) $v) ?? '');
    $componentes = [];
    if ($modelo['vars_cab']) {
        if ($limpa($valorCab) === '') {
            return 'Preencha o valor da variável do cabeçalho.';
        }
        $componentes[] = ['type' => 'header', 'parameters' => [['type' => 'text', 'text' => $limpa($valorCab)]]];
    }
    if ($modelo['vars_corpo']) {
        $params = [];
        foreach ($modelo['vars_corpo'] as $i => $n) {
            $v = $limpa($valoresCorpo[$i] ?? '');
            if ($v === '') {
                return "Preencha o valor da variável {{{$n}}}.";
            }
            $params[] = ['type' => 'text', 'text' => $v];
        }
        $componentes[] = ['type' => 'body', 'parameters' => $params];
    }
    $template = ['name' => $modelo['nome'], 'language' => ['code' => $modelo['idioma']]];
    if ($componentes) {
        $template['components'] = $componentes;
    }
    $r = waGraph('POST', '/' . rawurlencode($cfg['WA_PHONE_NUMBER_ID']) . '/messages',
                 ['messaging_product' => 'whatsapp', 'to' => $numero, 'type' => 'template', 'template' => $template]);
    return $r['ok'] ? '' : wamErroMeta($r);
}

// Erro da Meta com a explicação que ela manda (error_user_msg), quando houver
function wamErroMeta(array $r): string
{
    $e = $r['resposta']['error'] ?? [];
    $detalhe = trim((string) ($e['error_user_msg'] ?? $e['error_data']['details'] ?? ''));
    $base = waErroTexto($r);
    return $detalhe !== '' && !str_contains($base, $detalhe) ? $detalhe . ' (' . $base . ')' : $base;
}
