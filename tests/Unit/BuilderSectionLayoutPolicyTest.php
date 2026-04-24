<?php

declare(strict_types=1);

use App\Services\BuilderSectionLayoutPolicy;

return [
    'builder section layout policy normalizes drag order and appends missing blocks' => static function (): void {
        test_assert_true(class_exists(BuilderSectionLayoutPolicy::class), 'BuilderSectionLayoutPolicy class is missing.');

        $policy = new BuilderSectionLayoutPolicy();
        $order = $policy->orderFromInput('gallery,hero,hero,unknown');

        test_assert_same(['gallery', 'hero', 'content', 'features', 'form'], $order);
    },
    'builder section layout policy infers order from schema while preserving defaults' => static function (): void {
        test_assert_true(class_exists(BuilderSectionLayoutPolicy::class), 'BuilderSectionLayoutPolicy class is missing.');

        $policy = new BuilderSectionLayoutPolicy();
        $order = $policy->orderFromSchema([
            ['type' => 'features'],
            ['type' => 'hero'],
        ]);

        test_assert_same(['features', 'hero', 'content', 'gallery', 'form'], $order);
    },
    'builder section layout policy applies normalized order to schema sections' => static function (): void {
        test_assert_true(class_exists(BuilderSectionLayoutPolicy::class), 'BuilderSectionLayoutPolicy class is missing.');

        $policy = new BuilderSectionLayoutPolicy();
        $ordered = $policy->applyOrder([
            ['type' => 'hero', 'heading' => 'Hero'],
            ['type' => 'gallery', 'heading' => 'Gallery'],
            ['type' => 'content', 'heading' => 'Content'],
            ['type' => 'features', 'heading' => 'Features'],
            ['type' => 'form', 'heading' => 'Form'],
        ], ['gallery', 'content', 'hero', 'form', 'features']);

        test_assert_same('gallery', $ordered[0]['type']);
        test_assert_same('content', $ordered[1]['type']);
        test_assert_same('hero', $ordered[2]['type']);
        test_assert_same('form', $ordered[3]['type']);
        test_assert_same('features', $ordered[4]['type']);
    },
];
