<?php
// Página principal. Usa filemtime() para "cache-busting":
// o navegador sempre baixa o CSS/JS novo quando o arquivo muda.
$vCss = @filemtime(__DIR__ . '/style.css') ?: time();
$vJs  = @filemtime(__DIR__ . '/app.js') ?: time();
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Minhas Tarefas</title>
    <link rel="stylesheet" href="style.css?v=<?= $vCss ?>">
</head>
<body>
    <!-- Sprite de ícones (Lucide - lucide.dev, ISC License) -->
    <svg width="0" height="0" style="position:absolute" aria-hidden="true">
        <defs>
            <g id="i-sun"><circle cx="12" cy="12" r="4"/><path d="M12 2v2"/><path d="M12 20v2"/><path d="m4.93 4.93 1.41 1.41"/><path d="m17.66 17.66 1.41 1.41"/><path d="M2 12h2"/><path d="M20 12h2"/><path d="m6.34 17.66-1.41 1.41"/><path d="m19.07 4.93-1.41 1.41"/></g>
            <g id="i-moon"><path d="M12 3a6 6 0 0 0 9 9 9 9 0 1 1-9-9Z"/></g>
            <g id="i-plus"><path d="M5 12h14"/><path d="M12 5v14"/></g>
            <g id="i-x"><path d="M18 6 6 18"/><path d="m6 6 12 12"/></g>
            <g id="i-trash"><path d="M3 6h18"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6"/><path d="M8 6V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/><path d="M10 11v6"/><path d="M14 11v6"/></g>
            <g id="i-tag"><path d="M12.586 2.586A2 2 0 0 0 11.172 2H4a2 2 0 0 0-2 2v7.172a2 2 0 0 0 .586 1.414l8.704 8.704a2.426 2.426 0 0 0 3.42 0l6.58-6.58a2.426 2.426 0 0 0 0-3.42z"/><circle cx="7.5" cy="7.5" r="1.5"/></g>
            <g id="i-download"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><path d="m7 10 5 5 5-5"/><path d="M12 15V3"/></g>
            <g id="i-upload"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><path d="m17 8-5-5-5 5"/><path d="M12 3v12"/></g>
            <g id="i-edit"><path d="M12 3H5a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"/><path d="M18.375 2.625a1 1 0 0 1 3 3l-9.013 9.014a2 2 0 0 1-.853.505l-2.873.84a.5.5 0 0 1-.62-.62l.84-2.873a2 2 0 0 1 .506-.852z"/></g>
            <g id="i-check"><path d="M20 6 9 17l-5-5"/></g>
            <g id="i-image"><rect width="18" height="18" x="3" y="3" rx="2" ry="2"/><circle cx="9" cy="9" r="2"/><path d="m21 15-3.086-3.086a2 2 0 0 0-2.828 0L6 21"/></g>
            <g id="i-note"><path d="M15 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7Z"/><path d="M14 2v4a2 2 0 0 0 2 2h4"/><path d="M10 9H8"/><path d="M16 13H8"/><path d="M16 17H8"/></g>
            <g id="i-clock"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></g>
            <g id="i-chevron"><path d="m6 9 6 6 6-6"/></g>
        </defs>
    </svg>

    <main class="app">
        <header>
            <label class="tema-switch" title="Alternar tema claro/escuro">
                <input type="checkbox" id="tema-toggle" aria-label="Alternar tema escuro">
                <span class="tema-trilho">
                    <span class="tema-label tema-label-claro">LIGHT<br>MODE</span>
                    <span class="tema-label tema-label-escuro">DARK<br>MODE</span>
                    <span class="tema-astro">
                        <svg class="ic ico-sol" viewBox="0 0 24 24"><use href="#i-sun"/></svg>
                        <svg class="ic ico-lua" viewBox="0 0 24 24"><use href="#i-moon"/></svg>
                    </span>
                </span>
            </label>
            <h1>Minhas Tarefas</h1>
        </header>

        <form id="form-tarefa" class="nova-tarefa">
            <input type="text" id="titulo-tarefa" placeholder="Nova tarefa..." autocomplete="off" required>
            <button type="button" id="btn-tags-nova" class="btn-tags">
                <svg class="ic" viewBox="0 0 24 24"><use href="#i-tag"/></svg> Tags
            </button>
            <button type="submit">Adicionar</button>
        </form>
        <div id="tags-nova" class="tags-escolhidas"></div>

        <div id="filtros" class="filtros"></div>

        <div id="lista" class="lista"></div>
        <p id="vazio" class="vazio" hidden>Nenhuma tarefa aqui.</p>

        <details id="historico-secao" class="historico-secao" hidden>
            <summary>Histórico <span class="badge" id="historico-contador">0</span></summary>
            <div id="historico" class="lista"></div>
        </details>
    </main>

    <!-- Botão flutuante com menu de ações -->
    <div id="fab" class="fab">
        <div class="fab-menu" id="fab-menu">
            <button type="button" data-acao="nova-tarefa"><span>Nova tarefa</span><svg class="ic" viewBox="0 0 24 24"><use href="#i-edit"/></svg></button>
            <button type="button" data-acao="tags"><span>Gerenciar tags</span><svg class="ic" viewBox="0 0 24 24"><use href="#i-tag"/></svg></button>
            <button type="button" data-acao="exportar"><span>Exportar backup</span><svg class="ic" viewBox="0 0 24 24"><use href="#i-download"/></svg></button>
            <button type="button" data-acao="importar"><span>Importar backup</span><svg class="ic" viewBox="0 0 24 24"><use href="#i-upload"/></svg></button>
        </div>
        <button type="button" class="fab-principal" id="fab-btn" aria-label="Abrir menu de ações">
            <svg class="ic" viewBox="0 0 24 24"><use href="#i-plus"/></svg>
        </button>
    </div>
    <input type="file" id="arquivo-import" accept="application/json,.json" hidden>

    <!-- Modais -->
    <div id="modal-fundo" class="modal-fundo" hidden>
        <div class="modal" id="modal-tags" hidden>
            <div class="modal-topo">
                <h2>Gerenciar tags</h2>
                <button type="button" class="icone modal-fechar" aria-label="Fechar">
                    <svg class="ic" viewBox="0 0 24 24"><use href="#i-x"/></svg>
                </button>
            </div>
            <form id="form-tag" class="nova-tag">
                <input type="text" id="nome-tag" placeholder="Nova tag..." autocomplete="off" required>
                <input type="color" id="cor-tag" value="#2f6feb" title="Cor">
                <button type="submit">Criar</button>
            </form>
            <ul id="lista-tags" class="lista-tags"></ul>
        </div>

        <div class="modal" id="modal-detalhe" hidden>
            <div class="modal-topo">
                <input type="text" id="det-titulo" class="det-titulo" autocomplete="off">
                <button type="button" class="icone modal-fechar" aria-label="Fechar">
                    <svg class="ic" viewBox="0 0 24 24"><use href="#i-x"/></svg>
                </button>
            </div>

            <label class="det-campo">Prazo
                <input type="date" id="det-prazo">
            </label>

            <label class="det-label" for="det-obs">Observações</label>
            <textarea id="det-obs" class="det-obs" rows="4" placeholder="Escreva observações sobre a tarefa..."></textarea>

            <div class="det-imgs-topo">
                <span class="det-label">Imagens</span>
                <button type="button" id="det-add-img" class="btn-tags">
                    <svg class="ic" viewBox="0 0 24 24"><use href="#i-image"/></svg> Adicionar
                </button>
            </div>
            <input type="file" id="det-arquivo" accept="image/*" multiple hidden>
            <div id="det-galeria" class="det-galeria"></div>

            <div class="det-subs-topo">
                <span class="det-label">Subtarefas <span id="det-subs-contador" class="badge"></span></span>
            </div>
            <ul id="det-subs" class="subtarefas"></ul>
            <form id="det-form-sub" class="nova-sub">
                <input type="text" placeholder="Nova subtarefa..." autocomplete="off" required>
                <button type="submit">Ok</button>
            </form>
        </div>
    </div>

    <template id="tpl-tarefa">
        <section class="tarefa">
            <div class="tarefa-cabecalho">
                <span class="check" data-check><svg class="ic" viewBox="0 0 24 24"><use href="#i-check"/></svg></span>
                <span class="tarefa-titulo" data-titulo></span>
                <button class="icone" data-add-sub title="Subtarefas"><svg class="ic" viewBox="0 0 24 24"><use href="#i-plus"/></svg></button>
                <button class="icone" data-del title="Excluir tarefa"><svg class="ic" viewBox="0 0 24 24"><use href="#i-trash"/></svg></button>
            </div>
            <div class="tarefa-badges" data-badges></div>
            <button class="tarefa-meta" data-meta type="button" hidden></button>
            <div class="tarefa-corpo" data-corpo hidden>
                <div class="barra"><div class="barra-fill" data-fill></div></div>
                <ul class="subtarefas" data-subs></ul>
                <form class="nova-sub" data-form-sub>
                    <input type="text" placeholder="Nova subtarefa..." autocomplete="off" required>
                    <button type="submit">Ok</button>
                </form>
            </div>
            <p class="concluida-em" data-concluida-em></p>
        </section>
    </template>

    <template id="tpl-sub">
        <li class="sub">
            <span class="check" data-check><svg class="ic" viewBox="0 0 24 24"><use href="#i-check"/></svg></span>
            <span class="sub-titulo" data-titulo></span>
            <button class="icone" data-del title="Excluir subtarefa"><svg class="ic" viewBox="0 0 24 24"><use href="#i-trash"/></svg></button>
        </li>
    </template>

    <script src="app.js?v=<?= $vJs ?>"></script>
</body>
</html>
