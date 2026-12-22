<?php
declare(strict_types=1);
require_once $_SERVER['DOCUMENT_ROOT'] . '/config/config.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/modules/login/auth.php';

// ══════════════════════════════════════════════════════════════════════════════
//  DOMBAG — Precificação 2027 e 2026: a calculadora (aberta dentro de
//  /financeiro/precificacao ou, com ?ano=2026, de /financeiro/precificacao-2026)
//  Trazida do site "Precificação 2027 – Sacaria e Big Bag" (Alessa, dez/2026).
//  O cálculo é o mesmo (public/js/precificacao/motor.js); os dados do Yzidro, o
//  orçamento salvo e a leitura da ficha passam por precificacao_api.php.
// ══════════════════════════════════════════════════════════════════════════════

$st = dbPDO()->prepare('SELECT USU_ADMIN FROM USUARIOS WHERE USU_CODIGO = :c');
$st->execute([':c' => usuCodigo()]);
if (empty($st->fetchColumn())) {
    http_response_code(403);
    include $_SERVER['DOCUMENT_ROOT'] . '/shared/403.php';
    exit;
}
require_once $_SERVER['DOCUMENT_ROOT'] . '/shared/precificacao.php';

$pzAno = ($_GET['ano'] ?? '') === '2026' ? '2026' : '2027';
if (empty($_SESSION['pz_csrf'])) $_SESSION['pz_csrf'] = bin2hex(random_bytes(32));
$pzCfg = [
    'api'   => '/financeiro/precificacao/api',
    'token' => $_SESSION['pz_csrf'],
    'uid'   => usuCodigo(),
    'ia'    => pzIaProvedor() !== '',
    'ano'   => $pzAno,
];
$pzV = static fn (string $arq): string => $arq . '?v=' . (@filemtime($_SERVER['DOCUMENT_ROOT'] . $arq) ?: 1);
header('X-Frame-Options: SAMEORIGIN');
?>
<!DOCTYPE html>
<html lang="pt-BR" data-theme="<?= dombagTema() === 'claro' ? 'light' : 'dark' ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Precificação <?= $pzAno ?> – Sacaria e Big Bag | DOMBAG</title>
<style>
@font-face { font-family:'Encode Sans'; src:url('/public/fonts/EncodeSans-Regular.ttf') format('truetype'); font-weight:400; font-display:swap; }
@font-face { font-family:'Encode Sans'; src:url('/public/fonts/EncodeSans-Medium.ttf') format('truetype'); font-weight:500; font-display:swap; }
@font-face { font-family:'Encode Sans'; src:url('/public/fonts/EncodeSans-SemiBold.ttf') format('truetype'); font-weight:600; font-display:swap; }
@font-face { font-family:'Encode Sans'; src:url('/public/fonts/EncodeSans-Bold.ttf') format('truetype'); font-weight:700 900; font-display:swap; }
</style>
<link rel="stylesheet" href="<?= htmlspecialchars($pzV('/public/css/precificacao.css')) ?>">
<script>new MutationObserver(()=>{for(const c of document.querySelectorAll('.stack td:not([data-l])')){let i=0,p=c;while(p=p.previousElementSibling)i+=p.colSpan;c.dataset.l=c.closest('table').rows[0].cells[i]?.textContent||''}}).observe(document,{childList:true,subtree:true})</script>
<script>window.PZ_CFG = <?= json_encode($pzCfg, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) ?>;
// O tema acompanha o botão "Modo claro" do sistema (a página de fora avisa)
addEventListener('message', function (e) { if (e.origin === location.origin && e.data && e.data.pzTema) document.documentElement.dataset.theme = e.data.pzTema; });</script>
</head>
<body>
<header><div class="wrap top">
  <div class="hero" id="hero"></div>
</div></header>
<nav><div class="wrap"><a href="#calculadora" data-t="calculadora">Calculadora</a><a href="#ficha" data-t="ficha">Ficha técnica</a><a href="#nf" data-t="nf">Compra 2026 × 2027</a><a href="#mo" data-t="mo">Mão de obra</a><a href="#estoque" data-t="estoque">Estoque</a><a href="#parametros" data-t="parametros">Parâmetros</a><a href="#metodologia" data-t="metodologia">Metodologia e validação</a></div></nav>
<main class="wrap">

