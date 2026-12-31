<?php

declare(strict_types=1);

use App\Services\BuilderSectionLibrary;
use App\Services\BuilderSectionConflict;
use App\Services\BuilderSectionValidationException;
use App\Services\BuilderSectionAccessChanged;

require dirname(__DIR__) . '/bootstrap.php';
require dirname(__DIR__) . '/Support/BuilderSectionLibraryNativeFixture.php';

// Native execution belongs to the existing isolated hosted MariaDB CI fixture.
// This driver never discovers application credentials or creates a daemon.
$dsn=getenv('MIGRATION_TEST_DSN');
if(getenv('MIGRATION_TEST_ALLOW_CREATE')!=='1' || !is_string($dsn) || $dsn==='' || preg_match('/(?:^|;)dbname\s*=/i',$dsn)) {
    fwrite(STDERR,"Explicit disposable MariaDB server fixture configuration is required.\n");exit(1);
}
$user=(string)getenv('MIGRATION_TEST_USER');$password=(string)getenv('MIGRATION_TEST_PASSWORD');
$options=[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_TIMEOUT=>3];
// External-image references must remain plain references. A regression attempting
// server-side fetching fails locally in this private process without network I/O.
foreach(['http','https'] as $scheme) { if(in_array($scheme,stream_get_wrappers(),true))stream_wrapper_unregister($scheme); }

if(($argv[1]??'')==='--worker') {
    $input=json_decode((string)fgets(STDIN),true,32,JSON_THROW_ON_ERROR);
    if(!is_array($input) || !is_string($input['database']??null) || preg_match('/\Asitecritter_sections_test_[a-f0-9]{16}\z/D',$input['database'])!==1
        || !is_string($input['root']??null) || !is_dir($input['root']) || is_link($input['root'])
        || dirname($input['root'])!==sys_get_temp_dir() || !str_starts_with(basename($input['root']),'sitecritter-sections-native-'))exit(2);
    $db=new PDO($dsn.';dbname='.$input['database'],$user,$password,$options);$db->exec('SET NAMES utf8mb4');$db->exec('SET SESSION innodb_lock_wait_timeout=4');
    $library=new BuilderSectionLibrary(builder_section_native_app($db,$input['root']));
    echo "ready\n";flush();if(trim((string)fgets(STDIN))!=='go')exit(2);
    try {
        $request=$input['request'];
        $result=match($request['action']) {
            'capture'=>$library->capture(1,10,1,100,1000,$request['position'],$request['hash'],$request['name'],$request['key'],true),
            'rename'=>$library->rename(1,10,1,$request['id'],$request['revision'],$request['name'],$request['key']),
            'delete'=>$library->delete(1,10,1,$request['id'],$request['revision'],$request['key'],true),
            default=>throw new InvalidArgumentException('Unknown private worker action.'),
        };
        echo json_encode(['state'=>'saved','result'=>$result],JSON_THROW_ON_ERROR),"\n";
    }catch(BuilderSectionConflict){echo "{\"state\":\"conflict\"}\n";}
    catch(BuilderSectionValidationException){echo "{\"state\":\"validation\"}\n";}
    catch(DomainException){echo "{\"state\":\"absent\"}\n";}
    catch(Throwable $error){echo json_encode(['state'=>'error','class'=>$error::class],JSON_THROW_ON_ERROR),"\n";}
    exit;
}

