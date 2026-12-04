<?php
// ── 2026-12-04 · BI de Eficiência ────────────────────────────────────────────
// Quem já vê o BI Individual passa a ver também o BI de Eficiência
// (/pcp/bi-eficiencia). Depois o administrador ajusta em Permissões.

executarsql("
    INSERT IGNORE INTO `PERMISSAO_ACESSO` (`PAC_GRU_CODIGO`, `PAC_PAGINA`)
    SELECT `PAC_GRU_CODIGO`, '/pcp/bi-eficiencia'
      FROM `PERMISSAO_ACESSO`
     WHERE `PAC_PAGINA` = '/pcp/bi-individual'
");
