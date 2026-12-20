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

    function resizePreview() {
        const frame = paper.querySelector('iframe');
        if (!frame || frame.style.visibility === 'hidden') return;
        const width = Number(dialog.querySelector('[aria-pressed="true"]').dataset.width);
        frame.width = width;
        frame.height = 760;
        const height = frame.contentDocument.documentElement.scrollHeight;
        frame.height = height;
        const scale = fit(frame, width, stage.clientWidth);
        paper.style.width = Math.floor(width * scale) + 'px';
        paper.style.height = Math.ceil(height * scale) + 'px';
    }

    const resizer = new ResizeObserver(resizePreview);
    for (const button of devices) {
        button.addEventListener('click', () => {
            for (const other of devices) other.setAttribute('aria-pressed', String(button === other));
            stage.scrollTop = 0;
            resizePreview();
        });
    }
    dialog.querySelector('[data-close]').addEventListener('click', () => dialog.close());
    dialog.addEventListener('close', () => {
        if (dialog.open) return;
        resizer.disconnect();
        cancel?.();
        // Native dialogs restore focus before dispatching the asynchronous close event.
        // Only recover a lost trigger. A keyboard user may already be on another control.
        if (document.activeElement === document.body || dialog.contains(document.activeElement)) {
            opener?.focus({preventScroll: true});
        }
    });

    return function inspect(button, url, editor, title, unavailable) {
        cancel?.();
        opener = button;
        dialog.querySelector('h2').textContent = title;
        dialog.querySelector('footer [target]').href = url;
        dialog.querySelector('footer .btn').href = editor + '#design';
        dialog.querySelector('footer').hidden = true;
        message.textContent = 'Loading ' + label.toLowerCase() + '…';
        paper.removeAttribute('style');
        stage.hidden = false;
        dialog.showModal();
        stage.scrollTop = 0;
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
            frame.style.visibility = 'visible';
            resizePreview();
            resizer.observe(stage);
        }, label);
    };
}
