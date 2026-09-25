<?php
// Conexão com o banco SQLite e criação do schema.
function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $pdo = new PDO('sqlite:' . __DIR__ . '/tarefas.db');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        $pdo->exec('PRAGMA foreign_keys = ON');
        $pdo->exec('
            CREATE TABLE IF NOT EXISTS tarefas (
                id         INTEGER PRIMARY KEY AUTOINCREMENT,
                titulo     TEXT NOT NULL,
                concluida  INTEGER NOT NULL DEFAULT 0,
                criada_em  TEXT NOT NULL DEFAULT (datetime(\'now\')),
                concluida_em TEXT
            )
        ');
        $pdo->exec('
            CREATE TABLE IF NOT EXISTS tags (
                id   INTEGER PRIMARY KEY AUTOINCREMENT,
                nome TEXT NOT NULL,
                cor  TEXT NOT NULL DEFAULT \'#2f6feb\'
            )
        ');
        $pdo->exec('
            CREATE TABLE IF NOT EXISTS tarefa_tags (
                tarefa_id INTEGER NOT NULL REFERENCES tarefas(id) ON DELETE CASCADE,
                tag_id    INTEGER NOT NULL REFERENCES tags(id) ON DELETE CASCADE,
                PRIMARY KEY (tarefa_id, tag_id)
            )
        ');
        $pdo->exec('
            CREATE TABLE IF NOT EXISTS subtarefas (
                id         INTEGER PRIMARY KEY AUTOINCREMENT,
                tarefa_id  INTEGER NOT NULL REFERENCES tarefas(id) ON DELETE CASCADE,
                titulo     TEXT NOT NULL,
                concluida  INTEGER NOT NULL DEFAULT 0,
                criada_em  TEXT NOT NULL DEFAULT (datetime(\'now\'))
            )
        ');
        $pdo->exec('
            CREATE TABLE IF NOT EXISTS anexos (
                id            INTEGER PRIMARY KEY AUTOINCREMENT,
                tarefa_id     INTEGER NOT NULL REFERENCES tarefas(id) ON DELETE CASCADE,
                arquivo       TEXT NOT NULL,
                nome_original TEXT,
                criada_em     TEXT NOT NULL DEFAULT (datetime(\'now\'))
            )
        ');
        // Migração: colunas adicionadas em bancos antigos.
        foreach ([
            'concluida_em TEXT', 'categoria_id INTEGER', 'observacoes TEXT', 'prazo TEXT',
        ] as $coluna) {
            try {
                $pdo->exec("ALTER TABLE tarefas ADD COLUMN $coluna");
            } catch (Throwable $e) {
                // Coluna já existe.
            }
        }
        migrar_categorias_para_tags($pdo);
    }
    return $pdo;
}

// Converte o modelo antigo (uma categoria por tarefa) para tags (várias por tarefa).
function migrar_categorias_para_tags(PDO $pdo): void
{
    $temCategorias = $pdo->query("SELECT name FROM sqlite_master WHERE type='table' AND name='categorias'")->fetchColumn();
    if (!$temCategorias) {
        return;
    }
    // Copia as categorias para tags (uma única vez).
    if ((int) $pdo->query('SELECT COUNT(*) FROM tags')->fetchColumn() === 0) {
        $pdo->exec('INSERT INTO tags (id, nome, cor) SELECT id, nome, cor FROM categorias');
    }
    // Copia a categoria de cada tarefa para a tabela de ligação.
    $temColuna = false;
    foreach ($pdo->query('PRAGMA table_info(tarefas)') as $col) {
        if ($col['name'] === 'categoria_id') $temColuna = true;
    }
    if ($temColuna) {
        $pdo->exec('
            INSERT OR IGNORE INTO tarefa_tags (tarefa_id, tag_id)
            SELECT id, categoria_id FROM tarefas WHERE categoria_id IS NOT NULL
        ');
        $pdo->exec('UPDATE tarefas SET categoria_id = NULL');
    }
    $pdo->exec('DROP TABLE categorias');
}

// Recalcula o status da tarefa: concluída quando existe ao menos
// uma subtarefa e todas estão concluídas.
function recalcular_tarefa(int $tarefaId): void
{
    $stmt = db()->prepare('
        SELECT COUNT(*) AS total,
               SUM(concluida) AS feitas
        FROM subtarefas WHERE tarefa_id = ?
    ');
    $stmt->execute([$tarefaId]);
    $r = $stmt->fetch();

    $total = (int) $r['total'];
    $feitas = (int) $r['feitas'];

    if ($total > 0) {
        definir_status_tarefa($tarefaId, $feitas === $total);
    }
}

// Define o status da tarefa e registra/limpa a data de conclusão,
// preservando a data original se a tarefa já estava concluída.
function definir_status_tarefa(int $tarefaId, bool $concluida): void
{
    $atual = db()->prepare('SELECT concluida FROM tarefas WHERE id = ?');
    $atual->execute([$tarefaId]);
    $jaEstava = (int) $atual->fetchColumn() === 1;

    if ($concluida) {
        $sql = $jaEstava
            ? 'UPDATE tarefas SET concluida = 1 WHERE id = ?'
            : 'UPDATE tarefas SET concluida = 1, concluida_em = datetime(\'now\', \'localtime\') WHERE id = ?';
    } else {
        $sql = 'UPDATE tarefas SET concluida = 0, concluida_em = NULL WHERE id = ?';
    }
    db()->prepare($sql)->execute([$tarefaId]);
}
