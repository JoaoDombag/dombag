<?php
declare(strict_types=1);
require_once $_SERVER['DOCUMENT_ROOT'] . '/config/config.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/modules/login/auth.php';

// ══════════════════════════════════════════════════════════════
//  DOMBAG — Documentação: Precificação 2027, fluxo completo
//  Só administradores (a tela da precificação também é só deles).
//  As capturas e o PDF ficam em docs/ (bloqueado no .htaccess) e só
//  saem por aqui, depois de conferir que quem pede é administrador.
// ══════════════════════════════════════════════════════════════

$st = dbPDO()->prepare('SELECT USU_ADMIN FROM USUARIOS WHERE USU_CODIGO = :c');
$st->execute([':c' => usuCodigo()]);
if (empty($st->fetchColumn())) {
    http_response_code(403);
    include $_SERVER['DOCUMENT_ROOT'] . '/shared/403.php';
    exit;
}

$dirDocs = dirname(__DIR__, 2) . '/docs';

// /documentacao/precificacao/img/<nome> e /documentacao/precificacao/pdf
if (isset($_GET['img']) || isset($_GET['pdf'])) {
    if (isset($_GET['pdf'])) {
        $arq = $dirDocs . '/Precificacao-2027.pdf';
        $tipo = 'application/pdf';
    } else {
        $nome = (string) $_GET['img'];
        $arq = preg_match('/^[a-z0-9-]{1,60}$/', $nome) ? $dirDocs . '/img/precificacao/' . $nome . '.webp' : '';
        $tipo = 'image/webp';
    }
    if ($arq === '' || !is_file($arq)) { http_response_code(404); exit; }
    header('Content-Type: ' . $tipo);
    header('Content-Length: ' . filesize($arq));
    header('Cache-Control: private, max-age=86400');
    header('X-Content-Type-Options: nosniff');
    if (isset($_GET['pdf'])) header('Content-Disposition: inline; filename="Precificacao-2027.pdf"');
    readfile($arq);
    exit;
}

$h = static fn (string $t): string => htmlspecialchars($t, ENT_QUOTES, 'UTF-8');

// Captura de tela: nome do arquivo, largura e altura (para não pular a página ao carregar) e legenda.
$fig = static function (string $nome, int $w, int $hgt, string $legenda, string $classe = '') use ($h): string {
    $src = '/documentacao/precificacao/img/' . $nome;
    return '<figure class="pd-fig ' . $h($classe) . '"><a href="' . $h($src) . '" target="_blank" rel="noopener" title="Abrir em tamanho real">'
         . '<img src="' . $h($src) . '" width="' . $w . '" height="' . $hgt . '" alt="' . $h($legenda) . '" loading="lazy"></a>'
         . '<figcaption>' . $h($legenda) . '</figcaption></figure>';
};

