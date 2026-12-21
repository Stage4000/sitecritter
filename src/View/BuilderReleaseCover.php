<?php

declare(strict_types=1);

namespace App\View;

use App\Services\BuilderLibraryMedia;
use DOMDocument;

/** One bounded, decorative photo from the checked homepage. Never resolve a URL or read an upload. */
final class BuilderReleaseCover
{
    public static function picture(mixed $files): ?string
    {
        $home = is_array($files) ? ($files['index.html'] ?? null) : null;
        if (!is_string($home) || !str_contains($home, '/media/')) {
            return null;
        }

        $document = new DOMDocument();
        if (!$document->loadHTML($home, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING)) {
            return null;
        }
        $main = $document->getElementsByTagName('main')->item(0);
        if ($main === null) {
            return null;
        }
        foreach ($main->getElementsByTagName('img') as $image) {
            $src = $image->getAttribute('src');
            if (!preg_match('~\A/media/([a-f0-9]{64})\.(webp|png|jpe?g)\z~D', $src, $match)) {
                continue;
            }
            $bytes = $files[substr($src, 1)] ?? null;
            if (!is_string($bytes) || $bytes === '') {
                return null;
            }
            if (strlen($bytes) > BuilderLibraryMedia::COVER_LIMIT) {
                // Never decode an oversized upload or resolve a customer-controlled URL.
                $bytes = $match[2] === 'webp' ? BuilderLibraryMedia::coverThumbnail($match[1], $bytes) : null;
                if ($bytes === null) return null;
            } elseif (!hash_equals($match[1], hash('sha256', $bytes))) {
                return null;
            }
            $mime = 'image/' . ($match[2] === 'jpg' ? 'jpeg' : $match[2]);
            $size = @getimagesizefromstring($bytes);
            if (!$size || $size['mime'] !== $mime || $size[0] < 320 || $size[1] < 160) {
                return null;
            }
            return 'data:' . $mime . ';base64,' . base64_encode($bytes);
        }
        return null;
    }
}
