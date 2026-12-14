// Directory searches can contain a customer's name. Keep them in the
// original history entry, out of service URLs, referrers and web storage.
(() => {
    'use strict';

    const rowLink = /^service-(details|setup|readiness|invoices|customer)-([1-9][0-9]{0,18})$/;
    const directory = document.querySelector('.service-directory');
    if (directory) {
        directory.addEventListener('click', event => {
            if (event.defaultPrevented || event.button !== 0 || event.ctrlKey || event.metaKey ||
                event.shiftKey || event.altKey) return;
            const link = event.target.closest('.service-records a[id]');
            if (link && rowLink.test(link.id)) {
                history.replaceState(history.state, '', '#' + link.id);
                if (window.navigation?.currentEntry) {
                    navigation.updateCurrentEntry({state: {...navigation.currentEntry.getState(), serviceReview: link.id}});
                }
            }
        });

        function restore() {
            const id = location.hash.slice(1);
            const missing = directory.querySelector('.service-missing');
            missing.hidden = true;
            const match = id.match(rowLink);
            if (!match) return;
            // History restoration can revive edits which never produced the results.
            directory.querySelector('form[role="search"]').reset();
            // If the action changed, return to this record's details, never a different action.
            const link = document.getElementById(id) || document.getElementById('service-details-' + match[2]);
            if (link && directory.contains(link)) {
                link.focus({preventScroll: true});
                link.scrollIntoView({block: 'center', behavior: 'instant'});
            } else if (!directory.querySelector('[role="alert"]')) {
                missing.hidden = false;
                missing.querySelector('a').focus();
            }
        }

        window.addEventListener('pageshow', restore);
        window.addEventListener('hashchange', restore);
        return;
    }

    const detail = document.querySelector('[data-service-record]');
    // Referrer-Policy hides previous URLs. Return only to the exact directory
    // history entry marked by this service's link, never an arbitrary URL.
    // New tabs and browsers without Navigation API keep the plain directory link.
    if (!detail || !window.navigation?.currentEntry) return;
    const entries = navigation.entries();
    const source = entries.slice(0, navigation.currentEntry.index).reverse().find(entry => !entry.sameDocument);
    const marker = source?.getState()?.serviceReview;
    const match = typeof marker === 'string' && marker.match(rowLink);
    if (!match || !['details', 'setup', 'readiness'].includes(match[1]) || match[2] !== detail.dataset.serviceRecord) return;

    for (const link of detail.querySelectorAll('[data-service-back]')) {
        const button = document.createElement('button');
        button.type = 'button';
        button.className = link.className;
        button.dataset.serviceBack = '';
        button.textContent = 'Back to results';
        button.addEventListener('click', () => {
            navigation.traverseTo(source.key).committed.catch(() => button.replaceWith(link));
        });
        link.replaceWith(button);
    }
})();
