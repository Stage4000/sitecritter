<?php

declare(strict_types=1);

use App\Services\BuilderHeroStyles\Illustration;
use App\Services\FloralStarter;
use App\Services\ListeningRoomStarter;
use App\Services\PotteryStarter;
use Tests\Support\BuilderPublicationFixture;

require_once dirname(__DIR__) . '/Support/BuilderPublicationFixture.php';

return [
    'illustrated headers render fixed decorative artwork and give priority to the selected site photo' => static function (): void {
        $fixture = new BuilderPublicationFixture();
        try {
            $builder = $fixture->app->builder();
            $fixture->app->db()->pdo()->exec("INSERT INTO website_assets (website_id,public_path) VALUES (20,'/uploads/service-10/makers.png')");
            $scenes = [];
            foreach ([FloralStarter::pages(), PotteryStarter::pages(), ListeningRoomStarter::pages()] as $pages) {
                $hero = $pages[0]['content']['sections'][0];
                $print = Illustration::render($hero['style']);
                test_assert_true(str_starts_with($print, '<svg class="hero-print" aria-hidden="true" focusable="false"'));
                test_assert_same(0, preg_match('~(?:href=|url\(|\bid=|\bon[a-z]+=|<(?!(?:svg|g|path|ellipse|circle)\b)[a-z])~i', $print));
                test_assert_true(strlen($print) < 10000);
                $scenes[] = $print;
                $html = $builder->sectionPreviewHtml(1, 10, $hero);
                test_assert_same(1, substr_count($html, $print));
                test_assert_true(str_contains($html, $hero['heading']));

                $hero['image_url'] = '/uploads/service-10/makers.png';
                $hero['image_alt'] = 'Makers gathered around a workbench';
                $withPhoto = $builder->sectionPreviewHtml(1, 10, $hero);
                test_assert_true(str_contains($withPhoto, 'alt="Makers gathered around a workbench"'));
                test_assert_true(!str_contains($withPhoto, '<svg class="hero-print"'));
                $hero['image_url'] = $hero['image_alt'] = '';
                $hero['style']['illustrated'] = false;
                test_assert_true(!str_contains($builder->sectionPreviewHtml(1, 10, $hero), '<svg class="hero-print"'));
            }
            test_assert_count(3, array_unique($scenes));
            test_assert_same('', Illustration::render(['layout' => 'split', 'illustrated' => true]));
            test_assert_same('', Illustration::render(['layout' => 'hero-document-cover', 'illustrated' => 'true']));
        } finally {
            $fixture->cleanup();
        }
    },
];
