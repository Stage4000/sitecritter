<?php

declare(strict_types=1);

namespace App\Services;

use App\Application;
use DomainException;
use PDO;
use RuntimeException;
use Throwable;

/**
 * The domain remains an independent annual service. The website uses ordinary
 * Builder admission, an unpaid first-month invoice and its own order receipt.
 *
 * @phpstan-import-type Terms from StandaloneDomainOrder
 * @phpstan-type Website array{plan:int,product:string,name:string,amount:string,storage:int,version:string}
 * @phpstan-type Review array{terms:Terms,site:Website,issued:int}
 */
final class DomainWebsiteOrder
{
    private const CHANGED = 'The offer or contact has changed. Review both prices again before ordering.';
    private readonly StandaloneDomainOrder $domains;

    public function __construct(private readonly Application $app)
    {
        $this->domains = new StandaloneDomainOrder($app);
    }

    /** A rehearsal must never open payment or deliver invoice mail. */
    public function enabled(): bool
    {
        return AnnualDomainOffers::enabled($this->app)
            && $this->app->config('notifications.email_transport', 'log') === 'log'
            && !$this->app->billing()->stripeCheckoutEnabled();
    }

    /** @return array<int, Website> */
    public function websites(): array
    {
        if (!$this->enabled()) {
            return [];
        }
        $plans = [];
        foreach (array_filter($this->app->catalog()->listPlans(), 'is_array') as $plan) {
            $site = $this->website($plan);
            if ($site !== null) {
                $plans[$site['plan']] = $site;
            }
        }
        return $plans;
    }

    /**
     * @param array<mixed> $plan
     * @return Website|null
     */
    private function website(array $plan): ?array
    {
        $policy = new RawHostingPurchasePolicy($this->app);
        if (($plan['service_type'] ?? '') !== 'website_hosting' || empty($plan['builder_enabled'])
            || !empty($plan['free_website_signup']) || $policy->restricted($plan) || !$policy->visible($plan, null)) {
            return null;
        }
        return [
            'plan' => (int) $plan['id'], 'product' => (string) $plan['product_name'], 'name' => (string) $plan['name'],
            'amount' => RecurringPrice::forOrder($plan, null)['total'], 'storage' => (int) $plan['storage_gb'],
            'version' => CatalogOrderReceipt::offerVersion($plan),
        ];
    }

    /** @return Review */
    public function review(string $name, int $plan): array
    {
        $site = $this->websites()[$plan] ?? null;
        if ($site === null) {
            throw new DomainException('Choose an available Builder plan.');
        }
        return ['terms' => $this->domains->review($name), 'site' => $site, 'issued' => time()];
    }

    /** @param array{account:string,contact:string,...} $owner */
    private static function contact(array $owner): string
    {
        return hash('sha256', json_encode([$owner['account'], $owner['contact']], JSON_THROW_ON_ERROR));
    }

    /**
     * First record the accepted pair. A repeat submit only locates this record,
     * even after the review expires. Only an explicit retry can resume a line.
     *
     * @param Review $review
     */
    public function place(string $key, array $review, string $choice): int
    {
        if (!$this->enabled() || !in_array($choice, ['manual', 'automatic'], true)
            || preg_match('/\A[a-f0-9]{32}\z/', $key) !== 1) {
            throw new DomainException('Review the order and choose how to renew this domain.');
        }
        $pdo = $this->app->db()->pdo();
        $this->domains->owner();
        if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'mysql' || !$pdo->beginTransaction()) {
            throw new RuntimeException('Combined orders require a separate transaction.');
        }
        try {
            $owner = $this->domains->owner(true);
            $terms = $review['terms'];
            if ($owner['customer'] !== $terms['customer'] || $owner['actor'] !== $terms['actor']) {
                throw new DomainException(self::CHANGED);
            }
            $digest = hash('sha256', $key);
            $prior = $pdo->prepare('SELECT id, renewal_choice FROM domain_website_orders
                WHERE customer_id=? AND actor_user_id=? AND request_digest=? FOR UPDATE');
            $prior->execute([$owner['customer'], $owner['actor'], $digest]);
            $saved = $prior->fetch(PDO::FETCH_ASSOC);
            if (is_array($saved)) {
                if ($saved['renewal_choice'] !== $choice) {
                    throw new DomainException('This order was already confirmed. Open its receipt to review the domain choice.');
                }
                $id = (int) $saved['id'];
            } else {
                // A second tab can hold a different review key for the same
                // name. A failed registration leaves no domain claim to find.
                $previous = $pdo->prepare('SELECT id FROM domain_website_orders
                    WHERE customer_id=? AND domain_name=? FOR UPDATE');
                $previous->execute([$owner['customer'], $terms['domain']]);
                if ($previous->fetchColumn() !== false) {
                    throw new DomainException('You already started an order for this name. Open your saved order to continue.');
                }
                $this->domains->currentReview($review, $owner, true);
                $id = $this->accept($pdo, $digest, $review, $choice);
            }
            if (!$pdo->commit()) {
                throw new RuntimeException('Order acceptance could not be confirmed.');
            }
        } catch (Throwable $error) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $error;
        }

        if ($saved === false) {
            $this->attempt($id, 'domain', $review['issued']);
            $this->attempt($id, 'website', $review['issued']);
        }
        return $id;
    }

