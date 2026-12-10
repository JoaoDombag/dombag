<?php
declare(strict_types=1);

// ══════════════════════════════════════════════════════════════════════════════
//  DOMBAG — Monitor dos access points Grandstream (GWN.Cloud, API aberta)
//
//  O site roda no cPanel, fora da rede da fábrica: não alcança 192.168.1.x.
//  Os dados vêm da nuvem da Grandstream (www.gwn.cloud), onde os APs se
//  reportam. Credenciais: GWN.Cloud → API Developer → APP ID e Secret Key,
//  gravadas pela tela /rede/access-points (segredo criptografado).
//
//  Autenticação (API aberta /oapi/v1.0.0, tudo POST):
//    token:      POST {base}/oauth/token  grant_type=client_credentials,
//                client_id=<APP ID>, client_secret=<Secret Key>
//    assinatura: sha256("&access_token=T&appID=A&secretKey=S&timestamp=MS&"
//                       + sha256(corpo) + "&")   — sem corpo, sem o hash
//    query:      ?access_token=T&appID=A&timestamp=MS&signature=X
//    resposta:   {"retCode":0,"msg":"...","data":{...}}
//
//  Quem chama gwnMonitorar(): cron/gwn_monitor.php (a cada 5 min, no cPanel)
//  e a tela, ao abrir e a cada minuto. Um GET_LOCK evita duas coletas juntas.
//
//  Os nomes dos campos de ap/list e client/list não estão numa documentação
//  pública legível; gwnCampo() aceita as variações conhecidas e a tela tem o
//  Diagnóstico com a primeira linha bruta de cada lista para conferir.
//
//  Datas: sempre do PHP (date()), nunca NOW() do MySQL — os relógios podem
//  estar em fusos diferentes e o aviso de queda dispararia na hora errada.
// ══════════════════════════════════════════════════════════════════════════════

require_once __DIR__ . '/whatsapp.php';

const GWN_API_PREFIXO   = '/oapi/v1.0.0';
const GWN_URL_PADRAO    = 'https://www.gwn.cloud';
const GWN_SERVIDORES    = [
    'https://www.gwn.cloud' => 'GWN.Cloud — Américas (www.gwn.cloud)',
    'https://eu.gwn.cloud'  => 'GWN.Cloud — Europa (eu.gwn.cloud)',
];
const GWN_LEITURA_MIN_S = 240;      // intervalo mínimo entre duas leituras gravadas por AP
const GWN_LEITURA_DIAS  = 90;       // histórico de leituras guardado
const GWN_ALERTA_MIN    = 5;        // padrão: minutos offline antes de avisar

// ── Configuração (PARAMETROS, chaves gwn.*) ──────────────────────────────────
function gwnParam(string $chave, string $padrao = ''): string
{
    $st = dbPDO()->prepare('SELECT PAR_VALOR FROM PARAMETROS WHERE PAR_CHAVE = ?');
    $st->execute(['gwn.' . $chave]);
    $v = $st->fetchColumn();
    return $v === false || $v === null ? $padrao : (string) $v;
}

function gwnSalvarParam(string $chave, string $valor): void
{
    dbPDO()->prepare('INSERT INTO PARAMETROS (PAR_CHAVE, PAR_VALOR) VALUES (?, ?) ON DUPLICATE KEY UPDATE PAR_VALOR = VALUES(PAR_VALOR)')
        ->execute(['gwn.' . $chave, $valor]);
}

function gwnConfig(): array
{
    $segredo = gwnParam('secret');
    return [
        'url'            => rtrim(gwnParam('url', GWN_URL_PADRAO) ?: GWN_URL_PADRAO, '/'),
        'app_id'         => gwnParam('app_id'),
        'secret'         => $segredo !== '' ? (dombagDecifrar($segredo) ?? '') : '',
        'alerta_numeros' => gwnParam('alerta_numeros'),
        'alerta_minutos' => max(1, (int) gwnParam('alerta_minutos', (string) GWN_ALERTA_MIN)),
        'alerta_modelo'  => gwnParam('alerta_modelo'),
        'alerta_idioma'  => gwnParam('alerta_idioma', 'pt_BR'),
    ];
}

function gwnConfigurado(): bool
{
    $c = gwnConfig();
    return $c['app_id'] !== '' && $c['secret'] !== '';
}

