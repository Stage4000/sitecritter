<?php

declare(strict_types=1);

namespace App\Services;

use App\Support\SavedTimestamp;
use App\View\BuilderPageVersion;
use PDO;
use PDOException;

/**
 * One result per editable page. The revision join binds the preview to the
 * page and gives us a unique cursor even when many pages were saved at once.
 * The ordinary list uses metadata alone. Only an explicit comparison reads wording.
 * @phpstan-import-type Change from BuilderWordingChanges
 *
 * @phpstan-type Page array{service:int,site:string,domain:string,id:int,title:string,path:string,home:bool,
 *     saved:?\DateTimeImmutable,revision:int,published:?int,version:BuilderPageVersion}
 * @phpstan-type Comparison array{page:Page,published_number:int,saved_number:int,changes:list<Change>}
 * @phpstan-type Results array{pages:list<Page>,newer:?int,older:?int}
 */
final class WebsitePageLibrary
{
    private const LIMIT = 12;

    private const PAGES = " FROM services s
        JOIN plans p ON p.id = s.plan_id AND p.builder_enabled = 1
        JOIN websites w ON w.service_id = s.id AND w.builder_enrolled = 1
        JOIN website_pages b ON b.website_id = w.id
        JOIN website_page_revisions r ON r.page_id = b.id AND r.id = b.current_revision_id";

    private const AVAILABLE = " WHERE s.customer_id = :owner AND s.service_type = 'website_hosting'
        AND s.status = 'active' AND s.parent_service_id IS NULL AND s.parent_hold_service_id IS NULL";

    public const VERSIONS = [
        'all' => 'All versions',
        'draft' => BuilderPageVersion::Draft->value,
        'changed' => BuilderPageVersion::Changed->value,
        'published' => BuilderPageVersion::Published->value,
    ];

    /** Recheck the library scope on each frame request. Builder checks the reviewed revision separately. */
    public static function canPreview(PDO $pdo, int $customerId, int $serviceId, int $pageId): bool
    {
        if ($customerId < 1 || !PlatformSuperAdmin::isDirectSession()) {
            return false;
        }
        try {
            $check = $pdo->prepare('SELECT 1' . self::PAGES . self::AVAILABLE . ' AND s.id = :service AND b.id = :page');
            $check->execute(['owner' => $customerId, 'service' => $serviceId, 'page' => $pageId]);
            return $check->fetchColumn() !== false;
        } catch (PDOException) {
            return false;
        }
    }

