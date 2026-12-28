<?php

declare(strict_types=1);

namespace App\Services;

use DomainException;

/** A confirmed source draft uses a block outside the editable package subset. */
final class BuilderProjectUnsupportedBlock extends DomainException
{
    /** Only the validated eligible draft route and original block ordinal are retained. */
    public function __construct(public readonly string $route, public readonly int $blockPosition)
    {
        parent::__construct('A saved page contains a block that this editable project format does not support yet.');
    }
}
