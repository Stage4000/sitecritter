<?php

declare(strict_types=1);

/** @param array<string,mixed> $context */
function form_delivery_view(string $name, array $context): string
{
    if ($name === 'email-alert-settings') {
        $context['settingsSnapshot'] = App\Services\FormsSettingsSnapshot::forSettings([
            'website_id'=>20, 'service_id'=>10, 'customer_id'=>1,
            'recipient'=>$context['recipient'], 'enabled'=>$context['enabled'],
            'revision'=>$context['revision'], 'platform_enabled'=>$context['platform_enabled'],
        ],1);
    }
    extract($context);
    ob_start();
    try { require dirname(__DIR__, 2) . '/views/customer/' . $name . '.php'; return (string)ob_get_contents(); }
    finally { ob_end_clean(); }
}

return [
    'Email settings view preserves escaped edits and clearly distinguishes saved settings from platform activation' => static function (): void {
        $html = form_delivery_view('email-alert-settings', [
            'website'=>['name'=>'Synthetic <script>site</script>'], 'service'=>['id'=>10], 'canEdit'=>false,
            'workspaceSection'=>'email', 'message'=>null, 'platform_enabled'=>false,
            'notice'=>'Review <script>bad</script>', 'unsaved'=>true, 'savePaused'=>true, 'recipient'=>'saved@example.test', 'enabled'=>false,
            'values'=>['recipient'=>'"><script>unsaved</script>', 'enabled'=>true], 'revision'=>7,
        ]);
        test_assert_true(str_contains($html, 'Email sending is not active on this platform.'));
        test_assert_true(str_contains($html, 'Your edits are not confirmed saved.') && str_contains($html, 'saved@example.test'));
        test_assert_true(!str_contains($html, '<script>') && str_contains($html, '&lt;script&gt;unsaved&lt;/script&gt;'));
        test_assert_true(str_contains($html, 'name="revision" value="7"') && str_contains($html, 'name="_csrf"'));
        test_assert_true(str_contains($html, 'action="/services/10/forms/email-settings"') && str_contains($html, 'role="alert"'));
        test_assert_true(str_contains($html, 'type="submit" disabled') && str_contains($html, 'Open a fresh copy in a new tab') && str_contains($html, 'forms-settings-status'));
        test_assert_true(str_contains($html, 'Save email settings') && str_contains($html, 'Back to messages'));
        test_assert_true(str_contains($html, 'min-height: 48px') && str_contains($html, ':focus-visible'));
        test_assert_true(str_contains($html, 'cannot be recalled') && !str_contains($html, 'Edit website'));
        test_assert_true(!str_contains($html, 'autofocus'), 'Paused saves must lead to comparison, not a field correction.');
        test_assert_true(str_contains($html, 'data-settings-feedback role="alert" hidden'));
        test_assert_true(!str_contains($html, 'aria-invalid="true"') && str_contains($html, 'aria-describedby="recipient-help forms-settings-status"'));
        test_assert_true(str_contains($html, 'name="settings_identity" value="1:1:10:20"'));
        test_assert_true(str_contains($html, 'type="application/json" data-settings-snapshot'));
    },
    'Recipient validation links the error summary and input to each other' => static function (): void {
        $html = form_delivery_view('email-alert-settings', [
            'website'=>['name'=>'Example'], 'service'=>['id'=>10], 'canEdit'=>false,
            'platform_enabled'=>false, 'notice'=>'Enter an email address.', 'recipientInvalid'=>true,
            'unsaved'=>true, 'recipient'=>'', 'enabled'=>false, 'values'=>['recipient'=>'', 'enabled'=>true], 'revision'=>0,
        ]);
        test_assert_true(str_contains($html, 'data-settings-feedback role="alert" tabindex="-1" autofocus'));
        test_assert_true(str_contains($html, 'data-settings-interruption role="alert" hidden'));
        test_assert_true(str_contains($html, '<p id="recipient-error">Enter an email address.</p>'));
        test_assert_true(str_contains($html, '<a href="#alert-recipient" data-recipient-link>'));
        test_assert_true(preg_match('/<input id="alert-recipient"[^>]+aria-invalid="true"[^>]+aria-describedby="recipient-error recipient-help forms-settings-status"/', $html) === 1);
    },
    'Message status renders safe uncertainty guidance without offering unsafe retry' => static function (): void {
        $message=['id'=>3,'submitted_name'=>'Synthetic','created_at'=>'2026-10-31','page_title'=>'Contact','submitted_email'=>'visitor@example.test','submitted_phone'=>null,'submitted_message'=>'<script>payload</script>', 'email_state'=>'unknown','email_updated_at'=>'2026-10-31','email_can_retry'=>false];
        $html=form_delivery_view('message-detail', ['website'=>['name'=>'Fixture'],'service'=>['id'=>10],'canEdit'=>false,'message'=>$message,'before'=>null,'delivery_settings'=>['revision'=>2]]);
        test_assert_true(str_contains($html,'Automatic retry is off to avoid duplicates.') && !str_contains($html,'/retry-email'));
        test_assert_true(str_contains($html,'&lt;script&gt;payload&lt;/script&gt;') && !str_contains($html,'<script>payload'));
        test_assert_true(str_contains($html,'Reply by email') && str_contains($html,'href="mailto:visitor%40example.test"'));
        test_assert_true(str_contains($html,'This does not send an email automatically') && !str_contains($html,'?subject='));
    },
    'Reply link is absent for legacy invalid addresses and never injects mail headers' => static function (): void {
        $base=['id'=>3,'submitted_name'=>'Synthetic','created_at'=>'2026-10-31','page_title'=>'Contact',
            'submitted_phone'=>null,'submitted_message'=>'Fixture','email_state'=>'disabled','email_can_retry'=>false];
        $context=['website'=>['name'=>'Fixture'],'service'=>['id'=>10],'canEdit'=>false,
            'before'=>null,'delivery_settings'=>['revision'=>2]];
        $invalid=form_delivery_view('message-detail', $context+['message'=>$base+['submitted_email'=>'bad@example.test?bcc=other@example.test']]);
        test_assert_true(!str_contains($invalid,'mailto:') && str_contains($invalid,'copy a valid email address'));
        $valid=form_delivery_view('message-detail', $context+['message'=>$base+['submitted_email'=>'person+tag@example.test']]);
        test_assert_true(str_contains($valid,'href="mailto:person%2Btag%40example.test"'));
        test_assert_true(!str_contains($valid,'?bcc=') && !str_contains($valid,'?subject='));
    },
    'A failed alert does not blame settings and links only for the existing customer role' => static function (): void {
        $message=['id'=>3,'submitted_name'=>'Synthetic','created_at'=>'2026-10-31','page_title'=>'Contact',
            'submitted_email'=>'visitor@example.test','submitted_phone'=>null,'submitted_message'=>'Fixture',
            'email_state'=>'failed_preflight','email_can_retry'=>false];
        $context=['website'=>['name'=>'Fixture'],'service'=>['id'=>10],'canEdit'=>false,'message'=>$message,
            'before'=>null,'delivery_settings'=>['revision'=>2]];
        foreach ([false,true] as $mayReview) {
            $html=form_delivery_view('message-detail', $context+['canChangeInbox'=>$mayReview]);
            test_assert_true(str_contains($html,'Email alert wasn’t sent') && str_contains($html,'The visitor’s message is still saved here.'));
            test_assert_true(str_contains($html,'This alert can’t be retried from this message.') && !str_contains($html,'/retry-email'));
            test_assert_same($mayReview, str_contains($html,'href="/services/10/forms/email-settings?from_message=3">Review email alert settings'));
            test_assert_same($mayReview, str_contains($html,'If the settings look right, contact SiteCritter support.'));
        }
        test_assert_same('Not sent', App\Services\FormsDeliveryService::statusLabel('failed_preflight'));
    },
    'Known-safe retry uses scoped POST and CSRF rather than a sending link' => static function (): void {
        $message=['id'=>3,'submitted_name'=>'Synthetic','created_at'=>'2026-10-31','page_title'=>'Contact','submitted_email'=>'visitor@example.test','submitted_phone'=>null,'submitted_message'=>'Fixture','email_state'=>'failed','email_can_retry'=>true];
        $html=form_delivery_view('message-detail', ['website'=>['name'=>'Fixture'],'service'=>['id'=>10],'canEdit'=>false,'message'=>$message,'before'=>25,'archiveView'=>true,'delivery_settings'=>['revision'=>9]]);
        test_assert_true(str_contains($html,'method="post" action="/services/10/forms/3/retry-email?view=archived&amp;before=25"'));
        test_assert_true(str_contains($html,'name="_csrf"') && str_contains($html,'name="revision" value="9"'));
        test_assert_true(str_contains($html,'Try this email alert') && str_contains($html,'/forms?view=archived&amp;before=25'));
        test_assert_true(!str_contains($html,'href="/services/10/forms/3/retry-email'));
    },
];
