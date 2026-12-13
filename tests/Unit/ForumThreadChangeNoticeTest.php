<?php

declare(strict_types=1);

use App\Services\ForumThreadChangeNotice;
use App\Services\ForumThreadConflict;

return [
    'Forum thread notices preserve known guidance and do not expose unexpected exception details' => static function (): void {
        $conflict = 'The thread or its follow-up state changed. Open a fresh copy.';
        $validation = 'Enter a message of 1 to 6,000 characters.';
        test_assert_same($conflict, ForumThreadChangeNotice::conflict(new ForumThreadConflict($conflict)));
        test_assert_same($validation, ForumThreadChangeNotice::invalid(new InvalidArgumentException($validation)));
        test_assert_same('The thread changed. Open a fresh copy before trying again.',
            ForumThreadChangeNotice::conflict(new ForumThreadConflict('Synthetic internal detail')));
        test_assert_same('Review the thread form before trying again.',
            ForumThreadChangeNotice::invalid(new InvalidArgumentException('Synthetic internal detail')));
    },
];
