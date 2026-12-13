<?php

declare(strict_types=1);

namespace App\Services;

enum ForumThreadConflictReason: string
{
    case ModerationActionStale = 'Open a fresh copy to choose the current action.';
    case FollowupFormStale = 'Open a fresh copy of this thread before changing follow-up.';
    case ChangeFormStale = 'Open a fresh copy of this page before making a change.';
    case RestoreReviewStale = 'Open a fresh review before confirming this restore.';
    case ReplyDecisionFormStale = 'Open a fresh copy before confirming this decision.';
    case ReplyDecisionChanged = 'This reply, thread or decision changed. Open a fresh copy and review it before confirming.';
    case AnotherReplyDecisionSaved = 'Another decision was saved. Open a fresh copy to review the current state.';
    case ReplyFormStale = 'Open a fresh copy before adding a reply.';
    case ThreadChangedBeforeReply = 'The thread or category changed, was locked or was archived. Open a fresh copy to review it.';
    case ReplyFormAlreadyUsed = 'This reply form has already been used. Open a fresh copy to check the saved replies.';
    case ThreadWebsiteChanged = 'The thread or its website changed. Open a fresh copy before continuing.';
    case CreateThreadFormStale = 'Open a fresh copy of the form before creating a thread.';
    case CreateThreadCategoryChanged = 'The category changed. Open a fresh copy.';
    case CreateThreadFormAlreadyUsed = 'This form has already been used. Check the thread list before starting another thread.';
    case FollowupThreadStale = 'Open a fresh thread before changing its follow-up state.';
    case FollowupStateChanged = 'The thread or its follow-up state changed. Open a fresh copy.';
    case ThreadChangeStale = 'Open the thread again before making a change.';
    case ThreadOrCategoryChanged = 'The thread or its category changed. Open a fresh copy before trying again.';
    case OpeningHistoryChanged = 'The thread changed while opening its history. Open a fresh copy.';
    case ReviewedVersionChanged = 'The reviewed opening or saved version changed. Open a fresh copy and review it again.';
    case OpeningRestoreChanged = 'The opening changed. Nothing was restored.';
    case RestoreThreadUnavailable = 'The thread or its category changed or is archived. Keep this version open and compare a fresh copy.';
}
