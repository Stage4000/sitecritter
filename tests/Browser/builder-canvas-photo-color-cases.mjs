import assert from 'node:assert/strict';
import {siteDesignHarness} from './builder-site-design-harness.mjs';
import {photoPalette} from '../../public/assets/builder-photo-palette.js';

export function registerPhotoColorCases({test, fixture, mount, origin, publicOrigin, base}) {
    const contrast = root => root.locator('html').evaluate(el => ['--accent', '--accent-text'].map(key =>
        getComputedStyle(el).getPropertyValue(key).trim()));
    const fits = item => item.evaluate(el => el.scrollWidth <= el.clientWidth + 1);
    async function setup(t, width, first = false, dark = width < 500) {
        const call = fixture(t);
        if (first) await call({path: base, control: 'empty_pages'});
        const before = await call({path: base});
        const {context, requests, unexpected} = await mount(t, call, {width, js: true, dark});
        const page = await context.newPage();
        const errors = [];
        t.after(() => {
            assert.deepEqual(errors, []);
            assert.deepEqual(unexpected, []);
        });
        page.on('pageerror', e => errors.push(e.message));
        page.setDefaultTimeout(6000);
        await page.goto(origin + base + '/pages/create?design=studio#design');
        const editor = page.locator('.visual-editor[open]');
        const scope = editor.locator('[data-visual-page]');
        const preview = editor.locator('[data-canvas-preview]');
        const ready = () => editor.locator('[data-canvas-preview][aria-busy=false] iframe:visible').waitFor();
        const frame = preview.frameLocator('iframe:visible');
        await ready();
        await editor.locator('[data-canvas-setup]').press('Enter');
        const open = scope.getByRole('button', {name: 'Pick from photo'});
        const field = scope.getByRole('textbox', {name: 'Hex color'});
        const dialog = editor.getByRole('dialog', {name: 'Pick from photo'});
        const apply = dialog.getByRole('button', {name: 'Use color'});
        const selected = () => dialog.locator('[data-photo-after]').textContent();
        return {page, call, requests, before, editor, frame, preview, ready, open, field, dialog, apply, selected};
    }

    for (const width of [320, 768, 1200]) {
        test('Photo colors let a keyboard user compare sampled shades and cancel without a draft change at ' + width, async t => {
            const {open, page, field, requests, call, before, dialog, selected} = await setup(t, width);
            const original = await field.inputValue();
            const start = requests.length;
            await open.press('Enter');
            await dialog.waitFor();
            assert.ok(await fits(dialog));
            const colors = dialog.locator('[data-tone]');
            assert.equal(await colors.count(), 6);
            assert.equal(await dialog.getByRole('combobox').locator('option').count(), 2);
            await colors.nth(3).press('Enter');
            assert.equal(await selected(), await colors.nth(3).textContent());
            assert.equal(await colors.nth(3).getAttribute('aria-pressed'), 'true');
            const canvas = dialog.locator('.pc-photo canvas');
            await canvas.press('ArrowRight');
            await canvas.press('Shift+ArrowDown');
            const sampled = await canvas.evaluate(el => {
                const pixel = el.getContext('2d').getImageData(Math.floor(el.width / 2) + 1,
                    Math.floor(el.height / 2) + Math.round(el.height / 20), 1, 1).data;
                return '#' + Array.from(pixel.slice(0, 3), v => v.toString(16).padStart(2, '0')).join('').toUpperCase();
            });
            assert.equal(await selected(), sampled);
            assert.equal(await dialog.locator('.pc-loupe').innerText(), sampled);
            await dialog.getByRole('button', {name: 'Next photo'}).press('Space');
            assert.equal(await dialog.getByRole('combobox').inputValue(), '1');
            await dialog.getByRole('button', {name: 'Previous photo'}).press('Enter');
            assert.equal(await dialog.getByRole('combobox').inputValue(), '0');
            await page.keyboard.press('Control+s');
            await page.keyboard.press('Escape');
            await dialog.waitFor({state: 'detached'});
            assert.ok(await open.evaluate(el => el.matches(':focus')));
            assert.equal(await field.inputValue(), original);
            assert.deepEqual(requests.slice(start), []);
            const after = await call({path: base});
            for (const key of ['pages', 'audits', 'revision', 'releaseCount']) assert.deepEqual(after[key], before[key]);
        });
    }

    test('Photo colors tune from the exact sample, restore by keyboard and discard all adjustments on cancel', async t => {
        const {open, page, dialog, field, apply, selected, requests, before, call} = await setup(t, 390);
        const opening = await field.inputValue();
        const local = await logo(page);
        await open.press('Enter');
        await dialog.locator('[data-tone]').first().waitFor();
        const index = requests.length;
        await dialog.locator('input[type=file]').setInputFiles(local);
        const shade = dialog.getByRole('slider', {name: 'Shade'});
        const reset = dialog.getByRole('button', {name: 'Restore sampled color'});
        await dialog.locator('[data-tone="#19683e"]').press('Enter');
        assert.equal(await selected(), '#19683E');
        assert.ok(await reset.isDisabled());
        for (let i = 0; i < 10; ++i) await shade.press('ArrowRight');
        assert.equal(await selected(), '#8CB49F');
        assert.equal(await shade.getAttribute('aria-valuetext'), '50% lighter');
        assert.equal(await dialog.locator('[data-photo-ink]').innerText(), 'Black text');
        await shade.press('Home');
        assert.equal(await selected(), '#000000');
        assert.equal(await dialog.locator('[data-photo-ink]').innerText(), 'White text');
        assert.equal(await dialog.locator('[data-photo-ratio]').innerText(), '21.0:1 contrast');
        await shade.press('End');
        assert.equal(await selected(), '#FFFFFF');
        await reset.press('Enter');
        assert.ok(await shade.evaluate(el => el.matches(':focus')));
        assert.equal(await selected(), '#19683E');
        await shade.press('ArrowRight');
        await dialog.locator('[data-tone="#ffc700"]').press('Enter');
        assert.equal(await shade.inputValue(), '0');
        assert.equal(await selected(), '#FFC700');
        for (let i = 0; i < 10; ++i) await shade.press('ArrowLeft');
        assert.equal(await selected(), '#806400');
        assert.equal(await shade.getAttribute('aria-valuetext'), '50% darker');
        for (let i = 0; i < 10; ++i) await shade.press('ArrowRight');
        assert.equal(await selected(), '#FFC700');
        await shade.press('Home');
        await dialog.locator('.pc-photo canvas').click({position: {x: 5, y: 5}});
        assert.ok(await shade.isHidden());
        assert.ok(await apply.isDisabled());
        await dialog.locator('[data-photo-previous]').press('Enter');
        assert.equal(await shade.inputValue(), '0');
        await shade.press('End');
        await page.keyboard.press('Escape');
        assert.ok(await open.evaluate(el => el.matches(':focus')));
        assert.equal(await field.inputValue(), opening);
        assert.deepEqual(requests.slice(index), []);
        assert.deepEqual((await call({path: base})).pages, before.pages);
    });

    for (const mode of ['a point sample', 'a tuned shade']) {
        test('Photo colors apply ' + mode + ' and preserve the resulting ink through checked release', async t => {
            const {page, editor, frame, ready, call, before, field, open, dialog, apply, selected} = await setup(t, 1200, true);
            await open.press('Enter');
            const image = dialog.locator('.pc-photo canvas');
            await image.click({position: {x: 57, y: 93}});
            if (mode === 'a tuned shade') {
                const source = await selected();
                const shade = dialog.getByRole('slider', {name: 'Shade'});
                const direction = source === '#FFFFFF' ? 'ArrowLeft' : 'ArrowRight';
                for (let i = 0; i < 6; ++i) await shade.press(direction);
                assert.notEqual(await selected(), source);
                assert.equal(await dialog.locator('.pc-loupe').innerText(), source);
            }
            const color = await selected();
            assert.match(color, /^#[0-9A-F]{6}$/);
            const ink = await dialog.locator('[data-photo-ink]').textContent();
            const ratio = parseFloat(await dialog.locator('[data-photo-ratio]').textContent());
            assert.ok(ratio >= 4.5);
            await apply.press('Enter');
            await ready();
            assert.equal(await field.inputValue(), color);
            const expected = [color.toLowerCase(), ink === 'White text' ? '#fff' : '#000'];
            assert.deepEqual(await contrast(frame), expected);
            assert.deepEqual((await call({path: base})).pages, before.pages);
            await editor.locator('[data-canvas-save]').press('Enter');
            await page.waitForURL(/\/pages\/\d+#design-1$/);
            await ready();
            assert.deepEqual(await contrast(frame), expected);
            await page.goto(origin + base + '/releases');
            await page.getByRole('checkbox', {name: 'I approve selecting this reviewed release.'}).check();
            await page.getByRole('button', {name: 'Publish checked release'}).click();
            await page.getByRole('status').waitFor();
            await page.goto(publicOrigin + '/');
            assert.deepEqual(await contrast(page), expected);
            assert.equal(await page.locator('.photo-colors, [data-accent-photo]').count(), 0);
        });
    }

    for (const part of ['header', 'footer', 'styles']) {
        test('Photo colors preview, compare and save the ' + part + ' separately from page edits', async t => {
            const harness = siteDesignHarness({fixture, mount, origin, base}, part);
            const {launch, ready, panel, editor, page, call, before, save} = await harness.open(t, 390, 'create?design=studio');
            await launch();
            if (part === 'styles') {
                await panel.locator('[data-design-tab=colors]').click();
                await panel.locator('[data-style-source=site]').click();
                await ready();
            }
            const color = panel.locator('[data-design-custom]');
            const original = await color.inputValue();
            const open = panel.getByRole('button', {name: 'Pick from photo'});
            const dialog = panel.locator('.photo-colors[open]');
            await open.press('Enter');
            await dialog.locator('[data-tone]').last().press('Enter');
            await page.keyboard.press('Escape');
            assert.equal(await color.inputValue(), original);
            assert.ok(await open.evaluate(el => el.matches(':focus')));
            await open.press('Enter');
            const choice = dialog.locator('[data-tone]').last();
            await choice.press('Enter');
            const initial = await choice.getAttribute('data-tone');
            await dialog.getByRole('slider', {name: 'Shade'}).press(initial === '#ffffff' ? 'ArrowLeft' : 'ArrowRight');
            const value = (await dialog.locator('[data-photo-after]').textContent()).toLowerCase();
            assert.notEqual(value, initial);
            assert.equal(await color.inputValue(), original);
            await dialog.locator('[data-photo-use]').press('Enter');
            await ready();
            assert.equal(await color.inputValue(), value);
            assert.equal(await panel.locator('[data-page-hex]').inputValue(), value.toUpperCase());
            await panel.locator('[data-design-compare]').press('Enter');
            await ready();
            assert.ok(await panel.locator('[data-design-save]').isDisabled());
            await panel.locator('[data-design-compare]').press('Enter');
            await ready();
            await save();
            assert.equal(await color.inputValue(), value);
            await panel.locator('[data-design-close]').press('Enter');
            await panel.waitFor({state: 'detached'});
            assert.ok(await editor.isVisible());
            if (part === 'styles') {
                await editor.locator('[data-canvas-preview][aria-busy=false] iframe:visible').waitFor();
                assert.equal(await editor.locator('[data-photo-accent]:visible').count(), 0);
                await editor.locator('[data-canvas-setup]').press('Enter');
                await editor.locator('[data-visual-page] [data-accent-photo]').press('Enter');
                await editor.getByText(/Site styles override this page accent/).waitFor();
                await page.keyboard.press('Escape');
            }
            const saved = await call({path: base});
            assert.deepEqual(saved.pages, before.pages);
            assert.equal(saved.releaseCount, before.releaseCount);
        });
    }

    test('Photo colors group nearby shades, preserve flat colors and never invent an opaque background', () => {
        const red = [208, 38, 64, 255], gold = [245, 186, 74, 255];
        const transparent = [0, 0, 0, 0], translucent = [0, 255, 0, 211];
        assert.deepEqual(photoPalette([...transparent, ...translucent]), []);
        assert.deepEqual(photoPalette([...red, ...red, ...transparent]), ['#d02640']);
        const mixed = [...gold, ...red, ...red, ...translucent, 208, 39, 64, 255];
        assert.deepEqual(photoPalette(mixed), ['#d02640', '#f5ba4a']);
    });


    async function logo(page) {
        // Transparent outside two flat colors, with no server asset or file path.
        const data = await page.evaluate(() => {
            const canvas = document.createElement('canvas');
            canvas.width = 128;
            canvas.height = 72;
            const draw = canvas.getContext('2d');
            draw.fillStyle = '#19683e';
            draw.fillRect(10, 10, 54, 52);
            draw.fillStyle = '#ffc700';
            draw.fillRect(64, 10, 54, 52);
            return canvas.toDataURL();
        });
        return {name: 'my-private-mark.png', mimeType: 'image/png', buffer: Buffer.from(data.split(',')[1], 'base64')};
    }

    // Read the rendered chip, not just its author-supplied CSS value. All
    // imagery is synthetic and the screenshot buffer never reaches disk.
    async function comparisonChipPaint(page, locator) {
        const pseudo = await locator.evaluate(el => {
            const style = getComputedStyle(el, '::before');
            return {width: parseFloat(style.width), height: parseFloat(style.height)};
        });
        assert.ok(pseudo.width >= 8 && pseudo.height >= 8);
        const bytes = await locator.screenshot({scale: 'css', animations: 'disabled'});
        return page.evaluate(async ({base64, pseudo}) => {
            const bitmap = await createImageBitmap(new Blob([Uint8Array.from(atob(base64), c => c.charCodeAt(0))],
                {type: 'image/png'}));
            const canvas = document.createElement('canvas');
            canvas.width = bitmap.width;
            canvas.height = bitmap.height;
            const context = canvas.getContext('2d');
            context.drawImage(bitmap, 0, 0);
            bitmap.close();
            const x = Math.floor(pseudo.width / 2), y = Math.floor(canvas.height / 2);
            const pixels = context.getImageData(x - 1, y - 1, 3, 3).data;
            return Array.from({length: 9}, (_, index) => Array.from(pixels.slice(index * 4, index * 4 + 3)));
        }, {base64: bytes.toString('base64'), pseudo});
    }

    for (const dark of [false, true]) {
        test('Photo colors paint current and selected chips in the actual forced palette, dark=' + dark, async t => {
            const {page, open, field, dialog, ready, selected, requests, call, before} = await setup(t, 320, false, dark);
            await field.fill('#19683E');
            await field.press('Tab');
            await ready();
            const start = requests.length;
            await open.press('Enter');
            await dialog.locator('input[type=file]').setInputFiles(await logo(page));
            const gold = dialog.locator('[data-tone="#ffc700"]');
            await gold.waitFor();
            for (const [width, height, size] of [[320, 568, 200], [1200, 650, 100]]) {
                await page.setViewportSize({width, height});
                await page.evaluate(n => document.documentElement.style.fontSize = n + '%', size);
                for (const forcedColors of ['none', 'active']) {
                    await page.emulateMedia({forcedColors});
                    await gold.press('Enter');
                    assert.equal(await gold.getAttribute('aria-pressed'), 'true');
                    assert.equal(await selected(), '#FFC700');
                    const current = dialog.locator('[data-photo-before]'), proposed = dialog.locator('[data-photo-after]');
                    assert.equal(await current.textContent(), '#19683E');
                    for (const [chip, rgb] of [[current, [25, 104, 62]], [proposed, [255, 199, 0]]]) {
                        const pixels = await comparisonChipPaint(page, chip);
                        assert.deepEqual(pixels, Array.from({length: 9}, () => rgb),
                            width + 'px / ' + size + '% / ' + forcedColors + ' / ' + await chip.textContent());
                        assert.equal(await chip.evaluate(el => getComputedStyle(el).forcedColorAdjust), 'auto',
                            'Hex text remains in the system palette');
                    }
                    assert.equal(await gold.evaluate(el => getComputedStyle(el).forcedColorAdjust), 'auto');
                    if (forcedColors === 'active') {
                        const colors = await gold.evaluate(el => {
                            const reference = document.createElement('span');
                            reference.style.cssText = 'position:absolute;visibility:hidden;forced-color-adjust:none;color:ButtonText;background:ButtonFace;border:2px solid Highlight';
                            document.body.append(reference);
                            const system = getComputedStyle(reference), actual = getComputedStyle(el);
                            const result = {actual: [actual.color, actual.backgroundColor, actual.borderTopColor],
                                system: [system.color, system.backgroundColor, system.borderTopColor]};
                            reference.style.color = 'CanvasText';
                            result.text = getComputedStyle(reference).color;
                            reference.remove();
                            return result;
                        });
                        assert.deepEqual(colors.actual, colors.system, 'Native button stays in system colors');
                        for (const chip of [current, proposed]) {
                            assert.equal(await chip.evaluate(el => getComputedStyle(el).color), colors.text,
                                'Hex text uses the system text color');
                        }
                    }
                }
            }
            const graph = await page.evaluate(() => performance.getEntriesByType('resource').map(entry => {
                const url = new URL(entry.name);
                return url.pathname + url.search;
            }));
            for (const asset of ['builder-canvas-page.js?v=12', 'builder-canvas-site.js?v=photo-stack-release-composed-20261230',
                'builder-canvas-photo-colors.js?v=4', 'builder-canvas-photo-colors.css?v=3']) {
                const path = '/assets/' + asset;
                assert.deepEqual(graph.filter(url => url.split('?')[0] === path.split('?')[0]), [path]);
            }
            await page.keyboard.press('Escape');
            await dialog.waitFor({state: 'detached'});
            assert.ok(await open.evaluate(el => el.matches(':focus')));
            assert.equal(await field.inputValue(), '#19683E');
            assert.deepEqual(requests.slice(start), []);
            const after = await call({path: base});
            for (const key of ['pages', 'audits', 'revision', 'releaseCount']) assert.deepEqual(after[key], before[key]);
        });
    }

    test('Photo colors accept a tap immediately after dragging on the image without trapping dialog scroll', async t => {
        const {page, open, field, dialog, apply, selected, ready} = await setup(t, 390);
        await open.press('Enter');
        await dialog.locator('input[type=file]').setInputFiles(await logo(page));
        await dialog.locator('[data-tone="#ffc700"]').waitFor();
        const image = dialog.locator('.pc-photo canvas');
        const session = await page.context().newCDPSession(page);
        const touch = (type, ...touchPoints) => session.send('Input.dispatchTouchEvent', {type, touchPoints});
        await image.scrollIntoViewIfNeeded();
        const box = await image.boundingBox();
        const y = box.y + box.height / 2;
        await touch('touchStart', {x: box.x + box.width / 4, y});
        assert.equal(await selected(), '#19683E');
        await touch('touchMove', {x: box.x + box.width * .75, y});
        await touch('touchEnd');
        assert.equal(await selected(), '#FFC700');
        const button = await apply.boundingBox();
        await touch('touchStart', {x: button.x + button.width / 2, y: button.y + button.height / 2});
        await touch('touchEnd');
        await dialog.waitFor({state: 'hidden'});
        await ready();
        assert.equal((await field.inputValue()).toUpperCase(), '#FFC700');

        await page.setViewportSize({width: 390, height: 480});
        await open.press('Enter');
        const body = dialog.locator('.pc-body');
        await body.waitFor();
        const bounds = await body.boundingBox();
        const x = bounds.x + 4;
        const top = bounds.y + bounds.height * .75;
        await touch('touchStart', {x, y: top});
        await touch('touchMove', {x, y: top - 40});
        await touch('touchMove', {x, y: top - 100});
        await touch('touchEnd');
        await page.waitForFunction(() => document.querySelector('.photo-colors[open] .pc-body').scrollTop > 0);
        await session.detach();
    });

    test('Photo colors sample a local logo without uploading, recording or submitting the file', async t => {
        const {page, open, field, dialog, apply, selected, ready, preview} = await setup(t, 320);
        const original = await field.inputValue();
        const traffic = [];
        const local = await logo(page);
        await open.press('Enter');
        const picker = dialog.locator('input[type=file]');
        const image = dialog.locator('.pc-photo canvas');
        await image.waitFor();
        page.on('request', request => traffic.push(request));
        const choosing = page.waitForEvent('filechooser');
        await dialog.getByRole('button', {name: 'Choose file'}).press('Enter');
        await (await choosing).setFiles(local);
        await dialog.locator('[data-tone="#ffc700"]').waitFor();
        assert.equal(await picker.inputValue(), '');
        assert.equal(await dialog.locator('[data-tone]').count(), 2);
        await image.click({position: {x: 5, y: 5}});
        await dialog.getByText(/This point is transparent/).waitFor();
        assert.ok(await apply.isDisabled());
        assert.equal(await field.inputValue(), original);
        await image.press('ArrowRight');
        await image.click();
        assert.equal(await selected(), '#FFC700');
        await image.press('ArrowLeft');
        assert.equal(await selected(), '#19683E');
        await dialog.locator('[data-photo-previous]').press('Enter');
        await dialog.locator('[data-photo-next]').press('Enter');
        assert.equal(await dialog.locator('[data-tone]').count(), 2);
        await dialog.locator('[data-tone="#ffc700"]').press('Enter');
        assert.deepEqual(traffic, []);
        await apply.press('Enter');
        await ready();
        assert.equal(await field.inputValue(), '#FFC700');
        assert.deepEqual(traffic.filter(r => r.method() !== 'GET').map(r => new URL(r.url()).pathname), [base + '/canvas']);
        assert.ok(traffic.every(r => !(r.postData() || '').includes(local.name)));
        assert.equal(await preview.locator('iframe').count(), 1);
        assert.ok(!await page.evaluate(name => [document.body.innerHTML, JSON.stringify(localStorage),
            JSON.stringify(sessionStorage)].some(text => text.includes(name)), local.name));
        await open.press('Enter');
        await dialog.locator('[data-tone]').first().waitFor();
        assert.equal(await dialog.locator('option').count(), 2, 'local image was discarded on close');
        await dialog.locator('[data-photo-cancel]').click();
    });

    test('Photo colors reject invalid files and ignore a late decode after changing photos or reopening', async t => {
        const {page, open, field, dialog, apply, selected, requests} = await setup(t, 768);
        const original = await field.inputValue();
        const start = requests.length;
        await open.press('Enter');
        const upload = dialog.locator('input[type=file]');
        const local = await logo(page);
        for (const buffer of [Buffer.from('<svg></svg>'), local.buffer.subarray(0, 12), Buffer.alloc(2 * 1024 * 1024 + 1)]) {
            await upload.setInputFiles({...local, buffer});
            await dialog.getByText(/Choose a readable/).waitFor();
            assert.ok(await apply.isDisabled());
            assert.equal(await dialog.locator('[data-tone]').count(), 0);
            await dialog.locator('select').selectOption('0');
        }
        await page.evaluate(() => {
            const decode = window.createImageBitmap.bind(window);
            window.createImageBitmap = async file => {
                await new Promise(resolve => { window.resumePhoto = resolve; });
                const bitmap = await decode(file);
                const close = bitmap.close.bind(bitmap);
                bitmap.close = () => { close(); window.closedPhotos = (window.closedPhotos || 0) + 1; };
                return bitmap;
            };
        });
        for (const reopen of [false, true]) {
            await upload.setInputFiles(local);
            await page.waitForFunction(() => !!window.resumePhoto);
            assert.ok(await apply.isDisabled());
            if (reopen) {
                await page.keyboard.press('Escape');
                await open.press('Enter');
            }
            await dialog.locator('select').selectOption('1');
            const expected = await selected();
            await page.evaluate(() => { window.resumePhoto(); window.resumePhoto = null; });
            await page.waitForFunction(count => window.closedPhotos === count, reopen ? 2 : 1);
            assert.equal(await selected(), expected);
            assert.equal(await dialog.locator('option').count(), 2);
        }
        assert.equal(await field.inputValue(), original);
        assert.deepEqual(requests.slice(start), []);
    });

    test('Photo colors ignore untrusted or unavailable preview images and refuse to apply an obsolete sample', async t => {
        const {page, open, field, frame, dialog, apply, requests} = await setup(t, 1200);
        const original = await field.inputValue();
        const start = requests.length;
        await frame.locator('body').evaluate(el => {
            const doc = el.ownerDocument;
            const first = doc.querySelector('img');
            for (const url of ['https://other.invalid/photo.jpg', '/uploads/service-11/foreign.png',
                '/uploads/service-10/nested/private.png', '/assets/unrelated.png', '/uploads/service-10/pending.png']) {
                const copy = first.cloneNode();
                Object.defineProperty(copy, 'currentSrc', {value: new URL(url, doc.baseURI).href});
                if (url.endsWith('pending.png')) Object.defineProperty(copy, 'complete', {value: false});
                doc.querySelector('main').append(copy);
            }
        });
        await open.press('Enter');
        await dialog.locator('[data-tone]').first().waitFor();
        assert.equal(await dialog.locator('option').count(), 2);
        await dialog.getByRole('slider', {name: 'Shade'}).press('End');
        await frame.locator('body').evaluate(el => el.querySelectorAll('img').forEach(image => image.remove()));
        await apply.press('Enter');
        await dialog.getByText(/Reopen photo colors/).waitFor();
        assert.ok(await apply.isDisabled());
        await page.keyboard.press('Escape');
        await open.press('Enter');
        await dialog.getByText('Choose a photo or logo').waitFor();
        assert.equal(await dialog.locator('option').count(), 0);
        assert.ok(await apply.isDisabled());
        assert.equal(await field.inputValue(), original);
        assert.deepEqual(requests.slice(start), []);
    });

    test('Photo colors keep controls reachable in a short window, with enlarged text and forced colors', async t => {
        const {page, open, dialog, apply} = await setup(t, 320);
        await open.press('Enter');
        for (const [width, height, size] of [[568, 320, 100], [320, 568, 200], [768, 900, 200], [1200, 650, 100]]) {
            await page.setViewportSize({width, height});
            await page.evaluate(n => document.documentElement.style.fontSize = n + '%', size);
            await page.emulateMedia({forcedColors: 'active'});
            const button = dialog.locator('[data-tone]').last();
            await button.press('Enter');
            assert.equal(await button.getAttribute('aria-pressed'), 'true');
            await dialog.getByRole('slider', {name: 'Shade'}).press('ArrowLeft');
            for (const el of [dialog, dialog.locator('.pc-shade'), dialog.locator('.pc-body'), dialog.locator('.pc-colors'), dialog.locator('.pc-actions')]) {
                assert.ok(await fits(el), width + 'px at ' + size + '%');
            }
            await apply.focus();
            assert.ok(await apply.evaluate(el => {
                const box = el.getBoundingClientRect();
                return box.top >= 0 && box.bottom <= innerHeight;
            }));
        }
    });


    test('Photo colors keep ordinary controls available when optional styles fail and retry on request', async t => {
        const {page, open, field, dialog, editor} = await setup(t, 1200);
        await page.route('**/assets/builder-canvas-photo-colors.css*', route => route.abort(), {times: 1});
        await open.press('Enter');
        await editor.getByText(/Photo colors are unavailable/).waitFor();
        assert.equal(await dialog.count(), 0);
        await field.fill('#236A38');
        await field.press('Tab');
        assert.equal(await field.inputValue(), '#236A38');
        await open.press('Enter');
        await dialog.waitFor();
        assert.equal(await dialog.locator('[data-photo-before]').textContent(), '#236A38');
        await dialog.locator('[data-photo-close]').press('Enter');
        assert.equal(await field.inputValue(), '#236A38');
    });

    test('Photo colors on a blank page skip the style example and keep local samples out of the draft', async t => {
        const {launch, panel, page, call, before, ready} = await siteDesignHarness({fixture, mount, origin, base}, 'styles')
            .open(t, 320, 'create');
        await launch();
        await panel.locator('[data-design-tab=colors]').press('Enter');
        await panel.locator('[data-style-source=site]').press('Enter');
        await ready();
        const picker = panel.locator('.photo-colors');
        await panel.locator('[data-accent-photo]').press('Enter');
        await picker.getByText('Choose a photo or logo').waitFor();
        assert.equal(await picker.locator('option').count(), 0);
        assert.ok(await picker.locator('[data-photo-use]').isDisabled());
        await picker.locator('input[type=file]').setInputFiles(await logo(page));
        await picker.locator('[data-tone="#ffc700"]').press('Space');
        await picker.locator('[data-photo-use]').press('Enter');
        await ready();
        assert.equal(await panel.locator('[data-design-custom]').inputValue(), '#ffc700');
        assert.deepEqual((await call({path: base})).pages, before.pages);
    });


    test('Photo colors start at the inspected image, return focus on cancel and reveal the new page accent', async t => {
        const {field, editor, dialog, apply, ready, open} = await setup(t, 1200);
        const original = await field.inputValue();
        await editor.locator('[data-page-back]').press('Enter');
        const shortcut = editor.getByRole('button', {name: 'Pick page color from this photo'}).first();
        await shortcut.waitFor();
        await shortcut.press('Enter');
        const source = dialog.locator('select');
        assert.equal(await source.locator('option:checked').innerText(), '1 · Selected photo');
        await dialog.getByRole('button', {name: 'Cancel'}).click();
        assert.ok(await shortcut.evaluate(el => el.matches(':focus')));
        assert.equal(await editor.locator('[data-visual-page] [data-page-hex]').inputValue(), original);
        await shortcut.press('Space');
        const choice = dialog.locator('[data-tone]').last();
        await choice.click();
        const expected = await choice.textContent();
        await apply.press('Enter');
        await ready();
        assert.ok(await open.evaluate(el => el.matches(':focus')));
        assert.equal(await field.inputValue(), expected);
        await editor.locator('[data-visual-page] [data-accent-reset]').press('Enter');
        await ready();
        assert.equal(await field.inputValue(), original);
    });

    test('Photo colors start with the selected gallery tile without changing image order or captions', async t => {
        const call = fixture(t);
        const path = base + '/pages/1';
        const before = await call({path});
        const block = {type: 'gallery', heading: 'The space',
            items: ['/assets/builder-demos/studio-hero.webp', '/assets/builder-demos/studio-detail.webp'],
            photo_settings: [null, {caption: 'The reading room'}], style: {layout: 'split'}};
        const saved = await call({method: 'POST', path, form: {
            _csrf: 'authoring-release-token', title: 'Studio', slug: '/', is_homepage: '1',
            access_revision: String(before.pages.find(p => Number(p.id) === 1).current_revision_id),
            content_mode: 'blocks', block_stack_json: JSON.stringify([block]),
        }});
        assert.equal(saved.status, 302);
        const {context, unexpected} = await mount(t, call, {width: 320, js: true, dark: true});
        const page = await context.newPage();
        page.setDefaultTimeout(7000);
        await page.goto(origin + path + '#design');
        const editor = page.locator('.visual-editor[open]');
        await editor.locator('[data-canvas-preview][aria-busy=false] iframe:visible').waitFor();
        const tiles = editor.locator('[data-visual-photo]');
        const shortcut = editor.locator('[data-photo-accent]');
        const dialog = editor.locator('.photo-colors');
        const stack = page.locator('[data-stack-input]');
        const original = await stack.inputValue();
        await shortcut.press('Enter');
        await dialog.locator('[data-tone]').first().waitFor();
        const first = await dialog.locator('[data-tone]').allTextContents();
        await dialog.getByRole('button', {name: 'Cancel'}).press('Enter');
        await tiles.nth(1).press('Enter');
        await shortcut.press('Space');
        await dialog.locator('[data-tone]').first().waitFor();
        const second = await dialog.locator('[data-tone]').allTextContents();
        assert.notDeepEqual(second, first);
        await dialog.locator('select').selectOption('1');
        assert.deepEqual(await dialog.locator('[data-tone]').allTextContents(), first);
        await dialog.locator('[data-photo-use]').click();
        await editor.locator('[data-visual-page] [data-accent-photo]').waitFor();
        assert.equal(await stack.inputValue(), original);
        assert.deepEqual(unexpected, []);
    });

}
