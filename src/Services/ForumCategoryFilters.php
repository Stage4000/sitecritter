<?php

declare(strict_types=1);

namespace App\Services;

/** Bounded directory input and local return links; never accepts a caller-supplied destination. */
final class ForumCategoryFilters
{
    /** @param array<string,string> $errors */
    private function __construct(
        public readonly string $search,
        public readonly string $status,
        public readonly ?int $before,
        public readonly string $searchValue,
        public readonly string $statusValue,
        public readonly array $errors
    ) {
    }

    public static function fromInput(mixed $search = null, mixed $status = null, mixed $before = null): self
    {
        $errors = [];
        $searchValue = is_string($search) && mb_check_encoding($search, 'UTF-8') ? mb_substr($search, 0, 320, 'UTF-8') : '';
        try {
            $name = ForumWorkspaceRules::text($search ?? '', 80, 'Search category names with up to 80 characters on one line.', false, false);
        } catch (\InvalidArgumentException $error) {
            $name = '';
            $errors['q'] = $error->getMessage();
        }
        $state = $status ?? 'all';
        $statusValue = is_string($state) && mb_check_encoding($state, 'UTF-8') ? mb_substr($state, 0, 80, 'UTF-8') : '';
        if (!is_string($state) || !in_array($state, ['all', 'active', 'archived'], true)) {
            $errors['status'] = 'Choose All categories, Active or Archived.';
            $state = 'all';
        }
        $cursor = null;
        if ($before !== null) {
            $cursor = (is_int($before) || (is_string($before) && preg_match('/^[1-9][0-9]*$/D', $before)))
                ? filter_var($before, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) : false;
            if ($cursor === false) {
                $errors['before'] = 'This category page is not valid. Filter categories again to start with the newest matches.';
                $cursor = null;
            }
        }
        return new self($name, $state, $cursor, $searchValue, $statusValue, $errors);
    }

    public function active(): bool
    {
        return $this->search !== '' || $this->status !== 'all';
    }

    /** Only validated fields enter links. Applying or clearing filters always starts at the newest page. */
    public function listUrl(int $serviceId, ?int $before = null, bool $keepCursor = true): string
    {
        return '/services/' . $serviceId . '/forum' . $this->query($before, $keepCursor);
    }

    public function categoryUrl(int $serviceId, ?int $categoryId): string
    {
        return '/services/' . $serviceId . '/forum/categories/' . ($categoryId ?? 'new') . $this->query();
    }

    public function moveUrl(int $serviceId, int $threadId, ?int $before = null, bool $keepCursor = true): string
    {
        return '/services/' . $serviceId . '/forum/threads/' . $threadId . '/move' . $this->query($before, $keepCursor);
    }

    private function query(?int $before = null, bool $keepCursor = true): string
    {
        $query = [];
        if ($this->search !== '') { $query['q'] = $this->search; }
        if ($this->status !== 'all') { $query['status'] = $this->status; }
        $cursor = $before ?? ($keepCursor ? $this->before : null);
        if ($cursor !== null) { $query['before'] = $cursor; }
        return $query === [] ? '' : '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
    }
}
