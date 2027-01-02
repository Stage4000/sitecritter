<?php
[$address, $service, $mailbox, $actionContext, $canSaveDraft, $canDownload] =
    $scope('address', 'service', 'mailbox', 'actionContext', 'canSaveDraft', 'canDownload');
$canOrganize = is_string($actionContext) && $actionContext !== '';
if (!is_string($address) || !is_int($service) || !is_int($mailbox)) throw new LogicException('Mailbox identity required.');
$back = '/services/' . $service . '?mailbox_reference=' . $mailbox . '#mailbox-address-' . $mailbox;
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light dark">
    <meta name="robots" content="noindex,nofollow">
    <title>Mail · SiteCritter</title>
    <link rel="stylesheet" href="/assets/webmail.css?v=review-folders-return-1">
    <script type="module" src="/assets/webmail.js?v=review-draft-receipt-2"></script>
</head>
<body>
<svg xmlns="http://www.w3.org/2000/svg" class="symbols" aria-hidden="true">
    <symbol id="folder-icon" viewBox="0 0 24 24"><path d="M2 7a2 2 0 0 1 2-2h5l2 3h9a2 2 0 0 1 2 2v8a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2z"/><path d="M2 11h20"/></symbol>
    <symbol id="letter" viewBox="0 0 24 24"><rect x="2.5" y="4.5" width="19" height="15" rx="3"/><path d="m3 6 9 7 9-7"/></symbol>
    <symbol id="box" viewBox="0 0 24 24"><path d="M3 14 6 4h12l3 10v6H3zm0 0h5l1.5 2h5l1.5-2h5"/></symbol>
    <symbol id="star" viewBox="0 0 24 24"><path d="m12 2 3 6 7 1-5 5 1 7-6-3-6 3 1-7-5-5 7-1z"/></symbol>
    <symbol id="search" viewBox="0 0 24 24"><circle cx="10" cy="10" r="7"/><path d="m15 15 6 6"/></symbol>
    <symbol id="refresh" viewBox="0 0 24 24"><path d="M20 11a8 8 0 1 0-1 5m1-12v7h-7"/></symbol>
    <symbol id="lock" viewBox="0 0 24 24"><rect x="4.5" y="10" width="15" height="11" rx="2"/><path d="M7 10V7a5 5 0 0 1 10 0v3m-5 5v2"/></symbol>
    <symbol id="back" viewBox="0 0 24 24"><path d="M21 12H3m7-7-7 7 7 7"/></symbol>
    <symbol id="pen" viewBox="0 0 24 24"><path d="m15 5 4 4M4 16 17 3a2 2 0 0 1 3 0l1 1a2 2 0 0 1 0 3L8 20l-5 1z"/></symbol>
</svg>
<header class="bar">
    <div class="brand"><i><svg aria-hidden="true"><use href="#letter"/></svg></i><strong>SiteCritter</strong> <span>Mail</span></div>
    <a id="mail-settings" href="<?= e($back) ?>" title="Mailbox settings" aria-label="Mailbox settings">
        <svg aria-hidden="true"><use href="#back"/></svg><span>Mailbox settings</span>
    </a>
    <button id="lock-mail" hidden aria-label="Lock mailbox" title="Lock mailbox"><svg aria-hidden="true"><use href="#lock"/></svg><span>Lock</span></button>
