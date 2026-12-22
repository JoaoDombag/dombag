<?php
// ── 2026-12-22 · Precificação 2026: último orçamento de cada usuário ─────────
// A Precificação 2026 é a mesma calculadora da 2027 com a conta da planilha de
// 2026; o orçamento salvo fica separado para uma tela não apagar o da outra.

adicionartabela('PRECIFICACAO_ESTADO_2026', "
    USU_CODIGO      INT NOT NULL,
    PZE_ORCAMENTO   MEDIUMTEXT NULL,
    PZE_PARAMETROS  MEDIUMTEXT NULL,
    PZE_EM          BIGINT NOT NULL DEFAULT 0,
    PRIMARY KEY (USU_CODIGO)
");
