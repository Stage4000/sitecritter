<?php
declare(strict_types=1);

namespace Tests\Support;

use App\Application;
use PDO;
use RuntimeException;

/**
 * Reusable payment-side checkpoint for the protected native pilot.
 * This never prepares a runtime, grants frontend admission or starts coverage.
 */
final class RawHostingPaidOrderFixture
{
    public const BASE_URL = 'https://raw-fixture.invalid';
    public const WEBHOOK_SECRET = 'whsec_raw_fixture';

    private static function database(Application $app): PDO
    {
        $dsn = $app->config('db.dsn');
        if (getenv('MIGRATION_TEST_ALLOW_CREATE') !== '1'
            || $app->config('url') !== self::BASE_URL
            || $app->config('stripe.webhook_secret') !== self::WEBHOOK_SECRET
            || !is_string($dsn)
            || preg_match('/\Amysql:(?:unix_socket=\/[^;]+|host=127[.]0[.]0[.]1;port=[0-9]+);charset=utf8mb4;dbname=sitecritter_raw_order_[a-f0-9]{16}\z/D', $dsn) !== 1) {
            throw new RuntimeException('Explicit disposable raw payment fixture required.');
        }
        return $app->db()->pdo();
    }

    public static function settle(Application $app, int $invoice, int $customer, string $paymentStatus, int $amount): void
    {
        self::database($app);
        if ($invoice < 1 || $customer < 1 || $amount < 1 || !in_array($paymentStatus, ['paid', 'unpaid'], true)) {
            throw new RuntimeException('Invalid synthetic raw payment.');
        }
        $payload = json_encode(['type' => 'checkout.session.completed', 'data' => ['object' => [
            'id' => 'cs_disposable_raw_' . $invoice, 'object' => 'checkout.session', 'mode' => 'payment',
            'status' => 'complete', 'payment_status' => $paymentStatus, 'amount_total' => $amount, 'currency' => 'usd',
            'client_reference_id' => (string) $invoice, 'metadata' => [
                'invoice_id' => (string) $invoice, 'customer_id' => (string) $customer,
            ],
        ]]], JSON_THROW_ON_ERROR);
        $now = time();
        $signature = hash_hmac('sha256', $now . '.' . $payload, self::WEBHOOK_SECRET);
        $app->billing()->handleStripeWebhook($payload, 't=' . $now . ',v1=' . $signature);
    }

