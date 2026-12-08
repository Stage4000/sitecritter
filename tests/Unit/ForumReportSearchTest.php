<?php
declare(strict_types=1);

use App\Services\ForumReportSearch;

require_once dirname(__DIR__) . '/Support/ForumWorkspaceFixture.php';

function forum_report_search_seed(): App\Application
{
    $app = forum_fixture(forum_fixture_auth());
    $categories = $app->forumCategories();
    $threads = $app->forumThreads();
    foreach ([10, 11, 12] as $index => $service) {
        $customer = $service === 12 ? 2 : 1;
        $actor = $customer;
        $category = $categories->save($customer, $service, $actor, null, null, 'Questions', '');
        $threads->create($customer, $service, $actor, (int)$category['id'], 1,
            $service === 10 ? 'Account question' : 'PRIVATE OTHER TITLE', 'PRIVATE BODY ONLY', str_pad((string)$service, 32, 'a'));
    }
    $insert = $app->db()->pdo()->prepare('INSERT INTO forum_thread_reports (thread_id,thread_revision,create_key,reason,actor_user_id) VALUES (:thread,1,:key,:reason,:actor)');
    for ($id = 1; $id <= 29; $id++) {
        $insert->execute(['thread'=>1, 'key'=>str_pad((string)$id, 32, 'b'),
            'reason'=>$id <= 27 ? 'Queue needle 100%_! issue' : ($id === 28 ? 'Ordinary report' : '<script>window.reportInjected=true</script>'), 'actor'=>1]);
    }
    foreach ([2, 3] as $thread) $insert->execute(['thread'=>$thread, 'key'=>str_pad((string)$thread, 32, 'c'), 'reason'=>'PRIVATE OTHER Queue needle 100%_!', 'actor'=>$thread === 3 ? 2 : 1]);
    $app->db()->pdo()->exec("INSERT INTO forum_report_decisions (report_id,revision,is_resolved,reason,actor_user_id) VALUES (28,1,0,'PRIVATE DECISION ONLY',1), (1,1,1,'Reviewed',1), (1,2,0,'Reopened',1)");
    return $app;
}

