<?php

declare(strict_types=1);

use App\Services\BuilderContentExport;
use App\Services\BuilderImportFailureMessage;
use App\Services\BuilderImportInputLimit;
use App\Services\BuilderProjectManifest;
use App\View\BuilderImportReview;
use App\Services\ImportService;

return [
    'Draft shortcuts require a receipt for the same site and current revision' => static function (): void {
        $website = ['id'=>20, 'service_id'=>10, 'pages'=>[]];
        $job = ['website_id'=>20, 'service_id'=>10, 'status'=>'partial', 'report'=>['draft_revisions'=>[]]];
        foreach (range(1, 5) as $id) {
            $website['pages'][] = ['website_id'=>20, 'id'=>$id, 'current_revision_id'=>(string) ($id + 10),
                'title'=>'Current ' . $id, 'slug'=>'/entry-' . $id];
            $job['report']['draft_revisions'][$id] = $id + 10;
        }
        $links = static fn (array $input): array => BuilderImportReview::pages($website, $input);
        test_assert_same([1,2,3], array_column($links($job), 'id'));
        foreach ([['website_id'=>21], ['service_id'=>11], ['status'=>'failed'], ['report'=>[]],
            ['report'=>['draft_revisions'=>[1=>'11', 2=>17]]]] as $variant) {
            test_assert_same([], $links($variant + $job));
        }
        $website['pages'][0]['website_id'] = 22;
        $website['pages'][1]['current_revision_id'] = 91;
        test_assert_same([3,4,5], array_column(BuilderImportReview::pages($website, $job), 'id'));
    },
    'Reference files and structured pages cannot turn into a successful text import' => static function (): void {
        $service = new ImportService(new App\Application([]));
        $extract = new ReflectionMethod(ImportService::class, 'extractPagesFromData');
        $valid = ['title'=>'Studio', 'slug'=>'/', 'text'=>'A pottery studio'];
        $copy = ['format'=>BuilderContentExport::FORMAT, 'version'=>1, 'pages'=>[$valid]];
        foreach ([$copy, [$copy], ['pages'=>[$valid, $copy]]] as $source) {
            test_assert_throws(static fn () => $extract->invoke($service, $source),
                RuntimeException::class, BuilderImportFailureMessage::CONTENT_COPY);
        }
        test_assert_throws(static fn () => $extract->invoke($service, ['format'=>BuilderProjectManifest::FORMAT]),
            RuntimeException::class, BuilderImportFailureMessage::PROJECT);
        foreach (['title','content','slug'] as $field) {
            $page = ['title'=>'New page', 'content'=>'Page text', 'slug'=>'/new'];
            $page[$field] = ['sections'=>[]];
            test_assert_throws(static fn () => $extract->invoke($service, ['pages'=>[$valid, $page]]),
                RuntimeException::class, BuilderImportFailureMessage::NESTED);
        }
        test_assert_same([$valid], $extract->invoke($service, ['data'=>['pages'=>[$valid]]]));
    },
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
