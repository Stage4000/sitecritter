<?php
declare(strict_types=1);

namespace App\Services;

/** Local index only. Font binary delivery is independent of the catalog. */
final class BuilderGoogleFontCatalog
{
    /** @var array<string, array{0:string,1:string}>|null */
    private static ?array $families = null;

    /** @return array{0:string,1:string}|null */
    public static function find(string $id): ?array
    {
        return self::families()[$id] ?? null;
    }

    /**
     * Empty filters list all families; results are stable by catalog ID.
     * @return array{total:int,items:array<string,array{0:string,1:string}>}
     */
    public static function search(string $query = '', string $category = '', int $offset = 0, int $limit = 30): array
    {
        $query = strtolower(trim(substr($query, 0, 160)));
        $offset = max(0, $offset);
        $limit = min(100, max(1, $limit));
        $total = 0;
        $items = [];
        foreach (self::families() as $id => $metadata) {
            if ($category !== '' && $metadata[1] !== $category) continue;
            if ($query !== '' && !str_contains($id, str_replace(' ', '-', $query))) continue;
            if ($total >= $offset && count($items) < $limit) $items[$id] = $metadata;
            ++$total;
        }
        return ['total' => $total, 'items' => $items];
    }

    /** @return array<string, array{0:string,1:string}> */
    private static function families(): array
    {
        if (self::$families !== null) return self::$families;
        $raw = file_get_contents(dirname(__DIR__, 2) . '/public/assets/builder-google-fonts.json');
        if ($raw === false) throw new \RuntimeException('Unable to read the Builder font index.');
        $snapshot = json_decode($raw, true, 8, JSON_THROW_ON_ERROR);
        if (!is_array($snapshot) || !isset($snapshot['families']) || !is_array($snapshot['families'])) {
            throw new \UnexpectedValueException('Malformed Builder font index.');
        }
        $families = [];
        foreach ($snapshot['families'] as $id => $metadata) {
            if (!is_string($id) || !is_array($metadata) || count($metadata) !== 2
                || !isset($metadata[0], $metadata[1]) || !is_string($metadata[0]) || !is_string($metadata[1])
                || !preg_match('/\A[a-z0-9]+(?:-[a-z0-9]+)*\z/D', $id)
                || $id !== strtolower(str_replace(' ', '-', $metadata[0]))
                || !in_array($metadata[1], ['sans-serif', 'serif', 'display', 'handwriting', 'monospace'], true)
            ) throw new \UnexpectedValueException('Malformed Builder font entry.');
            $families[$id] = [$metadata[0], $metadata[1]];
        }
        return self::$families = $families;
    }
}
