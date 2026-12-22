// ===== Motor de cálculo – Precificação 2027 (Dom Bag / Don Casco) =====
// Todas as alíquotas em decimal. Nenhum arredondamento intermediário.

const UFS = ['AC','AL','AP','AM','BA','CE','DF','ES','GO','MA','MT','MS','MG','PA','PB','PR','PE','PI','RJ','RN','RS','RO','RR','SC','SP','SE','TO'];
const SUL_SUDESTE_12 = ['MG','PR','RJ','RS','SC'];

function defaultParams() {
  const ufs = {};
  UFS.forEach(u => {
    ufs[u] = {
      icmsVenda: u === 'SP' ? 0.12 : (SUL_SUDESTE_12.includes(u) ? 0.12 : 0.07), // saída de SP
      icmsCompra: u === 'SP' ? 0.18 : 0.12, // alíquota nominal: SP interna 18%; interestadual para SP 12%
      redBase: u === 'SP' ? 0.6667 : 1,     // % da base do ICMS (SP: redução art. 52 Anexo II RICMS-SP -> 12% efetivo)
      cbsNaBase: 'S',                 // regra do estado que cobra o ICMS do fornecedor
      confirmado: (u === 'SP' || u === 'PR')
    };
  });
  ufs['IMP'] = { icmsVenda: 0.04, icmsCompra: 0.04, redBase: 1, cbsNaBase: 'S', confirmado: false };
  return {
    cbs: 0.104, ibsUF: 0.0005, ibsMun: 0.0005,
    regraVendaCbsNaBase: 'S',     // ICMS da venda é de SP (origem) -> regra da Sefaz-SP
    creditaIcmsParcelaCbs: 'N',   // decisão da usuária: não credita o ICMS gerado pela CBS na base do fornecedor
    pisCofins: 0.0925,
    pisCofinsSemIcms: true,       // PIS/Cofins 2026 sem ICMS na base, na compra e na venda (fator 0,7986)
    preLanc: 'max',               // 'max' = maior dos dois (conservador); 'fornecedor' = fornecedor mantém a receita líquida; 'custo' = Dom Bag mantém o custo líquido
    minMOSacaria: 0.05,
    excedenteCusto: false,        // crédito de ICMS da compra acima do débito da venda vira custo? (só se a empresa acumular saldo credor)
    mo: {   // folha nov/2026 Dom Bag LTDA (Simples): quadro ativo × (1 + 32,82% de 13º, férias, FGTS e multa)
      setores: [
        { nome: 'Costura e análise (costureiras)', pessoas: 62, custo: 183824, tipo: 'costura', pBag: 1 },
        { nome: 'Corte', pessoas: 10, custo: 42589, tipo: 'direto', pBag: 0.5 },
        { nome: 'Impressão', pessoas: 3, custo: 16639, tipo: 'impressao', pBag: 0.5 },
        { nome: 'Prensa, abastecimento e aux. produção', pessoas: 8, custo: 27129, tipo: 'direto', pBag: 0.5 },
        { nome: 'Gestão de produção, manutenção e qualidade', pessoas: 8, custo: 53534, tipo: 'indireto', pBag: 0 },
        { nome: 'Expedição e logística', pessoas: 3, custo: 16178, tipo: 'indireto', pBag: 0 },
        { nome: 'Administrativo e comercial', pessoas: 14, custo: 63819, tipo: 'indireto', pBag: 0 }
      ],
      volBag: 19011, volSac: 1144086,   // média set–nov/2026 (OPs finalizadas no Yzidro)
      pctSacImpressa: 0.545,             // parte da sacaria com impressão (OPs de nov/2026)
      prod20: 7500,                      // 2.0: unidades por costureira por mês (jan/2027: 300 mil com 40 costureiras)
      fatorMedioBag: 1.4276,             // fator médio de etapas da produção de bags (nov/2026)
      pesos: { tampa: 0.15, valvSup: 0.10, valvInf: 0.15, saia: 0.10, liner: 0.29, travado: 0.71 },
      valvAuto: true,                    // máquina valvuladeira automática: valvulada custa como a etapa de impressão
      valvuladeira: 0.105, linerSac: 0.067, // R$/un da aba Custo Mão de Obra (não estão nessa folha)
      usarMeta: true, metaTravado: 14,   // meta de produtividade jan–mar/2027: travado básico no máximo R$ 14 e os demais bags na mesma proporção
      mo20: 1.00,                        // 2.0 Mercado Livre: mão de obra fixa por saco
      setupHoras: 3, setupLimite: 10000, horasMes: 193.6 // setup da impressão (horas da equipe de impressão) em pedidos até 10 mil sacos
    },
    ufs,
    precos: {
      tecidoSac: { 'Convencional Branco': 17, 'Convencional Transparente': 19, 'Laminado Branco': 18, 'Laminado Transparente': 20, 'Laminado Carijó': 20 },
      tecidoBag: { 'Convencional': 16.5, 'Laminado': 17, 'Convencional Travado': 17, 'Laminado Travado': 27, 'Gardelon': 49, 'Carijó Plano': 27, 'Carijó Tubular': 19, 'Convencional 94': 22, 'Carijó 240': 27 },
      alca: { '1.0': 0.70, '1.25': 0.85, '1.5': 0.99, '1.7': 1.10, '2.0': 1.30, '1.5 carijó': 1.22, '1.7 carijó': 1.40 },
      valvula: { 'Normal': 17, 'HB': 25 },
      tintaPorCor: 0.05, cadarcoM: 0.15
    },
    precos2027: {},  // overrides "grupo|item" -> preço 2027 com ICMS
    moSac: {
      'Corte e Costura': 0.008625, 'Flexo': 0.0345625, 'Carimbadeira': 0.0606390625, 'Valvuladeira': 0.1270625, 'Liner': 0.075625,
      'Carimbadeira + Valvuladeira': 0.1656390625, 'Flexo + Valvuladeira': 0.1395625, 'Flexo + Liner': 0.1015625,
      'Carimbadeira + Liner': 0.1940625, 'Flexo + Valvuladeira + Liner': 0.2065625, 'Carimbadeira + Valvuladeira + Liner': 0.2326390625
    }
  };
}

