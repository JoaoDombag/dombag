<?php
declare(strict_types=1);
require_once $_SERVER['DOCUMENT_ROOT'] . '/config/config.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/modules/login/auth.php';

// ══════════════════════════════════════════════════════════════════════════════
//  DOMBAG — Conciliação Bancária (só administradores)
//  Por banco e por dia: saldos conferidos e lista de divergências banco × Yzidro.
//  Regras e consultas: shared/conciliacao_bancaria.php. Só leitura do Yzidro.
// ══════════════════════════════════════════════════════════════════════════════

$st = dbPDO()->prepare('SELECT USU_ADMIN FROM USUARIOS WHERE USU_CODIGO = :c');
$st->execute([':c' => usuCodigo()]);
if (empty($st->fetchColumn())) {
    http_response_code(403);
    include $_SERVER['DOCUMENT_ROOT'] . '/shared/403.php';
    exit;
}

require_once $_SERVER['DOCUMENT_ROOT'] . '/shared/conciliacao_bancaria.php';

$hoje = date('Y-m-d');
$data = (string) ($_GET['data'] ?? $hoje);
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $data) || $data > $hoje) $data = $hoje;
$periodos = ['dia' => 'Só o dia', '7' => 'Últimos 7 dias', '30' => 'Últimos 30 dias', 'tudo' => 'Tudo em aberto'];
$periodo = (string) ($_GET['periodo'] ?? '7');
if (!isset($periodos[$periodo])) $periodo = '7';
$desde = match ($periodo) {
    'dia'  => $data,
    'tudo' => '0000-00-00',
    default => date('Y-m-d', strtotime($data . ' -' . ((int) $periodo - 1) . ' days')),
};

$erro = '';
$r = null;
try {
    $pg = dbPG();
    if (!$pg) throw new RuntimeException('Sem conexão com o Yzidro.');
    $r = cbcDados($pg, $data, $hoje);
} catch (Throwable $e) {
    $erro = $e->getMessage();
}

function cbEsc($v): string { return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); }
function cbMoney(?float $v): string { return $v === null ? '—' : ($v < 0 ? '−' : '') . 'R$ ' . number_format(abs($v), 2, ',', '.'); }
function cbData(string $d): string { return date('d/m', strtotime($d)); }
function cbSemana(string $d): string { return ['dom', 'seg', 'ter', 'qua', 'qui', 'sex', 'sáb'][(int) date('w', strtotime($d))]; }

$listas = ['pares' => [], 'so_banco' => [], 'so_yzidro' => [], 'data_diferente' => []];
$antigos = ['pares' => 0, 'so_banco' => 0, 'so_yzidro' => 0];
$contaNome = [];
if ($r) {
    foreach ($r['contas'] as $c) $contaNome[$c['cb']] = $c['banco'] . ' · ' . $c['nome'];
    foreach ($r['pares'] as $p) {
        $d = max($p['banco']['data'], $p['yzidro']['data']);
        if ($d >= $desde) $listas['pares'][] = $p; else $antigos['pares']++;
    }
    foreach (['so_banco', 'so_yzidro'] as $k) {
        foreach ($r[$k] as $x) {
            if ($x['data'] >= $desde) $listas[$k][] = $x; else $antigos[$k]++;
        }
    }
    $listas['data_diferente'] = $r['data_diferente'];
}

