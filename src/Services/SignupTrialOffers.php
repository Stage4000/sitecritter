<?php
declare(strict_types=1);
namespace App\Services;

use App\Application;
use PDO;
use PDOStatement;
use RuntimeException;
use Throwable;

/** Preparatory configuration only; this service cannot enroll or activate a trial. */
final class SignupTrialOffers
{
    public function __construct(private readonly Application $app) {}

    /** @param array<mixed> $plan */
    public static function eligible(array $plan): bool
    {
        if (($plan['service_type'] ?? null) !== 'website_hosting'
            || !in_array($plan['plan_active'] ?? null, [1, '1', true], true)
            || !in_array($plan['product_active'] ?? null, [1, '1', true], true)
            || !in_array($plan['free_website_signup'] ?? null, [0, '0', false], true)) return false;
        try {
            RecurringPrice::forOrder($plan, null);
            return true;
        } catch (RuntimeException) {
            return false;
        }
    }

    /** @return list<array<mixed>> */
    public function adminOffers(): array
    {
        $this->requireActor();
        $rows = self::query($this->app->db()->pdo(), self::catalogSql() . '
            LEFT JOIN signup_trial_offers o ON o.plan_id=pl.id
            WHERE p.service_type=\'website_hosting\' OR o.plan_id IS NOT NULL
            ORDER BY p.name,pl.name,pl.id')->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as &$row) {
            $row['eligible'] = self::eligible($row);
            $row['trial_days'] = (int) ($row['trial_days'] ?? 14);
            $row['revision'] = (int) ($row['revision'] ?? 0);
            $row['enabled'] = (bool) ($row['enabled'] ?? false);
        }
        unset($row);
        return array_values($rows);
    }

    /** Strict input parsing is shared by HTTP and direct service callers. */
    public static function days(mixed $value): int
    {
        if ((!is_int($value) && !is_string($value)) || preg_match('/\A[1-9][0-9]?\z/D', (string) $value) !== 1
            || (int) $value > 90) throw new RuntimeException('Choose a trial length from 1 to 90 whole days.');
        return (int) $value;
    }