// ---------- COMPRA ----------
// fator 2026: custo líquido / preço com ICMS+PIS/Cofins
function fator2026(i, P) { return 1 - i - P.pisCofins * (P.pisCofinsSemIcms ? (1 - i) : 1); }
// valor sem ICMS (base CBS) de um preço "com ICMS" 2027
function valorSemIcms27(preco, i, a, c) { return preco * (1 - i) / (1 + i * a * c); }
// fator 2027: custo líquido / preço com ICMS (CBS por fora, crédito cheio da CBS)
function fator2027(i, a, c, credParcela) {
  return credParcela === 'S' ? (1 - i) / (1 + i * a * c) : (1 - i);
}
// preço 2027 "com ICMS" pré-lançado a partir do preço 2026
function preco27Equivalente(p26, i, a, c, P) {
  if (P.preLanc === 'max') return Math.max(preco27Equivalente(p26, i, a, c, Object.assign({}, P, { preLanc: 'custo' })), preco27Equivalente(p26, i, a, c, Object.assign({}, P, { preLanc: 'fornecedor' })));
  if (P.preLanc === 'custo') {
    return p26 * fator2026(i, P) / fator2027(i, a, c, P.creditaIcmsParcelaCbs);
  }
  // fornecedor mantém a receita líquida (sem ICMS e PIS/Cofins) dele
  const liqFornecedor = p26 * fator2026(i, P);           // = valor sem ICMS e sem PIS/Cofins de 2026
  return liqFornecedor * (1 + i * a * c) / (1 - i);       // v = liq ; P27 = v(1+iac)/(1-i)
}

