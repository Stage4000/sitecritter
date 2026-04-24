<?php

declare(strict_types=1);

namespace App\Services;

class BuilderPreviewViewportPolicy
{
    /**
     * @return list<array{id: string, label: string, width: int, height: int}>
     */
    public function presets(): array
    {
        return [
            [
                'id' => 'mobile',
                'label' => 'Mobile',
                'width' => 390,
                'height' => 844,
            ],
            [
                'id' => 'tablet',
                'label' => 'Tablet',
                'width' => 820,
                'height' => 1180,
            ],
            [
                'id' => 'desktop',
                'label' => 'Desktop',
                'width' => 1280,
                'height' => 900,
            ],
        ];
    }

    public function defaultPresetId(): string
    {
        return 'desktop';
    }
}
