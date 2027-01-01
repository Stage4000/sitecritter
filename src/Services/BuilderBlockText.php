<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Editable copy only. A raw JSON search would also find URLs, internal layout
 * names and disabled form fields. Paths follow the visual editor's textFields.
 * @phpstan-type Field array{block:int,kind:string,path:string,label:string,text:string}
 */
final class BuilderBlockText
{
    private const FIELDS = [
        'hero' => ['subheading' => 'Subheading', 'body' => 'Body text', 'button.label' => 'Button'],
        'content' => ['body' => 'Body text'],
        'cta' => ['body' => 'Body text', 'button.label' => 'Button'],
        'form' => [
            'intro' => 'Introduction', 'choice.label' => 'Choice question', 'message_label' => 'Message label',
            'message_hint' => 'Help text', 'submit_label' => 'Submit button', 'success_message' => 'After-submit message',
        ],
        'pricing' => ['body' => 'Introduction'],
    ];

    private const GROUPS = [
        'features' => ['items', 'Point', ['' => 'Text']],
        'gallery' => ['photo_settings', 'Photo', ['caption' => 'Caption']],
        'faq' => ['entries', 'FAQ', ['question' => 'Question', 'answer' => 'Answer']],
        'facts' => ['facts', 'Fact', ['value' => 'Value', 'label' => 'Label']],
        'cards' => ['items', 'Card', ['heading' => 'Heading', 'body' => 'Description', 'button.label' => 'Button']],
        'process' => ['steps', 'Step', ['heading' => 'Heading', 'body' => 'Description']],
        'testimonials' => ['quotes', 'Quote', ['quote' => 'Text', 'name' => 'Attribution', 'role' => 'Role']],
        'pricing' => ['plans', 'Package', [
            'heading' => 'Name', 'price' => 'Price', 'unit' => 'Price note', 'body' => 'Description',
            'badge' => 'Badge', 'button.label' => 'Button',
        ]],
        'form' => ['choice.options', 'Answer', ['' => 'Text']],
    ];

    /**
     * @return \Generator<int, array{block:int,kind:string,path:string,label:string,text:string}>
     * @throws BuilderPageValidationException
     */
    public static function fields(mixed $json): \Generator
    {
        foreach (self::blocks($json) as [$block, $kind, $section]) {
            foreach (self::labels($kind, $section) as $path => $label) {
                $text = self::read($section, $path);
                if (is_string($text) && trim($text) !== '') {
                    yield [
                        'block' => $block, 'kind' => $kind, 'path' => $path,
                        'label' => $label, 'text' => str_replace(["\r\n", "\r"], "\n", $text),
                    ];
                }
            }
        }
    }

    /**
     * Keep package positions, even when an earlier card has no name or price.
     * A missing value cannot be selected. Open its adjacent field instead.
     * @return \Generator<int, array{block:int,kind:string,path:string,label:string,text:string,card:array{name:string,price:string,note:string}}>
     */
    public static function prices(mixed $json): \Generator
    {
        foreach (self::blocks($json) as [$block, $kind, $section]) {
            if ($kind !== 'pricing') continue;
            $plans = $section['plans'] ?? [];
            if (!is_array($plans) || !array_is_list($plans) || count($plans) > 6) {
                throw new BuilderPageValidationException(['page' => 'Unreadable pricing cards.']);
            }
            foreach ($plans as $i => $plan) {
                if (!is_array($plan)) throw new BuilderPageValidationException(['page' => 'Unreadable pricing card.']);
                $name = self::plain($plan['heading'] ?? '', 240);
                $price = self::plain($plan['price'] ?? '', 120);
                $note = self::plain($plan['unit'] ?? '', 120);
                if ($price === '' && $name === '') continue;
                $key = $price !== '' ? 'price' : 'heading';
                yield [
                    'block' => $block, 'kind' => $kind, 'path' => "plans.$i.$key", 'label' => 'Package ' . ($i + 1),
                    'text' => $price !== '' ? $price : $name,
                    'card' => ['name' => $name, 'price' => $price, 'note' => $note],
                ];
            }
        }
    }

    private static function plain(mixed $text, int $limit): string
    {
        if (!is_string($text) || strlen($text) > $limit
            || preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/', $text)) {
            throw new BuilderPageValidationException(['page' => 'Unreadable pricing card.']);
        }
        return str_replace(["\r\n", "\r"], "\n", trim($text));
    }

    /** @return \Generator<int, array{int,string,array<mixed>}> */
    private static function blocks(mixed $json): \Generator
    {
        $schema = BuilderPageHistory::schema($json);
        $sections = $schema['sections'];
        if (count($sections) > BuilderBlockStack::MAX_BLOCKS) {
            throw new BuilderPageValidationException(['sections' => 'Too many blocks.']);
        }
        $classic = $schema['version'] === 1;
        $order = $classic ? (new BuilderSectionLayoutPolicy())->orderFromSchema($sections) : [];
        // Validate the full layout before yielding. A caller can stop at a window boundary.
        $seen = [];
        $kinds = [];
        foreach ($sections as $section) {
            $kind = $section['type'];
            if (!is_string($kind) || !in_array($kind, BuilderBlockStack::TYPES, true)
                || ($classic && (!in_array($kind, $order, true) || isset($seen[$kind])))) {
                throw new BuilderPageValidationException(['sections' => 'Unknown block.']);
            }
            $seen[$kind] = true;
            $kinds[] = $kind;
        }
        foreach ($sections as $i => $section) {
            $kind = $kinds[$i];
            if (($section['draft_only'] ?? false) !== false || ($kind === 'form' && ($section['enabled'] ?? false) !== true)) {
                continue;
            }
            // Classic editors fill in missing block types, even on very short pages.
            $position = $classic ? (int) array_search($kind, $order, true) : $i;
            yield [$position + 1, $kind, $section];
        }
    }

    /** @param array<mixed> $section
     *  @return \Generator<string,string>
     */
    private static function labels(string $kind, array $section): \Generator
    {
        yield 'heading' => 'Heading';
        yield from self::FIELDS[$kind] ?? [];
        if (!isset(self::GROUPS[$kind])) return;
        [$key, $name, $fields] = self::GROUPS[$kind];
        $entries = self::read($section, $key);
        if (!is_array($entries) || !array_is_list($entries)) return;
        foreach (array_keys($entries) as $i) {
            $prefix = "$key.$i";
            $label = $name . ' ' . ($i + 1);
            foreach ($fields as $subkey => $caption) {
                if ($subkey === '') yield $prefix => $label;
                else yield "$prefix.$subkey" => $label . ' · ' . $caption;
            }
            $entry = is_array($entries[$i]) ? $entries[$i] : [];
            if ($kind === 'pricing' && is_array($entry['features'] ?? null)
                && array_is_list($entry['features'])) {
                foreach (array_keys($entry['features']) as $j) {
                    yield "$prefix.features.$j" => $label . ' · Feature ' . ($j + 1);
                }
            }
        }
    }

    /** @param array<mixed> $section
     *  @return array<mixed>|string|null
     */
    private static function read(array $section, string $path): array|string|null
    {
        $value = $section;
        foreach (explode('.', $path) as $key) {
            if (!is_array($value) || !array_key_exists($key, $value)) return null;
            /** @var mixed $value */
            $value = $value[$key];
        }
        return is_string($value) || is_array($value) ? $value : null;
    }
}
