<?php
declare(strict_types=1);
require_once $_SERVER['DOCUMENT_ROOT'] . '/config/config.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/modules/login/auth.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/shared/compras_ui.php';

// ══════════════════════════════════════════════════════════════════════════════
//  DOMBAG — Compras: listas de requisições
//    /compras            Minhas requisições (qualquer usuário)
//    /compras/cotacoes   fila do comprador (para cotar, aguardando nota, todas)
//    /compras/aprovacao  fila do administrador (aguardando aprovação)
//  A permissão de /compras/cotacoes é o que faz alguém ser comprador.
// ══════════════════════════════════════════════════════════════════════════════

$eu = usuCodigo();

// ── Busca de produtos do Yzidro (formulário da requisição) ────────────────────
if (($_GET['acao'] ?? '') === 'produtos') {
    header('Content-Type: application/json; charset=utf-8');
    try {
        echo json_encode(cmpBuscarProdutos(dbPG(), (string) ($_GET['q'] ?? '')), JSON_UNESCAPED_UNICODE);
    } catch (Throwable $ex) {
        echo '[]';
    }
    exit;
}

// ── Salvar requisição (nova ou alteração) ─────────────────────────────────────
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    header('Content-Type: application/json; charset=utf-8');
    $resp = static fn (array $d) => exit(json_encode($d, JSON_UNESCAPED_UNICODE));
    if (!hash_equals(cmpCsrf(), (string) ($_POST['csrf'] ?? ''))) {
        $resp(['ok' => false, 'msg' => 'Sessão expirada. Recarregue a página e tente de novo.']);
    }
    if (($_POST['acao'] ?? '') !== 'salvar_requisicao') {
        $resp(['ok' => false, 'msg' => 'Ação desconhecida.']);
    }
    try {
        $id = (int) ($_POST['id'] ?? 0);
        if ($id > 0) {
            $req = cmpRequisicao($id);
            $papel = $req ? cmpPapel($req, $eu, cmpEhComprador($eu), cmpEhAdmin($eu), cmpEhAprovador($eu)) : null;
            if (!$req || !in_array('editar', cmpAcoes($req['REQ_STATUS'], $papel), true)) {
                $resp(['ok' => false, 'msg' => 'Esta requisição não pode mais ser alterada.']);
            }
        }
        [$d, $erros] = cmpValidarRequisicao($_POST, date('Y-m-d'));
        if ($id > 0 && $erros && $d['necessidade'] !== null && $d['necessidade'] === ($req['REQ_NECESSIDADE'] ?? null)) {
            // Alterar uma requisição antiga não obriga a trocar a data que já venceu
            $erros = array_values(array_diff($erros, ['A data de necessidade já passou.']));
        }
        if ($erros) {
            $resp(['ok' => false, 'msg' => implode(' ', $erros)]);
        }
        $novo = cmpSalvarRequisicao($id, $eu, $d);
        $resp(['ok' => true, 'msg' => 'Requisição salva.', 'id' => $novo]);
    } catch (Throwable $ex) {
        error_log('[COMPRAS] ' . $ex->getMessage());
        $resp(['ok' => false, 'msg' => 'Erro ao salvar. Tente de novo.']);
    }
}

// ── Lista ─────────────────────────────────────────────────────────────────────
$e     = static fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$rota  = rtrim((string) strtok($_SERVER['REQUEST_URI'] ?? '/compras', '?'), '/');
$erro  = '';
$lista = [];
$n     = [];
$comprador = $admin = $aprovador = false;
try {
    $admin     = cmpEhAdmin($eu);
    $comprador = cmpEhComprador($eu);
    $aprovador = cmpEhAprovador($eu);
    $pedida    = (string) ($_GET['aba'] ?? '');
    if ($rota === '/compras/aprovacao') {
        $aba = 'aprovar';
    } elseif ($rota === '/compras/cotacoes') {
        $aba = in_array($pedida, ['cotar', 'aprovar', 'nota', 'concluidas', 'todas'], true) ? $pedida : 'cotar';
    } else {
        // Aprovador escolhido em Parâmetros (sem ser admin) aprova por aqui
        $aba = $pedida === 'aprovar' && $aprovador ? 'aprovar' : 'minhas';
    }
    // Só comprador, aprovador e administrador veem requisições dos outros
    if ($aba !== 'minhas' && !$comprador && !($aprovador && $aba === 'aprovar')) {
        $aba = 'minhas';
    }
    $busca = mb_substr(trim((string) ($_GET['q'] ?? '')), 0, 80);
    $lista = cmpListar($aba, $eu, $busca);
    $n     = cmpContagens($eu);
} catch (Throwable $ex) {
    error_log('[COMPRAS] ' . $ex->getMessage());
    $aba   = 'minhas';
    $busca = '';
    $erro  = 'Não foi possível ler as requisições. Entre de novo no sistema para concluir a atualização do banco e recarregue.';
}

