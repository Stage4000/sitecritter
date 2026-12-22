<button type="button" class="panel-find-trigger" hidden aria-haspopup="dialog" aria-label="Find a tool" aria-keyshortcuts="Control+k Meta+k">
    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-width="2" aria-hidden="true">
        <circle cx="10" cy="10" r="7"/><path d="m15.5 15.5 5 5"/>
    </svg>
    <span>Find a tool</span>
    <kbd aria-hidden="true">Ctrl K</kbd>
</button>
<template id="panel-finder-template">
    <dialog class="panel-finder" aria-label="Find a tool">
        <header>
            <label for="panel-tool-query">Find a tool</label>
            <button type="button" aria-label="Close tool finder">
                <svg width="18" height="18" viewBox="0 0 20 20" stroke="currentColor" stroke-linecap="round" stroke-width="2" aria-hidden="true">
                    <path d="m4 4 12 12M16 4 4 16"/>
                </svg>
            </button>
        </header>
        <input type="search" id="panel-tool-query" placeholder="What do you want to do?" autocomplete="off" autofocus aria-describedby="panel-find-help">
        <p id="panel-find-help">Use the arrow keys to move and Enter to open a tool. Esc closes the list.</p>
        <div class="panel-find-filters" role="group" aria-label="Search in" hidden></div>
        <div class="panel-find-results"></div>
        <p role="status"></p>
        <div class="panel-find-recovery" hidden>
            <button type="button" data-change-scope hidden></button>
            <button type="button" data-reset-find>Show all tools</button>
        </div>
        <div hidden>
            <span data-icon="overview"><?= $panelIcon('overview') ?></span>
            <span data-icon="content"><?= $panelIcon('records') ?></span>
            <span data-icon="hosting"><?= $panelIcon('domains') ?></span>
            <span data-icon="design"><?= $panelIcon('settings') ?></span>
        </div>
    </dialog>
