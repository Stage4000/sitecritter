<?php

declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap.php';
require_once dirname(__DIR__) . '/Support/MemberDownloadFixture.php';

// Explicit opt-in: this suite creates and drops only randomly named fixture databases.
$dsn = getenv('MIGRATION_TEST_DSN');
if (getenv('MIGRATION_TEST_ALLOW_CREATE') !== '1' || !is_string($dsn) || $dsn === '') {
    fwrite(STDERR, "Set MIGRATION_TEST_ALLOW_CREATE=1 and MIGRATION_TEST_DSN for a disposable MySQL/MariaDB server.\n");
    exit(1);
}
$user = (string) getenv('MIGRATION_TEST_USER');
$password = (string) getenv('MIGRATION_TEST_PASSWORD');
$server = new PDO($dsn, $user, $password, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$sourceRoot = dirname(__DIR__, 2);

function migration_fixture(PDO $server, string $dsn, string $user, string $password, string $sourceRoot, callable $test, string $releaseSuffix = ''): void
{
    $database = 'sitecritter_migration_test_' . bin2hex(random_bytes(6));
    $root = sys_get_temp_dir() . '/' . $database . $releaseSuffix;
    mkdir($root . '/bin', 0700, true);
    mkdir($root . '/bootstrap', 0700);
    mkdir($root . '/migrations', 0700);
    copy($sourceRoot . '/bin/migrate.php', $root . '/bin/migrate.php');
    $server->exec('CREATE DATABASE `' . $database . '`');
    try {
        $config = ['db' => ['dsn' => $dsn . ';dbname=' . $database, 'user' => $user, 'pass' => $password,
            'options' => [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]],
            'paths' => ['migrations' => $root . '/migrations']];
        file_put_contents($root . '/bootstrap/app.php', '<?php require ' . var_export($sourceRoot . '/tests/bootstrap.php', true)
            . '; return new App\\Application(' . var_export($config, true) . ');');
        $pdo = new PDO($config['db']['dsn'], $user, $password, $config['db']['options']);
        $test($root, $pdo);
    } finally {
        $server->exec('DROP DATABASE `' . $database . '`');
        $entries = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($entries as $entry) {
            if ($entry->isDir()) { rmdir($entry->getPathname()); }
            else { unlink($entry->getPathname()); }
        }
        rmdir($root);
    }
}

/** @return array{int, string} */
function run_migration_cli(string $root): array
{
    $command = [PHP_BINARY];
    if (PHP_OS_FAMILY === 'Windows') { $command = array_merge($command, ['-d', 'extension=pdo_mysql']); }
    $command = array_merge($command, ['-d', 'session.save_path=' . $root, $root . '/bin/migrate.php']);
    $process = proc_open($command, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    test_assert_true(is_resource($process), 'Could not launch migration CLI.');
    fclose($pipes[0]);
    $output = stream_get_contents($pipes[1]);
    $error = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    return [proc_close($process), $output . $error];
}

$tests = [
    'product photo upgrade preserves populated product stock and image records before adding the site constraint' => static function () use ($server, $dsn, $user, $password, $sourceRoot): void {
        migration_fixture($server, $dsn, $user, $password, $sourceRoot, static function ($root, PDO $pdo) use ($sourceRoot): void {
            $photoMigration = '061_store_product_media.sql';
            foreach (glob($sourceRoot . '/migrations/*.sql') ?: [] as $file) {
                if (basename($file) !== $photoMigration) { copy($file, $root . '/migrations/' . basename($file)); }
            }
            [$status, $output] = run_migration_cli($root); test_assert_same(0, $status, $output);
            $pdo->exec(<<<'SQL'
                INSERT INTO customers(id,name,billing_email,created_at,updated_at)
                VALUES(1,'Photo upgrade fixture','photo-upgrade@example.invalid',NOW(),NOW());
                INSERT INTO products(id,name,service_type,created_at,updated_at)
                VALUES(1,'Photo upgrade hosting','website_hosting',NOW(),NOW());
                INSERT INTO plans(id,product_id,name,price_monthly,builder_enabled,created_at,updated_at)
                VALUES(1,1,'Photo upgrade plan',12.00,1,NOW(),NOW());
                INSERT INTO services(id,customer_id,plan_id,name,service_type,status,billing_status,created_at,updated_at)
                VALUES(10,1,1,'First fixture','website_hosting','active','paid',NOW(),NOW()),
                      (11,1,1,'Second fixture','website_hosting','active','paid',NOW(),NOW());
                INSERT INTO websites(id,service_id,name,site_path,theme_json,builder_enrolled,publish_status,created_at,updated_at)
                VALUES(20,10,'First fixture','/synthetic/photo-upgrade-1','{}',1,'draft',NOW(),NOW()),
                      (21,11,'Second fixture','/synthetic/photo-upgrade-2','{}',1,'draft',NOW(),NOW());
                INSERT INTO website_store_products(id,website_id,revision,name,sku,description,price_usd,available,created_at,updated_at)
                VALUES(1,20,4,'Existing mug','MUG-UPGRADE','Existing description','19.90',1,NOW(),NOW());
                INSERT INTO website_store_variants(id,website_id,product_id,revision,name,sku,stock_quantity,available,created_at,updated_at)
                VALUES(1,20,1,2,'Existing blue option','MUG-UPGRADE-BLUE',7,1,NOW(),NOW());
                INSERT INTO website_assets(id,website_id,original_name,stored_name,mime_type,size_bytes,public_path,alt_text,created_at,updated_at)
                VALUES(1,20,'Existing own photo','own.png','image/png',100,'/uploads/service-10/own.png','Original own description',NOW(),NOW()),
                      (2,21,'Existing second-site photo','other.png','image/png',100,'/uploads/service-11/other.png','Original other description',NOW(),NOW());
                SQL);
            $before = [];
            foreach (['website_store_products','website_store_variants','website_assets'] as $table) {
                $before[$table] = $pdo->query('SELECT * FROM ' . $table . ' ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
            }
            copy($sourceRoot . '/migrations/' . $photoMigration, $root . '/migrations/' . $photoMigration);
            [$status, $output] = run_migration_cli($root); test_assert_same(0, $status, $output);
            test_assert_true(str_contains($output, 'Applied migration: ' . $photoMigration));
            $product = $pdo->query('SELECT * FROM website_store_products WHERE id=1')->fetch(PDO::FETCH_ASSOC);
            test_assert_same(null, $product['image_asset_id']); test_assert_same('', $product['image_alt_text']);
            unset($product['image_asset_id'], $product['image_alt_text']);
            test_assert_same($before['website_store_products'][0], $product);
            foreach (['website_store_variants','website_assets'] as $table) {
                test_assert_same($before[$table], $pdo->query('SELECT * FROM ' . $table . ' ORDER BY id')->fetchAll(PDO::FETCH_ASSOC));
            }
            $pdo->exec('UPDATE website_store_products SET image_asset_id=1 WHERE id=1');
            try {
                $pdo->exec('UPDATE website_store_products SET image_asset_id=2 WHERE id=1');
                throw new RuntimeException('Cross-website image binding was accepted after upgrade.');
            } catch (PDOException $error) { test_assert_same('23000', $error->getCode()); }
            test_assert_same(1, (int) $pdo->query('SELECT image_asset_id FROM website_store_products WHERE id=1')->fetchColumn());
            [$status, $output] = run_migration_cli($root); test_assert_same(0, $status, $output);
            test_assert_true(!str_contains($output, 'Applied migration:'));
        });
    },
    'fresh MariaDB install applies every repository migration and repeat execution is a no-op' => static function () use ($server, $dsn, $user, $password, $sourceRoot): void {
        migration_fixture($server, $dsn, $user, $password, $sourceRoot, static function ($root, $pdo) use ($sourceRoot, $dsn, $user, $password): void {
            $files = glob($sourceRoot . '/migrations/*.sql');
            foreach ($files as $file) { copy($file, $root . '/migrations/' . basename($file)); }
            [$status, $output] = run_migration_cli($root);
            test_assert_same(0, $status, $output);
            test_assert_same(count($files), (int) $pdo->query('SELECT COUNT(*) FROM migrations')->fetchColumn());
            test_assert_true(str_contains($output, 'Migrations complete.'));
            $ledger = $pdo->query('SELECT * FROM migrations ORDER BY id')->fetchAll();
            [$status, $output] = run_migration_cli($root);
            test_assert_same(0, $status, $output);
            test_assert_same($ledger, $pdo->query('SELECT * FROM migrations ORDER BY id')->fetchAll());
            test_assert_true(!str_contains($output, 'Applied migration:'));

            $pdo->exec(<<<'SQL'
                INSERT INTO customers (id, name, billing_email, created_at, updated_at)
                VALUES (1, 'Forum fixture 1', 'forum1@example.invalid', NOW(), NOW()),
                       (2, 'Forum fixture 2', 'forum2@example.invalid', NOW(), NOW());
                INSERT INTO users (id, customer_id, name, email, password_hash, created_at, updated_at)
                VALUES (1, 1, 'Forum owner 1', 'owner1@example.invalid', 'fixture-no-login', NOW(), NOW()),
                       (2, 2, 'Forum owner 2', 'owner2@example.invalid', 'fixture-no-login', NOW(), NOW());
                INSERT INTO roles (id, name) VALUES (1, 'customer'), (2, 'admin');
                INSERT INTO user_roles (user_id, role_id, created_at) VALUES (1, 1, NOW()), (2, 1, NOW());
                INSERT INTO products (id, name, service_type, created_at, updated_at)
                VALUES (1, 'Forum fixture', 'website_hosting', NOW(), NOW());
                INSERT INTO plans (id, product_id, name, price_monthly, builder_enabled, created_at, updated_at)
                VALUES (1, 1, 'Forum fixture plan', 10.00, 1, NOW(), NOW());
                INSERT INTO services (id, customer_id, plan_id, name, service_type, status, billing_status, created_at, updated_at)
                VALUES (1, 1, 1, 'Forum fixture service 1', 'website_hosting', 'active', 'current', NOW(), NOW()),
                       (2, 2, 1, 'Forum fixture service 2', 'website_hosting', 'active', 'current', NOW(), NOW());
                INSERT INTO websites (id, service_id, name, site_path, builder_enrolled, created_at, updated_at)
                VALUES (1, 1, 'Forum fixture site 1', '/fixture/forum-1', 1, NOW(), NOW()),
                       (2, 2, 'Forum fixture site 2', '/fixture/forum-2', 1, NOW(), NOW());
                SQL);
            $fixtureDb = (string) $pdo->query('SELECT DATABASE()')->fetchColumn();
            $app = new App\Application(['db' => [
                'dsn' => $dsn . ';dbname=' . $fixtureDb, 'user' => $user, 'pass' => $password,
                'options' => [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false],
            ]]);
            $categories = $app->forumCategories();
            $categories->save(1, 1, 1, null, null, 'General', 'First website');
            $categories->save(2, 2, 2, null, null, 'General', 'Second website');
            $first = $categories->workspace(1, 1)['categories'][0]['id'];
            test_assert_throws(fn () => $categories->save(1, 1, 1, null, null, 'GENERAL', ''), InvalidArgumentException::class, 'already uses that name');
            test_assert_throws(fn () => $categories->setArchived(2, 2, 2, $first, 1, true), App\Services\ForumCategoryConflict::class);
            $categories->save(1, 1, 1, $first, 1, 'Introductions', 'First website');
            $categories->save(1, 1, 1, null, null, 'Help', 'Same website destination');
            $destination = $categories->workspace(1, 1)['categories'][0]['id'];
            $foreign = $categories->workspace(2, 2)['categories'][0]['id'];
            $threads = $app->forumThreads();
            $key = str_repeat('a', 32);
            $thread = $threads->create(1, 1, 1, $first, 2, 'Welcome', 'Private opening message', $key);
            test_assert_true($thread > 0);
            test_assert_throws(fn () => $threads->create(1, 1, 1, $first, 2, 'Retry', 'Duplicate', $key), App\Services\ForumThreadConflict::class, 'already been used');
            test_assert_throws(fn () => $threads->move(1, 1, 1, $thread, 1, 2, $foreign, 1), App\Services\ForumThreadConflict::class);

            $forumWrites = [
                fn () => $categories->save(1, 1, 1, $first, 2, 'Rejected category change', ''),
                fn () => $threads->setLocked(1, 1, 1, $thread, 1, 2, true),
                fn () => $threads->move(1, 1, 1, $thread, 1, 2, $destination, 1),
            ];
            foreach ([
                ['DELETE FROM user_roles WHERE user_id = 1 AND role_id = 1', 'INSERT INTO user_roles (user_id, role_id, created_at) VALUES (1, 1, NOW())'],
                ['INSERT INTO user_roles (user_id, role_id, created_at) VALUES (1, 2, NOW())', 'DELETE FROM user_roles WHERE user_id = 1 AND role_id = 2'],
                ['UPDATE users SET is_active = 0 WHERE id = 1', 'UPDATE users SET is_active = 1 WHERE id = 1'],
                ['UPDATE users SET customer_id = 2 WHERE id = 1', 'UPDATE users SET customer_id = 1 WHERE id = 1'],
            ] as [$revoke, $restore]) {
                $pdo->exec($revoke);
                foreach ($forumWrites as $write) {
                    test_assert_throws($write, App\Services\ForumWritePermissionChanged::class, 'permissions changed');
                }
                $pdo->exec($restore);
            }
            test_assert_same(2, $categories->workspace(1, 1, $first)['category']['revision']);
            test_assert_same(1, $threads->workspace(1, 1, $first, $thread)['thread']['revision']);
            $threads->setLocked(1, 1, 1, $thread, 1, 2, true);
            $categories->setArchived(1, 1, 1, $first, 2, true);
            test_assert_same(true, $categories->workspace(1, 1, $first)['category']['archived']);
            test_assert_throws(fn () => $threads->move(1, 1, 1, $thread, 2, 2, $destination, 1), App\Services\ForumThreadConflict::class);
            $threads->move(1, 1, 1, $thread, 2, 3, $destination, 1);
            $movedThread = $threads->workspace(1, 1, $destination, $thread)['thread'];
            test_assert_same(true, $movedThread['locked']);
            test_assert_same('Private opening message', $movedThread['body']);
            test_assert_same([], $threads->workspace(2, 2)['threads']);
            test_assert_same('Second website', $categories->workspace(2, 2)['categories'][0]['description']);

            $pdo->exec(<<<'SQL'
                INSERT INTO website_pages (id, website_id, title, slug, created_at, updated_at)
                VALUES (1, 1, 'First page', 'first', NOW(), NOW()), (2, 2, 'Other site page', 'other', NOW(), NOW());
                SQL);
            $offers = $app->paidAccessOffers();
            $offerInput = ['name' => 'Course offer', 'price' => '11.07', 'term' => 'once', 'pages' => [1], 'create_key' => str_repeat('a', 32)];
            test_assert_throws(fn () => $offers->save(1, 1, null, 0, ['pages' => [2]] + $offerInput, 1), DomainException::class, 'selected pages');
            $offer = $offers->save(1, 1, null, 0, $offerInput, 1);
            test_assert_same($offer, $offers->save(1, 1, null, 0, $offerInput, 1));
            $offers->save(1, 1, $offer, 1, ['term' => 'yearly'] + $offerInput, 1);
            $pdo->exec('INSERT INTO user_roles (user_id, role_id, created_at) VALUES (1, 2, NOW())');
            test_assert_throws(fn () => $offers->save(1, 1, $offer, 2, $offerInput, 1), DomainException::class, 'permissions changed');
            $pdo->exec('DELETE FROM user_roles WHERE user_id = 1 AND role_id = 2');
            test_assert_throws(fn () => $offers->save(1, 1, $offer, 1, $offerInput, 1), DomainException::class, 'changed in another tab');
            test_assert_same('yearly', $offers->workspace(1, 1, $offer, null, false)['offer']['term']);
            test_assert_same(false, $offers->workspace(1, 1, $offer, null, false)['canAcceptPayments']);
            test_assert_same(2, (int) $pdo->query('SELECT COUNT(*) FROM paid_access_offer_revisions')->fetchColumn());

            $memberConfig = $app->config();
            $memberConfig['paths'] = ['views' => $sourceRoot . '/views'];
            $memberApp = new MemberDownloadFixtureApplication($memberConfig);
            $memberApp->signedIn = ['id' => 1, 'customer_id' => 1, 'name' => 'Sample owner', 'roles' => ['customer']];
            $send = member_download_dispatch($memberApp);
            $privateDownloads = $memberApp->paidAccessDownloads();
            $ownerPath = '/services/1/paid-access/member-downloads';
            $priorSession = $_SESSION ?? [];
            $_SESSION = ['_csrf_token' => 'member-migration-check', 'auth_user_id' => 1];
            try {
                $ownerCsrf = ['_csrf' => 'member-migration-check'];
                test_assert_same(303, $send('POST', $ownerPath, ['action' => 'add_member', 'name' => 'Workshop member'] + $ownerCsrf)['status']);
                $key = $privateDownloads->workspace(1, 1)['portalKey'];
                $portalPath = '/my-access/' . $key;
                $assetPath = $portalPath . '/downloads/1';
                $content = member_download_fixture_pdf();
                $privateDownloads->addPdf(1, 1, 1, 'Private workshop notes', $content);
                test_assert_same(303, $send('POST', $ownerPath, ['action' => 'grant', 'days' => '7', 'member' => '1', 'asset' => '1'] + $ownerCsrf)['status']);
                test_assert_same(404, $send('HEAD', $assetPath)['status']);
                $lateCode = $privateDownloads->issueCode(1, 1, 1, 1);
                $pdo->exec('UPDATE paid_access_members SET code_expires = 1 WHERE id = 1');
                test_assert_same(null, $privateDownloads->redeem($key, $lateCode));
                $code = $privateDownloads->issueCode(1, 1, 1, 1);
                $token = $memberApp->memberDownloadSession()->csrf($key);
                test_assert_same(303, $send('POST', $portalPath, ['action' => 'sign_in', '_csrf' => $token, 'code' => $code])['status']);
                test_assert_same(null, $privateDownloads->redeem($key, $code));
                test_assert_same($content, $send('GET', $assetPath)['body']);
                $head = $send('HEAD', $assetPath);
                test_assert_same(200, $head['status']);
                test_assert_same('', $head['body']);
                test_assert_same((string) strlen($content), $head['headers']['Content-Length']);
                test_assert_same('private, no-store', $head['headers']['Cache-Control']);
                $pdo->exec("UPDATE services SET status = 'suspended' WHERE id = 1");
                test_assert_same(404, $send('GET', $assetPath)['status']);
                $pdo->exec("UPDATE services SET status = 'active' WHERE id = 1");
                $pdo->exec('UPDATE paid_access_asset_grants SET expires_at = 1 WHERE website_id = 1');
                test_assert_same(404, $send('HEAD', $assetPath)['status']);
                $oldGrant = ['action' => 'grant', 'days' => '0', 'member' => '1', 'asset' => '1'] + $ownerCsrf;
                test_assert_same(409, $send('POST', $ownerPath, $oldGrant)['status']);
                $oldRestore = ['action' => 'restore_grant', 'revision' => '1'] + $oldGrant;
                test_assert_same(303, $send('POST', $ownerPath, $oldRestore)['status']);
                test_assert_same(303, $send('POST', $ownerPath, ['action' => 'revoke_grant', 'revision' => '2'] + $oldGrant)['status']);
                test_assert_same(409, $send('POST', $ownerPath, $oldGrant)['status']);
                test_assert_same(409, $send('POST', $ownerPath, $oldRestore)['status']);
                test_assert_same(404, $send('HEAD', $assetPath)['status']);
                test_assert_same(303, $send('POST', $ownerPath, ['revision' => '3'] + $oldRestore)['status']);

                $pagesPath = '/services/1/paid-access/private-pages';
                $privatePagePath = $pagesPath . '/1';
                $readerPath = $portalPath . '/pages/1';
                $attachmentPath = $readerPath . '/attachments/1';
                $savePage = ['action' => 'save', 'draft' => '0', 'create_key' => str_repeat('e', 32), 'title' => 'Private workshop guide',
                    'body' => 'Read <workshop notes> before class.', 'attachment_id' => '1'] + $ownerCsrf;
                test_assert_same(303, $send('POST', $pagesPath, $savePage)['status']);
                test_assert_same(404, $send('GET', $readerPath)['status']);
                test_assert_same(404, $send('HEAD', $attachmentPath)['status']);
                $publish = ['action' => 'publish', 'draft' => '1', 'generation' => '0'] + $ownerCsrf;
                test_assert_same(303, $send('POST', $privatePagePath, $publish)['status']);
                $grantPage = ['action' => 'grant', 'generation' => '1', 'member' => '1', 'days' => '7'] + $ownerCsrf;
                test_assert_same(303, $send('POST', $privatePagePath, $grantPage)['status']);
                $privateHtml = $send('GET', $readerPath);
                test_assert_same(200, $privateHtml['status']);
                test_assert_true(str_contains($privateHtml['body'], '&lt;workshop notes&gt;') && str_contains($privateHtml['body'], $attachmentPath));
                $attachedPdf = $send('GET', $attachmentPath);
                $attachedHead = $send('HEAD', $attachmentPath);
                test_assert_same($content, $attachedPdf['body']);
                test_assert_same(200, $attachedHead['status']);
                test_assert_same('', $attachedHead['body']);
                test_assert_same($attachedPdf['headers'], $attachedHead['headers']);
                $privateHead = $send('HEAD', $readerPath);
                test_assert_same(200, $privateHead['status']);
                test_assert_same('', $privateHead['body']);
                test_assert_same('private, no-store', $privateHead['headers']['Cache-Control']);
                test_assert_same(303, $send('POST', $privatePagePath, ['action' => 'unpublish', 'generation' => '1'] + $publish)['status']);
                test_assert_same(404, $send('GET', $readerPath)['status']);
                test_assert_same(404, $send('GET', $attachmentPath)['status']);
                test_assert_same(303, $send('POST', $privatePagePath, ['generation' => '2'] + $publish)['status']);
                test_assert_same(404, $send('HEAD', $readerPath)['status']);
                test_assert_same(409, $send('POST', $privatePagePath, $grantPage)['status']);
                test_assert_same(303, $send('POST', $privatePagePath, ['generation' => '3'] + $grantPage)['status']);
                test_assert_same(200, $send('HEAD', $readerPath)['status']);
                test_assert_same(404, $send('HEAD', $attachmentPath)['status']);
                test_assert_same(200, $send('HEAD', $readerPath . '/attachments/3')['status']);

                $pdo->exec('INSERT INTO user_roles (user_id, role_id, created_at) VALUES (1, 2, NOW())');
                $remove = ['action' => 'revoke_member', 'member' => '1'] + $ownerCsrf;
                test_assert_same(409, $send('POST', $ownerPath, $remove)['status']);
                test_assert_same(200, $send('HEAD', $assetPath)['status']);
                $pdo->exec('DELETE FROM user_roles WHERE user_id = 1 AND role_id = 2');
                test_assert_same(303, $send('POST', $ownerPath, $remove)['status']);
                test_assert_same(404, $send('GET', $assetPath)['status']);
                test_assert_same(404, $send('GET', $readerPath)['status']);
                test_assert_true(!str_contains((string) json_encode($pdo->query("SELECT context_json FROM audit_logs WHERE action LIKE 'paid_access.%'")->fetchAll()), $code));
            } finally {
                $_SESSION = $priorSession;
            }

            // New private replies run against the actual migrated InnoDB schema.
            $replyThread=$threads->create(1,1,1,$destination,1,'Private follow-up','Opening',str_repeat('d',32));
            $replies=new App\Services\ForumReplyService($app);
            $replies->add(1,1,1,$replyThread,1,1,'First private reply',str_repeat('e',32));
            test_assert_same('First private reply',$replies->listing(1,1,$replyThread)['replies'][0]['body_text']);
            test_assert_throws(fn()=>$replies->listing(2,2,$replyThread),DomainException::class);
            $moderation=new App\Services\ForumReplyModeration($app);
            $replyId=(int)$replies->listing(1,1,$replyThread)['replies'][0]['id'];
            $moderation->decide(1,1,1,$replyThread,$replyId,0,1,1,true,'Private review');
            test_assert_same('',$replies->listing(1,1,$replyThread)['replies'][0]['body_text']);
            test_assert_same('First private reply',$moderation->review(1,1,$replyThread,$replyId)['reply']['body_text']);
            test_assert_throws(fn()=>$moderation->decide(1,1,1,$replyThread,$replyId,0,1,1,true,'Replay'),App\Services\ForumThreadConflict::class);
            $moderation->decide(1,1,1,$replyThread,$replyId,1,1,1,false,'Restored after review');
            test_assert_same(2,count($moderation->review(1,1,$replyThread,$replyId)['decisions']));

            test_assert_throws(fn()=>$replies->add(1,1,1,$replyThread,1,1,'Replay',str_repeat('e',32)),App\Services\ForumThreadConflict::class);
            $pdo->exec('DELETE FROM user_roles WHERE user_id=1 AND role_id=1');
            test_assert_throws(fn()=>$replies->add(1,1,1,$replyThread,1,1,'Revoked',str_repeat('f',32)),App\Services\ForumWritePermissionChanged::class);
            test_assert_throws(fn()=>$moderation->decide(1,1,1,$replyThread,$replyId,2,1,1,true,'Revoked'),App\Services\ForumWritePermissionChanged::class);
            $pdo->exec('INSERT INTO user_roles (user_id,role_id,created_at) VALUES (1,1,NOW())');
            $pdo->exec("CREATE TRIGGER fixture_reject_reply BEFORE INSERT ON forum_thread_replies FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='fixture reply failure'");
            test_assert_throws(fn()=>$replies->add(1,1,1,$replyThread,1,1,'Failure',str_repeat('f',32)),PDOException::class);
            test_assert_true(!$pdo->inTransaction());
            test_assert_same(1,(int)$pdo->query('SELECT COUNT(*) FROM forum_thread_replies')->fetchColumn());
            $pdo->exec('DROP TRIGGER fixture_reject_reply');
            $pdo->exec('RENAME TABLE forum_thread_replies TO fixture_saved_replies');
            try {
                $pdo->exec('CREATE TABLE forum_thread_replies LIKE fixture_saved_replies');
                $pdo->exec('ALTER TABLE forum_thread_replies ENGINE=MyISAM');
                test_assert_throws(fn()=>$replies->add(1,1,1,$replyThread,1,1,'Nontransactional',str_repeat('f',32)),RuntimeException::class,'transactional tables');
                test_assert_same(0,(int)$pdo->query('SELECT COUNT(*) FROM forum_thread_replies')->fetchColumn());
            } finally {
                $pdo->exec('DROP TABLE forum_thread_replies');
                $pdo->exec('RENAME TABLE fixture_saved_replies TO forum_thread_replies');
            }
            $pdo->exec("CREATE TRIGGER fixture_reject_decision BEFORE INSERT ON forum_reply_decisions FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='fixture decision failure'");
            test_assert_throws(fn()=>$moderation->decide(1,1,1,$replyThread,$replyId,2,1,1,true,'Failed storage'),PDOException::class);
            test_assert_true(!$pdo->inTransaction());
            $pdo->exec('DROP TRIGGER fixture_reject_decision');
            test_assert_same(2,count($moderation->review(1,1,$replyThread,$replyId)['decisions']));
            $pdo->exec('RENAME TABLE forum_reply_decisions TO fixture_saved_decisions');
            try {
                $pdo->exec('CREATE TABLE forum_reply_decisions LIKE fixture_saved_decisions');
                $pdo->exec('ALTER TABLE forum_reply_decisions ENGINE=MyISAM');
                test_assert_throws(fn()=>$moderation->decide(1,1,1,$replyThread,$replyId,0,1,1,true,'Nontransactional'),RuntimeException::class,'transactional tables');
                test_assert_same(0,(int)$pdo->query('SELECT COUNT(*) FROM forum_reply_decisions')->fetchColumn());
            } finally {
                $pdo->exec('DROP TABLE forum_reply_decisions');
                $pdo->exec('RENAME TABLE fixture_saved_decisions TO forum_reply_decisions');
            }
            $threads->setLocked(1,1,1,$replyThread,1,1,true);
            test_assert_throws(fn()=>$replies->add(1,1,1,$replyThread,2,1,'Locked',str_repeat('f',32)),App\Services\ForumThreadConflict::class);
            test_assert_same(1,count($replies->listing(1,1,$replyThread)['replies']));

            $reports = $app->forumReports();
            $reportKey = str_repeat('b', 32);
            $reportId = $reports->flag(1, 1, 1, $thread, 3, 1, 'Review the moved message', $reportKey);
            test_assert_true($reportId > 0);
            test_assert_throws(fn () => $reports->flag(1, 1, 2, $thread, 3, 1, 'Foreign operator', str_repeat('c', 32)), App\Services\ForumReportConflict::class);
            test_assert_throws(fn () => $reports->flag(1, 1, 1, $thread, 3, 1, 'Duplicate form', $reportKey), App\Services\ForumReportConflict::class);
            test_assert_same([], $reports->queue(2, 2, false, null)['reports']);
            test_assert_same([$reportId], array_map('intval', array_column($reports->queue(1, 1, false, null)['reports'], 'id')));
            $reports->decide(1, 1, 1, $reportId, 0, 3, 1, true, 'Reviewed');
            test_assert_throws(fn () => $reports->decide(1, 1, 1, $reportId, 0, 3, 1, true, 'Stale decision'), App\Services\ForumReportConflict::class);
            test_assert_same([$reportId], array_map('intval', array_column($reports->queue(1, 1, true, null)['reports'], 'id')));
            $reports->decide(1, 1, 1, $reportId, 1, 3, 1, false, 'Follow up');
            test_assert_same(['Follow up', 'Reviewed'], array_column($reports->report(1, 1, $reportId)['decisions'], 'reason'));

            $pdo->exec('DELETE FROM websites WHERE id=1');
            test_assert_same(1, (int) $pdo->query('SELECT COUNT(*) FROM forum_categories')->fetchColumn());
            test_assert_same(0, (int) $pdo->query('SELECT COUNT(*) FROM forum_threads')->fetchColumn());
            test_assert_same(0, (int) $pdo->query('SELECT COUNT(*) FROM forum_thread_replies')->fetchColumn());
            test_assert_same(0, (int) $pdo->query('SELECT COUNT(*) FROM forum_reply_decisions')->fetchColumn());
            test_assert_same(0, (int) $pdo->query('SELECT COUNT(*) FROM paid_access_offer_revisions')->fetchColumn());
            test_assert_same(0, (int) $pdo->query('SELECT COUNT(*) FROM paid_access_private_assets')->fetchColumn());
            test_assert_same(0, (int) $pdo->query('SELECT COUNT(*) FROM paid_access_asset_grants')->fetchColumn());
            test_assert_same(0, (int) $pdo->query('SELECT COUNT(*) FROM paid_access_private_publications')->fetchColumn());
            test_assert_same(0, (int) $pdo->query('SELECT COUNT(*) FROM paid_access_page_grants')->fetchColumn());
            test_assert_same(0, (int) $pdo->query('SELECT COUNT(*) FROM paid_access_private_page_attachments')->fetchColumn());
            test_assert_same(0, (int) $pdo->query('SELECT COUNT(*) FROM forum_thread_reports')->fetchColumn());
            test_assert_same(0, (int) $pdo->query('SELECT COUNT(*) FROM forum_report_decisions')->fetchColumn());

            $pdo->exec(<<<'SQL'
                INSERT INTO users (id, customer_id, name, email, password_hash, created_at, updated_at)
                VALUES (9, 2, 'Store fixture owner', 'store-quote@example.invalid', 'fixture-unused', NOW(), NOW());
                INSERT INTO user_roles (user_id, role_id, created_at) SELECT 9, id, NOW() FROM roles WHERE name = 'customer';
                SQL);
            $store = $app->storeProducts();
            $productFields = [
                'name' => 'Sample product', 'sku' => 'SAMPLE', 'description' => '', 'price' => '12.30', 'available' => '1',
            ];
            $productId = $store->saveDraft(2, 2, null, 0, $productFields, 9);
            $checkout = $app->storeCheckoutDrafts();
            $key = str_repeat('a', 64);
            $quoteId = $checkout->save(2, 2, 9, $productId, null, 1, null, '2', $key);
            test_assert_same($quoteId, $checkout->save(2, 2, 9, $productId, null, 1, null, '2', $key));
            $variantFields = ['name' => 'Blue', 'sku' => 'SAMPLE-BLUE', 'stock_quantity' => '4', 'available' => '1'];
            $variantId = $store->saveVariant(2, 2, $productId, null, 0, $variantFields, 9);
            test_assert_same(1, $store->saveStockThreshold(2, 2, 0, '2', 9));
            $catalogWrites = [
                fn () => $store->saveDraft(2, 2, $productId, 1, ['name' => 'New draft name'] + $productFields, 9),
                fn () => $store->saveVariant(2, 2, $productId, $variantId, 1, ['stock_quantity' => '8'] + $variantFields, 9),
                fn () => $store->saveStockThreshold(2, 2, 1, '6', 9),
            ];
            foreach ([
                ["DELETE ur FROM user_roles ur INNER JOIN roles r ON r.id = ur.role_id WHERE ur.user_id = 9 AND r.name = 'customer'",
                    "INSERT INTO user_roles (user_id, role_id, created_at) SELECT 9, id, NOW() FROM roles WHERE name = 'customer'"],
                ["INSERT INTO user_roles (user_id, role_id, created_at) SELECT 9, id, NOW() FROM roles WHERE name = 'admin'",
                    "DELETE ur FROM user_roles ur INNER JOIN roles r ON r.id = ur.role_id WHERE ur.user_id = 9 AND r.name = 'admin'"],
                ['UPDATE users SET is_active = 0 WHERE id = 9', 'UPDATE users SET is_active = 1 WHERE id = 9'],
                ['UPDATE users SET customer_id = 1 WHERE id = 9', 'UPDATE users SET customer_id = 2 WHERE id = 9'],
            ] as [$revoke, $restore]) {
                $pdo->exec($revoke);
                foreach ($catalogWrites as $write) {
                    test_assert_throws($write, App\Services\StoreWritePermissionChanged::class, 'permissions changed');
                }
                $pdo->exec($restore);
            }
            test_assert_same(4, (int) $pdo->query("SELECT COUNT(*) FROM audit_logs WHERE action LIKE 'store.%'")->fetchColumn());
            foreach ($catalogWrites as $write) {
                $write();
            }
            foreach (['website_store_products', 'website_store_variants', 'website_store_settings'] as $table) {
                test_assert_same(2, (int) $pdo->query('SELECT revision FROM ' . $table)->fetchColumn());
            }
            $pdo->exec("INSERT INTO user_roles (user_id, role_id, created_at) SELECT 9, id, NOW() FROM roles WHERE name = 'admin'");
            foreach ([$key, str_repeat('b', 64)] as $attempt) {
                test_assert_throws(fn () => $checkout->save(2, 2, 9, $productId, null, 1, null, '2', $attempt),
                    App\Services\StoreProductConflict::class, 'permissions changed');
            }
            $pdo->exec("DELETE ur FROM user_roles ur INNER JOIN roles r ON r.id = ur.role_id WHERE ur.user_id = 9 AND r.name = 'admin'");
            $pdo->exec('UPDATE users SET customer_id = 1 WHERE id = 9');
            test_assert_throws(fn () => $checkout->save(2, 2, 9, $productId, null, 1, null, '2', $key),
                App\Services\StoreProductConflict::class, 'permissions changed');
            test_assert_same(1, (int) $pdo->query('SELECT COUNT(*) FROM website_store_checkout_drafts')->fetchColumn());
            test_assert_same(2460, (int) $pdo->query('SELECT subtotal_minor FROM website_store_checkout_drafts')->fetchColumn());
        });
    },
    'builder enrollment migration preserves legacy website content and publication without inferring enrollment' => static function () use ($server, $dsn, $user, $password, $sourceRoot): void {
        migration_fixture($server, $dsn, $user, $password, $sourceRoot, static function ($root, $pdo) use ($sourceRoot): void {
            $enrollmentMigration = '019_website_builder_enrollment.sql';
            foreach (glob($sourceRoot . '/migrations/*.sql') as $file) {
                if (basename($file) < $enrollmentMigration) {
                    copy($file, $root . '/migrations/' . basename($file));
                }
            }
            [$status, $output] = run_migration_cli($root);
            test_assert_same(0, $status, $output);
            test_assert_same(18, (int) $pdo->query('SELECT COUNT(*) FROM migrations')->fetchColumn());

            // A builder-capable plan and historical revisions must not imply ownership.
            $pdo->exec(<<<'SQL'
                INSERT INTO customers (id, name, billing_email, created_at, updated_at)
                VALUES (1, 'Legacy fixture', 'legacy@example.invalid', '2024-01-01 10:00:00', '2024-01-02 10:00:00');
                INSERT INTO products (id, name, service_type, created_at, updated_at)
                VALUES (1, 'Legacy hosting', 'website_hosting', '2024-01-01 10:00:00', '2024-01-02 10:00:00');
                INSERT INTO plans (id, product_id, name, price_monthly, builder_enabled, created_at, updated_at)
                VALUES (1, 1, 'Builder-capable hosting', 10.00, 1, '2024-01-01 10:00:00', '2024-01-02 10:00:00');
                INSERT INTO services (id, customer_id, plan_id, name, service_type, status, billing_status, created_at, updated_at)
                VALUES (1, 1, 1, 'Legacy website hosting', 'website_hosting', 'active', 'current', '2024-01-01 10:00:00', '2024-01-02 10:00:00');
                INSERT INTO websites (id, service_id, name, site_path, publish_status, theme_json, published_at, created_at, updated_at)
                VALUES (1, 1, 'Legacy website', '/fixture/legacy-live', 'published', '{"accent":"#123456","custom":"retain me"}', '2024-01-03 10:00:00', '2024-01-01 10:00:00', '2024-01-03 10:00:00');
                INSERT INTO website_pages (id, website_id, title, slug, seo_title, seo_description, is_homepage, is_published, created_at, updated_at)
                VALUES (1, 1, 'Legacy home', '', 'Legacy SEO', 'Preserve this description', 1, 1, '2024-01-01 10:00:00', '2024-01-04 10:00:00'),
                       (2, 1, 'Legacy draft', 'draft', NULL, NULL, 0, 0, '2024-01-02 10:00:00', '2024-01-04 10:00:00');
                INSERT INTO website_page_revisions (id, page_id, revision_number, content_json, created_at)
                VALUES (1, 1, 1, '{"blocks":[{"type":"text","content":"Published legacy content"}]}', '2024-01-02 10:00:00'),
                       (2, 1, 2, '{"blocks":[{"type":"text","content":"Unpublished legacy edits"}]}', '2024-01-04 10:00:00'),
                       (3, 2, 1, '{"blocks":[{"type":"text","content":"Draft-only legacy content"}]}', '2024-01-04 10:00:00');
                UPDATE website_pages SET current_revision_id = 2, published_revision_id = 1 WHERE id = 1;
                UPDATE website_pages SET current_revision_id = 3 WHERE id = 2;
                SQL);
            $before = [];
            foreach (['websites', 'website_pages', 'website_page_revisions'] as $table) {
                $before[$table] = $pdo->query('SELECT * FROM ' . $table . ' ORDER BY id')->fetchAll();
            }

            copy($sourceRoot . '/migrations/' . $enrollmentMigration, $root . '/migrations/' . $enrollmentMigration);
            [$status, $output] = run_migration_cli($root);
            test_assert_same(0, $status, $output);
            test_assert_true(str_contains($output, 'Applied migration: ' . $enrollmentMigration), $output);
            test_assert_same(19, (int) $pdo->query('SELECT COUNT(*) FROM migrations')->fetchColumn());

            $websites = $pdo->query('SELECT * FROM websites ORDER BY id')->fetchAll();
            foreach ($websites as &$website) {
                test_assert_same(0, (int) $website['builder_enrolled'], 'Legacy websites must remain unenrolled.');
                unset($website['builder_enrolled']);
            }
            unset($website);
            test_assert_same($before['websites'], $websites, 'Legacy website fields changed.');
            foreach (['website_pages', 'website_page_revisions'] as $table) {
                test_assert_same($before[$table], $pdo->query('SELECT * FROM ' . $table . ' ORDER BY id')->fetchAll(), $table . ' changed.');
            }
            $column = $pdo->query("SHOW COLUMNS FROM websites LIKE 'builder_enrolled'")->fetch();
            test_assert_same('tinyint(1)', $column['Type']);
            test_assert_same('NO', $column['Null']);
            test_assert_same('0', (string) $column['Default']);

            $ledger = $pdo->query('SELECT * FROM migrations ORDER BY id')->fetchAll();
            $after = [];
            foreach (['websites', 'website_pages', 'website_page_revisions'] as $table) {
                $after[$table] = $pdo->query('SELECT * FROM ' . $table . ' ORDER BY id')->fetchAll();
            }
            [$status, $output] = run_migration_cli($root);
            test_assert_same(0, $status, $output);
            test_assert_true(!str_contains($output, 'Applied migration:'), $output);
            test_assert_same($ledger, $pdo->query('SELECT * FROM migrations ORDER BY id')->fetchAll());
            foreach ($after as $table => $rows) {
                test_assert_same($rows, $pdo->query('SELECT * FROM ' . $table . ' ORDER BY id')->fetchAll(), $table . ' changed on rerun.');
            }
        });
    },
    'Forms receipt upgrade preserves live records during clean and interrupted migrations' => static function () use ($server, $dsn, $user, $password, $sourceRoot): void {
        $migration = '043_forms_preserve_receipts_on_page_delete.sql';
        $pageKey = 'fk_form_submissions_page';
        $transitionKey = 'fk_form_submissions_page_migration_043';
        $websiteKey = 'fk_form_submissions_website';
        $interruptions = [
            'clean upgrade' => null,
            'interrupted after dropping the old key' => 'DROP FOREIGN KEY IF EXISTS ' . $pageKey . ';',
            'interrupted after installing the new key' => "ADD CONSTRAINT $pageKey FOREIGN KEY (page_id)\n        REFERENCES website_pages(id) ON DELETE SET NULL;",
        ];
        foreach ($interruptions as $case => $boundary) {
            migration_fixture($server, $dsn, $user, $password, $sourceRoot, static function ($root, $pdo) use ($sourceRoot, $migration, $pageKey, $transitionKey, $websiteKey, $case, $boundary): void {
                foreach (glob($sourceRoot . '/migrations/*.sql') as $file) {
                    if (basename($file) < $migration) {
                        copy($file, $root . '/migrations/' . basename($file));
                    }
                }
                [$status, $output] = run_migration_cli($root);
                test_assert_same(0, $status, $output);

                $pdo->exec(<<<'SQL'
                    INSERT INTO customers (id, name, billing_email, created_at, updated_at)
                    VALUES (1, 'First account', 'first@example.invalid', NOW(), NOW()),
                           (2, 'Second account', 'second@example.invalid', NOW(), NOW());
                    INSERT INTO products (id, name, service_type, created_at, updated_at)
                    VALUES (1, 'Fixture hosting', 'website_hosting', NOW(), NOW());
                    INSERT INTO plans (id, product_id, name, price_monthly, created_at, updated_at)
                    VALUES (1, 1, 'Fixture plan', 0.00, NOW(), NOW());
                    INSERT INTO services (id, customer_id, plan_id, name, service_type, status, billing_status, created_at, updated_at)
                    VALUES (10, 1, 1, 'First service', 'website_hosting', 'active', 'current', NOW(), NOW()),
                           (11, 2, 1, 'Second service', 'website_hosting', 'active', 'current', NOW(), NOW());
                    INSERT INTO websites (id, service_id, name, site_path, created_at, updated_at)
                    VALUES (20, 10, 'First site', '/fixture/forms-first', NOW(), NOW()),
                           (21, 11, 'Second site', '/fixture/forms-second', NOW(), NOW());
                    INSERT INTO website_pages (id, website_id, title, slug, created_at, updated_at)
                    VALUES (30, 20, 'First contact', '/contact', NOW(), NOW()),
                           (31, 21, 'Second contact', '/contact', NOW(), NOW());
                    INSERT INTO website_form_submissions
                        (id, website_id, page_id, submitted_name, submitted_email, submitted_message, created_at, inbox_archived_at, inbox_revision)
                    VALUES (1, 20, 30, 'First sender', 'sender1@example.invalid', 'Preserve the archived message', NOW(), '2026-01-02 12:00:00', 3),
                           (2, 20, 31, 'Mismatched sender', 'sender2@example.invalid', 'Legacy mismatch receives no provenance', NOW(), NULL, 0),
                           (3, 21, 31, 'Second sender', 'sender3@example.invalid', 'Preserve another account’s message', NOW(), NULL, 0);
                    INSERT INTO form_delivery_intents
                        (id, submission_id, website_id, service_id, customer_id, recipient, config_revision, state, attempts, claim_token, created_at, updated_at)
                    VALUES (5, 1, 20, 10, 1, 'alerts1@example.invalid', 4, 'unknown', 1, 'fixture-receipt-claim', NOW(), NOW()),
                           (6, 3, 21, 11, 2, 'alerts2@example.invalid', 2, 'held', 0, NULL, NOW(), NOW());
                    SQL);
                $receipts = static fn () => $pdo->query('SELECT id, website_id, submitted_name, submitted_email, submitted_message,
                    created_at, inbox_archived_at, inbox_revision FROM website_form_submissions ORDER BY id')->fetchAll();
                $intents = static fn () => $pdo->query('SELECT * FROM form_delivery_intents ORDER BY id')->fetchAll();
                $deleteRules = static fn () => $pdo->query("SELECT CONSTRAINT_NAME, DELETE_RULE FROM information_schema.REFERENTIAL_CONSTRAINTS
                    WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = 'website_form_submissions'
                    ORDER BY CONSTRAINT_NAME")->fetchAll(PDO::FETCH_KEY_PAIR);
                $originalReceipts = $receipts();
                $originalIntents = $intents();
                test_assert_same([$pageKey => 'CASCADE', $websiteKey => 'CASCADE'], $deleteRules(), $case);

                $migrationPath = $sourceRoot . '/migrations/' . $migration;
                if ($boundary !== null) {
                    $sql = file_get_contents($migrationPath);
                    test_assert_true(is_string($sql));
                    $sql = str_replace("\r\n", "\n", $sql);
                    $offset = strpos($sql, $boundary);
                    if ($offset === false) {
                        throw new RuntimeException('The interruption boundary is missing from the migration.');
                    }
                    $pdo->exec(substr($sql, 0, $offset + strlen($boundary)));
                    $expectedRules = [$transitionKey => 'SET NULL', $websiteKey => 'CASCADE'];
                    if (str_starts_with($boundary, 'ADD CONSTRAINT')) {
                        $expectedRules = [$pageKey => 'SET NULL'] + $expectedRules;
                    }
                    test_assert_same($expectedRules, $deleteRules(), $case);
                    test_assert_throws(fn () => $pdo->exec('UPDATE website_form_submissions SET page_id = 999 WHERE id = 1'), PDOException::class);
                    $pdo->exec("UPDATE website_pages SET title = 'Title changed before migration resumed' WHERE id = 30");
                }

                copy($migrationPath, $root . '/migrations/' . $migration);
                [$status, $output] = run_migration_cli($root);
                test_assert_same(0, $status, $case . ': ' . $output);
                test_assert_true(str_contains($output, 'Applied migration: ' . $migration), $output);
                test_assert_same([$pageKey => 'SET NULL', $websiteKey => 'CASCADE'], $deleteRules(), $case);
                test_assert_same($originalReceipts, $receipts(), $case);
                test_assert_same($originalIntents, $intents(), $case);

                $sources = static fn () => $pdo->query('SELECT source_page_id, source_page_title FROM website_form_submissions ORDER BY id')->fetchAll();
                $sourceFields = $sources();
                test_assert_same(30, (int) $sourceFields[0]['source_page_id']);
                test_assert_same('First contact', $sourceFields[0]['source_page_title'], $case);
                test_assert_same(['source_page_id' => null, 'source_page_title' => null], $sourceFields[1]);
                test_assert_same(31, (int) $sourceFields[2]['source_page_id']);
                test_assert_same('Second contact', $sourceFields[2]['source_page_title']);

                $pdo->exec('DELETE FROM website_pages WHERE id IN (30,31)');
                test_assert_same([null, null, null], $pdo->query('SELECT page_id FROM website_form_submissions ORDER BY id')->fetchAll(PDO::FETCH_COLUMN));
                test_assert_same($sourceFields, $sources(), $case);
                test_assert_same($originalReceipts, $receipts(), $case);
                test_assert_same($originalIntents, $intents(), $case);

                $pdo->exec('DELETE FROM websites WHERE id = 20');
                test_assert_same([$originalReceipts[2]], $receipts());
                test_assert_same([$originalIntents[1]], $intents());
            });
        }
    },
    'invalid inventory stops before creating a ledger or applying a valid prefix' => static function () use ($server, $dsn, $user, $password, $sourceRoot): void {
        migration_fixture($server, $dsn, $user, $password, $sourceRoot, static function (string $root, PDO $pdo): void {
            $dir = $root . '/migrations';
            $refuse = static function () use ($root, $pdo): void {
                [$code, $message] = run_migration_cli($root);
                test_assert_same(1, $code, $message);
                test_assert_true(str_contains($message, 'No migration was run.'), $message);
                test_assert_true(!str_contains($message, $root) && !str_contains($message, 'private'), $message);
                test_assert_same([], $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN));
            };
            $refuse();
            file_put_contents($dir . '/001_prior.sql', 'CREATE TABLE fixture_prior (id INT PRIMARY KEY);');
            foreach (['', " \t\n", str_repeat('x', 1_048_577)] as $invalid) {
                file_put_contents($dir . '/002_private.sql', $invalid);
                $refuse();
            }
            unlink($dir . '/002_private.sql');
            file_put_contents($dir . '/private.tmp', 'unexpected');
            $refuse();
            unlink($dir . '/private.tmp');
        });
    },
    'literal brackets in a release path do not skip migrations or expand a glob' => static function () use ($server, $dsn, $user, $password, $sourceRoot): void {
        migration_fixture($server, $dsn, $user, $password, $sourceRoot, static function (string $root, PDO $pdo): void {
            file_put_contents($root . '/migrations/001_prior.sql', 'CREATE TABLE fixture_prior (id INT PRIMARY KEY);');
            for ($i = 0; $i < 2; ++$i) {
                [$code, $message] = run_migration_cli($root);
                test_assert_same(0, $code, $message);
                test_assert_same($i === 0, str_contains($message, 'Applied migration: 001_prior.sql'));
                test_assert_same(['001_prior.sql'], $pdo->query('SELECT migration FROM migrations')->fetchAll(PDO::FETCH_COLUMN));
                test_assert_same(0, (int) $pdo->query('SELECT COUNT(*) FROM fixture_prior')->fetchColumn());
            }
        }, ' [blue]');
    },
    'an unknown or duplicate restored receipt blocks all pending SQL' => static function () use ($server, $dsn, $user, $password, $sourceRoot): void {
        migration_fixture($server, $dsn, $user, $password, $sourceRoot, static function (string $root, PDO $pdo): void {
            $pdo->exec('CREATE TABLE migrations (migration VARCHAR(255) NOT NULL)');
            file_put_contents($root . '/migrations/001_prior.sql', 'SELECT 1;');
            file_put_contents($root . '/migrations/002_pending.sql', 'CREATE TABLE fixture_pending (id INT);');
            foreach ([['099_private.sql'], ['001_prior.sql', '001_prior.sql']] as $receipts) {
                $pdo->exec('DELETE FROM migrations');
                foreach ($receipts as $name) {
                    $pdo->prepare('INSERT INTO migrations (migration) VALUES (?)')->execute([$name]);
                }
                [$code, $message] = run_migration_cli($root);
                test_assert_same(1, $code, $message);
                test_assert_true(str_contains($message, 'No migration was run.') && !str_contains($message, 'private'), $message);
                test_assert_same(['migrations'], $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN));
                test_assert_same($receipts, $pdo->query('SELECT migration FROM migrations')->fetchAll(PDO::FETCH_COLUMN));
            }
        });
    },
    'failed SQL and failed receipt writes retain recovery evidence without quoting private values' => static function () use ($server, $dsn, $user, $password, $sourceRoot): void {
        foreach (['applying SQL', 'recording the receipt'] as $stage) {
            migration_fixture($server, $dsn, $user, $password, $sourceRoot, static function (string $root, PDO $pdo) use ($stage): void {
                file_put_contents($root . '/migrations/001_prior.sql', 'CREATE TABLE fixture_prior (id INT);');
                [$status, $output] = run_migration_cli($root);
                test_assert_same(0, $status, $output);
                $sql = 'CREATE TABLE fixture_partial (id INT);';
                if ($stage === 'applying SQL') {
                    $pdo->exec("CREATE TABLE fixture_subscribers (address VARCHAR(120) NOT NULL);
                        INSERT INTO fixture_subscribers VALUES ('private-row@example.invalid'), ('private-row@example.invalid')");
                    $sql .= ' ALTER TABLE fixture_subscribers ADD UNIQUE (address);';
                    $diagnostic = 'SQLSTATE[23000] (driver 1062)';
                } else {
                    $pdo->exec("CREATE TRIGGER reject_receipt BEFORE INSERT ON migrations FOR EACH ROW
                        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='private-row@example.invalid'");
                    $diagnostic = 'SQLSTATE[45000] (driver 1644)';
                }
                file_put_contents($root . '/migrations/002_partial.sql', $sql);
                file_put_contents($root . '/migrations/003_after.sql', 'CREATE TABLE fixture_after (id INT);');
                [$status, $output] = run_migration_cli($root);
                test_assert_same(1, $status);
                test_assert_true(!str_contains($output, 'private-row'));
                test_assert_true(str_contains($output, '002_partial.sql while ' . $stage));
                test_assert_true(str_contains($output, $diagnostic));
                test_assert_true(str_contains($output, 'no rollback') && !str_contains($output, 'Migrations complete'));
                test_assert_same(['001_prior.sql'], $pdo->query('SELECT migration FROM migrations')->fetchAll(PDO::FETCH_COLUMN));
                $tables = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
                test_assert_true(in_array('fixture_partial', $tables, true));
                test_assert_true(!in_array('fixture_after', $tables, true));
            });
        }
    },
    'partial DDL failure reports original SQL error and filename without claiming rollback or running later files' => static function () use ($server, $dsn, $user, $password, $sourceRoot): void {
        migration_fixture($server, $dsn, $user, $password, $sourceRoot, static function ($root, $pdo): void {
            file_put_contents($root . '/migrations/001_prior.sql', 'CREATE TABLE fixture_prior (id INT PRIMARY KEY);');
            file_put_contents($root . '/migrations/002_partial.sql', 'CREATE TABLE fixture_partial (id INT PRIMARY KEY); INSERT INTO fixture_missing VALUES (1);');
            file_put_contents($root . '/migrations/003_after.sql', 'CREATE TABLE fixture_after (id INT PRIMARY KEY);');
            [$status, $output] = run_migration_cli($root);
            test_assert_true($status !== 0, 'Failed migration must exit nonzero.');
            test_assert_true(str_contains($output, '002_partial.sql'), $output);
            test_assert_true(str_contains($output, 'SQLSTATE') && str_contains($output, 'fixture_missing'), $output);
            test_assert_true(str_contains($output, 'may already be applied') && str_contains($output, 'no rollback'), $output);
            test_assert_true(!str_contains($output, 'There is no active transaction'), $output);
            test_assert_true(!str_contains($output, 'Migrations complete.'), $output);
            test_assert_same(['001_prior.sql'], $pdo->query('SELECT migration FROM migrations ORDER BY id')->fetchAll(PDO::FETCH_COLUMN));
            test_assert_same(['fixture_partial', 'fixture_prior', 'migrations'], $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN));
        });
    },
];
$tests['parent hold migration preserves legacy states without assuming reactivation authority'] = static function () use ($server, $dsn, $user, $password, $sourceRoot): void {
    migration_fixture($server, $dsn, $user, $password, $sourceRoot, static function ($root, $pdo) use ($sourceRoot): void {
        $pdo->exec("CREATE TABLE services(id BIGINT UNSIGNED PRIMARY KEY,status VARCHAR(40),suspension_reason TEXT);
            INSERT INTO services VALUES(1,'active',NULL),(2,'suspended','Independent legacy hold'),(3,'failed','Legacy failure')");
        $before = $pdo->query('SELECT * FROM services ORDER BY id')->fetchAll();
        copy($sourceRoot . '/migrations/020_parent_cascade_hold.sql', $root . '/migrations/020_parent_cascade_hold.sql');
        [$status, $output] = run_migration_cli($root);
        test_assert_same(0, $status, $output);
        test_assert_same($before, $pdo->query('SELECT id,status,suspension_reason FROM services ORDER BY id')->fetchAll());
        test_assert_same(0, (int) $pdo->query('SELECT COUNT(*) FROM services WHERE parent_hold_service_id IS NOT NULL')->fetchColumn());
        [$status, $output] = run_migration_cli($root);
        test_assert_same(0, $status, $output);
        test_assert_same(1, (int) $pdo->query('SELECT COUNT(*) FROM migrations')->fetchColumn());
    });
};
$tests['active development migration ledger upgrades synthetic rows to the current target without replay'] = static function () use ($server, $dsn, $user, $password, $sourceRoot): void {
    migration_fixture($server, $dsn, $user, $password, $sourceRoot, static function (string $root, PDO $pdo) use ($sourceRoot): void {
        $files = glob($sourceRoot . '/migrations/*.sql') ?: [];
        sort($files, SORT_STRING);
        $baseline = array_values(array_filter($files, static fn (string $file): bool => (int) substr(basename($file), 0, 3) <= 101));
        $later = array_values(array_diff($files, $baseline));
        test_assert_same(84, count($baseline), 'The active development source through migration 101 must be explicit.');
        test_assert_true(count($later) >= 9, 'The current target must include the nine observed pending migrations.');
        foreach ($baseline as $file) { copy($file, $root . '/migrations/' . basename($file)); }
        [$status, $output] = run_migration_cli($root);
        test_assert_same(0, $status, $output);
        $beforeLedger = $pdo->query('SELECT migration FROM migrations ORDER BY migration')->fetchAll(PDO::FETCH_COLUMN);
        test_assert_same(array_map('basename', $baseline), $beforeLedger);

        // Two synthetic custom sites exercise existing tenant bindings and
        // queued jobs before the later DDL, without using deployed data.
        $pdo->exec(<<<'SQL'
            INSERT INTO customers(id,name,billing_email,created_at,updated_at)
            VALUES(1,'First upgrade fixture','first-upgrade@example.invalid',NOW(),NOW()),
                  (2,'Second upgrade fixture','second-upgrade@example.invalid',NOW(),NOW());
            INSERT INTO products(id,name,service_type,created_at,updated_at)
            VALUES(1,'Custom-site hosting fixture','website_hosting',NOW(),NOW());
            INSERT INTO plans(id,product_id,name,price_monthly,builder_enabled,created_at,updated_at)
            VALUES(1,1,'Custom-site fixture plan',12.00,0,NOW(),NOW());
            INSERT INTO services(id,customer_id,plan_id,name,service_type,status,billing_status,created_at,updated_at)
            VALUES(1,1,1,'First custom site','website_hosting','active','paid',NOW(),NOW()),
                  (2,2,1,'Second custom site','website_hosting','active','paid',NOW(),NOW());
            INSERT INTO websites(id,service_id,name,site_path,theme_json,builder_enrolled,publish_status,created_at,updated_at)
            VALUES(1,1,'First custom site','/synthetic/upgrade-first','{}',0,'published',NOW(),NOW()),
                  (2,2,'Second custom site','/synthetic/upgrade-second','{}',0,'published',NOW(),NOW());
            INSERT INTO jobs(id,type,status,payload_json,available_at,created_at,updated_at)
            VALUES(11,'fixture_first','queued','{"service_id":1}',NOW(),NOW(),NOW()),
                  (12,'fixture_second','queued','{"service_id":2}',NOW(),NOW(),NOW());
            SQL);
        $beforeCustomers = $pdo->query('SELECT id,name,billing_email FROM customers ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
        $beforeServices = $pdo->query('SELECT id,customer_id,plan_id,name,service_type,status,billing_status FROM services ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
        $beforeWebsites = $pdo->query('SELECT id,service_id,name,site_path,builder_enrolled,publish_status FROM websites ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
        $beforeJobs = $pdo->query('SELECT id,type,status,payload_json FROM jobs ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
        foreach ($later as $file) { copy($file, $root . '/migrations/' . basename($file)); }
        [$status, $output] = run_migration_cli($root);
        test_assert_same(0, $status, $output);
        foreach ($later as $file) {
            test_assert_true(str_contains($output, 'Applied migration: ' . basename($file)), basename($file) . ' was not reported.');
        }
        $afterLedger = $pdo->query('SELECT migration FROM migrations ORDER BY migration')->fetchAll(PDO::FETCH_COLUMN);
        test_assert_same(array_map('basename', $files), $afterLedger);
        test_assert_same($beforeCustomers, $pdo->query('SELECT id,name,billing_email FROM customers ORDER BY id')->fetchAll(PDO::FETCH_ASSOC));
        test_assert_same($beforeServices, $pdo->query('SELECT id,customer_id,plan_id,name,service_type,status,billing_status FROM services ORDER BY id')->fetchAll(PDO::FETCH_ASSOC));
        test_assert_same($beforeWebsites, $pdo->query('SELECT id,service_id,name,site_path,builder_enrolled,publish_status FROM websites ORDER BY id')->fetchAll(PDO::FETCH_ASSOC));
        test_assert_same($beforeJobs, $pdo->query('SELECT id,type,status,payload_json FROM jobs ORDER BY id')->fetchAll(PDO::FETCH_ASSOC));
        test_assert_same([0, 0], array_map('intval', $pdo->query('SELECT raw_hosting_approval_revision FROM customers ORDER BY id')->fetchAll(PDO::FETCH_COLUMN)));
        test_assert_true($pdo->query("SHOW INDEX FROM jobs WHERE Key_name = 'idx_jobs_type_id'")->fetchAll() !== []);
        foreach (['website_builder_project_media', 'website_builder_project_receipts', 'raw_capture_receipts',
            'native_raw_restore_intents', 'website_statistics_pilot_page_days', 'invoice_stripe_failure_receipts',
            'mailbox_session_rotation_intents'] as $table) {
            test_assert_same([$table], $pdo->query('SHOW TABLES LIKE ' . $pdo->quote($table))->fetchAll(PDO::FETCH_COLUMN));
        }
        foreach (['attempt_token_sha256', 'attempt_revision_id'] as $column) {
            test_assert_true($pdo->query('SHOW COLUMNS FROM website_form_submissions LIKE ' . $pdo->quote($column))->fetchAll() !== []);
        }
        test_assert_true($pdo->query("SHOW COLUMNS FROM mailboxes LIKE 'native_session_generation'")->fetchAll() !== []);
        [$status, $output] = run_migration_cli($root);
        test_assert_same(0, $status, $output);
        test_assert_true(!str_contains($output, 'Applied migration:'), 'A repeated run must not replay DDL.');
        test_assert_same($afterLedger, $pdo->query('SELECT migration FROM migrations ORDER BY migration')->fetchAll(PDO::FETCH_COLUMN));
    });
};
$failed = 0;
foreach ($tests as $name => $test) {
    try { $test(); echo '[PASS] ' . $name . PHP_EOL; }
    catch (Throwable $e) { ++$failed; echo '[FAIL] ' . $name . ': ' . $e->getMessage() . PHP_EOL; }
}
echo 'Passed: ' . (count($tests) - $failed) . '; Failed: ' . $failed . PHP_EOL;
exit($failed > 0 ? 1 : 0);
