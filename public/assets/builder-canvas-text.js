// Only plain, top-level copy has a one-to-one mapping to a block field.
// Lists, links, columns and structured entries stay in the inspector.
const copy = [
    ['h1, h2', '.studio-heading-field input', 'Heading on page'],
    ['.builder-block-copy > .lead', '.studio-subheading-field input', 'Subheading on page'],
    ['.builder-block-copy > .content-copy', '.studio-body-field textarea', 'Body text on page'],
    ['.contact-shell .content-copy', '.studio-contact-intro textarea', 'Form introduction on page'],
];
const plain = ':is(' + copy.map(([selector]) => selector).join(',') + '):not(:has(> :not(br)))';

export const canvasTextStyles = `
    [data-canvas-block] ${plain} { cursor: text; }
    @media (hover:hover) {
        [data-canvas-block] ${plain}:hover {
            outline: 1px dashed currentColor;
            outline-offset: 3px;
        }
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

// A native textarea keeps browser undo, composition, selection, plain-text
// paste and maxlength local to the gesture. Only a commit touches the draft.
export function createCanvasTextEditor({save, onActiveChange}) {
    let current;

    function text(editor, control) {
        return control.type === 'text' ? editor.value.replace(/\n/g, ' ') : editor.value;
    }

    function finish(apply) {
        if (!current) return;
        const {element, control, original, mirrored, children, editor, resize, scrollTop} = current;
        current = null;
        resize?.disconnect();
        const value = apply ? text(editor, control) : original;
        const ownsControl = control.isConnected && control.value === mirrored;
        if (ownsControl) control.value = value;
        if (ownsControl && value !== original) {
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
        const match = copy.find(([selector, field]) => target.matches(selector) && control.matches(field));
        if (!match || target.querySelector(':scope > :not(br)') || target.closest('[data-canvas-entry]')) return false;
        finish(true);
        const original = control.value;
        const singleLine = control.type === 'text';
        const editor = target.ownerDocument.createElement('textarea');
        editor.dataset.canvasText = '';
        editor.setAttribute('aria-label', match[2]);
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
            scrollTop: target.ownerDocument.defaultView.scrollY,
        };
        current = session;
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
                control.value = value;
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
