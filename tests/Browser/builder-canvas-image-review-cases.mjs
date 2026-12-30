import assert from 'node:assert/strict';
import {registerLocalPhotoCases} from './builder-canvas-local-photo-cases.mjs';
import {registerPhotoReuseCases} from './builder-canvas-photo-reuse-cases.mjs';
import {registerFramingCases} from './builder-canvas-framing-cases.mjs';

export function registerImageReviewCases({test, fixture, mount, origin, publicOrigin, base}) {
    const path = base + '/pages/1';
    const cabin = '/assets/builder-demos/stay-hero.webp';
    const room = '/assets/builder-demos/stay-detail.webp';
    const plate = '/assets/builder-demos/table-detail.webp';
    const upload = '/uploads/service-10/sample.png';
    const hero = {type: 'hero', heading: 'Stay at Pine Lodge', image_url: cabin, image_alt: 'Our lodge',
        body: 'A quiet weekend above the lake.', image_focus: [42, 65]};
    const gallery = {type: 'gallery', heading: 'Around the lake', items: [room, cabin, plate],
        photo_settings: [null, {alt: 'Our lodge', caption: 'The west terrace', focus: [22, 81]}, {alt: ''}]};
    const cards = {type: 'cards', heading: 'Choose your adventure', items: [
        {heading: 'Mountain trail', body: 'A day on foot.'},
        {heading: 'Wild dinners', body: 'From the kitchen garden.', image_url: plate, image_alt: 'Squash and greens'},
    ]};
    const portrait = {type: 'testimonials', heading: 'Our guests', quotes: [
        {name: 'Jane Hall', quote: 'We will be back!', image_url: upload, image_alt: ''},
    ]};
    const story = {type: 'content', heading: 'The pine forest', body: 'Meet our guides before heading out.',
        image_url: cabin, image_alt: 'Under the trees'};
    const draft = {...hero, draft_only: true, heading: 'Next season'};
    const all = [hero, draft, gallery, cards, portrait, story];
    const focused = node => node.evaluate(el => document.activeElement === el);

    async function start(t, {width = 1440, blocks = all, touch = false, writes = [], prepare, beforeRender} = {}) {
        const call = fixture(t);
        const {pages} = await call({path});
        const saved = await call({path, method: 'POST', form: {
            _csrf: 'authoring-release-token', title: 'Pine Lodge', slug: '/', is_homepage: '1',
            access_revision: String(pages.find(p => Number(p.id) === 1).current_revision_id),
            content_mode: 'blocks', block_stack_json: JSON.stringify(blocks),
        }});
        assert.equal(saved.status, 302, saved.body.slice(0, 140));
        const serve = beforeRender ? async input => {
            if (input.path === base + '/canvas') await beforeRender();
            return call(input);
        } : call;
        const {context, requests, unexpected} = await mount(t, serve, {width, touch, js: true, dark: width < 500});
        const page = await context.newPage();
        page.setDefaultTimeout(8500);
        const errors = [];
        page.on('pageerror', error => errors.push(error.message));
        t.after(() => {
            assert.deepEqual(errors, []);
            assert.deepEqual(unexpected, []);
            assert.deepEqual(requests.filter(r => r.method === 'POST' && r.path !== base + '/canvas')
                .map(r => [r.path, r.result.status]), writes);
        });
        const editor = page.locator('dialog.visual-editor[open]');
        const ready = () => editor.locator('[data-canvas-preview][aria-busy=false] iframe:visible').waitFor();
        await prepare?.(page);
        await page.goto(origin + path + '#design');
        await ready();
        const stack = async () => JSON.parse(await page.locator('[data-stack-input]').inputValue());
        const release = editor.locator('[data-release-panel]');
        const publish = () => editor.locator('[data-canvas-publish]').press('Enter');
        const trigger = release.locator('[data-release-images]');
        const panel = editor.locator('dialog.image-review[open]');
        const find = key => panel.locator('[data-images-' + key + ']');
        const items = find('list').locator('button');
        const loaded = () => panel.locator('[data-images-search]:enabled').waitFor();
        const open = async () => { await publish(); await trigger.press('Enter'); await loaded(); };
        const canvases = () => requests.filter(r => r.path === base + '/canvas');
        return {page, editor, stack, release, trigger, panel, find, items, ready, loaded, open, publish, canvases, call};
    }

    registerLocalPhotoCases({test, start, origin, base, hero, cabin, room, plate, upload});

    const dining = '/assets/builder-demos/table-hero.webp';
    const studio = '/assets/builder-demos/studio-hero.webp';

    async function photos(t, options) {
        const session = await start(t, options);
        const {editor, panel, loaded} = session;
        const shortcut = editor.locator('[data-images-stage]');
        await shortcut.press('Enter');
        await loaded();
        const library = editor.locator('dialog.visual-media[open]');
        const pick = path => library.locator('.media-grid [data-path="' + path + '"]');
        const choose = async (...paths) => {
            await library.locator('[data-source=art]').press('Enter');
            for (const path of paths) await pick(path).press('Space');
        };
        const place = () => library.locator('[data-media-apply]').press('Enter');
        const match = panel.locator('dialog.photo-match[open]');
        const slots = match.locator('[data-match-slot]');
        const preview = panel.locator('dialog.photo-preview[open]');
        return {...session, shortcut, library, pick, choose, place, match, slots, preview};
    }

    registerPhotoReuseCases({test, photos, hero, gallery, story, studio, cabin, base, path, origin, publicOrigin});
    registerFramingCases({test, photos, hero, gallery, cards, portrait, story, base, path, origin, publicOrigin});

    // WebKit exposes local object URLs to Playwright routing. Allow only the
    // editor’s own in-memory image reads, keeping all network checks intact.
    async function allowPhotoBlobs(page) {
        await page.route(url => url.protocol === 'blob:' && url.origin === origin, route => {
            const req = route.request();
            if (req.method() === 'GET' && req.resourceType() === 'image') return route.continue();
            return route.fallback();
        });
    }

    test('Smaller photo previews stay local, cancel cleanly and never overwrite a stale page', async t => {
        const {page, find, stack, panel, items} = await photos(t, {blocks: [
            {...hero, image_url: '/assets/builder-demos/gardens-hero.webp'}, portrait,
            {...story, image_url: 'https://example.org/offline.jpg'},
        ]});
        const before = await stack();
        const open = () => find('web').press('Enter');
        await allowPhotoBlobs(page);
        const modal = panel.locator('dialog.web-photo[open]');
        const close = () => modal.press('Escape');
        const submit = modal.locator('[data-web-save]');
        const request = origin + '/assets/builder-demos/gardens-hero.webp';
        await items.nth(1).press('Enter');
        assert.ok(await find('web').isHidden(), 'PNG does not offer conversion');
        await items.nth(2).press('Enter');
        assert.ok(await find('web').isHidden(), 'no external photo requests');
        await items.nth(0).press('Enter');
        let failed = 0;
        await page.route(request, route => {
            if (route.request().resourceType() !== 'fetch') return route.fallback();
            failed++;
            if (failed === 1) return route.fulfill({status: 404});
            if (failed === 2) return route.fulfill({contentType: 'image/webp', body: Buffer.alloc(2097153)});
            if (failed === 3) return route.fulfill({contentType: 'image/webp', body: Buffer.from('invalid')});
            return route.fallback();
        });
        await open();
        const retry = modal.getByRole('button', {name: 'Try again'});
        await retry.waitFor();
        assert.ok(await submit.isDisabled());
        await retry.press('Enter');
        await retry.waitFor();
        assert.ok(await submit.isDisabled());
        await retry.press('Enter');
        await modal.getByRole('status').filter({hasText: 'simple WebP'}).waitFor();
        assert.ok(await submit.isDisabled());
        await close();
        assert.ok(await focused(find('web')));
        await open();
        await modal.getByLabel('Longest side').selectOption('800');
        await modal.locator('[data-web-save]:enabled').waitFor();
        await modal.locator('img').evaluate(el => el.decode());
        await page.locator('[name=access_revision]').evaluate(field => { field.value = '8997'; });
        await submit.press('Enter');
        assert.ok(await submit.isDisabled());
        assert.match(await modal.getByRole('status').textContent(), /page changed/);
        await close();
        assert.ok(await find('apply').isDisabled());
        assert.deepEqual(await stack(), before);
        assert.equal(failed, 4);
    });

    test('Smaller photo uploads reject foreign and duplicate receipts and restore each use separately', async t => {
        const {page, find, items, stack, panel} = await photos(t, {blocks: [
            {...hero, image_url: '/assets/builder-demos/gardens-hero.webp'},
            {...gallery, items: [upload, '/assets/builder-demos/gardens-hero.webp', '/assets/builder-demos/courtyard-hero.webp']},
        ]});
        const before = await stack();
        await allowPhotoBlobs(page);
        const modal = panel.locator('dialog.web-photo[open]');
        const submit = modal.locator('[data-web-save]');
        const path = '/uploads/service-10/test-copy.jpg';
        const asset = {id: 4, original_name: 'Smaller copy.jpg', alt_text: 'Different description', public_path: path};
        let sent = 0;
        await page.route(origin + '/services/10/media/picker', route => {
            assert.equal(route.request().method(), 'POST');
            sent++;
            const json = sent === 1 ? {service: 11, asset: {...asset, public_path: '/uploads/service-11/other.jpg'}}
                : {service: 10, asset: sent === 2 ? {...asset, public_path: upload} : asset};
            return route.fulfill({json: {...json, reused: true}});
        });
        await page.route(origin + path, route => route.fulfill({status: 404}));
        const prepare = async () => {
            await find('web').press('Enter');
            await modal.getByLabel('Longest side').selectOption('800');
            await modal.locator('[data-web-save]:enabled').waitFor();
            if (await modal.getByRole('checkbox').count()) await modal.getByRole('checkbox').press('Space');
        };
        await items.nth(2).press('Enter');
        await find('caption').fill('Evening light');
        await prepare();
        await submit.press('Enter');
        await modal.getByRole('status').filter({hasText: 'Upload not confirmed'}).waitFor();
        assert.equal(await page.locator('[src*="service-11"]').count(), 0);
        await submit.press('Enter');
        await modal.getByRole('status').filter({hasText: 'already in the gallery'}).waitFor();
        assert.ok(await submit.isDisabled());
        await modal.press('Escape');
        assert.equal(await find('apply').textContent(), 'Apply 1');
        assert.equal(await find('caption').inputValue(), 'Evening light');
        await prepare();
        await submit.press('Enter');
        await modal.waitFor({state: 'detached'});
        assert.equal(await find('apply').textContent(), 'Apply 2');
        assert.equal(await find('caption').inputValue(), 'Evening light');
        assert.equal(await find('text').inputValue(), 'Our lodge');
        assert.ok(await focused(find('restore')));
        // Media may return a valid JPG already pending in the same gallery.
        await items.nth(3).press('Enter');
        await prepare();
        await submit.press('Enter');
        await modal.getByRole('status').filter({hasText: 'already in the gallery'}).waitFor();
        assert.ok(await submit.isDisabled());
        await modal.press('Escape');
        assert.equal(await find('apply').textContent(), 'Apply 2');
        await items.nth(2).press('Enter');
        await find('restore').press('Enter');
        assert.equal(await find('caption').inputValue(), 'Evening light');
        await items.first().press('Enter');
        await find('restore').press('Enter');
        assert.equal(await find('apply').textContent(), 'Apply 1');
        await find('close').press('Enter');
        await find('discard').press('Enter');
        assert.equal(sent, 4);
        assert.deepEqual(await stack(), before);
    });

    test('Page images keeps unapplied descriptions on Escape and requires an explicit discard', async t => {
        const {page, panel, shortcut, stack, find, items, canvases} = await photos(t);
        const before = await stack();
        const requests = canvases().length;
        const changed = 'A cedar lodge beneath the first snow';
        const caption = 'West terrace in winter';
        await items.first().press('Enter');
        await find('text').fill(changed);
        await find('copy').press('Enter');
        await items.nth(2).press('Enter');
        await find('caption').fill(caption);
        assert.equal(await find('apply').textContent(), 'Apply 2');
        const leaveBlocked = () => page.evaluate(() =>
            !window.dispatchEvent(new Event('beforeunload', {cancelable: true})));
        const protectedBeforeLeaving = await leaveBlocked();
        await page.keyboard.press('Escape');
        assert.ok(await panel.isVisible(), 'Escape must not erase two unapplied edits');
        assert.ok(protectedBeforeLeaving, 'The page must ask before leaving an unapplied review');
        const confirmation = panel.getByRole('alertdialog', {name: 'Discard 2 image changes?'});
        const keep = confirmation.getByRole('button', {name: 'Keep editing'});
        const discard = confirmation.getByRole('button', {name: 'Discard changes'});
        await keep.waitFor();
        assert.ok(await focused(keep));
        for (const [width, height, zoom] of [[1440, 900, 100], [768, 920, 100], [390, 844, 100],
            [667, 375, 100], [320, 640, 200]]) {
            await page.setViewportSize({width, height});
            await page.evaluate(zoom => document.documentElement.style.fontSize = zoom + '%', zoom);
            assert.ok(await confirmation.evaluate(p => p.scrollWidth <= p.clientWidth + 1 &&
                p.getBoundingClientRect().right <= innerWidth + 1 &&
                p.querySelector(':focus').getBoundingClientRect().top >= p.getBoundingClientRect().top &&
                p.querySelector(':focus').getBoundingClientRect().bottom <= p.getBoundingClientRect().bottom &&
                [...p.querySelectorAll('button')].every(b => b.scrollWidth <= b.clientWidth + 1 &&
                    b.getBoundingClientRect().height >= 44)), 'confirmation at ' + width);
        }
        await page.keyboard.press('Escape');
        await confirmation.waitFor({state: 'hidden'});
        assert.equal(await find('caption').inputValue(), caption);
        assert.equal(await find('text').inputValue(), changed);
        assert.ok(await focused(find('caption')));
        await page.keyboard.press('Control+s');
        assert.ok(await focused(find('apply')));
        assert.match(await find('notice').textContent(), /Apply.*save/i);
        await find('close').press('Enter');
        await keep.press('Enter');
        assert.ok(await focused(find('close')));
        assert.deepEqual(await stack(), before);
        assert.equal(canvases().length, requests);
        await find('close').press('Enter');
        await discard.press('Enter');
        await panel.waitFor({state: 'detached'});
        assert.ok(await focused(shortcut));
        assert.equal(await leaveBlocked(), false);
        assert.deepEqual(await stack(), before);
        assert.equal(canvases().length, requests);
    });

    test('Page images interrupts Apply while deciding whether to discard and can apply a later edit', async t => {
        const {page, panel, find, items, stack, call, ready} = await photos(t, {width: 390});
        const original = await stack();
        await items.first().press('Enter');
        await find('text').fill('A first draft');

        // Hold a valid reply until after the owner has started leaving.
        let received;
        const pending = new Promise(resolve => { received = resolve; });
        await page.route('**/builder/canvas', route => received(route), {times: 1});
        await find('apply').press('Enter');
        const route = await pending;
        const request = route.request();
        const response = await call({path: base + '/canvas', method: 'POST',
            form: Object.fromEntries(new URLSearchParams(request.postData())),
            headers: {HTTP_ACCEPT: request.headers().accept}});
        assert.equal(response.status, 200);
        assert.ok(await find('apply').isDisabled());
        await find('close').press('Enter');
        await panel.getByRole('alertdialog', {name: 'Discard 1 image change?'}).waitFor();
        await route.fulfill({status: response.status, headers: response.headers, body: response.bytes});
        await find('keep').press('Enter');
        await panel.locator('[data-images-apply]:enabled').waitFor();
        assert.equal(await find('text').inputValue(), 'A first draft');
        assert.deepEqual(await stack(), original);
        assert.ok(await find('retry').isHidden());

        await find('text').fill('Sunlight on the lodge roof');
        await page.keyboard.press('Meta+s');
        assert.ok(await focused(find('apply')));
        await page.keyboard.press('Enter');
        await panel.waitFor({state: 'detached'});
        await ready();
        original[0].image_alt = 'Sunlight on the lodge roof';
        assert.deepEqual(await stack(), original);
    });

    test('Page images reserves the selected width before a slow preview and keeps a phone choice during loading', async t => {
        let held, resume;
        const {page, panel, find, preview, stack} = await photos(t, {
            width: 1440, blocks: [hero, gallery], beforeRender: () => held,
        });
        const before = await stack();
        held = new Promise(resolve => { resume = resolve; });
        const first = await panel.evaluateHandle(el => {
            const size = {};
            const observer = new MutationObserver(() => {
                const paper = el.querySelector('dialog[open] [data-photo-paper]');
                if (!paper) return;
                observer.disconnect();
                size.width = paper.clientWidth;
            });
            observer.observe(el, {childList: true, subtree: true});
            return size;
        });
        try {
            await Promise.all([page.waitForRequest('**/builder/canvas'), find('view').press('Enter')]);
            const paper = preview.locator('[data-photo-paper]');
            await paper.evaluate(() => new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve))));
            assert.equal(await first.evaluate(size => size.width), 1200);
            assert.equal(await paper.evaluate(el => el.clientWidth), 1200);
            await preview.locator('[data-photo-size="390"]').press('Enter');
            assert.equal(await paper.evaluate(el => el.clientWidth), 390);
        } finally {
            resume();
            await first.dispose();
        }
        const frame = preview.locator('iframe:visible');
        await frame.waitFor();
        assert.equal(await frame.evaluate(el => el.contentWindow.innerWidth), 390);
        await page.keyboard.press('Escape');
        await preview.waitFor({state: 'detached'});
        assert.ok(await focused(find('view')));
        assert.deepEqual(await stack(), before);
    });

    test('Page images pairs a filtered batch, compares both layouts and publishes one undoable change', async t => {
        const {editor, stack, shortcut, page, panel, find, items, choose, place, match, slots, preview, ready, release, publish} =
            await photos(t, {writes: [[path, 200], [base + '/releases', 200]]});
        const before = await stack();
        assert.equal(await shortcut.locator('[data-photo-total]').textContent(), '7');
        await find('filter').selectOption('starter');
        assert.equal(await items.count(), 6);
        await items.last().press('Enter');
        const custom = 'The footpath from the lake';
        await find('text').fill(custom);
        await find('batch').press('Enter');
        await choose(studio, dining);
        await place();
        await slots.first().waitFor();
        assert.ok(await focused(slots.first()));
        assert.equal(await slots.first().locator('option').count(), 6, 'skip uploads, hidden items and local edits');
        assert.equal(await slots.first().inputValue(), '0');
        await slots.first().selectOption('1');
        assert.equal(await slots.nth(1).inputValue(), '0', 'swap occupied destinations');
        await slots.first().selectOption('2');
        await match.locator('[data-match-accept]').press('Enter');
        assert.equal(await find('apply').textContent(), 'Apply 3');
        assert.equal(await find('caption').inputValue(), '');
        assert.match(await find('note').innerText(), /caption/);
        await find('focus').locator('summary').press('Enter');
        await find('focus').locator('.photo-surface img[src]').evaluate(img => img.decode());
        await find('focus').locator('.photo-surface').press('ArrowRight');
        const newCaption = 'Our sunny studio & workshop';
        await find('caption').fill(newCaption);
        const galleryAlt = 'View from the studio';
        await find('text').fill(galleryAlt);
        await find('filter').selectOption('changed');
        assert.equal(await items.count(), 3);
        await find('view').press('Enter');
        const displayed = preview.locator('iframe:visible');
        await displayed.waitFor();
        assert.equal(await displayed.getAttribute('sandbox'), 'allow-same-origin');
        const frame = preview.frameLocator('iframe:visible');
        assert.equal(await frame.locator('script,form,a[href]').count(), 0);
        const image = frame.locator('.gallery-card img').nth(1);
        assert.equal(await image.getAttribute('src'), origin + studio);
        assert.equal(await image.getAttribute('alt'), galleryAlt);
        assert.equal(await image.evaluate(img => img.style.objectPosition), '55% 50%');
        assert.equal(await frame.locator('.gallery-caption').textContent(), newCaption);
        assert.equal(await displayed.evaluate(el => el.contentWindow.innerWidth), 1200);
        await preview.locator('[data-photo-size="390"]').press('Enter');
        assert.equal(await displayed.evaluate(el => el.contentWindow.innerWidth), 390);
        await preview.locator('[data-photo-compare]').press('Enter');
        await frame.getByText('The west terrace', {exact: true}).waitFor();
        assert.equal(await image.getAttribute('src'), origin + cabin);
        assert.equal(await image.evaluate(img => img.style.objectPosition), '22% 81%');
        await page.keyboard.press('ArrowLeft');
        assert.match(await preview.locator('[data-photo-source]').innerText(), /Original · 1/);
        await preview.locator('[data-photo-compare]').press('Enter');
        await frame.locator('img[src="' + origin + dining + '"]').waitFor();
        await page.keyboard.press('Escape');
        assert.ok(await focused(find('view')));
        assert.match(await find('source').textContent(), /Hero/);
        const heroAlt = await find('text').inputValue();
        assert.match(heroAlt, /dining room/i);
        assert.deepEqual(await stack(), before);

        const after = structuredClone(before);
        after[0].image_url = dining;
        delete after[0].image_focus;
        after[0].image_alt = heroAlt;
        after[2].items[1] = studio;
        after[2].photo_settings[1] = {alt: galleryAlt, caption: newCaption, focus: [55, 50]};
        after[5].image_alt = custom;
        await find('apply').press('Enter');
        await panel.waitFor({state: 'detached'});
        await ready();
        assert.deepEqual(await stack(), after);
        await editor.locator('[data-canvas-undo]').press('Enter');
        await ready();
        assert.deepEqual(await stack(), before);
        await editor.locator('[data-canvas-redo]').press('Enter');
        await ready();
        assert.deepEqual(await stack(), after);
        await publish();
        await release.locator('[data-release-action]').press('Enter');
        await release.locator('[data-release-state][data-confirmed]').waitFor();
        await release.locator('[data-release-review]').press('Enter');
        await page.waitForURL(origin + base + '/releases');
        await page.getByRole('checkbox', {name: 'I approve selecting this reviewed release.'}).check();
        await page.getByRole('button', {name: 'Publish checked release'}).click();
        await page.getByRole('status').waitFor();
        await page.goto(publicOrigin + '/');
        for (const alt of [heroAlt, galleryAlt, custom]) {
            const published = page.getByAltText(alt, {exact: true});
            assert.match(await published.getAttribute('src'), /media\/[0-9a-f]{64}\.webp$/);
            assert.ok(await published.evaluate(async img => { await img.decode(); return img.naturalWidth > 0; }));
        }
        assert.equal(await page.locator('.gallery-card img').nth(1).evaluate(img => img.style.objectPosition), '55% 50%');
        assert.equal(await page.locator('.gallery-caption').textContent(), newCaption);
        assert.equal(await page.locator('.photo-preview, [data-images-stage]').count(), 0);
        assert.doesNotMatch(await page.content(), /The west terrace|authoring-release-token|media\/picker/);
    });

    test('Page images edits crop points without inventing descriptions and restores gallery defaults', async t => {
        const galleryFocus = {...gallery, photo_settings: [null, {focus: [26, 44]}, null]};
        const {panel, stack, items, find, ready, preview} = await photos(t, {blocks: [galleryFocus, cards, hero]});
        const before = await stack();
        const focus = find('focus');
        const openFocus = async index => {
            await items.nth(index).press('Enter');
            await focus.locator('summary').press('Enter');
            await focus.locator('.photo-surface img[src]').evaluate(img => img.decode());
        };
        const surface = focus.locator('.photo-surface');
        await openFocus(0);
        await surface.press('Shift+ArrowDown');
        await focus.getByRole('button', {name: 'Reset focus'}).press('Enter');
        assert.ok(await find('apply').isDisabled());
        await openFocus(1);
        assert.match(await focus.locator('summary').textContent(), /26% · 44%/);
        await focus.getByRole('button', {name: 'Reset focus'}).press('Enter');
        assert.ok(await find('reset').isHidden(), 'the library alternative is untouched');
        await openFocus(3);
        await surface.press('ArrowUp');
        await openFocus(4);
        await surface.press('Shift+ArrowRight');
        await surface.press('Shift+ArrowLeft');
        assert.equal(await find('apply').textContent(), 'Apply 2');
        await find('view').press('Enter');
        await preview.locator('iframe:visible').waitFor();
        const canvas = preview.frameLocator('iframe:visible');
        assert.equal(await canvas.locator('.gallery-card img').nth(1).evaluate(el => el.style.objectPosition), '');
        assert.equal(await canvas.locator('.builder-entry-image').evaluate(el => el.style.objectPosition), '50% 45%');
        await preview.locator('[data-photo-back]').press('Enter');
        await find('apply').press('Enter');
        await panel.waitFor({state: 'detached'});
        await ready();
        delete before[0].photo_settings;
        before[1].items[1].image_focus = [50, 45];
        assert.deepEqual(await stack(), before);
    });

    test('Page images restores prior edits and never mixes up a card, quote or individual gallery photo', async t => {
        const menu = structuredClone(cards);
        menu.items[1].image_focus = [15, 48];
        const {page, panel, stack, items, find, library, pick, place, choose, ready} =
            await photos(t, {blocks: [gallery, menu, portrait, story]});
        const before = await stack();
        const original = 'Our guests arriving on the terrace';
        await items.nth(1).click();
        await find('caption').fill('水'.repeat(140));
        assert.match(await find('caption-error').textContent(), /Shorten this caption/);
        assert.ok(await find('apply').isDisabled());
        assert.ok(await find('view').isDisabled());
        await items.last().click();
        await find('fix').press('Enter');
        assert.ok(await focused(find('caption')));
        await find('caption').fill('The west terrace');
        await find('text').fill(original);
        await find('replace').press('Enter');
        await choose(studio);
        for (const url of gallery.items) assert.equal(await pick(url).getAttribute('aria-disabled'), 'true');
        await place();
        assert.equal(await find('apply').textContent(), 'Apply 1');
        assert.equal(await find('caption').inputValue(), '');
        await find('text').fill('New studio');
        await find('replace').click();
        await choose(dining);
        assert.equal(await pick(studio).getAttribute('aria-disabled'), 'true');
        await place();
        await find('restore').click();
        assert.equal(await find('caption').inputValue(), 'The west terrace');
        assert.equal(await find('text').inputValue(), original);
        await find('reset').press('Enter');
        assert.ok(await find('apply').isDisabled());

        await items.nth(3).click();
        await find('replace').press('Enter');
        await library.locator('[data-source=site]').press('Enter');
        await pick(upload).press('Space');
        const label = 'The summer workshop';
        await library.locator('[data-media-description] textarea').fill(label);
        await place();
        await find('text').fill('A temporary edit');
        await find('reset').click();
        assert.equal(await find('text').inputValue(), label);
        assert.ok(await find('copy').isHidden());
        await items.nth(4).click();
        await find('replace').click();
        await choose(studio);
        await place();
        await find('decorative').click();
        await items.nth(5).click();
        await find('replace').click();
        await choose(dining);
        await page.keyboard.press('Escape');
        assert.ok(await focused(find('replace')));
        assert.equal(await find('apply').textContent(), 'Apply 2');
        assert.deepEqual(await stack(), before);
        await find('apply').click();
        await panel.waitFor({state: 'detached'});
        await ready();
        const expected = structuredClone(before);
        delete expected[1].items[1].image_focus;
        Object.assign(expected[1].items[1], {image_url: upload, image_alt: label});
        Object.assign(expected[2].quotes[0], {image_url: studio, image_alt: ''});
        assert.deepEqual(await stack(), expected);
    });

    test('Page images protects gallery destinations, catches stale previews and cancels without changing a draft', async t => {
        const {page, panel, stack, find, choose, pick, match, slots, place, preview, canvases, shortcut} =
            await photos(t, {blocks: [gallery, story]});
        const before = await stack();
        const snapshot = canvases().at(-1).result.bytes;
        await find('search').fill('Gallery');
        await find('batch').press('Enter');
        await choose(studio);
        for (const url of gallery.items) assert.equal(await pick(url).getAttribute('aria-disabled'), 'true');
        await place();
        await match.locator('[data-match-cancel]').press('Enter');
        assert.ok(await focused(find('batch')));
        assert.ok(await find('apply').isDisabled());
        await find('search').fill('');
        await find('batch').press('Enter');
        await choose(studio, room);
        await place();
        assert.equal(await slots.first().inputValue(), '0');
        assert.equal(await slots.last().inputValue(), '3');
        assert.deepEqual(await slots.last().evaluate(select => [...select.options].map(option => option.disabled)),
            [false, true, true, true, false]);
        await slots.first().selectOption('3');
        assert.equal(await slots.last().inputValue(), '');
        const confirm = match.locator('[data-match-accept]');
        assert.ok(await confirm.isDisabled(), 'swapping must never create a duplicate in a gallery');
        await slots.first().selectOption('1');
        await slots.last().selectOption('3');
        await confirm.press('Enter');
        const stale = () => page.route('**/builder/canvas', route => route.fulfill({
            status: 200, contentType: 'application/json', body: snapshot,
        }), {times: 1});
        await stale();
        await find('view').press('Enter');
        await preview.locator('[data-photo-retry]').waitFor();
        assert.match(await preview.locator('[data-photo-message]').textContent(), /didn’t match/);
        assert.equal(await preview.locator('iframe').count(), 0);
        await preview.locator('[data-photo-retry]').press('Enter');
        await preview.locator('iframe:visible').waitFor();
        await preview.locator('[data-photo-back]').press('Enter');
        await stale();
        await find('apply').press('Enter');
        await find('retry').waitFor();
        assert.ok(await find('apply').isDisabled());
        assert.deepEqual(await stack(), before);
        await panel.press('Escape');
        await find('discard').press('Enter');
        assert.ok(await focused(shortcut));
        assert.deepEqual(await stack(), before);
    });

    test('Page images keeps photo matching, navigation and comparison usable on a narrow touch screen and at 200% text', async t => {
        const {page, stack, items, find, panel, choose, place, match, preview} = await photos(t, {
            blocks: [{...hero, heading: 'Lakeside'.repeat(11)}, story, portrait], width: 320, touch: true,
        });
        const before = await stack();
        const widths = async dialog => {
            for (const [width, height, size] of [[320, 640, 100], [768, 920, 100], [1200, 800, 100],
                [667, 375, 100], [320, 640, 200], [390, 844, 100]]) {
                await page.setViewportSize({width, height});
                await page.evaluate(zoom => document.documentElement.style.fontSize = zoom + '%', size);
                const overflow = await dialog.evaluate(root => [root, ...root.querySelectorAll(
                    'header, footer, button, .photo-pair, .photo-match-list, .photo-preview-body, .photo-preview-mode'
                )].filter(el => el.clientWidth && el.scrollWidth > el.clientWidth + 1)
                    .map(el => [el.className || el.tagName, el.clientWidth, el.scrollWidth]));
                assert.deepEqual(overflow, [], width + 'px at ' + size + '%');
                if (dialog === match) {
                    const slots = match.locator('select[data-match-slot]');
                    assert.equal(await slots.count(), 2);
                    assert.ok(await slots.evaluateAll(controls => controls.every(select => {
                        const field = select.getBoundingClientRect();
                        const row = select.closest('.photo-pair').getBoundingClientRect();
                        return field.width >= 44 && field.height >= 44
                            && field.left >= row.left && field.right <= row.right;
                    })), 'Both destinations must fit their own rows at ' + width + 'px and ' + size + '%');
                }
            }
        };
        await items.first().tap();
        assert.ok(await focused(find('replace')));
        assert.ok(await find('back').isVisible());
        await find('back').tap();
        await find('batch').tap();
        await choose(studio, dining);
        await place();
        await widths(match);
        await match.locator('[data-match-accept]').tap();
        await find('view').tap();
        await preview.locator('iframe:visible').waitFor();
        await widths(preview);
        await preview.locator('[data-photo-next]').tap();
        await preview.locator('[data-photo-back]').tap();
        await items.first().tap();
        await find('restore').tap();
        assert.equal(await find('apply').textContent(), 'Apply 1');
        await find('back').tap();
        await find('close').tap();
        await find('discard').tap();
        await panel.waitFor({state: 'detached'});
        assert.deepEqual(await stack(), before);
    });

    test('Page images stops on a foreign upload receipt and keeps confirmed files separate from draft edits', async t => {
        const {page, call, stack, find, panel, library, match, place} = await photos(t, {blocks: [hero, story]});
        const before = await stack();
        const {bytes} = await call({photo: true});
        const asset = {id: 1, original_name: 'Lake.png', alt_text: 'Lake in winter', public_path: upload};
        const file = {name: asset.original_name, mimeType: 'image/png', buffer: bytes};
        const uploads = [];
        await page.route(origin + '/services/10/media/picker', route => {
            const request = route.request();
            if (request.method() !== 'POST') return route.fallback();
            uploads.push(request);
            const json = uploads.length === 1 ? {service: 10, asset, reused: true} : {service: 11,
                asset: {...asset, public_path: '/uploads/service-11/private.png', original_name: 'Not ours.png'}, reused: false};
            return route.fulfill({json});
        });
        await find('batch').press('Enter');
        await library.locator('[data-source=upload]').press('Enter');
        await library.locator('input[type=file]').setInputFiles([file, {...file, name: 'Shore.png'}]);
        assert.equal(uploads.length, 0);
        await library.getByRole('button', {name: 'Upload 2 photos'}).press('Enter');
        await library.getByRole('button', {name: 'Retry and continue'}).waitFor();
        assert.equal(uploads.length, 2);
        assert.doesNotMatch(await library.innerText(), /Not ours/);
        await library.getByRole('button', {name: 'Clear remaining'}).press('Enter');
        await library.getByRole('button', {name: 'Match photos'}).waitFor();
        await place();
        assert.equal(await match.locator('select').count(), 1);
        assert.equal(await match.locator('[data-match-name]').innerText(), asset.original_name);
        await match.locator('[data-match-accept]').press('Enter');
        assert.equal(await find('text').inputValue(), asset.alt_text);
        assert.equal(await find('apply').textContent(), 'Apply 1');
        assert.equal(await panel.locator('[src*="service-11"]').count(), 0);
        await find('close').click();
        await find('discard').click();
        assert.deepEqual(await stack(), before);
    });

    test('Page images refuses a change of page revision during matching', async t => {
        const {page, stack, find, choose, place, match, panel} = await photos(t, {blocks: [hero, story]});
        const before = await stack();
        await find('batch').press('Enter');
        await choose(studio, dining);
        await place();
        const confirm = match.locator('[data-match-accept]');
        await confirm.waitFor();
        await page.locator('[name=access_revision]').evaluate(input => { input.value = '987654'; });
        await confirm.press('Enter');
        assert.ok(await confirm.isDisabled());
        assert.match(await match.locator('[data-match-notice]').textContent(), /draft changed/);
        await match.locator('[data-match-cancel]').press('Enter');
        await find('notice').getByText(/page changed/).waitFor();
        assert.ok(await find('apply').isDisabled());
        await panel.press('Escape');
        assert.deepEqual(await stack(), before);
    });

    test('Page images verifies descriptions across five block types, undo, save and checked visitor output', async t => {
        const {page, editor, stack, release, trigger, panel, find, items, ready, open, publish, canvases, call} =
            await start(t, {writes: [[path, 200], [base + '/releases', 200]]});
        const before = await stack();
        await open();
        assert.ok(await focused(find('search')));
        assert.match(await trigger.textContent(), /7 images/);
        assert.equal(await items.count(), 7);
        assert.equal(await panel.getByText('Next season').count(), 0);
        assert.ok(!await find('back').isVisible());
        await items.first().locator('img').evaluate(image => image.decode());
        const count = canvases().length;
        const lodge = 'Pine Lodge with a stone terrace & covered porch';
        const portraitText = 'Jane at the trailhead';
        const salad = 'Pumpkin with <rosemary> & thyme';
        await find('search').fill('WEST TERRACE');
        assert.equal(await items.count(), 1);
        await find('search').press('ArrowDown');
        await page.keyboard.press('Enter');
        assert.ok(await focused(find('text')));
        assert.equal(await find('text').inputValue(), 'Our lodge');
        assert.equal(await find('text').getAttribute('maxlength'), '180');
        await find('text').fill(lodge);
        assert.equal(await find('copy').textContent(), 'Copy to 1 matching use');
        await find('copy').press('Enter');
        assert.equal(await find('apply').textContent(), 'Apply 2');
        await find('undo').press('Enter');
        assert.equal(await find('apply').textContent(), 'Apply 1');
        await find('copy').press('Enter');
        await find('search').fill('');
        await find('filter').selectOption('changed');
        assert.equal(await items.count(), 2);
        await find('filter').selectOption('reused');
        assert.equal(await items.count(), 5);
        await find('filter').selectOption('empty');
        assert.equal(await items.count(), 2);
        await find('search').press('Enter');
        await page.keyboard.press('End');
        await page.keyboard.press('Enter');
        assert.equal(await find('name').textContent(), 'Jane Hall');
        await find('text').fill(portraitText);
        await find('filter').selectOption('all');
        await items.nth(4).click();
        await find('text').fill(salad);
        assert.ok(!await find('copy').isVisible(), 'the empty description on the same file is independent');
        await items.nth(1).click();
        assert.match(await find('text').inputValue(), /Illustrated bedroom/);
        assert.equal(await find('status').textContent(), 'From library');
        await find('decorative').click();
        assert.equal(await find('status').textContent(), 'Decorative');
        await items.last().click();
        await find('text').fill('A forest clearing');
        assert.equal(await find('apply').textContent(), 'Apply 6');
        assert.ok(!await find('content').isVisible());
        assert.equal(canvases().length, count, 'local edits never submit individual descriptions');
        assert.deepEqual(await stack(), before);
        const expected = structuredClone(before);
        expected[0].image_alt = lodge;
        expected[2].photo_settings[0] = {alt: ''};
        expected[2].photo_settings[1].alt = lodge;
        expected[3].items[1].image_alt = salad;
        expected[4].quotes[0].image_alt = portraitText;
        expected[5].image_alt = 'A forest clearing';
        await find('apply').press('Enter');
        await panel.waitFor({state: 'detached'});
        await ready();
        await release.waitFor();
        assert.deepEqual(await stack(), expected);
        assert.ok(!await release.locator('[data-release-review]').isVisible());
        await release.locator('[data-release-close]').press('Enter');
        await editor.locator('[data-canvas-undo]').press('Enter');
        await ready();
        assert.deepEqual(await stack(), before);
        await editor.locator('[data-canvas-redo]').press('Enter');
        await ready();
        assert.deepEqual(await stack(), expected);
        const alternatives = [lodge, '', lodge, '', salad, portraitText, 'A forest clearing'];
        const descriptions = root => root.locator('main [data-builder-block] img').evaluateAll(list => list.map(i => i.alt));
        assert.deepEqual(await descriptions(editor.frameLocator('[data-canvas-preview] iframe:visible')), alternatives);

        await publish();
        await release.locator('[data-release-action]').press('Enter');
        await release.locator('[data-release-state][data-confirmed]').waitFor();
        await release.locator('[data-release-review]').press('Enter');
        await page.waitForURL(origin + base + '/releases');
        assert.equal((await call({path: base})).selectedId, null);
        const consent = page.getByRole('checkbox', {name: 'I approve selecting this reviewed release.'});
        assert.ok(!await consent.isChecked());
        await consent.check();
        await page.getByRole('button', {name: 'Publish checked release'}).click();
        await page.getByRole('status').waitFor();
        await page.goto(publicOrigin + '/');
        assert.deepEqual(await descriptions(page), alternatives);
        assert.equal(await page.locator('.gallery-caption').textContent(), 'The west terrace');
        assert.equal(await page.locator('.gallery-card img').nth(1).evaluate(i => i.style.objectPosition), '22% 81%');
        assert.equal(await page.locator('rosemary, .image-review, [data-canvas-block]').count(), 0);
    });

    test('Page images uses keyboard search, discards edits and opens the correct Content controls', async t => {
        const more = structuredClone(all);
        more[3].items[0].image_url = room;
        const {page, editor, stack, trigger, publish, panel, find, items, loaded} = await start(t, {blocks: more});
        const original = await stack();
        const settings = editor.locator('[data-images-open]');
        await editor.locator('[data-canvas-setup]').press('Enter');
        await settings.press('Enter');
        await loaded();
        const search = find('search');
        await search.fill('No pictures match');
        assert.equal(await items.count(), 0);
        assert.ok(await find('detail').isHidden());
        await search.press('ArrowDown');
        await page.keyboard.press('Enter');
        assert.ok(await focused(search));
        await search.press('ArrowDown');
        await page.keyboard.press('ArrowRight');
        assert.ok(await focused(items.nth(1)));
        await page.keyboard.press('End');
        assert.ok(await focused(items.last()));
        await page.keyboard.press('Home');
        await page.keyboard.press('Enter');
        await find('next').press('Enter');
        assert.match(await find('source').textContent(), /Photo 1/);
        await find('prev').press('Enter');
        await find('text').fill('A smaller lodge');
        await find('copy').press('Enter');
        await page.keyboard.press('Control+s');
        await page.keyboard.press('Escape');
        await find('discard').press('Enter');
        await panel.waitFor({state: 'detached'});
        assert.ok(await focused(settings));
        assert.deepEqual(await stack(), original);

        await settings.press('Enter');
        await loaded();
        await search.fill('terrace');
        await find('content').press('Enter');
        await panel.waitFor({state: 'detached'});
        assert.equal(await editor.locator('#visual-section').inputValue(), '2');
        assert.ok(await focused(editor.locator('[data-visual-photo="1"][aria-pressed=true]')));
        const shortcut = editor.locator('[data-images-inspector]');
        await shortcut.press('Enter');
        await loaded();
        assert.match(await find('source').textContent(), /Photo 2/);
        await panel.press('Escape');
        assert.ok(await focused(shortcut));
        await editor.locator('[data-panel=design]').press('Enter');
        assert.ok(await shortcut.isHidden());
        await publish();
        await trigger.press('Enter');
        await loaded();
        await search.fill('Wild dinners');
        await find('content').press('Enter');
        await panel.waitFor({state: 'detached'});
        assert.equal(await editor.locator('#visual-section').inputValue(), '3');
        const picker = editor.locator('.visual-fields [data-editor-entry="1"] .studio-media-controls');
        assert.ok(await focused(picker.locator('summary')));
        assert.ok(await picker.evaluate(node => node.open));
        await shortcut.press('Enter');
        await loaded();
        assert.equal(await find('name').textContent(), 'Wild dinners');
        assert.ok(await focused(find('text')));
        await panel.press('Escape');
        assert.deepEqual(await stack(), original);
    });

    test('Page images validates UTF-8 and gallery length, protects unrelated uses and preserves sparse settings', async t => {
        const repeat = {type: 'gallery', heading: 'Rooms', items: [room, cabin, room]};
        const {open, stack, panel, find, items, canvases, ready} = await start(t, {blocks: [hero, repeat, gallery]});
        const original = await stack();
        await open();
        const count = canvases().length;
        await find('text').fill('a'.repeat(181));
        assert.ok(!await find('copy').isVisible(), 'never truncate a hero description for the gallery');
        await find('text').fill('雪'.repeat(134));
        assert.ok(await find('apply').isDisabled());
        assert.match(await find('error').textContent(), /Shorten/);
        await items.last().click();
        await find('fix').click();
        assert.equal(await find('text').inputValue(), '雪'.repeat(134));
        await find('before').locator('summary').press('Enter');
        assert.equal(await find('before').locator('p').textContent(), 'Our lodge');
        await find('text').fill('Two\nlines');
        assert.match(await find('error').textContent(), /single line/);
        await find('reset').click();
        assert.equal(await find('text').inputValue(), 'Our lodge');
        assert.ok(await find('apply').isDisabled());
        await items.nth(3).click();
        await find('text').fill('Garden room, looking west');
        await items.nth(1).click();
        await find('text').fill('The lake room');
        assert.equal(await find('copy').textContent(), 'Copy to 1 matching use');
        await find('copy').click();
        assert.equal(canvases().length, count);
        await find('apply').click();
        await panel.waitFor({state: 'detached'});
        await ready();
        original[1].photo_settings = [{alt: 'The lake room'}, null, {alt: 'Garden room, looking west'}];
        original[2].photo_settings[0] = {alt: 'The lake room'};
        assert.deepEqual(await stack(), original);
    });

    test('Page images keeps external images offline and rejects stale or mismatched responses before applying', async t => {
        const remote = {...story, image_url: 'https://example.org/private.jpg?secret=abc'};
        const {page, stack, publish, trigger, panel, find, items, loaded, ready, canvases, call} =
            await start(t, {blocks: [hero, remote]});
        const original = await stack();
        const canvas = '**/builder/canvas';
        const once = handler => page.route(canvas, handler, {times: 1});
        await publish();
        await once(route => route.fulfill({status: 503, body: '{}'}));
        await trigger.press('Enter');
        await find('retry').waitFor();
        assert.match(await find('notice').textContent(), /preview/);
        await find('retry').press('Enter');
        await loaded();
        await items.nth(1).click();
        assert.match(await find('photo').textContent(), /External image hidden/);
        assert.equal(await panel.locator('img[src*="example.org"]').count(), 0);
        assert.doesNotMatch(await panel.innerText(), /secret=|private\.jpg/);
        await find('text').fill('A wooded glade');
        const result = canvases().at(-1).result;
        await once(route => route.fulfill({status: 200, contentType: 'application/json', body: result.bytes}));
        await find('apply').press('Enter');
        await find('retry').waitFor();
        assert.match(await find('notice').textContent(), /didn’t match/);
        assert.ok(await find('apply').isDisabled());
        assert.deepEqual(await stack(), original);

        const changeRevision = () => page.locator('[name=access_revision]').evaluate(el => { el.value = '987654'; });
        await once(async route => {
            await changeRevision();
            const form = Object.fromEntries(new URLSearchParams(route.request().postData()));
            const proposed = await call({path: base + '/canvas', method: 'POST', form});
            assert.equal(proposed.status, 200);
            await route.fulfill({json: JSON.parse(proposed.body)});
        });
        await find('retry').click();
        await find('notice').getByText(/page changed/).waitFor();
        assert.ok(await find('apply').isDisabled());
        await panel.press('Escape');
        await find('discard').press('Enter');
        await ready();
        assert.ok(await focused(trigger));
        assert.deepEqual(await stack(), original);
    });

    test('Page images guards pending saves and page-size limits and never appears for members or hidden photos', async t => {
        for (const mode of ['draft', 'members', 'pending']) {
            await t.test(mode, async t => {
                const blocks = mode === 'draft' ? [draft, {type: 'content', heading: 'About', body: 'By the lake.'}] : [hero];
                const {page, editor, stack, ready, publish, trigger, panel, find, loaded, canvases} = await start(t, {blocks});
                const before = await stack();
                if (mode === 'members') {
                    await editor.locator('[data-canvas-done]').click();
                    await page.locator('[name=access_visibility]').selectOption('members');
                    await page.locator('[data-builder-content-link]').click();
                    await ready();
                }
                if (mode !== 'pending') {
                    await editor.locator('[data-canvas-setup]').press('Enter');
                    assert.ok(await editor.locator('[data-images-open]').isHidden());
                    assert.ok(await editor.locator('[data-images-stage]').isHidden());
                    await publish();
                    assert.ok(await trigger.isHidden());
                    return;
                }
                await publish();
                const form = page.locator('#builder-editor-form');
                await form.evaluate(el => el.setAttribute('aria-busy', 'true'));
                await trigger.press('Enter');
                assert.match(await find('notice').textContent(), /finish saving/);
                await form.evaluate(el => el.removeAttribute('aria-busy'));
                await find('retry').click();
                await loaded();
                await find('text').fill('A snowy cabin');
                const count = canvases().length;
                const limit = Number(await page.locator('[data-stack-input]').getAttribute('data-page-limit'));
                assert.ok(limit > 0);
                await form.evaluate((el, size) => {
                    const field = document.createElement('input');
                    field.name = 'over_budget';
                    field.value = '雪'.repeat(Math.ceil(size / 3));
                    el.append(field);
                }, limit);
                await find('apply').press('Enter');
                assert.match(await find('notice').textContent(), /too large to save/);
                assert.equal(canvases().length, count);
                await form.evaluate(el => { el.dataset.draftPaused = 'true'; });
                assert.match(await find('notice').textContent(), /page changed/);
                assert.ok(await find('apply').isDisabled());
                await panel.press('Escape');
                await find('discard').press('Enter');
                assert.deepEqual(await stack(), before);
            });
        }
    });

    test('Page images keeps search and editing reachable at phone, tablet, desktop and enlarged sizes', async t => {
        const long = 'Lakeside'.repeat(11);
        const {page, panel, open, stack, find, items, trigger} = await start(t, {
            width: 390, touch: true, blocks: [{...hero, heading: long}, gallery, portrait],
        });
        const assertFit = async () => {
            const overflow = await panel.evaluate(root => {
                const nodes = [root, ...root.querySelectorAll('header, footer, section, button, [data-images-list], .image-review-body')];
                return nodes.filter(el => el.clientWidth && el.scrollWidth > el.clientWidth + 1)
                    .map(el => [el.className || el.tagName, el.clientWidth, el.scrollWidth]);
            });
            assert.deepEqual(overflow, []);
        };
        const before = await stack();
        await open();
        for (const [width, height, zoom] of [[320, 640, 100], [390, 844, 100], [768, 920, 100],
            [1200, 800, 100], [1440, 900, 100], [1024, 720, 200], [667, 375, 100], [320, 640, 200]]) {
            await page.setViewportSize({width, height});
            await page.evaluate(zoom => document.documentElement.style.fontSize = zoom + '%', zoom);
            if (await find('back').isVisible()) await find('back').tap();
            await assertFit();
            assert.ok(await items.locator('small').evaluateAll(labels => labels.every(label =>
                label.scrollWidth <= label.clientWidth + 1 && label.scrollHeight <= label.clientHeight + 1)),
                'keep the item number visible even in a narrow gallery');
            const preview = await items.first().locator('.image-swatch').boundingBox();
            assert.ok(preview.height >= 78 && preview.width > 100, 'the grid keeps photos readable when rows exceed the viewport');
            await items.first().tap();
            await find('text').fill('Snow falls on the cabin porch');
            await assertFit();
            await find('reset').tap();
            assert.equal(await find('text').inputValue(), 'Our lodge');
            await find('next').tap();
            assert.match(await find('source').textContent(), /Gallery/);
            if (await find('back').isVisible()) await find('back').tap();
        }
        await find('close').tap();
        await panel.waitFor({state: 'detached'});
        assert.ok(await focused(trigger));
        assert.deepEqual(await stack(), before);
    });

    if (process.env.BUILDER_VERIFY_ALL_PREVIEWS === '1') {
        test('Page images reviews every authored image placement and verifies one complete edit per batch',
            {timeout: 900000}, async t => {
                const {page, call, editor, ready, stack, panel, items, find, open} = await start(t);
                const catalog = await page.locator('[data-builder-authored-catalog]').evaluate(el => JSON.parse(el.textContent));
                assert.ok(catalog.length >= 1000);
                assert.equal(new Set(catalog.map(entry => entry.id)).size, catalog.length);
                // Use the stored schema and the rendered canvas as independent checks
                // on the number, order and specific destinations of the edits.
                const photos = block => {
                    if (block.type === 'gallery') return block.items;
                    return (block.quotes || block.items || [block]).flatMap(item => item.image_url || []);
                };
                const designs = catalog.filter(entry => photos(entry.content).length);
                assert.ok(designs.length > 0);
                let total = 0;
                for (let offset = 0; offset < designs.length; offset += 15) {
                    const batch = designs.slice(offset, offset + 15);
                    const blocks = batch.map(entry => entry.content);
                    const sources = blocks.flatMap(photos);
                    const ids = batch.map(entry => entry.id).join(', ');
                    await page.goto('about:blank');
                    const current = (await call({path})).pages.find(p => Number(p.id) === 1);
                    const saved = await call({path, method: 'POST', form: {
                        _csrf: 'authoring-release-token', title: 'Review photos', slug: '/', is_homepage: '1',
                        access_revision: String(current.current_revision_id), content_mode: 'blocks',
                        block_stack_json: JSON.stringify(blocks),
                    }});
                    assert.equal(saved.status, 302, ids);
                    await page.goto(origin + path + '#design');
                    await ready();
                    const expected = await stack();
                    await open();
                    assert.equal(await items.count(), sources.length, ids);
                    assert.deepEqual(await items.locator('img').evaluateAll(list => list.map(img => img.getAttribute('src'))), sources, ids);
                    for (const width of [320, 768, 1200]) {
                        await page.setViewportSize({width, height: 850});
                        assert.ok(await panel.evaluate(el => el.scrollWidth <= el.clientWidth + 1), ids);
                        assert.ok(await items.evaluateAll(list => list.every(node =>
                            node.scrollWidth <= node.clientWidth + 1 && node.querySelector('.image-swatch').clientHeight >= 78)), ids);
                    }
                    const alternatives = sources.map((_, index) => 'Page image ' + (total + index + 1));
                    await items.evaluateAll((buttons, descriptions) => {
                        const input = document.querySelector('.image-review[open] [data-images-text]');
                        buttons.forEach((button, i) => {
                            button.click();
                            input.value = descriptions[i];
                            input.dispatchEvent(new Event('input', {bubbles: true}));
                        });
                    }, alternatives);
                    assert.equal(await find('apply').textContent(), 'Apply ' + sources.length, ids);
                    await find('apply').press('Enter');
                    await panel.waitFor({state: 'detached'});
                    await ready();
                    let index = 0;
                    for (const block of expected) {
                        if (block.type === 'gallery') {
                            block.photo_settings = block.items.map((_, i) => ({
                                ...block.photo_settings?.[i], alt: alternatives[index++],
                            }));
                        } else {
                            for (const row of block.items || block.quotes || [block]) {
                                if (row.image_url) row.image_alt = alternatives[index++];
                            }
                        }
                    }
                    assert.deepEqual(await stack(), expected, ids);
                    const frame = editor.frameLocator('[data-canvas-preview] iframe:visible');
                    assert.deepEqual(await frame.locator('main [data-builder-block] img')
                        .evaluateAll(list => list.map(img => img.alt)), alternatives, ids);
                    total += sources.length;
                }
                t.diagnostic(designs.length + ' distinct designs · ' + total + ' image placements · 320, 768 and 1200px');
            });
    }
}
