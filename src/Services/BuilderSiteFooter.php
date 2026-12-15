<?php

declare(strict_types=1);

namespace App\Services;

use InvalidArgumentException;

/**
 * Presentation and saved page references only. Business details and profiles
 * continue to come from Website settings, including after a later settings save.
 *
 * @psalm-import-type MenuLink from BuilderSiteHeader
 * @psalm-import-type MenuItem from BuilderSiteHeader
 * @phpstan-import-type MenuLink from BuilderSiteHeader
 * @phpstan-import-type MenuItem from BuilderSiteHeader
 */
final class BuilderSiteFooter
{
    /** @param list<MenuItem> $items */
    private function __construct(
        public readonly string $layout,
        public readonly string $tone,
        public readonly string $color,
        public readonly string $headline,
        public readonly string $summary,
        public readonly string $hours,
        public readonly string $action,
        public readonly string $actionLabel,
        public readonly array $items,
        public readonly bool $showContact,
        public readonly bool $showSocial,
    ) {}

    public static function original(string $color = '#b42339'): self
    {
        return new self('original', 'ink', $color, '', '', '', '', '', [], true, true);
    }

    public static function stored(mixed $raw): ?self
    {
        if (!is_array($raw) || count($raw) !== 11 || !is_bool($raw['showContact'] ?? null)
            || !is_bool($raw['showSocial'] ?? null) || !is_array($raw['items'] ?? null)
            || !array_is_list($raw['items']) || count($raw['items']) > 8
            || !in_array($raw['layout'] ?? null, ['original', 'columns', 'spotlight', 'card'], true)
            || !in_array($raw['tone'] ?? null, ['paper', 'ink', 'color'], true)
            || !is_string($raw['color'] ?? null) || !preg_match('/\A#[0-9a-fA-F]{6}\z/D', $raw['color'])) {
            return null;
        }
        $layout = (string) $raw['layout'];
        $tone = (string) $raw['tone'];
        $copy = [];
        foreach (['headline' => 100, 'summary' => 280, 'hours' => 200, 'actionLabel' => 48] as $name => $max) {
            /** @var mixed $value */
            $value = $raw[$name] ?? null;
            if (!self::text($value, $max, $name === 'hours' || $name === 'summary')) {
                return null;
            }
            $copy[$name] = trim($value);
        }
        $action = $raw['action'] ?? null;
        if (!is_string($action) || ($action !== '' && !self::pageId($action))
            || ($action === '' && $copy['actionLabel'] !== '')) {
            return null;
        }
        $items = [];
        $ids = [];
        foreach ($raw['items'] as $item) {
            if (!is_array($item) || count($item) !== 2) {
                return null;
            }
            /** @var mixed $id */
            $id = $item['id'] ?? null;
            /** @var mixed $label */
            $label = $item['label'] ?? null;
            if (!is_string($id) || !self::pageId($id) || isset($ids[$id]) || !self::text($label, 48)) {
                return null;
            }
            $ids[$id] = true;
            $items[] = ['id' => $id, 'label' => trim($label)];
        }
        return new self($layout, $tone, strtolower($raw['color']), $copy['headline'],
            $copy['summary'], $copy['hours'], $action, $copy['actionLabel'], $items,
            $raw['showContact'], $raw['showSocial']);
    }

    private static function pageId(mixed $id): bool
    {
        return is_string($id) && preg_match('/\A[1-9][0-9]{0,18}\z/D', $id) === 1;
    }

    /** @psalm-assert-if-true string $value */
    public static function text(mixed $value, int $limit, bool $multiline = false): bool
    {
        return is_string($value) && mb_check_encoding($value, 'UTF-8') && mb_strlen($value, 'UTF-8') <= $limit
            && preg_match($multiline ? '/[\x00-\x09\x0b-\x1f\x7f]/' : '/[\x00-\x1f\x7f]/', $value) === 0;
    }

    /** @return array<string,mixed> */
    public function values(): array
    {
        return get_object_vars($this);
    }

    /**
     * Return only links and button copy that still belong to public pages.
     * @param list<MenuLink> $pages
     * @return array<string,mixed>
     */
    public function visible(array $pages): array
    {
        $data = $this->values();
        $ids = array_fill_keys(array_column($pages, 'id'), true);
        $data['items'] = array_values(array_filter($this->items, static fn (array $item): bool => isset($ids[$item['id']])));
        if (!isset($ids[$this->action])) {
            $data['action'] = $data['actionLabel'] = '';
        }
        return $data;
    }

    /** @param list<MenuLink> $pages */
    public function checkDestinations(array $pages): void
    {
        if ($this->layout !== 'original' && $this->values() !== $this->visible($pages)) {
            throw new InvalidArgumentException('Choose saved public pages that are still in the site menu.');
        }
    }
}
