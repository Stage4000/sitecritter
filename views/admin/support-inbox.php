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
            <li>Select a ticket to read its saved conversation. Back to tickets returns to that ticket in the queue or to the search field if it left this page.</li>
            <li>Use Find messages to look through loaded replies and internal notes. Load more messages to include more of a long conversation.</li>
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
<link rel="stylesheet" href="/assets/staff-support-inbox.css?v=conversation-1">
<link rel="stylesheet" href="/support/batch-triage.css?v=1">
<div class="container support-inbox support-inbox-panel staff-support-workspace" data-support-surface="admin-panel">
    <a id="support-signin" class="support-button support-primary" href="/login?support_return=admin" hidden>Sign in to SiteCritter</a>
    <?= $staffInboxMarkup /* Fixed local markup; all existing controls and client bindings are retained. */ ?>
    <div id="staff-thread-tools" hidden>
        <button type="button" id="staff-thread-back"><span aria-hidden="true">←</span> Back to tickets</button>
        <div class="staff-thread-bar">
            <button type="button" id="staff-thread-toggle" aria-expanded="false" aria-controls="staff-thread-finder">
                <svg aria-hidden="true" width="18" height="18" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round">
                    <circle cx="8" cy="8" r="5.5"/><path d="m12 12 5 5"/>
                </svg>
                <span>Find messages</span>
            </button>
            <span id="staff-thread-count"></span>
            <button type="button" id="staff-thread-latest" aria-label="Latest message" aria-controls="messages">
                Latest
                <svg aria-hidden="true" width="18" height="18" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M10 3v10m-5-5 5 5 5-5M4 17h12"/>
                </svg>
            </button>
        </div>
        <div id="staff-thread-finder" role="search" aria-label="Find in this conversation" hidden>
            <div class="staff-thread-fields">
                <div class="support-field">
                    <label for="staff-thread-text">Message text</label>
                    <input type="search" id="staff-thread-text" maxlength="160" autocomplete="off" spellcheck="false"
                           autocapitalize="none" autocorrect="off" aria-describedby="staff-thread-help" aria-controls="messages">
                </div>
                <div class="support-field">
                    <label for="staff-thread-type">Message type</label>
                    <select id="staff-thread-type" autocomplete="off" aria-controls="messages">
                        <option value="">All messages</option>
                        <option value="visitor">Requester</option>
                        <option value="agent">Staff replies</option>
                        <option value="note">Internal notes</option>
                    </select>
                </div>
                <button type="button" id="staff-thread-reset">Reset</button>
            </div>
            <p id="staff-thread-help">Enter moves to the next match. Shift + Enter moves back.</p>
            <div class="staff-thread-results">
                <p id="staff-thread-status" role="status" aria-atomic="true"></p>
                <div class="staff-thread-navigation">
                    <button type="button" id="staff-thread-previous" aria-label="Previous match" aria-controls="messages">Previous</button>
                    <button type="button" id="staff-thread-next" aria-label="Next match" aria-controls="messages">Next</button>
                    <button type="button" id="staff-thread-read" aria-label="Read match" aria-controls="messages">Read<span>match</span></button>
                </div>
            </div>
        </div>
        <p id="staff-thread-partial" hidden>More history may be available. Choose Load more messages below to include it.</p>
    </div>
</div>
<script type="module" src="/assets/staff-conversation.js?v=1"></script>
<script type="module" src="/support/inbox.js?panel=1&v=conversation-1"></script>
