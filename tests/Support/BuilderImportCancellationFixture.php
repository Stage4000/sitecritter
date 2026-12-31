<?php

declare(strict_types=1);

use App\Application;

function builderImportCancellationFixture(
    WebsiteMediaFixture $fixture,
    Application $app,
    array $command,
    mixed &$worker
): mixed {
    $pdo = $app->db()->pdo();
    $id = (int) ($command['id'] ?? 0);
    switch ($command['op']) {
        case 'import-prepare-format':
            if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite') {
                $pdo->exec('DROP TABLE import_jobs; DROP TABLE notifications');
                $migration = file_get_contents(dirname(__DIR__, 2) . '/migrations/010_site_imports.sql');
                if ($migration === false) { throw new RuntimeException('Import schema fixture is unavailable.'); }
                $pdo->exec(str_replace('BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY', 'INTEGER PRIMARY KEY', $migration));
                $pdo->exec('CREATE TABLE notifications (id INTEGER PRIMARY KEY, customer_id INTEGER, channel TEXT, event_type TEXT,
                    subject TEXT, message TEXT, status TEXT, context_json TEXT, created_at TEXT)');
            }
            $zip = new ZipArchive();
            $archive = $fixture->root . '/synthetic-backup.zip';
            if ($zip->open($archive, ZipArchive::CREATE | ZipArchive::EXCL) !== true
                || !$zip->addFromString('synthetic-vendor-backup/restore.json', '{"backup_version":1}')
                || !$zip->addFromString('synthetic-vendor-backup/content.bin', 'Opaque synthetic fixture')
                || !$zip->close()) {
                throw new RuntimeException('Could not make a synthetic backup-shaped ZIP.');
            }
            $bytes = file_get_contents($archive);
            if ($bytes === false) { throw new RuntimeException('Synthetic ZIP not readable.'); }
            return base64_encode($bytes);
        case 'import-prepare-pages':
            $archive = $fixture->root . '/synthetic-pages.zip';
            $pages = new ZipArchive();
            if ($pages->open($archive, ZipArchive::CREATE | ZipArchive::EXCL) !== true
                || !$pages->addFromString('winter/index.html',
                    '<title>Winter studio</title><h1>Wheel throwing</h1><a href="classes/index.html">See classes</a>')
                || !$pages->addFromString('winter/classes/index.html',
                    '<title>Studio classes</title><p>First bowl on Saturday</p>')
                || !$pages->close()) {
                throw new RuntimeException('Could not create the synthetic HTML archive.');
            }
            $bytes = file_get_contents($archive);
            if ($bytes === false) { throw new RuntimeException('Synthetic pages not readable.'); }
            return base64_encode($bytes);
        case 'import-edit-while-waiting':
            $home = (int) $pdo->query('SELECT id FROM website_pages WHERE website_id=20 AND is_homepage=1')->fetchColumn();
            $app->builder()->saveDraft(1, 10, $home, [
                'title' => 'Hours revised after upload', 'slug' => '/', 'is_homepage' => '1',
                'content_mode' => 'blocks', 'block_stack_json' => json_encode([
                    ['type' => 'content', 'heading' => 'Open on Wednesday', 'body' => 'Visit from eleven.'],
                ], JSON_THROW_ON_ERROR),
            ], 7);
            return true;
        case 'import-format-state':
            return ['pages' => $pdo->query('SELECT * FROM website_pages ORDER BY id')->fetchAll(PDO::FETCH_ASSOC),
                'revisions' => $pdo->query('SELECT * FROM website_page_revisions ORDER BY id')->fetchAll(PDO::FETCH_ASSOC),
                'sites' => $pdo->query('SELECT * FROM websites ORDER BY id')->fetchAll(PDO::FETCH_ASSOC),
                'imports' => $pdo->query('SELECT id,status,last_error,imported_pages FROM import_jobs ORDER BY id')->fetchAll(PDO::FETCH_ASSOC)];
        case 'import-process-format':
            $app = $fixture->application('http://127.0.0.1:9800');
            $job = $app->queue()->claimNext('synthetic-format-import-worker');
            if ($job === null || $job['type'] !== 'site_import.process') {
                throw new RuntimeException('Expected the synthetic import job, not a notification.');
            }
            try { $app->imports()->handle($job); }
            catch (RuntimeException $error) { return $error->getMessage(); }
            return null;
        case 'import-seed':
            if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite') {
                $fields = array_column($pdo->query('PRAGMA table_info(import_jobs)')->fetchAll(PDO::FETCH_ASSOC), 'name');
                if ($fields !== [] && !in_array('service_id', $fields, true)) {
                    if ((int) $pdo->query('SELECT count(*) FROM import_jobs')->fetchColumn() !== 0) {
                        throw new RuntimeException('Expected the empty synthetic import fixture.');
                    }
                    $pdo->exec('DROP TABLE import_jobs');
                }
                $pdo->exec("CREATE TABLE IF NOT EXISTS import_jobs (id INTEGER PRIMARY KEY, service_id INTEGER, website_id INTEGER,
                    original_filename TEXT, storage_path TEXT, status TEXT, stage TEXT, started_at TEXT, completed_at TEXT,
                    imported_pages INTEGER DEFAULT 0, imported_assets INTEGER DEFAULT 0, parsed_summary_json TEXT, report_json TEXT,
                    last_error TEXT, created_at TEXT, updated_at TEXT)");
                $pdo->exec("CREATE TABLE IF NOT EXISTS job_attempts (id INTEGER PRIMARY KEY, job_id INTEGER, attempt_number INTEGER,
                    status TEXT, worker_name TEXT, payload_json TEXT, started_at TEXT, finished_at TEXT, error_message TEXT)");
            }
            $service = (int) ($command['service'] ?? 10);
            $website = [10 => 20, 11 => 21, 12 => 22][$service];
            $source = tempnam($fixture->root, 'fixture-import-');
            if ($source === false) { throw new RuntimeException('Synthetic import source could not be staged.'); }
            file_put_contents($source, '<h1>Synthetic import source; never change or delete.</h1>');
            $name = $command['name'] ?? 'Synthetic builder export.html';
            $pdo->prepare("INSERT INTO import_jobs(service_id,website_id,original_filename,storage_path,status,stage,created_at,updated_at)
                VALUES(?,?,?,?,'queued','uploaded',NOW(),NOW())")->execute([$service,$website,$name,$source]);
            $id = (int) $pdo->lastInsertId();
            $job = $app->queue()->dispatch('site_import.process', ['import_job_id' => $id], 7);
            switch ($command['variant'] ?? 'valid') {
                case 'valid': break;
                case 'swapped':
                    $pdo->prepare('UPDATE jobs SET payload_json=? WHERE id=?')->execute([json_encode(['import_job_id' => $id + 1000], JSON_THROW_ON_ERROR), $job]); break;
                case 'case-forged':
                    $pdo->prepare('UPDATE jobs SET payload_json=? WHERE id=?')->execute([json_encode(['IMPORT_JOB_ID' => $id], JSON_THROW_ON_ERROR), $job]); break;
                case 'type-forged':
                    $pdo->prepare("UPDATE jobs SET type='SITE_IMPORT.PROCESS' WHERE id=?")->execute([$job]); break;
                case 'retry':
                    $pdo->prepare('UPDATE jobs SET attempts=1 WHERE id=?')->execute([$job]); break;
                case 'duplicate':
                    $app->queue()->dispatch('site_import.process', ['import_job_id' => $id], 7); break;
                default: throw new RuntimeException('Unknown synthetic binding variant.');
            }
            return ['id' => $id, 'job' => $job];
        case 'import-state':
            $q = $pdo->prepare('SELECT id, status, stage, started_at, completed_at, imported_pages, storage_path FROM import_jobs WHERE id=?');
            $q->execute([$id]);
            $import = $q->fetch(PDO::FETCH_ASSOC);
            $source = $import['storage_path'];
            unset($import['storage_path']);
            $job = $pdo->prepare('SELECT id, status, type, payload_json, attempts, completed_at FROM jobs WHERE id=?');
            $job->execute([(int) $command['job']]);
            return ['import' => $import, 'queue' => $job->fetch(PDO::FETCH_ASSOC),
                'source' => hash_file('sha256', $source), 'ambient' => $fixture->state(),
                'cancelAudits' => (int) $pdo->query("SELECT count(*) FROM audit_logs WHERE action='site_import.cancelled'")->fetchColumn(),
                'cancelEvents' => (int) $pdo->query("SELECT count(*) FROM service_events WHERE event_type='site_import_cancelled'")->fetchColumn()];
        case 'import-late-callback':
            $app->imports()->handle(['payload' => ['import_job_id' => $id]]);
            return true;
        case 'import-claim':
            $job = $app->queue()->claimNext('direct-import-fixture-worker');
            return $job === null ? null : (int) $job['id'];
        case 'import-hold-queue':
            $pdo->beginTransaction();
            $lock = $pdo->prepare('SELECT id FROM jobs WHERE id=? FOR UPDATE');
            $lock->execute([$id]); $lock->fetchColumn();
            return true;
        case 'import-start-worker':
            $root = $fixture->root;
            $code = <<<'WORKER'
require $argv[1];
require $argv[2];
$app = WebsiteMediaFixture::open($argv[3], $argv[4]);
$job = $app->queue()->claimNext('concurrent-import-fixture-worker');
echo json_encode($job === null ? null : (int) $job['id'], JSON_THROW_ON_ERROR);
WORKER;
            $worker = proc_open([PHP_BINARY,'-r',$code,dirname(__DIR__) . '/bootstrap.php',__DIR__ . '/WebsiteMediaFixture.php',
                $root,'http://127.0.0.1:9800'], [['pipe','r'], ['pipe','w'], ['pipe','w']], $pipes);
            if (!is_resource($worker)) { throw new RuntimeException('Disposable queue worker could not start.'); }
            fclose($pipes[0]);
            $worker = [$worker, $pipes];
            return true;
        case 'import-wait':
            $needle = $command['side'] === 'worker' ? 'SELECT * FROM jobs' : 'SELECT type, status, payload_json, attempts';
            $deadline = microtime(true) + 6;
            do {
                $rows = $pdo->query('SELECT INFO,COMMAND,TIME_MS FROM information_schema.PROCESSLIST WHERE DB=DATABASE()')->fetchAll(PDO::FETCH_ASSOC);
                $blocked = array_filter($rows, static fn (array $row): bool => in_array($row['COMMAND'], ['Query','Execute'], true)
                    && (float)$row['TIME_MS'] >= 50 && str_starts_with((string)$row['INFO'], $needle)
                    && str_contains((string)$row['INFO'], 'FOR UPDATE'));
                if (!$blocked) { usleep(20000); }
            } while (!$blocked && microtime(true) < $deadline);
            if (!$blocked) { throw new RuntimeException('Import race did not reach its held queue lock: ' . $needle); }
            return true;
        case 'import-release-queue':
            $pdo->commit();
            return true;
        case 'import-finish-worker':
            [$process, $pipes] = $worker;
            $stdout = stream_get_contents($pipes[1]); $stderr = stream_get_contents($pipes[2]);
            fclose($pipes[1]); fclose($pipes[2]);
            $code = proc_close($process); $worker = null;
            if ($code !== 0) { throw new RuntimeException('Queue worker failed: ' . $stderr); }
            return json_decode($stdout, true, 4, JSON_THROW_ON_ERROR);
    }
    throw new RuntimeException('Unknown synthetic import operation.');
}
