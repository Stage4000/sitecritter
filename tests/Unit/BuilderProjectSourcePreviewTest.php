<?php

declare(strict_types=1);

use App\Services\BuilderProjectSourcePreview;
use Tests\Support\BuilderPublicationFixture;

require_once dirname(__DIR__) . '/Support/BuilderPublicationFixture.php';
require_once dirname(__DIR__) . '/Support/WebsiteMediaFixture.php';

function save_builder_project_source_fixture_revision(PDO $pdo, int $pageId, string $raw): int
{
    $next = $pdo->prepare('SELECT COALESCE(MAX(revision_number),0)+1 FROM website_page_revisions WHERE page_id=?');
    $next->execute([$pageId]);
    $pdo->prepare('INSERT INTO website_page_revisions(page_id,revision_number,content_json,created_at) VALUES(?,?,?,NOW())')
        ->execute([$pageId,(int)$next->fetchColumn(),$raw]);
    $id = (int)$pdo->lastInsertId();
    $pdo->prepare('UPDATE website_pages SET current_revision_id=? WHERE id=?')->execute([$id,$pageId]);
    return $id;
}

function builder_project_source_protected_fixture(): string
{
    return '{"version":2,"sections":[{"type":"paragraph","text":"Unshareable member body"}],'
        . '"page_access":{"mode":"members","offer_id":27,"offer_revision":1,"visitor_copy":"Private visitor policy"}}';
}

