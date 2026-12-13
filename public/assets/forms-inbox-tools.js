(() => {
    'use strict';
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
            dialog.addEventListener('close', () => trigger.focus());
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
