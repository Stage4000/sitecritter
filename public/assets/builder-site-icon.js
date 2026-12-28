// Read from an inactive document or a canvas preview. Never copy the
// visitor's <link> into the editor or resolve an address against its origin.
// Empty string means no mark. Null means the mark could not be verified.
export function renderedIcon(doc) {
    const links = doc.head.querySelectorAll('link[rel="icon"]');
    if (!links.length) return '';
    if (links.length !== 1) return null;
    const link = links[0];
    const type = link.getAttribute('type');
    const size = link.getAttribute('sizes');
    if (!(type === 'image/png' && size === '64x64') && !(type === 'image/svg+xml' && size === 'any')) return null;
    const prefix = 'data:' + type + ';base64,';
    const url = link.getAttribute('href') || '';
    if (url.length > 24000 || !url.startsWith(prefix)) return null;
    const data = url.slice(prefix.length);
    return data.length % 4 === 0 && /^[a-zA-Z0-9+/]+={0,2}$/.test(data) ? url : null;
}
