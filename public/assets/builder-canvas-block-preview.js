import {makeReadOnly, previewFrame} from './builder-canvas-preview.js?v=photo-stack-release-composed-20261230';

// Both page history and text replacement compare a proposed block stack with
// the current page settings. Keep them in the same script-free preview.
export async function loadBlockFrame({render, signal, viewport, title, blocks, inspect, retain = false}) {
    const result = await render(signal, {view: 'editor', blocks});
    if (signal.aborted) return;
    if (result.issue) return {issue: result.issue};
    const frame = previewFrame(title);
    frame.hidden = true;
    const loaded = new Promise(resolve => {
        frame.addEventListener('load', resolve, {once: true});
        signal.addEventListener('abort', resolve, {once: true});
    });
    frame.srcdoc = result.html;
    // Keep the last inert picture in place during srcdoc and image loading.
    // Only the caller that invalidated it may request a seamless swap.
    const previous = retain ? viewport.querySelector('iframe[inert]:not([hidden])') : null;
    if (previous) viewport.append(frame);
    else viewport.replaceChildren(frame);
    await loaded;
    if (signal.aborted) {
        frame.remove();
        return;
    }
    const doc = frame.contentDocument;
    if (!doc?.querySelector('body > main') || doc.querySelector('script, form')) {
        return {issue: 'The page preview could not be verified.'};
    }
    const details = inspect?.(doc);
    const photos = makeReadOnly(doc, result.photos);
    return {frame, doc, details, previous, photos};
}
