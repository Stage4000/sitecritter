<template data-layout-link>
    <dialog class="layout-link" aria-labelledby="layout-link-title" aria-describedby="layout-link-explain">
        <style>
            .layout-link {
                --paper: #fff; --desk: #f5f4f7; --ink: #211f26; --muted: #645e6a; --rule: #d9d6df;
                --brand: #b31731; --on-brand: white; --wash: #ffecee;
                box-sizing: border-box;
                width: min(28rem, 100% - 1rem);
                max-width: none;
                max-height: calc(100dvh - 1rem);
                padding: clamp(.9rem,4vw,1.5rem);
                border: 1px solid var(--rule);
                border-radius: 1.25rem;
                color: var(--ink);
                background: linear-gradient(130deg, var(--paper) 51%, var(--wash)) top/100% 5.5rem no-repeat, var(--paper);
                font: 1rem/1.45 system-ui,sans-serif;
                overflow-wrap: anywhere;
            }
            :root[data-bs-theme=dark] .layout-link {
                --paper: #252229; --desk: #17151a; --ink: #fff8fb; --muted: #c9c4ce; --rule: #57525c;
                --brand: #ff99a6; --on-brand: #300d14; --wash: #442831;
            }
            .layout-link::backdrop { background: #17121e88; }
            .layout-link :focus-visible { outline: 3px solid var(--brand); outline-offset: 2px; }
            .layout-link > div { display: flex; flex-wrap: wrap; gap: .7rem; align-items: center; justify-content: space-between; }
            .layout-link :is(input,button,a) { box-sizing: border-box; min-height: 44px; font: inherit; border-radius: .65rem; }
            .layout-link button, .layout-link a { display: inline-flex; align-items: center; justify-content: center; color: var(--brand); font-weight: 650; }
            .layout-link button { border: 1px solid transparent; padding: .55rem .9rem; cursor: pointer; background: var(--brand); color: var(--on-brand); }
            .layout-link button:is(:hover,:focus-visible) { filter: brightness(.9); }
            .layout-link button[data-dismiss] { padding: .4rem; width: 44px; color: var(--ink); background: var(--paper); font-size: 1.35rem; border-color: var(--rule); }
            .layout-link a { text-underline-offset: .2em; font-size: .9rem; }
            .layout-link h2 { margin: .55rem 0; color: inherit; font: 720 1.45rem/1.15 system-ui,sans-serif; letter-spacing: -.03em; }
            .layout-link p { margin: 0 0 1rem; color: var(--muted); font-size: .95rem; }
            .layout-link input { width: 100%; color: var(--ink); border: 1px solid var(--rule); background: var(--desk); padding: .65rem; font-size: 1rem; }
            .layout-link [role=status] { margin: .35rem 0 .6rem; min-height: 1.5em; font-size: .85rem; color: var(--brand); }
        </style>
        <div>
            <svg width="44" height="44" viewBox="0 0 44 44" fill="none" aria-hidden="true">
                <rect width="44" height="44" rx="14" fill="var(--wash)"/>
                <path d="M18 26l8-8m-6-3 3-3a7 7 0 1 1 10 10l-3 3m-16-6-3 3a7 7 0 1 0 10 10l3-3"
                      stroke="var(--brand)" stroke-width="2.5" stroke-linecap="round"/>
            </svg>
            <button type="button" data-dismiss aria-label="Close sharing">×</button>
        </div>
        <h2 id="layout-link-title">Share this layout</h2>
        <p id="layout-link-explain">Anyone with the link can try the sample sections and styles. Site details, saved edits and plan choices stay private.</p>
        <input type="text" aria-label="Public layout link" readonly dir="ltr" spellcheck="false" autocomplete="off">
        <p role="status" aria-atomic="true"></p>
        <div>
            <a target="_blank" rel="noopener noreferrer">Open review <span aria-hidden="true">↗</span></a>
            <button type="button" data-copy autofocus>Copy link</button>
        </div>
    </dialog>
</template>
<script<?= isset($reviewNonce) ? ' nonce="' . e($reviewNonce) . '"' : '' ?>>
(() => {
    const template = document.currentScript.previousElementSibling;
    let pending = false;
    document.addEventListener('click', event => {
        const opener = event.target.closest('button[data-design-review-link]');
        const link = opener?.dataset.designReviewLink;
        if (!link?.startsWith(location.origin + '/designs/') || opener.disabled || !opener.getClientRects().length) return;
        const panel = template.content.querySelector('dialog').cloneNode(true);
        const address = panel.querySelector('input');
        address.value = panel.querySelector('a').href = link;
        address.addEventListener('click', () => address.select());
        const copy = panel.querySelector('[data-copy]');
        const status = panel.querySelector('[role=status]');
        copy.addEventListener('click', async () => {
            if (copy.hasAttribute('aria-busy')) return;
            if (pending) {
                status.textContent = 'A previous copy is still in progress. Try again in a moment.';
                return;
            }
            pending = true;
            copy.setAttribute('aria-busy', 'true');
            status.textContent = 'Copying…';
            try {
                await navigator.clipboard.writeText(link);
                status.textContent = 'Layout link copied.';
            } catch {
                if (!panel.open) return;
                if (document.activeElement === copy) {
                    address.focus();
                    address.select();
                    status.textContent = 'Link selected. Use Copy on your device.';
                } else {
                    status.textContent = 'Copy unavailable. Select the link to copy it.';
                }
            } finally {
                pending = false;
                copy.removeAttribute('aria-busy');
            }
        });
        panel.querySelector('[data-dismiss]').addEventListener('click', () => panel.close());
        panel.addEventListener('close', () => panel.remove(), {once: true});
        document.body.append(panel);
        panel.showModal();
    });
})();
</script>
