<?php
declare(strict_types=1);

// ══════════════════════════════════════════════════════════════════════════════
//  DOMBAG — CRM de Vendas: eventos da Meta (webhook) dos números dos vendedores
//  Endpoint: modules/crm/webhook.php (/webhooks/whatsapp).
//  Retentativa: cron/crm_webhook.php.
//
//  Fluxo: o endpoint valida a assinatura, grava o payload bruto em CRM_WA_WEBHOOK_LOG,
//  responde 200 e só então processa a fila. Nada é perdido se o processamento
//  falhar: o cron tenta de novo (até 5 vezes).
//
//  wwhEventos() só lê o JSON (sem banco) e devolve uma lista de eventos simples;
//  wwhAplicar() grava no banco. Os testes (tests/whatsapp/crm_whatsapp_test.php)
//  usam os exemplos da documentação da Meta.
//
//  Campos tratados: messages (recebidas), smb_message_echoes (enviadas pelo app),
//  history (histórico em partes), smb_app_state_sync (contatos) e account_update
//  (desconexão). Grupos e ligações não vêm em coexistência e são ignorados.
// ══════════════════════════════════════════════════════════════════════════════

const WWH_TENTATIVAS = 5;
const WWH_LOCK       = 'dombag_wa_webhook';

// ── Assinatura (X-Hub-Signature-256 = "sha256=" + HMAC-SHA256 do corpo bruto) ──
function wwhAssinaturaValida(string $corpo, ?string $cabecalho, string $segredo): bool
{
    if ($segredo === '' || $cabecalho === null || !str_starts_with($cabecalho, 'sha256=')) {
        return false;
    }
    return hash_equals('sha256=' . hash_hmac('sha256', $corpo, $segredo), $cabecalho);
}

function wwhDigitos(string $v): string
{
    return preg_replace('/\D+/', '', $v) ?? '';
}

// Texto, tipo e mídia de uma mensagem da Meta.
function wwhConteudo(array $m): array
{
    $tipo = (string) ($m['type'] ?? '');
    $obj  = is_array($m[$tipo] ?? null) ? $m[$tipo] : [];
    $texto = match ($tipo) {
        'text'        => (string) ($obj['body'] ?? ''),
        'image', 'video', 'document', 'sticker', 'audio' => (string) ($obj['caption'] ?? $obj['filename'] ?? ''),
        'location'    => trim(($obj['name'] ?? '') . ' ' . ($obj['address'] ?? '')) ?: (isset($obj['latitude']) ? $obj['latitude'] . ',' . $obj['longitude'] : ''),
        'reaction'    => (string) ($obj['emoji'] ?? ''),
        'button'      => (string) ($obj['text'] ?? ''),
        'interactive' => (string) ($obj['button_reply']['title'] ?? $obj['list_reply']['title'] ?? ''),
        'contacts'    => implode(', ', array_map(fn($c) => (string) ($c['name']['formatted_name'] ?? ''), $m['contacts'] ?? [])),
        'edit'        => (string) ($obj['message']['text']['body'] ?? ''),
        default       => '',
    };
    $midia = (string) ($obj['id'] ?? '');
    return [$tipo, $texto, in_array($tipo, ['image', 'video', 'document', 'sticker', 'audio'], true) ? $midia : ''];
}

