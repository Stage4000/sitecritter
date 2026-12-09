<?php

declare(strict_types=1);
namespace App\Services;

/** Known no-op: the exception code is the positive reference of the pending backup. */
final class ManualBackupPending extends \DomainException
{
    public function __construct(int $backupId)
    {
        parent::__construct('A manual backup is already queued or running. Check its status below.', $backupId);
    }
}
