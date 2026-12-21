<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Compare final, asset-rewritten release files, including pages whose draft
 * revisions didn't change. Keep only page IDs, area keys and section numbers.
 * No selected HTML, old copy, hashes of page fragments or media reach preview.
 */
final class BuilderReleaseImpact
{
    public const AREAS = [
        'new' => 'New page',
        'details' => 'Page details',
        'icon' => 'Site icon',
        'styles' => 'Styles',
        'header' => 'Header and menu',
        'content' => 'Page sections',
        'footer' => 'Footer',
        'extras' => 'Site tools',
        'page' => 'Page output',
    ];

    /**
     * @param array<int,non-empty-list<string>> $pages
     * @param array<int,non-empty-list<int>> $sections One-based positions in the new output.
     */
    private function __construct(
        public readonly string $comparison,
        public readonly array $pages,
        private readonly array $sections,
    ) {}

    /**
     * Both artifacts have already passed the publication service's checks.
     * Match by page ID, never by title, sort order or a reused path.
     *
     * @param array<int,string> $selectedHtml Verified HTML indexed by page ID.
     * @param array{id:string,manifestJson:string,files:array<string,string>} $candidate
     */
    public static function compare(string $selectedId, array $selectedHtml, array $candidate): self
    {
        /** @var array{pages:list<array{page_id:int,path:string}>} $manifest */
        $manifest = json_decode($candidate['manifestJson'], true, 512, JSON_THROW_ON_ERROR);
        $pages = $sections = [];
        foreach ($manifest['pages'] as $binding) {
            $id = $binding['page_id'];
            if (!isset($selectedHtml[$id])) {
                $pages[$id] = ['new'];
                continue;
            }
            $before = $selectedHtml[$id];
            $file = $binding['path'] === '/' ? 'index.html' : ltrim($binding['path'], '/') . '/index.html';
            $after = $candidate['files'][$file];
            if ($before !== $after) {
                [$pages[$id], $positions] = self::areas($before, $after);
                if ($positions !== []) {
                    $sections[$id] = $positions;
                }
            }
        }

        // A rollback can change the comparison while leaving the candidate intact.
        return new self(hash('sha256', $selectedId . "\0" . $candidate['id']), $pages, $sections);
    }

    /** @return list<array{area:string,label:string,section:?int}> */
    public function steps(int $page): array
    {
        $steps = [];
        foreach ($this->pages[$page] ?? [] as $area) {
            if ($area === 'content' && isset($this->sections[$page])) {
                foreach ($this->sections[$page] as $position) {
                    $steps[] = ['area' => $area, 'label' => 'Section ' . $position, 'section' => $position];
                }
            } else {
                $steps[] = ['area' => $area, 'label' => self::AREAS[$area], 'section' => null];
            }
        }
        return $steps;
    }

    /** @return array{non-empty-list<string>,list<int>} */
    private static function areas(string $before, string $after): array
    {
        $old = self::regions($before);
        $new = self::regions($after);
        if ($old === null || $new === null) {
            return [['page'], []];
        }
        $changed = [];
        foreach ($new as $area => $bytes) {
            if ($old[$area] !== $bytes) {
                $changed[] = $area;
            }
        }
        $positions = $old['content'] === $new['content'] ? [] : self::changedSections($old['content'], $new['content']);
        return [$changed ?: ['page'], $positions];
    }

    /**
     * Only target numbered sections when both pages have the same rendered
     * block boundaries. Insertions, removals, a changed page heading or a
     * legacy page fall back to the main landmark. Draft-only blocks are
     * already absent. No connection to the editor's private indexes is needed.
     *
     * @return list<int>
     */
    private static function changedSections(string $before, string $after): array
    {
        $marker = '<section data-builder-block ';
        $old = explode($marker, $before, BuilderBlockStack::MAX_BLOCKS + 2);
        $new = explode($marker, $after, BuilderBlockStack::MAX_BLOCKS + 2);
        if (count($new) !== count($old) || count($new) > BuilderBlockStack::MAX_BLOCKS + 1 || $old[0] !== $new[0]) {
            return [];
        }
        $positions = [];
        foreach ($new as $index => $block) {
            if ($old[$index] !== $block) {
                $positions[] = $index;
            }
        }
        return $positions;
    }

    /**
     * The renderer emits a single stylesheet and main landmark. Only use
     * those boundaries for hints. Older or unfamiliar documents still get
     * the exact whole-file comparison above. Never execute or load the HTML.
     *
     * @return array<string,string>|null
     */
    private static function regions(string $html): ?array
    {
        $offset = 0;
        $parts = [];
        foreach (['<style>', '</style>', '</head>', '<main>', '</main>', '</body>'] as $marker) {
            $end = strpos($html, $marker, $offset);
            if ($end === false || substr_count($html, $marker) !== 1) {
                return null;
            }
            $parts[] = substr($html, $offset, $end - $offset);
            $offset = $end + strlen($marker);
        }
        [$head, $styles, $meta, $bodyStart, $content, $rest] = $parts;
        // Isolate the renderer's single-line icon, including its newline so
        // adding or removing it alone doesn't imply search details changed.
        $icon = '';
        if (preg_match('~\n    <link rel="icon" type="image/(?:png|svg\+xml)" sizes="(?:any|64x64)" href="data:image/(?:png|svg\+xml);base64,[a-zA-Z0-9+/]+=*">~', $head, $match)) {
            $icon = $match[0];
            $head = str_replace($icon, '', $head);
        }
        // The body carries site typography, before the actual header.
        $tagEnd = strpos($bodyStart, '>');
        if ($tagEnd === false || !str_starts_with(ltrim($bodyStart), '<body')) {
            return null;
        }
        $body = substr($bodyStart, 0, $tagEnd + 1);
        $header = substr($bodyStart, $tagEnd + 1);
        $footer = strpos($rest, '</footer>');
        $footerEnd = $footer === false ? 0 : $footer + strlen('</footer>');
        return [
            'details' => $head . $meta,
            'icon' => $icon,
            'styles' => $styles . $body,
            'header' => $header,
            'content' => $content,
            'footer' => trim(substr($rest, 0, $footerEnd)),
            'extras' => trim(substr($rest, $footerEnd)),
        ];
    }
}