<section id="v-calculadora">
<div class="grid calc">
<div>
  <div class="card">
    <h2><span class="num">1</span>Produto</h2>
    <div class="f">
      <p class="hint w" data-ano="2026">Preço de 2026, como a planilha de 2026: ICMS e PIS/Cofins dentro do preço (21,25% na venda Normal; 12% ou 5% na SUFRAMA), custo do material × 0,7875 e mão de obra da tabela 2026.</p>
      <div class="w"><label>Tipo</label><div class="seg" data-seg="tipo"><button data-v="sacaria">Sacaria</button><button data-v="bigbag">Big Bag</button></div></div>
      <div><label for="qtd">Quantidade do pedido</label><input id="qtd" data-k="qtd" type="number" min="1" step="1"></div>
      <div class="w"><label for="pNome">Nome do produto</label>
      <textarea id="pNome" rows="2" autocomplete="off" spellcheck="false" placeholder="Ex.: Big bag CDB6 90x90x150 laminado 190g, 4 alças azuis de 1 m 1,5 t, liner, impressão 1 cor azul"></textarea>
      <p class="hint">Os campos abaixo se preenchem pelo nome e continuam editáveis. Esse nome vai no texto para o cliente.</p></div>
    </div>
    <div id="fSac" class="f" style="margin-top:10px">
      <div><label for="sL">Largura (cm)</label><input id="sL" data-k="sac.largura" type="number" step="1"></div>
      <div><label for="sC">Comprimento (cm)</label><input id="sC" data-k="sac.comprimento" type="number" step="1"></div>
      <div><label for="sGr">Gramatura (g/m²)</label><input id="sGr" data-k="sac.gramatura" type="number" step="1"></div>
      <div><label for="sTec">Tecido</label><select id="sTec" data-k="sac.tecido"></select></div>
      <div><label class="ck"><input type="checkbox" data-k="sac.valvulada">Valvulada</label></div>
      <div data-if="sac.valvulada"><label for="sVa">Válvula (cm somados ao corte)</label><select id="sVa" data-k="sac.valvula" data-num><option>13</option><option>14</option><option>15</option><option>16</option><option>17</option></select></div>
      <div><label class="ck"><input type="checkbox" data-k="sac.liner">Com liner</label></div>
      <div data-if="sac.liner"><label for="sMi">Gramatura do liner (micra, mm)</label><input id="sMi" data-k="sac.micra" type="number" step="0.001" list="micras"></div>
      <div data-if="sac.liner"><label for="sPL">Preço do liner 2026 (R$/kg)</label><input id="sPL" data-k="sac.precoLiner" type="number" step="0.01"></div>
      <p class="hint w" data-if="sac.liner">O preço 2027 do liner (com ICMS ou líquido) vai na tabela "Compra e custo", ao lado do resultado.</p>
      <div><label for="sCo">Nº de cores (impressão)</label><input id="sCo" data-k="sac.cores" type="number" min="0" step="1"></div>
      <div><label for="sOu">Outros insumos 2026 (R$/un)</label><input id="sOu" data-k="sac.outros" type="number" step="0.001"></div>
      <details class="w esp" id="espSac"><summary>Especificação técnica <span class="hint">(opcional)</span></summary>
        <div class="f">
          <div><label for="eSCap">Capacidade (kg)</label><input id="eSCap" data-k="sac.capKg" type="number" step="1" min="0" placeholder="não informado"></div>
          <div><label for="eSFa">Faces impressas</label><input id="eSFa" data-k="sac.impFaces" data-est="faces" type="number" step="1" min="0" max="2"></div>
          <div class="w"><label for="eSFu">Fundo</label><input id="eSFu" data-k="sac.costuraFundo" data-est="fundo" type="text"></div>
          <div class="w"><label for="eSObs">Observações técnicas (uma por linha)</label><textarea id="eSObs" data-k="sac.obsTec" rows="2"></textarea></div>
        </div>
      </details>
      <div class="w"><label class="ck"><input type="checkbox" data-k="sac.costura20">Alça/cordão costurado pelas costureiras (2.0 Mercado Livre)</label></div>
      <div><label for="sMo">Mão de obra (R$/un) – em branco = automática</label><input id="sMo" data-k="sac.moManual" type="number" step="0.001" placeholder="automática"></div>
    </div>
    <div id="fBag" class="f" style="margin-top:10px">
      <div class="w ficha noprint">
        <label for="fichaArq">Ficha técnica do cliente (PDF ou foto) – preenche o bag sozinho</label>
        <input id="fichaArq" type="file" accept="application/pdf,image/png,image/jpeg,image/webp">
        <div id="fichaSt" class="hint" aria-live="polite"></div>
      </div>
      <div class="w"><label for="bTec">Tecido do corpo</label><select id="bTec" data-k="bag.tecido"></select></div>
      <div><label for="bCor">Cor do tecido</label><input id="bCor" data-k="bag.cor" type="text" list="cores" placeholder="Branco"></div>
      <div><label for="bL">Largura (m)</label><input id="bL" data-k="bag.largura" type="number" step="0.01"></div>
      <div><label for="bC">Comprimento (m)</label><input id="bC" data-k="bag.comprimento" type="number" step="0.01"></div>
      <div><label for="bA">Altura (m)</label><input id="bA" data-k="bag.altura" type="number" step="0.01"></div>
      <div><label for="bG">Gramatura do corpo (g/m²)</label><input id="bG" data-k="bag.gramatura" type="number" step="1"></div>
      <div><label for="bTF">Tecido do fundo</label><select id="bTF" data-k="bag.tecidoFundo" data-tecbag><option value="">Igual ao corpo</option></select></div>
      <div><label for="bGF">Gramatura do fundo (g/m²)</label><input id="bGF" data-k="bag.gramFundo" type="number" step="1" placeholder="igual ao corpo"></div>
      <div data-if="bag.tampa"><label for="bTT">Tecido da tampa</label><select id="bTT" data-k="bag.tecidoTampa" data-tecbag><option value="">Igual ao corpo</option></select></div>
      <div data-if="bag.tampa"><label for="bGT">Gramatura da tampa (g/m²)</label><input id="bGT" data-k="bag.gramTampa" type="number" step="1" placeholder="igual ao corpo"></div>
      <div><label for="bVs">Válvula superior</label><select id="bVs" data-k="bag.valvSup"><option value="">Sem</option><option>Normal</option><option>HB</option></select></div>
      <div><label for="bVi">Válvula inferior + flap</label><select id="bVi" data-k="bag.valvInf"><option value="">Sem</option><option>Normal</option><option>HB</option></select></div>
      <div><label for="bSa">Saia</label><select id="bSa" data-k="bag.saia"><option value="">Sem</option><option>Normal</option><option>HB</option></select></div>
      <div><label class="ck"><input type="checkbox" data-k="bag.tampa">Tampa</label></div>
      <div><label for="bAl">Alça</label><select id="bAl" data-k="bag.alca"></select></div>
      <div><label for="bCA">Cor da alça</label><input id="bCA" data-k="bag.corAlca" type="text" list="cores" placeholder="Branco"></div>
      <div><label for="bNA">Nº de alças</label><input id="bNA" data-k="bag.nAlcas" type="number" min="1" step="1" placeholder="4"></div>
      <div><label for="bMA">Metros de alça por bag</label><input id="bMA" data-k="bag.metrosAlca" type="number" step="0.1"></div>
      <div><label for="bCa">Cadarço (m)</label><input id="bCa" data-k="bag.cadarco" type="number" step="0.5"></div>
      <div><label class="ck"><input type="checkbox" data-k="bag.travado">Travado (corpo plano + trava)</label></div>
      <div><label class="ck"><input type="checkbox" data-k="bag.liner">Com liner</label></div>
      <div data-if="bag.liner"><label for="bMi">Gramatura do liner (micra, mm)</label><input id="bMi" data-k="bag.micra" type="number" step="0.001" list="micras"></div>
      <div data-if="bag.liner"><label for="bPL">Preço do liner 2026 (R$/kg)</label><input id="bPL" data-k="bag.precoLiner" type="number" step="0.01"></div>
      <p class="hint w" data-if="bag.liner">O preço 2027 do liner (com ICMS ou líquido) vai na tabela "Compra e custo", ao lado do resultado.</p>
      <details class="w esp" id="espBag"><summary>Especificação técnica <span class="hint">(opcional: o que ficar em branco sai estimado na ficha)</span></summary>
        <div class="f">
          <div><label for="eCap">Capacidade nominal (kg)</label><input id="eCap" data-k="bag.capKg" data-est="capKg" type="number" step="50" min="0"></div>
          <div><label for="eFat">Fator de segurança</label><select id="eFat" data-k="bag.fator"><option value="">5:1 (padrão)</option><option>5:1</option><option>6:1</option><option>8:1</option></select></div>
          <div><label for="eEmp">Empilhamento (bags)</label><input id="eEmp" data-k="bag.empilha" type="number" step="1" min="0" placeholder="não informado"></div>
          <div data-if="bag.valvSup"><label for="eVsD">Válvula superior: Ø × altura (cm)</label><div class="par"><input id="eVsD" data-k="bag.vsDiam" data-est="vsDiam" type="number" step="1" min="0" aria-label="Diâmetro da válvula superior"><input data-k="bag.vsAlt" data-est="vsAlt" type="number" step="1" min="0" aria-label="Altura da válvula superior"></div></div>
          <div data-if="bag.valvInf"><label for="eViD">Válvula inferior: Ø × altura (cm)</label><div class="par"><input id="eViD" data-k="bag.viDiam" data-est="viDiam" type="number" step="1" min="0" aria-label="Diâmetro da válvula inferior"><input data-k="bag.viAlt" data-est="viAlt" type="number" step="1" min="0" aria-label="Altura da válvula inferior"></div></div>
          <div data-if="bag.saia"><label for="eSaia">Altura da saia (cm)</label><input id="eSaia" data-k="bag.saiaAlt" data-est="saiaAlt" type="number" step="1" min="0"></div>
          <div><label for="eAL">Alça: altura livre do laço (cm)</label><input id="eAL" data-k="bag.alcaLivre" data-est="alcaLivre" type="number" step="1" min="0"></div>
          <div><label for="eAW">Alça: largura da fita (cm)</label><input id="eAW" data-k="bag.alcaLarg" data-est="alcaLarg" type="number" step="0.5" min="0"></div>
          <div><label for="eAF">Alça: costura no corpo (cm)</label><input id="eAF" data-k="bag.alcaFix" data-est="alcaFix" type="number" step="1" min="0"></div>
          <div><label for="eFa">Faces impressas</label><input id="eFa" data-k="bag.impFaces" data-est="faces" type="number" step="1" min="0" max="4"></div>
          <div><label class="ck"><input type="checkbox" data-k="bag.alcaReforco">Alças com reforço</label></div>
          <div><label class="ck"><input type="checkbox" data-k="bag.passador">Passador de lacre</label></div>
          <div><label class="ck"><input type="checkbox" data-k="bag.portaDoc">Porta-documento</label></div>
          <div><label class="ck"><input type="checkbox" data-k="bag.uv">Aditivo anti-UV</label></div>
          <div class="w"><label for="eObs">Observações técnicas (uma por linha)</label><textarea id="eObs" data-k="bag.obsTec" rows="2" placeholder="ex.: laudo de ensaio de queda; fardos de 25 bags"></textarea></div>
          <p class="hint w">Esses campos vão para o desenho e para a aba Ficha técnica; não mudam o custo. Exigência com custo (UV, reforço, porta-documento) entra em "Outros insumos".</p>
        </div>
      </details>
      <div class="w"><label for="bImp">Impressão (descrição para o orçamento)</label><input id="bImp" data-k="bag.impressao" type="text" placeholder="ex.: 1 cor, frente e verso"></div>
      <div><label for="bOu">Outros insumos 2026 (R$/bag)</label><input id="bOu" data-k="bag.outros" type="number" step="0.01"></div>
      <div><label for="bMo">Mão de obra (R$/bag) – em branco = automática</label><input id="bMo" data-k="bag.mo" type="number" step="0.01" placeholder="automática"></div>
    </div>
  </div>

  <div class="card">
    <h2><span class="num">2</span>Compra</h2>
    <div class="f">
      <div><label for="ufF">UF do fornecedor</label><select id="ufF" data-k="ufFornecedor"></select></div>
      <div><label for="icC">Alíquota ICMS da compra (%)</label><input id="icC" data-k="icmsCompra" data-pct type="number" step="0.01"></div>
      <div><label for="rbC">% da base do ICMS (redução)</label><input id="rbC" data-k="redBaseCompra" data-pct type="number" step="0.01"></div>
      <p class="hint w" id="icEf"></p>
      <div class="w"><label>CBS/IBS na base do ICMS do fornecedor?</label><div class="seg" data-seg="cbsBaseCompra"><button data-v="S">Sim</button><button data-v="N">Não</button></div><p class="hint" id="ufFnote"></p></div>
    </div>
  </div>

  <div class="card">
    <h2><span class="num">3</span>Venda</h2>
    <div class="f">
      <div class="w"><label>Tipo de venda (SUFRAMA: produto com isenção e cliente habilitado; CBS e IBS zero)</label><div class="seg" data-seg="tipoVenda"><button data-v="normal">Normal</button><button data-v="suframa5">SUFRAMA 5%</button><button data-v="suframa12">SUFRAMA 12%</button></div></div>
      <div><label for="ufD">UF de destino</label><select id="ufD" data-k="ufDestino"></select></div>
      <div><label for="icV">ICMS da venda (%)</label><input id="icV" data-k="icmsVenda" data-pct type="number" step="0.01"></div>
      <div class="w" data-ano="2027"><label>CBS/IBS na base do ICMS da venda?</label><div class="seg" data-seg="cbsBaseVenda"><button data-v="S">Sim (Sefaz-SP)</button><button data-v="N">Não (liminar / tese contrária)</button></div></div>
      <div class="w"><label>IPI</label><div class="seg" data-seg="ipiModo"><button data-v="sem">Sem IPI</button><button data-v="fora">IPI fora da base do ICMS</button><button data-v="base">IPI na base do ICMS</button></div></div>
      <div data-if-ipi><label for="ipA">Alíquota de IPI (%)</label><input id="ipA" data-k="ipiAliq" data-pct type="number" step="0.01"></div>
      <div><label for="com">Comissão (% da NF)</label><input id="com" data-k="comissao" data-pct type="number" step="0.1"></div>
      <div><label for="fre">Frete (% da NF)</label><input id="fre" data-k="frete" data-pct type="number" step="0.1"></div>
    </div>
    <p class="hint" data-ano="2026">Comissão e frete incidem sobre o preço com ICMS e PIS/Cofins (sem IPI), como na planilha de 2026.</p>
    <p class="hint" data-ano="2027">Comissão e frete incidem sobre o preço 2027 com ICMS (valor do produto na NF): o ICMS é o único tributo que continua por dentro; CBS/IBS e IPI ficam fora.</p>
  </div>

  <div class="card">
    <h2><span class="num">4</span>Margem</h2>
    <div class="f">
      <div class="w"><label for="mF">Margem desejada (% do preço final ao cliente, sem IPI)</label><input id="mF" data-k="margemFinal" data-pct type="number" step="0.1"></div>
      <p class="hint w">De cada R$ 100 que o cliente paga na nota (sem IPI), quanto fica de lucro depois de impostos, compras, mão de obra, comissão e frete.</p>
      <div><label for="pCl">O cliente já tem um preço? (R$/un)</label><input id="pCl" data-k="precoCliente" type="number" step="0.0001" placeholder="opcional"></div>
      <div><label for="fCl">Esse preço é</label><select id="fCl" data-k="fmtCliente"><option value="total">Total da nota (com CBS/IBS, sem IPI)</option><option value="icms">Com ICMS (CBS/IBS por fora)</option><option value="liq">Sem impostos</option></select></div>
    </div>
  </div>
