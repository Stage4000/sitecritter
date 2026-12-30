<?php

declare(strict_types=1);

namespace App\View;

use App\Services\BuilderBlockStack;
use App\Services\BuilderInlineText;

final class BuilderLinkRepair
{
    // Never put the link text or destination into the editor URL. Without
    // a reliable source and saved revision, offer the ordinary page editor.
    public static function fragment(int $revision, ?int $block, ?int $phrase): string
    {
        if ($revision < 1 || $block === null || $block < 1 || $block > BuilderBlockStack::MAX_BLOCKS) {
            return '';
        }
        $target = '#design-' . $block . '-link-' . $revision;
        if ($phrase === null) return $target;
        if ($phrase < 1 || $phrase > BuilderInlineText::MAX_RUNS) return '';
        return $target . '-words-' . $phrase;
    }
}
