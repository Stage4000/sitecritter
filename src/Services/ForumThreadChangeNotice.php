<?php

declare(strict_types=1);

namespace App\Services;

use InvalidArgumentException;

final class ForumThreadChangeNotice
{
    public static function invalid(InvalidArgumentException $error): string
    {
        return match ($error->getMessage()) {
            'Choose an action on this page.' => 'Choose an action on this page.',
            'Enter a thread title of 1 to 120 characters.' => 'Enter a thread title of 1 to 120 characters.',
            'Enter a message of 1 to 6,000 characters.' => 'Enter a message of 1 to 6,000 characters.',
            default => 'Review the thread form before trying again.',
        };
    }
}
