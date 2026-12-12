<?php
declare(strict_types=1);
namespace App\Services;
final class BlogConflict extends \RuntimeException
{
    public function __construct(
        string $message = '',
        int $code = 0,
        ?\Throwable $previous = null,
        private readonly ?BlogPlanConflictReason $planReason = null,
        private readonly ?BlogPlannerMoveConflictReason $plannerMoveReason = null,
    ) {
        parent::__construct($message, $code, $previous);
    }

    public static function forPublicationPlan(BlogPlanConflictReason $reason): self
    {
        return new self($reason->notice(), planReason: $reason);
    }

    public function publicationPlanNotice(): string
    {
        return ($this->planReason ?? BlogPlanConflictReason::PlanChanged)->notice();
    }
    public static function forPlannerMove(BlogPlannerMoveConflictReason $reason): self
    {
        return new self($reason->notice(), plannerMoveReason: $reason);
    }

    public function plannerMoveNotice(): string
    {
        return $this->plannerMoveReason?->notice()
            ?? 'The move could not be confirmed. Check the current planner before trying again.';
    }
}
