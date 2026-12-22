<?php
// ── 2026-12-18 · Precificação 2027: último orçamento de cada usuário ─────────
// A calculadora guarda o orçamento (produto, compra, venda, margem) e os
// parâmetros editados, para voltar igual ao reabrir em qualquer computador.

adicionartabela('PRECIFICACAO_ESTADO', "
    USU_CODIGO      INT NOT NULL,
    PZE_ORCAMENTO   MEDIUMTEXT NULL,
    PZE_PARAMETROS  MEDIUMTEXT NULL,
    PZE_EM          BIGINT NOT NULL DEFAULT 0,
    PRIMARY KEY (USU_CODIGO)
");
