<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);
require dirname(__DIR__).'/bootstrap.php';
require_once dirname(__DIR__).'/Support/AdminServiceReviewFixture.php';
$fixture=admin_service_review_fixture();
try{
    $pdo=$fixture->pdo;$pdo->exec('PRAGMA query_only=OFF');
    $pdo->exec("UPDATE plans SET billing_model=NULL,billing_unit_amount=NULL,free_website_signup=0 WHERE id=1;
        INSERT INTO products VALUES(2,'Business email','Mailboxes for an active website.','email_service',1);
        INSERT INTO plans VALUES(2,2,'Per inbox',10,10,0,1,4.17,'email_per_inbox_month',4.17,'USD',0,0);
        UPDATE services SET status='active',name='Harbor Workshop and Design' WHERE id=11;
        INSERT INTO domains(id,customer_id,service_id,domain_name,is_primary,status) VALUES
          (101,2,11,'private-domain.invalid',1,'active'),(102,1,11,'alias.invalid',0,'active');
        INSERT INTO services(id,customer_id,name,status,service_type,plan_id,billing_status) VALUES
          (41,1,'Maple Studio North','active','website_hosting',1,'paid'),
          (42,1,'Unavailable workshop','suspended','website_hosting',1,'overdue'),
          (43,2,'PRIVATE_FOREIGN_HOSTING','active','website_hosting',1,'paid');");
    $mode=$argv[1]??'multiple';$fixture->actor=1;
    if($mode==='duplicate')$pdo->exec("UPDATE services SET name='Harbor Workshop and Design' WHERE id=41;
        INSERT INTO domains(id,customer_id,service_id,domain_name,is_primary,status) VALUES
          (103,1,41,'first.invalid',1,'active'),(104,1,41,'second.invalid',1,'active');");
    if($mode==='single')$pdo->exec("UPDATE services SET status='suspended' WHERE id=41");
    if($mode==='none')$pdo->exec("UPDATE services SET status='suspended' WHERE customer_id=1 AND service_type='website_hosting'");
    if($mode==='invalid-rate')$pdo->exec("UPDATE plans SET currency='EUR' WHERE id=2");
    parse_str($argv[2]??'',$query);
    $before=$pdo->query('SELECT total_changes()')->fetchColumn();$pdo->exec('PRAGMA query_only=ON');
    [$status,$headers,$body]=$fixture->dispatch('GET','/catalog',query:$query);
    test_assert_same($before,$pdo->query('SELECT total_changes()')->fetchColumn());
    test_assert_same(0,$fixture->observer->calls);
    echo json_encode(['status'=>$status,'headers'=>$headers,'body'=>$body],JSON_THROW_ON_ERROR);
}finally{$fixture->close();}
