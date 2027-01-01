<?php

declare(strict_types=1);

namespace App\Services;

use App\Services\BuilderHeroStyles\CampaignHeroes;
use App\Services\BuilderHeroStyles\HeroCampaignArtDirection;
use App\Services\BuilderHeroStyles\EditorialHeaders;
use App\Services\BuilderHeroStyles\MediaHeroes;
use App\Services\BuilderHeroStyles\HeroSceneExpansion;
use App\Services\BuilderHeroStyles\HeroDecisionScenes;
use App\Services\BuilderHeroStyles\HeroOpenings;
use App\Services\BuilderHeroStyles\HeroEntryways;
use App\Services\BuilderHeroStyles\HeroReadingJoins;
use App\Services\BuilderHeroStyles\HeroProposalStatement;
use App\Services\BuilderHeroStyles\CoverageHeroes;
use App\Services\BuilderHeroStyles\HeroVisualDirectionReview;
use App\Services\BuilderHeroStyles\HospitalityHeroPolish;
use App\Services\BuilderHeroStyles\HeroEnquiryPerspectives;
use App\Services\BuilderHeroStyles\HeroVisitorEditions;
use LogicException;

/** Authored hero definitions. Industry labels are search metadata, never access rules.
 * @phpstan-type HeroDesign array{id:string,name:string,industry:string,description:string,task:string,hierarchy:string,content:array<string,mixed>,preview_rows?:list<list<int>>}
 */
final class BuilderHeroCatalog
{
    /** @var list<HeroDesign>|null */
    private static ?array $snapshot = null;

    /** @return list<HeroDesign> */
    public static function snapshot(): array
    {
        if (self::$snapshot !== null) return self::$snapshot;
        $files = glob(dirname(__DIR__, 2) . '/config/builder-hero-contributions/*.json') ?: [];
        sort($files, SORT_STRING);
        $designs = [];
        $seen = [];
        foreach ($files as $file) {
            $bytes = file_get_contents($file);
            if ($bytes === false) throw new LogicException('Hero source is unavailable.');
            $book = json_decode($bytes, true, 32, JSON_THROW_ON_ERROR);
            if (!is_array($book) || ($book['version'] ?? null) !== 1 || !is_array($book['designs'] ?? null)) {
                throw new LogicException('Unsupported hero source.');
            }
            foreach ($book['designs'] as $design) {
                if (!is_array($design)) throw new LogicException('Invalid hero definition.');
                self::validate($design);
                $id = $design['id'];
                if (isset($seen[$id])) throw new LogicException('Duplicate hero identity.');
                $seen[$id] = true;
                $designs[] = $design;
            }
        }
        return self::$snapshot = $designs;
    }

