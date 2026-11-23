<?php
$savePaused = $savePaused ?? false;
$recipientInvalid = $recipientInvalid ?? false;
?>
<div class="site-workspace" data-forms-settings data-unsaved="<?= $unsaved ? 'true' : 'false' ?>" data-save-paused="<?= $savePaused ? 'true' : 'false' ?>">
    <p><?= e($website['name']) ?></p>
    <h1>Email alerts</h1>
    <?php require __DIR__ . '/partials/site-navigation.php'; ?>
    <p>Keep every contact message in your website inbox. You can also request an email alert at one address.</p>
    <?php if (!$platform_enabled): ?><p class="settings-notice"><strong>Email sending is not active on this platform.</strong> You can save your preferences now. Messages stay in your inbox; no email is sent while sending is off.</p><?php endif; ?>
    <?php if ($notice !== ''): ?>
        <div class="settings-notice" role="alert">
            <strong><?= $unsaved ? 'Your edits are not confirmed saved.' : 'Please review these settings.' ?></strong>
            <p<?= $recipientInvalid ? ' id="recipient-error"' : '' ?>><?= e($notice) ?></p>
            <?php if ($recipientInvalid): ?><a href="#alert-recipient">Go to email address</a><?php endif; ?>
        </div>
    <?php endif; ?>
    <?php if ($unsaved): ?><p>Last loaded address: <strong><?= e($recipient !== '' ? $recipient : 'No address saved') ?></strong>. Email alerts are <?= $enabled ? 'requested' : 'off' ?> in the last loaded settings.</p><?php endif; ?>
    <?php if ($savePaused): ?>
        <section aria-labelledby="email-settings-recovery">
            <h2 id="email-settings-recovery">How to finish saving</h2>
            <ol>
                <li>Keep this tab open. <a class="site-link" href="/services/<?= (int)$service['id'] ?>/forms/email-settings" target="_blank" rel="noopener">Open a fresh copy in a new tab</a>.</li>
                <li>Compare the current settings in the new tab with your edits below. If the new tab already shows what you wanted, you do not need to save again.</li>
                <li>If you still want to make a change, enter only that change in the new tab and choose Save email settings there. Keep this tab open until the new tab confirms the save.</li>
            </ol>
        </section>
    <?php endif; ?>
    <form method="post" action="/services/<?= e((string)$service['id']) ?>/forms/email-settings" class="email-settings-form">
        <?= csrf_input() ?>
        <input type="hidden" name="revision" value="<?= e((string)$revision) ?>">
        <label for="alert-recipient"><strong>Where should email alerts go?</strong></label>
        <p id="recipient-help">Use an address you control and check regularly. We will not use your billing address unless you enter it here.</p>
        <input id="alert-recipient" name="recipient" type="email" maxlength="254" autocomplete="email"
               <?= $recipientInvalid ? 'aria-invalid="true"' : '' ?>
               aria-describedby="<?= $recipientInvalid ? 'recipient-error ' : '' ?>recipient-help forms-settings-status" value="<?= e($values['recipient']) ?>">
        <label class="email-checkbox" for="alert-enabled"><input id="alert-enabled" type="checkbox" aria-describedby="forms-settings-status" name="enabled" value="1" <?= $values['enabled'] ? 'checked' : '' ?>> Request email alerts for new messages</label>
        <p>Changing these settings stops alerts that have not started sending. An alert already being sent cannot be recalled. Saved contact messages are never removed.</p>
        <button type="submit"<?= $savePaused ? ' disabled' : '' ?>>Save email settings</button>
        <p id="forms-settings-status" role="status"><?= $unsaved ? 'Your changes are not confirmed saved. Keep this page open while you review them.' : 'Choose Save email settings to keep changes.' ?></p>
        <a class="site-link" href="/services/<?= e((string)$service['id']) ?>/forms">Back to messages</a>
    </form>
    <script src="/assets/forms-settings.js" defer></script>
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
</style>
