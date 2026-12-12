<?php

declare(strict_types=1);

use App\Http\Request;

require_once dirname(__DIR__) . '/Support/WebsiteMediaFixture.php';
require_once dirname(__DIR__) . '/Support/BuilderProjectPreviewFixture.php';
require_once dirname(__DIR__) . '/Support/BuilderDraftControllerFixture.php';

/** Actual authenticated-route rendering against a disposable owner and website. */
function screenshot_builder_project_preview_screens(): array
{
    $fixture = new WebsiteMediaFixture();
    $savedSession = $_SESSION ?? [];
    try {
        prepareBuilderProjectPreviewFixture($fixture->source->db()->pdo());
        $_SESSION = ['auth_user_id'=>7];
        file_put_contents($fixture->root . '/project-export-pin', '10');
        $app = $fixture->application('https://fixture.invalid');
        $router = (static fn () => (require dirname(__DIR__, 2) . '/bootstrap/app.php')->router())();
        $capture = static function (int $service, string $expected, string $method = 'GET', int $status = 200,
            string $screen = 'project-preview') use ($app, $router): array {
            $response = $router->dispatch(new Request($method, '/services/' . $service . '/builder/' . $screen, [], [], '', []), $app);
            $state = builder_draft_response($response);
            if ($state['status'] !== $status || !str_contains($state['body'], $expected)
                || ($state['headers']['Cache-Control'] ?? '') !== 'private, no-store') {
                throw new RuntimeException('Builder project preview did not render the expected private owner step.');
            }
            return ['view'=>'customer/builder-' . $screen, 'role'=>'customer', 'html'=>$state['body']];
        };
        return ['routes'=>[
                '/services/{id}/builder/project-preview'=>$capture(13, 'Check project'),
                '/services/{id}/builder/project-source-review'=>$capture(10, 'Download SiteCritter project', screen: 'project-source-review'),
            ],
            'states'=>[
                'builder-project-preview-occupied'=>$capture(10, 'Its existing content remains untouched.'),
                'builder-project-preview-rejected'=>$capture(13, 'Your session changed. Reopen Builder before uploading a project.', 'POST', 403),
            ]];
    } finally {
        $_SESSION = $savedSession;
        $fixture->cleanup();
    }
}
