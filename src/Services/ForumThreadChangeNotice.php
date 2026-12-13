<?php

declare(strict_types=1);

namespace App\Services;

use InvalidArgumentException;

final class ForumThreadChangeNotice
{
    public static function conflict(ForumThreadConflict $error): string
    {
        return match ($error->getMessage()) {
            'Open a fresh copy of the form before creating a thread.' => 'Open a fresh copy of the form before creating a thread.',
            'The category changed. Open a fresh copy.' => 'The category changed. Open a fresh copy.',
            'This form has already been used. Check the thread list before starting another thread.' => 'This form has already been used. Check the thread list before starting another thread.',
            'Open a fresh thread before changing its follow-up state.' => 'Open a fresh thread before changing its follow-up state.',
            'The thread or its follow-up state changed. Open a fresh copy.' => 'The thread or its follow-up state changed. Open a fresh copy.',
            'Open the thread again before making a change.' => 'Open the thread again before making a change.',
            'The thread or its category changed. Open a fresh copy before trying again.' => 'The thread or its category changed. Open a fresh copy before trying again.',
            'The thread or its website changed. Open a fresh copy before continuing.' => 'The thread or its website changed. Open a fresh copy before continuing.',
            'Open a fresh copy of this thread before changing follow-up.' => 'Open a fresh copy of this thread before changing follow-up.',
            'Open a fresh copy of this page before making a change.' => 'Open a fresh copy of this page before making a change.',
            default => 'The thread changed. Open a fresh copy before trying again.',
        };
    }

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
