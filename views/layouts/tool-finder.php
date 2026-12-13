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
        <input type="search" id="panel-tool-query" placeholder="Search your menus" autocomplete="off" autofocus aria-describedby="panel-find-help">
        <p id="panel-find-help">Use the arrow keys to move and Enter to open a tool. Esc closes the list.</p>
        <div class="panel-find-results"></div>
        <p role="status"></p>
    </dialog>
</template>
<script>
(() => {
    if (typeof HTMLDialogElement === 'undefined' || !HTMLDialogElement.prototype.showModal) return;
    const trigger = document.querySelector('.panel-find-trigger');
    if (/Mac|iPhone|iPad/.test(navigator.platform)) trigger.querySelector('kbd').textContent = '⌘ K';
    trigger.hidden = false;

    // Only index navigation already rendered for this account and website.
    // Keep the original hrefs so normal history and unsaved-change guards apply.
    function openFinder() {
        if (document.querySelector('dialog[open]')) return;
        const dialog = document.getElementById('panel-finder-template').content.querySelector('dialog').cloneNode(true);
        const input = dialog.querySelector('input');
        const results = dialog.querySelector('.panel-find-results');
        const status = dialog.querySelector('[role=status]');
        const links = new Map();
        const normalize = text => text.toLowerCase().trim().replace(/[-_]+/g, ' ');
        function addGroup(selector, name) {
            const list = document.createElement('section');
            const heading = document.createElement('h2');
            heading.textContent = name;
            list.append(heading);
            for (const item of document.querySelectorAll(selector)) {
                const path = item.getAttribute('href');
                if (!path?.startsWith('/') || item.origin !== location.origin || links.has(path)) continue;
                const link = document.createElement('a');
                link.href = path;
                const label = item.textContent.trim();
                const text = document.createElement('span');
                text.textContent = label;
                link.append(text);
                const group = item.closest('[data-site-navigation-group]')?.getAttribute('aria-label') || '';
                const current = item.getAttribute('aria-current');
                if (current) link.setAttribute('aria-current', current);
                const hint = document.createElement('small');
                hint.setAttribute('aria-hidden', 'true');
                hint.textContent = current ? 'Current' : group;
                if (hint.textContent && hint.textContent !== label) link.append(hint);
                links.set(path, {link, terms: normalize([label, group, item.pathname, item.hash].join(' '))});
                list.append(link);
            }
            if (list.childElementCount > 1) results.append(list);
        }
        addGroup('main .site-navigation-wide .site-link', 'This website');
        addGroup('[data-panel-menu] .nav-link', 'Workspace');

        let firstMatch;
        function refresh() {
            firstMatch?.removeAttribute('data-first-match');
            const query = normalize(input.value).split(/\s+/);
            let count = 0;
            for (const {link, terms} of links.values()) {
                link.hidden = !query.every(word => terms.includes(word));
                if (!link.hidden) count++;
            }
            for (const section of results.children) section.hidden = !section.querySelector('a:not([hidden])');
            firstMatch = input.value.trim() ? results.querySelector('a:not([hidden])') : null;
            firstMatch?.setAttribute('data-first-match','');
            status.textContent = count === 0 ? 'No matching tools. Try a different name.' :
                count === 1 ? '1 tool' : count + ' tools';
            results.scrollTop = 0;
        }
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
        dialog.querySelector('button').addEventListener('click', () => dialog.close());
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