</div>

<aside class="dz-col"><div class="card dz-card" id="dzCard"><h2>Desenho do produto</h2>
  <div class="dz-modo noprint"><div class="seg" role="group" aria-label="Tipo de desenho"><button type="button" data-dz="tec">Técnico</button><button type="button" data-dz="ilu">Ilustração</button></div><a href="#ficha" class="dz-ficha">Ficha técnica completa →</a></div>
  <div class="dz" id="dz"></div><ul class="dz-itens" id="dzItens"></ul>
  <p class="hint" id="dzNota"></p></div></aside>
<div id="out"></div>
<div class="dz-pip" id="dzPip" hidden aria-hidden="true"></div><datalist id="cores"><option>Branco</option><option>Bege</option><option>Carijó</option><option>Transparente</option><option>Preto</option><option>Azul</option><option>Verde</option></datalist>
<datalist id="micras"><option value="0.006"><option value="0.007"><option value="0.008"><option value="0.009"><option value="0.010"><option value="0.012"><option value="0.015"><option value="0.017"><option value="0.020"></datalist>
</div>
</section>

<section id="v-ficha" hidden>
  <div class="ficha-acoes noprint"><button type="button" class="btn" id="fichaImprimir">Imprimir ou salvar em PDF</button><span class="hint">Os valores com * foram estimados: preencha a "Especificação técnica" no cartão Produto para trocar pelo valor do cliente.</span></div>
  <div id="fichaout"></div>
