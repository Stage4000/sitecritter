<?php

declare(strict_types=1);

use App\Services\BuilderQualityPolicy;

return [
    'builder quality blocks long subheading even after a headline warning' => static function (): void {
        $report = (new BuilderQualityPolicy())->evaluatePage([], ['sections' => [
            ['type' => 'hero', 'heading' => str_repeat('A', 80), 'subheading' => str_repeat('B', 180), 'body' => 'Useful content'],
            ['type' => 'features', 'items' => ['Helpful service']],
        ]]);
        test_assert_true($report['publish_blocked']);
        test_assert_true(in_array('Very long unbroken text was detected. Add spaces or shorter words to prevent mobile overflow.', $report['errors'], true));
    },
    'builder quality checks later blocks after a token warning' => static function (): void {
        $policy = new BuilderQualityPolicy();
        // Match the policy's scan order, including both ordinary and feature text.
        $locations = [
            ['hero', 'heading'], ['hero', 'subheading'], ['hero', 'body'],
            ['content', 'heading'], ['content', 'body'], ['features', 'heading'],
            ['gallery', 'heading'], ['form', 'heading'], ['form', 'intro'],
            ['features', 0], ['features', 1],
        ];
        foreach ($locations as $warningIndex => $warningLocation) {
            foreach ($locations as $errorIndex => $errorLocation) {
                if ($warningIndex === $errorIndex) {
                    continue;
                }
                $sections = [
                    'hero' => ['type' => 'hero', 'heading' => 'Welcome', 'body' => 'Useful content'],
                    'content' => ['type' => 'content', 'body' => 'More useful content'],
                    'features' => ['type' => 'features', 'items' => ['Helpful service', 'Friendly support']],
                    'gallery' => ['type' => 'gallery'], 'form' => ['type' => 'form'],
                ];
                foreach ([[$warningLocation, 47], [$errorLocation, 81]] as [$location, $length]) {
                    [$section, $field] = $location;
                    if (is_int($field)) {
                        $sections[$section]['items'][$field] = str_repeat('X', $length);
                    } else {
                        $sections[$section][$field] = str_repeat('X', $length);
                    }
                }
                $report = $policy->evaluatePage([], ['sections' => array_values($sections)]);
                test_assert_true($report['publish_blocked'], "Warning at $warningIndex hid error at $errorIndex.");
                test_assert_true(in_array('Very long unbroken text was detected. Add spaces or shorter words to prevent mobile overflow.', $report['errors'], true));
            }
        }
    },
    'builder token scan preserves thresholds and deduplicates warnings' => static function (): void {
        $policy = new BuilderQualityPolicy();
        foreach ([46, 47, 80, 81] as $length) {
            $report = $policy->evaluatePage([], ['sections' => [
                ['type' => 'hero', 'heading' => 'Welcome', 'body' => str_repeat('X', $length)],
                ['type' => 'content', 'body' => str_repeat('Y', $length)],
                ['type' => 'features', 'items' => ['Useful service']],
            ]]);
            test_assert_same($length > 80, $report['publish_blocked']);
            $warnings = array_values(array_filter($report['warnings'], static fn (string $warning): bool => $warning === 'Long unbroken text may overflow on smaller screens.'));
            test_assert_count($length > 46 && $length <= 80 ? 1 : 0, $warnings);
        }
    },
];
