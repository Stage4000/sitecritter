<?php
declare(strict_types=1);

namespace App\Services;

/** Stable original layout recipes. Only local Bootstrap column tokens reach the renderer. */
final class BuilderCompositionCatalog
{
    /** @var array{version: int, kits: list<array{string,string,string,string,list<array{string,string}>}>, designs: list<array{id:string,kit:int,rows:list<list<int>>,rhythm:string}>}|null */
    private static ?array $snapshot = null;

    /** @return array{version: int, kits: list<array{string,string,string,string,list<array{string,string}>}>, designs: list<array{id:string,kit:int,rows:list<list<int>>,rhythm:string}>} */
    public static function snapshot(): array
    {
        if (self::$snapshot !== null) return self::$snapshot;
        $bytes = file_get_contents(dirname(__DIR__, 2) . '/config/builder-compositions.json');
        if ($bytes === false) throw new \RuntimeException('Builder composition catalog is missing.');
        /** @var array{version: int, kits: list<array{string,string,string,string,list<array{string,string}>}>, designs: list<array{id:string,kit:int,rows:list<list<int>>,rhythm:string}>} $data */
        $data = json_decode($bytes, true, 16, JSON_THROW_ON_ERROR);
        return self::$snapshot = $data;
    }

    /** @return array{type:string,rows:list<list<int>>}|null */
    private static function recipe(mixed $id): ?array
    {
        if (!is_string($id) || !str_starts_with($id, 'composition-')) return null;
        $data = self::snapshot();
        foreach ($data['designs'] as $row) {
            if ($row['id'] === $id) return ['type'=>$data['kits'][$row['kit']][3], 'rows'=>$row['rows']];
        }
        return null;
    }

    public static function supports(mixed $id, ?string $type = null): bool
    {
        if (BuilderHeroCatalog::supports($id, $type) || BuilderAuthoredCatalog::supports($id, $type)) return true;
        $design = self::recipe($id);
        return $design !== null && ($type === null || $design['type'] === $type);
    }

    public static function decorate(string $html, string $type, mixed $id): string
    {
        $design = self::recipe($id);
        if ($design === null || $design['type'] !== $type || $html === '') return $html;
        $selectors = match ($type) {
            'cards' => ['builder-structured-list', '<article class="builder-entry">'],
            'process' => ['builder-structured-list', '<li class="builder-entry">'],
            'facts' => ['builder-fact-list', '<li>'],
            'features' => ['feature-list', '<li>'],
            'faq' => ['builder-faq-entries', '<details>'],
            default => null,
        };
        if ($selectors === null) return $html;
        [$listClass, $item] = $selectors;
        $split = explode('class="' . $listClass . '"', $html, 2);
        if (count($split) !== 2) return $html;
        [$before, $list] = $split;
        $spans = array_merge(...$design['rows']);
        $found = substr_count($list, $item);
        // Fewer entries use one per row rather than leaving a dangling half row.
        $index = 0;
        $new = preg_replace_callback('/' . preg_quote($item, '/') . '/', static function () use ($spans, $item, $found, &$index): string {
            $width = $found < count($spans) ? 12 : ($spans[$index++] ?? 12);
            $class = 'col-md-' . $width;
            return match ($item) {
                '<li>' => '<li class="' . $class . '">',
                '<details>' => '<details class="' . $class . '">',
                default => substr($item, 0, -2) . ' ' . $class . '">',
            };
        }, $list);
        if ($new === null || $found === 0) return $html;
        return $before . 'class="' . $listClass . ' row g-3" data-builder-bootstrap-grid="" data-builder-composition=""' . $new;
    }
}