// ── HTTP ─────────────────────────────────────────────────────────────────────
function gwnHttp(string $url, string $corpo, array $cabecalhos): array
{
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => $corpo,
        CURLOPT_HTTPHEADER     => $cabecalhos,
        CURLOPT_TIMEOUT        => 20,
        CURLOPT_CONNECTTIMEOUT => 8,
    ]);
    $resp   = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $erro   = $resp === false ? curl_error($ch) : '';
    return [$status, is_string($resp) ? $resp : '', $erro];
}

// Token de acesso: guardado criptografado em PARAMETROS até 1 min antes de vencer.
function gwnToken(bool $renovar = false): string
{
    $cfg = gwnConfig();
    if (!$renovar) {
        $exp = (int) gwnParam('token_exp', '0');
        $tok = gwnParam('token');
        if ($tok !== '' && $exp > time() + 60) {
            $tok = dombagDecifrar($tok) ?? '';
            if ($tok !== '') {
                return $tok;
            }
        }
    }
    [$status, $resp, $erro] = gwnHttp(
        $cfg['url'] . '/oauth/token',
        http_build_query(['grant_type' => 'client_credentials', 'client_id' => $cfg['app_id'], 'client_secret' => $cfg['secret']]),
        ['Content-Type: application/x-www-form-urlencoded']
    );
    if ($erro !== '') {
        throw new RuntimeException('Sem conexão com o GWN.Cloud: ' . $erro);
    }
    $json = json_decode($resp, true);
    $tok  = is_array($json) ? (string) ($json['access_token'] ?? $json['data']['access_token'] ?? '') : '';
    if ($tok === '') {
        $msg = is_array($json) ? ($json['error_description'] ?? $json['msg'] ?? $json['error'] ?? '') : '';
        throw new RuntimeException("GWN.Cloud recusou o APP ID / Secret Key (HTTP {$status}" . ($msg !== '' ? ": {$msg}" : '') . ').');
    }
    $validade = (int) ($json['expires_in'] ?? $json['data']['expires_in'] ?? 3600);
    gwnSalvarParam('token', dombagCifrar($tok));
    gwnSalvarParam('token_exp', (string) (time() + max(120, $validade)));
    return $tok;
}

// Chamada assinada a um endpoint da API aberta. Devolve o "data" da resposta.
function gwnChamar(string $endpoint, array $corpo = [], bool $tentarDeNovo = true): array
{
    $cfg   = gwnConfig();
    $token = gwnToken();
    $ts    = (string) (int) round(microtime(true) * 1000);
    $json  = $corpo ? json_encode($corpo, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) : '';

    $semente = '&access_token=' . $token . '&appID=' . $cfg['app_id'] . '&secretKey=' . $cfg['secret'] . '&timestamp=' . $ts . '&';
    if ($json !== '') {
        $semente .= hash('sha256', $json) . '&';
    }
    $query = http_build_query([
        'access_token' => $token,
        'appID'        => $cfg['app_id'],
        'timestamp'    => $ts,
        'signature'    => hash('sha256', $semente),
    ]);

    [$status, $resp, $erro] = gwnHttp($cfg['url'] . GWN_API_PREFIXO . '/' . ltrim($endpoint, '/') . '?' . $query, $json, ['Content-Type: application/json']);
    if ($erro !== '') {
        throw new RuntimeException("Sem conexão com o GWN.Cloud ({$endpoint}): {$erro}");
    }
    $dados = json_decode($resp, true);
    $ret   = is_array($dados) ? (string) ($dados['retCode'] ?? '') : '';
    if ($status === 200 && $ret === '0') {
        return is_array($dados['data'] ?? null) ? $dados['data'] : [];
    }
    // Token vencido ou revogado: renova uma vez e repete
    if ($tentarDeNovo && ($status === 401 || $ret !== '0')) {
        gwnToken(true);
        return gwnChamar($endpoint, $corpo, false);
    }
    $msg = is_array($dados) ? (string) ($dados['msg'] ?? '') : mb_substr($resp, 0, 120);
    throw new RuntimeException("GWN.Cloud recusou {$endpoint} (HTTP {$status}, retCode {$ret}" . ($msg !== '' ? ": {$msg}" : '') . ').');
}

