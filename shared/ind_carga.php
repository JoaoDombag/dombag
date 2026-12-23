<?php
declare(strict_types=1);

// ══════════════════════════════════════════════════════════════════════════════
//  DOMBAG — Indicadores Comerciais: carga completa do Yzidro
//  Usada pelo cron (cron/indicadores_comerciais.php) e pelo botão
//  "Atualizar agora" da tela /crm/importar. Uma carga por vez (trava no MySQL).
// ══════════════════════════════════════════════════════════════════════════════

require_once __DIR__ . '/ind_fontes.php';

function indCargaYzidro(PDO $pdo, int $usu): array
{
    $trava = (int) $pdo->query("SELECT GET_LOCK('dombag_ind_carga', 0)")->fetchColumn();
    if ($trava !== 1) {
        return ['ok' => false, 'mensagem' => 'Já existe uma carga em andamento. Aguarde alguns segundos.'];
    }
    try {
        $pg = dbPG();
        if (!$pg) {
            $res = ['ok' => false, 'mensagem' => 'Não foi possível conectar ao Yzidro.', 'erros' => [], 'lidos' => 0, 'gravados' => 0,
                    'novos' => 0, 'alterados' => 0, 'etapas' => 0, 'por_entidade' => []];
            $pdo->prepare("INSERT INTO COM_IMPORTACOES (FONTE, ENTIDADES, INICIO, STATUS, USU_CODIGO) VALUES ('yzidro', '', ?, 'rodando', ?)")
                ->execute([indAgora(), $usu]);
            indFecharImportacao($pdo, (int) $pdo->lastInsertId(), 'erro', $res);
            return $res;
        }
        try {
            $lotes = indFonteYzidro($pg);
        } catch (Throwable $ex) {
            error_log('[INDICADORES] leitura do Yzidro: ' . $ex->getMessage());
            return ['ok' => false, 'mensagem' => 'A leitura do Yzidro falhou. Tente de novo em instantes.'];
        }
        return indGravarCarga($pdo, $lotes, ['fonte' => 'yzidro', 'arquivo' => 'Yzidro (pedidos desde ' . indFmtData(IND_YZIDRO_PEDIDOS_DESDE) . ')', 'usu' => $usu]);
    } finally {
        $pdo->query("SELECT RELEASE_LOCK('dombag_ind_carga')");
    }
}
