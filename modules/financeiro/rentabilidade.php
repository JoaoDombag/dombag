<?php
declare(strict_types=1);
require_once $_SERVER['DOCUMENT_ROOT'] . '/config/config.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/modules/login/auth.php';

// ══════════════════════════════════════════════════════════════════════════════
//  DOMBAG — Rentabilidade mensal (só administradores)
//  Fechamento gerencial por pedido: receita sem IPI, CMV, comissão, frete,
//  imposto gerencial, custo fixo rateado, resultado e preço-alvo.
//  Regras e consultas: shared/rentabilidade.php. Só leitura do Yzidro.
// ══════════════════════════════════════════════════════════════════════════════

$st = dbPDO()->prepare('SELECT USU_ADMIN FROM USUARIOS WHERE USU_CODIGO = :c');
$st->execute([':c' => usuCodigo()]);
if (empty($st->fetchColumn())) {
    http_response_code(403);
    include $_SERVER['DOCUMENT_ROOT'] . '/shared/403.php';
    exit;
}

require_once $_SERVER['DOCUMENT_ROOT'] . '/shared/rentabilidade.php';

$hoje = date('Y-m-d');
$mesAtual = substr($hoje, 0, 7);
// Padrão: o último mês fechado
$mesPadrao = date('Y-m', strtotime($mesAtual . '-01 -1 month'));
$mes = (string) ($_GET['mes'] ?? $mesPadrao);
if (!preg_match('/^\d{4}-\d{2}$/', $mes) || $mes > $mesAtual) $mes = $mesPadrao;

function rtNum($v, float $padrao): float
{
    if ($v === null || trim((string) $v) === '') return $padrao;
    $s = str_replace(['R$', ' ', '%'], '', (string) $v);
    if (str_contains($s, ',')) $s = str_replace(['.', ','], ['', '.'], $s);
    return is_numeric($s) ? (float) $s : $padrao;
}
$p = RT_PADRAO;
$p['custo_fixo'] = max(0.0, rtNum($_GET['custo_fixo'] ?? null, RT_PADRAO['custo_fixo']));
$p['imposto'] = max(0.0, min(0.9, rtNum($_GET['imposto'] ?? null, RT_PADRAO['imposto'] * 100) / 100));
$p['alvo'] = max(0.0, min(0.5, rtNum($_GET['alvo'] ?? null, RT_PADRAO['alvo'] * 100) / 100));
$alterado = $p['custo_fixo'] != RT_PADRAO['custo_fixo'] || abs($p['imposto'] - RT_PADRAO['imposto']) > 1e-9 || abs($p['alvo'] - RT_PADRAO['alvo']) > 1e-9;

$erro = '';
$r = null;
try {
    $pg = dbPG();
    if (!$pg) throw new RuntimeException('Sem conexão com o Yzidro.');
    $r = rtDados($pg, $mes, $p);
} catch (Throwable $e) {
    $erro = $e->getMessage();
}

