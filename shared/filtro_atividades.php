<?php
declare(strict_types=1);

// ══════════════════════════════════════════════════════════════
//  DOMBAG — Caixa de seleção de atividades (topbar dos BIs)
//  Usada no BI de Eficiência e no BI Individual. Cada atividade marcada
//  aparece na tela; a escolha fica salva neste navegador e vale nas duas
//  telas (localStorage 'dombag_atividades_ocultas'). Guarda as DESMARCADAS,
//  para que uma atividade nova apareça sozinha.
//  Na URL, ?atividades=7,8 mostra só essas (TV fixa) e não salva nada.
//
//  JS: window.FiltroAtividades.visivel(atp), .aoMudar(fn), .lista
// ══════════════════════════════════════════════════════════════

require_once dirname(__DIR__) . '/modules/pcp/producao_tipo.php';

// Atividades apontadas nos últimos 90 dias, na ordem da fábrica, com o tipo
// (bag ou sacaria) pelo grupo de produto mais apontado em cada uma.
function filtroAtividadesLista($pg): array
{
    if (!$pg) {
        return [];
    }
    $sql = "
        SELECT A.ATP_CODIGO
              ,TRIM(ATP.ATP_DESCRICAO) AS ETAPA
              ,MODE() WITHIN GROUP (ORDER BY P.GRP_CODIGO) AS GRP
          FROM OP_ITENS_ATIVIDADES_APONTADAS A
          JOIN PRODUTO P ON P.PRO_CODIGO = A.PRO_CODIGO
          LEFT JOIN ATIVIDADE_PRODUCAO ATP ON ATP.ATP_CODIGO = A.ATP_CODIGO
         WHERE NOT A.OIAP_EXCLUIDO
           AND TRIM(A.OIAP_STATUS) <> 'C'
           AND A.OIAP_DATA_HORA_INICIO >= CURRENT_DATE - 90
         GROUP BY A.ATP_CODIGO, ATP.ATP_DESCRICAO
    ";
    $res = @pg_query($pg, $sql);
    if (!$res) {
        return [];
    }
    $lista = [];
    foreach (pg_fetch_all($res) ?: [] as $r) {
        $atp  = (int) $r['atp_codigo'];
        $tipo = match ((int) $r['grp']) {
            PROD_GRP_BAG     => PROD_TIPO_BAG,
            PROD_GRP_SACARIA => PROD_TIPO_SACARIA,
            default          => null,
        };
        $lista[] = [
            'atp'     => $atp,
            'etapa'   => prodEtapaNome($r['etapa'] ?? '') ?: ('Atividade ' . $atp),
            'tipo'    => $tipo,
            'unidade' => prodUnidade($tipo),
            'ordem'   => prodAtpOrdem($atp),
        ];
    }
    pg_free_result($res);
    usort($lista, static fn ($a, $b) => $a['ordem'] <=> $b['ordem']);
    return $lista;
}

