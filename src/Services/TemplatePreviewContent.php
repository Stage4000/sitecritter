<?php

declare(strict_types=1);

namespace App\Services;

final class TemplatePreviewContent
{
    private const ART_BASE = '/assets/builder-demos/';

    /** @return array{name:string,tagline:string,body:string,highlights:list<string>,demo_variant:string,hero_alt:string,detail_alt:string} */
    public static function profile(string $category): array
    {
        return match (true) {
            preg_match('/automotive|vehicle|auto repair/i', $category) === 1 => [
                'demo_variant' => 'auto', 'hero_alt' => 'A blue car in a brightly lit repair bay',
                'detail_alt' => 'A brake rotor and torque wrench on a mechanic’s bench',
                'name' => 'Alder Street Auto (Demo)', 'tagline' => 'Straightforward maintenance and repair.',
                'body' => 'From a warning light to routine maintenance, we explain what we find, share an estimate, and wait for your go-ahead before starting work.',
                'highlights' => ['Routine maintenance', 'Diagnostics and inspections', 'Clear repair estimates'],
            ],
            preg_match('/lodging|hotel|travel|hospitality/i', $category) === 1 => [
                'demo_variant' => 'stay', 'hero_alt' => 'A cedar guesthouse surrounded by trees and a garden',
                'detail_alt' => 'A guest room with linen bedding and a reading chair',
                'name' => 'Alder House Stay (Demo)', 'tagline' => 'A quiet place to slow down.',
                'body' => 'Start the morning with coffee in the garden, then head out on foot to explore the neighborhood. Compare rooms and see what to know before you arrive.',
                'highlights' => ['Sunny guest rooms', 'Arrival and check-in guide', 'Neighborhood walks'],
            ],
            preg_match('/consult|agency|professional|account|law/i', $category) === 1 => [
                'demo_variant' => 'advisory', 'hero_alt' => 'A meeting table with notebooks and a wall of planning cards',
                'detail_alt' => 'A workbook, pen and colored planning tiles',
                'name' => 'Alder Advisory (Demo)', 'tagline' => 'Practical help for your next decision.',
                'body' => 'We help small teams choose a direction, make a plan they can use, and track what changes. Start with a short conversation about what is getting in your way.',
                'highlights' => ['Strategy sessions', 'Practical action plans', 'Progress check-ins'],
            ],
            preg_match('/restaurant|food|cafe|bakery/i', $category) === 1 => [
                'demo_variant' => 'table', 'hero_alt' => 'A neighborhood bistro with terracotta seating and pendant lights',
                'detail_alt' => 'A plate of roasted vegetables and herbs',
                'name' => 'Alder Table (Demo)', 'tagline' => 'Seasonal food, served simply.',
                'body' => 'Drop in for a quick lunch or settle in for dinner. The kitchen builds a short seasonal menu, with a few favorites that stay all year.',
                'highlights' => ['Seasonal menu', 'Vegetarian options', 'Room for small groups'],
            ],
            default => [
                'demo_variant' => 'studio', 'hero_alt' => 'A creative studio with a curved desk and leafy plants',
                'detail_alt' => 'Fabric samples, color swatches and a notebook on a studio desk',
                'name' => 'Alder & Co. (Demo)', 'tagline' => 'Friendly service, one step at a time.',
                'body' => 'Tell us what you need, and we will explain your options before you decide. We keep the process clear from your first question to the final handoff.',
                'highlights' => ['Clear next steps', 'Flexible project options', 'Helpful follow-up'],
            ],
        };
    }

