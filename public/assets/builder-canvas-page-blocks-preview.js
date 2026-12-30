import {fitPreview, makeReadOnly, previewFrame} from './builder-canvas-preview.js?v=photo-stack-release-composed-20261230';

// One sandbox per source, regardless of block count. The original sections
// are inert and the buttons reference indices in the verified block array.
const style = `
    body { background: var(--copy-paper); }
    body > header, body > footer, .builder-page-title { display: none !important; }
    body > main { margin: 0; padding: 0; }
    .copy-row {
        position: relative;
        isolation: isolate;
        overflow: hidden;
        border-radius: var(--copy-radius);
        background: #fff;
        margin: 0 0 var(--copy-gap);
    }
    .copy-row > button {
        display: flex;
        align-items: center;
        justify-content: space-between;
        column-gap: var(--copy-gap);
        width: 100%;
        min-height: calc(var(--copy-size) * 1.38);
        padding: calc(var(--copy-gap) / 2) var(--copy-gap);
        border: 0;
        border-radius: 0;
        font: 600 calc(var(--copy-size) * .39)/1.35 system-ui, sans-serif;
        color: var(--studio-ink);
        background: var(--studio-surface);
    }
    .copy-row > button::before { content: attr(data-type); }
    /* Keep the whole section selectable without covering its heading. */
    .copy-row > button::after {
        content: "";
        position: absolute;
        inset: 0;
        z-index: 1;
        cursor: pointer;
        border-radius: var(--copy-radius);
        box-shadow: inset 0 0 0 1px #726d802e;
    }
    .copy-row > button:enabled > span {
        display: grid;
        place-items: center;
        height: var(--copy-size);
        min-width: var(--copy-size);
        font-size: calc(var(--copy-size) * .55);
        border-radius: var(--copy-size);
        background: var(--studio-wash);
    }
    .copy-row > button:disabled::after { cursor: not-allowed; background: #15131a1a; }
    .copy-row > button:disabled span { text-align: end; font-weight: 400; }
    .copy-row > button:is(:focus-visible,:enabled:hover,[aria-pressed=true])::after {
        outline: var(--copy-line) solid var(--studio-accent);
        outline-offset: calc(-1 * var(--copy-line));
        box-shadow: inset 0 0 0 calc(1.45 * var(--copy-line)) var(--studio-surface);
    }
    .copy-row > button:focus-visible > span { outline: 2px solid var(--studio-ink); outline-offset: 2px; }
    .copy-row > button[aria-pressed=true] > span {
        background: var(--studio-accent);
        color: var(--studio-active);
        font-size: calc(var(--copy-size) * .45);
    }
    @media (forced-colors: active) {
        .copy-row > button[aria-pressed=true]::after { outline: 5px solid Highlight; outline-offset: -5px; }
    }
`;

export function pageBlockPreview({viewport, signal, shortcuts}) {
    let frame;
    function resize() {
        const width = viewport.clientWidth;
        if (!width || !frame) return;
        const size = width < 480 ? 'fit' : '960';
        fitPreview(viewport, size);
        const root = frame.contentDocument?.documentElement;
        if (!root) return;
        const scale = Number(viewport.style.getPropertyValue('--frame-scale'));
        for (const [name, px] of Object.entries({gap: 12, radius: 10, size: 34, line: 3})) {
            root.style.setProperty('--copy-' + name, px / scale + 'px');
        }
    }
    const observer = new ResizeObserver(resize);
    observer.observe(viewport);
    signal.addEventListener('abort', () => observer.disconnect(), {once: true});

    function clear() {
        frame = null;
        viewport.replaceChildren();
    }

    async function show({html, photos}, blocks, active) {
        const next = frame = previewFrame('Choose blocks to copy');
        const loaded = new Promise(resolve => {
            next.addEventListener('load', resolve, {once: true});
            active.addEventListener('abort', resolve, {once: true});
        });
        next.srcdoc = html;
        viewport.replaceChildren(next);
        await loaded;
        if (active.aborted || frame !== next) return;
        const doc = next.contentDocument;
        if (!doc?.querySelector('main') || doc.querySelector('script,form,iframe')) throw new Error('preview');
        makeReadOnly(doc, photos);
        doc.addEventListener('keydown', shortcuts);
        const css = doc.createElement('style');
        css.textContent = style;
        doc.head.append(css);
        const theme = getComputedStyle(viewport);
        doc.documentElement.style.setProperty('--copy-paper', theme.backgroundColor);
        for (const name of ['--studio-ink', '--studio-wash', '--studio-surface', '--studio-active', '--studio-accent']) {
            doc.documentElement.style.setProperty(name, theme.getPropertyValue(name));
        }
        const choices = [];
        const indices = new Set();
        for (const section of doc.querySelectorAll('main [data-canvas-block]')) {
            const i = Number(section.dataset.canvasBlock);
            if (!Number.isInteger(i) || !blocks[i] || indices.has(i) ||
                blocks[i].style.layout !== section.dataset.layout) throw new Error('preview');
            indices.add(i);
            const card = doc.createElement('div');
            card.className = 'copy-row';
            const button = doc.createElement('button');
            button.type = 'button';
            button.dataset.sourceBlock = String(i);
            button.append(doc.createElement('span'));
            section.inert = true;
            section.replaceWith(card);
            card.append(button, section);
            choices.push({i, button, photo: section.querySelector('img')?.src});
        }
        resize();
        return choices;
    }
    return {clear, show};
}