</header>
<main id="mail" data-address="<?= e($address) ?>" data-token="<?= e(csrf_token()) ?>">
    <section id="unlock" aria-labelledby="unlock-heading">
        <div class="stamp"><svg aria-hidden="true"><use href="#letter"/></svg></div>
        <h1 id="unlock-heading">Open your inbox</h1>
        <p><bdi><?= e($address) ?></bdi></p>
        <p id="mail-fallback">JavaScript is required to read mail here. Use your email app or return to mailbox settings.</p>
        <div id="sign-in" hidden>
            <label for="mail-password">Mailbox password</label>
            <input type="password" id="mail-password" maxlength="1024" autocomplete="off" aria-describedby="mail-help">
            <p id="mail-help">Use the password for this address. Your SiteCritter account has a separate sign-in.</p>
            <button class="primary" id="open-mail">Open inbox</button>
            <p class="notice" role="status"></p>
        </div>
        <small>Reading a message won’t mark it as read. This tab locks after 10 minutes of inactivity.</small>
    </section>
    <div id="workspace" hidden>
        <nav aria-label="Mailbox">
            <p class="account"><bdi><?= e(strstr($address, '@', true) ?: '') ?><wbr><?= e(strstr($address, '@') ?: '') ?></bdi></p>
            <button class="primary" id="compose" title="Write draft"><svg aria-hidden="true"><use href="#pen"/></svg><span>Write draft</span></button>
            <button id="drafts" type="button" aria-haspopup="dialog" hidden></button>
            <div class="filters">
                <button data-view="inbox" aria-pressed="true"><svg aria-hidden="true"><use href="#box"/></svg><span id="all-mail">Inbox</span></button>
                <button data-view="unread" aria-pressed="false"><svg aria-hidden="true"><use href="#letter"/></svg>Unread</button>
                <button data-view="starred" aria-pressed="false"><svg aria-hidden="true"><use href="#star"/></svg>Starred</button>
            </div>
            <small><?= $canOrganize ? 'Changes sync across devices.' : 'Read-only mailbox' ?><br>Sending stays in your email app.</small>
        </nav>
        <section id="messages" aria-labelledby="view-label">
            <div class="tools">
                <h1 id="view-label" dir="auto" tabindex="-1">Inbox</h1>
                <button id="folders" type="button" aria-haspopup="dialog" aria-label="Browse folders" title="Browse folders">
                    <svg aria-hidden="true"><use href="#folder-icon"/></svg>
                </button>
                <button id="reload" aria-label="Refresh messages" title="Refresh"><svg aria-hidden="true"><use href="#refresh"/></svg></button>
            </div>
            <div class="search">
                <svg aria-hidden="true"><use href="#search"/></svg>
                <input id="query" type="search" aria-label="Search this page by sender or subject" aria-describedby="search-help"
                    placeholder="Sender or subject" maxlength="100" enterkeyhint="search" autocomplete="off" spellcheck="false">
                <button type="button" id="clear" aria-label="Clear page filter" title="Clear page filter" hidden>
                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="m6 6 12 12m0-12L6 18"/></svg>
                </button>
            </div>
            <p id="search-help" class="mail-hint">Typing filters this page. Choose sender, subject or both. Press Enter to search every page in this view, or Down Arrow for results.</p>
            <fieldset id="search-fields" hidden>
                <legend class="mail-hint">Search in</legend>
                <label><input type="radio" name="field" value="both" checked autocomplete="off"><span>Both</span></label>
                <label><input type="radio" name="field" value="sender" autocomplete="off"><span>Sender</span></label>
                <label><input type="radio" name="field" value="subject" autocomplete="off"><span>Subject</span></label>
            </fieldset>
            <button id="search-all" type="button" aria-keyshortcuts="Enter" hidden>
                <svg aria-hidden="true"><use href="#search"/></svg>
                <span>Search all pages</span>
                <kbd aria-hidden="true">↵</kbd>
            </button>
            <div id="active-search" hidden>
                <span><span id="match-field">Matching</span> <bdi></bdi></span>
                <button type="button" id="end-search" aria-label="Clear mailbox search" title="Clear mailbox search">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="m6 6 12 12m0-12L6 18"/></svg>
                </button>
            </div>
            <button id="return-message" type="button" hidden>
                <svg aria-hidden="true"><use href="#back"/></svg>
                <span>Return to message</span>
                <small></small>
            </button>
            <p class="notice" role="status"></p>
            <div class="rows">
                <ul id="letters" aria-label="Messages"></ul>
                <div id="empty" hidden>
                    <svg aria-hidden="true"><use href="#box"/></svg>
                    <h2></h2>
                    <p></p>
                </div>
            </div>
            <div class="pager">
                <button id="newer">Newer</button>
                <span></span>
                <button id="older">Older</button>
            </div>
        </section>
        <section id="reading" aria-label="Reading pane">
            <div id="welcome">
                <div class="stamp"><svg aria-hidden="true"><use href="#letter"/></svg></div>
                <h2>Select a message</h2>
                <p>Read without loading remote images or tracking pixels. Opening mail keeps its read status.</p>
            </div>
            <article hidden>
                <div class="letter-nav">
                    <button id="close-letter" aria-label="Back to messages"><svg aria-hidden="true"><use href="#back"/></svg><span>Back<span> to messages</span></span></button>
                    <div role="group" aria-label="Read messages" aria-describedby="message-position">
                        <button id="prev-letter" aria-label="Previous message" title="Previous message"><svg aria-hidden="true"><use href="#back"/></svg></button>
                        <span id="message-position"><span id="reader-page"></span><span id="sequence"></span></span>
                        <button id="next-letter" aria-label="Next message" title="Next message"><svg aria-hidden="true"><use href="#back"/></svg></button>
                    </div>
                </div>
                <p class="notice" role="status"></p>
                <button type="button" id="try-message" hidden>Try again</button>
                <div id="message" hidden>
                    <h2 tabindex="-1" dir="auto"></h2>
                    <div class="author">
                        <div class="initial" aria-hidden="true"></div>
                        <div><strong dir="auto"></strong><bdi></bdi><time></time></div>
                    </div>
                    <?php if ($canOrganize): ?>
                    <div id="organize" data-context="<?= e($actionContext) ?>">
                        <div role="group" aria-label="Organize message">
                            <button type="button" id="mark-message">
                                <svg aria-hidden="true"><use href="#letter"/></svg><span></span>
                            </button>
                            <button type="button" id="star-message">
                                <svg aria-hidden="true"><use href="#star"/></svg><span></span>
                            </button>
                            <button type="button" id="move-message" data-action="move" aria-haspopup="dialog">
                                <svg aria-hidden="true"><use href="#folder-icon"/></svg><span>Move</span>
                            </button>
                        </div>
                        <div class="notice" role="status"></div>
                        <button id="check-messages" type="button" hidden>Refresh messages</button>
                    </div>
                    <?php endif; ?>
                    <?php if ($canSaveDraft): ?>
                    <section id="saved-copy" hidden>
                        <div>
                            <h3><bdi></bdi></h3>
                            <p>Check the recipients. The saved version stays in this folder.</p>
                        </div>
                        <button type="button" class="primary" id="edit-draft">Edit a copy</button>
                    </section>
                    <?php endif; ?>
                    <details id="message-info">
                        <summary>Message details</summary>
                        <dl></dl>
                        <p>Addresses come from the message. They don’t verify identity or show how it was delivered.</p>
                    </details>
                    <div class="message-actions">
                        <button id="search-sender" type="button" hidden>
                            <svg aria-hidden="true" viewBox="0 0 24 24"><circle cx="9" cy="7" r="4"/><path d="M2 20v-2a5 5 0 0 1 5-5h4m8 5 3 3"/><circle cx="16.5" cy="15.5" r="3.5"/></svg>Search sender
                        </button>
                        <button id="find-message" type="button" aria-expanded="false" aria-controls="message-find" hidden>
                            <svg aria-hidden="true"><use href="#search"/></svg>Find in message
                        </button>
                    </div>
                    <div id="message-find" role="search" aria-label="Find in this message" hidden>
                        <input id="find-words" type="search" maxlength="160" dir="auto" autocomplete="off" spellcheck="false"
                               aria-label="Find in message" aria-describedby="find-help" placeholder="Find in message">
                        <small class="mail-hint" id="find-help">Search the displayed message only. Enter moves forward, Shift and Enter move back. Escape closes search.</small>
                        <span id="find-count" role="status" aria-atomic="true"></span>
                        <div>
                            <button type="button" id="prev-match" aria-label="Previous match" title="Previous match" disabled>
                                <svg aria-hidden="true"><use href="#back"/></svg>
                            </button>
                            <button type="button" id="next-match" aria-label="Next match" title="Next match" disabled>
                                <svg aria-hidden="true"><use href="#back"/></svg>
                            </button>
                            <button type="button" id="close-find" aria-label="Close message search" title="Close message search">
                                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="m6 6 12 12m0-12L6 18"/></svg>
                            </button>
                        </div>
                    </div>
                    <div id="copy" dir="auto"></div>
                    <p id="shortened" hidden>Only the first 64,000 characters are shown. Open the original in your email app for the full message.</p>
                    <details id="attachments" hidden>
                        <summary></summary><ul></ul>
                        <?php if ($canDownload): ?>
                        <p id="file-help">Only save files you trust. JPG, PNG or text up to 256 KiB.</p>
                        <p id="file-status" class="notice" role="status"></p>
                        <?php else: ?>
                        <p>Open the original in your email app to download attachments.</p>
                        <?php endif; ?>
                    </details>
                    <p id="reply-note" hidden></p>
                    <div class="letter-drafts" role="group" aria-label="Write from this message">
                        <button id="reply" aria-describedby="reply-note">Draft reply</button>
                        <button id="group-reply" aria-haspopup="dialog" hidden>Reply all</button>
                        <button id="forward-text" aria-haspopup="dialog" hidden>Forward text</button>
                    </div>
                </div>
            </article>
        </section>
    </div>
