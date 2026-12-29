// Suggestions always require an explicit choice. The server checks the
// current site again under a lock, including changes from other tabs.
function available(base, taken, requireSuffix = false) {
    if (!requireSuffix && !taken.has(base)) return base;
    let address;
    let suffix = 2;
    do {
        const ending = '-' + suffix++;
        address = base.slice(0, 255 - ending.length).replace(/[-/]+$/, '') + ending;
    } while (taken.has(address));
    return address;
}

// Match BuilderService::normalizeSlug, including case, spaces and repeated slashes.
export function addressConflict(value, taken) {
    if (value.length > 1024 || !value.trim()) return null;
    const path = '/' + value.trim().toLowerCase().replace(/[^a-z0-9/-]+/g, '-')
        .replace(/\/{2,}/g, '/').replace(/^[-/]+|[-/]+$/g, '');
    if (!taken.has(path)) return null;
    const base = path === '/' ? '/home' : path;
    return {path, alternative: available(base, taken, true)};
}

export function suggestPageAddress(title, taken) {
    const words = title.normalize('NFKD').replace(/\p{Mark}/gu, '').toLowerCase()
        .replace(/['’]/g, '').replace(/[^a-z0-9]+/g, '-').slice(0, 72).replace(/^-|-$/g, '');
    return words ? available('/' + words, taken) : '';
}
