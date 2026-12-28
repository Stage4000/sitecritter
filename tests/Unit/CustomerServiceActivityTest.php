<?php

declare(strict_types=1);

use App\Services\ServiceActivity;

return [
    'Stored activity transfers only one owned page and preserves exact category boundaries' => static function (): void {
        $pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
        $pdo->exec("CREATE TABLE services(id INTEGER PRIMARY KEY, customer_id INTEGER);
            CREATE TABLE service_events(id INTEGER PRIMARY KEY, service_id INTEGER, event_type TEXT COLLATE NOCASE, message TEXT, created_at TEXT);
            INSERT INTO services VALUES(10,1),(11,2);");
        $write = $pdo->prepare("INSERT INTO service_events VALUES(?,?,?,?,?)");
        $now = '2026-12-06';
        $known = ['website_restore_applied','website_published','ssl_renewed','email_failed','invoice_paid','future_event','BACKUP_completed','backupXcompleted','raw_hosting_prepaid','RAW_HOSTING_PREPAID','raw_hosting_prepaid_other'];
        $all = [];
        for ($id=1; $id<=1203; $id++) {
            $type = $known[$id-1] ?? 'backup_completed';
            $message = 'Update '.$id;
            $write->execute([$id,10,$type,$message,$now]);
            $all[] = ['event_type'=>$type,'message'=>$message,'created_at'=>$now];
        }
        $write->execute([1204,11,'backup_completed','Foreign activity',$now]);
        $write->execute([1205,11,'raw_hosting_prepaid','Foreign initial payment record',$now]);
        $pdo->exec('PRAGMA query_only=ON');
        foreach ([null,'backup','domains','web','billing','mail','other',['mail'],'invalid'] as $category) {
            foreach ([null,'1','2','9999999', '9223372036854775807'] as $page) {
                $expected = ServiceActivity::browse(array_reverse($all), $category, $page);
                $result = ServiceActivity::storedPage($pdo,1,10,$category,$page);
                test_assert_same($expected, $result);
                test_assert_true(count($result['rows']) <= 15);
            }
        }
        test_assert_same(['Update 9', 'Update 5'],
            array_column(ServiceActivity::storedPage($pdo,1,10,'billing',1)['rows'], 'message'));
        test_assert_same(['Update 11', 'Update 10', 'Update 8', 'Update 7', 'Update 6'],
            array_column(ServiceActivity::storedPage($pdo,1,10,'other',1)['rows'], 'message'));
        test_assert_same(0,ServiceActivity::storedPage($pdo,2,10,'billing',1)['count']);
        test_assert_same(0,ServiceActivity::storedPage($pdo,1,11,'billing',1)['count']);
        test_assert_same(0,ServiceActivity::storedPage($pdo,2,10,null,null)['count']);
        test_assert_same(0,ServiceActivity::storedPage($pdo,1,11,null,null)['count']);
        test_assert_true(ServiceActivity::hasRawPrepayment(['raw_prepaid_marker_count'=>'1','events'=>[]]));
        test_assert_true(!ServiceActivity::hasRawPrepayment(['raw_prepaid_marker_count'=>2,'events'=>[$all[8]]]));
        test_assert_true(ServiceActivity::unavailable()['unavailable']);
    },
    'Activity totals cover all owned updates and distinguish publication, draft edits, forms and other records' => static function (): void {
        $pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
        $pdo->exec("CREATE TABLE services(id INTEGER PRIMARY KEY, customer_id INTEGER);
            CREATE TABLE service_events(id INTEGER PRIMARY KEY, service_id INTEGER, event_type TEXT COLLATE NOCASE, message TEXT, created_at TEXT);
            INSERT INTO services VALUES(10,1),(11,1),(12,2);
            INSERT INTO service_events VALUES(1,11,'page_saved','Other website','2026-01-01'),
                (2,12,'website_published','Other customer','2026-01-01');");
        $write = $pdo->prepare("INSERT INTO service_events(service_id,event_type,message,created_at) VALUES(10,?,?,?)");
        $types = array_merge(['website_published','page_created','template_applied','asset_uploaded','page_draft_restored',
            'site_import_completed','form_submission_received','mail_forwarder_created','website_restore_applied',
            'PAGE_saved','pageXsaved','asset_uploaded_other','form_submission_received_other'], array_fill(0, 30, 'page_saved'));
        $events = [];
        foreach ($types as $index => $type) {
            $events[] = $event = ['event_type'=>$type, 'message'=>'Update ' . $index, 'created_at'=>'2026-01-01'];
            $write->execute(array_values($event));
        }
        $pdo->exec('PRAGMA query_only=ON');
        $totals = [''=>43, 'web'=>2, 'pages'=>34, 'domains'=>0, 'backup'=>1, 'forms'=>1, 'billing'=>0, 'mail'=>1, 'other'=>4];
        foreach ($totals as $category => $total) {
            $stored = ServiceActivity::storedPage($pdo, 1, 10, $category, '999');
            test_assert_same($stored, ServiceActivity::browse(array_reverse($events), $category, '999'));
            test_assert_same($totals, $stored['counts']);
            test_assert_same($total, $stored['count']);
            test_assert_same($total, $stored['offset'] + count($stored['rows']));
            if ($category !== '' && $total > 0) {
                test_assert_same([$category], array_values(array_unique(array_column($stored['rows'], 'category'))));
            }
        }
        test_assert_same(['Update 5', 'Update 0'], array_column(ServiceActivity::storedPage($pdo,1,10,'web',1)['rows'], 'message'));
        test_assert_same(['Update 4','Update 3','Update 2','Update 1'], array_column(ServiceActivity::storedPage($pdo,1,10,'pages',3)['rows'], 'message'));
        foreach ([[2,10,'web'], [1,12,'web'], [1,10,['pages']], [1,10,'unknown']] as [$customer,$service,$category]) {
            $blocked = ServiceActivity::storedPage($pdo, $customer, $service, $category, '1');
            test_assert_same(0, array_sum($blocked['counts']));
            test_assert_same([], $blocked['rows']);
        }
    },
    'saved activity filters preserve order, window, and exact recovery category' => static function (): void {
        $events = [['event_type'=>'website_restore_applied','message'=>'Restored content','created_at'=>'2026-12-06']];
        for ($i=20; $i>=1; $i--) {
            $events[] = ['event_type'=>'backup_queued','message'=>'Backup '.$i,'created_at'=>'2026-12-06'];
        }
        $events[] = ['event_type'=>'website_published','message'=>'Published','created_at'=>'2026-12-06'];
        $events[] = ['event_type'=>'ssl_renewed','message'=>'Renewed','created_at'=>'2026-12-06'];
        $events[] = ['event_type'=>'future_event','message'=>'Other','created_at'=>'2026-12-06'];
        $events[] = ['event_type'=>['invalid']];
        $first = ServiceActivity::browse($events,'backup','1');
        test_assert_same(21,$first['count']);
        test_assert_same('Restored content',$first['rows'][0]['message']);
        test_assert_same(15,count($first['rows']));
        $second = ServiceActivity::browse($events,'backup','200000');
        test_assert_same(2,$second['page']);
        test_assert_same('Backup 6',$second['rows'][0]['message']);
        test_assert_same('Backup 1',$second['rows'][5]['message']);
        foreach (['web'=>'Published','domains'=>'Renewed','other'=>'Other'] as $category=>$message) {
            test_assert_same([$message],array_column(ServiceActivity::browse($events,$category, null)['rows'],'message'));
        }
        $invalid = ServiceActivity::browse($events,['backup'],[1]);
        test_assert_true($invalid['invalid']);
        test_assert_same([],$invalid['rows']);
    },
    'Paged customer activity never exposes raw historical mailbox diagnostics' => static function (): void {
        $pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
        $pdo->exec("CREATE TABLE services(id INTEGER PRIMARY KEY, customer_id INTEGER);
            CREATE TABLE service_events(id INTEGER PRIMARY KEY,service_id INTEGER,event_type TEXT,message TEXT,created_at TEXT);
            INSERT INTO services VALUES(10,1);
            INSERT INTO service_events VALUES(1,10,'mailbox_failed','synthetic private SQL detail','2026-12-06'),
                (2,10,' MAILBOX_RECONCILED_FAILED ','synthetic private storage path','2026-12-06'),
                (3,10,'backup_completed','Backup #3 completed.','2026-12-06');");
        $pdo->exec('PRAGMA query_only=ON');
        $messages = array_column(ServiceActivity::storedPage($pdo,1,10,null,null)['rows'],'message');
        test_assert_same(['Backup #3 completed.',App\Services\MailboxFailureCopy::STORAGE,App\Services\MailboxFailureCopy::SETUP],$messages);
        test_assert_same('synthetic private SQL detail',$pdo->query('SELECT message FROM service_events WHERE id=1')->fetchColumn());
    },
    'Older backup pages mask legacy completion text in stored and fallback activity' => static function (): void {
        $pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
        $pdo->exec("CREATE TABLE services(id INTEGER PRIMARY KEY, customer_id INTEGER);
            CREATE TABLE service_events(id INTEGER PRIMARY KEY,service_id INTEGER,event_type TEXT,message TEXT,created_at TEXT);
            INSERT INTO services VALUES(10,1),(11,2);");
        $events = [
            ['event_type'=>'backup_completed','message'=>'Backup created at /srv/private/SYNTHETIC_PAGED_BACKUP_PATH','created_at'=>'2026-12-06'],
            ['event_type'=>'backup_completed','message'=>'Backup #2 completed.','created_at'=>'2026-12-06'],
        ];
        $events = array_merge($events,array_fill(0,15,['event_type'=>'backup_queued','message'=>'Pending backup','created_at'=>'2026-12-07']));
        $insert = $pdo->prepare('INSERT INTO service_events VALUES(?,?,?,?,?)');
        foreach ($events as $i => $event) {
            $insert->execute([$i+1,10,$event['event_type'],$event['message'],$event['created_at']]);
        }
        $insert->execute([18,11,'backup_completed','Foreign backup','2026-12-08']);
        $pdo->exec('PRAGMA query_only=ON');
        foreach ([null,'backup'] as $category) {
            $page = ServiceActivity::storedPage($pdo,1,10,$category,'2');
            test_assert_same($page,ServiceActivity::browse(array_reverse($events),$category,'2'));
            test_assert_same(['Backup #2 completed.','A service backup completed. Review the saved backup records.'],array_column($page['rows'],'message'));
            test_assert_same(17,$page['count']);
        }
        test_assert_true(str_contains((string)$pdo->query('SELECT message FROM service_events WHERE id=1')->fetchColumn(),'SYNTHETIC_PAGED_BACKUP_PATH'));
    },
    'activity links preserve the same service and selected category and escape existing event text' => static function (): void {
        $service = ['id'=>17,'events'=>array_fill(0,18,['event_type'=>'backup_queued','message'=>'<script>fixture</script>','created_at'=>'2026-12-06'])];
        $activityCategoryInput = 'backup';
        ob_start();
        require dirname(__DIR__,2) . '/views/customer/partials/service-activity.php';
        $html=(string)ob_get_clean();
        test_assert_true(str_contains($html,'id="service-activity"'));
        test_assert_true(str_contains($html,'method="get" action="/services/17#service-activity"'));
        test_assert_true(str_contains($html,'href="/services/17?activity_category=backup&amp;activity_page=2#service-activity"'));
        test_assert_same(15,substr_count($html,'&lt;script&gt;fixture&lt;/script&gt;'));
        test_assert_true(!str_contains($html,'<script>fixture</script>'));
    },
    'Legacy backup activity hides server paths and keeps new backup numbers visible' => static function (): void {
        $service = ['id'=>17,'events'=>[
            ['event_type'=>'backup_completed','message'=>'Backup #31 completed.','created_at'=>'2026-12-06'],
            ['event_type'=>'backup_completed','message'=>'Backup created at /var/private/SYNTHETIC_BACKUP_PATH','created_at'=>'2026-12-06'],
            ['event_type'=>'backup_queued','message'=>'Backup #32 queued.','created_at'=>'2026-12-06'],
        ]];
        $activityCategoryInput = 'backup';
        ob_start();
        require dirname(__DIR__,2) . '/views/customer/partials/service-activity.php';
        $html = (string) ob_get_clean();
        test_assert_true(str_contains($html,'Backup #31 completed.'));
        test_assert_true(str_contains($html,'A service backup completed. Review the saved backup records.'));
        test_assert_true(str_contains($html,'Backup #32 queued.'));
        test_assert_true(!str_contains($html,'SYNTHETIC_BACKUP_PATH'));
    },
    'Activity failure and invalid input withhold counts and customer content while allowing recovery' => static function (): void {
        $service = ['id'=>17, 'events'=>[['event_type'=>'page_saved','message'=>'Hidden page','created_at'=>'2026-01-01']]];
        foreach ([ServiceActivity::unavailable(), ServiceActivity::browse($service['events'], '<script>unsafe</script>', 1)] as $serviceActivity) {
            ob_start();
            require dirname(__DIR__,2) . '/views/customer/partials/service-activity.php';
            $html = (string) ob_get_clean();
            test_assert_true(!str_contains($html, 'Hidden page') && !str_contains($html, '<script>unsafe'));
            test_assert_true(!str_contains($html, '<article') && !str_contains($html, 'All activity (0)'));
            test_assert_true(str_contains($html, $serviceActivity['invalid']
                ? 'href="/services/17#service-activity">Show all activity' : 'temporarily unavailable'));
        }
    },
    'Activity keeps updates with unusable dates but labels the time unavailable' => static function (): void {
        $service = ['id'=>17,'events'=>[
            ['event_type'=>'dns_ready','message'=>'Saved date only','created_at'=>'2026-12-06'],
            ['event_type'=>'dns_ready','message'=>'Saved offset time','created_at'=>'2026-12-05T19:25:00-05:00'],
            ['event_type'=>'dns_ready','message'=>'Unusable future date','created_at'=>'2099-12-06'],
            ['event_type'=>'dns_ready','message'=>'Unusable invalid date','created_at'=>'2026-02-31 15:25:00'],
        ]];
        ob_start();
        require dirname(__DIR__,2) . '/views/customer/partials/service-activity.php';
        $html = (string)ob_get_clean();
        test_assert_same(1, substr_count($html, 'Dec 6, 2026 · UTC'));
        test_assert_true(str_contains($html, '<time datetime="2026-12-06">Date only</time>') && !str_contains($html, '00:00:00 UTC'));
        test_assert_true(str_contains($html, '<time datetime="2026-12-06T00:25:00Z">00:25:00 UTC</time>'));
        test_assert_same(1, substr_count($html, 'Recorded date unavailable'));
        test_assert_same(2, substr_count($html, 'Recorded time unavailable'));
        test_assert_true(!str_contains($html, '2099-12-06') && !str_contains($html, '2026-02-31'));
        test_assert_true(str_contains($html, 'Unusable future date') && str_contains($html, 'Unusable invalid date'));
        test_assert_true(strpos($html, 'Saved date only') < strpos($html, 'Saved offset time'));
    },
];
