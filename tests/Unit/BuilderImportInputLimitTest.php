<?php

declare(strict_types=1);

use App\Services\BuilderImportInputLimit;
use App\Services\ImportService;

return [
    'The exact standalone HTML size limit is accepted and oversized stored sources are refused' => static function (): void {
        $source = tempnam(sys_get_temp_dir(), 'sc-html-limit-');
        test_assert_true(is_string($source));
        try {
            file_put_contents($source, str_repeat('x', 1048576));
            test_assert_same(1048576, strlen(BuilderImportInputLimit::readText($source,'htm')));
            file_put_contents($source,'x',FILE_APPEND);
            test_assert_throws(static fn () => BuilderImportInputLimit::readText($source,'html'),
                RuntimeException::class, BuilderImportInputLimit::TOO_LARGE);
        } finally {
            unlink($source);
        }
    },
    'Nested JSON entries cannot exceed the same shared draft page budget' => static function (): void {
        $service = new ImportService(new App\Application([]));
        $extract = new ReflectionMethod(ImportService::class,'extractPagesFromData');
        $pages = static fn (int $start,int $end): array => array_map(
            static fn (int $id): array => ['title'=>'Synthetic page '.$id,'slug'=>'page-'.$id],
            range($start,$end)
        );
        $first = ['pages'=>$pages(1,50)];
        test_assert_same(100,count($extract->invoke($service,['pages'=>$pages(1,100)])));
        test_assert_throws(static fn () => $extract->invoke($service,[$first,['pages'=>$pages(51,101)]]),
            RuntimeException::class, BuilderImportInputLimit::TOO_MANY_PAGES);
    },
];
