<?php

declare(strict_types=1);

namespace App\Services;

/**
 * A site icon is either a typed mark or a 64px square of RGBA pixels.
 * Never accept SVG, URLs, source images or encoded image files from the editor.
 *
 * @phpstan-type Icon array{type:'initials'|'symbol',value:string,shape:string,color:string}|array{type:'picture',value:string}
 * @psalm-type Icon array{type:'initials'|'symbol',value:string,shape:string,color:string}|array{type:'picture',value:string}
 */
final class BuilderSiteIcon
{
    public const SIZE = 64;
    private const PIXELS = self::SIZE * self::SIZE * 4;
    public const ENCODED_SIZE = 21848; // 4 * ceil(PIXELS / 3)

    // The buttons and the generated icon use the same 24 × 24 artwork.
    public const SYMBOLS = [
        'spark' => 'M12 0C13.6 8 16 10.4 24 12c-8 1.6-10.4 4-12 12C10.4 16 8 13.6 0 12 8 10.4 10.4 8 12 0Z',
        'flower' => 'M8 6a4 4 0 1 1 8 0 4 4 0 1 1 4 7 4 4 0 1 1-6 6 4 4 0 1 1-7-1 4 4 0 1 1-3-7A4 4 0 1 1 8 6ZM9 12a3 3 0 1 0 6 0 3 3 0 1 0-6 0Z',
        'leaf' => 'M22 1C9 3 1 5 3 16L1 22l3-1L17 7 7 20C20 24 24 11 22 1Z',
        'heart' => 'M12 22 3 13C-4 5 6-3 12 5c6-8 16 0 9 8Z',
        'peak' => 'm0 21 8-15 3 6 5-10 8 19Zm12-7 4-2 4 2-4-7Z',
        'wave' => 'M0 6q6-6 12 0t12 0v4q-6 6-12 0T0 10Zm0 9q6-6 12 0t12 0v4q-6 6-12 0T0 19Z',
        'house' => 'M1 11 12 1l11 10v2h-3v9h-6v-7h-4v7H4v-9H1Z',
        'cup' => 'M2 4h18a4 4 0 0 1 0 10h-3a8 8 0 0 1-15-4ZM18 7v4h2a2 2 0 0 0 0-4ZM1 19h20v3H1Z',
        'camera' => 'M3 5h4l2-3h6l2 3h4q2 0 2 2v12q0 2-2 2H3q-2 0-2-2V7q0-2 2-2Zm3 8a6 6 0 1 0 12 0 6 6 0 1 0-12 0Zm3 0a3 3 0 1 0 6 0 3 3 0 1 0-6 0Z',
        'bolt' => 'M13 0 2 14h8L8 24l14-15h-9l3-9Z',
        'bag' => 'M3 7h4V6a5 5 0 0 1 10 0v1h4l2 15H1Zm7 0h4V6a2 2 0 0 0-4 0Z',
        'book' => 'M1 3q5-1 9.5 2v16Q6 18 1 19Zm22 0q-5-1-9.5 2v16Q18 18 23 19Z',
        'diamond' => 'M0 9 6 2h12l6 7-12 14Zm8 1 4 9 4-9Zm0-3h8l-4-4Z',
        'compass' => 'M1 12a11 11 0 1 0 22 0 11 11 0 1 0-22 0Zm5 6 3-9 9-3-3 9Zm4-6a2 2 0 1 0 4 0 2 2 0 1 0-4 0Z',
        'music' => 'M9 5 22 1v15a4.5 4.5 0 1 1-3-4.2V6l-7 2v10a5 5 0 1 1-3-4.6Z',
        'bread' => 'M4 13C-3 9 2 2 8 3c2-3 6-3 8 0 6-1 11 6 4 10v9H4Zm5-7-3 6h3l3-6Zm6 0-3 6h3l3-6Z',
        'paw' => 'M1 10a2.5 3 0 1 0 5 0 2.5 3 0 1 0-5 0Zm5-5a2.5 3.5 0 1 0 5 0 2.5 3.5 0 1 0-5 0Zm7 0a2.5 3.5 0 1 0 5 0 2.5 3.5 0 1 0-5 0Zm5 5a2.5 3 0 1 0 5 0 2.5 3 0 1 0-5 0ZM5 16q7-12 14 0c5 9-4 5-7 5s-12 4-7-5Z',
        'sun' => 'm12 0 3 4 6-1-1 6 4 3-4 3 1 6-6-1-3 4-3-4-6 1 1-6-4-3 4-3-1-6 6 1ZM7 12a5 5 0 1 0 10 0 5 5 0 1 0-10 0Z',
    ];

