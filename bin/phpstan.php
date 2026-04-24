<?php

declare(strict_types=1);

$rootPath = dirname(__DIR__);
$toolDir = $rootPath . '/storage/tools';
$pharPath = $toolDir . '/phpstan.phar';
$configPath = $rootPath . '/phpstan.neon.dist';
$overridePharPath = getenv('PHPSTAN_PHAR');
$tempPharPath = rtrim((string) getenv('TEMP'), '/\\') . DIRECTORY_SEPARATOR . 'phpstan.phar';

if (!is_dir($toolDir) && !mkdir($toolDir, 0775, true) && !is_dir($toolDir)) {
    fwrite(STDERR, 'Unable to create tool directory: ' . $toolDir . PHP_EOL);
    exit(1);
}

if (is_string($overridePharPath) && $overridePharPath !== '' && is_file($overridePharPath)) {
    $pharPath = $overridePharPath;
} elseif (!is_file($pharPath) && is_file($tempPharPath)) {
    $pharPath = $tempPharPath;
} elseif (!is_file($pharPath)) {
    $url = 'https://github.com/phpstan/phpstan/releases/latest/download/phpstan.phar';
    fwrite(STDOUT, 'Downloading PHPStan from ' . $url . PHP_EOL);

    $stream = @fopen($url, 'rb');
    if (!is_resource($stream)) {
        fwrite(STDERR, 'Unable to download PHPStan PHAR.' . PHP_EOL);
        exit(1);
    }

    $contents = stream_get_contents($stream);
    fclose($stream);

    if (!is_string($contents) || $contents === '') {
        fwrite(STDERR, 'Downloaded PHPStan PHAR is empty.' . PHP_EOL);
        exit(1);
    }

    if (file_put_contents($pharPath, $contents) === false) {
        fwrite(STDERR, 'Unable to write PHPStan PHAR to ' . $pharPath . PHP_EOL);
        exit(1);
    }
}

$command = sprintf(
    '%s %s analyse --configuration=%s --memory-limit=1G',
    escapeshellarg(PHP_BINARY),
    escapeshellarg($pharPath),
    escapeshellarg($configPath)
);

passthru($command, $exitCode);
exit($exitCode);
