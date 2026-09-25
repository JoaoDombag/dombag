<?php
// API REST simples para tarefas, subtarefas e tags.
require __DIR__ . '/db.php';

header('Content-Type: application/json; charset=utf-8');

$metodo = $_SERVER['REQUEST_METHOD'];
$acao   = $_GET['acao'] ?? '';
$corpo  = json_decode(file_get_contents('php://input'), true) ?: [];

function responder($dados, int $codigo = 200): void
{
    http_response_code($codigo);
    echo json_encode($dados, JSON_UNESCAPED_UNICODE);
    exit;
}

// Substitui a lista de tags de uma tarefa.
function definir_tags_tarefa(int $tarefaId, array $tagIds): void
{
    db()->prepare('DELETE FROM tarefa_tags WHERE tarefa_id = ?')->execute([$tarefaId]);
    $ins = db()->prepare('INSERT OR IGNORE INTO tarefa_tags (tarefa_id, tag_id) VALUES (?, ?)');
    foreach (array_unique(array_map('intval', $tagIds)) as $tagId) {
        if ($tagId > 0) $ins->execute([$tarefaId, $tagId]);
    }
}

try {
    switch ("$metodo $acao") {

        // Lista todas as tarefas com subtarefas e tags.
        case 'GET listar':
            $tarefas = db()->query('
                SELECT * FROM tarefas
                ORDER BY concluida,
                         CASE WHEN concluida = 1 THEN concluida_em END DESC,
                         id DESC
            ')->fetchAll();
            $subs = db()->query('SELECT * FROM subtarefas ORDER BY id')->fetchAll();
            $tags = db()->query('SELECT * FROM tags')->fetchAll();
            $tagPorId = [];
            foreach ($tags as $t) $tagPorId[$t['id']] = ['id' => (int) $t['id'], 'nome' => $t['nome'], 'cor' => $t['cor']];

            $ligacoes = db()->query('SELECT * FROM tarefa_tags')->fetchAll();
            $tagsDaTarefa = [];
            foreach ($ligacoes as $l) {
                if (isset($tagPorId[$l['tag_id']])) {
                    $tagsDaTarefa[$l['tarefa_id']][] = $tagPorId[$l['tag_id']];
                }
            }

            $anexos = db()->query('SELECT * FROM anexos ORDER BY id')->fetchAll();
            $anexosDaTarefa = [];
            foreach ($anexos as $a) {
                $anexosDaTarefa[$a['tarefa_id']][] = [
                    'id'  => (int) $a['id'],
                    'url' => 'uploads/' . $a['arquivo'],
                    'nome_original' => $a['nome_original'],
                ];
            }

            foreach ($tarefas as &$t) {
                $t['concluida'] = (bool) $t['concluida'];
                $t['observacoes'] = $t['observacoes'] ?? '';
                $t['prazo'] = $t['prazo'] ?: null;
                $t['tags'] = $tagsDaTarefa[$t['id']] ?? [];
                $t['anexos'] = $anexosDaTarefa[$t['id']] ?? [];
                $t['subtarefas'] = array_values(array_filter($subs, fn($s) => $s['tarefa_id'] == $t['id']));
                foreach ($t['subtarefas'] as &$s) {
                    $s['concluida'] = (bool) $s['concluida'];
                }
                unset($t['categoria_id'], $t['lembrete'], $t['prioridade'], $t['proxima_acao'], $t['situacao'], $t['aguardando_quem']);
            }
            responder($tarefas);

        // -------- Tags --------

        case 'GET tags':
            responder(db()->query('SELECT * FROM tags ORDER BY nome')->fetchAll());

        case 'POST tag':
            $nome = trim($corpo['nome'] ?? '');
            $cor = trim($corpo['cor'] ?? '#2f6feb');
            if ($nome === '') responder(['erro' => 'Nome obrigatório'], 422);
            $stmt = db()->prepare('INSERT INTO tags (nome, cor) VALUES (?, ?)');
            $stmt->execute([$nome, $cor]);
            responder(['id' => (int) db()->lastInsertId()], 201);

        case 'PUT tag':
            $nome = trim($corpo['nome'] ?? '');
            if ($nome === '') responder(['erro' => 'Nome obrigatório'], 422);
            $stmt = db()->prepare('UPDATE tags SET nome = ?, cor = ? WHERE id = ?');
            $stmt->execute([$nome, trim($corpo['cor'] ?? '#2f6feb'), (int) $corpo['id']]);
            responder(['ok' => true]);

        case 'DELETE tag':
            $id = (int) $_GET['id'];
            db()->prepare('DELETE FROM tarefa_tags WHERE tag_id = ?')->execute([$id]);
            db()->prepare('DELETE FROM tags WHERE id = ?')->execute([$id]);
            responder(['ok' => true]);

        // Substitui as tags de uma tarefa: { id, tags: [ids] }
        case 'PUT tarefa-tags':
            definir_tags_tarefa((int) $corpo['id'], $corpo['tags'] ?? []);
            responder(['ok' => true]);

        // -------- Tarefas --------

        case 'POST tarefa':
            $titulo = trim($corpo['titulo'] ?? '');
            if ($titulo === '') responder(['erro' => 'Título obrigatório'], 422);
            $stmt = db()->prepare('INSERT INTO tarefas (titulo) VALUES (?)');
            $stmt->execute([$titulo]);
            $novaId = (int) db()->lastInsertId();
            definir_tags_tarefa($novaId, $corpo['tags'] ?? []);
            responder(['id' => $novaId], 201);

        case 'PUT tarefa':
            $stmt = db()->prepare('UPDATE tarefas SET titulo = ? WHERE id = ?');
            $stmt->execute([trim($corpo['titulo'] ?? ''), (int) $corpo['id']]);
            responder(['ok' => true]);

        case 'PUT tarefa-observacoes':
            $stmt = db()->prepare('UPDATE tarefas SET observacoes = ? WHERE id = ?');
            $stmt->execute([(string) ($corpo['observacoes'] ?? ''), (int) $corpo['id']]);
            responder(['ok' => true]);

        case 'PUT tarefa-prazo':
            $prazo = $corpo['prazo'] ?? null;
            $prazo = ($prazo === '' || $prazo === null) ? null : (string) $prazo;
            db()->prepare('UPDATE tarefas SET prazo = ? WHERE id = ?')->execute([$prazo, (int) $corpo['id']]);
            responder(['ok' => true]);

        // -------- Anexos (imagens) --------

        case 'POST anexo':
            $tarefaId = (int) ($_POST['tarefa_id'] ?? 0);
            $f = $_FILES['arquivo'] ?? null;
            if (!$tarefaId || !$f || $f['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) {
                responder(['erro' => 'Upload inválido'], 422);
            }
            if ($f['size'] > 15 * 1024 * 1024) {
                responder(['erro' => 'Imagem acima de 15 MB'], 422);
            }
            $info = @getimagesize($f['tmp_name']);
            $extPorTipo = [
                IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png',
                IMAGETYPE_GIF => 'gif', IMAGETYPE_WEBP => 'webp', IMAGETYPE_BMP => 'bmp',
            ];
            if (!$info || !isset($extPorTipo[$info[2]])) {
                responder(['erro' => 'Arquivo não é uma imagem suportada'], 422);
            }
            $dir = __DIR__ . '/uploads';
            if (!is_dir($dir)) @mkdir($dir, 0777, true);
            $nomeArquivo = bin2hex(random_bytes(8)) . '.' . $extPorTipo[$info[2]];
            if (!move_uploaded_file($f['tmp_name'], "$dir/$nomeArquivo")) {
                responder(['erro' => 'Não foi possível salvar a imagem'], 500);
            }
            $stmt = db()->prepare('INSERT INTO anexos (tarefa_id, arquivo, nome_original) VALUES (?, ?, ?)');
            $stmt->execute([$tarefaId, $nomeArquivo, substr((string) $f['name'], 0, 200)]);
            responder([
                'id'  => (int) db()->lastInsertId(),
                'url' => 'uploads/' . $nomeArquivo,
                'nome_original' => $f['name'],
            ], 201);

        case 'DELETE anexo':
            $id = (int) $_GET['id'];
            $stmt = db()->prepare('SELECT arquivo FROM anexos WHERE id = ?');
            $stmt->execute([$id]);
            $arq = $stmt->fetchColumn();
            if ($arq) {
                @unlink(__DIR__ . '/uploads/' . $arq);
                db()->prepare('DELETE FROM anexos WHERE id = ?')->execute([$id]);
            }
            responder(['ok' => true]);

        case 'PUT tarefa-status':
            $id = (int) $corpo['id'];
            $temSub = db()->prepare('SELECT COUNT(*) FROM subtarefas WHERE tarefa_id = ?');
            $temSub->execute([$id]);
            if ($temSub->fetchColumn() > 0) {
                responder(['erro' => 'Tarefa com subtarefas é concluída automaticamente'], 409);
            }
            definir_status_tarefa($id, (bool) $corpo['concluida']);
            responder(['ok' => true]);

        case 'DELETE tarefa':
            db()->prepare('DELETE FROM tarefas WHERE id = ?')->execute([(int) $_GET['id']]);
            responder(['ok' => true]);

        // -------- Subtarefas --------

        case 'POST subtarefa':
            $tarefaId = (int) ($corpo['tarefa_id'] ?? 0);
            $titulo = trim($corpo['titulo'] ?? '');
            if ($titulo === '') responder(['erro' => 'Título obrigatório'], 422);
            $stmt = db()->prepare('INSERT INTO subtarefas (tarefa_id, titulo) VALUES (?, ?)');
            $stmt->execute([$tarefaId, $titulo]);
            recalcular_tarefa($tarefaId);
            responder(['id' => (int) db()->lastInsertId()], 201);

        case 'PUT subtarefa-status':
            $id = (int) $corpo['id'];
            $stmt = db()->prepare('SELECT tarefa_id FROM subtarefas WHERE id = ?');
            $stmt->execute([$id]);
            $tarefaId = (int) $stmt->fetchColumn();
            db()->prepare('UPDATE subtarefas SET concluida = ? WHERE id = ?')->execute([$corpo['concluida'] ? 1 : 0, $id]);
            recalcular_tarefa($tarefaId);
            responder(['ok' => true]);

        case 'PUT subtarefa':
            $stmt = db()->prepare('UPDATE subtarefas SET titulo = ? WHERE id = ?');
            $stmt->execute([trim($corpo['titulo'] ?? ''), (int) $corpo['id']]);
            responder(['ok' => true]);

        case 'DELETE subtarefa':
            $id = (int) $_GET['id'];
            $stmt = db()->prepare('SELECT tarefa_id FROM subtarefas WHERE id = ?');
            $stmt->execute([$id]);
            $tarefaId = (int) $stmt->fetchColumn();
            db()->prepare('DELETE FROM subtarefas WHERE id = ?')->execute([$id]);
            recalcular_tarefa($tarefaId);
            responder(['ok' => true]);

        // -------- Backup --------

        case 'GET exportar':
            responder([
                'versao'      => 1,
                'exportado_em' => date('c'),
                'tarefas'     => db()->query('SELECT id, titulo, concluida, criada_em, concluida_em, observacoes, prazo FROM tarefas')->fetchAll(),
                'subtarefas'  => db()->query('SELECT id, tarefa_id, titulo, concluida, criada_em FROM subtarefas')->fetchAll(),
                'tags'        => db()->query('SELECT id, nome, cor FROM tags')->fetchAll(),
                'tarefa_tags' => db()->query('SELECT tarefa_id, tag_id FROM tarefa_tags')->fetchAll(),
                'anexos'      => db()->query('SELECT id, tarefa_id, arquivo, nome_original, criada_em FROM anexos')->fetchAll(),
            ]);

        // Substitui TODO o conteúdo pelo backup enviado.
        case 'POST importar':
            $d = $corpo;
            $pdo = db();
            $pdo->beginTransaction();
            try {
                foreach (['tarefa_tags', 'anexos', 'subtarefas', 'tarefas', 'tags'] as $tabela) {
                    $pdo->exec("DELETE FROM $tabela");
                }
                foreach ($d['tags'] ?? [] as $t) {
                    $pdo->prepare('INSERT INTO tags (id, nome, cor) VALUES (?, ?, ?)')
                        ->execute([$t['id'], $t['nome'], $t['cor'] ?? '#2f6feb']);
                }
                foreach ($d['tarefas'] ?? [] as $t) {
                    $pdo->prepare('INSERT INTO tarefas (id, titulo, concluida, criada_em, concluida_em, observacoes, prazo) VALUES (?, ?, ?, ?, ?, ?, ?)')
                        ->execute([
                            $t['id'], $t['titulo'], !empty($t['concluida']) ? 1 : 0,
                            $t['criada_em'] ?? date('Y-m-d H:i:s'), $t['concluida_em'] ?? null,
                            $t['observacoes'] ?? '', $t['prazo'] ?? null,
                        ]);
                }
                foreach ($d['anexos'] ?? [] as $a) {
                    $pdo->prepare('INSERT INTO anexos (id, tarefa_id, arquivo, nome_original, criada_em) VALUES (?, ?, ?, ?, ?)')
                        ->execute([$a['id'], $a['tarefa_id'], $a['arquivo'], $a['nome_original'] ?? null, $a['criada_em'] ?? date('Y-m-d H:i:s')]);
                }
                foreach ($d['subtarefas'] ?? [] as $s) {
                    $pdo->prepare('INSERT INTO subtarefas (id, tarefa_id, titulo, concluida, criada_em) VALUES (?, ?, ?, ?, ?)')
                        ->execute([$s['id'], $s['tarefa_id'], $s['titulo'], !empty($s['concluida']) ? 1 : 0, $s['criada_em'] ?? date('Y-m-d H:i:s')]);
                }
                foreach ($d['tarefa_tags'] ?? [] as $l) {
                    $pdo->prepare('INSERT OR IGNORE INTO tarefa_tags (tarefa_id, tag_id) VALUES (?, ?)')
                        ->execute([$l['tarefa_id'], $l['tag_id']]);
                }
                $pdo->commit();
            } catch (Throwable $e) {
                $pdo->rollBack();
                throw $e;
            }
            responder(['ok' => true]);

        default:
            responder(['erro' => 'Rota não encontrada'], 404);
    }
} catch (Throwable $e) {
    responder(['erro' => $e->getMessage()], 500);
}