    /** @return Icon|null */
    public static function stored(mixed $input): ?array
    {
        if (!is_array($input) || !is_string($input['value'] ?? null)) {
            return null;
        }
        $type = $input['type'] ?? null;
        $value = $input['value'];
        if ($type === 'picture') {
            if (count($input) !== 2 || strlen($value) !== self::ENCODED_SIZE) {
                return null;
            }
            $pixels = base64_decode($value, true);
            if ($pixels === false || strlen($pixels) !== self::PIXELS || base64_encode($pixels) !== $value) {
                return null;
            }
            for ($i = 3; $i < self::PIXELS; $i += 4) {
                if ($pixels[$i] !== "\0") {
                    return ['type' => 'picture', 'value' => $value];
                }
            }
            return null;
        }
        if (count($input) !== 4 || !is_string($input['shape'] ?? null)
            || !in_array($input['shape'], ['soft', 'square', 'circle'], true)
            || !is_string($input['color'] ?? null) || !preg_match('/\A(?:accent|#[0-9a-f]{6})\z/', $input['color'])
            || ($type !== 'initials' && $type !== 'symbol')
            || ($type === 'initials' && !preg_match('/\A[\p{L}\p{N}]{1,2}\z/u', $value))
            || ($type === 'symbol' && !isset(self::SYMBOLS[$value]))) {
            return null;
        }
        return ['type' => $type, 'value' => $value, 'shape' => $input['shape'], 'color' => $input['color']];
    }

    /** @param callable(string):string $contrast */
    public static function tag(mixed $value, string $accent, callable $contrast): string
    {
        $icon = self::stored($value);
        if ($icon === null) {
            return '';
        }
        if ($icon['type'] === 'picture') {
            $type = 'image/png';
            $size = self::SIZE . 'x' . self::SIZE;
            $bytes = self::png(base64_decode($icon['value']));
        } else {
            $type = 'image/svg+xml';
            $size = 'any';
            $color = $icon['color'] === 'accent' ? BuilderSiteSettings::fullAccent($accent) : $icon['color'];
            $ink = $contrast($color);
            $radius = match ($icon['shape']) { 'circle' => 32, 'square' => 0, default => 15 };
            $mark = $icon['value'];
            if ($icon['type'] === 'symbol') {
                $path = self::SYMBOLS[$mark];
                $content = '<path transform="translate(11 11) scale(1.75)" fill-rule="evenodd" d="' . $path . '"/>';
            } else {
                $font = mb_strlen($mark, 'UTF-8') === 1 ? 43 : 30;
                $content = '<text x="32" y="33" text-anchor="middle" dominant-baseline="central" font-family="sans-serif"'
                    . ' font-weight="800" font-size="' . $font . '">' . $mark . '</text>';
            }
            $bytes = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64" width="64" height="64">'
                . '<rect width="64" height="64" rx="' . $radius . '" fill="' . $color . '"/>'
                . '<g fill="' . $ink . '">' . $content . '</g></svg>';
        }
        return "\n    " . '<link rel="icon" type="' . $type . '" sizes="' . $size . '" href="data:' . $type . ';base64,' . base64_encode($bytes) . '">';
    }

    // Fixed dimensions and unfiltered RGBA rows. No source metadata, file
    // decoding, network access or optional image extensions on the server.
    private static function png(string $pixels): string
    {
        $chunk = static fn (string $type, string $body): string =>
            pack('N', strlen($body)) . $type . $body . pack('N', crc32($type . $body));
        $header = pack('NNCCCCC', self::SIZE, self::SIZE, 8, 6, 0, 0, 0);
        $rows = "\0" . implode("\0", str_split($pixels, self::SIZE * 4));
        $data = gzcompress($rows);
        if ($data === false) {
            throw new \RuntimeException('The site icon could not be prepared.');
        }
        return "\x89PNG\r\n\x1a\n" . $chunk('IHDR', $header) . $chunk('IDAT', $data) . $chunk('IEND', '');
    }
}