</section>
<section id="v-nf" hidden><div id="nfout"></div></section>

<section id="v-mo" hidden><div id="moout"></div></section>

<section id="v-estoque" hidden><div id="estout"></div></section>

<section id="v-parametros" hidden>
  <div id="par"></div>
</section>

<section id="v-metodologia" hidden class="doc">
<div class="card hl">
<h2 style="margin-top:0">Conclusão e decisões em vigor</h2>
<ul>
<li><b>Critério de margem: conservador (padrão).</b> O preço 2027 é o maior entre quatro critérios: mesma % sobre a receita líquida, mesmo lucro em R$, mesma % sobre o valor do produto na NF e mesma % sobre o preço total da NF (com CBS/IBS). Assim não se perde margem nem em R$ nem em %. Na venda Normal quem costuma mandar é a % sobre o preço total, porque a CBS passa a somar no total da nota.</li>
<li><b>Premissas conservadoras em todo o modelo:</b> CBS/IBS na base do ICMS na venda e na compra = Sim; sem crédito do ICMS sobre a parcela da CBS na compra; preço de compra 2027 pré-lançado pelo maior entre "mesmo custo líquido" e "fornecedor repassa o ICMS a mais" (R$ 15,00 → R$ 13,78); comissão e frete sobre o preço com ICMS.</li>
<li><b>SUFRAMA 5% e 12%:</b> mantidos para sacaria e big bag com isenção (cliente habilitado na ZFM/ALC): ICMS 5% ou 12% e CBS/IBS zero em 2027.</li>
<li><b>Alíquotas 2027:</b> CBS 10,4% + IBS 0,05% (estadual) + 0,05% (municipal) = 10,5% por fora, sobre o valor sem ICMS e sem IPI. Referência de 10,5% fixada pelo Senado em 09/12/2026 (Resolução nº 61/2026), menos 0,1 ponto em 2027–2028 para compensar o IBS de teste.</li>
<li><b>CBS/IBS na base do ICMS:</b> hipótese padrão "Sim", conforme a Sefaz-SP (Respostas à Consulta 32.931/2025, 33.083/2026 e 40.123/2026) e a Sefa-PR (Consulta 48/2026). Não há lei complementar sobre o tema e há decisão judicial contrária válida só para a empresa autora: a chave Sim/Não existe na compra e na venda.</li>
<li><b>IPI em 2027:</b> alíquota zero, exceto produtos com industrialização incentivada na Zona Franca de Manaus (EC 132/2023, ADCT art. 126, III, "a"). A calculadora simula sem IPI, IPI fora e IPI na base do ICMS; confirmar se a NCM da sacaria/big bag consta da lista da Receita.</li>
<li><b>PIS/Cofins 2026:</b> calculado sem o ICMS na base, na compra e na venda: custo líquido = preço × 0,7986 e carga da venda Normal = 12% + 9,25% × 88% = 20,14%.</li>
<li><b>Comissão e frete 2027:</b> sobre o preço com ICMS (valor do produto na NF), único tributo que continua por dentro.</li>
<li><b>Compra 2027:</b> fornecedor fatura com ICMS dentro e CBS/IBS por fora. CBS/IBS da compra = crédito integral (não é custo). Por decisão da Dom Bag, o ICMS gerado pela CBS na base do fornecedor <b>não</b> é creditado (vira custo); chave em Parâmetros.</li>
</ul>
</div>

