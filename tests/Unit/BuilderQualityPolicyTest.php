<?php

declare(strict_types=1);

use App\Services\BuilderQualityPolicy;

return [
    'builder quality policy blocks publish when hero headline is missing' => static function (): void {
        test_assert_true(class_exists(BuilderQualityPolicy::class), 'BuilderQualityPolicy class is missing.');

        $policy = new BuilderQualityPolicy();
        $report = $policy->evaluatePage(
            ['title' => 'Home'],
            [
                'sections' => [
                    ['type' => 'hero', 'heading' => '', 'subheading' => '', 'body' => '', 'button' => ['label' => '', 'url' => '']],
                    ['type' => 'content', 'heading' => '', 'body' => ''],
                    ['type' => 'features', 'heading' => '', 'items' => []],
                    ['type' => 'gallery', 'heading' => '', 'items' => []],
                    ['type' => 'form', 'enabled' => true, 'heading' => '', 'intro' => ''],
                ],
            ]
        );

        test_assert_true($report['publish_blocked'] === true);
        test_assert_true(count($report['errors']) >= 1);
    },
    'builder quality policy warns on long text and crowded sections' => static function (): void {
        test_assert_true(class_exists(BuilderQualityPolicy::class), 'BuilderQualityPolicy class is missing.');

        $policy = new BuilderQualityPolicy();
        $report = $policy->evaluatePage(
            ['title' => 'Home'],
            [
                'sections' => [
                    ['type' => 'hero', 'heading' => str_repeat('A', 80), 'subheading' => str_repeat('Readable subheading ', 9), 'body' => 'Valid body text', 'button' => ['label' => 'Get a quote right now today', 'url' => '#']],
                    ['type' => 'content', 'heading' => 'About', 'body' => 'This is readable body content.'],
                    ['type' => 'features', 'heading' => 'Highlights', 'items' => ['One', 'Two', 'Three', 'Four', 'Five', 'Six', 'Seven']],
                    ['type' => 'gallery', 'heading' => 'Gallery', 'items' => ['https://example.test/one.jpg']],
                    ['type' => 'form', 'enabled' => true, 'heading' => 'Contact', 'intro' => 'Reach out'],
                ],
            ]
        );

        test_assert_true($report['publish_blocked'] === false);
        test_assert_true(count($report['warnings']) >= 3);
    },
    'builder quality policy allows balanced responsive content' => static function (): void {
        test_assert_true(class_exists(BuilderQualityPolicy::class), 'BuilderQualityPolicy class is missing.');

        $policy = new BuilderQualityPolicy();
        $report = $policy->evaluatePage(
            ['title' => 'Home'],
            [
                'sections' => [
                    [
                        'type' => 'hero',
                        'heading' => 'Reliable Home Services',
                        'subheading' => 'Fast support for residential and small business customers.',
                        'body' => 'Book a service call online and we will confirm your appointment the same day.',
                        'button' => ['label' => 'Book now', 'url' => '#contact'],
                    ],
                    ['type' => 'content', 'heading' => 'About', 'body' => 'Family-owned team with transparent pricing and licensed technicians.'],
                    ['type' => 'features', 'heading' => 'Why choose us', 'items' => ['Same-day scheduling', 'Upfront pricing', 'Guaranteed workmanship']],
                    ['type' => 'gallery', 'heading' => 'Recent work', 'items' => ['https://example.test/one.jpg', 'https://example.test/two.jpg']],
                    ['type' => 'form', 'enabled' => true, 'heading' => 'Request a quote', 'intro' => 'Tell us what you need and we will get back within one business day.'],
                ],
            ]
        );

        test_assert_same([], $report['errors']);
        test_assert_true($report['publish_blocked'] === false);
    },
];
