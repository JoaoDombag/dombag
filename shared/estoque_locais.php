<?php
declare(strict_types=1);

// ══════════════════════════════════════════════════════════════════════════════
//  DOMBAG — Locais de estoque da Posição de Estoque (tela, PDF e CSV)
//
//  Os locais vêm de ESTOQUE_LOCAIS da empresa 1 no Yzidro. O usuário marca quais
//  entram (?locais[]=2&locais[]=7). Sem escolha, valem Fábrica e Estoque.
//  O local AUXILIAR (1) não é estoque físico: cada produção entra nele e na
//  Fábrica, mas a saída do faturamento quase nunca é lançada nele, então ele
//  acumula o que já foi vendido (Big Bag e Sacaria somavam R$ 30 milhões em
//  dez/2026). Ele pode ser marcado, mas a tela avisa.
// ══════════════════════════════════════════════════════════════════════════════

const PE_EMPRESA        = 1;
const PE_LOCAIS_PADRAO  = [2, 7];   // Fábrica e Estoque
const PE_LOCAL_AUXILIAR = 1;

/** @return array<int,string> código => descrição, na ordem do código */
function peLocaisDisponiveis($pg): array
{
    $res = pg_query_params($pg, 'SELECT ELC_CODIGO, ELC_DESCRICAO FROM ESTOQUE_LOCAIS WHERE EMP_CODIGO = $1 ORDER BY ELC_CODIGO', [PE_EMPRESA]);
    if (!$res) throw new RuntimeException('Erro ao ler os locais de estoque: ' . pg_last_error($pg));
    $locais = [];
    while ($r = pg_fetch_assoc($res)) {
        $locais[(int) $r['elc_codigo']] = peLocalNome((string) $r['elc_descricao']);
    }
    pg_free_result($res);
    return $locais;
}

/** "FABRICA" → "Fábrica": o Yzidro grava em maiúsculas e sem acento. */
function peLocalNome(string $desc): string
{
    $fixos = ['FABRICA' => 'Fábrica', 'PROCOPIO' => 'Procópio', 'PRACAFE' => 'Pracafé'];
    $d = trim($desc);
    return $fixos[mb_strtoupper($d)] ?? mb_convert_case(mb_strtolower($d), MB_CASE_TITLE, 'UTF-8');
}

/**
 * Locais escolhidos na URL. Aceita locais[] (novo) e local=7|2 (links antigos).
 * Descarta código que não existe; sem nada válido, volta ao padrão.
 * @param array<int,string> $disponiveis  vazio = não deu para ler o Yzidro (confia na URL)
 * @return int[]
 */
function peLocaisEscolhidos(array $get, array $disponiveis): array
{
    $pedidos = [];
    if (isset($get['locais']) && is_array($get['locais'])) {
        foreach ($get['locais'] as $c) if (is_scalar($c) && ctype_digit((string) $c)) $pedidos[] = (int) $c;
    } elseif (isset($get['local']) && is_scalar($get['local']) && ctype_digit((string) $get['local'])) {
        $pedidos[] = (int) $get['local'];
    }
    if ($disponiveis) $pedidos = array_values(array_filter($pedidos, static fn ($c) => isset($disponiveis[$c])));
    $pedidos = array_values(array_unique($pedidos));
    sort($pedidos);
    return $pedidos ?: PE_LOCAIS_PADRAO;
}

/** Trecho do WHERE. Os códigos já são inteiros. */
function peLocaisSql(array $codigos): string
{
    return 'AND ELC.ELC_CODIGO IN (' . implode(', ', array_map('intval', $codigos)) . ')';
}

function peLocaisSaoPadrao(array $codigos): bool
{
    $p = PE_LOCAIS_PADRAO;
    sort($p);
    return $codigos === $p;
}

/** "Fábrica, Estoque" para o PDF e o botão do filtro. */
function peLocaisRotulo(array $codigos, array $disponiveis): string
{
    return implode(', ', array_map(static fn ($c) => $disponiveis[$c] ?? ('Local ' . $c), $codigos));
}
