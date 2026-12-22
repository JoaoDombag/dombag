<?php
declare(strict_types=1);

// CRM de Vendas, WhatsApp dos vendedores em coexistência: assinatura do webhook, leitura dos
// eventos (exemplos no formato da documentação da Meta), validação da janela
// do Cadastro Incorporado e a lista de chamadas permitidas à Graph API.
// Não chama a Meta. A parte de banco roda no MySQL LOCAL, dentro de uma
// transação desfeita no fim.
// Rodar com: php tests/whatsapp/crm_whatsapp_test.php

$_SERVER['HTTP_HOST']     = 'localhost';          // nunca o banco de produção
$_SERVER['DOCUMENT_ROOT'] = dirname(__DIR__, 2);
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../shared/crm_whatsapp.php';
require_once __DIR__ . '/../../shared/crm_webhook.php';
require_once __DIR__ . '/../../shared/crm_dados.php';

$falhas = 0;
function confere(string $nome, $obtido, $esperado): void
{
    global $falhas;
    if ($obtido === $esperado) {
        echo "  ok  {$nome}\n";
        return;
    }
    $falhas++;
    echo "  FALHOU  {$nome}: obtido " . var_export($obtido, true) . ', esperado ' . var_export($esperado, true) . "\n";
}
function payload(string $campo, array $valor, string $entryId = '102290129340398'): array
{
    return ['object' => 'whatsapp_business_account', 'entry' => [['id' => $entryId, 'changes' => [['field' => $campo, 'value' => $valor]]]]];
}
$meta = ['display_phone_number' => '15550783881', 'phone_number_id' => '106540352242922'];

// ── Assinatura ────────────────────────────────────────────────────────────────
echo "Assinatura\n";
$corpo = '{"object":"whatsapp_business_account"}';
$ass   = 'sha256=' . hash_hmac('sha256', $corpo, 'segredo123');
confere('assinatura certa', wwhAssinaturaValida($corpo, $ass, 'segredo123'), true);
confere('corpo alterado', wwhAssinaturaValida($corpo . ' ', $ass, 'segredo123'), false);
confere('segredo errado', wwhAssinaturaValida($corpo, $ass, 'outro'), false);
confere('sem cabeçalho', wwhAssinaturaValida($corpo, null, 'segredo123'), false);
confere('sem prefixo sha256=', wwhAssinaturaValida($corpo, substr($ass, 7), 'segredo123'), false);
confere('segredo vazio recusa', wwhAssinaturaValida($corpo, 'sha256=' . hash_hmac('sha256', $corpo, ''), ''), false);

// ── Janela do Cadastro Incorporado ────────────────────────────────────────────
echo "Janela da Meta\n";
confere('conclusão da coexistência aceita', wcxValidarSessao('FINISH_WHATSAPP_BUSINESS_APP_ONBOARDING', ['waba_id' => '123456']), null);
confere('FINISH simples recusado', wcxValidarSessao('FINISH', ['waba_id' => '123456']), WCX_FLUXO_ERRADO);
confere('FINISH do login do app (is_wa_login_user) aceito', wcxValidarSessao('FINISH', ['waba_id' => '123456', 'is_wa_login_user' => true]), null);
confere('FINISH com is_wa_login_user false recusado', wcxValidarSessao('FINISH', ['is_wa_login_user' => false]), WCX_FLUXO_ERRADO);
confere('is_wa_login_user em outro evento não libera', wcxValidarSessao('FINISH_ONLY_WABA', ['is_wa_login_user' => true]), WCX_FLUXO_ERRADO);
confere('evento vazio recusado', wcxValidarSessao('', []), WCX_FLUXO_ERRADO);
confere('FINISH_ONLY_WABA recusado', wcxValidarSessao('FINISH_ONLY_WABA', []), WCX_FLUXO_ERRADO);
confere('v5 com is_on_biz_app false recusado', wcxValidarSessao('FINISH_WHATSAPP_BUSINESS_APP_ONBOARDING', ['is_on_biz_app' => false]), WCX_FLUXO_ERRADO);
confere('v5 com is_on_biz_app true aceito', wcxValidarSessao('FINISH_WHATSAPP_BUSINESS_APP_ONBOARDING', ['is_on_biz_app' => true]), null);
confere('ids v4', wcxIdsSessao(['waba_id' => '111111', 'phone_number_id' => '222222', 'business_id' => '333333']),
        ['waba_id' => '111111', 'phone_id' => '222222', 'business_id' => '333333']);
