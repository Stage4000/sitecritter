import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';

const origin = 'https://platform.example.test';
const index = '/services/10/builder';

export function registerSavedPageCases({test, browser, bridge, bootstrap}) {
    async function open(t, width, script = true, prepare = null) {
        const call = bridge(t);
        const before = await call({path: index, selectInitialFixtureRelease: true});
        const snapshot = prepare ? await prepare(call, before) : before;
        const ctx = await browser().newContext({
            viewport: {width, height: 840}, javaScriptEnabled: script,
            colorScheme: width === 320 ? 'dark' : 'light',
        });
        t.after(async () => {
            await ctx.unrouteAll({behavior: 'wait'});
            await ctx.close();
        });
        const previews = [];
        // The document the owner actually loaded determines which revision is allowed.
        let rendered = snapshot.pages;
        await ctx.route('**/*', async route => {
            const request = route.request();
            const url = new URL(request.url());
            assert.equal(request.method(), 'GET');
            if (url.href === 'https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css') {
                return route.fulfill({contentType: 'text/css', body: bootstrap});
            }
            assert.equal(url.origin, origin);
            if (url.pathname === '/favicon.ico') return route.fulfill({status: 204});
            if (/^\/assets\/[a-z0-9.-]+\.(css|js)$/.test(url.pathname)) {
                return route.fulfill({contentType: url.pathname.endsWith('.css') ? 'text/css' : 'text/javascript',
                    body: readFileSync(new URL('../../public' + url.pathname, import.meta.url))});
            }
            if ([
                '/assets/builder-demos/stay-hero.webp',
                '/assets/builder-demos/cover-gardens-detail.webp',
                '/assets/builder-demos/cover-gardens-hero.webp',
                '/assets/builder-demos/cover-courtyard-hero.webp',
                '/assets/builder-demos/cover-courtyard-detail.webp',
                '/assets/builder-demos/cover-flowers-detail.webp',
                '/assets/builder-demos/cover-bakery-hero.webp',
                '/assets/builder-demos/cover-pilates-detail.webp',
                '/assets/builder-demos/cover-stoneware-hero.webp',
            ].includes(url.pathname)) {
                return route.fulfill({contentType: 'image/webp', body: readFileSync(new URL('../../public' + url.pathname, import.meta.url))});
            }
            const preview = url.pathname.match(/^\/services\/10\/builder\/pages\/([1-9]\d*)\/preview$/);
            assert.ok(url.pathname === index || preview, url.pathname);
            if (preview) {
                const page = rendered.find(row => Number(row.id) === Number(preview[1]));
                assert.ok(page);
                const embedded = url.searchParams.has('embedded') ? 'embedded=1&' : '';
                assert.equal(url.search, '?' + embedded + 'reviewed_revision=' + page.current_revision_id);
            }
            const result = await call({path: url.pathname, query: Object.fromEntries(url.searchParams)});
            if (preview) previews.push([url.pathname, result.status]);
            else rendered = result.pages;
            if (preview && url.searchParams.has('embedded')) {
                assert.match(result.csp, /default-src 'none'/);
                assert.match(result.csp, /img-src 'self' data:/);
            }
            return route.fulfill({status: result.status, contentType: 'text/html', body: result.body,
                headers: result.csp ? {'Content-Security-Policy': result.csp} : {}});
        });
        const page = await ctx.newPage();
        page.setDefaultTimeout(6000);
        return {page, call, before, snapshot, previews};
    }

    const previewsView = page => page.getByRole('button', {name: 'Previews', exact: true});
    const covers = page => page.locator('.page-shot .builder-quick-view');
    const rows = page => page.locator('.builder-page-row:visible');

    for (const layout of ['hero-campaign-poster', 'hero-event-billboard']) {
        test('Visual pages keep text clear of the image around the tablet breakpoint for ' + layout, async t => {
            const {page} = await open(t, 1200, true, async (call, before) => {
                const edited = await call({method: 'POST', path: index + '/pages/2', form: {
                    _csrf: 'publication-fixture-token', title: 'Open call', slug: '/contact', content_mode: 'blocks',
                    access_revision: String(before.pages.find(row => Number(row.id) === 2).current_revision_id),
                    block_stack_json: JSON.stringify([{
                        type: 'hero', style: {layout}, heading: 'A fortnight at the cabin.',
                        subheading: 'Open call for artists and makers', body: 'A quiet place to take a new idea seriously.',
                        image_url: '/assets/builder-demos/stay-hero.webp', image_alt: 'A cabin among the trees',
                        button: {label: 'Request the application', url: '#contact'},
                    }]),
                }});
                assert.equal(edited.status, 302);
                return edited;
            });
            await page.goto(origin + index);
            await page.getByLabel('Find by title or slug').fill('Open call');
            await previewsView(page).press('Enter');
            await covers(page).waitFor();
            await page.getByRole('button', {name:'Tablet', exact:true}).press('Enter');
            const verify = async frame => {
                const hero = frame.locator('[data-layout="' + layout + '"]');
                await hero.locator('.hero-image img').evaluate(img => img.decode());
                const result = await hero.evaluate(section => {
                    const image = section.querySelector('.hero-image img').getBoundingClientRect();
                    const fields = [...section.querySelectorAll('h1, .lead, .content-copy, .button')];
                    const obscured = fields.filter(field => {
                        const box = field.getBoundingClientRect();
                        return box.left < image.right && box.right > image.left && box.top < image.bottom && box.bottom > image.top;
                    });
                    return [fields.length, obscured.map(field => field.textContent.trim())];
                });
                assert.deepEqual(result, [4, []]);
            };
            const thumbnail = page.frameLocator('.page-shot iframe');
            await verify(thumbnail);
            assert.equal(await thumbnail.locator('.hero > .shell.row').evaluate(el =>
                getComputedStyle(el).gridTemplateColumns.split(' ').length), 1, 'no implicit desktop tracks at tablet width');
            await covers(page).press('Enter');
            const dialog = page.getByRole('dialog', {name:'Saved preview'});
            const frame = dialog.frameLocator('iframe:visible');
            await verify(frame);
            await dialog.getByLabel('Preview width').selectOption('1200');
            // A wide viewport can still contain a narrow hero in the editor.
            for (const width of [767, 768, 800, 831, 832, 1200]) {
                await frame.locator('main').evaluate((main, width) => { main.style.width = width + 'px'; }, width);
                await verify(frame);
            }
        });
    }

    test('Visual pages never preload protected or unreadable drafts, even when filtered', async t => {
        const {page, previews, snapshot} = await open(t, 390, true,
            call => call({path: index, fixtureProtectedDrafts: true}));
        assert.ok(!snapshot.body.includes('Private contents'));
        assert.ok(!snapshot.body.includes('Subscription prompt'));
        await page.goto(origin + index);
        await previewsView(page).press('Enter');
        await covers(page).nth(1).waitFor();
        assert.equal(await page.locator('.page-shot').count(), 4);
        assert.equal(await page.locator('tr[data-page-cover]').count(), 2);
        await covers(page).first().press('Enter');
        const dialog = page.getByRole('dialog', {name: 'Saved preview'});
        await dialog.locator('iframe:visible').waitFor();
        assert.equal(await dialog.getByLabel('Page to preview').locator('option').count(), 2);
        await page.keyboard.press('Escape');
        await dialog.waitFor({state:'hidden'});
        await page.getByRole('button', {name:'Filters', exact:true}).press('Enter');
        for (const [feature, message] of [['members', 'Protected page'], ['unknown', 'No preview to show']]) {
            await page.getByLabel('Pages with').selectOption(feature);
            assert.equal(await rows(page).count(), 1);
            assert.equal(await page.locator('.page-shot [role=status]').innerText(), message);
            assert.equal(await page.locator('.page-shot iframe').count(), 0);
            assert.equal(await rows(page).locator('[data-edit-page]').count(), 1);
        }
        assert.equal(previews.length, 3);
        assert.ok(previews.every(([path]) => /\/pages\/[12]\/preview$/.test(path)));
    });

    test('Visual pages reject a late edit and never silently replace a reviewed revision', async t => {
        const {page, previews, call} = await open(t, 390);
        await page.goto(origin + index);
        await page.getByLabel('Find by title or slug').fill('contact');
        const changed = await call({path: index, saveNewContactSlug:true});
        await previewsView(page).press('Enter');
        const retry = page.getByRole('button', {name:'Try again for Contact'});
        await retry.waitFor();
        assert.equal(await page.locator('.page-shot iframe').count(), 0);
        await retry.press('Enter');
        await retry.waitFor();
        assert.ok(await retry.evaluate(el => document.activeElement === el));
        assert.deepEqual(previews, Array(2).fill([index + '/pages/2/preview', 409]));
        await page.reload();
        assert.ok(await previewsView(page).isVisible());
        assert.equal(await page.locator('.page-shot').count(), 0);
        assert.equal(previews.length, 2);
        await page.getByLabel('Find by title or slug').fill('reach');
        await previewsView(page).press('Enter');
        await covers(page).waitFor();
        assert.deepEqual(previews.at(-1), [index + '/pages/2/preview', 200]);
        const after = await call({path:index});
        for (const key of ['selected', 'audits', 'revision', 'pages']) assert.deepEqual(after[key], changed[key]);
    });

    test('Visual pages refuse a sign-in document and retry only that card', async t => {
        const {page, previews} = await open(t, 320);
        await page.route('**/pages/2/preview?*', route => route.fulfill({
            contentType: 'text/html', body:'<main>Sign in</main>',
        }), {times:1});
        await page.goto(origin + index);
        await previewsView(page).press('Enter');
        await covers(page).first().waitFor();
        const retry = page.getByRole('button', {name:'Try again for Contact'});
        await retry.waitFor();
        assert.equal(await page.locator('.page-shot iframe').count(), 1);
        assert.deepEqual(previews, [[index + '/pages/1/preview', 200]]);
        await retry.press('Enter');
        await covers(page).nth(1).waitFor();
        assert.ok(await covers(page).nth(1).evaluate(el => document.activeElement === el));
        assert.deepEqual(previews.at(-1), [index + '/pages/2/preview', 200]);
        assert.equal(previews.length, 2);
    });

    test('Visual pages discard pending previews and retain unsaved website settings on view changes', async t => {
        const {page, previews} = await open(t, 1440);
        await page.goto(origin + index);
        const site = page.getByLabel('Website name', {exact:true});
        await page.locator('#builder-tools').press('Enter');
        await site.fill('Unsaved name');
        await page.locator('#builder-tools').press('Enter');
        await page.getByLabel('Find by title or slug').fill('contact');
        const pending = Promise.withResolvers();
        const held = page.waitForRequest('**/pages/2/preview?*');
        await page.route('**/pages/2/preview?*', async route => {
            await pending.promise;
            await route.fulfill({contentType:'text/html', body:'<body><div class="preview-banner"></div><main>Late preview</main></body>'});
        }, {times:1});
        await previewsView(page).press('Enter');
        try {
            await held;
            await page.getByRole('button', {name:'Cards', exact:true}).press('Enter');
        } finally {
            pending.resolve();
        }
        assert.equal(await page.locator('.page-shot').count(), 0);
        await page.getByLabel('Find by title or slug').fill('home');
        await previewsView(page).press('Enter');
        await covers(page).waitFor();
        assert.deepEqual(previews, [[index + '/pages/1/preview', 200]]);
        assert.equal(await site.inputValue(), 'Unsaved name');
        assert.equal(await page.locator('.page-shot iframe').count(), 1);
        assert.ok(await page.frameLocator('.page-shot iframe').getByText('Home', {exact:true}).first().isVisible());
    });

    test('Visual pages reject a mismatched card before it requests any draft', async t => {
        const {page, previews} = await open(t, 1440);
        await page.goto(origin + index);
        await rows(page).evaluateAll(([home, contact]) => {
            contact.dataset.pageCover = home.dataset.pageCover;
            home.querySelector('[data-preview-page]').href = 'https://third-party.invalid/preview';
        });
        await previewsView(page).press('Enter');
        await page.getByText('Preview unavailable. Refresh Builder', {exact:false}).nth(1).waitFor();
        assert.equal(await page.locator('.page-shot iframe').count(), 0);
        assert.deepEqual(previews, []);
    });

    test('Visual pages leave Cards and List usable when the optional module is missing', async t => {
        const {page, previews} = await open(t, 390);
        await page.route('**/assets/builder-page-previews.js*', route => route.abort());
        await page.goto(origin + index);
        await previewsView(page).press('Enter');
        await page.getByText('Previews could not load.', {exact:false}).waitFor();
        assert.equal(await previewsView(page).getAttribute('aria-pressed'), 'false');
        await page.getByRole('button', {name:'List', exact:true}).press('Enter');
        assert.equal(await rows(page).count(), 2);
        await page.getByLabel('Find by title or slug').fill('contact');
        assert.equal(await rows(page).locator('[data-edit-page]').getAttribute('href'), index + '/pages/2#design');
        assert.deepEqual(previews, []);
    });

    for (const width of [320, 768, 1440]) {
        test('Visual pages resize actual drafts, inspect and return to the same card at ' + width, async t => {
            const {page, before, previews, call} = await open(t, width);
            await page.goto(origin + index);
            const panel = page.locator('#builder-pages');
            const toggle = previewsView(page);
            const frames = panel.locator('.page-shot iframe');
            assert.deepEqual(previews, []);
            await toggle.press('Space');
            await covers(page).nth(1).waitFor();
            assert.equal(await toggle.getAttribute('aria-pressed'), 'true');
            assert.equal(previews.length, 2);
            const view = panel.getByRole('group', {name: 'Preview size'});
            for (const [name, size, height] of [['Desktop',1200,760], ['Tablet',768,1024], ['Phone',390,844]]) {
                await view.getByRole('button', {name}).press('Enter');
                for (const frame of await frames.all()) {
                    assert.deepEqual(await frame.evaluate(el => [el.contentWindow.innerWidth, el.contentWindow.innerHeight,
                        el.getAttribute('sandbox'), el.referrerPolicy, el.inert, el.tabIndex, el.contentDocument.querySelector('.preview-banner')]),
                    [size, height, 'allow-same-origin', 'no-referrer', true, -1, null]);
                }
                for (const scale of [100, 200]) {
                    await page.evaluate(s => document.documentElement.style.fontSize = s + '%', scale);
                    const failures = await panel.evaluate(el => {
                        const targets = el.querySelectorAll('.page-view-switch button, .page-shot button, .builder-row-actions a, #builder-page-order');
                        return [el, ...targets].filter(node => node.offsetWidth && (node.scrollWidth > node.clientWidth + 1
                            || node.offsetHeight < 44)).map(node => node.id || node.outerHTML.slice(0, 85));
                    });
                    assert.deepEqual(failures, [], name + ' at ' + width + '/' + scale);
                }
                await page.evaluate(() => document.documentElement.style.fontSize = '');
            }
            assert.equal(previews.length, 2, 'resizing uses the existing saved documents');
            const second = covers(page).nth(1);
            await second.press('Enter');
            const dialog = page.getByRole('dialog', {name:'Saved preview'});
            const size = dialog.getByLabel('Preview width');
            const frame = dialog.locator('iframe:visible');
            await frame.waitFor();
            assert.equal(await size.inputValue(), '390');
            assert.equal(await dialog.getByRole('link', {name: 'Edit page'}).getAttribute('href'), origin + index + '/pages/2#design');
            for (const target of ['390', '768', '1200']) {
                await size.selectOption(target);
                assert.equal(await frame.evaluate(el => el.contentWindow.innerWidth), Number(target));
                assert.equal(await frame.evaluate(el => {
                    const rect = el.getBoundingClientRect(), parent = el.parentElement.getBoundingClientRect();
                    return rect.left >= parent.left - 1 && rect.right <= parent.right + 1 && Math.abs(rect.top - parent.top) <= 2;
                }), true, 'expanded ' + target + ' fits the canvas at ' + width);
            }
            await dialog.getByRole('button', {name: 'Previous page'}).press('Enter');
            await dialog.frameLocator('iframe:visible').getByRole('heading', {name:'Home', exact:true}).first().waitFor();
            assert.equal(await size.inputValue(), '1200');
            await page.keyboard.press('Escape');
            await page.locator('.builder-quick-preview iframe').waitFor({state:'detached'});
            assert.ok(await second.evaluate(el => document.activeElement === el));
            await panel.getByRole('button', {name: 'List', exact:true}).press('Enter');
            assert.equal(await frames.count(), 0);
            assert.equal(await panel.locator('.builder-row-name .builder-quick-view:visible').count(), 2);
            assert.equal(previews.length, 4);
            const after = await call({path: index});
            for (const key of ['selected', 'audits', 'revision', 'pages']) assert.deepEqual(after[key], before[key]);
        });
    }

    test('Visual pages bound work to four results and follow filters and sort across groups', async t => {
        const {page, call, snapshot, previews} = await open(t, 1200, true,
            call => call({path: index, fixtureVisualPages: true}));
        await page.goto(origin + index);
        const order = page.getByLabel('Sort pages');
        const names = () => rows(page).locator('[data-page-title]').allTextContents();
        const original = await names();
        assert.equal(original.length, 7);
        await order.selectOption('recent');
        assert.equal((await names())[0], 'Prices');
        await order.selectOption('title');
        const titles = ['Bookings', 'Contact', 'Home', 'Prices', 'Study 2', 'Study 10', 'Visit'];
        assert.deepEqual(await names(), titles);
        assert.deepEqual(previews, []);
        await previewsView(page).press('Enter');
        await covers(page).nth(3).waitFor();
        assert.deepEqual(await names(), titles.slice(0, 4));
        assert.equal(previews.length, 4);
        const bar = page.locator('#builder-page-previews');
        const next = bar.getByRole('button', {name:'Next group of pages'});
        const prev = bar.getByRole('button', {name:'Previous group of pages'});
        await next.press('Enter');
        await covers(page).nth(2).waitFor();
        assert.deepEqual(await names(), titles.slice(4));
        assert.equal(previews.length, 7);
        assert.equal(await page.locator('.page-shot iframe').count(), 3);
        assert.ok(await next.isDisabled());
        assert.ok(await prev.evaluate(el => document.activeElement === el));
        assert.equal(await bar.getByRole('status').innerText(), '5–7 of 7');
        await covers(page).first().press('Space');
        const dialog = page.getByRole('dialog', {name: 'Saved preview'});
        const select = dialog.getByLabel('Page to preview');
        assert.equal(await select.locator('option').count(), 7);
        assert.equal(await select.evaluate(el => el.selectedIndex), 4);
        await dialog.getByRole('button', {name:'Previous page'}).press('Enter');
        await dialog.frameLocator('iframe:visible').getByRole('heading', {name:'Prices'}).first().waitFor();
        await page.keyboard.press('Escape');
        await dialog.waitFor({state:'hidden'});
        await page.getByLabel('Pages with').selectOption('unlisted');
        assert.deepEqual(await names(), ['Study 2']);
        assert.ok(await next.isHidden());
        await page.getByLabel('Find by title or slug').fill('contact');
        assert.equal(await page.locator('.page-shot iframe').count(), 0);
        assert.ok(await bar.isHidden());
        await page.getByRole('button', {name:'Clear filters'}).press('Enter');
        await covers(page).nth(3).waitFor();
        assert.deepEqual(await names(), titles.slice(0, 4));
        await order.selectOption('changes');
        await covers(page).nth(3).waitFor();
        assert.deepEqual(await names(), original.slice(2,6));
        await page.locator('.table-responsive + .page-preview-steps [data-move="1"]').press('Enter');
        await covers(page).nth(2).waitFor();
        assert.ok(await prev.evaluate(el => document.activeElement === el));
        await page.getByRole('button', {name:'Cards', exact:true}).press('Enter');
        assert.equal(await page.locator('.page-shot iframe').count(), 0);
        await order.selectOption('');
        assert.deepEqual(await names(), original);
        const after = await call({path: index});
        for (const key of ['selected', 'audits', 'revision', 'pages']) assert.deepEqual(after[key], snapshot[key]);
    });

    for (const width of [320, 768, 1440]) {
        test('Saved page browser follows visible drafts without saving or publishing at ' + width, async t => {
            const {page, before, call, previews} = await open(t, width);
            await page.goto(origin + index);
            assert.deepEqual(previews, []);
            const browse = page.getByRole('button', {name: 'Preview pages', exact: true});
            const dialog = page.getByRole('dialog', {name: 'Saved preview'});
            const select = dialog.getByRole('combobox', {name: 'Page to preview'});
            const frame = dialog.locator('iframe');
            await browse.press('Enter');
            await frame.waitFor();
            assert.equal(await frame.getAttribute('sandbox'), 'allow-same-origin');
            assert.equal(await frame.getAttribute('referrerpolicy'), 'no-referrer');
            assert.equal(await select.locator('option').count(), 2);
            assert.equal(await dialog.getByRole('button', {name: 'Previous page'}).isDisabled(), true);
            const phone = dialog.getByRole('button', {name: 'Phone width'});
            if (width >= 768) {
                await phone.press('Enter');
                assert.equal((await frame.boundingBox()).width, 390);
                await phone.press('Enter');
                assert.ok((await frame.boundingBox()).width > 390);
            } else {
                assert.equal(await phone.count(), 0);
            }
            assert.deepEqual(previews, [[index + '/pages/1/preview', 200]]);
            await dialog.getByRole('button', {name: 'Next page'}).press('Enter');
            await page.frameLocator('dialog iframe').getByRole('heading', {name: 'Contact', exact: true}).waitFor();
            assert.equal(await dialog.getByRole('link', {name: 'Edit page'}).getAttribute('href'), origin + index + '/pages/2#design');
            assert.equal(await frame.evaluate(el => [...el.contentDocument.querySelectorAll('a,button,input')].every(node => node.inert)), true);
            assert.deepEqual(previews.at(-1), [index + '/pages/2/preview', 200]);
            await select.selectOption({index: 0});
            await frame.waitFor();
            for (const scale of [100, 200]) {
                await page.evaluate(size => document.documentElement.style.fontSize = size + '%', scale);
                assert.ok(await dialog.evaluate(el => el.scrollWidth <= el.clientWidth));
                assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
            }
            await page.keyboard.press('Escape');
            await dialog.waitFor({state:'hidden'});
            // The native close event disposes the preview after the dialog becomes hidden.
            // Use the DOM locator: the accessible dialog is no longer discoverable.
            await page.locator('dialog iframe').waitFor({state:'detached'});
            assert.equal(await page.locator('dialog iframe').count(), 0);
            assert.ok(await browse.evaluate(el => el === document.activeElement));

            await page.getByLabel('Find by title or slug').fill('contact');
            const quick = page.getByRole('button', {name: 'Quick preview of Contact'});
            await quick.press('Enter');
            await frame.waitFor();
            assert.equal(await select.locator('option').count(), 1);
            assert.equal(await dialog.getByRole('button', {name: 'Next page'}).isDisabled(), true);
            await dialog.getByRole('button', {name: 'Close', exact: true}).press('Enter');
            await dialog.waitFor({state:'hidden'});
            // The native close event disposes the preview after the dialog becomes hidden.
            // Use the DOM locator: the accessible dialog is no longer discoverable.
            await page.locator('dialog iframe').waitFor({state:'detached'});
            assert.ok(await quick.evaluate(el => el === document.activeElement));
            const filters = page.getByRole('button', {name:'Filters', exact:true});
            if (await filters.isVisible()) await filters.press('Enter');
            await page.getByRole('checkbox', {name: 'Unpublished changes'}).check();
            assert.ok(await browse.isDisabled());
            assert.equal(await page.locator('.builder-page-row:visible').count(), 0);
            await page.getByRole('button', {name: 'Clear filters'}).press('Enter');
            assert.equal(await page.locator('.builder-page-row:visible').count(), 2);
            const after = await call({path: index});
            for (const key of ['selected', 'audits', 'revision', 'pages']) assert.deepEqual(after[key], before[key]);
        });
    }

    test('Saved page browser refuses to substitute another revision after a concurrent edit', async t => {
        const {page, before, call, previews} = await open(t, 390);
        await page.goto(origin + index);
        const changed = await call({path: index, saveNewContactSlug: true});
        assert.deepEqual(changed.selected, before.selected);
        await page.getByRole('button', {name: 'Quick preview of Contact'}).press('Enter');
        await page.getByText('This version is unavailable.', {exact: false}).waitFor();
        assert.deepEqual(previews, [[index + '/pages/2/preview', 409]]);
        assert.equal(await page.locator('dialog iframe').count(), 0);
        await page.keyboard.press('Escape');
        await page.reload();
        await page.getByRole('button', {name:'Filters', exact:true}).press('Enter');
        await page.getByLabel('Unpublished changes').check();
        const rows = page.locator('.builder-page-row:visible');
        assert.equal(await rows.count(), 1);
        assert.match(await rows.innerText(), /Unpublished edits/);
        assert.match(await rows.innerText(), /\/reach/);
        const after = await call({path: index});
        assert.deepEqual(after.selected, before.selected);
        assert.deepEqual(after.pages, changed.pages);
        assert.deepEqual(after.audits, changed.audits);
    });

    test('Saved page outlines combine with live filters and limit quick preview to visible drafts', async t => {
        const {page, call, previews, before, snapshot: edited} = await open(t, 390, true, async (call, before) => {
            const revision = before.pages.find(row => Number(row.id) === 2).current_revision_id;
            const edited = await call({method: 'POST', path: index + '/pages/2', form: {
                _csrf: 'publication-fixture-token', title: 'Contact', slug: '/contact', hide_from_navigation: '1',
                access_revision: String(revision), content_mode: 'blocks',
                block_stack_json: JSON.stringify([
                    {type: 'content', heading: 'Studio hours', body: 'Monday to Thursday'},
                    {type: 'content', heading: 'The studio', body: 'By appointment'},
                    {type: 'content', draft_only: true, heading: 'Working note', body: 'Private rehearsal'},
                    {type: 'form', enabled: true, heading: 'Contact us', submit_label: 'Send', success_message: 'Thank you'},
                ]),
            }});
            assert.equal(edited.status, 302);
            assert.deepEqual(edited.selected, before.selected);
            return edited;
        });
        await page.goto(origin + index);
        const rows = page.locator('.builder-page-row:visible');
        await page.getByRole('button', {name:'Filters', exact:true}).press('Enter');
        const feature = page.getByRole('combobox', {name: 'Pages with'});
        const cards = page.getByRole('button', {name: 'Cards', exact: true});
        const list = page.getByRole('button', {name: 'List', exact: true});
        assert.equal(await cards.getAttribute('aria-pressed'), 'true');
        assert.equal(await feature.locator('option[value="content"]').innerText(), 'Text (1)');
        assert.equal(await page.locator('#builder-pages').getByText('Private rehearsal').count(), 0);
        await feature.selectOption('form');
        assert.equal(await rows.count(), 1);
        assert.match(await rows.innerText(), /Text · Text · Form/);
        assert.match(await rows.innerText(), /1 draft-only block/);
        assert.match(await rows.innerText(), /Hidden from menu/);
        assert.equal(await rows.locator('.page-map use').count(), 3);
        const address = rows.getByText('/contact', {exact: true});
        assert.equal(await address.count(), 1);
        assert.ok(await address.isVisible());
        for (const width of [320, 390, 768, 1200, 1440]) {
            await page.setViewportSize({width, height: 844});
            for (const scale of [100, 200]) {
                await page.evaluate(scale => { document.documentElement.style.fontSize = scale + '%'; }, scale);
                assert.ok(await page.locator('#builder-pages').evaluate(panel => (
                    panel.scrollWidth <= panel.clientWidth + 1 &&
                    [...panel.querySelectorAll('tr:not([hidden]) .builder-row-actions a')].every(a =>
                        a.offsetHeight >= 44 && a.scrollWidth <= a.clientWidth + 1)
                )), 'page cards fit ' + width + ' at ' + scale + '%');
            }
        }
        await page.evaluate(() => { document.documentElement.style.fontSize = ''; });
        await list.press('Enter');
        assert.equal(await list.getAttribute('aria-pressed'), 'true');
        assert.equal(await rows.locator('.page-map').isVisible(), false);
        assert.ok(await address.isVisible());
        assert.equal(await rows.getByRole('cell').count(), 5);
        await page.getByLabel('Unpublished changes').check();
        await page.getByLabel('Find by title or slug').fill('home');
        assert.equal(await rows.count(), 0);
        const preview = page.getByRole('button', {name: 'Preview pages', exact: true});
        assert.ok(await preview.isDisabled());
        await page.getByLabel('Find by title or slug').fill('contact');
        for (const key of ['held', 'unlisted', 'content']) {
            await feature.selectOption(key);
            assert.equal(await rows.count(), 1);
        }
        await cards.press('Enter');
        assert.deepEqual(previews, []);
        await preview.press('Enter');
        const dialog = page.getByRole('dialog', {name: 'Saved preview'});
        await dialog.locator('iframe').waitFor();
        assert.deepEqual(previews, [[index + '/pages/2/preview', 200]]);
        assert.ok(await dialog.getByRole('button', {name: 'Next page'}).isDisabled());
        await page.keyboard.press('Escape');
        // Wait for the close handler to discard the frame and restore the opener's focus.
        await page.locator('dialog.builder-quick-preview iframe').waitFor({state: 'detached'});
        await page.getByRole('button', {name: 'Clear filters'}).press('Enter');
        assert.equal(await feature.inputValue(), '');
        assert.equal(await rows.count(), 2);
        const after = await call({path: index});
        assert.deepEqual(after.selected, before.selected);
        assert.deepEqual(after.pages, edited.pages);
        assert.equal(after.audits, edited.audits);
    });

    test('Saved page version filter combines with native search and can be cleared without JavaScript', async t => {
        const {page, before, call, previews} = await open(t, 320, false);
        await call({path: index, saveNewContactSlug: true});
        await page.goto(origin + index);
        assert.equal(await page.getByRole('button', {name: 'Preview pages'}).count(), 0);
        assert.equal(await page.getByRole('group', {name: 'Page layout'}).count(), 0);
        assert.equal(await page.getByRole('combobox', {name: 'Pages with'}).count(), 0);
        await page.getByLabel('Find by title or slug').fill('reach');
        await page.getByLabel('Unpublished changes').check();
        await Promise.all([page.waitForURL(/page_changes=1/), page.getByRole('button', {name: 'Apply page filters'}).press('Enter')]);
        assert.equal(await page.getByLabel('Unpublished changes').isChecked(), true);
        assert.equal(await page.locator('.builder-page-row:visible').count(), 1);
        assert.equal(await page.getByRole('link', {name: /^Preview saved draft:/}).count(), 1);
        await page.getByRole('link', {name: 'Clear filters'}).press('Enter');
        await page.waitForURL(origin + index + '#builder-pages-heading');
        assert.equal(await page.locator('.builder-page-row:visible').count(), 2);
        assert.equal(await page.getByLabel('Unpublished changes').isChecked(), false);
        assert.deepEqual(previews, []);
        assert.deepEqual((await call({path: index})).selected, before.selected);
    });
}
