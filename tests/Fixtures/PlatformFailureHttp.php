<?php
declare(strict_types=1);

$root = getenv('SC_PLATFORM_HTTP_FIXTURE');
if (PHP_SAPI !== 'cli-server' || ($_SERVER['REMOTE_ADDR'] ?? '') !== '127.0.0.1'
    || !is_string($root) || !is_file($root . '/.platform-http-fixture')) {
    http_response_code(404);
    return;
}
require dirname(__DIR__) . '/bootstrap.php';
require dirname(__DIR__) . '/Support/OperatorAlertQueueFixture.php';

$fixture = new Tests\Support\OperatorAlertQueueFixture(requestJournalRoot: $root);
if (($_SERVER['HTTP_X_SC_FIXTURE_ROLE'] ?? '') === 'ordinary') {
    $fixture->actor = 3;
}
$fixture->app->router()->post('/fixture/failure', static function (): never {
    header('Location: /fixture/not-followed');
    throw new PDOException('SYNTHETIC_PRIVATE_EXCEPTION_DETAIL');
});
$fixture->app->router()->add('HEAD', '/fixture/failure', static function (): never {
    throw new PDOException('SYNTHETIC_PRIVATE_EXCEPTION_DETAIL');
});
$fixture->app->router()->get('/fixture/healthy', static fn (): App\Http\Response => new App\Http\Response('ordinary response'));
$fixture->app->router()->get('/admin/alerts', static fn (App\Http\Request $request, App\Application $app): App\Http\Response =>
    (new App\Controllers\AdminOperatorAlertsController($app))->index($request));
try {
    $fixture->app->run();
} finally {
    $fixture->close();
}