// ---------- PRODUTO (lista de materiais) ----------
// ---------- MÃO DE OBRA AUTOMÁTICA ----------
function moBase(P) {
  const M = P.mo, S = M.setores;
  const sum = f => S.filter(f).reduce((a, x) => a + (+x.custo || 0), 0);
  const costura = sum(x => x.tipo === 'costura'), pessoasCost = S.filter(x => x.tipo === 'costura').reduce((a, x) => a + (+x.pessoas || 0), 0) || 1;
  const diretos = sum(x => x.tipo !== 'indireto'), indiretos = sum(x => x.tipo === 'indireto');
  const outrosBag = S.filter(x => x.tipo === 'direto' || x.tipo === 'impressao').reduce((a, x) => a + (+x.custo || 0) * (+x.pBag || 0), 0) / M.volBag;
  const baseSac = S.filter(x => x.tipo === 'direto').reduce((a, x) => a + (+x.custo || 0) * (1 - (+x.pBag || 0)), 0) / M.volSac;
  const impSac = S.filter(x => x.tipo === 'impressao').reduce((a, x) => a + (+x.custo || 0) * (1 - (+x.pBag || 0)), 0) / (M.volSac * M.pctSacImpressa);
  return { costura, porCostureira: costura / pessoasCost, costuraBagMedia: costura / M.volBag, outrosBag, baseSac, impSac,
           impressaoHora: S.filter(x => x.tipo === 'impressao').reduce((a, x) => a + (+x.custo || 0), 0) / (M.horasMes || 1),
           indPct: diretos ? indiretos / diretos : 0, costura20: (costura / pessoasCost) / M.prod20, diretos, indiretos };
}
function fatorBag(b, P) {
  const w = P.mo.pesos;
  return 1 + (b.tampa ? w.tampa : 0) + (b.valvSup ? w.valvSup : 0) + (b.valvInf ? w.valvInf : 0) + (b.saia ? w.saia : 0) + (b.liner ? w.liner : 0) + (b.travado ? w.travado : 0);
}
function moBigBagReal(b, P) {
  const B = moBase(P), f = fatorBag(b, P);
  const costura = B.costuraBagMedia * f / P.mo.fatorMedioBag, outros = B.outrosBag, ind = (costura + outros) * B.indPct;
  return { fator: f, costura, outros, ind, total: costura + outros + ind };
}
function moBigBag(b, P) {
  const r = moBigBagReal(b, P), M = P.mo;
  const lin = [['Costura e análise (fator de etapas ' + r.fator.toFixed(2).replace('.', ',') + ')', r.costura], ['Corte, impressão, prensa e abastecimento', r.outros], ['Gestão, manutenção, qualidade, expedição e administrativo', r.ind]];
  if (!M.usarMeta) return Object.assign(r, { real: r.total, linhas: lin });
  const ref = moBigBagReal({ travado: true }, P).total, k = ref > 0 ? Math.min(1, M.metaTravado / ref) : 1;
  const total = Math.min(r.total * k, M.metaTravado);
  lin.push(['Meta de produtividade (' + pc0(1 - total / r.total) + ' abaixo do custo atual da folha)', total - r.total]);
  return { fator: r.fator, costura: r.costura * total / r.total, outros: r.outros * total / r.total, ind: r.ind * total / r.total, total, real: r.total, k, linhas: lin };
}
function pc0(x) { return (x * 100).toFixed(1).replace('.', ',') + '%'; }
function moSacaria(s, P, qtd) {
  const B = moBase(P), M = P.mo, l = [];
  if (s.costura20) return { linhas: [['2.0 Mercado Livre: mão de obra fixa', M.mo20]], calc: M.mo20, total: M.mo20, minimo: false, fixo: true };
  l.push(['Corte, prensa e abastecimento', B.baseSac]);
  if (s.cores > 0) l.push(['Impressão', B.impSac]);
  if (s.valvulada) { const auto = M.valvAuto && !s.liner; l.push([auto ? 'Valvuladeira automática (mesmo custo da impressão)' : (s.liner ? 'Valvuladeira manual (com liner)' : 'Valvuladeira'), auto ? B.impSac : M.valvuladeira]); }
  if (s.liner) l.push(['Colocação do liner', M.linerSac]);
  const q = +qtd || 0, impS = M.setores.filter(x => x.tipo === 'impressao').reduce((a, x) => a + (+x.custo || 0), 0);
  if (s.cores > 0 && q > 0 && q <= M.setupLimite) l.push(['Setup da impressão (' + M.setupHoras + ' h ÷ ' + q.toLocaleString('pt-BR') + ' sacos)', impS / M.horasMes * M.setupHoras / q]);
  const dir = l.reduce((a, x) => a + x[1], 0), ind = dir * B.indPct;
  l.push(['Gestão, manutenção, qualidade, expedição e administrativo', ind]);
  const calc = dir + ind, total = Math.max(calc, P.minMOSacaria);
  return { linhas: l, calc, total, minimo: total > calc };
}
function bomSacaria(s, P, qtd) {
  const extra = s.valvulada ? (+s.valvula || 16) : 4; // valvulada: corte = comprimento + tamanho da válvula (13 a 17 cm)
  const peso = (s.largura / 100) * ((s.comprimento + extra) / 100) * (s.gramatura / 1000) * 2 * 1.02;
  const itens = [{ grupo: 'tecidoSac', item: s.tecido, desc: 'Tecido ' + s.tecido + ' (corte ' + (s.comprimento + extra) + ' cm' + (s.valvulada ? ', válvula ' + (+s.valvula || 16) + ' cm' : '') + ')', qtd: peso, un: 'kg', p26: P.precos.tecidoSac[s.tecido] ?? 0 }];
  if (s.cores > 0) itens.push({ grupo: 'tinta', item: 'Tinta', desc: 'Tinta (' + s.cores + ' cor/es)', qtd: s.cores, un: 'cor', p26: P.precos.tintaPorCor });
  if (s.liner) {
    itens.push({ grupo: 'liner', item: 'Liner sacaria', desc: 'Liner ' + s.micra + ' mm', qtd: s.largura * (s.comprimento + 4) * s.micra / 1000, un: 'kg', p26: s.precoLiner });
  }
  if (s.outros > 0) itens.push({ grupo: 'outros', item: 'Outros sacaria', desc: 'Outros insumos (fio, saco 1008, fitilho)', qtd: 1, un: 'R$', p26: s.outros });
  const moAuto = moSacaria(s, P, qtd);
  return { itens, peso, mo: s.moManual != null && s.moManual !== '' ? +s.moManual : moAuto.total, moAuto };
}

