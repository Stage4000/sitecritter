<?php

declare(strict_types=1);

use App\Services\BuilderGoogleFontCatalog as Catalog;

require_once dirname(__DIR__) . '/bootstrap.php';

$verifyCatalog = static function (): void {
    $all = Catalog::search(limit: 1000);
    test_assert_same(1961, $all['total'], 'No family may be omitted from the snapshot.');
    test_assert_same(100, count($all['items']), 'The library must cap result pages.');
    $first = Catalog::search(limit: 4);
    $rest = Catalog::search(offset: 4, limit: 4);
    test_assert_same(array_slice(array_keys($all['items']), 0, 8), array_keys($first['items'] + $rest['items']), 'Page boundaries must be stable.');
    test_assert_same([], Catalog::search(offset: 1962)['items']);

    $families = [
        'open-sans' => 'Open Sans',
        'noto-sans-jp' => 'Noto Sans JP',
        'noto-naskh-arabic' => 'Noto Naskh Arabic',
        'noto-sans-devanagari' => 'Noto Sans Devanagari',
    ];
    foreach ($families as $id => $label) {
        test_assert_same($label, Catalog::find($id)[0] ?? null, 'Missing family: ' . $id);
    }
    test_assert_true(isset(Catalog::search('  NoTo SaNS jP ')['items']['noto-sans-jp']));
    test_assert_same(0, Catalog::search('Open Sans', 'serif')['total']);
    test_assert_same(0, Catalog::search(category: 'bogus')['total']);
    test_assert_same(null, Catalog::find('bad";style'));
};

// Keep the standalone snapshot check documented in docs/builder-google-fonts.md.
if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    $verifyCatalog();
    echo "Builder Google Fonts catalog: 1,961 families verified.\n";
}

return ['Builder font catalog includes the complete snapshot and stable filtered pages' => $verifyCatalog];
