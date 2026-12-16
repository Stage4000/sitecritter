<?php

declare(strict_types=1);

namespace App\Services;

/** Release comparison is opt-in. No query may supply the versions to compare. */
enum BlogDraftFilter: string
{
    case All = 'all';
    case Changed = 'changed';
    case Missing = 'missing';
    case Matching = 'matching';

    public static function requested(mixed $check, mixed $filter): ?self
    {
        if ($filter === null) {
            return $check === '1' ? self::All : null;
        }
        $mode = is_string($filter) ? self::tryFrom($filter) : null;
        if ($check !== '1' || $mode === null) {
            throw new \InvalidArgumentException('Choose a filter on the selected release.');
        }
        return $mode;
    }

    /** @return array<string,string> */
    public function query(): array
    {
        return $this === self::All ? ['check_release' => '1']
            : ['check_release' => '1', 'release_filter' => $this->value];
    }

    /**
     * The verified manifest is bounded. Share one predicate between totals and
     * the list so a draft on a later page can match without scanning drafts in PHP.
     * @param array<int,int> $versions
     * @return array{string,array<string,int>}
     */
    public static function classification(array $versions): array
    {
        if (count($versions) > BlogReleaseRenderer::MAX_ARTICLES) {
            throw new \RuntimeException('Unexpected release size.');
        }
        if ($versions === []) {
            return ["'missing'", []];
        }
        $sql = 'CASE a.id';
        $bindings = [];
        $index = 0;
        foreach ($versions as $id => $version) {
            $sql .= " WHEN :selected_id_$index THEN CASE WHEN a.revision = :selected_version_$index
                THEN 'matching' ELSE 'changed' END";
            $bindings["selected_id_$index"] = $id;
            $bindings["selected_version_$index"] = $version;
            $index++;
        }
        return [$sql . " ELSE 'missing' END", $bindings];
    }
}
