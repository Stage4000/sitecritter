import assert from 'node:assert/strict';

// Some scriptless frames reject local image URLs even though the same user
// can see them in the editor. Exercise that case in every browser engine.
function blockFramePhoto(page, url, onRead) {
    return page.route(url, route => {
        const request = route.request();
        if (request.resourceType() === 'image' && request.frame() !== page.mainFrame()) return route.abort();
        if (request.resourceType() === 'fetch') return onRead(route);
        return route.fallback();
    });
}

export function registerLocalPhotoCases({test, start, origin, base, hero, cabin, room, plate, upload}) {
    test('Protected photos share the original across repeated uses and desktop / phone comparison', async t => {
        let reads = 0;
        const again = {...hero, heading: 'The west terrace', image_alt: 'A terrace', image_focus: [22, 81]};
        const {page, editor, stack, canvases} = await start(t, {
            blocks: [hero, again],
            prepare: page => blockFramePhoto(page, origin + cabin, route => {
                reads++;
                return route.fallback();
            }),
        });
        const original = await stack();
        const check = async frame => {
            await frame.waitFor();
            assert.equal(await frame.getAttribute('sandbox'), 'allow-same-origin');
            await page.waitForFunction(el => {
                const photos = [...el.contentDocument.querySelectorAll('main img')];
                return photos.length === 2 && photos.every(img => img.naturalWidth > 0);
            }, await frame.elementHandle());
            const actual = await frame.evaluate(el => [...el.contentDocument.querySelectorAll('main img')].map(img =>
                [img.src, img.alt, img.style.objectPosition, img.currentSrc.startsWith('data:image/webp;base64,')]));
            assert.deepEqual(actual, [
                [origin + cabin, hero.image_alt, '42% 65%', true],
                [origin + cabin, again.image_alt, '22% 81%', true],
            ]);
        };
        await check(editor.locator('[data-canvas-preview] iframe:visible'));
        assert.equal(reads, 1);
        const review = editor.locator('[data-page-review]');
        await editor.locator('[data-canvas-review]:visible').press('Enter');
        await check(review.locator('.wpv-viewport iframe'));
        await review.locator('[data-website-compare]').press('Enter');
        await check(review.locator('.wpv-phone iframe'));
        assert.equal(reads, 2, 'one authorized read per render, independent of the number of views');
        assert.equal(canvases().length, 2);
        await review.locator('[data-review-back]').press('Enter');
        assert.deepEqual(await stack(), original);
        assert.ok(!JSON.stringify(original).includes('data:'));
    });

    test('Protected photos recover only known local resources from a page preview and never follow a redirect', async t => {
        const {page, editor, call, stack} = await start(t, {blocks: [hero]});
        const before = await stack();
        const paths = [
            '/uploads/service-11/another.png',
            '/services/11/builder/project-media/' + '1'.repeat(32),
            '/uploads/unlisted.png', upload + '?variant=2', '/services/10',
        ];
        // Inspect the options passed to the real Fetch API on every engine.
        await page.evaluate(() => {
            const request = window.fetch;
            window.photoReads = [];
            window.fetch = (path, options) => {
                if (typeof path === 'string' && !options?.method) {
                    window.photoReads.push([path, options.mode, options.redirect, options.referrerPolicy]);
                }
                return request(path, options);
            };
        });
        const reads = [];
        for (const path of [upload, room, ...paths]) {
            await page.route(url => url.href === origin + path, route => {
                const request = route.request();
                if (request.resourceType() === 'image') return route.abort();
                reads.push([request.method(), path]);
                if (path === upload) return route.fallback();
                // Playwright's WebKit routing rejects 3xx fixtures. Model the
                // failed transfer there and deliver an actual 302 elsewhere.
                if (path === room && page.context().browser().browserType().name() !== 'webkit') {
                    return route.fulfill({status: 302, headers: {location: origin + paths[0]}});
                }
                return route.abort();
            });
        }
        // A stale snapshot may contain URLs the current site's inspector
        // would never offer. Only the isolated fixture supplies that response.
        await page.route(origin + base + '/canvas', async route => {
            const form = Object.fromEntries(new URLSearchParams(route.request().postData()));
            const response = await call({path: base + '/canvas', method: 'POST', form});
            assert.equal(response.status, 200);
            const snapshot = JSON.parse(response.body);
            const extra = [upload, room, ...paths].map(path => '<img src="' + origin + path + '" alt="Sample">');
            snapshot.html = snapshot.html.replace('</main>', extra.join('') + '</main>');
            return route.fulfill({json: snapshot});
        }, {times: 1});
        await editor.locator('[data-canvas-review]:visible').press('Enter');
        const review = editor.locator('[data-page-review]');
        const frame = review.frameLocator('.wpv-viewport iframe');
        await frame.locator('.canvas-image-hint').nth(paths.length).waitFor({state: 'attached'});
        const own = frame.locator('img[src="' + origin + upload + '"]');
        await page.waitForFunction(el => el.contentDocument.querySelector('img[alt="Sample"]')?.naturalWidth > 0,
            await review.locator('.wpv-viewport iframe').elementHandle());
        assert.equal(await own.evaluate(img => img.naturalWidth), 160);
        assert.deepEqual(reads.sort(), [['GET', room], ['GET', upload]].sort());
        const options = await page.evaluate(() => window.photoReads);
        for (const path of [room, upload]) assert.deepEqual(options.filter(row => row[0] === path),
            [[path, 'same-origin', 'error', 'no-referrer']]);
        await review.locator('[data-review-back]').press('Enter');
        assert.deepEqual(await stack(), before);
    });

    for (const surface of ['header', 'placement', 'selection']) {
        test('Protected photos keep the current draft visible in ' + surface + ' previews', async t => {
            let reads = 0;
            const header = base + '/header';
            const operations = [];
            const {page, editor, call, stack, canvases} = await start(t, {
                blocks: [hero, {type: 'content', heading: 'Explore the garden'}],
                writes: surface === 'header' ? [[header, 200]] : [],
                prepare: page => blockFramePhoto(page, origin + cabin, route => {
                    reads++;
                    return route.fallback();
                }),
            });
            const original = await stack();
            const before = await call({path: base});
            page.on('request', request => {
                if (request.url() === origin + header) operations.push(new URLSearchParams(request.postData()).get('operation'));
            });
            const decoded = async frame => {
                await frame.waitFor();
                assert.equal(await frame.getAttribute('sandbox'), 'allow-same-origin');
                await page.waitForFunction(({el, src}) => [...el.contentDocument.images]
                    .some(img => img.src === src && img.naturalWidth > 0), {el: await frame.elementHandle(), src: origin + cabin});
                const photo = frame.contentFrame().getByAltText(hero.image_alt, {exact: true});
                assert.equal(await photo.evaluate(img => img.style.objectPosition), '42% 65%');
            };
            await decoded(editor.locator('[data-canvas-preview] iframe:visible'));
            const count = canvases().length;
            if (surface === 'header') {
                await editor.locator('[data-canvas-pages]:visible').press('Enter');
                await editor.locator('#visual-pages [data-site-header]').press('Enter');
                await decoded(editor.locator('.site-header-editor[open] [data-design-preview] iframe:visible'));
            } else {
                await editor.locator('[data-canvas-add]').press('Enter');
                const tray = editor.locator('.visual-library');
                const search = tray.getByRole('searchbox', {name: 'Search blocks'});
                if (surface === 'placement') {
                    await search.fill('Chapter-break image essay');
                    const choice = tray.locator('.studio-preset-card').filter({hasText: 'Chapter-break image essay'});
                    await choice.getByRole('button', {name: 'Place on page'}).press('Enter');
                    await decoded(editor.locator('.canvas-place[open] iframe'));
                    assert.equal(canvases().length, count);
                    assert.equal(reads, 1, 'the placement reuses the same snapshot');
                } else {
                    await tray.getByRole('button', {name: 'Select multiple blocks'}).press('Enter');
                    await search.fill('Studio three-zone article');
                    await search.press('ArrowDown');
                    await page.keyboard.press('Enter');
                    const selection = editor.locator('dialog.block-selection[open]');
                    await selection.locator('[data-selection-view=preview]').press('Enter');
                    await decoded(selection.locator('[data-selection-preview] iframe:visible'));
                }
            }
            assert.deepEqual(operations, surface === 'header' ? ['read'] : []);
            const after = await call({path: base});
            for (const key of ['pages', 'audits', 'revision', 'releaseCount', 'selectedId']) {
                assert.deepEqual(after[key], before[key], key);
            }
            assert.deepEqual(await stack(), original);
        });
    }

    for (const source of ['button', 'navigation']) {
        test('Section destination photos survive protected ' + source + ' previews without changing the page', async t => {
            const menu = source === 'navigation';
            const endpoint = base + '/header';
            const {page, editor, call, stack} = await start(t, {
                blocks: [
                    {type: 'cta', heading: 'Join us', button: {label: 'See rooms', url: '/contact'}},
                    {...hero, anchor: 'section-rooms'},
                ],
                writes: menu ? [[endpoint, 200], [endpoint, 200]] : [],
                prepare: page => blockFramePhoto(page, origin + cabin, route => route.fallback()),
            });
            const original = await stack();
            const before = await call({path: base});
            const operations = [];
            page.on('request', request => {
                if (request.url() === origin + endpoint) operations.push(new URLSearchParams(request.postData()).get('operation'));
            });
            let frame;
            if (menu) {
                await editor.locator('[data-canvas-pages]:visible').press('Enter');
                await editor.locator('#visual-pages [data-site-header]').press('Enter');
                const header = editor.locator('.site-header-editor[open]');
                await header.locator('[data-design-preview] iframe:visible').waitFor();
                await header.locator('[data-design-tab=menu]').press('Enter');
                await header.locator('[data-menu-sections]').press('Enter');
                const picker = header.locator('.menu-sections[open]');
                await picker.locator('[data-section-options] input').first().press('Space');
                frame = picker.locator('iframe');
            } else {
                await editor.locator('[data-edit-link]:visible').press('Enter');
                const panel = page.getByRole('dialog', {name: 'Button destination'});
                await panel.getByRole('button', {name: 'Section', exact: true}).press('Enter');
                await panel.locator('[data-section-results] input').first().press('Space');
                frame = panel.locator('[data-section-viewport][aria-busy=false] iframe');
            }
            await frame.waitFor();
            assert.equal(await frame.getAttribute('sandbox'), 'allow-same-origin');
            const content = frame.contentFrame();
            assert.equal(await content.locator('script, form, a[href]').count(), 0);
            const photo = content.getByAltText(hero.image_alt, {exact: true});
            await photo.scrollIntoViewIfNeeded();
            await page.waitForFunction(el => el.naturalWidth > 0, await photo.elementHandle());
            assert.equal(await photo.evaluate(img => img.src), origin + cabin);
            await page.keyboard.press('Escape');
            await frame.waitFor({state: 'detached'});
            assert.deepEqual(operations, menu ? ['read', 'preview'] : []);
            assert.deepEqual(await stack(), original);
            const after = await call({path: base});
            for (const key of ['pages', 'audits', 'revision', 'releaseCount', 'selectedId']) {
                assert.deepEqual(after[key], before[key], key);
            }
        });
    }

    test('Protected photos leave unavailable, unexpected and oversized responses out of the draft', async t => {
        const cases = new Map([
            [cabin, {status: 403, body: 'Unavailable'}],
            [room, {contentType: 'text/html', body: '<p>Session ended</p>'}],
            [plate, {contentType: 'image/webp', body: Buffer.alloc(2 * 1024 * 1024 + 1)}],
            [upload, {contentType: 'image/png', body: 'not a photo'}],
        ]);
        const requests = [];
        const {editor, stack} = await start(t, {
            blocks: [...cases.keys()].map(image_url => ({...hero, image_url})),
            prepare: async page => {
                for (const [path, reply] of cases) {
                    await blockFramePhoto(page, origin + path, route => {
                        requests.push(path);
                        return route.fulfill(reply);
                    });
                }
            },
        });
        const initial = await stack();
        const frame = editor.frameLocator('[data-canvas-preview] iframe:visible');
        for (let i = 0; i < cases.size; i++) {
            const image = frame.locator('main img').nth(i);
            await image.scrollIntoViewIfNeeded();
            await frame.locator('.canvas-image-hint').nth(i).waitFor({state: 'attached'});
            assert.equal(await image.evaluate(el => el.naturalWidth), 0);
            assert.equal(await image.getAttribute('alt'), hero.image_alt);
        }
        assert.deepEqual(requests.sort(), [...cases.keys()].sort());
        assert.deepEqual(await stack(), initial);
    });
}
