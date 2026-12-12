<?php

declare(strict_types=1);

use App\Services\BlogConflict;
use App\Services\BlogPlanConflictReason;

return [
    'publication plan conflicts preserve the precise public recovery instructions' => static function (): void {
        $examples = [
            [BlogPlanConflictReason::ArticleChanged, 'The saved article changed. Review its current version and check the time again.'],
            [BlogPlanConflictReason::NoActivePlan, 'There is no active publication plan to cancel.'],
            [BlogPlanConflictReason::PlanChanged, 'The publication plan changed. Review the current plan before trying again.'],
        ];
        foreach ($examples as [$reason, $expected]) {
            $conflict = BlogConflict::forPublicationPlan($reason);
            test_assert_true($conflict->publicationPlanNotice() === $expected);
        }
    },
    'unclassified conflict diagnostics are not reused as the public publication plan notice' => static function (): void {
        $previous = new RuntimeException('Synthetic cause');
        $conflict = new BlogConflict('Synthetic diagnostic', 42, $previous);
        test_assert_true($conflict->publicationPlanNotice() === 'The publication plan changed. Review the current plan before trying again.');
        test_assert_true($conflict->getMessage() === 'Synthetic diagnostic' && $conflict->getCode() === 42 && $conflict->getPrevious() === $previous);
    },
];
