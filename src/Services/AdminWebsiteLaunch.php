<?php

declare(strict_types=1);

namespace App\Services;

use PDO;
use PDOException;

/** One definition for the overview totals and the corresponding service directory filters. */
final class AdminWebsiteLaunch
{
    public const LABELS = [
        'payment' => 'Waiting for payment',
        'preparing' => 'Preparing hosting',
        'verification' => 'Waiting for public-access verification',
        'failed' => 'Setup needs attention',
    ];

    public static function predicate(string $stage): string
    {
        return match ($stage) {
            'payment' => "s.status = 'awaiting_payment'",
            'preparing' => "s.status IN ('queued', 'provisioning', 'reactivating')",
            'verification' => "s.status = 'runtime_ready'",
            'failed' => "s.status IN ('failed', 'provisioning_failed', 'activation_failed')",
            default => '',
        };
    }

    /** @return array<string, int>|null A failed read must not appear as four empty queues. */
    public static function counts(PDO $pdo): ?array
    {
        $columns = [];
        foreach (array_keys(self::LABELS) as $stage) {
            $columns[] = 'COUNT(CASE WHEN ' . self::predicate($stage) . ' THEN 1 END) AS ' . $stage;
        }
        try {
            $statement = $pdo->query('SELECT ' . implode(', ', $columns) . "
                FROM services s WHERE s.service_type = 'website_hosting'");
            $row = $statement === false ? false : $statement->fetch(PDO::FETCH_ASSOC);
        } catch (PDOException) {
            return null;
        }
        if (!is_array($row)) {
            return null;
        }
        $counts = [];
        foreach (array_keys(self::LABELS) as $stage) {
            $counts[$stage] = (int) $row[$stage];
        }
        return $counts;
    }
}
