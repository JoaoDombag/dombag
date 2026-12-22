{
const $ = s => document.querySelector(s), $$ = s => [...document.querySelectorAll(s)];
const esc = s => String(s).replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
const nf4 = new Intl.NumberFormat('pt-BR',{minimumFractionDigits:4,maximumFractionDigits:4});
const nf2 = new Intl.NumberFormat('pt-BR',{minimumFractionDigits:2,maximumFractionDigits:2});
const R4 = x => isFinite(x) ? 'R$ ' + nf4.format(x) : '—';
const R2 = x => isFinite(x) ? 'R$ ' + nf2.format(x) : '—';
const N4 = x => isFinite(x) ? nf4.format(x) : '—';
const pc = (x, d = 2) => isFinite(x) ? (x * 100).toLocaleString('pt-BR',{minimumFractionDigits:d,maximumFractionDigits:d}) + '%' : '—';
const pcA = x => pc(x, x !== 0 && Math.abs(x) < 0.01 ? 2 : 2);
const ufNome = u => u === 'IMP' ? 'Importado (4%)' : u;

const SAC_PRESETS = [
  { nome: 'Sacaria 60×100 convencional branco 54 g', d: { tecido:'Convencional Branco', gramatura:54, largura:60, comprimento:100 }, p26:15, qtd:150000, com:.01, fre:.04, imp:.2014, m:.18 },
  { nome: 'Sacaria 55×75 convencional branco 58 g', d: { tecido:'Convencional Branco', gramatura:58, largura:55, comprimento:75 }, p26:13, qtd:150000, com:.01, fre:.03, imp:.2014, m:.20 },
  { nome: 'Sacaria 55×75 convencional branco 62 g', d: { tecido:'Convencional Branco', gramatura:62, largura:55, comprimento:75 }, p26:13.2, qtd:150000, com:.01, fre:.03, imp:.2014, m:.20 }
];
const B = (nome, tecido, L, C, A, g, o) => ({ nome, d: Object.assign({ tecido, largura:L, comprimento:C, altura:A, gramatura:g, valvSup:'', valvInf:'', saia:'', tampa:false, alca:'1.5', metrosAlca:4, cadarco:0, travado:false, liner:false, micra:.008, precoLiner:14, outros:2.8, mo:'' }, o.d), qtd:1000, com:.01, fre:o.fre ?? .03, imp:o.imp ?? .2014, m:o.m ?? .12 });
const BAG_PRESETS = [
  B('CDB1 – Gardelon 1×1×0,9','Gardelon',1,1,.9,195,{d:{alca:'1.25',outros:2.5}}),
  B('CDB2 – Convencional 1×1×1,6 com saia','Convencional',1,1,1.6,165,{d:{saia:'Normal',cadarco:2,outros:2.5},imp:.05,m:.20}),
  B('CDB3 – Convencional 0,9×0,9×2 válvula inferior','Convencional',.9,.9,2,165,{d:{valvInf:'Normal',cadarco:2},fre:.05}),
  B('CDB4 – Laminado 0,9×0,9×1,1 válvula inf. + saia','Laminado',.9,.9,1.1,195,{d:{valvInf:'Normal',saia:'Normal',alca:'1.25',cadarco:3.5},fre:.04}),
  B('CDB5 – Convencional 0,95×0,95×1 tampa + válvula sup.','Convencional',.95,.95,1,195,{d:{tampa:true,valvSup:'Normal',alca:'1.25',cadarco:1.5}}),
  B('CDB6 – Convencional 0,9×0,9×1,5 tampa + 2 válvulas','Convencional',.9,.9,1.5,165,{d:{tampa:true,valvSup:'Normal',valvInf:'Normal',cadarco:3.5},imp:.12}),
  B('Travado 1 – 0,9×0,9×1,2','Convencional',.9,.9,1.2,195,{d:{travado:true,alca:'1.25',outros:3.5}}),
  B('Travado 2 – 1,05×1,05×1,3 com saia','Convencional',1.05,1.05,1.3,165,{d:{travado:true,saia:'Normal',cadarco:1.5,outros:3.5}}),
  B('Travado 3 – conv. travado 1×1×2 válvula inf.','Convencional Travado',1,1,2,195,{d:{travado:true,valvInf:'Normal',cadarco:3.5,outros:3.5},fre:.05}),
  B('Travado 4 – conv. travado 1,05×1,05×1,1','Convencional Travado',1.05,1.05,1.1,195,{d:{travado:true,valvInf:'Normal',saia:'Normal',cadarco:3.5,outros:3.5},fre:.04}),
  B('Travado 5 – 1,05×1,05×1,3 tampa + válvula sup.','Convencional',1.05,1.05,1.3,165,{d:{travado:true,tampa:true,valvSup:'Normal',cadarco:2,outros:3.5}}),
  B('Travado 6 – conv. travado 1,05×1,05×1,2 tampa + 2 válvulas','Convencional Travado',1.05,1.05,1.2,195,{d:{travado:true,tampa:true,valvSup:'Normal',valvInf:'Normal',cadarco:3.5,outros:3.5}})
];

const YZN = {}, YZC = {};
const BASE = {}; // base de estoque pré-carregada (aba Estoque)
let dbDoc = null, dbPronto = false, ultimoSalvo = '', salvarT = null, salvoEm = null;
// Dados do Yzidro e o orçamento salvo vêm do sistema Dom Bag (precificacao_api.php)
const PZ = window.PZ_CFG || {};
// Cada tela tem o seu ano e o seu orçamento salvo: Precificação 2027 e Precificação 2026
const ANO = PZ.ano === '2026' ? '2026' : '2027', KS = ANO === '2026' ? 'dbp26.state.v1' : 'dbp27.state.v7', KT = ANO === '2026' ? 'dbp26.tela.v1' : 'dbp27.tela.v1';
async function pzApi(acao, params, corpo) {
  const u = PZ.api + '?' + new URLSearchParams(Object.assign({ acao }, ANO === '2026' ? { ano: '2026' } : {}, params || {}));
  const r = await fetch(u, corpo ? { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-PZ-Token': PZ.token }, body: JSON.stringify(corpo), credentials: 'same-origin' } : { credentials: 'same-origin', cache: 'no-store' });
  let j = null; try { j = await r.json(); } catch (e) { throw new Error(r.status === 200 ? 'resposta inválida do sistema (a sessão pode ter expirado: recarregue a página)' : 'o sistema respondeu ' + r.status); }
  if (!r.ok) throw new Error((j && j.erro) || ('o sistema respondeu ' + r.status));
  return j;
}
const LS = (k, v) => { k = k + '.u' + (PZ.uid || 0); try { if (v === undefined) return JSON.parse(localStorage.getItem(k)); localStorage.setItem(k, JSON.stringify(v)); } catch (e) { return null; } };
let P = Object.assign(defaultParams(), LS('dbp27.params.v4') || {});
if (!P.ufs || !P.ufs.SP) P.ufs = defaultParams().ufs;


function NF_DEFAULT() {
  return { uf: 'SP', itens: [
    { desc: 'Tecido tubular laminado (PP Global)', qtd: 1000, aliq: .18, base: .6667, p26: 15, p27: '', fmt: 'icms' },
    { desc: 'Tecido plano convencional', qtd: 1000, aliq: .18, base: .6667, p26: 15, p27: '', fmt: 'icms' } ] };
}
function baseState() {
  return { tipo:'bigbag', preset:2, qtd:1000, sac:{ tecido:'Convencional Branco', gramatura:54, largura:60, comprimento:100, valvulada:false, valvula:16, liner:false, micra:.008, precoLiner:22, cores:0, outros:0, processo:'Corte e Costura', moManual:'' },
    bag:{}, man:{ desc:'Capa pallet', p26:10, mo:0.5 },
    ufFornecedor:'SP', icmsCompra:.18, redBaseCompra:.6667, cbsBaseCompra:'S', nf: NF_DEFAULT(), tipoVenda:'normal', ufDestino:'SP', icmsVenda:.12, cbsBaseVenda:'S',
    ano:'2027', ipiModo:'sem', ipiAliq:.0975, comissao:.01, frete:.05, imp26:.2014, margem26:.12, preco26:'', criterio:'final', margemFinal:.12, margemManual:.15, over:{}, over26:{} };
}
let S = LS(KS) || baseState();
if (S.tipo === 'manual') S.tipo = 'bigbag';
if (!S.nf) S.nf = NF_DEFAULT();

function applyPreset(i) {
  S.preset = i; S.over = {}; S.over26 = {}; S.fmt27 = {}; S.preco26 = '';
  const pr = S.tipo === 'sacaria' ? SAC_PRESETS[i] : S.tipo === 'bigbag' ? BAG_PRESETS[i] : null;
  if (!pr) return;
  if (S.tipo === 'sacaria') { Object.assign(S.sac, { valvulada:false, valvula:16, liner:false, cores:0, outros:0, costura20:false, moManual:'' }, pr.d); S.over26['tecidoSac|' + pr.d.tecido] = pr.p26; }
  else S.bag = JSON.parse(JSON.stringify(pr.d));
  Object.assign(S, { qtd: pr.qtd, comissao: pr.com, frete: pr.fre, imp26: pr.imp, margem26: pr.m, margemFinal: pr.m, criterio: 'final', tipoVenda: pr.imp === .05 ? 'suframa5' : pr.imp === .12 ? 'suframa12' : 'normal' });
  if (S.tipoVenda !== 'normal') S.icmsVenda = pr.imp; else S.icmsVenda = P.ufs[S.ufDestino].icmsVenda;
}
if (!S.bag || !S.bag.tecido) { S.tipo = 'bigbag'; applyPreset(2); }
S.ano = ANO;

const get = (o, k) => k.split('.').reduce((a, b) => a?.[b], o);
const set = (o, k, v) => { const ks = k.split('.'); const l = ks.pop(); ks.reduce((a, b) => a[b], o)[l] = v; };

function fillSelects() {
  const opts = (arr, sel) => arr.map(v => `<option value="${esc(v)}"${v === sel ? ' selected' : ''}>${esc(v)}</option>`).join('');
  $('#sTec').innerHTML = opts(Object.keys(P.precos.tecidoSac));
  $('#bTec').innerHTML = opts(Object.keys(P.precos.tecidoBag));
  $$('[data-tecbag]').forEach(el => el.innerHTML = '<option value="">Igual ao corpo</option>' + opts(Object.keys(P.precos.tecidoBag)));
  $('#bAl').innerHTML = opts(Object.keys(P.precos.alca));
  const ufs = Object.keys(P.ufs);
  $('#ufF').innerHTML = ufs.map(u => `<option value="${u}">${ufNome(u)}</option>`).join('');
  $('#ufD').innerHTML = ufs.filter(u => u !== 'IMP').map(u => `<option value="${u}">${u}</option>`).join('');
}
function fillPresets() {
  const list = S.tipo === 'sacaria' ? SAC_PRESETS : S.tipo === 'bigbag' ? BAG_PRESETS : [];
  $('#presetBox').hidden = !list.length;
  $('#preset').innerHTML = list.map((p, i) => `<option value="${i}"${i === S.preset ? ' selected' : ''}>${esc(p.nome)}</option>`).join('');
}
function toDom() {
  $$('[data-k]').forEach(el => {
    let v = get(S, el.dataset.k);
    if (el.type === 'checkbox') el.checked = !!v;
    else if (el.hasAttribute('data-pct')) el.value = v === '' || v == null ? '' : +(v * 100).toFixed(4);
    else el.value = v ?? '';
  });
  $$('[data-seg]').forEach(g => g.querySelectorAll('button').forEach(b => b.classList.toggle('on', b.dataset.v === S[g.dataset.seg])));
  { const n = $('#pNome'); if (n && document.activeElement !== n) n.value = S.nome || ''; }
  $('#fSac').hidden = S.tipo !== 'sacaria'; $('#fBag').hidden = S.tipo !== 'bigbag'; 
  $$('[data-if]').forEach(el => el.hidden = !get(S, el.dataset.if));
  $$('[data-if-ipi]').forEach(el => el.hidden = S.ipiModo === 'sem');
  $$('[data-if-manual]').forEach(el => el.hidden = S.criterio !== 'manual');
  $$('[data-ano]').forEach(el => el.hidden = el.dataset.ano !== S.ano);
  const u = P.ufs[S.ufFornecedor];
  { const ie = (+S.icmsCompra || 0) * (S.redBaseCompra === '' || S.redBaseCompra == null ? 1 : +S.redBaseCompra); $('#icEf').textContent = `ICMS efetivo sobre o valor: ${pc(ie)}. Na NF da PP Global (SP, CST 020): 18% × 66,67% = 12%. Interestadual: 12% × 100%.`; }
  $('#ufFnote').textContent = u.confirmado ? `${ufNome(S.ufFornecedor)}: Fazenda estadual já se manifestou pela inclusão a partir de 2027.` : `${ufNome(S.ufFornecedor)}: sem manifestação confirmada da Fazenda estadual; "Sim" é a hipótese conservadora. Confirme com o fornecedor como ele vai faturar.`;
}

function descProduto() {
  if (String(S.nome || '').trim()) return String(S.nome).trim();   // o nome digitado é o nome do produto
  const br = (x, d = 2) => (+x).toLocaleString('pt-BR', { minimumFractionDigits: d, maximumFractionDigits: d });
  const tec = t => String(t || '').replace(/\s*\d+\s*$/, '').trim().toLowerCase();   // tira a gramatura que vem no nome do tecido (ex.: Carijó 240)
  if (S.tipo === 'bigbag') {
    const b = S.bag, p = [];
    p.push(`big bag ${br(b.largura)} × ${br(b.comprimento)} × ${br(b.altura)} m`);
    p.push(`tecido ${tec(b.tecido)}${b.cor ? ' ' + String(b.cor).toLowerCase() : ''}${b.travado ? ', travado' : ''}`);
    if (b.tecidoFundo || (b.tampa && b.tecidoTampa)) p.push([b.tecidoFundo ? `fundo ${tec(b.tecidoFundo)}` : '', b.tampa && b.tecidoTampa ? `tampa ${tec(b.tecidoTampa)}` : ''].filter(Boolean).join(', '));   // sem gramatura no texto do cliente
    if (b.tampa) p.push('com tampa');
    if (b.valvSup) p.push(`válvula superior${b.valvSup === 'HB' ? ' em HB' : ''}`);
    if (b.valvInf) p.push(`válvula inferior${b.valvInf === 'HB' ? ' em HB' : ''} com flap`);
    if (b.saia) p.push(`saia${b.saia === 'HB' ? ' em HB' : ''}`);
    p.push(`${b.nAlcas || 4} alças ${String(b.alca).replace('.', ',')} t${b.corAlca ? ' ' + String(b.corAlca).toLowerCase() : ''} (${br(b.metrosAlca, 1)} m de alça)`);
    if (+b.cadarco > 0) p.push(`${br(b.cadarco, 1)} m de cadarço`);
    if (b.liner) p.push(`liner ${br(b.micra * 1000, 0)} micras`);
    if (b.impressao) p.push(`impressão: ${b.impressao}`);
    return p.join(', ');
  }
  const s = S.sac;
  return `sacaria ${s.largura} × ${s.comprimento} cm, tecido ${tec(s.tecido)}${s.valvulada ? `, valvulada (válvula ${s.valvula} cm)` : ''}${s.liner ? `, com liner ${(s.micra * 1000).toFixed(0)} micras` : ''}${+s.cores > 0 ? `, impressão ${s.cores} cor${+s.cores > 1 ? 'es' : ''}` : ', sem impressão'}`;
}
// Não redesenha enquanto a pessoa está com uma lista aberta no resultado (senão a lista fecha sozinha).
let renderPendente = false;
// Nome do produto: o texto monta os campos (tipo, medidas, tecido, acessórios, alças, impressão).
function aplicarNome() {
  if (typeof window.lerNomeProduto !== 'function') return;
  const o = window.lerNomeProduto(S.nome, { tipoAtual: S.tipo, tecBag: Object.keys(P.precos.tecidoBag), tecSac: Object.keys(P.precos.tecidoSac),
    alcas: Object.keys(P.precos.alca), nAlcasAtual: +(S.bag && S.bag.nAlcas) || 4, cadarcoAtual: +(S.bag && S.bag.cadarco) || 0 });
  if (o.tipo && o.tipo !== S.tipo) { S.tipo = o.tipo; applyPreset(S.tipo === 'bigbag' ? 1 : 0); }
  if (o.qtd) S.qtd = o.qtd;
  if (S.tipo === 'bigbag') Object.assign(S.bag, o.bag); else Object.assign(S.sac, o.sac);
}
document.addEventListener('input', e => {
  if (e.target.id !== 'pNome') return;
  S.nome = e.target.value; aplicarNome(); toDom(); render();
});

// Desenho do produto: redesenha a cada mudança; a cópia pequena (canto da tela) aparece
// enquanto você mexe no cartão Produto e o desenho grande saiu da tela.
function desenhar() {
  if (typeof window.desenhoProduto !== 'function' || !$('#dz')) return;
  const tec = S.dzModo !== 'ilu' && typeof window.fichaDesenho === 'function';
  $$('[data-dz]').forEach(b => b.classList.toggle('on', b.dataset.dz === (tec ? 'tec' : 'ilu')));
  if (tec) {
    const d = window.fichaDesenho(S, 'dzt', { compacto: true });
    $('#dz').innerHTML = d.svg; $('#dz').classList.add('dz-tec');
    $('#dzItens').innerHTML = d.itens.map(([n, t]) => `<li><span class="ft-num">${esc(n)}</span>${esc(t)}</li>`).join('');
    $('#dzNota').textContent = 'Desenho técnico em cm, sem escala. Valores com * são estimados: preencha a "Especificação técnica" para trocar pelos do cliente.';
  } else {
    const d = window.desenhoProduto(S, 'dz');
    $('#dz').innerHTML = d.svg; $('#dz').classList.remove('dz-tec');
    $('#dzItens').innerHTML = d.itens.map(t => `<li>${esc(t)}</li>`).join('');
    $('#dzNota').textContent = 'Ilustração: o corpo segue as medidas; cores, alças, válvulas, liner e impressão acompanham o que você escolhe.';
  }
  $('#dzPip').innerHTML = window.desenhoProduto(S, 'dzp').svg;
  // Campos da especificação em branco mostram o valor estimado
  if (typeof window.fichaEspec === 'function') {
    const E = window.fichaEspec(S);
    $$('[data-est]').forEach(el => { const v = E.e[el.dataset.est]; el.placeholder = E.est.has(el.dataset.est) && v != null ? String(v).replace('.', ',') + ' (estimado)' : (el.placeholder && !/estimado/.test(el.placeholder) ? el.placeholder : ''); });
  }
  if (rotaAtual() === 'ficha') renderFicha();
}
function renderFicha() {
  const el = $('#fichaout'); if (!el || typeof window.fichaTecnicaHTML !== 'function') return;
  let r = null; try { r = calcular(S, P); } catch (e) { /* a ficha sai sem o consumo */ }
  el.innerHTML = window.fichaTecnicaHTML(S, r, { nome: descProduto(), qtd: S.qtd, ref: S.ficha && S.ficha.ref, obs: (S.ficha && S.ficha.obs) || [] });
}
document.addEventListener('click', e => {
  const b = e.target.closest('[data-dz]');
  if (b) { S.dzModo = b.dataset.dz; desenhar(); LS(KS, S); agendarSalvar(); return; }
  if (e.target.id === 'fichaImprimir') window.print();
});
(function () {
  const pip = $('#dzPip'), card = $('#dzCard'), prod = $('#fBag') && $('#fBag').closest('.card');
  if (!pip || !card || !prod || !('IntersectionObserver' in window)) return;
  let cardVisivel = true, prodVisivel = true;
  const atualiza = () => { pip.hidden = cardVisivel || !prodVisivel || rotaAtual() !== 'calculadora'; };
  new IntersectionObserver(e => { cardVisivel = e[0].isIntersecting; atualiza(); }, { threshold: 0.25 }).observe(card);
  new IntersectionObserver(e => { prodVisivel = e[0].isIntersecting; atualiza(); }).observe(prod);
  window.addEventListener('hashchange', atualiza);
}());
function render() {
  desenhar();
  const a = document.activeElement;
  if (a && a.tagName === 'SELECT' && $('#out') && $('#out').contains(a)) { renderPendente = true; return; }
  renderPendente = false;
  let r;
  try { r = calcular(S, P); } catch (e) { $('#out').innerHTML = `<div class="card warn">Erro no cálculo: ${esc(e.message)}</div>`; return; }
  const c = r.sel, q = +S.qtd || 0;
  if (c.erro) { $('#out').innerHTML = `<div class="card warn">A margem somada a comissão e frete passa de 100% do preço: reduza a margem.</div>`; $('#hero').innerHTML = ''; return; }
  const t = c.tr, tot = t.total, ipiTxt = S.ipiModo === 'sem' ? 'Sem IPI' : S.ipiModo === 'base' ? 'IPI na base do ICMS' : 'IPI fora da base do ICMS';
  const un = S.tipo === 'bigbag' ? 'bag' : 'un';
  const unP = un === 'bag' ? 'bags' : 'un', mg = c.lucro / (t.vProd + t.CI);
  const y26 = r.ano === '2026', tribNome = y26 ? 'ICMS e PIS/Cofins' : 'ICMS, CBS e IBS', tribOut = y26 ? t.PC : t.CI;
  $('#hero').innerHTML = `<div class="kpi kpi-pri"><span>Preço final ao cliente · ${r.ano}</span><b>${R4(tot)}</b><small>por ${un} · total da nota</small></div>
    <div class="kpi"><span>Valor do pedido</span><b>${R2(tot * q)}</b><small>${q.toLocaleString('pt-BR')} ${unP}</small></div>
    <div class="kpi"><span>Sem impostos</span><b>${R4(t.L)}</b><small>por ${un} · ${pc(t.L / tot)} do preço</small></div>
    <div class="kpi"><span>Impostos na nota</span><b>${R4(tot - t.L)}</b><small>ICMS ${R4(t.ICMS)} · ${y26 ? 'PIS/Cofins ' + R4(t.PC) : 'CBS/IBS ' + R4(t.CI)}${t.IPI ? ' · IPI ' + R4(t.IPI) : ''}</small></div>
    <div class="kpi kpi-ok"><span>Lucro</span><b>${R4(c.lucro)}</b><small>${pc(mg)} do preço · ${R2(c.lucro * q)} no pedido</small></div>
    <div class="kpi-salvo noprint" id="salvoSt">${typeof salvoTxt === 'function' ? esc(salvoTxt()) : ''}</div>`;

  const rows = y26 ? [
    ['Valor sem impostos (receita líquida)', '—', '—', t.L, 'Custo + mão de obra + comissão + frete + lucro'],
    ['ICMS (por dentro)', t.baseICMS, r.t.i, t.ICMS, 'Base = valor do produto' + (r.t.b ? ' + IPI' : '')],
    ['PIS/Cofins (por dentro)', t.basePC, r.t.pc, t.PC, r.t.pc ? (r.t.semIcms ? 'Base = valor do produto sem o ICMS (tese do século)' : 'Base = valor do produto, com o ICMS dentro (como na planilha de 2026)') : 'Zero: venda SUFRAMA/ZFM'],
    ['Valor do produto na NF (vProd)', '—', '—', t.vProd, 'Valor sem impostos + ICMS + PIS/Cofins'],
    ['IPI', t.baseIPI, r.t.p, t.IPI, S.ipiModo === 'sem' ? 'Não incide' : 'Base = valor do produto']
  ] : [
    ['Valor sem impostos (receita líquida)', '—', '—', t.L, 'Custo + mão de obra + comissão + frete + lucro'],
    ['ICMS (por dentro)', t.baseICMS, r.t.i, t.ICMS, 'Base = valor do produto' + (r.t.a ? ' + CBS + IBS' : '') + (r.t.b ? ' + IPI' : '')],
    ['Valor do produto na NF (vProd)', '—', '—', t.vProd, 'Valor sem impostos + ICMS'],
    ['IPI', t.baseIPI, r.t.p, t.IPI, S.ipiModo === 'sem' ? 'Não incide' : 'Base = vProd (com ICMS, sem CBS/IBS)'],
    ['CBS', t.baseCBS, r.t.cbs, t.CBS, 'Base = valor sem ICMS, IPI, CBS e IBS (por fora)'],
    ['IBS estadual', t.baseCBS, r.t.ibsUF, t.IBSUF, 'Mesma base da CBS'],
    ['IBS municipal', t.baseCBS, r.t.ibsMun, t.IBSMun, 'Mesma base da CBS']
  ];
  const memo = `<table class="stack"><thead><tr><th>Item</th><th>Base de cálculo</th><th>Alíquota</th><th>Valor R$/${un}</th><th>% do preço final</th><th>Acréscimo s/ valor sem impostos</th></tr></thead><tbody>
    ${rows.map(([n, b, a, v, h], i) => `<tr${i === 0 || i === (y26 ? 3 : 2) ? ' class="sub"' : ''}><td>${n}<div class="hint">${h}</div></td><td>${typeof b === 'number' ? R4(b) : b}</td><td>${typeof a === 'number' ? pc(a) : a}</td><td>${R4(v)}</td><td>${pc(v / tot)}</td><td>${i === 0 ? '—' : pc(v / t.L)}</td></tr>`).join('')}
    <tr class="tot"><td>Total da NF (preço final)</td><td></td><td></td><td>${R4(tot)}</td><td>100,00%</td><td>${pc(tot / t.L - 1)}</td></tr></tbody></table>
    <p class="hint">Prova: total − ICMS − ${y26 ? 'PIS/Cofins' : 'CBS − IBS'} − IPI − valor sem impostos = ${nf4.format(Math.abs(t.prova) < 1e-9 ? 0 : t.prova)}; ICMS = base × alíquota ✓. Fator preço final ÷ valor sem impostos = ${N4(tot / t.L)}. Carga tributária efetiva = ${pc((tot - t.L) / tot)} do preço final.</p>`;

  const seg = [['Sem impostos', t.L, 'var(--sky)'], ['ICMS', t.ICMS, '#9fd3f1'], ['CBS + IBS', t.CI, 'var(--org)'], ['PIS/Cofins', t.PC || 0, 'var(--org)'], ['IPI', t.IPI, '#22FFE4']].filter(s => s[1] > 0);
  const bar = `<div class="bar">${seg.map(([n, v, col]) => `<div style="width:${v / tot * 100}%;background:${col}">${v / tot > .09 ? pc(v / tot, 1) : ''}</div>`).join('')}</div><div class="leg">${seg.map(([n, v, col]) => `<span><i style="background:${col}"></i>${n} ${pc(v / tot, 1)}</span>`).join('')}</div>`;

  const cen = r.cen, cn = [['sem', 'Sem IPI'], ['fora', 'IPI fora da base'], ['base', 'IPI na base']];
  const cenT = `<table class="scroll"><thead><tr><th>Mesmo valor sem impostos</th>${cn.map(([k, n]) => `<th>${n}${k === S.ipiModo ? '<span class="tag">atual</span>' : ''}</th>`).join('')}</tr></thead><tbody>
    ${[['Base ICMS', 'baseICMS'], ['ICMS', 'ICMS'], ['IPI', 'IPI'], y26 ? ['PIS/Cofins', 'PC'] : ['CBS + IBS', 'CI'], ['Preço final', 'total']].map(([n, k]) => `<tr${k === 'total' ? ' class="tot"' : ''}><td>${n}</td>${cn.map(([kk]) => `<td>${R4(cen[kk][k])}</td>`).join('')}</tr>`).join('')}
    <tr class="sub"><td>ICMS efetivo s/ preço final</td>${cn.map(([kk]) => `<td>${pc(cen[kk].ICMS / cen[kk].total)}</td>`).join('')}</tr></tbody></table>
    <p class="hint">Alíquota de IPI simulada: ${pc(+S.ipiAliq || 0)}. ${y26 ? 'Em 2026 vale a alíquota da TIPI para a NCM do produto.' : 'Em 2027 o IPI vai a zero, salvo produtos com industrialização incentivada na ZFM: confira se a NCM do produto está na lista da Receita.'}</p>`;

  const bom = `${yzBar()}<table class="stack"><thead><tr><th>Material</th><th>Qtd/${un}</th><th>Preço 2026<br>c/ ICMS+PIS/Cofins</th><th>Preço 2027 do fornecedor</th><th>Custo líq. 2026</th><th>Custo líq. 2027</th></tr></thead><tbody>
    ${r.bom.itens.map(it => `<tr><td>${esc(it.desc)}${yzCell(it)}</td><td>${N4(it.qtd)} ${it.un}</td><td><input type="number" step="0.0001" data-o26="${esc(it.key)}" value="${+it.p26.toFixed(4)}" aria-label="Preço 2026 ${esc(it.desc)}"></td><td><input type="number" step="0.0001" data-o27="${esc(it.key)}" value="${it.override ? +(+it.in27).toFixed(4) : ''}" placeholder="${nf4.format(it.fmt27 === 'liq' ? it.liq27 : it.p27eq)}" aria-label="Preço 2027 ${esc(it.desc)}"><select data-f27="${esc(it.key)}" aria-label="Formato do preço 2027" style="min-height:32px;padding:2px 4px;margin-top:4px;font-size:13px;max-width:130px"><option value="icms"${it.fmt27 === 'icms' ? ' selected' : ''}>com ICMS</option><option value="liq"${it.fmt27 === 'liq' ? ' selected' : ''}>líquido</option></select><div class="hint" style="margin:2px 0 0">${it.fmt27 === 'liq' ? 'c/ ICMS ' + nf4.format(it.p27) : 'líquido ' + nf4.format(it.liq27)}</div></td><td>${R4(it.c26)}</td><td>${R4(it.c27)}</td></tr>`).join('')}
    ${y26 ? `<tr><td>Mão de obra <span class="tag">tabela 2026</span><div class="hint">${(r.bom.mo26 ? r.bom.mo26.linhas : []).map(([n, v]) => esc(n) + ': ' + R4(v)).join('<br>')}</div></td><td></td><td></td><td></td><td>${R4(r.mo)}</td><td>—</td></tr>` : ''}<tr${y26 ? ' hidden' : ''}><td>Mão de obra ${r.bom.moAuto && !((S.tipo === 'bigbag' && S.bag.mo !== '' && S.bag.mo != null) || (S.tipo === 'sacaria' && S.sac.moManual !== '' && S.sac.moManual != null)) ? '<span class="tag">automática</span>' : '<span class="tag">digitada</span>'}${r.bom.moAuto ? `<div class="hint">${r.bom.moAuto.linhas.map(([n, v]) => esc(n) + ': ' + R4(v)).join('<br>')}${r.bom.moAuto.minimo ? '<br>Aplicado o mínimo de ' + R4(P.minMOSacaria) : ''}</div>` : ''}</td><td></td><td></td><td></td><td>${R4(r.mo)}</td><td>${R4(r.mo)}</td></tr>
    <tr class="tot"><td>Custo + mão de obra</td><td></td><td></td><td></td><td>${R4(r.K26)}</td><td>${R4(r.K27)}</td></tr></tbody></table>
    <p class="hint">Preço 2027 em branco = pré-lançado (${P.preLanc === 'max' ? 'conservador: maior entre manter o custo líquido de 2026 e o fornecedor repassar o ICMS a mais da CBS na base' : P.preLanc === 'fornecedor' ? 'fornecedor mantém a receita líquida dele e repassa a CBS na base do ICMS' : 'Dom Bag mantém o mesmo custo líquido de 2026'}). Digite o preço novo do fornecedor quando chegar e escolha o formato: <b>com ICMS</b> (ICMS dentro, CBS/IBS por fora) ou <b>líquido</b> (sem ICMS e sem CBS/IBS, a base da CBS). O app converte um no outro pela UF do fornecedor e calcula o seu custo.
    Fator de custo 2026 = ${N4(r.f26)}; fator 2027 = ${N4(r.f27)} (ICMS ${pc(r.iNom)} × ${pc(r.red)} da base = ${pc(r.iC)} efetivo, fornecedor ${ufNome(S.ufFornecedor)}, CBS/IBS ${r.aC ? 'na' : 'fora da'} base, crédito ${P.creditaIcmsParcelaCbs === 'S' ? 'inclui' : 'não inclui'} o ICMS sobre a CBS).
    Por ${un}: compra 2027 com ICMS ${R4(r.compra27)}, ICMS destacado ${R4(r.icmsDestCompra)}, ICMS creditado ${R4(r.icmsCred)}, CBS/IBS por fora ${R4(r.cbsCompra)} (crédito integral, não é custo).</p>`;

  const fmtA = a => pc(a);
  const nUn = S.tipo === 'bigbag' ? 'BAG' : 'SACO', unL = S.tipo === 'bigbag' ? 'bag' : 'saco';
  const ciTot = t.CBS + t.IBSUF + t.IBSMun, ibsAl = r.t.ibsUF + r.t.ibsMun;
  const lin2 = '────────────────────────────────';
  const credTot = t.ICMS + ciTot + (S.ipiModo !== 'sem' ? t.IPI : 0);
  const txt26 = `ORÇAMENTO – ${S.tipo === 'bigbag' ? 'BIG BAG' : 'SACARIA'}
Produto: ${descProduto()}${S.tipo === 'bigbag' && S.ficha && S.ficha.ref ? `\nConforme ficha técnica do cliente: ${S.ficha.ref}` : ''}
Quantidade: ${q.toLocaleString('pt-BR')} ${unL}s · Saída de SP para ${S.ufDestino}${S.tipoVenda !== 'normal' ? ' (destinatário SUFRAMA/ZFM: PIS e Cofins zero)' : ''} · ${ipiTxt}

${lin2}
*PREÇO POR ${nUn}: ${R4(tot)}*
(${S.ipiModo !== 'sem' ? `preço ${R4(t.vProd)} com ICMS e PIS/Cofins inclusos + IPI ${R4(t.IPI)}` : 'com ICMS e PIS/Cofins inclusos'})
Pedido de ${q.toLocaleString('pt-BR')} ${unL}s: ${R2(tot * q)}
${lin2}

TRIBUTOS INCLUSOS NO PREÇO (por ${unL})
• ICMS ${fmtA(r.t.i)}: base ${R4(t.baseICMS)} = ${R4(t.ICMS)}
${r.t.pc ? `• PIS/Cofins ${fmtA(r.t.pc)}: base ${R4(t.basePC)}${r.t.semIcms ? ' (sem o ICMS)' : ''} = ${R4(t.PC)}\n` : ''}${S.ipiModo !== 'sem' ? `• IPI ${fmtA(r.t.p)} (por fora): base ${R4(t.baseIPI)} = ${R4(t.IPI)}\n` : ''}
Observações: o ICMS e o PIS/Cofins estão inclusos no preço. O crédito de ICMS depende do regime do comprador e do uso da embalagem (empresa do Simples Nacional não aproveita o crédito integral).`;
  const txt = `ORÇAMENTO – ${S.tipo === 'bigbag' ? 'BIG BAG' : 'SACARIA'}
Produto: ${descProduto()}${S.tipo === 'bigbag' && S.ficha && S.ficha.ref ? `\nConforme ficha técnica do cliente: ${S.ficha.ref}` : ''}
Quantidade: ${q.toLocaleString('pt-BR')} ${unL}s · Saída de SP para ${S.ufDestino}${S.tipoVenda !== 'normal' ? ' (destinatário SUFRAMA/ZFM: CBS e IBS zero)' : ''} · ${ipiTxt}

${lin2}
*PREÇO FINAL POR ${nUn}: ${R4(tot)}*
(total da nota fiscal, já com ICMS, CBS e IBS${S.ipiModo !== 'sem' ? ' e IPI' : ''})
Pedido de ${q.toLocaleString('pt-BR')} ${unL}s: ${R2(tot * q)}
${lin2}

MEMÓRIA DE CÁLCULO DOS TRIBUTOS (por ${unL})
1) Valor do produto sem tributos: ${R4(t.L)}
2) ICMS ${fmtA(r.t.i)} – calculado por dentro
   Base de cálculo: ${R4(t.baseICMS)} = valor do produto na nota ${R4(t.vProd)}${r.t.a ? ` + CBS/IBS ${R4(ciTot)}` : ''}${r.t.b ? ` + IPI ${R4(t.IPI)}` : ''}
   ICMS = ${R4(t.baseICMS)} × ${fmtA(r.t.i)} = ${R4(t.ICMS)}
3) Valor do produto na nota (1 + 2): ${R4(t.vProd)}
4) CBS ${fmtA(r.t.cbs)} – por fora
   Base de cálculo: ${R4(t.baseCBS)} (valor sem ICMS, CBS, IBS e IPI)
   CBS = ${R4(t.baseCBS)} × ${fmtA(r.t.cbs)} = ${R4(t.CBS)}
5) IBS ${fmtA(ibsAl)} (estadual ${fmtA(r.t.ibsUF)} + municipal ${fmtA(r.t.ibsMun)}) – por fora
   Base de cálculo: ${R4(t.baseCBS)} (a mesma da CBS)
   IBS = ${R4(t.baseCBS)} × ${fmtA(ibsAl)} = ${R4(t.IBSUF + t.IBSMun)}
${S.ipiModo !== 'sem' ? `6) IPI ${fmtA(r.t.p)}
   Base de cálculo: ${R4(t.baseIPI)} (valor do produto na nota)
   IPI = ${R4(t.baseIPI)} × ${fmtA(r.t.p)} = ${R4(t.IPI)}
` : ''}TOTAL DA NOTA (3 + 4 + 5${S.ipiModo !== 'sem' ? ' + 6' : ''}): ${R4(tot)}

CRÉDITOS PARA O COMPRADOR (por ${unL})
• ICMS: ${fmtA(r.t.i)} sobre a base de ${R4(t.baseICMS)} = ${R4(t.ICMS)}
• CBS: ${fmtA(r.t.cbs)} sobre a base de ${R4(t.baseCBS)} = ${R4(t.CBS)}
• IBS: ${fmtA(ibsAl)} sobre a base de ${R4(t.baseCBS)} = ${R4(t.IBSUF + t.IBSMun)}
${S.ipiModo !== 'sem' ? `• IPI: ${fmtA(r.t.p)} sobre a base de ${R4(t.baseIPI)} = ${R4(t.IPI)} (só para estabelecimento industrial)\n` : ''}Total de créditos: ${R4(credTot)} por ${unL} → custo depois dos créditos: ${R4(tot - credTot)}

Observações: a partir de 2027 a CBS e o IBS vêm destacados por fora do preço (LC 214/2025) e dão crédito integral à empresa compradora no regime regular. O PIS e a Cofins, que estavam embutidos no preço de 2026, foram extintos. ${r.t.a ? 'A CBS e o IBS entram na base do ICMS, conforme o entendimento da Sefaz-SP para 2027. ' : ''}O crédito de ICMS depende do regime do comprador e do uso da embalagem (empresa do Simples Nacional não aproveita o crédito integral).`;

  const txtFinal = y26 ? txt26 : txt;
  const icD = t.ICMS, ciD = y26 ? t.PC : t.CI, icC = y26 ? r.icmsCred26 : r.icmsCred, ciC = y26 ? r.pcCred26 : r.cbsCompra, sIc = icD - icC, sCi = ciD - ciC;
  const lin = (n, c, d, s, nota) => `<tr><td>${n}<div class="hint">${nota}</div></td><td>${R4(c)}</td><td>${R4(d)}</td><td class="${s < 0 ? 'bad' : ''}"><b>${s < 0 ? 'Credor ' + R4(-s) : 'A pagar ' + R4(s)}</b></td><td class="${s < 0 ? 'bad' : ''}">${R2(s * q)}</td></tr>`;
  const credor = sIc < -1e-9 || sCi < -1e-9;
  const apur = `<div class="card${credor ? ' hl' : ''}"><h2>Créditos da compra × débitos da venda</h2>
    ${credor ? `<div class="warn"><b>Atenção: nesta operação o crédito de imposto da compra é maior que o imposto da venda.</b> ${sIc < 0 ? `Sobram ${R4(-sIc)} de ICMS por ${un} (${R2(-sIc * q)} no pedido). ` : ''}${sCi < 0 ? `Sobram ${R4(-sCi)} de ${y26 ? 'PIS/Cofins' : 'CBS/IBS'} por ${un} (${R2(-sCi * q)} no pedido). ` : ''}Esse saldo só vira dinheiro se for usado contra o imposto de outras vendas do mês ou pedido em ressarcimento; se a empresa já acumula saldo credor, ele é custo.</div>` : ''}
    <table class="stack"><thead><tr><th>Imposto (por ${un})</th><th>Crédito na compra</th><th>Débito na venda</th><th>Saldo</th><th>Saldo no pedido</th></tr></thead><tbody>
    ${lin('ICMS', icC, icD, sIc, y26 ? 'Crédito: ICMS da compra a ' + pc(r.iC) + ' efetivo · débito: ICMS da venda ' + pc(r.t.i) : 'Crédito: ' + (P.creditaIcmsParcelaCbs === 'S' ? 'ICMS destacado' : 'ICMS sobre o preço com ICMS (sem a parte gerada pela CBS na base)') + ' · débito: ICMS da venda ' + pc(r.t.i))}
    ${lin(y26 ? 'PIS/Cofins' : 'CBS + IBS', ciC, ciD, sCi, 'Crédito integral da compra · débito da venda' + (r.zfm ? ' (zero: SUFRAMA/ZFM)' : ''))}
    <tr class="tot"><td>Total</td><td>${R4(icC + ciC)}</td><td>${R4(icD + ciD)}</td><td>${R4(sIc + sCi)}</td><td>${R2((sIc + sCi) * q)}</td></tr></tbody></table>
    <p class="noprint"${y26 ? ' hidden' : ''}><label class="ck"><input type="checkbox" id="exCusto" ${P.excedenteCusto ? 'checked' : ''}>Tratar o ICMS que sobra como custo no preço (use se a empresa já acumula saldo credor de ICMS)</label></p>
    ${r.excedente > 0 ? `<p class="hint">Somado ao custo: ${R4(r.excedente)} por ${un} de ICMS excedente.</p>` : ''}
    <p class="hint">Só a matéria-prima entra no crédito (tecido, alça, liner, outros insumos). Fretes, energia e outras compras com crédito não estão aqui. A apuração é mensal e por estabelecimento: o saldo de um produto pode ser compensado pelos outros.</p></div>`;
  let propCard = '';
  if (S.precoCliente !== '' && S.precoCliente != null && +S.precoCliente > 0) {
    const nf = r.F.nf, cc = r.F.c, Kp = r.KUso, fmtP = S.fmtCliente || 'total';
    const div = fmtP === 'total' ? nf + cc : fmtP === 'icms' ? nf : 1;           // preço informado ÷ valor sem impostos
    const toFmt = L => L * div;
    const Lp = +S.precoCliente / div, trp = tributosVenda(Lp, r.t);
    const lucroP = Lp - Kp - r.cf * trp.vProd, totP = trp.vProd + trp.CI, mP = lucroP / totP;
    const L0 = Kp / (1 - r.cf * nf), Lm = c.L;
    const mDes = +S.margemFinal || 0;
    const st2 = lucroP < 0 ? ['bad', 'Não vale a pena: dá prejuízo', 'O preço não cobre compras, mão de obra, comissão, frete e impostos.'] : mP + 1e-9 < mDes ? ['', 'Vale só com margem menor', `Dá lucro, mas abaixo da margem desejada de ${pc(mDes)}.`] : ['ok', 'Vale a pena', `A margem fica igual ou acima da desejada (${pc(mDes)}).`];
    const nomeFmt = y26 ? { total: 'com ICMS e PIS/Cofins, sem IPI', icms: 'com ICMS e PIS/Cofins, sem IPI', liq: 'sem impostos' }[fmtP] : { total: 'total da nota (com CBS/IBS, sem IPI)', icms: 'com ICMS (CBS/IBS por fora)', liq: 'sem impostos' }[fmtP];
    propCard = `<div class="card hl"><h2>Preço proposto pelo cliente</h2>
      <p style="font:600 22px &quot;Encode Sans&quot;" class="${st2[0]}">${st2[1]}</p><p>${st2[2]}</p>
      <table class="stack"><thead><tr><th></th><th>Preço ${esc(nomeFmt)}</th><th>Lucro por ${un}</th><th>% do preço final</th><th>Lucro no pedido</th></tr></thead><tbody>
      <tr class="sel"><td><b>Proposta do cliente</b></td><td>${R4(+S.precoCliente)}</td><td class="${lucroP < 0 ? 'bad' : ''}">${R4(lucroP)}</td><td class="${lucroP < 0 ? 'bad' : ''}">${pc(mP)}</td><td class="${lucroP < 0 ? 'bad' : ''}">${R2(lucroP * q)}</td></tr>
      <tr><td>Preço com a margem desejada</td><td>${R4(toFmt(Lm))}</td><td>${R4(c.lucro)}</td><td>${pc(mDes)}</td><td>${R2(c.lucro * q)}</td></tr>
      <tr><td>Preço mínimo (lucro zero)</td><td>${R4(toFmt(L0))}</td><td>${R4(0)}</td><td>0,00%</td><td>${R2(0)}</td></tr></tbody></table>
      <p class="hint">Diferença da proposta para o preço com a margem desejada: ${R4(+S.precoCliente - toFmt(Lm))} por ${un} (${pc(+S.precoCliente / toFmt(Lm) - 1)}). Na nota da proposta: ICMS ${R4(trp.ICMS)}, ${y26 ? 'PIS/Cofins ' + R4(trp.PC) : 'CBS/IBS ' + R4(trp.CI)}${trp.IPI ? ', IPI ' + R4(trp.IPI) : ''}, total ${R4(trp.total)}. Considera os mesmos custos, mão de obra, comissão e frete desta simulação.</p></div>`;
  }
  $('#out').innerHTML = propCard + `
    <div class="card hl"><h2>Memória de cálculo da nota</h2>${bar}${memo}</div>
    <div class="card"><h2>Resultado da venda (por ${un})</h2><table class="stack"><thead><tr><th></th><th>R$/${un}</th><th>% do preço final</th></tr></thead><tbody>
      <tr><td>Preço final ao cliente (sem IPI)</td><td>${R4(t.vProd + t.CI)}</td><td>100,00%</td></tr>
      <tr><td>(−) ${tribNome}</td><td>${R4(t.ICMS + tribOut)}</td><td>${pc((t.ICMS + tribOut) / (t.vProd + t.CI))}</td></tr>
      <tr><td>(−) Custo líquido das compras${y26 ? ' (preços de 2026)' : ''}</td><td>${R4(r.kUso)}</td><td>${pc(r.kUso / (t.vProd + t.CI))}</td></tr>
      <tr><td>(−) Mão de obra</td><td>${R4(r.mo)}</td><td>${pc(r.mo / (t.vProd + t.CI))}</td></tr>
      <tr><td>(−) Comissão e frete</td><td>${R4(c.comFrete)}</td><td>${pc(c.comFrete / (t.vProd + t.CI))}</td></tr>
      <tr class="tot"><td>Lucro</td><td>${R4(c.lucro)}</td><td>${pc(c.lucro / (t.vProd + t.CI))}</td></tr>
      <tr class="sub"><td>Lucro no pedido (${q.toLocaleString('pt-BR')} ${un})</td><td>${R2(c.lucro * q)}</td><td>margem sobre a receita sem impostos: ${pc(c.mLiq)}</td></tr></tbody></table></div>
    <div class="card"><h2>Simulação de IPI</h2>${cenT}</div>
    ${apCard(r)}
    <div class="card"><h2>Compra e custo</h2>${bom}</div>
    ${apur}
    <div class="card"><h2>Texto para o cliente</h2><div class="txt" id="txt">${esc(txtFinal)}</div><p class="noprint"><button class="btn" id="copy">Copiar texto</button> <span class="hint" id="copied"></span></p></div>`;
  if (mcpState === 'ok') { clearTimeout(window._yz); window._yz = setTimeout(() => yzTodos(true), 900); }
  LS(KS, S);
  if (typeof agendarSalvar === 'function') try { agendarSalvar(); } catch (e) {}
}

function readEl(el) {
  const k = el.dataset.k; let v;
  if (el.type === 'checkbox') v = el.checked;
  else if (el.hasAttribute('data-pct')) v = el.value === '' ? '' : +el.value / 100;
  else if (el.type === 'number') v = el.value === '' ? '' : +el.value;
  else v = el.value;
  set(S, k, v);
  if (k === 'ufFornecedor') { S.icmsCompra = P.ufs[v].icmsCompra; S.redBaseCompra = P.ufs[v].redBase ?? 1; S.cbsBaseCompra = P.ufs[v].cbsNaBase; }
  if (k === 'ufDestino' && S.tipoVenda === 'normal') S.icmsVenda = P.ufs[v].icmsVenda;
}
document.addEventListener('input', e => {
  const el = e.target;
  if (el.dataset.k) { readEl(el); if (el.type === 'checkbox' || el.tagName === 'SELECT') toDom(); render(); }
  else if (el.dataset.o27 != null) { S.over[el.dataset.o27] = el.value; clearTimeout(window._t); window._t = setTimeout(() => { const id = el.dataset.o27; render(); const n = document.querySelector(`[data-o27="${CSS.escape(id)}"]`); if (n) { n.focus();  } }, 700); }
  else if (el.dataset.f27 != null) { el.blur(); S.fmt27 = S.fmt27 || {}; S.fmt27[el.dataset.f27] = el.value; render(); }
  else if (el.dataset.o26 != null) { S.over26[el.dataset.o26] = el.value; clearTimeout(window._t); window._t = setTimeout(() => { const id = el.dataset.o26; render(); const n = document.querySelector(`[data-o26="${CSS.escape(id)}"]`); if (n) n.focus(); }, 700); }
  else if (el.dataset.p) { parInput(el); }
  else if (el.id === 'apQ') { AP.q = el.value; }
  else if (el.dataset.yzf != null) { FILT[el.dataset.yzf] = el.value; clearTimeout(window._f); window._f = setTimeout(() => { const id = el.dataset.yzf; render(); const n = document.querySelector(`[data-yzf="${CSS.escape(id)}"]`); if (n) { n.focus(); try { n.setSelectionRange(n.value.length, n.value.length); } catch (e) {} } }, 400); }
  else if (el.dataset.yzsel != null) { const k = el.dataset.yzsel; el.blur(); if (el.value) { S.yzCod[k] = +el.value; LS(KS, S); yzBuscar(k, +el.value); } }
  else if (el.id === 'apF') { AP.f = el.value; clearTimeout(window._af); window._af = setTimeout(() => { render(); const n = document.getElementById('apF'); if (n) { n.focus(); try { n.setSelectionRange(n.value.length, n.value.length); } catch (e) {} } }, 400); }
  else if (el.id === 'apSel') { el.blur(); if (el.value) { const o = el.options[el.selectedIndex]; apConsumo(+el.value, o ? o.text : ''); } }
  else if (el.dataset.yzn != null) { YZN[el.dataset.yzn] = Object.assign({}, YZN[el.dataset.yzn], { q: el.value }); }
  else if (el.dataset.yzc != null) { YZC[el.dataset.yzc] = el.value; }
  else if (el.dataset.nf) { const [i, k] = el.dataset.nf.split('|'); S.nf.itens[+i][k] = (k === 'desc' || k === 'fmt') ? el.value : el.value === '' ? '' : +el.value / (el.hasAttribute('data-pp') ? 100 : 1); if (el.tagName === 'SELECT') { renderNF(); return; } clearTimeout(window._n); window._n = setTimeout(() => { const id = el.dataset.nf; renderNF(); const n = document.querySelector(`[data-nf="${id}"]`); if (n) n.focus(); }, 700); }
  else if (el.dataset.nfh) { S.nf[el.dataset.nfh] = el.value; renderNF(); }
});
document.addEventListener('keydown', e => { if (e.key === 'Enter' && e.target.dataset && e.target.dataset.yzn != null) { e.preventDefault(); yzProcurar(e.target.dataset.yzn, e.target.value); } if (e.key === 'Enter' && e.target.id === 'apQ') { e.preventDefault(); AP.q = e.target.value; apProcurar(); } });
document.addEventListener('focusout', e => { if (renderPendente && e.target.tagName === 'SELECT') setTimeout(() => { if (renderPendente) render(); }, 0); });
document.addEventListener('change', e => { if (e.target.dataset.k && e.target.tagName === 'SELECT') toDom(); });
document.addEventListener('click', e => {
  const b = e.target.closest('[data-seg] button');
  if (b) { const k = b.parentElement.dataset.seg; S[k] = b.dataset.v;
    if (k === 'tipo') { S.preset = 0; if (S.tipo !== 'manual') applyPreset(0); }
    if (k === 'tipoVenda') { if (S.tipoVenda === 'normal') { S.icmsVenda = P.ufs[S.ufDestino].icmsVenda; if (S.imp26 === .05 || S.imp26 === .12) S.imp26 = .2014; } else { const x = S.tipoVenda === 'suframa5' ? .05 : .12; S.icmsVenda = x; S.imp26 = x; } }
    toDom(); render(); return; }
  const cr = e.target.closest('[data-crit]'); if (cr) { S.criterio = cr.dataset.crit; toDom(); render(); return; }
  if (e.target.id === 'copy') { navigator.clipboard.writeText($('#txt').textContent).then(() => $('#copied').textContent = 'Copiado.', () => $('#copied').textContent = 'Selecione o texto e copie manualmente.'); }
  if (e.target.id === 'yzAll') { yzTodos(false); return; }
  if (e.target.id === 'baseAtualizar') { atualizarBase(true); return; }
  if (e.target.dataset.yznb != null) { const k = e.target.dataset.yznb; yzProcurar(k, (YZN[k] || {}).q || ''); return; }
  if (e.target.dataset.yzuse != null) { const v = e.target.dataset.yzuse, cut = v.lastIndexOf('|'), k = v.slice(0, cut), id = v.slice(cut + 1); S.yzCod[k] = +id; delete YZN[k]; LS(KS, S); yzBuscar(k, +id); return; }
  if (e.target.id === 'apBuscar') { apProcurar(); return; }
  if (e.target.dataset.catretry != null) { const g = MAT_GRUPOS; if (CAT.mat) CAT.mat.carregando = false; delete CAT.mat; loadCat('mat', g); return; }
  if (e.target.dataset.yzcok != null) { const k = e.target.dataset.yzcok, inp = document.querySelector(`[data-yzc="${CSS.escape(k)}"]`), v = inp && +inp.value; if (v) { delete YZC[k]; S.yzCod[k] = v; LS(KS, S); yzBuscar(k, v); } return; }
  if (e.target.dataset.apuse != null) { apConsumo(+e.target.dataset.apuse, e.target.dataset.apnome); return; }
  if (e.target.dataset.yzb != null) { const k = e.target.dataset.yzb, it = calcular(S, P).bom.itens.find(x => x.key === k); if (it) yzBuscar(k, yzCod(it)); return; }
  if (e.target.id === 'exCusto') { P.excedenteCusto = e.target.checked; LS('dbp27.params.v4', P); render(); return; }
  if (e.target.id === 'moReset') { P.mo = defaultParams().mo; P.minMOSacaria = defaultParams().minMOSacaria; LS('dbp27.params.v4', P); renderMO(); render(); }
  if (e.target.id === 'nfadd') { S.nf.itens.push({ desc: 'Novo item', qtd: 1000, aliq: .18, base: .6667, p26: 15, p27: '', fmt: 'icms' }); renderNF(); }
  if (e.target.dataset.nfdel != null) { S.nf.itens.splice(+e.target.dataset.nfdel, 1); renderNF(); }
  if (e.target.dataset.nfuse != null) {
    const it = S.nf.itens[+e.target.dataset.nfuse];
    if (S.tipo === 'manual') S.tipo = 'sacaria';
    const key = S.tipo === 'sacaria' ? 'tecidoSac|' + S.sac.tecido : 'tecidoBag|' + S.bag.tecido;
    S.over26[key] = +it.p26;
    if (it.p27 !== '' && it.p27 != null) { S.over[key] = +it.p27; S.fmt27 = S.fmt27 || {}; S.fmt27[key] = it.fmt || 'icms'; } else delete S.over[key];
    S.ufFornecedor = S.nf.uf; S.icmsCompra = +it.aliq; S.redBaseCompra = it.base === '' ? 1 : +it.base; S.cbsBaseCompra = (P.ufs[S.nf.uf] || P.ufs.SP).cbsNaBase;
    toDom(); render(); location.hash = '#calculadora'; }
  if (e.target.id === 'parReset') { P = defaultParams(); LS('dbp27.params.v4', P); fillSelects(); renderPar(); toDom(); render(); }
});

// ---------- Parâmetros ----------
function renderPar() {
  const pin = (k, v, pct) => `<input type="number" step="${pct ? '0.0001' : '0.01'}" data-p="${k}" ${pct ? 'data-pp' : ''} value="${pct ? +(v * 100).toFixed(4) : v}">`;
  const sn = (k, v) => `<select data-p="${k}"><option${v === 'S' ? ' selected' : ''}>S</option><option${v === 'N' ? ' selected' : ''}>N</option></select>`;
  const priceT = (g, title, unit) => `<h3>${title}</h3><table class="stack"><thead><tr><th>Item</th><th>Preço 2026 ${unit}</th></tr></thead><tbody>${Object.entries(P.precos[g]).map(([k, v]) => `<tr><td>${esc(k)}</td><td>${pin('precos|' + g + '|' + k, v)}</td></tr>`).join('')}</tbody></table>`;
  $('#par').innerHTML = `<div class="grid"><div>
    <div class="card"><h2>Alíquotas 2027</h2><div class="f">
      <div><label>CBS (%)</label>${pin('cbs', P.cbs, 1)}</div><div><label>IBS estadual (%)</label>${pin('ibsUF', P.ibsUF, 1)}</div><div><label>IBS municipal (%)</label>${pin('ibsMun', P.ibsMun, 1)}</div>
      <div><label>Soma</label><input disabled value="${pc(P.cbs + P.ibsUF + P.ibsMun)}"></div></div>
      <p class="hint">Referência da CBS 2027 de 10,5% (Resolução do Senado nº 61/2026), menos 0,1 ponto em 2027–2028 = 10,4%; IBS de teste 0,05% + 0,05%.</p></div>
    <div class="card"><h2>Compras</h2><div class="f">
      <div class="w"><label>Credita o ICMS gerado pela CBS/IBS na base do fornecedor?</label>${sn('creditaIcmsParcelaCbs', P.creditaIcmsParcelaCbs)}</div>
      <div class="w"><label>Pré-lançamento do preço 2027</label><select data-p="preLanc"><option value="max"${P.preLanc === 'max' ? ' selected' : ''}>Conservador: o maior dos dois</option><option value="fornecedor"${P.preLanc === 'fornecedor' ? ' selected' : ''}>Fornecedor mantém a receita líquida dele</option><option value="custo"${P.preLanc === 'custo' ? ' selected' : ''}>Dom Bag mantém o custo líquido de 2026 (planilha atual)</option></select></div>
      <div><label>PIS/Cofins 2026 (%)</label>${pin('pisCofins', P.pisCofins, 1)}</div>
      <div><label>Crédito PIS/Cofins 2026 sem ICMS na base?</label><select data-p="pisCofinsSemIcms"><option value="true"${P.pisCofinsSemIcms ? ' selected' : ''}>Sim – como a Dom Bag calcula (fator 0,7986)</option><option value="false"${!P.pisCofinsSemIcms ? ' selected' : ''}>Não (fator 0,7875)</option></select></div>
      <div class="w"><label>ICMS da compra acima do débito da venda vira custo?</label><select data-p="excedenteCusto"><option value="false"${!P.excedenteCusto ? ' selected' : ''}>Não – aparece como saldo credor</option><option value="true"${P.excedenteCusto ? ' selected' : ''}>Sim – soma no custo (empresa com saldo credor acumulado)</option></select></div>
      <div><label>Mão de obra mínima sacaria (R$/un)</label>${pin('minMOSacaria', P.minMOSacaria)}</div></div></div>
    <div class="card"><h2>Preços de compra 2026</h2>
      ${priceT('tecidoBag', 'Tecido big bag', 'R$/kg')}${priceT('tecidoSac', 'Tecido sacaria', 'R$/kg')}${priceT('alca', 'Alça', 'R$/m')}${priceT('valvula', 'Válvula e saia', 'R$/kg')}
      <h3>Outros</h3><div class="f"><div><label>Tinta por cor (R$/un)</label>${pin('precos|tintaPorCor', P.precos.tintaPorCor)}</div><div><label>Cadarço (R$/m)</label>${pin('precos|cadarcoM', P.precos.cadarcoM)}</div></div></div>
  </div><div>
    <div class="card"><h2>ICMS e regra da CBS na base, por UF</h2>
      <p class="hint">ICMS da venda: saída de SP (Don Casco). ICMS da compra: entrada em SP vinda da UF. A coluna "CBS/IBS na base" é a regra do estado que cobra o ICMS do fornecedor.</p>
      <div class="scroll"><table><thead><tr><th>UF</th><th>ICMS venda (%)</th><th>ICMS compra (%)</th><th>% da base compra</th><th>CBS/IBS na base</th><th>Manifestação</th></tr></thead><tbody>
      ${Object.entries(P.ufs).map(([u, x]) => `<tr><td>${ufNome(u)}</td><td>${pin('ufs|' + u + '|icmsVenda', x.icmsVenda, 1)}</td><td>${pin('ufs|' + u + '|icmsCompra', x.icmsCompra, 1)}</td><td>${pin('ufs|' + u + '|redBase', x.redBase ?? 1, 1)}</td><td>${sn('ufs|' + u + '|cbsNaBase', x.cbsNaBase)}</td><td>${x.confirmado ? '<span class="ok">confirmada</span>' : 'não localizada'}</td></tr>`).join('')}
      </tbody></table></div></div>
    <p class="noprint"><button class="btn g" id="parReset">Restaurar parâmetros padrão</button></p>
  </div></div>`;
}
function parInput(el) {
  const ks = el.dataset.p.split('|'); let o = P;
  for (let i = 0; i < ks.length - 1; i++) o = o[ks[i]];
  const last = ks[ks.length - 1];
  let v = el.value;
  if (el.tagName === 'SELECT') v = v === 'true' ? true : v === 'false' ? false : v;
  else v = el.value === '' ? 0 : +el.value / (el.hasAttribute('data-pp') ? 100 : 1);
  o[last] = v;
  if (ks[0] === 'ufs') { const u = ks[1];
    if (u === S.ufFornecedor && last === 'icmsCompra') S.icmsCompra = v;
    if (u === S.ufFornecedor && last === 'redBase') S.redBaseCompra = v;
    if (u === S.ufFornecedor && last === 'cbsNaBase') S.cbsBaseCompra = v;
    if (u === S.ufDestino && last === 'icmsVenda' && S.tipoVenda === 'normal') S.icmsVenda = v; toDom(); }
  LS('dbp27.params.v4', P); render(); if (location.hash === '#mo') { clearTimeout(window._m); window._m = setTimeout(() => { const id = el.dataset.p; renderMO(); const n = document.querySelector(`[data-p="${id}"]`); if (n) n.focus(); }, 600); }
}


// ---------- NF de compra ----------
function calcNF() {
  const nf = S.nf, uf = P.ufs[nf.uf] || P.ufs.SP, aC = uf.cbsNaBase === 'S' ? 1 : 0, c = P.cbs + P.ibsUF + P.ibsMun;
  const rows = nf.itens.map(it => {
    const q = +it.qtd || 0, al = +it.aliq || 0, bs = it.base === '' ? 1 : +it.base, ief = al * bs, p26 = +it.p26 || 0;
    const f26 = fator2026(ief, P), f27 = fator2027(ief, aC, c, P.creditaIcmsParcelaCbs);
    const c26 = p26 * f26;                                   // custo líquido 2026 por kg
    const pMax = c26 / f27;                                   // preço 2027 com ICMS que mantém o custo
    const pForn = preco27Equivalente(p26, ief, aC, c, Object.assign({}, P, { preLanc: 'fornecedor' })); // fornecedor mantém a receita dele
    const tem = it.p27 !== '' && it.p27 != null;
    const p27 = !tem ? null : it.fmt === 'liq' ? (+it.p27) * (1 + ief * aC * c) / (1 - ief) : +it.p27;
    const nota = p => { if (p == null) return null; const v = valorSemIcms27(p, ief, aC, c), ci = v * c; const bI = (p + aC * ci) * bs; return { p, v, cbs: v * P.cbs, ibs: v * (P.ibsUF + P.ibsMun), ci, bI, icms: bI * al, total: p + ci, custo: p * f27 }; };
    const n27 = nota(p27);
    const desemb26 = p26, icms26 = p26 * ief, pis26 = P.pisCofins * (P.pisCofinsSemIcms ? p26 - icms26 : p26);
    return { it, q, al, bs, ief, p26, c26, pMax, liqMax: valorSemIcms27(pMax, ief, aC, c), pForn, n27, icms26, pis26, desemb26, var: n27 ? n27.custo / c26 - 1 : null };
  });
  return { rows, aC };
}
function renderNF() {
  const nf = S.nf, R = calcNF();
  const inp = (i, k, v, step, pct, ph) => `<input type="number" step="${step}" data-nf="${i}|${k}" ${pct ? 'data-pp' : ''} value="${v === '' || v == null ? '' : pct ? +(v * 100).toFixed(4) : v}" ${ph ? `placeholder="${ph}"` : ''} aria-label="${k}">`;
  const sumq = k => R.rows.reduce((a, r) => a + (r[k] || 0) * r.q, 0);
  const tem = R.rows.filter(r => r.n27);
  const c26t = sumq('c26'), c27t = tem.reduce((a, r) => a + r.n27.custo * r.q, 0), c26tem = tem.reduce((a, r) => a + r.c26 * r.q, 0);
  $('#nfout').innerHTML = `
  <div class="card hl"><h2>Comparar o preço de compra 2026 com o que vou negociar para 2027</h2>
    <div class="f"><div><label>UF do fornecedor</label><select data-nfh="uf">${Object.keys(P.ufs).map(u => `<option value="${u}"${u === nf.uf ? ' selected' : ''}>${ufNome(u)}</option>`).join('')}</select></div>
    <div><label>CBS/IBS na base do ICMS do fornecedor em 2027</label><input disabled value="${R.aC ? 'Sim' : 'Não'} (regra de ${ufNome(nf.uf)} – aba Parâmetros)"></div></div>
    <div class="scroll" style="margin-top:12px"><table><thead><tr><th>Item</th><th>Qtd (kg)</th><th>Alíq. ICMS (%)</th><th>% da base</th><th>Preço 2026 (c/ ICMS + PIS/Cofins)</th><th>Preço 2027 negociado</th><th>Formato 2027</th><th></th></tr></thead><tbody>
    ${nf.itens.map((it, i) => `<tr><td><input data-nf="${i}|desc" value="${esc(it.desc)}" style="text-align:left;max-width:none;min-width:190px"></td><td>${inp(i, 'qtd', it.qtd, '1')}</td><td>${inp(i, 'aliq', it.aliq, '0.01', 1)}</td><td>${inp(i, 'base', it.base, '0.01', 1)}</td><td>${inp(i, 'p26', it.p26, '0.0001')}</td><td>${inp(i, 'p27', it.p27, '0.0001', 0, 'a negociar')}</td><td><select data-nf="${i}|fmt" style="min-height:34px;padding:2px 4px;font-size:13px"><option value="icms"${it.fmt !== 'liq' ? ' selected' : ''}>com ICMS</option><option value="liq"${it.fmt === 'liq' ? ' selected' : ''}>líquido</option></select></td><td><button class="btn g" data-nfdel="${i}" aria-label="Excluir item">Excluir</button></td></tr>`).join('')}
    </tbody></table></div>
    <p class="noprint"><button class="btn g" id="nfadd">+ Item</button></p>
    <p class="hint">Preço 2026: como o fornecedor cobra hoje (ICMS e PIS/Cofins dentro). Preço 2027: "com ICMS" = ICMS dentro e CBS/IBS por fora (como vai vir na nota); "líquido" = sem ICMS e sem CBS/IBS. % da base: redução de base do ICMS (SP interna, CST 020: 66,67% → 12% efetivo; sem redução, 100%).</p></div>

  <div class="card"><h2>Resultado por kg</h2><div class="scroll"><table class="stack"><thead><tr><th>Item</th><th>Custo líquido 2026</th><th>Preço 2027 máximo para manter o custo</th><th>Se o fornecedor só repassar a reforma</th><th>Preço 2027 negociado</th><th>Custo líquido 2027</th><th>Variação do custo</th><th></th></tr></thead><tbody>
    ${R.rows.map((r, i) => `<tr><td>${esc(r.it.desc)}</td><td>${R4(r.c26)}</td><td><b>${R4(r.pMax)}</b><div class="hint">com ICMS · líquido ${R4(r.liqMax)}</div></td><td>${R4(r.pForn)}<div class="hint">com ICMS</div></td><td>${r.n27 ? R4(r.n27.p) + '<div class="hint">com ICMS · líquido ' + R4(r.n27.v) + '</div>' : '—'}</td><td>${r.n27 ? R4(r.n27.custo) : '—'}</td><td class="${r.var > 0.00005 ? 'bad' : r.var != null ? 'ok' : ''}">${r.var == null ? '—' : (r.var > 0 ? '+' : '') + pc(r.var)}</td><td><button class="btn" data-nfuse="${i}">Usar na calculadora</button></td></tr>`).join('')}
    </tbody></table></div>
    ${tem.length ? `<p><b>No total negociado:</b> custo 2026 ${R2(c26tem)} → 2027 ${R2(c27t)} (${(c27t / c26tem - 1 > 0 ? '+' : '') + pc(c27t / c26tem - 1)}).</p>` : ''}
    <p class="hint"><b>Preço máximo</b> = o preço 2027 com ICMS que deixa o seu custo igual ao de 2026 (crédito de ICMS ${P.creditaIcmsParcelaCbs === 'S' ? 'inclusive' : 'sem'} a parte gerada pela CBS na base; CBS/IBS é crédito integral). Acima dele o seu custo sobe. <b>Se o fornecedor só repassar a reforma</b> = o preço em que ele mantém a receita líquida dele de 2026: é por onde ele deve começar a negociação.</p></div>

  ${tem.length ? `<div class="card"><h2>Como fica a nota 2027 (por kg) – base de cálculo de cada imposto</h2><div class="scroll"><table class="stack"><thead><tr><th>Item</th><th>Valor do produto (ICMS dentro)</th><th>Base ICMS</th><th>ICMS</th><th>Base CBS/IBS</th><th>CBS ${pc(P.cbs)}</th><th>IBS ${pc(P.ibsUF + P.ibsMun)}</th><th>Total da nota</th><th>Total 2026</th></tr></thead><tbody>
    ${tem.map(r => `<tr><td>${esc(r.it.desc)}</td><td>${R4(r.n27.p)}</td><td>${R4(r.n27.bI)}<div class="hint">(valor${R.aC ? ' + CBS + IBS' : ''}) × ${pc(r.bs)}</div></td><td>${R4(r.n27.icms)}<div class="hint">${pc(r.al)}</div></td><td>${R4(r.n27.v)}</td><td>${R4(r.n27.cbs)}</td><td>${R4(r.n27.ibs)}</td><td><b>${R4(r.n27.total)}</b></td><td>${R4(r.p26)}<div class="hint">ICMS ${R4(r.icms26)} + PIS/Cofins ${R4(r.pis26)} dentro</div></td></tr>`).join('')}
    </tbody></table></div><p class="hint">Em 2027 o total da nota (desembolso) inclui a CBS/IBS por fora, que volta 100% como crédito na apuração.</p></div>` : ''}`;
  LS(KS, S);
}

// ---------- Mão de obra ----------
function renderMO() {
  const M = P.mo, B = moBase(P);
  const pin = (k, v, pct, st) => `<input type="number" step="${st || (pct ? '1' : '0.01')}" data-p="${k}" ${pct ? 'data-pp' : ''} value="${pct ? +(v * 100).toFixed(2) : v}">`;
  const tipos = { costura: 'Costureiras', direto: 'Direto', impressao: 'Impressão', indireto: 'Indireto (rateio)' };
  const bag = o => moBigBag(Object.assign({ tampa: false, valvSup: '', valvInf: '', saia: '', liner: false, travado: false }, o), P);
  const sac = (o, q) => moSacaria(Object.assign({ cores: 0, valvulada: false, liner: false, costura20: false }, o), P, q || 0);
  const modelos = [['CDB1 – topo aberto, fundo fechado', {}], ['CDB2 – saia', { saia: 'Normal' }], ['CDB3 – válvula inferior + flap', { valvInf: 'Normal' }], ['CDB4 – saia + válvula inferior', { saia: 'Normal', valvInf: 'Normal' }], ['CDB5 – tampa + válvula superior', { tampa: true, valvSup: 'Normal' }], ['CDB6 – tampa + 2 válvulas', { tampa: true, valvSup: 'Normal', valvInf: 'Normal' }], ['CDB6 com liner', { tampa: true, valvSup: 'Normal', valvInf: 'Normal', liner: true }], ['Travado (CDB1 travado)', { travado: true }], ['Travado CDB4 com liner', { travado: true, saia: 'Normal', valvInf: 'Normal', liner: true }]];
  const sacs = [['Sem impressão', {}], ['Com impressão – pedido acima de ' + M.setupLimite.toLocaleString('pt-BR'), { cores: 1 }], ['Com impressão – pedido de 10.000', { cores: 1 }, 10000], ['Com impressão – pedido de 5.000', { cores: 1 }, 5000], ['Valvulada', { valvulada: true }], ['Valvulada com impressão', { cores: 1, valvulada: true }], ['Valvulada com liner (custo mais alto)', { valvulada: true, liner: true }], ['Com liner e impressão', { cores: 1, liner: true }], ['2.0 Mercado Livre (valor fixo)', { cores: 1, costura20: true }]];
  $('#moout').innerHTML = `<div class="grid mo"><div>
  <div class="card hl"><h2>Custo mensal da folha por setor</h2><div class="scroll"><table><thead><tr><th>Setor</th><th>Pessoas</th><th>Custo/mês (R$)</th><th>Tipo</th><th>% big bag</th></tr></thead><tbody>
  ${M.setores.map((x, i) => `<tr><td>${esc(x.nome)}</td><td>${pin('mo|setores|' + i + '|pessoas', x.pessoas, 0, '1')}</td><td>${pin('mo|setores|' + i + '|custo', x.custo, 0, '1')}</td><td>${tipos[x.tipo]}</td><td>${x.tipo === 'indireto' || x.tipo === 'costura' ? '—' : pin('mo|setores|' + i + '|pBag', x.pBag, 1)}</td></tr>`).join('')}
  <tr class="tot"><td>Total</td><td>${M.setores.reduce((a, x) => a + (+x.pessoas || 0), 0)}</td><td>${R2(B.diretos + B.indiretos)}</td><td></td><td></td></tr></tbody></table></div>
  <p class="hint">Folha de nov/2026 da Dom Bag LTDA (Simples Nacional), só quem continua ativo; admitidos no mês com salário cheio. Por pessoa: o maior entre salário e remuneração do mês (pega hora extra, noturno, insalubridade) × 1,3282 = FGTS 8% + 13º 8,33% + férias com 1/3 11,11% + FGTS sobre 13º e férias 1,56% + multa de 40% do FGTS 3,82%. Sem INSS patronal (já está no DAS). Os indiretos são rateados sobre a mão de obra direta: hoje ${pc(B.indPct)}.</p></div>
  <div class="card"><h2>Volumes e regras</h2><div class="f">
    <div><label>Big bags por mês</label>${pin('mo|volBag', M.volBag, 0, '1')}</div><div><label>Sacos por mês (1.0)</label>${pin('mo|volSac', M.volSac, 0, '1')}</div>
    <div><label>% da sacaria com impressão</label>${pin('mo|pctSacImpressa', M.pctSacImpressa, 1)}</div><div><label>2.0: unidades por costureira/mês</label>${pin('mo|prod20', M.prod20, 0, '1')}</div>
    <div><label>Valvuladeira</label><select data-p="mo|valvAuto"><option value="true"${M.valvAuto ? ' selected' : ''}>Automática – custa como a impressão (${R4(B.impSac)}); com liner, manual</option><option value="false"${!M.valvAuto ? ' selected' : ''}>Manual – valor ao lado</option></select></div><div><label>Valvuladeira manual (R$/saco)</label>${pin('mo|valvuladeira', M.valvuladeira, 0, '0.0001')}</div><div><label>Liner na sacaria (R$/saco)</label>${pin('mo|linerSac', M.linerSac, 0, '0.0001')}</div>
    <div><label>Mínimo sacaria (R$/saco)</label>${pin('minMOSacaria', P.minMOSacaria, 0, '0.001')}</div><div><label>Fator médio dos bags produzidos</label>${pin('mo|fatorMedioBag', M.fatorMedioBag, 0, '0.0001')}</div></div>
    <p class="hint">Volumes: média de set–nov/2026 das OPs finalizadas no Yzidro (bags 18.588 / 20.360 / 18.086; sacos 1.296.039 / 1.252.061 / 884.159). 2.0 (cód. 2894, 45×45×110 com cordão): jan/2027 = 300 mil com 40 costureiras → 7.500 por costureira.</p>
    <h3>Peso de cada etapa na costura do big bag (sobre o bag básico = 1)</h3><div class="f">
    ${Object.entries(M.pesos).map(([k, v]) => `<div><label>${{ tampa: 'Tampa', valvSup: 'Válvula superior', valvInf: 'Válvula inferior + flap', saia: 'Saia', liner: 'Liner', travado: 'Travado' }[k]} (+%)</label>${pin('mo|pesos|' + k, v, 1)}</div>`).join('')}</div>
    <p class="hint">Liner +29% e travado +71% seguem a proporção da regra de importação (R$ 7 / 9 / 12). Os demais são estimativa: ajuste com o tempo real de costura de cada etapa.</p></div>
  </div><div>
  <div class="card"><h2>Mão de obra por big bag</h2><table class="stack"><thead><tr><th>Modelo</th><th>Fator</th><th>Custo real da folha</th><th>No preço${M.usarMeta ? ' (meta)' : ''}</th><th>Redução necessária</th></tr></thead><tbody>
  ${modelos.map(([n, o]) => { const x = bag(o); return `<tr><td>${n}</td><td>${x.fator.toFixed(2).replace('.', ',')}</td><td>${R2(x.real)}</td><td><b>${R2(x.total)}</b></td><td>${pc(1 - x.total / x.real, 1)}</td></tr>`; }).join('')}</tbody></table>
  <p class="hint">Costura média por bag = ${R2(B.costura)} ÷ ${M.volBag.toLocaleString('pt-BR')} bags = ${R2(B.costuraBagMedia)} (bag médio, fator ${String(M.fatorMedioBag).replace('.', ',')}). Cada modelo paga a costura conforme as etapas que leva. Na planilha hoje: R$ 6 a 12.</p></div>
  <div class="card"><h2>Mão de obra por saco</h2><table class="stack"><thead><tr><th>Sacaria</th><th>R$/saco</th></tr></thead><tbody>
  ${sacs.map(([n, o, q]) => { const x = sac(o, q); return `<tr><td>${n}<div class="hint">${x.linhas.map(([a, b]) => esc(a) + ' ' + R4(b)).join(' · ')}${x.minimo ? ' · mínimo aplicado' : ''}</div></td><td><b>${R4(x.total)}</b></td></tr>`; }).join('')}</tbody></table>
  <p class="hint">Costureira custa ${R2(B.porCostureira)}/mês. Na 2.0, com ${M.prod20.toLocaleString('pt-BR')} unidades por costureira, a costura sai ${R4(B.costura20)} por saco. Em janeiro, com 40 costureiras na 2.0 e quase sem bags, o custo delas vai todo para a 2.0; as demais continuam no big bag.</p></div>
  <div class="card"><h2>Regras para jan–mar/2027</h2><div class="f">
    <div><label>Usar meta de produtividade no big bag?</label><select data-p="mo|usarMeta"><option value="true"${M.usarMeta ? ' selected' : ''}>Sim – preço pela meta</option><option value="false"${!M.usarMeta ? ' selected' : ''}>Não – custo real da folha</option></select></div>
    <div><label>Meta: travado no máximo (R$/bag)</label>${pin('mo|metaTravado', M.metaTravado, 0, '0.5')}</div>
    <div><label>2.0 Mercado Livre (R$/saco, fixo)</label>${pin('mo|mo20', M.mo20, 0, '0.01')}</div>
    <div><label>Setup da impressão (horas por pedido)</label>${pin('mo|setupHoras', M.setupHoras, 0, '0.5')}</div>
    <div><label>Setup vale para pedidos até (sacos)</label>${pin('mo|setupLimite', M.setupLimite, 0, '1000')}</div>
    <div><label>Horas da equipe de impressão por mês</label>${pin('mo|horasMes', M.horasMes, 0, '1')}</div></div>
    <p class="hint">Big bag: o travado básico vai para a meta e todos os outros modelos caem na mesma proporção (${M.usarMeta ? pc(1 - (moBigBag({ travado: true }, P).total / moBigBagReal({ travado: true }, P).total), 1) : '0%'}); nenhum bag passa da meta. A diferença para o custo real é o ganho de produtividade que a fábrica precisa entregar enquanto as costureiras estão na 2.0. Setup: ${M.setupHoras} h × ${R2(B.impressaoHora)}/h da equipe de impressão, mais o rateio dos indiretos, dividido pelo tamanho do pedido.</p></div>
  <p class="noprint"><button class="btn g" id="moReset">Voltar aos valores da folha de novembro</button></p>
  </div></div>`;
}


// ---------- Yzidro: preço do estoque e últimas compras ----------
const YZ = 'MCP Yzidro ERP';
let mcpNS = null, mcpState = 'carregando';
const TEC_SAC = {
  'Laminado Branco': { 35: 552, 40: 2003, 45: 140, 50: 105, 55: 167, 60: 128, 65: 165, 70: 169, 75: 328, 80: 415, 90: 2453, 94: 557, 100: 2361 },
  'Convencional Branco': { 35: 1407, 40: 2084, 45: 213, 50: 2, 55: 129, 60: 7, 65: 104, 70: 182, 75: 2363, 80: 278, 90: 203, 95: 438, 100: 1749 },
  'Laminado Transparente': { 45: 2070, 50: 1817, 55: 1667, 60: 1668, 65: 2655, 75: 2240 },
  'Convencional Transparente': { 45: 1729, 50: 205, 55: 2657, 60: 207, 65: 1666, 70: 290, 75: 1573 },
  'Laminado Carijó': { 60: 953, 65: 703 }
};
function yzSugestao(it) {
  if (it.grupo === 'tecidoSac') return (TEC_SAC[S.sac.tecido] || {})[Math.round(+S.sac.largura)] || '';
  if (it.grupo === 'tecidoBag') {
    const b = S.bag, L = Math.round(+b.largura * 100), C = Math.round(+b.comprimento * 100), g = +b.gramatura;
    const tub = !b.travado && L === C;
    if (tub && L === 90) return g >= 185 ? 358 : 347;
    if (tub && L === 94) return 348;
    if (!tub && L + 10 <= 100) return g >= 185 ? 360 : 349;
    if (!tub && L + 10 <= 115 && g >= 185) return 686;
    return '';
  }
  if (it.grupo === 'tecidoFundo' || it.grupo === 'tecidoTampa') {   // fundo e tampa: tecido plano de largura >= L + 10 cm
    const b = S.bag, L = Math.round(+b.largura * 100), g = +(it.grupo === 'tecidoFundo' ? b.gramFundo : b.gramTampa) || +b.gramatura;
    if (L + 10 <= 100) return g >= 185 ? 360 : 349;
    if (L + 10 <= 105 && g >= 185) return 686;
    return '';
  }
  if (it.grupo === 'valvula') return /^Saia/.test(it.desc) ? 707 : 165;
  if (it.grupo === 'alca') return 669;
  if (it.grupo === 'cadarco') return 883;
  return '';
}
S.yz = S.yz || {}; S.yzCod = S.yzCod || {};
const yzCod = it => (S.yzCod[it.key] !== undefined ? S.yzCod[it.key] : yzSugestao(it));
function yzBar() {
  const msg = { carregando: 'Conectando ao Yzidro…', ok: 'Preço 2026 = o maior entre o custo do estoque (DON CASCO) e o preço da última compra (reposição), lidos da base de estoque da aba Estoque (Yzidro, refeita a cada 30 minutos). Estoque zerado: vale a última compra.', sem: 'O Yzidro não respondeu: os preços abaixo são os digitados.' }[mcpState] || '';
  return `<div class="noprint" style="display:flex;flex-wrap:wrap;gap:8px;align-items:center;margin-bottom:8px"><button class="btn g" id="yzAll" ${!BASE.mapa ? 'disabled' : ''}>Reaplicar preços da base</button><span class="hint" style="margin:0">${esc(msg)}</span></div>`;
}
function yzCell(it) {
  const cod = yzCod(it), d = S.yz[it.key];
  if (!['tecidoSac', 'tecidoBag', 'tecidoFundo', 'tecidoTampa', 'valvula', 'alca', 'cadarco', 'liner', 'tinta', 'outros'].includes(it.grupo)) return '';
  let info = '';
  if (d && d.cod == cod) {
    if (d.erro) info = `<span class="bad">${esc(d.erro)}</span>`;
    else if (d.carregando) info = 'buscando no Yzidro…';
    else {
      const nfU = d.compras && d.compras[0] ? 'NF ' + esc(d.compras[0].nf) : '';
      const est = d.saldo > 0
        ? (d.fonte === 'reposicao' ? `Estoque ${N4(d.saldo).replace(/,?0+$/, '')} a ${R4(d.custo)} · <span class="ok"><b>usado o preço de reposição ${R4(d.rep)} (${nfU})</b>, mais alto que o estoque</span>` : `<span class="ok">Estoque ${N4(d.saldo).replace(/,?0+$/, '')} a ${R4(d.custo)} (usado no preço 2026)</span>`)
        : `<span class="bad"><b>Estoque zerado no Yzidro</b></span>${d.rep ? ` – <span class="ok">usado o preço da última compra ${R4(d.rep)} (${nfU})</span>` : ' – mantido o preço digitado'}`;
      const ult = (d.compras || []).slice(0, 4).map(c => `NF ${esc(c.nf)}: ${R4(c.unit)}${c.semCredito ? ' <span class="bad">(sem crédito de ICMS/PIS/Cofins)</span>' : ` (ICMS ${pc(c.icms, 1)}, PIS/Cofins ${pc(c.pc, 2)})`}`).join(' · ');
      const vari = d.compras && d.compras.length && d.saldo > 0 ? ` · estoque × última compra: ${(d.custo / d.compras[0].unit - 1 > 0 ? '+' : '') + pc(d.custo / d.compras[0].unit - 1)}` : '';
      info = `${esc(d.nome || '')}${d.base ? ` <span class="hint">(base de estoque de ${esc(new Date(d.em).toLocaleString('pt-BR', { day: '2-digit', month: '2-digit', hour: '2-digit', minute: '2-digit' }))})</span>` : ''}<br>${est}${vari}${ult ? '<br>Últimas entradas: ' + ult : '<br>Sem entradas nos últimos 6 meses'}`;
    }
  }
  const C = catBase(), grs = GR_MAT[it.grupo] || MAT_GRUPOS;
  let lista = '';
  if (BASE.itens || BASE.carregando || mcpState === 'ok') {
    const k = esc(it.key), its = C && C.itens ? C.itens.filter(x => grs.includes(x.grupo)) : [];
    const st = !C ? 'carregando a base de estoque…' : C.carregando && !C.itens.length ? `carregando a base de estoque…` : C.erro && !C.itens.length ? `<span class="bad">A base de estoque não carregou: ${esc(C.erro)}</span> <a href="#estoque">abrir a aba Estoque</a>` : '';
    lista = `<div style="display:flex;gap:6px;flex-wrap:wrap;align-items:center;margin-top:4px">${its.length ? `<input type="text" data-yzf="${k}" value="${esc(FILT[it.key] || '')}" placeholder="filtrar (ex.: 55 LAM)" style="width:140px;min-height:32px;padding:2px 6px;font-size:13px;margin:0">${selectLista(its, cod, `data-yzsel="${k}"`, FILT[it.key])}` : ''}</div>${st ? `<div>${st}</div>` : ''}`;
    const n = YZN[it.key] || {};
    const res = n.carregando ? 'procurando…' : n.erro ? `<span class="bad">${esc(n.erro)}</span>` : n.itens ? (n.itens.length ? n.itens.map(x => `<button class="btn g" data-yzuse="${k}|${x.id}" style="min-height:26px;padding:1px 8px;font-size:12px;margin:2px 4px 2px 0">${esc(optLabel(x))}</button>`).join('') : 'nada encontrado com esse nome') : '';
    lista += `<details style="margin-top:4px"${n.q ? ' open' : ''}><summary>Não achou na lista? Procure pelo nome na base ou digite o código</summary><div style="display:flex;gap:6px;flex-wrap:wrap;align-items:center;margin-top:4px"><input type="text" data-yzn="${k}" value="${esc(n.q || '')}" placeholder="parte do nome (ex.: LAMINADO 55)" style="width:200px;min-height:32px;padding:2px 6px;font-size:13px;margin:0"><button class="btn g" data-yznb="${k}" style="min-height:30px;padding:1px 10px;font-size:12px">Procurar</button><input type="number" data-yzc="${k}" value="${esc(YZC[it.key] != null ? YZC[it.key] : (S.yzCod[it.key] !== undefined && S.yzCod[it.key] !== '' ? S.yzCod[it.key] : ''))}" placeholder="código" style="width:90px;min-height:32px;padding:2px 6px;font-size:13px;margin:0" aria-label="Código do item no Yzidro"><button class="btn g" data-yzcok="${k}" style="min-height:30px;padding:1px 10px;font-size:12px">Usar código</button></div><div>${res}</div></details>`;
  }
  return `<div class="hint" style="margin-top:4px">Item do Yzidro: <b>${cod ? 'cód. ' + esc(cod) : 'não escolhido'}</b> <button class="btn g" data-yzb="${esc(it.key)}" style="min-height:28px;padding:1px 8px;font-size:12px" ${!cod ? 'disabled' : ''}>Atualizar</button>${lista}<div>${info}</div></div>`;
}
const pl = res => { let p = res && res.payload; if (typeof p === 'string') { try { p = JSON.parse(p); } catch (e) {} } return p || {}; };
const num = v => +(v && v.valor !== undefined ? v.valor : v) || 0;
const erroTxt = e => 'Falha ao consultar o Yzidro: ' + ((e && e.message) || String(e || ''));
// Preço do item: vem da base de estoque pré-carregada (aba Estoque). Só consulta o Yzidro ao vivo
// quando a pessoa escolhe um código que não está na base.
function yzBuscar(key, cod, auto) {
  if (!cod) return;
  const x = BASE.mapa && BASE.mapa.get(+cod);
  if (x) { aplicarDaBase(key, x); render(); return; }
  if (auto) return;
  return yzBuscarAoVivo(key, cod, auto);
}
function aplicarDaBase(key, x) {
  const custo = x.saldo > 0 && x.valor > 0 ? x.valor / x.saldo : 0, compras = x.compras || [], rep = compras.length ? compras[0].unit : 0;
  const usado = Math.max(custo, rep), fonte = !usado ? '' : rep > custo ? 'reposicao' : 'estoque';
  S.yz[key] = { cod: x.id, nome: x.nome, saldo: x.saldo, custo, rep, usado, fonte, compras, em: BASE.em, base: true };
  if (usado > 0) S.over26[key] = +usado.toFixed(4);
}
async function yzBuscarAoVivo(key, cod, auto) {
  const pr = auto ? 2 : 0;
  if (!mcpNS || !cod) return;
  S.yz[key] = { cod, carregando: true }; render();
  try {
    const it = await pzApi('item', { cod: +cod });
    const saldo = +it.saldo || 0, valor = +it.valor || 0, nome = it.nome || '';
    const compras = (it.compras || []).filter(c => c.q > 0).sort((a, b) => b.id - a.id);
    const custo = saldo > 0 ? valor / saldo : 0, rep = compras.length ? compras[0].unit : 0;
    const usado = Math.max(custo, rep), fonte = !usado ? '' : rep > custo ? 'reposicao' : 'estoque';
    S.yz[key] = { cod, nome, saldo, custo, rep, usado, fonte, compras, em: Date.now() };
    if (usado > 0) S.over26[key] = +usado.toFixed(4);
  } catch (err) { S.yz[key] = { cod, erro: erroTxt(err) }; }
  render();
}
function yzProcurar(key, q) {
  if (!q || q.trim().length < 2) { YZN[key] = { q, erro: 'Digite pelo menos 2 letras.' }; render(); return; }
  if (!BASE.itens) { YZN[key] = { q, erro: 'A base de estoque ainda está carregando.' }; render(); return; }
  const w = q.trim().toUpperCase().split(/\s+/);
  YZN[key] = { q, itens: BASE.itens.filter(x => w.every(p => x.nome.toUpperCase().includes(p) || String(x.id) === p)).slice(0, 30) };
  render();
}
function yzTodos(auto) {
  if (!BASE.mapa) return;
  const r = calcular(S, P); let mudou = false;
  for (const it of r.bom.itens) {
    const cod = yzCod(it); if (!cod) continue;
    const d = S.yz[it.key], x = BASE.mapa.get(+cod);
    if (!x) continue;
    if (auto && d && d.cod == cod && d.base && d.em === BASE.em) continue;
    aplicarDaBase(it.key, x); mudou = true;
  }
  if (mudou) render();
}
mcpNS = { sistema: true }; mcpState = 'ok';
setTimeout(carregarBase, 0);   // depois de o script inteiro carregar




// ---------- Base de estoque (aba Estoque): carregada do Yzidro uma vez por dia ----------
// Guarda saldo, custo do estoque e as últimas entradas (NF, preço, ICMS, PIS/Cofins) de todos os materiais.
// Fica salva para a equipe (db do artifact) e no navegador; a calculadora só lê daqui.
const diaSP = () => new Intl.DateTimeFormat('en-CA', { timeZone: 'America/Sao_Paulo' }).format(new Date());
const slugG = g => g.normalize('NFD').replace(/[̀-ͯ]/g, '').replace(/[^A-Za-z0-9]/g, '_');
let dbBase = null;
function catBase() { if (!BASE.itens && !BASE.carregando && !BASE.erro) return null; return { itens: BASE.itens || [], carregando: BASE.carregando, erro: BASE.erro }; }
function montarBase(itens, em, dia) {
  itens.sort((a, b) => a.nome.localeCompare(b.nome, 'pt-BR'));
  BASE.itens = itens; BASE.mapa = new Map(itens.map(x => [x.id, x])); BASE.em = em; BASE.dia = dia;
}
const comPrazo = (pr, ms, oque) => Promise.race([pr, new Promise((_, nao) => setTimeout(() => nao(new Error(oque + ' demorou mais de ' + ms / 1000 + ' s')), ms))]);
const LOGB = [];
function logBase(t) { LOGB.unshift(new Date().toLocaleTimeString('pt-BR') + ' · ' + t); LOGB.length = Math.min(LOGB.length, 40); }
const msgErro = e => (e && e.code && e.code !== 'tool_error' && e.code !== 'timeout' ? erroTxt(e) + ' ' : '') + ((e && e.message) || String(e || '')).slice(0, 300);
async function carregarBase() {
  BASE.carregando = true; BASE.passo = 'lendo a base'; render(); if (rotaAtual() === 'estoque') renderEst();
  try {
    const b = await comPrazo(pzApi('base'), 60000, 'montar a base');
    if (b && b.itens && b.itens.length) { montarBase(b.itens, b.em, b.dia); BASE.fonte = b.fonte || ''; LS('dbp27.base.v1', b); logBase(`base do Yzidro: ${b.itens.length} itens`); yzTodos(true); }
    else BASE.erro = 'O Yzidro não devolveu nenhum item.';
  } catch (e) {
    logBase('não consegui montar a base: ' + msgErro(e));
    const l = LS('dbp27.base.v1');
    if (l && l.itens && l.itens.length) { montarBase(l.itens, l.em, l.dia); BASE.erro = 'O Yzidro não respondeu; usando a última base guardada neste navegador. ' + msgErro(e); yzTodos(true); }
    else BASE.erro = 'Não consegui montar a base de estoque: ' + msgErro(e);
  }
  BASE.carregando = false; render(); if (rotaAtual() === 'estoque') renderEst();
}
async function atualizarBase(manual) {
  if (BASE.atualizando) return;
  const tela = () => { try { render(); } catch (e) {} if (rotaAtual() === 'estoque') renderEst(); };
  BASE.atualizando = true; BASE.erro = ''; BASE.falhas = []; BASE.passo = 'estoque e últimas compras';
  logBase('atualizando pelo Yzidro'); tela();
  try {
    const b = await comPrazo(pzApi('base', { nova: 1 }), 90000, 'refazer a base');
    if (b && b.itens && b.itens.length) { montarBase(b.itens, b.em, b.dia); BASE.fonte = b.fonte || ''; LS('dbp27.base.v1', b); logBase(`base refeita: ${b.itens.length} itens`); yzTodos(false); }
    else BASE.erro = 'O Yzidro não devolveu nenhum item.';
  } catch (e) { BASE.falhas.push(msgErro(e)); BASE.erro = 'A atualização falhou: ' + msgErro(e); logBase('ERRO: ' + msgErro(e)); }
  BASE.atualizando = false; BASE.carregando = false; BASE.passo = '';
  tela();
}
function rotaAtual() { return (location.hash || '#calculadora').slice(1); }
const ESTF = { q: '', g: '', so: '' };
function renderEst() {
  const el = document.getElementById('estout'); if (!el) return;
  const itens = BASE.itens || [];
  const w = ESTF.q.trim().toUpperCase().split(/\s+/).filter(Boolean);
  let l = itens.filter(x => (!ESTF.g || x.grupo === ESTF.g) && (!ESTF.so || (ESTF.so === 'pos' ? x.saldo > 0 : x.saldo <= 0)) && w.every(p => x.nome.toUpperCase().includes(p) || String(x.id) === p));
  const tot = l.length;
  const quando = BASE.em ? new Date(BASE.em).toLocaleString('pt-BR', { day: '2-digit', month: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit' }) : '—';
  const status = BASE.atualizando ? `<span class="ok">Atualizando pelo Yzidro: ${esc(BASE.passo || '')}…</span>` : BASE.erro ? `<span class="bad">${esc(BASE.erro)}</span>` : BASE.carregando ? 'carregando…' : BASE.dia === diaSP() ? '<span class="ok">Base de hoje.</span>' : BASE.em ? 'Base de outro dia (use o botão para refazer).' : '';
  const linhas = l.map(x => {
    const custo = x.saldo > 0 && x.valor > 0 ? x.valor / x.saldo : 0, c0 = (x.compras || [])[0], rep = c0 ? c0.unit : 0, usado = Math.max(custo, rep);
    const cred = c0 ? (c0.semCredito ? '<span class="bad">sem crédito</span>' : `ICMS ${pc(c0.icms, 1)} · PIS/Cofins ${pc(c0.pc, 2)}`) : '—';
    return `<tr><td>${x.id}</td><td style="text-align:left">${esc(x.nome)}<div class="hint">${esc(x.grupo)}</div></td><td>${x.saldo > 0 ? N4(x.saldo).replace(/,?0+$/, '') : '<span class="bad">zerado</span>'}</td><td>${custo ? R4(custo) : '—'}</td><td>${c0 ? R4(rep) + `<div class="hint">NF ${esc(c0.nf)}</div>` : '—'}</td><td><b>${usado ? R4(usado) : '—'}</b><div class="hint">${!usado ? '' : rep > custo ? 'reposição' : 'estoque'}</div></td><td>${cred}</td></tr>`;
  }).join('');
  el.innerHTML = `<div class="card"><h2>Base de estoque (DON CASCO)</h2>
    <p>Atualizada em <b>${esc(quando)}</b> · ${itens.length.toLocaleString('pt-BR')} itens · ${status}</p>
    <p class="hint">A base sai direto do Yzidro, com os materiais que têm saldo (custo do estoque) e as últimas compras de cada item nos últimos 2 meses, e é refeita no máximo a cada 30 minutos. A calculadora busca os itens e preços daqui. Preço usado = o maior entre o custo do estoque e a última compra (reposição).</p>
    <p class="noprint"><button class="btn" id="baseAtualizar" ${BASE.atualizando || mcpState !== 'ok' ? 'disabled' : ''}>Atualizar agora pelo Yzidro</button> <span class="hint">Para quando acabou de entrar uma nota no Yzidro e a base ainda não pegou.</span></p>
    ${BASE.falhas && BASE.falhas.length ? `<div class="warn"><b>O que deu erro na última atualização:</b><br>${BASE.falhas.slice(0, 8).map(esc).join('<br>')}</div>` : ''}
    <details class="noprint"><summary>Registro da carga (para conferir o que aconteceu)</summary><div class="hint" style="font-family:monospace;white-space:pre-wrap">${LOGB.map(esc).join('\n') || '—'}</div></details>
    <div class="f noprint" style="margin:8px 0">
      <div><label for="estQ">Procurar (nome ou código)</label><input id="estQ" type="text" value="${esc(ESTF.q)}" placeholder="ex.: LAMINADO 55"></div>
      <div><label for="estG">Grupo</label><select id="estG"><option value="">Todos</option>${MAT_GRUPOS.map(g => `<option${ESTF.g === g ? ' selected' : ''}>${esc(g)}</option>`).join('')}</select></div>
      <div><label for="estS">Saldo</label><select id="estS"><option value="">Todos</option><option value="pos"${ESTF.so === 'pos' ? ' selected' : ''}>Com estoque</option><option value="zero"${ESTF.so === 'zero' ? ' selected' : ''}>Zerado</option></select></div>
    </div>
    <p class="hint">${tot.toLocaleString('pt-BR')} itens na lista</p>
    <div style="overflow:auto"><table class="scroll"><thead><tr><th>Cód.</th><th style="text-align:left">Item</th><th>Saldo</th><th>Custo estoque</th><th>Última compra</th><th>Preço usado</th><th>Crédito na última NF</th></tr></thead><tbody>${linhas || '<tr><td colspan="7">Nenhum item.</td></tr>'}</tbody></table></div></div>`;
}
document.addEventListener('input', e => {
  const t = e.target;
  if (t.id === 'estQ') { ESTF.q = t.value; clearTimeout(window._eq); window._eq = setTimeout(() => { renderEst(); const n = document.getElementById('estQ'); if (n) { n.focus(); try { n.setSelectionRange(n.value.length, n.value.length); } catch (x) {} } }, 300); }
  if (t.id === 'estG') { ESTF.g = t.value; renderEst(); }
  if (t.id === 'estS') { ESTF.so = t.value; renderEst(); }
});

// ---------- Catálogo do Yzidro para escolher em lista ----------
const CAT = {};
const GR_MAT = { tecidoSac: ['TECIDOS', 'PROCOPIO', 'EMBRASA', 'ZARA'], tecidoBag: ['TECIDOS', 'PROCOPIO', 'EMBRASA', 'ZARA'], tecidoFundo: ['TECIDOS', 'PROCOPIO', 'EMBRASA', 'ZARA'], tecidoTampa: ['TECIDOS', 'PROCOPIO', 'EMBRASA', 'ZARA'], valvula: ['TECIDOS', 'PROCOPIO', 'EMBRASA', 'ZARA'], alca: ['ALÇA'], cadarco: ['ALÇA', 'GERAL', 'TECIDOS'], liner: ['LINER'], tinta: ['TINTA'], outros: ['LINHA', 'GERAL'] };
const MAT_GRUPOS = ['TECIDOS', 'PROCOPIO', 'EMBRASA', 'ZARA', 'ALÇA', 'LINER', 'LINHA', 'TINTA', 'GERAL'];
const FILT = {};
window.__dbg = { CAT: () => CAT, loadCat: (...a) => loadCat(...a) };
async function loadCat(nome, grupos) {
  if (CAT[nome] && (CAT[nome].carregando || (CAT[nome].itens && !CAT[nome].erro))) return;
  const C = CAT[nome] = { carregando: true, itens: [], faltam: grupos.length, erros: 0, parcial: false };
  try { C.itens = (await pzApi('catalogo', { grupos: grupos.join(',') })).itens || []; }
  catch (err) { C.erros++; C.erro = erroTxt(err); }
  C.carregando = false; C.faltam = 0;
  render();
}
const optLabel = x => `${x.nome} (cód. ${x.id}) · ${x.saldo > 0 ? 'estoque ' + N4(x.saldo).replace(/,?0+$/, '') : 'zerado'}`;
function selectLista(itens, sel, attr, filtro) {
  const f = (filtro || '').trim().toUpperCase().split(/\s+/).filter(Boolean);
  let l = f.length ? itens.filter(x => f.every(w => x.nome.toUpperCase().includes(w) || String(x.id) === w)) : itens;
  const atual = itens.find(x => x.id == sel);
  if (atual && !l.includes(atual)) l = [atual].concat(l);
  return `<select ${attr} style="min-height:32px;padding:2px 6px;font-size:13px;margin:2px 0;max-width:100%"><option value="">— escolha na lista (${l.length} itens) —</option>${l.map(x => `<option value="${x.id}"${x.id == sel ? ' selected' : ''}>${esc(optLabel(x))}</option>`).join('')}</select>`;
}

// ---------- Consumo real pelos apontamentos de produção ----------
const AP = { q: '' };
async function apProcurar() {
  const q = (document.getElementById('apQ') || {}).value || AP.q; AP.q = q;
  if (!mcpNS || !q || q.trim().length < 3) { AP.erro = 'Digite pelo menos 3 letras do nome do produto.'; render(); return; }
  Object.assign(AP, { carregando: 'Procurando o produto…', erro: '', lista: null, res: null }); render();
  try {
    AP.lista = (await pzApi('produtos', { q: q.trim() })).itens || [];
  } catch (err) { AP.erro = erroTxt(err); }
  AP.carregando = ''; render();
}
async function apConsumo(id, nome) {
  AP.sel = id; nome = String(nome || '').split(' (cód.')[0];
  Object.assign(AP, { carregando: 'Lendo as ordens de produção e os apontamentos…', erro: '', res: null, prodNome: nome }); render();
  try {
    const c = await pzApi('consumo', { id });
    if (!c.ops || !c.ops.length) { AP.erro = 'Nenhuma OP com produção apontada nos últimos 6 meses para este produto.'; AP.carregando = ''; render(); return; }
    const prodTot = +c.prodTot || 0;
    AP.res = { id, nome, prodTot, ops: c.ops, itens: c.itens || [] };
    if (!prodTot) AP.erro = 'As OPs encontradas não têm apontamento de produção com lote neste período.';
  } catch (err) { AP.erro = erroTxt(err); }
  AP.carregando = ''; render();
}
function apLista() {
  const g = S.tipo === 'bigbag' ? 'BIG BAG' : 'SACARIA', C = CAT[g];
  if (!C) { loadCat(g, [g]); return '<p class="hint">carregando a lista de produtos do Yzidro…</p>'; }
  if (C.carregando) return '<p class="hint">carregando a lista de produtos do Yzidro…</p>';
  if (C.erro) return `<p class="bad">${esc(C.erro)}</p><div style="display:flex;gap:8px;flex-wrap:wrap;align-items:end"><div style="flex:1 1 260px"><label for="apQ">Procurar pelo nome</label><input id="apQ" type="text" value="${esc(AP.q)}"></div><button class="btn" id="apBuscar">Procurar</button></div>`;
  const itens = C.itens.filter(x => !/^IMPRESSAO DE/.test(x.nome));
  return `<label>Produto acabado no Yzidro (${g === 'SACARIA' ? 'sacarias' : 'big bags'})</label><div style="display:flex;gap:6px;flex-wrap:wrap;align-items:center"><input id="apF" type="text" value="${esc(AP.f || '')}" placeholder="filtrar (ex.: 55X75 LAM)" style="width:180px;margin:0">${selectLista(itens, AP.res ? AP.res.id : AP.sel, 'id="apSel"', AP.f)}</div>${C.parcial ? `<p class="hint">A lista veio incompleta (limite de 500 itens do Yzidro). Se não achar o produto, procure pelo nome:</p><div style="display:flex;gap:8px;flex-wrap:wrap;align-items:end"><div style="flex:1 1 260px"><input id="apQ" type="text" value="${esc(AP.q)}" aria-label="Procurar pelo nome"></div><button class="btn" id="apBuscar">Procurar</button></div>` : ''}`;
}
function apCard(r) {
  if (mcpState !== 'ok') return '';
  const un = S.tipo === 'bigbag' ? 'bag' : 'saco';
  const tec = r.bom.itens.find(x => x.grupo === 'tecidoSac' || x.grupo === 'tecidoBag');
  let corpo = '';
  if (AP.carregando) corpo = `<p class="hint">${esc(AP.carregando)}</p>`;
  else if (AP.res && AP.res.prodTot) {
    const R = AP.res;
    corpo = `<p><b>${esc(R.nome)}</b> – ${R.ops.map(o => 'OP ' + esc(o.op) + ' (' + N4(o.qp).replace(/,?0+$/, '') + ')').join(', ')}: ${N4(R.prodTot).replace(/,?0+$/, '')} produzidos.</p>
      <table class="stack"><thead><tr><th>Item consumido (com lote)</th><th>Total</th><th>Por ${un}</th><th>Na simulação</th></tr></thead><tbody>
      ${R.itens.map(x => { const por = x.q / R.prodTot; const sim = tec && /^TEC/i.test(x.nome) ? tec.qtd : null; return `<tr><td>${x.id} – ${esc(x.nome)}</td><td>${N4(x.q).replace(/,?0+$/, '')} ${esc(x.un)}</td><td><b>${N4(por)}</b> ${esc(x.un)}</td><td>${sim != null ? N4(sim) + ' kg <span class="' + (por > sim * 1.02 ? 'bad' : 'ok') + '">(' + ((por / sim - 1) > 0 ? '+' : '') + pc(por / sim - 1) + ' real × simulação)</span>' : '—'}</td></tr>`; }).join('')}</tbody></table>
      <p class="hint">Só aparecem os itens que a produção baixa com lote (tecidos, fios com lote). Consumo real acima da simulação = perda, sobra de corte ou gramatura maior: ajuste a gramatura ou as medidas para o custo ficar conservador.</p>`;
  } else if (AP.lista) corpo = AP.lista.length ? `<div>${AP.lista.map(x => `<div style="display:flex;gap:6px;align-items:center;flex-wrap:wrap;padding:3px 0"><button class="btn g" data-apuse="${x.id}" data-apnome="${esc(x.nome)}" style="min-height:30px;padding:2px 10px;font-size:13px">Ver consumo</button><span>${x.id} – ${esc(x.nome)}</span></div>`).join('')}</div>` : '<p class="hint">Nenhum produto com esse nome.</p>';
  return `<div class="card"><h2>Consumo real nos apontamentos de produção</h2>
    ${apLista()}
    ${AP.erro ? `<p class="bad">${esc(AP.erro)}</p>` : ''}${corpo}</div>`;
}

// ---------- abas ----------
function route() {
  const h = (location.hash || '#calculadora').slice(1);
  const v = ['calculadora', 'ficha', 'nf', 'mo', 'estoque', 'parametros', 'metodologia'].includes(h) ? h : 'calculadora';
  document.body.classList.toggle('rota-ficha', v === 'ficha');
  if (v === 'ficha') renderFicha();
  guardarTela();
  $$('main > section').forEach(s => s.hidden = s.id !== 'v-' + v);
  $$('nav a').forEach(a => a.classList.toggle('on', a.dataset.t === v));
  if (v === 'parametros') renderPar();
  if (v === 'nf') renderNF();
  if (v === 'mo') renderMO();
  if (v === 'estoque') renderEst();
}
// ---------- Volta como você deixou: aba, rolagem e blocos abertos ----------
let telaPronta = false;
function guardarTela() {
  if (!telaPronta) return;
  LS(KT, { aba: rotaAtual(), y: Math.round(window.scrollY || 0), abertos: $$('details[id]').filter(d => d.open).map(d => d.id) });
}
function voltarTela() {
  const t = LS(KT) || {};
  if (!location.hash && t.aba && t.aba !== 'calculadora') history.replaceState(null, '', '#' + t.aba);
  (t.abertos || []).forEach(id => { const d = document.getElementById(id); if (d) d.open = true; });
  return t;
}
const telaSalva = voltarTela();
window.addEventListener('hashchange', route);
fillSelects(); toDom(); render(); route();
requestAnimationFrame(() => { if (telaSalva.y) window.scrollTo(0, telaSalva.y); telaPronta = true; });
let rolT = null;
window.addEventListener('scroll', () => { clearTimeout(rolT); rolT = setTimeout(guardarTela, 250); }, { passive: true });
document.addEventListener('toggle', e => { if (e.target.tagName === 'DETAILS') guardarTela(); }, true);

// ---------- Ficha técnica do cliente (Big Bag) ----------
// Lê o PDF (texto; se for escaneado, a imagem das páginas) ou a foto e pede ao Claude
// para traduzir a ficha nos campos do bag. Sem o Claude disponível, usa um leitor simples do texto.
let sampleNS;
const b64 = blob => new Promise((ok, falha) => { const r = new FileReader(); r.onload = () => ok(String(r.result).split(',')[1] || ''); r.onerror = () => falha(new Error('não consegui ler a imagem')); r.readAsDataURL(blob); });
if (PZ.ia) sampleNS = {
  limits: async () => ({ images: true }),
  json: async (prompt, opts) => {
    const imagens = [];
    for (const im of (opts && opts.images) || []) imagens.push({ mime: /png|webp/.test(im.type) ? im.type : 'image/jpeg', b64: await b64(im) });
    return (await pzApi('ficha', {}, { prompt, imagens })).ficha;
  }
};
const fichaSt = (h) => { const el = document.getElementById('fichaSt'); if (el) el.innerHTML = h; };
async function lerPdf(buf) {
  const lib = globalThis.pdfjsLib;
  if (!lib) throw new Error('leitor de PDF não carregou');
  const doc = await lib.getDocument({ data: new Uint8Array(buf), isEvalSupported: false }).promise;
  let texto = '';
  const n = Math.min(doc.numPages, 8);
  for (let i = 1; i <= n; i++) {
    const pg = await doc.getPage(i), tc = await pg.getTextContent();
    let linha = '', y = null;
    tc.items.forEach(it => { const yy = it.transform ? Math.round(it.transform[5]) : y; if (y !== null && yy !== y) { texto += linha.trim() + '\n'; linha = ''; } y = yy; linha += it.str + (it.hasEOL ? ' ' : ''); });
    texto += linha.trim() + '\n\n';
  }
  const imagens = [];
  if (texto.replace(/\s/g, '').length < 300) {           // PDF escaneado: manda a imagem das primeiras páginas
    for (let i = 1; i <= Math.min(doc.numPages, 3); i++) {
      const pg = await doc.getPage(i), vp = pg.getViewport({ scale: 1.6 }), cv = document.createElement('canvas');
      cv.width = vp.width; cv.height = vp.height;
      await pg.render({ canvasContext: cv.getContext('2d'), viewport: vp }).promise;
      imagens.push(await new Promise(ok => cv.toBlob(ok, 'image/jpeg', 0.85)));
    }
  }
  return { texto, imagens };
}
const TEC_BAG = () => Object.keys(P.precos.tecidoBag), ALCAS = () => Object.keys(P.precos.alca);
function promptFicha(texto) {
  return `Você lê fichas técnicas de clientes de big bag (FIBC) para uma fábrica brasileira e devolve só JSON.
Traduza a ficha nos campos abaixo. Use null quando a ficha não disser e não der para estimar com segurança.
Campos:
- largura, comprimento, altura: metros (ex.: 90 cm -> 0.9). "Profundidade" = comprimento. Use a medida nominal, sem a tolerância.
- gramatura: g/m² do tecido do CORPO.
- gramFundo: g/m² do fundo/tampão inferior, se a ficha disser; senão null.
- tecidoFundo: tipo do tecido do fundo (mesmos valores de "tecido"), só se for diferente do corpo; senão "". Fundo e tampa são de tecido plano: um tecido convencional plano conta como "Convencional".
- tecidoTampa: tipo do tecido da tampa, só se for diferente do corpo; senão "".
- gramTampa: g/m² da tampa/tampão superior, se houver; senão null.
- tecido: um destes valores exatos: ${JSON.stringify(TEC_BAG())}. Tecido tubular/circular convencional -> "Convencional"; laminado/revestido -> "Laminado"; corpo plano/travado (com trava, baffle) convencional -> "Convencional Travado"; laminado travado -> "Laminado Travado".
- cor: cor do tecido do corpo (ex.: "Branco").
- travado: true se tiver travas internas (baffle) ou corpo plano em 4 painéis; tubular = false.
- tampa: true se tiver tampa ou tampão superior (painel no topo, com ou sem válvula). Se o topo for aberto com saia, false.
- valvSup: "" (sem), "Normal" ou "HB". Válvula de carga no topo. Use "HB" se a ficha disser tecido HB/leve de 105 a 120 g/m² ou similar; "Normal" se for outro tecido.
- valvInf: "" (sem), "Normal" ou "HB". Válvula de descarga no fundo (com flap).
- saia: "" (sem), "Normal" ou "HB". Saia/boca aberta no topo (sem tampa).
- alca: tonelagem da alça, um destes valores exatos: ${JSON.stringify(ALCAS())}. Escolha o mais próximo da resistência informada.
- corAlca: cor da alça, se a ficha disser (ex.: "Azul"); senão "".
- nAlcas: número de alças.
- metrosAlca: metros de fita de alça por bag = nº de alças × comprimento de cada alça; se as alças forem duplas/reforçadas 100%, multiplique por 2.
- cadarco: metros de cadarço por bag (some todos: válvula superior, inferior, flap, alça de segurança). Se a ficha só citar os cadarços sem comprimento, estime 1,0 m para cada amarração de válvula/flap e 0,3 m para alça de segurança, e marque "cadarco" em estimados.
- liner: true se tiver liner/saco interno. micra: espessura do liner em mm (ex.: 80 micras -> 0.08) ou null.
- impressao: texto curto da impressão (nº de cores, frente/verso, o que vai impresso), ou "" se não tiver.
- impFaces: nº de faces impressas (1 a 4) ou null.
- capKg: capacidade nominal / carga de trabalho (SWL) em kg, ou null.
- fator: fator de segurança no formato "5:1", "6:1"... ou null.
- empilha: nº de bags no empilhamento, ou null.
- vsDiam, vsAlt: diâmetro e altura da válvula superior em cm, ou null. viDiam, viAlt: o mesmo da válvula inferior.
- saiaAlt: altura da saia em cm, ou null.
- alcaLivre: altura livre do laço da alça em cm; alcaLarg: largura da fita da alça em cm; alcaFix: comprimento costurado no corpo em cm; null se não disser.
- alcaReforco, passador (passador/porta-lacre), portaDoc (porta-documento/envelope), uv (aditivo ultravioleta): true ou false.
- cliente: nome da empresa cliente, se aparecer.
- ref: identificação da ficha (número, revisão, data), curta.
- observacoes: lista curta (até 6) de exigências que mexem no custo e não cabem nos campos (fator de segurança, aditivo UV, laudos, embalagem/fardos, tinta grau alimentício, peso mínimo etc.).
- estimados: lista com os nomes dos campos que você estimou em vez de ler na ficha.
Responda só com o objeto JSON, sem texto em volta.
${texto ? '\nFICHA:\n' + texto.slice(0, 18000) : '\nA ficha está nas imagens anexas.'}`;
}
function fichaRegex(t) {
  const n = x => x == null ? null : +String(x).replace(',', '.');
  const cm = re => { const m = re.exec(t); return m ? n(m[1]) / 100 : null; };
  const o = { estimados: [], observacoes: [] };
  o.largura = cm(/Largura:?\s*([\d.,]+)\s*cm/i); o.comprimento = cm(/(?:Profundidade|Comprimento):?\s*([\d.,]+)\s*cm/i); o.altura = cm(/Altura:?\s*([\d.,]+)\s*cm/i);
  let m = /Tecido do Corpo[\s\S]{0,400}?(\d{2,3})\s*g\/m/i.exec(t) || /(\d{2,3})\s*g\/m/i.exec(t); o.gramatura = m ? +m[1] : null;
  m = /tamp[ãa]o inferior[\s\S]{0,80}?(\d{2,3})\s*g\/m/i.exec(t); o.gramFundo = m ? +m[1] : null;
  m = /tamp[ãa]o superior[\s\S]{0,80}?(\d{2,3})\s*g\/m/i.exec(t); o.gramTampa = m ? +m[1] : null;
  o.tampa = /tamp[ãa]o superior|tampa/i.test(t);
  const hb = /HB/.test(t);
  o.valvSup = /v[áa]lvula superior/i.test(t) ? (hb ? 'HB' : 'Normal') : '';
  o.valvInf = /v[áa]lvula inferior/i.test(t) ? (hb ? 'HB' : 'Normal') : '';
  o.saia = /saia/i.test(t) && !o.tampa ? 'Normal' : '';
  o.travado = /travad|baffle/i.test(t);
  o.tecido = /laminad/i.test(t) ? (o.travado ? 'Laminado Travado' : 'Laminado') : (o.travado ? 'Convencional Travado' : 'Convencional');
  m = /\bCor:\s*([A-Za-zÀ-ú]+)/i.exec(t); o.cor = m ? m[1] : null;
  m = /Al[çc]as\s*\(total\s*(\d+)\)/i.exec(t); o.nAlcas = m ? +m[1] : null;
  m = /(\d[.,]\d)\s*T\b/.exec(t); if (m) { const ton = n(m[1]); o.alca = ALCAS().filter(a => !/carij/.test(a)).sort((a, b) => Math.abs(+a - ton) - Math.abs(+b - ton))[0]; }
  m = /\d+\s*cm\s*x\s*(\d+)\s*cm/i.exec(t.slice(t.search(/Al[çc]as/i))); if (m && o.nAlcas) { o.metrosAlca = o.nAlcas * +m[1] / 100 * (/duplas/i.test(t) ? 2 : 1); }
  const cads = (t.match(/amarra[çc][ãa]o/gi) || []).length; if (cads) { o.cadarco = cads * 1 + (/al[çc]a de seguran/i.test(t) ? 0.3 : 0); o.estimados.push('cadarco'); }
  m = /N[úu]mero:?\s*(\S+)[\s\S]{0,200}?Revis[ãa]o:?\s*(\d+)/i.exec(t); o.ref = m ? `${m[1]} rev. ${m[2]}` : '';
  m = /(\d+[.,]?\d*)\s*(?:KG|kg)\b/.exec(t); 
  if (/UV|ultravioleta/i.test(t)) o.observacoes.push('Tecido aditivado contra UV');
  m = /Fator de Seguran[çc]a\s*([\d:x]+)/i.exec(t); if (m) o.observacoes.push('Fator de segurança ' + m[1]);
  if (/grau aliment/i.test(t)) o.observacoes.push('Tinta grau alimentício');
  if (/Frente e Verso/i.test(t)) { o.impressao = 'frente e verso'; o.impFaces = 2; }
  m = /(?:Capacidade|Carga de trabalho|SWL)[^\d]{0,40}(\d{1,2}\.?\d{3}|\d{3,4})\s*kg/i.exec(t); if (m) o.capKg = +m[1].replace('.', '');
  m = /Fator de Seguran[çc]a\D{0,10}(\d+)\s*:\s*1/i.exec(t); if (m) o.fator = m[1] + ':1';
  m = /Empilhamento\D{0,20}(\d+)/i.exec(t); if (m) o.empilha = +m[1];
  m = /v[áa]lvula superior[\s\S]{0,160}?(\d+)\s*cm\s*x\s*(\d+)\s*cm/i.exec(t); if (m) { o.vsDiam = +m[1]; o.vsAlt = +m[2]; }
  m = /v[áa]lvula inferior[\s\S]{0,160}?(\d+)\s*cm\s*x\s*(\d+)\s*cm/i.exec(t); if (m) { o.viDiam = +m[1]; o.viAlt = +m[2]; }
  m = /altura livre[\s\S]{0,30}?(\d+)\s*cm/i.exec(t); if (m) o.alcaLivre = +m[1];
  o.passador = /passador|porta.?lacre/i.test(t); o.portaDoc = /porta.?documento|envelope/i.test(t); o.uv = /\bUV\b|ultravioleta/i.test(t);
  return o;
}
const CAMPOS_FICHA = { tecido: 'tecido do corpo', tecidoFundo: 'tecido do fundo', tecidoTampa: 'tecido da tampa', cor: 'cor', corAlca: 'cor da alça', largura: 'largura', comprimento: 'comprimento', altura: 'altura', gramatura: 'gramatura do corpo', gramFundo: 'gramatura do fundo', gramTampa: 'gramatura da tampa', travado: 'travado', tampa: 'tampa', valvSup: 'válvula superior', valvInf: 'válvula inferior', saia: 'saia', alca: 'alça', nAlcas: 'nº de alças', metrosAlca: 'metros de alça', cadarco: 'cadarço', liner: 'liner', micra: 'micra do liner', impressao: 'impressão',
  capKg: 'capacidade', fator: 'fator de segurança', empilha: 'empilhamento', vsDiam: 'Ø da válvula superior', vsAlt: 'altura da válvula superior', viDiam: 'Ø da válvula inferior', viAlt: 'altura da válvula inferior',
  saiaAlt: 'altura da saia', alcaLivre: 'altura livre da alça', alcaLarg: 'largura da alça', alcaFix: 'costura da alça', alcaReforco: 'reforço das alças', passador: 'passador de lacre', portaDoc: 'porta-documento', uv: 'anti-UV', impFaces: 'faces impressas' };
function aplicarFicha(o, arquivo, via) {
  const b = S.bag, mudou = [];
  const ok = (k, v) => v !== null && v !== undefined && !(typeof v === 'number' && !isFinite(v));
  Object.keys(CAMPOS_FICHA).forEach(k => {
    let v = o[k];
    if (!ok(k, v)) return;
    if (['tecido', 'tecidoFundo', 'tecidoTampa'].includes(k) && v !== '' && !TEC_BAG().includes(v)) return;
    if (k === 'alca') { v = String(v); if (!ALCAS().includes(v)) return; }
    if (['valvSup', 'valvInf', 'saia'].includes(k) && !['', 'Normal', 'HB'].includes(v)) return;
    if (['largura', 'comprimento', 'altura'].includes(k) && (v <= 0 || v > 5)) return;
    if (['capKg', 'empilha', 'vsDiam', 'vsAlt', 'viDiam', 'viAlt', 'saiaAlt', 'alcaLivre', 'alcaLarg', 'alcaFix', 'impFaces'].includes(k) && !(+v > 0)) return;
    if (k === 'fator' && !/^\d+:1$/.test(String(v))) return;
    if (['alcaReforco', 'passador', 'portaDoc', 'uv'].includes(k) && typeof v !== 'boolean') return;
    b[k] = v; mudou.push(k);
  });
  if (o.liner === false) b.liner = false;
  S.ficha = { arquivo, via, ref: [o.cliente, o.ref].filter(Boolean).join(' – '), obs: (o.observacoes || []).slice(0, 8), estimados: (o.estimados || []).filter(k => CAMPOS_FICHA[k]), mudou, em: Date.now() };
  toDom(); render(); mostrarFicha();
}
function mostrarFicha() {
  const f = S.ficha; if (!f) { fichaSt(''); return; }
  fichaSt(`<div class="ficha-res"><b>Ficha aplicada:</b> ${esc(f.ref || f.arquivo || '')} <span class="hint">(${esc(f.arquivo || '')}${f.via === 'texto' ? ', leitura simples' : ''})</span><br>
    Preenchido: ${f.mudou.map(k => esc(CAMPOS_FICHA[k]) + (f.estimados.includes(k) ? ' <span class="bad">(estimado, confira)</span>' : '')).join(', ') || 'nada'}.
    ${f.obs.length ? `<br>Exigências da ficha que podem mexer no custo (lance em "Outros insumos" ou na margem): ${f.obs.map(esc).join('; ')}.` : ''}
    <br><button class="btn g" id="fichaLimpar" style="min-height:26px;padding:1px 8px;font-size:12px">Tirar a ficha do orçamento</button></div>`);
}
document.addEventListener('change', async e => {
  if (e.target.id !== 'fichaArq') return;
  const arq = e.target.files && e.target.files[0]; if (!arq) return;
  fichaSt('Lendo a ficha…');
  try {
    let texto = '', imagens = [];
    if (/pdf/i.test(arq.type) || /\.pdf$/i.test(arq.name)) ({ texto, imagens } = await lerPdf(await arq.arrayBuffer()));
    else imagens = [arq];
    let o = null, via = 'ia';
    if (sampleNS) {
      fichaSt('Lendo a ficha com a IA do sistema (alguns segundos)…');
      const lim = imagens.length ? await sampleNS.limits().catch(() => ({})) : {};
      const opts = { modelTier: 'default', cache: false };
      if (imagens.length && lim.images) opts.images = imagens;
      if (imagens.length && !lim.images && !texto.trim()) throw new Error('a IA não aceita imagens agora; envie a ficha em PDF com texto');
      try { o = await sampleNS.json(promptFicha(texto), opts); }
      catch (err) { if (err && err.code === 'not_granted') o = null; else throw err; }
    }
    if (!o) { if (!texto.trim()) throw new Error('não consegui ler o texto da ficha'); o = fichaRegex(texto); via = 'texto'; }
    if (typeof o === 'string') o = JSON.parse(o);
    aplicarFicha(o, arq.name, via);
  } catch (err) {
    fichaSt(`<span class="bad">Não consegui ler a ficha: ${esc((err && (err.message || err.code)) || String(err))}</span>`);
  }
  e.target.value = '';
});
document.addEventListener('click', e => { if (e.target.id === 'fichaLimpar') { delete S.ficha; mostrarFicha(); render(); } });
mostrarFicha();

// ---------- Guarda o último orçamento na conta (vale em qualquer computador ou no app) ----------
function estadoJSON() { const c = Object.assign({}, S); delete c.yz; delete c._em; return JSON.stringify(c); }
function agendarSalvar() {
  const j = estadoJSON();
  if (j === ultimoSalvo) return;
  // a mudança fica com a hora de agora no navegador, para não ser trocada por uma versão mais velha da conta ao voltar
  if (dbPronto) { S._em = Date.now(); LS(KS, S); }
  clearTimeout(salvarT);
  salvarT = setTimeout(async () => {
    const j2 = estadoJSON(); if (j2 === ultimoSalvo) return;
    S._em = Date.now(); LS(KS, S); LS('dbp27.params.v4', P);
    if (!dbPronto) { ultimoSalvo = j2; return; }
    try { await pzApi('estado', {}, { S: j2, P: JSON.stringify(P), em: S._em }); ultimoSalvo = j2; salvoEm = new Date(S._em); const el = document.getElementById('salvoSt'); if (el) el.textContent = salvoTxt(); }
    catch (e) { /* fica no navegador; tenta de novo na próxima mudança */ }
  }, 1500);
}
// Ao sair da tela (trocar de menu, fechar a aba), envia na hora o que ainda não foi salvo na conta
function salvarJa() {
  guardarTela();
  if (!dbPronto) return;
  const j = estadoJSON(); if (j === ultimoSalvo) return;
  clearTimeout(salvarT);
  S._em = S._em || Date.now(); LS(KS, S); LS('dbp27.params.v4', P);
  try {
    fetch(PZ.api + '?acao=estado' + (ANO === '2026' ? '&ano=2026' : ''), { method: 'POST', keepalive: true, credentials: 'same-origin', headers: { 'Content-Type': 'application/json', 'X-PZ-Token': PZ.token },
      body: JSON.stringify({ S: j, P: JSON.stringify(P), em: S._em }) }).then(r => { if (r.ok) ultimoSalvo = j; }).catch(() => {});
  } catch (e) { /* fica no navegador */ }
}
window.addEventListener('pagehide', salvarJa);
document.addEventListener('visibilitychange', () => { if (document.visibilityState === 'hidden') salvarJa(); });
function salvoTxt() { return salvoEm ? `Orçamento salvo na sua conta às ${salvoEm.toLocaleTimeString('pt-BR', { hour: '2-digit', minute: '2-digit' })} de ${salvoEm.toLocaleDateString('pt-BR')}` : (dbPronto ? 'Orçamento salvo na sua conta' : 'Orçamento salvo neste navegador'); }
(async () => {
  try {
    const d = await pzApi('estado');
    if (d.existe) {
      if (d && d.S && (+d.em || 0) > (+S._em || 0)) {
        const yz = S.yz;
        S = Object.assign(baseState(), JSON.parse(d.S)); S.yz = yz || {}; S.yzCod = S.yzCod || {}; S._em = +d.em;
        if (d.P) { P = Object.assign(defaultParams(), JSON.parse(d.P)); if (!P.ufs || !P.ufs.SP) P.ufs = defaultParams().ufs; }
        LS(KS, S); LS('dbp27.params.v4', P);
        ultimoSalvo = estadoJSON(); salvoEm = new Date(+d.em);
        dbPronto = true;
        fillSelects(); toDom(); render(); mostrarFicha(); if (typeof renderNF === 'function') renderNF();
        return;
      }
      salvoEm = d && d.em ? new Date(+d.em) : null;
    }
    dbPronto = true; ultimoSalvo = '';
    agendarSalvar();
  } catch (e) { /* sem conta/db: continua só no navegador */ }
})();
}

