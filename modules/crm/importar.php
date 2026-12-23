<?php
declare(strict_types=1);
require_once $_SERVER['DOCUMENT_ROOT'] . '/config/config.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/modules/login/auth.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/shared/crm_dados.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/shared/ind_carga.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/shared/ind_consultas.php';
crmSoAdmin(usuCodigo());   // só administrador

// ══════════════════════════════════════════════════════════════════════════════
//  DOMBAG — CRM: Importação dos Indicadores Comerciais (/crm/importar)
//
//  1. Atualizar agora: carga completa do Yzidro (a mesma do cron).
//  2. CSV: enviar → mapear colunas → prévia (todas as linhas conferidas) →
//     confirmar. Uma linha com problema cancela a carga inteira.
//  3. Histórico das cargas e mudanças de etapa detectadas.
//  Os CSVs ficam fora do site (indPastaCsv) e são apagados depois de 30 dias.
// ══════════════════════════════════════════════════════════════════════════════

if (empty($_SESSION['ind_csrf'])) {
    $_SESSION['ind_csrf'] = bin2hex(random_bytes(32));
}
$csrf = $_SESSION['ind_csrf'];
$e = static fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$pdo = dbPDO();
$aviso = $_SESSION['ind_aviso'] ?? null;   // [tipo, texto, erros[]]
unset($_SESSION['ind_aviso']);
$volta = static function (string $tipo, string $texto, array $erros = [], string $q = '') {
    $_SESSION['ind_aviso'] = [$tipo, $texto, $erros];
    header('Location: /crm/importar' . $q);
    exit;
};

// Limpeza: CSVs com mais de 30 dias
try {
    foreach (glob(indPastaCsv() . '/*.csv') ?: [] as $arq) {
        if (filemtime($arq) < time() - 30 * 86400) {
            @unlink($arq);
        }
    }
} catch (Throwable $ex) {
    error_log('[INDICADORES] pasta privada: ' . $ex->getMessage());
}

// ── Ações (POST com CSRF) ─────────────────────────────────────────────────────
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!hash_equals($csrf, (string) ($_POST['csrf'] ?? ''))) {
        $volta('erro', 'Sessão expirada. Recarregue a página e tente de novo.');
    }
    $acao = (string) ($_POST['acao'] ?? '');
    try {
        if ($acao === 'yzidro') {
            @set_time_limit(300);
            $r = indCargaYzidro($pdo, usuCodigo());
            $volta($r['ok'] ? 'ok' : 'erro', ($r['ok'] ? 'Carga do Yzidro concluída. ' : 'Carga do Yzidro não concluída. ') . $r['mensagem'], $r['erros'] ?? []);
        }
        if ($acao === 'enviar') {
            $ent = (string) ($_POST['entidade'] ?? '');
            if (!isset(IND_ENTIDADES[$ent])) {
                $volta('erro', 'Escolha o tipo de dado do arquivo.');
            }
            $nome = indGuardarUpload($_FILES['arquivo'] ?? []);
            $_SESSION['ind_arquivos'][$nome] = mb_substr(basename((string) ($_FILES['arquivo']['name'] ?? 'arquivo.csv')), 0, 150);
            header('Location: /crm/importar?' . http_build_query(['arq' => $nome, 'ent' => $ent]) . '#mapear');
            exit;
        }
        if ($acao === 'confirmar') {
            $nome = (string) ($_POST['arq'] ?? '');
            $ent  = (string) ($_POST['ent'] ?? '');
            if (!isset($_SESSION['ind_arquivos'][$nome]) || !isset(IND_ENTIDADES[$ent])) {
                $volta('erro', 'Arquivo não encontrado. Envie de novo.');
            }
            $mapa = indMapaDoPost($ent, $_POST['mapa'] ?? []);
            @set_time_limit(300);
            $lotes = indFonteCsv(indCaminhoCsv($nome), $ent, $mapa);
            $r = indGravarCarga($pdo, $lotes, ['fonte' => 'csv', 'arquivo' => $_SESSION['ind_arquivos'][$nome] . ' (' . IND_ENTIDADES[$ent]['rotulo'] . ')', 'usu' => usuCodigo()]);
            if ($r['ok']) {
                unset($_SESSION['ind_arquivos'][$nome]);
                $volta('ok', 'Arquivo importado. ' . $r['mensagem']);
            }
            $volta('erro', 'Arquivo não importado. ' . $r['mensagem'], $r['erros'], '?' . http_build_query(['arq' => $nome, 'ent' => $ent] + ['m' => json_encode($mapa)]) . '#mapear');
        }
    } catch (Throwable $ex) {
        error_log('[INDICADORES] importar: ' . $ex->getMessage());
        $volta('erro', $ex instanceof RuntimeException ? $ex->getMessage() : 'Não foi possível concluir. Tente de novo.');
    }
    $volta('erro', 'Ação desconhecida.');
}