</main>
<?php if ($canOrganize): ?>
<div id="mail-progress" role="status"></div>
<dialog id="choose-destination" aria-labelledby="move-heading" aria-describedby="move-help">
    <h2 id="move-heading" tabindex="-1" autofocus>Move message</h2>
    <p class="move-subject"><bdi></bdi></p>
    <label for="move-destination">Move to</label>
    <select id="move-destination" disabled></select>
    <p id="move-help">Moves across devices. Folder retention rules apply.</p>
    <p class="notice" role="status"></p>
    <div class="actions">
        <button type="button" data-cancel>Cancel</button>
        <button type="button" class="primary" disabled>Move<span hidden></span></button>
    </div>
</dialog>
<?php endif; ?>
<dialog id="composer" aria-labelledby="writing" aria-describedby="writing-help">
    <div class="tools">
        <div class="composer-title">
            <svg aria-hidden="true"><use href="#pen"/></svg>
            <h2 id="writing">New draft</h2>
        </div>
        <button id="minimize">Minimize</button>
    </div>
    <p id="writing-help"><?php if ($canSaveDraft): ?>Minimize to keep writing in this tab. Save a copy to keep it in your mailbox after locking.<?php else: ?>Drafts stay in this tab until you lock it or leave. Download to finish in an email app.<?php endif; ?></p>
    <p id="reply-source" hidden></p>
    <div id="recipients">
        <div class="address-row">
            <label for="to">To</label>
            <input type="email" id="to" required maxlength="255" autocomplete="off" autocapitalize="off" spellcheck="false">
        </div>
        <div id="copies" hidden>
            <p id="cc-help">Everyone in To and Cc can see these addresses. Add up to five people to Cc.</p>
            <div id="cc-rows"></div>
        </div>
        <button type="button" id="add-cc" aria-controls="cc-rows">
            <svg aria-hidden="true" viewBox="0 0 24 24"><path d="M5 12h14M12 5v14"/></svg>
            <span>Add Cc</span>
        </button>
        <p id="address-error" role="alert" hidden></p>
    </div>
    <template id="cc-template">
        <div class="address-row">
            <label></label>
            <input type="email" required maxlength="255" autocomplete="off" autocapitalize="off" spellcheck="false"
                   aria-describedby="cc-help">
            <button type="button">
                <svg aria-hidden="true" viewBox="0 0 24 24"><path d="m6 6 12 12M18 6 6 18"/></svg>
            </button>
        </div>
    </template>
    <div class="subject-line">
        <label for="subject">Subject</label>
        <input type="text" id="subject" maxlength="320" spellcheck="false" autocomplete="off">
    </div>
    <button type="button" id="read-original" aria-expanded="false" aria-controls="original" hidden>
        <svg aria-hidden="true" viewBox="0 0 24 24"><path d="m5 9 7 7 7-7"/></svg>
        Review original
    </button>
    <div id="reply-work">
        <section id="original" hidden aria-labelledby="original-heading">
            <h3 id="original-heading">Original message</h3>
            <div id="original-text" tabindex="0" dir="auto" role="region" aria-labelledby="original-heading"></div>
            <p><span id="original-limit" hidden>Only the first 64,000 characters are shown. </span>For reference only. Your download leaves this text out.</p>
        </section>
        <div>
            <label for="body">Message</label><textarea id="body" rows="8" maxlength="60000" spellcheck="false" required autocomplete="off"></textarea>
        </div>
    </div>
    <section id="address-review" aria-labelledby="review-heading" hidden>
        <div class="tools">
            <h3 id="review-heading">Check recipients</h3>
            <button type="button" id="edit-addresses">Edit recipients</button>
        </div>
        <dl></dl>
    </section>
    <?php if ($canSaveDraft): ?>
    <section id="mailbox-copy" aria-labelledby="copy-title">
        <h3 id="copy-title">Mailbox draft</h3>
        <p id="copy-help">Each copy saves only your addresses and text. Nothing is sent.</p>
        <button type="button" aria-describedby="copy-help copy-status" id="store-copy">Save a copy</button>
        <p role="status" id="copy-status"></p>
        <button type="button" id="check-copy" aria-haspopup="dialog" hidden>Minimize and browse folders</button>
    </section>
    <?php endif; ?>
    <p role="status" class="notice"></p>
    <div class="actions">
        <button id="save-message" class="primary">
            <svg aria-hidden="true" viewBox="0 0 24 24"><path d="M12 3v12m-5-5 5 5 5-5M4 16v4h16v-4"/></svg>
            Download draft
        </button>
        <button id="discard">Discard</button>
    </div>
