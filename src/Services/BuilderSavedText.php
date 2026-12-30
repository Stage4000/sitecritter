<?php

declare(strict_types=1);

namespace App\Services;

use App\Application;
use DomainException;
use PDO;

/** Read one window of the current saved drafts, never the revision archive. */
final class BuilderSavedText
{
    private const PAGES = 20;
    private const MATCHES = 24;
    private const MAX_BYTES = 524288;
    private const SETTINGS = [
        'website_name' => 'Website name', 'business_name' => 'Business name',
        'business_phone' => 'Phone', 'business_email' => 'Business email',
        'business_address' => 'Address', 'footer_text' => 'Footer text',
        'default_seo_title' => 'Default search title', 'default_seo_description' => 'Default search description',
    ];

    public function __construct(private readonly Application $app) {}

    /**
     * A cursor is a position, never permission. Repeat the complete scope check
     * on every window, with a revision pin for a partially searched page.
     * @return array{site:string,settings:list<array<string,string>>,pages:list<array<string,mixed>>,checked:int,skipped:int,next:string}
     */
    public function search(
        int $actor, int $customer, int $service, string $identity, string $phrase,
        bool $sensitive = false, bool $whole = false, string $cursor = ''
    ): array {
        if (trim($phrase) === '' || strlen($phrase) > 480 || !mb_check_encoding($phrase, 'UTF-8')
            || mb_strlen($phrase, 'UTF-8') > 120 || preg_match('/[\x00-\x1f\x7f]/', $phrase)) {
            throw new BuilderPageValidationException(['phrase' => 'Enter a word or phrase of up to 120 characters on one line.']);
        }
        [$first, $pin, $skip] = self::position($cursor);
        $sql = <<<'SQL'
            SELECT w.id AS website, w.name AS site, wp.id, wp.title, wp.slug,
                   wp.current_revision_id, wp.published_revision_id, wp.is_published,
                   CASE WHEN wp.id IS NULL OR wp.id = (SELECT MIN(first_page.id) FROM website_pages first_page
                                                            WHERE first_page.website_id = w.id)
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
        foreach ([self::MAX_BYTES, $actor, $first, $service, $customer] as $index => $number) {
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

        // Match the page editor's literal, Unicode-aware whole-word mode.
        $word = '[\p{L}\p{M}\p{N}\p{Pc}]';
        $literal = preg_quote($phrase, '/');
        $pattern = '/' . ($whole ? "(?<!$word)$literal(?!$word)" : $literal) . ($sensitive ? '/u' : '/iu');
        if ($first === 0) {
            $settings = (new BuilderSiteSettings())->hydrateStored($row['settings'] ?? null);
            $settings['website_name'] = $result['site'];
            foreach (self::SETTINGS as $key => $label) {
                if (!is_string($settings[$key] ?? null)) continue;
                $line = $settings[$key];
                if (preg_match($pattern, $line, $match, PREG_OFFSET_CAPTURE) !== 1) continue;
                [$wordFound, $byte] = $match[0];
                $result['settings'][] = [
                    'label' => $label, 'target' => $key === 'footer_text' ? '#website-footer-text' : '#settings-' . $key,
                ] + self::excerpt(substr($line, 0, $byte), $wordFound, substr($line, $byte + strlen($wordFound)));
            }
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
                foreach (BuilderBlockText::fields($row['content_json']) as $i => $field) {
                    if ($id === $first && $i < $skip) continue;
                    $text = $field['text'];
                    if (preg_match($pattern, $text, $match, PREG_OFFSET_CAPTURE) !== 1) continue;
                    if (count($hits) === $remaining) {
                        $next = "$id:$revision:$i";
                        break;
                    }
                    [$wordFound, $byte] = $match[0];
                    $before = substr($text, 0, $byte);
                    $after = substr($text, $byte + strlen($wordFound));
                    // DOM selection ranges count UTF-16 code units, not UTF-8 bytes.
                    $start = self::units($before);
                    $end = $start + self::units($wordFound);
                    $hits[] = [
                        'block' => $field['block'], 'kind' => $field['kind'], 'label' => $field['label'],
                        'target' => '#design-' . $field['block'] . "-find-$revision-" . $field['path'] . "-$start-$end",
                    ] + self::excerpt($before, $wordFound, $after);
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

    /** @return array{before:string,match:string,after:string} */
    private static function excerpt(string $before, string $wordFound, string $after): array
    {
        return [
            'before' => (mb_strlen($before, 'UTF-8') > 50 ? '…' : '') . mb_substr($before, -50, null, 'UTF-8'),
            'match' => $wordFound,
            'after' => mb_substr($after, 0, 75, 'UTF-8') . (mb_strlen($after, 'UTF-8') > 75 ? '…' : ''),
        ];
    }

    private static function units(string $text): int
    {
        // Non-BMP characters each need one additional UTF-16 code unit.
        $pairs = preg_match_all('/[\x{10000}-\x{10FFFF}]/u', $text);
        if ($pairs === false) throw new BuilderPageValidationException(['text' => 'Unreadable text.']);
        return mb_strlen($text, 'UTF-8') + $pairs;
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
