<?php

declare(strict_types=1);

namespace App\Services;

/** Public registration guidance only. Always escape names on output, including existing accounts. */
final class SignupName
{
    public static function issue(string $name): ?string
    {
        // The form already handles required fields and the 255-character limit.
        if ($name === '' || strlen($name) > 1020) {
            return null;
        }

        if (preg_match('/[\p{Cc}\p{Zl}\p{Zp}]/u', $name) !== 0 || preg_match('/[^\p{C}\p{Z}\p{M}]/u', $name) !== 1) {
            return 'Enter a visible name on one line.';
        }

        // Target explicit web links and closing, attributed or self-closing
        // tags. Keep ordinary domains, angle brackets and punctuation usable.
        if (preg_match('~https?://|</[a-z][\w:-]*\s*>|<[a-z][\w:-]*(?:\s[^<>]*=[^<>]*|\s*/)>~i', $name) === 1) {
            return 'Remove website links and HTML. Keep just the name.';
        }

        return null;
    }
}
