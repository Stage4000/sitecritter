import assert from 'node:assert/strict';

const card = {heading: 'Garden studio', body: 'Step out into a private garden.',
    button: {label: 'View the studio', url: 'https://inn.example/studio'}};

function controls(editor) {
    const frame = editor.frameLocator('[data-canvas-preview] iframe:visible');
    const field = (key, index = 0) => editor.locator('[data-editor-entry="' + index + '"] [data-entry-property="' + key + '"]');
    return {
        frame, field, typing: frame.locator('[data-canvas-text]'),
        write: editor.getByRole('button', {name: 'Edit on page', exact: true}),
        cancel: editor.getByRole('button', {name: 'Cancel text edit'}),
        apply: editor.getByRole('button', {name: 'Apply text edit'}),
    };
}

export function registerEntryTextCases({test, open, samples, origin, publicOrigin, base}) {
    for (const width of [320, 768, 1440]) {
        test('On-page writing selects the source card, cancels, applies and undoes at ' + width, async t => {
            const touch = width === 320;
            const {editor, stack, ready, writes} = await open(t, [
                {type: 'cards', heading: 'Rooms', items: [card, {}, card]},
            ], width, touch);
            const {frame, field, typing, write, cancel, apply} = controls(editor);
            const activate = button => touch ? button.tap() : button.click();
            const heading = frame.locator('.builder-entry h3').last();
            const source = field('heading', 2);
            const itemTitle = editor.locator('.visual-item-choice option:checked');
            const before = await stack();
            assert.equal(await frame.locator('.builder-entry').count(), 2);
            await activate(heading);
            await write.waitFor();
            assert.ok(await source.evaluate(el => el.matches(':focus')));
            assert.equal(await typing.count(), 0);
            if (touch) await heading.tap();
            else await heading.click({delay: 100});
            await typing.waitFor();
            assert.equal(await typing.getAttribute('aria-label'), 'Card 3 heading on page');
            assert.equal(await typing.getAttribute('maxlength'), await source.getAttribute('maxlength'));
            await typing.fill('Try another name');
            assert.equal(await source.inputValue(), 'Try another name');
            assert.equal(await itemTitle.textContent(), 'Card 3 · Try another name');
            assert.deepEqual(await stack(), before);
            for (const button of [cancel, apply]) {
                const box = await button.boundingBox();
                assert.ok(box.height >= 44 && box.width >= 44 && box.x >= 0 && box.x + box.width <= width);
            }
            assert.ok(await editor.locator('.visual-summary').evaluate(el => el.scrollWidth <= el.clientWidth));
            await activate(cancel);
            assert.equal(await source.inputValue(), card.heading);
            assert.equal(await itemTitle.textContent(), 'Card 3 · ' + card.heading);
            assert.equal(await heading.textContent(), card.heading);
            assert.deepEqual(await stack(), before);
            await activate(write);
            await typing.fill('Orchard suite');
            await activate(apply);
            await ready();
            const expected = structuredClone(before);
            expected[0].items[2].heading = 'Orchard suite';
            assert.deepEqual(await stack(), expected);
            assert.equal(await heading.textContent(), 'Orchard suite');
            await editor.locator('[data-canvas-undo]').press('Enter');
            await ready();
            assert.deepEqual(await stack(), before);
            assert.deepEqual(writes(), []);
        });
    }

    test('On-page writing keeps the touch actions reachable in a short dock and after rotation', async t => {
        const room = {...card, image_url: '/assets/builder-demos/stay-detail.webp', image_alt: 'Room overlooking the garden'};
        const {page, editor, writes, stack} = await open(t, [{type: 'cards', items: [room, room, room]}], 320, true);
        const before = await stack();
        const {frame, typing, cancel, apply, write} = controls(editor);
        await frame.locator('.builder-entry h3').nth(1).tap();
        await frame.locator('.builder-entry img').nth(1).evaluate(img => img.decode());
        await write.tap();
        await typing.fill('A temporary title');
        for (const [width, height] of [[320, 480], [568, 320], [320, 844], [568, 320]]) {
            await page.setViewportSize({width, height});
            await page.waitForFunction(() => [...document.querySelectorAll('.visual-writing button')].every(button => {
                const box = button.getBoundingClientRect();
                return box.height >= 44 && box.width >= 44 && box.right <= innerWidth &&
                    document.elementFromPoint(box.left + box.width / 2, box.top + box.height / 2) === button;
            }));
            await page.waitForFunction(() => {
                const view = document.querySelector('[data-canvas-preview] iframe:not([inert])')?.contentWindow;
                const box = view?.document.querySelector('[data-canvas-text]')?.getBoundingClientRect();
                return box && box.top >= 0 && box.bottom <= view.innerHeight;
            });
            assert.equal(await typing.inputValue(), 'A temporary title');
            assert.ok(await apply.isVisible());
        }
        await cancel.tap();
        assert.ok(await editor.locator('.visual-tools').isVisible());
        assert.deepEqual(await stack(), before);
        assert.deepEqual(writes(), []);
    });

    test('On-page writing follows the field and text selection across six structured block types', async t => {
        const blocks = samples.map(([type, key, , item]) => ({type, [key]: [item]}));
        const {editor, stack, select, writes} = await open(t, blocks, 390);
        const {frame, field, typing, write} = controls(editor);
        const before = await stack();
        const keys = [
            ['answer'], ['value', 'label'], ['heading', 'body'], ['heading', 'body'],
            ['quote', 'name', 'role'], ['heading', 'price', 'unit', 'badge', 'body'],
        ];
        for (const [index, properties] of keys.entries()) {
            await select(index);
            if (index === 0) {
                await frame.locator('.builder-faq-entries summary').click();
                await field('question').focus();
                assert.ok(await write.isHidden(), 'the disclosure stays a disclosure');
            }
            for (const property of properties) {
                const input = field(property);
                await input.focus();
                await write.waitFor();
                const value = await input.inputValue();
                await input.evaluate(el => el.setSelectionRange(0, 2, 'backward'));
                await input.press('Alt+Shift+e');
                await typing.waitFor();
                assert.equal(await typing.inputValue(), value, property);
                assert.deepEqual(await typing.evaluate(el => [el.selectionStart, el.selectionEnd, el.selectionDirection]),
                    [0, 2, 'backward'], property);
                assert.ok(await typing.evaluate(el => {
                    const box = el.getBoundingClientRect();
                    return box.top < innerHeight && box.bottom > 0 && document.documentElement.scrollWidth <= innerWidth;
                }));
                await typing.fill('A different value');
                await typing.press('Escape');
                assert.ok(await input.evaluate(el => el.matches(':focus')));
                assert.equal(await input.inputValue(), value);
            }
        }
        for (const selector of ['.builder-price-features li', '.builder-price-action']) {
            await frame.locator(selector).first().click();
            await write.waitFor({state: 'hidden'});
            assert.equal(await typing.count(), 0);
        }
        assert.deepEqual(await stack(), before);
        assert.deepEqual(writes(), []);
    });

    test('Restricted writing locates a block after silent scrolling and cancels on a rotated phone', async t => {
        const room = {...card, image_url: '/assets/builder-demos/stay-detail.webp', image_alt: 'Room overlooking the garden'};
        const blocks = [{type: 'cards', heading: 'Our rooms', items: [room, room, room]},
            ...Array.from({length: 6}, () => ({type: 'content', heading: 'Explore', body: 'Walk along the river.'}))];
        const {page, editor, stack, writes} = await open(t, blocks, 320, true, true);
        const before = await stack();
        const {frame, cancel} = controls(editor);
        const locate = editor.locator('[data-locate]');
        const offset = () => frame.locator('body').evaluate(() => scrollY);
        const end = () => frame.locator('body').evaluate(() => scrollTo(0, document.body.scrollHeight));
        await locate.focus();
        await end();
        await editor.locator('[data-locate][data-direction=above]').waitFor();
        const origin = await offset();
        assert.ok(origin > 0);
        await locate.press('Enter');
        assert.ok(await offset() < origin);
        await editor.locator('[data-locate][data-back]').waitFor();
        await locate.press('Space');
        assert.equal(await offset(), origin);
        await locate.press('Enter');
        await end();
        await editor.locator('[data-locate][data-direction=above]:not([data-back])').waitFor();
        await editor.getByRole('button', {name: 'Choose text to edit', exact: true}).tap();
        const list = editor.getByRole('dialog', {name: 'Edit block text'});
        await list.getByRole('searchbox').fill('Garden studio');
        await list.locator('.setting-results button').nth(1).tap();
        const input = editor.locator('.visual-writing-field');
        assert.equal(await input.getAttribute('aria-label'), 'Card 2 heading on page');
        await input.fill('A different room');
        for (const [width, height] of [[568, 320], [320, 480]]) {
            await page.setViewportSize({width, height});
            await page.waitForFunction(() => {
                const controls = [...document.querySelectorAll('.visual-writing button, .visual-writing-field')];
                return controls.length === 3 && controls.every(el => {
                    const box = el.getBoundingClientRect();
                    return box.width >= 44 && box.height >= 44 && box.right <= innerWidth && box.bottom <= innerHeight &&
                        el.contains(document.elementFromPoint(box.left + box.width / 2, box.top + box.height / 2));
                });
            });
            assert.equal(await input.inputValue(), 'A different room');
        }
        await cancel.tap();
        assert.deepEqual(await stack(), before);
        assert.deepEqual(writes(), []);
    });

    test('Restricted writing searches only editable words in this block and opens a folded card by source index', async t => {
        const {editor, stack, writes, ready, page, select} = await open(t, [
            {type: 'cards', heading: 'Our rooms', items: [card, {}, card]},
            {type: 'faq', entries: [{question: 'When is arrival?', answer: 'From three in the afternoon.'}]},
        ], 390, true, true);
        const before = await stack();
        const {frame, field} = controls(editor);
        const shortcut = editor.getByRole('button', {name: 'Choose text to edit', exact: true});
        const menu = editor.getByRole('dialog', {name: 'Edit block text'});
        const search = menu.getByRole('searchbox');
        const row = menu.locator('.setting-results button');
        const input = editor.locator('.visual-writing-field');
        await shortcut.tap();
        await menu.waitFor();
        assert.equal(await row.count(), 5);
        assert.doesNotMatch(await menu.innerText(), /Card 2|View the studio|inn\.example|arrival/);
        await search.fill('Not in here');
        await menu.getByRole('button', {name: 'Show all text fields'}).press('Enter');
        assert.ok(await search.evaluate(el => document.activeElement === el && !el.value));
        await search.fill('Garden studio');
        assert.equal(await row.count(), 2);
        await search.press('Escape');
        assert.equal(await row.count(), 5);
        await search.press('Escape');
        await menu.waitFor({state: 'detached'});
        assert.deepEqual(await stack(), before);
        await editor.locator('[data-panel=design]').press('Enter');
        await shortcut.press('Enter');
        await search.fill('garden studio');
        await search.press('ArrowDown');
        await page.keyboard.press('End');
        await page.keyboard.press('Enter');
        await input.waitFor();
        assert.equal(await input.getAttribute('aria-label'), 'Card 3 heading on page');
        assert.equal(await editor.locator('[data-panel=content]').getAttribute('aria-pressed'), 'true');
        await input.fill('Garden studio east');
        await input.press('Enter');
        await ready();
        assert.ok(await field('heading', 2).isVisible());
        const expected = structuredClone(before);
        expected[0].items[2].heading = 'Garden studio east';
        assert.deepEqual(await stack(), expected);
        await select(1);
        await shortcut.press('Enter');
        await search.fill('afternoon');
        await search.press('Enter');
        assert.equal(await input.inputValue(), 'From three in the afternoon.');
        assert.ok(await frame.locator('.builder-faq-entries details[open] .content-copy').isVisible());
        await input.press('Escape');
        assert.deepEqual(await stack(), expected);
        assert.deepEqual(writes(), []);
    });

    test('Restricted writing keeps same-named cards distinct through cancel, undo, redo, save and checked release', async t => {
        const {page, editor, ready, stack, writes} = await open(t, [
            {type: 'cards', items: [card, {}, card]},
        ], 320, true, true);
        const {frame, field, write, cancel, apply} = controls(editor);
        const source = field('heading', 2);
        const original = await stack();
        const expected = structuredClone(original);
        const title = 'Harbour loft';
        const body = 'Eight windows & a view\n<img src="https://example.invalid/unused.jpg">';
        expected[0].items[2] = {...expected[0].items[2], heading: title, body};
        const host = editor.locator('[data-canvas-preview] iframe:visible');
        assert.equal(await host.getAttribute('sandbox'), 'allow-same-origin');
        assert.equal(await host.getAttribute('referrerpolicy'), 'no-referrer');
        const choice = editor.locator('.visual-item-choice select');
        await choice.selectOption({index: 2});
        await source.focus();
        await source.evaluate(input => input.setSelectionRange(2, 6, 'backward'));
        await source.press('Alt+Shift+e');
        const typing = editor.getByRole('textbox', {name: 'Card 3 heading on page', exact: true});
        await typing.waitFor();
        assert.deepEqual(await typing.evaluate(el => [el.selectionStart, el.selectionEnd, el.selectionDirection]),
            [2, 6, 'backward']);
        assert.equal(await typing.getAttribute('maxlength'), await source.getAttribute('maxlength'));
        await typing.fill('Try something else');
        assert.deepEqual(await frame.locator('.builder-entry h3').allTextContents(), [card.heading, 'Try something else']);
        assert.deepEqual(await stack(), original);
        for (const [width, height] of [[320, 480], [568, 320], [320, 844]]) {
            await page.setViewportSize({width, height});
            await page.waitForFunction(() => {
                const controls = [...document.querySelectorAll('.visual-writing button, .visual-writing-field')];
                return controls.length === 3 && controls.every(el => {
                    const box = el.getBoundingClientRect();
                    return box.height >= 44 && box.width >= 44 && box.left >= 0 && box.right <= innerWidth &&
                        document.elementFromPoint(box.x + box.width / 2, box.y + box.height / 2) === el;
                });
            });
            assert.equal(await typing.inputValue(), 'Try something else');
        }
        await cancel.tap();
        assert.equal(await source.inputValue(), card.heading);
        assert.deepEqual(await frame.locator('.builder-entry h3').allTextContents(), [card.heading, card.heading]);
        assert.deepEqual(await stack(), original);
        await write.tap();
        await typing.fill(title);
        await apply.tap();
        await ready();
        assert.equal((await stack())[0].items[2].heading, title);
        await editor.locator('[data-canvas-undo]').press('Enter');
        await ready();
        assert.deepEqual(await stack(), original);
        await editor.locator('[data-canvas-redo]').press('Enter');
        await ready();
        await choice.selectOption({index: 2});
        await field('body', 2).focus();
        await write.click();
        const copy = editor.locator('.visual-writing-field');
        await copy.fill(body);
        assert.equal(await frame.locator('.builder-entry .content-copy').last().textContent(), body);
        assert.equal(await frame.locator('.builder-entry img, script, a[href], form[action], [data-canvas-text]').count(), 0);
        assert.deepEqual(writes(), []);
        await copy.press('Control+s');
        await editor.locator('[data-canvas-save-state][data-state=saved]').waitFor();
        assert.deepEqual(writes().map(item => item.result.status), [200]);
        await page.reload();
        await ready();
        assert.deepEqual(await stack(), expected);
        await page.goto(origin + base + '/releases');
        await page.getByRole('checkbox', {name: 'I approve selecting this reviewed release.'}).check();
        await page.getByRole('button', {name: 'Publish checked release'}).click();
        await page.getByRole('status').waitFor();
        await page.goto(publicOrigin + '/');
        assert.deepEqual(await page.locator('.builder-entry h3').allTextContents(), [card.heading, title]);
        assert.deepEqual(await page.locator('.builder-entry .content-copy').allTextContents(), [card.body, body]);
        assert.equal(await page.locator('.builder-entry img, .visual-writing-field, [data-canvas-writing]').count(), 0);
        assert.equal(await page.locator('.builder-entry-action').last().getAttribute('href'), card.button.url);
    });

    test('Restricted writing keeps the exact source selection across all six structured block types', async t => {
        const blocks = samples.map(([type, key, , item]) => ({type, [key]: [item]}));
        const {editor, select, stack, writes} = await open(t, blocks, 390, false, true);
        const {frame, field, write} = controls(editor);
        const before = await stack();
        const input = editor.locator('.visual-writing-field');
        const fields = [
            ['answer'], ['value', 'label'], ['heading', 'body'], ['heading', 'body'],
            ['quote', 'name', 'role'], ['heading', 'price', 'unit', 'badge', 'body'],
        ];
        for (const [index, properties] of fields.entries()) {
            await select(index);
            if (!index) {
                await field('question').focus();
                await editor.locator('[data-location]:visible').waitFor();
                assert.ok(await write.isHidden());
                await field('answer').press('Alt+Shift+l');
                await frame.locator('.builder-faq-entries details[open]').waitFor();
            }
            for (const property of properties) {
                const source = field(property);
                await source.focus();
                await write.waitFor();
                await source.evaluate(el => el.setSelectionRange(0, 2));
                await source.press('Alt+Shift+e');
                const value = await input.inputValue();
                assert.equal(value, await source.inputValue(), property);
                assert.deepEqual(await input.evaluate(el => [el.selectionStart, el.selectionEnd]), [0, 2]);
                await input.fill('Revised');
                assert.equal(await frame.locator('[data-canvas-writing]').textContent(), 'Revised');
                await input.press('Escape');
                assert.ok(await source.evaluate(el => el === document.activeElement));
                assert.equal(await source.inputValue(), value);
                assert.equal(await frame.locator('[data-canvas-writing]').count(), 0);
            }
        }
        assert.deepEqual(await stack(), before);
        assert.deepEqual(writes(), []);
    });

    test('On-page writing keeps multiline text literal through save, reload and checked release', async t => {
        const {page, editor, ready, stack, writes} = await open(t, [{type: 'cards', items: [card, card]}]);
        const {frame, typing, write} = controls(editor);
        const expected = await stack();
        const body = 'Breakfast & coffee\n<img src="https://example.invalid/photo.jpg">';
        expected[0].items[1].body = body;
        await frame.locator('.builder-entry .content-copy').last().click();
        await write.click();
        await typing.fill(body);
        await typing.press('Control+s');
        await editor.locator('[data-canvas-save-state][data-state=saved]').waitFor();
        assert.deepEqual(writes().map(item => item.result.status), [200]);
        await page.reload();
        await ready();
        assert.deepEqual(await stack(), expected);
        await page.goto(origin + base + '/releases');
        await page.getByRole('checkbox', {name: 'I approve selecting this reviewed release.'}).check();
        await page.getByRole('button', {name: 'Publish checked release'}).click();
        await page.getByRole('status').waitFor();
        await page.goto(publicOrigin + '/');
        assert.deepEqual(await page.locator('.builder-entry .content-copy').allTextContents(), [card.body, body]);
        assert.equal(await page.locator('.builder-entry img, .visual-writing, [data-canvas-text], [data-canvas-inline]').count(), 0);
        assert.equal(await page.locator('.builder-entry-action').last().getAttribute('href'), card.button.url);
    });
}