$titulos = [
    'minhas'     => ['Requisições de Compra', 'O que você pediu para comprar e em que passo está.'],
    'cotar'      => ['Cotações', 'Requisições esperando orçamento. Abra, cadastre os orçamentos e envie para aprovação.'],
    'aprovar'    => ['Aprovação de Compras', 'Compras cotadas esperando a decisão do administrador.'],
    'nota'       => ['Aguardando nota', 'Compras aprovadas. Quando a nota for lançada no Yzidro, abra a requisição e vincule a entrada.'],
    'concluidas' => ['Requisições concluídas', 'Com entrada vinculada, reprovadas ou canceladas.'],
    'todas'      => ['Todas as requisições', 'Todas as requisições de compra, de todos os usuários.'],
];
[$tit, $sub] = $titulos[$aba];
$hoje = date('Y-m-d');
?>
<!DOCTYPE html>
<html lang="pt-br" data-theme="<?= $e(dombagTema()) ?>">
<head>
<?= cmpHead($tit) ?>
</head>
<body>
<div class="app-wrapper">
  <?php include $_SERVER['DOCUMENT_ROOT'] . '/shared/sidebar.php'; ?>
  <div class="main">
    <header class="topbar">
      <div class="topbar-left"><div class="page-title">
        <h1><?= $e($tit) ?></h1>
        <p><?= $e($sub) ?></p>
      </div></div>
      <div class="topbar-actions">
        <button class="btn-primary" type="button" onclick="Compras.abrirRequisicao()">Nova requisição</button>
      </div>
    </header>
    <div class="content">
      <?= cmpAbas($aba, $n, $comprador, $admin, $aprovador) ?>
      <?php if ($erro !== ''): ?>
        <div class="cmp-aviso alert-err"><?= $e($erro) ?></div>
      <?php else: ?>
        <div class="panel">
          <div class="panel-header">
            <span class="panel-title"><?= count($lista) ?> requisiç<?= count($lista) === 1 ? 'ão' : 'ões' ?><?= count($lista) >= 300 ? ' (as 300 mais recentes)' : '' ?></span>
            <form method="get" style="display:flex;gap:8px;align-items:center;">
              <?php if ($rota === '/compras/cotacoes' || $aba === 'aprovar'): ?><input type="hidden" name="aba" value="<?= $e($aba) ?>"><?php endif; ?>
              <input class="filter-input" type="search" name="q" value="<?= $e($busca) ?>" placeholder="Nº, item, setor, pessoa ou NF" aria-label="Buscar requisição">
              <button class="btn-secondary" type="submit">Buscar</button>
            </form>
          </div>
          <?php if (!$lista): ?>
            <div class="empty-state"><p><?= $busca !== '' ? 'Nenhuma requisição encontrada.' : ($aba === 'minhas' ? 'Você ainda não fez nenhuma requisição. Clique em Nova requisição.' : 'Nada por aqui agora.') ?></p></div>
          <?php else: ?>
            <div class="table-wrap">
              <table>
                <thead><tr>
                  <th>Nº</th><th>Itens</th><th>Solicitante</th><th>Aberta em</th><th>Precisa até</th>
                  <th>Fornecedor</th><?php if ($comprador || $aprovador): ?><th class="td-right">Valor</th><?php endif; ?><th>Situação</th>
                </tr></thead>
                <tbody>
                <?php foreach ($lista as $r):
                    $ativo = in_array($r['REQ_STATUS'], ['requisitada', 'cotacao', 'aprovacao', 'aprovada'], true);
                    $atras = $ativo && $r['REQ_NECESSIDADE'] && $r['REQ_NECESSIDADE'] < $hoje;
                    $forn  = $r['FORN_APROVADO'] ?: ($comprador || $aprovador ? $r['FORN_RECOMENDADO'] : '');
                    $valor = $r['VALOR_APROVADO'] ?? $r['VALOR_RECOMENDADO']; ?>
                  <tr class="cmp-linha" onclick="location.href='/compras/requisicao?id=<?= (int) $r['REQ_CODIGO'] ?>'">
                    <td class="td-nowrap"><a href="/compras/requisicao?id=<?= (int) $r['REQ_CODIGO'] ?>"><b><?= (int) $r['REQ_CODIGO'] ?></b></a>
                      <?= $r['REQ_PRIORIDADE'] === 'urgente' && $ativo ? ' <span class="cmp-urg">Urgente</span>' : '' ?></td>
                    <td><?= $e($r['PRIMEIRO_ITEM']) ?><?= (int) $r['N_ITENS'] > 1 ? ' <span class="cmp-muted">+' . ((int) $r['N_ITENS'] - 1) . '</span>' : '' ?>
                      <?= $r['REQ_SETOR'] !== '' ? '<div class="cmp-muted">' . $e($r['REQ_SETOR']) . '</div>' : '' ?></td>
                    <td><?= $e($r['SOLICITANTE']) ?></td>
                    <td class="td-nowrap"><?= $e(cmpData($r['REQ_CRIADO'])) ?></td>
                    <td class="td-nowrap<?= $atras ? ' text-red' : '' ?>"><?= $e(cmpData($r['REQ_NECESSIDADE'])) ?></td>
                    <td><?= $e($forn) ?><?= !$forn && (int) $r['N_ORC'] > 0 ? '<span class="cmp-muted">' . (int) $r['N_ORC'] . ' orçamento(s)</span>' : '' ?>
                      <?= $r['NOTAS'] ? '<div class="cmp-muted">NF ' . $e($r['NOTAS']) . '</div>' : '' ?></td>
                    <?php if ($comprador || $aprovador): ?><td class="td-right td-nowrap"><?= $valor !== null ? $e(cmpMoeda($valor)) : '' ?></td><?php endif; ?>
                    <td class="td-nowrap"><?= cmpPill($r['REQ_STATUS']) ?></td>
                  </tr>
                <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          <?php endif; ?>
        </div>
      <?php endif; ?>
    </div>
  </div>
</div>
<?= cmpDialogRequisicao() ?>
</body>
</html>
