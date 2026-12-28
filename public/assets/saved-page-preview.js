// Keep the frame invisible and inert until both the destination and saved-page
// markup have been verified. Call the returned function when changing selections.
export function loadFrame(parent, url, complete, title = 'Saved homepage') {
    const frame = document.createElement('iframe');
    frame.setAttribute('sandbox', 'allow-same-origin');
    frame.setAttribute('aria-hidden', 'true');
    frame.setAttribute('inert', '');
    frame.referrerPolicy = 'no-referrer';
    frame.tabIndex = -1;
    frame.title = title;
    frame.width = 1200;
    frame.height = 760;
    frame.style.visibility = 'hidden';
    let stopped = false;
    const timer = setTimeout(() => finish(false), 15000);

    function stop() {
        stopped = true;
        clearTimeout(timer);
        frame.onload = frame.onerror = null;
        frame.remove();
    }

    function finish(ok) {
        if (stopped) return;
        clearTimeout(timer);
        frame.onload = frame.onerror = null;
        if (!ok) stop();
        complete(ok ? frame : null);
    }

    frame.onerror = () => finish(false);
    frame.onload = () => {
        // A sign-in redirect, stale revision, hold or HTML error is never a cover.
        let banner;
        try {
            const doc = frame.contentDocument;
            if (doc?.URL === url && doc.querySelector('body > main')) {
                banner = doc.querySelector('body > .preview-banner');
            }
        } catch {
            // A different origin cannot be inspected or shown here.
        }
        if (banner) banner.remove();
        finish(Boolean(banner));
    };
    frame.src = url;
    parent.replaceChildren(frame);
    return stop;
}

export function fit(frame, width, space) {
    const scale = Math.min(space / width, 1);
    frame.style.transform = 'scale(' + scale + ')';
    frame.style.visibility = 'visible';
    return scale;
}

export function createInspector(dialog, label, failure) {
    const stage = dialog.querySelector('.directory-stage');
    const paper = stage.firstElementChild;
    const message = dialog.querySelector('[role="status"]');
    const devices = dialog.querySelectorAll('[data-width]');
    const desktop = 1200;
    let opener;
    let cancel;

    let review;
    function dispose() {
        review?.dispose();
        review = null;
        cancel?.();
    }

    for (const device of devices) {
        device.addEventListener('click', () => {
            for (const other of devices) other.setAttribute('aria-pressed', String(device === other));
            review?.resize();
        });
    }
    dialog.querySelector('[data-close]').addEventListener('click', () => dialog.close());
    dialog.addEventListener('close', () => {
        if (dialog.open) return;
        dispose();
        // Native dialogs restore focus before dispatching the asynchronous close event.
        // Only recover a lost trigger. A keyboard user may already be on another control.
        if (document.activeElement === document.body || dialog.contains(document.activeElement)) {
            opener?.focus({preventScroll: true});
        }
    });

    return function inspect(button, url, editor, title, unavailable) {
        dispose();
        opener = button;
        dialog.querySelector('h2').textContent = title;
        dialog.querySelector('footer [target]').href = url;
        dialog.querySelector('footer .btn').href = editor + '#design';
        dialog.querySelector('footer').hidden = true;
        message.textContent = 'Loading ' + label.toLowerCase() + '…';
        paper.removeAttribute('style');
        stage.hidden = false;
        dialog.showModal();
        stage.scrollTop = stage.scrollLeft = 0;
        const initial = stage.clientWidth < 600 ? 390 : desktop;
        for (const option of devices) option.setAttribute('aria-pressed', String(Number(option.dataset.width) === initial));
        cancel = loadFrame(paper, url, frame => {
            if (!frame) {
                message.textContent = failure;
                stage.hidden = true;
                opener = unavailable(button);
                return;
            }
            message.textContent = '';
            dialog.querySelector('footer').hidden = false;
            review = reviewPage(dialog, stage, paper, frame);
        }, label);
    };
}

