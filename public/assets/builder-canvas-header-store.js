// Keep the header transaction independent of the page form and its revision.
// A receipt from another tab, site, account or operation cannot mark this edit saved.
export function headerStore(form, identity) {
    const service = form.dataset.serviceId;
    const endpoint = '/services/' + service + '/builder/header';
    const local = new RegExp('^/uploads/service-' + service + '/[A-Za-z0-9_-]{1,160}\\.(?:png|jpe?g|webp|gif)$');
    const text = value => typeof value === 'string' && !/[\0-\x1f\x7f]/.test(value);
    const id = value => typeof value === 'string' && /^[1-9]\d{0,18}$/.test(value);

    function valid(snapshot) {
        if (snapshot?.identity !== identity || typeof snapshot.logoUnavailable !== 'boolean' || !/^[a-f0-9]{64}$/.test(snapshot.version) ||
            typeof snapshot.name !== 'string' || !Array.isArray(snapshot.pages)) return false;
        const pages = new Set();
        for (const page of snapshot.pages) {
            if (!id(page?.id) || !text(page.path) || !page.path.startsWith('/') ||
                typeof page.title !== 'string' || pages.has(page.id)) return false;
            pages.add(page.id);
        }
        const design = snapshot.design;
        if (!design || !['original','studio','journal','island'].includes(design.layout) ||
            !['paper','ink','color'].includes(design.tone) || !/^#[\da-f]{6}$/.test(design.color) ||
            !['text','initials','logo','logo-only'].includes(design.mark) ||
            !text(design.brand) || !text(design.logo) || !text(design.notice) ||
            (design.noticePage !== '' && (!design.notice || !pages.has(design.noticePage))) ||
            (design.mark.startsWith('logo') ? !local.test(design.logo) : design.logo !== '') ||
            (design.action !== '' && !pages.has(design.action)) || !Array.isArray(design.items)) return false;
        for (const item of design.items) {
            if (!text(item?.label) || !pages.delete(item.id)) return false;
        }
        return pages.size === 0;
    }

    async function request(signal, snapshot, design) {
        const operation = design ? 'save' : 'read';
        const body = new URLSearchParams({_csrf: form.elements.namedItem('_csrf').value, identity, operation});
        if (design) {
            body.set('version', snapshot.version);
            body.set('design', JSON.stringify(design));
        }
        const timeout = new AbortController();
        const cancel = () => timeout.abort();
        const timer = setTimeout(cancel, 20000);
        signal.addEventListener('abort', cancel, {once: true});
        const problem = design ? 'Save could not be confirmed. Your changes are still here. Try saving again.'
            : 'Could not open the site header. Try again.';
        try {
            const response = await fetch(endpoint, {method: 'POST', mode: 'same-origin', credentials: 'same-origin',
                redirect: 'error', cache: 'no-store', signal: timeout.signal, headers: {Accept: 'application/json'}, body});
            if ([401,403,404,419].includes(response.status)) {
                return {issue: 'Check your session and website access, then try again.'};
            }
            if (response.headers.get('Content-Type')?.split(';')[0].trim() !== 'application/json') return {issue: problem};
            const data = await response.json();
            if (response.status === 422 && text(data?.message) && data.message) return {issue: data.message};
            if (!valid(data?.snapshot)) return {issue: problem};
            if (design && response.status === 409 && data.conflict === true) return {conflict: true};
            if (response.status !== 200 || (design && (data.conflict !== false || data.snapshot.logoUnavailable ||
                data.snapshot.version === snapshot.version || !sameDesign(design, data.snapshot.design)))) {
                return {issue: problem};
            }
            return {snapshot: data.snapshot};
        } catch {
            return {issue: problem};
        } finally {
            clearTimeout(timer);
            signal.removeEventListener('abort', cancel);
        }
    }
    return {request, local};
}

export function sameDesign(a, b) {
    if (a.layout === 'original' || b.layout === 'original') return a.layout === b.layout;
    return ['layout','tone','color','brand','mark','logo','action','notice','noticePage'].every(field => a[field] === b[field]) &&
        a.items.length === b.items.length &&
        a.items.every((row,i) => row.id === b.items[i].id && row.label === b.items[i].label);
}
