import {fitPreview, previewFrame} from './builder-canvas-preview.js?v=photo-stack-release-composed-20261230';

// Both frames come from one checked document. Match the actual section order,
// including repeated layouts, missing headings and an optional shared footer.
function areas(doc) {
    const blocks = [...doc.querySelectorAll('body > main > section[data-builder-block]')];
    if (!blocks.length) blocks.push(doc.querySelector('main'));
    return [doc.querySelector('body > header'), ...blocks, doc.querySelector('body > footer')].filter(Boolean);
}

function label(area, index) {
    if (area.matches('header')) return 'Header';
    if (area.matches('footer')) return 'Footer';
    const heading = area.querySelector('h1,h2,h3')?.textContent.trim().replace(/\s+/g, ' ');
    return heading ? heading.slice(0, 90) : 'Section ' + (index + 1);
}

function bounds(view, index) {
    const top = view.nodes[index].getBoundingClientRect().top;
    const end = view.nodes[index + 1]?.getBoundingClientRect().top ?? view.doc.body.getBoundingClientRect().bottom;
    return {top, height: Math.max(1, end - top)};
}

function position(view) {
    const root = view.doc.scrollingElement;
    if (root.scrollTop < 1) return {index: 0, fraction: 0, start: true};
    if (root.scrollHeight - root.clientHeight - root.scrollTop < 1) {
        return {index: view.nodes.length - 1, fraction: 1};
    }
    // Anchored sections deliberately leave a small gap when scrolled into
    // view. Keep that gap with the destination when changing screen sizes.
    let index = Math.max(0, view.nodes.findLastIndex(node => node.getBoundingClientRect().top <= 1));
    const next = view.nodes[index + 1];
    if (next && next.getBoundingClientRect().top <= parseFloat(getComputedStyle(next).scrollMarginTop) + 1) index++;
    const {top, height} = bounds(view, index);
    return {index, gap: Math.max(0, top), fraction: Math.max(0, Math.min(1, -top / height))};
}

// Remember the actual clamped offset. Near the end of a long phone layout,
// the desktop can run out of scroll room first. Never feed that offset back.
function align(view, mark) {
    if (!view || !mark) return;
    const root = view.doc.scrollingElement;
    const {top, height} = bounds(view, mark.index);
    const offset = root.scrollTop + top + mark.fraction * height - (mark.gap ?? 0);
    root.scrollTo({top: mark.start ? 0 : offset, behavior: 'instant'});
    view.offset = root.scrollTop;
    view.mark = mark;
}

