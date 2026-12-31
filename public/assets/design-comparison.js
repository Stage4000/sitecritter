// The single preview and both comparison panes use exactly the same
// read-only document checks. Each pane owns its request and timeout.
export function previewPane(host, action, onReady) {
    const slot = host.querySelector('[data-gallery-frame]');
    const notice = host.querySelector('.gallery-notice');
    const status = notice.querySelector('[role=status]');
    const dialog = host.closest('dialog');
    let timeout;
    let card;
    let ready = false;

    function available(value) {
        ready = value;
        if (action instanceof HTMLAnchorElement) {
            if (value) action.href = card.edit;
            else action.removeAttribute('href');
            action.setAttribute('aria-disabled', String(!value));
        } else {
            action.disabled = !value;
        }
    }

    function clear() {
        clearTimeout(timeout);
        slot.replaceChildren();
        available(false);
    }

    function load(next) {
        clear();
        card = next;
        const title = card.title;
        const frame = document.createElement('iframe');
        frame.setAttribute('sandbox', 'allow-same-origin');
        frame.referrerPolicy = 'no-referrer';
        frame.title = title + ' · Sample page';
        frame.hidden = true;
        notice.hidden = false;
        status.textContent = 'Loading preview…';
        const retry = notice.querySelector('button');
        retry.hidden = true;
        function unavailable() {
            if (!slot.contains(frame)) return;
            clear();
            retry.hidden = false;
            status.textContent = 'Preview unavailable. Try again or choose another design.';
        }
        frame.addEventListener('load', () => {
            if (!slot.contains(frame)) return;
            const doc = frame.contentDocument;
            // Public samples carry the catalog title. Builder uses the customer's
            // own site name and the preview banner from the scoped design route.
            const matches = next.edit ? doc?.querySelector('body > .preview-banner')
                : doc?.querySelector('.brand')?.textContent === title;
            if (!matches || doc.URL !== next.href || !doc.querySelector('body > main') ||
                doc.querySelectorAll('main [data-builder-block]').length !== next.sections.length ||
                doc.querySelector('script, form, iframe, object, embed') ||
                [...doc.images].some(image => image.complete && !image.naturalWidth)) {
                unavailable();
                return;
            }
            clearTimeout(timeout);
            doc.querySelector('.preview-banner')?.remove();
            doc.querySelectorAll('a').forEach(link => {
                if (next.edit || !link.getAttribute('href')?.startsWith('#')) link.removeAttribute('href');
            });
            doc.querySelectorAll('input, textarea, select, button').forEach(control => { control.disabled = true; });
            doc.addEventListener('keydown', event => {
                if (event.key === 'Escape' && dialog.open) {
                    event.preventDefault();
                    dialog.close();
                }
            });
            notice.hidden = true;
            frame.hidden = false;
            available(true);
            onReady(next);
        });
        timeout = setTimeout(unavailable, 15000);
        frame.src = card.href;
        slot.append(frame);
    }

    notice.querySelector('button').addEventListener('click', () => {
        (host.querySelector('select') || dialog.querySelector('[data-gallery-close]')).focus();
        load(card);
    });
    return {load, clear, current: () => card, ready: () => ready};
}

