import assert from 'node:assert/strict';

const cabin = [
    {type: 'hero', heading: 'A space for slow mornings', body: 'Stay for a weekend in the woods.',
        image_url: '/assets/builder-demos/stay-hero.webp', image_alt: 'A cabin in the trees',
        button: {label: 'Plan your stay', url: '/contact'}, style: {tone: 'tint', layout: 'split'}},
    {type: 'content', heading: 'At the cabin', body: 'Watch the morning light move across the deck.'},
    {type: 'content', heading: 'Opening soon', body: 'Unreleased details', draft_only: true},
    {type: 'cta', heading: 'Spend a weekend', button: {label: 'Check dates', url: '#contact'},
        body: 'Ask us about the cabin.', body_marks: [
            {start: 0, text: 'Ask', bold: true, href: '#contact'},
            {start: 3, text: ' us', href: '#contact'},
        ]},
    {type: 'form', heading: 'Ask for dates', enabled: true, submit_label: 'Get in touch'},
];
const travel = [
    {type: 'hero', heading: 'Getting here', body: 'Take the train.'},
    {type: 'content', heading: 'From the station', body: 'We can pick you up.'},
];
const focused = button => button.evaluate(el => el === el.ownerDocument.activeElement);

export function registerPageBlockCases({test, fixture, mount, origin, publicOrigin, base}) {
    async function savePage(call, id, blocks) {
        const path = base + '/pages/' + id;
        const state = await call({path});
        const result = await call({path, method: 'POST', form: {
            _csrf: 'authoring-release-token', title: id === 1 ? 'Woodland stays' : 'Contact',
            slug: id === 1 ? '/' : '/contact', is_homepage: id === 1 ? '1' : '0',
            access_revision: String(state.pages.find(x => Number(x.id) === id).current_revision_id),
            content_mode: 'blocks', block_stack_json: JSON.stringify(blocks),
        }});
        assert.equal(result.status, 302);
        return result;
    }

    async function open(t, {width = 1440, target = 'create?design=studio', destination = travel} = {}) {
        const call = fixture(t);
        await savePage(call, 1, cabin);
        const before = await savePage(call, 2, destination);
        const {context, requests, unexpected} = await mount(t, call, {width, js: true, dark: width < 500});
        const page = await context.newPage();
        page.setDefaultTimeout(8500);
        const errors = [];
        page.on('pageerror', error => errors.push(error.message));
        t.after(() => {
            assert.deepEqual(errors, []);
            assert.deepEqual(unexpected, []);
        });
        await page.goto(origin + base + '/pages/' + target + '#design');
        const editor = page.locator('dialog.visual-editor[open]');
        const stack = async () => JSON.parse(await page.locator('[data-stack-input]').inputValue());
        const ready = () => editor.locator('[data-canvas-preview][aria-busy=false] iframe:visible').waitFor();
        await ready();
        const panel = editor.locator('.block-selection[open]');
        const view = name => panel.locator('[data-selection-view=' + name + ']').press('Enter');
        const loaded = () => panel.locator('.selection-sources[aria-busy=false] [data-source-preview] iframe').waitFor();
        const source = panel.frameLocator('[data-source-preview] iframe');
        const picker = panel.locator('[data-source-picker]');
        const shortcut = editor.locator('[data-copy-page-blocks]');
        const launch = async () => {
            await editor.locator('[data-canvas-pages]:visible').press('Enter');
            await shortcut.press('Enter');
        };
        const add = panel.locator('[data-selection-add]');
        const apply = async () => {
            if (!await add.isVisible()) await view('order');
            await add.press('Enter');
            await panel.waitFor({state: 'detached'});
            await ready();
        };
        const options = panel.locator('[data-source-list] button');
        const rows = panel.locator('.selection-item');
        const search = panel.locator('[data-source-search]');
        const issue = panel.locator('[data-selection-help][data-issue]');
        return {call, before, page, requests, editor, panel, view, source, stack, picker, loaded, launch, shortcut,
            ready, apply, add, options, rows, search, issue};
    }

    test('Page blocks mix multiple saved pages with catalog designs in one undoable edit', async t => {
        const {page, editor, call, before, panel, stack, loaded, view, source, picker, options, rows, apply, requests} = await open(t);
        const frame = editor.frameLocator('[data-canvas-preview] iframe:visible');
        await frame.locator('h1').click();
        await frame.locator('[data-canvas-text]').fill('My unsaved title');
        await frame.locator('[data-canvas-text]').press('Enter');
        const original = await stack();
        assert.equal(original[0].heading, 'My unsaved title');
        assert.ok(!requests.some(r => r.path.endsWith('/history')));
        await editor.locator('[data-canvas-add]').press('Enter');
        await editor.locator('[data-select-many]').press('Enter');
        await view('pages');
        await loaded();
        assert.deepEqual(await picker.locator('option').allTextContents(), ['Woodland stays · /', 'Contact · /contact']);
        assert.equal(await options.count(), 4);
        assert.equal(await source.locator('form,script,a[href],iframe').count(), 0);
        assert.ok(!((await source.locator('main').innerText()).includes('Opening soon')));
        assert.ok(await options.last().isDisabled());
        assert.match(await options.last().innerText(), /already has a contact form/);
        await source.locator('[data-source-block="0"]').press('Space');
        assert.equal(await options.first().getAttribute('aria-pressed'), 'true');
        assert.match(await rows.locator('img').getAttribute('src'), /stay-hero\.webp$/);
        await picker.selectOption('2');
        await loaded();
        await options.nth(1).press('Enter');
        await view('browse');
        const catalog = panel.locator('[data-palette-search]');
        await catalog.fill('Studio three-zone article');
        await catalog.press('ArrowDown');
        await page.keyboard.press('Enter');
        assert.equal(await rows.count(), 3);
        await rows.last().press('Alt+ArrowUp');
        await view('pages');
        await picker.selectOption('1');
        await loaded();
        assert.equal(await options.first().getAttribute('aria-pressed'), 'true');
        await view('preview');
        await panel.locator('[data-selection-preview][aria-busy=false] iframe').waitFor();
        const preview = panel.frameLocator('[data-selection-preview] iframe');
        assert.equal(await preview.locator('[data-selection-target]').count(), 3);
        assert.equal(await preview.locator('[data-selection-target]').nth(1).getAttribute('data-layout'),
            'section-content-studio-three-zone-article');
        assert.deepEqual(await stack(), original);
        await apply();
        const after = await stack();
        assert.equal(after.length, original.length + 3);
        assert.equal(after[0].heading, 'My unsaved title');
        assert.equal(after[1].heading, cabin[0].heading);
        assert.equal(after[1].image_alt, cabin[0].image_alt);
        assert.equal(after[2].style.layout, 'section-content-studio-three-zone-article');
        assert.equal(after[3].heading, travel[1].heading);
        const recent = await page.evaluate(() => JSON.stringify([localStorage, sessionStorage]));
        assert.doesNotMatch(recent, /slow mornings|station|Woodland stays/);
        await editor.locator('[data-canvas-undo]').press('Enter');
        assert.deepEqual(await stack(), original);
        await editor.locator('[data-canvas-redo]').press('Enter');
        assert.deepEqual(await stack(), after);
        const unchanged = await call({path: base});
        assert.equal(unchanged.audits, before.audits);
        assert.deepEqual(unchanged.pages, before.pages);
    });

    test('Page blocks use the Pages shortcut and keep copied links and visitor content independent', async t => {
        const {page, editor, call, before, panel, stack, picker, launch, loaded, search, options, apply} =
            await open(t, {target: '2'});
        await launch();
        await loaded();
        assert.ok(await focused(picker));
        assert.equal(await picker.locator('option').count(), 1);
        await search.fill('SPEND');
        assert.equal(await options.evaluateAll(items => items.filter(el => !el.hidden).length), 1);
        await search.press('Enter');
        await panel.locator('#selection-position').selectOption({index: 2});
        await apply();
        assert.equal((await stack())[2].button.url, '/#contact');
        assert.deepEqual((await stack())[2].body_marks, cabin[3].body_marks.map(mark => ({...mark, href: '/#contact'})));
        await editor.locator('.studio-heading-field input').fill('Choose a weekend');
        assert.equal((await stack())[2].heading, 'Choose a weekend');
        await editor.locator('[data-canvas-publish]').press('Enter');
        await editor.locator('[data-release-action]').press('Enter');
        await editor.locator('[data-release-state][data-confirmed]').waitFor();
        const saved = await call({path: base});
        assert.deepEqual(saved.pages.find(p => Number(p.id) === 1), before.pages.find(p => Number(p.id) === 1));
        assert.equal(saved.selectedId, before.selectedId);
        await editor.locator('[data-release-review]').press('Enter');
        await page.waitForURL(origin + base + '/releases');
        await page.getByRole('checkbox', {name: 'I approve selecting this reviewed release.'}).check();
        await page.getByRole('button', {name: 'Publish checked release'}).click();
        await page.getByRole('status').waitFor();
        await page.goto(publicOrigin + '/contact/');
        assert.match(await page.locator('main').innerText(), /Choose a weekend/);
        assert.equal(await page.locator('[data-source-block],.selection-sources,script').count(), 0);
        const link = page.locator('main').getByRole('link', {name: 'Check dates'});
        assert.equal(await link.getAttribute('href'), '/#contact');
        const inline = page.locator('main').getByRole('link', {name: 'Ask us', exact: true});
        assert.equal(await inline.getAttribute('href'), '/#contact');
        assert.equal(await inline.locator('strong').innerText(), 'Ask');
        await link.click();
        await page.waitForURL(publicOrigin + '/#contact');
        assert.ok(await page.locator('#contact').isVisible());
        assert.equal(await inline.getAttribute('href'), '#contact');
        assert.match(await page.locator('main').innerText(), /Spend a weekend/);
        assert.doesNotMatch(await page.locator('main').innerText(), /Choose a weekend|Opening soon/);
    });

    test('Page blocks recheck each distinct source at insertion, reject stale content and keep the rest', async t => {
        const {call, before, page, requests, panel, stack, picker, launch, loaded, options, rows, add, issue, apply} = await open(t);
        const original = await stack();
        await launch();
        await loaded();
        await options.first().press('Enter');
        await options.nth(1).press('Enter');
        await picker.selectOption('2');
        await loaded();
        await options.last().press('Enter');
        assert.equal(await rows.count(), 3);
        const changed = await savePage(call, 2, [{...travel[0], heading: 'Changed in a different tab'}]);
        const prior = requests.length;
        await add.press('Enter');
        await issue.waitFor();
        assert.match(await issue.textContent(), /Contact.*changed/);
        assert.deepEqual(requests.slice(prior).filter(r => r.path.endsWith('/history')).map(r => r.result.status), [200,409]);
        assert.equal(await rows.count(), 3);
        assert.deepEqual(await stack(), original);
        assert.notEqual(changed.audits, before.audits);
        assert.equal((await call({path: base})).audits, changed.audits);
        await panel.getByRole('button', {name: /Remove · From the station/}).press('Enter');
        await apply();
        assert.deepEqual((await stack()).slice(1, 3).map(block => block.heading), cabin.slice(0, 2).map(block => block.heading));
        assert.doesNotMatch(await page.locator('[data-stack-input]').inputValue(), /station|different tab/);
    });

    test('Page blocks reject another account and a service hold before touching the editor', async t => {
        const {call, before, launch, stack, loaded, options, rows, add, issue, apply, requests} = await open(t);
        const original = await stack();
        await launch();
        await loaded();
        await options.first().press('Enter');
        for (const [change, status] of [[{actor: 2}, 404], [{actor: 3}, 403], [{actor: null}, 403],
            [{actor: 1, control: 'hold'}, 404]]) {
            await call({path: base, ...change});
            const count = requests.length;
            await add.press('Enter');
            await issue.waitFor();
            const checks = requests.slice(count).filter(r => r.path.endsWith('/history'));
            assert.equal(checks.length, 1);
            assert.equal(checks[0].result.status, status);
            assert.equal(checks[0].result.body, '{}');
            assert.equal(await rows.count(), 1);
            assert.deepEqual(await stack(), original);
        }
        await call({path: base, actor: 1, control: 'unhold'});
        await apply();
        assert.equal((await stack())[1].heading, cabin[0].heading);
        assert.deepEqual((await call({path: base})).pages, before.pages);
    });

    test('Page blocks handle bad receipts and canceled reads without showing the wrong source or adding late copies', async t => {
        const {call, page, editor, panel, stack, picker, shortcut, launch, loaded, options, rows, add} = await open(t);
        const endpoint = base + '/pages/1/history';
        const original = await stack();
        let intercept = 'bad';
        const gate = () => ({start: Promise.withResolvers(), release: Promise.withResolvers()});
        const first = gate(), second = gate();
        await page.route(origin + endpoint, async route => {
            const form = Object.fromEntries(new URLSearchParams(route.request().postData()));
            const result = await call({method: 'POST', path: endpoint, form});
            const data = JSON.parse(result.body);
            if (intercept === 'bad') data.page = '2';
            if (intercept === 'changed') data.blocks[0].heading = 'Wrong response';
            if (typeof intercept === 'object') {
                const held = intercept;
                held.start.resolve();
                await held.release.promise;
            }
            await route.fulfill({status: result.status, headers: result.headers, body: JSON.stringify(data)});
        });
        await launch();
        await panel.locator('[data-source-retry]').waitFor();
        assert.equal(await options.count(), 0);
        assert.equal(await panel.locator('[data-source-preview] iframe').count(), 0);
        try {
            intercept = first;
            await panel.locator('[data-source-retry]').press('Enter');
            await first.start.promise;
            await picker.selectOption('2');
            await loaded();
            first.release.resolve();
            assert.equal(await options.count(), 2);
            assert.match(await options.first().textContent(), /Getting here/);
            intercept = 'ok';
            await picker.selectOption('1');
            await loaded();
            await options.first().press('Enter');
            intercept = 'changed';
            await add.press('Enter');
            await panel.locator('[data-selection-help][data-issue]').waitFor();
            assert.deepEqual(await stack(), original);
            intercept = second;
            await add.press('Enter');
            await second.start.promise;
            assert.ok(await add.isDisabled());
            await page.keyboard.press('Escape');
            assert.ok(await add.isEnabled());
            assert.equal(await rows.count(), 1);
            await page.keyboard.press('Escape');
            await panel.locator('[data-selection-leave]').press('Enter');
            await panel.waitFor({state: 'detached'});
            second.release.resolve();
            assert.ok(await focused(shortcut));
            await editor.locator('[data-close-pages]').press('Enter');
            assert.deepEqual(await stack(), original);
        } finally {
            first.release.resolve();
            second.release.resolve();
        }
    });

    test('Page blocks preserve a shared order at phone widths and with enlarged text', async t => {
        const {page, panel, launch, source, loaded, options, search, view, apply, stack} = await open(t, {width: 320});
        const original = await stack();
        await launch();
        await loaded();
        const hero = source.locator('[data-source-block="0"]');
        const heading = source.locator('main h1').first();
        const title = await heading.boundingBox();
        const badge = await hero.locator('span').boundingBox();
        assert.ok(badge.y + badge.height <= title.y, 'selection control stays above the heading');
        await page.mouse.click(title.x + title.width / 2, title.y + title.height / 2);
        assert.equal(await hero.getAttribute('aria-pressed'), 'true');
        const switcher = panel.locator('[data-source-switch]');
        await switcher.press('Enter');
        await search.fill('cabin');
        await search.press('ArrowDown');
        assert.ok(await focused(options.nth(1)));
        await page.keyboard.press('Space');
        assert.equal(await options.nth(1).getAttribute('aria-pressed'), 'true');
        await switcher.press('Enter');
        assert.equal(await source.locator('[data-source-block="1"]').getAttribute('aria-pressed'), 'true');
        for (const [width, height, zoom] of [[320,568,1],[390,844,1],[667,375,2],[320,568,2],[768,900,1],[1200,850,1],[1440,900,1]]) {
            await page.setViewportSize({width, height});
            await page.evaluate(z => { document.documentElement.style.fontSize = 100 * z + '%'; }, zoom);
            const overflow = () => panel.evaluate(el => [el, ...el.querySelectorAll(
                '.selection-bar,.selection-views,.selection-sources,.selection-sources header,.source-outline,.selection-list,.selection-panel,.selection-item'
            )].filter(n => n.clientWidth && n.scrollWidth > n.clientWidth + 1).map(n => [n.className,n.scrollWidth,n.clientWidth]));
            assert.deepEqual(await overflow(), [], [width,height,zoom].join(' '));
            if (await switcher.isVisible()) {
                await switcher.press('Enter');
                assert.deepEqual(await overflow(), [], 'List at ' + width);
                await switcher.press('Enter');
            }
            assert.ok(await source.locator('body').evaluate(el =>
                el.ownerDocument.documentElement.scrollWidth <= el.ownerDocument.documentElement.clientWidth + 1));
        }
        await view('preview');
        await panel.locator('[data-selection-preview][aria-busy=false] iframe').waitFor();
        await page.keyboard.press('Escape');
        await loaded();
        assert.equal(await panel.locator('[data-selection-view=pages]').getAttribute('aria-pressed'), 'true');
        assert.equal(await search.inputValue(), 'cabin');
        assert.equal(await options.first().isVisible(), false);
        await apply();
        assert.equal((await stack()).length, original.length + 2);
    });

    test('Page blocks share the remaining space with the library and restore it after deselection', async t => {
        const destination = Array.from({length: 29}, (_, index) => ({
            type: 'content', heading: 'Walk ' + (index + 1), body: 'Start at the trailhead.',
        }));
        const {launch, loaded, options, source, view, rows, panel, stack, apply} = await open(t, {target: '2', destination});
        await launch();
        await loaded();
        await options.first().press('Enter');
        assert.ok(await options.first().isEnabled());
        assert.ok(await options.nth(1).isDisabled());
        assert.match(await options.nth(1).innerText(), /30 spaces/);
        assert.ok(await source.locator('[data-source-block="1"]').isDisabled());
        await view('browse');
        assert.match(await panel.locator('[data-selection-limit]').innerText(), /1 of 1/);
        await view('pages');
        await loaded();
        await options.first().press('Enter');
        assert.equal(await rows.count(), 0);
        assert.ok(await options.last().isEnabled());
        await options.last().press('Enter');
        await apply();
        const after = await stack();
        assert.equal(after.length, 30);
        assert.deepEqual(after.filter(block => block.type === 'form').map(block => block.heading), ['Ask for dates']);
    });

}