    /** @param array<mixed> $design
     * @phpstan-assert HeroDesign $design
     */
    private static function validate(array $design): void
    {
        foreach (['id','name','industry','description','task','hierarchy'] as $field) {
            if (!is_string($design[$field] ?? null) || trim($design[$field]) === '') {
                throw new LogicException('Hero metadata must describe a complete authored design.');
            }
        }
        if (preg_match('/^hero-[a-z][a-z0-9-]{2,63}$/D', (string) $design['id']) !== 1) throw new LogicException('Unstable hero identity.');
        $diagram = $design['preview_rows'] ?? null;
        if (!is_array($diagram) || !array_is_list($diagram) || count($diagram) < 1 || count($diagram) > 3) throw new LogicException('Hero preview must show its authored hierarchy.');
        foreach ($diagram as $row) {
            if (!is_array($row) || !array_is_list($row) || $row === [] || count($row) > 4) throw new LogicException('Invalid hero preview row.');
            foreach ($row as $span) if (!is_int($span) || $span < 1 || $span > 12) throw new LogicException('Invalid hero preview fraction.');
            if (array_sum($row) !== 12) throw new LogicException('Hero preview row must fill the grid.');
        }
        $block = $design['content'] ?? null;
        if (!is_array($block) || ($block['type'] ?? null) !== 'hero') throw new LogicException('Expected a typed hero block.');
        foreach (['heading'=>300,'subheading'=>220,'body'=>5000] as $field=>$limit) {
            $value = $block[$field] ?? null;
            if (!is_string($value) || trim($value) === '' || strlen($value) > $limit) throw new LogicException('Incomplete or oversized hero copy.');
        }
        // Starters may use only the integrity-pinned public illustration set.
        // Customer uploads and external URLs are never admitted by source metadata.
        $image = $block['image_url'] ?? null;
        $alternative = $block['image_alt'] ?? null;
        if (!is_string($image) || !is_string($alternative) || strlen($alternative) > 400
            || ($image !== '' && (!BuilderLibraryMedia::supports($image) || trim($alternative) === ''))
            || ($image === '' && $alternative !== '')) throw new LogicException('Hero starters require approved media and a complete alternative.');
        $button = $block['button'] ?? null;
        if (!is_array($button) || !is_string($button['label'] ?? null) || trim($button['label']) === '' || strlen($button['label']) > 26
            || !is_string($button['url'] ?? null) || !str_starts_with($button['url'], '/') || str_starts_with($button['url'], '//')
            || preg_match('/[\x00-\x20\x7f\\\\]/', $button['url']) === 1) throw new LogicException('Hero action must use an editable site path.');
        $style = $block['style'] ?? null;
        if (!is_array($style) || ($style['layout'] ?? null) !== $design['id']
            || !in_array($style['tone'] ?? null, ['light','tint','dark'], true)
            || !in_array($style['spacing'] ?? null, ['normal','compact','roomy'], true)) throw new LogicException('Unregistered hero style.');
    }

    public static function supports(mixed $id, ?string $type = null): bool
    {
        if (!is_string($id) || !str_starts_with($id, 'hero-') || ($type !== null && $type !== 'hero')) return false;
        foreach (self::snapshot() as $design) if ($design['id'] === $id) return true;
        return false;
    }

    /** Apply local Bootstrap primitives without changing the hero's editable DOM or reading order. */
    public static function decorate(string $html, mixed $id): string
    {
        if (!self::supports($id) || $html === '') return $html;
        $html = preg_replace('/class="shell"/', 'class="shell row g-3" data-builder-bootstrap-grid="" data-builder-hero-design=""', $html, 1) ?? $html;
        $html = str_replace('class="builder-block-copy"', 'class="builder-block-copy col-md-7"', $html);
        return str_replace('class="hero-image"', 'class="hero-image col-md-5"', $html);
    }

    /**
     * Keep each provider intact and in cascade order. Some layouts have
     * multiple providers. EditorialHeaders also owns shared illustration
     * rules. Keep the complete sheet for the interactive canvas and fall
     * back to it if a future layout has no recognized selector.
     *
     * @param list<string> $layouts
     */
    public static function css(array $layouts = []): string
    {
        $shared = EditorialHeaders::css();
        $families = [
            MediaHeroes::css(), CampaignHeroes::css(), HeroCampaignArtDirection::css(),
            HeroSceneExpansion::css(), HeroDecisionScenes::css(), HeroOpenings::css(),
            HeroEntryways::css(), HeroReadingJoins::css(), HeroProposalStatement::css(),
            CoverageHeroes::css(), HeroVisualDirectionReview::css(), HospitalityHeroPolish::css(),
            HeroEnquiryPerspectives::css(), HeroVisitorEditions::css(),
        ];
        if (!$layouts) return $shared . implode('', $families);

        $wanted = [];
        foreach (array_unique($layouts) as $layout) {
            $selector = '[data-layout="' . $layout . '"]';
            $found = str_contains($shared, $selector);
            foreach ($families as $index => $sheet) {
                if (str_contains($sheet, $selector)) {
                    $wanted[$index] = true;
                    $found = true;
                }
            }
            if (!$found) return $shared . implode('', $families);
        }
        return $shared . implode('', array_intersect_key($families, $wanted));
    }
}
