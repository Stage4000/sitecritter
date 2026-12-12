<?php
declare(strict_types=1);

use App\Http\Request;
use App\Http\Response;

require_once dirname(__DIR__) . '/Support/WebsiteMediaFixture.php';

function project_theme_defaults_fixture(bool $mysql): void
{
    $fixture = new WebsiteMediaFixture($mysql);
    $session = $_SESSION ?? [];
    try {
        $_SESSION = ['auth_user_id'=>7,'_csrf_token'=>'project-theme-csrf'];
        file_put_contents($fixture->root . '/project-export-pin', '10');
        $app = $fixture->application('https://owner.example.invalid');
        $pdo = $app->db()->pdo();
        if (!$mysql && !in_array('status', array_column($pdo->query('PRAGMA table_info(customers)')->fetchAll(),'name'), true)) {
            $pdo->exec("ALTER TABLE customers ADD COLUMN status TEXT NOT NULL DEFAULT 'active'");
        }
        foreach ([['/','Home'],['/contact','Contact']] as [$route,$title]) {
            $page = $route === '/' ? $fixture->builder->homePageId : $fixture->builder->contactPageId;
            $app->builder()->saveDraft(1,10,$page,[
                'title'=>$title,'slug'=>$route,'is_homepage'=>$route === '/' ? '1' : '0','content_mode'=>'blocks',
                'block_stack_json'=>json_encode([['type'=>'content','heading'=>$title,'body'=>'Saved draft']],JSON_THROW_ON_ERROR),
            ],7);
        }
        $saveTheme = $pdo->prepare('UPDATE websites SET theme_json=? WHERE id=20 AND service_id=10');
        $download = static function () use ($app): array {
            $router = (static fn () => (require dirname(__DIR__, 2).'/bootstrap/app.php')->router())();
            $response = $router->dispatch(new Request('POST','/services/10/builder/project-download',[],
                ['_csrf'=>'project-theme-csrf'],'',[]),$app);
            return array_map(static fn (string $field): mixed => (new ReflectionProperty(Response::class,$field))->getValue($response),
                ['status','headers','body']);
        };
        $manifest = static function (string $bytes) use ($fixture): array {
            $path = tempnam($fixture->root, 'native-theme-');
            test_assert_true(is_string($path));
            file_put_contents($path,$bytes);
            $zip = new ZipArchive();
            test_assert_same(true,$zip->open($path,ZipArchive::RDONLY|ZipArchive::CHECKCONS));
            try { return json_decode((string)$zip->getFromName('project.json'), true, 16, JSON_THROW_ON_ERROR); }
            finally { $zip->close(); unlink($path); }
        };
        $saveTheme->execute(['{}']);
        [$ok,$headers,$baseline] = $download();
        test_assert_same(200,$ok);
        test_assert_same('attachment; filename="sitecritter-project.sitecritter"',$headers['Content-Disposition']);
        $saveTheme->execute([null]);
        $before = $fixture->state();
        [$ok,$headers,$defaultPackage] = $download();
        test_assert_same(200,$ok);
        test_assert_same('private, no-store',$headers['Cache-Control']);
        test_assert_same($baseline,$defaultPackage);
        test_assert_same($before,$fixture->state());
        test_assert_same(null,$pdo->query('SELECT theme_json FROM websites WHERE id=20')->fetchColumn());
        $defaultSite = $manifest($defaultPackage)['site'];
        test_assert_same('#0d6efd',$defaultSite['accent']);
        test_assert_same('',$defaultSite['footer_text']);

        $saveTheme->execute(['{"accent":"#005577","footer_text":"Saved footer","default_seo_title":"Saved title"}']);
        [$ok,,$customPackage] = $download();
        test_assert_same(200,$ok);
        $customSite = $manifest($customPackage)['site'];
        test_assert_same('#005577',$customSite['accent']);
        test_assert_same('Saved footer',$customSite['footer_text']);
        test_assert_same('Saved title',$customSite['seo_title']);

        foreach (['null','[]','','{"accent":',json_encode(['footer_text'=>str_repeat('a',262145)],JSON_THROW_ON_ERROR)] as $invalid) {
            $saveTheme->execute([$invalid]);
            $before = $fixture->state();
            [$status,$headers,$body] = $download();
            test_assert_same(404,$status);
            test_assert_true(!isset($headers['Content-Disposition']));
            test_assert_true(!str_starts_with($body,'PK'));
            test_assert_same($before,$fixture->state());
        }
    } finally { $_SESSION = $session; $fixture->cleanup(); }
}

return [
    'A native project download preserves Builder defaults for a truly absent legacy theme' =>
        static fn () => project_theme_defaults_fixture(false),
    'Native MariaDB keeps absent theme distinct from malformed projected metadata' => static function (): void {
        if (getenv('SITECRITTER_PROJECT_THEME_MYSQL') === '1') { project_theme_defaults_fixture(true); }
    },
];
