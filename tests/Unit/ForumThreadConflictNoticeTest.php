<?php

declare(strict_types=1);

use App\Services\ForumThreadConflict;
use App\Services\ForumThreadConflictReason;

return [
    'Forum thread and reply conflicts keep their public recovery wording' => static function (): void {
        $cases = [
            [ForumThreadConflictReason::ModerationActionStale, 'Open a fresh copy to choose the current action.'],
            [ForumThreadConflictReason::FollowupFormStale, 'Open a fresh copy of this thread before changing follow-up.'],
            [ForumThreadConflictReason::ChangeFormStale, 'Open a fresh copy of this page before making a change.'],
            [ForumThreadConflictReason::RestoreReviewStale, 'Open a fresh review before confirming this restore.'],
            [ForumThreadConflictReason::ReplyDecisionFormStale, 'Open a fresh copy before confirming this decision.'],
            [ForumThreadConflictReason::ReplyDecisionChanged, 'This reply, thread or decision changed. Open a fresh copy and review it before confirming.'],
            [ForumThreadConflictReason::AnotherReplyDecisionSaved, 'Another decision was saved. Open a fresh copy to review the current state.'],
            [ForumThreadConflictReason::ReplyFormStale, 'Open a fresh copy before adding a reply.'],
            [ForumThreadConflictReason::ThreadChangedBeforeReply, 'The thread or category changed, was locked or was archived. Open a fresh copy to review it.'],
            [ForumThreadConflictReason::ReplyFormAlreadyUsed, 'This reply form has already been used. Open a fresh copy to check the saved replies.'],
            [ForumThreadConflictReason::ThreadWebsiteChanged, 'The thread or its website changed. Open a fresh copy before continuing.'],
            [ForumThreadConflictReason::CreateThreadFormStale, 'Open a fresh copy of the form before creating a thread.'],
            [ForumThreadConflictReason::CreateThreadCategoryChanged, 'The category changed. Open a fresh copy.'],
            [ForumThreadConflictReason::CreateThreadFormAlreadyUsed, 'This form has already been used. Check the thread list before starting another thread.'],
            [ForumThreadConflictReason::FollowupThreadStale, 'Open a fresh thread before changing its follow-up state.'],
            [ForumThreadConflictReason::FollowupStateChanged, 'The thread or its follow-up state changed. Open a fresh copy.'],
            [ForumThreadConflictReason::ThreadChangeStale, 'Open the thread again before making a change.'],
            [ForumThreadConflictReason::ThreadOrCategoryChanged, 'The thread or its category changed. Open a fresh copy before trying again.'],
            [ForumThreadConflictReason::OpeningHistoryChanged, 'The thread changed while opening its history. Open a fresh copy.'],
            [ForumThreadConflictReason::ReviewedVersionChanged, 'The reviewed opening or saved version changed. Open a fresh copy and review it again.'],
            [ForumThreadConflictReason::OpeningRestoreChanged, 'The opening changed. Nothing was restored.'],
            [ForumThreadConflictReason::RestoreThreadUnavailable, 'The thread or its category changed or is archived. Keep this version open and compare a fresh copy.'],
        ];
        test_assert_same(count($cases), count(ForumThreadConflictReason::cases()));
        foreach ($cases as [$reason, $expected]) {
            test_assert_same($expected, (new ForumThreadConflict($reason))->publicNotice());
        }
    },
];