    public function save(int $planId, mixed $days, bool $enabled, int $expectedRevision): int
    {
        $days = self::days($days);
        if ($planId < 1 || $expectedRevision < 0 || $expectedRevision >= PHP_INT_MAX - 1) {
            throw new RuntimeException('Reload the offer before changing it.');
        }
        $actor = $this->requireActor();
        $pdo = $this->app->db()->pdo();
        if ($pdo->inTransaction() || !$pdo->beginTransaction()) throw new RuntimeException('Trial offer storage is unavailable.');
        try {
            $mysql = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
            if ($mysql) {
                $engines = self::query($pdo, "SELECT COUNT(*) FROM information_schema.TABLES
                    WHERE TABLE_SCHEMA=DATABASE() AND ENGINE='InnoDB'
                    AND TABLE_NAME IN ('products','plans','signup_trial_offers','platform_owner','platform_super_admin_grants','users','roles','user_roles','audit_logs')");
                if ((int) $engines->fetchColumn() !== 9) throw new RuntimeException('Trial offers require transactional storage.');
            }
            $lock = $mysql ? ' FOR UPDATE' : '';
            // Serialize with owner/delegate grant changes before rechecking authority.
            if (PlatformSuperAdmin::ownerId($pdo, true) === null) throw new RuntimeException('Super admin access required.');
            $credential = $pdo->prepare('SELECT is_active FROM users WHERE id=?' . $lock);
            $credential->execute([$actor]);
            if (!(bool) $credential->fetchColumn() || $this->requireActor() !== $actor) throw new RuntimeException('Super admin access changed.');
            $query = $pdo->prepare('SELECT pl.id,pl.name,pl.price_monthly,pl.billing_model,pl.billing_unit_amount,pl.currency,
                pl.free_website_signup,pl.is_active AS plan_active,p.name AS product_name,p.service_type,p.is_active AS product_active
                FROM plans pl INNER JOIN products p ON p.id=pl.product_id WHERE pl.id=?' . $lock);
            $query->execute([$planId]);
            $plan = $query->fetch(PDO::FETCH_ASSOC);
            if (!is_array($plan)) throw new RuntimeException('Choose an active paid USD monthly website plan before enabling an offer.');
            $query = $pdo->prepare('SELECT trial_days,enabled,revision FROM signup_trial_offers WHERE plan_id=?' . $lock);
            $query->execute([$planId]);
            $previous = $query->fetch(PDO::FETCH_ASSOC);
            if (!self::eligible($plan) && ($enabled || !is_array($previous))) {
                throw new RuntimeException('Choose an active paid USD monthly website plan before configuring an offer.');
            }
            $revision = is_array($previous) ? (int) $previous['revision'] : 0;
            if ($revision !== $expectedRevision) throw new RuntimeException('This trial offer changed. Reload it before saving.');
            if (is_array($previous) && (int) $previous['trial_days'] === $days && (bool) $previous['enabled'] === $enabled) {
                $pdo->rollBack();
                return $revision;
            }
            $revision++;
            $query = $pdo->prepare(is_array($previous)
                ? 'UPDATE signup_trial_offers SET trial_days=?,enabled=?,revision=?,updated_by=?,updated_at=CURRENT_TIMESTAMP WHERE plan_id=? AND revision=?'
                : 'INSERT INTO signup_trial_offers(trial_days,enabled,revision,updated_by,plan_id,created_at,updated_at) VALUES(?,?,?,?,?,CURRENT_TIMESTAMP,CURRENT_TIMESTAMP)');
            $values = [$days, (int) $enabled, $revision, $actor, $planId];
            if (is_array($previous)) $values[] = $expectedRevision;
            $query->execute($values);
            if ($query->rowCount() !== 1) throw new RuntimeException('The trial offer update could not be confirmed.');
            $this->app->audit()->log($actor, 'signup.trial_offer_configured', 'plan', $planId, [
                'revision'=>$revision, 'trial_days'=>$days, 'enabled'=>$enabled,
                'previous_revision'=>$expectedRevision,
                'previous_trial_days'=>is_array($previous) ? (int) $previous['trial_days'] : null,
                'previous_enabled'=>is_array($previous) ? (bool) $previous['enabled'] : null,
            ]);
            if (!$pdo->commit()) throw new RuntimeException('The trial offer commit could not be confirmed.');
            return $revision;
        } catch (Throwable $error) {
            self::rollbackIfOpen($pdo);
            throw $error;
        }
    }

    /** Re-read transaction state after a statement or commit failure. */
    private static function rollbackIfOpen(PDO $pdo): void
    {
        if ($pdo->inTransaction()) $pdo->rollBack();
    }

    private function requireActor(): int
    {
        if ((new PlatformSuperAdmin($this->app))->currentAccess() === null) throw new RuntimeException('Direct Super admin access required.');
        $actor = PlatformSuperAdmin::id($this->app->auth()->user()['id'] ?? null);
        if ($actor === null) throw new RuntimeException('Direct Super admin access required.');
        return $actor;
    }

    private static function catalogSql(): string
    {
        return 'SELECT pl.id,pl.name,pl.price_monthly,pl.billing_model,pl.billing_unit_amount,pl.currency,
            pl.free_website_signup,pl.is_active AS plan_active,p.name AS product_name,p.service_type,p.is_active AS product_active,
            o.trial_days,o.enabled,o.revision,o.updated_at FROM plans pl INNER JOIN products p ON p.id=pl.product_id';
    }

    private static function query(PDO $pdo, string $sql): PDOStatement
    {
        $query = $pdo->query($sql);
        if (!$query instanceof PDOStatement) throw new RuntimeException('Trial offer storage is unavailable.');
        return $query;
    }
}
