<?php

declare(strict_types=1);
namespace App\Services;

/** Known no-op: existing manual work must not be duplicated. */
final class ManualBackupPending extends \DomainException
{
    public function __construct(public readonly int $backupId)
    {
        parent::__construct('A manual backup is already queued or running. Check its status below.');
    }
}
