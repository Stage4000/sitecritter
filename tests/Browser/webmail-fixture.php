<?php
declare(strict_types=1);

use App\Services\WebmailReader;
use Tests\Support\SiteConnectionFixture;

if (PHP_SAPI !== 'cli' || !isset($pdo) || !$pdo instanceof PDO) exit(1);

$pdo->exec("ALTER TABLE dns_zones ADD COLUMN domain_id INTEGER;
    ALTER TABLE dns_zones ADD COLUMN customer_id INTEGER;
    ALTER TABLE backups ADD COLUMN status TEXT NOT NULL DEFAULT 'queued';
    ALTER TABLE backups ADD COLUMN completed_at TEXT;
    ALTER TABLE mailboxes ADD COLUMN local_part TEXT;
    ALTER TABLE mailboxes ADD COLUMN password_hash TEXT;
    ALTER TABLE mailboxes ADD COLUMN native_session_generation INTEGER NOT NULL DEFAULT 1;
    UPDATE services SET status='active',billing_status='paid',suspension_reason=NULL WHERE id=10;
    UPDATE services SET parent_service_id=10,suspension_reason=NULL WHERE id=11;
    UPDATE domains SET domain_name='custom.example.invalid',status='dns_ready' WHERE id=30;
    UPDATE mailboxes SET local_part='office',domain_id=30 WHERE id=31;");
$pdo->prepare('UPDATE mailboxes SET password_hash=? WHERE id=31')->execute([
    password_hash('fictional-inbox', PASSWORD_BCRYPT, ['cost' => 4]),
]);
$root = sys_get_temp_dir() . '/mail-reader-' . bin2hex(random_bytes(8));
mkdir($root, 0700);
$config = [
    'url' => 'https://panel.example.invalid',
    'paths' => ['views' => dirname(__DIR__, 2) . '/views', 'storage' => $root],
    'mail' => ['webmail_service_id' => 11, 'webmail_imaps_host' => 'mail.example.invalid', 'host' => 'mail.example.invalid'],
];
if (($argv[2] ?? '') === 'unbound') unset($config['mail']['webmail_service_id']);
// Exercise the real dashboard and webmail routes against the same read-only records.
$pdo->exec("ALTER TABLE websites ADD COLUMN builder_enrolled INTEGER DEFAULT 0;
    ALTER TABLE websites ADD COLUMN publish_status TEXT;
    ALTER TABLE websites ADD COLUMN published_at TEXT;
    ALTER TABLE subscriptions ADD COLUMN last_invoice_id INTEGER;
    ALTER TABLE mail_forwarders ADD COLUMN status TEXT;
    CREATE TABLE import_jobs(id INTEGER,website_id INTEGER);
    CREATE TABLE website_pages(id INTEGER,website_id INTEGER,title TEXT,slug TEXT,is_homepage INTEGER,updated_at TEXT);
    CREATE TABLE notifications(id INTEGER,customer_id INTEGER,status TEXT);
    CREATE TABLE payments(id INTEGER,invoice_id INTEGER);");
$session = new SiteConnectionFixture($pdo, false, $config);
$session->webmailReader = new WebmailReader(__DIR__ . '/webmail-imap.py');
try {
    while (($line = fgets(STDIN)) !== false) {
        $input = json_decode($line, true, 16, JSON_THROW_ON_ERROR);
        $session->actor = $input['actor'] ?? 1;
        $control = $input['control'] ?? '';
        if ($control === 'hold') $pdo->exec('UPDATE services SET parent_hold_service_id = 10 WHERE id = 11');
        if ($control === 'more-inboxes') {
            $insert = $pdo->prepare("INSERT INTO mailboxes
                (id, service_id, domain_id, status, local_part, email_address, provisioned_at, mailbox_path)
                VALUES (?,11,30,'active',?,?,'2026-12-07 02:15:00','/fixture/inbox')");
            foreach ([41 => 'orders', 42 => 'events', 43 => 'guest-services', 44 => str_repeat('a', 60)] as $id => $local) {
                $insert->execute([$id, $local, $local . '@custom.example.invalid']);
            }
        }
        if ($control === 'inactive') $pdo->exec("UPDATE customers SET status = 'inactive' WHERE id = 1");
        if ($control === 'mixed') $pdo->exec('INSERT INTO user_roles VALUES(1,2)');
        if ($control === 'switch') $_SESSION['customer_support_session'] = ['support_mode' => 'admin_switch'];
        if ($control === 'preview') $_SESSION['admin_customer_preview'] = ['customer_id' => 1];
        if ($control === 'parent') $pdo->exec("UPDATE services SET status='suspended' WHERE id=10");
        if ($control === 'restored') $pdo->exec("UPDATE services SET status='active' WHERE id=10");
        if ($control === 'lookup-outage') $pdo->exec('ALTER TABLE mailboxes DROP COLUMN native_session_generation');
        if ($control === 'domain') $pdo->exec("UPDATE domains SET status='pending' WHERE id=30");
        if ($control === 'detached') $pdo->exec("UPDATE mailboxes SET mailbox_path='' WHERE id=31");
        if ($control === 'generation') $pdo->exec('UPDATE mailboxes SET native_session_generation=0 WHERE id=31');
        if ($control === 'owner') $pdo->exec('UPDATE domains SET customer_id=2 WHERE id=30');
        if ($control === 'mismatch') $pdo->exec("UPDATE mailboxes SET local_part='gallery' WHERE id=31");
        if ($control === 'rotate') {
            // A password rotation between the authenticated read and the final identity check.
            $generation = 0;
            $rotate = static function () use (&$generation): int { return ++$generation > 2 ? 2 : 1; };
            if ($pdo instanceof \Pdo\Sqlite) $pdo->createFunction('new_generation', $rotate);
            else $pdo->sqliteCreateFunction('new_generation', $rotate);
            $pdo->exec('ALTER TABLE mailboxes RENAME TO previous_mailboxes;
                CREATE VIEW mailboxes AS SELECT id, service_id, domain_id, email_address, local_part, status, quota_mb,
                    mailbox_path, service_hold, provisioned_at, password_hash, new_generation() AS native_session_generation
                FROM previous_mailboxes');
        }
        $before = $pdo->query('SELECT total_changes()')->fetchColumn();
        $pdo->exec('PRAGMA query_only=ON');
        [$status, $headers, $body] = $session->dispatch($input['method'], $input['path'], $input['form'] ?? [],
            $input['query'] ?? [], $input['headers'] ?? []);
        test_assert_same($before, $pdo->query('SELECT total_changes()')->fetchColumn());
        test_assert_same(0, $session->observer->calls);
        test_assert_true(!str_contains(serialize($_SESSION), 'fictional-inbox'));
        echo json_encode(compact('status', 'headers', 'body'), JSON_THROW_ON_ERROR) . "\n";
        $pdo->exec('PRAGMA query_only=OFF');
        unset($_SESSION['admin_customer_preview'], $_SESSION['customer_support_session']);
    }
} finally {
    $session->close();
    foreach (glob($root . '/rate-limits/*') ?: [] as $file) unlink($file);
    if (is_dir($root . '/rate-limits')) rmdir($root . '/rate-limits');
    rmdir($root);
}
