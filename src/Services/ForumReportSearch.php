<?php
declare(strict_types=1);

namespace App\Services;

/** Bounded literal search; malformed input must never broaden a report queue. */
final class ForumReportSearch
{
    private function __construct(
        public readonly string $term,
        public readonly string $value,
        public readonly string $error
    ) {}

    public static function fromInput(mixed $input = null): self
    {
        $value = is_string($input) && mb_check_encoding($input, 'UTF-8') ? mb_substr($input, 0, 320, 'UTF-8') : '';
        try {
            $term = ForumWorkspaceRules::text($input ?? '', 120, 'Search thread titles or report reasons with up to 120 characters on one line.', false, false);
            return new self($term, $value, '');
        } catch (\InvalidArgumentException $error) {
            return new self('', $value, $error->getMessage());
        }
    }

    public function pattern(): string
    {
        return '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $this->term) . '%';
    }
}