// Percorre todas as páginas de um endpoint de lista (data.result + totalPage).
function gwnListar(string $endpoint, array $corpo, int $porPagina = 100): array
{
    $linhas = [];
    for ($pag = 1; $pag <= 50; $pag++) {
        $data = gwnChamar($endpoint, $corpo + ['pageNum' => $pag, 'pageSize' => $porPagina]);
        $res  = $data['result'] ?? $data['list'] ?? [];
        if (!is_array($res) || !$res) {
            break;
        }
        array_push($linhas, ...array_values($res));
        $totalPag = (int) ($data['totalPage'] ?? $data['pages'] ?? 0);
        if (($totalPag > 0 && $pag >= $totalPag) || ($totalPag === 0 && count($res) < $porPagina)) {
            break;
        }
    }
    return $linhas;
}

// ── Normalização dos campos ──────────────────────────────────────────────────
function gwnCampo(array $linha, array $nomes)
{
    foreach ($nomes as $n) {
        if (array_key_exists($n, $linha) && $linha[$n] !== null && $linha[$n] !== '') {
            return $linha[$n];
        }
    }
    return null;
}

function gwnMac($v): string
{
    $hex = strtoupper(preg_replace('/[^0-9a-fA-F]/', '', (string) $v) ?? '');
    return strlen($hex) === 12 ? implode(':', str_split($hex, 2)) : strtoupper((string) $v);
}

// Bytes a partir de número ou texto com unidade ("77.07 GB").
function gwnBytes($v): ?int
{
    if ($v === null || $v === '') {
        return null;
    }
    if (is_numeric($v)) {
        return (int) round((float) $v);
    }
    if (preg_match('/^\s*([\d.,]+)\s*([KMGT]?)i?B\s*$/i', (string) $v, $m)) {
        $n = (float) str_replace(',', '.', $m[1]);
        $exp = ['' => 0, 'K' => 1, 'M' => 2, 'G' => 3, 'T' => 4][strtoupper($m[2])];
        return (int) round($n * (1024 ** $exp));
    }
    return null;
}

// Segundos a partir de número (s ou ms) ou texto "1d 3h48m".
function gwnSegundos($v): ?int
{
    if ($v === null || $v === '') {
        return null;
    }
    if (is_numeric($v)) {
        $n = (int) $v;
        return $n > 100 * 365 * 86400 ? intdiv($n, 1000) : $n;
    }
    if (preg_match_all('/(\d+)\s*([dhms])/i', (string) $v, $m, PREG_SET_ORDER)) {
        $mult = ['d' => 86400, 'h' => 3600, 'm' => 60, 's' => 1];
        return array_sum(array_map(fn ($p) => (int) $p[1] * $mult[strtolower($p[2])], $m));
    }
    return null;
}

function gwnNormalizarAp(array $r, string $rede): array
{
    $status = gwnCampo($r, ['status', 'online', 'state', 'onlineStatus']);
    $online = $status === true || in_array(strtolower((string) $status), ['1', 'true', 'online', 'up', 'connected'], true);
    $tx = gwnBytes(gwnCampo($r, ['txBytes', 'upload', 'uploadBytes', 'tx']));
    $rx = gwnBytes(gwnCampo($r, ['rxBytes', 'download', 'downloadBytes', 'rx']));
    return [
        'mac'      => gwnMac(gwnCampo($r, ['mac', 'apMac', 'deviceMac']) ?? ''),
        'id'       => (string) (gwnCampo($r, ['id', 'apId', 'deviceId']) ?? ''),
        'nome'     => mb_substr(trim((string) (gwnCampo($r, ['name', 'apName', 'deviceName']) ?? '')), 0, 100),
        'rede'     => $rede,
        'modelo'   => mb_substr((string) (gwnCampo($r, ['model', 'deviceModel', 'productModel', 'apType', 'type']) ?? ''), 0, 50),
        'ip'       => mb_substr((string) (gwnCampo($r, ['ipv4', 'ip', 'ipAddress', 'ipAddr']) ?? ''), 0, 45),
        'firmware' => mb_substr((string) (gwnCampo($r, ['versionFirmware', 'firmware', 'firmwareVersion', 'version']) ?? ''), 0, 50),
        'online'   => $online,
        'uptime'   => $online ? gwnSegundos(gwnCampo($r, ['upTime', 'uptime', 'runTime'])) : null,
        'clientes' => gwnCampo($r, ['clients', 'clientCount', 'clientNum', 'staNum', 'clientsCount']),
        'tx'       => $tx,
        'rx'       => $rx,
        'uso_hoje' => gwnBytes(gwnCampo($r, ['usage', 'todayUsage', 'todayTraffic', 'traffic', 'totalBytes'])),
    ];
}