// ── Leitura do payload (pura) ─────────────────────────────────────────────────
// Devolve eventos:
//   mensagem: phone_id, wamid, direcao (entrada|saida), wa_id, user_id, nome, tipo_msg, texto, midia, ts, origem, status
//   contato:  phone_id, wa_id, user_id, nome, perfil, acao (add|remove|perfil)
//   hist:     phone_id, fase, progresso, recusado
//   conta:    waba_id, evento, motivo, por
function wwhEventos(array $p): array
{
    $out = [];
    if (($p['object'] ?? '') !== 'whatsapp_business_account') {
        return $out;
    }
    foreach ($p['entry'] ?? [] as $entry) {
        foreach ($entry['changes'] ?? [] as $ch) {
            $campo = (string) ($ch['field'] ?? '');
            $v     = is_array($ch['value'] ?? null) ? $ch['value'] : [];
            $phone = (string) ($v['metadata']['phone_number_id'] ?? '');
            $neg   = wwhDigitos((string) ($v['metadata']['display_phone_number'] ?? ''));

            // Nomes de perfil que vêm junto (messages e echoes)
            $perfis = [];
            foreach ($v['contacts'] ?? [] as $c) {
                $wa = (string) ($c['wa_id'] ?? '');
                $us = (string) ($c['user_id'] ?? '');
                $nm = (string) ($c['profile']['name'] ?? $c['profile']['username'] ?? '');
                if ($wa !== '' || $us !== '') {
                    $perfis[$wa !== '' ? $wa : 'u:' . $us] = $nm;
                    $out[] = ['tipo' => 'contato', 'phone_id' => $phone, 'wa_id' => $wa, 'user_id' => $us, 'nome' => '', 'perfil' => $nm, 'acao' => 'perfil'];
                }
            }

            switch ($campo) {
                case 'messages':
                    foreach ($v['messages'] ?? [] as $m) {
                        if (isset($m['group_id']) || isset($m['context']['group_id'])) {
                            continue;   // grupo: não vem em coexistência; se vier, ignora
                        }
                        [$tipo, $texto, $midia] = wwhConteudo($m);
                        $wa = (string) ($m['from'] ?? '');
                        $us = (string) ($m['from_user_id'] ?? '');
                        $out[] = ['tipo' => 'mensagem', 'phone_id' => $phone, 'wamid' => (string) ($m['id'] ?? ''), 'direcao' => 'entrada',
                                  'wa_id' => $wa, 'user_id' => $us, 'nome' => $perfis[$wa !== '' ? $wa : 'u:' . $us] ?? '',
                                  'tipo_msg' => $tipo, 'texto' => $texto, 'midia' => $midia, 'ts' => (int) ($m['timestamp'] ?? 0),
                                  'origem' => 'webhook', 'status' => ''];
                    }
                    break;   // statuses (entregue/lido) e errors: ignorados

                case 'smb_message_echoes':
                    foreach ($v['message_echoes'] ?? [] as $m) {
                        if (isset($m['group_id'])) {
                            continue;
                        }
                        [$tipo, $texto, $midia] = wwhConteudo($m);
                        $wa = (string) ($m['to'] ?? '');
                        $us = (string) ($m['to_user_id'] ?? '');
                        $out[] = ['tipo' => 'mensagem', 'phone_id' => $phone, 'wamid' => (string) ($m['id'] ?? ''), 'direcao' => 'saida',
                                  'wa_id' => $wa, 'user_id' => $us, 'nome' => $perfis[$wa !== '' ? $wa : 'u:' . $us] ?? '',
                                  'tipo_msg' => $tipo, 'texto' => $texto, 'midia' => $midia, 'ts' => (int) ($m['timestamp'] ?? 0),
                                  'origem' => 'eco', 'status' => ''];
                    }
                    break;

                case 'history':
                    foreach ($v['history'] ?? [] as $h) {
                        $recusado = false;
                        foreach ($h['errors'] ?? [] as $e) {
                            if ((int) ($e['code'] ?? 0) === 2593109) {
                                $recusado = true;
                            }
                        }
                        $meta = $h['metadata'] ?? [];
                        $out[] = ['tipo' => 'hist', 'phone_id' => $phone, 'recusado' => $recusado,
                                  'fase' => isset($meta['phase']) ? (int) $meta['phase'] : null,
                                  'progresso' => isset($meta['progress']) ? (int) $meta['progress'] : null];
                        foreach ($h['threads'] ?? [] as $t) {
                            $ctx  = $t['context'] ?? [];
                            $twa  = (string) ($ctx['wa_id'] ?? $t['id'] ?? '');
                            $tus  = (string) ($ctx['user_id'] ?? '');
                            foreach ($t['messages'] ?? [] as $m) {
                                $from   = wwhDigitos((string) ($m['from'] ?? ''));
                                $fromUs = (string) ($m['from_user_id'] ?? '');
                                if ($from !== '' && $neg !== '') {
                                    $entrada = $from !== $neg;
                                } elseif ($fromUs !== '' && $tus !== '') {
                                    $entrada = $fromUs === $tus;
                                } else {
                                    $entrada = $from !== '' && $from === wwhDigitos($twa);
                                }
                                [$tipo, $texto, $midia] = wwhConteudo($m);
                                $out[] = ['tipo' => 'mensagem', 'phone_id' => $phone, 'wamid' => (string) ($m['id'] ?? ''),
                                          'direcao' => $entrada ? 'entrada' : 'saida', 'wa_id' => $twa, 'user_id' => $tus,
                                          'nome' => (string) ($ctx['username'] ?? ''), 'tipo_msg' => $tipo, 'texto' => $texto, 'midia' => $midia,
                                          'ts' => (int) ($m['timestamp'] ?? 0), 'origem' => 'historico',
                                          'status' => (string) ($m['history_context']['status'] ?? '')];
                            }
                        }
                    }
                    break;

                case 'smb_app_state_sync':
                    foreach ($v['state_sync'] ?? [] as $s) {
                        if (($s['type'] ?? '') !== 'contact') {
                            continue;
                        }
                        $c = $s['contact'] ?? [];
                        $out[] = ['tipo' => 'contato', 'phone_id' => $phone, 'wa_id' => wwhDigitos((string) ($c['phone_number'] ?? '')),
                                  'user_id' => (string) ($c['user_id'] ?? ''),
                                  'nome' => (string) ($c['full_name'] ?? $c['first_name'] ?? ''), 'perfil' => (string) ($c['username'] ?? ''),
                                  'acao' => ($s['action'] ?? '') === 'remove' ? 'remove' : 'add'];
                    }
                    break;

                case 'account_update':
                    $out[] = ['tipo' => 'conta', 'waba_id' => (string) ($v['waba_info']['waba_id'] ?? $entry['id'] ?? ''),
                              'evento' => (string) ($v['event'] ?? ''),
                              'motivo' => (string) ($v['disconnection_info']['reason'] ?? ''),
                              'por' => (string) ($v['disconnection_info']['initiated_by'] ?? '')];
                    break;
                // calls e demais campos: ignorados
            }
        }
    }
    return $out;
}

