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
$activity=$desk->unreadActivity(1,$agent);
support_check(count($activity['items'])===1 && !$activity['has_more'],'one durable visitor event after retried creation');
support_check((int)$activity['items'][0]['conversation_id']===$id && !isset($activity['items'][0]['body']),'activity has a ticket reference but no message body');
support_check($desk->assignmentActivity(1,$agent)['items']===[],'a new unassigned ticket is not a saved assignment');
support_denied(fn()=>$desk->assignmentActivity(1,$visitor),403);
support_denied(fn()=>$desk->assignmentActivity(2,$agent),403);
support_denied(fn()=>$desk->assignmentActivity(1,Actor::agent(2)),403);
support_denied(fn()=>$desk->unreadActivity(1,$visitor),403);
support_denied(fn()=>$desk->unreadActivity(2,$agent),403);
support_denied(fn()=>$desk->unreadActivity(1,Actor::agent(2)),403);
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
support_check((int)$desk->inbox(1,$agent)[0]['last_visitor_message_id']===(int)$activity['items'][0]['message_id'],'inbox visitor position excludes newer agent replies and notes');
$beforeTranscript=$desk->history(1,$id,$agent);
$beforeReads=$db->query('SELECT COUNT(*) FROM support_reads')->fetchColumn();
$doc=$desk->publicTranscript(1,$id,$agent);
support_check($doc['ticket_id']===$id && $doc['format']==='text','transcript identifies only the requested ticket');
support_check(str_contains($doc['transcript'],'Subject: Need help'),'transcript includes the saved subject');
support_check(str_contains($doc['transcript'],'Hello <script>alert(1)</script>') && str_contains($doc['transcript'],"Support\nHi"),'transcript includes public messages in plain text');
support_check(strpos($doc['transcript'],'Hello <script>')<strpos($doc['transcript'],"Support\nHi"),'transcript preserves message order');
support_check(!str_contains($doc['transcript'],'Private note') && !str_contains($doc['transcript'],$token),'transcript omits notes and requester capability');
support_check($beforeTranscript===$desk->history(1,$id,$agent) && $beforeReads===$db->query('SELECT COUNT(*) FROM support_reads')->fetchColumn(),'transcript creates no changes or read receipts');
support_denied(fn()=>$desk->publicTranscript(1,$id,$visitor),403);
support_denied(fn()=>$desk->publicTranscript(2,$id,Actor::agent(2)),404);
support_denied(fn()=>$desk->publicTranscript(1,$id,Actor::agent(2)),403);
support_denied(fn()=>$desk->publicTranscript(1,$id,Actor::agent(3)),403);
$db->exec('UPDATE support_members SET active=0 WHERE user_id=1');
support_denied(fn()=>$desk->publicTranscript(1,$id,$agent),403);
$db->exec('UPDATE support_members SET active=1 WHERE user_id=1');

support_denied(fn()=>$desk->send(1,$id,$visitor,'visitor-note-001','Bad',true),403);
$last=$h['cursor'];support_check(count($desk->history(1,$id,$visitor,$last)['messages'])===0,'reconnect cursor');
$version=(int)$desk->history(1,$id,$agent)['ticket']['version'];
support_denied(fn()=>$desk->update(1,$id,$agent,$version-1,'pending',1),409);
support_denied(fn()=>$desk->update(1,$id,$agent,$version,'pending',2),403);
$c=$desk->update(1,$id,$agent,$version,'resolved',1);
support_check($c['status']==='resolved','resolve');
$assignments=$desk->assignmentActivity(1,$agent);
support_check(count($assignments['items'])===1 && !$assignments['has_more'],'saved assignment appears outside the queue filter');
support_check((int)$assignments['items'][0]['conversation_id']===$id && $assignments['items'][0]['subject']==='Need help'
    && !isset($assignments['items'][0]['body']),'assignment activity includes only a scoped ticket reference');
