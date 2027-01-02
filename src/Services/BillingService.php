<?php

declare(strict_types=1);

namespace App\Services;

use App\Application;
use DateTimeImmutable;
use DateTimeZone;
use PDO;
use PDOException;
use RuntimeException;

class BillingService
{
    /** @var string */
    private const STANDARD_RENEWALS = <<<'SQL'
        SELECT sub.*, s.name AS service_name, s.status AS service_status,
               p.name AS product_name, pl.name AS plan_name
        FROM subscriptions sub
        INNER JOIN services s ON s.id = sub.service_id AND s.customer_id = sub.customer_id
        INNER JOIN plans pl ON pl.id = s.plan_id
        INNER JOIN products p ON p.id = pl.product_id
        WHERE sub.status = 'active'
          AND sub.next_invoice_at IS NOT NULL
          AND sub.next_invoice_at <= NOW()
          AND s.status <> 'terminated'
          AND pl.raw_hosting_pilot = 0
          AND NOT EXISTS (
               SELECT 1 FROM service_events flag
               WHERE flag.service_id = s.id AND flag.event_type IN ('raw_hosting_prepaid','builder_hosting_prepaid')
          )
          AND NOT EXISTS (
               SELECT 1
               FROM order_items oi
               INNER JOIN orders o ON o.id = oi.order_id
               INNER JOIN invoices i ON i.order_id = o.id
               WHERE oi.service_id = sub.service_id
                 AND i.status IN ('unpaid', 'overdue')
          )
        SQL;

    public function __construct(private readonly Application $app, private readonly ?StripeService $stripeService = null)
    {
    }

    /** Read effective local configuration; never contacts Stripe or proves webhook delivery. */
    public function stripeSettlementConfigured(): bool
    {
        return $this->stripeCheckoutEnabled() && $this->stripe()->isWebhookConfigured();
    }

    public function createOrderFromPlan(int $customerId, int $planId, ?int $actorUserId, ?int $parentServiceId = null): int
    {
        return $this->createOrder($customerId, $planId, $actorUserId, $parentServiceId, null);
    }

    public function createOrderWithInboxQuantity(int $customerId, int $planId, ?int $actorUserId, ?int $parentServiceId, mixed $quantity): int
    {
        return $this->createOrder($customerId, $planId, $actorUserId, $parentServiceId, RecurringPrice::seats($quantity));
    }

    /** @psalm-api Called by the customer catalogue POST route. */
    public function createOrderOnce(int $customerId, int $planId, ?int $actorUserId, ?int $parentServiceId,
        mixed $quantity, string $requestKey, ?string $reviewedOffer = null): int
    {
        if (preg_match('/\A[a-f0-9]{32}\z/D', $requestKey) !== 1) {
            throw new RuntimeException('This order form is not valid. Reload the plans page.');
        }
        return $this->createOrder($customerId, $planId, $actorUserId, $parentServiceId,
            $quantity === null ? null : RecurringPrice::seats($quantity), $requestKey, $reviewedOffer);
    }

