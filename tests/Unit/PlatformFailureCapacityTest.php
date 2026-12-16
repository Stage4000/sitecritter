<?php
declare(strict_types=1);

use App\Services\PlatformFailureJournal;
use Tests\Support\OperatorAlertQueueFixture;

require_once dirname(__DIR__) . '/Support/OperatorAlertQueueFixture.php';

/** Bounded fixture consisting of valid saved records at an exact byte size. */
function platform_fixture_at_capacity(int $left): string
{
    $payload = '';
    for ($i = 1; strlen($payload) < 65536 - $left - 160; ++$i) {
        $payload .= json_encode(['version'=>1, 'reference'=>sprintf('%024x', $i),
            'time'=>'2026-12-07T08:00:00Z','source'=>'platform_request','category'=>'application'], JSON_THROW_ON_ERROR) . "\n";
    }
    return substr($payload, 0, -1) . str_repeat(' ', 65536 - $left - strlen($payload)) . "\n";
}

return [
    'Private error capacity matches actual writer boundaries and remains readable' => static function (): void {
        $fixture = OperatorAlertQueueFixture::referenceFixture();
        $journal = new PlatformFailureJournal($fixture['root']);
        $file = $fixture['file'];
        try {
            $lengths = [];
            foreach ([new TypeError(), new PDOException(), new RuntimeException()] as $error) {
                file_put_contents($file, '');
                test_assert_true($journal->record($error) !== null);
                $lengths[] = strlen((string) file_get_contents($file));
            }
            [$short, , $long] = $lengths;
            test_assert_true($short < $long);
            foreach ([[$short - 1, 'full'], [$short, 'limited'], [$long - 1, 'limited'], [$long, 'near']] as [$left, $expected]) {
                $exact = platform_fixture_at_capacity($left);
                file_put_contents($file, $exact);
                test_assert_same($expected, $journal->summary()['capacityState'] ?? null);
                test_assert_same($exact, file_get_contents($file));
                test_assert_same('found', $journal->lookup(sprintf('%024x', 1))['status']);
                foreach ([[$short,new TypeError()], [$long,new RuntimeException()]] as [$size,$error]) {
                    file_put_contents($file, $exact);
                    test_assert_same($size <= $left, $journal->record($error) !== null);
                }
            }
        } finally {
            OperatorAlertQueueFixture::closeReferenceFixture($fixture['root'], $file);
        }
    },
    'Actual private operator screen distinguishes limited space from full retained history' => static function (): void {
        $fixture = OperatorAlertQueueFixture::referenceFixture();
        $app = new OperatorAlertQueueFixture(requestJournalRoot:$fixture['root']);
        $file = $fixture['file'];
        try {
            $journal = new PlatformFailureJournal($fixture['root']);
            file_put_contents($file, '');
            $journal->record(new TypeError());
            $short = strlen((string) file_get_contents($file));
            foreach ([[$short, 'Some new error records no longer fit.'], [$short - 1, 'No new error records fit.']] as [$left, $message]) {
                $exact = platform_fixture_at_capacity($left);
                file_put_contents($file, $exact);
                [$status,$headers,$html] = $app->dispatch('GET','/admin/alerts',[],['request_ref'=>'']);
                test_assert_same(200, $status);
                test_assert_same('private, no-store, max-age=0', $headers['Cache-Control']);
                test_assert_true(str_contains($html, $message) && str_contains($html, 'All retained'));
                test_assert_true(!str_contains($html, sprintf('%024x', 1)));
                test_assert_same($exact, file_get_contents($file));
            }
        } finally {
            $app->close();
            OperatorAlertQueueFixture::closeReferenceFixture($fixture['root'], $file);
        }
    },
    'Private error export distinguishes limited and full without changing retained counts' => static function (): void {
        $fixture = OperatorAlertQueueFixture::referenceFixture();
        $app = new OperatorAlertQueueFixture(requestJournalRoot:$fixture['root']);
        $file = $fixture['file'];
        $query = ['request_ref'=>'', 'download_error_summary'=>'1'];
        try {
            [$status,,$body] = $app->dispatch('GET','/admin/alerts',[],$query);
            test_assert_same(200, $status);
            $room = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
            test_assert_same('room', $room['journal_capacity_state'] ?? null);
            test_assert_same(false, $room['journal_near_capacity']);

            $journal = new PlatformFailureJournal($fixture['root']);
            file_put_contents($file, '');
            test_assert_true($journal->record(new TypeError()) !== null);
            $shortest = strlen((string) file_get_contents($file));
            $limited = platform_fixture_at_capacity($shortest);
            $full = substr($limited, 0, -1) . " \n";
            $counts = null;
            foreach (['limited'=>$limited, 'full'=>$full] as $expected=>$exact) {
                file_put_contents($file, $exact);
                [$status,$headers,$body] = $app->dispatch('GET','/admin/alerts',[],$query);
                test_assert_same(200, $status);
                test_assert_same('private, no-store, max-age=0', $headers['Cache-Control']);
                $report = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
                test_assert_same(1, $report['format_version']);
                test_assert_same($expected, $report['journal_capacity_state'] ?? null);
                test_assert_same(true, $report['journal_near_capacity']);
                test_assert_same(false, $report['complete_telemetry']);
                $counts ??= $report['counts_all_retained'];
                test_assert_same($counts, $report['counts_all_retained']);
                foreach ([$fixture['root'], 'requests.jsonl', sprintf('%024x', 1)] as $private) {
                    test_assert_true(!str_contains($body, $private));
                }
                test_assert_same($exact, file_get_contents($file));
            }
        } finally {
            $app->close();
            OperatorAlertQueueFixture::closeReferenceFixture($fixture['root'], $file);
        }
    },
];
