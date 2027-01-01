import {test} from 'node:test';
import assert from 'node:assert/strict';

export function registerSavedReviewCases({browser, directory, origin, fits, assertContrast}) {
    async function inspect(t, width = 1440) {
        const session = await directory(t, browser(), {width, theme: width <= 390 ? 'dark' : 'light'});
        const {page, dialog} = session;
        await page.goto(origin + '/dashboard');
        const recent = page.getByRole('region', {name: 'Recently updated pages'});
        await recent.scrollIntoViewIfNeeded();
        const open = recent.getByRole('button', {name: /Inspect saved page/});
        const switcher = recent.getByRole('combobox', {name: 'Choose a recent page'});
        await open.waitFor();
        await switcher.selectOption('1');
        await open.press('Enter');
        const jump = dialog.getByRole('combobox', {name: 'Jump to a section in the saved preview'});
        await jump.waitFor();
        const frame = dialog.locator('iframe');
        const controls = dialog.locator('.directory-lens');
        const stage = dialog.getByRole('region', {name: 'Scroll saved page'});
        const device = async name => {
            await dialog.getByRole('button', {name, exact: true}).press('Space');
            await dialog.locator('.directory-stage[aria-busy=true]').waitFor({state: 'detached'});
        };
        const zoom = key => controls.locator('[data-zoom=' + key + ']');
        const guide = stage.locator('.directory-highlight');
        return {...session, open, switcher, frame, controls, stage, jump, device, zoom, guide};
    }

    async function reviewPhotos(t, width = 1200) {
        const session = await directory(t, browser(), {width, theme: width <= 390 ? 'dark' : 'light'});
        const {fixture, page, dialog, cards} = session;
        await fixture({control: 'photo-review'});
        await page.goto(origin + '/websites?view=pages');
        const card = cards.getByRole('article', {name: 'Home Fern & Field #10'});
        await card.getByRole('button', {name: /Preview/}).press('Enter');
        const jump = dialog.getByRole('combobox', {name: 'Jump to a section in the saved preview'});
        await jump.waitFor();
        const photos = dialog.getByRole('combobox', {name: 'Choose a photo in this section'});
        const edit = dialog.locator('[data-section-edit]');
        const guide = dialog.locator('.directory-highlight');
        const frame = dialog.locator('iframe');
        return {...session, jump, photos, edit, guide, frame};
    }

    test('Saved review keeps a repeated gallery photo through reading mode and opens its exact caption', async t => {
        const {page, jump, dialog, photos, edit, previews, shot} = await reviewPhotos(t, 320);
        const before = previews.slice();
        await jump.selectOption('1');
        await photos.selectOption('2');
        const target = '/services/10/builder/pages/1#design-3-review-5-photo-2';
        const hide = dialog.getByRole('button', {name: 'Hide preview tools'});
        const show = dialog.getByRole('button', {name: 'Show preview tools'});
        const reachable = el => {
            const {width, height} = el.getBoundingClientRect();
            return width >= 44 && height >= 44;
        };
        await page.evaluate(() => { document.documentElement.style.fontSize = '200%'; });
        assert.equal(await edit.getAttribute('href'), target);
        assert.ok(await hide.evaluate(reachable));
        await hide.press('Space');
        await show.waitFor();
        assert.ok(await photos.isHidden());
        assert.ok(await show.evaluate(reachable));
        assert.equal(await edit.getAttribute('href'), target);
        await fits(page);
        await shot('read-gallery');
        await show.press('Escape');
        await photos.waitFor();
        assert.equal(await photos.inputValue(), '2');
        await hide.press('Enter');
        assert.equal(await edit.getAttribute('href'), target);
        assert.deepEqual(previews, before);
        await edit.press('Enter');
        const panel = page.locator('dialog.image-review[open]');
        await panel.locator('[data-images-text]:enabled').waitFor();
        assert.equal(await panel.locator('[data-images-caption]').inputValue(), 'Oak & linen / detail');
    });

    test('Saved review opens the precise repeated photo by keyboard from Pages, skipping drafts and viewer copies', async t => {
        const {page, jump, dialog, photos, edit, frame, previews, shot} = await reviewPhotos(t, 320);
        const before = previews.slice();
        assert.ok(await frame.evaluate(el => el.inert && el.sandbox.value === 'allow-same-origin'));
        assert.doesNotMatch(await jump.textContent(), /Private sketches/);
        await jump.selectOption('1');
        assert.equal(await edit.getAttribute('href'), '/services/10/builder/pages/1#design-3-review-5');
        assert.deepEqual(await photos.locator('option').allTextContents(), [
            'Choose a photo', '1 · East window', '2 · Oak & linen / detail', '3 · Plant by a window',
        ]);
        await jump.press('Tab');
        assert.ok(await photos.evaluate(el => el.matches(':focus')));
        await photos.press('ArrowDown');
        await photos.press('ArrowDown');
        assert.equal(await edit.getAttribute('href'), '/services/10/builder/pages/1#design-3-review-5-photo-2');
        assert.match(await edit.innerText(), /Edit photo 2/);
        await assertContrast(page, '.directory-dialog[open] [data-section-edit] span', 1);
        await fits(page);
        await shot('selected-gallery');
        await page.evaluate(() => { document.documentElement.style.fontSize = '200%'; });
        await page.waitForFunction(() => {
            const stage = document.querySelector('.directory-stage');
            return stage && stage.querySelector('iframe').parentElement.offsetWidth <= stage.clientWidth;
        });
        await fits(page);
        const preview = dialog.locator('.directory-stage');
        assert.ok(await preview.evaluate(stage => stage.getBoundingClientRect().top < window.innerHeight - 100),
            'The selected photo should still be visible below the enlarged toolbar');
        await shot('enlarged-gallery');
        await shot('preview');
        assert.deepEqual(previews, before);
        await photos.press('Tab');
        assert.ok(await edit.evaluate(el => el.matches(':focus')));
        await edit.press('Enter');
        const panel = page.locator('dialog.image-review[open]');
        await panel.locator('[data-images-text]:enabled').waitFor();
        assert.equal(await page.locator('#visual-section').inputValue(), '2');
        assert.equal(await panel.locator('[data-images-list] button[aria-pressed=true]').count(), 1);
        assert.equal(await panel.locator('[data-images-caption]').inputValue(), 'Oak & linen / detail');
        assert.equal(await panel.locator('[data-images-text]').inputValue(), 'Table and bench');
    });

    test('Saved review picks the visible photo on scaled paper, holds it through zoom and clears it when changing section', async t => {
        const {page, dialog, jump, photos, edit, guide, frame, previews, shot} = await reviewPhotos(t);
        const before = previews.slice();
        const tile = frame.contentFrame().locator('.gallery-grid .gallery-card > img').nth(1);
        await jump.selectOption('1');
        const box = await tile.boundingBox();
        await page.mouse.click(box.x + box.width / 2, box.y + box.height / 2);
        assert.equal(await edit.getAttribute('href'), '/services/10/builder/pages/1#design-3-review-5-photo-2');
        assert.equal(await photos.inputValue(), '2');
        await assertContrast(page, '.directory-dialog[open] [data-section-edit] span', 1);
        await dialog.locator('[data-zoom=in]').press('Enter');
        await dialog.getByRole('button', {name: 'Phone', exact: true}).press('Enter');
        await dialog.locator('.directory-stage[aria-busy=true]').waitFor({state: 'detached'});
        await guide.waitFor();
        await page.waitForFunction(() => {
            const photo = document.querySelector('dialog[open] iframe').contentDocument.querySelectorAll('.gallery-card > img')[1];
            const rect = photo.getBoundingClientRect();
            const marker = document.querySelector('.directory-highlight');
            const scale = parseFloat(marker.parentElement.querySelector('iframe').style.transform.slice(6));
            return Math.abs(marker.offsetTop - scale * rect.top) <= 2 && Math.abs(marker.offsetWidth - scale * rect.width) <= 2;
        });
        assert.equal(await photos.inputValue(), '2');
        await shot('phone-paper');
        await shot('preview');
        await photos.selectOption('');
        assert.equal(await edit.getAttribute('href'), '/services/10/builder/pages/1#design-3-review-5');
        await jump.selectOption('2');
        assert.deepEqual(await photos.locator('option').allTextContents(), ['Choose a photo', '1 · Drawing', '2 · Weaving']);
        await photos.selectOption('2');
        assert.equal(await edit.getAttribute('href'), '/services/10/builder/pages/1#design-4-review-5-photo-2');
        await jump.selectOption('3');
        assert.equal(await photos.inputValue(), '');
        await photos.selectOption('1');
        assert.equal(await edit.getAttribute('href'), '/services/10/builder/pages/1#design-5-review-5-photo-1');
        await jump.selectOption('');
        assert.ok(await photos.isHidden() && await edit.isHidden());
        assert.deepEqual(previews, before);
    });

    test('Saved review rejects stale photo links and never reuses the index in the new revision', async t => {
        const {page, fixture, jump, photos, edit} = await reviewPhotos(t);
        await jump.selectOption('0');
        await photos.selectOption('1');
        assert.equal(await edit.getAttribute('href'), '/services/10/builder/pages/1#design-1-review-5-photo-1');
        await fixture({control: 'peer'});
        await edit.press('Enter');
        const stale = page.locator('[data-canvas-error]:visible');
        await stale.waitFor();
        assert.match(await stale.innerText(), /page changed after this preview/);
        assert.equal(await page.locator('dialog.image-review[open]').count(), 0);
        assert.ok(await page.locator('#visual-section').isHidden());
    });

    test('Saved review finds a unique caption or description locally and keeps ambiguous hits at section level', async t => {
        const {page, dialog, photos, edit, previews} = await reviewPhotos(t, 768);
        const before = previews.slice();
        const input = dialog.getByRole('searchbox');
        await dialog.getByRole('button', {name: 'Find on saved page'}).press('Enter');
        await input.fill('  TABLE and   BENCH ');
        assert.equal(await photos.inputValue(), '2');
        assert.equal(await edit.getAttribute('href'), '/services/10/builder/pages/1#design-3-review-5-photo-2');
        await input.fill('linen / detail');
        assert.equal(await photos.inputValue(), '2');
        await input.fill('window');
        assert.equal(await photos.inputValue(), '');
        assert.equal(await edit.getAttribute('href'), '/services/10/builder/pages/1#design-3-review-5');
        await input.fill('Oak & linen');
        assert.equal(await photos.inputValue(), '');
        await input.fill('Private sketches');
        assert.ok(await photos.isHidden() && await edit.isHidden());
        assert.equal(await dialog.locator('#section-find span').innerText(), 'No sections found');
        await input.fill('East window');
        assert.equal(await photos.inputValue(), '1');
        await input.press('Escape');
        assert.ok(await dialog.getByRole('button', {name: 'Find on saved page'}).evaluate(el => el.matches(':focus')));
        await dialog.getByRole('button', {name: 'Close', exact: true}).press('Enter');
        await page.locator('.directory-dialog iframe').waitFor({state: 'detached'});
        assert.equal(await page.locator('[data-review-photos] option').count(), 0);
        assert.equal(await page.locator('[data-section-edit]').getAttribute('href'), null);
        assert.deepEqual(previews, before);
    });

    test('Saved review saves one occurrence and confirms the revised caption through a fresh website preview', async t => {
        const {page, jump, photos, edit, fixture, cards, dialog} = await reviewPhotos(t);
        await jump.selectOption('1');
        await photos.selectOption('2');
        await edit.press('Enter');
        const panel = page.locator('dialog.image-review[open]');
        await panel.locator('[data-images-caption]:enabled').fill('Worktable after lunch');
        await panel.locator('[data-images-apply]').press('Enter');
        await panel.waitFor({state: 'detached'});

        // Only this deliberate save may write. Keep the shared directory fixture
        // read-only before and after it, including every canvas render.
        const path = '/services/10/builder/pages/1';
        let receipt;
        await page.route(origin + path, async route => {
            const request = route.request();
            assert.equal(request.method(), 'POST');
            receipt = await fixture({
                path, save: request.postData(), accept: request.headers().accept,
            });
            await route.fulfill({body: receipt.body, headers: receipt.headers, status: receipt.status});
        }, {times: 1});
        await page.locator('[data-canvas-save]').press('Enter');
        await page.locator('[data-canvas-save-state][data-state=saved]').waitFor();
        assert.equal(receipt.status, 200);
        assert.ok(receipt.writes > 0);

        await page.goto(origin + '/websites?view=pages');
        const card = cards.getByRole('article', {name: 'Home Fern & Field #10'});
        await card.getByRole('button', {name: /Preview/}).press('Enter');
        await jump.selectOption('1');
        assert.deepEqual(await photos.locator('option').allTextContents(), [
            'Choose a photo', '1 · East window', '2 · Worktable after lunch', '3 · Plant by a window',
        ]);
        await photos.selectOption('2');
        assert.equal(await edit.getAttribute('href'), path + '#design-3-review-6-photo-2');
        const grid = dialog.frameLocator('iframe').locator('.gallery-grid');
        assert.deepEqual(await grid.locator('.gallery-caption').allTextContents(), ['East window', 'Worktable after lunch']);
        assert.deepEqual(await grid.locator('.gallery-card > img').evaluateAll(items => items.map(item => item.alt)),
            ['Window at sunrise', 'Table and bench', 'Plant by a window']);
    });

    for (const control of ['expired-support', 'admin-preview']) {
        test('Saved review withholds photo targets during ' + control, async t => {
            const {fixture} = await directory(t, browser());
            await fixture({control: 'photo-review'});
            const path = '/services/10/builder/pages/1/preview?embedded=1&reviewed_revision=5&preview_from=';
            const direct = await fixture({path: path + 'pages'});
            assert.equal(direct.status, 200);
            assert.match(direct.body, /data-edit-position="3"/);
            for (const from of ['dashboard', 'pages', 'websites']) {
                // The router clears a rejected support session on each request.
                await fixture({control});
                const preview = await fixture({path: path + from});
                if (control === 'expired-support') {
                    assert.equal(preview.status, 403);
                    assert.match(preview.body, /support is no longer authorized/);
                } else {
                    assert.equal(preview.status, from === 'websites' ? 200 : 404);
                }
                assert.equal(preview.writes, 0);
                assert.doesNotMatch(preview.body, /Private sketches|data-edit-position/);
            }
        });
    }

    test('Saved review hands a Dashboard hero to Page images without loading another preview', async t => {
        const {page, jump, dialog, previews, frame} = await inspect(t, 390);
        const before = previews.slice();
        await jump.selectOption('0');
        const photos = dialog.getByRole('combobox', {name: 'Choose a photo in this section'});
        assert.match(await photos.textContent(), /turquoise wave/);
        await photos.selectOption('1');
        const edit = dialog.getByRole('link', {name: /Edit photo 1/});
        assert.equal(await edit.getAttribute('href'), '/services/9/builder/pages/3#design-1-review-4-photo-1');
        await jump.selectOption('1');
        assert.ok(await photos.isHidden());
        await jump.selectOption('0');
        assert.equal(await photos.inputValue(), '');
        await photos.selectOption('1');
        assert.deepEqual(previews, before);
        assert.ok(await frame.evaluate(el => el.inert));
        await edit.press('Enter');
        const panel = page.locator('dialog.image-review[open]');
        await panel.locator('[data-images-text]:enabled').waitFor();
        assert.match(await panel.locator('[data-images-text]').inputValue(), /turquoise wave/);
    });

    test('Saved review distinguishes the exposed hero image from its overlapping call to action', async t => {
        const {page, dialog, frame, device, zoom, previews} = await inspect(t, 390);
        const before = previews.slice();
        await device('Desktop');
        await zoom('fit').press('Enter');
        const hero = frame.contentFrame().locator('main > section[data-builder-block]').first();
        const image = await hero.locator('.hero-image > img').boundingBox();
        const button = await hero.locator('a[href="#contact"]').boundingBox();
        const edit = dialog.locator('[data-section-edit]');
        assert.ok(button.y < image.y + image.height && button.y >= image.y);
        await page.mouse.click(image.x + image.width / 2, image.y + image.height / 2);
        assert.equal(await edit.getAttribute('href'), '/services/9/builder/pages/3#design-1-review-4-photo-1');
        const link = hero.locator('a[href="#contact"]');
        const target = await link.boundingBox();
        assert.ok(await link.evaluate(el => {const r=el.getBoundingClientRect();return el.contains(el.ownerDocument.elementFromPoint(r.left+r.width/2,r.top+r.height/2));}));
        await page.mouse.click(target.x + target.width / 2, target.y + target.height / 2);
        assert.equal(await edit.getAttribute('href'), '/services/9/builder/pages/3#design-1-review-4');
        // A visible CTA can extend past its section border at some responsive
        // sizes. Reproduce the overlap deterministically inside this fixture.
        await link.evaluate(el => {
            const section=el.closest('section[data-builder-block]');
            const next=section.nextElementSibling.getBoundingClientRect(),r=el.getBoundingClientRect();
            section.style.position='relative'; section.style.zIndex='10'; section.style.overflow='visible';
            for(let n=el.parentElement;n&&n!==section;n=n.parentElement)n.style.overflow='visible';
            el.style.position='relative'; el.style.zIndex='20'; el.style.transform='translateY('+(next.top+8-r.top)+'px)';
        });
        const exposed = await link.evaluate(el => {const r=el.getBoundingClientRect();const hit=el.ownerDocument.elementFromPoint(r.left+r.width/2,r.top+r.height/2);return {hit:el.contains(hit),y:r.top+r.height/2,heroBottom:el.closest('section[data-builder-block]').getBoundingClientRect().bottom};});
        assert.ok(exposed.hit && exposed.y>=exposed.heroBottom,'visible CTA overlaps following section');
        const overlap = await link.boundingBox();
        await page.mouse.click(overlap.x+overlap.width/2,overlap.y+overlap.height/2);
        assert.equal(await edit.getAttribute('href'), '/services/9/builder/pages/3#design-1-review-4');
        assert.equal(page.url(), origin + '/dashboard');
        assert.deepEqual(previews, before);
    });

    test('Saved review selects the visible block on scaled paper without following a visitor link or turning a pan into a click', async t => {
        const {page, dialog, jump, frame, stage, zoom, device, guide, previews} = await inspect(t, 390);
        const before = previews.slice();
        const edit = dialog.getByRole('link', {name: /Edit section/});
        await device('Desktop');
        await zoom('fit').press('Enter');
        const button = frame.contentFrame().locator('main > section[data-builder-block] a[href="#contact"]').first();
        const box = await button.boundingBox();
        assert.ok(box && box.height > 0);
        await page.mouse.click(box.x + box.width / 2, box.y + box.height / 2);
        await guide.waitFor();
        assert.equal(await jump.inputValue(), '0');
        assert.equal(await edit.getAttribute('href'), '/services/9/builder/pages/3#design-1-review-4');
        assert.equal(page.url(), origin + '/dashboard');
        await jump.selectOption('');
        await zoom('actual').press('Enter');
        await dialog.locator('.directory-stage[data-pan]').waitFor();
        const bounds = await stage.boundingBox();
        await page.mouse.move(bounds.x + 250, bounds.y + 90);
        await page.mouse.down();
        await page.mouse.move(bounds.x + 110, bounds.y + 90, {steps: 5});
        await page.mouse.up();
        assert.ok(await stage.evaluate(el => el.scrollLeft > 80));
        assert.ok(await edit.isHidden());
        assert.deepEqual(previews, before);
    });

    test('Saved review finds body text, prices and photo descriptions locally and drops the query on close', async t => {
        const {page, dialog, jump, previews, switcher, open, guide} = await inspect(t, 320);
        const before = previews.slice();
        const toggle = dialog.getByRole('button', {name: 'Find on saved page'});
        const input = dialog.getByRole('searchbox');
        const edit = dialog.getByRole('link', {name: /Edit section/});
        await toggle.press('Enter');
        assert.ok(await input.evaluate(el => el.matches(':focus')));
        await input.fill('  WETSUIT  ');
        assert.equal(await jump.inputValue(), '1');
        assert.equal(await dialog.locator('#section-find span').innerText(), '1 of 2');
        await input.press('Enter');
        assert.equal(await jump.inputValue(), '2');
        assert.equal(await edit.getAttribute('href'), '/services/9/builder/pages/3#design-3-review-4');
        await input.press('Shift+Enter');
        assert.equal(await jump.inputValue(), '1');
        await dialog.getByRole('button', {name: 'Next matching section'}).press('Space');
        assert.equal(await jump.inputValue(), '2');
        await input.fill('turquoise wave');
        assert.equal(await jump.inputValue(), '0');
        await input.fill('$160');
        assert.equal(await jump.inputValue(), '1');
        await input.fill('cafe\u0301');
        assert.equal(await jump.inputValue(), '2');
        for (const size of ['100%', '200%']) {
            await page.evaluate(size => document.documentElement.style.fontSize = size, size);
            await page.waitForFunction(() => {
                const stage = document.querySelector('.directory-stage');
                return stage.firstElementChild.offsetWidth === stage.clientWidth;
            });
            await fits(page);
            assert.ok(await edit.evaluate(el => el.offsetHeight >= 44 && el.scrollWidth <= el.clientWidth + 1));
        }
        await input.fill('Missing <heading>');
        assert.ok(await edit.isHidden());
        assert.ok(await guide.isHidden());
        assert.equal(await dialog.locator('#section-find span').innerText(), 'No sections found');
        await input.press('Escape');
        assert.ok(await toggle.evaluate(el => el.matches(':focus')));
        await toggle.press('Enter');
        await input.fill('yellow boards');
        assert.deepEqual(previews, before);
        await dialog.getByRole('button', {name: 'Close', exact: true}).press('Enter');
        await page.locator('.directory-dialog iframe').waitFor({state: 'detached'});
        await switcher.selectOption('2');
        await page.locator('.dashboard-recent-cover').scrollIntoViewIfNeeded();
        await open.press('Enter');
        await toggle.press('Enter');
        assert.equal(await input.inputValue(), '');
        assert.ok(await edit.isHidden());
        await input.fill('yellow boards');
        assert.equal(await dialog.locator('#section-find span').innerText(), 'No sections found');
    });

    test('Saved review limits editing positions to direct customers on current, unrestricted previews', async t => {
        const {fixture} = await directory(t, browser());
        const path = '/services/10/builder/pages/1/preview?embedded=1&reviewed_revision=3&preview_from=websites';
        for (const url of [path.replace('embedded=1&', ''), path.replace('reviewed_revision=3&', ''), path.replace('websites', 'other')]) {
            const response = await fixture({path: url});
            assert.equal(response.status, 200);
            assert.doesNotMatch(response.body, /data-edit-position/);
        }
        await fixture({control: 'members'});
        const gated = await fixture({path});
        assert.equal(gated.status, 200);
        assert.match(gated.body, /Join the flower club/);
        assert.doesNotMatch(gated.body, /data-edit-position/);
        await fixture({control: 'revoke'});
        const withdrawn = await fixture({path});
        assert.equal(withdrawn.status, 404);
        assert.doesNotMatch(withdrawn.body, /Join the flower club|data-edit-position/);
        assert.equal(withdrawn.writes, 0);
    });

    test('Saved review opens the selected dashboard section on the exact page and revision with the keyboard', async t => {
        const {page, dialog, jump, frame, device, guide} = await inspect(t);
        const edit = dialog.getByRole('link', {name: /Edit section/});
        assert.ok(await edit.isHidden());
        await jump.selectOption('1');
        await device('Tablet');
        await guide.waitFor();
        assert.ok(await frame.evaluate(el => el.inert));
        assert.equal(await edit.getAttribute('href'), '/services/9/builder/pages/3#design-2-review-4');
        await jump.press('Tab');
        assert.ok(await edit.evaluate(el => document.activeElement === el));
        await edit.press('Enter');
        const picker = page.locator('#visual-section');
        await picker.waitFor();
        assert.equal(await picker.inputValue(), '1');
        assert.match(await picker.locator('option:checked').textContent(), /coming with you/i);
        await page.locator('[data-canvas-preview][aria-busy=false] iframe:visible').waitFor();
    });

    test('Saved review skips a private block and opens the original position from a narrow page preview', async t => {
        const {page, cards, dialog, fixture} = await directory(t, browser(), {width: 320, theme: 'dark'});
        await fixture({control: 'private-block'});
        await page.goto(origin + '/websites?view=pages');
        const card = cards.getByRole('article', {name: 'Home Fern & Field #10'});
        await card.scrollIntoViewIfNeeded();
        await card.getByRole('button', {name: /Preview/}).press('Enter');
        const jump = dialog.getByRole('combobox');
        await jump.waitFor();
        const blocks = dialog.frameLocator('iframe').locator('main > section[data-builder-block]');
        assert.doesNotMatch(await dialog.frameLocator('iframe').locator('body').innerText(), /Hidden plans|Not for the visitor/);
        assert.equal(await blocks.nth(1).getAttribute('data-edit-position'), '3');
        await jump.selectOption('1');
        const edit = dialog.getByRole('link', {name: /Edit section/});
        assert.equal(await edit.getAttribute('href'), '/services/10/builder/pages/1#design-3-review-5');
        await fits(page);
        await edit.press('Enter');
        const picker = page.locator('#visual-section');
        await picker.waitFor();
        assert.equal(await picker.inputValue(), '2');
        await page.locator('[data-canvas-preview][aria-busy=false] iframe:visible').waitFor();
    });

    test('Saved review refuses stale positions after a peer save and ordinary previews omit editing metadata', async t => {
        const {page, dialog, open, fern, fixture} = await directory(t, browser());
        const path = '/services/10/builder/pages/1/preview?embedded=1&reviewed_revision=3';
        const plain = await fixture({path});
        assert.equal(plain.status, 200);
        assert.doesNotMatch(plain.body, /data-edit-position/);
        await page.goto(origin + '/websites');
        await fern.scrollIntoViewIfNeeded();
        await open.press('Enter');
        await dialog.getByRole('combobox').selectOption('0');
        const edit = dialog.getByRole('link', {name: /Edit section/});
        assert.equal(await edit.getAttribute('href'), '/services/10/builder/pages/1#design-1-review-3');
        await fixture({control: 'peer'});
        await edit.press('Enter');
        const stale = page.locator('[data-canvas-error]:visible');
        await stale.waitFor();
        assert.match(await stale.innerText(), /page changed after this preview/);
        assert.ok(await page.locator('#visual-section').isHidden());
    });

    test('Saved review holds the exact section across device switches, resizing and zoom on a single revision', async t => {
        const {page, dialog, previews, frame, controls, stage, jump, device, zoom, guide} = await inspect(t);
        assert.equal(await dialog.locator('h2').innerText(), 'Home · West Pier Surf');
        assert.equal(await jump.locator('option').count(), 6);
        const before = previews.slice();
        const original = await frame.elementHandle();
        await jump.focus();
        await jump.press('ArrowDown');
        await jump.press('ArrowDown');
        assert.match(await jump.locator('option:checked').textContent(), /coming with you/);
        for (const [label, pixels] of [['Phone', 390], ['Tablet', 768], ['Desktop', 1200]]) {
            await device(label);
            assert.equal(await controls.locator('[data-preview-width]').textContent(), pixels + ' px');
            assert.equal(await frame.contentFrame().locator('html').evaluate(el => el.clientWidth), pixels);
            assert.ok(await guide.isVisible());
            assert.ok(await stage.evaluate(el => Math.abs(el.scrollTop - el.querySelector('.directory-highlight').offsetTop) <= 1));
            const position = await frame.contentFrame().locator('.builder-pricing').evaluate(el => el.getBoundingClientRect().top);
            assert.ok(Math.abs(await guide.evaluate(el => el.offsetTop) - position) < 2);
        }
        await zoom('in').press('Enter');
        assert.equal(await zoom('actual').textContent(), '125%');
        await page.setViewportSize({width: 390, height: 844});
        await zoom('fit').press('Enter');
        assert.equal(await zoom('fit').getAttribute('aria-pressed'), 'true');
        assert.equal(await zoom('out').getAttribute('aria-disabled'), 'true');
        assert.equal(await jump.inputValue(), '1');
        await device('Phone');
        assert.equal(await jump.inputValue(), '1');
        await fits(page);
        assert.ok(await original.evaluate(el => el.isConnected && el.inert));
        assert.deepEqual(previews, before);
        assert.equal(await dialog.locator('footer .btn').getAttribute('href'), '/services/9/builder/pages/3#design');
    });

    test('Saved review follows manual reading inside a reflowing section and permits native keyboard scroll', async t => {
        const {page, frame, stage, jump, device, guide} = await inspect(t);
        const pricing = frame.contentFrame().locator('.builder-pricing');
        const point = () => pricing.evaluate(el => {
            const bounds = el.getBoundingClientRect();
            return bounds.top + bounds.height / 3;
        });
        await jump.selectOption('3');
        await stage.evaluate((el, y) => el.scrollTop = y, await point());
        await guide.waitFor({state: 'hidden'});
        assert.equal(await jump.inputValue(), '1');
        for (const name of ['Phone', 'Tablet', 'Desktop']) {
            await device(name);
            const top = await stage.evaluate(el => el.scrollTop);
            assert.ok(Math.abs(top - await point()) <= 3, name);
            assert.ok(await guide.isHidden());
        }
        await stage.focus();
        await stage.press('Home');
        await page.waitForFunction(() => document.querySelector('.directory-stage').scrollTop === 0);
        await device('Phone');
        assert.equal(await jump.inputValue(), '');
        assert.equal(await stage.evaluate(el => el.scrollTop), 0);
    });

    test('Saved review pans with a mouse, caps magnification and drops the prior site on close', async t => {
        const {page, dialog, open, frame, stage, controls, switcher, jump, zoom, device} = await inspect(t, 390);
        await jump.selectOption('1');
        await device('Desktop');
        await zoom('actual').click();
        assert.equal(await zoom('actual').innerText(), '100%');
        const bounds = await stage.boundingBox();
        const y = bounds.y + bounds.height / 2;
        await page.mouse.move(bounds.x + 190, y);
        await page.mouse.down();
        await page.mouse.move(bounds.x + 70, y - 60, {steps: 3});
        await page.mouse.up();
        assert.ok(await stage.evaluate(el => el.scrollLeft >= 115));
        assert.equal(await frame.getAttribute('width'), '1200');
        for (let i = 0; i < 5; i++) await zoom('in').press('Space');
        assert.equal(await zoom('actual').innerText(), '200%');
        assert.equal(await zoom('in').getAttribute('aria-disabled'), 'true');
        await zoom('out').press('Space');
        assert.equal(await zoom('actual').innerText(), '175%');
        await page.keyboard.press('Escape');
        await page.locator('.directory-dialog iframe').waitFor({state: 'detached'});
        assert.ok(await open.evaluate(el => el.matches(':focus')));
        assert.equal(await page.locator('.directory-dialog option,.directory-highlight').count(), 0);
        await switcher.selectOption('2');
        await open.press('Enter');
        await controls.waitFor();
        assert.match(await dialog.locator('h2').innerText(), /Fern & Field/);
        assert.doesNotMatch(await jump.textContent(), /coming with you/);
        assert.equal(await jump.inputValue(), '');
        assert.equal(await zoom('fit').getAttribute('aria-pressed'), 'true');
        assert.deepEqual(await stage.evaluate(el => [el.scrollTop, el.scrollLeft]), [0, 0]);
    });

    test('Saved review remembers a device chosen during loading and never shows the previous selection on failure', async t => {
        const {page, open, dialog, device, jump, zoom, frame, fixture, controls} = await inspect(t);
        await jump.selectOption('2');
        await zoom('in').press('Enter');
        await page.keyboard.press('Escape');
        await page.locator('.directory-dialog iframe').waitFor({state: 'detached'});
        let resume;
        const delay = new Promise(resolve => { resume = resolve; });
        const url = '**/preview?*preview_from=dashboard';
        await page.route(url, async route => {
            await delay;
            const path = new URL(route.request().url());
            assert.equal(path.origin, origin);
            const result = await fixture({path: path.pathname + path.search});
            assert.equal(result.writes, 0);
            await route.fulfill({body: result.body, headers: result.headers, status: result.status, contentType: 'text/html'});
        }, {times: 1});
        const pending = page.waitForRequest(url);
        try {
            await open.press('Enter');
            await pending;
            await device('Phone');
            assert.ok(await controls.isHidden());
            assert.equal(await dialog.getByRole('link').count(), 0);
        } finally { resume(); }
        await jump.waitFor();
        assert.equal(await frame.getAttribute('width'), '390');
        assert.equal(await jump.inputValue(), '');
        await page.keyboard.press('Escape');
        await page.locator('.directory-dialog iframe').waitFor({state: 'detached'});
        await fixture({control: 'signed-out'});
        await open.press('Enter');
        await dialog.getByText(/Preview unavailable/).waitFor();
        assert.ok(await controls.isHidden());
        assert.equal(await dialog.locator('.directory-lens option, iframe, .directory-highlight').count(), 0);
        assert.equal(await dialog.getByRole('link').count(), 0);
    });

    test('Saved review makes room for the page without losing the section, device or private search', async t => {
        const {page, dialog, frame, stage, jump, open, zoom, previews, fixture} = await inspect(t, 320);
        const hide = dialog.getByRole('button', {name: 'Hide preview tools'});
        const show = dialog.getByRole('button', {name: 'Show preview tools'});
        const edit = dialog.getByRole('link', {name: /Edit section/});
        const before = previews.slice();
        await page.setViewportSize({width: 320, height: 640});
        await dialog.locator('[data-zoom="fit"][aria-pressed="true"]').waitFor();
        await jump.selectOption('1');
        await zoom('actual').press('Space');
        await dialog.locator('[data-zoom="fit"][aria-pressed="false"]').waitFor();
        const section = '/services/9/builder/pages/3#design-2-review-4';
        assert.equal(await edit.getAttribute('href'), section);
        await dialog.getByRole('button', {name: 'Find on saved page'}).press('Enter');
        const search = dialog.getByRole('searchbox');
        await search.fill('coming with you');
        await edit.waitFor();
        for (const [width, height, font] of [[320,640,100], [320,640,200], [844,390,100], [1200,800,100]]) {
            await page.setViewportSize({width, height});
            await page.evaluate(size => document.documentElement.style.fontSize = size + '%', font);
            await hide.press('Space');
            await show.waitFor();
            assert.ok(await show.evaluate(el => el === document.activeElement));
            assert.equal(await show.getAttribute('aria-expanded'), 'false');
            assert.ok(await search.isHidden());
            assert.equal(await frame.getAttribute('width'), '390');
            assert.equal(await frame.getAttribute('sandbox'), 'allow-same-origin');
            assert.equal(await frame.getAttribute('inert'), '');
            assert.equal(await edit.getAttribute('href'), section);
            assert.ok(await edit.isVisible());
            const paper = await stage.boundingBox();
            assert.ok(paper.y >= -1 && paper.y + paper.height <= height + 1, JSON.stringify(paper));
            assert.ok(paper.height >= height * .55, JSON.stringify(paper));
            assert.ok(await dialog.evaluate(el => el.scrollWidth <= el.clientWidth + 1));
            await show.press('Escape');
            await hide.waitFor();
            assert.ok(await hide.evaluate(el => el === document.activeElement));
            assert.equal(await search.inputValue(), 'coming with you');
            assert.equal(await edit.getAttribute('href'), section);
            assert.equal(await zoom('fit').getAttribute('aria-pressed'), 'false');
        }
        assert.deepEqual(previews, before);
        await hide.press('Enter');
        await dialog.getByRole('button', {name: 'Close', exact: true}).press('Enter');
        await open.press('Enter');
        await hide.waitFor();
        assert.equal(await hide.getAttribute('aria-expanded'), 'true');
        assert.ok(await edit.isHidden());
        assert.equal(await dialog.locator('#section-find input').inputValue(), '');
        assert.equal((await fixture({path:'/dashboard'})).writes, 0);
    });

    test('Saved review fits a narrow toolbar, landscape, enlarged text and forced colors', async t => {
        const {page, controls, zoom, jump} = await inspect(t, 320);
        for (const [width, height, scale] of [[320,568,1], [768,540,1], [320,680,2], [390,840,2], [1200,840,1]]) {
            await page.setViewportSize({width,height});
            await page.emulateMedia({forcedColors: width === 1200 ? 'active' : 'none'});
            await page.evaluate(scale => document.documentElement.style.fontSize = scale * 100 + '%', scale);
            await zoom('fit').press('Enter');
            await fits(page);
            assert.ok(await jump.evaluate(el => el.clientHeight >= 40));
            assert.deepEqual(await controls.locator('button').evaluateAll(nodes => nodes
                .filter(el => el.scrollWidth > el.clientWidth + 1 || el.getBoundingClientRect().height < 44)
                .map(el => el.dataset.zoom)), []);
            if (scale === 1) assert.ok(await controls.locator('[role=group]').evaluate(el => el.clientHeight <= 46));
        }
    });
}
