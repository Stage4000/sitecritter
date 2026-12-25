<?php

declare(strict_types=1);
use App\Services\{PaidAccessMemberConflict,PaidAccessMemberSelection};
use Tests\Support\PaidAccessMemberWorkspaceFixture;
require_once dirname(__DIR__).'/Support/PaidAccessMemberWorkspaceFixture.php';
return[
 'Member creation captures the inserted ID before audit and exact durable replay never duplicates a legal same name'=>static function():void{
    $f=new PaidAccessMemberWorkspaceFixture();try{$s=$f->service();$d=$s->directory(1,10,1);$before=$f->state();test_assert_same($before,$f->state());$operation=str_repeat('a',32);
        $one=$s->createMember(1,10,1,'  Same name  ',$d['siteToken'],$operation);test_assert_same(1,$one['receipt']['memberId']);test_assert_same('Same name',$s->detail(1,10,1,1)['member']['name']);$saved=$f->state();
        $replay=$s->createMember(1,10,1,'  Same name  ',$d['siteToken'],$operation);test_assert_same(true,$replay['replayed']);test_assert_same($one['receipt'],$replay['receipt']);test_assert_same($saved,$f->state());
        test_assert_throws(fn()=>$s->createMember(1,10,1,'Other',$d['siteToken'],$operation),PaidAccessMemberConflict::class);$two=$f->create('Same name');test_assert_same(2,$two['receipt']['memberId']);
        $f->pdo->exec('UPDATE websites SET service_id=99 WHERE id=20;INSERT INTO websites VALUES(22,10,\'Replacement\',1)');test_assert_throws(fn()=>$s->createMember(1,10,1,'Same name',$d['siteToken'],$operation),PaidAccessMemberConflict::class);
    }finally{$f->close();}},
 'Reviewed page and standalone PDF rights use separate typed IDs published titles and one confirmed operation clock'=>static function():void{
    $f=new PaidAccessMemberWorkspaceFixture();try{$f->create();$f->resources();$s=$f->service();$before=$f->state();$changes=$f->changes();$review=$s->review(1,10,1,1,$changes);test_assert_same($before,$f->state());
        test_assert_same(['Published lesson','Standalone 100% _ PDF'],array_column($review['rows'],'title'));test_assert_same('Included PDF',$review['rows'][0]['attachment']['label']);test_assert_true(!str_contains(json_encode($review),'Newer private draft'));
        $f->now+=60;$receipt=$s->confirm(1,10,1,1,$changes,$review['fingerprint'],str_repeat('b',32),true);test_assert_same($f->now+7*86400,$receipt['receipt']['rows'][0]['expiresAt']);test_assert_same($f->now+30*86400,$receipt['receipt']['rows'][1]['expiresAt']);
        $detail=$s->detail(1,10,1,1);test_assert_count(1,$detail['currentPages']);test_assert_count(1,$detail['currentPdfs']);test_assert_same(2,$s->directory(1,10,1)['members'][0]['currentAccessCount']);
        $portal=$detail['portalKey'];test_assert_count(1,$f->app->paidAccessPages()->memberPages($portal,1));test_assert_count(1,$f->app->paidAccessDownloads()->downloads($portal,1));test_assert_true($f->app->paidAccessPages()->memberAttachment($portal,1,100,1,false)!==null);
        $saved=$f->state();$again=$s->confirm(1,10,1,1,$changes,$review['fingerprint'],str_repeat('b',32),true);test_assert_same(true,$again['replayed']);test_assert_same($receipt['receipt'],$again['receipt']);test_assert_same($saved,$f->state());
    }finally{$f->close();}},
 'An empty active directory reports only its own removed member history without reading or changing other owners'=>static function():void{
    $f=new PaidAccessMemberWorkspaceFixture();
    try {
        $s=$f->service();
        test_assert_same(false,$s->directory(1,10,1,['state'=>'active'])['hasRemovedHistory']);
        $foreign=$s->directory(2,11,2);
        $other=$s->createMember(2,11,2,'Private foreign member',$foreign['siteToken'],str_repeat('f',32));
        $f->app->paidAccessDownloads()->revokeMember(2,11,2,$other['receipt']['memberId']);
        $before=$f->state();
        $empty=$s->directory(1,10,1,['state'=>'active']);
        test_assert_same([], $empty['members']);
        test_assert_same(false,$empty['hasRemovedHistory']);
        test_assert_true(!str_contains(json_encode($empty),'Private foreign member'));
        test_assert_same($before,$f->state());
        $member=$f->create('Last active member')['receipt']['memberId'];
        test_assert_same(false,$s->directory(1,10,1,['state'=>'active'])['hasRemovedHistory']);
        $f->app->paidAccessDownloads()->revokeMember(1,10,1,$member);
        $before=$f->state();
        $removed=$s->directory(1,10,1,['state'=>'active']);
        test_assert_same([], $removed['members']);
        test_assert_same(true,$removed['hasRemovedHistory']);
        test_assert_same(false,$s->directory(1,10,1,['state'=>'active','search'=>'missing'])['hasRemovedHistory']);
        test_assert_same(false,$s->directory(1,10,1,['state'=>'active'],1)['hasRemovedHistory']);
        test_assert_same(['Last active member'],array_column($s->directory(1,10,1,['state'=>'removed'])['members'],'name'));
        test_assert_same($before,$f->state());
    } finally {$f->close();}
 },
 'Member browsing reads no protected page bodies but explicit grant review still binds the saved body'=>static function():void{
    $f=new PaidAccessMemberWorkspaceFixture();
    try{
        $f->create();$f->create('Second member');$f->resources();
        $s=$f->service();$changes=$f->changes();$review=$s->review(1,10,1,1,$changes);
        $s->confirm(1,10,1,1,$changes,$review['fingerprint'],str_repeat('a',32),true);
        $second=$s->review(1,10,1,2,$changes);
        $reads=0;
        $inspect=static function(string $body)use(&$reads):string{++$reads;return $body;};
        if($f->pdo instanceof \Pdo\Sqlite){$f->pdo->createFunction('test_read_protected_body',$inspect,1);}
        else{$f->pdo->sqliteCreateFunction('test_read_protected_body',$inspect,1);}
        $f->pdo->exec('ALTER TABLE paid_access_private_page_revisions RENAME TO test_private_revisions;
            CREATE VIEW paid_access_private_page_revisions AS
            SELECT website_id,page_id,revision,title,test_read_protected_body(body) AS body FROM test_private_revisions');
        $before=$f->state();
        $detail=$s->detail(1,10,1,1,search:'Published');
        test_assert_same(['Published lesson'],array_column($detail['currentPages'],'title'));
        test_assert_same('Included PDF',$detail['currentPages'][0]['attachment']['label']);
        $choices=$s->choices(1,10,1,2,$changes,'Published');
        test_assert_same(['Published lesson'],array_column($choices['candidates'],'title'));
        test_assert_count(2,$choices['selection']);
        test_assert_same(0,$reads);
        test_assert_true(!str_contains(json_encode([$detail,$choices]),'Private published text'));
        $recheck=$s->review(1,10,1,2,$changes);
        test_assert_same(1,$reads);
        test_assert_same($second['fingerprint'],$recheck['fingerprint']);
        test_assert_true(!str_contains(json_encode($recheck),'Private published text'));
        test_assert_same($before,$f->state());
    }finally{$f->close();}
 },
 'Member saved access search matches current and historical titles before paging without changing grants'=>static function():void{
    $f=new PaidAccessMemberWorkspaceFixture();
    try {
        $f->create();$f->resources();$s=$f->service();$changes=$f->changes();$review=$s->review(1,10,1,1,$changes);
        $s->confirm(1,10,1,1,$changes,$review['fingerprint'],str_repeat('a',32),true);
        $insert=$f->pdo->prepare('INSERT INTO paid_access_private_assets(id,website_id,label,content) SELECT ?,website_id,?,content FROM paid_access_private_assets WHERE id=100');
        for($id=120;$id<=143;$id++) {
            $insert->execute([$id,$id % 2 ? 'Archived workbook '.$id : 'Morning packet '.$id]);
            $f->app->paidAccessDownloads()->grant(1,10,1,1,$id,30);
        }
        $f->pdo->exec('UPDATE paid_access_page_grants SET expires_at=1');
        $before=$f->state();
        $first=$s->detail(1,10,1,1,search:'  Morning packet  ');
        test_assert_same('Morning packet',$first['accessSearch']);
        test_assert_count(12,$first['currentPdfs']);
        test_assert_same(null,$first['nextBefore']);
        test_assert_same([], $first['currentPages']);
        $historical=$s->detail(1,10,1,1,search:'Published lesson');
        test_assert_same(['Published lesson'],array_column($historical['history'],'title'));
        test_assert_same(['Standalone 100% _ PDF'],array_column($s->detail(1,10,1,1,search:'100% _')['currentPdfs'],'title'));
        test_assert_same([], $s->detail(1,10,1,1,search:'PRIVATE DRAFT')['history']);
        test_assert_same($before,$f->state());
    } finally { $f->close(); }
 },
 'Code issue reveals a secret only once and replay replacement redemption and expiry never rotate or redisplay it'=>static function():void{
    $f=new PaidAccessMemberWorkspaceFixture();try{$f->create();$s=$f->service();$review=$s->codeReview(1,10,1,1);$one=$s->issueCode(1,10,1,1,$review['fingerprint'],str_repeat('c',32),false);test_assert_same(64,strlen($one['code']));$saved=$f->state();
        test_assert_true(!str_contains(json_encode($saved),$one['code']));$again=$s->issueCode(1,10,1,1,$review['fingerprint'],str_repeat('c',32),false);test_assert_same(null,$again['code']);test_assert_same('current',$again['codeState']);test_assert_same($saved,$f->state());
        $replace=$s->codeReview(1,10,1,1);test_assert_same(true,$replace['requiresReplacement']);test_assert_throws(fn()=>$s->issueCode(1,10,1,1,$replace['fingerprint'],str_repeat('d',32),false),PaidAccessMemberConflict::class);
        $two=$s->issueCode(1,10,1,1,$replace['fingerprint'],str_repeat('d',32),true);test_assert_true($two['code']!==$one['code']);test_assert_same('not_current',$s->receipt(1,10,1,1,str_repeat('c',32))['codeState']);
        $portal=$s->detail(1,10,1,1)['portalKey'];test_assert_same(null,$f->app->paidAccessDownloads()->redeem($portal,$one['code']));test_assert_same(1,$f->app->paidAccessDownloads()->redeem($portal,$two['code']));test_assert_same('not_current',$s->receipt(1,10,1,1,str_repeat('d',32))['codeState']);
        $r=$s->codeReview(1,10,1,1);$s->issueCode(1,10,1,1,$r['fingerprint'],str_repeat('e',32),false);$f->now+=1801;test_assert_same('expired',$s->receipt(1,10,1,1,str_repeat('e',32))['codeState']);
    }finally{$f->close();}},
 'Explicit batch removal and restoration obey saved grant versions and do not renew active access'=>static function():void{
    $f=new PaidAccessMemberWorkspaceFixture();try{$f->create();$f->resources();$s=$f->service();$changes=$f->changes();$r=$s->review(1,10,1,1,$changes);$old=$s->confirm(1,10,1,1,$changes,$r['fingerprint'],str_repeat('1',32),true);
        test_assert_throws(fn()=>$s->review(1,10,1,1,$changes),PaidAccessMemberConflict::class);$revoke=array_map(static fn(array$row):array=>array_merge($row,['action'=>'revoke','days'=>0,'revision'=>1]),$changes);$review=$s->review(1,10,1,1,$revoke);$s->confirm(1,10,1,1,$revoke,$review['fingerprint'],str_repeat('2',32),true);test_assert_count(0,$s->detail(1,10,1,1)['currentPages']);
        $replay=$s->confirm(1,10,1,1,$changes,$r['fingerprint'],str_repeat('1',32),true);test_assert_same(false,$replay['current']);test_assert_same($old['receipt'],$replay['receipt']);test_assert_count(0,$s->detail(1,10,1,1)['currentPages']);
        $restore=array_map(static fn(array$row):array=>array_merge($row,['action'=>'restore','days'=>7,'revision'=>2]),$changes);$review=$s->review(1,10,1,1,$restore);$s->confirm(1,10,1,1,$restore,$review['fingerprint'],str_repeat('3',32),true);test_assert_count(1,$s->detail(1,10,1,1)['currentPages']);
        $member=$s->revokeReview(1,10,1,1);$removed=$s->revokeMember(1,10,1,1,$member['fingerprint'],str_repeat('4',32),true);test_assert_same(false,$s->detail(1,10,1,1)['canChange']);test_assert_same(false,$s->detail(1,10,1,1)['canIssueCode']);test_assert_throws(fn()=>$s->codeReview(1,10,1,1),PaidAccessMemberConflict::class);test_assert_same($removed['receipt'],$s->revokeMember(1,10,1,1,$member['fingerprint'],str_repeat('4',32),true)['receipt']);
    }finally{$f->close();}},
 'Stale publication asset grant member or owner drift refuses the whole selection and retains meaningful choices'=>static function():void{
    foreach(['generation','body','pdf','grant','member','role','hold']as$fault){$f=new PaidAccessMemberWorkspaceFixture();try{$f->create();$f->resources();$s=$f->service();$changes=$f->changes();$r=$s->review(1,10,1,1,$changes);
        if($fault==='generation'){$f->pdo->exec('UPDATE paid_access_private_pages SET generation=2,is_published=0 WHERE id=100');$choice=$s->choices(1,10,1,1,$changes);test_assert_same('access_changed',$choice['selection'][0]['issue']);}
        elseif($fault==='body'){$f->pdo->exec("UPDATE paid_access_private_page_revisions SET body='Different published content' WHERE website_id=20 AND page_id=100 AND revision=1");}
        elseif($fault==='pdf'){$f->pdo->exec("UPDATE paid_access_private_assets SET content=content||'changed' WHERE id=100");}
        elseif($fault==='grant'){$f->app->paidAccessDownloads()->grant(1,10,1,1,100,0);}
        elseif($fault==='member'){$f->app->paidAccessDownloads()->revokeMember(1,10,1,1);}
        elseif($fault==='role'){$f->pdo->exec('DELETE FROM user_roles WHERE user_id=1');}else{$f->pdo->exec('UPDATE services SET parent_hold_service_id=11 WHERE id=10');}
        $before=$f->state();test_assert_throws(fn()=>$s->confirm(1,10,1,1,$changes,$r['fingerprint'],str_repeat('5',32),true),DomainException::class);test_assert_same($before,$f->state());
    }finally{$f->close();}}},
 'Directory chooser and history are bounded literal UTF8 filters retain types and reject malformed broadening'=>static function():void{
    $f=new PaidAccessMemberWorkspaceFixture();try{$f->create('Literal 100% _ 雪');$f->resources();$s=$f->service();for($n=0;$n<23;++$n){$f->create('Member '.$n);}test_assert_count(20,$s->directory(1,10,1)['members']);test_assert_true($s->directory(1,10,1)['nextBefore']!==null);
        test_assert_count(1,$s->directory(1,10,1,['search'=>'100% _ 雪'])['members']);test_assert_count(1,$s->choices(1,10,1,1,[],'100% _')['candidates']);
        foreach([['search'=>['bad']],['state'=>'unknown'],['search'=>"bad\n"]]as$filters){test_assert_throws(fn()=>$s->directory(1,10,1,$filters),InvalidArgumentException::class);}
        $change=$f->changes()[0];test_assert_throws(fn()=>PaidAccessMemberSelection::normalize([$change,$change]),InvalidArgumentException::class);test_assert_throws(fn()=>PaidAccessMemberSelection::normalize([array_merge($change,['kind'=>'builder'])]),InvalidArgumentException::class);
        test_assert_throws(fn()=>$s->choices(1,10,1,1,[],'','bad:cursor'),InvalidArgumentException::class);
        $f->pdo->exec("INSERT INTO roles VALUES(3,'support');INSERT INTO user_roles VALUES(1,3)");test_assert_count(20,$s->directory(1,10,1)['members']);
    }finally{$f->close();}},
 'The no-access directory filters before keyset paging and excludes active grants, removed members, and foreign scope'=>static function():void{
    $f=new PaidAccessMemberWorkspaceFixture();
    try{
        $f->create('Has current grants');$f->resources();$s=$f->service();$changes=$f->changes();
        $review=$s->review(1,10,1,1,$changes);$s->confirm(1,10,1,1,$changes,$review['fingerprint'],str_repeat('d',32),true);
        $f->create('Removed member');
        $f->app->paidAccessDownloads()->revokeMember(1,10,1,2);
        for($n=3;$n<=25;++$n){$f->create('No-grant member '.$n);}
        $before=$f->state();
        $filters=['state'=>'no-access'];
        $first=$s->directory(1,10,1,$filters);
        test_assert_same(range(25,6),array_column($first['members'],'id'));
        test_assert_same(6,$first['nextBefore']);
        $last=$s->directory(1,10,1,$filters,6);
        test_assert_same([5,4,3],array_column($last['members'],'id'));
        test_assert_same(null,$last['nextBefore']);
        test_assert_same([20],array_column($s->directory(1,10,1,$filters+['search'=>'member 20'])['members'],'id'));
        test_assert_same([],$s->directory(1,10,1,$filters+['search'=>'Has current grants'])['members']);
        test_assert_same($before,$f->state());
        test_assert_throws(fn()=>$s->directory(2,10,1,$filters),DomainException::class);
        $f->now+=31*86400;
        $expired=$s->directory(1,10,1,$filters+['search'=>'Has current grants'])['members'];
        test_assert_same([1],array_column($expired,'id'));
        test_assert_same([0],array_column($expired,'currentAccessCount'));
    }finally{$f->close();}
 },
 'Audit ledger begin and commit faults are atomic and uncertain code creation or access replay never repeats effects'=>static function():void{
    foreach(['audit','ledger','begin','before','after']as$fault){$f=new PaidAccessMemberWorkspaceFixture();try{$s=$f->service();$ctx=$s->directory(1,10,1);$before=$f->state();if(in_array($fault,['audit','ledger'],true)){$table=$fault==='audit'?'audit_logs':'paid_access_member_operations';$f->pdo->exec("CREATE TRIGGER reject_member_write BEFORE INSERT ON $table BEGIN SELECT RAISE(ABORT,'Synthetic fault');END");}elseif($fault==='begin'){$f->pdo->beginFault=true;}else{$f->pdo->commitFault=$fault;}
        test_assert_throws(fn()=>$s->createMember(1,10,1,'Atomic',$ctx['siteToken'],str_repeat('6',32)),RuntimeException::class);$f->pdo->beginFault=false;if(in_array($fault,['audit','ledger'],true)){$f->pdo->exec('DROP TRIGGER reject_member_write');}
        if($fault!=='after'){test_assert_same($before,$f->state());}test_assert_same(false,$f->pdo->inTransaction());$saved=$s->createMember(1,10,1,'Atomic',$ctx['siteToken'],str_repeat('6',32));test_assert_count(1,$f->rows('paid_access_members'));test_assert_same(1,$saved['receipt']['memberId']);
    }finally{$f->close();}}
    $f=new PaidAccessMemberWorkspaceFixture();try{$f->create();$s=$f->service();$r=$s->codeReview(1,10,1,1);$f->pdo->commitFault='after';test_assert_throws(fn()=>$s->issueCode(1,10,1,1,$r['fingerprint'],str_repeat('7',32),false),RuntimeException::class);$state=$f->state();$retry=$s->issueCode(1,10,1,1,$r['fingerprint'],str_repeat('7',32),false);test_assert_same(null,$retry['code']);test_assert_same(true,$retry['replayed']);test_assert_same($state,$f->state());
        $f->resources();$changes=$f->changes();$r=$s->review(1,10,1,1,$changes);$before=$f->state();$f->pdo->exec("CREATE TRIGGER reject_late_grant BEFORE INSERT ON paid_access_asset_grants BEGIN SELECT RAISE(ABORT,'Synthetic late grant failure');END");test_assert_throws(fn()=>$s->confirm(1,10,1,1,$changes,$r['fingerprint'],str_repeat('8',32),true),RuntimeException::class);test_assert_same($before,$f->state());
    }finally{$f->close();}},
];
