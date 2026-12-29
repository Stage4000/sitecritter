<?php

declare(strict_types=1);

use App\Application;
use App\Services\BlogDraftFilter;

require dirname(__DIR__) . '/bootstrap.php';

$dsn = getenv('MIGRATION_TEST_DSN');
if (getenv('MIGRATION_TEST_ALLOW_CREATE') !== '1' || !is_string($dsn) || $dsn === '' || preg_match('/(?:^|;)dbname\s*=/i', $dsn)) {
    fwrite(STDERR, "Explicit disposable MariaDB server fixture configuration is required.\n");
    exit(1);
}
$user = (string) getenv('MIGRATION_TEST_USER');
$password = (string) getenv('MIGRATION_TEST_PASSWORD');
$server = new PDO($dsn, $user, $password, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$database = 'sitecritter_blog_draft_test_' . bin2hex(random_bytes(8));
$server->exec('CREATE DATABASE `' . $database . '`');
$passed = 0;
try {
    $app = new Application(['forms_delivery'=>['enabled'=>false,'transport'=>'log','from_address'=>'sender@example.test'],'db' => ['dsn' => $dsn . ';dbname=' . $database, 'user' => $user, 'pass' => $password,
        'options' => [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]],
        'paths' => ['uploads' => '/synthetic-unused-uploads']]);
    $pdo = $app->db()->pdo();
    foreach (glob(dirname(__DIR__, 2) . '/migrations/*.sql') ?: [] as $migration) {
        $sql = file_get_contents($migration);
        test_assert_true(is_string($sql));
        $pdo->exec($sql);
    }
    $pdo->exec("INSERT INTO customers (id,name,billing_email,created_at,updated_at) VALUES (1,'Synthetic customer','fixture@example.invalid',NOW(),NOW());
        INSERT INTO customers (id,name,billing_email,created_at,updated_at) VALUES (2,'Other customer','other@example.invalid',NOW(),NOW());
        INSERT INTO users (id,customer_id,name,email,password_hash,created_at,updated_at) VALUES (1,1,'Synthetic owner','owner@example.invalid','unused',NOW(),NOW());
        INSERT INTO roles (id,name) VALUES (1,'customer'),(2,'admin');
        INSERT INTO user_roles (user_id,role_id,created_at) VALUES (1,1,NOW());
        INSERT INTO products (id,name,service_type,created_at,updated_at) VALUES (1,'Synthetic hosting','website_hosting',NOW(),NOW());
        INSERT INTO plans (id,product_id,name,price_monthly,builder_enabled,created_at,updated_at) VALUES (1,1,'Synthetic plan',0,1,NOW(),NOW());
        INSERT INTO services (id,customer_id,plan_id,name,service_type,status,billing_status,created_at,updated_at) VALUES (10,1,1,'Synthetic site','website_hosting','active','paid',NOW(),NOW());
        INSERT INTO websites (id,service_id,name,site_path,publish_status,theme_json,builder_enrolled,created_at,updated_at) VALUES (20,10,'Initial','/synthetic-no-files-written','draft','{}',1,NOW(),NOW())");
    $id=$app->blog()->saveDraft(1,10,null,['title'=>'First saved article','body'=>'Synthetic draft'],0,1);
    $first=$pdo->query('SELECT content_json FROM website_article_revisions WHERE article_id='.$id.' ORDER BY revision LIMIT 1')->fetchColumn();
    $second=new Application($app->config());
    $app->blog()->saveDraft(1,10,$id,['title'=>'Updated draft'],1,1);
    test_assert_throws(fn()=>$second->blog()->saveDraft(1,10,$id,['title'=>'Stale other connection'],1,1),App\Services\BlogConflict::class);
    test_assert_same($first,$pdo->query('SELECT content_json FROM website_article_revisions WHERE article_id='.$id.' ORDER BY revision LIMIT 1')->fetchColumn());
    test_assert_same(2,$app->blog()->workspace(1,10,$id)['article']['revision']);
    echo "[PASS] MariaDB immutable revisions and stale second-connection edit rejected\n";$passed++;
    $count=(int)$pdo->query('SELECT COUNT(*) FROM website_articles')->fetchColumn();
    $pdo->exec("CREATE TRIGGER reject_blog_audit BEFORE INSERT ON audit_logs FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic audit failure'");
    test_assert_throws(fn()=>$app->blog()->saveDraft(1,10,null,['title'=>'Rejected draft'],0,1),RuntimeException::class);
    test_assert_same($count,(int)$pdo->query('SELECT COUNT(*) FROM website_articles')->fetchColumn());
    test_assert_same(2,(int)$pdo->query('SELECT COUNT(*) FROM website_article_revisions')->fetchColumn());
    $pdo->exec('DROP TRIGGER reject_blog_audit');echo "[PASS] MariaDB audit failure rolls back new article and revision\n";$passed++;
    $pdo->exec('UPDATE websites SET builder_enrolled=0 WHERE id=20');
    test_assert_throws(fn()=>$app->blog()->saveDraft(1,10,$id,['title'=>'Revoked edit'],2,1),DomainException::class);
    test_assert_throws(fn()=>$app->blog()->workspace(2,10,$id),DomainException::class);
    test_assert_same(2,(int)$pdo->query('SELECT revision FROM website_articles')->fetchColumn());
    $pdo->exec('UPDATE websites SET builder_enrolled=1 WHERE id=20');echo "[PASS] MariaDB revoked enrollment and foreign owner refused\n";$passed++;
    $pdo->exec("CREATE TRIGGER reject_restore_audit BEFORE INSERT ON audit_logs FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic restoration audit failure'");
    test_assert_throws(fn()=>$app->blog()->restoreDraft(1,10,$id,1,2,1),RuntimeException::class);
    test_assert_same(2,(int)$pdo->query('SELECT revision FROM website_articles')->fetchColumn());
    test_assert_same(2,(int)$pdo->query('SELECT COUNT(*) FROM website_article_revisions')->fetchColumn());
    $pdo->exec('DROP TRIGGER reject_restore_audit');echo "[PASS] MariaDB failed restoration audit preserves current and historical drafts\n";$passed++;
    test_assert_same(3,$app->blog()->restoreDraft(1,10,$id,1,2,1));
    test_assert_same($first,$pdo->query('SELECT content_json FROM website_article_revisions WHERE article_id='.$id.' AND revision=3')->fetchColumn());
    test_assert_same('Updated draft',$app->blog()->version(1,10,$id,2)['article']['content']['title']);
    test_assert_throws(fn()=>$second->blog()->restoreDraft(1,10,$id,2,2,1),App\Services\BlogConflict::class);
    echo "[PASS] MariaDB restoration appends exact source and stale connection cannot overwrite it\n";$passed++;
    $app->blog()->saveLayout(1, 10, 0, 'feature', false, 1);
    test_assert_throws(fn () => $second->blog()->saveLayout(1, 10, 0, 'reading', true, 1), App\Services\BlogConflict::class);
    $pdo->exec("CREATE TRIGGER reject_layout_audit BEFORE INSERT ON audit_logs FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic layout audit failure'");
    test_assert_throws(fn () => $app->blog()->saveLayout(1, 10, 1, 'reading', true, 1), RuntimeException::class);
    $pdo->exec('DROP TRIGGER reject_layout_audit');
    $layout = $app->blog()->workspace(1, 10, $id, includeLayout: true)['blogLayout'];
    test_assert_same(['layout' => 'feature', 'showDetails' => false, 'revision' => 1], $layout);
    test_assert_same(1, (int) $pdo->query('SELECT COUNT(*) FROM website_blog_layouts')->fetchColumn());
    echo "[PASS] MariaDB Blog layout rejects stale saves and rolls back an audit failure\n";$passed++;

    $layoutRows=$pdo->query('SELECT * FROM website_blog_layouts ORDER BY revision')->fetchAll();
    $layoutAudits=(int)$pdo->query("SELECT COUNT(*) FROM audit_logs WHERE action='blog.layout_saved'")->fetchColumn();
    $receipt=$app->blog()->saveLayout(1,10,0,'feature',false,1,20);
    test_assert_same(['revision'=>'1','values'=>['layout'=>'feature','show_details'=>false]],$receipt);
    test_assert_same($layoutRows,$pdo->query('SELECT * FROM website_blog_layouts ORDER BY revision')->fetchAll());
    test_assert_same($layoutAudits,(int)$pdo->query("SELECT COUNT(*) FROM audit_logs WHERE action='blog.layout_saved'")->fetchColumn());
    test_assert_throws(fn()=>$second->blog()->saveLayout(1,10,0,'reading',true,1,20),App\Services\BlogLayoutConflict::class);
    test_assert_throws(fn()=>$second->blog()->saveLayout(1,10,1,'reading',true,1,21),DomainException::class);
    echo "[PASS] MariaDB scoped Blog layout receipts acknowledge identical stale values without another version or audit\n";$passed++;
    $pdo->exec("CREATE TRIGGER reject_scoped_layout BEFORE INSERT ON audit_logs FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic scoped layout failure'");
    try {test_assert_throws(fn()=>$second->blog()->saveLayout(1,10,1,'reading',true,1,20),RuntimeException::class);}
    finally {$pdo->exec('DROP TRIGGER reject_scoped_layout');}
    test_assert_same($layoutRows,$pdo->query('SELECT * FROM website_blog_layouts ORDER BY revision')->fetchAll());
    test_assert_same($layoutAudits,(int)$pdo->query("SELECT COUNT(*) FROM audit_logs WHERE action='blog.layout_saved'")->fetchColumn());
    test_assert_same('2',$app->blog()->saveLayout(1,10,1,'reading',true,1,20)['revision']);
    test_assert_same('feature',$pdo->query('SELECT layout FROM website_blog_layouts WHERE revision=1')->fetchColumn());
    echo "[PASS] MariaDB scoped layout audit rollback preserves history and a deliberate save appends one immutable version\n";$passed++;
    $layoutRows=$pdo->query('SELECT * FROM website_blog_layouts ORDER BY revision')->fetchAll();
    $secondLayoutPdo=$second->db()->pdo();$secondLayoutPdo->exec('SET SESSION innodb_lock_wait_timeout=1');
    foreach(['SELECT id FROM users WHERE id=1 FOR UPDATE','SELECT user_id FROM user_roles WHERE user_id=1 FOR UPDATE',
        'SELECT website_id FROM website_blog_layouts WHERE website_id=20 ORDER BY revision DESC LIMIT 1 FOR UPDATE'] as $lockSql){
        $pdo->beginTransaction();
        try {$pdo->query($lockSql)->fetchAll();test_assert_throws(fn()=>$second->blog()->saveLayout(1,10,2,'feature',false,1,20),RuntimeException::class);}
        finally {$pdo->rollBack();}
        test_assert_same($layoutRows,$pdo->query('SELECT * FROM website_blog_layouts ORDER BY revision')->fetchAll());
    }
    echo "[PASS] MariaDB independent actor role and layout contention refuses writes instead of joining or retrying\n";$passed++;
    $pdo->beginTransaction();$pdo->exec('UPDATE services SET customer_id=2 WHERE id=10');
    try {test_assert_throws(fn()=>$second->blog()->saveLayout(1,10,2,'feature',false,1,20),RuntimeException::class);}
    finally {$pdo->commit();}
    try {test_assert_throws(fn()=>$second->blog()->saveLayout(1,10,2,'feature',false,1,20),DomainException::class);}
    finally {$pdo->exec('UPDATE services SET customer_id=1 WHERE id=10');}
    test_assert_throws(fn()=>$second->blog()->saveLayout(1,10,2,'feature',false,1,20,static function():void{throw new DomainException('Synthetic session changed');}),DomainException::class);
    test_assert_same($layoutRows,$pdo->query('SELECT * FROM website_blog_layouts ORDER BY revision')->fetchAll());
    echo "[PASS] MariaDB current website ownership and in-transaction session confirmation fence the scoped save\n";$passed++;

    $blogTables = ['website_articles', 'website_article_revisions', 'website_blog_layouts', 'audit_logs'];
    $counts = static fn (): array => array_map(
        static fn (string $table): int => (int) $pdo->query('SELECT COUNT(*) FROM ' . $table)->fetchColumn(),
        $blogTables
    );
    $before = $counts();
    $secondPdo = $second->db()->pdo();
    $authorityChanges = [
        ['UPDATE users SET is_active=0 WHERE id=1', 'UPDATE users SET is_active=1 WHERE id=1'],
        ['UPDATE users SET customer_id=2 WHERE id=1', 'UPDATE users SET customer_id=1 WHERE id=1'],
        ['DELETE FROM user_roles WHERE user_id=1 AND role_id=1', 'INSERT INTO user_roles VALUES (1,1,NOW())'],
        ['INSERT INTO user_roles VALUES (1,2,NOW())', 'DELETE FROM user_roles WHERE user_id=1 AND role_id=2'],
    ];
    foreach ($authorityChanges as [$revoke, $restore]) {
        $secondPdo->exec($revoke);
        test_assert_throws(fn () => $app->blog()->saveDraft(1, 10, null, ['title' => 'Denied new article'], 0, 1), DomainException::class);
        test_assert_throws(fn () => $app->blog()->saveDraft(1, 10, $id, ['title' => 'Denied edit'], 3, 1), DomainException::class);
        test_assert_throws(fn () => $app->blog()->restoreDraft(1, 10, $id, 2, 3, 1), DomainException::class);
        test_assert_throws(fn () => $app->blog()->saveLayout(1, 10, 1, 'reading', true, 1), DomainException::class);
        test_assert_same($before, $counts());
        test_assert_same(3, $app->blog()->workspace(1, 10, $id)['article']['revision']);
        $secondPdo->exec($restore);
    }
    $actors = $pdo->query("SELECT DISTINCT actor_user_id FROM audit_logs WHERE action LIKE 'blog.%'")->fetchAll(PDO::FETCH_COLUMN);
    test_assert_same([1], array_map('intval', $actors));
    echo "[PASS] MariaDB Blog writes require the current active same-customer non-admin actor\n";
    $passed++;

    $reference = new DateTimeImmutable('2026-01-01T00:00:00Z');
    $plannedTime = ['localTime' => '2099-03-03T10:00', 'timezone' => 'Asia/Kathmandu', 'checkedUtc' => '2099-03-03T04:15:00Z'];
    $app->blog()->savePublicationPlan(1, 10, $id, 3, 0, $plannedTime, 1, $reference);
    $plan = $app->blog()->workspace(1, 10, $id, includePlan: true)['publicationPlan'];
    test_assert_same(3, $plan['articleRevision']);
    test_assert_same($plannedTime['checkedUtc'], $plan['utc']);
    $second->blog()->saveDraft(1, 10, $id, ['title' => 'Newer draft'], 3, 1);
    test_assert_same($plan, $app->blog()->workspace(1, 10, $id, includePlan: true)['publicationPlan']);
    test_assert_throws(fn () => $app->blog()->savePublicationPlan(1, 10, $id, 3, 1, $plannedTime, 1, $reference), App\Services\BlogConflict::class);
    $app->blog()->savePublicationPlan(1, 10, $id, 4, 1, $plannedTime, 1, $reference);
    test_assert_throws(fn () => $second->blog()->cancelPublicationPlan(1, 10, $id, 1, 1), App\Services\BlogConflict::class);
    $pdo->exec("CREATE TRIGGER reject_plan_audit BEFORE INSERT ON audit_logs FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic plan audit failure'");
    test_assert_throws(fn () => $app->blog()->cancelPublicationPlan(1, 10, $id, 2, 1), RuntimeException::class);
    $pdo->exec('DROP TRIGGER reject_plan_audit');
    $activePlan = $app->blog()->workspace(1, 10, $id, includePlan: true)['publicationPlan'];
    test_assert_same(2, $activePlan['version']);
    test_assert_same(false, $activePlan['cancelled']);
    $app->blog()->cancelPublicationPlan(1, 10, $id, 2, 1);
    $cancelledPlan = $app->blog()->workspace(1, 10, $id, includePlan: true)['publicationPlan'];
    test_assert_same(3, $cancelledPlan['version']);
    test_assert_same(true, $cancelledPlan['cancelled']);
    test_assert_same($activePlan['utc'], $cancelledPlan['utc']);
    test_assert_same(4, $cancelledPlan['articleRevision']);
    test_assert_same('draft', $pdo->query('SELECT publish_status FROM websites WHERE id = 20')->fetchColumn());
    echo "[PASS] MariaDB keeps private publication plans pinned, versioned and auditable\n";
    $passed++;

    $topic = 'Café & coast / "A" \\ trail';
    $matchIds = [];
    for ($i = 1; $i <= 27; ++$i) {
        $matchIds[] = $app->blog()->saveDraft(1, 10, null, ['title' => 'Match ' . $i, 'category' => $topic], 0, 1);
        $app->blog()->saveDraft(1, 10, null, ['title' => 'Different ' . $i, 'category' => 'Cafe & coast / "A" \\ trail'], 0, 1);
    }
    $app->blog()->saveDraft(1, 10, null, ['title' => 'Different capitalization', 'category' => 'café & coast / "A" \\ trail'], 0, 1);
    $archive = $app->blog()->workspace(1, 10, includeLayout: true, topic: $topic);
    test_assert_same(array_slice(array_reverse($matchIds), 0, 25), array_column($archive['articles'], 'id'));
    test_assert_same($matchIds[2], $archive['nextBefore']);
    $older = $app->blog()->workspace(1, 10, before: $archive['nextBefore'], includeLayout: true, topic: $topic);
    test_assert_same([$matchIds[1], $matchIds[0]], array_column($older['articles'], 'id'));
    $drafts = $app->blog()->workspace(1, 10, topic: $topic, includeTopics: true);
    test_assert_same(array_column($archive['articles'], 'id'), array_column($drafts['articles'], 'id'));
    test_assert_same(array_fill(0, 25, $topic), array_column($drafts['articles'], 'category'));
    test_assert_true(!isset($drafts['blogLayout']));
    $olderDrafts = $app->blog()->workspace(1, 10, before: $drafts['nextBefore'], topic: $topic, includeTopics: true);
    test_assert_same(array_column($older['articles'], 'id'), array_column($olderDrafts['articles'], 'id'));
    $app->blog()->saveDraft(1, 10, $matchIds[0], ['title' => 'Refiled', 'category' => 'Another topic'], 1, 1);
    $older = $app->blog()->workspace(1, 10, before: $archive['nextBefore'], includeLayout: true, topic: $topic);
    test_assert_same([$matchIds[1]], array_column($older['articles'], 'id'));
    echo "[PASS] MariaDB topic archive matches exact latest saved labels before pagination\n";
    $passed++;

    $pdo->exec(<<<'SQL'
        INSERT INTO website_pages (id, website_id, title, slug, created_at, updated_at)
        VALUES (101, 20, 'Neighbor page', '/blogger', NOW(), NOW()),
               (102, 20, 'Conflicting page', '/blog/news', NOW(), NOW()),
               (103, 20, 'Legacy page', '/%62log', NOW(), NOW())
        SQL);
    $checkDraft = $app->blog()->saveDraft(1, 10, null, ['title' => 'Review this draft', 'slug' => 'manifest'], 0, 1);
    $checked = $app->blog()->workspace(1, 10, $checkDraft, includeLayout: true);
    test_assert_same(1, $checked['article']['revision']);
    test_assert_same([
        'missingBody' => true,
        'reservedSlug' => true,
        'pagePaths' => ['collision' => ['id' => 102, 'path' => '/blog/news'], 'uncheckablePageId' => 103],
    ], $checked['releaseCheck']);
    test_assert_same('draft', $pdo->query('SELECT publish_status FROM websites WHERE id = 20')->fetchColumn());
    echo "[PASS] MariaDB checks saved draft content and stored Builder paths without publishing\n";
    $passed++;

    $pdo->exec("DELETE FROM website_pages WHERE id IN (101,102,103);
        INSERT INTO domains (customer_id,service_id,domain_name,is_primary,status,created_at,updated_at)
        VALUES (1,10,'site.customer-1.invalid',1,'dns_ready',NOW(),NOW());");
    $config = $app->config();
    $config['builder']['release_bindings'][10] = ['website_id' => 20, 'customer_id' => 1, 'origin' => 'https://site.customer-1.invalid'];
    $registry = new class implements App\Services\ManagedPathRegistry {
        public function rootsForService(int $serviceId, int $customerId): array
        {
            return $serviceId === 10 && $customerId === 1 ? ['/blog'] : [];
        }
    };
    $checkedApp = new Application($config, managedPathRegistry: $registry);
    $home = $checkedApp->builder()->createPage(1, 10, ['title' => 'Home', 'slug' => '/', 'is_homepage' => 1], 1);
    $checkedApp->builder()->saveDraft(1, 10, $home, ['title' => 'Home', 'slug' => '/', 'is_homepage' => 1,
        'hero_heading' => 'Fixture home', 'hero_body' => 'The selected Builder homepage.'], 1);
    $checkedBuilder = new App\Services\BuilderRedirectPublication($checkedApp);
    $builderReview = $checkedBuilder->review(1, 10);
    $checkedBuilder->publish(1, 10, 1, 0, $builderReview['candidate']['id']);
    $builderSelected = $checkedBuilder->selectedDelivery(1, 10);
    $jobsBefore = (int) $pdo->query('SELECT COUNT(*) FROM jobs')->fetchColumn();
    $checkedBlog = new App\Services\BlogCheckedPublication($checkedApp);
    $article = $checkedApp->blog()->saveDraft(1, 10, null, ['title' => 'Disposable article', 'body' => 'Exact first body.'], 0, 1);
    $first = $checkedBlog->prepare(1, 10, 1, $article, 1);
    test_assert_same(null, $checkedBlog->selectedDelivery(1, 10));
    $checkedBlog->select(1, 10, 1, $article, 1, 0, $first['id']);
    $current = $checkedBlog->selectedDelivery(1, 10);
    test_assert_true(str_contains($current['files']['blog/disposable-article/index.html'], 'Exact first body.'));
    $connection = $checkedApp->db()->pdo();
    $emulation = $connection->getAttribute(PDO::ATTR_EMULATE_PREPARES);
    $connection->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);
    $compare = static fn(BlogDraftFilter $group) => $checkedApp->blog()->workspace(
        1, 10, includeTopics: true, titleSearch: '#' . $article, releaseFilter: $group);
    $matching = $compare(BlogDraftFilter::Matching);
    test_assert_same([$article], array_column($matching['articles'], 'id'));
    test_assert_same(['all' => 1, 'changed' => 0, 'missing' => 0, 'matching' => 1], $matching['releaseCounts']);
    $checkedApp->blog()->saveDraft(1, 10, $article, ['title' => 'Disposable article', 'body' => 'Exact second body.'], 1, 1);
    test_assert_same([], $compare(BlogDraftFilter::Matching)['articles']);
    $changed = $compare(BlogDraftFilter::Changed);
    test_assert_same([$article], array_column($changed['articles'], 'id'));
    test_assert_same(['all' => 1, 'changed' => 1, 'missing' => 0, 'matching' => 0], $changed['releaseCounts']);
    $connection->setAttribute(PDO::ATTR_EMULATE_PREPARES, $emulation);
    echo "[PASS] MariaDB draft comparison checks the selected revision with native prepared statements\n";$passed++;
    test_assert_same($current, $checkedBlog->selectedDelivery(1, 10));
    $secondRelease = $checkedBlog->prepare(1, 10, 1, $article, 2);
    $checkedBlog->select(1, 10, 1, $article, 2, 1, $secondRelease['id']);
    $checkedBlog->rollback(1, 10, 1, 2, $first['id']);
    test_assert_same($current, $checkedBlog->selectedDelivery(1, 10));
    test_assert_same($builderSelected, $checkedBuilder->selectedDelivery(1, 10));
    test_assert_same($jobsBefore, (int) $pdo->query('SELECT COUNT(*) FROM jobs')->fetchColumn());
    echo "[PASS] MariaDB Blog selection and rollback bind immutable articles without changing Builder or jobs\n";
    $passed++;

    $draftPlans=$pdo->query('SELECT * FROM website_blog_publication_plans ORDER BY article_id')->fetchAll();
    $receipt=$checkedApp->blog()->saveDraftWithReceipt(1,10,$article,['title'=>' Canonical receipt ','body'=>' Trimmed private draft '],2,1,20);
    test_assert_same('3',$receipt['revision']);test_assert_same('2',$receipt['previous_revision']);
    test_assert_same('Canonical receipt',$receipt['values']['title']);test_assert_same('canonical-receipt',$receipt['values']['slug']);
    test_assert_same('Trimmed private draft',$receipt['values']['body']);test_assert_same('',$receipt['values']['asset_id']);
    test_assert_same($current,$checkedBlog->selectedDelivery(1,10));
    test_assert_same($draftPlans,$pdo->query('SELECT * FROM website_blog_publication_plans ORDER BY article_id')->fetchAll());
    $second->blog()->saveDraft(1,10,$article,['title'=>'Peer after receipt'],3,1);
    test_assert_same('3',$receipt['revision']);test_assert_same('Canonical receipt',$receipt['values']['title']);
    test_assert_throws(fn()=>$checkedApp->blog()->saveDraftWithReceipt(1,10,$article,['title'=>'Stale receipt'],3,1,20),App\Services\BlogConflict::class);
    test_assert_same(4,$checkedApp->blog()->workspace(1,10,$article)['article']['revision']);
    echo "[PASS] MariaDB committed draft receipt stays canonical after a peer write without changing selected delivery or plans\n";$passed++;

    $layout=$checkedApp->blog()->workspace(1,10,includeLayout:true)['blogLayout'];
    $magazine=$checkedApp->blog()->saveLayout(1,10,$layout['revision'],'magazine',true,1,20);
    test_assert_same(['layout'=>'magazine','show_details'=>true],$magazine['values']);
    test_assert_same($magazine,$checkedApp->blog()->saveLayout(1,10,$layout['revision'],'magazine',true,1,20));
    test_assert_same('magazine',$second->blog()->workspace(1,10,includeLayout:true)['blogLayout']['layout']);
    $magazineArticle=$checkedApp->blog()->saveDraft(1,10,null,['title'=>'Native magazine story','slug'=>'native-magazine-story','body'=>'Exact native magazine body','category'=>'Native magazine'],0,1);
    $magazineCandidate=$checkedBlog->prepare(1,10,1,$magazineArticle,1);
    test_assert_same($current,$checkedBlog->selectedDelivery(1,10));
    $checkedBlog->select(1,10,1,$magazineArticle,1,$magazineCandidate['generation'],$magazineCandidate['id']);
    $magazineDelivery=$checkedBlog->selectedDelivery(1,10);test_assert_true($magazineDelivery!==null);
    $magazineManifest=json_decode($magazineDelivery['manifestJson'],true,512,JSON_THROW_ON_ERROR);
    test_assert_same('magazine',$magazineManifest['appearance']['layout']['layout']);
    test_assert_true(str_contains($magazineDelivery['files']['blog/index.html'],'class="blog-index blog-index-magazine"'));
    test_assert_true(str_contains($magazineDelivery['files']['blog/native-magazine-story/index.html'],'class="blog-article-magazine"'));
    $checkedBlog->rollback(1,10,1,$magazineCandidate['generation']+1,$current['id']);
    test_assert_same($current,$checkedBlog->selectedDelivery(1,10));
    test_assert_same($builderSelected,$checkedBuilder->selectedDelivery(1,10));
    test_assert_same($jobsBefore,(int)$pdo->query('SELECT COUNT(*) FROM jobs')->fetchColumn());
    echo "[PASS] MariaDB Magazine receipts preparation selection and exact rollback preserve Builder and jobs\n";$passed++;

    $savedStyle = $second->blog()->workspace(1, 10, includeLayout:true)['blogLayout'];
    $lookbook = $checkedApp->blog()->saveLayout(1, 10, $savedStyle['revision'], 'lookbook', false, 1, 20);
    test_assert_same(['layout'=>'lookbook', 'show_details'=>false], $lookbook['values']);
    $older = $second->blog()->workspace(1, 10, before:$article + 1, includeLayout:true);
    test_assert_same($article, $older['articles'][0]['id']);
    test_assert_same('lookbook', $older['blogLayout']['layout']);
    test_assert_throws(fn() => $second->blog()->workspace(2, 10, before:$article + 1, includeLayout:true), DomainException::class);
    $candidate = $checkedBlog->prepare(1, 10, 1, $magazineArticle, 1);
    test_assert_same($current, $checkedBlog->selectedDelivery(1, 10));
    $checkedBlog->select(1, 10, 1, $magazineArticle, 1, $candidate['generation'], $candidate['id']);
    $lookbookFiles = $checkedBlog->selectedDelivery(1, 10);
    test_assert_true($lookbookFiles !== null);
    $lookbookManifest = json_decode($lookbookFiles['manifestJson'], true, 512, JSON_THROW_ON_ERROR);
    test_assert_same('lookbook', $lookbookManifest['appearance']['layout']['layout']);
    test_assert_same(false, $lookbookManifest['appearance']['layout']['showDetails']);
    test_assert_true(str_contains($lookbookFiles['files']['blog/index.html'], 'class="blog-index blog-index-lookbook"'));
    test_assert_true(str_contains($lookbookFiles['files']['blog/native-magazine-story/index.html'], 'class="blog-article-lookbook"'));
    $checkedBlog->rollback(1, 10, 1, $candidate['generation'] + 1, $current['id']);
    test_assert_same($current, $checkedBlog->selectedDelivery(1, 10));
    test_assert_same($builderSelected, $checkedBuilder->selectedDelivery(1, 10));
    test_assert_same($jobsBefore, (int) $pdo->query('SELECT COUNT(*) FROM jobs')->fetchColumn());
    echo "[PASS] MariaDB Lookbook preparation, selection and rollback preserve the prior delivery, Builder and jobs\n"; $passed++;

    $summaryId=$app->blog()->saveDraft(1,10,null,['title'=>'Original announcement','summary'=>'Greenhouse %_! notices','body'=>'Body-only indicator','category'=>'Summary verification'],0,1);
    $app->blog()->saveDraft(1,10,null,['title'=>'Different scope','summary'=>'Greenhouse %_! notices','category'=>'Other topic'],0,1);
    test_assert_same([$summaryId],array_column($app->blog()->workspace(1,10,topic:'Summary verification',titleSearch:'Greenhouse %_!')['articles'],'id'));
    test_assert_same([], $app->blog()->workspace(1,10,titleSearch:'Body-only indicator')['articles']);
    $app->blog()->saveDraft(1,10,$summaryId,['title'=>'Original announcement','summary'=>'Changed notice','category'=>'Summary verification'],1,1);
    test_assert_same([], $app->blog()->workspace(1,10,topic:'Summary verification',titleSearch:'Greenhouse')['articles']);
    test_assert_same([$summaryId],array_column($app->blog()->workspace(1,10,topic:'Summary verification',titleSearch:'Changed notice')['articles'],'id'));
    test_assert_throws(fn()=>$app->blog()->workspace(2,10,titleSearch:'Changed notice'),DomainException::class);
    echo "[PASS] MariaDB searches literal current draft summaries without widening site/topic scope or matching bodies\n";$passed++;

    $pdo->exec('DELETE FROM websites WHERE id=20');
    test_assert_same(0,(int)$pdo->query('SELECT COUNT(*) FROM website_articles')->fetchColumn());
    test_assert_same(0,(int)$pdo->query('SELECT COUNT(*) FROM website_article_revisions')->fetchColumn());
    test_assert_same(0,(int)$pdo->query('SELECT COUNT(*) FROM website_blog_layouts')->fetchColumn());
    test_assert_same(0,(int)$pdo->query('SELECT COUNT(*) FROM website_blog_publication_plans')->fetchColumn());
    test_assert_same(0,(int)$pdo->query('SELECT COUNT(*) FROM website_blog_checked_releases')->fetchColumn());
    test_assert_same(0,(int)$pdo->query('SELECT COUNT(*) FROM website_blog_release_heads')->fetchColumn());
    echo "[PASS] MariaDB website removal cascades articles and revisions\n";$passed++;
    echo "Passed: $passed; Failed: 0\n";
} finally { $server->exec('DROP DATABASE `' . $database . '`'); }
