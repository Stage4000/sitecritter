import {addressConflict, suggestPageAddress} from './builder-page-address.js?v=1';

const form = document.querySelector('#builder-editor-form');
const template = form?.querySelector('[data-canvas-dialog]');

// A successful inline save changes which revision the owner has seen.
// Update both the open drawer and future instances created from the template.
form?.addEventListener('builder:draft-saved', () => {
    const revision = form.elements.namedItem('access_revision')?.value;
    const restricted = form.elements.namedItem('access_visibility')?.value === 'members';
    for (const scope of [template?.content, document]) {
        const link = scope?.querySelector('#visual-pages [data-current-page] + [data-copy-saved-page]');
        if (!link) continue;
        link.hidden = restricted || !/^[1-9]\d*$/.test(revision || '');
        if (!link.hidden) {
            // A template's inert document has no usable URL of its own.
            const url = new URL(link.getAttribute('href'), document.baseURI);
            url.searchParams.set('copy_revision', revision);
            link.setAttribute('href', url.pathname + url.search + url.hash);
        }
    }
});

const retry = document.querySelector('[data-retry-address]');
const addressField = form?.elements.namedItem('slug');
if (retry && addressField && !addressField.readOnly) {
    retry.hidden = false;
    retry.addEventListener('click', () => {
        addressField.value = retry.dataset.retryAddress;
        addressField.focus();
        addressField.dispatchEvent(new Event('input', {bubbles: true}));
    });
    addressField.addEventListener('input', () => {
        retry.hidden = addressField.value === retry.dataset.retryAddress;
    });
}

const guide = document.querySelector('[data-builder-copy-guide]');
if (form) {
    const title = form.elements.namedItem('title');
    const slug = form.elements.namedItem('slug');
    const suggestion = form.querySelector('[data-copy-address]');
    const warning = form.querySelector('[data-address-warning]');
    const rows = template?.content.querySelectorAll('.visual-page-list a small') || [];
    const taken = new Set(Array.from(rows, node => node.textContent.trim().toLowerCase()));
    function refreshAddress() {
        const conflict = addressConflict(slug.value, taken);
        const hint = conflict ? 'Another page already uses ' + conflict.path + '. Choose a different address.' : '';
        if (warning.textContent !== hint) warning.textContent = hint;
        const renamed = guide && title.value !== title.defaultValue;
        const address = conflict?.alternative || (renamed ? suggestPageAddress(title.value, taken) : '');
        suggestion.hidden = !address || address === slug.value.trim() || form.elements.namedItem('is_homepage').checked;
        suggestion.dataset.copyAddress = address;
        suggestion.textContent = 'Use ' + address;
    }
    if (title && slug && suggestion && warning && rows.length) {
        for (const field of [title, slug, form.elements.namedItem('is_homepage')]) {
            field.addEventListener('input', refreshAddress);
            field.addEventListener('change', refreshAddress);
        }
        suggestion.addEventListener('click', () => {
            slug.value = suggestion.dataset.copyAddress;
            slug.focus();
            slug.dispatchEvent(new Event('input', {bubbles: true}));
        });
        refreshAddress();
    }

    const content = guide?.querySelector('[data-copy-content]');
    const editor = document.querySelector('[data-builder-content-link]');
    if (editor && content) {
        content.href = editor.href;
        if (editor.hasAttribute('aria-haspopup')) content.setAttribute('aria-haspopup', 'dialog');
        content.addEventListener('click', event => {
            if (event.metaKey || event.ctrlKey || event.altKey || event.shiftKey) return;
            event.preventDefault();
            editor.click();
        });
    }
}
