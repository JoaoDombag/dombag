<?php
declare(strict_types=1);

// ══════════════════════════════════════════════════════════════════════════════
//  DOMBAG — Indicadores Comerciais: regras de negócio (funções puras)
//
//  Sem banco e sem sessão: tudo aqui é coberto por
//  tests/comercial/indicadores_test.php.
//
//  Situação do negócio (a mesma da consulta de prospecções do Yzidro):
//    sem data de encerramento ............................ aberto
//    encerrado numa etapa de perda ("NEGOCIO PERDIDO") .... perdido
//    encerrado numa etapa de ganho ("NEGOCIO GANHO") ...... ganho
//    encerrado em qualquer outra etapa .................... encerrado_sem_resultado
//  Etapa de ganho ou de perda com o negócio aberto é inconsistência: aparece
//  nas pendências e nunca é corrigida aqui.
// ══════════════════════════════════════════════════════════════════════════════

const IND_SITUACOES = ['aberto', 'ganho', 'perdido', 'encerrado_sem_resultado'];

const IND_SITUACAO_ROTULO = [
    'aberto' => 'Aberto',
    'ganho' => 'Ganho',
    'perdido' => 'Perdido',
    'encerrado_sem_resultado' => 'Encerrado sem resultado',
];

// Status de pedido no Yzidro (EST_CODIGO).
const IND_STATUS_PEDIDO = [
    2 => 'Em digitação',
    9 => 'Aprovado',
    12 => 'Aguardando aprovação',
    13 => 'Cancelado',
    14 => 'Faturado',
    29 => 'Orçamento',
    37 => 'Aguardando produção',
    38 => 'Produção em andamento',
    39 => 'Produção finalizada',
];
const IND_STATUS_FATURADO  = 14;
const IND_STATUS_ORCAMENTO = 29;

// Faixas de negócio parado (dias sem interação), da maior para a menor.
const IND_FAIXAS_PARADO = [60, 30, 15, 7];

/**
 * Tipo da etapa: 'G' (ganho), 'P' (perda) ou '' (intermediária).
 * Com a marca de perda do Yzidro (EPP_ETAPA_PERDA = 'Y') e a classificação
 * 'R' (resultado) usa os campos do cadastro; sem eles (CSV), o nome da etapa.
 */
function indTipoEtapa(string $descricao, ?string $perda = null, ?string $classificacao = null): string
{
    if ($perda !== null && $classificacao !== null) {
        if (strtoupper(trim($perda)) === 'Y') {
            return 'P';
        }
        return strtoupper(trim($classificacao)) === 'R' ? 'G' : '';
    }
    $d = mb_strtoupper($descricao);
    if (str_contains($d, 'PERDID')) {
        return 'P';
    }
    if (str_contains($d, 'GANHO')) {
        return 'G';
    }
    return '';
}

/** Situação calculada pela data de encerramento e pelo tipo da etapa. */
function indSituacao(?string $dataFim, string $tipoEtapa): string
{
    if ($dataFim === null || $dataFim === '') {
        return 'aberto';
    }
    return match ($tipoEtapa) {
        'P' => 'perdido',
        'G' => 'ganho',
        default => 'encerrado_sem_resultado',
    };
}

