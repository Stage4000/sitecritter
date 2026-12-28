<?php

declare(strict_types=1);

namespace App\Services;

use RuntimeException;

final class BuilderReleaseSizeExceeded extends RuntimeException
{
    public function __construct(int $kilobytes, public readonly ?BuilderReleasePhotoReview $review)
    {
        parent::__construct(
            'The release exceeds the six-megabyte snapshot limit. Reduce the total by at least '
            . number_format($kilobytes) . ' KB. Replace a large photo with a smaller file everywhere it appears. '
            . 'Cropping alone keeps the original file size. Save your changes and recheck the saved pages.'
        );
    }
}
