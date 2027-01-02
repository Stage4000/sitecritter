import {previewPhotos} from './builder-canvas-local-photos.js?v=photo-contact-checked-20261231';
import {validPalette} from './builder-palette.js?v=1';
import {validIcon} from './builder-canvas-icon.js?v=1';

// Keep each site design independent of the page form and its revision.
// A receipt from another tab, site, account or operation cannot mark this edit saved.
export function siteStore(form, identity, part, panel, sameOriginImage) {
    const service = form.dataset.serviceId;
    const endpoint = '/services/' + service + '/builder/' + part;
    const local = new RegExp('^/uploads/service-' + service + '/[A-Za-z0-9_-]{1,160}\\.(?:png|jpe?g|webp|gif)$');
    const text = value => typeof value === 'string' && !/[\0-\x1f\x7f]/.test(value);
    const id = value => typeof value === 'string' && /^[1-9]\d{0,18}$/.test(value);

    function valid(snapshot) {
        if (snapshot?.identity !== identity || !/^[a-f0-9]{64}$/.test(snapshot.version) ||
            typeof snapshot.name !== 'string' || !Array.isArray(snapshot.pages)) return false;
        const pages = new Set();
        if (snapshot.previews !== undefined) {
            const seen = new Set();
            if (!Array.isArray(snapshot.previews)) return false;
            for (const target of snapshot.previews) {
                if (!id(target?.id) || !id(target.revision) || !text(target.path) || !/^\/(?!\/)/.test(target.path)
                    || typeof target.title !== 'string' || typeof target.hidden !== 'boolean' || seen.has(target.id)) return false;
                seen.add(target.id);
            }
        }
        for (const page of snapshot.pages) {
            if (!id(page?.id) || !text(page.path) || !page.path.startsWith('/') ||
                typeof page.title !== 'string' || pages.has(page.id)) return false;
            pages.add(page.id);
        }
        const sections = new Set();
        if (part === 'header') {
            if (!Array.isArray(snapshot.sections) || !Number.isInteger(snapshot.sectionLimit) || snapshot.sectionLimit < 1) return false;
            const paths = new Map(snapshot.pages.map(page => [page.id, page.path.replace(/\/?$/, '/')]));
            for (const section of snapshot.sections) {
                if (!text(section?.id) || !text(section.title) || !section.title || !text(section.heading) || !text(section.kind)) return false;
                const match = /^([1-9]\d{0,18})#(contact|section-[a-z0-9]+(?:-[a-z0-9]+)*)$/.exec(section.id);
                if (!match || match[2].length > 56 || !paths.has(match[1]) || sections.has(section.id) ||
                    section.path !== paths.get(match[1]) + '#' + match[2]) return false;
                sections.add(section.id);
            }
        }
        const design = snapshot.design;
        if (part === 'styles') {
            const hasIcon = design && Object.hasOwn(design, 'icon');
            return pages.size === 0 && design && Object.keys(design).length === (hasIcon ? 7 : 6) &&
                (!hasIcon || validIcon(design.icon, panel)) &&
                ['page','site'].includes(design.source) && typeof design.color === 'string' && /^#[\da-f]{6}$/.test(design.color) &&
                validPalette(design.palette) &&
                ['original','modern','editorial','humanist'].includes(design.font) &&
                ['original','square','soft','pill'].includes(design.buttons) &&
                ['narrow','standard','wide'].includes(design.width);
        }
        if (!design || !['paper','ink','color'].includes(design.tone) || !/^#[\da-f]{6}$/.test(design.color) ||
            !Array.isArray(design.items) || (design.action !== '' && !pages.has(design.action) &&
                !(sections.has(design.action) && design.items.some(item => item?.id === design.action)))) return false;
        const count = sections.size;
        let root = '';
        for (const item of design.items) {
            if (!text(item?.label) || (!pages.delete(item.id) && !sections.delete(item.id))) return false;
            if (part !== 'header') continue;
            if (Object.hasOwn(item, 'parent')) {
                if (!root || item.parent !== root || root === design.action || item.id === design.action) return false;
            } else {
                root = item.id;
            }
        }
        if (part === 'footer') {
            const fields = design.details;
            if (!['original','columns','spotlight','card'].includes(design.layout) || design.items.length > 8 ||
                (snapshot.headerColor !== '' && !/^#[\da-f]{6}$/.test(snapshot.headerColor)) ||
                typeof design.showContact !== 'boolean' || typeof design.showSocial !== 'boolean' ||
                !text(design.headline) || !text(design.actionLabel) || typeof design.hours !== 'string' ||
                typeof design.summary !== 'string' || !fields || !['business_name','business_address','business_email',
                    'business_phone','footer_text'].every(key => typeof fields[key] === 'string')) return false;
            const links = fields.social_links;
            return links === null || (Array.isArray(links) && links.length <= 10 &&
                links.every(link => text(link?.label) && text(link.url) && /^https?:\/\//i.test(link.url)));
        }
        return typeof snapshot.logoUnavailable === 'boolean' && pages.size === 0 && count - sections.size <= snapshot.sectionLimit &&
            ['original','studio','journal','island'].includes(design.layout) &&
            ['text','initials','logo','logo-only'].includes(design.mark) && text(design.brand) &&
            text(design.logo) && text(design.notice) && (design.mark.startsWith('logo') ? local.test(design.logo) : design.logo === '') &&
            (design.noticePage === '' || (design.notice && id(design.noticePage) && design.items.some(item => item.id === design.noticePage)));
    }

    async function request(signal, snapshot, design, {target, reviewed} = {}) {
        const operation = target ? 'preview' : design ? 'save' : 'read';
        const body = new URLSearchParams({_csrf: form.elements.namedItem('_csrf').value, identity, operation});
        if (operation === 'read') body.set('include_previews', '1');
        if (target) {
            body.set('page_id', target.id);
            body.set('revision', target.revision);
        } else if (reviewed) {
            body.set('review_page', reviewed.id);
            body.set('review_revision', reviewed.revision);
        }
        if (design) {
            body.set('version', snapshot.version);
            body.set('design', JSON.stringify(design));
        }
        const timeout = new AbortController();
        const cancel = () => timeout.abort();
        const timer = setTimeout(cancel, 20000);
        signal.addEventListener('abort', cancel, {once: true});
        const problem = target ? 'Could not verify this page preview. Try again or choose another page.'
            : design ? 'Save could not be confirmed. Your changes are still here. Try saving again.'
            : 'Could not open the site ' + part + '. Try again.';
        try {
            const response = await fetch(endpoint, {method: 'POST', mode: 'same-origin', credentials: 'same-origin',
                redirect: 'error', cache: 'no-store', signal: timeout.signal, headers: {Accept: 'application/json'}, body});
            if ([401,403,404,419].includes(response.status)) {
                return {issue: 'Check your session and website access, then try again.'};
            }
            if (response.headers.get('Content-Type')?.split(';')[0].trim() !== 'application/json') return {issue: problem};
            if (target && response.status === 409) {
                return {stale: true, issue: 'The page or site design changed. Refresh the saved pages to continue.'};
            }
            const data = await response.json();
            if (response.status === 422 && text(data?.message) && data.message) return {issue: data.message};
            if (target) {
                if (response.status !== 200 || data?.identity !== identity || data.version !== snapshot.version ||
                    data.part !== part || data.page !== target.id || data.revision !== target.revision ||
                    typeof data.html !== 'string') return {issue: problem};
                return {html: data.html, photos: previewPhotos(sameOriginImage, signal)};
            }
            if (!valid(data?.snapshot)) return {issue: problem};
            if (reviewed && response.status === 409 && data.conflict === true && data.pageChanged === true) {
                return {stale: true, issue: 'This page changed before you saved. Refresh the preview to check your design on the latest version.'};
            }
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
    return sameValue(a, b);
}

function sameValue(a, b) {
    if (a === b) return true;
    if (!a || !b || typeof a !== 'object' || typeof b !== 'object' || Array.isArray(a) !== Array.isArray(b)) return false;
    return Object.keys(a).length === Object.keys(b).length &&
        Object.keys(a).every(key => Object.hasOwn(b, key) && sameValue(a[key], b[key]));
}