/** Normaliza a situação vinda de um CSV ("Ganho", "PERDIDO", "encerrado sem resultado"). Null = inválida. */
function indNormalizarSituacao(string $v): ?string
{
    $v = mb_strtolower(trim($v));
    $v = strtr($v, ['á' => 'a', 'ã' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ç' => 'c']);
    $v = preg_replace('/[\s\-]+/', '_', $v);
    return in_array($v, IND_SITUACOES, true) ? $v : null;
}

/**
 * Pendências do negócio, sem corrigir nada:
 *   ganho_aberto      etapa de ganho e situação aberta
 *   perdido_aberto    etapa de perda e situação aberta
 *   sem_resultado     encerrado fora da etapa de ganho ou de perda
 *   sem_cliente       sem cliente vinculado
 */
function indPendencias(array $n): array
{
    $p = [];
    $sit = (string) ($n['situacao'] ?? '');
    $tipo = (string) ($n['etapa_tipo'] ?? '');
    if ($sit === 'aberto' && $tipo === 'G') {
        $p[] = 'ganho_aberto';
    }
    if ($sit === 'aberto' && $tipo === 'P') {
        $p[] = 'perdido_aberto';
    }
    if ($sit === 'encerrado_sem_resultado') {
        $p[] = 'sem_resultado';
    }
    if (empty($n['cli_codigo'])) {
        $p[] = 'sem_cliente';
    }
    return $p;
}

/** Taxa de ganho = ganhos / (ganhos + perdidos). Null quando não há encerrados. */
function indTaxaGanho(int $ganhos, int $perdidos): ?float
{
    $base = $ganhos + $perdidos;
    return $base > 0 ? $ganhos / $base : null;
}

/** Dias entre duas datas Y-m-d (fim − início). Null se faltar data ou se o fim for anterior. */
function indDiasEntre(?string $inicio, ?string $fim): ?int
{
    if (!$inicio || !$fim) {
        return null;
    }
    $a = DateTimeImmutable::createFromFormat('!Y-m-d', substr($inicio, 0, 10));
    $b = DateTimeImmutable::createFromFormat('!Y-m-d', substr($fim, 0, 10));
    if (!$a || !$b || $b < $a) {
        return null;
    }
    return (int) $a->diff($b)->days;
}

/** Média; null para lista vazia. */
function indMedia(array $v): ?float
{
    return $v ? array_sum($v) / count($v) : null;
}

/** Mediana; null para lista vazia. */
function indMediana(array $v): ?float
{
    if (!$v) {
        return null;
    }
    sort($v);
    $n = count($v);
    $m = intdiv($n, 2);
    return $n % 2 ? (float) $v[$m] : ($v[$m - 1] + $v[$m]) / 2;
}

/** Faixa de parado (60, 30, 15 ou 7) para os dias sem interação; null se menos de 7. */
function indFaixaParado(?int $dias): ?int
{
    if ($dias === null) {
        return null;
    }
    foreach (IND_FAIXAS_PARADO as $f) {
        if ($dias >= $f) {
            return $f;
        }
    }
    return null;
}

/** Limites [mínimo, máximo] de dias de cada faixa: 7 → [7, 14], 60 → [60, null]. */
function indLimitesFaixa(int $faixa): array
{
    $ordem = array_reverse(IND_FAIXAS_PARADO);   // 7, 15, 30, 60
    $i = array_search($faixa, $ordem, true);
    if ($i === false) {
        throw new InvalidArgumentException('Faixa inválida');
    }
    return [$faixa, isset($ordem[$i + 1]) ? $ordem[$i + 1] - 1 : null];
}

/** Valor que entra no faturamento: devolução (operação D) sempre negativa. */
function indValorFaturado(string $operacao, float $valor): float
{
    return strtoupper($operacao) === 'D' ? -abs($valor) : $valor;
}

// ── Leitura de valores de CSV ─────────────────────────────────────────────────

/** Data em dd/mm/aaaa, dd/mm/aa, aaaa-mm-dd (com ou sem hora) → Y-m-d. '' → null. Inválida → false. */
function indParseData(string $v): string|false|null
{
    $v = trim($v);
    if ($v === '') {
        return null;
    }
    if (preg_match('#^(\d{1,2})/(\d{1,2})/(\d{2}|\d{4})(?:[ T]\d{1,2}:\d{2}(?::\d{2})?)?$#', $v, $m)) {
        $a = (int) $m[3];
        if (strlen($m[3]) === 2) {
            $a += 2000;
        }
        return checkdate((int) $m[2], (int) $m[1], $a) ? sprintf('%04d-%02d-%02d', $a, $m[2], $m[1]) : false;
    }
    if (preg_match('#^(\d{4})-(\d{2})-(\d{2})(?:[ T].*)?$#', $v, $m)) {
        return checkdate((int) $m[2], (int) $m[3], (int) $m[1]) ? "{$m[1]}-{$m[2]}-{$m[3]}" : false;
    }
    return false;
}

/** Número em 1.234,56 / 1234,56 / 1234.56 / R$ -1.234,56 → float. '' → null. Inválido → false. */
function indParseDecimal(string $v): float|false|null
{
    $v = trim(str_replace(['R$', ' ', "\u{00A0}"], '', $v));
    if ($v === '') {
        return null;
    }
    if (!preg_match('/^-?[\d.,]+$/', $v)) {
        return false;
    }
    $virg = strrpos($v, ',');
    $pto  = strrpos($v, '.');
    if ($virg !== false && ($pto === false || $virg > $pto)) {
        $v = str_replace('.', '', $v);       // 1.234,56
        $v = str_replace(',', '.', $v);
    } elseif ($virg !== false) {
        $v = str_replace(',', '', $v);       // 1,234.56
    } elseif ($pto !== false && substr_count($v, '.') > 1) {
        $v = str_replace('.', '', $v);       // 1.234.567
    }
    return is_numeric($v) ? (float) $v : false;
}

/** Inteiro; '' → null; "12.0" vale 12; texto → false. */
function indParseInt(string $v): int|false|null
{
    $v = trim($v);
    if ($v === '') {
        return null;
    }
    if (preg_match('/^-?\d+$/', $v)) {
        return (int) $v;
    }
    if (preg_match('/^-?\d+[.,]0+$/', $v)) {
        return (int) $v;
    }
    return false;
}

/** Delimitador mais provável do cabeçalho: ; , ou tab. */
function indCsvDelimitador(string $cabecalho): string
{
    $melhor = ';';
    $max = -1;
    foreach ([';', ',', "\t"] as $d) {
        $n = substr_count($cabecalho, $d);
        if ($n > $max) {
            $max = $n;
            $melhor = $d;
        }
    }
    return $melhor;
}

/** Texto em UTF-8: o Excel no Windows salva CSV em Windows-1252. Tira o BOM. */
function indParaUtf8(string $s): string
{
    if (str_starts_with($s, "\xEF\xBB\xBF")) {
        $s = substr($s, 3);
    }
    return mb_check_encoding($s, 'UTF-8') ? $s : mb_convert_encoding($s, 'UTF-8', 'Windows-1252');
}

/** Nome de coluna comparável: minúsculo, sem acento, só letras, números e _. */
function indChaveColuna(string $c): string
{
    $c = mb_strtolower(trim($c));
    $c = strtr($c, ['á' => 'a', 'à' => 'a', 'â' => 'a', 'ã' => 'a', 'é' => 'e', 'ê' => 'e', 'í' => 'i',
                    'ó' => 'o', 'ô' => 'o', 'õ' => 'o', 'ú' => 'u', 'ç' => 'c']);
    return trim((string) preg_replace('/[^a-z0-9]+/', '_', $c), '_');
}

/** Célula de CSV exportado sem virar fórmula no Excel. */
function indCelulaCsv($v): string
{
    $v = (string) ($v ?? '');
    return $v !== '' && strpbrk($v[0], "=+-@\t\r") !== false && !is_numeric($v) ? "'" . $v : $v;
}

// ── Formatação ────────────────────────────────────────────────────────────────

function indFmtMoeda(?float $v): string
{
    return $v === null ? 'não disponível' : 'R$ ' . number_format($v, 2, ',', '.');
}

function indFmtPct(?float $v): string
{
    return $v === null ? 'não disponível' : number_format($v * 100, 1, ',', '.') . '%';
}

function indFmtDias(?float $v): string
{
    if ($v === null) {
        return 'não disponível';
    }
    $r = round($v, 1);
    return number_format($r, $r == floor($r) ? 0 : 1, ',', '.') . ($r == 1.0 ? ' dia' : ' dias');
}

function indFmtData(?string $ymd): string
{
    if (!$ymd) {
        return '';
    }
    $d = DateTimeImmutable::createFromFormat('!Y-m-d', substr($ymd, 0, 10));
    return $d ? $d->format('d/m/Y') : '';
}

function indFmtDataHora(?string $v): string
{
    if (!$v) {
        return '';
    }
    $d = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $v);
    return $d ? $d->format('d/m/Y H:i') : '';
}
