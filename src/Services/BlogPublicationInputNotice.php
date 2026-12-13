<?php
declare(strict_types=1);

namespace App\Services;

use DomainException;

final class BlogPublicationInputNotice
{
    public static function save(DomainException $error): string
    {
        return match ($error->getMessage()) {
            'Reopen this page to refresh your session, then try again.' => 'Reopen this page to refresh your session, then try again.',
            'Invalid identifier.' => 'Invalid identifier.',
            'Check the time again before saving your plan.' => 'Check the time again before saving your plan.',
            'Choose whether to save or cancel the publication plan.' => 'Choose whether to save or cancel the publication plan.',
            'Check a future time with one UTC result before saving your plan.' => 'Check a future time with one UTC result before saving your plan.',
            'Article unavailable.' => 'Article unavailable.',
            'Website articles unavailable.' => 'Website articles unavailable.',
            default => self::time($error),
        };
    }

    public static function preview(DomainException $error): string
    {
        return self::time($error) . ' Correct the fields below, then check again.';
    }

    private static function time(DomainException $error): string
    {
        return match ($error->getMessage()) {
            'Choose a named timezone, such as Europe/London or UTC.' => 'Choose a named timezone, such as Europe/London or UTC.',
            'Enter a valid date and time in YYYY-MM-DDTHH:MM format.' => 'Enter a valid date and time in YYYY-MM-DDTHH:MM format.',
            'Enter a real calendar date and a time from 00:00 to 23:59.' => 'Enter a real calendar date and a time from 00:00 to 23:59.',
            'The converted UTC date is outside the supported calendar.' => 'The converted UTC date is outside the supported calendar.',
            default => 'Review the publication plan again.',
        };
    }
}
