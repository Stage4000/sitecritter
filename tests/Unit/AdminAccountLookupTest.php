<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/Support/AdminAccountLookupFixture.php';

return [
    'the directory identifies namesakes by account ID and keeps search terms out of every record link' => static function (): void {
        $fixture = admin_account_lookup_fixture();
        try {
            [$status, $headers, $html] = $fixture->dispatch('GET', '/admin/customers', query: ['q'=>'northline.example.invalid']);
            test_assert_same(200, $status);
            test_assert_same('no-referrer', $headers['Referrer-Policy']);
            test_assert_true(str_contains($headers['Cache-Control'], 'private, no-store'));
            test_assert_true(str_contains($html, 'No services (1)'));
            foreach ([1, 4] as $id) {
                test_assert_true(str_contains($html, 'aria-label="Open Northline Studio, customer #' . $id . '"'));
                test_assert_true(str_contains($html, 'href="/admin/customers/' . $id . '#customer-invoices"'));
                test_assert_true(!str_contains($html, 'href="/admin/customers/' . $id . '?'));
            }
            test_assert_true(!str_contains($html, 'private-other@example.invalid'));
            test_assert_true(str_contains($html, 'href="/admin/customers/new"'));
            [$status, , $invalid] = $fixture->dispatch('GET', '/admin/customers', query: ['q'=>['invalid']]);
            test_assert_same(422, $status);
            test_assert_true(!str_contains($invalid, 'id="account-results"'));
            test_assert_true(!str_contains($invalid, 'id="account-no-services"'));
        } finally {
            $fixture->close();
        }
    },
    'the account index exposes only saved records in the current invoice scope and preserves checkout review' => static function (): void {
        $fixture = admin_account_lookup_fixture();
        try {
            $query = ['invoice_service'=>'10'];
            [$status, $headers, $html] = $fixture->dispatch('GET', '/admin/customers/1', query: $query);
            test_assert_same(200, $status);
            test_assert_true(str_contains($headers['Cache-Control'], 'private, no-store'));
            test_assert_true(str_contains($html, 'id="account-service-10" tabindex="-1"'));
            test_assert_true(str_contains($html, 'href="#account-service-10"'));
            test_assert_true(str_contains($html, 'Archive &lt;West&gt;'));
            test_assert_true(str_contains($html, '2 checkouts need review'));
            test_assert_true(str_contains($html, 'href="#invoice-516"'));
            test_assert_true(str_contains($html, 'href="#invoice-11"'));
            test_assert_same(2, substr_count($html, 'Checkout needs review.'));
            test_assert_true(str_contains($html, 'action="/admin/customers/1/preview"'));
            test_assert_true(str_contains($html, 'site-connection-fixture-token'));
            foreach (['id="invoice-512"', 'id="invoice-514"', 'id="invoice-515"', 'PRIVATE_OTHER_SERVICE', '/admin/customers/1/switch'] as $foreign) {
                test_assert_true(!str_contains($html, $foreign), $foreign);
            }
            test_assert_same(404, $fixture->dispatch('GET', '/admin/customers/2', query: $query)[0]);
            [, , $empty] = $fixture->dispatch('GET', '/admin/customers/4');
            test_assert_true(!str_contains($empty, 'id="account-lookup"'));
            test_assert_true(str_contains($empty, 'No invoice records for this customer.'));
        } finally {
            $fixture->close();
        }
    },
    'workspace access remains a dedicated CSRF-protected action and is absent on inactive accounts' => static function (): void {
        $fixture = admin_account_lookup_fixture(workspace: true);
        try {
            [$status, , $active] = $fixture->dispatch('GET', '/admin/customers/1');
            test_assert_same(200, $status);
            $document = new DOMDocument();
            @$document->loadHTML($active);
            $xpath = new DOMXPath($document);
            $form = '//form[@action="/admin/customers/1/switch" and @method="post"]';
            test_assert_same(1.0, $xpath->evaluate('count(' . $form . ')'));
            test_assert_same(1.0, $xpath->evaluate('count(' . $form . '//input[@value="site-connection-fixture-token"])'));
            test_assert_same(1.0, $xpath->evaluate('count(' . $form . '//input[@name="customer_workspace" and @value="1"])'));
            test_assert_same(0.0, $xpath->evaluate('count(//input[@id="account-lookup"]/ancestor::form)'));
            [$status, , $inactive] = $fixture->dispatch('GET', '/admin/customers/5');
            test_assert_same(200, $status);
            test_assert_true(!str_contains($inactive, 'action="/admin/customers/5/switch"'));
            test_assert_true(!str_contains($inactive, 'action="/admin/customers/5/preview"'));
        } finally {
            $fixture->close();
        }
    },
    'missing approval storage keeps the scoped record readable and offers only a fresh check' => static function (): void {
        $fixture = admin_account_lookup_fixture();
        try {
            [$status, $headers, $account] = $fixture->dispatch('GET', '/admin/customers/1', query: [
                'invoice_service' => '10', 'return' => 'https://untrusted.example.invalid',
            ]);
            test_assert_same(200, $status);
            test_assert_true(str_contains($headers['Cache-Control'], 'private, no-store'));
            foreach (['href="#customer-approvals"', 'Approval status unavailable', 'Retry approval check',
                'method="get" action="/admin/customers/1"', 'name="review" value="hosting"', 'name="invoice_service" value="10"',
                'Spring portfolio'] as $expected) {
                test_assert_true(str_contains($account, $expected), $expected);
            }
            foreach (['/raw-hosting-access', 'approval_receipt', 'Not approved', 'untrusted.example.invalid',
                'customer_raw_hosting_access', 'SQLSTATE'] as $absent) {
                test_assert_true(!str_contains($account, $absent), $absent);
            }
            [$foreign] = $fixture->dispatch('GET', '/admin/customers/1', query: ['invoice_service' => '12']);
            test_assert_same(404, $foreign);
        } finally {
            $fixture->close();
        }
    },
    'support staff can review records without administrative shortcuts and customers remain outside staff pages' => static function (): void {
        $fixture = admin_account_lookup_fixture();
        try {
            $fixture->actor = 6;
            [$status, , $directory] = $fixture->dispatch('GET', '/admin/customers');
            test_assert_same(200, $status);
            test_assert_true(!str_contains($directory, 'href="/admin/customers/new"'));
            test_assert_true(!str_contains($directory, 'href="/admin/staff"'));
            test_assert_true(str_contains($directory, 'href="/admin/customers/1#customer-invoices"'));
            [$status, , $account] = $fixture->dispatch('GET', '/admin/customers/1');
            test_assert_same(200, $status);
            test_assert_true(str_contains($account, 'id="account-lookup"'));
            test_assert_true(!str_contains($account, '/free-website-enrollment'));
            test_assert_true(!str_contains($account, '/raw-hosting-access'));
            $fixture->actor = 1;
            foreach (['/admin/customers', '/admin/customers/1'] as $path) {
                [$status, , $body] = $fixture->dispatch('GET', $path);
                test_assert_same(403, $status);
                test_assert_true(!str_contains($body, 'Northline Studio'));
            }
        } finally {
            $fixture->close();
        }
    },
];