    /**
     * Read the original joined invoice/paid service before any worker claim.
     * No caller-supplied "ready" flag or service/job lookup can supply these IDs.
     *
     * @return array{customer_id:int,invoice_id:int,order_id:int,service_id:int,subscription_id:int,provision_job_id:int}
     */
    public static function queued(Application $app, int $customer, int $invoice): array
    {
        $pdo = self::database($app);
        $read = $pdo->prepare("SELECT i.order_id,s.id AS service_id,sub.id AS subscription_id
            FROM invoices i JOIN orders o ON o.id=i.order_id
            JOIN order_items oi ON oi.order_id=o.id JOIN services s ON s.id=oi.service_id
            JOIN subscriptions sub ON sub.service_id=s.id AND sub.customer_id=s.customer_id
            WHERE i.id=? AND i.customer_id=? AND o.customer_id=i.customer_id AND s.customer_id=i.customer_id
              AND i.status='paid' AND i.paid_at IS NOT NULL AND o.order_type='initial' AND o.status='paid'
              AND oi.quantity=1 AND oi.total_amount=i.total_amount AND o.total_amount=i.total_amount
              AND s.service_type='website_hosting' AND s.status='queued' AND s.billing_status='paid'
              AND sub.status='pending_activation' AND sub.last_invoice_id=i.id AND sub.activated_at IS NULL
              AND sub.current_period_starts_at IS NULL AND sub.current_period_ends_at IS NULL AND sub.next_invoice_at IS NULL
              AND (SELECT COUNT(*) FROM order_items x WHERE x.order_id=o.id)=1
              AND (SELECT COUNT(*) FROM payments p WHERE p.invoice_id=i.id)=1
              AND EXISTS(SELECT 1 FROM payments paid WHERE paid.invoice_id=i.id AND paid.gateway='stripe' AND paid.amount=i.total_amount)
              AND (SELECT COUNT(*) FROM service_events e WHERE e.service_id=s.id AND e.event_type='raw_hosting_prepaid')=1
              AND NOT EXISTS(SELECT 1 FROM raw_hosting_invoice_coverage c WHERE c.subscription_id=sub.id OR c.invoice_id=i.id)");
        $read->execute([$invoice, $customer]);
        $rows = $read->fetchAll(PDO::FETCH_ASSOC);
        if (count($rows) !== 1) {
            throw new RuntimeException('No exact queued paid raw fixture without coverage.');
        }
        $row = $rows[0];
        $service = (int) $row['service_id'];
        $queue = $pdo->prepare("SELECT id,status,payload_json FROM jobs WHERE type='service.provision'
            AND JSON_UNQUOTE(JSON_EXTRACT(payload_json,'$.service_id'))=? ORDER BY id LIMIT 2");
        $queue->execute([(string) $service]);
        $jobs = $queue->fetchAll(PDO::FETCH_ASSOC);
        if (count($jobs) !== 1 || $jobs[0]['status'] !== 'queued') {
            throw new RuntimeException('Expected one unclaimed provision job for the raw fixture.');
        }
        $job = $jobs[0];
        $payload = json_decode((string) $job['payload_json'], true, 16, JSON_THROW_ON_ERROR);
        if (!is_array($payload) || ($payload['service_id'] ?? null) !== $service || ($payload['expected_customer_id'] ?? null) !== $customer) {
            throw new RuntimeException('Unexpected raw fixture provision job binding.');
        }
        return [
            'customer_id' => $customer, 'invoice_id' => $invoice, 'order_id' => (int) $row['order_id'],
            'service_id' => $service, 'subscription_id' => (int) $row['subscription_id'], 'provision_job_id' => (int) $job['id'],
        ];
    }

    /**
     * Correlate SQL after initial acceptance. This is billing evidence only:
     * the protected harness must also use its real observer and probe the native
     * route before calling this a serving proof.
     *
     * @param array{customer_id:int,invoice_id:int,order_id:int,service_id:int,subscription_id:int,provision_job_id:int} $queued
     * @return array{activation_id:int,starts_at_utc:string,ends_at_utc:string}
     */
    public static function acceptedBilling(
        Application $app,
        array $queued,
        \App\Hosting\ClaimedJobAttempt $runtime,
        \App\Hosting\ClaimedJobAttempt $frontend,
        int $activation
    ): array {
        $pdo = self::database($app);
        if ($runtime->jobId !== $queued['provision_job_id'] || $frontend->jobId === $runtime->jobId) {
            throw new RuntimeException('Wrong raw fixture activation origin.');
        }
        $read = $pdo->prepare("SELECT a.context_json,a.receipt_json,c.starts_at_utc,c.ends_at_utc
            FROM hosting_frontend_activations a
            JOIN services s ON s.id=a.service_id
            JOIN subscriptions sub ON sub.service_id=s.id AND sub.customer_id=s.customer_id
            JOIN raw_hosting_invoice_coverage c ON c.subscription_id=sub.id
            JOIN invoices i ON i.id=c.invoice_id AND i.customer_id=s.customer_id
            JOIN order_items oi ON oi.order_id=i.order_id AND oi.service_id=s.id
            JOIN jobs frontend ON frontend.id=a.job_id
            JOIN job_attempts front_attempt ON front_attempt.id=a.attempt_id AND front_attempt.job_id=frontend.id
            JOIN jobs runtime ON runtime.id=?
            JOIN job_attempts run_attempt ON run_attempt.id=? AND run_attempt.job_id=runtime.id
            WHERE a.id=? AND a.job_id=? AND a.attempt_id=? AND s.id=? AND s.customer_id=?
              AND sub.id=? AND i.id=? AND i.order_id=? AND a.phase='accepted'
              AND s.status='active' AND runtime.type='service.provision' AND frontend.type='service.frontend_publish'
              AND runtime.status='completed' AND frontend.status='completed'
              AND run_attempt.status='completed' AND front_attempt.status='completed'
              AND sub.status='active' AND sub.last_invoice_id=i.id AND i.status='paid'
              AND c.period_kind='first' AND c.currency=i.currency AND c.amount_cents=i.total_amount * 100
              AND c.starts_at_utc=sub.activated_at AND c.starts_at_utc=sub.current_period_starts_at
              AND c.ends_at_utc=sub.current_period_ends_at AND c.ends_at_utc=sub.next_invoice_at
              AND c.starts_at_utc>=i.paid_at AND c.ends_at_utc>c.starts_at_utc
              AND (SELECT COUNT(*) FROM raw_hosting_invoice_coverage x WHERE x.subscription_id=sub.id AND x.period_kind='first')=1
              AND (SELECT COUNT(*) FROM service_events e WHERE e.service_id=s.id AND e.event_type='raw_hosting_coverage_started')=1");
        $read->execute([
            $runtime->jobId, $runtime->attemptId, $activation, $frontend->jobId, $frontend->attemptId,
            $queued['service_id'], $queued['customer_id'], $queued['subscription_id'], $queued['invoice_id'], $queued['order_id'],
        ]);
        $rows = $read->fetchAll(PDO::FETCH_ASSOC);
        if (count($rows) !== 1) {
            throw new RuntimeException('No exact accepted raw billing checkpoint.');
        }
        $row = $rows[0];
        $context = json_decode((string) $row['context_json'], true, 32, JSON_THROW_ON_ERROR);
        $receipt = json_decode((string) $row['receipt_json'], true, 16, JSON_THROW_ON_ERROR);
        if (!is_array($context) || !is_array($receipt)
            || ($context['activation_id'] ?? null) !== $activation
            || ($context['notice_activation_id'] ?? null) !== $activation || isset($context['reproof_of'])
            || ($context['service_id'] ?? null) !== $queued['service_id'] || ($context['customer_id'] ?? null) !== $queued['customer_id']
            || ($context['job_id'] ?? null) !== $frontend->jobId || ($context['attempt_id'] ?? null) !== $frontend->attemptId
            || ($context['runtime_job_id'] ?? null) !== $runtime->jobId || ($context['runtime_attempt_id'] ?? null) !== $runtime->attemptId
            || ($receipt['version'] ?? null) !== 2 || ($receipt['purpose'] ?? null) !== 'serving-frontend-v2'
            || ($receipt['generation'] ?? null) !== ($context['pins']['generation'] ?? null)
            || ($receipt['context_sha256'] ?? null) !== hash('sha256', (string) $row['context_json'])) {
            throw new RuntimeException('Raw billing checkpoint does not match its exact activation receipt.');
        }
        return ['activation_id' => $activation, 'starts_at_utc' => (string) $row['starts_at_utc'], 'ends_at_utc' => (string) $row['ends_at_utc']];
    }
}
