<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/Support/SiteConnectionFixture.php';

use Tests\Support\SiteConnectionFixture;

/** Real current identity, SQLite, production routes and views; no website row. */
function statistics_custom_hosting_fixture(callable $test, array $config = []): void
{
    $fixture = new SiteConnectionFixture(config: $config);
    try {
        $fixture->pdo->exec('CREATE TABLE plans(id INTEGER PRIMARY KEY,builder_enabled INTEGER);
            INSERT INTO plans VALUES(1,0);
            ALTER TABLE services ADD COLUMN plan_id INTEGER DEFAULT 1;
            ALTER TABLE websites ADD COLUMN builder_enrolled INTEGER DEFAULT 0;');
        $send = static function (string $path = '/services/10/statistics', array $query = []) use ($fixture): array {
            [$status, $headers, $body] = $fixture->dispatch('GET', $path, query: $query);
            return ['status' => $status, 'headers' => $headers, 'body' => $body];
        };
        $test($fixture, $send);
    } finally { $fixture->close(); }
}

/** @return array{DOMDocument,DOMXPath} */
function statistics_custom_hosting_dom(string $html): array
{
    $document = new DOMDocument();
    $previous = libxml_use_internal_errors(true);
    try { $document->loadHTML('<?xml encoding="UTF-8">' . $html); }
    finally { libxml_clear_errors(); libxml_use_internal_errors($previous); }
    return [$document, new DOMXPath($document)];
}

return [
    'Statistics opens an owned custom hosting service without a website record and never invents traffic or writes' => static function (): void {
        statistics_custom_hosting_fixture(static function ($fixture, $send): void {
            $db = $fixture->pdo;
            $db->exec("UPDATE services SET name = 'Owned <script>custom</script> site' WHERE id=10");
            $before = $db->query('SELECT total_changes()')->fetchColumn();
            $tables = ['services','domains','websites','site_connection_heads','site_connection_operations','audit_logs','jobs','certificates'];
            $snapshot = [];
            foreach ($tables as $table) { $snapshot[$table] = $db->query('SELECT * FROM ' . $table . ' ORDER BY 1')->fetchAll(PDO::FETCH_ASSOC); }
            $db->exec('PRAGMA query_only=ON');
            $response = $send();
            test_assert_same(200, $response['status']);
            [$document, $xpath] = statistics_custom_hosting_dom($response['body']);
            test_assert_same(1, $xpath->query('//*[@id="statistics"]')->length);
            test_assert_same(1, $xpath->query('//*[@id="statistics-custom-hosting"]')->length);
            test_assert_same('Collection not connected', trim($xpath->query('//*[@id="statistics-status"]')->item(0)->textContent));
            test_assert_same(['—', '—'], array_map(static fn (DOMNode $node): string => $node->textContent, iterator_to_array($xpath->query('//*[contains(concat(" ", normalize-space(@class), " "), " stats-value ")]'))));
            test_assert_true(str_contains($response['body'], 'Owned &lt;script&gt;custom&lt;/script&gt; site'));
            test_assert_true(!str_contains($response['body'], '<script>custom</script>'));
            foreach (['/services/10#site-health','/services/10/connection'] as $path) {
                test_assert_same(1, $xpath->query('//*[@id="statistics-custom-hosting"]//a[@href="' . $path . '"]')->length);
            }
            foreach (['/services/10/builder','/services/10/forms','/services/10/media','/services/10/articles','/services/10/forum','/services/10/store/products','/services/10/paid-access'] as $path) {
                test_assert_same(0, $xpath->query('//nav[@aria-label="Website navigation"]//a[@href="' . $path . '"]')->length);
            }
            test_assert_same(2, $xpath->query('//nav[@aria-label="Website navigation"]//a[@href="/services/10/statistics" and @aria-current="page"]')->length);
            test_assert_true(!str_contains($response['body'], 'Synthetic preview — not real traffic.'));
            test_assert_same($before, $db->query('SELECT total_changes()')->fetchColumn());
            foreach ($tables as $table) { test_assert_same($snapshot[$table], $db->query('SELECT * FROM ' . $table . ' ORDER BY 1')->fetchAll(PDO::FETCH_ASSOC)); }
            test_assert_same(0, $fixture->observer->calls);
        });
    },

    'Custom-site Statistics preserves date navigation timezone invalid recovery and same-site connection reads' => static function (): void {
        statistics_custom_hosting_fixture(static function ($fixture, $send): void {
            $db = $fixture->pdo;
            $before = $db->query('SELECT total_changes()')->fetchColumn();
            $db->exec('PRAGMA query_only=ON');
            $response = $send(query: ['period'=>'custom','start'=>'2026-10-01','end'=>'2026-10-03','timezone'=>'America/New_York']);
            test_assert_same(200, $response['status']);
            [$document, $xpath] = statistics_custom_hosting_dom($response['body']);
            $previous = $xpath->query('//nav[@aria-label="Report periods"]/a[normalize-space()="Previous period"]')->item(0);
            test_assert_true($previous instanceof DOMElement);
            parse_str((string) parse_url($previous->getAttribute('href'), PHP_URL_QUERY), $query);
            test_assert_same(['period'=>'custom','start'=>'2026-09-28','end'=>'2026-09-30','timezone'=>'America/New_York'], $query);
            test_assert_same(200, $send(query: $query)['status']);
            $invalid = $send(query: ['timezone'=>['invalid']]);
            test_assert_same(422, $invalid['status']);
            test_assert_true(str_contains($invalid['body'], 'Showing the default last 7 completed days in UTC'));
            test_assert_true(str_contains($invalid['body'], 'Statistics for your custom website'));
            $connection = $send('/services/10/connection');
            test_assert_same(200, $connection['status']);
            test_assert_true(str_contains($connection['body'], 'Website connection'));
            test_assert_same(0, $fixture->observer->calls);
            test_assert_same($before, $db->query('SELECT total_changes()')->fetchColumn());
        });
    },

    'Custom-site Statistics retains fresh identity tenant role hosting and storage failure fences' => static function (): void {
        statistics_custom_hosting_fixture(static function ($fixture, $send): void {
            foreach ([2=>404,3=>302,4=>302,5=>200] as $actor=>$status) {
                $fixture->actor = $actor;
                $response = $send();
                test_assert_same($status, $response['status']);
                if ($status !== 200) { test_assert_true(!str_contains($response['body'], 'Custom PHP site')); }
            }
            // Existing mixed customer/support read policy is preserved.
            $fixture->actor = 1;
            $fixture->pdo->exec('DELETE FROM user_roles WHERE user_id=1');
            test_assert_same(404, $send()['status']);
            $fixture->pdo->exec('INSERT INTO user_roles VALUES(1,1)');
            test_assert_same(404, $send('/services/12/statistics')['status']);
            test_assert_same(404, $send('/services/999/statistics')['status']);
            test_assert_same(404, $send('/services/0/statistics')['status']);
            $fixture->pdo->exec("UPDATE services SET service_type='email_service' WHERE id=10");
            test_assert_same(404, $send()['status']);
            $fixture->pdo->exec("UPDATE services SET service_type='website_hosting',status='suspended',parent_hold_service_id=10 WHERE id=10");
            test_assert_same(200, $send()['status']);
            $fixture->pdo->exec('DROP TABLE websites');
            $broken = $send();
            test_assert_same(503, $broken['status']);
            test_assert_true(!str_contains($broken['body'], 'Custom PHP site'));
            test_assert_true(!str_contains($broken['body'], 'no such table'));
            $fixture->actor = null;
            test_assert_same('/login', $send()['headers']['Location']);
        });
    },

    'Statistics keeps report, downloads, redirects and errors private without changing access or observation' => static function (): void {
        statistics_custom_hosting_fixture(static function ($fixture, $send): void {
            $db = $fixture->pdo;
            $before = $db->query('SELECT total_changes()')->fetchColumn();
            $db->exec('PRAGMA query_only=ON');
            $private = static function (array $response, int $status): void {
                test_assert_same($status, $response['status']);
                foreach (['Cache-Control'=>'private, no-store', 'Referrer-Policy'=>'no-referrer',
                    'X-Content-Type-Options'=>'nosniff', 'X-Robots-Tag'=>'noindex, nofollow'] as $name => $value) {
                    test_assert_same($value, $response['headers'][$name] ?? null);
                }
                test_assert_true(!isset($response['headers']['Content-Disposition']));
            };
            $private($send(), 200);
            $private($send(query: ['timezone'=>['invalid']]), 422);
            $private($send(query: ['download_daily'=>'1']), 422);
            $private($send('/services/999/statistics'), 404);
            $fixture->actor = 2;
            $foreign = $send(query: ['download_daily'=>'comparison']);
            $private($foreign, 404);
            test_assert_true(!str_contains($foreign['body'], 'Custom PHP site'));
            $fixture->actor = 4;
            $staff = $send(query: ['download_daily'=>'1']);
            $private($staff, 302);
            test_assert_same('/admin', $staff['headers']['Location']);
            $fixture->actor = null;
            $signedOut = $send(query: ['download_daily'=>'1']);
            $private($signedOut, 302);
            test_assert_same('/login', $signedOut['headers']['Location']);
            test_assert_same($before, $db->query('SELECT total_changes()')->fetchColumn());
            test_assert_same(0, $fixture->observer->calls);
        });
        statistics_custom_hosting_fixture(static function ($fixture, $send): void {
            $fixture->pdo->exec('DROP TABLE websites');
            $response = $send();
            test_assert_same(503, $response['status']);
            test_assert_same('private, no-store', $response['headers']['Cache-Control'] ?? null);
            test_assert_same('no-referrer', $response['headers']['Referrer-Policy'] ?? null);
            test_assert_true(!str_contains($response['body'], 'no such table'));
        });
    },

    'Optional Statistics website context preserves Builder and unenrolled site behavior' => static function (): void {
        statistics_custom_hosting_fixture(static function ($fixture, $send): void {
            $fixture->pdo->exec("INSERT INTO websites(id,service_id,name,builder_enrolled) VALUES(20,10,'Existing Builder site',1);
                UPDATE plans SET builder_enabled=1");
            $builder = $send();
            test_assert_same(200, $builder['status']);
            test_assert_true(str_contains($builder['body'], 'Existing Builder site'));
            test_assert_true(str_contains($builder['body'], 'href="/services/10/builder"'));
            test_assert_true(!str_contains($builder['body'], 'id="statistics-custom-hosting"'));
            $fixture->pdo->exec('UPDATE websites SET builder_enrolled=0');
            $custom = $send();
            test_assert_same(200, $custom['status']);
            test_assert_true(!str_contains($custom['body'], 'href="/services/10/builder"'));
            test_assert_true(str_contains($custom['body'], 'href="/services/10/forms"'));
        });
    },

    'Website navigation discovers custom-site Statistics while preserving missing-site and owner-role restrictions' => static function (): void {
        $render = static function (array $roles, ?string $type = 'website_hosting'): string {
            $service = ['id'=>10];
            if ($type !== null) { $service['service_type'] = $type; }
            $canEdit = false; $workspaceHasSiteRecord = false; $workspaceSection = 'overview';
            $authUser = ['roles'=>$roles];
            ob_start();
            try { require dirname(__DIR__, 2) . '/views/customer/partials/site-navigation.php'; return (string) ob_get_contents(); }
            finally { ob_end_clean(); }
        };
        $owner = $render(['customer']);
        test_assert_same(2, substr_count($owner, 'href="/services/10/statistics"'));
        test_assert_same(2, substr_count($render(['customer'], null), 'href="/services/10/statistics"'), 'Existing content-module contexts can omit service_type.');
        foreach (['/forms','/media','/builder','/articles','/forum','/store/products','/paid-access'] as $path) {
            test_assert_true(!str_contains($owner, 'href="/services/10' . $path . '"'));
        }
        foreach ([['member'],['support'],['admin'],['admin','customer']] as $roles) {
            test_assert_true(!str_contains($render($roles), 'href="/services/10/statistics"'));
        }
        test_assert_true(!str_contains($render(['customer'], 'email_service'), 'href="/services/10/statistics"'));
    },
];
