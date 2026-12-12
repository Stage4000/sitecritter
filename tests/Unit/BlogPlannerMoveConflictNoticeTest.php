<?php

declare(strict_types=1);

use App\Services\BlogConflict;
use App\Services\BlogPlannerMoveConflictReason;

return [
    'planner move conflict notices retain known retry instructions without exposing unclassified diagnostics' => static function (): void {
        foreach ([
            [BlogPlannerMoveConflictReason::DraftOrTimeChanged, 'A selected draft or planned time changed or passed. Nothing was moved. Review the current plans again.'],
            [BlogPlannerMoveConflictReason::SelectionChanged, 'A selected draft, plan or release approval changed. Nothing was moved. Review the current plans again.'],
            [BlogPlannerMoveConflictReason::PlanChanged, 'A selected plan changed. Nothing was moved.'],
        ] as [$reason, $expected]) {
            $conflict = BlogConflict::forPlannerMove($reason);
            test_assert_same($expected, $conflict->plannerMoveNotice());
            test_assert_same($expected, $conflict->getMessage());
        }
        $unknown = new BlogConflict('Synthetic private diagnostic');
        test_assert_same('The move could not be confirmed. Check the current planner before trying again.', $unknown->plannerMoveNotice());
    },
];