    /**
     * Bind both revisions to the exact page shown in this window of results.
     * Recheck eligibility in the content query in case access or either pointer
     * changed after the metadata read. No arbitrary historical revision lookup.
     *
     * @param list<Page> $pages
     * @return Comparison|null
     */
    public static function compare(PDO $pdo, int $customerId, ?int $actor, array $pages, ?int $id, ?int $saved, ?int $published): ?array
    {
        if ($customerId < 1 || $actor === null || $actor < 1 || !PlatformSuperAdmin::isDirectSession() || $saved === null || $published === null) {
            return null;
        }
        foreach ($pages as $page) {
            if ($page['id'] !== $id || $page['version'] !== BuilderPageVersion::Changed
                || $page['revision'] !== $saved || $page['published'] !== $published) {
                continue;
            }
            try {
                $limit = BuilderPageSubmission::MAX_BYTES;
                $size = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite'
                    ? 'length(CAST(%s AS BLOB))' : 'OCTET_LENGTH(%s)';
                $read = $pdo->prepare('SELECT r.content_json AS saved_copy, published.content_json AS published_copy,
                        r.revision_number AS saved_number, published.revision_number AS published_number'
                    . self::PAGES . " JOIN website_page_revisions published ON published.page_id = b.id
                        AND published.id = b.published_revision_id
                        JOIN customers c ON c.id = s.customer_id AND c.status = 'active'
                        JOIN users u ON u.customer_id = c.id AND u.id = :actor AND u.is_active = 1"
                    . self::AVAILABLE . '
                        AND s.id = :service AND b.id = :page AND b.is_published = 1
                        AND r.id = :saved AND published.id = :published AND r.id <> published.id
                        AND ' . sprintf($size, 'r.content_json') . ' <= ' . $limit . '
                        AND ' . sprintf($size, 'published.content_json') . ' <= ' . $limit);
                $read->execute([
                    'owner' => $customerId, 'actor' => $actor, 'service' => $page['service'], 'page' => $id,
                    'saved' => $saved, 'published' => $published,
                ]);
                /** @var array{saved_copy:string,published_copy:string,saved_number:int|string,published_number:int|string}|false $row */
                $row = $read->fetch(PDO::FETCH_ASSOC);
                if ($row === false) {
                    return null;
                }
                $old = BuilderPageVersion::revision($row['published_number']);
                $new = BuilderPageVersion::revision($row['saved_number']);
                if ($old === null || $new === null || $old === $new) {
                    return null;
                }
                return [
                    'page' => $page, 'published_number' => $old, 'saved_number' => $new,
                    'changes' => BuilderWordingChanges::compare($row['published_copy'], $row['saved_copy']),
                ];
            } catch (PDOException | BuilderPageValidationException) {
                return null;
            }
        }
        return null;
    }

    /** @return Results|null */
    public static function read(PDO $pdo, int $customerId, string $query, string $version, ?int $site, ?int $older, ?int $newer, ?int $focus = null): ?array
    {
        if ($customerId < 1 || !PlatformSuperAdmin::isDirectSession() || !isset(self::VERSIONS[$version])) {
            return null;
        }

        $sql = "SELECT s.id AS service_id, s.name AS service, w.name AS site, d.domain_name,
                       b.id, b.title, b.slug, b.is_homepage, r.created_at, b.is_published,
                       r.id AS current_revision_id, published.id AS published_revision_id" . self::PAGES . "
                  LEFT JOIN website_page_revisions published ON published.page_id = b.id AND published.id = b.published_revision_id AND published.id > 0
                  LEFT JOIN domains d ON d.id = (
                      SELECT MIN(primary_domain.id) FROM domains primary_domain
                       WHERE primary_domain.service_id = s.id AND primary_domain.customer_id = s.customer_id
                         AND primary_domain.is_primary = 1
                  )" . self::AVAILABLE;
        $parameters = ['owner' => $customerId];
        if ($site !== null) {
            $sql .= ' AND s.id = :site';
            $parameters['site'] = $site;
        }
        if ($focus !== null) {
            $sql .= ' AND b.id = :page';
            $parameters['page'] = $focus;
        }
        if ($query !== '') {
            $pattern = '%' . strtr($query, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
            $sql .= " AND (b.title LIKE :title ESCAPE '!' OR b.slug LIKE :path ESCAPE '!'
                        OR s.name LIKE :service ESCAPE '!' OR w.name LIKE :website ESCAPE '!'
                        OR d.domain_name LIKE :domain ESCAPE '!')";
            $parameters += array_fill_keys(['title', 'path', 'service', 'website', 'domain'], $pattern);
        }
        // Match BuilderPageVersion before limiting. A withdrawal can retain
        // its previous revision ID. Missing publication evidence stays unclassified.
        $sql .= match ($version) {
            'draft' => ' AND b.is_published = 0',
            'changed' => ' AND b.is_published = 1 AND published.id <> r.id',
            'published' => ' AND b.is_published = 1 AND published.id = r.id',
            default => '',
        };
        if ($older !== null || $newer !== null) {
            $sql .= $older !== null ? ' AND r.id < :cursor' : ' AND r.id > :cursor';
            $parameters['cursor'] = $older ?? $newer;
        }
        $sql .= ($newer !== null ? ' ORDER BY r.id ASC' : ' ORDER BY r.id DESC') . ' LIMIT ' . (self::LIMIT + 1);

        try {
            $statement = $pdo->prepare($sql);
            $statement->execute($parameters);
            /** @var list<array{service_id:int|string,service:string,site:string,domain_name:?string,id:int|string,
             *     title:string,slug:string,is_homepage:int|string,created_at:?string,is_published:int|string,
             *     current_revision_id:int|string,published_revision_id:int|string|null}> $rows */
            $rows = $statement->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException) {
            return null;
        }
        $more = count($rows) > self::LIMIT;
        if ($more) {
            array_pop($rows);
        }
        $pages = [];
        foreach ($newer === null ? $rows : array_reverse($rows) as $row) {
            $service = CustomerSupportGrants::id($row['service_id']);
            $id = CustomerSupportGrants::id($row['id']);
            $revision = BuilderPageVersion::revision($row['current_revision_id']);
            if ($service === null || $id === null || $revision === null) {
                return null;
            }
            $pages[] = [
                'service' => $service,
                'site' => trim($row['site']) !== '' ? trim($row['site']) : $row['service'],
                'domain' => $row['domain_name'] ?? '',
                'id' => $id,
                'title' => trim($row['title']) !== '' ? trim($row['title']) : 'Page #' . $id,
                'path' => $row['slug'],
                'home' => (int) $row['is_homepage'] === 1 && $row['slug'] === '/',
                'saved' => SavedTimestamp::parse($row['created_at']),
                'revision' => $revision,
                'published' => BuilderPageVersion::revision($row['published_revision_id']),
                'version' => BuilderPageVersion::fromPage($row),
            ];
        }

        return [
            'pages' => $pages,
            'newer' => $pages && ($older !== null || ($newer !== null && $more)) ? $pages[0]['revision'] : null,
            'older' => $pages && ($newer !== null || $more) ? $pages[array_key_last($pages)]['revision'] : null,
        ];
    }
}
