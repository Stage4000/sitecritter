<?php

declare(strict_types=1);

use App\Services\ForumPublicationConflict;
use Tests\Support\ForumPublicationFixture;
use Tests\Support\ForumPublicationMariaDbPdo;

require dirname(__DIR__) . '/bootstrap.php';
require_once dirname(__DIR__) . '/Support/ForumPublicationFixture.php';

$dsn=getenv('MIGRATION_TEST_DSN');
if (getenv('MIGRATION_TEST_ALLOW_CREATE')!=='1' || !is_string($dsn) || $dsn==='' || preg_match('/(?:^|;)dbname\s*=/i',$dsn)) {
    fwrite(STDERR,"Explicit disposable MariaDB server fixture configuration is required.\n");exit(1);
}
$user=(string)getenv('MIGRATION_TEST_USER');$password=(string)getenv('MIGRATION_TEST_PASSWORD');
$options=[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC];
$server=new PDO($dsn,$user,$password,$options);$database='sitecritter_forum_publication_test_'.bin2hex(random_bytes(8));
$server->exec('CREATE DATABASE `'.$database.'`');$passed=0;
$pass=static function(string $label) use (&$passed):void {++$passed;echo '[PASS] MariaDB '.$label."\n";};
try {
    $pdo=new ForumPublicationMariaDbPdo($dsn.';dbname='.$database,$user,$password,$options);
    foreach (glob(dirname(__DIR__,2).'/migrations/*.sql') ?: [] as $migration) {
        $sql=file_get_contents($migration);test_assert_true(is_string($sql));$pdo->exec($sql);
    }
    $pdo->exec("INSERT INTO customers(id,name,billing_email,created_at,updated_at) VALUES(1,'Synthetic customer','fixture@example.invalid',NOW(),NOW()),(2,'Other customer','other@example.invalid',NOW(),NOW());
        INSERT INTO users(id,customer_id,name,email,password_hash,created_at,updated_at) VALUES(1,1,'Synthetic owner','owner@example.invalid','unused',NOW(),NOW()),(2,2,'Other owner','other@example.invalid','unused',NOW(),NOW());
        INSERT INTO roles(id,name) VALUES(1,'customer'),(2,'admin'),(3,'member');
        INSERT INTO user_roles(user_id,role_id,created_at) VALUES(1,1,NOW()),(2,1,NOW());
        INSERT INTO products(id,name,service_type,created_at,updated_at) VALUES(1,'Synthetic hosting','website_hosting',NOW(),NOW());
        INSERT INTO plans(id,product_id,name,price_monthly,builder_enabled,created_at,updated_at) VALUES(1,1,'Synthetic plan',0,1,NOW(),NOW());
        INSERT INTO services(id,customer_id,plan_id,name,service_type,status,billing_status,created_at,updated_at) VALUES(10,1,1,'Synthetic site','website_hosting','active','paid',NOW(),NOW()),(11,1,1,'Second site','website_hosting','active','paid',NOW(),NOW()),(12,2,1,'Other account site','website_hosting','active','paid',NOW(),NOW());
        INSERT INTO websites(id,service_id,name,site_path,publish_status,theme_json,builder_enrolled,created_at,updated_at) VALUES(20,10,'Community','/synthetic-unused','draft','{\"accent\":\"#123456\"}',1,NOW(),NOW()),(21,11,'Second','/synthetic-unused-second','draft','{}',1,NOW(),NOW()),(22,12,'Other account','/synthetic-unused-third','draft','{}',1,NOW(),NOW());
        INSERT INTO forum_categories(id,website_id,name,name_key,description,is_archived,revision) VALUES(30,20,'General','general','Category description',0,1),(31,21,'Other site','other','Other description',0,1),(32,22,'Other account','other-account','Other account description',0,1);
        INSERT INTO forum_threads(id,category_id,create_key,title,body_text,is_locked,revision) VALUES(100,30,'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa','Welcome','Approved opening',0,1),(101,30,'bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb','Unselected','Unselected private opening',0,1),(102,31,'cccccccccccccccccccccccccccccccc','Other site','Other site opening',0,1),(103,32,'dddddddddddddddddddddddddddddddd','Other account','Other account opening',0,1)");
    $f=new ForumPublicationFixture($pdo,false);$s=$f->service();
    $peerPdo=new PDO($dsn.';dbname='.$database,$user,$password,$options);$peer=new ForumPublicationFixture($peerPdo,false);$other=$peer->service();
    test_assert_same(null,$s->workspace(1,10,1)['publication']);test_assert_same([],$f->rows('forum_publications'));
    $pdo->exec(file_get_contents(dirname(__DIR__,2).'/migrations/082_forum_public_reading.sql'));
    test_assert_same([],$f->rows('forum_publications'));
    $pass('real migration082 is repeatable and existing discussions remain private');

    $pdo->exec("CREATE TRIGGER deny_prepare_audit BEFORE INSERT ON audit_logs FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic audit failure'");
    try { test_assert_throws(fn()=>$s->review(1,10,1,[100],0),PDOException::class); }
    finally {$pdo->exec('DROP TRIGGER deny_prepare_audit');}
    test_assert_same([],$f->rows('forum_publications'));test_assert_same([],$f->rows('audit_logs'));test_assert_true(!$pdo->inTransaction());
    $pass('private preparation and its audit roll back together on storage failure');

    $review=$s->review(1,10,1,[100],0);$row=$f->rows('forum_publications')[0];$key=$row['public_key'];
    test_assert_same('private',$row['state']);test_assert_same(null,$row['snapshot_json']);test_assert_same(null,$other->publicReading($key));
    $receipt=$s->publish(1,10,1,[100],0,$review['fingerprint'],true);
    test_assert_same(1,$receipt['revision']);test_assert_same('published',$receipt['state']);
    test_assert_same($review['snapshot'],$other->publicReading($key)['snapshot']);
    $logs=$f->rows('audit_logs');test_assert_same($receipt,$other->publish(1,10,1,[100],0,$review['fingerprint'],true));test_assert_same($logs,$f->rows('audit_logs'));
    test_assert_throws(fn()=>$other->publish(1,10,1,[101],0,$review['fingerprint'],true),ForumPublicationConflict::class);
    $pass('committed immutable selection is visible across connections and bound replay creates no duplicate audit');

    $approved=$other->publicReading($key);$next=$s->review(1,10,1,[100],1);
    $beforeFollowup=$s->publicReading($review['publication']['key']);
    $f->app->forumThreads()->setFollowup(1,10,1,100,1,1,0,true);
    test_assert_same($beforeFollowup,$other->publicReading($review['publication']['key']));
    test_assert_same([100],array_column($peer->app->forumThreads()->workspace(1,10,followupFilter:'done')['threads'],'id'));
    test_assert_throws(fn()=>$peer->app->forumThreads()->setFollowup(1,10,1,100,1,1,0,false),App\Services\ForumThreadConflict::class);
    $pdo->exec("CREATE TRIGGER deny_followup_audit BEFORE INSERT ON audit_logs FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic follow-up audit failure'");
    try {
        test_assert_throws(fn()=>$peer->app->forumThreads()->setFollowup(1,10,1,100,1,1,1,false),PDOException::class);
        test_assert_true($f->app->forumThreads()->workspace(1,10,threadId:100)['thread']['followupComplete']);
    } finally {$pdo->exec('DROP TRIGGER deny_followup_audit');}
    $peer->app->forumThreads()->setFollowup(1,10,1,100,1,1,1,false);
    test_assert_same(1,$f->app->forumThreads()->workspace(1,10,threadId:100)['thread']['revision']);
    $pass('private follow-up is stale-safe, audit-atomic and does not affect public reading bytes');
    $peerPdo->exec("UPDATE forum_threads SET body_text='New private opening',revision=2 WHERE id=100");
    test_assert_same($approved,$s->publicReading($key));
    test_assert_throws(fn()=>$s->publish(1,10,1,[100],1,$next['fingerprint'],true),ForumPublicationConflict::class);
    $next=$s->review(1,10,1,[100],1);$competingReview=$other->review(1,10,1,[101],1);$before=[$f->rows('forum_publications'),$f->rows('audit_logs')];
    $pdo->exec("CREATE TRIGGER deny_publish_audit BEFORE INSERT ON audit_logs FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic audit failure'");
    try {test_assert_throws(fn()=>$other->publish(1,10,1,[100],1,$next['fingerprint'],true),PDOException::class);}
    finally {$pdo->exec('DROP TRIGGER deny_publish_audit');}
    test_assert_same($before,[$f->rows('forum_publications'),$f->rows('audit_logs')]);test_assert_true(!$peerPdo->inTransaction());
    $pass('changed source invalidates review while audit failure preserves the previously approved snapshot');

    $peerPdo->exec('SET SESSION innodb_lock_wait_timeout=1');
    foreach (['SELECT id FROM users WHERE id=1 FOR UPDATE','SELECT user_id FROM user_roles WHERE user_id=1 FOR UPDATE',
        'SELECT id FROM services WHERE id=10 FOR UPDATE','SELECT id FROM websites WHERE id=20 FOR UPDATE',
        'SELECT id FROM forum_categories WHERE id=30 FOR UPDATE','SELECT id FROM forum_threads WHERE id=100 FOR UPDATE',
        'SELECT website_id FROM forum_publications WHERE website_id=20 FOR UPDATE'] as $lock) {
        $pdo->beginTransaction();
        try {$pdo->query($lock)->fetchAll();test_assert_throws(fn()=>$other->publish(1,10,1,[100],1,$next['fingerprint'],true),PDOException::class);}
        finally {$pdo->rollBack();}
        test_assert_same($before,[$f->rows('forum_publications'),$f->rows('audit_logs')]);test_assert_true(!$peerPdo->inTransaction());
    }
    $pass('overlapping actor role website category thread and publication locks deny unconfirmed competing writes');

    foreach (['UPDATE users SET is_active=0 WHERE id=1','UPDATE users SET customer_id=2 WHERE id=1','DELETE FROM user_roles WHERE user_id=1',
        'INSERT INTO user_roles(user_id,role_id,created_at) VALUES(1,2,NOW())','UPDATE user_roles SET role_id=3 WHERE user_id=1'] as $change) {
        $pdo->exec($change);test_assert_throws(fn()=>$other->publish(1,10,1,[100],1,$next['fingerprint'],true),DomainException::class);
        $pdo->exec('UPDATE users SET is_active=1,customer_id=1 WHERE id=1;DELETE FROM user_roles WHERE user_id=1;INSERT INTO user_roles(user_id,role_id,created_at) VALUES(1,1,NOW())');
        test_assert_same($before,[$f->rows('forum_publications'),$f->rows('audit_logs')]);
    }
    test_assert_throws(fn()=>$other->review(1,10,1,[102],1),DomainException::class);
    test_assert_throws(fn()=>$other->review(1,10,1,[103],1),DomainException::class);
    $pass('fresh actor roles activation customer and selected-thread scope fence all publication mutations');

    foreach (['UPDATE websites SET builder_enrolled=0 WHERE id=20','UPDATE plans SET builder_enabled=0 WHERE id=1',
        "UPDATE services SET status='suspended' WHERE id=10",'UPDATE services SET parent_hold_service_id=11 WHERE id=10',
        'UPDATE services SET customer_id=2 WHERE id=10'] as $change) {
        $pdo->exec($change);test_assert_same(null,$other->publicReading($key));
        test_assert_throws(fn()=>$other->publish(1,10,1,[100],1,$next['fingerprint'],true),DomainException::class);
        $pdo->exec("UPDATE websites SET builder_enrolled=1 WHERE id=20;UPDATE plans SET builder_enabled=1 WHERE id=1;UPDATE services SET status='active',parent_hold_service_id=NULL,customer_id=1 WHERE id=10");
        test_assert_same($before,[$f->rows('forum_publications'),$f->rows('audit_logs')]);
    }
    $pdo->exec('UPDATE services SET customer_id=2 WHERE id=10');
    test_assert_throws(fn()=>$other->withdraw(2,10,2,1,true),DomainException::class);
    $pdo->exec('UPDATE services SET customer_id=1 WHERE id=10');
    $pass('committed hold enrollment entitlement reassignment and inactive states immediately deny public reads and writes');

    $original=$f->rows('forum_publications')[0];
    foreach (['checksum','json','schema'] as $fault) {
        if ($fault==='checksum') {$pdo->exec("UPDATE forum_publications SET snapshot_sha256=REPEAT('0',64)");}
        elseif ($fault==='json') {$q=$pdo->prepare('UPDATE forum_publications SET snapshot_json=?,snapshot_sha256=?');$q->execute(['{',hash('sha256','{')]);}
        else {$value=json_decode($original['snapshot_json'],true,32,JSON_THROW_ON_ERROR);$value['extra']='Not approved';$json=json_encode($value,JSON_THROW_ON_ERROR);$q=$pdo->prepare('UPDATE forum_publications SET snapshot_json=?,snapshot_sha256=?');$q->execute([$json,hash('sha256',$json)]);}
        test_assert_same(null,$other->publicReading($key));
        $q=$pdo->prepare('UPDATE forum_publications SET snapshot_json=?,snapshot_sha256=?');$q->execute([$original['snapshot_json'],$original['snapshot_sha256']]);
    }
    $pass('checksum JSON and strict approved-schema corruption fail closed on actual native storage');

    $pdo->commitFault='before';test_assert_throws(fn()=>$s->publish(1,10,1,[100],1,$next['fingerprint'],true),RuntimeException::class);
    test_assert_same($before,[$f->rows('forum_publications'),$f->rows('audit_logs')]);test_assert_true(!$pdo->inTransaction());
    $pdo->commitFault='after';test_assert_throws(fn()=>$s->publish(1,10,1,[100],1,$next['fingerprint'],true),RuntimeException::class);
    test_assert_true(!$pdo->inTransaction());test_assert_same(2,(int)$f->rows('forum_publications')[0]['revision']);
    $logs=$f->rows('audit_logs');$receipt=$other->publish(1,10,1,[100],1,$next['fingerprint'],true);test_assert_same(2,$receipt['revision']);test_assert_same($logs,$f->rows('audit_logs'));
    $pass('precommit failure rolls back and postcommit uncertainty yields no false receipt or duplicate on bound reconciliation');
    $beforeCompeting=[$f->rows('forum_publications'),$f->rows('audit_logs')];
    test_assert_throws(fn()=>$other->publish(1,10,1,[101],1,$competingReview['fingerprint'],true),ForumPublicationConflict::class);
    test_assert_same($beforeCompeting,[$f->rows('forum_publications'),$f->rows('audit_logs')]);
    $pass('two reviewed selections at the same revision cannot overwrite the first committed winner');

    $pdo->exec('UPDATE websites SET builder_enrolled=0 WHERE id=20;UPDATE services SET parent_hold_service_id=11 WHERE id=10');
    $cleanup=$other->workspace(1,10,1);test_assert_same(false,$cleanup['canPrepare']);test_assert_same([],$cleanup['candidates']);test_assert_same([],$cleanup['selection']);
    $before=[$f->rows('forum_publications'),$f->rows('audit_logs')];
    $pdo->exec("CREATE TRIGGER deny_withdraw_audit BEFORE INSERT ON audit_logs FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic audit failure'");
    try {test_assert_throws(fn()=>$other->withdraw(1,10,1,2,true),PDOException::class);}
    finally {$pdo->exec('DROP TRIGGER deny_withdraw_audit');}
    test_assert_same($before,[$f->rows('forum_publications'),$f->rows('audit_logs')]);
    $withdrawn=$other->withdraw(1,10,1,2,true);test_assert_same('withdrawn',$withdrawn['state']);test_assert_same(3,$withdrawn['revision']);
    test_assert_same(null,$other->publicReading($key));test_assert_same(null,$f->rows('forum_publications')[0]['snapshot_json']);
    $logs=$f->rows('audit_logs');test_assert_same($withdrawn,$s->withdraw(1,10,1,2,true));test_assert_same($logs,$f->rows('audit_logs'));
    $pass('held de-enrolled owner cleanup works with atomic audited withdrawal and immediate public denial');

    $beforeEngine=[$f->rows('forum_publications'),$f->rows('audit_logs')];
    $pdo->exec('RENAME TABLE audit_logs TO forum_fixture_audit_saved');
    try {
        $pdo->exec('CREATE TABLE audit_logs(id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,actor_user_id BIGINT UNSIGNED NULL,action VARCHAR(150) NOT NULL,entity_type VARCHAR(100) NOT NULL,entity_id BIGINT UNSIGNED NULL,context_json LONGTEXT NOT NULL,created_at DATETIME NOT NULL) ENGINE=MyISAM DEFAULT CHARSET=utf8mb4');
        test_assert_throws(fn()=>$other->withdraw(1,10,1,2,true),RuntimeException::class,'transactional');
        test_assert_same(0,(int)$pdo->query('SELECT COUNT(*) FROM audit_logs')->fetchColumn());
    } finally {$pdo->exec('DROP TABLE IF EXISTS audit_logs;RENAME TABLE forum_fixture_audit_saved TO audit_logs');}
    test_assert_same($beforeEngine,[$f->rows('forum_publications'),$f->rows('audit_logs')]);test_assert_true(!$peerPdo->inTransaction());
    $pass('nontransactional audit storage is refused before any publication or audit write');

    test_assert_same(0,(int)$pdo->query('SELECT COUNT(*) FROM jobs')->fetchColumn());
    test_assert_same('draft',$pdo->query('SELECT publish_status FROM websites WHERE id=20')->fetchColumn());
    $pass('publication performs no hosting jobs native activation or Builder publication');
    echo 'Passed: '.$passed."; Failed: 0\n";
} finally {
    if (isset($pdo) && $pdo->inTransaction()) {$pdo->rollBack();}
    if (isset($peerPdo) && $peerPdo->inTransaction()) {$peerPdo->rollBack();}
    $server->exec('DROP DATABASE `'.$database.'`');
}
