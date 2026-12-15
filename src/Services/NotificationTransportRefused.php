<?php

declare(strict_types=1);

namespace App\Services;

use RuntimeException;

/** The transport reported a refusal or failed validation before accepting a message. */
final class NotificationTransportRefused extends RuntimeException
{
    public function __construct(private readonly NotificationRefusalReason $reason)
    {
        parent::__construct($reason->value);
    }

    public function historyNotice(): string
    {
        return $this->reason->value;
    }
}
