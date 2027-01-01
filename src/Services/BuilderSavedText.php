<?php

declare(strict_types=1);

namespace App\Services;

use App\Application;

/** Read one window of the current saved drafts, never the revision archive. */
final class BuilderSavedText
{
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
        // Match the page editor's literal, Unicode-aware whole-word mode.
        $word = '[\p{L}\p{M}\p{N}\p{Pc}]';
        $literal = preg_quote($phrase, '/');
        $pattern = '/' . ($whole ? "(?<!$word)$literal(?!$word)" : $literal) . ($sensitive ? '/u' : '/iu');
        return (new BuilderDraftWindow($this->app))->collect(
            $actor, $customer, $service, $identity, $cursor,
            static fn (string $json, int $revision, int $skip): \Generator => self::matches($json, $revision, $skip, $pattern),
            static fn (mixed $raw, string $site): array => self::settings($raw, $site, $pattern)
        );
    }

    /** @param non-empty-string $pattern
     *  @return list<array<string,string>> */
    private static function settings(mixed $raw, string $site, string $pattern): array
    {
        $matches = [];
        $settings = (new BuilderSiteSettings())->hydrateStored($raw);
        $settings['website_name'] = $site;
        foreach (self::SETTINGS as $key => $label) {
            if (!is_string($settings[$key] ?? null)) continue;
            $line = $settings[$key];
            if (preg_match($pattern, $line, $match, PREG_OFFSET_CAPTURE) !== 1) continue;
            [$wordFound, $byte] = $match[0];
            $matches[] = [
                'label' => $label, 'target' => $key === 'footer_text' ? '#website-footer-text' : '#settings-' . $key,
            ] + self::excerpt(substr($line, 0, $byte), $wordFound, substr($line, $byte + strlen($wordFound)));
        }
        return $matches;
    }

    /** @param non-empty-string $pattern
     *  @return \Generator<int,array<string,mixed>> */
    private static function matches(string $json, int $revision, int $skip, string $pattern): \Generator
    {
        foreach (BuilderBlockText::fields($json) as $i => $field) {
            if ($i < $skip) continue;
            $text = $field['text'];
            if (preg_match($pattern, $text, $match, PREG_OFFSET_CAPTURE) !== 1) continue;
            [$wordFound, $byte] = $match[0];
            $before = substr($text, 0, $byte);
            $after = substr($text, $byte + strlen($wordFound));
            // DOM selection ranges count UTF-16 code units, not UTF-8 bytes.
            $start = self::units($before);
            $end = $start + self::units($wordFound);
            yield $i => [
                'block' => $field['block'], 'kind' => $field['kind'], 'label' => $field['label'],
                'target' => '#design-' . $field['block'] . "-find-$revision-" . $field['path'] . "-$start-$end",
            ] + self::excerpt($before, $wordFound, $after);
        }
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
}
