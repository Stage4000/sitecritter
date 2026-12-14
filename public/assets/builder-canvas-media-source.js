// Keep the editor's form and release tokens out of Media requests. The only
// paths a response may supply are this service's managed public image paths.
const positive = n => Number.isSafeInteger(n) && n > 0;
const text = s => typeof s === 'string' && s.length <= 1020 && [...s].length <= 255 && !/[\0-\x1f\x7f]/.test(s);

export function mediaSource(form) {
    const service = Number(form.dataset.serviceId);
    if (!positive(service)) return null;
    const endpoint = '/services/' + service + '/media/picker';
    const local = new RegExp('^/uploads/service-' + service + '/[A-Za-z0-9_-]+\\.(?:png|jpe?g|gif|webp)$', 'i');
    const unavailable = 'Site images could not be loaded. Try again or open Media in a new tab.';
    const uncertain = 'Upload not confirmed. Check Site images before uploading again.';

    async function request(signal, query, body) {
        let response, data;
        const message = body ? uncertain : unavailable;
        const request = new AbortController();
        const abort = () => request.abort();
        const timeout = setTimeout(abort, body ? 60000 : 15000);
        signal.addEventListener('abort', abort, {once: true});
        try {
            response = await fetch(endpoint + query, {
                method: body ? 'POST' : 'GET', headers: {Accept: 'application/json'},
                signal: request.signal, body, mode: 'same-origin', credentials: 'same-origin', cache: 'no-store', redirect: 'error',
            });
            if (response.headers.get('Content-Type')?.split(';')[0].trim() === 'application/json') {
                data = await response.json();
            }
        } catch {
            throw new Error(message);
        } finally {
            clearTimeout(timeout);
            signal.removeEventListener('abort', abort);
        }
        if (!response.ok && text(data?.error) && data.error) throw new Error(data.error);
        if (response.status !== 200 || data?.service !== service) throw new Error(message);
        return data;
    }

    function valid(asset) {
        return positive(asset?.id) && text(asset.original_name) && text(asset.alt_text)
            && typeof asset.public_path === 'string' && local.test(asset.public_path);
    }

    async function search(query, before, signal) {
        const params = new URLSearchParams();
        if (query) params.set('q', query);
        if (before) params.set('before', before);
        const {assets, nextBefore} = await request(signal, params.size ? '?' + params : '');
        if (!Array.isArray(assets) || assets.length > 24
            || (nextBefore !== null && (!positive(nextBefore) || nextBefore !== assets.at(-1)?.id))) {
            throw new Error(unavailable);
        }
        // Missing files and invalid historic paths may still occupy cursor
        // positions. Never point an image element at an unverified URL.
        const results = [];
        let last = before;
        for (const item of assets) {
            if (!positive(item?.id) || (last && item.id >= last)) throw new Error(unavailable);
            last = item.id;
            if (item.available === false) continue;
            if (!valid(item) || item.available !== true) throw new Error(unavailable);
            results.push(item);
        }
        return {results, nextBefore, missing: assets.length - results.length};
    }

    async function upload(file, description, signal) {
        const token = form.elements.namedItem('_csrf')?.value;
        if (!token) throw new Error('Refresh your session before uploading.');
        const body = new FormData();
        body.append('_csrf', token);
        body.append('asset', file);
        body.append('alt_text', description);
        const {asset, reused} = await request(signal, '', body);
        if (!valid(asset) || typeof reused !== 'boolean') throw new Error(uncertain);
        return {asset, reused};
    }

    return {search, upload};
}
