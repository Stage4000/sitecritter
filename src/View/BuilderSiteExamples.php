<?php

declare(strict_types=1);

namespace App\View;

use App\Installer\BuilderStarterLibrary;
use App\Services\BuilderBlockStack;
use App\Services\BuilderInsidePages;
use App\Services\BuilderPageAccess;
use RuntimeException;

/**
 * Optional first-site guidance, never publication policy. Applying a template
 * copies its pages, it does not leave a durable template ID. Match two layouts
 * on the same catalog page AND unchanged copy in a corresponding typed field.
 *
 * @phpstan-type Example array{source:string,blocks:list<array<mixed>>,seo_title:string,seo_description:string}
 * @phpstan-type Hint array{title:string,revision:int,block:int,topics:list<string>,search:?string}
 */
final class BuilderSiteExamples
{
    /**
     * Read only rows already scoped by the Builder. Keep original editor
     * positions even when a draft-only section precedes the first example.
     *
     * @param array<mixed> $website
     * @return array<int, Hint>
     */
    public static function hints(array $website): array
    {
        $site = self::id($website['id'] ?? null);
        if (!$site || !is_array($website['pages'] ?? null)) {
            return [];
        }

        $hints = [];
        foreach ($website['pages'] as $page) {
            if (!is_array($page) || self::id($page['website_id'] ?? null) !== $site
                || !is_string($page['title'] ?? null)) {
                continue;
            }
            $id = self::id($page['id'] ?? null);
            $revision = self::id($page['current_revision_id'] ?? null);
            if (!$id || !$revision) {
                continue;
            }
            try {
                $public = BuilderPageAccess::publicPage($page['current_content_json'] ?? null);
            } catch (RuntimeException | \TypeError) {
                continue;
            }
            $blocks = BuilderBlockStack::stored($public['schema']) ?? [];
            $match = self::matchPage($blocks, $page);
            if ($match !== null) {
                $hints[$id] = [
                    'title' => $page['title'], 'revision' => $revision,
                    'block' => ($public['indices'][$match['first']] ?? 0) + 1,
                    'topics' => $match['topics'], 'search' => $match['search'],
                ];
            }
        }

        return $hints;
    }

    /**
     * Return only built-in examples. Never serialize adjacent drafts,
     * saved customer sections or content from an administrator's templates.
     *
     * @psalm-api Called by the visual editor's server-rendered sample list.
     * @param array<mixed> $blocks
     * @return array{title:string,blocks:list<array<mixed>>}|null
     */
    public static function editorSample(array $blocks): ?array
    {
        $match = self::matchPage($blocks, []);
        if ($match === null) {
            return null;
        }
        $example = $match['example'];
        return ['title' => $example['source'], 'blocks' => $example['blocks']];
    }

    private static function id(mixed $value): int
    {
        return is_int($value) || (is_string($value) && ctype_digit($value)) ? max(0, (int) $value) : 0;
    }

    /**
     * @param array<mixed> $blocks
     * @param array<mixed> $page
     * @return array{example:Example,first:int,topics:list<string>,search:?string}|null
     */
    private static function matchPage(array $blocks, array $page): ?array
    {
        if (count($blocks) > BuilderBlockStack::MAX_BLOCKS) {
            return null;
        }
        $layouts = [];
        foreach ($blocks as $index => $block) {
            if (!is_int($index) || !is_array($block) || !empty($block['draft_only'])
                || (($block['type'] ?? null) === 'form' && !($block['enabled'] ?? true))) {
                continue;
            }
            $key = self::layout($block);
            if ($key !== null) {
                $layouts[$key][$index] = $block;
            }
        }
        if (count($layouts) < 2) {
            return null;
        }

        $best = null;
        $score = [0, 0];
        foreach (self::examples() as $example) {
            $shared = $topics = [];
            $first = null;
            foreach ($example['blocks'] as $sample) {
                $key = self::layout($sample);
                if ($key === null || !isset($layouts[$key])) {
                    continue;
                }
                $shared[$key] = true;
                foreach ($layouts[$key] as $index => $block) {
                    $topic = self::topic($block, $sample);
                    if ($topic !== null) {
                        $topics[$topic] = true;
                        $first = min($index, $first ?? $index);
                    }
                }
            }
            if (count($shared) < 2) {
                continue;
            }
            $search = null;
            foreach (['title', 'description'] as $field) {
                $value = $example['seo_' . $field];
                if ($value !== '' && ($page['seo_' . $field] ?? null) === $value) {
                    $search = $field;
                    break;
                }
            }
            if ($topics === [] && $search === null) {
                continue;
            }
            // Prefer more matching copy, then more matching layouts.
            $weight = [count($topics), count($shared)];
            if ($weight > $score) {
                $score = $weight;
                $best = ['example' => $example, 'first' => $first ?? 0,
                    'topics' => array_keys($topics), 'search' => $search];
            } elseif ($weight === $score) {
                // Two equally plausible sets cannot safely identify a source.
                $best = null;
            }
        }

        return $best;
    }

