<?php
declare(strict_types=1);

/** Apply the actual additive version schema only inside disposable SQLite fixtures. */
function forum_thread_history_fixture_schema(PDO $pdo):void
{
    $sql=file_get_contents(dirname(__DIR__,2).'/migrations/091_forum_thread_versions.sql');
    if(!is_string($sql)) {throw new RuntimeException('Forum version fixture migration missing.');}
    $sql=str_replace(['BIGINT UNSIGNED','INT UNSIGNED','TINYINT(1)',' CHARACTER SET ascii COLLATE ascii_bin',' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'],
        ['INTEGER','INTEGER','INTEGER','',''],$sql);
    $sql=preg_replace('/^    KEY [^\n]+\n/m','',$sql);
    if(!is_string($sql)) {throw new RuntimeException('Forum version fixture migration could not be read.');}
    $pdo->exec('CREATE TABLE IF NOT EXISTS audit_logs(id INTEGER PRIMARY KEY,actor_user_id INTEGER,action TEXT,entity_type TEXT,entity_id INTEGER,context_json TEXT,created_at TEXT)');
    $pdo->exec($sql);
    try {$pdo->query('SELECT NOW()')->fetchColumn();}
    catch(PDOException) {
        if($pdo instanceof \Pdo\Sqlite) {$pdo->createFunction('NOW',static fn():string=>gmdate('Y-m-d H:i:s'));}
        else {$pdo->sqliteCreateFunction('NOW',static fn():string=>gmdate('Y-m-d H:i:s'));}
    }
}
