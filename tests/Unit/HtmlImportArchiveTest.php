<?php

declare(strict_types=1);

use App\Services\HtmlImportArchive;
use App\Services\HtmlImportLinkRoutes;

require_once dirname(__DIR__) . '/bootstrap.php';

/** @param array<string,string> $files */
function inspectHtmlImportFixture(array $files): array
{
    $path = tempnam(sys_get_temp_dir(), 'sc-html-archive-fixture-');
    test_assert_true(is_string($path));
    $zip = new ZipArchive();
    try {
        test_assert_same(true, $zip->open($path, ZipArchive::OVERWRITE));
        foreach ($files as $name => $content) {
            test_assert_same(true, $zip->addFromString($name, $content));
        }
        test_assert_true($zip->close());
        test_assert_same(true, $zip->open($path));
        try {
            return HtmlImportArchive::inspect($zip);
        } finally {
            $zip->close();
        }
    } finally {
        unlink($path);
    }
}

$tests['HTML ZIP maps nested index pages without confusing them with the real homepage'] = function (): void {
    $result = inspectHtmlImportFixture([
        'Export Folder/services/index.html' => 'services',
        'Export Folder/services/gallery.html' => 'gallery',
        'Export Folder/about/index.htm' => 'about',
        'Export Folder/index.HTML' => 'home',
        'metadata.json' => '{}',
        'source/photos/portrait.jpg' => 'not a page',
    ]);
    test_assert_same(['/services', '/services/gallery', '/about', '/'], $result['routes']);
    test_assert_same(['html', 'html', 'htm', 'html', 'json'], array_column($result['entries'], 'extension'));
};

$tests['HTML ZIP refuses ambiguous homepage, duplicate normalized routes and unsafe paths'] = function (): void {
    foreach ([
        ['about.html' => 'no homepage'],
        ['index.html' => '1', 'INDEX.htm' => '2'],
        ['index.html' => '1', 'team.html' => '2', 'team/index.html' => '3'],
        ['index.html' => '1', '../outside.jpg' => 'ignored type but unsafe'],
        ['index.html' => '1', 'folder\\outside.html' => 'unsafe'],
        ['index.html' => '1', '/outside.html' => 'unsafe'],
        ['index.html' => '1', 'https://somehost.example/page.html' => 'unsafe'],
        ['index.html' => '1', 'team//about.html' => 'unsafe'],
        ['index.html' => '1', 'existing_file.html' => 'not a safe native route'],
        ['index.html' => '1', '/ghost.jpg' => 'unsafe'],
    ] as $files) {
        try {
            inspectHtmlImportFixture($files);
        } catch (RuntimeException) {
            continue;
        }
        throw new LogicException('Expected archive rejection: ' . implode(', ', array_keys($files)));
    }
};

$tests['HTML ZIP applies decompressed page and archive caps and excludes link query strings'] = function (): void {
    test_assert_throws(static fn (): array => inspectHtmlImportFixture(['index.html' => str_repeat('x', 1048577)]), RuntimeException::class);
    test_assert_throws(static fn (): array => inspectHtmlImportFixture(['index.html' => 'required root'] + array_fill_keys(
        array_map(static fn (int $n): string => 'p' . $n . '.html', range(1, 100)), 'x'
    )), RuntimeException::class);
};

$tests['HTML ZIP reconciliation only selects exact known pages and never falls through unsafe links'] = function (): void {
    $paths = new HtmlImportLinkRoutes(
        [0 => 'Folder/index.HTML', 2 => 'Folder/services/index.html', 3 => 'Folder/services/gallery.htm', 4 => 'Folder/about.html'],
        [0 => '/', 2 => '/services', 3 => '/services/gallery', 4 => '/about']
    );
    test_assert_same('/services', $paths->target('Folder/index.HTML', 'services/'));
    test_assert_same('/services/gallery', $paths->target('Folder/services/index.html', './gallery.htm'));
    test_assert_same('/about', $paths->target('Folder/services/index.html', '../about.html'));
    test_assert_same('/', $paths->target('Folder/services/index.html', '..'));
    test_assert_same('/about', $paths->target('Folder/index.HTML', '/about'));
    foreach (['//elsewhere.test/about', '../about.html', 'services//', '#heading', 'about.html?private=1',
        'https://example.test/about.html', '%2e%2e/about.html', 'About.html', 'services/gallery.html',
        'services/gallery.htm#missing-anchor', 'mailto:contact@example.test', 'javascript:focus'] as $href) {
        test_assert_same(null, $paths->target('Folder/index.HTML', $href), 'Unexpected inferred match for ' . $href);
    }

    $review = HtmlImportArchive::editablePage(
        '<a href="missing.html?discard=secret#caption">Missing</a><a href="services/">Read &amp; compare</a>' .
        '<a href="/about#team">About</a><a href="//example.com">External</a><a href="javascript:ignored">Excluded</a>' .
        '<a href="/about">Other local link</a>',
        $paths, 'Folder/index.HTML', '/', 8
    );
    test_assert_same(['text' => 'MissingRead & compareAboutExternalExcludedOther local link', 'button' => ['label' => 'Read & compare', 'url' => '/services'], 'review' => ['missing.html', '/about']], $review);
    $externalBase = '<html><head><base href="https://elsewhere.test/"></head><body><a href="services/">Do not resolve</a></body></html>';
    test_assert_same(['text' => 'Do not resolve', 'button' => null, 'review' => ['services/']],
        HtmlImportArchive::editablePage($externalBase, $paths, 'Folder/index.HTML', '/', 8));
    test_assert_same(['text' => 'SelfRead more', 'button' => ['label' => 'Read more', 'url' => '/services'], 'review' => []],
        HtmlImportArchive::editablePage('<a href="/">Self</a><a href="/services">Read more</a>', $paths, 'Folder/index.HTML', '/', 0));
};

$tests['HTML ZIP copy preserves paragraph boundaries and decodes page text only once'] = function (): void {
    $routes = new HtmlImportLinkRoutes([0 => 'index.html'], [0 => '/']);
    $source = '<html><head><title>Separate page title</title></head><body><h1>Résumé</h1>'
        . '<p>Use &lt;example&gt; and &amp;lt; as written.</p><p>First <strong>useful</strong> line<br>Second line.</p>'
        . '<ul><li>1 &amp; 2</li><li>0</li></ul><!-- editorial note -->'
        . '<script>Script text</script><style>Style text</style><form>Form label</form><p hidden>Hidden copy</p>'
        . '<p><span>un</span><em>broken</em></p></body></html>';
    $page = HtmlImportArchive::editablePage($source, $routes, 'index.html', '/', 0);
    test_assert_same("Résumé\n\nUse <example> and &lt; as written.\n\nFirst useful line\n\nSecond line.\n\n1 & 2\n\n0\n\nunbroken", $page['text']);
    test_assert_same(null, $page['button']);
};

return $tests;