    /**
     * Replace real copy and URLs, preserving the relative order of existing blocks.
     * A supplementary image block is preview-only and is never applied to a site.
     * @param array<mixed> $schema
     * @param array{name:string,tagline:string,body:string,highlights:list<string>,demo_variant:string,hero_alt:string,detail_alt:string} $profile
     * @return array<mixed>
     */
    public static function schema(array $schema, array $profile, string $title, bool $home, string $next): array
    {
        $sections = is_array($schema['sections'] ?? null) ? $schema['sections'] : [];
        $extended = ['cta', 'faq', 'facts', 'cards', 'process', 'testimonials'];
        $v2 = BuilderBlockStack::stored($schema) !== null;
        // Only links constructed by the public catalog controller are demo actions.
        $next = preg_match('~\A/templates/[1-9][0-9]*/preview(?:\?page=[1-9][0-9]*)?\z~D', $next) === 1 ? $next : '';
        $variant = match ($profile['demo_variant']) {
            'auto', 'stay', 'advisory', 'table' => $profile['demo_variant'],
            default => 'studio',
        };
        $heroArt = self::ART_BASE . $variant . '-hero.webp';
        $detailArt = self::ART_BASE . $variant . '-detail.webp';
        $imageAlts = [$heroArt => $profile['hero_alt'], $detailArt => $profile['detail_alt']];
        $sample = [];
        $hasHero = false;
        $hasGallery = false;
        foreach ($v2 ? array_slice($sections, 0, BuilderBlockStack::MAX_BLOCKS) : $sections as $section) {
            if (!is_array($section)) {
                continue;
            }
            $type = is_string($section['type'] ?? null) ? ($v2 ? $section['type'] : strtolower(trim($section['type']))) : '';
            // Match the actual renderer: extended blocks require stored schema v2.
            if (!$v2 && in_array($type, $extended, true)) { continue; }
            $content = match ($type) {
                'hero' => [
                    'heading' => $home ? $profile['tagline'] : $title,
                    'subheading' => $home ? 'Get to know ' . str_replace(' (Demo)', '', $profile['name']) . '.' : $profile['tagline'],
                    'body' => $profile['body'],
                    'button' => ['label' => 'Explore the demo', 'url' => $next],
                    'image_url' => $home ? $heroArt : $detailArt,
                    'image_alt' => $home ? $profile['hero_alt'] : $profile['detail_alt'],
                ],
                'content' => [
                    'heading' => 'What to expect',
                    'body' => 'Start with a quick look at the options. Then choose what fits and make a plan for the next step.',
                ],
                'features' => ['heading' => 'A few highlights', 'items' => $profile['highlights']],
                'gallery' => [
                    'heading' => 'A closer look', 'items' => [$heroArt, $detailArt], 'image_alts' => $imageAlts,
                ],
                'form' => [
                    'enabled' => !empty($section['enabled']), 'heading' => 'Get in touch',
                    'intro' => 'This example shows where a customer could send a question. Nothing is sent in the demo.',
                    'success_message' => 'Thanks for your message.', 'submit_label' => 'Send message',
                    'layout' => ($section['layout'] ?? '') === 'stacked' ? 'stacked' : ($v2 ? 'split' : 'columns'),
                    'collect_phone' => FormService::collectsPhone($section),
                ],
                'cta' => [
                    'heading' => 'Explore the next step', 'body' => 'This fictional example shows where visitors could learn more.',
                    'button' => ['label' => 'Explore the demo', 'url' => $next],
                ],
                'faq' => ['heading' => 'Example questions', 'entries' => self::pairedExamples($section['entries'] ?? null, false)],
                'facts' => ['heading' => 'Example facts', 'facts' => self::pairedExamples($section['facts'] ?? null, true)],
                'cards', 'process', 'testimonials' => self::structuredExamples($type, $section, $detailArt, $profile['detail_alt'], $next),
                default => [],
            };
            if ($content !== []) {
                $hasHero = $hasHero || $type === 'hero';
                $hasGallery = $hasGallery || $type === 'gallery';
                if ($v2) {
                    $content['style'] = BuilderBlockStack::options(is_array($section['style'] ?? null) ? $section['style'] : [], $type);
                    if (isset($content['style']['illustrated'])) {
                        // Keep the fictional copy, but show the illustration that ships with this layout.
                        $content['image_url'] = $content['image_alt'] = '';
                    }
                }
                $sample[] = ['type' => $type] + $content;
            }
        }
        if ($sample === []) {
            $sample[] = [
                'type' => 'hero', 'heading' => $title, 'body' => $profile['body'],
                'image_url' => $heroArt, 'image_alt' => $profile['hero_alt'],
            ];
            $hasHero = true;
        }
        if (!$hasHero && !$hasGallery && (!$v2 || count($sample) < BuilderBlockStack::MAX_BLOCKS)) {
            $sample[] = [
                'type' => 'gallery', 'heading' => 'A closer look', 'items' => [$heroArt, $detailArt],
                'image_alts' => $imageAlts,
            ];
        } elseif (!$hasGallery && (!$v2 || count($sample) < BuilderBlockStack::MAX_BLOCKS)) {
            $sample[] = [
                'type' => 'gallery', 'heading' => 'A closer look', 'items' => [$home ? $detailArt : $heroArt],
                'image_alts' => $imageAlts,
            ];
        }
        if ($v2) {
            foreach ($sample as &$section) { $section['style'] ??= BuilderBlockStack::options([]); }
            unset($section);
        }
        $theme = is_array($schema['theme'] ?? null) ? $schema['theme'] : [];
        $result = [
            'theme' => ['accent' => BuilderSiteSettings::accentColor($theme['accent'] ?? null), 'demo_variant' => $variant],
            'sections' => $sample,
        ];
        return $v2 ? ['version' => BuilderBlockStack::VERSION] + $result : $result;
    }

