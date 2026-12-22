<?php
declare(strict_types=1);
require_once $_SERVER['DOCUMENT_ROOT'] . '/config/config.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/modules/login/auth.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/shared/compras_ui.php';

// ══════════════════════════════════════════════════════════════════════════════
//  DOMBAG — Compras: uma requisição (/compras/requisicao?id=N)
//  Mostra itens, orçamentos, entrada do Yzidro e histórico, e libera as ações
//  de cada papel (shared/compras.php → cmpAcoes).
// ══════════════════════════════════════════════════════════════════════════════

$eu  = usuCodigo();
$reqId  = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);
$get = (string) ($_GET['acao'] ?? '');

$json = static function (array|string $d): never {
    header('Content-Type: application/json; charset=utf-8');
    exit(is_string($d) ? $d : json_encode($d, JSON_UNESCAPED_UNICODE));
};

try {
    $admin     = cmpEhAdmin($eu);
    $comprador = cmpEhComprador($eu);
    $aprovador = cmpEhAprovador($eu);
    $req       = $reqId > 0 ? cmpRequisicao($reqId) : null;
} catch (Throwable $ex) {
    error_log('[COMPRAS] ' . $ex->getMessage());
    $admin = $comprador = $aprovador = false;
    $req = null;
}
$papel = $req ? cmpPapel($req, $eu, $comprador, $admin, $aprovador) : null;
$pode  = $req && cmpPodeVer($papel);
$acoes = $pode ? cmpAcoes($req['REQ_STATUS'], $papel) : [];
$veValores = $pode && cmpVeValores($papel);

// ── Consultas AJAX (GET) ──────────────────────────────────────────────────────
if ($get === 'fornecedores') {
    if (!$comprador) $json('[]');
    try {
        $json(cmpBuscarFornecedores(dbPG(), (string) ($_GET['q'] ?? '')));
    } catch (Throwable $ex) {
        $json('[]');
    }
}
if ($get === 'entradas') {
    if (!$pode || !in_array('vincular', $acoes, true)) $json(['ok' => false, 'msg' => 'Sem acesso.']);
    try {
        $orc  = cmpOrcamentoAprovado($req);
        $desde = substr((string) ($req['REQ_DECIDIDO'] ?: $req['REQ_CRIADO']), 0, 10);
        $l    = cmpEntradasCandidatas(dbPG(), $orc, $desde, mb_substr((string) ($_GET['q'] ?? ''), 0, 60));
        $usadas = cmpEntradasJaVinculadas(array_column($l, 'cmp_codigo'));
        foreach ($l as &$x) {
            $x['outras'] = array_values(array_diff($usadas[(int) $x['cmp_codigo']] ?? [], [$reqId]));
            $x['nesta']  = in_array($reqId, $usadas[(int) $x['cmp_codigo']] ?? [], true);
        }
        unset($x);
        $json(['ok' => true, 'entradas' => $l, 'esperado' => $orc ? cmpTotalOrcamento($orc) : null]);
    } catch (Throwable $ex) {
        error_log('[COMPRAS] ' . $ex->getMessage());
        $json(['ok' => false, 'msg' => 'Não foi possível consultar o Yzidro agora.']);
    }
}
if ($get === 'itens') {
    $cmp = (int) ($_GET['cmp'] ?? 0);
    if (!$veValores) $json(['ok' => false, 'msg' => 'Sem acesso.']);
    try {
        $json(['ok' => true, 'itens' => cmpItensEntrada(dbPG(), $cmp)]);
    } catch (Throwable $ex) {
        $json(['ok' => false, 'msg' => 'Não foi possível consultar o Yzidro agora.']);
    }
}
if ($get === 'anexo') {
    $orcId = (int) ($_GET['orc'] ?? 0);
    $o = null;
    foreach ($veValores ? $req['ORCAMENTOS'] : [] as $x) {
        if ((int) $x['ORC_CODIGO'] === $orcId) $o = $x;
    }
    $arq = $o && $o['ORC_ARQUIVO'] !== '' ? cmpDirAnexos() . '/' . basename($o['ORC_ARQUIVO']) : '';
    if ($arq === '' || !is_file($arq)) {
        http_response_code(404);
        exit('Arquivo não encontrado.');
    }
    $ext  = strtolower(pathinfo($arq, PATHINFO_EXTENSION));
    $tipo = ['pdf' => 'application/pdf', 'png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'webp' => 'image/webp'][$ext] ?? 'application/octet-stream';
    $nome = str_replace(['"', "\r", "\n"], '', $o['ORC_ARQUIVO_NOME'] ?: basename($arq));
    header('Content-Type: ' . $tipo);
    header('Content-Length: ' . filesize($arq));
    header('X-Content-Type-Options: nosniff');
    header('Content-Disposition: ' . ($tipo === 'application/octet-stream' ? 'attachment' : 'inline') . '; filename="' . $nome . '"');
    readfile($arq);
    exit;
}

// ── Ações (POST com CSRF) ─────────────────────────────────────────────────────
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!hash_equals(cmpCsrf(), (string) ($_POST['csrf'] ?? ''))) {
        $json(['ok' => false, 'msg' => 'Sessão expirada. Recarregue a página e tente de novo.']);
    }
    if (!$pode) {
        $json(['ok' => false, 'msg' => 'Requisição não encontrada.']);
    }
    $acao   = (string) ($_POST['acao'] ?? '');
    $motivo = mb_substr(trim((string) ($_POST['motivo'] ?? '')), 0, 2000);
    $exige  = static function (string $a) use ($acoes, $json): void {
        if (!in_array($a, $acoes, true)) {
            $json(['ok' => false, 'msg' => 'Esta ação não está liberada para você nesta etapa. Recarregue a página.']);
        }
    };
    try {
        switch ($acao) {
            case 'orcamento_salvar':
                $exige('orcamento');
                [$d, $erros] = cmpValidarOrcamento($_POST, $req['ITENS']);
                if ($erros) $json(['ok' => false, 'msg' => implode(' ', $erros)]);
                $orcId = (int) ($_POST['orc'] ?? 0);
                if ($orcId > 0 && !in_array($orcId, array_map('intval', array_column($req['ORCAMENTOS'], 'ORC_CODIGO')), true)) {
                    $json(['ok' => false, 'msg' => 'Orçamento não encontrado.']);
                }
                [$anexo, $erroAnexo] = cmpGuardarAnexo($_FILES['arquivo'] ?? null, $reqId);
                if ($erroAnexo) $json(['ok' => false, 'msg' => $erroAnexo]);
                cmpSalvarOrcamento($reqId, $orcId, $eu, $d, $anexo);
                $json(['ok' => true, 'msg' => 'Orçamento salvo.']);
            case 'orcamento_excluir':
                $exige('orcamento');
                cmpExcluirOrcamento($reqId, (int) ($_POST['orc'] ?? 0), $eu);
                $json(['ok' => true]);
            case 'enviar':
                $exige('enviar');
                $motivoNao = cmpMotivoNaoEnviar($req['ORCAMENTOS']);
                if ($motivoNao) $json(['ok' => false, 'msg' => $motivoNao]);
                cmpMudarStatus($reqId, 'aprovacao', $eu, 'Enviada para aprovação', $motivo,
                    ['REQ_ENVIADO' => 'NOW()', 'REQ_COMPRADOR' => (int) $req['REQ_COMPRADOR'] ?: $eu]);
                // Aviso ao aprovador pelo WhatsApp; a falha não desfaz o envio, fica no histórico
                try {
                    [$aviso, $avisou] = cmpAvisarAprovadores($req);
                } catch (Throwable $ex) {
                    error_log('[COMPRAS] aviso: ' . $ex->getMessage());
                    [$aviso, $avisou] = ['A mensagem de aprovação não foi enviada (erro interno).', false];
                }
                cmpHistorico($reqId, $eu, $avisou ? 'Aprovador avisado' : 'Aviso não enviado', $aviso);
                $json(['ok' => true, 'msg' => 'Enviada para aprovação.', 'alerta' => $avisou ? '' : 'Enviada para aprovação, mas ' . lcfirst($aviso) . ' Avise o aprovador de outro jeito.']);
            case 'aprovar':
                $exige('aprovar');
                $orcId = (int) ($_POST['orc'] ?? 0);
                $escolhido = null;
                foreach ($req['ORCAMENTOS'] as $o) {
                    if ((int) $o['ORC_CODIGO'] === $orcId) $escolhido = $o;
                }
                if (!$escolhido) $json(['ok' => false, 'msg' => 'Escolha o orçamento aprovado.']);
                $det = $escolhido['ORC_FORNECEDOR'] . ' · ' . cmpMoeda(cmpTotalOrcamento($escolhido))
                     . (empty($escolhido['ORC_RECOMENDADO']) ? ' (diferente do recomendado pelo comprador)' : '')
                     . ($motivo !== '' ? ' — ' . $motivo : '');
                cmpMudarStatus($reqId, 'aprovada', $eu, 'Compra aprovada', $det,
                    ['REQ_APROVADOR' => $eu, 'REQ_DECIDIDO' => 'NOW()', 'REQ_ORC_APROVADO' => $orcId]);
                $json(['ok' => true, 'msg' => 'Compra aprovada.']);
            case 'devolver':
            case 'reprovar':
            case 'cancelar':
                $exige($acao);
                if ($motivo === '') $json(['ok' => false, 'msg' => 'Escreva o motivo.']);
                if ($acao === 'devolver') {
                    cmpMudarStatus($reqId, 'cotacao', $eu, 'Devolvida ao comprador', $motivo);
                } elseif ($acao === 'reprovar') {
                    cmpMudarStatus($reqId, 'reprovada', $eu, 'Compra reprovada', $motivo, ['REQ_APROVADOR' => $eu, 'REQ_DECIDIDO' => 'NOW()']);
                } else {
                    cmpMudarStatus($reqId, 'cancelada', $eu, 'Requisição cancelada', $motivo);
                }
                $json(['ok' => true]);
            case 'vincular':
                $exige('vincular');
                $e = cmpEntrada(dbPG(), (int) ($_POST['cmp'] ?? 0));
                if (!$e || ($e['finalizado'] ?? '') === 'C') $json(['ok' => false, 'msg' => 'Entrada não encontrada no Yzidro (ou cancelada).']);
                cmpVincularEntrada($reqId, $e, $eu);
                $json(['ok' => true, 'msg' => 'Entrada vinculada.']);
            case 'desvincular':
                $exige('vincular');
                cmpDesvincularEntrada($reqId, (int) ($_POST['cmp'] ?? 0), $eu);
                $json(['ok' => true]);
        }
        $json(['ok' => false, 'msg' => 'Ação desconhecida.']);
    } catch (Throwable $ex) {
        error_log('[COMPRAS] ' . $ex->getMessage());
        $json(['ok' => false, 'msg' => 'Erro ao salvar. Tente de novo.']);
    }
}

