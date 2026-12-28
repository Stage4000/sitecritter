<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/Support/BuilderSocialLinksFixture.php';

function site_messages_fixture(): array
{
    $fixture = new Tests\Support\BuilderSocialLinksFixture();$app=$fixture->application();$pdo=$app->db()->pdo();
    $pdo->exec('ALTER TABLE website_form_submissions ADD COLUMN submitted_name TEXT;
        ALTER TABLE website_form_submissions ADD COLUMN submitted_email TEXT;
        ALTER TABLE website_form_submissions ADD COLUMN submitted_phone TEXT;
        ALTER TABLE website_form_submissions ADD COLUMN submitted_message TEXT;
        ALTER TABLE website_form_submissions ADD COLUMN created_at TEXT;
        ALTER TABLE website_form_submissions ADD COLUMN ip_address TEXT;
        ALTER TABLE website_form_submissions ADD COLUMN user_agent TEXT;');
    $insert=$pdo->prepare('INSERT INTO website_form_submissions(id,website_id,page_id,submitted_name,submitted_email,submitted_message,created_at,ip_address,user_agent) VALUES(:id,20,:page,:name,:email,:message,:date,:ip,:agent)');
    for($i=1;$i<=57;$i++) { $insert->execute(['id'=>$i,'page'=>$fixture->contactPageId,'name'=>'Visitor '.$i,'email'=>'visitor@example.test','message'=>"First line\nSecond line",'date'=>'2026-10-31 02:00:00','ip'=>'PRIVATE-IP','agent'=>'PRIVATE-AGENT']); }
    return [$fixture,$app,$pdo];
}

function site_messages_review_actors(PDO $db): void
{
    $db->exec("ALTER TABLE users ADD COLUMN customer_id INTEGER;
        ALTER TABLE users ADD COLUMN is_active INTEGER NOT NULL DEFAULT 1;
        CREATE TABLE roles (id INTEGER PRIMARY KEY, name TEXT);
        CREATE TABLE user_roles (user_id INTEGER, role_id INTEGER, PRIMARY KEY (user_id,role_id));
        INSERT INTO users (id,name,customer_id) VALUES (1,'Owner',1),(2,'Other customer',2);
        INSERT INTO roles VALUES (1,'customer'),(2,'admin');
        INSERT INTO user_roles VALUES (1,1),(2,1);
        INSERT INTO form_delivery_intents (submission_id,website_id,service_id,customer_id,recipient,config_revision,state,created_at,updated_at)
            VALUES (57,20,10,1,'fixture@example.test',1,'unknown',NOW(),NOW());");
}

return [
    'Message history binds the exact open receipt and projects only valid in-site previews' => static function (): void {
        [$fixture, , $db] = site_messages_fixture();
        try {
            $db->exec("UPDATE website_form_submissions SET submitted_email='Visitor@example.test' WHERE id=56;
                UPDATE website_form_submissions SET submitted_email='visitor@example.test ' WHERE id=55;
                UPDATE website_form_submissions SET website_id=21, source_page_id=page_id,
                    source_page_title='Another site', page_id=NULL WHERE id=54;
                UPDATE website_form_submissions SET source_page_id=999, source_page_title='Wrong page' WHERE id=53;
                UPDATE website_form_submissions SET page_id=NULL WHERE id=52;
                UPDATE website_form_submissions SET inbox_archived_at=NOW(), inbox_reviewed_at=NOW(),
                    source_page_id=page_id, source_page_title='Saved enquiry', page_id=NULL WHERE id=51;");
            $db->prepare('UPDATE website_form_submissions SET submitted_message=? WHERE id=50')
                ->execute([str_repeat('é', 120) . 'PRIVATE TAIL']);
            $read = static fn (int $customer = 1, int $service = 10, int $website = 20, ?int $before = null) =>
                \App\Services\FormInboxHistory::read($db, $customer, $service, $website, 57, 'visitor@example.test', $before);
            $recent = $read();
            test_assert_same([51,50,49,48,47], array_column($recent->messages, 'id'));
            test_assert_same(['id'=>51, 'name'=>'Visitor 51', 'page'=>'Saved enquiry', 'received'=>'2026-10-31 02:00:00',
                'archived'=>true, 'reviewed'=>true, 'preview'=>'First line Second line'], $recent->messages[0]);
            test_assert_same(str_repeat('é', 120) . '…', $recent->messages[1]['preview']);
            test_assert_same(47, $recent->nextBefore);
            test_assert_same([46,45,44,43,42], array_column($read(before:$recent->nextBefore)->messages, 'id'));
            test_assert_same(null, $read(before:6)->nextBefore);
            test_assert_same([], $read(before:1)->messages);
            $db->exec("UPDATE website_form_submissions SET created_at='2026-11-01 00:00:00' WHERE id=25");
            test_assert_same([25,51,50,49,48], array_column($read()->messages, 'id'));
            test_assert_same([51,50,49,48,47], array_column($read(before:25)->messages, 'id'));
            test_assert_same([], $read(before:54)->messages);
            test_assert_same([], $read(before:55)->messages);
            test_assert_same([], $read(before:57)->messages);
            test_assert_same([], $read(customer:2)->messages);
            test_assert_same([], $read(service:11)->messages);
            test_assert_same([], $read(website:21)->messages);
            $db->exec("UPDATE website_form_submissions SET submitted_email='new@example.test' WHERE id=57");
            test_assert_same([], $read()->messages);
            $db->exec("UPDATE website_form_submissions SET page_id=NULL, submitted_email='visitor@example.test' WHERE id=57");
            test_assert_same([], $read()->messages);
            $db->exec('DELETE FROM website_form_submissions WHERE id=57');
            test_assert_same([], $read()->messages);
            $db->exec('DROP TABLE website_form_submissions');
            test_assert_same(null, $read());
        } finally { $fixture->cleanup(); }
    },
    'Inbox actions preserve submitted text and alert state through archive, stale attempts and restore' => static function (): void {
        [$fixture, $app, $pdo] = site_messages_fixture();
        try {
            $pdo->exec("ALTER TABLE users ADD COLUMN customer_id INTEGER;
                ALTER TABLE users ADD COLUMN is_active INTEGER NOT NULL DEFAULT 1;
                CREATE TABLE roles (id INTEGER PRIMARY KEY, name TEXT);
                CREATE TABLE user_roles (user_id INTEGER, role_id INTEGER, PRIMARY KEY (user_id, role_id));
                INSERT INTO users (id,name,customer_id) VALUES (1,'Owner',1),(2,'Another customer',2);
                INSERT INTO roles VALUES (1,'customer'),(2,'admin');
                INSERT INTO user_roles VALUES (1,1),(2,1);
                INSERT INTO form_delivery_intents (submission_id,website_id,service_id,customer_id,recipient,config_revision,state,created_at,updated_at)
                    VALUES (57,20,10,1,'fixture@example.test',1,'unknown',NOW(),NOW());");
            $forms = $app->forms();
            test_assert_same('unavailable', $forms->changeInboxStatus(2, 10, 57, 2, 0, true));
            $pdo->exec('INSERT INTO user_roles VALUES (1,2)');
            test_assert_same('unavailable', $forms->changeInboxStatus(1, 10, 57, 1, 0, true));
            $pdo->exec('DELETE FROM user_roles WHERE role_id=2');
            test_assert_same('saved', $forms->changeInboxStatus(1, 10, 57, 1, 0, true));
            test_assert_same('stale', $forms->changeInboxStatus(1, 10, 57, 1, 0, false));
            test_assert_same(56, (int)$forms->workspace(1, 10)['messages'][0]['id']);
            $ownerOverview = $app->services()->forCustomer(1, 10)['website']['recent_submissions'];
            test_assert_same(range(56, 47), array_map('intval', array_column($ownerOverview, 'id')));
            test_assert_same(['id', 'submitted_name', 'created_at', 'page_title'], array_keys($ownerOverview[0]));
            test_assert_same(57, (int)$app->services()->forAdmin(10)['website']['recent_submissions'][0]['id']);
            $pdo->exec("UPDATE website_form_submissions SET source_page_id=page_id, source_page_title='Original contact page', page_id=NULL WHERE id=57");
            $archived = $forms->workspace(1, 10, null, null, true)['messages'];
            test_assert_same([57], array_map('intval', array_column($archived, 'id')));
            $context = $forms->workspace(1, 10, 58, 57, true);
            test_assert_same('unknown', $context['message']['email_state']);
            test_assert_same('Original contact page', $context['message']['page_title']);
            test_assert_same(1, (int) $context['message']['page_removed']);
            test_assert_same("First line\nSecond line", $context['message']['submitted_message']);
            $canChangeInbox = true;
            extract($context, EXTR_SKIP);
            ob_start(); require dirname(__DIR__, 2) . '/views/customer/message-detail.php'; $detail = (string)ob_get_clean();
            test_assert_true(str_contains($detail, 'Restore to inbox') && str_contains($detail, 'view=archived&amp;before=58'));
            test_assert_true(str_contains($detail, 'The original page has been removed or replaced.'));
            $messageHeading = strpos($detail, '<h2 id="submitted-website-message">Message</h2>');
            $contacts = strpos($detail, '<dt>Email address</dt>');
            $archiveAction = strpos($detail, 'Restore to inbox');
            $emailStatus = strpos($detail, '<h2>Email alert status</h2>');
            test_assert_true($messageHeading !== false && $contacts !== false && $archiveAction !== false && $emailStatus !== false
                && $messageHeading < $contacts && $contacts < $archiveAction && $archiveAction < $emailStatus);
            test_assert_true(str_contains($detail, 'aria-labelledby="submitted-website-message"'));

            $pdo->exec("CREATE TRIGGER reject_archive_audit BEFORE INSERT ON audit_logs BEGIN SELECT RAISE(ABORT, 'fixture fault'); END");
            test_assert_throws(fn () => $forms->changeInboxStatus(1, 10, 57, 1, 1, false), RuntimeException::class);
            test_assert_same(1, (int)$forms->workspace(1, 10, null, 57)['message']['inbox_revision']);
            $pdo->exec('DROP TRIGGER reject_archive_audit');
            test_assert_same('saved', $forms->changeInboxStatus(1, 10, 57, 1, 1, false));
            test_assert_same(57, (int)$app->services()->forCustomer(1, 10)['website']['recent_submissions'][0]['id']);
            test_assert_same([], $forms->workspace(1, 10, null, null, true)['messages']);
            test_assert_same('stale', $forms->changeInboxStatus(1, 10, 57, 1, 0, true));
            test_assert_same('unknown', $pdo->query('SELECT state FROM form_delivery_intents')->fetchColumn());
            test_assert_same(2, (int)$pdo->query("SELECT COUNT(*) FROM audit_logs WHERE action IN ('forms.message_archived','forms.message_restored')")->fetchColumn());
            $pdo->exec('UPDATE website_form_submissions SET page_id=NULL WHERE id=56');
            test_assert_throws(fn () => $forms->workspace(1, 10, null, 56), RuntimeException::class);
            test_assert_same('unavailable', $forms->changeInboxStatus(1, 10, 56, 1, 0, true));
        } finally { $fixture->cleanup(); }
    },
    'Selected inbox messages validate the entire batch and roll back a later audit failure' => static function (): void {
        [$fixture, $app, $pdo] = site_messages_fixture();
        try {
            $pdo->exec("ALTER TABLE users ADD COLUMN customer_id INTEGER;
                ALTER TABLE users ADD COLUMN is_active INTEGER NOT NULL DEFAULT 1;
                CREATE TABLE roles (id INTEGER PRIMARY KEY, name TEXT);
                CREATE TABLE user_roles (user_id INTEGER, role_id INTEGER, PRIMARY KEY (user_id, role_id));
                INSERT INTO users (id,name,customer_id) VALUES (1,'Owner',1),(2,'Neighbor',2);
                INSERT INTO roles VALUES (1,'customer'),(2,'admin');
                INSERT INTO user_roles VALUES (1,1),(2,1);
                INSERT INTO form_delivery_intents (submission_id,website_id,service_id,customer_id,recipient,config_revision,state,created_at,updated_at)
                    VALUES (57,20,10,1,'fixture@example.test',1,'unknown',NOW(),NOW());");
            $forms = $app->forms();
            $untouched = static fn (): array => $pdo->query('SELECT inbox_revision,inbox_archived_at,submitted_message
                FROM website_form_submissions WHERE id IN (56,57) ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
            $before = $untouched();
            test_assert_same('unavailable', $forms->changeInboxBatch(2, 10, [56=>0,57=>0], 2, true));
            test_assert_same('unavailable', $forms->changeInboxBatch(1, 10, [56=>0,900=>0], 1, true));
            test_assert_same('stale', $forms->changeInboxBatch(1, 10, [56=>0,57=>1], 1, true));
            $pdo->exec('INSERT INTO user_roles VALUES (1,2)');
            test_assert_same('unavailable', $forms->changeInboxBatch(1, 10, [56=>0,57=>0], 1, true));
            $pdo->exec('DELETE FROM user_roles WHERE user_id=1 AND role_id=2');
            test_assert_throws(static fn () => $forms->changeInboxBatch(1, 10, array_fill_keys(range(1, 26), 0), 1, true), DomainException::class);
            test_assert_same($before, $untouched());
            $pdo->exec("CREATE TRIGGER reject_second_archive_audit BEFORE INSERT ON audit_logs
                WHEN NEW.entity_id = 57 BEGIN SELECT RAISE(ABORT, 'fixture second audit fault'); END");
            test_assert_throws(static fn () => $forms->changeInboxBatch(1, 10, [57=>0,56=>0], 1, true), RuntimeException::class);
            test_assert_same($before, $untouched());
            test_assert_same(0, (int)$pdo->query("SELECT COUNT(*) FROM audit_logs WHERE action IN ('forms.message_archived','forms.message_restored')")->fetchColumn());
            $pdo->exec('DROP TRIGGER reject_second_archive_audit');
            test_assert_same('saved', $forms->changeInboxBatch(1, 10, [57=>0,56=>0], 1, true));
            test_assert_same([57,56], array_map('intval', array_column($forms->workspace(1, 10, archiveView:true)['messages'], 'id')));
            test_assert_same('stale', $forms->changeInboxBatch(1, 10, [56=>1,57=>0], 1, false));
            test_assert_same('saved', $forms->changeInboxBatch(1, 10, [56=>1,57=>1], 1, false));
            test_assert_same([2,2], array_map('intval', array_column($untouched(), 'inbox_revision')));
            test_assert_same(array_column($before, 'submitted_message'), array_column($untouched(), 'submitted_message'));
            test_assert_same('unknown', $pdo->query('SELECT state FROM form_delivery_intents')->fetchColumn());
            test_assert_same(4, (int)$pdo->query("SELECT COUNT(*) FROM audit_logs WHERE action IN ('forms.message_archived','forms.message_restored')")->fetchColumn());
            test_assert_same('unavailable', $forms->changeReviewBatch(1, 10, [56=>2,900=>0], 1, true));
            test_assert_same('stale', $forms->changeReviewBatch(1, 10, [56=>2,57=>1], 1, true));
            $pdo->exec("CREATE TRIGGER reject_second_review_audit BEFORE INSERT ON audit_logs
                WHEN NEW.entity_id=57 AND NEW.action='forms.message_reviewed' BEGIN SELECT RAISE(ABORT,'second review audit fault'); END");
            test_assert_throws(static fn () => $forms->changeReviewBatch(1, 10, [57=>2,56=>2], 1, true), RuntimeException::class);
            test_assert_same([], $forms->workspace(1, 10, review:'reviewed')['messages']);
            test_assert_same([2,2], array_map('intval', array_column($untouched(), 'inbox_revision')));
            $pdo->exec('DROP TRIGGER reject_second_review_audit');
            test_assert_same('saved', $forms->changeReviewStatus(1, 10, 56, 1, 2, true));
            test_assert_same('saved', $forms->changeReviewBatch(1, 10, [57=>2,56=>3], 1, true));
            test_assert_same([57,56], array_map('intval',array_column($forms->workspace(1,10,review:'reviewed')['messages'],'id')));
            test_assert_same('saved', $forms->changeReviewBatch(1, 10, [57=>3,56=>3], 1, false));
            test_assert_same([], $forms->workspace(1, 10, review:'reviewed')['messages']);
            test_assert_same([4,4], array_map('intval', array_column($untouched(), 'inbox_revision')));
            test_assert_same([null,null], array_column($untouched(),'inbox_archived_at'));
            test_assert_same('unknown', $pdo->query('SELECT state FROM form_delivery_intents')->fetchColumn());
            test_assert_same(4,(int)$pdo->query("SELECT COUNT(*) FROM audit_logs WHERE action IN ('forms.message_reviewed','forms.message_review_reopened')")->fetchColumn());
        } finally { $fixture->cleanup(); }
    },
    'Standalone messages page through all 57 records without writes or builder enrollment' => static function (): void {
        [$fixture,$app,$pdo]=site_messages_fixture();try {
            $pdo->exec('UPDATE websites SET builder_enrolled=0');$before=$pdo->query('SELECT total_changes()')->fetchColumn();
            $ids=[];$cursor=null;$sizes=[];
            do { $context=$app->forms()->workspace(1,10,$cursor);$sizes[]=count($context['messages']);
                test_assert_same(false,$context['canEdit']);test_assert_same(['id','name'],array_keys($context['website']));
                foreach($context['messages'] as $message) { $ids[]=(int)$message['id'];test_assert_true(!isset($message['ip_address']) && !isset($message['user_agent'])); }
                $cursor=$context['nextBefore'];
            } while($cursor!==null);
            test_assert_same([25,25,7],$sizes);test_assert_same(range(57,1),$ids);test_assert_same($before,$pdo->query('SELECT total_changes()')->fetchColumn());
            test_assert_same(57,(int)$app->forms()->workspace(1,10,null,57)['message']['id']);
        } finally {$fixture->cleanup();}
    },
    'Reading beyond the first page resumes at a matching receipt without counting or moving unrelated messages' => static function (): void {
        [$fixture, $app, $pdo] = site_messages_fixture();
        try {
            $pdo->exec("UPDATE website_form_submissions SET submitted_name='Schedule 100%_!' WHERE id % 2=1;
                UPDATE website_form_submissions SET inbox_reviewed_at=NOW() WHERE id=55;
                UPDATE website_form_submissions SET inbox_archived_at=NOW() WHERE id=53;
                PRAGMA query_only=ON;");
            $forms = $app->forms();
            $dates = App\Services\FormInboxDateRange::fromInput('2026-10-31', '2026-10-31');
            $read = static fn (int $id): array => $forms->workspace(1, 10, before:57, submissionId:$id,
                messageSearch:'100%_!', sourcePage:$fixture->contactPageId, dates:$dates, review:'needs', includeOlder:true);
            $first = $read(51);
            test_assert_same(true, $first['messageMatchesList']);
            test_assert_same(1, $first['messagePagePosition']);
            test_assert_same(null, $first['newerMessageId']);
            test_assert_same(49, $first['olderMessageId']);
            $edge = $read(3);
            test_assert_same(25, $edge['messagePagePosition']);
            test_assert_same(57, $edge['messageReturnBefore']);
            test_assert_same(1, $edge['olderMessageId']);
            $past = $read(1);
            test_assert_same(true, $past['messageMatchesList']);
            test_assert_same(null, $past['messagePagePosition']);
            test_assert_same(3, $past['newerMessageId']);
            test_assert_same(null, $past['olderMessageId']);
            test_assert_same(3, $past['messageReturnBefore']);
            test_assert_same(57, $past['before']);
            test_assert_same([1], array_map('intval', array_column($past['messages'], 'id')));
            foreach ([57,55,53,2] as $id) {
                $excluded = $read($id);
                test_assert_same(false, $excluded['messageMatchesList']);
                test_assert_same(null, $excluded['messagePagePosition']);
            }
            test_assert_same(3, $read(2)['newerMessageId']);
            test_assert_same(1, $read(2)['olderMessageId']);
            $unfiltered = $forms->workspace(1, 10, submissionId:2, includeOlder:true);
            test_assert_same(3, $unfiltered['messageReturnBefore']);
            test_assert_same(null, $unfiltered['before']);
            test_assert_throws(fn () => $forms->workspace(2, 10, submissionId:2, includeOlder:true), RuntimeException::class);
        } finally {
            $fixture->cleanup();
        }
    },
    'Alert attention filters scoped lists before paging and preserves the selected folder' => static function (): void {
        [$fixture,$app,$pdo]=site_messages_fixture();
        try {
            $insert=$pdo->prepare("INSERT INTO form_delivery_intents (submission_id,website_id,service_id,customer_id,recipient,config_revision,state,created_at,updated_at) VALUES (?,20,10,1,'fixture@example.test',1,?,NOW(),NOW())");
            for($id=1;$id<=30;$id++) { $insert->execute([$id,$id % 2 === 0 ? 'unknown' : 'failed_preflight']); }
            $insert->execute([57,'accepted']);
            $insert->execute([56,'unknown']);
            $pdo->exec("UPDATE form_delivery_intents SET customer_id=2 WHERE submission_id=56;
                UPDATE website_form_submissions SET inbox_archived_at='2026-12-01 00:00:00' WHERE id=30;
                UPDATE website_form_submissions SET inbox_reviewed_at=NOW() WHERE id IN (29,30,57)");
            $writes = (int)$pdo->query('SELECT total_changes()')->fetchColumn();
            $forms=$app->forms();
            $page=$forms->workspace(1,10, null, null, false, true);
            test_assert_same(range(29,5), array_map('intval',array_column($page['messages'],'id')));
            test_assert_same(5,$page['nextBefore']);
            test_assert_same(['inbox'=>56,'archive'=>1],$page['folderCounts']);
            test_assert_same(['inbox'=>29,'archive'=>1],$page['alertAttentionCounts']);
            test_assert_same(['needs'=>28,'reviewed'=>1],$page['reviewCounts']);
            test_assert_same(['needs'=>54,'reviewed'=>2],$forms->workspace(1,10)['reviewCounts']);
            test_assert_same(['needs'=>0,'reviewed'=>1],$forms->workspace(1,10,archiveView:true,alertAttention:true)['reviewCounts']);
            $emptyFilter=$forms->workspace(1,10,1,null,false,true,'no match');
            test_assert_same([],$emptyFilter['messages']);
            test_assert_same($page['alertAttentionCounts'],$emptyFilter['alertAttentionCounts']);
            test_assert_same($page['reviewCounts'],$emptyFilter['reviewCounts']);
            test_assert_same($writes,(int)$pdo->query('SELECT total_changes()')->fetchColumn());
            test_assert_same(range(4,1),array_map('intval',array_column($forms->workspace(1,10,5,null,false,true)['messages'],'id')));
            test_assert_same([30],array_map('intval',array_column($forms->workspace(1,10,null,null,true,true)['messages'],'id')));
            test_assert_same(57,(int)$forms->workspace(1,10,null,57,false,true)['message']['id']);
            test_assert_throws(fn()=>$forms->workspace(2,10,null,null,false,true),RuntimeException::class);
            extract($page);
            ob_start(); require dirname(__DIR__,2).'/views/customer/messages-index.php'; $html=(string)ob_get_clean();
            test_assert_true(str_contains($html,'before=5&amp;alerts=attention'));
            test_assert_true(str_contains($html,'view=archived&amp;alerts=attention'));
            test_assert_true(str_contains($html,'/forms/29?alerts=attention'));
            test_assert_true(str_contains($html,'Failed or unconfirmed alerts <span aria-hidden="true">(29)</span>'));
            test_assert_true(str_contains($html,'29 messages in this entire folder.'));
        } finally {$fixture->cleanup();}
    },
    'Interrupted alert handoffs age into attention consistently without retry or writes' => static function (): void {
        [$fixture,$app,$pdo] = site_messages_fixture();
        try {
            $insert=$pdo->prepare("INSERT INTO form_delivery_intents (submission_id,website_id,service_id,customer_id,recipient,
                config_revision,state,attempts,created_at,updated_at) VALUES (?,20,10,1,'fixture@example.test',1,?,1,NOW(),?)");
            foreach ([[57,'sending','2000-01-01 00:00:00'],[56,'sending','2099-01-01 00:00:00'],
                [55,'accepted','2000-01-01 00:00:00'],[54,'unknown','2099-01-01 00:00:00'],
                [53,'sending','2000-01-01 00:00:00'],[52,'sending','2000-01-01 00:00:00']] as [$id,$state,$date]) {
                $insert->execute([$id,$state,$date]);
            }
            $pdo->exec("UPDATE website_form_submissions SET inbox_archived_at=NOW() WHERE id=53;
                UPDATE form_delivery_intents SET customer_id=2 WHERE submission_id=52");
            $rowsBefore=$pdo->query('SELECT * FROM form_delivery_intents')->fetchAll(PDO::FETCH_ASSOC);
            $forms=$app->forms();
            $attention=$forms->workspace(1,10,alertAttention:true);
            test_assert_same([57,54],array_map('intval',array_column($attention['messages'],'id')));
            test_assert_same(['inbox'=>2,'archive'=>1],$attention['alertAttentionCounts']);
            $archive=$forms->workspace(1,10,archiveView:true,alertAttention:true);
            test_assert_same([53],array_map('intval',array_column($archive['messages'],'id')));
            test_assert_same([57,54],array_map('intval',array_column($forms->exportMessages(1,10,false,true,'',null,
                App\Services\FormInboxDateRange::fromInput('',''),''),'id')));
            $detail=$forms->workspace(1,10,submissionId:57,alertAttention:true,includeOlder:true);
            test_assert_same('sending',$detail['message']['email_state']);
            test_assert_same(false,$detail['message']['email_can_retry']);
            extract($detail);
            ob_start();
            require dirname(__DIR__,2).'/views/customer/message-detail.php';
            $html=(string)ob_get_clean();
            test_assert_true(str_contains($html,'started at least 15 minutes ago'));
            test_assert_true(str_contains($html,'alerts=attention#website-message-57'));
            test_assert_same($rowsBefore,$pdo->query('SELECT * FROM form_delivery_intents')->fetchAll(PDO::FETCH_ASSOC));
        } finally {
            $fixture->cleanup();
        }
    },
    'Messages refuse foreign revoked absent and malformed page ownership without exposing submissions' => static function (): void {
        [$fixture,$app,$pdo]=site_messages_fixture();try {
            test_assert_throws(static fn()=>$app->forms()->workspace(2,10),RuntimeException::class);
            test_assert_throws(static fn()=>$app->forms()->workspace(1,999),RuntimeException::class);
            test_assert_throws(static fn()=>$app->forms()->workspace(1,10,null,999),RuntimeException::class);
            test_assert_throws(static fn()=>$app->forms()->workspace(1,10,0),RuntimeException::class);
            $pdo->exec('UPDATE website_pages SET website_id=999');
            test_assert_same([],$app->forms()->workspace(1,10)['messages']);
            test_assert_same([],$app->forms()->recentForWebsite(20));
            test_assert_same([],$app->services()->forCustomer(1,10)['website']['recent_submissions']);
            test_assert_throws(static fn()=>$app->forms()->workspace(1,10,null,57),RuntimeException::class);
            $pdo->exec("UPDATE services SET status='suspended'");test_assert_same([],$app->forms()->workspace(1,10)['messages']);
            $pdo->exec('UPDATE services SET customer_id=2');test_assert_throws(static fn()=>$app->forms()->workspace(1,10),RuntimeException::class);$pdo->exec('UPDATE services SET customer_id=1');
            $pdo->exec("UPDATE services SET status='active'; DELETE FROM websites");test_assert_throws(static fn()=>$app->forms()->workspace(1,10),RuntimeException::class);
        } finally {$fixture->cleanup();}
    },
    'Messages HTML provides truthful readable navigation and escapes hostile stored text' => static function (): void {
        [$fixture,$app,$pdo]=site_messages_fixture();try {
            $pdo->exec("UPDATE website_form_submissions SET submitted_name='<script>name</script>',submitted_email='javascript:alert(1)',submitted_message='<b>hello</b>' WHERE id=57");
            $context=$app->forms()->workspace(1,10,58,57);extract($context);
            ob_start();require dirname(__DIR__,2).'/views/customer/message-detail.php';$html=ob_get_clean();
            test_assert_true(!str_contains($html,'<script>') && !str_contains($html,'<b>hello</b>'));
            test_assert_true(str_contains($html,'&lt;b&gt;hello&lt;/b&gt;') && str_contains($html,'white-space: pre-wrap'));
            test_assert_true(!str_contains($html,'mailto:') && !str_contains($html,'PRIVATE-IP'));
            test_assert_true(str_contains($html,'/forms?before=58') && str_contains($html,'Edit website'));
            test_assert_true(str_contains($html,'No email status recorded') && str_contains($html,'saved in your inbox'));
            $pdo->exec('UPDATE websites SET builder_enrolled=0');$context=$app->forms()->workspace(1,10);extract($context);
            ob_start();require dirname(__DIR__,2).'/views/customer/messages-index.php';$html=ob_get_clean();
            test_assert_true(!str_contains($html,'Edit website'));test_assert_true(str_contains($html,'Older messages') && str_contains($html,'min-height: 44px'));
            $pdo->exec('DELETE FROM website_form_submissions');$context=$app->forms()->workspace(1,10);extract($context);
            ob_start();require dirname(__DIR__,2).'/views/customer/messages-index.php';$html=ob_get_clean();test_assert_true(str_contains($html,'No messages yet') && str_contains($html,'Website overview'));
        } finally {$fixture->cleanup();}
    },
    'Authorized controller renders list and detail from real scoped fixture and preserves cursor' => static function (): void {
        [$fixture,$real,$pdo]=site_messages_fixture();try {
            $auth=new class extends App\Services\AuthService {
                public function __construct() {}
                public function user(): ?array {return ['id'=>1,'customer_id'=>1];}
                public function hasRole(string $role): bool {return false;}
            };
            $app=new class($auth,$real->forms()) extends App\Application {
                public array $captured=[];
                public function __construct(private readonly App\Services\AuthService $fake,private readonly App\Services\FormService $formService) {parent::__construct([]);}
                public function auth(): App\Services\AuthService {return $this->fake;}
                public function forms(): App\Services\FormService {return $this->formService;}
                public function render(string $template,array $data=[],int $status=200): App\Http\Response {$this->captured=[$template,$data,$status];return new App\Http\Response('fixture',$status);}
            };
            $before=$pdo->query('SELECT total_changes()')->fetchColumn();$controller=new App\Controllers\SiteWorkspaceController($app);
            $controller->messages(new App\Http\Request('GET','/services/10/forms',[],[],'',[],[],['id'=>'10']));
            test_assert_same('customer/messages-index',$app->captured[0]);test_assert_same(25,count($app->captured[1]['messages']));
            $controller->message(new App\Http\Request('GET','/services/10/forms/32',['before'=>'33'],[],'',[],[],['id'=>'10','submissionId'=>'32']));
            test_assert_same('customer/message-detail',$app->captured[0]);test_assert_same(32,(int)$app->captured[1]['message']['id']);test_assert_same(33,$app->captured[1]['before']);
            $pdo->exec('UPDATE services SET customer_id=2 WHERE id=10');
            $controller->message(new App\Http\Request('GET','/services/10/forms/32',[],[],'',[],[],['id'=>'10','submissionId'=>'32']));
            test_assert_same(['customer/messages-unavailable',[],404],$app->captured);test_assert_same((int)$before+1,(int)$pdo->query('SELECT total_changes()')->fetchColumn());
        }finally{$fixture->cleanup();}
    },
    'Message controller guards precede queries and malformed links show no raw error' => static function (): void {
        foreach([null,['id'=>1,'customer_id'=>1]] as $user) {
            $auth=new class($user) extends App\Services\AuthService {
                public function __construct(private readonly ?array $fake) {}
                public function user(): ?array {return $this->fake;}
                public function hasRole(string $role): bool {return false;}
            };
            $app=new class($auth) extends App\Application {
                public array $captured=[];
                public function __construct(private readonly App\Services\AuthService $fake) {parent::__construct([]);}
                public function auth(): App\Services\AuthService {return $this->fake;}
                public int $formCalls=0;
                public function forms(): App\Services\FormService {$this->formCalls++;throw new RuntimeException('DO-NOT-EXPOSE database failure');}
                public function render(string $template,array $data=[],int $status=200): App\Http\Response {$this->captured=[$template,$data,$status];return new App\Http\Response('fixture',$status);}
            };
            $controller=new App\Controllers\SiteWorkspaceController($app);
            $controller->messages(new App\Http\Request('GET','/services/10/forms',['before'=>['bad']],[],'',[],[],['id'=>'10']));
            test_assert_same($user===null ? [] : ['customer/messages-unavailable',[],404],$app->captured);
            test_assert_same(0,$app->formCalls);
            if($user!==null) {foreach(['0','-1','1e2','999999999999999999999999'] as $cursor) {
                $controller->messages(new App\Http\Request('GET','/services/10/forms',['before'=>$cursor],[],'',[],[],['id'=>'10']));test_assert_same(['customer/messages-unavailable',[],404],$app->captured);
            }test_assert_same(0,$app->formCalls);
                $controller->messages(new App\Http\Request('GET','/services/10/forms',[],[],'',[],[],['id'=>'10']));
                test_assert_same(1,$app->formCalls);test_assert_same(['customer/messages-unavailable',[],404],$app->captured);
            }
        }
    },
    'Message search matches literal sender email and body without widening private projections' => static function (): void {
        [$fixture,$app,$pdo]=site_messages_fixture();
        try {
            $pdo->exec("UPDATE website_form_submissions SET submitted_name='Rare sender' WHERE id=57;
                UPDATE website_form_submissions SET submitted_email='unique@example.test' WHERE id=56;
                UPDATE website_form_submissions SET submitted_message='A 100%_! request' WHERE id=55;");
            foreach (['Rare sender'=>57,'unique@example.test'=>56,'100%_!'=>55] as $search=>$id) {
                $context=$app->forms()->workspace(1,10,null,null,false,false,$search);
                test_assert_same([$id],array_map('intval',array_column($context['messages'],'id')));
                test_assert_true(!array_key_exists('submitted_email',$context['messages'][0]));
                test_assert_true(!array_key_exists('submitted_message',$context['messages'][0]));
            }
            test_assert_same([], $app->forms()->workspace(1,10,null,null,false,false,"' OR 1=1 --")['messages']);
            test_assert_throws(fn()=>$app->forms()->workspace(2,10,null,null,false,false,'Rare sender'),RuntimeException::class);
            $pdo->exec('UPDATE services SET customer_id=2 WHERE id=10');
            test_assert_throws(fn()=>$app->forms()->workspace(1,10,null,null,false,false,'Rare sender'),RuntimeException::class);
        } finally {$fixture->cleanup();}
    },
    'Message search intersects archive alert filters and cursors before limiting rows' => static function (): void {
        [$fixture,$app,$pdo]=site_messages_fixture();
        try {
            $pdo->exec("UPDATE website_form_submissions SET inbox_archived_at=NOW() WHERE id=57;
                INSERT INTO form_delivery_intents (submission_id,website_id,service_id,customer_id,recipient,config_revision,state,created_at,updated_at)
                VALUES (56,20,10,1,'fixture@example.test',1,'unknown',NOW(),NOW()),
                       (57,20,10,1,'fixture@example.test',1,'failed_preflight',NOW(),NOW());");
            $forms=$app->forms();
            $context=$forms->workspace(1,10,null,null,false,false,'Visitor');
            test_assert_same(range(56,32),array_map('intval',array_column($context['messages'],'id')));
            test_assert_same(32,$context['nextBefore']);
            test_assert_same(range(31,7),array_map('intval',array_column($forms->workspace(1,10,32,null,false,false,'Visitor')['messages'],'id')));
            test_assert_same([56],array_map('intval',array_column($forms->workspace(1,10,null,null,false,true,'Visitor')['messages'],'id')));
            test_assert_same([57],array_map('intval',array_column($forms->workspace(1,10,null,null,true,true,'Visitor')['messages'],'id')));
            $context=$forms->workspace(1,10,null,57,true,true,'Visitor');
            extract($context, EXTR_SKIP);
            ob_start();require dirname(__DIR__,2).'/views/customer/message-detail.php';$html=(string)ob_get_clean();
            test_assert_true(str_contains($html,'view=archived&amp;alerts=attention&amp;q=Visitor'));
            test_assert_true(!str_contains($html,'#website-message-57'));
        } finally {$fixture->cleanup();}
    },
    'Message search rejects malformed input and preserves zero and Unicode terms' => static function (): void {
        foreach ([[],null,123,"bad\ntext","\xff",str_repeat('é',121)] as $input) {
            test_assert_same(null, \App\Services\FormService::messageSearch($input));
        }
        test_assert_same('0', \App\Services\FormService::messageSearch('0'));
        test_assert_same(str_repeat('é',120), \App\Services\FormService::messageSearch(str_repeat('é',120)));
        test_assert_same('sender', \App\Services\FormService::messageSearch(' sender '));
        test_assert_same('', \App\Services\FormService::messageSearch('  '));
    },
    'Messages can be filtered by original page even after that page was removed' => static function (): void {
        [$fixture,$app,$pdo]=site_messages_fixture();
        try {
            $pdo->exec("UPDATE website_form_submissions SET page_id=NULL,source_page_id=999,source_page_title='Removed contact page' WHERE id=57");
            $forms=$app->forms();
            $list=$forms->workspace(1,10,null,null,false,false,'',999);
            test_assert_same([57],array_map('intval',array_column($list['messages'],'id')));
            test_assert_same([], $forms->workspace(1,10,57,null,false,false,'',999)['messages']);
            $first=$forms->workspace(1,10,null,null,false,false,'',(int)$fixture->contactPageId);
            test_assert_same(range(56,32),array_map('intval',array_column($first['messages'],'id')));
            test_assert_same(32,$first['nextBefore']);
            $detail=$forms->workspace(1,10,null,57,false,false,'',999);
            test_assert_same(999,(int)$detail['message']['recorded_page_id']);
            extract($detail,EXTR_SKIP);
            ob_start();require dirname(__DIR__,2).'/views/customer/message-detail.php';$html=(string)ob_get_clean();
            test_assert_true(str_contains($html,'source_page=999'));
            test_assert_true(str_contains($html,'Messages from this page in this folder'));
            test_assert_true(str_contains($html,'Removed contact page'));
            $pdo->exec("UPDATE website_form_submissions SET inbox_archived_at=NOW() WHERE id=57;
                INSERT INTO form_delivery_intents (submission_id,website_id,service_id,customer_id,recipient,config_revision,state,created_at,updated_at)
                VALUES(57,20,10,1,'fixture@example.test',1,'unknown',NOW(),NOW());");
            test_assert_same([], $forms->workspace(1,10,null,null,false,false,'',999)['messages']);
            test_assert_same([57],array_map('intval',array_column($forms->workspace(1,10,null,null,true,true,'Visitor',999)['messages'],'id')));
            test_assert_throws(fn()=>$forms->workspace(2,10,null,null,true,true,'',999),RuntimeException::class);
            test_assert_throws(fn()=>$forms->workspace(1,10,null,null,false,false,'',0),RuntimeException::class);
        } finally {$fixture->cleanup();}
    },
    'Review queues bind the current receipt, tenant, filters and next match to the saved revision' => static function (): void {
        [$fixture, $app, $db] = site_messages_fixture();
        try {
            site_messages_review_actors($db);
            $db->exec("UPDATE website_form_submissions SET submitted_name = 'Group 100%' WHERE id IN (57,56,55,54,53,52,51,50,49,48);
                UPDATE website_form_submissions SET submitted_name = 'Group 1000' WHERE id=56;
                UPDATE website_form_submissions SET inbox_reviewed_at=NOW() WHERE id=55;
                UPDATE website_form_submissions SET inbox_archived_at=NOW() WHERE id=54;
                UPDATE website_form_submissions SET website_id=21 WHERE id=53;
                UPDATE website_form_submissions SET created_at='2026-11-01 00:00:00' WHERE id=52;
                UPDATE website_form_submissions SET page_id=NULL,source_page_id=999,source_page_title='Other' WHERE id=51;
                UPDATE website_form_submissions SET source_page_id=page_id,page_id=NULL,source_page_title='Original' WHERE id=49;
                INSERT INTO form_delivery_intents (submission_id,website_id,service_id,customer_id,recipient,config_revision,state,created_at,updated_at)
                    SELECT id,website_id,10,1,'fixture@example.test',1,'unknown',NOW(),NOW()
                    FROM website_form_submissions WHERE id BETWEEN 49 AND 56 AND id<>50");
            $dates = App\Services\FormInboxDateRange::fromInput('2026-10-31', '2026-10-31');
            $queue = new App\Services\FormReviewQueue(false, true, 58, $fixture->contactPageId, $dates, '100%');
            $forms = $app->forms();
            $result = $forms->workspace(1, 10, 58, null, false, true, '100%', $fixture->contactPageId, $dates, 'needs');
            test_assert_same([57,49], array_map('intval', array_column($result['messages'], 'id')));
            test_assert_same(['status'=>'unavailable'], $forms->reviewAndContinue(2, 10, 57, 2, 0, $queue));
            test_assert_same(['status'=>'unavailable'], $forms->reviewAndContinue(1, 10, 57, 2, 0, $queue));
            test_assert_same(['status'=>'unavailable'], $forms->reviewAndContinue(1, 10, 53, 1, 0, $queue));
            foreach ([56,54,52,51,50] as $outside) {
                test_assert_same(['status'=>'outside'], $forms->reviewAndContinue(1, 10, $outside, 1, 0, $queue));
            }
            $olderPage = new App\Services\FormReviewQueue(false, true, 57, null, $dates, '');
            test_assert_same(['status'=>'outside'], $forms->reviewAndContinue(1, 10, 57, 1, 0, $olderPage));
            test_assert_same(0, (int)$db->query('SELECT SUM(inbox_revision) FROM website_form_submissions')->fetchColumn());
            test_assert_same(['status'=>'saved','next'=>49], $forms->reviewAndContinue(1, 10, 57, 1, 0, $queue));
            test_assert_same(['status'=>'stale'], $forms->reviewAndContinue(1, 10, 57, 1, 0, $queue));
            test_assert_same(null, $forms->workspace(1, 10, submissionId:49)['message']['inbox_reviewed_at']);
            $db->exec("CREATE TRIGGER reject_queue_audit BEFORE INSERT ON audit_logs BEGIN SELECT RAISE(ABORT,'fixture'); END");
            test_assert_throws(fn() => $forms->reviewAndContinue(1, 10, 49, 1, 0, $queue), RuntimeException::class);
            $db->exec('DROP TRIGGER reject_queue_audit');
            test_assert_same(['status'=>'saved','next'=>null], $forms->reviewAndContinue(1, 10, 49, 1, 0, $queue));
            $archive = new App\Services\FormReviewQueue(true, true, null, null, $dates, '');
            test_assert_same(['status'=>'saved','next'=>null], $forms->reviewAndContinue(1, 10, 54, 1, 0, $archive));
            test_assert_same(54, (int)$forms->workspace(1, 10, archiveView:true, review:'reviewed')['messages'][0]['id']);
            test_assert_same(3, (int)$db->query("SELECT COUNT(*) FROM audit_logs WHERE action='forms.message_reviewed'")->fetchColumn());
            test_assert_same(0, (int)$db->query("SELECT COUNT(*) FROM jobs")->fetchColumn());
        } finally { $fixture->cleanup(); }
    },
    'Review is explicit, filterable before paging, and separate from archive and delivery' => static function (): void {
        [$fixture,$app,$db]=site_messages_fixture();
        try {
            site_messages_review_actors($db);
            $forms=$app->forms();
            $detail=$forms->workspace(1,10,submissionId:57);
            test_assert_same(null,$detail['message']['inbox_reviewed_at'],'GET does not mark anything reviewed.');
            test_assert_same('unavailable',$forms->changeReviewStatus(2,10,57,2,0,true));
            $db->exec('INSERT INTO user_roles VALUES (1,2)');
            test_assert_same('unavailable',$forms->changeReviewStatus(1,10,57,1,0,true));
            $db->exec('DELETE FROM user_roles WHERE role_id=2');
            test_assert_same('saved',$forms->changeReviewStatus(1,10,57,1,0,true));
            test_assert_same('stale',$forms->changeReviewStatus(1,10,57,1,0,false));
            test_assert_same('stale',$forms->changeInboxStatus(1,10,57,1,0,true));
            test_assert_same('unknown',$forms->workspace(1,10,submissionId:57)['message']['email_state']);
            test_assert_same('unknown',$db->query('SELECT state FROM form_delivery_intents WHERE submission_id=57')->fetchColumn());
            $db->exec("UPDATE website_form_submissions SET inbox_reviewed_at=NOW() WHERE id<=30");
            $reviewed=$forms->workspace(1,10,review:'reviewed');
            test_assert_same([57,...range(30,7)],array_map('intval',array_column($reviewed['messages'],'id')));
            test_assert_same(7,$reviewed['nextBefore']);
            test_assert_same(range(6,1),array_map('intval',array_column($forms->workspace(1,10,before:7,review:'reviewed')['messages'],'id')));
            test_assert_same(56,(int)$forms->workspace(1,10,review:'needs')['messages'][0]['id']);
            test_assert_same(57,$reviewed['folderCounts']['inbox'],'Folder totals do not change when filtered.');
            test_assert_same('saved',$forms->changeInboxStatus(1,10,57,1,1,true));
            test_assert_same([57],array_map('intval',array_column($forms->workspace(1,10,archiveView:true,alertAttention:true,review:'reviewed')['messages'],'id')));
            $db->exec("CREATE TRIGGER reject_review_audit BEFORE INSERT ON audit_logs WHEN NEW.action='forms.message_review_reopened'
                BEGIN SELECT RAISE(ABORT,'fixture audit fault'); END");
            test_assert_throws(fn()=>$forms->changeReviewStatus(1,10,57,1,2,false),RuntimeException::class);
            $current=$forms->workspace(1,10,submissionId:57)['message'];
            test_assert_true($current['inbox_reviewed_at']!==null && $current['inbox_archived_at']!==null);
            test_assert_same(2,(int)$current['inbox_revision']);
            $db->exec('DROP TRIGGER reject_review_audit');
            test_assert_same('saved',$forms->changeReviewStatus(1,10,57,1,2,false));
            test_assert_same([57],array_map('intval',array_column($forms->workspace(1,10,archiveView:true,review:'needs')['messages'],'id')));
            test_assert_same(2,(int)$db->query("SELECT COUNT(*) FROM audit_logs WHERE action IN ('forms.message_reviewed','forms.message_review_reopened')")->fetchColumn());
            test_assert_same(0,(int)$db->query('SELECT COUNT(*) FROM jobs')->fetchColumn());
        } finally { $fixture->cleanup(); }
    },
];