<p><b>Aba "Compra 2026 × 2027":</b> para cada item, o preço praticado em 2026 (ICMS e PIS/Cofins dentro) e o preço que será negociado para 2027 (com ICMS ou líquido). Mostra o custo líquido nos dois anos, o preço 2027 máximo que mantém o custo, o preço em que o fornecedor só repassa a reforma, a variação e a nota 2027 com a base de cada imposto. "Usar na calculadora" leva os preços para o produto aberto.</p>
<p><b>Aba "Mão de obra":</b> a mão de obra do produto é automática. Parte da folha de nov/2026 da Dom Bag LTDA (Simples Nacional) por setor, com 13º, férias, FGTS e multa (32,82%), dividida pelo volume médio de set–nov/2026 do Yzidro. Big bag: costura média por bag × fator de etapas do modelo (tampa, válvulas, saia, liner, travado) + 50% de corte, impressão e prensa + rateio dos indiretos (gestão, manutenção, qualidade, expedição e administrativo) sobre a mão de obra direta. Sacaria: 50% de corte e prensa + impressão (só impressa) + valvuladeira + liner + costureiras na 2.0 (custo da costureira ÷ 7.500 unidades/mês) + rateio dos indiretos, com mínimo de R$ 0,05. Digitar um valor no campo de mão de obra substitui o automático.</p>
<p><b>Regras jan–mar/2027 (decisão de 12/12/2026):</b> big bag pela meta de produtividade, com travado no máximo R$ 14 e os demais modelos reduzidos na mesma proporção (nenhum acima de R$ 14); sacaria impressa em pedidos de até 10 mil sacos paga o setup da impressão (3 h da equipe, mais indiretos, dividido pelo pedido); 2.0 Mercado Livre com mão de obra fixa de R$ 1,00 por saco. Valvulada: máquina automática, a etapa de válvula custa o mesmo que a de impressão; com liner mantém o custo manual mais alto (R$ 0,105 + liner).</p>
<p><b>Créditos × débitos:</b> a calculadora compara o ICMS e a CBS/IBS creditados na compra da matéria-prima com o débito da venda, por unidade e no pedido, e avisa quando o saldo fica credor (ex.: compra em SP a 12% efetivo e venda interestadual a 7%, ou venda SUFRAMA com CBS/IBS zero). Opcional: tratar o ICMS excedente como custo, recalculando o preço sem referência circular (ponto fixo).</p>
<p><b>Preço de compra pelo Yzidro:</b> cada material tem o código do Yzidro (sugerido pelas regras da composição; editável). O preço 2026 é o maior entre o custo do estoque na DON CASCO (valor ÷ saldo, que inclui ICMS e PIS/Cofins, como nas notas) e o preço da última nota de entrada (reposição); com saldo zero aparece "Estoque zerado no Yzidro" e vale a última compra (sem compra nos 6 meses, fica o preço digitado). Abaixo de cada material saem as últimas notas de entrada (6 meses) com o preço, o % de ICMS e de PIS/Cofins e o aviso quando a nota veio sem crédito.</p>
<p><b>Consumo real (apontamentos):</b> procure o produto acabado pelo nome; o app lê as 3 OPs mais recentes com produção apontada (6 meses), soma os itens consumidos com lote em cada apontamento desse produto e divide pela quantidade produzida, comparando com o consumo da simulação. Os materiais também podem ser procurados no estoque pelo nome (ex.: "LAMINADO 55").</p>
<h2>1. Modelo de venda (sem referência circular)</h2>
<p>L = valor sem impostos; i = ICMS; c = CBS + IBS; p = IPI; a = 1 se CBS/IBS entra na base do ICMS; b = 1 se IPI entra na base do ICMS.</p>
<div class="f2">CBS + IBS  = L × c                         (base = L)
ICMS       = i × L × (1 + a·c + b·p) ÷ (1 − i × (1 + b·p))
vProd      = L + ICMS                       (valor do produto na NF, ICMS por dentro)
IPI        = vProd × p                      (base = valor da operação, com ICMS, sem CBS/IBS)
Base ICMS  = vProd + a × (CBS + IBS) + b × IPI     → ICMS = Base ICMS × i
Total NF   = vProd + IPI + CBS + IBS = L × f
f          = (1 + i·a·c)(1 + p) ÷ (1 − i(1 + b·p)) + c
Prova      = Total − ICMS − CBS − IBS − IPI = L</div>
<p>Alíquota nominal incide sobre a base legal; alíquota efetiva = tributo ÷ total da NF; fator de acréscimo = tributo ÷ L. A memória de cálculo mostra os três.</p>

