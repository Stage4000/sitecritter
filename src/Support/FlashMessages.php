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

    /** @return list<array{type:string,message:string}> */
    public static function consume(): array
    {
        $queue = is_array($_SESSION['_flashes'] ?? null) ? $_SESSION['_flashes'] : [];
        unset($_SESSION['_flashes']);

        return array_reduce($queue, self::appendValid(...), []);
    }

    /**
     * @param list<array{type:string,message:string}> $valid
     * @return list<array{type:string,message:string}>
     */
    private static function appendValid(array $valid, mixed $entry): array
    {
        if (is_array($entry) && is_string($entry['type'] ?? null) && is_string($entry['message'] ?? null)) {
            $valid[] = ['type' => $entry['type'], 'message' => $entry['message']];
        }
        return $valid;
    }
}
