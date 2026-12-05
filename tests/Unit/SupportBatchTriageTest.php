<?php
declare(strict_types=1);

use App\SupportDesk\{Actor,Desk,Schema,SupportError};

/** @return array{PDO,Desk,list<int>,int,int} */
function support_batch_fixture(): array
{
    $db=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
    $db->exec('PRAGMA foreign_keys=ON; CREATE TABLE users(id INTEGER PRIMARY KEY,name TEXT,is_active INTEGER,customer_id INTEGER);');
    $db->exec("INSERT INTO users VALUES(1,'Owner',1,1),(2,'Agent',1,1),(3,'Other owner',1,2),(4,'Inactive',0,1),(5,'Staff',1,NULL)");
    Schema::install($db);
    $db->exec("INSERT INTO support_workspaces VALUES(1,1,'Client A',1,0),(2,2,'Client B',1,0),(3,NULL,'Staff',1,0);
        INSERT INTO support_members VALUES(1,1,'manager',1),(1,2,'agent',1),(2,3,'manager',1),(1,4,'agent',1),(3,5,'manager',1);
        INSERT INTO support_sites VALUES(1,1,'batch-site-a','A','https://a.example',1),(2,2,'batch-site-b','B','https://b.example',1),(3,3,'batch-staff','Staff','https://staff.example',1)");
    $desk=new Desk($db,static fn():int=>1000000);$ids=[];
    for($index=1;$index<=22;$index++) $ids[]=(int)$desk->start('batch-site-a','native-batch-'.str_pad((string)$index,8,'0',STR_PAD_LEFT),str_repeat('a',64),'Ticket '.$index,'Saved visitor message '.$index)['id'];
    $foreign=(int)$desk->start('batch-site-b','batch-foreign-start1',str_repeat('b',64),'PRIVATE OTHER','Foreign evidence')['id'];
    $staff=(int)$desk->start('batch-staff','batch-staff-start001',str_repeat('c',64),'PRIVATE STAFF','Staff evidence')['id'];
    return [$db,$desk,$ids,$foreign,$staff];
}

function support_batch_denied(callable $work,int $status): void
{
    try {$work();}catch(SupportError $error){test_assert_same($status,$error->status);return;}
    throw new RuntimeException('Expected batch denial.');
}

/** @return array<mixed> */
function support_batch_state(PDO $db): array
{
    $state=[];foreach(['support_conversations','support_messages','support_events','support_reads'] as $table) $state[$table]=$db->query('SELECT * FROM '.$table.' ORDER BY 1,2')->fetchAll(PDO::FETCH_ASSOC);
    return $state;
}

return [
    'A reviewed 20-ticket batch changes only statuses assignments and one event per actual change' => static function (): void {
        [$db,$desk,$ids]=support_batch_fixture();$before=support_batch_state($db);
        $tickets=array_map(static fn(int $id):array=>['id'=>$id,'version'=>1],array_reverse(array_slice($ids,0,20)));
        $result=$desk->updateBatch(1,Actor::agent(1),$tickets,'pending',2,false);
        test_assert_same(20,$result['updated']);test_assert_same(0,$result['unchanged']);
        test_assert_same(array_slice($ids,0,20),array_map('intval',array_column($result['tickets'],'id')));
        foreach($result['tickets'] as $ticket){test_assert_same('pending',$ticket['status']);test_assert_same(2,(int)$ticket['assigned_user_id']);test_assert_same(2,(int)$ticket['version']);}
        $after=support_batch_state($db);test_assert_same($before['support_messages'],$after['support_messages']);test_assert_same($before['support_reads'],$after['support_reads']);
        test_assert_same(count($before['support_events'])+20,count($after['support_events']));
        test_assert_same('open',$desk->history(1,$ids[20],Actor::agent(1))['ticket']['status']);
        support_batch_denied(fn()=>$desk->updateBatch(1,Actor::agent(1),$tickets,'pending',2,false),409);
        test_assert_same($after,support_batch_state($db));
    },
    'Keep-status keep-assignment clear-assignment and already-matching rows are explicit and stable' => static function (): void {
        [$db,$desk,$ids]=support_batch_fixture();$tickets=[['id'=>$ids[0],'version'=>1],['id'=>$ids[1],'version'=>1]];$before=support_batch_state($db);
        $same=$desk->updateBatch(1,Actor::agent(1),$tickets,'open',null,true);
        test_assert_same(0,$same['updated']);test_assert_same(2,$same['unchanged']);test_assert_same($before,support_batch_state($db));
        $assigned=$desk->updateBatch(1,Actor::agent(1),$tickets,null,2,false);
        test_assert_same(['open','open'],array_column($assigned['tickets'],'status'));
        $versions=[['id'=>$ids[0],'version'=>2],['id'=>$ids[1],'version'=>2]];
        $status=$desk->updateBatch(1,Actor::agent(1),$versions,'resolved',null,true);
        test_assert_same([2,2],array_map('intval',array_column($status['tickets'],'assigned_user_id')));
        $cleared=$desk->updateBatch(1,Actor::agent(1),[['id'=>$ids[0],'version'=>3]],null,null,false);
        test_assert_same(null,$cleared['tickets'][0]['assigned_user_id']);test_assert_same('resolved',$cleared['tickets'][0]['status']);
    },
    'Stale late selections invalid assignees and event failures roll back the whole batch' => static function (): void {
        [$db,$desk,$ids]=support_batch_fixture();$desk->update(1,$ids[1],Actor::agent(1),1,'pending',null);$before=support_batch_state($db);
        support_batch_denied(fn()=>$desk->updateBatch(1,Actor::agent(1),[['id'=>$ids[0],'version'=>1],['id'=>$ids[1],'version'=>1]],'resolved',null,true),409);
        test_assert_same($before,support_batch_state($db));
        support_batch_denied(fn()=>$desk->updateBatch(1,Actor::agent(1),[['id'=>$ids[0],'version'=>1]],null,3,false),403);
        test_assert_same($before,support_batch_state($db));
        $db->exec("CREATE TRIGGER fail_batch_event BEFORE INSERT ON support_events WHEN NEW.conversation_id=".$ids[1]." BEGIN SELECT RAISE(ABORT,'synthetic batch event failure'); END");
        test_assert_throws(fn()=>$desk->updateBatch(1,Actor::agent(1),[['id'=>$ids[0],'version'=>1],['id'=>$ids[1],'version'=>2]],'resolved',null,true),PDOException::class);
        test_assert_same($before,support_batch_state($db));test_assert_same(false,$db->inTransaction());
    },
    'Batch input bounds duplicates tenant staff visitor and revoked-member boundaries fail closed' => static function (): void {
        [$db,$desk,$ids,$foreign,$staff]=support_batch_fixture();$before=support_batch_state($db);$one=[['id'=>$ids[0],'version'=>1]];
        foreach([[],array_fill(0,21,$one[0]),[$one[0],$one[0]],[['id'=>(string)$ids[0],'version'=>1]],[['id'=>$ids[0],'version'=>1.0]],[['id'=>$ids[0],'version'=>PHP_INT_MAX]],[['id'=>$ids[0],'version'=>1,'extra'=>true]],['bad'=>$one[0]]] as $bad) support_batch_denied(fn()=>$desk->updateBatch(1,Actor::agent(1),$bad,'resolved',null,true),400);
        support_batch_denied(fn()=>$desk->updateBatch(1,Actor::agent(1),$one,null,null,true),400);
        support_batch_denied(fn()=>$desk->updateBatch(1,Actor::visitor(str_repeat('a',64)),$one,'resolved',null,true),403);
        support_batch_denied(fn()=>$desk->updateBatch(1,Actor::agent(1),[$one[0],['id'=>$foreign,'version'=>1]],'resolved',null,true),404);
        support_batch_denied(fn()=>$desk->updateBatch(1,Actor::agent(5),$one,'resolved',null,true),403);
        support_batch_denied(fn()=>$desk->updateBatch(3,Actor::agent(1),[['id'=>$staff,'version'=>1]],'resolved',null,true),403);
        $db->exec('UPDATE support_members SET active=0 WHERE user_id=1');
        support_batch_denied(fn()=>$desk->updateBatch(1,Actor::agent(1),$one,'resolved',null,true),403);
        test_assert_same($before,support_batch_state($db));
    },
];
