import {bodyTyping} from './builder-body-text.js?v=1';

// The inspector owns formatting. The preview edits the underlying words,
// including when a visitor would see emphasis or a link around those words.
const copy = [
    ['h1, h2', '.studio-heading-field input', 'Heading on page'],
    ['.builder-block-copy > .lead', '.studio-subheading-field input', 'Subheading on page'],
    ['.builder-block-copy > .content-copy', '.studio-body-field textarea', 'Body text on page'],
    ['.contact-shell .content-copy', '.studio-contact-intro textarea', 'Form introduction on page'],
];
const plain = ':is(:is(' + copy.map(([selector]) => selector).join(',') + '):not(:has(> :not(br))), .builder-block-copy > .content-copy)';

export const canvasTextStyles = `
    [data-canvas-block] ${plain} { cursor: text; }
    @media (hover:hover) {
        [data-canvas-block] ${plain}:hover {
            outline: 1px dashed currentColor;
            outline-offset: 3px;
        }
    }
    [data-canvas-block] [data-canvas-field]:has(> [data-canvas-text]),
    [data-canvas-block] [data-canvas-item]:has([data-canvas-text]) {
        outline: none;
        box-shadow: none;
    }
    [data-canvas-block] textarea[data-canvas-text] {
        display: inline-block;
        vertical-align: top;
        max-width: 100%;
        min-width: min(44px, 4ch);
        min-height: calc(1lh + .28em);
        field-sizing: content;
        /* Room for descenders on tight display fonts, without moving the lines. */
        padding: .14em 0;
        margin: 0 0 -.28em;
        transform: translateY(-.14em);
        border: 0;
        border-radius: 2px;
        background: transparent;
        color: inherit;
        font: inherit;
        letter-spacing: inherit;
        text-align: inherit;
        text-transform: inherit;
        overflow-wrap: anywhere;
        overflow: hidden;
        resize: none;
        outline: 2px solid #c32440;
        outline-offset: 2px;
        box-shadow: 0 0 0 2px white;
    }
`;

function caretOffset(element) {
    const selection = element.ownerDocument.getSelection();
    if (!selection?.focusNode || !element.contains(selection.focusNode)) return element.textContent.length;
    const range = element.ownerDocument.createRange();
    range.selectNodeContents(element);
    range.setEnd(selection.focusNode, selection.focusOffset);
    return range.toString().length;
}

// Touch keyboards often have no Escape or modifier key. Keep these actions
// outside the preview so they stay reachable even for a long paragraph.
function textActions(editor, control, label, complete, format) {
    const bar = document.createElement('div');
    bar.className = 'visual-writing';
    const title = document.createElement('span');
    title.textContent = label;
    bar.append(title);
    if (format) {
        const button = document.createElement('button');
        button.type = 'button';
        button.textContent = 'Format';
        button.setAttribute('aria-label', 'Format body text in settings');
        button.addEventListener('mousedown', event => event.preventDefault());
        button.addEventListener('click', () => format());
        bar.append(button);
    }
    for (const apply of [false, true]) {
        const button = document.createElement('button');
        button.type = 'button';
        button.textContent = apply ? 'Apply' : 'Cancel';
        button.setAttribute('aria-label', apply ? 'Apply text edit' : 'Cancel text edit');
        button.title = apply ? 'Apply text edit (Ctrl or ⌘ + Enter)' : 'Cancel text edit (Esc)';
        // Blur would commit the text before the Cancel click.
        button.addEventListener('mousedown', event => event.preventDefault());
        button.addEventListener('click', () => complete(apply));
        bar.append(button);
    }
    const dialog = control.closest('.visual-editor');
    const summary = dialog.querySelector('.visual-summary');
    const stage = dialog.querySelector('.visual-stage');
    // In a very short phone dock the summary is clipped to make room for
    // the page. Borrow the tool row until the author finishes typing.
    function position() {
        const compact = dialog.querySelector('.visual-dock-bar')?.clientHeight && stage.clientHeight < 220;
        const host = compact ? dialog : summary;
        if (bar.parentElement !== host) host.prepend(bar);
    }
    // Rotating a phone can resize the photos above this field. Reposition
    // only the preview, and leave ordinary scrolling and typing alone.
    const view = editor.ownerDocument.defaultView;
    function reveal() {
        const box = editor.getBoundingClientRect();
        if (box.top >= 4 && box.bottom <= view.innerHeight - 4) return;
        if (box.height >= view.innerHeight && box.top <= 0 && box.bottom >= view.innerHeight) return;
        view.scrollBy({top: box.top - Math.max(4, (view.innerHeight - box.height) / 2), behavior: 'instant'});
    }
    view.addEventListener('resize', reveal);
    const size = new ResizeObserver(position);
    size.observe(stage);
    position();
    return () => {
        view.removeEventListener('resize', reveal);
        size.disconnect();
        bar.remove();
    };
}

