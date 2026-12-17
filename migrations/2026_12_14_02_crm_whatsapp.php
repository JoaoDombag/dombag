<?php
// ── 2026-12-14 · CRM de Vendas com o WhatsApp dos vendedores ─────────────────
// Menu Vendas → CRM. O vendedor conecta o próprio WhatsApp Business pelo QR Code
// do login oficial da Meta (beta, coexistência): continua usando o app no
// celular e o sistema recebe uma cópia. Regras em shared/crm_whatsapp.php;
// eventos da Meta em shared/crm_webhook.php; funil em shared/crm_dados.php.

// Uma conexão por usuário (vendedor ou o número de teste da TI).
adicionartabela('CRM_WA_CONEXAO', "
    `WCX_CODIGO`            INT          NOT NULL AUTO_INCREMENT,
    `USU_CODIGO`            INT          NOT NULL,
    `WCX_TESTE`             TINYINT(1)   NOT NULL DEFAULT 0,
    `WCX_BUSINESS_ID`       VARCHAR(30)  NULL,
    `WCX_WABA_ID`           VARCHAR(30)  NULL,
    `WCX_PHONE_ID`          VARCHAR(30)  NULL,
    `WCX_NUMERO`            VARCHAR(30)  NOT NULL DEFAULT '',
    `WCX_NOME`              VARCHAR(150) NOT NULL DEFAULT '',
    `WCX_TOKEN`             TEXT         NULL,
    `WCX_STATUS`            VARCHAR(15)  NOT NULL DEFAULT 'nao_conectado',
    `WCX_ERRO`              VARCHAR(255) NOT NULL DEFAULT '',
    `WCX_INSCRITO`          TINYINT(1)   NOT NULL DEFAULT 0,
    `WCX_CONECTADO_EM`      DATETIME     NULL,
    `WCX_CONECTADO_POR`     INT          NULL,
    `WCX_DESCONECTADO_EM`   DATETIME     NULL,
    `WCX_DESCONEXAO_MOTIVO` VARCHAR(120) NOT NULL DEFAULT '',
    `WCX_SYNC_CONTATOS`     VARCHAR(15)  NOT NULL DEFAULT '',
    `WCX_SYNC_CONTATOS_EM`  DATETIME     NULL,
    `WCX_SYNC_CONTATOS_REQ` VARCHAR(80)  NOT NULL DEFAULT '',
    `WCX_SYNC_HIST`         VARCHAR(15)  NOT NULL DEFAULT '',
    `WCX_SYNC_HIST_EM`      DATETIME     NULL,
    `WCX_SYNC_HIST_REQ`     VARCHAR(80)  NOT NULL DEFAULT '',
    `WCX_SYNC_ERRO`         VARCHAR(255) NOT NULL DEFAULT '',
    `WCX_HIST_FASE`         TINYINT      NULL,
    `WCX_HIST_PROGRESSO`    TINYINT      NULL,
    `WCX_ULT_ECO`           DATETIME     NULL,
    `WCX_ULT_EVENTO`        DATETIME     NULL,
    PRIMARY KEY (`WCX_CODIGO`),
    UNIQUE KEY `UK_WCX_USU` (`USU_CODIGO`),
    KEY `IX_WCX_PHONE` (`WCX_PHONE_ID`),
    KEY `IX_WCX_WABA` (`WCX_WABA_ID`)
");

// Contatos de cada conexão. A Meta às vezes manda só o user_id (sem telefone).
adicionartabela('CRM_WA_CONTATO', "
    `WCT_CODIGO`        BIGINT       NOT NULL AUTO_INCREMENT,
    `WCX_CODIGO`        INT          NOT NULL,
    `WCT_WA_ID`         VARCHAR(30)  NULL,
    `WCT_USER_ID`       VARCHAR(100) NULL,
    `WCT_NOME`          VARCHAR(150) NOT NULL DEFAULT '',
    `WCT_PERFIL`        VARCHAR(150) NOT NULL DEFAULT '',
    `WCT_AGENDA`        TINYINT(1)   NOT NULL DEFAULT 0,
    `WCT_REMOVIDO`      TINYINT(1)   NOT NULL DEFAULT 0,
    `WCT_ULT_MSG`       DATETIME     NULL,
    `WCT_ULT_ENTRADA`   DATETIME     NULL,
    `WCT_ULT_SAIDA`     DATETIME     NULL,
    `WCT_ATUALIZADO_EM` DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `WCT_CLI_CODIGO`    INT          NULL,
    `WCT_CLI_NOME`      VARCHAR(150) NOT NULL DEFAULT '',
    PRIMARY KEY (`WCT_CODIGO`),
    KEY `IX_WCT_WA` (`WCX_CODIGO`, `WCT_WA_ID`),
    KEY `IX_WCT_USER` (`WCX_CODIGO`, `WCT_USER_ID`),
    KEY `IX_WCT_ULT` (`WCX_CODIGO`, `WCT_ULT_MSG`),
    KEY `IX_WCT_CLI` (`WCT_CLI_CODIGO`)
");

// Mensagens (recebidas, enviadas pelo app e histórico). O id da Meta não repete.
adicionartabela('CRM_WA_MENSAGEM', "
    `WMS_CODIGO`      BIGINT       NOT NULL AUTO_INCREMENT,
    `WCX_CODIGO`      INT          NOT NULL,
    `WCT_CODIGO`      BIGINT       NULL,
    `WMS_WAMID`       VARCHAR(190) NOT NULL,
    `WMS_DIRECAO`     VARCHAR(7)   NOT NULL,
    `WMS_TIPO`        VARCHAR(30)  NOT NULL DEFAULT '',
    `WMS_TEXTO`       TEXT         NULL,
    `WMS_MIDIA_ID`    VARCHAR(80)  NOT NULL DEFAULT '',
    `WMS_DATA`        DATETIME     NOT NULL,
    `WMS_ORIGEM`      VARCHAR(10)  NOT NULL,
    `WMS_STATUS`      VARCHAR(15)  NOT NULL DEFAULT '',
    `WMS_RECEBIDO_EM` DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`WMS_CODIGO`),
    UNIQUE KEY `UK_WMS_WAMID` (`WMS_WAMID`),
    KEY `IX_WMS_CONTATO` (`WCX_CODIGO`, `WCT_CODIGO`, `WMS_DATA`)
");

// Tudo o que a Meta manda ao webhook, bruto, antes de processar.
adicionartabela('CRM_WA_WEBHOOK_LOG', "
    `WWL_CODIGO`       BIGINT       NOT NULL AUTO_INCREMENT,
    `WWL_RECEBIDO_EM`  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `WWL_CAMPOS`       VARCHAR(120) NOT NULL DEFAULT '',
    `WWL_PAYLOAD`      MEDIUMTEXT   NOT NULL,
    `WWL_PROCESSADO`   TINYINT(1)   NOT NULL DEFAULT 0,
    `WWL_PROCESSADO_EM` DATETIME    NULL,
    `WWL_TENTATIVAS`   TINYINT      NOT NULL DEFAULT 0,
    `WWL_ERRO`         VARCHAR(500) NOT NULL DEFAULT '',
    PRIMARY KEY (`WWL_CODIGO`),
    KEY `IX_WWL_FILA` (`WWL_PROCESSADO`, `WWL_CODIGO`)
");

// Funil de oportunidades. Cliente do ERP (CLI_CODIGO) ou só o nome, para prospects.
adicionartabela('CRM_OPORTUNIDADE', "
    `OPO_CODIGO`        INT           NOT NULL AUTO_INCREMENT,
    `USU_CODIGO`        INT           NOT NULL,
    `CLI_CODIGO`        INT           NULL,
    `OPO_CLIENTE`       VARCHAR(150)  NOT NULL DEFAULT '',
    `OPO_TITULO`        VARCHAR(150)  NOT NULL DEFAULT '',
    `OPO_VALOR`         DECIMAL(14,2) NOT NULL DEFAULT 0,
    `OPO_ETAPA`         VARCHAR(15)   NOT NULL DEFAULT 'prospeccao',
    `OPO_PREVISAO`      DATE          NULL,
    `OPO_NOTAS`         TEXT          NULL,
    `OPO_MOTIVO_PERDA`  VARCHAR(200)  NOT NULL DEFAULT '',
    `OPO_CRIADO_EM`     DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `OPO_ATUALIZADO_EM` DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `OPO_FECHADO_EM`    DATETIME      NULL,
    PRIMARY KEY (`OPO_CODIGO`),
    KEY `IX_OPO_DONO` (`USU_CODIGO`, `OPO_ETAPA`),
    KEY `IX_OPO_CLI` (`CLI_CODIGO`)
");
