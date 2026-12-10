<?php
require_once $_SERVER['DOCUMENT_ROOT'] . '/config/config.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/modules/login/auth.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/shared/app_icone.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/modules/dashboard/dashboard_widgets.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/shared/whatsapp.php';

// ══════════════════════════════════════════════════════════════════════════════
//  DOMBAG — Parâmetros do Sistema
//  Tela aberta a todos. A aba Aplicativo (ícone do app, por usuário) é de
//  qualquer um; Integrações, Aparência (tema global), Assistente IA e WhatsApp têm
//  credenciais ou afetam todos, por isso ficam só para administradores.
//  Avisos: cada um liga ou desliga o próprio aviso de defeitos do Dashboard
//  (quem tem acesso ao Relatório de Defeitos); o admin define a regra de todos.
// ══════════════════════════════════════════════════════════════════════════════

$pdo = dbPDO();
$msg = '';
$msg_tipo = '';

// ── Schema ────────────────────────────────────────────────────────────────────
$pdo->exec("
    CREATE TABLE IF NOT EXISTS PARAMETROS (
        PAR_CHAVE   VARCHAR(100) NOT NULL PRIMARY KEY,
        PAR_VALOR   TEXT         NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
");

// ── Helper ────────────────────────────────────────────────────────────────────
function getParam(PDO $pdo, string $chave, string $default = ''): string
{
    $st = $pdo->prepare('SELECT PAR_VALOR FROM PARAMETROS WHERE PAR_CHAVE = :k');
    $st->execute([':k' => $chave]);
    $v = $st->fetchColumn();
    return $v !== false ? (string)$v : $default;
}

function setParam(PDO $pdo, string $chave, string $valor): void
{
    $pdo->prepare('
        INSERT INTO PARAMETROS (PAR_CHAVE, PAR_VALOR) VALUES (:k, :v)
        ON DUPLICATE KEY UPDATE PAR_VALOR = :v2
    ')->execute([':k' => $chave, ':v' => $valor, ':v2' => $valor]);
}

// ── Quem é administrador ─────────────────────────────────────────────────────
$st = $pdo->prepare('SELECT USU_ADMIN FROM USUARIOS WHERE USU_CODIGO = ?');
$st->execute([usuCodigo()]);
$ehAdmin = !empty($st->fetchColumn());
// Aviso de defeitos do próprio usuário (mesma escolha da tela Widgets)
$avMeuPermitido = dashAvisoDefeitosPermitido(usuCodigo());
$avMinhaRegra   = dashAvisoRegra(usuCodigo());
$abasPermitidas = $ehAdmin ? ['integracoes', 'aparencia', 'ia', 'whatsapp', 'avisos', 'aplicativo']
                           : array_merge($avMeuPermitido ? ['avisos'] : [], ['aplicativo']);
if (empty($_SESSION['par_csrf'])) {
    $_SESSION['par_csrf'] = bin2hex(random_bytes(32));
}
$ia_erros = [];

// Teste de conexão com o provedor (AJAX, só admin)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['aba'] ?? '') === 'ia_testar') {
    header('Content-Type: application/json; charset=utf-8');
    if (!$ehAdmin || !hash_equals($_SESSION['par_csrf'], (string) ($_POST['csrf'] ?? ''))) {
        http_response_code(403);
        echo json_encode(['ok' => false, 'msg' => 'Sem permissão.']);
        exit;
    }
    echo json_encode(iaTestarConexao(), JSON_UNESCAPED_UNICODE);
    exit;
}
// Teste da WhatsApp Cloud API com a configuração salva (AJAX, só admin)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['aba'] ?? '') === 'wa_testar') {
    header('Content-Type: application/json; charset=utf-8');
    if (!$ehAdmin || !hash_equals($_SESSION['par_csrf'], (string) ($_POST['csrf'] ?? ''))) {
        http_response_code(403);
        echo json_encode(['ok' => false, 'msg' => 'Sem permissão.']);
        exit;
    }
    echo json_encode(waTestarConexao(), JSON_UNESCAPED_UNICODE);
    exit;
}

// Consulta só os metadados do modelo configurado (não envia dados da empresa).
function iaTestarConexao(): array
{
    $gemini = (dombagConfig('CHAT_PROVEDOR') ?: (dombagConfig('GEMINI_API_KEY') ? 'gemini' : 'anthropic')) === 'gemini';
    $chave  = dombagConfig($gemini ? 'GEMINI_API_KEY' : 'ANTHROPIC_API_KEY');
    $modelo = $gemini ? dombagConfig('GEMINI_MODEL', 'gemini-3.5-flash-lite') : dombagConfig('CLAUDE_MODEL', 'claude-sonnet-5-5');
    if (!$chave) {
        return ['ok' => false, 'msg' => 'Nenhuma chave configurada para o provedor ' . ($gemini ? 'Gemini' : 'Claude') . '.'];
    }
    $ch = curl_init($gemini
        ? 'https://generativelanguage.googleapis.com/v1beta/models/' . rawurlencode($modelo)
        : 'https://api.anthropic.com/v1/models/' . rawurlencode($modelo));
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15, CURLOPT_CONNECTTIMEOUT => 8,
        CURLOPT_HTTPHEADER => $gemini ? ['x-goog-api-key: ' . $chave] : ['x-api-key: ' . $chave, 'anthropic-version: 2023-06-01'],
    ]);
    $corpo  = curl_exec($ch);
    $codigo = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $erro   = curl_error($ch);
    curl_close($ch);
    if ($corpo === false) {
        return ['ok' => false, 'msg' => 'Sem conexão com o provedor: ' . $erro];
    }
    return match (true) {
        $codigo === 200            => ['ok' => true,  'msg' => 'Conectado. Modelo ' . $modelo . ' disponível para esta chave.'],
        in_array($codigo, [401, 403], true) || ($codigo === 400 && str_contains((string) $corpo, 'API_KEY')) => ['ok' => false, 'msg' => 'Chave recusada pelo provedor (inválida ou sem permissão).'],
        $codigo === 404            => ['ok' => false, 'msg' => 'A chave funciona, mas o modelo "' . $modelo . '" não existe ou não está liberado.'],
        $codigo === 429            => ['ok' => false, 'msg' => 'Chave válida, mas a cota está esgotada no momento.'],
        default                    => ['ok' => false, 'msg' => "O provedor respondeu HTTP {$codigo}."],
    };
}

