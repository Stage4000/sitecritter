<?php

declare(strict_types=1);

namespace App\Services;

use App\Application;
use PDO;
use RuntimeException;

final class BuilderPageAccess
{
    public const BLOCKED = 'This website has a members-only Builder page. Protected publishing is unavailable. No gated page was published.';

    public function __construct(private readonly Application $app)
    {
    }

    /** @return array{offer_id:int,offer_revision:int,visitor_copy:string}|null */
    public static function policy(mixed $schema): ?array
    {
        if (!is_array($schema) || !array_key_exists('page_access', $schema)) {
            return null;
        }
        $access = $schema['page_access'];
        if (!is_array($access) || ($access['mode'] ?? null) !== 'members' || !is_int($access['offer_id'] ?? null)
            || $access['offer_id'] < 1 || !is_int($access['offer_revision'] ?? null) || $access['offer_revision'] < 1
            || !is_string($access['visitor_copy'] ?? null) || trim($access['visitor_copy']) === '') {
            throw new RuntimeException('A Builder page access policy could not be verified.');
        }

        return ['offer_id' => $access['offer_id'], 'offer_revision' => $access['offer_revision'], 'visitor_copy' => $access['visitor_copy']];
    }

    public static function assertPublic(mixed $schema): void
    {
        if (self::policy($schema) !== null) {
            throw new RuntimeException(self::BLOCKED);
        }
    }

    /** @return array<mixed> */
    public static function publicSchema(mixed $raw): array
    {
        return self::publicPage($raw)['schema'];
    }

    /**
     * Keep the original editor indices for owners repairing saved links.
     * Only the filtered schema is given to the page renderer.
     *
     * @return array{schema:array<mixed>,indices:list<int>}
     */
    public static function publicPage(mixed $raw): array
    {
        $schema = is_string($raw) ? json_decode($raw, true) : null;
        if (!is_array($schema)) {
            throw new RuntimeException('A Builder page revision could not be verified.');
        }
        self::assertPublic($schema);

        $blocks = BuilderBlockStack::stored($schema);
        $included = [];
        if ($blocks !== null) {
            $included = array_filter($blocks, static fn (array $block): bool => ($block['draft_only'] ?? null) !== true);
            $schema['sections'] = array_values($included);
        }

        return ['schema' => $schema, 'indices' => array_keys($included)];
    }

    /** A legacy ID by itself can refer only to the first, never-edited version. */
    public static function choice(int $id, int $revision): string
    {
        return $revision === 1 ? (string) $id : $id . ':' . $revision;
    }

    /** @return list<array{id:int,revision:int,name:string}> */
    public function choices(int $website, int $page, string $lock = ''): array
    {
        $query = $this->app->db()->prepare('SELECT o.id, r.revision, r.name, r.page_ids_json FROM paid_access_offers o
            INNER JOIN paid_access_offer_revisions r ON r.website_id = o.website_id AND r.offer_id = o.id AND r.revision = o.current_revision
            WHERE o.website_id = :website ORDER BY o.id' . $lock);
        $query->execute(['website' => $website]);
        $choices = [];
        foreach ($query->fetchAll(PDO::FETCH_ASSOC) as $offer) {
            $resources = json_decode((string) $offer['page_ids_json'], true);
            if (is_array($resources) && in_array($page, $resources, true)) {
                $choices[] = ['id' => (int) $offer['id'], 'revision' => (int) $offer['revision'], 'name' => (string) $offer['name']];
            }
        }

        return $choices;
    }

    /**
     * @param array<mixed> $input
     * @param array{offer_id:int,offer_revision:int,visitor_copy:string}|null $saved
     * @return array{mode:string,offer_id:int,offer_revision:int,visitor_copy:string}|null
     */
    public function save(array $input, ?array $saved, int $website, int $page, bool $hasPublished, string $lock): ?array
    {
        $visibility = $input['access_visibility'] ?? null;
        if ($visibility === null) {
            return $saved === null ? null : ['mode' => 'members'] + $saved;
        }
        if ($visibility === 'everyone') {
            return null;
        }
        if ($visibility !== 'members' || $hasPublished) {
            throw new BuilderPageValidationException(['access_visibility' => 'Only pages that have never been published can use a members-only draft.']);
        }
        $copy = $input['access_visitor_copy'] ?? null;
        if (!is_string($copy) || strlen($copy) > 1_440 || !mb_check_encoding($copy, 'UTF-8') || trim($copy) === ''
            || mb_strlen($copy, 'UTF-8') > 360 || preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/', $copy) === 1) {
            throw new BuilderPageValidationException(['access_visitor_copy' => 'Enter a message visitors can see, using up to 360 characters.']);
        }
        $choice = $input['access_offer'] ?? null;
        if (!is_string($choice) && !is_int($choice)) {
            throw new BuilderPageValidationException(['access_offer' => 'Choose an offer draft that includes this page.']);
        }
        $value = (string) $choice;
        $offerId = explode(':', $value, 2)[0];
        foreach ($this->choices($website, $page, $lock) as $offer) {
            if ($value === self::choice($offer['id'], $offer['revision'])) {
                return ['mode' => 'members', 'offer_id' => $offer['id'], 'offer_revision' => $offer['revision'], 'visitor_copy' => trim($copy)];
            }
            if ($offerId === (string) $offer['id']) {
                throw new BuilderPageValidationException([
                    'access_offer' => 'The offer changed. Keep your edits and check the latest terms before choosing the current version.',
                ]);
            }
        }

        throw new BuilderPageValidationException(['access_offer' => 'Choose an offer draft that includes this page.']);
    }
}
