(() => {
    'use strict';
    const batch = document.querySelector('.site-messages [data-message-batch]');
    const selection = batch?.querySelector('[data-message-page-selection]');
    const selectPage = selection?.querySelector('[data-select-page]');
    const count = selection?.querySelector('[data-message-selection-count]');
    const rows = batch ? [...batch.querySelectorAll('input[name="selection[]"]')] : [];
    if (selection && selectPage && count && rows.length) {
        const actions = [...batch.querySelectorAll('[data-message-batch-action]')];
        const sync = () => {
            const selected = rows.filter(row => row.checked).length;
            selectPage.checked = selected === rows.length;
            selectPage.indeterminate = selected > 0 && selected < rows.length;
            count.textContent = `${selected} of ${rows.length} selected on this page.`;
            for (const action of actions) action.disabled = selected === 0;
        };
        selectPage.addEventListener('change', () => {
            for (const row of rows) row.checked = selectPage.checked;
            sync();
        });
        for (const row of rows) row.addEventListener('change', sync);
        window.addEventListener('pageshow', sync);
        selection.hidden = false;
        sync();
    }
    const tools = document.querySelector('.site-messages .site-module-tools');
    const trigger = tools?.querySelector(':scope > summary');
    const content = tools?.querySelector(':scope > div');
    if (!tools || !trigger || !content || typeof HTMLDialogElement === 'undefined') return;

    let dialog;
    trigger.addEventListener('click', event => {
        // Preserve the native disclosure if the browser restored its open state.
        if (tools.open) return;
        if (!dialog) {
            dialog = document.createElement('dialog');
            dialog.className = 'site-message-tools-dialog';
            dialog.setAttribute('aria-labelledby', 'site-message-tools-title');
            const header = document.createElement('div');
            header.className = 'site-message-tools-dialog-header';
            const title = document.createElement('h2');
            title.id = 'site-message-tools-title';
            title.textContent = 'Message tools';
            const close = document.createElement('button');
            close.type = 'button';
            close.className = 'btn btn-outline-secondary';
            close.textContent = 'Close';
            close.addEventListener('click', () => dialog.close());
            content.classList.add('site-message-tools-dialog-content');
            header.append(title, close);
            dialog.append(header, content);
            tools.after(dialog);
            dialog.addEventListener('close', ({currentTarget: closed}) => {
                // Native close normally restores the trigger before this event.
                // Recover only lost focus, not a newer keyboard destination.
                if (!closed.open && (document.activeElement === document.body
                    || closed.contains(document.activeElement))) trigger.focus({preventScroll:true});
            });
        }
        try { dialog.showModal(); }
        catch (_) {
            content.classList.remove('site-message-tools-dialog-content');
            tools.append(content);
            dialog.remove();
            dialog = null;
            return;
        }
        event.preventDefault();
        dialog.querySelector('.site-message-tools-dialog-content a, .site-message-tools-dialog-content button')?.focus();
    });
})();
