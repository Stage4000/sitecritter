import {reviewDrafts} from './webmail-review.js?v=1';
import {messageFiles} from './webmail-files.js?v=1';
import {messageFind} from './webmail-find.js?v=1';
import {draftRecipients} from './webmail-recipients.js?v=2';
import {mailboxDrafts} from './webmail-drafts.js?v=2';
import {messageActions} from './webmail-organize.js?v=1';

const $ = selector => document.querySelector(selector);
const find = messageFind($('#message'));
const mail = $('#mail');
const password = $('#mail-password');
const list = $('#letters');
const workspace = $('#workspace');
const query = $('#query');
const searchAll = $('#search-all');
const searchFields = $('#search-fields');
const searchSender = $('#search-sender');
const searchField = () => searchFields.querySelector(':checked').value;
const initialSearch = {term: '', field: 'both'};
const currentSearch = $('#active-search');
const composer = $('#composer');
const draftPicker = $('#draft-picker');
const draftButton = $('#drafts');
const draftRows = $('#draft-rows');
// Minimized drafts are scoped to this unlocked tab. The open draft lives
// only in the composer and occupies one of the same five places.
const drafts = [];
const draftLimit = 5;
// A tab-local number distinguishes otherwise identical rows, even when a
// draft moves to the top of the list. It never goes into the downloaded file.
let sequence = 0;
let draftNumber = 0;
const status = $('#messages .notice');
const reading = $('#reading');
const filters = [...document.querySelectorAll('[data-view]')];
const fields = [$('#to'), $('#subject'), $('#body')];
const recipients = draftRecipients($('#recipients'));
let secret = '';
let timeout;
let draftWarningTimer;
let expires = 0;
const idleLimit = 10 * 60 * 1000;
const lastMinute = 60 * 1000;
let pending;
let items = [];
let selected;
let reply;
let originalIdentity = null;
const readOriginal = $('#read-original');
let view = 'inbox';
const inbox = {key: '', label: 'Inbox'};
const folderPicker = $('#folder-picker');
const folderRows = $('#folder-rows');
const folderFilter = $('#folder-filter');
const folderCount = $('#folder-count');
let folder = inbox;
let validity = 0;
let pages = [0];
let older = 0;
let search = initialSearch;
const returnButton = $('#return-message');
const retryMessage = $('#try-message');
let source;

const saved = mailboxDrafts({composer, fields, recipients, request, expire: expired, edit: editSavedCopy});
const progress = $('#mail-progress');
const review = reviewDrafts(mail.dataset.address, () => Boolean(secret) && !expired(),
    startReviewedDraft, $('#subject').maxLength, $('#body').maxLength);
const files = messageFiles($('#attachments'), request, notice);
const actions = messageActions({
    request, cancel: cancelRead, expire: expired, applied: applyChange,
    refresh: () => loadPage(view, [0], {focus: true}),
});

function changing(busy) {
    if (!progress) return;
    workspace.inert = busy;
    $('#mail-settings').inert = busy;
    progress.textContent = busy ? 'Updating mailbox…' : '';
}

// One return point, only for Search sender. Never retain a message body,
// attachment list or reply address. Recheck the view before opening a UID.
function rememberSource(point) {
    source = point;
    returnButton.hidden = !point;
    returnButton.querySelector('small').textContent = point ? point.label + ' · Page ' + point.pages.length : '';
}

function notice(node, message = '', error = false) {
    node.textContent = message;
    node.toggleAttribute('data-error', error);
}

function cancelRead() {
    pending?.abort();
    pending = null;
    changing(false);
    mail.removeAttribute('aria-busy');
    $('#open-mail').disabled = false;
}

function clearLetter() {
    review.clear();
    actions?.clear();
    saved?.clearLetter();
    originalIdentity = null;
    closeOriginal();
    readOriginal.hidden = true;
    find.clear();
    $('#message').hidden = true;
    $('#message h2').textContent = $('#copy').textContent = '';
    for (const node of document.querySelectorAll('.author strong, .author bdi, .author time, .author .initial, #attachments summary')) {
        node.textContent = '';
    }
    $('#message-info').open = false;
    $('#message-info dl').replaceChildren();
    files.clear();
    notice($('article .notice'));
    $('#reply').onclick = searchSender.onclick = null;
    searchSender.hidden = true;
    $('#reader-page').textContent = $('#sequence').textContent = $('#reply-note').textContent = '';
    retryMessage.hidden = true;
    retryMessage.onclick = null;
}

function back(restoreFocus = true) {
    cancelRead();
    clearLetter();
    workspace.classList.remove('reading');
    $('article').hidden = true;
    $('#welcome').hidden = false;
    selected?.removeAttribute('aria-current');
    if (restoreFocus) (selected?.isConnected ? selected : $('#view-label')).focus();
    selected = null;
}

function resetDraft() {
    saved?.restore();
    closeOriginal();
    readOriginal.hidden = true;
    reply = null;
    draftNumber = 0;
    $('#writing').textContent = 'New draft';
    $('#reply-source').hidden = true;
    $('#reply-source').textContent = '';
    fields.forEach(input => { input.value = ''; });
    recipients.restore([]);
    composer.close();
    notice($('#composer .notice'));
    $('#discard').textContent = 'Discard';
    draftButton.hidden = !drafts.length;
    draftButton.textContent = !drafts.length ? '' : drafts.length === 1 ? 'Resume draft' : 'Drafts (' + drafts.length + ')';
    if (secret && (document.activeElement === document.body ||
        (draftButton.hidden && document.activeElement === draftButton))) {
        (drafts.length ? draftButton : $('#compose')).focus();
    }
}