// ── Tela ──────────────────────────────────────────────────────────────────────
$e = static fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
if (!$pode) {
    http_response_code(404);
}
$st        = $req['REQ_STATUS'] ?? '';
$orcAprov  = $req ? cmpOrcamentoAprovado($req) : null;
// "Menor valor" só entre orçamentos que cobrem todos os itens
$completos = $req ? array_filter($req['ORCAMENTOS'], static fn ($o) => cmpOrcamentoCompleto($o, count($req['ITENS']), $req['PRECOS'])) : [];
$menorOrc  = count($completos) > 1 ? min(array_map('cmpTotalOrcamento', $completos)) : null;
$totalNF   = $req ? array_sum(array_map(static fn ($x) => (float) $x['CEN_TOTAL'], $req['ENTRADAS'])) : 0.0;
$voltar    = $papel && $papel['admin'] && $st === 'aprovacao' ? '/compras/aprovacao' : ($papel && $papel['comprador'] && !$papel['solicitante'] ? '/compras/cotacoes' : '/compras');
$dadosForm = $req ? [
    'id' => (int) $req['REQ_CODIGO'], 'setor' => $req['REQ_SETOR'], 'necessidade' => $req['REQ_NECESSIDADE'],
    'prioridade' => $req['REQ_PRIORIDADE'], 'justificativa' => $req['REQ_JUSTIFICATIVA'],
    'itens' => array_map(static fn ($i) => ['descricao' => $i['RQI_DESCRICAO'], 'qtd' => cmpQtd($i['RQI_QTD']),
        'unidade' => $i['RQI_UNIDADE'], 'pro' => (int) $i['PRO_CODIGO'] ?: '', 'obs' => $i['RQI_OBS']], $req['ITENS']),
] : null;
$orcJs = $req && $veValores ? array_map(static fn ($o) => [
    'orc' => (int) $o['ORC_CODIGO'], 'for_codigo' => (int) $o['FOR_CODIGO'] ?: '', 'fornecedor' => $o['ORC_FORNECEDOR'],
    'cnpj' => $o['ORC_CNPJ'], 'valor' => number_format((float) $o['ORC_VALOR'], 2, ',', '.'),
    'frete' => (float) $o['ORC_FRETE'] > 0 ? number_format((float) $o['ORC_FRETE'], 2, ',', '.') : '',
    'prazo' => $o['ORC_PRAZO_DIAS'], 'pagamento' => $o['ORC_PAGAMENTO'], 'validade' => $o['ORC_VALIDADE'],
    'obs' => $o['ORC_OBS'], 'recomendado' => !empty($o['ORC_RECOMENDADO']), 'arquivo' => $o['ORC_ARQUIVO_NOME'],
    'link' => $o['ORC_LINK'], 'por_item' => !empty($o['ORC_POR_ITEM']),
    'precos' => array_map(static fn ($p) => substr(cmpMoedaUnit($p['unit']), 3), $req['PRECOS'][(int) $o['ORC_CODIGO']] ?? []),
], $req['ORCAMENTOS']) : [];
$itensJs = $req && $veValores ? array_map(static fn ($i) => ['rqi' => (int) $i['RQI_CODIGO'], 'desc' => $i['RQI_DESCRICAO'],
    'qtd' => (float) $i['RQI_QTD'], 'qtd_txt' => cmpQtd($i['RQI_QTD']), 'un' => $i['RQI_UNIDADE']], $req['ITENS']) : [];
