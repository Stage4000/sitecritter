<?php

declare(strict_types=1);

use App\Controllers\CustomerController;
use App\Http\Request;
use App\Http\Response;
use App\Services\BuilderPageDesigns;
use Tests\Support\BuilderPublicationFixture;
use Tests\Support\BuilderSectionLibraryFixture;

require_once dirname(__DIR__) . '/Support/BuilderPublicationFixture.php';
require_once dirname(__DIR__) . '/Support/BuilderDraftControllerFixture.php';
require_once dirname(__DIR__) . '/Support/BuilderSectionLibraryFixture.php';

/** Render the signed-in owner's first visit without replacing the saved-page fixture. */
function screenshot_empty_builder(): string
{
    $fixture = new BuilderSectionLibraryFixture();
    try {
        $fixture->pdo->exec('DELETE FROM website_page_revisions; DELETE FROM website_pages');
        $response = $fixture->dispatch('GET', '/services/10/builder');
        if ($response['status'] !== 200 || !str_contains($response['body'], 'data-homepage-guide')
            || !str_contains($response['body'], 'data-start-blank')) {
            throw new RuntimeException('The empty Builder must offer guided setup and direct page creation.');
        }
        return $response['body'];
    } finally {
        $fixture->close();
    }
}

/**
 * Follow a public sample through a checked release and a subsequent shared edit.
 * @return array{overview:string,review:array<mixed>}
 */
function screenshot_builder_design_states(): array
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
        $builder->updateWebsiteSettings(1, 10, [
            'website_name' => 'Synthetic Site',
            'footer_text' => 'The studio now opens on Sundays.',
        ], 1);
        $review = $fixture->publication->review(1, 10);
        if (($review['impact']->pages ?? []) !== [1 => ['footer'], 2 => ['footer']]) {
            throw new RuntimeException('Both saved pages must show the shared footer change.');
        }
        return ['overview' => $html, 'review' => $review];
    } finally {
        $_SESSION = $previous;
        $fixture->cleanup();
    }
}