/** Mapeamento enviado pela tela: [campo => índice da coluna], só campos conhecidos. */
function indMapaDoPost(string $ent, $mapa): array
{
    $out = [];
    foreach (IND_ENTIDADES[$ent]['campos'] as $campo => $_) {
        $v = is_array($mapa) ? ($mapa[$campo] ?? '') : '';
        if ($v !== '' && ctype_digit((string) $v)) {
            $out[$campo] = (int) $v;
        }
    }
    return $out;
}

// ── Prévia do CSV ─────────────────────────────────────────────────────────────
$previa = null;
if (isset($_GET['arq'], $_GET['ent'])) {
    $nome = (string) $_GET['arq'];
    $ent  = (string) $_GET['ent'];
    try {
        if (!isset($_SESSION['ind_arquivos'][$nome]) || !isset(IND_ENTIDADES[$ent])) {
            throw new RuntimeException('Arquivo não encontrado. Envie de novo.');
        }
        $csv = indLerCsv(indCaminhoCsv($nome));
        $mapa = isset($_GET['mapa']) ? indMapaDoPost($ent, $_GET['mapa'])
              : (isset($_GET['m']) ? indMapaDoPost($ent, json_decode((string) $_GET['m'], true)) : indSugerirMapa($ent, $csv['cabecalho']));
        $linhas = [];
        $erros = [];
        $chaves = [];
        foreach ($csv['linhas'] as $n => $cel) {
            $bruto = [];
            foreach ($mapa as $campo => $i) {
                $bruto[$campo] = $cel[$i] ?? '';
            }
            [$d, $er] = indNormalizarLinha($ent, $bruto);
            $k = implode('|', array_map(fn($c) => (string) $d[$c], IND_ENTIDADES[$ent]['chave']));
            if (!$er && isset($chaves[$k])) {
                $er[] = 'Registro repetido no arquivo (mesma chave da linha ' . $chaves[$k] . ').';
            }
            $chaves[$k] = $n;
            foreach ($er as $x) {
                $erros[] = [$n, $x];
            }
            if (count($linhas) < 15) {
                $linhas[$n] = $d;
            }
        }
        $previa = ['nome' => $nome, 'ent' => $ent, 'original' => $_SESSION['ind_arquivos'][$nome], 'cab' => $csv['cabecalho'],
                   'mapa' => $mapa, 'linhas' => $linhas, 'total' => count($csv['linhas']), 'erros' => $erros, 'delim' => $csv['delimitador']];
    } catch (Throwable $ex) {
        $aviso = ['erro', $ex instanceof RuntimeException ? $ex->getMessage() : 'Não foi possível ler o arquivo.', []];
    }
}

