<?php
declare(strict_types=1);

/** Disposable SQLite-only fixture dialect, never production schema setup. */
function form_delivery_fixture_schema(PDO $pdo):void
{
    $sql=file_get_contents(dirname(__DIR__,2).'/migrations/024_form_email_delivery.sql');
    $sql=str_replace(['BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY','BIGINT UNSIGNED','INT UNSIGNED',' ENGINE=InnoDB'],['INTEGER PRIMARY KEY','INTEGER','INTEGER',''],$sql);
    $sql=str_replace(' INDEX idx_form_delivery_website_state (website_id,state),', '', $sql);
    $pdo->exec($sql);
    $pdo->exec('ALTER TABLE website_form_submissions ADD COLUMN source_page_id INTEGER;
        ALTER TABLE website_form_submissions ADD COLUMN source_page_title TEXT;
        ALTER TABLE website_form_submissions ADD COLUMN inbox_archived_at TEXT;
        ALTER TABLE website_form_submissions ADD COLUMN inbox_revision INTEGER NOT NULL DEFAULT 0;
        ALTER TABLE website_form_submissions ADD COLUMN inbox_reviewed_at TEXT;
        ALTER TABLE website_form_submissions ADD COLUMN choice_question TEXT;
        ALTER TABLE website_form_submissions ADD COLUMN choice_answer TEXT;
        ALTER TABLE website_form_submissions ADD COLUMN attempt_token_sha256 TEXT;
        ALTER TABLE website_form_submissions ADD COLUMN attempt_revision_id INTEGER;
        CREATE UNIQUE INDEX form_attempt_fixture ON website_form_submissions(website_id,source_page_id,attempt_token_sha256);');
    $pdo->exec('CREATE TABLE IF NOT EXISTS jobs(id INTEGER PRIMARY KEY,type TEXT,status TEXT,payload_json TEXT,attempts INTEGER,max_attempts INTEGER,available_at TEXT,created_at TEXT,updated_at TEXT,reserved_at TEXT,reserved_by TEXT,completed_at TEXT,last_error TEXT);
        CREATE TABLE IF NOT EXISTS job_attempts(id INTEGER PRIMARY KEY,job_id INTEGER,attempt_number INTEGER,status TEXT,worker_name TEXT,payload_json TEXT,started_at TEXT,finished_at TEXT,error_message TEXT);');
}
