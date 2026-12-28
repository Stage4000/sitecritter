<?php

declare(strict_types=1);

namespace App\Services;

use RuntimeException;

final class BuilderReleaseDestinationUnavailable extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('The operator has not bound a checked-release destination for this website. Production activation remains held.');
    }

    public function guidance(int $service): string
    {
        return 'We couldn’t confirm where to publish. Your saved pages are unchanged. '
            . 'Ask SiteCritter support to check the publishing address for service #' . $service
            . '. Then choose Recheck saved pages.';
    }
}
