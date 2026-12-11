<?php

declare(strict_types=1);

namespace App\Services;

/** Fixed status copy for service history; never includes a worker exception. */
final class MailboxFailureCopy
{
    public const SETUP = 'Mailbox setup did not complete. Contact SiteCritter support if it stays failed.';
    public const STORAGE = 'Mailbox storage needs review.';
}