// ── Dados da tela ─────────────────────────────────────────────────────────────
$atual = indUltimaAtualizacao($pdo);
$historico = [];
$mudancas = [];
try {
    $historico = indQ($pdo, 'SELECT I.*, U.USU_NOME AS usu_nome FROM COM_IMPORTACOES I LEFT JOIN USUARIOS U ON U.USU_CODIGO = I.USU_CODIGO ORDER BY I.IMP_ID DESC LIMIT 30');
    $mudancas = indQ($pdo, 'SELECT H.*, N.CLI_NOME AS cli_nome, N.CONTATO AS contato, N.USUARIO AS usuario FROM CRM_ETAPAS_HISTORICO H
                             LEFT JOIN CRM_NEGOCIOS N ON N.PPC_CODIGO = H.PPC_CODIGO ORDER BY H.HIS_ID DESC LIMIT 50');
} catch (Throwable $ex) {
    error_log('[INDICADORES] importar (listas): ' . $ex->getMessage());
}
$alvo = crmAlvo(usuCodigo());
?>
<!DOCTYPE html>
<html lang="pt-br" data-theme="<?= $e(dombagTema()) ?>">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Importação · CRM | DOMBAG</title>
<link rel="stylesheet" href="/public/css/unified_admin.css?v=20261210">
<?php require_once $_SERVER['DOCUMENT_ROOT'] . '/shared/app_icone.php'; appHeadTags(); ?>
<?= crmCss() ?>
<style>
  .imp-grade { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); gap: 16px; margin-bottom: 16px; }
  .imp-corpo { padding: 14px 18px; font-size: 13px; }
  .imp-corpo p { margin: 0 0 12px; color: var(--text-muted); }
  .imp-form { display: flex; flex-wrap: wrap; gap: 10px; align-items: flex-end; }
  .imp-form .field { display: flex; flex-direction: column; gap: 6px; min-width: 200px; }
  .imp-form label { font-size: 11px; font-weight: 600; text-transform: uppercase; letter-spacing: .05em; color: var(--text-muted); }
  .imp-atual { font-size: 12.5px; color: var(--text-muted); margin: -4px 0 14px; }
  .imp-tab { width: 100%; border-collapse: collapse; font-size: 12.5px; }
  .imp-tab th { text-align: left; font-size: 11px; font-weight: 600; text-transform: uppercase; letter-spacing: .04em; color: var(--text-muted); padding: 8px 12px; border-bottom: 1px solid var(--border); white-space: nowrap; }
  .imp-tab td { padding: 8px 12px; border-bottom: 1px solid var(--border); vertical-align: top; }
  .imp-tab .r { text-align: right; white-space: nowrap; }
  .imp-mapa { display: grid; grid-template-columns: repeat(auto-fill, minmax(260px, 1fr)); gap: 10px 16px; padding: 14px 18px; }
  .imp-mapa .field { display: flex; flex-direction: column; gap: 4px; }
  .imp-mapa label { font-size: 12px; font-weight: 600; }
  .imp-mapa label .req { color: var(--red); }
  .imp-mapa select { height: 34px; font-size: 12.5px; }
  .imp-st { font-size: 10.5px; font-weight: 700; padding: 2px 8px; border-radius: 20px; white-space: nowrap; }
  .imp-st.ok { background: rgba(0,201,167,.12); color: var(--teal); }
  .imp-st.erro { background: rgba(239,68,68,.12); color: var(--red); }
  .imp-st.rodando { background: rgba(245,158,11,.12); color: var(--amber); }
  .imp-erros { max-height: 320px; overflow: auto; }
  .imp-acoes { display: flex; flex-wrap: wrap; gap: 10px; align-items: center; padding: 0 18px 16px; }
  .imp-ok { background: rgba(0,201,167,.1); border: 1px solid rgba(0,201,167,.25); color: var(--teal); padding: 10px 14px; border-radius: 8px; font-size: 13px; }
  @media (max-width: 900px) { .imp-grade { grid-template-columns: 1fr; } }
