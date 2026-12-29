<?php

declare(strict_types=1);

namespace App\Services;

use DomainException;

/** Embed identical local rules in private previews and immutable checked files. */
final class BlogLookbookLayout
{
    public static function styles(): string
    {
        $css = file_get_contents(dirname(__DIR__, 2) . '/public/assets/blog-lookbook.css');
        if ($css === false || $css === '') {
            throw new DomainException('Lookbook stylesheet is unavailable.');
        }
        return $css;
    }
}
