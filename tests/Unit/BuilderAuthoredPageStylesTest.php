<?php
declare(strict_types=1);

use App\Services\BuilderAuthoredCatalog;
use App\Services\BuilderReleaseAssets;
use Tests\Support\BuilderSectionLibraryFixture;

require_once dirname(__DIR__) . '/Support/BuilderSectionLibraryFixture.php';

return [
    'Authored page CSS keeps cascade order, mixed selectors and responsive wrappers' => static function (): void {
        $scope = new ReflectionMethod(BuilderAuthoredCatalog::class, 'pageStyles');
        $source = <<<'CSS'
[data-builder-block][data-layout="other"] h2{font-size:3em}
[data-builder-block][data-layout="used"] h2{font-size:2em}
[data-builder-block][data-layout="other"],.shared{display:grid}
[data-builder-block][data-layout="other"],
[data-builder-block][data-layout="missing"]{display:block}
[data-builder-block]:not([data-layout="other"]){padding:0}
@media (min-width:40rem){
[data-builder-block]:is([data-layout="other"],[data-layout="used"],[data-layout="second"]) h2{font-size:4em}
[data-builder-block][data-layout="other"]{margin:2rem}
}
.shared{color:inherit}
CSS;
        $expected = <<<'CSS'
[data-builder-block][data-layout="used"] h2{font-size:2em}
[data-builder-block][data-layout="other"],.shared{display:grid}
[data-builder-block][data-layout="other"],
[data-builder-block][data-layout="missing"]{display:block}
[data-builder-block]:not([data-layout="other"]){padding:0}
@media (min-width:40rem){
[data-builder-block]:is([data-layout="used"],[data-layout="second"]) h2{font-size:4em}

}
.shared{color:inherit}
CSS;
        test_assert_same("\n" . $expected, $scope->invoke(null, $source, ['used' => true, 'second' => true]));
        test_assert_same($source, $scope->invoke(null, $source, array_fill_keys(['used', 'other', 'second', 'missing'], true)));
    },

    'A mixed page of seventeen real layouts fits the checked release without dropping sections' => static function (): void {
        $fixture = new BuilderSectionLibraryFixture();
        try {
            $catalog = array_column(BuilderAuthoredCatalog::snapshot(), 'content', 'id');
            $ids = [
                'hero-invitation-running-start', 'inquiry-sheet', 'hero-campaign-poster', 'composition-6-6_12_6-3-3',
                'section-facts-artist-studio-residency-arrival-keys', 'section-pricing-energy-advice-scope-comparison-fold',
                'section-facts-materials-library-sample-hold-register', 'section-gallery-family-archive-source-and-detail-photo-plan',
                'section-content-heritage-garden-visit-before-you-go', 'section-faq-maker-fair-tables-and-shared-space-rules',
                'section-content-film-festival-schedule-caption-frame', 'section-cta-marina-visitor-request-date-panel',
                'section-process-community-pantry-visit-rail', 'section-faq-clock-workshop-return-guidance',
                'section-pricing-community-league-entry-day-rate-hybrid', 'section-pricing-lighting-consult-scope-comparison',
                'section-content-photo-led-occasion-article',
            ];
            $blocks = [];
            foreach ($ids as $id) {
                $block = $catalog[$id];
                $block['style']['space_top'] = 's96';
                $block['style']['space_bottom'] = 's32';
                $blocks[] = $block;
            }
            $builder = $fixture->app->builder();
            $builder->saveDraft(1, 10, $fixture->source->source->homePageId, [
                'title' => 'Open studios', 'slug' => '/', 'is_homepage' => 1, 'content_mode' => 'blocks',
                'block_stack_json' => json_encode($blocks, JSON_THROW_ON_ERROR),
            ], 1);
            $artifact = (new BuilderReleaseAssets($fixture->app))->snapshot(
                $builder->buildWebsiteRelease(1, 10, 'https://site.customer-1.invalid', ''),
                $builder->websiteForCustomerService(1, 10),
            );
            BuilderReleaseAssets::verify($artifact);
            $html = $artifact['files']['index.html'];
            test_assert_true(strlen($html) <= 524288);
            preg_match_all('/<section[^>]* data-builder-block data-layout="([^"]+)"/', $html, $matches);
            test_assert_same($ids, $matches[1]);
        } finally {
            $fixture->close();
        }
    },
];