confere('ids v5 (messaging_account_ids)', wcxIdsSessao(['messaging_account_ids' => ['444444'], 'phone_number_id' => '222222']),
        ['waba_id' => '444444', 'phone_id' => '222222', 'business_id' => '']);
confere('id com letras descartado', wcxIdsSessao(['waba_id' => '12ab34', 'phone_number_id' => '1; DROP'])['phone_id'], '');

// ── Chamadas permitidas à Graph API ───────────────────────────────────────────
echo "Chamadas à Meta\n";
$sync = fn(string $t) => ['messaging_product' => 'whatsapp', 'sync_type' => $t];
confere('troca do código', wcxChamadaPermitida('GET', '/oauth/access_token'), true);
confere('subscribed_apps POST', wcxChamadaPermitida('POST', '/123456789/subscribed_apps'), true);
confere('smb_app_data contatos', wcxChamadaPermitida('POST', '/123456789/smb_app_data', $sync('smb_app_state_sync')), true);
confere('smb_app_data histórico', wcxChamadaPermitida('POST', '/123456789/smb_app_data', $sync('history')), true);
confere('smb_app_data outro tipo', wcxChamadaPermitida('POST', '/123456789/smb_app_data', $sync('qualquer')), false);
confere('leitura do número', wcxChamadaPermitida('GET', '/123456789'), true);
confere('PROIBIDO register', wcxChamadaPermitida('POST', '/123456789/register'), false);
confere('PROIBIDO deregister', wcxChamadaPermitida('POST', '/123456789/deregister'), false);
confere('PROIBIDO alterar o número (POST no id)', wcxChamadaPermitida('POST', '/123456789'), false);
confere('PROIBIDO DELETE subscribed_apps', wcxChamadaPermitida('DELETE', '/123456789/subscribed_apps'), false);
confere('PROIBIDO enviar mensagem', wcxChamadaPermitida('POST', '/123456789/messages'), false);
confere('PROIBIDO verificação em duas etapas', wcxChamadaPermitida('POST', '/123456789/two_step_verification'), false);
$barrou = false;
try {
    wcxGraph('POST', '/123456789/register', ['messaging_product' => 'whatsapp', 'pin' => '123456']);
} catch (LogicException) {
    $barrou = true;
}
confere('wcxGraph barra /register antes de chamar a rede', $barrou, true);

// ── Eventos ───────────────────────────────────────────────────────────────────
echo "Eventos do webhook\n";
$ev = wwhEventos(payload('messages', ['messaging_product' => 'whatsapp', 'metadata' => $meta,
    'contacts' => [['profile' => ['name' => 'Sheena Nelson'], 'wa_id' => '16505551234', 'user_id' => 'US.13491208655302741918']],
    'messages' => [['from' => '16505551234', 'from_user_id' => 'US.13491208655302741918', 'id' => 'wamid.ENTRADA1', 'timestamp' => '1749416383',
                    'type' => 'text', 'text' => ['body' => 'Bom dia, tem bag?']]]]));
$msg = array_values(array_filter($ev, fn($e) => $e['tipo'] === 'mensagem'))[0] ?? [];
confere('messages: entrada', $msg['direcao'] ?? null, 'entrada');
confere('messages: texto', $msg['texto'] ?? null, 'Bom dia, tem bag?');
confere('messages: phone_id da metadata', $msg['phone_id'] ?? null, '106540352242922');
confere('messages: nome do perfil', $msg['nome'] ?? null, 'Sheena Nelson');

$ev = wwhEventos(payload('messages', ['messaging_product' => 'whatsapp', 'metadata' => $meta,
    'statuses' => [['id' => 'wamid.X', 'status' => 'delivered']]]));
confere('status de entrega ignorado', $ev, []);

$ev = wwhEventos(payload('smb_message_echoes', ['messaging_product' => 'whatsapp', 'metadata' => $meta,
    'message_echoes' => [['from' => '15550783881', 'to' => '16505551234', 'to_user_id' => 'US.1349', 'id' => 'wamid.ECO1',
                          'timestamp' => '1749416400', 'type' => 'image', 'image' => ['id' => 'MIDIA9', 'caption' => 'Catálogo']]]]));
confere('eco: saída', $ev[0]['direcao'] ?? null, 'saida');
confere('eco: origem', $ev[0]['origem'] ?? null, 'eco');
confere('eco: contato é o destinatário', $ev[0]['wa_id'] ?? null, '16505551234');
confere('eco: legenda e mídia', [$ev[0]['texto'] ?? null, $ev[0]['midia'] ?? null], ['Catálogo', 'MIDIA9']);

