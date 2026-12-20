<?php

declare(strict_types=1);

namespace App\Services;

use InvalidArgumentException;

/**
 * Site-wide presentation only. URLs and page visibility always come from
 * the revision being rendered. Section links use a page ID and a block's stable anchor.
 *
 * @phpstan-type MenuLink array{id:string,title:string,path:string}
 * @phpstan-type MenuItem array{id:string,label:string,parent?:string}
 */
final class BuilderSiteHeader
{
    public const MAX_BYTES = 65536;
    public const MAX_SECTIONS = BuilderBlockStack::MAX_BLOCKS;

    /** @param list<MenuItem> $items */
    private function __construct(
        public readonly string $layout,
        public readonly string $tone,
        public readonly string $color,
        public readonly string $brand,
        public readonly string $mark,
        public readonly string $logo,
        public readonly array $items,
        public readonly string $action,
        public readonly string $notice,
        public readonly string $noticePage,
    ) {}

    public static function original(): self
    {
        return new self('original', 'paper', '#144c43', '', 'initials', '', [], '', '', '');
    }

    public static function fromRequest(mixed $value): self
    {
        if (!is_string($value) || strlen($value) > self::MAX_BYTES) {
            throw new InvalidArgumentException('Check the site header and try again.');
        }
        $input = json_decode($value, false, 8);
        if (!$input instanceof \stdClass || !is_array($input->items ?? null)) {
            throw new InvalidArgumentException('Check the menu links and try again.');
        }
        $fields = get_object_vars($input);
        $fields['items'] = array_map(static fn (mixed $item) => $item instanceof \stdClass ? get_object_vars($item) : null, $input->items);
        $header = self::stored($fields);
        if ($header === null) {
            throw new InvalidArgumentException('Check the header design, menu labels and logo.');
        }
        return $header;
    }

    public static function stored(mixed $input): ?self
    {
        if (!is_array($input) || count($input) !== 10 || !is_array($input['items'] ?? null)
            || !array_is_list($input['items']) || count($input['items']) > 100 + self::MAX_SECTIONS) {
            return null;
        }
        foreach (['layout', 'tone', 'color', 'brand', 'mark', 'logo', 'action', 'notice', 'noticePage'] as $field) {
            if (!is_string($input[$field] ?? null)) {
                return null;
            }
        }
        $logo = $input['logo'];
        if (!in_array($input['layout'], ['original', 'studio', 'journal', 'island'], true)
            || !in_array($input['tone'], ['paper', 'ink', 'color'], true)
            || !in_array($input['mark'], ['text', 'initials', 'logo', 'logo-only'], true)
            || !preg_match('/\A#[0-9a-fA-F]{6}\z/D', $input['color'])
            || !self::label($input['brand'], 80) || !self::label($input['notice'], 120)
            || (str_starts_with($input['mark'], 'logo') !== ($logo !== ''))
            || ($logo !== '' && !preg_match('~\A/uploads/service-[1-9][0-9]*/[A-Za-z0-9_-]{1,160}\.(?:png|jpe?g|gif|webp)\z~D', $logo))) {
            return null;
        }

        $items = [];
        $seen = [];
        $root = '';
        $sections = 0;
        foreach ($input['items'] as $raw) {
            if (!is_array($raw)) {
                return null;
            }
            $item = self::menuItem($raw, $root, $input['action']);
            if ($item === null || isset($seen[$item['id']])) {
                return null;
            }
            if (str_contains($item['id'], '#')) ++$sections;
            $seen[$item['id']] = true;
            $root = $item['parent'] ?? $item['id'];
            $items[] = $item;
        }
        if ($sections > self::MAX_SECTIONS || count($items) - $sections > 100
            || str_contains($input['noticePage'], '#')
            || ($input['action'] !== '' && !isset($seen[$input['action']]))
            || ($input['noticePage'] !== '' && (trim($input['notice']) === '' || !isset($seen[$input['noticePage']])))) {
            return null;
        }
        return new self($input['layout'], $input['tone'], strtolower($input['color']), trim($input['brand']),
            $input['mark'], $logo, $items, $input['action'], trim($input['notice']), $input['noticePage']);
    }

