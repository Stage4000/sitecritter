// History is read on demand. Keep the version at open time, even if a
// different tab saves or the customer changes accounts in the meantime.
export function historyReader(form, identity, revision, names) {
    const service = form.dataset.serviceId;
    const page = form.dataset.pageId;
    const endpoint = '/services/' + service + '/builder/pages/' + page + '/history';
    const id = value => typeof value === 'string' && /^[1-9]\d{0,18}$/.test(value);
    const unavailable = () => new Error('History could not be verified. Try again.');
    const token = form.elements.namedItem('_csrf').value;

    async function load(signal, fields) {
        if (![service, page, revision].every(id)) throw unavailable();
        const response = await fetch(endpoint, {
            method: 'POST', mode: 'same-origin', credentials: 'same-origin', redirect: 'error',
            headers: {Accept: 'application/json'}, cache: 'no-store', signal,
            body: new URLSearchParams({_csrf: token, identity, revision, ...fields}),
        });
        if (response.status === 409) throw new Error('stale');
        if (response.status === 403) throw new Error('access');
        if (response.status === 404) throw new Error('unavailable');
        if (!response.ok || !response.headers.get('content-type')?.startsWith('application/json')) throw unavailable();
        const data = await response.json();
        if (data?.identity !== identity || data.page !== page || data.revision !== revision) throw unavailable();
        return data;
    }

    return {
        async versions(signal, before) {
            const data = await load(signal, before ? {before} : {});
            if (!Array.isArray(data.versions) || !data.versions.length || typeof data.more !== 'boolean'
                || (!before && data.versions[0]?.id !== revision)) throw unavailable();
            for (const version of data.versions) {
                if (!id(version?.id) || (before && BigInt(version.id) >= BigInt(before))
                    || !Number.isSafeInteger(version.number) || version.number < 1
                    || typeof version.date !== 'string' || typeof version.published !== 'boolean') throw unavailable();
                before = version.id;
            }
            return data;
        },
        async blocks(signal, source) {
            if (!id(source)) throw unavailable();
            const data = await load(signal, {source});
            if (data.source !== source || !Array.isArray(data.blocks) || data.blocks.length > 30
                || data.blocks.some(block => typeof block?.heading !== 'string'
                    || !Object.hasOwn(names, block.type) || typeof block.style?.layout !== 'string')) throw unavailable();
            return data.blocks;
        },
    };
}
