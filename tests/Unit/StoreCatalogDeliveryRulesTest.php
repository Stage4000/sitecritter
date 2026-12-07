<?php

declare(strict_types=1);

use App\Services\StoreCatalogQuery;
use App\Services\StoreCatalogUrls;

return [
    'Public catalog addresses are pinned to verified application origins and canonical approved media paths' => static function (): void {
        $key = str_repeat('a', 32);
        $sha = str_repeat('b', 64);
        test_assert_same('https://test.sitecritter.com/store/' . $key, StoreCatalogUrls::publicUrl('https://test.sitecritter.com/', $key));
        test_assert_same('/store/' . $key . '/media/' . $sha . '.png', StoreCatalogUrls::mediaPath($key, $sha, 'png'));
        foreach (['https://owner:secret@example.invalid', 'https://example.invalid/?return=https://other.invalid', 'https://example.invalid/path',
            'http://example.invalid', '//example.invalid', 'https://example.invalid#fragment', "https://example.invalid\r\nHost:other.invalid"] as $origin) {
            test_assert_throws(fn () => StoreCatalogUrls::publicUrl($origin, $key), InvalidArgumentException::class);
        }
        foreach ([['../' . $key, $sha, 'png'], [$key, '../' . $sha, 'png'], [$key, strtoupper($sha), 'png'],
            [$key, $sha, 'svg'], [$key, $sha, 'png/../../secret']] as [$publication, $digest, $extension]) {
            test_assert_throws(fn () => StoreCatalogUrls::mediaPath($publication, $digest, $extension), InvalidArgumentException::class);
        }
    },
    'Native catalog search accepts bounded literal Unicode names and refuses malformed search or page fallbacks' => static function (): void {
        test_assert_same(['q' => 'Ω bolts', 'page' => 1, 'sort' => 'catalog'], StoreCatalogQuery::normalize('  Ω bolts  ', null));
        test_assert_same(['q' => str_repeat('🙂', 120), 'page' => 5, 'sort' => 'catalog'], StoreCatalogQuery::normalize(str_repeat('🙂', 120), '5'));
        foreach ([['q', '0'], ['q', '6'], ['q', '01'], ['q', []], ['q', true], ['q', 1.0],
            [str_repeat('🙂', 121), 1], [[1], 1], ["broken\xff", 1], ["name\nheader", 1]] as [$q, $page]) {
            test_assert_throws(fn () => StoreCatalogQuery::normalize($q, $page), InvalidArgumentException::class);
        }
    },
    'published Store sorting uses exact USD amounts and keeps stock order out of ties' => static function (): void {
        $items = [['id'=>1,'name'=>'Bracket 10','price'=>'9.99'],['id'=>2,'name'=>'Bracket 2','price'=>'10.00'],
            ['id'=>3,'name'=>'Bracket 1','price'=>'0.00'],['id'=>4,'name'=>'Largest bracket','price'=>'99999999.99'],
            ['id'=>5,'name'=>'Bracket 20','price'=>'9.99']];
        $ids = static fn (string $sort): array => array_column(StoreCatalogQuery::sorted($items,$sort),'id');
        test_assert_same([1,2,3,4,5],$ids('catalog'));
        test_assert_same([3,2,1,5,4],$ids('name'));
        test_assert_same([3,1,5,2,4],$ids('price-low'));
        test_assert_same([4,2,1,5,3],$ids('price-high'));
        foreach (['cost','qty',['price-low']] as $invalid) {
            test_assert_throws(fn()=>StoreCatalogQuery::normalize(null,null,$invalid),InvalidArgumentException::class);
        }
        test_assert_same('price-low',StoreCatalogQuery::normalize('bracket',2,'price-low')['sort']);
    },
];
