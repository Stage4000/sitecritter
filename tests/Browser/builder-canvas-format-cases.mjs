import assert from 'node:assert/strict';

export function registerCanvasFormatCases({test, fixture, mount, origin, base, publicOrigin}) {
    const path = base + '/pages/1';
    const hero = {type: 'hero', heading: 'Visit the studio', body: '🪴 Browse workshop dates.\nMake a gift.'};
    const schedule = {type: 'content', heading: 'Studio calendar', body: 'Start with a weekend class.'};
    const marked = {...hero, body_marks: [{start: 9, text: 'workshop dates', bold: true, href: '/contact'}]};

    async function seed(call, blocks) {
        const initial = await call({path});
        const home = initial.pages.find(p => Number(p.id) === 1);
        const saved = await call({path, method: 'POST', form: {
            _csrf: 'authoring-release-token', title: 'Works on paper', slug: '/', is_homepage: '1',
            access_revision: String(home.current_revision_id), content_mode: 'blocks',
            block_stack_json: JSON.stringify(blocks),
        }});
        assert.equal(saved.status, 302);
    }

    async function start(t, blocks, width = 1440, restrictPreview = false) {
        const call = fixture(t);
        await seed(call, blocks);
        const {context, requests, unexpected} = await mount(t, call, {width, js: true, dark: width < 500, restrictPreview});
        const page = await context.newPage();
        page.setDefaultTimeout(8500);
        const errors = [];
        page.on('pageerror', error => errors.push(error.message));
        t.after(() => {
            assert.deepEqual(errors, []);
            assert.deepEqual(unexpected, []);
        });
        await page.goto(origin + path + '#design');
        const editor = page.locator('dialog.visual-editor[open]');
        const frame = editor.frameLocator('[data-canvas-preview] iframe:visible');
        const live = editor.locator('[data-canvas-preview][aria-busy=false] iframe:visible');
        const ready = () => live.waitFor();
        const input = editor.getByRole('textbox', {name: 'Body text', exact: true});
        const tools = editor.locator('[data-body-format]');
        const panel = page.getByRole('dialog', {name: 'Link selected text'});
        const press = name => panel.getByRole('button', {name, exact: true}).press('Enter');
        const stack = async () => JSON.parse(await page.locator('[data-stack-input]').inputValue());
        const step = async key => {
            await editor.locator('[data-canvas-' + key + ']').press('Enter');
            await ready();
        };
        const writes = () => requests.filter(r => r.method === 'POST' && r.path !== base + '/canvas').map(r => r.path);
        await ready();
        return {page, editor, input, tools, frame, live, panel, press, ready, step, stack, call, writes};
    }

    async function select(input, words) {
        await input.focus();
        const start = (await input.inputValue()).indexOf(words);
        assert.ok(start >= 0);
        await input.evaluate((node, [a, b]) => node.setSelectionRange(a, b), [start, start + words.length]);
    }

    test('Body formatting links a mixed-weight phrase through section rename, website preview and checked release', async t => {
        const {page, editor, input, tools, frame, live, panel, press, ready, step, stack, call, writes} = await start(t, [hero, schedule]);
        const original = await stack();
        await select(input, 'workshop');
        await input.press('Control+b');
        await ready();
        assert.equal(await tools.getByRole('button', {name: 'Bold'}).getAttribute('aria-pressed'), 'true');
        await select(input, 'workshop dates');
        await input.press('Control+i');
        await ready();
        await input.press('Control+k');
        await press('Section');
        const row = panel.getByRole('radio', {name: /Studio calendar/});
        await row.press('Space');
        await press('Apply link');
        await ready();
        const link = frame.locator('.hero .content-copy a');
        assert.equal(await link.textContent(), 'workshop dates');
        assert.equal(await link.locator('strong em').textContent(), 'workshop');
        assert.equal(await frame.locator('a[href], form[action], script').count(), 0);
        assert.deepEqual((await stack())[0].body_marks, [
            {start: 9, text: 'workshop', bold: true, italic: true, href: '#section-studio-calendar'},
            {start: 17, text: ' dates', italic: true, href: '#section-studio-calendar'},
        ]);
        assert.equal(await tools.locator('summary').innerText(), '1 formatted phrase');
        await step('undo');
        assert.equal((await stack())[1].anchor, undefined);
        assert.equal(await link.count(), 0);
        await step('redo');
        await editor.locator('#visual-section').selectOption('1');
        await editor.locator('[data-address-open]').press('Enter');
        const address = page.getByRole('dialog', {name: 'Section link'});
        assert.ok(await address.locator('[data-address-remove]').isHidden());
        await address.locator('[data-address-name]').fill('calendar');
        await address.locator('[data-address-save]').press('Enter');
        await ready();
        const final = await stack();
        assert.deepEqual(final[0].body_marks.map(mark => mark.href), ['#section-calendar', '#section-calendar']);
        assert.equal(final[0].body, original[0].body);
        assert.deepEqual(writes(), []);
        await editor.locator('[data-canvas-save]').press('Enter');
        await editor.locator('[data-canvas-save-state][data-state=saved]').waitFor();
        await page.reload();
        await ready();
        assert.deepEqual(await stack(), final);
        await editor.locator('[data-canvas-publish]').press('Enter');
        await editor.locator('[data-release-website]').press('Enter');
        const preview = page.locator('dialog.website-preview[open]').frameLocator('.wpv-viewport iframe');
        const target = {name: 'workshop dates', exact: true};
        const textLink = preview.getByRole('link', target);
        await textLink.waitFor();
        const restricted = await live.getAttribute('title') === 'Block preview';
        const links = page.getByRole('button', {name: 'Page links'});
        await links.press('Enter');
        const chooser = page.getByRole('dialog', {name: 'Links on this page'});
        const search = chooser.getByRole('searchbox');
        await search.fill('unknown');
        assert.match(await chooser.getByRole('status').innerText(), /No matches/);
        await search.fill('workshop');
        await search.press('ArrowDown');
        await chooser.locator('li button:focus').waitFor();
        await page.keyboard.press('Escape');
        await chooser.waitFor({state: 'detached'});
        assert.ok(await links.evaluate(button => document.activeElement === button));
        if (restricted) {
            assert.equal(await textLink.getAttribute('aria-disabled'), 'true');
            await links.press('Enter');
            await search.fill('workshop');
            await search.press('Enter');
        } else {
            assert.ok(await textLink.isEnabled());
            await textLink.press('Enter');
        }
        await preview.locator('#section-calendar:focus').waitFor();
        assert.equal((await call({path: base})).selectedId, null);
        await page.goto(origin + base + '/releases');
        await page.getByRole('checkbox', {name: 'I approve selecting this reviewed release.'}).press('Space');
        await page.getByRole('button', {name: 'Publish checked release'}).press('Enter');
        await page.getByRole('status').waitFor();
        await page.goto(publicOrigin + '/');
        const published = page.getByRole('link', target);
        assert.equal(await published.locator('strong em').innerText(), 'workshop');
        assert.equal(await published.getAttribute('href'), '#section-calendar');
        await published.press('Enter');
        await page.locator('#section-calendar:focus').waitFor();
        assert.equal(await page.locator('[data-canvas-block], [data-body-format]').count(), 0);
        assert.deepEqual(writes(), [path, base + '/releases']);
    });

    test('Body formatting offers keyboard review, invalid link recovery and unlink at phone width', async t => {
        const {editor, input, tools, frame, panel, press, stack, step, ready, writes} = await start(t, [marked], 320);
        const initial = await stack();
        await tools.locator('summary').press('Enter');
        await tools.getByRole('button', {name: /workshop dates/}).press('Enter');
        assert.equal(await input.evaluate(el => el.value.slice(el.selectionStart, el.selectionEnd)), 'workshop dates');
        await input.pressSequentially('Class schedule');
        await ready();
        const linked = await stack();
        assert.deepEqual(linked[0].body_marks, [{...marked.body_marks[0], text: 'Class schedule'}]);
        // Start a second typing group without relying on an idle timer.
        await input.press('Tab');
        await select(input, 'Class schedule');
        await input.press('ArrowRight');
        await input.pressSequentially(' now');
        await ready();
        assert.equal((await stack())[0].body, linked[0].body.replace('schedule', 'schedule now'));
        assert.equal(await frame.locator('.hero a strong').innerText(), 'Class schedule');
        await step('undo');
        assert.deepEqual(await stack(), linked);
        await step('undo');
        assert.deepEqual(await stack(), initial);
        await select(input, 'workshop dates');
        await tools.getByRole('button', {name: 'Add or edit text link'}).press('Enter');
        await press('Web');
        const url = panel.getByLabel('Web address or site path');
        for (const bad of ['//other.example', 'https://user@example.test', 'javascript:alert(1)']) {
            await url.fill(bad);
            assert.ok(await panel.locator('[data-link-apply]').isDisabled());
        }
        await url.press('Escape');
        assert.deepEqual(await stack(), initial);
        await tools.getByRole('button', {name: 'Remove text link'}).press('Enter');
        await ready();
        assert.deepEqual((await stack())[0].body_marks, [{start: 9, text: 'workshop dates', bold: true}]);
        await tools.getByRole('button', {name: 'Clear formatting and links'}).press('Enter');
        await ready();
        assert.equal((await stack())[0].body_marks, undefined);
        await step('undo');
        await step('undo');
        assert.deepEqual(await stack(), initial);
        assert.ok(await editor.evaluate(el => el.scrollWidth <= el.clientWidth));
        assert.deepEqual(writes(), []);
    });

    test('Restricted writing keeps linked emphasis through typing, cancellation, undo and checked delivery', async t => {
        const {page, editor, frame, stack, live, step, writes, ready} = await start(t, [marked], 320, true);
        const initial = await stack();
        const shortcut = editor.getByRole('button', {name: 'Choose text to edit'});
        const search = editor.getByRole('searchbox', {name: 'Find text in this block'});
        const copy = editor.getByRole('textbox', {name: 'Body text on page', exact: true});
        const link = frame.locator('.hero .content-copy a');
        const edit = async () => {
            await shortcut.press('Enter');
            await search.fill('workshop dates');
            await search.press('Enter');
            await copy.waitFor();
        };
        assert.equal(await live.getAttribute('sandbox'), 'allow-same-origin');
        await edit();
        await copy.fill('Cancel this replacement');
        assert.equal(await link.count(), 0);
        await copy.press('Escape');
        assert.equal(await link.locator('strong').textContent(), 'workshop dates');
        assert.deepEqual(await stack(), initial);
        await edit();
        await copy.press('Control+Home');
        await copy.pressSequentially('New ');
        await copy.press('Control+End');
        await copy.pressSequentially(' Today.');
        assert.equal(await link.locator('strong').textContent(), 'workshop dates');
        assert.equal(await frame.locator('a[href], form[action], script').count(), 0);
        assert.deepEqual(await stack(), initial);
        assert.deepEqual(writes(), []);
        for (const [width, height, scale] of [[320, 700, 200], [640, 360, 150], [390, 844, 100]]) {
            await page.setViewportSize({width, height});
            await page.evaluate(percent => { document.documentElement.style.fontSize = percent + '%'; }, scale);
            await page.waitForFunction(() => {
                const bar = document.querySelector('.visual-writing');
                const buttons = [...bar.querySelectorAll('button')];
                return buttons.length === 3 && bar.scrollWidth <= bar.clientWidth + 1 && buttons.every(button => {
                    const box = button.getBoundingClientRect();
                    const caption = button.querySelector('span');
                    const icon = button.querySelector('svg');
                    return box.width >= 44 && box.height >= 44 && box.left >= 0 && box.right <= innerWidth &&
                        (caption.offsetWidth > 0 || icon.getBoundingClientRect().width >= 18) &&
                        button.contains(document.elementFromPoint(box.x + box.width / 2, box.y + box.height / 2));
                });
            });
            assert.equal(await copy.inputValue(), 'New ' + hero.body + ' Today.');
        }
        await copy.press('Control+Enter');
        await ready();
        const edited = await stack();
        assert.equal(edited[0].body, 'New ' + hero.body + ' Today.');
        assert.deepEqual(edited[0].body_marks, [{...marked.body_marks[0], start: 13}]);
        await step('undo');
        assert.deepEqual(await stack(), initial);
        await step('redo');
        assert.deepEqual(await stack(), edited);
        await editor.locator('[data-canvas-save]').press('Enter');
        await editor.locator('[data-canvas-save-state][data-state=saved]').waitFor();
        await page.reload();
        await ready();
        assert.deepEqual(await stack(), edited);
        await page.goto(origin + base + '/releases');
        await page.getByRole('checkbox', {name: 'I approve selecting this reviewed release.'}).check();
        await page.getByRole('button', {name: 'Publish checked release'}).click();
        await page.getByRole('status').waitFor();
        await page.goto(publicOrigin + '/');
        const visitor = page.locator('.hero .content-copy a');
        assert.equal(await visitor.getAttribute('href'), '/contact');
        assert.equal(await visitor.locator('strong').textContent(), 'workshop dates');
        assert.equal(await page.locator('.hero .content-copy').textContent(), edited[0].body);
        assert.equal(await page.locator('[data-canvas-writing], .visual-writing-field').count(), 0);
    });

    test('Body formatting follows edits on either side of a link, with local cancellation and one block undo', async t => {
        const {editor, input, frame, stack, live, step, ready, writes} = await start(t, [marked]);
        const initial = await stack();
        const onPage = await live.getAttribute('title') !== 'Block preview';
        const link = frame.locator('.hero .content-copy a');
        if (onPage) {
            await link.locator('strong').click();
            const typing = frame.locator('[data-canvas-text]');
            await typing.fill('Discard this change');
            await typing.press('Escape');
            assert.deepEqual(await stack(), initial);
            await link.click();
            await typing.press('Control+Home');
            await typing.pressSequentially('New ');
            await typing.press('Control+End');
            await typing.pressSequentially(' Today.');
            await select(typing, 'gift');
            await editor.getByRole('button', {name: 'Format body text in settings'}).click();
            await ready();
        } else {
            // This engine uses the external inspector for a restricted preview.
            await input.press('Control+Home');
            await input.pressSequentially('New ');
            await input.press('Control+End');
            await input.pressSequentially(' Today.');
            await ready();
            await select(input, 'gift');
        }
        const edited = await stack();
        assert.equal(edited[0].body, 'New ' + hero.body + ' Today.');
        assert.deepEqual(edited[0].body_marks, [{...marked.body_marks[0], start: 13}]);
        await input.press('Control+i');
        await ready();
        assert.equal(await frame.locator('.hero em').innerText(), 'gift');
        await step('undo');
        assert.deepEqual(await stack(), edited);
        if (onPage) {
            await step('undo');
            assert.deepEqual(await stack(), initial);
        }
        assert.deepEqual(writes(), []);
    });

    test('Body formatting keeps addresses out of find and replace and refuses a change across link boundaries', async t => {
        const copy = {type: 'content', body: 'Lake and Lake view at Lake.',
            body_marks: [{start: 9, text: 'Lake view', href: '/Lake'}]};
        const {editor, frame, step, stack, ready, writes} = await start(t, [copy]);
        const initial = await stack();
        await editor.locator('[data-canvas-layers]').press('Enter');
        await editor.locator('[data-layer-search]').fill('and Lake view');
        await editor.locator('.visual-layers [data-find-open]').press('Enter');
        const panel = editor.locator('dialog.visual-find[open]');
        const apply = panel.locator('[data-find-apply]');
        await panel.locator('[data-find-replacement]').fill('Harbour');
        assert.match(await panel.locator('[data-find-note]').innerText(), /crosses a text link/);
        assert.ok(await apply.isDisabled());
        for (const query of ['and Lake', 'view at']) {
            await panel.locator('[data-find-query]').fill(query);
            assert.match(await panel.locator('[data-find-note]').innerText(), /crosses a text link/);
            assert.ok(await apply.isDisabled());
            assert.deepEqual(await stack(), initial);
        }
        await panel.locator('[data-find-query]').fill('Lake');
        await panel.locator('[data-find-apply]:enabled').waitFor();
        assert.equal(await apply.innerText(), 'Apply 3 changes');
        await apply.press('Enter');
        await ready();
        assert.deepEqual((await stack())[0].body_marks, [{start: 12, text: 'Harbour view', href: '/Lake'}]);
        assert.equal(await frame.locator('.content-copy a').innerText(), 'Harbour view');
        await step('undo');
        assert.deepEqual(await stack(), initial);
        assert.deepEqual(writes(), []);
    });

    test('Body formatting keeps member pages free of new links and survives a change of block', async t => {
        const {page, editor, input, tools, stack, ready, writes} = await start(t, [hero, schedule]);
        await editor.locator('[data-canvas-done]').click();
        await page.locator('[name=access_visibility]').selectOption('members');
        await page.locator('[data-builder-content-link]').click();
        await ready();
        assert.ok(await tools.locator('[data-format=link]').isHidden());
        await select(input, 'Browse');
        await input.press('Control+b');
        await ready();
        await editor.locator('#visual-section').selectOption('1');
        await editor.locator('#visual-section').selectOption('0');
        assert.deepEqual((await stack())[0].body_marks, [{start: 2, text: 'Browse', bold: true}]);
        assert.equal(await tools.locator('[data-format-ranges] button').count(), 1);
        assert.deepEqual(writes(), []);
    });

    test('Body formatting highlights a long word in publish review and recovers without changing its link', async t => {
        const word = '森'.repeat(27);
        const phrase = 'Visit ' + word;
        const blocks = [
            {...hero, body: 'a'.repeat(80)},
            {...schedule, body: '🪴 ' + phrase, body_marks: [{start: 2, text: phrase, href: '/contact'}]},
            {...schedule, body: word, draft_only: true},
        ];
        const {page, editor, input, frame, ready, stack, call, writes} = await start(t, blocks, 320);
        const blocked = await call({path: base + '/releases'});
        assert.match(blocked.body, /Block 2: add spaces to very long words/);
        const publish = editor.locator('[data-canvas-publish]');
        const jump = editor.locator('[data-release-long-text]');
        await publish.press('Enter');
        assert.match(await jump.innerText(), /Review block 2 · Body text/);
        await jump.press('Enter');
        assert.equal(await input.evaluate(el => document.activeElement === el && el.value.slice(el.selectionStart, el.selectionEnd)), word);
        assert.deepEqual(writes(), []);
        await page.keyboard.insertText('the garden');
        await ready();
        assert.deepEqual((await stack())[1].body_marks, [{start: 2, text: 'Visit the garden', href: '/contact'}]);
        await input.fill('🪴 Visit the conservatory');
        await ready();
        assert.equal(await frame.locator('.content-copy a').innerText(), 'Visit the conservatory');
        assert.deepEqual((await stack())[1].body_marks, [{start: 2, text: 'Visit the conservatory', href: '/contact'}]);
        await editor.locator('[data-canvas-save]').press('Enter');
        await editor.locator('[data-canvas-save-state][data-state=saved]').waitFor();
        await publish.press('Enter');
        assert.ok(await jump.isHidden());
        await editor.locator('[data-release-website]').press('Enter');
        await page.locator('dialog.website-preview[open]').frameLocator('.wpv-viewport iframe')
            .getByRole('link', {name: 'Visit the conservatory', exact: true}).waitFor();
        assert.equal((await call({path: base})).selectedId, null);
        assert.deepEqual(writes(), [path]);
    });

    test('Body formatting survives a native metadata save without JavaScript', async t => {
        const call = fixture(t);
        await seed(call, [marked]);
        const {context, requests, unexpected} = await mount(t, call, {width: 320, js: false, nativeSave: true});
        const page = await context.newPage();
        await page.goto(origin + path);
        const before = JSON.parse(await page.locator('[data-stack-input]').inputValue());
        assert.deepEqual(before[0].body_marks, marked.body_marks);
        await page.getByLabel('Title', {exact: true}).fill('Open studio');
        await page.locator('#builder-save-button').press('Enter');
        await page.locator('#builder-page-title[value="Open studio"]').waitFor();
        await page.locator('[data-builder-stack-fallback]').waitFor();
        assert.deepEqual(JSON.parse(await page.locator('[data-stack-input]').inputValue()), before);
        const posts = requests.filter(request => request.method === 'POST');
        assert.equal(posts.length, 1);
        assert.equal(posts[0].result.status, 302);
        assert.equal(posts[0].result.headers.Location, path);
        assert.equal(posts[0].result.selectedId, null);
        assert.deepEqual(unexpected, []);
    });

    test('Body formatting protects saved words if the editing helper is unavailable', async t => {
        const call = fixture(t);
        await seed(call, [marked, schedule]);
        const {context, requests, unexpected} = await mount(t, call, {width: 768, js: true});
        const page = await context.newPage();
        await page.route('**/assets/builder-body-text.js*', route => route.abort());
        await page.goto(origin + path);
        await page.getByText('Formatting tools are offline.', {exact: false}).waitFor({state: 'attached'});
        const fields = page.locator('.studio-body-field textarea');
        assert.equal(await fields.nth(0).evaluate(el => el.readOnly), true);
        assert.equal(await fields.nth(1).evaluate(el => el.readOnly), false);
        assert.deepEqual(JSON.parse(await page.locator('[data-stack-input]').inputValue())[0].body_marks, marked.body_marks);
        assert.deepEqual(requests.filter(request => request.method === 'POST'), []);
        assert.deepEqual(unexpected, []);
    });

    test('Body formatting never leaves a blank keyboard stop after the label is erased', async t => {
        const copy = {...hero, body: 'Hello, Join us at the studio', body_marks: [
            {start: 7, text: 'Join', href: '/contact', bold: true},
            {start: 11, text: ' ', href: '/contact'},
            {start: 12, text: 'us', href: '/contact', italic: true},
        ]};
        const {input, ready, stack, frame, writes, step} = await start(t, [copy]);
        const original = await stack();
        await select(input, 'Join us');
        await input.press('Space');
        await ready();
        assert.equal((await stack())[0].body_marks, undefined);
        assert.equal(await frame.locator('.content-copy a').count(), 0);
        await step('undo');
        assert.deepEqual(await stack(), original);
        assert.deepEqual(writes(), []);
    });

    test('Body formatting follows a link beyond the first results without leaving the website preview', async t => {
        let body = '';
        const body_marks = [];
        for (let n = 1; n <= 34; n++) {
            const text = 'Session ' + n;
            body_marks.push({start: body.length, text, href: '#section-dates'});
            body += text + (n === 34 ? '.' : ', ');
        }
        const {page, editor, writes} = await start(t, [{...hero, body, body_marks}, {...schedule, anchor: 'section-dates'}], 390);
        await editor.locator('[data-canvas-publish]').press('Enter');
        await editor.locator('[data-release-website]').press('Enter');
        const viewer = page.locator('dialog.website-preview[open]');
        await viewer.getByRole('button', {name: 'Page links'}).press('Enter');
        const chooser = viewer.getByRole('dialog', {name: 'Links on this page'});
        const more = chooser.getByRole('button', {name: 'Show more links'});
        await more.waitFor();
        assert.equal(await chooser.locator('li').count(), 30);
        await more.press('Enter');
        assert.ok(await chooser.locator('li').nth(30).locator('button:focus').isVisible());
        assert.ok(await more.isHidden());
        await chooser.getByRole('button', {name: /Session 34/}).press('Enter');
        const site = viewer.frameLocator('.wpv-viewport iframe');
        await site.locator('#section-dates:focus').waitFor();
        await viewer.locator('[data-website-back]').press('Enter');
        await site.locator('main:focus').waitFor();
        assert.deepEqual(writes(), []);
    });

    test('Body formatting locates a linked phrase in a long field and protects a full set of styles', async t => {
        const lead = 'A new studio session.\n'.repeat(30);
        const body = lead + 'x '.repeat(64) + 'finish';
        const marks = Array.from({length: 64}, (_, index) =>
            ({start: lead.length + 2 * index, text: 'x', bold: true, href: '/contact'}));
        const {input, tools, stack, ready, writes} = await start(t, [{...hero, body, body_marks: marks}], 768);
        const initial = await stack();
        await tools.locator('summary').press('Enter');
        await tools.locator('[data-format-ranges] button').last().press('Enter');
        assert.ok(await input.evaluate(el => document.activeElement === el && el.scrollTop > 0));
        assert.equal(await input.evaluate(el => el.selectionStart), marks.at(-1).start);
        await select(input, 'finish');
        await tools.getByRole('button', {name: 'Italic', exact: true}).press('Enter');
        // A delayed native selection event must not erase the rejected-action explanation.
        await input.dispatchEvent('selectionchange');
        assert.match(await tools.locator('[data-format-note]').innerText(), /Use up to 64/);
        assert.match(await tools.locator('[data-format-note]').getAttribute('title'), /Use up to 64/);
        assert.deepEqual(await stack(), initial);
        assert.ok(await tools.getByRole('button', {name: 'Clear formatting and links'}).isDisabled());
        await select(input, lead.trim().split('\n')[0]);
        await input.dispatchEvent('selectionchange');
        assert.doesNotMatch(await tools.locator('[data-format-note]').innerText(), /Use up to 64/);
        await input.press('Control+b');
        await ready();
        assert.deepEqual(await stack(), initial);
        assert.deepEqual(writes(), []);
    });

    for (const [width, js] of [[320, false], [390, true], [1440, true]]) {
        test('Builder overview checks saved links and returns to the reviewed source at ' + width, async t => {
            const call = fixture(t);
            const copy = {...hero, button: {label: 'Reach us', url: '/contact'}, body_marks: [
                {start: 2, text: 'Browse', href: '/contact'},
                {start: 9, text: 'workshop', bold: true, href: '/retired'},
                {start: 17, text: ' dates', href: '/retired'},
            ]};
            await seed(call, [{...schedule, draft_only: true}, copy]);
            const {context, requests, unexpected} = await mount(t, call, {width, js, dark: width < 500});
            const page = await context.newPage();
            page.setDefaultTimeout(8500);
            await page.goto(origin + base);
            await page.getByRole('link', {name: 'Review links', exact: true}).press('Enter');
            const redirects = page.getByLabel('Proposed redirects (optional)');
            await redirects.fill('/old-studio -> /contact');
            const results = page.getByRole('region', {name: 'Review results'});
            const check = async name => {
                const [response] = await Promise.all([
                    page.waitForResponse(res => res.url() === origin + base && res.request().method() === 'POST'),
                    page.waitForEvent('domcontentloaded'),
                    page.getByRole('button', {name, exact: true}).press('Enter'),
                ]);
                assert.equal(response.status(), 200);
                assert.match(response.headers()['cache-control'], /private, no-store/);
                await results.waitFor();
                assert.equal(new URL(page.url()).hash, '#link-review-results');
                assert.equal(await redirects.inputValue(), '/old-studio -> /contact');
                assert.match(await results.innerText(), /\/old-studio/);
            };
            await check('Check links');
            const issue = results.getByRole('listitem').filter({hasText: '/retired'});
            assert.match(await issue.innerText(), /workshop dates/);
            const plain = issue.getByRole('link', {name: 'Edit page Works on paper'});
            assert.equal(await plain.getAttribute('href'), path);
            const link = issue.getByRole('link', {name: 'Edit block 2 Works on paper'});
            const url = await link.getAttribute('href');
            assert.match(url, /\/pages\/1#design-2-link-\d+-words-2$/);
            assert.equal(await link.getAttribute('rel'), 'noopener noreferrer');
            if (width < 500) await page.evaluate(() => { document.documentElement.style.fontSize = '200%'; });
            for (const control of [plain, link, results.getByRole('button', {name: 'Check again'})]) {
                const box = await control.boundingBox();
                assert.ok(box.x >= 0 && box.x + box.width <= width + 1 && box.height >= 44);
                const layout = await control.evaluate(el => {
                    const text = el.firstChild;
                    const range = document.createRange();
                    const split = Array.from(text.textContent.matchAll(/[A-Za-z]+/g)).some(match => {
                        range.setStart(text, match.index);
                        range.setEnd(text, match.index + match[0].length);
                        return range.getClientRects().length > 1;
                    });
                    return {split, lines: (el.clientHeight - parseFloat(getComputedStyle(el).paddingBlockStart)
                        - parseFloat(getComputedStyle(el).paddingBlockEnd)) / parseFloat(getComputedStyle(el).lineHeight)};
                });
                assert.equal(layout.split, false, 'Whole words in review actions at enlarged text');
                assert.ok(layout.lines <= 2.2, 'Expected at most two lines for the action label');
            }
            if (!js) {
                await check('Check again');
                await plain.press('Enter');
                await page.waitForURL(origin + path);
                assert.ok(await page.locator('#builder-editor-form').isVisible());
            } else {
                const opened = context.waitForEvent('page');
                await link.press('Enter');
                const edit = await opened;
                edit.setDefaultTimeout(8500);
                const editor = edit.locator('dialog.visual-editor[open]');
                await editor.locator('[data-canvas-preview][aria-busy=false] iframe:visible').waitFor();
                assert.ok(await edit.evaluate(() => window.opener === null));
                const field = editor.getByRole('textbox', {name: 'Body text', exact: true});
                assert.equal(await field.evaluate(el => document.activeElement === el && el.value.slice(el.selectionStart, el.selectionEnd)),
                    'workshop dates');
                await field.press('Control+k');
                const panel = edit.getByRole('dialog', {name: 'Link selected text'});
                await panel.locator('[data-link-kind=page]').press('Enter');
                await panel.getByRole('searchbox').fill('/contact');
                await panel.getByRole('radio').check();
                await panel.getByRole('button', {name: 'Apply link'}).press('Enter');
                const saved = JSON.parse(await edit.locator('[data-stack-input]').inputValue())[1];
                assert.deepEqual(saved.button, copy.button);
                assert.deepEqual(saved.body_marks, copy.body_marks.map(mark => ({...mark, href: '/contact'})));
                await editor.locator('[data-canvas-save]').press('Enter');
                await editor.locator('[data-canvas-save-state][data-state=saved]').waitFor();
                await edit.close();
                await page.bringToFront();
                await check('Check again');
                assert.equal(await issue.count(), 0);
                const stale = await context.newPage();
                await stale.goto(origin + url);
                await stale.locator('[data-canvas-error]:visible').waitFor();
                assert.equal(await stale.locator('.visual-editor[open]').count(), 0);
            }
            assert.deepEqual(requests.filter(r => r.method === 'POST' && r.path !== base + '/canvas').map(r => r.path),
                js ? [base, path, base] : [base, base]);
            assert.deepEqual(unexpected, []);
        });
    }

    test('Builder overview checks saved links with long destinations and directs changes to the right button', async t => {
        const call = fixture(t);
        const destination = '/events-' + 'w'.repeat(74);
        const button = {label: 'Workshop calendar', url: destination};
        await seed(call, [{...schedule, draft_only: true}, {...hero, button}]);
        const {context, requests, unexpected} = await mount(t, call, {width: 320, js: true, dark: true});
        const page = await context.newPage();
        page.setDefaultTimeout(8000);
        await page.goto(origin + base + '#link-review');
        await page.getByRole('button', {name: 'Check links', exact: true}).press('Enter');
        const results = page.getByRole('region', {name: 'Review results'});
        await results.waitFor();
        const issue = results.getByRole('listitem').filter({hasText: destination});
        const link = issue.getByRole('link', {name: 'Edit block 2 Works on paper'});
        assert.match(await link.getAttribute('href'), /\/pages\/1#design-2-link-\d+$/);
        const id = (await link.getAttribute('aria-describedby')).split(' ')[0];
        assert.match(await issue.locator('#' + id).textContent(), /Workshop calendar/);
        for (const [width, scale] of [[320, 2], [768, 2], [1440, 1]]) {
            await page.setViewportSize({width, height: 900});
            await page.evaluate(size => { document.documentElement.style.fontSize = size * 100 + '%'; }, scale);
            assert.ok(await issue.evaluate(el => el.scrollWidth <= el.clientWidth + 1));
            assert.ok(await results.evaluate(el => el.scrollWidth <= el.clientWidth + 1));
        }
        const opened = context.waitForEvent('page');
        await link.press('Enter');
        const edit = await opened;
        edit.setDefaultTimeout(8500);
        const editor = edit.locator('dialog.visual-editor[open]');
        await editor.locator('[data-canvas-preview][aria-busy=false] iframe:visible').waitFor();
        assert.ok(await editor.locator('[data-edit-link]').evaluate(el => el === document.activeElement));
        await edit.keyboard.press('Enter');
        const panel = edit.getByRole('dialog', {name: 'Button destination'});
        await panel.locator('[data-link-kind=page]').press('Enter');
        await panel.getByRole('searchbox').fill('/contact');
        await panel.getByRole('radio').check();
        await panel.getByRole('button', {name: 'Apply link'}).press('Enter');
        const stack = JSON.parse(await edit.locator('[data-stack-input]').inputValue());
        assert.equal(stack[0].draft_only, true);
        assert.deepEqual(stack[1].button, {...button, url: '/contact'});
        // Changing the control alone cannot edit the saved draft or publish.
        assert.deepEqual(requests.filter(r => r.method === 'POST' && r.path !== base + '/canvas').map(r => r.path), [base]);
        assert.deepEqual(unexpected, []);
    });

    test('Body formatting opens the reviewed phrase and repairs it without touching the button in the same block', async t => {
        const call = fixture(t);
        const copy = {...hero, button: {label: 'Reach us', url: '/contact'}, body_marks: [
            {start: 2, text: 'Browse', href: '/contact'},
            {start: 9, text: 'workshop', bold: true, href: '/retired'},
            {start: 17, text: ' dates', href: '/retired'},
        ]};
        await seed(call, [{...schedule, draft_only: true}, copy]);
        const {context, requests, unexpected} = await mount(t, call, {width: 320, js: true, dark: true});
        const page = await context.newPage();
        await page.goto(origin + base + '/releases#saved-link-checks');
        const issue = page.locator('.release-link-group').filter({hasText: '/retired'});
        assert.match(await issue.innerText(), /workshop dates/);
        const repair = issue.getByRole('link', {name: /Edit block 2/});
        const url = await repair.getAttribute('href');
        assert.match(url, /#design-2-link-\d+-words-2$/);
        const tab = context.waitForEvent('page');
        await repair.press('Enter');
        const edit = await tab;
        edit.setDefaultTimeout(8500);
        const editor = edit.locator('dialog.visual-editor[open]');
        await editor.locator('[data-canvas-preview][aria-busy=false] iframe:visible').waitFor();
        const input = editor.getByRole('textbox', {name: 'Body text', exact: true});
        assert.equal(await input.evaluate(el => document.activeElement === el && el.value.slice(el.selectionStart, el.selectionEnd)),
            'workshop dates');
        await input.press('Control+k');
        const panel = edit.getByRole('dialog', {name: 'Link selected text'});
        await panel.locator('[data-link-kind=page]').press('Enter');
        await panel.getByRole('searchbox').fill('/contact');
        await panel.getByRole('radio').check();
        await panel.getByRole('button', {name: 'Apply link'}).press('Enter');
        const updated = JSON.parse(await edit.locator('[data-stack-input]').inputValue())[1];
        assert.deepEqual(updated.button, copy.button);
        assert.deepEqual(updated.body_marks, copy.body_marks.map(mark => ({...mark, href: '/contact'})));
        await editor.locator('[data-canvas-save]').press('Enter');
        await editor.locator('[data-canvas-save-state][data-state=saved]').waitFor();
        const stale = await context.newPage();
        await stale.goto(origin + url);
        await stale.locator('[data-canvas-error]:visible').waitFor();
        assert.equal(await stale.locator('.visual-editor[open]').count(), 0);
        await page.reload();
        assert.equal(await issue.count(), 0);
        assert.deepEqual(requests.filter(r => r.method === 'POST' && r.path !== base + '/canvas').map(r => r.path), [path]);
        assert.deepEqual(unexpected, []);
    });

    test('Body formatting rejects invalid destinations and unauthorized preview requests without writes', async t => {
        const call = fixture(t);
        await seed(call, [marked]);
        const initial = await call({path});
        for (const [status, href, extra] of [[422, 'javascript:alert(1)', {}], [422, '//other.test/', {}],
            [404, '/', {control: 'hold'}], [200, '/', {control: 'unhold'}], [403, '/', {control: 'revoke_role'}]]) {
            const form = {_csrf: 'authoring-release-token', page_id: '1', title: 'Studio', accent_color: '#184736',
                block_stack_json: JSON.stringify([{...hero, body_marks: [{...marked.body_marks[0], href}]}])};
            const result = await call({path: base + '/canvas', method: 'POST', form, ...extra});
            assert.equal(result.status, status);
            const data = JSON.parse(result.body);
            assert.equal('html' in data, status === 200);
            if (status === 422) assert.match(data.message, /words and links in block 1/);
            if (status === 200) assert.match(data.html, /<a href="\/"><strong>workshop dates<\/strong><\/a>/);
            for (const key of ['pages', 'audits', 'releaseCount', 'selectedId']) assert.deepEqual(result[key], initial[key]);
        }
    });
}
