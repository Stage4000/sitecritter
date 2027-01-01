<?php

declare(strict_types=1);

namespace App\Services;

use App\Application;
use DomainException;
use PDO;
use RuntimeException;
use Throwable;

/**
 * A stand-alone annual term has its own owner, order and expiry. No website,
 * subscription, payment, zone or provisioning job is created here.
 *
 * @phpstan-type Terms array{domain:string,actor:int,customer:int,contact:string,account:string,plan:int,registration:string,renewal:string,suffix:string}
 */
final class StandaloneDomainOrder
{
    private const TERMS = 'standalone-year-v1';
    private const EXPIRED = 'This review has changed or expired. Check the domain and both prices again.';
    private const UNAVAILABLE = 'That name is unavailable. Try another domain.';

    public function __construct(private readonly Application $app) {}

    /** @return array{actor:int,customer:int,contact:string,account:string} */
    public function owner(bool $lock = false): array
    {
        if (!AnnualDomainOffers::enabled($this->app) || !PlatformSuperAdmin::isDirectSession()) {
            throw new DomainException('Only the account owner can review domain orders.');
        }
        $user = $lock ? $this->app->auth()->user() : $this->app->auth()->refreshUser();
        if ($user === null || $user['roles'] !== ['customer'] || empty($user['customer_id'])) {
            throw new DomainException('Sign in with your customer account.');
        }
        $pdo = $this->app->db()->pdo();
        $query = $pdo->prepare("SELECT u.id, u.customer_id, u.email, c.name
            FROM customers c JOIN users u ON u.customer_id = c.id
            WHERE c.id = ? AND c.status = 'active' AND u.id = ? AND u.is_active = 1 AND u.auth_generation = ?"
            . ($lock ? ' FOR UPDATE' : ''));
        $query->execute([$user['customer_id'], $user['id'], $user['auth_generation']]);
        $row = $query->fetch(PDO::FETCH_ASSOC);
        if ($row === false || trim((string) $row['name']) === '' || filter_var($row['email'], FILTER_VALIDATE_EMAIL) === false) {
            throw new DomainException('Check the name and email address on the active account.');
        }
        if ($lock) {
            $roles = $pdo->prepare('SELECT r.name FROM user_roles ur JOIN roles r ON r.id = ur.role_id
                WHERE ur.user_id = ? LOCK IN SHARE MODE');
            $roles->execute([$row['id']]);
            if ($roles->fetchAll(PDO::FETCH_COLUMN) !== ['customer']) {
                throw new DomainException('Sign in with your customer account.');
            }
        }
        return ['actor' => (int) $row['id'], 'customer' => (int) $row['customer_id'],
            'contact' => (string) $row['email'], 'account' => (string) $row['name']];
    }

    /** @return Terms */
    public function review(string $name): array
    {
        return $this->quote($name, $this->owner(), false);
    }

    /**
     * @param array{actor:int,customer:int,contact:string,account:string} $owner
     * @return Terms
     */
    private function quote(string $name, array $owner, bool $lock): array
    {
        $name = strtolower(trim($name, " \t"));
        if (!preg_match('/\A(?!xn--)[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.([a-z]{2,63})\.?\z/', $name, $parts)) {
            throw new DomainException('Enter just the name and extension, such as studio.com, without www, a path or a subdomain.');
        }
        $name = (new RegistrarDomainPolicy())->assertValidDomain($name);
        $price = (new AnnualDomainOffers($this->app))->forSuffix($parts[1], $lock);
        if ($price === null) {
            throw new DomainException('We don’t have both annual prices for that extension. Choose a listed extension.');
        }
        $pdo = $this->app->db()->pdo();
        if (DomainNameClaim::taken($pdo, $name, $lock)) {
            throw new DomainException(self::UNAVAILABLE);
        }
        // A held or uncertain registration reserves a name before there is a
        // domain record. Never reveal the other account or the hold to a buyer.
        $suffix = $lock && $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
        $reservation = $pdo->prepare('SELECT 1 FROM domain_registrar_operations WHERE active_domain = ? LIMIT 1' . $suffix);
        $reservation->execute([$name]);
        if ($reservation->fetchColumn() !== false) {
            throw new DomainException(self::UNAVAILABLE);
        }
        $check = self::registrar()->search($name);
        if (($check['domain_name'] ?? null) !== $name || ($check['available'] ?? false) !== true) {
            throw new DomainException(self::UNAVAILABLE);
        }
        if (($check['premium'] ?? null) !== false) {
            throw new DomainException('Premium names need individual pricing. Choose a standard name.');
        }
        return ['domain' => $name] + $owner + $price;
    }

    /**
     * A form correction must not redisplay a retired offer or an old contact.
     * The final submission repeats this check under the owner and catalog locks.
     *
     * @param array<mixed> $review
     * @param array{actor:int,customer:int,contact:string,account:string} $owner
     * @return Terms
     */
    public function currentReview(array $review, array $owner, bool $lock = false): array
    {
        $issued = $review['issued'] ?? null;
        $terms = $review['terms'] ?? null;
        $now = time();
        if (!is_int($issued) || $issued > $now || $issued <= $now - 900
            || !is_array($terms) || !is_string($terms['domain'] ?? null)) {
            throw new DomainException(self::EXPIRED);
        }
        $fresh = $this->quote($terms['domain'], $owner, $lock);
        if ($fresh !== $terms) {
            throw new DomainException(self::EXPIRED);
        }
        return $fresh;
    }

    /**
     * @param array<mixed> $review Server-held terms only. Never accept a browser-supplied price.
     * @return int The original service on exact replay, including after a lost response.
     */
    public function place(string $key, array $review, string $choice): int
    {
        if (!in_array($choice, ['manual', 'automatic'], true) || !preg_match('/\A[a-f0-9]{32}\z/', $key)) {
            throw new DomainException('Choose how you want to renew this domain.');
        }
        $pdo = $this->app->db()->pdo();
        // Resolve the session before opening the transaction. The owner lock must
        // precede the first snapshot read so a concurrent retry sees the first receipt.
        $this->app->auth()->refreshUser();
        if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'mysql' || !$pdo->beginTransaction()) {
            throw new RuntimeException('Annual registrations require a separate transaction.');
        }
        try {
            $owner = $this->owner(true);
            $terms = $review['terms'] ?? null;
            if (!is_array($terms) || !is_string($terms['domain'] ?? null)
                || ($terms['actor'] ?? null) !== $owner['actor'] || ($terms['customer'] ?? null) !== $owner['customer']) {
                throw new DomainException(self::EXPIRED);
            }
            $digest = hash('sha256', $key);
            $saved = $pdo->prepare('SELECT service_id, renewal_choice, domain_name FROM domain_registration_terms
                WHERE customer_id = ? AND actor_user_id = ? AND request_digest = ?');
            $saved->execute([$owner['customer'], $owner['actor'], $digest]);
            $prior = $saved->fetch(PDO::FETCH_ASSOC);
            if ($prior !== false) {
                if ($prior['renewal_choice'] !== $choice || $prior['domain_name'] !== $terms['domain']) {
                    throw new DomainException('This review was already used. Open the saved domain to check its terms.');
                }
                $service = (int) $prior['service_id'];
            } else {
                $fresh = $this->currentReview($review, $owner, true);
                $service = $this->record($pdo, $fresh, $choice, $digest);
            }
            if (!$pdo->commit()) {
                throw new RuntimeException('The commit could not be confirmed.');
            }
            return $service;
        } catch (Throwable $error) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $error;
        }
    }