    private function createOrder(int $customerId, int $planId, ?int $actorUserId, ?int $parentServiceId, ?int $quantity,
        ?string $requestKey = null, ?string $reviewedOffer = null): int
    {
        $pdo = $this->app->db()->pdo();
        $fingerprint = CatalogOrderReceipt::fingerprint($planId, $actorUserId, $parentServiceId, $quantity);
        if ($requestKey !== null) {
            $completed = CatalogOrderReceipt::replay($pdo, $customerId, $requestKey, $fingerprint);
            if ($completed !== null) {
                return $completed;
            }
        }
        $rawPilot = new RawHostingPurchasePolicy($this->app);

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

        $pdo->beginTransaction();

        try {
            if ($requestKey !== null) {
                $completed = CatalogOrderReceipt::reserve($pdo, $customerId, $requestKey, $fingerprint);
                if ($completed !== null) {
                    if (!$pdo->commit()) {
                        throw new RuntimeException('The order receipt could not be verified.');
                    }
                    return $completed;
                }
            }

            // Serialize final admission with edits and retirement. An order
            // must use the same purchase terms on both sides of this lock.
            $lock = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
            $available = $pdo->prepare('SELECT pl.*, p.service_type, p.name AS product_name
                FROM products p INNER JOIN plans pl ON pl.product_id = p.id
                WHERE pl.id = ? AND p.is_active = 1 AND pl.is_active = 1' . $lock);
            $available->execute([$planId]);
            $lockedPlan = $available->fetch(PDO::FETCH_ASSOC);
            if (!is_array($lockedPlan)) {
                throw new RuntimeException('The selected plan is not available.');
            }
            $changed = 'The selected plan changed. Review the current details and try again.';
            // A completed receipt above belongs to its original terms. For a
            // new invoice, include the time the customer spent on the page
            // in the existing transaction's price and entitlement checks.
            if ($reviewedOffer !== null && (!hash_equals(CatalogOrderReceipt::offerVersion($plan), $reviewedOffer)
                || !hash_equals(CatalogOrderReceipt::offerVersion($lockedPlan), $reviewedOffer))) {
                throw new RuntimeException('The plan changed since you opened this page. No order was created. Review the current price and what’s included before ordering.');
            }
            try {
                $lockedPrice = RecurringPrice::forOrder($lockedPlan, $quantity);
            } catch (RuntimeException $error) {
                throw new RuntimeException($changed, 0, $error);
            }
            if ($lockedPrice !== $price || $lockedPlan['currency'] !== $plan['currency']
                || $lockedPlan['service_type'] !== $plan['service_type']
                || ($lockedPlan['billing_model'] ?? null) !== ($plan['billing_model'] ?? null)) {
                throw new RuntimeException($changed);
            }
            if ($lockedPlan['service_type'] === 'website_hosting'
                && ($lockedPlan['builder_enabled'] ?? null) !== ($plan['builder_enabled'] ?? null)) {
                throw new RuntimeException($changed);
            }
            $rawOnly = $rawPilot->restricted($lockedPlan);
            if ($rawOnly) {
                if ($quantity !== null || $parentServiceId !== null) {
                    throw new RuntimeException('The selected hosting plan changed or is not available.');
                }
                $rawPilot->assertMayOrder($pdo, $lockedPlan, $customerId, $lock);
            } elseif (!$rawPilot->allowsStandardOffer($lockedPlan)) {
                throw new RuntimeException('The selected hosting plan is not available.');
            }
            // Freeze the contract at purchase. A plan edit must never convert
            // an existing site, trial or unpaid legacy invoice on settlement.
            $builderMonth = !$rawOnly && $lockedPlan['service_type'] === 'website_hosting'
                && (int) $lockedPlan['builder_enabled'] === 1;
            if ($builderMonth) {
                if (UsdAmount::minorUnits($price['total'], $lockedPlan['currency']) < RawHostingPurchasePolicy::MIN_CARD_CENTS) {
                    throw new RuntimeException('The monthly hosting price is below the supported card minimum.');
                }
                $plan['currency'] = 'USD'; // Canonical form for the immutable coverage ledger.
            }

            // Read the owned website under the purchase transaction, after
            // replay handling, so a committed parent hold can stop a new order.
            $parentService = $this->resolveOrderParentService(
                $pdo, $customerId, (string) $lockedPlan['service_type'], $parentServiceId
            );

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
                !$rawOnly && $this->app->config('billing.initial_invoice_waivers_enabled', false) === true ? 0 : null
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

            if ($seatPlan || $builderMonth) {
                $snapshot = $pdo->prepare(
                    'UPDATE subscriptions SET billing_model = :model, billing_unit_amount = :amount, billing_quantity = :quantity
                     WHERE service_id = :service_id AND customer_id = :customer_id'
                );
                $snapshot->execute(['model' => $seatPlan ? RecurringPrice::EMAIL : BuilderWorkspaceOrder::MODEL, 'amount' => $price['unit'], 'quantity' => $price['quantity'],
                    'service_id' => $serviceId, 'customer_id' => $customerId]);
                if ($snapshot->rowCount() !== 1) {
                    throw new RuntimeException('Subscription pricing could not be recorded.');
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

            if ($requestKey !== null) {
                CatalogOrderReceipt::complete($pdo, $customerId, $requestKey, $fingerprint, $invoiceId);
            }
            if (!$pdo->commit()) {
                throw new RuntimeException('Order creation could not be confirmed.');
            }
        } catch (\Throwable $throwable) {
            self::rollBackIfOpen($pdo);
            throw $throwable;
        }

        return $invoiceId;
    }

    /**
     * @return array<mixed>
     */
    private function resolveOrderParentService(PDO $pdo, int $customerId, string $serviceType, ?int $parentServiceId): ?array
    {
        $parentService = null;

        if ($parentServiceId !== null && $parentServiceId > 0) {
            $lock = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
            $statement = $pdo->prepare(
                'SELECT id, customer_id, name, service_type, status
                 FROM services
                 WHERE id = :id AND customer_id = :customer_id
                 LIMIT 1' . $lock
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
        $stripe = $this->stripe();

        return $stripe->isWebhookConfigured() && $stripe->isCheckoutConfigured($this->expectedStripeLiveMode());
    }

    /** @psalm-api Called by the authorized customer Checkout route. */
    public function startStripeCheckoutForCustomer(int $customerId, int $invoiceId, ?int $actorUserId): string
    {
        $stripe = $this->stripe();

        if (!$stripe->isCheckoutConfigured($this->expectedStripeLiveMode())) {
            throw new RuntimeException('Stripe checkout is not configured.');
        }

        // There is no trusted fallback to settle a payment from the browser return.
        if (!$stripe->isWebhookConfigured()) {
            throw new RuntimeException('Online payment is temporarily unavailable. No new payment was started.');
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

        if ($invoice === false || (int) $invoice['invoice_customer_id'] !== $customerId) {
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

        $returnPath = '/dashboard?checkout_invoice=' . $invoiceId . '&payment=';
        $invoiceAnchor = '#invoice-' . $invoiceId;
        $success = $baseUrl . $returnPath . 'success' . $invoiceAnchor;
        $cancel = $baseUrl . $returnPath . 'cancelled' . $invoiceAnchor;
        $currency = (string) $invoice['currency'];
        // Pilot settings are ignored on all other hosts. Preserve the
        // default fingerprint so existing unscoped checkouts remain intact.
        $sandboxConfiguration = $this->isSiteCritterDev()
            ? StripeService::sandboxCheckoutConfiguration($this->app->config('stripe.sandbox_payment_method_configuration', '')) : null;
        $attemptIdentity = [$invoiceId,$customerId,$currency,$amount,$success,$cancel];
        if ($sandboxConfiguration !== null) {
            $attemptIdentity[] = $sandboxConfiguration;
        }
        $fingerprint = hash('sha256', json_encode($attemptIdentity,JSON_THROW_ON_ERROR));
        $pdo = $this->app->db()->pdo();
        $attempt = StripeCheckoutAttempt::reserve($pdo,$invoiceId,$customerId,$fingerprint,time());
        for ($step=0; $step<2; $step++) {
            if ($attempt['session'] === null) {
                $age = time() - $attempt['started'];
                if ($age < 0 || $age >= StripeCheckoutAttempt::SAFE_RETRY_SECONDS) {
                    throw new RuntimeException('An earlier checkout must be reconciled before retrying.');
                }
                $session = $stripe->createCheckoutSession($invoiceId,$customerId,$currency,$amount,$success,$cancel,
                    'sitecritter-invoice-' . $attempt['key'],$sandboxConfiguration);
                if (StripeCheckoutAttempt::attach($pdo,$invoiceId,$customerId,$fingerprint,$attempt['key'],$session['id'])) {
                    $this->app->audit()->log($actorUserId,'billing.stripe_checkout_started','invoice',$invoiceId,[
                        'stripe_session_id'=>$session['id'],'customer_id'=>$customerId,
                    ]);
                }
                return $session['url'];
            }
            $observed = $stripe->retrieveCheckoutSession($attempt['session'],$invoiceId,$customerId,$currency,$amount,$sandboxConfiguration);
            if ($observed['status'] === 'open' && $observed['payment'] === 'unpaid' && $observed['url'] !== null) {
                return $observed['url'];
            }
            // A Stripe-paid session can arrive before the signed webhook has
            // settled SiteCritter's invoice. Neither complete state authorizes
            // a replacement attempt or lets this customer request settle it.
            if ($observed['status'] === 'complete' && in_array($observed['payment'], ['unpaid', 'paid'], true)) {
                throw new StripeCheckoutPending($invoiceId);
            }
            if ($observed['status'] !== 'expired' || $observed['payment'] !== 'unpaid') {
                throw new RuntimeException('The previous checkout may already be completed. Refresh the invoice before retrying.');
            }
            $attempt = StripeCheckoutAttempt::reserve($pdo,$invoiceId,$customerId,$fingerprint,time(),$attempt['session']);
        }
        throw new RuntimeException('Checkout state changed. Refresh the invoice before retrying.');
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
            // Explicit staff waivers have no paid receipt. Preserve their
            // existing activation cycle and never infer paid Builder access.
            $subscription = $this->requireSubscription($pdo, $serviceId);
            if (BuilderWorkspaceOrder::isContract($subscription)) {
                $clear = $pdo->prepare('UPDATE subscriptions SET billing_model=NULL, billing_unit_amount=NULL, billing_quantity=NULL
                    WHERE id=? AND billing_model=? AND status=\'pending_activation\'');
                $clear->execute([$subscription['id'], BuilderWorkspaceOrder::MODEL]);
                if ($clear->rowCount() !== 1) throw new RuntimeException('Waived subscription terms changed.');
            }
            $this->activateSubscription($pdo, $serviceId, $invoiceId);
            $this->app->audit()->log($actorId, 'billing.initial_invoice_waived', 'invoice', $invoiceId, [
                'invoice_id' => $invoiceId, 'order_id' => $orderId, 'service_id' => $serviceId,
                'customer_id' => (int) $invoice['customer_id'], 'reason' => $reason,
            ]);
            if (!$pdo->commit()) {
                throw new RuntimeException('Invoice waiver could not be confirmed.');
            }
        } catch (\Throwable $error) {
            self::rollBackIfOpen($pdo);
            throw $error;
        }
    }

    /** @psalm-api Called by the signed Stripe webhook route. */
    public function handleStripeWebhook(string $payload, string $signatureHeader): void
    {
        $stripe = $this->stripe();

        if (!$stripe->isWebhookConfigured()) {
            throw new RuntimeException('Stripe webhook secret is not configured.');
        }

        $event = $stripe->verifyAndParseWebhook($payload, $signatureHeader);
        $liveMode = $this->expectedStripeLiveMode();
        if ($liveMode !== null && ($event['livemode'] ?? null) !== $liveMode) {
            throw new RuntimeException($liveMode
                ? 'This production site accepts only Stripe live-mode events.'
                : 'This development site accepts only Stripe test-mode events.');
        }
        $eventType = (string) ($event['type'] ?? '');

        $isFailure = $eventType === 'checkout.session.async_payment_failed';
        if (!$isFailure && !in_array($eventType, ['checkout.session.completed', 'checkout.session.async_payment_succeeded'], true)) {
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
            || ($session['status'] ?? null) !== 'complete' || ($session['payment_status'] ?? null) !== ($isFailure ? 'unpaid' : 'paid')
            || !is_string($reference) || !preg_match('/\Acs_[A-Za-z0-9_]{1,240}\z/D', $reference)
            || !is_int($session['amount_total'] ?? null) || $session['amount_total'] < 1
            || !is_string($session['currency'] ?? null) || !preg_match('/\A[a-z]{3}\z/D', $session['currency'])
            || (isset($session['client_reference_id']) && $session['client_reference_id'] !== (string) $invoiceId)) {
            throw new RuntimeException('Stripe payment confirmation is invalid.');
        }
        if ($isFailure) {
            $this->recordStripeCheckoutFailure($invoiceId, $customerId, $reference, $session['amount_total'], $session['currency']);
            return;
        }
        $this->payInvoiceInternal($invoiceId, null, $customerId, 'stripe', $reference, $session);
    }

    private function recordStripeCheckoutFailure(int $invoiceId, int $customerId, string $reference, int $amount, string $currency): void
    {
        $pdo = $this->app->db()->pdo();
        if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'mysql' || $pdo->inTransaction() || !$pdo->beginTransaction()) {
            throw new RuntimeException('Stripe failure evidence could not be recorded.');
        }
        try {
            // Serialize against settlement and checkout rotation using the same invoice lock.
            $query = $pdo->prepare('SELECT i.status, i.currency, i.total_amount, o.currency AS order_currency,
                       o.total_amount AS order_total_amount
                FROM invoices i INNER JOIN orders o ON o.id=i.order_id AND o.customer_id=i.customer_id
                WHERE i.id=? AND i.customer_id=? FOR UPDATE');
            $query->execute([$invoiceId, $customerId]);
            $invoice = $query->fetch(PDO::FETCH_ASSOC);
            if (is_array($invoice) && in_array($invoice['status'], ['unpaid','overdue'], true)
                && $amount === $this->invoiceMinorUnits($invoice, $this->stripe())
                && $currency === $this->stripe()->normalizeCurrency((string) $invoice['currency'])) {
                $change = $pdo->prepare('INSERT INTO invoice_stripe_failure_receipts
                    (invoice_id, customer_id, session_id, recorded_at)
                    SELECT a.invoice_id, a.customer_id, a.session_id, UTC_TIMESTAMP()
                    FROM invoice_stripe_checkout_attempts a
                    LEFT JOIN invoice_stripe_failure_receipts r ON r.session_id=a.session_id
                    WHERE a.invoice_id=? AND a.customer_id=? AND a.session_id=? AND r.session_id IS NULL');
                $change->execute([$invoiceId, $customerId, $reference]);
                if ($change->rowCount() === 1) {
                    $this->app->audit()->log(null, 'billing.stripe_checkout_failed', 'invoice', $invoiceId, [
                        'invoice_id'=>$invoiceId, 'customer_id'=>$customerId,
                    ]);
                }
            }
            if (!$pdo->commit()) {
                throw new RuntimeException('Stripe failure evidence could not be recorded.');
            }
        } catch (\Throwable $error) {
            self::rollBackIfOpen($pdo);
            throw $error;
        }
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
                    p.name AS product_name, pl.name AS plan_name, i.id AS bound_last_invoice_id
             FROM subscriptions sub
             INNER JOIN services s ON s.id = sub.service_id AND s.customer_id = sub.customer_id
             INNER JOIN plans pl ON pl.id = s.plan_id
             INNER JOIN products p ON p.id = pl.product_id
             LEFT JOIN invoices i ON i.id = sub.last_invoice_id AND i.customer_id = sub.customer_id
                AND EXISTS (
                    SELECT 1 FROM orders o INNER JOIN order_items oi ON oi.order_id = o.id
                    WHERE o.id = i.order_id AND o.customer_id = sub.customer_id AND oi.service_id = s.id
                )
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
     * @psalm-api Renewal sweep entry point invoked by bin/worker.php.
     */
    public function handleRenewalSweep(array $job): void
    {
        $trialFailure = null;
        $trialFailureCount = 0;
        if ($this->app->config('billing.signup_trials_enabled', false) === true) {
            try {
                $due = $this->app->db()->query("SELECT e.customer_id FROM signup_trial_enrollments e
                    JOIN customers c ON c.id=e.customer_id JOIN services s ON s.id=e.service_id
                        AND s.customer_id=e.customer_id AND s.plan_id=e.plan_id
                    WHERE e.status='active' AND e.trial_ends_at<=UTC_TIMESTAMP() AND c.status='active'
                        AND s.status='active' AND s.billing_status='trialing' AND s.service_type='website_hosting'
                        AND s.parent_hold_service_id IS NULL AND (s.suspension_reason IS NULL OR s.suspension_reason='')
                    ORDER BY e.trial_ends_at,e.customer_id")->fetchAll(PDO::FETCH_COLUMN);
                foreach ($due as $customerId) {
                    try { $this->convertExpiredSignupTrial((int) $customerId); }
                    catch (\Throwable $error) {
                        $trialFailure ??= new RuntimeException('Trial conversion failed for customer '.(int) $customerId.'.',0,$error);
                        $trialFailureCount++;
                    }
                }
            } catch (\Throwable $error) { $trialFailure = $error; $trialFailureCount++; }
        }
        $problems = [];
        $firstFailure = $trialFailure;
        if ($trialFailure !== null) {
            $problems[] = $trialFailureCount . ' signup trial conversions failed';
        }
        // Each customer transaction is independent. A bad standard row must
        // not starve other customers or the separately enabled raw lane.
        foreach (['standard', 'Builder', 'raw hosting'] as $lane) {
            if ($lane === 'raw hosting' && $this->app->config('billing.raw_hosting_recurring_enabled', false) !== true) {
                continue;
            }
            try {
                [$failed, $first, $service] = $lane === 'standard'
                    ? $this->sweepStandardRenewals() : $this->sweepHostingRenewals($lane === 'Builder');
                if ($failed > 0) {
                    $firstFailure ??= $first;
                    $problems[] = $lane . ' renewals require review: ' . $failed
                        . ($service !== null && $service > 0 ? ' (first service #' . $service . ')' : '');
                }
            } catch (\Throwable $error) {
                $firstFailure ??= $error;
                $problems[] = $lane . ' renewal selection failed';
            }
        }
        if ($problems !== []) {
            throw new RuntimeException(implode('; ', $problems) . '; completed billing work remains committed.', 0, $firstFailure);
        }
    }

    /** @return array{int, ?\Throwable, ?int} Failed count, first error and first service. */
    private function sweepStandardRenewals(): array
    {
        $statement = $this->app->db()->query(self::STANDARD_RENEWALS . ' ORDER BY sub.next_invoice_at, sub.service_id');
        $failure = null;
        $firstService = null;
        $count = 0;
        foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $subscription) {
            try {
                $this->createRenewalInvoice($subscription);
            } catch (\Throwable $error) {
                $failure ??= $error;
                $firstService ??= (int) $subscription['service_id'];
                ++$count;
            }
        }
        return [$count, $failure, $firstService];
    }

    /** Calendar contracts are distinct. Only the raw lane requires private pilot opt-in.
     * @return array{int, ?\Throwable, ?int} Failed count, first error and first service.
     */
    private function sweepHostingRenewals(bool $builder): array
    {
        $pdo = $this->app->db()->pdo();
        $clock = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? 'UTC_TIMESTAMP()' : 'CURRENT_TIMESTAMP';
        $builderReceipt = 'EXISTS (SELECT 1 FROM service_events e WHERE e.service_id=s.id AND e.event_type=?)';
        // Keep checking pilot coverage even if its marker was lost. Such a
        // contract must fail verification, never move to another renewal lane.
        $eligible = $builder ? $builderReceipt : "NOT $builderReceipt AND EXISTS
            (SELECT 1 FROM raw_hosting_invoice_coverage c WHERE c.subscription_id=sub.id AND c.period_kind='first')";
        $ids = $pdo->prepare("SELECT sub.service_id FROM subscriptions sub JOIN services s ON s.id=sub.service_id
            WHERE sub.status='active' AND sub.next_invoice_at<=$clock AND s.status='active'
            AND $eligible ORDER BY sub.next_invoice_at,sub.service_id");
        $ids->execute([BuilderWorkspaceOrder::PREPAID]);
        $failure = null;
        $firstService = null;
        $count = 0;
        foreach ($ids->fetchAll(PDO::FETCH_COLUMN) as $id) {
            try {
                ServiceLifecycleTransaction::run($pdo, (int) $id, function (array $service) use ($pdo, $builder): void {
                    if ($service['status'] !== 'active' || $service['service_type'] !== 'website_hosting'
                        || !in_array($service['billing_status'], ['paid', 'current'], true)) return;
                    $query = $pdo->prepare("SELECT sub.*,p.name AS product_name,pl.name AS plan_name
                        FROM subscriptions sub JOIN services s ON s.id=sub.service_id
                        JOIN plans pl ON pl.id=s.plan_id JOIN products p ON p.id=pl.product_id
                        JOIN customers c ON c.id=sub.customer_id AND c.id=s.customer_id
                        WHERE sub.service_id=? AND sub.status='active' AND c.status='active'
                        AND NOT EXISTS (SELECT 1 FROM order_items oi JOIN invoices i ON i.order_id=oi.order_id
                            WHERE oi.service_id=sub.service_id AND i.status IN ('unpaid','overdue'))");
                    $query->execute([$service['id']]);
                    $sub = $query->fetch(PDO::FETCH_ASSOC);
                    if (!is_array($sub)) return;
                    if (BuilderWorkspaceOrder::isContract($sub) !== $builder) {
                        throw new RuntimeException('Hosting renewal contract does not match its payment record.');
                    }
                    $period = RawHostingRecurringBilling::due($pdo, $sub);
                    if ($period !== null) $this->writeRenewalInvoice($pdo, $sub, $period);
                });
            } catch (\Throwable $error) {
                $failure ??= $error;
                $firstService ??= (int) $id;
                ++$count;
            }
        }
        return [$count, $failure, $firstService];
    }

    /** Convert an admitted, expired trial once. Pending/held/canceled trials never generate a bill. */
    public function convertExpiredSignupTrial(int $customerId): ?int
    {
        if ($this->app->config('billing.signup_trials_enabled', false) !== true) { return null; }
        if ($customerId < 1) { throw new RuntimeException('Choose a valid trial customer.'); }
        $pdo = $this->app->db()->pdo();
        if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'mysql' || $pdo->inTransaction() || !$pdo->beginTransaction()) {
            throw new RuntimeException('Trial conversion requires an available billing transaction.');
        }
        try {
            $storage = $pdo->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()
                AND ENGINE='InnoDB' AND TABLE_NAME IN ('customers','services','subscriptions','signup_trial_enrollments',
                    'orders','order_items','invoices','invoice_items','service_events','audit_logs','notifications','jobs')");
            if (!$storage instanceof \PDOStatement || (int) $storage->fetchColumn() !== 12) {
                throw new RuntimeException('Trial conversion requires transactional billing storage.');
            }
            $customer = $pdo->prepare('SELECT status FROM customers WHERE id = ? FOR UPDATE');
            $customer->execute([$customerId]);
            $query = $pdo->prepare('SELECT * FROM signup_trial_enrollments WHERE customer_id = ? FOR UPDATE');
            $query->execute([$customerId]);$record = $query->fetch(PDO::FETCH_ASSOC);
            if (!is_array($record)) { $pdo->commit(); return null; }
            if ($record['status'] === 'converted') {
                // A deleted invoice is a consumed conversion, never an invitation to bill again.
                $id = PlatformSuperAdmin::id($record['converted_invoice_id']);
                $pdo->commit(); return $id;
            }
            $clock = $pdo->query('SELECT UTC_TIMESTAMP()');
            if (!$clock instanceof \PDOStatement || !is_string($now = $clock->fetchColumn())) {
                throw new RuntimeException('Trial conversion time could not be confirmed.');
            }
            if ($record['status'] !== 'active' || $customer->fetchColumn() !== 'active'
                || (string) $record['trial_ends_at'] > $now) { $pdo->commit(); return null; }
            $terms = SignupTrialConversionTerms::accepted($record);
            $serviceId = PlatformSuperAdmin::id($record['service_id']);
            if ($serviceId === null) { throw new RuntimeException('The original trial service is unavailable.'); }
            $serviceQuery = $pdo->prepare('SELECT * FROM services WHERE id = ? FOR UPDATE');
            $serviceQuery->execute([$serviceId]);$service = $serviceQuery->fetch(PDO::FETCH_ASSOC);
            if (!is_array($service) || (int) $service['customer_id'] !== $customerId
                || (int) $service['plan_id'] !== (int) $terms['plan_id'] || $service['service_type'] !== 'website_hosting') {
                throw new RuntimeException('Trial service ownership does not match its acceptance.');
            }
            if ($service['status'] !== 'active' || $service['billing_status'] !== 'trialing'
                || $service['parent_hold_service_id'] !== null
                || !in_array($service['suspension_reason'], [null, ''], true)) { $pdo->commit(); return null; }
            $subQuery = $pdo->prepare('SELECT * FROM subscriptions WHERE service_id = ? FOR UPDATE');
            $subQuery->execute([$serviceId]);$sub = $subQuery->fetch(PDO::FETCH_ASSOC);
            if (!is_array($sub) || (int) $sub['customer_id'] !== $customerId || $sub['status'] !== 'trialing'
                || $sub['currency'] !== 'USD' || $sub['current_amount'] !== $terms['paid_amount']
                || $sub['billing_interval'] !== 'month' || (int) $sub['interval_count'] !== 1
                || $sub['billing_model'] !== null || $sub['billing_unit_amount'] !== null || $sub['billing_quantity'] !== null
                || $sub['activated_at'] !== null || $sub['last_invoice_id'] !== null
                || $sub['current_period_starts_at'] !== $terms['trial_starts_at']
                || $sub['current_period_ends_at'] !== $terms['trial_ends_at'] || $sub['next_invoice_at'] !== $terms['trial_ends_at']) {
                throw new RuntimeException('The trial subscription does not match its accepted billing terms.');
            }
            $prior = $pdo->prepare('SELECT id FROM order_items WHERE service_id = ? LIMIT 1 FOR UPDATE');
            $prior->execute([$serviceId]);
            if ($prior->fetchColumn() !== false) { throw new RuntimeException('The trial service already has a billing order.'); }
            $description = mb_substr('After trial - ' . $terms['product_name'] . ' / ' . $terms['plan_name'], 0, 255, 'UTF-8');
            $order = $pdo->prepare("INSERT INTO orders(customer_id,order_type,status,total_amount,currency,created_at,updated_at)
                VALUES(?,'renewal','pending',?,'USD',UTC_TIMESTAMP(),UTC_TIMESTAMP())");
            $order->execute([$customerId,$terms['paid_amount']]);$orderId = (int) $pdo->lastInsertId();
            $item = $pdo->prepare('INSERT INTO order_items(order_id,service_id,description,unit_amount,quantity,total_amount,created_at)
                VALUES(?,?,?,?,1,?,UTC_TIMESTAMP())');
            $item->execute([$orderId,$serviceId,$description,$terms['paid_amount'],$terms['paid_amount']]);
            $invoiceId = $this->insertInvoice($pdo,$customerId,$orderId,$description,'USD',(string) $terms['paid_amount'],
                $this->invoiceDueAt(new DateTimeImmutable($now, new DateTimeZone('UTC'))));
            $updateSub = $pdo->prepare("UPDATE subscriptions SET status='pending_activation', current_period_starts_at=NULL,
                current_period_ends_at=NULL, next_invoice_at=NULL, last_invoice_id=?, updated_at=UTC_TIMESTAMP() WHERE id=?");
            $updateSub->execute([$invoiceId,$sub['id']]);
            $pdo->prepare("UPDATE services SET billing_status='unpaid', updated_at=UTC_TIMESTAMP() WHERE id=?")->execute([$serviceId]);
            $complete = $pdo->prepare("UPDATE signup_trial_enrollments SET status='converted', converted_invoice_id=?,
                converted_at=UTC_TIMESTAMP(), updated_at=UTC_TIMESTAMP() WHERE customer_id=? AND status='active'");
            $complete->execute([$invoiceId,$customerId]);
            if ($complete->rowCount() !== 1) { throw new RuntimeException('Trial conversion could not be recorded.'); }
            $pdo->prepare("INSERT INTO service_events(service_id,event_type,message,created_at)
                VALUES(?,'signup_trial_converted',?,UTC_TIMESTAMP())")->execute([$serviceId,'Trial ended; paid invoice #'.$invoiceId.' created at the accepted monthly price.']);
            $this->app->audit()->log(null,'billing.signup_trial_converted','service',$serviceId,
                ['customer_id'=>$customerId,'invoice_id'=>$invoiceId,'terms_sha256'=>$terms['terms_sha256'],
                    'paid_amount'=>$terms['paid_amount'],'currency'=>'USD','trial_ends_at'=>$terms['trial_ends_at']]);
            $this->app->notifications()->notifyCustomer($customerId,'billing.signup_trial_converted','Your trial has ended',
                'Your trial has ended and an unpaid invoice is ready at the monthly price you accepted. No automatic charge was made.',
                ['invoice_id'=>$invoiceId,'service_id'=>$serviceId,'trial_ends_at'=>$terms['trial_ends_at']]);
            if (!$pdo->commit()) { throw new RuntimeException('Trial conversion could not be confirmed. Retry the same customer.'); }
            return $invoiceId;
        } catch (\Throwable $error) {
            self::rollbackBillingWriteIfOpen($pdo);
            throw $error;
        }
    }

    /** Re-read mutable transaction state after an error, including a failed commit. */
    private static function rollbackBillingWriteIfOpen(PDO $pdo): void
    {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
    }

    /** @psalm-api Collections sweep dispatcher entry in bin/worker.php. */
    public function handleCollectionsSweep(): void
    {
        $this->markInvoicesOverdue();
        $this->queueBillingSuspensions();
    }

    /** Runs under the locked invoice transaction; never fulfills or refunds a second payment. */
    private function flagAdditionalStripePayment(
        PDO $pdo,
        string $driver,
        int $invoiceId,
        string $reference,
        int $amountMinor,
        string $currency
    ): void {
        $payments = $pdo->prepare("SELECT reference FROM payments WHERE invoice_id = ? AND gateway = 'stripe' ORDER BY id");
        $payments->execute([$invoiceId]);
        $original = null;
        foreach ($payments->fetchAll(PDO::FETCH_COLUMN) as $savedReference) {
            if ($savedReference === $reference) {
                return;
            }
            if ($original === null && is_string($savedReference) && preg_match('/\Acs_[A-Za-z0-9_]{1,240}\z/D', $savedReference) === 1) {
                $original = $savedReference;
            }
        }
        if ($original === null) {
            return;
        }

        $action = 'billing.stripe_additional_payment';
        $evidence = $pdo->prepare("SELECT context_json FROM audit_logs WHERE entity_type = 'invoice' AND entity_id = ? AND action = ?");
        $evidence->execute([$invoiceId, $action]);
        foreach ($evidence->fetchAll(PDO::FETCH_COLUMN) as $context) {
            /** @var mixed $saved */
            $saved = is_string($context) ? json_decode($context, true) : null;
            if (is_array($saved) && ($saved['additional_session'] ?? null) === $reference) {
                return;
            }
        }
        if ($driver === 'mysql') {
            $engine = $pdo->query("SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()
                AND TABLE_NAME='operator_alerts'");
            if ($engine === false || strtoupper((string) $engine->fetchColumn()) !== 'INNODB') {
                throw new RuntimeException('Stripe payment reconciliation requires transactional operator alerts.');
            }
        }
        $alertId = $this->app->alerts()->create(
            'billing_stripe_reconciliation',
            'Additional Stripe payment needs reconciliation',
            'A second paid Checkout session matched a settled invoice. A super admin can review the saved audit evidence.',
            'warning',
            sendEmail: false
        );
        $this->app->audit()->log(null, $action, 'invoice', $invoiceId, [
            'operator_alert_id' => $alertId,
            'settled_session' => $original,
            'additional_session' => $reference,
            'amount_minor' => $amountMinor,
            'currency' => $currency,
        ]);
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
        $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        if (!in_array($driver, ['mysql', 'sqlite'], true)) {
            throw new RuntimeException('Invoice settlement requires a transactional supported database.');
        }
        if ($driver === 'mysql') {
            $engines = $pdo->prepare("SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()
                AND TABLE_NAME IN ('invoices','orders','order_items','payments','services','subscriptions','service_events','audit_logs','notifications','jobs','plans')");
            $engines->execute();
            $tables = $engines->fetchAll(PDO::FETCH_COLUMN);
            if (count($tables) !== 11 || array_filter($tables, static fn ($engine): bool => strtoupper((string) $engine) !== 'INNODB') !== []) {
                throw new RuntimeException('Invoice settlement requires transactional InnoDB tables.');
            }
        }
        // Begin before reading status, so concurrent signed deliveries cannot both
        // observe an unpaid invoice and advance its subscription twice.
        if (!$pdo->beginTransaction()) {
            throw new PDOException('The Stripe settlement transaction could not be started.');
        }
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
                $this->flagAdditionalStripePayment(
                    $pdo, $driver, $invoiceId, $reference, $session['amount_total'], $session['currency']
                );
                self::confirmStripeSettlementCommit($pdo);
                return;
            }
            if (!in_array($invoice['status'], ['unpaid', 'overdue'], true)) {
                throw new RuntimeException('Invoice is not awaiting payment.');
            }

            $serviceStatement = $pdo->prepare(
                'SELECT oi.service_id, s.customer_id AS service_customer_id, s.status AS service_status,
                        s.suspension_reason, pl.raw_hosting_pilot
                 FROM order_items oi
                 INNER JOIN services s ON s.id = oi.service_id
                 LEFT JOIN plans pl ON pl.id = s.plan_id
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
                    $subscription = $this->requireSubscription($pdo, $serviceId);
                    if (BuilderWorkspaceOrder::isContract($subscription) || (int) $service['raw_hosting_pilot'] === 1) {
                        $this->recordHostingPrepayment($pdo, $subscription, $invoiceId, (int) $invoice['customer_id']);
                    } else {
                        $this->activateSubscription($pdo, $serviceId, $invoiceId);
                    }
                    continue;
                }

                if ($invoice['order_type'] === 'renewal') {
                    $shouldReactivate = $this->settleRenewalPayment($pdo, $serviceId, $invoiceId, (int) $invoice['customer_id']);
                    if ($this->app->config('billing.signup_trials_enabled', false) === true) {
                        $trial = $pdo->prepare("SELECT converted_invoice_id FROM signup_trial_enrollments
                            WHERE customer_id=? AND service_id=? AND status='converted' FOR UPDATE");
                        $trial->execute([(int) $invoice['customer_id'],$serviceId]);
                        if ((int) $trial->fetchColumn() === $invoiceId) {
                            $pdo->prepare('UPDATE subscriptions SET activated_at=COALESCE(activated_at,NOW())
                                WHERE service_id=? AND customer_id=?')->execute([$serviceId,(int) $invoice['customer_id']]);
                        }
                    }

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
                    : 'We received your payment and queued setup. Your service is not ready yet.',
                [
                    'invoice_id' => $invoiceId,
                    'order_id' => $invoice['order_id'],
                    'order_type' => $invoice['order_type'],
                    'service_ids' => array_map(static fn (array $service): int => (int) $service['service_id'], $services),
                ]
            );

            self::confirmStripeSettlementCommit($pdo);
        } catch (\Throwable $throwable) {
            self::rollbackBillingWriteIfOpen($pdo);
            throw $throwable;
        }
    }

    private static function confirmStripeSettlementCommit(PDO $pdo): void
    {
        if (!$pdo->commit()) {
            // Acknowledging without a confirmed commit would discard a valid
            // payment. A later signed delivery is safe even if it already committed.
            throw new PDOException('The Stripe settlement transaction outcome could not be confirmed.');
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

    /** Payment admits setup; it does not start a raw-hosting service period. */
    /** @param array<mixed> $sub */
    private function recordHostingPrepayment(PDO $pdo, array $sub, int $invoiceId, int $customerId): void
    {
        $serviceId = (int) $sub['service_id'];
        if ((int) $sub['customer_id'] !== $customerId || $sub['status'] !== 'pending_activation'
            || $sub['activated_at'] !== null || $sub['current_period_starts_at'] !== null
            || $sub['current_period_ends_at'] !== null || $sub['next_invoice_at'] !== null
            || $sub['last_invoice_id'] !== null) {
            throw new RuntimeException('Hosting prepayment requires an unstarted subscription.');
        }
        $this->stripe()->normalizeCurrency((string) $sub['currency']);
        $update = $pdo->prepare('UPDATE subscriptions SET last_invoice_id = ?, updated_at = NOW() WHERE id = ?');
        $update->execute([$invoiceId, (int) $sub['id']]);
        if ($update->rowCount() !== 1) {
            throw new RuntimeException('Hosting prepayment could not be linked to the subscription.');
        }
        $event = $pdo->prepare('INSERT INTO service_events (service_id, event_type, message, created_at) VALUES (?, ?, ?, NOW())');
        if (BuilderWorkspaceOrder::isContract($sub)) {
            $event->execute([$serviceId, BuilderWorkspaceOrder::PREPAID, 'Payment received. Your first month starts when Builder is ready.']);
        } else {
            $event->execute([$serviceId, 'raw_hosting_prepaid', 'Initial payment received. Service period awaits verified availability.']);
        }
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
            'SELECT sub.*, s.status AS service_status, s.suspension_reason,
                    EXISTS (SELECT 1 FROM service_events ev WHERE ev.service_id=sub.service_id
                        AND ev.event_type=\'raw_hosting_prepaid\') AS raw_prepaid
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

        if (BuilderWorkspaceOrder::isContract($subscription) || (int) ($subscription['raw_prepaid'] ?? 0) === 1) {
            $period = RawHostingRecurringBilling::settling($pdo, $subscription, $invoiceId, $customerId);
            $periodStart = $period['starts_at'];
            $periodEnd = $period['ends_at'];
        } else {
            $periodStart = $subscription['current_period_ends_at']
                ? new DateTimeImmutable((string) $subscription['current_period_ends_at'])
                : new DateTimeImmutable();
            $now = new DateTimeImmutable();
            if ($periodStart < $now) $periodStart = $now;
            $periodEnd = $this->addBillingInterval($periodStart, (string) $subscription['billing_interval'], (int) $subscription['interval_count']);
        }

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
        $pdo = $this->app->db()->pdo();
        $serviceId = (int) $subscription['service_id'];
        ServiceLifecycleTransaction::run($pdo, $serviceId, function (array $service) use ($pdo, $serviceId, $subscription): void {
            if ((int) $service['customer_id'] !== (int) $subscription['customer_id']) {
                return;
            }
            // Both sweeps may see the same due record. Once the service lock
            // is held, recheck against a fresh database view before any writes.
            $current = $pdo->prepare(self::STANDARD_RENEWALS . '
                AND sub.id=:subscription AND sub.service_id=:service
                AND sub.customer_id=:customer AND sub.next_invoice_at=:due');
            $current->execute([
                'subscription' => (int) $subscription['id'],
                'service' => $serviceId,
                'customer' => (int) $subscription['customer_id'],
                'due' => $subscription['next_invoice_at'],
            ]);
            $due = $current->fetch(PDO::FETCH_ASSOC);
            if (is_array($due)) {
                $this->writeRenewalInvoice($pdo, $due);
            }
        });
    }

    /**
     * @param array<mixed> $subscription
     * @param array{kind:'bridge'|'monthly',starts_at:string,ends_at:string,amount_cents:int,currency:string}|null $raw
     */
    private function writeRenewalInvoice(PDO $pdo, array $subscription, ?array $raw = null): void
    {
        if ($raw === null) {
            $price = RecurringPrice::forRenewal($subscription);
        } else {
            $amount = sprintf('%d.%02d', intdiv($raw['amount_cents'],100), $raw['amount_cents']%100);
            $price = ['unit'=>$amount, 'total'=>$amount, 'quantity'=>1];
        }
        $subscription['current_amount'] = $price['total'];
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
        if ($raw !== null) {
            $description = (BuilderWorkspaceOrder::isContract($subscription) ? 'Builder hosting ' : 'Raw hosting ')
                .($raw['kind'] === 'bridge' ? 'prorated renewal' : 'monthly renewal')
                .' ('.$raw['starts_at'].' to '.$raw['ends_at'].' UTC)';
        } elseif (($subscription['billing_model'] ?? null) === RecurringPrice::EMAIL) {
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

        if ($raw !== null) RawHostingRecurringBilling::freeze($pdo, $subscription, $invoiceId, $raw);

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

    }

    /**
     * Called only under the current invoice and order locks, in settlement order.
     * A payment trace is reason to stop collection, never to declare settlement.
     * The invoice lock also serializes the audit marker across competing sweeps.
     */
    private function collectionNeedsReview(PDO $pdo, int $invoiceId, bool $paidMarker, string $lock): bool
    {
        if (!$paidMarker) {
            $payment = $pdo->prepare('SELECT id FROM payments WHERE invoice_id=? LIMIT 1' . $lock);
            $payment->execute([$invoiceId]);
            if ($payment->fetchColumn() === false) {
                return false;
            }
        }

        $action = 'billing.collection_review';
        $prior = $pdo->prepare("SELECT id FROM audit_logs WHERE entity_type='invoice' AND entity_id=? AND action=? LIMIT 1" . $lock);
        $prior->execute([$invoiceId, $action]);
        if ($prior->fetchColumn() === false) {
            $alert = $this->app->alerts()->create(
                'billing_collection_review',
                'Check payment records before collection',
                'Payment evidence disagrees with an open invoice. Review the matching audit entry before taking action.',
                'warning',
                sendEmail: false
            );
            $this->app->audit()->log(null, $action, 'invoice', $invoiceId, ['operator_alert_id'=>$alert]);
        }
        return true;
    }

    private function markInvoicesOverdue(): void
    {
        $pdo = $this->app->db()->pdo();
        $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        if (!in_array($driver, ['mysql', 'sqlite'], true) || $pdo->inTransaction()) {
            throw new RuntimeException('Invoice collection requires an independent transactional database.');
        }
        if ($driver === 'mysql') {
            $engines = $pdo->query("SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()
                AND TABLE_NAME IN ('invoices','orders','order_items','services','service_events','notifications','jobs',
                    'payments','operator_alerts','audit_logs')");
            $tables = $engines === false ? [] : $engines->fetchAll(PDO::FETCH_COLUMN);
            if (count($tables) !== 10 || array_filter($tables, static fn ($engine): bool => strtoupper((string) $engine) !== 'INNODB') !== []) {
                throw new RuntimeException('Invoice collection requires transactional InnoDB tables.');
            }
        }

        // The sweep list is only a hint. A payment or another sweep may win
        // before this worker acquires its invoice, order and service locks.
        $due = $pdo->query("SELECT id FROM invoices WHERE status='unpaid' AND due_at<NOW() ORDER BY id");
        if ($due === false) { throw new RuntimeException('Invoice collection candidates are unavailable.'); }
        foreach ($due->fetchAll(PDO::FETCH_COLUMN) as $invoiceId) {
            $this->markOneInvoiceOverdue($pdo, $driver, (int) $invoiceId);
        }
    }

    private function markOneInvoiceOverdue(PDO $pdo, string $driver, int $invoiceId): void
    {
        if (!$pdo->beginTransaction()) { throw new RuntimeException('Invoice collection could not begin.'); }
        try {
            $lock = $driver === 'mysql' ? ' FOR UPDATE' : '';
            if ($driver === 'sqlite') {
                $pdo->prepare('UPDATE invoices SET id=id WHERE id=?')->execute([$invoiceId]);
            }
            // Acquire locks in settlement order: invoice/order first, then
            // every exact service by ID. Read the current rows after waiting.
            $invoice = $pdo->prepare("SELECT i.order_id, i.customer_id AS invoice_customer_id,
                o.customer_id AS order_customer_id, i.status, o.status AS order_status,
                (i.paid_at IS NOT NULL OR o.paid_at IS NOT NULL OR o.status='paid') AS paid_marker,
                CASE WHEN i.due_at < NOW() THEN 1 ELSE 0 END AS due
                FROM invoices i JOIN orders o ON o.id=i.order_id WHERE i.id=?" . $lock);
            $invoice->execute([$invoiceId]);
            $bound = $invoice->fetch(PDO::FETCH_ASSOC);
            if (!is_array($bound) || $bound['status'] !== 'unpaid'
                || (int) $bound['due'] !== 1 || (int) $bound['invoice_customer_id'] < 1
                || (int) $bound['invoice_customer_id'] !== (int) $bound['order_customer_id']
                || $this->collectionNeedsReview($pdo, $invoiceId, (bool) $bound['paid_marker'], $lock)
                || !in_array($bound['order_status'], ['pending', 'unpaid'], true)) {
                if (!$pdo->commit()) { throw new RuntimeException('Invoice collection commit could not be confirmed.'); }
                return;
            }

            $orderId = (int) $bound['order_id'];
            $customerId = (int) $bound['invoice_customer_id'];
            $items = $pdo->prepare('SELECT oi.service_id, s.customer_id FROM order_items oi
                LEFT JOIN services s ON s.id=oi.service_id WHERE oi.order_id=? ORDER BY s.id,oi.id' . $lock);
            $items->execute([$orderId]);
            $serviceIds = [];
            foreach ($items->fetchAll(PDO::FETCH_ASSOC) as $item) {
                $serviceId = (int) $item['service_id'];
                if ($serviceId < 1 || isset($serviceIds[$serviceId]) || (int) $item['customer_id'] !== $customerId) {
                    $serviceIds = [];
                    break;
                }
                $serviceIds[$serviceId] = $serviceId;
            }
            if ($serviceIds === []) {
                if (!$pdo->commit()) { throw new RuntimeException('Invoice collection commit could not be confirmed.'); }
                return;
            }

            $invoiceWrite = $pdo->prepare("UPDATE invoices SET status='overdue', updated_at=NOW() WHERE id=? AND status='unpaid'");
            $invoiceWrite->execute([$invoiceId]);
            $orderWrite = $pdo->prepare("UPDATE orders SET status='overdue', updated_at=NOW() WHERE id=? AND status IN ('pending','unpaid')");
            $orderWrite->execute([$orderId]);
            if ($invoiceWrite->rowCount() !== 1 || $orderWrite->rowCount() !== 1) {
                throw new RuntimeException('Invoice collection binding changed.');
            }

            $serviceWrite = $pdo->prepare("UPDATE services SET billing_status='overdue', updated_at=NOW() WHERE id=? AND customer_id=?");
            $event = $pdo->prepare("INSERT INTO service_events (service_id,event_type,message,created_at) VALUES (?,'invoice_overdue',?,NOW())");
            foreach ($serviceIds as $serviceId) {
                $serviceWrite->execute([$serviceId, $customerId]);
                $event->execute([$serviceId, 'Invoice #' . $invoiceId . ' is overdue.']);
            }
            $context = ['invoice_id' => $invoiceId];
            if (count($serviceIds) === 1) {
                $context['service_id'] = reset($serviceIds);
            } else {
                $linkedServices = array_values($serviceIds);
                sort($linkedServices, SORT_NUMERIC);
                $context['service_ids'] = $linkedServices;
            }
            $this->app->notifications()->notifyCustomer(
                $customerId, 'billing.invoice_overdue', 'Invoice overdue',
                'An invoice is overdue and may lead to service suspension if it remains unpaid.',
                $context,
            );
            if (!$pdo->commit()) { throw new RuntimeException('Invoice collection commit could not be confirmed.'); }
        } catch (\Throwable $throwable) {
            if ($pdo->inTransaction()) { $pdo->rollBack(); }
            throw $throwable;
        }
    }

    private function queueBillingSuspensions(): void
    {
        $this->collectBillingSuspensions($this->admitBillingSuspension(...));
    }

    /** @param callable(int, int, int, int): bool $admit */
    private function collectBillingSuspensions(callable $admit): void
    {
        $graceDays = max(0, (int) $this->app->config('billing.suspension_grace_days', 7));
        $statement = $this->app->db()->query(
            "SELECT DISTINCT i.id AS invoice_id, oi.service_id
             FROM invoices i
             INNER JOIN orders o ON o.id = i.order_id AND o.customer_id = i.customer_id
             INNER JOIN order_items oi ON oi.order_id = o.id
             INNER JOIN services s ON s.id = oi.service_id AND s.customer_id = i.customer_id
             WHERE i.status = 'overdue'
               AND i.due_at <= DATE_SUB(NOW(), INTERVAL {$graceDays} DAY)
               AND (s.status = 'active' OR (s.status = 'runtime_ready' AND s.service_type = 'website_hosting'))
             ORDER BY i.id, oi.service_id"
        );
        $services = $statement->fetchAll(PDO::FETCH_ASSOC);
        $queuedServiceIds = [];

        foreach ($services as $candidate) {
            $serviceId = (int) $candidate['service_id'];

            if (isset($queuedServiceIds[$serviceId])) {
                continue;
            }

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

            if ($admit($serviceId, (int) $candidate['invoice_id'], (int) $service['customer_id'], $graceDays)) {
                $queuedServiceIds[$serviceId] = true;
            }
        }
    }

    /**
     * Reserve the exact overdue invoice before admitting database-only
     * suspension work. The worker still controls external/runtime effects.
     */
    private function admitBillingSuspension(int $serviceId, int $invoiceId, int $customerId, int $graceDays): bool
    {
        $pdo = $this->app->db()->pdo();
        if ($serviceId < 1 || $invoiceId < 1 || $customerId < 1 || $graceDays < 0) {
            throw new RuntimeException('Billing suspension requires exact saved references.');
        }
        $this->assertBillingSuspensionStorage($pdo);
        if (!$pdo->beginTransaction()) { throw new RuntimeException('Billing suspension admission could not start.'); }
        try {
            // Payment uses the same invoice/order-before-service lock order.
            $invoice = $pdo->prepare("SELECT i.order_id, o.status AS order_status,
                    (i.paid_at IS NOT NULL OR o.paid_at IS NOT NULL OR o.status='paid') AS paid_marker
                FROM invoices i JOIN orders o ON o.id=i.order_id AND o.customer_id=i.customer_id
                WHERE i.id=:invoice AND i.customer_id=:customer AND i.status='overdue'
                  AND i.due_at <= DATE_SUB(NOW(), INTERVAL {$graceDays} DAY)
                FOR UPDATE");
            $invoice->execute(['invoice'=>$invoiceId,'customer'=>$customerId]);
            $bound = $invoice->fetch(PDO::FETCH_ASSOC);
            if (!is_array($bound) || (int) $bound['order_id'] < 1
                || $this->collectionNeedsReview($pdo, $invoiceId, (bool) $bound['paid_marker'], ' FOR UPDATE')
                || !in_array($bound['order_status'], ['pending', 'unpaid', 'overdue'], true)) {
                if (!$pdo->commit()) { throw new RuntimeException('Billing suspension decision could not be confirmed.'); }
                return false;
            }
            $locked = $pdo->prepare("SELECT s.id FROM services s
                JOIN order_items oi ON oi.service_id=s.id AND oi.order_id=:order_id
                WHERE s.id=:service AND s.customer_id=:customer AND s.parent_hold_service_id IS NULL
                  AND (s.suspension_reason IS NULL OR s.suspension_reason='')
                  AND (s.status='active' OR (s.status='runtime_ready' AND s.service_type='website_hosting'))
                LIMIT 1 FOR UPDATE");
            $locked->execute(['order_id'=>$bound['order_id'],'service'=>$serviceId,'customer'=>$customerId]);
            if ($locked->fetchColumn() === false) {
                if (!$pdo->commit()) { throw new RuntimeException('Billing suspension decision could not be confirmed.'); }
                return false;
            }

            $reason = 'Automatic billing suspension for overdue invoice #' . $invoiceId . '.';
            $this->app->serviceLifecycle()->markSuspending($serviceId,$reason);
            $this->app->queue()->dispatch('service.suspend', [
                'service_id'=>$serviceId,'expected_customer_id'=>$customerId,
                'reason'=>$reason,'overdue_invoice_id'=>$invoiceId,
            ], null);
            if (!$pdo->commit()) { throw new RuntimeException('Billing suspension commit could not be confirmed.'); }
            return true;
        } catch (\Throwable $error) {
            if ($pdo->inTransaction()) { $pdo->rollBack(); }
            throw $error;
        }
    }

    private function assertBillingSuspensionStorage(PDO $pdo): void
    {
        if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'mysql' || $pdo->inTransaction()) {
            throw new RuntimeException('Billing suspension requires an independent transactional database.');
        }
        $engines = $pdo->query("SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()
            AND TABLE_NAME IN ('invoices','orders','order_items','services','service_events','jobs',
                'payments','operator_alerts','audit_logs')");
        $tables = $engines === false ? [] : $engines->fetchAll(PDO::FETCH_COLUMN);
        if (count($tables) !== 9 || array_filter($tables, static fn ($engine): bool => strtoupper((string) $engine) !== 'INNODB') !== []) {
            throw new RuntimeException('Billing suspension requires transactional InnoDB tables.');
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

    private function invoiceDueAt(?DateTimeImmutable $from = null): string
    {
        $days = max(0, (int) $this->app->config('billing.invoice_due_days', 1));

        return ($from ?? new DateTimeImmutable())->modify('+' . $days . ' day')->format('Y-m-d H:i:s');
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

    private function expectedStripeLiveMode(): ?bool
    {
        if ($this->isSiteCritterDev()) {
            return false;
        }

        $environment = (string) $this->app->config('env', '');
        return strtolower(trim($environment)) === 'production' ? true : null;
    }

    private function stripe(): StripeService
    {
        if ($this->stripeService !== null) {
            return $this->stripeService;
        }
        $config = (new PlatformIntegrationCredentials($this->app))->stripeConfig();
        return StripeService::fromConfig($config);
    }
}
