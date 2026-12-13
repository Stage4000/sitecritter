<?php
declare(strict_types=1);

namespace App\Services;

use DomainException;

final class BlogPlannerInputNotice
{
    public static function browse(DomainException $error): string
    {
        $guidance = match ($error->getMessage()) {
            'Choose UTC or a named timezone for the planner.' => 'Choose UTC or a named timezone for the planner.',
            'Choose a real month between January 2000 and December 9998.' => 'Choose a real month between January 2000 and December 9998.',
            'Choose the agenda or calendar view.' => 'Choose the agenda or calendar view.',
            'Use a single-line title search of up to 80 characters.' => 'Use a single-line title search of up to 80 characters.',
            'Use the exact saved topic, up to 80 bytes.' => 'Use the exact saved topic, up to 80 bytes.',
            'Choose whether to show cancelled plans.' => 'Choose whether to show cancelled plans.',
            'Choose all, past or upcoming plan times.' => 'Choose all, past or upcoming plan times.',
            'Choose a day inside the displayed month.' => 'Choose a day inside the displayed month.',
            'Reopen the first page of saved plans.',
            'This plan page belongs to another month or timezone. Reopen the first page.' => 'Reopen the first page of saved plans.',
            'Reopen the first page of saved drafts.' => 'Reopen the first page of saved drafts.',
            default => 'Review the planner filters and try again.',
        };
        return $guidance . ' Showing this month in UTC so you can choose again.';
    }

    public static function move(DomainException $error): string
    {
        return match ($error->getMessage()) {
            'Your session expired. Reopen the planner to refresh it before reviewing plans.' => 'Your session expired. Reopen the planner to refresh it before reviewing plans.',
            'Choose between 1 and 20 saved plans to move.' => 'Choose between 1 and 20 saved plans to move.',
            'Choose each saved plan once.' => 'Choose each saved plan once.',
            'Choose a nonzero move of at most 365 calendar days.' => 'Choose a nonzero move of at most 365 calendar days.',
            'Review the exact changes and confirm the move before continuing.' => 'Review the exact changes and confirm the move before continuing.',
            'Review the selected plans again before moving them.' => 'Review the selected plans again before moving them.',
            'This review belongs to another website.' => 'This review belongs to another website.',
            'One or more selected plans are unavailable on this website.' => 'One or more selected plans are unavailable on this website.',
            'A selected plan was cancelled, changed, or has already passed. Review the selected plans individually before moving them.' => 'A selected plan was cancelled, changed, or has already passed. Review the selected plans individually before moving them.',
            'A selected plan would move into a repeated, missing or past local time. Nothing can move until you choose another day offset or review each plan individually.' => 'A selected plan would move into a repeated, missing or past local time. Nothing can move until you choose another day offset or review each plan individually.',
            default => 'The selected plans could not be moved. Choose another day offset or review each plan individually.',
        };
    }
}
