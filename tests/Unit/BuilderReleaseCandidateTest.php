<?php

declare(strict_types=1);

use App\Services\BuilderReleaseAssets;
use App\Services\BuilderReleaseCandidate;
use App\Services\BuilderService;
use Tests\Support\BuilderSocialLinksFixture;

require_once dirname(__DIR__) . '/Support/BuilderSocialLinksFixture.php';

$withBuilderRelease = static function (callable $test): void {
    $fixture = new BuilderSocialLinksFixture();
    try {
        $app = $fixture->application();
        $builder = $app->builder();
        $builder->saveDraft(1, 10, $fixture->homePageId, [
            'title' => 'Sample homepage', 'slug' => '/', 'is_homepage' => 1,
            'hero_heading' => 'Welcome', 'hero_body' => 'Information for our community.',
        ], null);
        $builder->saveDraft(1, 10, $fixture->contactPageId, [
            'title' => 'Contact', 'slug' => '/contact', 'hero_heading' => 'Contact the team',
            'hero_body' => 'Our regular hours are listed here.',
        ], null);
        $test($builder, $app, $fixture);
    } finally {
        unset($builder, $app);
        gc_collect_cycles();
        $fixture->cleanup();
    }
};

return [
    'Builder release captures deterministic canonical pages sitemap and flattened redirects' => static function () use ($withBuilderRelease): void {
        $withBuilderRelease(static function (BuilderService $builder, App\Application $app, BuilderSocialLinksFixture $fixture): void {
            $pdo = $app->db()->pdo();
            $origin = 'https://sample-site.invalid';
            $published = $fixture->root . '/published/index.html';
            file_put_contents($published, 'previously served bytes');
            $builder->updateWebsiteSettings(1, 10, [
                'website_name' => 'Harbor Notes', 'accent_color' => '#863', 'footer_text' => 'The public footer',
            ], 1);
            $writes = $pdo->query('SELECT total_changes()')->fetchColumn();
            $one = $builder->buildWebsiteRelease(1, 10, $origin, "/old -> /middle\n/middle -> /contact");
            $two = $builder->buildWebsiteRelease(1, 10, $origin, "/middle -> /contact/\n/old/ -> /middle");
            test_assert_same($one, $two);
            test_assert_same(hash('sha256', $one['manifestJson']), $one['id']);
            $manifest = json_decode($one['manifestJson'], true, 512, JSON_THROW_ON_ERROR);
            test_assert_same(['website_id' => 20, 'service_id' => 10, 'customer_id' => 1, 'origin' => $origin], $manifest['site']);
            test_assert_same(['name' => 'Harbor Notes', 'accent' => '#863', 'footer_text' => 'The public footer'], $manifest['appearance']);
            test_assert_same([['from' => '/middle', 'to' => '/contact/'], ['from' => '/old', 'to' => '/contact/']], $manifest['redirects']);
            BuilderReleaseAssets::verify($one);
            $previousManifest = $manifest;
            unset($previousManifest['appearance']);
            $previous = $one;
            $previous['manifestJson'] = json_encode($previousManifest, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
            $previous['id'] = hash('sha256', $previous['manifestJson']);
            BuilderReleaseAssets::verify($previous);
            test_assert_same(null, BuilderReleaseAssets::approvedAppearance($previousManifest));
            $incorrectManifest = $manifest;
            $incorrectManifest['appearance']['accent'] = 'invalid color';
            $incorrect = $one;
            $incorrect['manifestJson'] = json_encode($incorrectManifest, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
            $incorrect['id'] = hash('sha256', $incorrect['manifestJson']);
            test_assert_throws(fn () => BuilderReleaseAssets::verify($incorrect), RuntimeException::class, 'Release website appearance');
            foreach ([
                ['from' => '/old/', 'to' => '/contact/'],
                ['from' => '/old', 'to' => '/contact'],
                ['from' => '/old', 'to' => '/contact//'],
            ] as $badRule) {
                $invalidManifest = $manifest;
                $invalidManifest['redirects'][1] = $badRule;
                $invalid = $one;
                $invalid['manifestJson'] = json_encode($invalidManifest, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
                $invalid['id'] = hash('sha256', $invalid['manifestJson']);
                test_assert_throws(fn () => BuilderReleaseAssets::verify($invalid), RuntimeException::class, 'Release redirect binding');
            }
            test_assert_same([$origin . '/', $origin . '/contact/'], array_column($manifest['pages'], 'canonical'));
            test_assert_same(['contact/index.html', 'index.html', 'sitemap.xml'], array_keys($one['files']));
            foreach ($one['files'] as $file => $body) {
                test_assert_same(['size' => strlen($body), 'sha256' => hash('sha256', $body)], $manifest['files'][$file]);
            }
            test_assert_true(str_contains($one['files']['contact/index.html'], '<link rel="canonical" href="' . $origin . '/contact/">'));
            test_assert_true(str_contains($one['files']['index.html'], 'href="/contact/"'));
            test_assert_true(str_contains($one['files']['sitemap.xml'], '<loc>' . $origin . '/contact/</loc>'));
            test_assert_true(!str_contains($one['files']['sitemap.xml'], '/old'));
            test_assert_same($writes, $pdo->query('SELECT total_changes()')->fetchColumn());
            test_assert_same('previously served bytes', file_get_contents($published));
            test_assert_true(!str_contains($builder->previewHtml(1, 10, $fixture->contactPageId), 'rel="canonical"'));
            test_assert_throws(fn () => $builder->buildWebsiteRelease(2, 10, $origin, ''), RuntimeException::class);
        });
    },
    'Builder release requires the saved homepage marker and root address to identify the same page' => static function () use ($withBuilderRelease): void {
        $withBuilderRelease(static function (BuilderService $builder, App\Application $app, BuilderSocialLinksFixture $fixture): void {
            $pdo = $app->db()->pdo();
            $origin = 'https://sample-site.invalid';
            $release = new BuilderReleaseCandidate($app->managedContentPaths());
            $mustNotRender = static function (): string { throw new LogicException('An ambiguous homepage reached rendering.'); };
            $published = $fixture->root . '/published/index.html';
            file_put_contents($published, 'unchanged synthetic public site');
            $before = $builder->buildWebsiteRelease(1,10,$origin,'');
            $pages = $builder->websiteForCustomerService(1,10)['website']['pages'];
            foreach ([[0,0], [1,1], [0,1], [null,0], [1,'01']] as [$root,$other]) {
                $changed = $pages;
                foreach ($changed as &$page) {
                    $page['is_homepage'] = $page['slug'] === '/' ? $root : $other;
                }
                unset($page);
                test_assert_throws(fn () => $release->build(20,10,1,$origin,$changed,'',$mustNotRender),
                    RuntimeException::class,'exactly one saved homepage');
            }

            $change = $pdo->prepare('UPDATE website_pages SET is_homepage=0 WHERE id=?');
            $change->execute([$fixture->homePageId]);
            $writes = $pdo->query('SELECT total_changes()')->fetchColumn();
            test_assert_throws(fn () => $builder->buildWebsiteRelease(1,10,$origin,''), RuntimeException::class,'exactly one saved homepage');
            test_assert_same($writes,$pdo->query('SELECT total_changes()')->fetchColumn());
            test_assert_same('unchanged synthetic public site',file_get_contents($published));
            $pdo->prepare('UPDATE website_pages SET is_homepage=1 WHERE id=?')->execute([$fixture->homePageId]);
            test_assert_same($before,$builder->buildWebsiteRelease(1,10,$origin,''));
        });
    },
    'Builder release refuses invalid origins redirect source collisions and protected revisions before rendering' => static function () use ($withBuilderRelease): void {
        $withBuilderRelease(static function (BuilderService $builder, App\Application $app): void {
            $builder->createPage(1, 10, [
                'title' => 'Guide', 'slug' => '/docs/guide', 'hero_heading' => 'Guide', 'hero_body' => 'Read the sample guide.',
            ], null);
            $pages = $builder->websiteForCustomerService(1, 10)['website']['pages'];
            $release = new BuilderReleaseCandidate($app->managedContentPaths());
            $mustNotRender = static function (): string { throw new LogicException('Invalid input reached the renderer.'); };
            $origin = 'https://sample-site.invalid';
            foreach (['http://sample-site.invalid', $origin . ':443', $origin . '/', 'https://user@sample-site.invalid', 'https://127.0.0.1'] as $bad) {
                test_assert_throws(fn () => $release->build(20, 10, 1, $bad, $pages, '', $mustNotRender), RuntimeException::class);
            }
            foreach ([
                '/docs/ -> /contact', '/contact -> /', "/a -> /b\n/b -> /a", '/old -> https://other.invalid',
                "/old -> /contact\n/old/ -> /", '/old// -> /contact', '/%6Fld/ -> /contact', '/old%2F -> /contact',
            ] as $bad) {
                test_assert_throws(fn () => $release->build(20, 10, 1, $origin, $pages, $bad, $mustNotRender), RuntimeException::class, 'Check the proposed redirects');
            }
            $protected = $pages;
            $protected[0]['current_content_json'] = json_encode(['sections' => [], 'page_access' => [
                'mode' => 'members', 'offer_id' => 1, 'offer_revision' => 1, 'visitor_copy' => 'Request an invitation',
            ]], JSON_THROW_ON_ERROR);
            test_assert_throws(fn () => $release->build(20, 10, 1, $origin, $protected, '', $mustNotRender), RuntimeException::class, 'Protected publishing');
            $foreign = $pages;
            $foreign[0]['website_id'] = 999;
            test_assert_throws(fn () => $release->build(20, 10, 1, $origin, $foreign, '', $mustNotRender), RuntimeException::class);
            $missingRevision = $pages;
            $missingRevision[0]['current_content_json'] = null;
            test_assert_throws(fn () => $release->build(20, 10, 1, $origin, $missingRevision, '', $mustNotRender), RuntimeException::class);
        });
    },
];
