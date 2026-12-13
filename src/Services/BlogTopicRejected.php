<?php
declare(strict_types=1);

namespace App\Services;

use DomainException;

final class BlogTopicRejected extends DomainException
{
    public function __construct(public readonly BlogTopicRejection $reason)
    {
        parent::__construct($reason->value);
    }
}
