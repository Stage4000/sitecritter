<?php

declare(strict_types=1);

use App\Controllers\CustomerController;
use App\Http\Request;
use App\Http\Response;
use App\Services\BuilderPageDesigns;
use Tests\Support\BuilderPublicationFixture;

require_once dirname(__DIR__) . '/Support/BuilderPublicationFixture.php';
require_once dirname(__DIR__) . '/Support/BuilderDraftControllerFixture.php';

/** Follow the public sample through an explicit draft save and a local checked release. */
function screenshot_builder_design_overview(): string
{
    $previous = $_SESSION ?? [];
    $fixture = new BuilderPublicationFixture();
    try {
        $_SESSION = ['_csrf_token' => 'synthetic-design-review'];
        $builder = $fixture->app->builder();
        $design = BuilderPageDesigns::directory()['flowers'];
        $draft = $builder->createPageDraftForCustomerService(1, 10, null, 'flowers');
        $builder->saveDraft(1, 10, $fixture->source->homePageId, [
            'title' => $design['title'], 'slug' => '/', 'is_homepage' => 1,
            'accent_color' => $design['accent'],
            'content_mode' => 'blocks', 'block_stack_json' => json_encode($draft['block_stack'], JSON_THROW_ON_ERROR),
        ], null);
        $fixture->publish();
        $fixture->app->db()->pdo()->exec('ALTER TABLE domains ADD COLUMN dns_target TEXT;
            ALTER TABLE backups ADD COLUMN backup_type TEXT;');

        $app = new BuilderDraftControllerApplication($fixture->app->config());
        $app->signedIn = ['roles' => ['customer'], 'id' => 1, 'customer_id' => 1,
            'name' => 'Synthetic owner', 'email' => 'owner@example.invalid'];
        $response = (new CustomerController($app))->serviceDetail(
            new Request('GET', '/services/10', [], [], '', [], [], ['id' => '10'])
        );
        $html = (new ReflectionProperty(Response::class, 'body'))->getValue($response);
        if ((new ReflectionProperty(Response::class, 'status'))->getValue($response) !== 200
            || !is_string($html) || !str_contains($html, 'site-launch-checklist')) {
            throw new RuntimeException('The website overview must include the launch checklist.');
        }
        return $html;
    } finally {
        $_SESSION = $previous;
        $fixture->cleanup();
    }
}