    /** @param array<mixed> $block */
    private static function layout(array $block): ?string
    {
        if (!is_string($block['type'] ?? null) || !is_array($block['style'] ?? null)
            || !is_string($block['style']['layout'] ?? null)) {
            return null;
        }
        $name = $block['style']['layout'];
        return $name !== '' && $name !== 'default' ? $block['type'] . '/' . $name : null;
    }

    /**
     * Avoid common action labels, image metadata and generic section titles.
     * Repeated items can change position without changing their meaning.
     *
     * @param array<mixed> $block
     * @param array<mixed> $sample
     */
    private static function topic(array $block, array $sample): ?string
    {
        $type = is_string($sample['type'] ?? null) ? $sample['type'] : '';
        $fields = match ($type) {
            'hero' => ['heading' => 'headline', 'body' => 'introduction', 'subheading' => 'introduction'],
            'content' => ['body' => 'page copy'],
            'cta' => ['body' => 'call to action'],
            'form' => ['success_message' => 'form confirmation', 'intro' => 'form instructions'],
            default => [],
        };
        foreach ($fields as $field => $label) {
            if (is_string($sample[$field] ?? null) && $sample[$field] !== ''
                && ($block[$field] ?? null) === $sample[$field]) {
                return $label;
            }
        }

        [$list, $column, $label] = match ($type) {
            'features' => ['items', null, 'highlights'],
            'process' => ['steps', 'body', 'steps'],
            'cards' => ['items', 'body', 'card descriptions'],
            'faq' => ['entries', 'answer', 'FAQ answers'],
            'facts' => ['facts', 'value', 'key facts'],
            'pricing' => ['plans', 'price', 'prices'],
            default => [null, null, null],
        };
        if ($list === null || !is_array($block[$list] ?? null) || !is_array($sample[$list] ?? null)) {
            return null;
        }
        $values = array_column($block[$list], $column);
        /** @var mixed $text */
        foreach (array_column($sample[$list], $column) as $text) {
            if (is_string($text) && $text !== '' && in_array($text, $values, true)) {
                return $label;
            }
        }
        return null;
    }

    /** @return list<Example> */
    private static function examples(): array
    {
        /** @var list<Example>|null $examples */
        static $examples = null;
        if ($examples === null) {
            $examples = [];
            // Pure catalog definitions, never the installer or a database lookup.
            foreach (BuilderInsidePages::DESIGNS as $key => $design) {
                $examples[] = [
                    'source' => ($design['studio'] ?? 'Garden studio') . ' · ' . $design['title'],
                    'blocks' => BuilderInsidePages::blocks($key),
                    'seo_title' => '', 'seo_description' => '',
                ];
            }
            foreach (BuilderStarterLibrary::definitions() as $design) {
                /** @var list<array{title:string,seo_title:string,seo_description:string,content:array{sections:list<array<mixed>>}}> $pages */
                $pages = json_decode($design['template_pages_json'], true, flags: JSON_THROW_ON_ERROR);
                foreach ($pages as $page) {
                    $examples[] = [
                        'source' => $design['name'] . ' · ' . $page['title'],
                        'blocks' => $page['content']['sections'],
                        'seo_title' => $page['seo_title'], 'seo_description' => $page['seo_description'],
                    ];
                }
            }
        }

        return $examples;
    }
}