// Motivo de desconexão em português.
function wwhMotivo(string $motivo, string $por): string
{
    $t = match ($motivo) {
        'ACCOUNT_DISCONNECTED' => $por === 'USER' ? 'Desconectado pelo vendedor no celular' : 'Conta desconectada pela Meta',
        'PRIMARY_INACTIVITY'   => 'Celular ficou cerca de 14 dias sem abrir o WhatsApp Business',
        'COMPANION_INACTIVITY' => 'Aparelho conectado ficou cerca de 30 dias inativo',
        'CHANGE_NUMBER'        => 'Número trocado no app',
        'BUSINESS_DOWNGRADE'   => 'A conta deixou de ser WhatsApp Business',
        'USER_RE_REGISTERED'   => 'Número registrado de novo no app',
        ''                     => 'Removido da plataforma (sem motivo informado)',
        default                => 'Motivo da Meta: ' . $motivo,
    };
    return mb_substr($t, 0, 120);
}

// ── Gravação ──────────────────────────────────────────────────────────────────
// Conexão ativa de um número (cache por requisição).
function wwhConexaoPorPhone(PDO $pdo, string $phone): ?array
{
    static $cache = [];
    if ($phone === '') {
        return null;
    }
    if (!array_key_exists($phone, $cache)) {
        $st = $pdo->prepare("SELECT WCX_CODIGO, WCX_SYNC_CONTATOS, WCX_SYNC_HIST FROM CRM_WA_CONEXAO WHERE WCX_PHONE_ID = ? AND WCX_STATUS = 'conectado' LIMIT 1");
        $st->execute([$phone]);
        $r = $st->fetch(PDO::FETCH_ASSOC);
        $cache[$phone] = $r ? array_change_key_case($r, CASE_UPPER) : null;
    }
    return $cache[$phone];
}

