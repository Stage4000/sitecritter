<?php

declare(strict_types=1);

namespace App\Services;

final class TemplatePreviewContent
{
    private const ART = '/assets/template-preview.svg';

    /** @return array{name:string,tagline:string,body:string,highlights:list<string>} */
    public static function profile(string $category): array
    {
        return match (true) {
            preg_match('/automotive|vehicle|auto repair/i', $category) === 1 => [
                'name' => 'Alder Street Auto (Demo)', 'tagline' => 'Straightforward maintenance and repair.',
                'body' => 'From a warning light to routine maintenance, we explain what we find, share an estimate, and wait for your go-ahead before starting work.',
                'highlights' => ['Routine maintenance', 'Diagnostics and inspections', 'Clear repair estimates'],
            ],
            preg_match('/lodging|hotel|travel|hospitality/i', $category) === 1 => [
                'name' => 'Alder House Stay (Demo)', 'tagline' => 'A quiet place to slow down.',
                'body' => 'Start the morning with coffee in the garden, then head out on foot to explore the neighborhood. Compare rooms and see what to know before you arrive.',
                'highlights' => ['Sunny guest rooms', 'Arrival and check-in guide', 'Neighborhood walks'],
            ],
            preg_match('/consult|agency|professional|account|law/i', $category) === 1 => [
                'name' => 'Alder Advisory (Demo)', 'tagline' => 'Practical help for your next decision.',
                'body' => 'We help small teams choose a direction, make a plan they can use, and track what changes. Start with a short conversation about what is getting in your way.',
                'highlights' => ['Strategy sessions', 'Practical action plans', 'Progress check-ins'],
            ],
            preg_match('/restaurant|food|cafe|bakery/i', $category) === 1 => [
                'name' => 'Alder Table (Demo)', 'tagline' => 'Seasonal food, served simply.',
                'body' => 'Drop in for a quick lunch or settle in for dinner. The kitchen builds a short seasonal menu, with a few favorites that stay all year.',
                'highlights' => ['Seasonal menu', 'Vegetarian options', 'Room for small groups'],
            ],
            default => [
                'name' => 'Alder & Co. (Demo)', 'tagline' => 'Friendly service, one step at a time.',
                'body' => 'Tell us what you need, and we will explain your options before you decide. We keep the process clear from your first question to the final handoff.',
                'highlights' => ['Clear next steps', 'Flexible project options', 'Helpful follow-up'],
            ],
        };
    }

    /**
     * Replace real copy and URLs while keeping the template's section types and order.
     * @param array<mixed> $schema
     * @param array{name:string,tagline:string,body:string,highlights:list<string>} $profile
     * @return array<mixed>
     */
    public static function schema(array $schema, array $profile, string $title, bool $home, string $next): array
    {
        $sample = [];
        foreach ((array) ($schema['sections'] ?? []) as $section) {
            if (!is_array($section)) {
                continue;
            }
            $type = is_string($section['type'] ?? null) ? strtolower(trim($section['type'])) : '';
            $content = match ($type) {
                'hero' => [
                    'heading' => $home ? $profile['tagline'] : $title,
                    'subheading' => $home ? 'Get to know ' . str_replace(' (Demo)', '', $profile['name']) . '.' : $profile['tagline'],
                    'body' => $profile['body'],
                    'button' => ['label' => 'Explore the demo', 'url' => $next],
                    'image_url' => !empty($section['image_url']) ? self::ART : '',
                ],
                'content' => [
                    'heading' => 'What to expect',
                    'body' => 'Start with a quick look at the options. Then choose what fits and make a plan for the next step.',
                ],
                'features' => ['heading' => 'A few highlights', 'items' => $profile['highlights']],
                'gallery' => ['heading' => 'Sample gallery', 'items' => array_fill(0, max(1, min(4, count((array) ($section['items'] ?? [])))), self::ART)],
                'form' => [
                    'enabled' => !empty($section['enabled']), 'heading' => 'Get in touch',
                    'intro' => 'This example shows where a customer could send a question. Nothing is sent in the demo.',
                    'success_message' => 'Thanks for your message.', 'submit_label' => 'Send message',
                    'layout' => ($section['layout'] ?? '') === 'stacked' ? 'stacked' : 'columns',
                    'collect_phone' => FormService::collectsPhone($section),
                ],
                default => [],
            };
            if ($content !== []) {
                $sample[] = ['type' => $type] + $content;
            }
        }
        $theme = (array) ($schema['theme'] ?? []);
        return [
            'theme' => ['accent' => $theme['accent'] ?? null],
            'sections' => $sample ?: [['type' => 'hero', 'heading' => $title, 'body' => $profile['body']]],
        ];
    }
}