function gwnNormalizarCliente(array $r): array
{
    $ssid = (string) (gwnCampo($r, ['ssid', 'ssidName']) ?? '');
    $rssi = gwnCampo($r, ['rssi', 'signal']);
    return [
        'mac'      => gwnMac(gwnCampo($r, ['clientId', 'mac', 'clientMac']) ?? ''),
        'nome'     => mb_substr(trim((string) (gwnCampo($r, ['name', 'clientName', 'dhcpHostname', 'hostname', 'hostName']) ?? '')), 0, 60),
        'ip'       => (string) (gwnCampo($r, ['ipv4', 'ip', 'ipAddress']) ?? ''),
        'ap'       => (string) (gwnCampo($r, ['apId', 'apMac']) ?? ''),
        'ap_nome'  => (string) (gwnCampo($r, ['apName']) ?? ''),
        'ssid'     => $ssid,
        'rssi'     => is_numeric($rssi) ? (int) $rssi : null,
        'canal'    => (string) (gwnCampo($r, ['channelClassStr', 'channel']) ?? ''),
        'bytes'    => (gwnBytes(gwnCampo($r, ['txBytes'])) ?? 0) + (gwnBytes(gwnCampo($r, ['rxBytes'])) ?? 0),
        'conectado'=> gwnSegundos(gwnCampo($r, ['assocSecond', 'onlineTime', 'duration'])),
        'cabo'     => $ssid === '' && $rssi === null,
    ];
}

// ── Coleta ───────────────────────────────────────────────────────────────────
// Lê redes, APs e clientes conectados. Devolve também a 1ª linha bruta de cada
// lista para o Diagnóstico da tela.
function gwnColetar(): array
{
    $aps = [];
    $clientes = [];
    $bruto = ['rede' => null, 'ap' => null, 'cliente' => null];

    $redes = gwnListar('network/list', ['type' => 'asc', 'order' => 'id', 'search' => '']);
    $bruto['rede'] = $redes[0] ?? null;
    foreach ($redes as $rede) {
        $rid   = $rede['id'] ?? $rede['networkId'] ?? null;
        $rnome = (string) ($rede['networkName'] ?? $rede['name'] ?? '');
        if ($rid === null) {
            continue;
        }
        $linhas = gwnListar('ap/list', ['networkId' => $rid]);
        $bruto['ap'] ??= $linhas[0] ?? null;
        foreach ($linhas as $l) {
            $ap = gwnNormalizarAp($l, $rnome);
            if ($ap['mac'] !== '') {
                $aps[$ap['mac']] = $ap;
            }
        }
        try {
            $cl = gwnListar('client/list', ['networkId' => $rid, 'untilNow' => 0, 'filter' => ['ssidId' => 'all_client']]);
        } catch (RuntimeException $e) {
            $cl = gwnListar('client/list', ['networkId' => $rid, 'untilNow' => 0]);   // filtro não aceito
        }
        $bruto['cliente'] ??= $cl[0] ?? null;
        foreach ($cl as $l) {
            $clientes[] = gwnNormalizarCliente($l);
        }
    }

    // Liga cada cliente ao AP (por MAC/id ou nome) e conta, se a lista de APs não trouxer
    $porNome = [];
    $porId   = [];
    foreach ($aps as $mac => $ap) {
        $porNome[mb_strtolower($ap['nome'])] = $mac;
        if ($ap['id'] !== '') {
            $porId[$ap['id']] = $mac;
        }
    }
    $conta = [];
    foreach ($clientes as &$c) {
        $mac = null;
        if ($c['ap'] !== '') {
            $m = gwnMac($c['ap']);
            $mac = isset($aps[$m]) ? $m : ($porId[$c['ap']] ?? null);
        }
        $mac ??= $porNome[mb_strtolower($c['ap_nome'])] ?? null;
        $c['ap_mac'] = $mac;
        if ($mac !== null) {
            $c['ap_nome'] = $aps[$mac]['nome'] ?: $c['ap_nome'];
            $conta[$mac] = ($conta[$mac] ?? 0) + 1;
        }
    }
    unset($c);
    foreach ($aps as $mac => &$ap) {
        $ap['clientes'] = is_numeric($ap['clientes']) ? (int) $ap['clientes'] : ($conta[$mac] ?? 0);
        if ($ap['tx'] === null && $ap['rx'] === null) {
            $soma = 0;
            foreach ($clientes as $c) {
                if ($c['ap_mac'] === $mac) {
                    $soma += $c['bytes'];
                }
            }
            $ap['bytes'] = $soma;          // tráfego da sessão dos clientes conectados
        } else {
            $ap['bytes'] = (int) $ap['tx'] + (int) $ap['rx'];
        }
    }
    unset($ap);

    usort($clientes, fn ($a, $b) => [$a['ap_nome'], $a['nome']] <=> [$b['ap_nome'], $b['nome']]);
    return ['aps' => array_values($aps), 'clientes' => $clientes, 'bruto' => $bruto];
}

