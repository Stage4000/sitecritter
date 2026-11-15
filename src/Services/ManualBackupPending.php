<?php

declare(strict_types=1);
namespace App\Services;

/** Known no-op: existing manual work must not be duplicated. */
final class ManualBackupPending extends \DomainException {}
