<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Section choices belong to the same menu and the same page revisions as
 * ordinary links. Neither the URL nor the section heading comes from a POST.
 *
 * @phpstan-type SectionLink array{id:string,path:string,title:string,heading:string,kind:string}
 */
final class BuilderMenuSections
{
    public static function validId(string $id): bool
    {
        $parts = explode('#', $id, 2);
        return preg_match('/\A[1-9][0-9]{0,18}\z/D', $parts[0]) === 1
            && (!isset($parts[1]) || self::validFragment($parts[1]));
    }

    public static function validFragment(string $fragment): bool
    {
        return $fragment === 'contact' || BuilderBlockStack::sectionAnchor($fragment) !== null;
    }

    /**
     * Read all destinations in the editor. During rendering inspect only the
     * chosen ones, so a normal page-only menu never probes any blocks.
     *
     * @param array<mixed> $rows
     * @param list<string>|null $selected
     * @param callable(array<mixed>,array<mixed>):bool $renders
     * @return list<SectionLink>
     */
    public static function links(array $rows, ?array $selected, callable $renders): array
    {
        $wanted = [];
        foreach ($selected ?? [] as $id) {
            if (str_contains($id, '#')) $wanted[explode('#', $id, 2)[0]][$id] = true;
        }
        if ($selected !== null && !$wanted) return [];

        $result = [];
        foreach ($rows as $row) {
            if (!is_array($row) || (!is_int($row['id'] ?? null) && !is_string($row['id'] ?? null))) continue;
            $pageId = (string) $row['id'];
            if (($selected !== null && !isset($wanted[$pageId])) || !self::validId($pageId) || str_contains($pageId, '#')) {
                continue;
            }
            // Saved revisions must pass the same checks as the preview request.
            // Canvas and checked-release callers can pass already decoded blocks.
            $key = isset($row['published_content']) ? 'published_content' : 'current_content_json';
            /** @var mixed $source */
            $source = $row[$key] ?? null;
            try {
                $schema = is_string($source) ? BuilderPageHistory::schema($source) : $source;
            } catch (BuilderPageValidationException) {
                continue;
            }
            if (!is_array($schema)) continue;
            $row[$key] = $schema;
            $link = BuilderSiteHeader::links([$row])[0] ?? null;
            if ($link === null) continue;
            $blocks = BuilderBlockStack::stored($schema);
            if ($blocks === null || count($blocks) > BuilderBlockStack::MAX_BLOCKS) continue;

            $anchors = BuilderBlockStack::sectionAnchors($blocks);
            $forms = [];
            foreach ($blocks as $index => $block) {
                if (($block['type'] ?? null) === 'form' && ($block['enabled'] ?? null) === true
                    && ($block['draft_only'] ?? false) !== true) {
                    $forms[] = $index;
                }
            }
            if (count($forms) === 1) $anchors[$forms[0]] = 'contact';
            ksort($anchors);
            foreach ($anchors as $index => $anchor) {
                $id = $pageId . '#' . $anchor;
                if ($selected !== null && !isset($wanted[$pageId][$id])) continue;
                $block = $blocks[$index];
                if ($anchor !== 'contact' && !$renders($block, $row)) continue;
                $heading = is_string($block['heading'] ?? null)
                    ? trim(preg_replace('/\s+/u', ' ', $block['heading']) ?? '') : '';
                $suggestion = $anchor === 'contact' ? 'Contact' : BuilderPageDesigns::menuLabel($anchor);
                $fallback = $heading !== '' ? $heading : ucfirst(str_replace('-', ' ', substr($anchor, 8)));
                $result[] = [
                    'id' => $id,
                    'path' => rtrim($link['path'], '/') . '/#' . $anchor,
                    'kind' => (string) $block['type'],
                    'heading' => mb_substr($heading, 0, 160, 'UTF-8'),
                    'title' => $suggestion ?? mb_substr($fallback, 0, 48, 'UTF-8'),
                ];
            }
        }
        return $result;
    }
}
