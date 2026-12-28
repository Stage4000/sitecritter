import { lstatSync, readdirSync, readFileSync } from 'node:fs';
import { join } from 'node:path';

// Take one snapshot of the public UI files. A request can only select an
// existing entry. It must never determine which path we read from disk.
export function snapshotUiAssets(root) {
    const files = new Map();
    const folders = [
        ['assets', /^[a-z0-9-]+\.(?:css|js)$/],
        ['assets/scenes', /^sitecritter-[a-z0-9-]+\.webp$/],
        ['assets/builder-demos', /^[a-z0-9-]+\.webp$/],
        ['support', /^(?:[a-z0-9-]+\.(?:css|js)|critter-support-[a-z0-9-]+\.webp)$/],
    ];
    for (const [folder, allowed] of folders) {
        const directory = join(root, 'public', folder);
        if (!lstatSync(directory).isDirectory()) throw new Error('Invalid screenshot source folder ' + folder);
        const entries = readdirSync(directory, {withFileTypes: true}).filter(entry => entry.isFile());
        for (const name of entries.map(entry => entry.name).sort()) {
            if (!allowed.test(name)) continue;
            const type = name.endsWith('.css') ? 'stylesheet' : name.endsWith('.js') ? 'script' : 'image';
            const contentType = {stylesheet: 'text/css', script: 'text/javascript', image: 'image/webp'}[type];
            files.set('/' + folder + '/' + name, {type, contentType, body: readFileSync(join(directory, name))});
        }
    }
    return files;
}

export function localUiResponse(files, origin, url, resourceType) {
    // Builder previews use the synthetic platform origin for bundled demo art.
    const demo = url.origin === 'https://platform.example.test'
        && resourceType === 'image' && url.pathname.startsWith('/assets/builder-demos/');
    if (url.origin !== origin && !demo) return null;
    const asset = files.get(url.pathname);
    if (!asset || asset.type !== resourceType) return null;
    return {body: asset.body, contentType: asset.contentType};
}

// Render the unassigned staff inbox and the unconfigured customer widget.
// These are separate, read-only fixture states with no tickets or saved choices.
export function supportRead(entry, request, origin) {
    if (request.method() !== 'GET' || request.resourceType() !== 'fetch') return null;
    if (entry.view === 'admin/support-inbox' && entry.role === 'admin'
        && request.url() === origin + '/support-api.php?action=workspaces&workspace=0') {
        return {user_id: 1, workspaces: [], legacy_workspace_setup: false, assigned_configuration: false};
    }
    if (entry.view === 'customer/builder-support-widget' && entry.role === 'customer'
        && request.url() === origin + '/services/10/builder/support') {
        return {
            user_id: 2, service_id: 10, website_id: 20, version: 0, csrf: 'read-only-fixture',
            origin: null, choices: [], selected: 0, configured: false, has_more: false,
        };
    }
    return null;
}

export async function inspectRenderedPage(page, timeout = 10000) {
    // A hidden or below-the-fold lazy image can otherwise wait forever for
    // scrolling. Require actual decoding before accepting any capture.
    return page.evaluate(async timeout => {
        // The empty product photo picker keeps a hidden <img> with no source
        // until a file is chosen. Never ignore a visible or sourced image.
        const images = [...document.images].filter(image =>
            image.currentSrc || !image.matches('[data-product-photo-preview][hidden]:not([src]):not([srcset])'));
        for (const image of images) image.loading = 'eager';
        let timer;
        try {
            const deadline = new Promise((_, reject) => {
                timer = setTimeout(() => reject(new Error('Timed out waiting for fonts or images')), timeout);
            });
            const ready = async () => {
                await document.fonts.ready;
                await Promise.all(images.map(image => image.decode()));
                await new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve)));
            };
            await Promise.race([ready(), deadline]);
            return {
                body_height: document.body.scrollHeight,
                body_width: document.body.scrollWidth,
                horizontal_overflow: document.documentElement.scrollWidth > innerWidth,
                headings: document.querySelectorAll('h1,h2').length,
                broken_images: images.filter(image => !image.complete || image.naturalWidth === 0).length,
                text_length: document.body.innerText.trim().length,
            };
        } finally {
            clearTimeout(timer);
        }
    }, timeout);
}
