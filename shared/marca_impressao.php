<?php
// ══════════════════════════════════════════════════════════════
//  DOMBAG — Identidade visual nas impressões pelo navegador
//  Incluir antes de </head> dos relatórios para impressão (rel_*_pdf.php):
//  fonte Encode Sans, cabeçalho e tabelas no Azul Escuro da marca.
//  O logo vai no cabeçalho com dombagLogoImpressao().
// ══════════════════════════════════════════════════════════════

if (!function_exists('dombagLogoImpressao')) {
    function dombagLogoImpressao(): string
    {
        return '<img class="marca-doc" src="/public/img/marca/logo-iso.png" width="166" height="32" alt="Dom Bag Embalagens Industriais">';
    }
}
?>
<style>
@font-face { font-family:'Encode Sans'; src:url('/public/fonts/EncodeSans-Regular.ttf') format('truetype'); font-weight:400; }
@font-face { font-family:'Encode Sans'; src:url('/public/fonts/EncodeSans-SemiBold.ttf') format('truetype'); font-weight:600; }
@font-face { font-family:'Encode Sans'; src:url('/public/fonts/EncodeSans-Bold.ttf') format('truetype'); font-weight:700 900; }
@font-face { font-family:'Encode Sans SemiExpanded'; src:url('/public/fonts/EncodeSansSemiExpanded-Bold.ttf') format('truetype'); font-weight:700 900; }
@font-face { font-family:'Encode Sans Condensed'; src:url('/public/fonts/EncodeSans_Condensed-Medium.ttf') format('truetype'); font-weight:400 700; }
html { -webkit-print-color-adjust:exact; print-color-adjust:exact; }
body { font-family:'Encode Sans', Arial, sans-serif !important; color:#14213d !important; }
.header { border-bottom:3px solid #324A78 !important; align-items:center !important; }
.header-title { font-family:'Encode Sans SemiExpanded', 'Encode Sans', Arial, sans-serif; color:#324A78; }
.header-sub, .header-meta { color:#55627a !important; }
.marca-doc { display:block; height:32px; width:auto; margin-bottom:8px; }
th, thead th { background:#324A78 !important; color:#fff !important; border-color:#324A78 !important;
               font-family:'Encode Sans Condensed', 'Encode Sans', Arial, sans-serif; }
tfoot td { background:#eef2f8 !important; }
</style>
