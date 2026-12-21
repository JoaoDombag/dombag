// ══════════════════════════════════════════════════════════════
//  Precificação 2027 — desenho do produto que está sendo montado
//  desenhoProduto(S, id) devolve um SVG do big bag ou do saco com as
//  proporções de L × C × A e os acessórios escolhidos: cor do tecido e da
//  alça, tamanho e espessura das alças, tampa, saia, válvulas, cadarço,
//  travas, liner e a logo da Dom Bag quando tem impressão.
//  É ilustrativo: as proporções do corpo são reais, os detalhes não.
// ══════════════════════════════════════════════════════════════
(function () {
  const semAcento = t => String(t || '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();
  const CORES = [
    ['transparente', '#dfe9ee'], ['branc', '#f4f2ec'], ['bege', '#e2d1ad'], ['creme', '#efe3c4'], ['palha', '#e6d49a'],
    ['pret', '#2f3136'], ['azul marinho', '#24365e'], ['marinho', '#24365e'], ['azul', '#2f6fb5'], ['verde', '#3c8c4e'],
    ['amarel', '#e9c23a'], ['laranja', '#e57c22'], ['vermelh', '#c23b2e'], ['rosa', '#e58aa8'], ['roxo', '#7a4fa3'],
    ['lilas', '#a98bd0'], ['cinza', '#9aa1a8'], ['prata', '#b9c0c6'], ['marrom', '#7a5232'], ['dourad', '#c9a440'],
  ];
  // Primeira cor citada no texto (ou null). Carijó é tratado à parte (listrado).
  function corDe(...textos) {
    for (const t of textos) {
      const s = semAcento(t);
      if (!s) continue;
      if (/carijo/.test(s)) return 'carijo';
      for (const [nome, hex] of CORES) if (s.includes(nome)) return hex;
    }
    return null;
  }
  const escuro = hex => {
    if (!/^#/.test(hex)) return false;
    const n = parseInt(hex.slice(1), 16), r = n >> 16, g = (n >> 8) & 255, b = n & 255;
    return 0.299 * r + 0.587 * g + 0.114 * b < 120;
  };
  const sombra = (hex, f) => {   // f < 0 escurece, f > 0 clareia
    if (!/^#/.test(hex)) return hex;
    const n = parseInt(hex.slice(1), 16);
    const c = [n >> 16, (n >> 8) & 255, n & 255].map(v => Math.round(f < 0 ? v * (1 + f) : v + (255 - v) * f));
    return '#' + c.map(v => Math.max(0, Math.min(255, v)).toString(16).padStart(2, '0')).join('');
  };
  const br = (x, d = 2) => (+x || 0).toLocaleString('pt-BR', { minimumFractionDigits: d, maximumFractionDigits: d });
  const f1 = n => Math.round(n * 10) / 10;
  const pt = p => f1(p[0]) + ',' + f1(p[1]);
  const esc = s => String(s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const LOGO = '/public/img/marca/logo-horizontal.png', LOGO_BR = '/public/img/marca/logo-horizontal-branco.png';

  // Padrões e filtros comuns (o id evita conflito quando o desenho aparece duas vezes na página).
  function defs(id, cor, corAlca, corLogo) {
    const tecido = cor === 'carijo'
      ? `<pattern id="${id}-tec" width="9" height="9" patternUnits="userSpaceOnUse" patternTransform="rotate(90)">
           <rect width="9" height="9" fill="#f1ede2"/><rect width="1.6" height="9" fill="#d9493b"/><rect x="3" width="1.3" height="9" fill="#2f6fb5"/><rect x="6" width="1.3" height="9" fill="#3c8c4e"/>
         </pattern>`
      : `<pattern id="${id}-tec" width="5" height="5" patternUnits="userSpaceOnUse">
           <rect width="5" height="5" fill="${cor}"/><path d="M0 2.5h5M2.5 0v5" stroke="${escuro(cor) ? '#fff' : '#000'}" stroke-opacity=".05" stroke-width="1"/>
         </pattern>`;
    const alca = corAlca === 'carijo'
      ? `<pattern id="${id}-alc" width="6" height="6" patternUnits="userSpaceOnUse"><rect width="6" height="6" fill="#f1ede2"/><rect width="2" height="6" fill="#d9493b"/><rect x="4" width="1.5" height="6" fill="#2f6fb5"/></pattern>`
      : '';
    const tinta = corLogo
      ? `<filter id="${id}-tinta" color-interpolation-filters="sRGB"><feFlood flood-color="${corLogo}"/><feComposite in2="SourceAlpha" operator="in"/></filter>`
      : '';
    return `<defs>${tecido}${alca}${tinta}
      <linearGradient id="${id}-brilho" x1="0" x2="1"><stop offset="0" stop-color="#fff" stop-opacity="0"/><stop offset=".45" stop-color="#fff" stop-opacity=".22"/><stop offset=".6" stop-color="#fff" stop-opacity="0"/></linearGradient>
      <linearGradient id="${id}-plast" x1="0" x2="1"><stop offset="0" stop-color="#cfe3ec" stop-opacity=".8"/><stop offset=".3" stop-color="#ffffff" stop-opacity=".92"/><stop offset=".55" stop-color="#d9ebf2" stop-opacity=".72"/><stop offset=".78" stop-color="#ffffff" stop-opacity=".85"/><stop offset="1" stop-color="#b7d5e2" stop-opacity=".85"/></linearGradient>
      <radialGradient id="${id}-chao"><stop offset="0" stop-color="#000" stop-opacity=".28"/><stop offset="1" stop-color="#000" stop-opacity="0"/></radialGradient>
    </defs>`;
  }

  // Liner: folha de plástico translúcida saindo de uma boca centrada em (cx, by).
  // sentido -1 sobe (topo, válvula superior, saia); +1 desce (válvula inferior).
  function plastico(cx, by, w, h, id, sentido) {
    const k = sentido || -1, t = by + k * h, x0 = cx - w / 2, x1 = cx + w / 2, P = (x, y) => f1(x) + ',' + f1(y);
    const borda = [[x0 + w * 0.06, t + k * -h * 0.02], [cx - w * 0.26, t + k * h * 0.16], [cx - w * 0.1, t - k * h * 0.08], [cx + w * 0.08, t + k * h * 0.14],
      [cx + w * 0.24, t - k * h * 0.04], [x1 - w * 0.06, t + k * h * 0.1]];
    let d = `M${P(x0, by)} C${P(x0 - w * 0.14, by + k * h * 0.4)} ${P(x0 - w * 0.06, t + k * h * 0.25)} ${P(borda[0][0], borda[0][1])}`;
    for (let i = 1; i < borda.length; i++) {
      const a = borda[i - 1], b = borda[i];
      d += ` Q${P((a[0] + b[0]) / 2, (a[1] + b[1]) / 2 + k * h * (i % 2 ? -0.12 : 0.1))} ${P(b[0], b[1])}`;
    }
    d += ` C${P(x1 + w * 0.08, t + k * h * 0.3)} ${P(x1 + w * 0.14, by + k * h * 0.45)} ${P(x1, by)} Z`;
    const vincos = [0.22, 0.45, 0.68, 0.84].map((f, i) => {
      const x = x0 + w * f, xt = x + (i % 2 ? -1 : 1) * w * 0.05;
      return `M${P(x, by + k * -2)} Q${P(x + w * 0.04, by + k * h * 0.5)} ${P(xt, t + k * h * 0.12)}`;
    }).join(' ');
    return `<g class="dz-liner"><path d="${d}" fill="url(#${id}-plast)" stroke="#8fbfd3" stroke-width="1.1" stroke-linejoin="round"/>
      <path d="${vincos}" fill="none" stroke="#9cc8da" stroke-width=".9" opacity=".8"/>
      <path d="M${P(x0 + w * 0.14, by + k * -3)} Q${P(x0 + w * 0.1, by + k * h * 0.5)} ${P(x0 + w * 0.18, t + k * h * 0.2)}" fill="none" stroke="#fff" stroke-width="2.2" stroke-linecap="round" opacity=".85"/></g>`;
  }

  // Alça em laço: sai de dois pontos da costura do canto e sobe em "U".
  function alca(p, altura, largura, cor, id) {
    const [x, y] = p, a = 9, h = Math.max(10, altura);
    const d = `M${f1(x - a)},${f1(y + 6)} C${f1(x - a)},${f1(y - h)} ${f1(x + a)},${f1(y - h)} ${f1(x + a)},${f1(y + 6)}`;
    const fill = cor === 'carijo' ? `url(#${id}-alc)` : cor;
    return `<path d="${d}" fill="none" stroke="${sombra(cor === 'carijo' ? '#d9d3c4' : cor, -0.35)}" stroke-width="${f1(largura + 2.4)}" stroke-linecap="round"/>
            <path d="${d}" fill="none" stroke="${fill}" stroke-width="${f1(largura)}" stroke-linecap="round"/>
            <path d="M${f1(x - a - largura / 2)},${f1(y + 6)}h${f1(largura)}M${f1(x + a - largura / 2)},${f1(y + 6)}h${f1(largura)}" stroke="${sombra(cor === 'carijo' ? '#d9d3c4' : cor, -0.45)}" stroke-width="1" stroke-dasharray="2 2"/>`;
  }

  // Bico (válvula) em cilindro: centro do topo/base, largura e altura em px.
  function bico(cx, cy, w, h, cor, sentido, cadarco) {
    const ry = w * 0.22, y2 = cy + h * sentido;
    const corpo = `M${f1(cx - w / 2)},${f1(cy)} L${f1(cx - w / 2)},${f1(y2)} A${f1(w / 2)},${f1(ry)} 0 0 ${sentido > 0 ? 0 : 1} ${f1(cx + w / 2)},${f1(y2)} L${f1(cx + w / 2)},${f1(cy)} Z`;
    const boca = sentido < 0 ? `<ellipse cx="${f1(cx)}" cy="${f1(y2)}" rx="${f1(w / 2)}" ry="${f1(ry)}" fill="${sombra(cor === 'carijo' ? '#e8e2d2' : cor, -0.3)}"/>` : '';
    const nY = cy + h * sentido * 0.55;
    const laco = cadarco ? `<path d="M${f1(cx - w / 2 - 1)},${f1(nY)} Q${f1(cx)},${f1(nY + 4)} ${f1(cx + w / 2 + 1)},${f1(nY)}" stroke="#c8a165" stroke-width="2.6" fill="none"/>
      <path d="M${f1(cx + w / 2)},${f1(nY)} q8,-6 12,1 q-6,3 -12,-1 q10,4 9,13" stroke="#c8a165" stroke-width="2" fill="none" stroke-linecap="round"/>` : '';
    return `<path d="${corpo}" fill="url(#ID-tec)" stroke="var(--dz-linha)" stroke-width="1.2"/>
      <path d="${corpo}" fill="#000" fill-opacity="${sentido > 0 ? 0.12 : 0.04}"/>${boca}${laco}`;
  }

  function bigbag(S, id) {
    const b = S.bag || {};
    const L = Math.max(0.3, +b.largura || 0.9), C = Math.max(0.3, +b.comprimento || 0.9), A = Math.max(0.3, +b.altura || 1);
    const cor = corDe(b.cor, b.tecido) || '#f4f2ec';
    const corAlca = corDe(b.corAlca, /carij/i.test(b.alca) ? 'carijó' : '') || '#f4f2ec';
    const imp = String(b.impressao || '').trim(), temImp = imp !== '' && !/^(sem|nao|não|n\/a|-)/i.test(imp);
    const corLogo = temImp ? (corDe(imp.replace(/carij\S*/gi, '')) || null) : null;
    const nAlcas = Math.max(0, Math.round(+b.nAlcas || 4));
    const mPorAlca = nAlcas ? (+b.metrosAlca || 0) / nAlcas : 0;
    const ton = parseFloat(b.alca) || 1.5;
    const temTopo = !!b.tampa, saia = !!b.saia && !b.tampa, aberto = !b.tampa && !b.saia;

    // Escala: cabe o corpo, as alças e os bicos numa caixa de 360 × 330.
    const W = 380, Hc = 360;
    const kx = 0.48, ky = 0.26;                        // fuga da lateral (profundidade C)
    const extraTopo = Math.max(mPorAlca * 0.42, b.valvSup ? (b.valvSup === 'HB' ? 0.62 : 0.5) : 0, saia ? 0.55 : 0) + 0.12;
    const extraBase = b.valvInf ? (b.valvInf === 'HB' ? 0.58 : 0.46) : 0.08;
    const s = Math.min((W - 70) / (L + C * kx), (Hc - 70) / (A + C * ky + extraTopo + extraBase));
    const Lw = L * s, Hh = A * s, dx = C * kx * s, dy = C * ky * s;
    const x0 = (W - (Lw + dx)) / 2 + 4, y0 = 34 + (extraTopo * s) + dy + Hh;
    const FBL = [x0, y0], FBR = [x0 + Lw, y0], FTL = [x0, y0 - Hh], FTR = [x0 + Lw, y0 - Hh];
    const BTR = [FTR[0] + dx, FTR[1] - dy], BTL = [FTL[0] + dx, FTL[1] - dy], BBR = [FBR[0] + dx, FBR[1] - dy];
    const bojo = b.travado ? 0 : Math.min(10, Lw * 0.05);   // tubular estufa; travado fica reto

    const frente = `M${pt(FTL)} L${pt(FTR)} Q${f1(FTR[0] + bojo)},${f1((FTR[1] + FBR[1]) / 2)} ${pt(FBR)} Q${f1((FBL[0] + FBR[0]) / 2)},${f1(y0 + bojo * 0.6)} ${pt(FBL)} Q${f1(FBL[0] - bojo)},${f1((FTL[1] + FBL[1]) / 2)} ${pt(FTL)} Z`;
    const lado = `M${pt(FTR)} L${pt(BTR)} Q${f1(BTR[0] + bojo * 0.7)},${f1((BTR[1] + BBR[1]) / 2)} ${pt(BBR)} L${pt(FBR)} Q${f1(FTR[0] + bojo)},${f1((FTR[1] + FBR[1]) / 2)} ${pt(FTR)} Z`;
    const topo = `M${pt(FTL)} L${pt(FTR)} L${pt(BTR)} L${pt(BTL)} Z`;
    const cTopo = [(FTL[0] + BTR[0]) / 2, (FTL[1] + BTR[1]) / 2];

    const alt = mPorAlca * 0.42 * s;                   // laço de 1 m sobe ~0,42 m
    const larg = Math.min(13, 3.2 + ton * 3.2);        // alça mais forte, fita mais larga
    let cantos;
    if (nAlcas === 1) cantos = [[cTopo, 'f']];
    else if (nAlcas === 2) cantos = [[[(FTL[0] + BTL[0]) / 2, (FTL[1] + BTL[1]) / 2], 'f'], [[(FTR[0] + BTR[0]) / 2, (FTR[1] + BTR[1]) / 2], 'f']];
    else {
      cantos = [[BTL, 't'], [BTR, 't'], [FTL, 'f'], [FTR, 'f']];
      if (nAlcas > 4) cantos.push([[(BTL[0] + BTR[0]) / 2, BTL[1]], 't'], [[(FTL[0] + FTR[0]) / 2, FTL[1]], 'f']);
    }
    const alcas = lado => nAlcas && alt > 0 ? cantos.filter(c => c[1] === lado).map(c => alca(c[0], alt, larg, corAlca, id)).join('') : '';

    let p = `<ellipse cx="${f1(x0 + (Lw + dx) / 2)}" cy="${f1(y0 + (b.valvInf ? extraBase * s : 0) + 8)}" rx="${f1((Lw + dx) * 0.62)}" ry="${f1(14 + dy * 0.3)}" fill="url(#${id}-chao)"/>`;
    p += alcas('t');
    // válvula inferior aparece por baixo do corpo
    if (b.valvInf) {
      const w = (b.valvInf === 'HB' ? 0.4 : 0.32) * s, h = (b.valvInf === 'HB' ? 0.5 : 0.38) * s;
      const cx = x0 + Lw / 2 + dx * 0.5, cy = y0 - dy * 0.5;
      p += bico(cx, cy - 4, w, h, cor, 1, +b.cadarco > 0);
      if (b.liner) p += plastico(cx, cy - 4 + h - 2, w * 0.95, Math.max(16, 0.14 * s), id, 1);
      p += `<path d="M${f1(cx - w * 0.9)},${f1(cy + h * 0.25)} l${f1(w * 1.8)},0 l${f1(-w * 0.25)},${f1(h * 0.35)} l${f1(-w * 1.3)},0 Z" fill="url(#ID-tec)" stroke="var(--dz-linha)" stroke-width="1" opacity=".9"/>`;
    }
    p += `<path d="${lado}" fill="url(#ID-tec)" stroke="var(--dz-linha)" stroke-width="1.4"/><path d="${lado}" fill="#000" fill-opacity=".16"/>`;
    p += `<path d="${frente}" fill="url(#ID-tec)" stroke="var(--dz-linha)" stroke-width="1.4"/>`;
    if (/lamin/i.test(b.tecido)) p += `<path d="${frente}" fill="url(#${id}-brilho)"/>`;
    // costuras dos cantos e travas
    p += `<path d="M${pt(FTR)} L${pt(FBR)}" stroke="var(--dz-linha)" stroke-width="1" stroke-dasharray="3 3" opacity=".6"/>`;
    if (b.travado) {
      const t = Math.min(16, Lw * 0.1);
      p += `<path d="M${f1(FTL[0] + t)},${f1(FTL[1] + 4)} V${f1(FBL[1] - 4)} M${f1(FTR[0] - t)},${f1(FTR[1] + 4)} V${f1(FBR[1] - 4)}" stroke="var(--dz-linha)" stroke-width="1.1" stroke-dasharray="5 4" opacity=".55"/>`;
    }
    // topo: tampa, saia ou boca aberta
    if (temTopo) {
      p += `<path d="${topo}" fill="url(#ID-tec)" stroke="var(--dz-linha)" stroke-width="1.4"/><path d="${topo}" fill="#fff" fill-opacity=".14"/>`;
    } else if (aberto) {
      const i = 0.06;
      const ins = q => [q[0] + (cTopo[0] - q[0]) * i * 2, q[1] + (cTopo[1] - q[1]) * i * 2];
      p += `<path d="${topo}" fill="url(#ID-tec)" stroke="var(--dz-linha)" stroke-width="1.4"/>`;
      p += `<path d="M${pt(ins(FTL))} L${pt(ins(FTR))} L${pt(ins(BTR))} L${pt(ins(BTL))} Z" fill="#000" fill-opacity=".55"/>`;
      if (b.liner) {
        const wl = (ins(FTR)[0] - ins(FTL)[0]) * 0.9;
        p += plastico(cTopo[0], cTopo[1] + dy * 0.18, wl, Math.max(26, 0.3 * s), id, -1);
      }
    }
    if (saia) {
      const h = 0.5 * s, nx = cTopo[0], ny = cTopo[1] - h, r = Math.max(8, Lw * 0.12);
      const pescoco = (q, f) => [nx + (q[0] - nx) * f, ny + (q[1] - ny) * f * 0.25];
      p += `<path d="M${pt(BTL)} L${pt(pescoco(BTL, 0.3))} L${pt(pescoco(BTR, 0.3))} L${pt(BTR)} Z" fill="url(#ID-tec)" stroke="var(--dz-linha)" stroke-width="1.1"/><path d="M${pt(BTL)} L${pt(pescoco(BTL, 0.3))} L${pt(pescoco(BTR, 0.3))} L${pt(BTR)} Z" fill="#000" fill-opacity=".18"/>`;
      p += `<path d="M${pt(FTL)} Q${f1(FTL[0] + 4)},${f1(ny + h * 0.35)} ${f1(nx - r)},${f1(ny + 6)} L${f1(nx + r)},${f1(ny + 6)} Q${f1(FTR[0] + dx * 0.6)},${f1(ny + h * 0.35)} ${pt(BTR)} L${pt(FTR)} Z" fill="url(#ID-tec)" stroke="var(--dz-linha)" stroke-width="1.3"/>`;
      p += `<path d="M${f1(nx - r * 0.6)},${f1(ny + 8)} Q${f1(nx - r * 0.2)},${f1(ny + h * 0.5)} ${f1(nx - r * 0.5)},${f1(FTL[1] - 6)} M${f1(nx + r * 0.5)},${f1(ny + 8)} Q${f1(nx + r * 0.3)},${f1(ny + h * 0.5)} ${f1(nx + r * 0.9)},${f1(FTR[1] - 8)}" stroke="#000" stroke-opacity=".18" stroke-width="1.2" fill="none"/>`;
      p += `<ellipse cx="${f1(nx)}" cy="${f1(ny + 6)}" rx="${f1(r)}" ry="${f1(r * 0.3)}" fill="${cor === 'carijo' ? '#d8d2c2' : sombra(cor, -0.25)}" stroke="var(--dz-linha)" stroke-width="1"/>`;
      if (+b.cadarco > 0) p += `<path d="M${f1(nx - r * 0.9)},${f1(ny + 16)} Q${f1(nx)},${f1(ny + 21)} ${f1(nx + r * 0.9)},${f1(ny + 16)}" stroke="#c8a165" stroke-width="2.6" fill="none"/><path d="M${f1(nx + r * 0.85)},${f1(ny + 16)} q9,-5 12,2 q-7,2 -12,-2 q9,5 7,14" stroke="#c8a165" stroke-width="2" fill="none" stroke-linecap="round"/>`;
    }
    if (saia && b.liner) {
      const nx = cTopo[0], ny = cTopo[1] - 0.5 * s, r = Math.max(8, Lw * 0.12);
      p += plastico(nx, ny + 6, r * 1.7, Math.max(22, 0.22 * s), id, -1);
    }
    if (b.valvSup && temTopo) {
      const w = (b.valvSup === 'HB' ? 0.42 : 0.34) * s, h = (b.valvSup === 'HB' ? 0.55 : 0.42) * s;
      p += `<ellipse cx="${f1(cTopo[0])}" cy="${f1(cTopo[1])}" rx="${f1(w / 2 + 3)}" ry="${f1(w * 0.26)}" fill="#000" fill-opacity=".12"/>`;
      p += bico(cTopo[0], cTopo[1], w, h, cor, -1, +b.cadarco > 0);
      if (b.liner) p += plastico(cTopo[0], cTopo[1] - h + 2, w * 1.05, Math.max(20, 0.2 * s), id, -1);
    }
    // liner por dentro (tracejado) quando o topo não mostra
    if (b.liner && !aberto) {
      const m = 7;
      p += `<path d="M${f1(FTL[0] + m)},${f1(FTL[1] + m)} H${f1(FTR[0] - m)} V${f1(FBR[1] - m)} H${f1(FBL[0] + m)} Z" fill="none" stroke="${escuro(cor) ? '#d6f0fa' : '#2a8fb8'}" stroke-width="1.3" stroke-dasharray="6 4" opacity=".75"/>`;
    }
    // impressão: logo da Dom Bag na frente (tingida quando a impressão cita uma cor)
    if (temImp) {
      const lw = Math.min(Lw * 0.74, 170), lh = lw * 217 / 1108;
      const lx = x0 + (Lw - lw) / 2, ly = FTL[1] + Hh * 0.42 - lh / 2;
      const href = corLogo || !escuro(cor === 'carijo' ? '#f1ede2' : cor) ? LOGO : LOGO_BR;
      p += `<image href="${href}" x="${f1(lx)}" y="${f1(ly)}" width="${f1(lw)}" height="${f1(lh)}"${corLogo ? ` filter="url(#${id}-tinta)"` : ''} opacity=".95"/>`;
    }
    p += alcas('f');
    // cotas
    const cota = 'stroke="var(--dz-cota)" stroke-width="1" fill="none"';
    const yb = y0 + (b.valvInf ? extraBase * s + 4 : 14);
    p += `<path d="M${f1(FBL[0])},${f1(yb - 4)} v8 M${f1(FBR[0])},${f1(yb - 4)} v8 M${f1(FBL[0])},${f1(yb)} H${f1(FBR[0])}" ${cota}/>
      <text x="${f1(x0 + Lw / 2)}" y="${f1(yb + 15)}" text-anchor="middle" class="dz-t">L ${br(L)} m</text>`;
    const xa = x0 - 16;
    p += `<path d="M${f1(xa - 4)},${f1(FTL[1])} h8 M${f1(xa - 4)},${f1(FBL[1])} h8 M${f1(xa)},${f1(FTL[1])} V${f1(FBL[1])}" ${cota}/>
      <text x="${f1(xa - 6)}" y="${f1((FTL[1] + FBL[1]) / 2)}" text-anchor="middle" class="dz-t" transform="rotate(-90 ${f1(xa - 6)} ${f1((FTL[1] + FBL[1]) / 2)})">A ${br(A)} m</text>`;
    p += `<path d="M${f1(FBR[0] + 10)},${f1(FBR[1] + 6)} L${f1(BBR[0] + 10)},${f1(BBR[1] + 6)}" ${cota}/>
      <text x="${f1((FBR[0] + BBR[0]) / 2 + 22)}" y="${f1((FBR[1] + BBR[1]) / 2 + 16)}" text-anchor="middle" class="dz-t">C ${br(C)} m</text>`;

    const itens = [];
    itens.push(`${br(L)} × ${br(C)} × ${br(A)} m`);
    itens.push(`${b.tecido || 'tecido'}${b.cor ? ' ' + String(b.cor).toLowerCase() : ''}${b.travado ? ', travado' : ''}`);
    if (temTopo) itens.push(b.valvSup ? `tampa com válvula superior${b.valvSup === 'HB' ? ' HB' : ''}` : 'tampa');
    else if (saia) itens.push(`saia${b.saia === 'HB' ? ' HB' : ''}`);
    else itens.push('topo aberto');
    if (b.valvSup && !temTopo) itens.push('válvula superior exige tampa: não desenhada');
    if (b.valvInf) itens.push(`válvula inferior${b.valvInf === 'HB' ? ' HB' : ''} com flap`);
    if (nAlcas) itens.push(`${nAlcas} alça${nAlcas > 1 ? 's' : ''} de ${br(mPorAlca, 2)} m (${String(b.alca || '').replace('.', ',')} t)${b.corAlca ? ' ' + String(b.corAlca).toLowerCase() : ''}`);
    if (+b.cadarco > 0) itens.push(`${br(b.cadarco, 1)} m de cadarço`);
    if (b.liner) itens.push(`liner${+b.micra > 0 ? ' ' + br(b.micra * 1000, 0) + ' micras' : ''} (plástico saindo ${b.valvSup && temTopo ? 'pela válvula superior' : saia ? 'pela saia' : aberto ? 'pela boca' : 'por dentro, tracejado'})`);
    if (temImp) itens.push(`impressão: ${imp}`);
    return { svg: montar(id, W, Hc, cor, corAlca, corLogo, p), itens };
  }

  function sacaria(S, id) {
    const sc = S.sac || {};
    const Lc = Math.max(20, +sc.largura || 60), Cc = Math.max(20, +sc.comprimento || 100);
    const cor = corDe(sc.cor, sc.tecido) || '#f4f2ec';
    const cores = Math.max(0, Math.round(+sc.cores || 0));
    const W = 380, Hc = 360;
    const valv = sc.valvulada ? (+sc.valvula || 16) : 0;
    const s = Math.min((W - 90) / Lc, (Hc - 80) / Cc);
    const w = Lc * s, h = Cc * s, x0 = (W - w) / 2 + 6, y0 = 30;
    const b = 4;   // bojo das laterais
    const corpo = `M${f1(x0)},${f1(y0)} H${f1(x0 + w)} Q${f1(x0 + w + b)},${f1(y0 + h / 2)} ${f1(x0 + w)},${f1(y0 + h)} H${f1(x0)} Q${f1(x0 - b)},${f1(y0 + h / 2)} ${f1(x0)},${f1(y0)} Z`;
    let p = `<ellipse cx="${f1(x0 + w / 2)}" cy="${f1(y0 + h + 10)}" rx="${f1(w * 0.6)}" ry="10" fill="url(#${id}-chao)"/>`;
    p += `<path d="${corpo}" fill="url(#ID-tec)" stroke="var(--dz-linha)" stroke-width="1.4"/>`;
    if (/lamin/i.test(sc.tecido)) p += `<path d="${corpo}" fill="url(#${id}-brilho)"/>`;
    p += `<path d="M${f1(x0 + 3)},${f1(y0 + 7)} H${f1(x0 + w - 3)} M${f1(x0 + 3)},${f1(y0 + h - 7)} H${f1(x0 + w - 3)}" stroke="var(--dz-linha)" stroke-width="1" stroke-dasharray="3 2.5" opacity=".7"/>`;
    if (valv) {
      const vw = Math.max(14, valv * s * 0.9), vh = Math.max(10, valv * s * 0.55);
      p += `<path d="M${f1(x0 + w - vw)},${f1(y0)} l${f1(vw * 0.35)},${f1(-vh)} h${f1(vw * 0.65)} v${f1(vh)} Z" fill="url(#ID-tec)" stroke="var(--dz-linha)" stroke-width="1.2"/><path d="M${f1(x0 + w - vw)},${f1(y0)} l${f1(vw * 0.35)},${f1(-vh)} h${f1(vw * 0.65)} v${f1(vh)} Z" fill="#000" fill-opacity=".14"/>`;
    }
    if (sc.liner) p += `<path d="M${f1(x0 + 8)},${f1(y0 + 12)} H${f1(x0 + w - 8)} V${f1(y0 + h - 12)} H${f1(x0 + 8)} Z" fill="none" stroke="${escuro(cor) ? '#d6f0fa' : '#2a8fb8'}" stroke-width="1.3" stroke-dasharray="6 4" opacity=".75"/>`;
    if (cores > 0) {
      const lw = Math.min(w * 0.78, 190), lh = lw * 217 / 1108;
      p += `<image href="${escuro(cor === 'carijo' ? '#f1ede2' : cor) ? LOGO_BR : LOGO}" x="${f1(x0 + (w - lw) / 2)}" y="${f1(y0 + h * 0.4 - lh / 2)}" width="${f1(lw)}" height="${f1(lh)}" opacity=".95"/>`;
    }
    const cota = 'stroke="var(--dz-cota)" stroke-width="1" fill="none"';
    const yb = y0 + h + 22;
    p += `<path d="M${f1(x0)},${f1(yb - 4)} v8 M${f1(x0 + w)},${f1(yb - 4)} v8 M${f1(x0)},${f1(yb)} H${f1(x0 + w)}" ${cota}/><text x="${f1(x0 + w / 2)}" y="${f1(yb + 15)}" text-anchor="middle" class="dz-t">${br(Lc, 0)} cm</text>`;
    const xa = x0 - 18;
    p += `<path d="M${f1(xa - 4)},${f1(y0)} h8 M${f1(xa - 4)},${f1(y0 + h)} h8 M${f1(xa)},${f1(y0)} V${f1(y0 + h)}" ${cota}/><text x="${f1(xa - 6)}" y="${f1(y0 + h / 2)}" text-anchor="middle" class="dz-t" transform="rotate(-90 ${f1(xa - 6)} ${f1(y0 + h / 2)})">${br(Cc, 0)} cm</text>`;
    const itens = [`${br(Lc, 0)} × ${br(Cc, 0)} cm`, sc.tecido || 'tecido'];
    if (valv) itens.push(`valvulada (válvula ${valv} cm)`);
    if (sc.liner) itens.push('com liner');
    itens.push(cores > 0 ? `impressão ${cores} cor${cores > 1 ? 'es' : ''}` : 'sem impressão');
    return { svg: montar(id, W, Hc, cor, null, null, p), itens };
  }

  function montar(id, W, H, cor, corAlca, corLogo, corpo) {
    return `<svg viewBox="0 0 ${W} ${H}" role="img" aria-label="Desenho do produto" xmlns="http://www.w3.org/2000/svg">${defs(id, cor, corAlca, corLogo)}${corpo.replace(/ID-tec/g, id + '-tec')}</svg>`;
  }

  window.corDoTexto = corDe;   // usada também pela ficha técnica
  window.desenhoProduto = function (S, id) {
    try { return S.tipo === 'sacaria' ? sacaria(S, id || 'dz') : bigbag(S, id || 'dz'); }
    catch (e) { return { svg: '', itens: ['Não consegui desenhar: ' + esc(e.message)] }; }
  };
}());
