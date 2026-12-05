<?php
declare(strict_types=1);
/** Pure admission only: no schema, socket, duplicate option or non-loopback target. */
function media_description_native_server_dsn(mixed $dsn):bool
{
    if(!is_string($dsn)||!str_starts_with($dsn,'mysql:')||preg_match('/\s/',$dsn))return false;
    $options=[];
    foreach(explode(';',substr($dsn,6)) as $part) {
        if(!preg_match('/\A(host|port|charset)=([^;=]+)\z/D',$part,$match)||isset($options[$match[1]]))return false;
        $options[$match[1]]=$match[2];
    }
    return count($options)===3&&($options['host']??null)==='127.0.0.1'
        &&($options['charset']??null)==='utf8mb4'&&preg_match('/\A[1-9][0-9]{0,4}\z/D',$options['port']??'')===1
        &&(int)$options['port']<=65535;
}
$dsn=getenv('MIGRATION_TEST_DSN');
if(getenv('MIGRATION_TEST_ALLOW_CREATE')!=='1'||!media_description_native_server_dsn($dsn)){
    fwrite(STDERR,"Explicit disposable loopback MariaDB fixture authority is required. No database action performed.\n");exit(2);
}
require dirname(__DIR__).'/bootstrap.php';
require_once dirname(__DIR__).'/Support/WebsiteMediaFixture.php';
use App\Services\WebsiteMediaDescriptions;
use App\Services\MediaDescriptionConflict;
use App\Services\MediaDescriptionAccessChanged;