function bomBigBag(b, P) {
  const g = b.gramatura / 1000; // g/m² -> kg/m²
  const L = b.largura, C = b.comprimento, A = b.altura;
  const plano = b.travado || L !== C || b.corpoPlano;
  // fundo e tampa podem ter gramatura própria (ficha do cliente); em branco = a do corpo
  const gF = +b.gramFundo > 0 ? +b.gramFundo / 1000 : g, gT = +b.gramTampa > 0 ? +b.gramTampa / 1000 : g;
  const fundo = (L + 0.1) * (C + 0.1) * gF;
  const tampa = b.tampa ? (L + 0.1) * (C + 0.1) * gT : 0;
  const corpo = plano ? ((L + 0.1) * (A + 0.1) * 2 + (A + 0.1) * (C + 0.1) * 2) * g : L * (A + 0.1) * 4 * g;
  const trava = b.travado ? 0.6 * (A + 0.1) * 0.17 * 4 * 1.2 : 0;
  const vs = b.valvSup === 'Normal' ? 0.05 : b.valvSup === 'HB' ? 0.09 : 0;
  const vi = b.valvInf === 'Normal' ? 0.08 : b.valvInf === 'HB' ? 0.125 : 0;
  const saia = b.saia === 'Normal' ? (L * 4 + 0.05) * 0.068 : b.saia === 'HB' ? (L * 4 + 0.05) * 0.12 : 0;
  // Corpo, fundo e tampa são itens separados (como na composição do Yzidro): cada um pode ter tecido próprio.
  const tF = b.tecidoFundo || b.tecido, tT = b.tecidoTampa || b.tecido, pr = t => P.precos.tecidoBag[t] ?? 0;
  const itens = [{ grupo: 'tecidoBag', item: b.tecido, desc: 'Tecido do corpo – ' + b.tecido + (b.travado ? ' (com trava)' : ''), qtd: corpo + trava, un: 'kg', p26: pr(b.tecido) }];
  itens.push({ grupo: 'tecidoFundo', item: tF, desc: 'Tecido do fundo – ' + tF + ' (' + Math.round(gF * 1000) + ' g/m²)', qtd: fundo, un: 'kg', p26: pr(tF) });
  if (b.tampa) itens.push({ grupo: 'tecidoTampa', item: tT, desc: 'Tecido da tampa – ' + tT + ' (' + Math.round(gT * 1000) + ' g/m²)', qtd: tampa, un: 'kg', p26: pr(tT) });
  if (vs + vi + saia > 0) {
    if (vs) itens.push({ grupo: 'valvula', item: b.valvSup, desc: 'Válvula superior ' + b.valvSup, qtd: vs, un: 'kg', p26: P.precos.valvula[b.valvSup] });
    if (vi) itens.push({ grupo: 'valvula', item: b.valvInf, desc: 'Válvula inferior + flap ' + b.valvInf, qtd: vi, un: 'kg', p26: P.precos.valvula[b.valvInf] });
    if (saia) itens.push({ grupo: 'valvula', item: b.saia, desc: 'Saia ' + b.saia, qtd: saia, un: 'kg', p26: P.precos.valvula[b.saia] });
  }
  itens.push({ grupo: 'alca', item: b.alca, desc: 'Alça ' + b.alca, qtd: b.metrosAlca, un: 'm', p26: P.precos.alca[b.alca] ?? 0 });
  if (b.cadarco > 0) itens.push({ grupo: 'cadarco', item: 'Cadarço', desc: 'Cadarço', qtd: b.cadarco, un: 'm', p26: P.precos.cadarcoM });
  if (b.liner) itens.push({ grupo: 'liner', item: 'Liner big bag', desc: 'Liner ' + b.micra + ' mm', qtd: L * 2 * 100 * (A + 1.2) * 100 * b.micra / 1000, un: 'kg', p26: b.precoLiner });
  if (b.outros > 0) itens.push({ grupo: 'outros', item: 'Outros big bag', desc: 'Outros insumos (fio, etiqueta, embalagem)', qtd: 1, un: 'R$', p26: b.outros });
  const peso = fundo + tampa + corpo + trava + vs + vi + saia; // tecido (sem alça/liner)
  const moAuto = moBigBag(b, P);
  return { itens, peso, mo: b.mo != null && b.mo !== '' ? +b.mo : moAuto.total, moAuto };
}

