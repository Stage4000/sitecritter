import {photoPalette} from './builder-photo-palette.js?v=1';

// Inspect only images already present in this editor's active preview. No new
// image requests, including for lazy, external, or broken images.
export function photosIn(doc, service, thumbnail) {
    if (!/^[1-9]\d*$/.test(service)) return [];
    const allowed = new RegExp('^/(?:assets/builder-demos|uploads/service-' + service + ')/[a-z0-9_-]+\\.(?:jpe?g|png|gif|webp)$', 'i');
    const photos = new Map();
    const images = Array.from(doc?.querySelectorAll('body > header img, body > main img, body > footer img') || []);
    if (thumbnail) images.unshift(thumbnail);
    for (const image of images) {
        if (!image.complete || !image.naturalWidth || !image.currentSrc || !image.getClientRects().length) continue;
        let url;
        try { url = new URL(image.currentSrc); }
        catch { continue; }
        if (url.origin !== location.origin || !allowed.test(url.pathname) || photos.has(url.href)) continue;
        const name = image === thumbnail ? 'Selected photo' : image.alt.trim() || (image.closest('header') ? 'Site logo' : 'Page photo');
        photos.set(url.href, {image, url: url.href, name});
    }
    return [...photos.values()];
}

// Use a bounded snapshot for both the color suggestions and the point picker.
// Freezing the image also keeps the sampled frame stable for animated images.
export function snapshot(image) {
    const width = image.naturalWidth || image.width;
    const height = image.naturalHeight || image.height;
    const scale = Math.min(1, 1600 / Math.max(width, height));
    const canvas = document.createElement('canvas');
    canvas.width = Math.max(1, Math.round(width * scale));
    canvas.height = Math.max(1, Math.round(height * scale));
    canvas.getContext('2d').drawImage(image, 0, 0, canvas.width, canvas.height);
    return canvas;
}

export function suggestions(canvas) {
    const copy = document.createElement('canvas');
    copy.width = Math.min(96, canvas.width);
    copy.height = Math.min(96, canvas.height);
    const context = copy.getContext('2d');
    context.imageSmoothingEnabled = false;
    context.drawImage(canvas, 0, 0, copy.width, copy.height);
    return photoPalette(context.getImageData(0, 0, copy.width, copy.height).data);
}

export async function readPhoto(file) {
    if (!file.size || file.size > 2 * 1024 * 1024) throw new Error('Invalid file size');
    const bytes = new Uint8Array(await file.slice(0, 12).arrayBuffer());
    const signature = String.fromCharCode(...bytes);
    if (!signature.startsWith('\xff\xd8\xff') && !signature.startsWith('\x89PNG\r\n\x1a\n') &&
        !(signature.startsWith('RIFF') && signature.endsWith('WEBP'))) throw new Error('Unsupported image');
    const bitmap = await createImageBitmap(file);
    try {
        return snapshot(bitmap);
    } finally {
        bitmap.close();
    }
}