return [
    'Owner reports can be scoped to one category through paging, review and return links' => static function (): void {
        $app = forum_report_search_seed();
        $category = $app->forumCategories()->save(1, 10, 1, null, null, 'Workshop <private>', '');
        $created = $app->forumThreads()->create(1, 10, 1, $category['id'], 1, 'Workshop thread', 'Body', str_repeat('d', 32));
        $report = $app->forumReports()->flag(1, 10, 1, $created, 1, 1, 'Separate category', str_repeat('c', 32));
        $send = forum_fixture_dispatch($app);
        [$status, , $body] = $send('GET', '/services/10/forum/reports', [], ['category'=>(string)$category['id']]);
        test_assert_same(200, $status);
        test_assert_true(str_contains($body, 'Workshop &lt;private&gt;'));
        test_assert_true(str_contains($body, 'Separate category'));
        test_assert_true(!str_contains($body, 'Queue needle'));
        test_assert_true(str_contains($body, 'state=resolved&amp;category=' . $category['id']));
        test_assert_true(str_contains($body, 'queue_state=open&amp;queue_category=' . $category['id']));
        [, , $detail] = $send('GET', '/services/10/forum/reports/'.$report, [], ['queue_state'=>'open','queue_category'=>(string)$category['id']]);
        test_assert_true(str_contains($detail, 'href="/services/10/forum/reports?category=' . $category['id'] . '">Back to owner reports'));
        test_assert_same(404, $send('GET', '/services/10/forum/reports', [], ['category'=>'2'])[0]);
        test_assert_same(404, $send('GET', '/services/10/forum/reports', [], ['category'=>['1']])[0]);
        [, , $directory] = $send('GET', '/services/10/forum');
        test_assert_true(str_contains($directory, 'href="/services/10/forum/reports?category=' . $category['id'] . '"'));
    },
    'Forum report search matches literal titles and reasons before scoped pagination without writes' => static function (): void {
        $app = forum_report_search_seed();
        $pdo = $app->db()->pdo();
        $snapshot = static function () use ($pdo): array {
            $rows = [];
            foreach (['forum_thread_reports','forum_report_decisions','forum_threads','forum_categories','audit_logs'] as $table) $rows[$table] = $pdo->query('SELECT * FROM ' . $table)->fetchAll(PDO::FETCH_ASSOC);
            return $rows;
        };
        $before = $snapshot();
        $search = ForumReportSearch::fromInput('  100%_!  ');
        $first = $app->forumReports()->queue(1, 10, false, null, $search);
        test_assert_same(range(27, 3), array_column($first['reports'], 'id'));
        test_assert_same(3, $first['nextBefore']);
        test_assert_same([2,1], array_column($app->forumReports()->queue(1, 10, false, 3, $search)['reports'], 'id'));
        test_assert_same([], $app->forumReports()->queue(1, 10, true, null, $search)['reports']);
        test_assert_same(25, count($app->forumReports()->queue(1, 10, false, null, ForumReportSearch::fromInput('Account question'))['reports']));
        foreach (['PRIVATE BODY ONLY', 'PRIVATE DECISION ONLY', '100xZ!', "' OR 1=1 --"] as $term) test_assert_same([], $app->forumReports()->queue(1, 10, false, null, ForumReportSearch::fromInput($term))['reports']);
        test_assert_same($before, $snapshot());
    },
    'Report search preserves queue context, safely escapes results and never constructs an external return link' => static function (): void {
        $app = forum_report_search_seed(); $send = forum_fixture_dispatch($app);
        [$status,$headers,$body] = $send('GET','/services/10/forum/reports',[],['state'=>'open','q'=>'100%_!','before'=>'3']);
        test_assert_same(200,$status); test_assert_same('private, no-store',$headers['Cache-Control']);
        test_assert_true(str_contains($body,'queue_state=open&amp;queue_before=3&amp;queue_q=100%25_%21'));
        test_assert_true(str_contains($body,'?state=open&amp;q=100%25_%21">Newest reports'));
        test_assert_true(str_contains($body,'?state=resolved&amp;q=100%25_%21'));
        test_assert_true(!str_contains($body,'PRIVATE OTHER'));
        [$status,,$body] = $send('GET','/services/10/forum/reports/2',[],['queue_state'=>'open','queue_before'=>'3','queue_q'=>'100%_!']);
        test_assert_same(200,$status);
        test_assert_true(str_contains($body,'/reports?state=open&amp;before=3&amp;q=100%25_%21">Back to owner reports'));
        [$status,,$body] = $send('GET','/services/10/forum/reports',[],['q'=>'<script>']);
        test_assert_same(200,$status); test_assert_true(str_contains($body,'&lt;script&gt;')); test_assert_true(!str_contains($body,'<script>window.reportInjected'));
        [$status,,$body] = $send('GET','/services/10/forum/reports/2',[],['queue_state'=>'open','queue_q'=>['https://evil.invalid']]);
        test_assert_same(200,$status); test_assert_true(!str_contains($body,'evil.invalid'));
    },
    'Oldest-first Forum reports preserve category, state, and the forward cursor' => static function (): void {
        $app = forum_report_search_seed();
        $send = forum_fixture_dispatch($app);
        $reportPath = '/services/10/forum/reports';
        $search = ForumReportSearch::fromInput('100%_!');
        $first = $app->forumReports()->queue(1, 10, false, null, $search, 1, true);
        test_assert_same(range(1, 25), array_column($first['reports'], 'id'));
        test_assert_same(25, $first['nextBefore']);
        $second = $app->forumReports()->queue(1, 10, false, 25, $search, 1, true);
        test_assert_same([26, 27], array_column($second['reports'], 'id'));
        test_assert_same(null, $second['nextBefore']);
        test_assert_same([30], array_column($app->forumReports()->queue(1, 11, false, null, $search, null, true)['reports'], 'id'));
        test_assert_throws(fn()=>$app->forumReports()->queue(1, 12, false, null, $search, null, true), DomainException::class);

        [$status, $headers, $html] = $send('GET', $reportPath, [], [
            'state'=>'open', 'q'=>'100%_!', 'sort'=>'oldest', 'category'=>'1',
        ]);
        test_assert_same(200, $status);
        test_assert_same('private, no-store', $headers['Cache-Control']);
        test_assert_true(str_contains($html, 'state=open&amp;category=1&amp;q=100%25_%21&amp;sort=oldest&amp;after=25">Newer reports'));
        test_assert_true(str_contains($html, 'state=resolved&amp;category=1&amp;q=100%25_%21&amp;sort=oldest"'));
        [, , $detail] = $send('GET', $reportPath . '/26', [], [
            'queue_state'=>'open', 'queue_after'=>'25', 'queue_q'=>'100%_!', 'queue_category'=>'1', 'queue_sort'=>'oldest',
        ]);
        test_assert_true(str_contains($detail, '/reports?state=open&amp;q=100%25_%21&amp;category=1&amp;sort=oldest&amp;after=25">Back to owner reports'));
        [, , $empty] = $send('GET', $reportPath, [], ['sort'=>'oldest', 'after'=>'29']);
        test_assert_true(str_contains($empty, 'No newer reports'));
        test_assert_true(str_contains($empty, 'sort=oldest">Oldest reports'));
        test_assert_same(404, $send('GET', $reportPath, [], ['sort'=>['oldest']])[0]);
        test_assert_same(404, $send('GET', $reportPath, [], ['sort'=>'oldest', 'after'=>'-1'])[0]);
    },
    'A report reference matches one exact current-site record without widening status or category scope' => static function (): void {
        $app = forum_report_search_seed();
        $send = forum_fixture_dispatch($app);
        $path = '/services/10/forum/reports';
        $reports = $app->forumReports();
        $exact = ForumReportSearch::fromInput(' #2 ');
        test_assert_same(2, $exact->reportId);
        test_assert_same([2], array_column($reports->queue(1, 10, false, 1, $exact)['reports'], 'id'));
        test_assert_same([], $reports->queue(1, 10, true, null, $exact)['reports']);
        test_assert_same([], $reports->queue(1, 10, false, null, ForumReportSearch::fromInput('#30'))['reports']);
        test_assert_same([], $reports->queue(1, 10, false, null, ForumReportSearch::fromInput('#31'))['reports']);
        $other = $app->forumCategories()->save(1, 10, 1, null, null, 'Other category', '');
        test_assert_same([], $reports->queue(1, 10, false, null, $exact, (int) $other['id'])['reports']);
        [$status, $headers, $body] = $send('GET', $path, [], ['q'=>'#2','before'=>'1']);
        test_assert_same(200, $status);
        test_assert_same('private, no-store', $headers['Cache-Control']);
        test_assert_true(str_contains($body, 'Report #2</p>'));
        test_assert_true(!str_contains($body, 'Report #22</p>'));
        test_assert_true(str_contains($body, 'queue_q=%232'));
        test_assert_true(str_contains($body, 'state=resolved&amp;q=%232'));
        test_assert_true(!str_contains($body, 'queue_before='));
        [, , $detail] = $send('GET', $path . '/2', [], ['queue_state'=>'open', 'queue_q'=>'#2']);
        test_assert_true(str_contains($detail, 'Report #2'));
        test_assert_true(str_contains($detail, $path . '?q=%232">Back to owner reports'));
        foreach (['#0', '#002', '#' . str_repeat('9', 25)] as $bad) {
            test_assert_same(422, $send('GET', $path, [], ['q'=>$bad])[0]);
        }
        test_assert_same(null, ForumReportSearch::fromInput('#topic')->reportId);
        test_assert_same(404, $send('GET', '/services/12/forum/reports', [], ['q'=>'#31'])[0]);
    },
    'Invalid report searches refuse broad or false empty results and offer correction' => static function (): void {
        $app = forum_report_search_seed(); $send = forum_fixture_dispatch($app);
        foreach ([['Queue'],str_repeat('a',121),"Queue\nneedle","Queue\0", "\xC3\x28", 7] as $bad) {
            [$status,,$body] = $send('GET','/services/10/forum/reports',[],['q'=>$bad]);
            test_assert_same(422,$status); test_assert_true(str_contains($body,'No report results are shown'));
            test_assert_true(str_contains($body,'aria-invalid="true"'));
            test_assert_true(!str_contains($body,'Review report for'));
            test_assert_true(!str_contains($body,'No open reports'));
            test_assert_true(!str_contains($body,'Older reports</a>'));
        }
        [$status,,$body] = $send('GET','/services/10/forum/reports',[],['q'=>'absent']);
        test_assert_same(200,$status); test_assert_true(str_contains($body,'No matching reports'));
        [$status,,$body] = $send('GET','/services/10/forum/reports',[],['q'=>'100%_!','before'=>'1']);
        test_assert_same(200,$status); test_assert_true(str_contains($body,'No older matching reports'));
    },
    'Searching reports retains owner, selected-site and enrollment boundaries' => static function (): void {
        $auth = forum_fixture_auth(); $app = forum_fixture($auth); $send = forum_fixture_dispatch($app);
        foreach ([12,13,14] as $service) test_assert_same(404,$send('GET','/services/'.$service.'/forum/reports',[],['q'=>'private'])[0]);
        $auth->identity = ['id'=>5,'customer_id'=>1,'roles'=>['member'],'name'=>'Fixture member'];
        test_assert_same(404,$send('GET','/services/10/forum/reports',[],['q'=>'private'])[0]);
        $auth->identity = null;
        test_assert_same(302,$send('GET','/services/10/forum/reports',[],['q'=>'private'])[0]);
    },
];