</dialog>
<dialog id="draft-review" aria-labelledby="draft-review-title" aria-describedby="draft-review-help">
    <div class="tools">
        <h2 id="draft-review-title" tabindex="-1" autofocus></h2>
        <button type="button" id="close-draft-review">Cancel</button>
    </div>
    <p id="draft-review-help"></p>
    <dl id="draft-audience"></dl>
    <p id="draft-review-note"></p>
    <button type="button" id="create-reviewed-draft" class="primary"></button>
</dialog>
<dialog id="draft-picker" aria-labelledby="draft-heading" aria-describedby="draft-help">
    <div class="tools">
        <h2 id="draft-heading">Drafts</h2>
        <button id="close-drafts" type="button">Close</button>
    </div>
    <p id="draft-help"><?php if ($canSaveDraft): ?>Leaving or locking clears these drafts from the tab. Saved copies stay in your mailbox.<?php else: ?>Only in this tab. Leaving or locking the mailbox clears all drafts.<?php endif; ?></p>
    <p id="draft-limit" tabindex="-1" hidden>You have five drafts. Open one, download a copy if needed, then discard it to make room.</p>
    <ul id="draft-rows"></ul>
</dialog>
<dialog id="folder-picker" aria-labelledby="folder-heading" aria-describedby="folder-help">
    <div class="tools">
        <h2 id="folder-heading">Mail folders</h2>
        <button id="close-folders" type="button">Close</button>
    </div>
    <p id="folder-help"><?php if ($canSaveDraft): ?>Look in your drafts folder for copies you saved.<?php else: ?>Drafts written here stay in this tab.<?php endif; ?></p>
    <p class="notice" role="status"></p>
    <div id="folder-filter-tools" hidden>
        <label for="folder-filter">Filter folders</label>
        <input id="folder-filter" type="text" role="searchbox" autocomplete="off" autocapitalize="none" spellcheck="false"
               maxlength="120" aria-controls="folder-rows" aria-describedby="folder-count">
        <p id="folder-count" role="status"></p>
    </div>
    <ul id="folder-rows"></ul>
</dialog>

<dialog id="leave-mail" aria-labelledby="leave-title" aria-describedby="leave-help">
    <h2 id="leave-title">Leave webmail?</h2>
    <p id="leave-help">Leaving for mailbox settings clears the drafts in this tab. <?= $canSaveDraft ? 'Copies already saved in your mailbox stay there.' : 'Review your drafts to keep a copy for your email app.' ?> <strong id="leave-uncertain"></strong></p>
    <button type="button" id="review-drafts" class="primary" autofocus>Review drafts</button>
    <div id="writing-copy" hidden>
        <button type="button" id="keep-text" aria-describedby="copy-details">Download draft text</button>
        <p id="copy-details">Saves subjects and messages in one text file on this device. Recipient fields are left out.</p>
        <p id="writing-copy-status" role="status"></p>
    </div>
    <div class="actions">
        <button type="button" id="stay-mail">Stay in webmail</button>
        <button type="button" id="leave-confirm">Clear drafts and leave</button>
    </div>
</dialog>
</body>
</html>
