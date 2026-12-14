<?php

declare(strict_types=1);

namespace App\Services;

use InvalidArgumentException;
use stdClass;

/**
 * Only these public Website settings are editable from the footer. The client
 * never needs an unrelated copy of typography, SEO fields or the header.
 *
 * @phpstan-type Profile array{label:string,url:string}
 * @phpstan-import-type MenuLink from BuilderSiteHeader
 */
final class BuilderFooterEdit
{
    private const LIMITS = ['business_name' => 255, 'business_phone' => 80, 'business_email' => 254,
        'business_address' => 500, 'footer_text' => 1000];

    /** @param array<string,mixed> $details */
    private function __construct(public readonly BuilderSiteFooter $design, public readonly array $details) {}

    public static function fromRequest(mixed $value): self
    {
        if (!is_string($value) || strlen($value) > BuilderSettingsSubmission::MAX_BYTES) {
            throw new InvalidArgumentException('Shorten the footer and try again.');
        }
        $input = json_decode($value, false, 8);
        if (!$input instanceof stdClass || !is_array($input->items ?? null) || !($input->details ?? null) instanceof stdClass) {
            throw new InvalidArgumentException('Check the footer settings and links.');
        }
        $details = get_object_vars($input->details);
        unset($input->details);
        $input->items = self::rows($input->items);
        $design = BuilderSiteFooter::stored(get_object_vars($input));
        if ($design === null) {
            throw new InvalidArgumentException('Check the footer design, button and page links.');
        }
        if ($design->layout === 'original') {
            return new self($design, []);
        }
        if (count($details) !== count(self::LIMITS) + 1 || !array_key_exists('social_links', $details)) {
            throw new InvalidArgumentException('Check the public business details.');
        }
        foreach (self::LIMITS as $field => $limit) {
            $multiline = $field === 'business_address' || $field === 'footer_text';
            if (!BuilderSiteFooter::text($details[$field] ?? null, $limit, $multiline)) {
                throw new InvalidArgumentException('Check the ' . str_replace('_', ' ', $field) . ' and use at most ' . $limit . ' characters.');
            }
            $details[$field] = trim($details[$field]);
        }
        if ($details['business_email'] !== '' && !filter_var($details['business_email'], FILTER_VALIDATE_EMAIL)) {
            throw new InvalidArgumentException('Enter a valid public email address.');
        }
        if ($details['social_links'] !== null) {
            $profiles = is_array($details['social_links']) ? self::profiles(self::rows($details['social_links'])) : null;
            if ($profiles === null) {
                throw new InvalidArgumentException('Use a name and a public web address for each profile. Remove any sign-in details.');
            }
            $details['social_links'] = $profiles;
        }
        return new self($design, $details);
    }

    /** @param array<mixed> $rows
     *  @return array<mixed>
     */
    private static function rows(array $rows): array
    {
        return array_map(static fn (mixed $row) => $row instanceof stdClass ? get_object_vars($row) : null, $rows);
    }

    /**
     * Null means the original collection must stay intact. Do not echo partial,
     * oversized or credential-bearing records or drop them on a layout save.
     * @return list<Profile>|null
     */
    public static function profiles(mixed $raw): ?array
    {
        if (!is_array($raw) || !array_is_list($raw) || count($raw) > 10) {
            return null;
        }
        $lines = [];
        $profiles = [];
        foreach ($raw as $row) {
            if (!is_array($row) || count($row) !== 2 || !BuilderSiteFooter::text($row['label'] ?? null, 60)
                || !BuilderSiteFooter::text($row['url'] ?? null, 1000)) {
                return null;
            }
            $label = trim($row['label']);
            $url = trim($row['url']);
            if ($label === '' || str_contains($label, '|') || !preg_match('~\Ahttps?://~i', $url)
                || !filter_var($url, FILTER_VALIDATE_URL) || preg_match('/[\s\\\\|]/', $url)
                || parse_url($url, PHP_URL_USER) !== null || parse_url($url, PHP_URL_PASS) !== null) {
                return null;
            }
            $lines[] = $label . ' | ' . $url;
            $profiles[] = compact('label', 'url');
        }
        $result = (new BuilderSettingsSubmission())->read(['website_name' => 'Site', 'social_links' => implode("\n", $lines)]);
        return $result['errors'] === [] ? $profiles : null;
    }

    /** @param array<mixed> $theme
     *  @return array<string,mixed>
     */
    public static function details(array $theme): array
    {
        $details = [];
        foreach (self::LIMITS as $field => $limit) {
            $text = $theme[$field] ?? '';
            $details[$field] = is_string($text) ? str_replace(["\r\n", "\r"], "\n", trim($text)) : '';
        }
        $details['social_links'] = self::profiles($theme['social_links'] ?? []);
        return $details;
    }

    /** @param array<mixed> $theme
     *  @param list<MenuLink> $pages
     *  @return array<string,mixed>
     */
    public static function forEditor(array $theme, array $pages): array
    {
        $footer = BuilderSiteFooter::stored($theme['site_footer'] ?? null) ?? BuilderSiteFooter::original();
        return $footer->visible($pages) + ['details' => self::details($theme)];
    }

    public function apply(stdClass $theme): void
    {
        if ($this->design->layout === 'original') {
            unset($theme->site_footer);
            return;
        }
        $theme->site_footer = $this->design->values();
        foreach ($this->details as $key => $value) {
            if ($value !== null) {
                $theme->$key = $value;
            }
        }
    }
}
