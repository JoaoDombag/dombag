// ══════════════════════════════════════════════════════════════
//  Precificação 2027 — monta o produto a partir do nome digitado
//  lerNomeProduto(texto, listas) lê frases como
//    "Big bag CDB6 90x90x150 laminado 190g bege, 4 alças azuis de 1 m 1,5 t,
//     tampa com válvula superior HB, liner 80 micras, impressão 1 cor azul"
//  e devolve só o que o texto diz: { tipo, qtd, bag:{...}, sac:{...} }.
//  Acessórios que o texto não cita voltam ao padrão (sem tampa, sem liner…),
//  porque o nome descreve o produto inteiro; medidas, gramatura e tonelagem
//  não citadas ficam como estão.
// ══════════════════════════════════════════════════════════════
(function () {
  const norm = t => String(t || '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();
  const num = s => {
    s = String(s).trim();
    if (/^\d{1,3}(\.\d{3})+$/.test(s)) s = s.replace(/\./g, '');   // 1.000 = mil
    return parseFloat(s.replace(',', '.'));
  };
  const CORES = ['transparente', 'branco', 'branca', 'brancas', 'brancos', 'bege', 'creme', 'palha', 'preto', 'preta', 'pretas', 'pretos',
    'marinho', 'azul', 'azuis', 'verde', 'verdes', 'amarelo', 'amarela', 'amarelas', 'amarelos', 'laranja', 'vermelho', 'vermelha', 'vermelhas',
    'rosa', 'roxo', 'roxa', 'lilas', 'cinza', 'prata', 'marrom', 'dourado', 'dourada', 'carijo'];
  const NOME_COR = { branca: 'Branco', brancas: 'Branco', brancos: 'Branco', branco: 'Branco', preta: 'Preto', pretas: 'Preto', pretos: 'Preto', preto: 'Preto',
    azuis: 'Azul', verdes: 'Verde', amarela: 'Amarelo', amarelas: 'Amarelo', amarelos: 'Amarelo', vermelha: 'Vermelho', vermelhas: 'Vermelho',
    roxa: 'Roxo', lilas: 'Lilás', dourada: 'Dourado', carijo: 'Carijó', marinho: 'Azul marinho' };
  const nomeCor = w => NOME_COR[w] || (w.charAt(0).toUpperCase() + w.slice(1));

  window.lerNomeProduto = function (texto, listas) {
    const orig = String(texto || ''), t = norm(orig);
    const out = { bag: {}, sac: {} };
    if (!t.trim()) return out;

    // Tipo
    if (/\bsac(o|os|aria|arias|aria)\b|\bsacaria/.test(t)) out.tipo = 'sacaria';
    else if (/\bbag\b|\bbags\b|big\s*bag|\bfibc\b|\bcdb\s*\d|\bbigbag/.test(t)) out.tipo = 'bigbag';
    const tipo = out.tipo || listas.tipoAtual;

    // Palavras com posição, para achar a cor que vem depois de "alça" ou "impressão"
    const palavras = [...t.matchAll(/[a-z0-9.,]+/g)].map(m => ({ w: m[0].replace(/[.,]+$/, ''), i: m.index }));
    const usadas = new Set();
    const corApos = (re, alcance) => {
      const k = palavras.findIndex(p => re.test(p.w));
      if (k < 0) return null;
      for (let j = k + 1; j <= k + alcance && j < palavras.length; j++) {
        if (/^(e|com|sem|tampa|saia|liner|valvula)$/.test(palavras[j].w)) break;
        if (CORES.includes(palavras[j].w)) { usadas.add(j); return nomeCor(palavras[j].w); }
      }
      return null;
    };
    const corAlca = corApos(/^alc(a|as)$/, 5);
    const semImp = /sem\s+impress/.test(t);
    const temImp = !semImp && /impress|impresso|estampad|\bcom logo|\blogo\b/.test(t);
    const corImp = temImp ? corApos(/^(impressao|impresso|impressa|estampado|estampada|logo)$/, 5) : null;
    let corTecido = null;
    palavras.forEach((p, j) => { if (!corTecido && !usadas.has(j) && CORES.includes(p.w)) corTecido = nomeCor(p.w); });

    // Medidas: 90x90x150, 0,9 x 0,9 x 1,5 m, 60x100 cm
    const md = /(\d+(?:[.,]\d+)?)\s*[x×*]\s*(\d+(?:[.,]\d+)?)(?:\s*[x×*]\s*(\d+(?:[.,]\d+)?))?/.exec(t);
    const gram = /(\d{2,3})\s*(?:g\/m2|g\/m²|gsm|grs?\b|gramas\b|g\b)/.exec(t);
    const qtd = /(\d+(?:[.,]\d+)*)\s*(mil)?\s*(?:un|unid|unidades|pecas|pcs|bags|sacos|sacarias|pc)\b/.exec(t);
    if (qtd) { let q = num(qtd[1]) * (qtd[2] ? 1000 : 1); if (q >= 1) out.qtd = Math.round(q); }
    const micras = /(\d+(?:[.,]\d+)?)\s*(?:micras|micra|microns|mic|µm)\b/.exec(t);
    const temLiner = /liner|saco interno/.test(t) && !/sem\s+liner/.test(t);

    if (tipo === 'sacaria') {
      const s = out.sac;
      if (md) {
        let a = num(md[1]), b = num(md[2]);
        if (a < 5 && b < 5) { a *= 100; b *= 100; }
        s.largura = Math.round(a); s.comprimento = Math.round(b);
      }
      if (gram) s.gramatura = +gram[1];
      const base = /lamin/.test(t) ? 'Laminado' : 'Convencional';
      const cor = /carij/.test(t) ? 'Carijó' : /transparente/.test(t) ? 'Transparente' : 'Branco';
      const nome = base + ' ' + cor;
      s.tecido = listas.tecSac.includes(nome) ? nome : (listas.tecSac.includes(base + ' Branco') ? base + ' Branco' : listas.tecSac[0]);
      s.valvulada = /valvulad|com valvula|\bvalvula\b/.test(t);
      const tv = /valvula\s*(?:de\s*)?(1[3-7])\s*(?:cm)?\b/.exec(t);
      if (tv) s.valvula = +tv[1];
      s.liner = temLiner;
      if (temLiner && micras) s.micra = num(micras[1]) / 1000;
      const nc = /(\d+)\s*cor(?:es)?\b/.exec(t);
      s.cores = semImp ? 0 : temImp ? (nc ? +nc[1] : 1) : (nc ? +nc[1] : 0);
      return out;
    }

    const b = out.bag;
    if (md) {
      let v = [md[1], md[2], md[3]].filter(Boolean).map(num);
      if (v.some(x => x > 5)) v = v.map(x => x / 100);
      if (v.length === 3) { b.largura = v[0]; b.comprimento = v[1]; b.altura = v[2]; }
      else { b.largura = v[0]; b.comprimento = v[0]; b.altura = v[1]; }
    }
    const gCorpo = /corpo\s*(?:de\s*|em\s*)?(\d{2,3})\s*(?:g\/m2|g\/m²|gsm|grs?\b|g\b)/.exec(t);
    if (gCorpo) b.gramatura = +gCorpo[1]; else if (gram) b.gramatura = +gram[1];
    const gFundo = /fundo\s*(?:de\s*|em\s*)?(\d{2,3})\s*(?:g\/m2|g\/m²|gsm|grs?\b|g\b)/.exec(t);
    const gTampa = /(?:topo|tampa|tampao)\s*(?:de\s*|em\s*)?(\d{2,3})\s*(?:g\/m2|g\/m²|gsm|grs?\b|g\b)/.exec(t);
    if (gFundo) b.gramFundo = +gFundo[1];
    if (gTampa) b.gramTampa = +gTampa[1];

    // Modelo CDB1…6 e travado
    const cdb = /\bcdb\s*([1-6])\b/.exec(t), m = cdb ? +cdb[1] : 0;
    b.travado = /travad|baffle|\bplano\b/.test(t);
    let tampa = [5, 6].includes(m), saia = [2, 4].includes(m), vs = [5, 6].includes(m), vi = [3, 4, 6].includes(m);
    if (/tampa|tampao/.test(t) || gTampa) tampa = true;
    if (/sem\s+tampa|topo aberto|boca aberta|\baberto\b/.test(t)) tampa = false;
    if (/\bsaia\b/.test(t)) saia = true;
    if (/sem\s+saia/.test(t)) saia = false;
    if (/(duas|2|as duas)\s+valvulas/.test(t)) { vs = true; vi = true; }
    if (/valvula\s*(?:de\s*)?(?:superior|sup\b|carga|enchimento|em cima)|valv\.?\s*sup|bocal superior|bico superior/.test(t)) vs = true;
    if (/valvula\s*(?:de\s*)?(?:inferior|inf\b|descarga|embaixo|no fundo|de fundo)|valv\.?\s*inf|\bdescarga\b|bico inferior/.test(t)) vi = true;
    if (/sem\s+valvula/.test(t)) { vs = false; vi = false; }
    if (vs && !saia) tampa = true;                    // válvula de carga fica na tampa
    const hb = re => re.test(t) ? 'HB' : 'Normal';
    b.tampa = tampa;
    b.saia = saia && !tampa ? hb(/saia\s*(?:em\s*)?hb/) : '';
    b.valvSup = vs ? hb(/(?:superior|sup|carga|enchimento)\s*(?:em\s*)?hb/) : '';
    b.valvInf = vi ? hb(/(?:inferior|inf|descarga)\s*(?:em\s*)?hb/) : '';

    // Tecido do corpo
    let tec = /lamin/.test(t) ? 'Laminado' : /gardelon/.test(t) ? 'Gardelon' : /carij/.test(t) && corTecido === 'Carijó' ? (/240/.test(t) ? 'Carijó 240' : b.travado ? 'Carijó Plano' : 'Carijó Tubular') : 'Convencional';
    if (b.travado && (tec === 'Convencional' || tec === 'Laminado') && listas.tecBag.includes(tec + ' Travado')) tec += ' Travado';
    if (listas.tecBag.includes(tec)) b.tecido = tec;
    b.cor = corTecido && corTecido !== 'Carijó' ? corTecido : '';

    // Alças: quantidade, tonelagem, comprimento e cor
    const na = /(\d+)\s*alc(?:a|as)\b/.exec(t) || (/\buma alca\b/.test(t) ? [0, 1] : /\bduas alcas\b/.test(t) ? [0, 2] : /\bquatro alcas\b/.test(t) ? [0, 4] : null);
    if (na) b.nAlcas = +na[1];
    const ton = /(\d+(?:[.,]\d+)?)\s*(?:t\b|ton\b|tons\b|tonelada)/.exec(t) || null;
    // kg: o que está no trecho das alças é a resistência da alça; o resto é a capacidade do bag
    let kgAlca = null, kgCap = null;
    for (const m of t.matchAll(/(\d{1,2}\.\d{3}|\d{3,4})\s*kg\b/g)) {
      const trecho = t.slice(Math.max(0, t.lastIndexOf(',', m.index) + 1), m.index);
      const v = +m[1].replace('.', '');
      if (/alc/.test(trecho) && !/capacidade|swl|carga/.test(trecho)) kgAlca = kgAlca || v; else kgCap = kgCap || v;
    }
    if (kgCap) b.capKg = kgCap;
    const toneladas = ton ? num(ton[1]) : kgAlca ? kgAlca / 1000 : kgCap ? kgCap / 1000 : null;
    if (toneladas) {
      const carij = corAlca === 'Carijó';
      const opcoes = listas.alcas.filter(a => carij ? /carij/i.test(a) : !/carij/i.test(a));
      const lista = opcoes.length ? opcoes : listas.alcas;
      b.alca = lista.reduce((best, a) => Math.abs(parseFloat(a) - toneladas) < Math.abs(parseFloat(best) - toneladas) ? a : best, lista[0]);
    }
    const livre = /(?:altura\s*livre|livre)\s*(?:de\s*)?(\d+(?:[.,]\d+)?)\s*cm/.exec(t);
    const largA = /(?:largura|fita)\s*(?:da\s*fita\s*)?(?:de\s*)?(\d+(?:[.,]\d+)?)\s*cm/.exec(t);
    const fixA = /(?:costura|fixacao)\s*(?:da\s*alca\s*|no corpo\s*)?(?:de\s*)?(\d+(?:[.,]\d+)?)\s*cm/.exec(t);
    if (livre) b.alcaLivre = num(livre[1]);
    if (largA) b.alcaLarg = num(largA[1]);
    if (fixA) b.alcaFix = num(fixA[1]);
    if (/alc\S*\s*(?:com\s*)?reforc|reforco\s*(?:nas|na)\s*alc/.test(t)) b.alcaReforco = true;
    const tSem = t.replace(/(?:altura\s*livre|livre|largura|fita|costura|fixacao)\s*(?:da\s*fita\s*|da\s*alca\s*|no corpo\s*)?(?:de\s*)?\d+(?:[.,]\d+)?\s*cm/g, ' ');
    const ca = /alc(?:a|as)\b[^,;]*?(\d+(?:[.,]\d+)?)\s*(cm|m|metros?|metro)\b/.exec(tSem) || /(\d+(?:[.,]\d+)?)\s*(cm|m|metros?)\s*(?:de\s*)?alc/.exec(tSem);
    if (ca) {
      let len = num(ca[1]); if (ca[2] === 'cm') len /= 100;
      if (len > 0 && len < 5) b.metrosAlca = Math.round(len * (b.nAlcas || listas.nAlcasAtual || 4) * 100) / 100;
    }
    b.corAlca = corAlca && corAlca !== 'Carijó' ? corAlca : (corAlca === 'Carijó' ? 'Carijó' : '');

    const cad = /cadar[cç]?o[^,;]*?(\d+(?:[.,]\d+)?)\s*(cm|m)\b/.exec(t) || /(\d+(?:[.,]\d+)?)\s*(cm|m)\s*de\s*cadar/.exec(t);
    if (cad) b.cadarco = num(cad[1]) / (cad[2] === 'cm' ? 100 : 1);
    else if (/cadar/.test(t) && !/sem\s+cadar/.test(t)) b.cadarco = listas.cadarcoAtual > 0 ? listas.cadarcoAtual : 2;
    else if (/sem\s+cadar/.test(t)) b.cadarco = 0;

    b.liner = temLiner;
    if (temLiner && micras) b.micra = num(micras[1]) / 1000;

    // Especificação técnica (só preenche o que a frase cita)
    const fat = /(\d)\s*:\s*1\b/.exec(t); if (fat) b.fator = fat[1] + ':1';
    const emp = /empilh\w*\s*(?:de\s*)?(\d+)/.exec(t); if (emp) b.empilha = +emp[1];
    const valv = (re) => { const m = re.exec(t); return m ? [num(m[1]), num(m[2])] : null; };
    const vsd = valv(/valvula\s*(?:de\s*)?(?:superior|sup\b|carga|enchimento)[^,;]*?(\d+(?:[.,]\d+)?)\s*[x×]\s*(\d+(?:[.,]\d+)?)/);
    const vid = valv(/valvula\s*(?:de\s*)?(?:inferior|inf\b|descarga)[^,;]*?(\d+(?:[.,]\d+)?)\s*[x×]\s*(\d+(?:[.,]\d+)?)/);
    if (vsd) { b.vsDiam = vsd[0]; b.vsAlt = vsd[1]; }
    if (vid) { b.viDiam = vid[0]; b.viAlt = vid[1]; }
    const saiaA = /saia[^,;]*?(\d+(?:[.,]\d+)?)\s*cm/.exec(t); if (saiaA) b.saiaAlt = num(saiaA[1]);
    if (/passador/.test(t)) b.passador = true;
    if (/porta.?doc|envelope/.test(t)) b.portaDoc = true;
    if (/\buv\b|ultravioleta|anti.?uv/.test(t)) b.uv = true;
    const faces = /(\d)\s*faces?\b/.exec(t); if (faces) b.impFaces = +faces[1]; else if (/frente e verso/.test(t)) b.impFaces = 2;

    if (temImp) {
      const seg = /(impress\S*|estampad\S*|com logo|logo)([^,;]*)/i.exec(orig.normalize('NFC'));
      let resto = seg ? seg[2].replace(/^\s*(?:de|em|com|:|-)\s*/i, '').trim() : '';
      // corta no próximo item da frase ("com liner", "e tampa"...) e só fica se descrever a impressão
      resto = resto.split(/\s+(?:c\/|com|e|\+)\s+|\s*\b(?:c\/\s*)?(?:liner|tampa|saia|v[aá]lvula|al[cç]a|cadar)/i)[0].trim();
      if (!/\d|cor|frente|verso|lado|logo|flexo/i.test(resto)) resto = '';
      b.impressao = resto || (corImp ? '1 cor ' + corImp.toLowerCase() : 'com impressão');
    } else b.impressao = '';
    return out;
  };
}());
