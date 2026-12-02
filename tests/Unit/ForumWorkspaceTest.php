<?php

declare(strict_types=1);

use App\Application;
use App\Http\Request;
use App\Http\Response;
use App\Services\AuthService;
use App\Services\ForumCategoryConflict;
use App\Services\ForumReportConflict;
use App\Services\ForumThreadConflict;
use App\Services\ForumReplyService;
use App\Services\ForumReplyModeration;

require_once dirname(__DIR__) . '/Support/ForumReplyFixture.php';

function forum_fixture(AuthService $auth): Application
{
    $app = new class($auth) extends Application {
        public function __construct(private readonly AuthService $fixtureAuth)
        {
            parent::__construct([
                'db' => [
                    'dsn' => 'sqlite::memory:', 'user' => '', 'pass' => '',
                    'options' => [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
                ],
                'name' => 'Forum fixture', 'paths' => ['views' => dirname(__DIR__, 2) . '/views'],
            ]);
        }

        public function auth(): AuthService
        {
            return $this->fixtureAuth;
        }
    };
    $app->db()->pdo()->exec(<<<'SQL'
        PRAGMA foreign_keys = ON;
        CREATE TABLE plans (id INTEGER PRIMARY KEY, builder_enabled INTEGER NOT NULL);
        CREATE TABLE services (id INTEGER PRIMARY KEY, customer_id INTEGER NOT NULL, service_type TEXT NOT NULL, plan_id INTEGER NOT NULL);
        CREATE TABLE websites (id INTEGER PRIMARY KEY, service_id INTEGER NOT NULL UNIQUE, name TEXT NOT NULL, builder_enrolled INTEGER NOT NULL, theme_json TEXT);
        CREATE TABLE users (id INTEGER PRIMARY KEY, customer_id INTEGER, is_active INTEGER NOT NULL);
        CREATE TABLE roles (id INTEGER PRIMARY KEY, name TEXT NOT NULL);
        CREATE TABLE user_roles (user_id INTEGER NOT NULL, role_id INTEGER NOT NULL, PRIMARY KEY (user_id, role_id));
        CREATE TABLE forum_categories (
            id INTEGER PRIMARY KEY, website_id INTEGER NOT NULL REFERENCES websites(id) ON DELETE CASCADE, name TEXT NOT NULL,
            name_key TEXT NOT NULL, description TEXT NOT NULL, is_archived INTEGER NOT NULL DEFAULT 0,
            revision INTEGER NOT NULL DEFAULT 1, UNIQUE(website_id, name_key)
        );
        CREATE TABLE forum_threads (
            id INTEGER PRIMARY KEY, category_id INTEGER NOT NULL REFERENCES forum_categories(id) ON DELETE CASCADE,
            create_key TEXT NOT NULL UNIQUE, title TEXT NOT NULL, body_text TEXT NOT NULL,
            is_locked INTEGER NOT NULL DEFAULT 0, revision INTEGER NOT NULL DEFAULT 1
        );
        CREATE TABLE forum_thread_reports (
            id INTEGER PRIMARY KEY, thread_id INTEGER NOT NULL REFERENCES forum_threads(id) ON DELETE CASCADE,
            thread_revision INTEGER NOT NULL, create_key TEXT NOT NULL UNIQUE, reason TEXT NOT NULL,
            actor_user_id INTEGER REFERENCES users(id) ON DELETE SET NULL, created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
        );
        CREATE TABLE forum_report_decisions (
            report_id INTEGER NOT NULL REFERENCES forum_thread_reports(id) ON DELETE CASCADE, revision INTEGER NOT NULL,
            is_resolved INTEGER NOT NULL, reason TEXT NOT NULL, actor_user_id INTEGER REFERENCES users(id) ON DELETE SET NULL,
            created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP, PRIMARY KEY (report_id, revision)
        );
        INSERT INTO users VALUES (1, 1, 1), (2, 2, 1), (3, 1, 0), (4, 1, 1), (5, 1, 1);
        INSERT INTO roles VALUES (1, 'customer'), (2, 'admin'), (3, 'member');
        INSERT INTO user_roles VALUES (1, 1), (2, 1), (3, 1), (4, 1), (4, 2), (5, 3);
        INSERT INTO plans VALUES (1, 1), (2, 0);
        INSERT INTO services VALUES (10, 1, 'website_hosting', 1), (11, 1, 'website_hosting', 1),
            (12, 2, 'website_hosting', 1), (13, 1, 'website_hosting', 2), (14, 1, 'website_hosting', 1);
        INSERT INTO websites (id,service_id,name,builder_enrolled) VALUES (20, 10, 'Design shop', 1), (21, 11, 'Other website', 1),
            (22, 12, 'Other customer', 1), (23, 13, 'No entitlement', 1), (24, 14, 'Not enrolled', 0);
        SQL);

    return $app;
}

function forum_fixture_auth(): AuthService
{
    return new class extends AuthService {
        public ?array $identity = ['id' => 1, 'customer_id' => 1, 'roles' => ['customer'], 'name' => 'Fixture owner'];

        public function __construct() {}

        public function user(): ?array
        {
            return $this->identity;
        }
    };
}

function forum_fixture_dispatch(Application $app): Closure
{
    $registeredRoutes = static fn (): \App\Http\Router => (require dirname(__DIR__, 2) . '/bootstrap/app.php')->router();
    $router = $registeredRoutes();
    return static function (string $method, string $path, array $form = [], array $query = [], array $server = []) use ($router, $app): array {
        $response = $router->dispatch(new Request($method, $path, $query, $form, '', $server), $app);
        $property = static fn (string $name): mixed => (new ReflectionProperty(Response::class, $name))->getValue($response);
        return [$property('status'), $property('headers'), $property('body')];
    };
}

return [
    'Private reply visibility filters preserve scoped pagination and redact hidden text' => static function (): void {
        $app = forum_fixture(forum_fixture_auth());
        $pdo = $app->db()->pdo();
        forum_reply_fixture_schema($pdo);
        $app->forumCategories()->save(1, 10, 1, null, null, 'General', '');
        $app->forumThreads()->create(1, 10, 1, 1, 1, 'Welcome', 'Opening', str_repeat('a', 32));
        $replies = new ForumReplyService($app);
        for ($i = 1; $i <= 27; $i++) {
            $replies->add(1, 10, 1, 1, 1, 1, 'Message ' . $i, str_pad(dechex($i), 32, '0', STR_PAD_LEFT));
        }
        $moderation = new ForumReplyModeration($app);
        $moderation->decide(1, 10, 1, 1, 1, 0, 1, 1, true, 'Hidden for review');
        $moderation->decide(1, 10, 1, 1, 27, 0, 1, 1, true, 'Hidden for review');
        $all = $replies->listing(1, 10, 1);
        test_assert_count(25, $all['replies']);
        test_assert_same(3, $all['nextBefore']);
        $visible = $replies->listing(1, 10, 1, null, 'visible');
        test_assert_count(25, $visible['replies']);
        test_assert_same(null, $visible['nextBefore']);
        test_assert_same(26, $visible['replies'][0]['id']);
        $hidden = $replies->listing(1, 10, 1, null, 'hidden');
        test_assert_same([27, 1], array_column($hidden['replies'], 'id'));
        test_assert_same(['', ''], array_column($hidden['replies'], 'body_text'));
        test_assert_same([1], array_column($replies->listing(1, 10, 1, 27, 'hidden')['replies'], 'id'));
        test_assert_same([], $replies->listing(1, 10, 1, 1, 'hidden')['replies']);
        test_assert_throws(fn () => $replies->listing(1, 10, 1, null, 'unknown'), DomainException::class);
        test_assert_throws(fn () => $replies->listing(2, 10, 1, null, 'hidden'), DomainException::class);
    },
    'Private reply filter links stay scoped and invalid query values fail closed' => static function (): void {
        $app = forum_fixture(forum_fixture_auth());
        $pdo = $app->db()->pdo();
        forum_reply_fixture_schema($pdo);
        $app->forumCategories()->save(1, 10, 1, null, null, 'General', '');
        $app->forumThreads()->create(1, 10, 1, 1, 1, 'Welcome', 'Opening', str_repeat('a', 32));
        $replies = new ForumReplyService($app);
        $replies->add(1, 10, 1, 1, 1, 1, 'Private evidence', str_repeat('b', 32));
        (new ForumReplyModeration($app))->decide(1, 10, 1, 1, 1, 0, 1, 1, true, 'Hide');
        $send = forum_fixture_dispatch($app);
        [$status, $headers, $body] = $send('GET', '/services/10/forum/threads/1/replies', [], ['visibility' => 'hidden']);
        test_assert_same(200, $status);
        test_assert_same('private, no-store', $headers['Cache-Control']);
        test_assert_true(str_contains($body, 'aria-label="Reply visibility"'));
        test_assert_true(str_contains($body, 'href="/services/10/forum/threads/1/replies?visibility=hidden" aria-current="page"'));
        test_assert_true(str_contains($body, 'Hidden reply. The saved text is retained'));
        test_assert_true(!str_contains($body, 'Private evidence'));
        [$status, , $olderBody] = $send('GET', '/services/10/forum/threads/1/replies', [], ['visibility' => 'hidden', 'before' => '1']);
        test_assert_same(200, $status);
        test_assert_true(str_contains($olderBody, 'No older replies in this view.'));
        test_assert_true(str_contains($olderBody, 'href="/services/10/forum/threads/1/replies?visibility=hidden">Newest replies</a>'));
        test_assert_same(404, $send('GET', '/services/10/forum/threads/1/replies', [], ['visibility' => 'other'])[0]);
        test_assert_same(404, $send('GET', '/services/10/forum/threads/1/replies', [], ['visibility' => ['hidden']])[0]);
        test_assert_same(404, $send('GET', '/services/11/forum/threads/1/replies', [], ['visibility' => 'hidden'])[0]);
    },
    'Forum inline category receipts describe the committed normalized fields without other private data' => static function (): void {
        $app = forum_fixture(forum_fixture_auth());
        $_SESSION['_csrf_token'] = 'forum-inline-unit';
        $created = $app->forumCategories()->save(1, 10, 1, null, null, 'First category', 'PRIVATE OLD');
        test_assert_same(1, $created['id']);
        $app->forumCategories()->save(1, 11, 1, null, null, 'PRIVATE OTHER CATEGORY', 'PRIVATE OTHER DESCRIPTION');
        $send = forum_fixture_dispatch($app);
        [$status, $headers, $body] = $send('POST', '/services/10/forum/categories/1', [
            '_csrf' => 'forum-inline-unit', 'action' => 'save', 'category_identity' => '1:1:10:1',
            'revision' => '1', 'name' => '  New <category>  ', 'description' => "  Line one\r\nLine two  ",
        ], [], ['HTTP_ACCEPT' => 'application/json']);
        test_assert_same(200, $status); test_assert_same('no-store', $headers['Cache-Control']);
        test_assert_same('Accept', $headers['Vary']); test_assert_true(str_starts_with($headers['Content-Type'], 'application/json'));
        test_assert_same(['ok' => true, 'snapshot' => ['identity' => '1:1:10:1', 'revision' => '2',
            'values' => ['name' => 'New <category>', 'description' => "Line one\nLine two"]]], json_decode($body, true));
        test_assert_true(!str_contains($body, 'PRIVATE'));
        $saved = $app->forumCategories()->workspace(1, 10, 1)['category'];
        test_assert_same(2, $saved['revision']); test_assert_same('New <category>', $saved['name']); test_assert_same(false, $saved['archived']);
    },
    'Forum inline category saves keep strict revisions and reject a stale second write' => static function (): void {
        $app = forum_fixture(forum_fixture_auth()); $_SESSION['_csrf_token'] = 'forum-inline-unit';
        $app->forumCategories()->save(1, 10, 1, null, null, 'First', ''); $send = forum_fixture_dispatch($app);
        $form = ['_csrf' => 'forum-inline-unit', 'action' => 'save', 'category_identity' => '1:1:10:1', 'revision' => '1', 'name' => 'Changed'];
        test_assert_same(200, $send('POST', '/services/10/forum/categories/1', $form, [], ['HTTP_ACCEPT'=>'application/json'])[0]);
        test_assert_same(409, $send('POST', '/services/10/forum/categories/1', $form, [], ['HTTP_ACCEPT'=>'application/json'])[0]);
        test_assert_same(2, $app->forumCategories()->workspace(1, 10, 1)['category']['revision']);
        test_assert_same(303, $send('POST', '/services/10/forum/categories/1', ['_csrf'=>'forum-inline-unit','action'=>'archive','revision'=>'2'])[0]);
        test_assert_same(true, $app->forumCategories()->workspace(1, 10, 1)['category']['archived']);
    },
    'Forum inline validation permits correction but does not take CSRF identity or fields from query parameters' => static function (): void {
        $app = forum_fixture(forum_fixture_auth()); $_SESSION['_csrf_token'] = 'forum-inline-unit';
        $app->forumCategories()->save(1, 10, 1, null, null, 'First', ''); $send = forum_fixture_dispatch($app);
        $form = ['_csrf'=>'forum-inline-unit','action'=>'save','category_identity'=>'1:1:10:1','revision'=>'1','name'=>'Changed'];
        foreach (['', ['Bad'], "Bad\nname", str_repeat('x', 81)] as $name) {
            [$status, , $body] = $send('POST','/services/10/forum/categories/1',array_replace($form,['name'=>$name]),[],['HTTP_ACCEPT'=>'application/json']);
            test_assert_same(422,$status); test_assert_true(is_string(json_decode($body,true)['errors']['category']));
        }
        foreach ([['_csrf',419],['category_identity',403],['revision',409],['name',422]] as [$key,$expected]) {
            test_assert_same($expected,$send('POST','/services/10/forum/categories/1',array_replace($form,[$key=>null]),[$key=>$form[$key]],['HTTP_ACCEPT'=>'application/json'])[0]);
        }
        test_assert_same(1,$app->forumCategories()->workspace(1,10,1)['category']['revision']);
        test_assert_same(200,$send('POST','/services/10/forum/categories/1',$form,[],['HTTP_ACCEPT'=>'application/json'])[0]);
    },
    'Forum inline category identity and existing authority deny changed actors accounts sites and enrollment' => static function (): void {
        $auth=forum_fixture_auth();$app=forum_fixture($auth);$_SESSION['_csrf_token']='forum-inline-unit';
        $app->forumCategories()->save(1,10,1,null,null,'First','');$send=forum_fixture_dispatch($app);
        $form=['_csrf'=>'forum-inline-unit','action'=>'save','category_identity'=>'1:1:10:1','revision'=>'1','name'=>'Changed'];
        $post=static fn(string $path='/services/10/forum/categories/1'):int=>$send('POST',$path,$form,[],['HTTP_ACCEPT'=>'application/json'])[0];
        $auth->identity['id']=2;test_assert_same(403,$post());$auth->identity['id']=1;
        $auth->identity['roles']=['admin','customer'];test_assert_same(403,$post());
        $auth->identity['roles']=['member'];test_assert_same(404,$post());
        $auth->identity=null;test_assert_same(401,$post());
        $auth->identity=['id'=>1,'customer_id'=>2,'roles'=>['customer']];test_assert_same(404,$post());
        $auth->identity=['id'=>1,'customer_id'=>1,'roles'=>['customer']];test_assert_same(404,$post('/services/11/forum/categories/1'));
        $pdo=$app->db()->pdo();$pdo->exec('DELETE FROM user_roles WHERE user_id=1');test_assert_same(403,$post());
        $pdo->exec('INSERT INTO user_roles VALUES(1,1);UPDATE websites SET builder_enrolled=0 WHERE id=20');test_assert_same(404,$post());
        test_assert_same('First',$pdo->query('SELECT name FROM forum_categories WHERE id=1')->fetchColumn());
    },
    'Forum inline category storage failure returns no receipt and leaves the existing category unchanged' => static function (): void {
        $app=forum_fixture(forum_fixture_auth());$_SESSION['_csrf_token']='forum-inline-unit';
        $app->forumCategories()->save(1,10,1,null,null,'First','');$pdo=$app->db()->pdo();
        $pdo->exec("CREATE TRIGGER deny_inline_category BEFORE UPDATE ON forum_categories BEGIN SELECT RAISE(ABORT,'PRIVATE STORAGE FAULT'); END");
        [$status,,$body]=forum_fixture_dispatch($app)('POST','/services/10/forum/categories/1',[
            '_csrf'=>'forum-inline-unit','action'=>'save','category_identity'=>'1:1:10:1','revision'=>'1','name'=>'Changed',
        ],[],['HTTP_ACCEPT'=>'application/json']);
        test_assert_same(503,$status);test_assert_same(['ok'=>false],json_decode($body,true));test_assert_true(!$pdo->inTransaction());
        test_assert_same(1,$app->forumCategories()->workspace(1,10,1)['category']['revision']);
    },
    'Forum inline negotiation cannot create archive or restore categories and snapshots escape script content' => static function (): void {
        $app=forum_fixture(forum_fixture_auth());$_SESSION['_csrf_token']='forum-inline-unit';
        $app->forumCategories()->save(1,10,1,null,null,'First','</script><script>window.injected=true</script>');$send=forum_fixture_dispatch($app);
        $form=['_csrf'=>'forum-inline-unit','action'=>'save','category_identity'=>'1:1:10:1','revision'=>'1','name'=>'Changed'];
        test_assert_same(400,$send('POST','/services/10/forum/categories/new',$form,[],['HTTP_ACCEPT'=>'application/json'])[0]);
        foreach(['archive','restore'] as $action)test_assert_same(400,$send('POST','/services/10/forum/categories/1',array_replace($form,['action'=>$action]),[],['HTTP_ACCEPT'=>'application/json'])[0]);
        [$status,,$body]=$send('GET','/services/10/forum/categories/1');test_assert_same(200,$status);
        test_assert_true(str_contains($body,'data-category-snapshot'));test_assert_true(!str_contains($body,'</script><script>window.injected'));
        test_assert_same(1,$app->forumCategories()->workspace(1,10,1)['category']['revision']);
    },
    'Private Forum appearance preview uses saved accent and samples without exposing discussion or hidden evidence' => static function (): void {
        $app=forum_fixture(forum_fixture_auth());$pdo=$app->db()->pdo();forum_reply_fixture_schema($pdo);
        $app->forumCategories()->save(1,10,1,null,null,'PRIVATE-CATEGORY','PRIVATE-DESCRIPTION');
        $app->forumThreads()->create(1,10,1,1,1,'PRIVATE-THREAD','PRIVATE-OPENING',str_repeat('1',32));
        (new ForumReplyService($app))->add(1,10,1,1,1,1,'PRIVATE-HIDDEN-REPLY',str_repeat('2',32));
        (new App\Services\ForumReplyModeration($app))->decide(1,10,1,1,1,0,1,1,true,'PRIVATE-MODERATION-REASON');
        $app->forumReports()->flag(1,10,1,1,1,1,'PRIVATE-REPORT-REASON',str_repeat('3',32));
        $pdo->prepare('UPDATE websites SET name=?,theme_json=? WHERE id=20')->execute(['Site <script>','{"accent":"#F0A","smtp_password":"PRIVATE-THEME-DETAIL"}']);
        $before=$pdo->query('SELECT total_changes()')->fetchColumn();$send=forum_fixture_dispatch($app);
        [$status,,$body]=$send('GET','/services/10/forum/appearance-preview');test_assert_same(200,$status);
        foreach(['Forum appearance preview','Sample forum index','Sample category','Sample thread','--accent:#f0a','Site &lt;script&gt;','/services/10/builder','Manage community'] as $text){test_assert_true(str_contains($body,$text),$text);}
        foreach(['PRIVATE-CATEGORY','PRIVATE-DESCRIPTION','PRIVATE-THREAD','PRIVATE-OPENING','PRIVATE-HIDDEN-REPLY','PRIVATE-MODERATION-REASON','PRIVATE-REPORT-REASON','PRIVATE-THEME-DETAIL','Site <script>'] as $text){test_assert_true(!str_contains($body,$text),$text);}
        test_assert_same($before,$pdo->query('SELECT total_changes()')->fetchColumn());
        test_assert_same(404,$send('POST','/services/10/forum/appearance-preview')[0]);
    },
    'Forum appearance preview retains refreshed identity tenant and enrollment boundaries' => static function (): void {
        $auth=forum_fixture_auth();$app=forum_fixture($auth);$send=forum_fixture_dispatch($app);$path='/services/10/forum/appearance-preview';
        test_assert_same(200,$send('GET',$path)[0]);
        $auth->identity['customer_id']=2;test_assert_same(404,$send('GET',$path)[0]);
        $auth->identity['customer_id']=1;$auth->identity['roles']=['member'];test_assert_same(404,$send('GET',$path)[0]);
        $auth->identity['roles']=['admin'];test_assert_same('/admin',$send('GET',$path)[1]['Location']);
        $auth->identity=null;test_assert_same('/login',$send('GET',$path)[1]['Location']);
        $auth->identity=['id'=>1,'customer_id'=>1,'roles'=>['customer']];
        $app->db()->pdo()->exec('UPDATE websites SET builder_enrolled=0 WHERE id=20');test_assert_same(404,$send('GET',$path)[0]);
    },
    'Appearance sample component links stay inside preview while ordinary component contracts remain scoped' => static function (): void {
        $category=['id'=>99,'name'=>'Sample <script>','description'=>'Plain <b>text','archived'=>true,'revision'=>1];
        $thread=['id'=>77,'title'=>'Sample <img>','locked'=>true,'category'=>$category];
        $a=(new App\Services\ForumCategoryRenderer())->render(10,$category,true);
        $b=(new App\Services\ForumThreadRenderer())->render(10,$thread,true);
        test_assert_true(str_contains($a,'href="#sample-category"')&&!str_contains($a,'/services/'));
        test_assert_true(str_contains($b,'href="#sample-thread"')&&!str_contains($b,'/services/'));
        test_assert_true(str_contains($a,'&lt;script&gt;')&&str_contains($b,'&lt;img&gt;'));
        test_assert_true(str_contains((new App\Services\ForumCategoryRenderer())->render(10,$category),'/services/10/forum/categories/99'));
    },
    'Owner reply moderation hides list text, preserves evidence and safely restores once' => static function (): void {
        $app=forum_fixture(forum_fixture_auth());$pdo=$app->db()->pdo();forum_reply_fixture_schema($pdo);
        $app->forumCategories()->save(1,10,1,null,null,'General','');
        $app->forumThreads()->create(1,10,1,1,1,'Welcome','Opening',str_repeat('a',32));
        $replies=new ForumReplyService($app);$replies->add(1,10,1,1,1,1,'Protected follow-up',str_repeat('b',32));
        $moderation=new App\Services\ForumReplyModeration($app);
        test_assert_same(0,(int)$moderation->review(1,10,1,1)['reply']['revision']);
        $moderation->decide(1,10,1,1,1,0,1,1,true,'Contains private details');
        $row=$replies->listing(1,10,1)['replies'][0];test_assert_same(true,$row['is_hidden']);test_assert_same('',$row['body_text']);
        test_assert_same('Protected follow-up',$moderation->review(1,10,1,1)['reply']['body_text']);
        test_assert_same(1,(int)$pdo->query('SELECT actor_user_id FROM forum_reply_decisions')->fetchColumn());
        test_assert_throws(fn()=>$moderation->decide(1,10,1,1,1,0,1,1,true,'Replay'),ForumThreadConflict::class);
        $moderation->decide(1,10,1,1,1,1,1,1,false,'Reviewed and safe');
        test_assert_same('Protected follow-up',$replies->listing(1,10,1)['replies'][0]['body_text']);
        test_assert_same(['Reviewed and safe','Contains private details'],array_column($moderation->review(1,10,1,1)['decisions'],'reason'));
        test_assert_throws(fn()=>$moderation->review(2,10,1,1),DomainException::class);
        test_assert_throws(fn()=>$moderation->review(1,11,1,1),DomainException::class);
        $app->forumThreads()->create(1,10,1,1,1,'Other thread','Other opening',str_repeat('c',32));
        test_assert_throws(fn()=>$moderation->review(1,10,2,1),DomainException::class);
        test_assert_throws(fn()=>$moderation->decide(1,10,1,2,1,2,1,1,true,'Foreign thread'),ForumThreadConflict::class);
        test_assert_same(2,(int)$pdo->query('SELECT COUNT(*) FROM forum_reply_decisions')->fetchColumn());
    },
    'Reply moderation rechecks actor enrollment and thread category versions and rolls back storage failures' => static function (): void {
        $app=forum_fixture(forum_fixture_auth());$pdo=$app->db()->pdo();forum_reply_fixture_schema($pdo);
        $app->forumCategories()->save(1,10,1,null,null,'General','');
        $app->forumThreads()->create(1,10,1,1,1,'Welcome','Opening',str_repeat('a',32));
        $replies=new ForumReplyService($app);$replies->add(1,10,1,1,1,1,'Retained evidence',str_repeat('b',32));
        $moderation=new App\Services\ForumReplyModeration($app);
        foreach ([
            ['UPDATE users SET is_active=0 WHERE id=1','UPDATE users SET is_active=1 WHERE id=1'],
            ['DELETE FROM user_roles WHERE user_id=1','INSERT INTO user_roles VALUES (1,1)'],
            ['INSERT INTO user_roles VALUES (1,2)','DELETE FROM user_roles WHERE user_id=1 AND role_id=2'],
            ['UPDATE users SET customer_id=2 WHERE id=1','UPDATE users SET customer_id=1 WHERE id=1'],
        ] as [$revoke,$restore]) {
            $pdo->exec($revoke);
            test_assert_throws(fn()=>$moderation->decide(1,10,1,1,1,0,1,1,true,'Revoked'),App\Services\ForumWritePermissionChanged::class);
            $pdo->exec($restore);
        }
        $pdo->exec('UPDATE websites SET builder_enrolled=0 WHERE id=20');
        test_assert_throws(fn()=>$moderation->decide(1,10,1,1,1,0,1,1,true,'Unenrolled'),ForumThreadConflict::class);
        $pdo->exec('UPDATE websites SET builder_enrolled=1 WHERE id=20');
        $app->forumThreads()->setLocked(1,10,1,1,1,1,true);
        test_assert_throws(fn()=>$moderation->decide(1,10,1,1,1,0,1,1,true,'Stale thread'),ForumThreadConflict::class);
        $moderation->decide(1,10,1,1,1,0,2,1,true,'Moderated while locked');
        $app->forumCategories()->setArchived(1,10,1,1,1,true);
        test_assert_throws(fn()=>$moderation->decide(1,10,1,1,1,1,2,1,false,'Stale category'),ForumThreadConflict::class);
        $pdo->exec("CREATE TRIGGER reject_decision BEFORE INSERT ON forum_reply_decisions BEGIN SELECT RAISE(ABORT,'fixture decision failure'); END");
        test_assert_throws(fn()=>$moderation->decide(1,10,1,1,1,1,2,2,false,'Failed restore'),PDOException::class);
        test_assert_true(!$pdo->inTransaction());test_assert_same(1,(int)$pdo->query('SELECT COUNT(*) FROM forum_reply_decisions')->fetchColumn());
        $pdo->exec('DROP TRIGGER reject_decision');
        $moderation->decide(1,10,1,1,1,1,2,2,false,'Reviewed while archived');
        test_assert_same('Retained evidence',$replies->listing(1,10,1)['replies'][0]['body_text']);
    },
    'Reply decisions page history and retain records when actor is removed' => static function (): void {
        $app=forum_fixture(forum_fixture_auth());$pdo=$app->db()->pdo();forum_reply_fixture_schema($pdo);
        $app->forumCategories()->save(1,10,1,null,null,'General','');
        $app->forumThreads()->create(1,10,1,1,1,'Welcome','Opening',str_repeat('a',32));
        (new ForumReplyService($app))->add(1,10,1,1,1,1,'Evidence',str_repeat('b',32));
        $moderation=new App\Services\ForumReplyModeration($app);
        for($i=1;$i<=27;$i++){$moderation->decide(1,10,1,1,1,$i-1,1,1,$i%2===1,'Decision '.$i);}
        $page=$moderation->review(1,10,1,1);test_assert_same(25,count($page['decisions']));test_assert_same(3,$page['nextBefore']);
        test_assert_same([2,1],array_map('intval',array_column($moderation->review(1,10,1,1,3)['decisions'],'revision')));
        test_assert_same(27,(int)$moderation->review(1,10,1,1,3)['reply']['revision']);
        $pdo->exec('DELETE FROM users WHERE id=1');test_assert_same(27,(int)$pdo->query('SELECT COUNT(*) FROM forum_reply_decisions WHERE actor_user_id IS NULL')->fetchColumn());
        $pdo->exec('DELETE FROM forum_threads WHERE id=1');test_assert_same(0,(int)$pdo->query('SELECT COUNT(*) FROM forum_reply_decisions')->fetchColumn());
    },
    'Owner reply decision routes confirm explicit actions and retain failed reasons without leaking hidden text' => static function (): void {
        $auth=forum_fixture_auth();$app=forum_fixture($auth);$pdo=$app->db()->pdo();forum_reply_fixture_schema($pdo);
        $app->forumCategories()->save(1,10,1,null,null,'General','');
        $app->forumThreads()->create(1,10,1,1,1,'Welcome','Opening',str_repeat('a',32));
        (new ForumReplyService($app))->add(1,10,1,1,1,1,'PRIVATE-REPLY-EVIDENCE',str_repeat('b',32));
        $send=forum_fixture_dispatch($app);$path='/services/10/forum/threads/1/replies/1/moderation';
        $prior=$_SESSION??null;$_SESSION=['_csrf_token'=>'decision-unit-token'];
        try {
            [$status,,$html]=$send('GET',$path);test_assert_same(200,$status);test_assert_true(str_contains($html,'>Hide reply</button>'));
            $form=['action'=>'hide','revision'=>'0','thread_revision'=>'1','category_revision'=>'1','reason'=>'<script>retained</script>'];
            test_assert_same(403,$send('POST',$path,$form)[0]);$form['_csrf']='decision-unit-token';
            test_assert_same(422,$send('POST',$path,['reason'=>' ']+$form)[0]);
            test_assert_same(303,$send('POST',$path,$form)[0]);
            test_assert_true(!str_contains($send('GET','/services/10/forum/threads/1/replies')[2],'PRIVATE-REPLY-EVIDENCE'));
            test_assert_same(409,$send('POST',$path,$form)[0]);
            $restore=['action'=>'restore','revision'=>'1','reason'=>'Keep this reason']+$form;
            $pdo->exec("CREATE TRIGGER reject_decision BEFORE INSERT ON forum_reply_decisions BEGIN SELECT RAISE(ABORT,'PRIVATE-DECISION-SQL'); END");
            [$status,,$html]=$send('POST',$path,$restore);test_assert_same(503,$status);
            test_assert_true(str_contains($html,'Keep this reason'));test_assert_true(!str_contains($html,'PRIVATE-DECISION-SQL'));
            test_assert_true(!str_contains($html,'>Restore reply</button>'));
            $pdo->exec('DROP TRIGGER reject_decision');test_assert_same(303,$send('POST',$path,$restore)[0]);
            test_assert_same(404,$send('GET',str_replace('/10/','/11/',$path))[0]);
            $auth->identity['roles']=['member'];test_assert_same(404,$send('GET',$path)[0]);$auth->identity['roles']=['customer'];
            $pdo->exec('DROP TABLE forum_reply_decisions');
            [$status,,$html]=$send('GET',$path);test_assert_same(503,$status);test_assert_true(str_contains($html,'Back to private replies'));
        } finally {if($prior===null){unset($_SESSION);}else{$_SESSION=$prior;}}
    },
    'Private reply routes retain failed text, reject CSRF and missing setup without a dead end' => static function (): void {
        $auth=forum_fixture_auth();$app=forum_fixture($auth);$pdo=$app->db()->pdo();
        $app->forumCategories()->save(1,10,1,null,null,'General','');
        $app->forumThreads()->create(1,10,1,1,1,'Welcome','Opening',str_repeat('a',32));
        $send=forum_fixture_dispatch($app);$path='/services/10/forum/threads/1/replies';
        $prior=$_SESSION??null;$_SESSION=['_csrf_token'=>'reply-unit-token'];
        try {
            [$status,,$html]=$send('GET',$path);test_assert_same(503,$status);
            test_assert_true(str_contains($html,'Your thread is safe.'));
            test_assert_true(str_contains($html,'href="/services/10/forum/threads/1"'));
            forum_reply_fixture_schema($pdo);
            [$status,,$html]=$send('GET',$path);test_assert_same(200,$status);
            test_assert_true(str_contains($html,'No replies yet.'));
            $form=['body'=>'<script>retained</script>','create_key'=>str_repeat('b',32),'thread_revision'=>'1','category_revision'=>'1'];
            test_assert_same(403,$send('POST',$path,$form)[0]);
            $form['_csrf']='reply-unit-token';
            $pdo->exec("CREATE TRIGGER reject_reply BEFORE INSERT ON forum_thread_replies BEGIN SELECT RAISE(ABORT,'PRIVATE-SQL-FAILURE'); END");
            [$status,,$html]=$send('POST',$path,$form);test_assert_same(503,$status);
            test_assert_true(str_contains($html,'&lt;script&gt;retained&lt;/script&gt;'));
            test_assert_true(!str_contains($html,'PRIVATE-SQL-FAILURE'));
            test_assert_true(!str_contains($html,'>Save reply</button>'));
            test_assert_same(0,(int)$pdo->query('SELECT COUNT(*) FROM forum_thread_replies')->fetchColumn());
            $pdo->exec('DROP TRIGGER reject_reply');
            test_assert_same(303,$send('POST',$path,$form)[0]);
            test_assert_same(409,$send('POST',$path,$form)[0]);
            test_assert_same(404,$send('GET','/services/11/forum/threads/1/replies')[0]);
            $auth->identity['roles']=['member'];test_assert_same(404,$send('GET',$path)[0]);
        } finally {if($prior===null){unset($_SESSION);}else{$_SESSION=$prior;}}
    },
    'Private replies append once with current owner authority and stay website scoped' => static function (): void {
        $app=forum_fixture(forum_fixture_auth());$pdo=$app->db()->pdo();forum_reply_fixture_schema($pdo);
        $app->forumCategories()->save(1,10,1,null,null,'General','');
        $app->forumThreads()->create(1,10,1,1,1,'Welcome','Opening',str_repeat('a',32));
        $replies=new ForumReplyService($app);
        test_assert_same(1,$replies->add(1,10,1,1,1,1,"First\r\n<script>plain text</script>",str_repeat('b',32)));
        test_assert_same("First\n<script>plain text</script>",$replies->listing(1,10,1)['replies'][0]['body_text']);
        test_assert_same(1,(int)$pdo->query('SELECT actor_user_id FROM forum_thread_replies')->fetchColumn());
        test_assert_throws(fn()=>$replies->add(1,10,1,1,1,1,'Replay',str_repeat('b',32)),ForumThreadConflict::class);
        test_assert_throws(fn()=>$replies->listing(1,11,1),DomainException::class);
        test_assert_throws(fn()=>$replies->listing(2,10,1),DomainException::class);
        test_assert_throws(fn()=>$replies->add(1,11,1,1,1,1,'Foreign website',str_repeat('c',32)),ForumThreadConflict::class);
        foreach ([
            ['UPDATE users SET is_active=0 WHERE id=1','UPDATE users SET is_active=1 WHERE id=1'],
            ['DELETE FROM user_roles WHERE user_id=1','INSERT INTO user_roles VALUES (1,1)'],
            ['INSERT INTO user_roles VALUES (1,2)','DELETE FROM user_roles WHERE user_id=1 AND role_id=2'],
            ['UPDATE users SET customer_id=2 WHERE id=1','UPDATE users SET customer_id=1 WHERE id=1'],
        ] as [$revoke,$restore]) {
            $pdo->exec($revoke);
            test_assert_throws(fn()=>$replies->add(1,10,1,1,1,1,'Revoked',str_repeat('c',32)),App\Services\ForumWritePermissionChanged::class);
            $pdo->exec($restore);
        }
        test_assert_same(1,(int)$pdo->query('SELECT COUNT(*) FROM forum_thread_replies')->fetchColumn());
        test_assert_true(!$pdo->inTransaction());
    },
    'Private replies fence lock archive revision enrollment and failed storage without changing messages' => static function (): void {
        $app=forum_fixture(forum_fixture_auth());$pdo=$app->db()->pdo();forum_reply_fixture_schema($pdo);
        $app->forumCategories()->save(1,10,1,null,null,'General','');
        $app->forumThreads()->create(1,10,1,1,1,'Welcome','Opening',str_repeat('a',32));
        $replies=new ForumReplyService($app);$key=str_repeat('b',32);
        $app->forumThreads()->setLocked(1,10,1,1,1,1,true);
        test_assert_throws(fn()=>$replies->add(1,10,1,1,2,1,'Locked',$key),ForumThreadConflict::class);
        $app->forumThreads()->setLocked(1,10,1,1,2,1,false);
        test_assert_throws(fn()=>$replies->add(1,10,1,1,1,1,'Stale',$key),ForumThreadConflict::class);
        $app->forumCategories()->setArchived(1,10,1,1,1,true);
        test_assert_throws(fn()=>$replies->add(1,10,1,1,3,2,'Archived',$key),ForumThreadConflict::class);
        $app->forumCategories()->setArchived(1,10,1,1,2,false);
        $pdo->exec('UPDATE websites SET builder_enrolled=0 WHERE id=20');
        test_assert_throws(fn()=>$replies->add(1,10,1,1,3,3,'Unenrolled',$key),ForumThreadConflict::class);
        $pdo->exec('UPDATE websites SET builder_enrolled=1 WHERE id=20');
        $pdo->exec("CREATE TRIGGER reject_reply BEFORE INSERT ON forum_thread_replies BEGIN SELECT RAISE(ABORT,'fixture storage failure'); END");
        test_assert_throws(fn()=>$replies->add(1,10,1,1,3,3,'Storage failure',$key),PDOException::class);
        test_assert_true(!$pdo->inTransaction());
        test_assert_same(0,(int)$pdo->query('SELECT COUNT(*) FROM forum_thread_replies')->fetchColumn());
        $pdo->exec('DROP TRIGGER reject_reply');
        $replies->add(1,10,1,1,3,3,'Recovered',$key);
        test_assert_same('Recovered',$replies->listing(1,10,1)['replies'][0]['body_text']);
    },
    'Private replies page through saved messages and retain reads while locked' => static function (): void {
        $app=forum_fixture(forum_fixture_auth());$pdo=$app->db()->pdo();forum_reply_fixture_schema($pdo);
        $app->forumCategories()->save(1,10,1,null,null,'General','');
        $app->forumThreads()->create(1,10,1,1,1,'Welcome','Opening',str_repeat('a',32));
        $replies=new ForumReplyService($app);
        for($i=1;$i<=27;$i++){$replies->add(1,10,1,1,1,1,'Reply '.$i,str_pad(dechex($i),32,'0',STR_PAD_LEFT));}
        $page=$replies->listing(1,10,1);test_assert_same(25,count($page['replies']));test_assert_same(3,$page['nextBefore']);
        test_assert_same([2,1],array_map('intval',array_column($replies->listing(1,10,1,3)['replies'],'id')));
        $app->forumThreads()->setLocked(1,10,1,1,1,1,true);
        test_assert_same(25,count($replies->listing(1,10,1)['replies']));
        test_assert_throws(fn()=>$replies->listing(1,10,1,0),DomainException::class);
        $pdo->exec('DELETE FROM forum_threads WHERE id=1');
        test_assert_same(0,(int)$pdo->query('SELECT COUNT(*) FROM forum_thread_replies')->fetchColumn());
    },
    'Forum saved theme accent stays selected-site scoped and projects no other settings' => static function (): void {
        $app = forum_fixture(forum_fixture_auth());
        $pdo = $app->db()->pdo();
        $pdo->prepare('UPDATE websites SET theme_json=:theme WHERE id=20')->execute(['theme'=>'{"accent":"#f0a","smtp_password":"PRIVATE-THEME-DETAIL"}']);
        $pdo->prepare('UPDATE websites SET theme_json=:theme WHERE id=21')->execute(['theme'=>'{"accent":"#000000"}']);
        $app->forumCategories()->save(1,10,1,null,null,'First site','');
        $app->forumCategories()->save(1,11,1,null,null,'Second site','');
        $app->forumThreads()->create(1,10,1,1,1,'Discussion','Message',str_repeat('a',32));
        $first = $app->forumCategories()->workspace(1,10);
        test_assert_same('#f0a',$first['forumAccent'] ?? null);
        test_assert_same('#f0a',$app->forumThreads()->workspace(1,10)['forumAccent'] ?? null);
        test_assert_same('#000000',$app->forumCategories()->workspace(1,11)['forumAccent'] ?? null);
        test_assert_true(!str_contains(json_encode($first,JSON_THROW_ON_ERROR),'PRIVATE-THEME-DETAIL'));
        test_assert_throws(fn () => $app->forumCategories()->workspace(2,10),DomainException::class);
        test_assert_throws(fn () => $app->forumThreads()->workspace(2,10),DomainException::class);
    },
    'Forum malformed or hostile saved theme falls back without preventing private reads' => static function (): void {
        $app = forum_fixture(forum_fixture_auth());
        $pdo = $app->db()->pdo();
        foreach ([null,'{','null','[]','{"accent":17}','{"accent":"#fff; background:url(https://invalid.test)"}',
            '{"accent":"</style><script>alert(1)</script>"}'] as $theme) {
            $update=$pdo->prepare('UPDATE websites SET theme_json=:theme WHERE id=20');
            $update->execute(['theme'=>$theme]);
            test_assert_same('#0d6efd',$app->forumCategories()->workspace(1,10)['forumAccent'] ?? null);
            test_assert_same('#0d6efd',$app->forumThreads()->workspace(1,10)['forumAccent'] ?? null);
        }
    },
    'Forum creates, edits, archives and restores a category without crossing a website boundary' => static function (): void {
        $app = forum_fixture(forum_fixture_auth());
        $categories = $app->forumCategories();
        test_assert_same([], $categories->workspace(1, 10)['categories']);
        $categories->save(1, 10, 1, null, null, '  Introductions  ', "Welcome!\r\nSay hello.");
        $categories->save(1, 11, 1, null, null, 'Introductions', 'A different website');
        test_assert_throws(fn () => $categories->save(1, 10, 1, null, null, 'INTRODUCTIONS', ''), InvalidArgumentException::class, 'already uses that name');
        test_assert_throws(fn () => $categories->workspace(1, 11, 1), DomainException::class);
        test_assert_throws(fn () => $categories->workspace(2, 10, 1), DomainException::class);
        test_assert_throws(fn () => $categories->save(2, 10, 2, null, null, 'Wrong owner', ''), DomainException::class);
        test_assert_throws(fn () => $categories->save(1, 11, 1, 1, 1, 'Wrong website', ''), ForumCategoryConflict::class);
        test_assert_throws(fn () => $categories->setArchived(2, 10, 2, 1, 1, true), ForumCategoryConflict::class);
        test_assert_same("Welcome!\nSay hello.", $categories->workspace(1, 10, 1)['category']['description']);

        $categories->save(1, 10, 1, 1, 1, 'Community introductions', 'Say hello.');
        test_assert_throws(fn () => $categories->save(1, 10, 1, 1, 1, 'Stale update', ''), ForumCategoryConflict::class);
        $categories->setArchived(1, 10, 1, 1, 2, true);
        test_assert_same(true, $categories->workspace(1, 10, 1)['category']['archived']);
        test_assert_throws(fn () => $categories->setArchived(1, 10, 1, 1, 2, false), ForumCategoryConflict::class);
        $categories->setArchived(1, 10, 1, 1, 3, false);
        test_assert_same(['id' => 1, 'name' => 'Community introductions', 'description' => 'Say hello.', 'archived' => false, 'revision' => 4], $categories->workspace(1, 10, 1)['category']);

        test_assert_throws(fn () => $categories->workspace(1, 13), DomainException::class);
        test_assert_throws(fn () => $categories->save(1, 14, 1, null, null, 'No enrollment', ''), DomainException::class);
        $app->db()->pdo()->exec('UPDATE websites SET builder_enrolled=0 WHERE id=20');
        test_assert_throws(fn () => $categories->setArchived(1, 10, 1, 1, 4, true), ForumCategoryConflict::class);
        test_assert_same('A different website', $categories->workspace(1, 11, 2)['category']['description']);
    },

    'Forum validates names and descriptions and pages through every category on the selected site' => static function (): void {
        $app = forum_fixture(forum_fixture_auth());
        $categories = $app->forumCategories();
        foreach ([['  ', ''], ["\u{3000}", ''], [[], ''], ["Break\nname", ''], [str_repeat('ð', 81), ''], ['Valid', str_repeat('x', 401)]] as [$name, $description]) {
            test_assert_throws(fn () => $categories->save(1, 10, 1, null, null, $name, $description), InvalidArgumentException::class);
        }

        for ($i = 1; $i <= 27; $i++) {
            $categories->save(1, 10, 1, null, null, 'Topic ' . $i, '');
        }
        $first = $categories->workspace(1, 10);
        test_assert_same(range(27, 3), array_column($first['categories'], 'id'));
        test_assert_same(3, $first['nextBefore']);
        $older = $categories->workspace(1, 10, null, $first['nextBefore']);
        test_assert_same([2, 1], array_column($older['categories'], 'id'));
        test_assert_same(null, $older['nextBefore']);
    },

    'Forum routes require the current customer and CSRF and render private text and stale edits safely' => static function (): void {
        $auth = forum_fixture_auth();
        $app = forum_fixture($auth);
        $previousSession = $_SESSION ?? null;
        $_SESSION = ['_csrf_token' => 'forum-test-token'];
        try {
            $send = forum_fixture_dispatch($app);

            $start = '/services/10/forum';
            $new = $start . '/categories/new';
            test_assert_true(str_contains($send('GET', $start)[2], 'No categories yet'));
            test_assert_true(str_contains($send('GET', $new)[2], 'for="forum-category-name"'));
            $text = ['action' => 'save', 'name' => '"<Topic>', 'description' => '</textarea><b>Text</b>'];
            test_assert_same(403, $send('POST', $new, $text)[0]);
            test_assert_same([], $app->forumCategories()->workspace(1, 10)['categories']);
            $text['_csrf'] = 'forum-test-token';
            [$status, $headers] = $send('POST', $new, $text);
            test_assert_same(303, $status);
            test_assert_same($start, $headers['Location']);

            $index = $send('GET', $start)[2];
            test_assert_true(str_contains($index, 'aria-current="page">Forum'));
            test_assert_true(str_contains($index, '&quot;&lt;Topic&gt;'));
            test_assert_true(str_contains($index, '&lt;/textarea&gt;&lt;b&gt;Text&lt;/b&gt;'));
            test_assert_true(!str_contains($index, '<b>Text</b>'));
            $edit = $start . '/categories/1';
            test_assert_true(str_contains($send('GET', $edit)[2], 'Archive category'));
            test_assert_same(303, $send('POST', $edit, ['action' => 'archive', 'revision' => '1', '_csrf' => 'forum-test-token'])[0]);
            test_assert_true(str_contains($send('GET', $edit)[2], 'Restore category'));

            [$status, , $body] = $send('POST', $edit, array_replace($text, ['name' => 'Unsaved change', 'revision' => '1']));
            test_assert_same(409, $status);
            test_assert_true(str_contains($body, 'value="Unsaved change"'));
            test_assert_true(str_contains($body, 'type="submit" disabled'));
            test_assert_same('"<Topic>', $app->forumCategories()->workspace(1, 10, 1)['category']['name']);

            $auth->identity['customer_id'] = 2;
            test_assert_same(404, $send('GET', $edit)[0]);
            test_assert_same(404, $send('POST', $edit, $text + ['revision' => '2'])[0]);
            $auth->identity['customer_id'] = 1;
            $auth->identity['roles'] = [];
            test_assert_same(404, $send('GET', $start)[0]);
            $auth->identity['roles'] = ['admin'];
            test_assert_same('/admin', $send('GET', $start)[1]['Location']);
            $auth->identity = null;
            test_assert_same('/login', $send('GET', $start)[1]['Location']);
        } finally {
            if ($previousSession === null) {
                unset($_SESSION);
            } else {
                $_SESSION = $previousSession;
            }
        }
    },

    'Forum thread writes pin the thread and both categories to the selected customer website' => static function (): void {
        $app = forum_fixture(forum_fixture_auth());
        $categories = $app->forumCategories();
        $threads = $app->forumThreads();
        $categories->save(1, 10, 1, null, null, 'General', '');
        $categories->save(1, 10, 1, null, null, 'Help', '');
        $categories->save(1, 11, 1, null, null, 'Other website', '');
        $categories->save(2, 12, 2, null, null, 'Other customer', '');
        $key = str_repeat('a', 32);
        $thread = $threads->create(1, 10, 1, 1, 1, 'Welcome', "First line\r\nSecond line", $key);
        test_assert_same("First line\nSecond line", $threads->workspace(1, 10, null, $thread)['thread']['body']);
        test_assert_throws(fn () => $threads->create(1, 10, 1, 1, 1, 'Retry', 'Duplicate', $key), ForumThreadConflict::class, 'already been used');
        test_assert_throws(fn () => $threads->create(1, 10, 1, 3, 1, 'Wrong category', 'Text', str_repeat('b', 32)), ForumThreadConflict::class);
        test_assert_throws(fn () => $threads->workspace(1, 11, null, $thread), DomainException::class);
        test_assert_throws(fn () => $threads->workspace(2, 10, null, $thread), DomainException::class);
        test_assert_throws(fn () => $threads->move(1, 10, 1, $thread, 1, 1, 3, 1), ForumThreadConflict::class);
        test_assert_throws(fn () => $threads->move(1, 10, 1, $thread, 1, 1, 4, 1), ForumThreadConflict::class);
        test_assert_throws(fn () => $threads->setLocked(2, 10, 2, $thread, 1, 1, true), ForumThreadConflict::class);

        $threads->save(1, 10, 1, $thread, 1, 1, 'Welcome, everyone', 'An edited introduction');
        test_assert_throws(fn () => $threads->save(1, 10, 1, $thread, 1, 1, 'Stale title', 'Do not write'), ForumThreadConflict::class);
        $threads->setLocked(1, 10, 1, $thread, 2, 1, true);
        $categories->setArchived(1, 10, 1, 1, 1, true);
        test_assert_throws(fn () => $threads->create(1, 10, 1, 1, 2, 'Archived', 'Do not write', str_repeat('c', 32)), ForumThreadConflict::class);
        test_assert_throws(fn () => $threads->setLocked(1, 10, 1, $thread, 3, 2, false), ForumThreadConflict::class);
        test_assert_throws(fn () => $threads->move(1, 10, 1, $thread, 3, 1, 2, 1), ForumThreadConflict::class);
        $categories->save(1, 10, 1, 2, 1, 'Questions', '');
        test_assert_throws(fn () => $threads->move(1, 10, 1, $thread, 3, 2, 2, 1), ForumThreadConflict::class);
        $threads->move(1, 10, 1, $thread, 3, 2, 2, 2);
        $moved = $threads->workspace(1, 10, 2, $thread)['thread'];
        test_assert_same(true, $moved['locked']);
        test_assert_same('Questions', $moved['category']['name']);
        test_assert_same('An edited introduction', $moved['body']);
        $threads->setLocked(1, 10, 1, $thread, 4, 2, false);
        test_assert_same(false, $threads->workspace(1, 10, null, $thread)['thread']['locked']);
        $app->db()->pdo()->exec('UPDATE websites SET builder_enrolled = 0 WHERE id = 20');
        test_assert_throws(fn () => $threads->save(1, 10, 1, $thread, 5, 2, 'No access', 'Do not write'), ForumThreadConflict::class);
    },

    'Forum thread pagination filters a category without counting empty categories as threads' => static function (): void {
        $app = forum_fixture(forum_fixture_auth());
        $categories = $app->forumCategories();
        $threads = $app->forumThreads();
        $categories->save(1, 10, 1, null, null, 'General', '');
        for ($i = 2; $i <= 28; $i++) {
            $categories->save(1, 10, 1, null, null, 'Category ' . $i, '');
        }
        test_assert_same([], $threads->workspace(1, 10)['threads']);
        test_assert_same(null, $threads->workspace(1, 10)['nextBefore']);
        for ($i = 1; $i <= 27; $i++) {
            $threads->create(1, 10, 1, 1, 1, 'Topic ' . $i, 'Example body', sprintf('%032x', $i));
        }
        $first = $threads->workspace(1, 10, 1);
        test_assert_same(range(27, 3), array_column($first['threads'], 'id'));
        test_assert_same(3, $first['nextBefore']);
        test_assert_same([2, 1], array_column($threads->workspace(1, 10, 1, null, 3)['threads'], 'id'));
        test_assert_same([], $threads->workspace(1, 10, 2)['threads']);
    },

    'Forum title search combines literal matches, category, cursor and site scope' => static function (): void {
        $app = forum_fixture(forum_fixture_auth());
        $categories = $app->forumCategories();
        $threads = $app->forumThreads();
        $categories->save(1, 10, 1, null, null, 'General', '');
        $categories->save(1, 10, 1, null, null, 'Help', '');
        $categories->save(1, 11, 1, null, null, 'Other workspace', '');
        for ($i = 1; $i <= 27; ++$i) {
            $threads->create(1, 10, 1, 1, 1, 'Offer 50%_' . $i, 'Body not in scope', sprintf('%032x', $i));
        }
        $threads->create(1, 10, 1, 1, 1, 'Offer 50XP', '50%_ in body only', sprintf('%032x', 28));
        $threads->create(1, 10, 1, 2, 1, 'Offer 50%_ other category', 'Note', sprintf('%032x', 29));
        $threads->create(1, 11, 1, 3, 1, 'Offer 50%_ other site', 'Note', sprintf('%032x', 30));
        $first = $threads->workspace(1, 10, 1, null, null, 'offer 50%_');
        test_assert_same(range(27, 3), array_column($first['threads'], 'id'));
        test_assert_same(3, $first['nextBefore']);
        test_assert_same([2, 1], array_column($threads->workspace(1, 10, 1, null, 3, 'offer 50%_')['threads'], 'id'));
        test_assert_same([], $threads->workspace(1, 10, null, null, null, 'other site')['threads']);
        $send = forum_fixture_dispatch($app);
        [$status, , $html] = $send('GET', '/services/10/forum/threads', [], ['category' => '1', 'q' => '50%_']);
        test_assert_same(200, $status);
        test_assert_true(str_contains($html, 'category=1&amp;q=50%25_&amp;before=3'));
        test_assert_true(!str_contains($html, 'Offer 50XP'));
        [$foreignStatus, , $foreignBody] = $send('GET', '/services/12/forum/threads', [], ['q' => '50%_']);
        test_assert_same(404, $foreignStatus);
        test_assert_true(!str_contains($foreignBody, 'Offer 50%_'));
        [$invalid, , $error] = $send('GET', '/services/10/forum/threads', [], ['q' => str_repeat('x', 121)]);
        test_assert_same(422, $invalid);
        test_assert_true(str_contains($error, 'forum-search-error'));
    },

    'Forum thread routes keep the workflow private and render opening messages as plain text' => static function (): void {
        $auth = forum_fixture_auth();
        $app = forum_fixture($auth);
        $categories = $app->forumCategories();
        $categories->save(1, 10, 1, null, null, 'General', '');
        $categories->save(1, 10, 1, null, null, 'Help', '');
        $previousSession = $_SESSION ?? null;
        $_SESSION = ['_csrf_token' => 'thread-test-token'];
        try {
            $send = forum_fixture_dispatch($app);
            $root = '/services/10/forum';
            $list = $root . '/threads';
            $new = $root . '/categories/1/threads/new';
            $key = str_repeat('e', 32);
            test_assert_true(str_contains($send('GET', $root)[2], 'All threads'));
            test_assert_true(str_contains($send('GET', $list, [], ['category' => '1'])[2], 'Start a thread'));
            test_assert_true(str_contains($send('GET', $new)[2], 'name="create_key"'));
            $form = ['action' => 'save', 'title' => 'A discussion', 'body' => 'Opening <paragraph> & reply', 'category_revision' => '1', 'create_key' => $key];
            test_assert_same(403, $send('POST', $new, $form)[0]);
            test_assert_same([], $app->forumThreads()->workspace(1, 10)['threads']);
            $form['_csrf'] = 'thread-test-token';
            [$status, $headers] = $send('POST', $new, $form);
            test_assert_same(303, $status);
            $show = $headers['Location'];
            test_assert_same($list . '/1', $show);
            $body = $send('GET', $show)[2];
            test_assert_true(str_contains($body, 'Opening &lt;paragraph&gt; &amp; reply'));
            test_assert_true(!str_contains($body, '<paragraph>'));
            test_assert_same(409, $send('POST', $new, $form)[0]);

            $lock = ['action' => 'lock', '_csrf' => 'thread-test-token', 'thread_revision' => '1', 'category_revision' => '1'];
            test_assert_same(303, $send('POST', $show, $lock)[0]);
            test_assert_true(str_contains($send('GET', $show)[2], 'Unlock thread'));
            [$status, , $body] = $send('POST', $show, array_replace($form, ['thread_revision' => '1', 'body' => 'Keep my edits']));
            test_assert_same(409, $status);
            test_assert_true(str_contains($body, 'Keep my edits'));
            test_assert_true(str_contains($body, 'type="submit" disabled'));
            test_assert_true(str_contains($send('GET', $show . '/move')[2], 'Move here: Help'));
            $move = ['action' => 'move', '_csrf' => 'thread-test-token', 'thread_revision' => '2', 'category_revision' => '1',
                'target_category' => '2', 'target_revision' => '1'];
            test_assert_same(303, $send('POST', $show . '/move', $move)[0]);
            test_assert_true(str_contains($send('GET', $show)[2], 'category=2">Help'));

            $auth->identity['customer_id'] = 2;
            test_assert_same(404, $send('GET', $show)[0]);
            test_assert_same(404, $send('POST', $show, $form + ['thread_revision' => '3'])[0]);
            $auth->identity = null;
            test_assert_same('/login', $send('GET', $show)[1]['Location']);
        } finally {
            if ($previousSession === null) {
                unset($_SESSION);
            } else {
                $_SESSION = $previousSession;
            }
        }
    },

    'Forum routes recheck the authenticated owner before category and thread writes' => static function (): void {
        $app = forum_fixture(forum_fixture_auth());
        $pdo = $app->db()->pdo();
        $pdo->exec('INSERT INTO users VALUES (6, 1, 1); INSERT INTO user_roles VALUES (6, 1)');
        $categories = $app->forumCategories();
        $categories->save(1, 10, 1, null, null, 'General', '');
        $categories->save(1, 10, 1, null, null, 'Questions', '');
        $categories->save(1, 10, 1, null, null, 'Archived', '');
        $categories->setArchived(1, 10, 1, 3, 1, true);
        $app->forumThreads()->create(1, 10, 1, 1, 1, 'Welcome', 'Opening message', str_repeat('a', 32));
        $savedCategories = $pdo->query('SELECT * FROM forum_categories ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
        $savedThreads = $pdo->query('SELECT * FROM forum_threads ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
        $root = '/services/10/forum';
        $categoryForm = ['action' => 'save', 'name' => 'Category change', 'description' => '', 'revision' => '1'];
        $threadForm = ['action' => 'save', 'title' => 'Thread change', 'body' => 'Do not save',
            'thread_revision' => '1', 'category_revision' => '1', 'create_key' => str_repeat('b', 32)];
        $writes = [
            [$root . '/categories/new', $categoryForm],
            [$root . '/categories/1', $categoryForm],
            [$root . '/categories/1', ['action' => 'archive', 'revision' => '1']],
            [$root . '/categories/3', ['action' => 'restore', 'revision' => '2']],
            [$root . '/categories/1/threads/new', $threadForm],
            [$root . '/threads/1', $threadForm],
            [$root . '/threads/1', ['action' => 'lock'] + $threadForm],
            [$root . '/threads/1', ['action' => 'unlock'] + $threadForm],
            [$root . '/threads/1/move', ['action' => 'move', 'target_category' => '2', 'target_revision' => '1'] + $threadForm],
        ];
        $oldSession = $_SESSION ?? [];
        $_SESSION = ['_csrf_token' => 'forum-permissions-fixture'];
        $send = forum_fixture_dispatch($app);
        try {
            foreach ([
                ['DELETE FROM user_roles WHERE user_id = 1 AND role_id = 1', 'INSERT INTO user_roles VALUES (1, 1)'],
                ['INSERT INTO user_roles VALUES (1, 2)', 'DELETE FROM user_roles WHERE user_id = 1 AND role_id = 2'],
                ['UPDATE users SET is_active = 0 WHERE id = 1', 'UPDATE users SET is_active = 1 WHERE id = 1'],
                ['UPDATE users SET customer_id = 2 WHERE id = 1', 'UPDATE users SET customer_id = 1 WHERE id = 1'],
            ] as [$revoke, $restore]) {
                $pdo->exec($revoke);
                foreach ($writes as [$path, $form]) {
                    [$status, , $body] = $send('POST', $path, $form + ['_csrf' => 'forum-permissions-fixture', 'actor_id' => '6']);
                    test_assert_same(403, $status, $path . ' ' . $form['action']);
                    test_assert_true(str_contains($body, 'Your website permissions may have changed.'));
                    test_assert_true(str_contains($body, 'href="/dashboard"'));
                }
                test_assert_same($savedCategories, $pdo->query('SELECT * FROM forum_categories ORDER BY id')->fetchAll(PDO::FETCH_ASSOC));
                test_assert_same($savedThreads, $pdo->query('SELECT * FROM forum_threads ORDER BY id')->fetchAll(PDO::FETCH_ASSOC));
                test_assert_true(!$pdo->inTransaction());
                $pdo->exec($restore);
            }

            test_assert_same(303, $send('POST', $root . '/categories/1', $categoryForm + ['_csrf' => 'forum-permissions-fixture'])[0]);
            test_assert_same(303, $send('POST', $root . '/threads/1/move', ['action' => 'move', 'target_category' => '2',
                'target_revision' => '1', 'category_revision' => '2', '_csrf' => 'forum-permissions-fixture'] + $threadForm)[0]);
            test_assert_same(2, $app->forumThreads()->workspace(1, 10, threadId: 1)['thread']['category']['id']);
        } finally {
            $_SESSION = $oldSession;
        }
    },

    'Owner reports bind the active operator and expected thread and keep every decision' => static function (): void {
        $app = forum_fixture(forum_fixture_auth());
        $app->forumCategories()->save(1, 10, 1, null, null, 'General', '');
        $app->forumCategories()->save(1, 11, 1, null, null, 'Same owner other site', '');
        $threads = $app->forumThreads();
        $id = $threads->create(1, 10, 1, 1, 1, 'Discussion', 'Opening message', str_repeat('a', 32));
        $reports = $app->forumReports();
        foreach ([2, 3, 4, 5] as $wrongActor) {
            test_assert_throws(fn () => $reports->flag(1, 10, $wrongActor, $id, 1, 1, 'Denied', str_repeat('b', 32)), ForumReportConflict::class);
        }
        test_assert_throws(fn () => $reports->flag(1, 11, 1, $id, 1, 1, 'Other site', str_repeat('b', 32)), ForumReportConflict::class);
        test_assert_throws(fn () => $reports->flag(1, 10, 1, $id, 2, 1, 'Changed thread', str_repeat('b', 32)), ForumReportConflict::class);
        test_assert_same([], $reports->queue(1, 10, false, null)['reports']);

        $report = $reports->flag(1, 10, 1, $id, 1, 1, 'Review opening message', str_repeat('b', 32));
        test_assert_throws(fn () => $reports->flag(1, 10, 1, $id, 1, 1, 'Repeated form', str_repeat('b', 32)), ForumReportConflict::class);
        test_assert_throws(fn () => $reports->report(2, 10, $report), DomainException::class);
        test_assert_throws(fn () => $reports->report(1, 11, $report), DomainException::class);
        test_assert_same([$report], array_map('intval', array_column($reports->queue(1, 10, false, null)['reports'], 'id')));
        test_assert_same([], $reports->queue(1, 11, false, null)['reports']);

        $threads->setLocked(1, 10, 1, $id, 1, 1, true);
        test_assert_throws(fn () => $reports->decide(1, 10, 1, $report, 0, 1, 1, true, 'Thread changed'), ForumReportConflict::class);
        test_assert_throws(fn () => $reports->decide(1, 10, 1, $report, 0, 2, 1, false, 'Already open'), ForumReportConflict::class);
        $reports->decide(1, 10, 1, $report, 0, 2, 1, true, 'Reviewed after locking');
        test_assert_same(1, (int) $reports->report(1, 10, $report)['report']['is_resolved']);
        test_assert_same([], $reports->queue(1, 10, false, null)['reports']);
        test_assert_same([$report], array_map('intval', array_column($reports->queue(1, 10, true, null)['reports'], 'id')));
        test_assert_throws(fn () => $reports->decide(1, 10, 1, $report, 0, 2, 1, false, 'Stale reopen'), ForumReportConflict::class);
        $reports->decide(1, 10, 1, $report, 1, 2, 1, false, 'Review again');
        $detail = $reports->report(1, 10, $report);
        test_assert_same(0, (int) $detail['report']['is_resolved']);
        test_assert_same(['Review again', 'Reviewed after locking'], array_column($detail['decisions'], 'reason'));
        test_assert_same(true, $threads->workspace(1, 10, null, $id)['thread']['locked']);
        test_assert_same([1, 1], array_map('intval', $app->db()->pdo()->query('SELECT actor_user_id FROM forum_report_decisions ORDER BY revision')->fetchAll(PDO::FETCH_COLUMN)));
        $app->db()->pdo()->exec('UPDATE users SET customer_id = 2 WHERE id = 1');
        test_assert_throws(fn () => $reports->decide(1, 10, 1, $report, 2, 2, 1, true, 'Moved account'), ForumReportConflict::class);
    },

    'Owner report routes need CSRF, preserve stale notes and escape report and decision text' => static function (): void {
        $auth = forum_fixture_auth();
        $app = forum_fixture($auth);
        $app->forumCategories()->save(1, 10, 1, null, null, 'General', '');
        $thread = $app->forumThreads()->create(1, 10, 1, 1, 1, 'Public rules discussion', 'Private thread text', str_repeat('a', 32));
        $previousSession = $_SESSION ?? null;
        $_SESSION = ['_csrf_token' => 'report-test-token'];
        try {
            $send = forum_fixture_dispatch($app);
            $forum = '/services/10/forum';
            $queue = $forum . '/reports';
            $new = $forum . '/threads/' . $thread . '/report';
            test_assert_true(str_contains($send('GET', $forum)[2], 'Owner reports'));
            test_assert_true(str_contains($send('GET', $queue)[2], 'No open reports'));
            test_assert_true(str_contains($send('GET', $new)[2], 'What should be reviewed?'));
            $form = ['thread_revision' => '1', 'category_revision' => '1', 'create_key' => str_repeat('b', 32),
                'reason' => 'Review <note> & follow up'];
            test_assert_same(403, $send('POST', $new, $form)[0]);
            $form['_csrf'] = 'report-test-token';
            [$status, $headers] = $send('POST', $new, $form);
            test_assert_same(303, $status);
            $detail = $headers['Location'];
            test_assert_same($queue . '/1', $detail);
            test_assert_true(str_contains($send('GET', $queue)[2], 'Review &lt;note&gt; &amp; follow up'));
            test_assert_same(409, $send('POST', $new, $form)[0]);

            $resolve = ['action' => 'resolve', '_csrf' => 'report-test-token', 'revision' => '0', 'thread_revision' => '1',
                'category_revision' => '1', 'reason' => 'Recorded <decision>'];
            test_assert_same(303, $send('POST', $detail, $resolve)[0]);
            test_assert_true(str_contains($send('GET', $queue, [], ['state' => 'resolved'])[2], 'Review &lt;note&gt;'));
            $body = $send('GET', $detail)[2];
            test_assert_true(str_contains($body, 'Reopen report'));
            test_assert_true(str_contains($body, 'Recorded &lt;decision&gt;') && !str_contains($body, '<decision>'));
            [$status, , $body] = $send('POST', $detail, array_replace($resolve, ['reason' => 'Keep my <resolve note>']));
            test_assert_same(409, $status);
            test_assert_true(str_contains($body, 'Current saved status <span class="badge text-bg-secondary">Resolved</span>'));
            test_assert_true(str_contains($body, 'Attempted action <strong>Resolve report</strong>'));
            test_assert_true(str_contains($body, 'readonly>Keep my &lt;resolve note&gt;</textarea>'));
            test_assert_true(!str_contains($body, 'Reopen this report') && !str_contains($body, 'action="' . $detail . '"'));
            test_assert_true(str_contains($body, 'Open a fresh copy in a new tab'));
            test_assert_same(409, $send('POST', $detail, array_replace($resolve, ['reason' => '']))[0]);

            $reopen = array_replace($resolve, ['action' => 'reopen', 'revision' => '1', 'reason' => 'Accepted reopen']);
            test_assert_same(303, $send('POST', $detail, $reopen)[0]);
            $body = $send('GET', $detail)[2];
            test_assert_true(str_contains($body, 'Resolve this report') && str_contains($body, '>Resolve report</button>'));
            [$status, , $body] = $send('POST', $detail, array_replace($reopen, ['reason' => 'Keep my reopen note']));
            test_assert_same(409, $status);
            test_assert_true(str_contains($body, 'Current saved status <span class="badge text-bg-primary">Open</span>'));
            test_assert_true(str_contains($body, 'Attempted action <strong>Reopen report</strong>'));
            test_assert_true(str_contains($body, 'readonly>Keep my reopen note</textarea>'));
            test_assert_true(!str_contains($body, 'Resolve this report') && !str_contains($body, 'action="' . $detail . '"'));
            test_assert_same(['Accepted reopen', 'Recorded <decision>'],
                array_column($app->forumReports()->report(1, 10, 1)['decisions'], 'reason'));

            $auth->identity['customer_id'] = 2;
            test_assert_same(404, $send('GET', $detail)[0]);
            test_assert_same(404, $send('POST', $detail, $resolve)[0]);
            $auth->identity['customer_id'] = 1;
            $auth->identity['roles'] = ['member'];
            test_assert_same(404, $send('GET', $queue)[0]);
            test_assert_same(404, $send('POST', $new, $form)[0]);
            $auth->identity = null;
            test_assert_same('/login', $send('GET', $detail)[1]['Location']);
        } finally {
            if ($previousSession === null) {
                unset($_SESSION);
            } else {
                $_SESSION = $previousSession;
            }
        }
    },
];
