<?php

declare(strict_types=1);

use App\Services\StoreProductDraftSheet;
use App\Services\StoreProductValidation;

return [
    'Store draft sheet keeps quoted UTF-8 text and does not import data columns' => static function (): void {
        $input = "\xEF\xBB\xBF" . StoreProductDraftSheet::HEADER . "\r\n" . '"Café, ""blue""",ITEM_01,0.00,"Plain, quoted description"' . "\r\n" . 'Bowl,BOWL,12.34,';
        test_assert_same([
            ['line'=>2,'name'=>'Café, "blue"','sku'=>'ITEM_01','price'=>'0.00','description'=>'Plain, quoted description'],
            ['line'=>3,'name'=>'Bowl','sku'=>'BOWL','price'=>'12.34','description'=>''],
        ], StoreProductDraftSheet::parse($input));
    },
    'Store draft sheet rejects ambiguous columns and malformed rows as one batch' => static function (): void {
        foreach (['recorded at,product id', 'sku,name,price_usd,description', StoreProductDraftSheet::HEADER.',website'] as $header) {
            test_assert_throws(static fn () => StoreProductDraftSheet::parse($header."\nBowl,ONE,12.00,"),StoreProductValidation::class,'template header');
        }
        foreach (['"Bowl,ONE,12.00,', '"Bowl"extra,ONE,12.00,', 'B"owl,ONE,12.00,', 'Bowl,ONE,12.00', 'Bowl,ONE,12.00,,extra', ''] as $row) {
            test_assert_throws(static fn () => StoreProductDraftSheet::parse(StoreProductDraftSheet::HEADER."\nBowl,ONE,12.00,\n".$row."\n"),StoreProductValidation::class,'Line 3');
        }
    },
    'Store draft sheet limits bytes, rows and line endings before preview' => static function (): void {
        $header = StoreProductDraftSheet::HEADER;
        $row = "\nBowl,ONE,12.00,Description";
        test_assert_count(50, StoreProductDraftSheet::parse($header . str_repeat($row,50)));
        test_assert_throws(static fn () => StoreProductDraftSheet::parse($header . str_repeat($row,51)),StoreProductValidation::class,'50 product rows');
        test_assert_throws(static fn () => StoreProductDraftSheet::parse(str_repeat('a',65537)),StoreProductValidation::class,'64 KiB');
        test_assert_throws(static fn () => StoreProductDraftSheet::parse($header . "\nCaf\xFF,ONE,12.00,"),StoreProductValidation::class,'UTF-8');
        test_assert_throws(static fn () => StoreProductDraftSheet::parse($header . "\rBowl,ONE,12.00,"),StoreProductValidation::class,'one line');
        test_assert_throws(static fn () => StoreProductDraftSheet::parse($header),StoreProductValidation::class,'at least one');
    },
];
