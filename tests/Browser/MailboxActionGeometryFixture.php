<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);
require dirname(__DIR__).'/bootstrap.php';
require_once dirname(__DIR__).'/Support/AdminServiceReviewFixture.php';
$fixture=admin_service_review_fixture();
try{
    $pdo=$fixture->pdo;$pdo->exec('PRAGMA query_only=OFF');
    $pdo->exec("ALTER TABLE backups ADD COLUMN backup_type TEXT;
        ALTER TABLE jobs ADD COLUMN status TEXT;
        ALTER TABLE domains ADD COLUMN delegation_error TEXT;
        ALTER TABLE domains ADD COLUMN delegation_checked_at TEXT;
        ALTER TABLE mailboxes ADD COLUMN email_address TEXT;
        ALTER TABLE mailboxes ADD COLUMN display_name TEXT;
        ALTER TABLE mailboxes ADD COLUMN quota_mb INTEGER DEFAULT 1024;
        ALTER TABLE mailboxes ADD COLUMN provisioned_at TEXT;
        ALTER TABLE mailboxes ADD COLUMN mailbox_path TEXT;
        ALTER TABLE mailboxes ADD COLUMN service_hold INTEGER DEFAULT 0;
        ALTER TABLE mailboxes ADD COLUMN last_error TEXT;
        ALTER TABLE mailboxes ADD COLUMN responder_enabled INTEGER DEFAULT 0;
        ALTER TABLE mailboxes ADD COLUMN responder_subject TEXT;
        ALTER TABLE mailboxes ADD COLUMN responder_message TEXT;
        ALTER TABLE services ADD COLUMN purchased_mailbox_slots INTEGER;
        ALTER TABLE certificates ADD COLUMN common_name TEXT;
        ALTER TABLE certificates ADD COLUMN provider TEXT;
        ALTER TABLE certificates ADD COLUMN issued_at TEXT;
        ALTER TABLE certificates ADD COLUMN expires_at TEXT;
        ALTER TABLE certificates ADD COLUMN last_error TEXT;
        INSERT INTO products VALUES(2,'Business Email','','email_service',1);
        INSERT INTO plans VALUES(2,2,'Four mailboxes',10,4,0,1,19,'monthly',1900,'USD',0,0);
        UPDATE services SET status='active',service_type='email_service',name='Business email',plan_id=2 WHERE id=11;
        UPDATE domains SET domain_name='custom.example.invalid',status='dns_ready',delegation_checked_at='2026-12-07 02:15:00' WHERE service_id=11;
        DELETE FROM provisioning_steps WHERE service_id=11;
        INSERT INTO mailboxes(id,status,service_id,domain_id,email_address,display_name,provisioned_at,mailbox_path,responder_enabled,responder_subject,responder_message)
          VALUES(31,'active',11,31,'office@custom.example.invalid','Office reception','2026-12-07 02:15:00','/fixture/mail/31',1,'On leave','Returning Monday.'),
          (32,'suspended',11,31,'billing@custom.example.invalid','Billing department','2026-12-07 02:15:00','/fixture/mail/32',0,'',''),
          (33,'failed',11,31,'support@custom.example.invalid','Support desk',NULL,NULL,0,'',''),
          (34,'active',11,31,'sales@custom.example.invalid','Sales and estimating','2026-12-07 02:15:00','/fixture/mail/34',0,'',''),
          (35,'active',12,32,'private@foreign.example.invalid','PRIVATE_FOREIGN_MAILBOX',NULL,NULL,0,'','');
        UPDATE mailboxes SET service_hold=1 WHERE id=34;
        UPDATE mailboxes SET last_error='PRIVATE_SYNTHETIC_ERROR' WHERE id=33;");
    if (($argv[1] ?? '') === 'webmail') {
        require __DIR__ . '/webmail-fixture.php';
        return;
    }
    $mode=$argv[1]??'owner';$fixture->actor=$mode==='foreign'?2:1;
    if($mode==='held')$pdo->exec("UPDATE services SET status='suspended',suspension_reason='Account review' WHERE id=11");
    // Service details verify the saved terms before displaying an allowance.
    // Keep these additions outside the separate webmail fixture above.
    $pdo->exec("ALTER TABLE subscriptions ADD COLUMN billing_model TEXT;
        ALTER TABLE subscriptions ADD COLUMN billing_unit_amount TEXT;
        ALTER TABLE subscriptions ADD COLUMN billing_quantity INTEGER;
        ALTER TABLE subscriptions ADD COLUMN billing_interval TEXT;
        ALTER TABLE subscriptions ADD COLUMN interval_count INTEGER;
        ALTER TABLE subscriptions ADD COLUMN current_amount TEXT;
        ALTER TABLE subscriptions ADD COLUMN currency TEXT;");
    if ($mode === 'fixed') {
        $pdo->exec("UPDATE services SET purchased_mailbox_slots=4 WHERE id=11;
            INSERT INTO subscriptions (id,service_id,customer_id,billing_model,billing_unit_amount,
                billing_quantity,billing_interval,interval_count,current_amount,currency)
            VALUES (1,11,1,'email_per_inbox_month','4.75',4,'month',1,'19.00','USD');");
    } else {
        // A legacy plan includes its quota without a per-inbox subscription.
        $pdo->exec("UPDATE plans SET billing_model=NULL,billing_unit_amount=NULL WHERE id=2");
    }
    if($mode==='available')$pdo->exec("UPDATE plans SET email_accounts=6 WHERE id=2");
    parse_str($argv[2]??'',$query);
    $before=$pdo->query('SELECT total_changes()')->fetchColumn();$pdo->exec('PRAGMA query_only=ON');
    [$status,$headers,$body]=$fixture->dispatch('GET','/services/11',query:$query);
    test_assert_same($before,$pdo->query('SELECT total_changes()')->fetchColumn());
    test_assert_same(0,$fixture->observer->calls);
    echo json_encode(['status'=>$status,'headers'=>$headers,'body'=>$body],JSON_THROW_ON_ERROR);
}finally{$fixture->close();}
