<?php

declare(strict_types=1);

namespace App\View;

/** Only template-authored names are read. Controller input never creates PHP variables. */
final class ViewScope
{
    /** @param array<mixed> $data */
    public function __construct(public readonly string $template, private readonly array $data)
    {
    }

    /** @return list<mixed> */
    public function __invoke(string ...$keys): array
    {
        return array_map(fn (string $key): mixed => $this->data[$key] ?? null, array_values($keys));
    }
}
