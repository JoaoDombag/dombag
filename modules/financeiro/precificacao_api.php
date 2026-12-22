<?php
declare(strict_types=1);
require_once $_SERVER['DOCUMENT_ROOT'] . '/config/config.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/modules/login/auth.php';

// ══════════════════════════════════════════════════════════════════════════════
//  DOMBAG — Precificação 2027: dados da calculadora (só administradores)
//  GET  ?acao=base[&nova=1]     base de estoque (materiais, custo, últimas NFs)
//  GET  ?acao=item&cod=N         um material fora da base
//  GET  ?acao=catalogo&grupos=A,B produtos dos grupos, com saldo
//  GET  ?acao=produtos&q=texto   busca de produto
//  GET  ?acao=consumo&id=N       consumo real nos apontamentos
//  GET  ?acao=estado[&ano=2026]  último orçamento salvo do usuário (2026: outra tabela)
//  POST ?acao=estado             grava o orçamento (JSON: {S, P, em})
//  POST ?acao=ficha              lê a ficha técnica com a IA (JSON: {prompt, imagens})
// ══════════════════════════════════════════════════════════════════════════════

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function pzResponder(int $cod, array $dados): never
{
    http_response_code($cod);
    echo json_encode($dados, JSON_UNESCAPED_UNICODE);
    exit;
}

$pdo = dbPDO();
$st = $pdo->prepare('SELECT USU_ADMIN FROM USUARIOS WHERE USU_CODIGO = :c');
$st->execute([':c' => usuCodigo()]);
if (empty($st->fetchColumn())) pzResponder(403, ['erro' => 'Só administradores usam a Precificação.']);

require_once $_SERVER['DOCUMENT_ROOT'] . '/shared/precificacao.php';

$acao = (string) ($_GET['acao'] ?? '');
$post = $_SERVER['REQUEST_METHOD'] === 'POST';

if ($post) {
    // Mesma origem e token da página (o navegador manda o cabeçalho; outro site não consegue)
    if (!hash_equals((string) ($_SESSION['pz_csrf'] ?? ''), (string) ($_SERVER['HTTP_X_PZ_TOKEN'] ?? ''))) {
        pzResponder(403, ['erro' => 'Sessão expirada: recarregue a página.']);
    }
    $corpo = json_decode((string) file_get_contents('php://input'), true);
    if (!is_array($corpo)) pzResponder(400, ['erro' => 'Dados inválidos.']);
}

try {
    switch ($acao) {
        case 'estado':
            $tabEstado = ($_GET['ano'] ?? '') === '2026' ? 'PRECIFICACAO_ESTADO_2026' : 'PRECIFICACAO_ESTADO';
            if ($post) {
                $s = (string) ($corpo['S'] ?? '');
                $p = (string) ($corpo['P'] ?? '');
                if ($s === '' || strlen($s) + strlen($p) > 2000000 || !is_array(json_decode($s, true))) pzResponder(400, ['erro' => 'Orçamento inválido.']);
                $pdo->prepare('INSERT INTO ' . $tabEstado . ' (USU_CODIGO, PZE_ORCAMENTO, PZE_PARAMETROS, PZE_EM)
                               VALUES (?, ?, ?, ?)
                               ON DUPLICATE KEY UPDATE PZE_ORCAMENTO = VALUES(PZE_ORCAMENTO), PZE_PARAMETROS = VALUES(PZE_PARAMETROS), PZE_EM = VALUES(PZE_EM)')
                    ->execute([usuCodigo(), $s, $p, (int) ($corpo['em'] ?? 0)]);
                pzResponder(200, ['ok' => true]);
            }
            $st = $pdo->prepare('SELECT PZE_ORCAMENTO, PZE_PARAMETROS, PZE_EM FROM ' . $tabEstado . ' WHERE USU_CODIGO = ?');
            $st->execute([usuCodigo()]);
            $l = $st->fetch(PDO::FETCH_ASSOC);
            pzResponder(200, $l ? ['existe' => true, 'S' => $l['PZE_ORCAMENTO'], 'P' => $l['PZE_PARAMETROS'], 'em' => (int) $l['PZE_EM']] : ['existe' => false]);

        case 'ficha':
            if (!$post) pzResponder(405, ['erro' => 'Use POST.']);
            $prompt = (string) ($corpo['prompt'] ?? '');
            if ($prompt === '' || strlen($prompt) > 40000) pzResponder(400, ['erro' => 'Ficha sem conteúdo.']);
            $imagens = [];
            foreach (array_slice((array) ($corpo['imagens'] ?? []), 0, 3) as $im) {
                $mime = (string) ($im['mime'] ?? '');
                $b64 = (string) ($im['b64'] ?? '');
                if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true) || $b64 === '' || strlen($b64) > 8000000) continue;
                $imagens[] = ['mime' => $mime, 'b64' => $b64];
            }
            pzResponder(200, ['ficha' => pzLerFicha($prompt, $imagens)]);
    }

    if ($post) pzResponder(400, ['erro' => 'Ação desconhecida.']);
    $pg = dbPG();
    if (!$pg) pzResponder(503, ['erro' => 'Sem conexão com o Yzidro.']);
    switch ($acao) {
        case 'base':
            pzResponder(200, pzBase($pg, !empty($_GET['nova'])));
        case 'item':
            $it = pzItem($pg, (int) ($_GET['cod'] ?? 0));
            pzResponder($it ? 200 : 404, $it ?? ['erro' => 'Código não encontrado no Yzidro.']);
        case 'catalogo':
            pzResponder(200, ['itens' => pzCatalogo($pg, array_map('trim', explode(',', (string) ($_GET['grupos'] ?? ''))))]);
        case 'produtos':
            pzResponder(200, ['itens' => pzProdutos($pg, (string) ($_GET['q'] ?? ''))]);
        case 'consumo':
            pzResponder(200, pzConsumo($pg, (int) ($_GET['id'] ?? 0)));
    }
    pzResponder(400, ['erro' => 'Ação desconhecida.']);
} catch (Throwable $e) {
    pzResponder(500, ['erro' => $e->getMessage()]);
}
