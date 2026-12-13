<?php

declare(strict_types=1);

use App\Services\ForumThreadChangeNotice;

return [
    'Forum thread validation notices preserve known guidance and do not expose unexpected exception details' => static function (): void {
        $validation = 'Enter a message of 1 to 6,000 characters.';
        test_assert_same($validation, ForumThreadChangeNotice::invalid(new InvalidArgumentException($validation)));
        test_assert_same('Review the thread form before trying again.',
            ForumThreadChangeNotice::invalid(new InvalidArgumentException('Synthetic internal detail')));
    },
];
