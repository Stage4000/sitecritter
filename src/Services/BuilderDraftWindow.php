<?php

declare(strict_types=1);

namespace App\Services;

use App\Application;
use DomainException;
use PDO;

/** One bounded pass over the current drafts of an active, directly owned website. */
final class BuilderDraftWindow
{
    private const PAGES = 20;
    private const MATCHES = 24;
    private const MAX_BYTES = 524288;

    public function __construct(private readonly Application $app) {}

    /**
     * A cursor is a position, never permission. Repeat the complete scope check
     * on every window, with a revision pin for a partially searched page.
     * @param callable(string,int,int):iterable<int,array<string,mixed>> $project
     * @param null|callable(mixed,string):list<array<string,string>> $settings
     * @return array{site:string,settings:list<array<string,string>>,pages:list<array{hits:list<array<string,mixed>>, ...<string,mixed>}>,checked:int,skipped:int,next:string}
     */
    public function collect(
        int $actor, int $customer, int $service, string $identity, string $cursor,
        callable $project, ?callable $settings = null
    ): array {
        [$first, $pin, $skip] = self::position($cursor);
        $sql = <<<'SQL'
            SELECT w.id AS website, w.name AS site, wp.id, wp.title, wp.slug,
                   wp.current_revision_id, wp.published_revision_id, wp.is_published,
                   CASE WHEN ? = 1 AND (wp.id IS NULL OR wp.id = (SELECT MIN(first_page.id) FROM website_pages first_page
                                                            WHERE first_page.website_id = w.id))
                        THEN w.theme_json END AS settings,
                   CASE WHEN LENGTH(r.content_json) <= ? THEN r.content_json END AS content_json
              FROM websites w
              JOIN services s ON s.id = w.service_id
              JOIN plans p ON p.id = s.plan_id
              JOIN customers c ON c.id = s.customer_id AND c.status = 'active'
              JOIN users u ON u.customer_id = c.id AND u.id = ? AND u.is_active = 1
              LEFT JOIN website_pages wp ON wp.website_id = w.id AND wp.id >= ?
              LEFT JOIN website_page_revisions r ON r.page_id = wp.id AND r.id = wp.current_revision_id
             WHERE s.id = ? AND s.customer_id = ? AND s.service_type = 'website_hosting'
               AND s.status = 'active' AND s.parent_service_id IS NULL AND s.parent_hold_service_id IS NULL
               AND w.builder_enrolled = 1 AND p.builder_enabled = 1
             ORDER BY wp.id
            SQL;
        $statement = $this->app->db()->pdo()->prepare($sql . ' LIMIT ' . (self::PAGES + 1));
        foreach ([(int) ($settings !== null && $first === 0), self::MAX_BYTES, $actor, $first, $service, $customer] as $index => $number) {
            $statement->bindValue($index + 1, $number, PDO::PARAM_INT);
        }
        $statement->execute();
        $row = $statement->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row) || !hash_equals("$actor:$customer:$service:" . (int) $row['website'], $identity)) {
            throw new DomainException('Website unavailable.');
        }
        $result = ['site' => (string) $row['site'], 'settings' => [], 'pages' => [], 'checked' => 0, 'skipped' => 0, 'next' => ''];
        if ($first && ($first !== (int) $row['id'] || ($pin && $pin !== (int) $row['current_revision_id']))) {
            throw new BuilderPageValidationException(['cursor' => 'A saved page changed. Search again to see the latest results.'], true);
        }

        if ($first === 0 && $settings !== null) {
            $result['settings'] = $settings($row['settings'] ?? null, $result['site']);
        }
        $remaining = self::MATCHES;
        while (is_array($row) && $row['id'] !== null) {
            $id = (int) $row['id'];
            $revision = (int) $row['current_revision_id'];
            if ($result['checked'] + $result['skipped'] === self::PAGES) {
                $result['next'] = "$id:0:0";
                break;
            }
            $hits = [];
            $next = '';
            try {
                if ($revision < 1 || !is_string($row['content_json']) || strlen($row['content_json']) > self::MAX_BYTES) {
                    throw new BuilderPageValidationException(['page' => 'Unavailable revision.']);
                }
                foreach ($project($row['content_json'], $revision, $id === $first ? $skip : 0) as $i => $hit) {
                    if (count($hits) === $remaining) {
                        $next = "$id:$revision:$i";
                        break;
                    }
                    $hits[] = $hit;
                }
                ++$result['checked'];
                if ($hits) {
                    $result['pages'][] = [
                        'id' => $id, 'title' => (string) $row['title'], 'slug' => (string) $row['slug'],
                        'is_published' => $row['is_published'], 'current_revision_id' => $revision,
                        'published_revision_id' => $row['published_revision_id'], 'hits' => $hits,
                    ];
                    $remaining -= count($hits);
                }
                if ($next !== '') {
                    $result['next'] = $next;
                    break;
                }
            } catch (BuilderPageValidationException) {
                ++$result['skipped'];
            }
            $row = $statement->fetch(PDO::FETCH_ASSOC);
        }
        return $result;
    }

    /** @return array{int,int,int} */
    private static function position(string $cursor): array
    {
        if ($cursor === '') return [0, 0, 0];
        if (preg_match('/\A([1-9]\d{0,18}):(0|[1-9]\d{0,18}):(0|[1-9]\d{0,5})\z/', $cursor, $parts)
            && (string) (int) $parts[1] === $parts[1] && (string) (int) $parts[2] === $parts[2]
            && ($parts[2] !== '0' || $parts[3] === '0')) {
            return [(int) $parts[1], (int) $parts[2], (int) $parts[3]];
        }
        throw new BuilderPageValidationException(['cursor' => 'Search again to start at the first page.']);
    }
}