</template>
<script>
(() => {
    if (typeof HTMLDialogElement === 'undefined' || !HTMLDialogElement.prototype.showModal) return;
    const trigger = document.querySelector('.panel-find-trigger');
    if (/Mac|iPhone|iPad/.test(navigator.platform)) trigger.querySelector('kbd').textContent = '⌘ K';
    trigger.hidden = false;

    // Match the language people use for a task, including alternate names
    // for the same menu item. Aliases never supply navigation destinations.
    const tasks = new Map([
        ['Account', 'profile change reset password login sign in security display name'],
        ['Plans', 'pricing compare hosting packages buy website'],
        ['Invoices', 'billing bill pay payments receipts'],
        ['Subscriptions', 'recurring renewals billing'],
        ['Dashboard', 'home overview'],
        ['Websites', 'sites hosting'],
        ['Saved pages', 'drafts unpublished changes versions'],
        ['Domains', 'domain names addresses'],
        ['Products', 'plans pricing catalog'],
        ['Customers', 'clients accounts'],
        ['Staff', 'team roles permissions'],
        ['Support inbox', 'help tickets support requests'],
        ['Jobs', 'background queue'],
        ['Audit', 'activity logs'],
        ['Platform settings', 'configuration'],
    ]);
    // The menu remains the only source of destinations. These hints and line
    // icons explain each website task even when two groups share a label.
    const websiteTools = new Map([
        ['Overview', ['Review this site and its services', 'summary settings', 'M3 3h5v5H3zM12 3h5v5h-5zM3 12h5v5H3zM12 12h5v5h-5z']],
        ['Switch website', ['Move to another site', 'change choose another site', 'M3 6h14l-3-3m3 3-3 3M17 14H3l3-3m-3 3 3 3']],
        ['Launch checklist', ['See what’s left before going live', 'readiness ready go live status checks', 'M6 3H4v14h12V3h-2M7 2h6v3H7zM7 11l2 2 4-5']],
        ['Statistics', ['See visits and popular pages', 'analytics traffic visits visitors visited reports views many popular', 'M3 17V9h3v8zM9 17V3h3v14zM15 17V6h3v11z']],
        ['Messages', ['Read replies from your contact forms', 'contact forms submissions enquiries inbox responses read', 'M3 4h14v10H9l-4 3v-3H3zM6 8h8m-8 3h5']],
        ['Articles', ['Write and edit blog posts', 'blog posts write edit add', 'M4 3h9v14H4zM7 6h3M7 9h3M7 12h2M16 4v10l1 2 1-2V4z']],
        ['Forum', ['Manage community discussions', 'discussions community topics', 'M2 3h12v9H7l-3 3v-3H2zM16 7h2v9h-2v2l-3-2H9']],
        ['Products', ['Manage items in this site’s store', 'store shop merchandise sell items add inventory', 'M4 7h12l1 10H3zM7 9V6a3 3 0 0 1 6 0v3']],
        ['Paid access', ['Manage offers for members', 'membership members offers', 'M3 8h14v9H3zM6 8V6a4 4 0 0 1 8 0v2M10 12v2']],
        ['Connect domain', ['Choose the main address for this site', 'change set primary domain address name', 'M8 6l2-2a4 4 0 1 1 6 6l-2 2M6 8l-2 2a4 4 0 1 0 6 6l2-2M7 13l6-6']],
        ['Domains', ['Check addresses linked to this site', 'domain names addresses', 'M17 10a7 7 0 1 1-14 0 7 7 0 0 1 14 0ZM3 10h14M10 3c4 4 4 10 0 14-4-4-4-10 0-14Z']],
        ['DNS records', ['Check where your domain points', 'nameservers domain verification points cname txt mx', 'M3 3h14v5H3zM3 12h14v5H3zM6 5.5h.1M6 14.5h.1M10 8v4']],
        ['HTTPS', ['Check your security certificate', 'ssl tls certificates secure', 'M10 2l7 3v5c0 4-4 7-7 8-3-1-7-4-7-8V5zM7 10l2 2 4-4']],
        ['Backups', ['Find saved copies and restore options', 'restore recovery recover copies', 'M3 9a7 7 0 1 1 1 5M3 5v4h4M10 6v5l3 1']],
        ['Business email', ['Find mailboxes linked to your site', 'mailboxes inboxes', 'M3 5h14v10H3zM3 5l7 6 7-6']],
        ['Edit website', ['Open Builder to design your pages', 'builder pages editor templates design blocks change text layout', 'M3 4h14v12H3zM3 8h14M8 8v8M6 6h.1']],
        ['Media', ['Add and manage photos and files', 'photos images pictures upload library files add', 'M3 3h14v14H3zM3 14l4-4 3 3 3-4 4 5M8 7a1 1 0 1 1-2 0 1 1 0 0 1 2 0']],
        ['Publish & redirects', ['Review changes and redirect old links', 'publish review website preview releases rollback redirects old links', 'M3 13v4h14v-4M10 13V3M5 8l5-5 5 5']],
        ['Email alerts', ['Choose who gets form notifications', 'notifications forms recipients', 'M4 14h12l-1-3V8a5 5 0 0 0-10 0v3zM8 17h4M10 2v1']],
    ]);
    function addWebsiteIcons() {
        const ns = 'http://www.w3.org/2000/svg';
        for (const link of document.querySelectorAll('main .site-navigation .site-link')) {
            const tool = websiteTools.get(link.textContent.trim());
            if (!tool || link.querySelector('svg')) continue;
            const icon = document.createElementNS(ns, 'svg');
            icon.setAttribute('viewBox', '0 0 20 20');
            icon.setAttribute('width', '18');
            icon.setAttribute('height', '18');
            icon.setAttribute('aria-hidden', 'true');
            icon.setAttribute('focusable', 'false');
            icon.classList.add('site-nav-icon', 'website-task-icon');
            const path = document.createElementNS(ns, 'path');
            path.setAttribute('d', tool[2]);
            icon.append(path);
            link.prepend(icon);
        }
    }
    document.addEventListener('DOMContentLoaded', addWebsiteIcons, {once: true});

    const normalize = text => text.toLowerCase().replace(/[-_?\s]+/g, ' ').trim();
    // Keep the original keyword search first. For a question, try its task
    // words only if the full search failed everywhere, including other scopes.
    const filler = new Set('a an the i my our on in to of for from can do where how what who is are see find website site'.split(' '));
    function rank(item, query, words) {
        if (!query) return 0;
        if (item.label === query) return 1;
        if (item.label.startsWith(query)) return 2;
        if (words.every(word => item.label.includes(word))) return 3;
        // "publish" must not match the Saved pages alias "unpublished".
        const inTask = word => item.task.some(term => term.startsWith(word));
        if (words.every(inTask)) return 4;
        return words.every(word => inTask(word) || item.terms.includes(word)) ? 5 : Infinity;
    }

    // Index the navigation rendered for this account, preserving each href,
    // fragment, and native link behavior (including unsaved-change guards).
    function openFinder() {
        if (document.querySelector('dialog[open]')) return;
        const dialog = document.getElementById('panel-finder-template').content.querySelector('dialog').cloneNode(true);
        const input = dialog.querySelector('input');
        const results = dialog.querySelector('.panel-find-results');
        const status = dialog.querySelector('[role=status]');
        const filters = dialog.querySelector('.panel-find-filters');
        const empty = dialog.querySelector('.panel-find-recovery');
        const changeScope = dialog.querySelector('[data-change-scope]');
        const reset = dialog.querySelector('[data-reset-find]');
        const seen = new Set();
        const groups = [];
        function addGroup(selector, name) {
            const list = document.createElement('section');
            const heading = document.createElement('h2');
            const items = [];
            heading.textContent = name;
            list.append(heading);
            for (const item of document.querySelectorAll(selector)) {
                const path = item.getAttribute('href');
                if (!path?.startsWith('/') || item.origin !== location.origin || seen.has(path)) continue;
                seen.add(path);
                const link = document.createElement('a');
                link.href = path;
                const label = item.textContent.trim();
                const section = item.closest('[data-site-navigation-group]');
                const tool = section && websiteTools.get(label);
                const group = section?.getAttribute('aria-label') || '';
                const icon = item.querySelector('.site-nav-icon') ||
                    dialog.querySelector('[data-icon="' + section?.dataset.siteNavigationGroup + '"] svg');
                if (icon) link.append(icon.cloneNode(true));
                const text = document.createElement('span');
                text.textContent = label;
                link.append(text);
                if (tool) {
                    const explanation = document.createElement('span');
                    explanation.className = 'panel-find-purpose';
                    explanation.id = 'panel-find-purpose-' + seen.size;
                    explanation.textContent = tool[0];
                    link.setAttribute('aria-label', label);
                    link.setAttribute('aria-describedby', explanation.id);
                    text.append(explanation);
                }
                const current = item.getAttribute('aria-current');
                if (current) link.setAttribute('aria-current', current);
                const hint = document.createElement('small');
                hint.setAttribute('aria-hidden', 'true');
                hint.textContent = current ? 'Current' : group;
                if (hint.textContent && hint.textContent !== label) link.append(hint);
                const aliases = tool?.[1] ?? tasks.get(label) ?? '';
                const task = normalize(label + ' ' + aliases).split(' ');
                items.push({link, label: normalize(label), task,
                    terms: normalize([group, item.pathname, item.hash].join(' '))});
            }
            if (items.length) groups.push({name, list, items});
        }
        addGroup('main .site-navigation-wide .site-link', 'This website');
        addGroup('[data-panel-menu] .nav-link', 'Workspace');

        let scope = '';
        let firstMatch;
        function search(query) {
            const words = query.split(' ');
            return groups.map(group => ({
                group,
                matches: group.items.map(item => ({link: item.link, rank: rank(item, query, words)}))
                    .filter(row => Number.isFinite(row.rank))
                    .sort((a, b) => a.rank - b.rank),
            })).filter(result => result.matches.length);
        }
        function refresh() {
            firstMatch?.removeAttribute('data-first-match');
            const query = normalize(input.value);
            let found = search(query);
            if (!found.length) {
                const task = query.split(' ').filter(word => !filler.has(word)).join(' ');
                if (task && task !== query) found = search(task);
            }
            const visible = [];
            let count = 0;
            for (const {group, matches} of found) {
                if (scope && group.name !== scope) continue;
                group.list.replaceChildren(group.list.firstElementChild, ...matches.map(row => row.link));
                visible.push({list: group.list, rank: matches[0].rank});
                count += matches.length;
            }
            // Visual order, arrow-key order and the result opened by Enter agree.
            visible.sort((a, b) => a.rank - b.rank);
            results.replaceChildren(...visible.map(group => group.list));
            firstMatch = query ? results.querySelector('a') : null;
            firstMatch?.setAttribute('data-first-match', '');
            const elsewhere = count === 0 && found[0];
            empty.hidden = count > 0;
            changeScope.hidden = !elsewhere;
            if (elsewhere) {
                const total = elsewhere.matches.length;
                changeScope.value = elsewhere.group.name;
                changeScope.textContent = 'Show ' + total + (total === 1 ? ' match' : ' matches') + ' in “' + changeScope.value + '”';
            }
            status.textContent = count ? (count === 1 ? '1 tool' : count + ' tools') :
                elsewhere ? 'No matching tools in “' + scope + '”.' : 'No matching tools. Try a different name.';
            results.scrollTop = 0;
        }

        function limitTo(name) {
            scope = name;
            for (const button of filters.children) {
                button.setAttribute('aria-pressed', String(button.value === scope));
            }
            refresh();
            input.focus();
        }
        if (groups.length > 1) {
            for (const name of ['', ...groups.map(group => group.name)]) {
                const button = document.createElement('button');
                button.type = 'button';
                button.value = name;
                button.textContent = name || 'All';
                button.setAttribute('aria-pressed', String(!name));
                button.addEventListener('click', () => limitTo(name));
                filters.append(button);
            }
            filters.hidden = false;
        }
        changeScope.addEventListener('click', () => limitTo(changeScope.value));
        reset.addEventListener('click', () => {
            input.value = '';
            limitTo('');
        });
        input.addEventListener('input', refresh);
        dialog.addEventListener('keydown', event => {
            if (event.isComposing || event.altKey || event.ctrlKey || event.metaKey || event.shiftKey) return;
            // Chromium otherwise clears a populated search before closing the dialog.
            if (event.key === 'Escape') {
                event.preventDefault();
                dialog.close();
                return;
            }
            const fromSearch = event.target === input;
            if (!fromSearch && !results.contains(event.target)) return;
            if (fromSearch && event.key === 'Enter') {
                event.preventDefault();
                firstMatch?.click();
                return;
            }
            if (event.key !== 'ArrowDown' && event.key !== 'ArrowUp') return;
            event.preventDefault();
            const targets = [input, ...results.querySelectorAll('a:not([hidden])')];
            const step = event.key === 'ArrowDown' ? 1 : -1;
            targets[(targets.indexOf(event.target) + step + targets.length) % targets.length].focus();
        });
        results.addEventListener('click', event => {
            if (event.target.closest('a')) dialog.close();
        });
        dialog.querySelector('header button').addEventListener('click', () => dialog.close());
        dialog.addEventListener('close', () => dialog.remove(), {once:true});
        refresh();
        document.body.append(dialog);
        dialog.showModal();
    }

    trigger.addEventListener('click', openFinder);
    document.addEventListener('keydown', event => {
        if (event.defaultPrevented || event.repeat || event.isComposing || event.altKey || event.shiftKey ||
            !(event.ctrlKey || event.metaKey) || event.key.toLowerCase() !== 'k' || !(event.target instanceof Element) ||
            event.target.isContentEditable || event.target.closest('input, textarea, select, [role="textbox"], dialog')) return;
        event.preventDefault();
        openFinder();
    });
})();
</script>