$beforeAssignment=$desk->history(1,$id,$agent)['ticket'];
$db->exec("CREATE TRIGGER reject_assignment_event BEFORE INSERT ON support_assignment_events BEGIN SELECT RAISE(FAIL,'synthetic assignment failure'); END");
try { $desk->update(1,$id,$agent,(int)$beforeAssignment['version'],'resolved',null); throw new RuntimeException('Expected assignment write failure.'); }
catch (PDOException) { support_check($desk->history(1,$id,$agent)['ticket']===$beforeAssignment,'failed assignment event rolls back the ticket change'); }
$db->exec('DROP TRIGGER reject_assignment_event');
$c=$desk->update(1,$id,$agent,(int)$beforeAssignment['version'],'resolved',null);
support_check($desk->assignmentActivity(1,$agent)['items']===[],'unassignment removes a stale agent activity link');
$c=$desk->update(1,$id,$agent,(int)$c['version'],'resolved',1);
support_check(count($desk->assignmentActivity(1,$agent)['items'])===1,'reassignment shows only the latest assignment for a ticket');
$c=$desk->update(1,$id,$agent,(int)$c['version'],'resolved',1);
support_check(count($desk->assignmentActivity(1,$agent)['items'])===1,'status-only save does not duplicate assignment activity');
$desk->send(1,$id,$visitor,'visitor-reopen-01','Still need help');
support_check($desk->history(1,$id,$agent)['ticket']['status']==='open','reopen on reply');
support_check(count($desk->unreadActivity(1,$agent)['items'])===2,'visitor reply is a second unread event; agent notes and replies are excluded');
$inbox=$desk->inbox(1,$agent);support_check((int)$inbox[0]['unread']===2,'unread visitor messages');
$h=$desk->history(1,$id,$agent);$desk->markRead(1,$id,$agent,$h['cursor']);
support_check((int)$desk->inbox(1,$agent)[0]['unread']===0,'read state');
support_check((int)$desk->inbox(1,$agent)[0]['last_visitor_message_id']===$h['cursor'],'a read leaves the latest visitor position available to the agent');
support_check($desk->unreadActivity(1,$agent)['items']===[],'opening and reading a ticket clears its activity without another acknowledgement');
$desk->markRead(1,$id,$agent,1);
support_check((int)$desk->inbox(1,$agent)[0]['unread']===0,'read cursor monotonic');
support_denied(fn()=>$desk->send(1,$id,$visitor,'bad','hello'),400);
support_denied(fn()=>$desk->send(1,$id,$visitor,'valid-key-000001',str_repeat('x',12001)),400);
support_denied(fn()=>$desk->send(1,$id,$visitor,'valid-key-000002',"\xff"),400);
support_check($desk->history(1,$id,$visitor)['messages'][0]['body']==='Hello <script>alert(1)</script>','stored plain text, UI must escape');
// Subject search is applied before the cursor limit and never broadens workspace access.
for($i=0;$i<121;$i++){$desk->start('site-a','search-ticket-'.sprintf('%05d',$i),bin2hex(random_bytes(32)),'Findable subject '.$i,'Search fixture');}
$desk->start('site-a','search-literal-001',bin2hex(random_bytes(32)),'Invoice 100% _done!','Literal wildcard fixture');
$desk->start('site-b','search-other-tenant',bin2hex(random_bytes(32)),'Findable subject foreign','Foreign fixture');
$found=$desk->inbox(1,$agent,PHP_INT_MAX,'','findable subject');
support_check(count($desk->unreadActivity(1,$agent)['items'])===6 && $desk->unreadActivity(1,$agent)['has_more'],'activity spans older queue pages without inflating a total');
support_check(count($desk->unreadActivity(2,Actor::agent(2))['items'])===1,'another tenant sees only its own activity');
support_check(count($found)===100,'search first page limit');
$next=$desk->inbox(1,$agent,(int)$found[99]['id'],'','findable subject');
support_check(count($next)===21,'search older page keeps the subject filter');
support_check(count(array_unique(array_merge(array_column($found,'id'),array_column($next,'id'))))===121,'search pages neither duplicate nor miss matches');
support_check(count($desk->inbox(1,$agent,PHP_INT_MAX,'','100% _done!'))===1,'search wildcard characters are literal');
support_check(count($desk->inbox(1,$agent,PHP_INT_MAX,'',"' OR 1=1 --"))===0,'search values are bound SQL parameters');
support_check(count($desk->inbox(1,$agent,PHP_INT_MAX,'','unmatched subject'))===0,'search does not fall back to all tickets');
support_check(count($desk->inbox(1,$agent,PHP_INT_MAX,'','   '))===100,'blank search retains the normal inbox');
support_denied(fn()=>$desk->inbox(1,$agent,PHP_INT_MAX,'',str_repeat('x',161)),400);
support_denied(fn()=>$desk->inbox(1,$agent,PHP_INT_MAX,'',"\xff"),400);
support_denied(fn()=>$desk->inbox(1,Actor::agent(2),PHP_INT_MAX,'',str_repeat('x',161)),403);
support_denied(fn()=>$desk->inbox(1,$visitor,PHP_INT_MAX,'','Findable'),403);
support_denied(fn()=>$desk->inbox(2,$agent,PHP_INT_MAX,'','Findable'),403);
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
// Queue filtering derives ownership from the authenticated actor and combines with status/search.
$db->exec('UPDATE support_workspaces SET enabled=1 WHERE id=1;UPDATE users SET is_active=1 WHERE id=4');$now=1000000;
$owned=$desk->start('site-a','queue-owned-fixture',bin2hex(random_bytes(32)),'Queue fixture own','Owned queue fixture');
$free=$desk->start('site-a','queue-free-fixture',bin2hex(random_bytes(32)),'Queue fixture free','Unassigned queue fixture');
$other=$desk->start('site-a','queue-other-fixture',bin2hex(random_bytes(32)),'Queue fixture other','Other queue fixture');
$desk->update(1,(int)$owned['id'],$agent,(int)$owned['version'],'pending',1);
$db->prepare('UPDATE support_conversations SET assigned_user_id=4 WHERE id=?')->execute([$other['id']]);
support_check(array_column($desk->inbox(1,$agent,PHP_INT_MAX,'','Queue fixture','mine'),'id')==[$owned['id']],'mine uses current agent');
support_check(array_column($desk->inbox(1,Actor::agent(4),PHP_INT_MAX,'','Queue fixture','mine'),'id')==[$other['id']],'mine changes with the authenticated actor');
support_check(array_column($desk->inbox(1,$agent,PHP_INT_MAX,'','Queue fixture','unassigned'),'id')==[$free['id']],'unassigned excludes other owners');
support_check(count($desk->inbox(1,$agent,PHP_INT_MAX,'open','Queue fixture','mine'))===0,'queue combines with status');
support_check(count($desk->inbox(1,$agent,PHP_INT_MAX,'pending','Queue fixture','mine'))===1,'queue combines with status and subject search');
support_check(count($desk->inbox(1,$agent,PHP_INT_MAX,'','Queue fixture',''))===3,'all assignments retains the normal queue');
support_denied(fn()=>$desk->inbox(1,$agent,PHP_INT_MAX,'','','1 OR 1=1'),400);
support_denied(fn()=>$desk->inbox(2,$agent,PHP_INT_MAX,'','','mine'),403);
support_denied(fn()=>$desk->inbox(1,$visitor,PHP_INT_MAX,'','','mine'),403);

