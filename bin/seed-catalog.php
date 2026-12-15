<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
if (!isset($argv)) {
    fwrite(STDERR, "CLI arguments are unavailable.\n");
    exit(2);
}
$options = array_slice($argv, 1);
if ($options !== [] && $options !== ['--builder-only']) {
    fwrite(STDERR, "Usage: php bin/seed-catalog.php [--builder-only]\n");
    exit(2);
}
$app = require dirname(__DIR__) . '/bootstrap/app.php';
if ($options === ['--builder-only']) {
    App\Installer\BuilderStarterLibrary::install($app);
    echo "Builder starter library ready.\n";
    exit;
}
App\Installer\InitialCatalog::seed(
    $app->db()->pdo(),
    static fn (array $product, mixed $actor) => $app->catalog()->createProductWithPlan($product, $actor),
    static fn () => App\Installer\BuilderStarterLibrary::install($app)
);
echo 'Catalog/template seed complete; no accounts were created.' . PHP_EOL;
