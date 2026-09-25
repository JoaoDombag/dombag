// Front-end das tarefas. Fala com api.php.
const api = {
    async req(metodo, acao, corpo) {
        const opt = { method: metodo, headers: {} };
        if (corpo !== undefined) {
            opt.headers['Content-Type'] = 'application/json';
            opt.body = JSON.stringify(corpo);
        }
        const r = await fetch(`api.php?acao=${acao}`, opt);
        const dados = await r.json();
        if (!r.ok) throw new Error(dados.erro || 'Erro na requisição');
        return dados;
    },
    listar: () => api.req('GET', 'listar'),
    criarTarefa: (titulo, tags) => api.req('POST', 'tarefa', { titulo, tags }),
    renomearTarefa: (id, titulo) => api.req('PUT', 'tarefa', { id, titulo }),
    statusTarefa: (id, concluida) => api.req('PUT', 'tarefa-status', { id, concluida }),
    tarefaTags: (id, tags) => api.req('PUT', 'tarefa-tags', { id, tags }),
    tarefaPrazo: (id, prazo) => api.req('PUT', 'tarefa-prazo', { id, prazo }),
    excluirTarefa: (id) => api.req('DELETE', `tarefa&id=${id}`),
    criarSub: (tarefa_id, titulo) => api.req('POST', 'subtarefa', { tarefa_id, titulo }),
    statusSub: (id, concluida) => api.req('PUT', 'subtarefa-status', { id, concluida }),
    excluirSub: (id) => api.req('DELETE', `subtarefa&id=${id}`),
    salvarObservacoes: (id, observacoes) => api.req('PUT', 'tarefa-observacoes', { id, observacoes }),
    excluirAnexo: (id) => api.req('DELETE', `anexo&id=${id}`),
    async enviarAnexo(tarefaId, arquivo) {
        const fd = new FormData();
        fd.append('tarefa_id', tarefaId);
        fd.append('arquivo', arquivo);
        const r = await fetch('api.php?acao=anexo', { method: 'POST', body: fd });
        const d = await r.json();
        if (!r.ok) throw new Error(d.erro || 'Erro no upload');
        return d;
    },
    tags: () => api.req('GET', 'tags'),
    criarTag: (nome, cor) => api.req('POST', 'tag', { nome, cor }),
    editarTag: (id, nome, cor) => api.req('PUT', 'tag', { id, nome, cor }),
    excluirTag: (id) => api.req('DELETE', `tag&id=${id}`),
    exportar: () => api.req('GET', 'exportar'),
    importar: (dados) => api.req('POST', 'importar', dados),
};

const $ = (s) => document.querySelector(s);
const ic = (nome) => `<svg class="ic" viewBox="0 0 24 24"><use href="#i-${nome}"/></svg>`;
const lista = $('#lista');
const vazio = $('#vazio');
const historico = $('#historico');
const historicoSecao = $('#historico-secao');
const historicoContador = $('#historico-contador');
const filtros = $('#filtros');
const tagsNovaEl = $('#tags-nova');

let tags = [];
let tarefasCache = [];
let filtroAtivo = 'todas';   // 'todas' | 'sem' | <id>
let novaTarefaTags = [];

function escapar(s) {
    return String(s).replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
}

// ---- Datas ----
function parseData(str) {
    if (!str) return null;
    const p = String(str).replace(' ', 'T');
    // data pura ("YYYY-MM-DD") é interpretada no fuso local, não em UTC
    const m = p.match(/^(\d{4})-(\d{2})-(\d{2})$/);
    const d = m ? new Date(+m[1], +m[2] - 1, +m[3]) : new Date(p);
    return isNaN(d) ? null : d;
}
function paraInput(str) {
    return str ? String(str).replace(' ', 'T').slice(0, 10) : '';
}
function inicioDoDia(d) { const x = new Date(d); x.setHours(0, 0, 0, 0); return x; }
const DIAS = ['dom', 'seg', 'ter', 'qua', 'qui', 'sex', 'sáb'];
const MESES = ['jan', 'fev', 'mar', 'abr', 'mai', 'jun', 'jul', 'ago', 'set', 'out', 'nov', 'dez'];

