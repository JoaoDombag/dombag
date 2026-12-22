<?php
// ── 2026-12-11 · Telefone do usuário ─────────────────────────────────────────
// Celular com WhatsApp de cada usuário, preenchido no Cadastro de Usuários.
// Guardado só com dígitos e o código do país (ex.: 5541999998888); usado pelos
// alertas de Parâmetros do Sistema, aba WhatsApp.

adicionarcampotb('USUARIOS', 'USU_TELEFONE', "VARCHAR(20) NOT NULL DEFAULT ''");
