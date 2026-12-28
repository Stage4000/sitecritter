<?php
// Keep the manual checklist and existing visit link usable without scripting.
if (!$canCheckConnection || $savedPublicAddress === null || $savedAddressBlocked) {
    return;
}
?>
<template id="launch-phone-controls">
    <button type="button" class="review-button" aria-haspopup="dialog" aria-controls="launch-phone">
        <svg aria-hidden="true" viewBox="0 0 24 24"><rect x="5" y="2" width="14" height="20" rx="3"/><path d="M10 18h4M10 5h4"/></svg>
        Test on phone
    </button>
    <dialog id="launch-phone" class="health-phone" aria-labelledby="phone-heading"
        data-service="<?= (int) $service['id'] ?>" data-domain="<?= (int) $healthPolicy->connectionTarget($service)['domainId'] ?>"
        data-website="<?= (int) ($service['website']['id'] ?? 0) ?>">
        <div class="phone-heading">
            <svg aria-hidden="true" viewBox="0 0 24 24">
                <path d="M8 3H5a2 2 0 0 0-2 2v3M16 3h3a2 2 0 0 1 2 2v3M3 16v3a2 2 0 0 0 2 2h3m8 0h3a2 2 0 0 0 2-2v-3"/>
                <rect x="8" y="6" width="8" height="12" rx="1.5"/><path d="M6 12h12"/>
            </svg>
            <h2 id="phone-heading">Test on your phone</h2>
            <button type="button" class="review-button" aria-label="Close phone check" autofocus>
                <svg aria-hidden="true" viewBox="0 0 24 24"><path d="m6 6 12 12M6 18 18 6"/></svg>
            </button>
        </div>
        <div class="phone-body">
            <p class="phone-notice" role="status"></p>
            <div class="phone-retry" hidden>
                <button type="button" class="review-button">Try again</button>
                <a href="<?= e($connectionUrl) ?>">Review connection</a>
            </div>
            <div class="phone-ready" hidden>
                <div class="phone-destination">
                    <div class="phone-details">
                        <h3>Open the public site</h3>
                        <p class="phone-instructions"></p>
                        <a class="phone-address" target="_blank" rel="noopener noreferrer"></a>
                        <div class="phone-actions">
                            <button type="button" class="review-button">
                                <svg aria-hidden="true" viewBox="0 0 24 24"><rect x="8" y="8" width="13" height="13" rx="2"/><path d="M15 5V3H3v12h2"/></svg>
                                Copy address
                            </button>
                            <button type="button" class="review-button phone-toggle" aria-controls="phone-qr" aria-expanded="false" hidden>Show QR code</button>
                        </div>
                        <span role="status"></span>
                    </div>
                    <div class="phone-scan" id="phone-qr" hidden>
                        <canvas role="img" aria-label="QR code for the public address shown here"></canvas>
                    </div>
                </div>
                <p class="phone-safety">Check the address before opening. Stop if the browser shows a security warning.</p>
                <fieldset class="phone-tasks">
                    <legend>Try it as a visitor <span role="status"></span></legend>
                    <label><input type="checkbox" autocomplete="off">My home page opens without signing in.</label>
                    <label><input type="checkbox" autocomplete="off">Text and images fit the screen.</label>
                    <label><input type="checkbox" autocomplete="off">I can reach a key page from the menu.</label>
                </fieldset>
                <p class="phone-note">SiteCritter doesn’t visit your site. Your answers clear when you close this window.</p>
            </div>
        </div>
    </dialog>