$ev = wwhEventos(payload('history', ['messaging_product' => 'whatsapp', 'metadata' => $meta, 'history' => [[
    'metadata' => ['phase' => 0, 'chunk_order' => 1, 'progress' => 55],
    'threads'  => [['id' => '16505551234', 'context' => ['wa_id' => '16505551234', 'user_id' => 'US.1349'], 'messages' => [
        ['from' => '15550783881', 'id' => 'wamid.H1', 'timestamp' => '1739230955', 'type' => 'text', 'text' => ['body' => 'Olá'], 'history_context' => ['status' => 'read']],
        ['from' => '16505551234', 'id' => 'wamid.H2', 'timestamp' => '1739231000', 'type' => 'text', 'text' => ['body' => 'Oi'], 'history_context' => ['status' => 'delivered']],
        ['from' => '16505551234', 'id' => 'wamid.H3', 'timestamp' => '1739231100', 'type' => 'media_placeholder'],
    ]]]]]]));
confere('histórico: progresso', [$ev[0]['tipo'], $ev[0]['fase'], $ev[0]['progresso'], $ev[0]['recusado']], ['hist', 0, 55, false]);
confere('histórico: direções', array_column(array_slice($ev, 1), 'direcao'), ['saida', 'entrada', 'entrada']);
confere('histórico: origem e status', [$ev[1]['origem'], $ev[1]['status']], ['historico', 'read']);
confere('histórico: mídia sem conteúdo', $ev[3]['tipo_msg'], 'media_placeholder');

$ev = wwhEventos(payload('history', ['messaging_product' => 'whatsapp', 'metadata' => $meta, 'history' => [[
    'errors' => [['code' => 2593109, 'title' => 'History sync is turned off by the business from the WhatsApp Business App']]]]]));
confere('histórico recusado pelo vendedor', $ev[0]['recusado'] ?? null, true);

$ev = wwhEventos(payload('smb_app_state_sync', ['messaging_product' => 'whatsapp', 'metadata' => $meta, 'state_sync' => [
    ['type' => 'contact', 'contact' => ['full_name' => 'Cliente Um', 'first_name' => 'Cliente', 'phone_number' => '+55 14 99999-0001'], 'action' => 'add', 'metadata' => ['timestamp' => '1738346006']],
    ['type' => 'contact', 'contact' => ['full_name' => 'Cliente Dois', 'user_id' => 'US.77'], 'action' => 'remove'],
]]));
confere('contato incluído', [$ev[0]['acao'], $ev[0]['nome'], $ev[0]['wa_id']], ['add', 'Cliente Um', '5514999990001']);
confere('contato removido sem telefone', [$ev[1]['acao'], $ev[1]['wa_id'], $ev[1]['user_id']], ['remove', '', 'US.77']);

$ev = wwhEventos(payload('account_update', ['event' => 'PARTNER_REMOVED', 'waba_info' => ['waba_id' => '2949482758682047', 'owner_business_id' => '1'],
    'disconnection_info' => ['reason' => 'PRIMARY_INACTIVITY', 'initiated_by' => 'SYSTEM']], '2949482758682047'));
confere('desconexão', [$ev[0]['tipo'], $ev[0]['evento'], $ev[0]['waba_id'], $ev[0]['motivo']], ['conta', 'PARTNER_REMOVED', '2949482758682047', 'PRIMARY_INACTIVITY']);
confere('motivo em português', wwhMotivo('PRIMARY_INACTIVITY', 'SYSTEM'), 'Celular ficou cerca de 14 dias sem abrir o WhatsApp Business');
$ev = wwhEventos(payload('account_update', ['event' => 'ACCOUNT_OFFBOARDED'], '2949482758682047'));
confere('reconexão automática usa o id da entrada', [$ev[0]['evento'], $ev[0]['waba_id']], ['ACCOUNT_OFFBOARDED', '2949482758682047']);

confere('ligações ignoradas', wwhEventos(payload('calls', ['metadata' => $meta, 'calls' => [['id' => 'c1']]])), []);
confere('grupo ignorado', array_values(array_filter(wwhEventos(payload('messages', ['metadata' => $meta,
    'messages' => [['from' => '1', 'id' => 'wamid.G', 'group_id' => 'G1', 'timestamp' => '1', 'type' => 'text', 'text' => ['body' => 'x']]]])),
    fn($e) => $e['tipo'] === 'mensagem')), []);
confere('objeto de outro produto ignorado', wwhEventos(['object' => 'page', 'entry' => []]), []);

