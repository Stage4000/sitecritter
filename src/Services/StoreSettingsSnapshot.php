<?php

declare(strict_types=1);

namespace App\Services;

final class StoreSettingsSnapshot
{
    public static function identity(int $actor, int $customer, int $service, int $website): string
    {
        return $actor . ':' . $customer . ':' . $service . ':' . $website;
    }

    /** @return array{identity:string,revision:string,values:array{low_stock_threshold:string}} */
    public static function receipt(string $identity, int $revision, int $threshold): array
    {
        return ['identity' => $identity, 'revision' => (string) $revision,
            'values' => ['low_stock_threshold' => (string) $threshold]];
    }
}
