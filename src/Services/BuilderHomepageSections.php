<?php

declare(strict_types=1);

namespace App\Services;

use JsonException;

/**
 * Only nonempty copy in a server-built starter can be replaced. Never use
 * browser input to select array offsets, add a row or change a destination.
 * Layout, links, media and form rules stay in the catalog and full editor.
 */
final class BuilderHomepageSections
{
    private const TYPES = [
        'pricing' => 'Pricing', 'facts' => 'Facts', 'features' => 'Highlights',
        'content' => 'Story', 'process' => 'Steps', 'cards' => 'Cards', 'faq' => 'FAQ',
        'form' => 'Contact',
    ];

    /**
     * @param list<array<mixed>> $blocks
     * @return array{blocks:list<array<mixed>>,source:string,sections:list<array<string,mixed>>}
     */
    public static function prepare(array $blocks, mixed $input): array
    {
        $source = hash('sha256', json_encode($blocks, JSON_THROW_ON_ERROR));
        $edits = self::edits($input, $source);
        $sections = [];
        foreach ($blocks as $i => $block) {
            $kind = (string) ($block['type'] ?? '');
            if (!isset(self::TYPES[$kind])) continue;
            // This is the existing reversible Builder visibility flag. An
            // opening and active form are required by the first-page flow.
            $later = "s$i.later";
            if ($kind !== 'form' && ($edits[$later] ?? null) === true) {
                $block['draft_only'] = true;
                unset($edits[$later]);
            }

            $fields = [];
            $choiceEdits = [];
            foreach (self::fields($kind, $block) as $path => [$group, $label, $bytes, $rows, $limit]) {
                $slot = $block;
                foreach (explode('.', $path) as $part) {
                    if (!is_array($slot) || !isset($slot[$part])) continue 2;
                    /** @var mixed $slot */
                    $slot = $slot[$part];
                }
                if (!is_string($slot) || $slot === '') continue;
                $key = "s$i.$path";
                $fields[] = ['key' => $key, 'group' => $group, 'label' => $label, 'rows' => $rows, 'value' => $slot];
                if (array_key_exists($key, $edits)) {
                    $value = self::text($key, $edits[$key], $rows, $bytes, $limit);
                    $block = self::replace($block, $path, $value);
                    unset($edits[$key]);
                    if (str_starts_with($path, 'choice.')) $choiceEdits[$key] = true;
                }
            }
            if ($choiceEdits !== [] && is_array($block['choice'] ?? null)) {
                $question = FormChoiceQuestion::validate($block['choice'], $issues);
                if (is_string($question)) {
                    // If a renamed answer duplicates an untouched one, take the
                    // owner back to the edited field, not an unrelated later edit.
                    $choiceKey = "s$i.choice.label";
                    foreach ($issues as $option) {
                        $candidate = "s$i.choice.options.$option";
                        if (isset($choiceEdits[$candidate])) {
                            $choiceKey = $candidate;
                            break;
                        }
                    }
                    throw new BuilderPageValidationException([$choiceKey => $question]);
                }
            }
            $blocks[$i] = $block;
            if ($fields !== []) {
                $sections[] = ['index' => $i, 'type' => $kind, 'name' => self::TYPES[$kind], 'fields' => $fields];
            }
        }
        if ($edits !== []) {
            throw new BuilderPageValidationException(['design' => 'Reopen setup to check these sections.']);
        }
        return ['blocks' => $blocks, 'source' => $source, 'sections' => $sections];
    }

    /** @param array<mixed> $node
     *  @return array<mixed>
     */
    private static function replace(array $node, string $path, string $value): array
    {
        $parts = explode('.', $path, 2);
        $key = $parts[0];
        if (!isset($parts[1])) {
            $node[$key] = $value;
        } elseif (is_array($node[$key])) {
            $node[$key] = self::replace($node[$key], $parts[1], $value);
        }
        return $node;
    }

    /** @return array<array-key,mixed> */
    private static function edits(mixed $input, string $source): array
    {
        if ($input === null || $input === '') return [];
        try {
            $values = is_string($input) && strlen($input) <= BuilderPageSubmission::MAX_BYTES
                ? json_decode($input, false, 3, JSON_THROW_ON_ERROR) : null;
        } catch (JsonException) {
            $values = null;
        }
        if (!$values instanceof \stdClass || ($values->source ?? null) !== $source) {
            throw new BuilderPageValidationException(['design' => 'These sections have changed. Reopen setup to check this design.']);
        }
        unset($values->source);
        return (array) $values;
    }

