// ══════════════════════════════════════════════════════════════════════
//  DOMBAG — BI da Produção (/pcp/bi)
//  Busca os dados dos blocos ligados a cada 15 s e desenha cada bloco
//  (BLOCOS abaixo: um desenhista por bloco de BIP_BLOCOS) com os mesmos
//  componentes do Dashboard: kpi-card, panel, dash-row, dw-pill e gráficos
//  Chart.js nas cores do tema. Também escala o painel para caber na área,
//  cuida da tela cheia, de Personalizar e de Metas.
// ══════════════════════════════════════════════════════════════════════
(function () {
  'use strict';

  const CFG = window.BIP_CONFIG || { blocos: {}, destinos: [] };
  const DESTINOS = new Set(CFG.destinos || []);
  const CHAVE_BLOCOS = 'bip_blocos_v2';
  const ATUALIZAR_MS = 15000;
  const REF_W = 1280, REF_H = 760;          // tamanho mínimo de desenho do painel
  const LARGURA_MOVEL = 900;                // abaixo disso (fora da tela cheia) vira página rolável

  const area = document.getElementById('bipArea');
  const painel = document.getElementById('bipPainel');
  let dados = null;
  let ligados = carregarBlocos();

  // ── Formatação ─────────────────────────────────────────────────────────
  const fmt = (n, casas) => Number(n || 0).toLocaleString('pt-BR', { minimumFractionDigits: casas || 0, maximumFractionDigits: casas || 0 });
  const esc = v => String(v == null ? '' : v).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const pct = (a, b) => b > 0 ? a / b * 100 : 0;
  const DIAS_SEM = ['dom', 'seg', 'ter', 'qua', 'qui', 'sex', 'sáb'];
  const MESES = ['jan', 'fev', 'mar', 'abr', 'mai', 'jun', 'jul', 'ago', 'set', 'out', 'nov', 'dez'];
  const dataBr = d => d ? d.slice(8, 10) + '/' + d.slice(5, 7) : '';
  const diaSem = d => DIAS_SEM[new Date(d + 'T12:00:00').getDay()];
  function duracao(seg) {
    const m = Math.round(seg / 60);
    if (m < 60) return m + ' min';
    const h = Math.floor(m / 60), r = m % 60;
    return h + 'h' + (r ? String(r).padStart(2, '0') : '');
  }
  function nomeCurto(n) {
    const p = String(n || '').toLowerCase().split(/\s+/).filter(Boolean)
      .map(x => x.length > 2 ? x[0].toUpperCase() + x.slice(1) : x);
    return p.length > 2 ? p[0] + ' ' + p[p.length - 1] : p.join(' ');
  }
  // Cor do cartão pela razão realizado/esperado
  const corRazao = r => r >= 1 ? 'teal' : r >= 0.8 ? 'amber' : 'red';
  const preenchimento = r => r >= 1 ? 'ok' : r >= 0.8 ? 'meio' : 'ruim';

  // Ícones (os mesmos dos widgets de produção do Dashboard)
  const ICONES = {
    ok: '<path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/>',
    ritmo: '<polyline points="22 12 18 12 15 21 9 3 6 12 2 12"/>',
    barras: '<line x1="18" y1="20" x2="18" y2="10"/><line x1="12" y1="20" x2="12" y2="4"/><line x1="6" y1="20" x2="6" y2="14"/>',
    caixa: '<path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/>',
    pessoas: '<path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>',
    alvo: '<circle cx="12" cy="12" r="10"/><circle cx="12" cy="12" r="6"/><circle cx="12" cy="12" r="2"/>',
    alerta: '<path d="M10.29 3.86 1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/>',
  };
  const svg = i => '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' + i + '</svg>';

  // Link para a tela de origem, só se o usuário puder abri-la
  function link(caminho, params) {
    if (!DESTINOS.has(caminho)) return null;
    const q = params ? new URLSearchParams(params).toString() : '';
    return caminho + (q ? '?' + q : '');
  }
  function tag(href, cls, dentro, titulo) {
    const t = titulo ? ' title="' + esc(titulo) + '"' : '';
    return href
      ? '<a class="' + cls + '" href="' + esc(href) + '"' + t + '>' + dentro + '</a>'
      : '<div class="' + cls + '"' + t + '>' + dentro + '</div>';
  }

  // Cartão de KPI (kpi-card do sistema)
  function kpi(o) {
    let h = '<div class="kpi-header"><span class="kpi-label">' + esc(o.rot) + '</span><div class="kpi-icon">' + svg(o.icone) + '</div></div>' +
      '<div class="kpi-value">' + o.val + (o.un ? '<small>' + esc(o.un) + '</small>' : '') + '</div>';
    if (o.barra != null) {
      h += '<div class="kpi-meta-bar"><div class="kpi-meta-fill ' + (o.fill || '') + '" style="width:' + Math.min(100, Math.max(0, o.barra)).toFixed(1) + '%"></div>' +
        (o.marca != null ? '<span class="bip-marca" style="left:' + Math.min(100, Math.max(0, o.marca)).toFixed(1) + '%"></span>' : '') + '</div>';
    }
    if (o.sub) h += '<div class="kpi-footer">' + o.sub + '</div>';
    if (o.rodape) h += '<div class="kpi-footer">' + o.rodape + '</div>';
    if (o.acao) {
      return '<button type="button" class="kpi-card dw-kpi bip-kpi bip-kpi-acao ' + (o.cor || 'blue') + '" data-acao="' + esc(o.acao) + '"' +
        (o.titulo ? ' title="' + esc(o.titulo) + '"' : '') + '>' + h + '</button>';
    }
    return tag(o.href, 'kpi-card dw-kpi bip-kpi ' + (o.cor || 'blue'), h);
  }

  // Painel (panel do sistema): título, extra à direita e "Abrir →"
  function painelHtml(bloco, corpo, extra, acao) {
    return '<div class="panel dw-panel">' +
      '<div class="panel-header"><span class="panel-title">' + esc(CFG.blocos[bloco].titulo) + '</span>' +
      '<span class="dw-head-r">' + (extra ? '<span class="bip-extra">' + extra + '</span>' : '') +
      (acao && acao.href ? '<a class="panel-action" href="' + esc(acao.href) + '">' + esc(acao.rot || 'Abrir') + ' →</a>' : '') +
      '</span></div><div class="dw-body">' + corpo + '</div></div>';
  }

  // Linha de lista (dash-row do sistema)
  function linha(o) {
    const dentro = (o.antes || '') +
      '<div class="dash-row-main"><div class="dash-row-t">' + o.t + '</div>' +
      (o.s ? '<div class="dash-row-s">' + o.s + '</div>' : '') +
      (o.barra != null ? '<div class="dash-bar"><div class="dash-bar-fill ' + (o.fill || '') + '" style="width:' + Math.min(100, Math.max(0, o.barra)).toFixed(1) + '%"></div></div>' : '') +
      '</div><div class="dash-row-r"><span class="dash-row-v">' + o.v + '</span>' + (o.vs ? '<span class="dw-hora">' + o.vs + '</span>' : '') + '</div>';
    return tag(o.href, 'dash-row' + (o.cls ? ' ' + o.cls : ''), dentro, o.titulo);
  }
  const vazio = txt => '<div class="empty-row">' + esc(txt) + '</div>';
  const vivoPonto = '<span class="dash-live"></span>';

  // ══════════════════════════════════════════════════════════════════════
  //  Blocos: cada um recebe os dados e devolve {html, grafico?}
  // ══════════════════════════════════════════════════════════════════════
  const BLOCOS = {
    k_hoje(d) {
      const p = d.pronto, m = d.metas;
      const perc = pct(p.hoje_bag, m.dia);
      return {
        html: kpi({
          rot: 'Bags hoje', icone: ICONES.ok, val: fmt(p.hoje_bag), cor: perc >= 100 ? 'teal' : 'blue',
          barra: m.dia > 0 ? perc : null, fill: perc >= 100 ? 'ok' : '',
          sub: m.dia > 0 ? fmt(perc) + '% da meta do dia (<b>' + fmt(m.dia) + '</b>)' : 'sem meta do dia',
          rodape: (p.ref_dia ? dataBr(p.ref_dia) + ': <b>' + fmt(p.ref_bag) + '</b>' : '') +
            (m.dia > 0 && p.hoje_bag < m.dia ? (p.ref_dia ? ' · ' : '') + 'faltam <b>' + fmt(m.dia - p.hoje_bag) + '</b>' : ''),
          href: link('/relatorios/producao', { data: d.hoje }),
        }),
      };
    },

    k_ritmo(d) {
      const h = d.hora, m = d.metas, atual = d.hora_atual;
      const completas = Object.keys(h.hoje).map(Number).filter(x => x < atual);
      const media = completas.length ? completas.reduce((a, x) => a + h.hoje[x], 0) / completas.length : 0;
      const r = m.hora > 0 ? h.ultima_hora / m.hora : null;
      return {
        html: kpi({
          rot: 'Ritmo da última hora', icone: ICONES.ritmo, val: fmt(h.ultima_hora), un: 'bags/h',
          cor: r == null || h.ultima_hora === 0 ? 'blue' : corRazao(r),
          barra: r != null ? r * 100 : null, fill: r != null ? preenchimento(r) : '',
          sub: m.hora > 0 ? fmt(r * 100) + '% do ritmo da meta (<b>' + fmt(m.hora) + '</b>/h)' : 'leituras da Análise de bag',
          rodape: media > 0 ? 'média das horas fechadas hoje: <b>' + fmt(media) + '</b>/h' : 'sem horas fechadas hoje',
          href: link('/pcp/tempo-real'),
        }),
      };
    },

    k_mes(d) {
      const p = d.pronto, m = d.metas;
      const perc = pct(p.mes_bag, m.mes);
      const r = m.mes > 0 && p.projecao_mes > 0 ? p.projecao_mes / m.mes : null;
      return {
        html: kpi({
          rot: 'Bags no mês', icone: ICONES.barras, val: fmt(p.mes_bag), cor: r == null ? 'blue' : corRazao(r),
          barra: m.mes > 0 ? perc : null, fill: r != null ? preenchimento(r) : '',
          marca: m.mes > 0 && m.uteis_mes > 0 ? pct(m.uteis_mes - m.uteis_depois, m.uteis_mes) : null,
          sub: m.mes > 0 ? fmt(perc) + '% da meta (<b>' + fmt(m.mes) + '</b>)' : 'sem meta do mês',
          rodape: p.projecao_mes > 0 ? 'no ritmo atual fecha em <b>~' + fmt(p.projecao_mes) + '</b>' : 'sem dias fechados no mês',
          href: link('/pcp/painel-funcionarios', { data_ini: d.hoje.slice(0, 8) + '01', data_fim: d.hoje, atp_codigo: 7 }),
        }),
      };
    },

    // Meta: quanto falta e quanto é preciso por dia útil para bater o mês. Clicar abre Metas.
    k_meta(d) {
      const p = d.pronto, m = d.metas;
      const alvo = { acao: 'metas', titulo: 'Clique para ver ou mudar as metas' };
      if (!(m.mes > 0)) {
        return { html: kpi(Object.assign(alvo, { rot: 'Meta do mês', icone: ICONES.alvo, val: '—', cor: 'blue', sub: 'nenhuma meta definida', rodape: 'clique para definir' })) };
      }
      const hojeUtil = [1, 2, 3, 4, 5].includes(new Date(d.hoje + 'T12:00:00').getDay());
      const diasRest = m.uteis_depois + (hojeUtil ? 1 : 0);
      const semHoje = p.mes_bag - (hojeUtil ? p.hoje_bag : 0);
      const falta = Math.max(0, m.mes - p.mes_bag);
      const porDia = diasRest > 0 ? Math.max(0, m.mes - semHoje) / diasRest : 0;
      const r = p.media_dia > 0 && porDia > 0 ? p.media_dia / porDia : null;
      const batida = falta === 0;
      return {
        html: kpi(Object.assign(alvo, {
          rot: 'Meta do mês', icone: ICONES.alvo,
          val: batida ? 'Batida' : fmt(porDia), un: batida ? '' : 'bags/dia',
          cor: batida ? 'teal' : (r == null ? 'blue' : corRazao(r)),
          barra: pct(p.mes_bag, m.mes), fill: batida ? 'ok' : (r != null ? preenchimento(r) : ''),
          sub: batida ? '<b>' + fmt(p.mes_bag) + '</b> de <b>' + fmt(m.mes) + '</b> bags'
            : 'faltam <b>' + fmt(falta) + '</b> em <b>' + diasRest + '</b> ' + (diasRest === 1 ? 'dia útil' : 'dias úteis'),
          rodape: p.media_dia > 0 ? 'média do mês <b>' + fmt(p.media_dia) + '</b>/dia' : 'meta: <b>' + fmt(m.mes) + '</b> bags',
        })),
      };
    },

    k_sacaria(d) {
      const p = d.pronto;
      return {
        html: kpi({
          rot: 'Sacarias prontas hoje', icone: ICONES.caixa, val: fmt(p.hoje_sac), cor: 'amber',
          sub: 'no mês: <b>' + fmt(p.mes_sac) + '</b>',
          rodape: 'Análise, Corte ou fechamento da OP',
          href: link('/relatorios/producao', { data: d.hoje }),
        }),
      };
    },

    k_agora(d) {
      const a = d.agora;
      return {
        html: kpi({
          rot: 'Produzindo agora', icone: ICONES.pessoas, val: fmt(a.funcionarios), un: a.funcionarios === 1 ? 'pessoa' : 'pessoas',
          cor: 'teal',
          sub: '<b>' + fmt(a.ops) + '</b> ' + (a.ops === 1 ? 'OP' : 'OPs') + ' com apontamento aberto',
          rodape: a.funcionarios > 0 ? vivoPonto + 'ao vivo no Yzidro' : 'ninguém com apontamento aberto',
          href: link('/pcp/tempo-real'),
        }),
      };
    },

    k_defeitos(d) {
      const f = d.defeitos, bags = d.pronto ? d.pronto.hoje_bag : 0;
      const taxa = pct(f.hoje, bags);
      const top = f.top && f.top[0] ? f.top[0].defeito : '';
      return {
        html: kpi({
          rot: 'Defeitos hoje', icone: ICONES.alerta, val: fmt(f.hoje), un: f.hoje === 1 ? 'peça' : 'peças',
          cor: f.hoje === 0 || taxa <= 1 ? 'teal' : taxa <= 3 ? 'amber' : 'red',
          sub: bags > 0 ? '<b>' + fmt(taxa, 1) + '%</b> dos bags analisados' + (top ? ' · ' + esc(top) : '') : (top ? esc(top) : 'nenhum bag analisado hoje'),
          rodape: f.pendentes > 0
            ? '<b>' + fmt(f.pendentes) + '</b> aguardando correção em <b>' + fmt(f.pend_ops) + '</b> ' + (f.pend_ops === 1 ? 'OP' : 'OPs')
            : 'nenhum bag aguardando correção',
          href: link('/relatorios/defeitos', { data_ini: d.hoje, data_fim: d.hoje }),
        }),
      };
    },

    hora(d) {
      const h = d.hora, m = d.metas, atual = d.hora_atual;
      const horas = Object.keys(h.hoje).concat(Object.keys(h.ref)).map(Number);
      const temHoje = Object.keys(h.hoje).length > 0;
      const ini = Math.min(7, ...horas.concat([7]));
      const fim = Math.max(17, ...horas.concat([temHoje ? atual : 17]));
      const destino = link('/pcp/painel-funcionarios', { data_ini: d.hoje, data_fim: d.hoje, atp_codigo: 7 });
      const labels = [], hoje = [], ref = [], parcial = [];
      for (let x = ini; x <= fim; x++) {
        labels.push(String(x).padStart(2, '0') + 'h');
        hoje.push(h.hoje[x] || 0);
        ref.push(h.ref[x] || null);
        parcial.push(x === atual && temHoje);
      }
      // Comparação justa: só horas já fechadas, hoje x último dia com produção
      let hojeAte = 0, refAte = 0;
      Object.keys(h.hoje).forEach(x => { if (+x < atual) hojeAte += h.hoje[x]; });
      Object.keys(h.ref).forEach(x => { if (+x < atual) refAte += h.ref[x]; });
      const cls = refAte > 0 ? (hojeAte >= refAte ? 'up' : hojeAte >= refAte * 0.9 ? 'meio' : 'down') : '';
      const extra = h.ref_dia && (hojeAte || refAte)
        ? 'até as ' + String(atual).padStart(2, '0') + 'h: hoje <b class="' + cls + '">' + fmt(hojeAte) + '</b> · ' + dataBr(h.ref_dia) + ' <b>' + fmt(refAte) + '</b>'
        : '';
      return {
        html: painelHtml('hora', '<div class="bip-grafico"><canvas></canvas></div>', extra, { href: destino, rot: 'Por funcionário' }),
        grafico: {
          labels: labels, valores: hoje, parcial: parcial, rotulo: 'Bags analisados hoje',
          ref: h.ref_dia ? ref : null, refRot: h.ref_dia ? diaSem(h.ref_dia) + ' ' + dataBr(h.ref_dia) : '',
          meta: m.hora, metaRot: 'Ritmo da meta (' + fmt(m.hora) + '/h)',
          links: labels.map(() => destino),
        },
      };
    },

    etapas(d) {
      const e = d.etapas;
      let corpo;
      if (!e.lista.length) {
        corpo = vazio('Nenhuma etapa apontada hoje.');
      } else {
        const maxUn = {};
        e.lista.forEach(x => { maxUn[x.unidade] = Math.max(maxUn[x.unidade] || 0, x.qtd); });
        corpo = '<div class="bip-lista">' + e.lista.map(x => linha({
          t: esc(x.nome) + (x.pronto ? '<span class="dw-badge teal">bag pronto</span>' : '') + (x.tipo === 'SACARIA' ? '<span class="dw-badge amber">sacaria</span>' : ''),
          s: (x.agora ? vivoPonto + fmt(x.agora) + ' produzindo · ' : '') + fmt(x.pessoas) + (x.pessoas === 1 ? ' pessoa' : ' pessoas') + ' hoje · ' + fmt(x.ops) + (x.ops === 1 ? ' OP' : ' OPs'),
          barra: pct(x.qtd, maxUn[x.unidade]), fill: x.pronto ? 'ok' : '',
          v: fmt(x.qtd) + '<small>' + esc(x.unidade) + '</small>',
          vs: x.ult_hora != null ? '<b>+' + fmt(x.ult_hora) + '</b> na última hora' : '',
          cls: x.pronto ? 'bip-etapa-pronta' : '',
          href: link('/pcp/painel-funcionarios', { data_ini: d.hoje, data_fim: d.hoje, atp_codigo: x.atp }),
        })).join('') + '</div>';
      }
      const paradas = e.paradas.filter(p => p.seg >= 60);
      const total = paradas.reduce((a, p) => a + p.seg, 0);
      corpo += '<div class="bip-paradas"><div class="dw-sub">Paradas com motivo hoje' + (total ? ' · ' + duracao(total) : '') + '</div>' +
        (paradas.length
          ? '<div class="dw-pills">' + paradas.slice(0, 6).map(p => '<div class="dw-pill amber"><span class="dw-pill-v">' + duracao(p.seg) + '</span><span class="dw-pill-l">' +
              (p.aberta ? 'agora · ' : '') + esc(p.motivo) + '</span></div>').join('') + '</div>'
          : '<div class="dw-pills"><span class="dw-hora">nenhuma</span></div>') + '</div>';
      return { html: painelHtml('etapas', corpo, e.lista.length ? '<b>' + e.lista.length + '</b> ' + (e.lista.length === 1 ? 'etapa' : 'etapas') : '', { href: link('/pcp/tempo-real'), rot: 'Tempo real' }) };
    },

    ops(d) {
      const ops = (d.ops || []).slice().sort((a, b) => (b.funcs - a.funcs) || (a.op - b.op));
      const corpo = !ops.length ? vazio('Nenhuma OP com apontamento aberto agora.') : '<div class="bip-lista">' + ops.map(o => {
        const p = pct(o.lido, o.pedido);
        return linha({
          t: '<span style="color:var(--blue-light)">OP ' + o.op + '</span> · ' + esc(o.cliente || '—'),
          s: fmt(o.lido) + (o.pedido > 0 ? ' de ' + fmt(o.pedido) : '') + ' ' + esc(o.unidade) + ' prontos · ' + esc(o.etapas || 'sem etapa') + ' · ' + fmt(o.funcs) + (o.funcs === 1 ? ' pessoa' : ' pessoas'),
          barra: Math.min(100, p), fill: p >= 100 ? 'ok' : '',
          v: o.pedido > 0 ? fmt(Math.min(p, 999)) + '%' : fmt(o.lido),
          href: link('/pcp/rastreabilidade', { campo: 'op', q: o.op }), titulo: o.produto,
        });
      }).join('') + '</div>';
      return { html: painelHtml('ops', corpo, ops.length ? '<b>' + ops.length + '</b> ' + (ops.length === 1 ? 'OP' : 'OPs') : '', { href: link('/pcp/painel-ops'), rot: 'Painel de OPs' }) };
    },

    pessoas(d) {
      const ps = d.pessoas || [];
      let corpo = vazio('Ninguém produziu hoje ainda.'), extra = '';
      if (ps.length) {
        const maxUn = {};
        ps.forEach(p => { maxUn[p.unidade] = Math.max(maxUn[p.unidade] || 0, p.qtd); });
        corpo = '<div class="bip-lista bip-pessoas">' + ps.map((p, i) => linha({
          antes: '<span class="bip-pos">' + (i + 1) + '</span>',
          t: (p.agora ? vivoPonto : '') + esc(nomeCurto(p.nome)),
          s: esc(p.etapa) + (p.etapas > 1 ? ' +' + (p.etapas - 1) : ''),
          barra: pct(p.qtd, maxUn[p.unidade]), fill: p.bags > 0 ? 'ok' : '',
          v: fmt(p.qtd) + '<small>' + esc(p.unidade === 'bags analisados' ? 'bags' : p.unidade === 'sacarias' ? 'sac.' : p.unidade) + '</small>',
          href: link('/pcp/painel-funcionarios', { data_ini: d.hoje, data_fim: d.hoje, fu_codigo: p.fu }), titulo: p.nome,
        })).join('') + '</div>';
        extra = '<b>' + ps.length + '</b> ' + (ps.length === 1 ? 'pessoa' : 'pessoas') + ' · <b>' + ps.filter(p => p.bags > 0).length + '</b> na Análise';
      }
      return { html: painelHtml('pessoas', corpo, extra, { href: link('/pcp/bi-individual'), rot: 'BI Individual' }) };
    },

    dias(d) {
      const p = d.pronto, m = d.metas;
      const serie = p.serie.filter(x => x.bag > 0 || x.dia === d.hoje);
      return {
        html: painelHtml('dias', '<div class="bip-grafico"><canvas></canvas></div>',
          p.media_dia > 0 ? 'média do mês <b>' + fmt(p.media_dia) + '</b>/dia' : '', { href: link('/relatorios/producao', { data: d.hoje }), rot: 'Relatório' }),
        grafico: {
          labels: serie.map(x => diaSem(x.dia) + ' ' + x.dia.slice(8, 10)), valores: serie.map(x => x.bag),
          parcial: serie.map(x => x.dia === d.hoje), rotulo: 'Bags analisados',
          meta: m.dia, metaRot: 'Meta do dia (' + fmt(m.dia) + ')',
          links: serie.map(x => link('/relatorios/producao', { data: x.dia })),
        },
      };
    },

    mensal(d) {
      const ms = d.mensal, m = d.metas, mesAtual = Number(d.hoje.slice(5, 7));
      const total = ms.meses.reduce((a, v) => a + v, 0);
      return {
        html: painelHtml('mensal', '<div class="bip-grafico"><canvas></canvas></div>', ms.ano + ': <b>' + fmt(total) + '</b> bags'),
        grafico: {
          labels: MESES.slice(), valores: ms.meses, parcial: ms.meses.map((v, i) => i + 1 === mesAtual), rotulo: 'Bags analisados',
          meta: m.mes, metaRot: 'Meta do mês (' + fmt(m.mes) + ')',
          links: ms.meses.map((v, i) => {
            if (i + 1 > mesAtual) return null;
            const mm = String(i + 1).padStart(2, '0');
            const fimMes = i + 1 === mesAtual ? d.hoje : ms.ano + '-' + mm + '-' + new Date(ms.ano, i + 1, 0).getDate();
            return link('/pcp/painel-funcionarios', { data_ini: ms.ano + '-' + mm + '-01', data_fim: fimMes, atp_codigo: 7 });
          }),
        },
      };
    },
  };

  // ── Gráficos (Chart.js, mesmo visual do Dashboard) ─────────────────────
  const graficos = new Map();   // canvas -> Chart
  const cor = v => (window.dombagCor ? dombagCor(v) : '') || '#0cb7f2';
  function alfa(c, a) {
    const m = /^#([0-9a-f]{6})$/i.exec((c || '').trim());
    if (!m) return c;
    const n = parseInt(m[1], 16);
    return 'rgba(' + (n >> 16) + ',' + ((n >> 8) & 255) + ',' + (n & 255) + ',' + a + ')';
  }
  function fmtCurto(v) {
    const a = Math.abs(v);
    if (a >= 1e3) return (v / 1e3).toLocaleString('pt-BR', { maximumFractionDigits: a < 1e4 ? 1 : 0 }) + ' mil';
    return fmt(v);
  }
  // Valor em cima de cada barra (painel de TV: sem precisar passar o mouse)
  const valoresNasBarras = {
    id: 'bipValores',
    afterDatasetsDraw(ch) {
      const meta = ch.getDatasetMeta(0);
      if (!meta || meta.hidden) return;
      const c = ch.ctx;
      c.save();
      c.fillStyle = cor('--text-primary');
      c.font = '600 11px ' + (getComputedStyle(document.body).fontFamily || 'sans-serif');
      c.textAlign = 'center';
      c.textBaseline = 'bottom';
      meta.data.forEach((bar, i) => {
        const v = ch.data.datasets[0].data[i];
        if (v > 0 && bar.width >= 14) c.fillText(fmt(v), bar.x, bar.y - 3);
      });
      c.restore();
    },
  };

  function criarGrafico(canvas, g, animar) {
    if (typeof Chart === 'undefined') return;
    const azul = cor('--blue-light'), ambar = cor('--amber'), muted = cor('--text-muted'), borda = cor('--border');
    const max = Math.max(1, ...g.valores, ...(g.ref || []).map(v => v || 0));
    // A meta só entra se estiver perto dos dados; muito acima, achataria as barras
    const metaVisivel = g.meta > 0 && g.meta <= max * 1.6;
    const datasets = [{
      label: g.rotulo, data: g.valores, type: 'bar', order: 2,
      backgroundColor: g.valores.map((v, i) => g.parcial[i] ? alfa(azul, .28) : alfa(azul, .6)),
      borderColor: azul, borderWidth: 1, borderRadius: 4, maxBarThickness: 56,
    }];
    if (g.ref) {
      datasets.push({ label: g.refRot, data: g.ref, type: 'line', order: 1, showLine: false,
        pointStyle: 'line', pointRadius: 11, pointHoverRadius: 12, pointBorderWidth: 3, borderColor: muted, backgroundColor: muted });
    }
    if (metaVisivel) {
      datasets.push({ label: g.metaRot, data: g.valores.map(() => g.meta), type: 'line', order: 0,
        borderColor: ambar, borderWidth: 2, borderDash: [6, 5], pointRadius: 0, pointHoverRadius: 0, fill: false });
    }
    const chart = new Chart(canvas, {
      type: 'bar',
      data: { labels: g.labels, datasets: datasets },
      plugins: [valoresNasBarras],
      options: {
        responsive: true, maintainAspectRatio: false, animation: animar ? undefined : false,
        layout: { padding: { top: 16 } },
        interaction: { mode: 'index', intersect: false },
        plugins: {
          legend: { labels: { color: muted, boxWidth: 12, font: { size: 11 }, sort: (a, b) => a.datasetIndex - b.datasetIndex } },
          tooltip: {
            callbacks: {
              label: c => ' ' + c.dataset.label + ': ' + fmt(c.raw),
              footer: items => {
                const url = items[0] ? g.links[items[0].dataIndex] : null;
                return url && window.DombagIrPara ? '→ ' + DombagIrPara.texto(url) : '';
              },
            },
          },
          subtitle: {
            display: g.meta > 0 && !metaVisivel, align: 'end', color: ambar, font: { size: 11, weight: '600' },
            text: g.metaRot + ' ↑ acima do gráfico', padding: { bottom: 2 },
          },
        },
        scales: {
          x: { grid: { display: false }, ticks: { color: muted, font: { size: 10.5 }, maxRotation: 0, autoSkip: true } },
          y: { beginAtZero: true, suggestedMax: max * 1.12, grid: { color: borda }, ticks: { color: muted, font: { size: 10.5 }, callback: v => fmtCurto(v) } },
        },
        onHover: (ev, els) => { ev.native.target.style.cursor = els.length && g.links[els[0].index] ? 'pointer' : 'default'; },
        onClick: (ev, els) => { const url = els[0] ? g.links[els[0].index] : null; if (url) location.href = url; },
      },
    });
    graficos.set(canvas, chart);
  }

  // ── Desenhar ───────────────────────────────────────────────────────────
  let primeiraVez = true;
  function desenhar() {
    if (!dados) return;
    graficos.forEach(ch => ch.destroy());
    graficos.clear();
    ligados.forEach(b => {
      const sec = painel.querySelector('[data-b="' + b + '"]');
      const fn = BLOCOS[b];
      if (!sec || !fn) return;
      const corpo = sec.querySelector('.bip-corpo');
      let r;
      try { r = fn(dados); } catch (e) {
        console.error(b, e);
        r = { html: '<div class="dw-erro">Não foi possível montar este bloco.</div>' };
      }
      corpo.innerHTML = r.html;
      sec._grafico = r.grafico || null;
      const cv = corpo.querySelector('canvas');
      if (cv && r.grafico) criarGrafico(cv, r.grafico, primeiraVez);
    });
    primeiraVez = false;
    agendarCorte();
  }
  // Mede depois do layout e de novo quando as fontes terminam de carregar
  function agendarCorte() {
    requestAnimationFrame(cortarListas);
    setTimeout(cortarListas, 400);
  }
  if (document.fonts && document.fonts.ready) document.fonts.ready.then(() => cortarListas());

  // Na tela sem rolagem, linha que não cabe inteira fica escondida (nunca pela metade)
  function cortarListas() {
    const movel = document.body.classList.contains('bip-movel');
    painel.querySelectorAll('.bip-lista').forEach(lista => {
      const itens = Array.from(lista.children);
      itens.forEach(i => { i.style.visibility = ''; });
      if (movel) return;
      const limite = lista.clientHeight;
      itens.forEach(i => { if (i.offsetTop + i.offsetHeight > limite + 1) i.style.visibility = 'hidden'; });
    });
  }

  // Troca de tema: refaz os gráficos com as cores novas
  window.addEventListener('dombag:tema', desenhar);

  // ── Dados ──────────────────────────────────────────────────────────────
  const vivo = document.getElementById('bipVivo');
  const vivoTxt = document.getElementById('bipVivoTxt');
  const erroEl = document.getElementById('bipErro');
  let buscando = false;

  async function atualizar() {
    if (buscando) return;
    buscando = true;
    try {
      const r = await fetch('?acao=dados&blocos=' + encodeURIComponent(ligados.join(',')), {
        credentials: 'same-origin', headers: { 'Accept': 'application/json' },
      });
      if (r.redirected || !(r.headers.get('content-type') || '').includes('json')) {
        location.reload();             // sessão expirou: o login traz de volta
        return;
      }
      const d = await r.json();
      if (d.erro) throw new Error(d.erro);
      dados = d;
      document.getElementById('bipAtualizado').textContent = d.atualizado_em || '';
      vivo.classList.remove('erro');
      vivoTxt.textContent = 'Ao vivo';
      erroEl.hidden = true;
      desenhar();
    } catch (e) {
      vivo.classList.add('erro');
      vivoTxt.textContent = 'Sem conexão';
      erroEl.textContent = (e && e.message && !/fetch|network|JSON/i.test(e.message)) ? e.message : 'Não foi possível atualizar agora. Tentando de novo…';
      erroEl.hidden = false;
      ajustarEscala();
    } finally {
      buscando = false;
    }
  }
  setInterval(() => { if (!document.hidden) atualizar(); }, ATUALIZAR_MS);
  document.addEventListener('visibilitychange', () => { if (!document.hidden) atualizar(); });

  // ── Blocos ligados (salvos no navegador) ───────────────────────────────
  function padrao() { return Object.keys(CFG.blocos).filter(k => CFG.blocos[k].padrao); }
  //  Bloco novo do padrão aparece também para quem já tinha personalizado:
  //  CHAVE_VISTOS guarda os blocos que existiam na última vez.
  const CHAVE_VISTOS = 'bip_blocos_vistos';
  function carregarBlocos() {
    const todos = Object.keys(CFG.blocos);
    let v = null;
    try {
      const s = JSON.parse(localStorage.getItem(CHAVE_BLOCOS) || 'null');
      if (Array.isArray(s)) v = s.filter(k => CFG.blocos[k]);
      const vistos = JSON.parse(localStorage.getItem(CHAVE_VISTOS) || 'null');
      if (v && v.length && Array.isArray(vistos)) {
        const novos = todos.filter(k => CFG.blocos[k].padrao && !vistos.includes(k));
        if (novos.length) v = todos.filter(k => v.includes(k) || novos.includes(k));
      }
      localStorage.setItem(CHAVE_VISTOS, JSON.stringify(todos));
    } catch (e) {}
    return v && v.length ? v : padrao();
  }
  function aplicarBlocos() {
    painel.querySelectorAll('.bip-bloco').forEach(sec => { sec.hidden = !ligados.includes(sec.dataset.b); });
    painel.querySelectorAll('.bip-linha').forEach(l => { l.hidden = !l.querySelector('.bip-bloco:not([hidden])'); });
  }

  // ── Escala: o painel ocupa a área inteira, sem rolagem ─────────────────
  //  Fora da tela cheia nunca fica maior que o normal (mesmo tamanho do
  //  Dashboard); em tela cheia (TV) cresce até preencher.
  function telaCheia() { return document.body.classList.contains('bip-tela-cheia'); }
  function ajustarEscala() {
    const movel = !telaCheia() && window.innerWidth < LARGURA_MOVEL;
    document.body.classList.toggle('bip-movel', movel);
    if (movel) {
      painel.style.transform = painel.style.width = painel.style.height = '';
    } else {
      const W = area.clientWidth, H = area.clientHeight;
      if (!W || !H) return;
      const s = Math.max(0.5, Math.min(telaCheia() ? 2.4 : 1, Math.min(W / REF_W, H / REF_H)));
      painel.style.width = (W / s) + 'px';
      painel.style.height = (H / s) + 'px';
      painel.style.transform = s === 1 ? '' : 'scale(' + s + ')';
    }
    agendarCorte();
  }
  let escalaPendente = 0;
  const agendarEscala = () => { cancelAnimationFrame(escalaPendente); escalaPendente = requestAnimationFrame(ajustarEscala); };
  window.addEventListener('resize', agendarEscala);
  if (window.ResizeObserver) new ResizeObserver(agendarEscala).observe(area);

  // ── Tela cheia (API nativa e, sem ela, só a classe) ────────────────────
  const btnTelaTxt = document.getElementById('bipBtnTelaTxt');
  const fsEl = () => document.fullscreenElement || document.webkitFullscreenElement || null;
  function entrarTela() {
    document.body.classList.add('bip-tela-cheia');
    btnTelaTxt.textContent = 'Sair da tela cheia';
    const el = document.documentElement, fn = el.requestFullscreen || el.webkitRequestFullscreen;
    if (fn) { try { const p = fn.call(el); if (p && p.catch) p.catch(() => {}); } catch (e) {} }
    agendarEscala();
  }
  function sairTela() {
    document.body.classList.remove('bip-tela-cheia');
    btnTelaTxt.textContent = 'Tela cheia';
    if (fsEl()) { const fn = document.exitFullscreen || document.webkitExitFullscreen; if (fn) { try { const p = fn.call(document); if (p && p.catch) p.catch(() => {}); } catch (e) {} } }
    agendarEscala();
  }
  document.getElementById('bipBtnTela').addEventListener('click', () => (telaCheia() ? sairTela() : entrarTela()));
  document.getElementById('bipSairTela').addEventListener('click', sairTela);
  ['fullscreenchange', 'webkitfullscreenchange'].forEach(ev => document.addEventListener(ev, () => {
    if (!fsEl() && telaCheia()) sairTela(); else agendarEscala();
  }));
  // ?tv=1 abre direto no modo painel (sem menu), para a TV da fábrica
  if (new URLSearchParams(location.search).get('tv') === '1') {
    document.body.classList.add('bip-tela-cheia');
    btnTelaTxt.textContent = 'Sair da tela cheia';
  }

  // ── Modais ─────────────────────────────────────────────────────────────
  function abrir(id) { const m = document.getElementById(id); m.hidden = false; const f = m.querySelector('input, button'); if (f) f.focus(); }
  function fechar(m) { m.hidden = true; }
  document.querySelectorAll('.bip-modal-fundo').forEach(m => {
    m.addEventListener('click', e => { if (e.target === m || e.target.closest('[data-fechar]')) fechar(m); });
  });
  document.addEventListener('keydown', e => {
    if (e.key === 'Escape') document.querySelectorAll('.bip-modal-fundo:not([hidden])').forEach(fechar);
  });

  // Personalizar
  const opcoes = document.getElementById('bipOpcoes');
  const GRUPOS = { kpi: 'Números do topo', meio: 'Meio do painel', baixo: 'Parte de baixo' };
  function montarOpcoes(sel) {
    opcoes.innerHTML = Object.keys(GRUPOS).map(g => '<div class="bip-grupo-tit">' + GRUPOS[g] + '</div>' +
      Object.keys(CFG.blocos).filter(k => CFG.blocos[k].linha === g).map(k =>
        '<label class="bip-opcao"><input type="checkbox" value="' + k + '"' + (sel.includes(k) ? ' checked' : '') + '><span>' + esc(CFG.blocos[k].titulo) + '</span></label>').join('')).join('');
  }
  document.getElementById('bipBtnPersonalizar').addEventListener('click', () => { montarOpcoes(ligados); abrir('bipModalBlocos'); });
  document.getElementById('bipBlocosPadrao').addEventListener('click', () => montarOpcoes(padrao()));
  document.getElementById('bipBlocosSalvar').addEventListener('click', () => {
    const sel = Array.from(opcoes.querySelectorAll('input:checked')).map(i => i.value);
    ligados = sel.length ? Object.keys(CFG.blocos).filter(k => sel.includes(k)) : padrao();
    try { localStorage.setItem(CHAVE_BLOCOS, JSON.stringify(ligados)); } catch (e) {}
    fechar(document.getElementById('bipModalBlocos'));
    aplicarBlocos();
    ajustarEscala();
    atualizar();
  });

  // Metas
  const formMetas = document.getElementById('bipFormMetas');
  const metasErro = document.getElementById('bipMetasErro');
  painel.addEventListener('click', e => {
    if (e.target.closest('[data-acao="metas"]')) document.getElementById('bipBtnMetas').click();
  });
  document.getElementById('bipBtnMetas').addEventListener('click', () => {
    const m = dados && dados.metas;
    document.getElementById('bipMetaMes').value = m ? Math.round(m.mes) : '';
    document.getElementById('bipMetaDia').value = m && m.dia_config > 0 ? Math.round(m.dia_config) : '';
    document.getElementById('bipMetaHoraTxt').textContent = m
      ? 'Ritmo da meta por hora = meta do dia ÷ jornada de ' + fmt(m.jornada, 1) + ' h' +
        (m.dia > 0 ? ' (hoje: ' + fmt(m.hora) + ' bags/h). ' : '. ') + 'A jornada fica no BI de Eficiência.'
      : '';
    metasErro.hidden = true;
    abrir('bipModalMetas');
  });
  formMetas.addEventListener('submit', async e => {
    e.preventDefault();
    const fd = new FormData(formMetas);
    fd.append('acao', 'salvar_metas');
    try {
      const r = await fetch(location.pathname, { method: 'POST', body: fd, credentials: 'same-origin' });
      const j = await r.json();
      if (!j.ok) throw new Error(j.erro || '');
      fechar(document.getElementById('bipModalMetas'));
      atualizar();
    } catch (err) {
      metasErro.textContent = (err && err.message) || 'Não foi possível salvar as metas.';
      metasErro.hidden = false;
    }
  });

  // "Ir para <tela>" ao passar o mouse nos números, linhas e links
  if (window.DombagIrPara) DombagIrPara.ligar(area, 'a[href]', () => telaCheia());

  // ── Início ─────────────────────────────────────────────────────────────
  aplicarBlocos();
  ajustarEscala();
  atualizar();
})();
