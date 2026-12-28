<?php require __DIR__ . '/site-health-review-style.php'; ?>
<template id="launch-review-controls">
    <div class="health-copy">
        <button type="button" class="review-button">
            <svg aria-hidden="true" viewBox="0 0 24 24"><rect x="8" y="8" width="13" height="13" rx="2"/><path d="M15 5V3H3v12h2"/></svg>
            Copy summary
        </button>
        <span role="status"></span>
    </div>
    <div class="health-tools">
        <button type="button" class="review-button" aria-haspopup="dialog">
            <svg aria-hidden="true" viewBox="0 0 24 24"><path d="M4 6h2m4 0h10M4 12h2m4 0h10M4 18h2m4 0h5m3-3 3 3-3 3"/></svg>
            Walk through checks
        </button>
        <button type="button" class="review-button" aria-haspopup="dialog">View summary</button>
    </div>
    <dialog class="health-review" aria-labelledby="launch-review-name launch-review-site" aria-describedby="launch-review-note">
        <div class="review-top">
            <div>
                <strong id="launch-review-name">Launch review</strong>
                <span id="launch-review-site"></span>
            </div>
            <button type="button" class="review-button" aria-label="Close launch review">
                <svg aria-hidden="true" viewBox="0 0 24 24"><path d="m6 6 12 12M6 18 18 6"/></svg>
            </button>
        </div>
        <nav class="review-steps" aria-label="Launch review steps">
            <?php foreach ($healthChecks as $check): ?>
                <?php [$topic, $question, $tip] = match ($check['title']) {
                    'Domain and DNS' => ['Domain', 'Where does your domain point?',
                        'Your domain is your website address. DNS tells browsers where to find your site.'],
                    'HTTPS' => ['HTTPS', 'Can visitors connect securely?',
                        'Check that the certificate matches your address and hasn’t expired.'],
                    'Builder selection' => ['Pages', 'Which pages did you select?', $check['summary'] . ' in Builder.'],
                    'Publish state' => ['Publish', 'What’s your publishing status?', $check['summary'] . '.'],
                    'Website delivery' => ['Hosting', 'Can your site serve visitors?', $check['summary'] . '.'],
                    'Backup record and coverage' => ['Backup', 'What does your backup cover?',
                        'Look for a recent copy of the files and settings you would need to restore.'],
                    default => [$check['title'], $check['title'], $check['summary']],
                }; ?>
                <button type="button" data-question="<?= e($question) ?>" data-tip="<?= e($tip) ?>"><span><?= e($topic) ?></span></button>
            <?php endforeach; ?>
            <button type="button" data-question="What’s next?" data-tip="Review the next step, then copy a summary if you need a second opinion.">
                <svg aria-hidden="true" viewBox="0 0 24 24"><path d="M7 5H4v16h16V5h-3M8 11h8m-8 5h5"/><rect x="8" y="3" width="8" height="4" rx="1"/></svg>
                <span>Summary</span>
            </button>
        </nav>
        <div class="review-body">
            <div class="review-lead">
                <p id="launch-review-note"><span id="launch-review-position"></span> · Saved records only</p>
                <h2 tabindex="-1" autofocus aria-describedby="launch-review-note launch-review-tip"></h2>
                <p id="launch-review-tip"></p>
                <img src="/assets/scenes/sitecritter-workshop-red-v2-512.webp" width="512" height="341" alt="" loading="lazy" decoding="async">
            </div>
            <?php if ($deliveryHeld): ?>
                <p class="review-hold">Delivery is on hold. Wait for the hold to clear before sharing this site.</p>
            <?php endif; ?>
            <div class="review-record"></div>
            <div class="review-summary"></div>
        </div>
        <div class="review-controls">
            <button type="button" class="review-button">
                <svg aria-hidden="true" viewBox="0 0 24 24"><path d="M20 12H4m7-7-7 7 7 7"/></svg>
                <span></span>
            </button>
            <button type="button" class="review-button">
                <span></span>
                <svg aria-hidden="true" viewBox="0 0 24 24"><path d="M4 12h16m-7-7 7 7-7 7"/></svg>
            </button>
        </div>
    </dialog>
