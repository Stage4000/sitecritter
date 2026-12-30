<?php

declare(strict_types=1);

namespace App\Services;

use DomainException;

/** A selection exists only in the open form. Media paths are resolved again on every request. */
final class BuilderPhotoPage
{
    public const LAYOUTS = [
        'grid' => ['Photo grid', 'Even crops'],
        'lead' => ['Spotlight', 'First photo wide'],
        'story' => ['Storyboard', 'Tall lead & details'],
        'full' => ['Full frame', 'No cropping'],
    ];

    public static function activeService(mixed $service): bool
    {
        return is_array($service) && ($service['status'] ?? null) === 'active'
            && array_key_exists('parent_hold_service_id', $service) && $service['parent_hold_service_id'] === null;
    }

    /** @param array<mixed> $user */
    public static function directCustomer(array $user): bool
    {
        $roles = (array) ($user['roles'] ?? []);
        return in_array('customer', $roles, true)
            && !array_intersect($roles, ['admin', 'support', 'support_agent'])
            && !isset($user['support_mode'])
            && !array_key_exists(CustomerSupportGrants::SESSION_KEY, $_SESSION ?? []);
    }

    /**
     * A native form adds checked cards in result order. Enhanced selection moves
     * them straight into the ordered list. Neither path accepts a URL or filename.
     * @return list<int>
     */
    public static function order(mixed $kept, mixed $added, string $action): array
    {
        $ids = [];
        foreach ([$kept ?? [], $added ?? []] as $group) {
            if (!is_array($group) || !array_is_list($group) || count($group) > 24) {
                throw new DomainException('Choose photos from this website.');
            }
            foreach (array_keys($group) as $key) {
                $id = CustomerSupportGrants::id($group[$key]);
                if ($id === null || in_array($id, $ids, true)) {
                    throw new DomainException('Choose each photo once.');
                }
                $ids[] = $id;
            }
        }
        if (in_array($action, ['start', 'update', 'open', 'search', 'clear'], true)
            || preg_match('/\A(?:older|newer):[1-9][0-9]*\z/', $action)) {
            return $ids;
        }
        if (!preg_match('/\A(earlier|later|remove):([1-9][0-9]*)\z/', $action, $parts)) {
            throw new DomainException('Choose a photo action.');
        }
        $index = array_search(CustomerSupportGrants::id($parts[2]), $ids, true);
        if ($index === false) {
            throw new DomainException('Choose a selected photo.');
        }
        if ($parts[1] === 'remove') {
            array_splice($ids, $index, 1);
        } else {
            $other = $index + ($parts[1] === 'earlier' ? -1 : 1);
            if (isset($ids[$other])) {
                [$ids[$index], $ids[$other]] = [$ids[$other], $ids[$index]];
            }
        }
        return array_values($ids);
    }

    /**
     * Recheck ownership, storage and per-page copy on every selection change.
     * A missing or repeated file always requires another explicit handoff.
     *
     * @param list<int> $ids
     * @param array<mixed> $captions
     * @param array<mixed> $alternatives
     * @return array{list<array{id:int,original_name:string,public_path:string,alt_text:string,available:bool,caption:string,alternative:string}>,string}
     */
    public static function resolve(
        WebsiteMedia $media, int $customer, int $service, int $user, array $ids, array $captions, array $alternatives
    ): array {
        $notice = '';
        if (count($ids) > BuilderBlockStack::MAX_ITEMS) {
            $notice = 'The first ' . BuilderBlockStack::MAX_ITEMS . ' photos are selected. Remove one before adding more.';
            $ids = array_slice($ids, 0, BuilderBlockStack::MAX_ITEMS);
        }
        $photos = [];
        $paths = [];
        foreach ($ids as $id) {
            $photo = $media->reference($customer, $service, $user, $id);
            if (!$photo['available'] || isset($paths[$photo['public_path']])) {
                $notice = 'An unavailable or repeated photo was removed. Check the order before continuing.';
                continue;
            }
            $paths[$photo['public_path']] = true;
            $caption = self::line($captions[$id] ?? '');
            $alternative = self::line($alternatives[$id] ?? '');
            if (self::tooLong($caption) || self::tooLong($alternative)) {
                $notice = 'Shorten the marked photo text before continuing. Some characters take more space.';
            }
            $photos[] = $photo + ['caption' => $caption, 'alternative' => $alternative];
        }
        return [$photos, $notice];
    }

