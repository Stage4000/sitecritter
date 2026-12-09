<?php

declare(strict_types=1);

use App\Services\HtmlImportArchive;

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
    test_assert_same(['../products.html', '/about', '/'], HtmlImportArchive::linkReviewSamples(
        '<a href="../products.html?discard=secret#caption">Products</a><a href="/about#team">About</a><a href="/">Home</a>' .
        '<a href="https://example.com">External</a><a href="//example.com">External</a><a href="javascript:ignored">Excluded</a>', 4
    ));
};

return $tests;