    /** Keep only bounded structural entry counts, never authored content.
     * @return list<array<mixed>> */
    private static function exampleEntries(mixed $entries, int $limit): array
    {
        if (!is_array($entries) || !array_is_list($entries)) { return [[]]; }
        $entries = array_values(array_filter(array_slice($entries, 0, $limit), is_array(...)));
        return $entries;
    }

    /** @return list<array<string,string>> */
    private static function pairedExamples(mixed $entries, bool $facts): array
    {
        $examples = [];
        foreach (self::exampleEntries($entries, $facts ? 6 : 8) as $index => $entry) {
            $examples[] = $facts
                ? ['value' => 'Example ' . ($index + 1), 'label' => 'Replace with a verified fact']
                : ['question' => 'Sample question ' . ($index + 1),
                    'answer' => 'This fictional answer demonstrates an expandable question. Replace it with information you have verified.'];
        }
        return $examples;
    }

    /** @param array<mixed> $section
     * @return array<mixed> */
    private static function structuredExamples(string $type, array $section, string $art, string $alt, string $next): array
    {
        $field = match ($type) { 'cards' => 'items', 'process' => 'steps', default => 'quotes' };
        $examples = [];
        foreach (self::exampleEntries($section[$field] ?? null, 6) as $index => $entry) {
            $number = $index + 1;
            $example = $type === 'testimonials'
                ? ['quote' => 'Fictional example: an approved quotation would appear here.', 'name' => 'Fictional person ' . $number,
                    'role' => 'Sample attribution, not a customer endorsement']
                : ['heading' => ($type === 'cards' ? 'Sample service ' : 'Sample step ') . $number,
                    'body' => 'This fictional example shows how you could explain this part of your work.'];
            if ($type !== 'process') {
                $hasImage = is_string($entry['image_url'] ?? null) && trim($entry['image_url']) !== '';
                $example['image_url'] = $hasImage ? $art : '';
                $example['image_alt'] = $hasImage ? $alt : '';
            }
            if ($type === 'cards') {
                $button = is_array($entry['button'] ?? null) ? $entry['button'] : [];
                $hasAction = (is_string($button['label'] ?? null) && trim($button['label']) !== '')
                    || (is_string($button['url'] ?? null) && trim($button['url']) !== '');
                $example['button'] = ['label' => $hasAction ? 'Explore the demo' : '', 'url' => $hasAction ? $next : ''];
            }
            $examples[] = $example;
        }
        return ['heading' => match ($type) { 'cards' => 'Example services', 'process' => 'How this example works', default => 'Fictional quotation examples' },
            $field => $examples];
    }
}
