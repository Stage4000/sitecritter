<?php
// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'customer/email-alert-settings' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$authUser, $canEdit, $enabled, $message, $notice] = $scope('authUser', 'canEdit', 'enabled', 'message', 'notice');
    [$platform_enabled, $recipient, $recipientInvalid, $revision, $savePaused] = $scope('platform_enabled', 'recipient', 'recipientInvalid', 'revision', 'savePaused');
    [$settingsPath, $sourceMessagePath] = $scope('settingsPath', 'sourceMessagePath');
    [$service, $settingsSnapshot, $siteNavCurrentAttribute, $siteNavDescendant, $siteNavGroup] = $scope('service', 'settingsSnapshot', 'siteNavCurrentAttribute', 'siteNavDescendant', 'siteNavGroup');
    [$siteNavGroupKey, $siteNavGroupMarkup, $siteNavLabel, $siteNavOwnerModule, $siteNavPath] = $scope('siteNavGroupKey', 'siteNavGroupMarkup', 'siteNavLabel', 'siteNavOwnerModule', 'siteNavPath');
    [$siteNavRequiresBuilder, $siteNavSection, $siteNavigationBase, $siteNavigationCurrent, $siteNavigationGroupLinks] = $scope('siteNavRequiresBuilder', 'siteNavSection', 'siteNavigationBase', 'siteNavigationCurrent', 'siteNavigationGroupLinks');
    [$siteNavigationGroups, $siteNavigationItems, $siteNavigationLinks, $siteNavigationSection, $unsaved] = $scope('siteNavigationGroups', 'siteNavigationItems', 'siteNavigationLinks', 'siteNavigationSection', 'unsaved');
    [$values, $website, $workspaceArticleIndex, $workspaceBuilderEditor, $workspaceForumEditor] = $scope('values', 'website', 'workspaceArticleIndex', 'workspaceBuilderEditor', 'workspaceForumEditor');
    [$workspaceHasSiteRecord, $workspaceOfferIndex, $workspaceProductsIndex, $workspaceSection] = $scope('workspaceHasSiteRecord', 'workspaceOfferIndex', 'workspaceProductsIndex', 'workspaceSection');
}
?><?php
$savePaused = $savePaused ?? false;
$recipientInvalid = $recipientInvalid ?? false;
$settingsPath = $settingsPath ?? '/services/' . (int)$service['id'] . '/forms/email-settings';
$sourceMessagePath = $sourceMessagePath ?? null;
?>
<div class="site-workspace site-alert-settings" data-forms-settings data-unsaved="<?= $unsaved ? 'true' : 'false' ?>" data-save-paused="<?= $savePaused ? 'true' : 'false' ?>">
    <header class="site-module-header">
        <div>
            <p class="site-module-eyebrow"><?= e($website['name']) ?></p>
            <h1>Email alerts</h1>
            <p class="site-module-description">Choose whether new website messages also request an email alert. The messages always stay in your website inbox.</p>
        </div>
        <a class="btn btn-outline-secondary" href="<?= e($sourceMessagePath ?? '/services/' . (int)$service['id'] . '/forms') ?>"><?= $sourceMessagePath !== null ? 'Back to this message' : 'Back to messages' ?></a>
    </header>
    <?php require __DIR__ . '/partials/site-navigation.php'; ?>
    <section class="email-alert-summary" aria-label="Saved alert state">
        <div>
            <span class="email-alert-summary__label" data-confirmed-alert-heading><?= $savePaused ? 'Last confirmed in this tab' : 'Saved preference' ?></span>
            <strong data-confirmed-alert-preference><?= $enabled ? 'Email alerts requested' : 'Email alerts off' ?></strong>
            <span>Changes below take effect after you save.</span>
        </div>
        <div>
            <span class="email-alert-summary__label" data-confirmed-alert-recipient-heading><?= $savePaused ? 'Last confirmed recipient' : 'Saved recipient' ?></span>
            <strong data-confirmed-alert-recipient><?= e($recipient !== '' ? $recipient : 'No address saved') ?></strong>
            <span>Applies only when alerts are requested and sending is active.</span>
        </div>
    </section>
    <p class="settings-notice" data-sending-inactive<?= !empty($settingsSnapshot['sending_active']) ? ' hidden' : '' ?>>
        <strong><?= $platform_enabled ? 'Email alerts are paused for this website.' : 'Email sending is not active on this platform.' ?></strong>
        You can save your preferences now. Check Website messages for new inquiries while sending is paused.
    </p>
    <div class="settings-notice" data-settings-interruption role="alert"<?= $notice === '' || $recipientInvalid ? ' hidden' : '' ?>>
        <strong>Your edits are not confirmed saved.</strong>
        <p><?= $recipientInvalid ? '' : e($notice) ?></p>
    </div>
    <p data-settings-comparison<?= !$unsaved ? ' hidden' : '' ?>>Last loaded address: <strong><?= e($recipient !== '' ? $recipient : 'No address saved') ?></strong>. Email alerts are <?= $enabled ? 'requested' : 'off' ?> in the last loaded settings.</p>
    <section data-settings-recovery aria-labelledby="email-settings-recovery"<?= !$savePaused ? ' hidden' : '' ?>>
        <h2 id="email-settings-recovery">How to finish saving</h2>
        <ol>
            <li>Keep this tab open. <a class="site-link" href="<?= e($settingsPath) ?>" target="_blank" rel="noopener noreferrer">Open a fresh copy in a new tab</a>.</li>
            <li>Compare the current settings in the new tab with your edits below. If the new tab already shows what you wanted, you do not need to save again.</li>
            <li>If you still want to make a change, enter only that change in the new tab and choose Save email settings there. Keep this tab open until the new tab confirms the save.</li>
        </ol>
    </section>
    <div class="email-alert-layout">
    <form method="post" action="<?= e($settingsPath) ?>" class="email-settings-form" aria-labelledby="email-alert-form-heading">
        <div>
            <p class="site-module-eyebrow">Delivery preference</p>
            <h2 id="email-alert-form-heading">Set up email alerts</h2>
            <p class="email-alert-form-intro">Send new-message alerts to one address when sending is available.</p>
        </div>
        <?= csrf_input() ?>
        <input type="hidden" name="settings_identity" value="<?= e($settingsSnapshot['identity']) ?>">
        <input type="hidden" name="revision" value="<?= e((string)$revision) ?>">
        <label for="alert-recipient"><strong>Where should email alerts go?</strong></label>
        <p id="recipient-help">Use an address you control and check regularly. We will not use your billing address unless you enter it here.</p>
        <input id="alert-recipient" name="recipient" type="email" maxlength="254" autocomplete="email"
               <?= $recipientInvalid ? 'aria-invalid="true"' : '' ?>
               aria-describedby="<?= $recipientInvalid ? 'recipient-error ' : '' ?>recipient-help forms-settings-status" value="<?= e($values['recipient']) ?>">
        <label class="email-checkbox" for="alert-enabled"><input id="alert-enabled" type="checkbox" aria-describedby="forms-settings-status" name="enabled" value="1" <?= $values['enabled'] ? 'checked' : '' ?>> <span>Request email alerts for new messages</span></label>
        <p>Changing these settings stops alerts that have not started sending. An alert already being sent cannot be recalled. Saved contact messages are never removed.</p>
        <button type="submit"<?= $savePaused ? ' disabled' : '' ?>>Save email settings</button>
        <div class="settings-notice email-address-feedback" data-settings-feedback role="alert"<?= $recipientInvalid ? ' tabindex="-1" autofocus' : ' hidden' ?>>
            <p id="recipient-error"><?= $recipientInvalid ? e($notice) : '' ?></p>
            <a href="#alert-recipient" data-recipient-link>Edit address</a>
        </div>
        <button type="button" class="email-settings-discard" data-discard-alert-edits hidden>Discard unsaved edits</button>
        <p id="forms-settings-status" role="status" aria-live="polite"><?= $recipientInvalid ? 'Check the email address before saving.' : ($unsaved ? 'Your changes are not confirmed saved. Keep this page open while you review them.' : 'Choose Save email settings to keep changes.') ?></p>
    </form>
    <aside class="email-alert-help" aria-label="About email alerts">
        <details class="email-alert-preview">
            <summary>Preview a sample email alert</summary>
            <p id="email-alert-preview-note">This is a sample, not a test email. Opening it does not send mail or save settings.</p>
            <p>Real alerts include the visitor’s message and any contact details they provided. Choose a mailbox you control and only share alerts with people who should see them.</p>
            <div class="email-alert-preview-message" role="group" aria-label="Sample email message" aria-describedby="email-alert-preview-note">
                <p><strong>Subject:</strong> <?= e(\App\Services\FormsAlertMessage::SUBJECT) ?></p>
                <pre><?= e(\App\Services\FormsAlertMessage::sampleBody()) ?></pre>
            </div>
        </details>
        <section aria-labelledby="email-alert-check-heading">
            <h2 id="email-alert-check-heading">How to check an alert</h2>
            <p>Open a message to see its email status. “Accepted by the mail system” does not guarantee it reached the inbox. If the outcome is unknown, check the receiving inbox before considering another email.</p>
        </section>
    </aside>
    </div>
    <script type="application/json" data-settings-snapshot><?= json_encode($settingsSnapshot, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR) ?></script>
    <script src="/assets/email-alert-save.js?v=8" defer></script>
    <script src="/assets/forms-settings.js?v=inline-1" defer></script>
