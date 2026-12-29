<?php

declare(strict_types=1);

namespace Tests\Support;

/** The complete 160 × 100 PNG from the Builder authoring/release fixture. */
final class StudioPhoto
{
    public static function bytes(): string
    {
        $bytes = base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAKAAAABkCAIAAACO1KzYAAABJUlEQVR4nO3RUUlFARQF0ZvEYEbw'
            . 'ywxGMsErYBUzmEI2zFkwAQbW8/b+qXDP/ED/GuB4gOMBjgc4HuB4gOMBjgc4HuB4gOMBjgc4HuB4'
            . 'gOMBjgc4HuB4gOMBjgc4HuB4gOMBjgc4HuB4gOMBjgc4HuB4gOMBjgc4HuB4z8fr+3K/P1/tAO8N'
            . 'AAMGDBgw4IvNAQADBgwYMOCjzQEAAwYMGDDgo80BAAMGDBgw4KPNAQADBgwYMOCjzQEAAwYMGDDg'
            . 'o80BAAMGDBgw4KPNAQADBgwYMOCjzQEAAwYMGDDgo80BAAMGDBgw4KPNAQADBgwYMOCjzQEAAwYM'
            . 'GDDgo80BAAMGDBgw4KPNAQADBgwYMOCjzQEAAwYMGDDgo80BAAMGDBjwWeA/ewuZpkQRwmUAAAAA'
            . 'SUVORK5CYII=',
            true
        );
        if ($bytes === false || strlen($bytes) !== 350) {
            throw new \RuntimeException('Incomplete studio fixture photo.');
        }
        return $bytes;
    }
}