function rtEsc($v): string { return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); }
function rtMoney(?float $v): string { return $v === null ? '—' : ($v < 0 ? '−' : '') . 'R$ ' . number_format(abs($v), 2, ',', '.'); }
function rtMil(?float $v): string { return $v === null ? '—' : ($v < 0 ? '−' : '') . number_format(abs($v), 0, ',', '.'); }
function rtPct(?float $v, int $c = 1): string { return $v === null ? '—' : number_format($v * 100, $c, ',', '.') . '%'; }
function rtData(string $d): string { return date('d/m', strtotime($d)); }
function rtNomeMes(string $mes): string
{
    $n = ['', 'janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho', 'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro'];
    return $n[(int) substr($mes, 5, 2)] . '/' . substr($mes, 0, 4);
}
function rtCorMargem(?float $m, float $alvo): string
{
    if ($m === null) return '';
    if ($m < 0) return 'neg';
    return $m < $alvo ? 'amb' : 'pos';
}
$params = array_filter(['custo_fixo' => $_GET['custo_fixo'] ?? null, 'imposto' => $_GET['imposto'] ?? null, 'alvo' => $_GET['alvo'] ?? null], static fn ($v) => $v !== null && $v !== '');
$q = static fn (string $m) => '?' . http_build_query(['mes' => $m] + $params);
$mesAnt = date('Y-m', strtotime($mes . '-01 -1 month'));
$mesProx = date('Y-m', strtotime($mes . '-01 +1 month'));
?>
<!DOCTYPE html>
<html lang="pt-br" data-theme="<?= htmlspecialchars(dombagTema()) ?>">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Rentabilidade Mensal | DOMBAG</title>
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
.alert-err{background:rgba(239,68,68,.1);border:1px solid rgba(239,68,68,.25);color:var(--red);border-radius:8px;padding:10px 16px;font-size:12.5px;flex-shrink:0;}
.aviso{background:rgba(12,183,242,.07);border:1px solid rgba(12,183,242,.2);border-radius:8px;padding:10px 16px;font-size:12px;color:var(--text-muted);line-height:1.55;flex-shrink:0;}
.aviso b{color:var(--text-primary);font-weight:600;}
.aviso.amb{background:rgba(245,158,11,.08);border-color:rgba(245,158,11,.25);}
.opcoes{display:flex;flex-wrap:wrap;gap:10px 14px;align-items:center;background:var(--card-bg);border:1px solid var(--border);border-radius:var(--radius);padding:12px 16px;font-size:12.5px;flex-shrink:0;}
.opcoes label{display:inline-flex;align-items:center;gap:6px;}
.opcoes input[type=text]{height:32px;padding:0 10px;font-size:12.5px;font-family:inherit;background:var(--blue-deep);border:1px solid var(--border);border-radius:7px;color:var(--text-primary);width:110px;text-align:right;}
.opcoes input.curto{width:70px;}
.mes{font-size:14px;font-weight:700;min-width:130px;text-align:center;text-transform:capitalize;}
.btn{display:inline-flex;align-items:center;justify-content:center;min-width:32px;height:32px;padding:0 10px;border-radius:7px;border:1px solid var(--border);background:var(--blue-deep);color:var(--text-primary);text-decoration:none;font-size:13px;font-family:inherit;cursor:pointer;}
.btn:hover{background:var(--card-hover);}
.btn.off{opacity:.35;pointer-events:none;}
.btn-primary{background:var(--blue-accent);color:#fff;border:none;padding:8px 16px;border-radius:7px;font-size:13px;font-weight:600;font-family:inherit;cursor:pointer;margin-left:auto;}
.btn-primary:hover{background:var(--blue-accent-hover);}
.kpi-row{display:grid;grid-template-columns:repeat(6,1fr);gap:12px;flex-shrink:0;}
.kpi{background:var(--card-bg);border:1px solid var(--border);border-radius:var(--radius);padding:13px 16px;}
.kpi-lbl{font-size:11px;color:var(--text-muted);font-weight:500;margin-bottom:6px;}
.kpi-val{font-size:18px;font-weight:700;letter-spacing:-.4px;white-space:nowrap;}
.kpi-sub{font-size:11px;color:var(--text-muted);margin-top:2px;}
.pos{color:#22c55e;} .neg{color:var(--red);} .amb{color:#f59e0b;}
.panel{background:var(--card-bg);border:1px solid var(--border);border-radius:var(--radius);overflow:hidden;flex-shrink:0;}
.panel-header{padding:12px 16px;border-bottom:1px solid var(--border);display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap;}
.panel-title{font-size:13.5px;font-weight:600;}
.panel-sub{font-size:11.5px;color:var(--text-muted);}
.dre{display:grid;grid-template-columns:1.2fr 1fr;gap:12px;flex-shrink:0;}
.dre table td{padding:7px 14px;}
.dre tr.tot td{font-weight:700;border-top:1px solid var(--border);}
.pill{display:inline-flex;align-items:center;padding:2px 8px;border-radius:999px;font-size:10.5px;font-weight:600;white-space:nowrap;margin:1px 2px 1px 0;}
.p-erro{background:rgba(239,68,68,.14);color:var(--red);}
.p-aviso{background:rgba(245,158,11,.14);color:#f59e0b;}
.p-ok{background:rgba(34,197,94,.12);color:#22c55e;}
.abas{display:flex;gap:4px;flex-wrap:wrap;padding:10px 16px 0;}
.aba{background:none;border:1px solid transparent;border-bottom:none;color:var(--text-muted);font:inherit;font-size:12.5px;padding:8px 12px;border-radius:7px 7px 0 0;cursor:pointer;}
.aba.ativa{background:var(--blue-deep);border-color:var(--border);color:var(--text-primary);font-weight:600;}
.aba b{margin-left:4px;}
.lista{display:none;}
.lista.ativa{display:block;}
.lista-nota{padding:10px 16px;font-size:12px;color:var(--text-muted);border-bottom:1px solid var(--border);line-height:1.5;display:flex;gap:12px;align-items:center;flex-wrap:wrap;}
.lista-nota input[type=search]{height:30px;padding:0 10px;font-size:12.5px;font-family:inherit;background:var(--blue-deep);border:1px solid var(--border);border-radius:7px;color:var(--text-primary);width:240px;}
.lista-nota label{display:inline-flex;gap:6px;align-items:center;cursor:pointer;}
.table-wrap{overflow:auto;max-height:560px;}
table{width:100%;border-collapse:collapse;}
th{padding:8px 10px;text-align:left;font-size:10px;font-weight:700;color:var(--text-muted);letter-spacing:.07em;text-transform:uppercase;border-bottom:1px solid var(--border);background:var(--tooltip-bg);white-space:nowrap;position:sticky;top:0;z-index:1;}
td{padding:7px 10px;font-size:12.5px;border-bottom:1px solid var(--border);vertical-align:top;}
.num{text-align:right;white-space:nowrap;font-variant-numeric:tabular-nums;}
.muted{color:var(--text-muted);font-size:11.5px;}
.vazio{padding:22px 16px;text-align:center;color:var(--text-muted);font-size:12.5px;}
tr.inc td{opacity:.7;}
.avisos{margin-top:3px;}
#tblPed td:first-child{white-space:nowrap;}
#tblPed td:nth-child(2){min-width:180px;}
tfoot td{font-weight:700;background:var(--tooltip-bg);}
@media(max-width:1400px){.kpi-row{grid-template-columns:repeat(3,1fr);}.dre{grid-template-columns:1fr;}}
@media(max-width:700px){.kpi-row{grid-template-columns:1fr 1fr;}.content{padding:14px;}}
</style>
</head>
<body>
<div class="app-wrapper">
  <?php include $_SERVER['DOCUMENT_ROOT'] . '/shared/sidebar.php'; ?>
  <div class="main">
    <header class="topbar">
      <div class="page-title">
        <h1>Rentabilidade Mensal</h1>
        <p>Fechamento gerencial por pedido: venda, CMV, comissão, frete, imposto e custo fixo · Yzidro · somente leitura</p>
      </div>
    </header>

    <div class="content">
      <form class="opcoes" method="get">
        <a class="btn" href="<?= rtEsc($q($mesAnt)) ?>" aria-label="Mês anterior">‹</a>
        <span class="mes"><?= rtEsc(rtNomeMes($mes)) ?></span>
        <a class="btn<?= $mesProx > $mesAtual ? ' off' : '' ?>" href="<?= rtEsc($q($mesProx)) ?>" aria-label="Próximo mês">›</a>
        <input type="hidden" name="mes" value="<?= rtEsc($mes) ?>">
        <label>Custo fixo do mês <input type="text" name="custo_fixo" inputmode="decimal" value="<?= rtEsc(number_format($p['custo_fixo'], 2, ',', '.')) ?>"></label>
        <label>Imposto gerencial <input class="curto" type="text" name="imposto" inputmode="decimal" value="<?= rtEsc(number_format($p['imposto'] * 100, 2, ',', '.')) ?>">%</label>
        <label>Margem alvo <input class="curto" type="text" name="alvo" inputmode="decimal" value="<?= rtEsc(number_format($p['alvo'] * 100, 2, ',', '.')) ?>">%</label>
        <?php if ($alterado): ?><a class="btn" href="?mes=<?= rtEsc($mes) ?>">Voltar ao aprovado</a><?php endif; ?>
        <button class="btn-primary" type="submit">Recalcular</button>
      </form>

      <?php if ($erro !== ''): ?>
      <div class="alert-err"><?= rtEsc($erro) ?></div>
      <?php else:
        $T = $r['totais'];
        $F = $r['fontes']; ?>

      <div class="aviso">
        <b>Metodologia aprovada:</b> custo fixo de <?= rtMoney($p['custo_fixo']) ?> rateado pela receita sem IPI (<?= rtPct($r['taxa_fixo'], 2) ?> da receita neste mês);
        imposto gerencial de <?= rtPct($p['imposto'], 2) ?> sobre a venda menos o CMV; carga esperada de <?= rtPct($p['carga_min'], 0) ?> a <?= rtPct($p['carga_max'], 0) ?>; margem líquida alvo de <?= rtPct($p['alvo'], 0) ?>.
        <b>CMV</b> = materiais e embalagens consumidos nas OPs do pedido, pelo custo do movimento de estoque; <b>comissão</b> e <b>frete</b> = serviços 180 e 231 lançados na OP. Mão de obra e demais custos da fábrica estão no custo fixo.
        Pedido sem OP, com OP aberta ou devolução fica <b>fora do resultado</b>, sem estimativa. É uma simulação gerencial, diferente da apuração fiscal.
        <?php if ($alterado): ?><br><span class="pill p-aviso">Simulação</span> Parâmetros diferentes dos aprovados.<?php endif; ?>
      </div>

      <?php if ($mes === $mesAtual): ?>
      <div class="aviso amb"><b>Mês em andamento:</b> o custo fixo do mês inteiro está sendo rateado só sobre a receita finalizada até hoje (<?= rtPct($r['taxa_fixo']) ?> da receita), então o resultado e a margem ainda vão subir. Use os meses fechados para avaliar.</div>
      <?php endif; ?>

      <?php if (!$r['pedidos']): ?>
      <div class="aviso amb">Nenhum pedido finalizado em <?= rtEsc(rtNomeMes($mes)) ?>.</div>
      <?php else: ?>

      <div class="kpi-row">
        <div class="kpi"><div class="kpi-lbl">Receita sem IPI</div><div class="kpi-val"><?= rtMoney($T['receita_total']) ?></div><div class="kpi-sub"><?= $T['pedidos'] ?> pedidos finalizados</div></div>
        <div class="kpi"><div class="kpi-lbl">Margem de contribuição</div><div class="kpi-val"><?= rtMoney($T['mc']) ?></div><div class="kpi-sub"><?= rtPct($T['mc_pct']) ?> da receita calculada</div></div>
        <div class="kpi"><div class="kpi-lbl">Resultado</div><div class="kpi-val <?= $T['resultado'] < 0 ? 'neg' : 'pos' ?>"><?= rtMoney($T['resultado']) ?></div><div class="kpi-sub">depois do custo fixo rateado</div></div>
        <div class="kpi"><div class="kpi-lbl">Margem líquida</div><div class="kpi-val <?= rtCorMargem($T['margem'], $p['alvo']) ?>"><?= rtPct($T['margem']) ?></div><div class="kpi-sub">alvo <?= rtPct($p['alvo'], 0) ?></div></div>
        <div class="kpi"><div class="kpi-lbl">Carga efetiva do imposto</div><div class="kpi-val <?= $T['carga_ok'] ? 'pos' : 'amb' ?>"><?= rtPct($T['carga'], 2) ?></div><div class="kpi-sub">esperado <?= rtPct($p['carga_min'], 0) ?> a <?= rtPct($p['carga_max'], 0) ?></div></div>
        <div class="kpi"><div class="kpi-lbl">Fora do resultado</div><div class="kpi-val <?= $T['incompletos'] ? 'amb' : 'pos' ?>"><?= $T['incompletos'] ?></div><div class="kpi-sub"><?= $T['incompletos'] ? rtMoney($T['receita_incompleta']) . ' de receita' : 'todos com fontes completas' ?></div></div>
      </div>

      <div class="dre">
        <section class="panel">
          <div class="panel-header"><span class="panel-title">Resultado do mês</span><span class="panel-sub"><?= $T['completos'] ?> pedidos com fontes completas</span></div>
          <div class="table-wrap"><table>
            <tbody>
              <tr><td>Receita sem IPI</td><td class="num"><?= rtMoney($T['receita']) ?></td><td class="num muted">100%</td></tr>
              <tr><td>(−) CMV</td><td class="num"><?= rtMoney(-$T['cmv']) ?></td><td class="num muted"><?= rtPct($T['receita'] ? $T['cmv'] / $T['receita'] : null) ?></td></tr>
              <tr><td>(−) Comissão</td><td class="num"><?= rtMoney(-$T['comissao']) ?></td><td class="num muted"><?= rtPct($T['receita'] ? $T['comissao'] / $T['receita'] : null) ?></td></tr>
              <tr><td>(−) Frete</td><td class="num"><?= rtMoney(-$T['frete']) ?></td><td class="num muted"><?= rtPct($T['receita'] ? $T['frete'] / $T['receita'] : null) ?></td></tr>
              <tr><td>(−) Imposto gerencial</td><td class="num"><?= rtMoney(-$T['imposto']) ?></td><td class="num muted"><?= rtPct($T['carga']) ?></td></tr>
              <tr class="tot"><td>Margem de contribuição</td><td class="num"><?= rtMoney($T['mc']) ?></td><td class="num"><?= rtPct($T['mc_pct']) ?></td></tr>
              <tr><td>(−) Custo fixo rateado</td><td class="num"><?= rtMoney(-$T['fixo']) ?></td><td class="num muted"><?= rtPct($r['taxa_fixo']) ?></td></tr>
              <tr class="tot"><td>Resultado</td><td class="num <?= $T['resultado'] < 0 ? 'neg' : 'pos' ?>"><?= rtMoney($T['resultado']) ?></td><td class="num <?= rtCorMargem($T['margem'], $p['alvo']) ?>"><?= rtPct($T['margem']) ?></td></tr>
              <?php if ($T['incompletos']): ?>
              <tr><td class="muted" colspan="3">O custo fixo dos <?= $T['incompletos'] ?> pedidos fora do resultado (<?= rtMoney($T['receita_incompleta'] * $r['taxa_fixo']) ?>) não está aqui.</td></tr>
              <?php endif; ?>
            </tbody>
          </table></div>
        </section>

        <section class="panel">
          <div class="panel-header"><span class="panel-title">Conciliação das fontes</span><span class="panel-sub">Histórico × OPs × NF-e</span></div>
          <div class="table-wrap"><table>
            <tbody>
              <tr><td>Histórico de Vendas (pedidos finalizados)</td><td class="num"><?= rtMoney($F['historico']) ?></td><td class="num muted"><?= $F['historico_n'] ?> pedidos</td></tr>
              <tr><td>Pedidos com OP (base do CMV)</td><td class="num"><?= rtMoney($F['com_op']) ?></td><td class="num muted"><?= $F['com_op_n'] ?> pedidos</td></tr>
              <tr><td>NF-e de venda sem IPI</td><td class="num"><?= rtMoney($F['nfe_sem_ipi']) ?></td><td class="num muted"><?= $F['nfe_n'] ?> notas</td></tr>
              <tr><td>IPI das NF-e de venda</td><td class="num"><?= rtMoney($F['nfe_ipi']) ?></td><td></td></tr>
              <tr class="tot"><td>Histórico − NF-e sem IPI</td><td class="num <?= abs($F['historico'] - $F['nfe_sem_ipi']) > 0.01 ? 'amb' : 'pos' ?>"><?= rtMoney($F['historico'] - $F['nfe_sem_ipi']) ?></td><td></td></tr>
              <tr><td>Pedidos sem NF-e</td><td class="num <?= $F['pedido_sem_nfe'] ? 'amb' : '' ?>"><?= $F['pedido_sem_nfe'] ?></td><td class="muted">mesmo cliente e valor em até <?= RT_CONCILIA_DIAS ?> dias</td></tr>
              <tr><td>NF-e sem pedido</td><td class="num <?= $F['nfe_sem_pedido'] ? 'amb' : '' ?>"><?= count($F['nfe_sem_pedido']) ?></td><td class="muted">ver aba Conciliação</td></tr>
            </tbody>
          </table></div>
        </section>
      </div>

      <?php
        $comAviso = count(array_filter($r['pedidos'], static fn ($x) => $x['avisos'] || $x['incompleto']));
        $abas = ['ped' => ['Por pedido', count($r['pedidos'])], 'rep' => ['Por representante', count($r['por_rep'])], 'tipo' => ['Por tipo de produto', count($r['por_tipo'])], 'cli' => ['Por cliente', count($r['por_cli'])], 'conc' => ['Conciliação', $F['pedido_sem_nfe'] + count($F['nfe_sem_pedido'])]];
      ?>
      <section class="panel">
        <div class="abas">
          <?php $pri = true; foreach ($abas as $k => [$rot, $n]): ?>
          <button type="button" class="aba<?= $pri ? ' ativa' : '' ?>" data-lista="<?= $k ?>"><?= rtEsc($rot) ?> <b><?= $n ?></b></button>
          <?php $pri = false; endforeach; ?>
        </div>

        <div class="lista ativa" id="l-ped">
          <div class="lista-nota">
            <input type="search" id="busca" placeholder="Buscar pedido, cliente ou representante" aria-label="Buscar">
            <label><input type="checkbox" id="soAviso"> Só com aviso ou fora do resultado (<?= $comAviso ?>)</label>
            <span>Ordem: pior margem primeiro. Preço-alvo = receita que dá <?= rtPct($p['alvo'], 0) ?> de margem líquida, com CMV e frete fixos e comissão e custo fixo proporcionais à receita.</span>
          </div>
          <div class="table-wrap"><table id="tblPed">
            <thead><tr><th>Pedido</th><th>Cliente</th><th class="num">Receita</th><th class="num">CMV</th><th class="num">Comissão</th><th class="num">Frete</th><th class="num">Imposto</th><th class="num">MC</th><th class="num">Custo fixo</th><th class="num">Resultado</th><th class="num">Margem</th><th class="num">Preço-alvo</th></tr></thead>
            <tbody>
            <?php foreach ($r['pedidos'] as $x):
              $busca = mb_strtolower($x['pedido'] . ' ' . $x['cliente'] . ' ' . $x['representante']); ?>
              <tr class="<?= $x['incompleto'] ? 'inc' : '' ?>" data-busca="<?= rtEsc($busca) ?>" data-aviso="<?= $x['avisos'] || $x['incompleto'] ? 1 : 0 ?>">
                <td><b><?= $x['pedido'] ?></b><div class="muted"><?= rtData($x['data']) ?></div><?= $x['nfe'] ? '<div class="muted">NF ' . rtEsc($x['nfe']['numero']) . '</div>' : '' ?></td>
                <td><?= rtEsc($x['cliente']) ?><div class="muted"><?= rtEsc($x['representante'] ?: 'sem representante') ?></div><div class="muted"><?= rtEsc($x['tipo']) ?> · <?= number_format($x['qtd'], 0, ',', '.') ?> un</div><?php if ($x['incompleto'] || $x['avisos']): ?><div class="avisos"><?= $x['incompleto'] ? '<span class="pill p-erro">' . rtEsc($x['incompleto']) . '</span>' : '' ?><?php foreach ($x['avisos'] as $a): ?><span class="pill p-aviso"><?= rtEsc($a) ?></span><?php endforeach; ?></div><?php endif; ?></td>
                <td class="num"><?= rtMil($x['receita']) ?></td>
                <td class="num"><?= $x['ops'] ? rtMil($x['cmv']) : '—' ?></td>
                <td class="num"><?= $x['ops'] ? rtMil($x['comissao']) : '—' ?></td>
                <td class="num"><?= $x['ops'] ? rtMil($x['frete']) : '—' ?></td>
                <td class="num"><?= rtMil($x['imposto']) ?></td>
                <td class="num"><?= rtMil($x['mc']) ?><?= $x['mc_pct'] !== null ? '<div class="muted">' . rtPct($x['mc_pct']) . '</div>' : '' ?></td>
                <td class="num"><?= rtMil($x['fixo']) ?></td>
                <td class="num <?= $x['resultado'] !== null && $x['resultado'] < 0 ? 'neg' : '' ?>"><b><?= rtMil($x['resultado']) ?></b></td>
                <td class="num <?= rtCorMargem($x['margem'], $p['alvo']) ?>"><b><?= rtPct($x['margem']) ?></b></td>
                <td class="num"><?php if ($x['preco_alvo'] !== null && $x['ajuste'] > 0.0005): ?><?= rtMil($x['preco_alvo']) ?><div class="amb" style="font-size:11px">+<?= rtPct($x['ajuste']) ?><?= $x['qtd'] > 0 ? ' · ' . rtMoney($x['preco_alvo'] / $x['qtd']) . '/un' : '' ?></div><?php elseif ($x['preco_alvo'] !== null): ?><span class="muted">no alvo</span><?php else: ?>—<?php endif; ?></td>
                
              </tr>
            <?php endforeach; ?>
            </tbody>
            <tfoot><tr><td colspan="2">Pedidos com fontes completas (<?= $T['completos'] ?>)</td><td class="num"><?= rtMil($T['receita']) ?></td><td class="num"><?= rtMil($T['cmv']) ?></td><td class="num"><?= rtMil($T['comissao']) ?></td><td class="num"><?= rtMil($T['frete']) ?></td><td class="num"><?= rtMil($T['imposto']) ?></td><td class="num"><?= rtMil($T['mc']) ?></td><td class="num"><?= rtMil($T['fixo']) ?></td><td class="num"><?= rtMil($T['resultado']) ?></td><td class="num"><?= rtPct($T['margem']) ?></td><td></td></tr></tfoot>
          </table></div>
        </div>

        <?php foreach (['rep' => ['por_rep', 'Representante'], 'tipo' => ['por_tipo', 'Tipo de produto'], 'cli' => ['por_cli', 'Cliente']] as $k => [$chave, $rot]): ?>
        <div class="lista" id="l-<?= $k ?>">
          <div class="table-wrap"><table>
            <thead><tr><th><?= $rot ?></th><th class="num">Pedidos</th><th class="num">Receita</th><th class="num">CMV</th><th class="num">Comissão</th><th class="num">Frete</th><th class="num">Imposto</th><th class="num">MC</th><th class="num">Custo fixo</th><th class="num">Resultado</th><th class="num">Margem</th><th class="num">Fora do resultado</th></tr></thead>
            <tbody>
            <?php foreach ($r[$chave] as $g): ?>
              <tr><td><?= rtEsc($g['nome']) ?></td><td class="num"><?= $g['pedidos'] ?></td><td class="num"><?= rtMil($g['receita']) ?></td><td class="num"><?= rtMil($g['cmv']) ?></td><td class="num"><?= rtMil($g['comissao']) ?></td><td class="num"><?= rtMil($g['frete']) ?></td><td class="num"><?= rtMil($g['imposto']) ?></td><td class="num"><?= rtMil($g['mc']) ?></td><td class="num"><?= rtMil($g['fixo']) ?></td><td class="num <?= $g['resultado'] < 0 ? 'neg' : '' ?>"><b><?= rtMil($g['resultado']) ?></b></td><td class="num <?= rtCorMargem($g['margem'], $p['alvo']) ?>"><b><?= rtPct($g['margem']) ?></b></td><td class="num muted"><?= $g['incompletos'] ? $g['incompletos'] . ' · ' . rtMil($g['receita_incompleta']) : '—' ?></td></tr>
            <?php endforeach; ?>
            </tbody>
          </table></div>
        </div>
        <?php endforeach; ?>

        <div class="lista" id="l-conc">
          <div class="lista-nota">O Yzidro não liga o pedido à NF-e: o par é achado por cliente + valor sem IPI em até <?= RT_CONCILIA_DIAS ?> dias. Pedido sem NF-e pode ter sido faturado por outro CNPJ do grupo, com valor diferente, ou ainda não faturado.</div>
          <?php $semNfe = array_filter($r['pedidos'], static fn ($x) => !$x['devolucao'] && $x['nfe'] === null); ?>
          <?php if (!$semNfe && !$F['nfe_sem_pedido']): ?><div class="vazio">Todos os pedidos têm NF-e e todas as NF-e têm pedido.</div><?php else: ?>
          <div class="table-wrap"><table>
            <thead><tr><th>Divergência</th><th>Data</th><th>Documento</th><th>Cliente</th><th class="num">Valor sem IPI</th></tr></thead>
            <tbody>
            <?php foreach ($semNfe as $x): ?>
              <tr><td><span class="pill p-aviso">Pedido sem NF-e</span></td><td><?= rtData($x['data']) ?></td><td>Pedido <?= $x['pedido'] ?></td><td><?= rtEsc($x['cliente']) ?></td><td class="num"><?= rtMoney($x['receita']) ?></td></tr>
            <?php endforeach; ?>
            <?php foreach ($F['nfe_sem_pedido'] as $n): ?>
              <tr><td><span class="pill p-aviso">NF-e sem pedido</span></td><td><?= rtData($n['data']) ?></td><td>NF-e <?= rtEsc($n['numero']) ?></td><td><?= rtEsc($n['cliente']) ?></td><td class="num"><?= rtMoney($n['sem_ipi']) ?></td></tr>
            <?php endforeach; ?>
            </tbody>
          </table></div>
          <?php endif; ?>
        </div>
      </section>
      <?php endif; ?>
      <?php endif; ?>
    </div>
  </div>
</div>
<script>
(function () {
  document.querySelectorAll('.aba').forEach(function (a) {
    a.addEventListener('click', function () {
      document.querySelectorAll('.aba').forEach(function (x) { x.classList.toggle('ativa', x === a); });
      document.querySelectorAll('.lista').forEach(function (l) { l.classList.toggle('ativa', l.id === 'l-' + a.getAttribute('data-lista')); });
    });
  });
  var busca = document.getElementById('busca'), so = document.getElementById('soAviso');
  function filtrar() {
    var t = (busca.value || '').toLowerCase().trim(), s = so.checked;
    document.querySelectorAll('#tblPed tbody tr').forEach(function (tr) {
      tr.hidden = (t && tr.getAttribute('data-busca').indexOf(t) < 0) || (s && tr.getAttribute('data-aviso') !== '1');
    });
  }
  if (busca) { busca.addEventListener('input', filtrar); so.addEventListener('change', filtrar); }
})();
</script>
</body>
</html>
