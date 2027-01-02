<?php
declare(strict_types=1);

/** Disposable SQLite authority records; rendering never invokes billing operations. */
function staff_billing_view_fixture():array
{
    $app=new App\Application(['db'=>['dsn'=>'sqlite::memory:','user'=>'','pass'=>'','options'=>[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]]]);
    $pdo=$app->db()->pdo();
    $pdo->exec("CREATE TABLE platform_owner(singleton INTEGER PRIMARY KEY,user_id INTEGER);INSERT INTO platform_owner VALUES(1,1);
        CREATE TABLE users(id INTEGER PRIMARY KEY,is_active INTEGER);INSERT INTO users VALUES(1,1),(2,1),(3,1);
        CREATE TABLE roles(id INTEGER PRIMARY KEY,name TEXT);INSERT INTO roles VALUES(1,'admin');
        CREATE TABLE user_roles(user_id INTEGER,role_id INTEGER);INSERT INTO user_roles VALUES(1,1),(2,1),(3,1);
        CREATE TABLE platform_super_admin_grants(user_id INTEGER PRIMARY KEY);INSERT INTO platform_super_admin_grants VALUES(2)");
    $service=['id'=>21,'customer_name'=>'Synthetic customer','name'=>'Existing custom hosting','product_name'=>'Website hosting','plan_name'=>'Hosting plan',
        'status'=>'active','billing_status'=>'unpaid','builder_enabled'=>0,'suspension_reason'=>null,'suspended_at'=>null,'website'=>null,
        'domains'=>[],'dns_records'=>[],'events'=>[],'provisioning_steps'=>[],'certificates'=>[],'backups'=>[],'backup_restores'=>[],
        'mailboxes'=>[],'email_accounts'=>0,'mail_settings'=>['hostname'=>'mail.example.test','security'=>'TLS'],'mail_forwarders'=>[]];
    return ['app'=>$app,'pdo'=>$pdo,'service'=>$service];
}

/** @param array<mixed> $fixture */
function staff_billing_view_render(array $fixture,int $actor):string
{
    return (static function(array $fixture,int $actor):string {
        $app=$fixture['app'];$authUser=['id'=>$actor,'roles'=>['admin']];$service=$fixture['service'];
        $initialWaiverInvoice = [
            'id'=>81, 'total_amount'=>'12.50', 'review'=>str_repeat('a', 64),
            'renewal_amount'=>'15.00', 'renewal_quantity'=>3, 'renewal_unit'=>'5.00',
            'interval'=>'month', 'interval_count'=>1,
        ];
        ob_start();try {require dirname(__DIR__,2).'/views/admin/service-detail.php';return (string)ob_get_contents();}finally{ob_end_clean();}
    })($fixture,$actor);
}

return [
    'Staff invoice waiver affordance matches current owner delegate and read-only access without changing its native confirmation' => static function():void {
        $prior=$_SESSION??null;$_SESSION=['_csrf_token'=>'staff-billing-view-token'];$f=staff_billing_view_fixture();
        try {
            $before=$f['pdo']->query('SELECT * FROM users ORDER BY id')->fetchAll();
            foreach([1=>true,2=>true,3=>false] as $actor=>$canWaive) {
                $html=staff_billing_view_render($f,$actor);$dom=new DOMDocument();$previous=libxml_use_internal_errors(true);
                try {$dom->loadHTML($html,LIBXML_NONET);$xpath=new DOMXPath($dom);$forms=$xpath->query('//form[@action="/admin/services/21/waive-initial-invoice"]');
                    test_assert_same($canWaive?1:0,$forms->length);
                    $summary = $xpath->evaluate('normalize-space(//*[@id="waiver-amounts"])');
                    test_assert_true(str_contains($summary, 'One-time waiver $12.50 USD'));
                    test_assert_true(str_contains($summary, 'Saved renewal $15.00 USD per month'));
                    test_assert_true(str_contains($summary, '3 inboxes at $5.00 USD each'));
                    if($canWaive) {
                        test_assert_same(str_repeat('a', 64), $xpath->evaluate('string(//form//input[@name="waiver_review"][@type="hidden"]/@value)'));
                        test_assert_same('waiver-amounts', $xpath->evaluate('string(//form//input[@name="confirm_waiver"]/@aria-describedby)'));
                        test_assert_same(1,$xpath->query('//form[@action="/admin/services/21/waive-initial-invoice"][@method="post"]//input[@name="_csrf"][@value="staff-billing-view-token"]')->length);
                        test_assert_same(1,$xpath->query('//form[@action="/admin/services/21/waive-initial-invoice"]//input[@name="invoice_id"][@value="81"]')->length);
                        test_assert_same(1,$xpath->query('//form[@action="/admin/services/21/waive-initial-invoice"]//input[@name="reason"][@maxlength="280"][@required]')->length);
                        test_assert_same(1,$xpath->query('//form[@action="/admin/services/21/waive-initial-invoice"]//input[@name="confirm_waiver"][@value="1"][@type="checkbox"][@required]')->length);
                    }else{
                        test_assert_true(str_contains($html,'Your current staff access can review this invoice but cannot waive it.'));
                        test_assert_same(0,$xpath->query('//form')->length);
                    }
                }finally{libxml_clear_errors();libxml_use_internal_errors($previous);}
                test_assert_true(str_contains($html,'Future renewals are not waived.'));
            }
            test_assert_same($before,$f['pdo']->query('SELECT * FROM users ORDER BY id')->fetchAll());
        }finally{if($prior===null)unset($_SESSION);else $_SESSION=$prior;}
    },
    'Staff invoice controls disappear after current authority is inactive or the session switches into a customer preview' => static function():void {
        $prior=$_SESSION??null;$_SESSION=['_csrf_token'=>'staff-billing-view-token'];$f=staff_billing_view_fixture();
        try {
            foreach([1,2] as $actor) {
                $f['pdo']->exec('UPDATE users SET is_active=0 WHERE id='.$actor);
                test_assert_true(!str_contains(staff_billing_view_render($f,$actor),'/waive-initial-invoice'));
                $f['pdo']->exec('UPDATE users SET is_active=1 WHERE id='.$actor);
            }
            $_SESSION['admin_customer_preview']=['customer_id'=>1];
            test_assert_true(!str_contains(staff_billing_view_render($f,1),'/waive-initial-invoice'));
        }finally{if($prior===null)unset($_SESSION);else $_SESSION=$prior;}
    },
];
