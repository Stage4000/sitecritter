<?php

declare(strict_types=1);

use App\Services\BuilderHeroCatalog;
use App\Services\BuilderHeroStyles\EditorialHeaders;
use App\Services\BuilderHeroStyles\HeroVisitorEditions;
use App\Services\BuilderHeroStyles\HospitalityHeroPolish;
use App\Services\BuilderHeroStyles\MediaHeroes;
use Tests\Support\BuilderPublicationFixture;

require_once dirname(__DIR__) . '/Support/BuilderPublicationFixture.php';

return [
    'Every published hero retains its own family and mixed pages keep cascade order' => static function (): void {
        $all = BuilderHeroCatalog::css();
        $ids = array_column(BuilderHeroCatalog::snapshot(), 'id');
        foreach ($ids as $layout) {
            $sheet = BuilderHeroCatalog::css([$layout]);
            test_assert_true(str_contains($sheet, '[data-layout="' . $layout . '"]'), $layout);
            test_assert_true(strlen($sheet) < strlen($all), $layout);
        }
        $expected = EditorialHeaders::css() . MediaHeroes::css() . HospitalityHeroPolish::css() . HeroVisitorEditions::css();
        $mix = ['hero-studio-closing-signature', 'hero-product-stage', 'hero-product-stage'];
        test_assert_same($expected, BuilderHeroCatalog::css($mix));
        test_assert_same($expected, BuilderHeroCatalog::css(array_reverse($mix)));
        test_assert_same($all, BuilderHeroCatalog::css($ids));
        test_assert_same($all, BuilderHeroCatalog::css(['hero-unregistered-layout']));
    },
    'A checked release carries the visible hero styles without a draft-only family' => static function (): void {
        $site = new BuilderPublicationFixture();
        try {
            $designs = array_column(BuilderHeroCatalog::snapshot(), 'content', 'id');
            $shown = $designs['hero-product-stage'];
            $hidden = $designs['hero-studio-closing-signature'];
            $hidden['draft_only'] = true;
            $builder = $site->app->builder();
            $builder->saveDraft(1, 10, $site->source->homePageId, [
                'title' => 'Home', 'slug' => '/', 'is_homepage' => 1, 'content_mode' => 'blocks',
                'block_stack_json' => json_encode([$shown, $hidden], JSON_THROW_ON_ERROR),
            ], 1);
            $release = $builder->buildWebsiteRelease(1, 10, 'https://site.customer-1.invalid', '');
            $html = $release['files']['index.html'];
            test_assert_true(str_contains($html, 'data-builder-hero-design'));
            test_assert_true(str_contains($html, BuilderHeroCatalog::css(['hero-product-stage'])));
            test_assert_true(!str_contains($html, 'hero-studio-closing-signature'));
            test_assert_true(!str_contains($html, 'hero-campaign-poster'));
        } finally {
            $site->cleanup();
        }
    },
];
