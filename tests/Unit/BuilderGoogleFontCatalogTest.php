<?php
declare(strict_types=1);

use App\Services\BuilderGoogleFontCatalog as Catalog;

require_once dirname(__DIR__, 2) . '/src/Services/BuilderGoogleFontCatalog.php';

function expectFontCatalog(bool $ok, string $reason): void
{
    if (!$ok) throw new RuntimeException($reason);
}

$all = Catalog::search(limit: 1000);
expectFontCatalog($all['total'] === 1961, 'No family may be omitted from the snapshot.');
expectFontCatalog(count($all['items']) === 100, 'The library must cap result pages.');
$first = Catalog::search(limit: 4);
$rest = Catalog::search(offset: 4, limit: 4);
expectFontCatalog(array_keys($first['items'] + $rest['items']) === array_slice(array_keys($all['items']), 0, 8), 'Page boundaries must be stable.');
expectFontCatalog(Catalog::search(offset: 1962)['items'] === [], 'Out-of-range pages must be empty.');

foreach (['open-sans' => 'Open Sans', 'noto-sans-jp' => 'Noto Sans JP', 'noto-naskh-arabic' => 'Noto Naskh Arabic', 'noto-sans-devanagari' => 'Noto Sans Devanagari'] as $id => $label) {
    expectFontCatalog((Catalog::find($id)[0] ?? null) === $label, 'Missing family: ' . $id);
}
expectFontCatalog(isset(Catalog::search('  NoTo SaNS jP ')['items']['noto-sans-jp']), 'Search must be case insensitive.');
expectFontCatalog(Catalog::search('Open Sans', 'serif')['total'] === 0, 'Search must honor its category.');
expectFontCatalog(Catalog::search(category: 'bogus')['total'] === 0, 'Unknown categories must produce no results.');
expectFontCatalog(Catalog::find('bad";style') === null, 'Unknown values must never be accepted.');
echo "Builder Google Fonts catalog: 1,961 families verified.\n";
