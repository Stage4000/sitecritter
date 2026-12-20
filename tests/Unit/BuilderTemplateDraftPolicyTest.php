<?php

declare(strict_types=1);

use App\Services\BuilderTemplateDraftPolicy;

return [
    'builder template draft policy keeps homepage slug for first page on an empty site' => static function (): void {
        test_assert_true(class_exists(BuilderTemplateDraftPolicy::class), 'BuilderTemplateDraftPolicy class is missing.');

        $policy = new BuilderTemplateDraftPolicy();
        $draft = $policy->draftPageMetadata([
            'title' => 'Home',
            'slug' => '/',
            'seo_title' => 'Welcome',
            'seo_description' => 'Homepage copy.',
            'is_homepage' => 1,
        ], [], false);

        test_assert_same('Home', $draft['title']);
        test_assert_same('/', $draft['slug']);
        test_assert_same('Welcome', $draft['seo_title']);
        test_assert_same('Homepage copy.', $draft['seo_description']);
        test_assert_same(1, $draft['is_homepage']);
    },
    'builder starters without a search title leave the override blank until the author saves' => static function (): void {
        $policy = new BuilderTemplateDraftPolicy();
        $page = ['title' => 'Rooms and rates', 'slug' => '/rooms'];
        test_assert_same('', $policy->draftPageMetadata($page, [], false)['seo_title']);
        test_assert_same('', $policy->draftPageMetadata($page + ['seo_title' => '   '], ['/'], true)['seo_title']);
        test_assert_same('Rooms and rates', $policy->draftPageMetadata($page + ['seo_title' => $page['title']], [], false)['seo_title']);
    },
    'builder template draft policy resolves slug collisions when site already has pages' => static function (): void {
        test_assert_true(class_exists(BuilderTemplateDraftPolicy::class), 'BuilderTemplateDraftPolicy class is missing.');

        $policy = new BuilderTemplateDraftPolicy();
        $draft = $policy->draftPageMetadata([
            'title' => 'About',
            'slug' => '/about',
            'is_homepage' => 0,
        ], ['/', '/about', '/about-2'], true);

        test_assert_same('/about-3', $draft['slug']);
        test_assert_same(0, $draft['is_homepage']);
    },
    'builder template draft policy demotes homepage template when site is not empty' => static function (): void {
        test_assert_true(class_exists(BuilderTemplateDraftPolicy::class), 'BuilderTemplateDraftPolicy class is missing.');

        $policy = new BuilderTemplateDraftPolicy();
        $draft = $policy->draftPageMetadata([
            'title' => 'Home',
            'slug' => '/',
            'is_homepage' => 1,
        ], ['/', '/contact'], true);

        test_assert_same('/home-2', $draft['slug']);
        test_assert_same(0, $draft['is_homepage']);
    },
];