// ── Prazos e inatividade ──────────────────────────────────────────────────────
echo "Prazos\n";
$r = ['WCX_STATUS' => 'conectado', 'WCX_CONECTADO_EM' => '2026-12-01 10:00:00', 'WCX_ULT_ECO' => null];
confere('dentro das 24 h', wcxDentroDoPrazo($r, '2026-12-02 09:59:00'), true);
confere('fora das 24 h', wcxDentroDoPrazo($r, '2026-12-02 10:00:00'), false);
confere('dias sem eco (desde a conexão)', wcxDiasSemEco($r, '2026-12-12 10:00:00'), 11);
$r['WCX_ULT_ECO'] = '2026-12-10 08:00:00';
confere('dias sem eco com eco recente', wcxDiasSemEco($r, '2026-12-12 10:00:00'), 2);
confere('desconectado não alerta', wcxDiasSemEco(['WCX_STATUS' => 'desconectado'] + $r, '2026-12-30 10:00:00'), null);

// ── CRM: telefone ↔ cliente, oportunidade, CSV ─────────────────────────────
echo "CRM\n";
confere('WhatsApp com 9 casa com ERP sem 9', crmTelChave('5517991283406'), crmTelChave('(17) 9128-3406'));
confere('ERP com 9 e máscara', crmTelChave('(17) 99128-3406'), '1791283406');
confere('fixo com 0 de DDD', crmTelChave('0 17 3333-4444'), '1733334444');
confere('sem DDD não compara', crmTelChave('99128-3406'), null);
confere('vazio', crmTelChave(''), null);
[$d, $er] = crmValidarOportunidade(['titulo' => '500 bags', 'cliente' => 'X', 'valor' => 'R$ 12.345,67', 'etapa' => 'orcamento', 'previsao' => '2026-12-20']);
confere('oportunidade válida', [$er, $d['valor'], $d['previsao']], [[], 12345.67, '2026-12-20']);
[$d, $er] = crmValidarOportunidade(['titulo' => '', 'cliente' => '', 'valor' => 'abc', 'etapa' => 'zz', 'previsao' => '31/12/2026']);
confere('oportunidade inválida', count($er), 5);
[$d, $er] = crmValidarOportunidade(['titulo' => 'x', 'cli_codigo' => '904', 'valor' => '']);
confere('cliente só pelo código do ERP, valor vazio', [$er, $d['cli_codigo'], $d['valor']], [[], 904, 0.0]);
confere('CSV não vira fórmula', crmCsv(['=SOMA(A1)', '+5511', 'Normal', 12]), ["'=SOMA(A1)", "'+5511", 'Normal', 12]);

