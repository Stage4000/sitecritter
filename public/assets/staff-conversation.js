// Search the current staff log in place. Never duplicate message bodies into a
// results list or send a query through the ticket search, history or storage.
const panel = document.querySelector('[data-support-surface="admin-panel"]');
if (panel) attachConversationFinder(panel);

function attachConversationFinder(panel) {
    const log = panel.querySelector('#messages');
    const more = panel.querySelector('#more-messages');
    const control = name => panel.querySelector('#staff-thread-' + name);
    const tools = control('tools');
    if (!log || !more || !tools) return;
    log.before(tools);
    const back = control('back');
    panel.querySelector('#ticket-reference').after(back);
    back.addEventListener('click', () => {
        // An unread filter or the next poll can remove the selected ticket.
        // Keep the current queue intact instead of opening another ticket.
        const id = new URLSearchParams(location.search).get('ticket');
        const row = [...panel.querySelectorAll('#inbox button')].find(button => button.dataset.ticketId === id);
        const target = row ?? panel.querySelector('#ticket-search');
        target.focus({preventScroll: true});
        target.scrollIntoView({block: 'center', behavior: 'instant'});
    });

    const toggle = control('toggle');
    const finder = control('finder');
    const query = control('text');
    const type = control('type');
    const status = control('status');
    const latest = control('latest');
    const previous = control('previous');
    const next = control('next');
    const read = control('read');
    const highlight = 'staff-message-match';
    let matches = [];
    let index = -1;

    function clearSelection() {
        matches[index]?.row.removeAttribute('aria-current');
        CSS.highlights?.delete(highlight);
        index = -1;
    }

    // Scroll the log independently so typing never moves focus or the whole
    // page. For a multi-screen message, reveal the matching line itself.
    function reveal(row, range, focus) {
        const viewport = log.getBoundingClientRect();
        const card = row.getBoundingClientRect();
        const target = range && card.height > viewport.height ? range : row;
        const rect = target.getBoundingClientRect();
        log.scrollTop += rect.top - viewport.top - Math.max(0, (viewport.height - rect.height) / 2);
        if (!focus) return;
        row.focus({preventScroll: true});
        const position = target.getBoundingClientRect();
        if (position.top < 0 || position.bottom > innerHeight) {
            window.scrollBy({top: position.top - Math.max(12, (innerHeight - position.height) / 2), behavior: 'instant'});
        }
    }

    function select(position, scroll = true, focus = false) {
        clearSelection();
        index = position;
        const match = matches[index];
        previous.disabled = next.disabled = matches.length < 2;
        read.disabled = !match;
        let summary = '';
        if (match) {
            const {row, text, start, end} = match;
            row.setAttribute('aria-current', 'true');
            let range = null;
            if (start !== undefined) {
                range = document.createRange();
                range.setStart(text, start);
                range.setEnd(text, end);
                // Keep the original plain text and live log intact. Browsers
                // without custom highlights still get the selected card.
                if (CSS.highlights && window.Highlight) CSS.highlights.set(highlight, new Highlight(range));
            }
            if (scroll) reveal(row, range, focus);
            summary = 'Match ' + (index + 1) + ' of ' + matches.length + ' · ' + row.querySelector('.meta span').textContent;
        } else if (query.value.trim() || type.value) {
            summary = 'No matches in loaded messages.';
        }
        if (status.textContent !== summary) status.textContent = summary;
    }

    function search(keepPosition = false) {
        const oldRow = matches[index]?.row;
        clearSelection();
        matches = [];
        const term = query.value.trim();
        if (term || type.value) {
            // Literal, case-insensitive search. A message counts once, even if
            // the same phrase occurs several times inside it.
            const pattern = term && new RegExp(term.replace(/[.*+?^${}()|[\]\\]/g, '\\$&'), 'iu');
            for (const row of log.children) {
                if (type.value && row.dataset.messageType !== type.value) continue;
                const text = row.querySelector('.staff-message-body')?.firstChild;
                if (!text) continue;
                if (!pattern) matches.push({row});
                else {
                    const hit = pattern.exec(text.data);
                    if (hit) matches.push({row, text, start: hit.index, end: hit.index + hit[0].length});
                }
            }
        }
        const selected = keepPosition ? matches.findIndex(item => item.row === oldRow) : -1;
        select(matches.length ? Math.max(0, selected) : -1, !keepPosition);
    }

    function move(step) {
        if (matches.length) select((index + step + matches.length) % matches.length);
    }

    function reset() {
        query.value = '';
        type.value = '';
        search();
    }

    function setOpen(open) {
        finder.hidden = !open;
        toggle.setAttribute('aria-expanded', String(open));
        toggle.querySelector('span').textContent = open ? 'Close finder' : 'Find messages';
        latest.hidden = open || !more.hidden || log.childElementCount < 2;
        reset();
    }

    function refresh() {
        const total = log.childElementCount;
        tools.hidden = total === 0;
        control('partial').hidden = !total || more.hidden;
        if (!total) {
            // The inbox empties the log on ticket, workspace or account
            // changes, loss of authority and pagehide. Drop all references.
            control('count').textContent = '';
            setOpen(false);
            return;
        }
        const notes = log.querySelectorAll('[data-message-type="note"]').length;
        control('count').textContent = total + (total === 1 ? ' message loaded' : ' messages loaded')
            + (notes ? ' · ' + notes + (notes === 1 ? ' internal note' : ' internal notes') : '');
        latest.hidden = !finder.hidden || !more.hidden || total < 2;
        if (!finder.hidden) search(true);
    }

    toggle.addEventListener('click', () => {
        setOpen(finder.hidden);
        if (finder.hidden) return toggle.focus();
        if (log.getBoundingClientRect().top + 200 > innerHeight) {
            tools.scrollIntoView({block: 'start', behavior: 'instant'});
        }
        query.focus();
    });
    latest.addEventListener('click', () => {
        if (log.lastElementChild && more.hidden) reveal(log.lastElementChild, null, true);
    });
    query.addEventListener('input', () => search());
    type.addEventListener('change', () => search());
    control('reset').addEventListener('click', () => {
        reset();
        query.focus();
    });
    previous.addEventListener('click', () => move(-1));
    next.addEventListener('click', () => move(1));
    read.addEventListener('click', () => select(index, true, true));
    tools.addEventListener('keydown', event => {
        if (event.isComposing || event.defaultPrevented || finder.hidden) return;
        if (event.key === 'Enter' && event.target === query) {
            event.preventDefault();
            move(event.shiftKey ? -1 : 1);
        } else if (event.key === 'Escape' && event.target !== type) {
            event.preventDefault();
            setOpen(false);
            toggle.focus();
        }
    });
    log.addEventListener('keydown', event => {
        if (event.key === 'Escape' && !tools.hidden) (finder.hidden ? toggle : query).focus();
    });
    log.addEventListener('support-history-change', refresh);
    refresh();
}