    /**
     * @param array<mixed> $item
     * @return MenuItem|null
     */
    private static function menuItem(array $item, string $root, string $action): ?array
    {
        if (count($item) !== (array_key_exists('parent', $item) ? 3 : 2)
            || !is_string($item['id'] ?? null) || !BuilderMenuSections::validId($item['id'])
            || !is_string($item['label'] ?? null) || !self::label($item['label'], 48)) {
            return null;
        }
        $label = trim($item['label']);
        if (!array_key_exists('parent', $item)) {
            return ['id' => $item['id'], 'label' => $label];
        }
        // Children follow their top-level page. This rules out cycles,
        // detached subtrees and links to an unlisted parent.
        if ($root === '' || $item['parent'] !== $root || $root === $action || $item['id'] === $action) {
            return null;
        }
        return ['id' => $item['id'], 'label' => $label, 'parent' => $root];
    }

    private static function label(string $text, int $max): bool
    {
        return mb_check_encoding($text, 'UTF-8') && mb_strlen($text, 'UTF-8') <= $max
            && !preg_match('/[\x00-\x1f\x7f]/', $text);
    }

    /** @param array<mixed> $pages
     *  @return list<MenuLink>
     */
    public static function links(array $pages): array
    {
        $links = [];
        foreach ($pages as $page) {
            if (!is_array($page) || !BuilderPageNavigation::visible($page)
                || !is_string($page['title'] ?? null) || ($path = BuilderPageNavigation::href($page['slug'] ?? null)) === null) {
                continue;
            }
            // The canvas can also pass the unsaved current page, with id 0.
            if (array_key_exists('published_content', $page) || array_key_exists('current_content_json', $page)) {
                /** @var mixed $content */
                $content = $page['published_content'] ?? $page['current_content_json'] ?? null;
                $schema = is_string($content) ? json_decode($content, true) : $content;
                if (!is_array($schema) || array_key_exists('page_access', $schema)) {
                    continue;
                }
            }
            $links[] = ['id' => (string) ($page['id'] ?? 0), 'title' => $page['title'], 'path' => $path];
        }
        return $links;
    }

    /**
     * A renamed page keeps its position. Hidden or removed pages leave no
     * links or labels behind. Append newly eligible pages in site order.
     * @param list<array{id:string,title:string,path:string,...}> $links
     * @return list<MenuItem>
     */
    public function reconcile(array $links): array
    {
        $visible = array_fill_keys(array_column($links, 'id'), true);
        $remaining = $visible;
        $ordered = [];
        foreach ($this->items as $item) {
            if (isset($remaining[$item['id']])) {
                // If the parent was omitted, keep eligible children at the top level.
                if (isset($item['parent']) && !isset($visible[$item['parent']])) {
                    unset($item['parent']);
                }
                $ordered[] = $item;
                unset($remaining[$item['id']]);
            }
        }
        foreach ($links as $link) {
            $id = $link['id'];
            if (isset($remaining[$id]) && !str_contains($id, '#')) {
                $ordered[] = ['id' => $id, 'label' => ''];
                unset($remaining[$id]);
            }
        }
        return $ordered;
    }

    /** @param array<mixed> $website */
    public function hasLocalLogo(array $website): bool
    {
        if ($this->logo === '') {
            return true;
        }
        $id = (int) ($website['id'] ?? 0);
        if ($id < 1 || !str_starts_with($this->logo, '/uploads/service-' . (int) ($website['service_id'] ?? 0) . '/')) {
            return false;
        }
        $matches = 0;
        foreach (array_filter((array) ($website['assets'] ?? []), is_array(...)) as $asset) {
            if ((int) ($asset['website_id'] ?? 0) === $id && ($asset['public_path'] ?? null) === $this->logo) {
                ++$matches;
            }
        }
        return $matches === 1;
    }

    /** @return array<string,mixed> */
    public function values(): array
    {
        return get_object_vars($this);
    }
}
