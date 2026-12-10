<?php
// ══════════════════════════════════════════════════════════════
//  DOMBAG — Logo da marca para PDFs e impressões
//  Arquivos oficiais em public/img/marca (Guia de Identidade Visual):
//    logo-iso.png / logo-iso-branco.png  → V3, horizontal + ISO 9001:2015 (documentos)
//    logo-horizontal.png / -branco.png   → V1, horizontal (uso principal)
//  O Dompdf não lê arquivos fora da pasta dele (chroot), então o logo vai
//  embutido como data URI. Nos PDFs use os *-pdf.jpg (logo já sobre o fundo
//  do cabeçalho): PNG com transparência exige a extensão GD, que pode faltar.
//  Nas impressões pelo navegador basta o caminho do PNG.
// ══════════════════════════════════════════════════════════════

function dombagLogoDataUri(string $arquivo = 'logo-iso.png'): string
{
    static $cache = [];
    if (!isset($cache[$arquivo])) {
        $caminho = dirname(__DIR__) . '/public/img/marca/' . basename($arquivo);
        $cache[$arquivo] = is_file($caminho)
            ? 'data:image/' . (preg_match('/\.jpe?g$/i', $caminho) ? 'jpeg' : 'png') . ';base64,'
              . base64_encode((string) file_get_contents($caminho))
            : '';
    }
    return $cache[$arquivo];
}

// ── Fonte da marca (Encode Sans) nos PDFs do Dompdf ──────────────────────────
// O Dompdf só lê arquivos dentro do chroot e grava a fonte convertida na
// fontDir; para não escrever dentro de vendor/, usa uma pasta temporária
// (recriada sozinha se o servidor limpar o /tmp).
function dombagPdfOpcoes(\Dompdf\Options $o): \Dompdf\Options
{
    $raiz = dirname(__DIR__);
    $tmp  = rtrim(str_replace(chr(92), '/', sys_get_temp_dir()), '/') . '/dombag-fontes-pdf';
    if (!is_dir($tmp)) @mkdir($tmp, 0775, true);
    $chroot = (array) $o->getChroot();
    $chroot[] = $raiz . '/public/fonts';
    $o->setChroot(array_values(array_unique($chroot)));
    if (is_dir($tmp) && is_writable($tmp)) {
        $o->setFontDir($tmp);
        $o->setFontCache($tmp);
    }
    return $o;
}

// @font-face com caminho local, para pôr no <style> do HTML do PDF.
// O Dompdf só tem normal e negrito: títulos usam a família SemiExpanded.
function dombagPdfFontesCss(): string
{
    $f = str_replace(chr(92), '/', dirname(__DIR__) . '/public/fonts');
    return '@font-face{font-family:"Encode Sans";src:url("' . $f . '/EncodeSans-Regular.ttf") format("truetype");font-weight:normal;font-style:normal;}'
         . '@font-face{font-family:"Encode Sans";src:url("' . $f . '/EncodeSans-Bold.ttf") format("truetype");font-weight:bold;font-style:normal;}'
         . '@font-face{font-family:"Encode Sans SemiExpanded";src:url("' . $f . '/EncodeSansSemiExpanded-Bold.ttf") format("truetype");font-weight:bold;font-style:normal;}'
         . '@font-face{font-family:"Encode Sans SemiExpanded";src:url("' . $f . '/EncodeSansSemiExpanded-Bold.ttf") format("truetype");font-weight:normal;font-style:normal;}';
}
