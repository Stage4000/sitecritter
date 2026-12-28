<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { exit(1); }
require dirname(__DIR__).'/bootstrap.php';
require dirname(__DIR__).'/Support/BuilderSocialLinksFixture.php';
require dirname(__DIR__).'/Support/StatisticsFixture.php';
$mode=$argv[2] ?? 'unavailable';
if (in_array($mode, ['custom-hosting','saved-pilot','saved-pacific','saved-compare','saved-prior-zero','saved-weekdays','saved-weekdays-large'], true)) {
    require dirname(__DIR__) . '/Support/SiteConnectionFixture.php';
    $pilot = $mode !== 'custom-hosting';
    $zone = $mode === 'saved-pacific' ? 'America/Los_Angeles' : 'UTC';
    $custom = new Tests\Support\SiteConnectionFixture(config: $pilot
        ? ['statistics_pilot_service'=>10,'statistics_pilot_timezone'=>$zone] : []);
    try {
        $custom->pdo->exec('CREATE TABLE plans(id INTEGER PRIMARY KEY,builder_enabled INTEGER);
            INSERT INTO plans VALUES(1,0);
            ALTER TABLE services ADD COLUMN plan_id INTEGER DEFAULT 1;
            ALTER TABLE websites ADD COLUMN builder_enrolled INTEGER DEFAULT 0;');
        if ($pilot) {
            require dirname(__DIR__) . '/Support/StatisticsSavedDaysFixture.php';
            statistics_saved_days_schema($custom->pdo);
            if ($mode === 'saved-weekdays' || $mode === 'saved-weekdays-large') {
                // Two adjacent 15-day ranges have different numbers of Thursdays.
                $start = new DateTimeImmutable('2026-09-16', new DateTimeZone('UTC'));
                $counts = ['09-17'=>9, '09-24'=>3, '10-01'=>30, '10-08'=>0, '10-15'=>6,
                    '10-02'=>18, '10-09'=>10, '10-03'=>0, '10-10'=>0];
                for ($index = 0; $index < 30; $index++) {
                    $date = $start->modify('+' . $index . ' days');
                    $views = $mode === 'saved-weekdays-large' && $date->format('N') === '4'
                        ? 100000000 : ($counts[$date->format('m-d')] ?? 5);
                    statistics_saved_day($custom->pdo, $date->format('Y-m-d'), $views, null, '2026-10-17 00:00:00');
                }
                statistics_saved_day($custom->pdo, '2026-10-16', 99773, null, '2026-10-17 00:00:00', customer:2);
            } elseif ($mode === 'saved-pacific') {
                $today = (new DateTimeImmutable('now',new DateTimeZone($zone)))->setTime(0,0);
                $stamp = $today->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
                for ($d=1;$d<=7;$d++) {
                    statistics_saved_day($custom->pdo,$today->modify('-'.$d.' day')->format('Y-m-d'),$d===1?2:0,$d===1?1:0,$stamp,zone:$zone);
                }
            } else {
                if ($mode === 'saved-compare') {
                    statistics_saved_day($custom->pdo, '2026-09-29', 6, 4, '2026-09-30 00:00:00');
                    statistics_saved_day($custom->pdo, '2026-09-30', 0, 0, '2026-10-01 00:00:00');
                }
                statistics_saved_day($custom->pdo, '2026-10-01', 0, 0, '2026-10-02 00:00:00');
                if ($mode === 'saved-prior-zero') {
                    statistics_saved_day($custom->pdo, '2026-10-02', 0, 0, '2026-10-03 00:00:00');
                } else {
                    statistics_saved_day($custom->pdo, '2026-10-02', 18, 12, '2026-10-03 00:00:00');
                }
            }
        }
        $uri = $argv[1] ?? '/services/10';
        $path = (string) parse_url($uri, PHP_URL_PATH);
        parse_str((string) parse_url($uri, PHP_URL_QUERY), $query);
        $before = $custom->pdo->query('SELECT total_changes()')->fetchColumn();
        $custom->pdo->exec('PRAGMA query_only=ON');
        $headers = [];
        if ($path === '/services/10') {
            // Actual overview view/navigation with explicit synthetic hosting data;
            // Statistics and connection requests below use their production routes.
            $service = $custom->pdo->query('SELECT * FROM services WHERE id=10 AND customer_id=1')->fetch(PDO::FETCH_ASSOC);
            $service += ['product_name'=>'Website Hosting','plan_name'=>'Custom hosting','storage_gb'=>5,
                'email_accounts'=>0,'builder_enabled'=>0,'website'=>null,'billing_status'=>'paid',
                'suspension_reason'=>null,'suspended_at'=>null,'parent_service'=>null,
                'mail_settings'=>['hostname'=>'mail.example.invalid','imap_port'=>993,'pop_port'=>995,'smtp_port'=>465,'security'=>'SSL/TLS']];
            foreach (['domains','certificates','backups','backup_restores','events','dns_records','child_services','mailboxes','mail_forwarders','dns_nameservers','provisioning_steps'] as $key) { $service[$key]=[]; }
            $html = $custom->app->view()->render('customer/service-detail', ['service'=>$service,
                'onboarding'=>(new App\Services\OnboardingService())->serviceChecklist($service)]);
            $status = 200;
        } elseif (preg_match('~^/services/[0-9]+/(statistics|connection)$~D', $path)) {
            [$status, $headers, $html] = $custom->dispatch('GET', $path, query: $query);
        } else { throw new RuntimeException('Only read-only custom-site fixture routes are allowed.'); }
        if ($before !== $custom->pdo->query('SELECT total_changes()')->fetchColumn() || $custom->observer->calls !== 0
            || (int) $custom->pdo->query('SELECT COUNT(*) FROM websites')->fetchColumn() !== 0) {
            throw new RuntimeException('Custom-site read changed storage or invoked an observation.');
        }
        echo json_encode(['html'=>$html,'status'=>$status,'headers'=>$headers,'noWebsiteRecord'=>true,'writes'=>0,'observations'=>0], JSON_THROW_ON_ERROR);
    } finally { $custom->close(); }
    exit;
}
$fixture=new Tests\Support\BuilderSocialLinksFixture();
try {
    $real=$fixture->application();
    $mode=$argv[2] ?? 'unavailable';
    $withPages = in_array($mode, ['saved-pages','withdrawn-page','saved-no-ranked-pages'], true);
    if ($withPages) {
        require dirname(__DIR__) . '/Support/StatisticsSavedDaysFixture.php';
        $pdo = $real->db()->pdo();
        statistics_saved_days_schema($pdo);
        $pdo->exec("CREATE TABLE website_statistics_pilot_page_days(
            service_id INTEGER,customer_id INTEGER,website_binding INTEGER,reporting_zone TEXT,
            local_date TEXT,page_counts_json TEXT,PRIMARY KEY(service_id,customer_id,website_binding,reporting_zone,local_date));
            UPDATE websites SET publish_status='published' WHERE id=20;
            UPDATE website_pages SET is_published=1,published_revision_id=current_revision_id,
                title='UnshownFixturePageTitle',slug='/unshown-fixture-path' WHERE is_homepage=0;");
        $page = $fixture->contactPageId;
        $revision = (int)$pdo->query("SELECT published_revision_id FROM website_pages WHERE id=" . (int)$page)->fetchColumn();
        statistics_saved_day($pdo,'2026-10-01',8,3,'2026-10-02 00:00:00',website:20);
        statistics_saved_day($pdo,'2026-10-02',7,4,'2026-10-03 00:00:00',website:20);
        $batch = json_encode([1,10,1,20,'UTC',[
            ...($mode === 'saved-no-ranked-pages' ? [['2026-10-01',8,[]],['2026-10-02',7,[]]] : [
                ['2026-10-01',2,[[$page,$revision,6]]],['2026-10-02',3,[[$page,$revision,4]]],
            ]),
        ]], JSON_THROW_ON_ERROR);
        $preview=App\Services\StatisticsSavedPages::import($pdo,$batch,10,'UTC');
        App\Services\StatisticsSavedPages::import($pdo,$batch,10,'UTC',$preview['batch_sha256']);
        if ($mode === 'withdrawn-page') { $pdo->exec('UPDATE website_pages SET is_published=0 WHERE is_homepage=0'); }
        $pdo->exec('PRAGMA query_only=ON');
    }
    $auth=new class extends App\Services\AuthService {
        public function __construct() {}
        public function refreshUser():?array {return ['id'=>1,'customer_id'=>1,'roles'=>['customer']];}
    };
    $app=new class($auth,$real->db(),$mode) extends App\Application {
        public function __construct(private App\Services\AuthService $fake,private App\Database\Database $database,private string $mode) {
            parent::__construct(in_array($mode, ['saved-pages','withdrawn-page','saved-no-ranked-pages'], true)
                ? ['statistics_pilot_service'=>10,'statistics_pilot_timezone'=>'UTC'] : []);
        }
        public function auth():App\Services\AuthService{return $this->fake;}
        public function db():App\Database\Database{return $this->database;}
        public function render(string $template,array $data=[],int $status=200):App\Http\Response {
            if ($template === 'customer/statistics' && in_array($this->mode,['ready','empty','partial','stale','tiny-change','zero-baseline'],true)) {
                $f=statistics_fixture(in_array($this->mode,['tiny-change','zero-baseline'],true) ? 'ready' : $this->mode);$data['period']=$f['period'];$data['report']=$f['report'];$data['syntheticPreview']=true;
                if ($this->mode === 'tiny-change') {
                    $data['report'] = array_replace($data['report'], ['visitors'=>10001,'previousVisitors'=>10000,'views'=>990,'previousViews'=>1000]);
                }
                if ($this->mode === 'zero-baseline') {
                    $data['report'] = array_replace($data['report'], ['visitors'=>2,'previousVisitors'=>0,'views'=>4,'previousViews'=>4]);
                }
            }
            $html=(new App\View\View(dirname(__DIR__,2).'/views',$this))->renderStandalone($template,['responseStatus'=>$status]+$data);
            $bootstrap = getenv('FORMS_BOOTSTRAP_CSS');
            if (!$bootstrap || !is_readable($bootstrap)) { throw new RuntimeException('Real Bootstrap fixture stylesheet is required.'); }
            $styles = file_get_contents($bootstrap) . "\n" . file_get_contents(dirname(__DIR__,2).'/public/assets/app.css');
            $html='<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Statistics synthetic fixture</title><style>'.$styles.'</style></head><body><main id="sitecritter-app-main">'.$html.'</main></body></html>';
            echo json_encode(['html'=>$html,'status'=>$status],JSON_THROW_ON_ERROR);
            return new App\Http\Response('');
        }
    };
    if ($mode === 'error') { $real->db()->pdo()->exec('DROP TABLE websites'); }
    parse_str((string)parse_url($argv[1] ?? '',PHP_URL_QUERY),$query);
    $path=(string)parse_url($argv[1] ?? '/services/10/statistics',PHP_URL_PATH);
    $id=explode('/',$path)[2] ?? '';
    $request=new App\Http\Request('GET',$path,$query,[],'',[],[],['id'=>$id]);
    (new App\Controllers\StatisticsController($app))->index($request);
} finally { $fixture->cleanup(); }
