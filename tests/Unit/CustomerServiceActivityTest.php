<?php

declare(strict_types=1);

use App\Services\ServiceActivity;

return [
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
];
