<?php

declare(strict_types=1);

function forum_reply_fixture_schema(PDO $pdo): void
{
    $pdo->exec('CREATE TABLE forum_thread_replies (
        id INTEGER PRIMARY KEY, thread_id INTEGER NOT NULL REFERENCES forum_threads(id) ON DELETE CASCADE,
        thread_revision INTEGER NOT NULL, category_revision INTEGER NOT NULL, create_key TEXT NOT NULL UNIQUE,
        body_text TEXT NOT NULL, actor_user_id INTEGER REFERENCES users(id) ON DELETE SET NULL,
        created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP)');
}
