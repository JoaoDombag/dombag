<?php
// ── 2026-12-17 · Compras: orçamento por item e link ──────────────────────────
// O orçamento pode trazer o preço de cada item da requisição (o valor dos
// itens passa a ser a soma) e um link (proposta, página do produto, loja).

adicionarcampotb('COMPRA_ORCAMENTO', 'ORC_LINK', "VARCHAR(500) NOT NULL DEFAULT ''");
adicionarcampotb('COMPRA_ORCAMENTO', 'ORC_POR_ITEM', TP_TINYINT);

adicionartabela('COMPRA_ORCAMENTO_ITEM', "
    OIT_CODIGO      INT NOT NULL AUTO_INCREMENT,
    ORC_CODIGO      INT NOT NULL,
    RQI_CODIGO      INT NOT NULL,
    OIT_PRECO_UNIT  DECIMAL(15,4) NOT NULL DEFAULT 0.0000,
    OIT_TOTAL       DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    PRIMARY KEY (OIT_CODIGO),
    UNIQUE KEY UK_OIT_ORC_RQI (ORC_CODIGO, RQI_CODIGO)
");
