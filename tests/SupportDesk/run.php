<?php
declare(strict_types=1);
foreach (['SupportError','Actor','Schema','Transaction','Recovery','Desk','DeviceSessions'] as $class) {
    require_once __DIR__.'/../../src/SupportDesk/'.$class.'.php';
}
use App\SupportDesk\{Actor,Schema,Desk,DeviceSessions,SupportError};
$GLOBALS['support_assertions']=0;
function support_check(bool $ok,string $why): void { ++$GLOBALS['support_assertions']; if (!$ok) { throw new RuntimeException($why); } }
function support_denied(callable $f,int $status): void {
    try { $f(); } catch (SupportError $e) { support_check($e->status===$status,$e->getMessage()); return; }
    throw new RuntimeException('Expected denial '.$status);
}
$db=new PDO('sqlite::memory:');$db->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
$db->exec('CREATE TABLE users(id INTEGER PRIMARY KEY,is_active INTEGER NOT NULL,password_hash TEXT NOT NULL DEFAULT \'fixture\')');
$db->exec('INSERT INTO users(id,is_active) VALUES(1,1),(2,1),(3,1),(4,0)');
$db->exec('ALTER TABLE users ADD COLUMN customer_id BIGINT NULL;UPDATE users SET customer_id=CASE id WHEN 2 THEN 2 WHEN 3 THEN NULL ELSE 1 END');
Schema::install($db); Schema::install($db);
$db->exec("INSERT INTO support_workspaces VALUES(1,1,'Client A',1,0),(2,2,'Client B',1,0),(3,NULL,'In house',1,0)");
$db->exec("INSERT INTO support_members VALUES(1,1,'manager',1),(2,2,'agent',1),(3,3,'agent',1),(1,4,'agent',1)");
$db->exec("INSERT INTO support_sites VALUES(1,1,'site-a','A','https://a.example',1),(2,2,'site-b','B','https://b.example',1),(3,3,'in-house','SC','https://sc.example',1)");
$now=1000000;$clock=static function() use (&$now): int {return $now;};$desk=new Desk($db,$clock);
$token=bin2hex(random_bytes(32));$visitor=Actor::visitor($token);$agent=Actor::agent(1);
$c=$desk->start('site-a','creation-id-00001',$token,'Need help','Hello <script>alert(1)</script>');
$id=(int)$c['id'];support_check($c['status']==='open','durable ticket');
support_check($desk->start('site-a','creation-id-00001',$token,'Need help','Hello <script>alert(1)</script>')['id']===$c['id'],'start retry');
support_denied(fn()=>$desk->start('site-a','creation-id-00001',bin2hex(random_bytes(32)),'Need help','Hello'),409);
support_denied(fn()=>$desk->start('site-a','creation-id-00001',$token,'Need help','Different body'),409);
support_check($db->query('SELECT COUNT(*) FROM support_conversations')->fetchColumn()===1,'only one ticket');
support_denied(fn()=>$desk->history(2,$id,Actor::agent(2)),404);
support_denied(fn()=>$desk->history(1,$id,Actor::agent(2)),403);
support_denied(fn()=>$desk->history(1,$id,Actor::agent(3)),403);
support_denied(fn()=>$desk->history(1,$id,Actor::agent(4)),403);
support_denied(fn()=>$desk->history(1,$id,Actor::visitor(bin2hex(random_bytes(32)))),404);
$r=$desk->send(1,$id,$agent,'agent-message-0001','Hi');
$again=$desk->send(1,$id,$agent,'agent-message-0001','Hi');
support_check($again['duplicate'] && $again['message_id']===$r['message_id'],'idempotent send');
support_denied(fn()=>$desk->send(1,$id,$agent,'agent-message-0001','Other'),409);
$desk->send(1,$id,$agent,'internal-note-001','Private note',true);
$h=$desk->history(1,$id,$visitor);support_check(count($h['messages'])===2,'visitor never receives note');
support_check(!str_contains(json_encode($h),'Private note'),'no private text');
support_check(!isset($h['ticket']['assigned_user_id']),'no agent identity');
support_check(count($desk->history(1,$id,$agent)['messages'])===3,'agent notes');
support_denied(fn()=>$desk->send(1,$id,$visitor,'visitor-note-001','Bad',true),403);
$last=$h['cursor'];support_check(count($desk->history(1,$id,$visitor,$last)['messages'])===0,'reconnect cursor');
$version=(int)$desk->history(1,$id,$agent)['ticket']['version'];
support_denied(fn()=>$desk->update(1,$id,$agent,$version-1,'pending',1),409);
support_denied(fn()=>$desk->update(1,$id,$agent,$version,'pending',2),403);
$c=$desk->update(1,$id,$agent,$version,'resolved',1);
support_check($c['status']==='resolved','resolve');
$desk->send(1,$id,$visitor,'visitor-reopen-01','Still need help');
support_check($desk->history(1,$id,$agent)['ticket']['status']==='open','reopen on reply');
$inbox=$desk->inbox(1,$agent);support_check((int)$inbox[0]['unread']===2,'unread visitor messages');
$h=$desk->history(1,$id,$agent);$desk->markRead(1,$id,$agent,$h['cursor']);
support_check((int)$desk->inbox(1,$agent)[0]['unread']===0,'read state');
$desk->markRead(1,$id,$agent,1);
support_check((int)$desk->inbox(1,$agent)[0]['unread']===0,'read cursor monotonic');
support_denied(fn()=>$desk->send(1,$id,$visitor,'bad','hello'),400);
support_denied(fn()=>$desk->send(1,$id,$visitor,'valid-key-000001',str_repeat('x',12001)),400);
support_denied(fn()=>$desk->send(1,$id,$visitor,'valid-key-000002',"\xff"),400);
support_check($desk->history(1,$id,$visitor)['messages'][0]['body']==='Hello <script>alert(1)</script>','stored plain text, UI must escape');
$db->exec('UPDATE support_members SET active=0 WHERE user_id=1');
support_denied(fn()=>$desk->history(1,$id,$agent),403);
$db->exec('UPDATE support_members SET active=1 WHERE user_id=1');
$devices=new DeviceSessions($db,$clock);$device=$devices->issue(1,1);
support_check($devices->authenticate($device,1)===1,'persistent support session');
support_check(!str_contains(json_encode($db->query('SELECT * FROM support_devices')->fetchAll(PDO::FETCH_ASSOC)),explode('.',$device)[1]),'only hashed device secret');
support_denied(fn()=>$devices->authenticate($device,2),401);
$db->exec('UPDATE support_members SET active=0 WHERE user_id=1');
support_denied(fn()=>$devices->authenticate($device,1),403);
$db->exec('UPDATE support_members SET active=1 WHERE user_id=1');
$db->exec("UPDATE users SET password_hash='changed' WHERE id=1");
support_denied(fn()=>$devices->authenticate($device,1),401);
$device=$devices->issue(1,1);
$devices->revoke($device);support_denied(fn()=>$devices->authenticate($device,1),401);
$device=$devices->issue(1,1);$now+=604801;support_denied(fn()=>$devices->authenticate($device,1),401);
support_denied(fn()=>$desk->history(1,$id,$visitor),404);
$now=1000000;$device=$devices->issue(1,1);
for ($i=0;$i<5;++$i) {$now+=500000;$devices->authenticate($device,1);}
$now=1000000+2592001;support_denied(fn()=>$devices->authenticate($device,1),401);
$db->exec('UPDATE support_workspaces SET enabled=0 WHERE id=1');
support_denied(fn()=>$devices->issue(1,1),403);
support_denied(fn()=>$desk->history(1,$id,$agent),404);
echo "PASS: ".$GLOBALS['support_assertions']." support security/lifecycle assertions\n";
