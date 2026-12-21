// The editor never requests a visitor URL to find out what is published.
// Accept only the Store authority's bounded, service-specific projection.
function verifiedCatalog(data, service) {
    if (data?.service !== service) throw new Error('Unexpected service');
    const catalog = data.catalog;
    if (catalog === null) return null;
    const {url, revision, products} = catalog;
    if (typeof url !== 'string') throw new Error('Unexpected address');
    const address = new URL(url);
    const local = ['localhost', '127.0.0.1', '[::1]'].includes(address.hostname);
    if (address.protocol !== 'https:' && !(local && address.protocol === 'http:')) throw new Error('Unexpected origin');
    // URL removes an explicit default port. Preserve the approved address
    // exactly, including that port, while excluding credentials and suffixes.
    const defaultPort = address.protocol === 'https:' ? ':443' : ':80';
    const origins = [address.origin, address.protocol + '//' + address.hostname + defaultPort];
    if (!/^\/store\/[0-9a-f]{32}$/.test(address.pathname) || !origins.some(origin => url === origin + address.pathname)
        || !Number.isSafeInteger(revision) || revision < 1 || !Array.isArray(products) || !products.length || products.length > 50) {
        throw new Error('Unexpected catalog');
    }
    const ids = new Set();
    const prefix = address.pathname + '/media/';
    for (const {id, name, price, photo} of products) {
        if (typeof id !== 'string' || !/^[1-9]\d{0,18}$/.test(id) || ids.has(id)
            || typeof name !== 'string' || !name.trim() || name.length > 150
            || typeof price !== 'string' || !/^(0|[1-9]\d{0,7})\.\d{2}$/.test(price)
            || (photo !== null && (typeof photo !== 'string' || !photo.startsWith(prefix)
                || !/^[0-9a-f]{64}\.(png|jpg|gif|webp)$/.test(photo.slice(prefix.length))))) {
            throw new Error('Unexpected product');
        }
        ids.add(id);
    }
    return catalog;
}

