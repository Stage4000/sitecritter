<?php

declare(strict_types=1);

use App\Services\BuilderPreviewViewportPolicy;

return [
    'builder preview viewport policy exposes mobile tablet and desktop presets' => static function (): void {
        test_assert_true(class_exists(BuilderPreviewViewportPolicy::class), 'BuilderPreviewViewportPolicy class is missing.');

        $policy = new BuilderPreviewViewportPolicy();
        $presets = $policy->presets();

        test_assert_true(is_array($presets), 'Presets should be an array.');
        test_assert_same('mobile', (string) ($presets[0]['id'] ?? ''));
        test_assert_same('tablet', (string) ($presets[1]['id'] ?? ''));
        test_assert_same('desktop', (string) ($presets[2]['id'] ?? ''));

        foreach ($presets as $preset) {
            test_assert_true((int) ($preset['width'] ?? 0) > 0, 'Viewport width must be positive.');
            test_assert_true((int) ($preset['height'] ?? 0) > 0, 'Viewport height must be positive.');
        }
    },
    'builder preview viewport policy default preset exists in returned presets' => static function (): void {
        test_assert_true(class_exists(BuilderPreviewViewportPolicy::class), 'BuilderPreviewViewportPolicy class is missing.');

        $policy = new BuilderPreviewViewportPolicy();
        $defaultId = $policy->defaultPresetId();
        $presetIds = array_map(
            static fn (array $preset): string => (string) ($preset['id'] ?? ''),
            $policy->presets()
        );

        test_assert_true(in_array($defaultId, $presetIds, true), 'Default viewport preset should exist in the preset list.');
    },
];
