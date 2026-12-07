<?php
$connection = $service['mail_settings'];
$setupMailbox = $mailSetupMailbox ?? null;
$setupMailboxId = $setupMailbox === null ? '' : '-' . (int) $setupMailbox['id'];
$hostname = (string) $connection['hostname'];
$copySettings = implode("\n", [
    'Incoming (IMAP): ' . $hostname . ':' . (string) $connection['imap_port'],
    'Incoming (POP): ' . $hostname . ':' . (string) $connection['pop_port'],
    'Outgoing (SMTP): ' . $hostname . ':' . (string) $connection['smtp_port'],
    'Security: ' . (string) $connection['security'],
    'Username: ' . ($setupMailbox['email_address'] ?? 'your full mailbox address'),
    'Password is not included. Use your mailbox password.',
    'These are saved settings, not a sign-in or delivery check.',
]);
if (array_key_exists('imap_security', $connection) || array_key_exists('smtp_security', $connection)
    || array_key_exists('pop_enabled', $connection)) {
    $copySettings = ($mailSetupMailbox['email_address'] ?? null) === null && isset($connection['setup_note'])
        ? $connection['setup_note']
        : \App\Services\MailAppSetupNote::text($connection, $mailSetupMailbox['email_address'] ?? null);
}
?>
<details class="mt-3" data-mail-settings-copy>
    <summary class="fw-semibold py-2" style="min-height:44px;cursor:pointer"><?= $setupMailbox === null ? 'Copy mail app settings' : 'Set up this mailbox in a mail app' ?></summary>
    <p class="small mb-2" id="mail-settings-copy-help<?= e($setupMailboxId) ?>"><?= $setupMailbox === null
        ? 'Copy this setup note when configuring your email app. It doesn’t include passwords or mailbox addresses.'
        : 'This note includes the username for this mailbox only, never its password. Copy it only to your own device.' ?></p>
    <label for="mail-settings-copy-text<?= e($setupMailboxId) ?>" class="form-label small">Mail app setup note</label>
    <textarea class="form-control font-monospace small" id="mail-settings-copy-text<?= e($setupMailboxId) ?>" rows="7" readonly aria-describedby="mail-settings-copy-help<?= e($setupMailboxId) ?>" spellcheck="false"><?= e($copySettings) ?></textarea>
    <div class="d-flex flex-wrap align-items-center gap-2 mt-2">
        <button class="btn btn-outline-primary" type="button" hidden data-mail-copy-button style="min-height:44px">Copy settings</button>
        <span class="small" role="status" data-mail-copy-status></span>
    </div>
</details>