$server=new PDO($dsn,$user,$password,$options);$database='sitecritter_sections_test_'.bin2hex(random_bytes(8));
$root=sys_get_temp_dir().'/sitecritter-sections-native-'.bin2hex(random_bytes(12));
if(!mkdir($root,0700))throw new RuntimeException('Cannot create private native fixture directory.');
$passed=0;$created=false;
try {
    $server->exec('CREATE DATABASE `'.$database.'`');$created=true;
    $db=new BuilderSectionLibraryNativePdo($dsn.';dbname='.$database,$user,$password,$options);$db->exec('SET NAMES utf8mb4');$db->exec('SET SESSION innodb_lock_wait_timeout=3');
    $migrations=glob(dirname(__DIR__,2).'/migrations/*.sql')?:[];sort($migrations);
    foreach($migrations as $migration){$sql=file_get_contents($migration);test_assert_true(is_string($sql));$db->exec($sql);}
    $seed=builder_section_native_seed($db,$root);$app=builder_section_native_app($db,$root);$library=new BuilderSectionLibrary($app);
    $db->exec("INSERT INTO website_pages(id,website_id,title,slug,is_homepage,is_published,created_at,updated_at)
        SELECT 199,website_id,'Oversized fixture','/oversized-fixture',0,0,NOW(),NOW() FROM website_pages WHERE id=100");
    $large = $db->prepare('INSERT INTO website_page_revisions(id,page_id,revision_number,content_json,created_at) VALUES(1990,199,1,?,NOW())');
    $large->execute(['{"version":2,"sections":[],"padding":"'.str_repeat('😀',1572864).'"}']);
    $db->exec('UPDATE website_pages SET current_revision_id=1990 WHERE id=199');
    $choices = array_column($library->captureContext(1,10,1)['sourcePages'],null,'id');
    test_assert_same('This saved page is too large to inspect.',$choices[199]['issue']);
    test_assert_same(false,$choices[199]['eligible']);
    test_assert_same(true,$choices[100]['eligible']);
    test_assert_throws(fn ()=>$library->captureContext(1,10,1,199,0),RuntimeException::class,'could not be verified');
    $db->exec('UPDATE website_pages SET current_revision_id=NULL WHERE id=199; DELETE FROM website_page_revisions WHERE id=1990; DELETE FROM website_pages WHERE id=199');
    echo "[PASS] MariaDB section picker bounds source bytes without dropping the adjacent eligible page.\n"; $passed++;
    $peerDb=new PDO($dsn.';dbname='.$database,$user,$password,$options);$peerDb->exec('SET NAMES utf8mb4');$peerDb->exec('SET SESSION innodb_lock_wait_timeout=2');
    $peer=new BuilderSectionLibrary(builder_section_native_app($peerDb,$root));
    $key=static fn(string $label):string=>hash('sha256','section-native-'.$label);
    $source=static fn():array=>builder_section_native_source_state($db,$root);
    $state=static function()use($db,$source):array{return ['source'=>$source(),'sections'=>$db->query('SELECT * FROM website_builder_sections ORDER BY id')->fetchAll(),
        'receipts'=>$db->query('SELECT * FROM website_builder_section_operations ORDER BY id')->fetchAll(),'audit'=>$db->query('SELECT * FROM audit_logs ORDER BY id')->fetchAll()];};
    $capture=static function(string $name,string $operation,int $position=0)use($library):array{
        $context=$library->captureContext(1,10,1,100,$position);
        return $library->capture(1,10,1,100,1000,$position,$context['candidate']['hash'],$name,$operation,true);
    };
    $pass=static function(string $name)use(&$passed):void{echo '[PASS] MariaDB '.$name."\n";++$passed;};
    $pair=static function(array $left,array $right)use($database,$root,$db,$server):array{
        $workers=[];$results=[];$db->beginTransaction();
        try {
            $db->query('SELECT id FROM websites WHERE id=20 FOR UPDATE')->closeCursor();
            foreach([$left,$right]as$request){
                $process=proc_open([PHP_BINARY,__FILE__,'--worker'],[['pipe','r'],['pipe','w'],['pipe','w']],$pipes);
                test_assert_true(is_resource($process));stream_set_timeout($pipes[1],12);stream_set_timeout($pipes[2],12);
                $workers[]=[$process,$pipes];fwrite($pipes[0],json_encode(['database'=>$database,'root'=>$root,'request'=>$request],JSON_THROW_ON_ERROR)."\n");fflush($pipes[0]);
                test_assert_same("ready\n",fgets($pipes[1]));
            }
            foreach($workers as[$process,$pipes]){fwrite($pipes[0],"go\n");fflush($pipes[0]);}
            // Prove both requests reached an actual locked SQL read before
            // releasing the site. One can wait on the actor while its peer
            // waits on the website; actor-first locking must remain valid.
            $waiting=$server->prepare('SELECT COUNT(*) FROM information_schema.PROCESSLIST WHERE DB=? AND INFO LIKE ?');
            $until=microtime(true)+3;
            do{$waiting->execute([$database,'%FOR UPDATE']);$count=(int)$waiting->fetchColumn();$waiting->closeCursor();if($count===2)break;usleep(10000);}while(microtime(true)<$until);
            test_assert_same(2,$count,'Both private workers must reach the held SQL lock before release.');
            $db->commit();
            foreach($workers as[$process,$pipes]){$line=fgets($pipes[1]);test_assert_true(is_string($line));$results[]=json_decode($line,true,32,JSON_THROW_ON_ERROR);}
            return $results;
        }finally{
            if($db->inTransaction())$db->rollBack();
            foreach($workers as[$process,$pipes]){
                fclose($pipes[0]);fclose($pipes[1]);
                $until=microtime(true)+3;do{$status=proc_get_status($process);if(!$status['running'])break;usleep(10000);}while(microtime(true)<$until);
                if($status['running']){proc_terminate($process);$until=microtime(true)+1;do{$status=proc_get_status($process);if(!$status['running'])break;usleep(10000);}while(microtime(true)<$until);}
                if($status['running']){proc_terminate($process,9);$until=microtime(true)+1;do{$status=proc_get_status($process);if(!$status['running'])break;usleep(10000);}while(microtime(true)<$until);}
                test_assert_same(false,$status['running'],'Private worker termination could not be confirmed.');
                $error=stream_get_contents($pipes[2],65536);fclose($pipes[2]);$exit=proc_close($process);
                test_assert_true($exit===0||($exit===-1&&$status['exitcode']===0),'Native section worker failed.');test_assert_same('',$error);
            }
        }
    };

    $before=$state();$context=$library->captureContext(1,10,1,100,0);test_assert_same($before,$state());
    test_assert_same('content',$context['candidate']['type']);test_assert_same(0,$context['candidate']['position']);
    $first=$capture('Saved authored content',$key('first'));$section=$first['receipt']['sectionId'];
    test_assert_same(false,$first['replayed']);test_assert_same('capture',$first['receipt']['action']);test_assert_same('1',$first['receipt']['revision']);
    $loaded=$library->load(1,10,1,$section,1);test_assert_same('Private authored sample text.',$loaded['section']['block']['body']);
    test_assert_same($before['source'],$source());
    $row=$db->query('SELECT block_json,block_sha256 FROM website_builder_sections WHERE id='.$section)->fetch();
    test_assert_same(hash('sha256',$row['block_json']),$row['block_sha256']);
    $after=$state();$library->workspace(1,10,1);$library->load(1,10,1,$section);test_assert_same($after,$state());
    $pass('capture and private canonical reads preserve saved pages releases assets files and jobs');

    foreach (['Synthetic SAVED section', 'Owned source', 'CONTENT'] as $label) {
        test_assert_same([$section], array_column($library->workspace(1, 10, 1, $label)['sections'], 'id'));
        test_assert_same([], $library->workspace(1, 11, 1, $label)['sections']);
        test_assert_same([], $library->workspace(2, 12, 2, $label)['sections']);
    }
    foreach (['Private authored sample text.', '%', '_', '!'] as $hidden) {
        test_assert_same([], $library->workspace(1, 10, 1, $hidden)['sections']);
    }
    $replace = $db->prepare('UPDATE website_builder_sections SET block_json=? WHERE id=?');
    $replace->execute(['{', $section]);
    try {
        test_assert_same([], $library->workspace(1, 10, 1, 'unrelated')['sections']);
        test_assert_throws(fn() => $library->workspace(1, 10, 1, 'Owned source'), RuntimeException::class);
    } finally {
        $replace->execute([$row['block_json'], $section]);
    }
    test_assert_same($after, $state());
    $pass('literal section labels stay site-scoped and malformed data never becomes a search result');

    // This old source has no theme. It may supply a section, but the
    // destination must also be a complete, editor-compatible revision.
    $preview = static fn(int $page, int $version) => $library->selection(1, 10, 1, [$section => 1], page: $page, revisionId: $version);
    test_assert_throws(fn() => $preview(100, 1000), BuilderSectionConflict::class);
    $db->exec("INSERT INTO website_page_revisions(id,page_id,revision_number,content_json,created_at)
        SELECT 1004,100,3,JSON_SET(content_json,'$.theme',JSON_OBJECT()),NOW() FROM website_page_revisions WHERE id=1000;
        INSERT INTO website_page_revisions(id,page_id,revision_number,content_json,created_at)
        SELECT 1005,100,4,content_json,NOW() FROM website_page_revisions WHERE id=1004;
        UPDATE website_pages SET current_revision_id=1004 WHERE id=100");
    $initial = $state();
    $targets = $library->destinations(1, 10, 1, $section, 1, 'Owned sou', null)['section']['destinations'];
    test_assert_same([100], array_column($targets['choices'], 'id'));
    test_assert_same(1004, $targets['choices'][0]['revision']);
    test_assert_same('', $targets['choices'][0]['issue']);
    test_assert_same([], $library->destinations(1, 10, 1, $section, 1, '%', null)['section']['destinations']['choices']);
    test_assert_same($library->selection(1, 10, 1, [$section => 1]), $preview(100, 1004));
    test_assert_throws(fn() => $preview(101, 1001), BuilderSectionConflict::class);
    test_assert_throws(fn() => $preview(102, 1002), BuilderSectionConflict::class);
    test_assert_same($initial, $state());
    $pass('page filtering and pinned preview stay on the same website without changing the draft');
    $db->exec('UPDATE website_pages SET current_revision_id=1005 WHERE id=100');
    $before = $state();
    test_assert_throws(fn() => $preview(100, 1004), BuilderSectionConflict::class);
    test_assert_same($library->selection(1, 10, 1, [$section => 1]), $preview(100, 1005));
    test_assert_same($before, $state());
    $pass('a new page revision invalidates preview even when its content is identical');
    $db->exec('UPDATE website_pages SET current_revision_id=1000 WHERE id=100; DELETE FROM website_page_revisions WHERE id IN (1004,1005)');
    test_assert_same($after, $state());

    $before=$state();$again=$capture('Saved authored content',$key('first'));test_assert_same(true,$again['replayed']);test_assert_same($first['receipt'],$again['receipt']);
    test_assert_same($before,$state());test_assert_same($first['receipt'],$library->operation(1,10,1,$key('first')));
    test_assert_throws(fn()=>$capture('Changed payload',$key('first')),BuilderSectionConflict::class);
    $candidate=$library->captureContext(1,10,5,100,0)['candidate'];
    test_assert_throws(fn()=>$library->capture(1,10,5,100,1000,0,$candidate['hash'],'Saved authored content',$key('first'),true),BuilderSectionConflict::class);
    test_assert_same($before,$state());$pass('exact payload-bound receipt replay performs no duplicate capture or audit');

    $old=$library->captureContext(1,10,1,100,0)['candidate'];$json=$db->query('SELECT content_json FROM website_page_revisions WHERE id=1000')->fetchColumn();
    $db->exec("INSERT INTO website_page_revisions(id,page_id,revision_number,content_json,created_at) SELECT 1003,100,2,content_json,NOW() FROM website_page_revisions WHERE id=1000;UPDATE website_pages SET current_revision_id=1003 WHERE id=100");
    $before=$state();$replay=$library->capture(1,10,1,100,1000,0,$old['hash'],'Saved authored content',$key('first'),true);
    test_assert_same(true,$replay['replayed']);test_assert_same($first['receipt'],$replay['receipt']);test_assert_same($before,$state());
    test_assert_throws(fn()=>$library->capture(1,10,1,100,1000,0,$old['hash'],'Stale capture',$key('stale-revision'),true),BuilderSectionConflict::class);test_assert_same($before,$state());
    $db->exec('UPDATE website_pages SET current_revision_id=1000 WHERE id=100');
    $changed=json_decode($json,true,32,JSON_THROW_ON_ERROR);$changed['sections'][0]['body']='Changed source under the old revision identity.';
    $db->prepare('UPDATE website_page_revisions SET content_json=? WHERE id=1000')->execute([json_encode($changed,JSON_THROW_ON_ERROR)]);
    $before=$state();test_assert_throws(fn()=>$library->capture(1,10,1,100,1000,0,$old['hash'],'Hash drift',$key('stale-hash'),true),BuilderSectionConflict::class);test_assert_same($before,$state());
    $db->prepare('UPDATE website_page_revisions SET content_json=? WHERE id=1000')->execute([$json]);
    $pass('source current revision and exact canonical block hash both fence stale captures');

    $before=$state();test_assert_throws(fn()=>$library->load(1,11,1,$section),DomainException::class);test_assert_throws(fn()=>$library->load(2,12,2,$section),DomainException::class);
    foreach([3,4]as$actor)test_assert_throws(fn()=>$library->workspace(1,10,$actor),BuilderSectionAccessChanged::class);
    test_assert_throws(fn()=>$library->captureContext(1,10,1,101,0),DomainException::class);test_assert_same($before,$state());
    $private=json_decode($json,true,32,JSON_THROW_ON_ERROR);$private['page_access']=['mode'=>'members','offer_id'=>1,'offer_revision'=>1,'visitor_copy'=>'Synthetic members-only page'];
    $db->prepare('UPDATE website_page_revisions SET content_json=? WHERE id=1000')->execute([json_encode($private,JSON_THROW_ON_ERROR)]);
    $before=$state();test_assert_throws(fn()=>$library->captureContext(1,10,1,100,0),BuilderSectionValidationException::class);test_assert_same($before,$state());
    $db->prepare('UPDATE website_page_revisions SET content_json=? WHERE id=1000')->execute([$json]);
    $pass('current customer site actor and public-source boundaries do not reveal foreign or members-only blocks');

    $media=$capture('Nested owned photo',$key('media'),1);$mediaId=$media['receipt']['sectionId'];
    test_assert_same($seed['ownedPath'],$library->load(1,10,1,$mediaId)['section']['block']['items'][0]['image_url']);
    $before = $state();
    $pins = [$mediaId => 1, $section => 1];
    $copies = $library->selection(1, 10, 1, $pins);
    test_assert_same([$mediaId, $section], array_column($copies['sections'], 'id'));
    test_assert_same($loaded['section'], $copies['sections'][1]);
    test_assert_throws(fn() => $library->selection(1, 11, 1, $pins), DomainException::class);
    test_assert_throws(fn() => $library->selection(2, 12, 2, $pins), DomainException::class);
    test_assert_throws(fn() => $library->selection(1, 10, 1, [$mediaId => 1, $section => 2]), BuilderSectionConflict::class);
    test_assert_same($before, $state());
    $pass('section groups verify ordered pins in one site-scoped read without saving or authoring events');

    $file=$root.$seed['ownedPath'];$bytes=file_get_contents($file);test_assert_true(is_string($bytes));unlink($file);$before=$state();
    test_assert_throws(fn() => $library->selection(1, 10, 1, $pins), BuilderSectionValidationException::class);
    test_assert_throws(fn()=>$library->load(1,10,1,$mediaId),BuilderSectionValidationException::class);test_assert_same($before,$state());file_put_contents($file,$bytes);
    $external=json_decode($json,true,32,JSON_THROW_ON_ERROR);$external['sections'][0]['image_url']='https://external.example.invalid/not-fetched.png';
    $db->prepare('UPDATE website_page_revisions SET content_json=? WHERE id=1000')->execute([json_encode($external,JSON_THROW_ON_ERROR)]);
    $ext=$capture('External reference only',$key('external'));test_assert_same('https://external.example.invalid/not-fetched.png',$library->load(1,10,1,$ext['receipt']['sectionId'])['section']['block']['image_url']);
    $external['sections'][0]['image_url']=$seed['otherPath'];$db->prepare('UPDATE website_page_revisions SET content_json=? WHERE id=1000')->execute([json_encode($external,JSON_THROW_ON_ERROR)]);$before=$state();
    test_assert_throws(fn()=>$capture('Foreign photo',$key('foreign-media')),BuilderSectionValidationException::class);test_assert_same($before,$state());
    $db->prepare('UPDATE website_page_revisions SET content_json=? WHERE id=1000')->execute([$json]);
    $pass('nested owned media is validated and foreign or missing local photos refuse while HTTPS references never fetch');

    $unicode=str_repeat('😀',100);$renamed=$library->rename(1,10,1,$section,1,$unicode,$key('rename'));test_assert_same('2',$renamed['receipt']['revision']);test_assert_same($unicode,$renamed['receipt']['name']);
    $before=$state();test_assert_same($renamed['receipt'],$library->rename(1,10,1,$section,1,$unicode,$key('rename'))['receipt']);test_assert_same($before,$state());
    test_assert_throws(fn()=>$library->rename(1,10,1,$section,1,'Stale rename',$key('rename-stale')),BuilderSectionConflict::class);
    test_assert_throws(fn()=>$library->rename(1,10,1,$section,2,$unicode.'x',$key('rename-too-long')),BuilderSectionValidationException::class);
    $auditCount=count($state()['audit']);$noop=$library->rename(1,10,1,$section,2,$unicode,$key('rename-noop'));test_assert_same(true,$noop['receipt']['unchanged']);test_assert_same('2',$noop['receipt']['revision']);test_assert_same($auditCount,count($state()['audit']));
    $deleted=$library->delete(1,10,1,$section,2,$key('delete'),true);test_assert_same('delete',$deleted['receipt']['action']);
    $before=$state();test_assert_same(true,$library->delete(1,10,1,$section,2,$key('delete'),true)['replayed']);test_assert_same($before,$state());test_assert_throws(fn()=>$library->load(1,10,1,$section),DomainException::class);
    $pass('rename no-op stale CAS Unicode limits and confirmed deletion retain exact immutable operation receipts');

    $racing=$capture('Concurrent target',$key('race-seed'))['receipt']['sectionId'];
    $requests=[['action'=>'rename','id'=>$racing,'revision'=>1,'name'=>'First reviewed rename','key'=>$key('race-left')],['action'=>'rename','id'=>$racing,'revision'=>1,'name'=>'Second reviewed rename','key'=>$key('race-right')]];
    $outcomes=array_column($pair(...$requests),'state');sort($outcomes);test_assert_same(['conflict','saved'],$outcomes);
    $same=['action'=>'rename','id'=>$racing,'revision'=>2,'name'=>'One durable rename','key'=>$key('race-same')];$out=$pair($same,$same);test_assert_same(['saved','saved'],array_column($out,'state'));test_assert_same($out[0]['result']['receipt'],$out[1]['result']['receipt']);
    $flags=array_column(array_column($out,'result'),'replayed');sort($flags);test_assert_same([false,true],$flags);
    $pass('two actual PHP workers serialize stale revisions and replay exactly one same-key rename');

    $existing=(int)$db->query('SELECT COUNT(*) FROM website_builder_sections WHERE website_id=20')->fetchColumn();
    $template=(int)$db->query('SELECT id FROM website_builder_sections WHERE website_id=20 ORDER BY id LIMIT 1')->fetchColumn();$capacityIds=[];
    $clone=$db->prepare('INSERT INTO website_builder_sections
        (website_id,revision,name,block_json,block_sha256,source_page_id,source_revision_id,source_revision_number,source_position,source_title,created_by_user_id,created_at,updated_at)
        SELECT website_id,revision,?,block_json,block_sha256,source_page_id,source_revision_id,source_revision_number,source_position,source_title,created_by_user_id,NOW(),NOW()
        FROM website_builder_sections WHERE id=?');
    for($n=$existing;$n<199;$n++){$clone->execute(['Capacity sample '.$n,$template]);$capacityIds[]=(int)$db->lastInsertId();}
    $firstPage=$library->workspace(1,10,1,'Capacity');test_assert_same(25,count($firstPage['sections']));test_assert_true($firstPage['nextBefore']!==null);
    $nextPage=$library->workspace(1,10,1,'Capacity',$firstPage['nextBefore']);test_assert_same(25,count($nextPage['sections']));
    test_assert_same([],array_intersect(array_column($firstPage['sections'],'id'),array_column($nextPage['sections'],'id')));
    $candidate=$library->captureContext(1,10,1,100,0)['candidate'];
    $one=['action'=>'capture','position'=>0,'hash'=>$candidate['hash'],'name'=>'Final permitted section','key'=>$key('cap-left')];
    $two=array_replace($one,['name'=>'Refused 201st section','key'=>$key('cap-right')]);$capStates=array_column($pair($one,$two),'state');sort($capStates);
    test_assert_same(['saved','validation'],$capStates);test_assert_same(200,(int)$db->query('SELECT COUNT(*) FROM website_builder_sections WHERE website_id=20')->fetchColumn());
    $before=$state();test_assert_throws(fn()=>$capture('No silent overflow',$key('cap-extra')),BuilderSectionValidationException::class);test_assert_same($before,$state());
    $remove=$db->prepare('DELETE FROM website_builder_sections WHERE id=? AND website_id=20');foreach($capacityIds as$id)$remove->execute([$id]);
    $pass('bounded private search paging and actual competing captures enforce the 200-section site cap');

    foreach(['audit_logs','website_builder_section_operations']as$table){
        $db->exec("CREATE TRIGGER section_reject BEFORE INSERT ON $table FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic section failure'");$before=$state();
        try{test_assert_throws(fn()=>$capture('Must roll back',$key('fail-'.$table)),RuntimeException::class);}finally{$db->exec('DROP TRIGGER section_reject');}test_assert_same($before,$state());
    }
    $pass('late audit and receipt failures roll back library rows and every source side effect');

    foreach(['before','after']as$fault){$before=$state();$context=$library->captureContext(1,10,1,100,0);$db->commitFault=$fault;$operation=$key('commit-'.$fault);
        test_assert_throws(fn()=>$library->capture(1,10,1,100,1000,0,$context['candidate']['hash'],'Uncertain saved section',$operation,true),RuntimeException::class);
        if($fault==='before')test_assert_same($before,$state());
        $retry=$library->capture(1,10,1,100,1000,0,$context['candidate']['hash'],'Uncertain saved section',$operation,true);test_assert_same($fault==='after',$retry['replayed']);
        test_assert_same($retry['receipt'],$library->operation(1,10,1,$operation));
    }
    $db->beginFault=true;try{test_assert_throws(fn()=>$library->workspace(1,10,1),RuntimeException::class);}finally{$db->beginFault=false;}
    $before=$state();$db->beginTransaction();try{test_assert_throws(fn()=>$library->workspace(1,10,1),RuntimeException::class);test_assert_true($db->inTransaction());}finally{$db->rollBack();}test_assert_same($before,$state());
    $pass('begin ambient transaction and lost commit acknowledgements never invent completion or duplicate capture');

    $db->exec("CREATE TRIGGER section_rollback_fault BEFORE INSERT ON audit_logs FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic rollback test'");
    $before=$state();$db->rollbackFault=true;
    try{test_assert_throws(fn()=>$capture('Unconfirmed rollback',$key('rollback-fault')),RuntimeException::class);test_assert_true($db->inTransaction());}
    finally{$db->rollbackFault=false;if($db->inTransaction())$db->rollBack();$db->exec('DROP TRIGGER section_rollback_fault');}
    test_assert_same($before,$state());$pass('rollback acknowledgement failure refuses completion and never commits a partial row or audit');

    $context=$library->captureContext(1,10,1,100,1);$before=$state();
    foreach(['SELECT id FROM users WHERE id=1 FOR UPDATE','SELECT user_id FROM user_roles WHERE user_id=1 FOR UPDATE','SELECT id FROM roles WHERE id=1 FOR UPDATE','SELECT id FROM services WHERE id=10 FOR UPDATE',
        'SELECT id FROM plans WHERE id=1 FOR UPDATE','SELECT id FROM websites WHERE id=20 FOR UPDATE','SELECT id FROM website_pages WHERE id=100 FOR UPDATE',
        'SELECT id FROM website_page_revisions WHERE id=1000 FOR UPDATE','SELECT id FROM website_assets WHERE id=100 FOR UPDATE']as$lock){
        $db->beginTransaction();try{$db->query($lock)->fetchAll();test_assert_throws(fn()=>$peer->capture(1,10,1,100,1000,1,$context['candidate']['hash'],'Locked capture',$key('locked'),true),RuntimeException::class);}finally{$db->rollBack();}test_assert_same($before,$state());
    }
    foreach([['UPDATE users SET is_active=0 WHERE id=1','UPDATE users SET is_active=1 WHERE id=1',BuilderSectionAccessChanged::class],
        ['DELETE FROM user_roles WHERE user_id=1','INSERT INTO user_roles VALUES(1,1,NOW())',BuilderSectionAccessChanged::class],
        ['UPDATE websites SET builder_enrolled=0 WHERE id=20','UPDATE websites SET builder_enrolled=1 WHERE id=20',DomainException::class]]as[$change,$restore,$error]){
        $db->exec($change);try{test_assert_throws(fn()=>$library->workspace(1,10,1),$error);}finally{$db->exec($restore);}test_assert_same($before,$state());
    }
    foreach([2,3,4]as$role){
        $db->exec('INSERT INTO user_roles(user_id,role_id,created_at) VALUES(1,'.$role.',NOW())');
        try{test_assert_throws(fn()=>$library->workspace(1,10,1),BuilderSectionAccessChanged::class);}
        finally{$db->exec('DELETE FROM user_roles WHERE user_id=1 AND role_id='.$role);}test_assert_same($before,$state());
    }
    test_assert_throws(fn()=>$library->capture(1,10,1,100,1000,1,$context['candidate']['hash'],'Revoked session',$key('session'),true,static function():void{throw BuilderSectionAccessChanged::libraryAccessChanged();}),BuilderSectionAccessChanged::class);
    test_assert_same($before,$state());$pass('actor site source revision and owned media locks plus refreshed authority fence capture');

    $inherited=$library->load(1,10,1,$racing)['section'];$sourceBefore=$source();
    $db->exec('UPDATE services SET customer_id=2 WHERE id=10');
    try{
        test_assert_throws(fn()=>$library->workspace(1,10,1),DomainException::class);
        test_assert_throws(fn()=>$library->load(1,10,1,$racing),DomainException::class);
        $transferred=$library->load(2,10,2,$racing)['section'];test_assert_same($inherited,$transferred);
        test_assert_true(in_array($racing,array_column($library->workspace(2,10,2)['sections'],'id'),true));
        test_assert_throws(fn()=>$library->operation(2,10,2,$key('race-same')),DomainException::class);
        test_assert_throws(fn()=>$library->operation(2,10,2,$key('first')),DomainException::class);
        test_assert_same($sourceBefore,$source());
    }finally{$db->exec('UPDATE services SET customer_id=1 WHERE id=10');}
    test_assert_same($first['receipt'],$library->operation(1,10,1,$key('first')));
    $pass('legitimate website reassignment transfers public authored sections while original private receipts remain customer actor bound');

    foreach(['website_builder_sections'=>'fk_builder_sections_website','website_builder_section_operations'=>'fk_builder_section_operation_website']as$table=>$foreign){
        $db->exec('ALTER TABLE '.$table.' DROP FOREIGN KEY '.$foreign);$db->exec('ALTER TABLE '.$table.' ENGINE=MyISAM');
        try{test_assert_throws(fn()=>$library->workspace(1,10,1),RuntimeException::class);}finally{$db->exec('ALTER TABLE '.$table.' ENGINE=InnoDB');$db->exec('ALTER TABLE '.$table.' ADD CONSTRAINT '.$foreign.' FOREIGN KEY(website_id) REFERENCES websites(id) ON DELETE CASCADE');}
    }
    $before=$state();$record=$db->query('SELECT id,block_json,block_sha256 FROM website_builder_sections ORDER BY id LIMIT 1')->fetch();test_assert_true(is_array($record));
    $db->prepare('UPDATE website_builder_sections SET block_json=? WHERE id=?')->execute(['{}',$record['id']]);
    test_assert_throws(fn()=>$library->load(1,10,1,(int)$record['id']),RuntimeException::class);
    $db->prepare('UPDATE website_builder_sections SET block_json=? WHERE id=?')->execute([$record['block_json'],$record['id']]);test_assert_same($before,$state());
    $receipt=$db->prepare('SELECT id,result_json,operation_key_hash FROM website_builder_section_operations WHERE operation_key_hash=?');$receipt->execute([hash('sha256',$key('first'))]);$record=$receipt->fetch();test_assert_true(is_array($record));
    test_assert_same(hash('sha256',$key('first')),$record['operation_key_hash']);test_assert_true(!str_contains($record['result_json'],$key('first')));
    $db->prepare('UPDATE website_builder_section_operations SET result_json=? WHERE id=?')->execute(['{}',$record['id']]);
    test_assert_throws(fn()=>$library->operation(1,10,1,$key('first')),RuntimeException::class);
    $db->prepare('UPDATE website_builder_section_operations SET result_json=? WHERE id=?')->execute([$record['result_json'],$record['id']]);test_assert_same($before,$state());
    $pass('nontransactional participants and corrupted stored section or private receipt bytes fail closed');

    $sourceBefore=$source();test_assert_same('draft',$db->query('SELECT publish_status FROM websites WHERE id=20')->fetchColumn());
    test_assert_same(0,(int)$db->query('SELECT COUNT(*) FROM jobs')->fetchColumn());
    test_assert_same($sourceBefore,$source());echo 'Cases: '.$passed."\n";
}finally{
    unset($library,$peer,$app,$db,$peerDb);try{if($created)$server->exec('DROP DATABASE IF EXISTS `'.$database.'`');}finally{
    if(is_dir($root)){$iterator=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);foreach($iterator as$file){$file->isDir()&&!$file->isLink()?rmdir($file->getPathname()):unlink($file->getPathname());}rmdir($root);}
    }
}
