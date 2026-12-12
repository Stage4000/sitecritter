<?php
declare(strict_types=1);
namespace App\Services;

enum BlogPlanConflictReason
{
    case ArticleChanged;
    case NoActivePlan;
    case PlanChanged;

    public function notice(): string
    {
        return match ($this) {
            self::ArticleChanged => 'The saved article changed. Review its current version and check the time again.',
            self::NoActivePlan => 'There is no active publication plan to cancel.',
            self::PlanChanged => 'The publication plan changed. Review the current plan before trying again.',
        };
    }
}
