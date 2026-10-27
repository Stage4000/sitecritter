<?php
declare(strict_types=1);
require dirname(__DIR__).'/bootstrap.php';
require dirname(__DIR__,2).'/native/sql-bridge.php';

// Established opt-in disposable CI PDO only. No CREATE USER, GRANT, REVOKE,
// account/password creation or connection as a new principal. Synthetic SHOW
// GRANTS rows exercise policy against real MariaDB transport/schema, not server
// enforcement under the future restricted principal (still a host acceptance gate).
$dsn=getenv('MIGRATION_TEST_DSN');
if (getenv('MIGRATION_TEST_ALLOW_CREATE')!=='1'||!is_string($dsn)||$dsn===''||preg_match('/(?:^|;)dbname\s*=/i',$dsn)) {
    fwrite(STDERR,"Explicit disposable MariaDB fixture configuration is required.\n");exit(1);
}
$server=new PDO($dsn,(string)getenv('MIGRATION_TEST_USER'),(string)getenv('MIGRATION_TEST_PASSWORD'),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$database='sitecritter_renewal_grants_'.bin2hex(random_bytes(6));$server->exec('CREATE DATABASE `'.$database.'`');
try {
    $pdo=new PDO($dsn.';dbname='.$database,(string)getenv('MIGRATION_TEST_USER'),(string)getenv('MIGRATION_TEST_PASSWORD'),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
    foreach (glob(dirname(__DIR__,2).'/migrations/*.sql')?:[] as $file) { $pdo->exec((string)file_get_contents($file)); }
    $pdo->exec((string)file_get_contents(dirname(__DIR__,2).'/native/frontend-activation-schema.sql'));
    $tables=['services','customers','domains','websites','jobs','job_attempts','hosting_admission_fences','hosting_admission_acceptance','hosting_frontend_activations','hosting_frontend_activation_notices'];
    $grants=[];
    foreach ($tables as $table) {
        $pdo->query('SELECT * FROM `'.$table.'` LIMIT 0');
        $q=$pdo->prepare('SELECT :fixture_grant');$q->execute(['fixture_grant'=>'GRANT SELECT ON `'.$database.'`.`'.$table.'` TO `synthetic_uncreated`@`localhost`']);$grants[]=$q->fetchColumn();
    }
    $validate=static fn(array $rows,string $policy='activation-read-v1')=>SiteCritter\Native\NativeGrantPolicy::validate($rows,[],$database,'synthetic_uncreated','db',$policy);
    $validate($grants);echo "[PASS] Readonly ten-table policy accepts synthetic MariaDB rows with actual dormant schema\n";
    $missing=$grants;array_pop($missing);test_assert_throws(static fn()=>$validate($missing),RuntimeException::class);
    test_assert_throws(static fn()=>$validate($grants,'legacy-v1'),RuntimeException::class);echo "[PASS] Partial activation coverage and legacy profile substitution refuse\n";
    foreach (['INSERT','UPDATE','DELETE','ALL PRIVILEGES'] as $privilege) {
        foreach (['hosting_frontend_activations','hosting_admission_acceptance','hosting_admission_fences'] as $table) {
            $rows=$grants;$rows[]='GRANT '.$privilege.' ON `'.$database.'`.`'.$table.'` TO `synthetic_uncreated`@`localhost`';test_assert_throws(static fn()=>$validate($rows),RuntimeException::class);
        }
    }
    echo "[PASS] Every tested write privilege is excessive even on previously writable legacy tables\n";
    foreach (['GRANT SELECT ON `'.$database.'`.* TO `synthetic_uncreated`@`localhost`','GRANT SELECT ON `other_database`.`services` TO `synthetic_uncreated`@`localhost`','GRANT SELECT ON `'.$database.'`.`services` TO `synthetic_uncreated`@`%`','GRANT SELECT ON `'.$database.'`.`services` TO `synthetic_uncreated`@`localhost` WITH GRANT OPTION'] as $excess) {
        test_assert_throws(static fn()=>$validate([...$grants,$excess]),RuntimeException::class);
    }
    echo "[PASS] Blanket schema other source host wildcard and grant-option forms refuse\n";
    $actual=$pdo->query('SHOW GRANTS FOR CURRENT_USER')->fetchAll(PDO::FETCH_COLUMN);
    test_assert_throws(static fn()=>$validate($actual),RuntimeException::class);
    echo "[PASS] Actual privileged disposable fixture identity cannot impersonate the synthetic readonly principal\n";
    echo "Passed: 5; Failed: 0 (grant policy only; restricted-principal enforcement unproven)\n";
} finally { $server->exec('DROP DATABASE `'.$database.'`'); }
