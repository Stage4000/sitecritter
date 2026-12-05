<?php
$savePaused = $savePaused ?? false;
$recipientInvalid = $recipientInvalid ?? false;
?>
<div class="site-workspace site-alert-settings" data-forms-settings data-unsaved="<?= $unsaved ? 'true' : 'false' ?>" data-save-paused="<?= $savePaused ? 'true' : 'false' ?>">
    <p><?= e($website['name']) ?></p>
    <h1>Email alerts</h1>
    <?php require __DIR__ . '/partials/site-navigation.php'; ?>
    <p>Keep every contact message in your website inbox. You can also request an email alert at one address.</p>
    <p>Last confirmed on this page: <strong data-confirmed-alert-preference><?= $enabled ? 'Email alerts requested' : 'Email alerts off' ?></strong>.
        Changes below do not take effect until saved.</p>
    <p class="settings-notice" data-sending-inactive<?= $platform_enabled ? ' hidden' : '' ?>><strong>Email sending is not active on this platform.</strong> You can save your preferences now. Messages stay in your inbox; no email is sent while sending is off.</p>
    <div class="settings-notice" data-settings-feedback role="alert"<?= $notice === '' ? ' hidden' : '' ?>>
        <strong>Your edits are not confirmed saved.</strong>
        <p id="recipient-error"><?= e($notice) ?></p>
        <a href="#alert-recipient" data-recipient-link<?= !$recipientInvalid ? ' hidden' : '' ?>>Go to email address</a>
    </div>
    <p data-settings-comparison<?= !$unsaved ? ' hidden' : '' ?>>Last loaded address: <strong><?= e($recipient !== '' ? $recipient : 'No address saved') ?></strong>. Email alerts are <?= $enabled ? 'requested' : 'off' ?> in the last loaded settings.</p>
    <section data-settings-recovery aria-labelledby="email-settings-recovery"<?= !$savePaused ? ' hidden' : '' ?>>
        <h2 id="email-settings-recovery">How to finish saving</h2>
        <ol>
            <li>Keep this tab open. <a class="site-link" href="/services/<?= (int)$service['id'] ?>/forms/email-settings" target="_blank" rel="noopener noreferrer">Open a fresh copy in a new tab</a>.</li>
            <li>Compare the current settings in the new tab with your edits below. If the new tab already shows what you wanted, you do not need to save again.</li>
            <li>If you still want to make a change, enter only that change in the new tab and choose Save email settings there. Keep this tab open until the new tab confirms the save.</li>
        </ol>
    </section>
    <form method="post" action="/services/<?= e((string)$service['id']) ?>/forms/email-settings" class="email-settings-form">
        <?= csrf_input() ?>
        <input type="hidden" name="settings_identity" value="<?= e($settingsSnapshot['identity']) ?>">
        <input type="hidden" name="revision" value="<?= e((string)$revision) ?>">
        <label for="alert-recipient"><strong>Where should email alerts go?</strong></label>
        <p id="recipient-help">Use an address you control and check regularly. We will not use your billing address unless you enter it here.</p>
        <input id="alert-recipient" name="recipient" type="email" maxlength="254" autocomplete="email"
               <?= $recipientInvalid ? 'aria-invalid="true"' : '' ?>
               aria-describedby="<?= $recipientInvalid ? 'recipient-error ' : '' ?>recipient-help forms-settings-status" value="<?= e($values['recipient']) ?>">
        <label class="email-checkbox" for="alert-enabled"><input id="alert-enabled" type="checkbox" aria-describedby="forms-settings-status" name="enabled" value="1" <?= $values['enabled'] ? 'checked' : '' ?>> Request email alerts for new messages</label>
        <p>Changing these settings stops alerts that have not started sending. An alert already being sent cannot be recalled. Saved contact messages are never removed.</p>
        <button type="submit"<?= $savePaused ? ' disabled' : '' ?>>Save email settings</button>
        <button type="button" class="email-settings-discard" data-discard-alert-edits hidden>Discard unsaved edits</button>
        <p id="forms-settings-status" role="status" aria-live="polite"><?= $unsaved ? 'Your changes are not confirmed saved. Keep this page open while you review them.' : 'Choose Save email settings to keep changes.' ?></p>
        <a class="site-link" href="/services/<?= e((string)$service['id']) ?>/forms">Back to messages</a>
    </form>
    <script type="application/json" data-settings-snapshot><?= json_encode($settingsSnapshot, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR) ?></script>
    <script src="/assets/email-alert-save.js?v=5" defer></script>
    <script src="/assets/forms-settings.js?v=inline-1" defer></script>
    <details class="email-alert-preview">
        <summary>Preview a sample email alert</summary>
        <p id="email-alert-preview-note">This is a sample, not a test email. Opening it does not send mail or save settings.</p>
        <p>Real alerts include the visitor’s message and any contact details they provided. Choose a mailbox you control and only share alerts with people who should see them.</p>
        <div class="email-alert-preview-message" role="group" aria-label="Sample email message" aria-describedby="email-alert-preview-note">
            <p><strong>Subject:</strong> <?= e(\App\Services\FormsAlertMessage::SUBJECT) ?></p>
            <pre><?= e(\App\Services\FormsAlertMessage::sampleBody()) ?></pre>
        </div>
    </details>
    <h2>How to check an alert</h2>
    <p>Open a message to see its email status. “Accepted by the mail system” does not guarantee it reached the inbox. If the outcome is unknown, check the receiving inbox before considering another email.</p>
