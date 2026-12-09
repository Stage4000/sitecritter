<?php

declare(strict_types=1);

namespace App\Services;

/** Parses an explicit product-draft template, without importing worksheet IDs or changing Store data. */
final class StoreProductDraftSheet
{
    public const MAX_BYTES = 65536;
    public const MAX_ROWS = 50;
    public const HEADER = 'name,sku,price_usd,description';

    /** @return list<array{line:int, name:string, sku:string, price:string, description:string}> */
    public static function parse(mixed $raw): array
    {
        if (!is_string($raw) || strlen($raw) > self::MAX_BYTES || !mb_check_encoding($raw, 'UTF-8')) {
            throw new StoreProductValidation('Use UTF-8 CSV text no larger than 64 KiB.');
        }
        if (str_starts_with($raw, "\xEF\xBB\xBF")) {
            $raw = substr($raw, 3);
        }
        $text = str_replace("\r\n", "\n", $raw);
        if (preg_match('/[\x00-\x09\x0B-\x1F\x7F]/', $text) === 1) {
            throw new StoreProductValidation('Use ordinary text and one line per product. Tab characters and single carriage returns are not supported.');
        }
        if (str_ends_with($text, "\n")) {
            $text = substr($text, 0, -1);
        }
        $lines = explode("\n", $text, self::MAX_ROWS + 2);
        if (count($lines) > self::MAX_ROWS + 1) {
            throw new StoreProductValidation('Preview up to 50 product rows at a time.');
        }
        if ($lines[0] !== self::HEADER) {
            throw new StoreProductValidation('Start with the template header: ' . self::HEADER . '.');
        }
        if (count($lines) < 2) {
            throw new StoreProductValidation('Add at least one product after the header.');
        }
        $products = [];
        foreach (array_slice($lines, 1) as $index => $line) {
            $lineNumber = $index + 2;
            $values = self::row($line, $lineNumber);
            $products[] = ['line'=>$lineNumber, 'name'=>$values[0], 'sku'=>$values[1], 'price'=>$values[2], 'description'=>$values[3]];
        }
        return $products;
    }

    /** @return array{string,string,string,string} */
    private static function row(string $line, int $lineNumber): array
    {
        $values = [];
        $value = '';
        $state = 'start';
        $invalid = static fn (): StoreProductValidation => new StoreProductValidation(
            'Line ' . $lineNumber . ' must contain four CSV cells. Put commas in quotes and double any quote inside a quoted cell.'
        );
        for ($i = 0, $length = strlen($line); $i < $length; $i++) {
            $char = $line[$i];
            if ($state === 'quoted') {
                if ($char !== '"') {
                    $value .= $char;
                } elseif (($line[$i + 1] ?? null) === '"') {
                    $value .= '"';
                    ++$i;
                } else {
                    $state = 'closed';
                }
                continue;
            }
            if ($char === ',') {
                $values[] = $value;
                if (count($values) > 3) { throw $invalid(); }
                $value = '';
                $state = 'start';
            } elseif ($char === '"' && $state === 'start') {
                $state = 'quoted';
            } elseif ($char === '"' || $state === 'closed') {
                throw $invalid();
            } else {
                $value .= $char;
                $state = 'plain';
            }
        }
        if ($state === 'quoted' || count($values) !== 3) {
            throw $invalid();
        }
        return [$values[0], $values[1], $values[2], $value];
    }
}