</template>
<style>
/* Allow room for the site name as well as all three actions in the overview. */
@container launch-checks (max-width: 57rem) {
    .site-health .health-overview:has([aria-controls="launch-phone"]) { grid-template-columns: minmax(0, 1fr); }
}
html:has(.health-phone:modal) { overflow: hidden; }
.site-health .health-phone {
    --phone-gutter: clamp(16px, 4vw, 26px);
    container: phone / inline-size;
    width: min(41rem, 100% - 24px);
    max-width: none;
    max-height: calc(100vh - 1.5rem);
    max-height: calc(100dvh - 1.5rem);
    overscroll-behavior: contain;
    scroll-padding-block: 1rem;
    padding: 0;
    border: 1px solid var(--dash-edge);
    border-radius: 1.25rem;
    margin: auto;
    background: var(--dash-surface);
    color: var(--dash-ink);
    box-shadow: 0 1.5rem 6rem #16101942;
}
.health-phone::backdrop { background: rgb(18 13 22 / .63); }
.health-phone .phone-heading {
    display: flex;
    gap: .75rem;
    align-items: center;
    padding: .85rem var(--phone-gutter);
    border-bottom: 1px solid var(--dash-edge);
    background: var(--dash-surface);
}
.health-phone .phone-heading > svg {
    flex: none;
    padding: .45rem;
    border-radius: .65rem;
    width: 2.5rem;
    height: 2.5rem;
    background: var(--dash-next);
    stroke: var(--dash-action);
    stroke-linecap: round;
    stroke-width: 1.8;
    fill: none;
}
.health-phone #phone-heading { font-size: 1.25rem; font-weight: 730; letter-spacing: -.025em; margin: 0; }
.site-health .phone-heading button { margin-inline-start: auto; flex: none; width: 44px; padding: 0; }
.health-phone .phone-body { padding: var(--phone-gutter); }
.health-phone .phone-body p { margin: 0; text-wrap: pretty; }
.health-phone .phone-retry:not([hidden]) { display: flex; gap: 1rem; flex-wrap: wrap; align-items: center; margin-top: 1rem; }
.health-phone .phone-destination:has(.phone-scan:not([hidden])) {
    display: grid;
    align-items: center;
    gap: 1.3rem;
    grid-template-columns: max-content minmax(0, 1fr);
}
.health-phone .phone-scan {
    grid-column: 1;
    grid-row: 1;
    padding: 10px;
    background: var(--dash-next);
    border-radius: 1rem;
}
.health-phone .phone-actions { display: flex; align-items: center; flex-wrap: wrap; gap: .5rem; }
.site-health .health-phone .phone-toggle { display: none; }
.health-phone canvas {
    display: block;
    max-width: 100%;
    height: auto;
    image-rendering: pixelated;
    border-radius: .55rem;
    forced-color-adjust: none;
}
.health-phone :is(h3,legend) { margin: 0 0 .35rem; font-size: 1.075rem; font-weight: 720; letter-spacing: -.018em; }
.health-phone :is(.phone-instructions,.phone-note,.phone-details [role=status]) {
    display: block;
    color: var(--dash-muted);
    font-size: .9rem;
}
.health-phone a { color: var(--dash-action); text-underline-offset: .2em; font-weight: 640; }
.health-phone .phone-address { display: block; padding-block: .75rem; line-height: 1.4; overflow-wrap: anywhere; }
.health-phone .phone-details [role=status]:not(:empty) { margin-top: .45rem; }
.health-phone :is(a,input):focus-visible { outline: 3px solid var(--dash-action); outline-offset: 3px; border-radius: .2rem; }
.health-phone .phone-body .phone-safety {
    margin-block: 1.2rem;
    padding-inline-start: .8rem;
    border-inline-start: 3px solid var(--dash-action);
    font-size: .92rem;
}
.health-phone .phone-tasks { min-width: 0; margin: 0 0 .65rem; padding: 0; border: none; }
.health-phone .phone-tasks legend { display: flex; align-items: center; flex-wrap: wrap; gap: .35rem; justify-content: space-between; }
.health-phone .phone-tasks legend span {
    font-size: .86rem;
    font-weight: 650;
    color: var(--dash-action);
    background: var(--dash-next);
    border-radius: 2rem;
    padding: .2rem .65rem;
}
.health-phone .phone-tasks label {
    display: flex;
    gap: .8rem;
    align-items: center;
    width: 100%;
    min-height: 46px;
    border-bottom: 1px solid var(--dash-edge);
    padding: .6rem 0;
    font-size: .94rem;
    cursor: pointer;
}
.health-phone .phone-tasks label:hover { color: var(--dash-action); }
.health-phone input { flex: none; width: 1.15rem; height: 1.15rem; accent-color: var(--dash-action); cursor: pointer; margin-inline-start: .2rem; }
@container phone (max-width: 33rem) {
    .health-phone .phone-destination:has(.phone-scan:not([hidden])) { grid-template-columns: minmax(0, 1fr); gap: 1rem; }
    .health-phone .phone-scan { grid-row: auto; max-width: 100%; justify-self: center; }
    .health-phone .phone-destination:has([aria-expanded="false"]) .phone-scan { display: none; }
    .site-health .health-phone .phone-toggle:not([hidden]) { display: inline-flex; color: var(--dash-action); }
    .site-health .health-phone .phone-actions button { flex: 1 0 auto; max-width: 100%; padding-inline: .55rem; }
}
@container phone (max-width: 21rem) {
    .health-phone .phone-heading > svg, .health-phone .phone-actions svg { display: none; }
    .health-phone #phone-heading { font-size: 1.05rem; }
}
@media (min-height: 34rem) {
    .site-health .health-phone { scroll-padding-top: 6rem; }
    .health-phone .phone-heading { position: sticky; top: 0; z-index: 1; }
}
@media (forced-colors: active) {
    .health-phone :is(a,input,button):focus-visible { outline-color: Highlight; }
}
</style>
<script>
(() => {
    const panel = document.getElementById('site-health');
    const tools = panel?.querySelector('.health-tools');
    const address = panel?.querySelector('a.health-manual-next[target="_blank"]')?.getAttribute('href');
    const controls = document.getElementById('launch-phone-controls')?.content;
    if (!tools || !address || !controls || !window.fetch || !window.AbortController) return;
    const trigger = controls.querySelector('button');
    const dialog = controls.querySelector('dialog');
    if (!dialog.showModal) return;

    const {service, domain, website} = dialog.dataset;
    if (![service, domain, website].every(id => Number.isSafeInteger(Number(id)))) return;
    const close = dialog.querySelector('.phone-heading button');
    const notice = dialog.querySelector('.phone-notice');
    const retry = dialog.querySelector('.phone-retry');
    const recover = retry.querySelector('button');
    const ready = dialog.querySelector('.phone-ready');
    const instructions = dialog.querySelector('.phone-instructions');
    const scan = dialog.querySelector('.phone-scan');
    const canvas = scan.querySelector('canvas');
    const link = dialog.querySelector('.phone-address');
    const copy = dialog.querySelector('.phone-details button');
    const toggle = dialog.querySelector('.phone-toggle');
    const feedback = dialog.querySelector('.phone-details [role="status"]');
    const tasks = [...dialog.querySelectorAll('input')];
    const progress = dialog.querySelector('legend span');
    const count = () => {
        progress.textContent = tasks.filter(task => task.checked).length + ' of ' + tasks.length;
    };
    function expandCode(expanded) {
        toggle.setAttribute('aria-expanded', String(expanded));
        toggle.textContent = expanded ? 'Hide QR code' : 'Show QR code';
    }
    toggle.addEventListener('click', () => expandCode(toggle.getAttribute('aria-expanded') !== 'true'));
    // Wide containers show the code directly. Only recover a focused compact
    // disclosure that disappeared, not an unrelated or explicitly blurred control.
    const shown = control => control.getClientRects().length > 0;
    let toggleFocused = false;
    dialog.addEventListener('focusin', event => { toggleFocused = event.target === toggle; });
    toggle.addEventListener('focusout', event => {
        if (event.relatedTarget || shown(toggle)) toggleFocused = false;
    });
    function recoverToggleFocus() {
        if (!dialog.open || !document.hasFocus() || shown(toggle) || !shown(copy)) return;
        if (document.activeElement === toggle || (document.activeElement === document.body && toggleFocused)) {
            copy.focus({preventScroll: true});
        }
    }
    if (window.ResizeObserver) new ResizeObserver(recoverToggleFocus).observe(toggle);
    else window.addEventListener('resize', recoverToggleFocus);
    let visit;

    function reset() {
        visit?.abort();
        visit = null;
        toggleFocused = false;
        retry.hidden = ready.hidden = scan.hidden = toggle.hidden = true;
        expandCode(false);
        notice.classList.remove('visually-hidden');
        link.removeAttribute('href');
        link.textContent = feedback.textContent = notice.textContent = '';
        copy.removeAttribute('aria-busy');
        canvas.width = 0;
        tasks.forEach(task => task.checked = false);
        count();
    }

    async function openAddress() {
        close.focus({preventScroll: true});
        reset();
        dialog.scrollTop = 0;
        const current = new AbortController();
        visit = current;
        const timer = setTimeout(() => current.abort(), 8000);
        notice.textContent = 'Checking the saved address…';
        let refresh = false;
        try {
            const response = await fetch('/services/' + service + '/connection?phone=1', {
                headers: {Accept: 'application/json'}, cache: 'no-store', credentials: 'same-origin',
                mode: 'same-origin', redirect: 'error', referrerPolicy: 'no-referrer', signal: current.signal
            });
            refresh = [401, 403, 404, 409].includes(response.status);
            if (response.status !== 200 || response.headers.get('Content-Type')?.split(';')[0] !== 'application/json') {
                throw new Error();
            }
            const saved = await response.json();
            // Never substitute a new host or another website into an already open service page.
            if (saved.serviceId !== Number(service) || saved.domainId !== Number(domain)
                || saved.websiteId !== (Number(website) || null) || saved.address !== address
                || !/^https:\/\/[a-z0-9.-]+\/$/.test(address) || new URL(address).href !== address) {
                refresh = true;
                throw new Error();
            }
        } catch {
            if (visit !== current || !dialog.open) return;
            notice.textContent = refresh
                ? 'This saved address may have changed or become unavailable. Reload the checklist to see the latest site details.'
                : 'We couldn’t confirm the saved address. Try again or review the connection before opening the site.';
            recover.textContent = refresh ? 'Reload checklist' : 'Try again';
            recover.onclick = refresh ? () => window.location.reload() : openAddress;
            retry.hidden = false;
            return;
        } finally {
            clearTimeout(timer);
        }

        if (visit !== current || !dialog.open) return;
        notice.classList.add('visually-hidden');
        notice.textContent = 'Saved website address ready. The link opens in a new tab.';
        link.textContent = link.href = address;
        instructions.textContent = 'Open the link on your phone or copy the address.';
        ready.hidden = false;
        try {
            const {drawAddress} = await import('/assets/site-health-qr.js?v=1');
            if (visit !== current || !dialog.open) return;
            drawAddress(canvas, address);
            scan.hidden = toggle.hidden = false;
            instructions.textContent = 'Scan with your phone camera or copy the link into a private tab.';
        } catch {
            if (visit === current) instructions.textContent = 'QR code unavailable. Open the link or copy the address.';
        }
    }

    copy.addEventListener('click', async () => {
        if (!visit || ready.hidden || copy.hasAttribute('aria-busy')) return;
        const current = visit;
        copy.setAttribute('aria-busy', 'true');
        feedback.textContent = '';
        try {
            await navigator.clipboard.writeText(address);
            if (visit === current) feedback.textContent = 'Address copied.';
        } catch {
            if (visit !== current || !dialog.open) return;
            if (document.activeElement === copy) {
                feedback.textContent = 'Use your device’s Copy command to copy the address.';
                link.focus();
                window.getSelection()?.selectAllChildren(link);
            } else {
                feedback.textContent = 'Select the address and use your device’s Copy command.';
            }
        } finally {
            if (visit === current) copy.removeAttribute('aria-busy');
        }
    });
    dialog.addEventListener('change', count);
    trigger.addEventListener('click', () => {
        dialog.showModal();
        openAddress();
    });
    close.addEventListener('click', () => dialog.close());
    dialog.addEventListener('close', () => {
        if (dialog.open) return;
        reset();
        trigger.focus({preventScroll: true});
    });
    window.addEventListener('hashchange', () => dialog.close());
    window.addEventListener('pagehide', () => {
        dialog.close();
        reset();
    });

    tools.insertBefore(trigger, tools.lastElementChild);
    panel.append(dialog);
})();
</script>
