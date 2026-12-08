<?php

declare(strict_types=1);

// Only tracked application source is mounted; no environment file or live configuration.
spl_autoload_register(static function (string $class): void {
    if (str_starts_with($class, 'App\\')) {
        $source = __DIR__ . '/app/src/' . str_replace('\\', '/', substr($class, 4)) . '.php';
        if (is_file($source)) {
            require_once $source;
        }
    }
});

function verifyFixture(bool $condition, string $label): void
{
    if (!$condition) {
        throw new RuntimeException($label);
    }
}

$action = $argv[1] ?? '';
$dbPassword = getenv('SC_APPLICATION_DB');
$newPassword = getenv('SC_ROTATED');
verifyFixture(is_string($dbPassword) && strlen($dbPassword) === 48, 'Missing fixture account');
verifyFixture(is_string($newPassword) && strlen($newPassword) === 48, 'Missing rotated fixture password');
$app = new App\Application(['db' => [
    'dsn' => 'mysql:unix_socket=/run/mysqld/mysqld.sock;dbname=sc_imap_fixture;charset=utf8mb4',
    'user' => 'sc_mail_app_fixture',
    'pass' => $dbPassword,
    'options' => [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
], 'paths' => ['mail' => '/var/lib/sc-mail-pilot/mail'],
    'dns' => ['runtime_mode' => 'simulated'],
    'mail' => ['host' => 'mail.gamma.example', 'ip' => '192.0.2.11', 'dkim_public_key' => 'synthetic-public-key'],
]);
$email = $app->email();
$denied = static function (callable $attempt, string $reason): void {
    try {
        $attempt();
    } catch (RuntimeException $e) {
        verifyFixture($e->getMessage() === $reason, 'Unexpected mailbox rejection');
        return;
    }
    throw new RuntimeException('Unexpectedly accepted a forbidden mailbox action');
};

switch ($action) {
    case 'copy-imap-setup':
    case 'copy-smtp-setup':
        // Mirror only the two known loopback listeners in this disposable guest.
        $clientApp = new App\Application(['mail' => [
            'host' => '127.0.0.1', 'imap_port' => 11430, 'smtp_port' => 11587,
            'imap_security' => 'SSL/TLS', 'smtp_security' => 'STARTTLS', 'pop_enabled' => false,
        ]]);
        $username = $action === 'copy-imap-setup' ? 'owned.inbox@gamma.example' : 'test@alpha.example';
        echo App\Services\MailAppSetupNote::text($clientApp->email()->connectionSettings(), $username) . "\n";
        break;
    case 'create-within-seat-limit':
        $secret = getenv('SC_PROVISION');
        verifyFixture(is_string($secret) && strlen($secret) === 48, 'Missing disposable mailbox password');
        $input = ['local_part'=>'owned.inbox', 'domain_id'=>3001, 'password'=>$secret, 'quota_mb'=>256];
        $denied(static fn () => $email->createMailbox(2, 32, $input, 202), 'Service not found.');
        $id = $email->createMailbox(3, 32, $input, 302);
        verifyFixture($id > 0, 'No mailbox receipt');
        $denied(
            static fn () => $email->createMailbox(3, 32, array_replace($input, ['local_part'=>'over-limit']), 302),
            'This service has reached its purchased mailbox limit.'
        );
        $row = $app->db()->pdo()->query("SELECT id,status,mailbox_path,quota_mb FROM mailboxes WHERE service_id=32")->fetchAll(PDO::FETCH_NUM);
        verifyFixture($row == [[$id, 'queued', null, 1024]], 'Expected one unprovisioned mailbox with the fixed purchased quota');
        break;
    case 'run-only-mailbox-job':
        $job = $app->queue()->claimNext('disposable-mailbox-worker');
        verifyFixture(($job['type'] ?? null) === 'email.mailbox_provision', 'Unexpected queued job; no handler was executed');
        $email->handleMailboxProvision($job);
        verifyFixture($app->queue()->complete((int)$job['id'], (int)$job['attempt_id']), 'Provisioning attempt did not complete');
        break;
    case 'provisioned-evidence':
        $pdo = $app->db()->pdo();
        $row = $pdo->query("SELECT status,mailbox_path FROM mailboxes WHERE service_id=32")->fetchAll(PDO::FETCH_NUM);
        verifyFixture($row === [['active', '/var/lib/sc-mail-pilot/mail/service-32/domains/gamma.example/mailboxes/owned.inbox']],
            'Worker used an unexpected mailbox path or status');
        $dns = $pdo->query("SELECT r.type,r.host,r.value,r.priority FROM dns_records r JOIN dns_zones z ON z.id=r.zone_id
            WHERE z.domain_id=3001 AND z.customer_id=3 AND z.service_id=31 ORDER BY r.type,r.host")->fetchAll(PDO::FETCH_NUM);
        $expected = [
            ['A','mail','192.0.2.11',null],
            ['CNAME','autoconfig','mail.gamma.example',null],
            ['MX','@','mail.gamma.example',10],
            ['TXT','@','v=spf1 mx a:mail.gamma.example -all',null],
            ['TXT','_dmarc','v=DMARC1; p=none; rua=mailto:postmaster@gamma.example',null],
            ['TXT','default._domainkey','v=DKIM1; k=rsa; p=synthetic-public-key',null],
        ];
        sort($dns);
        sort($expected);
        verifyFixture($dns == $expected, 'The staged DNS set differs from the scoped mail guidance');
        $notifications = $pdo->query("SELECT DISTINCT status FROM jobs WHERE type='notification.deliver'")->fetchAll(PDO::FETCH_COLUMN);
        verifyFixture($notifications === ['queued'], 'Notification delivery must not be started by this fixture');
        break;
    case 'create-owned-forwarder':
        $pdo = $app->db()->pdo();
        $input = ['domain_id'=>3001, 'source_local_part'=>'owned.alias', 'destination_address'=>'owned.inbox@gamma.example'];
        $jobs = (int)$pdo->query("SELECT COUNT(*) FROM jobs WHERE type='email.mailbox_provision'")->fetchColumn();
        $denied(static fn () => $email->createForwarder(2, 32, $input, 202), 'Service not found.');
        $denied(static fn () => $email->createForwarder(3, 32, array_replace($input, ['domain_id'=>2001]), 302),
            'Attach a primary domain before setting up business email.');
        $id = $email->createForwarder(3, 32, $input, 302);
        $denied(static fn () => $email->createForwarder(3, 32, $input, 302), 'That forwarder already exists.');
        $route = $pdo->query("SELECT service_id,domain_id,source_address,destination_address,status
            FROM mail_forwarders WHERE id=" . (int)$id)->fetch(PDO::FETCH_NUM);
        verifyFixture($route == [32,3001,'owned.alias@gamma.example','owned.inbox@gamma.example','active'],
            'The saved forwarder did not retain its exact owned service and destination');
        verifyFixture((int)$pdo->query("SELECT COUNT(*) FROM mail_forwarders WHERE service_id=32")->fetchColumn() === 1,
            'A denied create left an extra forwarder');
        verifyFixture((int)$pdo->query("SELECT COUNT(*) FROM mailboxes WHERE service_id=32")->fetchColumn() === 1
            && (int)$pdo->query("SELECT COUNT(*) FROM jobs WHERE type='email.mailbox_provision'")->fetchColumn() === $jobs,
            'The forwarder consumed a purchased seat or queued an unexpected mailbox');
        verifyFixture($pdo->query("SELECT DISTINCT status FROM jobs WHERE type='notification.deliver'")->fetchAll(PDO::FETCH_COLUMN) === ['queued'],
            'Notification delivery must not be started by the forwarder fixture');
        break;
    case 'foreign':
        $denied(static fn () => $email->updateMailboxPassword(2, 12, 101, $newPassword, 202), 'Service not found.');
        $denied(static fn () => $email->updateMailboxStatus(2, 12, 101, 'suspended', 202), 'Service not found.');
        break;
    case 'suspend':
        $email->updateMailboxStatus(1, 12, 101, 'suspended', 102);
        break;
    case 'activate':
        $email->updateMailboxStatus(1, 12, 101, 'active', 102);
        break;
    case 'hold':
        $email->applyServiceHold(12, true);
        $email->applyServiceHold(12, true);
        $denied(
            static fn () => $email->updateMailboxStatus(1, 12, 101, 'active', 102),
            'This mailbox cannot be activated while its email service is on hold.'
        );
        break;
    case 'release':
        $email->applyServiceHold(12, false);
        $email->applyServiceHold(12, false);
        break;
    case 'rotate':
        $email->updateMailboxPassword(1, 12, 101, $newPassword, 102);
        break;
    case 'evidence':
        $pdo = $app->db()->pdo();
        $audit = $pdo->query('SELECT actor_user_id, action, entity_id, context_json FROM audit_logs ORDER BY id')->fetchAll(PDO::FETCH_NUM);
        $held = $pdo->query('SELECT id, status, service_hold, restore_after_service_hold FROM mailboxes WHERE id IN (101, 102, 103) ORDER BY id')->fetchAll(PDO::FETCH_NUM);
        verifyFixture($held == [[101, 'active', 0, 0], [102, 'suspended', 0, 0], [103, 'suspended', 0, 0]],
            'Release must not reopen an owner-paused or legacy ambiguous mailbox');
        $events = $pdo->query('SELECT event_type FROM service_events WHERE service_id = 12 ORDER BY id')->fetchAll(PDO::FETCH_COLUMN);
        verifyFixture($events === ['mailbox_suspended', 'mailbox_active', 'mailbox_password_updated'], 'Unexpected lifecycle events');
        verifyFixture(count($audit) === 3, 'Unexpected mailbox audit count');
        $expected = [
            ['email.mailbox_status_updated', ['service_id' => 12, 'status' => 'suspended']],
            ['email.mailbox_status_updated', ['service_id' => 12, 'status' => 'active']],
            ['email.mailbox_password_updated', ['service_id' => 12, 'customer_id' => 1]],
        ];
        foreach ($audit as $index => [$actor, $event, $entity, $context]) {
            verifyFixture((int) $actor === 102 && (int) $entity === 101 && $event === $expected[$index][0]
                && json_decode($context, true, flags: JSON_THROW_ON_ERROR) == $expected[$index][1],
                'Incorrect actor, mailbox, or audit context');
        }
        $stored = file_get_contents('/run/sc-mail-app/alpha/mailbox.json');
        verifyFixture(is_string($stored) && !str_contains($stored, $newPassword), 'Password in metadata');
        $metadata = json_decode($stored, true, flags: JSON_THROW_ON_ERROR);
        verifyFixture(($metadata['email_address'] ?? '') === 'test@alpha.example' && ($metadata['status'] ?? '') === 'active'
            && !array_key_exists('password_hash', $metadata), 'Incorrect private mailbox metadata');
        verifyFixture(!is_file('/run/sc-mail-app/beta/mailbox.json'), 'Unexpected change to adjacent mailbox metadata');
        break;
    default:
        throw new RuntimeException('Unknown fixture action');
}
