<?php
declare(strict_types=1);

namespace App\Services;

use DateTimeImmutable;
use DateTimeZone;

/** A display-only window; never changes service availability or permissions.
 * @psalm-api Used by the rendered signed-in panel layout.
 */
final class PanelMaintenanceWindow
{
    /** Used by the signed-in panel layout.
     * @psalm-api
     * @return array{phase:'upcoming'|'in_window',start:DateTimeImmutable,end:DateTimeImmutable}|null
     */
    public static function visible(mixed $config, DateTimeImmutable $now): ?array
    {
        if (!is_array($config)) { return null; }
        $start = self::utc($config['starts_at'] ?? null);
        $end = self::utc($config['ends_at'] ?? null);
        if ($start === null || $end === null || $end <= $start || $end <= $now
            || $end->getTimestamp() - $start->getTimestamp() > 172800
            || $start->getTimestamp() - $now->getTimestamp() > 604800) {
            return null;
        }
        return ['phase' => $start <= $now ? 'in_window' : 'upcoming', 'start'=>$start, 'end'=>$end];
    }

    private static function utc(mixed $input): ?DateTimeImmutable
    {
        if (!is_string($input) || preg_match('/\A20[0-9]{2}-[0-9]{2}-[0-9]{2}T[0-9]{2}:[0-9]{2}:[0-9]{2}Z\z/D',$input) !== 1) {
            return null;
        }
        $time = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:s\Z',$input,new DateTimeZone('UTC'));
        return $time !== false && $time->format('Y-m-d\TH:i:s\Z') === $input ? $time : null;
    }
}