function prazoAtrasado(t) {
    const d = parseData(t.prazo);
    if (!d || t.concluida) return false;
    return inicioDoDia(d) < inicioDoDia(new Date());
}
function textoPrazo(str) {
    const d = parseData(str);
    if (!d) return '';
    const dif = Math.round((inicioDoDia(d) - inicioDoDia(new Date())) / 86400000);
    if (dif === 0) return 'Hoje';
    if (dif === 1) return 'Amanhã';
    if (dif === -1) return 'Ontem';
    if (dif > 1 && dif <= 6) return DIAS[d.getDay()];
    return `${d.getDate()} ${MESES[d.getMonth()]}`;
}
function formatarData(iso) {
    const d = parseData(iso);
    if (!d) return iso || '';
    return d.toLocaleDateString('pt-BR') + ' às ' + d.toLocaleTimeString('pt-BR', { hour: '2-digit', minute: '2-digit' });
}

// ---- Carregar ----
async function carregar() {
    let tarefas;
    try {
        [tarefas, tags] = await Promise.all([api.listar(), api.tags()]);
    } catch (e) {
        lista.innerHTML = `<p class="vazio">${e.message}</p>`;
        return;
    }
    tags = tags.map(t => ({ id: +t.id, nome: t.nome, cor: t.cor }));
    tarefasCache = tarefas;

    renderFiltros();
    renderTagsNova();

    lista.innerHTML = '';
    historico.innerHTML = '';

    const passa = (t) => {
        if (filtroAtivo === 'todas') return true;
        if (filtroAtivo === 'sem') return t.tags.length === 0;
        return t.tags.some(tg => tg.id === filtroAtivo);
    };
    const ativas = tarefas.filter(t => !t.concluida && passa(t));
    const finalizadas = tarefas.filter(t => t.concluida && passa(t));

    vazio.hidden = ativas.length > 0;
    ativas.forEach(t => renderTarefa(t, lista));

    historicoSecao.hidden = finalizadas.length === 0;
    historicoContador.textContent = finalizadas.length;
    finalizadas.forEach(t => renderTarefa(t, historico));

    sincronizarDetalhe();
}

function renderFiltros() {
    const itens = [{ chave: 'todas', nome: 'Todas', cor: null }]
        .concat(tags.map(t => ({ chave: t.id, nome: t.nome, cor: t.cor })))
        .concat([{ chave: 'sem', nome: 'Sem tags', cor: null }]);

    filtros.innerHTML = '';
    itens.forEach(it => {
        const b = document.createElement('button');
        b.className = 'chip' + (filtroAtivo === it.chave ? ' ativo' : '');
        b.textContent = it.nome;
        if (it.cor) { b.style.setProperty('--chip-cor', it.cor); b.classList.add('chip-cor'); }
        b.onclick = () => { filtroAtivo = it.chave; carregar(); };
        filtros.appendChild(b);
    });
}

function chipTag(tag, { removivel = false, onRemover } = {}) {
    const s = document.createElement('span');
    s.className = 'tag-chip';
    s.style.setProperty('--tag-cor', tag.cor);
    s.textContent = tag.nome;
    if (removivel) {
        const x = document.createElement('button');
        x.type = 'button';
        x.className = 'tag-x';
        x.innerHTML = ic('x');
        x.onclick = (e) => { e.stopPropagation(); onRemover && onRemover(); };
        s.appendChild(x);
    }
    return s;
}

function renderTagsNova() {
    tagsNovaEl.innerHTML = '';
    novaTarefaTags = novaTarefaTags.filter(id => tags.some(t => t.id === id));
    tags.filter(t => novaTarefaTags.includes(t.id)).forEach(t => {
        tagsNovaEl.appendChild(chipTag(t, {
            removivel: true,
            onRemover: () => { novaTarefaTags = novaTarefaTags.filter(id => id !== t.id); renderTagsNova(); },
        }));
    });
}

