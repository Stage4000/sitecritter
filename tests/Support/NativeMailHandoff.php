<?php

declare(strict_types=1);

namespace App\Services;

use PDO;
use RuntimeException;

if (PHP_SAPI !== 'cli' || \function_exists('mail') || \function_exists('dns_get_record')) {
    throw new RuntimeException('Run only in the isolated test process with both native functions disabled.');
}

require dirname(__DIR__) . '/bootstrap.php';
require dirname(__DIR__) . '/Support/FormsDeliveryFixture.php';

/** This subprocess has neither a native mail sender nor a DNS resolver. */
final class MailProbe
{
    public static ?PDO $db = null;
    public static bool $available = false;
    public static bool $lost = false;
    public static int $calls = 0;
    public static int $queries = 0;
}

function dns_get_record(string $name, int $type): array|false
{
    ++MailProbe::$queries;
    test_assert_same(false, MailProbe::$db?->inTransaction() ?? false);
    test_assert_same(DNS_TXT, $type);
    if (!MailProbe::$available) {
        return false;
    }
    $text = match ($name) {
        'studio.test.' => 'v=spf1 ip4:192.0.2.36 -all',
        '_dmarc.studio.test.' => 'v=DMARC1; p=reject',
    };
    return [['host' => $name, 'type' => 'TXT', 'txt' => $text]];
}

function mail(string $recipient, string $subject, string $body, string|array $headers): bool
{
    ++MailProbe::$calls;
    if (MailProbe::$lost) {
        throw new RuntimeException('Synthetic acknowledgement lost.');
    }

    return true;
}

$binding = ['domain' => 'studio.test', 'ipv4' => '192.0.2.36'];
$from = 'no-reply@studio.test';
$to = 'reader@another.test';
$settings = ['transport' => 'mail', 'from_address' => $from, 'outbound' => $binding];
$forms = new FormsDeliveryTransport($settings);
$notices = TransactionalEmailService::fromConfig([
    'email_transport' => 'mail', 'mail_from_address' => $from, 'outbound' => $binding,
], []);
$send = static fn() => $notices->send($to, 'Preview ready', 'Fixture only.');
$local = new FormsDeliveryTransport(['transport' => 'log', 'from_address' => $from]);
test_assert_same('recorded', $local->send($to, 'Local control.'));
test_assert_same(0, MailProbe::$queries);
test_assert_same(0, MailProbe::$calls);
test_assert_throws($send, NotificationTransportRefused::class, 'outgoing sender');
test_assert_same(1, MailProbe::$queries);
test_assert_same(0, MailProbe::$calls);
MailProbe::$available = true;
test_assert_same('php-mail', $send()['provider']);
test_assert_same(1, MailProbe::$calls);
MailProbe::$available = false;
test_assert_throws($send, NotificationTransportRefused::class, 'outgoing sender');
test_assert_same(1, MailProbe::$calls);
test_assert_same(4, MailProbe::$queries);

foreach ([false, true] as $lost) {
    [$fixture, $app, $pdo, $request] = forms_delivery_fixture();
    try {
        MailProbe::$db = $pdo;
        MailProbe::$available = false;
        MailProbe::$calls = MailProbe::$queries = 0;
        $job = forms_delivery_queued($app, $fixture, $request);
        $worker = new FormsDeliveryService($app, $forms);
        $state = static fn() => $pdo->query('SELECT state FROM form_delivery_intents WHERE submission_id=1')->fetchColumn();
        $worker->handle($job);
        test_assert_same('failed_preflight', $state());
        test_assert_same(1, MailProbe::$queries);
        test_assert_same(0, MailProbe::$calls);
        test_assert_same(1, (int) $pdo->query('SELECT COUNT(*) FROM website_form_submissions')->fetchColumn());
        test_assert_same(true, $app->queue()->complete((int) $job['id'], (int) $job['attempt_id']));
        test_assert_same(null, $app->queue()->claimNext('no-blind-retry'));
        test_assert_same(true, $app->forms()->workspace(1, 10, submissionId: 1)['message']['email_can_retry']);
        $app->formDelivery()->retryForCustomer(1, 10, 1, 1);
        $retry = $app->queue()->claimNext('deliberate-local-retry');
        test_assert_true(is_array($retry));
        MailProbe::$available = true;
        MailProbe::$lost = $lost;
        $worker->handle($retry);
        $worker->handle($retry);
        test_assert_same($lost ? 'unknown' : 'accepted', $state());
        test_assert_same(1, MailProbe::$calls);
        test_assert_same(3, MailProbe::$queries);
        test_assert_same(false, $app->forms()->workspace(1, 10, submissionId: 1)['message']['email_can_retry']);
    } finally {
        MailProbe::$db = null;
        $fixture->cleanup();
    }
}
echo "Verified native handoff boundary\n";