</style>
</head>
<body>
<div class="app-wrapper">
  <?php include $_SERVER['DOCUMENT_ROOT'] . '/shared/sidebar.php'; ?>
  <div class="main">
    <header class="topbar">
      <div class="topbar-left">
        <div class="page-title">
          <h1>CRM · Importação</h1>
          <p>Dados dos Indicadores Comerciais (Dashboard de Vendas). O Yzidro só é lido, nunca alterado.</p>
        </div>
      </div>
    </header>
    <div class="content">
      <?= crmAbas('/crm/importar', $alvo) ?>
      <p class="imp-atual"><?= $atual ? 'Dados atualizados em <b>' . $e(indFmtDataHora($atual['fim'])) . '</b> · fonte: ' . ($atual['fonte'] === 'csv' ? 'arquivo CSV' : 'Yzidro') : 'Dados atualizados em: não disponível (nenhuma carga concluída).' ?>
        · <a href="/dashboard-vendas#indicadores">Ver os indicadores</a></p>

      <?php if ($aviso): ?>
        <div class="<?= $aviso[0] === 'ok' ? 'imp-ok' : 'alert-error' ?>" style="margin-bottom:14px"><?= $e($aviso[1]) ?></div>
        <?php if (!empty($aviso[2])): ?>
          <div class="panel" style="margin-bottom:16px">
            <div class="panel-header"><span class="panel-title">Linhas com problema <span class="dv-sub crm-muted">· nada foi gravado</span></span></div>
            <div class="imp-erros table-wrap"><table class="imp-tab"><thead><tr><th>Dado</th><th class="r">Linha</th><th>Problema</th></tr></thead><tbody>
            <?php foreach (array_slice($aviso[2], 0, 500) as [$ent, $lin, $txt]): ?>
              <tr><td><?= $e(IND_ENTIDADES[$ent]['rotulo'] ?? $ent) ?></td><td class="r"><?= (int) $lin ?></td><td><?= $e($txt) ?></td></tr>
            <?php endforeach; ?>
            </tbody></table></div>
          </div>
        <?php endif; ?>
      <?php endif; ?>

      <div class="imp-grade">
        <div class="panel">
          <div class="panel-header"><span class="panel-title">Atualizar do Yzidro</span></div>
          <div class="imp-corpo">
            <p>Lê empresas, vendedores, clientes, negócios do CRM e pedidos emitidos desde 01/01/2025 e atualiza tudo de uma vez. O cron do cPanel faz o mesmo a cada 30 minutos; cada carga compara a etapa de cada negócio com a anterior.</p>
            <form method="post" class="imp-form" onsubmit="this.querySelector('button').disabled = true; this.querySelector('button').textContent = 'Atualizando…';">
              <input type="hidden" name="csrf" value="<?= $e($csrf) ?>">
              <input type="hidden" name="acao" value="yzidro">
              <button type="submit" class="btn-primary">Atualizar agora</button>
            </form>
          </div>
        </div>
        <div class="panel">
          <div class="panel-header"><span class="panel-title">Importar arquivo CSV</span></div>
          <div class="imp-corpo">
            <p>Para dados que não vêm do Yzidro direto. Separador ; ou , e datas dd/mm/aaaa. Até <?= IND_CSV_MAX_BYTES / 1024 / 1024 ?> MB. Depois do envio você escolhe as colunas e vê a prévia antes de gravar.</p>
            <form method="post" enctype="multipart/form-data" class="imp-form">
              <input type="hidden" name="csrf" value="<?= $e($csrf) ?>">
              <input type="hidden" name="acao" value="enviar">
              <div class="field">
                <label for="entidade">Tipo de dado</label>
                <select id="entidade" name="entidade" required>
                  <?php foreach (IND_ENTIDADES as $k => $d): ?><option value="<?= $e($k) ?>"<?= $k === 'negocios' ? ' selected' : '' ?>><?= $e($d['rotulo']) ?></option><?php endforeach; ?>
                </select>
              </div>
              <div class="field">
                <label for="arquivo">Arquivo</label>
                <input type="file" id="arquivo" name="arquivo" accept=".csv,.txt,text/csv" required>
              </div>
              <button type="submit" class="btn-secondary">Enviar e mapear</button>
            </form>
          </div>
        </div>
      </div>

      <?php if ($previa): $def = IND_ENTIDADES[$previa['ent']]; ?>
      <div class="panel" id="mapear" style="margin-bottom:16px">
        <div class="panel-header"><span class="panel-title">Mapear colunas · <?= $e($previa['original']) ?> <span class="dv-sub crm-muted">· <?= $e($def['rotulo']) ?> · <?= number_format($previa['total'], 0, ',', '.') ?> linhas · separador "<?= $previa['delim'] === "\t" ? 'tab' : $e($previa['delim']) ?>"</span></span></div>
        <form method="get" action="/crm/importar#mapear">
          <input type="hidden" name="arq" value="<?= $e($previa['nome']) ?>">
          <input type="hidden" name="ent" value="<?= $e($previa['ent']) ?>">
          <div class="imp-mapa">
            <?php foreach ($def['campos'] as $campo => $c): ?>
              <div class="field">
                <label for="m_<?= $e($campo) ?>"><?= $e($c['rotulo']) ?><?= !empty($c['req']) ? ' <span class="req">*</span>' : '' ?></label>
                <select id="m_<?= $e($campo) ?>" name="mapa[<?= $e($campo) ?>]">
                  <option value="">— não usar —</option>
                  <?php foreach ($previa['cab'] as $i => $col): ?>
                    <option value="<?= $i ?>"<?= ($previa['mapa'][$campo] ?? null) === $i ? ' selected' : '' ?>><?= $e($col !== '' ? $col : 'coluna ' . ($i + 1)) ?></option>
                  <?php endforeach; ?>
                </select>
              </div>
            <?php endforeach; ?>
          </div>
          <div class="imp-acoes"><button type="submit" class="btn-secondary">Aplicar mapeamento e conferir</button>
            <span class="crm-muted">* obrigatório. A chave única é <?= $e(implode(' + ', array_map(fn($k) => $def['campos'][$k]['rotulo'], $def['chave']))) ?>: reimportar atualiza, sem duplicar.</span></div>
        </form>

        <div class="panel-header" style="border-top:1px solid var(--border)"><span class="panel-title">Prévia <span class="dv-sub crm-muted">· primeiras <?= count($previa['linhas']) ?> linhas como serão gravadas</span></span></div>
        <div class="table-wrap"><table class="imp-tab"><thead><tr><th class="r">Linha</th>
          <?php $colsPrev = array_keys(array_filter($def['campos'], fn($c, $k) => isset($previa['mapa'][$k]), ARRAY_FILTER_USE_BOTH));
                if ($previa['ent'] === 'negocios') { $colsPrev = array_values(array_unique(array_merge($colsPrev, ['situacao', 'ultima_interacao']))); } ?>
          <?php foreach ($colsPrev as $k): ?><th><?= $e($def['campos'][$k]['rotulo']) ?></th><?php endforeach; ?></tr></thead><tbody>
          <?php foreach ($previa['linhas'] as $n => $d): ?>
            <tr><td class="r"><?= (int) $n ?></td><?php foreach ($colsPrev as $k): $v = $d[$k] ?? null; ?>
              <td><?= $e($v === null ? '' : (($def['campos'][$k]['tipo'] ?? '') === 'date' ? indFmtData((string) $v) : (is_float($v) ? number_format($v, 2, ',', '.') : $v))) ?></td><?php endforeach; ?></tr>
          <?php endforeach; ?>
        </tbody></table></div>

        <?php if ($previa['erros']): ?>
          <div class="panel-header" style="border-top:1px solid var(--border)"><span class="panel-title" style="color:var(--red)"><?= number_format(count($previa['erros']), 0, ',', '.') ?> problema(s) no arquivo <span class="dv-sub crm-muted">· corrija o arquivo ou o mapeamento; com problema, nada é gravado</span></span></div>
          <div class="imp-erros table-wrap"><table class="imp-tab"><thead><tr><th class="r">Linha</th><th>Problema</th></tr></thead><tbody>
            <?php foreach (array_slice($previa['erros'], 0, 300) as [$lin, $txt]): ?><tr><td class="r"><?= (int) $lin ?></td><td><?= $e($txt) ?></td></tr><?php endforeach; ?>
          </tbody></table></div>
        <?php else: ?>
          <form method="post" class="imp-acoes" style="padding-top:14px">
            <input type="hidden" name="csrf" value="<?= $e($csrf) ?>">
            <input type="hidden" name="acao" value="confirmar">
            <input type="hidden" name="arq" value="<?= $e($previa['nome']) ?>">
            <input type="hidden" name="ent" value="<?= $e($previa['ent']) ?>">
            <?php foreach ($previa['mapa'] as $campo => $i): ?><input type="hidden" name="mapa[<?= $e($campo) ?>]" value="<?= (int) $i ?>"><?php endforeach; ?>
            <button type="submit" class="btn-primary">Confirmar e gravar <?= number_format($previa['total'], 0, ',', '.') ?> linhas</button>
            <span class="crm-muted">Todas as linhas foram conferidas. A gravação é feita de uma vez: se algo falhar, nada fica gravado.</span>
          </form>
        <?php endif; ?>
      </div>
      <?php endif; ?>

      <div class="panel" style="margin-bottom:16px">
        <div class="panel-header"><span class="panel-title">Histórico de cargas <span class="dv-sub crm-muted">· últimas 30</span></span></div>
        <?php if (!$historico): ?><div class="dv-vazio" style="padding:20px">Nenhuma carga ainda.</div><?php else: ?>
        <div class="table-wrap"><table class="imp-tab"><thead><tr><th>Início</th><th>Fonte</th><th>Arquivo / dados</th><th class="r">Lidos</th><th class="r">Gravados</th><th class="r">Erros</th><th>Situação</th><th>Por</th></tr></thead><tbody>
          <?php foreach ($historico as $h): $det = json_decode((string) $h['detalhe'], true) ?: []; ?>
            <tr>
              <td style="white-space:nowrap"><?= $e(indFmtDataHora($h['inicio'])) ?></td>
              <td><?= $h['fonte'] === 'csv' ? 'CSV' : 'Yzidro' ?></td>
              <td><?= $e($h['arquivo']) ?><div class="crm-muted"><?= $e($h['mensagem']) ?></div>
                <?php if (!empty($det['erros'])): ?><details><summary class="crm-muted">ver linhas com problema</summary>
                  <table class="imp-tab"><?php foreach (array_slice($det['erros'], 0, 100) as $x): ?><tr><td><?= $e(IND_ENTIDADES[$x[0]]['rotulo'] ?? $x[0]) ?></td><td class="r"><?= (int) $x[1] ?></td><td><?= $e($x[2]) ?></td></tr><?php endforeach; ?></table>
                </details><?php endif; ?></td>
              <td class="r"><?= number_format((int) $h['lidos'], 0, ',', '.') ?></td>
              <td class="r"><?= number_format((int) $h['gravados'], 0, ',', '.') ?></td>
              <td class="r"><?= number_format((int) $h['erros'], 0, ',', '.') ?></td>
              <td><span class="imp-st <?= $e($h['status']) ?>"><?= $h['status'] === 'ok' ? 'concluída' : ($h['status'] === 'erro' ? 'desfeita' : 'em andamento') ?></span></td>
              <td><?= $e($h['usu_nome'] ?: ((int) $h['usu_codigo'] ? '' : 'automático')) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody></table></div>
        <?php endif; ?>
      </div>

      <div class="panel">
        <div class="panel-header"><span class="panel-title">Mudanças de etapa detectadas <span class="dv-sub crm-muted">· últimas 50; a data é a da carga que percebeu a mudança</span></span></div>
        <?php if (!$mudancas): ?><div class="dv-vazio" style="padding:20px">Nenhuma mudança detectada ainda. A primeira carga só grava a etapa atual; as mudanças aparecem a partir da segunda.</div><?php else: ?>
        <div class="table-wrap"><table class="imp-tab"><thead><tr><th>Detectada em</th><th class="r">Negócio</th><th>Cliente / contato</th><th>Responsável</th><th>De</th><th>Para</th></tr></thead><tbody>
          <?php foreach ($mudancas as $m): ?>
            <tr><td style="white-space:nowrap"><?= $e(indFmtDataHora($m['detectado_em'])) ?></td><td class="r"><?= (int) $m['ppc_codigo'] ?></td>
              <td><?= $e($m['cli_nome'] ?: $m['contato']) ?></td><td><?= $e(indNomeProprio((string) $m['usuario'])) ?></td>
              <td><?= $e($m['etapa_anterior']) ?></td><td><?= $e($m['etapa_nova']) ?></td></tr>
          <?php endforeach; ?>
        </tbody></table></div>
        <?php endif; ?>
      </div>
    </div>
  </div>
</div>
</body>
</html>
