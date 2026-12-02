<?php

declare(strict_types=1);

namespace App\Services;

use App\Application;
use DateTimeImmutable;
use PDO;
use RuntimeException;

class BillingService
{
    public function __construct(private readonly Application $app, private readonly ?StripeService $stripeService = null)
    {
    }

    public function createOrderFromPlan(int $customerId, int $planId, ?int $actorUserId, ?int $parentServiceId = null): int
    {
        return $this->createOrder($customerId, $planId, $actorUserId, $parentServiceId, null);
    }

    public function createOrderWithInboxQuantity(int $customerId, int $planId, ?int $actorUserId, ?int $parentServiceId, mixed $quantity): int
    {
        return $this->createOrder($customerId, $planId, $actorUserId, $parentServiceId, RecurringPrice::seats($quantity));
    }

    private function createOrder(int $customerId, int $planId, ?int $actorUserId, ?int $parentServiceId, ?int $quantity): int
    {
        $pdo = $this->app->db()->pdo();

        $planStatement = $pdo->prepare(
            'SELECT pl.*, p.name AS product_name, p.service_type
             FROM plans pl
             INNER JOIN products p ON p.id = pl.product_id
             WHERE pl.id = :id AND pl.is_active = 1 AND p.is_active = 1'
        );
        $planStatement->execute(['id' => $planId]);
        $plan = $planStatement->fetch(PDO::FETCH_ASSOC);

        if (!$plan) {
            throw new RuntimeException('The selected plan is not available.');
        }
        // Reject imported/corrupted or unpayable prices before any order, service
        // or invoice exists. Never silently repair or reprice stored plans.
        $price = RecurringPrice::forOrder($plan, $quantity);
        $seatPlan = ($plan['billing_model'] ?? null) === RecurringPrice::EMAIL;
        $description = $plan['product_name'] . ' / ' . $plan['name'];
        if ($seatPlan) {
            $description .= sprintf(' (%d × $%s per inbox/month)', $price['quantity'], $price['unit']);
        }

        $parentService = $this->resolveOrderParentService(
            $customerId,
            (string) $plan['service_type'],
            $parentServiceId
        );

        $pdo->beginTransaction();

        try {
            // Serialize final admission with product retirement. An order that has
            // not reserved the active offer cannot proceed after it leaves sale.
            $lock = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
            $available = $pdo->prepare('SELECT p.id FROM products p INNER JOIN plans pl ON pl.product_id = p.id
                WHERE pl.id = ? AND p.is_active = 1 AND pl.is_active = 1' . $lock);
            $available->execute([$planId]);
            if ($available->fetchColumn() === false) {
                throw new RuntimeException('The selected plan is not available.');
            }
            $orderStatement = $pdo->prepare(
                'INSERT INTO orders (customer_id, order_type, status, total_amount, currency, created_at, updated_at)
                 VALUES (:customer_id, :order_type, :status, :total_amount, :currency, NOW(), NOW())'
            );
            $orderStatement->execute([
                'customer_id' => $customerId,
                'order_type' => 'initial',
                'status' => 'pending',
                'total_amount' => $price['total'],
                'currency' => $plan['currency'],
            ]);

            $orderId = (int) $pdo->lastInsertId();

            $serviceStatement = $pdo->prepare(
                'INSERT INTO services
                    (customer_id, plan_id, name, service_type, status, billing_status, parent_service_id, created_at, updated_at)
                 VALUES
                    (:customer_id, :plan_id, :name, :service_type, :status, :billing_status, :parent_service_id, NOW(), NOW())'
            );
            $serviceStatement->execute([
                'customer_id' => $customerId,
                'plan_id' => $planId,
                'name' => $parentService
                    ? $parentService['name'] . ' - ' . $plan['product_name']
                    : $plan['product_name'] . ' - ' . $plan['name'],
                'service_type' => $plan['service_type'],
                'status' => 'awaiting_payment',
                'billing_status' => 'unpaid',
                'parent_service_id' => $parentService['id'] ?? null,
            ]);

            $serviceId = (int) $pdo->lastInsertId();
            if ($seatPlan) {
                $seats = $pdo->prepare('UPDATE services SET purchased_mailbox_slots = :slots WHERE id = :service_id AND customer_id = :customer_id');
                $seats->execute(['slots' => $price['quantity'], 'service_id' => $serviceId, 'customer_id' => $customerId]);
                if ($seats->rowCount() !== 1) {
                    throw new RuntimeException('Purchased mailbox allowance could not be recorded.');
                }
            }

            $orderItemStatement = $pdo->prepare(
                'INSERT INTO order_items (order_id, service_id, description, unit_amount, quantity, total_amount, created_at)
                 VALUES (:order_id, :service_id, :description, :unit_amount, :quantity, :total_amount, NOW())'
            );
            $orderItemStatement->execute([
                'order_id' => $orderId,
                'service_id' => $serviceId,
                'description' => $description,
                'unit_amount' => $price['unit'],
                'quantity' => $price['quantity'],
                'total_amount' => $price['total'],
            ]);

            $invoiceId = $this->insertInvoice(
                $pdo,
                $customerId,
                $orderId,
                $description,
                (string) $plan['currency'],
                (string) $price['total'],
                $this->invoiceDueAt(),
                $this->app->config('billing.initial_invoice_waivers_enabled', false) === true ? 0 : null
            );

            $subscriptionStatement = $pdo->prepare(
                'INSERT INTO subscriptions
                    (customer_id, service_id, status, billing_interval, interval_count, current_amount, currency, created_at, updated_at)
                 VALUES
                    (:customer_id, :service_id, :status, :billing_interval, :interval_count, :current_amount, :currency, NOW(), NOW())'
            );
            $subscriptionStatement->execute([
                'customer_id' => $customerId,
                'service_id' => $serviceId,
                'status' => 'pending_activation',
                'billing_interval' => 'month',
                'interval_count' => 1,
                'current_amount' => $price['total'],
                'currency' => $plan['currency'],
            ]);

            if ($seatPlan) {
                $snapshot = $pdo->prepare(
                    'UPDATE subscriptions SET billing_model = :model, billing_unit_amount = :amount, billing_quantity = :quantity
                     WHERE service_id = :service_id AND customer_id = :customer_id'
                );
                $snapshot->execute(['model' => RecurringPrice::EMAIL, 'amount' => $price['unit'], 'quantity' => $price['quantity'],
                    'service_id' => $serviceId, 'customer_id' => $customerId]);
                if ($snapshot->rowCount() !== 1) {
                    throw new RuntimeException('Subscription inbox pricing could not be recorded.');
                }
            }

            $serviceEventStatement = $pdo->prepare(
                'INSERT INTO service_events (service_id, event_type, message, created_at)
                 VALUES (:service_id, :event_type, :message, NOW())'
            );
            $serviceEventStatement->execute([
                'service_id' => $serviceId,
                'event_type' => 'created',
                'message' => 'Service created and awaiting payment.',
            ]);

            $this->app->audit()->log($actorUserId, 'billing.order_created', 'order', $orderId, [
                'invoice_id' => $invoiceId,
                'service_id' => $serviceId,
                'plan_id' => $planId,
            ]);

            $this->app->notifications()->notifyCustomer(
                $customerId,
                'billing.invoice_created',
                'New invoice created',
                'A new invoice is ready for payment so service setup can begin.',
                [
                    'invoice_id' => $invoiceId,
                    'service_id' => $serviceId,
                    'order_type' => 'initial',
                ]
            );

            $pdo->commit();
        } catch (\Throwable $throwable) {
            $pdo->rollBack();
            throw $throwable;
        }

        return $invoiceId;
    }

    /**
     * @return array<mixed>
     */
    private function resolveOrderParentService(int $customerId, string $serviceType, ?int $parentServiceId): ?array
    {
        $parentService = null;

        if ($parentServiceId !== null && $parentServiceId > 0) {
            $statement = $this->app->db()->pdo()->prepare(
                'SELECT id, customer_id, name, service_type, status
                 FROM services
                 WHERE id = :id AND customer_id = :customer_id
                 LIMIT 1'
            );
            $statement->execute([
                'id' => $parentServiceId,
                'customer_id' => $customerId,
            ]);
            $parentService = $statement->fetch(PDO::FETCH_ASSOC) ?: null;
        }

        (new ServiceHierarchyPolicy())->validateOrderParent($serviceType, $parentService);

        return $parentService;
    }

    public function stripeCheckoutEnabled(): bool
    {
        return $this->stripe()->isCheckoutConfigured();
    }

    public function startStripeCheckoutForCustomer(int $customerId, int $invoiceId, ?int $actorUserId): string
    {
        $stripe = $this->stripe();

        if (!$stripe->isCheckoutConfigured()) {
            throw new RuntimeException('Stripe checkout is not configured.');
        }

        $invoiceStatement = $this->app->db()->pdo()->prepare(
            'SELECT i.*, i.customer_id AS invoice_customer_id, o.customer_id,
                    o.currency AS order_currency, o.total_amount AS order_total_amount
             FROM invoices i
             INNER JOIN orders o ON o.id = i.order_id
             WHERE i.id = :id AND o.customer_id = :customer_id
             LIMIT 1'
        );
        $invoiceStatement->execute([
            'id' => $invoiceId,
            'customer_id' => $customerId,
        ]);
        $invoice = $invoiceStatement->fetch(PDO::FETCH_ASSOC);

        if (!$invoice || (int) $invoice['invoice_customer_id'] !== $customerId) {
            throw new RuntimeException('Invoice not found.');
        }

        if (!in_array($invoice['status'], ['unpaid', 'overdue'], true)) {
            throw new RuntimeException('Invoice is not awaiting payment.');
        }
        $amount = $this->invoiceMinorUnits($invoice, $stripe);
        $this->assertCheckoutSubscriptions((int) $invoice['order_id'], $customerId, $stripe);

        $baseUrl = rtrim((string) $this->app->config('url', ''), '/');

        if ($baseUrl === '') {
            throw new RuntimeException('Application URL is required to create Stripe checkout sessions.');
        }

        // Commit the durable exposure claim before starting any provider request.
        $this->claimStripeCheckoutExposure($customerId, $invoiceId);
        $session = $stripe->createCheckoutSession(
            (int) $invoice['id'],
            $customerId,
            (string) $invoice['currency'],
            $amount,
            $baseUrl . '/dashboard?payment=success',
            $baseUrl . '/dashboard?payment=cancelled'
        );

        $this->app->audit()->log($actorUserId, 'billing.stripe_checkout_started', 'invoice', $invoiceId, [
            'stripe_session_id' => $session['id'],
            'customer_id' => $customerId,
        ]);

        return (string) $session['url'];
    }

    private function claimStripeCheckoutExposure(int $customerId, int $invoiceId): void
    {
        $pdo = $this->app->db()->pdo();
        $driver = (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        if ($pdo->inTransaction() || !in_array($driver, ['mysql', 'sqlite'], true)) {
            throw new RuntimeException('Checkout requires a committed invoice reservation.');
        }
        $pdo->beginTransaction();
        try {
            if ($driver === 'sqlite') {
                $reserve = $pdo->prepare('UPDATE invoices SET id = id WHERE id = ? AND customer_id = ?');
                $reserve->execute([$invoiceId, $customerId]);
            }
            $locked = $pdo->prepare('SELECT status FROM invoices WHERE id = ? AND customer_id = ?' . ($driver === 'mysql' ? ' FOR UPDATE' : ''));
            $locked->execute([$invoiceId, $customerId]);
            if (!in_array($locked->fetchColumn(), ['unpaid', 'overdue'], true)) {
                throw new RuntimeException('Invoice is not awaiting payment.');
            }
            // Repeat checkout attempts may start, but none can undo exposure.
            $write = $pdo->prepare('UPDATE invoices SET stripe_checkout_exposure = 1 WHERE id = ? AND customer_id = ?');
            $write->execute([$invoiceId, $customerId]);
            if (!$pdo->commit()) {
                throw new RuntimeException('Checkout reservation could not be confirmed.');
            }
        } catch (\Throwable $error) {
            self::rollBackIfOpen($pdo);
            throw $error;
        }
    }

    /** A driver may abort the transaction when a statement or commit fails. */
    private static function rollBackIfOpen(PDO $pdo): void
    {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
    }

    /** @return array<mixed>|null */
    public function initialWaiverCandidate(int $serviceId): ?array
    {
        if ($this->app->config('billing.initial_invoice_waivers_enabled', false) !== true
            || (new PlatformSuperAdmin($this->app))->currentAccess() === null) {
            return null;
        }
        $statement = $this->app->db()->pdo()->prepare(
            "SELECT i.id, i.total_amount FROM invoices i
             INNER JOIN orders o ON o.id = i.order_id
             INNER JOIN order_items oi ON oi.order_id = o.id
             INNER JOIN services s ON s.id = oi.service_id
             WHERE s.id = ? AND s.status = 'awaiting_payment' AND s.billing_status = 'unpaid'
               AND s.customer_id = o.customer_id AND o.customer_id = i.customer_id
               AND o.order_type = 'initial' AND o.status = 'pending'
               AND i.status = 'unpaid' AND i.stripe_checkout_exposure = 0
               AND (SELECT COUNT(*) FROM order_items WHERE order_id = o.id) = 1
               AND (SELECT COUNT(*) FROM invoices WHERE order_id = o.id) = 1
             LIMIT 2"
        );
        $statement->execute([$serviceId]);
        $invoices = $statement->fetchAll(PDO::FETCH_ASSOC);
        return count($invoices) === 1 ? $invoices[0] : null;
    }

    public function waiveInitialInvoice(int $serviceId, int $invoiceId, int $actorId, string $reason): void
    {
        $reason = trim($reason);
        if ($reason === '' || strlen($reason) > 280 || preg_match('/[\x00-\x1f\x7f]/u', $reason) !== 0
            || $this->app->config('billing.initial_invoice_waivers_enabled', false) !== true) {
            throw new RuntimeException('A valid administrative waiver reason is required.');
        }
        $pdo = $this->app->db()->pdo();
        if ($pdo->inTransaction() || $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'mysql') {
            throw new RuntimeException('Invoice waiver requires transactional storage.');
        }
        $engines = $pdo->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()
            AND ENGINE = 'InnoDB' AND TABLE_NAME IN ('invoices','orders','order_items','payments','services','subscriptions',
                'service_events','audit_logs','notifications','jobs','platform_owner','platform_super_admin_grants','users','roles','user_roles')");
        if (!$engines instanceof \PDOStatement || (int) $engines->fetchColumn() !== 15 || !$pdo->beginTransaction()) {
            throw new RuntimeException('Invoice waiver requires transactional storage.');
        }
        try {
            if (PlatformSuperAdmin::ownerId($pdo, true) === null
                || (new PlatformSuperAdmin($this->app))->currentAccess() === null
                || PlatformSuperAdmin::id($this->app->auth()->user()['id'] ?? null) !== $actorId) {
                throw new RuntimeException('Invoice waiver is not authorized.');
            }
            // Lock the same invoice row that a Checkout request must reserve.
            $query = $pdo->prepare('SELECT i.*, o.customer_id AS order_customer_id, o.order_type,
                o.status AS order_status, o.paid_at AS order_paid_at, o.currency AS order_currency, o.total_amount AS order_total_amount
                FROM invoices i INNER JOIN orders o ON o.id = i.order_id WHERE i.id = ? FOR UPDATE');
            $query->execute([$invoiceId]);
            $invoice = $query->fetch(PDO::FETCH_ASSOC);
            if (!$invoice || $invoice['stripe_checkout_exposure'] === null || (string) $invoice['stripe_checkout_exposure'] !== '0'
                || $invoice['status'] !== 'unpaid' || $invoice['paid_at'] !== null
                || $invoice['order_type'] !== 'initial' || $invoice['order_status'] !== 'pending' || $invoice['order_paid_at'] !== null
                || (int) $invoice['customer_id'] !== (int) $invoice['order_customer_id']) {
                throw new RuntimeException('This invoice is not eligible for a waiver.');
            }
            $this->invoiceMinorUnits($invoice, $this->stripe());
            $orderId = (int) $invoice['order_id'];
            $query = $pdo->prepare('SELECT oi.service_id, s.customer_id, s.status, s.billing_status
                FROM order_items oi INNER JOIN services s ON s.id = oi.service_id WHERE oi.order_id = ? FOR UPDATE');
            $query->execute([$orderId]);
            $items = $query->fetchAll(PDO::FETCH_ASSOC);
            $item = $items[0] ?? null;
            $query = $pdo->prepare('SELECT id FROM invoices WHERE order_id = ? FOR UPDATE');
            $query->execute([$orderId]);
            $invoices = $query->fetchAll(PDO::FETCH_COLUMN);
            $query = $pdo->prepare('SELECT id FROM payments WHERE invoice_id = ? LIMIT 1 FOR UPDATE');
            $query->execute([$invoiceId]);
            if (count($invoices) !== 1 || $query->fetchColumn() !== false || count($items) !== 1 || $item === null
                || (int) $item['service_id'] !== $serviceId || (int) $item['customer_id'] !== (int) $invoice['customer_id']
                || $item['status'] !== 'awaiting_payment' || $item['billing_status'] !== 'unpaid') {
                throw new RuntimeException('This invoice does not belong to one eligible service.');
            }
            $this->assertCheckoutSubscriptions($orderId, (int) $invoice['customer_id'], $this->stripe());
            $subscription = $this->requireSubscription($pdo, $serviceId);
            if ($subscription['status'] !== 'pending_activation' || $subscription['activated_at'] !== null) {
                throw new RuntimeException('This service has already entered its billing cycle.');
            }
            $pdo->prepare("UPDATE invoices SET status = 'waived', updated_at = NOW() WHERE id = ?")->execute([$invoiceId]);
            $pdo->prepare("UPDATE orders SET status = 'waived', updated_at = NOW() WHERE id = ?")->execute([$orderId]);
            $this->app->serviceLifecycle()->queueProvisioning($serviceId, $actorId, true);
            $this->activateSubscription($pdo, $serviceId, $invoiceId);
            $this->app->audit()->log($actorId, 'billing.initial_invoice_waived', 'invoice', $invoiceId, [
                'invoice_id' => $invoiceId, 'order_id' => $orderId, 'service_id' => $serviceId,
                'customer_id' => (int) $invoice['customer_id'], 'reason' => $reason,
            ]);
            if (!$pdo->commit()) {
                throw new RuntimeException('Invoice waiver could not be confirmed.');
            }
        } catch (\Throwable $error) {
            if ($pdo->inTransaction()) { $pdo->rollBack(); }
            throw $error;
        }
    }

    public function handleStripeWebhook(string $payload, string $signatureHeader): void
    {
        $stripe = $this->stripe();

        if (!$stripe->isWebhookConfigured()) {
            throw new RuntimeException('Stripe webhook secret is not configured.');
        }

        $event = $stripe->verifyAndParseWebhook($payload, $signatureHeader);
        if ($this->isSiteCritterDev() && ($event['livemode'] ?? null) !== false) {
            throw new RuntimeException('This development site accepts only Stripe test-mode events.');
        }
        $eventType = (string) ($event['type'] ?? '');

        if (!in_array($eventType, ['checkout.session.completed', 'checkout.session.async_payment_succeeded'], true)) {
            return;
        }
        $session = $event['data']['object'] ?? null;
        if (!is_array($session)) {
            throw new RuntimeException('Stripe payment confirmation is invalid.');
        }
        // Completing Checkout can precede payment for delayed methods. Acknowledge
        // that event without fulfillment; only a subsequent paid event can settle.
        if ($eventType === 'checkout.session.completed' && ($session['payment_status'] ?? null) === 'unpaid') {
            return;
        }
        $metadata = $session['metadata'] ?? null;
        if (!is_array($metadata)) {
            throw new RuntimeException('Stripe payment confirmation is invalid.');
        }
        $invoiceId = $this->stripeMetadataId($metadata['invoice_id'] ?? null);
        $customerId = $this->stripeMetadataId($metadata['customer_id'] ?? null);
        $reference = $session['id'] ?? null;
        if (($session['object'] ?? null) !== 'checkout.session' || ($session['mode'] ?? null) !== 'payment'
            || ($session['status'] ?? null) !== 'complete' || ($session['payment_status'] ?? null) !== 'paid'
            || !is_string($reference) || !preg_match('/\Acs_[A-Za-z0-9_]{1,240}\z/D', $reference)
            || !is_int($session['amount_total'] ?? null) || $session['amount_total'] < 1
            || !is_string($session['currency'] ?? null) || !preg_match('/\A[a-z]{3}\z/D', $session['currency'])
            || (isset($session['client_reference_id']) && $session['client_reference_id'] !== (string) $invoiceId)) {
            throw new RuntimeException('Stripe payment confirmation is invalid.');
        }
        $this->payInvoiceInternal($invoiceId, null, $customerId, 'stripe', $reference, $session);
    }

    private function stripeMetadataId(mixed $value): int
    {
        if (!is_string($value) || !preg_match('/\A[1-9][0-9]*\z/D', $value)) {
            throw new RuntimeException('Stripe payment confirmation is invalid.');
        }
        $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($id === false) { throw new RuntimeException('Stripe payment confirmation is invalid.'); }
        return $id;
    }

    /**
     * @return array<mixed>
     */
    public function listSubscriptionsForCustomer(int $customerId): array
    {
        $statement = $this->app->db()->pdo()->prepare(
            'SELECT sub.*, s.name AS service_name, s.status AS service_status, s.billing_status,
                    p.name AS product_name, pl.name AS plan_name
             FROM subscriptions sub
             INNER JOIN services s ON s.id = sub.service_id
             INNER JOIN plans pl ON pl.id = s.plan_id
             INNER JOIN products p ON p.id = pl.product_id
             WHERE sub.customer_id = :customer_id
             ORDER BY sub.id DESC'
        );
        $statement->execute(['customer_id' => $customerId]);

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    public function queueRenewalSweep(?int $actorUserId): int
    {
        return $this->app->queue()->dispatch('billing.renewal_sweep', [], $actorUserId);
    }

    public function queueCollectionsSweep(?int $actorUserId): int
    {
        return $this->app->queue()->dispatch('billing.collections_sweep', [], $actorUserId);
    }

    /**
     * @param array<mixed> $job
     */
    public function handleRenewalSweep(array $job): void
    {
        $statement = $this->app->db()->query(
            "SELECT sub.*, s.name AS service_name, s.status AS service_status,
                    p.name AS product_name, pl.name AS plan_name
             FROM subscriptions sub
             INNER JOIN services s ON s.id = sub.service_id
             INNER JOIN plans pl ON pl.id = s.plan_id
             INNER JOIN products p ON p.id = pl.product_id
             WHERE sub.status = 'active'
               AND sub.next_invoice_at IS NOT NULL
               AND sub.next_invoice_at <= NOW()
               AND s.status <> 'terminated'
               AND NOT EXISTS (
                    SELECT 1
                    FROM order_items oi
                    INNER JOIN orders o ON o.id = oi.order_id
                    INNER JOIN invoices i ON i.order_id = o.id
                    WHERE oi.service_id = sub.service_id
                      AND i.status IN ('unpaid', 'overdue')
               )"
        );
        $subscriptions = $statement->fetchAll(PDO::FETCH_ASSOC);

        foreach ($subscriptions as $subscription) {
            $this->createRenewalInvoice($subscription);
        }
    }

    /**
     * @param array<mixed> $job
     */
    public function handleCollectionsSweep(array $job): void
    {
        $this->markInvoicesOverdue();
        $this->queueBillingSuspensions();
    }

    /** @param array<mixed> $session Verified signed payment snapshot, never customer input. */
    private function payInvoiceInternal(
        int $invoiceId,
        ?int $actorUserId,
        ?int $expectedCustomerId,
        string $gateway,
        string $reference,
        array $session
    ): void {
        if ($gateway !== 'stripe') {
            throw new RuntimeException('Invoice settlement is restricted to Stripe webhook events.');
        }

        $pdo = $this->app->db()->pdo();
        $driver = (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        if (!in_array($driver, ['mysql', 'sqlite'], true)) {
            throw new RuntimeException('Invoice settlement requires a transactional supported database.');
        }
        if ($driver === 'mysql') {
            $engines = $pdo->prepare("SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()
                AND TABLE_NAME IN ('invoices','orders','order_items','payments','services','subscriptions','service_events','audit_logs','notifications','jobs')");
            $engines->execute();
            $tables = $engines->fetchAll(PDO::FETCH_COLUMN);
            if (count($tables) !== 10 || array_filter($tables, static fn ($engine): bool => strtoupper((string) $engine) !== 'INNODB') !== []) {
                throw new RuntimeException('Invoice settlement requires transactional InnoDB tables.');
            }
        }
        // Begin before reading status, so concurrent signed deliveries cannot both
        // observe an unpaid invoice and advance its subscription twice.
        $pdo->beginTransaction();
        try {
            if ($driver === 'sqlite') {
                $reserve = $pdo->prepare('UPDATE invoices SET id = id WHERE id = :id');
                $reserve->execute(['id' => $invoiceId]);
            }
            $invoiceStatement = $pdo->prepare(
                'SELECT i.*, i.customer_id AS invoice_customer_id, o.customer_id, o.id AS order_id, o.order_type,
                        o.currency AS order_currency, o.total_amount AS order_total_amount
                 FROM invoices i
                 INNER JOIN orders o ON o.id = i.order_id
                 WHERE i.id = :id
                 LIMIT 1' . ($driver === 'mysql' ? ' FOR UPDATE' : '')
            );
            $invoiceStatement->execute(['id' => $invoiceId]);
            $invoice = $invoiceStatement->fetch(PDO::FETCH_ASSOC);

            if (!$invoice) {
                throw new RuntimeException('Invoice not found.');
            }

            if ($expectedCustomerId !== null && (int) $invoice['customer_id'] !== $expectedCustomerId) {
                throw new RuntimeException('Invoice not found.');
            }

            if ((int) $invoice['invoice_customer_id'] !== (int) $invoice['customer_id']
                || $session['amount_total'] !== $this->invoiceMinorUnits($invoice, $this->stripe())
                || $session['currency'] !== $this->stripe()->normalizeCurrency((string) $invoice['currency'])) {
                throw new RuntimeException('Stripe payment does not match the invoice.');
            }
            if ($invoice['status'] === 'paid') {
                $pdo->commit();
                return;
            }
            if (!in_array($invoice['status'], ['unpaid', 'overdue'], true)) {
                throw new RuntimeException('Invoice is not awaiting payment.');
            }

            $serviceStatement = $pdo->prepare(
                'SELECT oi.service_id, s.customer_id AS service_customer_id, s.status AS service_status, s.suspension_reason
                 FROM order_items oi
                 INNER JOIN services s ON s.id = oi.service_id
                 WHERE oi.order_id = :order_id
                 ORDER BY s.id' . ($driver === 'mysql' ? ' FOR UPDATE' : '')
            );
            $serviceStatement->execute(['order_id' => $invoice['order_id']]);
            $services = $serviceStatement->fetchAll(PDO::FETCH_ASSOC);

            if (!$services) {
                throw new RuntimeException('Invoice is not linked to a service.');
            }
            $seenServiceIds = [];
            foreach ($services as $service) {
                if ((int) $service['service_customer_id'] !== (int) $invoice['customer_id']) {
                    throw new RuntimeException('Invoice service ownership does not match.');
                }
                $id = (int) $service['service_id'];
                if (isset($seenServiceIds[$id])) { throw new RuntimeException('Invoice has duplicate service items.'); }
                $seenServiceIds[$id] = true;
            }

            $paymentStatement = $pdo->prepare(
                'INSERT INTO payments (invoice_id, amount, gateway, reference, paid_at, created_at)
                 VALUES (:invoice_id, :amount, :gateway, :reference, NOW(), NOW())'
            );

            $paymentStatement->execute([
                'invoice_id' => $invoiceId,
                'amount' => $invoice['total_amount'],
                'gateway' => $gateway,
                'reference' => $reference,
            ]);

            $updateInvoice = $pdo->prepare(
                'UPDATE invoices SET status = :status, paid_at = NOW(), updated_at = NOW() WHERE id = :id'
            );
            $updateInvoice->execute([
                'status' => 'paid',
                'id' => $invoiceId,
            ]);

            $updateOrder = $pdo->prepare(
                'UPDATE orders SET status = :status, paid_at = NOW(), updated_at = NOW() WHERE id = :id'
            );
            $updateOrder->execute([
                'status' => 'paid',
                'id' => $invoice['order_id'],
            ]);

            foreach ($services as $service) {
                $serviceId = (int) $service['service_id'];

                if ($invoice['order_type'] === 'initial') {
                    $this->app->serviceLifecycle()->queueProvisioning($serviceId, $actorUserId);
                    $this->activateSubscription($pdo, $serviceId, $invoiceId);
                    continue;
                }

                if ($invoice['order_type'] === 'renewal') {
                    $shouldReactivate = $this->settleRenewalPayment($pdo, $serviceId, $invoiceId, (int) $invoice['customer_id']);

                    if ($shouldReactivate) {
                        $this->queuePaidReactivation($serviceId, (int) $invoice['customer_id'], $invoiceId, $actorUserId,
                            hash('sha256', (string) ($service['suspension_reason'] ?? '')));
                    }
                }
            }

            $this->app->audit()->log($actorUserId, 'billing.invoice_paid', 'invoice', $invoiceId, [
                'order_id' => $invoice['order_id'],
                'order_type' => $invoice['order_type'],
                'service_ids' => array_map(static fn (array $service): int => (int) $service['service_id'], $services),
            ]);

            $this->app->notifications()->notifyCustomer(
                (int) $invoice['customer_id'],
                'billing.invoice_paid',
                'Payment received',
                $invoice['order_type'] === 'renewal'
                    ? 'We received your renewal payment and updated your subscription.'
                    : 'We received your payment and started service provisioning.',
                [
                    'invoice_id' => $invoiceId,
                    'order_id' => $invoice['order_id'],
                    'order_type' => $invoice['order_type'],
                    'service_ids' => array_map(static fn (array $service): int => (int) $service['service_id'], $services),
                ]
            );

            $pdo->commit();
        } catch (\Throwable $throwable) {
            if ($pdo->inTransaction()) { $pdo->rollBack(); }
            throw $throwable;
        }
    }

    /** @param array<mixed> $invoice */
    private function invoiceMinorUnits(array $invoice, StripeService $stripe): int
    {
        $currency = $stripe->normalizeCurrency((string) $invoice['currency']);
        if ($currency !== $stripe->normalizeCurrency((string) $invoice['order_currency'])) {
            throw new RuntimeException('Invoice currency does not match its order.');
        }
        $amount = $stripe->toMinorUnits((string) $invoice['total_amount'], $currency);
        if ($amount !== $stripe->toMinorUnits((string) $invoice['order_total_amount'], $currency)) {
            throw new RuntimeException('Invoice amount does not match its order.');
        }
        return $amount;
    }

    private function assertCheckoutSubscriptions(int $orderId, int $customerId, StripeService $stripe): void
    {
        $statement = $this->app->db()->pdo()->prepare(
            'SELECT oi.service_id, s.customer_id AS service_customer_id,
                    sub.customer_id AS subscription_customer_id, sub.currency AS subscription_currency
             FROM order_items oi
             INNER JOIN services s ON s.id = oi.service_id
             LEFT JOIN subscriptions sub ON sub.service_id = s.id
             WHERE oi.order_id = :order_id'
        );
        $statement->execute(['order_id' => $orderId]);
        $services = $statement->fetchAll(PDO::FETCH_ASSOC);
        if ($services === []) { throw new RuntimeException('Invoice is not linked to a service.'); }
        $seen = [];
        foreach ($services as $service) {
            $id = (int) $service['service_id'];
            if ((int) $service['service_customer_id'] !== $customerId || (int) $service['subscription_customer_id'] !== $customerId || isset($seen[$id])) {
                throw new RuntimeException('Invoice service or subscription binding does not match.');
            }
            $stripe->normalizeCurrency((string) $service['subscription_currency']);
            $seen[$id] = true;
        }
    }

    /** SQL-only handoff inside the owned settlement transaction, with the service locked. */
    private function queuePaidReactivation(int $serviceId, int $customerId, int $invoiceId, ?int $actorUserId, string $releaseReasonSha256): void
    {
        $service = $this->app->services()->forAdmin($serviceId);
        if (!$service || (int) $service['customer_id'] !== $customerId) {
            throw new RuntimeException('Invoice service ownership does not match.');
        }
        $payload = ['service_id' => $serviceId, 'expected_customer_id' => $customerId, 'paid_invoice_id' => $invoiceId];
        if ($service['service_type'] === 'website_hosting' && !BuilderEnrollmentPolicy::allows($service)) {
            try {
                // Capability/target validation only. Never reconcile a host in a payment transaction.
                $this->app->hostingRuntime()->preflight($service, 'reactivate');
            } catch (RuntimeException) {
                $this->app->audit()->log($actorUserId, 'billing.reactivation_blocked', 'service', $serviceId, [
                    'invoice_id' => $invoiceId,
                    'reason' => 'Custom-site reactivation requires a hosting runtime adapter.',
                ]);
                return;
            }
            // Supplied by the settlement's locked service row, not a later query.
            $payload['release_suspension_reason_sha256'] = $releaseReasonSha256;
        }
        $this->app->serviceLifecycle()->markReactivating($serviceId);
        $this->app->queue()->dispatch('service.reactivate', $payload, $actorUserId);
    }

    private function activateSubscription(PDO $pdo, int $serviceId, int $invoiceId): void
    {
        $subscription = $this->requireSubscription($pdo, $serviceId);
        $this->stripe()->normalizeCurrency((string) $subscription['currency']);
        $periodStart = new DateTimeImmutable();
        $periodEnd = $this->addBillingInterval($periodStart, (string) $subscription['billing_interval'], (int) $subscription['interval_count']);

        $update = $pdo->prepare(
            'UPDATE subscriptions
             SET status = :status,
                 activated_at = COALESCE(activated_at, NOW()),
                 current_period_starts_at = :current_period_starts_at,
                 current_period_ends_at = :current_period_ends_at,
                 next_invoice_at = :next_invoice_at,
                 last_invoice_id = :last_invoice_id,
                 updated_at = NOW()
             WHERE id = :id'
        );
        $update->execute([
            'status' => 'active',
            'current_period_starts_at' => $this->formatDate($periodStart),
            'current_period_ends_at' => $this->formatDate($periodEnd),
            'next_invoice_at' => $this->formatDate($periodEnd),
            'last_invoice_id' => $invoiceId,
            'id' => $subscription['id'],
        ]);

        $serviceUpdate = $pdo->prepare(
            'UPDATE services SET billing_status = :billing_status, updated_at = NOW() WHERE id = :id'
        );
        $serviceUpdate->execute([
            'billing_status' => 'current',
            'id' => $serviceId,
        ]);

        $event = $pdo->prepare(
            'INSERT INTO service_events (service_id, event_type, message, created_at)
             VALUES (:service_id, :event_type, :message, NOW())'
        );
        $event->execute([
            'service_id' => $serviceId,
            'event_type' => 'subscription_activated',
            'message' => 'Subscription activated and billing cycle started.',
        ]);
    }

    private function settleRenewalPayment(PDO $pdo, int $serviceId, int $invoiceId, int $customerId): bool
    {
        $statement = $pdo->prepare(
            'SELECT sub.*, s.status AS service_status, s.suspension_reason
             FROM subscriptions sub
             INNER JOIN services s ON s.id = sub.service_id
             WHERE sub.service_id = :service_id
             LIMIT 1' . ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '')
        );
        $statement->execute(['service_id' => $serviceId]);
        $subscription = $statement->fetch(PDO::FETCH_ASSOC);

        if (!$subscription) {
            throw new RuntimeException('Subscription not found for service.');
        }
        if ((int) $subscription['customer_id'] !== $customerId) {
            throw new RuntimeException('Invoice subscription ownership does not match.');
        }
        $this->stripe()->normalizeCurrency((string) $subscription['currency']);

        $periodStart = $subscription['current_period_ends_at']
            ? new DateTimeImmutable((string) $subscription['current_period_ends_at'])
            : new DateTimeImmutable();
        $now = new DateTimeImmutable();

        if ($periodStart < $now) {
            $periodStart = $now;
        }

        $periodEnd = $this->addBillingInterval($periodStart, (string) $subscription['billing_interval'], (int) $subscription['interval_count']);

        $update = $pdo->prepare(
            'UPDATE subscriptions
             SET status = :status,
                 current_period_starts_at = :current_period_starts_at,
                 current_period_ends_at = :current_period_ends_at,
                 next_invoice_at = :next_invoice_at,
                 last_invoice_id = :last_invoice_id,
                 updated_at = NOW()
             WHERE id = :id'
        );
        $update->execute([
            'status' => 'active',
            'current_period_starts_at' => $this->formatDate($periodStart),
            'current_period_ends_at' => $this->formatDate($periodEnd),
            'next_invoice_at' => $this->formatDate($periodEnd),
            'last_invoice_id' => $invoiceId,
            'id' => $subscription['id'],
        ]);

        $serviceUpdate = $pdo->prepare(
            'UPDATE services SET billing_status = :billing_status, updated_at = NOW() WHERE id = :id'
        );
        $serviceUpdate->execute([
            'billing_status' => 'current',
            'id' => $serviceId,
        ]);

        $event = $pdo->prepare(
            'INSERT INTO service_events (service_id, event_type, message, created_at)
             VALUES (:service_id, :event_type, :message, NOW())'
        );
        $event->execute([
            'service_id' => $serviceId,
            'event_type' => 'renewal_paid',
            'message' => 'Renewal payment received and subscription period advanced.',
        ]);

        return $subscription['service_status'] === 'suspended'
            && str_contains((string) ($subscription['suspension_reason'] ?? ''), 'Automatic billing suspension');
    }

    /**
     * @param array<mixed> $subscription
     */
    private function createRenewalInvoice(array $subscription): void
    {
        $price = RecurringPrice::forRenewal($subscription);
        $subscription['current_amount'] = $price['total'];
        $pdo = $this->app->db()->pdo();
        $pdo->beginTransaction();

        try {
            $orderStatement = $pdo->prepare(
                'INSERT INTO orders (customer_id, order_type, status, total_amount, currency, created_at, updated_at)
                 VALUES (:customer_id, :order_type, :status, :total_amount, :currency, NOW(), NOW())'
            );
            $orderStatement->execute([
                'customer_id' => $subscription['customer_id'],
                'order_type' => 'renewal',
                'status' => 'pending',
                'total_amount' => $subscription['current_amount'],
                'currency' => $subscription['currency'],
            ]);
            $orderId = (int) $pdo->lastInsertId();

            $description = 'Renewal - ' . $subscription['product_name'] . ' / ' . $subscription['plan_name'];
            if (($subscription['billing_model'] ?? null) === RecurringPrice::EMAIL) {
                $description .= sprintf(' (%d × $%s per inbox/month)', $price['quantity'], $price['unit']);
            }
            $orderItem = $pdo->prepare(
                'INSERT INTO order_items (order_id, service_id, description, unit_amount, quantity, total_amount, created_at)
                 VALUES (:order_id, :service_id, :description, :unit_amount, :quantity, :total_amount, NOW())'
            );
            $orderItem->execute([
                'order_id' => $orderId,
                'service_id' => $subscription['service_id'],
                'description' => $description,
                'unit_amount' => $price['unit'],
                'quantity' => $price['quantity'],
                'total_amount' => $subscription['current_amount'],
            ]);

            $invoiceId = $this->insertInvoice(
                $pdo,
                (int) $subscription['customer_id'],
                $orderId,
                $description,
                (string) $subscription['currency'],
                (string) $subscription['current_amount'],
                $this->invoiceDueAt()
            );

            $serviceUpdate = $pdo->prepare(
                'UPDATE services SET billing_status = :billing_status, updated_at = NOW() WHERE id = :id'
            );
            $serviceUpdate->execute([
                'billing_status' => 'unpaid',
                'id' => $subscription['service_id'],
            ]);

            $event = $pdo->prepare(
                'INSERT INTO service_events (service_id, event_type, message, created_at)
                 VALUES (:service_id, :event_type, :message, NOW())'
            );
            $event->execute([
                'service_id' => $subscription['service_id'],
                'event_type' => 'renewal_invoice_created',
                'message' => 'Renewal invoice #' . $invoiceId . ' created for the next billing period.',
            ]);

            $this->app->notifications()->notifyCustomer(
                (int) $subscription['customer_id'],
                'billing.renewal_invoice_created',
                'Renewal invoice created',
                'A renewal invoice is ready for your active subscription.',
                [
                    'invoice_id' => $invoiceId,
                    'service_id' => (int) $subscription['service_id'],
                    'subscription_id' => (int) $subscription['id'],
                ]
            );

            $pdo->commit();
        } catch (\Throwable $throwable) {
            $pdo->rollBack();
            throw $throwable;
        }
    }

    private function markInvoicesOverdue(): void
    {
        $statement = $this->app->db()->query(
            "SELECT i.id AS invoice_id, i.customer_id, i.order_id, oi.service_id
             FROM invoices i
             INNER JOIN orders o ON o.id = i.order_id
             INNER JOIN order_items oi ON oi.order_id = o.id
             WHERE i.status = 'unpaid' AND i.due_at < NOW()"
        );
        $items = $statement->fetchAll(PDO::FETCH_ASSOC);

        foreach ($items as $item) {
            $pdo = $this->app->db()->pdo();
            $pdo->beginTransaction();

            try {
                $updateInvoice = $pdo->prepare(
                    'UPDATE invoices SET status = :status, updated_at = NOW() WHERE id = :id'
                );
                $updateInvoice->execute([
                    'status' => 'overdue',
                    'id' => $item['invoice_id'],
                ]);

                $updateOrder = $pdo->prepare(
                    'UPDATE orders SET status = :status, updated_at = NOW() WHERE id = :id'
                );
                $updateOrder->execute([
                    'status' => 'overdue',
                    'id' => $item['order_id'],
                ]);

                $updateService = $pdo->prepare(
                    'UPDATE services SET billing_status = :billing_status, updated_at = NOW() WHERE id = :id'
                );
                $updateService->execute([
                    'billing_status' => 'overdue',
                    'id' => $item['service_id'],
                ]);

                $event = $pdo->prepare(
                    'INSERT INTO service_events (service_id, event_type, message, created_at)
                     VALUES (:service_id, :event_type, :message, NOW())'
                );
                $event->execute([
                    'service_id' => $item['service_id'],
                    'event_type' => 'invoice_overdue',
                    'message' => 'Invoice #' . $item['invoice_id'] . ' is overdue.',
                ]);

                $this->app->notifications()->notifyCustomer(
                    (int) $item['customer_id'],
                    'billing.invoice_overdue',
                    'Invoice overdue',
                    'An invoice is overdue and may lead to service suspension if it remains unpaid.',
                    [
                        'invoice_id' => (int) $item['invoice_id'],
                        'service_id' => (int) $item['service_id'],
                    ]
                );

                $pdo->commit();
            } catch (\Throwable $throwable) {
                $pdo->rollBack();
                throw $throwable;
            }
        }
    }

    private function queueBillingSuspensions(): void
    {
        $graceDays = max(0, (int) $this->app->config('billing.suspension_grace_days', 7));
        $statement = $this->app->db()->query(
            "SELECT DISTINCT i.id AS invoice_id, oi.service_id
             FROM invoices i
             INNER JOIN orders o ON o.id = i.order_id
             INNER JOIN order_items oi ON oi.order_id = o.id
             INNER JOIN services s ON s.id = oi.service_id
             WHERE i.status = 'overdue'
               AND i.due_at <= DATE_SUB(NOW(), INTERVAL {$graceDays} DAY)
               AND (s.status = 'active' OR (s.status = 'runtime_ready' AND s.service_type = 'website_hosting'))"
        );
        $services = $statement->fetchAll(PDO::FETCH_ASSOC);
        $queuedServiceIds = [];

        foreach ($services as $candidate) {
            $serviceId = (int) $candidate['service_id'];

            if (in_array($serviceId, $queuedServiceIds, true)) {
                continue;
            }
            $queuedServiceIds[] = $serviceId;

            // Rehydrate the current website enrollment; plan entitlement alone is insufficient.
            $service = $this->app->services()->forAdmin($serviceId);
            if (!$service || ($service['status'] !== 'active' && !($service['status'] === 'runtime_ready' && $service['service_type'] === 'website_hosting'))) {
                continue;
            }

            if ($service['service_type'] === 'website_hosting' && !BuilderEnrollmentPolicy::allows($service)) {
                try {
                    $this->app->operations()->assertCanManage($serviceId, 'suspend');
                } catch (RuntimeException) {
                    $this->app->audit()->log(null, 'billing.suspension_blocked', 'service', $serviceId, [
                        'invoice_id' => (int) $candidate['invoice_id'],
                        'reason' => 'Custom-site suspension requires a hosting runtime adapter.',
                    ]);
                    continue;
                }
            }

            $reason = 'Automatic billing suspension for overdue invoice #' . $candidate['invoice_id'] . '.';
            $this->app->operations()->queueSuspend($serviceId, $reason, null);
        }
    }

    private function insertInvoice(
        PDO $pdo,
        int $customerId,
        int $orderId,
        string $description,
        string $currency,
        string $amount,
        string $dueAt,
        ?int $checkoutExposure = null
    ): int {
        $invoiceStatement = $pdo->prepare(
            'INSERT INTO invoices (customer_id, order_id, status, total_amount, currency, due_at, stripe_checkout_exposure, created_at, updated_at)
             VALUES (:customer_id, :order_id, :status, :total_amount, :currency, :due_at, :checkout_exposure, NOW(), NOW())'
        );
        $invoiceStatement->execute([
            'customer_id' => $customerId,
            'order_id' => $orderId,
            'status' => 'unpaid',
            'total_amount' => $amount,
            'currency' => $currency,
            'due_at' => $dueAt,
            'checkout_exposure' => $checkoutExposure,
        ]);

        $invoiceId = (int) $pdo->lastInsertId();

        $invoiceItemStatement = $pdo->prepare(
            'INSERT INTO invoice_items (invoice_id, description, amount, created_at)
             VALUES (:invoice_id, :description, :amount, NOW())'
        );
        $invoiceItemStatement->execute([
            'invoice_id' => $invoiceId,
            'description' => $description,
            'amount' => $amount,
        ]);

        return $invoiceId;
    }

    /**
     * @return array<mixed>
     */
    private function requireSubscription(PDO $pdo, int $serviceId): array
    {
        $statement = $pdo->prepare(
            'SELECT * FROM subscriptions WHERE service_id = :service_id LIMIT 1'
        );
        $statement->execute(['service_id' => $serviceId]);
        $subscription = $statement->fetch(PDO::FETCH_ASSOC);

        if (!$subscription) {
            throw new RuntimeException('Subscription not found for service.');
        }

        return $subscription;
    }

    private function invoiceDueAt(): string
    {
        $days = max(0, (int) $this->app->config('billing.invoice_due_days', 1));

        return (new DateTimeImmutable())->modify('+' . $days . ' day')->format('Y-m-d H:i:s');
    }

    private function addBillingInterval(DateTimeImmutable $date, string $interval, int $count): DateTimeImmutable
    {
        $count = max(1, $count);

        return match ($interval) {
            'month', 'monthly' => $date->modify('+' . $count . ' month'),
            'year', 'yearly' => $date->modify('+' . $count . ' year'),
            default => $date->modify('+' . $count . ' month'),
        };
    }

    private function formatDate(DateTimeImmutable $date): string
    {
        return $date->format('Y-m-d H:i:s');
    }

    private function isSiteCritterDev(): bool
    {
        $host = parse_url((string) $this->app->config('url', ''), PHP_URL_HOST);
        return is_string($host) && rtrim(strtolower($host), '.') === 'test.sitecritter.com';
    }

    private function stripe(): StripeService
    {
        if ($this->stripeService !== null) {
            return $this->stripeService;
        }
        $config = (new PlatformIntegrationCredentials($this->app))->stripeConfig();
        if ($this->isSiteCritterDev() && preg_match('/\A(?:sk|rk)_test_/', trim($config['secret_key'])) !== 1) {
            $config['secret_key'] = '';
        }
        return StripeService::fromConfig($config);
    }
}