// A native textarea keeps browser undo, composition, selection, plain-text
// paste and maxlength local to the gesture. Only a commit touches the draft.
export function createCanvasTextEditor({save, onActiveChange, paragraphs}) {
    let current;

    function text(editor, control) {
        return control.type === 'text' ? editor.value.replace(/\n/g, ' ') : editor.value;
    }

    function mirror(control, value) {
        if (control.value === value) return;
        control.value = value;
        if (control.hasAttribute('data-entry-property')) {
            control.dispatchEvent(new Event('builder:entry-text', {bubbles: true}));
        }
    }

    function finish(apply) {
        if (!current) return;
        const {element, control, original, mirrored, children, editor, resize, scrollTop, buffer} = current;
        current.removeActions();
        current = null;
        resize?.disconnect();
        const value = apply ? text(editor, control) : original;
        const ownsControl = control.isConnected && control.value === mirrored;
        if (ownsControl) mirror(control, value);
        if (ownsControl && value !== original) {
            // Keep multi-step typing local until Apply. Escape discards the
            // buffer, including all intermediate shifts in marked ranges.
            if (buffer && buffer.body === value) {
                const {block} = paragraphs.get(control);
                block.body = value;
                if (buffer.body_marks) block.body_marks = buffer.body_marks;
                else delete block.body_marks;
            }
            element.textContent = value;
            control.dispatchEvent(new Event('input', {bubbles: true}));
        } else {
            element.replaceChildren(...children);
            if (!apply) element.ownerDocument.defaultView?.scrollTo(0, scrollTop);
        }
        onActiveChange?.(false, false);
    }

    function begin(target, block, control) {
        if (!control?.isConnected || control.disabled || control.readOnly || !block.contains(target)) return false;
        if (target === current?.editor) return true;
        const paragraph = paragraphs.get(control);
        if (paragraph) target = target.closest('.builder-block-copy > .content-copy') || target;
        const match = copy.find(([selector, field]) => target.matches(selector) && control.matches(field));
        const property = target.dataset.canvasInline;
        const item = property && property === control.dataset.entryProperty && target.hasAttribute('data-canvas-field')
            && control.closest('[data-editor-entry]:not([hidden])');
        const label = item ? control.closest('.studio-field').querySelector('.studio-label').textContent.trim() + ' on page'
            : match && !target.closest('[data-canvas-entry]') && match[2];
        if (!label || target.querySelector(paragraph ? ':not(br, strong, em, a)' : ':scope > :not(br)')) return false;
        finish(true);
        const original = control.value;
        const singleLine = control.type === 'text';
        const editor = target.ownerDocument.createElement('textarea');
        editor.dataset.canvasText = '';
        editor.setAttribute('aria-label', label);
        editor.setAttribute('aria-description', singleLine
            ? 'Enter applies this text. Escape cancels the edit.'
            : 'Enter starts another line. Tab applies this text. Escape cancels the edit.');
        editor.enterKeyHint = singleLine ? 'done' : 'enter';
        if (control.maxLength >= 0) editor.maxLength = control.maxLength;
        editor.rows = 1;
        editor.value = original;
        const position = caretOffset(target);
        const session = {
            element: target, control, original, mirrored: original, children: [...target.childNodes], editor, dirty: false,
            buffer: paragraph?.block.body_marks ? {body: original, body_marks: paragraph.block.body_marks} : null,
            scrollTop: target.ownerDocument.defaultView.scrollY,
        };
        const typing = session.buffer && bodyTyping(editor, session.buffer);
        current = session;
        function format(action) {
            if (current !== session) return;
            const {selectionStart, selectionEnd} = editor;
            finish(true);
            control.focus();
            control.setSelectionRange(selectionStart, selectionEnd);
            const tools = control.closest('.studio-copy').querySelector('[data-body-format]');
            tools?.scrollIntoView({block: 'nearest'});
            if (action) tools?.querySelector('[data-format="' + action + '"]:not([hidden])')?.click();
        }
        session.removeActions = textActions(editor, control, label, apply => {
            if (current !== session) return;
            finish(apply);
            control.focus();
        }, paragraph ? format : null);
        target.replaceChildren(editor);

        const fit = () => {
            editor.style.height = 'auto';
            editor.style.height = editor.scrollHeight + 'px';
        };
        if (!CSS.supports('field-sizing: content')) {
            editor.style.width = '100%';
            session.resize = new ResizeObserver(fit);
            session.resize.observe(target);
            editor.addEventListener('input', fit);
            fit();
        }
        editor.addEventListener('input', () => {
            if (current !== session) return;
            // Keep the inspector in view without dispatching draft changes or
            // overwriting a value the owner has since replaced.
            const value = text(editor, control);
            if (control.value === session.mirrored) {
                typing?.(value);
                mirror(control, value);
                session.mirrored = value;
            }
            const dirty = value !== original;
            if (dirty === session.dirty) return;
            session.dirty = dirty;
            onActiveChange?.(true, dirty);
        });
        editor.addEventListener('blur', event => {
            if (current !== session) return;
            // Dismissing a leave prompt in Firefox can report blur while the
            // textarea still owns focus. Keep its selection and native undo.
            const doc = editor.ownerDocument;
            if (!event.relatedTarget && doc.activeElement === editor && doc.hasFocus()) return;
            finish(true);
        });
        // Some software keyboards send a line break with no Enter keydown.
        editor.addEventListener('beforeinput', event => {
            if (!singleLine || event.isComposing || event.inputType !== 'insertLineBreak') return;
            event.preventDefault();
            finish(true);
            control.focus();
        });
        editor.addEventListener('keydown', event => {
            if (event.isComposing || event.keyCode === 229) return;
            const modifier = event.ctrlKey || event.metaKey;
            if (paragraph && modifier && !event.shiftKey && !event.altKey && editor.selectionStart !== editor.selectionEnd) {
                const key = {b:'bold', i:'italic', k:'link'}[event.key.toLowerCase()];
                if (key && (key !== 'link' || !control.closest('.visual-no-links'))) {
                    event.preventDefault();
                    event.stopPropagation();
                    if (!event.repeat) format(key);
                    return;
                }
            }
            const shortcut = modifier && event.key.toLowerCase() === 's';
            const enter = event.key === 'Enter' && (singleLine || modifier);
            if (!shortcut && !enter && event.key !== 'Escape') return;
            event.preventDefault();
            event.stopPropagation();
            finish(event.key !== 'Escape');
            control.focus();
            if (shortcut) save();
        });
        onActiveChange?.(true, false);
        if (item) control.scrollIntoView({block: 'nearest'});
        editor.focus({preventScroll: true});
        editor.setSelectionRange(position, position);
        return true;
    }

    return {
        begin,
        commit: () => finish(true),
        cancel: () => finish(false),
        get active() { return !!current; },
        get dirty() { return !!current?.dirty; },
    };
}
