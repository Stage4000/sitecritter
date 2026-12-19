<?php

declare(strict_types=1);

namespace App\Services;

use App\Support\SavedTimestamp;
use PDO;
use PDOException;

/**
 * One metadata read for the visible websites. Neither page bodies nor published
 * content belong in the directory. Builder rechecks access and the exact saved
 * revision when a preview opens.
 *
 * @phpstan-type SavedPage array{id:int,title:string,revision:int,updated:?\DateTimeImmutable}
 * @phpstan-type Activity array{count:int,home:?SavedPage,recent:?SavedPage}
 */
final class WebsiteDirectoryPages
{
    /**
     * @param array<int,int> $websites Visible service ID to enrolled website ID.
     * @return array<int,Activity>
     */
    public static function read(PDO $pdo, int $customerId, array $websites): array
    {
        if (!$websites || !PlatformSuperAdmin::isDirectSession()) {
            return [];
        }
        $markers = implode(',', array_fill(0, count($websites), '?'));
        try {
            $query = $pdo->prepare(
                "SELECT s.id AS service_id, w.id AS website_id,
                        (SELECT COUNT(*) FROM website_pages WHERE website_id = w.id) AS page_count,
                        h.id AS home_id, h.title AS home_title, h.updated_at AS home_updated, hr.id AS home_revision,
                        r.id AS recent_id, r.title AS recent_title, r.updated_at AS recent_updated, rr.id AS recent_revision
                 FROM services s
                 JOIN plans p ON p.id = s.plan_id AND p.builder_enabled = 1
                 JOIN websites w ON w.service_id = s.id AND w.builder_enrolled = 1
                 LEFT JOIN website_pages h ON h.id = (
                     SELECT CASE WHEN COUNT(*) = 1 THEN MIN(id) END FROM website_pages
                     WHERE website_id = w.id AND is_homepage = 1
                 ) AND h.slug = '/'
                 LEFT JOIN website_page_revisions hr ON hr.id = h.current_revision_id AND hr.page_id = h.id
                 LEFT JOIN website_pages r ON r.id = (
                     SELECT id FROM website_pages WHERE website_id = w.id
                     ORDER BY updated_at DESC, is_homepage DESC, id DESC LIMIT 1
                 )
                 LEFT JOIN website_page_revisions rr ON rr.id = r.current_revision_id AND rr.page_id = r.id
                 WHERE s.customer_id = ? AND s.id IN ($markers) AND s.service_type = 'website_hosting'
                   AND s.status = 'active' AND s.parent_hold_service_id IS NULL"
            );
            $query->execute([$customerId, ...array_keys($websites)]);
            /** @var list<array{service_id:int|string,website_id:int|string,page_count:int|string,...}> $rows */
            $rows = $query->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException) {
            // If page storage is unavailable, preserve the existing service links.
            return [];
        }
        $result = [];
        foreach ($rows as $row) {
            $id = (int) $row['service_id'];
            if (($websites[$id] ?? null) !== (int) $row['website_id']) {
                continue;
            }
            $result[$id] = [
                'count' => (int) $row['page_count'],
                'home' => self::page($row, 'home'),
                'recent' => self::page($row, 'recent'),
            ];
        }
        return $result;
    }

    /**
     * @param array<mixed> $row
     * @return SavedPage|null
     */
    private static function page(array $row, string $prefix): ?array
    {
        $id = CustomerSupportGrants::id($row[$prefix . '_id'] ?? null);
        $revision = CustomerSupportGrants::id($row[$prefix . '_revision'] ?? null);
        $title = $row[$prefix . '_title'] ?? null;
        if ($id === null || $revision === null || !is_string($title)) {
            return null;
        }
        return [
            'id' => $id,
            'title' => trim($title) !== '' ? trim($title) : 'Page #' . $id,
            'revision' => $revision,
            'updated' => SavedTimestamp::parse($row[$prefix . '_updated'] ?? null),
        ];
    }
}
