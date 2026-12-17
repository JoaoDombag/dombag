<?php
declare(strict_types=1);

// ══════════════════════════════════════════════════════════════
//  DOMBAG — Grupo Representante e vínculo com o Yzidro
//
//  O grupo Representante é mantido pelo sistema (GRUPO_USUARIO.GRU_CHAVE =
//  'representante', migration 2026_12_14_01). Quem está nele precisa ter
//  USUARIOS.USU_RE_CODIGO = RE_CODIGO do representante no Yzidro.
//
//  Quais pedidos um usuário não administrador vê como representante:
//    1. o representante de USU_RE_CODIGO, se preenchido;
//    2. senão, os REPRESENTANTES do ERP com USU_CODIGO = código do usuário
//       (vínculo antigo, mantido para quem ainda não foi cadastrado).
// ══════════════════════════════════════════════════════════════

const REP_GRUPO_CHAVE = 'representante';

// Código do grupo Representante, ou null se a migration ainda não rodou.
function repGrupoCodigo(PDO $pdo): ?int
{
    try {
        $st = $pdo->prepare('SELECT GRU_CODIGO FROM GRUPO_USUARIO WHERE GRU_CHAVE = ?');
        $st->execute([REP_GRUPO_CHAVE]);
        $c = $st->fetchColumn();
        return $c ? (int) $c : null;
    } catch (Throwable) {
        return null;
    }
}

// RE_CODIGO gravado no cadastro do usuário (0 = nenhum).
function repCodigoDoUsuario(int $uid): int
{
    try {
        $st = dbPDO()->prepare('SELECT USU_RE_CODIGO FROM USUARIOS WHERE USU_CODIGO = ?');
        $st->execute([$uid]);
        return (int) $st->fetchColumn();
    } catch (Throwable) {
        return 0; // coluna ainda não criada
    }
}

// Representantes do Yzidro para a lista do cadastro: os não bloqueados e,
// mesmo bloqueado, o que já está gravado ($manter), para não sumir da tela.
function repListaYzidro($pg, int $manter = 0): array
{
    $r = @pg_query_params($pg, "
        SELECT RE_CODIGO AS re_codigo, TRIM(RE_NOME) AS re_nome
          FROM REPRESENTANTES
         WHERE COALESCE(RE_BLOQUEIO, 'N') <> 'Y' OR RE_CODIGO = $1
         ORDER BY RE_NOME, RE_CODIGO", [$manter]);
    if (!$r) {
        throw new RuntimeException('Não foi possível consultar os representantes do ERP: ' . pg_last_error($pg));
    }
    $linhas = pg_fetch_all($r) ?: [];
    pg_free_result($r);
    return $linhas;
}

// Representantes que limitam o que o usuário vê: [['re_codigo' => int, 're_nome' => string], ...].
// Lança exceção se o ERP falhar (quem chama decide o que mostrar).
function repDoUsuario($pg, int $uid): array
{
    $cod = repCodigoDoUsuario($uid);
    $sql = $cod > 0
        ? 'SELECT RE_CODIGO AS re_codigo, RE_NOME AS re_nome FROM REPRESENTANTES WHERE RE_CODIGO = $1'
        : 'SELECT RE_CODIGO AS re_codigo, RE_NOME AS re_nome FROM REPRESENTANTES WHERE USU_CODIGO = $1 ORDER BY RE_NOME';
    $r = @pg_query_params($pg, $sql, [$cod > 0 ? $cod : $uid]);
    if (!$r) {
        throw new RuntimeException('Não foi possível consultar o representante do usuário: ' . pg_last_error($pg));
    }
    $linhas = pg_fetch_all($r) ?: [];
    pg_free_result($r);
    if ($cod > 0 && !$linhas) {
        // Código gravado que não existe mais no ERP: continua limitado a ele (vê nada), nunca a tudo.
        $linhas = [['re_codigo' => $cod, 're_nome' => 'Representante ' . $cod]];
    }
    if (!$linhas && repUsuarioNoGrupo($uid)) {
        // No grupo Representante sem representante escolhido: não vê pedido nenhum.
        $linhas = [['re_codigo' => 0, 're_nome' => '(sem representante no cadastro)']];
    }
    return $linhas;
}

function repUsuarioNoGrupo(int $uid): bool
{
    try {
        $st = dbPDO()->prepare('SELECT COUNT(*) FROM USUARIOS U JOIN GRUPO_USUARIO G ON G.GRU_CODIGO = U.GRU_CODIGO
                                 WHERE U.USU_CODIGO = ? AND G.GRU_CHAVE = ?');
        $st->execute([$uid, REP_GRUPO_CHAVE]);
        return (int) $st->fetchColumn() > 0;
    } catch (Throwable) {
        return false;
    }
}
