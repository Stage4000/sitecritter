<?php

declare(strict_types=1);

use App\Application;
use App\Database\Database;
use App\Services\TemplateService;

return [
    'Saved template readers keep object and list JSON and use defaults for scalar values' => static function (): void {
        $pdo = new PDO('sqlite::memory:');
        $pdo->exec('CREATE TABLE templates (id INTEGER, name TEXT, category TEXT, description TEXT, is_active INTEGER, theme_json TEXT)');
        $pdo->exec('CREATE TABLE template_pages (id INTEGER, template_id INTEGER, title TEXT, slug TEXT, is_homepage INTEGER, sort_order INTEGER, content_json TEXT)');
        $template = $pdo->prepare('INSERT INTO templates VALUES (?, ?, ?, ?, 1, ?)');
        $page = $pdo->prepare('INSERT INTO template_pages VALUES (?, ?, ?, ?, 1, 1, ?)');
        $template->execute([1, 'Example A', 'Fixtures', '', '{"accent":"#123456"}']);
        $template->execute([2, 'Example B', 'Fixtures', '', 'true']);
        $template->execute([3, 'Example C', 'Fixtures', '', '{"accent":[]}']);
        $page->execute([10, 1, 'Example page', '/', '[{"type":"hero"}]']);
        $page->execute([20, 2, 'Scalar page', '/', '"saved scalar"']);
        $page->execute([30, 3, 'Unfinished page', '/', '{']);
        $app = new class($pdo) extends Application {
            public function __construct(private readonly PDO $fixture)
            {
                parent::__construct([]);
            }

            public function db(): Database
            {
                return new class($this->fixture) extends Database {
                    public function __construct(private readonly PDO $fixture)
                    {
                        parent::__construct([]);
                    }

                    public function pdo(): PDO
                    {
                        return $this->fixture;
                    }
                };
            }
        };
        $service = new TemplateService($app);
        foreach ([$service->activeTemplates(), $service->adminTemplates()] as $items) {
            $byId = array_column($items, 'theme', 'id');
            test_assert_same(['accent'=>'#123456'], $byId[1]);
            test_assert_same([], $byId[2]);
        }

        $options = array_column($service->activeTemplatePageOptions(), 'template_accent', 'page_id');
        test_assert_same([10=>'#123456',20=>'#0d6efd',30=>'#0d6efd'], $options);
        test_assert_same([['type'=>'hero']], $service->activeTemplatePage(10)['content']);
        test_assert_same([], $service->activeTemplatePage(20)['content']);
        test_assert_same([], $service->activeTemplatePage(20)['template_theme']);
        test_assert_same([], $service->activeTemplatePage(30)['content']);
        test_assert_same([], $service->templateWithPages(2)['pages'][0]['content']);
        test_assert_same([], $service->templateWithPages(2)['theme']);
        test_assert_same(null, $service->templateWithPages(2, forReplacement: true)['pages'][0]['content']);
        test_assert_same(null, $service->templateWithPages(2, forReplacement: true)['theme']);
        test_assert_same(['accent'=>'#123456'], $service->templateWithPages(1, forReplacement: true)['theme']);
        test_assert_same(null, $service->activeTemplatePage(999));
        test_assert_same(null, $service->templateWithPages(999));
    },
];
