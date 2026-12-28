<?php
declare(strict_types=1);

use App\Http\Request;
use App\Http\Response;
use App\Services\PaidAccessMemberWorkspace;
use App\Services\PaidAccessMemberConflict;
use Tests\Support\PaidAccessMemberNativeFixture;
use Tests\Support\PaidAccessMemberNativePdo;

require dirname(__DIR__).'/bootstrap.php';
require dirname(__DIR__).'/Support/PaidAccessMemberNativeFixture.php';

function paid_member_native_line($pipe):string
{
    $line='';$until=microtime(true)+20;stream_set_blocking($pipe,false);
    while(!str_contains($line,"\n")) {
        test_assert_true(microtime(true)<$until,'Native member child exceeded its bounded deadline.');
        $read=[$pipe];$write=null;$except=null;$ready=stream_select($read,$write,$except,1);test_assert_true($ready!==false);
        if($ready>0) {$chunk=fread($pipe,8192);test_assert_true(is_string($chunk)&&$chunk!=='','Native member child ended without its fixed result.');$line.=$chunk;}
    }
    return trim($line);
}
function paid_member_native_key():string {return bin2hex(random_bytes(16));}
function paid_member_native_change(string $kind,int $id,string $action='grant',int $days=0,?int $revision=null,int $generation=1):array
{
    return ['kind'=>$kind,'id'=>$id,'generation'=>$kind==='pdf'?0:$generation,'action'=>$action,'days'=>$days,'revision'=>$revision];
}
function paid_member_native_response(Response $response):array
{
    $get=static fn(string $field):mixed=>(new ReflectionProperty(Response::class,$field))->getValue($response);
    return [$get('status'),$get('headers'),$get('body')];
}

$dsn=getenv('MIGRATION_TEST_DSN');
if(getenv('MIGRATION_TEST_ALLOW_CREATE')!=='1' || !is_string($dsn) || !str_starts_with($dsn,'mysql:') || preg_match('/(?:^|;)dbname\s*=/i',$dsn)) {
    fwrite(STDERR,"Explicit disposable MariaDB DSN without dbname and MIGRATION_TEST_ALLOW_CREATE=1 required.\n");exit(1);
}
$user=(string)getenv('MIGRATION_TEST_USER');$password=(string)getenv('MIGRATION_TEST_PASSWORD');
$options=[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false];

if(in_array($argv[1]??'',['--child','--member-session'],true)) {
    $database=(string)getenv('PAID_MEMBER_TEST_DATABASE');
    if(preg_match('/\Asc_paid_member_[a-f0-9]{16}\z/D',$database)!==1) {exit(2);}
    $db=new PaidAccessMemberNativePdo($dsn.';dbname='.$database,$user,$password,$options);$db->exec('SET SESSION innodb_lock_wait_timeout=10');
    $fixture=new PaidAccessMemberNativeFixture($db,false);$input=json_decode((string)fgets(STDIN),true,32,JSON_THROW_ON_ERROR);
    if(($argv[1]??'')==='--member-session') {
        // No output before real session regeneration; this is not the old rotation-counter fixture.
        ini_set('session.save_path',(string)getenv('PAID_MEMBER_SESSION_PATH'));session_start();$oldSession=session_id();
        $router=(require dirname(__DIR__,2).'/bootstrap/app.php')->router();
        $send=static fn(string $method,string $path,array $body=[]):array=>paid_member_native_response($router->dispatch(new Request($method,$path,[],$body,'',[]),$fixture->app));
        $portal=$input['portal'];$base='/my-access/'.$portal;
        test_assert_same(200,$send('GET',$base)[0]);$csrf=$fixture->app->memberDownloadSession()->csrf($portal);
        test_assert_same(303,$send('POST',$base,['_csrf'=>$csrf,'action'=>'sign_in','code'=>$input['code']])[0]);
        test_assert_true(session_id()!==$oldSession);test_assert_same($input['member'],$fixture->app->memberDownloadSession()->member($portal));
        test_assert_same(null,$fixture->app->paidAccessDownloads()->redeem($portal,$input['code']));
        [$status,$headers,$body]=$send('GET',$base.'/pages/100');test_assert_same(200,$status);test_assert_true(str_contains($body,'PRIVATE_APPROVED_LESSON'));
        test_assert_true(!str_contains($body,'PRIVATE_NEW_DRAFT_BODY'));test_assert_same('private, no-store',$headers['Cache-Control']);
        test_assert_same([200,''],[$send('HEAD',$base.'/pages/100')[0],$send('HEAD',$base.'/pages/100')[2]]);
        foreach([['/downloads/100',PaidAccessMemberNativeFixture::PDF],['/pages/100/attachments/1',PaidAccessMemberNativeFixture::PDF.'% attachment fixture']] as [$path,$expected]) {
            [$status,$headers,$bytes]=$send('GET',$base.$path);test_assert_same(200,$status);test_assert_true(hash_equals(hash('sha256',$expected),hash('sha256',$bytes)));
            [$status,$headers,$bytes]=$send('HEAD',$base.$path);test_assert_same(200,$status);test_assert_same('',$bytes);test_assert_same((string)strlen($expected),$headers['Content-Length']);test_assert_same('application/pdf',$headers['Content-Type']);
        }
        test_assert_same(404,$send('GET',$base.'/downloads/101')[0]); // Inheritance did not create a standalone right.
        test_assert_true(!str_contains(json_encode($_SESSION,JSON_THROW_ON_ERROR),$input['code']));
        session_write_close();echo json_encode(['real_session_rotated'=>true,'single_use'=>true,'private_page_get_head'=>true,'standalone_and_inherited_pdf_exact'=>true,'inherited_not_standalone'=>true],JSON_THROW_ON_ERROR),"\n";exit;
    }
    $db->pausePrefix=$input['pause']??null;$service=new PaidAccessMemberWorkspace($fixture->app,static fn():int=>$input['now']);
    echo "READY\n";flush();if(fgets(STDIN)!=="GO\n") {exit(2);}
    try {
        $actor=$input['actor']??1;$customer=$input['customer']??1;$site=$input['service']??10;
        $result=match($input['action']) {
            'create'=>$service->createMember($customer,$site,$actor,$input['name'],$input['siteToken'],$input['operation']),
            'confirm'=>$service->confirm($customer,$site,$actor,$input['member'],$input['changes'],$input['fingerprint'],$input['operation'],true),
            'issue'=>$service->issueCode($customer,$site,$actor,$input['member'],$input['fingerprint'],$input['operation'],$input['replace']??false),
            'revoke'=>$service->revokeMember($customer,$site,$actor,$input['member'],$input['fingerprint'],$input['operation'],true),
            'redeem'=>['member'=>$fixture->app->paidAccessDownloads()->redeem($input['portal'],$input['code'])],
            'legacy_pdf_revoke'=>(static function()use($fixture,$input):array {$fixture->app->paidAccessDownloads()->revokeGrant(1,10,1,$input['member'],$input['asset'],$input['revision']);return ['changed'=>true];})(),
            'legacy_pdf_grant'=>(static function()use($fixture,$input):array {$fixture->app->paidAccessDownloads()->grant(1,10,1,$input['member'],$input['asset'],0);return ['changed'=>true];})(),
            default=>throw new LogicException('Unexpected native member action.'),
        };
        echo json_encode(['status'=>200,'result'=>$result],JSON_THROW_ON_ERROR),"\n";
    } catch(Throwable $error) {echo json_encode(['status'=>$error instanceof InvalidArgumentException?422:($error instanceof DomainException&&$error->getCode()>0?$error->getCode():503),'class'=>$error::class],JSON_THROW_ON_ERROR),"\n";}
    exit;
}

