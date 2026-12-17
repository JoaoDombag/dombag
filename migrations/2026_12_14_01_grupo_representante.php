<?php
// ── 2026-12-14 · Grupo Representante e vínculo do usuário com o Yzidro ──────
// GRU_CHAVE marca os grupos que o próprio sistema mantém (hoje só
// 'representante'); esses não podem ser excluídos em Grupos de Usuários.
// USU_RE_CODIGO guarda o RE_CODIGO do representante no Yzidro, obrigatório
// para quem está no grupo Representante (Cadastro de Usuários).
// Se já houver um grupo chamado "Representante(s)", ele é adotado em vez de
// criar outro igual.

adicionarcampotb('GRUPO_USUARIO', 'GRU_CHAVE', 'VARCHAR(30) NULL DEFAULT NULL');
executarsql('ALTER TABLE GRUPO_USUARIO ADD UNIQUE KEY UK_GRU_CHAVE (GRU_CHAVE)');
adicionarcampotb('USUARIOS', 'USU_RE_CODIGO', 'INT NULL DEFAULT NULL');

$__pdo = _migCtx('pdo');
$__tem = (int) $__pdo->query("SELECT COUNT(*) FROM GRUPO_USUARIO WHERE GRU_CHAVE = 'representante'")->fetchColumn();
if (!$__tem) {
    $__existente = $__pdo->query("SELECT GRU_CODIGO FROM GRUPO_USUARIO
                                   WHERE UPPER(TRIM(GRU_NOME)) IN ('REPRESENTANTE', 'REPRESENTANTES')
                                   ORDER BY GRU_CODIGO LIMIT 1")->fetchColumn();
    if ($__existente) {
        executarsql("UPDATE GRUPO_USUARIO SET GRU_CHAVE = 'representante' WHERE GRU_CODIGO = " . (int) $__existente);
    } else {
        executarsql("INSERT INTO GRUPO_USUARIO (GRU_NOME, GRU_DESCRICAO, GRU_CHAVE)
                     VALUES ('Representante', 'Representante', 'representante')");
    }
}
unset($__pdo, $__tem, $__existente);
