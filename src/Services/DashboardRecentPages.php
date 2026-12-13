<?php

declare(strict_types=1);

namespace App\Services;

use App\Support\SavedTimestamp;
use DateTimeImmutable;
use DateTimeZone;

/**
 * Read only the page metadata already loaded for the customer's filtered websites.
 * @psalm-api Used by the customer dashboard view.
 */
final class DashboardRecentPages
{
    private const LIMIT = 5;

    /**
     * @param array<array<mixed>> $services
     * @return list<array{service:int,page:int,site:string,title:string,home:bool,updated:DateTimeImmutable}>
     */
    public static function forWebsites(array $services): array
    {
        $recent = [];
        $utc = new DateTimeZone('UTC');
        foreach ($services as $service) {
            $id = PlatformSuperAdmin::id($service['id'] ?? null);
            $site = $service['website'] ?? null;
            if ($id === null || !is_array($site) || ($service['status'] ?? null) !== 'active'
                || !empty($service['parent_hold_service_id']) || !BuilderEnrollmentPolicy::allows($service)
                || PlatformSuperAdmin::id($site['service_id'] ?? null) !== $id || !is_array($site['pages'] ?? null)) {
                continue;
            }
            $name = is_string($service['name'] ?? null) ? trim($service['name']) : '';
            foreach ($site['pages'] as $row) {
                if (!is_array($row)) {
                    continue;
                }
                $page = PlatformSuperAdmin::id($row['id'] ?? null);
                $updated = SavedTimestamp::parse($row['updated_at'] ?? null);
                if ($page === null || $updated === null || !is_string($row['title'] ?? null)) {
                    continue;
                }
                $title = trim($row['title']);
                $recent[] = [
                    'service' => $id,
                    'page' => $page,
                    'site' => $name !== '' ? $name : 'Website #' . $id,
                    'title' => $title !== '' ? $title : 'Page #' . $page,
                    'home' => in_array($row['is_homepage'] ?? null, [true, 1, '1'], true),
                    'updated' => $updated->setTimezone($utc),
                ];
                // Keep the working set bounded. Template pages often share a timestamp.
                usort($recent, static fn (array $a, array $b): int =>
                    $b['updated'] <=> $a['updated'] ?: $b['home'] <=> $a['home'] ?: $b['page'] <=> $a['page']);
                if (count($recent) > self::LIMIT) {
                    array_pop($recent);
                }
            }
        }
        return $recent;
    }
}
