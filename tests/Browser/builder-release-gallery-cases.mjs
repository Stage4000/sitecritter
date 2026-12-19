import assert from 'node:assert/strict';

export function registerReleaseGalleryCases({test, session, origin, base, save, review, endpoint, token}) {
    const view = (page, size) => page.locator('[data-release-view="' + size + '"]');
    const tile = (page, id) => page.locator('[data-release-page="' + id + '"]');
    const focused = el => el.evaluate(node => node === document.activeElement);
    const fits = async page => {
        assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
        assert.deepEqual(await page.locator('.release-pages button:visible, .release-page-actions a:visible').evaluateAll(
            controls => controls.filter(el => {
                const box = el.getBoundingClientRect();
                return box.width < 44 || box.height < 44 || box.left < -1 || box.right > innerWidth + 1;
            }).map(el => el.getAttribute('aria-label') || el.textContent.trim())), []);
    };

    for (const width of [320, 768, 1200]) {
        test('Release gallery at ' + width + 'px opens the chosen page and device without approving or leaving the review', async t => {
            const {call, page, dialog, ready, requests, control} = await session(t, width);
            await save(call);
            await page.goto(origin + review);
            const list = page.locator('#release-page-list');
            const home = tile(page, 1);
            const contact = tile(page, 2);
            const reads = () => requests.filter(r => r.path === endpoint);
            assert.equal(await list.locator('iframe').count(), 0);
            assert.equal(await view(page, 'list').getAttribute('aria-pressed'), 'true');
            assert.equal(reads().length, 0);

            await view(page, 1200).press('Enter');
            await home.scrollIntoViewIfNeeded();
            const frame = home.frameLocator('iframe');
            const photo = frame.locator('main img').first();
            await photo.evaluate(img => img.decode());
            assert.match(await photo.getAttribute('src'), /^blob:/);
            assert.equal(await frame.locator('html').evaluate(el => el.clientWidth), 1200);
            assert.equal(await frame.locator('script, iframe, form, [href], [srcset]').count(), 0);
            assert.equal(await home.locator('iframe').getAttribute('sandbox'), 'allow-same-origin');
            assert.ok(await home.locator('iframe').evaluate(el => el.tabIndex === -1 && !!el.closest('[inert]')));
            await fits(page);

            await view(page, 390).press('Enter');
            await contact.scrollIntoViewIfNeeded();
            await contact.frameLocator('iframe').getByRole('heading', {name: 'Contact', exact: true}).first().waitFor();
            assert.equal(await contact.frameLocator('iframe').locator('html').evaluate(el => el.clientWidth), 390);
            assert.equal(reads().length, 1, 'One candidate request covers all tiles and both sizes');
            const open = contact.getByRole('button', {name: 'Open Contact in website preview'});
            await open.press('Enter');
            await ready('/contact');
            assert.equal(await dialog.locator('[aria-pressed=true][data-website-size]').getAttribute('data-website-size'), '390');
            assert.equal(await control('edit').getAttribute('href'), base + '/pages/2#design');
            assert.equal(reads().length, 2, 'The full preview rechecks the candidate');
            await page.keyboard.press('Escape');
            await dialog.waitFor({state: 'detached'});
            assert.ok(await focused(open));
            assert.equal(page.url(), origin + review);
            assert.equal(await page.locator('.release-view-count').textContent(), '1 of 2 viewed');
            assert.equal(await page.locator('#release-page-2 .release-viewed').isVisible(), true);
            await page.locator('[data-preview-candidate]').press('Enter');
            await ready('/');
            assert.equal(await control('count').textContent(), '2 of 2 viewed');
            assert.ok(await control('next').isHidden());
            await control('close').press('Enter');
            assert.equal(await page.locator('.release-viewed:visible').count(), 2);

            await page.evaluate(() => document.documentElement.style.fontSize = '200%');
            await fits(page);
            await view(page, 'list').press('Enter');
            assert.equal(await list.locator('iframe').count(), 0);
            assert.equal(await page.locator('.release-view-count').textContent(), '2 of 2 viewed');
            assert.equal(await list.locator('.release-preview:visible').count(), 2);
            assert.equal(await page.getByRole('checkbox', {name: 'I approve selecting this reviewed release.'}).isChecked(), false);
            assert.equal((await call({path: review})).releaseCount, 0);
        });
    }

    test('Release gallery starts at phone width from Preview pages first and does not persist viewed pages', async t => {
        const {page, start, ready, control, requests} = await session(t, 390);
        await page.goto(origin + review);
        await page.getByRole('link', {name: 'Preview pages first'}).press('Enter');
        await tile(page, 1).frameLocator('iframe').locator('main').waitFor();
        assert.equal(await view(page, 390).getAttribute('aria-pressed'), 'true');
        assert.ok(await focused(page.locator('#release-saved-pages')));
        assert.ok(await page.locator('.release-view-count').isHidden());
        await start.press('Enter');
        await ready('/');
        await control('close').press('Enter');
        assert.equal(await page.locator('.release-viewed:visible').count(), 1);
        await page.reload();
        await view(page, 'list').waitFor();
        assert.equal(await page.locator('.release-viewed:visible, iframe').count(), 0);
        assert.equal(requests.filter(r => r.path === endpoint).length, 2);
    });

    test('Release gallery searches titles and both paths of a moved page, keeps changes and excludes removed content', async t => {
        const {call, page, ready, requests} = await session(t, 768);
        const create = async (name, slug, id, revision) => {
            const result = await call({path: base + '/pages' + (id ? '/' + id : ''), method: 'POST', form: {
                _csrf: token, title: name, slug, content_mode: 'blocks', access_revision: String(revision || ''),
                block_stack_json: JSON.stringify([{type: 'content', heading: name, body: 'Reserve your place.'}]),
            }});
            assert.equal(result.status, 302);
            return result.pages.find(p => p.title === name);
        };
        const moved = await create('Weekend sessions', '/saturday');
        const removed = await create('Autumn registration', '/autumn');
        const initial = await call({path: review});
        const selected = await call({path: review, method: 'POST', form: {
            _csrf: token, action: 'publish', confirm: '1', revision: String(initial.revision),
            candidate: initial.body.match(/name="candidate" value="([a-f0-9]{64})"/)[1],
        }});
        assert.ok(selected.selectedId);
        await create('Summer classes', '/summer', moved.id, moved.current_revision_id);
        await create('Evening studio', '/studio');
        const draft = await call({path: review, method: 'POST', form: {
            _csrf: token, action: 'save', revision: String(selected.revision), redirects: '', omitted: [String(removed.id)],
        }});
        assert.equal(draft.status, 200);

        await page.goto(origin + review);
        const search = page.getByRole('searchbox', {name: 'Find a page or path'});
        const changed = page.getByRole('checkbox', {name: 'Show changed pages only'});
        const titles = () => page.locator('#release-page-list li:visible strong').allTextContents();
        await view(page, 1200).press('Enter');
        await page.locator('#release-page-list[aria-busy=false]').waitFor();
        const omitted = page.locator('#release-page-' + removed.id);
        assert.ok(await omitted.getByText('Outside this release').isVisible());
        assert.equal(await omitted.locator('[data-release-page], iframe').count(), 0);
        assert.ok(!requests.find(r => r.path === endpoint).result.body.includes('Autumn registration'));
        await changed.check();
        assert.deepEqual((await titles()).sort(), ['Autumn registration', 'Evening studio', 'Summer classes']);
        await search.fill('contact');
        await page.getByText('No saved pages match these filters.').waitFor();
        await page.getByRole('button', {name: 'Clear filters'}).press('Enter');
        assert.ok(await focused(search));
        assert.equal(await changed.isChecked(), false);
        assert.equal((await titles()).length, 5);
        for (const term of ['summer CLASSES', '/summer', '/saturday']) {
            await search.fill(term);
            assert.deepEqual(await titles(), ['Summer classes']);
        }
        await search.press('Enter');
        assert.ok(await focused(tile(page, moved.id).getByRole('button')));
        await page.keyboard.press('Enter');
        await ready('/summer');
        await page.keyboard.press('Escape');
        await search.press('Escape');
        assert.equal((await titles()).length, 5);
        assert.equal((await call({path: review})).selectedId, selected.selectedId);
    });

    test('Release gallery discards a pending read on return to list and retries a temporary failure', async t => {
        const {page, requests} = await session(t);
        await page.goto(origin + review);
        let started, release;
        const pending = new Promise(resolve => { started = resolve; });
        const wait = new Promise(resolve => { release = resolve; });
        await page.route('**/releases/preview?*', async route => {
            started();
            await wait;
            await route.fulfill({status: 403, body: '{}'});
        }, {times: 1});
        try {
            await view(page, 1200).press('Enter');
            await pending;
            await view(page, 390).press('Enter');
            await view(page, 'list').press('Enter');
        } finally {
            release();
        }
        await page.route('**/releases/preview?*', route => route.fulfill({status: 503, body: '{}'}), {times: 1});
        await view(page, 390).press('Enter');
        await page.getByText(/Choose a view to try again/).waitFor();
        assert.equal(await page.locator('iframe').count(), 0);
        await view(page, 1200).press('Enter');
        await tile(page, 1).scrollIntoViewIfNeeded();
        await tile(page, 1).frameLocator('iframe').locator('main').waitFor();
        assert.equal(requests.filter(r => r.path === endpoint).length, 1);
    });

    test('Release gallery drops offscreen frames and releases private media when returning to the list', async t => {
        const {call, page, requests} = await session(t, 320);
        await save(call);
        for (let n = 1; n <= 10; n++) {
            const result = await call({path: base + '/pages', method: 'POST', form: {
                _csrf: token, title: 'Lecture ' + n, slug: '/talk-' + n, content_mode: 'blocks',
                block_stack_json: JSON.stringify([{type: 'content', heading: 'Talk ' + n, body: 'An evening at the library.'}]),
            }});
            assert.equal(result.status, 302);
        }
        await page.goto(origin + review);
        await view(page, 390).press('Enter');
        const home = tile(page, 1);
        await home.scrollIntoViewIfNeeded();
        const image = home.frameLocator('iframe').locator('main img').first();
        await image.evaluate(img => img.decode());
        const url = await image.getAttribute('src');
        const last = page.locator('[data-release-page]').last();
        assert.equal(await last.locator('iframe').count(), 0);
        await last.scrollIntoViewIfNeeded();
        await last.frameLocator('iframe').locator('main').waitFor();
        await home.locator('iframe').waitFor({state: 'detached'});
        await home.scrollIntoViewIfNeeded();
        assert.equal(await image.getAttribute('src'), url);
        assert.equal(requests.filter(r => r.path === endpoint).length, 1);
        await view(page, 'list').press('Enter');
        assert.equal(await page.evaluate(async path => {
            const img = new Image();
            img.src = path;
            return img.decode().then(() => true, () => false);
        }, url), false);
    });

    test('Release gallery rejects a mismatched page even with the expected candidate ID', async t => {
        const {call, page, start, control} = await session(t);
        await page.goto(origin + review);
        const candidate = await start.getAttribute('data-preview-candidate');
        const snapshot = JSON.parse((await call({path: endpoint, query: {candidate}})).body);
        snapshot.pages[0].id = '782';
        await page.route('**/releases/preview?*', route => route.fulfill({json: snapshot}));
        await view(page, 1200).press('Enter');
        await page.locator('.release-view-status').filter({hasText: 'This website changed'}).waitFor();
        assert.equal(await page.locator('iframe').count(), 0);
        await start.press('Enter');
        await control('return').waitFor();
        assert.equal(await page.locator('iframe').count(), 0);
        assert.ok(await control('continue').isHidden());
    });

    for (const change of ['edited', 'held']) {
        test('Release gallery clears the old previews when the site is ' + change + ' before opening a page', async t => {
            const {page, call, control} = await session(t);
            await page.goto(origin + review);
            await view(page, 1200).press('Enter');
            await tile(page, 1).scrollIntoViewIfNeeded();
            await tile(page, 1).frameLocator('iframe').locator('main').waitFor();
            if (change === 'edited') await save(call);
            else await call({control: 'hold'});
            await tile(page, 1).getByRole('button').press('Enter');
            await control('return').waitFor();
            assert.equal(await page.locator('iframe').count(), 0);
            assert.ok(await control('retry').isHidden());
            await control('return').press('Enter');
            assert.ok(await focused(view(page, 'list')));
            assert.match(await page.locator('.release-view-status').textContent(),
                change === 'edited' ? /Recheck saved pages/ : /session and website access/);
            assert.equal((await call({path: review})).releaseCount, 0);
        });
    }
}
