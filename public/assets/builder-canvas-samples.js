import {sampleIndex} from './builder-canvas-sample-text.js?v=4';

export function connectStarterText(tools, catalog, publish) {
    const {dialog, form, payload, signal} = tools;
    const button = name => dialog.querySelector('[data-sample-open="' + name + '"]');
    const stage = button('stage');
    const settings = button('setup');
    const release = button('release');
    const title = dialog.querySelector('[data-sample-title]');
    const access = form.elements.namedItem('access_visibility');
    const samples = sampleIndex(catalog, JSON.parse(dialog.querySelector('[data-starter-samples]').textContent));
    const source = dialog.querySelector('[data-sample-dialog]');
    // The guided editor already has the owner's opening and contact details.
    // Invite them to check the remaining samples without interrupting editing.
    const invitation = form.dataset.preparedHomepage === 'true'
        ? dialog.querySelector('[data-sample-invitation]')?.content.firstElementChild.cloneNode(true) : null;
    if (invitation) {
        dialog.querySelector('[data-panel-body="content"]').prepend(invitation);
        invitation.querySelector('[data-sample-open]').addEventListener('click', open, {signal});
        invitation.querySelector('[data-sample-dismiss]').addEventListener('click', () => {
            invitation.remove();
            dialog.querySelector('[data-panel="content"]').focus();
        }, {signal});
        signal.addEventListener('abort', () => invitation.remove(), {once: true});
    }
    let checked = new Set();
    let snapshot, loading = false;

    function refresh() {
        if (snapshot !== payload.value) checked.clear();
        const blocks = access?.value === 'members' || !payload.value ? [] : JSON.parse(payload.value);
        const fields = samples.matches(blocks);
        const pending = fields.filter(field => !checked.has(field.id));
        const total = new Set(pending.map(field => field.index)).size;
        const matches = name => samples.titleMatches(blocks, form.elements.namedItem(name).value.trim());
        const setting = matches('title') ? 'title' : matches('seo_title') ? 'seo_title' : '';
        title.hidden = !setting;
        title.dataset.sampleTitle = setting;
        title.textContent = setting === 'seo_title' ? 'Check the starter search title in Page settings.'
            : 'Check the starter page title in Page settings.';
        stage.hidden = !total;
        stage.querySelector('span').textContent = total + (total === 1 ? ' block' : ' blocks');
        if (invitation) {
            invitation.hidden = !pending.length;
            invitation.querySelector('small').textContent = pending.length + (pending.length === 1 ? ' field in ' : ' fields in ')
                + total + (total === 1 ? ' block' : ' blocks');
        }
        settings.hidden = release.hidden = !fields.length;
        const prices = pending.filter(field => field.price).length;
        release.querySelector('small').textContent = prices ? prices + (prices === 1 ? ' sample price' : ' sample prices')
            : pending.length ? pending.length + (pending.length === 1 ? ' starter field' : ' starter fields')
                : 'Checked in this editor';
        return fields;
    }

    async function open(event) {
        const opener = event.currentTarget;
        if (loading || opener.hidden || dialog.querySelector('.sample-review[open]')) return;
        loading = true;
        opener.setAttribute('aria-busy', 'true');
        tools.prepare();
        let review;
        try {
            review = await import('./builder-canvas-sample-review.js?v=photo-stack-release-composed-20261230');
        } catch {
            if (signal.aborted) return;
            const message = document.createElement('span');
            message.setAttribute('role', 'alert');
            message.textContent = 'Text review could not load. Try again or use Block settings.';
            opener.after(message);
            opener.addEventListener('click', () => message.remove(), {once: true});
            return;
        } finally {
            loading = false;
            opener.removeAttribute('aria-busy');
        }
        const fields = refresh();
        if (signal.aborted || !fields.length || !opener.getClientRects().length
            || !opener.closest('dialog')?.matches(':modal')) return;
        const panel = source.content.firstElementChild.cloneNode(true);
        dialog.append(panel);
        review.openSampleReview(tools, {
            panel, opener, fields, kept: new Set(checked),
            finish(marks, blocks, index) {
                if (blocks) {
                    if (opener === release) release.closest('dialog').close();
                    tools.apply(blocks, index);
                }
                // Marks never enter page data, persistent storage or another editor.
                checked = marks;
                snapshot = payload.value;
                refresh();
                if (blocks && opener === release) publish();
                else if (!blocks && opener.closest('[hidden]')) dialog.querySelector('#visual-section')?.focus();
            },
        });
    }

    for (const opener of [stage, settings, release]) opener.addEventListener('click', open, {signal});
    form.addEventListener('builder:block-change', refresh, {signal});
    access?.addEventListener('change', refresh, {signal});
    refresh();
    return {refresh};
}
