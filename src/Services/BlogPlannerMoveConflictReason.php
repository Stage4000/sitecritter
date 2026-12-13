<?php
declare(strict_types=1);

namespace App\Services;

enum BlogPlannerMoveConflictReason
{
    case DraftOrTimeChanged;
    case SelectionChanged;
    case PlanChanged;

    public function notice(): string
    {
        return match ($this) {
            self::DraftOrTimeChanged => 'A selected draft or planned time changed or passed. Nothing was moved. Review the current plans again.',
            self::SelectionChanged => 'A selected draft, plan or release approval changed. Nothing was moved. Review the current plans again.',
            self::PlanChanged => 'A selected plan changed. Nothing was moved.',
        };
    }
}
