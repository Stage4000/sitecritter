<?php

declare(strict_types=1);

namespace App\Services;

/** Fixed source-owned guidance only; never construct a message from submitted or stored content. */
final class StoreCatalogPublicationValidation extends \InvalidArgumentException
{
}