// ── POST ──────────────────────────────────────────────────────────────────────
//  Todas as abas exigem o token CSRF. Sucesso → redireciona (PRG), pra que
//  atualizar a página (F5) não reenvie o formulário. Erro → mostra na hora.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $aba = (string) ($_POST['aba'] ?? 'aplicativo');

    if (!hash_equals($_SESSION['par_csrf'], (string) ($_POST['csrf'] ?? ''))) {
        $ia_erros[] = 'Sua sessão expirou. Recarregue a página e tente de novo.';
    } elseif (!in_array($aba, $abasPermitidas, true)) {
        http_response_code(403);
        exit('Sem permissão.');
    } else {
        try {
            if ($aba === 'aplicativo') {
                $icone = (string) ($_POST['icone'] ?? '');
                if (!isset(APP_ICONES[$icone])) {
                    $ia_erros[] = 'Ícone inválido.';
                } else {
                    $pdo->prepare('UPDATE USUARIOS SET USU_ICONE_APP = :i WHERE USU_CODIGO = :c')
                        ->execute([':i' => $icone, ':c' => usuCodigo()]);
                    $_SESSION['app_icone'] = $icone;
                    appIconeCookie($icone);
                }
            } elseif ($aba === 'ia') {
                // Valida tudo antes de gravar qualquer coisa.
                $novos = [];
                foreach (DOMBAG_CONFIG_IA as $k => $d) {
                    $v = (string) ($_POST['ia'][$k] ?? '');
                    if ($d['tipo'] === 'segredo') {
                        if (!empty($_POST['ia_limpar'][$k])) {
                            $novos[$k] = '';
                        }
                        if (trim($v) === '') {
                            continue;                            // em branco = mantém a chave atual
                        }
                    }
                    [$norm, $erro] = dombagConfigValidar($k, $v);
                    if ($erro) {
                        $ia_erros[] = $erro;
                    } else {
                        $novos[$k] = $norm;
                    }
                }
                if (!$ia_erros) {
                    foreach ($novos as $k => $v) {
                        dombagConfigSalvar($k, $v);
                    }
                    // Confere se as chaves gravadas voltam legíveis (criptografia ok)
                    $lidas = dombagConfigTela(true);
                    foreach ($novos as $k => $v) {
                        if (DOMBAG_CONFIG_IA[$k]['tipo'] === 'segredo' && $v !== '' && ($lidas[$k] ?? '') !== $v) {
                            $ia_erros[] = 'A chave "' . DOMBAG_CONFIG_IA[$k]['rotulo'] . '" foi gravada, mas não pôde ser lida de volta.';
                        }
                    }
                }
            } elseif ($aba === 'integracoes') {
                // Credenciais: em branco mantém a atual; "remover" apaga.
                foreach (['trello_key' => 'trello_api_key', 'trello_token' => 'trello_token'] as $campo => $chave) {
                    $v = trim((string) ($_POST[$campo] ?? ''));
                    if (!empty($_POST['limpar'][$campo])) {
                        setParam($pdo, $chave, '');
                    } elseif ($v !== '') {
                        setParam($pdo, $chave, $v);
                    }
                }
                setParam($pdo, 'trello_default_board', trim((string) ($_POST['trello_default_board'] ?? '')));
            } elseif ($aba === 'whatsapp') {
                // Token: em branco mantém, "remover" apaga. IDs: em branco usa o arquivo.
                $tokenNovo = preg_replace('/\s+/', '', (string) ($_POST['wa_token'] ?? '')) ?? '';
                $ids = [];
                foreach (['wa_phone_number_id' => 'wa.phone_number_id', 'wa_waba_id' => 'wa.waba_id'] as $campo => $chave) {
                    $v = trim((string) ($_POST[$campo] ?? ''));
                    if ($v !== '' && !preg_match('/^\d{5,25}$/', $v)) {
                        $ia_erros[] = 'O ' . ($campo === 'wa_waba_id' ? 'ID da conta do WhatsApp Business' : 'ID do número de telefone') . ' tem só números.';
                    }
                    $ids[$chave] = $v;
                }
                if ($tokenNovo !== '' && !preg_match('/^[A-Za-z0-9_\-.|]{40,1000}$/', $tokenNovo)) {
                    $ia_erros[] = 'O token não parece um token da Meta (começa com EAA e tem mais de 100 caracteres).';
                }
                if (!$ia_erros) {
                    foreach ($ids as $chave => $v) {
                        setParam($pdo, $chave, $v);
                    }
                    if (!empty($_POST['wa_limpar_token'])) {
                        setParam($pdo, 'wa.token', '');
                    }
                    if ($tokenNovo !== '') {
                        setParam($pdo, 'wa.token', dombagCifrar($tokenNovo));
                        if ((waConfigTela()['WA_TOKEN'] ?? null) !== $tokenNovo) {
                            $ia_erros[] = 'O token foi gravado, mas não pôde ser lido de volta.';
                        }
                    }
                }
            } elseif ($aba === 'avisos') {
                // O próprio aviso: só quando a regra deixa a pessoa escolher
                if (!empty($_POST['aviso_meu_form']) && $avMeuPermitido && $avMinhaRegra === 'escolhe') {
                    dashSalvarAvisoPreferencia(usuCodigo(), ($_POST['aviso_meu'] ?? '') === '1');
                }
            }
            if ($aba === 'avisos' && $ehAdmin) {
                // Regra do aviso de defeitos por usuário (escolhe / sempre / nunca)
                $validos = array_map('intval', $pdo->query('SELECT USU_CODIGO FROM USUARIOS')->fetchAll(PDO::FETCH_COLUMN));
                foreach ((array) ($_POST['aviso_regra'] ?? []) as $cod => $regra) {
                    if (in_array((int) $cod, $validos, true) && isset(DASH_AVISO_REGRAS[$regra])) {
                        dashSalvarAvisoRegra((int) $cod, (string) $regra);
                    }
                }
            } elseif ($aba === 'aparencia') {
                $tema = in_array($_POST['tema'] ?? '', ['claro', 'escuro'], true) ? $_POST['tema'] : 'escuro';
                setParam($pdo, 'tema_sistema', $tema);
            }
        } catch (Throwable $e) {
            error_log('[PARAMETROS] ' . $e->getMessage());
            $ia_erros[] = 'Erro ao salvar: ' . $e->getMessage();
        }
    }

    if (!$ia_erros) {
        $_SESSION['par_flash'] = 'Parâmetros salvos com sucesso.';
        header('Location: ' . strtok($_SERVER['REQUEST_URI'], '?') . '?aba=' . rawurlencode($aba));
        exit;
    }
    $msg      = 'Nada foi salvo. ' . htmlspecialchars(implode(' ', $ia_erros));
    $msg_tipo = 'err';
} elseif (!empty($_SESSION['par_flash'])) {
    $msg      = htmlspecialchars($_SESSION['par_flash']);
    $msg_tipo = 'ok';
    unset($_SESSION['par_flash']);
}

// ── Leitura atual ─────────────────────────────────────────────────────────────
// Credenciais só são lidas para administrador (nunca chegam ao HTML de outros).
$trello_key           = $ehAdmin ? getParam($pdo, 'trello_api_key') : '';
$trello_token         = $ehAdmin ? getParam($pdo, 'trello_token') : '';
$trello_default_board = $ehAdmin ? getParam($pdo, 'trello_default_board') : '';
// Mesmo padrão do resto do sistema (dombagTema): sem parâmetro salvo = escuro
$tema                 = getParam($pdo, 'tema_sistema', 'escuro');
$icone_atual          = appIconeAtual();
appIconeCookie($icone_atual);

