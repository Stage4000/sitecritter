<?php

declare(strict_types=1);

use App\Application;
use App\Services\ForumCategoryConflict;
use App\Services\ForumWritePermissionChanged;
use App\Services\ForumThreadVersions;
use App\Services\ForumThreadConflict;

require dirname(__DIR__) . '/bootstrap.php';
$dsn = getenv('MIGRATION_TEST_DSN');
if (getenv('MIGRATION_TEST_ALLOW_CREATE') !== '1' || !is_string($dsn) || $dsn === '' || preg_match('/(?:^|;)dbname\s*=/i', $dsn)) {
    fwrite(STDERR, "Explicit disposable MariaDB server fixture configuration is required.\n"); exit(1);
}
$user = (string) getenv('MIGRATION_TEST_USER'); $password = (string) getenv('MIGRATION_TEST_PASSWORD');
if (($argv[1]??'')==='opening-restore-worker') {
    $database=$argv[2]??'';
    if(!preg_match('/\Asitecritter_forum_category_test_[a-f0-9]{16}\z/D',$database)) {exit(2);}
    $app=new Application(['db'=>['dsn'=>$dsn.';dbname='.$database,'user'=>$user,'pass'=>$password,
        'options'=>[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]]]);
    echo "READY\n";fflush(STDOUT);if(trim((string)fgets(STDIN))!=='GO') {exit(2);}
    try {
        (new ForumThreadVersions($app))->restore(1,10,1,(int)$argv[3],1,(int)$argv[4],(int)$argv[5],$argv[6],true);
        echo "SAVED\n";
    } catch(ForumThreadConflict) {echo "CONFLICT\n";}
    exit(0);
}
$server = new PDO($dsn, $user, $password, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$database = 'sitecritter_forum_category_test_' . bin2hex(random_bytes(8));
$server->exec('CREATE DATABASE `' . $database . '`'); $passed = 0;
try {
    $app = new Application(['db' => ['dsn' => $dsn . ';dbname=' . $database, 'user' => $user, 'pass' => $password,
        'options' => [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]]]);
    $pdo = $app->db()->pdo();
    foreach (glob(dirname(__DIR__, 2) . '/migrations/*.sql') ?: [] as $migration) { $sql = file_get_contents($migration); test_assert_true(is_string($sql)); $pdo->exec($sql); }
    $pdo->exec("INSERT INTO customers(id,name,billing_email,created_at,updated_at) VALUES(1,'Synthetic customer','fixture@example.invalid',NOW(),NOW()),(2,'Other customer','other@example.invalid',NOW(),NOW());
        INSERT INTO users(id,customer_id,name,email,password_hash,created_at,updated_at) VALUES(1,1,'Synthetic owner','owner@example.invalid','unused',NOW(),NOW());
        INSERT INTO roles(id,name) VALUES(1,'customer'),(2,'admin');
        INSERT INTO user_roles(user_id,role_id,created_at) VALUES(1,1,NOW());
        INSERT INTO products(id,name,service_type,created_at,updated_at) VALUES(1,'Synthetic hosting','website_hosting',NOW(),NOW());
        INSERT INTO plans(id,product_id,name,price_monthly,builder_enabled,created_at,updated_at) VALUES(1,1,'Synthetic plan',0,1,NOW(),NOW());
        INSERT INTO services(id,customer_id,plan_id,name,service_type,status,billing_status,created_at,updated_at) VALUES(10,1,1,'Synthetic site','website_hosting','active','paid',NOW(),NOW()),(11,1,1,'Second site','website_hosting','active','paid',NOW(),NOW());
        INSERT INTO websites(id,service_id,name,site_path,publish_status,theme_json,builder_enrolled,created_at,updated_at) VALUES(20,10,'First','/synthetic-unused','draft','{}',1,NOW(),NOW()),(21,11,'Second','/synthetic-unused-second','draft','{}',1,NOW(),NOW())");
    $categories = $app->forumCategories(); $second = new Application($app->config()); $other = $second->forumCategories();
    $created = $categories->save(1, 10, 1, null, null, 'First', ''); $id = $created['id'];
    test_assert_same(['id' => $id, 'revision' => 1, 'name' => 'First', 'description' => ''], $created);
    $receipt = $categories->save(1, 10, 1, $id, 1, '  Updated  ', " First\r\nSecond ");
    test_assert_same(['id' => $id, 'revision' => 2, 'name' => 'Updated', 'description' => "First\nSecond"], $receipt);
    test_assert_same($receipt['revision'], $other->workspace(1, 10, $id)['category']['revision']);
    echo "[PASS] MariaDB category receipts describe committed canonical fields visible to a second connection\n"; ++$passed;

    $rows = static fn (): array => $pdo->query('SELECT * FROM forum_categories ORDER BY id')->fetchAll(); $before = $rows();
    test_assert_throws(fn () => $other->save(1, 10, 1, $id, 1, 'Lost update', ''), ForumCategoryConflict::class);
    test_assert_same($before, $rows());
    echo "[PASS] MariaDB strict stale revisions cannot repeat or overwrite the category\n"; ++$passed;

    $pdo->exec("CREATE TRIGGER deny_category_update BEFORE UPDATE ON forum_categories FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic category failure'");
    try { test_assert_throws(fn () => $other->save(1, 10, 1, $id, 2, 'Not saved', ''), PDOException::class); }
    finally { $pdo->exec('DROP TRIGGER deny_category_update'); }
    test_assert_same($before, $rows()); test_assert_true(!$second->db()->pdo()->inTransaction());
    echo "[PASS] MariaDB category storage failure emits no receipt and rolls back the transaction\n"; ++$passed;

    $second->db()->pdo()->exec('SET SESSION innodb_lock_wait_timeout=1');
    foreach (['SELECT id FROM users WHERE id=1 FOR UPDATE', 'SELECT user_id FROM user_roles WHERE user_id=1 FOR UPDATE', 'SELECT id FROM forum_categories WHERE id=' . $id . ' FOR UPDATE'] as $lock) {
        $pdo->beginTransaction();
        try { $pdo->query($lock)->fetchAll(); test_assert_throws(fn () => $other->save(1, 10, 1, $id, 2, 'Blocked write', ''), PDOException::class); }
        finally { $pdo->rollBack(); }
        test_assert_same($before, $rows());
    }
    echo "[PASS] MariaDB actor role and category contention refuse unconfirmed writes\n"; ++$passed;

    foreach (['UPDATE users SET is_active=0 WHERE id=1', 'UPDATE users SET customer_id=2 WHERE id=1', 'DELETE FROM user_roles WHERE user_id=1', 'INSERT INTO user_roles(user_id,role_id,created_at) VALUES(1,2,NOW())'] as $change) {
        $pdo->exec($change); test_assert_throws(fn () => $other->save(1, 10, 1, $id, 2, 'Denied write', ''), ForumWritePermissionChanged::class);
        $pdo->exec('UPDATE users SET is_active=1,customer_id=1 WHERE id=1;DELETE FROM user_roles WHERE user_id=1;INSERT INTO user_roles(user_id,role_id,created_at) VALUES(1,1,NOW())');
    }
    test_assert_same($before, $rows());
    echo "[PASS] MariaDB committed authority changes preserve category data\n"; ++$passed;

    test_assert_throws(fn () => $other->save(1, 11, 1, $id, 2, 'Wrong site', ''), ForumCategoryConflict::class);
    $pdo->exec('UPDATE websites SET builder_enrolled=0 WHERE id=20');
    test_assert_throws(fn () => $other->save(1, 10, 1, $id, 2, 'Revoked site', ''), ForumCategoryConflict::class);
    $pdo->exec('UPDATE websites SET builder_enrolled=1 WHERE id=20'); test_assert_same($before, $rows());
    echo "[PASS] MariaDB website and enrollment scope remain enforced by the category update\n"; ++$passed;

    $other->setArchived(1, 10, 1, $id, 2, true);
    $archivedReceipt = $categories->save(1, 10, 1, $id, 3, 'Archived details', 'Still archived');
    test_assert_same(4, $archivedReceipt['revision']); test_assert_same(true, $other->workspace(1, 10, $id)['category']['archived']);
    $other->setArchived(1, 10, 1, $id, 4, false); test_assert_same(false, $categories->workspace(1, 10, $id)['category']['archived']);
    echo "[PASS] MariaDB edit receipts advance the separate archive and restore revisions correctly\n"; ++$passed;

    foreach (['forum_threads', 'jobs'] as $table) { test_assert_same(0, (int) $pdo->query('SELECT COUNT(*) FROM ' . $table)->fetchColumn()); }
    test_assert_same('draft', $pdo->query('SELECT publish_status FROM websites WHERE id=20')->fetchColumn());
    echo "[PASS] MariaDB category saves do not create threads jobs or publication\n"; ++$passed;

    // Opening history is tested only after the existing category-only no-effects assertions.
    $threads=$app->forumThreads();$versionModel=new ForumThreadVersions($app);$categoryRevision=5;
    $thread=$threads->create(1,10,1,$id,$categoryRevision,'Original opening','Original private message',str_repeat('a',32));
    $app->forumReports()->flag(1,10,1,$thread,1,$categoryRevision,'Opening report',str_repeat('b',32));
    $threads->save(1,10,1,$thread,1,$categoryRevision,'Later opening','Later private message');
    $threads->setLocked(1,10,1,$thread,2,$categoryRevision,true);
    $destination=$categories->save(1,10,1,null,null,'Destination','');
    $threads->move(1,10,1,$thread,3,$categoryRevision,$destination['id'],1);
    $review=$versionModel->reviewRestore(1,10,1,$thread,1,4,1);
    $state=static function()use($pdo):array {
        $result=[];foreach(['forum_threads','forum_thread_versions','forum_thread_reports','forum_report_decisions','audit_logs'] as $table) {
            $order=$table==='forum_thread_versions'?'website_id,customer_id,service_id,thread_id,revision':'1,2';
            $result[$table]=$pdo->query('SELECT * FROM '.$table.' ORDER BY '.$order)->fetchAll(PDO::FETCH_ASSOC);
        }return $result;
    };
    $before=$state();$saved=$versionModel->restore(1,10,1,$thread,1,4,1,$review['restoreFingerprint'],true);
    test_assert_same(['threadId'=>$thread,'revision'=>5,'sourceRevision'=>1],$saved);
    $after=$state();test_assert_same($before['forum_thread_reports'],$after['forum_thread_reports']);
    test_assert_same($before['forum_report_decisions'],$after['forum_report_decisions']);
    test_assert_same($before['forum_thread_versions'],array_slice($after['forum_thread_versions'],0,4));
    $current=$versionModel->workspace(1,10,1,$thread)['currentVersion'];
    test_assert_same('Original opening',$current['title']);test_assert_same($destination['id'],$current['category_id']);test_assert_same(1,$current['is_locked']);
    test_assert_same(1,(int)$pdo->query('SELECT thread_revision FROM forum_thread_reports LIMIT 1')->fetchColumn());
    test_assert_true(!str_contains(json_encode($after['audit_logs']),'Original private message'));
    echo "[PASS] MariaDB immutable opening versions and content-only restore preserve lock category reports and private text boundaries\n";++$passed;

    test_assert_throws(fn()=>$versionModel->restore(1,10,1,$thread,1,4,1,$review['restoreFingerprint'],true),ForumThreadConflict::class);
    test_assert_same($after,$state());
    $review=$versionModel->reviewRestore(1,10,1,$thread,1,5,1);
    foreach(['forum_thread_versions','audit_logs'] as $table) {
        $pdo->exec("CREATE TRIGGER deny_opening_history BEFORE INSERT ON $table FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic version failure'");
        try {test_assert_throws(fn()=>$versionModel->restore(1,10,1,$thread,1,5,1,$review['restoreFingerprint'],true),PDOException::class);}
        finally {$pdo->exec('DROP TRIGGER deny_opening_history');}
        test_assert_same($after,$state());test_assert_true(!$pdo->inTransaction());
    }
    echo "[PASS] MariaDB stale restore and history or audit failure leave no new version content or receipt\n";++$passed;

    foreach(['SELECT id FROM users WHERE id=1 FOR UPDATE','SELECT user_id FROM user_roles WHERE user_id=1 FOR UPDATE',
        'SELECT id FROM services WHERE id=10 FOR UPDATE','SELECT id FROM websites WHERE id=20 FOR UPDATE',
        'SELECT id FROM forum_categories WHERE id='.$destination['id'].' FOR UPDATE','SELECT id FROM forum_threads WHERE id='.$thread.' FOR UPDATE',
        'SELECT revision FROM forum_thread_versions WHERE thread_id='.$thread.' AND revision=1 FOR UPDATE'] as $lock) {
        $pdo->beginTransaction();
        try {$pdo->query($lock)->fetchAll();test_assert_throws(fn()=>(new ForumThreadVersions($second))->restore(1,10,1,$thread,1,5,1,$review['restoreFingerprint'],true),PDOException::class);}
        finally {$pdo->rollBack();}test_assert_same($after,$state());
    }
    echo "[PASS] MariaDB current actor tenant website category thread and saved source contention all refuse an unconfirmed restore\n";++$passed;

    // Both independent PHP processes receive the same reviewed current/source binding.
    $children=[];$pipes=[];
    try {
        for($worker=0;$worker<2;$worker++) {
            $childPipes=[];$child=proc_open([PHP_BINARY,__FILE__,'opening-restore-worker',$database,(string)$thread,'5','1',$review['restoreFingerprint']],
                [['pipe','r'],['pipe','w'],['pipe','w']],$childPipes);
            if(!is_resource($child)) {throw new RuntimeException('Disposable native restore worker failed to start.');}
            $children[]=$child;$pipes[]=$childPipes;stream_set_timeout($childPipes[1],20);
            test_assert_same("READY\n",fgets($childPipes[1]));
        }
        $pdo->beginTransaction();$pdo->query('SELECT id FROM forum_threads WHERE id='.$thread.' FOR UPDATE')->fetchAll();
        foreach($pipes as $workerPipes) {fwrite($workerPipes[0],"GO\n");fflush($workerPipes[0]);}
        $pdo->commit();$results=[];
        foreach($pipes as $workerPipes) {$results[]=trim((string)fgets($workerPipes[1]));fclose($workerPipes[0]);fclose($workerPipes[1]);test_assert_same('',stream_get_contents($workerPipes[2]));fclose($workerPipes[2]);}
        foreach($children as $child) {test_assert_same(0,proc_close($child));}$children=[];
        sort($results);test_assert_same(['CONFLICT','SAVED'],$results);
    } finally {
        if($pdo->inTransaction()) {$pdo->rollBack();}
        foreach($children as $child) {if(is_resource($child)) {proc_terminate($child);proc_close($child);}}
        foreach($pipes as $workerPipes) {foreach($workerPipes as $pipe) {if(is_resource($pipe)) {fclose($pipe);}}}
    }
    test_assert_same(6,(int)$pdo->query('SELECT revision FROM forum_threads WHERE id='.$thread)->fetchColumn());
    test_assert_same(6,(int)$pdo->query('SELECT COUNT(*) FROM forum_thread_versions WHERE thread_id='.$thread)->fetchColumn());
    test_assert_same(2,(int)$pdo->query("SELECT COUNT(*) FROM forum_thread_versions WHERE thread_id=$thread AND mutation='restored'")->fetchColumn());
    echo "[PASS] Two real MariaDB PHP processes compete for one reviewed restore and append exactly one new version\n";++$passed;

    $pdo->exec('ALTER TABLE forum_thread_versions DROP FOREIGN KEY fk_forum_version_website, DROP FOREIGN KEY fk_forum_version_thread, DROP FOREIGN KEY fk_forum_version_actor');
    $pdo->exec('ALTER TABLE forum_thread_versions ENGINE=MyISAM');$before=$state();
    try {test_assert_throws(fn()=>$threads->save(1,10,1,$thread,6,1,'Not transactional','Refused'),RuntimeException::class);test_assert_same($before,$state());}
    finally {$pdo->exec('ALTER TABLE forum_thread_versions ENGINE=InnoDB');}
    test_assert_same('draft',$pdo->query('SELECT publish_status FROM websites WHERE id=20')->fetchColumn());
    test_assert_same(0,(int)$pdo->query('SELECT COUNT(*) FROM jobs')->fetchColumn());
    echo "[PASS] MariaDB nontransactional opening history fails closed without jobs or publishing\n";++$passed;

    // The existing disposable native fixture also proves literal report search
    // with native prepared statements, latest decisions and bounded paging.
    $reportIds=[];
    for($index=1;$index<=27;$index++) $reportIds[]=$app->forumReports()->flag(1,10,1,$thread,6,1,
        'Literal triage 100%_! issue',hash('md5','report-search-'.$index));
    $app->forumReports()->decide(1,10,1,$reportIds[0],0,6,1,true,'Resolved for search fixture');
    $app->forumReports()->decide(1,10,1,$reportIds[0],1,6,1,false,'Reopened for search fixture');
    $before=$state();
    $literal=\App\Services\ForumReportSearch::fromInput('100%_!');
    $found=$second->forumReports()->queue(1,10,false,null,$literal);
    $expected=array_reverse($reportIds);
    test_assert_same(array_slice($expected,0,25),array_map('intval',array_column($found['reports'],'id')));
    test_assert_same($expected[24],$found['nextBefore']);
    test_assert_same(array_slice($expected,25),array_map('intval',array_column($second->forumReports()->queue(1,10,false,$found['nextBefore'],$literal)['reports'],'id')));
    test_assert_same([],$second->forumReports()->queue(1,10,true,null,$literal)['reports']);
    test_assert_same([],$second->forumReports()->queue(1,11,false,null,$literal)['reports']);
    test_assert_same([],$second->forumReports()->queue(1,10,false,null,\App\Services\ForumReportSearch::fromInput('100xZ!'))['reports']);
    test_assert_same([],$second->forumReports()->queue(1,10,false,null,\App\Services\ForumReportSearch::fromInput('Reopened for search fixture'))['reports']);
    test_assert_true(count($second->forumReports()->queue(1,10,false,null,\App\Services\ForumReportSearch::fromInput('Original opening'))['reports'])>0);
    $oldest=$second->forumReports()->queue(1,10,false,null,$literal,null,true);
    test_assert_same(array_slice($reportIds,0,25),array_map('intval',array_column($oldest['reports'],'id')));
    test_assert_same($reportIds[24],$oldest['nextBefore']);
    test_assert_same(array_slice($reportIds,25),array_map('intval',array_column(
        $second->forumReports()->queue(1,10,false,$oldest['nextBefore'],$literal,null,true)['reports'],'id')));
    test_assert_same([], $second->forumReports()->queue(1,11,false,null,$literal,null,true)['reports']);
    test_assert_same($before,$state());
    echo "[PASS] MariaDB literal report search preserves latest decision state tenant scope paging and saved rows\n";++$passed;
    echo 'Passed: ' . $passed . "; Failed: 0\n";
} finally {
    if (isset($pdo) && $pdo->inTransaction()) { $pdo->rollBack(); }
    $server->exec('DROP DATABASE `' . $database . '`');
}