$temPorItem = $req && $veValores && array_filter($req['ORCAMENTOS'], static fn ($o) => !empty($o['ORC_POR_ITEM']));
$comparativo = $temPorItem ? cmpComparativo($req['ITENS'], $req['ORCAMENTOS'], $req['PRECOS']) : [];
$passos = ['requisitada' => 'Requisição', 'cotacao' => 'Cotação', 'aprovacao' => 'Aprovação', 'aprovada' => 'Nota no Yzidro', 'recebida' => 'Entrada vinculada'];
$idxAtual = array_search($st, array_keys($passos), true);
?>
<!DOCTYPE html>
<html lang="pt-br" data-theme="<?= $e(dombagTema()) ?>">
<head>
<?= cmpHead($req ? 'Requisição ' . $reqId : 'Requisição') ?>
<style>
  .rq-grid { display: grid; grid-template-columns: minmax(0, 2fr) minmax(280px, 1fr); gap: 16px; align-items: start; }
  .rq-col { display: flex; flex-direction: column; gap: 16px; min-width: 0; }
  .rq-dados { display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 12px 18px; padding: 16px 18px; }
  .rq-dados dt { font-size: 11px; font-weight: 700; letter-spacing: .5px; text-transform: uppercase; color: var(--text-muted); }
  .rq-dados dd { margin: 3px 0 0; font-size: 13.5px; }
  .rq-just { padding: 0 18px 16px; font-size: 13.5px; white-space: pre-wrap; }
  .rq-passos { display: flex; gap: 0; margin-bottom: 16px; overflow-x: auto; }
  .rq-passo { flex: 1; min-width: 110px; padding: 10px 12px; font-size: 12px; font-weight: 600; color: var(--text-muted); border-bottom: 3px solid var(--border); }
  .rq-passo.feito { color: var(--teal); border-color: var(--teal); }
  .rq-passo.atual { color: var(--text-primary); border-color: var(--blue-light); }
  .rq-passo small { display: block; font-weight: 400; font-size: 11px; color: var(--text-muted); }
  .rq-acoes { display: flex; flex-wrap: wrap; gap: 8px; padding: 14px 18px; }
  .rq-acoes .perigo { color: var(--red); }
  .rq-hist { list-style: none; margin: 0; padding: 6px 18px 14px; }
  .rq-hist li { padding: 9px 0; border-bottom: 1px solid var(--border); font-size: 12.5px; }
  .rq-hist li:last-child { border-bottom: 0; }
  .rq-hist b { font-size: 13px; }
  .rq-hist .det { white-space: pre-wrap; margin-top: 3px; }
  .rq-tag { font-size: 10.5px; font-weight: 700; padding: 2px 8px; border-radius: 20px; white-space: nowrap; background: rgba(12,183,242,.14); color: var(--blue-light); }
  .rq-tag.ok { background: rgba(0,201,167,.14); color: var(--teal); }
  .rq-tag.menor { background: rgba(245,158,11,.14); color: var(--amber); }
  .rq-btn { min-height: 32px; padding: 4px 10px; font-size: 12px; }
  .rq-itens-nf td { font-size: 12px; background: rgba(127,127,127,.05); }
  .rq-busca { display: flex; gap: 8px; flex-wrap: wrap; padding: 12px 18px; border-bottom: 1px solid var(--border); }
  .rq-busca input { flex: 1; min-width: 200px; }
  .rq-msg { padding: 10px 18px; font-size: 12.5px; color: var(--text-muted); }
  .rq-aprovar input[type=radio] { width: 18px; height: 18px; }
  .rq-comp td.rq-menor { background: rgba(0,201,167,.10); }
  .rq-cond { font-size: 12px; line-height: 1.5; min-width: 150px; }
  .rq-orc-acoes { display: flex; flex-direction: column; gap: 4px; align-items: stretch; }
  .rq-orc-acoes .rq-btn { text-align: center; }
  .rq-comp td.rq-menor b { color: var(--teal); }
  .rq-comp tfoot td { border-top: 1px solid var(--border); }
  .orc-itens { width: 100%; }
  .orc-itens td, .orc-itens th { padding: 6px 8px; font-size: 12.5px; }
  .orc-itens input { width: 120px; text-align: right; }
  @media (max-width: 1100px) { .rq-grid { grid-template-columns: 1fr; } }
