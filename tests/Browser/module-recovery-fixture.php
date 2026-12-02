<?php

declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap.php';
require_once dirname(__DIR__) . '/Support/BuilderDraftControllerFixture.php';

// Actual application rendering over a disposable SQLite fixture. This neither
// authenticates against dev nor changes a server configuration or customer site.
with_builder_draft_controller(static function (App\Application $app): void {
    $entries = [];
    foreach (['articles-unavailable', 'forum-unavailable', 'messages-unavailable', 'store-products-unavailable',
        'paid-access-unavailable', 'media-unavailable', 'statistics-error'] as $view) {
        foreach ([403, 404, 503] as $status) {
            $entries[] = ['view' => $view, 'status' => $status,
                'html' => builder_draft_response($app->render('customer/' . $view, [], $status))['body']];
        }
    }
    echo json_encode($entries, JSON_THROW_ON_ERROR);
});
