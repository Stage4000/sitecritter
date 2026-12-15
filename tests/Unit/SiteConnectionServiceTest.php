<?php
declare(strict_types=1);

use App\Services\SiteConnectionAccessDenied;
use App\Services\SiteConnectionConflict;
use App\Services\SiteConnectionNotFound;
use App\Services\SiteConnectionRateLimited;
use App\Services\SiteConnectionUnavailable;
use App\Services\SiteConnectionValidation;
use Tests\Support\SiteConnectionFixture;

require_once dirname(__DIR__).'/Support/SiteConnectionFixture.php';

$savedState=static function(SiteConnectionFixture $f):array {
    $out=[];foreach(['domains','services','certificates','jobs'] as $table) {$out[$table]=hash('sha256',json_encode($f->rows($table),JSON_THROW_ON_ERROR));}return $out;
};
$checkInput=static function(SiteConnectionFixture $f,string $key):array {
    $w=$f->workspace();return [1,10,1,$w['revision'],$w['targetBinding'],$w['challenge']['id'],$key];
};

return [
    'Connection checks use real SQL without Builder and keep proof only in authenticated download' => static function() use($savedState):void {
        $f=new SiteConnectionFixture();
        try {
            $before=$savedState($f);$w=$f->workspace();
            test_assert_same(null,$w['website']);test_assert_same('challenge_required',$w['blockedReason']);
            test_assert_same([], $f->rows('site_connection_heads'));test_assert_same(0,$f->observer->calls);
            $receipt=$f->prepare();$w=$f->workspace();
            test_assert_true($w['canCheck']);test_assert_same(1,$w['revision']);
            $file=$f->service()->download(1,10,1,$receipt['challengeId']);
            test_assert_same('sitecritter-connection-'.$receipt['challengeId'].'.txt',$file['filename']);
            test_assert_true(preg_match('/\ASiteCritter connection check v1\n[a-f0-9]{64}\n\z/D',$file['bytes'])===1);
            $proof=explode("\n",$file['bytes'])[1];
            foreach([$w,$f->rows('audit_logs'),$f->rows('site_connection_operations')] as $projection) {test_assert_true(!str_contains(json_encode($projection,JSON_THROW_ON_ERROR),$proof));}
            $f->observer->callback=static function(string $host,string $id,string $bytes) use($f,$file,$receipt):void {
                test_assert_true(!$f->pdo->inTransaction());test_assert_same('example.com',$host);test_assert_same($receipt['challengeId'],$id);test_assert_same($file['bytes'],$bytes);
                test_assert_same('checking',$f->rows('site_connection_operations')[1]['state']);
                $saved=$f->rows('site_connection_heads')[0];
                test_assert_same($saved['hostname'],$host);
                test_assert_same($saved['challenge_id'],$id);
            };
            $checked=$f->check();test_assert_same('completed',$checked['state']);test_assert_same(1,$f->observer->calls);
            $w=$f->workspace();test_assert_same('passed',$w['latest']['state']);test_assert_same('2030-04-10T10:00:00Z',$w['latest']['dns']['observedAt']);
            test_assert_same($before,$savedState($f));
            test_assert_true(!str_contains(json_encode([$w,$f->rows('audit_logs'),$f->rows('site_connection_operations')],JSON_THROW_ON_ERROR),$proof));
        } finally {$f->close();}
    },
    'A visit shortcut uses only the current fresh passing observation and never runs another probe' => static function() use($savedState):void {
        $f=new SiteConnectionFixture();
        try {
            $before=$savedState($f);
            test_assert_same(null,$f->workspace()['openAddress']);
            $f->prepare(); $f->check();
            test_assert_same('https://example.com/',$f->workspace()['openAddress']);
            $f->advance(901);
            test_assert_same(null,$f->workspace()['openAddress']);
            $f->observer->result['tlsExpiresAt']=$f->now->modify('+60 seconds')->format('Y-m-d\TH:i:s\Z');
            $f->check();
            test_assert_same('https://example.com/',$f->workspace()['openAddress']);
            $f->advance(60);
            test_assert_same(null,$f->workspace()['openAddress']);
            test_assert_same($before,$savedState($f));
            $f->pdo->exec("UPDATE domains SET domain_name='other.example.com' WHERE id=30");
            test_assert_same(null,$f->workspace()['openAddress']);
            test_assert_same(2,$f->observer->calls);
        } finally {$f->close();}
    },
    'Durable connection receipts reject key drift and never replay network or retired proof' => static function() use($checkInput):void {
        $f=new SiteConnectionFixture();
        try {
            $initial=$f->workspace();$key=str_repeat('a',32);
            $prepare=[1,10,1,0,$initial['targetBinding'],$key];$first=$f->service()->prepare(...$prepare);
            test_assert_true($f->service()->prepare(...$prepare)['replayed']);
            $input=$checkInput($f,str_repeat('b',32));$f->service()->check(...$input);$count=count($f->rows('audit_logs'));
            test_assert_true($f->service()->check(...$input)['replayed']);test_assert_same(1,$f->observer->calls);test_assert_same($count,count($f->rows('audit_logs')));
            test_assert_throws(fn()=>$f->service()->check(...[...array_slice($input,0,3),0,...array_slice($input,4)]),SiteConnectionConflict::class);
            $w=$f->workspace();$new=$f->service()->prepare(1,10,1,$w['revision'],$w['targetBinding'],str_repeat('c',32),true,true);
            $replay=$f->service()->prepare(...$prepare);test_assert_true($replay['replayed']);test_assert_true(!$replay['current']);
            test_assert_same($new['challengeId'],$f->workspace()['challenge']['id']);
            test_assert_throws(fn()=>$f->service()->download(1,10,1,$first['challengeId']),SiteConnectionConflict::class);
            test_assert_same(null,$f->workspace()['latest']);test_assert_true(!$f->workspace()['history'][0]['matchesCurrentTarget']);
        } finally {$f->close();}
    },
    'Connection request cooldown and customer hourly limits survive proof replacement' => static function():void {
        $f=new SiteConnectionFixture();
        try {
            $f->prepare();$f->check();test_assert_same('cooldown',$f->workspace()['blockedReason']);
            $w=$f->workspace();$f->service()->prepare(1,10,1,$w['revision'],$w['targetBinding'],bin2hex(random_bytes(16)),true,true);
            test_assert_throws(fn()=>$f->check(),SiteConnectionRateLimited::class);
            for($i=1;$i<10;++$i) {$f->advance(60);$f->check();}
            $f->advance(60);test_assert_same('rate_limit',$f->workspace()['blockedReason']);
            test_assert_throws(fn()=>$f->check(),SiteConnectionRateLimited::class);test_assert_same(10,$f->observer->calls);
            $f->advance(3001); // First request leaves the rolling hour, proof remains valid until explicitly expired below.
            test_assert_same('challenge_expired',$f->workspace()['blockedReason']);
        } finally {$f->close();}
    },
    'Saved target ambiguity and held service permit scoped history but never an observation' => static function():void {
        foreach([
            ['UPDATE domains SET is_primary=0 WHERE id=30','missing_domain'],
            ["INSERT INTO domains VALUES(33,1,10,'second.example.com',1,'pending_dns','private')",'ambiguous_domain'],
            ['UPDATE domains SET customer_id=2 WHERE id=30','ambiguous_domain'],
            ["UPDATE domains SET domain_name='https://127.0.0.1/private' WHERE id=30",'invalid_domain'],
            ["UPDATE services SET status='suspended' WHERE id=10",'service_inactive'],
            ['UPDATE services SET parent_hold_service_id=11 WHERE id=10','service_held'],
            ["UPDATE services SET suspension_reason='INTERNAL_HOLD_FIXTURE' WHERE id=10",'service_held'],
        ] as [$sql,$blocked]) {
            $f=new SiteConnectionFixture();
            try {
                $f->prepare();$f->check();$f->pdo->exec($sql);$w=$f->workspace();
                test_assert_same($blocked,$w['blockedReason']);test_assert_true(!$w['canPrepare']&&!$w['canCheck']);test_assert_count(1,$w['history']);
                test_assert_true(!str_contains(json_encode($w,JSON_THROW_ON_ERROR),'INTERNAL_HOLD_FIXTURE'));
                test_assert_throws(fn()=>$f->service()->prepare(1,10,1,$w['revision'],$w['targetBinding'],bin2hex(random_bytes(16))),SiteConnectionConflict::class);
                test_assert_same(1,$f->observer->calls);
            } finally {$f->close();}
        }
    },
    'Current connection authority rejects inactive foreign elevated and switched identities' => static function():void {
        $f=new SiteConnectionFixture();
        try {
            foreach([3,4,5] as $actor) {test_assert_throws(fn()=>$f->service()->workspace(1,10,$actor),SiteConnectionAccessDenied::class);}
            test_assert_throws(fn()=>$f->service()->workspace(2,10,2),SiteConnectionNotFound::class);
            foreach(['admin_customer_preview','customer_support_session'] as $key) {
                $_SESSION[$key]=[];test_assert_throws(fn()=>$f->workspace(),SiteConnectionAccessDenied::class);unset($_SESSION[$key]);
            }
            $f->prepare();$f->check();
            $f->pdo->exec('UPDATE services SET customer_id=2 WHERE id=10;UPDATE domains SET customer_id=2 WHERE id=30');
            test_assert_throws(fn()=>$f->workspace(),SiteConnectionNotFound::class);
            $foreign=$f->service()->workspace(2,10,2);test_assert_same(null,$foreign['challenge']);test_assert_same([],$foreign['history']);
            $f->service()->prepare(2,10,2,$foreign['revision'],$foreign['targetBinding'],bin2hex(random_bytes(16)));
            test_assert_same(2,(int)$f->rows('site_connection_heads')[0]['customer_id']);
        } finally {$f->close();}
    },
    'Mid-observation ownership primary hold and reset drift discard late results' => static function() use($checkInput):void {
        foreach(['actor','primary','hold','reset'] as $mode) {
            $f=new SiteConnectionFixture();
            try {
                $f->prepare();$input=$checkInput($f,bin2hex(random_bytes(16)));
                $f->observer->callback=static function() use($f,$mode):void {
                    test_assert_true(!$f->pdo->inTransaction());
                    if($mode==='actor') {$f->pdo->exec('UPDATE users SET is_active=0 WHERE id=1');}
                    elseif($mode==='primary') {$f->pdo->exec("UPDATE domains SET domain_name='changed.example.com' WHERE id=30");}
                    elseif($mode==='hold') {$f->pdo->exec('UPDATE services SET parent_hold_service_id=11 WHERE id=10');}
                    else {$w=$f->workspace();$f->service()->prepare(1,10,1,$w['revision'],$w['targetBinding'],bin2hex(random_bytes(16)),true,true);}
                };
                test_assert_throws(fn()=>$f->service()->check(...$input),$mode==='actor'?SiteConnectionAccessDenied::class:SiteConnectionConflict::class);
                test_assert_same(1,$f->observer->calls);
                foreach($f->rows('site_connection_operations') as $row) {test_assert_same(null,$row['observation_json']);}
                if($mode==='actor') {$f->pdo->exec('UPDATE users SET is_active=1 WHERE id=1');}
                $w=$f->workspace();test_assert_same(null,$w['latest']);test_assert_count(1,$w['history']);
                test_assert_same($mode==='reset'?'superseded':'checking',$w['history'][0]['state']);
                test_assert_same(null,$w['history'][0]['dns']['observedAt']);
            } finally {$f->close();}
        }
    },
    'Unconfirmed connection commits never cause automatic observation replay' => static function() use($checkInput):void {
        foreach(['admission-after','preflight-after','final-before','final-after'] as $fault) {
            $f=new SiteConnectionFixture();
            try {
                $f->prepare();$input=$checkInput($f,bin2hex(random_bytes(16)));
                $pdo=$f->pdo;$pdo->commitFault=str_ends_with($fault,'before')?'before':'after';
                $pdo->commitFaultAt=$pdo->commitCalls+match($fault) {'admission-after'=>1,'preflight-after'=>2,default=>3};
                test_assert_throws(fn()=>$f->service()->check(...$input),SiteConnectionUnavailable::class);
                $calls=$f->observer->calls;test_assert_same(str_starts_with($fault,'final')?1:0,$calls);
                $receipt=$f->service()->check(...$input);test_assert_true($receipt['replayed']);test_assert_same($calls,$f->observer->calls);
                $f->advance(21);$w=$f->workspace();
                test_assert_same($fault==='final-after'?'passed':'uncertain',$w['history'][0]['state']);
                if($fault!=='final-after') {
                    $f->advance(40);$f->check();test_assert_same($calls+1,$f->observer->calls);
                    test_assert_same('superseded',$f->workspace()['history'][1]['state']);
                }
            } finally {$f->close();}
        }
    },
    'Connection proof expiry malformed receipts and corrupted heads refuse safely without transport' => static function():void {
        foreach(['proof','id','binding','hostname','time'] as $corruption) {
            $f=new SiteConnectionFixture();
            try {
                $f->prepare();$sql=match($corruption) {
                    'proof'=>"challenge_proof='private bad proof'",'id'=>"challenge_id='INVALID'",'binding'=>"target_binding='INVALID'",
                    'hostname'=>"hostname='secret.example.com'",'time'=>"expires_at='2030-99-99 00:00:00'"};
                $f->pdo->exec('UPDATE site_connection_heads SET '.$sql);
                test_assert_throws(fn()=>$f->workspace(),SiteConnectionUnavailable::class);test_assert_same(0,$f->observer->calls);
            } finally {$f->close();}
        }
        $f=new SiteConnectionFixture();
        try {
            $f->prepare();$w=$f->workspace();$f->advance(3600);
            test_assert_same('challenge_expired',$f->workspace()['blockedReason']);
            test_assert_throws(fn()=>$f->service()->download(1,10,1,$w['challenge']['id']),SiteConnectionConflict::class);
            test_assert_throws(fn()=>$f->check(),SiteConnectionConflict::class);
            test_assert_throws(fn()=>$f->service()->prepare(1,10,1,-1,$w['targetBinding'],str_repeat('a',32)),SiteConnectionValidation::class);
            $f->prepare();test_assert_true($f->workspace()['canCheck']);
        } finally {$f->close();}
    },
    'Connection comparison uses only the two saved results for this exact target and file' => static function (): void {
        $f=new SiteConnectionFixture();
        try {
            $f->prepare();$f->observer->mode('mismatch');$earlier=$f->check();
            test_assert_same(null,$f->workspace()['comparison']);
            $f->advance(61);$f->observer->mode('passed');$later=$f->check();
            $before=$f->rows('site_connection_operations');
            $comparison=$f->workspace()['comparison'];
            test_assert_same($earlier['id'],$comparison['previousId']);
            test_assert_same(['content'=>['from'=>'failed','to'=>'passed']],$comparison['changes']);
            test_assert_same($before,$f->rows('site_connection_operations'));
            test_assert_same(2,$f->observer->calls);
            $f->advance(61);$f->check();
            test_assert_same([],$f->workspace()['comparison']['changes']);
            $w=$f->workspace();
            $f->service()->prepare(1,10,1,$w['revision'],$w['targetBinding'],str_repeat('9',32),true,true);
            test_assert_same(null,$f->workspace()['comparison']);
            $f->advance(61);$f->check();
            test_assert_same(null,$f->workspace()['comparison']);
        } finally {$f->close();}
    },
    'Connection comparison reports certificate expiry changes only with two validated dates' => static function (): void {
        $f=new SiteConnectionFixture();
        try {
            $f->prepare(); $f->observer->mode('passed');
            $f->observer->result['tlsExpiresAt']='2027-01-01T12:34:56Z'; $old=$f->check()['id'];
            $f->advance(61); $f->check();
            test_assert_same(null,$f->workspace()['comparison']['certificateExpiryChange']);
            $f->advance(61); $f->observer->result['tlsExpiresAt']='2027-02-01T12:34:56Z'; $latest=$f->check()['id'];
            $change=['from'=>'2027-01-01T12:34:56Z','to'=>'2027-02-01T12:34:56Z'];
            test_assert_same([],$f->workspace()['comparison']['changes']);
            test_assert_same($change,$f->workspace()['comparison']['certificateExpiryChange']);
            test_assert_same($change,$f->service()->selectedComparison(1,10,1,$latest,$old)['certificateExpiryChange']);
            $f->advance(61); $f->observer->mode('passed'); $f->check();
            test_assert_same(null,$f->workspace()['comparison']['certificateExpiryChange']);
            test_assert_same(4,$f->observer->calls);
        } finally {$f->close();}
    },
    'A selected comparison accepts only an older completed check for the same owner, address and verification file' => static function (): void {
        $f=new SiteConnectionFixture();
        try {
            $f->prepare(); $f->observer->mode('mismatch'); $earlier=$f->check()['id'];
            $f->advance(61); $f->observer->mode('passed'); $f->check();
            $f->advance(61); $latest=$f->check()['id'];
            test_assert_same([],$f->workspace()['comparison']['changes']);
            $before=$f->rows('site_connection_operations');
            $comparison=$f->service()->selectedComparison(1,10,1,$latest,$earlier);
            test_assert_same($earlier,$comparison['previousId']);
            test_assert_same(['content'=>['from'=>'failed','to'=>'passed']],$comparison['changes']);
            test_assert_throws(fn()=>$f->service()->selectedComparison(1,10,1,$latest,$latest),\App\Services\SiteConnectionNotFound::class);
            test_assert_throws(fn()=>$f->service()->selectedComparison(1,10,1,$latest,1),\App\Services\SiteConnectionNotFound::class);
            test_assert_same($before,$f->rows('site_connection_operations'));
            test_assert_same(3,$f->observer->calls);
            test_assert_throws(fn()=>$f->service()->selectedComparison(2,10,2,$latest,$earlier),\App\Services\SiteConnectionNotFound::class);
            $f->pdo->exec('UPDATE services SET parent_hold_service_id=11 WHERE id=10');
            test_assert_throws(fn()=>$f->service()->selectedComparison(1,10,1,$latest,$earlier),\App\Services\SiteConnectionNotFound::class);
            $f->pdo->exec('UPDATE services SET parent_hold_service_id=NULL WHERE id=10');
            $w=$f->workspace();
            $f->service()->prepare(1,10,1,$w['revision'],$w['targetBinding'],str_repeat('9',32),true,true);
            $f->advance(61); $newest=$f->check()['id'];
            test_assert_throws(fn()=>$f->service()->selectedComparison(1,10,1,$newest,$earlier),\App\Services\SiteConnectionNotFound::class);
        } finally {$f->close();}
    },
    'Connection history preserves failed reasons and bounded keyset pages without raw transport data' => static function():void {
        $f=new SiteConnectionFixture();
        try {
            $f->prepare();$f->observer->mode('mismatch');$f->check();$f->advance(901);
            $w=$f->workspace();test_assert_true($w['latest']['isStale']);test_assert_same('failed',$w['latest']['state']);test_assert_same('challenge_mismatch',$w['latest']['content']['reason']);
            $f->observer->result=['dns'=>['state'=>'failed','reason'=>'no_addresses'],'tls'=>['state'=>'not_checked','reason'=>'dns_not_passed'],
                'content'=>['state'=>'not_checked','reason'=>'dns_not_passed'],'addressCount'=>0,'httpStatus'=>null];
            $f->check();test_assert_same(null,$f->workspace()['latest']['tls']['observedAt']);
            $f->advance(60);$f->observer->result['secret']='PRIVATE_REMOTE_BYTES';$f->check();
            test_assert_same('unavailable',$f->workspace()['latest']['state']);
            test_assert_true(!str_contains(json_encode([$f->rows('site_connection_operations'),$f->rows('audit_logs')],JSON_THROW_ON_ERROR),'PRIVATE_REMOTE_BYTES'));
            $f->pdo->exec("INSERT INTO site_connection_operations(service_id,customer_id,actor_user_id,operation,request_key,request_fingerprint,expected_revision,result_revision,target_binding,domain_id,hostname,challenge_id,challenge_version,state,requested_at) SELECT service_id,customer_id,actor_user_id,operation,'ffffffffffffffffffffffffffffffff',request_fingerprint,expected_revision,result_revision,target_binding,domain_id,hostname,challenge_id,challenge_version,'superseded',requested_at FROM site_connection_operations WHERE operation='check' LIMIT 1");
            $w=$f->workspace();test_assert_same('superseded',$w['history'][0]['state']);
            test_assert_true($f->service()->workspace(1,10,1,$w['history'][0]['id'])['history'][0]['id']<$w['history'][0]['id']);
            $insert=$f->pdo->prepare("INSERT INTO site_connection_operations(service_id,customer_id,actor_user_id,operation,request_key,request_fingerprint,expected_revision,result_revision,target_binding,domain_id,hostname,challenge_id,challenge_version,state,requested_at) SELECT service_id,customer_id,actor_user_id,operation,?,request_fingerprint,expected_revision,result_revision,target_binding,domain_id,hostname,challenge_id,challenge_version,'superseded',requested_at FROM site_connection_operations WHERE operation='check' LIMIT 1");
            for($i=0;$i<24;++$i) {$insert->execute([str_pad(dechex($i),32,'0',STR_PAD_LEFT)]);}
            $page=$f->workspace();test_assert_count(20,$page['history']);test_assert_same($page['history'][19]['id'],$page['nextBefore']);
            $older=$f->service()->workspace(1,10,1,$page['nextBefore']);test_assert_count(8,$older['history']);test_assert_same(null,$older['nextBefore']);
            test_assert_same([],array_values(array_intersect(array_column($page['history'],'id'),array_column($older['history'],'id'))));
        } finally {$f->close();}
    },
    'Current connection history scopes the exact file and target before paging without writing or probing' => static function():void {
        $f=new SiteConnectionFixture();
        try {
            test_assert_same([], $f->service()->workspace(1,10,1,currentHistory:true)['history']);
            $f->prepare();
            $old=$f->check();
            $w=$f->workspace();
            $f->service()->prepare(1,10,1,$w['revision'],$w['targetBinding'],str_repeat('c',32),true,true);
            test_assert_same([], $f->service()->workspace(1,10,1,currentHistory:true)['history']);
            $f->advance(61);
            $new=$f->check();
            $insert=$f->pdo->prepare("INSERT INTO site_connection_operations(service_id,customer_id,actor_user_id,operation,request_key,request_fingerprint,expected_revision,result_revision,target_binding,domain_id,hostname,challenge_id,challenge_version,state,requested_at)
                SELECT service_id,customer_id,actor_user_id,operation,?,request_fingerprint,expected_revision,result_revision,target_binding,domain_id,?,challenge_id,challenge_version,'superseded',requested_at FROM site_connection_operations WHERE id=?");
            for($copy=0;$copy<23;$copy++) {$insert->execute([str_pad(dechex($copy),32,'0',STR_PAD_LEFT),'example.com',$new['id']]);}
            $insert->execute([str_repeat('d',32),'other.example.com',$new['id']]);
            $before=$f->rows('site_connection_operations');
            $page=$f->service()->workspace(1,10,1,currentHistory:true);
            test_assert_count(20,$page['history']);
            $older=$f->service()->workspace(1,10,1,$page['nextBefore'],true);
            test_assert_count(4,$older['history']);
            test_assert_same(null,$older['nextBefore']);
            test_assert_same($new['id'],$older['history'][3]['id']);
            test_assert_same([],array_values(array_intersect(array_column($page['history'],'id'),array_column($older['history'],'id'))));
            test_assert_true(!in_array($old['id'],array_column($older['history'],'id'),true));
            test_assert_same($before,$f->rows('site_connection_operations'));
            test_assert_same(2,$f->observer->calls);
            $f->pdo->exec("UPDATE domains SET domain_name='changed.example.com' WHERE id=30");
            test_assert_same([], $f->service()->workspace(1,10,1,currentHistory:true)['history']);
            test_assert_count(20,$f->workspace()['history']);
        } finally {$f->close();}
    },
    'Connection audit and begin commit rollback failures preserve atomic preparation and safe records' => static function():void {
        foreach(['begin','before','after','audit'] as $fault) {
            $f=new SiteConnectionFixture();
            try {
                $w=$f->workspace();$args=[1,10,1,0,$w['targetBinding'],str_repeat('a',32)];
                if($fault==='begin') {$f->pdo->beginFault=true;}
                elseif($fault==='audit') {$f->pdo->exec("CREATE TRIGGER reject_connection_audit BEFORE INSERT ON audit_logs BEGIN SELECT RAISE(ABORT,'PRIVATE_INJECTED_EXCEPTION'); END");}
                else {$f->pdo->commitFault=$fault;}
                test_assert_throws(fn()=>$f->service()->prepare(...$args),SiteConnectionUnavailable::class);
                test_assert_same($fault==='after'?1:0,count($f->rows('site_connection_heads')));
                test_assert_same($fault==='after'?1:0,count($f->rows('site_connection_operations')));
                test_assert_same(0,$f->observer->calls);
                if($fault==='after') {test_assert_true($f->service()->prepare(...$args)['replayed']);}
            } finally {$f->close();}
        }
    },
];