function renderTarefa(t, container) {
    const el = document.getElementById('tpl-tarefa').content.firstElementChild.cloneNode(true);
    el.classList.toggle('concluida', t.concluida);
    if (prazoAtrasado(t)) el.classList.add('atrasada');

    if (t.tags.length) {
        el.style.setProperty('--cat-cor', t.tags[0].cor);
        el.classList.add('tem-categoria');
    }

    const total = t.subtarefas.length;
    const feitas = t.subtarefas.filter(s => s.concluida).length;
    const temSub = total > 0;

    const check = el.querySelector('[data-check]');
    check.classList.toggle('feito', t.concluida);
    check.classList.toggle('auto', temSub);
    if (temSub) check.title = 'Concluída automaticamente ao finalizar as subtarefas';
    else check.onclick = () => api.statusTarefa(t.id, !t.concluida).then(carregar);

    const titulo = el.querySelector('[data-titulo]');
    titulo.textContent = t.titulo;
    titulo.title = 'Abrir detalhes';
    titulo.onclick = () => abrirDetalhe(t);

    // badges: tags + prazo
    const badges = el.querySelector('[data-badges]');
    t.tags.forEach(tg => badges.appendChild(chipTag(tg, {
        removivel: true,
        onRemover: () => api.tarefaTags(t.id, t.tags.filter(x => x.id !== tg.id).map(x => x.id)).then(carregar),
    })));
    const addTag = document.createElement('button');
    addTag.type = 'button';
    addTag.className = 'tag-add';
    addTag.innerHTML = ic('plus') + ' tag';
    addTag.onclick = () => abrirSeletorTags(addTag, t.tags.map(x => x.id), (ids) => api.tarefaTags(t.id, ids).then(carregar));
    badges.appendChild(addTag);

    if (t.prazo && !t.concluida) {
        const b = document.createElement('span');
        b.className = 'badge-info badge-prazo' + (prazoAtrasado(t) ? ' atrasada' : '');
        b.innerHTML = ic('clock') + `<span>${escapar(textoPrazo(t.prazo))}</span>`;
        b.onclick = () => abrirDetalhe(t);
        badges.appendChild(b);
    }

    // corpo (subtarefas) — recolhido
    const corpo = el.querySelector('[data-corpo]');
    const meta = el.querySelector('[data-meta]');
    const partes = [];
    if (temSub) partes.push(`${feitas}/${total}`);
    if ((t.observacoes || '').trim()) partes.push(ic('note'));
    if (t.anexos.length) partes.push(ic('image') + ` ${t.anexos.length}`);
    if (partes.length) {
        meta.hidden = false;
        meta.innerHTML = partes.join('<span class="meta-sep">·</span>') + ic('chevron');
        meta.onclick = () => {
            corpo.hidden = !corpo.hidden;
            meta.classList.toggle('aberto', !corpo.hidden);
        };
    }

    el.querySelector('[data-fill]').style.width = temSub ? `${(feitas / total) * 100}%` : '0';
    el.querySelector('.barra').style.display = temSub && !t.concluida ? '' : 'none';

    const dataEl = el.querySelector('[data-concluida-em]');
    if (t.concluida && t.concluida_em) dataEl.textContent = 'Finalizada em ' + formatarData(t.concluida_em);
    else dataEl.remove();

    el.querySelector('[data-del]').onclick = () => {
        if (confirm('Excluir esta tarefa e suas subtarefas?')) api.excluirTarefa(t.id).then(carregar);
    };

    el.querySelector('[data-add-sub]').onclick = () => {
        corpo.hidden = false;
        meta.classList.add('aberto');
        corpo.querySelector('input').focus();
    };
    const formSub = corpo.querySelector('[data-form-sub]');
    formSub.onsubmit = async (e) => {
        e.preventDefault();
        const input = formSub.querySelector('input');
        if (!input.value.trim()) return;
        await api.criarSub(t.id, input.value.trim());
        input.value = '';
        carregar();
    };

    const ul = corpo.querySelector('[data-subs]');
    t.subtarefas.forEach(s => ul.appendChild(renderSub(s)));

    container.appendChild(el);
}

