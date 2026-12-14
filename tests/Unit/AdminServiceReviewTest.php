<?php

declare(strict_types=1);

use App\Services\AdminServiceReview;

require_once dirname(__DIR__) . '/Support/AdminServiceReviewFixture.php';

return [
    'staff review shortcuts follow the current saved state and never guess an invoice owner' => static function (): void {
        $record = ['id' => '17', 'customer_id' => '8'];
        foreach (['queued', 'provisioning', 'reactivating', 'failed', 'activation_failed', 'provisioning_failed'] as $status) {
            $action = AdminServiceReview::shortcut(['status' => $status] + $record);
            test_assert_same('/admin/services/17#provisioning-steps', $action['href'] ?? null);
        }
        foreach (['due', 'unpaid', 'overdue'] as $billing) {
            $action = AdminServiceReview::shortcut(['billing_status' => $billing] + $record);
            test_assert_same('/admin/customers/8?invoice_service=17#customer-invoices', $action['href'] ?? null);
        }
        foreach (['8x', '8&invoice_service=3', 0, null, [8]] as $bad) {
            test_assert_same(null, AdminServiceReview::shortcut(['status'=>'awaiting_payment', 'customer_id'=>$bad] + $record));
            test_assert_same(null, AdminServiceReview::shortcut(['status'=>'failed', 'id'=>$bad] + $record));
        }
        $overlap = $record + ['status'=>'activation_failed', 'billing_status'=>'overdue'];
        test_assert_same('setup', AdminServiceReview::shortcut($overlap)['section'] ?? null);
        test_assert_same('invoices', AdminServiceReview::shortcut($overlap, billingQueue: true)['section'] ?? null);
        $historical = ['status'=>'active', 'billing_status'=>'current', 'provisioning_steps'=>[['status'=>'failed']]];
        test_assert_same(null, AdminServiceReview::shortcut($record + $historical));
        test_assert_same(null, AdminServiceReview::shortcut($record + ['status'=>'unknown', 'billing_status'=>'unknown']));
    },
    'service review keeps read-only records and private searches within the existing staff access boundary' => static function (): void {
        $fixture = admin_service_review_fixture(withNewer: true);
        try {
            $query = ['q'=>'Fox & Finch', 'launch_stage'=>'failed', 'billing_status'=>'paid', 'before'=>'16'];
            [$status, $headers, $directory] = $fixture->dispatch('GET', '/admin/services', query: $query);
            test_assert_same(200, $status);
            test_assert_same('no-referrer', $headers['Referrer-Policy']);
            test_assert_true(str_contains($headers['Cache-Control'], 'private, no-store'));
            test_assert_true(str_contains($directory, 'href="/admin/services/11#provisioning-steps"'));
            test_assert_true(!str_contains($directory, '/admin/services/11?'));
            test_assert_true(!str_contains($directory, 'href="/admin/services/10"'));
            [$status, $headers, $detail] = $fixture->dispatch('GET', '/admin/services/11');
            test_assert_same(200, $status);
            test_assert_same('no-referrer', $headers['Referrer-Policy']);
            test_assert_true(str_contains($detail, 'id="provisioning-steps" tabindex="-1"'));
            test_assert_true(str_contains($detail, 'Prepare website storage'));
            test_assert_true(!str_contains($detail, 'PRIVATE_WORKER_DETAIL'));
            test_assert_same(404, $fixture->dispatch('GET', '/admin/customers/2', query: ['invoice_service'=>'10'])[0]);
            $fixture->actor = 1;
            foreach (['/admin/services','/admin/services/11','/admin/customers/1'] as $path) {
                test_assert_same(403, $fixture->dispatch('GET', $path, query: ['invoice_service'=>'10'])[0]);
            }
        } finally {
            $fixture->close();
        }
    },
    'pasted number recovery keeps both filters and only broadens a search on explicit request' => static function (): void {
        $fixture = admin_service_review_fixture();
        try {
            $query = ['q'=>'#11', 'launch_stage'=>'failed', 'billing_status'=>'paid'];
            [, , $html] = $fixture->dispatch('GET', '/admin/services', query: $query);
            test_assert_true(str_contains($html, 'href="/admin/services?q=11&amp;launch_stage=failed&amp;billing_status=paid"'));
            test_assert_true(!str_contains($html, 'id="service-details-11"'));
            $query['q'] = 'a" & /?#';
            [, , $html] = $fixture->dispatch('GET', '/admin/services', query: $query);
            test_assert_true(str_contains($html, 'href="/admin/services?q=a%22%20%26%20%2F%3F%23"'));
            $query['launch_stage'] = 'broken';
            [$status, , $html] = $fixture->dispatch('GET', '/admin/services', query: $query);
            test_assert_same(422, $status);
            test_assert_true(!str_contains($html, 'Search this term across'));
            test_assert_true(!str_contains($html, 'class="service-records"'));
        } finally {
            $fixture->close();
        }
    },
    'staff can inspect setup and scoped invoices without access to operations or job administration' => static function (): void {
        $fixture = admin_service_review_fixture();
        try {
            $fixture->actor = 6;
            [$status, , $directory] = $fixture->dispatch('GET', '/admin/services');
            test_assert_same(200, $status);
            test_assert_true(str_contains($directory, 'href="/admin/customers/1?invoice_service=10#customer-invoices"'));
            test_assert_true(str_contains($directory, 'href="/admin/services/11#provisioning-steps"'));
            [$status, , $detail] = $fixture->dispatch('GET', '/admin/services/11');
            test_assert_same(200, $status);
            test_assert_true(str_contains($detail, 'Provisioning job reference: #39'));
            test_assert_true(!str_contains($detail, '/admin/jobs/39'));
            test_assert_true(!str_contains($detail, '/admin/services/11/suspend'));
            test_assert_true(!str_contains($detail, '/admin/services/11/reactivate'));
            test_assert_same(403, $fixture->dispatch('GET', '/admin/jobs/39')[0]);
            test_assert_same(200, $fixture->dispatch('GET', '/admin/customers/1', query: ['invoice_service'=>'10'])[0]);
        } finally {
            $fixture->close();
        }
    },
];
