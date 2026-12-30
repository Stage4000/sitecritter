import {sameDesign} from './builder-canvas-site-store.js?v=photo-stack-release-composed-20261230';

// A single open Site styles dialog owns these snapshots. No page history,
// upload files, tabs, receipt versions or persistent browser storage.
export function styleHistory({find, panel}, restore) {
    const undo = find('[data-style-step=undo]');
    const redo = find('[data-style-step=redo]');
    const status = find('[data-style-step-status]');
    const steps = [];
    let index = -1;
    let group;
    let locked = true;

    function controls(busy = locked) {
        locked = busy;
        undo.setAttribute('aria-disabled', String(busy || index < 1));
        redo.setAttribute('aria-disabled', String(busy || index >= steps.length - 1));
    }

    function reset(draft, pendingColor) {
        group = null;
        steps.length = 0;
        index = 0;
        steps.push({draft: structuredClone(draft), pendingColor});
        status.textContent = '';
        controls();
    }

    function record(draft, pendingColor, immediate) {
        const last = steps[index];
        if (!last || sameDesign(last.draft, draft)) return;
        const now = performance.now();
        const field = document.activeElement;
        const join = !immediate && group?.field === field && now - group.time < 900;
        group = immediate ? null : {field, time: now};
        // One gesture on a color input or a crop can emit many input events.
        if (!join) index++;
        steps.splice(index, steps.length, {draft: structuredClone(draft), pendingColor});
        if (steps.length > 31) {
            steps.shift();
            index--;
        }
        status.textContent = '';
        controls();
    }

    function move(delta) {
        const button = delta < 0 ? undo : redo;
        if (button.getAttribute('aria-disabled') === 'true') return;
        group = null;
        index += delta;
        const {draft, pendingColor} = steps[index];
        restore(structuredClone(draft), pendingColor);
        status.textContent = delta < 0 ? 'Style change undone.' : 'Style change redone.';
        controls();
        if (!panel.contains(document.activeElement) || !document.activeElement.getClientRects().length) {
            button.focus({preventScroll: true});
        }
    }

    undo.addEventListener('click', () => move(-1));
    redo.addEventListener('click', () => move(1));
    panel.addEventListener('focusout', () => { group = null; });
    function shortcut(event) {
        if (event.altKey || !(event.ctrlKey || event.metaKey) ||
            event.target.closest?.('input,textarea,select,[contenteditable]')) return;
        const key = event.key.toLowerCase();
        if (key !== 'z' && key !== 'y') return;
        event.preventDefault();
        move(key === 'y' || event.shiftKey ? 1 : -1);
    }
    return {reset, record, controls, shortcut};
}
