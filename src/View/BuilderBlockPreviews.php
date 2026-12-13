<?php

declare(strict_types=1);

namespace App\View;

/** Optional display metadata. Never add preview fields to a block's editable content.
 * @psalm-api Used by the block studio partial.
 */
final class BuilderBlockPreviews
{
    /**
     * @param list<array<string,mixed>> $catalog
     * @return list<array<string,mixed>>
     */
    public static function forPicker(array $catalog): array
    {
        $path = dirname(__DIR__, 2) . '/config/builder-block-previews.json';
        $json = is_readable($path) ? file_get_contents($path) : false;
        $manifest = is_string($json) ? json_decode($json, true, 8) : null;
        if (!is_array($manifest) || ($manifest['version'] ?? null) !== 1
            || ($manifest['columns'] ?? null) !== 6 || ($manifest['rows'] ?? null) !== 8
            || ($manifest['width'] ?? null) !== 384 || ($manifest['height'] ?? null) !== 240
            || !is_array($manifest['sheets'] ?? null) || !array_is_list($manifest['sheets'])) {
            return $catalog;
        }

        $index = [];
        foreach ($manifest['sheets'] as $number => $sheet) {
            if (!is_array($sheet) || ($sheet['file'] ?? null) !== 'block-layouts-' . ($number + 1) . '.webp'
                || !is_string($sheet['sha256'] ?? null) || !preg_match('/^[a-f0-9]{64}$/D', $sheet['sha256'])
                || !is_array($sheet['designs'] ?? null) || !array_is_list($sheet['designs'])
                || count($sheet['designs']) > 48) {
                continue;
            }
            /** @var mixed $pair */
            foreach ($sheet['designs'] as $slot => $pair) {
                if (is_array($pair) && is_string($pair[0] ?? null) && is_string($pair[1] ?? null)) {
                    $index[$pair[0]] = [$pair[1], [$number + 1, $slot, substr($sheet['sha256'], 0, 12)]];
                }
            }
        }

        // Match by stable ID and sample, never by position in the current catalog.
        foreach ($catalog as $position => $design) {
            $id = $design['id'] ?? null;
            if (!is_string($id) || !isset($index[$id]) || !is_array($design['content'] ?? null)) {
                continue;
            }
            [$fingerprint, $tile] = $index[$id];
            if (hash('sha256', json_encode($design['content'], JSON_THROW_ON_ERROR)) === $fingerprint) {
                $catalog[$position]['preview_tile'] = $tile;
            }
        }

        return $catalog;
    }
}
