<?php
declare(strict_types=1);

namespace App\Services;

use App\Application;
use PDO;
use RuntimeException;

final class CustomerProfileService
{
    public function __construct(private readonly Application $app) {}

    /** @return array{user_id: int, customer_id: int, full_name: string, company_name: string, email: string, billing_email: string, version: string} */
    public function read(int $userId, int $customerId, bool $lock = false): array
    {
        $pdo = $this->app->db()->pdo();
        if ($userId < 1 || $customerId < 1 || ($lock && !$pdo->inTransaction())) { throw new ProfileAccessDenied(); }
        $suffix = $lock && $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
        // Customer before user: all profile writers use the same lock order.
        $query = $pdo->prepare('SELECT id, name, billing_email FROM customers WHERE id=:id AND status=:status' . $suffix);
        $query->execute(['id' => $customerId, 'status' => 'active']); $customer = $query->fetch(PDO::FETCH_ASSOC);
        $query = $pdo->prepare('SELECT id, customer_id, name, email FROM users WHERE id=:id AND customer_id=:customer_id AND is_active=1' . $suffix);
        $query->execute(['id' => $userId, 'customer_id' => $customerId]); $user = $query->fetch(PDO::FETCH_ASSOC);
        // Lock membership too: a concurrent role revocation cannot pass between
        // authorization and the profile writes in the same transaction.
        $query = $pdo->prepare('SELECT r.name FROM user_roles ur INNER JOIN roles r ON r.id=ur.role_id WHERE ur.user_id=:id' . $suffix);
        $query->execute(['id' => $userId]); $roles = $query->fetchAll(PDO::FETCH_COLUMN);
        if (!$customer || !$user || !in_array('customer', $roles, true) || in_array('admin', $roles, true)) { throw new ProfileAccessDenied(); }
        $profile = ['user_id' => (int) $user['id'], 'customer_id' => (int) $user['customer_id'],
            'full_name' => (string) $user['name'], 'company_name' => (string) $customer['name'],
            'email' => (string) $user['email'], 'billing_email' => (string) $customer['billing_email']];
        $profile['version'] = hash('sha256', json_encode([$profile['user_id'], $profile['customer_id'], $profile['full_name'], $profile['company_name']], JSON_THROW_ON_ERROR));
        return $profile;
    }

    /** @return array{user_id: int, customer_id: int, full_name: string, company_name: string, email: string, billing_email: string, version: string} */
    public function save(int $userId, int $customerId, CustomerProfileInput $input, string $version): array
    {
        if ($input->errors !== [] || preg_match('/\A[a-f0-9]{64}\z/D', $version) !== 1) { throw new \InvalidArgumentException('Invalid profile submission.'); }
        $pdo = $this->app->db()->pdo();
        $this->beginOwnedTransaction($pdo);
        try {
            $current = $this->read($userId, $customerId, true);
            // Identical repeated/uncertain-commit submissions are a verified no-op.
            if ($current['full_name'] === $input->values['full_name'] && $current['company_name'] === $input->values['company_name']) {
                $pdo->commit(); return $current;
            }
            if (!hash_equals($current['version'], $version)) { throw new ProfileConflict(); }
            $query = $pdo->prepare('UPDATE customers SET name=:name, updated_at=NOW() WHERE id=:id');
            $query->execute(['name' => $input->values['company_name'], 'id' => $customerId]);
            $query = $pdo->prepare('UPDATE users SET name=:name, updated_at=NOW() WHERE id=:id AND customer_id=:customer_id');
            $query->execute(['name' => $input->values['full_name'], 'id' => $userId, 'customer_id' => $customerId]);
            $this->app->audit()->log($userId, 'customer.profile_updated', 'customer', $customerId,
                ['fields' => ['full_name', 'company_name']]);
            // Bind the acknowledgement to the locked write, not a later read
            // that could include another tab's changes after this commit.
            $saved = $this->read($userId, $customerId, true);
            $pdo->commit();
            return $saved;
        } catch (\Throwable $error) {
            if ($pdo->inTransaction()) { $pdo->rollBack(); }
            throw $error;
        }
    }

    private function beginOwnedTransaction(PDO $pdo): void
    {
        if ($pdo->inTransaction()) { throw new RuntimeException('Profile save cannot join an ambient transaction.'); }
        if (!$pdo->beginTransaction()) { throw new RuntimeException('Profile transaction could not begin.'); }
    }
}
