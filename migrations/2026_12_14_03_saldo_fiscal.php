<?php
// ── 2026-12-14 · Saldo fiscal informado ──────────────────────────────────────
// Saldo de cada tributo no fim de um mês, vindo da contabilidade (Integrale).
// A Projeção Fiscal (/financeiro/projecao-fiscal) parte dele no mês seguinte.
// FSF_VALOR positivo = saldo credor; negativo = devedor (imposto a pagar).
// Já entra a prévia de novembro/2026 da Integrale (08/12/2026), provisória.

adicionartabela('FIN_SALDO_FISCAL', "
    FSF_CODIGO     INT NOT NULL AUTO_INCREMENT,
    FSF_MES        CHAR(7) NOT NULL,
    FSF_TRIBUTO    VARCHAR(10) NOT NULL,
    FSF_VALOR      DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    FSF_FONTE      VARCHAR(200) NOT NULL DEFAULT '',
    FSF_USU_CODIGO INT NOT NULL DEFAULT 0,
    FSF_ATUALIZADO DATETIME NULL,
    PRIMARY KEY (FSF_CODIGO),
    UNIQUE KEY UK_FSF_MES_TRIBUTO (FSF_MES, FSF_TRIBUTO)
");

executarsql("
    INSERT IGNORE INTO `FIN_SALDO_FISCAL` (`FSF_MES`, `FSF_TRIBUTO`, `FSF_VALOR`, `FSF_FONTE`, `FSF_ATUALIZADO`) VALUES
    ('2026-11', 'ICMS',   70356.11,   'Prévia de fechamento 11/2026 da Integrale (provisória)', NOW()),
    ('2026-11', 'PIS',    32753.77,   'Prévia de fechamento 11/2026 da Integrale (provisória)', NOW()),
    ('2026-11', 'COFINS', 149979.25,  'Prévia de fechamento 11/2026 da Integrale (provisória)', NOW()),
    ('2026-11', 'IPI',    -296322.57, 'Prévia de fechamento 11/2026 da Integrale (provisória)', NOW())
");