<h3>Conferência com o exemplo do trabalho anterior (L = 8,66; ICMS 12%; CBS 10,5%; IPI 9,75%)</h3>
<div class="scroll"><table><thead><tr><th>Cenário</th><th>CBS</th><th>ICMS</th><th>IPI</th><th>Total</th><th>Resultado no app</th></tr></thead><tbody>
<tr><td>IPI na base do ICMS</td><td>0,9093</td><td>1,4392</td><td>0,9847</td><td>11,9931</td><td class="ok">confere</td></tr>
<tr><td>IPI fora da base</td><td>0,9093</td><td>1,3049</td><td>0,9716</td><td>11,8458</td><td class="ok">confere</td></tr>
<tr><td>Sem IPI</td><td>0,9093</td><td>1,3049</td><td>0,0000</td><td>10,8742</td><td class="ok">confere</td></tr>
<tr><td>Calc Preço 2027 da planilha (L = 100, sem IPI)</td><td>10,50</td><td>15,07</td><td>0,00</td><td>125,57</td><td class="ok">confere</td></tr>
</tbody></table></div>

<h2>2. Preço a partir do custo e da margem</h2>
<p><b>Na calculadora (desde 13/12/2026):</b> só a margem desejada, em % do preço final ao cliente sem IPI: L = K ÷ (1 − cf·nf − m·(nf + c)). As fórmulas abaixo ficam como referência da comparação com 2026.</p>
<p>K = custo líquido das compras + mão de obra (R$/un); cf = comissão + frete (sobre vProd); nf = vProd ÷ L = (1 + i·a·c) ÷ (1 − i(1 + b·p)).</p>
<div class="f2">Margem m sobre o preço total     :  L = K ÷ (1 − cf·nf − m·(nf + c))
Conservador                      :  L = maior dos quatro critérios
Margem m sobre a receita líquida :  L = K ÷ (1 − m − cf·nf)
Margem m sobre o vProd (planilha) :  L = K ÷ (1 − (m + cf)·nf)
Mesmo lucro em R$ (Lucro26)      :  L = (K + Lucro26) ÷ (1 − cf·nf)
2026 (referência)                :  V26 = K26 ÷ (1 − impostos26 − cf − m26);  margem líquida 2026 = m26 ÷ (1 − impostos26)</div>
<p>Se o preço 2026 praticado for informado, o app calcula o lucro real de 2026: V26 × (1 − impostos26 − cf) − K26.</p>

