<?php
declare(strict_types=1);
use App\SupportDesk\{BuilderWidget,Schema,SupportError};
require dirname(__DIR__).'/bootstrap.php';
$dsn=(string)getenv('MIGRATION_TEST_DSN');
if(getenv('MIGRATION_TEST_ALLOW_CREATE')!=='1'||!str_starts_with($dsn,'mysql:')||preg_match('/(?:^|;)dbname\s*=/i',$dsn)){
    throw new RuntimeException('Explicit disposable database creation authority is required.');
}
$user=(string)getenv('MIGRATION_TEST_USER');$password=(string)getenv('MIGRATION_TEST_PASSWORD');
$options=[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false];
if(($argv[1]??'')==='--worker'){
    $name=(string)getenv('SUPPORT_BUILDER_TEST_DATABASE');if(!preg_match('/\Asc_builder_[a-f0-9]{16}\z/D',$name))exit(2);
    $db=new PDO($dsn.';dbname='.$name,$user,$password,$options);$input=json_decode((string)fgets(STDIN),true,16,JSON_THROW_ON_ERROR);
    echo "ready\n";if(fgets(STDIN)!=="go\n")exit(2);
    try{$result=(new BuilderWidget($db,true,'https://support.example.test'))->change(1,7,1,'Synthetic builder current password',$input['operation'],$input['version'],$input['site']);echo json_encode(['status'=>200,'result'=>$result])."\n";}
    catch(Throwable $e){echo json_encode(['status'=>$e instanceof SupportError?$e->status:503,'class'=>$e::class])."\n";}exit;
}
$server=new PDO($dsn,$user,$password,$options);$name='sc_builder_'.bin2hex(random_bytes(8));$server->exec('CREATE DATABASE `'.$name.'`');$children=[];
try{
    $db=new PDO($dsn.';dbname='.$name,$user,$password,$options);
    foreach(glob(dirname(__DIR__,2).'/migrations/*.sql')?:[]as$file){$sql=file_get_contents($file);test_assert_true(is_string($sql));$db->exec($sql);}
    Schema::install($db);Schema::install($db);
    $db->exec("INSERT INTO customers(id,name,billing_email,created_at,updated_at) VALUES(1,'Synthetic Builder','builder@example.invalid',NOW(),NOW());
        INSERT INTO users(id,customer_id,name,email,password_hash,created_at,updated_at) VALUES(1,1,'Synthetic manager','manager@example.invalid','',NOW(),NOW());
        INSERT INTO roles VALUES(1,'customer');INSERT INTO user_roles VALUES(1,1,NOW());
        INSERT INTO products(id,name,service_type,created_at,updated_at) VALUES(1,'Synthetic Builder','website_hosting',NOW(),NOW());
        INSERT INTO plans(id,product_id,name,price_monthly,builder_enabled,created_at,updated_at) VALUES(1,1,'Synthetic plan',0,1,NOW(),NOW());
        INSERT INTO services(id,customer_id,plan_id,name,service_type,status,billing_status,created_at,updated_at) VALUES(7,1,1,'Synthetic website','website_hosting','active','active',NOW(),NOW());
        INSERT INTO websites(id,service_id,name,site_path,builder_enrolled,created_at,updated_at) VALUES(70,7,'Synthetic website','fixture-only',1,NOW(),NOW());
        INSERT INTO domains(customer_id,service_id,domain_name,is_primary,created_at,updated_at) VALUES(1,7,'builder.example.test',1,NOW(),NOW());
        INSERT INTO support_workspaces VALUES(1,1,'Synthetic team',1,0);INSERT INTO support_members VALUES(1,1,'manager',1);
        INSERT INTO support_sites VALUES(1,1,'builder-database-0001','Primary widget','https://builder.example.test',1),(2,1,'builder-database-0002','Alternate widget','https://builder.example.test',1)");
    $db->prepare('UPDATE users SET password_hash=?')->execute([password_hash('Synthetic builder current password',PASSWORD_DEFAULT)]);
    $widget=new BuilderWidget($db,true,'https://support.example.test');
    $spawn=static function(array $input)use(&$children,$name):array{
        $env=getenv();$env['SUPPORT_BUILDER_TEST_DATABASE']=$name;
        $child=proc_open([PHP_BINARY,__FILE__,'--worker'],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,null,$env);test_assert_true(is_resource($child));
        foreach($pipes as$p)stream_set_timeout($p,15);fwrite($pipes[0],json_encode($input)."\n");test_assert_same("ready\n",fgets($pipes[1]));$children[]=[$child,$pipes];return[$child,$pipes];
    };
    $finish=static function(array $worker):array{[$child,$pipes]=$worker;$line=fgets($pipes[1]);test_assert_true(is_string($line));$value=json_decode($line,true,16,JSON_THROW_ON_ERROR);fclose($pipes[0]);fclose($pipes[1]);$error=stream_get_contents($pipes[2]);fclose($pipes[2]);test_assert_same(0,proc_close($child),(string)$error);return$value;};
    $race=static function(array $a,array $b)use($spawn,$finish):array{$x=$spawn($a);$y=$spawn($b);fwrite($x[1][0],"go\n");fwrite($y[1][0],"go\n");return[$finish($x),$finish($y)];};
    $requests=[['operation'=>'builder-concurrent-001','version'=>0,'site'=>1],['operation'=>'builder-concurrent-002','version'=>0,'site'=>2]];
    $results=$race(...$requests);$statuses=array_column($results,'status');sort($statuses);test_assert_same([200,409],$statuses);
    test_assert_same(1,(int)$db->query('SELECT COUNT(*) FROM audit_logs')->fetchColumn());
    $winner=$results[0]['status']===200?0:1;$input=$requests[$winner];$saved=$widget->change(1,7,1,'Synthetic builder current password',$input['operation'],0,$input['site']);test_assert_same($results[$winner]['result'],$saved);
    echo "[PASS] Concurrent choices serialize on the website, one stale choice conflicts, exact retry has one audit and receipt\n";
    $off=['operation'=>'builder-concurrent-off1','version'=>1,'site'=>0];$results=$race($off,$off);test_assert_same([200,200],array_column($results,'status'));test_assert_same($results[0]['result'],$results[1]['result']);
    test_assert_same(2,(int)$db->query('SELECT COUNT(*) FROM audit_logs')->fetchColumn());echo "[PASS] Simultaneous identical retry identities commit one binding version\n";
    $db->exec("CREATE TRIGGER fail_widget_audit BEFORE INSERT ON audit_logs FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic audit rejection'");
    test_assert_throws(fn()=>$widget->change(1,7,1,'Synthetic builder current password','builder-audit-fail001',2,1),PDOException::class);
    test_assert_same(2,(int)$db->query('SELECT version FROM support_builder_widgets')->fetchColumn());test_assert_same(2,(int)$db->query('SELECT COUNT(*) FROM support_builder_operations')->fetchColumn());$db->exec('DROP TRIGGER fail_widget_audit');
    echo "[PASS] Real MariaDB audit failure rolls back binding and retry receipt atomically\n";
    $widget->change(1,7,1,'Synthetic builder current password','builder-before-capture1',2,1);
    $db->beginTransaction();$snapshot=$widget->snapshot(1,7,70,'https://builder.example.test');test_assert_true($db->inTransaction());
    $other=new PDO($dsn.';dbname='.$name,$user,$password,$options);$other->exec('SET SESSION innodb_lock_wait_timeout=1');
    test_assert_throws(fn()=>(new BuilderWidget($other,true,'https://support.example.test'))->change(1,7,1,'Synthetic builder current password','builder-during-capture1',3,0),PDOException::class,'Lock wait timeout');
    test_assert_same('builder-database-0001',$snapshot['site']);$db->commit();
    (new BuilderWidget($other,true,'https://support.example.test'))->change(1,7,1,'Synthetic builder current password','builder-during-capture1',3,0);
    test_assert_same('builder-database-0001',$snapshot['site']);echo "[PASS] Capture retains its caller transaction and blocks conflicting binding writes until release commit\n";
    $db->exec('ALTER TABLE support_builder_operations ENGINE=MyISAM');
    test_assert_throws(fn()=>$widget->change(1,7,1,'Synthetic builder current password','builder-unsafe-engine1',4,1),RuntimeException::class,'InnoDB');
    test_assert_same(4,(int)$db->query('SELECT version FROM support_builder_widgets')->fetchColumn());$db->exec('ALTER TABLE support_builder_operations ENGINE=InnoDB');
    $db->exec('ALTER TABLE support_builder_widgets ENGINE=MyISAM');test_assert_throws(fn()=>$widget->snapshot(1,7,70),RuntimeException::class,'transactional');
    test_assert_true(!$db->inTransaction());echo "[PASS] Unsafe write and capture engines fail before widget mutation\n";
}finally{
    foreach($children as[$child,$pipes])if(is_resource($child)){foreach($pipes as$p)if(is_resource($p))fclose($p);proc_terminate($child);proc_close($child);}
    $server->exec('DROP DATABASE `'.$name.'`');
}
