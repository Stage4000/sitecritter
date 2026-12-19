<?php

declare(strict_types=1);

namespace App\Services;

/** The active Needs review filters. The server resolves the next receipt. */
final class FormReviewQueue
{
    public function __construct(
        public readonly bool $archive,
        public readonly bool $attention,
        public readonly ?int $before,
        public readonly ?int $sourcePage,
        public readonly FormInboxDateRange $dates,
        public readonly string $search,
    ) {}
}
