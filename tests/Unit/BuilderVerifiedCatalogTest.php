<?php

declare(strict_types=1);

use App\Services\BuilderAuthoredCatalog;
use App\Services\BuilderCompositionCatalog;

$readVerifiedCatalogJson = static function (string $path): array {
    $bytes = file_get_contents(dirname(__DIR__, 2) . '/' . $path);
    if ($bytes === false) throw new RuntimeException('Missing catalog evidence: ' . $path);
    $data = json_decode($bytes, true, 32, JSON_THROW_ON_ERROR);
    if (!is_array($data)) throw new RuntimeException('Invalid catalog evidence: ' . $path);
    return $data;
};

// Object key order is not a seed contract; list order and scalar types are.
$canonicalizeVerifiedSeed = static function (mixed $value) use (&$canonicalizeVerifiedSeed): mixed {
    if (!is_array($value)) return $value;
    $value = array_map($canonicalizeVerifiedSeed, $value);
    if (!array_is_list($value)) ksort($value);
    return $value;
};

return [
    'Every counted Builder design resolves to its real authored source and active picker identity' => static function () use ($readVerifiedCatalogJson, $canonicalizeVerifiedSeed): void {
        $inventory = $readVerifiedCatalogJson('docs/builder-section-contributions/verified-catalog.json');
        $authored = BuilderAuthoredCatalog::snapshot();
        $authoredById = array_column($authored, null, 'id');
        test_assert_same(count($authored), count($authoredById), 'The authored picker must not shadow duplicate IDs.');
        $compositions = BuilderCompositionCatalog::snapshot();
        $compositionsById = array_column($compositions['designs'], null, 'id');
        test_assert_same(count($compositions['designs']), count($compositionsById), 'The compiled compositions must have unique IDs.');
        $seen = [];
        foreach ($inventory['designs'] as $entry) {
            $id = $entry['id'];
            test_assert_same(false, isset($seen[$id]), 'Counted twice: ' . $id);
            $seen[$id] = true;
            $source = $entry['source'];
            test_assert_same(1, preg_match('#^config/builder-(?:contributions|hero-contributions|section-contributions|media-contributions|curated-contributions)/[a-z0-9-]+\.json$#D', $source), 'Only real contribution sources can count.');
            $book = $readVerifiedCatalogJson($source);
            $matches = array_values(array_filter($book['designs'], static fn (array $design): bool => $design['id'] === $id));
            test_assert_same(1, count($matches), 'Counted ID must occur exactly once in its declared source: ' . $id);
            $original = $matches[0];
            if ($entry['kind'] === 'authored-composition') {
                test_assert_same(false, isset($authoredById[$id]), 'A replacement must not silently shadow the counted original: ' . $id);
                test_assert_same(true, isset($compositionsById[$id]), 'Counted composition is missing from the compiled picker: ' . $id);
                $active = $compositionsById[$id];
                test_assert_same($original['rows'], $active['rows'], 'Source and compiled structure differ: ' . $id);
                test_assert_same($book['kits'][$original['kit']], $compositions['kits'][$active['kit']], 'Source and compiled sample differ: ' . $id);
                test_assert_same(true, BuilderCompositionCatalog::supports($id, $book['kits'][$original['kit']][3]));
            } else {
                test_assert_same(true, isset($authoredById[$id]), 'Counted design is absent from the active picker: ' . $id);
                $content = $original['content'];
                // Authored forms normalize their legacy layout field at registration.
                if ($content['type'] === 'form') $content['layout'] = $id;
                test_assert_same($canonicalizeVerifiedSeed($content), $canonicalizeVerifiedSeed($authoredById[$id]['content']), 'Counted source and active editable seed differ: ' . $id);
                test_assert_same($entry['type'], $content['type']);
                test_assert_same($entry['kind'] === 'hero', $content['type'] === 'hero');
            }
        }
        test_assert_same($inventory['verifiedDesigns'], count($seen));
        test_assert_same(1000, $inventory['target']);
        test_assert_same($inventory['target'] - count($seen), $inventory['remaining']);
    },
    'Builder accepted counts agree across audits and exclude held or rejected compatibility layouts' => static function () use ($readVerifiedCatalogJson): void {
        $inventory = $readVerifiedCatalogJson('docs/builder-section-contributions/verified-catalog.json');
        $audit = $readVerifiedCatalogJson('docs/builder-section-contributions/catalog-audit.json');
        $legacy = $readVerifiedCatalogJson('docs/builder-section-contributions/legacy-originality-audit.json');
        $heroes = $readVerifiedCatalogJson('docs/builder-hero-contributions/catalog-audit.json');
        $kinds = array_count_values(array_column($inventory['designs'], 'kind'));
        $allowed = ['authored-composition', 'hero', 'qualified-existing-id', 'typed-section'];
        $actual = array_keys($kinds);
        sort($actual);
        test_assert_same($allowed, $actual, 'Unreviewed inventory kinds must not silently increase the count.');
        test_assert_same($inventory['verifiedDesigns'], $audit['acceptedFloor']);
        test_assert_same($inventory['remaining'], $audit['remainingTo1000']);
        $runtime = BuilderAuthoredCatalog::snapshot();
        test_assert_same(count($runtime), $audit['registryDefinitions']);
        $types = array_count_values(array_map(static fn (array $design): string => $design['content']['type'], $runtime));
        ksort($types);
        test_assert_same($types, $audit['definitionsByType']);
        test_assert_same($kinds['authored-composition'], $audit['verifiedPriorCompositions']);
        test_assert_same($kinds['typed-section'], $audit['verifiedOriginalSectionDesigns']);
        test_assert_same($kinds['qualified-existing-id'], $audit['verifiedExistingIds']);
        test_assert_same($kinds['hero'], $audit['verifiedHeroes']);
        test_assert_same($kinds['hero'], $heroes['verifiedHeroDesigns']);
        test_assert_same($inventory['verifiedDesigns'], $heroes['currentVerifiedCatalog']);
        test_assert_same($inventory['remaining'], $heroes['remainingTo1000']);
        $accepted = array_column($inventory['designs'], 'id');
        foreach ($inventory['unapprovedPrototypeIds'] ?? [] as $id) {
            test_assert_same(false, in_array($id, $accepted, true), 'Visual-review prototype counted before acceptance: ' . $id);
        }
        $qualityApproved = $inventory['qualityApprovedIds'] ?? [];
        test_assert_same(count($qualityApproved), count(array_unique($qualityApproved)), 'Visual approval IDs must be unique.');
        foreach ($qualityApproved as $id) test_assert_same(true, in_array($id, $accepted, true), 'Visually approved ID must have technical acceptance: ' . $id);
        if ($qualityApproved !== []) {
            test_assert_same(count($qualityApproved), $inventory['qualityApprovedDesigns']);
            test_assert_same($inventory['target'] - count($qualityApproved), $inventory['qualityRemaining']);
            test_assert_same($qualityApproved, $audit['qualityApprovedIds']);
            test_assert_same($qualityApproved, $heroes['qualityApprovedIds']);
        }
        foreach (array_merge($legacy['excludedFromCount'], $legacy['unresolvedExcludedFromCount']) as $id) {
            test_assert_same(false, in_array($id, $accepted, true), 'Held or rejected layout counted: ' . $id);
        }
        $named = array_column(array_values(array_filter($inventory['designs'], static fn (array $entry): bool => $entry['kind'] === 'qualified-existing-id')), 'id');
        sort($named);
        $qualified = $legacy['qualifiedExistingIds'];
        sort($qualified);
        test_assert_same($qualified, $named);
    },
];