function renderSub(s, aoMudar = carregar) {
    const li = document.getElementById('tpl-sub').content.firstElementChild.cloneNode(true);
    const check = li.querySelector('[data-check]');
    check.classList.toggle('feito', s.concluida);
    check.onclick = () => api.statusSub(s.id, !s.concluida).then(aoMudar);
    li.querySelector('[data-titulo]').textContent = s.titulo;
    li.querySelector('[data-del]').onclick = () => api.excluirSub(s.id).then(aoMudar);
    return li;
}

// ---- Seletor de tags (popover) ----
let popAtual = null;
function fecharSeletor() {
    if (popAtual) { popAtual.remove(); popAtual = null; }
    document.removeEventListener('mousedown', aoClicarFora, true);
}
function aoClicarFora(e) { if (popAtual && !popAtual.contains(e.target)) fecharSeletor(); }
function abrirSeletorTags(ancora, selecionadas, onAplicar) {
    fecharSeletor();
    const pop = document.createElement('div');
    pop.className = 'tag-pop';
    const sel = new Set(selecionadas);
    if (!tags.length) pop.innerHTML = '<p class="tag-pop-vazio">Nenhuma tag ainda.</p>';
    tags.forEach(t => {
        const lab = document.createElement('label');
        lab.className = 'tag-pop-item';
        const cb = document.createElement('input');
        cb.type = 'checkbox';
        cb.checked = sel.has(t.id);
        cb.onchange = () => { cb.checked ? sel.add(t.id) : sel.delete(t.id); onAplicar([...sel]); };
        const dot = document.createElement('span');
        dot.className = 'tag-pop-cor';
        dot.style.background = t.cor;
        lab.append(cb, dot, document.createTextNode(t.nome));
        pop.appendChild(lab);
    });
    const ger = document.createElement('button');
    ger.type = 'button';
    ger.className = 'tag-pop-gerenciar';
    ger.textContent = 'Gerenciar tags…';
    ger.onclick = () => { fecharSeletor(); abrirModalTags(); };
    pop.appendChild(ger);

    document.body.appendChild(pop);
    const r = ancora.getBoundingClientRect();
    pop.style.top = (window.scrollY + r.bottom + 6) + 'px';
    pop.style.left = (window.scrollX + Math.min(r.left, window.innerWidth - pop.offsetWidth - 12)) + 'px';
    popAtual = pop;
    setTimeout(() => document.addEventListener('mousedown', aoClicarFora, true), 0);
}

// ---- Modais ----
const modalFundo = $('#modal-fundo');
const modalTags = $('#modal-tags');
const modalDetalhe = $('#modal-detalhe');
const listaTags = $('#lista-tags');
let detalheAberto = false;

function abrirModal(qual) {
    modalTags.hidden = qual !== 'tags';
    modalDetalhe.hidden = qual !== 'detalhe';
    modalFundo.hidden = false;
    requestAnimationFrame(() => modalFundo.classList.add('mostrar'));
    detalheAberto = qual === 'detalhe';
}
function fecharModal() {
    if (modalFundo.hidden) return;
    const eraDetalhe = detalheAberto;
    if (eraDetalhe) { clearTimeout(detTimer); flushDetalhe(); }
    detalheAberto = false;
    detTarefa = null;
    modalFundo.classList.remove('mostrar');
    setTimeout(() => {
        modalFundo.hidden = true;
        modalTags.hidden = modalDetalhe.hidden = true;
    }, 220);
    if (eraDetalhe) carregar();
}
function abrirModalTags() { abrirModal('tags'); renderListaTags(); }

modalFundo.addEventListener('mousedown', (e) => { if (e.target === modalFundo) fecharModal(); });
document.querySelectorAll('.modal-fechar').forEach(b => b.onclick = fecharModal);
document.addEventListener('keydown', (e) => { if (e.key === 'Escape') { fecharModal(); fecharSeletor(); fecharFab(); } });

// ---- Painel de detalhe ----
let detTarefa = null;
let detTimer = null;
const detTitulo = $('#det-titulo');
const detObs = $('#det-obs');
const detGaleria = $('#det-galeria');
const detPrazo = $('#det-prazo');
const detSubs = $('#det-subs');
const detFormSub = $('#det-form-sub');
const detSubsContador = $('#det-subs-contador');