$server=new PDO($dsn,$user,$password,$options);$database='sc_paid_member_'.bin2hex(random_bytes(8));$server->exec('CREATE DATABASE `'.$database.'`');
$children=[];$sessionDirectory=sys_get_temp_dir().'/sc-paid-member-session-'.bin2hex(random_bytes(8));mkdir($sessionDirectory,0700);$passed=0;
$pass=static function(string $name)use(&$passed):void {++$passed;echo '[PASS] MariaDB '.$name."\n";};
try {
    $db=new PaidAccessMemberNativePdo($dsn.';dbname='.$database,$user,$password,$options);$peer=new PDO($dsn.';dbname='.$database,$user,$password,$options);$peer->exec('SET SESSION innodb_lock_wait_timeout=1');
    foreach(glob(dirname(__DIR__,2).'/migrations/*.sql')?:[] as $migration) {$sql=file_get_contents($migration);test_assert_true(is_string($sql));$db->exec($sql);}
    $fixture=new PaidAccessMemberNativeFixture($db);$peerFixture=new PaidAccessMemberNativeFixture($peer,false);$now=time();
    $service=static function()use($fixture,&$now):PaidAccessMemberWorkspace {
        return new PaidAccessMemberWorkspace($fixture->app,static function()use(&$now):int {return $now;});
    };
    $newMember=static fn(string $name='Synthetic additional member'):int=>$fixture->newLegacyMember($name);
    $save=static function(int $member,array $changes,?string $operation=null)use($service):array {
        $review=$service()->review(1,10,1,$member,$changes);return $service()->confirm(1,10,1,$member,$changes,$review['fingerprint'],$operation??paid_member_native_key(),true);
    };
    $spawn=static function(array $input,string $mode='--child')use(&$children,$database,$sessionDirectory):array {
        $env=getenv();$env['PAID_MEMBER_TEST_DATABASE']=$database;$env['PAID_MEMBER_SESSION_PATH']=$sessionDirectory;
        $child=proc_open([PHP_BINARY,'-d','zend.exception_ignore_args=1',__FILE__,$mode],[['pipe','r'],['pipe','w'],['pipe','w']],$pipes,null,$env);test_assert_true(is_resource($child));
        fwrite($pipes[0],json_encode($input,JSON_THROW_ON_ERROR)."\n");fflush($pipes[0]);if($mode==='--child') {test_assert_same('READY',paid_member_native_line($pipes[1]));}
        $children[]=[$child,$pipes];return [$child,$pipes];
    };
    $finish=static function(array $worker):array {
        [$child,$pipes]=$worker;$raw=paid_member_native_line($pipes[1]);$result=json_decode($raw,true,32,JSON_THROW_ON_ERROR);
        fclose($pipes[0]);fclose($pipes[1]);$errors=stream_get_contents($pipes[2]);fclose($pipes[2]);test_assert_same('',$errors);test_assert_same(0,proc_close($child));return $result;
    };
    $together=static function(array $a,array $b)use($spawn,$finish):array {
        $left=$spawn($a);$right=$spawn($b);foreach([$left,$right] as $worker) {fwrite($worker[1][0],"GO\n");fflush($worker[1][0]);}return [$finish($left),$finish($right)];
    };
    $confirmInput=static function(int $member,array $changes,array $review,string $operation)use(&$now):array {
        return ['action'=>'confirm','now'=>$now,'member'=>$member,'changes'=>$changes,'fingerprint'=>$review['fingerprint'],'operation'=>$operation];
    };

    test_assert_same('InnoDB',$db->query("SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='paid_access_member_operations'")->fetchColumn());
    $schema=$db->query('SHOW CREATE TABLE paid_access_member_operations')->fetch(PDO::FETCH_NUM)[1];
    test_assert_true(str_contains($schema,'ascii_bin'));test_assert_true(str_contains($schema,'operation_id'));
    $pass('full actual086 schema and existing039040042 identities install on real MariaDB with binary operation keys');

    $ownerPages=$fixture->app->paidAccessPages();$ownerBefore=$fixture->state();
    $db->exec('START TRANSACTION READ ONLY');
    try {
        $ownerIndex=$ownerPages->workspace(1,10,null)['pages'];
        test_assert_same([102,101,100],array_map('intval',array_column($ownerIndex,'id')));
        $attached=$ownerIndex[2];
        test_assert_same([2,1],[(int)$attached['draft_revision'],(int)$attached['published_revision']]);
        test_assert_same(['PRIVATE_NEW_DRAFT_TITLE','Approved <lesson>'],[$attached['title'],$attached['published_title']]);
        test_assert_true(!str_contains(json_encode($ownerIndex,JSON_THROW_ON_ERROR),'PRIVATE_OTHER_WEBSITE_TITLE'));
        test_assert_true(!str_contains(json_encode($ownerIndex,JSON_THROW_ON_ERROR),'PRIVATE_NEW_DRAFT_BODY'));
        $ownerDetail=$ownerPages->workspace(1,10,100)['page'];
        test_assert_same([100,101],[(int)$ownerDetail['attachment_id'],(int)$ownerDetail['published_attachment_id']]);
        test_assert_same('Published attachment',$ownerDetail['published_attachment_label']);
    } finally { $db->rollBack(); }
    test_assert_same($ownerBefore,$fixture->state());
    $pass('owner private-page directory distinguishes exact draft and published revisions and attachment identities in read-only scope');


    $directory=$service()->directory(1,10,1);$before=(int)$db->query('SELECT MAX(id) FROM paid_access_members')->fetchColumn();$operation=paid_member_native_key();
    $created=$service()->createMember(1,10,1,'Duplicate display name',$directory['siteToken'],$operation);$id=$created['receipt']['memberId'];
    test_assert_same($before+1,$id);test_assert_true($id<9000);$unchanged=$fixture->state();
    $replay=$service()->createMember(1,10,1,'Duplicate display name',$directory['siteToken'],$operation);test_assert_true($replay['replayed']);test_assert_same($created['receipt'],$replay['receipt']);test_assert_same($unchanged,$fixture->state());
    $second=$service()->createMember(1,10,1,'Duplicate display name',$service()->directory(1,10,1)['siteToken'],paid_member_native_key());test_assert_true($id!==$second['receipt']['memberId']);
    test_assert_throws(fn()=>$service()->createMember(1,10,1,'Changed duplicate name',$directory['siteToken'],$operation),DomainException::class);
    $pass('durable member creation returns the actual inserted ID before audit and preserves duplicate-name and exact retry identity');

    $exactBefore=$fixture->state();
    $otherId=$second['receipt']['memberId'];
    test_assert_same([$id],array_column($service()->directory(1,10,1,['search'=>'#'.$id,'state'=>'active'])['members'],'id'));
    test_assert_same([$otherId],array_column($service()->directory(1,10,1,['search'=>' #'.$otherId.' ','state'=>'all'])['members'],'id'));
    test_assert_same([], $service()->directory(1,10,1,['search'=>'#'.$id,'state'=>'removed'])['members']);
    test_assert_same([], $service()->directory(1,10,1,['search'=>'#'.$id],$id)['members']);
    test_assert_same([], $service()->directory(1,10,1,['search'=>'#'.str_repeat('9',40)])['members']);
    test_assert_throws(fn()=>$service()->directory(2,10,1,['search'=>'#'.$id]),DomainException::class);
    test_assert_same($exactBefore,$fixture->state());
    $pass('exact same-site member references disambiguate identical names and retain saved status, cursor and ownership boundaries');

    $db->exec("INSERT INTO services(id,customer_id,plan_id,name,service_type,status,billing_status,created_at,updated_at) VALUES(13,1,1,'Initially empty portal','website_hosting','active','paid',NOW(),NOW());INSERT INTO websites(id,service_id,name,theme_json,site_path,builder_enrolled,created_at,updated_at) VALUES(23,13,'Empty portal fixture','{}','fixture-only',1,NOW(),NOW())");
    $context=$service()->directory(1,13,1);test_assert_same(null,$context['portalKey']);$operation=paid_member_native_key();
    $input=['action'=>'create','now'=>$now,'service'=>13,'name'=>'Same portal creation','siteToken'=>$context['siteToken'],'operation'=>$operation];
    $race=$together($input,$input);test_assert_same([200,200],array_column($race,'status'));test_assert_same($race[0]['result']['receipt'],$race[1]['result']['receipt']);
    test_assert_same(1,(int)$db->query('SELECT COUNT(*) FROM paid_access_member_portals WHERE website_id=23')->fetchColumn());
    test_assert_same(1,(int)$db->query('SELECT COUNT(*) FROM paid_access_members WHERE website_id=23')->fetchColumn());
    $pass('two real processes serialize missing-portal creation and replay its resulting binding instead of creating another member');

    $member=$newMember();$choices=$service()->choices(1,10,1,$member);$page=array_values(array_filter($choices['candidates'],static fn(array $r):bool=>$r['kind']==='page'&&$r['id']===100))[0];
    test_assert_same('Approved <lesson>',$page['title']);test_assert_same(1,$page['generation']);test_assert_same(1,$page['publicationRevision']);test_assert_same(101,$page['attachment']['id']);
    $before=$fixture->state();$changes=[paid_member_native_change('page',100,'grant',7),paid_member_native_change('pdf',100,'grant',7)];$review=$service()->review(1,10,1,$member,$changes);
    test_assert_same($before,$fixture->state());$projection=json_encode([$choices,$review],JSON_THROW_ON_ERROR);
    foreach(['PRIVATE_NEW_DRAFT_TITLE','PRIVATE_NEW_DRAFT_BODY','PRIVATE_APPROVED_LESSON','PRIVATE_SYNTHETIC_PDF'] as $private) {test_assert_true(!str_contains($projection,$private));}
    $now+=11;$atSave=new PaidAccessMemberWorkspace($fixture->app,static fn():int=>$now);
    $receipt=$atSave->confirm(1,10,1,$member,$changes,$review['fingerprint'],paid_member_native_key(),true);
    test_assert_count(2,$receipt['receipt']['rows']);foreach($receipt['receipt']['rows'] as $row) {test_assert_same($now+7*86400,$row['expiresAt']);}
    $detail=$service()->detail(1,10,1,$member);test_assert_count(1,$detail['currentPages']);test_assert_count(1,$detail['currentPdfs']);
    $listed=$service()->directory(1,10,1);$listedMember=array_values(array_filter($listed['members'],static fn(array $r):bool=>$r['id']===$member))[0];test_assert_same(2,$listedMember['currentAccessCount']);
    $needs=$service()->directory(1,10,1,['state'=>'no-access']);
    test_assert_true(!in_array($member,array_column($needs['members'],'id'),true));
    test_assert_true($needs['members']!==[]);
    test_assert_same([0],array_values(array_unique(array_column($needs['members'],'currentAccessCount'))));
    $pass('read-only review uses exact published generation revision and inherited attachment while one save clock atomically grants page and independent PDF with colliding IDs');

    $rawCode=$fixture->app->paidAccessDownloads()->issueCode(1,10,1,$member);
    $proof=$finish($spawn(['member'=>$member,'portal'=>$fixture->portals[10],'code'=>$rawCode],'--member-session'));
    test_assert_true($proof['real_session_rotated']&&$proof['single_use']&&$proof['standalone_and_inherited_pdf_exact']&&$proof['inherited_not_standalone']);
    $pass('real native PHP session rotation and actual protected routes deliver exact page standalone PDF and inherited bytes with correct GET HEAD and single-use admission');

    foreach(['same','different'] as $mode) {
        $member=$newMember();$changes=[paid_member_native_change('page',100),paid_member_native_change('pdf',100)];$review=$service()->review(1,10,1,$member,$changes);$operation=paid_member_native_key();
        $left=$confirmInput($member,$changes,$review,$operation);$right=$confirmInput($member,$changes,$review,$mode==='same'?$operation:paid_member_native_key());
        $race=$together($left,$right);$statuses=array_column($race,'status');sort($statuses);test_assert_same($mode==='same'?[200,200]:[200,409],$statuses);
        test_assert_same(1,(int)$db->query('SELECT COUNT(*) FROM paid_access_asset_grants WHERE member_id='.$member)->fetchColumn());
        test_assert_same(1,(int)$db->query('SELECT COUNT(*) FROM paid_access_page_grants WHERE member_id='.$member)->fetchColumn());
        if($mode==='same') {test_assert_same($race[0]['result']['receipt'],$race[1]['result']['receipt']);}
    }
    $pass('same-key and competing real batch processes commit one mixed-resource result without duplicate grants or renewal');

    $member=$newMember();$changes=[paid_member_native_change('page',100),paid_member_native_change('pdf',100)];$review=$service()->review(1,10,1,$member,$changes);
    $input=$confirmInput($member,$changes,$review,paid_member_native_key());$input['pause']='INSERT INTO paid_access_member_operations';
    $writer=$spawn($input);fwrite($writer[1][0],"GO\n");fflush($writer[1][0]);test_assert_same('AUTHORIZED',paid_member_native_line($writer[1][1]));
    foreach([
        'UPDATE users SET is_active=0 WHERE id=1',
        'DELETE FROM user_roles WHERE user_id=1 AND role_id=1',
        'UPDATE services SET parent_hold_service_id=11 WHERE id=10',
        'UPDATE plans SET builder_enabled=0 WHERE id=1',
        'UPDATE websites SET builder_enrolled=0 WHERE id=20',
        'UPDATE paid_access_member_portals SET customer_id=2 WHERE website_id=20',
        'UPDATE paid_access_members SET revoked_at=1 WHERE id='.$member,
        'UPDATE paid_access_private_pages SET generation=generation+1 WHERE id=100',
        'UPDATE paid_access_private_publications SET revision=2 WHERE website_id=20 AND page_id=100 AND generation=1',
        'UPDATE paid_access_private_page_attachments SET asset_id=100 WHERE website_id=20 AND page_id=100 AND revision=1',
        "UPDATE paid_access_private_assets SET label='Changed source' WHERE id=100",
        'UPDATE paid_access_asset_grants SET revision=revision+1 WHERE website_id=20 AND member_id='.$member.' AND asset_id=100',
    ] as $lockIndex=>$mutation) {
        try {$peer->exec($mutation);throw new RuntimeException('Expected reviewed-source row lock at fixed index '.$lockIndex.'.');}
        catch(PDOException $error) {test_assert_true(str_contains($error->getMessage(),'Lock wait timeout'),'Expected a bounded native lock-wait refusal.');}
    }
    fwrite($writer[1][0],"CONTINUE\n");fflush($writer[1][0]);test_assert_same(200,$finish($writer)['status']);
    $pass('actual in-flight grant transaction locks actor role service plan site portal member publication attachment asset and grant sources until its receipt commits');

    $legacyMember=$newMember();$legacy=$spawn(['action'=>'legacy_pdf_grant','now'=>$now,'member'=>$legacyMember,'asset'=>100,'pause'=>'INSERT INTO paid_access_asset_grants']);
    fwrite($legacy[1][0],"GO\n");fflush($legacy[1][0]);test_assert_same('AUTHORIZED',paid_member_native_line($legacy[1][1]));
    test_assert_throws(fn()=>$peer->exec('UPDATE paid_access_member_portals SET customer_id=2 WHERE website_id=20'),PDOException::class,'Lock wait timeout');
    fwrite($legacy[1][0],"CONTINUE\n");fflush($legacy[1][0]);test_assert_same(200,$finish($legacy)['status']);
    test_assert_same(1,(int)$db->query('SELECT revision FROM paid_access_asset_grants WHERE member_id='.$legacyMember.' AND asset_id=100')->fetchColumn());
    $pass('the shared owner-write portal lock also fences an actual legacy single-PDF grant transaction');

    $member=$newMember();$save($member,[paid_member_native_change('page',100,'grant',7),paid_member_native_change('pdf',100,'grant',30)]);
    $db->exec('UPDATE paid_access_asset_grants SET expires_at=1 WHERE member_id='.$member);$fixture->app->paidAccessPages()->revoke(1,10,1,100,1,$member,1);
    $changes=[paid_member_native_change('page',100,'restore',30,2),paid_member_native_change('pdf',100,'restore',7,1)];$review=$service()->review(1,10,1,$member,$changes);$operation=paid_member_native_key();
    $restored=$service()->confirm(1,10,1,$member,$changes,$review['fingerprint'],$operation,true);$saved=$fixture->state();
    test_assert_same($restored['receipt'],$service()->confirm(1,10,1,$member,$changes,$review['fingerprint'],$operation,true)['receipt']);test_assert_same($saved,$fixture->state());
    $fixture->app->paidAccessDownloads()->revokeGrant(1,10,1,$member,100,2);
    $old=$service()->confirm(1,10,1,$member,$changes,$review['fingerprint'],$operation,true);test_assert_true($old['replayed']);test_assert_true(!$old['current']);
    test_assert_same(3,(int)$db->query('SELECT revision FROM paid_access_asset_grants WHERE member_id='.$member.' AND asset_id=100')->fetchColumn());
    test_assert_throws(fn()=>$service()->review(1,10,1,$member,[paid_member_native_change('page',100,'restore',30,3)]),DomainException::class);
    $pass('restore uses exact expired or revoked revisions while receipt replay distinguishes later removal and never reapplies or extends active access');

    foreach(['audit','receipt','before','after','begin'] as $fault) {
        $member=$newMember();$changes=[paid_member_native_change('page',100),paid_member_native_change('pdf',100)];$review=$service()->review(1,10,1,$member,$changes);$operation=paid_member_native_key();$before=$fixture->state();
        if(in_array($fault,['audit','receipt'],true)) {$table=$fault==='audit'?'audit_logs':'paid_access_member_operations';$db->exec("CREATE TRIGGER reject_paid_batch BEFORE INSERT ON ".$table." FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic member transaction fault'");}
        elseif($fault==='begin') {$db->beginFault=true;}else {$db->commitFault=$fault;}
        test_assert_throws(fn()=>$service()->confirm(1,10,1,$member,$changes,$review['fingerprint'],$operation,true),RuntimeException::class);$db->beginFault=false;
        if(in_array($fault,['audit','receipt'],true)) {$db->exec('DROP TRIGGER reject_paid_batch');}
        if($fault==='after') {$committed=$fixture->state();$replay=$service()->confirm(1,10,1,$member,$changes,$review['fingerprint'],$operation,true);test_assert_true($replay['replayed']);test_assert_same($committed,$fixture->state());}
        else {test_assert_same($before,$fixture->state());}
    }
    $pass('mixed grants audits and receipts roll back together on real write begin and commit failures and reconcile committed-but-unconfirmed saves once');

    $member=$newMember();$changes=[paid_member_native_change('page',100),paid_member_native_change('pdf',100)];$review=$service()->review(1,10,1,$member,$changes);$before=$fixture->state();
    $db->exec("CREATE TRIGGER reject_paid_rollback BEFORE INSERT ON audit_logs FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic member rollback fault'");$db->rollbackFault=true;
    try {
        test_assert_throws(fn()=>$service()->confirm(1,10,1,$member,$changes,$review['fingerprint'],paid_member_native_key(),true),RuntimeException::class);
        test_assert_true($db->inTransaction());test_assert_same($before,$peerFixture->state());
    } finally {$db->rollbackFault=false;if($db->inTransaction()) {$db->rollBack();}$db->exec('DROP TRIGGER reject_paid_rollback');}
    test_assert_same($before,$fixture->state());$db->beginTransaction();
    try {test_assert_throws(fn()=>$service()->confirm(1,10,1,$member,$changes,$review['fingerprint'],paid_member_native_key(),true),RuntimeException::class);test_assert_true($db->inTransaction());}
    finally {$db->rollBack();}
    test_assert_same($before,$fixture->state());
    $pass('unconfirmed rollback returns no receipt and ambient transactions remain owned by their caller without partial access exposure');

    foreach(['grant','publication','draftAttachment','assetBytes','member'] as $drift) {
        $member=$newMember();$changes=[paid_member_native_change('page',100),paid_member_native_change('pdf',100)];$review=$service()->review(1,10,1,$member,$changes);
        if($drift==='grant') {$fixture->app->paidAccessDownloads()->grant(1,10,1,$member,100,0);}
        elseif($drift==='publication') {$db->exec('UPDATE paid_access_private_pages SET generation=generation+1 WHERE id=100');}
        elseif($drift==='draftAttachment') {$db->exec('UPDATE paid_access_private_page_attachments SET asset_id=100 WHERE website_id=20 AND page_id=100 AND revision=1');}
        elseif($drift==='assetBytes') {$db->exec("UPDATE paid_access_private_assets SET content=CONCAT(content,'changed') WHERE id=100");}
        else {$fixture->app->paidAccessDownloads()->revokeMember(1,10,1,$member);}
        $before=$fixture->state();test_assert_throws(fn()=>$service()->confirm(1,10,1,$member,$changes,$review['fingerprint'],paid_member_native_key(),true),DomainException::class);test_assert_same($before,$fixture->state());
        if($drift==='publication') {$db->exec('UPDATE paid_access_private_pages SET generation=generation-1 WHERE id=100');}
        if($drift==='draftAttachment') {$db->exec('UPDATE paid_access_private_page_attachments SET asset_id=101 WHERE website_id=20 AND page_id=100 AND revision=1');}
        if($drift==='assetBytes') {$q=$db->prepare('UPDATE paid_access_private_assets SET content=? WHERE id=100');$q->execute([PaidAccessMemberNativeFixture::PDF]);}
    }
    $pass('stale grant current-publication attachment PDF-byte and member snapshots cannot commit a partial mixed-resource operation');

    foreach([
        ['UPDATE users SET is_active=0 WHERE id=1','UPDATE users SET is_active=1 WHERE id=1'],
        ['DELETE FROM user_roles WHERE user_id=1','INSERT INTO user_roles VALUES(1,1,NOW())'],
        ['INSERT INTO user_roles VALUES(1,2,NOW())','DELETE FROM user_roles WHERE user_id=1 AND role_id=2'],
        ['UPDATE services SET parent_hold_service_id=11 WHERE id=10','UPDATE services SET parent_hold_service_id=NULL WHERE id=10'],
        ['UPDATE plans SET builder_enabled=0 WHERE id=1','UPDATE plans SET builder_enabled=1 WHERE id=1'],
        ['UPDATE websites SET builder_enrolled=0 WHERE id=20','UPDATE websites SET builder_enrolled=1 WHERE id=20'],
        ['UPDATE paid_access_member_portals SET customer_id=2 WHERE website_id=20','UPDATE paid_access_member_portals SET customer_id=1 WHERE website_id=20'],
    ] as [$change,$restore]) {
        $member=$newMember();$changes=[paid_member_native_change('pdf',100)];$review=$service()->review(1,10,1,$member,$changes);$db->exec($change);$before=$fixture->state();
        try {test_assert_throws(fn()=>$service()->confirm(1,10,1,$member,$changes,$review['fingerprint'],paid_member_native_key(),true),DomainException::class);test_assert_same($before,$fixture->state());}
        finally {$db->exec($restore);}
    }
    $mixed=$service()->directory(1,10,5);test_assert_same(20,$mixed['website']['id']);
    $pass('fresh role activation hold plan enrollment and portal authority gates reject stale saves while retaining existing mixed customer-support role policy');

    $member=$newMember();$codeReview=$service()->codeReview(1,10,1,$member);$operation=paid_member_native_key();$issued=$service()->issueCode(1,10,1,$member,$codeReview['fingerprint'],$operation,false);
    test_assert_true(is_string($issued['code'])&&preg_match('/\A[a-f0-9]{64}\z/D',$issued['code'])===1);$raw=$issued['code'];
    test_assert_same($now+1800,$issued['receipt']['codeExpiresAt']);$unchanged=$fixture->state();$replay=$service()->issueCode(1,10,1,$member,$codeReview['fingerprint'],$operation,false);
    test_assert_same(null,$replay['code']);test_assert_same($issued['receipt'],$replay['receipt']);test_assert_same('current',$replay['codeState']);test_assert_same($unchanged,$fixture->state());
    foreach(['paid_access_member_operations','audit_logs'] as $table) {test_assert_true(!str_contains(json_encode($fixture->rows($table),JSON_THROW_ON_ERROR),$raw));}
    $redeemed=$together(['action'=>'redeem','now'=>$now,'portal'=>$fixture->portals[10],'code'=>$raw],['action'=>'redeem','now'=>$now,'portal'=>$fixture->portals[10],'code'=>$raw]);
    $ids=array_column(array_column($redeemed,'result'),'member');test_assert_same(1,count(array_filter($ids,static fn($id):bool=>$id===$member)));
    test_assert_same('not_current',$service()->issueCode(1,10,1,$member,$codeReview['fingerprint'],$operation,false)['codeState']);
    $pass('durable code replay reveals no second secret and real competing redeemers consume the existing thirty-minute code once');

    $member=$newMember();$review=$service()->codeReview(1,10,1,$member);$op=paid_member_native_key();
    $input=['action'=>'issue','now'=>$now,'member'=>$member,'fingerprint'=>$review['fingerprint'],'operation'=>$op];
    $race=$together($input,$input);test_assert_same([200,200],array_column($race,'status'));
    $codes=array_column(array_column($race,'result'),'code');test_assert_same(1,count(array_filter($codes,'is_string')));
    test_assert_same($race[0]['result']['receipt'],$race[1]['result']['receipt']);
    $oldCode=array_values(array_filter($codes,'is_string'))[0];$replacementReview=$service()->codeReview(1,10,1,$member);test_assert_true($replacementReview['requiresReplacement']);
    test_assert_throws(fn()=>$service()->issueCode(1,10,1,$member,$replacementReview['fingerprint'],paid_member_native_key(),false),PaidAccessMemberConflict::class);
    $replacement=$service()->issueCode(1,10,1,$member,$replacementReview['fingerprint'],paid_member_native_key(),true);
    test_assert_true(is_string($replacement['code'])&&!hash_equals($oldCode,$replacement['code']));test_assert_same(null,$fixture->app->paidAccessDownloads()->redeem($fixture->portals[10],$oldCode));
    test_assert_same($member,$fixture->app->paidAccessDownloads()->redeem($fixture->portals[10],$replacement['code']));
    test_assert_true($fixture->app->paidAccessDownloads()->currentMember($fixture->portals[10],$member));
    $member=$newMember();$codeReview=$service()->codeReview(1,10,1,$member);$removeReview=$service()->revokeReview(1,10,1,$member);
    $remove=['action'=>'revoke','now'=>$now,'member'=>$member,'fingerprint'=>$removeReview['fingerprint'],'operation'=>paid_member_native_key(),'pause'=>'INSERT INTO paid_access_member_operations'];
    $writer=$spawn($remove);fwrite($writer[1][0],"GO\n");fflush($writer[1][0]);test_assert_same('AUTHORIZED',paid_member_native_line($writer[1][1]));
    $code=$spawn(['action'=>'issue','now'=>$now,'member'=>$member,'fingerprint'=>$codeReview['fingerprint'],'operation'=>paid_member_native_key()]);fwrite($code[1][0],"GO\n");fflush($code[1][0]);
    fwrite($writer[1][0],"CONTINUE\n");fflush($writer[1][0]);test_assert_same(200,$finish($writer)['status']);test_assert_true($finish($code)['status']!==200);
    test_assert_same(null,$db->query('SELECT code_hash FROM paid_access_members WHERE id='.$member)->fetchColumn());
    $pass('same-operation code issuance reveals a secret to one process only and overlapping member removal prevents any later code issuance');

    foreach(['create','code','revoke'] as $action) {
        $member=$newMember();$operation=paid_member_native_key();$before=$service()->directory(1,10,1);$review=$action==='code'?$service()->codeReview(1,10,1,$member):($action==='revoke'?$service()->revokeReview(1,10,1,$member):null);
        $call=static fn()=>match($action) {'create'=>$service()->createMember(1,10,1,'Uncertain created member',$before['siteToken'],$operation),
            'code'=>$service()->issueCode(1,10,1,$member,$review['fingerprint'],$operation,false),
            'revoke'=>$service()->revokeMember(1,10,1,$member,$review['fingerprint'],$operation,true)};
        $db->commitFault='after';test_assert_throws($call,RuntimeException::class);$committed=$fixture->state();$replay=$call();test_assert_true($replay['replayed']);test_assert_same(null,$replay['code']);test_assert_same($committed,$fixture->state());
    }
    $pass('committed-but-unconfirmed create code and member removal return one durable nonsecret receipt without another member code or revocation');

    $member=$newMember();$save($member,[paid_member_native_change('page',100),paid_member_native_change('pdf',100)]);$review=$service()->revokeReview(1,10,1,$member);$op=paid_member_native_key();
    $removed=$service()->revokeMember(1,10,1,$member,$review['fingerprint'],$op,true);test_assert_true($service()->revokeMember(1,10,1,$member,$review['fingerprint'],$op,true)['replayed']);
    test_assert_true(!$fixture->app->paidAccessDownloads()->currentMember($fixture->portals[10],$member));
    test_assert_same(null,$fixture->app->paidAccessDownloads()->pdf($fixture->portals[10],$member,100,true));test_assert_same(null,$fixture->app->paidAccessPages()->memberPage($fixture->portals[10],$member,100,true));
    test_assert_true(!$service()->detail(1,10,1,$member)['canChange']);test_assert_throws(fn()=>$service()->codeReview(1,10,1,$member),DomainException::class);
    $pass('durable member removal immediately denies current page PDF and HEAD reads yet leaves current-owner history without inventing restoration');

    $member=$newMember();$changes=[paid_member_native_change('page',100),paid_member_native_change('pdf',100)];$review=$service()->review(1,10,1,$member,$changes);$before=$fixture->state();
    foreach(['paid_access_member_operations','paid_access_asset_grants','paid_access_page_grants','paid_access_private_publications','paid_access_private_page_revisions','paid_access_private_page_attachments','paid_access_private_assets','paid_access_members','paid_access_member_portals','audit_logs'] as $table) {
        $saved='fixture_saved_'.$table;
        $db->exec('RENAME TABLE '.$table.' TO '.$saved);
        try {
            $db->exec('CREATE TABLE '.$table.' LIKE '.$saved);
            // The InnoDB stock-history index exceeds MyISAM's key limit under utf8mb4.
            // This empty clone tests the engine guard, not the unrelated stock-history query.
            if ($table === 'audit_logs') {
                $db->exec('ALTER TABLE audit_logs DROP INDEX idx_audit_store_variant_history');
            }
            $db->exec('ALTER TABLE '.$table.' ENGINE=MyISAM');
            $engine = $db->prepare('SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=:name');
            $engine->execute(['name'=>$table]);
            test_assert_same('MyISAM', $engine->fetchColumn());
            test_assert_throws(fn()=>$service()->confirm(1,10,1,$member,$changes,$review['fingerprint'],paid_member_native_key(),true),RuntimeException::class);
        } finally {
            $db->exec('DROP TABLE IF EXISTS '.$table);
            $db->exec('RENAME TABLE '.$saved.' TO '.$table);
        }
        test_assert_same($before,$fixture->state());
    }
    $pass('real nontransactional member grant publication attachment asset audit and receipt participants fail before any state changes');

    $db->exec('RENAME TABLE paid_access_member_operations TO fixture_saved_paid_access_member_operations');
    try {
        test_assert_throws(fn()=>$service()->confirm(1,10,1,$member,$changes,$review['fingerprint'],paid_member_native_key(),true),RuntimeException::class);
        $db->exec('CREATE TABLE paid_access_member_operations(website_id BIGINT UNSIGNED NOT NULL,operation_id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,PRIMARY KEY(website_id,operation_id)) ENGINE=InnoDB');
        test_assert_throws(fn()=>$service()->confirm(1,10,1,$member,$changes,$review['fingerprint'],paid_member_native_key(),true),RuntimeException::class);
        $db->exec('DROP TABLE paid_access_member_operations');
    } finally {
        $db->exec('DROP TABLE IF EXISTS paid_access_member_operations');$db->exec('RENAME TABLE fixture_saved_paid_access_member_operations TO paid_access_member_operations');
    }
    test_assert_same($before,$fixture->state());
    $pass('missing or partial086 ledger schema fails closed without request-time DDL partial grants or receipt backfill');

    $member=$newMember();$before=$fixture->state();
    $tooMany=array_map(static fn(int $n):array=>paid_member_native_change('pdf',1000+$n),range(1,51));
    foreach([
        [[paid_member_native_change('page',100),paid_member_native_change('page',100)],InvalidArgumentException::class],
        [[['kind'=>'pdf','id'=>100,'generation'=>1,'action'=>'grant','days'=>0,'revision'=>null]],InvalidArgumentException::class],
        [[paid_member_native_change('page',103)],DomainException::class],
        [$tooMany,InvalidArgumentException::class],
    ] as [$invalid,$error]) {
        test_assert_throws(fn()=>$service()->review(1,10,1,$member,$invalid),$error);test_assert_same($before,$fixture->state());
    }
    test_assert_throws(fn()=>$service()->detail(1,10,1,101),DomainException::class);
    $pass('typed resource identities duplicate selections foreign scope and bounded change admission refuse without writes');

    $literal=$newMember('Literal % reader');$underscore=$newMember('Literal _ reader');
    test_assert_same([$literal],array_column($service()->directory(1,10,1,['search'=>'%','state'=>'all'])['members'],'id'));
    test_assert_same([$underscore],array_column($service()->directory(1,10,1,['search'=>'_','state'=>'all'])['members'],'id'));
    $paged=$service()->directory(1,10,1);test_assert_count(20,$paged['members']);test_assert_true(is_int($paged['nextBefore']));
    $older=$service()->directory(1,10,1,[],$paged['nextBefore']);test_assert_true(count($older['members'])<=20);
    test_assert_same([],array_values(array_intersect(array_column($paged['members'],'id'),array_column($older['members'],'id'))));
    $assets=[];
    for($i=0;$i<25;++$i) {$fixture->app->paidAccessDownloads()->addPdf(1,10,1,'Paged PDF '.$i,PaidAccessMemberNativeFixture::PDF);$assets[]=(int)$db->query('SELECT MAX(id) FROM paid_access_private_assets')->fetchColumn();}
    $member=$newMember('Paged access owner');$changes=[paid_member_native_change('page',100),paid_member_native_change('pdf',100),...array_map(static fn(int $id):array=>paid_member_native_change('pdf',$id),$assets)];
    $save($member,$changes);$detail=$service()->detail(1,10,1,$member);$first=[...$detail['currentPages'],...$detail['currentPdfs'],...$detail['history']];
    test_assert_count(20,$first);test_assert_true(is_string($detail['nextBefore']));$older=$service()->detail(1,10,1,$member,$detail['nextBefore']);$second=[...$older['currentPages'],...$older['currentPdfs'],...$older['history']];
    test_assert_count(7,$second);test_assert_same(null,$older['nextBefore']);test_assert_same([],array_values(array_intersect(array_column($first,'key'),array_column($second,'key'))));
    $choices=$service()->choices(1,10,1,$member);test_assert_count(20,$choices['candidates']);test_assert_true(is_string($choices['nextBefore']));
    $pass('literal UTF-8 search and bounded directory combined-grant and chooser keyset pages filter before limits without duplicate or inherited-PDF counts');

    $legacyId=$fixture->app->paidAccessDownloads()->createMember(1,10,1,'Legacy wrapper return');test_assert_true(is_int($legacyId));
    $fixture->app->paidAccessDownloads()->grant(1,10,1,$legacyId,100,0);test_assert_throws(fn()=>$fixture->app->paidAccessDownloads()->grant(1,10,1,$legacyId,100,30),DomainException::class);
    $fixture->app->paidAccessDownloads()->revokeGrant(1,10,1,$legacyId,100,1);$fixture->app->paidAccessDownloads()->grant(1,10,1,$legacyId,100,7,2);
    test_assert_same(3,(int)$db->query('SELECT revision FROM paid_access_asset_grants WHERE member_id='.$legacyId.' AND asset_id=100')->fetchColumn());
    $fixture->app->paidAccessPages()->grant(1,10,1,101,1,$legacyId,0);$fixture->app->paidAccessPages()->publish(1,10,1,101,1,1,false);
    test_assert_same(null,$fixture->app->paidAccessPages()->memberPage($fixture->portals[10],$legacyId,101,true));
    $fixture->app->paidAccessPages()->publish(1,10,1,101,1,2,true);
    test_assert_throws(fn()=>$fixture->app->paidAccessPages()->grant(1,10,1,101,1,$legacyId,0),DomainException::class);
    $fixture->app->paidAccessPages()->grant(1,10,1,101,3,$legacyId,0);test_assert_true($fixture->app->paidAccessPages()->memberPage($fixture->portals[10],$legacyId,101,true)!==null);
    test_assert_same([1,3],array_map('intval',$db->query('SELECT generation FROM paid_access_private_publications WHERE page_id=101 ORDER BY generation')->fetchAll(PDO::FETCH_COLUMN)));
    $pass('shared within-transaction primitives preserve every legacy add restore revoke and publication-generation policy on native SQL');
    echo 'Passed: '.$passed."; Failed: 0\n";
} finally {
    foreach($children as [$child,$pipes]) {foreach($pipes as $pipe) {if(is_resource($pipe)) {fclose($pipe);}}if(is_resource($child)) {proc_terminate($child);proc_close($child);}}
    foreach(glob($sessionDirectory.'/*')?:[] as $file) {unlink($file);}rmdir($sessionDirectory);
    $server->exec('DROP DATABASE IF EXISTS `'.$database.'`');
}