$indice = [
    'visao'     => 'Visão geral',
    'fluxo'     => 'O fluxo completo',
    'passos'    => 'Passo a passo',
    'calculo'   => 'Como o preço é calculado',
    'impostos'  => 'Regras dos impostos',
    'custos'    => 'De onde vem o custo',
    'abas'      => 'As outras abas',
    'dados'     => 'Por dentro do sistema',
    'cuidados'  => 'Cuidados',
    'duvidas'   => 'Dúvidas comuns',
];
?>
<!DOCTYPE html>
<html lang="pt-br" data-theme="<?= htmlspecialchars(dombagTema()) ?>">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Precificação 2027 · Documentação | DOMBAG</title>
<link rel="stylesheet" href="/public/css/unified_admin.css?v=20261210">
<?php require_once $_SERVER['DOCUMENT_ROOT'] . '/shared/app_icone.php'; appHeadTags(); ?>
<style>
  .pd { --pd-linha: var(--amber); --pd-titulo: 'Encode Sans SemiExpanded', 'Encode Sans', 'Segoe UI', system-ui, sans-serif; display: block; overflow: auto; padding: 0 !important; scroll-behavior: smooth; }
  :root[data-theme="claro"] .pd { --pd-linha: #b45309; }
  .pd :focus-visible { outline: 2px solid var(--blue-light); outline-offset: 2px; border-radius: 3px; }

  .pd-capa { padding: 40px 40px 34px; border-bottom: 1px solid var(--border); background: var(--blue-mid); }
  .pd-capa-in { max-width: 1180px; margin: 0 auto; }
  .pd-voltar { font-size: 13px; color: var(--text-muted); text-decoration: none; }
  .pd-voltar:hover { color: var(--text-primary); }
  .pd-capa h2 { margin-top: 10px; font: 700 clamp(34px, 4.8vw, 60px)/1.04 var(--pd-titulo); font-stretch: 75%; letter-spacing: -.5px; }
  .pd-capa p { margin-top: 12px; max-width: 64ch; font-size: 15px; line-height: 1.55; color: var(--text-muted); }
  .pd-acoes { display: flex; flex-wrap: wrap; gap: 10px; margin-top: 20px; }
  .pd-acoes a { display: inline-flex; align-items: center; min-height: 40px; padding: 0 16px; border-radius: 8px; font-size: 14px; font-weight: 600; text-decoration: none; }
  .pd-acoes .pri { background: var(--blue-accent, #324A78); color: #fff; }
  .pd-acoes .sec { border: 1px solid var(--border); color: var(--text-primary); }

  .pd-corpo { display: grid; grid-template-columns: 200px minmax(0, 1fr); gap: 44px; max-width: 1260px; margin: 0 auto; padding: 28px 40px 72px; }
  .pd-indice { position: sticky; top: 24px; align-self: start; font-size: 13px; }
  .pd-indice a { display: block; padding: 5px 0; color: var(--text-muted); text-decoration: none; }
  .pd-indice a:hover { color: var(--text-primary); }
  .pd main { min-width: 0; max-width: 980px; }

  .pd-secao { margin-top: 38px; scroll-margin-top: 16px; }
  .pd-secao:first-child { margin-top: 0; }
  .pd-secao > h3 { font: 700 28px/1.15 var(--pd-titulo); font-stretch: 75%; padding-bottom: 8px; border-bottom: 2px solid var(--blue-light); }
  .pd h4 { margin: 26px 0 6px; font: 700 18px/1.25 var(--pd-titulo); font-stretch: 85%; }
  .pd h4 .n { display: inline-flex; align-items: center; justify-content: center; width: 26px; height: 26px; margin-right: 8px; border-radius: 50%; border: 2px solid var(--pd-linha); font-size: 13px; vertical-align: 2px; }
  .pd p, .pd li { font-size: 14px; line-height: 1.6; color: var(--text-muted); }
  .pd p { margin-top: 8px; max-width: 75ch; }
  .pd p b, .pd li b, .pd td b { color: var(--text-primary); }
  .pd ul, .pd ol { margin: 8px 0 0; padding-left: 22px; max-width: 75ch; }
  .pd li { margin-top: 4px; }
  .pd li::marker { color: var(--pd-linha); font-weight: 700; }

  .pd-caixa { margin-top: 14px; padding: 14px 18px; border-left: 3px solid var(--blue-light); border-radius: 0 10px 10px 0; background: color-mix(in srgb, var(--blue-light) 9%, transparent); }
  .pd-caixa.alerta { border-left-color: var(--pd-linha); background: color-mix(in srgb, var(--pd-linha) 10%, transparent); }
  .pd-caixa p:first-child, .pd-caixa ul:first-child { margin-top: 0; }

  .pd-formula { margin: 12px 0; padding: 12px 16px; border: 1px solid var(--border); border-radius: 10px; text-align: center; font-size: 15px; color: var(--text-primary); overflow-x: auto; }

  .pd .table-wrap { margin-top: 12px; }
  .pd table { width: 100%; border-collapse: collapse; font-size: 13.5px; }
  .pd th { text-align: left; padding: 8px 10px; font-size: 12px; font-weight: 700; color: var(--text-muted); border-bottom: 1px solid var(--border); }
  .pd td { padding: 8px 10px; border-bottom: 1px solid var(--border); vertical-align: top; color: var(--text-muted); }
  .pd td.n, .pd th.n { text-align: right; white-space: nowrap; }
  .pd tr.tot td { font-weight: 700; color: var(--text-primary); }

  .pd-fig { margin: 16px 0 6px; }
  .pd-fig img { display: block; width: 100%; height: auto; border: 1px solid var(--border); border-radius: 10px; background: #172440; }
  .pd-fig.estreita img { max-width: 460px; }
  .pd-fig.media img { max-width: 720px; }
  .pd-fig figcaption { margin-top: 6px; font-size: 12.5px; color: var(--text-muted); }
  .pd-lado { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); gap: 20px; align-items: start; }
  .pd-lado > div > h4:first-child { margin-top: 18px; }

  /* Diagrama do fluxo: a linha de costura liga as etapas */
  .pd-fluxo { list-style: none; margin: 18px 0 0; padding: 0; display: grid; grid-template-columns: repeat(6, minmax(0, 1fr)); gap: 0; position: relative; max-width: none; }
  .pd-fluxo::before { content: ''; position: absolute; left: 18px; right: 16.66%; top: 17px; height: 3px; background: repeating-linear-gradient(90deg, var(--pd-linha) 0 10px, transparent 10px 17px); }
  .pd-fluxo li { position: relative; margin: 0; padding-right: 14px; }
  .pd-fluxo li::marker { content: none; }
  .pd-fluxo i { display: flex; align-items: center; justify-content: center; width: 36px; height: 36px; border-radius: 50%; border: 3px solid var(--pd-linha); background: var(--bg-primary, var(--blue-mid)); font: 700 14px var(--pd-titulo); font-style: normal; color: var(--text-primary); }
  .pd-fluxo b { display: block; margin-top: 10px; font: 700 16px/1.2 var(--pd-titulo); font-stretch: 85%; color: var(--text-primary); }
  .pd-fluxo span { display: block; margin-top: 4px; font-size: 12.5px; line-height: 1.4; }
  .pd-fluxo a { color: inherit; text-decoration: none; }
  .pd-fluxo a:hover b { color: var(--pd-linha); }

  /* Composição da nota (barra) */
  .pd-barra { display: flex; height: 38px; margin-top: 14px; border-radius: 8px; overflow: hidden; font-size: 12.5px; font-weight: 700; }
  .pd-barra div { display: flex; align-items: center; justify-content: center; white-space: nowrap; overflow: hidden; }
  .pd-barra .l { background: #324A78; color: #fff; }
  .pd-barra .i { background: #0CB7F2; color: #172440; }
  .pd-barra .c { background: #22FFE4; color: #172440; }
  .pd-legenda { display: flex; flex-wrap: wrap; gap: 6px 18px; margin-top: 8px; font-size: 12.5px; color: var(--text-muted); }
  .pd-legenda span::before { content: ''; display: inline-block; width: 10px; height: 10px; margin-right: 6px; border-radius: 2px; background: var(--c); }

  /* Diagrama dos dados */
  .pd-arq { display: grid; grid-template-columns: 1fr 40px 1fr 40px 1fr; align-items: center; margin-top: 16px; }
  .pd-arq .col { display: grid; gap: 10px; }
  .pd-no { padding: 12px 14px; border: 1px solid var(--border); border-radius: 10px; font-size: 13px; line-height: 1.45; color: var(--text-muted); }
  .pd-no b { display: block; margin-bottom: 2px; font-size: 14px; color: var(--text-primary); }
  .pd-no.forte { border-color: var(--blue-light); }
  .pd-seta { text-align: center; font-size: 20px; color: var(--pd-linha); }

  .pd-duvida { border-bottom: 1px solid var(--border); }
  .pd-duvida:first-of-type { margin-top: 12px; border-top: 1px solid var(--border); }
  .pd-duvida summary { padding: 11px 0; font-size: 14px; font-weight: 600; cursor: pointer; }
  .pd-duvida p { margin: 0 0 12px; }

  @media (max-width: 1000px) {
    .pd-corpo { grid-template-columns: minmax(0, 1fr); gap: 0; padding: 22px 20px 48px; }
    .pd-indice { display: none; }
    .pd-capa { padding: 28px 20px; }
    .pd-lado { grid-template-columns: minmax(0, 1fr); }
  }
  @media (max-width: 760px) {
    .pd-fluxo { grid-template-columns: minmax(0, 1fr); gap: 16px; }
    .pd-fluxo::before { right: auto; left: 17px; top: 18px; bottom: 30px; width: 3px; height: auto; background: repeating-linear-gradient(180deg, var(--pd-linha) 0 10px, transparent 10px 17px); }
    .pd-fluxo a { display: grid; grid-template-columns: 36px minmax(0, 1fr); column-gap: 14px; min-height: 44px; }
    .pd-fluxo i { grid-row: span 2; }
    .pd-fluxo b { margin-top: 0; }
    .pd-arq { grid-template-columns: minmax(0, 1fr); }
    .pd-seta { transform: rotate(90deg); }
    .pd-duvida summary { min-height: 44px; padding: 12px 0; }
    .pd-acoes a { min-height: 44px; }
  }
  @media (prefers-reduced-motion: reduce) { .pd { scroll-behavior: auto; } }
</style>
</head>
<body>
<div class="app-wrapper">
  <?php include $_SERVER['DOCUMENT_ROOT'] . '/shared/sidebar.php'; ?>

  <div class="main">
    <header class="topbar">
      <div class="topbar-left">
        <div class="page-title">
          <h1>Documentação</h1>
          <p>Precificação 2027 · fluxo completo</p>
        </div>
      </div>
    </header>

    <div class="content pd">
      <section class="pd-capa">
        <div class="pd-capa-in">
          <a class="pd-voltar" href="/documentacao">← Documentação</a>
          <h2>Precificação 2027<br>Sacaria e Big Bag</h2>
          <p>Como sair do pedido do cliente ao preço de 2027, com a CBS e o IBS por fora e o ICMS por dentro. Cada etapa traz a tela de verdade, o que preencher e como conferir.</p>
          <p>Para o preço de 2026 há a tela Precificação 2026, no mesmo menu: é a mesma calculadora com a conta da planilha de 2026 (ICMS e PIS/Cofins dentro do preço, material × 0,7875 e mão de obra da tabela 2026).</p>
          <div class="pd-acoes">
            <a class="pri" href="/financeiro/precificacao">Abrir a Precificação 2027</a>
            <a class="sec" href="/documentacao/precificacao/pdf" target="_blank" rel="noopener">Resumo em PDF</a>
          </div>
        </div>
      </section>

      <div class="pd-corpo">
        <nav class="pd-indice" aria-label="Nesta página">
          <?php foreach ($indice as $ancora => $titulo): ?>
            <a href="#<?= $h($ancora) ?>"><?= $h($titulo) ?></a>
          <?php endforeach; ?>
        </nav>

        <main>
          <!-- ── Visão geral ─────────────────────────────────────── -->
          <section class="pd-secao" id="visao">
            <h3>Visão geral</h3>
            <p>A tela fica no menu <b>Financeiro → Precificação 2027</b> e só os administradores enxergam. Ela calcula o preço de um pedido de sacaria ou big bag para 2027, mostra a base e a alíquota de cada imposto para explicar ao cliente e diz se vale aceitar o preço que o cliente propõe.</p>
            <div class="pd-caixa">
              <p><b>Regra de ouro:</b> em 2027 não perder margem, nem em reais nem em percentual, e ficar sempre no cenário mais conservador.</p>
            </div>
            <p>A calculadora nasceu no projeto de revisão de preços da Alessa e foi trazida para dentro do sistema com as mesmas fórmulas. Os custos dos materiais, as compras e o consumo das ordens de produção vêm direto do Yzidro.</p>
            <?= $fig('01-visao-geral', 1400, 980, 'A tela inteira: o produto e as condições à esquerda, a memória da nota à direita e o preço final no alto.') ?>
          </section>

          <!-- ── Fluxo ───────────────────────────────────────────── -->
          <section class="pd-secao" id="fluxo">
            <h3>O fluxo completo</h3>
            <p>Do dado do Yzidro ao texto que vai para o cliente, o preço passa por seis etapas. Clique numa etapa para ver o passo a passo.</p>
            <ol class="pd-fluxo">
              <li><a href="#passo-produto"><i>1</i><b>Produto</b><span>Medidas, tecido, gramatura e acessórios. A composição vira quilos e metros de cada material.</span></a></li>
              <li><a href="#passo-custo"><i>2</i><b>Custo</b><span>Preço de cada material pelo Yzidro, mão de obra automática e outros insumos.</span></a></li>
              <li><a href="#passo-compra"><i>3</i><b>Compra e venda</b><span>UF do fornecedor e do cliente, ICMS, SUFRAMA, IPI, comissão e frete.</span></a></li>
              <li><a href="#passo-margem"><i>4</i><b>Margem</b><span>% do preço final que deve sobrar de lucro.</span></a></li>
              <li><a href="#calculo"><i>5</i><b>Preço</b><span>Valor sem impostos, ICMS por dentro e CBS/IBS por fora.</span></a></li>
              <li><a href="#passo-texto"><i>6</i><b>Decisão</b><span>Preço proposto pelo cliente, crédito × débito e texto para o cliente.</span></a></li>
            </ol>
            <div class="pd-caixa">
              <p>Tudo é recalculado na hora, a cada campo alterado. A configuração fica salva no seu usuário e volta quando você abre a tela de novo, em qualquer computador.</p>
            </div>
          </section>

          <!-- ── Passo a passo ───────────────────────────────────── -->
          <section class="pd-secao" id="passos">
            <h3>Passo a passo</h3>

            <h4 id="passo-produto"><span class="n">1</span>Monte o produto</h4>
            <p>No cartão <b>1 Produto</b>, escolha <b>Sacaria</b> ou <b>Big Bag</b> e informe a quantidade do pedido. Os campos mudam conforme o tipo.</p>
            <div class="pd-caixa"><p><b>Nome do produto:</b> o jeito mais rápido é escrever o produto em <b>Nome do produto</b>, por exemplo "Big bag CDB6 90x90x150 laminado 190g bege, 4 alças azuis de 1 m 1,5 t, liner 80 micras, impressão 1 cor azul". A tela entende o tipo, as medidas (em cm ou m), a gramatura, o tecido e a cor, o modelo CDB1 a CDB6, travado, tampa, saia, válvulas (e HB), as alças (quantidade, cor, metros de cada uma e toneladas ou kg), o cadarço, o liner com as micras, a impressão e a quantidade ("1.000 bags", "150 mil sacos"). O que o nome não cita volta ao padrão (sem tampa, sem liner...); medidas e gramatura não citadas ficam como estão. Esse nome é o que vai no texto para o cliente.</p></div>
            <div class="pd-lado">
              <div>
                <?= $fig('03-produto-bigbag', 558, 1461, 'Big bag: tecido e gramatura do corpo, fundo e tampa, válvulas, saia, alças, cadarço, travado e liner.') ?>
              </div>
              <div>
                <?= $fig('04-produto-sacaria', 558, 791, 'Sacaria: largura, comprimento, gramatura, tecido, válvula, liner, cores de impressão e outros insumos.') ?>
                <div class="pd-caixa">
                  <p><b>Ficha técnica do cliente (big bag):</b> em "Ficha técnica do cliente", anexe o PDF ou a foto da ficha. A IA do sistema lê e preenche medidas, tecidos, válvulas, alças, cadarço e impressão em cerca de meio minuto. O que ela estimou fica marcado para você conferir.</p>
                </div>
                <div class="pd-caixa alerta">
                  <p>Exigências da ficha que mexem no custo, como aditivo UV, fator de segurança ou tinta grau alimentício, não têm custo automático: lance o valor em <b>Outros insumos</b>.</p>
                </div>
                <p><b>Mão de obra:</b> deixe em branco para usar a automática, que vem da folha. Só preencha se quiser forçar um valor.</p>
              </div>
            </div>

            <p><b>Desenho do produto:</b> ao lado do formulário, o desenho do bag ou do saco muda a cada campo. As medidas mudam a proporção do corpo; a cor do tecido e a <b>cor da alça</b> pintam o desenho; os metros de alça por bag aumentam ou diminuem os laços; tampa, saia, válvulas, cadarço, travas e liner aparecem quando escolhidos; e com impressão a logo da Dom Bag vai na frente, tingida da cor citada (ex.: "1 cor azul"). Enquanto você rola o cartão Produto, uma cópia pequena fica no canto da tela.</p>
            <?= $fig('21-desenho-produto', 1155, 933, 'Desenho do produto: big bag bege com tampa, válvula superior e inferior com cadarço, alças azuis e impressão 1 cor azul.', 'media') ?>

            <p><b>Desenho técnico:</b> no cartão do desenho, o botão <b>Técnico</b> (o que abre por padrão) mostra a vista frontal cotada em cm, como numa ficha técnica: largura e altura do corpo, Ø e altura das válvulas, altura da saia, altura livre do laço e costura das alças. Cada peça tem um número, explicado na lista abaixo do desenho (tecido e gramatura do corpo, do fundo e da tampa, válvulas, flap, alças, cadarço, passador de lacre, porta-documento, liner e impressão). O botão <b>Ilustração</b> volta para o desenho colorido. Com liner, nos dois desenhos aparece o plástico saindo pela boca, pela saia ou pelas válvulas.</p>
            <?= $fig('23-desenho-tecnico', 448, 1022, 'Desenho técnico no cartão: vista frontal cotada de um big bag carijó com tampa, válvulas 45 × 50 cm, alças azuis, liner e impressão.', 'media') ?>
            <p><b>Especificação técnica:</b> no cartão Produto, o bloco "Especificação técnica" (opcional) recebe o que a ficha do cliente pede e o custo não usa: capacidade nominal, fator de segurança, empilhamento, Ø e altura das válvulas, altura da saia, altura livre, largura e costura das alças, faces impressas, reforço das alças, passador de lacre, porta-documento, aditivo anti-UV e observações. O que fica em branco aparece estimado (em cinza no campo e com <b>*</b> laranja no desenho e na ficha). O Nome do produto também preenche esses campos: "1200kg 6:1 empilhamento 12, válvula superior 45x50, altura livre 30cm" já entra na especificação.</p>
            <p><b>Aba Ficha técnica:</b> junta tudo numa folha para imprimir ou salvar em PDF (botão no topo da aba): cabeçalho com a logo, a data e a quantidade, o nome do produto, a vista frontal e a vista superior cotadas com os balões numerados, as convenções do desenho, e as tabelas de dimensões, tecidos e gramaturas, fechamento, alças, desempenho (capacidade, fator de segurança e carga de ruptura mínima), liner e impressão, e o consumo de material por unidade (em kg, sem preço). As exigências lidas da ficha do cliente e as observações técnicas saem no fim.</p>
            <?= $fig('22-ficha-desenho', 1134, 887, 'Ficha técnica: vista frontal e vista superior cotadas com balões numerados e as convenções do desenho.') ?>
            <p><b>Volta como você deixou:</b> ao sair da Precificação e voltar, a tela abre na mesma aba, na mesma altura da página e com os mesmos blocos abertos. O orçamento vai para a sua conta na hora em que você sai da tela, mesmo que tenha acabado de mudar um campo.</p>

            <h4 id="passo-compra"><span class="n">2</span>Informe a compra e a venda</h4>
            <div class="pd-lado">
              <div>
                <?= $fig('05-compra', 558, 465, 'Compra: UF do fornecedor, alíquota e redução de base do ICMS.') ?>
                <p>Na <b>Compra</b>, a UF do fornecedor preenche o ICMS. Em SP a compra é 18% com base reduzida a 66,67%, o que dá <b>12% efetivo</b>. A pergunta "CBS/IBS na base do ICMS do fornecedor?" segue a regra do estado dele.</p>
              </div>
              <div>
                <?= $fig('06-venda', 558, 708, 'Venda: tipo (Normal ou SUFRAMA), UF de destino, ICMS, IPI, comissão e frete.') ?>
                <p>Na <b>Venda</b>, escolha <b>Normal</b>, <b>SUFRAMA 5%</b> ou <b>SUFRAMA 12%</b> (na SUFRAMA a CBS e o IBS são zero), a UF do cliente e o modo do IPI. <b>Comissão</b> e <b>frete</b> são % do valor do produto na nota, com o ICMS dentro.</p>
              </div>
            </div>

            <h4 id="passo-margem"><span class="n">3</span>Defina a margem</h4>
            <div class="pd-lado">
              <div><?= $fig('07-margem', 558, 368, 'Margem desejada e, se houver, o preço que o cliente já propôs.') ?></div>
              <div>
                <p>A <b>margem desejada</b> é o quanto sobra de lucro de cada R$ 100 que o cliente paga na nota, sem o IPI, depois de impostos, materiais, mão de obra, comissão e frete.</p>
                <p>Se o cliente já tem um preço, digite em <b>"O cliente já tem um preço?"</b> e diga se ele é o total da nota, com ICMS ou sem impostos. Aparece o cartão do <a href="#passo-proposto">preço proposto</a>.</p>
              </div>
            </div>

            <h4 id="passo-preco"><span class="n">4</span>Leia o preço e a memória da nota</h4>
            <?= $fig('02-hero', 739, 205, 'No alto da tela: preço final por unidade, valor do pedido, valor sem impostos e lucro.', 'media') ?>
            <p>O quadro no alto mostra o <b>preço final ao cliente</b> (total da nota por unidade). Logo abaixo, a <b>Memória de cálculo da nota</b> abre esse preço imposto por imposto: base, alíquota, valor e quanto cada um pesa no preço final.</p>
            <?= $fig('08-memoria-nota', 963, 955, 'Memória de cálculo da nota: valor sem impostos, ICMS por dentro, valor do produto, IPI, CBS e IBS por fora e o total.') ?>
            <p>A linha de <b>Prova</b> no rodapé confere a conta: total menos os impostos tem de dar o valor sem impostos, com diferença zero.</p>
            <?= $fig('09-resultado', 963, 459, 'Resultado da venda por unidade: para onde vai cada real do preço final.', 'media') ?>
            <p>O <b>Resultado da venda</b> mostra para onde vai o preço: impostos, materiais (custo líquido, já sem os créditos), mão de obra, comissão e frete, e o lucro que sobra.</p>

            <h4 id="passo-ipi"><span class="n">5</span>Compare os casos de IPI</h4>
            <?= $fig('10-simulacao-ipi', 963, 469, 'Simulação de IPI: o mesmo valor sem impostos em três cenários.', 'media') ?>
            <p>Em 2027 o IPI é zero, salvo produto com produção incentivada na Zona Franca de Manaus. A simulação mostra o que acontece com o mesmo valor sem impostos <b>sem IPI</b>, com <b>IPI fora da base do ICMS</b> e com <b>IPI na base do ICMS</b>.</p>

            <h4 id="passo-custo"><span class="n">6</span>Confira os custos</h4>
            <p>O cartão <b>Compra e custo</b> lista cada material do produto com a quantidade por unidade, o preço de 2026 que veio do Yzidro, o preço de 2027 e o custo líquido.</p>
            <?= $fig('12-compra-custo', 963, 1563, 'Compra e custo: cada material com o preço do Yzidro, a origem do preço, as últimas notas e o custo líquido 2026 e 2027.') ?>
            <ul>
              <li>Abaixo de cada material aparece de onde veio o preço: <b>estoque</b> ou <b>reposição</b> (última compra), com as últimas notas de entrada e o crédito de ICMS e PIS/Cofins de cada uma.</li>
              <li>Para trocar o material, use o filtro e a lista. Se ele não estiver na lista, abra <b>"Não achou na lista?"</b> e digite o nome ou o código: a tela busca no Yzidro.</li>
              <li>Quando o fornecedor passar o preço de 2027, digite em <b>Preço 2027 do fornecedor</b> e escolha se é <b>com ICMS</b> ou <b>líquido</b>. Sem preço novo, a tela usa o pré-lançado (ver <a href="#custos">De onde vem o custo</a>).</li>
              <li><b>Reaplicar preços da base</b> volta todos os materiais para os preços do Yzidro.</li>
            </ul>

            <h4 id="passo-consumo"><span class="n">7</span>Compare com o consumo real</h4>
            <?= $fig('11-consumo-real', 963, 963, 'Consumo real: o que as últimas OPs do produto consumiram, comparado com a simulação.') ?>
            <p>Escolha o produto acabado no Yzidro e a tela lê os apontamentos das últimas ordens de produção dele: quanto de cada material com lote foi consumido por unidade. A coluna <b>Na simulação</b> compara com a composição calculada.</p>
            <div class="pd-caixa">
              <p>Consumo real acima da simulação quer dizer perda, sobra de corte ou gramatura maior. Ajuste a gramatura ou as medidas para o custo ficar conservador. Só entram os materiais que a produção baixa com lote, como tecidos e fios.</p>
            </div>

            <h4 id="passo-credito"><span class="n">8</span>Veja o crédito × débito</h4>
            <?= $fig('13-credito-debito', 963, 550, 'Créditos da compra × débitos da venda, por imposto.', 'media') ?>
            <p>Mostra o crédito de ICMS e de CBS/IBS que vem na compra dos materiais e o débito da venda. Quando o crédito passa do débito, sobra saldo credor, que só vira dinheiro se for usado contra outras vendas. Se a empresa já acumula saldo credor de ICMS, marque <b>"Tratar o ICMS que sobra como custo"</b>.</p>

            <h4 id="passo-proposto"><span class="n">9</span>Avalie o preço proposto pelo cliente</h4>
            <?= $fig('15-preco-proposto', 963, 508, 'Preço proposto: lucro e margem da proposta, preço com a margem desejada e preço mínimo.', 'media') ?>
            <p>Com o preço do cliente digitado no cartão Margem, a tela dá o veredito e compara três preços: a <b>proposta do cliente</b>, o <b>preço com a margem desejada</b> e o <b>preço mínimo</b>, que é o lucro zero. Abaixo do mínimo, o pedido dá prejuízo.</p>

            <h4 id="passo-texto"><span class="n">10</span>Copie o texto para o cliente</h4>
            <?= $fig('14-texto-cliente', 963, 1170, 'Texto para o cliente: produto, preço final em destaque, memória dos tributos e créditos do comprador.', 'media') ?>
            <p>O texto sai pronto, com o preço por unidade em destaque, a base, a alíquota e o valor de cada imposto e os créditos que o comprador aproveita. Mostra só as medidas, sem gramatura. Clique em <b>Copiar texto</b> e cole no e-mail ou no WhatsApp.</p>
            <div class="pd-caixa alerta">
              <p>O crédito de ICMS do comprador depende do regime dele: empresa do <b>Simples Nacional</b> não aproveita o crédito integral.</p>
            </div>
          </section>

          <!-- ── Cálculo ─────────────────────────────────────────── -->
          <section class="pd-secao" id="calculo">
            <h3>Como o preço é calculado</h3>
            <p>O preço sai em três passos, sem conta circular: primeiro o <b>valor sem impostos (L)</b>, depois o <b>ICMS por dentro</b> e por fim a <b>CBS/IBS por fora</b>.</p>

            <h4>Passo 1 · Valor sem impostos</h4>
            <p>Parte do custo do produto e da margem. Comissão e frete entram sobre o preço com ICMS.</p>
            <div class="pd-formula">L = custo ÷ [ 1 − custo-fixo × fator da nota − margem × (fator da nota + c) ]</div>

            <h4>Passo 2 · ICMS por dentro</h4>
            <p>Com <b>i</b> = ICMS, <b>c</b> = CBS + IBS (10,50%), <b>p</b> = IPI, <b>a</b> = 1 quando a CBS/IBS entra na base do ICMS e <b>b</b> = 1 quando o IPI entra:</p>
            <div class="pd-formula">ICMS = i × L × (1 + a·c + b·p) ÷ [ 1 − i × (1 + b·p) ]</div>

            <h4>Passo 3 · Montagem da nota</h4>
            <ul>
              <li><b>Valor do produto na nota</b> = L + ICMS. O IPI, quando houver, é esse valor × p.</li>
              <li><b>CBS/IBS</b> = L × 10,50%. A base não tem o ICMS.</li>
              <li><b>Base do ICMS</b> = valor do produto + a × CBS/IBS + b × IPI.</li>
              <li><b>Total da nota</b> = valor do produto + IPI + CBS/IBS.</li>
            </ul>

            <h4>Exemplo: o big bag das imagens</h4>
            <p>Venda de SP para SP com ICMS de 12%, sem IPI, CBS/IBS na base do ICMS e margem de 12%.</p>
            <div class="table-wrap"><table>
              <tr><th>Item</th><th class="n">Conta</th><th class="n">R$ por bag</th></tr>
              <tr><td>Valor sem impostos (L)</td><td class="n">custo + mão de obra + comissão + frete + lucro</td><td class="n">43,1283</td></tr>
              <tr><td>ICMS</td><td class="n">0,12 × 43,1283 × 1,105 ÷ 0,88</td><td class="n">6,4987</td></tr>
              <tr><td>Valor do produto na nota</td><td class="n">43,1283 + 6,4987</td><td class="n">49,6270</td></tr>
              <tr><td>CBS (10,40%)</td><td class="n">43,1283 × 10,40%</td><td class="n">4,4853</td></tr>
              <tr><td>IBS (0,05% + 0,05%)</td><td class="n">43,1283 × 0,10%</td><td class="n">0,0431</td></tr>
              <tr><td>Base do ICMS (confere)</td><td class="n">49,6270 + 4,5285 = 54,1555 → × 12% = 6,4987</td><td class="n">54,1555</td></tr>
              <tr class="tot"><td>Total da nota</td><td class="n">49,6270 + 4,5285</td><td class="n">54,1555</td></tr>
            </table></div>
            <div class="pd-barra" role="img" aria-label="Composição do preço final: 79,6% sem impostos, 12,0% ICMS, 8,4% CBS e IBS">
              <div class="l" style="width:79.6%">Sem impostos 79,6%</div>
              <div class="i" style="width:12%">ICMS 12%</div>
              <div class="c" style="width:8.4%">8,4%</div>
            </div>
            <div class="pd-legenda"><span style="--c:#324A78">Sem impostos</span><span style="--c:#0CB7F2">ICMS (por dentro)</span><span style="--c:#22FFE4">CBS + IBS (por fora)</span></div>
            <p>Do preço final, o lucro de R$ 6,4987 é 12,00%, a margem pedida.</p>
          </section>

          <!-- ── Impostos ────────────────────────────────────────── -->
          <section class="pd-secao" id="impostos">
            <h3>Regras dos impostos</h3>
            <p>Em 2027 a <b>CBS</b> (federal) e o <b>IBS</b> (estadual e municipal) substituem o PIS e a Cofins. Eles são cobrados por fora do preço e dão crédito integral ao comprador. O <b>ICMS</b> continua por dentro e é o único imposto que fica no preço.</p>
            <div class="table-wrap"><table>
              <tr><th>Tema</th><th>Regra adotada</th><th>Base</th></tr>
              <tr><td><b>Alíquotas</b></td><td>CBS 10,40% + IBS 0,05% estadual + 0,05% municipal = 10,50%</td><td>LC 214/2025; Res. Senado 61/2026</td></tr>
              <tr><td><b>CBS/IBS na base do ICMS</b></td><td>Sim, a partir de 2027 (conservador; SP e PR já se manifestaram)</td><td>Sefaz-SP RC 32.931/2025, 33.083/2026, 40.123/2026; Sefa-PR Consulta 48/2026</td></tr>
              <tr><td><b>PIS/Cofins em 2026</b></td><td>Sem o ICMS na base, na compra e na venda</td><td>Tese do século</td></tr>
              <tr><td><b>IPI</b></td><td>Zero em 2027, salvo produção incentivada na Zona Franca de Manaus</td><td>EC 132, ADCT art. 126</td></tr>
              <tr><td><b>Venda SUFRAMA / ZFM</b></td><td>ICMS de 5% ou 12%; CBS e IBS zero</td><td>LC 214/2025, arts. 444 e 461</td></tr>
              <tr><td><b>ICMS de compra em SP</b></td><td>18% com base reduzida a 66,67% = 12% efetivo (CST 020)</td><td>RICMS-SP, Anexo II, art. 52</td></tr>
              <tr><td><b>Comissão e frete</b></td><td>Sobre o preço de 2027 com ICMS dentro</td><td>Decisão da empresa</td></tr>
            </table></div>
            <p>As alíquotas e a regra de cada estado ficam na aba <a href="#aba-parametros">Parâmetros</a>.</p>
          </section>

          <!-- ── Custos ──────────────────────────────────────────── -->
          <section class="pd-secao" id="custos">
            <h3>De onde vem o custo</h3>

            <h4>Preço dos materiais</h4>
            <p>O preço de 2026 de cada material é o <b>maior</b> entre o custo do estoque no Yzidro (empresa 1, DON CASCO) e o preço da última compra. Com o estoque zerado, vale a última compra.</p>
            <ul>
              <li><b>Custo 2026</b> = preço × 0,7986 em compra a 12%: tira o ICMS e o PIS/Cofins de 9,25%, sem o ICMS na base.</li>
              <li><b>Preço 2027 do fornecedor</b>: pode ser digitado "com ICMS" (CBS por fora) ou "líquido" (sem impostos). A tela converte um no outro pela UF.</li>
              <li><b>Sem preço novo</b>, o 2027 é pré-lançado pelo maior entre manter o custo de 2026 e o fornecedor manter a receita líquida dele. Exemplo: R$ 15,00 vira R$ 13,78.</li>
            </ul>

            <h4>Composição da sacaria</h4>
            <ul>
              <li><b>Tecido tubular:</b> largura × corte × gramatura × 2, com corte = comprimento + 4 cm de dobra.</li>
              <li><b>Valvulada:</b> válvula de 13 a 17 cm somada ao corte (55x70 com válvula 16 → corte 86).</li>
              <li><b>Liner</b> com preço e micra escolhidos; <b>impressão</b> pelo número de cores.</li>
            </ul>

            <h4>Composição do big bag</h4>
            <p>Corpo, fundo e tampa são itens separados e podem ter tecido e gramatura diferentes. L = largura, C = comprimento e A = altura, em metros.</p>
            <div class="table-wrap"><table>
              <tr><th>Parte</th><th>Cálculo</th></tr>
              <tr><td>Corpo tubular (bag normal)</td><td>L × (A + 0,1) × 4 × gramatura</td></tr>
              <tr><td>Corpo plano (travado ou L ≠ C)</td><td>[2 × (L + 0,1) × (A + 0,1) + 2 × (C + 0,1) × (A + 0,1)] × gramatura</td></tr>
              <tr><td>Fundo e tampa</td><td>(L + 0,1) × (C + 0,1) × gramatura do fundo ou da tampa</td></tr>
              <tr><td>Trava</td><td>0,6 × (A + 0,1) × 0,17 × 4 × 1,2 kg</td></tr>
              <tr><td>Válvula superior</td><td>0,05 kg (HB 0,09 kg)</td></tr>
              <tr><td>Válvula inferior + flap</td><td>0,08 kg (HB 0,125 kg)</td></tr>
              <tr><td>Saia</td><td>(4L + 0,05) × 0,068 kg (HB 0,12)</td></tr>
              <tr><td>Alça e cadarço</td><td>Em metros, pelo preço do metro</td></tr>
            </table></div>
            <p>Modelos: CDB1 aberto, CDB2 com saia, CDB3 com válvula inferior, CDB4 saia + válvula inferior, CDB5 tampa + válvula superior, CDB6 tampa + as duas válvulas; travados 1 a 6.</p>

            <h4>Mão de obra</h4>
            <p>Vem da folha de novembro/2026: R$ 403.712 por mês com encargos, 108 pessoas. Os encargos são 32,82% sobre o salário, sem INSS patronal (Simples). Corte e prensa/abastecimento são rateados 50% bag e 50% sacaria, e os indiretos somam 49,42% à mão de obra direta. Volume médio de set. a nov./2026: 19.011 bags e 1.144.086 sacos por mês.</p>
            <div class="table-wrap"><table>
              <tr><th>Produto</th><th>Regra jan.–mar./2027</th><th class="n">R$ por unidade</th></tr>
              <tr><td>Big bag travado</td><td>Meta máxima (a folha real dá R$ 20,70)</td><td class="n">14,00</td></tr>
              <tr><td>Big bag CDB1 / CDB6 / CDB6 com liner</td><td>Reduzidos na mesma proporção do travado (−32,4%)</td><td class="n">9,14 / 11,88 / 13,86</td></tr>
              <tr><td>Sacaria sem impressão</td><td>Mínimo</td><td class="n">0,05</td></tr>
              <tr><td>Sacaria impressa</td><td>Normal</td><td class="n">0,0655</td></tr>
              <tr><td>Sacaria impressa, pedido de 10 mil / 5 mil</td><td>Setup de 3 h da impressão dividido pelo pedido</td><td class="n">0,1040 / 0,1425</td></tr>
              <tr><td>Valvulada (máquina automática)</td><td>Igual à impressão</td><td class="n">0,0655</td></tr>
              <tr><td>Valvulada com liner</td><td>Válvula manual + liner</td><td class="n">0,3025</td></tr>
              <tr><td>Sacaria 2.0 Mercado Livre (cód. 2894)</td><td>Valor fixo</td><td class="n">1,00</td></tr>
            </table></div>
          </section>

          <!-- ── Abas ────────────────────────────────────────────── -->
          <section class="pd-secao" id="abas">
            <h3>As outras abas</h3>

            <h4 id="aba-compra">Compra 2026 × 2027</h4>
            <?= $fig('16-aba-compra-2026-2027', 1400, 759, 'Compra 2026 × 2027: preço máximo para manter o custo e o preço em que o fornecedor só repassa a reforma.') ?>
            <p>Para negociar com o fornecedor. Para cada item, mostra o <b>preço 2027 máximo</b> que deixa o seu custo igual ao de 2026 e o preço em que o fornecedor <b>só repassa a reforma</b>, mantendo a receita líquida dele: é por onde a negociação começa. <b>Usar na calculadora</b> leva o preço para o orçamento.</p>

            <h4 id="aba-mo">Mão de obra</h4>
            <?= $fig('17-aba-mao-de-obra', 1400, 920, 'Mão de obra: custo da folha por setor, volumes e o custo por big bag e por saco.') ?>
            <p>A folha por setor, com pessoas, custo mensal e rateio entre bag e sacaria, os volumes do mês e o resultado por modelo de big bag e por tipo de saco, com o custo real da folha ao lado da meta usada no preço.</p>

            <h4 id="aba-estoque">Estoque</h4>
            <?= $fig('18-aba-estoque', 1400, 890, 'Estoque: a base de materiais lida do Yzidro, com saldo, custo do estoque, última compra e crédito da nota.') ?>
            <p>A base de materiais de onde a calculadora tira os preços: saldo, custo do estoque, última compra, preço usado e o crédito da última nota. <b>Atualizar agora pelo Yzidro</b> refaz a base na hora, para quando acabou de entrar uma nota.</p>

            <h4 id="aba-parametros">Parâmetros</h4>
            <?= $fig('19-aba-parametros', 1400, 890, 'Parâmetros: alíquotas de 2027, regras de compra, preços de 2026 e o ICMS e a regra da CBS na base por UF.') ?>
            <p>Alíquotas da CBS e do IBS, regras de compra (crédito, pré-lançamento, PIS/Cofins de 2026, ICMS que sobra virar custo), preços de compra e a tabela por UF com o ICMS da venda e da compra, a redução de base e se o estado põe a CBS/IBS na base do ICMS.</p>

            <h4 id="aba-metodologia">Metodologia e validação</h4>
            <?= $fig('20-aba-metodologia', 1400, 890, 'Metodologia e validação: decisões em vigor, fórmulas, base legal e a conferência da planilha.') ?>
            <p>As decisões em vigor, as fórmulas com a conferência de um exemplo, a base legal e o que foi encontrado e corrigido na planilha "Calculo Preco Sacaria e Bag 2027 CBS IBS".</p>
          </section>

          <!-- ── Dados ───────────────────────────────────────────── -->
          <section class="pd-secao" id="dados">
            <h3>Por dentro do sistema</h3>
            <p>A calculadora roda no navegador. Os dados passam por uma conexão do próprio sistema, que só aceita administradores e só lê o Yzidro: nada é gravado no ERP.</p>
            <div class="pd-arq">
              <div class="col">
                <div class="pd-no"><b>Yzidro (somente leitura)</b>Estoque e custo dos materiais da DON CASCO, notas de entrada com o ICMS e o PIS/Cofins, cadastro de produtos e apontamentos das OPs.</div>
              </div>
              <div class="pd-seta" aria-hidden="true">→</div>
              <div class="col">
                <div class="pd-no forte"><b>Sistema Dom Bag</b>Monta a base de materiais (saldo e compras dos últimos 2 meses) e guarda por 30 minutos. Busca item, produto e consumo sob demanda.</div>
              </div>
              <div class="pd-seta" aria-hidden="true">⇄</div>
              <div class="col">
                <div class="pd-no"><b>Calculadora</b>Composição, impostos, margem e texto para o cliente, recalculados a cada campo.</div>
                <div class="pd-no"><b>Orçamento salvo</b>A configuração de cada administrador, no banco do sistema.</div>
                <div class="pd-no"><b>IA do sistema</b>Lê a ficha técnica em PDF ou foto. É a mesma IA do Assistente.</div>
              </div>
            </div>
            <div class="table-wrap"><table>
              <tr><th>Dado</th><th>Origem</th><th>Atualização</th></tr>
              <tr><td><b>Base de materiais</b></td><td>Estoque com saldo e compras dos últimos 2 meses (até 4 por item)</td><td>A cada 30 minutos, ou na hora pelo botão da aba Estoque</td></tr>
              <tr><td><b>Item fora da base</b></td><td>Compras dos últimos 6 meses do código digitado</td><td>Na hora</td></tr>
              <tr><td><b>Crédito das notas</b></td><td>ICMS e PIS/Cofins da última nota de cada material</td><td>Junto com a base</td></tr>
              <tr><td><b>Consumo real</b></td><td>As 3 últimas OPs do produto com produção nos últimos 6 meses</td><td>Ao escolher o produto</td></tr>
              <tr><td><b>Mão de obra</b></td><td>Folha de novembro/2026, nos parâmetros da tela</td><td>Manual</td></tr>
            </table></div>
          </section>

          <!-- ── Cuidados ────────────────────────────────────────── -->
          <section class="pd-secao" id="cuidados">
            <h3>Cuidados</h3>
            <div class="pd-caixa alerta">
              <ul>
                <li>Os preços de 2027 pré-lançados são estimativas. Troque pelos preços novos dos fornecedores assim que chegarem.</li>
                <li>A CBS/IBS na base do ICMS está como "Sim" em todos os estados por conservadorismo. Deve ser revista nos estados que ainda não se manifestaram.</li>
                <li>A mão de obra de R$ 14,00 no travado é a meta de jan.–mar./2027. A folha real hoje dá R$ 20,70.</li>
                <li>Exigências que mexem no custo (aditivo UV, fator de segurança, tinta grau alimentício) entram à mão em Outros insumos.</li>
                <li>Empresa do Simples Nacional não aproveita o crédito integral de ICMS.</li>
              </ul>
            </div>
            <h4>Pendências do projeto</h4>
            <ul>
              <li>Levar a mão de obra automática para a planilha revisada.</li>
              <li>Corrigir na planilha a comissão e o frete das abas 2026, ainda calculados sobre um preço aproximado.</li>
              <li>Decidir se a margem de 5 g na gramatura do big bag, usada na composição do Yzidro, entra também no preço.</li>
            </ul>
          </section>

          <!-- ── Dúvidas ─────────────────────────────────────────── -->
          <section class="pd-secao" id="duvidas">
            <h3>Dúvidas comuns</h3>
            <details class="pd-duvida"><summary>O preço de um material está diferente do que eu esperava</summary>
              <p>Veja embaixo do material, no cartão Compra e custo, se o preço veio do estoque ou da reposição (última compra) e quais notas entraram. A tela usa o maior dos dois. Se acabou de entrar uma nota, clique em Atualizar agora pelo Yzidro na aba Estoque e depois em Reaplicar preços da base.</p></details>
            <details class="pd-duvida"><summary>Por que a margem não bate com a planilha antiga?</summary>
              <p>A margem aqui é % do preço final ao cliente sem IPI, com a CBS/IBS por fora. Comissão e frete são calculados sobre o preço com ICMS dentro. A planilha das abas 2026 ainda calcula comissão e frete sobre um preço aproximado.</p></details>
            <details class="pd-duvida"><summary>O cliente é da Zona Franca de Manaus</summary>
              <p>Escolha SUFRAMA 5% ou SUFRAMA 12% no tipo de venda. A CBS e o IBS ficam zero. Vale só para produto com isenção e cliente habilitado.</p></details>
            <details class="pd-duvida"><summary>Apareceu "CRÉDITO MAIOR QUE O DÉBITO"</summary>
              <p>O crédito da compra passou do imposto da venda. O saldo só vira dinheiro se for usado contra outras vendas. Se a empresa já acumula saldo credor de ICMS, marque "Tratar o ICMS que sobra como custo" para o preço ficar conservador.</p></details>
            <details class="pd-duvida"><summary>A leitura da ficha técnica não preencheu tudo</summary>
              <p>Confira os campos marcados como estimados e complete à mão. A leitura usa a IA configurada em Parâmetros do Assistente; se a IA estiver sem chave, só o PDF com texto é lido.</p></details>
            <details class="pd-duvida"><summary>Outra pessoa vê o meu orçamento?</summary>
              <p>Não. Cada administrador tem o próprio orçamento salvo, que volta quando ele abre a tela.</p></details>
          </section>
        </main>
      </div>
    </div>
  </div>
</div>
</body>
</html>
