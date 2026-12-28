import assert from 'node:assert/strict';
import {test} from 'node:test';
import {fileURLToPath} from 'node:url';
import {readFileSync} from 'node:fs';
import {localUiResponse, snapshotUiAssets} from './screenshot-local-assets.mjs';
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
        const uses = link(dialog, 'Saved Builder uses');
        const studioUses = await uses.getAttribute('href');
        assert.ok((await uses.boundingBox()).height >= 44);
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
        assert.equal(await uses.getAttribute('href'), origin + library + '?used_in_builder=' + garden.id + '#builder-image-placements');
        assert.equal(await dialog.locator('strong, b').count(), 0, 'filenames and descriptions stay plain text');
        assert.match(await dialog.innerText(), /PNG · 1 × 1 px/);
        assert.equal(await dialog.locator('img').getAttribute('src'), origin + library + '/' + garden.id + '/image');
        await fits(page);
        await page.keyboard.press('Escape');
        await page.waitForFunction(el => el === document.activeElement, await second.elementHandle());
        await second.press('Enter');
        await button(dialog, 'Previous image').press('Space');
        assert.equal(await dialog.locator('h2').innerText(), 'Studio.webp');
        assert.equal(await uses.getAttribute('href'), studioUses);
        await button(dialog, 'Next image').press('Space');
        await pressPhotoAction(dialog, 'Get image address');
        const address = page.getByLabel('Image address for ' + name, {exact: true});
        assert.equal(await address.evaluate(el => el === document.activeElement && el.value.slice(el.selectionStart, el.selectionEnd)), garden.public_path);
        assert.deepEqual(await control({op: 'state'}), before);
    });
}

