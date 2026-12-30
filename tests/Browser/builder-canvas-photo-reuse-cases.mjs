import assert from 'node:assert/strict';

export function registerPhotoReuseCases({test, photos, hero, gallery, story, studio, cabin, base, path, origin, publicOrigin}) {
    async function replace(session, touch = false) {
        const {panel, find, items, choose, place} = session;
        if (touch) await items.first().tap();
        else await items.first().press('Enter');
        await find('replace').press('Enter');
        await choose(studio);
        await place();
        const description = await find('text').inputValue();
        assert.ok(description);
        const dialog = panel.locator('dialog.photo-reuse[open]');
        const control = key => dialog.locator('[data-reuse-' + key + ']');
        return {description, dialog, control, choices: dialog.getByRole('checkbox')};
    }

    test('Replace other uses protects distinct edits, allows individual restore and publishes one undoable change', async t => {
        const offers = {type: 'cards', items: [{heading: 'The studios', body: 'A path through the pines.',
            image_url: cabin, image_alt: 'Garden path', image_focus: [45, 15]}]};
        const occupied = {type: 'gallery', heading: 'Then and now', items: [cabin, studio]};
        const session = await photos(t, {
            blocks: [hero, gallery, story, offers, occupied], writes: [[path, 200], [base + '/releases', 200]],
        });
        const {page, editor, ready, items, find, panel, stack, release, publish, preview} = session;
        const before = await stack();
        const custom = 'Lodge seen from the forest';
        await items.nth(4).press('Enter');
        await find('text').fill(custom);
        const {description, dialog, control, choices} = await replace(session);
        const title = 'Writing studio on the terrace';
        await find('text').fill(title);
        await find('reuse').press('Enter');
        assert.equal(await choices.count(), 4);
        assert.deepEqual(await choices.evaluateAll(nodes => nodes.map(el => el.disabled)), [false, true, false, true]);
        assert.ok(await control('confirm').isDisabled());
        await control('all').press('Enter');
        assert.equal(await control('status').textContent(), '2 selected');
        await page.keyboard.press('Escape');
        await dialog.waitFor({state: 'detached'});
        assert.ok(await find('reuse').evaluate(el => el.matches(':focus')));
        assert.equal(await find('apply').textContent(), 'Apply 2');
        await find('reuse').press('Enter');
        await choices.first().press('Space');
        await control('confirm').press('Enter');
        assert.ok(await find('restore').evaluate(el => el.matches(':focus')));
        assert.equal(await find('apply').textContent(), 'Apply 3');
        assert.equal(await find('caption').inputValue(), '');
        await find('restore').press('Enter');
        assert.equal(await find('caption').inputValue(), 'The west terrace');
        await items.first().press('Enter');
        await find('reuse').press('Enter');
        await control('all').press('Enter');
        await control('confirm').press('Enter');
        assert.equal(await find('apply').textContent(), 'Apply 4');
        await find('view').press('Enter');
        const frame = preview.frameLocator('iframe:visible');
        await frame.locator('main img').first().waitFor();
        assert.equal(await frame.locator('main img[src="' + origin + studio + '"]').count(), 4);
        assert.equal(await frame.getByText('The west terrace').count(), 0);
        await preview.locator('[data-photo-back]').press('Enter');
        assert.deepEqual(await stack(), before);
        await find('apply').press('Enter');
        await panel.waitFor({state: 'detached'});
        await ready();
        const after = structuredClone(before);
        after[0].image_url = studio;
        after[0].image_alt = title;
        delete after[0].image_focus;
        after[1].items[1] = studio;
        after[1].photo_settings[1] = {alt: description};
        after[2].image_alt = custom;
        after[3].items[0].image_url = studio;
        after[3].items[0].image_alt = description;
        delete after[3].items[0].image_focus;
        assert.deepEqual(await stack(), after);
        await editor.locator('[data-canvas-undo]').press('Enter');
        await ready();
        assert.deepEqual(await stack(), before);
        await editor.locator('[data-canvas-redo]').press('Enter');
        await ready();
        assert.deepEqual(await stack(), after);
        await publish();
        await release.locator('[data-release-action]').press('Enter');
        await release.locator('[data-release-state][data-confirmed]').waitFor();
        await release.locator('[data-release-review]').press('Enter');
        await page.waitForURL(origin + base + '/releases');
        await page.getByRole('checkbox', {name: 'I approve selecting this reviewed release.'}).check();
        await page.getByRole('button', {name: 'Publish checked release'}).click();
        await page.getByRole('status').waitFor();
        await page.goto(publicOrigin + '/');
        const target = await page.getByAltText(title, {exact: true}).getAttribute('src');
        assert.match(target, /media\/[0-9a-f]{64}\.webp$/);
        assert.equal(await page.locator('main img[src="' + target + '"]').count(), 4);
        assert.notEqual(await page.getByAltText(custom, {exact: true}).getAttribute('src'), target);
        assert.doesNotMatch(await page.content(), /The west terrace|data-reuse-|data:image\/webp/);
    });

    test('Replace other uses reflows at double text, cancels on touch and refuses a changed page', async t => {
        const session = await photos(t, {width: 320, touch: true, blocks: [hero, gallery, story]});
        const {page, find, stack} = session;
        const before = await stack();
        const {dialog, control, choices} = await replace(session, true);
        await find('reuse').tap();
        for (const [width, scale] of [[320, 100], [320, 200], [768, 200], [1440, 100], [390, 100]]) {
            await page.setViewportSize({width, height: 740});
            await page.evaluate(scale => document.documentElement.style.fontSize = scale + '%', scale);
            assert.deepEqual(await dialog.evaluate(el => [el, ...el.querySelectorAll('button, label, footer, header, figure')]
                .filter(n => n.scrollWidth > n.clientWidth + 1 || (n.matches('button, label') && n.offsetHeight < 44))
                .map(n => n.tagName)), [], width + ' at ' + scale + '%');
        }
        await choices.first().tap();
        await control('cancel').tap();
        assert.equal(await find('apply').textContent(), 'Apply 1');
        await find('reuse').tap();
        await control('all').tap();
        await page.locator('[name=access_revision]').evaluate(el => { el.value = '987654'; });
        await control('confirm').tap();
        assert.ok(await control('confirm').isDisabled());
        assert.match(await control('status').textContent(), /page changed/);
        await control('cancel').tap();
        assert.ok(await find('apply').isDisabled());
        assert.deepEqual(await stack(), before);
    });
}
