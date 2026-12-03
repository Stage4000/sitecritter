<?php

declare(strict_types=1);

namespace App\Services;

interface SiteConnectionObserver
{
    /** @return array<string,mixed> */
    public function observe(string $hostname, string $challengeId, string $expectedBytes): array;
}