export function websiteDevices(dialog, startWidth, startCompared = false) {
    const find = selector => dialog.querySelector(selector);
    const surfaces = find('.wpv-surfaces');
    const wideSize = find('[data-website-desktop-width]');
    const phoneSize = find('[data-website-phone-width]');
    const viewport = find('.wpv-viewport');
    const phone = find('.wpv-phone');
    const controls = find('.wpv-comparison');
    const toggle = find('[data-website-compare]');
    const menu = find('[data-website-section]');
    const single = find('[data-single-sections]');
    const previous = find('[data-website-up]');
    const next = find('[data-website-down]');
    const sync = find('[data-website-sync]');
    const sizes = [...dialog.querySelectorAll('[data-website-size]')];
    const sides = [...dialog.querySelectorAll('[data-website-side]')];
    const small = () => !!find('.wpv-switch').getClientRects().length;
    let width = startWidth, side = 'desktop';
    let comparing = false, linked = true;
    let desktop, mobile, mirror, timer, configure, current, previousNote;
    const responsiveControls = new Set([wideSize, phoneSize, sync, ...sides, ...sizes]);
    const visible = control => control?.isConnected && control.getClientRects().length > 0;
    let lastResponsiveControl = null;
    dialog.addEventListener('focusin', event => {
        lastResponsiveControl = responsiveControls.has(event.target) ? event.target : null;
    });
    dialog.addEventListener('focusout', event => {
        // A real move or explicit blur retires the previous control. A
        // container query can instead blur it only after it disappears.
        if (event.relatedTarget || visible(event.target)) {
            lastResponsiveControl = null;
        } else if (event.target === lastResponsiveControl) {
            // A brief layout change can hide the focused control and finish
            // at the last observed size. Check again after the browser moves
            // focus, even if ResizeObserver has no new dimensions to report.
            requestAnimationFrame(recoverResponsiveFocus);
        }
    });

    function recoverResponsiveFocus() {
        if (!comparing || !dialog.open || !document.hasFocus()) return;
        const active = document.activeElement;
        const previous = responsiveControls.has(active) ? active
            : active === document.body ? lastResponsiveControl : null;
        if (!previous || visible(previous)) return;
        let replacement;
        if (previous === wideSize || previous === phoneSize) {
            replacement = sides.find(button => button.dataset.websiteSide === (previous === wideSize ? 'desktop' : 'phone'));
        } else if (sides.includes(previous)) {
            replacement = previous.dataset.websiteSide === 'phone' ? phoneSize : wideSize;
        }
        (visible(replacement) ? replacement : toggle).focus({preventScroll: true});
    }


    function indicate(mark) {
        current = mark;
        menu.selectedIndex = mark.index;
        previous.setAttribute('aria-disabled', String(mark.index === 0));
        next.setAttribute('aria-disabled', String(mark.index === menu.options.length - 1));
    }

    function jump(index) {
        if (!desktop || !desktop.nodes[index]) return;
        const mark = {index, fraction: 0, start: index === 0};
        align(desktop, mark);
        align(mobile, mark);
        indicate(mark);
    }

    function record(view) {
        if (!view || view.offset === view.doc.scrollingElement.scrollTop) return;
        view.offset = view.doc.scrollingElement.scrollTop;
        view.mark = position(view);
        indicate(view.mark);
        if (linked || small()) align(view === desktop ? mobile : desktop, view.mark);
    }

    // A device change or link can arrive before the last scroll event.
    function remember() {
        if (surfaces.clientWidth) {
            record(desktop);
            record(mobile);
        }
        return current;
    }

    function track(doc) {
        // FAQ answers change the height of a section. Keep the same questions
        // open in both layouts without copying device-specific menu state.
        const questions = [...doc.querySelectorAll('main .builder-faq-entries > details')];
        const view = {doc, nodes: areas(doc), questions};
        questions.forEach((answer, i) => answer.addEventListener('toggle', () => {
            const other = view === desktop ? mobile : view === mobile ? desktop : null;
            const twin = other?.questions[i];
            if (twin && twin.open !== answer.open) twin.open = answer.open;
        }));
        doc.addEventListener('scroll', () => {
            if ((view === desktop || view === mobile) && surfaces.clientWidth) record(view);
        });
        return view;
    }

    function resize() {
        if (!surfaces.clientWidth) return;
        const size = fitPreview(viewport, comparing ? wideSize.value : width);
        if (comparing) fitPreview(phone, phoneSize.value);
        const compact = small();
        const exit = comparing && compact;
        toggle.querySelector('span').textContent = exit ? 'Exit' : 'Compare';
        toggle.setAttribute('aria-label', exit ? 'Exit comparison' : 'Compare desktop and phone');
        const label = side === 'desktop' ? 'Desktop' : 'Phone';
        find('[data-website-width]').textContent = comparing ? (compact ? label : '') : size;
        if (!desktop) return;
        align(desktop, compact || linked ? current : desktop.mark);
        align(mobile, compact || linked ? current : mobile?.mark);
        recoverResponsiveFocus();
    }

    function clearPhone() {
        clearTimeout(timer);
        mirror?.dispatchEvent(new Event('canvas-dispose'));
        mobile = mirror = null;
        phone.replaceChildren();
        phone.setAttribute('aria-busy', 'true');
    }

    function unavailable() {
        choose(width);
        const note = find('[data-website-note]');
        previousNote ??= note.textContent;
        note.textContent = 'Phone preview unavailable. Choose Compare to try again.';
        toggle.focus();
    }

    function showPhone() {
        const frame = previewFrame('Phone · ' + desktop.title);
        mirror = frame;
        frame.addEventListener('load', () => {
            if (mirror !== frame || !dialog.open) return;
            clearTimeout(timer);
            const doc = frame.contentDocument;
            if (!doc?.querySelector('main') || areas(doc).length !== desktop.nodes.length) return unavailable();
            if (previousNote !== undefined) {
                find('[data-website-note]').textContent = previousNote;
                previousNote = undefined;
            }
            configure(doc, !small() || side === 'phone');
            mobile = track(doc);
            mobile.questions.forEach((answer, i) => { answer.open = desktop.questions[i]?.open === true; });
            align(mobile, current);
            phone.setAttribute('aria-busy', 'false');
        }, {once: true});
        timer = setTimeout(unavailable, 12000);
        // Reuse the sanitized snapshot and its blob URLs. Never request or
        // mark a second page viewed just because comparison is open.
        frame.srcdoc = desktop.frame.srcdoc;
        phone.append(frame);
    }

    function setSide(value) {
        side = value;
        if (comparing) surfaces.dataset.side = side;
        for (const button of sides) button.setAttribute('aria-pressed', String(button.dataset.websiteSide === side));
        resize();
    }

    function choose(size) {
        remember();
        comparing = size === 'compare';
        if (!comparing) {
            width = size;
            delete surfaces.dataset.side;
            clearPhone();
        }
        // The draft also offers section navigation beside its edit action.
        // Keep one active menu and the same selection between modes.
        if (single) {
            const jump = menu.closest('.wpv-jump');
            if (comparing) sync.before(jump);
            else single.append(jump);
        }
        controls.hidden = phone.hidden = !comparing;
        toggle.setAttribute('aria-pressed', String(comparing));
        toggle.title = comparing ? 'Exit comparison' : 'Compare desktop and phone';
        for (const button of sizes) {
            button.setAttribute('aria-pressed', String(!comparing && button.dataset.websiteSize === width));
        }
        if (desktop) {
            desktop.frame.title = comparing ? 'Desktop · ' + desktop.title : desktop.title;
            if (!comparing) align(desktop, current);
        }
        setSide(width === '390' ? 'phone' : 'desktop');
        if (comparing && desktop) showPhone();
    }

    for (const choice of [wideSize, phoneSize]) choice.addEventListener('change', () => {
        remember();
        resize();
    });
    for (const button of sizes) button.addEventListener('click', () => choose(button.dataset.websiteSize));
    toggle.addEventListener('click', event => {
        choose(comparing ? width : 'compare');
        if (comparing && !event.detail && menu.getClientRects().length) menu.focus();
    });
    for (const button of sides) button.addEventListener('click', () => {
        remember();
        setSide(button.dataset.websiteSide);
    });
    menu.addEventListener('change', () => jump(menu.selectedIndex));
    previous.addEventListener('click', () => jump(menu.selectedIndex - 1));
    next.addEventListener('click', () => jump(menu.selectedIndex + 1));
    sync.addEventListener('click', () => {
        remember();
        linked = !linked;
        sync.setAttribute('aria-pressed', String(linked));
        if (linked) resize();
    });
    choose(startWidth);

    return {
        resize,
        position: remember,
        // Block numbers exclude shared site chrome. Cancel restores each
        // viewport separately if the reviewer was scrolling independently.
        pickBlock() {
            const mark = remember();
            const wide = desktop.mark, narrow = mobile?.mark;
            const offset = desktop.nodes[0].matches('header') ? 1 : 0;
            return {
                index: Math.max(0, mark.index - offset),
                reveal(index) { jump(index + offset); },
                restore() {
                    align(desktop, linked || small() ? mark : wide);
                    align(mobile, linked || small() ? mark : narrow ?? mark);
                    indicate(mark);
                },
            };
        },
        focusPhone: fromPhone => comparing && (small() ? side === 'phone' : fromPhone),
        reset() {
            lastResponsiveControl = null;
            clearPhone();
            toggle.disabled = true;
            desktop = current = configure = null;
            previousNote = undefined;
            menu.replaceChildren();
        },
        attach(frame, mark, target, onPhone) {
            desktop = track(frame.contentDocument);
            desktop.frame = frame;
            desktop.title = frame.title;
            configure = onPhone;
            const index = desktop.nodes.indexOf(target);
            current = mark || (index >= 0 ? {index, fraction: 0} : position(desktop));
            const labels = desktop.nodes.map(label);
            labels.forEach((name, i) => {
                const text = labels.indexOf(name) === labels.lastIndexOf(name) ? name : name + ' · ' + (i + 1);
                menu.append(new Option(text, String(i)));
            });
            indicate(current);
            align(desktop, current);
            toggle.disabled = false;
            if (startCompared) {
                startCompared = false;
                choose('compare');
                menu.focus();
            } else if (comparing) {
                frame.title = 'Desktop · ' + desktop.title;
                showPhone();
            }
        },
    };
}