const settings = $('#mail-settings');
const leave = $('#leave-mail');

settings.addEventListener('click', event => {
    if (event.defaultPrevented || event.button || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
    if (!secret || expired() || !drafts.length) return;
    event.preventDefault();
    $('#leave-title').textContent = drafts.length === 1 ? 'One draft in this tab' : drafts.length + ' drafts in this tab';
    $('#review-drafts').textContent = drafts.length === 1 ? 'Review draft' : 'Review drafts';
    $('#writing-copy').hidden = !writtenDrafts().length;
    $('#writing-copy-status').textContent = '';
    $('#leave-uncertain').textContent = drafts.some(draft => draft.saveState?.unknown)
        ? 'Save not confirmed. Check the drafts folder before saving again. Keep a local copy before leaving.'
        : '';
    leave.showModal();
});
$('#stay-mail').addEventListener('click', () => leave.close());
$('#review-drafts').addEventListener('click', () => {
    leave.close();
    chooseDraft();
});
$('#leave-confirm').addEventListener('click', () => {
    if (!leave.open || !secret || expired()) return;
    lock();
    location.assign(settings.href);
});

const downloads = new Set();

function releaseCopy(url) {
    if (downloads.delete(url)) URL.revokeObjectURL(url);
}

function downloadCopy(name, file) {
    const url = URL.createObjectURL(file);
    downloads.add(url);
    const link = document.createElement('a');
    link.href = url;
    link.download = name;
    link.click();
    setTimeout(() => releaseCopy(url), 30000);
}

function writtenDrafts() {
    return drafts.filter(({values: [, subject, message]}) => subject || message);
}

// A draft can be worth keeping before it has a valid recipient. Only copy
// the two writing fields. A text file is never an email or a message thread.
$('#keep-text').addEventListener('click', () => {
    if (!leave.open || !secret || expired()) return;
    const notes = writtenDrafts().map(({values: [, subject, message]}, index) =>
        ['Draft ' + (index + 1), subject, '', message].join('\n'));
    if (!notes.length) return;
    downloadCopy('draft-writing.txt', new Blob([notes.join('\n\n────────\n\n')], {type: 'text/plain;charset=utf-8'}));
    $('#writing-copy-status').textContent = 'Text prepared for download. Check your file before leaving.';
});

function lock(message = '', error = false) {
    clearTimeout(timeout);
    clearDraftWarning();
    expires = 0;
    secret = password.value = '';
    for (const url of downloads) releaseCopy(url);
    leave.close();
    $('#writing-copy').hidden = true;
    $('#writing-copy-status').textContent = '';
    $('#leave-uncertain').textContent = '';
    $('#leave-title').textContent = 'Leave webmail?';
    $('#review-drafts').textContent = 'Review drafts';
    search = initialSearch;
    rememberSource(null);
    resetFilter();
    currentSearch.hidden = searchFields.hidden = searchAll.hidden = true;
    $('#match-field').textContent = '';
    currentSearch.querySelector('bdi').textContent = '';
    currentSearch.removeAttribute('title');
    drafts.length = 0;
    sequence = 0;
    clearDraftPicker();
    resetDraft();
    back(false);
    validity = older = 0;
    items = [];
    pages = [0];
    view = 'inbox';
    closeFolders();
    folder = inbox;
    $('#view-label').textContent = 'Inbox';
    $('#all-mail').textContent = 'Inbox';
    $('#search-all span').textContent = 'Search all pages';
    $('#empty h2').textContent = '';
    list.replaceChildren();
    notice(status);
    workspace.hidden = $('#lock-mail').hidden = true;
    $('#unlock').hidden = false;
    notice($('#unlock .notice'), message, error);
    if (document.visibilityState === 'visible') password.focus();
}

function expired() {
    if (!secret || !expires || Date.now() < expires) return false;
    lock('Locked after 10 minutes of inactivity.');
    return true;
}
function clearDraftWarning() {
    clearTimeout(draftWarningTimer);
    $('#draft-warning')?.remove();
}

// A reminder never extends the session. Keep the alert inside the active
// modal's accessibility tree and away from the writer's focused field.
function checkDeadline() {
    if (!secret || expired() || expires - Date.now() > lastMinute || document.hidden) return;
    if ($('#draft-warning') || (!drafts.length && !(composer.open && hasDraft()))) return;
    const warning = document.createElement('p');
    warning.id = 'draft-warning';
    warning.setAttribute('role', 'alert');
    if (document.activeElement?.getBoundingClientRect().top < window.innerHeight / 2) {
        warning.className = 'at-bottom';
    }
    const surface = $('dialog[open]') || workspace;
    surface.append(warning);
    warning.textContent = saved
        ? 'Mail locks in a minute. Unsaved changes will clear. Tap here or press Shift to keep working.'
        : 'Mail locks and clears drafts within a minute. Tap here or press Shift to keep working.';
}
function renew() {
    if (!secret || expired()) return;
    clearTimeout(timeout);
    clearDraftWarning();
    expires = Date.now() + idleLimit;
    timeout = setTimeout(expired, idleLimit);
    draftWarningTimer = setTimeout(checkDeadline, idleLimit - lastMinute);
}
// A suspended tab may not run its timers until after the user returns.
document.addEventListener('visibilitychange', checkDeadline);
window.addEventListener('focus', checkDeadline);
for (const type of ['keydown', 'pointerdown', 'wheel']) {
    document.addEventListener(type, event => { if (event.isTrusted) renew(); }, {passive: true});
}
window.addEventListener('pagehide', () => lock());
$('#lock-mail').addEventListener('click', () => lock('Mailbox locked.'));

const problems = {
    expired: 'Your session changed. Return to mailbox settings and reopen webmail.',
    locked: 'Check the password for this mailbox and try again.',
    unavailable: 'Mailbox access changed. Return to mailbox settings.',
    limited: 'Too many requests. Wait before opening this mailbox again.',
    changed: 'The inbox changed. Refresh messages to see the latest list.',
    large: 'This message is too large to display here. Open it in your email app.',
    folder_changed: 'This folder is no longer listed. Browse folders to choose another.',
    search_unavailable: 'Your mail server could not search all pages. You can still filter the current page.',
    refused: 'Your mail server does not allow that action here. Refresh to check your message.',
    quota: 'Your mailbox is full. Download this draft or free space in your email app.',
    file_unavailable: 'This copy is unavailable. Reopen the message or check the original in your email app.',
    invalid_draft: 'Check each address and the message text. Remove line breaks or outer spaces from the subject.',
    no_drafts: 'Your mail server has no confirmed drafts folder. Download this draft to keep it.',
    draft_unconfirmed: 'Save not confirmed. Check your drafts folder before saving again. You can still download this copy.',
    unconfirmed: 'We couldn’t confirm the change. Refresh and check the original and destination folders before trying again.',
    offline: 'Mail is temporarily unavailable. Try again later.',
};

const accessRefusals = new Map([
    [401, problems.locked],
    [403, problems.expired],
    [404, problems.unavailable],
    [429, problems.limited],
]);

async function request(params, output, complete, failed) {
    const saving = params.action === 'save-draft';
    const writing = Boolean(params.action);
    const mode = saving ? 'drafts' : writing ? 'organize' : 'read';
    const unavailable = saving ? 'draft_unconfirmed' : writing ? 'unconfirmed' : 'offline';
    if (!secret || expired()) return;
    cancelRead();
    const controller = new AbortController();
    pending = controller;
    mail.setAttribute('aria-busy', 'true');
    $('#open-mail').disabled = true;
    changing(writing);
    notice(output, writing ? '' : params.view === 'attachment' ? 'Checking file…' : params.uid ? 'Opening message…' : params.view === 'folders' ? 'Loading folders…'
        : params.search ? 'Searching all pages…' : params.folder ? 'Checking folder…' : 'Checking inbox…');
    const limit = setTimeout(() => controller.abort(), 15000);
    try {
        const response = await fetch(location.pathname + (writing ? '/' + mode : ''), {
            // A no-referrer POST can carry a null Origin. Allow this same-origin
            // request to identify itself while refusing redirects and off-site targets.
            method: 'POST', mode: 'same-origin', referrerPolicy: 'same-origin', redirect: 'error', cache: 'no-store',
            signal: controller.signal,
            headers: {'X-SiteCritter-Webmail': mode},
            body: new URLSearchParams({
                _csrf: mail.dataset.token, address: mail.dataset.address, password: secret, ...params,
            }),
        });
        // A server error page can replace a JSON refusal. Lock on the
        // status before parsing a body that may be empty, delayed or HTML.
        if (pending !== controller || expired()) return;
        if (accessRefusals.has(response.status)) {
            lock(accessRefusals.get(response.status), true);
            return;
        }
        const data = await response.json();
        if (pending !== controller || expired()) return;
        changing(false);
        if (!response.ok || data.state !== 'ok') {
            const reason = params.folder && data.state === 'changed'
                ? 'The folder changed. Refresh messages to see the latest list.'
                : Object.hasOwn(problems, data.state) ? problems[data.state] : problems[unavailable];
            if (workspace.hidden) lock(reason, true);
            else {
                notice(output, reason, true);
                failed?.(data.state);
            }
            return;
        }
        notice(output);
        complete(data);
    } catch {
        if (pending !== controller || expired()) return;
        changing(false);
        if (workspace.hidden) lock(problems.offline, true);
        else {
            notice(output, problems[unavailable], true);
            failed?.(unavailable);
        }
    } finally {
        clearTimeout(limit);
        if (pending === controller) cancelRead();
    }
}

function initial(node, item) {
    const text = item.name || item.from || '?';
    node.textContent = Array.from(text)[0].toUpperCase();
    node.dataset.tone = String(text.codePointAt(0) % 4);
}

function date(value, short) {
    if (!value || !Number.isFinite(Date.parse(value))) return '';
    return new Intl.DateTimeFormat(undefined, short
        ? {month: 'short', day: 'numeric'} : {dateStyle: 'medium', timeStyle: 'short'}).format(new Date(value));
}

function readerButton(id, adjacent, page) {
    const button = $(id);
    // The page filter applies only to downloaded rows. Crossing its
    // boundary would silently open a message the customer filtered out.
    const turn = !adjacent && !!page && !query.value.trim();
    button.disabled = !adjacent && !turn;
    button.toggleAttribute('data-turn', turn);
    const label = button.getAttribute('aria-label');
    button.title = turn ? label + ' · Page ' + page : label;
    if (turn) button.setAttribute('aria-description', 'Opens page ' + page);
    else button.removeAttribute('aria-description');
}

// Reading the header list must never change a reply, start a search or create a link.
function showDetails(message) {
    const fields = $('#message-info dl');
    function add(label, values) {
        const term = document.createElement('dt');
        term.textContent = label;
        const group = document.createElement('dd');
        for (const value of values) {
            const line = document.createElement('bdi');
            line.textContent = value;
            group.append(line);
        }
        fields.append(term, group);
    }
    add('From', [message.from || 'Sender address unavailable']);
    for (const [label, entry] of [['To', message.to], ['Cc', message.cc]]) {
        const addresses = [...(entry?.addresses || [])];
        if (entry?.incomplete) addresses.push(addresses.length ? 'More addresses not shown' : 'Addresses unavailable');
        if (addresses.length) add(label, addresses);
        else if (label === 'To') add(label, ['No visible address']);
    }
    if (message.reply && message.reply !== message.from) add('Replies to', [message.reply]);
    if (message.date) add('Sent', [date(message.date, false)]);
    if (Number.isSafeInteger(message.size)) add('Size', [message.size.toLocaleString() + ' bytes']);
}

function offerRecovery(reason, retry) {
    if (reason === 'large' || reason === 'search_unavailable') return;
    const refresh = reason === 'changed';
    retryMessage.textContent = refresh ? 'Refresh list' : 'Try again';
    retryMessage.onclick = refresh ? () => loadPage(view, [0], {focus: true}) : retry;
    retryMessage.hidden = false;
}

function showMessage(item, button) {
    back(false);
    selected = button;
    const row = button.parentElement;
    readerButton('#prev-letter', row.previousElementSibling, pages.length - 1);
    readerButton('#next-letter', row.nextElementSibling, older ? pages.length + 1 : 0);
    $('#reader-page').textContent = query.value.trim() ? 'Filtered' : 'Page ' + pages.length;
    $('#sequence').textContent = ([...list.children].indexOf(row) + 1) + ' of ' + list.childElementCount;
    button.setAttribute('aria-current', 'true');
    workspace.classList.add('reading');
    if (button.getClientRects().length) button.scrollIntoView({block: 'nearest'});
    $('article').hidden = false;
    $('#welcome').hidden = true;
    reading.scrollTop = 0;
    $('#close-letter').focus();
    request({uid: item.uid, view, validity, folder: folder.key}, $('article .notice'), data => {
        const message = data.message;
        if (message.uid !== item.uid || data.validity !== validity) throw Error('Changed message');
        $('#message h2').textContent = message.subject || '(No subject)';
        initial($('.author .initial'), message);
        $('.author strong').textContent = message.isDraft ? 'Saved draft' : message.name || 'Unknown sender';
        $('.author bdi').textContent = message.from || 'Sender address unavailable';
        $('.author time').textContent = date(message.date, false);
        $('#copy').textContent = message.text || (message.draft ? 'No message text yet.'
            : 'No readable text. Open the original in your email app.');
        find.enable(Boolean(message.text));
        showDetails(message);
        review.show(message);
        actions?.show(message, folder, validity);
        $('#shortened').hidden = !message.shortened;
        files.show(message.attachments, message.attachmentCount, message.files, {
            uid: message.uid, validity, folder: folder.key,
        });
        const note = $('#reply-note');
        note.hidden = !!message.reply && message.reply === message.from;
        note.textContent = note.hidden ? '' : message.reply
            ? 'Replies go to a different address. Check ' + message.reply + ' before sharing information.'
            : 'Use your email app to check the reply addresses for this message.';
        $('#reply').hidden = !message.reply;
        if (message.draft && saved) {
            saved.show({...message.draft, body: message.text});
            note.hidden = $('#reply').hidden = true;
        }
        const identity = message.reply ? {
            uid: message.uid, validity, folder: folder.key, address: message.reply, parent: message.parent,
            different: message.reply !== message.from,
        } : null;
        originalIdentity = message.text ? identity : null;
        const subject = message.subject;
        $('#reply').onclick = () => write(identity, subject);
        const address = message.from;
        if (address && address.length <= query.maxLength && address.includes('@')) {
            searchSender.hidden = false;
            searchSender.onclick = () => {
                const origin = {
                    uid: item.uid, validity, pages, view, filter: search, label: $('#view-label').textContent,
                    local: {term: query.value, field: searchField()},
                };
                loadPage('inbox', [0], {focus: true, origin, filter: {field: 'sender', term: address}});
            };
        }
        $('#message').hidden = false;
        if (document.activeElement === $('#close-letter')) $('#message h2').focus();
    }, reason => offerRecovery(reason, () => showMessage(item, button)));
}

// A successful change belongs to the exact letter we opened. Never
// substitute a neighbouring UID or retry a write on a lost response.
function applyChange({action, uid, unread, starred}, feedback) {
    const item = items.find(row => row.uid === Number(selected.dataset.uid));
    if (!item || item.uid !== uid) throw Error('Missing message');
    if (action !== 'move') {
        if (typeof unread !== 'boolean' || typeof starred !== 'boolean') throw Error('Unconfirmed flags');
        Object.assign(item, {unread, starred});
    }
    if (action === 'move' || (view === 'starred' && !item.starred) || (view === 'unread' && !item.unread)) {
        const next = selected.closest('li').nextElementSibling?.querySelector('button').dataset.uid;
        back(false);
        items = items.filter(row => row !== item);
        render();
        if (!items.length && (older || pages.length > 1)) {
            $('#empty h2').textContent = 'No more messages on this page';
            $('#empty p').textContent = 'Use the page controls or refresh to see the latest messages.';
        }
        notice(status, feedback);
        const focus = [...list.querySelectorAll('button')].find(button => button.dataset.uid === next);
        (focus || list.lastElementChild?.querySelector('button') || $('#view-label')).focus();
        return false;
    }
    const row = messageRow(item);
    selected.parentElement.replaceWith(row);
    selected = row.firstElementChild;
    selected.setAttribute('aria-current', 'true');
    actions.show(item, folder, validity);
    return true;
}

function messageRow(item) {
    const li = document.createElement('li');
    const button = document.createElement('button');
    const icon = document.createElement('span');
    const name = document.createElement('bdi');
    const subject = document.createElement('span');
    const time = document.createElement('time');
    icon.className = 'initial';
    icon.setAttribute('aria-hidden', 'true');
    initial(icon, item);
    name.textContent = item.isDraft ? 'Draft' : item.name || item.from || 'Unknown sender';
    subject.className = 'subject';
    subject.dir = 'auto';
    subject.textContent = item.subject || '(No subject)';
    time.textContent = date(item.date, true);
    if (item.starred) time.prepend($('[data-view=starred] svg').cloneNode(true));
    button.dataset.uid = String(item.uid);
    button.classList.toggle('unread', item.unread);
    button.setAttribute('aria-label', [item.unread ? 'Unread' : 'Read', item.starred && 'Starred',
        name.textContent, item.from, subject.textContent, time.textContent].filter(Boolean).join(', '));
    button.append(icon, name, time, subject);
    button.addEventListener('click', () => showMessage(item, button));
    li.append(button);
    return li;
}

function resetFilter() {
    query.value = '';
    searchFields.querySelector('[value=both]').checked = true;
}

function matchingRows(rows, text, field) {
    const term = text.trim().normalize().toLowerCase();
    const matches = value => value.normalize().toLowerCase().includes(term);
    return rows.filter(item => (field !== 'subject' && (matches(item.name) || matches(item.from)))
        || (field !== 'sender' && matches(item.subject)));
}

function render() {
    const term = query.value.trim();
    const visible = matchingRows(items, term, searchField());
    list.replaceChildren(...visible.map(messageRow));
    $('.rows').scrollTop = 0;
    $('#empty').hidden = !!visible.length;
    const name = $('#view-label').textContent;
    searchFields.hidden = searchAll.hidden = !term;
    searchAll.querySelector('span').textContent = 'Search all pages in ' + name;
    currentSearch.hidden = !search.term;
    $('#match-field').textContent = {sender: 'Sender', subject: 'Subject', both: 'Matching'}[search.field];
    currentSearch.querySelector('bdi').textContent = search.term;
    currentSearch.title = search.term;
    $('#empty h2').textContent = term ? 'No matches on this page' : search.term ? 'No matches in ' + name
        : folder !== inbox ? 'No messages in ' + name
        : view === 'inbox' ? 'Your inbox is empty' : 'No ' + view + ' messages';
    $('#empty p').textContent = term ? 'Search all pages or try another name or subject.'
        : search.term ? 'Try a different name or subject, or clear the mailbox search.' : 'Refresh to check again.';
    $('#clear').hidden = !term;
    $('#newer').disabled = pages.length === 1;
    $('#older').disabled = !older;
    $('.pager span').textContent = 'Page ' + pages.length;
    notice(status, term ? visible.length + ' of ' + items.length + ' on this page'
        : search.term ? items.length + (items.length === 1 ? ' match' : ' matches') + ' on page ' + pages.length : '');
}

// Never infer the previous message from row position alone. New arrivals
// can push the page boundary out of view between two reads.
function destination(rows, turn, restore) {
    if (restore) {
        const local = restore.local;
        return matchingRows(rows, local.term, local.field).findIndex(item => item.uid === restore.uid);
    }
    if (turn > 0) return rows.length && rows[0].uid < older ? 0 : -1;
    if (turn < 0) return rows.at(-1)?.uid === pages.at(-1) ? rows.length - 1 : -1;
    return null;
}

// Keep the current message until we know the destination has not moved.
// Only explicit navigation steps outside the downloaded page.
function loadPage(nextView, nextPages, {
    focus = false, paging = false, filter = search, nextFolder = folder, turn = 0, origin = null, restore = null,
} = {}) {
    const fromReader = turn !== 0 || origin !== null;
    if (fromReader) {
        if (document.activeElement === retryMessage) $('#close-letter').focus();
        retryMessage.hidden = true;
        retryMessage.onclick = null;
    } else back(false);
    function recover(reason) {
        if (fromReader) offerRecovery(reason, () => loadPage(nextView, nextPages, {focus, filter, turn, origin}));
    }
    const current = paging || fromReader || restore ? validity : 0;
    const output = workspace.hidden ? $('#unlock .notice') : fromReader ? $('article .notice') : status;
    request({view: nextView, folder: nextFolder.key, before: nextPages.at(-1), validity: current, search: filter.term, field: filter.field}, output, data => {
        if (!Array.isArray(data.items) || !Number.isSafeInteger(data.validity) || data.validity < 1) throw Error('Missing inbox');
        const index = destination(data.items, turn, restore);
        if ((current && data.validity !== current) || index === -1) {
            notice(output, problems.changed, true);
            recover('changed');
            return;
        }
        if (fromReader) back(false);
        if (nextFolder.key !== folder.key || nextView !== view || filter !== search || validity !== data.validity) {
            rememberSource(origin);
            resetFilter();
        }
        if (restore) {
            query.value = restore.local.term;
            searchFields.querySelector('[value="' + restore.local.field + '"]').checked = true;
        }
        search = filter;
        view = nextView;
        folder = nextFolder;
        $('#all-mail').textContent = folder === inbox ? 'Inbox' : 'All';
        pages = nextPages;
        items = data.items;
        validity = data.validity;
        older = data.older;
        for (const button of filters) {
            button.setAttribute('aria-pressed', String(button.dataset.view === view));
            if (button.dataset.view === view) {
                $('#view-label').textContent = folder === inbox ? button.textContent
                    : folder.label + (view === 'inbox' ? '' : ' · ' + button.textContent);
            }
        }
        render();
        $('#unlock').hidden = true;
        workspace.hidden = $('#lock-mail').hidden = false;
        if (index !== null) list.children[index].firstElementChild.click();
        else if (focus) $('#view-label').focus();
    }, recover);
}

function step(direction) {
    const row = selected?.parentElement;
    if (!row) return;
    const next = direction > 0 ? row.nextElementSibling : row.previousElementSibling;
    if (next) next.firstElementChild.click();
    else if (!query.value.trim() && (direction > 0 ? older : pages.length > 1)) {
        const target = direction > 0 ? [...pages, older] : pages.slice(0, -1);
        loadPage(view, target, {turn: direction});
    }
}

returnButton.addEventListener('click', () => {
    if (source && source.validity === validity) {
        loadPage(source.view, source.pages, {filter: source.filter, restore: source});
    }
});

function closeFolders() {
    if (folderPicker.open) {
        cancelRead();
        folderPicker.close();
    }
    folderRows.replaceChildren();
    $('#folder-filter-tools').hidden = true;
    folderFilter.value = folderCount.textContent = '';
    notice($('#folder-picker .notice'));
}

function folderRow(item) {
    const row = document.createElement('li');
    const button = document.createElement('button');
    const label = document.createElement('bdi');
    label.textContent = item.label;
    button.append($('#folders svg').cloneNode(true), label);
    if (item.key === folder.key) {
        button.setAttribute('aria-current', 'true');
        // The visual checkmark isn't part of the mailbox name.
        button.setAttribute('aria-label', item.label);
    }
    button.addEventListener('click', () => {
        closeFolders();
        loadPage('inbox', [0], {focus: true, nextFolder: item, filter: initialSearch});
    });
    row.append(button);
    return row;
}

// Match the whole displayed path locally. Never select a mailbox by its label.
folderFilter.addEventListener('input', () => {
    const term = folderFilter.value.trim().normalize().toLowerCase();
    let matches = 0;
    for (const row of folderRows.children) {
        row.hidden = !row.textContent.normalize().toLowerCase().includes(term);
        if (!row.hidden) matches++;
    }
    folderCount.textContent = !term ? '' : !matches ? 'No matching folders. Try another name.'
        : matches === 1 ? '1 folder. Press Enter to open.' : matches + ' folders';
});
folderFilter.addEventListener('keydown', event => {
    if (event.key !== 'Enter' || event.isComposing || !folderFilter.value.trim()) return;
    event.preventDefault();
    const matches = folderRows.querySelectorAll('li:not([hidden]) button');
    if (matches.length === 1) matches[0].click();
});

$('#close-folders').addEventListener('click', closeFolders);
folderPicker.addEventListener('cancel', closeFolders);
$('#folders').addEventListener('click', () => {
    if (!secret || expired()) return;
    back(false);
    // Inbox is always reachable, including when the directory read fails.
    folderRows.replaceChildren(folderRow(inbox));
    const output = $('#folder-picker .notice');
    folderPicker.showModal();
    folderPicker.scrollTop = 0;
    request({view: 'folders'}, output, data => {
        if (!Array.isArray(data.folders)) throw Error('Missing folders');
        folderRows.append(...data.folders.map(folderRow));
        $('#folder-filter-tools').hidden = !data.folders.length;
        if (data.partial) notice(output, 'Some folders can only be opened in your email app.');
        else if (!data.folders.length) notice(output, 'No other folders are available.');
        else if (saved) {
            const matches = data.folders.filter(item => item.isDrafts === true);
            if (matches.length === 1) notice(output, 'Your drafts folder is ' + matches[0].label + '.');
        }
    });
});

function openMailbox() {
    if (!password.value || pending) {
        if (!pending) notice($('#unlock .notice'), 'Enter your mailbox password.', true);
        return;
    }
    secret = password.value;
    password.value = '';
    renew();
    loadPage('inbox', [0], {focus: true});
}

$('#mail-fallback').hidden = true;
$('#sign-in').hidden = false;
$('#open-mail').addEventListener('click', openMailbox);
password.addEventListener('keydown', event => {
    if (event.key === 'Enter' && !event.isComposing) openMailbox();
});
$('#prev-letter').addEventListener('click', () => step(-1));
$('#next-letter').addEventListener('click', () => step(1));
$('#close-letter').addEventListener('click', () => back());
filters.forEach(filter => filter.addEventListener('click', () => loadPage(filter.dataset.view, [0])));
$('#reload').addEventListener('click', () => loadPage(view, [0]));
$('#older').addEventListener('click', () => loadPage(view, [...pages, older], {focus: true, paging: true}));
$('#newer').addEventListener('click', () => loadPage(view, pages.slice(0, -1), {focus: true, paging: true}));
function updateFilter() {
    back(false);
    if (!query.value.trim()) searchFields.querySelector('[value=both]').checked = true;
    render();
}

query.addEventListener('input', updateFilter);
searchFields.addEventListener('change', updateFilter);
function searchMailbox() {
    const term = query.value.trim();
    if (term && !expired()) loadPage(view, [0], {focus: true, filter: {term, field: searchField()}});
}

query.addEventListener('keydown', event => {
    if (event.isComposing || event.repeat) return;
    if (event.key === 'Enter' && query.value.trim()) {
        event.preventDefault();
        searchMailbox();
    } else if (event.key === 'ArrowDown' && !pending && list.firstElementChild) {
        event.preventDefault();
        list.firstElementChild.firstElementChild.focus();
    } else if (event.key === 'Escape' && query.value) {
        event.preventDefault();
        clearFilter();
    } else if (event.key === 'Escape' && search.term) {
        event.preventDefault();
        loadPage(view, [0], {focus: true, filter: initialSearch});
    }
});
searchAll.addEventListener('click', searchMailbox);
$('#end-search').addEventListener('click', () => loadPage(view, [0], {focus: true, filter: initialSearch}));
function clearFilter() {
    resetFilter();
    updateFilter();
    query.focus();
}
$('#clear').addEventListener('click', clearFilter);
list.addEventListener('keydown', event => {
    if (event.isComposing || event.metaKey || event.ctrlKey || event.altKey || event.shiftKey) return;
    const row = event.target.closest('li');
    if (!row) return;
    const next = {ArrowDown: row.nextElementSibling, ArrowUp: row.previousElementSibling,
        Home: list.firstElementChild, End: list.lastElementChild}[event.key];
    if (next === undefined) return;
    event.preventDefault();
    if (next) next.firstElementChild.focus();
    else if (event.key === 'ArrowUp') query.focus();
});
document.addEventListener('keydown', event => {
    if ($('dialog[open]') || workspace.hidden || workspace.inert || event.isComposing || event.metaKey || event.ctrlKey || event.altKey) return;
    if (event.key === 'Escape' && selected) back();
    if (event.key === '/' && event.target !== query) {
        event.preventDefault();
        back(false);
        render();
        query.focus();
    }
});

// Compose locally. Only an explicit save to an approved drafts folder
// submits draft text. Download and minimize remain local.
const hasDraft = () => fields.some(field => field.value !== '') || recipients.values().some(Boolean);
// Only a one-to-one reply can refer back to the original conversation.
const sameAudience = () => reply?.address === $('#to').value && !recipients.hasCopies();
function sameReply(a, b) {
    return a && b && a.folder === b.folder && a.uid === b.uid && a.validity === b.validity &&
        a.address === b.address && a.parent === b.parent;
}

function closeOriginal() {
    readOriginal.setAttribute('aria-expanded', 'false');
    $('#original').hidden = true;
    $('#original-text').textContent = '';
    $('#original-limit').hidden = true;
}

// Only the text already on screen, only for this letter. No extra read,
// quoting, or copy of the source in the minimized draft or exported file.
readOriginal.addEventListener('click', () => {
    if (!$('#original').hidden) return closeOriginal();
    if (!composer.open || !secret || expired() || !sameReply(reply, originalIdentity)
        || !sameAudience() || validity !== reply.validity) return;
    $('#original-text').textContent = $('#copy').textContent;
    $('#original-limit').hidden = $('#shortened').hidden;
    $('#original').hidden = false;
    $('#original-text').scrollTop = 0;
    readOriginal.setAttribute('aria-expanded', 'true');
    readOriginal.scrollIntoView({block: 'nearest'});
});

function describeDraft() {
    const changed = reply && !sameAudience();
    readOriginal.hidden = changed || !sameReply(reply, originalIdentity);
    if (readOriginal.hidden) closeOriginal();
    $('#writing').textContent = reply && !changed ? 'Draft reply' : 'New draft';
    const warning = $('#reply-source');
    const notes = [];
    if (reply?.different && reply.address === $('#to').value) {
        notes.push('This reply uses a different address from the sender. Check the recipient carefully.');
    }
    if (changed) notes.push('The recipient list changed. This download will leave out the original conversation headers.');
    warning.hidden = !notes.length;
    warning.textContent = notes.join(' ');
}

function showComposer(focus) {
    describeDraft();
    composer.showModal();
    focus.focus();
}

function clearDraftPicker() {
    draftPicker.close();
    draftRows.replaceChildren();
    $('#draft-limit').hidden = true;
}

function resumeDraft(draft) {
    if (!secret || expired() || composer.open) return;
    const index = drafts.indexOf(draft);
    if (index < 0) return;
    clearDraftPicker();
    drafts.splice(index, 1);
    reply = draft.reply;
    draftNumber = draft.number;
    fields.forEach((field, i) => { field.value = draft.values[i]; });
    recipients.restore(draft.copies);
    saved?.restore(draft.saveState);
    showComposer($('#to').value && !reply?.different && !draft.copies.length ? $('#body') : $('#to'));
}

function chooseDraft(atLimit = false) {
    if (!secret || expired() || composer.open || !drafts.length) return;
    if (drafts.length === 1) return resumeDraft(drafts[0]);
    $('#draft-limit').hidden = !atLimit;
    draftPicker.setAttribute('aria-describedby', atLimit ? 'draft-limit draft-help' : 'draft-help');
    draftRows.replaceChildren();
    for (const draft of drafts) {
        const [recipient, subject] = draft.values;
        const row = document.createElement('li');
        const action = document.createElement('button');
        action.type = 'button';
        const heading = document.createElement('bdi');
        heading.textContent = subject.trim() || '(No subject)';
        const details = document.createElement('small');
        const address = document.createElement('bdi');
        address.textContent = recipient || 'No recipient yet';
        const duplicate = drafts.some(other => other !== draft && other.values[0] === recipient &&
            other.values[1].trim() === subject.trim());
        if (duplicate) details.append('Draft ' + draft.number + ' · ');
        details.append(draft.reply ? 'Reply · ' : 'To · ', address);
        if (draft.copies.length) details.append(' · Cc (' + draft.copies.length + ')');
        action.append(heading, details);
        action.addEventListener('click', () => resumeDraft(draft));
        row.append(action);
        draftRows.append(row);
    }
    draftPicker.showModal();
    // At large text sizes the first draft may be below the explanation.
    (atLimit ? $('#draft-limit') : draftRows.querySelector('button')).focus();
}

function write(message, subject) {
    if (!secret || expired() || composer.open || draftPicker.open) return;
    if (message) {
        // Two messages from one sender can have identical subject lines.
        const earlier = drafts.find(draft => sameReply(draft.reply, message));
        if (earlier) return resumeDraft(earlier);
    }
    if (drafts.length >= draftLimit) return chooseDraft(true);
    if (message) {
        reply = message;
        $('#to').value = reply.address;
        $('#subject').value = /^re:/i.test(subject) ? subject : 'Re: ' + subject;
    }
    showComposer(reply && !reply.different ? $('#body') : $('#to'));
}

// A reviewed group or forward starts a separate draft. Keep the existing
// one-to-one reply and its conversation headers private to that reply.
function startReviewedDraft({to, copies, subject, body}) {
    if (!secret || expired() || composer.open || draftPicker.open || workspace.hidden || workspace.inert) return;
    if (drafts.length >= draftLimit) return chooseDraft(true);
    $('#to').value = to;
    $('#subject').value = subject;
    $('#body').value = body;
    recipients.restore(copies);
    showComposer($('#to'));
}

function editSavedCopy(copy) {
    if (!secret || expired() || composer.open || draftPicker.open) return;
    if (drafts.length >= draftLimit) return chooseDraft(true);
    $('#to').value = copy.to;
    $('#subject').value = copy.subject;
    $('#body').value = copy.body;
    recipients.restore(copy.cc);
    showComposer($('#to'));
}

function minimize() {
    if (!secret || expired() || !composer.open || saved?.busy()) return;
    // Keep only the editable fields and the reply identity. Never retain
    // the source message body, attachment names or mailbox credentials.
    if (hasDraft()) drafts.unshift({number: draftNumber || ++sequence, values: fields.map(field => field.value),
        copies: recipients.values(), saveState: saved?.state(), reply: sameAudience() ? reply : null});
    resetDraft();
}
$('#compose').addEventListener('click', () => write(null));
draftButton.addEventListener('click', () => chooseDraft());
$('#close-drafts').addEventListener('click', clearDraftPicker);
draftPicker.addEventListener('cancel', event => {
    event.preventDefault();
    clearDraftPicker();
});
$('#check-copy')?.addEventListener('click', () => {
    if (!composer.open || !saved?.state() || saved.busy()) return;
    minimize();
    if (!composer.open && secret) $('#folders').click();
});
$('#minimize').addEventListener('click', minimize);
composer.addEventListener('cancel', event => {
    event.preventDefault();
    minimize();
});
composer.addEventListener('input', () => {
    if (!hasDraft()) reply = null;
    describeDraft();
    notice($('#composer .notice'));
    $('#discard').textContent = 'Discard';
});
$('#discard').addEventListener('click', () => {
    if (hasDraft() && $('#discard').textContent === 'Discard') {
        $('#discard').textContent = 'Confirm discard';
        notice($('#composer .notice'), 'Discard this draft from the tab?');
        return;
    }
    resetDraft();
});

function base64(text) {
    let bytes = '';
    for (const byte of new TextEncoder().encode(text)) bytes += String.fromCharCode(byte);
    return btoa(bytes);
}

$('#save-message').addEventListener('click', () => {
    if (!secret || expired()) return;
    const [recipient, subject, body] = fields;
    if (!recipients.valid() || !body.reportValidity()) return;
    const parts = [];
    let part = '';
    for (const character of subject.value) {
        if (base64(part + character).length > 56) {
            parts.push(part);
            part = '';
        }
        part += character;
    }
    parts.push(part);
    const encoded = subject.value === '' ? '' : parts.map(chunk => '=?UTF-8?B?' + base64(chunk) + '?=').join('\r\n ');
    const copies = recipients.values();
    const thread = sameAudience() && reply.parent
        ? ['In-Reply-To: ' + reply.parent, 'References: ' + reply.parent] : [];
    const lines = [
        'X-Unsent: 1', 'From: ' + mail.dataset.address, 'To: ' + recipient.value,
        ...(copies.length ? ['Cc: ' + copies.join(',\r\n ')] : []),
        'Subject: ' + encoded, ...thread, 'MIME-Version: 1.0', 'Content-Type: text/plain; charset=UTF-8',
        'Content-Transfer-Encoding: base64', '', ...base64(body.value.replace(/\r?\n/g, '\r\n')).match(/.{1,76}/g), '',
    ];
    downloadCopy('draft.eml', new Blob([lines.join('\r\n')], {type: 'message/rfc822'}));
    notice($('#composer .notice'), 'Draft prepared for download. It has not been sent.');
});
