<?php
// ══════════════════════════════════════════════════════════════════════════════
//  MODELO — copie para UM NÍVEL ACIMA da raiz do site, com o nome dombag.env.php
//    produção (HostGator): /home/<usuario>/dombag.env.php   (fora de sistemadombag.com)
//    local (XAMPP):        C:\xampp\htdocs\dombag.env.php
//  O arquivo real NUNCA vai para o git. Variáveis de ambiente reais têm prioridade.
// ══════════════════════════════════════════════════════════════════════════════
return [
    // ── Chat com IA ──────────────────────────────────────────────────────────
    'CHAT_PROVEDOR'           => 'gemini',             // gemini | anthropic
    'GEMINI_API_KEY'          => '',                   // Google AI Studio → Get API key
    'GEMINI_MODEL'            => 'gemini-3.6-flash',
    'GEMINI_MODEL_RESERVA'    => 'gemini-3.5-flash,gemini-3.5-flash-lite,gemini-3.1-flash-lite,gemini-3.8-flash', // em ordem, se o principal falhar
    'GEMINI_ESPERA_INICIO'    => 20,                   // segundos sem resposta antes de tentar o próximo modelo
    'GEMINI_THINKING'         => 'low',                // low | medium | high (vazio = padrão do modelo)
    'GEMINI_LIMITE_DIA'       => 0,                    // requisições/dia do plano gratuito (aistudio.google.com/rate-limit); 0 = só mostra o total usado
    'ANTHROPIC_API_KEY'       => '',                   // sk-ant-... (Claude Console → API Keys)
    'CLAUDE_MODEL'            => 'claude-sonnet-5-5',
    'CLAUDE_EFFORT'           => 'low',                // low | medium | high
    'CHAT_MSG_POR_HORA'       => 20,                   // por usuário
    'CHAT_MSG_POR_HORA_IP'    => 120,                  // por IP (a fábrica toda sai pelo mesmo IP)
    'CHAT_RELATORIOS_POR_DIA' => 5,                    // por usuário
    'CHAT_MAX_CHARS'          => 2000,                 // tamanho máximo de uma mensagem
    'CHAT_MAX_TURNOS'         => 20,                   // perguntas por conversa
    'CHAT_REPORTS_DIR'        => '',                   // vazio = <acima da raiz>/dombag_storage/relatorios
    'CHAT_PG_USER'            => '',                   // usuário somente leitura do chat (dombag_ia); vazio = usa PG_USER
    'CHAT_PG_PASS'            => '',

    // ── TV da fábrica: acesso automático ao /pcp/tv (modules/login/tv_acesso.php) ──
    // URL da TV: https://sistemadombag.com/?tv=<TV_ACCESS_KEY>. Trocar a chave derruba
    // as sessões da TV. Vazia = recurso desligado. Use uma chave longa e aleatória.
    'TV_ACCESS_KEY'           => '',
    'TV_USER_LOGIN'           => 'BI',                 // usuário com que a TV entra: ativo, não administrador, com acesso ao Agendamento ou à TV
    'TV_ALLOWED_IPS'          => '',                   // IPs ou CIDR da empresa, ex.: '200.100.50.10,177.20.0.0/24'; vazio = ninguém entra
    'TV_SESSION_DAYS'         => 30,                   // validade do cookie da TV, renovada enquanto ela usa o painel
    'TV_REFRESH_SECONDS'      => 30,                   // intervalo entre as atualizações dos dados na tela (10 a 3600)

    // ── CRM de Vendas: WhatsApp Business dos vendedores (/crm/conectar) ──────
    // OPCIONAL: o normal é preencher em WhatsApp → Parâmetros do WhatsApp → aba CRM de Vendas.
    // Estas chaves só valem para o campo que estiver vazio na tela. Guia: docs/crm-whatsapp.md.
    'META_APP_ID'             => '',                   // developers.facebook.com → app → Configurações → Básico
    'META_APP_SECRET'         => '',                   // mesma tela, Chave secreta do app (valida o webhook e troca o código)
    'META_CONFIG_ID'          => '',                   // Login do Facebook para Empresas → Configurações → ID da configuração (Cadastro Incorporado padrão)
    'META_GRAPH_VERSION'      => 'v27.0',
    'WA_WEBHOOK_VERIFY_TOKEN' => '',                   // texto longo e aleatório; o mesmo no painel da Meta → WhatsApp → Configuração → Webhook

    // ── Bancos (opcional: substitui config/db.production.php) ───────────────
    // 'MYSQLHOST' => '', 'MYSQLPORT' => '3306', 'MYSQLDATABASE' => '', 'MYSQLUSER' => '', 'MYSQLPASSWORD' => '',
    // 'PG_HOST' => '', 'PG_PORT' => '', 'PG_DBNAME' => '', 'PG_USER' => '', 'PG_PASS' => '',
];
