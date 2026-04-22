<?php

declare(strict_types=1);

use App\Support\CodebaseLinter;

$rootPath = dirname(__DIR__);

require_once $rootPath . '/src/Support/helpers.php';

spl_autoload_register(static function (string $class) use ($rootPath): void {
    $prefix = 'App\\';

    if (!str_starts_with($class, $prefix)) {
        return;
    }

    $relative = substr($class, strlen($prefix));
    $path = $rootPath . '/src/' . str_replace('\\', '/', $relative) . '.php';

    if (is_file($path)) {
        require_once $path;
    }
});

$linter = new CodebaseLinter($rootPath);
$results = $linter->run();
$failed = 0;

foreach ($results as $result) {
    $status = $result['success'] ? 'PASS' : 'FAIL';
    $output = trim((string) $result['output']);

    echo '[' . $status . '] ' . $result['relative_path'] . PHP_EOL;

    if ($output !== '') {
        echo '       ' . str_replace(PHP_EOL, PHP_EOL . '       ', $output) . PHP_EOL;
    }

    if (!$result['success']) {
        $failed++;
    }
}

echo PHP_EOL . 'Checked: ' . count($results) . PHP_EOL;
echo 'Failed: ' . $failed . PHP_EOL;

exit($failed > 0 ? 1 : 0);
