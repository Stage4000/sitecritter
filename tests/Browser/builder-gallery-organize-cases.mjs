import assert from 'node:assert/strict';

export function registerGalleryEditorCases({test, open, gallery, first, second, base, origin, publicOrigin, publish, focused}) {
    async function arrange(editor) {
        const trigger = editor.getByRole('button', {name: 'Arrange & caption'});
        await trigger.press('Enter');
        const panel = editor.getByRole('dialog', {name: 'Arrange photos'});
        const view = panel.locator('[data-organize-frame][aria-busy=false] iframe:not([hidden])');
        await view.waitFor({state: 'attached'});
        const caption = i => panel.getByLabel('Caption for photo ' + i, {exact: true});
        const mode = i => panel.getByRole('combobox', {name: 'Accessibility for photo ' + i});
        const select = i => panel.getByRole('button', {name: new RegExp('^Photo ' + i + ' of ')});
        const apply = panel.locator('[data-gallery-apply]:enabled');
        return {panel, trigger, caption, mode, select, apply, view};
    }

    test('Gallery editor moves repeated photos with their own crops, descriptions and captions in one checked edit', async t => {
        const repeated = {alt: '', caption: 'Another angle', focus: [15, 80]};
        const block = {...gallery, items: [first, second, first], style: {expand_photos: true},
            photo_settings: [{focus: [80, 20]}, {alt: 'Original label'}, repeated]};
        const {page, editor, stack, ready, writes, command} = await open(t, [block]);
        const before = await stack();
        const {panel, caption, mode, select, apply, view} = await arrange(editor);
        const text = 'At the studio · <b>Thursday</b> & Friday\u00a0';
        const alt = 'Studio windows looking onto the courtyard';
        await caption(1).fill(text);
        await mode(1).selectOption('custom');
        const description = panel.getByLabel('Alt text for photo 1');
        assert.ok(await focused(description));
        await description.fill(alt);
        await mode(2).selectOption('inherit');
        await select(1).press('Alt+End');
        assert.ok(await focused(select(3)));
        assert.equal(await caption(3).inputValue(), text);
        await panel.getByRole('button', {name: 'Undo move'}).press('Enter');
        assert.equal(await caption(1).inputValue(), text);
        await select(1).press('Alt+ArrowDown');
        await select(2).press('Alt+ArrowDown');
        await apply.waitFor();
        assert.equal(await view.getAttribute('sandbox'), 'allow-same-origin');
        const preview = view.contentFrame();
        assert.equal(await preview.locator('script, form, .gallery-caption b').count(), 0);
        assert.equal(await preview.locator('.gallery-caption').last().textContent(), text);
        assert.deepEqual(await stack(), before);
        assert.deepEqual(writes(), []);
        await apply.press('Enter');
        await panel.waitFor({state: 'detached'});
        await ready();
        const selected = editor.locator('[data-visual-photo="2"]');
        assert.equal(await selected.getAttribute('aria-pressed'), 'true');
        assert.ok(await focused(selected));
        assert.equal(await editor.getByLabel('Caption', {exact: true}).inputValue(), text);
        const after = await stack();
        assert.deepEqual(after[0].items, [second, first, first]);
        assert.deepEqual(after[0].photo_settings, [null, repeated, {caption: text, alt, focus: [80, 20]}]);
        await command('Undo block change');
        await ready();
        assert.deepEqual(await stack(), before);
        await command('Redo block change');
        await ready();
        assert.deepEqual(await stack(), after);
        assert.deepEqual(writes(), []);
        await editor.locator('[data-canvas-save]').click();
        await editor.locator('[data-state=saved]').waitFor();
        await page.reload();
        await ready();
        assert.deepEqual(await stack(), after);
        assert.equal(writes().length, 1);
        await publish(page);
        assert.equal((await page.goto(publicOrigin + '/')).status(), 200);
        const cards = page.locator('.gallery-card');
        assert.equal(await cards.nth(1).locator('img').getAttribute('alt'), '');
        assert.equal(await cards.last().locator('img').getAttribute('alt'), alt);
        assert.equal(await cards.last().locator('img').evaluate(img => img.style.objectPosition), '80% 20%');
        assert.equal(await cards.locator('.gallery-caption b').count(), 0);
        assert.deepEqual(await cards.locator('.gallery-caption').allTextContents(), [repeated.caption, text]);
    });

    test('Gallery editor sorts a long gallery by position, handle and shortcut while keeping unapplied captions', async t => {
        const items = Array.from({length: 10}, (_, i) => i % 2 ? first : second);
        const captions = items.map((_, i) => ({caption: 'Visit ' + (i + 1)}));
        const {page, editor, stack, writes} = await open(t, [{...gallery, items, photo_settings: captions}]);
        const before = await stack();
        const {panel, select, caption, apply} = await arrange(editor);
        const compact = panel.getByRole('button', {name: 'Compact', exact: true});
        await caption(10).fill('Three artists · One space');
        await compact.press('Enter');
        assert.equal(await compact.getAttribute('aria-pressed'), 'true');
        assert.ok(await focused(select(10)));
        const place = i => panel.getByRole('combobox', {name: 'Move to position for photo ' + i, exact: true});
        await place(10).selectOption('1');
        assert.ok(await focused(place(1)));
        assert.match(await select(1).innerText(), /Three artists/);
        const grip = await select(1).locator('[data-grip]').boundingBox();
        const next = await select(2).boundingBox();
        const x = grip.x + grip.width / 2;
        await page.mouse.move(x, grip.y + grip.height / 2);
        await page.mouse.down();
        await page.mouse.move(x, next.y + next.height * .8, {steps: 6});
        assert.equal(await panel.locator('[data-drop=after]').count(), 1);
        await page.mouse.up();
        assert.match(await select(2).innerText(), /Three artists/);
        await select(2).press('Alt+Home');
        await apply.waitFor();
        assert.match(await select(1).innerText(), /Three artists/);
        for (const [width, size] of [[768, 100], [390, 100], [320, 200]]) {
            await page.setViewportSize({width, height: 820});
            await page.evaluate(value => { document.documentElement.style.fontSize = value + '%'; }, size);
            assert.ok(await panel.evaluate(el => [el, ...el.querySelectorAll('li, ol, header, footer, button, label')]
                .every(child => !child.clientWidth || child.scrollWidth <= child.clientWidth + 1)));
        }
        await select(1).press('Enter');
        assert.ok(await focused(caption(1)));
        assert.equal(await caption(1).inputValue(), 'Three artists · One space');
        assert.equal(await compact.getAttribute('aria-pressed'), 'false');
        assert.deepEqual(await stack(), before);
        assert.deepEqual(writes(), []);
        await apply.press('Enter');
        await panel.waitFor({state: 'detached'});
        assert.deepEqual((await stack())[0].photo_settings, [{caption: 'Three artists · One space'}, ...captions.slice(0, 9)]);
    });

    test('Gallery editor rejects a stale response even with matching file names and keeps linked images local', async t => {
        const linked = 'https://photos.example.invalid/entrance.jpg';
        const block = {...gallery, items: [first, first, linked],
            photo_settings: [{caption: 'Morning'}, {caption: 'Evening'}, {alt: 'Off-site view'}]};
        const {page, editor, stack, writes} = await open(t, [block]);
        const before = await stack();
        const response = page.waitForResponse(origin + base + '/canvas');
        const {panel, caption, apply, select} = await arrange(editor);
        const saved = await (await response).body();
        await page.route(origin + base + '/canvas', route => route.fulfill({
            status: 200, contentType: 'application/json', body: saved,
        }), {times: 1});
        await select(2).press('Alt+Home');
        await panel.getByText(/preview didn’t match/).waitFor();
        assert.equal(await apply.count(), 0);
        assert.equal(await panel.locator('iframe').count(), 0);
        assert.equal(await caption(1).inputValue(), 'Evening');
        assert.deepEqual(await stack(), before);
        await panel.getByRole('button', {name: 'Retry preview'}).press('Enter');
        await apply.waitFor();
        const preview = panel.frameLocator('iframe:visible');
        await preview.getByText('External image hidden in this preview').waitFor();
        assert.equal(await preview.locator('img[src^="https://photos.example.invalid/"]').count(), 0);
        await apply.press('Enter');
        await panel.waitFor({state: 'detached'});
        assert.deepEqual((await stack())[0].items, block.items);
        assert.deepEqual((await stack())[0].photo_settings, [block.photo_settings[1], block.photo_settings[0], block.photo_settings[2]]);
        assert.deepEqual(writes(), []);
    });

    test('Gallery editor retains single-photo controls and reopens after a missing module without reloading the draft', async t => {
        const {page, editor, stack, writes, caption, ready} = await open(t);
        await caption.fill('Unsaved scene');
        await ready();
        const before = await stack();
        await page.route('**/builder-canvas-gallery.js?*', route => route.abort(), {times: 1});
        await editor.getByRole('button', {name: 'Arrange & caption'}).press('Enter');
        await editor.getByText(/Could not open the gallery/).waitFor();
        assert.equal(await caption.inputValue(), 'Unsaved scene');
        await editor.getByRole('button', {name: 'Retry arranging photos'}).press('Enter');
        const panel = editor.getByRole('dialog', {name: 'Arrange photos'});
        await panel.waitFor();
        assert.equal(await panel.getByLabel('Caption for photo 1').inputValue(), 'Unsaved scene');
        await panel.getByRole('button', {name: 'Cancel', exact: true}).press('Enter');
        await panel.waitFor({state: 'detached'});
        assert.ok(await focused(editor.getByRole('button', {name: 'Arrange & caption'})));
        assert.deepEqual(await stack(), before);
        assert.deepEqual(writes(), []);
    });

    test('Gallery editor guards invalid text, interrupted previews and stale page identity without losing entries', async t => {
        const {page, editor, stack, writes} = await open(t, [gallery], 390);
        const before = await stack();
        const {panel, trigger, caption, mode, apply} = await arrange(editor);
        const cancel = () => panel.getByRole('button', {name: 'Cancel', exact: true}).press('Enter');
        await caption(1).fill('界'.repeat(134));
        assert.equal(await caption(1).getAttribute('aria-invalid'), 'true');
        await panel.getByText(/Caption exceeds 400 bytes/).waitFor();
        await mode(3).selectOption('custom');
        const description = panel.getByLabel('Alt text for photo 3');
        assert.equal(await description.getAttribute('aria-invalid'), 'true');
        assert.equal(await apply.count(), 0);
        await caption(1).fill('A new beginning');
        await caption(1).press('Escape');
        const keep = panel.getByRole('button', {name: 'Keep editing'});
        assert.ok(await focused(keep));
        await keep.press('Enter');
        assert.equal(await caption(1).inputValue(), 'A new beginning');
        await page.route(origin + base + '/canvas', route => route.abort(), {times: 1});
        await mode(3).selectOption('decorative');
        const retry = panel.getByRole('button', {name: 'Retry preview'});
        await retry.waitFor();
        assert.equal(await apply.count(), 0);
        await retry.press('Enter');
        await apply.waitFor();
        await panel.getByRole('button', {name: 'Preview', exact: true}).press('Enter');
        const preview = panel.locator('[data-organize-frame] iframe:visible');
        await preview.waitFor();
        await preview.contentFrame().getByText('A new beginning').waitFor();
        await panel.getByRole('button', {name: 'Desktop', exact: true}).press('Enter');
        await panel.getByText('1200 px').waitFor();
        await panel.getByRole('button', {name: 'Phone', exact: true}).press('Enter');
        await panel.getByText('390 px').waitFor();
        await panel.getByRole('button', {name: 'Edit', exact: true}).press('Enter');
        assert.equal(await caption(1).inputValue(), 'A new beginning');
        // A concurrent edit need not emit a native change event before Apply.
        await page.locator('[data-stack-input]').evaluate(input => {
            input.form.elements.namedItem('title').value = 'A different draft';
        });
        await apply.press('Enter');
        await panel.getByText(/The page changed/).waitFor();
        assert.equal(await apply.count(), 0);
        assert.equal(await caption(1).inputValue(), 'A new beginning');
        await cancel();
        await panel.getByRole('button', {name: 'Discard changes'}).press('Enter');
        await panel.waitFor({state: 'detached'});
        assert.ok(await focused(trigger));
        assert.deepEqual(await stack(), before);
        assert.deepEqual(writes(), []);
    });
}