</style>
</head>
<body>
<div class="app-wrapper">
  <?php include $_SERVER['DOCUMENT_ROOT'] . '/shared/sidebar.php'; ?>
  <div class="main">
    <header class="topbar">
      <div class="topbar-left"><div class="page-title">
        <h1><?= $req ? 'Requisição nº ' . $reqId : 'Requisição de compra' ?></h1>
        <p><a href="<?= $e($voltar) ?>">← Voltar para a lista</a></p>
      </div></div>
      <?php if ($req && $pode): ?>
        <div class="topbar-actions"><?= cmpPill($st) ?>
          <?= $req['REQ_PRIORIDADE'] === 'urgente' ? '<span class="cmp-urg">Urgente</span>' : '' ?></div>
      <?php endif; ?>
    </header>
    <div class="content">
    <?php if (!$pode): ?>
      <div class="empty-state"><p>Requisição não encontrada, ou você não tem acesso a ela.</p></div>
    <?php else: ?>

      <?php if (!in_array($st, ['cancelada', 'reprovada'], true)): ?>
        <div class="rq-passos" aria-label="Etapas da requisição">
          <?php $i = 0; foreach ($passos as $k => $rot):
              $cls = $idxAtual === false ? '' : ($i < $idxAtual || $st === 'recebida' ? 'feito' : ($i === $idxAtual ? 'atual' : '')); ?>
            <div class="rq-passo <?= $cls ?>"<?= $cls === 'atual' ? ' aria-current="step"' : '' ?>><?= $i + 1 ?>. <?= $e($rot) ?>
              <small><?= [
                  'requisitada' => $e($req['SOLICITANTE']),
                  'cotacao'     => $req['COMPRADOR_NOME'] ? $e($req['COMPRADOR_NOME']) : 'Comprador',
                  'aprovacao'   => $req['APROVADOR_NOME'] ? $e($req['APROVADOR_NOME']) : 'Administrador',
                  'aprovada'    => 'Lançada pelo comprador',
                  'recebida'    => $req['ENTRADAS'] ? count($req['ENTRADAS']) . ' nota(s)' : 'Comprador',
              ][$k] ?></small></div>
          <?php $i++; endforeach; ?>
        </div>
      <?php endif; ?>

      <div class="rq-grid">
        <div class="rq-col">

          <div class="panel">
            <div class="panel-header"><span class="panel-title">Pedido</span>
              <?php if (in_array('editar', $acoes, true)): ?>
                <button class="btn-secondary rq-btn" type="button" id="b-editar">Alterar</button>
              <?php endif; ?></div>
            <dl class="rq-dados">
              <div><dt>Solicitante</dt><dd><?= $e($req['SOLICITANTE']) ?></dd></div>
              <div><dt>Aberta em</dt><dd><?= $e(cmpData($req['REQ_CRIADO'], true)) ?></dd></div>
              <div><dt>Precisa até</dt><dd class="<?= $req['REQ_NECESSIDADE'] && $req['REQ_NECESSIDADE'] < date('Y-m-d') && in_array($st, ['requisitada', 'cotacao', 'aprovacao', 'aprovada'], true) ? 'text-red' : '' ?>"><?= $e(cmpData($req['REQ_NECESSIDADE']) ?: 'Sem data') ?></dd></div>
              <div><dt>Setor</dt><dd><?= $e($req['REQ_SETOR'] ?: '—') ?></dd></div>
            </dl>
            <div class="rq-just"><span class="cmp-muted">Para que é: </span><?= $e($req['REQ_JUSTIFICATIVA']) ?></div>
            <div class="table-wrap">
              <table>
                <thead><tr><th>#</th><th>Item</th><th class="td-right">Quantidade</th><th>Unidade</th></tr></thead>
                <tbody>
                <?php foreach ($req['ITENS'] as $n => $it): ?>
                  <tr><td><?= $n + 1 ?></td>
                    <td><?= (int) $it['PRO_CODIGO'] ? '<span class="rq-tag">' . (int) $it['PRO_CODIGO'] . '</span> ' : '' ?><?= $e($it['RQI_DESCRICAO']) ?>
                      <?= $it['RQI_OBS'] !== '' ? '<div class="cmp-muted">' . $e($it['RQI_OBS']) . '</div>' : '' ?></td>
                    <td class="td-right"><?= $e(cmpQtd($it['RQI_QTD'])) ?></td><td><?= $e($it['RQI_UNIDADE']) ?></td></tr>
                <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          </div>

          <?php if (!$veValores): ?>
            <div class="panel">
              <div class="panel-header"><span class="panel-title">Compra</span></div>
              <div class="rq-msg"><?php
                  if ($orcAprov) {
                      echo 'Fornecedor escolhido: <b>' . $e($orcAprov['ORC_FORNECEDOR']) . '</b>'
                         . ($orcAprov['ORC_PRAZO_DIAS'] !== null ? ' · entrega em até ' . (int) $orcAprov['ORC_PRAZO_DIAS'] . ' dia(s) depois do pedido' : '') . '.';
                  } elseif ($st === 'aprovacao') {
                      echo 'O comprador já cotou e a compra está com o administrador para aprovar.';
                  } elseif ($st === 'cotacao') {
                      echo 'O comprador está cotando' . ($req['ORCAMENTOS'] ? ' (' . count($req['ORCAMENTOS']) . ' orçamento(s) até agora)' : '') . '.';
                  } elseif ($st === 'requisitada') {
                      echo 'Aguardando o comprador começar a cotação.';
                  } else {
                      echo 'Sem compra para esta requisição.';
                  }
              ?></div>
            </div>
          <?php else: ?>
          <div class="panel">
            <div class="panel-header">
              <span class="panel-title">Orçamentos<?= $req['ORCAMENTOS'] ? ' (' . count($req['ORCAMENTOS']) . ')' : '' ?></span>
              <?php if (in_array('orcamento', $acoes, true)): ?>
                <button class="btn-primary rq-btn" type="button" onclick="abrirOrc(0)">Incluir orçamento</button>
              <?php endif; ?>
            </div>
            <?php if (!$req['ORCAMENTOS']): ?>
              <div class="rq-msg"><?= in_array('orcamento', $acoes, true)
                  ? 'Inclua os orçamentos dos fornecedores. O primeiro orçamento coloca a requisição em cotação no seu nome.'
                  : 'O comprador ainda não cadastrou orçamentos.' ?></div>
            <?php else: ?>
              <div class="table-wrap">
                <table class="<?= in_array('aprovar', $acoes, true) ? 'rq-aprovar' : '' ?>">
                  <thead><tr>
                    <?php if (in_array('aprovar', $acoes, true)): ?><th><span class="cmp-muted">Aprovar</span></th><?php endif; ?>
                    <th>Fornecedor</th><th class="td-right">Itens</th><th class="td-right">Frete</th><th class="td-right">Total</th>
                    <th>Condições</th><th></th>
                  </tr></thead>
                  <tbody>
                  <?php foreach ($req['ORCAMENTOS'] as $o):
                      $tot = cmpTotalOrcamento($o);
                      $aprov = (int) $o['ORC_CODIGO'] === (int) $req['REQ_ORC_APROVADO'];
                      $vencido = $o['ORC_VALIDADE'] && $o['ORC_VALIDADE'] < date('Y-m-d') && in_array($st, ['cotacao', 'aprovacao'], true); ?>
                    <tr>
                      <?php if (in_array('aprovar', $acoes, true)): ?>
                        <td><input type="radio" name="orc-aprovar" value="<?= (int) $o['ORC_CODIGO'] ?>" <?= !empty($o['ORC_RECOMENDADO']) ? 'checked' : '' ?> aria-label="Aprovar <?= $e($o['ORC_FORNECEDOR']) ?>"></td>
                      <?php endif; ?>
                      <td><b><?= $e($o['ORC_FORNECEDOR']) ?></b>
                        <?= (int) $o['FOR_CODIGO'] ? ' <span class="cmp-muted">' . (int) $o['FOR_CODIGO'] . '</span>' : '' ?>
                        <div style="display:flex;gap:4px;flex-wrap:wrap;margin-top:3px;">
                          <?= $aprov ? '<span class="rq-tag ok">Aprovado</span>' : '' ?>
                          <?= !empty($o['ORC_RECOMENDADO']) ? '<span class="rq-tag">Recomendado pelo comprador</span>' : '' ?>
                          <?php $completo = cmpOrcamentoCompleto($o, count($req['ITENS']), $req['PRECOS']); ?>
                          <?= $menorOrc !== null && $completo && $tot == $menorOrc ? '<span class="rq-tag menor">Menor valor</span>' : '' ?>
                          <?= !empty($o['ORC_POR_ITEM']) ? '<span class="rq-tag' . ($completo ? '' : ' menor') . '">Por item · ' . count($req['PRECOS'][(int) $o['ORC_CODIGO']] ?? []) . ' de ' . count($req['ITENS']) . ' cotado(s)' . ($completo ? '' : ' · incompleto') . '</span>' : '' ?>
                        </div>
                        <?= $o['ORC_OBS'] ? '<div class="cmp-muted" style="white-space:pre-wrap;">' . $e($o['ORC_OBS']) . '</div>' : '' ?></td>
                      <td class="td-right td-nowrap"><?= $e(cmpMoeda($o['ORC_VALOR'])) ?></td>
                      <td class="td-right td-nowrap"><?= (float) $o['ORC_FRETE'] > 0 ? $e(cmpMoeda($o['ORC_FRETE'])) : '—' ?></td>
                      <td class="td-right td-nowrap"><b><?= $e(cmpMoeda($tot)) ?></b></td>
                      <td class="rq-cond">
                        <div><span class="cmp-muted">Entrega:</span> <?= $o['ORC_PRAZO_DIAS'] !== null ? (int) $o['ORC_PRAZO_DIAS'] . ' dia(s)' : '—' ?></div>
                        <div><span class="cmp-muted">Pagamento:</span> <?= $e($o['ORC_PAGAMENTO'] ?: '—') ?></div>
                        <div class="<?= $vencido ? 'text-red' : '' ?>"><span class="cmp-muted">Validade:</span> <?= $e(cmpData($o['ORC_VALIDADE']) ?: '—') ?><?= $vencido ? ' (vencido)' : '' ?></div></td>
                      <td><div class="rq-orc-acoes">
                        <?php if ($o['ORC_LINK'] !== ''): ?><a class="btn-secondary rq-btn" href="<?= $e($o['ORC_LINK']) ?>" target="_blank" rel="noopener noreferrer" title="<?= $e($o['ORC_LINK']) ?>">Link</a><?php endif; ?>
                        <?php if ($o['ORC_ARQUIVO'] !== ''): ?><a class="btn-secondary rq-btn" href="?id=<?= $reqId ?>&acao=anexo&orc=<?= (int) $o['ORC_CODIGO'] ?>" target="_blank" rel="noopener" title="<?= $e($o['ORC_ARQUIVO_NOME']) ?>">Anexo</a><?php endif; ?>
                        <?php if (in_array('orcamento', $acoes, true)): ?>
                          <button class="btn-secondary rq-btn" type="button" onclick="abrirOrc(<?= (int) $o['ORC_CODIGO'] ?>)">Alterar</button>
                        <?php endif; ?></div></td>
                    </tr>
                  <?php endforeach; ?>
                  </tbody>
                </table>
              </div>
            <?php endif; ?>
          </div>
          <?php if ($comparativo): ?>
            <div class="panel">
              <div class="panel-header"><span class="panel-title">Comparativo por item</span>
                <span class="cmp-muted">Preço unitário e total de cada item. Destaque = menor preço do item.</span></div>
              <div class="table-wrap">
                <table class="rq-comp">
                  <thead><tr><th>Item</th><th class="td-right">Qtd</th>
                    <?php foreach ($req['ORCAMENTOS'] as $o): ?><th class="td-right"><?= $e($o['ORC_FORNECEDOR']) ?></th><?php endforeach; ?></tr></thead>
                  <tbody>
                  <?php foreach ($comparativo as $l): ?>
                    <tr><td><?= $e($l['item']['RQI_DESCRICAO']) ?></td>
                      <td class="td-right td-nowrap"><?= $e(cmpQtd($l['item']['RQI_QTD'])) ?> <?= $e($l['item']['RQI_UNIDADE']) ?></td>
                      <?php foreach ($req['ORCAMENTOS'] as $o):
                          $oc = (int) $o['ORC_CODIGO'];
                          $p  = $l['precos'][$oc]; ?>
                        <td class="td-right td-nowrap<?= in_array($oc, $l['menor'], true) && count(array_filter($l['precos'])) > 1 ? ' rq-menor' : '' ?>">
                          <?php if ($p): ?><b><?= $e(cmpMoedaUnit($p['unit'])) ?></b><div class="cmp-muted"><?= $e(cmpMoeda($p['total'])) ?></div>
                          <?php elseif (empty($o['ORC_POR_ITEM'])): ?><span class="cmp-muted">só total</span>
                          <?php else: ?><span class="cmp-muted">não cotou</span><?php endif; ?></td>
                      <?php endforeach; ?></tr>
                  <?php endforeach; ?>
                  </tbody>
                  <tfoot><tr><td colspan="2"><b>Total com frete</b></td>
                    <?php foreach ($req['ORCAMENTOS'] as $o): ?><td class="td-right td-nowrap"><b><?= $e(cmpMoeda(cmpTotalOrcamento($o))) ?></b></td><?php endforeach; ?></tr></tfoot>
                </table>
              </div>
            </div>
          <?php endif; ?>
          <?php endif; ?>

          <?php if (in_array($st, ['aprovada', 'recebida'], true) && ($veValores || $req['ENTRADAS'])): ?>
            <div class="panel">
              <div class="panel-header"><span class="panel-title">Entrada da mercadoria no Yzidro</span>
                <?php if ($orcAprov && $veValores): ?><span class="cmp-muted">Aprovado: <?= $e($orcAprov['ORC_FORNECEDOR']) ?> · <?= $e(cmpMoeda(cmpTotalOrcamento($orcAprov))) ?></span><?php endif; ?>
              </div>
              <?php if ($req['ENTRADAS']): ?>
                <div class="table-wrap">
                  <table>
                    <thead><tr><th>NF</th><th>Fornecedor</th><th>Entrada</th><?php if ($veValores): ?><th class="td-right">Total da nota</th><?php endif; ?><th>Vinculada por</th><?php if ($veValores): ?><th></th><?php endif; ?></tr></thead>
                    <tbody>
                    <?php foreach ($req['ENTRADAS'] as $en): ?>
                      <tr>
                        <td><b><?= $e($en['CEN_NOTA'] ?: '—') ?></b> <span class="cmp-muted">entrada <?= (int) $en['CMP_CODIGO'] ?></span></td>
                        <td><?= $e($en['CEN_FORNECEDOR']) ?></td>
                        <td class="td-nowrap"><?= $e(cmpData($en['CEN_DATA'])) ?></td>
                        <?php if ($veValores): ?><td class="td-right td-nowrap"><?= $e(cmpMoeda($en['CEN_TOTAL'])) ?></td><?php endif; ?>
                        <td><?= $e($en['USU_NOME']) ?> <span class="cmp-muted"><?= $e(cmpData($en['CEN_CRIADO'], true)) ?></span></td>
                        <?php if ($veValores): ?><td class="td-nowrap">
                          <button class="btn-secondary rq-btn" type="button" onclick="verItens(this, <?= (int) $en['CMP_CODIGO'] ?>, 6)">Itens da nota</button>
                          <?php if (in_array('vincular', $acoes, true)): ?>
                            <button class="btn-secondary rq-btn" type="button" style="color:var(--red);" onclick="desvincular(<?= (int) $en['CMP_CODIGO'] ?>)">Desvincular</button>
                          <?php endif; ?></td><?php endif; ?>
                      </tr>
                    <?php endforeach; ?>
                    </tbody>
                  </table>
                </div>
                <?php if ($orcAprov && $veValores): $dif = round($totalNF - cmpTotalOrcamento($orcAprov), 2); ?>
                  <div class="rq-msg">Total das notas <b><?= $e(cmpMoeda($totalNF)) ?></b> contra <?= $e(cmpMoeda(cmpTotalOrcamento($orcAprov))) ?> aprovados:
                    <b class="<?= abs($dif) < 0.01 ? 'text-teal' : ($dif > 0 ? 'text-red' : 'text-amber') ?>"><?= abs($dif) < 0.01 ? 'bate' : ($dif > 0 ? cmpMoeda($dif) . ' a mais' : cmpMoeda(-$dif) . ' a menos') ?></b>
                    <span class="cmp-muted">(a nota pode trazer IPI, ST e outras despesas que não estão no orçamento)</span></div>
                <?php endif; ?>
              <?php endif; ?>
              <?php if (in_array('vincular', $acoes, true)): ?>
                <div class="rq-msg" style="padding-bottom:0;"><?= $req['ENTRADAS'] ? 'Entrega em mais de uma nota? Vincule as outras abaixo.' : 'Depois de lançar a nota no Yzidro (Compras → entrada de mercadoria), escolha a entrada abaixo. As sugestões são do fornecedor aprovado, lançadas a partir de ' . CMP_JANELA_ENTRADA . ' dias antes da aprovação.' ?></div>
                <form class="rq-busca" id="f-entradas">
                  <input class="filter-input" type="search" id="q-entradas" placeholder="Outra nota: número da NF, código da entrada ou fornecedor" aria-label="Buscar entrada no Yzidro">
                  <button class="btn-secondary" type="submit">Buscar no Yzidro</button>
                </form>
                <div id="entradas"><div class="rq-msg">Consultando o Yzidro...</div></div>
              <?php endif; ?>
            </div>
          <?php endif; ?>
        </div>

        <div class="rq-col">
          <?php if (array_intersect($acoes, ['enviar', 'aprovar', 'devolver', 'reprovar', 'cancelar'])): ?>
            <div class="panel">
              <div class="panel-header"><span class="panel-title">O que fazer agora</span></div>
              <div class="rq-acoes">
                <?php if (in_array('enviar', $acoes, true)): ?>
                  <button class="btn-primary" type="button" onclick="acao('enviar', 'Enviar para aprovação', 'Observação para o aprovador (opcional)', false)">Enviar para aprovação</button>
                <?php endif; ?>
                <?php if (in_array('aprovar', $acoes, true)): ?>
                  <button class="btn-primary" type="button" onclick="aprovar()">Aprovar o orçamento marcado</button>
                  <button class="btn-secondary" type="button" onclick="acao('devolver', 'Devolver ao comprador', 'O que precisa mudar na cotação? *', true)">Devolver ao comprador</button>
                  <button class="btn-secondary perigo" type="button" onclick="acao('reprovar', 'Reprovar a compra', 'Motivo da reprovação *', true)">Reprovar</button>
                <?php endif; ?>
                <?php if (in_array('cancelar', $acoes, true)): ?>
                  <button class="btn-secondary perigo" type="button" onclick="acao('cancelar', 'Cancelar a requisição', 'Motivo do cancelamento *', true)">Cancelar requisição</button>
                <?php endif; ?>
              </div>
              <?php if (in_array('enviar', $acoes, true) && ($m = cmpMotivoNaoEnviar($req['ORCAMENTOS']))): ?>
                <div class="rq-msg" style="padding-top:0;"><?= $e($m) ?></div>
              <?php endif; ?>
              <?php if (in_array('aprovar', $acoes, true)): ?>
                <div class="rq-msg" style="padding-top:0;">Marque na tabela de orçamentos qual será comprado. Já vem marcado o recomendado pelo comprador.</div>
              <?php endif; ?>
            </div>
          <?php endif; ?>

          <div class="panel">
            <div class="panel-header"><span class="panel-title">Histórico</span></div>
            <ul class="rq-hist">
              <?php foreach ($req['HISTORICO'] as $h): ?>
                <li><b><?= $e($h['CHI_ACAO']) ?></b> <span class="cmp-muted">· <?= $e($h['USU_NOME']) ?> · <?= $e(cmpData($h['CHI_DATA'], true)) ?></span>
                  <?php $det = cmpDetalheVisivel((string) $h['CHI_ACAO'], trim((string) $h['CHI_DETALHE']), $veValores); ?>
                  <?= $det !== '' ? '<div class="det">' . $e($det) . '</div>' : '' ?></li>
              <?php endforeach; ?>
            </ul>
          </div>
        </div>
      </div>
    <?php endif; ?>
    </div>
  </div>
