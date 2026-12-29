import assert from 'node:assert/strict';

export function registerListEditorCases({test, open, samples, origin, publicOrigin, base}) {
    async function start(tools) {
        await tools.press('Edit as a list');
        const panel = tools.page.locator('.item-list-editor[open]');
        const action = key => panel.locator('[data-list-' + key + ']');
        const frame = panel.frameLocator('[data-organize-frame] iframe');
        const field = (i, key) => panel.locator('fieldset').nth(i).locator('[data-field="' + key + '"]');
        const verified = () => panel.locator('[data-organize-frame][aria-busy=false] iframe:visible').waitFor();
        const paste = async (value, mode = 'append') => {
            await action('paste').press('Enter');
            await panel.locator('#edit-list-mode').selectOption(mode);
            await panel.locator('#edit-list-source').fill(value);
            await action('insert').press('Enter');
        };
        await panel.waitFor();
        return {panel, action, field, frame, paste, verified};
    }

    test('List editor updates six kinds of content without replacing linked settings through checked release', async t => {
        const updates = [
            {question: 'Where is reception?', answer: 'Inside the courtyard.'},
            {value: '24', label: 'Sunny balconies'},
            {heading: 'Cedar studio', body: 'Garden access and a private terrace.'},
            {heading: 'Reserve your dates', body: 'Send a request to the host.'},
            {quote: 'Our favourite stop on the coast.', name: 'Jules'},
            {heading: 'Garden suite', price: '$145'},
        ];
        const tools = await open(t, samples.map(([type, key, , item]) => ({type, [key]: [item]})));
        const {page, editor, ready, stack, writes} = tools;
        const expected = await stack();
        for (const [i, [, key, name]] of samples.entries()) {
            await tools.select(i);
            const {panel, action, frame, paste, verified} = await start(tools);
            assert.equal(await panel.getAttribute('aria-labelledby'), 'edit-list-title');
            assert.ok(await action('apply').isDisabled());
            await paste(Object.values(updates[i]).join('\t') + '\r\n', 'update');
            await verified();
            assert.equal(await frame.locator('script,form,a[href]').count(), 0);
            assert.equal(await frame.locator('[data-list-active]').count(), 1, name);
            assert.ok((await frame.locator('[data-list-active]').innerText()).includes(Object.values(updates[i])[0]), name);
            assert.deepEqual(await stack(), expected);
            await action('apply').press('Enter');
            await ready();
            assert.equal(await panel.count(), 0);
            Object.assign(expected[i][key][0], updates[i]);
            assert.deepEqual(await stack(), expected, name);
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
        await page.getByRole('button', {name: 'Publish checked release'}).press('Enter');
        await page.getByRole('status').waitFor();
        await page.goto(publicOrigin + '/');
        const text = await page.locator('main').textContent();
        for (const pair of updates) for (const value of Object.values(pair)) assert.ok(text.includes(value), value);
        assert.equal(await page.locator('.builder-cards .builder-entry-action').getAttribute('href'), 'https://inn.example/studio');
        assert.equal(await page.locator('.builder-cards img').getAttribute('alt'), 'A room with a balcony');
        assert.deepEqual(await page.locator('.builder-price-features li').allTextContents(), ['Breakfast', 'Parking']);
        assert.equal(await page.locator('[data-list-active], [data-list-rows], [data-canvas-entry]').count(), 0);
    });

    test('List editor accepts complete spreadsheet rows as one undoable edit and never truncates a failed paste', async t => {
        const tools = await open(t, [{type: 'faq', entries: [samples[0][3], {question: 'Travel?', answer: 'By train.'}]}]);
        const {page, editor, requests, writes, ready, stack} = tools;
        const before = await stack();
        const {panel, action, field, paste, frame, verified} = await start(tools);
        await verified();
        const reads = requests.length;
        const source = panel.locator('#edit-list-source');
        await action('paste').press('Enter');
        for (const [text, message] of [
            ['  ', /Paste two columns/],
            ['Arrival | Monday\nMissing answer', /Line 2/],
            ['Empty?\t \nOther?\tYes', /Line 1.*answer/],
            ['A\tB\tC', /two columns/],
            ['When? | ' + 'X'.repeat(1801), /1800 characters/],
            [Array(7).fill('More?\tYes').join('\n'), /room for 6 rows/],
        ]) {
            await source.fill(text);
            await action('insert').press('Enter');
            assert.match(await panel.getByRole('alert').textContent(), message);
            assert.equal(await source.inputValue(), text);
            assert.ok(await source.evaluate(el => el === document.activeElement));
            assert.ok(await action('apply').isHidden());
            assert.equal(await panel.locator('fieldset').count(), 2);
            assert.equal(requests.length, reads);
        }
        await source.press('Escape');
        await panel.getByRole('button', {name: 'Discard paste'}).press('Enter');
        assert.ok(await action('paste').evaluate(el => el === document.activeElement));
        await paste('When can I arrive? | From noon.');
        await verified();
        assert.equal(await field(2, 'question').inputValue(), 'When can I arrive?');
        await panel.getByRole('button', {name: 'Remove question 3'}).press('Enter');
        assert.ok(await action('apply').isDisabled());
        await paste('Parking?\tBeside the café.\r\nPets?\tUse the gate | Ask at reception.\r\n');
        await field(0, 'answer').fill('From 4 pm.');
        await verified();
        assert.match(await panel.locator('[data-previous]:visible').first().innerText(), /From 3 pm\./);
        assert.match(await frame.locator('[data-list-active]').innerText(), /From 4 pm/);
        assert.equal(await field(1, 'question').inputValue(), 'Travel?');
        assert.deepEqual(await stack(), before);
        await action('apply').press('Enter');
        await ready();
        const after = await stack();
        assert.deepEqual(after[0].entries, [
            {question: 'When is check-in?', answer: 'From 4 pm.'}, before[0].entries[1],
            {question: 'Parking?', answer: 'Beside the café.'},
            {question: 'Pets?', answer: 'Use the gate | Ask at reception.'},
        ]);
        await editor.locator('[data-canvas-undo]').press('Enter');
        assert.deepEqual(await stack(), before);
        await editor.locator('[data-canvas-redo]').press('Enter');
        assert.deepEqual(await stack(), after);
        assert.deepEqual(writes(), []);
        assert.equal(page.url().includes('/pages/1'), true);
    });

    test('List editor protects unapplied work on exit, paste and reload without making a draft write', async t => {
        const tools = await open(t, [{type: 'faq', entries: [samples[0][3]]}], 320, true);
        const {page, stack, writes} = tools;
        const before = await stack();
        const {panel, action, field, verified} = await start(tools);
        const source = panel.locator('#edit-list-source');
        const canLeave = () => page.evaluate(() => window.dispatchEvent(new Event('beforeunload', {cancelable: true})));
        const focused = node => node.evaluate(el => document.activeElement === el);
        const view = panel.locator('[data-organize-view]');
        await view.press('Enter');
        await verified();
        await view.press('Enter');
        assert.ok(await canLeave());
        await action('paste').press('Enter');
        await source.fill('Breakfast? | Until eleven.');
        assert.equal(await canLeave(), false, 'a pending paste is not in the draft');
        await source.press('Control+s');
        assert.ok(await focused(action('insert')));
        await page.keyboard.press('Escape');
        assert.ok(await focused(action('keep')));
        assert.equal(await action('leave').getAttribute('aria-labelledby'), 'edit-list-discard-title');
        await action('keep').press('Enter');
        assert.equal(await source.inputValue(), 'Breakfast? | Until eleven.');
        await action('insert').press('Enter');
        await view.press('Enter');
        await verified();
        await view.press('Enter');
        assert.equal(await canLeave(), false);
        await field(1, 'answer').press('Meta+s');
        assert.ok(await focused(action('apply')));
        await page.keyboard.press('Escape');
        assert.ok(await focused(action('keep')));
        await page.keyboard.press('Escape');
        assert.ok(await action('leave').isHidden());
        assert.equal(await field(1, 'answer').inputValue(), 'Until eleven.');
        await field(1, 'answer').fill('');
        assert.ok(await action('apply').isDisabled());
        await action('close').press('Enter');
        assert.ok(await focused(action('keep')));
        await action('discard').press('Enter');
        await panel.waitFor({state: 'detached'});
        assert.ok(await canLeave());
        assert.deepEqual(await stack(), before);
        assert.deepEqual(writes(), []);
    });

    test('List editor targets middle rows and can undo a paste or reset before applying one page edit', async t => {
        const plans = [{heading: 'Room', price: '$65'}, samples[5][3], {heading: 'Suite', price: '$130'}];
        const tools = await open(t, [{type: 'pricing', plans}]);
        const {page, stack, writes, editor, ready} = tools;
        const before = await stack();
        const {panel, action, field, verified} = await start(tools);
        await field(0, 'price').fill('$72');
        await field(1, 'price').fill('$84');
        await verified();
        await action('paste').press('Enter');
        const source = panel.locator('#edit-list-source');
        const mode = panel.getByLabel('Start at');
        assert.deepEqual(await mode.locator('option').allTextContents(),
            ['End of list', 'Row 1', 'Row 2', 'Row 3']);
        await mode.selectOption({label: 'Row 3'});
        const text = 'Garden suite | $125\nStudio | $140\nLoft | $175';
        await source.fill(text + '\nDouble | $250\nFamily | $260');
        await action('insert').press('Enter');
        assert.match(await panel.getByRole('alert').textContent(), /room for 4 rows/);
        assert.equal(await field(1, 'price').inputValue(), '$84');
        await source.fill(text);
        assert.equal(await source.getAttribute('aria-invalid'), null);
        assert.match(await action('effect').textContent(), /Update row 3.*Add 2 rows/);
        await mode.selectOption({label: 'Row 2'});
        assert.match(await action('effect').textContent(), /Update rows 2–3.*Add 1 row/);
        await action('insert').press('Enter');
        await verified();
        assert.equal(await field(1, 'heading').inputValue(), 'Garden suite');
        await panel.getByRole('button', {name: 'Undo paste'}).press('Enter');
        assert.equal(await field(1, 'price').inputValue(), '$84');
        assert.equal(await panel.locator('fieldset').count(), 3);
        await panel.getByRole('button', {name: 'Redo paste'}).press('Enter');
        await action('reset').press('Enter');
        assert.equal(await field(0, 'price').inputValue(), '$65');
        await panel.getByRole('button', {name: 'Undo reset'}).press('Enter');
        await verified();
        assert.equal(await field(3, 'price').inputValue(), '$175');
        assert.equal(await field(0, 'price').inputValue(), '$72');
        await field(3, 'price').fill('$180');
        assert.ok(await action('undo').isHidden(), 'a new edit invalidates the reset shortcut');
        await verified();
        assert.deepEqual(await stack(), before);
        assert.deepEqual(writes(), []);
        await action('apply').press('Enter');
        await ready();
        const after = await stack();
        assert.deepEqual(after[0].plans, [
            {...before[0].plans[0], price: '$72'},
            {...before[0].plans[1], heading: 'Garden suite', price: '$125'},
            {...before[0].plans[2], heading: 'Studio', price: '$140'},
            {heading: 'Loft', price: '$180'},
        ]);
        await editor.locator('[data-canvas-undo]').press('Enter');
        assert.deepEqual(await stack(), before);
        await editor.locator('[data-canvas-redo]').press('Enter');
        assert.deepEqual(await stack(), after);
        await tools.press('Save draft');
        await editor.locator('[data-canvas-save-state][data-state=saved]').waitFor();
        await page.reload();
        await ready();
        const saved = structuredClone(after[0].plans);
        // The server expands an appended package with empty optional settings.
        saved[3] = {...saved[3], body: '', unit: '', badge: '', features: [], featured: false, button: {label: '', url: ''}};
        assert.deepEqual((await stack())[0].plans, saved);
        assert.deepEqual(writes().map(r => r.result.status), [200]);
        await page.goto(origin + base + '/releases');
        await page.getByRole('checkbox', {name: 'I approve selecting this reviewed release.'}).check();
        await page.getByRole('button', {name: 'Publish checked release'}).press('Enter');
        await page.getByRole('status').waitFor();
        await page.goto(publicOrigin + '/');
        const cards = page.locator('.builder-price-card');
        assert.deepEqual(await cards.locator('h3').allTextContents(), saved.map(plan => plan.heading));
        assert.deepEqual(await cards.locator('.builder-price-value').allTextContents(), ['$72', '$125', '$140', '$180']);
        assert.equal(await cards.nth(1).locator('.builder-price-action').getAttribute('href'), 'https://inn.example/rates');
        assert.deepEqual(await cards.nth(1).locator('li').allTextContents(), ['Breakfast', 'Parking']);
        assert.equal(await cards.nth(3).locator('a,li').count(), 0);
        for (const [width, size] of [[320, 200], [390, 100], [768, 100], [1200, 200], [1440, 100]]) {
            await page.setViewportSize({width, height: 850});
            await page.evaluate(n => { document.documentElement.style.fontSize = n + '%'; }, size);
            const result = await cards.evaluateAll(nodes => nodes.map(card => {
                const heading = card.querySelector('h3').getBoundingClientRect();
                const price = card.querySelector('.builder-price-value').getBoundingClientRect();
                return {
                    fits: card.scrollWidth <= card.clientWidth + 1,
                    sideBySide: heading.right <= price.left,
                    below: price.top >= heading.bottom - 1,
                };
            }));
            assert.ok(result.every(r => r.fits), width + 'px ' + size + '%');
            if (width === 1440) assert.ok(result.every(r => r.sideBySide));
            if (width <= 390 || size === 200) assert.ok(result.every(r => r.below));
            assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1));
        }
    });

    test('List editor retains incomplete entries, checks field lengths and blocks stale or unverified proposals', async t => {
        const tools = await open(t, [{type: 'facts', facts: [samples[1][3], {value: '', label: 'Late starts'}]}]);
        const {page, stack, writes} = tools;
        const before = await stack();
        const {panel, action, field, verified} = await start(tools);
        await verified();
        await field(0, 'value').fill('1'.repeat(31));
        assert.equal(await field(0, 'value').getAttribute('aria-invalid'), 'true');
        assert.match(await action('note').innerText(), /30 characters/);
        assert.ok(await action('apply').isDisabled());
        await panel.getByRole('button', {name: 'Revert fact 1'}).press('Enter');
        await verified();
        assert.equal(await field(0, 'value').inputValue(), '12');
        await action('add').press('Enter');
        assert.ok(await action('apply').isDisabled());
        await field(2, 'label').fill('Bicycles');
        await field(2, 'value').fill('6');
        await verified();
        assert.ok(await action('apply').isEnabled());
        await action('reset').press('Enter');
        await verified();
        assert.equal(await panel.locator('fieldset').count(), 2);
        assert.equal(await field(1, 'label').inputValue(), 'Late starts');
        await page.route('**/builder/canvas', route => route.fulfill({status: 503, body: '{}'}), {times: 1});
        await field(0, 'label').fill('Garden rooms');
        await action('retry').waitFor();
        assert.ok(await action('apply').isDisabled());
        await action('retry').press('Enter');
        await verified();
        assert.ok(await action('apply').isEnabled());
        await page.locator('input[name=access_revision]').evaluate(el => { el.value = '987'; });
        await action('apply').press('Enter');
        assert.ok(await action('apply').isDisabled());
        assert.match(await action('note').textContent(), /page changed/);
        await action('close').press('Enter');
        await panel.getByRole('button', {name: 'Discard changes'}).press('Enter');
        assert.ok(await tools.button('Edit as a list').evaluate(el => el === document.activeElement));
        assert.deepEqual(await stack(), before);
        assert.deepEqual(writes(), []);
    });

    test('List editor keeps phone, landscape, forced colors and enlarged controls usable without committing', async t => {
        const tools = await open(t, [{type: 'pricing', plans: [samples[5][3]]}], 320, true);
        const {page, stack, writes} = tools;
        const before = await stack();
        const {panel, action, field, verified} = await start(tools);
        const view = panel.locator('[data-organize-view]');
        const sizes = [[320, 568, 1], [568, 320, 1], [390, 844, 2], [768, 950, 1], [1200, 800, 1]];
        const failures = [];
        const fits = async (width, scale, mode) => {
            const issues = await panel.evaluate(root => [root, ...root.querySelectorAll(
                'header, section, fieldset, legend, label, footer, button, select, h2, .list-row-change'
            )].filter(el => el.getClientRects().length && (
                el.scrollWidth > el.clientWidth + 1 ||
                (el.matches('button, select') && (el.offsetWidth < 44 || el.offsetHeight < 44))
            )).map(el => [el.className || el.tagName, el.textContent.slice(0, 20), el.offsetWidth, el.scrollWidth]));
            if (issues.length) failures.push({width, scale, mode, issues});
        };
        await field(0, 'price').fill('$95');
        for (const [width, height, scale] of sizes) {
            await page.setViewportSize({width, height});
            await page.emulateMedia({forcedColors: width === 768 ? 'active' : 'none'});
            await page.evaluate(n => { document.documentElement.style.fontSize = n * 100 + '%'; }, scale);
            await fits(width, scale, 'edit');
            await action('paste').press('Enter');
            await fits(width, scale, 'paste');
            await action('back').press('Enter');
            if (await view.isVisible()) await view.press('Enter');
            await verified();
            await fits(width, scale, 'preview');
            if (await view.isVisible()) await view.press('Enter');
        }
        await page.keyboard.press('Escape');
        await panel.getByRole('button', {name: 'Discard changes'}).press('Enter');
        await panel.waitFor({state: 'detached'});
        assert.deepEqual(failures, []);
        assert.deepEqual(await stack(), before);
        assert.deepEqual(writes(), []);
    });

    test('List editor fills an empty block without turning spreadsheet text into links or markup', async t => {
        const tools = await open(t, [{type: 'facts', facts: [samples[1][3]]}]);
        const {editor, page, stack, ready, writes} = tools;
        await tools.press('Remove fact 1');
        await ready();
        assert.deepEqual((await stack())[0].facts, []);
        const {action, verified, paste, frame} = await start(tools);
        const literal = '<b>rooms</b> & suites';
        await paste('12 | ' + literal + '\n4 | Courtyards');
        await verified();
        assert.equal(await frame.locator('[data-list-active] b, [data-list-active] a[href]').count(), 0);
        assert.ok((await frame.locator('[data-list-active]').textContent()).includes(literal));
        await action('apply').press('Enter');
        await ready();
        assert.equal(await editor.getByRole('combobox', {name: 'Edit fact', exact: true}).inputValue(), '0');
        const expected = [{value: '12', label: literal}, {value: '4', label: 'Courtyards'}];
        assert.deepEqual((await stack())[0].facts, expected);
        assert.deepEqual(writes(), []);
        await tools.press('Save draft');
        await editor.locator('[data-canvas-save-state][data-state=saved]').waitFor();
        await page.reload();
        await ready();
        assert.deepEqual((await stack())[0].facts, expected);
    });
}
