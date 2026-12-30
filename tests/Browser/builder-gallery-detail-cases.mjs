import assert from 'node:assert/strict';

export function registerGalleryDetailCases({test, open, gallery, mount, publicOrigin, publish, focused}) {
    test('Gallery detail opens a chosen photo, keeps keyboard position through resize and lets visitors inspect without advancing', async t => {
        const photos = ['studio-hero', 'studio-detail', 'stay-hero', 'stay-detail', 'table-detail', 'flowers-hero', 'bakery-hero'];
        const block = {...gallery, style: {expand_photos: true},
            items: photos.map(id => '/assets/builder-demos/' + id + '.webp'),
            photo_settings: photos.map((_, index) => ({alt: 'Scene ' + (index + 1),
                caption: index === 6 ? 'Behind the counter · <b>Morning</b> — ' + 'C'.repeat(320) : 'Stop ' + (index + 1)}))};
        const {page, call} = await open(t, [block]);
        await publish(page);
        const {context, unexpected} = await mount(t, call, {width: 390, js: true});
        const visitor = await context.newPage();
        visitor.setDefaultTimeout(8000);
        const errors = [];
        visitor.on('pageerror', error => errors.push(error.message));
        assert.equal((await visitor.goto(publicOrigin + '/')).status(), 200);
        const trigger = visitor.locator('.gallery-zoom').first();
        await trigger.press('Enter');
        const dialog = visitor.getByRole('dialog', {name: 'Full photos'});
        const strip = dialog.getByRole('group', {name: 'Choose a photo'});
        const current = strip.locator('button[aria-current=true]');
        const status = dialog.getByRole('status');
        const zoom = dialog.getByRole('switch', {name: 'Actual size'});
        const photo = dialog.locator('img:visible');
        const stage = dialog.getByRole('region', {name: /Actual size/});
        await current.press('End');
        await photo.waitFor();
        assert.ok(await focused(current));
        assert.equal(await status.textContent(), 'Photo 7 of 7');
        assert.equal(await photo.getAttribute('alt'), 'Scene 7');
        assert.equal(await dialog.locator('p').textContent(), block.photo_settings[6].caption);
        assert.equal(await strip.locator('button[tabindex="0"]').count(), 1);
        assert.equal(await strip.locator('b').count(), 0);
        await current.locator('canvas').waitFor();
        for (const [width, height, size] of [[844, 390, 200], [320, 740, 200], [390, 844, 100]]) {
            await visitor.setViewportSize({width, height});
            await visitor.evaluate(value => { document.documentElement.style.fontSize = value + '%'; }, size);
            await visitor.waitForFunction(() => {
                const active = document.querySelector('.gallery-strip [aria-current]');
                const item = active.getBoundingClientRect(), area = active.parentElement.getBoundingClientRect();
                // Rotating can move the active thumbnail into another row.
                // Wait for both scrolling axes to settle inside the strip.
                return item.left >= area.left - 1 && item.right <= area.right + 1
                    && item.top >= area.top - 1 && item.bottom <= area.bottom + 1;
            });
            assert.ok(await dialog.evaluate(el => el.scrollWidth <= el.clientWidth + 1));
            assert.ok(await focused(current));
            assert.ok(await dialog.evaluate(el => {
                const visible = node => {
                    const box = node.getBoundingClientRect();
                    return box.width > 0 && box.height > 0 && box.top >= 0 && box.bottom <= innerHeight + 1;
                };
                return visible(el.querySelector('img')) && visible(el.querySelector('.gallery-bar'))
                    && visible(el.querySelector('.gallery-strip [aria-current]'));
            }), 'Keep the photo and controls visible at ' + width);
        }
        const caption = dialog.getByRole('region', {name: 'Photo caption'});
        await caption.press('End');
        await visitor.waitForFunction(() => document.querySelector('.gallery-end > p').scrollTop > 0);
        assert.equal(await status.textContent(), 'Photo 7 of 7');
        await current.press('Home');
        assert.equal(await dialog.locator('p').evaluate(el => el.scrollTop), 0);
        await photo.waitFor();
        assert.equal(await photo.getAttribute('alt'), 'Scene 1');
        await zoom.press('Space');
        assert.equal(await zoom.getAttribute('aria-checked'), 'true');
        assert.ok(await focused(stage));
        assert.ok(await photo.evaluate(img => img.clientWidth === img.naturalWidth));
        const left = await stage.evaluate(el => el.scrollLeft);
        await stage.press('ArrowRight');
        await visitor.waitForFunction(x => document.querySelector('[data-actual]').scrollLeft > x, left);
        const box = await stage.boundingBox();
        const x = box.x + box.width / 2, y = box.y + box.height / 2;
        await visitor.mouse.move(x, y);
        await visitor.mouse.down();
        await visitor.mouse.move(x - 60, y, {steps: 5});
        await visitor.mouse.up();
        assert.ok(await stage.evaluate(el => el.scrollLeft) > left + 50);
        assert.equal(await status.textContent(), 'Photo 1 of 7');
        await stage.press('Enter');
        assert.equal(await zoom.getAttribute('aria-checked'), 'false');
        assert.ok(await focused(zoom));
        await photo.click();
        await stage.waitFor();
        await dialog.getByRole('button', {name: 'Next photo'}).press('Enter');
        await photo.waitFor();
        assert.equal(await zoom.getAttribute('aria-checked'), 'false');
        assert.equal(await status.textContent(), 'Photo 2 of 7');
        await strip.getByRole('button', {name: /Show photo 5 of 7/}).click();
        await photo.waitFor();
        assert.equal(await status.textContent(), 'Photo 5 of 7');
        assert.equal(await photo.getAttribute('alt'), 'Scene 5');
        await visitor.keyboard.press('Escape');
        await dialog.waitFor({state: 'detached'});
        assert.ok(await focused(trigger));
        assert.deepEqual(errors, []);
        assert.deepEqual(unexpected, []);

        const mobile = await mount(t, call, {width: 390, js: true, touch: true});
        const phone = await mobile.context.newPage();
        phone.on('pageerror', error => errors.push(error.message));
        phone.setDefaultTimeout(8000);
        assert.equal((await phone.goto(publicOrigin + '/')).status(), 200);
        await phone.locator('.gallery-zoom').first().tap();
        const reader = phone.getByRole('dialog', {name: 'Full photos'});
        await reader.getByRole('button', {name: /Show photo 4 of 7/}).tap();
        await reader.locator('img:visible').tap();
        await reader.getByRole('region', {name: /Actual size/}).waitFor();
        assert.equal(await reader.getByRole('status').textContent(), 'Photo 4 of 7');
        await reader.getByRole('switch', {name: 'Actual size'}).tap();
        assert.equal(await reader.getByRole('switch').getAttribute('aria-checked'), 'false');
        await reader.getByRole('button', {name: 'Close photo'}).tap();
        await reader.waitFor({state: 'detached'});
        assert.deepEqual(mobile.unexpected, []);
        assert.deepEqual(errors, []);
    });
}