</div>
<style>
.email-settings-form { display: grid; gap: 16px; max-width: 44rem; }
.email-settings-form input[type=email] { box-sizing: border-box; width: 100%; min-height: 48px; padding: 10px; font: inherit; border: 1px solid #63758a; border-radius: 6px; }
.email-settings-form button,.site-workspace .email-retry-button { font: inherit; min-height: 48px; padding: 10px 16px; background: #124a83; color: #fff; border: 2px solid #124a83; border-radius: 6px; cursor: pointer; }
.email-settings-form button:disabled { opacity: .65; cursor: default; }
.email-settings-form :focus-visible,.site-workspace .email-retry-button:focus-visible { outline: 3px solid #182230; outline-offset: 4px; }
.email-checkbox { display: flex; align-items: center; gap: 12px; min-height: 48px; cursor: pointer; }.email-checkbox input { width: 24px; height: 24px; flex-shrink: 0; }
.settings-notice { border-left: 5px solid #856000; background: #fff7d6; color: #352900; padding: 16px; margin: 16px 0; }
.site-alert-settings { overflow-wrap: anywhere; }
.site-alert-settings .email-settings-form input[type=email] { color: var(--dash-ink); background: var(--dash-surface); border-color: var(--dash-muted); }
.site-alert-settings .email-settings-form button { color: var(--dash-on-action); background: var(--dash-action); border-color: var(--dash-action); }
.site-alert-settings .email-settings-form .email-settings-discard { color: var(--dash-ink); background: var(--dash-surface); border-color: var(--dash-muted); }
.site-alert-settings .settings-notice { color: var(--dash-ink); background: var(--dash-next); border-color: var(--dash-action); }
.site-alert-settings .settings-notice a { color: inherit; }
.site-alert-settings :is(a, button, input):focus-visible { outline: 3px solid var(--dash-action); outline-offset: 4px; }
.site-alert-settings .email-settings-form input[aria-invalid=true] { border: 2px solid var(--dash-danger); }
.site-alert-settings .site-link { display: inline-flex; align-items: center; min-height: 44px; }
.site-alert-settings [hidden] { display: none !important; }
.site-alert-settings .email-alert-preview { margin-block: 1.5rem; max-width: 44rem; }
.site-alert-settings .email-alert-preview summary { min-height: 44px; padding-block: .55rem; cursor: pointer; }
.site-alert-settings .email-alert-preview summary:focus-visible { outline: 3px solid var(--dash-action); outline-offset: 4px; }
.site-alert-settings .email-alert-preview-message { padding: .85rem; border: 1px solid var(--dash-muted); border-radius: .5rem; }
.site-alert-settings .email-alert-preview-message pre { font: inherit; white-space: pre-wrap; overflow-wrap: anywhere; margin: 0; }
@media (forced-colors: active) { .site-alert-settings :is(a, button, input, summary):focus-visible { outline-color: Highlight; } }
</style>