// Acha ou cria o contato (pelo telefone; sem telefone, pelo user_id da Meta).
function wwhContato(PDO $pdo, int $wcx, string $wa, string $us, string $nome = '', string $perfil = '', ?bool $agenda = null, ?bool $removido = null): ?int
{
    if ($wa === '' && $us === '') {
        return null;
    }
    $id = false;
    if ($wa !== '') {
        $st = $pdo->prepare('SELECT WCT_CODIGO FROM CRM_WA_CONTATO WHERE WCX_CODIGO = ? AND WCT_WA_ID = ? LIMIT 1');
        $st->execute([$wcx, $wa]);
        $id = $st->fetchColumn();
    }
    if (!$id && $us !== '') {
        $st = $pdo->prepare('SELECT WCT_CODIGO FROM CRM_WA_CONTATO WHERE WCX_CODIGO = ? AND WCT_USER_ID = ? LIMIT 1');
        $st->execute([$wcx, $us]);
        $id = $st->fetchColumn();
    }
    $agora = wcxAgora();
    if (!$id) {
        $pdo->prepare('INSERT INTO CRM_WA_CONTATO (WCX_CODIGO, WCT_WA_ID, WCT_USER_ID, WCT_NOME, WCT_PERFIL, WCT_AGENDA, WCT_REMOVIDO, WCT_ATUALIZADO_EM)
                       VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute([$wcx, $wa ?: null, $us ?: null, mb_substr($nome, 0, 150), mb_substr($perfil, 0, 150),
                       $agenda ? 1 : 0, $removido ? 1 : 0, $agora]);
        return (int) $pdo->lastInsertId();
    }
    $sets = ['WCT_ATUALIZADO_EM = ?'];
    $par  = [$agora];
    if ($wa !== '') { $sets[] = 'WCT_WA_ID = COALESCE(WCT_WA_ID, ?)'; $par[] = $wa; }
    if ($us !== '') { $sets[] = 'WCT_USER_ID = COALESCE(WCT_USER_ID, ?)'; $par[] = $us; }
    if ($nome !== '') { $sets[] = 'WCT_NOME = ?'; $par[] = mb_substr($nome, 0, 150); }
    if ($perfil !== '') { $sets[] = 'WCT_PERFIL = ?'; $par[] = mb_substr($perfil, 0, 150); }
    if ($agenda !== null) { $sets[] = 'WCT_AGENDA = ?'; $par[] = $agenda ? 1 : 0; }
    if ($removido !== null) { $sets[] = 'WCT_REMOVIDO = ?'; $par[] = $removido ? 1 : 0; }
    $par[] = (int) $id;
    $pdo->prepare('UPDATE CRM_WA_CONTATO SET ' . implode(', ', $sets) . ' WHERE WCT_CODIGO = ?')->execute($par);
    return (int) $id;
}

// Grava os eventos de um payload. Devolve quantos foram aplicados.
function wwhAplicar(PDO $pdo, array $eventos): int
{
    $n = 0;
    $agora = wcxAgora();
    $tocar = $pdo->prepare('UPDATE CRM_WA_CONEXAO SET WCX_ULT_EVENTO = ? WHERE WCX_CODIGO = ?');
    foreach ($eventos as $ev) {
        if ($ev['tipo'] === 'conta') {
            $n += wwhAplicarConta($pdo, $ev, $agora);
            continue;
        }
        $c = wwhConexaoPorPhone($pdo, (string) $ev['phone_id']);
        if (!$c) {
            continue;   // número desconectado ou de fora do sistema: ignora
        }
        $wcx = (int) $c['WCX_CODIGO'];
        $tocar->execute([$agora, $wcx]);

        if ($ev['tipo'] === 'contato') {
            if ($ev['acao'] === 'perfil') {
                wwhContato($pdo, $wcx, $ev['wa_id'], $ev['user_id'], '', $ev['perfil']);
            } else {
                wwhContato($pdo, $wcx, $ev['wa_id'], $ev['user_id'], $ev['nome'], $ev['perfil'], $ev['acao'] === 'add' ? true : null, $ev['acao'] === 'remove');
                if (in_array($c['WCX_SYNC_CONTATOS'], ['pedido', 'pendente'], true)) {
                    $pdo->prepare("UPDATE CRM_WA_CONEXAO SET WCX_SYNC_CONTATOS = 'recebendo' WHERE WCX_CODIGO = ?")->execute([$wcx]);
                }
            }
            $n++;
            continue;
        }

        if ($ev['tipo'] === 'hist') {
            if ($ev['recusado']) {
                $pdo->prepare("UPDATE CRM_WA_CONEXAO SET WCX_SYNC_HIST = 'recusado' WHERE WCX_CODIGO = ?")->execute([$wcx]);
            } elseif ($ev['progresso'] !== null) {
                $estado = $ev['progresso'] >= 100 ? 'concluido' : 'recebendo';
                $pdo->prepare('UPDATE CRM_WA_CONEXAO SET WCX_SYNC_HIST = ?, WCX_HIST_FASE = ?, WCX_HIST_PROGRESSO = ? WHERE WCX_CODIGO = ?')
                    ->execute([$estado, $ev['fase'], min(100, max(0, $ev['progresso'])), $wcx]);
            }
            $n++;
            continue;
        }

        // mensagem
        if ($ev['wamid'] === '') {
            continue;
        }
        $data = wcxDataUnix($ev['ts']);
        $wct  = wwhContato($pdo, $wcx, $ev['wa_id'], $ev['user_id'], '', $ev['nome']);
        $ins  = $pdo->prepare('INSERT IGNORE INTO CRM_WA_MENSAGEM (WCX_CODIGO, WCT_CODIGO, WMS_WAMID, WMS_DIRECAO, WMS_TIPO, WMS_TEXTO, WMS_MIDIA_ID,
                                   WMS_DATA, WMS_ORIGEM, WMS_STATUS, WMS_RECEBIDO_EM) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
        $ins->execute([$wcx, $wct, mb_substr($ev['wamid'], 0, 190), $ev['direcao'], mb_substr($ev['tipo_msg'], 0, 30), $ev['texto'],
                       mb_substr($ev['midia'], 0, 80), $data, $ev['origem'], mb_substr($ev['status'], 0, 15), $agora]);
        if ($ins->rowCount() === 0) {
            continue;   // já gravada (o histórico repete mensagens que já vieram pelo webhook)
        }
        if ($wct) {
            $col = $ev['direcao'] === 'entrada' ? 'WCT_ULT_ENTRADA' : 'WCT_ULT_SAIDA';
            $pdo->prepare("UPDATE CRM_WA_CONTATO SET WCT_ULT_MSG = GREATEST(COALESCE(WCT_ULT_MSG, ?), ?),
                                  {$col} = GREATEST(COALESCE({$col}, ?), ?) WHERE WCT_CODIGO = ?")
                ->execute([$data, $data, $data, $data, $wct]);
        }
        if ($ev['origem'] === 'eco') {
            // Sinal de que o app do celular está em uso (ver alerta de inatividade)
            $pdo->prepare('UPDATE CRM_WA_CONEXAO SET WCX_ULT_ECO = GREATEST(COALESCE(WCX_ULT_ECO, ?), ?) WHERE WCX_CODIGO = ?')
                ->execute([$data, $data, $wcx]);
        }
        $n++;
    }
    return $n;
}

function wwhAplicarConta(PDO $pdo, array $ev, string $agora): int
{
    if ($ev['waba_id'] === '') {
        return 0;
    }
    switch ($ev['evento']) {
        case 'PARTNER_REMOVED':
            $st = $pdo->prepare("UPDATE CRM_WA_CONEXAO SET WCX_STATUS = 'desconectado', WCX_TOKEN = NULL, WCX_DESCONECTADO_EM = ?,
                                        WCX_DESCONEXAO_MOTIVO = ?, WCX_ULT_EVENTO = ? WHERE WCX_WABA_ID = ? AND WCX_STATUS = 'conectado'");
            $st->execute([$agora, wwhMotivo($ev['motivo'], $ev['por']), $agora, $ev['waba_id']]);
            return $st->rowCount();
        case 'ACCOUNT_OFFBOARDED':
            $st = $pdo->prepare("UPDATE CRM_WA_CONEXAO SET WCX_ERRO = 'Reconectando sozinho (troca de aparelho ou reinstalação do app)', WCX_ULT_EVENTO = ?
                                  WHERE WCX_WABA_ID = ? AND WCX_STATUS = 'conectado'");
            $st->execute([$agora, $ev['waba_id']]);
            return $st->rowCount();
        case 'ACCOUNT_RECONNECTED':
            $st = $pdo->prepare("UPDATE CRM_WA_CONEXAO SET WCX_ERRO = '', WCX_ULT_EVENTO = ? WHERE WCX_WABA_ID = ? AND WCX_STATUS = 'conectado'");
            $st->execute([$agora, $ev['waba_id']]);
            return $st->rowCount();
    }
    return 0;   // PARTNER_ADDED e os demais: só informativos
}

// ── Fila ──────────────────────────────────────────────────────────────────────
function wwhGravarLog(PDO $pdo, string $corpo): int
{
    $j = json_decode($corpo, true);
    $campos = [];
    foreach (is_array($j) ? ($j['entry'] ?? []) : [] as $e) {
        foreach ($e['changes'] ?? [] as $c) {
            $campos[(string) ($c['field'] ?? '?')] = true;
        }
    }
    $pdo->prepare('INSERT INTO CRM_WA_WEBHOOK_LOG (WWL_RECEBIDO_EM, WWL_CAMPOS, WWL_PAYLOAD) VALUES (?, ?, ?)')
        ->execute([wcxAgora(), mb_substr(implode(',', array_keys($campos)), 0, 120), $corpo]);
    return (int) $pdo->lastInsertId();
}

// Processa o que estiver pendente. Só um processo por vez (GET_LOCK do MySQL).
// Devolve quantos payloads foram processados.
function wwhProcessarFila(int $max = 1000): int
{
    $pdo = dbPDO();
    if ((int) $pdo->query("SELECT GET_LOCK('" . WWH_LOCK . "', 0)")->fetchColumn() !== 1) {
        return 0;   // outro processo já está cuidando da fila
    }
    $feitos = 0;
    $ultimo = 0;   // cada payload uma vez por rodada; o que falhar fica para o cron
    try {
        $sel = $pdo->prepare('SELECT WWL_CODIGO, WWL_PAYLOAD FROM CRM_WA_WEBHOOK_LOG
                               WHERE WWL_PROCESSADO = 0 AND WWL_TENTATIVAS < ? AND WWL_CODIGO > ?
                               ORDER BY WWL_CODIGO LIMIT 50');
        while ($feitos < $max) {
            $sel->execute([WWH_TENTATIVAS, $ultimo]);
            $lote = $sel->fetchAll(PDO::FETCH_NUM);
            if (!$lote) {
                break;
            }
            foreach ($lote as [$id, $corpo]) {
                $ultimo = (int) $id;
                try {
                    $j = json_decode((string) $corpo, true);
                    $pdo->beginTransaction();
                    wwhAplicar($pdo, is_array($j) ? wwhEventos($j) : []);
                    $pdo->prepare("UPDATE CRM_WA_WEBHOOK_LOG SET WWL_PROCESSADO = 1, WWL_PROCESSADO_EM = ?, WWL_ERRO = '' WHERE WWL_CODIGO = ?")
                        ->execute([wcxAgora(), $id]);
                    $pdo->commit();
                } catch (Throwable $e) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    error_log('[WA WEBHOOK] payload ' . $id . ': ' . $e->getMessage());
                    $pdo->prepare('UPDATE CRM_WA_WEBHOOK_LOG SET WWL_TENTATIVAS = WWL_TENTATIVAS + 1, WWL_ERRO = ? WHERE WWL_CODIGO = ?')
                        ->execute([mb_substr($e->getMessage(), 0, 500), $id]);
                }
                $feitos++;
            }
        }
    } finally {
        $pdo->query("SELECT RELEASE_LOCK('" . WWH_LOCK . "')");
    }
    return $feitos;
}