// ---------- VENDA ----------
// L = valor sem impostos; retorna todas as parcelas
function tributosVenda(L, t) {
  if (t.y26) return tributos2026(L, t);
  // t: {i, a, cbs, ibsUF, ibsMun, p, b}
  const c = t.cbs + t.ibsUF + t.ibsMun;
  const CBS = L * t.cbs, IBSUF = L * t.ibsUF, IBSMun = L * t.ibsMun, CI = L * c;
  const ICMS = t.i * L * (1 + t.a * c + t.b * t.p) / (1 - t.i * (1 + t.b * t.p));
  const vProd = L + ICMS;           // valor do produto na NF (ICMS por dentro)
  const IPI = vProd * t.p;          // base IPI = valor da operação (com ICMS, sem CBS/IBS)
  const baseICMS = vProd + t.a * CI + t.b * IPI;
  const total = vProd + IPI + CI;
  return { L, CBS, IBSUF, IBSMun, CI, ICMS, IPI, vProd, baseICMS, baseIPI: vProd, baseCBS: L, total,
           prova: total - ICMS - CI - IPI - L, provaICMS: baseICMS * t.i - ICMS };
}
// 2026: ICMS e PIS/Cofins por dentro, sem CBS/IBS. t: {i, pc, semIcms, p, b}
// ICMS = i × (V + b·IPI); PIS/Cofins = pc × (V − ICMS) (sem ICMS na base) ou pc × V.
function den2026(t) { const q = 1 - t.i * (1 + t.b * t.p); return t.semIcms ? q * (1 - t.pc) : q - t.pc; }
function tributos2026(L, t) {
  const V = L / den2026(t);
  const IPI = V * t.p, baseICMS = V + t.b * IPI, ICMS = baseICMS * t.i;
  const basePC = t.semIcms ? V - ICMS : V, PC = basePC * t.pc;
  const total = V + IPI;
  return { L, CBS: 0, IBSUF: 0, IBSMun: 0, CI: 0, ICMS, PC, basePC, IPI, vProd: V, baseICMS, baseIPI: V, baseCBS: 0, total,
           prova: total - ICMS - PC - IPI - L, provaICMS: baseICMS * t.i - ICMS };
}
function fatores(t) {
  if (t.y26) return { nf: 1 / den2026(t), f: (1 + t.p) / den2026(t), c: 0 };
  const c = t.cbs + t.ibsUF + t.ibsMun;
  const nf = (1 + t.i * t.a * c) / (1 - t.i * (1 + t.b * t.p)); // vProd / L
  const f = nf * (1 + t.p) + c;                                   // total / L
  return { nf, f, c };
}

