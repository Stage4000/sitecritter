<?php

declare(strict_types=1);

namespace App\Services;

enum ForumCategoryConflictReason
{
    case MissingRevision;
    case StaleOrUnavailable;

    public function notice(): string
    {
        return match ($this) {
            self::MissingRevision => 'Open the category again to load the current version before saving.',
            self::StaleOrUnavailable => 'This category changed or is no longer available. Open it again to review the latest version.',
        };
    }
}
