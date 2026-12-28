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
        private readonly ?BlogTopicsConflictReason $topicsReason = null,
        public readonly bool $builderChanged = false,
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

    public static function forTopicOrganization(BlogTopicsConflictReason $reason): self
    {
        return new self($reason->notice(), topicsReason: $reason);
    }

    public function topicOrganizationNotice(): string
    {
        return $this->topicsReason?->notice()
            ?? 'We could not confirm the changes. Check the current saved drafts before trying again.';
    }
}
