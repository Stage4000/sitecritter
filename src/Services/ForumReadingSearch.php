<?php

declare(strict_types=1);

namespace App\Services;

use InvalidArgumentException;

/**
 * Native literal search over what was already approved in a public Forum snapshot.
 *
 * @psalm-api Invoked by the registered public Forum routes.
 */
final class ForumReadingSearch
{
    public static function normalize(mixed $input): string
    {
        if ($input === null) {
            return '';
        }
        if (!is_string($input) || strlen($input) > 480 || !mb_check_encoding($input, 'UTF-8')
            || preg_match('/[\x00-\x1f\x7f]/', $input) !== 0
            || mb_strlen($input, 'UTF-8') > 120) {
            throw new InvalidArgumentException('Enter up to 120 characters of text to search discussions.');
        }
        return trim($input);
    }

    /**
     * @param list<array<mixed>> $threads approved reading snapshot only
     * @return list<array<mixed>>
     */
    public static function filter(array $threads, string $query, ?int $category): array
    {
        return array_values(array_filter($threads, static function (array $thread) use ($query, $category): bool {
            if (!is_string($thread['title'] ?? null) || !is_string($thread['body'] ?? null)
                || !is_int($thread['categoryId'] ?? null)) {
                throw new InvalidArgumentException('Reading snapshot is unavailable.');
            }
            return ($category === null || $thread['categoryId'] === $category)
                && ($query === '' || mb_stripos($thread['title'], $query, 0, 'UTF-8') !== false
                    || mb_stripos($thread['body'], $query, 0, 'UTF-8') !== false);
        }));
    }
}