// Reading state belongs to the authenticated agent and is filtered before the page limit.
$ownedId=(int)$owned['id'];$freeId=(int)$free['id'];$otherId=(int)$other['id'];
$ownedHistory=$desk->history(1,$ownedId,$agent);
$desk->markRead(1,$ownedId,$agent,(int)$ownedHistory['cursor']);
support_check(array_column($desk->inbox(1,$agent,PHP_INT_MAX,'','Queue fixture','','read'),'id')==[$ownedId],'read queue uses this agent read cursor');
support_check(array_column($desk->inbox(1,$agent,PHP_INT_MAX,'','Queue fixture','','unread'),'id')==[$otherId,$freeId],'unread excludes acknowledged visitor content');
support_check(count($desk->inbox(1,Actor::agent(4),PHP_INT_MAX,'','Queue fixture','','read'))===0,'another agent does not inherit the read acknowledgement');
support_check(count($desk->inbox(1,Actor::agent(4),PHP_INT_MAX,'','Queue fixture','','unread'))===3,'another agent retains all unread visitor content');
support_check(array_column($desk->inbox(1,$agent,PHP_INT_MAX,'pending','Queue fixture','mine','read'),'id')==[$ownedId],'reading combines with assignment status and literal search');
support_check(count($desk->inbox(1,$agent,PHP_INT_MAX,'open','Queue fixture','mine','read'))===0,'reading does not broaden status');
$desk->send(1,$ownedId,$agent,'reading-internal-001','Only an internal note',true);
support_check(count($desk->inbox(1,$agent,PHP_INT_MAX,'','Queue fixture','mine','unread'))===0,'internal agent note never creates visitor unread state');
$newVisitor=Actor::visitor($token);
$new=$desk->start('site-a','reading-new-fixture',$token,'Reading reopened','Visitor reading fixture');
$newId=(int)$new['id'];$desk->markRead(1,$newId,$agent,(int)$desk->history(1,$newId,$agent)['cursor']);
$desk->send(1,$newId,$newVisitor,'reading-followup-001','A later visitor message');
support_check(array_column($desk->inbox(1,$agent,PHP_INT_MAX,'','Reading reopened','','unread'),'id')==[$newId],'new visitor message returns an acknowledged conversation to unread');
$desk->markRead(1,$newId,$agent,(int)$desk->history(1,$newId,$agent)['cursor']);
support_check(count($desk->inbox(1,$agent,PHP_INT_MAX,'','Reading reopened','','unread'))===0,'explicit read acknowledgement removes that conversation from unread');
$searchRows=$desk->inbox(1,$agent,PHP_INT_MAX,'','Findable subject');
foreach(array_slice($searchRows,0,21) as$row){$rid=(int)$row['id'];$desk->markRead(1,$rid,$agent,(int)$desk->history(1,$rid,$agent)['cursor']);}
$unreadPage=$desk->inbox(1,$agent,PHP_INT_MAX,'','Findable subject','','unread');
support_check(count($unreadPage)===100,'unread filtering occurs before the one hundred ticket limit');
support_check(!array_intersect(array_column($unreadPage,'id'),array_column(array_slice($searchRows,0,21),'id')),'read tickets are absent even when newer than the unread page');
support_check(count($desk->inbox(1,$agent,(int)$unreadPage[99]['id'],'','Findable subject','','unread'))===0,'unread cursor reaches the final oldest matching ticket');
support_check(count($desk->inbox(1,$agent,PHP_INT_MAX,'','Findable subject','','read'))===21,'read queue returns exactly acknowledged matching tickets');
support_check(count($desk->inbox(1,Actor::agent(4),PHP_INT_MAX,'','Findable subject','','unread'))===100,'other agent paging uses its own unread frontier');
support_denied(fn()=>$desk->inbox(1,$agent,PHP_INT_MAX,'','','','unread OR 1=1'),400);
support_denied(fn()=>$desk->inbox(1,$visitor,PHP_INT_MAX,'','','','unread'),403);
support_denied(fn()=>$desk->inbox(2,$agent,PHP_INT_MAX,'','','','read'),403);

