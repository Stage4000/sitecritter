(() => {
    'use strict';
    const form = document.querySelector('[data-store-product-form]');
    if (!form) return;
    const editor = form.closest('[data-store-draft]');
    if (!editor) return;
    if (form.dataset.inlineProduct !== 'true' || !(form instanceof HTMLFormElement) || !window.fetch || !window.AbortController
        || !window.FormData || !window.URLSearchParams || !window.BigInt || !window.crypto?.getRandomValues || !Object.fromEntries) return false;
    const fields = ['name','sku','description','price','available','image_asset_id','image_alt_text'];
    const controls = Object.fromEntries(fields.map(field => [field, form.elements.namedItem(field)]));
    const service = form.dataset.serviceId, product = form.dataset.productId, path = '/services/' + service + '/store/products/' + product;
    const revision = form.elements.namedItem('revision'), identity = form.elements.namedItem('draft_identity');
    const status = document.getElementById('store-save-status'), feedback = form.querySelector('[data-product-feedback]');
    const message = feedback?.querySelector('[data-product-message]'), recovery = feedback?.querySelector('[data-product-recovery]');
    const buttons = [...form.querySelectorAll('button[type=submit]')];
    const validRevision = value => typeof value === 'string' && /^[1-9][0-9]{0,18}$/.test(value);
    if (!/^[1-9][0-9]{0,18}$/.test(service) || !/^[1-9][0-9]{0,18}$/.test(product) || new URL(form.action).pathname !== path || new URL(form.action).origin !== window.location.origin
        || !revision || !validRevision(revision.value) || !identity || !/^[1-9][0-9]*(?::[1-9][0-9]*){4}$/.test(identity.value)
        || !status || !message || !recovery || new URL(recovery.href).pathname !== path || new URL(recovery.href).origin !== window.location.origin || !buttons.length || fields.some(field => !controls[field])) return false;
    const values = () => Object.fromEntries(fields.map(field => [field, controls[field].value]));
    const equal = (a,b) => fields.every(field => a[field] === b[field]);
    const defaults = field => {
        const control = controls[field];
        return control instanceof HTMLSelectElement ? ([...control.options].find(option => option.defaultSelected) || control.options[0])?.value ?? '' : control.defaultValue;
    };
    let saved = Object.fromEntries(fields.map(field => [field, defaults(field)]));
    let retained = editor.dataset.unsaved === 'true', paused = false, uncertain = false, pending = null, generation = 0, acknowledged = false;
    const dirty = () => retained || !equal(values(),saved);
    let feedbackValues;
    const notice = (text,kind='warning') => {
        feedbackValues = values();
        feedback.className = 'alert site-notice mt-3 site-notice--' + kind;
        feedback.setAttribute('role',kind === 'success' || kind === 'info' ? 'status' : 'alert');
        message.textContent = text; feedback.hidden = false;
    };
    const update = () => {
        for (const button of buttons) {
            button.disabled = paused;
            button.classList.toggle('disabled', Boolean(pending));
            if (pending) button.setAttribute('aria-disabled', 'true');
            else button.removeAttribute('aria-disabled');
        }
        form.setAttribute('aria-busy',pending ? 'true' : 'false');
        form.dataset.unsaved = dirty() || !!pending || uncertain ? 'true' : 'false';
        form.dataset.savePaused = paused ? 'true' : 'false';
        editor.dataset.unsaved = form.dataset.unsaved; editor.dataset.savePaused = form.dataset.savePaused;
        status.textContent = paused ? 'Saving is paused. Your edits stay on this page.' : pending ? 'Saving draft… You can keep typing.'
            : dirty() ? 'You have unsaved changes. Choose Save draft when ready.' : acknowledged ? 'Product draft saved.' : 'Showing your last saved product draft.';
        const guidance = form.querySelector('[data-product-loaded-guidance]');
        if (guidance) guidance.hidden = !(acknowledged || paused);
    };
    const pause = text => { paused = true; uncertain = true; recovery.hidden = false; notice(text); };
    const changed = () => {
        // A blur can send change for text already present when the response
        // arrived. Collapsing that notice on pointerdown moves Save under the
        // pointer, especially when scrolled to the bottom of a phone screen.
        if (!pending && !paused && !feedback.hidden && feedbackValues && !equal(feedbackValues, values())) {
            feedback.hidden = true;
        }
        update();
    };
    form.addEventListener('input',changed); form.addEventListener('change',changed);
    // Keep keyboard focus during acknowledgement but stop duplicate activation
    // before native validation can interrupt newer edits.
    for (const button of buttons) button.addEventListener('click', event => { if (pending || paused) event.preventDefault(); });
    const validValues = value => value && typeof value === 'object' && !Array.isArray(value)
        && Object.keys(value).length === fields.length && fields.every(field => typeof value[field] === 'string' && value[field].length <= 4000)
        && value.name !== '' && /^[A-Z0-9][A-Z0-9_-]*$/.test(value.sku) && /^(?:0|[1-9][0-9]{0,7})\.[0-9]{2}$/.test(value.price)
        && ['0','1'].includes(value.available) && /^(?:[1-9][0-9]{0,18})?$/.test(value.image_asset_id);
    form.addEventListener('submit',async event => {
        if (event.defaultPrevented) return;
        event.preventDefault();
        if (pending || paused || !form.reportValidity()) return;
        const id = [...crypto.getRandomValues(new Uint8Array(16))].map(byte => byte.toString(16).padStart(2,'0')).join('');
        const operation = {generation:++generation,controller:new AbortController(),revision:revision.value,identity:identity.value,values:values(),id};
        const body = new URLSearchParams(new FormData(form)); body.set('draft_request_id',id);
        for (const nativeNotice of form.parentElement.querySelectorAll('[data-product-native-notice]')) nativeNotice.hidden = true;
        pending = operation; recovery.hidden = true; notice('Saving your draft. Newer typing or photo choices will remain unsaved.','info'); update();
        const timer = setTimeout(() => operation.controller.abort(),30000);
        try {
            const response = await fetch(path,{method:'POST',credentials:'same-origin',redirect:'error',headers:{Accept:'application/json'},body,signal:operation.controller.signal});
            if (response.headers.get('content-type')?.split(';')[0].trim().toLowerCase() !== 'application/json') throw new Error('Unconfirmed response');
            const result = await response.json();
            if (operation.generation !== generation) return;
            if (result.request_id !== id || revision.value !== operation.revision || identity.value !== operation.identity) throw new Error('Unbound response');
            const receipt = result.receipt;
            if (response.status === 200 && result.ok === true && result.identity === operation.identity && receipt?.service_id === service && receipt.product_id === product
                && receipt.previous_revision === operation.revision && validRevision(receipt.revision) && BigInt(receipt.revision) === BigInt(operation.revision) + BigInt(1) && validValues(receipt.values)) {
                const newerPhoto = controls.image_asset_id.value !== operation.values.image_asset_id;
                for (const field of fields) if (!(field === 'image_alt_text' && newerPhoto) && controls[field].value === operation.values[field]) controls[field].value = receipt.values[field];
                saved = receipt.values; retained = false; revision.value = receipt.revision; acknowledged = true;
                const quote = editor.querySelector('[data-product-quote]'); if (quote) quote.hidden = saved.available !== '1';
                const image = form.querySelector('[data-product-photo-preview]'); if (image) image.alt = controls.image_alt_text.value;
                // The server can normalize fields without an input event. Let
                // the draft card read the reconciled controls, including newer edits.
                form.dispatchEvent(new Event('store:product-saved'));
                try { const current = new URL(window.location.href); if (current.pathname === path && current.searchParams.has('photo')) { current.searchParams.delete('photo'); window.history.replaceState(window.history.state,'',current.pathname + current.search + current.hash); } } catch {}
                notice(dirty() ? 'The submitted draft was saved. Your newer edits are still unsaved.' : 'Draft saved. Preview the saved draft in a new tab. Existing quotes, stock and public delivery have not changed.','success');
            } else if (response.status === 422 && result.ok === false && typeof result.errors?.draft === 'string' && result.errors.draft.length > 0 && result.errors.draft.length < 1000) {
                notice('The draft was not saved. ' + result.errors.draft + ' Correct your entries and choose Save draft again.','danger');
            } else if (response.status === 409 && result.ok === false) {
                pause('This product changed or its version could not be verified. Keep your edits and compare the latest saved draft before saving again.');
            } else throw new Error('Unconfirmed save');
        } catch {
            if (operation.generation !== generation) return;
            pause('Saving could not be confirmed or access changed. Keep this page open and compare the latest saved draft before saving again.');
        } finally {
            clearTimeout(timer);
            if (operation.generation === generation) {
                const focusRecovery = paused && buttons.includes(document.activeElement);
                pending = null; update();
                if (focusRecovery && (document.activeElement === document.body || buttons.includes(document.activeElement))) recovery.focus();
            }
        }
    });
    window.addEventListener('beforeunload',event => { if (!dirty() && !pending && !uncertain) return; event.preventDefault(); event.returnValue = ''; });
    window.addEventListener('pagehide',() => { ++generation; pending?.controller.abort(); });
    window.addEventListener('pageshow',event => {
        if (!event.persisted) return;
        ++generation; pending?.controller.abort(); pending = null;
        pause('This editor was restored from browser history. Keep your edits and compare the latest saved draft before saving again.'); update();
    });
    form.dataset.inlineActive = 'true'; update(); return true;
})();