    private static function text(string $key, mixed $raw, int $rows, int $bytes, int $limit): string
    {
        if (!is_string($raw) || !preg_match('/[^\s\p{Cf}]/u', $raw)) {
            throw new BuilderPageValidationException([$key => 'Enter text or restore the example.']);
        }
        if (preg_match('/[\x00-\x09\x0b\x0c\x0e-\x1f\x7f]/', $raw)
            || ($rows === 1 && preg_match('/[\r\n]/', $raw))) {
            throw new BuilderPageValidationException([$key => 'Check the spacing and line breaks in this field.']);
        }
        $text = trim(str_replace(["\r\n", "\r"], "\n", $raw));
        if (mb_strlen($text, 'UTF-8') > $limit) {
            throw new BuilderPageValidationException([$key => "Shorten this text to fit. Use up to $limit characters."]);
        }
        if (strlen($text) > $bytes) {
            throw new BuilderPageValidationException([$key => 'Shorten this text to fit. Some characters take more space.']);
        }
        return $text;
    }

    /**
     * Limits follow BuilderBlockStack (UTF-8 bytes) and the inspector.
     * @param array<mixed> $block
     * @return \Generator<string,array{string,string,int,int,int}>
     */
    private static function fields(string $kind, array $block): \Generator
    {
        if ($kind === 'form') {
            yield 'choice.label' => ['Visitor question', 'Question', 400, 1, FormChoiceQuestion::LABEL_LIMIT];
            foreach (range(0, FormChoiceQuestion::MAX_OPTIONS - 1) as $j) {
                yield "choice.options.$j" => ['Visitor question', 'Answer ' . ($j + 1), 240, 1, FormChoiceQuestion::OPTION_LIMIT];
            }
            yield 'message_label' => ['Message', 'Message label', 320, 1, 80];
            yield 'message_hint' => ['Message', 'Message hint', 720, 1, 180];
            return;
        }

        yield 'heading' => ['', 'Section heading', 300, 1, 96];
        if ($kind === 'content') {
            yield 'body' => ['', 'Story text', 16000, 7, 5000];
            return;
        }
        if ($kind === 'pricing') yield 'body' => ['', 'Pricing introduction', 16000, 3, 1000];

        [$list, $title] = match ($kind) {
            'faq' => ['entries', 'FAQ'], 'facts' => ['facts', 'Fact'], 'pricing' => ['plans', 'Package'],
            'process' => ['steps', 'Step'], 'cards' => ['items', 'Card'], default => ['items', 'Point'],
        };
        $items = is_array($block[$list] ?? null) ? $block[$list] : [];
        foreach (array_keys($items) as $j) {
            $group = $title . ' ' . ((int) $j + 1);
            $path = "$list.$j";
            if ($kind === 'features') {
                yield $path => ['', $group, 500, 3, 500];
            } elseif ($kind === 'facts') {
                yield "$path.value" => [$group, 'Value', 120, 1, 30];
                yield "$path.label" => [$group, 'Label', 240, 1, 60];
            } elseif ($kind === 'faq') {
                yield "$path.question" => [$group, 'Question', 240, 1, 160];
                yield "$path.answer" => [$group, 'Answer', 6000, 4, 1800];
            } else {
                yield "$path.heading" => [$group, $kind === 'pricing' ? 'Name' : 'Heading', 240, 1, 120];
                if ($kind === 'pricing') {
                    yield "$path.price" => [$group, 'Price', 120, 1, 60];
                    yield "$path.unit" => [$group, 'Price note', 120, 1, 60];
                    yield "$path.badge" => [$group, 'Badge', 120, 1, 60];
                }
                yield "$path.body" => [$group, 'Description', 4000, 3, 1000];
                if ($kind === 'pricing' && is_array($items[$j]) && is_array($items[$j]['features'] ?? null)) {
                    foreach (array_keys($items[$j]['features']) as $k) {
                        yield "$path.features.$k" => [$group, 'Feature ' . ((int) $k + 1), 400, 1, 400];
                    }
                }
                if ($kind !== 'process') yield "$path.button.label" => [$group, 'Button label', 120, 1, 60];
            }
        }
    }
}
