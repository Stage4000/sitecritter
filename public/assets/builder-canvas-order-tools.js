// The check is repeated at Apply, even if no input event was dispatched.
export function orderGuard({form, payload, saving}, name) {
    const original = payload.value;
    const field = key => form.elements.namedItem(key)?.value;
    function identity() {
        return JSON.stringify([form.dataset.serviceId, form.dataset.pageId, field('access_revision'),
            field('access_visibility'), field('slug'), field('title'), field('accent_color'),
            form.querySelector('#builder-page-hide-navigation')?.checked]);
    }
    const initial = identity();

    return function blocked() {
        const {busy, paused} = saving.snapshot();
        if (busy) return 'Wait for the page to finish saving.';
        if (paused || payload.value !== original || identity() !== initial) {
            return 'The page changed. Close and reopen ' + name + ' to use the latest draft.';
        }
        return '';
    };
}

export function orderPhoto(viewport, label, photo, scaleFactor = 1) {
    // Draw only an image already rendered in this sandbox. Never
    // resolve a URL from block data or make another image request.
    const thumbnail = () => {
        if (photo.ownerDocument !== viewport.querySelector('iframe')?.contentDocument || !photo.naturalWidth) return;
        const canvas = document.createElement('canvas');
        canvas.width = 112 * scaleFactor;
        canvas.height = 80 * scaleFactor;
        canvas.setAttribute('aria-hidden', 'true');
        const scale = Math.max(canvas.width / photo.naturalWidth, canvas.height / photo.naturalHeight);
        const w = photo.naturalWidth * scale, h = photo.naturalHeight * scale;
        canvas.getContext('2d')?.drawImage(photo, (canvas.width - w) / 2, (canvas.height - h) / 2, w, h);
        label.querySelector('canvas')?.remove();
        label.append(canvas);
    };
    if (photo.complete) thumbnail();
    else photo.addEventListener('load', thumbnail, {once: true});
}
