import assert from 'node:assert/strict';

// The saved-site and unsaved-draft dialogs use the same comparison controls.
export async function checkResponsiveDeviceFocus(page, view, control) {
    const scope = view.locator('.wpv-surfaces');
    const jump = control('section');
    const desktop = control('desktop-width');
    const phone = control('phone-width');
    const showDesktop = control('side="desktop"');
    const showPhone = control('side="phone"');
    const focus = item => item.evaluate(el => el === document.activeElement);
    const compact = () => page.setViewportSize({width: 390, height: 850});
    const wide = () => page.setViewportSize({width: 1440, height: 900});
    const expectFocus = async item => {
        await item.and(page.locator(':focus')).waitFor();
        assert.ok(await focus(item));
    };
    await jump.selectOption({index: 2});
    const selected = await jump.inputValue();
    const original = [await desktop.inputValue(), await phone.inputValue()];
    assert.equal(await scope.getAttribute('data-side'), 'desktop');
    await phone.focus();
    await compact();
    await phone.waitFor({state: 'hidden'});
    await expectFocus(showPhone);
    assert.equal(await scope.getAttribute('data-side'), 'desktop');
    await page.keyboard.press('Enter');
    assert.equal(await scope.getAttribute('data-side'), 'phone');
    await wide();
    await showPhone.waitFor({state: 'hidden'});
    await expectFocus(phone);
    await desktop.focus();
    await compact();
    await desktop.waitFor({state: 'hidden'});
    await expectFocus(showDesktop);
    await page.keyboard.press('Enter');
    assert.equal(await scope.getAttribute('data-side'), 'desktop');
    await wide();
    await showDesktop.waitFor({state: 'hidden'});
    await expectFocus(desktop);
    // A visible comparison control and an unrelated selection retain focus.
    await compact();
    await showDesktop.waitFor();
    assert.ok(await focus(desktop));
    await wide();
    await showDesktop.waitFor({state: 'hidden'});
    assert.ok(await focus(desktop));
    await control('sync').focus();
    await compact();
    await control('sync').waitFor({state: 'hidden'});
    await expectFocus(control('compare'));
    await wide();
    await control('sync').waitFor();
    assert.ok(await focus(control('compare')));
    await phone.focus();
    await jump.focus();
    await compact();
    await phone.waitFor({state: 'hidden'});
    assert.ok(await focus(jump));
    await wide();
    await phone.waitFor();
    assert.ok(await focus(jump));
    // A short wide interval between two compact frames can make Sync
    // focusable without changing the final size seen by ResizeObserver.
    await view.evaluate(el => { el.style.width = '390px'; });
    await control('compare').and(page.locator('[aria-label="Exit comparison"]')).waitFor();
    assert.equal(await view.evaluate(el => {
        el.style.removeProperty('width');
        const sync = el.querySelector('[data-website-sync]');
        sync.focus();
        const focused = document.activeElement === sync;
        el.style.width = '390px';
        return focused;
    }), true);
    await control('sync').waitFor({state: 'hidden'});
    await expectFocus(control('compare'));
    await view.evaluate(el => { el.style.removeProperty('width'); });
    await control('sync').waitFor();
    // Explicitly relinquished focus is not the browser's CSS-induced blur.
    await phone.focus();
    await phone.evaluate(el => el.blur());
    assert.equal(await page.evaluate(() => document.activeElement.tagName), 'BODY');
    await compact();
    await control('compare').and(page.locator('[aria-label="Exit comparison"]')).waitFor();
    assert.equal(await page.evaluate(() => document.activeElement.tagName), 'BODY');
    await wide();
    await control('compare').and(page.locator('[aria-label="Compare desktop and phone"]')).waitFor();
    assert.equal(await page.evaluate(() => document.activeElement.tagName), 'BODY');
    assert.equal(await jump.inputValue(), selected);
    assert.deepEqual([await desktop.inputValue(), await phone.inputValue()], original);
    assert.equal(await control('sync').getAttribute('aria-pressed'), 'true');
    assert.equal(await control('compare').getAttribute('aria-pressed'), 'true');
    assert.equal(await view.locator('iframe').count(), 2);
}