return [
    'source review explains safe recovery reasons without naming excluded drafts' => static function (): void {
        $pages = [];
        for ($i = 0; $i <= App\Services\BuilderProjectManifest::MAX_PAGES; ++$i) {
            $pages[] = ['route'=>'/fixture-' . $i,'title'=>'Eligible draft ' . $i];
        }
        $report = ['pages'=>$pages,'protected_pages'=>2,'unavailable_pages'=>1,'eligible_homepage'=>false];
        $canAttemptDownload = false;
        $serviceId = 10;
        ob_start();
        try {
            require dirname(__DIR__, 2) . '/views/customer/builder-project-source-review.php';
            $html = (string)ob_get_contents();
        } finally { ob_end_clean(); }
        test_assert_true(str_contains($html, 'No eligible saved homepage was found.'));
        test_assert_true(str_contains($html, '1 saved draft could not be checked.'));
        test_assert_true(str_contains($html, '33 drafts are eligible, but one project can include at most 32.'));
        test_assert_true(!str_contains($html, '<form'));
        test_assert_true(!str_contains($html, 'Make a protected draft public'));
    },
    'Builder project source preview omits protected and malformed current metadata, not old published fallback' => static function (): void {
        $fixture = new BuilderPublicationFixture();
        try {
            $fixture->publish();
            $pdo = $fixture->app->db()->pdo();
            $home = $fixture->source->homePageId;
            $contact = $fixture->source->contactPageId;
            $preview = new BuilderProjectSourcePreview($fixture->app);
            $first = $preview->inspect(1,10,1);
            test_assert_same([
                'pages'=>[['route'=>'/','title'=>'Home'],['route'=>'/contact','title'=>'Contact']],
                'protected_pages'=>0,'unavailable_pages'=>0,'eligible_homepage'=>true,
            ],$first);

            save_builder_project_source_fixture_revision($pdo,$contact,builder_project_source_protected_fixture());
            $pdo->prepare("UPDATE website_pages SET title='Member-only schedule',slug='/member-only-schedule' WHERE id=?")->execute([$contact]);
            $malformed = $fixture->app->builder()->createPage(1,10,['title'=>'Damaged draft metadata','slug'=>'/damaged-draft'],null);
            save_builder_project_source_fixture_revision($pdo,$malformed,'{"version":2,"sections":{}}');
            $policy = $fixture->app->builder()->createPage(1,10,['title'=>'Invalid access draft','slug'=>'/invalid-access'],null);
            save_builder_project_source_fixture_revision($pdo,$policy,'{"version":2,"sections":[],"page_access":null}');
            $oversized = $fixture->app->builder()->createPage(1,10,['title'=>'Oversized draft','slug'=>'/oversized-draft'],null);
            save_builder_project_source_fixture_revision($pdo,$oversized,'{"version":2,"sections":[{"text":"' . str_repeat('a',262144) . '"}]}');

            $rows = $pdo->query('SELECT * FROM website_pages ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
            $revisions = $pdo->query('SELECT * FROM website_page_revisions ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
            $selected = $fixture->publication->selectedDelivery(1,10);
            test_assert_true(is_array($selected));
            $result = $preview->inspect(1,10,1);
            test_assert_same(['pages'=>[['route'=>'/','title'=>'Home']],
                'protected_pages'=>1,'unavailable_pages'=>3,'eligible_homepage'=>true],$result);
            $encoded = json_encode($result,JSON_THROW_ON_ERROR);
            foreach (['schedule','Unshareable','Private visitor','damaged-draft','Damaged draft','invalid-access','Invalid access','oversized-draft','Oversized draft','contact','offer_id'] as $secret) {
                test_assert_true(!str_contains($encoded,$secret));
            }
            test_assert_same($rows,$pdo->query('SELECT * FROM website_pages ORDER BY id')->fetchAll(PDO::FETCH_ASSOC));
            test_assert_same($revisions,$pdo->query('SELECT * FROM website_page_revisions ORDER BY id')->fetchAll(PDO::FETCH_ASSOC));
            test_assert_same($selected,$fixture->publication->selectedDelivery(1,10));

            // A wrong-page current pointer must not fall back to its published revision.
            $wrongPage = (int)$pdo->query('SELECT current_revision_id FROM website_pages WHERE id=' . $malformed)->fetchColumn();
            $pdo->prepare('UPDATE website_pages SET current_revision_id=? WHERE id=?')->execute([$wrongPage,$home]);
            test_assert_same(['pages'=>[],'protected_pages'=>1,'unavailable_pages'=>4,'eligible_homepage'=>false],$preview->inspect(1,10,1));
        } finally { $fixture->cleanup(); }
    },
    'Builder project source preview locks fresh actor scope and rejects ambiguity without choosing a homepage' => static function (): void {
        $fixture = new BuilderPublicationFixture();
        try {
            $pdo = $fixture->app->db()->pdo();
            $preview = new BuilderProjectSourcePreview($fixture->app);
            $pdo->exec("INSERT INTO users(id,name,customer_id,is_active) VALUES (2,'Other tenant',2,1),(3,'Admin tester',1,1);
                        INSERT INTO user_roles VALUES(2,1),(3,2);");
            test_assert_throws(static fn () => $preview->inspect(2,10,2),DomainException::class);
            test_assert_throws(static fn () => $preview->inspect(1,10,3),DomainException::class);
            $pdo->exec('UPDATE users SET is_active=0 WHERE id=1');
            test_assert_throws(static fn () => $preview->inspect(1,10,1),DomainException::class);
            test_assert_true(!$pdo->inTransaction());
            $pdo->exec('UPDATE users SET is_active=1 WHERE id=1; UPDATE websites SET builder_enrolled=0 WHERE id=20');
            test_assert_throws(static fn () => $preview->inspect(1,10,1),DomainException::class);
            $pdo->exec('UPDATE websites SET builder_enrolled=1 WHERE id=20');
            $home = $fixture->source->homePageId;
            save_builder_project_source_fixture_revision($pdo,$home,builder_project_source_protected_fixture());
            test_assert_same(['pages'=>[['route'=>'/contact','title'=>'Contact']],
                'protected_pages'=>1,'unavailable_pages'=>0,'eligible_homepage'=>false],$preview->inspect(1,10,1));
            $other = $fixture->app->builder()->createPage(1,10,['title'=>'Other draft','slug'=>'/new-other'],null);
            $pdo->prepare("UPDATE website_pages SET slug='/contact' WHERE id=?")->execute([$other]);
            test_assert_throws(static fn () => $preview->inspect(1,10,1),DomainException::class,'ambiguous');
            test_assert_true(!$pdo->inTransaction());
        } finally { $fixture->cleanup(); }
    },
    'Builder project source preview uses the native MariaDB owner and current revision boundary' => static function (): void {
        if (getenv('SITECRITTER_PROJECT_SOURCE_MYSQL') !== '1') { return; }
        $fixture = new WebsiteMediaFixture(true);
        try {
            $pdo = $fixture->source->db()->pdo();
            $preview = new BuilderProjectSourcePreview($fixture->source);
            $before = $fixture->state();
            $result = $preview->inspect(1,10,7);
            test_assert_same(['/','/contact'],array_column($result['pages'],'route'));
            test_assert_same($before,$fixture->state());
            test_assert_throws(static fn () => $preview->inspect(2,10,8),DomainException::class);
            $contact = $fixture->builder->contactPageId;
            save_builder_project_source_fixture_revision($pdo,$contact,builder_project_source_protected_fixture());
            $pending = $fixture->state();
            test_assert_same(['pages'=>[['route'=>'/','title'=>'Home']],
                'protected_pages'=>1,'unavailable_pages'=>0,'eligible_homepage'=>true],$preview->inspect(1,10,7));
            test_assert_same($pending,$fixture->state());
        } finally { $fixture->cleanup(); }
    },
    'Editable project FAQ rejects truncation and unknown fields before preparation' => static function (): void {
        $one = ['question'=>'What is included?','answer'=>'First line.\nSecond line.'];
        $two = ['question'=>'Where do I start?','answer'=>'Start with the first section.'];
        $page = static fn (array $entries): string => json_encode(['version'=>1,'blocks'=>[
            ['type'=>'faq','heading'=>'Helpful questions','entries'=>$entries],
        ]], JSON_THROW_ON_ERROR);
        $read = static fn (array $entries): array => App\Services\BuilderProjectDraftPage::inspect($page($entries),[],[]);
        test_assert_same([$one,$two],$read([$one,$two])[0]['entries']);
        foreach ([
            [array_replace($one,['answer'=>' trailing space '])],
            [array_replace($one,['question'=>str_repeat('a',241)])],
            [array_replace($one,['answer'=>str_repeat('a',6001)])],
            [array_replace($one,['extra'=>'unsupported'])],
            [['question'=>'Only a question']],
            array_fill(0,9,$one),
        ] as $invalid) {
            test_assert_throws(static fn () => $read($invalid),DomainException::class);
        }
    },
];
