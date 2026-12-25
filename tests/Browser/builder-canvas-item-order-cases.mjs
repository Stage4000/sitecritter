import assert from 'node:assert/strict';
import {registerListEditorCases} from './builder-canvas-list-cases.mjs';

export function registerItemOrderCases({test, open, samples, origin, publicOrigin, base}) {
    registerListEditorCases({test, open, samples, origin, publicOrigin, base});
    const groups = [
        {question: 'When is check-in?', answer: 'At noon for early arrivals.'},
        {value: '6', label: 'Harbour suites'},
        {heading: 'Suite', body: 'Sea views.', button: {label: 'See the suite', url: 'https://inn.example/suite'}},
        {heading: 'Choose dates', body: 'Check our calendar.'},
        {quote: 'The perfect weekend.', name: 'Sample guest', role: 'Hiker'},
        {heading: 'Weekend', price: '$120', features: ['Lake tour']},
    ];
    const blocks = samples.map(([type, key, , item], i) => ({type, [key]: [item, groups[i]]}));
    const questions = Array.from({length: 8}, (_, i) => ({question: 'Question ' + (i + 1), answer: 'Answer ' + (i + 1)}));
    const faq = {type: 'faq', heading: 'Before you visit', entries: questions};
    const focused = locator => locator.evaluate(el => el === document.activeElement);

    async function arrange(tools, name) {
        const {page, editor} = tools;
        const trigger = editor.getByRole('button', {name: 'Arrange ' + name + 's', exact: true});
        await trigger.press('Enter');
        const panel = page.getByRole('dialog', {name: 'Arrange ' + name + 's'});
        const control = key => panel.locator('[data-order-' + key + ']');
        const list = control('list');
        const row = i => list.locator('li button').nth(i);
        const viewport = panel.locator('[data-organize-frame]');
        const frame = viewport.frameLocator('iframe');
        const verified = () => panel.locator('[data-organize-frame][aria-busy=false] iframe').waitFor({state: 'attached'});
        const active = () => list.locator('button[aria-pressed=true] strong').textContent();
        await verified();
        return {trigger, panel, control, list, row, frame, verified, active, viewport};
    }

    test('Arrange items keeps nested settings and duplicate headings across all six item types through checked release', async t => {
        const tools = await open(t, blocks);
        const {page, editor, stack, ready, writes} = tools;
        const expected = await stack();
        for (const [index, [, key, name]] of samples.entries()) {
            await tools.select(index);
            const {panel, row, control, verified, viewport, frame} = await arrange(tools, name);
            assert.ok(await focused(row(0)));
            assert.ok(await control('apply').isDisabled());
            assert.equal(await viewport.locator('iframe').getAttribute('sandbox'), 'allow-same-origin');
            assert.equal(await frame.locator('script,form,a[href]').count(), 0);
            assert.equal(await frame.locator('[data-order-picked]').count(), 1);
            if (name === 'card') await row(0).locator('canvas').waitFor();
            await row(0).press('Alt+End');
            assert.ok(await focused(row(1)));
            assert.ok(await control('apply').isDisabled(), 'Wait for this order to render');
            await verified();
            assert.deepEqual(await stack(), expected);
            await control('apply').press('Enter');
            await ready();
            assert.equal(await panel.count(), 0);
            expected[index][key].reverse();
            assert.deepEqual(await stack(), expected);
            const picker = editor.getByRole('combobox', {name: 'Edit ' + name, exact: true});
            assert.equal(await picker.inputValue(), '1');
            assert.ok(await focused(picker));
            const active = editor.frameLocator('[data-canvas-preview] iframe').locator('[data-canvas-item]');
            assert.ok(await active.evaluate(el =>
                el.matches('[data-canvas-entry="1"]') || !!el.querySelector('[data-canvas-entry="1"]')), name);
        }
        assert.deepEqual(writes(), []);
        await tools.press('Save draft');
        await editor.locator('[data-canvas-save-state][data-state=saved]').waitFor();
        assert.deepEqual(writes().map(r => r.result.status), [200]);
        await page.reload();
        await ready();
        assert.deepEqual(await stack(), expected);
        await page.goto(origin + base + '/releases');
        await page.getByRole('checkbox', {name: 'I approve selecting this reviewed release.'}).check();
        await page.getByRole('button', {name: 'Publish checked release'}).click();
        await page.getByRole('status').waitFor();
        await page.goto(publicOrigin + '/');
        assert.deepEqual(await page.locator('.builder-cards .builder-entry-action').evaluateAll(links =>
            links.map(link => link.getAttribute('href'))), ['https://inn.example/suite', 'https://inn.example/studio']);
        assert.deepEqual(await page.locator('.builder-price-features li').allTextContents(), ['Lake tour', 'Breakfast', 'Parking']);
        assert.equal(await page.locator('[data-canvas-entry],[data-arrange-entry],[data-order-picked]').count(), 0);
    });

    test('Arrange items keeps partial entries, stages several moves and applies one undoable edit', async t => {
        const incomplete = {question: 'Is there a shuttle?', answer: ''};
        const tools = await open(t, [{...faq, entries: [questions[0], incomplete, ...questions.slice(1, 5)]}]);
        const {editor, ready, page, stack, writes, requests} = tools;
        const before = await stack();
        const {panel, frame, verified, active, row, control, list} = await arrange(tools, 'question');
        const reads = requests.length;
        assert.equal(await list.locator('[data-missing] strong').textContent(), incomplete.question);
        await row(0).press('ArrowDown');
        assert.equal(await active(), incomplete.question);
        assert.equal(await frame.locator('[data-order-picked]').count(), 0);
        await frame.getByText('Question 4', {exact: true}).click();
        assert.equal(await active(), 'Question 4');
        assert.deepEqual(await frame.locator('.builder-faq-entries details[open] summary').allTextContents(), ['Question 4']);
        assert.equal(requests.length, reads);
        await control('move="Home"').press('Enter');
        await control('move="ArrowDown"').press('Enter');
        await page.keyboard.press('Control+z');
        assert.equal(await row(0).locator('strong').textContent(), 'Question 4');
        await control('reset').press('Enter');
        assert.ok(await control('apply').isDisabled());
        await control('undo').press('Enter');
        await control('move="ArrowDown"').press('Enter');
        await verified();
        assert.deepEqual(await stack(), before);
        await control('apply').press('Enter');
        await ready();
        assert.equal(await panel.count(), 0);
        const after = await stack();
        assert.deepEqual(after[0].entries, [0, 4, 1, 2, 3, 5].map(i => before[0].entries[i]));
        await editor.locator('[data-canvas-undo]').press('Enter');
        await ready();
        assert.deepEqual(await stack(), before);
        assert.ok(await editor.locator('[data-canvas-undo]').isDisabled());
        await editor.locator('[data-canvas-redo]').press('Enter');
        await ready();
        assert.deepEqual(await stack(), after);
        assert.deepEqual(writes(), []);
    });

    test('Arrange items drags in both directions, cancels with Escape and drops outside safely', async t => {
        const tools = await open(t, [faq]);
        const {page, stack, writes} = tools;
        const original = await stack();
        const {panel, trigger, row, list, control, verified} = await arrange(tools, 'question');
        async function drag(from, to) {
            const grip = await row(from).locator('[data-grip]').boundingBox();
            const end = await row(to).boundingBox();
            await page.mouse.move(grip.x + 16, grip.y + 20);
            await page.mouse.down();
            await page.mouse.move(grip.x + 16, end.y + (from < to ? end.height - 8 : 8), {steps: 6});
            assert.equal(await list.locator('[data-drop]').getAttribute('data-editor-entry'), String(to));
        }
        await drag(1, 4);
        await page.keyboard.press('Escape');
        await page.mouse.up();
        assert.ok(await panel.isVisible());
        assert.ok(await control('apply').isDisabled());
        assert.equal(await list.locator('[data-lifted],[data-drop]').count(), 0);
        await drag(2, 0);
        await page.mouse.move(5, 5);
        await page.mouse.up();
        assert.ok(await control('undo').isDisabled());
        await drag(1, 4);
        await page.mouse.up();
        assert.equal(await row(4).locator('strong').textContent(), 'Question 2');
        await drag(4, 2);
        await page.mouse.up();
        await verified();
        assert.equal(await row(2).locator('strong').textContent(), 'Question 2');
        await page.keyboard.press('Control+s');
        await page.keyboard.press('Escape');
        await panel.waitFor({state: 'detached'});
        assert.ok(await focused(trigger));
        assert.deepEqual(await stack(), original);
        assert.deepEqual(writes(), []);
    });

    test('Arrange items scrolls from the grip on a touch screen and previews the selected question', async t => {
        const tools = await open(t, [faq], 320, true);
        const {page, editor, stack, ready, writes} = tools;
        await page.setViewportSize({width: 320, height: 667});
        const {panel, row, list, control, verified, frame} = await arrange(tools, 'question');
        const cdp = await page.context().newCDPSession(page);
        const grip = await row(0).locator('[data-grip]').boundingBox();
        const box = await list.boundingBox();
        const touch = (type, y) => cdp.send('Input.dispatchTouchEvent', {type, touchPoints: y ? [{x: grip.x + 16, y}] : []});
        await touch('touchStart', grip.y + 15);
        await touch('touchMove', box.y + box.height - 10);
        await list.locator('li[data-drop=after]').last().waitFor();
        await list.locator('li[data-editor-entry="7"][data-drop=after]').waitFor();
        await touch('touchEnd');
        await verified();
        assert.equal(await row(7).locator('strong').textContent(), 'Question 1');
        await panel.locator('[data-organize-view]').tap();
        await panel.locator('[data-organize-size="390"]').tap();
        assert.equal(await frame.locator('[data-order-picked] summary').textContent(), 'Question 1');
        assert.ok(await frame.locator('[data-order-picked]').evaluate(el => el.open && el.getBoundingClientRect().top < el.ownerDocument.defaultView.innerHeight));
        await panel.locator('[data-organize-view]').tap();
        await control('apply').tap();
        await ready();
        assert.deepEqual((await stack())[0].entries, [...questions.slice(1), questions[0]]);
        assert.equal(await editor.getByRole('combobox', {name: 'Edit question'}).inputValue(), '7');
        assert.deepEqual(writes(), []);
    });

    test('Arrange items retries a failed preview and refuses a stale proposal at Apply', async t => {
        const tools = await open(t, [faq], 768);
        const {page, stack, writes} = tools;
        const before = await stack();
        const {row, control, verified} = await arrange(tools, 'question');
        await page.route('**/builder/canvas', r => r.fulfill({status: 503, body: '{}'}), {times: 1});
        await row(0).press('Alt+ArrowDown');
        await control('retry').waitFor();
        assert.ok(await control('apply').isDisabled());
        await control('retry').press('Enter');
        await verified();
        assert.ok(await control('apply').isEnabled());
        await page.locator('input[name=access_revision]').evaluate(el => { el.value = '987'; });
        await control('apply').press('Enter');
        assert.ok(await control('apply').isDisabled());
        assert.match(await control('note').textContent(), /page changed/);
        await control('close').press('Enter');
        assert.deepEqual(await stack(), before);
        assert.deepEqual(writes(), []);
    });

    test('Arrange items fits a narrow inspector, landscape, dark mode, forced colors and enlarged text', async t => {
        const tools = await open(t, [{...faq, entries: [
            {question: 'A'.repeat(140), answer: 'B'.repeat(500)}, ...questions.slice(1),
        ]}], 320);
        const {page, stack, writes} = tools;
        const before = await stack();
        const {panel, viewport} = await arrange(tools, 'question');
        const toggle = panel.locator('[data-organize-view]');
        const failures = [];
        async function check(width, height, scale, view) {
            const issues = await panel.evaluate(el => {
                const nodes = [el, ...el.querySelectorAll('header, section, footer, button, ol, li, h2, .organize-actions, .item-moves, .organize-devices')];
                return nodes.filter(node => node.getClientRects().length && (
                    node.scrollWidth > node.clientWidth + 1 || (node.matches('button') && (node.offsetWidth < 44 || node.offsetHeight < 44))
                )).map(node => [node.className || node.tagName, node.scrollWidth, node.clientWidth, node.textContent.slice(0, 15)]);
            });
            if (issues.length) failures.push({width, height, scale, view, issues});
        }
        for (const [width, height, scale] of [[320, 568, 1], [390, 844, 1], [568, 320, 1],
            [768, 920, 1], [1024, 540, 1], [1440, 950, 1], [736, 520, 2], [320, 640, 2]]) {
            await page.setViewportSize({width, height});
            await page.emulateMedia({forcedColors: scale === 2 ? 'active' : 'none'});
            await page.evaluate(n => { document.documentElement.style.fontSize = n * 100 + '%'; }, scale);
            await check(width, height, scale, 'list');
            assert.ok(await panel.locator('[data-order-list]').evaluate(el =>
                el.querySelector('li').offsetHeight <= el.clientHeight), 'A long entry must fit in the scroll area');
            if (await toggle.isVisible()) await toggle.press('Enter');
            await viewport.locator('iframe').waitFor();
            assert.ok(await viewport.evaluate(el => el.clientHeight > 90));
            await check(width, height, scale, 'preview');
            if (await toggle.isVisible()) await toggle.press('Enter');
        }
        assert.deepEqual(failures, []);
        await page.keyboard.press('Escape');
        assert.deepEqual(await stack(), before);
        assert.deepEqual(writes(), []);
    });

    test('Arrange items keeps draft-only blocks private and ignores a superseded proposal', async t => {
        const tools = await open(t, [{type: 'content', heading: 'Getting here', body: 'Take the ferry.'}, {...faq, draft_only: true}]);
        const {page, select, ready, stack, writes} = tools;
        await select(1);
        const {row, panel, frame, control, verified} = await arrange(tools, 'question');
        assert.equal(await frame.getByText(questions[0].question).count(), 0);
        assert.match(await panel.locator('[data-organize-empty]').textContent(), /draft only/);
        let resume;
        const hold = new Promise(resolve => { resume = resolve; });
        await page.route('**/builder/canvas', async route => {
            await hold;
            await route.fulfill({status: 503, body: '{}'});
        }, {times: 1});
        try {
            const pending = page.waitForRequest('**/builder/canvas');
            await row(0).press('Alt+End');
            await pending;
            await row(7).press('Alt+ArrowUp');
            await verified();
        } finally {
            resume();
        }
        await control('apply').press('Enter');
        await ready();
        const draft = (await stack())[1];
        assert.equal(draft.draft_only, true);
        assert.deepEqual(draft.entries[6], questions[0]);
        assert.deepEqual(writes(), []);
    });
}