// ---------- PREÇO ----------
function calcular(st, P) {
  const uf = P.ufs[st.ufFornecedor];
  const iNom = st.icmsCompra != null && st.icmsCompra !== '' ? +st.icmsCompra : uf.icmsCompra;
  const red = st.redBaseCompra != null && st.redBaseCompra !== '' ? +st.redBaseCompra : (uf.redBase ?? 1);
  const iC = iNom * red; // ICMS efetivo sobre o valor
  const aC = (st.cbsBaseCompra || uf.cbsNaBase) === 'S' ? 1 : 0;
  const cC = P.cbs + P.ibsUF + P.ibsMun;
  const f26 = fator2026(iC, P), f27 = fator2027(iC, aC, cC, P.creditaIcmsParcelaCbs);

  // lista de materiais
  let bom;
  if (st.tipo === 'sacaria') bom = bomSacaria(st.sac, P, st.qtd);
  else if (st.tipo === 'bigbag') bom = bomBigBag(st.bag, P);
  else bom = { itens: [{ grupo: 'manual', item: 'manual', desc: st.man.desc || 'Custo de compra informado', qtd: 1, un: 'R$', p26: +st.man.p26 || 0 }], mo: +st.man.mo || 0, peso: 0 };

  let k26 = 0, k27 = 0, compra27 = 0, cbsCompra = 0, icmsDestCompra = 0, icmsCred = 0;
  bom.itens.forEach(it => {
    const key = it.grupo + '|' + it.item;
    if (st.over26 && st.over26[it.grupo + '|' + it.item] != null && st.over26[it.grupo + '|' + it.item] !== '') it.p26 = +st.over26[it.grupo + '|' + it.item];
    const ov = st.over && st.over[key] != null && st.over[key] !== '' ? +st.over[key] : (P.precos2027[key] != null && P.precos2027[key] !== '' ? +P.precos2027[key] : null);
    it.p27eq = preco27Equivalente(it.p26, iC, aC, cC, P);
    it.fmt27 = (st.fmt27 && st.fmt27[key]) || 'icms';
    it.in27 = ov;
    it.p27 = ov == null ? it.p27eq : it.fmt27 === 'liq' ? ov * (1 + iC * aC * cC) / (1 - iC) : ov; // líquido (sem ICMS e sem CBS) -> preço com ICMS
    it.liq27 = valorSemIcms27(it.p27, iC, aC, cC);
    it.key = key; it.override = ov != null;
    it.v26 = it.qtd * it.p26;
    it.v27 = it.qtd * it.p27;
    it.c26 = it.v26 * f26;
    it.c27 = it.v27 * f27;
    k26 += it.c26; k27 += it.c27; compra27 += it.v27;
    const v = valorSemIcms27(it.v27, iC, aC, cC);
    cbsCompra += v * cC; icmsDestCompra += it.v27 - v;
  });
  icmsCred = P.creditaIcmsParcelaCbs === 'S' ? icmsDestCompra : iC * compra27;
  const mo = bom.mo;
  const K26 = k26 + mo, K27 = k27 + mo;

  // venda
  const ufV = P.ufs[st.ufDestino];
  const zfm = st.tipoVenda !== 'normal';
  const i = st.icmsVenda != null && st.icmsVenda !== '' ? +st.icmsVenda : ufV.icmsVenda;
  const p = st.ipiModo === 'sem' ? 0 : (+st.ipiAliq || 0);
  const b = st.ipiModo === 'base' ? 1 : 0;
  const a = st.cbsBaseVenda === 'S' ? 1 : 0;
  const t = { i, a, cbs: zfm ? 0 : P.cbs, ibsUF: zfm ? 0 : P.ibsUF, ibsMun: zfm ? 0 : P.ibsMun, p, b };
  const F = fatores(t);
  const cf = (+st.comissao || 0) + (+st.frete || 0);
  if (st.ano === '2026') return calcular2026(st, P, { excedente: 0, iC, iNom, red, aC, cC, f26, f27, bom, mo, k26, k27, K26, K27, compra27, cbsCompra, icmsDestCompra, icmsCred }, { i, p, b, zfm, cf });

  // 2026
  const W26 = +st.imp26;
  let V26, lucro26;
  if (st.preco26 != null && st.preco26 !== '' && +st.preco26 > 0) {
    V26 = +st.preco26; lucro26 = V26 * (1 - W26 - cf) - K26;
  } else {
    const den = 1 - W26 - cf - (+st.margem26);
    V26 = den > 0 ? K26 / den : NaN; lucro26 = V26 * (+st.margem26);
  }
  const L26 = V26 * (1 - W26);
  const m26liq = lucro26 / L26, m26bruta = lucro26 / V26;

  // critérios 2027
  const buildCrit = Kc => {
  const crit = {
    liquida: { nome: 'Mesma % de margem sobre a receita líquida (sem impostos)', L: Kc / (1 - m26liq - cf * F.nf) },
    nota:    { nome: 'Mesma % de margem sobre o valor do produto na NF (ICMS dentro, sem CBS/IBS/IPI)', L: Kc / (1 - (m26bruta + cf) * F.nf) },
    reais:   { nome: 'Mesmo lucro em R$ por unidade de 2026', L: (Kc + lucro26) / (1 - cf * F.nf) },
    total:   { nome: 'Mesma % de 2026 sobre o preço total da NF (com CBS/IBS, sem IPI)', L: Kc / (1 - cf * F.nf - m26bruta * (F.nf + F.c * (zfm ? 0 : 1))) },
    manual:  { nome: 'Margem digitada (% sobre a receita líquida)', L: Kc / (1 - (+st.margemManual || 0) - cf * F.nf) },
    final:   { nome: 'Margem desejada (% do preço final, sem IPI)', L: Kc / (1 - cf * F.nf - (+st.margemFinal || 0) * (F.nf + F.c)) }
  };
  const cands = ['liquida', 'nota', 'reais', 'total'].map(k => [k, crit[k].L]).filter(x => x[1] > 0 && isFinite(x[1]));
  const allOk = cands.length === 4, best = cands.sort((a, b) => b[1] - a[1])[0];
  crit.conservador = { nome: 'Conservador: maior preço entre os 4 critérios acima', L: allOk ? best[1] : NaN, manda: best && best[0] };
  Object.values(crit).forEach(c => {
    if (!(c.L > 0) || !isFinite(c.L)) { c.erro = true; return; }
    c.tr = tributosVenda(c.L, t);
    c.comFrete = cf * c.tr.vProd;
    c.lucro = c.L - Kc - c.comFrete;
    c.mLiq = c.lucro / c.L; c.mNota = c.lucro / c.tr.vProd; c.mTotal = c.lucro / c.tr.total;
    c.var = c.tr.total / (V26 * (1 + t.p)) - 1;
  });
    return crit;
  };
  // crédito de ICMS da compra maior que o débito da venda (saldo credor)
  const icmsDeb = c => c.erro ? 0 : c.tr.ICMS;
  let crit = buildCrit(K27), excedente = 0;
  if (P.excedenteCusto) {
    for (let it = 0; it < 40; it++) {
      const c0 = crit[st.criterio] || crit.conservador;
      const ex = Math.max(0, icmsCred - icmsDeb(c0));
      if (Math.abs(ex - excedente) < 1e-9) break;
      excedente = ex; crit = buildCrit(K27 + excedente);
    }
  }
  const sel = crit[st.criterio] || crit.conservador;

  // cenários de IPI com o mesmo L
  const cen = {};
  if (!sel.erro) {
    [['sem', 0, 0], ['fora', p || +st.ipiAliq || 0, 0], ['base', p || +st.ipiAliq || 0, 1]].forEach(([k, pp, bb]) => {
      cen[k] = tributosVenda(sel.L, Object.assign({}, t, { p: pp, b: bb }));
    });
  }

  return { ano: '2027', kUso: k27 + excedente, KUso: K27 + excedente, excedente, iC, iNom, red, aC, cC, f26, f27, bom, mo, k26, k27, K26, K27, compra27, cbsCompra, icmsDestCompra, icmsCred,
           t, F, cf, i, zfm, W26, V26, lucro26, L26, m26liq, m26bruta, IPI26: V26 * p, crit, sel, cen };
}