<h2>3. Compras</h2>
<div class="f2">Preço 2027 "com ICMS" = P;  v (base CBS) = P × (1 − i) ÷ (1 + i·a·c);  ICMS destacado = P − v
Crédito de ICMS:  só i × P  (padrão "N")   ou   P − v  ("S")
Custo líquido 2027 = P × (1 − i)            ("N")   ou   v ("S");   CBS/IBS da compra = crédito integral
Custo líquido 2026 = P26 × (1 − i − 9,25% × (1 − i)) = P26 × 0,7986 com ICMS 12%  (PIS/Cofins sem ICMS na base)</div>
<p><b>Preço 2027 digitado:</b> pode ser "com ICMS" (P) ou "líquido" (v, sem ICMS e sem CBS/IBS); o app converte P = v × (1 + i·a·c) ÷ (1 − i) e calcula o custo pelas regras acima.</p>
<p><b>Pré-lançamento do preço 2027</b> (até chegar o preço novo do fornecedor): por padrão o app supõe que o fornecedor mantém a receita líquida dele e repassa a CBS na base do ICMS: P27 = P26 × (1 − i − 9,25% × (1 − i)) × (1 + i·a·c) ÷ (1 − i). Assim a UF do fornecedor e a regra da CBS na base mudam o custo, como pedido. O padrão é conservador: usa o maior entre essa conta e "Dom Bag mantém o custo líquido" (R$ 15,00 → R$ 13,78 com ICMS 12%).</p>

<h2>4. Fundamentos tributários</h2>
<ul>
<li>LC 214/2025: CBS/IBS por fora, não integram a própria base nem incluem ICMS, ISS, IPI e PIS/Cofins na base (art. 12); alíquotas de teste do IBS e redução da CBS em 2027–2028 (arts. 343 a 347); ZFM/ALC com CBS e IBS reduzidos a zero na venda de produto nacional a contribuinte habilitado (arts. 444 e 461).</li>
<li>LC 87/1996, art. 13, §1º, I (ICMS por dentro) e §2º (IPI fora da base do ICMS quando a operação é entre contribuintes, com produto destinado à industrialização ou comercialização; caso contrário, IPI na base). Sacaria/big bag usados pelo cliente na própria logística tendem a ser uso e consumo → IPI na base, se houver IPI.</li>
<li>Resolução do Senado 22/1989: 12% para Sul/Sudeste (exceto ES), 7% para N, NE, CO e ES a partir de SP; Resolução 13/2012: 4% para importados ou conteúdo importado acima de 40%.</li>
<li>Sefaz-SP: Respostas à Consulta 32.931/2025, 33.083/2026 e 40.123/2026 (CBS/IBS na base do ICMS a partir de 2027, fora em 2026). Sefa-PR: Consulta 48/2026, no mesmo sentido.</li>
<li>EC 132/2023, ADCT art. 126, III, "a": IPI zero a partir de 2027, salvo produtos com industrialização incentivada na ZFM (lista preliminar da Receita em consulta pública até 09/12/2026).</li>
<li>Lei 14.592/2023: crédito de PIS/Cofins sem o ICMS destacado na base, o que muda o fator de 2026 (ver achado 3).</li>
</ul>
<p class="hint">Fontes: <a href="https://www12.senado.leg.br/noticias/materias/2026/12/09/senado-fixa-em-10-5-a-aliquota-de-referencia-da-cbs-novo-tributo-para-2027">Agência Senado – CBS 10,5% para 2027</a> · <a href="https://www.contabeis.com.br/noticias/75029/sefaz-sp-confirma-ibs-e-cbs-no-calculo-do-icms-a-partir-de-2027/">Contábeis – Sefaz-SP</a> · <a href="https://www.jettax.com.br/blog/ibs-e-cbs-na-base-do-icms-em-2027-o-que-muda-do-cadastro-ao-preco/">Jettax – SP, PR e decisão judicial</a> · <a href="https://www.gov.br/receitafederal/pt-br/assuntos/noticias/2026/dezembro/receita-federal-abre-consulta-publica-sobre-produtos-da-zona-franca-de-manaus-e-aliquotas-do-ipi-a-partir-de-2027">Receita Federal – IPI 2027 e ZFM</a>. Não substitui a validação da contabilidade.</p>

