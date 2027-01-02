<?php

declare(strict_types=1);

use App\Services\DashboardServices;
use App\Services\OnboardingService;
use Tests\Support\DashboardServicesFixture;

require_once dirname(__DIR__) . '/Support/DashboardServicesFixture.php';

$dashboardDb = static function (): PDO {
    $db = new class extends PDO {
        public int $reads = 0;
        public function __construct()
        {
            parent::__construct('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        }
        public function prepare(string $query, array $options = []): PDOStatement|false
        {
            ++$this->reads;
            return parent::prepare($query, $options);
        }
    };
    DashboardServicesFixture::schema($db);
    $db->exec(<<<'SQL'
        INSERT INTO products VALUES (1,'Hosting'), (2,'Mail');
        INSERT INTO plans VALUES (1,1,'Studio',1,0), (2,2,'Business',0,0);
        INSERT INTO services(id,customer_id,plan_id,name,service_type,parent_service_id,purchased_mailbox_slots) VALUES
            (10,1,1,'Garden','website_hosting',NULL,NULL), (11,1,2,'Mail','email_service',10,2),
            (12,1,1,'First page','website_hosting',NULL,NULL), (13,1,1,'Import','website_hosting',NULL,NULL),
            (14,1,2,'Broken link','email_service',20,1), (20,2,1,'Private owner','website_hosting',NULL,NULL);
        INSERT INTO websites(id,service_id,name,builder_enrolled) VALUES
            (110,10,'Garden',1), (112,12,'First page',1), (113,13,'Import',1), (120,20,'Private site',1);
        INSERT INTO website_pages VALUES (1,110,'Details','/details',0,'2026-12-12 10:00:00'),
            (2,110,'Welcome','/',1,'2026-12-12 10:00:00'), (3,120,'Private title','/',1,'2026-12-15 10:00:00');
        INSERT INTO import_jobs VALUES (1,113),(2,113);
        INSERT INTO domains VALUES (1,10,1,'garden.invalid',1,'active',NULL),
            (2,10,1,'alias.invalid',0,'active',NULL), (3,10,2,'private.invalid',1,'active',NULL);
        INSERT INTO certificates VALUES (1,10,1,'pending','garden.invalid','internal-simulated',NULL,NULL,NULL),
            (2,10,1,'failed','garden.invalid','internal-simulated',NULL,NULL,'Private provider error');
        INSERT INTO mailboxes VALUES (1,11,'active',0),(2,11,'active',0);
        INSERT INTO mail_forwarders VALUES (1,11,'paused'), (2,11,'active');
    SQL);
    return $db;
};

return [
    'email orders show only their own website and never guess between primary domains' => static function () use ($dashboardDb): void {
        $db = $dashboardDb();
        $read = static fn (): array => \App\View\DashboardOrderProgress::serviceIndex(
            (new DashboardServices($db, 1))->cards(new OnboardingService(), true)
        );
        $invoice = [
            'id' => 8, 'customer_id' => 1, 'order_type' => 'initial', 'status' => 'unpaid',
            'billed_service_id' => 11, 'billed_service_name' => 'Mail', 'billed_service_status' => 'active',
            'total_amount' => '2.00', 'currency' => 'USD',
        ];
        $cards = $read();
        $website = \App\View\EmailOrderWebsite::forInvoice($invoice, $cards);
        test_assert_same(10, $website?->number);
        test_assert_same('garden.invalid', $website?->domain);
        foreach ([['customer_id'=>2], ['order_type'=>'renewal'], ['billed_service_id'=>14, 'billed_service_name'=>'Broken link']] as $change) {
            test_assert_same(null, \App\View\EmailOrderWebsite::forInvoice($change + $invoice, $cards));
        }
        foreach ([[11, 'customer_id', 2], [10, 'customer_id', 2], [10, 'service_type', 'email_service'],
                  [10, 'parent_service_id', 13], [11, 'parent_service_id', 20]] as [$id, $key, $value]) {
            $changed = $cards;
            $changed[$id][$key] = $value;
            test_assert_same(null, \App\View\EmailOrderWebsite::forInvoice($invoice, $changed));
        }
        $db->exec("UPDATE domains SET is_primary=1 WHERE id=2");
        $ambiguous = \App\View\EmailOrderWebsite::forInvoice($invoice, $read());
        test_assert_same(10, $ambiguous?->number);
        test_assert_same(null, $ambiguous?->domain);
    },
    'dashboard batches setup facts without multiplying child records or loading visitor data' => static function () use ($dashboardDb): void {
        $db = $dashboardDb();
        $read = static fn (): array => (new DashboardServices($db, 1))->cards(new OnboardingService(), true);
        $cards = array_column($read(), null, 'id');
        test_assert_same([14,13,12,11,10], array_keys($cards));
        test_assert_true(!isset($cards[14]['onboarding']));
        test_assert_same(['alias.invalid', 'garden.invalid'], $cards[10]['dashboard_domains']);
        test_assert_same([2,1], array_column($cards[10]['website']['pages'], 'id'));
        test_assert_same([['id'=>2]], $cards[13]['website']['import_jobs']);
        test_assert_same(12, $cards[12]['onboarding']['next_step']['homepage_service_id']);
        test_assert_true(!isset($cards[13]['onboarding']['next_step']['homepage_service_id']));
        test_assert_same('complete', $cards[10]['onboarding']['steps'][4]['status']);
        test_assert_same(['complete','complete','complete','complete'], array_column($cards[11]['onboarding']['steps'], 'status'));
        test_assert_same(2, $cards[11]['email_accounts']);
        test_assert_true(!str_contains(strtolower(serialize($cards)), 'private'));
        $before = $db->reads;
        test_assert_same(6, $before);
        for ($id = 21; $id <= 120; ++$id) {
            $db->exec("INSERT INTO services(id,customer_id,plan_id,name,service_type) VALUES ($id,1,1,'Site $id','website_hosting');
                INSERT INTO websites(service_id,name,builder_enrolled) VALUES ($id,'Site $id',1)");
        }
        $db->exec('PRAGMA query_only = ON');
        test_assert_same(105, count($read()));
        test_assert_same($before, $db->reads - $before);
    },
    'dashboard keeps saved holds, domain issues and incomplete mail setup visible' => static function () use ($dashboardDb): void {
        $db = $dashboardDb();
        $db->exec("UPDATE services SET suspension_reason='held' WHERE id=12;
            UPDATE domains SET delegation_error='Private problem' WHERE id=1;
            UPDATE mailboxes SET service_hold=1;
            DELETE FROM mail_forwarders WHERE status='active'");
        $cards = array_column((new DashboardServices($db, 1))->cards(new OnboardingService(), false), null, 'id');
        test_assert_same('/services/12#service-hold', $cards[12]['onboarding']['next_step']['action_url']);
        test_assert_same('/services/10#domains', $cards[11]['onboarding']['next_step']['action_url']);
        test_assert_same('blocked', $cards[11]['onboarding']['steps'][2]['status']);
        test_assert_same('action', $cards[11]['onboarding']['steps'][3]['status']);
        test_assert_true(!str_contains(serialize($cards), 'Private problem'));
        test_assert_same([], (new DashboardServices($db, 404))->cards(new OnboardingService(), true));
    },
];