// Mão de obra de 2026 da planilha "Cálculo Preço Sacaria e Bag 2026": valor fixo por modelo de bag
// e tabela de processos da sacaria (P.moSac).
const MO26_BAG = { CDB1: 6, CDB2: 7, CDB3: 7, CDB4: 6, CDB5: 7, CDB6: 7, Travado: 12 };
function modeloBag26(b) {
  if (b.travado) return 'Travado';
  if (b.tampa) return b.valvInf ? 'CDB6' : 'CDB5';
  if (b.saia) return b.valvInf ? 'CDB4' : 'CDB2';
  return b.valvInf ? 'CDB3' : 'CDB1';
}
function mo2026(st, P) {
  if (st.tipo === 'bigbag') {
    const b = st.bag;
    if (b.mo != null && b.mo !== '') return { total: +b.mo, linhas: [['Mão de obra digitada', +b.mo]] };
    const m = modeloBag26(b);
    return { total: MO26_BAG[m], linhas: [['Tabela 2026, modelo ' + m, MO26_BAG[m]]] };
  }
  if (st.tipo === 'sacaria') {
    const s = st.sac;
    if (s.moManual != null && s.moManual !== '') return { total: +s.moManual, linhas: [['Mão de obra digitada', +s.moManual]] };
    if (s.costura20) return { total: P.mo.mo20, linhas: [['2.0 Mercado Livre: valor fixo', P.mo.mo20]] };
    const T = P.moSac, partes = [s.cores > 0 ? 'Flexo' : '', s.valvulada ? 'Valvuladeira' : '', s.liner ? 'Liner' : ''].filter(Boolean);
    const chave = partes.length ? partes.join(' + ') : 'Corte e Costura';
    const v = T[chave] != null ? T[chave] : partes.reduce((a, k) => a + (T[k] || 0), 0);
    return { total: v, linhas: [['Tabela 2026: ' + chave, v]] };
  }
  return { total: base0(st), linhas: [] };
}
function base0(st) { return +((st.man || {}).mo) || 0; }

