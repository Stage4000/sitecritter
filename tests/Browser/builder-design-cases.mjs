import assert from 'node:assert/strict';
import {registerBuilderLayoutCases} from './design-layout-cases.mjs';
import {registerBuilderComparison} from './builder-design-comparison-cases.mjs';
import {mkdirSync} from 'node:fs';
import {resolve} from 'node:path';

export function registerDesignCases({test, fixture, mount, origin, publicOrigin, base}) {
    registerBuilderComparison({test, fixture, mount, origin, base, editAndPublish});
    registerBuilderLayoutCases({test, fixture, mount, origin, base, editAndPublish});
    const create = base + '/pages/create';
    const widths = [320, 390, 768, 1200, 1440];

    async function dashboard(t, call, width) {
        const {context, requests, unexpected} = await mount(t, call, {width, js: true, dark: true});
        await context.route(origin + '/dashboard', async route => {
            assert.equal(route.request().method(), 'GET');
            const result = await call({path: '/dashboard'});
            await route.fulfill({status: result.status, headers: result.headers, body: result.bytes});
        });
        const page = await context.newPage();
        page.setDefaultTimeout(10000);
        const errors = [];
        page.on('pageerror', error => errors.push(error.message));
        return {page, requests, unexpected, errors};
    }

    test('Design layout resumes the tab selection on an empty site and restores dashboard shortcuts on dismissal', async t => {
        const call = fixture(t);
        const before = await call({path: '/dashboard', control: 'empty_pages'});
        const {page, requests, unexpected, errors} = await dashboard(t, call, 390);
        const selection = 'rooms.hero,stay.content,rooms.pricing,stay.form';
        await page.addInitScript(value => sessionStorage.setItem('sitecritter.start-design', value), 'stay:' + selection);
        await page.goto(origin + '/dashboard');
        const region = page.getByRole('region', {name: 'Start your homepage'});
        const hint = region.locator('.kept-design');
        const review = hint.getByRole('button', {name: 'Review sections & styles'});
        const starters = region.locator('.dashboard-design-stills');
        const dialog = page.locator('.design-layout[open]');
        const edit = dialog.locator('[data-edit][href]');
        const target = new URL(origin + create);
        target.searchParams.set('design', 'stay');
        target.searchParams.set('design_sections', selection);
        target.hash = 'design';
        await review.waitFor();
        assert.equal(await hint.locator('[data-use-kept]').getAttribute('href'), target.href);
        const cover = hint.locator('img');
        assert.equal(await cover.getAttribute('src'), '/assets/builder-demos/start-rooms.webp');
        assert.ok(await cover.evaluate(el => el.clientWidth > 2 * el.clientHeight), 'omit the original second heading');
        assert.ok(await starters.isHidden());
        for (const width of widths) {
            await page.setViewportSize({width, height: 880});
            await region.scrollIntoViewIfNeeded();
            assert.ok(await region.evaluate(el => el.scrollWidth <= el.clientWidth + 1));
            if (process.env.DESIGN_LAYOUT_SCREENSHOTS) {
                const dir = resolve(process.env.DESIGN_LAYOUT_SCREENSHOTS);
                mkdirSync(dir, {recursive: true});
                await region.screenshot({path: resolve(dir, 'Layout-' + width + '-resume.png')});
            }
        }
        await review.press('Enter');
        await edit.waitFor();
        assert.equal(await edit.getAttribute('href'), target.href);
        assert.equal(await dialog.locator('ol li').count(), 4);
        await dialog.locator('[data-add]').press('Enter');
        await dialog.locator('[data-close]').press('Enter');
        assert.ok(await dialog.locator('[data-add]').evaluate(el => document.activeElement === el));
        await page.keyboard.press('Escape');
        assert.ok(await review.evaluate(el => document.activeElement === el));
        await hint.getByRole('button', {name: 'Forget design'}).press('Enter');
        assert.ok(await hint.isHidden());
        assert.equal(await page.evaluate(() => sessionStorage.getItem('sitecritter.start-design')), null);
        assert.ok(await region.locator('.dashboard-design-link').evaluate(el => document.activeElement === el));
        await starters.locator('.design-preview').first().press('Enter');
        const customize = page.locator('[data-mix-design="dashboard"]');
        await customize.waitFor();
        await customize.press('Enter');
        await edit.waitFor();
        assert.equal(await edit.getAttribute('href'), origin + create + '?design=flowers#design');
        await page.keyboard.press('Escape');
        assert.ok(await customize.evaluate(el => document.activeElement === el));
        await page.keyboard.press('Escape');
        assert.ok(await starters.isVisible());
        const after = await call({path: '/dashboard'});
        assert.deepEqual(after.pages, before.pages);
        assert.equal(after.audits, before.audits);
        assert.equal(after.releaseCount, before.releaseCount);
        assert.deepEqual(requests.filter(r => r.method !== 'GET'), []);
        assert.deepEqual([...unexpected, ...errors], []);
    });

    test('Dashboard previews an installed homepage without a domain and recovers from an unavailable preview', async t => {
        const call = fixture(t);
        await call({path: base, control: 'installed_page_sets'});
        await call({path: base, control: 'empty_pages'});
        const before = await call({path: '/dashboard', control: 'remove_domain'});
        const {page, requests, unexpected, errors} = await dashboard(t, call, 320);
        await page.goto(origin + '/dashboard');
        const home = page.getByRole('region', {name: 'Design your homepage'});
        const picker = home.getByRole('combobox', {name: 'Starting design'});
        const inspect = home.getByRole('button', {name: 'Preview template'});
        assert.equal(await inspect.count(), 0, 'blank pages do not send template requests');
        await picker.selectOption({label: 'Pottery Workshop'});
        const template = await picker.inputValue();
        const target = origin + create + '?template_page_id=' + template;
        assert.deepEqual(requests, []);

        // A session redirect or error document must not be mistaken for a preview.
        await page.route(target + '&design_preview=1', route => route.fulfill({
            contentType: 'text/html', body: '<main><form>Sign in</form></main>',
        }), {times: 1});
        await inspect.press('Enter');
        const dialog = page.getByRole('dialog', {name: 'Design preview'});
        const use = dialog.getByRole('link', {name: 'Use design'});
        const retry = dialog.getByRole('button', {name: 'Try again'});
        await retry.waitFor();
        assert.equal(await use.count(), 0);
        assert.equal(await dialog.locator('[data-edit-preview][href]').count(), 0);
        assert.equal(await dialog.locator('[data-review-set][href]').count(), 0);
        assert.equal(await dialog.locator('iframe').count(), 0);
        await retry.press('Enter');
        const frame = dialog.frameLocator('iframe:visible');
        const heading = await frame.locator('main h1').first().textContent();
        assert.equal(await use.getAttribute('href'), target + '#design');
        assert.match(await dialog.locator('#builder-preview-note').innerText(), /Only this page/);
        const choices = dialog.getByRole('combobox', {name: 'Design to preview'});
        assert.equal(await choices.locator('option').count(), await picker.locator('option').count() - 1);
        await choices.selectOption({label: 'Seasonal Florist'});
        await frame.locator('main [data-builder-block]').first().waitFor();
        assert.ok(await dialog.locator('[data-mix-design]').isHidden(), 'installed templates keep their own editor');
        assert.notEqual(await use.getAttribute('href'), target + '#design');
        await page.keyboard.press('Escape');
        await dialog.waitFor({state: 'hidden'});
        assert.equal(await picker.inputValue(), template);
        assert.ok(await inspect.evaluate(el => el === document.activeElement));
        await inspect.press('Enter');
        await use.press('Enter');
        await page.waitForURL(target + '#design');
        const canvas = page.frameLocator('dialog.visual-editor[open] [data-canvas-preview] iframe:visible');
        assert.equal(await canvas.locator('main h1').first().textContent(), heading);
        assert.equal(await page.locator('#builder-page-slug').inputValue(), '/');
        assert.equal(await page.locator('#is_homepage').isChecked(), true);
        const after = await call({path: '/dashboard'});
        assert.deepEqual(after.pages, before.pages);
        assert.equal(after.audits, before.audits);
        assert.equal(after.releaseCount, before.releaseCount);
        assert.deepEqual(requests.filter(r => r.method !== 'GET').map(r => r.path), [base + '/canvas']);
        assert.deepEqual(unexpected, []);
        assert.deepEqual(errors, []);
    });

    test('Dashboard previews the full catalog and edits a private homepage while SSL is pending', {timeout: 90000}, async t => {
        const call = fixture(t);
        const before = await call({path: '/dashboard', control: 'empty_pages'});
        const {page, requests, unexpected, errors} = await dashboard(t, call, 1200);
        const stills = new Set();
        page.on('request', request => {
            if (request.url().startsWith(origin + '/assets/builder-demos/start-')) stills.add(request.url());
        });
        await page.goto(origin + '/dashboard');
        const region = page.getByRole('region', {name: 'Start your homepage'});
        assert.match(await region.textContent(), /Synthetic Site/);
        const setup = page.getByRole('region', {name: 'Secure your site with SSL'});
        assert.equal(await setup.getByRole('link', {name: 'Request SSL'}).getAttribute('href'), '/services/10#ssl');
        assert.equal(await region.getByRole('link', {name: 'Start blank'}).getAttribute('href'), create + '#design');
        assert.equal(await region.getByRole('link', {name: /Browse .* one-page designs/}).getAttribute('href'), base + '#builder-designs');
        assert.equal(stills.size, 3);
        assert.deepEqual(requests, []);

        const open = region.getByRole('link', {name: 'Preview Flowers in season', exact: true});
        const dialog = page.getByRole('dialog', {name: 'Design preview'});
        const frame = dialog.frameLocator('iframe:visible');
        await open.press('Enter');
        await frame.getByRole('heading', {name: 'Let it grow wild.'}).waitFor();
        const select = dialog.getByRole('combobox', {name: 'Design to preview'});
        assert.equal(await select.locator('option').count(), 19);
        await dialog.getByRole('button', {name: 'Next page'}).press('Enter');
        await frame.getByRole('heading', {name: 'Side A, then side B.'}).waitFor();
        await dialog.getByRole('button', {name: 'Phone width'}).press('Enter');
        assert.equal((await dialog.locator('iframe').boundingBox()).width, 390);
        await page.keyboard.press('Escape');
        await region.locator('iframe').waitFor({state: 'detached'});
        assert.ok(await open.evaluate(el => document.activeElement === el));

        await open.press('Enter');
        await select.selectOption({label: 'Inside the studio'});
        await frame.getByRole('heading', {name: 'Rooms with a point of view.'}).waitFor();
        assert.equal(await dialog.locator('iframe').getAttribute('sandbox'), 'allow-same-origin');
        assert.equal(await frame.locator('form,script').count(), 0);
        assert.match(await frame.locator('body').textContent(), /Synthetic Site/);
        const use = dialog.getByRole('link', {name: 'Use design'});
        assert.equal(await use.getAttribute('href'), origin + create + '?design=studio#design');
        for (const width of widths) {
            await page.setViewportSize({width, height: 850});
            assert.ok(await region.evaluate(el => el.scrollWidth <= el.clientWidth));
            assert.ok(await dialog.evaluate(el => el.scrollWidth <= el.clientWidth));
        }
        const viewed = await call({path: '/dashboard'});
        assert.deepEqual(viewed.pages, before.pages);
        assert.equal(viewed.audits, before.audits);
        assert.equal(viewed.releaseCount, before.releaseCount);
        assert.deepEqual(requests.filter(r => r.method !== 'GET'), []);
        await use.press('Enter');
        await page.waitForURL(origin + create + '?design=studio#design');
        await editAndPublish({page, call, before, requests, unexpected, errors}, 'A studio by the river', '#315842', 'studio');
        await page.goto(origin + '/dashboard');
        assert.equal(await region.count(), 0);
        assert.equal(await page.locator('.dashboard-recent').count(), 1);
        assert.equal(stills.size, 3);
    });

    test('One-page designs reject invalid and competing sources without writes', async t => {
        const call = fixture(t);
        const before = await call({path: base});
        for (const query of [
            {design: 'studio', copy_page_id: '1'},
            {design_sections: 'stay.hero,stay.form'},
            {design_style: 'plum.frame.editorial.compact'},
            {design: 'stay', design_style: 'ruby.frame.other.roomy'},
            {design: 'stay', design_style: ['pine.bands.editorial.roomy'], design_preview: '1'},
            {template_page_id: '1', design_style: 'pine.bands.editorial.roomy', design_preview: '1'},
            {copy_page_id: '2', design_style: 'pine.bands.editorial.roomy'},
            {design: 'studio', design_sections: 'missing.hero,studio.form'},
            {design: 'studio', design_sections: ['studio.hero,studio.form'], design_preview: '1'},
            {template_page_id: '1', design_sections: 'studio.hero,studio.form', design_preview: '1'},
            {copy_page_id: '2', design_sections: 'studio.hero,studio.form'},
            {design: 'stay', template_page_id: '2'},
            {design: ['studio']}, {design: 'missing'}, {design_preview: '1'},
            {design: 'supper', design_preview: ['1']},
            {template_page_id: '1', design: 'studio', design_preview: '1'},
            {template_page_id: '1', copy_page_id: '2', design_preview: '1'},
            ...['0', '01', '7x', ['7'], '1234567890123456789012', '9999'].map(id =>
                ({template_page_id: id, design_preview: '1'})),
        ]) {
            const result = await call({path: create, query});
            assert.equal(result.status, 404);
            assert.match(result.headers['Cache-Control'], /no-store/);
            assert.deepEqual(result.pages, before.pages);
            assert.equal(result.audits, before.audits);
            assert.equal(result.releaseCount, before.releaseCount);
        }
        const preview = await call({path: create, query: {design: 'studio', design_preview: '1'}});
        assert.equal(preview.status, 200);
        assert.match(preview.headers['Content-Security-Policy'], /form-action 'none'/);
        assert.equal(preview.headers['X-Robots-Tag'], 'noindex');
        assert.deepEqual(preview.pages, before.pages);
    });

    test('One-page designs retain direct preview and editing without scripts', async t => {
        const call = fixture(t);
        const {context, unexpected, requests} = await mount(t, call, {width: 320, js: false});
        const page = await context.newPage();
        await page.goto(origin + base);
        const shelf = page.locator('.page-designs');
        await shelf.locator('summary').press('Enter');
        await page.evaluate(() => document.documentElement.style.setProperty('font-size', '200%', 'important'));
        for (const width of [320, 340, 390]) {
            await page.setViewportSize({width, height: 850});
            assert.ok(await shelf.locator('article').evaluateAll(cards =>
                cards.every(card => card.scrollWidth <= card.clientWidth)));
        }
        const card = shelf.locator('[data-page-design="stay"]');
        const popup = context.waitForEvent('page');
        await card.locator('.design-preview').press('Enter');
        const sample = await popup;
        await sample.getByRole('heading', {name: 'Wake up in the woods.'}).waitFor();
        assert.equal(await sample.locator('form').count(), 0);
        await sample.close();
        await card.locator('[data-use-design]').press('Enter');
        await page.locator('#builder-page-title').waitFor();
        assert.equal(await page.locator('#builder-page-slug').inputValue(), '/stay');
        assert.equal(await page.locator('#is_homepage').isChecked(), false);
        assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true);
        assert.deepEqual(requests.filter(r => r.method !== 'GET'), []);
        assert.deepEqual(unexpected, []);
    });

    test('Keyboard shortlist narrows the preview sequence without changing the site', async t => {
        const call = fixture(t);
        const before = await call({path: base, control: 'empty_pages'});
        const {context, requests, unexpected} = await mount(t, call, {width: 390, js: true, dark: true});
        const page = await context.newPage();
        page.setDefaultTimeout(10000);
        await page.goto(origin + base);
        const gallery = page.locator('.page-designs');
        const pick = title => gallery.getByRole('button', {name: 'Shortlist ' + title, exact: true});
        const shortlist = gallery.locator('[data-show="picks"]');
        const shown = gallery.locator('article:visible');
        assert.equal(await shortlist.isDisabled(), true);
        await gallery.getByRole('button', {name: 'Photography'}).press('Enter');
        assert.deepEqual(await shown.evaluateAll(cards => cards.map(card => card.dataset.pageDesign)), [
            'flowers', 'vinyl', 'surf', 'office-hours', 'residency', 'bakery', 'pilates', 'gardens', 'portraits', 'stoneware', 'courtyard',
        ]);
        await pick('The listening room').press('Space');
        await gallery.getByRole('button', {name: 'Illustrations'}).press('Space');
        assert.deepEqual(await shown.evaluateAll(cards => cards.map(card => card.dataset.pageDesign)), [
            'supper', 'stay', 'studio', 'workshop', 'advisory', 'gather', 'rooms', 'materials',
        ]);
        await pick('Inside the studio').press('Enter');
        await shortlist.press('Enter');
        assert.equal(await shown.count(), 2);
        assert.equal(await shortlist.getAttribute('aria-pressed'), 'true');
        assert.deepEqual(requests.filter(r => r.path === create), []);

        const opener = gallery.getByRole('link', {name: 'Preview The listening room', exact: true});
        await opener.press('Enter');
        const dialog = page.getByRole('dialog', {name: 'Design preview'});
        assert.equal(await dialog.locator('option').count(), 2);
        const frame = dialog.frameLocator('iframe');
        await frame.getByRole('heading', {name: 'Side A, then side B.'}).waitFor();
        await dialog.getByRole('button', {name: 'Next page'}).press('Enter');
        await frame.getByRole('heading', {name: 'Rooms with a point of view.'}).waitFor();
        assert.match(await dialog.locator('[data-edit-preview]').getAttribute('href'), /design=studio#/);
        await page.keyboard.press('Escape');
        await dialog.waitFor({state: 'hidden'});
        await page.locator('dialog iframe').waitFor({state: 'detached'});
        assert.equal(await opener.evaluate(el => el === document.activeElement), true);

        await pick('The listening room').press('Space');
        assert.equal(await shown.count(), 1);
        assert.equal(await pick('Inside the studio').evaluate(el => el === document.activeElement), true);
        await page.evaluate(() => document.documentElement.style.setProperty('font-size', '200%', 'important'));
        await page.setViewportSize({width: 320, height: 850});
        assert.equal(await gallery.evaluate(el => el.scrollWidth <= el.clientWidth), true);
        await pick('Inside the studio').press('Enter');
        assert.equal(await shortlist.isDisabled(), true);
        assert.equal(await shown.count(), 19, 'clearing the shortlist restores all starter layouts');
        assert.equal(await gallery.getByRole('button', {name: 'All designs'}).getAttribute('aria-pressed'), 'true');
        await page.reload();
        assert.equal(await shortlist.isDisabled(), true);
        assert.deepEqual(requests.filter(r => r.method !== 'GET'), []);
        assert.deepEqual(unexpected, []);
        const after = await call({path: base});
        assert.deepEqual(after.pages, before.pages);
        assert.equal(after.audits, before.audits);
    });

    for (const [key, heading, accent] of [
        ['supper', 'Gather round for Friday supper', '#a53820'],
        ['workshop', 'Service for the daily drive', '#934409'],
        ['flowers', 'Flowers for a garden ceremony', '#923635'],
        ['vinyl', 'This month in the record shop', '#a73511'],
        ['surf', 'First waves at East Beach', '#006679'],
        ['office-hours', 'Reading a first chapter together', '#3642a5'],
        ['residency', 'Two weeks to work on paper', '#186456'],
        ['bakery', 'Sunday bread at the market', '#a12b24'],
        ['pilates', 'Mat classes in the courtyard', '#1c46ad'],
        ['gardens', 'A path through Mill Lane', '#355737'],
        ['advisory', 'What should we test next?', '#2046a0'],
        ['gather', 'Dinner under the fig tree', '#9d3a50'],
        ['materials', 'Make your first colour board', '#753891'],
        ['portraits', 'Sunday sessions for two dogs', '#1a43be'],
        ['stoneware', 'Our summer firing', '#233899'],
        ['courtyard', 'See the house this weekend', '#a23d20'],
    ]) {
        test('One-page design ' + key + ' publishes its edited blocks and both original photos', {timeout: 90000}, async t => {
            const call = fixture(t);
            const before = await call({path: base, control: 'empty_pages'});
            const {context, requests, unexpected} = await mount(t, call, {width: 390, js: true, dark: false});
            const page = await context.newPage();
            page.setDefaultTimeout(12000);
            const errors = [];
            page.on('pageerror', error => errors.push(error.message));
            await page.goto(origin + base);
            await page.locator('[data-page-design="' + key + '"] [data-use-design]').press('Enter');
            await page.locator('#builder-editor-form').waitFor();
            await page.locator('.studio-card').first().waitFor({state: 'attached'});
            assert.equal(await page.locator('.studio-card').count(), 5);
            await editAndPublish({page, call, before, requests, unexpected, errors}, heading, accent, key);
            assert.equal(await page.locator('main [data-builder-block]').count(), 5);
            assert.equal(await page.locator('main form').count(), 1);
            if (key === 'portraits') {
                // The edited, three-line title must not give the shorter lead
                // an equally tall empty row between the photo and its caption.
                const hero = page.locator('main .hero[data-layout="hero-captioned-reference"]');
                for (const width of [960, 1200, 1440]) {
                    await page.setViewportSize({width, height: 900});
                    const bounds = await hero.evaluate(root => {
                        const shell = root.querySelector('.shell.row');
                        const box = name => root.querySelector(name).getBoundingClientRect();
                        const photo = box('.hero-image img'), copy = box('.content-copy');
                        const heading = box('h1'), lead = box('.lead'), action = box('.button');
                        return {
                            gap: parseFloat(getComputedStyle(shell).rowGap),
                            separation: copy.top - photo.bottom,
                            titleGap: lead.top - heading.bottom,
                            columns: photo.right <= heading.left && copy.right <= lead.left,
                            closesBoth: action.top >= Math.max(lead.bottom, copy.bottom)
                                && action.left <= photo.left + 1 && action.right >= heading.right - 1,
                        };
                    });
                    assert.ok(bounds.columns && bounds.closesBoth, 'Portrait column layout at ' + width);
                    assert.ok(bounds.titleGap >= 0, 'Portrait heading and lead overlap at ' + width);
                    assert.ok(bounds.separation >= 0 && bounds.separation <= 2 * bounds.gap,
                        'Detached portrait caption at ' + width + ' / ' + JSON.stringify(bounds));
                }
            }
            if (key === 'flowers') {
                // Each complete row spans the published grid. The fourth step
                // stands alone on a phone and shares its row on wider screens.
                for (const [width, columns] of [[320, 1], [390, 1], [768, 2], [1200, 4], [1440, 4]]) {
                    await page.setViewportSize({width, height: 850});
                    const {left, right, steps} = await page.locator('.builder-structured-list').evaluate(list => {
                        const {left, right} = list.getBoundingClientRect();
                        const steps = Array.from(list.children, item => {
                            const {top, bottom, left, right} = item.getBoundingClientRect();
                            return {top, bottom, left, right};
                        });
                        return {left, right, steps};
                    });
                    assert.equal(steps.length, 4);
                    for (let start = 0; start < steps.length; start += columns) {
                        const row = steps.slice(start, start + columns);
                        assert.ok(Math.abs(row[0].left - left) <= 1, 'Left edge at ' + width);
                        assert.ok(Math.abs(row.at(-1).right - right) <= 1, 'Right edge at ' + width);
                        if (start) assert.ok(row[0].top >= steps[start - 1].bottom);
                        for (const [index, step] of row.entries()) {
                            assert.equal(step.top, row[0].top);
                            assert.ok(step.right > step.left);
                            if (index) assert.ok(step.left >= row[index - 1].right);
                        }
                    }
                }
            }
            if (key === 'office-hours' || key === 'residency') {
                const published = await page.locator('main img').evaluateAll(images =>
                    images.map(image => [image.naturalWidth, image.naturalHeight, image.alt, image.getAttribute('src')]));
                assert.deepEqual(published, key === 'office-hours' ? [
                    [1536, 1024, 'An indigo typewriter with cream paper and two red pencils on a writer’s desk.', '/media/067d035669b66d0b5fccf8f5ce12f1354f5c35171a6ea021fe118028842ef956.webp'],
                    [1536, 1024, 'Two chairs and a round table with manuscript pages beside a wall of blue bookshelves.', '/media/c49d06c27d011d7e8b7309a4e4998d2bc8094074ca23ca6b29e3f955228a5d7a.webp'],
                ] : [
                    [1536, 1024, 'Rust-red timber cabin with a lit studio window and an open door among tall evergreens.', '/media/87c5f0b127c96326766e49e1aeaa0527ec13857efe61f98cb19ccd2cdbb2582c.webp'],
                    [1536, 1024, 'A hand-carved printing block, roller and red and green prints on the workbench by the window.', '/media/1ca927c8825a41bd0f68e47b627c83a321989cd6767c9949f2cf1e97a14f5ce5.webp'],
                ]);
            }
            if (key === 'vinyl') {
                const bounds = await page.locator('.builder-fact-list').evaluate(list => ({
                    content: list.lastElementChild.getBoundingClientRect().width,
                    grid: list.getBoundingClientRect().width,
                }));
                assert.ok(bounds.content >= bounds.grid - 4, key + ' incomplete row');
            }
            assert.equal(await page.locator('main img[src*="builder-demos"]').count(), 0);
            assert.equal(new Set(await page.locator('main img').evaluateAll(images => images.map(img => img.src))).size, 2);
            if (key === 'supper' || key === 'workshop') {
                await submitVisitRequest(page, key);
                assert.deepEqual(unexpected, []);
                assert.deepEqual(errors, []);
            }
            if (key === 'gather' || key === 'materials') {
                await checkEventInquiry(page, key, requests);
                assert.deepEqual(unexpected, []);
                assert.deepEqual(errors, []);
            }
        });
    }

    test('One-page designs navigate by keyboard, edit and ship the reviewed page', {timeout: 90000}, async t => {
        const call = fixture(t);
        const before = await call({path: base, control: 'empty_pages'});
        const {context, requests, unexpected} = await mount(t, call, {width: 1200, js: true, dark: true});
        const page = await context.newPage();
        page.setDefaultTimeout(12000);
        const errors = [];
        page.on('pageerror', error => errors.push(error.message));
        await page.goto(origin + base);
        const gallery = page.locator('.page-designs');
        assert.equal(await gallery.evaluate(el => el.open), true);
        await gallery.locator('summary').press('Enter');
        assert.equal(await gallery.evaluate(el => el.open), false);
        await page.getByRole('link', {name: 'Preview designs', exact: true}).press('Enter');
        assert.equal(await gallery.evaluate(el => el.open), true);
        const designs = gallery.locator('[data-page-design]');
        const keys = ['flowers', 'vinyl', 'surf', 'supper', 'stay', 'studio', 'workshop', 'advisory',
            'gather', 'rooms', 'materials', 'office-hours', 'residency', 'bakery', 'pilates', 'gardens',
            'portraits', 'stoneware', 'courtyard'];
        assert.deepEqual(await designs.evaluateAll(nodes => nodes.map(node => node.dataset.pageDesign)), keys);
        assert.deepEqual(requests.filter(r => r.path === create), []);
        const open = designs.first().locator('.design-preview');
        await open.press('Enter');
        const dialog = page.getByRole('dialog', {name: 'Design preview'});
        const frame = dialog.frameLocator('iframe');
        for (let i = 0; i < keys.length; ++i) {
            const item = designs.nth(i);
            if (i) await dialog.getByRole('button', {name: 'Next page'}).press('Enter');
            await dialog.locator('iframe').waitFor();
            assert.equal(await dialog.locator('[data-edit-preview]').getAttribute('href'),
                await item.locator('[data-use-design]').evaluate(link => link.href));
            assert.equal(await dialog.locator('iframe').getAttribute('sandbox'), 'allow-same-origin');
            assert.equal(await frame.locator('form').count(), 0);
            assert.equal(await frame.locator('main [data-builder-block]').count() >= 4, true);
            assert.equal(await frame.locator('main img').count(), 2);
            for (const width of widths) {
                await page.setViewportSize({width, height: 850});
                assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true);
                assert.equal(await dialog.evaluate(el => el.scrollWidth <= el.clientWidth), true);
                assert.equal(await frame.locator('html').evaluate(el => el.scrollWidth <= el.clientWidth), true);
                if (keys[i] === 'rooms') {
                    const prices = await frame.locator('.builder-price-card').evaluateAll(cards => cards.map(card => {
                        const rect = card.getBoundingClientRect();
                        const list = card.parentElement;
                        return {
                            left: rect.left, top: rect.top, width: rect.width, bottom: rect.bottom, right: rect.right,
                            list: list.clientWidth, edge: list.getBoundingClientRect().left,
                            gap: parseFloat(getComputedStyle(list).columnGap),
                            price: card.querySelector('.builder-price-value').getBoundingClientRect().top,
                        };
                    }));
                    assert.equal(prices.length, 2);
                    const [garden, suite] = prices;
                    if (garden.list > 800) {
                        assert.equal(garden.top, suite.top);
                        assert.ok(Math.abs(garden.width - suite.width) <= 1);
                        assert.ok(Math.abs(garden.price - suite.price) <= 2);
                    } else if (garden.list < 580) {
                        assert.ok(garden.bottom <= suite.top);
                        assert.equal(garden.left, suite.left);
                    }
                    assert.ok(Math.abs(garden.left - garden.edge) <= 1);
                    assert.ok(Math.abs(suite.right - garden.edge - garden.list) <= 1);
                    if (garden.top === suite.top) {
                        // Only the authored gutter may separate the two equal columns.
                        assert.ok(garden.gap >= 12 && garden.gap <= 24);
                        assert.ok(Math.abs(suite.left - garden.right - garden.gap) <= 1);
                        assert.ok(Math.abs(garden.width - suite.width) <= 1);
                        assert.ok(Math.abs(garden.width + garden.gap + suite.width - garden.list) <= 2);
                    } else {
                        assert.ok(garden.bottom <= suite.top);
                        for (const card of prices) assert.ok(Math.abs(card.width - garden.list) <= 1);
                    }
                }
            }
        }
        await dialog.getByRole('button', {name: 'Phone width'}).press('Enter');
        assert.equal((await dialog.locator('iframe').boundingBox()).width, 390);
        await page.keyboard.press('Escape');
        await dialog.waitFor({state: 'hidden'});
        assert.equal(await open.evaluate(el => el === document.activeElement), true);
        await gallery.getByRole('link', {name: 'Preview Inside the studio'}).press('Enter');
        await frame.getByRole('heading', {name: 'Rooms with a point of view.'}).waitFor();
        await dialog.getByRole('link', {name: 'Use design'}).press('Enter');
        await page.locator('#builder-editor-form').waitFor();
        await editAndPublish({page, call, before, requests, unexpected, errors},
            'Bespoke rooms and lighting', '#315842', 'studio');
    });

    // Measure the actual section containers. The editor can be narrower than
    // the browser, particularly while the inspector is open.
    async function courtyardSections(root) {
        const result = await root.locator('main').evaluate(main => {
            const facts = main.querySelector('.builder-fact-list');
            const details = main.querySelector('[data-layout="section-content-lighting-showroom-room-first-brief"]');
            const visits = main.querySelector('.feature-list');
            const items = Array.from(facts.children, item => item.getBoundingClientRect());
            const photo = details.querySelector('img');
            const box = visits.getBoundingClientRect();
            const title = visits.closest('section').querySelector('h2').getBoundingClientRect();
            return {
                factWidth: facts.closest('section').clientWidth,
                firstRow: items.filter(item => Math.abs(item.top - items[0].top) < 1).length,
                visitWidth: visits.closest('section').clientWidth,
                beside: title.right <= box.left,
                alt: photo.alt,
                text: [facts, details, visits].map(el => el.textContent.replace(/\s+/g, ' ').trim()),
            };
        });
        const columns = result.factWidth >= 768 ? 4 : result.factWidth >= 320 ? 2 : 1;
        assert.equal(result.firstRow, columns, 'Property facts share each available row');
        assert.equal(result.beside, result.visitWidth >= 752, 'Visit information stacks in a narrow container');
        assert.ok(result.alt.trim());
        return {alt: result.alt, text: result.text};
    }

    async function submitVisitRequest(page, key) {
        const dinner = key === 'supper';
        const label = dinner ? 'What are you planning?' : 'How can the workshop help?';
        const answer = dinner ? 'A group dinner' : 'Discuss an estimate';
        const body = dinner ? 'Seven guests on Friday at 6 pm.' : '2019 hatchback, 40,000 miles. Is Thursday possible?';
        const form = page.locator('#contact form');
        if (dinner) {
            const first = page.locator('#section-supper-faq details').first();
            const summary = first.locator('summary');
            const [hit, row] = await Promise.all([summary.boundingBox(), first.boundingBox()]);
            assert.ok(hit.width >= row.width - 3 && hit.height >= row.height - 3 && hit.height >= 44);
            await summary.press('Enter');
            assert.match(await first.innerText(), /shared plates/);
        } else {
            const services = page.locator('#section-workshop-cards');
            await services.getByRole('heading', {name:'A repair estimate'}).waitFor();
            const links = services.getByRole('link');
            assert.deepEqual(await links.allTextContents(), ['Plan a service', 'Describe a change', 'Ask for an estimate']);
            await links.last().press('Enter');
            assert.equal(new URL(page.url()).hash, '#contact');
        }
        for (const width of [320, 768, 1200]) {
            await page.setViewportSize({width, height:810});
            await page.evaluate(zoom => document.documentElement.style.fontSize = zoom, width === 320 ? '200%' : '100%');
            assert.ok(await page.locator('main').evaluate(main => document.documentElement.scrollWidth <= innerWidth
                && [...main.querySelectorAll('summary, label, button, li, .contact-choice, .builder-structured-list, h2, h3')]
                    .every(el => el.clientWidth === 0 || el.scrollWidth <= el.clientWidth + 1)), key + ' overflows at ' + width);
        }
        await page.setViewportSize({width:390, height:840});
        const option = form.getByRole('radio', {name:answer, exact:true});
        assert.equal(await option.isChecked(), false);
        if (dinner) {
            assert.equal(await option.evaluate(el => getComputedStyle(el.closest('label'), '::after').content), 'none');
            assert.ok(await form.locator('.message-limit').evaluate(el =>
                parseFloat(getComputedStyle(el).fontSize) < parseFloat(getComputedStyle(el.parentElement).fontSize)));
        }
        await form.locator('[name=name]').fill('Kim Linden');
        await form.locator('[name=email]').fill('kim@example.test');
        await option.press('Space');
        assert.ok(await option.isChecked());
        await form.getByRole('textbox', {name:dinner ? 'Date, time and guests' : 'Vehicle and visit details'}).fill(body);
        await form.getByRole('button', {name:dinner ? 'Send table request' : 'Request a visit'}).press('Enter');
        await page.waitForURL(/forms\/submit/);
        assert.equal(await page.locator('.site-note').textContent(), dinner
            ? 'We received your request. Your table still needs to be confirmed.'
            : 'We received your request. Please wait for an appointment confirmation before visiting.');
        await page.goto(origin + '/services/10/forms');
        const entry = page.getByRole('link', {name:/Kim Linden.*Read message/});
        assert.equal(await entry.count(), 1);
        assert.match(await entry.innerText(), /Email notifications were off/);
        await entry.press('Enter');
        assert.equal(await page.locator('.message-choice dt').textContent(), label);
        assert.equal(await page.locator('.message-choice dd').textContent(), answer);
        assert.equal(await page.locator('.message-body').textContent(), body);
    }

    async function checkEventInquiry(page, key, requests) {
        const dinner = key === 'gather';
        const requestText = dinner ? 'Is the garden room free on Friday for twelve?' : 'Two places on the first Saturday in April.';
        await page.setViewportSize({width:320, height:850});
        await page.evaluate(() => { document.documentElement.style.fontSize = '200%'; });
        if (dinner) {
            const question = page.locator('main details').filter({hasText:'When is the room reserved?'});
            await question.locator('summary').press('Space');
            assert.ok(await question.evaluate(item => item.open));
            assert.match(await question.innerText(), /written confirmation/);
        }
        const form = page.locator('#contact form');
        const material = 'A fabric or paint sample';
        if (!dinner) {
            const answer = form.getByRole('radio', {name:material, exact:true});
            await answer.press('Space');
            assert.ok(await answer.isChecked());
        }
        assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
        assert.ok(await form.evaluate(el => el.scrollWidth <= el.clientWidth + 1));
        await form.locator('[name=name]').fill('Robin Harper');
        await form.locator('[name=email]').fill('robin@example.test');
        await form.locator('[name=message]').fill(requestText);
        await form.locator('button').press('Enter');
        await page.getByRole('heading', {name:'Message received'}).waitFor();
        assert.match(await page.locator('.site-note').innerText(), dinner ? /wait for written confirmation/ : /wait for confirmation/);
        assert.equal(requests.filter(r => r.method === 'POST' && r.path.startsWith('/forms/submit/')).length, 1);
        await page.goto(origin + '/services/10/forms');
        const saved = page.getByRole('link', {name:/Robin Harper.*Read message/});
        assert.equal(await saved.count(), 1);
        await saved.press('Enter');
        await page.locator('.message-body').filter({hasText:requestText}).waitFor();
        if (!dinner) assert.equal(await page.locator('.message-choice dd').innerText(), material);
    }

    async function editAndPublish({page, call, before, requests, unexpected, errors}, heading, accent, key) {
        assert.equal(await page.locator('#builder-page-slug').inputValue(), '/');
        assert.equal(await page.locator('#is_homepage').isChecked(), true);
        assert.equal(await page.locator('#page-accent').inputValue(), accent);
        const expectedHero = {
            supper: 'Come hungry. Stay late.', workshop: 'Let’s talk about your car.',
            flowers: 'Let it grow wild.', vinyl: 'Side A, then side B.', surf: 'Your first wave.',
            studio: 'Rooms with a point of view.', bakery: 'Warm from the oven.',
            'office-hours': 'Read it with an editor.', residency: 'Two weeks in the woods.',
            pilates: 'Room to move.', gardens: 'A garden to linger in.',
            advisory: 'Bring one hard decision.',
            gather: 'The room is yours.', materials: 'Mix a room in colour.',
            portraits: 'All ears.', stoneware: 'Blue on clay.', courtyard: 'Under the olive tree.',
        }[key];
        const editor = page.locator('dialog.visual-editor[open]');
        await editor.frameLocator('[data-canvas-preview] iframe:visible').getByRole('heading', {name: expectedHero}).waitFor();
        const property = key === 'courtyard'
            ? await courtyardSections(editor.frameLocator('[data-canvas-preview] iframe:visible')) : null;
        await editor.locator('[data-canvas-done]').press('Enter');
        await editor.waitFor({state: 'hidden'});
        const first = page.locator('.studio-card').first();
        if (!await first.evaluate(el => el.open)) await first.locator(':scope > summary').press('Enter');
        await first.getByLabel('Heading', {exact: true}).fill(heading);
        const untouched = await call({path: base});
        assert.deepEqual(untouched.pages, []);
        assert.equal(untouched.audits, before.audits);
        assert.deepEqual(requests.filter(r => r.method !== 'GET').map(r => r.path), [base + '/canvas']);

        await page.locator('#builder-save-button').press('Enter');
        await page.waitForURL(/\/builder\/pages\/[0-9]+$/);
        const saved = requests.filter(r => r.method === 'POST' && r.path !== base + '/canvas');
        assert.equal(saved.length, 1);
        assert.equal(saved[0].result.status, 302);
        assert.equal(saved[0].result.headers.Location, new URL(page.url()).pathname);
        assert.equal(saved[0].result.selectedId, null);

        await page.goto(page.url() + '/preview');
        await page.getByRole('heading', {name: heading}).waitFor();
        assert.equal(await page.locator('form').count(), 0);
        if (property) assert.deepEqual(await courtyardSections(page), property);
        await page.goto(origin + base + '/releases');
        if (key === 'courtyard') {
            const size = page.locator('details.release-size');
            const toggle = size.locator('summary');
            await toggle.press('Enter');
            const meter = size.getByRole('meter', {name: 'Space used in this release'});
            await meter.waitFor();
            assert.equal(await meter.getAttribute('max'), '6291456');
            const total = Number(await meter.getAttribute('value'));
            assert.ok(total > 1011328 && total <= 6291456);
            const kb = Math.floor((6291456 - total) / 1000).toLocaleString('en-US');
            assert.equal(await toggle.textContent(), 'Release size · ' + kb + ' KB left');
            assert.deepEqual(await size.locator('dd').allTextContents(), [
                '1,011,328 bytes', (total - 1011328).toLocaleString('en-US') + ' bytes',
            ]);
            assert.match(await size.innerText(), /largest image uses 571,810 bytes/);
            const original = page.viewportSize();
            for (const width of [320, 768, 1440]) {
                await page.setViewportSize({width, height: 810});
                await page.evaluate(zoom => document.documentElement.style.fontSize = zoom, width === 320 ? '200%' : '100%');
                assert.ok(await size.evaluate(box => box.scrollWidth <= box.clientWidth && box.getBoundingClientRect().right <= innerWidth));
                assert.ok(await size.locator('dd').evaluateAll(amounts => amounts.every(el => {
                    const range = document.createRange();
                    range.setStart(el.firstChild, 0);
                    range.setEnd(el.firstChild, el.textContent.indexOf(' '));
                    return range.getClientRects().length === 1;
                })), 'each byte count stays on one line');
            }
            await page.evaluate(() => document.documentElement.style.removeProperty('font-size'));
            await page.setViewportSize(original);
            await toggle.press('Space');
            assert.equal(await meter.isVisible(), false);
            assert.equal(await page.getByRole('checkbox', {name: 'I approve selecting this reviewed release.'}).isChecked(), false);
        }
        await page.getByRole('checkbox', {name: 'I approve selecting this reviewed release.'}).check();
        await page.getByRole('button', {name: 'Publish checked release'}).press('Enter');
        await page.getByRole('status').waitFor();
        const release = await call({path: base + '/releases'});
        assert.equal(release.releaseCount, 1);
        assert.ok(release.selectedId);
        await page.goto(publicOrigin + '/');
        await page.getByRole('heading', {name: heading}).waitFor();
        for (const width of widths) {
            await page.setViewportSize({width, height: 850});
            assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true);
            if (property) assert.deepEqual(await courtyardSections(page), property);
        }
        const evidence = process.env.BUILDER_AUTHORING_RELEASE_SCREENSHOTS;
        if (evidence) {
            mkdirSync(evidence, {recursive: true});
            for (const width of [390, 1440]) {
                await page.setViewportSize({width, height: 960});
                await page.locator('main img').evaluateAll(images => Promise.all(images.map(img => img.decode())));
                await page.screenshot({path: resolve(evidence, key + '-published-' + width + '.png'), fullPage: true});
            }
        }
        // The surf pricing block can also be mixed into another design.
        // The hero and every lesson must still reach the same single form.
        const lessons = page.locator('[data-layout="section-pricing-repair-estimate-scope-tabs"]');
        const actions = lessons.locator('.builder-price-action');
        const count = await lessons.count() ? 3 : 0;
        if (key === 'surf') assert.equal(count, 3);
        assert.equal(await actions.count(), count);
        assert.equal(await page.locator('main a[href="#contact"]').count(), (key === 'workshop' ? 4 : 1) + count);
        if (count) {
            assert.deepEqual(await actions.allTextContents(), ['Ask about a group', 'Ask about a pair', 'Ask about a solo session']);
            for (const button of await actions.all()) {
                assert.equal(await button.getAttribute('href'), '#contact');
                await button.press('Enter');
                assert.equal(new URL(page.url()).hash, '#contact');
                assert.equal(await page.locator('#contact input:checked').count(), 0);
            }
        }
        await page.locator('main .hero a[href="#contact"]').press('Enter');
        assert.equal(new URL(page.url()).hash, '#contact');
        assert.match(await page.locator('#contact form').getAttribute('action'), /^https:\/\/platform\.example\.test\/forms\/submit\/20\/\d+$/);
        assert.equal(await page.locator('main img').count(), 2);
        for (const image of await page.locator('main img').all()) {
            assert.match(await image.getAttribute('src'), /^\/media\/[a-f0-9]{64}\.webp$/);
            await image.evaluate(el => el.decode());
        }
        assert.deepEqual(unexpected, []);
        assert.deepEqual(errors, []);
    }
}