function abrirDetalhe(t) {
    detTarefa = t;
    detTitulo.value = t.titulo;
    detObs.value = t.observacoes || '';
    detPrazo.value = paraInput(t.prazo);
    renderGaleria();
    renderSubsDetalhe();
    abrirModal('detalhe');
}

function flushDetalhe() {
    if (!detTarefa) return;
    if (detObs.value !== (detTarefa.observacoes || '')) {
        detTarefa.observacoes = detObs.value;
        api.salvarObservacoes(detTarefa.id, detObs.value).catch(() => {});
    }
}

detTitulo.onchange = () => {
    if (!detTarefa) return;
    const v = detTitulo.value.trim();
    if (v && v !== detTarefa.titulo) { detTarefa.titulo = v; api.renomearTarefa(detTarefa.id, v).catch(() => {}); }
    else detTitulo.value = detTarefa.titulo;
};
detPrazo.onchange = () => {
    if (!detTarefa) return;
    detTarefa.prazo = detPrazo.value || null;
    api.tarefaPrazo(detTarefa.id, detPrazo.value || null).catch(() => {});
};
detObs.oninput = () => { clearTimeout(detTimer); detTimer = setTimeout(flushDetalhe, 600); };
detObs.onblur = flushDetalhe;

function renderGaleria() {
    detGaleria.innerHTML = '';
    (detTarefa.anexos || []).forEach(a => {
        const fig = document.createElement('div');
        fig.className = 'det-thumb';
        const img = document.createElement('img');
        img.src = a.url;
        img.alt = a.nome_original || '';
        img.loading = 'lazy';
        img.onclick = () => window.open(a.url, '_blank');
        const del = document.createElement('button');
        del.type = 'button';
        del.className = 'det-thumb-x';
        del.innerHTML = ic('x');
        del.title = 'Remover imagem';
        del.onclick = async () => {
            if (!confirm('Remover esta imagem?')) return;
            await api.excluirAnexo(a.id);
            detTarefa.anexos = detTarefa.anexos.filter(x => x.id !== a.id);
            renderGaleria();
        };
        fig.append(img, del);
        detGaleria.appendChild(fig);
    });
}

function renderSubsDetalhe() {
    detSubs.innerHTML = '';
    const subs = detTarefa.subtarefas || [];
    const feitas = subs.filter(s => s.concluida).length;
    detSubsContador.textContent = subs.length ? `${feitas}/${subs.length}` : '';
    subs.forEach(s => detSubs.appendChild(renderSub(s, carregar)));
}

detFormSub.onsubmit = async (e) => {
    e.preventDefault();
    const input = detFormSub.querySelector('input');
    if (!detTarefa || !input.value.trim()) return;
    await api.criarSub(detTarefa.id, input.value.trim());
    input.value = '';
    await carregar();
};

function sincronizarDetalhe() {
    if (!detalheAberto || !detTarefa) return;
    const fresca = tarefasCache.find(x => x.id === detTarefa.id);
    if (!fresca) { fecharModal(); return; }
    detTarefa = fresca;
    renderGaleria();
    renderSubsDetalhe();
    if (document.activeElement !== detObs) detObs.value = fresca.observacoes || '';
    if (document.activeElement !== detPrazo) detPrazo.value = paraInput(fresca.prazo);
}

// ---- Modal de tags ----
function renderListaTags() {
    listaTags.innerHTML = '';
    if (!tags.length) {
        listaTags.innerHTML = '<li class="tag-vazio">Nenhuma tag ainda. Crie a primeira acima.</li>';
        return;
    }
    tags.forEach(t => {
        const li = document.createElement('li');
        const cor = document.createElement('input');
        cor.type = 'color';
        cor.value = t.cor;
        cor.onchange = () => api.editarTag(t.id, t.nome, cor.value).then(carregar).then(renderListaTags);
        const nome = document.createElement('input');
        nome.type = 'text';
        nome.value = t.nome;
        nome.className = 'tag-nome-edit';
        nome.onchange = () => {
            const v = nome.value.trim();
            if (v && v !== t.nome) api.editarTag(t.id, v, t.cor).then(carregar).then(renderListaTags);
        };
        const del = document.createElement('button');
        del.className = 'icone';
        del.innerHTML = ic('trash');
        del.title = 'Excluir tag';
        del.onclick = async () => {
            if (confirm(`Excluir a tag "${t.nome}"? Ela será removida de todas as tarefas.`)) {
                await api.excluirTag(t.id);
                if (filtroAtivo === t.id) filtroAtivo = 'todas';
                await carregar();
                renderListaTags();
            }
        };
        li.append(cor, nome, del);
        listaTags.appendChild(li);
    });
}

