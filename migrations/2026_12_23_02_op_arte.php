<?php
// ── 2026-12-23 · Impressão da OP: arte do Trello por pedido ───────────────────
// Cópia da prova anexada ao cartão do pedido no Trello (arquivo em uploads/op_arte)
// e os dados que a IA leu dela (cores, Pantones, áreas). Ver shared/op_trello.php.

adicionartabela('OP_ARTE', "
    OPA_PEDIDO      INT NOT NULL,
    OPA_CARD_ID     VARCHAR(40)  NOT NULL DEFAULT '',
    OPA_CARD_NOME   VARCHAR(255) NOT NULL DEFAULT '',
    OPA_CARD_URL    VARCHAR(255) NOT NULL DEFAULT '',
    OPA_ANEXO_ID    VARCHAR(40)  NOT NULL DEFAULT '',
    OPA_ANEXO_NOME  VARCHAR(255) NOT NULL DEFAULT '',
    OPA_ARQUIVO     VARCHAR(255) NOT NULL DEFAULT '',
    OPA_MIME        VARCHAR(40)  NOT NULL DEFAULT '',
    OPA_DADOS       MEDIUMTEXT NULL,
    OPA_LIDO_EM     DATETIME NULL,
    OPA_AVISO       VARCHAR(255) NOT NULL DEFAULT '',
    OPA_BUSCADO_EM  DATETIME NULL,
    PRIMARY KEY (OPA_PEDIDO)
");
