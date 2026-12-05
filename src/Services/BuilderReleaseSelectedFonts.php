<?php

declare(strict_types=1);

namespace App\Services;

use RuntimeException;

/**
 * Apply locally installed faces only to typography roles emitted by the checked renderer.
 * @phpstan-type BuilderInstalledFont array{family_id:string,alias:string,faces:list<array{path:string,style:'normal'|'italic',weight_min:int|float,weight_max:int|float}>,files:array<string,string>}
 */
final class BuilderReleaseSelectedFonts
{
    /**
     * @param array<string,string> $familiesByRole Installed family slugs, from a trusted caller.
     */
    public function __construct(
        private readonly ?BuilderInstalledGoogleFonts $installed,
        private readonly array $familiesByRole,
    ) {}

    /**
     * @param array<string,string> $pages
     * @return array<string,string>
     */
    public function apply(array $pages, string $previewQuery = ''): array
    {
        $cache = [];
        $files = [];
        foreach ($pages as $path => $html) {
            $pages[$path] = $this->applyPage($html, $cache, $files, $previewQuery);
        }
        return $pages + $files;
    }

    /**
     * @param array<string, BuilderInstalledFont> $cache
     * @param array<string,string> $files
     */
    private function applyPage(string $html, array &$cache, array &$files, string $previewQuery): string
    {
        // BuilderTextTypography::attribute emits this exact canonical attribute. Markup in customer
        // text is HTML-escaped; matching only start tags excludes text containing a role name.
        preg_match_all('~<[a-z][a-z0-9-]*\b[^<>]*\sdata-text-style="([a-z]+)"~D', $html, $matches);
        $families = [];
        $variables = '';
        $faces = '';
        foreach (array_unique($matches[1]) as $role) {
            $familyId = $this->familiesByRole[$role] ?? '';
            if (!isset(BuilderTextTypography::ROLES[$role]) || $familyId === '') continue;
            if (!isset($families[$familyId])) {
                $family = $cache[$familyId] ?? $this->installed?->load($familyId);
                if ($family === null) throw new RuntimeException('A selected Builder font is not installed.');
                $cache[$familyId] = $family;
                $families[$familyId] = $family['alias'];
                $files += $family['files'];
                foreach ($family['faces'] as $face) {
                    $weight = self::weight($face['weight_min']);
                    if ($face['weight_min'] !== $face['weight_max']) $weight .= ' ' . self::weight($face['weight_max']);
                    $src = $previewQuery === '' ? '/' . $face['path'] : $previewQuery . basename($face['path']);
                    $faces .= '@font-face{font-family:' . $family['alias'] . ';src:url(' . $src
                        . ') format("woff2");font-style:' . $face['style'] . ';font-weight:' . $weight . ';font-display:swap}';
                }
            }
            $fallback = in_array($role, ['display', 'heading'], true) ? 'Georgia,serif' : 'system-ui,sans-serif';
            $variables .= '--sc-text-' . $role . '-family:' . $families[$familyId] . ',' . $fallback . ';';
        }
        if ($variables === '') return $html;
        $end = strpos($html, '</head>');
        if ($end === false) throw new RuntimeException('The checked Builder page is missing its document head.');
        return substr_replace($html, '<style>' . $faces . ':root{' . $variables . '}</style>', $end, 0);
    }

    private static function weight(int|float $weight): string
    {
        return rtrim(rtrim(number_format($weight, 4, '.', ''), '0'), '.');
    }
}