// Botão + painel com as caixas. Vai dentro de .topbar-actions.
function filtroAtividadesRender(array $lista): void
{
    $e = static fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
    $grupos = [PROD_TIPO_BAG => 'Bag', PROD_TIPO_SACARIA => 'Sacaria', '' => 'Outras'];
    ?>
<div class="fa-filtro" id="faFiltro">
  <button type="button" class="btn-secondary fa-botao" id="faBotao" aria-expanded="false" aria-controls="faPainel" title="Escolher as atividades que aparecem na tela">
    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="3" width="18" height="18" rx="3"/><polyline points="8 12 11 15 16 9"/></svg>
    <span>Atividades</span><span class="fa-cont" id="faCont">todas</span>
    <svg class="fa-seta" width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="6 9 12 15 18 9"/></svg>
  </button>
  <div class="fa-painel" id="faPainel" hidden>
    <div class="fa-topo">
      <strong>Atividades exibidas</strong>
      <span class="fa-acoes"><button type="button" data-fa="todas">Todas</button><button type="button" data-fa="nenhuma">Nenhuma</button></span>
    </div>
    <p class="fa-url" id="faUrl" hidden>Escolha vinda do link (?atividades=…): vale só nesta tela e não fica salva.</p>
    <?php if (!$lista): ?>
      <p class="fa-vazio">Nenhuma atividade apontada nos últimos 90 dias.</p>
    <?php endif; ?>
    <?php foreach ($grupos as $tipo => $nome):
        $itens = array_values(array_filter($lista, static fn ($a) => (string) $a['tipo'] === (string) $tipo));
        if (!$itens) continue; ?>
      <div class="fa-grupo">
        <div class="fa-grupo-tit"><span><?= $e($nome) ?></span><button type="button" data-fa-so="<?= $e($tipo) ?>">só <?= $e(mb_strtolower($nome, 'UTF-8')) ?></button></div>
        <?php foreach ($itens as $a): ?>
          <label class="fa-item"><input type="checkbox" value="<?= (int) $a['atp'] ?>" data-tipo="<?= $e($a['tipo']) ?>" checked><span><?= $e($a['etapa']) ?></span></label>
        <?php endforeach; ?>
      </div>
    <?php endforeach; ?>
  </div>
</div>
<style>
  .fa-filtro { position: relative; }
  .fa-botao { display: inline-flex; align-items: center; gap: 6px; white-space: nowrap; }
  .fa-cont { font-size: 11px; font-weight: 800; padding: 1px 8px; border-radius: 20px; background: rgba(0,201,167,.16); color: var(--teal, #00c9a7); }
  .fa-cont.parcial { background: rgba(245,158,11,.18); color: var(--amber, #f59e0b); }
  .fa-seta { transition: transform .15s; }
  .fa-botao[aria-expanded="true"] .fa-seta { transform: rotate(180deg); }
  .fa-painel { position: absolute; right: 0; top: calc(100% + 6px); z-index: 1200; width: 290px; max-height: min(70vh, 520px); overflow-y: auto;
    background: var(--modal-bg, #22365d); color: var(--text-primary, #eef2f8); border: 1px solid var(--border, rgba(255,255,255,.1));
    border-radius: 12px; box-shadow: 0 16px 40px rgba(0,0,0,.35); padding: 10px 12px 12px; text-align: left; }
  .fa-topo strong { white-space: nowrap; }
  .fa-topo { display: flex; align-items: center; justify-content: space-between; gap: 8px; padding-bottom: 8px; border-bottom: 1px solid var(--border, rgba(255,255,255,.1)); font-size: 13px; }
  .fa-acoes { display: inline-flex; gap: 4px; }
  .fa-painel button { font: inherit; font-size: 11px; font-weight: 700; padding: 3px 8px; border-radius: 6px; cursor: pointer;
    border: 1px solid var(--border, rgba(255,255,255,.1)); background: transparent; color: var(--text-muted, #93a5c4); }
  .fa-painel button:hover { color: var(--text-primary, #eef2f8); border-color: var(--teal, #00c9a7); }
  .fa-url { margin: 8px 0 0; font-size: 11px; color: var(--amber, #f59e0b); }
  .fa-vazio { margin: 10px 0 0; font-size: 12px; color: var(--text-muted, #93a5c4); }
  .fa-grupo { margin-top: 10px; }
  .fa-grupo-tit { display: flex; align-items: center; justify-content: space-between; font-size: 11px; font-weight: 800; letter-spacing: .06em; text-transform: uppercase; color: var(--text-muted, #93a5c4); margin-bottom: 4px; }
  .fa-grupo-tit button { text-transform: none; letter-spacing: 0; font-size: 10px; padding: 2px 7px; }
  .fa-item { display: flex; align-items: center; gap: 9px; min-height: 32px; padding: 2px 6px; border-radius: 7px; cursor: pointer; font-size: 13px; }
  .fa-item:hover { background: var(--card-hover, rgba(255,255,255,.06)); }
  .fa-item input { width: 16px; height: 16px; accent-color: var(--teal, #00c9a7); cursor: pointer; flex: 0 0 auto; }
  @media (max-width: 768px) {
    .fa-filtro { flex: 1 1 0; min-width: 0; }
    .fa-botao { width: 100%; justify-content: center; }
    .fa-painel { position: fixed; left: 12px; right: 12px; top: auto; bottom: 12px; width: auto; max-height: 70vh; }
    .fa-item { min-height: 44px; }
  }
</style>
<script>
window.FiltroAtividades = (function () {
  var CHAVE = 'dombag_atividades_ocultas';
  var raiz = document.getElementById('faFiltro');
  var botao = document.getElementById('faBotao');
  var painel = document.getElementById('faPainel');
  var caixas = Array.prototype.slice.call(painel.querySelectorAll('input[type=checkbox]'));
  var ouvintes = [];
  var ocultas = {};
  var daUrl = null; // lista de atividades visíveis vinda de ?atividades=

  var p = new URLSearchParams(location.search).get('atividades');
  if (p) {
    daUrl = {};
    p.split(',').forEach(function (v) { var n = parseInt(v, 10); if (n > 0) daUrl[n] = true; });
    document.getElementById('faUrl').hidden = false;
  } else {
    try { (JSON.parse(localStorage.getItem(CHAVE) || '[]') || []).forEach(function (n) { ocultas[Number(n)] = true; }); } catch (e) { ocultas = {}; }
  }

  function visivel(atp) {
    atp = Number(atp);
    return daUrl ? !!daUrl[atp] : !ocultas[atp];
  }

  function mostra() {
    var marcadas = 0;
    caixas.forEach(function (c) { c.checked = visivel(c.value); if (c.checked) marcadas++; });
    var cont = document.getElementById('faCont');
    var todas = marcadas === caixas.length;
    cont.textContent = todas ? 'todas' : marcadas + ' de ' + caixas.length;
    cont.classList.toggle('parcial', !todas);
  }

  function aplica(novo) { // novo: { atp: true } das visíveis
    if (daUrl) {
      daUrl = novo;
    } else {
      ocultas = {};
      caixas.forEach(function (c) { if (!novo[Number(c.value)]) ocultas[Number(c.value)] = true; });
      try { localStorage.setItem(CHAVE, JSON.stringify(Object.keys(ocultas).map(Number))); } catch (e) { /* vale só nesta tela */ }
    }
    mostra();
    ouvintes.forEach(function (fn) { fn(); });
  }

  function marcadasAgora() {
    var v = {};
    caixas.forEach(function (c) { if (c.checked) v[Number(c.value)] = true; });
    return v;
  }

  caixas.forEach(function (c) { c.addEventListener('change', function () { aplica(marcadasAgora()); }); });
  painel.addEventListener('click', function (e) {
    var b = e.target.closest('button');
    if (!b) return;
    var v = {};
    if (b.dataset.fa === 'todas') caixas.forEach(function (c) { v[Number(c.value)] = true; });
    else if (b.dataset.fa === 'nenhuma') v = {};
    else if (b.hasAttribute('data-fa-so')) caixas.forEach(function (c) { if (c.dataset.tipo === b.dataset.faSo) v[Number(c.value)] = true; });
    else return;
    aplica(v);
  });

  function abre(sim) {
    painel.hidden = !sim;
    botao.setAttribute('aria-expanded', sim ? 'true' : 'false');
  }
  botao.addEventListener('click', function () { abre(painel.hidden); });
  document.addEventListener('click', function (e) { if (!painel.hidden && !raiz.contains(e.target)) abre(false); });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && !painel.hidden) { abre(false); botao.focus(); } });

  mostra();
  return {
    visivel: visivel,
    aoMudar: function (fn) { ouvintes.push(fn); },
    lista: <?= json_encode($lista, JSON_UNESCAPED_UNICODE) ?>
  };
})();
</script>
    <?php
}
