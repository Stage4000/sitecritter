<?php

declare(strict_types=1);

use App\SupportDesk\{Actor,Desk,Recovery,RecoveryEnrollment,Schema,SupportError};

final class SupportEnrollmentPdo extends PDO
{
    public bool $beginFault=false;
    public ?string $commitFault=null;
    public bool $rollbackFault=false;
    public function beginTransaction():bool{return $this->beginFault?false:parent::beginTransaction();}
    public function commit():bool
    {
        $fault=$this->commitFault;$this->commitFault=null;
        if($fault==='before'){return false;}
        $result=parent::commit();
        if($fault==='after'){throw new RuntimeException('Synthetic unknown enrollment commit.');}
        return $result;
    }
    public function rollBack():bool{return $this->rollbackFault?false:parent::rollBack();}
}

final class SupportEnrollmentFixture
{
    public readonly SupportEnrollmentPdo $db;
    public readonly Desk $desk;
    public readonly RecoveryEnrollment $enrollment;
    public int $now=1700000000;
    public readonly int $created;
    public readonly int $conversation;
    public readonly string $capability;
    public readonly string $original;
    public const SITE='enrollment-site-0001';
    public const CREATION='enrollment-start-0001';
    public function __construct(bool $protected=false)
    {
        $this->db=new SupportEnrollmentPdo('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
        $this->db->exec('CREATE TABLE users(id INTEGER PRIMARY KEY,customer_id BIGINT NULL,is_active INTEGER,password_hash TEXT);INSERT INTO users VALUES(1,1,1,\'unused\')');
        Schema::install($this->db);
        $this->db->exec("INSERT INTO support_workspaces VALUES(1,1,'Synthetic workspace',1,0),(2,2,'Other workspace',1,0);
            INSERT INTO support_members VALUES(1,1,'manager',1);
            INSERT INTO support_sites VALUES(1,1,'enrollment-site-0001','Synthetic site','https://fixture.example',1),(2,2,'enrollment-site-0002','Other site','https://other.example',1);
            INSERT INTO support_workspace_settings VALUES(1,1,7),(2,1,7)");
        $clock=fn():int=>$this->now;$this->desk=new Desk($this->db,$clock);$this->enrollment=new RecoveryEnrollment($this->db,$clock);
        $this->capability=str_repeat('a',64);$this->original=$protected?str_repeat('b',64):'';$this->created=$this->now;
        $this->conversation=$this->start()['id'];
    }
    public function start(?string $proof=null):array{return $this->desk->start(self::SITE,self::CREATION,$this->capability,'Original subject','Original first message',$proof??($this->original===''?'':hash('sha256',$this->original)));}
    public function status():array{return $this->enrollment->status(self::SITE,1,$this->conversation,$this->capability);}
    public function save(string $operation,string $state,string $raw):array{return $this->enrollment->save(self::SITE,1,$this->conversation,$this->capability,$operation,$state,hash('sha256',$raw));}
    public function rows(string $table):array{return $this->db->query('SELECT * FROM '.$table.' ORDER BY 1,2')->fetchAll(PDO::FETCH_ASSOC);}
    public function durable():array{return array_map(fn(string$t):array=>$this->rows($t),['support_conversations','support_messages','support_events','support_requester_keys','support_recovery_enrollments']);}
    public function content():array{return array_map(fn(string$t):array=>$this->rows($t),['support_conversations','support_messages','support_reads']);}
}
function support_enrollment_denied(callable $call,int $status):void
{
    try{$call();}catch(SupportError $error){test_assert_same($status,$error->status);return;}
    throw new RuntimeException('Expected enrollment denial.');
}

return [
    'Existing ticket protection is read-only until explicitly activated with creation-anchored lifetime and stable retry' => static function():void{
        $f=new SupportEnrollmentFixture();$f->now+=600;$before=$f->durable();$status=$f->status();
        test_assert_same($before,$f->durable());test_assert_same('absent',$status['state']);test_assert_same($f->created+7*86400,$status['recovery_expires']);
        test_assert_same(1,preg_match('/^[a-f0-9]{64}$/D',$status['state_token']));test_assert_same(SupportEnrollmentFixture::CREATION,$status['creation_id']);
        $content=$f->content();$proof=str_repeat('c',64);$receipt=$f->save('enroll-operation-0001',$status['state_token'],$proof);
        test_assert_same(['conversation_id'=>$f->conversation,'workspace_id'=>1,'creation_id'=>SupportEnrollmentFixture::CREATION,'access_expires'=>$f->created+86400,'recovery_expires'=>$f->created+7*86400,'action'=>'created'],$receipt);
        test_assert_same($content,$f->content());$stored=$f->durable();$f->now+=25;test_assert_same($receipt,$f->save('enroll-operation-0001',$status['state_token'],$proof));test_assert_same($stored,$f->durable());
        test_assert_same('available',$f->status()['state']);test_assert_count(2,$f->rows('support_events'));test_assert_count(1,$f->rows('support_recovery_enrollments'));
        $serialized=json_encode([$f->status(),$receipt,$f->durable()],JSON_THROW_ON_ERROR);foreach([$f->capability,$proof]as$secret){test_assert_true(!str_contains($serialized,$secret));}
    },
    'Protection replacements retain exact expiry and immutable original first-message proof across every receipt' => static function():void{
        foreach([false,true]as$protected){$f=new SupportEnrollmentFixture($protected);$original=$f->original===''?'':hash('sha256',$f->original);
            $first=$f->status();$a=$f->save('enroll-operation-0001',$first['state_token'],str_repeat('c',64));$afterFirst=$f->durable();
            $f->start();test_assert_same($afterFirst,$f->durable());test_assert_true(Recovery::creationMatches($f->db,$f->conversation,$original));
            support_enrollment_denied(fn()=>$f->start(hash('sha256',str_repeat('c',64))),409);
            $second=$f->status();$f->now+=100;$b=$f->save('enroll-operation-0002',$second['state_token'],str_repeat('d',64));
            test_assert_same('replaced',$b['action']);test_assert_same($a['recovery_expires'],$b['recovery_expires']);test_assert_same($a['access_expires'],$b['access_expires']);
            test_assert_same([$original,$original],array_column($f->rows('support_recovery_enrollments'),'original_creation_proof_hash'));
            test_assert_same(true,Recovery::creationMatches($f->db,$f->conversation,$original));test_assert_same(false,Recovery::creationMatches($f->db,$f->conversation,hash('sha256',str_repeat('d',64))));
            $stored=$f->durable();$f->start();test_assert_same($stored,$f->durable());
            support_enrollment_denied(fn()=>$f->save('enroll-operation-0001',$first['state_token'],str_repeat('c',64)),409);
        }
    },
    'A protected existing ticket can be recovered in another browser without exposing internal notes or extending lifetime' => static function():void{
        $f=new SupportEnrollmentFixture();$state=$f->status();$raw=str_repeat('c',64);$f->save('enroll-operation-0001',$state['state_token'],$raw);
        $f->desk->send(1,$f->conversation,Actor::agent(1),'agent-internal-0001','PRIVATE_INTERNAL_NOTE',true);
        $now=&$f->now;$recovery=new Recovery($f->db,static function()use(&$now):int{return $now;});$f->now+=86401;
        support_enrollment_denied(fn()=>$f->status(),404);$new=str_repeat('d',64);$replacement=str_repeat('e',64);
        $result=$recovery->recover(SupportEnrollmentFixture::SITE,SupportEnrollmentFixture::CREATION,$raw,'saved-code-recover-01',$new,$replacement);
        test_assert_same($f->created+7*86400,$result['recovery_expires']);
        $history=$f->desk->history(1,$f->conversation,Actor::visitor($new));test_assert_count(1,$history['messages']);test_assert_true(!str_contains(json_encode($history),'PRIVATE_INTERNAL_NOTE'));
        support_enrollment_denied(fn()=>$f->desk->history(1,$f->conversation,Actor::visitor($f->capability)),404);
        support_enrollment_denied(fn()=>$f->enrollment->status(SupportEnrollmentFixture::SITE,1,$f->conversation,$f->capability),404);
    },
    'New recovery status refuses foreign and expired browser authority and unavailable factors never yield action tokens' => static function():void{
        $f=new SupportEnrollmentFixture();
        foreach([[SupportEnrollmentFixture::SITE,2,$f->conversation,$f->capability],['enrollment-site-0002',1,$f->conversation,$f->capability],[SupportEnrollmentFixture::SITE,1,$f->conversation,str_repeat('f',64)]]as$args){support_enrollment_denied(fn()=>$f->enrollment->status(...$args),404);}
        foreach(['UPDATE support_sites SET enabled=0 WHERE id=1','UPDATE support_workspaces SET enabled=0 WHERE id=1']as$change){$f->db->exec($change);support_enrollment_denied(fn()=>$f->status(),404);$f->db->exec('UPDATE support_sites SET enabled=1;UPDATE support_workspaces SET enabled=1');}
        foreach([0,31]as$days){$f->db->exec('UPDATE support_workspace_settings SET recovery_days='.$days.' WHERE workspace_id=1');$status=$f->status();test_assert_same('unavailable',$status['state']);test_assert_same(null,$status['state_token']);}
        $f->db->exec('UPDATE support_workspace_settings SET recovery_days=7 WHERE workspace_id=1');$f->now=$f->created+86400;support_enrollment_denied(fn()=>$f->status(),404);
        foreach(['expired','revoked']as$fault){$g=new SupportEnrollmentFixture(true);$old=$g->status();$g->db->exec($fault==='expired'?'UPDATE support_requester_keys SET expires_at='.$g->now:'UPDATE support_requester_keys SET revoked=1');$status=$g->status();test_assert_same('unavailable',$status['state']);test_assert_same(null,$status['state_token']);support_enrollment_denied(fn()=>$g->save('enroll-operation-0001',$old['state_token'],str_repeat('c',64)),409);}
        $f=new SupportEnrollmentFixture();$f->db->exec('UPDATE support_conversations SET created_at=created_at-8*86400');test_assert_same('unavailable',$f->status()['state']);
    },
    'Configuration stale state altered operation and superseding proof cannot overwrite a current recovery code' => static function():void{
        $f=new SupportEnrollmentFixture();$first=$f->status();$proof=str_repeat('c',64);$f->save('enroll-operation-0001',$first['state_token'],$proof);$stored=$f->durable();
        foreach([['enroll-operation-0001',$first['state_token'],str_repeat('d',64)],['enroll-operation-0002',$first['state_token'],str_repeat('d',64)]]as[$operation,$token,$raw]){support_enrollment_denied(fn()=>$f->save($operation,$token,$raw),409);test_assert_same($stored,$f->durable());}
        $current=$f->status();$f->db->exec('UPDATE support_workspace_settings SET version=2,recovery_days=30 WHERE workspace_id=1');
        support_enrollment_denied(fn()=>$f->save('enroll-operation-0001',$first['state_token'],$proof),409);
        support_enrollment_denied(fn()=>$f->save('enroll-operation-0002',$current['state_token'],str_repeat('d',64)),409);
        $fresh=$f->status();test_assert_same($first['recovery_expires'],$fresh['recovery_expires']);$receipt=$f->save('enroll-operation-0002',$fresh['state_token'],str_repeat('d',64));test_assert_same($first['recovery_expires'],$receipt['recovery_expires']);
        $f->db->exec('UPDATE support_requester_keys SET revoked=1');support_enrollment_denied(fn()=>$f->save('enroll-operation-0002',$fresh['state_token'],str_repeat('d',64)),409);
    },
    'Agent messages and ticket status do not invalidate protection selection or let enrollment alter conversation state' => static function():void{
        $f=new SupportEnrollmentFixture();$state=$f->status();$f->desk->send(1,$f->conversation,Actor::agent(1),'agent-public-reply01','A public reply');
        $f->desk->update(1,$f->conversation,Actor::agent(1),2,'pending',1);$before=$f->content();
        $f->save('enroll-operation-0001',$state['state_token'],str_repeat('c',64));test_assert_same($before,$f->content());
        $events=$f->rows('support_events');test_assert_same(3,(int)$events[array_key_last($events)]['version']);test_assert_same('requester-recovery-enrolled',$events[array_key_last($events)]['kind']);
    },
    'Enrollment validates canonical identifiers and rejects reusing a current proof or browser capability as recovery code' => static function():void{
        $f=new SupportEnrollmentFixture(true);$status=$f->status();
        foreach([['short',$status['state_token'],hash('sha256','new')],['enroll-operation-0001','bad',hash('sha256','new')],['enroll-operation-0001',$status['state_token'],str_repeat('A',64)]]as[$operation,$token,$proof]){support_enrollment_denied(fn()=>$f->enrollment->save(SupportEnrollmentFixture::SITE,1,$f->conversation,$f->capability,$operation,$token,$proof),400);}
        foreach([$f->original,$f->capability]as$raw){support_enrollment_denied(fn()=>$f->save('enroll-operation-0001',$status['state_token'],$raw),400);}
        foreach(['https://fixture.example','enrollment-site-0001' . "\n"]as$site){support_enrollment_denied(fn()=>$f->enrollment->status($site,1,$f->conversation,$f->capability),404);}
        test_assert_count(0,$f->rows('support_recovery_enrollments'));
    },
    'Receipt storage absence fails closed and explicit sidecar installation is repeatable without data changes' => static function():void{
        $f=new SupportEnrollmentFixture();$status=$f->status();$before=$f->durable();Schema::install($f->db);test_assert_same($before,$f->durable());
        $f->db->exec('DROP TABLE support_recovery_enrollments');test_assert_throws(fn()=>$f->status(),PDOException::class);
        test_assert_throws(fn()=>$f->save('enroll-operation-0001',$status['state_token'],str_repeat('c',64)),PDOException::class);
        test_assert_same(false,$f->db->inTransaction());test_assert_same(0,(int)$f->db->query('SELECT COUNT(*) FROM support_requester_keys')->fetchColumn());
        test_assert_same(false,$f->db->query("SELECT name FROM sqlite_master WHERE name='support_recovery_enrollments'")->fetchColumn());
    },
    'Key event and receipt failures roll back the entire enrollment without changing ticket content or browser expiry' => static function():void{
        foreach(['support_requester_keys','support_events','support_recovery_enrollments']as$table){$f=new SupportEnrollmentFixture();$status=$f->status();$before=$f->durable();$f->db->exec("CREATE TRIGGER reject_enrollment_write BEFORE INSERT ON $table BEGIN SELECT RAISE(ABORT,'synthetic enrollment failure');END");
            test_assert_throws(fn()=>$f->save('enroll-operation-0001',$status['state_token'],str_repeat('c',64)),PDOException::class);test_assert_same($before,$f->durable());test_assert_same(false,$f->db->inTransaction());
            $f->db->exec('DROP TRIGGER reject_enrollment_write');$f->save('enroll-operation-0001',$status['state_token'],str_repeat('c',64));test_assert_count(1,$f->rows('support_recovery_enrollments'));
        }
        $f=new SupportEnrollmentFixture(true);$state=$f->status();$before=$f->durable();$f->db->exec("CREATE TRIGGER reject_replacement_event BEFORE INSERT ON support_events BEGIN SELECT RAISE(ABORT,'synthetic replacement failure');END");
        test_assert_throws(fn()=>$f->save('enroll-operation-0001',$state['state_token'],str_repeat('c',64)),PDOException::class);test_assert_same($before,$f->durable());
    },
    'Begin and commit uncertainty never acknowledge activation and bound retries avoid duplicate code writes or events' => static function():void{
        foreach(['begin','before','after']as$fault){$f=new SupportEnrollmentFixture();$state=$f->status();$before=$f->durable();if($fault==='begin'){$f->db->beginFault=true;}else{$f->db->commitFault=$fault;}
            test_assert_throws(fn()=>$f->save('enroll-operation-0001',$state['state_token'],str_repeat('c',64)),RuntimeException::class);$f->db->beginFault=false;test_assert_same(false,$f->db->inTransaction());
            if($fault!=='after'){test_assert_same($before,$f->durable());}else{test_assert_count(1,$f->rows('support_recovery_enrollments'));}
            $receipt=$f->save('enroll-operation-0001',$state['state_token'],str_repeat('c',64));$stored=$f->durable();test_assert_same($receipt,$f->save('enroll-operation-0001',$state['state_token'],str_repeat('c',64)));test_assert_same($stored,$f->durable());test_assert_count(2,$f->rows('support_events'));
        }
    },
];
