<?php
declare(strict_types=1);

use App\Services\BlogEditorialPlanner;
use App\Services\BlogPlannerCalendar;
use App\Services\BlogPlannerQuery;
use Tests\Support\BlogPlannerFixture;

require_once dirname(__DIR__) . '/Support/BlogPlannerFixture.php';

/** @param array<mixed> $changes @return array<mixed> */
function blog_calendar_test_plan(array $changes = []): array
{
    return array_replace(['id'=>7, 'planVersion'=>2, 'title'=>'A private plan', 'utc'=>'2030-04-10T13:00:00Z',
        'localTime'=>'2030-04-10T09:00', 'timezone'=>'America/New_York', 'cancelled'=>false,
        'stale'=>false, 'approvalNeedsReview'=>false], $changes);
}

/** @param array<mixed> $changes */
function blog_calendar_test_url(array $changes = []): string
{
    return '/services/10/articles/planner?' . http_build_query(array_replace(
        ['month'=>'2030-04', 'format'=>'ical'], $changes), '', '&', PHP_QUERY_RFC3986);
}

function blog_calendar_test_bulk(BlogPlannerFixture $f, int $count): void
{
    $id = $f->planned('Bulk calendar 1', '2030-04-20T09:00');
    $template = json_decode((string)$f->pdo->query('SELECT content_json FROM website_article_revisions WHERE article_id=' . $id)->fetchColumn(), true, 64, JSON_THROW_ON_ERROR);
    $revision = $f->pdo->prepare('INSERT INTO website_article_revisions(article_id,revision,content_json,created_at) VALUES(?,1,?,NOW())');
    $plan = $f->pdo->prepare("INSERT INTO website_blog_publication_plans VALUES(?,1,1,'2030-04-20T09:00','UTC','2030-04-20 09:00:00',0)");
    $f->pdo->beginTransaction();
    for ($n = 2; $n <= $count; $n++) {
        $f->pdo->exec('INSERT INTO website_articles(website_id,revision,created_at,updated_at) VALUES(20,1,NOW(),NOW())');
        $next = (int)$f->pdo->lastInsertId(); $template['title'] = 'Bulk calendar ' . $n;
        $revision->execute([$next, json_encode($template, JSON_THROW_ON_ERROR)]); $plan->execute([$next]);
    }
    $f->pdo->commit();
}