export function registerDeviceReviewCases({test, session, origin, base, review, endpoint, token}) {
    async function savedPage(call) {
        // Repeated headings and different numbers of columns deliberately
        // preclude matching by text or simply copying the scroll offset.
        const content = ['The gardens', 'Visit us', 'Workshops', 'Visit us', 'Stockists', 'Find us'].map(heading => ({
            type: 'cards', heading, items: ['Glasshouse', 'Water garden', 'Orchard'].map((name, index) => ({
                heading: name, body: 'Tour the gardens with a local guide. Meet by the gate at noon.',
                image_url: '/uploads/service-10/sample.png', image_alt: 'The orchard in autumn',
                button: index === 0 ? {label: 'Enquire', url: '/contact'} : {label: 'Partner', url: 'https://away.example.test/'},
            })),
        }));
        const saved = await call({path: base + '/pages/1', method: 'POST', form: {
            _csrf: token, title: 'Field trip', slug: '/', is_homepage: '1', access_revision: '3',
            content_mode: 'blocks', block_stack_json: JSON.stringify(content),
        }});
        assert.equal(saved.status, 302);
        return saved;
    }

    // Playwright can intercept WebKit's local blob reads. Verify provenance
    // and the exact fixture bytes before letting the browser decode its own
    // image. All other requests still go through the private panel allowlist.
    async function allowSamplePhoto(page, call) {
        const photo = await call({photo: true});
        assert.equal(photo.status, 200);
        await page.addInitScript(expected => {
            if (window !== top) return;
            const create = URL.createObjectURL.bind(URL);
            const matches = new Map();
            URL.createObjectURL = blob => {
                const url = create(blob);
                if (blob.type === 'image/png' && blob.size === expected.length) {
                    matches.set(url, blob.arrayBuffer().then(data =>
                        new Uint8Array(data).every((byte, index) => byte === expected[index])));
                }
                return url;
            };
            window.isSamplePhoto = url => matches.get(url) ?? false;
        }, [...photo.bytes]);
        await page.route(/^blob:/, async route => {
            const request = route.request();
            if (request.resourceType() === 'image' && request.method() === 'GET'
                && new URL(request.url()).origin === origin
                && await page.evaluate(url => window.isSamplePhoto(url), request.url())) {
                const frame = request.frame();
                const cover = frame === page.mainFrame() && await page.locator('.wpv-rail .wpv-cover img')
                    .evaluateAll((images, url) => images.some(image => image.src === url), request.url());
                if (!cover && frame.url() !== 'about:srcdoc') return route.fallback();
                return route.continue();
            }
            return route.fallback();
        });
    }

    async function open(t, width, editor = false) {
        const tools = await session(t, width);
        const {page, call, control, dialog, ready, start} = tools;
        await savedPage(call);
        await allowSamplePhoto(page, call);
        if (editor) {
            await page.goto(origin + base + '/pages/1#design');
            await page.locator('[data-canvas-preview][aria-busy=false] iframe').waitFor();
            await page.locator('[data-canvas-publish]').press('Enter');
            await page.locator('[data-release-website]').press('Enter');
        } else {
            await page.goto(origin + review);
            await start.press('Enter');
        }
        await ready('/');
        const phone = dialog.frameLocator('.wpv-phone iframe');
        const waitForPair = async path => {
            await dialog.locator('.wpv-viewport[aria-busy=false] iframe').waitFor({state: 'attached'});
            await dialog.locator('.wpv-phone[aria-busy=false] iframe').waitFor({state: 'attached'});
            assert.equal(await control('path').textContent(), path);
            assert.ok(await dialog.evaluate(el => el.scrollWidth <= el.clientWidth + 1));
        };
        const compare = async () => {
            await control('compare').press('Enter');
            await waitForPair('/');
        };
        return {...tools, compare, phone, waitForPair};
    }

    const area = (frame, index) => frame.locator('main > section[data-builder-block]').nth(index);
    const top = (frame, index) => area(frame, index).evaluate(el => Math.round(el.getBoundingClientRect().top));
    const size = frame => frame.locator('main').evaluate(el => el.ownerDocument.defaultView.innerWidth);

    test('Device review preserves keyboard focus when the comparison changes width', async t => {
        const {page, dialog, control, compare, requests} = await open(t, 1440);
        await compare();
        const before = requests.length;
        await checkResponsiveDeviceFocus(page, dialog, control);
        assert.deepEqual(requests.slice(before), []);
        assert.equal(await control('count').textContent(), '1 of 2 viewed');
    });

    test('Device review keeps the current block through device changes and synchronizes real sections both ways', async t => {
        const {page, frame, phone, dialog, control, compare, requests} = await open(t, 1440);
        await area(frame, 3).evaluate(el => el.scrollIntoView());
        const start = requests.length;
        await control('size="390"').press('Enter');
        assert.equal(await size(frame), 390);
        assert.ok(Math.abs(await top(frame, 3)) <= 2);
        await compare();
        const jump = control('section');
        assert.equal(await size(frame), 1200);
        assert.equal(await size(phone), 390);
        assert.ok(Math.abs(await top(phone, 3)) <= 2);
        assert.ok(Math.abs(await top(frame, 3)) <= 2);
        assert.match(await jump.locator('option:checked').innerText(), /Visit us/);
        await control('up').press('Enter');
        assert.ok(Math.abs(await top(phone, 2)) <= 2);
        assert.ok(Math.abs(await top(frame, 2)) <= 2);
        await control('down').press('Enter');
        assert.ok(Math.abs(await top(frame, 3)) <= 2);
        for (const [from, to, index] of [[phone, frame, 1], [frame, phone, 2]]) {
            await area(from, index).evaluate(el => el.scrollIntoView());
            const selector = to === phone ? '.wpv-phone iframe' : '.wpv-viewport iframe';
            await page.waitForFunction(({selector, index}) =>
                Math.abs(document.querySelector(selector).contentDocument.querySelectorAll('main > section[data-builder-block]')[index].getBoundingClientRect().top) < 2,
                {selector, index});
            assert.ok(Math.abs(await top(from, index)) <= 2);
        }
        await control('sync').press('Enter');
        assert.equal(await control('sync').getAttribute('aria-pressed'), 'false');
        await area(phone, 0).evaluate(el => el.scrollIntoView());
        await page.waitForFunction(() => document.querySelector('[data-website-section] option:checked').textContent.includes('The gardens'));
        assert.ok(Math.abs(await top(frame, 2)) <= 2);
        await control('pick').press('Enter');
        assert.equal(await control('block').inputValue(), '1');
        await control('block').selectOption('4');
        for (const view of [frame, phone]) assert.ok(Math.abs(await top(view, 3)) <= 2);
        await control('cancel-pick').press('Enter');
        assert.ok(Math.abs(await top(frame, 2)) <= 2);
        assert.ok(Math.abs(await top(phone, 0)) <= 2);
        await control('sync').press('Enter');
        assert.ok(Math.abs(await top(frame, 0)) <= 2);
        await jump.selectOption({label: 'Workshops'});
        assert.ok(Math.abs(await top(phone, 2)) <= 2);
        await control('compare').press('Enter');
        assert.equal(await dialog.locator('iframe').count(), 1);
        assert.equal(await size(frame), 390);
        assert.ok(Math.abs(await top(frame, 2)) <= 2);
        assert.deepEqual(requests.slice(start), []);
    });

    for (const width of [320, 768, 1200, 1440]) {
        test('Device review at ' + width + 'px keeps one checked snapshot and navigates from the phone by keyboard', async t => {
            const {page, dialog, control, requests, frame, phone, compare, waitForPair} = await open(t, width, width < 800);
            await compare();
            const compact = width < 800;
            if (compact) {
                assert.equal(await dialog.locator('.wpv-phone').isVisible(), false);
                await control('side="phone"').press('Enter');
                assert.equal(await dialog.locator('.wpv-viewport').isVisible(), false);
            }
            const jump = control('section');
            await jump.selectOption({label: 'Workshops'});
            assert.ok(Math.abs(await top(phone, 2)) <= 2);
            assert.equal(await control('count').textContent(), '1 of 2 viewed');
            assert.equal(await dialog.locator('.wpv-phone iframe').getAttribute('sandbox'), 'allow-same-origin');
            assert.equal(await phone.locator('a[href], form, iframe, script').count(), 0);
            const partner = area(phone, 2).getByRole('link', {name: 'Partner'}).first();
            assert.equal(await partner.getAttribute('aria-disabled'), 'true');
            await partner.click({force: true});
            assert.match(await control('note').innerText(), /outside/);
            const photo = phone.locator('main img').first();
            await photo.evaluate(el => el.decode());
            assert.match(await photo.getAttribute('src'), /^blob:/);
            assert.equal(await photo.getAttribute('src'), await frame.locator('main img').first().getAttribute('src'));
            await area(phone, 2).getByRole('link', {name: 'Enquire'}).press('Enter');
            await waitForPair('/contact');
            assert.equal(await control('count').textContent(), '2 of 2 viewed');
            assert.ok(await phone.locator('main').evaluate(node => node === node.ownerDocument.activeElement));
            assert.equal(await phone.locator('title').textContent(), await frame.locator('title').textContent());
            assert.equal(await phone.locator('form, script, a[href]').count(), 0);
            await control('back').press('Enter');
            await waitForPair('/');
            assert.match(await jump.locator('option:checked').innerText(), /Workshops/);
            await control('forward').press('Enter');
            await waitForPair('/contact');
            assert.equal(requests.filter(r => r.path === endpoint).length, 1);
            assert.ok(await dialog.evaluate(el => el.scrollHeight <= el.clientHeight + 1));
            await page.keyboard.press('Escape');
            await dialog.waitFor({state: 'detached'});
            if (compact) {
                assert.ok(await page.locator('[data-release-website]').evaluate(el => document.activeElement === el));
            } else {
                assert.ok(await page.locator('[data-preview-candidate]').evaluate(el => document.activeElement === el));
            }
        });
    }

    test('Device review lets owners test narrower phones and wide layouts while keeping both views in place', async t => {
        const {page, frame, phone, dialog, control, compare, requests} = await open(t, 1440);
        await compare();
        const jump = control('section');
        const initial = requests.length;
        await jump.selectOption({label: 'Workshops'});
        for (const [desktopWidth, phoneWidth] of [[1440, 320], [1024, 430], [1200, 375]]) {
            await control('desktop-width').selectOption(String(desktopWidth));
            await control('phone-width').selectOption(String(phoneWidth));
            assert.equal(await size(frame), desktopWidth);
            assert.equal(await size(phone), phoneWidth);
            assert.ok(Math.abs(await top(phone, 2)) <= 2);
            assert.ok(Math.abs(await top(frame, 2)) <= 2);
        }
        await page.setViewportSize({width: 320, height: 667});
        await control('side="phone"').press('Enter');
        assert.equal(await control('desktop-width').isVisible(), false);
        await control('phone-width').selectOption('320');
        assert.equal(await size(phone), 320);
        await control('side="desktop"').press('Enter');
        assert.equal(await control('phone-width').isVisible(), false);
        assert.equal(await size(frame), 1200);
        assert.ok(Math.abs(await top(frame, 2)) <= 2);
        await page.setViewportSize({width: 1440, height: 900});
        await dialog.locator('.wpv-phone iframe').waitFor();
        assert.equal(await size(phone), 320);
        assert.ok(Math.abs(await top(phone, 2)) <= 2);
        assert.deepEqual(requests.slice(initial), []);
    });

    test('Device review keeps touch targets usable in dark mode, forced colors and 200% text', async t => {
        const {page, dialog, control, compare} = await open(t, 320);
        await compare();
        await control('side="phone"').press('Enter');
        const sample = dialog.frameLocator('.wpv-phone iframe').locator('main img').first();
        const size = await sample.evaluate(async image => {
            await image.decode();
            return [image.naturalWidth, image.naturalHeight];
        });
        assert.deepEqual(size, [160, 100]);
        const viewports = [[320, 568], [390, 844], [568, 320], [768, 640], [913, 499], [1080, 768], [1200, 800], [1440, 850]];
        const failures = [];
        for (const scale of [100, 200]) {
            await page.emulateMedia({forcedColors: scale === 200 ? 'active' : 'none'});
            await page.evaluate(scale => document.documentElement.style.fontSize = scale + '%', scale);
            for (const selecting of [false, true]) {
                if (selecting) await control('pick').press('Enter');
                for (const [width, height] of viewports) {
                    await page.setViewportSize({width, height});
                    const result = await dialog.evaluate(el => {
                        const clipped = [...el.querySelectorAll('button, select, a')].filter(item => {
                            const rect = item.getBoundingClientRect();
                            return item.getClientRects().length && (rect.width < 44 || rect.height < 44
                                || rect.left < -1 || rect.right > innerWidth + 1 || rect.bottom > innerHeight + 1);
                        }).map(item => item.getAttribute('aria-label') || item.textContent.trim());
                        return {clipped, fits: el.scrollWidth <= el.clientWidth + 1 && el.scrollHeight <= el.clientHeight + 1,
                            height: el.querySelector('.wpv-phone').clientHeight};
                    });
                    if (result.clipped.length || !result.fits || result.height < 90) failures.push({scale, width, selecting, ...result});
                }
                if (selecting) await control('cancel-pick').press('Enter');
            }
        }
        assert.deepEqual(failures, []);
    });

    test('Device review opens directly on the homepage and returns to the same saved-page list without approval', async t => {
        const {page, call, dialog, control, requests} = await session(t, 390);
        await savedPage(call);
        await page.goto(origin + review);
        const open = page.getByRole('button', {name: 'Compare screens'});
        await open.press('Enter');
        await dialog.locator('.wpv-phone[aria-busy=false] iframe').waitFor({state: 'attached'});
        assert.equal(await control('path').textContent(), '/');
        assert.ok(await control('section').evaluate(el => el === document.activeElement));
        assert.equal(await control('count').textContent(), '1 of 2 viewed');
        await page.keyboard.press('Escape');
        await dialog.waitFor({state: 'detached'});
        assert.ok(await open.evaluate(el => el === document.activeElement));
        assert.equal(await page.locator('[data-release-view=list]').getAttribute('aria-pressed'), 'true');
        assert.equal(await page.getByRole('checkbox', {name: 'I approve selecting this reviewed release.'}).isChecked(), false);
        assert.equal(requests.filter(r => r.path === endpoint).length, 1);
        await page.route('**/releases/preview?*', route => route.fulfill({status: 409}));
        await open.press('Enter');
        await dialog.getByText('Check the saved version', {exact: true}).waitFor();
        assert.equal(await dialog.locator('iframe').count(), 0);
        assert.ok(await control('compare').isDisabled());
        assert.equal(await page.locator('.release-viewed:visible').count(), 0);
    });

    test('Device review falls back to the current view if the second document fails and retries locally', async t => {
        const {page, dialog, frame, control, requests} = await open(t, 1200);
        const before = requests.length;
        await page.evaluate(() => {
            const prototype = HTMLIFrameElement.prototype;
            const descriptor = Object.getOwnPropertyDescriptor(prototype, 'srcdoc');
            Object.defineProperty(prototype, 'srcdoc', {...descriptor, set() {
                Object.defineProperty(prototype, 'srcdoc', descriptor);
                descriptor.set.call(this, '<!doctype html><title>Failed</title>');
            }});
        });
        const note = await control('note').textContent();
        await control('size="390"').press('Enter');
        await control('compare').press('Enter');
        await control('note').getByText(/Phone preview unavailable/).waitFor();
        assert.equal(await size(frame), 390);
        assert.equal(await dialog.locator('iframe').count(), 1);
        assert.ok(await control('compare').evaluate(el => el === document.activeElement));
        await page.keyboard.press('Enter');
        await dialog.locator('.wpv-phone[aria-busy=false] iframe').waitFor();
        assert.equal(await control('note').textContent(), note);
        assert.deepEqual(requests.slice(before), []);
    });

    test('Device review retains progress inside a tall section without a feedback jump at the end of the page', async t => {
        const {page, frame, phone, control, compare} = await open(t, 1440);
        await compare();
        const fraction = target => target.evaluate(node => {
            const top = node.getBoundingClientRect().top;
            return -top / (node.nextElementSibling.getBoundingClientRect().top - top);
        });
        await area(phone, 3).evaluate(node => {
            const top = node.getBoundingClientRect().top;
            const end = node.nextElementSibling.getBoundingClientRect().top;
            node.ownerDocument.defaultView.scrollBy(0, top + (end - top) * .42);
        });
        await page.waitForFunction(() => {
            const doc = document.querySelector('.wpv-viewport iframe').contentDocument;
            const block = doc.querySelectorAll('main > section[data-builder-block]')[3];
            return block.getBoundingClientRect().top < -20;
        });
        assert.ok(Math.abs(await fraction(area(frame, 3)) - .42) < .005);
        await control('phone-width').selectOption('320');
        assert.ok(Math.abs(await fraction(area(phone, 3)) - .42) < .005);
        await control('section').selectOption({label: 'Find us'});
        await area(frame, 5).evaluate(node => node.ownerDocument.defaultView.scrollTo(0, node.ownerDocument.body.scrollHeight));
        await page.waitForFunction(() => {
            const root = document.querySelector('.wpv-phone iframe').contentDocument.scrollingElement;
            return root.scrollHeight - root.scrollTop - root.clientHeight < 2;
        });
        await control('desktop-width').selectOption('1440');
        const distance = await area(phone, 5).evaluate(node => {
            const root = node.ownerDocument.scrollingElement;
            return root.scrollHeight - root.scrollTop - root.clientHeight;
        });
        assert.ok(distance <= 1);
    });
}
