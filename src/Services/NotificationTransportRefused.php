<?php

declare(strict_types=1);

namespace App\Services;

use RuntimeException;

/** The transport reported a refusal or failed validation before accepting a message. */
final class NotificationTransportRefused extends RuntimeException
{
}
