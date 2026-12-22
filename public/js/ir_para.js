// ══════════════════════════════════════════════════════════════════════
//  DOMBAG — Etiqueta "Ir para <tela>" nos links que levam a outra página
//  Usada pelo Dashboard e pelo BI da Produção. Os nomes das telas vêm de
//  window.DW_TELAS (href => nome do menu, gerado de config/pages.php).
//    DombagIrPara.texto(url)        -> "Ir para Relatório de Produção" (ou "Abrir")
//    DombagIrPara.ligar(raiz, seletor, pausado)
//        mostra a etiqueta ao passar o mouse nos links de raiz que casam com
//        o seletor; pausado() devolve true quando não deve aparecer.
// ══════════════════════════════════════════════════════════════════════
(function () {
  'use strict';
  const TELAS = window.DW_TELAS || {};

  function nome(url) {
    let u;
    try { u = new URL(url, location.href); } catch (e) { return null; }
    if (u.origin !== location.origin) return null;
    // Caminho exato ou o pai mais próximo (/compras/requisicao -> /compras)
    let p = u.pathname.replace(/\/+$/, '') || '/';
    while (p) {
      if (TELAS[p]) return TELAS[p];
      p = p.slice(0, p.lastIndexOf('/'));
    }
    return null;
  }

  function texto(url) {
    const n = nome(url);
    return n ? 'Ir para ' + n : 'Abrir';
  }

  let dica = null;
  function criar() {
    if (dica) return dica;
    // Estilo aqui mesmo: a etiqueta é igual em toda tela que usa este arquivo
    const css = document.createElement('style');
    css.textContent = '.ir-para-dica{position:fixed;left:0;top:0;z-index:9999;pointer-events:none;opacity:0;transition:opacity .12s;' +
      'background:var(--marca-escuro,#324A78);color:#fff;font:600 11.5px/1 var(--font-texto,"Encode Sans",sans-serif);white-space:nowrap;' +
      'padding:7px 10px;border-radius:6px;box-shadow:0 4px 14px rgba(0,0,0,.3)}.ir-para-dica.on{opacity:1}' +
      '@media (hover:none){.ir-para-dica{display:none}}';
    document.head.appendChild(css);
    dica = document.createElement('div');
    dica.className = 'ir-para-dica';
    dica.setAttribute('aria-hidden', 'true');
    document.body.appendChild(dica);
    return dica;
  }

  function ligar(raiz, seletor, pausado) {
    if (!raiz) return;
    const el = criar();
    let atual = null;
    const esconder = () => { el.classList.remove('on'); atual = null; };
    const mover = ev => {
      const m = 14, w = el.offsetWidth, h = el.offsetHeight;
      let x = ev.clientX + m, y = ev.clientY + m + 4;
      if (x + w > window.innerWidth - 8) x = ev.clientX - w - m;
      if (y + h > window.innerHeight - 8) y = ev.clientY - h - m;
      el.style.transform = 'translate(' + x + 'px,' + y + 'px)';
    };
    raiz.addEventListener('mouseover', ev => {
      if (pausado && pausado()) return esconder();
      const a = ev.target.closest(seletor);
      if (a === atual) return;
      if (!a || !raiz.contains(a)) return esconder();
      atual = a;
      el.textContent = '→ ' + texto(typeof a.href === 'string' ? a.href : a.getAttribute('href'));
      el.classList.add('on');
      mover(ev);
    });
    raiz.addEventListener('mousemove', ev => { if (atual) mover(ev); });
    raiz.addEventListener('mouseleave', esconder);
    window.addEventListener('scroll', esconder, { passive: true, capture: true });
  }

  window.DombagIrPara = { nome: nome, texto: texto, ligar: ligar };
})();
