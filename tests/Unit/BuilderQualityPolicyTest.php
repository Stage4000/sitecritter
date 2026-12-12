<?php

declare(strict_types=1);

use App\Services\BuilderQualityPolicy;

return [
    'builder quality policy blocks publish when hero headline is missing' => static function (): void {
        test_assert_true(class_exists(BuilderQualityPolicy::class), 'BuilderQualityPolicy class is missing.');

        $policy = new BuilderQualityPolicy();
        $report = $policy->evaluatePage(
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
    'builder image inspection is limited to a stable file in the current service' => static function (): void {
        $root = sys_get_temp_dir() . '/sc-builder-quality-' . bin2hex(random_bytes(8));
        mkdir($root . '/service-10', 0700, true);
        mkdir($root . '/service-20', 0700);
        $local = $root . '/service-10/owned.png';
        $other = $root . '/service-20/photo.png';
        $alias = $root . '/service-10/alias.png';
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/l9sAAAAASUVORK5CYII=', true);
        file_put_contents($local, $png);
        file_put_contents($other, $png);
        symlink($other, $alias);
        try {
            $policy = new BuilderQualityPolicy();
            $inspect = static function (string $image, ?int $serviceId) use ($policy, $root): array {
                return $policy->evaluatePage(['sections' => [
                    ['type' => 'hero', 'heading' => 'Test image', 'body' => 'Synthetic fixture.', 'image_url' => $image],
                    ['type' => 'features', 'items' => ['One']],
                ]], $root, $serviceId)['warnings'];
            };
            test_assert_true(str_contains(implode(' ', $inspect('/uploads/service-10/owned.png', 10)), 'resolution is low'));
            test_assert_same([], $inspect('/uploads/service-20/photo.png', 10));
            test_assert_same([], $inspect('/uploads/service-20/missing.png', 10));
            test_assert_same([], $inspect('/uploads/service-10/owned.png', null));
            test_assert_true(str_contains(implode(' ', $inspect('/uploads/service-20/photo.png', 20)), 'resolution is low'));
            test_assert_same([], $inspect('/uploads/service-10/owned.png', 20));
            test_assert_true(str_contains(implode(' ', $inspect('/uploads/service-10/owned.png', 10)), 'resolution is low'));
            test_assert_true(str_contains(implode(' ', $inspect('/uploads/service-10/missing.png', 10)), 'missing upload path'));
            test_assert_true(!str_contains(implode(' ', $inspect('/uploads/service-10/alias.png', 10)), 'resolution is low'));
        } finally {
            unlink($alias);
            unlink($local);
            unlink($other);
            rmdir($root . '/service-10');
            rmdir($root . '/service-20');
            rmdir($root);
        }
    },
];
