<?php

declare(strict_types=1);

namespace App\Support;

final class HtmlText
{
    public static function escape(?string $value): string
    {
        return htmlspecialchars($value ?? '', ENT_QUOTES, 'UTF-8');
    }
}