</template>
<script data-launch-review>
(() => {
    const panel = document.getElementById('site-health');
    const template = document.getElementById('launch-review-controls');
    const share = panel?.querySelector('.health-share-content');
    const text = share?.querySelector('#site-launch-share-text');
    if (!template?.content || !text?.readOnly) return;

    // The server supplies a separate, redacted handoff. Never copy the private record or link text.
    const summary = text.defaultValue;
    const copy = template.content.querySelector('.health-copy');
    const status = copy.querySelector('[role="status"]');
    const button = copy.querySelector('button');
    share.append(copy);
    share.querySelector('#site-launch-share-help').textContent = 'Review the text before sharing. It leaves out website addresses and private links.';
    // A clipboard prompt may outlive this visit to the summary.
    let visit = 0;
    const clearCopy = () => {
        visit++;
        status.textContent = '';
        button.removeAttribute('aria-busy');
    };
    const disclosure = share.closest('details');
    disclosure.addEventListener('toggle', () => {
        if (!disclosure.open && disclosure.contains(share)) clearCopy();
    });
    button.addEventListener('click', async () => {
        if (button.hasAttribute('aria-busy')) return;
        const started = visit;
        button.setAttribute('aria-busy', 'true');
        button.focus({preventScroll: true});
        status.textContent = '';
        try {
            await navigator.clipboard.writeText(summary);
            if (started === visit) status.textContent = 'Launch summary copied.';
        } catch {
            if (started !== visit) return;
            status.textContent = 'Use your device’s Copy command to copy the text.';
            if (document.activeElement !== button) return;
            text.value = summary;
            text.focus();
            text.select();
        } finally {
            if (started === visit) button.removeAttribute('aria-busy');
        }
    });

    const dialog = template.content.querySelector('dialog');
    const tools = template.content.querySelector('.health-tools');
    const list = panel.querySelector('.health-records');
    if (!dialog.showModal || !list) return;
    const records = [...list.children];
    const links = [...panel.querySelectorAll('.health-check-index a')];
    const steps = [...dialog.querySelectorAll('.review-steps button')];
    const last = records.length;
    if (!last || steps.length !== last + 1 || links.length !== last) return;

    // Native textarea focus can expose only the caret behind the sticky controls.
    // Scrolling the field respects the dialog's bottom scroll padding at large text sizes.
    text.addEventListener('focus', () => {
        if (dialog.open) text.scrollIntoView({block: 'nearest', behavior: 'instant'});
    });

    const [start, viewSummary] = tools.querySelectorAll('button');
    const [back, next] = dialog.querySelectorAll('.review-controls button');
    const heading = dialog.querySelector('h2');
    const record = dialog.querySelector('.review-record');
    const result = dialog.querySelector('.review-summary');
    const priority = panel.querySelector('.site-health-priority');
    const coverage = panel.querySelector('.site-health-coverage-notice');
    const drafts = panel.querySelector('.health-drafts');
    const selection = list.querySelector('[data-selected-pages]');
    const position = dialog.querySelector('#launch-review-position');
    const tip = dialog.querySelector('#launch-review-tip');
    const label = step => steps[step].querySelector('span').textContent;
    let current = 0;
    let openedAt;

    // Borrow the original nodes so all restrictions, warnings and destinations stay identical.
    // Placeholders also preserve the order of the owner's shortcuts and open disclosures.
    const slots = new Map();
    const borrow = (node, target) => {
        if (!node) return;
        const slot = document.createComment('launch review');
        node.replaceWith(slot);
        slots.set(node, slot);
        target.append(node);
    };
    const restore = () => {
        if (!slots.size) return;
        clearCopy();
        for (const [node, slot] of slots) slot.replaceWith(node);
        slots.clear();
        for (const item of records) item.hidden = false;
    };
    const close = () => {
        restore();
        dialog.close();
    };
    dialog.addEventListener('close', () => {
        if (!dialog.open) restore();
    });
    const show = step => {
        current = step;
        steps.forEach((item, i) => {
            if (step === i) item.setAttribute('aria-current', 'step');
            else item.removeAttribute('aria-current');
        });
        record.hidden = step === last;
        result.hidden = step !== last;
        records.forEach((item, i) => { item.hidden = i !== step; });
        heading.textContent = steps[step].dataset.question;
        tip.textContent = steps[step].dataset.tip;
        clearCopy();
        position.textContent = step === last ? 'Launch summary' : 'Check ' + (step + 1) + ' of ' + last;
        back.querySelector('span').textContent = step === 0 ? 'Overview' : 'Back';
        next.querySelector('span').textContent = step === last ? 'All checks' : 'Next: ' + label(step + 1);
        if (dialog.open) {
            dialog.scrollTop = 0;
            heading.focus();
        }
    };
    const open = step => {
        openedAt = location.hash;
        borrow(list, record);
        borrow(priority, result);
        borrow(coverage, result);
        if (selection) borrow(drafts, selection);
        borrow(share, result);
        show(step);
        try {
            dialog.showModal();
        } finally {
            if (!dialog.open) restore();
        }
    };

    dialog.querySelector('#launch-review-site').textContent = panel.querySelector('.health-site').textContent;
    steps.forEach((item, i) => {
        if (i < last) item.prepend(links[i].querySelector('svg').cloneNode(true));
        item.addEventListener('click', () => show(i));
    });
    start.addEventListener('click', () => open(0));
    viewSummary.addEventListener('click', () => open(last));
    back.addEventListener('click', () => current ? show(current - 1) : close());
    next.addEventListener('click', () => current < last ? show(current + 1) : close());
    dialog.querySelector('.review-top button').addEventListener('click', close);
    dialog.addEventListener('cancel', event => {
        event.preventDefault();
        close();
    });
    dialog.addEventListener('click', event => {
        const link = event.target.closest('a[href]');
        if (link && link.target !== '_blank' && !event.ctrlKey && !event.metaKey && !event.shiftKey) close();
    });
    window.addEventListener('hashchange', () => {
        // A shortcut's hashchange can arrive after the owner has opened a new review.
        if (!dialog.open || location.hash === openedAt) return;
        close();
        // Back/Forward may have targeted an inert or hidden record. Wait for
        // the service page to reveal its parent disclosures before focusing it.
        const target = document.querySelector('.site-service-overview :target');
        if (target) requestAnimationFrame(() => {
            if (dialog.open || !target.matches(':target')) return;
            target.focus({preventScroll: true});
            target.scrollIntoView({block: 'start', behavior: 'instant'});
        });
    });
    panel.append(dialog);
    panel.querySelector('.health-overview').append(tools);
})();
</script>
<?php require __DIR__ . '/site-health-phone.php'; ?>
