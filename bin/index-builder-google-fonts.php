<?php
declare(strict_types=1);

$args = $_SERVER['argv'] ?? [];
if (PHP_SAPI !== 'cli' || !is_array($args) || count($args) !== 2 || !is_string($args[1] ?? null)) {
    if (PHP_SAPI === 'cli') fwrite(STDERR, "Usage: php bin/index-builder-google-fonts.php PRIVATE_PACKAGE_ROOT\n");
    exit(2);
}
require dirname(__DIR__) . '/bootstrap/app.php';

use App\Services\BuilderGoogleFontAvailability;
use App\Services\BuilderGoogleFontCatalog;
use App\Services\BuilderInstalledGoogleFonts;

$root = rtrim($args[1], '/');
if (realpath($root) !== $root || !is_dir($root)) {
    fwrite(STDERR, "Provide a canonical local package directory.\n");
    exit(2);
}
$reader = new BuilderInstalledGoogleFonts($root);
$ids = [];
$invalid = 0;
foreach (scandir($root) ?: [] as $id) {
    if (BuilderGoogleFontCatalog::find($id) === null) continue;
    try {
        if ($reader->load($id) !== null) $ids[] = $id;
    } catch (RuntimeException) {
        fwrite(STDERR, "Skipped package with unverified assets: $id\n");
        ++$invalid;
    }
}
sort($ids, SORT_STRING);
$content = json_encode(['version' => 1, 'families' => $ids], JSON_THROW_ON_ERROR) . "\n";
$temp = tempnam($root, '.font-index-');
if ($temp === false || dirname($temp) !== $root) {
    if ($temp !== false) unlink($temp);
    fwrite(STDERR, "Cannot stage font index in package root.\n");
    exit(1);
}
try {
    if (file_put_contents($temp, $content) !== strlen($content)
        || !chmod($temp, 0644) || !rename($temp, $root . '/' . BuilderGoogleFontAvailability::FILE)) {
        throw new RuntimeException("Cannot publish font index.");
    }
} finally {
    if (is_file($temp)) unlink($temp);
}
printf("Indexed %d verified packages (%d failed verification).\n", count($ids), $invalid);
