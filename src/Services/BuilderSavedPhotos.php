<?php

declare(strict_types=1);

namespace App\Services;

use App\Application;
use DomainException;

/**
 * Locate a photo in the saved block stack, never the library or live site.
 * A use may intentionally suppress the library text. We don't infer the
 * effective description or copy image metadata. Grouping resolves an optional
 * thumbnail only for bundled artwork or the site's own authenticated Media route.
 */
final class BuilderSavedPhotos
{
    public const FILTERS = [
        'all' => 'All photos', 'blank' => 'Blank here',
        'default' => 'Uses default', 'custom' => 'Custom text',
    ];

    public function __construct(private readonly Application $app) {}

    /** @return array{site:string,settings:list<array<string,string>>,pages:list<array<string,mixed>>,groups:list<array<string,mixed>>,checked:int,skipped:int,next:string} */
    public function review(
        int $actor, int $customer, int $service, string $identity, string $filter, string $cursor = '', bool $byPhoto = false
    ): array {
        if (!isset(self::FILTERS[$filter]) || ($cursor !== '' && (!str_starts_with($cursor, "$filter:") || $cursor === "$filter:"))) {
            throw new BuilderPageValidationException(['filter' => 'Start the photo review again with one of the available filters.']);
        }
        $sources = $byPhoto ? new BuilderPhotoGroups($this->app, $service) : null;
        $result = (new BuilderDraftWindow($this->app))->collect(
            $actor, $customer, $service, $identity, substr($cursor, strlen($filter) + 1),
            static fn (string $json, int $revision, int $skip): array => self::uses($json, $revision, $skip, $filter, $sources)
        );
        if ($result['next'] !== '') $result['next'] = "$filter:" . $result['next'];
        $result['groups'] = $sources?->arrange($result['pages'], $actor, $customer, $identity) ?? [];
        return $result;
    }

    /**
     * Match imagePlacements in the editor. An item's label counts every slot,
     * but its address counts only photos the editor can open in that block,
     * including uses hidden by the current report filter. Validate the entire
     * page before returning any targets, even when the window ends mid-page.
     * @return array<int,array<string,mixed>>
     */
    private static function uses(string $json, int $revision, int $skip, string $filter, ?BuilderPhotoGroups $sources): array
    {
        $schema = BuilderPageHistory::schema($json);
        $blocks = BuilderBlockStack::stored($schema);
        if ($blocks === null || count($blocks) > BuilderBlockStack::MAX_BLOCKS) self::unreadable();
        $hits = [];
        $position = 0;
        foreach ($blocks as $offset => $section) {
            $type = $section['type'] ?? null;
            if (!is_string($type) || !in_array($type, BuilderBlockStack::TYPES, true)) self::unreadable();
            if (($section['draft_only'] ?? false) !== false) continue;
            $block = $offset + 1;
            $number = 0;
            foreach (self::photos($type, $section) as [$label, $description, $path]) {
                ++$number;
                $index = $position++;
                if ($index < $skip || ($filter !== 'all' && $description !== $filter)) continue;
                $hits[$index] = [
                    'block' => $block, 'label' => $label, 'source' => $sources?->number($path), 'description' => $description,
                    'heading' => mb_substr(self::text($section['heading'] ?? ''), 0, 100, 'UTF-8'),
                    'target' => "#design-$block-review-$revision-photo-$number",
                ];
            }
        }
        return $hits;
    }

    /** @param array<string,mixed> $section
     *  @return \Generator<int,array{string,string,string}> */
    private static function photos(string $type, array $section): \Generator
    {
        if ($type === 'hero' || $type === 'content') {
            $path = self::text($section['image_url'] ?? '');
            if ($path !== '') {
                yield [$type === 'hero' ? 'Hero' : 'Text & image', self::description($section, 'image_alt'), $path];
            }
            return;
        }
        if (!in_array($type, ['gallery', 'cards', 'testimonials'], true)) return;
        $cards = $type === 'cards';
        $gallery = $type === 'gallery';
        $items = $section[$type === 'testimonials' ? 'quotes' : 'items'] ?? [];
        if (!is_array($items) || !array_is_list($items)
            || count($items) > ($gallery ? BuilderBlockStack::MAX_ITEMS : 6)) self::unreadable();
        $settings = [];
        if ($gallery && array_key_exists('photo_settings', $section)) {
            try {
                $settings = BuilderImageSettings::gallery($section['photo_settings'], count($items));
            } catch (DomainException) {
                self::unreadable();
            }
        }
        foreach ($items as $i => $item) {
            if ($gallery) {
                $path = self::text($item);
                if ($path !== '') yield ['Gallery · Photo ' . ($i + 1), self::description($settings[$i] ?? [], 'alt'), $path];
                continue;
            }
            if (!is_array($item)) self::unreadable();
            $path = self::text($item['image_url'] ?? '');
            if (self::text($item[$cards ? 'heading' : 'name'] ?? '') === ''
                || self::text($item[$cards ? 'body' : 'quote'] ?? '') === ''
                || $path === '') continue;
            yield [($cards ? 'Card ' : 'Testimonial ') . ($i + 1), self::description($item, 'image_alt'), $path];
        }
    }

    /** @param array<mixed> $values */
    private static function description(array $values, string $field): string
    {
        if (!array_key_exists($field, $values)) return 'default';
        return self::text($values[$field]) === '' ? 'blank' : 'custom';
    }

    private static function text(mixed $value): string
    {
        if (!is_string($value)) self::unreadable();
        // Match String.trim() on the canvas, including non-breaking spaces.
        return preg_match('/[^\p{Z}\x{feff}\x09-\x0d]/u', $value) === 1 ? trim($value) : '';
    }

    private static function unreadable(): never
    {
        throw new BuilderPageValidationException(['photos' => 'Check photos in the page editor.']);
    }
}
