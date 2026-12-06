<?php

declare(strict_types=1);

namespace App\Support;

/** Queues one-time feedback in the same session store used by the panel. */
final class FlashMessages
{
    public static function add(string $type, string $message): void
    {
        $queue = is_array($_SESSION['_flashes'] ?? null) ? $_SESSION['_flashes'] : [];
        $queue[] = ['type' => $type, 'message' => $message];
        $_SESSION['_flashes'] = $queue;
    }
}
