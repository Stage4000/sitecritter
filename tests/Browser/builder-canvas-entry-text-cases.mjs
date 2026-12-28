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
