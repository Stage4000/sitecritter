<?php

declare(strict_types=1);

namespace App\Services;

final class StoreSettingsConflict extends StoreProductConflict
{
    public function __construct(public readonly int $revision, public readonly int $threshold)
    {
        parent::__construct('These store settings changed in another tab.');
    }
}