// ── Banco local (transação desfeita no fim) ───────────────────────────────────
echo "Gravação (MySQL local)\n";
$pdo = dbPDO();
$pdo->beginTransaction();
try {
    $uid = (int) $pdo->query('SELECT MIN(USU_CODIGO) FROM USUARIOS')->fetchColumn();
    $pdo->prepare("DELETE FROM CRM_WA_CONEXAO WHERE USU_CODIGO = ?")->execute([$uid]);
    $pdo->prepare("INSERT INTO CRM_WA_CONEXAO (USU_CODIGO, WCX_TESTE, WCX_WABA_ID, WCX_PHONE_ID, WCX_STATUS, WCX_CONECTADO_EM, WCX_SYNC_CONTATOS, WCX_SYNC_HIST)
                   VALUES (?, 1, '2949482758682047', '106540352242922', 'conectado', ?, 'pedido', 'pedido')")->execute([$uid, wcxAgora()]);
    $wcx = (int) $pdo->lastInsertId();

    $entrada = payload('messages', ['metadata' => $meta, 'contacts' => [['profile' => ['name' => 'Sheena'], 'wa_id' => '16505551234']],
        'messages' => [['from' => '16505551234', 'id' => 'wamid.T1', 'timestamp' => '1765700000', 'type' => 'text', 'text' => ['body' => 'Oi']]]]);
    wwhAplicar($pdo, wwhEventos($entrada));
    wwhAplicar($pdo, wwhEventos($entrada));   // repetido: não duplica
    $eco = payload('smb_message_echoes', ['metadata' => $meta, 'message_echoes' => [['from' => '15550783881', 'to' => '16505551234',
        'id' => 'wamid.T2', 'timestamp' => '1765700600', 'type' => 'text', 'text' => ['body' => 'Olá!']]]]);
    wwhAplicar($pdo, wwhEventos($eco));
    $hist = payload('history', ['metadata' => $meta, 'history' => [['metadata' => ['phase' => 2, 'progress' => 100], 'threads' => [[
        'id' => '16505551234', 'messages' => [['from' => '16505551234', 'id' => 'wamid.T1', 'timestamp' => '1765700000', 'type' => 'text', 'text' => ['body' => 'Oi']]]]]]]]);
    wwhAplicar($pdo, wwhEventos($hist));      // mensagem já recebida pelo webhook: não duplica

    $q = fn(string $sql) => $pdo->query($sql)->fetchAll(PDO::FETCH_NUM);
    confere('2 mensagens, sem duplicar', (int) $q("SELECT COUNT(*) FROM CRM_WA_MENSAGEM WHERE WCX_CODIGO = {$wcx}")[0][0], 2);
    confere('1 contato', (int) $q("SELECT COUNT(*) FROM CRM_WA_CONTATO WHERE WCX_CODIGO = {$wcx}")[0][0], 1);
    $c = $q("SELECT WCT_PERFIL, WCT_ULT_ENTRADA, WCT_ULT_SAIDA, WCT_ULT_MSG FROM CRM_WA_CONTATO WHERE WCX_CODIGO = {$wcx}")[0];
    confere('perfil do contato', $c[0], 'Sheena');
    confere('última mensagem = a enviada', $c[3], $c[2]);
    confere('última recebida', $c[1], wcxDataUnix(1765700000));
    $x = $q("SELECT WCX_ULT_ECO, WCX_SYNC_HIST, WCX_HIST_PROGRESSO FROM CRM_WA_CONEXAO WHERE WCX_CODIGO = {$wcx}")[0];
    confere('último eco registrado', $x[0], wcxDataUnix(1765700600));
    confere('histórico concluído', [$x[1], (int) $x[2]], ['concluido', 100]);

    // Painel do vendedor no Dashboard de Vendas: números e datas, sem o texto
    $dia = substr(wcxDataUnix(1765700000), 0, 10);
    $res = crmResumoPeriodo($wcx, $dia, $dia);
    confere('conversas por dia', [$res['conversas'], $res['recebidas'], $res['enviadas'], $res['contatos'], $res['dias'][$dia]['conversas']], [1, 1, 1, 1, 1]);
    confere('período sem mensagem', crmResumoPeriodo($wcx, '2020-01-01', '2020-01-03')['conversas'], 0);
    confere('dias do período preenchidos', count(crmResumoPeriodo($wcx, '2020-01-01', '2020-01-03')['dias']), 3);
    confere('busca pelo número', count(crmBuscarContato($wcx, '650 555-1234')), 1);
    confere('busca pelo nome', count(crmBuscarContato($wcx, 'shee')), 1);
    confere('busca curta não procura', crmBuscarContato($wcx, '16'), []);
    $lin = crmLinhaPainel(crmBuscarContato($wcx, 'shee')[0]);
    confere('linha do painel sem texto de mensagem', [$lin['nome'], $lin['msgs'], str_contains(json_encode($lin), 'Oi')], ['Sheena', 2, false]);

    wwhAplicar($pdo, wwhEventos(payload('smb_app_state_sync', ['metadata' => $meta, 'state_sync' => [
        ['type' => 'contact', 'contact' => ['full_name' => 'Sheena da Agenda', 'phone_number' => '16505551234'], 'action' => 'add']]])));
    confere('agenda atualiza o mesmo contato', $q("SELECT COUNT(*), MAX(WCT_NOME), MAX(WCT_AGENDA) FROM CRM_WA_CONTATO WHERE WCX_CODIGO = {$wcx}")[0], [1, 'Sheena da Agenda', 1]);
    confere('contatos recebendo', $q("SELECT WCX_SYNC_CONTATOS FROM CRM_WA_CONEXAO WHERE WCX_CODIGO = {$wcx}")[0][0], 'recebendo');

    wwhAplicar($pdo, wwhEventos(payload('account_update', ['event' => 'PARTNER_REMOVED', 'waba_info' => ['waba_id' => '2949482758682047'],
        'disconnection_info' => ['reason' => 'ACCOUNT_DISCONNECTED', 'initiated_by' => 'USER']], '2949482758682047')));
    $x = $q("SELECT WCX_STATUS, WCX_DESCONEXAO_MOTIVO, WCX_TOKEN FROM CRM_WA_CONEXAO WHERE WCX_CODIGO = {$wcx}")[0];
    confere('desconectado pelo celular', $x, ['desconectado', 'Desconectado pelo vendedor no celular', null]);
} finally {
    $pdo->rollBack();
}

echo $falhas ? "\n{$falhas} falha(s)\n" : "\nTudo certo\n";
exit($falhas ? 1 : 0);
