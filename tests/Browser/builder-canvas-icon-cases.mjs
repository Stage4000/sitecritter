import assert from 'node:assert/strict';
import {siteDesignHarness} from './builder-site-design-harness.mjs';

const icon = root => root.locator('head link[rel=icon]').getAttribute('href');
const svg = async frame => Buffer.from((await icon(frame)).split(',')[1], 'base64').toString();
async function swatch(page, transparent = false) {
    const data = await page.evaluate(empty => {
        const canvas = document.createElement('canvas');
        canvas.width = 256;
        canvas.height = 128;
        const paint = canvas.getContext('2d');
        if (!empty) {
            const fill = paint.createLinearGradient(0, 0, 256, 128);
            fill.addColorStop(0, '#db2132');
            fill.addColorStop(1, '#1759bf');
            paint.fillStyle = fill;
            paint.fillRect(0, 0, 256, 128);
        }
        return canvas.toDataURL();
    }, transparent);
    return {name: 'private-original.png', mimeType: 'image/png', buffer: Buffer.from(data.split(',')[1], 'base64')};
}

export function registerCanvasIconCases(options) {
    const {test, base, origin, publicOrigin} = options;
    const {open, send, endpoint} = siteDesignHarness(options, 'styles');

    test('Site icon opens from Finder and previews real light and dark tabs without changing the page', async t => {
        const {page, editor, panel, frame, ready, call, before, save, launch} = await open(t, 1440, '1');
        const stack = page.locator('[data-stack-input]');
        const initial = await stack.inputValue();
        await editor.locator('[data-finder-open]').press('Enter');
        const search = editor.getByRole('combobox', {name: 'Find in Builder'});
        await search.fill('favicon');
        await search.press('Enter');
        await ready();
        assert.ok(await panel.locator('[data-icon-text]').isVisible());
        assert.equal(await panel.locator('[data-design-save]').isEnabled(), false);
        await panel.locator('[data-icon-use]').press('Enter');
        await ready();
        assert.match(await svg(frame), />SS<\/text>/);
        const field = panel.locator('[data-icon-text]');
        await field.fill('<img>');
        assert.equal(await field.getAttribute('aria-invalid'), 'true');
        assert.ok(await panel.locator('[data-design-save]').isDisabled());
        await field.fill('É2');
        await panel.locator('[data-icon-shape=circle]').press('Enter');
        await ready();
        assert.match(await svg(frame), /rx="32".*>É2<\/text>/);
        const compare = panel.locator('[data-design-compare]');
        await compare.press('Enter');
        await ready();
        assert.equal(await frame.locator('link[rel=icon]').count(), 0);
        assert.equal(await panel.locator('[data-icon-status]').textContent(), 'No site icon');
        await compare.press('Enter');
        await ready();
        const current = await icon(frame);
        const samples = panel.locator('[data-icon-preview] img');
        assert.deepEqual(await samples.evaluateAll(async elements => Promise.all(elements.map(async image => {
            await image.decode();
            return [image.src, image.naturalWidth, image.clientWidth];
        }))), [64,16,16].map(width => [current, 64, width]));
        await save();
        await panel.locator('[data-design-close]').press('Enter');
        assert.equal(await stack.inputValue(), initial);
        assert.deepEqual((await send(call)).pages, before.pages);
        await page.goto(origin + base + '/pages/1#design');
        await launch();
        await panel.locator('[data-design-tab=icon]').press('Enter');
        assert.equal(await field.inputValue(), 'É2');
        assert.equal(await icon(frame), current);
        await panel.locator('[data-icon-remove]').press('Enter');
        await ready();
        await panel.locator('[data-design-close]').press('Enter');
        await panel.locator('[data-design-discard]').press('Enter');
        assert.equal(JSON.parse((await send(call)).body).snapshot.design.icon.value, 'É2');
    });

    test('Site icon symbols retain custom color across looks and remain usable at 320px and 200% text', async t => {
        const {panel, launch, ready, page, frame} = await open(t, 390, 'create');
        await launch();
        await panel.locator('[data-design-tab=icon]').press('Enter');
        await panel.locator('[data-icon-mode=symbol]').press('Enter');
        assert.equal(await panel.locator('[data-icon-symbol]').count(), 18);
        await panel.locator('[data-icon-symbol=bread]').press('Enter');
        await ready();
        await panel.locator('[data-icon-color]').fill('#ffffff');
        await ready();
        assert.match(await svg(frame), /fill="#ffffff".*fill="#000".*<path/);
        for (const [width, height, scale] of [[320,568,100],[320,568,200],[667,375,200],[768,900,100],[1200,795,100]]) {
            await page.setViewportSize({width, height});
            await page.evaluate(size => { document.documentElement.style.fontSize = size + '%'; }, scale);
            for (const mode of ['initials','picture','symbol']) {
                await panel.locator('[data-icon-mode=' + mode + ']').press('Enter');
                assert.deepEqual(await panel.evaluate(el => [el, ...el.querySelectorAll('fieldset,.site-icon,.site-icon-preview,.site-design-tabs')]
                    .filter(node => node.scrollWidth > node.clientWidth + 1).map(node => node.className)), [], width + ' at ' + scale + '%');
            }
        }
        await panel.locator('[data-design-tab=looks]').press('Enter');
        await panel.locator('[data-style-look=grove]').press('Enter');
        await ready();
        assert.match(await svg(frame), /fill="#ffffff"/);
        await panel.locator('[data-design-tab=icon]').press('Enter');
        await panel.locator('[data-icon-accent]').press('Enter');
        await ready();
        assert.match(await svg(frame), /fill="#21634e".*fill="#fff"/);
    });

    test('Site icon crops locally by keyboard and pointer and saves only a 64px pixel square', async t => {
        const {page, panel, ready, launch, save, call, frame, before} = await open(t, 1200, '1');
        const posts = [];
        page.on('request', request => { if (request.postData()) posts.push(request.postData()); });
        await launch();
        await panel.locator('[data-design-tab=icon]').press('Enter');
        await panel.locator('[data-icon-mode=picture]').press('Enter');
        const input = panel.locator('[data-icon-file]');
        const original = await swatch(page);
        await input.setInputFiles(original);
        const crop = panel.locator('[data-icon-crop] canvas');
        await crop.waitFor();
        await ready();
        const start = await icon(frame);
        assert.match(start, /^data:image\/png;base64,/);
        await crop.press('Shift+ArrowLeft');
        await ready();
        const moved = await icon(frame);
        assert.notEqual(moved, start);
        const rect = await crop.boundingBox();
        await page.mouse.move(rect.x + 80, rect.y + 80);
        await page.mouse.down();
        await page.mouse.move(rect.x + 120, rect.y + 80);
        await page.mouse.up();
        await ready();
        assert.notEqual(await icon(frame), moved);
        await panel.locator('[data-icon-center]').press('Enter');
        await ready();
        assert.equal(await icon(frame), start);
        await panel.locator('[data-icon-zoom]').press('ArrowRight');
        await ready();
        assert.notEqual(await icon(frame), start);
        await panel.locator('[data-icon-fit=contain]').press('Enter');
        await ready();
        const result = await icon(frame);
        await save();
        assert.equal(await icon(frame), result);
        assert.ok(await crop.isHidden());
        const after = await send(call);
        assert.equal(after.selectedId, before.selectedId);
        const picture = JSON.parse(after.body).snapshot.design.icon;
        assert.deepEqual(Object.keys(picture).sort(), ['type','value']);
        assert.equal(picture.type, 'picture');
        const bytes = Buffer.from(picture.value, 'base64');
        assert.equal(bytes.length, 64 * 64 * 4);
        assert.equal(bytes[3], 0);
        assert.equal(bytes[32 * 64 * 4 + 3], 255);
        assert.ok(posts.length && posts.every(body => !body.includes(original.name) &&
            !decodeURIComponent(body).includes(original.buffer.toString('base64'))));
    });

    test('Site icon rejects disguised files and empty crops and drops pending decodes on mode change', async t => {
        const {page, panel, launch, ready, frame, call, before} = await open(t, 390);
        await launch();
        await panel.locator('[data-design-tab=icon]').press('Enter');
        await panel.locator('[data-icon-use]').press('Enter');
        await ready();
        const initial = await icon(frame);
        await panel.locator('[data-icon-mode=picture]').press('Enter');
        const input = panel.locator('[data-icon-file]');
        const issue = panel.locator('[data-icon-error]');
        for (const file of [{name: 'unsafe.png', mimeType: 'image/png', buffer: Buffer.from('<svg/>')},
            {name: 'huge.png', mimeType: 'image/png', buffer: Buffer.alloc(5 * 1024 * 1024 + 1)}, await swatch(page, true)]) {
            await input.setInputFiles(file);
            await issue.filter({hasText: /Choose a PNG|transparent/}).waitFor();
            assert.ok(await panel.locator('[data-design-save]').isDisabled());
        }
        await panel.locator('[data-icon-dismiss]').press('Enter');
        await ready();
        assert.equal(await icon(frame), initial);
        assert.ok(await panel.locator('[data-design-save]').isEnabled());
        await panel.locator('[data-icon-mode=picture]').press('Enter');
        await page.evaluate(() => {
            const create = window.createImageBitmap;
            window.createImageBitmap = async file => {
                const bitmap = await create(file);
                await new Promise(resolve => { window.returnBitmap = resolve; });
                window.lateBitmap = bitmap;
                return bitmap;
            };
        });
        await input.setInputFiles(await swatch(page));
        await page.waitForFunction(() => !!window.returnBitmap);
        assert.ok(await panel.locator('[data-design-save]').isDisabled());
        await panel.locator('[data-icon-mode=initials]').press('Enter');
        await page.evaluate(() => window.returnBitmap());
        await ready();
        assert.equal(await page.evaluate(() => window.lateBitmap.width), 0);
        assert.equal(await icon(frame), initial);
        assert.equal((await send(call)).audits, before.audits);
    });

    test('Site icon rejects a broken preview and a mismatched save receipt without losing the edit', async t => {
        const {page, panel, launch, ready, save, call, before} = await open(t, 320, '1');
        await launch();
        await panel.locator('[data-design-tab=icon]').press('Enter');
        await page.route(origin + base + '/canvas', async route => {
            const form = Object.fromEntries(new URLSearchParams(route.request().postData()));
            const result = await call({method: 'POST', path: base + '/canvas', form});
            const response = JSON.parse(result.body);
            response.html = response.html.replace(/data:image\/svg\+xml;base64,[^"]+/, 'data:image/svg+xml;base64,QUJD');
            await route.fulfill({json: response});
        }, {times: 1});
        await panel.locator('[data-icon-text]').press('Enter');
        await panel.locator('[data-design-retry]').waitFor();
        assert.ok(await panel.locator('[data-design-save]').isDisabled());
        assert.ok(await panel.locator('.site-icon-pin').isHidden());
        await panel.locator('[data-design-retry]').press('Enter');
        await ready();
        const pin = panel.locator('.site-icon-pin img');
        assert.ok(await pin.isVisible());
        const preview = await pin.getAttribute('src');
        await panel.locator('[data-design-next]').press('Enter');
        await ready();
        assert.equal(await pin.getAttribute('src'), preview);
        assert.ok(await panel.locator('.site-design-caption').evaluate(el => el.scrollWidth <= el.clientWidth + 1));
        await page.route(origin + endpoint, async route => {
            const receipt = JSON.parse((await send(call)).body);
            receipt.conflict = false;
            receipt.snapshot.version = '1'.repeat(64);
            receipt.snapshot.design.icon = {type: 'initials', value: 'X', color: 'accent', shape: 'soft'};
            await route.fulfill({json: receipt});
        }, {times: 1});
        await panel.locator('[data-design-save]').press('Enter');
        await panel.getByText(/Save could not be confirmed/).waitFor();
        assert.equal((await send(call)).audits, before.audits);
        assert.equal(await pin.getAttribute('src'), preview);
        await save();
        assert.equal(JSON.parse((await send(call)).body).snapshot.design.icon.value, 'SS');
    });

    test('Site icon shows each checked page in release review and keeps removal private until publication', async t => {
        const {page, panel, launch, ready, save, frame} = await open(t, 1440, '1');
        const publish = async () => {
            await page.goto(origin + base + '/releases');
            await page.getByRole('checkbox', {name: 'I approve selecting this reviewed release.'}).check();
            await page.getByRole('button', {name: 'Publish checked release'}).press('Enter');
            await page.getByRole('status').waitFor();
        };
        await publish();
        await page.goto(origin + base + '/pages/1#design');
        await launch();
        await panel.locator('[data-design-tab=icon]').press('Enter');
        await panel.locator('[data-icon-mode=symbol]').press('Enter');
        await panel.locator('[data-icon-symbol=spark]').press('Enter');
        await ready();
        const url = await icon(frame);
        await save();
        await panel.locator('[data-design-close]').press('Enter');
        await page.goto(origin + base + '/releases');
        await page.locator('[data-review-changes]').press('Enter');
        const metadata = page.locator('.wpv-metadata');
        await metadata.getByText('Updated site icon').waitFor();
        const address = page.locator('.website-preview[open] .wpv-address');
        assert.equal(await address.locator('img').getAttribute('src'), url);
        const readOnly = page.frameLocator('.website-preview[open] .wpv-viewport iframe');
        assert.equal(await readOnly.locator('link,script,form').count(), 0);
        assert.equal(await metadata.locator('img').getAttribute('src'), url);
        await page.locator('[data-change-next]').press('Enter');
        await metadata.locator('h3').filter({hasText: 'Contact'}).waitFor();
        assert.equal(await metadata.locator('img').getAttribute('src'), url);
        await publish();
        await page.goto(origin + base + '/pages/1#design');
        await launch();
        await panel.locator('[data-design-tab=icon]').press('Enter');
        await panel.locator('[data-icon-remove]').press('Enter');
        await ready();
        await save();
        await panel.locator('[data-design-close]').press('Enter');
        await page.goto(origin + base + '/releases');
        await page.locator('[data-review-changes]').press('Enter');
        await metadata.getByText('Site icon removed').waitFor();
        assert.equal(await address.locator('img').count(), 0);
        assert.equal(await metadata.locator('img').count(), 0);
        for (const path of ['/', '/contact/']) {
            await page.goto(publicOrigin + path);
            assert.equal(await icon(page), url);
        }
        await publish();
        await page.goto(publicOrigin + '/');
        assert.equal(await page.locator('link[rel=icon]').count(), 0);
    });
}
