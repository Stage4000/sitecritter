import assert from 'node:assert/strict';

export function registerPageCopyCases({test, fixture, mount, origin, base, publicOrigin}) {
    const draft = async (call, overrides = {}) => {
        const result = await call({method: 'POST', path: base + '/pages', form: {
            _csrf: 'authoring-release-token', title: 'Private viewing', slug: '/viewing',
            seo_title: 'Studio visits', seo_description: 'A Friday tour of the studio.',
            content_mode: 'blocks', hide_from_navigation: '1', exclude_from_search: '1', share_card: 'text',
            block_stack_json: JSON.stringify([
                {type: 'content', heading: 'Friday tour', body: 'Meet the artists in the print studio.'},
                {type: 'content', heading: 'Unfinished plans', body: 'Waiting for the new schedule.', draft_only: true},
            ]), ...overrides,
        }});
        assert.equal(result.status, 302);
        return result.pages.find(p => p.slug === (overrides.slug || '/viewing'));
    };
    const submit = async (page, target) => {
        const [response] = await Promise.all([page.waitForNavigation(), target.press('Enter')]);
        assert.equal(response.status(), 200);
    };
    test('Page copies keep menu, search and sharing choices from saved draft through visitor delivery without scripts', async t => {
        const call = fixture(t);
        const source = await draft(call);
        const {context, requests, unexpected} = await mount(t, call, {width: 320, js: false, dark: false});
        const page = await context.newPage();
        page.setDefaultTimeout(6000);
        await page.goto(origin + base);
        const copy = page.getByRole('link', {name: 'Copy saved draft: Private viewing', exact: true});
        await submit(page, copy);
        assert.equal(await page.locator('#builder-page-title').inputValue(), 'Copy of Private viewing');
        assert.equal(await page.locator('#builder-page-slug').inputValue(), '/viewing-2');
        const controls = {
            hidden: await page.locator('#builder-page-hide-navigation').isChecked(),
            excluded: await page.locator('#builder-page-exclude-search').isChecked(),
            sharing: await page.locator('#builder-page-share').inputValue(),
        };
        assert.equal(requests.filter(r => r.method === 'POST').length, 0);
        await page.locator('#builder-page-title').fill('Saturday tour');
        await page.locator('#builder-page-slug').fill('/saturday');
        await page.locator('#builder-save-button').press('Enter');
        await page.waitForURL(new RegExp(base + '/pages/[0-9]+$'));
        const saved = await call({path: base + '/releases'});
        const created = saved.pages.find(p => p.slug === '/saturday');
        assert.ok(created);
        assert.equal(saved.pages.find(p => p.id === source.id).current_revision_id, source.current_revision_id);
        assert.equal(saved.releaseCount, 0);
        await page.goto(origin + base + '/releases');
        await page.getByLabel('I approve selecting this reviewed release.').press('Space');
        await submit(page, page.getByRole('button', {name: 'Publish checked release', exact: true}));
        await page.goto(publicOrigin + '/');
        const listed = await page.locator('nav a').filter({hasText: 'Saturday tour'}).count();
        const sitemap = await call({public: true, path: '/sitemap.xml'});
        assert.equal(sitemap.status, 200);
        const visitor = await page.goto(publicOrigin + '/saturday/');
        assert.equal(visitor.status(), 200);
        assert.equal(await page.locator('meta[name="robots"]').count(), 1);
        const robots = await page.locator('meta[name="robots"]').getAttribute('content');
        const title = await page.locator('meta[property="og:title"]').getAttribute('content');
        const body = await page.locator('body').innerText();
        assert.match(body, /Friday tour/);
        assert.doesNotMatch(body, /Unfinished plans/);
        assert.deepEqual({controls, listed, robots, title, sitemap: sitemap.body.includes('/saturday')}, {
            controls: {hidden: true, excluded: true, sharing: 'text'},
            listed: 0, robots: 'noindex', title: 'Studio visits', sitemap: false,
        });
        assert.deepEqual(unexpected, []);
    });
    test('Page copies cannot remove the saved homepage through the native page form', async t => {
        const call = fixture(t);
        const source = await draft(call);
        const {context, unexpected} = await mount(t, call, {width: 390, js: false, dark: true});
        const page = await context.newPage();
        await page.goto(origin + base + '/pages/create?copy_page_id=' + source.id);
        const home = page.getByLabel('Set as homepage', {exact: true});
        assert.equal(await home.isDisabled(), true);
        assert.equal(await home.isChecked(), false);
        await page.locator('#builder-save-button').press('Enter');
        await page.waitForURL(new RegExp(base + '/pages/[0-9]+$'));
        const saved = await call({path: base + '/releases'});
        const homepage = saved.pages.filter(p => Number(p.is_homepage) === 1).map(p => p.slug);
        assert.deepEqual(homepage, ['/']);
        assert.match(saved.body, /name="candidate"/);
        assert.deepEqual(unexpected, []);
    });

    async function canvas(t, width, path) {
        const call = fixture(t);
        const source = await draft(call);
        const {context, requests, unexpected} = await mount(t, call, {width, js: true, dark: width < 500});
        const page = await context.newPage();
        const errors = [];
        context.on('weberror', error => errors.push(error.error().message));
        t.after(() => {
            assert.deepEqual(errors, []);
            assert.deepEqual(unexpected, []);
        });
        page.setDefaultTimeout(8000);
        const dialog = page.locator('dialog.visual-editor[open]');
        const ready = () => dialog.locator('[data-canvas-preview][aria-busy=false] iframe:visible').waitFor();
        const command = name => dialog.locator('[data-canvas-' + name + ']:visible').press('Enter');
        const drawer = dialog.locator('#visual-pages');
        const heading = dialog.locator('.studio-heading-field input');
        const writes = () => requests.filter(r => r.method === 'POST' && r.path !== base + '/canvas');
        await page.goto(origin + base + '/pages/' + (path || source.id) + '#design');
        await ready();
        return {page, context, source, dialog, heading, drawer, command, ready, writes, call};
    }

    test('Page copies from the visual page list support keyboard setup, editing, undo and an independent saved draft', async t => {
        const {page, source, dialog, heading, drawer, command, ready, writes, call} = await canvas(t, 1440, 1);
        await command('pages');
        const search = drawer.getByRole('searchbox', {name: 'Find a page'});
        await search.fill('viewing');
        assert.equal(await drawer.locator('[data-page-count]').innerText(), '1 of 3 pages');
        await search.press('ArrowDown');
        await page.keyboard.press('ArrowRight');
        assert.equal(await drawer.locator('[data-peek-page]:focus').count(), 1);
        const copy = drawer.getByRole('link', {name: 'Copy saved draft at /viewing', exact: true});
        assert.equal(await copy.getAttribute('href'),
            base + '/pages/create?copy_page_id=' + source.id + '&copy_revision=' + source.current_revision_id + '#builder-copy');
        await copy.press('Enter');
        const guide = page.locator('#builder-copy');
        await guide.waitFor();
        assert.match(await guide.innerText(), /2 blocks · 1 draft only/);
        await guide.getByRole('link', {name: 'Rename page'}).press('Enter');
        const title = page.locator('#builder-page-title');
        assert.ok(await title.evaluate(el => el === document.activeElement));
        await title.fill('Contact');
        const choice = page.locator('[data-copy-address]');
        await choice.waitFor();
        assert.equal(await choice.innerText(), 'Use /contact-2');
        await title.fill('Édition d’été');
        const slug = page.locator('#builder-page-slug');
        assert.equal(await slug.inputValue(), '/viewing-2');
        assert.equal(await choice.innerText(), 'Use /edition-dete');
        await choice.press('Enter');
        assert.equal(await slug.inputValue(), '/edition-dete');
        assert.ok(await choice.isHidden());
        assert.ok(await slug.evaluate(el => el === document.activeElement));
        await guide.locator('summary').press('Enter');
        await guide.getByRole('link', {name: 'Page content'}).press('Enter');
        await ready();
        assert.equal(await heading.inputValue(), 'Friday tour');
        await heading.fill('Saturday studios');
        await heading.press('Tab');
        await command('undo');
        assert.equal(await heading.inputValue(), 'Friday tour');
        await command('redo');
        assert.equal(await heading.inputValue(), 'Saturday studios');
        assert.deepEqual(writes(), []);
        await command('save');
        await page.waitForURL(new RegExp(base + '/pages/[0-9]+#design-1$'));
        await ready();
        assert.equal(await heading.inputValue(), 'Saturday studios');
        assert.equal(await dialog.locator('[data-canvas-page]').textContent(), 'Édition d’été');
        assert.deepEqual(writes().map(r => [r.path, r.result.status]), [[base + '/pages', 302]]);
        const current = await call({path: base});
        assert.equal(current.pages.length, 4);
        const next = current.pages.find(p => p.slug === '/edition-dete');
        const stack = JSON.parse(next.current_content_json);
        assert.deepEqual(stack.sections.map(block => [block.heading, !!block.draft_only]),
            [['Saturday studios', false], ['Unfinished plans', true]]);
        assert.equal(stack.hide_from_navigation, true);
        assert.equal(stack.exclude_from_search, true);
        assert.equal(stack.share_card, 'text');
        assert.equal(current.pages.find(p => p.id === source.id).current_revision_id, source.current_revision_id);
        assert.equal(current.releaseCount, 0);
    });

    test('Page copies protect unsaved edits and track the latest confirmed current revision across editor sessions', async t => {
        const {page, context, source, dialog, heading, drawer, command, ready, writes} = await canvas(t, 390);
        await heading.fill('Saturday studios');
        await command('pages');
        const copy = drawer.getByRole('link', {name: 'Copy the last saved version of this page'});
        await drawer.locator('#visual-pages-note').waitFor();
        assert.equal(await copy.getAttribute('target'), '_blank');
        const opening = context.waitForEvent('page');
        await copy.press('Enter');
        const next = await opening;
        await next.locator('#builder-copy').waitFor();
        assert.equal(await next.evaluate(() => window.opener), null);
        const first = JSON.parse(await next.locator('[data-stack-input]').inputValue());
        assert.equal(first[0].heading, 'Friday tour');
        await next.close();
        assert.equal(await heading.inputValue(), 'Saturday studios');
        assert.deepEqual(writes(), []);
        await command('save');
        await dialog.locator('[data-canvas-save-state][data-state=saved]').waitFor({state: 'attached'});
        const revision = await page.locator('#builder-editor-form [name=access_revision]').inputValue();
        assert.notEqual(revision, String(source.current_revision_id));
        assert.equal(await copy.getAttribute('target'), null);
        const version = async () => new URL(await copy.getAttribute('href'), origin).searchParams.get('copy_revision');
        assert.equal(await version(), revision);
        await drawer.locator('[data-close-pages]').press('Enter');
        await command('done');
        await page.locator('[data-canvas-open]:visible').press('Enter');
        await ready();
        await command('pages');
        assert.equal(await version(), revision);
        await copy.press('Enter');
        await page.locator('#builder-copy').waitFor();
        const second = JSON.parse(await page.locator('[data-stack-input]').inputValue());
        assert.equal(second[0].heading, 'Saturday studios');
        assert.deepEqual(writes().map(r => [r.path, r.result.status]), [[base + '/pages/' + source.id, 200]]);
    });

    test('Page copies remain navigable with enlarged text on phones, tablets and desktops', async t => {
        const {page, drawer, command, writes} = await canvas(t, 320, 1);
        await command('pages');
        const link = drawer.getByRole('link', {name: 'Copy saved draft at /viewing'});
        const widths = [320, 390, 768, 1440];
        const display = async (width, large) => {
            await page.setViewportSize({width, height: 820});
            await page.evaluate(({large, width}) => {
                document.documentElement.style.fontSize = large ? '200%' : '';
                document.documentElement.dataset.bsTheme = [320, 768].includes(width) ? 'dark' : 'light';
                return new Promise(done => requestAnimationFrame(() => requestAnimationFrame(done)));
            }, {large, width});
        };
        const reachable = async locator => {
            await locator.focus();
            const result = await locator.evaluate(el => {
                el.scrollIntoView({block: 'center'});
                const box = el.getBoundingClientRect();
                const hit = document.elementFromPoint(box.x + box.width / 2, box.y + box.height / 2);
                return [el === document.activeElement, el.contains(hit), box.left >= -1, box.right <= innerWidth + 1,
                    box.width >= 43, box.height >= 43, el.scrollWidth <= el.clientWidth + 1];
            });
            assert.deepEqual(result, Array(7).fill(true), locator.toString() + ' at ' + page.viewportSize().width + ': ' + result);
        };
        for (const width of widths) {
            for (const large of [false, true]) {
                await display(width, large);
                await reachable(link);
                assert.ok(await drawer.evaluate(el => el.scrollWidth <= el.clientWidth + 1));
            }
        }
        await link.press('Enter');
        const guide = page.locator('#builder-copy');
        await guide.waitFor();
        await guide.locator('summary').press('Enter');
        await page.locator('#builder-page-title').fill('Contemporary studio reservations for summer visitors and art collectors');
        for (const width of widths) {
            for (const large of [false, true]) {
                await display(width, large);
                await reachable(guide.getByRole('link', {name: 'Rename page'}));
                await reachable(page.locator('[data-copy-address]'));
                assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1));
            }
        }
        assert.deepEqual(writes(), []);
    });

    for (const js of [false, true]) {
        test('Page copies retain edits after an address conflict ' + (js ? 'with keyboard recovery' : 'without scripts'), async t => {
            const call = fixture(t);
            await call({path: base, control: 'installed_page_sets'});
            const source = await draft(call);
            const {context, requests, unexpected} = await mount(t, call, {width: 320, js, dark: js});
            const page = await context.newPage();
            await page.setViewportSize({width: 320, height: 640});
            const title = page.locator('#builder-page-title');
            const slug = page.locator('#builder-page-slug');
            const save = page.locator('#builder-save-button');
            const editor = page.locator('[name=block_stack_json]');
            const create = origin + base + '/pages/create?copy_page_id=' + source.id + '&copy_revision=' + source.current_revision_id;
            await page.goto(create + '#builder-copy');
            const before = JSON.parse(await editor.inputValue());
            await title.fill('Special viewing');
            await slug.fill('/CONTACT/');
            const [error] = await Promise.all([page.waitForNavigation(), save.press('Enter')]);
            assert.equal(error.status(), 422);
            assert.match(error.headers()['cache-control'], /no-store/);
            const summary = page.locator('#builder-draft-errors');
            await summary.waitFor();
            assert.equal(await summary.evaluate(el => el === document.activeElement), true);
            assert.match(await summary.innerText(), /That page address is taken/);
            assert.equal(await summary.locator('code').innerText(), '/contact-2');
            assert.equal(await title.inputValue(), 'Special viewing');
            assert.equal(await slug.inputValue(), '/CONTACT/');
            assert.deepEqual(JSON.parse(await editor.inputValue()), before);
            assert.equal(await page.locator('[data-starter-gallery]').count(), 0);
            assert.equal((await call({path: base})).pages.length, 3);
            const use = summary.getByRole('button', {name: 'Use /contact-2'});
            if (js) {
                await use.press('Enter');
            } else {
                assert.ok(await use.isHidden());
                await summary.getByRole('link', {name: 'Edit page address'}).press('Enter');
                await slug.fill('/contact-2');
            }
            assert.ok(await slug.evaluate(el => el === document.activeElement));
            assert.equal(await slug.inputValue(), '/contact-2');
            const posts = () => requests.filter(r => r.method === 'POST' && r.path === base + '/pages');
            assert.equal(posts().length, 1);
            await save.press('Enter');
            await page.waitForURL(new RegExp(base + '/pages/[0-9]+$'));
            assert.deepEqual(posts().map(r => r.result.status), [422, 302]);
            assert.equal(await title.inputValue(), 'Special viewing');
            assert.equal(await slug.inputValue(), '/contact-2');
            const checked = await call({path: base});
            assert.equal(checked.pages.length, 4);
            assert.equal(checked.releaseCount, 0);
            const recovered = JSON.parse(checked.pages.find(p => p.slug === '/contact-2').current_content_json);
            assert.equal(recovered.sections[0].heading, 'Friday tour');
            assert.equal(recovered.sections[1].draft_only, true);
            assert.equal(recovered.hide_from_navigation, true);
            assert.equal(recovered.exclude_from_search, true);
            assert.equal(recovered.share_card, 'text');
            assert.deepEqual(unexpected, []);
        });
    }

    test('Page copies warn about existing addresses in the drawer and form before any save', async t => {
        const {page, dialog, command, writes} = await canvas(t, 1440);
        await command('setup');
        const slug = dialog.locator('[data-page-field=slug]');
        const suggestion = dialog.locator('[data-address-suggestion]');
        const help = dialog.locator('#visual-address-help');
        assert.ok(await suggestion.isHidden(), 'the current page can keep its own address');
        await slug.fill('//CONTACT///');
        assert.match(await help.innerText(), /Another page already uses \/contact/);
        assert.equal(await slug.inputValue(), '//CONTACT///');
        assert.equal(await suggestion.innerText(), 'Use /contact-2');
        await suggestion.press('Enter');
        assert.equal(await slug.inputValue(), '/contact-2');
        assert.ok(await suggestion.isHidden());
        assert.ok(await slug.evaluate(el => el === document.activeElement));
        await command('done');
        const field = page.locator('#builder-page-slug');
        assert.equal(await field.inputValue(), '/contact-2');
        await field.fill('/contact/');
        assert.match(await page.locator('[data-address-warning]').innerText(), /already uses \/contact/);
        await page.locator('[data-copy-address]').press('Enter');
        assert.equal(await field.inputValue(), '/contact-2');
        assert.equal(await page.locator('[data-address-warning]').textContent(), '');
        assert.deepEqual(writes(), []);
    });
}
