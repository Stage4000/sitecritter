<?php
// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'admin/support-inbox' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$preferencesEnd, $preferencesStart, $staffInboxGuidance, $staffInboxMarkup, $supportInboxMarkup] = $scope('preferencesEnd', 'preferencesStart', 'staffInboxGuidance', 'staffInboxMarkup', 'supportInboxMarkup');
}
?><?php
// Only the shipped local shell is adapted here. Visitor and standalone markup stay separate.
$staffInboxMarkup = $supportInboxMarkup;
$preferencesStart = '<div class="support-preferences" role="group" aria-label="Inbox preferences">';
$preferencesEnd = "            </div>\n        </div>\n        <div class=\"support-grid\">";
if (substr_count($staffInboxMarkup, $preferencesStart) === 1 && substr_count($staffInboxMarkup, $preferencesEnd) === 1) {
    $staffInboxMarkup = str_replace($preferencesStart,
        '<details class="staff-inbox-preferences"><summary>Device and notification preferences</summary>' . $preferencesStart,
        $staffInboxMarkup);
    $staffInboxMarkup = str_replace($preferencesEnd,
        "            </div>\n            </details>\n        </div>\n        <div class=\"support-grid\">", $staffInboxMarkup);
}
$staffInboxMarkup = str_replace('Your SiteCritter workspace', 'Staff workspace', $staffInboxMarkup);
$staffInboxMarkup = str_replace('Review incoming tickets, reply to customers, and track who is handling each conversation.',
    'Review the queue, open a conversation, then reply or update its assignment and status.', $staffInboxMarkup);
$staffInboxMarkup = str_replace('<nav class="support-panel support-tickets" aria-label="Support tickets">',
    '<nav class="support-panel support-tickets" id="staff-support-queue" tabindex="-1" aria-label="Support tickets">', $staffInboxMarkup);
$staffInboxMarkup = str_replace('<h2 id="subject">', '<h2 id="subject" tabindex="-1">', $staffInboxMarkup);
$staffInboxMarkup = str_replace('<button id="clear-search" type="button" disabled>Clear search</button>',
    '<button id="clear-search" type="button" disabled>Clear search</button>'
    . '<button id="reset-staff-queue" type="button" hidden>Reset queue filters</button>', $staffInboxMarkup);
ob_start();
?>
    <nav class="staff-inbox-shortcuts" aria-label="Staff inbox shortcuts">
        <a class="support-button support-app-link" href="/support/">Open standalone support app</a>
        <a class="support-button" href="#staff-support-queue">Tickets</a>
        <a class="support-button" href="#subject">Conversation</a>
    </nav>
    <p class="staff-inbox-scope">This staff inbox handles SiteCritter requests. Visitors to customer websites go to that website’s own support inbox.</p>
    <details class="staff-inbox-guidance">
        <summary>How to work through the queue</summary>
        <ol>
            <li>Filter or search the staff queue. Which tickets you see depends on your staff access.</li>
            <li>Select a ticket to read its saved conversation. Use Conversation above to reach the reply on a small screen.</li>
            <li>Send saves a reply visible to that conversation’s requester. Select Internal note for an agent-only note.</li>
            <li>Choose an agent or status, then use Update ticket to save. Choosing yourself does not save the assignment.</li>
        </ol>
        <p>Keep an unconfirmed reply open and follow its recovery message. Opening this guidance does not send a reply or update a ticket.</p>
    </details>
    <noscript><p class="staff-inbox-no-script" role="status">JavaScript is needed to load tickets, send replies and update the queue. This page has not changed any ticket.</p></noscript>
<?php
$staffInboxGuidance = (string) ob_get_clean();
$staffInboxMarkup = str_replace('<div class="support-toolbar support-panel">', $staffInboxGuidance . '<div class="support-toolbar support-panel">', $staffInboxMarkup);
?>
<link rel="stylesheet" href="/assets/staff-support-inbox.css?v=assignment-activity-2">
<link rel="stylesheet" href="/support/batch-triage.css?v=1">
<div class="container support-inbox support-inbox-panel staff-support-workspace" data-support-surface="admin-panel">
    <a id="support-signin" class="support-button support-primary" href="/login?support_return=admin" hidden>Sign in to SiteCritter</a>
    <?= $staffInboxMarkup /* Fixed local markup; all existing controls and client bindings are retained. */ ?>
</div>
<script type="module" src="/support/inbox.js?panel=1&v=assignment-activity-1"></script>