    private static function line(mixed $raw): string
    {
        if (!is_string($raw) || strlen($raw) > 1600 || !mb_check_encoding($raw, 'UTF-8')
            || preg_match('/[\x00-\x1f\x7f]/', $raw)) {
            throw new DomainException('Choose valid photo text.');
        }
        return trim($raw);
    }

    public static function tooLong(string $text): bool
    {
        return strlen($text) > 400;
    }

    /**
     * Resolve a button only from the editor's current site-local menu. Its
     * destinations already exclude member pages and checked-release omissions.
     *
     * @param array<string,string> $choices
     * @return array{?array{label:string,url:string},string}
     */
    public static function nextStep(array $choices, string $path, string $label): array
    {
        if ($path === '' && trim($label) === '') {
            return [null, ''];
        }
        if ($path === '' || !isset($choices[$path]) || !str_starts_with($path, '/') || str_starts_with($path, '//')) {
            return [null, 'Choose a current page for the button, or clear the button text to continue without it.'];
        }
        $text = trim($label) === '' ? trim($choices[$path]) : trim($label);
        if ($text === '' || strlen($text) > 120 || preg_match('/[\x00-\x1f\x7f]/', $text)) {
            return [null, 'Enter short, single-line button text for this link.'];
        }
        return [['label' => $text, 'url' => $path], ''];
    }

    /**
     * Use the regular new-page metadata and typed gallery schema. A missing
     * per-placement description inherits the library default in the renderer.
     * @param array<string, mixed> $context
     * @param list<array{id:int,public_path:string,caption:string,alternative:string,...<string,mixed>}> $photos
     * @param array{label:string,url:string}|null $button
     * @return array<string, mixed>
     */
    public static function prepare(
        array $context, array $photos, string $title, string $intro, string $layout, string $origin,
        ?array $button = null
    ): array {
        $website = is_array($context['website'] ?? null) ? $context['website'] : [];
        $page = is_array($context['page'] ?? null) ? $context['page'] : [];
        $pages = is_array($website['pages'] ?? null) ? $website['pages'] : [];
        if (!$photos || count($photos) > BuilderBlockStack::MAX_ITEMS || !isset(self::LAYOUTS[$layout])
            || trim($title) === '' || $page === [] || !empty($page['id'])) {
            throw new DomainException('Choose photos and a title for a new page.');
        }
        $slug = trim(preg_replace('/[^a-z0-9]+/', '-', strtolower($title)) ?? '', '-');
        $slugs = [];
        foreach (array_keys($pages) as $key) {
            if (is_array($pages[$key]) && is_string($pages[$key]['slug'] ?? null)) {
                $slugs[] = $pages[$key]['slug'];
            }
        }
        $metadata = (new BuilderTemplateDraftPolicy())->draftPageMetadata(
            ['title' => $title, 'slug' => '/' . ($slug !== '' ? $slug : 'gallery')], $slugs, $pages !== []
        );
        $paths = array_column($photos, 'public_path');
        if (count(array_unique($paths)) !== count($photos)) {
            throw new DomainException('Choose different photos for this page.');
        }
        $blocks = [
            [
                'type' => 'hero', 'heading' => $title, 'body' => $intro,
                'style' => ['spacing' => 'compact'],
            ],
            [
                'type' => 'gallery', 'items' => $paths,
                'photo_settings' => array_map(static function (array $photo): ?array {
                    $settings = [];
                    if ($photo['caption'] !== '') { $settings['caption'] = $photo['caption']; }
                    if ($photo['alternative'] !== '') { $settings['alt'] = $photo['alternative']; }
                    return $settings ?: null;
                }, $photos),
                'style' => [
                    'layout' => match ($layout) {
                        'lead' => 'split',
                        'story' => 'archive-storyboard',
                        default => 'stacked',
                    },
                    'spacing' => 'compact', 'expand_photos' => true, 'fit_photos' => $layout === 'full',
                ],
            ],
        ];
        if ($button !== null) {
            $blocks[] = [
                'type' => 'cta', 'button' => $button,
                'style' => ['spacing' => 'compact', 'tone' => 'tint'],
            ];
        }
        $context['block_stack'] = BuilderBlockStack::parse(
            json_encode($blocks, JSON_THROW_ON_ERROR), (array) ($website['assets'] ?? []), $origin
        );
        $context['page'] = array_replace($page, $metadata);
        $context['photo_page_count'] = count($photos);
        return $context;
    }
}
