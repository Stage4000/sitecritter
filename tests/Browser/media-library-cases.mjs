import assert from 'node:assert/strict';
import {test} from 'node:test';
import {environment, fits, png, webp} from './media-workspace-environment.mjs';

const library = '/services/10/media';
const button = (root, name) => root.getByRole('button', {name, exact: true});
const link = (root, name) => root.getByRole('link', {name, exact: true});
const preview = page => page.getByRole('dialog', {name: 'Image preview'});
// An image can decode before the load handler enables the actions. Pressing
// Enter on a disabled target leaves focus on Close and dismisses the dialog.
const pressPhotoAction = (dialog, name) => button(dialog, name).and(dialog.locator('button:enabled')).press('Enter');
const go = async target => {
    const [response] = await Promise.all([target.page().waitForNavigation(), target.press('Enter')]);
    assert.equal(response.status(), 200);
};

for (const [width, colorScheme] of [[320, 'dark'], [1440, 'light']]) {
    test('Photo inspector browses, zooms and returns to the displayed image at ' + width + 'px', {timeout: 45000}, async t => {
        const {page, control, origin, upload} = await environment(t, {viewport: {width, height: 950}, colorScheme});
        const name = 'Garden <b>1.jpg';
        const description = '<strong>Summer planting</strong>';
        const garden = await control({op: 'seed', service: 10, name, description});
        const lost = await control({op: 'seed', service: 10, name: 'Removed.png'});
        await control({op: 'remove-image', id: lost.id});
        assert.equal((await upload({name: 'Studio.webp', mimeType: 'image/webp', bytes: webp})).status(), 303);
        const before = await control({op: 'state'});
        await page.goto(origin + library);
        const first = link(page, 'Preview image: Studio.webp');
        const second = link(page, 'Preview image: ' + name);
        assert.ok((await first.boundingBox()).y < 850, 'the first photo is visible before scrolling');
        assert.equal(await link(page, 'Preview image: Removed.png').count(), 0);
        await first.press('Enter');
        const dialog = preview(page);
        await dialog.waitFor();
        assert.equal(await dialog.locator('h2').innerText(), 'Studio.webp');
        await dialog.locator('img').evaluate(img => img.decode());
        await pressPhotoAction(dialog, 'Actual size');
        assert.equal(await dialog.locator('img').evaluate(img => img.clientWidth === img.naturalWidth), true);
        assert.equal(await dialog.locator('[data-media-stage]').evaluate(el => el === document.activeElement), true);
        await page.keyboard.press('ArrowRight');
        assert.equal(await dialog.locator('h2').innerText(), 'Studio.webp', 'zoomed image accepts arrow keys for panning');
        await pressPhotoAction(dialog, 'Fit image');
        await page.keyboard.press('ArrowRight');
        assert.equal(await dialog.locator('h2').innerText(), name);
        assert.equal(await dialog.getByText(description, {exact: true}).count(), 1);
        assert.equal(await dialog.locator('strong, b').count(), 0, 'filenames and descriptions stay plain text');
        assert.match(await dialog.innerText(), /PNG · 1 × 1 px/);
        assert.equal(await dialog.locator('img').getAttribute('src'), origin + library + '/' + garden.id + '/image');
        await fits(page);
        await page.keyboard.press('Escape');
        await page.waitForFunction(el => el === document.activeElement, await second.elementHandle());
        await second.press('Enter');
        await button(dialog, 'Previous image').press('Space');
        assert.equal(await dialog.locator('h2').innerText(), 'Studio.webp');
        await button(dialog, 'Next image').press('Space');
        await pressPhotoAction(dialog, 'Get image address');
        const address = page.getByLabel('Image address for ' + name, {exact: true});
        assert.equal(await address.evaluate(el => el === document.activeElement && el.value.slice(el.selectionStart, el.selectionEnd)), garden.public_path);
        assert.deepEqual(await control({op: 'state'}), before);
    });
}