// Same timestamp straddles a page. An old ticket moves to the top after real visitor activity.
$activityToken=bin2hex(random_bytes(32));
$olderId=(int)$desk->start('site-a','activity-overview-old',$activityToken,'Activity sorting old','Earlier conversation')['id'];
for($i=0;$i<120;$i++){$desk->start('site-a','activity-order-'.sprintf('%05d',$i),$activityToken,'Activity sorting '.$i,'Synthetic activity');}
$desk->start('site-b','activity-overview-foreign',$activityToken,'Activity sorting foreign','Must remain private');
$now+=60;
$desk->send(1,$olderId,Actor::visitor($activityToken),'activity-reply-001','Recent follow-up');
$first=$desk->inbox(1,$agent,PHP_INT_MAX,'open','Activity sorting','unassigned','unread','activity');
support_check(count($first)===100&&(int)$first[0]['id']===$olderId,'latest activity promotes old conversation without bypassing any queue filter');
$bound=$first[99];$second=$desk->inbox(1,$agent,(int)$bound['id'],'open','Activity sorting','unassigned','unread','activity',(int)$bound['updated_at']);
support_check(count($second)===21,'activity cursor traverses a same-second boundary');
support_check(count(array_unique(array_merge(array_column($first,'id'),array_column($second,'id'))))===121,'activity pages neither duplicate nor skip ties');
support_check((int)$desk->inbox(1,$agent,PHP_INT_MAX,'open','Activity sorting')[0]['id']!==$olderId,'default continues to sort by new ticket, not activity');
support_check((int)$desk->inbox(1,$agent,PHP_INT_MAX,'open','#'.$olderId,'unassigned','unread','activity')[0]['id']===$olderId,'activity order composes with exact-reference lookup');
support_denied(fn()=>$desk->inbox(1,$agent,20,'','','','','activity'),400);
support_denied(fn()=>$desk->inbox(1,$agent,PHP_INT_MAX,'','','','','activity',123),400);
support_denied(fn()=>$desk->inbox(1,$agent,20,'','','','','',123),400);
support_denied(fn()=>$desk->inbox(1,$agent,PHP_INT_MAX,'','','','','unsupported'),400);
support_denied(fn()=>$desk->inbox(2,$agent,PHP_INT_MAX,'','','','','activity'),403);
support_denied(fn()=>$desk->inbox(1,$visitor,PHP_INT_MAX,'','','','','activity'),403);
$db->exec('UPDATE support_members SET active=0 WHERE user_id=1');
support_denied(fn()=>$desk->inbox(1,$agent,PHP_INT_MAX,'','','','unread'),403);
$db->exec('UPDATE support_members SET active=1 WHERE user_id=1');
$db->exec('UPDATE support_workspaces SET enabled=1 WHERE id=1;UPDATE support_members SET active=1 WHERE user_id=1;UPDATE users SET is_active=1 WHERE id=1');
$sizeToken=bin2hex(random_bytes(32));
$sizeTicket=(int)$desk->start('site-a','transcript-file-size',$sizeToken,'Export file size','Synthetic content')['id'];
$rowsToken=bin2hex(random_bytes(32));
$rowsTicket=(int)$desk->start('site-a','transcript-row-limit',$rowsToken,'Export row limit','Synthetic content')['id'];
$populate=$db->prepare("INSERT INTO support_messages(workspace_id,conversation_id,author_kind,author_id,client_id,visibility,body,created_at) VALUES(1,?,'agent',1,?,'public',?,1000000)");
for($i=0;$i<44;$i++){$populate->execute([$sizeTicket,'transcript-byte-'.sprintf('%04d',$i),str_repeat('x',12000)]);}
for($i=0;$i<250;$i++){$populate->execute([$rowsTicket,'transcript-row-'.sprintf('%04d',$i),'a']);}
support_denied(fn()=>$desk->publicTranscript(1,$sizeTicket,$agent),413);
support_denied(fn()=>$desk->publicTranscript(1,$rowsTicket,$agent),413);
// Replying with new information resumes a pending ticket without changing its assignment.
$pendingVisitor = Actor::visitor($token);
$pendingId = (int) $desk->start('site-a','pending-visitor-case',$token,'Pending visitor follow-up','Synthetic first message')['id'];
$desk->update(1,$pendingId,$agent,1,'pending',1);
$desk->send(1,$pendingId,$agent,'pending-note-fixture','Private pending note',true);
$desk->send(1,$pendingId,$agent,'pending-agent-fixture','Public agent reply');
support_check($desk->history(1,$pendingId,$agent)['ticket']['status']==='pending','agent replies and notes leave pending unchanged');
support_check($desk->inbox(1,$agent,PHP_INT_MAX,'open','#'.$pendingId,'mine')===[],'pending ticket stays out of Open before visitor replies');
support_denied(fn()=>$desk->send(2,$pendingId,$pendingVisitor,'pending-foreign-case','Must stay private'),404);
$desk->send(1,$pendingId,$pendingVisitor,'pending-visitor-reply','New update from visitor');
$openPending=$desk->inbox(1,$agent,PHP_INT_MAX,'open','#'.$pendingId,'mine');
support_check(count($openPending)===1 && (int)$openPending[0]['assigned_user_id']===1,'new visitor reply returns to Open without reassigning');
$reopened=$desk->history(1,$pendingId,$agent)['ticket'];
$desk->update(1,$pendingId,$agent,(int)$reopened['version'],'pending',1);
$beforeReplay=$desk->history(1,$pendingId,$agent);
support_check($desk->send(1,$pendingId,$pendingVisitor,'pending-visitor-reply','New update from visitor')['duplicate']===true,'visitor retry is acknowledged once');
support_check($beforeReplay===$desk->history(1,$pendingId,$agent),'late retry does not undo a newer pending state');
$inHouse=$desk->start('in-house','in-house-assignment-fixture',bin2hex(random_bytes(32)),'SiteCritter staff request','Private staff workspace message');
$inHouseId=(int)$inHouse['id'];
$desk->update(3,$inHouseId,Actor::agent(3),(int)$inHouse['version'],'open',3);
support_check(count($desk->assignmentActivity(3,Actor::agent(3))['items'])===1,'in-house agent sees their own saved assignment');
support_check(!in_array($inHouseId,array_map('intval',array_column($desk->assignmentActivity(1,$agent)['items'],'conversation_id')),true),
    'customer-site assignment list excludes the separate SiteCritter staff workspace');
support_denied(fn()=>$desk->assignmentActivity(3,$agent),403);
echo "PASS: ".$GLOBALS['support_assertions']." support security/lifecycle assertions\n";
