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
        <input type="search" id="panel-tool-query" placeholder="Search tools" autocomplete="off" autofocus aria-describedby="panel-find-help">
        <p id="panel-find-help">Use the arrow keys to move and Enter to open a tool. Esc closes the list.</p>
        <div class="panel-find-filters" role="group" aria-label="Search in" hidden></div>
        <div class="panel-find-results"></div>
        <p role="status"></p>
        <button type="button" data-reset-find hidden>Show all tools</button>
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
        ['Connect domain', 'change primary domain address'],
        ['Business email', 'mailboxes inboxes'],
        ['DNS records', 'nameservers domain verification'],
        ['HTTPS', 'ssl tls certificates'],
        ['Backups', 'restore recovery'],
        ['Launch checklist', 'readiness go live status'],
        ['Edit website', 'builder pages editor templates design blocks'],
        ['Media', 'photos images pictures upload library files'],
        ['Publish & redirects', 'publish review website preview releases rollback redirects'],
        ['Messages', 'contact forms submissions enquiries inbox'],
        ['Email alerts', 'notifications'],
        ['Articles', 'blog posts'],
        ['Paid access', 'membership members'],
        ['Forum', 'discussions community'],
        ['Statistics', 'analytics traffic visits visitors reports'],
        ['Customers', 'clients accounts'],
        ['Staff', 'team roles permissions'],
        ['Support inbox', 'help tickets support requests'],
        ['Jobs', 'background queue'],
        ['Audit', 'activity logs'],
        ['Platform settings', 'configuration'],
    ]);
    const normalize = text => text.toLowerCase().trim().replace(/[-_\s]+/g, ' ').trim();
    function rank(item, query, words) {
        if (!query) return 0;
        if (item.label === query) return 1;
        if (item.label.startsWith(query)) return 2;
        if (words.every(word => item.label.includes(word))) return 3;
        if (!words.every(word => item.terms.includes(word))) return Infinity;
        return words.every(word => item.task.includes(word)) ? 4 : 5;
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
                const group = section?.getAttribute('aria-label') || '';
                const icon = item.querySelector('.site-nav-icon') ||
                    dialog.querySelector('[data-icon="' + section?.dataset.siteNavigationGroup + '"] svg');
                if (icon) link.append(icon.cloneNode(true));
                const text = document.createElement('span');
                text.textContent = label;
                link.append(text);
                const current = item.getAttribute('aria-current');
                if (current) link.setAttribute('aria-current', current);
                const hint = document.createElement('small');
                hint.setAttribute('aria-hidden', 'true');
                hint.textContent = current ? 'Current' : group;
                if (hint.textContent && hint.textContent !== label) link.append(hint);
                const aliases = label === 'Products'
                    ? (section ? 'store shop merchandise' : 'plans pricing catalog')
                    : tasks.get(label) || '';
                const task = normalize(label + ' ' + aliases);
                items.push({link, label: normalize(label), task,
                    terms: normalize([task, group, item.pathname, item.hash].join(' '))});
            }
            if (items.length) groups.push({name, list, items});
        }
        addGroup('main .site-navigation-wide .site-link', 'This website');
        addGroup('[data-panel-menu] .nav-link', 'Workspace');

        let scope = '';
        let firstMatch;
        function refresh() {
            firstMatch?.removeAttribute('data-first-match');
            const query = normalize(input.value);
            const words = query.split(' ');
            const visible = [];
            let count = 0;
            for (const group of groups) {
                if (scope && group.name !== scope) continue;
                const matches = group.items.map(item => ({link: item.link, rank: rank(item, query, words)}))
                    .filter(row => Number.isFinite(row.rank))
                    .sort((a, b) => a.rank - b.rank);
                if (!matches.length) continue;
                group.list.replaceChildren(group.list.firstElementChild, ...matches.map(row => row.link));
                visible.push({list: group.list, rank: matches[0].rank});
                count += matches.length;
            }
            // Visual order, arrow-key order and the result opened by Enter agree.
            visible.sort((a, b) => a.rank - b.rank);
            results.replaceChildren(...visible.map(group => group.list));
            firstMatch = query ? results.querySelector('a') : null;
            firstMatch?.setAttribute('data-first-match', '');
            status.textContent = count === 0 ? 'No matching tools. Try a different name.' :
                count === 1 ? '1 tool' : count + ' tools';
            reset.hidden = count > 0;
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
