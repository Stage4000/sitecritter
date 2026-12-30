// The reader already limits plain text to 64,000 characters. Keep positions,
// not a second message, and paint only one match even for a single letter.
export function messageFind(message) {
    const get = key => message.querySelector('#' + key);
    const toggle = get('find-message');
    const panel = get('message-find');
    const field = get('find-words');
    const count = get('find-count');
    const previous = get('prev-match');
    const next = get('next-match');
    const body = get('copy');
    let matches = [];
    let current = 0;

    function clear() {
        matches = [];
        field.value = count.textContent = '';
        next.disabled = previous.disabled = true;
        toggle.setAttribute('aria-expanded', 'false');
        panel.hidden = true;
        if (body.querySelector('mark')) body.textContent = body.textContent;
    }

    function close() {
        clear();
        toggle.focus();
    }

    function show(direction) {
        if (!matches.length) return;
        current = (current + direction + matches.length) % matches.length;
        const [start, end] = matches[current];
        const text = body.textContent;
        const mark = document.createElement('mark');
        mark.textContent = text.slice(start, end);
        body.replaceChildren(text.slice(0, start), mark, text.slice(end));
        count.textContent = (current + 1) + ' of ' + matches.length;
        mark.scrollIntoView({block: 'center', behavior: 'instant'});
    }

    function search() {
        const value = field.value;
        const text = body.textContent;
        matches = [];
        current = 0;
        if (value) {
            const literal = value.replace(/[.*+?^$()|\[\]{}\\]/g, '\\$&');
            for (const match of text.matchAll(new RegExp(literal, 'giu'))) {
                matches.push([match.index, match.index + match[0].length]);
            }
        }
        next.disabled = previous.disabled = matches.length < 2;
        if (matches.length) show(0);
        else {
            count.textContent = value ? 'No matches' : '';
            body.textContent = text;
        }
    }

    toggle.addEventListener('click', () => {
        if (!panel.hidden) return close();
        panel.hidden = false;
        toggle.setAttribute('aria-expanded', 'true');
        field.focus();
    });
    field.addEventListener('input', event => {
        if (!event.isComposing) search();
    });
    field.addEventListener('compositionend', search);
    panel.addEventListener('keydown', event => {
        // Keep / and Escape inside the message. The mailbox has its own
        // shortcuts to reset the list or leave the reading pane.
        event.stopPropagation();
        if (event.isComposing) return;
        if (event.key === 'Escape') {
            event.preventDefault();
            close();
        } else if (event.key === 'Enter' && event.target === field) {
            event.preventDefault();
            show(event.shiftKey ? -1 : 1);
        }
    });
    previous.addEventListener('click', () => show(-1));
    next.addEventListener('click', () => show(1));
    get('close-find').addEventListener('click', close);

    return {clear, enable: enabled => { toggle.hidden = !enabled; }};
}
