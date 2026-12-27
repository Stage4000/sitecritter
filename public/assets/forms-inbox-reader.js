(() => {
    'use strict';

    const source = document.querySelector('template[data-inbox-reader]');
    if (!source || !window.HTMLDialogElement?.prototype.showModal || !window.fetch || !window.AbortController) return;

    const type = 'application/vnd.sitecritter.inbox-reader+json';
    const entries = [...source.closest('.site-inbox').querySelectorAll('[data-read-message]')].map(button => {
        const row = button.closest('li');
        const link = row.querySelector('a.message-card');
        const [id, revision] = button.dataset.readMessage.split(':');
        return {
            button, id, revision, url: link.href,
            name: link.querySelector('strong').textContent,
            time: link.querySelector('.site-inbox-recorded-time').textContent,
            preview: link.querySelector('.site-inbox-preview')?.textContent || link.querySelector('.site-inbox-source').textContent,
            checkbox: row.querySelector('input[name="selection[]"]'),
        };
    });
    const selected = new Set();

    function select(entry, checked) {
        if (checked) selected.add(entry);
        else selected.delete(entry);
        if (!entry.checkbox) {
            entry.button.classList.toggle('has-selection', checked);
            entry.button.querySelector('small').hidden = !checked;
        } else if (entry.checkbox.checked !== checked) {
            entry.checkbox.checked = checked;
            entry.checkbox.dispatchEvent(new Event('change', {bubbles: true}));
        }
    }

    function element(tag, text) {
        const node = document.createElement(tag);
        node.textContent = text;
        return node;
    }

    function valid(data, entry) {
        return data?.service === source.dataset.inboxReader && data.id === entry.id && data.revision === entry.revision
            && ((!('question' in data) && !('answer' in data))
                || (typeof data.question === 'string' && typeof data.answer === 'string'))
            && typeof data.reviewed === 'boolean' && typeof data.canReply === 'boolean'
            && ['body', 'name', 'received', 'page', 'email', 'phone', 'alert'].every(key => typeof data[key] === 'string');
    }

    function openReader(start) {
        if (source.parentElement.querySelector('.inbox-reader[open]')) return;
        const dialog = source.content.querySelector('dialog').cloneNode(true);
        const get = selector => dialog.querySelector(selector);
        const list = get('#reader-list');
        const pane = get('.reader-pane');
        const workspace = get('.reader-workspace');
        const confirmation = get('form');
        const status = get('.reader-status');
        const check = get('[data-select]');
        const confirm = get('[data-confirm]');
        const toggleList = get('[data-list]');
        const retry = get('[data-retry]');
        const refresh = get('[data-refresh-inbox]');
        const compact = window.matchMedia('(max-width: 47rem)');
        let current = start;
        let request;
        let loaded = false;
        let loading = false;

        const choices = entries.map((entry, index) => {
            if (entry.checkbox) select(entry, entry.checkbox.checked);
            const choice = document.createElement('button');
            choice.type = 'button';
            choice.append(element('strong', entry.name), element('span', entry.preview), element('small', '✓ Selected'));
            choice.addEventListener('click', () => {
                if (compact.matches) toggleList.focus();
                setList(false);
                read(index);
            });
            list.append(choice);
            return choice;
        });

        function updateSelection() {
            check.checked = selected.has(entries[current]);
            check.disabled = !loaded;
            confirm.disabled = loading || selected.size === 0;
            confirm.textContent = 'View selection (' + selected.size + ')';
            choices.forEach((choice, index) => {
                choice.querySelector('small').hidden = !selected.has(entries[index]);
            });
        }

        function setList(show, moveFocus = true) {
            const choosing = compact.matches && show;
            list.hidden = compact.matches && !choosing;
            pane.hidden = choosing;
            // Visibility belongs to this transition, not a separate CSS
            // breakpoint that could discard focus before resize runs.
            toggleList.hidden = !compact.matches;
            toggleList.setAttribute('aria-expanded', String(choosing));
            toggleList.textContent = choosing ? 'Message' : 'List';
            if (choosing && moveFocus) choices[current].focus();
        }

        function render(data, entry) {
            get('article h3').textContent = data.name;
            get('.reader-avatar').textContent = Array.from(data.name.trim())[0] || '•';
            get('[data-received]').textContent = data.received;
            get('[data-review]').textContent = data.reviewed ? 'Reviewed' : 'Needs review';
            get('[data-review]').classList.toggle('needs-review', !data.reviewed);
            get('[data-page]').textContent = data.page;
            if (data.answer) {
                get('[data-question]').textContent = data.question;
                get('[data-answer]').textContent = data.answer;
                get('[data-choice]').hidden = false;
            }
            get('[data-body]').textContent = data.body;
            get('[data-email]').textContent = data.email;
            get('[data-phone]').textContent = data.phone;
            get('[data-alert]').textContent = data.alert;
            const reply = get('[data-reply]');
            const separator = data.email.lastIndexOf('@');
            const canReply = data.canReply && separator > 0 && separator < data.email.length - 1;
            if (canReply) {
                reply.href = 'mailto:' + encodeURIComponent(data.email.slice(0, separator)) + '@'
                    + encodeURIComponent(data.email.slice(separator + 1));
            } else {
                reply.removeAttribute('href');
            }
            reply.hidden = !canReply;
            get('[data-detail]').href = entry.url;
            get('article').hidden = false;
            status.classList.add('visually-hidden');
            status.textContent = 'Message ' + (current + 1) + ' from ' + data.name;
            loaded = true;
        }

        async function read(index) {
            request?.abort();
            request = new AbortController();
            const active = request;
            const {signal} = active;
            current = index;
            const entry = entries[current];
            loaded = false;
            loading = true;
            updateSelection();
            // Drop the previous contact and body even when the next request fails.
            get('article').replaceWith(source.content.querySelector('article').cloneNode(true));
            retry.hidden = true;
            refresh.hidden = true;
            pane.scrollTop = 0;
            status.classList.remove('visually-hidden');
            status.textContent = 'Opening message…';
            get('[data-position]').textContent = (current + 1) + ' of ' + entries.length;
            for (const [button, boundary] of [[get('[data-previous]'), 0], [get('[data-next]'), entries.length - 1]]) {
                button.setAttribute('aria-disabled', String(current === boundary));
            }
            choices.forEach((choice, i) => {
                choice.tabIndex = i === current ? 0 : -1;
                if (i === current) choice.setAttribute('aria-current', 'true');
                else choice.removeAttribute('aria-current');
            });
            choices[current].scrollIntoView({block: 'nearest'});

            const timeout = window.setTimeout(() => active.abort('timeout'), 20000);
            try {
                const response = await fetch(entry.url, {
                    mode: 'same-origin', credentials: 'same-origin', cache: 'no-store', referrerPolicy: 'no-referrer',
                    redirect: 'error', signal, headers: {Accept: type, 'X-SiteCritter-Revision': entry.revision},
                });
                if (signal.aborted) return;
                if ([400, 403, 404, 409].includes(response.status)) {
                    select(entry, false);
                    status.textContent = 'This message changed or is no longer available here. Refresh the inbox to check for updates.';
                    refresh.textContent = selected.size ? 'Refresh inbox and clear selection' : 'Refresh inbox';
                    refresh.hidden = false;
                    return;
                }
                if (!response.ok || response.headers.get('content-type')?.split(';')[0] !== type) throw new Error();
                const data = await response.json();
                if (signal.aborted) return;
                if (!valid(data, entry)) throw new Error();
                render(data, entry);
            } catch {
                if (signal.aborted && signal.reason !== 'timeout') return;
                status.textContent = 'Couldn’t open this message. Check your connection or refresh the inbox.';
                retry.hidden = false;
            } finally {
                window.clearTimeout(timeout);
                if (request === active) {
                    loading = false;
                    updateSelection();
                }
            }
        }

        function back() {
            confirmation.hidden = true;
            confirmation.querySelector('ul').replaceChildren();
            workspace.hidden = false;
            updateSelection();
            (confirm.disabled ? get('[data-close]') : confirm).focus();
        }

        function showSelection() {
            const summary = confirmation.querySelector('ul');
            summary.replaceChildren();
            for (const entry of entries) {
                if (!selected.has(entry)) continue;
                const item = document.createElement('li');
                const identity = document.createElement('div');
                identity.append(element('strong', entry.name), element('span', entry.time));
                const field = document.createElement('input');
                field.type = 'hidden';
                field.name = 'selection[]';
                field.value = entry.button.dataset.readMessage;
                const remove = element('button', 'Remove');
                remove.type = 'button';
                remove.setAttribute('aria-label', 'Remove message ' + entry.id + ' from selection');
                remove.addEventListener('click', () => {
                    select(entry, false);
                    if (selected.size) showSelection();
                    else back();
                });
                item.append(identity, field, remove);
                summary.append(item);
            }
            workspace.hidden = true;
            confirmation.hidden = false;
            const heading = confirmation.querySelector('h3');
            heading.textContent = selected.size === 1 ? '1 message selected' : selected.size + ' messages selected';
            heading.focus();
        }

        function step(offset) {
            if (entries[current + offset]) {
                setList(false);
                read(current + offset);
            }
        }

        const resize = () => {
            const focused = document.activeElement;
            // Keep a message choice visible across a breakpoint without
            // selecting it or replacing the current receipt.
            setList(compact.matches && list.contains(focused), false);
            if (!compact.matches && focused === toggleList) choices[current].focus();
        };
        const close = () => dialog.close();
        get('[data-close]').addEventListener('click', close);
        get('[data-back]').addEventListener('click', back);
        get('[data-previous]').addEventListener('click', () => step(-1));
        get('[data-next]').addEventListener('click', () => step(1));
        toggleList.addEventListener('click', () => setList(list.hidden));
        list.addEventListener('keydown', event => {
            if (!['ArrowDown', 'ArrowUp', 'Home', 'End'].includes(event.key)) return;
            event.preventDefault();
            const index = choices.indexOf(event.target);
            const target = {Home: 0, End: choices.length - 1, ArrowDown: index + 1, ArrowUp: index - 1}[event.key];
            choices[target]?.focus();
        });
        retry.addEventListener('click', () => {
            pane.focus();
            read(current);
        });
        refresh.addEventListener('click', () => {
            for (const entry of selected) select(entry, false);
            window.location.reload();
        });
        check.addEventListener('change', () => {
            select(entries[current], check.checked);
            updateSelection();
        });
        confirm.addEventListener('click', showSelection);
        dialog.addEventListener('cancel', event => {
            if (!confirmation.hidden) {
                event.preventDefault();
                back();
            } else if (compact.matches && !list.hidden) {
                event.preventDefault();
                setList(false);
                toggleList.focus();
            }
        });
        dialog.addEventListener('close', () => {
            request?.abort();
            request = null;
            compact.removeEventListener('change', resize);
            window.removeEventListener('pagehide', close);
            dialog.remove();
            entries[start].button.focus({preventScroll: true});
        }, {once: true});

        source.after(dialog);
        try { dialog.showModal(); }
        catch {
            dialog.remove();
            location.assign(entries[start].url);
            return;
        }
        compact.addEventListener('change', resize);
        window.addEventListener('pagehide', close);
        setList(false);
        read(start);
    }

    entries.forEach(({button}, index) => {
        if (!entries[index].checkbox) {
            const picked = element('small', '✓ Selected');
            picked.hidden = true;
            button.append(picked);
        }
        button.addEventListener('click', () => openReader(index));
        button.hidden = false;
    });
})();
