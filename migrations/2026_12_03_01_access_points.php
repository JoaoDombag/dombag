<?php
// ── 2026-12-03 · Monitor dos access points (GWN.Cloud) ──────────────────────
// Estado atual de cada AP, leituras periódicas (clientes e tráfego) e quedas.
// Alimentado por shared/gwn.php, chamado pelo cron/gwn_monitor.php e pela
// tela /rede/access-points.

adicionartabela('GWN_AP', "
    `GAP_MAC`           VARCHAR(17)  NOT NULL,
    `GAP_NOME`          VARCHAR(100) NOT NULL DEFAULT '',
    `GAP_REDE`          VARCHAR(100) NOT NULL DEFAULT '',
    `GAP_MODELO`        VARCHAR(50)  NOT NULL DEFAULT '',
    `GAP_IP`            VARCHAR(45)  NOT NULL DEFAULT '',
    `GAP_FIRMWARE`      VARCHAR(50)  NOT NULL DEFAULT '',
    `GAP_ONLINE`        TINYINT(1)   NOT NULL DEFAULT 0,
    `GAP_STATUS_DESDE`  DATETIME     NULL,
    `GAP_ULTIMO_ONLINE` DATETIME     NULL,
    `GAP_UPTIME`        BIGINT       NULL,
    `GAP_CLIENTES`      INT          NOT NULL DEFAULT 0,
    `GAP_TX`            BIGINT       NULL,
    `GAP_RX`            BIGINT       NULL,
    `GAP_USO_HOJE`      BIGINT       NULL,
    `GAP_ATUALIZADO_EM` DATETIME     NULL,
    PRIMARY KEY (`GAP_MAC`)
");

adicionartabela('GWN_AP_LEITURA', "
    `GAL_CODIGO`    INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `GAL_MAC`       VARCHAR(17)  NOT NULL,
    `GAL_DATA_HORA` DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `GAL_ONLINE`    TINYINT(1)   NOT NULL DEFAULT 0,
    `GAL_CLIENTES`  INT          NOT NULL DEFAULT 0,
    `GAL_BYTES`     BIGINT       NULL,
    PRIMARY KEY (`GAL_CODIGO`),
    KEY `IX_GAL_MAC_DATA` (`GAL_MAC`, `GAL_DATA_HORA`),
    KEY `IX_GAL_DATA` (`GAL_DATA_HORA`)
");

adicionartabela('GWN_AP_EVENTO', "
    `GAE_CODIGO`        INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `GAE_MAC`           VARCHAR(17)  NOT NULL,
    `GAE_NOME`          VARCHAR(100) NOT NULL DEFAULT '',
    `GAE_INICIO`        DATETIME     NOT NULL,
    `GAE_FIM`           DATETIME     NULL,
    `GAE_ALERTA_QUEDA`  TINYINT(1)   NOT NULL DEFAULT 0,
    `GAE_ALERTA_VOLTA`  TINYINT(1)   NOT NULL DEFAULT 0,
    `GAE_ALERTA_ERRO`   VARCHAR(255) NOT NULL DEFAULT '',
    PRIMARY KEY (`GAE_CODIGO`),
    KEY `IX_GAE_MAC_FIM` (`GAE_MAC`, `GAE_FIM`),
    KEY `IX_GAE_INICIO` (`GAE_INICIO`)
");
