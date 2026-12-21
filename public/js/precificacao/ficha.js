// ══════════════════════════════════════════════════════════════
//  Precificação 2027 — ficha técnica do produto
//  fichaEspec(S)            → medidas da ficha (o que não foi informado sai estimado)
//  fichaDesenho(S, id, op)  → desenho técnico cotado (vista frontal e vista superior)
//  fichaTecnicaHTML(S, r, ctx) → folha completa para imprimir
//  As medidas da ficha não mudam o custo: só descrevem o produto.
// ══════════════════════════════════════════════════════════════
(function () {
  'use strict';
  const esc = s => String(s == null ? '' : s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const br = (x, d = 0) => (+x || 0).toLocaleString('pt-BR', { minimumFractionDigits: d, maximumFractionDigits: d });
  const f1 = n => Math.round(n * 10) / 10;
  const pos = v => (v === '' || v == null || !isFinite(+v) || +v <= 0) ? null : +v;
  const tonDe = k => { const m = /(\d+(?:[.,]\d+)?)/.exec(String(k || '')); return m ? +m[1].replace(',', '.') : null; };
  const corDe = (...t) => (typeof window.corDoTexto === 'function' ? window.corDoTexto(...t) : null);
  const LOGO = '/public/img/marca/logo-horizontal.png';
  const LINHA = '#1d2b4a', COTA = '#0b6fa4', EST = '#b45309', COST = '#5b6b86';
  const tn = t => String(t || '').replace(/\s*\d+\s*$/, '').trim();
  const temImpressao = t => { t = String(t || '').trim(); return t !== '' && !/^(sem|nao|não|n\/a|-)/i.test(t); };

  // ---------- Medidas da ficha ----------
  function fichaEspec(S) {
    const e = {}, est = new Set();
    const pega = (k, val, estim) => {
      if (val != null && val !== '') e[k] = val;
      else { e[k] = estim; if (estim != null && estim !== '') est.add(k); }
    };
    if (S.tipo === 'sacaria') {
      const s = S.sac || {};
      e.L = +s.largura || 0; e.C = +s.comprimento || 0;
      e.extra = s.valvulada ? (+s.valvula || 16) : 4; e.corte = e.C + e.extra;
      e.pesoG = e.L / 100 * (e.corte / 100) * ((+s.gramatura || 0) / 1000) * 2 * 1.02 * 1000;
      e.capKg = pos(s.capKg);
      e.cores = Math.max(0, Math.round(+s.cores || 0));
      pega('faces', pos(s.impFaces), e.cores ? 1 : null);
      pega('fundo', s.costuraFundo || null, 'Dobra de 4 cm com costura simples');
      return { e, est };
    }
    const b = S.bag || {};
    e.L = Math.round((+b.largura || 0) * 100); e.C = Math.round((+b.comprimento || 0) * 100); e.A = Math.round((+b.altura || 0) * 100);
    e.vol = (+b.largura || 0) * (+b.comprimento || 0) * (+b.altura || 0);
    e.plano = !!(b.travado || +b.largura !== +b.comprimento);
    const ton = tonDe(b.alca); e.ton = ton;
    pega('capKg', pos(b.capKg), ton ? Math.round(ton * 1000) : null);
    pega('fator', b.fator || null, '5:1');
    e.empilha = pos(b.empilha);
    const fs = /(\d+)\s*:\s*1/.exec(e.fator || '');
    e.ruptura = e.capKg && fs ? e.capKg * +fs[1] : null;
    if (b.valvSup) { pega('vsDiam', pos(b.vsDiam), b.valvSup === 'HB' ? 45 : 40); pega('vsAlt', pos(b.vsAlt), 50); }
    if (b.valvInf) { pega('viDiam', pos(b.viDiam), b.valvInf === 'HB' ? 45 : 40); pega('viAlt', pos(b.viAlt), 50); }
    if (b.saia && !b.tampa) pega('saiaAlt', pos(b.saiaAlt), 100);
    e.nAlcas = Math.max(1, Math.round(+b.nAlcas || 4));
    e.alcaLen = Math.round((+b.metrosAlca || 0) / e.nAlcas * 100);
    pega('alcaFix', pos(b.alcaFix), 30);
    pega('alcaLivre', pos(b.alcaLivre), Math.max(15, Math.round(e.alcaLen / 2 - e.alcaFix)));
    pega('alcaLarg', pos(b.alcaLarg), ton && ton >= 1.5 ? 7 : 5);
    e.amarr = (b.valvSup && b.tampa ? 1 : 0) + (b.valvInf ? 2 : 0) + (b.saia && !b.tampa ? 1 : 0);
    e.cadTot = +b.cadarco || 0;
    e.cadCada = e.amarr && e.cadTot ? Math.round(e.cadTot / e.amarr * 100) : null;
    const imp = temImpressao(b.impressao) ? String(b.impressao) : '';
    const nc = /(\d+)\s*cor/i.exec(imp); e.cores = imp ? (nc ? +nc[1] : 1) : 0;
    pega('faces', pos(b.impFaces), imp ? (/4 faces|quatro/i.test(imp) ? 4 : /frente e verso|2 faces|duas faces|dois lados|ambos/i.test(imp) ? 2 : 1) : null);
    e.micras = b.liner && +b.micra > 0 ? Math.round(+b.micra * 1000) : null;
    return { e, est };
  }

  // ---------- Peças de desenho ----------
  function defs(id, corLogo) {
    return `<defs>
      <marker id="${id}-a" viewBox="0 0 10 10" refX="9.5" refY="5" markerWidth="7" markerHeight="7" orient="auto-start-reverse"><path d="M0 1.5L10 5L0 8.5z" fill="${COTA}"/></marker>
      <pattern id="${id}-hach" width="6" height="6" patternUnits="userSpaceOnUse" patternTransform="rotate(45)"><path d="M0 0V6" stroke="${LINHA}" stroke-opacity=".18" stroke-width="1"/></pattern>
      <linearGradient id="${id}-plast" x1="0" x2="1"><stop offset="0" stop-color="#d4e7ef" stop-opacity=".85"/><stop offset=".35" stop-color="#fff" stop-opacity=".95"/><stop offset=".6" stop-color="#d9ebf2" stop-opacity=".8"/><stop offset="1" stop-color="#bcd8e4" stop-opacity=".9"/></linearGradient>
      ${corLogo ? `<filter id="${id}-tinta" color-interpolation-filters="sRGB"><feFlood flood-color="${corLogo}"/><feComposite in2="SourceAlpha" operator="in"/></filter>` : ''}
    </defs>`;
  }
  const rotulo = (v, estimado, un = '') => `${v}${un}${estimado ? '*' : ''}`;
  // Cota horizontal: linhas de chamada de yRef até y
  function cotaH(id, x1, x2, y, yRef, txt, estimado) {
    const d = y > yRef ? 4 : -4;
    return `<g><path d="M${f1(x1)},${f1(yRef)} V${f1(y + d)} M${f1(x2)},${f1(yRef)} V${f1(y + d)}" stroke="${COTA}" stroke-width=".7" opacity=".7"/>
      <line x1="${f1(x1)}" y1="${f1(y)}" x2="${f1(x2)}" y2="${f1(y)}" stroke="${COTA}" stroke-width="1" marker-start="url(#${id}-a)" marker-end="url(#${id}-a)"/>
      <text x="${f1((x1 + x2) / 2)}" y="${f1(y - 4)}" text-anchor="middle" class="ft-cota"${estimado ? ` style="fill:${EST}"` : ''}>${esc(txt)}</text></g>`;
  }
  // Cota vertical: linhas de chamada de xRef até x
  function cotaV(id, y1, y2, x, xRef, txt, estimado) {
    const d = x > xRef ? 4 : -4, tx = x + (x > xRef ? 11 : -5), ty = (y1 + y2) / 2;
    return `<g><path d="M${f1(xRef)},${f1(y1)} H${f1(x + d)} M${f1(xRef)},${f1(y2)} H${f1(x + d)}" stroke="${COTA}" stroke-width=".7" opacity=".7"/>
      <line x1="${f1(x)}" y1="${f1(y1)}" x2="${f1(x)}" y2="${f1(y2)}" stroke="${COTA}" stroke-width="1" marker-start="url(#${id}-a)" marker-end="url(#${id}-a)"/>
      <text x="${f1(tx)}" y="${f1(ty)}" text-anchor="middle" class="ft-cota" transform="rotate(-90 ${f1(tx)} ${f1(ty)})"${estimado ? ` style="fill:${EST}"` : ''}>${esc(txt)}</text></g>`;
  }
  // Balão numerado com linha de chamada
  function balao(n, x, y, bx, by) {
    return `<g class="ft-bal"><line x1="${f1(x)}" y1="${f1(y)}" x2="${f1(bx)}" y2="${f1(by)}" stroke="${LINHA}" stroke-width=".7"/><circle cx="${f1(x)}" cy="${f1(y)}" r="1.8" fill="${LINHA}"/>
      <circle cx="${f1(bx)}" cy="${f1(by)}" r="9" fill="#fff" stroke="${LINHA}" stroke-width="1"/><text x="${f1(bx)}" y="${f1(by + 3.6)}" text-anchor="middle" class="ft-baln">${n}</text></g>`;
  }
  const costura = (x1, y1, x2, y2) => `<line x1="${f1(x1)}" y1="${f1(y1)}" x2="${f1(x2)}" y2="${f1(y2)}" stroke="${COST}" stroke-width=".8" stroke-dasharray="3 2"/>`;
  // Liner: plástico saindo de uma boca centrada em (cx, by); sentido -1 sobe, +1 desce
  function plastico(id, cx, by, w, h, k) {
    k = k || -1;
    const t = by + k * h, x0 = cx - w / 2, x1 = cx + w / 2, P = (x, y) => f1(x) + ',' + f1(y);
    const d = `M${P(x0, by)} C${P(x0 - w * 0.12, by + k * h * 0.45)} ${P(x0 - w * 0.04, t + k * h * 0.2)} ${P(x0 + w * 0.08, t)}
      Q${P(cx - w * 0.3, t + k * h * 0.22)} ${P(cx - w * 0.14, t - k * h * 0.06)} Q${P(cx, t + k * h * 0.2)} ${P(cx + w * 0.14, t + k * h * 0.02)}
      Q${P(cx + w * 0.3, t + k * h * 0.18)} ${P(x1 - w * 0.08, t + k * h * 0.06)} C${P(x1 + w * 0.06, t + k * h * 0.3)} ${P(x1 + w * 0.12, by + k * h * 0.45)} ${P(x1, by)} Z`;
    const v = [0.25, 0.5, 0.75].map(f => `M${P(x0 + w * f, by)} Q${P(x0 + w * f + w * 0.05, by + k * h * 0.5)} ${P(x0 + w * f - w * 0.03, t + k * h * 0.15)}`).join(' ');
    return `<path d="${d}" fill="url(#${id}-plast)" stroke="#6fa9c2" stroke-width="1"/><path d="${v}" fill="none" stroke="#8fbfd3" stroke-width=".8"/>`;
  }

  // ---------- Big bag ----------
  function desenhoBag(S, E, id, compacto) {
    const b = S.bag || {}, e = E.e, est = k => E.est.has(k);
    const L = Math.max(30, e.L || 100), C = Math.max(30, e.C || 100), A = Math.max(30, e.A || 100);
    const tampa = !!b.tampa, saia = !!b.saia && !tampa, aberto = !tampa && !saia;
    const vs = !!b.valvSup && tampa, vi = !!b.valvInf;
    const imp = temImpressao(b.impressao) ? String(b.impressao) : '';
    const corLogo = imp ? corDe(imp.replace(/carij\S*/gi, '')) : null;
    let corTec = corDe(b.cor, b.tecido); if (!corTec || corTec === 'carijo') corTec = corTec === 'carijo' ? '#efe7d6' : '#f4f2ec';
    let corAlca = corDe(b.corAlca, /carij/i.test(b.alca) ? 'carijó' : ''); if (!corAlca || corAlca === 'carijo') corAlca = corAlca === 'carijo' ? '#d9c9a8' : '#f4f2ec';

    const W = compacto ? 470 : 820, H = compacto ? 620 : 640;
    const box = { x: 0, y: 0, w: compacto ? 470 : 520, h: compacto ? 610 : 630 };
    const topo = Math.max(vs ? e.vsAlt + 8 : 0, saia ? e.saiaAlt : 0, e.alcaLivre + 6, b.liner && aberto ? 22 : 0) + (b.liner && (vs || saia) ? 18 : 0);
    const baixo = vi ? e.viAlt + (b.liner ? 14 : 0) : 0;
    const mL = compacto ? 58 : 112, mR = compacto ? 58 : 116, mT = 40, mB = vi ? 92 : 70;
    const s = Math.min((box.w - mL - mR) / L, (box.h - mT - mB) / (topo + A + baixo));
    const cx = box.x + mL + (box.w - mL - mR) / 2;
    const bx0 = cx - L * s / 2, bx1 = cx + L * s / 2;
    const by0 = box.y + mT + topo * s, by1 = by0 + A * s;
    const itens = []; const pend = []; let n = 0;
    const colE = bx0 - 58, colD = bx1 + 62;
    const marca = (txt, x, y, bx, by) => { n++; itens.push([n, txt]); pend.push({ n, x, y, lado: bx < cx ? -1 : 1, by }); };
    let p = '';

    // corpo
    p += `<rect x="${f1(bx0)}" y="${f1(by0)}" width="${f1(L * s)}" height="${f1(A * s)}" fill="${corTec}" fill-opacity=".55" stroke="${LINHA}" stroke-width="1.6"/>`;
    if (e.plano) p += costura(bx0 + 4, by0 + 3, bx0 + 4, by1 - 3) + costura(bx1 - 4, by0 + 3, bx1 - 4, by1 - 3);
    else p += `<line x1="${f1(cx)}" y1="${f1(by0 + 6)}" x2="${f1(cx)}" y2="${f1(by1 - 6)}" stroke="${LINHA}" stroke-width=".5" stroke-dasharray="1 5" opacity=".5"/>`;
    // costura do fundo e da tampa (fileira dupla)
    p += costura(bx0 + 3, by1 - 4, bx1 - 3, by1 - 4) + costura(bx0 + 3, by1 - 7, bx1 - 3, by1 - 7);
    if (tampa) p += costura(bx0 + 3, by0 + 4, bx1 - 3, by0 + 4) + costura(bx0 + 3, by0 + 7, bx1 - 3, by0 + 7);
    else if (aberto) p += costura(bx0 + 3, by0 + 5, bx1 - 3, by0 + 5);
    // travas (baffles) por dentro
    if (b.travado) {
      const t = L * s * 0.2;
      p += `<path d="M${f1(bx0 + t)},${f1(by0 + 10)} V${f1(by1 - 10)} M${f1(bx1 - t)},${f1(by0 + 10)} V${f1(by1 - 10)}" stroke="${LINHA}" stroke-width="1" stroke-dasharray="8 3 2 3" opacity=".55"/>`;
    }
    const gC = +b.gramatura || 0;
    marca(`Corpo: ${tn(b.tecido) || 'tecido'}${b.cor ? ' ' + String(b.cor).toLowerCase() : ''}, ${br(gC)} g/m², ${b.travado ? 'plano em 4 painéis, travado' : e.plano ? 'plano em 4 painéis' : 'tubular'}${b.uv ? ', aditivado anti-UV' : ''}`,
      bx0 + L * s * 0.12, by0 + A * s * 0.75, bx0 - 46, by0 + A * s * 0.75);
    if (b.travado) marca('Travas internas (baffles) nos 4 cantos: mantêm o bag quadrado cheio', bx0 + L * s * 0.2, by0 + A * s * 0.3, bx0 - 46, by0 + A * s * 0.32);
    const gF = +b.gramFundo || gC;
    marca(`Fundo: ${tn(b.tecidoFundo || b.tecido) || 'tecido'} ${br(gF)} g/m², costura dupla${vi ? ', com válvula de descarga' : ', fechado'}`, cx + L * s * 0.3, by1 - 5, bx1 + 46, by1 + 16);

    // topo
    if (tampa) {
      const gT = +b.gramTampa || gC;
      p += `<rect x="${f1(bx0)}" y="${f1(by0 - 5)}" width="${f1(L * s)}" height="5" fill="url(#${id}-hach)" stroke="${LINHA}" stroke-width="1"/>`;
      marca(`Tampa: ${tn(b.tecidoTampa || b.tecido) || 'tecido'} ${br(gT)} g/m², costura dupla`, bx0 + L * s * 0.3, by0 - 3, bx0 + L * s * 0.3 - 30, by0 - 30);
    } else if (aberto) {
      marca('Topo aberto com bainha', bx0 + L * s * 0.75, by0 + 5, bx1 + 46, by0 - 12);
    }
    if (saia) {
      const h = e.saiaAlt * s, ins = L * s * 0.14, yT = by0 - h;
      p += `<path d="M${f1(bx0)},${f1(by0)} L${f1(bx0 + ins)},${f1(yT)} H${f1(bx1 - ins)} L${f1(bx1)},${f1(by0)} Z" fill="${corTec}" fill-opacity=".4" stroke="${LINHA}" stroke-width="1.3"/>`;
      for (let i = 1; i < 6; i++) { const f = i / 6, xa = bx0 + L * s * f, xb = bx0 + ins + (L * s - 2 * ins) * f; p += `<line x1="${f1(xa)}" y1="${f1(by0 - 3)}" x2="${f1(xb)}" y2="${f1(yT + 6)}" stroke="${LINHA}" stroke-width=".5" opacity=".35"/>`; }
      p += costura(bx0 + ins + 2, yT + 5, bx1 - ins - 2, yT + 5);
      if (e.cadTot > 0) {
        const yc = yT + h * 0.14;
        p += `<line x1="${f1(bx0 + ins * 0.9)}" y1="${f1(yc)}" x2="${f1(bx1 - ins * 0.9)}" y2="${f1(yc)}" stroke="#c8a165" stroke-width="2.4"/><path d="M${f1(cx)},${f1(yc)} q-10,-9 -16,-2 q8,5 16,2 q10,-9 16,-2 q-8,5 -16,2 m0,0 l-6,14 m6,-14 l7,13" stroke="#c8a165" stroke-width="1.6" fill="none"/>`;
      }
      marca(`Saia ${b.saia === 'HB' ? 'em HB' : 'normal'}: ${rotulo(br(e.saiaAlt), est('saiaAlt'))} cm de altura${e.cadTot > 0 ? ', amarrada com cadarço' : ''}`, bx1 - ins - L * s * 0.1, yT + h * 0.5, bx1 + 46, yT + h * 0.4);
      p += cotaV(id, yT, by0, bx1 + 22, bx1 - ins, rotulo(br(e.saiaAlt), est('saiaAlt')), est('saiaAlt'));
      if (b.liner) p += plastico(id, cx, yT + 2, (L * s - 2 * ins) * 0.55, Math.max(18, 16 * s), -1);
    }
    if (vs) {
      const w = e.vsDiam * s, h = e.vsAlt * s, x0 = cx - w / 2, yT = by0 - 5 - h;
      p += `<rect x="${f1(x0)}" y="${f1(yT)}" width="${f1(w)}" height="${f1(h)}" fill="${corTec}" fill-opacity=".45" stroke="${LINHA}" stroke-width="1.3"/>`;
      p += costura(x0 + 3, yT + 4, x0 + w - 3, yT + 4) + costura(x0 + 3, by0 - 9, x0 + w - 3, by0 - 9);
      p += `<line x1="${f1(x0 + w * 0.33)}" y1="${f1(yT + 6)}" x2="${f1(x0 + w * 0.33)}" y2="${f1(by0 - 10)}" stroke="${LINHA}" stroke-width=".5" opacity=".3"/><line x1="${f1(x0 + w * 0.66)}" y1="${f1(yT + 6)}" x2="${f1(x0 + w * 0.66)}" y2="${f1(by0 - 10)}" stroke="${LINHA}" stroke-width=".5" opacity=".3"/>`;
      if (e.cadTot > 0) { const yc = yT + h * 0.4; p += `<line x1="${f1(x0 - 3)}" y1="${f1(yc)}" x2="${f1(x0 + w + 3)}" y2="${f1(yc)}" stroke="#c8a165" stroke-width="2.4"/><path d="M${f1(x0 + w + 2)},${f1(yc)} q10,-8 15,0 q-7,4 -15,0 m0,0 l12,12" stroke="#c8a165" stroke-width="1.6" fill="none"/>`; }
      const hp = Math.max(16, 15 * s);
      if (b.liner) p += plastico(id, cx, yT + 1, w * 0.9, hp, -1);
      marca(`Válvula superior (carga) ${b.valvSup === 'HB' ? 'em HB' : 'normal'}: Ø ${rotulo(br(e.vsDiam), est('vsDiam'))} × ${rotulo(br(e.vsAlt), est('vsAlt'))} cm${e.cadTot > 0 ? ', fechada com cadarço' : ''}`, x0 + 2, yT + h * 0.7, x0 - 40, yT + h * 0.7);
      p += cotaH(id, x0, x0 + w, yT - (b.liner ? hp + 12 : 12), yT, 'Ø ' + rotulo(br(e.vsDiam), est('vsDiam')), est('vsDiam'));
      p += cotaV(id, yT, by0 - 5, bx1 + 22, x0 + w, rotulo(br(e.vsAlt), est('vsAlt')), est('vsAlt'));
      if (b.passador) { const px = x0 - 11, py = yT + h * 0.62; p += `<rect x="${f1(px)}" y="${f1(py)}" width="9" height="12" rx="2" fill="#fff" stroke="${LINHA}"/><circle cx="${f1(px + 4.5)}" cy="${f1(py + 6)}" r="2" fill="none" stroke="${LINHA}"/>`; marca('Passador de lacre na válvula de carga', px, py + 6, colE, py); }
    } else if (b.passador) {
      const px = cx + L * s * 0.2; p += `<rect x="${f1(px)}" y="${f1(by0 - 9)}" width="8" height="11" rx="2" fill="#fff" stroke="${LINHA}"/>`; marca('Passador de lacre', px + 4, by0 - 4, px + 30, by0 - 34);
    }
    if (b.liner && aberto) p += plastico(id, cx, by0 + 2, L * s * 0.62, Math.max(20, 18 * s), -1);
    if (b.valvSup && !tampa) itens.push(['!', 'Válvula superior marcada sem tampa: ela só existe na tampa (confira o modelo).']);

    // fundo: válvula de descarga com flap (protetor)
    if (vi) {
      const w = e.viDiam * s, h = e.viAlt * s, x0 = cx - w / 2;
      p += `<path d="M${f1(cx - w * 1.15)},${f1(by1)} L${f1(x0)},${f1(by1 + h * 0.42)} H${f1(x0 + w)} L${f1(cx + w * 1.15)},${f1(by1)}" fill="none" stroke="${LINHA}" stroke-width="1" stroke-dasharray="5 3"/>`;
      p += `<rect x="${f1(x0)}" y="${f1(by1)}" width="${f1(w)}" height="${f1(h)}" fill="${corTec}" fill-opacity=".45" stroke="${LINHA}" stroke-width="1.3"/>`;
      p += costura(x0 + 3, by1 + 4, x0 + w - 3, by1 + 4) + costura(x0 + 3, by1 + h - 4, x0 + w - 3, by1 + h - 4);
      if (e.cadTot > 0) { const yc = by1 + h * 0.6; p += `<line x1="${f1(x0 - 3)}" y1="${f1(yc)}" x2="${f1(x0 + w + 3)}" y2="${f1(yc)}" stroke="#c8a165" stroke-width="2.4"/><path d="M${f1(x0 - 2)},${f1(yc)} q-10,-8 -15,0 q7,4 15,0 m0,0 l-12,12" stroke="#c8a165" stroke-width="1.6" fill="none"/>`; }
      const hp = Math.max(12, 11 * s);
      if (b.liner) p += plastico(id, cx, by1 + h - 1, w * 0.85, hp, 1);
      marca(`Válvula inferior (descarga) ${b.valvInf === 'HB' ? 'em HB' : 'normal'}: Ø ${rotulo(br(e.viDiam), est('viDiam'))} × ${rotulo(br(e.viAlt), est('viAlt'))} cm${e.cadTot > 0 ? ', amarrada com cadarço' : ''}`, x0 + w - 2, by1 + h * 0.75, x0 + w + 50, by1 + h * 0.95);
      marca('Flap (protetor da válvula inferior) com amarração', cx - w * 0.95, by1 + h * 0.1, cx - w * 1.6 - 20, by1 + h * 0.55);
      p += cotaV(id, by1, by1 + h, x0 - 18, x0, rotulo(br(e.viAlt), est('viAlt')), est('viAlt'));
      p += cotaH(id, x0, x0 + w, by1 + h + (b.liner ? hp + 16 : 14), by1 + h, 'Ø ' + rotulo(br(e.viDiam), est('viDiam')), est('viDiam'));
    }

    // liner por dentro (tracejado)
    if (b.liner) {
      p += `<rect x="${f1(bx0 + 9)}" y="${f1(by0 + 10)}" width="${f1(L * s - 18)}" height="${f1(A * s - 20)}" fill="none" stroke="#3a93b8" stroke-width="1.1" stroke-dasharray="7 4" opacity=".8"/>`;
      marca(`Liner (saco interno de plástico)${e.micras ? ' ' + e.micras + ' micras' : ''}${vs || saia || aberto ? ', sai pela boca' : ''}${vi ? ' e pela descarga' : ''}`, bx1 - 9, by0 + A * s * 0.55, bx1 + 46, by0 + A * s * 0.55);
    }

    // impressão
    if (imp) {
      const iw = Math.min(L * s * 0.6, 200), ih = Math.min(A * s * 0.3, iw * 0.55), ix = cx - iw / 2, iy = by0 + A * s * 0.42 - ih / 2;
      const lw = iw * 0.82, lh = lw * 217 / 1108;
      p += `<rect x="${f1(ix)}" y="${f1(iy)}" width="${f1(iw)}" height="${f1(ih)}" fill="none" stroke="${LINHA}" stroke-width=".8" stroke-dasharray="4 3"/>`;
      p += `<image href="${LOGO}" x="${f1(cx - lw / 2)}" y="${f1(iy + (ih - lh) / 2)}" width="${f1(lw)}" height="${f1(lh)}"${corLogo ? ` filter="url(#${id}-tinta)"` : ''}/>`;
      marca(`Impressão: ${imp}${e.faces && !/face|verso|lado/i.test(imp) ? ` (${rotulo(e.faces, E.est.has('faces'))} face${e.faces > 1 ? 's' : ''})` : ''}`, ix + iw, iy + 4, bx1 + 46, iy - 6);
    }
    // porta-documento
    if (b.portaDoc) {
      const w = Math.max(18, L * s * 0.16), h = w * 1.3, x = bx1 - w - 12, y = by1 - h - 14;
      p += `<rect x="${f1(x)}" y="${f1(y)}" width="${f1(w)}" height="${f1(h)}" fill="#fff" fill-opacity=".7" stroke="${LINHA}" stroke-width=".9"/><path d="M${f1(x)},${f1(y)} L${f1(x + w / 2)},${f1(y + h * 0.3)} L${f1(x + w)},${f1(y)}" fill="none" stroke="${LINHA}" stroke-width=".8"/>`;
      marca('Porta-documento (envelope plástico)', x + w, y + h * 0.6, bx1 + 46, y + h * 0.9);
    }

    // alças nos cantos: laço acima do topo e pernas costuradas no corpo (costura em caixa com X)
    const w = Math.max(3, e.alcaLarg * s), fix = e.alcaFix * s, livre = e.alcaLivre * s;
    const yTopo = tampa ? by0 - 5 : by0;
    const alca = (xa, lado) => {
      const gap = Math.max(w * 2.2, 14), xb = xa + lado * gap, r = gap / 2;
      let q = `<path d="M${f1(xa)},${f1(by0 + fix)} V${f1(yTopo - livre + r)} A${f1(r)},${f1(r)} 0 0 ${lado > 0 ? 1 : 0} ${f1(xb)},${f1(yTopo - livre + r)} V${f1(by0 + fix)}" fill="none" stroke="${LINHA}" stroke-width="${f1(w + 2)}"/>
        <path d="M${f1(xa)},${f1(by0 + fix)} V${f1(yTopo - livre + r)} A${f1(r)},${f1(r)} 0 0 ${lado > 0 ? 1 : 0} ${f1(xb)},${f1(yTopo - livre + r)} V${f1(by0 + fix)}" fill="none" stroke="${corAlca}" stroke-width="${f1(w)}"/>`;
      [xa, xb].forEach(x => {
        const x0 = x - w / 2, y0 = by0 + 3, y1 = by0 + fix - 2;
        q += `<path d="M${f1(x0 + 1)},${f1(y0)} H${f1(x0 + w - 1)} V${f1(y1)} H${f1(x0 + 1)} Z M${f1(x0 + 1)},${f1(y0)} L${f1(x0 + w - 1)},${f1(y1)} M${f1(x0 + w - 1)},${f1(y0)} L${f1(x0 + 1)},${f1(y1)}" fill="none" stroke="${COST}" stroke-width=".7" stroke-dasharray="2 1.5"/>`;
        if (b.alcaReforco) q += `<rect x="${f1(x0 - 2)}" y="${f1(by0 + fix - 2)}" width="${f1(w + 4)}" height="5" fill="${LINHA}" fill-opacity=".25"/>`;
      });
      return q;
    };
    if (e.nAlcas === 1) p += alca(cx - Math.max(w * 1.1, 7), 1);
    else { p += alca(bx0 + w / 2 + 1, 1); p += alca(bx1 - w / 2 - 1, -1); }
    marca(`Alças: ${e.nAlcas} × ${String(b.alca || '').replace('.', ',')} t${b.corAlca ? ', ' + String(b.corAlca).toLowerCase() : ''}, fita de ${rotulo(br(e.alcaLarg), est('alcaLarg'))} cm, ${br(e.alcaLen)} cm de fita cada${b.alcaReforco ? ', com reforço' : ''}`,
      bx0 + w / 2 + 1, yTopo - livre * 0.6, bx0 - 46, yTopo - livre * 0.6);
    marca(`Costura das alças: ${rotulo(br(e.alcaFix), est('alcaFix'))} cm no corpo, em caixa com X`, bx0 + w / 2 + 1, by0 + fix * 0.5, bx0 - 46, by0 + fix * 0.5 + 18);
    // cotas das alças (lado esquerdo)
    const xc = bx0 - 18;
    p += cotaV(id, yTopo - livre, yTopo, xc, bx0, rotulo(br(e.alcaLivre), est('alcaLivre')), est('alcaLivre'));
    p += cotaV(id, by0, by0 + fix, xc, bx0, rotulo(br(e.alcaFix), est('alcaFix')), est('alcaFix'));

    // cotas do corpo
    const yL = by1 + (vi ? e.viAlt * s + (b.liner ? Math.max(12, 11 * s) + 38 : 36) : 26);
    p += cotaH(id, bx0, bx1, yL, by1, `L ${br(e.L)}`, false);
    p += cotaV(id, by0, by1, bx1 + (saia ? 22 : 22), bx1, `A ${br(e.A)}`, false);
    if (e.cadTot > 0 && !saia && !vs && !vi) itens.push(['', `Cadarço: ${br(e.cadTot, 2)} m`]);

    p += `<text x="${f1(cx)}" y="${f1(Math.min(box.h - 6, yL + 30))}" text-anchor="middle" class="ft-vista">VISTA FRONTAL</text>`;

    // vista superior (planta)
    let planta = '';
    if (!compacto) {
      const pb = { x: 540, y: 60, w: 250, h: 230 };
      const k = Math.min((pb.w - 60) / L, (pb.h - 60) / C);
      const px0 = pb.x + (pb.w - L * k) / 2, py0 = pb.y + 10, px1 = px0 + L * k, py1 = py0 + C * k, pcx = (px0 + px1) / 2, pcy = (py0 + py1) / 2;
      planta += `<rect x="${f1(px0)}" y="${f1(py0)}" width="${f1(L * k)}" height="${f1(C * k)}" fill="${corTec}" fill-opacity=".55" stroke="${LINHA}" stroke-width="1.4"/>`;
      if (b.travado) { const t = Math.min(L, C) * k * 0.22; planta += `<path d="M${f1(px0 + t)},${f1(py0)} L${f1(px0)},${f1(py0 + t)} M${f1(px1 - t)},${f1(py0)} L${f1(px1)},${f1(py0 + t)} M${f1(px0 + t)},${f1(py1)} L${f1(px0)},${f1(py1 - t)} M${f1(px1 - t)},${f1(py1)} L${f1(px1)},${f1(py1 - t)}" stroke="${LINHA}" stroke-width="1" stroke-dasharray="6 3"/>`; }
      const laco = (x, y, ang) => `<path d="M-7,0 A7,7 0 1 1 7,0" transform="translate(${f1(x)} ${f1(y)}) rotate(${ang})" fill="none" stroke="${LINHA}" stroke-width="${f1(Math.max(3, w * 0.7) + 2)}"/><path d="M-7,0 A7,7 0 1 1 7,0" transform="translate(${f1(x)} ${f1(y)}) rotate(${ang})" fill="none" stroke="${corAlca}" stroke-width="${f1(Math.max(3, w * 0.7))}"/>`;
      if (e.nAlcas === 1) planta += laco(pcx, pcy, 0);
      else if (e.nAlcas === 2) planta += laco(px0, pcy, -90) + laco(px1, pcy, 90);
      else { planta += laco(px0, py0, -45) + laco(px1, py0, 45) + laco(px1, py1, 135) + laco(px0, py1, -135); if (e.nAlcas > 4) planta += laco(pcx, py0, 0) + laco(pcx, py1, 180); }
      if (saia) planta += `<rect x="${f1(px0 + L * k * 0.2)}" y="${f1(py0 + C * k * 0.2)}" width="${f1(L * k * 0.6)}" height="${f1(C * k * 0.6)}" rx="8" fill="none" stroke="${LINHA}" stroke-width="1" stroke-dasharray="4 3"/>`;
      if (vs) planta += `<circle cx="${f1(pcx)}" cy="${f1(pcy)}" r="${f1(e.vsDiam * k / 2)}" fill="#fff" stroke="${LINHA}" stroke-width="1.2"/>`;
      if (vi) planta += `<circle cx="${f1(pcx)}" cy="${f1(pcy)}" r="${f1(e.viDiam * k / 2 + (vs ? 6 : 0))}" fill="none" stroke="${LINHA}" stroke-width="1" stroke-dasharray="4 3"/>`;
      if (b.liner && (vs || saia || aberto)) planta += `<circle cx="${f1(pcx)}" cy="${f1(pcy)}" r="${f1(Math.max(6, (vs ? e.vsDiam : Math.min(L, C) * 0.4) * k / 2 * 0.8))}" fill="url(#${id}-plast)" stroke="#6fa9c2"/>`;
      planta += cotaH(id, px0, px1, py1 + 22, py1, `L ${br(e.L)}`, false);
      planta += cotaV(id, py0, py1, px1 + 24, px1, `C ${br(e.C)}`, false);
      planta += `<text x="${f1(pcx)}" y="${f1(py1 + 50)}" text-anchor="middle" class="ft-vista">VISTA SUPERIOR</text>`;
      // pequena legenda de convenções
      const ly = 360;
      planta += `<g class="ft-leg" transform="translate(540 ${ly})">
        <text x="0" y="0" class="ft-vista" text-anchor="start">CONVENÇÕES</text>
        <line x1="0" y1="18" x2="28" y2="18" stroke="${COTA}" marker-start="url(#${id}-a)" marker-end="url(#${id}-a)"/><text x="36" y="22">cota em cm</text>
        <text x="0" y="42" style="fill:${EST}" class="ft-cota">30*</text><text x="36" y="42">estimado: confirmar com o cliente</text>
        <line x1="0" y1="58" x2="28" y2="58" stroke="${COST}" stroke-dasharray="3 2"/><text x="36" y="62">costura</text>
        <line x1="0" y1="78" x2="28" y2="78" stroke="${LINHA}" stroke-dasharray="5 3"/><text x="36" y="82">peça por dentro / atrás</text>
        <line x1="0" y1="98" x2="28" y2="98" stroke="#3a93b8" stroke-dasharray="7 4"/><text x="36" y="102">liner</text>
        <line x1="0" y1="118" x2="28" y2="118" stroke="#c8a165" stroke-width="2.4"/><text x="36" y="122">cadarço</text>
        <text x="0" y="150">Desenho sem escala. Proporções do corpo reais.</text>
      </g>`;
    }

    const bal = [];
    if (!compacto) [-1, 1].forEach(lado => {
      const l = pend.filter(q => q.lado === lado).sort((a, b) => a.by - b.by);
      for (let i = 1; i < l.length; i++) if (l[i].by < l[i - 1].by + 24) l[i].by = l[i - 1].by + 24;
      l.forEach(q => bal.push(balao(q.n, q.x, q.y, lado < 0 ? colE : colD, q.by)));
    });
    const svg = `<svg class="ft-svg" viewBox="0 0 ${W} ${H}" xmlns="http://www.w3.org/2000/svg" role="img" aria-label="Desenho técnico do big bag">
      <rect width="${W}" height="${H}" fill="#fff"/>${defs(id, corLogo)}${p}${bal.join('')}${planta}</svg>`;
    return { svg, itens };
  }

  // ---------- Sacaria ----------
  function desenhoSac(S, E, id, compacto) {
    const s = S.sac || {}, e = E.e;
    const Lc = Math.max(20, e.L || 60), Cc = Math.max(20, e.C || 100);
    const W = compacto ? 470 : 560, H = compacto ? 560 : 600, bw = compacto ? 470 : 520;
    const k = Math.min((bw - 190) / Lc, (H - 150) / Cc);
    const x0 = (bw - Lc * k) / 2, y0 = 60, x1 = x0 + Lc * k, y1 = y0 + Cc * k, cx = (x0 + x1) / 2;
    let corTec = corDe(s.cor, s.tecido); if (!corTec || corTec === 'carijo') corTec = corTec === 'carijo' ? '#efe7d6' : '#f4f2ec';
    const itens = [], bal = []; let n = 0;
    const marca = (txt, x, y, bx, by) => { n++; itens.push([n, txt]); if (!compacto) bal.push(balao(n, x, y, bx, by)); };
    let p = `<rect x="${f1(x0)}" y="${f1(y0)}" width="${f1(Lc * k)}" height="${f1(Cc * k)}" fill="${corTec}" fill-opacity=".55" stroke="${LINHA}" stroke-width="1.6"/>`;
    p += costura(x0 + 3, y1 - 8, x1 - 3, y1 - 8) + costura(x0 + 3, y1 - 11, x1 - 3, y1 - 11);
    marca(`Tecido ${s.tecido || ''}, ${br(s.gramatura)} g/m², tubular`, x0 + 6, y0 + Cc * k * 0.7, x0 - 40, y0 + Cc * k * 0.7);
    marca(`Fundo: ${e.fundo}${E.est.has('fundo') ? '*' : ''}`, cx + Lc * k * 0.25, y1 - 9, x1 + 64, y1 + 6);
    if (s.valvulada) {
      const vw = (+s.valvula || 16) * k;
      p += costura(x0 + 3, y0 + 6, x1 - 3, y0 + 6);
      p += `<path d="M${f1(x0)},${f1(y0)} L${f1(x0 + vw)},${f1(y0)} L${f1(x0 + vw * 0.75)},${f1(y0 + vw * 0.75)} L${f1(x0)},${f1(y0 + vw * 0.75)} Z" fill="#fff" fill-opacity=".6" stroke="${LINHA}" stroke-width="1" stroke-dasharray="5 3"/>`;
      marca(`Valvulada: válvula de ${br(s.valvula || 16)} cm no canto da boca (somada ao corte)`, x0 + vw * 0.4, y0 + vw * 0.3, x0 - 40, y0 + 10);
      p += cotaH(id, x0, x0 + vw, y0 - 14, y0, br(s.valvula || 16), false);
    } else {
      p += costura(x0 + 3, y0 + 5, x1 - 3, y0 + 5);
      marca('Boca aberta, com bainha', cx, y0 + 5, x1 + 64, y0 - 10);
    }
    if (s.liner) {
      p += `<rect x="${f1(x0 + 7)}" y="${f1(y0 + 7)}" width="${f1(Lc * k - 14)}" height="${f1(Cc * k - 22)}" fill="none" stroke="#3a93b8" stroke-width="1.1" stroke-dasharray="7 4"/>`;
      if (!s.valvulada) p += plastico(id, cx, y0 + 2, Lc * k * 0.55, Math.max(16, 9 * k), -1);
      marca(`Liner${+s.micra > 0 ? ' ' + Math.round(+s.micra * 1000) + ' micras' : ''}`, x1 - 7, y0 + Cc * k * 0.5, x1 + 64, y0 + Cc * k * 0.5);
    }
    if (e.cores) {
      const iw = Lc * k * 0.66, lh = iw * 217 / 1108, iy = y0 + Cc * k * 0.4;
      const corLogo = null;
      p += `<rect x="${f1(cx - iw / 2 - 6)}" y="${f1(iy - 8)}" width="${f1(iw + 12)}" height="${f1(lh + 16)}" fill="none" stroke="${LINHA}" stroke-width=".8" stroke-dasharray="4 3"/>`;
      p += `<image href="${LOGO}" x="${f1(cx - iw / 2)}" y="${f1(iy)}" width="${f1(iw)}" height="${f1(lh)}"${corLogo ? '' : ''}/>`;
      marca(`Impressão: ${e.cores} cor${e.cores > 1 ? 'es' : ''}${e.faces ? `, ${e.faces}${E.est.has('faces') ? '*' : ''} face${e.faces > 1 ? 's' : ''}` : ''}`, cx + iw / 2, iy, x1 + 64, iy - 14);
    }
    p += cotaH(id, x0, x1, y1 + 24, y1, `L ${br(e.L)}`, false);
    p += cotaV(id, y0, y1, x1 + 20, x1, `C ${br(e.C)}`, false);
    p += `<text x="${f1(cx)}" y="${f1(y1 + 56)}" text-anchor="middle" class="ft-vista">VISTA FRONTAL (saco cheio de tecido, sem enchimento)</text>`;
    const svg = `<svg class="ft-svg" viewBox="0 0 ${W} ${H}" xmlns="http://www.w3.org/2000/svg" role="img" aria-label="Desenho técnico do saco">
      <rect width="${W}" height="${H}" fill="#fff"/>${defs(id, null)}${p}${bal.join('')}</svg>`;
    return { svg, itens };
  }

  function fichaDesenho(S, id, op) {
    op = op || {};
    try {
      const E = fichaEspec(S);
      const d = S.tipo === 'sacaria' ? desenhoSac(S, E, id || 'ft', !!op.compacto) : desenhoBag(S, E, id || 'ft', !!op.compacto);
      d.espec = E; return d;
    } catch (e) { return { svg: '', itens: [['!', 'Não consegui desenhar: ' + e.message]], espec: { e: {}, est: new Set() } }; }
  }

  // ---------- Folha completa ----------
  function fichaTecnicaHTML(S, r, ctx) {
    ctx = ctx || {};
    const d = fichaDesenho(S, 'ftf', {}), E = d.espec, e = E.e, est = k => E.est.has(k);
    const v = (val, k, un) => val == null || val === '' ? '<span class="ft-nd">—</span>' : `${esc(val)}${un ? ' ' + un : ''}${k && est(k) ? ' <span class="ft-est" title="estimado: confirmar">*</span>' : ''}`;
    const sim = x => x ? 'Sim' : 'Não';
    const grupo = (titulo, linhas) => `<table class="ft-tab"><thead><tr><th colspan="2">${titulo}</th></tr></thead><tbody>${linhas.filter(Boolean).map(l => `<tr><td>${l[0]}</td><td>${l[1]}</td></tr>`).join('')}</tbody></table>`;
    const hoje = new Date().toLocaleDateString('pt-BR');
    let tabelas = '';
    if (S.tipo === 'sacaria') {
      const s = S.sac || {};
      tabelas += grupo('Dimensões', [['Largura', v(br(e.L), null, 'cm')], ['Comprimento útil', v(br(e.C), null, 'cm')], ['Comprimento de corte', v(br(e.corte), null, `cm (${s.valvulada ? 'válvula' : 'dobra'} de ${br(e.extra)} cm)`)]]);
      tabelas += grupo('Material', [['Tecido', v(s.tecido)], ['Gramatura', v(br(s.gramatura), null, 'g/m²')], ['Peso de tecido por saco', v(br(e.pesoG, 1), null, 'g')], ['Fundo', v(e.fundo, 'fundo')], ['Boca', s.valvulada ? `Valvulada, válvula de ${br(s.valvula || 16)} cm` : 'Aberta']]);
      tabelas += grupo('Acabamento', [['Liner', s.liner ? `Sim${+s.micra > 0 ? ', ' + Math.round(+s.micra * 1000) + ' micras' : ''}` : 'Não'], ['Impressão', e.cores ? `${e.cores} cor${e.cores > 1 ? 'es' : ''}` : 'Sem impressão'], e.cores ? ['Faces impressas', v(e.faces, 'faces')] : null, ['Capacidade', v(e.capKg ? br(e.capKg) : null, null, 'kg')]]);
    } else {
      const b = S.bag || {};
      tabelas += grupo('Dimensões (cm)', [['Largura (L)', v(br(e.L))], ['Comprimento (C)', v(br(e.C))], ['Altura (A)', v(br(e.A))], ['Volume do corpo', v(br(e.vol, 2), null, 'm³')],
        ['Corpo', b.travado ? 'Plano em 4 painéis, travado (baffles)' : e.plano ? 'Plano em 4 painéis' : 'Tubular']]);
      tabelas += grupo('Tecidos e gramaturas', [['Corpo', v(`${tn(b.tecido)}${b.cor ? ' ' + b.cor : ''} · ${br(b.gramatura)} g/m²`)],
        ['Fundo', v(`${tn(b.tecidoFundo || b.tecido)} · ${br(+b.gramFundo || +b.gramatura)} g/m²`)],
        b.tampa ? ['Tampa', v(`${tn(b.tecidoTampa || b.tecido)} · ${br(+b.gramTampa || +b.gramatura)} g/m²`)] : null,
        b.valvSup || b.valvInf || b.saia ? ['Válvulas e saia', [b.valvSup ? `superior ${b.valvSup === 'HB' ? 'HB' : 'normal'}` : '', b.valvInf ? `inferior ${b.valvInf === 'HB' ? 'HB' : 'normal'}` : '', b.saia && !b.tampa ? `saia ${b.saia === 'HB' ? 'HB' : 'normal'}` : ''].filter(Boolean).join(', ')] : null,
        ['Aditivo anti-UV', sim(b.uv)]]);
      tabelas += grupo('Fechamento', [
        ['Topo', b.tampa ? (b.valvSup ? `Tampa com válvula de carga Ø ${v(br(e.vsDiam), 'vsDiam')} × ${v(br(e.vsAlt), 'vsAlt')} cm` : 'Tampa fechada') : b.saia ? `Saia de ${v(br(e.saiaAlt), 'saiaAlt')} cm` : 'Aberto com bainha'],
        ['Fundo', b.valvInf ? `Válvula de descarga Ø ${v(br(e.viDiam), 'viDiam')} × ${v(br(e.viAlt), 'viAlt')} cm, com flap` : 'Fechado'],
        ['Cadarço', e.cadTot > 0 ? `${br(e.cadTot, 2)} m no total${e.amarr ? `, ${e.amarr} amarraç${e.amarr > 1 ? 'ões' : 'ão'} de ~${br(e.cadCada)} cm` : ''}` : 'Sem cadarço'],
        ['Passador de lacre', sim(b.passador)], ['Porta-documento', sim(b.portaDoc)]]);
      tabelas += grupo('Alças', [['Quantidade', v(e.nAlcas)], ['Resistência da fita', v(String(b.alca || '').replace('.', ','), null, 't')], ['Cor', v(b.corAlca || 'Natural')],
        ['Fita por alça', v(br(e.alcaLen), null, 'cm')], ['Altura livre do laço', v(br(e.alcaLivre), 'alcaLivre', 'cm')], ['Largura da fita', v(br(e.alcaLarg), 'alcaLarg', 'cm')],
        ['Costura no corpo', v(br(e.alcaFix), 'alcaFix', 'cm, em caixa com X')], ['Reforço', sim(b.alcaReforco)]]);
      tabelas += grupo('Desempenho', [['Capacidade nominal (SWL)', v(e.capKg ? br(e.capKg) : null, 'capKg', 'kg')], ['Fator de segurança', v(e.fator, 'fator')],
        ['Carga de ruptura mínima', v(e.ruptura ? br(e.ruptura) : null, est('capKg') || est('fator') ? 'capKg' : null, 'kg')], ['Empilhamento', v(e.empilha ? br(e.empilha) + ' bags' : null)]]);
      tabelas += grupo('Liner e impressão', [['Liner', b.liner ? `Sim${e.micras ? ', ' + e.micras + ' micras' : ''}` : 'Não'], ['Impressão', v(temImpressao(b.impressao) ? b.impressao : 'Sem impressão')],
        temImpressao(b.impressao) ? ['Faces impressas', v(e.faces, 'faces')] : null]);
    }
    // consumo de material (sem preço)
    if (r && r.bom && r.bom.itens) {
      const lin = r.bom.itens.filter(it => it.un !== 'R$').map(it => [esc(it.desc), `${br(it.qtd, it.un === 'kg' ? 3 : 2)} ${it.un}`]);
      if (r.bom.peso) lin.push(['<b>Peso de tecido</b>', `<b>${br(r.bom.peso, 3)} kg</b>`]);
      tabelas += grupo('Consumo de material por unidade', lin);
    }
    const obs = [].concat(ctx.obs || [], String((S.tipo === 'sacaria' ? S.sac && S.sac.obsTec : S.bag && S.bag.obsTec) || '').split(/\n+/)).map(x => String(x).trim()).filter(Boolean);
    const legenda = d.itens.map(([k, t]) => `<li><span class="ft-num">${esc(k)}</span>${esc(t)}</li>`).join('');
    return `<article class="ft-sheet">
      <div class="ft-head">
        <img src="${LOGO}" alt="Dom Bag" class="ft-logo">
        <div class="ft-tit"><b>FICHA TÉCNICA</b><span>${S.tipo === 'sacaria' ? 'Sacaria de ráfia' : 'Big bag (FIBC)'}</span></div>
        <dl class="ft-meta"><div><dt>Data</dt><dd>${hoje}</dd></div><div><dt>Quantidade</dt><dd>${br(ctx.qtd || S.qtd)}</dd></div>${ctx.ref ? `<div><dt>Ref. do cliente</dt><dd>${esc(ctx.ref)}</dd></div>` : ''}</dl>
      </div>
      <h2 class="ft-nome">${esc(ctx.nome || '')}</h2>
      <div class="ft-des">${d.svg}</div>
      <div class="ft-corpo">
        <section class="ft-legenda"><h3>Itens do desenho</h3><ol>${legenda}</ol></section>
        <section class="ft-tabelas">${tabelas}</section>
      </div>
      ${obs.length ? `<section class="ft-obs"><h3>Observações e exigências do cliente</h3><ul>${obs.map(o => `<li>${esc(o)}</li>`).join('')}</ul></section>` : ''}
      <div class="ft-pe"><span>* Valor estimado pela Dom Bag: confirmar com o cliente antes de produzir.</span><span>Medidas em cm. Desenho sem escala.</span></div>
    </article>`;
  }

  window.fichaEspec = fichaEspec;
  window.fichaDesenho = fichaDesenho;
  window.fichaTecnicaHTML = fichaTecnicaHTML;
}());
