<?php

declare(strict_types=1);

use App\Services\BuilderAuthoredCatalog;
use App\Services\BuilderReleaseAssets;
use Tests\Support\BuilderFixtureDocuments;
use Tests\Support\BuilderSectionLibraryFixture;

require dirname(__DIR__) . '/bootstrap.php';
require dirname(__DIR__) . '/Support/BuilderSectionLibraryFixture.php';
require dirname(__DIR__) . '/Support/BuilderFixtureDocuments.php';

$fixture = new BuilderSectionLibraryFixture();
try {
    $all = getenv('BUILDER_CONTACT_MATRIX') === 'all';
    $builder = $fixture->app->builder();
    $pageId = $fixture->source->source->homePageId;
    $documents = new BuilderFixtureDocuments();
    $layouts = [];
    foreach (['stacked', 'split', 'inquiry-sheet'] as $layout) {
        $layouts[$layout] = ['type' => 'form', 'enabled' => true, 'heading' => 'Plan a visit', 'style' => ['layout' => $layout]];
    }
    foreach (BuilderAuthoredCatalog::snapshot() as $item) {
        if ($item['content']['type'] !== 'form') continue;
        if ($all || in_array($item['id'], ['section-form-optional-reply-desk', 'section-form-contact-studio',
            'section-form-contact-ticket', 'section-form-contact-letter',
            'section-form-property-enquiry-workbench', 'section-form-delivery-brief-desk',
            'section-form-handling-preface', 'section-form-service-case-folio'], true)) {
            $layouts[$item['id']] = $item['content'];
        }
    }
    $cases = [];
    foreach ($layouts as $id => $form) {
        foreach ([false, true] as $phone) {
            $form['style']['tone'] = $phone ? 'dark' : 'light';
            $form['collect_phone'] = $phone;
            $form['message_hint'] = 'Please include your preferred dates.';
            $form['choice'] = [
                'label' => 'Which service interests you?',
                'options' => ['Design', 'Planning', 'Installation', 'Repairs', 'Advice', str_repeat('W', 60)],
                'required' => $phone,
            ];
            $builder->saveDraft(1, 10, $pageId, [
                'title' => 'Visit', 'slug' => '/', 'is_homepage' => 1, 'content_mode' => 'blocks',
                'accent_color' => '#973037', 'block_stack_json' => json_encode([$form], JSON_THROW_ON_ERROR),
            ], 1);
            $preview = $fixture->dispatch('GET', '/services/10/builder/pages/' . $pageId . '/preview');
            test_assert_same(200, $preview['status']);
            $artifact = (new BuilderReleaseAssets($fixture->app))->snapshot(
                $builder->buildWebsiteRelease(1, 10, 'https://site.customer-1.invalid', ''),
                $builder->websiteForCustomerService(1, 10)
            );
            BuilderReleaseAssets::verify($artifact);
            $cases[] = [
                'id' => $id, 'phone' => $phone, 'preview' => $documents->capture($preview['body']),
                'release' => $documents->capture($artifact['files']['index.html']),
            ];
        }
    }
    echo json_encode(['cases' => $cases, 'styles' => $documents->styles()], JSON_THROW_ON_ERROR);
} finally {
    $fixture->close();
}