// Each record pairs a server-rendered preview URL with either a public
// choice callback or a scoped, unsaved Builder page. Neither comes from storage.
export function comparison(dialog, cards, choose) {
    const close = dialog.querySelector('[data-compare-close]');
    const sizes = dialog.querySelectorAll('[data-compare-size]');
    const note = dialog.querySelector('[data-compare-note]');
    const jump = dialog.querySelector('[data-compare-jump]');
    const switches = dialog.querySelectorAll('[data-compare-switch]');
    const narrow = matchMedia('(max-width: 47.99rem)');
    const entries = new Map(cards.map(card => [card.key, card]));
    let size = 'fit';
    let active = 0;

    const panes = Array.from(dialog.querySelectorAll('[data-compare-side]'), (host, index) => {
        const select = host.querySelector('select');
        const keep = host.querySelector('[data-compare-keep]');
        const slot = host.querySelector('[data-gallery-frame]');
        const preview = previewPane(host, keep, refresh);
        const card = preview.current;
        select.addEventListener('change', () => {
            const next = entries.get(select.value);
            if (!next || next === panes[1 - index].card()) {
                select.value = card().key;
                return;
            }
            preview.load(next);
            refresh();
        });
        keep.addEventListener('click', event => {
            if (!preview.ready() || entries.get(select.value) !== card()) event.preventDefault();
            else choose?.(card(), note);
        });
        switches[index].addEventListener('click', () => {
            active = index;
            arrange();
        });
        return {host, select, keep, slot, card, preview};
    });

    function refresh() {
        note.textContent = choose ? 'Keep a design in this tab to use it in Builder after signup.'
            : 'Use a design to open a new page in Builder. Nothing changes until you save.';
        for (const [index, pane] of panes.entries()) {
            const name = pane.card().title;
            switches[index].querySelector('span').textContent = name;
            pane.keep.setAttribute('aria-label', (choose ? 'Keep & see plans · ' : 'Use design · ') + name);
            for (const option of pane.select.options) {
                option.disabled = option.value === panes[1 - index].select.value;
            }
        }
        jump.disabled = panes.some(pane => !pane.preview.ready());
        for (const option of jump.options) {
            const shared = !option.value || panes.every(pane => pane.card().sections.includes(option.value));
            option.hidden = option.disabled = !shared;
        }
        jump.value = '';
    }

    function arrange() {
        if (!dialog.open) return;
        for (const [index, {slot, host}] of panes.entries()) {
            // Keep both pages at the same measurable width so a jump also
            // reaches the right section in the inactive mobile preview.
            host.inert = narrow.matches && index !== active;
            switches[index].setAttribute('aria-pressed', String(index === active));
            const available = slot.clientWidth;
            if (!available) continue;
            // The page reflows at the requested device width. Only the
            // resulting view is scaled, so the two sides use the same scale.
            const width = narrow.matches || size === 'fit' ? Math.max(320, available) : Number(size);
            const scale = Math.min(available / width, 1);
            slot.style.setProperty('--compare-width', width + 'px');
            slot.style.setProperty('--compare-height', Math.floor(slot.clientHeight / scale) + 'px');
            slot.style.setProperty('--compare-scale', String(scale));
        }
    }

    const observer = new ResizeObserver(arrange);
    narrow.addEventListener('change', () => {
        const focused = panes.findIndex(({host}) => host.contains(document.activeElement));
        if (focused >= 0) active = focused;
        arrange();
    });

    function align(section) {
        const doc = section.ownerDocument;
        const view = doc.defaultView;
        // A wide preview scaled into a narrow pane can have a viewport taller
        // than the remaining page. Give the selected section only the extra
        // scroll room needed to align, even after switching device sizes.
        const end = doc.querySelector('[data-compare-scroll-room]');
        end?.remove();
        const top = section.getBoundingClientRect().top + view.scrollY;
        const missing = Math.ceil(top + view.innerHeight - doc.documentElement.scrollHeight);
        if (missing > 0) {
            const room = doc.createElement('div');
            room.dataset.compareScrollRoom = '';
            room.setAttribute('aria-hidden', 'true');
            Object.assign(room.style, {display: 'block', width: '1px', height: missing + 'px', flex: 'none', margin: '0', padding: '0', border: '0'});
            doc.body.append(room);
        }
        view.scrollTo({top, behavior: 'instant'});
    }

    sizes.forEach(button => button.addEventListener('click', () => {
        // Keep a section aligned across device changes, without resetting
        // either pane if the visitor has scrolled away from that section.
        const anchored = panes.map(({slot}) => {
            const doc = slot.querySelector('iframe')?.contentDocument;
            return [...(doc?.querySelectorAll('main [data-builder-block]') ?? [])]
                .find(section => Math.abs(section.getBoundingClientRect().top) < 1);
        });
        size = button.dataset.compareSize;
        sizes.forEach(item => item.setAttribute('aria-pressed', String(item === button)));
        arrange();
        anchored.filter(Boolean).forEach(align);
    }));

    jump.addEventListener('change', () => {
        const type = jump.value;
        jump.value = '';
        if (!type || jump.disabled) return;
        for (const pane of panes) {
            const index = pane.card().sections.indexOf(type);
            const doc = pane.slot.querySelector('iframe')?.contentDocument;
            const section = doc?.querySelectorAll('main [data-builder-block]')[index];
            if (!section) continue;
            if (index) align(section);
            else {
                doc.querySelector('[data-compare-scroll-room]')?.remove();
                doc.defaultView.scrollTo({top: 0, behavior: 'instant'});
            }
        }
    });

    close.addEventListener('click', () => dialog.close());
    dialog.addEventListener('close', () => {
        if (dialog.open) return;
        observer.disconnect();
        panes.forEach(pane => pane.preview.clear());
    });

    return (first, second) => {
        if (!first || !second || first === second || dialog.open) return;
        active = 0;
        dialog.showModal();
        dialog.scrollTop = 0;
        for (const [index, pane] of panes.entries()) {
            const card = index ? second : first;
            pane.select.value = card.key;
            pane.preview.load(card);
            observer.observe(pane.slot);
        }
        refresh();
        arrange();
    };
}
