<?php
declare(strict_types=1);
namespace App\Services;

final class BuilderSettingsConflict extends \RuntimeException
{
    /** @param array<mixed> $current */
    public function __construct(public readonly array $current)
    {
        parent::__construct('These website settings changed. Compare the saved settings before trying again.');
    }
}
