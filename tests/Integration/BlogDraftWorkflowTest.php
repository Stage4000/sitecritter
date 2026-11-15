<?php

declare(strict_types=1);

use App\Application;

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
        INSERT INTO products (id,name,service_type,created_at,updated_at) VALUES (1,'Synthetic hosting','website_hosting',NOW(),NOW());
        INSERT INTO plans (id,product_id,name,price_monthly,builder_enabled,created_at,updated_at) VALUES (1,1,'Synthetic plan',0,1,NOW(),NOW());
        INSERT INTO services (id,customer_id,plan_id,name,service_type,status,billing_status,created_at,updated_at) VALUES (10,1,1,'Synthetic site','website_hosting','active','paid',NOW(),NOW());
        INSERT INTO websites (id,service_id,name,site_path,publish_status,theme_json,builder_enrolled,created_at,updated_at) VALUES (20,10,'Initial','/synthetic-no-files-written','draft','{}',1,NOW(),NOW())");
    $id=$app->blog()->saveDraft(1,10,null,['title'=>'First saved article','body'=>'Synthetic draft'],0);
    $first=$pdo->query('SELECT content_json FROM website_article_revisions WHERE article_id='.$id.' ORDER BY revision LIMIT 1')->fetchColumn();
    $second=new Application($app->config());
    $app->blog()->saveDraft(1,10,$id,['title'=>'Updated draft'],1);
    test_assert_throws(fn()=>$second->blog()->saveDraft(1,10,$id,['title'=>'Stale other connection'],1),App\Services\BlogConflict::class);
    test_assert_same($first,$pdo->query('SELECT content_json FROM website_article_revisions WHERE article_id='.$id.' ORDER BY revision LIMIT 1')->fetchColumn());
    test_assert_same(2,$app->blog()->workspace(1,10,$id)['article']['revision']);
    echo "[PASS] MariaDB immutable revisions and stale second-connection edit rejected\n";$passed++;
    $count=(int)$pdo->query('SELECT COUNT(*) FROM website_articles')->fetchColumn();
    $pdo->exec("CREATE TRIGGER reject_blog_audit BEFORE INSERT ON audit_logs FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic audit failure'");
    test_assert_throws(fn()=>$app->blog()->saveDraft(1,10,null,['title'=>'Rejected draft'],0),RuntimeException::class);
    test_assert_same($count,(int)$pdo->query('SELECT COUNT(*) FROM website_articles')->fetchColumn());
    test_assert_same(2,(int)$pdo->query('SELECT COUNT(*) FROM website_article_revisions')->fetchColumn());
    $pdo->exec('DROP TRIGGER reject_blog_audit');echo "[PASS] MariaDB audit failure rolls back new article and revision\n";$passed++;
    $pdo->exec('UPDATE websites SET builder_enrolled=0 WHERE id=20');
    test_assert_throws(fn()=>$app->blog()->saveDraft(1,10,$id,['title'=>'Revoked edit'],2),DomainException::class);
    test_assert_throws(fn()=>$app->blog()->workspace(2,10,$id),DomainException::class);
    test_assert_same(2,(int)$pdo->query('SELECT revision FROM website_articles')->fetchColumn());
    $pdo->exec('UPDATE websites SET builder_enrolled=1 WHERE id=20');echo "[PASS] MariaDB revoked enrollment and foreign owner refused\n";$passed++;
    $pdo->exec("CREATE TRIGGER reject_restore_audit BEFORE INSERT ON audit_logs FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic restoration audit failure'");
    test_assert_throws(fn()=>$app->blog()->restoreDraft(1,10,$id,1,2),RuntimeException::class);
    test_assert_same(2,(int)$pdo->query('SELECT revision FROM website_articles')->fetchColumn());
    test_assert_same(2,(int)$pdo->query('SELECT COUNT(*) FROM website_article_revisions')->fetchColumn());
    $pdo->exec('DROP TRIGGER reject_restore_audit');echo "[PASS] MariaDB failed restoration audit preserves current and historical drafts\n";$passed++;
    test_assert_same(3,$app->blog()->restoreDraft(1,10,$id,1,2));
    test_assert_same($first,$pdo->query('SELECT content_json FROM website_article_revisions WHERE article_id='.$id.' AND revision=3')->fetchColumn());
    test_assert_same('Updated draft',$app->blog()->version(1,10,$id,2)['article']['content']['title']);
    test_assert_throws(fn()=>$second->blog()->restoreDraft(1,10,$id,2,2),App\Services\BlogConflict::class);
    echo "[PASS] MariaDB restoration appends exact source and stale connection cannot overwrite it\n";$passed++;
    $app->blog()->saveLayout(1, 10, 0, 'feature', false);
    test_assert_throws(fn () => $second->blog()->saveLayout(1, 10, 0, 'reading', true), App\Services\BlogConflict::class);
    $pdo->exec("CREATE TRIGGER reject_layout_audit BEFORE INSERT ON audit_logs FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic layout audit failure'");
    test_assert_throws(fn () => $app->blog()->saveLayout(1, 10, 1, 'reading', true), RuntimeException::class);
    $pdo->exec('DROP TRIGGER reject_layout_audit');
    $layout = $app->blog()->workspace(1, 10, $id, includeLayout: true)['blogLayout'];
    test_assert_same(['layout' => 'feature', 'showDetails' => false, 'revision' => 1], $layout);
    test_assert_same(1, (int) $pdo->query('SELECT COUNT(*) FROM website_blog_layouts')->fetchColumn());
    echo "[PASS] MariaDB Blog layout rejects stale saves and rolls back an audit failure\n";$passed++;

    $topic = 'Café & coast / "A" \\ trail';
    $matchIds = [];
    for ($i = 1; $i <= 27; ++$i) {
        $matchIds[] = $app->blog()->saveDraft(1, 10, null, ['title' => 'Match ' . $i, 'category' => $topic], 0);
        $app->blog()->saveDraft(1, 10, null, ['title' => 'Different ' . $i, 'category' => 'Cafe & coast / "A" \\ trail'], 0);
    }
    $app->blog()->saveDraft(1, 10, null, ['title' => 'Different capitalization', 'category' => 'café & coast / "A" \\ trail'], 0);
    $archive = $app->blog()->workspace(1, 10, includeLayout: true, topic: $topic);
    test_assert_same(array_slice(array_reverse($matchIds), 0, 25), array_column($archive['articles'], 'id'));
    test_assert_same($matchIds[2], $archive['nextBefore']);
    $older = $app->blog()->workspace(1, 10, before: $archive['nextBefore'], includeLayout: true, topic: $topic);
    test_assert_same([$matchIds[1], $matchIds[0]], array_column($older['articles'], 'id'));
    $app->blog()->saveDraft(1, 10, $matchIds[0], ['title' => 'Refiled', 'category' => 'Another topic'], 1);
    $older = $app->blog()->workspace(1, 10, before: $archive['nextBefore'], includeLayout: true, topic: $topic);
    test_assert_same([$matchIds[1]], array_column($older['articles'], 'id'));
    echo "[PASS] MariaDB topic archive matches exact latest saved labels before pagination\n";
    $passed++;

    $pdo->exec(<<<'SQL'
        INSERT INTO services (id, customer_id, plan_id, name, service_type, status, billing_status, created_at, updated_at)
        VALUES (11, 1, 1, 'Second site', 'website_hosting', 'active', 'paid', NOW(), NOW());
        INSERT INTO websites (id, service_id, name, site_path, publish_status, theme_json, builder_enrolled, created_at, updated_at)
        VALUES (21, 11, 'Second site', '/synthetic-second-site', 'draft', '{}', 1, NOW(), NOW());
        INSERT INTO website_assets (id, website_id, original_name, stored_name, mime_type, public_path, created_at, updated_at)
        VALUES (1, 20, 'fixture.jpg', 'fixture.jpg', 'image/jpeg', '/uploads/service-10/fixture.jpg', NOW(), NOW());
        SQL);
    $photoDraft = ['title' => 'Draft with photo', 'asset_id' => '1', 'alt_text' => 'Sample photo'];
    $photoId = $app->blog()->saveDraft(1, 10, null, $photoDraft, 0);
    test_assert_same('/uploads/service-10/fixture.jpg', $app->blog()->workspace(1, 10, $photoId)['selectedAsset']['public_path']);
    $second->db()->pdo()->exec('UPDATE website_assets SET website_id = 21 WHERE id = 1');
    test_assert_throws(fn () => $app->blog()->saveDraft(1, 10, $photoId, $photoDraft, 1),
        DomainException::class, 'Choose a photo from this website');
    test_assert_same(1, $app->blog()->workspace(1, 10, $photoId)['article']['revision']);
    $app->blog()->saveDraft(1, 10, $photoId, ['asset_id' => ''] + $photoDraft, 1);
    $removed = $app->blog()->workspace(1, 10, $photoId);
    test_assert_same(2, $removed['article']['revision']);
    test_assert_same(null, $removed['article']['content']['asset_id']);
    test_assert_true($app->blog()->version(1, 10, $photoId, 1)['sourcePhotoUnavailable']);
    echo "[PASS] MariaDB validates the selected same-site asset and preserves the unavailable historical reference\n";
    $passed++;

    $pdo->exec('DELETE FROM websites WHERE id=20');
    test_assert_same(0,(int)$pdo->query('SELECT COUNT(*) FROM website_articles')->fetchColumn());
    test_assert_same(0,(int)$pdo->query('SELECT COUNT(*) FROM website_article_revisions')->fetchColumn());
    test_assert_same(0,(int)$pdo->query('SELECT COUNT(*) FROM website_blog_layouts')->fetchColumn());
    echo "[PASS] MariaDB website removal cascades articles and revisions\n";$passed++;
    echo "Passed: $passed; Failed: 0\n";
} finally { $server->exec('DROP DATABASE `' . $database . '`'); }
