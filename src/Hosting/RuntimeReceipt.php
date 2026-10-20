<?php
declare(strict_types=1);

namespace App\Hosting;

/** An adapter must observe the requested state before returning this receipt. */
final class RuntimeReceipt
{
    public function __construct(
        public readonly string $targetFingerprint,
        public readonly string $operationId,
        public readonly string $state,
        public readonly bool $isolated,
    ) {}
}
