<?php

declare(strict_types=1);

use App\Services\OperatorAlertConflict;
use App\Services\OperatorAlertProjection;
use function Tests\Support\adminDashboardActivityFixture;

require_once dirname(__DIR__) . '/Support/AdminDashboardActivityFixture.php';

return [
    'the dashboard shows verified triage with no diagnostics, job payloads or receipt material' => static function (): void {
        $fixture = adminDashboardActivityFixture();
        try {
            $fixture->pdo->exec("INSERT INTO jobs VALUES (14, 'PRIVATE type', 'PRIVATE status', 'PRIVATE body', 1, 'PRIVATE date');
                UPDATE operator_alerts SET acknowledged_by_user_id=2 WHERE id=102;
                UPDATE users SET name='PRIVATE reviewer' WHERE id=2;
                PRAGMA query_only=ON");
            $service = $fixture->service();
            $overview = $service->overview(1);
            test_assert_same(3, $overview['open']);
            test_assert_same(['critical' => 1, 'error' => 1, 'warning' => 2], $overview['unresolved']);
            test_assert_same([105, 104, 103, 102, 101, 100], array_column($overview['alerts'], 'id'));
            $keys = ['acknowledgedAt', 'createdAt', 'id', 'jobAvailable', 'jobId', 'jobLabel', 'severity', 'sourceLabel', 'status', 'summary'];
            foreach ($overview['alerts'] as $row) {
                $fields = array_keys($row);
                sort($fields);
                test_assert_same($keys, $fields);
                $detail = $service->detail(1, $row['id'])['alert'];
                test_assert_same($detail['status'], $row['status']);
                test_assert_same($detail['summary'], $row['summary']);
                test_assert_true(!str_contains(json_encode($row, JSON_THROW_ON_ERROR), 'PRIVATE'));
            }
            [$code, $headers, $body] = $fixture->dispatch('GET', '/admin');
            test_assert_same(200, $code);
            test_assert_true(str_contains($headers['Cache-Control'], 'no-store'));
            foreach (['PRIVATE', 'Job #10 failed permanently', 'A database operation failed', 'href="/admin/jobs/999"',
                'href="/admin/alerts/100/resolve"', $detail['fingerprint']] as $private) {
                test_assert_true(!str_contains($body, $private), $private);
            }
            foreach (['data-id="100" data-state="resolved"', 'data-id="104" data-state="acknowledged"',
                'href="/admin/jobs/13"', 'href="/admin/alerts/105"', 'Job unavailable', 'Background job', 'Time unavailable',
                OperatorAlertProjection::JOB_SUMMARY, OperatorAlertProjection::OTHER_SUMMARY] as $expected) {
                test_assert_true(str_contains($body, $expected), $expected);
            }
        } finally {
            $fixture->close();
        }
    },
    'the dashboard uses the queue state for counts beyond the eight visible records and after reopening' => static function (): void {
        $fixture = adminDashboardActivityFixture();
        try {
            $service = $fixture->service();
            $alert = $service->detail(2, 100)['alert'];
            $service->act(2, 100, 'reopen', $alert['revision'], $alert['fingerprint'], 'needs_review', true);
            // Model an older acknowledgement write after a queue decision. The head is authoritative.
            $fixture->pdo->exec("UPDATE operator_alerts SET status='acknowledged' WHERE id=100");
            $overview = $service->overview(2);
            test_assert_same('open', $overview['alerts'][5]['status']);
            test_assert_same(4, $overview['open']);
            for ($id = 106; $id <= 114; ++$id) {
                $fixture->insertAlert($id);
            }
            $fixture->actor = 2;
            $fixture->pdo->exec('PRAGMA query_only=ON');
            $overview = $service->overview(2);
            test_assert_same(range(114, 107), array_column($overview['alerts'], 'id'));
            test_assert_same(13, $overview['open']);
            test_assert_count($overview['open'], $service->listing(2, ['state' => 'open'])['alerts']);
            [$code, , $body] = $fixture->dispatch('GET', '/admin');
            test_assert_same(200, $code);
            test_assert_same(8, substr_count($body, 'data-record="alert"'));
            test_assert_same(1, preg_match('~Open operator alerts</span>\s*<strong[^>]*>13</strong>~', $body));
        } finally {
            $fixture->close();
        }
    },
    'severity shortcuts use queue state and byte-exact severity before the page limit' => static function (): void {
        $fixture = adminDashboardActivityFixture();
        try {
            $service = $fixture->service();
            $fixture->insertAlert(106, 'open', 'ERROR');
            for ($id = 107; $id < 137; ++$id) {
                $fixture->insertAlert($id);
            }
            $overview = $service->overview(1);
            test_assert_same(['critical' => 1, 'error' => 31, 'warning' => 2], $overview['unresolved']);
            $first = $service->listing(1, ['severity' => 'error']);
            $second = $service->listing(1, ['severity' => 'error'], $first['nextBefore']);
            test_assert_count(31, array_merge($first['alerts'], $second['alerts']));
            $fixture->pdo->exec("UPDATE operator_alerts SET severity='info'; PRAGMA query_only=ON");
            test_assert_same(['critical' => 0, 'error' => 0, 'warning' => 0], $service->overview(1)['unresolved']);
            [$code, , $body] = $fixture->dispatch('GET', '/admin');
            test_assert_same(200, $code);
            test_assert_true(!str_contains($body, '/admin/alerts?severity='));
            test_assert_true(str_contains($body, 'href="/admin/alerts"'));
        } finally {
            $fixture->close();
        }
    },
    'dashboard shortcuts fail closed when an older alert has an unverifiable decision or legacy state' => static function (): void {
        foreach ([
            "UPDATE operator_alerts SET status='resolved' WHERE id=100",
            "UPDATE operator_alerts SET status='OPEN' WHERE id=100",
            "UPDATE operator_alert_triage_heads SET state='OPEN' WHERE alert_id=100",
            "UPDATE operator_alert_triage_heads SET revision=0 WHERE alert_id=100",
            "UPDATE operator_alert_triage_heads SET resolution_code='fixed' WHERE alert_id=100",
            "UPDATE operator_alert_triage_heads SET state='resolved',resolution_code='FIXED' WHERE alert_id=100",
            "UPDATE operator_alert_triage_heads SET state='resolved',resolution_code=NULL WHERE alert_id=100",
        ] as $change) {
            $fixture = adminDashboardActivityFixture();
            try {
                $service = $fixture->service();
                $alert = $service->detail(2, 100)['alert'];
                $service->act(2, 100, 'reopen', $alert['revision'], $alert['fingerprint'], 'needs_review', true);
                for ($id = 106; $id <= 114; ++$id) {
                    $fixture->insertAlert($id);
                }
                test_assert_same(range(114, 107), array_column($service->overview(2)['alerts'], 'id'));
                $fixture->pdo->exec($change);
                $fixture->actor = 2;
                $fixture->pdo->exec('PRAGMA query_only=ON');
                test_assert_throws(fn () => $service->detail(2, 100), OperatorAlertConflict::class);
                test_assert_throws(fn () => $service->overview(2), OperatorAlertConflict::class);
                [$code, , $body] = $fixture->dispatch('GET', '/admin');
                test_assert_same(200, $code);
                test_assert_same(1, preg_match('~Open operator alerts</span>\\s*<strong[^>]*>Unavailable</strong>~', $body));
                test_assert_true(!str_contains($body, '/admin/alerts?severity='));
                test_assert_true(str_contains($body, 'href="/admin/alerts"'));
            } finally {
                $fixture->close();
            }
        }
    },
    'missing or unverifiable triage shows unavailable while retaining independent dashboard actions' => static function (): void {
        foreach (["UPDATE operator_alerts SET status='bad' WHERE id=105", 'DROP TABLE operator_alert_triage_heads'] as $fault) {
            $fixture = adminDashboardActivityFixture();
            try {
                $fixture->pdo->exec($fault);
                $fixture->pdo->exec('PRAGMA query_only=ON');
                [$code, , $body] = $fixture->dispatch('GET', '/admin');
                test_assert_same(200, $code);
                test_assert_same(1, preg_match('~Open operator alerts</span>\s*<strong[^>]*>Unavailable</strong>~', $body));
                foreach (['Alert status unavailable', 'href="/admin/alerts"', 'href="/admin/jobs/13"', 'Website launches'] as $text) {
                    test_assert_true(str_contains($body, $text), $text);
                }
                foreach (['PRIVATE', '/admin/alerts?severity=', 'No operator alerts are currently recorded.', 'data-record="alert"', 'SQLSTATE'] as $text) {
                    test_assert_true(!str_contains($body, $text), $text);
                }
            } finally {
                $fixture->close();
            }
        }
    },
    'dashboard triage requires the same direct full-panel access as the alert queue' => static function (): void {
        $fixture = adminDashboardActivityFixture();
        try {
            $fixture->pdo->exec('PRAGMA query_only=ON');
            foreach ([3 => 303, 4 => 403, 5 => 302, 6 => 403] as $actor => $expected) {
                $fixture->actor = $actor;
                test_assert_throws(fn () => $fixture->service()->overview($actor), DomainException::class);
                [$code, $headers, $body] = $fixture->dispatch('GET', '/admin');
                test_assert_same($expected, $code);
                if ($actor === 3) {
                    test_assert_same('/admin/customers', $headers['Location']);
                }
                test_assert_true(!str_contains($body, 'data-record='));
                test_assert_true(!str_contains($body, '/admin/alerts?severity='));
            }
            foreach (['customer_support_session', 'admin_customer_preview'] as $key) {
                $_SESSION[$key] = [];
                test_assert_throws(fn () => $fixture->service()->overview(1), DomainException::class);
                unset($_SESSION[$key]);
            }
        } finally {
            $fixture->close();
        }
    },
];
