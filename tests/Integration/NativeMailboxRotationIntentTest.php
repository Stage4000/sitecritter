<?php

declare(strict_types=1);

use App\Application;

require dirname(__DIR__) . '/bootstrap.php';

$dsn = getenv('MIGRATION_TEST_DSN');
if (getenv('MIGRATION_TEST_ALLOW_CREATE') !== '1' || !is_string($dsn) || !str_starts_with($dsn,'mysql:')
    || preg_match('/(?:^|;)dbname\s*=/i',$dsn)) {
    throw new RuntimeException('Use an explicitly disposable MariaDB server.');
}
$options = [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false];
$root = (string)getenv('MIGRATION_TEST_USER');
$secret = (string)getenv('MIGRATION_TEST_PASSWORD');
$instance = static fn(string $db,int $enabled): Application => new Application([
    'db'=>['dsn'=>$dsn.';dbname='.$db,'user'=>$root,'pass'=>$secret,'options'=>$options],
    'mail'=>['native_session_rotation_service'=>$enabled],
]);
if (($argv[1] ?? '') === '--rotate-child') {
    $database = $argv[2] ?? '';
    $which = $argv[3] ?? '';
    test_assert_true(preg_match('/\Asitecritter_native_rotation_[0-9a-f]{16}\z/D',$database) === 1
        && in_array($which,['first','second'],true));
    $child = $instance($database,12);
    $dbClient = $child->db()->pdo();
    $dbClient->exec('SET SESSION innodb_lock_wait_timeout=12');
    echo (int)$dbClient->query('SELECT CONNECTION_ID()')->fetchColumn()."\n";
    flush();
    $child->email()->updateMailboxPassword(1,12,301,'disposable-concurrent-'.$which,null);
    echo "DONE\n";
    exit(0);
}

