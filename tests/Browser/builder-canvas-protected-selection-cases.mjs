import assert from 'node:assert/strict';

export function registerProtectedSelectionCases({test, open, samples, origin, publicOrigin, base}) {
    test('Phone selection follows a repeated card and a gallery photo from native taps through checked publication', async t => {
        const room = {...samples[2][3], image_url: '/assets/builder-demos/stay-detail.webp'};
        const {page, editor, stack, writes, ready} = await open(t, [
            {type: 'cards', items: [room, {}, room]},
            {type: 'gallery', heading: 'Our rooms', items: [room.image_url, '/assets/builder-demos/stay-hero.webp'],
                photo_settings: [null, {caption: 'Garden room'}]},
        ], 320, true, false);
        const before = await stack();
        const holder = editor.locator('[data-canvas-preview] iframe:visible');
        const frame = editor.frameLocator('[data-canvas-preview] iframe:visible');
        const target = editor.locator('[data-editor-entry="2"]');
        await frame.locator('.builder-entry h3').nth(1).tap();
        await target.locator('[data-entry-property="heading"]:focus').waitFor();
        assert.equal(await holder.getAttribute('sandbox'), 'allow-same-origin');
        assert.equal(await frame.locator('script,a[href],form[action],[contenteditable],[tabindex="0"]').count(), 0);
        const write = editor.getByRole('button', {name: 'Edit on page', exact: true});
        await write.tap();
        // WebKit keeps the native text input in the surrounding editor.
        // Both input hosts must target the same card and publish the same page.
        const inside = await holder.getAttribute('title') === 'Editable block preview';
        const input = (inside ? frame : editor).getByRole('textbox', {name: 'Card 3 heading on page', exact: true});
        await input.fill('Sunroom');
        assert.equal(await target.locator('[data-entry-property="heading"]').inputValue(), 'Sunroom');
        assert.deepEqual(await frame.locator('.builder-entry h3').evaluateAll(headings =>
            headings.map(node => node.querySelector('textarea')?.value ?? node.textContent)), [room.heading, 'Sunroom']);
        assert.equal(await frame.locator('[data-canvas-text]').count(), inside ? 1 : 0);
        await page.setViewportSize({width: 568, height: 320});
        await editor.getByRole('button', {name: 'Cancel text edit'}).tap();
        assert.deepEqual(await stack(), before);
        await page.setViewportSize({width: 390, height: 770});
        await frame.locator('.builder-entry img').nth(1).tap();
        await target.locator('.studio-media-controls[open] > summary:focus').waitFor();
        await frame.locator('.gallery-card img').nth(1).tap();
        await editor.locator('[data-visual-photo="1"][aria-pressed=true]:focus').waitFor();
        assert.equal(await editor.locator('#visual-section').inputValue(), '1');
        await frame.locator('.gallery-caption').tap();
        await editor.locator('[data-photo-caption] input:focus').waitFor();
        assert.equal(await editor.locator('[data-photo-caption] input').inputValue(), 'Garden room');
        assert.deepEqual(writes(), []);
        assert.deepEqual(await stack(), before);

        await frame.locator('.builder-entry h3').nth(1).tap();
        await write.tap();
        await input.fill('Garden suite');
        await editor.getByRole('button', {name: 'Apply text edit'}).tap();
        await ready();
        const after = structuredClone(before);
        after[0].items[2].heading = 'Garden suite';
        assert.deepEqual(await stack(), after);
        await editor.locator('[data-canvas-undo]').press('Enter');
        await ready();
        assert.deepEqual(await stack(), before);
        await editor.locator('[data-canvas-redo]').press('Enter');
        await ready();
        assert.deepEqual(await stack(), after);
        await editor.getByRole('button', {name: 'Save draft', exact: true}).press('Enter');
        await editor.locator('[data-canvas-save-state][data-state=saved]').waitFor();
        await page.reload();
        await ready();
        assert.deepEqual(await stack(), after);
        await page.goto(origin + base + '/releases');
        await page.getByRole('checkbox', {name: 'I approve selecting this reviewed release.'}).check();
        await page.getByRole('button', {name: 'Publish checked release'}).click();
        await page.getByRole('status').waitFor();
        await page.goto(publicOrigin + '/');
        assert.deepEqual(await page.locator('.builder-entry h3').allTextContents(), [room.heading, 'Garden suite']);
        assert.equal(await page.locator('main h3[tabindex], main img[tabindex], [data-canvas-inline], [data-canvas-pick], .visual-writing-field').count(), 0);
    });

    test('Protected gallery selection follows a late replacement image note without changing the draft', async t => {
        const {editor, stack, writes} = await open(t, [{
            type: 'gallery', heading: 'Our rooms',
            items: ['/assets/builder-demos/stay-detail.webp', '/assets/builder-demos/stay-hero.webp'],
        }], 390, false, true);
        const before = await stack();
        const holder = editor.locator('[data-canvas-preview] iframe:visible');
        const frame = editor.frameLocator('[data-canvas-preview] iframe:visible');
        assert.equal(await holder.getAttribute('title'), 'Block preview');
        await frame.locator('.gallery-card img').nth(1).focus();
        await editor.locator('[data-visual-photo="1"][aria-pressed=true]:focus').waitFor();
        // The real local-image loader can replace a failed image after the
        // selection loop is already tracking this frame.
        await frame.locator('.gallery-card img').first().evaluate(image => {
            const note = image.ownerDocument.createElement('span');
            note.className = 'canvas-image-note';
            note.textContent = 'Image unavailable';
            image.replaceWith(note);
        });
        const note = frame.locator('.gallery-card .canvas-image-note[tabindex="-1"]');
        await note.waitFor();
        await note.focus();
        await editor.locator('[data-visual-photo="0"][aria-pressed=true]:focus').waitFor();
        assert.deepEqual(await stack(), before);
        assert.deepEqual(writes(), []);
    });

    test('Protected selection maps focus to editable fields and leaves navigation and draft state alone', async t => {
        const blocks = samples.map(([type, key, , item]) =>
            ({type, [key]: [item, item]}));
        const {editor, stack, writes} = await open(t, blocks, 1440, false, true);
        const frame = editor.frameLocator('[data-canvas-preview] iframe:visible');
        const before = await stack();
        const controls = editor.getByRole('group', {name: 'Block preview controls'});
        await controls.waitFor();
        const order = [
            [1, '.builder-fact-list strong', 'value'],
            [1, '.builder-fact-list span', 'label'],
            [2, '.builder-entry h3', 'heading'],
            [2, '.builder-entry .content-copy', 'body'],
            [3, '.builder-entry h3', 'heading'],
            [4, 'blockquote p', 'quote'],
            [4, 'figcaption strong', 'name'],
            [4, 'figcaption span', 'role'],
            [5, '.builder-price-value', 'price'],
            [5, '.builder-price-unit', 'unit'],
            [5, '.builder-price-badge', 'badge'],
        ];
        for (const [index, selector, key] of order) {
            const block = frame.locator('[data-canvas-block="' + index + '"]');
            const target = block.locator(selector).nth(1);
            assert.equal(await target.getAttribute('tabindex'), '-1', selector);
            await target.focus();
            const field = editor.locator('[data-editor-entry="1"] [data-entry-property="' + key + '"]');
            await field.and(editor.page().locator(':focus')).waitFor();
            assert.equal(await editor.locator('#visual-section').inputValue(), String(index));
            assert.equal(await field.inputValue(), (await target.textContent()).trim());
        }
        assert.equal(await frame.locator('a[tabindex], nav [tabindex], [contenteditable], script, [data-canvas-text]').count(), 0);
        assert.ok(await controls.getByRole('button', {name: 'Choose text to edit'}).isVisible());
        assert.deepEqual(await stack(), before);
        assert.deepEqual(writes(), []);
    });
}