$('#form-tag').onsubmit = async (e) => {
    e.preventDefault();
    const nome = $('#nome-tag');
    const cor = $('#cor-tag');
    await api.criarTag(nome.value.trim(), cor.value);
    nome.value = '';
    await carregar();
    renderListaTags();
};

// ---- FAB ----
const fab = $('#fab');
const fabBtn = $('#fab-btn');
function fecharFab() { fab.classList.remove('aberto'); }
fabBtn.onclick = () => fab.classList.toggle('aberto');
document.addEventListener('mousedown', (e) => { if (!fab.contains(e.target)) fecharFab(); });

$('#fab-menu').addEventListener('click', (e) => {
    const btn = e.target.closest('button');
    if (!btn) return;
    fecharFab();
    ({
        'nova-tarefa': () => { window.scrollTo({ top: 0, behavior: 'smooth' }); $('#titulo-tarefa').focus(); },
        'tags': abrirModalTags,
        'exportar': exportarBackup,
        'importar': () => $('#arquivo-import').click(),
    })[btn.dataset.acao]?.();
});

async function exportarBackup() {
    const dados = await api.exportar();
    const blob = new Blob([JSON.stringify(dados, null, 2)], { type: 'application/json' });
    const a = document.createElement('a');
    a.href = URL.createObjectURL(blob);
    a.download = `tarefas-backup-${new Date().toISOString().slice(0, 10)}.json`;
    a.click();
    URL.revokeObjectURL(a.href);
}

$('#arquivo-import').onchange = async (e) => {
    const arq = e.target.files[0];
    e.target.value = '';
    if (!arq) return;
    let dados;
    try { dados = JSON.parse(await arq.text()); }
    catch { alert('Arquivo inválido.'); return; }
    if (!confirm('Importar este backup vai SUBSTITUIR todas as tarefas, subtarefas e tags atuais. Continuar?')) return;
    try {
        await api.importar(dados);
        await carregar();
        alert('Backup importado com sucesso.');
    } catch (err) { alert('Erro ao importar: ' + err.message); }
};

// ---- Tema ----
const temaToggle = $('#tema-toggle');
function aplicarTema(tema) {
    document.documentElement.dataset.tema = tema;
    temaToggle.checked = tema === 'escuro';
    try { localStorage.setItem('tema', tema); } catch (e) {}
}
temaToggle.onchange = () => aplicarTema(temaToggle.checked ? 'escuro' : 'claro');
function temChave(k) { try { return localStorage.getItem(k) !== null; } catch (e) { return false; } }
let temaSalvo = 'claro';
try { temaSalvo = localStorage.getItem('tema') || temaSalvo; } catch (e) {}
if (!temChave('tema') && window.matchMedia('(prefers-color-scheme: dark)').matches) temaSalvo = 'escuro';
const temaUrl = new URLSearchParams(location.search).get('tema');
if (temaUrl === 'claro' || temaUrl === 'escuro') temaSalvo = temaUrl;
aplicarTema(temaSalvo);

// ---- Formulários ----
$('#btn-tags-nova').onclick = () => abrirSeletorTags($('#btn-tags-nova'), novaTarefaTags, (ids) => {
    novaTarefaTags = ids;
    renderTagsNova();
});

$('#form-tarefa').onsubmit = async (e) => {
    e.preventDefault();
    const input = $('#titulo-tarefa');
    if (!input.value.trim()) return;
    await api.criarTarefa(input.value.trim(), novaTarefaTags);
    input.value = '';
    novaTarefaTags = [];
    renderTagsNova();
    carregar();
};

window.addEventListener('scroll', fecharSeletor, { passive: true });
carregar();
