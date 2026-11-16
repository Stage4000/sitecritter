<?php

declare(strict_types=1);

function forum_reply_fixture_schema(PDO $pdo): void
{
    $pdo->exec('CREATE TABLE forum_thread_replies (
        id INTEGER PRIMARY KEY, thread_id INTEGER NOT NULL REFERENCES forum_threads(id) ON DELETE CASCADE,
        thread_revision INTEGER NOT NULL, category_revision INTEGER NOT NULL, create_key TEXT NOT NULL UNIQUE,
        body_text TEXT NOT NULL, actor_user_id INTEGER REFERENCES users(id) ON DELETE SET NULL,
        created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP);
        CREATE TABLE forum_reply_decisions (reply_id INTEGER NOT NULL REFERENCES forum_thread_replies(id) ON DELETE CASCADE,
        revision INTEGER NOT NULL,is_hidden INTEGER NOT NULL,reason TEXT NOT NULL,actor_user_id INTEGER REFERENCES users(id) ON DELETE SET NULL,
        thread_revision INTEGER NOT NULL,category_revision INTEGER NOT NULL,created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY(reply_id,revision))');
}