</div>

<?php if ($pode): ?>
<?= cmpDialogRequisicao() ?>

<dialog class="cmp-dlg" id="dlg-orc" aria-labelledby="dlg-orc-titulo">
  <form class="cmp-form" id="form-orc" enctype="multipart/form-data">
    <div class="inteiro"><b id="dlg-orc-titulo">Incluir orçamento</b></div>
    <input type="hidden" name="orc">
    <input type="hidden" name="for_codigo">
    <div class="field inteiro"><label for="o-forn">Fornecedor *</label>
      <input type="text" name="fornecedor" id="o-forn" maxlength="150" required placeholder="Digite para buscar no cadastro do Yzidro, ou o nome de um fornecedor novo"></div>
    <div class="field"><label for="o-cnpj">CNPJ/CPF</label><input type="text" name="cnpj" id="o-cnpj" maxlength="20" inputmode="numeric" placeholder="Ajuda a achar a nota depois"></div>
    <div class="field"><label for="o-pag">Condição de pagamento</label><input type="text" name="pagamento" id="o-pag" maxlength="100" placeholder="Ex.: 28/56 dias, à vista"></div>
    <label class="inteiro" style="display:flex;gap:8px;align-items:center;font-size:13px;"><input type="checkbox" name="por_item" id="o-por-item" value="1" style="width:18px;height:18px;"> Separar o preço por item</label>
    <div class="inteiro" id="o-itens-box" hidden>
      <div class="table-wrap"><table class="orc-itens">
        <thead><tr><th>Item</th><th class="td-right">Qtd</th><th class="td-right">Preço unitário (R$)</th><th class="td-right">Total</th></tr></thead>
        <tbody id="o-itens"></tbody>
      </table></div>
      <div class="cmp-muted">Deixe em branco o item que este fornecedor não cotou.</div>
    </div>
    <div class="field"><label for="o-valor">Valor dos itens (R$) *</label><input type="text" name="valor" id="o-valor" inputmode="decimal" required placeholder="0,00"></div>
    <div class="field"><label for="o-frete">Frete (R$)</label><input type="text" name="frete" id="o-frete" inputmode="decimal" placeholder="0,00 se for CIF"></div>
    <div class="field"><label for="o-prazo">Prazo de entrega (dias)</label><input type="number" name="prazo" id="o-prazo" min="0" max="365"></div>
    <div class="field"><label for="o-val">Validade da proposta</label><input type="date" name="validade" id="o-val"></div>
    <div class="field inteiro"><label for="o-link">Link</label><input type="text" inputmode="url" name="link" id="o-link" maxlength="500" placeholder="Endereço da proposta ou do produto (ex.: https://loja.com.br/produto)"></div>
    <div class="field inteiro"><label for="o-obs">Observações</label><textarea name="obs" id="o-obs" maxlength="5000" placeholder="Marca, impostos inclusos ou não, condições..."></textarea></div>
    <div class="field inteiro"><label for="o-arq">Anexo da proposta (PDF, imagem, planilha; até 10 MB)</label>
      <input type="file" name="arquivo" id="o-arq" accept=".pdf,.png,.jpg,.jpeg,.webp,.xls,.xlsx,.doc,.docx">
      <span class="cmp-muted" id="o-arq-atual"></span></div>
    <label class="inteiro" style="display:flex;gap:8px;align-items:center;font-size:13px;"><input type="checkbox" name="recomendado" value="1" style="width:18px;height:18px;"> Este é o orçamento que eu recomendo comprar</label>
    <div class="inteiro cmp-muted" id="orc-msg" role="status" aria-live="polite"></div>
  </form>
  <div class="cmp-rodape">
    <button class="btn-secondary" type="button" id="b-orc-excluir" style="color:var(--red);margin-right:auto;">Excluir</button>
    <button class="btn-secondary" type="button" onclick="document.getElementById('dlg-orc').close()">Cancelar</button>
    <button class="btn-primary" type="submit" form="form-orc">Salvar orçamento</button>
  </div>