export function storePicker(panel, original, update) {
    const root = panel.querySelector('[data-link-store]');
    if (!root || !/^[1-9]\d{0,18}$/.test(root.dataset.service)) return null;
    const service = root.dataset.service;
    const find = key => root.querySelector('[data-store-' + key + ']');
    const heading = root.querySelector('h3');
    const choices = find('choices');
    const message = find('message');
    const search = find('search');
    const items = find('items');
    const missing = find('missing');
    const retry = find('retry');
    const address = find('address');
    const note = root.querySelector('#link-store-notice');
    const summary = panel.querySelector('[data-store-summary]');
    const catalogLink = find('catalog');
    const listLink = find('list');
    const tab = panel.querySelector('[data-store-tab]').content.firstElementChild.cloneNode(true);
    panel.querySelector('.visual-link-types').append(tab);
    let current, request, notice;

    function stillPublished(fresh, destination) {
        if (!fresh || fresh.url !== current.url || fresh.revision !== current.revision) return false;
        if (destination === fresh.url || destination === fresh.url + '/list') return true;
        const item = fresh.products.find(product => destination === fresh.url + '/products/' + product.id);
        const shown = item && current.products.find(product => product.id === item.id);
        return !!shown && item.name === shown.name && item.price === shown.price && item.photo === shown.photo;
    }

    function filter() {
        const words = search.value.trim().toLowerCase().split(/\s+/);
        let count = 0;
        for (const row of items.children) {
            const name = row.querySelector('strong').textContent.toLowerCase();
            row.hidden = !words.every(word => name.includes(word));
            if (row.hidden) row.querySelector('input').checked = false;
            else count++;
        }
        missing.hidden = count > 0;
        notice = count === 1 ? '1 published product.' : count + ' published products.';
        update();
    }

    function productRow(product, repeated) {
        const row = find('item').content.firstElementChild.cloneNode(true);
        const radio = row.querySelector('input');
        radio.value = current.url + '/products/' + product.id;
        radio.checked = radio.value === original;
        row.querySelector('strong').textContent = product.name;
        row.querySelector('small').textContent = '$' + product.price + ' USD' + (repeated ? ' · #' + product.id : '');
        if (product.photo) {
            const image = document.createElement('img');
            image.alt = '';
            image.loading = 'lazy';
            image.referrerPolicy = 'no-referrer';
            image.addEventListener('error', () => image.remove(), {once: true});
            image.src = product.photo;
            row.querySelector('.link-store-thumb').append(image);
        }
        return row;
    }

    function display(catalog, changed) {
        current = catalog;
        choices.hidden = !current;
        message.hidden = !!current;
        search.value = '';
        items.replaceChildren();
        note.hidden = !changed || !current;
        note.textContent = note.hidden ? '' : 'The Store changed. Review the latest choices and select a link again.';
        if (current) {
            catalogLink.value = current.url;
            listLink.value = current.url + '/list';
            catalogLink.checked = original === catalogLink.value;
            listLink.checked = original === listLink.value;
            const count = current.products.length;
            find('total').textContent = count === 1 ? '1 product' : count + ' products';
            const counts = new Map();
            const label = product => product.name.trim().toLowerCase();
            for (const product of current.products) counts.set(label(product), (counts.get(label(product)) || 0) + 1);
            items.append(...current.products.map(product => productRow(product, counts.get(label(product)) > 1)));
            filter();
            if (!changed) items.querySelector(':checked')?.scrollIntoView({block: 'nearest'});
            if (changed) heading.focus();
            else if (original.startsWith(current.url + '/') && !choices.querySelector(':checked')) {
                note.hidden = false;
                note.textContent = 'The current address is outside this published selection. Choose a new destination or cancel to keep the original link.';
            }
        } else {
            notice = 'No published Store is available.';
            find('title').textContent = 'No published catalog to link';
            find('detail').textContent = 'Choose Review Store to check publication for this website. Once a catalog is published, return here and refresh.';
            retry.textContent = 'Refresh';
        }
    }

    function failed() {
        display(null);
        notice = 'Couldn’t check the Store. Your button is unchanged.';
        find('title').textContent = 'Store unavailable';
        find('detail').textContent = 'Check your connection and website access, then try again.';
        retry.textContent = 'Try again';
    }

    function stop() {
        request?.abort();
        request = null;
        choices.inert = false;
        root.setAttribute('aria-busy', 'false');
    }

    // The catalog can be republished, withdrawn or paused in another tab.
    // Check again on Apply. Never replace a pending selection on the owner's behalf.
    async function load(confirm = '') {
        stop();
        const active = new AbortController();
        request = active;
        const timer = setTimeout(() => active.abort(), 12000);
        if (document.activeElement === retry || confirm) heading.focus();
        message.hidden = note.hidden = true;
        choices.inert = true;
        root.setAttribute('aria-busy', 'true');
        notice = confirm ? 'Checking this destination…' : 'Loading published products…';
        update();
        try {
            const response = await fetch('/services/' + service + '/store/publication?for=builder-destinations', {
                mode: 'same-origin', credentials: 'same-origin', cache: 'no-store', redirect: 'error',
                headers: {Accept: 'application/json'}, signal: active.signal,
            });
            if (!response.ok || !/^application\/json(?:;|$)/i.test(response.headers.get('content-type'))) {
                throw new Error('Store unavailable');
            }
            const fresh = verifiedCatalog(await response.json(), service);
            if (request !== active || !panel.open) return false;
            if (confirm && stillPublished(fresh, confirm)) return true;
            display(fresh, Boolean(confirm));
        } catch {
            if (request === active) failed();
        } finally {
            clearTimeout(timer);
            if (request === active) {
                stop();
                update();
            }
        }
        return false;
    }

    retry.addEventListener('click', () => load());
    search.addEventListener('input', filter);
    search.addEventListener('keydown', event => {
        if (event.isComposing || !['Enter', 'ArrowDown'].includes(event.key)) return;
        event.preventDefault();
        (items.querySelector(':checked') || items.querySelector('label:not([hidden]) input'))?.focus();
    });
    find('clear').addEventListener('click', () => {
        search.value = '';
        filter();
        search.focus();
    });
    choices.addEventListener('change', event => {
        if (event.target.type === 'radio') note.hidden = true;
        update();
    });
    return {
        heading, stop, verify: load,
        show(active) {
            if (active === !root.hidden) return;
            root.hidden = !active;
            summary.hidden = true;
            address.open = false;
            panel.toggleAttribute('data-store-mode', active);
            if (active) load();
            else {
                stop();
                current = null;
                items.replaceChildren();
                choices.hidden = true;
            }
        },
        choice() {
            const selected = !request && current && choices.querySelector('input:checked');
            const url = selected ? selected.value : '';
            const name = selected ? selected.closest('label').querySelector('strong').textContent : '';
            summary.textContent = url ? name : request ? notice : '';
            summary.title = summary.textContent;
            summary.hidden = !summary.textContent;
            address.hidden = !url;
            address.querySelector('span').textContent = url;
            if (!url) address.open = false;
            const hint = !note.hidden ? note.textContent : url ? (url === original ? 'Already linked to ' : 'Links to ') + name : notice;
            return {url, name, hint};
        },
    };
}