$server = new PDO($dsn,$root,$secret,$options);
$db = 'sitecritter_native_rotation_'.bin2hex(random_bytes(8));
$server->exec("CREATE DATABASE `$db`");
$gate=null; $children=[];
try {
    $app = $instance($db,12);
    $pdo = $app->db()->pdo();
    foreach (glob(dirname(__DIR__,2).'/migrations/*.sql') ?: [] as $path) {
        $sql=file_get_contents($path); test_assert_true(is_string($sql)); $pdo->exec($sql);
    }
    $pdo->exec("INSERT INTO customers(id,name,billing_email,created_at,updated_at) VALUES
        (1,'Pilot owner','owner@one.example',NOW(),NOW()),(2,'Other owner','owner@two.example',NOW(),NOW());
        INSERT INTO products(id,name,service_type,created_at,updated_at) VALUES (1,'Fixture','website_hosting',NOW(),NOW());
        INSERT INTO plans(id,product_id,name,price_monthly,currency,created_at,updated_at) VALUES (1,1,'Fixture',9,'USD',NOW(),NOW());
        INSERT INTO services(id,customer_id,plan_id,name,service_type,status,billing_status,parent_service_id,created_at,updated_at) VALUES
        (11,1,1,'First site','website_hosting','active','current',NULL,NOW(),NOW()),
        (12,1,1,'First email','email_service','active','current',11,NOW(),NOW()),
        (21,2,1,'Second site','website_hosting','active','current',NULL,NOW(),NOW()),
        (22,2,1,'Second email','email_service','active','current',21,NOW(),NOW());
        INSERT INTO domains(id,customer_id,service_id,domain_name,status,created_at,updated_at) VALUES
        (101,1,11,'one.example','active',NOW(),NOW()),(102,2,21,'two.example','active',NOW(),NOW());
        INSERT INTO mailboxes(id,service_id,domain_id,local_part,email_address,password_hash,status,mailbox_path,provisioned_at,created_at,updated_at) VALUES
        (301,12,101,'sales','sales@one.example','fixture-original','active','/never-mounted',NOW(),NOW(),NOW()),
        (302,22,102,'sales','sales@two.example','fixture-original','active','/never-mounted',NOW(),NOW(),NOW()),
        (303,12,101,'queued','queued@one.example','fixture-original','queued',NULL,NULL,NOW(),NOW());");
    $gate=$instance($db,12)->db()->pdo();
    $mailbox=static function(int $id)use($gate):array{
        $q=$gate->prepare('SELECT password_hash,native_session_generation FROM mailboxes WHERE id=?');
        $q->execute([$id]); $row=$q->fetch(PDO::FETCH_ASSOC);
        test_assert_true(is_array($row));
        return $row;
    };
    $int=static fn(array $row):array=>array_map('intval',$row);
    $intents=static fn():array=>array_map($int,$gate->query('SELECT mailbox_id,generation,customer_id,
        email_service_id,domain_id FROM mailbox_session_rotation_intents ORDER BY generation')->fetchAll(PDO::FETCH_NUM));

    $instance($db,0)->email()->updateMailboxPassword(1,12,301,'disposable-off-pilot',null);
    $app->email()->updateMailboxPassword(2,22,302,'disposable-other-mailbox',null);
    test_assert_true(password_verify('disposable-off-pilot',$mailbox(301)['password_hash']));
    test_assert_true(password_verify('disposable-other-mailbox',$mailbox(302)['password_hash']));
    test_assert_same(1,(int)$mailbox(301)['native_session_generation']);
    test_assert_same(1,(int)$mailbox(302)['native_session_generation']);
    test_assert_same([],$intents());
    $app->email()->updateMailboxPassword(1,12,303,'disposable-queued-mailbox',null);
    test_assert_true(password_verify('disposable-queued-mailbox',$mailbox(303)['password_hash']));
    test_assert_same(1,(int)$mailbox(303)['native_session_generation']);
    test_assert_same([],$intents());
    test_assert_throws(fn()=>$app->email()->updateMailboxPassword(2,12,301,'disposable-mismatched-owner',null),
        RuntimeException::class,'Service not found');
    test_assert_same([],$intents());
    $app->email()->updateMailboxPassword(1,12,301,'disposable-first-generation',null);
    test_assert_true(password_verify('disposable-first-generation',$mailbox(301)['password_hash']));
    test_assert_same(2,(int)$mailbox(301)['native_session_generation']);
    test_assert_same([[301,1,1,12,101]],$intents());
    $lookup = new \App\Services\NativeMailboxDeliveryLookup($gate);
    // The directory and authenticated reader agree after rotation. Neither
    // a queued address nor the other customer's mailbox becomes a shortcut.
    $visible = static fn (): array => $lookup->directoryRecipients(1, 12, [301, 302, 303]);
    test_assert_same([301 => 'sales@one.example'], $visible());
    test_assert_same([], $lookup->directoryRecipients(2, 12, [301]));
    $inboxes = static fn (): array => $lookup->dashboardRecipients(1, [12, 22]);
    test_assert_same([12 => [301 => 'sales@one.example']], $inboxes());
    test_assert_same([], $lookup->dashboardRecipients(2, [12]));
    $pdo->exec("UPDATE services SET status = 'suspended' WHERE id = 11");
    test_assert_same([], $visible());
    test_assert_same([], $inboxes());
    test_assert_same(null, $lookup->authenticatedSession('sales@one.example', 'disposable-first-generation', 1, 12, true));
    $pdo->exec("UPDATE services SET status = 'active' WHERE id = 11");
    test_assert_same([301 => 'sales@one.example'], $visible());
    $session = $lookup->authenticatedSession('sales@one.example','disposable-first-generation',1,12,true);
    test_assert_same('scmail-301-2',$session['sessionGenerationTag'] ?? null);
    test_assert_same(null,$lookup->authenticatedSession('sales@one.example','disposable-off-pilot',1,12,true));
    test_assert_same(null,$lookup->authenticatedSession('sales@one.example','disposable-first-generation',2,12,true));
    test_assert_true(!array_key_exists('sessionGenerationTag',
        $lookup->authenticatedSession('sales@one.example','disposable-first-generation',1,12) ?? []));

    $pdo->exec("CREATE TRIGGER block_native_password_audit BEFORE INSERT ON audit_logs FOR EACH ROW
        BEGIN IF NEW.action='email.mailbox_password_updated' THEN
          SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='disposable audit refusal'; END IF; END");
    test_assert_throws(fn()=>$app->email()->updateMailboxPassword(1,12,301,'disposable-uncommitted',null),PDOException::class);
    $pdo->exec('DROP TRIGGER block_native_password_audit');
    test_assert_true(password_verify('disposable-first-generation',$mailbox(301)['password_hash']));
    test_assert_same(2,(int)$mailbox(301)['native_session_generation']);
    test_assert_same([[301,1,1,12,101]],$intents());

    $gate->beginTransaction();
    test_assert_same(301,(int)$gate->query('SELECT id FROM mailboxes WHERE id=301 FOR UPDATE')->fetchColumn());
    $childConnections=[];
    foreach (['first','second'] as $which) {
        $p=proc_open([PHP_BINARY,__FILE__,'--rotate-child',$db,$which],
            [0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
        test_assert_true(is_resource($p)); fclose($pipes[0]);
        stream_set_timeout($pipes[1],15);
        $children[]=[$p,$pipes[1],$pipes[2]];
        $childId=trim((string)fgets($pipes[1]));
        test_assert_true(ctype_digit($childId),'Expected a real child connection.');
        $childConnections[]=(int)$childId;
    }
    $wait=$pdo->prepare('SELECT COUNT(DISTINCT t.trx_mysql_thread_id) FROM information_schema.INNODB_LOCK_WAITS w
        JOIN information_schema.INNODB_TRX t ON t.trx_id=w.requesting_trx_id WHERE t.trx_mysql_thread_id IN (?,?)');
    $blocked=0;
    for ($i=0; $i<35; $i++) {
        $wait->execute($childConnections); $blocked=(int)$wait->fetchColumn(); $wait->closeCursor();
        if ($blocked===2) { break; }
        usleep(125000);
    }
    test_assert_same(2,$blocked,'Both password requests must wait for the native ownership lock.');
    $gate->commit();
    while ($children!==[]) {
        [$child,$out,$err]=array_shift($children);
        $reply=(string)stream_get_contents($out); $error=(string)stream_get_contents($err);
        fclose($out); fclose($err);
        test_assert_same(0,proc_close($child),$error);
        test_assert_same("DONE\n",$reply);
    }
    $last=$mailbox(301);
    test_assert_same(4,(int)$last['native_session_generation']);
    test_assert_true(password_verify('disposable-concurrent-first',$last['password_hash'])
        || password_verify('disposable-concurrent-second',$last['password_hash']));
    test_assert_same([[301,1,1,12,101],[301,2,1,12,101],[301,3,1,12,101]],$intents());
    test_assert_same(1,(int)$mailbox(302)['native_session_generation']);
    $finalPassword = password_verify('disposable-concurrent-first',$last['password_hash'])
        ? 'disposable-concurrent-first' : 'disposable-concurrent-second';
    $fresh=$lookup->authenticatedSession('sales@one.example',$finalPassword,1,12,true);
    test_assert_same('scmail-301-4',$fresh['sessionGenerationTag'] ?? null);
    $pdo->exec('UPDATE mailboxes SET native_session_generation=0 WHERE id=301');
    test_assert_throws(fn()=>$lookup->authenticatedSession('sales@one.example',$finalPassword,1,12,true),
        RuntimeException::class,'generation is unavailable');
    test_assert_true($lookup->authenticate('sales@one.example',$finalPassword,1,12));
    echo "PASS Native mailbox rotation records only the prior generation, with owner and rollback fences.\n";
} finally {
    if ($gate instanceof PDO && $gate->inTransaction()) { $gate->rollBack(); }
    foreach ($children as [$child,$out,$err]) {
        proc_terminate($child); fclose($out); fclose($err); proc_close($child);
    }
    $server->exec("DROP DATABASE `$db`");
}