</dialog>

<dialog class="cmp-dlg" id="dlg-acao" aria-labelledby="dlg-acao-titulo" style="width:min(480px,94vw);">
  <form class="cmp-form" id="form-acao" style="grid-template-columns:1fr;">
    <b id="dlg-acao-titulo"></b>
    <input type="hidden" name="acao">
    <div class="field"><label for="a-motivo" id="a-rot"></label><textarea name="motivo" id="a-motivo" maxlength="2000"></textarea></div>
    <div class="cmp-muted" id="acao-msg" role="status" aria-live="polite"></div>
  </form>
  <div class="cmp-rodape">
    <button class="btn-secondary" type="button" onclick="document.getElementById('dlg-acao').close()">Voltar</button>
    <button class="btn-primary" type="submit" form="form-acao" id="b-acao">Confirmar</button>
  </div>
</dialog>

<script>
var REQ = <?= (int) $reqId ?>;
var URL_REQ = '/compras/requisicao?id=' + REQ;
var ITENS_REQ = <?= json_encode($itensJs, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;
var ORCS = <?= json_encode($orcJs, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;
var FORM_REQ = <?= json_encode($dadosForm, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;
var PODE_VINCULAR = <?= in_array('vincular', $acoes, true) ? 'true' : 'false' ?>;

function moeda(v) { return 'R$ ' + Number(v).toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); }
function dataBr(d) { return d ? String(d).slice(0, 10).split('-').reverse().join('/') : ''; }
function recarregar(r) { if (r.ok) location.reload(); else alert(r.msg || 'Não foi possível concluir.'); }

document.addEventListener('DOMContentLoaded', function () {
  var be = document.getElementById('b-editar');
  if (be) be.addEventListener('click', function () { Compras.abrirRequisicao(FORM_REQ); });

  var f = document.getElementById('form-orc');
  Compras.sugestoes(f.elements.fornecedor, URL_REQ + '&acao=fornecedores&q=',
    function (o) { return '<b>' + Compras.esc(o.codigo) + '</b> · ' + Compras.esc(o.nome) + (o.fantasia && o.fantasia !== o.nome ? ' <span class="cmp-muted">(' + Compras.esc(o.fantasia) + ')</span>' : '') + (o.cnpj ? ' <span class="cmp-muted">' + Compras.esc(o.cnpj) + '</span>' : ''); },
    function (o) { f.elements.fornecedor.value = o.nome; f.elements.for_codigo.value = o.codigo; f.elements.cnpj.value = o.cnpj || ''; });
  f.elements.fornecedor.addEventListener('input', function () { f.elements.for_codigo.value = ''; });
  f.addEventListener('submit', function (ev) {
    ev.preventDefault();
    var msg = document.getElementById('orc-msg');
    msg.textContent = 'Salvando...';
    var fd = new FormData(f);
    fd.append('acao', 'orcamento_salvar');
    fd.append('id', REQ);
    Compras.enviar(URL_REQ, fd).then(function (r) { msg.textContent = r.msg || ''; if (r.ok) location.reload(); });
  });
  document.getElementById('b-orc-excluir').addEventListener('click', function () {
    if (!confirm('Excluir este orçamento?')) return;
    Compras.enviar(URL_REQ, { acao: 'orcamento_excluir', id: REQ, orc: f.elements.orc.value }).then(recarregar);
  });

  document.getElementById('form-acao').addEventListener('submit', function (ev) {
    ev.preventDefault();
    var fa = ev.target, msg = document.getElementById('acao-msg');
    msg.textContent = 'Salvando...';
    var dados = { acao: fa.elements.acao.value, motivo: fa.elements.motivo.value, id: REQ };
    if (dados.acao === 'aprovar') dados.orc = fa.dataset.orc;
    Compras.enviar(URL_REQ, dados).then(function (r) { msg.textContent = r.msg || ''; if (r.alerta) alert(r.alerta); if (r.ok) location.reload(); });
  });

  var fe = document.getElementById('f-entradas');
  if (fe) {
    fe.addEventListener('submit', function (ev) { ev.preventDefault(); carregarEntradas(document.getElementById('q-entradas').value); });
    carregarEntradas('');
  }
});

function abrirOrc(id) {
  var f = document.getElementById('form-orc');
  f.reset();
  var o = ORCS.filter(function (x) { return x.orc === id; })[0] || {};
  ['orc', 'for_codigo', 'fornecedor', 'cnpj', 'valor', 'frete', 'prazo', 'pagamento', 'validade', 'obs', 'link'].forEach(function (k) {
    f.elements[k].value = o[k] == null ? '' : o[k];
  });
  var tb = document.getElementById('o-itens');
  tb.innerHTML = ITENS_REQ.map(function (it) {
    var p = (o.precos || {})[it.rqi] || '';
    return '<tr><td>' + Compras.esc(it.desc) + '</td><td class="td-right td-nowrap">' + Compras.esc(it.qtd_txt) + ' ' + Compras.esc(it.un) + '</td>' +
      '<td class="td-right"><input type="text" inputmode="decimal" name="item_preco[' + it.rqi + ']" data-qtd="' + it.qtd + '" value="' + Compras.esc(p) + '" aria-label="Preço unitário de ' + Compras.esc(it.desc) + '"></td>' +
      '<td class="td-right td-nowrap" data-total></td></tr>';
  }).join('');
  f.elements.por_item.checked = !!o.por_item;
  porItem();
  somarItens();
  f.elements.recomendado.checked = !!o.recomendado || (!id && ORCS.length === 0);
  document.getElementById('o-arq-atual').textContent = o.arquivo ? 'Anexo atual: ' + o.arquivo + ' (envie outro para trocar)' : '';
  document.getElementById('dlg-orc-titulo').textContent = id ? 'Alterar orçamento' : 'Incluir orçamento';
  document.getElementById('b-orc-excluir').hidden = !id;
  document.getElementById('orc-msg').textContent = '';
  document.getElementById('dlg-orc').showModal();
  f.elements.fornecedor.focus();
}

function numBr(s) {
  s = String(s || '').replace(/[^\d,.\-]/g, '');
  if (s.indexOf(',') >= 0) s = s.replace(/\./g, '').replace(',', '.');
  else if ((s.match(/\./g) || []).length > 1 || /^-?[1-9]\d{0,2}\.\d{3}$/.test(s)) s = s.replace(/\./g, '');
  var n = parseFloat(s);
  return isNaN(n) ? 0 : n;
}
function porItem() {
  var f = document.getElementById('form-orc'), on = f.elements.por_item.checked;
  document.getElementById('o-itens-box').hidden = !on;
  f.elements.valor.readOnly = on;
  f.elements.valor.required = !on;
  if (on) somarItens();
}
function somarItens() {
  var f = document.getElementById('form-orc'), soma = 0;
  document.querySelectorAll('#o-itens input').forEach(function (i) {
    var t = Math.round(numBr(i.value) * Number(i.dataset.qtd) * 100) / 100;
    i.closest('tr').querySelector('[data-total]').textContent = i.value.trim() ? moeda(t) : '';
    soma += i.value.trim() ? t : 0;
  });
  if (f.elements.por_item.checked) f.elements.valor.value = soma ? soma.toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) : '';
}
document.addEventListener('input', function (ev) { if (ev.target.closest && ev.target.closest('#o-itens')) somarItens(); });
document.addEventListener('change', function (ev) { if (ev.target.id === 'o-por-item') porItem(); });

function acao(nome, titulo, rotulo, obrigatorio) {
  var f = document.getElementById('form-acao');
  f.reset();
  f.elements.acao.value = nome;
  f.elements.motivo.required = obrigatorio;
  document.getElementById('dlg-acao-titulo').textContent = titulo;
  document.getElementById('a-rot').textContent = rotulo;
  document.getElementById('b-acao').textContent = titulo;
  document.getElementById('acao-msg').textContent = '';
  document.getElementById('dlg-acao').showModal();
  f.elements.motivo.focus();
}

function aprovar() {
  var r = document.querySelector('input[name="orc-aprovar"]:checked');
  if (!r) { alert('Marque na tabela qual orçamento será comprado.'); return; }
  var o = ORCS.filter(function (x) { return x.orc === Number(r.value); })[0];
  acao('aprovar', 'Aprovar a compra', 'Aprovar ' + o.fornecedor + '. Observação (opcional)', false);
  document.getElementById('form-acao').dataset.orc = r.value;
}

function verItens(bt, cmp, colunas) {
  var tr = bt.closest('tr'), prox = tr.nextElementSibling;
  if (prox && prox.classList.contains('rq-itens-nf')) { prox.remove(); return; }
  var nova = document.createElement('tr');
  nova.className = 'rq-itens-nf';
  nova.innerHTML = '<td colspan="' + colunas + '">Consultando o Yzidro...</td>';
  tr.after(nova);
  fetch(URL_REQ + '&acao=itens&cmp=' + cmp, { credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (d) {
    if (!d.ok) { nova.firstChild.textContent = d.msg || 'Erro.'; return; }
    nova.firstChild.innerHTML = d.itens.length ? '<table style="width:100%"><thead><tr><th>Produto</th><th class="td-right">Qtd</th><th>Un</th><th class="td-right">Unitário</th><th class="td-right">Total</th></tr></thead><tbody>' +
      d.itens.map(function (i) {
        return '<tr><td><span class="rq-tag">' + Compras.esc(i.pro_codigo) + '</span> ' + Compras.esc(i.descricao) + '</td><td class="td-right">' + Number(i.qtd).toLocaleString('pt-BR') +
          '</td><td>' + Compras.esc(i.unidade) + '</td><td class="td-right">' + moeda(i.unitario) + '</td><td class="td-right">' + moeda(i.total) + '</td></tr>';
      }).join('') + '</tbody></table>' : 'A nota não tem itens no Yzidro.';
  }).catch(function () { nova.firstChild.textContent = 'Falha de conexão.'; });
}

function carregarEntradas(q) {
  var box = document.getElementById('entradas');
  box.innerHTML = '<div class="rq-msg">Consultando o Yzidro...</div>';
  fetch(URL_REQ + '&acao=entradas&q=' + encodeURIComponent(q.trim()), { credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (d) {
    if (!d.ok) { box.innerHTML = '<div class="rq-msg">' + Compras.esc(d.msg) + '</div>'; return; }
    var l = d.entradas.filter(function (x) { return !x.nesta; });
    if (!l.length) {
      box.innerHTML = '<div class="rq-msg">' + (q ? 'Nenhuma entrada encontrada no Yzidro.' : 'Nenhuma nota do fornecedor aprovado lançada no Yzidro ainda. Se a nota já foi lançada, busque pelo número.') + '</div>';
      return;
    }
    box.innerHTML = '<div class="table-wrap"><table><thead><tr><th>NF</th><th>Fornecedor</th><th>Entrada</th><th class="td-right">Total</th><th class="td-right">Diferença</th><th>Situação</th><th></th></tr></thead><tbody>' +
      l.map(function (x) {
        var dif = x.diferenca == null ? '' : (Math.abs(x.diferenca) < 0.01 ? '<span class="text-teal">bate</span>' : (x.diferenca > 0 ? '+' : '−') + moeda(Math.abs(x.diferenca)));
        return '<tr><td><b>' + Compras.esc(x.nota || '—') + '</b> <span class="cmp-muted">entrada ' + x.cmp_codigo + '</span>' +
          (x.mesmo_fornecedor ? ' <span class="rq-tag ok">fornecedor aprovado</span>' : '') +
          (x.outras.length ? '<div class="text-amber" style="font-size:11.5px;">Já vinculada à requisição ' + x.outras.join(', ') + '</div>' : '') + '</td>' +
          '<td>' + Compras.esc(x.for_nome) + '</td><td class="td-nowrap">' + dataBr(x.data) + '</td>' +
          '<td class="td-right td-nowrap">' + moeda(x.total) + '</td><td class="td-right td-nowrap">' + dif + '</td>' +
          '<td>' + (x.finalizado === 'Y' ? 'Finalizada' : '<span class="text-amber">Em digitação</span>') + '</td>' +
          '<td class="td-nowrap"><button class="btn-secondary rq-btn" type="button" onclick="verItens(this,' + Number(x.cmp_codigo) + ',7)">Itens</button> ' +
          '<button class="btn-primary rq-btn" type="button" onclick="vincular(' + Number(x.cmp_codigo) + ')">Vincular</button></td></tr>';
      }).join('') + '</tbody></table></div>';
  }).catch(function () { box.innerHTML = '<div class="rq-msg">Falha de conexão.</div>'; });
}

function vincular(cmp) {
  if (!confirm('Vincular a entrada ' + cmp + ' do Yzidro a esta requisição?')) return;
  Compras.enviar(URL_REQ, { acao: 'vincular', id: REQ, cmp: cmp }).then(recarregar);
}
function desvincular(cmp) {
  if (!confirm('Tirar o vínculo da entrada ' + cmp + ' com esta requisição?')) return;
  Compras.enviar(URL_REQ, { acao: 'desvincular', id: REQ, cmp: cmp }).then(recarregar);
}
</script>
<?php endif; ?>
</body>
</html>
