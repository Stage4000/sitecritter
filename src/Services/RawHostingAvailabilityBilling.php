<?php
declare(strict_types=1);

namespace App\Services;

use DateTimeImmutable;
use DateTimeZone;
use PDO;
use RuntimeException;

/** First paid coverage inside an accepted lifecycle transaction. No invoice creation or collection. */
final class RawHostingAvailabilityBilling
{
    /**
     * Raw plans never become ordinary because their prepaid record is missing.
     * A paid admission marker also preserves classification if a plan changes.
     */
    public static function requiresFirstCoverage(PDO $pdo, int $serviceId): bool
    {
        if ($serviceId < 1) {
            throw new RuntimeException('Raw hosting classification could not be confirmed.');
        }
        $lock = $pdo->inTransaction() && $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
        $plan = $pdo->prepare("SELECT p.raw_hosting_pilot FROM services s JOIN plans p ON p.id=s.plan_id
            WHERE s.id=? AND s.service_type='website_hosting'" . $lock);
        $plan->execute([$serviceId]);
        $flag = $plan->fetchColumn();
        $plan->closeCursor();
        if (!in_array($flag, [0, '0', 1, '1'], true)) {
            throw new RuntimeException('Raw hosting classification could not be confirmed.');
        }
        $marker = $pdo->prepare("SELECT event_type FROM service_events
            WHERE service_id=? AND event_type='raw_hosting_prepaid' LIMIT 2" . $lock);
        $marker->execute([$serviceId]);
        $records = $marker->fetchAll(PDO::FETCH_COLUMN);
        if ($records === [] && in_array($flag, [0, '0'], true)) {
            return false;
        }
        if ($records !== ['raw_hosting_prepaid']) {
            throw new RuntimeException('Raw hosting requires one exact paid admission.');
        }
        return true;
    }

    /**
     * Called only when the protected worker accepts currently observed initial frontend
     * proof after its locked authority recheck. The enclosing lifecycle transaction
     * commits admission, first coverage and the subscription update atomically.
     *
     * @param array<mixed> $service Locked service row
     */
    public function start(PDO $pdo, array $service, int $customer, int $activation): void
    {
        if (!$pdo->inTransaction() || $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'mysql'
            || $activation < 1 || $customer < 1 || $customer !== (int) ($service['customer_id'] ?? 0)
            || ($service['status'] ?? null) !== 'active' || ($service['service_type'] ?? null) !== 'website_hosting') {
            throw new RuntimeException('Raw hosting activation requires its locked, verified service.');
        }
        $serviceId = (int) ($service['id'] ?? 0);
        if (!self::requiresFirstCoverage($pdo, $serviceId)) {
            return; // A frontend operation cannot start Builder coverage.
        }
        $this->startPeriod($pdo, $service, $customer, $activation, false);
    }

    /** Called inside the worker's guarded transaction after runtime and workspace acceptance. */
    public function startBuilder(PDO $pdo, int $serviceId, int $customer, int $websiteId): void
    {
        if (!$pdo->inTransaction() || $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'mysql'
            || $websiteId < 1 || $customer < 1 || !BuilderWorkspaceOrder::awaitingSetup($pdo, $serviceId)) {
            throw new RuntimeException('Builder coverage requires an accepted workspace.');
        }
        $ready = $pdo->prepare("SELECT s.*, pl.builder_enabled, w.builder_enrolled
            FROM services s JOIN plans pl ON pl.id=s.plan_id
            JOIN websites w ON w.service_id=s.id
            WHERE s.id=? AND s.customer_id=? AND s.status='active'
              AND w.id=? AND w.publish_status='draft' AND w.published_at IS NULL FOR UPDATE");
        $ready->execute([$serviceId, $customer, $websiteId]);
        $service = $ready->fetch(PDO::FETCH_ASSOC);
        if (!is_array($service) || !BuilderEnrollmentPolicy::allows($service + [
            'website' => ['builder_enrolled' => $service['builder_enrolled']],
        ])) {
            throw new RuntimeException('Builder workspace is not available to the customer.');
        }
        $this->startPeriod($pdo, $service, $customer, $websiteId, true);
        $current = $pdo->prepare("UPDATE services SET billing_status='current', updated_at=NOW()
            WHERE id=? AND customer_id=? AND billing_status='paid' AND status='active'");
        $current->execute([$serviceId, $customer]);
        if ($current->rowCount() !== 1) throw new RuntimeException('Builder billing status changed during setup.');
    }

    /** @param array<mixed> $service */
    private function startPeriod(PDO $pdo, array $service, int $customer, int $reference, bool $builder): void
    {
        $serviceId = (int) $service['id'];
        $query = $pdo->prepare('SELECT * FROM subscriptions WHERE service_id=? AND customer_id=? LIMIT 2 FOR UPDATE');
        $query->execute([$serviceId, $customer]);
        $subscriptions = $query->fetchAll(PDO::FETCH_ASSOC);
        $sub = $subscriptions[0] ?? null;
        if (count($subscriptions) !== 1 || !is_array($sub)
            || $sub['billing_interval'] !== 'month' || (int) $sub['interval_count'] !== 1) {
            throw new RuntimeException('Raw hosting requires one monthly subscription.');
        }
        if (BuilderWorkspaceOrder::isContract($sub) !== $builder) {
            throw new RuntimeException('Hosting coverage requires the matching activation path.');
        }
        $first = $pdo->prepare("SELECT starts_at_utc,ends_at_utc,amount_cents,currency
            FROM raw_hosting_invoice_coverage WHERE subscription_id=? AND period_kind='first' LIMIT 2");
        $first->execute([$sub['id']]);
        $prior = $first->fetchAll(PDO::FETCH_ASSOC);
        if ($prior !== []) {
            if ($builder || count($prior) !== 1) {
                throw new RuntimeException('Raw hosting activation disagrees with first coverage.');
            }
            self::assertExactFirstPeriod($sub['activated_at'] ?? null, $prior[0]);
            return; // Never reset coverage, even after later renewals.
        }
        $paid = $this->pendingPaidInvoice($pdo, $service, $sub, $customer);
        $invoice = $paid['invoice'];
        $cents = $paid['cents'];
        $currency = $paid['currency'];

        // Match subscriptions' second precision; do not derive the period from
        // the payment, queue start, or a retry's timestamp after first coverage.
        $utc = new DateTimeZone('UTC');
        $now = $pdo->query('SELECT UTC_TIMESTAMP()');
        $observed = $now === false ? false : $now->fetchColumn();
        $start = is_string($observed) ? DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $observed, $utc) : false;
        if ($start === false || $start->format('Y-m-d H:i:s') !== $observed) {
            throw new RuntimeException('Raw hosting availability clock is unavailable.');
        }
        $end = RawHostingBillingCalendar::schedule($start, $cents)['first_end']->format('Y-m-d H:i:s');
        $insert = $pdo->prepare("INSERT INTO raw_hosting_invoice_coverage
            (subscription_id,invoice_id,starts_at_utc,ends_at_utc,period_kind,amount_cents,currency,created_at_utc)
            VALUES(?,?,?,?,'first',?,?,UTC_TIMESTAMP(6))");
        $insert->execute([$sub['id'], $invoice, $observed, $end, $cents, $currency]);
        $update = $pdo->prepare("UPDATE subscriptions SET status='active',activated_at=?,current_period_starts_at=?,
            current_period_ends_at=?,next_invoice_at=?,updated_at=NOW()
            WHERE id=? AND status='pending_activation' AND activated_at IS NULL AND last_invoice_id=?");
        $update->execute([$observed, $observed, $end, $end, $sub['id'], $invoice]);
        if ($update->rowCount() !== 1) throw new RuntimeException('Raw hosting activation could not start its subscription.');
        $event = $pdo->prepare("INSERT INTO service_events(service_id,event_type,message,created_at)
            VALUES (?,?,?,NOW())");
        $event->execute([$serviceId, $builder ? 'builder_coverage_started' : 'raw_hosting_coverage_started',
            $builder ? 'Your first month started when Builder workspace #' . $reference . ' was ready.'
                : 'First prepaid period anchored to verified frontend activation #' . $reference . '.']);
    }

    /** @param array<mixed> $coverage */
    private static function assertExactFirstPeriod(mixed $activatedAt, array $coverage): void
    {
        $start = is_string($activatedAt)
            ? DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $activatedAt, new DateTimeZone('UTC'))
            : false;
        $amount = filter_var($coverage['amount_cents'] ?? null, FILTER_VALIDATE_INT,
            ['options'=>['min_range'=>RawHostingPurchasePolicy::MIN_CARD_CENTS, 'max_range'=>99999999]]);
        if ($start === false || $start->format('Y-m-d H:i:s') !== $activatedAt || $amount === false
            || ($coverage['currency'] ?? null) !== 'USD'
            || ($coverage['starts_at_utc'] ?? null) !== $start->format('Y-m-d H:i:s.u')) {
            throw new RuntimeException('Raw hosting activation disagrees with first coverage.');
        }
        $end = RawHostingBillingCalendar::schedule($start, $amount)['first_end'];
        if (($coverage['ends_at_utc'] ?? null) !== $end->format('Y-m-d H:i:s.u')) {
            throw new RuntimeException('Raw hosting activation disagrees with first coverage.');
        }
    }

    /**
     * Read the exact pending receipt before making any frontend reservation.
     * No provider call or coverage write. Final acceptance repeats the same
     * validation under its own lifecycle transaction, never using this result.
     */
    public function assertPendingInvoice(PDO $pdo, int $serviceId, int $customer): void
    {
        if ($serviceId < 1 || $customer < 1) {
            throw new RuntimeException('Raw hosting prepayment could not be confirmed.');
        }
        $lock = $pdo->inTransaction() && $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
        $owned = $pdo->prepare("SELECT id,billing_status FROM services
            WHERE id=? AND customer_id=? AND service_type='website_hosting'
              AND status IN ('runtime_ready','active')" . $lock);
        $owned->execute([$serviceId, $customer]);
        $service = $owned->fetch(PDO::FETCH_ASSOC);
        if (!is_array($service)) {
            throw new RuntimeException('Raw hosting prepayment could not be confirmed.');
        }
        $query = $pdo->prepare('SELECT * FROM subscriptions WHERE service_id=? AND customer_id=? LIMIT 2' . $lock);
        $query->execute([$serviceId, $customer]);
        $subscriptions = $query->fetchAll(PDO::FETCH_ASSOC);
        $sub = $subscriptions[0] ?? null;
        if (count($subscriptions) !== 1 || !is_array($sub)
            || $sub['billing_interval'] !== 'month' || (int) $sub['interval_count'] !== 1) {
            throw new RuntimeException('Raw hosting requires one monthly subscription.');
        }
        $prior = $pdo->prepare("SELECT 1 FROM raw_hosting_invoice_coverage
            WHERE subscription_id=? AND period_kind='first' LIMIT 1" . $lock);
        $prior->execute([$sub['id']]);
        if ($prior->fetchColumn() !== false) {
            throw new RuntimeException('Raw hosting first coverage is already recorded.');
        }
        $this->pendingPaidInvoice($pdo, $service, $sub, $customer);
    }

    /**
     * @param array<mixed> $service
     * @param array<mixed> $sub
     * @return array{invoice:int,cents:int,currency:string}
     */
    private function pendingPaidInvoice(PDO $pdo, array $service, array $sub, int $customer): array
    {
        $serviceId = (int) $service['id'];
        if (!in_array($service['billing_status'] ?? null, ['paid', 'current'], true)
            || $sub['status'] !== 'pending_activation' || $sub['activated_at'] !== null
            || $sub['current_period_starts_at'] !== null || $sub['current_period_ends_at'] !== null
            || $sub['next_invoice_at'] !== null || (int) $sub['last_invoice_id'] < 1) {
            throw new RuntimeException('Raw hosting prepayment is not awaiting its first period.');
        }
        $invoice = (int) $sub['last_invoice_id'];
        $amount = (string) $sub['current_amount'];
        $currency = (string) $sub['currency'];
        // Enforce the same dollar and card limits as the protected offer.
        // Matching ledger rows cannot make unsupported terms eligible.
        if ($currency !== 'USD' || preg_match('/\A(?:0|[1-9][0-9]{0,7})\.[0-9]{2}\z/D',$amount)!==1) {
            throw new RuntimeException('Raw hosting prepayment must use a supported USD card amount.');
        }
        try { $cents = UsdAmount::minorUnits($amount,$currency); }
        catch (RuntimeException $error) {
            throw new RuntimeException('Raw hosting prepayment must use a supported USD card amount.',0,$error);
        }
        if ($cents < RawHostingPurchasePolicy::MIN_CARD_CENTS) {
            throw new RuntimeException('Raw hosting prepayment must use a supported USD card amount.');
        }
        $payment = $pdo->prepare("SELECT i.id FROM invoices i JOIN orders o ON o.id=i.order_id
            JOIN order_items oi ON oi.order_id=o.id JOIN payments p ON p.invoice_id=i.id
            WHERE i.id=? AND i.customer_id=? AND o.customer_id=? AND oi.service_id=?
              AND i.status='paid' AND i.paid_at IS NOT NULL AND o.order_type='initial'
              AND o.status='paid' AND o.paid_at IS NOT NULL AND oi.quantity=1
              AND i.total_amount=? AND o.total_amount=i.total_amount AND oi.total_amount=i.total_amount
              AND oi.unit_amount=i.total_amount AND p.amount=i.total_amount AND p.gateway='stripe' AND p.paid_at IS NOT NULL
              AND i.currency=? AND o.currency=i.currency
              AND (SELECT COUNT(*) FROM order_items x WHERE x.order_id=o.id)=1
              AND (SELECT COUNT(*) FROM payments x WHERE x.invoice_id=i.id)=1");
        $payment->execute([$invoice, $customer, $customer, $serviceId, $amount, $currency]);
        if ((int) $payment->fetchColumn() !== $invoice) {
            throw new RuntimeException('Raw hosting first coverage requires the original settled invoice.');
        }

        return ['invoice'=>$invoice,'cents'=>$cents,'currency'=>$currency];
    }
}
