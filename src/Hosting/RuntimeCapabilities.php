<?php
declare(strict_types=1);

namespace App\Hosting;

/** Backend declarations, not proof of host isolation or recovery acceptance. */
final class RuntimeCapabilities
{
    public function __construct(
        public readonly bool $isolated = false,
        public readonly bool $provision = false,
        public readonly bool $suspend = false,
        public readonly bool $reactivate = false,
        public readonly bool $filesRecovery = false,
        public readonly bool $databaseRecovery = false,
        public readonly bool $mailRecovery = false,
    ) {}

    public function supports(string $operation): bool
    {
        return $this->isolated && match ($operation) {
            'provision' => $this->provision,
            'suspend' => $this->suspend,
            'reactivate' => $this->reactivate,
            default => false,
        };
    }
}
