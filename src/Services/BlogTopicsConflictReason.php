<?php
declare(strict_types=1);

namespace App\Services;

enum BlogTopicsConflictReason
{
    case DraftPhotoOrPlanChanged;
    case DraftPlanOrApprovalChanged;
    case DraftChanged;
    case PlanChanged;
    case ApprovalChanged;

    public function notice(): string
    {
        return match ($this) {
            self::DraftPhotoOrPlanChanged => 'A selected draft, photo or plan changed. Nothing was organized. Review the current drafts again.',
            self::DraftPlanOrApprovalChanged => 'A selected draft, time plan or approval changed. Nothing was organized. Review the current drafts again.',
            self::DraftChanged => 'A selected draft changed. Nothing was organized.',
            self::PlanChanged => 'A selected time plan changed. Nothing was organized.',
            self::ApprovalChanged => 'A selected approval changed. Nothing was organized.',
        };
    }
}
