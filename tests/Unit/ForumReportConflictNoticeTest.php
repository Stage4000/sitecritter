<?php

declare(strict_types=1);

use App\Services\ForumReportConflict;
use App\Services\ForumReportConflictReason;

return [
    'Forum report conflict notices retain the known recovery wording' => static function (): void {
        $cases = [
            [ForumReportConflictReason::ThreadOrCategoryChanged, 'The thread or its category changed. Review the current state before trying again.'],
            [ForumReportConflictReason::ReportChanged, 'The report changed. Review the current state before trying again.'],
            [ForumReportConflictReason::MissingRevision, 'Open a fresh copy of this page before making a change.'],
            [ForumReportConflictReason::StaleCreateForm, 'Open a fresh copy of the report form before saving.'],
            [ForumReportConflictReason::StaleReportForm, 'Open a fresh copy of the report before saving.'],
            [ForumReportConflictReason::ConcurrentChange, 'The report or its thread changed. Review the current state before trying again.'],
        ];
        foreach ($cases as [$reason, $expected]) {
            test_assert_same($expected, (new ForumReportConflict($reason))->publicNotice());
        }
    },
];
