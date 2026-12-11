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
            throw new StoreProductValidation('Use ordinary text and one line per product unless a description is quoted. Tab characters and single carriage returns are not supported.');
        }
        if (str_ends_with($text, "\n")) {
            $text = substr($text, 0, -1);
        }
        $headerEnd = strpos($text, "\n");
        $header = $headerEnd === false ? $text : substr($text, 0, $headerEnd);
        if ($header !== self::HEADER) {
            throw new StoreProductValidation('Start with the template header: ' . self::HEADER . '.');
        }
        if ($headerEnd === false) {
            throw new StoreProductValidation('Add at least one product after the header.');
        }

        $products = [];
        $offset = $headerEnd + 1;
        $line = 2;
        $bytes = strlen($text);
        while ($offset <= $bytes) {
            if (count($products) >= self::MAX_ROWS) {
                throw new StoreProductValidation('Preview up to 50 product rows at a time.');
            }
            $lineNumber = $line;
            $values = self::row($text, $offset, $line);
            $products[] = ['line'=>$lineNumber, 'name'=>$values[0], 'sku'=>$values[1], 'price'=>$values[2], 'description'=>$values[3]];
        }
        return $products;
    }

    /** @return array{string,string,string,string} */
    private static function row(string $text, int &$offset, int &$line): array
    {
        $values = [];
        $value = '';
        $state = 'start';
        $lineNumber = $line;
        $invalid = static fn (): StoreProductValidation => new StoreProductValidation(
            'Line ' . $lineNumber . ' must contain four CSV cells. Put commas in quotes and double any quote inside a quoted cell.'
        );
        for ($length = strlen($text); $offset < $length; ++$offset) {
            $char = $text[$offset];
            if ($char === "\n") {
                ++$line;
                if ($state !== 'quoted') {
                    break;
                }
                if (count($values) !== 3) {
                    throw $invalid();
                }
            }
            if ($state === 'quoted') {
                if ($char !== '"') {
                    $value .= $char;
                } elseif (($text[$offset + 1] ?? null) === '"') {
                    $value .= '"';
                    ++$offset;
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
        // Consume the row separator, or past EOF so the caller stops.
        ++$offset;
        if ($state === 'quoted' || count($values) !== 3) {
            throw $invalid();
        }
        return [$values[0], $values[1], $values[2], $value];
    }
}
