<?php

declare(strict_types=1);

namespace App\Services;

use App\View\BuilderPageVersion;
use PDO;
use PDOException;

/**
 * Compare the saved and published page records, not public reachability or email
 * delivery. Both classic publication and checked release selection pin these IDs.
 * No block copy, message content or visitor data leaves this projection.
 *
 * @psalm-api The Forms directory PHP partial reads the pagination, coverage and totals fields.
 *
 * @phpstan-type Source array{id:int,title:string,path:string,version:BuilderPageVersion,position:?int,edit:string,draft:bool|null,published:bool|null}
 */
final class FormInboxSources
{
    private const PAGE_SIZE = 12;

    /**
     * @param list<Source> $pages
     * @param array<int,array{inbox:int,archive:int}>|null $totals
     */
    private function __construct(
        public readonly array $pages,
        public readonly ?int $next,
        public readonly bool $incomplete,
        public readonly ?array $totals,
    ) {}

    /**
     * A receipt looks up a single page by ID. The directory walks bounded groups
     * of site pages, including pages where a form has since been removed.
     */
    public static function read(
        PDO $pdo, int $customer, int $service, int $website,
        int $first = 1, bool $single = false, bool $withTotals = false,
    ): ?self {
        if ($first < 1 || $customer < 1 || $service < 1 || $website < 1 || !PlatformSuperAdmin::isDirectSession()) {
            return null;
        }
        $condition = $single ? 'p.id = :first' : 'p.id >= :first';
        $limit = self::PAGE_SIZE + 1;
        $bytes = BuilderPageSubmission::MAX_BYTES;
        try {
            $query = $pdo->prepare(
                "SELECT p.id, p.title, p.slug, p.is_published,
                        d.id AS current_revision_id, r.id AS published_revision_id,
                        CASE WHEN LENGTH(d.content_json) <= $bytes THEN d.content_json END AS draft,
                        CASE WHEN r.id <> d.id AND LENGTH(r.content_json) <= $bytes THEN r.content_json END AS published
                 FROM services s
                 JOIN plans pl ON pl.id = s.plan_id AND pl.builder_enabled = 1
                 JOIN websites w ON w.service_id = s.id AND w.builder_enrolled = 1
                 LEFT JOIN website_pages p ON p.website_id = w.id AND $condition
                 LEFT JOIN website_page_revisions d ON d.id = p.current_revision_id AND d.page_id = p.id
                 LEFT JOIN website_page_revisions r ON r.id = p.published_revision_id AND r.page_id = p.id
                     AND p.is_published = 1 AND w.publish_status = 'published'
                 WHERE s.id = :service AND s.customer_id = :customer AND w.id = :website
                     AND s.status = 'active' AND s.parent_hold_service_id IS NULL AND s.service_type = 'website_hosting'
                 ORDER BY p.id LIMIT $limit"
            );
            $query->execute(compact('first', 'customer', 'service', 'website'));
            /** @var list<array<string,mixed>> $rows */
            $rows = $query->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException) {
            // The optional Builder shortcut must never prevent reading an inbox.
            return null;
        }
        if (!$rows) {
            return null;
        }
        $next = count($rows) > self::PAGE_SIZE ? (int) array_pop($rows)['id'] : null;
        $pages = [];
        $incomplete = false;
        foreach ($rows as $row) {
            if ($row['id'] === null) {
                continue;
            }
            $id = BuilderPageVersion::revision($row['id']);
            $revision = BuilderPageVersion::revision($row['current_revision_id']);
            $version = BuilderPageVersion::fromPage($row);
            if ($id === null || $revision === null || $version === BuilderPageVersion::Unknown) {
                $incomplete = true;
                continue;
            }
            try {
                [$draft, $position] = self::form($row['draft']);
                $published = match ($version) {
                    BuilderPageVersion::Published => $draft,
                    BuilderPageVersion::Changed => self::form($row['published'])[0],
                    default => null,
                };
            } catch (BuilderPageValidationException) {
                // Never guess a target on restricted, malformed or misbound pages.
                $incomplete = true;
                continue;
            }
            if ($draft === null && $published === null) {
                continue;
            }
            $edit = "/services/$service/builder/pages/$id";
            if ($position !== null) {
                $edit .= "#design-$position-review-$revision";
            }
            $pages[] = [
                'id' => $id, 'title' => (string) $row['title'], 'path' => (string) $row['slug'],
                'version' => $version, 'position' => $position, 'edit' => $edit,
                'draft' => $draft, 'published' => $published,
            ];
        }

        $totals = $withTotals && !$single && $pages
            ? self::totals($pdo, $customer, $service, $website, array_column($pages, 'id')) : null;
        return new self($pages, $next, $incomplete, $totals);
    }

    /**
     * Use the same valid receipt boundary as the inbox, including older rows
     * without snapshots. No excerpts, sender data or alert recipients.
     *
     * @param non-empty-list<int> $ids
     * @return array<int,array{inbox:int,archive:int}>|null
     */
    private static function totals(PDO $pdo, int $customer, int $service, int $website, array $ids): ?array
    {
        $marks = implode(',', array_fill(0, count($ids), '?'));
        $source = 'COALESCE(m.source_page_id, m.page_id)';
        try {
            $counts = $pdo->prepare(
                "SELECT $source AS source_id, COUNT(*) AS total, COUNT(m.inbox_archived_at) AS archived
                 FROM website_form_submissions m
                 JOIN websites w ON w.id = m.website_id
                 JOIN services s ON s.id = w.service_id
                 LEFT JOIN website_pages p ON p.id = m.page_id AND p.website_id = w.id
                 WHERE w.id = ? AND s.id = ? AND s.customer_id = ? AND $source IN ($marks)
                   AND " . FormService::RECEIPT_SCOPE . " GROUP BY $source"
            );
            foreach ([$website, $service, $customer, ...$ids] as $index => $id) {
                $counts->bindValue($index + 1, $id, PDO::PARAM_INT);
            }
            $counts->execute();
            $totals = array_fill_keys($ids, ['inbox' => 0, 'archive' => 0]);
            foreach ($counts->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $archived = (int) $row['archived'];
                $totals[(int) $row['source_id']] = ['inbox' => (int) $row['total'] - $archived, 'archive' => $archived];
            }
        } catch (PDOException) {
            return null;
        }
        return $totals;
    }

    /** @return array{?bool,?int} Enabled, paused or absent and the one-based editor position. */
    private static function form(mixed $json): array
    {
        $schema = BuilderPageHistory::schema($json);
        $sections = $schema['sections'];
        $position = null;
        $enabled = null;
        foreach ($sections as $index => $section) {
            if ($section['type'] !== 'form') {
                continue;
            }
            if ($position !== null || !is_bool($section['enabled'] ?? null) || !empty($section['draft_only'])
                || count($sections) > BuilderBlockStack::MAX_BLOCKS) {
                throw new BuilderPageValidationException(['revision' => 'Check the saved contact form in Builder.']);
            }
            $enabled = $section['enabled'];
            $position = $index + 1;
        }
        if ($schema['version'] === 1 && $position !== null) {
            // Classic pages always have a form field group, even when unused.
            if (!$enabled) {
                return [null, null];
            }
            $order = (new BuilderSectionLayoutPolicy())->orderFromSchema($sections);
            $position = (int) array_search('form', $order, true) + 1;
        }
        return [$enabled, $position];
    }
}
