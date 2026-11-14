<?php

declare(strict_types=1);

namespace App\Services;

use PDO;
use RuntimeException;

final class FormRequestLimit
{
    /** Reserve one attempt in this website's one-minute window. */
    public static function reserve(PDO $pdo, int $websiteId, int $limit, int $now): void
    {
        if ($pdo->inTransaction() || $pdo->getAttribute(PDO::ATTR_ERRMODE) !== PDO::ERRMODE_EXCEPTION) {
            throw new RuntimeException('The form request limit requires a standalone database operation.');
        }

        $minuteStart = intdiv($now, 60) * 60;
        $initialize = match ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME)) {
            'mysql' => 'INSERT INTO website_form_request_windows (website_id, minute_start, attempts)
                        VALUES (:website, :minute, 0) ON DUPLICATE KEY UPDATE website_id=website_id',
            'sqlite' => 'INSERT INTO website_form_request_windows (website_id, minute_start, attempts)
                         VALUES (:website, :minute, 0) ON CONFLICT(website_id) DO NOTHING',
            default => throw new RuntimeException('The form request limit is unavailable.'),
        };
        $pdo->prepare($initialize)->execute(['website' => $websiteId, 'minute' => $minuteStart]);

        $claim = $pdo->prepare(
            'UPDATE website_form_request_windows
             SET attempts = CASE WHEN minute_start < :reset_minute THEN 1 ELSE attempts + 1 END,
                 minute_start = :claim_minute
             WHERE website_id = :website AND (minute_start < :previous_minute
                 OR (minute_start = :current_minute AND attempts < :limit))'
        );
        $claim->execute([
            'website' => $websiteId,
            'reset_minute' => $minuteStart,
            'claim_minute' => $minuteStart,
            'previous_minute' => $minuteStart,
            'current_minute' => $minuteStart,
            'limit' => $limit,
        ]);
        if ($claim->rowCount() !== 1) {
            throw new FormRequestLimitReached($minuteStart + 60 - $now);
        }
    }
}