// Aba Avisos: usuários ativos com a regra atual e se têm acesso ao Relatório de Defeitos
$avisoUsuarios = [];
if ($ehAdmin) {
    try {
        $avisoUsuarios = $pdo->query("
            SELECT U.USU_CODIGO, U.USU_NOME, U.USU_LOGIN, COALESCE(G.GRU_DESCRICAO, G.GRU_NOME) AS GRUPO
              FROM USUARIOS U
              LEFT JOIN GRUPO_USUARIO G ON G.GRU_CODIGO = U.GRU_CODIGO
             WHERE COALESCE(U.USU_ATIVO, 1) = 1
             ORDER BY U.USU_NOME
        ")->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable) {}
}

$aba_ativa  = $_POST['aba'] ?? ($_GET['aba'] ?? $abasPermitidas[0]);
if (!in_array($aba_ativa, $abasPermitidas, true)) $aba_ativa = $abasPermitidas[0];
?>
<!DOCTYPE html>
<html lang="pt-br" data-theme="<?= htmlspecialchars(dombagTema()) ?>">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Parâmetros | DOMBAG</title>
<link rel="stylesheet" href="/public/css/unified_admin.css?v=20261210">
<?php require_once $_SERVER['DOCUMENT_ROOT'] . '/shared/app_icone.php'; appHeadTags(); ?>
<style>
/* O .content geral não rola (feito para telas com tabela de rolagem própria);
   aqui as abas podem passar da altura da tela (ex.: lista de usuários em Avisos). */
.content { overflow-y: auto; }
.content > * { flex-shrink: 0; }

/* ── Abas ─────────────────────────────────────────────────────────────────── */
.tabs-bar {
  display: flex;
  gap: 2px;
  border-bottom: 1px solid var(--border);
  margin-bottom: 20px;
}
.tab-btn {
  display: flex;
  align-items: center;
  gap: 7px;
  padding: 10px 18px;
  font-size: 13px;
  font-weight: 600;
  color: var(--text-muted);
  background: none;
  border: none;
  border-bottom: 2px solid transparent;
  cursor: pointer;
  transition: color .15s, border-color .15s;
  margin-bottom: -1px;
  font-family: inherit;
}
.tab-btn:hover { color: var(--text-primary); }
.tab-btn.active {
  color: var(--blue-light);
  border-bottom-color: #0cb7f2;
}
.tab-pane { display: none; }
.tab-pane.active { display: block; }

/* ── API Key ──────────────────────────────────────────────────────────────── */
.api-key-wrap {
  position: relative;
  display: flex;
  align-items: center;
}
.api-key-wrap input {
  padding-right: 42px !important;
  font-family: 'Courier New', monospace;
  font-size: 12px;
  letter-spacing: .04em;
}
.btn-toggle-vis {
  position: absolute;
  right: 10px;
  background: none;
  border: none;
  cursor: pointer;
  color: var(--text-muted);
  padding: 4px;
  display: flex;
  align-items: center;
  transition: color .15s;
}
.btn-toggle-vis:hover { color: var(--text-primary); }

/* ── Toggle de tema ───────────────────────────────────────────────────────── */
.theme-toggle {
  display: flex;
  gap: 10px;
  margin-top: 4px;
  max-width: 420px;
}
.theme-opt {
  flex: 1;
  display: flex;
  align-items: center;
  gap: 10px;
  padding: 12px 16px;
  border-radius: 10px;
  border: 1.5px solid var(--border);
  cursor: pointer;
  transition: border-color .15s, background .15s;
  background: transparent;
}
.theme-opt:has(input:checked) {
  border-color: #0cb7f2;
  background: rgba(12,183,242,.08);
}
.theme-opt input[type=radio] {
  accent-color: #0cb7f2;
  width: 16px;
  height: 16px;
  flex-shrink: 0;
}
.theme-opt-icon {
  width: 32px;
  height: 32px;
  border-radius: 8px;
  display: flex;
  align-items: center;
  justify-content: center;
  flex-shrink: 0;
}
.theme-opt-icon.light { background: rgba(255,255,255,.12); }
.theme-opt-icon.dark  { background: rgba(0,0,0,.25); }
.theme-opt-label { font-size: 13px; font-weight: 600; }
.theme-opt-sub   { font-size: 11px; color: var(--text-muted); margin-top: 1px; }

@media (max-width: 768px) {
  .theme-toggle { flex-direction: column; max-width: 100%; }
  .api-key-wrap input { font-size: 11px; }
}
@media (max-width: 480px) {
  .tab-btn { font-size: 11px; padding: 7px 10px; gap: 5px; }
  .tab-btn svg { width: 14px; height: 14px; }
}
/* ── Aba Avisos ── */
.av-intro { font-size: 12.5px; color: var(--text-muted); margin-bottom: 14px; max-width: 820px; line-height: 1.6; }
.av-intro b { color: var(--text-primary); }
.av-todos { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; margin-bottom: 12px; font-size: 12.5px; color: var(--text-muted); }
.av-todos select { width: auto; min-width: 190px; }
.av-tabela { width: 100%; max-width: 900px; border-collapse: collapse; font-size: 13px; }
.av-tabela th { text-align: left; font-size: 10.5px; text-transform: uppercase; letter-spacing: .05em; color: var(--text-muted); font-weight: 700; padding: 8px 10px; border-bottom: 1px solid var(--border); }
.av-tabela td { padding: 8px 10px; border-bottom: 1px solid var(--border); vertical-align: middle; }
.av-tabela td select { width: 100%; min-width: 170px; }
.av-nome { font-weight: 600; color: var(--text-primary); }
.av-sub { font-size: 11px; color: var(--text-muted); margin-top: 1px; }
.av-sem { font-size: 11px; color: var(--amber); }
.av-ok { font-size: 11px; color: var(--teal); }
.field .av-meu { position: relative; display: flex; align-items: center; gap: 14px; max-width: 640px; padding: 14px 16px; margin-bottom: 22px;
          border: 1px solid var(--border); border-radius: 10px; background: var(--card-bg); cursor: pointer;
          text-transform: none; letter-spacing: 0; font-weight: 400; }
.av-meu-t { font-size: 13px; font-weight: 600; color: var(--text-primary); }
.av-meu-s { font-size: 11.5px; color: var(--text-muted); margin-top: 2px; line-height: 1.45; }
.av-meu > div { flex: 1; min-width: 0; }
.av-meu input { position: absolute; opacity: 0; width: 0; height: 0; }
.av-trilho { width: 40px; height: 22px; border-radius: 999px; background: rgba(127,140,160,.25); border: 1px solid var(--border);
             display: flex; align-items: center; padding: 2px; flex-shrink: 0; transition: background .2s; }
.av-trilho::after { content: ''; width: 16px; height: 16px; border-radius: 50%; background: var(--text-muted); transition: transform .2s, background .2s; }
.av-meu input:checked + .av-trilho { background: rgba(12,183,242,.3); border-color: rgba(12,183,242,.55); }
.av-meu input:checked + .av-trilho::after { transform: translateX(18px); background: #0cb7f2; }
.av-meu input:focus-visible + .av-trilho { outline: 2px solid var(--blue-light); outline-offset: 2px; }
.av-meu.travado { cursor: default; opacity: .8; }
.av-trava { font-size: 11px; font-weight: 600; color: var(--text-muted); text-align: right; flex-shrink: 0; }
@media (max-width: 768px) {
  .av-tabela thead { display: none; }
  .av-tabela, .av-tabela tbody, .av-tabela tr, .av-tabela td { display: block; width: 100%; }
  .av-tabela tr { border: 1px solid var(--border); border-radius: 8px; padding: 10px 12px; margin-bottom: 10px; }
  .av-tabela td { border: 0; padding: 3px 0; }
  .av-tabela td select { min-height: 44px; }
}
/* ── Aba Assistente IA ── */
.ia-intro { font-size: 12.5px; color: var(--text-muted); margin-bottom: 18px; max-width: 820px; line-height: 1.6; }
.ia-intro a { color: var(--blue-light); }
.ia-grupo { padding: 16px 0; border-top: 1px solid var(--border); }
.ia-grupo:first-of-type { border-top: 0; padding-top: 0; }
.ia-grupo-t { font-size: 13px; font-weight: 700; color: var(--text-primary); margin-bottom: 12px; }
.ia-campos { display: grid; grid-template-columns: repeat(auto-fill, minmax(300px, 1fr)); gap: 14px 22px; max-width: 1000px; }
.ia-meta { display: flex; flex-direction: column; gap: 2px; font-size: 11px; color: var(--text-muted); margin-top: 5px; }
.ia-origem { font-weight: 600; }
.ia-origem.ok  { color: var(--teal); }
.ia-origem.arq { color: var(--blue-light); }
.ia-origem.amb { color: var(--amber); }
.ia-limpar { display: flex; align-items: center; gap: 6px; font-size: 11.5px; color: var(--text-muted); margin-top: 6px; font-weight: 400; }
.ia-aviso { margin-top: 8px; padding: 12px 14px; border: 1px solid var(--border); border-radius: 8px; background: var(--card-bg);
            font-size: 12px; color: var(--text-muted); line-height: 1.6; max-width: 1000px; }
.ia-aviso b { color: var(--text-primary); }
.ia-ilegivel { margin-top: 6px; padding: 7px 10px; border-radius: 6px; font-size: 11.5px; line-height: 1.5;
               color: var(--amber); background: rgba(245,158,11,.08); border: 1px solid rgba(245,158,11,.3); }
.ia-teste { font-size: 12px; margin-right: auto; margin-left: 10px; }
.trello-status { font-size: 11px; margin-top: 6px; }
.trello-status.err { color: var(--red); }
.ia-teste.ok  { color: var(--teal); }
.ia-teste.err { color: var(--red); }
/* ── Aba Aplicativo ── */
.icone-grade { display: grid; grid-template-columns: repeat(auto-fill, minmax(124px, 1fr)); gap: 12px; max-width: 640px; }
.icone-opcao { position: relative; cursor: pointer; }
.icone-opcao input { position: absolute; opacity: 0; pointer-events: none; }
.icone-caixa { display: flex; flex-direction: column; align-items: center; gap: 8px; padding: 14px 8px 10px;
               border: 2px solid var(--border); border-radius: 12px; transition: border-color .15s, background .15s; }
.icone-caixa img { width: 84px; height: 84px; border-radius: 20px; box-shadow: 0 2px 10px rgba(0,0,0,.25); }
.icone-caixa span { font-size: 12.5px; font-weight: 600; color: var(--text-primary); }
.icone-opcao:hover .icone-caixa { background: var(--card-hover); }
.icone-opcao input:checked + .icone-caixa { border-color: var(--blue-accent); background: var(--card-hover); }
.icone-opcao input:focus-visible + .icone-caixa { outline: 2px solid var(--blue-accent); outline-offset: 2px; }
.icone-nota { font-size: 12px; color: var(--text-muted); line-height: 1.6; margin-top: 12px; max-width: 640px; }
.icone-nota b { color: var(--text-primary); }
</style>
</head>
<body>
<div class="app-wrapper">
  <?php include $_SERVER['DOCUMENT_ROOT'] . '/shared/sidebar.php'; ?>

  <div class="main">
    <header class="topbar">
      <div class="topbar-left">
        <div class="page-title">
          <h1>Parâmetros do Sistema</h1>
          <p><?= $ehAdmin ? 'Configure integrações, preferências do sistema e o seu aplicativo' : 'Configure o seu aplicativo' ?></p>
        </div>
      </div>
      <div class="topbar-actions">
        <!-- Salva a aba aberta (cada aba é um formulário próprio) -->
        <button type="button" class="btn-primary" id="btnSalvar" onclick="salvarAbaAtiva()">
          <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round">
            <path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z"/>
            <polyline points="17 21 17 13 7 13 7 21"/>
            <polyline points="7 3 7 8 15 8"/>
          </svg>
          Salvar
        </button>
      </div>
    </header>

    <div class="content">

      <?php if ($msg): ?>
      <div class="alert <?= $msg_tipo === 'ok' ? 'alert-ok' : 'alert-err' ?>" id="alertMsg">
        <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round">
          <?= $msg_tipo === 'ok'
            ? '<polyline points="20 6 9 17 4 12"/>'
            : '<circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/>' ?>
        </svg>
        <?= $msg ?>
      </div>
      <?php endif; ?>

      <div class="panel">

        <!-- ── Abas ─────────────────────────────────────────────────────── -->
        <div class="tabs-bar">
          <?php if ($ehAdmin): ?>
          <button class="tab-btn <?= $aba_ativa === 'integracoes' ? 'active' : '' ?>"
                  data-aba="integracoes" onclick="trocarAba('integracoes')" type="button">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round">
              <path d="M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71"/>
              <path d="M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71"/>
            </svg>
            Integrações
          </button>
          <button class="tab-btn <?= $aba_ativa === 'aparencia' ? 'active' : '' ?>"
                  data-aba="aparencia" onclick="trocarAba('aparencia')" type="button">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round">
              <circle cx="12" cy="12" r="5"/>
              <line x1="12" y1="1"  x2="12" y2="3"/>
              <line x1="12" y1="21" x2="12" y2="23"/>
              <line x1="4.22" y1="4.22"  x2="5.64" y2="5.64"/>
              <line x1="18.36" y1="18.36" x2="19.78" y2="19.78"/>
              <line x1="1" y1="12" x2="3" y2="12"/>
              <line x1="21" y1="12" x2="23" y2="12"/>
              <line x1="4.22" y1="19.78" x2="5.64" y2="18.36"/>
              <line x1="18.36" y1="5.64" x2="19.78" y2="4.22"/>
            </svg>
            Aparência
          </button>
          <button class="tab-btn <?= $aba_ativa === 'ia' ? 'active' : '' ?>"
                  data-aba="ia" onclick="trocarAba('ia')" type="button">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round">
              <path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/><path d="M8 9h8"/><path d="M8 13h5"/>
            </svg>
            Assistente IA
          </button>
          <button class="tab-btn <?= $aba_ativa === 'whatsapp' ? 'active' : '' ?>"
                  data-aba="whatsapp" onclick="trocarAba('whatsapp')" type="button">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
              <path d="M21 11.5a8.38 8.38 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.38 8.38 0 0 1-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.38 8.38 0 0 1 3.8-.9h.5a8.48 8.48 0 0 1 8 8v.5z"/>
            </svg>
            WhatsApp
          </button>
          <button class="tab-btn <?= $aba_ativa === 'avisos' ? 'active' : '' ?>"
                  data-aba="avisos" onclick="trocarAba('avisos')" type="button">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
              <path d="M10.29 3.86 1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/>
            </svg>
            Avisos
          </button>
          <?php endif; ?>
          <?php if (!$ehAdmin && $avMeuPermitido): ?>
          <button class="tab-btn <?= $aba_ativa === 'avisos' ? 'active' : '' ?>"
                  data-aba="avisos" onclick="trocarAba('avisos')" type="button">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
              <path d="M10.29 3.86 1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/>
            </svg>
            Avisos
          </button>
          <?php endif; ?>
          <button class="tab-btn <?= $aba_ativa === 'aplicativo' ? 'active' : '' ?>"
                  data-aba="aplicativo" onclick="trocarAba('aplicativo')" type="button">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round">
              <rect x="5" y="2" width="14" height="20" rx="2"/><line x1="12" y1="18" x2="12.01" y2="18"/>
            </svg>
            Aplicativo
          </button>
        </div>

        <!-- ── Aba: Aplicativo (todos; ícone é por usuário) ──────────────── -->
        <div class="tab-pane <?= $aba_ativa === 'aplicativo' ? 'active' : '' ?>" id="pane-aplicativo">
          <form method="POST" class="par-form">
            <input type="hidden" name="aba" value="aplicativo">
            <input type="hidden" name="csrf" value="<?= htmlspecialchars($_SESSION['par_csrf']) ?>">
            <div class="form-body">
              <div class="field">
                <label>Ícone do aplicativo</label>
                <div class="icone-grade">
                  <?php foreach (APP_ICONES as $nomeIcone => [$rotuloIcone]): ?>
                  <label class="icone-opcao">
                    <input type="radio" name="icone" value="<?= $nomeIcone ?>" <?= $nomeIcone === $icone_atual ? 'checked' : '' ?>>
                    <span class="icone-caixa">
                      <img src="/public/img/app/<?= $nomeIcone ?>-192.png" alt="" width="84" height="84">
                      <span><?= htmlspecialchars($rotuloIcone) ?></span>
                    </span>
                  </label>
                  <?php endforeach; ?>
                </div>
                <p class="icone-nota">
                  A escolha é só sua e vale em qualquer aparelho em que você entrar. O ícone da aba do navegador muda na hora.
                  No <b>aplicativo já instalado</b>, o navegador troca o ícone sozinho na próxima vez que abrir o app, o que pode levar até um dia,
                  e o Chrome pode pedir para confirmar. Se não mudar, desinstale o app e instale de novo.
                </p>
              </div>
              <div class="field" id="campoInstalar" hidden>
                <label>Instalar</label>
                <div><button type="button" class="btn-secondary" id="btnInstalar">Instalar aplicativo neste aparelho</button></div>
              </div>
            </div>
          </form>
        </div>

        <?php if ($ehAdmin): ?>
        <!-- ── Aba: Integrações (só admin) ───────────────────────────────── -->
        <div class="tab-pane <?= $aba_ativa === 'integracoes' ? 'active' : '' ?>" id="pane-integracoes">
          <form method="POST" class="par-form">
            <input type="hidden" name="aba" value="integracoes">
            <input type="hidden" name="csrf" value="<?= htmlspecialchars($_SESSION['par_csrf']) ?>">
            <div class="form-body">
              <!-- Trello (usado pelo Dashboard e pela tela Pedidos/Trello) -->
              <div>
                <div style="display:flex;align-items:center;gap:8px;margin-bottom:14px;">
                  <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" style="color:var(--blue-light);">
                    <rect x="3" y="3" width="7" height="18" rx="2"/>
                    <rect x="14" y="3" width="7" height="11" rx="2"/>
                  </svg>
                  <span style="font-size:13px;font-weight:700;color:var(--text-primary);">Trello</span>
                  <span style="font-size:11px;color:var(--text-muted);">— <a href="https://trello.com/app-key" target="_blank" style="color:var(--blue-light);">Obter credenciais</a></span>
                </div>
                <div class="field" style="max-width:480px;margin-bottom:14px;">
                  <label>API Key</label>
                  <div class="api-key-wrap">
                    <input type="password"
                           name="trello_key"
                           id="trello_key"
                           value=""
                           placeholder="<?= $trello_key !== '' ? 'Atual: ' . htmlspecialchars(dombagMascarar($trello_key)) . ' — em branco mantém' : 'Cole a API Key aqui' ?>"
                           autocomplete="new-password"
                           maxlength="200">
                    <button type="button" class="btn-toggle-vis" onclick="toggleVis('trello_key','iconTrelloEye','iconTrelloEyeOff')" title="Mostrar/ocultar">
                      <svg id="iconTrelloEye" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round">
                        <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/>
                      </svg>
                      <svg id="iconTrelloEyeOff" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" style="display:none;">
                        <path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94"/>
                        <path d="M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19"/>
                        <line x1="1" y1="1" x2="23" y2="23"/>
                      </svg>
                    </button>
                  </div>
                  <?php if ($trello_key !== ''): ?>
                    <label class="ia-limpar"><input type="checkbox" name="limpar[trello_key]" value="1"> Remover a API Key salva</label>
                  <?php endif; ?>
                </div>
                <div class="field" style="max-width:480px;">
                  <label>Token</label>
                  <div class="api-key-wrap">
                    <input type="password"
                           name="trello_token"
                           id="trello_token"
                           value=""
                           placeholder="<?= $trello_token !== '' ? 'Atual: ' . htmlspecialchars(dombagMascarar($trello_token)) . ' — em branco mantém' : 'Cole o Token aqui' ?>"
                           autocomplete="new-password"
                           maxlength="200">
                    <button type="button" class="btn-toggle-vis" onclick="toggleVis('trello_token','iconTrelloTokenEye','iconTrelloTokenEyeOff')" title="Mostrar/ocultar">
                      <svg id="iconTrelloTokenEye" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round">
                        <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/>
                      </svg>
                      <svg id="iconTrelloTokenEyeOff" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" style="display:none;">
                        <path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94"/>
                        <path d="M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19"/>
                        <line x1="1" y1="1" x2="23" y2="23"/>
                      </svg>
                    </button>
                  </div>
                  <?php if ($trello_token !== ''): ?>
                    <label class="ia-limpar"><input type="checkbox" name="limpar[trello_token]" value="1"> Remover o Token salvo</label>
                  <?php endif; ?>
                </div>

                <!-- Board do Dashboard -->
                <div class="field" style="max-width:480px;margin-top:14px;">
                  <label>Board do Dashboard</label>
                  <div style="display:flex;gap:8px;align-items:center;">
                    <select name="trello_default_board" id="trello_default_board" style="flex:1;">
                      <option value="">— Nenhum —</option>
                      <?php if ($trello_default_board): ?>
                      <option value="<?= htmlspecialchars($trello_default_board) ?>" selected>
                        Board atual (<?= htmlspecialchars(substr($trello_default_board, 0, 12)) ?>…)
                      </option>
                      <?php endif; ?>
                    </select>
                    <button type="button" class="btn-secondary" id="btnCarregarBoards" onclick="carregarBoards()" style="white-space:nowrap;flex-shrink:0;">
                      <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"><polyline points="23 4 23 10 17 10"/><path d="M20.49 15a9 9 0 1 1-2.12-9.36L23 10"/></svg>
                      Carregar boards
                    </button>
                  </div>
                  <p style="font-size:11px;color:var(--text-muted);margin-top:6px;">Board cujos dados aparecem no Dashboard. Usa as credenciais já salvas — se alterou a API Key ou o Token, salve antes de carregar.</p>
                  <div class="trello-status" id="trelloStatus"></div>
                </div>
              </div>
            </div>
          </form>
        </div>

        <!-- ── Aba: Aparência ────────────────────────────────────────────── -->
        <div class="tab-pane <?= $aba_ativa === 'aparencia' ? 'active' : '' ?>" id="pane-aparencia">
          <form method="POST" class="par-form">
            <input type="hidden" name="aba" value="aparencia">
            <input type="hidden" name="csrf" value="<?= htmlspecialchars($_SESSION['par_csrf']) ?>">
            <div class="form-body">
              <div class="field">
                <label>Tema padrão do sistema</label>
                <div class="theme-toggle">
                  <label class="theme-opt">
                    <input type="radio" name="tema" value="claro" <?= $tema === 'claro' ? 'checked' : '' ?>>
                    <span class="theme-opt-icon light">
                      <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round">
                        <circle cx="12" cy="12" r="5"/>
                        <line x1="12" y1="1"  x2="12" y2="3"/>
                        <line x1="12" y1="21" x2="12" y2="23"/>
                        <line x1="4.22" y1="4.22"  x2="5.64" y2="5.64"/>
                        <line x1="18.36" y1="18.36" x2="19.78" y2="19.78"/>
                        <line x1="1" y1="12" x2="3" y2="12"/>
                        <line x1="21" y1="12" x2="23" y2="12"/>
                        <line x1="4.22" y1="19.78" x2="5.64" y2="18.36"/>
                        <line x1="18.36" y1="5.64" x2="19.78" y2="4.22"/>
                      </svg>
                    </span>
                    <div>
                      <div class="theme-opt-label">Claro</div>
                      <div class="theme-opt-sub">Interface com fundo claro</div>
                    </div>
                  </label>
                  <label class="theme-opt">
                    <input type="radio" name="tema" value="escuro" <?= $tema === 'escuro' ? 'checked' : '' ?>>
                    <span class="theme-opt-icon dark">
                      <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round">
                        <path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"/>
                      </svg>
                    </span>
                    <div>
                      <div class="theme-opt-label">Escuro</div>
                      <div class="theme-opt-sub">Interface com fundo escuro</div>
                    </div>
                  </label>
                </div>
                <p style="font-size:11px;color:var(--text-muted);margin-top:6px;">Vale para quem ainda não escolheu. Cada pessoa pode trocar no botão <strong>Modo claro</strong> da barra lateral; a escolha fica guardada naquele navegador.</p>
              </div>
            </div>
          </form>
        </div>
        <?php endif; ?>

        <?php if ($ehAdmin || $avMeuPermitido): ?>
        <!-- ── Aba: Avisos (o próprio aviso; o admin também define a regra de todos) ── -->
        <div class="tab-pane <?= $aba_ativa === 'avisos' ? 'active' : '' ?>" id="pane-avisos">
          <form method="POST" class="par-form">
            <input type="hidden" name="aba" value="avisos">
            <input type="hidden" name="csrf" value="<?= htmlspecialchars($_SESSION['par_csrf']) ?>">
            <div class="form-body">
              <?php if ($avMeuPermitido):
                  $avMeuEscolhe = $avMinhaRegra === 'escolhe';
                  $avMeuOn = $avMeuEscolhe ? dashAvisoPreferencia(usuCodigo()) : $avMinhaRegra === 'sempre'; ?>
              <div class="field">
                <label>Meu Dashboard</label>
                <input type="hidden" name="aviso_meu_form" value="1">
                <label class="av-meu<?= $avMeuEscolhe ? '' : ' travado' ?>">
                  <div>
                    <div class="av-meu-t">Mostrar aviso de defeitos aguardando correção</div>
                    <div class="av-meu-s">Aviso no topo do Dashboard quando há bags com defeito sem correção finalizada, com as O.Ps e link para o Relatório de Defeitos. Vem desligado.</div>
                  </div>
                  <?php if ($avMeuEscolhe): ?>
                    <input type="checkbox" name="aviso_meu" value="1" <?= $avMeuOn ? 'checked' : '' ?>>
                    <span class="av-trilho" aria-hidden="true"></span>
                  <?php else: ?>
                    <span class="av-trava"><?= $avMeuOn ? 'Sempre ligado' : 'Desligado' ?><br>pelo administrador</span>
                  <?php endif; ?>
                </label>
              </div>
              <?php endif; ?>
              <?php if ($ehAdmin): ?>
              <div class="field">
                <label>Regra de cada usuário</label>
                <p class="av-intro">
                  Aviso no topo do Dashboard quando há bags com defeito sem correção finalizada.
                  Com <b>O usuário escolhe</b>, a pessoa liga ou desliga aqui em Parâmetros (aba Avisos) ou em Widgets do Dashboard; vem desligado.
                  Com <b>Sempre vê</b> ou <b>Nunca vê</b>, a escolha fica travada.
                  Só aparece para quem tem acesso ao Relatório de Defeitos.
                </p>
                <?php if (!$avisoUsuarios): ?>
                  <p class="av-intro">Nenhum usuário ativo.</p>
                <?php else: ?>
                <div class="av-todos">
                  <span>Mudar todos para</span>
                  <select id="avTodos" aria-label="Mudar a regra de todos os usuários">
                    <option value="">—</option>
                    <?php foreach (DASH_AVISO_REGRAS as $k => $rotulo): ?>
                    <option value="<?= $k ?>"><?= htmlspecialchars($rotulo) ?></option>
                    <?php endforeach; ?>
                  </select>
                </div>
                <table class="av-tabela">
                  <thead><tr><th>Usuário</th><th>Relatório de Defeitos</th><th>Aviso</th></tr></thead>
                  <tbody>
                  <?php foreach ($avisoUsuarios as $u):
                      $uc = (int) $u['USU_CODIGO'];
                      $regraU = dashAvisoRegra($uc); ?>
                    <tr>
                      <td>
                        <div class="av-nome"><?= htmlspecialchars((string) $u['USU_NOME']) ?></div>
                        <div class="av-sub"><?= htmlspecialchars((string) $u['USU_LOGIN']) ?><?= $u['GRUPO'] ? ' · ' . htmlspecialchars((string) $u['GRUPO']) : '' ?></div>
                      </td>
                      <td><?= dashAvisoDefeitosPermitido($uc) ? '<span class="av-ok">Tem acesso</span>' : '<span class="av-sem">Sem acesso: não vê o aviso</span>' ?></td>
                      <td>
                        <select name="aviso_regra[<?= $uc ?>]" class="av-regra" aria-label="Aviso de defeitos para <?= htmlspecialchars((string) $u['USU_NOME']) ?>">
                          <?php foreach (DASH_AVISO_REGRAS as $k => $rotulo): ?>
                          <option value="<?= $k ?>" <?= $regraU === $k ? 'selected' : '' ?>><?= htmlspecialchars($rotulo) ?></option>
                          <?php endforeach; ?>
                        </select>
                      </td>
                    </tr>
                  <?php endforeach; ?>
                  </tbody>
                </table>
                <?php endif; ?>
              </div>
              <?php endif; ?>
            </div>
          </form>
        </div>
        <?php endif; ?>

        <?php if ($ehAdmin):
            $origemTxt = [
                'tela'     => ['Salvo nesta tela', 'ok'],
                'arquivo'  => ['Vindo do arquivo dombag.env.php', 'arq'],
                'ambiente' => ['Variável de ambiente do servidor — tem prioridade, altere no servidor', 'amb'],
                'padrao'   => ['Padrão do sistema', 'pad'],
            ];
            $telaIA = dombagConfigTela();
            $iaIlegiveis = dombagConfigIlegiveis();
        ?>
        <!-- ── Aba: Assistente IA (só admin) ─────────────────────────────── -->
        <div class="tab-pane <?= $aba_ativa === 'ia' ? 'active' : '' ?>" id="pane-ia">
          <form method="POST" class="par-form" autocomplete="off">
            <input type="hidden" name="aba" value="ia">
            <input type="hidden" name="csrf" value="<?= htmlspecialchars($_SESSION['par_csrf']) ?>">
            <div class="form-body">
              <p class="ia-intro">
                Configurações do <a href="/assistente">Assistente IA</a>. Valem na hora para todos os usuários.
                Campos em branco usam o valor do arquivo <code>dombag.env.php</code> ou o padrão do sistema.
                As chaves são guardadas criptografadas e nunca são exibidas inteiras.
              </p>

              <?php foreach (DOMBAG_CONFIG_IA_GRUPOS as $g => $tituloGrupo): ?>
              <div class="ia-grupo">
                <div class="ia-grupo-t"><?= htmlspecialchars($tituloGrupo) ?></div>
                <div class="ia-campos">
                <?php foreach (DOMBAG_CONFIG_IA as $k => $d):
                    if ($d['grupo'] !== $g) continue;
                    $origem  = dombagConfigOrigem($k);
                    $efetivo = dombagConfig($k, $d['padrao'] ?? null);
                    $naTela  = $telaIA[$k] ?? '';
                    $id      = 'ia_' . strtolower($k);
                ?>
                  <div class="field">
                    <label for="<?= $id ?>"><?= htmlspecialchars($d['rotulo']) ?></label>
                    <?php if ($d['tipo'] === 'opcao'): ?>
                      <select name="ia[<?= $k ?>]" id="<?= $id ?>">
                        <option value=""><?= $k === 'CHAT_PROVEDOR' ? 'Automático (Gemini, se houver chave)' : 'Padrão' ?><?= $origem !== 'tela' && $efetivo ? ' — atual: ' . htmlspecialchars($d['opcoes'][$efetivo] ?? $efetivo) : '' ?></option>
                        <?php foreach ($d['opcoes'] as $ov => $ol): ?>
                          <option value="<?= htmlspecialchars($ov) ?>" <?= $naTela === $ov ? 'selected' : '' ?>><?= htmlspecialchars($ol) ?></option>
                        <?php endforeach; ?>
                      </select>
                    <?php elseif ($d['tipo'] === 'segredo'): ?>
                      <div class="api-key-wrap">
                        <input type="password" name="ia[<?= $k ?>]" id="<?= $id ?>" value="" maxlength="300" autocomplete="new-password"
                               placeholder="<?= $efetivo ? 'Atual: ' . htmlspecialchars(dombagMascarar($efetivo)) . ' — em branco mantém' : 'Cole a chave aqui' ?>">
                      </div>
                      <?php if (in_array($k, $iaIlegiveis, true)): ?>
                        <div class="ia-ilegivel">Há uma chave salva, mas este servidor não consegue lê-la (foi salva com outra chave de criptografia, ex.: em outro computador). Cole a chave de novo e salve.</div>
                      <?php endif; ?>
                      <?php if ($naTela !== '' || in_array($k, $iaIlegiveis, true)): ?>
                        <label class="ia-limpar"><input type="checkbox" name="ia_limpar[<?= $k ?>]" value="1"> Remover a chave salva nesta tela</label>
                      <?php endif; ?>
                    <?php else: ?>
                      <input type="<?= $d['tipo'] === 'inteiro' ? 'number' : 'text' ?>" name="ia[<?= $k ?>]" id="<?= $id ?>"
                             value="<?= htmlspecialchars($naTela) ?>"
                             <?= $d['tipo'] === 'inteiro' ? 'min="' . $d['min'] . '" max="' . $d['max'] . '"' : 'maxlength="200"' ?>
                             <?= !empty($d['sugestoes']) ? 'list="' . $id . '_lista"' : '' ?>
                             placeholder="<?= $efetivo !== null && $efetivo !== '' ? 'Atual: ' . htmlspecialchars($efetivo) : '' ?>">
                      <?php if (!empty($d['sugestoes'])): ?>
                        <datalist id="<?= $id ?>_lista"><?php foreach ($d['sugestoes'] as $s): ?><option value="<?= htmlspecialchars($s) ?>"><?php endforeach; ?></datalist>
                      <?php endif; ?>
                    <?php endif; ?>
                    <div class="ia-meta">
                      <span class="ia-origem <?= $origemTxt[$origem][1] ?>"><?= $origemTxt[$origem][0] ?></span>
                      <?php if (!empty($d['ajuda'])): ?><span><?= htmlspecialchars($d['ajuda']) ?></span><?php endif; ?>
                    </div>
                  </div>
                <?php endforeach; ?>
                </div>
              </div>
              <?php endforeach; ?>

              <div class="ia-aviso">
                <b>Ficam só no arquivo <code>dombag.env.php</code>:</b> as credenciais dos bancos (MySQL e ERP).
                O sistema precisa delas para se conectar ao banco antes de conseguir ler esta tela.<br>
                A chave que criptografa os segredos fica no arquivo <code>dombag.chave</code>, ao lado do <code>dombag.env.php</code>.
                Se ele for apagado, as chaves de API salvas aqui precisam ser digitadas de novo.<br>
                <b>Mais de um servidor no mesmo banco</b> (ex.: XAMPP local e produção): a chave salva num deles só é
                lida pelo outro se os dois usarem o mesmo <code>DOMBAG_CHAVE_APP</code> no <code>dombag.env.php</code>.
                Na dúvida, salve as chaves pela tela do servidor de produção.
              </div>
            </div>
            <div class="form-actions">
              <button type="button" class="btn-secondary" id="btnTestarIA" onclick="testarIA()">Testar conexão</button>
              <span id="testeIA" class="ia-teste"></span>
            </div>
          </form>
        </div>
        <?php endif; ?>

        <?php if ($ehAdmin):
            $waTela    = waConfigTela();
            $waCfg     = waConfig();
            $waOrigens = waConfigOrigens();
            $waOrigTxt = [
                'tela'     => ['Salvo nesta tela', 'ok'],
                'arquivo'  => ['Vindo do arquivo config/whatsapp.local.php', 'arq'],
                'ambiente' => ['Vindo do dombag.env.php ou do ambiente do servidor', 'amb'],
                ''         => ['Não configurado', 'pad'],
            ];
        ?>
        <!-- ── Aba: WhatsApp (só admin) ──────────────────────────────────── -->
        <div class="tab-pane <?= $aba_ativa === 'whatsapp' ? 'active' : '' ?>" id="pane-whatsapp">
          <form method="POST" class="par-form" autocomplete="off">
            <input type="hidden" name="aba" value="whatsapp">
            <input type="hidden" name="csrf" value="<?= htmlspecialchars($_SESSION['par_csrf']) ?>">
            <div class="form-body">
              <p class="ia-intro">
                Credenciais da WhatsApp Cloud API (Meta), usadas pelos avisos automáticos, como a queda de um
                <a href="/rede/access-points">access point</a>, e pela tela <a href="/whatsapp-teste">Teste WhatsApp API</a>.
                O token fica guardado criptografado e nunca é exibido inteiro. Campos em branco usam o arquivo
                <code>config/whatsapp.local.php</code>, se existir.
              </p>
              <div class="ia-campos">
                <div class="field">
                  <label for="wa_token">Token de acesso</label>
                  <div class="api-key-wrap">
                    <input type="password" name="wa_token" id="wa_token" value="" maxlength="1000" autocomplete="new-password"
                           placeholder="<?= $waCfg['WA_TOKEN'] !== '' ? 'Atual: ' . htmlspecialchars(dombagMascarar($waCfg['WA_TOKEN'])) . ' — em branco mantém' : 'Cole o token aqui (começa com EAA)' ?>">
                  </div>
                  <?php if ($waTela['WA_TOKEN'] === null): ?>
                    <div class="ia-ilegivel">Há um token salvo, mas este servidor não consegue lê-lo (foi salvo com outra chave de criptografia, ex.: em outro computador). Cole o token de novo e salve.</div>
                  <?php endif; ?>
                  <?php if ($waTela['WA_TOKEN'] !== ''): ?>
                    <label class="ia-limpar"><input type="checkbox" name="wa_limpar_token" value="1"> Remover o token salvo nesta tela</label>
                  <?php endif; ?>
                  <div class="ia-meta">
                    <span class="ia-origem <?= $waOrigTxt[$waOrigens['WA_TOKEN']][1] ?>"><?= $waOrigTxt[$waOrigens['WA_TOKEN']][0] ?></span>
                    <span>Use o token permanente de um usuário do sistema (Gerenciador de Negócios → Usuários do sistema → Gerar token, validade Nunca, permissões whatsapp_business_messaging e whatsapp_business_management). O token temporário do painel vence em 24 h.</span>
                  </div>
                </div>
                <?php foreach (['WA_PHONE_NUMBER_ID' => ['wa_phone_number_id', 'ID do número de telefone'], 'WA_WABA_ID' => ['wa_waba_id', 'ID da conta do WhatsApp Business']] as $k => [$campo, $rotulo]): ?>
                <div class="field">
                  <label for="<?= $campo ?>"><?= $rotulo ?></label>
                  <input type="text" name="<?= $campo ?>" id="<?= $campo ?>" inputmode="numeric" maxlength="25"
                         value="<?= htmlspecialchars((string) $waTela[$k]) ?>"
                         placeholder="<?= $waOrigens[$k] !== 'tela' && $waCfg[$k] !== '' ? 'Atual: ' . htmlspecialchars($waCfg[$k]) : '' ?>">
                  <div class="ia-meta">
                    <span class="ia-origem <?= $waOrigTxt[$waOrigens[$k]][1] ?>"><?= $waOrigTxt[$waOrigens[$k]][0] ?></span>
                    <span>No painel de desenvolvedor da Meta: WhatsApp → Configuração da API.</span>
                  </div>
                </div>
                <?php endforeach; ?>
              </div>
              <div class="ia-aviso">
                <b>Mais de um servidor no mesmo banco</b> (ex.: XAMPP local e produção): o token salvo num deles só é
                lido pelo outro se os dois usarem a mesma chave de criptografia. Na dúvida, salve pela tela do servidor de produção.
              </div>
            </div>
            <div class="form-actions">
              <button type="button" class="btn-secondary" id="btnTestarWA" onclick="testarWA()">Testar conexão</button>
              <span id="testeWA" class="ia-teste"></span>
            </div>
          </form>
        </div>
        <?php endif; ?>

      </div><!-- /panel -->
    </div><!-- /content -->
  </div>
</div>

<script>
// Testa a configuração SALVA (consulta só os dados do modelo no provedor).
function testarIA() {
  const btn = document.getElementById('btnTestarIA'), out = document.getElementById('testeIA');
  const csrf = document.querySelector('#pane-ia input[name="csrf"]').value;
  btn.disabled = true; out.className = 'ia-teste'; out.textContent = 'Testando a configuração salva…';
  fetch(location.pathname, {
    method: 'POST', credentials: 'same-origin',
    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
    body: new URLSearchParams({ aba: 'ia_testar', csrf })
  }).then(r => r.json()).then(j => {
    out.className = 'ia-teste ' + (j.ok ? 'ok' : 'err');
    out.textContent = (j.ok ? '✓ ' : '✕ ') + j.msg;
  }).catch(() => { out.className = 'ia-teste err'; out.textContent = '✕ Falha ao testar.'; })
    .finally(() => { btn.disabled = false; });
}

// Testa o token e o número salvos (só leitura na Meta, não envia mensagem).
function testarWA() {
  const btn = document.getElementById('btnTestarWA'), out = document.getElementById('testeWA');
  const csrf = document.querySelector('#pane-whatsapp input[name="csrf"]').value;
  btn.disabled = true; out.className = 'ia-teste'; out.textContent = 'Testando a configuração salva…';
  fetch(location.pathname, {
    method: 'POST', credentials: 'same-origin',
    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
    body: new URLSearchParams({ aba: 'wa_testar', csrf })
  }).then(r => r.json()).then(j => {
    out.className = 'ia-teste ' + (j.ok ? 'ok' : 'err');
    out.textContent = (j.ok ? '✓ ' : '✕ ') + j.msg;
  }).catch(() => { out.className = 'ia-teste err'; out.textContent = '✕ Falha ao testar.'; })
    .finally(() => { btn.disabled = false; });
}

// Pelo data-aba (antes procurava 'ia' dentro do onclick e acendia a aba
// "Aparência", que também contém "ia"). Guarda a aba na URL pra um F5 voltar nela.
// Aba Avisos: "Mudar todos para" aplica a regra em todas as linhas (grava no Salvar)
const avTodos = document.getElementById('avTodos');
if (avTodos) avTodos.addEventListener('change', () => {
  if (!avTodos.value) return;
  document.querySelectorAll('.av-regra').forEach(s => { s.value = avTodos.value; });
});

function trocarAba(id) {
  document.querySelectorAll('.tab-btn').forEach(b => b.classList.toggle('active', b.dataset.aba === id));
  document.querySelectorAll('.tab-pane').forEach(p => p.classList.toggle('active', p.id === 'pane-' + id));
  try { history.replaceState(null, '', location.pathname + '?aba=' + encodeURIComponent(id)); } catch (e) {}
}

// Botão Salvar da topbar: envia o formulário da aba aberta. requestSubmit
// (e não submit) pra respeitar a validação dos campos (min/max etc.).
function salvarAbaAtiva() {
  const form = document.querySelector('.tab-pane.active form.par-form');
  if (!form) return;
  if (form.requestSubmit) form.requestSubmit(); else form.submit();
}
// Sem botão submit dentro dos formulários, o Enter num campo deixaria de salvar
document.querySelectorAll('form.par-form').forEach(f => f.addEventListener('keydown', e => {
  if (e.key === 'Enter' && e.target.tagName === 'INPUT' && e.target.type !== 'checkbox' && e.target.type !== 'radio') {
    e.preventDefault();
    salvarAbaAtiva();
  }
}));
document.querySelectorAll('form.par-form').forEach(f => f.addEventListener('submit', () => {
  const b = document.getElementById('btnSalvar');
  b.disabled = true;
  b.lastChild.textContent = ' Salvando…';
}));

function toggleVis(inputId, eyeId, eyeOffId) {
  const inp    = document.getElementById(inputId);
  const eye    = document.getElementById(eyeId);
  const eyeOff = document.getElementById(eyeOffId);
  if (inp.type === 'password') {
    inp.type = 'text';
    eye.style.display    = 'none';
    eyeOff.style.display = '';
  } else {
    inp.type = 'password';
    eye.style.display    = '';
    eyeOff.style.display = 'none';
  }
}

// Usa as credenciais SALVAS (o proxy lê do banco). silencioso = carga
// automática ao abrir a página: erro vira texto discreto, sem alert().
function carregarBoards(silencioso) {
  const btn = document.getElementById('btnCarregarBoards');
  const sel = document.getElementById('trello_default_board');
  const status = document.getElementById('trelloStatus');
  const currentVal = sel.value;

  btn.disabled = true;
  btn.textContent = 'Carregando…';
  status.textContent = '';
  status.className = 'trello-status';

  const falhou = (txt) => {
    status.textContent = txt;
    status.className = 'trello-status err';
    if (silencioso !== true) alert(txt);
  };

  fetch('/modules/trello/api.php?action=my_boards', { credentials: 'same-origin' })
    .then(r => r.json())
    .then(boards => {
      if (!Array.isArray(boards)) {
        falhou(boards && boards.error === 'not_configured'
          ? 'Salve a API Key e o Token antes de carregar os boards.'
          : 'Não foi possível carregar os boards. Verifique a API Key e o Token salvos.');
        return;
      }
      sel.innerHTML = '<option value="">— Nenhum —</option>';
      boards.forEach(b => {
        const opt = document.createElement('option');
        opt.value = b.id;
        opt.textContent = b.name;
        if (b.id === currentVal) opt.selected = true;
        sel.appendChild(opt);
      });
      // Board salvo que não existe mais (arquivado/sem acesso): mantém visível e avisa
      if (currentVal && !boards.some(b => b.id === currentVal)) {
        const opt = document.createElement('option');
        opt.value = currentVal;
        opt.textContent = 'Board salvo (não encontrado no Trello)';
        opt.selected = true;
        sel.appendChild(opt);
        status.textContent = 'O board salvo não está mais acessível com estas credenciais.';
        status.className = 'trello-status err';
      }
    })
    .catch(() => falhou('Erro ao comunicar com a API do Trello.'))
    .finally(() => {
      btn.disabled = false;
      btn.innerHTML = '<svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"><polyline points="23 4 23 10 17 10"/><path d="M20.49 15a9 9 0 1 1-2.12-9.36L23 10"/></svg> Carregar boards';
    });
}

// Carrega boards automaticamente se já houver credenciais salvas
<?php if ($trello_key && $trello_token): ?>
document.addEventListener('DOMContentLoaded', () => carregarBoards(true));
<?php endif; ?>

// Instalar o app: o navegador só libera o pedido quando o site é instalável
let pedidoInstalar = null;
window.addEventListener('beforeinstallprompt', e => {
  e.preventDefault();
  pedidoInstalar = e;
  document.getElementById('campoInstalar').hidden = false;
});
document.getElementById('btnInstalar').addEventListener('click', () => {
  if (!pedidoInstalar) return;
  pedidoInstalar.prompt();
  pedidoInstalar.userChoice.finally(() => {
    pedidoInstalar = null;
    document.getElementById('campoInstalar').hidden = true;
  });
});

const alertEl = document.getElementById('alertMsg');
if (alertEl) setTimeout(() => {
  alertEl.style.transition = 'opacity .4s';
  alertEl.style.opacity = '0';
  setTimeout(() => alertEl.style.display = 'none', 400);
}, 4000);
</script>
</body>
</html>
