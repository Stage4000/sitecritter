<?php

declare(strict_types=1);

namespace Tests\Support;

/** Lossless fixture transport: store repeated renderer-owned styles once. */
final class BuilderFixtureDocuments
{
    /** @var array<string,string> */
    private array $styles = [];

    /** @return array{parts:list<string|array{style:string}>,sha256:string} */
    public function capture(string $html): array
    {
        $split = preg_split('/(<style\b[^>]*>.*?<\/style>)/is', $html, -1, PREG_SPLIT_DELIM_CAPTURE);
        if ($split === false) {
            throw new \RuntimeException('Cannot capture Builder fixture document.');
        }
        $parts = [];
        foreach ($split as $index => $part) {
            if ($index % 2 === 0) {
                $parts[] = $part;
                continue;
            }
            $key = hash('sha256', $part);
            if (isset($this->styles[$key]) && $this->styles[$key] !== $part) {
                throw new \RuntimeException('Builder fixture style identity collision.');
            }
            $this->styles[$key] = $part;
            $parts[] = ['style' => $key];
        }
        return ['parts' => $parts, 'sha256' => hash('sha256', $html)];
    }

    /** @return array<string,string> */
    public function styles(): array
    {
        return $this->styles;
    }
}
