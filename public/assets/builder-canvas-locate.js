import {fieldTarget, locateContent} from './builder-canvas-field-target.js?v=4';
import {matchRange} from './builder-canvas-match-range.js?v=1';

export const locateStyles = `
    [data-canvas-block] [data-canvas-inline] { cursor: text; }
    [data-canvas-writing] { white-space: pre-line; min-height: 1em; }
    [data-canvas-block] :is([data-canvas-field], [data-canvas-writing]) {
        outline: 2px solid #bb2036;
        outline-offset: 4px;
        box-shadow: 0 0 0 4px #fff, 0 0 0 7px #fff;
    }
    ::highlight(layer-match) { color: #462c05; background-color: #ffe194; }
    @media (forced-colors: active) {
        [data-canvas-block] :is([data-canvas-field], [data-canvas-writing]) { outline-color: Highlight; }
    }
`;

function position(node, height) {
    const rect = node.getBoundingClientRect();
    const usable = Math.min(28, height / 6, rect.height / 2);
    if (rect.bottom < usable) return 'above';
    if (rect.top > height - usable) return 'below';
    return '';
}

function setText(node, value) {
    if (node.textContent !== value) node.textContent = value;
}

export function connectLocator({dialog, fields, preview, picker, resize, signal, writable, write, protectedSelection}) {
    const inspector = dialog.querySelector('.visual-inspector');
    const content = fields.querySelector('[data-panel-body="content"]');
    const button = dialog.querySelector('[data-locate]');
    const label = button.querySelector('span');
    const context = dialog.querySelector('[data-location]');
    const name = context.querySelector('[data-location-name]');
    const state = context.querySelector('[data-location-state]');
    const feedback = dialog.querySelector('[data-locate-feedback]');
    const edit = document.createElement('button');
    edit.type = 'button';
    edit.className = 'visual-inline-action';
    edit.textContent = 'Edit on page';
    edit.title = 'Edit on page (Alt + Shift + E)';
    edit.setAttribute('aria-keyshortcuts', 'Alt+Shift+E');
    edit.hidden = true;
    context.append(edit);
    let frame;
    let block;
    let control;
    let mark;
    let previous;
    let repaint;
    let lastPosition;

    function highlight(target) {
        if (mark === target) return;
        mark?.removeAttribute('data-canvas-field');
        mark?.removeAttribute('data-canvas-inline');
        edit.hidden = true;
        mark = target;
        mark?.setAttribute('data-canvas-field', '');
    }

    function active() {
        return !signal.aborted && dialog.open && frame?.isConnected && !frame.inert &&
            preview.getAttribute('aria-busy') === 'false' && block?.isConnected &&
            inspector.dataset.view !== 'page' && !picker.disabled;
    }

    // A source item can be folded in the inspector but visible in the page.
    // List only real fields of this block, never a neighbour with matching text.
    function canWrite(input) {
        if (!active() || !content.contains(input) || !input.value?.trim()) return false;
        const target = fieldTarget(block, input, content);
        return writable(target, input) && Boolean(target.getClientRects().length ||
            target.closest('.builder-faq-entries details:not([open])'));
    }

    function resolve() {
        const field = !content.hidden && locateContent(block, control, content);
        if (field) return field;
        const title = picker.selectedOptions[0]?.textContent.split(':')[0] || 'Selected block';
        return {target: block, title};
    }

    function clearMatch() {
        frame?.contentWindow?.CSS?.highlights?.delete('layer-match');
    }

    function clear() {
        clearMatch();
        highlight(null);
        // Text edits replace the entire iframe. A return trip belongs to the
        // same inspector input, never to a node from the discarded document.
        if (signal.aborted || preview.getAttribute('aria-busy') !== 'true' ||
            previous?.source !== control || !control?.isConnected) previous = null;
        button.removeAttribute('data-direction');
        button.removeAttribute('data-back');
        button.setAttribute('aria-disabled', 'true');
        button.setAttribute('aria-label', 'Locate in preview');
        button.removeAttribute('aria-description');
        button.removeAttribute('title');
        setText(label, 'Locate');
        context.hidden = true;
    }

    // Scrolling, resizing or editing may change the indicator, never the page
    // position. Only Locate, Back and following a search result move it.
    function paint() {
        if (!active()) {
            clear();
            return;
        }
        const {target, title, answer} = resolve();
        const view = frame.contentWindow;
        lastPosition = view.scrollY;
        const closed = answer && !answer.open;
        const source = target === block ? picker.selectedOptions[0] : control;
        if (previous && (previous.source !== source || closed ||
            Math.abs(lastPosition - previous.destination) > 2)) previous = null;
        const direction = position(closed ? answer : target, view.innerHeight);
        highlight(target === block || closed ? null : target);
        // Only arm the exact field resolved from the visible source row. A
        // missing item, a collapsed answer or a pending frame has no target.
        const property = control?.dataset.entryProperty;
        edit.hidden = !writable(mark, control);
        if (!edit.hidden && property) mark.dataset.canvasInline = property;
        else mark?.removeAttribute('data-canvas-inline');
        button.setAttribute('aria-disabled', 'false');
        button.toggleAttribute('data-back', Boolean(previous));
        if (direction && !previous) {
            if (button.dataset.direction !== direction) button.dataset.direction = direction;
        } else button.removeAttribute('data-direction');
        setText(label, previous ? 'Back' : 'Locate');
        const action = previous ? 'Back to previous preview position' : 'Locate in preview';
        const description = direction ? title + ', ' + direction + ' view' : title;
        if (button.getAttribute('aria-label') !== action || button.getAttribute('aria-description') !== description) {
            button.setAttribute('aria-label', action);
            button.setAttribute('aria-description', description);
            button.title = action + ' (Alt + Shift + L)';
        }
        // Leave the draft-only or incomplete-block warning in place.
        context.hidden = block.hasAttribute('data-canvas-guide') || (!direction && !closed && target === block && !previous);
        if (!context.hidden) {
            setText(name, title);
            setText(state, closed ? 'Collapsed' : direction === 'above' ? 'Above view' :
                direction === 'below' ? 'Below view' : 'In view');
        }
    }

    function schedule() {
        if (repaint || signal.aborted) return;
        repaint = requestAnimationFrame(() => {
            repaint = null;
            paint();
        });
    }

    function locate(match) {
        if (!active()) return;
        clearMatch();
        paint();
        // The location label can replace the photo and text shortcuts on a
        // narrow screen. Fit the frame before recording the scroll position
        // so a bottom-edge clamp cannot be mistaken for a manual scroll.
        resize();
        const view = frame.contentWindow;
        const {target, title, answer} = resolve();
        if (previous) {
            if (previous.opened && answer) answer.open = false;
            view.scrollTo({top: previous.origin, behavior: 'instant'});
            previous = null;
            setText(feedback, 'Previous preview position restored.');
        } else {
            const origin = view.scrollY;
            const opened = Boolean(answer && !answer.open);
            if (opened) answer.open = true;
            const range = match && matchRange(target, match);
            const focus = range?.getBoundingClientRect();
            if (focus?.height && view.CSS?.highlights && view.Highlight) {
                view.CSS.highlights.set('layer-match', new view.Highlight(range));
            }
            const box = focus?.height ? focus : target.getBoundingClientRect();
            // These are iframe CSS pixels even when the desktop preview is scaled.
            const inset = Math.max(0, (view.innerHeight - box.height) / 2);
            const offset = box.height < view.innerHeight ? inset : Math.min(48, view.innerHeight / 6);
            view.scrollTo({top: origin + box.top - offset, behavior: 'instant'});
            const destination = view.scrollY;
            if (opened || Math.abs(origin - destination) > 2) {
                const source = target === block ? picker.selectedOptions[0] : control;
                previous = {source, origin, destination, opened};
            }
            setText(feedback, title + ' in view.');
        }
        paint();
    }

    function editOnPage() {
        paint();
        if (edit.hidden || !active() || !mark) return;
        const {selectionStart, selectionEnd, selectionDirection} = control;
        const target = mark;
        const view = frame.contentWindow;
        const box = target.getBoundingClientRect();
        if (box.top < 0 || box.bottom > view.innerHeight) {
            view.scrollBy({top: box.top - Math.max(0, (view.innerHeight - box.height) / 2), behavior: 'instant'});
        }
        clearMatch();
        const editor = write(frame, block, target, control);
        editor?.setSelectionRange(selectionStart, selectionEnd, selectionDirection);
    }

    // Keep the author's insertion point, selection range and typing group.
    button.addEventListener('mousedown', event => {
        if (event.button === 0 && control === document.activeElement) event.preventDefault();
    }, {signal});
    button.addEventListener('click', () => locate(), {signal});
    // A WebKit button can blur the source without taking focus, which
    // would discard the field and its selection before the click arrives.
    edit.addEventListener('mousedown', event => {
        if (event.button === 0 && control === document.activeElement) event.preventDefault();
    }, {signal});
    edit.addEventListener('click', editOnPage, {signal});
    inspector.addEventListener('keydown', event => {
        if (!event.altKey || !event.shiftKey || event.ctrlKey || event.metaKey ||
            event.isComposing || event.defaultPrevented || !active()) return;
        if (event.code === 'KeyE') {
            paint();
            if (edit.hidden) return;
            event.preventDefault();
            if (!event.repeat) editOnPage();
        } else if (event.code === 'KeyL') {
            event.preventDefault();
            if (!event.repeat) locate();
        }
    }, {signal});
    dialog.addEventListener('focusin', event => {
        if (event.target !== button && event.target !== edit) {
            control = content.contains(event.target) ? event.target : null;
        }
        schedule();
    }, {signal});
    fields.addEventListener('input', clearMatch, {signal});
    fields.addEventListener('focusout', event => {
        clearMatch();
        if (event.relatedTarget !== button && event.relatedTarget !== edit) control = null;
        schedule();
    }, {signal});

    const changes = new MutationObserver(schedule);
    changes.observe(preview, {attributeFilter: ['aria-busy']});
    changes.observe(content, {attributeFilter: ['hidden']});
    changes.observe(inspector, {attributeFilter: ['data-view']});

    function hold(event) {
        if (event.button === 0 && event.target === mark && !edit.hidden) event.preventDefault();
    }

    const size = new ResizeObserver(schedule);
    let movement;
    function release() {
        size.disconnect();
        clearInterval(movement);
        const view = frame?.contentWindow;
        view?.removeEventListener('scroll', schedule);
        view?.removeEventListener('resize', schedule);
        frame?.contentDocument?.removeEventListener('toggle', schedule, true);
        frame?.contentDocument?.removeEventListener('mousedown', hold);
        frame = block = null;
        clear();
    }

    signal.addEventListener('abort', () => {
        changes.disconnect();
        cancelAnimationFrame(repaint);
        release();
    }, {once: true});

    function track(next, selected, interactive) {
        if (frame !== next) {
            frame = next;
            next.addEventListener('canvas-dispose', release, {once: true});
            next.contentWindow.addEventListener('scroll', schedule, {passive: true});
            next.contentWindow.addEventListener('resize', schedule);
            next.contentDocument.addEventListener('toggle', schedule, true);
            // Keep the marked field active between press and release, even
            // when the author holds the pointer down for several frames.
            next.contentDocument.addEventListener('mousedown', hold);
            size.observe(next.contentDocument.body);
            if (!interactive) {
                // A scriptless preview can suppress parent-installed scroll
                // and resize listeners. Observe its box from outside and
                // check the offset and selection only while this frame is shown.
                size.observe(next);
                const selection = protectedSelection(next);
                movement = setInterval(() => {
                    if (document.hidden || !active()) return;
                    selection();
                    if (next.contentWindow.scrollY !== lastPosition) schedule();
                }, 120);
            }
        }
        block = selected;
        paint();
    }

    function showMatch({field, start, end}) {
        if (!active() || !locateContent(block, control, content)) return;
        previous = null;
        locate({text: field.value, start, end});
    }

    function writeField(input) {
        if (!active() || document.activeElement !== input || input !== control) return;
        const field = locateContent(block, input, content);
        if (!field || !writable(field.target, input)) return;
        if (field.answer) field.answer.open = true;
        editOnPage();
    }

    return {track, showMatch, canWrite, writeField};
}
