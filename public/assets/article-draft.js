(() => {
    'use strict';
    const editor = document.querySelector('[data-article-draft]');
    if (!editor) return;
    if (enhance(editor)) return;
    let changed = editor.dataset.unsaved === 'true';
    const savePaused = editor.dataset.savePaused === 'true';
    const status = document.getElementById('article-save-status');
    const controls = Array.from(editor.querySelectorAll('input, textarea, select'));
    const originalValues = controls.map(control => {
        if (control.tagName === 'SELECT') {
            const selected = Array.from(control.options).find(option => option.defaultSelected);
            return (selected || control.options[0])?.value ?? '';
        }
        return control.defaultValue;
    });
    const edited = () => {
        changed = true;
        if (!status) return;
        status.textContent = savePaused
            ? 'Your edits stay on this page while you check what was saved.'
            : 'You have unsaved changes. Choose Save draft when ready.';
    };
    editor.addEventListener('input', edited);
    editor.addEventListener('change', edited);
    if (!savePaused) editor.addEventListener('submit', event => {
        if (!event?.defaultPrevented) changed = false;
    });
    window.addEventListener('pageshow', () => {
        // History can restore field values without input/change events, including
        // a cached document whose submit handler previously released the guard.
        if (!changed && (editor.dataset.sectionChanges === 'true'
            || controls.some((control, index) => control.value !== originalValues[index]))) {
            changed = true;
            if (status) status.textContent = 'This page contains restored edits. Check the latest saved draft before saving again.';
        }
    });
    window.addEventListener('beforeunload', event => { if (!changed) return; event.preventDefault(); event.returnValue = ''; });

    function enhance(form) {
        if (form.dataset.inlineArticle !== 'true' || !(form instanceof HTMLFormElement) || !window.fetch || !window.AbortController
            || !window.FormData || !window.URLSearchParams || !window.BigInt || !window.crypto?.getRandomValues || !Object.fromEntries) return false;
        const fields = ['title','slug','summary','body','seo_title','seo_description','author_name','category','asset_id','alt_text'];
        const controls = Object.fromEntries(fields.map(field => [field, form.elements.namedItem(field)]));
        const service = form.dataset.serviceId, article = form.dataset.articleId, path = '/services/' + service + '/articles/' + article;
        const revision = form.elements.namedItem('revision'), identity = form.elements.namedItem('draft_identity');
        const status = document.getElementById('article-save-status'), feedback = form.querySelector('[data-article-feedback]');
        const message = feedback?.querySelector('[data-article-message]'), recovery = feedback?.querySelector('[data-article-recovery]');
        const buttons = [...form.querySelectorAll('button[type=submit]')];
        const primary = form.querySelector('.article-actions > button[type=submit]');
        const discard = form.querySelector('[data-article-discard]'), discardHelp = form.querySelector('[data-article-discard-help]');
        const copyLink = form.querySelector('[data-article-copy-link]');
        const validRevision = value => typeof value === 'string' && /^[1-9][0-9]{0,18}$/.test(value);
        if (!/^[1-9][0-9]{0,18}$/.test(service) || !/^[1-9][0-9]{0,18}$/.test(article) || form.getAttribute('action') !== path
            || !revision || !validRevision(revision.value) || !identity || !/^[1-9][0-9]*(?::[1-9][0-9]*){4}$/.test(identity.value)
            || !status || !message || recovery?.getAttribute('href') !== path || !primary || !buttons.includes(primary) || fields.some(field => !controls[field])) return false;
        const values = () => Object.fromEntries(fields.map(field => [field, controls[field].value]));
        const equal = (a,b) => fields.every(field => a[field] === b[field]);
        const defaults = field => {
            const control = controls[field];
            return control instanceof HTMLSelectElement ? ([...control.options].find(option => option.defaultSelected) || control.options[0])?.value ?? '' : control.defaultValue;
        };
        let saved = Object.fromEntries(fields.map(field => [field, defaults(field)]));
        let retained = form.dataset.unsaved === 'true', paused = false, uncertain = false, pending = null, generation = 0, acknowledged = false;
        // Native error responses contain submitted values as defaults, not a verified saved baseline.
        let savedTrusted = !retained, composing = false;
        const dirty = () => retained || !equal(values(),saved);
        const notice = (text,kind='warning') => {
            feedback.className = 'alert site-notice site-notice--' + kind;
            feedback.setAttribute('role',kind === 'success' || kind === 'info' ? 'status' : 'alert');
            message.textContent = text; feedback.hidden = false;
        };
        const update = () => {
            // Keep the visible Save action in the keyboard order while the
            // receipt is pending. Implicit and body-composition submits remain blocked.
            const moveToRecovery = paused && document.activeElement === primary;
            for (const button of buttons) button.disabled = paused || (!!pending && button !== primary);
            if (pending && !paused) primary.setAttribute('aria-disabled','true');
            else primary.removeAttribute('aria-disabled');
            if (moveToRecovery) recovery.focus();
            if (discard) {
                discard.hidden = !savedTrusted;
                discard.disabled = !savedTrusted || !dirty() || !!pending || paused || uncertain;
                if (discardHelp) discardHelp.hidden = !savedTrusted;
            }
            form.setAttribute('aria-busy',pending ? 'true' : 'false');
            form.dataset.unsaved = dirty() || !!pending || uncertain ? 'true' : 'false';
            form.dataset.savePaused = paused ? 'true' : 'false';
            status.textContent = paused ? 'Saving is paused. Your edits stay on this page.' : pending ? 'Saving draft… You can keep typing.'
                : dirty() ? 'You have unsaved changes. Choose Save draft when ready.' : acknowledged ? 'Draft saved. It is not published.' : 'Showing your last saved draft.';
            const guidance = form.querySelector('[data-article-loaded-guidance]');
            if (guidance) guidance.hidden = !(acknowledged || paused);
        };
        const pause = text => { paused = true; uncertain = true; recovery.hidden = false; notice(text); };
        // Blur/change can occur between pointerdown and pointerup on an action. Keep its layout stable.
        const changed = event => { if (event.type === 'input' && !pending && !paused && dirty()) feedback.hidden = true; update(); };
        form.addEventListener('input',changed); form.addEventListener('change',changed);
        discard?.addEventListener('click', () => {
            if (!savedTrusted || !dirty() || pending || paused || uncertain) return;
            if (!fields.every(field => !(controls[field] instanceof HTMLSelectElement)
                || [...controls[field].options].some(option => option.value === saved[field]))) {
                pause('The saved photo choice is no longer listed in this editor. Keep your edits and compare a fresh saved draft.'); update(); return;
            }
            if (!window.confirm('Discard unsaved edits and restore the last saved values confirmed in this tab? Nothing will be saved.')) return;
            // Do not reset the form: that would also reset a newer acknowledged revision or session token.
            for (const field of fields) controls[field].value = saved[field];
            retained = false;
            notice('Unsaved edits discarded. Showing the last saved values confirmed in this tab. Nothing was saved.', 'info');
            update(); controls.title.focus();
        });
        const validValues = value => value && typeof value === 'object' && !Array.isArray(value)
            && Object.keys(value).length === fields.length && fields.every(field => typeof value[field] === 'string' && value[field].length <= 50000)
            && value.title !== '' && /^[a-z0-9]+(?:-[a-z0-9]+)*$/.test(value.slug) && /^(?:[1-9][0-9]{0,18})?$/.test(value.asset_id);
        form.addEventListener('submit',async event => {
            if (event.defaultPrevented) return;
            if (event.submitter?.name === 'body_action') {
                if (pending || paused) event.preventDefault(); else composing = true;
                return;
            }
            event.preventDefault();
            if (pending || paused || !form.reportValidity()) return;
            const id = [...crypto.getRandomValues(new Uint8Array(16))].map(byte => byte.toString(16).padStart(2,'0')).join('');
            const operation = {generation:++generation,controller:new AbortController(),revision:revision.value,identity:identity.value,values:values(),id};
            const body = new URLSearchParams(new FormData(form)); body.set('draft_request_id',id);
            for (const nativeNotice of form.parentElement.querySelectorAll('[data-article-native-notice]')) nativeNotice.hidden = true;
            pending = operation; recovery.hidden = true; notice('Saving your draft. Newer typing or photo choices will remain unsaved.','info'); update();
            const timer = setTimeout(() => operation.controller.abort(),30000);
            try {
                const response = await fetch(path,{method:'POST',credentials:'same-origin',redirect:'error',headers:{Accept:'application/json'},body,signal:operation.controller.signal});
                if (response.headers.get('content-type')?.split(';')[0].trim().toLowerCase() !== 'application/json') throw new Error('Unconfirmed response');
                const result = await response.json();
                if (operation.generation !== generation) return;
                if (result.request_id !== id || revision.value !== operation.revision || identity.value !== operation.identity) throw new Error('Unbound response');
                const receipt = result.receipt;
                if (response.status === 200 && result.ok === true && result.identity === operation.identity && receipt?.service_id === service && receipt.article_id === article
                    && receipt.previous_revision === operation.revision && validRevision(receipt.revision) && BigInt(receipt.revision) === BigInt(operation.revision) + 1n && validValues(receipt.values)) {
                    for (const field of fields) if (controls[field].value === operation.values[field]) controls[field].value = receipt.values[field];
                    saved = receipt.values; savedTrusted = true; retained = false; revision.value = receipt.revision; acknowledged = true;
                    if (copyLink) copyLink.href = '/services/' + service + '/articles/new' + '?from_article=' + article + '&from_version=' + receipt.revision;
                    const topic = form.querySelector('[data-article-topic-preview]');
                    if (topic) { topic.hidden = !saved.category; topic.href = '/services/' + service + '/builder/blog-layout/preview?topic=' + encodeURIComponent(saved.category); }
                    notice(dirty() ? 'The submitted draft was saved. Your newer edits are still unsaved.' : 'Draft saved. Preview the saved draft in a new tab. Your public site and publication plans have not changed.','success');
                } else if (response.status === 422 && result.ok === false && typeof result.errors?.draft === 'string' && result.errors.draft.length > 0 && result.errors.draft.length < 1000) {
                    notice('The draft was not saved. ' + result.errors.draft + ' Correct your entries and choose Save draft again.','danger');
                } else if (response.status === 409 && result.ok === false) {
                    pause('This article changed or its version could not be verified. Keep your edits and compare the latest saved draft before saving again.');
                } else throw new Error('Unconfirmed save');
            } catch {
                if (operation.generation !== generation) return;
                pause('Saving could not be confirmed or access changed. Keep this page open and compare the latest saved draft before saving again.');
            } finally {
                clearTimeout(timer);
                if (operation.generation === generation) {
                    pending = null; update();
                }
            }
        });
        window.addEventListener('beforeunload',event => { if (composing || (!dirty() && !pending && !uncertain)) return; event.preventDefault(); event.returnValue = ''; });
        window.addEventListener('pagehide',() => { ++generation; pending?.controller.abort(); });
        window.addEventListener('pageshow',event => {
            composing = false;
            // A fresh history document can restore authored controls after scripts run.
            // Recompute against the current rendered baseline without changing the revision.
            if (!event.persisted) { update(); return; }
            ++generation; pending?.controller.abort(); pending = null;
            pause('This editor was restored from browser history. Keep your edits and compare the latest saved draft before saving again.'); update();
        });
        form.dataset.inlineActive = 'true'; update(); return true;
    }
})();
