<?php

declare(strict_types=1);

return [
    'email management explains blocked setup and labels controls that are available' => static function (): void {
        foreach ([
            ['pending', true, true, false, false, 'Review setup and billing steps'],
            ['active', false, true, false, false, 'Connect a domain on the hosting service'],
            ['active', false, false, false, false, 'Attach a primary domain before creating mailboxes'],
            ['active', true, true, true, true, 'Connect a mail app'],
            ['active', true, true, false, true, 'All mailbox slots are in use'],
            ['active', true, true, true, false, 'Create and activate an inbox'],
        ] as $index => [$status,$connected,$owned,$expectsMailbox,$expectsForwarder,$cue]) {
            $domain=['id'=>1,'domain_name'=>'mail.example.invalid','status'=>'dns_ready','is_primary'=>1,'dns_target'=>'example.invalid'];
            $service=['id'=>12,'customer_id'=>2,'name'=>'Fixture email','service_type'=>'email_service','product_name'=>'Email','status'=>$status,
                'billing_status'=>'paid','storage_gb'=>1,'email_accounts'=>2,'suspension_reason'=>null,'suspended_at'=>null,'website'=>null,
                'domains'=>$connected?[$domain]:[],'parent_service_id'=>10,'parent_service'=>['id'=>10,'customer_id'=>$owned?2:3,'name'=>'Fixture website','service_type'=>'website_hosting','status'=>'active'],
                'mail_settings'=>['hostname'=>'fixture.invalid','imap_port'=>993,'pop_port'=>995,'smtp_port'=>465,'security'=>'Fixture'],
                'mail_forwarders'=>[['id'=>31,'source_address'=>'demo@example.invalid','destination_address'=>'demo2@example.invalid']]];
            foreach(['backup_restores','backups','certificates','child_services','dns_nameservers','dns_records','events','mailboxes','provisioning_steps'] as $key) {$service[$key]=[];}
            if ($index===3 || $index===4) {
                for ($i=1; $i<=($index===4 ? 2 : 1); $i++) {
                    $service['mailboxes'][]=['id'=>$i,'service_id'=>12,'domain_id'=>1,'local_part'=>"mail$i",
                        'email_address'=>"mail$i@mail.example.invalid",'display_name'=>null,'status'=>'active','quota_mb'=>1024,
                        'provisioned_at'=>$i===1?'2026-12-07 01:00:00':null,'mailbox_path'=>$i===1?'/fixture/mail':null,
                        'last_error'=>null,'responder_enabled'=>0,'service_hold'=>0];
                }
            }
            if ($index === 3) { $service['purchased_mailbox_slots'] = 2; }
            $onboarding=['completed'=>0,'total'=>1,'progress'=>0,'status_label'=>'Fixture','steps'=>[]];
            $mail_action_feedback = match ($index) {
                0 => ['section' => 'business-email', 'type' => 'danger', 'message' => 'Try again <fixture>.'],
                3 => ['section' => 'forwarders', 'type' => 'success', 'message' => 'Saved <fixture>.'],
                default => null,
            };
            ob_start(); require dirname(__DIR__, 2) . '/views/customer/service-detail.php'; $s=(string)ob_get_clean();
            if ($index === 0) {
                $mailboxSection = substr($s, (int) strpos($s, 'id="business-email"'), (int) strpos($s, 'id="forwarders"') - (int) strpos($s, 'id="business-email"'));
                test_assert_true(str_contains($mailboxSection, 'role="alert"'));
                test_assert_true(str_contains($mailboxSection, 'Try again &lt;fixture&gt;.'));
                test_assert_same(1, substr_count($s, 'Try again &lt;fixture&gt;.'));
            }
            if ($index === 3) {
                $forwarderSection = substr($s, (int) strpos($s, 'id="forwarders"'));
                test_assert_true(str_contains($forwarderSection, 'role="status"'));
                test_assert_true(str_contains($forwarderSection, 'Saved &lt;fixture&gt;.'));
                test_assert_same(1, substr_count($s, 'Saved &lt;fixture&gt;.'));
                test_assert_true(str_contains($s, '1 of 2 mailbox slots used'));
                test_assert_true(str_contains($s, '1 saved forwarder'));
                test_assert_true(str_contains($s, 'aria-label="Inbox capacity"'));
                $previous = $_SESSION ?? [];
                $_SESSION = [\App\Services\CustomerSupportGrants::SESSION_KEY => ['synthetic' => true]];
                ob_start();
                try {
                    require dirname(__DIR__, 2) . '/views/customer/service-detail.php';
                    $assisted = (string) ob_get_contents();
                } finally {
                    ob_end_clean();
                    $_SESSION = $previous;
                }
                test_assert_true(str_contains($assisted, 'mail1@mail.example.invalid'));
                test_assert_true(str_contains($assisted, 'demo@example.invalid'));
                test_assert_true(str_contains($assisted, 'sign in directly'));
                test_assert_true(str_contains($assisted, '1 of 2 mailbox slots used'));
                test_assert_true(!str_contains($assisted, 'aria-label="Inbox capacity"'));
                test_assert_true(!str_contains($assisted, 'method="post"'));
                test_assert_true(!str_contains($assisted, 'type="password"'));
            }
            if ($expectsMailbox) {
                test_assert_same($index === 3, str_contains($s, '1024 MB (fixed)'));
                test_assert_same($index !== 3, str_contains($s, 'name="quota_mb"'));
            }
            test_assert_same($expectsMailbox,str_contains($s,'action="/services/12/mailboxes"'));
            test_assert_same($expectsForwarder,str_contains($s,'action="/services/12/forwarders"'));
            test_assert_true(str_contains($s,$cue));
            test_assert_true(str_contains($s,'demo@example.invalid'));
            test_assert_same($owned, str_contains($s,'href="/services/10#domains"'));
            test_assert_same($owned, str_contains($s,'href="/services/10#dns-records">View DNS records on the hosting service'));
            test_assert_same($owned, str_contains($s,'href="/services/10#ssl">View HTTPS certificates on the hosting service'));
            test_assert_same($owned, str_contains($s,'No DNS records are listed for the linked website yet.'));
            test_assert_same($owned, str_contains($s,'No HTTPS certificates are listed for the linked website yet.'));
            test_assert_same(!$owned, str_contains($s,'No linked hosting service is available from this page.'));
            test_assert_true(!str_contains($s,'action="/services/12/ssl/request"'));
            if ($expectsMailbox) {
                test_assert_true(str_contains($s,'for="new-mailbox-domain"'));
                test_assert_true(str_contains($s,'id="new-mailbox-domain"'));
                test_assert_true(str_contains($s,'autocomplete="new-password"'));
            }
            if ($expectsForwarder) {
                test_assert_true(str_contains($s,'for="new-forwarder-destination"'));
                test_assert_true(str_contains($s,'id="new-forwarder-destination"'));
                test_assert_true(str_contains($s,'<option value="mail1@mail.example.invalid">mail1@mail.example.invalid</option>'));
                test_assert_true(!str_contains($s,'<option value="mail2@mail.example.invalid">'));
            }
            if ($index===4) { foreach([1,2] as $i) {
                test_assert_same(1,substr_count($s,'id="mailbox-password-'.$i.'"'));
                test_assert_true(str_contains($s,'for="mail-message-'.$i.'"'));
            }}
        }
    },
];
