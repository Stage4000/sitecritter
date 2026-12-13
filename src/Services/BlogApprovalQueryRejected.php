<?php
declare(strict_types=1);

namespace App\Services;

use DomainException;

final class BlogApprovalQueryRejected extends DomainException
{
    public function __construct(public readonly BlogApprovalQueryRejection $reason)
    {
        parent::__construct($reason->value);
    }
}
