(() => {
    const workspace = document.querySelector('[data-admin-catalog]');
    if (!workspace) return;
    const reveal = (target, focus = false) => {
        if (!target || !workspace.contains(target)) return;
        let details = target.closest('details');
        while (details && workspace.contains(details)) {
            details.open = true;
            details = details.parentElement?.closest('details');
        }
        if (focus && target.hasAttribute('tabindex')) target.focus({preventScroll: true});
    };
    const fragmentTarget = fragment => {
        try { return document.getElementById(decodeURIComponent(fragment.slice(1))); }
        catch { return null; }
    };
    const revealFragment = () => reveal(fragmentTarget(location.hash), true);
    workspace.addEventListener('click', event => {
        const link = event.target.closest?.('a[href^="#"]');
        if (link && workspace.contains(link)) reveal(fragmentTarget(link.getAttribute('href')), true);
    });
    workspace.addEventListener('invalid', event => reveal(event.target), true);
    window.addEventListener('hashchange', revealFragment);
    revealFragment();

    const snapshot = container => JSON.stringify([...container.querySelectorAll('input, select, textarea')]
        .filter(control => control.type !== 'hidden' && control.type !== 'password')
        .map(control => [control.name, control.type, ['checkbox', 'radio'].includes(control.type) ? control.checked : control.value]));
    const states = [...workspace.querySelectorAll('[data-catalog-draft]')].map(container => ({
        container, original: snapshot(container), rejected: container.dataset.catalogRejected === 'true',
    }));
    const dirty = state => state.rejected || snapshot(state.container) !== state.original;
    let allowLeave = false;
    workspace.addEventListener('submit', event => {
        const state = states.find(state => state.container === event.target);
        if (!state || event.defaultPrevented) return;
        if (states.some(other => other !== state && dirty(other))
            && !window.confirm('Another form on this page has unsaved edits. Save this form and leave those other edits?')) {
            event.preventDefault();
            return;
        }
        // Native validation has already succeeded. A later canceled submit must keep protection armed.
        allowLeave = true;
        queueMicrotask(() => { if (event.defaultPrevented) allowLeave = false; });
    });
    window.addEventListener('beforeunload', event => {
        if (!allowLeave && states.some(dirty)) {
            event.preventDefault();
            event.returnValue = '';
        }
    });
    window.addEventListener('pageshow', () => { allowLeave = false; });
})();