// ── Gravação, quedas e alertas ───────────────────────────────────────────────
function gwnRegistrar(array $coleta): void
{
    $pdo   = dbPDO();
    $agora = date('Y-m-d H:i:s');
    $ant   = [];
    foreach ($pdo->query('SELECT * FROM GWN_AP')->fetchAll() as $r) {
        $ant[$r['GAP_MAC']] = $r;
    }
    $ultLeitura = [];
    foreach ($pdo->query('SELECT GAL_MAC, MAX(GAL_DATA_HORA) D FROM GWN_AP_LEITURA GROUP BY GAL_MAC')->fetchAll() as $r) {
        $ultLeitura[$r['GAL_MAC']] = strtotime($r['D']);
    }

    $upsert = $pdo->prepare('
        INSERT INTO GWN_AP (GAP_MAC, GAP_NOME, GAP_REDE, GAP_MODELO, GAP_IP, GAP_FIRMWARE, GAP_ONLINE, GAP_STATUS_DESDE,
                            GAP_ULTIMO_ONLINE, GAP_UPTIME, GAP_CLIENTES, GAP_TX, GAP_RX, GAP_USO_HOJE, GAP_ATUALIZADO_EM)
        VALUES (:mac, :nome, :rede, :modelo, :ip, :fw, :online, :desde, :ultimo, :uptime, :cli, :tx, :rx, :uso, :agora)
        ON DUPLICATE KEY UPDATE GAP_NOME = VALUES(GAP_NOME), GAP_REDE = VALUES(GAP_REDE), GAP_MODELO = VALUES(GAP_MODELO),
            GAP_IP = IF(VALUES(GAP_IP) = \'\', GAP_IP, VALUES(GAP_IP)), GAP_FIRMWARE = VALUES(GAP_FIRMWARE),
            GAP_ONLINE = VALUES(GAP_ONLINE), GAP_STATUS_DESDE = VALUES(GAP_STATUS_DESDE), GAP_ULTIMO_ONLINE = VALUES(GAP_ULTIMO_ONLINE),
            GAP_UPTIME = VALUES(GAP_UPTIME), GAP_CLIENTES = VALUES(GAP_CLIENTES), GAP_TX = VALUES(GAP_TX), GAP_RX = VALUES(GAP_RX),
            GAP_USO_HOJE = VALUES(GAP_USO_HOJE), GAP_ATUALIZADO_EM = VALUES(GAP_ATUALIZADO_EM)');
    $leitura = $pdo->prepare('INSERT INTO GWN_AP_LEITURA (GAL_MAC, GAL_DATA_HORA, GAL_ONLINE, GAL_CLIENTES, GAL_BYTES) VALUES (?, ?, ?, ?, ?)');
    $abreQueda  = $pdo->prepare('INSERT INTO GWN_AP_EVENTO (GAE_MAC, GAE_NOME, GAE_INICIO) VALUES (?, ?, ?)');
    $fechaQueda = $pdo->prepare('UPDATE GWN_AP_EVENTO SET GAE_FIM = ? WHERE GAE_MAC = ? AND GAE_FIM IS NULL');

    foreach ($coleta['aps'] as $ap) {
        $mac = $ap['mac'];
        $p   = $ant[$mac] ?? null;
        $mudou = $p === null || (bool) $p['GAP_ONLINE'] !== $ap['online'];
        $desde = $mudou ? $agora : ($p['GAP_STATUS_DESDE'] ?? $agora);
        // Primeira leitura de um AP já ligado: o "online desde" vem do uptime
        if ($p === null && $ap['online'] && $ap['uptime']) {
            $desde = date('Y-m-d H:i:s', time() - $ap['uptime']);
        }
        $upsert->execute([
            ':mac' => $mac, ':nome' => $ap['nome'], ':rede' => $ap['rede'], ':modelo' => $ap['modelo'], ':ip' => $ap['ip'],
            ':fw' => $ap['firmware'], ':online' => (int) $ap['online'], ':desde' => $desde,
            ':ultimo' => $ap['online'] ? $agora : ($p['GAP_ULTIMO_ONLINE'] ?? null),
            ':uptime' => $ap['uptime'], ':cli' => $ap['online'] ? $ap['clientes'] : 0,
            ':tx' => $ap['tx'], ':rx' => $ap['rx'], ':uso' => $ap['uso_hoje'], ':agora' => $agora,
        ]);
        if ($mudou && !$ap['online']) {
            $abreQueda->execute([$mac, $ap['nome'] ?: $mac, $agora]);
        } elseif ($mudou && $p !== null && $ap['online']) {
            $fechaQueda->execute([$agora, $mac]);
        }
        if ($mudou || time() - ($ultLeitura[$mac] ?? 0) >= GWN_LEITURA_MIN_S) {
            $leitura->execute([$mac, $agora, (int) $ap['online'], $ap['online'] ? $ap['clientes'] : 0, $ap['bytes']]);
        }
    }

    gwnSalvarParam('coleta_em', $agora);
    gwnSalvarParam('ultimo_erro', '');
    gwnSalvarParam('clientes', json_encode($coleta['clientes'], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE) ?: '[]');
    gwnSalvarParam('diagnostico', json_encode($coleta['bruto'], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_INVALID_UTF8_SUBSTITUTE) ?: '{}');

    // Limpeza do histórico (de vez em quando)
    if (random_int(1, 50) === 1) {
        $pdo->prepare('DELETE FROM GWN_AP_LEITURA WHERE GAL_DATA_HORA < ?')->execute([date('Y-m-d H:i:s', strtotime('-' . GWN_LEITURA_DIAS . ' days'))]);
    }

    gwnEnviarAlertas();
}

// Queda: avisa quando o AP está offline há pelo menos N minutos.
// Volta: avisa só se a queda tinha sido avisada.
function gwnEnviarAlertas(): void
{
    $cfg      = gwnConfig();
    $numeros  = array_filter(array_map('trim', preg_split('/[,;\s]+/', $cfg['alerta_numeros']) ?: []));
    if (!$numeros) {
        return;
    }
    $pdo = dbPDO();
    $envia = function (string $texto) use ($numeros, $cfg): string {
        $erros = [];
        foreach ($numeros as $n) {
            $e = waEnviarAviso($n, $texto, $cfg['alerta_modelo'], $cfg['alerta_idioma']);
            if ($e !== '') {
                $erros[] = $n . ': ' . $e;
            }
        }
        return mb_substr(implode(' | ', $erros), 0, 255);
    };

    $st = $pdo->prepare('SELECT E.*, A.GAP_IP FROM GWN_AP_EVENTO E LEFT JOIN GWN_AP A ON A.GAP_MAC = E.GAE_MAC
                          WHERE E.GAE_FIM IS NULL AND E.GAE_ALERTA_QUEDA = 0 AND E.GAE_INICIO <= ?');
    $st->execute([date('Y-m-d H:i:s', time() - $cfg['alerta_minutos'] * 60)]);
    foreach ($st->fetchAll() as $ev) {
        $min   = (int) floor((time() - strtotime($ev['GAE_INICIO'])) / 60);
        $texto = "⚠️ Access point {$ev['GAE_NOME']}" . ($ev['GAP_IP'] ? " ({$ev['GAP_IP']})" : '')
               . ' está OFFLINE desde ' . date('H:i', strtotime($ev['GAE_INICIO'])) . " (há {$min} min). — Sistema Dombag";
        $erro = $envia($texto);
        $pdo->prepare('UPDATE GWN_AP_EVENTO SET GAE_ALERTA_QUEDA = 1, GAE_ALERTA_ERRO = ? WHERE GAE_CODIGO = ?')->execute([$erro, $ev['GAE_CODIGO']]);
    }

    $st = $pdo->prepare('SELECT * FROM GWN_AP_EVENTO WHERE GAE_FIM IS NOT NULL AND GAE_ALERTA_QUEDA = 1 AND GAE_ALERTA_VOLTA = 0
                          AND GAE_FIM >= ?');
    $st->execute([date('Y-m-d H:i:s', time() - 86400)]);
    foreach ($st->fetchAll() as $ev) {
        $texto = "✅ Access point {$ev['GAE_NOME']} voltou às " . date('H:i', strtotime($ev['GAE_FIM']))
               . ' (ficou ' . gwnDuracao(strtotime($ev['GAE_FIM']) - strtotime($ev['GAE_INICIO'])) . ' fora). — Sistema Dombag';
        $erro = $envia($texto);
        $pdo->prepare('UPDATE GWN_AP_EVENTO SET GAE_ALERTA_VOLTA = 1, GAE_ALERTA_ERRO = TRIM(BOTH \' | \' FROM CONCAT(GAE_ALERTA_ERRO, \' | \', ?)) WHERE GAE_CODIGO = ?')
            ->execute([$erro, $ev['GAE_CODIGO']]);
    }
}

// Coleta + grava, com trava para não rodar duas ao mesmo tempo.
// Devolve '' se deu certo ou a mensagem de erro (também gravada em gwn.ultimo_erro).
function gwnMonitorar(): string
{
    if (!gwnConfigurado()) {
        return 'Informe o APP ID e a Secret Key do GWN.Cloud.';
    }
    $pdo = dbPDO();
    if ((int) $pdo->query("SELECT GET_LOCK('dombag_gwn_coleta', 0)")->fetchColumn() !== 1) {
        return '';   // outra coleta em andamento
    }
    try {
        gwnRegistrar(gwnColetar());
        return '';
    } catch (Throwable $e) {
        error_log('[GWN] ' . $e->getMessage());
        gwnSalvarParam('ultimo_erro', date('d/m/Y H:i') . ' — ' . mb_substr($e->getMessage(), 0, 400));
        return $e->getMessage();
    } finally {
        $pdo->query("SELECT RELEASE_LOCK('dombag_gwn_coleta')");
    }
}

// ── Formatação ───────────────────────────────────────────────────────────────
function gwnDuracao(?int $s): string
{
    if ($s === null || $s < 0) {
        return '—';
    }
    if ($s < 60) {
        return $s . 's';
    }
    $d = intdiv($s, 86400);
    $h = intdiv($s % 86400, 3600);
    $m = intdiv($s % 3600, 60);
    return $d > 0 ? "{$d}d {$h}h" : ($h > 0 ? "{$h}h{$m}m" : "{$m} min");
}

function gwnTamanho(?int $b): string
{
    if ($b === null) {
        return '—';
    }
    $u = ['B', 'KB', 'MB', 'GB', 'TB'];
    $i = 0;
    $v = (float) $b;
    while ($v >= 1024 && $i < 4) {
        $v /= 1024;
        $i++;
    }
    return number_format($v, $i >= 2 ? 2 : 0, ',', '.') . ' ' . $u[$i];
}

// Tráfego do dia por AP somando os aumentos entre leituras (contador zerado
// conta o valor novo inteiro). Usado quando a API não traz o uso do dia.
function gwnUsoPorDia(string $desde): array
{
    $st = dbPDO()->prepare('SELECT GAL_MAC, GAL_DATA_HORA, GAL_BYTES FROM GWN_AP_LEITURA
                             WHERE GAL_DATA_HORA >= ? AND GAL_BYTES IS NOT NULL ORDER BY GAL_MAC, GAL_DATA_HORA');
    $st->execute([$desde]);
    $uso = [];
    $ant = [];
    foreach ($st->fetchAll() as $r) {
        $mac = $r['GAL_MAC'];
        $dia = substr($r['GAL_DATA_HORA'], 0, 10);
        $b   = (int) $r['GAL_BYTES'];
        if (isset($ant[$mac])) {
            $uso[$mac][$dia] = ($uso[$mac][$dia] ?? 0) + ($b >= $ant[$mac] ? $b - $ant[$mac] : $b);
        }
        $ant[$mac] = $b;
    }
    return $uso;
}
