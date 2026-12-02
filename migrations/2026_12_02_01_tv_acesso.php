<?php
// ── 2026-12-02 · Acesso automático da TV da fábrica ──────────────────────────
// Log de cada tentativa de auto-login (modules/login/tv_acesso.php). A TV entra
// com o usuário que já existe para isso (TV_USER_LOGIN, padrão BI); nenhum
// usuário ou grupo é criado aqui.

adicionartabela('TV_ACESSO_LOG', "
    `TAL_CODIGO`     INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `TAL_DATA_HORA`  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `TAL_IP`         VARCHAR(45)  NOT NULL DEFAULT '',
    `TAL_RESULTADO`  VARCHAR(30)  NOT NULL DEFAULT '',
    `TAL_ORIGEM`     VARCHAR(10)  NOT NULL DEFAULT '',
    `TAL_USER_AGENT` VARCHAR(255) NOT NULL DEFAULT '',
    PRIMARY KEY (`TAL_CODIGO`),
    KEY `IX_TAL_IP_DATA` (`TAL_IP`, `TAL_DATA_HORA`)
");