for (const [width, colorScheme] of [[320, 'dark'], [1440, 'light']]) {
    test('Photo inspector downloads the exact displayed saved image at '+width+'px', {timeout:45000}, async t => {
        const {page, context, control, origin, upload} = await environment(t,{viewport:{width,height:950},colorScheme,acceptDownloads:true});
        assert.equal((await upload({name:'Lake.webp',mimeType:'image/webp',bytes:webp})).status(),303);
        const first=(await control({op:'state'})).assets[0];
        assert.equal((await upload({name:'Garden.webp',mimeType:'image/webp',bytes:webp})).status(),303);
        const before=await control({op:'state'});
        const second=before.assets.find(asset=>asset.id!==first.id);
        await page.goto(origin+library);
        await link(page,'Preview image: Garden.webp').press('Enter');
        const dialog=preview(page);
        const download=link(dialog,'Download image');
        assert.equal(await download.getAttribute('href'),origin+library+'/'+second.id+'/image?download=1');
        assert.ok((await download.boundingBox()).height>=44);
        await download.focus();
        await page.keyboard.press('ArrowRight');
        assert.equal(await dialog.locator('h2').innerText(),'Lake.webp');
        assert.equal(await download.getAttribute('href'),origin+library+'/'+first.id+'/image?download=1');
        assert.equal(await download.evaluate(el=>el===document.activeElement),true);
        const [file]=await Promise.all([page.waitForEvent('download'),download.press('Enter')]);
        try {
            assert.equal(file.suggestedFilename(),'Site image - Lake.webp');
            assert.deepEqual(readFileSync(await file.path()),webp);
        } finally { await file.delete(); }
        assert.ok(await dialog.isVisible());
        assert.equal(await dialog.locator('h2').innerText(),'Lake.webp');
        await page.evaluate(()=>document.documentElement.style.fontSize='200%');
        await fits(page);
        assert.ok(await dialog.evaluate(el=>el.scrollWidth<=el.clientWidth+1));
        await page.keyboard.press('Escape');
        await page.waitForFunction(el=>el===document.activeElement,await link(page,'Preview image: Lake.webp').elementHandle());
        assert.deepEqual(await control({op:'state'}),before);
        for(const mode of ['?pick=1','?native_product=1']){
            await page.goto(origin+library+mode);
            await link(page,'Preview image: Garden.webp').press('Enter');
            assert.equal(await preview(page).getByRole('link',{name:'Download image'}).count(),0);
        }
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
    assert.equal(await preview(picker).locator('[data-media-inspect-uses]').count(), 0);
    await pressPhotoAction(preview(picker), 'Choose this image');
    await picker.getByRole('status').filter({hasText: 'Image selected.'}).waitFor();
    assert.equal(await title.inputValue(), 'Do not reset my work');
    assert.ok(JSON.parse(await stack.inputValue()).some(block => block.image_url === older.public_path));
    assert.deepEqual(await control({op: 'state'}), before, 'neither reuse nor selection writes to the website');
    await link(picker, 'Show all images').press('Enter');
    await picker.locator('.media-card').nth(23).waitFor();
    // The native fragment targets the navigation; the deferred picker enhancement
    // deliberately focuses its first page link without replacing the request token.
    await picker.waitForLoadState('load');
    await picker.waitForFunction(() => typeof window.SiteCritterMediaPicker?.open === 'function');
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
    assert.equal(await dialog.locator('[data-media-inspect-uses]').count(), 0);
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

test('Media opens the saved gallery and refuses a stale placement after a reorder', {timeout: 45000}, async t => {
    const {page, origin, control, upload} = await environment(t, {viewport: {width: 1280, height: 950}});
    // Load the full local editor for this handoff without changing the no-canvas fixture.
    const files = snapshotUiAssets(fileURLToPath(new URL('../../', import.meta.url)));
    await page.route('**/assets/**', route => {
        const req = route.request();
        const result = localUiResponse(files, origin, new URL(req.url()), req.resourceType());
        return result ? route.fulfill(result) : route.fallback();
    });
    const name = 'Kiln room.webp';
    const description = 'Pottery studio with tall windows';
    const response = await upload({name, bytes: webp, mimeType: 'image/webp', description});
    assert.equal(response.status(), 303);
    const {id} = (await control({op: 'state'})).assets[0];
    const saved = await control({op: 'save-photo-layout', id});
    const before = await control({op: 'state'});
    const url = origin + library + '?q=Kiln&default_description=written';
    await page.goto(url);
    await link(page, 'Preview image: ' + name).press('Enter');
    await go(link(preview(page), 'Saved Builder uses'));
    const report = page.getByRole('region', {name: 'Saved Builder uses: ' + name, exact: true});
    await report.getByText('4 uses on 1 saved page', {exact: true}).waitFor();
    assert.equal(new URL(page.url()).searchParams.get('q'), 'Kiln');
    // Reopening the same report is fragment navigation, with no document load.
    await link(page, 'Preview image: ' + name).press('Enter');
    await link(preview(page), 'Saved Builder uses').press('Enter');
    await preview(page).waitFor({state: 'hidden'});
    assert.ok(await report.evaluate(el => document.activeElement === el));
    await report.locator('img').evaluate(img => img.decode());
    assert.equal(await report.locator('img').getAttribute('src'), library + '/' + id + '/image');
    await report.getByText(description, {exact: true}).waitFor();
    for (const text of ['Photo 1 · Uses library default', 'Photo 2 · Custom description', 'Photo 3 · Blank in this block']) {
        await report.getByText(text, {exact: true}).waitFor();
    }
    assert.doesNotMatch(await report.innerText(), /Window seat|Workshop dates/);
    assert.equal(await report.getByRole('link', {name: /^Open block/}).count(), 1, 'draft-only blocks keep the page fallback');
    const open = link(report, 'Open block 2, Gallery on Studio');
    const target = '/services/10/builder/pages/' + saved.page_id + '#design-2-review-' + saved.revision;
    assert.equal(await open.getAttribute('href'), target);
    for (const width of [320, 768, 1280]) {
        await page.setViewportSize({width, height: 950});
        await page.emulateMedia({colorScheme: width === 320 ? 'dark' : 'light'});
        await fits(page);
        const box = await open.boundingBox();
        assert.ok(box.width >= 44 && box.height >= 44);
        await page.evaluate(() => { document.documentElement.style.fontSize = '200%'; });
        const clipped = await report.evaluate(root => [root, ...root.querySelectorAll('p, h2, h3, h4, a, summary, button')]
            .filter(node => node.clientWidth && node.scrollWidth > node.clientWidth + 2)
            .map(node => node.tagName));
        assert.deepEqual(clipped, [], 'text and controls fit with enlarged type at ' + width);
        await page.evaluate(() => { document.documentElement.style.fontSize = ''; });
    }
    await go(open);
    const picker = page.locator('#visual-section');
    await picker.waitFor();
    assert.equal(await picker.inputValue(), '1');
    assert.equal(await picker.evaluate(el => document.activeElement === el), true);
    const canvasPreview = page.locator('[data-canvas-preview][aria-busy=false] iframe:visible');
    await canvasPreview.waitFor();
    await canvasPreview.contentFrame().getByRole('heading', {name: 'Inside the studio'}).waitFor();
    assert.deepEqual(await control({op: 'state'}), before);
    await page.goBack();
    await open.waitFor();
    const next = await control({op: 'save-photo-layout', id, reorder: true});
    assert.notEqual(next.revision, saved.revision);
    const reordered = await control({op: 'state'});
    await go(open);
    const warning = page.locator('[data-canvas-error]');
    await warning.waitFor();
    assert.match(await warning.innerText(), /page changed/);
    assert.equal(await warning.evaluate(el => document.activeElement === el), true);
    assert.equal(await picker.isVisible(), false);
    assert.deepEqual(await control({op: 'state'}), reordered);
});

for (const javaScriptEnabled of [true, false]) {
    test('Edit default captures only the selected library photo with JavaScript ' + (javaScriptEnabled ? 'on' : 'off'), {timeout: 30000}, async t => {
        const {page, context, origin, control} = await environment(t, {javaScriptEnabled, viewport: {width: 320, height: 920}});
        const name = 'Shared & quiet.png';
        const photo = await control({op: 'seed', service: 10, name, description: 'Selected studio'});
        await control({op: 'seed-builder-placements', id: photo.id});
        for (let i = 0; i < 26; ++i) {
            await control({op: 'seed', service: 10, name, description: 'Different studio'});
        }
        const before = await control({op: 'state'});
        await page.goto(origin + library + '?q=studio&default_description=written&before=' + (photo.id + 1));
        const listing = page.url();
        await go(link(page, 'Saved Builder uses: ' + name));
        const report = page.getByRole('region', {name: 'Saved Builder uses: ' + name, exact: true});
        assert.equal(await link(report, 'Edit Home').count(), 1);
        if (!javaScriptEnabled) assert.equal(await report.getByRole('link', {name: /^Open block/}).count(), 0);
        await report.locator('summary').press('Enter');
        await report.getByText(/Editing the default leaves/).waitFor();
        await fits(page);
        const [tab] = await Promise.all([
            context.waitForEvent('page'),
            button(report, 'Edit default description (new tab)').press('Enter'),
        ]);
        await tab.waitForLoadState();
        assert.equal(tab.url(), origin + library + '/descriptions');
        const field = tab.getByLabel('Default description for ' + name, {exact: true});
        assert.equal(await field.inputValue(), 'Selected studio');
        assert.equal(await tab.locator('.description-card').count(), 1);
        assert.equal(await tab.evaluate(() => window.opener), null);
        await fits(tab);
        await tab.close();
        await go(link(report, 'Close saved Builder uses'));
        assert.equal(page.url(), listing + '#media-image-' + photo.id);
        assert.deepEqual(await control({op: 'state'}), before);
    });
}

test('A reviewed Media default changes the inheriting gallery photo and leaves the checked release frozen', {timeout: 60000}, async t => {
    const {page, origin, control, context, upload} = await environment(t, {viewport: {width: 768, height: 950}});
    const name = 'Workshop.webp';
    const original = 'Our studio in spring';
    const replacement = 'A potter at the wheel';
    await control({op: 'gallery-checked'});
    assert.equal((await upload({name, description: original, mimeType: 'image/webp', bytes: webp})).status(), 303);
    const {id} = (await control({op: 'state'})).assets[0];
    const saved = await control({op: 'save-photo-layout', id});
    await page.goto(origin + '/services/10/builder/releases');
    await page.getByRole('checkbox', {name: 'I approve selecting this reviewed release.'}).check();
    await button(page, 'Publish checked release').press('Enter');
    await page.getByRole('status').filter({hasText: /^Checked release selected\b/}).waitFor();
    const readRelease = () => control({op: 'gallery-public', path: '/'});
    const frozen = await readRelease();
    assert.equal(frozen.status, 200);
    const html = Buffer.from(frozen.body, 'base64').toString();
    assert.ok(html.includes('alt="' + original + '"'));
    assert.ok(html.includes('alt="Window seat by the kiln"'));
    const before = await control({op: 'state'});
    const filtered = origin + library + '?q=spring&default_description=written';
    await page.goto(filtered);
    await go(link(page, 'Saved Builder uses: ' + name));
    const report = page.getByRole('region', {name: 'Saved Builder uses: ' + name, exact: true});
    await report.getByText(/Published revision/).waitFor();
    const [tab] = await Promise.all([
        context.waitForEvent('page'),
        button(report, 'Edit default description (new tab)').press('Enter'),
    ]);
    await tab.getByLabel('Default description for ' + name, {exact: true}).fill(replacement);
    await go(button(tab, 'Review description changes'));
    await tab.getByRole('checkbox', {name: 'I approve applying all these reviewed default descriptions.'}).press('Space');
    assert.deepEqual(await control({op: 'state'}), before);
    await go(button(tab, 'Apply reviewed descriptions'));
    await tab.getByRole('heading', {name: 'Image description request recorded', exact: true}).waitFor();
    const after = await control({op: 'state'});
    assert.deepEqual(after, {...before, assets: [{...before.assets[0], alt_text: replacement}]});
    await report.getByText(original, {exact: true}).waitFor();
    await go(button(report, 'Refresh after saving'));
    await report.getByText(replacement, {exact: true}).waitFor();
    await report.getByText('This image is outside the current results.').waitFor();
    assert.equal(await page.locator('.media-card').count(), 0);
    await go(link(report, 'Close saved Builder uses'));
    assert.equal(page.url(), filtered);
    await page.goto(origin + '/services/10/builder/pages/' + saved.page_id + '/preview');
    assert.deepEqual(await page.locator('.gallery-card img').evaluateAll(images => images.map(img => img.alt)),
        [replacement, 'Window seat by the kiln', '']);
    assert.equal((await readRelease()).body, frozen.body);
});

for (const [width, colorScheme] of [[320, 'dark'], [1440, 'light']]) {
    test('Media gallery compares frames and opens the exact original from website navigation at ' + width + 'px', {timeout: 45000}, async t => {
        const {page, origin, control} = await environment(t, {viewport: {width, height: 950}, colorScheme});
        const name = 'Garden <b>1.png';
        const description = 'A red <b>rose</b> in bloom.';
        const garden = await control({op: 'seed', service: 10, name, description});
        const missing = await control({op: 'seed', service: 10, name: 'Old.png'});
        await control({op: 'remove-image', id: missing.id});
        await page.goto(origin + '/services/10');
        const nav = page.getByRole('navigation', {name: 'Website navigation'});
        if (width === 320) await nav.locator('summary').press('Enter');
        await go(link(nav, 'Media').filter({visible: true}));
        await page.locator('.media-upload > summary').press('Enter');
        const upload = page.getByRole('dialog', {name: 'Upload an image'});
        await upload.getByLabel('Image file').setInputFiles({name: 'Studio.webp', mimeType: 'image/webp', buffer: webp});
        await button(upload, 'Upload image').press('Enter');
        const studio = link(page, 'Preview image: Studio.webp');
        await studio.waitFor();
        await studio.locator('img').evaluate(image => image.decode());
        const before = await control({op: 'state'});
        const search = page.getByLabel('Search image names and descriptions');
        await search.fill('Unsubmitted text');
        const detailsHeight = (await page.locator('.media-grid').boundingBox()).height;
        await link(page, 'Gallery').press('Enter');
        assert.equal(await search.inputValue(), 'Unsubmitted text');
        assert.ok((await page.locator('.media-grid').boundingBox()).height < detailsHeight);
        const gardenLink = link(page, 'Preview image: ' + name);
        assert.equal(await gardenLink.evaluate(el => document.getElementById(el.getAttribute('aria-describedby')).textContent), description);
        assert.equal(await link(page, 'Preview image: Old.png').count(), 0);
        await page.getByText('Image preview unavailable', {exact: true}).waitFor();
        for (const [label, ratio, hint] of [['Banner', 16 / 9, '16:9'], ['Square', 1, '1:1'], ['Portrait', 4 / 5, '4:5'], ['Full', 1.5, 'Full images']]) {
            const view = link(page, label);
            await view.press('Enter');
            assert.equal(await view.getAttribute('aria-current'), 'true');
            assert.ok((await view.boundingBox()).height >= 44);
            assert.ok((await page.locator('.media-framing [role="status"]').innerText()).includes(hint));
            const box = await studio.boundingBox();
            assert.ok(Math.abs(box.width / box.height - ratio) < .01);
            assert.equal(await studio.locator('img').evaluate(image => getComputedStyle(image).objectFit), label === 'Full' ? 'contain' : 'cover');
            await fits(page);
        }
        await link(page, 'Square').press('Enter');
        await link(page, 'Details for ' + name).press('Enter');
        assert.equal(await page.evaluate(() => document.activeElement.id), 'media-image-' + garden.id);
        assert.equal(await link(page, 'Download image: ' + name).getAttribute('href'), library + '/' + garden.id + '/image?download=1');
        await link(page, 'Gallery').press('Enter');
        assert.equal(await link(page, 'Square').getAttribute('aria-current'), 'true');
        await studio.press('Enter');
        const dialog = preview(page);
        await dialog.locator('img').evaluate(img => img.decode());
        const source = await dialog.locator('img').getAttribute('src');
        const original = await page.request.get(source);
        assert.equal(original.status(), 200);
        assert.deepEqual(await original.body(), webp);
        await page.keyboard.press('ArrowRight');
        await pressPhotoAction(dialog, 'Get image address');
        const address = page.getByLabel('Image address for ' + name, {exact: true});
        assert.equal(await address.evaluate(el => el === document.activeElement && el.value.slice(el.selectionStart, el.selectionEnd)), garden.public_path);
        assert.equal(await search.inputValue(), 'Unsubmitted text');
        await link(page, 'Gallery').press('Enter');
        await page.emulateMedia({forcedColors: 'active'});
        await page.evaluate(() => { document.documentElement.style.fontSize = '200%'; });
        await link(page, 'Portrait').press('Enter');
        await fits(page);
        assert.deepEqual(await control({op: 'state'}), before);
    });
}

for (const javaScriptEnabled of [true, false]) {
    test('Media gallery keeps filters, paging and image identity ' + (javaScriptEnabled ? 'with scripts' : 'without scripts'), {timeout: 45000}, async t => {
        const {page, origin, control} = await environment(t, {javaScriptEnabled, viewport: {width: 768, height: 950}});
        const name = 'Café & gallery 100%_';
        const first = await control({op: 'seed', service: 10, name: name + '0.png', description: ''});
        await control({op: 'seed-builder-placements', id: first.id});
        for (let i = 1; i < 25; i++) await control({op: 'seed', service: 10, name: name + i + '.png', description: ''});
        await control({op: 'seed', service: 10, name: name + 'written.png', description: 'Outside these filters.'});
        await control({op: 'seed', service: 12, name: name + 'foreign.png', description: ''});
        const before = await control({op: 'state'});
        const change = async label => javaScriptEnabled ? link(page, label).press('Enter') : go(link(page, label));
        await page.goto(origin + library);
        await change('Gallery');
        await change('Banner');
        await page.getByLabel('Search image names and descriptions').fill(name);
        await page.getByLabel('Default description', {exact: true}).selectOption('blank');
        await go(button(page, 'Search images'));
        assert.equal(await page.locator('.media-card').count(), 24);
        await go(link(page, 'Older images'));
        assert.equal(await page.locator('.media-card').count(), 1);
        assert.equal(await link(page, 'Banner').getAttribute('aria-current'), 'true');
        const id = await page.locator('.media-card').getAttribute('id');
        await change('Portrait');
        const url = new URL(page.url());
        assert.equal(url.searchParams.get('gallery'), 'portrait');
        assert.equal(url.searchParams.get('q'), name);
        assert.equal(url.searchParams.get('default_description'), 'blank');
        assert.ok(url.searchParams.has('before'));
        await page.reload();
        assert.equal(await link(page, 'Portrait').getAttribute('aria-current'), 'true');
        const photo = name + '0.png';
        assert.equal(await link(page, 'Preview image: ' + photo).getAttribute('target'), '_blank');
        await change('Details for ' + photo);
        assert.equal(await page.evaluate(() => document.activeElement.id), id);
        assert.equal(new URL(page.url()).hash, '#' + id);
        await go(link(page, 'Saved Builder uses: ' + photo));
        await change('Gallery');
        await go(link(page, 'Close saved Builder uses'));
        assert.equal(await link(page, 'Gallery').getAttribute('aria-current'), 'true');
        assert.equal(await page.locator('.media-card:target').getAttribute('id'), id);
        await go(link(page, 'Newer images'));
        await go(link(page, 'Clear search'));
        assert.equal(await link(page, 'Gallery').getAttribute('aria-current'), 'true');
        await fits(page);
        for (const query of ['pick=1', 'native_product=1']) {
            await page.goto(origin + library + '?' + query + '&gallery=square');
            assert.equal(await link(page, 'Gallery').count(), 0);
            assert.equal(await page.locator('.media-grid[data-gallery]').count(), 0);
        }
        await page.goto(origin + library + '?gallery[]=square');
        assert.equal(await link(page, 'Details').getAttribute('aria-current'), 'true');
        assert.deepEqual(await control({op: 'state'}), before);
    });
}