    /** @param Review $review */
    private function accept(PDO $pdo, string $digest, array $review, string $choice): int
    {
        $domain = $review['terms'];
        $site = $review['site'];
        $plan = $pdo->prepare('SELECT pl.*, p.name AS product_name, p.service_type
            FROM plans pl JOIN products p ON p.id=pl.product_id
            WHERE pl.id=? AND pl.is_active=1 AND p.is_active=1 LOCK IN SHARE MODE');
        $plan->execute([$site['plan']]);
        $row = $plan->fetch(PDO::FETCH_ASSOC);
        $current = is_array($row) ? $this->website($row) : null;
        if ($current === null || !hash_equals($current['version'], $site['version']) || $current['amount'] !== $site['amount']) {
            throw new DomainException(self::CHANGED);
        }
        $pdo->prepare('INSERT INTO domain_website_orders
            (customer_id,actor_user_id,request_digest,line_key,contact_digest,domain_name,domain_plan_id,
             registration_amount,renewal_amount,renewal_choice,website_plan_id,website_product,website_plan,
             monthly_amount,storage_gb,offer_version,accepted_at)
            VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,UTC_TIMESTAMP())')->execute([
                $domain['customer'], $domain['actor'], $digest, bin2hex(random_bytes(16)), self::contact($domain),
                $domain['domain'], $domain['plan'], $domain['registration'], $domain['renewal'], $choice,
                $site['plan'], $site['product'], $site['name'], $site['amount'], $site['storage'], $site['version'],
            ]);
        $id = (int) $pdo->lastInsertId();
        $this->app->audit()->log($domain['actor'], 'domain.website_order_accepted', 'domain_website_order', $id,
            ['domain_plan_id' => $domain['plan'], 'website_plan_id' => $site['plan'], 'renewal' => $choice]);
        return $id;
    }

    /**
     * Never infer completion from a return value or move a completed line back
     * to pending. The underlying transactions publish their own durable receipts.
     */
    public function attempt(int $id, string $line, int $issued): bool
    {
        if (!in_array($line, ['website','domain'], true) || $issued > time() || $issued <= time() - 900) {
            throw new DomainException('Reopen the order to check the saved terms before trying again.');
        }
        $record = $this->record($id);
        if ($record === null) {
            throw new DomainException('This order isn’t available.');
        }
        if ($record[$line === 'domain' ? 'domain_service' : 'invoice_id'] !== null) {
            return true;
        }
        $owner = $this->domains->owner();
        if (!hash_equals((string) $record['contact_digest'], self::contact($owner))) {
            return false;
        }
        $key = (string) $record['line_key'];
        try {
            if ($line === 'domain') {
                $current = $this->domains->review((string) $record['domain_name']);
                if ($current['plan'] !== (int) $record['domain_plan_id']
                    || $current['registration'] !== $record['registration_amount']
                    || $current['renewal'] !== $record['renewal_amount']) {
                    return false;
                }
                $this->domains->place($key, ['terms' => $current, 'issued' => $issued], (string) $record['renewal_choice']);
            } else {
                $this->app->billing()->createOrderOnce($owner['customer'], (int) $record['website_plan_id'],
                    $owner['actor'], null, null, $key, (string) $record['offer_version']);
            }
            return true;
        } catch (DomainException | RuntimeException $error) {
            // An uncertain transaction must not be followed by a second write.
            if ($this->app->db()->pdo()->inTransaction()) {
                throw $error;
            }
            return false;
        }
    }

    /** @return array<string,mixed>|null */
    public function record(int $id): ?array
    {
        if (!$this->enabled()) {
            return null;
        }
        $owner = $this->domains->owner();
        $pdo = $this->app->db()->pdo();
        $query = $pdo->prepare('SELECT b.*, t.service_id AS domain_service
            FROM domain_website_orders b
            LEFT JOIN domain_registration_terms t
                ON t.request_digest=CONVERT(SHA2(b.line_key,256) USING ascii) COLLATE ascii_bin
                AND t.customer_id=b.customer_id AND t.actor_user_id=b.actor_user_id AND t.domain_name=b.domain_name
                AND t.registration_amount=b.registration_amount AND t.renewal_amount=b.renewal_amount
            WHERE b.id=? AND b.customer_id=? AND b.actor_user_id=?');
        $query->execute([$id, $owner['customer'], $owner['actor']]);
        $row = $query->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) {
            return null;
        }
        $fingerprint = CatalogOrderReceipt::fingerprint((int) $row['website_plan_id'], $owner['actor'], null, null);
        $row['invoice_id'] = CatalogOrderReceipt::replay($pdo, $owner['customer'], (string) $row['line_key'], $fingerprint);
        return $row;
    }

    /** @return array{recent:list<array{id:int,domain_name:string}>,next:?int,older:bool} */
    public function history(?int $before = null): array
    {
        if (!$this->enabled()) {
            return ['recent' => [], 'next' => null, 'older' => false];
        }
        $owner = $this->domains->owner();
        $query = $this->app->db()->pdo()->prepare('SELECT id, domain_name FROM domain_website_orders
            WHERE customer_id=? AND actor_user_id=?' . ($before === null ? '' : ' AND id<?') . ' ORDER BY id DESC LIMIT 11');
        $params = [$owner['customer'], $owner['actor']];
        if ($before !== null) {
            $params[] = $before;
        }
        $query->execute($params);
        $rows = [];
        while ($row = $query->fetch(PDO::FETCH_ASSOC)) {
            $rows[] = ['id' => (int) $row['id'], 'domain_name' => (string) $row['domain_name']];
        }
        return ['recent' => array_slice($rows, 0, 10), 'next' => count($rows) > 10 ? $rows[9]['id'] : null,
            'older' => $before !== null];
    }
}
