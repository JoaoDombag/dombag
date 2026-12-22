// ══════════════════════════════════════════════════════════════════════
//  DOMBAG — Dashboard modular (modules/dashboard/dashboard.php)
//  Carrega cada widget pela api.php, monta os gráficos (clicáveis), atualiza
//  sozinho no intervalo de cada widget e cuida do modo "Editar painel".
// ══════════════════════════════════════════════════════════════════════
(function () {
  'use strict';

  const API = '/modules/dashboard/api.php';
  const grid = document.getElementById('dwGrid');
  const graficos = new Map();      // canvas -> {chart, cfg}
  let editando = false;

  // ── Data no topo ──────────────────────────────────────────────────────
  (function () {
    const dias = ['Domingo', 'Segunda-feira', 'Terça-feira', 'Quarta-feira', 'Quinta-feira', 'Sexta-feira', 'Sábado'];
    const meses = ['janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho', 'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro'];
    const d = new Date();
    const el = document.getElementById('topbar-date');
    if (el) el.textContent = dias[d.getDay()] + ', ' + d.getDate() + ' de ' + meses[d.getMonth()] + ' de ' + d.getFullYear();
  })();

  // ── Carregar um widget ────────────────────────────────────────────────
  function alvo(sec) { return sec.querySelector('.dw-conteudo') || sec; }

  async function carregar(sec) {
    if (sec.classList.contains('carregando')) return;
    sec.classList.add('carregando');
    // acao= faz o login não guardar esta chamada como tela de volta (auth.php)
    const url = API + '?acao=widget&w=' + encodeURIComponent(sec.dataset.w) + (sec.dataset.t ? '&t=' + encodeURIComponent(sec.dataset.t) : '');
    try {
      const r = await fetch(url, { credentials: 'same-origin', headers: { 'Accept': 'application/json' } });
      if (r.redirected || (r.headers.get('content-type') || '').indexOf('json') < 0) {
        location.href = '/login';        // sessão expirou
        return;
      }
      const j = await r.json();
      if (!j.ok) throw new Error(j.erro || 'Erro');
      destruirGraficos(sec);
      alvo(sec).innerHTML = j.html;
      if (j.em) { const em = sec.querySelector('.dw-em'); if (em) em.textContent = j.em; }
      montarGraficos(sec);
      montarTrello(sec);
    } catch (e) {
      if (sec.id === 'dwAviso') { sec.innerHTML = ''; return; }
      alvo(sec).innerHTML = '<div class="dw-erro">' + esc(e.message || 'Não foi possível carregar.') +
        '<button type="button" class="btn-secondary">Tentar de novo</button></div>';
      alvo(sec).querySelector('button').addEventListener('click', () => carregar(sec));
    } finally {
      sec.classList.remove('carregando');
    }
  }

  // Até 4 ao mesmo tempo, na ordem da tela (os de cima aparecem primeiro)
  async function carregarTodos(lista) {
    const fila = lista.slice();
    const trab = Array.from({ length: Math.min(4, fila.length) }, async () => {
      while (fila.length) await carregar(fila.shift());
    });
    await Promise.all(trab);
  }

  function secoes() { return Array.from(document.querySelectorAll('.dw[data-w]')); }

  // ── Linhas do grid: cada widget ocupa só o tamanho escolhido (sobra fica vazia) ─
  function preencherLinhas() {
    if (!grid) return;
    const vis = secoes().filter(s => !s.hidden);
    vis.forEach(s => { s.style.gridColumn = ''; });
    const linhas = [[]];
    let usado = 0;
    vis.forEach(s => {
      const span = Math.min(12, parseInt((getComputedStyle(s).gridColumnStart.match(/\d+/) || ['12'])[0], 10));
      if (usado + span > 12) usado = 0;
      if (usado === 0 && linhas[linhas.length - 1].length) linhas.push([]);
      linhas[linhas.length - 1].push(s);
      usado += span;
      if (usado === 12) usado = 0;
    });
    // KPI na mesma linha de um painel maior não estica até a altura dele
    linhas.forEach(l => {
      const misturada = l.some(s => s.dataset.t !== 'kpi');
      l.forEach(s => s.classList.toggle('dw-kpi-solto', misturada && s.dataset.t === 'kpi'));
    });
  }
  let tPreencher = null;
  window.addEventListener('resize', () => { clearTimeout(tPreencher); tPreencher = setTimeout(preencherLinhas, 150); });

  // ── Gráficos ──────────────────────────────────────────────────────────
  function cor(v) { return v && v.indexOf('--') === 0 ? (window.dombagCor ? dombagCor(v) : '#0cb7f2') : v; }
  function alfa(c, a) {
    const m = /^#([0-9a-f]{6})$/i.exec((c || '').trim());
    if (!m) return c;
    const n = parseInt(m[1], 16);
    return 'rgba(' + (n >> 16) + ',' + ((n >> 8) & 255) + ',' + (n & 255) + ',' + a + ')';
  }
  const fmtNum = v => Number(v).toLocaleString('pt-BR', { maximumFractionDigits: 0 });
  const fmtMoeda = v => Number(v).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });
  function fmtCurto(v, moeda) {
    const a = Math.abs(v), s = v < 0 ? '−' : '', p = moeda ? 'R$ ' : '';
    if (a >= 1e6) return s + p + (a / 1e6).toLocaleString('pt-BR', { maximumFractionDigits: 1 }) + ' mi';
    if (a >= 1e3) return s + p + (a / 1e3).toLocaleString('pt-BR', { maximumFractionDigits: a < 1e4 ? 1 : 0 }) + ' mil';
    return s + p + a.toLocaleString('pt-BR', { maximumFractionDigits: 0 });
  }

  // ── "Ir para <tela>" (public/js/ir_para.js) ──────────────────────────
  const irPara = url => window.DombagIrPara ? DombagIrPara.texto(url) : 'Abrir';
  if (window.DombagIrPara) {
    DombagIrPara.ligar(document.querySelector('.content'), '#dwGrid a[href], #dwAviso a[href]', () => editando);
  }

  function linkDo(cfg, el) {
    const l = cfg.links;
    if (!l) return null;
    if (typeof l === 'string') return l;
    if (Array.isArray(l[0])) return (l[el.datasetIndex] || [])[el.index] || null;
    return l[el.index] || null;
  }

  function criarGrafico(canvas, cfg) {
    const moeda = cfg.formato === 'moeda';
    const datasets = (cfg.series || []).map((s, i) => {
      const c = cor(s[2]), tipo = s[3] || cfg.tipo || 'bar', linha = tipo === 'line';
      return {
        label: s[0], data: s[1], type: tipo,
        backgroundColor: linha ? alfa(c, .12) : alfa(c, .6), borderColor: c,
        borderWidth: linha ? 2 : 1, borderRadius: linha ? 0 : 4,
        pointRadius: linha ? 0 : undefined, pointHoverRadius: linha ? 4 : undefined, tension: .3,
        order: linha ? 0 : 1, stack: cfg.empilhado ? (linha ? 'l' + i : 'barras') : 's' + i, fill: false,
      };
    });
    const muted = cor('--text-muted'), borda = cor('--border');
    const chart = new Chart(canvas, {
      type: cfg.tipo || 'bar',
      data: { labels: cfg.labels, datasets: datasets },
      options: {
        responsive: true, maintainAspectRatio: false,
        interaction: { mode: 'index', intersect: false },
        plugins: {
          legend: { labels: { color: muted, boxWidth: 12, font: { size: 11 } } },
          tooltip: {
            callbacks: {
              label: c => ' ' + c.dataset.label + ': ' + (moeda ? fmtMoeda(Math.abs(c.raw)) : fmtNum(c.raw)),
              footer: () => {
                const el = chart._dwPerto;
                const url = el ? linkDo(cfg, el) : null;
                return url ? '→ ' + irPara(url) : '';
              },
            },
          },
        },
        scales: {
          x: { stacked: !!cfg.empilhado, grid: { display: false }, ticks: { color: muted, font: { size: 10.5 }, maxRotation: 0, autoSkip: true } },
          y: { stacked: !!cfg.empilhado, grid: { color: borda }, ticks: { color: muted, font: { size: 10.5 }, callback: v => fmtCurto(v, moeda) } },
        },
        onHover: (ev, els, ch) => {
          // Guarda a série mais perto do mouse: é ela que o clique abre e o rodapé cita
          const perto = ch.getElementsAtEventForMode(ev.native, 'nearest', { intersect: false }, true);
          ch._dwPerto = perto[0] || els[0] || null;
          ev.native.target.style.cursor = ch._dwPerto && linkDo(cfg, ch._dwPerto) ? 'pointer' : 'default';
        },
        onClick: (ev, els, ch) => {
          // Clique em qualquer ponto da coluna abre o link da série mais perto
          const perto = ch.getElementsAtEventForMode(ev.native, 'nearest', { intersect: false }, true);
          const el = perto[0] || els[0];
          const url = el ? linkDo(cfg, el) : null;
          if (url) location.href = url;
        },
      },
    });
    graficos.set(canvas, { chart: chart, cfg: cfg });
  }

  function montarGraficos(raiz) {
    if (typeof Chart === 'undefined') return;
    raiz.querySelectorAll('canvas[data-chart]').forEach(cv => {
      try { criarGrafico(cv, JSON.parse(cv.dataset.chart)); } catch (e) { console.error(e); }
    });
  }

  function destruirGraficos(raiz) {
    raiz.querySelectorAll('canvas[data-chart]').forEach(cv => {
      const g = graficos.get(cv);
      if (g) { g.chart.destroy(); graficos.delete(cv); }
    });
  }

  // Troca de tema: recria os gráficos com as cores novas
  window.addEventListener('dombag:tema', () => {
    Array.from(graficos.entries()).forEach(([cv, g]) => { g.chart.destroy(); graficos.delete(cv); criarGrafico(cv, g.cfg); });
  });

  // ── Atualização automática (só com a aba visível e fora da edição) ─────
  function agendar() {
    secoes().forEach(sec => {
      const s = parseInt(sec.dataset.refresh || '0', 10);
      if (s > 0) {
        setInterval(() => { if (!document.hidden && !editando) carregar(sec); }, Math.max(60, s) * 1000);
      }
    });
  }

  if (grid) {
    grid.addEventListener('click', ev => {
      const b = ev.target.closest('.dw-refresh');
      if (b) carregar(b.closest('.dw'));
    });
  }
  const btAtualizar = document.getElementById('dwAtualizar');
  if (btAtualizar) btAtualizar.addEventListener('click', () => carregarTodos(secoes()));

  // ── Modo de edição ────────────────────────────────────────────────────
  const btEditar = document.getElementById('dwEditar');
  const btConcluir = document.getElementById('dwConcluir');
  const btCancelar = document.getElementById('dwCancelar');
  let arrastado = null;
  let tamanhosOriginais = {};

  function entrarEdicao() {
    editando = true;
    document.body.classList.add('dw-editando');
    tamanhosOriginais = {};
    secoes().forEach(s => { s.draggable = true; tamanhosOriginais[s.dataset.w] = s.dataset.t; });
  }

  async function salvar() {
    const layout = secoes().filter(s => !s.hidden).map(s => ({ k: s.dataset.w, t: s.dataset.t }));
    btConcluir.disabled = true;
    try {
      const fd = new FormData();
      fd.append('acao', 'salvar');
      fd.append('layout', JSON.stringify(layout));
      const r = await fetch(API, { method: 'POST', body: fd, credentials: 'same-origin' });
      const j = await r.json();
      if (!j.ok) throw new Error(j.erro || 'Erro');
    } catch (e) {
      alert('Não foi possível salvar o painel: ' + e.message);
      btConcluir.disabled = false;
      return;
    }
    btConcluir.disabled = false;
    editando = false;
    document.body.classList.remove('dw-editando');
    secoes().forEach(s => { s.draggable = false; if (s.hidden) s.remove(); });
    // Gráficos e listas mudam com o tamanho: recarrega os que mudaram
    carregarTodos(secoes().filter(s => tamanhosOriginais[s.dataset.w] !== s.dataset.t));
  }

  if (btEditar) btEditar.addEventListener('click', entrarEdicao);
  if (btCancelar) btCancelar.addEventListener('click', () => location.reload());
  if (btConcluir) btConcluir.addEventListener('click', salvar);

  if (grid) {
    grid.addEventListener('change', ev => {
      const sel = ev.target.closest('.dw-tam');
      if (!sel) return;
      const sec = sel.closest('.dw');
      sec.classList.remove('dw-t-' + sec.dataset.t);
      sec.dataset.t = sel.value;
      sec.classList.add('dw-t-' + sel.value);
      preencherLinhas();
      // O gráfico acompanha a nova largura na hora
      sec.querySelectorAll('canvas').forEach(c => { const ch = Chart.getChart(c); if (ch) { ch.stop(); ch.resize(); } });
    });
    grid.addEventListener('click', ev => {
      const rem = ev.target.closest('.dw-remover');
      if (rem) { rem.closest('.dw').hidden = true; preencherLinhas(); return; }
      const mv = ev.target.closest('.dw-mover');
      if (mv) {
        const sec = mv.closest('.dw');
        if (mv.dataset.dir === '-1' && sec.previousElementSibling) grid.insertBefore(sec, sec.previousElementSibling);
        if (mv.dataset.dir === '1' && sec.nextElementSibling) grid.insertBefore(sec.nextElementSibling, sec);
        preencherLinhas();
      }
    });
    grid.addEventListener('dragstart', ev => {
      if (!editando) return;
      arrastado = ev.target.closest('.dw');
      if (!arrastado) return;
      arrastado.classList.add('arrastando');
      ev.dataTransfer.effectAllowed = 'move';
      ev.dataTransfer.setData('text/plain', arrastado.dataset.w);
    });
    grid.addEventListener('dragend', () => {
      if (arrastado) arrastado.classList.remove('arrastando');
      preencherLinhas();
      grid.querySelectorAll('.alvo').forEach(s => s.classList.remove('alvo'));
      arrastado = null;
    });
    grid.addEventListener('dragover', ev => {
      if (!arrastado) return;
      ev.preventDefault();
      const t = ev.target.closest('.dw');
      if (!t || t === arrastado) return;
      grid.querySelectorAll('.alvo').forEach(s => s.classList.remove('alvo'));
      t.classList.add('alvo');
      const r = t.getBoundingClientRect();
      // Metade direita ou de baixo do bloco = entra depois dele
      const depois = ev.clientY > r.top + r.height * .66 || ev.clientX > r.left + r.width / 2;
      grid.insertBefore(arrastado, depois ? t.nextSibling : t);
    });
    grid.addEventListener('drop', ev => ev.preventDefault());
  }

  // ── Trello (lido no navegador pela API do Trello do sistema) ──────────
  const TRELLO = '/modules/trello/api.php';
  let trelloBoard = null;

  async function boardPadrao(board) {
    if (board) return { id: board, nome: '' };
    if (trelloBoard) return trelloBoard;
    const r = await fetch(TRELLO + '?action=my_boards', { credentials: 'same-origin' });
    const boards = await r.json();
    if (!Array.isArray(boards) || !boards.length) throw new Error('Trello não configurado.');
    return (trelloBoard = { id: boards[0].id, nome: boards[0].name });
  }

  function painelTrello(titulo, href, corpo) {
    return '<div class="panel dw-panel"><div class="panel-header"><span class="panel-title">' + titulo +
      '</span><span class="dw-head-r"><a class="panel-action" href="' + esc(href) + '">Ver board →</a></span></div><div class="dw-body">' + corpo + '</div></div>';
  }

  async function montarTrello(sec) {
    const el = sec.querySelector('.dw-trello');
    if (!el) return;
    try {
      const b = await boardPadrao(el.dataset.board);
      const href = '/trello?board=' + encodeURIComponent(b.id);
      const nome = b.nome ? esc(b.nome) + ' — ' : 'Trello — ';
      if (el.dataset.trello === 'geral') {
        const d = await (await fetch(TRELLO + '?action=board_stats&boardId=' + encodeURIComponent(b.id), { credentials: 'same-origin' })).json();
        if (d.error) throw new Error('Trello: ' + d.error);
        const barras = (d.lists || []).map(l => {
          const w = d.total > 0 ? Math.round(l.count / d.total * 100) : 0;
          return '<a class="maq-bar-item" href="' + esc(href) + '"><div class="maq-bar-label"><span class="maq-bar-name">' + esc(l.name) +
            '</span><span class="maq-bar-val">' + l.count + '</span></div><div class="maq-bar-bg"><div class="maq-bar-fill" style="width:' + w + '%"></div></div></a>';
        }).join('');
        el.innerHTML = painelTrello(nome + 'Visão geral', href,
          '<div class="trello-inner-grid"><div class="maq-bar-row">' + (barras || '<p class="empty-row">Nenhum card aberto.</p>') + '</div>' +
          '<div class="trello-lado">' +
          '<div><div class="t-l">Total</div><div class="t-v">' + d.total + '</div><div class="t-s">cards em aberto</div></div>' +
          '<div><div class="t-l">Vencidos</div><div class="t-v" style="color:' + (d.overdue > 0 ? 'var(--red)' : 'var(--teal)') + '">' + d.overdue + '</div><div class="t-s">' + (d.overdue > 0 ? 'prazo ultrapassado' : 'nenhum atrasado') + '</div></div>' +
          '<div><div class="t-l">Vencem hoje</div><div class="t-v" style="color:' + (d.due_today > 0 ? 'var(--amber)' : 'var(--text-muted)') + '">' + d.due_today + '</div><div class="t-s">com prazo hoje</div></div>' +
          '</div></div>');
      } else {
        const acts = await (await fetch(TRELLO + '?action=board_actions&limit=30&boardId=' + encodeURIComponent(b.id), { credentials: 'same-origin' })).json();
        const linhas = Array.isArray(acts) ? acts.map(a =>
          '<a class="dash-row" href="' + esc(href) + '"><div class="dash-row-main"><div class="dash-row-t" title="' + esc(a.card_name) + '">' + esc(a.card_name) + '</div>' +
          '<div class="dash-row-s">' + esc(a.list_before) + ' → <span style="color:var(--teal)">' + esc(a.list_after) + '</span>' + (a.membro ? ' · por ' + esc(a.membro) : '') + '</div></div>' +
          '<div class="dash-row-r"><span class="dash-row-s">' + tempoAtras(a.date) + '</span></div></a>').join('') : '';
        el.innerHTML = painelTrello(nome + 'Atividade', href, linhas || '<div class="empty-row">Nenhum movimento registrado.</div>');
      }
    } catch (e) {
      el.innerHTML = painelTrello('Trello', '/trello', '<div class="empty-row">' + esc(e.message || 'Erro ao carregar.') + '</div>');
    }
  }

  function tempoAtras(iso) {
    const min = Math.round((Date.now() - new Date(iso)) / 60000);
    if (min < 1) return 'agora';
    if (min < 60) return 'há ' + min + ' min';
    const h = Math.floor(min / 60);
    if (h < 24) return 'há ' + h + 'h';
    const d = Math.floor(h / 24);
    return d === 1 ? 'ontem' : 'há ' + d + ' dias';
  }

  function esc(s) {
    return String(s == null ? '' : s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
  }

  // ── Início ────────────────────────────────────────────────────────────
  preencherLinhas();
  const aviso = document.getElementById('dwAviso');
  carregarTodos((aviso ? [aviso] : []).concat(secoes()));
  agendar();
})();
