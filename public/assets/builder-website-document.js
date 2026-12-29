import {renderedIcon} from './builder-site-icon.js?v=1';

// A checked release is visitor HTML. Parse it in an inactive document, never
// the control panel. Only bundled files may be loaded by the sandboxed copy.
const policy = "default-src 'none'; style-src 'unsafe-inline'; img-src blob: data:; font-src blob:; base-uri 'none'; form-action 'none'";
const mime = {webp: 'image/webp', jpg: 'image/jpeg', jpeg: 'image/jpeg', gif: 'image/gif', png: 'image/png', woff2: 'font/woff2'};
const pathKey = path => path === '/' ? path : path.replace(/\/$/, '');

export function websiteSnapshot(data) {
    const {origin, pages, redirects, assets} = data;
    const byPath = new Map(pages.map(page => [page.path, page]));
    const moved = new Map(redirects.map(rule => [rule.from, pathKey(rule.to)]));
    const files = new Map();
    if (!/^[a-f0-9]{64}$/.test(data.id) || new URL(origin).origin !== origin || !origin.startsWith('https://')
        || !byPath.has('/') || byPath.size !== pages.length
        || pages.some(page => !/^[1-9]\d*$/.test(page.id) || typeof page.html !== 'string')) {
        throw new Error('Incomplete website preview');
    }

    function file(path) {
        if (!Object.hasOwn(assets, path)) return null;
        if (!files.has(path)) {
            const type = mime[path.split('.').at(-1)];
            if (!type) return null;
            const bytes = Uint8Array.from(atob(assets[path]), byte => byte.charCodeAt(0));
            files.set(path, URL.createObjectURL(new Blob([bytes], {type})));
        }
        return files.get(path);
    }

    function destination(raw, current) {
        if (!raw) return null;
        try {
            const base = new URL(current === '/' ? '/' : current + '/', origin);
            const url = new URL(raw, base);
            if (url.origin !== origin || url.username || url.password || url.protocol !== 'https:') return null;
            const path = pathKey(url.pathname);
            const page = byPath.get(moved.get(path) || path);
            if (!page) return null;
            return {page, fragment: decodeURIComponent(url.hash.slice(1)), redirected: path !== page.path};
        } catch {
            return null;
        }
    }

    function parse(page) {
        const doc = document.implementation.createHTMLDocument('');
        doc.documentElement.innerHTML = page.html;
        // Assigning innerHTML deliberately skips the outer html element.
        doc.documentElement.lang = page.html.match(/<html lang="([a-z0-9-]+)"/i)?.[1] || 'en';
        return doc;
    }

    function thumbnail(page) {
        if (!page.html.includes('/media/')) return null;
        const cover = parse(page).querySelector('main img[src^="/media/"]');
        return cover && file(cover.getAttribute('src'));
    }

    // Some scriptless frames also block listeners installed by the parent.
    // Rebuild only native photo controls for matching, bundled image pairs.
    // Never enable an existing button or copy an action from the release.
    function addPhotoControls(doc) {
        function button(name, target, symbol) {
            const node = doc.createElement('button');
            node.type = 'button';
            node.setAttribute('aria-label', name);
            node.setAttribute('popovertarget', target);
            const icon = doc.createElement('span');
            icon.textContent = symbol;
            node.append(icon);
            return node;
        }

        for (const grid of doc.querySelectorAll('main [data-builder-block] .gallery-grid')) {
            const tiles = grid.querySelectorAll(':scope > .gallery-card');
            tiles.forEach((tile, index) => {
                const trigger = tile.querySelector(':scope > button.gallery-zoom');
                const id = trigger?.getAttribute('popovertarget');
                if (!id || !/^gallery-[1-9]\d*-photo-[1-9]\d*$/.test(id)) return;
                const image = tile.querySelector(':scope > img');
                const panel = doc.getElementById(id);
                const close = panel?.querySelector(':scope > .gallery-bar > button');
                if (!image?.src.startsWith('blob:') || !close || !panel.matches('div[popover][data-gallery-view]')
                    || panel.parentElement !== grid.parentElement
                    || panel.querySelector(':scope > img')?.src !== image.src) return;
                const open = button('Enlarge photo ' + (index + 1) + ' of ' + tiles.length, id, '↗');
                open.className = 'gallery-zoom';
                open.setAttribute('aria-haspopup', 'dialog');
                if (tile.querySelector(':scope > .gallery-caption')?.id === id + '-caption') {
                    open.setAttribute('aria-describedby', id + '-caption');
                }
                const dismiss = button('Close photo', id, '×');
                dismiss.setAttribute('popovertargetaction', 'hide');
                dismiss.autofocus = true;
                close.replaceWith(dismiss);
                trigger.replaceWith(open);
            });
        }
    }

    function documentFor(page) {
        const doc = parse(page);
        if (!doc.querySelector('main')) throw new Error('Missing preview page');
        const icon = renderedIcon(doc);
        doc.querySelectorAll('script, noscript, link, base, meta[http-equiv], iframe, object, embed, source, video, audio').forEach(el => el.remove());
        const meta = doc.createElement('meta');
        meta.httpEquiv = 'Content-Security-Policy';
        meta.content = policy;
        doc.head.prepend(meta);

        for (const style of doc.querySelectorAll('style')) {
            style.textContent = style.textContent.replace(/url\((\/fonts\/[a-f0-9]{64}\.woff2)\)/g,
                (_, path) => 'url(' + (file(path) || '') + ')');
        }
        for (const image of Array.from(doc.images)) {
            image.removeAttribute('srcset');
            const src = file(image.getAttribute('src'));
            if (src) image.src = src;
            else {
                const note = doc.createElement('span');
                note.textContent = 'External image hidden in preview';
                note.style.cssText = 'display:grid;place-items:center;min-height:7rem;padding:1rem;background:#f4f2f1;color:#3b3638;text-align:center';
                image.replaceWith(note);
            }
        }
        // Preserve the layout without providing a place to type or a target
        // for submit, autofill, a mail app or the customer support widget.
        for (const form of Array.from(doc.forms)) {
            const box = doc.createElement('div');
            box.className = form.className;
            box.append(...form.childNodes);
            form.replaceWith(box);
        }
        for (const input of doc.querySelectorAll('input,button,textarea,select')) {
            if (input.type === 'hidden') input.remove();
            else input.inert = true;
        }
        addPhotoControls(doc);
        const links = [];
        for (const anchor of doc.querySelectorAll('a')) {
            const target = destination(anchor.getAttribute('href'), page.path);
            anchor.removeAttribute('href');
            anchor.removeAttribute('target');
            anchor.removeAttribute('ping');
            anchor.setAttribute('role', 'link');
            anchor.dataset.previewLink = String(links.push(target) - 1);
            if (target) {
                anchor.tabIndex = 0;
                anchor.style.cursor = 'pointer';
            } else {
                anchor.setAttribute('aria-disabled', 'true');
                anchor.title = 'This link is outside the website preview';
                anchor.style.cursor = 'not-allowed';
            }
        }
        return {html: '<!doctype html>' + doc.documentElement.outerHTML, links, icon};
    }

    return {
        id: data.id, host: new URL(origin).host, pages, home: byPath.get('/'), documentFor, thumbnail,
        dispose() {
            for (const url of files.values()) URL.revokeObjectURL(url);
            files.clear();
        },
    };
}