// Preço de 2026 como na planilha de 2026: impostos (ICMS + PIS/Cofins, com o ICMS na base do PIS/Cofins)
// como % do preço, e preço = (material × fator + mão de obra) ÷ (1 − impostos − margem − comissão − frete).
function calcular2026(st, P, base, v) {
  const pc = v.zfm ? 0 : P.pisCofins;
  const t = { y26: true, i: v.i, pc, semIcms: false, p: v.p, b: v.b, a: 0, cbs: 0, ibsUF: 0, ibsMun: 0 };
  const F = fatores(t), cf = v.cf;
  const f26 = 1 - base.iC - P.pisCofins;                    // compra 12%: 1 − 12% − 9,25% = 0,7875
  let k26 = 0, compra26 = 0;
  base.bom.itens.forEach(it => { it.c26 = it.v26 * f26; k26 += it.c26; compra26 += it.v26; });
  const moT = mo2026(st, P), mo = moT.total, K = k26 + mo;
  base.bom.mo26 = moT;
  const icmsCred26 = compra26 * base.iC, pcCred26 = compra26 * P.pisCofins;
  const crit = {
    final:  { nome: 'Margem desejada (% do preço sem IPI)', L: K / (1 - (cf + (+st.margemFinal || 0)) * F.nf) },
    manual: { nome: 'Margem digitada (% sobre a receita líquida)', L: K / (1 - (+st.margemManual || 0) - cf * F.nf) }
  };
  Object.values(crit).forEach(c => {
    if (!(c.L > 0) || !isFinite(c.L)) { c.erro = true; return; }
    c.tr = tributosVenda(c.L, t);
    c.comFrete = cf * c.tr.vProd;
    c.lucro = c.L - K - c.comFrete;
    c.mLiq = c.lucro / c.L; c.mNota = c.lucro / c.tr.vProd; c.mTotal = c.lucro / c.tr.total;
  });
  const sel = st.criterio === 'manual' ? crit.manual : crit.final;
  const cen = {};
  if (!sel.erro) [['sem', 0, 0], ['fora', v.p || +st.ipiAliq || 0, 0], ['base', v.p || +st.ipiAliq || 0, 1]].forEach(([k, pp, bb]) => {
    cen[k] = tributosVenda(sel.L, Object.assign({}, t, { p: pp, b: bb }));
  });
  return Object.assign({}, base, { ano: '2026', f26, k26, K26: K, mo, kUso: k26, KUso: K, impPct: v.i + pc, compra26, icmsCred26, pcCred26, t, F, cf, i: v.i, zfm: v.zfm, crit, sel, cen });
}

if (false) module.exports = { tributos2026, calcular2026, moBigBagReal, moBase, moBigBag, moSacaria, valorSemIcms27, defaultParams, calcular, tributosVenda, fatores, fator2027, preco27Equivalente, fator2026 };

