<?php

declare(strict_types=1);

namespace App\View;

/**
 * Compares saved page revisions only. Site settings, release checks and public
 * reachability are separate from this per-page record.
 *
 * @psalm-api Used in the customer Builder page list.
 */
enum BuilderPageVersion: string
{
    case Draft = 'Draft only';
    case Changed = 'Unpublished edits';
    case Published = 'Published revision';
    case Unknown = 'Check version';

    /** @param array<string,mixed> $page */
    public static function fromPage(array $page): self
    {
        $flag = $page['is_published'] ?? null;
        if (in_array($flag, [0, '0', false], true)) {
            // Withdrawal clears the flag but can leave the prior revision ID in place.
            return self::Draft;
        }
        if (!in_array($flag, [1, '1', true], true)) {
            return self::Unknown;
        }
        $current = self::revision($page['current_revision_id'] ?? null);
        $published = self::revision($page['published_revision_id'] ?? null);
        if ($current === null || $published === null) {
            return self::Unknown;
        }

        return $current === $published ? self::Published : self::Changed;
    }

    public function hasUnpublishedChanges(): bool
    {
        return $this === self::Draft || $this === self::Changed;
    }

    public static function revision(mixed $value): ?int
    {
        if (!is_int($value) && (!is_string($value) || preg_match('/\A[1-9][0-9]{0,18}\z/', $value) !== 1)) {
            return null;
        }
        $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        return $id === false ? null : $id;
    }
}
