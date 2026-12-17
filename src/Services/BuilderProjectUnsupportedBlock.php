<?php

declare(strict_types=1);

namespace App\Services;

use DomainException;

/** A confirmed source draft uses a block outside the editable package subset. */
final class BuilderProjectUnsupportedBlock extends DomainException
{
}