    // This adapter has no external side effects. Never replace it with a network
    // purchase inside this transaction. Paid dispatch needs separate reconciliation.
    private static function registrar(): RegistrarService
    {
        return new RegistrarService('simulated', '', '');
    }

    /** @param Terms $terms */
    private function record(PDO $pdo, array $terms, string $choice, string $digest): int
    {
        $customer = $terms['customer'];
        $domain = $terms['domain'];
        $amount = $terms['registration'];
        $result = self::registrar()->purchase($domain, 1);
        if ($result['provider'] !== 'simulated' || $result['status'] !== 'active'
            || !$result['provider_reference'] || !$result['registered_at'] || !$result['expires_at']) {
            throw new RuntimeException('Registration receipt unavailable.');
        }
        $pdo->prepare("INSERT INTO services
            (customer_id, plan_id, name, service_type, status, billing_status, created_at, updated_at)
            VALUES (?, ?, ?, 'domain_service', 'simulated', 'simulated', NOW(), NOW())")
            ->execute([$customer, $terms['plan'], $domain]);
        $service = (int) $pdo->lastInsertId();
        // Reserve the name in the shared namespace. No hosting primary, DNS
        // target or legacy website registrar binding is implied by a purchase.
        $pdo->prepare("INSERT INTO domains
            (customer_id, service_id, domain_name, is_primary, status, registrar_status,
             registrar_auto_renew, registered_at, expires_at, created_at, updated_at)
            VALUES (?, ?, ?, 0, 'unlinked', 'simulated', 0, ?, ?, NOW(), NOW())")
            ->execute([$customer, $service, $domain, $result['registered_at'], $result['expires_at']]);
        $domainId = (int) $pdo->lastInsertId();
        $pdo->prepare("INSERT INTO orders (customer_id, status, total_amount, currency, created_at, updated_at)
            VALUES (?, 'simulated', ?, 'USD', NOW(), NOW())")->execute([$customer, $amount]);
        $order = (int) $pdo->lastInsertId();
        $pdo->prepare('INSERT INTO order_items
            (order_id, service_id, description, unit_amount, quantity, total_amount, created_at)
            VALUES (?, ?, ?, ?, 1, ?, NOW())')
            ->execute([$order, $service, 'One year of registration for ' . $domain, $amount, $amount]);
        $pdo->prepare("INSERT INTO domain_registration_terms
            (service_id, domain_id, order_id, customer_id, actor_user_id, request_digest, domain_name,
             currency, registration_amount, renewal_amount, term_years, renewal_choice, terms_version,
             accepted_at, registrar_provider, registrar_reference, registered_at, expires_at, dns_authority)
            VALUES (?, ?, ?, ?, ?, ?, ?, 'USD', ?, ?, 1, ?, ?, UTC_TIMESTAMP(), 'simulated', ?, ?, ?, 'unassigned')")
            ->execute([$service, $domainId, $order, $customer, $terms['actor'], $digest, $domain, $amount,
                $terms['renewal'], $choice, self::TERMS, $result['provider_reference'],
                $result['registered_at'], $result['expires_at']]);
        $this->app->audit()->log($terms['actor'], 'domain.registration_simulated', 'service', $service,
            ['order_id' => $order, 'domain_id' => $domainId, 'terms' => self::TERMS, 'renewal' => $choice]);
        return $service;
    }

    /**
     * @return array{records:list<array<string,mixed>>,next:?int}
     */
    public function records(?int $service = null, ?int $before = null): array
    {
        $owner = $this->owner();
        $sql = "SELECT t.service_id, t.order_id, t.domain_name, t.registration_amount, t.renewal_amount,
                       t.currency, t.term_years, t.renewal_choice, t.registered_at, t.expires_at, t.dns_authority,
                       CASE WHEN t.expires_at <= UTC_TIMESTAMP() THEN 'past'
                            WHEN t.expires_at <= UTC_TIMESTAMP() + INTERVAL 30 DAY THEN 'soon'
                            ELSE 'later' END AS expiry_window
                FROM domain_registration_terms t
                JOIN services s ON s.id = t.service_id AND s.customer_id = t.customer_id
                JOIN domains d ON d.id = t.domain_id AND d.customer_id = t.customer_id
                    AND d.service_id = s.id AND BINARY d.domain_name = BINARY t.domain_name
                JOIN orders o ON o.id = t.order_id AND o.customer_id = t.customer_id
                WHERE t.customer_id = ? AND t.registrar_provider = 'simulated'
                    AND s.service_type = 'domain_service' AND s.parent_service_id IS NULL";
        $params = [$owner['customer']];
        if ($service !== null) {
            $sql .= ' AND t.service_id = ?';
            $params[] = $service;
        }
        if ($before !== null) {
            $sql .= ' AND t.service_id < ?';
            $params[] = $before;
        }
        $stmt = $this->app->db()->pdo()->prepare($sql . ' ORDER BY t.service_id DESC LIMIT 13');
        $stmt->execute($params);
        /** @var list<array<string,mixed>> $rows */
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        return ['records' => array_slice($rows, 0, 12), 'next' => count($rows) > 12 ? (int) $rows[11]['service_id'] : null];
    }
}
