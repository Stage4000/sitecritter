<?php

declare(strict_types=1);

namespace App\Services;

use App\Application;

/** Structured price labels only. Never read product, order or billing records. */
final class BuilderSavedPrices
{
    private const PREFIX = 'prices:';

    public function __construct(private readonly Application $app) {}

    /**
     * @return array{site:string,settings:list<array<string,string>>,pages:list<array{hits:list<array<string,mixed>>, ...<string,mixed>}>,checked:int,skipped:int,next:string}
     */
    public function prices(int $actor, int $customer, int $service, string $identity, string $cursor = ''): array
    {
        // The offset counts cards, not matching text fields. Keep cursors separate.
        if ($cursor !== '' && (!str_starts_with($cursor, self::PREFIX) || $cursor === self::PREFIX)) {
            throw new BuilderPageValidationException(['cursor' => 'Open Review prices again to start at the first page.']);
        }
        $position = substr($cursor, strlen(self::PREFIX));
        $result = (new BuilderDraftWindow($this->app))->collect(
            $actor, $customer, $service, $identity, $position, self::cards(...)
        );
        if ($result['next'] !== '') $result['next'] = self::PREFIX . $result['next'];
        return $result;
    }

    /** @return \Generator<int, array{block:int,kind:string,label:string,target:string,card:array{name:string,price:string,note:string}}> */
    private static function cards(string $json, int $revision, int $offset): \Generator
    {
        foreach (BuilderBlockText::prices($json) as $i => $item) {
            if ($i < $offset) continue;
            // Select one complete field, measured in DOM UTF-16 code units.
            $pairs = preg_match_all('/[\x{10000}-\x{10FFFF}]/u', $item['text']);
            if ($pairs === false) throw new BuilderPageValidationException(['page' => 'Unreadable pricing card.']);
            $end = mb_strlen($item['text'], 'UTF-8') + $pairs;
            yield $i => [
                'block' => $item['block'], 'kind' => $item['kind'], 'label' => $item['label'],
                'target' => '#design-' . $item['block'] . "-find-$revision-" . $item['path'] . "-0-$end",
                'card' => $item['card'],
            ];
        }
    }
}