function media_description_native_open(string $root,string $dsn):App\Application
{
    if(is_link($root)||!is_dir($root)||is_link($root.'/database-fixture.json'))throw new RuntimeException('Private native fixture is required.');
    $config=json_decode((string)file_get_contents($root.'/database-fixture.json'),true,16,JSON_THROW_ON_ERROR);$prefix=$dsn.';dbname=';
    if(!is_string($config['dsn']??null)||!str_starts_with($config['dsn'],$prefix)||!preg_match('/^sc_media_workspace_[a-f0-9]{16}$/D',substr($config['dsn'],strlen($prefix)))||($config['user']??null)!==(string)getenv('MIGRATION_TEST_USER')||($config['pass']??null)!==(string)getenv('MIGRATION_TEST_PASSWORD'))throw new RuntimeException('Native fixture database binding is invalid.');
    return WebsiteMediaFixture::open($root,'https://fixture.invalid');
}
if(($argv[1]??'')==='--worker'){
    $root=$argv[2]??'';$file=$argv[3]??'';if(!preg_match('/^worker-[a-f0-9]{16}\.json$/D',basename($file))||dirname($file)!==$root||is_link($file))throw new RuntimeException('Owned native worker input required.');
    $_SESSION=[];$app=media_description_native_open($root,$dsn);$app->db()->pdo()->exec('SET SESSION innodb_lock_wait_timeout=12');$data=json_decode((string)file_get_contents($file),true,32,JSON_THROW_ON_ERROR);
    try{(new WebsiteMediaDescriptions($app))->apply(1,10,7,$data['rows'],$data['fingerprint'],$data['key'],true);echo "saved\n";}
    catch(MediaDescriptionConflict){echo "conflict\n";}catch(MediaDescriptionAccessChanged){echo "denied\n";}catch(DomainException){echo "unavailable\n";}
    exit(0);
}
function media_description_native_input(array $context,string $value):array
{
    $out=[];foreach($context['rows'] as $r)$out[$r['id']]=['digest'=>$r['digest'],'before'=>(string)($r['before']??''),'value'=>$value];return $out;
}
function media_description_native_state(WebsiteMediaFixture $fixture):array
{
    $hashes=[];foreach(['uploads','published'] as $directory){$path=$fixture->root.'/'.$directory;if(!is_dir($path))continue;$iterator=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($path,FilesystemIterator::SKIP_DOTS));foreach($iterator as $file){if($file->isLink())throw new RuntimeException('Native fixture files must be owned regular files.');if($file->isFile())$hashes[substr($file->getPathname(),strlen($fixture->root)+1)]=hash_file('sha256',$file->getPathname());}}ksort($hashes);
    $pdo=$fixture->source->db()->pdo();return $fixture->state()+['fileSha256'=>$hashes,'descriptionAudits'=>(int)$pdo->query("SELECT COUNT(*) FROM audit_logs WHERE action='media.descriptions_recorded'")->fetchColumn(),'operations'=>(int)$pdo->query('SELECT COUNT(*) FROM website_media_description_operations')->fetchColumn()];
}
/** Both workers must be genuinely waiting in MariaDB, not merely sleeping in a fake model. */
function media_description_native_race(PDO $pdo,PDO $observer,string $root,array $requests,string $hold='site',?callable $change=null):array
{
    $workers=[];$pdo->beginTransaction();
    try{
        $pdo->query($hold==='actor'?'SELECT id FROM users WHERE id=7 FOR UPDATE':'SELECT id FROM websites WHERE id=20 FOR UPDATE')->closeCursor();
        foreach($requests as $request){$path=$root.'/worker-'.bin2hex(random_bytes(8)).'.json';file_put_contents($path,json_encode($request,JSON_THROW_ON_ERROR));chmod($path,0600);$process=proc_open([PHP_BINARY,__FILE__,'--worker',$root,$path],[['pipe','r'],['pipe','w'],['pipe','w']],$pipes);if(!is_resource($process))throw new RuntimeException('Cannot start native description worker.');fclose($pipes[0]);$workers[]=[$process,$pipes[1],$pipes[2],$path];}
        $database=(string)$pdo->query('SELECT DATABASE()')->fetchColumn();$check=$observer->prepare("SELECT COUNT(*) FROM information_schema.PROCESSLIST WHERE DB=? AND ID<>CONNECTION_ID() AND COMMAND<>'Sleep' AND INFO LIKE '%FOR UPDATE%'");$deadline=microtime(true)+8;$waiting=0;
        do{$check->execute([$database]);$waiting=(int)$check->fetchColumn();$check->closeCursor();if($waiting>=count($requests))break;usleep(20000);}while(microtime(true)<$deadline);
        test_assert_true($waiting>=count($requests),'Every native worker must reach a real held authority row.');if($change!==null)$change($pdo);$pdo->commit();$out=[];
        foreach($workers as $i=>[$process,$output,$error,$path]){$result=trim((string)stream_get_contents($output));$details=(string)stream_get_contents($error);fclose($output);fclose($error);unset($workers[$i]);test_assert_same(0,proc_close($process),'Native description worker failed: '.$details);unlink($path);$out[]=$result;}sort($out);return $out;
    }finally{if($pdo->inTransaction())$pdo->rollBack();foreach($workers as [$process,$output,$error,$path]){proc_terminate($process);fclose($output);fclose($error);proc_close($process);if(is_file($path))unlink($path);}}
}
$_SESSION=[];$fixture=null;$passed=0;
try{
    $fixture=new WebsiteMediaFixture(true);$app=$fixture->source;$pdo=$app->db()->pdo();$observer=media_description_native_open($fixture->root,$dsn)->db()->pdo();$service=new WebsiteMediaDescriptions($app);$a=$fixture->seed(10,'Native one.png','First original.');$b=$fixture->seed(10,'Native two.png','Second original.');$other=$fixture->seed(11,'Other-site.png','PRIVATE_OTHER_SITE');$ids=[$a['id'],$b['id']];
    $context=$service->capture(1,10,7,$ids);$input=media_description_native_input($context,'Native recorded.');$review=$service->review(1,10,7,$input);$before=media_description_native_state($fixture);$result=$service->apply(1,10,7,$input,$review['fingerprint'],str_repeat('a',64),true);test_assert_same(false,$result['replayed']);test_assert_same(2,count($result['receipt']['rows']));test_assert_same('Native recorded.',$pdo->query('SELECT alt_text FROM website_assets WHERE id='.(int)$a['id'])->fetchColumn());test_assert_same(1,media_description_native_state($fixture)['operations']);test_assert_same(1,media_description_native_state($fixture)['descriptionAudits']);foreach(['files','fileSha256','revisions','jobs','products','product_audits','events','published'] as $key)test_assert_same($before[$key],media_description_native_state($fixture)[$key]);echo "PASS native metadata audit and receipt commit without file or page effects\n";$passed++;
    $pdo->prepare('UPDATE website_assets SET alt_text=? WHERE id=?')->execute(['Later metadata.',$a['id']]);$state=media_description_native_state($fixture);$retry=$service->apply(1,10,7,$input,$review['fingerprint'],str_repeat('a',64),true);test_assert_same(true,$retry['replayed']);test_assert_same($state,media_description_native_state($fixture));test_assert_same(false,$service->receipt(1,10,7,str_repeat('a',64))['comparison'][0]['matches']);echo "PASS native original replay precedes stale source and remains historical\n";$passed++;
    $input=media_description_native_input($service->capture(1,10,7,$ids),'Atomic refusal.');$review=$service->review(1,10,7,$input);$pdo->prepare('UPDATE website_assets SET alt_text=? WHERE id=?')->execute(['Concurrent second.',$b['id']]);$state=media_description_native_state($fixture);test_assert_throws(fn()=>$service->apply(1,10,7,$input,$review['fingerprint'],str_repeat('b',64),true),MediaDescriptionConflict::class);test_assert_same($state,media_description_native_state($fixture));echo "PASS native one stale row refuses complete batch\n";$passed++;
    test_assert_throws(fn()=>$service->capture(1,10,7,[$other['id']]),DomainException::class);test_assert_throws(fn()=>$service->workspace(2,10,8),DomainException::class);test_assert_throws(fn()=>$service->workspace(1,10,9),MediaDescriptionAccessChanged::class);echo "PASS native tenant site and administrator fences\n";$passed++;
    $input=media_description_native_input($service->capture(1,10,7,$ids),'Audit must refuse.');$review=$service->review(1,10,7,$input);$state=media_description_native_state($fixture);$count=(int)$pdo->query('SELECT COUNT(*) FROM website_media_description_operations')->fetchColumn();$pdo->exec("CREATE TRIGGER reject_description BEFORE INSERT ON audit_logs FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic description audit fault'");test_assert_throws(fn()=>$service->apply(1,10,7,$input,$review['fingerprint'],str_repeat('c',64),true),Throwable::class);$pdo->exec('DROP TRIGGER reject_description');test_assert_same($state,media_description_native_state($fixture));test_assert_same($count,(int)$pdo->query('SELECT COUNT(*) FROM website_media_description_operations')->fetchColumn());echo "PASS native audit fault rolls back all descriptions and receipt\n";$passed++;
    $input=media_description_native_input($service->capture(1,10,7,$ids),'Unsafe table refused.');$review=$service->review(1,10,7,$input);
    $indexes=static function()use($pdo):array {
        // Ignore sampled cardinality; retain every actual key definition and order.
        $statement=$pdo->query("SELECT INDEX_NAME,NON_UNIQUE,SEQ_IN_INDEX,COLUMN_NAME,COLLATION,SUB_PART,NULLABLE,INDEX_TYPE,COMMENT,INDEX_COMMENT
            FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='audit_logs' ORDER BY INDEX_NAME,SEQ_IN_INDEX");
        return $statement->fetchAll(PDO::FETCH_ASSOC);
    };
    $originalIndexes=$indexes();$originalEngine=$pdo->query("SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='audit_logs'")->fetchColumn();
    $pdo->exec('RENAME TABLE audit_logs TO fixture_description_original_audit');$replacement=false;
    try {
        $pdo->exec('CREATE TABLE audit_logs LIKE fixture_description_original_audit');$replacement=true;
        $constraints=(int)$pdo->query("SELECT COUNT(*) FROM information_schema.REFERENTIAL_CONSTRAINTS WHERE CONSTRAINT_SCHEMA=DATABASE() AND TABLE_NAME='audit_logs'")->fetchColumn();
        test_assert_same(0,$constraints,'CREATE LIKE must not copy the original audit foreign key.');
        // Only the disposable shadow loses this wide performance index: its
        // utf8mb4 key exceeds MyISAM's 1,000-byte ceiling on compatibility CI.
        // The held real table retains every original row, key and constraint.
        $pdo->exec('ALTER TABLE audit_logs DROP INDEX idx_audit_store_variant_history');
        $pdo->exec('ALTER TABLE audit_logs ENGINE=MyISAM');
        test_assert_same('MyISAM',$pdo->query("SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='audit_logs'")->fetchColumn());
        test_assert_throws(fn()=>$service->apply(1,10,7,$input,$review['fingerprint'],str_repeat('d',64),true),RuntimeException::class,'Transactional media description tables are required.');
    } finally {
        if($replacement)$pdo->exec('DROP TABLE audit_logs');
        $pdo->exec('RENAME TABLE fixture_description_original_audit TO audit_logs');
    }
    test_assert_same($originalIndexes,$indexes());
    test_assert_same($originalEngine,$pdo->query("SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='audit_logs'")->fetchColumn());
    test_assert_same($state,media_description_native_state($fixture));echo "PASS native nontransactional participant refused before write\n";$passed++;
    $input=media_description_native_input($service->capture(1,10,7,$ids),'Committed after uncertain response.');$review=$service->review(1,10,7,$input);file_put_contents($fixture->root.'/commit-fault','1');try{test_assert_throws(fn()=>$service->apply(1,10,7,$input,$review['fingerprint'],str_repeat('e',64),true),RuntimeException::class);}finally{unlink($fixture->root.'/commit-fault');}$recorded=$service->receipt(1,10,7,str_repeat('e',64));test_assert_same('Committed after uncertain response.',$recorded['receipt']['rows'][0]['after']);$state=media_description_native_state($fixture);test_assert_same(true,$service->apply(1,10,7,$input,$review['fingerprint'],str_repeat('e',64),true)['replayed']);test_assert_same($state,media_description_native_state($fixture));echo "PASS native real commit acknowledgement loss preserves receipt and exact retry\n";$passed++;
    $input=media_description_native_input($service->capture(1,10,7,$ids),'One winner.');$review=$service->review(1,10,7,$input);$requests=[['rows'=>$input,'fingerprint'=>$review['fingerprint'],'key'=>str_repeat('f',64)],['rows'=>$input,'fingerprint'=>$review['fingerprint'],'key'=>str_repeat('1',64)]];$beforeOps=(int)$pdo->query('SELECT COUNT(*) FROM website_media_description_operations')->fetchColumn();test_assert_same(['conflict','saved'],media_description_native_race($pdo,$observer,$fixture->root,$requests));test_assert_same($beforeOps+1,(int)$pdo->query('SELECT COUNT(*) FROM website_media_description_operations')->fetchColumn());echo "PASS native two real workers serialize competing current-state edits\n";$passed++;
    $input=media_description_native_input($service->capture(1,10,7,$ids),'Must not follow a revoked actor.');$review=$service->review(1,10,7,$input);$state=media_description_native_state($fixture);test_assert_same(['denied'],media_description_native_race($pdo,$observer,$fixture->root,[['rows'=>$input,'fingerprint'=>$review['fingerprint'],'key'=>str_repeat('2',64)]],'actor',static function(PDO $p):void{$p->exec('DELETE FROM user_roles WHERE user_id=7');}));test_assert_same($state,media_description_native_state($fixture));$pdo->exec('INSERT INTO user_roles(user_id,role_id,created_at) VALUES(7,1,NOW())');echo "PASS native fresh actor authority after actual lock wait\n";$passed++;
    $input=media_description_native_input($service->capture(1,10,7,$ids),'Must not rebase after wait.');$review=$service->review(1,10,7,$input);test_assert_same(['conflict'],media_description_native_race($pdo,$observer,$fixture->root,[['rows'=>$input,'fingerprint'=>$review['fingerprint'],'key'=>str_repeat('3',64)]],'site',static function(PDO $p)use($a):void{$p->prepare('UPDATE website_assets SET alt_text=? WHERE id=?')->execute(['Changed while waiting.',$a['id']]);}));test_assert_same('Changed while waiting.',$pdo->query('SELECT alt_text FROM website_assets WHERE id='.(int)$a['id'])->fetchColumn());echo "PASS native captured metadata rechecked after real website lock wait\n";$passed++;
    $input=media_description_native_input($service->capture(1,10,7,$ids),'Must not cross owner.');$review=$service->review(1,10,7,$input);$pdo->exec('UPDATE services SET customer_id=2 WHERE id=10');try{test_assert_throws(fn()=>$service->apply(1,10,7,$input,$review['fingerprint'],str_repeat('4',64),true),DomainException::class);test_assert_throws(fn()=>$service->receipt(2,10,8,str_repeat('a',64)),DomainException::class);}finally{$pdo->exec('UPDATE services SET customer_id=1 WHERE id=10');}echo "PASS native ownership transfer fences writes and historical receipts\n";$passed++;
    echo 'PASS native description groups: '.$passed."\n";
}finally{if($fixture!==null)$fixture->cleanup();}
