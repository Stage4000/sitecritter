<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$app = require dirname(__DIR__) . '/bootstrap/app.php';
App\Installer\InitialCatalog::seed(
    $app->db()->pdo(),
    static fn (array $product, mixed $actor) => $app->catalog()->createProductWithPlan($product, $actor),
    static fn () => $app->templates()->seedDefaults()
);
echo 'Catalog/template seed complete; no accounts were created.' . PHP_EOL;