// Situação de cada conta
function cbSituacao(array $c, int $pend, int $soYz): array
{
    if (abs($c['sem_explicacao']) > CBC_TOLERANCIA) return ['Não fecha', 'p-erro'];
    if ($c['nao_importado'] !== null && abs($c['nao_importado']) > CBC_TOLERANCIA) return ['Extrato incompleto', 'p-aviso'];
    if ($pend || $soYz) return ['Falta conciliar', 'p-info'];
    return ['Conferido', 'p-ok'];
}
$porConta = [];
if ($r) {
    foreach ($r['contas'] as $c) $porConta[$c['cb']] = ['pend' => 0, 'pend_v' => 0.0, 'yz' => 0, 'pares' => 0];
    foreach ($r['so_banco'] as $x) { $porConta[$x['cb']]['pend']++; $porConta[$x['cb']]['pend_v'] += $x['valor']; }
    foreach ($r['pares'] as $p) { $porConta[$p['banco']['cb']]['pend']++; $porConta[$p['banco']['cb']]['pares']++; $porConta[$p['banco']['cb']]['pend_v'] += $p['banco']['valor']; }
    foreach ($r['so_yzidro'] as $x) $porConta[$x['cb']]['yz']++;
}
$ehHoje = $data === $hoje;
?>
<!DOCTYPE html>
<html lang="pt-br" data-theme="<?= htmlspecialchars(dombagTema()) ?>">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Conciliação Bancária | DOMBAG</title>
<link rel="stylesheet" href="/public/css/unified_admin.css?v=20261210">
<?php require_once $_SERVER['DOCUMENT_ROOT'] . '/shared/app_icone.php'; appHeadTags(); ?>
<style>
*,*::before,*::after{margin:0;padding:0;box-sizing:border-box;}
body{font-family:'Encode Sans','Segoe UI',system-ui,sans-serif;background:var(--blue-deep);color:var(--text-primary);overflow:hidden;height:100vh;}
.app-wrapper{display:flex;height:100vh;overflow:hidden;}
.main{flex:1;display:flex;flex-direction:column;overflow:hidden;min-width:0;}
.topbar{padding:14px 24px;border-bottom:1px solid var(--border);display:flex;align-items:center;justify-content:space-between;background:var(--blue-mid);flex-shrink:0;gap:12px;flex-wrap:wrap;}
.page-title h1{font-size:17px;font-weight:600;letter-spacing:-.2px;}
.page-title p{font-size:11.5px;color:var(--text-muted);margin-top:1px;}
.content{flex:1;overflow:auto;padding:20px 24px;display:flex;flex-direction:column;gap:16px;}
.alert-err{background:rgba(239,68,68,.1);border:1px solid rgba(239,68,68,.25);color:var(--red);border-radius:8px;padding:10px 16px;font-size:12.5px;}
.aviso{background:rgba(12,183,242,.07);border:1px solid rgba(12,183,242,.2);border-radius:8px;padding:10px 16px;font-size:12px;color:var(--text-muted);line-height:1.55;flex-shrink:0;}
.aviso b{color:var(--text-primary);font-weight:600;}
.opcoes{display:flex;flex-wrap:wrap;gap:10px 14px;align-items:center;background:var(--card-bg);border:1px solid var(--border);border-radius:var(--radius);padding:12px 16px;font-size:12.5px;flex-shrink:0;}
.opcoes select,.opcoes input[type=date]{height:32px;padding:0 10px;font-size:12.5px;font-family:inherit;background:var(--blue-deep);border:1px solid var(--border);border-radius:7px;color:var(--text-primary);color-scheme:dark;}
[data-theme=claro] .opcoes input[type=date]{color-scheme:light;}
.btn{display:inline-flex;align-items:center;justify-content:center;min-width:32px;height:32px;padding:0 10px;border-radius:7px;border:1px solid var(--border);background:var(--blue-deep);color:var(--text-primary);text-decoration:none;font-size:13px;}
.btn:hover{background:var(--card-hover);}
.btn.off{opacity:.35;pointer-events:none;}
.btn-primary{background:var(--blue-accent);color:#fff;border:none;padding:8px 16px;border-radius:7px;font-size:13px;font-weight:600;font-family:inherit;cursor:pointer;margin-left:auto;}
.btn-primary:hover{background:var(--blue-accent-hover);}
.contas{display:grid;grid-template-columns:repeat(auto-fill,minmax(300px,1fr));gap:12px;flex-shrink:0;}
.conta{background:var(--card-bg);border:1px solid var(--border);border-radius:var(--radius);padding:14px 16px;display:flex;flex-direction:column;gap:8px;}
.conta-topo{display:flex;justify-content:space-between;align-items:flex-start;gap:8px;}
.conta-banco{font-size:14px;font-weight:700;}
.conta-nome{font-size:11.5px;color:var(--text-muted);}
.linhas{display:grid;grid-template-columns:1fr auto;gap:4px 12px;font-size:12.5px;}
.linhas span:nth-child(odd){color:var(--text-muted);}
.linhas span:nth-child(even){text-align:right;white-space:nowrap;font-variant-numeric:tabular-nums;}
.linhas .sep{grid-column:1/-1;border-top:1px dashed var(--border);margin:2px 0;}
.linhas .forte{font-weight:700;color:var(--text-primary)!important;}
.conta-rodape{font-size:11px;color:var(--text-muted);display:flex;gap:10px;flex-wrap:wrap;}
.pos{color:#22c55e;} .neg{color:var(--red);} .amb{color:#f59e0b;}
.pill{display:inline-flex;align-items:center;padding:2px 8px;border-radius:999px;font-size:10.5px;font-weight:600;white-space:nowrap;}
.p-ok{background:rgba(34,197,94,.12);color:#22c55e;}
.p-info{background:rgba(12,183,242,.12);color:var(--blue-light);}
.p-aviso{background:rgba(245,158,11,.14);color:#f59e0b;}
.p-erro{background:rgba(239,68,68,.14);color:var(--red);}
.p-cinza{background:rgba(148,163,184,.14);color:var(--text-muted);}
.panel{background:var(--card-bg);border:1px solid var(--border);border-radius:var(--radius);overflow:hidden;flex-shrink:0;}
.panel-header{padding:12px 16px;border-bottom:1px solid var(--border);display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap;}
.panel-title{font-size:13.5px;font-weight:600;}
.panel-sub{font-size:11.5px;color:var(--text-muted);}
.abas{display:flex;gap:4px;flex-wrap:wrap;padding:10px 16px 0;}
.aba{background:none;border:1px solid transparent;border-bottom:none;color:var(--text-muted);font:inherit;font-size:12.5px;padding:8px 12px;border-radius:7px 7px 0 0;cursor:pointer;}
.aba.ativa{background:var(--blue-deep);border-color:var(--border);color:var(--text-primary);font-weight:600;}
.aba b{margin-left:4px;}
.filtro-conta{display:flex;gap:6px;flex-wrap:wrap;}
.chip{border:1px solid var(--border);background:none;color:var(--text-muted);font:inherit;font-size:11.5px;padding:4px 10px;border-radius:999px;cursor:pointer;}
.chip.ativa{background:var(--blue-accent);border-color:var(--blue-accent);color:#fff;}
.lista{display:none;}
.lista.ativa{display:block;}
.lista-nota{padding:10px 16px;font-size:12px;color:var(--text-muted);border-bottom:1px solid var(--border);line-height:1.5;}
.table-wrap{overflow:auto;max-height:520px;}
table{width:100%;border-collapse:collapse;}
th{padding:8px 12px;text-align:left;font-size:10px;font-weight:700;color:var(--text-muted);letter-spacing:.07em;text-transform:uppercase;border-bottom:1px solid var(--border);background:var(--tooltip-bg);white-space:nowrap;position:sticky;top:0;z-index:1;}
td{padding:8px 12px;font-size:12.5px;border-bottom:1px solid var(--border);vertical-align:top;}
.num{text-align:right;white-space:nowrap;font-variant-numeric:tabular-nums;}
.muted{color:var(--text-muted);font-size:11.5px;}
.vazio{padding:22px 16px;text-align:center;color:var(--text-muted);font-size:12.5px;}
.desc{max-width:420px;}
tr.dia{cursor:pointer;}
tr.dia:hover td{background:var(--card-hover);}
tr.dia.sel td{background:rgba(12,183,242,.08);}
@media(max-width:700px){.content{padding:14px;}.contas{grid-template-columns:1fr;}}
</style>
</head>
<body>
<div class="app-wrapper">
  <?php include $_SERVER['DOCUMENT_ROOT'] . '/shared/sidebar.php'; ?>
  <div class="main">
    <header class="topbar">
      <div class="page-title">
        <h1>Conciliação Bancária</h1>
        <p>Extrato do banco × lançamentos do Yzidro, por conta e por dia · somente leitura</p>
      </div>
    </header>

    <div class="content">
      <?php
        $ant = date('Y-m-d', strtotime($data . ' -1 day'));
        $prox = date('Y-m-d', strtotime($data . ' +1 day'));
        $q = static fn (string $d) => '?' . http_build_query(['data' => $d, 'periodo' => $periodo]);
      ?>
      <form class="opcoes" method="get">
        <a class="btn" href="<?= cbEsc($q($ant)) ?>" title="Dia anterior" aria-label="Dia anterior">‹</a>
        <input type="date" name="data" value="<?= cbEsc($data) ?>" max="<?= $hoje ?>" aria-label="Dia">
        <a class="btn<?= $prox > $hoje ? ' off' : '' ?>" href="<?= cbEsc($q($prox)) ?>" title="Próximo dia" aria-label="Próximo dia">›</a>
        <?php if (!$ehHoje): ?><a class="btn" href="<?= cbEsc($q($hoje)) ?>">Hoje</a><?php endif; ?>
        <label>Divergências
          <select name="periodo">
            <?php foreach ($periodos as $k => $rot): ?>
            <option value="<?= $k ?>" <?= (string) $k === $periodo ? 'selected' : '' ?>><?= cbEsc($rot) ?></option>
            <?php endforeach; ?>
          </select>
        </label>
        <button class="btn-primary" type="submit">Atualizar</button>
      </form>

      <?php if ($erro !== ''): ?>
      <div class="alert-err"><?= cbEsc($erro) ?></div>
      <?php elseif (!$r['contas']): ?>
      <div class="aviso">Nenhuma conta com extrato do banco nos últimos 60 dias.</div>
      <?php else: ?>

      <div class="aviso">
        <b>Como a conta fecha:</b> saldo pelo extrato = conciliado no Yzidro + linhas do banco ainda sem lançamento.
        O que sobra está em <b>Sem explicação</b>. <?php if ($ehHoje): ?>Hoje também se compara o saldo que o banco informa com o extrato importado: a diferença é movimento do banco que o Yzidro ainda não trouxe.<?php else: ?>O saldo que o banco informa só existe para hoje; nos dias anteriores a conferência usa o extrato.<?php endif; ?>
        Nada é alterado no Yzidro: conciliar e dar baixa continuam lá, com aprovação de quem faz.
      </div>

      <div class="contas">
        <?php foreach ($r['contas'] as $c):
          $pc = $porConta[$c['cb']];
          [$sit, $cls] = cbSituacao($c, $pc['pend'], $pc['yz']); ?>
        <div class="conta">
          <div class="conta-topo">
            <div><div class="conta-banco"><?= cbEsc($c['banco']) ?></div><div class="conta-nome"><?= cbEsc($c['nome']) ?></div></div>
            <span class="pill <?= $cls ?>"><?= cbEsc($sit) ?></span>
          </div>
          <div class="linhas">
            <?php if ($ehHoje): ?>
            <span>Saldo informado pelo banco</span><span class="forte"><?= cbMoney($c['saldo_banco']) ?></span>
            <?php endif; ?>
            <span>Saldo pelo extrato em <?= cbData($data) ?></span><span class="forte"><?= cbMoney($c['saldo_extrato']) ?></span>
            <span class="sep"></span><span style="display:none"></span>
            <span>Conciliado no Yzidro</span><span><?= cbMoney($c['conciliado']) ?></span>
            <span>Banco sem lançamento (<?= $pc['pend'] ?>)</span><span class="<?= abs($c['pendente']) > CBC_TOLERANCIA ? 'amb' : '' ?>"><?= cbMoney($c['pendente']) ?></span>
            <span>Sem explicação</span><span class="<?= abs($c['sem_explicacao']) > CBC_TOLERANCIA ? 'neg' : 'pos' ?>"><?= cbMoney($c['sem_explicacao']) ?></span>
            <?php if ($ehHoje): ?>
            <span>Banco × extrato importado</span><span class="<?= abs((float) $c['nao_importado']) > CBC_TOLERANCIA ? 'neg' : 'pos' ?>"><?= cbMoney($c['nao_importado']) ?></span>
            <?php endif; ?>
          </div>
          <div class="conta-rodape">
            <span>Última linha do extrato: <?= $c['ultima_linha'] ? cbData($c['ultima_linha']) : '—' ?></span>
            <?php if ($c['lido_em']): ?><span>Consulta ao banco: <?= date('d/m H:i', strtotime((string) $c['lido_em'])) ?></span><?php endif; ?>
            <?php if ($pc['yz']): ?><span><?= $pc['yz'] ?> no Yzidro sem o banco</span><?php endif; ?>
          </div>
        </div>
        <?php endforeach; ?>
      </div>

      <section class="panel">
        <div class="panel-header">
          <span class="panel-title">Divergências até <?= cbSemana($data) ?> <?= cbData($data) ?></span>
          <div class="filtro-conta" id="filtroConta">
            <button type="button" class="chip ativa" data-cb="">Todas as contas</button>
            <?php foreach ($r['contas'] as $c): ?>
            <button type="button" class="chip" data-cb="<?= $c['cb'] ?>"><?= cbEsc($c['banco'] . ' ' . preg_replace('/^.*?\s(?=\S+$)/', '', $c['nome'])) ?></button>
            <?php endforeach; ?>
          </div>
        </div>
        <div class="abas" role="tablist">
          <button type="button" class="aba ativa" data-lista="pares">Falta conciliar <b><?= count($listas['pares']) ?></b></button>
          <button type="button" class="aba" data-lista="so_banco">Só no banco <b><?= count($listas['so_banco']) ?></b></button>
          <button type="button" class="aba" data-lista="so_yzidro">Só no Yzidro <b><?= count($listas['so_yzidro']) ?></b></button>
          <button type="button" class="aba" data-lista="data_diferente">Conciliado em outra data <b><?= count($listas['data_diferente']) ?></b></button>
        </div>

        <div class="lista ativa" id="l-pares">
          <div class="lista-nota">O banco tem a linha e o Yzidro tem o lançamento, com o mesmo valor e até <?= CBC_JANELA ?> dias de diferença, mas os dois ainda não foram ligados. Falta só conciliar no Yzidro.<?= $antigos['pares'] ? ' Fora do período: ' . $antigos['pares'] . '.' : '' ?></div>
          <?php if (!$listas['pares']): ?><div class="vazio">Nenhum par aguardando conciliação no período.</div><?php else: ?>
          <div class="table-wrap"><table>
            <thead><tr><th>Conta</th><th>Banco</th><th>Descrição no banco</th><th>Yzidro</th><th>Lançamento no Yzidro</th><th class="num">Valor</th></tr></thead>
            <tbody>
            <?php foreach ($listas['pares'] as $p): $b = $p['banco']; $y = $p['yzidro']; ?>
              <tr data-cb="<?= $b['cb'] ?>">
                <td class="muted"><?= cbEsc($contaNome[$b['cb']]) ?></td>
                <td><?= cbData($b['data']) ?><?= $b['hora'] && $b['hora'] !== '23:59' ? ' <span class="muted">' . cbEsc($b['hora']) . '</span>' : '' ?></td>
                <td class="desc"><?= cbEsc($b['descricao']) ?></td>
                <td><?= cbData($y['data']) ?><?= $p['dias'] ? ' <span class="pill p-cinza">' . $p['dias'] . 'd</span>' : '' ?></td>
                <td class="desc"><?= cbEsc($y['descricao']) ?><?= $y['titulo'] ? '<div class="muted">' . cbEsc($y['titulo']) . ' · caixa ' . $y['id'] . '</div>' : '<div class="muted">caixa ' . $y['id'] . '</div>' ?></td>
                <td class="num <?= $b['valor'] < 0 ? 'neg' : 'pos' ?>"><?= cbMoney($b['valor']) ?></td>
              </tr>
            <?php endforeach; ?>
            </tbody>
          </table></div>
          <?php endif; ?>
        </div>

        <div class="lista" id="l-so_banco">
          <div class="lista-nota">Movimento do banco que não tem lançamento no Yzidro (o Yzidro marca como "não encontrado"). Quando há um título em aberto do mesmo CNPJ e valor, ele aparece como sugestão de baixa; <b>possível</b> quer dizer mesmo valor e nome parecido, sem CNPJ para confirmar.<?= $antigos['so_banco'] ? ' Mais antigos fora do período: ' . $antigos['so_banco'] . '.' : '' ?></div>
          <?php if (!$listas['so_banco']): ?><div class="vazio">Nenhuma linha do banco sem lançamento no período.</div><?php else: ?>
          <div class="table-wrap"><table>
            <thead><tr><th>Conta</th><th>Data</th><th>Descrição no banco</th><th class="num">Valor</th><th>Sugestão</th></tr></thead>
            <tbody>
            <?php foreach ($listas['so_banco'] as $b): $s = $b['sugestao'] ?? null; ?>
              <tr data-cb="<?= $b['cb'] ?>">
                <td class="muted"><?= cbEsc($contaNome[$b['cb']]) ?></td>
                <td><?= cbData($b['data']) ?><?= $b['hora'] && $b['hora'] !== '23:59' ? ' <span class="muted">' . cbEsc($b['hora']) . '</span>' : '' ?></td>
                <td class="desc"><?= cbEsc($b['descricao']) ?></td>
                <td class="num <?= $b['valor'] < 0 ? 'neg' : 'pos' ?>"><?= cbMoney($b['valor']) ?></td>
                <td><?php if ($s): ?>
                  <span class="pill <?= $s['certeza'] === 'certa' ? 'p-ok' : 'p-aviso' ?>"><?= $s['certeza'] === 'certa' ? 'Mesmo CNPJ' : 'Possível' ?></span>
                  Baixar <?= $s['tipo'] === 'pagar' ? 'a pagar' : 'a receber' ?> <?= $s['titulo'] ?><?= $s['parcela'] ? '/' . $s['parcela'] : '' ?>
                  <div class="muted"><?= cbEsc($s['nome']) ?> · venc. <?= cbData($s['vencimento']) ?></div>
                <?php else: ?><span class="muted">Lançar no Yzidro</span><?php endif; ?></td>
              </tr>
            <?php endforeach; ?>
            </tbody>
          </table></div>
          <?php endif; ?>
        </div>

        <div class="lista" id="l-so_yzidro">
          <div class="lista-nota">Lançado na conta do Yzidro, mas sem linha correspondente no extrato do banco. Pode ser pagamento ainda não debitado, conta trocada ou valor diferente: confira no banco antes de mexer.<?= $antigos['so_yzidro'] ? ' Mais antigos fora do período: ' . $antigos['so_yzidro'] . '.' : '' ?></div>
          <?php if (!$listas['so_yzidro']): ?><div class="vazio">Nenhum lançamento do Yzidro sem o banco no período.</div><?php else: ?>
          <div class="table-wrap"><table>
            <thead><tr><th>Conta</th><th>Data</th><th>Lançamento no Yzidro</th><th>Título</th><th class="num">Valor</th></tr></thead>
            <tbody>
            <?php foreach ($listas['so_yzidro'] as $y): ?>
              <tr data-cb="<?= $y['cb'] ?>">
                <td class="muted"><?= cbEsc($contaNome[$y['cb']]) ?></td>
                <td><?= cbData($y['data']) ?></td>
                <td class="desc"><?= cbEsc($y['descricao']) ?><div class="muted">caixa <?= $y['id'] ?></div></td>
                <td><?= $y['titulo'] ? cbEsc($y['titulo']) : '<span class="muted">—</span>' ?></td>
                <td class="num <?= $y['valor'] < 0 ? 'neg' : 'pos' ?>"><?= cbMoney($y['valor']) ?></td>
              </tr>
            <?php endforeach; ?>
            </tbody>
          </table></div>
          <?php endif; ?>
        </div>

        <div class="lista" id="l-data_diferente">
          <div class="lista-nota">Já conciliados, mas com a data do Yzidro diferente da data do banco. Não muda o saldo de hoje, só o de cada dia no histórico. Mostra os últimos <?= CBC_HISTORICO ?> dias.</div>
          <?php if (!$listas['data_diferente']): ?><div class="vazio">Nenhum lançamento conciliado em data diferente nos últimos <?= CBC_HISTORICO ?> dias.</div><?php else: ?>
          <div class="table-wrap"><table>
            <thead><tr><th>Conta</th><th>Banco</th><th>Yzidro</th><th>Descrição no banco</th><th class="num">Valor</th></tr></thead>
            <tbody>
            <?php foreach ($listas['data_diferente'] as $x): ?>
              <tr data-cb="<?= $x['cb'] ?>">
                <td class="muted"><?= cbEsc($contaNome[$x['cb']]) ?></td>
                <td><?= cbData($x['banco_data']) ?></td>
                <td><?= cbData($x['yzidro_data']) ?></td>
                <td class="desc"><?= cbEsc($x['descricao']) ?></td>
                <td class="num <?= $x['valor'] < 0 ? 'neg' : 'pos' ?>"><?= cbMoney($x['valor']) ?></td>
              </tr>
            <?php endforeach; ?>
            </tbody>
          </table></div>
          <?php endif; ?>
        </div>
      </section>

      <section class="panel">
        <div class="panel-header">
          <span class="panel-title">Dia a dia</span>
          <div class="filtro-conta" id="filtroHist">
            <?php foreach ($r['contas'] as $i => $c): ?>
            <button type="button" class="chip<?= $i === 0 ? ' ativa' : '' ?>" data-cb="<?= $c['cb'] ?>"><?= cbEsc($c['banco'] . ' ' . preg_replace('/^.*?\s(?=\S+$)/', '', $c['nome'])) ?></button>
            <?php endforeach; ?>
          </div>
        </div>
        <?php foreach ($r['contas'] as $i => $c): ?>
        <div class="table-wrap hist" data-cb="<?= $c['cb'] ?>"<?= $i ? ' hidden' : '' ?>>
          <table>
            <thead><tr><th>Dia</th><th class="num">Linhas</th><th class="num">Entradas</th><th class="num">Saídas</th><th class="num">Saldo pelo extrato</th><th class="num">Banco sem lançamento</th><th class="num">Yzidro sem banco</th><th class="num">Sem explicação</th></tr></thead>
            <tbody>
            <?php foreach (array_reverse($r['historico'][$c['cb']] ?? []) as $h): ?>
              <tr class="dia<?= $h['data'] === $data ? ' sel' : '' ?>" data-href="<?= cbEsc($q($h['data'])) ?>">
                <td><?= cbSemana($h['data']) ?> <?= cbData($h['data']) ?></td>
                <td class="num muted"><?= $h['linhas'] ?: '—' ?></td>
                <td class="num pos"><?= $h['entradas'] ? cbMoney($h['entradas']) : '—' ?></td>
                <td class="num neg"><?= $h['saidas'] ? cbMoney($h['saidas']) : '—' ?></td>
                <td class="num" style="font-weight:700"><?= cbMoney($h['saldo_extrato']) ?></td>
                <td class="num"><?= $h['pend_n'] ? '<span class="pill p-aviso">' . $h['pend_n'] . '</span> ' . cbMoney($h['pend']) : '—' ?></td>
                <td class="num"><?= $h['aberto_n'] ? '<span class="pill p-info">' . $h['aberto_n'] . '</span> ' . cbMoney($h['aberto']) : '—' ?></td>
                <td class="num <?= abs($h['sem_explicacao']) > CBC_TOLERANCIA ? 'neg' : 'muted' ?>"><?= abs($h['sem_explicacao']) > CBC_TOLERANCIA ? cbMoney($h['sem_explicacao']) : 'fecha' ?></td>
              </tr>
            <?php endforeach; ?>
            </tbody>
          </table>
        </div>
        <?php endforeach; ?>
      </section>
      <?php endif; ?>
    </div>
  </div>
</div>

<script>
(function () {
  var conta = '';
  function filtrar() {
    document.querySelectorAll('.lista tbody tr').forEach(function (tr) {
      tr.hidden = conta !== '' && tr.getAttribute('data-cb') !== conta;
    });
  }
  document.querySelectorAll('#filtroConta .chip').forEach(function (b) {
    b.addEventListener('click', function () {
      document.querySelectorAll('#filtroConta .chip').forEach(function (x) { x.classList.toggle('ativa', x === b); });
      conta = b.getAttribute('data-cb');
      filtrar();
    });
  });
  document.querySelectorAll('.aba').forEach(function (a) {
    a.addEventListener('click', function () {
      document.querySelectorAll('.aba').forEach(function (x) { x.classList.toggle('ativa', x === a); });
      document.querySelectorAll('.lista').forEach(function (l) { l.classList.toggle('ativa', l.id === 'l-' + a.getAttribute('data-lista')); });
    });
  });
  document.querySelectorAll('#filtroHist .chip').forEach(function (b) {
    b.addEventListener('click', function () {
      document.querySelectorAll('#filtroHist .chip').forEach(function (x) { x.classList.toggle('ativa', x === b); });
      document.querySelectorAll('.hist').forEach(function (h) { h.hidden = h.getAttribute('data-cb') !== b.getAttribute('data-cb'); });
    });
  });
  document.querySelectorAll('tr.dia').forEach(function (tr) {
    tr.addEventListener('click', function () { location.href = tr.getAttribute('data-href'); });
  });
})();
</script>
</body>
</html>
