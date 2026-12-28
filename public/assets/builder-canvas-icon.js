import {renderedIcon} from './builder-site-icon.js?v=1';
import {iconCrop} from './builder-canvas-icon-crop.js?v=1';

const initials = value => /^[\p{L}\p{N}]{1,2}$/u.test(value);

export function validIcon(icon, panel) {
    if (typeof icon?.value !== 'string') return false;
    if (icon.type === 'picture') {
        if (Object.keys(icon).length !== 2 || icon.value.length !== 21848) return false;
        try {
            const raw = atob(icon.value);
            if (raw.length !== 16384 || btoa(raw) !== icon.value) return false;
            for (let i = 3; i < raw.length; i += 4) if (raw.charCodeAt(i)) return true;
        } catch { return false; }
        return false;
    }
    if (Object.keys(icon).length !== 4 || !['soft','circle','square'].includes(icon.shape)
        || typeof icon.color !== 'string' || !/^(?:accent|#[\da-f]{6})$/.test(icon.color)) return false;
    if (icon.type === 'initials') return initials(icon.value);
    return icon.type === 'symbol' && Array.from(panel.querySelectorAll('[data-icon-symbol]'))
        .some(button => button.dataset.iconSymbol === icon.value);
}

function suggestion(name) {
    const words = name.match(/[\p{L}\p{N}]+/gu) || [];
    const first = word => Array.from(word)[0];
    return Array.from(words.slice(0, 2).map(first).join('').toUpperCase()).slice(0, 2).join('');
}

export function iconFields(context) {
    const {find, all, choose, edit} = context;
    const text = find('[data-icon-text]');
    const status = find('[data-icon-status]');
    const error = find('[data-icon-error]');
    const remove = find('[data-icon-remove]');
    const dismiss = find('[data-icon-dismiss]');
    const pin = find('.site-icon-pin');
    const matchPage = find('[data-icon-page]');
    const page = context.form.elements.namedItem('accent_color').value.toLowerCase();
    const pageColor = /^#[a-f0-9]{6}$/.test(page) ? page : '';
    matchPage.style.setProperty('--page-color', pageColor);
    const color = find('[data-icon-color]');
    const accent = find('[data-icon-accent]');
    const preview = find('[data-icon-preview]');
    const use = find('[data-icon-use]');
    let draft, mode, proposed;
    let issue = '';
    let loading = false;
    const crop = iconCrop(context, {
        change: icon => apply(icon, false),
        loading() {
            loading = true;
            sync();
            context.controls();
        },
        reject: problem,
    });

    function problem(message) {
        loading = false;
        issue = message;
        edit(false);
    }

    function apply(icon, immediate = true) {
        loading = false;
        issue = '';
        if (icon) draft.icon = icon;
        else delete draft.icon;
        edit(immediate);
    }

    function switchTo(next) {
        if (mode === next && !issue && !loading) return;
        crop.cancel();
        mode = next;
        if (issue || loading) {
            text.value = draft.icon?.type === 'initials' ? draft.icon.value : proposed;
            problem('');
        } else sync();
    }
    for (const option of all('[data-icon-mode]')) {
        option.addEventListener('click', () => switchTo(option.dataset.iconMode));
    }
    function mark(value, immediate) {
        // A new mark starts with the color of the page being edited. Pin
        // that choice site-wide so the tab never changes across pages.
        const pageDefault = draft.source === 'page' && pageColor && pageColor !== draft.color;
        const {shape = 'soft', color = pageDefault ? pageColor : 'accent'} = draft.icon || {};
        apply({type: mode, value, shape, color}, immediate);
    }
    function monogram(immediate) {
        if (!initials(text.value)) return problem('Enter one or two letters or digits for your icon.');
        mark(text.value, immediate);
    }
    text.addEventListener('input', () => monogram(false));
    text.addEventListener('keydown', event => {
        if (event.key !== 'Enter' || event.isComposing) return;
        event.preventDefault();
        monogram(true);
    });
    use.addEventListener('click', () => {
        monogram(true);
        if (issue) text.focus();
    });
    for (const button of all('[data-icon-symbol]')) {
        button.addEventListener('click', () => mark(button.dataset.iconSymbol, true));
    }
    for (const button of all('[data-icon-shape]')) {
        button.addEventListener('click', () => apply({...draft.icon, shape: button.dataset.iconShape}));
    }
    matchPage.addEventListener('click', () => apply({...draft.icon, color: pageColor}));
    accent.addEventListener('click', () => apply({...draft.icon, color: 'accent'}));
    color.addEventListener('input', () => apply({...draft.icon, color: color.value}, false));
    dismiss.addEventListener('click', () => {
        switchTo(draft.icon?.type || 'initials');
        find('[data-icon-mode][aria-pressed=true]').focus();
    });
    remove.addEventListener('click', () => {
        crop.cancel();
        text.value = proposed;
        apply(null);
        find('[data-icon-mode][aria-pressed=true]').focus();
    });

    function sync() {
        const icon = draft.icon;
        choose('[data-icon-mode]', 'iconMode', mode);
        for (const section of all('[data-icon-section]')) section.hidden = section.dataset.iconSection !== mode;
        choose('[data-icon-symbol]', 'iconSymbol', icon?.type === 'symbol' ? icon.value : '');
        choose('[data-icon-shape]', 'iconShape', icon?.shape);
        remove.hidden = !icon || !!issue || loading;
        dismiss.hidden = !issue && !loading;
        find('[data-icon-browse]').textContent = loading ? 'Preparing image…' : 'Choose image';
        find('[data-icon-background]').hidden = !icon || icon.type !== mode || mode === 'picture' || !!issue;
        const follows = icon?.color === 'accent';
        accent.setAttribute('aria-pressed', String(follows));
        const copied = !!pageColor && icon?.color === pageColor;
        matchPage.hidden = !pageColor || (!copied && pageColor === draft.color);
        matchPage.setAttribute('aria-pressed', String(copied));
        color.value = (!follows && icon?.color) || draft.color;
        find('[data-icon-color-note]').textContent = follows
            ? 'Follows your site accent when you change looks.'
            : copied ? 'Copies the current page color to the icon on every page.'
                : 'Keeps ' + color.value.toUpperCase() + ' even when you change looks.';
        text.setAttribute('aria-invalid', String(!!issue && mode === 'initials'));
        error.hidden = !issue;
        error.textContent = issue;
    }

    // Both tab samples use the actual image from the selected preview.
    // Switching between the saved and unsaved design never edits the draft.
    async function connect(doc, design, request) {
        const url = renderedIcon(doc);
        const icon = design.icon;
        const mime = icon?.type === 'picture' ? 'image/png' : 'image/svg+xml';
        if (url === null || !!url !== !!icon) return false;
        if (icon) {
            if (!url.startsWith('data:' + mime + ';base64,')) return false;
            const decoded = new Image();
            decoded.src = url;
            await decoded.decode();
            if (request.aborted || decoded.naturalWidth !== 64 || decoded.naturalHeight !== 64) return false;
        }
        for (const label of all('[data-icon-preview] b, .site-icon-pin b')) label.textContent = doc.title;
        for (const image of all('[data-icon-preview] img, .site-icon-pin img')) {
            image.hidden = !icon;
            if (icon) image.src = url;
            else image.removeAttribute('src');
        }
        preview.querySelector('.site-icon-tile svg').style.display = icon ? 'none' : '';
        const description = !icon ? 'No site icon' : icon.type === 'picture' ? 'Custom image' :
            icon.type === 'initials' ? 'Initials · ' + icon.value : 'Symbol · ' + icon.value;
        status.textContent = description;
        preview.setAttribute('aria-label', description + ' in light and dark tabs for ' + doc.title);
    }

    return {
        install(snapshot, copy) {
            crop.cancel();
            loading = false;
            issue = '';
            draft = copy;
            mode = draft.icon?.type || 'initials';
            proposed = suggestion(snapshot.name);
            text.value = mode === 'initials' && draft.icon ? draft.icon.value : proposed;
        },
        busy: () => loading,
        ready(value, failed) {
            const busy = !value && !failed && !issue;
            pin.hidden = preview.hidden = !!failed;
            pin.setAttribute('aria-busy', String(busy));
            preview.setAttribute('aria-busy', String(busy));
            if (!value) status.textContent = issue ? 'Check icon' : failed ? 'Preview unavailable' : 'Waiting for preview';
        },
        validation: () => issue,
        sync, connect,
    };
}