test('Photo inspector hands an older reused image back to Builder without touching the draft until save', {timeout: 45000}, async t => {
    const {page, context, control, origin, upload} = await environment(t);
    assert.equal((await upload({name: 'Lodge.png', description: 'Rooms overlooking the lake.'})).status(), 303);
    const older = (await control({op: 'state'})).assets[0];
    for (let i = 0; i < 25; ++i) await control({op: 'seed', service: 10, name: 'Lodge.png', description: 'Another view ' + i});
    const editor = origin + '/services/10/builder/pages/1';
    await page.goto(editor);
    const title = page.locator('#builder-editor-form input[name="title"]');
    await title.fill('Do not reset my work');
    const studio = page.locator('#block-studio');
    const controls = studio.locator('.studio-media-controls').first();
    await controls.locator('summary').press('Enter');
    const [picker] = await Promise.all([
        context.waitForEvent('page'),
        link(controls, 'Choose or upload an image (new tab)').press('Enter'),
    ]);
    await picker.waitForLoadState();
    const request = new URL(picker.url()).hash;
    assert.match(request, /^#request=[a-f0-9]{32}$/);
    const before = await control({op: 'state'});
    const stack = studio.locator('[data-stack-input]');
    const initial = await stack.inputValue();
    await picker.locator('.media-upload > summary').press('Enter');
    await picker.getByLabel('Image file', {exact: true}).setInputFiles({name: 'Lodge.png', mimeType: 'image/png', buffer: png});
    await picker.getByLabel('Image description (optional)').fill('Rooms overlooking the lake.');
    await go(button(picker, 'Upload image'));
    const current = new URL(picker.url());
    assert.equal(current.hash, request);
    assert.equal(current.searchParams.has('request'), false);
    assert.equal(current.searchParams.get('image'), String(older.id));
    assert.equal(await picker.locator('.media-card').count(), 1);
    const worksheet = await link(picker, 'Review descriptions for existing images (new tab)').getAttribute('href');
    assert.equal(new URL(worksheet, origin).searchParams.get('before'), String(Number(older.id) + 1));
    await link(picker, 'Preview image: Lodge.png').press('Enter');
    assert.equal(await preview(picker).getByText('Rooms overlooking the lake.', {exact: true}).count(), 1);
    assert.equal(await stack.inputValue(), initial);
    await pressPhotoAction(preview(picker), 'Choose this image');
    await picker.getByRole('status').filter({hasText: 'Image selected.'}).waitFor();
    assert.equal(await title.inputValue(), 'Do not reset my work');
    assert.ok(JSON.parse(await stack.inputValue()).some(block => block.image_url === older.public_path));
    assert.deepEqual(await control({op: 'state'}), before, 'neither reuse nor selection writes to the website');
    await link(picker, 'Show all images').press('Enter');
    await picker.locator('.media-card').nth(23).waitFor();
    await link(picker, 'Skip to image pages').press('Enter');
    assert.equal(await link(picker, 'Older images').evaluate(el => el === document.activeElement), true);
    assert.equal(new URL(picker.url()).hash, request);
    const saved = page.waitForResponse(r => r.url() === editor && r.request().method() === 'GET');
    await page.locator('#builder-save-button').press('Enter');
    await saved;
    assert.equal((await control({op: 'state'})).revisions, before.revisions + 1);
    const response = await context.request.get(editor + '/preview');
    assert.equal(response.status(), 200);
    assert.ok((await response.text()).includes(older.public_path));
});

test('Media filters, adjacent pages, usage reports and the description worksheet share scope without scripts', {timeout: 45000}, async t => {
    const {page, context, control, origin} = await environment(t, {javaScriptEnabled: false, viewport: {width: 768, height: 950}});
    const name = 'Café & garden 100%_';
    for (let i = 0; i < 51; ++i) await control({op: 'seed', service: 10, name: name + i + '.png', description: ''});
    const written = await control({op: 'seed', service: 10, name: name + 'written.png', description: 'A quiet garden.'});
    await control({op: 'seed-builder-placements', id: written.id});
    await control({op: 'seed', service: 10, name: 'Café & garden 10000.png', description: ''});
    const foreign = await control({op: 'seed', service: 12, name: 'Other library.png'});
    const before = await control({op: 'state'});
    const base = origin + library;
    await page.goto(base);
    await page.getByLabel('Search image names and descriptions').fill(name);
    await page.getByLabel('Default description', {exact: true}).selectOption('blank');
    await go(button(page, 'Search images'));
    const names = page.locator('.media-card h2');
    assert.equal(await names.count(), 24);
    assert.equal(await names.first().innerText(), name + '50.png');
    await go(link(page, 'Older images'));
    const second = await names.allInnerTexts();
    await go(link(page, 'Older images'));
    assert.equal(await names.count(), 3);
    await go(link(page, 'Newer images'));
    assert.deepEqual(await names.allInnerTexts(), second);
    const details = link(page, 'Saved Builder uses: ' + second[0]);
    await go(details);
    await go(link(page, 'Close saved Builder uses'));
    assert.deepEqual(await names.allInnerTexts(), second);
    const url = new URL(page.url());
    assert.ok(url.searchParams.has('after'));
    assert.equal(url.searchParams.get('q'), name);
    assert.equal(url.searchParams.get('default_description'), 'blank');
    assert.ok(await page.locator('.media-card:target').first().isVisible());
    const opener = link(page, 'Preview image: ' + second[0]);
    assert.equal(await opener.getAttribute('target'), '_blank');
    assert.match(await opener.getAttribute('href'), /^\/services\/10\/media\/\d+\/image$/);
    const worksheet = new URL(await link(page, 'Review descriptions for existing images (new tab)').getAttribute('href'), base);
    assert.equal(worksheet.searchParams.get('q'), name);
    assert.equal(worksheet.searchParams.get('default_description'), 'blank');
    const topId = await page.locator('.media-card').first().getAttribute('id');
    assert.equal(Number(worksheet.searchParams.get('before')), Number(topId.replace('media-image-', '')) + 1);
    await fits(page);
    for (const invalid of ['pick=1&native_product=1', 'after=0', 'after[]=1', 'before=5&after=2', 'default_description[]=blank', 'default_description=unsupported', 'image=' + foreign.id]) {
        const r = await context.request.get(base + '?' + invalid);
        assert.equal(r.status(), 404);
        assert.doesNotMatch(await r.text(), /Other library|garden 100%/);
    }
    assert.deepEqual(await control({op: 'state'}), before);
});

test('Photo inspector handles an unavailable preview and retries before prefilling a product', {timeout: 45000}, async t => {
    const {page, control, origin} = await environment(t, {viewport: {width: 390, height: 844}});
    const mug = await control({op: 'seed', service: 10, name: 'Mug.png', description: 'A porcelain cup.'});
    const before = await control({op: 'state'});
    await page.goto(origin + library + '?native_product=1');
    const first = link(page, 'Preview image: Mug.png');
    await first.locator('img').evaluate(img => img.decode());
    // Keep the decoded thumbnail, but force a separate authorized preview
    // request so in-memory image reuse cannot skip the synthetic outage.
    const previewUrl = await first.evaluate(anchor => {
        const url = new URL(anchor.href);
        url.searchParams.set('synthetic-preview', '1');
        anchor.href = url.href;
        return url.href;
    });
    let attempts = 0;
    await page.route(previewUrl, route => ++attempts === 1
        ? route.fulfill({status: 503, headers: {'cache-control': 'no-store'}, body: 'Unavailable'})
        : route.continue());
    await first.press('Enter');
    const dialog = preview(page);
    const retry = button(dialog, 'Retry preview');
    await retry.waitFor();
    assert.equal(await dialog.locator('[data-media-use]').isDisabled(), true);
    assert.equal(await dialog.locator('img').count(), 0);
    assert.equal(await button(dialog, 'Next image').count(), 0);
    await fits(page);
    assert.equal(attempts, 1);
    await retry.press('Enter');
    await pressPhotoAction(dialog, 'Use this photo');
    assert.equal(attempts, 2);
    await page.getByText('Photo selected. Save the product draft to keep this change.', {exact: true}).waitFor();
    assert.equal(await page.getByLabel('Photo from this website', {exact: true}).inputValue(), String(mug.id));
    assert.deepEqual(await control({op: 'state'}), before);
});

test('Media accepts an omitted optional description but rejects malformed values', {timeout: 45000}, async t => {
    const {context, csrf, origin, control} = await environment(t);
    const asset = {name: 'Untitled.png', mimeType: 'image/png', buffer: png};
    const send = async values => context.request.post(origin + library, {
        multipart: {_csrf: await csrf(), asset, ...values}, maxRedirects: 0,
    });
    assert.equal((await send({})).status(), 303);
    const state = await control({op: 'state'});
    assert.equal(state.assets.length, 1);
    assert.equal((await send({'alt_text[]': 'Invalid'})).status(), 422);
    assert.equal((await send({native_product: '1', picker_token: 'f'.repeat(32)})).status(), 404);
    assert.deepEqual(await control({op: 'state'}), state);
});
