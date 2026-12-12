<?php
declare(strict_types=1);
return [
    'Forwarder directory only shows for multiple records and escapes both addresses' => static function (): void {
        $render = static function (array $forwarders): string {
            $service = ['mail_forwarders' => $forwarders];
            ob_start();
            require dirname(__DIR__, 2) . '/views/customer/partials/forwarder-directory.php';
            return (string) ob_get_clean();
        };
        $first = ['id'=>7, 'source_address'=>'sales@example.test', 'destination_address'=>'<owner>@example.test'];
        $second = ['id'=>8, 'source_address'=>'<help>@example.test', 'destination_address'=>'staff@example.test'];
        test_assert_true(str_contains($render([]), 'No forwarders configured.'));
        test_assert_true(!str_contains($render([$first]), 'Forwarder directory'));
        $html = $render([$first, $second]);
        test_assert_true(str_contains($html, 'aria-label="Forwarder directory"'));
        test_assert_true(str_contains($html, 'href="#forwarder-address-8"'));
        test_assert_true(str_contains($html, 'id="forwarder-address-8" tabindex="-1"'));
        test_assert_true(str_contains($html, '&lt;help&gt;@example.test'));
        test_assert_true(str_contains($html, '&lt;owner&gt;@example.test'));
        test_assert_true(!str_contains($html, '<form') && !str_contains($html, 'mailto:'));
    },
    'A saved email-service hold prevents destination changes and resume, but still allows pausing' => static function (): void {
        $service = ['id'=>38,'service_type'=>'email_service','status'=>'active','parent_service_id'=>12,
            'suspension_reason'=>'Private provider detail','mailboxes'=>[
            ['id'=>27,'service_id'=>38,'email_address'=>'staff@example.invalid','status'=>'active','service_hold'=>0],
        ], 'mail_forwarders'=>[
            ['id'=>70,'service_id'=>38,'source_address'=>'paused@example.invalid','destination_address'=>'staff@example.invalid','status'=>'paused'],
            ['id'=>71,'service_id'=>38,'source_address'=>'active@example.invalid','destination_address'=>'staff@example.invalid','status'=>'active'],
        ]];
        $canManageForwarders = true;
        ob_start();
        require dirname(__DIR__, 2) . '/views/customer/partials/forwarder-directory.php';
        $html = (string) ob_get_clean();
        test_assert_true(str_contains($html,'Saved inbox status: On hold.'));
        test_assert_true(str_contains($html,'Pause forwarding'));
        foreach (['Resume forwarding','Change destination','Private provider detail'] as $absent) {
            test_assert_true(!str_contains($html,$absent),$absent);
        }
    },
    'destination review is exact, service scoped and represents saved hold evidence only' => static function (): void {
        $service = ['id'=>38,'service_type'=>'email_service','status'=>'active','mailboxes'=>[
            ['id'=>27,'service_id'=>38,'email_address'=>'staff@example.invalid','status'=>'active','service_hold'=>1],
            ['id'=>28,'service_id'=>39,'email_address'=>'other@example.invalid','status'=>'active'],
            ['id'=>29,'service_id'=>38,'email_address'=>'duplicate@example.invalid','status'=>'active'],
            ['id'=>30,'service_id'=>38,'email_address'=>'duplicate@example.invalid','status'=>'failed'],
            ['id'=>31,'service_id'=>38,'email_address'=>'Staff@example.invalid','status'=>'active'],
        ], 'mail_forwarders'=>[
            ['id'=>71,'service_id'=>38,'source_address'=>'orders@example.invalid','destination_address'=>'staff@example.invalid'],
            ['id'=>72,'service_id'=>38,'source_address'=>'other@example.invalid','destination_address'=>'other@example.invalid'],
            ['id'=>73,'service_id'=>38,'source_address'=>'external@example.invalid','destination_address'=>'external@outside.invalid'],
            ['id'=>74,'service_id'=>39,'source_address'=>'foreign@example.invalid','destination_address'=>'staff@example.invalid'],
        ]];
        test_assert_same(['staff@example.invalid'=>['id'=>27,'status'=>'On hold']],App\Services\ForwarderMailboxReview::destinations($service));
        $emailDirectory = App\Services\EmailDirectorySearch::apply($service, null, null);
        ob_start();
        require dirname(__DIR__, 2) . '/views/customer/partials/forwarder-directory.php';
        $html = (string) ob_get_clean();
        test_assert_same(1,substr_count($html,'>Review destination inbox</a>'));
        test_assert_true(str_contains($html,'Saved inbox status: On hold. Delivery has not been checked.'));
        test_assert_true(str_contains($html,'href="/services/38?mailbox_reference=27#mailbox-address-27"'));
        test_assert_true(!str_contains($html,'Review destination inbox for foreign@example.invalid'));
    },
];
