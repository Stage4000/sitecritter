<?php

declare(strict_types=1);

namespace App\Services;

enum ForumReportConflictReason: string
{
    case ThreadOrCategoryChanged = 'The thread or its category changed. Review the current state before trying again.';
    case ReportChanged = 'The report changed. Review the current state before trying again.';
    case MissingRevision = 'Open a fresh copy of this page before making a change.';
    case StaleCreateForm = 'Open a fresh copy of the report form before saving.';
    case StaleReportForm = 'Open a fresh copy of the report before saving.';
    case ConcurrentChange = 'The report or its thread changed. Review the current state before trying again.';
}
