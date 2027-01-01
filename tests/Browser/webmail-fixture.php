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
if (($argv[2] ?? '') === 'paged') {
    // Twelve newer records put the authorized address beyond the first page.
    $insert = $pdo->prepare("INSERT INTO mailboxes (id, service_id, domain_id, email_address, display_name, status,
        responder_enabled, responder_subject, responder_message) VALUES (?, 11, 30, ?, 'Archive', 'suspended', 0, '', '')");
    for ($id = 100; $id < 112; $id++) {
        $insert->execute([$id, 'archive' . $id . '@custom.example.invalid']);
    }
}
$root = sys_get_temp_dir() . '/mail-reader-' . bin2hex(random_bytes(8));
mkdir($root, 0700);
$config = [
    'url' => 'https://panel.example.invalid',
    'paths' => ['views' => dirname(__DIR__, 2) . '/views', 'storage' => $root],
    'mail' => ['webmail_service_id' => 11, 'webmail_imaps_host' => 'mail.example.invalid', 'host' => 'mail.example.invalid'],
];
if (($argv[2] ?? '') === 'unbound') unset($config['mail']['webmail_service_id']);
$mode = $argv[2] ?? '';
if (str_starts_with($mode, 'cohort')) {
    unset($config['mail']['webmail_service_id']);
    $config['mail']['webmail_service_ids'] = match ($mode) {
        'cohort-gap' => '11,,813',
        'cohort-duplicate' => '11,813,11',
        'cohort-space' => '11, 813',
        'cohort-zero' => '11,0',
        'cohort-wildcard' => '11,*',
        'cohort-leading' => '11,013',
        'cohort-overflow' => '11,' . PHP_INT_MAX . '0',
        default => '11,813,814',
    };
    if ($mode === 'cohort-ambiguous') $config['mail']['webmail_service_id'] = 11;
    if ($mode === 'cohort-wrong-host') $config['mail']['webmail_imaps_host'] = 'other.example.invalid';
    if ($mode === 'cohort-http') $config['url'] = 'http://panel.example.invalid';
    $pdo->exec("INSERT INTO services(id,customer_id,name,status,service_type,plan_id,parent_service_id,purchased_mailbox_slots)
        VALUES (813,1,'Reservations','active','email_service',2,10,1),
               (814,2,'Shipping','active','email_service',2,12,1),
               (815,1,'Settings only','active','email_service',2,10,1);
        UPDATE domains SET status='dns_ready',domain_name='foreign.example.invalid' WHERE id=32;
        ALTER TABLE mail_forwarders ADD COLUMN source_address TEXT;
        ALTER TABLE mail_forwarders ADD COLUMN destination_address TEXT;
        INSERT INTO mail_forwarders(id, service_id, domain_id, source_address, destination_address)
        VALUES (58,813,30,'info@custom.example.invalid','booking@custom.example.invalid');");
    $insert = $pdo->prepare("INSERT INTO mailboxes
        (id,status,service_id,domain_id,local_part,email_address,provisioned_at,mailbox_path,password_hash)
        VALUES (?,'active',?,?,?,?, '2026-12-08 12:00:00','/fixture/reader',?)");
    foreach ([
        [51,813,30,'booking','booking@custom.example.invalid','fictional-reservations'],
        [52,814,32,'desk','desk@foreign.example.invalid','fictional-shipping'],
        [53,815,30,'notes','notes@custom.example.invalid','fictional-notes'],
    ] as [$id, $service, $domain, $local, $address, $secret]) {
        $insert->execute([$id, $service, $domain, $local, $address,
            password_hash($secret, PASSWORD_BCRYPT, ['cost' => 4])]);
    }
}
if (str_starts_with($mode, 'cohort-actions')) {
    $config['mail']['webmail_action_service_ids'] = match ($mode) {
        'cohort-actions-bad' => '11,not-an-id',
        'cohort-actions-stale' => '11,815',
        'cohort-actions-duplicate' => '11,11',
        default => '11,814',
    };
}
if (str_starts_with($mode, 'cohort-actions-drafts')) {
    $config['mail']['webmail_draft_service_ids'] = $mode === 'cohort-actions-drafts-extra' ? '11,813' : '11,814';
}
if (str_starts_with($mode, 'cohort-files')) {
    $config['mail']['webmail_download_service_ids'] = match ($mode) {
        'cohort-files-extra' => '11,815', 'cohort-files-invalid' => '11,11',
        default => '11,813,814',
    };
}
// Exercise the real dashboard and webmail routes against the same read-only records.
$pdo->exec("ALTER TABLE websites ADD COLUMN builder_enrolled INTEGER DEFAULT 0;
    ALTER TABLE websites ADD COLUMN publish_status TEXT;
    ALTER TABLE websites ADD COLUMN published_at TEXT;
    ALTER TABLE subscriptions ADD COLUMN last_invoice_id INTEGER;
    ALTER TABLE orders ADD COLUMN status TEXT;
    ALTER TABLE orders ADD COLUMN paid_at TEXT;
    ALTER TABLE mail_forwarders ADD COLUMN status TEXT DEFAULT 'active';
    CREATE TABLE import_jobs(id INTEGER,website_id INTEGER);
    CREATE TABLE website_pages(id INTEGER,website_id INTEGER,title TEXT,slug TEXT,is_homepage INTEGER,updated_at TEXT);
    CREATE TABLE notifications(id INTEGER,customer_id INTEGER,status TEXT);
    CREATE TABLE payments(id INTEGER,invoice_id INTEGER);");
$session = new SiteConnectionFixture($pdo, false, $config);
// One disposable mailbox state across helper calls, never the application DB.
$helper = __DIR__ . '/webmail-imap.py';
if (str_starts_with($mode, 'cohort-actions')) {
    if (str_starts_with($mode, 'cohort-actions-drafts')) touch($root . '/drafts');
    symlink($helper, $root . '/fixture.py');
    $helper = $root . '/fixture.py';
}
$session->webmailReader = new WebmailReader($helper);
try {
    while (($line = fgets(STDIN)) !== false) {
        $input = json_decode($line, true, 16, JSON_THROW_ON_ERROR);
        $session->actor = $input['actor'] ?? 1;
        $control = $input['control'] ?? '';
        if ($control === 'rotated') $pdo->exec('UPDATE mailboxes SET native_session_generation=2 WHERE id=31');
        if ($control === 'hold-second') $pdo->exec('UPDATE services SET parent_hold_service_id=10 WHERE id=813');
        if ($control === 'release-second') $pdo->exec('UPDATE services SET parent_hold_service_id=NULL WHERE id=813');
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
    if (is_file($root . '/drafts')) unlink($root . '/drafts');
    if (is_link($root . '/fixture.py')) unlink($root . '/fixture.py');
    if (is_file($root . '/flags.json')) unlink($root . '/flags.json');
    foreach (glob($root . '/rate-limits/*') ?: [] as $file) unlink($file);
    if (is_dir($root . '/rate-limits')) rmdir($root . '/rate-limits');
    rmdir($root);
}
