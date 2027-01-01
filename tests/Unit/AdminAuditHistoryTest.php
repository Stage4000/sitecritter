<?php

declare(strict_types=1);

use function Tests\Support\adminAuditHistoryFixture;

require_once dirname(__DIR__) . '/Support/AdminAuditHistoryFixture.php';

return [
    'catalog history uses only saved fields and computes per-unit changes in whole cents' => static function (): void {
        $event = ['plan_id'=>9, 'service_type'=>'domain_service', 'billing_model'=>'domain_annual',
            'rate_usd'=>'17.88', 'rate_before_usd'=>'18.99', 'changed_fields'=>['description','price','product_name'],
            'description'=>'PRIVATE_DESCRIPTION', 'renewal_amount'=>'PRIVATE_RENEWAL'];
        $change = \App\Services\CatalogRateHistory::fromEvent('catalog.product_updated', $event);
        test_assert_same('Domain · per year of registration', $change['unit']);
        test_assert_same('Down $1.11', $change['difference']);
        test_assert_same(['Product name', 'Description'], $change['details']);
        test_assert_true(!str_contains(json_encode($change, JSON_THROW_ON_ERROR), 'PRIVATE_'));
        $website = ['service_type'=>'website_hosting', 'billing_model'=>null, 'rate_usd'=>'0.01', 'rate_before_usd'=>'0.00'] + $event;
        $increase = \App\Services\CatalogRateHistory::fromEvent('catalog.product_updated', $website);
        test_assert_same('Up $0.01', $increase['difference']);
        $legacy = \App\Services\CatalogRateHistory::fromEvent('catalog.product_created',
            ['plan_id'=>9, 'service_type'=>'website_hosting', 'billing_model'=>null, 'rate_usd'=>'0.00']);
        test_assert_same(null, $legacy['difference']);
        test_assert_same([], $legacy['details']);
    },
    'Audit history combines filters before paging and preserves DNS privacy across both directions' => static function (): void {
        $fixture = adminAuditHistoryFixture();
        try {
            $service = $fixture->app->audit();
            $filters = ['q' => 'DNS authoritative synced', 'actor' => '4', 'entity' => 'domain', 'entity_id' => '30'];
            $page = $service->history($filters);
            test_assert_same(range(204, 106, -2), array_column($page['entries'], 'id'));
            test_assert_same(null, $page['auditNewer']);
            test_assert_same(106, $page['auditOlder']);
            test_assert_same(['domain', 'mailbox', 'service', 'website_page'], $page['entityTypes']);

            // An intervening new matching record must not shift events across a page boundary.
            $fixture->pdo->exec("INSERT INTO audit_logs VALUES (208,4,'dns.authoritative_synced','domain',30,'{}','2026-12-13 10:16:00')");
            $before = $fixture->rows('audit_logs');
            $fixture->pdo->exec('PRAGMA query_only=ON');
            $middle = $service->history($filters + ['before' => (string) $page['auditOlder']]);
            test_assert_same(range(104, 6, -2), array_column($middle['entries'], 'id'));
            test_assert_same(104, $middle['auditNewer']);
            test_assert_same(6, $middle['auditOlder']);
            $last = $service->history($filters + ['before' => (string) $middle['auditOlder']]);
            test_assert_same([4, 2], array_column($last['entries'], 'id'));
            test_assert_same(null, $last['auditOlder']);
            test_assert_same($middle, $service->history($filters + ['after' => (string) $last['auditNewer']]));
            $previous = $service->history($filters + ['after' => (string) $middle['auditNewer']]);
            test_assert_same($page['entries'], $previous['entries']);
            test_assert_same(204, $previous['auditNewer']);
            $newest = $service->history($filters + ['after' => (string) $previous['auditNewer']]);
            test_assert_same([208], array_column($newest['entries'], 'id'));
            test_assert_same(null, $newest['auditNewer']);
            test_assert_same(208, $newest['auditOlder']);
            [$status, $headers, $html] = $fixture->dispatch('GET', '/admin/audit', [], $filters + ['before' => '6']);
            test_assert_same(200, $status);
            test_assert_true(str_contains($headers['Cache-Control'], 'no-store'));
            test_assert_same('no-referrer', $headers['Referrer-Policy']);
            test_assert_true(str_contains($html, 'example.org'));
            test_assert_true(!str_contains($html, 'PRIVATE_'));
            test_assert_same($before, $fixture->rows('audit_logs'));
        } finally {
            $fixture->close();
        }
    },

    'Audit history searches action labels, codes or exact event numbers without searching names or saved details' => static function (): void {
        $fixture = adminAuditHistoryFixture();
        try {
            $fixture->pdo->exec('PRAGMA query_only=ON');
            $ids = static fn(array $params): array => array_column($fixture->app->audit()->history($params)['entries'], 'id');
            test_assert_same([205], $ids(['q' => '  Page Saved ']));
            test_assert_same([205], $ids(['q' => 'builder.page_saved']));
            test_assert_same([2], $ids(['q' => '#2']));
            test_assert_same([], $ids(['q' => '#2', 'actor' => '1']));
            test_assert_same([], $ids(['q' => 'contextneedle']));
            test_assert_same([], $ids(['q' => 'PRIVATE_COMMAND']));
            test_assert_same([], $ids(['q' => 'Admin']));
            test_assert_same([205], $ids(['entity_id' => '30', 'actor' => '1']));
            test_assert_same([], $ids(['entity_id' => '30', 'actor' => '1', 'entity' => 'service']));
            test_assert_same([207], $ids(['entity' => 'mailbox']));
            test_assert_same([], $ids(['entity' => 'mailbox', 'entity_id' => '30']));
            [$status, , $html] = $fixture->dispatch('GET', '/admin/audit', [], ['q' => '#205']);
            test_assert_same(200, $status);
            test_assert_true(str_contains($html, 'System &lt;script&gt;unsafe()&lt;/script&gt;'));
            test_assert_true(!str_contains($html, '<script>unsafe()'));
            test_assert_true(str_contains($html, 'All events by actor #1'));
            test_assert_true(str_contains($html, 'All events for Website page #30'));
            [$status, , $html] = $fixture->dispatch('GET', '/admin/audit', [], ['q' => '#206']);
            test_assert_same(200, $status);
            test_assert_true(!str_contains($html, 'PRIVATE_'));
            test_assert_true(str_contains($html, 'System or unlinked'));
            [$status, , $html] = $fixture->dispatch('GET', '/admin/audit', [], ['before' => '1']);
            test_assert_same(200, $status);
            test_assert_true(str_contains($html, 'No events on this page'));
            test_assert_true(!str_contains($html, 'No events recorded yet'));
        } finally {
            $fixture->close();
        }
    },

    'Catalog history uses only the saved rate with an exact product, action, plan, model and amount' => static function (): void {
        $fixture = adminAuditHistoryFixture();
        try {
            $record = $fixture->pdo->prepare('INSERT INTO audit_logs(actor_user_id,action,entity_type,entity_id,context_json,created_at)
                VALUES(4,?,?,9,?,?)');
            $save = static function (string $action, string $entity, array $data) use ($record): void {
                $record->execute([$action, $entity, json_encode($data, JSON_THROW_ON_ERROR), '2026-12-14 11:00:00']);
            };
            $created = 'catalog.product_created';
            $updated = 'catalog.product_updated';
            $event = ['plan_id'=>7, 'service_type'=>'email_service', 'billing_model'=>null, 'rate_usd'=>'18.10',
                'description'=>'PRIVATE_DETAILS', 'notes'=>['PRIVATE_NOTE']];
            $save($created, 'product', $event);
            $save($updated, 'product', $event + ['rate_before_usd'=>'18.10', 'changed_fields'=>['plan_name']]);
            $save($created, 'product', ['service_type'=>'website_hosting', 'rate_usd'=>'0.00'] + $event);
            $save($created, 'product', ['plan_id'=>2, 'billing_model'=>null]); // Legacy creation, no amount.
            $save($created, 'order', $event);
            $save('catalog.product_removed_from_sale', 'product', $event);
            $save($updated, 'product', $event + ['rate_before_usd'=>'10.00', 'changed_fields'=>['description']]);
            $save($updated, 'product', $event + ['rate_before_usd'=>'PRIVATE_RATE', 'changed_fields'=>['price']]);
            foreach ([['plan_id'=>null], ['billing_model'=>'domain_annual'], ['service_type'=>'PRIVATE_TYPE'],
                      ['rate_usd'=>'4.01e0'], ['rate_usd'=>'$99.00'], ['rate_usd'=>1.2], ['rate_usd'=>['PRIVATE_RATE']],
                      ['billing_model'=>'email_per_inbox_month','rate_usd'=>'0.00']] as $bad) {
                $save($created, 'product', $bad + $event);
            }
            foreach ([['description', 'description'], ['PRIVATE_FIELD'], [['description']], [1], ['plan_name', null]] as $badFields) {
                $save($updated, 'product', $event + ['rate_before_usd'=>'18.10', 'changed_fields'=>$badFields]);
            }
            $fixture->pdo->exec('PRAGMA query_only=ON');
            $filters = ['q'=>'catalog.product'];
            $entries = $fixture->app->audit()->history($filters)['entries'];
            $rates = array_column($entries, 'catalogRate');
            test_assert_same(3, count($rates));
            test_assert_same(['$0.00','$18.10','$18.10'], array_column($rates, 'current'));
            test_assert_same(null, $rates[1]['previous']);
            test_assert_same(['Plan name'], $rates[1]['details']);
            test_assert_same(null, $rates[1]['difference']);
            test_assert_same('Business email · flat monthly rate', $rates[1]['unit']);
            test_assert_true(!str_contains(json_encode($entries, JSON_THROW_ON_ERROR), 'PRIVATE_'));
            [$status, $headers, $html] = $fixture->dispatch('GET', '/admin/audit', [], $filters);
            test_assert_same(200, $status);
            test_assert_true(str_contains($headers['Cache-Control'], 'no-store'));
            test_assert_true(str_contains($html, 'Rate unchanged') && !str_contains($html, 'Previous rate'));
            test_assert_true(!str_contains($html, 'PRIVATE_') && !str_contains($html, '$99.00'));
        } finally {
            $fixture->close();
        }
    },

    'Older audit entries expose selected evidence without sending saved contexts to the browser' => static function (): void {
        $fixture = adminAuditHistoryFixture();
        try {
            $update = $fixture->pdo->prepare('UPDATE audit_logs SET action=?, entity_type=?, context_json=? WHERE id=?');
            $update->execute(['billing.stripe_additional_payment', 'invoice', '{"operator_alert_id":81,"settled_session":"PRIVATE_PAYMENT","additional_session":"PRIVATE_REFERENCE"}', 1]);
            $update->execute(['provisioning.completed', 'service', '{"job_id":12,"path":"PRIVATE_PATH","user_id":["PRIVATE_PAYLOAD"]}', 3]);
            $update->execute(['customer.registered', 'customer', '{"user_id":"53","email":"PRIVATE_EMAIL","zone":"PRIVATE_ZONE"}', 5]);
            $update->execute(['platform.integration_credential_replaced', 'platform_settings', '{"setting":"namesilo_api_key","value":"PRIVATE_KEY"}', 7]);
            $update->execute(['platform.integration_credential_replaced', 'platform_settings', '{"setting":"PRIVATE_SETTING"}', 9]);
            $update->execute(['builder.page_saved', 'website_page', '{"revision_id":32,"website_id":"PRIVATE_ID","note":"PRIVATE_NOTE"}', 11]);
            $update->execute(['email.mailbox_created', 'mailbox', 'PRIVATE_BROKEN_CONTEXT', 13]);
            $fixture->pdo->exec('PRAGMA query_only=ON');
            $query = ['before' => '14'];
            $history = $fixture->app->audit()->history($query);
            foreach ($history['entries'] as $entry) {
                test_assert_true(!array_key_exists('context_json', $entry));
            }
            test_assert_true(!str_contains(json_encode($history, JSON_THROW_ON_ERROR), 'PRIVATE_'));
            [$status, , $html] = $fixture->dispatch('GET', '/admin/audit', [], $query);
            test_assert_same(200, $status);
            foreach (['billing.stripe_additional_payment', 'Operator alert ID', '#81', 'Job ID', '#12',
                'User ID', '#53', 'namesilo_api_key', 'Revision ID', '#32', 'example.org', 'withheld for privacy'] as $evidence) {
                test_assert_true(str_contains($html, $evidence), $evidence);
            }
            test_assert_true(!str_contains($html, 'PRIVATE_'));
            test_assert_true(!str_contains($html, '<pre>'));
            $recent = $fixture->app->audit()->recent(207);
            test_assert_true(str_contains($recent[206]['context_json'], 'PRIVATE_PAYMENT'), 'Leave internal evidence intact.');
        } finally {
            $fixture->close();
        }
    },

    'Invalid audit filters do not silently widen the query, echo unsafe inputs or imply an empty log' => static function (): void {
        $fixture = adminAuditHistoryFixture();
        try {
            $fixture->pdo->exec('PRAGMA query_only=ON');
            foreach ([
                ['q' => ['DNS']], ['q' => '%'], ['q' => 'bad' . "\n" . 'line'], ['q' => '#0'], ['q' => '#-1'],
                ['q' => str_repeat('x', 151)], ['q' => '#'.PHP_INT_MAX.'0'], ['q' => '<img src=INVALID_MARKER>'],
                ['actor' => ['4']], ['actor' => '1 OR 2'], ['actor' => '0'], ['entity_id' => '4.0'], ['entity_id' => '+1'],
                ['entity' => 'INVALID_MARKER'], ['entity' => []], ['before' => '4', 'after' => '5'], ['before' => ''],
                ['after' => ['1']], ['before' => PHP_INT_MAX . '0'],
            ] as $query) {
                [$status, $headers, $html] = $fixture->dispatch('GET', '/admin/audit', [], $query);
                test_assert_same(422, $status, json_encode($query));
                test_assert_same('no-referrer', $headers['Referrer-Policy']);
                test_assert_true(str_contains($html, 'Check your filters'));
                test_assert_true(!str_contains($html, 'INVALID_MARKER'));
                test_assert_true(!str_contains($html, 'class="site-audit-event"'));
                test_assert_true(!str_contains($html, 'No events recorded yet'));
            }
        } finally {
            $fixture->close();
        }
    },

    'Audit routes and filter options require a current direct Super admin session on every page' => static function (): void {
        $fixture = adminAuditHistoryFixture();
        try {
            $query = ['actor' => '4', 'before' => '12'];
            $service = $fixture->app->audit();
            foreach ([null, 1, 2, 5] as $actor) {
                $fixture->actor = $actor;
                test_assert_same(null, $service->history($query));
                [$status, $headers, $html] = $fixture->dispatch('GET', '/admin/audit', [], ['q' => ['bad']]);
                test_assert_same(403, $status);
                test_assert_true(str_contains($headers['Cache-Control'], 'no-store'));
                test_assert_true(!str_contains($html, 'website_page'));
            }
            $fixture->actor = 2;
            $fixture->pdo->exec('INSERT INTO platform_super_admin_grants VALUES (2)');
            test_assert_same(200, $fixture->dispatch('GET', '/admin/audit', [], $query)[0]);
            $_SESSION['admin_customer_preview'] = ['actor' => 2];
            test_assert_same(null, $service->history($query));
            test_assert_same(403, $fixture->dispatch('GET', '/admin/audit', [], $query)[0]);
            unset($_SESSION['admin_customer_preview']);
            $fixture->pdo->exec('DELETE FROM platform_super_admin_grants WHERE user_id=2');
            test_assert_same(null, $service->history($query));
            test_assert_same(403, $fixture->dispatch('GET', '/admin/audit', [], $query)[0]);
            $fixture->actor = 4;
            $fixture->pdo->exec('ALTER TABLE audit_logs RENAME TO unavailable_audit_logs');
            [$status, $headers, $html] = $fixture->dispatch('GET', '/admin/audit', [], $query);
            test_assert_same(503, $status);
            test_assert_same('no-referrer', $headers['Referrer-Policy']);
            test_assert_true(str_contains($html, 'The audit log is unavailable'));
            test_assert_true(!str_contains($html, 'No events recorded yet'));
            test_assert_true(!str_contains($html, 'SQLSTATE'));
        } finally {
            $fixture->close();
        }
    },

    'Recorded date filters include exact saved calendar boundaries before pagination and fail closed' => static function (): void {
        $fixture = adminAuditHistoryFixture();
        try {
            $fixture->pdo->exec("UPDATE audit_logs SET created_at='2026-12-12 23:59:59' WHERE id=1;
                UPDATE audit_logs SET created_at='2026-12-13 00:00:00' WHERE id=2;
                UPDATE audit_logs SET created_at='2026-12-13 23:59:59' WHERE id=204;
                UPDATE audit_logs SET created_at='2026-12-14 00:00:00' WHERE id=207");
            $before = $fixture->rows('audit_logs');
            $fixture->pdo->exec('PRAGMA query_only=ON');
            $dates = ['recorded_from'=>'2026-12-13','recorded_through'=>'2026-12-13'];
            $service = $fixture->app->audit();
            $first = $service->history($dates);
            test_assert_same(range(206,157),array_column($first['entries'],'id'));
            test_assert_same($dates,$first['auditFilters']);
            $older = $service->history($dates+['before'=>'157']);
            test_assert_same(range(156,107),array_column($older['entries'],'id'));
            test_assert_same($dates,$older['auditFilters']);
            foreach ([[1,false],[2,true],[204,true],[207,false]] as [$id,$included]) {
                $result = $service->history($dates+['q'=>'#'.$id]);
                test_assert_same($included ? [$id] : [],array_column($result['entries'],'id'));
            }
            test_assert_same([1],array_column($service->history(['recorded_through'=>'2026-12-12'])['entries'],'id'));
            test_assert_same([207],array_column($service->history(['recorded_from'=>'2026-12-14'])['entries'],'id'));
            foreach ([['recorded_from'=>'2026-02-30'],['recorded_through'=>['2026-12-13']],['recorded_from'=>'2026-12-14','recorded_through'=>'2026-12-13'],['recorded_through'=>'9999-12-31'],['recorded_from'=>'INVALID_MARKER']] as $bad) {
                [$status,$headers,$html]=$fixture->dispatch('GET','/admin/audit',[],$bad);
                test_assert_same(422,$status);
                test_assert_same('no-referrer',$headers['Referrer-Policy']);
                test_assert_true(!str_contains($html,'class="site-audit-event"'));
                test_assert_true(!str_contains($html,'INVALID_MARKER'));
            }
            test_assert_same($before,$fixture->rows('audit_logs'));
        } finally {
            $fixture->close();
        }
    },
];