</div>
<style>
.site-alert-settings { overflow-wrap:anywhere; }
.site-alert-settings [hidden] { display:none !important; }
.site-alert-settings .site-module-header { margin-block-end:1rem; }
.site-alert-settings .site-module-header .btn { align-self:flex-start; min-height:44px; }
.site-alert-settings .email-alert-summary { display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); max-width:65rem; gap:.75rem; margin-block:1rem 1.25rem; }
.site-alert-settings .email-alert-summary > div { display:grid; align-content:start; gap:.25rem; min-width:0; padding:1rem 1.2rem; border:1px solid var(--dash-edge); border-radius:.8rem; background:var(--dash-surface); }
.site-alert-settings .email-alert-summary > div:first-child { border-inline-start:4px solid var(--dash-action); }
.site-alert-settings .email-alert-summary__label { color:var(--dash-muted); font-size:.78rem; font-weight:700; letter-spacing:.07em; text-transform:uppercase; }
.site-alert-settings .email-alert-summary strong { color:var(--dash-ink); font-size:1.08rem; line-height:1.35; }
.site-alert-settings .email-alert-summary > div > span:last-child { color:var(--dash-muted); font-size:.9rem; }
.site-alert-settings .settings-notice { margin:1rem 0; padding:1rem 1.15rem; border:1px solid var(--dash-edge); border-inline-start:4px solid var(--dash-action); border-radius:.75rem; background:var(--dash-next); color:var(--dash-ink); }
.site-alert-settings .settings-notice p:last-child { margin-block-end:0; }
.site-alert-settings .settings-notice a { color:inherit; }
.site-alert-settings [data-settings-comparison] { padding:.8rem 1rem; border:1px solid var(--dash-edge); border-radius:.65rem; background:var(--dash-surface); }
.site-alert-settings [data-settings-recovery] { max-width:65rem; padding:1rem 1.25rem; border:1px solid var(--dash-edge); border-radius:.75rem; background:var(--dash-surface); }
.site-alert-settings [data-settings-recovery] h2 { font-size:1.15rem; }
.site-alert-settings .email-alert-layout { display:flex; flex-wrap:wrap; align-items:start; gap:1rem; }
.site-alert-settings .email-settings-form,
.site-alert-settings .email-alert-help { min-width:0; padding:clamp(1.1rem,2.5vw,1.75rem); border:1px solid var(--dash-edge); border-radius:.9rem; background:var(--dash-surface); }
.site-alert-settings .email-settings-form { flex:2 1 24rem; display:grid; grid-template-columns:minmax(0,1fr); gap:1rem; }
.site-alert-settings .email-settings-form h2 { margin:.1rem 0 .45rem; font-size:clamp(1.3rem,2vw,1.65rem); }
.site-alert-settings .email-alert-form-intro { margin:0; color:var(--dash-muted); }
.site-alert-settings .email-settings-form label:not(.email-checkbox) { font-weight:650; }
.site-alert-settings .email-settings-form #recipient-help { margin:-.6rem 0 0; color:var(--dash-muted); font-size:.9rem; }
.site-alert-settings .email-settings-form input[type=email] { box-sizing:border-box; width:100%; min-width:0; min-height:48px; padding:.65rem .8rem; border:1px solid var(--dash-muted); border-radius:.55rem; background:var(--dash-surface); color:var(--dash-ink); font:inherit; }
.site-alert-settings .email-settings-form input[aria-invalid=true] { border:2px solid var(--dash-danger); }
.site-alert-settings .email-checkbox { display:flex; flex-wrap:wrap; align-items:center; gap:.35rem .75rem; min-height:48px; padding:.7rem .8rem; border:1px solid var(--dash-edge); border-radius:.65rem; cursor:pointer; }
.site-alert-settings .email-checkbox span { flex:1 1 9em; min-width:0; }
.site-alert-settings .email-checkbox input { width:24px; height:24px; flex-shrink:0; accent-color:var(--dash-action); }
.site-alert-settings .email-settings-form button { scroll-margin-block:.35rem; justify-self:start; min-height: 48px; padding:.6rem 1rem; border:2px solid var(--dash-action); border-radius:.55rem; background:var(--dash-action); color:var(--dash-on-action); font:inherit; font-weight:650; cursor:pointer; }
.site-alert-settings .email-settings-form button:is(:disabled,[aria-disabled=true]) { opacity:.65; cursor:default; }
.site-alert-settings .email-settings-form .email-settings-discard { border-color:var(--dash-muted); background:var(--dash-surface); color:var(--dash-ink); }
.site-alert-settings .email-address-feedback { margin:0; padding:.65rem .9rem; border-inline-start-color:var(--dash-danger); line-height:1.4; scroll-margin-block:.35rem; }
.site-alert-settings .email-address-feedback p { margin:0 0 .25rem; }
.site-alert-settings .email-address-feedback a { display:inline-flex; min-height:44px; align-items:center; font-weight:650; }
.site-alert-settings .email-address-feedback:focus { outline:3px solid var(--dash-action); outline-offset:3px; }
.site-alert-settings #alert-recipient { scroll-margin-block:6rem; }
.site-alert-settings #forms-settings-status { margin:0; padding:.65rem .8rem; border-radius:.55rem; background:var(--dash-next); color:var(--dash-ink); }
.site-alert-settings .email-alert-help { flex:1 1 18rem; display:grid; gap:1.25rem; }
.site-alert-settings .email-alert-help h2 { font-size:1.12rem; }
.site-alert-settings .email-alert-help p:last-child { margin-block-end:0; }
.site-alert-settings .email-alert-preview { min-width:0; }
.site-alert-settings .email-alert-preview summary { min-height:44px; padding:.6rem 0; color:var(--dash-action); font-weight:650; cursor:pointer; }
.site-alert-settings .email-alert-preview-message { min-width:0; padding:.85rem; border:1px solid var(--dash-edge); border-radius:.5rem; }
.site-alert-settings .email-alert-preview-message pre { margin:0; font:inherit; white-space:pre-wrap; overflow-wrap:anywhere; }
.site-alert-settings :is(a,button,input,summary):focus-visible { outline:3px solid var(--dash-action); outline-offset:4px; }
@media (max-width:38rem) {
    .site-alert-settings .email-alert-summary { grid-template-columns:minmax(0,1fr); }
    .site-alert-settings :is(.email-settings-form, .settings-notice, .email-alert-summary > div, .email-alert-help, [data-settings-recovery]) { padding-inline:min(1rem,4vw); }
    .site-alert-settings .email-settings-form :is(button, .email-checkbox, .email-address-feedback) { padding-inline:min(.8rem,3vw); }
    .site-alert-settings .email-settings-form button { width:100%; line-height:1.35; }
    .site-alert-settings .email-address-feedback { font-size:.9375rem; }
}
@media (forced-colors:active) { .site-alert-settings :is(a,button,input,summary):focus-visible { outline-color:Highlight; } }
</style>
