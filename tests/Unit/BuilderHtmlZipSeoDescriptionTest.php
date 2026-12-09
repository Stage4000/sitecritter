<?php
declare(strict_types=1);

use App\Controllers\BuilderController;
use App\Services\HtmlImportSeoDescriptions;
use Tests\Support\BuilderSocialLinksFixture;

require_once dirname(__DIR__) . '/bootstrap.php';
require_once dirname(__DIR__) . '/Support/BuilderHtmlZipControllerFixture.php';

return [
    'ZIP SEO descriptions accept only one clear direct metadata field from the real head' => static function (): void {
        $seo = new HtmlImportSeoDescriptions();
        $meta = '<meta NAME="DeScRiPtIoN" content="&#xA0;Café &amp; crème 👩‍🌾 &quot;méthode&quot;&#10; locale">';
        $document = static fn (string $head, string $body='') => '<!doctype html><html><head>' . $head . '</head><body>' . $body . '</body></html>';
        test_assert_true($seo->take('/about', $document("<!-- $meta --><script>'$meta';</script><style>/* $meta */</style>" . $meta, $meta)));
        test_assert_same('Café & crème 👩‍🌾 "méthode" locale', $seo->forRoute('/about'));
        test_assert_true($seo->take('/missing', $document('<meta property="og:description" content="automatic fallback">')));
        test_assert_true($seo->take('/body', $document('<title>Only title</title>', $meta)));
        test_assert_true($seo->take('/no-head', "<html><body>$meta</body></html>"));
        test_assert_true($seo->take('/implied', "$meta<body>no explicit document head</body>"));
        test_assert_true($seo->take('/template', $document('<template>' . $meta . '</template>')));
        test_assert_true(!$seo->take('/duplicate', $document($meta . $meta)));
        test_assert_true(!$seo->take('/duplicate-attribute', $document('<meta name=description content=one content=two>')));
        test_assert_true(!$seo->take('/two-heads', "<html><head>$meta</head><head></head><body></body></html>"));
        test_assert_true(!$seo->take('/wrong-head', "<html><body></body><head>$meta</head></html>"));
        test_assert_true(!$seo->take('/over', $document('<meta name="description" content="' . str_repeat('é', 321) . '">')));
        test_assert_true(!$seo->take('/tag', $document('<meta name="description" content="&lt;b&gt;no markup&lt;/b&gt;">')));
        test_assert_true(!$seo->take('/bad-utf8', $document("<meta name=description content='\xC0'>")));
        foreach (['/missing','/body','/no-head','/implied','/template','/duplicate','/duplicate-attribute','/two-heads','/wrong-head','/over','/tag','/bad-utf8'] as $route) {
            test_assert_same(null, $seo->forRoute($route));
        }
    },
    'Native HTML ZIP URL and worker preserve exact draft SEO descriptions without inventing or publishing' => static function (): void {
        with_builder_draft_controller(static function (BuilderDraftControllerApplication $unused, BuilderSocialLinksFixture $fixture): void {
            $app = builder_draft_controller_application($fixture, ['paths'=>[
                'imports'=>$fixture->root.'/imports','uploads'=>$fixture->root.'/uploads','views'=>dirname(__DIR__,2).'/views',
            ]]);
            $app->router()->post('/services/{id}/builder/imports', [BuilderController::class,'uploadImport']);
            $pdo = $app->db()->pdo();
            $migration = file_get_contents(dirname(__DIR__, 2) . '/migrations/010_site_imports.sql');
            test_assert_true(is_string($migration));
            $pdo->exec('DROP TABLE import_jobs');
            $pdo->exec(str_replace('BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY', 'INTEGER PRIMARY KEY', $migration));
            $pdo->exec('CREATE TABLE IF NOT EXISTS jobs (id INTEGER PRIMARY KEY, type TEXT, status TEXT, payload_json TEXT, attempts INTEGER, max_attempts INTEGER, available_at TEXT, created_at TEXT, updated_at TEXT)');
            $pdo->exec('CREATE TABLE IF NOT EXISTS notifications (id INTEGER PRIMARY KEY, customer_id INTEGER, channel TEXT, event_type TEXT, subject TEXT, message TEXT, status TEXT, context_json TEXT, created_at TEXT)');
            $pdo->exec('DELETE FROM website_pages');
            $pdo->exec('DELETE FROM website_page_revisions');
            $sentinel = $fixture->root . '/published/index.html';
            file_put_contents($sentinel, 'Selected original website stays exactly the same.');
            $html = static fn (string $head, string $body='') => '<!doctype html><html><head>' . $head . '</head><body>Imported body' . $body . '</body></html>';
            $job=uploadBuilderHtmlZip($app,$fixture,[
                'sample/index.html'=>$html('<title>Home</title><meta name=description content="Accès &amp; horaires">'),
                'sample/visit/index.html'=>$html('<title>Visit</title><meta name=description content="Visiting the farm">'),
                'sample/missing.html'=>$html('<title>Missing</title>','<meta name=description content="body cannot win">'),
                'sample/ambiguous.html'=>$html('<title>Ambiguous</title><meta name=description content="never report this 1"><meta name=description content="never report this 2">'),
            ]);
            test_assert_true(is_array($job));
            $app->imports()->handle($job);
            $pages=$pdo->query('SELECT slug, seo_description, is_published FROM website_pages ORDER BY slug')->fetchAll();
            test_assert_same([
                ['slug'=>'/','seo_description'=>'Accès & horaires','is_published'=>0],
                ['slug'=>'/ambiguous','seo_description'=>null,'is_published'=>0],
                ['slug'=>'/missing','seo_description'=>null,'is_published'=>0],
                ['slug'=>'/visit','seo_description'=>'Visiting the farm','is_published'=>0],
            ],$pages);
            $dashboard=builder_draft_request($app,'/services/10/builder',[],'GET');
            test_assert_same(200,$dashboard['status']);
            test_assert_true(str_contains($dashboard['body'],'The original SEO description on /ambiguous could not be verified'));
            test_assert_true(!str_contains($dashboard['body'],'never report this'));
            test_assert_true(!str_contains($dashboard['body'],'The original SEO description on /missing could not be verified'));
            test_assert_same('Selected original website stays exactly the same.',file_get_contents($sentinel));
        });
    },
];
