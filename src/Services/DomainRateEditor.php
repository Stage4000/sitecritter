<?php

declare(strict_types=1);

namespace App\Services;

use App\Application;
use DomainException;
use InvalidArgumentException;
use PDO;
use PDOException;
use RuntimeException;
use Throwable;

/**
 * Maintain the rate offered to future registrants. Never edit a customer's accepted terms.
 *
 * @phpstan-type Plan array{id:int, name:string, product:string, registration:string, suffix:?string, renewal:?string, version:string}
 * @phpstan-type Proposal array{suffix:string, renewal:string, review:string}
 */
final class DomainRateEditor
{
    public function __construct(private readonly Application $app) {}

    /** @return Plan|null */
    public function plan(int $id): ?array
    {
        return $this->read($id, false);
    }

    /** @return Plan|null */
    private function read(int $id, bool $lock): ?array
    {
        // Keep unmapped annual plans visible. Never replace a saved mapping
        // just because an existing price or suffix cannot be interpreted.
        $query = $this->app->db()->pdo()->prepare("SELECT p.id, p.name, p.product_id, product.name AS product,
                p.billing_unit_amount, p.currency, a.suffix, a.renewal_amount
            FROM plans p JOIN products product ON product.id=p.product_id
            LEFT JOIN annual_domain_offers a ON a.plan_id=p.id
            WHERE p.id=? AND p.is_active=1 AND product.is_active=1 AND product.service_type='domain_service'
                AND p.billing_model='domain_annual' AND p.price_monthly=0 AND p.currency='USD'"
            . ($lock ? ' FOR UPDATE' : ''));
        $query->execute([$id]);
        $row = $query->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) {
            return null;
        }
        $suffix = $row['suffix'];
        if ($suffix !== null && (!is_string($suffix) || !preg_match('/\A[a-z]{2,63}\z/', $suffix))) {
            throw new RuntimeException('Check the stored extension.');
        }
        return [
            'id' => $id, 'name' => (string) $row['name'], 'product' => (string) $row['product'],
            'registration' => RecurringPrice::line($row['billing_unit_amount'], $row['currency'], 1)['unit'],
            'suffix' => $suffix, 'renewal' => $suffix === null ? null
                : RecurringPrice::line($row['renewal_amount'], $row['currency'], 1)['unit'],
            'version' => hash('sha256', serialize($row)),
        ];
    }

    /**
     * @param Plan $plan
     * @return Proposal
     */
    public static function propose(array $plan, string $version, string $extension, string $amount): array
    {
        if (!hash_equals($plan['version'], $version)) {
            throw new DomainException('The plan changed. Open the latest prices before editing.');
        }
        $suffix = strtolower(trim($extension));
        if (str_starts_with($suffix, '.')) {
            $suffix = substr($suffix, 1);
        }
        if (!preg_match('/\A[a-z]{2,63}\z/', $suffix)) {
            throw new InvalidArgumentException('Enter a single extension of 2 to 63 letters, such as .com.');
        }
        if ($plan['suffix'] !== null && $suffix !== $plan['suffix']) {
            throw new DomainException('This plan already has an extension. Open the latest prices.');
        }
        try {
            $renewal = RecurringPrice::line(trim($amount), 'USD', 1)['unit'];
        } catch (RuntimeException) {
            throw new InvalidArgumentException('Enter a renewal price from $0.01 to $999,999.99 with up to two decimal places. Leave out the dollar sign and commas.');
        }
        if ($plan['renewal'] === $renewal) {
            throw new InvalidArgumentException('This is already the saved renewal price. Enter a different price to review a change.');
        }
        $review = hash('sha256', serialize([$version, $suffix, $renewal]));
        return compact('suffix', 'renewal', 'review');
    }

    public function save(int $id, int $actor, string $version, string $suffix, string $amount, string $review): void
    {
        $pdo = $this->app->db()->pdo();
        if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'mysql' || $pdo->inTransaction() || !$pdo->beginTransaction()) {
            throw new RuntimeException('Transactional catalog storage required.');
        }
        try {
            $tables = $pdo->query("SELECT COUNT(*) FROM information_schema.TABLES
                WHERE TABLE_SCHEMA=DATABASE() AND ENGINE='InnoDB'
                AND TABLE_NAME IN ('products','plans','annual_domain_offers','platform_owner','platform_super_admin_grants',
                    'users','roles','user_roles','audit_logs')");
            if (!$tables || (int) $tables->fetchColumn() !== 9 || PlatformSuperAdmin::ownerId($pdo, true) === null
                || (new PlatformSuperAdmin($this->app))->currentAccess() === null
                || !$this->app->auth()->hasRole('admin')
                || PlatformSuperAdmin::id($this->app->auth()->user()['id'] ?? null) !== $actor) {
                throw new RuntimeException('Catalog access unavailable.');
            }
            $plan = $this->read($id, true);
            if ($plan === null) {
                throw new DomainException('The plan is no longer available. Return to Products and plans.');
            }
            $proposal = self::propose($plan, $version, $suffix, $amount);
            if (!hash_equals($proposal['review'], $review)) {
                throw new DomainException('The submitted prices differ from your review. Check the latest prices again.');
            }
            $extension = $proposal['suffix'];
            $price = $proposal['renewal'];
            if ($plan['suffix'] === null) {
                $write = $pdo->prepare('INSERT INTO annual_domain_offers (suffix, plan_id, renewal_amount) VALUES (?, ?, ?)');
                try {
                    $write->execute([$extension, $id, $price]);
                } catch (PDOException $error) {
                    if (($error->errorInfo[1] ?? null) === 1062) {
                        throw new DomainException('That extension or plan is already assigned. Check the saved catalog before trying again.');
                    }
                    throw $error;
                }
            } else {
                $write = $pdo->prepare('UPDATE annual_domain_offers SET renewal_amount=? WHERE plan_id=? AND suffix=?');
                $write->execute([$price, $id, $extension]);
            }
            if ($write->rowCount() !== 1) {
                throw new RuntimeException('Could not confirm the saved offer.');
            }
            $this->app->audit()->log($actor, 'catalog.product_renewal_saved', 'plan', $id, [
                'suffix' => $extension, 'registration_usd' => $plan['registration'],
                'previous_renewal_usd' => $plan['renewal'], 'renewal_usd' => $price,
            ]);
            if (!$pdo->commit()) {
                throw new RuntimeException('Could not confirm the rate change.');
            }
        } catch (Throwable $error) {
            self::rollbackIfOpen($pdo);
            throw $error;
        }
    }

    /** A failed statement can already have rolled back the transaction. */
    private static function rollbackIfOpen(PDO $pdo): void
    {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
    }
}
