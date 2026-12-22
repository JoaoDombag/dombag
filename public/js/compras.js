/* DOMBAG — Módulo Compras: formulário da requisição e buscas no Yzidro.
   Usado por /compras (lista) e /compras/requisicao (detalhe). */
(function () {
  'use strict';

  var CSRF = document.querySelector('meta[name="cmp-csrf"]').content;

  function esc(s) {
    return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  }

  /** POST com CSRF; devolve o JSON da resposta. */
  function enviar(url, dados) {
    var fd = dados instanceof FormData ? dados : new FormData();
    if (!(dados instanceof FormData)) {
      Object.keys(dados || {}).forEach(function (k) { fd.append(k, dados[k]); });
    }
    fd.append('csrf', CSRF);
    return fetch(url, { method: 'POST', body: fd, credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .catch(function () { return { ok: false, msg: 'Falha de conexão. Tente de novo.' }; });
  }

  /** Lista de sugestões embaixo de um campo (teclado e clique). */
  function sugestoes(input, url, rotulo, escolher) {
    var ul = document.createElement('ul');
    ul.hidden = true;
    ul.setAttribute('role', 'listbox');
    input.parentNode.classList.add('cmp-sug');
    input.parentNode.appendChild(ul);
    input.setAttribute('autocomplete', 'off');
    var timer = null, lista = [], foco = -1, pedido = 0;

    function fechar() { ul.hidden = true; foco = -1; }
    function marcar(i) {
      foco = i;
      Array.prototype.forEach.call(ul.children, function (li, j) { li.classList.toggle('foco', j === i); });
    }
    input.addEventListener('input', function () {
      clearTimeout(timer);
      var q = input.value.trim();
      if (q.length < 2) { fechar(); return; }
      timer = setTimeout(function () {
        var meu = ++pedido;
        fetch(url + encodeURIComponent(q), { credentials: 'same-origin' })
          .then(function (r) { return r.json(); })
          .then(function (d) {
            if (meu !== pedido) return;
            lista = Array.isArray(d) ? d : [];
            ul.innerHTML = lista.map(function (o) { return '<li role="option">' + rotulo(o) + '</li>'; }).join('');
            ul.hidden = !lista.length;
            foco = -1;
          })
          .catch(fechar);
      }, 250);
    });
    ul.addEventListener('mousedown', function (ev) {
      var li = ev.target.closest('li');
      if (!li) return;
      ev.preventDefault();
      escolher(lista[Array.prototype.indexOf.call(ul.children, li)]);
      fechar();
    });
    input.addEventListener('keydown', function (ev) {
      if (ul.hidden) return;
      if (ev.key === 'ArrowDown') { ev.preventDefault(); marcar(Math.min(foco + 1, lista.length - 1)); }
      else if (ev.key === 'ArrowUp') { ev.preventDefault(); marcar(Math.max(foco - 1, 0)); }
      else if (ev.key === 'Enter' && foco >= 0) { ev.preventDefault(); escolher(lista[foco]); fechar(); }
      else if (ev.key === 'Escape') { fechar(); }
    });
    input.addEventListener('blur', function () { setTimeout(fechar, 150); });
  }

  // ── Itens da requisição ────────────────────────────────────────────────────
  function linhaItem(box, it) {
    it = it || {};
    var n = box.children.length + 1;
    var div = document.createElement('div');
    div.className = 'cmp-item';
    div.innerHTML =
      '<div class="field desc"><label>Item ' + n + ' *</label>' +
        '<input type="text" name="item_desc[]" maxlength="200" required placeholder="O que precisa (busca no cadastro do Yzidro)" value="' + esc(it.descricao) + '">' +
        '<input type="hidden" name="item_pro[]" value="' + esc(it.pro || '') + '"></div>' +
      '<div class="field"><label>Quantidade *</label><input type="text" name="item_qtd[]" inputmode="decimal" required value="' + esc(it.qtd) + '"></div>' +
      '<div class="field"><label>Unidade</label><input type="text" name="item_un[]" maxlength="10" placeholder="UN" value="' + esc(it.unidade) + '"></div>' +
      '<div class="field"><label>&nbsp;</label><button type="button" class="cmp-x" title="Tirar o item" aria-label="Tirar o item ' + n + '">×</button></div>' +
      '<div class="field obs"><input type="text" name="item_obs[]" maxlength="300" placeholder="Detalhe do item (medida, marca, cor...), se precisar" value="' + esc(it.obs) + '"></div>';
    box.appendChild(div);
    var desc = div.querySelector('input[name="item_desc[]"]');
    var pro = div.querySelector('input[name="item_pro[]"]');
    var un = div.querySelector('input[name="item_un[]"]');
    desc.addEventListener('input', function () { pro.value = ''; });
    sugestoes(desc, '/compras?acao=produtos&q=',
      function (o) { return '<b>' + esc(o.codigo) + '</b> · ' + esc(o.descricao) + (o.unidade ? ' <span class="cmp-muted">(' + esc(o.unidade) + ')</span>' : ''); },
      function (o) { desc.value = o.descricao; pro.value = o.codigo; if (o.unidade) un.value = o.unidade; });
    div.querySelector('.cmp-x').addEventListener('click', function () {
      if (box.children.length > 1) { div.remove(); renumerar(box); }
      else { desc.value = ''; pro.value = ''; div.querySelector('input[name="item_qtd[]"]').value = ''; }
    });
    return div;
  }
  function renumerar(box) {
    Array.prototype.forEach.call(box.children, function (d, i) {
      d.querySelector('.desc label').textContent = 'Item ' + (i + 1) + ' *';
    });
  }

  /** Abre o formulário da requisição (dados = requisição existente ou nada). */
  function abrirRequisicao(dados) {
    var dlg = document.getElementById('dlg-req');
    var f = document.getElementById('form-req');
    f.reset();
    dados = dados || {};
    f.elements.id.value = dados.id || '';
    f.elements.setor.value = dados.setor || '';
    f.elements.necessidade.value = dados.necessidade || '';
    f.elements.prioridade.value = dados.prioridade || 'normal';
    f.elements.justificativa.value = dados.justificativa || '';
    document.getElementById('dlg-req-titulo').textContent = dados.id ? 'Alterar requisição nº ' + dados.id : 'Nova requisição de compra';
    var box = document.getElementById('req-itens');
    box.innerHTML = '';
    (dados.itens && dados.itens.length ? dados.itens : [{}]).forEach(function (it) { linhaItem(box, it); });
    document.getElementById('req-msg').textContent = '';
    dlg.showModal();
    box.querySelector('input').focus();
  }

  function salvarRequisicao(ev) {
    ev.preventDefault();
    var f = ev.target, msg = document.getElementById('req-msg');
    var bt = document.querySelector('button[form="form-req"]');
    bt.disabled = true;
    msg.textContent = 'Salvando...';
    var fd = new FormData(f);
    fd.append('acao', 'salvar_requisicao');
    enviar('/compras', fd).then(function (r) {
      bt.disabled = false;
      msg.textContent = r.msg || '';
      if (r.ok) location.href = '/compras/requisicao?id=' + r.id;
    });
  }

  document.addEventListener('DOMContentLoaded', function () {
    var f = document.getElementById('form-req');
    if (f) {
      f.addEventListener('submit', salvarRequisicao);
      document.getElementById('req-mais').addEventListener('click', function () {
        linhaItem(document.getElementById('req-itens')).querySelector('input').focus();
      });
    }
  });

  window.Compras = { esc: esc, enviar: enviar, sugestoes: sugestoes, abrirRequisicao: abrirRequisicao };
})();
