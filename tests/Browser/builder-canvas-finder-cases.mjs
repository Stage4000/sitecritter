import assert from 'node:assert/strict';

const focused = target => target.evaluate(node => node.matches(':focus'));

function finder(editor) {
    const trigger = editor.locator('[data-finder-open]');
    const panel = editor.locator('.canvas-finder[open]');
    const input = panel.getByRole('combobox', {name: 'Find in Builder'});
    const scope = name => panel.locator('[data-scope="' + name + '"]');
    const active = panel.locator('[role=option][aria-selected=true]');
    const rows = panel.getByRole('option');
    async function open(query = '', area = 'all') {
        await trigger.press('Enter');
        await input.waitFor();
        assert.ok(await focused(input));
        if (area !== 'all') await scope(area).press('Enter');
        await input.fill(query);
    }
    async function choose(query, label = query) {
        await open(query, 'tools');
        assert.equal(await active.locator('strong').textContent(), label);
        await input.press('Enter');
        await panel.waitFor({state: 'hidden'});
    }
    return {trigger, panel, input, scope, active, rows, open, choose};
}

export function registerFinderCases({test, start, fixture, mount, origin, publicOrigin, base}) {
    test('Builder finder connects website tools to the same site and keeps a working draft open', async t => {
        const {page, editor, stack} = await start(t, {width: 390});
        const original = await stack();
        const {choose} = finder(editor);
        const tools = editor.locator('[data-website-tools]');
        assert.equal(await tools.count(), 1, 'The canvas should expose website content tools');
        await choose('seo', 'Search listing');
        const title = editor.locator('[data-page-field=seo_title]');
        await title.fill('Lake holidays in spring');
        const owner = page.url();
        const tabs = () => page.context().pages().length;
        const initial = tabs();
        const destinations = [
            ['articles', 'Blog articles', '/articles'],
            ['products', 'Store products', '/store/products'],
            ['discussions', 'Forum', '/forum'],
            ['offers', 'Paid access', '/paid-access'],
            ['enquiries', 'Form inbox', '/forms'],
        ];
        assert.equal(await tools.locator('a').count(), destinations.length);
        for (const [query, label, suffix] of destinations) {
            await choose(query, label);
            const link = tools.getByRole('link', {name: label, exact: true});
            assert.ok(await focused(link), query);
            assert.equal(await link.getAttribute('href'), '/services/10' + suffix);
            assert.equal(await link.getAttribute('target'), '_blank');
            assert.match(await link.getAttribute('rel'), /\bnoopener\b/);
            assert.equal(tabs(), initial, 'Finding a tool does not open another tab');
        }
        const popup = page.context().waitForEvent('page');
        await page.keyboard.press('Enter');
        const inbox = await popup;
        await inbox.getByRole('heading', {name: 'Website messages', exact: true}).waitFor();
        assert.equal(inbox.url(), origin + '/services/10/forms');
        assert.equal(await inbox.evaluate(() => window.opener === null), true);
        await inbox.close();
        assert.equal(page.url(), owner);
        assert.equal(await title.inputValue(), 'Lake holidays in spring');
        assert.deepEqual(await stack(), original);
        assert.ok(await editor.isVisible());
        const summary = tools.locator('summary');
        await summary.press('Enter');
        assert.ok(await tools.locator('a').first().isHidden());
        await summary.press('Space');
        await page.keyboard.press('Tab');
        assert.ok(await focused(tools.getByRole('link', {name: 'Form inbox', exact: true})));
        for (const [width, height, zoom] of [[1440, 900, 100], [768, 920, 100],
            [390, 844, 100], [667, 375, 100], [320, 640, 200]]) {
            await page.setViewportSize({width, height});
            await page.evaluate(zoom => document.documentElement.style.fontSize = zoom + '%', zoom);
            await summary.scrollIntoViewIfNeeded();
            const status = editor.locator('[data-canvas-save-state]');
            assert.equal(await status.textContent(), 'Unsaved');
            assert.ok(await status.evaluate(el => {
                const label = document.createRange();
                label.selectNodeContents(el);
                return label.getClientRects().length === 1 && el.scrollWidth <= el.clientWidth + 1;
            }), 'unbroken save status at ' + width);
            assert.ok(await tools.evaluate(node => node.scrollWidth <= node.clientWidth + 1 &&
                [...node.querySelectorAll('summary,a')].every(control =>
                    control.scrollWidth <= control.clientWidth + 1 && control.getBoundingClientRect().height >= 44)),
            'content at ' + width);
        }
    });

    test('Builder content links preserve account and session boundaries on both routes', async t => {
        const call = fixture(t);
        const design = base + '/pages/1';
        const messages = '/services/10/forms';
        const owner = await call({path: design});
        assert.equal(owner.status, 200);
        assert.match(owner.body, /data-website-tools/);
        for (const [actor, editorRedirect, inboxRedirect] of [
            [2, base, null], [3, '/admin', '/admin'], [null, '/login', '/login'],
        ]) {
            const page = await call({actor, path: design});
            assert.equal(page.status, 302);
            assert.equal(page.headers.Location, editorRedirect);
            assert.doesNotMatch(page.body, /data-website-tools|visual-content-note/);
            const inbox = await call({actor, path: messages});
            assert.equal(inbox.status, inboxRedirect ? 302 : 404);
            if (inboxRedirect) assert.equal(inbox.headers.Location, inboxRedirect);
            assert.doesNotMatch(inbox.body, /Website messages|data-message-reader/);
        }
    });

    test('Builder finder returns to an open drawer, respects nested dialogs and never submits a search', async t => {
        const {page, editor, stack, bar, query} = await start(t);
        const before = await stack();
        const {panel, input, active, trigger, choose} = finder(editor);
        const modules = await page.evaluate(() => performance.getEntriesByType('resource')
            .map(entry => new URL(entry.name).pathname)
            .filter(path => path.startsWith('/assets/builder-canvas') && path.endsWith('.js')));
        assert.ok(modules.includes('/assets/builder-canvas-find-text.js'));
        assert.deepEqual(modules.filter((path, index) => modules.indexOf(path) !== index), [],
            'Load one copy of each editor module');
        const graph = await page.evaluate(() => performance.getEntriesByType('resource').map(entry => {
            const url = new URL(entry.name);
            return url.pathname + url.search;
        }));
        const versions = {
            'builder-canvas-preview.js': 'photo-contact-checked-20261231',
            'builder-canvas-preview-controls.js': 'photo-compare-composed-20270101',
            'builder-canvas-site-store.js': 'photo-contact-checked-20261231',
            'builder-canvas-block-preview.js': 'photo-contact-checked-20261231',
            'builder-canvas-form-test.js': 'photo-compare-composed-20270101',
            'builder-canvas-inquiries.js': 'photo-compare-composed-20270101',
        };
        for (const [name, version] of Object.entries(versions)) {
            const path = '/assets/' + name;
            assert.deepEqual(graph.filter(url => url.split('?')[0] === path), [path + '?v=' + version]);
        }
        await editor.locator('[data-canvas-layers]').press('Enter');
        await bar.fill('Lake');
        await bar.press('Control+k');
        await input.fill('seo');
        assert.equal(await active.locator('strong').textContent(), 'Search listing');
        await input.press('Control+s');
        await input.press('Escape');
        assert.ok(await focused(bar));
        assert.equal(await bar.inputValue(), 'Lake');
        await bar.press('Meta+k');
        assert.equal(await input.inputValue(), '');
        await input.fill('zz-no-such-tool');
        assert.equal(await input.getAttribute('aria-activedescendant'), null);
        assert.equal(await input.getAttribute('aria-expanded'), 'false');
        await input.press('Enter');
        await panel.getByRole('button', {name: 'Show all tools'}).click();
        assert.equal(await input.inputValue(), '');
        assert.ok(await focused(input));
        await input.press('Escape');
        await choose('Find & replace');
        await query.press('Control+k');
        assert.ok(await panel.isHidden(), 'a nested editor owns its shortcuts');
        await query.press('Escape');
        await trigger.press('Enter');
        await input.press('Escape');
        assert.ok(await focused(trigger));
        assert.deepEqual(await stack(), before);
        assert.ok(await editor.locator('[data-canvas-undo]').isDisabled());
        assert.ok(await editor.isVisible());
        // Native dialog close delivers its cleanup event after the Escape input.
        const finderPanel = editor.locator('.canvas-finder');
        await finderPanel.waitFor({state: 'detached', timeout: 1500});
        assert.equal(await finderPanel.count(), 0);
        assert.equal(await page.locator('dialog[open]').count(), 1);
    });

    test('Builder finder targets a repeated phrase in a folded entry, omits metadata and follows undo', async t => {
        const blocks = [
            {type: 'hero', heading: 'River walk', image_url: '/assets/builder-demos/studio-hero.webp',
                image_alt: 'Harbor at dawn', button: {label: 'Join us', url: 'https://example.test/private-route'}},
            {type: 'content', heading: 'Route', draft_only: true, body: 'Later departure'},
            {type: 'faq', heading: 'Questions', entries: [
                {question: 'What should we bring?', answer: 'A green jacket.'},
                {question: 'What do you wear?', answer: 'I wear a green jacket.'},
            ]},
        ];
        const {page, editor, stack, ready} = await start(t, {blocks, width: 390});
        const {open, input, rows, active} = finder(editor);
        const original = await stack();
        await open('', 'page');
        assert.equal(await rows.count(), 3);
        assert.match(await rows.nth(1).innerText(), /Draft only/);
        assert.equal(await rows.nth(1).locator('canvas').count(), 0);
        await rows.first().locator('canvas:visible').waitFor();
        for (const hidden of ['private-route', 'Harbor at dawn', 'studio-hero.webp', 'authoring-release-token']) {
            await input.fill(hidden);
            assert.equal(await rows.count(), 0, hidden);
        }
        await input.fill('GREEN JACKET');
        assert.equal(await rows.count(), 2);
        await input.press('ArrowDown');
        assert.equal(await active.locator('mark').textContent(), 'green jacket');
        assert.equal(await active.getAttribute('id'), await input.getAttribute('aria-activedescendant'));
        assert.match(await active.innerText(), /FAQ 2 · Answer/);
        await input.press('Enter');
        const field = editor.locator('.visual-fields textarea:focus');
        assert.equal(await field.evaluate(node => node.value.slice(node.selectionStart, node.selectionEnd)), 'green jacket');
        assert.equal(await editor.locator('#visual-section').inputValue(), '2');
        await page.keyboard.insertText('yellow vest');
        await ready();
        const changed = await stack();
        assert.equal(changed[2].entries[0].answer, original[2].entries[0].answer);
        assert.equal(changed[2].entries[1].answer, 'I wear a yellow vest.');
        await open('yellow vest', 'page');
        assert.equal(await rows.count(), 1);
        await input.press('Escape');
        await editor.locator('[data-canvas-undo]').press('Enter');
        await ready();
        await open('yellow vest', 'page');
        assert.equal(await rows.count(), 0);
        assert.deepEqual(await stack(), original);
    });

    test('Builder finder pages through real block choices and leaves insertion and undo to the picker', async t => {
        const {editor, stack, ready, page} = await start(t, {width: 768});
        const before = await stack();
        await editor.locator('#visual-section').selectOption('1');
        const {open, panel, input, active, rows} = finder(editor);
        await open('', 'add');
        assert.equal(await rows.count(), 16, 'render just the first page of matches');
        assert.ok(Number(await active.getAttribute('aria-setsize')) > 32);
        await input.press('PageDown');
        assert.equal(await active.getAttribute('aria-posinset'), '17');
        await input.press('ArrowUp');
        assert.equal(await active.getAttribute('aria-posinset'), '16');
        await panel.getByRole('button', {name: 'Next results'}).click();
        assert.equal(await active.getAttribute('aria-posinset'), '17');
        await input.fill('Studio project spotlight');
        assert.equal(await active.locator('strong').textContent(), 'Studio project spotlight');
        await active.locator('.studio-layout-sheet').waitFor({state: 'attached'});
        await input.press('Enter');
        const tray = editor.locator('#visual-library');
        assert.equal(await tray.locator('[data-palette-search]').inputValue(), 'Studio project spotlight');
        assert.equal(await tray.locator('[data-palette-result-status]').textContent(), '1 matching block.');
        assert.equal(await tray.locator('[data-place-target]').inputValue(), '1');
        assert.deepEqual(await stack(), before);
        assert.match(await tray.locator('[data-insert]:focus').innerText(), /Studio project spotlight/);
        await page.keyboard.press('Enter');
        await ready();
        const saved = await stack();
        assert.equal(saved[2].style.layout, 'hero-invitation-running-start');
        saved.splice(2, 1);
        assert.deepEqual(saved, before);
        await editor.locator('[data-canvas-undo]').press('Enter');
        await ready();
        assert.deepEqual(await stack(), before);
    });

    test('Builder finder reflects homepage, history, contact form and members-only restrictions before setup opens', async t => {
        const {page, editor, stack, ready} = await start(t, {blocks: [
            {type: 'hero', heading: 'Hello', image_url: '/assets/builder-demos/studio-hero.webp', image_alt: 'Pier'},
            {type: 'form', heading: 'Write to us', enabled: true},
        ]});
        const original = await stack();
        const {open, rows, input, scope} = finder(editor);
        await open('Page history', 'tools');
        assert.equal(await rows.count(), 1);
        for (const term of ['Show in site menu', 'Set as homepage']) {
            await input.fill(term);
            assert.equal(await rows.count(), 0);
        }
        await scope('add').click();
        await input.fill('Contact form');
        assert.equal(await rows.filter({hasText: '· Contact form'}).count(), 0);
        await input.press('Escape');
        await editor.locator('[data-canvas-done]').click();
        await page.locator('[name=access_visibility]').selectOption('members');
        await page.locator('[data-builder-content-link]').press('Enter');
        await ready();
        await open('', 'tools');
        for (const term of ['Share card', 'Review page images', 'Personalize text', 'Review button links']) {
            await input.fill(term);
            assert.equal(await rows.count(), 0, term);
        }
        assert.deepEqual(await stack(), original);
    });

    async function create(t, width, design = 'rooms') {
        const call = fixture(t);
        await call({path: base, control: 'empty_pages'});
        const {context, requests, unexpected} = await mount(t, call, {width, touch: width < 600, dark: width < 500, js: true});
        const page = await context.newPage();
        const errors = [];
        page.setDefaultTimeout(9000);
        page.on('pageerror', error => errors.push(error.message));
        t.after(() => assert.deepEqual([...errors, ...unexpected], []));
        const editor = page.locator('dialog.visual-editor[open]');
        const ready = () => editor.locator('[data-canvas-preview][aria-busy=false] iframe:visible').waitFor();
        await page.goto(origin + base + '/pages/create?design=' + design + '#design');
        await ready();
        const writes = () => requests.filter(r => r.method !== 'GET' && r.path !== base + '/canvas');
        return {page, editor, ready, writes, ...finder(editor)};
    }

    test('Builder finder keeps search, save status and the photo shortcut legible as the workspace shrinks', async t => {
        const {page, editor, ready, trigger, panel, input, active, writes} = await create(t, 1440, 'surf');
        for (const [width, height, scale] of [
            [1440, 900, 100], [1200, 820, 100], [768, 900, 100], [640, 360, 150],
            [390, 844, 100], [320, 640, 100], [320, 423, 200], [568, 320, 200],
        ]) {
            await page.setViewportSize({width, height});
            await page.evaluate(size => { document.documentElement.style.fontSize = size + '%'; }, scale);
            await ready();
            const context = width + '×' + height + ' at ' + scale + '%';
            assert.ok(await editor.evaluate(root => {
                const button = root.querySelector('[data-finder-open]').getBoundingClientRect();
                const status = root.querySelector('[data-canvas-save-state]');
                return status.clientWidth > 0 && status.clientWidth >= status.scrollWidth - 1 &&
                    status.getBoundingClientRect().right <= button.left && button.width >= 32 &&
                    root.scrollWidth <= root.clientWidth + 1;
            }), context);
            if (scale === 100) {
                for (const selector of ['[data-images-stage]', '[data-sample-open=stage]']) {
                    assert.ok(await editor.locator(selector).evaluate(el => {
                        const range = document.createRange();
                        const label = [...el.childNodes].find(n => n.nodeType === Node.TEXT_NODE && n.textContent.trim());
                        range.selectNodeContents(label);
                        return el.clientWidth >= el.scrollWidth - 1 && range.getClientRects().length === 1;
                    }), selector + ' at ' + context);
                }
            }
            await trigger.press('Enter');
            await input.waitFor();
            assert.ok(await panel.evaluate(el => {
                const results = el.querySelector('[role=listbox]');
                const filters = el.querySelectorAll('.finder-scopes,.finder-scope-select');
                return [...filters].filter(group => group.clientWidth).length === 1 &&
                    el.scrollWidth <= el.clientWidth + 1 && el.scrollHeight <= el.clientHeight + 1 &&
                    results.clientHeight >= 72 && results.scrollWidth <= results.clientWidth + 1;
            }), context);
            if (scale === 200) await panel.locator('.finder-scope-select').selectOption('page');
            await input.fill('Your first wave');
            assert.equal(await active.locator('mark').textContent(), 'Your first wave');
            await input.press('Escape');
        }
        assert.deepEqual(writes(), []);
    });

    test('Builder finder leaves room for results when the phone keyboard covers part of the layout viewport', async t => {
        const {page, panel, trigger, input} = await create(t, 390);
        await page.setViewportSize({width: 390, height: 844});
        await trigger.tap();
        await input.waitFor();
        // Simulate a soft keyboard that changes only VisualViewport.
        await page.evaluate(() => {
            Object.defineProperties(window.visualViewport, {
                height: {value: 315, configurable: true},
                offsetTop: {value: 26, configurable: true},
            });
            window.visualViewport.dispatchEvent(new Event('resize'));
        });
        assert.ok(await panel.evaluate(el => {
            const box = el.getBoundingClientRect();
            return box.top >= 26 && box.bottom <= 341 && el.scrollHeight <= el.clientHeight + 1;
        }));
        await input.fill('search description');
        await input.press('Enter');
        assert.ok(await focused(page.locator('[data-page-field="seo_description"]')));
    });

    test('Builder finder edits an exact package price and search listing through checked publication', async t => {
        const {page, editor, ready, choose, open, input, active, writes} = await create(t, 390);
        await choose('seo', 'Search listing');
        const title = editor.locator('[data-page-field=seo_title]');
        assert.ok(await focused(title));
        await title.fill('Lake House weekends');
        await open('$145');
        assert.match(await active.innerText(), /Package 1 · Price/);
        await input.press('Enter');
        assert.equal(await page.evaluate(() => document.activeElement.value), '$145');
        await page.keyboard.insertText('$161');
        await ready();
        await choose('Review before publishing');
        await editor.locator('[data-release-close]').press('Enter');
        assert.deepEqual(writes(), []);
        await editor.locator('[data-canvas-save]').press('Enter');
        await page.waitForURL(/\/builder\/pages\/\d+#design-\d+$/);
        await ready();
        assert.equal(writes().length, 1);
        await page.goto(origin + base + '/releases');
        await page.getByRole('checkbox', {name: 'I approve selecting this reviewed release.'}).check();
        await page.getByRole('button', {name: 'Publish checked release'}).press('Enter');
        await page.getByRole('status').waitFor();
        await page.goto(publicOrigin + '/');
        assert.equal(await page.title(), 'Lake House weekends');
        await page.getByText('$161', {exact: true}).waitFor();
        assert.equal(await page.getByText('$145', {exact: true}).count(), 0);
        assert.equal(await page.locator('[data-finder-open],.canvas-finder,[data-canvas-finder]').count(), 0);
    });
}
