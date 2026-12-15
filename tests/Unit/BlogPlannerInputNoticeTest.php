<?php
declare(strict_types=1);

use App\Services\BlogPlannerInputNotice;

return [
    'planner input feedback keeps approved guidance and never passes through arbitrary diagnostics' => static function (): void {
        $timezone = new DomainException('Choose UTC or a named timezone for the planner.');
        test_assert_same(
            'Choose UTC or a named timezone for the planner. Showing this month in UTC so you can choose again.',
            BlogPlannerInputNotice::browse($timezone),
        );
        $shift = new DomainException('Choose a nonzero move of at most 365 calendar days.');
        test_assert_same($shift->getMessage(), BlogPlannerInputNotice::move($shift));
        $unknown = new DomainException('Internal fixture diagnostic');
        test_assert_same(
            'Review the planner filters and try again. Showing this month in UTC so you can choose again.',
            BlogPlannerInputNotice::browse($unknown),
        );
        test_assert_same(
            'The selected plans could not be moved. Choose another day offset or review each plan individually.',
            BlogPlannerInputNotice::move($unknown),
        );
    },
];
