import {headerMenu} from './builder-canvas-menu.js?v=photo-stack-release-composed-20261230';
import {openImageLibrary} from './builder-canvas-media.js?v=photo-stack-release-composed-20261230';

export function headerFields({dialog, form, panel, signal, rememberUpload, find, all, choose, edit, message, active, store}) {
    let draft;
    let pages;
    const brand = find('[data-header-brand]');
    const logo = find('.header-logo');
    const menu = headerMenu({find, edit, message, panel, signal, store, form});
    const announcement = find('[data-header-notice]');
    const destination = find('[data-header-notice-page]');

    function sync() {
        choose('[data-header-mark]', 'headerMark', draft.logo ? 'logo' : draft.mark);
        destination.value = draft.noticePage;
        find('[data-header-destination]').hidden = !draft.notice || pages.size === 0;
        find('[data-header-notice-help]').hidden = !draft.noticePage;
        logo.hidden = !draft.logo;
        const image = logo.querySelector('img');
        if (!draft.logo) image.removeAttribute('src');
        else if (image.getAttribute('src') !== draft.logo) image.src = draft.logo;
        find('[data-header-only]').checked = draft.mark === 'logo-only';
    }

    function chooseLogo(button) {
        openImageLibrary({
            dialog, form, signal, current: active,
            pick: {
                logo: true, hasUploads: true, limit: 1, paths: [], rememberUpload,
                apply([path]) {
                    if (!store.local.test(path)) return false;
                    draft.logo = path;
                    if (draft.mark !== 'logo-only') draft.mark = 'logo';
                    edit();
                    return true;
                },
            },
            refresh: () => button.focus({preventScroll: true}),
        });
    }

    function install(snapshot, value, links) {
        draft = value;
        pages = links;
        brand.value = draft.brand;
        brand.placeholder = snapshot.name;
        announcement.value = draft.notice;
        destination.replaceChildren(new Option('No link', ''));
        for (const page of snapshot.pages) destination.add(new Option(page.title, page.id));
        menu.install(value, links, snapshot);
    }

    for (const button of all('[data-header-mark]')) {
        button.addEventListener('click', () => {
            if (button.dataset.headerMark === 'logo') return chooseLogo(button);
            draft.mark = button.dataset.headerMark;
            draft.logo = '';
            edit();
        });
    }
    brand.addEventListener('input', () => { draft.brand = brand.value.trim(); edit(false); });
    announcement.addEventListener('input', () => {
        draft.notice = announcement.value.trim();
        if (!draft.notice) draft.noticePage = '';
        edit(false);
    });
    destination.addEventListener('change', () => { draft.noticePage = destination.value; edit(); });
    find('[data-header-logo]').addEventListener('click', event => chooseLogo(event.currentTarget));
    find('[data-header-only]').addEventListener('change', event => {
        draft.mark = event.target.checked ? 'logo-only' : 'logo';
        edit();
    });
    return {sync, install, connect: menu.connect};
}