// Use one verified, inert document for every size. Scale the paper, leaving
// the viewport width (and therefore the page's breakpoints) unchanged.
function reviewPage(dialog, stage, paper, frame) {
    const lifetime = new AbortController();
    const {signal} = lifetime;
    const lens = dialog.querySelector('.directory-lens');
    const picker = lens.querySelector('select');
    const zoom = key => lens.querySelector('[data-zoom="' + key + '"]');
    const doc = frame.contentDocument;
    const blocks = [...doc.querySelectorAll('main > section[data-builder-block]')];
    const guide = document.createElement('div');
    guide.className = 'directory-highlight';
    guide.hidden = true;
    paper.append(guide);

    picker.add(new Option('Top of page', ''));
    blocks.forEach((block, index) => {
        const name = block.querySelector('h1, h2, h3')?.textContent.trim().replace(/\s+/g, ' ');
        picker.add(new Option((index + 1) + '. ' + (name || 'Section'), String(index)));
    });
    picker.parentElement.hidden = !blocks.length;
    lens.hidden = false;

    let scale = 1;
    let fitScale = 1;
    let requested = null;
    let pinned;
    let top = 0;
    let drag;

    function highlight() {
        guide.hidden = !pinned;
        if (!pinned) return;
        const rect = pinned.getBoundingClientRect();
        guide.style.top = Math.round(rect.top * scale) + 'px';
        guide.style.height = Math.round(rect.height * scale) + 'px';
    }

    function track() {
        if (pinned && Math.abs(stage.scrollTop - top) < 2) return;
        pinned = undefined;
        highlight();
        const y = stage.scrollTop / scale;
        const index = blocks.findLastIndex(block => block.getBoundingClientRect().top <= y + 1);
        picker.selectedIndex = index + 1;
    }

    // Save the reading position inside the actual section. A stack of cards
    // can get much taller on a phone, so a percentage of the page would drift.
    function remember() {
        track();
        if (pinned) return () => pinned.getBoundingClientRect().top;
        if (!stage.scrollTop) return () => 0;
        if (stage.scrollTop + stage.clientHeight >= stage.scrollHeight - 1) return () => doc.documentElement.scrollHeight;
        const y = stage.scrollTop / scale;
        const block = blocks[picker.selectedIndex - 1] || doc.body;
        const rect = block.getBoundingClientRect();
        const fraction = (y - rect.top) / Math.max(1, rect.height);
        return () => {
            const next = block.getBoundingClientRect();
            return next.top + fraction * next.height;
        };
    }

    function resizePreview() {
        if (!stage.clientWidth) return;
        const y = remember();
        const center = (stage.scrollLeft + stage.clientWidth / 2) / Math.max(1, paper.offsetWidth);
        const pan = paper.offsetWidth > stage.clientWidth;
        const width = Number(dialog.querySelector('[data-width][aria-pressed=true]').dataset.width);
        frame.width = width;
        frame.height = 760;
        const height = doc.documentElement.scrollHeight;
        frame.height = height;
        fitScale = Math.min(1, stage.clientWidth / width);
        scale = Math.max(fitScale, requested ?? fitScale);
        frame.style.transform = 'scale(' + scale + ')';
        frame.style.visibility = 'visible';
        paper.style.width = Math.floor(width * scale) + 'px';
        paper.style.height = Math.ceil(height * scale) + 'px';
        stage.toggleAttribute('data-pan', paper.offsetWidth > stage.clientWidth);
        stage.scrollLeft = pan ? center * paper.offsetWidth - stage.clientWidth / 2 : 0;
        stage.scrollTop = y() * scale;
        top = stage.scrollTop;
        highlight();

        lens.querySelector('[data-preview-width]').textContent = width + ' px';
        const percent = Math.round(scale * 100) + '%';
        zoom('actual').textContent = percent;
        zoom('actual').setAttribute('aria-label', 'Current zoom ' + percent + '. Show at actual size');
        zoom('fit').setAttribute('aria-pressed', String(requested === null));
        zoom('out').setAttribute('aria-disabled', String(scale <= fitScale));
        zoom('in').setAttribute('aria-disabled', String(scale >= 2));
    }

    picker.addEventListener('change', () => {
        pinned = blocks[picker.selectedIndex - 1];
        stage.scrollLeft = 0;
        stage.scrollTop = (pinned?.getBoundingClientRect().top || 0) * scale;
        top = stage.scrollTop;
        highlight();
    }, {signal});
    stage.addEventListener('scroll', track, {signal, passive: true});
    for (const button of lens.querySelectorAll('button')) {
        button.addEventListener('click', () => {
            if (button.getAttribute('aria-disabled') === 'true') return;
            const value = button.dataset.zoom;
            if (value === 'fit') requested = null;
            else if (value === 'actual') requested = 1;
            else {
                const step = value === 'in' ? Math.floor(scale * 4) + 1 : Math.ceil(scale * 4) - 1;
                requested = step / 4 > fitScale ? step / 4 : null;
            }
            resizePreview();
        }, {signal});
    }

    // Touch and keyboard scrolling stay native. A mouse can also drag the
    // magnified page across the viewport without hunting for its scrollbar.
    paper.addEventListener('pointerdown', event => {
        if (event.pointerType !== 'mouse' || event.button || !stage.hasAttribute('data-pan')) return;
        drag = {x: event.clientX + stage.scrollLeft, y: event.clientY + stage.scrollTop};
        paper.setPointerCapture(event.pointerId);
        stage.focus({preventScroll: true});
    }, {signal});
    paper.addEventListener('pointermove', event => {
        if (!drag || !paper.hasPointerCapture(event.pointerId)) return;
        stage.scrollLeft = drag.x - event.clientX;
        stage.scrollTop = drag.y - event.clientY;
    }, {signal});
    paper.addEventListener('lostpointercapture', () => { drag = undefined; }, {signal});

    const resizer = new ResizeObserver(resizePreview);
    resizePreview();
    resizer.observe(stage);
    resizer.observe(doc.querySelector('body > main'));
    return {
        resize: resizePreview,
        dispose() {
            lifetime.abort();
            resizer.disconnect();
            guide.remove();
            picker.replaceChildren();
            stage.removeAttribute('data-pan');
            lens.hidden = true;
        },
    };
}
