<?php
// ── 2026-12-22 · Programação: colunas que o Agendamento, o Kanban e o Status das OPs usam ──
// Existiam só em bancos criados à mão; sem elas, agendar um pedido dava
// "Unknown column 'DATA_PREVIA_PRODUCAO'".

adicionarcampotb('PCP_PROGRAMACAO', 'DATA_PREVIA_PRODUCAO', TP_DATE);
adicionarcampotb('PCP_PROGRAMACAO', 'DATA_FINALIZACAO', TP_DATE);
