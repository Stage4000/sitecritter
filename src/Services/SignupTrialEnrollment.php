<?php
declare(strict_types=1);
namespace App\Services;

use App\Application;
use DateTimeImmutable;
use DateTimeZone;
use PDO;
use PDOStatement;
use RuntimeException;

/** Internal enrollment transaction. No public route, provisioning or payment authorization. */
final class SignupTrialEnrollment
{
    public function __construct(private readonly Application $app) {}

    /**
     * Reserve the customer's only trial and record the terms atomically.
     * Admission remains gated until expiry conversion and hosting checks are wired.
     */
    public function start(int $customerId, int $planId, int $actorUserId, mixed $consent, mixed $expectedTermsHash): int
    {
        if ($this->app->config('billing.signup_trials_enabled', false) !== true) {
            throw new RuntimeException('Signup trials are not available yet.');
        }
        if (min($customerId, $planId, $actorUserId) < 1 || $consent !== '1'
            || !is_string($expectedTermsHash) || preg_match('/\A[a-f0-9]{64}\z/D', $expectedTermsHash) !== 1
            || !PlatformSuperAdmin::isDirectSession() || $this->app->auth()->inCustomerSupport()
            || PlatformSuperAdmin::id($_SESSION['auth_user_id'] ?? null) !== $actorUserId) {
            throw new RuntimeException('Sign in directly and accept the trial billing terms.');
        }
        $pdo = $this->app->db()->pdo();
        if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'mysql' || $pdo->inTransaction() || !$pdo->beginTransaction()) {
            throw new RuntimeException('Trial enrollment requires an available transaction.');
        }
        try {
            $this->requireStorage($pdo);
            // Match offer retirement/configuration locks before taking the customer claim.
            $offer = $pdo->prepare('SELECT pl.*, pl.is_active AS plan_active, p.is_active AS product_active,
                    p.name AS product_name, p.service_type, t.trial_days, t.revision, t.enabled
                FROM plans pl JOIN products p ON p.id = pl.product_id
                LEFT JOIN signup_trial_offers t ON t.plan_id = pl.id WHERE pl.id = ? FOR UPDATE');
            $offer->execute([$planId]);
            $plan = $offer->fetch(PDO::FETCH_ASSOC);
            $this->lockActor($pdo, $customerId, $actorUserId);
            $prior = $pdo->prepare('SELECT e.*, s.customer_id AS service_customer_id, s.plan_id AS service_plan_id,
                    s.service_type FROM signup_trial_enrollments e LEFT JOIN services s ON s.id = e.service_id
                WHERE e.customer_id = ? FOR UPDATE');
            $prior->execute([$customerId]);
            $record = $prior->fetch(PDO::FETCH_ASSOC);
            if (is_array($record)) {
                // Retry never renews the clock or adopts another plan, even after offer edits.
                if ((int) $record['plan_id'] !== $planId || !hash_equals((string) $record['terms_sha256'], $expectedTermsHash)
                    || $record['service_id'] === null || (int) $record['service_customer_id'] !== $customerId
                    || (int) $record['service_plan_id'] !== $planId || $record['service_type'] !== 'website_hosting') {
                    throw new RuntimeException('This customer account has already used its signup trial.');
                }
                $serviceId = (int) $record['service_id'];
            } else {
                if (!is_array($plan) || !in_array($plan['enabled'], [1, '1'], true)) {
                    throw new RuntimeException('That trial offer is no longer available.');
                }
                $existing = $pdo->prepare('SELECT id FROM services WHERE customer_id = ? LIMIT 1 FOR UPDATE');
                $existing->execute([$customerId]);
                if ($existing->fetchColumn() !== false) {
                    throw new RuntimeException('Signup trials are only available before your first service.');
                }
                $terms = SignupTrialTerms::fromPlan($plan, (int) $plan['trial_days'], (int) $plan['revision']);
                $clock = $pdo->query('SELECT UTC_TIMESTAMP()');
                if (!$clock instanceof PDOStatement || !is_string($now = $clock->fetchColumn())) {
                    throw new RuntimeException('Trial acceptance time could not be confirmed.');
                }
                $accepted = $terms->accept($customerId, $actorUserId, $consent, $expectedTermsHash,
                    new DateTimeImmutable($now, new DateTimeZone('UTC')));
                $name = mb_substr('Trial: ' . $terms->productName . ' - ' . $terms->planName, 0, 255, 'UTF-8');
                $create = $pdo->prepare("INSERT INTO services
                    (customer_id, plan_id, name, service_type, status, billing_status, created_at, updated_at)
                    VALUES (?, ?, ?, 'website_hosting', 'trial_pending', 'trialing', UTC_TIMESTAMP(), UTC_TIMESTAMP())");
                $create->execute([$customerId, $planId, $name]);
                $serviceId = (int) $pdo->lastInsertId();
                $subscription = $pdo->prepare("INSERT INTO subscriptions
                    (customer_id, service_id, status, billing_interval, interval_count, current_amount, currency,
                        current_period_starts_at, current_period_ends_at, next_invoice_at, created_at, updated_at)
                    VALUES (?, ?, 'trialing', 'month', 1, ?, 'USD', ?, ?, ?, UTC_TIMESTAMP(), UTC_TIMESTAMP())");
                $subscription->execute([$customerId, $serviceId, $terms->paidAmount,
                    $accepted['trial_starts_at'], $accepted['trial_ends_at'], $accepted['trial_ends_at']]);
                $enroll = $pdo->prepare('INSERT INTO signup_trial_enrollments
                    (customer_id, service_id, plan_id, accepted_by, offer_revision, trial_days, paid_amount, currency,
                        terms_sha256, accepted_terms, accepted_at, trial_starts_at, trial_ends_at, created_at, updated_at)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP(), UTC_TIMESTAMP())');
                $enroll->execute([$customerId, $serviceId, $planId, $actorUserId, $terms->offerRevision, $terms->trialDays,
                    $terms->paidAmount, 'USD', $expectedTermsHash,
                    json_encode($accepted, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
                    $accepted['accepted_at'], $accepted['trial_starts_at'], $accepted['trial_ends_at']]);
                $event = $pdo->prepare("INSERT INTO service_events (service_id, event_type, message, created_at)
                    VALUES (?, 'signup_trial_accepted', 'Trial billing terms accepted; hosting admission is pending.', UTC_TIMESTAMP())");
                $event->execute([$serviceId]);
                $this->app->audit()->log($actorUserId, 'billing.signup_trial_accepted', 'service', $serviceId,
                    ['customer_id'=>$customerId, 'plan_id'=>$planId, 'offer_revision'=>$terms->offerRevision,
                        'terms_sha256'=>$expectedTermsHash, 'paid_amount'=>$terms->paidAmount, 'currency'=>'USD',
                        'trial_ends_at'=>$accepted['trial_ends_at']]);
            }
            if (!$pdo->commit()) {
                throw new RuntimeException('Trial enrollment could not be confirmed. Retry the same accepted terms.');
            }
            return $serviceId;
        } catch (\Throwable $error) {
            if ($pdo->inTransaction()) { $pdo->rollBack(); }
            throw $error;
        }
    }

    private function lockActor(PDO $pdo, int $customerId, int $actorUserId): void
    {
        $customer = $pdo->prepare("SELECT id FROM customers WHERE id = ? AND status = 'active' FOR UPDATE");
        $customer->execute([$customerId]);
        $user = $pdo->prepare('SELECT customer_id, is_active FROM users WHERE id = ? FOR UPDATE');
        $user->execute([$actorUserId]);
        $actor = $user->fetch(PDO::FETCH_ASSOC);
        // Lock membership, not just a session-cached role list or a support identity.
        $roles = $pdo->prepare('SELECT r.name FROM user_roles ur JOIN roles r ON r.id = ur.role_id
            WHERE ur.user_id = ? FOR UPDATE');
        $roles->execute([$actorUserId]);
        $names = $roles->fetchAll(PDO::FETCH_COLUMN);
        if ($customer->fetchColumn() === false || !is_array($actor) || (int) $actor['customer_id'] !== $customerId
            || !in_array($actor['is_active'], [1, '1'], true)
            || !in_array('customer', $names, true) || in_array('admin', $names, true)) {
            throw new RuntimeException('An active direct customer account is required for trial enrollment.');
        }
    }

    private function requireStorage(PDO $pdo): void
    {
        $storage = $pdo->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()
            AND ENGINE = 'InnoDB' AND TABLE_NAME IN ('customers','users','roles','user_roles','products','plans',
                'signup_trial_offers','signup_trial_enrollments','services','subscriptions','service_events','audit_logs')");
        if (!$storage instanceof PDOStatement || (int) $storage->fetchColumn() !== 12) {
            throw new RuntimeException('Trial enrollment requires transactional account and billing storage.');
        }
    }
}
