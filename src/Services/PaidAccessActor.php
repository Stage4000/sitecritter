<?php

declare(strict_types=1);

namespace App\Services;

use DomainException;
use PDO;

final class PaidAccessActor
{
    public static function requireCurrent(PDO $pdo, int $actor, int $customer, string $lock): void
    {
        // An exclusive parent-row lock serializes changes to the active user and new role mappings.
        $user = $pdo->prepare('SELECT id FROM users WHERE id = :actor AND customer_id = :customer AND is_active = 1' . $lock);
        $user->execute(['actor' => $actor, 'customer' => $customer]);
        if ($user->fetchColumn() === false) {
            throw new DomainException('Your website permissions changed. Return to the dashboard and reopen this website.', 409);
        }

        $roles = $pdo->prepare('SELECT r.name FROM user_roles ur INNER JOIN roles r ON r.id = ur.role_id WHERE ur.user_id = :actor'
            . ($lock === '' ? '' : ' LOCK IN SHARE MODE'));
        $roles->execute(['actor' => $actor]);
        $current = $roles->fetchAll(PDO::FETCH_COLUMN);
        if (!in_array('customer', $current, true) || in_array('admin', $current, true)) {
            throw new DomainException('Your website permissions changed. Return to the dashboard and reopen this website.', 409);
        }
    }
}
