<?php

declare(strict_types=1);

namespace App\Services;

use App\Application;
use DomainException;
use PDO;

/** Read-only, page-scoped history. Only the chosen revision contributes blocks. */
final class BuilderPageHistory
{
    private const BATCH = 20;

    public function __construct(private readonly Application $app) {}

    /**
     * @return array<string,mixed>|null Null means the editor has a stale revision.
     */
    public function read(
        int $actor, int $customer, int $service, int $page, string $identity, int $expected,
        ?int $source, ?int $before
    ): ?array {
        $db = $this->app->db()->pdo();
        // Bind both reads to the same page in the same snapshot. Never return
        // the previous owner's blocks to a tab whose website changed.
        $query = $db->prepare(<<<'SQL'
            SELECT w.id, wp.current_revision_id, wp.published_revision_id, wp.is_published,
                   active.content_json AS current_json, chosen.content_json AS source_json
              FROM website_pages wp
              JOIN websites w ON w.id = wp.website_id
              JOIN services s ON s.id = w.service_id
              JOIN plans p ON p.id = s.plan_id
              JOIN website_page_revisions active ON active.page_id = wp.id AND active.id = wp.current_revision_id
              LEFT JOIN website_page_revisions chosen ON chosen.page_id = wp.id AND chosen.id = ?
                   AND chosen.id <= active.id
             WHERE wp.id = ? AND s.id = ? AND s.customer_id = ?
               AND s.service_type = 'website_hosting' AND s.status = 'active' AND s.parent_hold_service_id IS NULL
               AND p.builder_enabled = 1 AND w.builder_enrolled = 1
            SQL);
        $query->execute([$source, $page, $service, $customer]);
        $row = $query->fetch(PDO::FETCH_ASSOC);
        /** @var mixed $website */
        $website = is_array($row) ? ($row['id'] ?? null) : null;
        if (!is_array($row) || (!is_string($website) && !is_int($website))
            || !hash_equals($actor . ':' . $customer . ':' . $service . ':' . $website, $identity)) {
            throw new DomainException('Page unavailable.');
        }
        if ((int) $row['current_revision_id'] !== $expected) {
            return null;
        }
        $current = self::schema($row['current_json']);
        $scope = ['identity' => $identity, 'page' => (string) $page, 'revision' => (string) $expected];
        if ($source === null) {
            $list = $db->prepare('SELECT id, revision_number, created_at FROM website_page_revisions
                WHERE page_id = ? AND id <= ?' . ($before === null ? '' : ' AND id < ?') .
                ' ORDER BY id DESC LIMIT ' . (self::BATCH + 1));
            $list->execute($before === null ? [$page, $expected] : [$page, $expected, $before]);
            $items = [];
            while (is_array($entry = $list->fetch(PDO::FETCH_ASSOC))) {
                if (count($items) === self::BATCH) {
                    return $scope + ['versions' => $items, 'more' => true];
                }
                $items[] = [
                    'id' => (string) $entry['id'],
                    'number' => (int) $entry['revision_number'],
                    'date' => (string) $entry['created_at'],
                    'published' => (bool) $row['is_published'] && (int) $row['published_revision_id'] === (int) $entry['id'],
                ];
            }
            return $scope + ['versions' => $items, 'more' => false];
        }

        $selected = self::schema($row['source_json']);
        $website = (int) $row['id'];
        $assets = $db->prepare('SELECT public_path FROM website_assets WHERE website_id = ?');
        $assets->execute([$website]);
        // Run the same allowlist as a new edit. Revision metadata, access
        // settings and arbitrary theme data must never enter the browser.
        $blocks = BuilderBlockStack::parse(
            json_encode($selected['sections'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
            $assets->fetchAll(PDO::FETCH_ASSOC),
            (string) $this->app->config('url'),
            (new BuilderPrivateProjectMedia($this->app))->verifiedPaths($website, $service, BuilderBlockStack::stored($current) ?? [])
        );
        return $scope + ['source' => (string) $source, 'blocks' => $blocks];
    }

    /** @return array{version:int,theme:array<mixed>,sections:list<array<mixed>>, ...} */
    public static function schema(mixed $json): array
    {
        return self::verifiedRestorableDraft(is_string($json) ? json_decode($json, true) : null);
    }

    /** @return array{version:int,theme:array<mixed>,sections:list<array<mixed>>, ...} */
    private static function verifiedRestorableDraft(mixed $schema): array
    {
        if (!is_array($schema) || !is_int($schema['version'] ?? null) || !in_array($schema['version'], [1, BuilderBlockStack::VERSION], true)
            || !isset($schema['theme'], $schema['sections']) || !is_array($schema['theme'])
            || !is_array($schema['sections']) || !array_is_list($schema['sections']) || array_key_exists('page_access', $schema)) {
            throw new BuilderPageValidationException(['revision' => 'Only another verified, unrestricted saved design on this page can be restored.']);
        }
        $schema['sections'] = array_map(
            /** @return array<mixed> */
            static function (mixed $section): array {
                if (!is_array($section) || !is_string($section['type'] ?? null)) {
                    throw new BuilderPageValidationException(['revision' => 'That saved design is not compatible with this editor.']);
                }
                return $section;
            },
            $schema['sections']
        );
        return $schema;
    }
}