<h2>5. Validação da planilha "Calculo Preco Sacaria e Bag 2027 CBS IBS"</h2>
<h3>Está correto</h3>
<ul>
<li>Fórmulas 2027 de venda (Sacaria 2027 e Big Bag 2027, colunas do fator da nota, ICMS, IPI, CBS/IBS e prova) são algebricamente iguais ao modelo acima, sem referência circular; a prova fecha em zero.</li>
<li>Calc Preço 2027 e Calc Inverso 2027 conferem (R$ 100 → R$ 125,57; R$ 1.000 → R$ 796,38).</li>
<li>Fator de custo 2027 (Parâmetros C54) e conversor (linhas 59–68) estão coerentes com a regra "não credita o ICMS sobre a CBS".</li>
<li>A planilha já simula os três casos de IPI por linha: "Tem IPI?" = N (sem IPI), S + "Consumidor final?" = N (fora da base) e S + S (na base).</li>
</ul>
<h3>Corrigido na revisão de 12/12/2026 (arquivo "…_rev.xlsx")</h3>
<ul><li>Achado 2: Sacaria 2026 usa o fator de custo dos Parâmetros (C55).</li><li>Achado 3: as 3 linhas de Sacaria passaram a venda Normal (Parâmetros C15).</li><li>Achado 3 do PIS/Cofins: novo parâmetro C18 (9,25% sem ICMS na base); C55 = 0,7986 e C15 = 20,14%, usados em todas as abas 2026 no lugar de 0,7875 e 21,25%.</li><li>Achado 1: novas opções "Conservador (maior entre os critérios)" — padrão — e "Margem líquida 2026" em Parâmetros C13.</li><li>Pré-lançamento das compras 2027 pelo maior custo (Parâmetros C56); opção SUFRAMA 5%/12% mantida e documentada.</li></ul>
<h3>Achados originais</h3>
<ol>
<li><b>Critério de margem.</b> O padrão em Parâmetros (C13) é "Lucro em R$ de 2026"; a opção "Margem final/bruta 2026" mantém a % sobre o valor da nota (vProd), que em 2027 não tem mais PIS/Cofins dentro. Para preservar a % de 2026 com o mesmo denominador, use margem sobre a receita líquida (critério recomendado no app).</li>
<li><b>Sacaria 2026 com custo de compra diferente.</b> "Custo da compra" usa P × 0,8 (linhas 2 e 4) e P × 0,87 (linha 3), em vez de × 0,7875. O custo 2026 da sacaria fica alto (0,8) ou muito alto (0,87) e o lucro 2026 que a aba 2027 tenta preservar fica distorcido.</li>
<li><b>Fator 0,7875 em 2026.</b> Supõe crédito de PIS/Cofins de 9,25% sobre o preço com ICMS. Pela Lei 14.592/2023 o crédito exclui o ICMS: com 12%, o fator seria 0,7986. Na venda, se o PIS/Cofins de 2026 é pago sem ICMS na base (como na Planilha1, linha 14), a carga de 2026 é 20,14%, não 21,25%. Confirmar com a contabilidade; o app tem as duas opções.</li>
<li><b>Sacaria classificada como SUFRAMA 5%.</b> As três linhas da Sacaria têm impostos de 5%; a aba 2027 deduz "SUFRAMA 5%" e zera a CBS/IBS. Se forem vendas normais (ex.: Mercado Livre), o preço 2027 sai sem CBS e sem a regra da UF.</li>
<li><b>Comissão e frete de 2026 sobre preço aproximado.</b> Na Sacaria (coluna U) e no Big Bag (coluna AT, via "Não usar") comissão e frete são calculados sobre um preço estimado só com o tecido, não sobre o preço de venda. Por isso a margem final (AJ/BF) não bate com a margem bruta digitada (ex.: CDB1 13,2% × 12%; sacaria 17,9% × 18%).</li>
<li><b>Peso do big bag (coluna AD).</b> Soma "Preço Alça" (R$, coluna W) como se fosse peso; da linha 5 em diante soma o fundo duas vezes e, em algumas linhas travadas, o corpo duas vezes no lugar da saia. Afeta só o preço estimado do achado 5.</li>
<li><b>CBS na base do ICMS da venda por UF de destino.</b> O ICMS da venda interestadual é de SP (origem), então vale a regra paulista para toda venda. Hoje todas as UFs estão "S" e o resultado não muda, mas trocar uma UF para "N" daria resultado errado.</li>
<li><b>Valores fixos sem descrição.</b> Big bag soma +2,3 / +2,5 / +2,8 / +3 / +3,5 R$ de "outros" (menor com liner do que sem); válvulas e saia às vezes ao preço do tecido, às vezes ao da válvula; cadarço a 0,30 ou 0,15 R$/m. No app viraram campos editáveis.</li>
<li><b>Big Bag 2026, linha 2:</b> "Fator KG Venda" sem os impostos no divisor (as demais linhas incluem).</li>
<li><b>Regras do cadastro no ERP diferentes da planilha:</b> sacaria valvulada +19 cm no cadastro × +21 cm na planilha (no app: corte = comprimento + tamanho da válvula de 13 a 17 cm, ex.: 55×70 com válvula 16 → corte 86); gramatura do big bag +5 g no cadastro; mão de obra big bag 7 / 9 (liner) / 12 (travado). O app segue a planilha nas medidas e deixa a mão de obra editável.</li>
</ol>

<h2>6. Pendências</h2>
<ul>
<li>Margem real de 2026 por cliente/produto: informar o preço 2026 praticado no app para partir do lucro real.</li>
<li>Preços de compra 2027 dos fornecedores (com ICMS, CBS por fora) e UF de cada um.</li>
<li>NCM da sacaria e do big bag × lista de IPI mantido em 2027 (ZFM).</li>
<li>Finalidade das compras do cliente (uso e consumo × industrialização/comercialização): decide IPI na base e DIFAL, este a cargo do destinatário contribuinte.</li>
<li>Regra das demais UFs sobre CBS/IBS na base do ICMS (só SP e PR localizadas).</li>
<li>Não tratados: DIFAL/FCP, ICMS-ST, descontos, regimes especiais, crédito de CBS sobre frete e despesas, arredondamento fiscal (o app não arredonda etapas intermediárias).</li>
</ul>

</section>
</main>
<script type="module" src="<?= htmlspecialchars($pzV('/public/js/precificacao/pdf.worker.min.js')) ?>"></script>
<script type="module" src="<?= htmlspecialchars($pzV('/public/js/precificacao/pdf.min.js')) ?>"></script>
<script src="<?= htmlspecialchars($pzV('/public/js/precificacao/motor.js')) ?>"></script>
<script src="<?= htmlspecialchars($pzV('/public/js/precificacao/desenho.js')) ?>"></script>
<script src="<?= htmlspecialchars($pzV('/public/js/precificacao/ficha.js')) ?>"></script>
<script src="<?= htmlspecialchars($pzV('/public/js/precificacao/nome.js')) ?>"></script>
<script src="<?= htmlspecialchars($pzV('/public/js/precificacao/app.js')) ?>"></script>
</body>
</html>