return [
    'calendar text escapes property injection and folds UTF8 without splitting characters' => static function (): void {
        $title = str_repeat('界😀', 22) . ",semi; \\path\r\nBEGIN:VALARM";
        $body = BlogPlannerCalendar::render(20, 'Private site', [blog_calendar_test_plan(['title'=>$title])],
            new DateTimeImmutable('2030-04-01T12:00:00Z'), 'https://platform.example.test');
        foreach (explode("\r\n", $body) as $line) {
            test_assert_true(strlen($line) <= 75); test_assert_same(1, preg_match('//u', $line));
        }
        $unfolded = str_replace("\r\n ", '', $body);
        test_assert_true(str_contains($unfolded, '\\,semi\\; \\\\path\\nBEGIN:VALARM'));
        test_assert_same(0, preg_match('/\r\nBEGIN:VALARM/', $body));
        test_assert_same(0, preg_match('/(?<!\r)\n/', $body));
        test_assert_same(1, substr_count($body, 'BEGIN:VEVENT'));
    },
    'calendar uses recorded UTC instants private tentative events and no invented delivery actions' => static function (): void {
        $body = BlogPlannerCalendar::render(20, 'Private site', [blog_calendar_test_plan()],
            new DateTimeImmutable('2030-04-01T08:00:00-04:00'), 'https://platform.example.test');
        foreach (['DTSTART:20300410T130000Z', 'DTSTAMP:20300401T120000Z', 'STATUS:TENTATIVE', 'CLASS:PRIVATE', 'TRANSP:TRANSPARENT'] as $value) {
            test_assert_true(str_contains($body, $value));
        }
        foreach (['DTEND:', 'DURATION:', 'VALARM', 'ATTENDEE:', 'ORGANIZER:', 'URL:', 'METHOD:'] as $value) {
            test_assert_true(!str_contains($body, $value));
        }
    },
    'calendar identities are stable across downloads and separated by website and deployment' => static function (): void {
        $uid = static function (int $site, string $instance, int $version): string {
            $body = BlogPlannerCalendar::render($site, 'Site', [blog_calendar_test_plan(['planVersion'=>$version])],
                new DateTimeImmutable('2030-04-01T12:00:00Z'), $instance);
            preg_match('/UID:([^\r\n]+)/', str_replace("\r\n ", '', $body), $match);
            test_assert_same(1, preg_match('/\A[a-f0-9]{64}@sitecritter\.com\z/D', $match[1]));
            return $match[1];
        };
        test_assert_same($uid(20, 'https://one.example', 1), $uid(20, 'https://one.example', 2));
        test_assert_true($uid(20, 'https://one.example', 1) !== $uid(21, 'https://one.example', 1));
        test_assert_true($uid(20, 'https://one.example', 1) !== $uid(20, 'https://two.example', 1));
    },
    'calendar refuses malformed or duplicate saved metadata instead of emitting a partial file' => static function (): void {
        foreach ([['utc'=>'2030-02-30T09:00:00Z'], ['utc'=>'2030-04-10T14:00:00Z'], ['timezone'=>'Not/AZone'], ['planVersion'=>0], ['planVersion'=>2147483648],
            ['cancelled'=>'0'], ['title'=>"invalid\0title"], ['title'=>"\xFF"]] as $change) {
            test_assert_throws(static fn() => BlogPlannerCalendar::render(20, 'Site', [blog_calendar_test_plan($change)],
                new DateTimeImmutable('2030-04-01Z'), 'https://platform.example'), RuntimeException::class);
        }
        test_assert_throws(static fn() => BlogPlannerCalendar::render(20, 'Site', [blog_calendar_test_plan(), blog_calendar_test_plan()],
            new DateTimeImmutable('2030-04-01Z'), 'https://platform.example'), RuntimeException::class);
    },
    'calendar download retains exact title topic filters and ignores navigation cursors for the complete month' => static function (): void {
        $f = new BlogPlannerFixture();
        try {
            $id = $f->planned('100%_literal', '2030-04-10T09:00', 'America/New_York', 'Case');
            $f->planned('Other title', '2030-04-11T09:00', 'UTC', 'case');
            $before = $f->state();
            $r = $f->request('GET', blog_calendar_test_url(['q'=>'%_', 'topic'=>'Case',
                'after'=>BlogPlannerQuery::cursor('2030-04-25 09:00:00', $id), 'draft_before'=>'1']));
            test_assert_same(200, $r['status']); test_assert_same('text/calendar; charset=utf-8', $r['headers']['Content-Type']);
            test_assert_same('attachment; filename="sitecritter-editorial-2030-04.ics"', $r['headers']['Content-Disposition']);
            test_assert_same('private, no-store', $r['headers']['Cache-Control']);
            test_assert_same('nosniff', $r['headers']['X-Content-Type-Options']);
            test_assert_same(1, substr_count($r['body'], 'BEGIN:VEVENT'));
            test_assert_true(str_contains($r['body'], '100%_literal')); test_assert_true(!str_contains($r['body'], 'Other title'));
            test_assert_true(!str_contains($r['body'], 'Saved text for')); test_assert_same($before, $f->state());
        } finally { $f->close(); }
    },
    'calendar exports all later pages and the exact thousand-plan boundary without writes' => static function (): void {
        $f = new BlogPlannerFixture();
        try {
            blog_calendar_test_bulk($f, 1000); $before = $f->state();
            $r = $f->request('GET', blog_calendar_test_url());
            test_assert_same(200, $r['status']); test_assert_same(1000, substr_count($r['body'], 'BEGIN:VEVENT'));
            test_assert_true(str_contains($r['body'], 'Bulk calendar 1000')); test_assert_same($before, $f->state());
            $page = (new BlogEditorialPlanner($f->app))->overview(1, 10, BlogPlannerQuery::fromInput(['month'=>'2030-04'], $f->clock), $f->clock);
            test_assert_count(100, $page['plans']); test_assert_true($page['nextAfter'] !== null);
        } finally { $f->close(); }
    },
    'calendar over capacity fails closed with filter recovery and no partial attachment' => static function (): void {
        $f = new BlogPlannerFixture();
        try {
            blog_calendar_test_bulk($f, 1001); $before = $f->state();
            $r = $f->request('GET', blog_calendar_test_url());
            test_assert_same(422, $r['status']); test_assert_true(!isset($r['headers']['Content-Disposition']));
            test_assert_true(!str_contains($r['body'], 'BEGIN:VCALENDAR')); test_assert_true(str_contains($r['body'], 'No partial calendar'));
            test_assert_same($before, $f->state());
        } finally { $f->close(); }
    },
    'calendar empty months are valid and invalid navigation never exports a fallback month' => static function (): void {
        $f = new BlogPlannerFixture();
        try {
            $r = $f->request('GET', blog_calendar_test_url());
            test_assert_same(200, $r['status']); test_assert_same(0, substr_count($r['body'], 'BEGIN:VEVENT'));
            foreach ([['month'=>'bad'], ['timezone'=>'Not/AZone'], ['after'=>'bad']] as $input) {
                $bad = $f->request('GET', blog_calendar_test_url($input));
                test_assert_same(422, $bad['status']); test_assert_true(!isset($bad['headers']['Content-Disposition']));
                test_assert_true(!str_contains($bad['body'], 'BEGIN:VCALENDAR'));
            }
        } finally { $f->close(); }
    },
    'calendar preserves cancellation stale review and chosen-month timezone boundaries' => static function (): void {
        $f = new BlogPlannerFixture();
        try {
            $cancel = $f->planned('Cancelled item', '2030-04-11T09:00');
            $f->app->blog()->cancelPublicationPlan(1, 10, $cancel, 1, 1);
            $changed = $f->planned('Original title', '2030-04-12T09:00');
            $f->app->blog()->saveDraft(1, 10, $changed, ['title'=>'Updated title', 'body'=>'PRIVATE ARTICLE BODY'], 1, 1);
            $f->planned('Month boundary', '2030-04-30T23:45');
            $r = $f->request('GET', blog_calendar_test_url(['cancelled'=>'1']));
            test_assert_same(200, $r['status']); test_assert_true(str_contains($r['body'], 'STATUS:CANCELLED'));
            $unfolded = str_replace("\r\n ", '', $r['body']);
            test_assert_true(str_contains($unfolded, 'saved article changed')); test_assert_true(!str_contains($r['body'], 'PRIVATE ARTICLE BODY'));
            $may = $f->request('GET', blog_calendar_test_url(['month'=>'2030-05', 'timezone'=>'Asia/Kathmandu']));
            test_assert_same(1, substr_count($may['body'], 'BEGIN:VEVENT'));
            test_assert_true(str_contains($may['body'], 'DTSTART:20300430T234500Z'));
        } finally { $f->close(); }
    },
    'calendar denies signed-out foreign staff inactive and unenrolled requests without changing plans' => static function (): void {
        foreach (['signed-out', 'foreign', 'staff', 'inactive', 'unenrolled', 'transfer'] as $mode) {
            $f = new BlogPlannerFixture();
            try {
                $f->planned('PRIVATE CALENDAR TITLE', '2030-04-10T09:00');
                if ($mode === 'signed-out') $f->actor = null;
                if ($mode === 'foreign') $f->actor = 2;
                if ($mode === 'staff') $f->pdo->exec("INSERT INTO user_roles(user_id,role_id) SELECT 1,id FROM roles WHERE name='admin'");
                if ($mode === 'inactive') $f->pdo->exec('UPDATE users SET is_active=0 WHERE id=1');
                if ($mode === 'unenrolled') $f->pdo->exec('UPDATE websites SET builder_enrolled=0 WHERE id=20');
                if ($mode === 'transfer') $f->pdo->exec('UPDATE services SET customer_id=2 WHERE id=10');
                $before = $f->state(); $r = $f->request('GET', blog_calendar_test_url());
                test_assert_true($r['status'] !== 200); test_assert_true(!isset($r['headers']['Content-Disposition']));
                test_assert_true(!str_contains($r['body'], 'PRIVATE CALENDAR TITLE')); test_assert_same($before, $f->state());
            } finally { $f->close(); }
        }
    },
    'calendar missing storage and corrupt times cannot return an apparently successful file' => static function (): void {
        $f = new BlogPlannerFixture();
        try {
            $id = $f->planned('PRIVATE CALENDAR TITLE', '2030-04-10T09:00');
            $f->pdo->exec("UPDATE website_blog_publication_plans SET planned_at_utc='2030-04-10 bad' WHERE article_id=" . $id);
            $r = $f->request('GET', blog_calendar_test_url());
            test_assert_same(503, $r['status']); test_assert_true(!isset($r['headers']['Content-Disposition']));
            $f->pdo->exec('DROP TABLE website_blog_publication_plans');
            $missing = $f->request('GET', blog_calendar_test_url());
            test_assert_same(503, $missing['status']); test_assert_true(!str_contains($missing['body'], 'PRIVATE CALENDAR TITLE'));
        } finally { $f->close(); }
    },
    'calendar refuses missing current or planned revisions instead of silently omitting a matching event' => static function (): void {
        foreach (['current', 'planned'] as $mode) {
            $f = new BlogPlannerFixture();
            try {
                $id = $f->planned('PRIVATE DAMAGED PLAN', '2030-04-10T09:00');
                if ($mode === 'planned') $f->app->blog()->saveDraft(1, 10, $id, ['title'=>'New current title', 'body'=>'New draft'], 1, 1);
                $f->pdo->exec('DELETE FROM website_article_revisions WHERE article_id=' . $id . ' AND revision=1');
                $before = $f->state();
                $r = $f->request('GET', blog_calendar_test_url());
                test_assert_same(503, $r['status']); test_assert_true(!isset($r['headers']['Content-Disposition']));
                test_assert_true(!str_contains($r['body'], 'BEGIN:VCALENDAR')); test_assert_same($before, $f->state());
            } finally { $f->close(); }
        }
    },
];
