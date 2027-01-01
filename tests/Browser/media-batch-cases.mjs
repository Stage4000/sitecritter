import assert from 'node:assert/strict';
import {EventEmitter} from 'node:events';
import {test} from 'node:test';
import {cameraPhoto, registerCameraCases} from './media-camera-cases.mjs';
import {mkdirSync, readFileSync} from 'node:fs';
import {resolve} from 'node:path';
import {fileURLToPath} from 'node:url';
import {localUiResponse, snapshotUiAssets} from './screenshot-local-assets.mjs';
import {environment, fits, png} from './media-workspace-environment.mjs';

const samples = [
    ['flowers-hero', 'Market morning.webp', 'Fresh flowers on a market stall'],
    ['flowers-detail', 'Studio details.webp', 'A close view of the arrangement'],
    ['stay-hero', 'Summer house.webp', 'The guest house at the end of the garden'],
];
const photos = samples.map(([key, name]) => ({name, mimeType: 'image/webp',
    buffer: readFileSync(new URL('../../public/assets/builder-demos/' + key + '.webp', import.meta.url))}));
const media = '/services/10/media';

const diagnosticAssets = new Set(['/assets/media-batch-upload.js', '/assets/media-photo-queue.js']);
const diagnosticTypes = new Set(['text/javascript', 'application/javascript', 'text/html', 'text/plain', 'application/octet-stream']);

function watchFixtureModules(page, origin) {
    const requests = new Map(), pending = [];
    let phase = 'initial page';
    const record = request => {
        if (requests.has(request)) return requests.get(request);
        const url = new URL(request.url());
        if (requests.size >= 12 || url.origin !== origin || !diagnosticAssets.has(url.pathname)) return;
        const entry = {phase, asset: url.pathname};
        requests.set(request, entry);
        return entry;
    };
    page.on('request', request => record(request));
    page.on('response', response => {
        const entry = record(response.request());
        if (!entry) return;
        entry.status = response.status();
        pending.push(response.headerValue('content-type').then(value => {
            const mime = value?.split(';', 1)[0].trim().toLowerCase();
            entry.contentType = diagnosticTypes.has(mime) ? mime : value ? 'other' : 'missing';
        }).catch(() => { entry.contentType = 'unavailable'; }));
    });
    page.on('requestfinished', request => {
        const entry = record(request);
        if (!entry) return;
        pending.push(request.sizes().then(({responseBodySize}) => {
            if (Number.isSafeInteger(responseBodySize) && responseBodySize >= 0) entry.bodyBytes = responseBodySize;
        }).catch(() => { /* A closed fixture can leave size unavailable. */ }));
    });
    page.on('requestfailed', request => {
        const entry = record(request);
        if (entry) entry.failed = true;
    });
    return {
        openingReceipt() { phase = 'confirmed-image navigation'; },
        async report() {
            await Promise.all(pending);
            return [...requests.values()];
        },
    };
}

test('Photo queue failure diagnostics retain only bounded local module metadata', async () => {
    const page = new EventEmitter(), origin = 'http://127.0.0.1:12000';
    const diagnostic = watchFixtureModules(page, origin);
    const request = (base, path) => ({url: () => base + path, sizes: async () => ({responseBodySize: 17})});
    const first = request(origin, '/assets/media-batch-upload.js?discard=sample');
    const picture = request(origin, '/private-test-image');
    const foreign = request('http://127.0.0.1:12001', '/assets/media-photo-queue.js');
    for (const req of [first, picture, foreign]) page.emit('request', req);
    page.emit('response', {request: () => first, status: () => 200, headerValue: async name => {
        assert.equal(name, 'content-type'); return 'Text/JavaScript; charset=utf-8';
    }});
    page.emit('requestfinished', first);
    diagnostic.openingReceipt();
    const second = request(origin, '/assets/media-photo-queue.js');
    page.emit('request', second);
    page.emit('requestfailed', second);
    const unusual = request(origin, '/assets/media-photo-queue.js');
    page.emit('response', {request: () => unusual, status: () => 200, headerValue: async () => 'sample/omit-this-type'});
    for (let i = 0; i < 30; ++i) page.emit('request', request(origin, '/assets/media-photo-queue.js'));
    const rows = await diagnostic.report();
    assert.equal(rows.length, 12);
    assert.deepEqual(rows.slice(0, 3), [
        {phase: 'initial page', asset: '/assets/media-batch-upload.js', status: 200, contentType: 'text/javascript', bodyBytes: 17},
        {phase: 'confirmed-image navigation', asset: '/assets/media-photo-queue.js', failed: true},
        {phase: 'confirmed-image navigation', asset: '/assets/media-photo-queue.js', status: 200, contentType: 'other'},
    ]);
    assert.doesNotMatch(JSON.stringify(rows), /discard|private-test-image|omit-this-type|127\.0\.0\.1/);
});

test('Photo queue fixture serves complete current module bytes for successive requests', async t => {
    const {context, origin} = await environment(t);
    for (const name of ['media-batch-upload.js?v=media-space-20261231', 'media-photo-queue.js?v=media-space-20261231', 'builder-photo-copy.js?v=2']) {
        const path = name.split('?')[0];
        const expected = readFileSync(new URL('../../public/assets/' + path, import.meta.url));
        for (let attempt = 0; attempt < 3; attempt++) {
            const response = await context.request.get(origin + '/assets/' + name);
            assert.equal(response.status(), 200);
            assert.match(response.headers()['content-type'], /^text\/javascript(?:;|$)/i);
            assert.deepEqual(await response.body(), expected);
        }
    }
});

async function capture(page, key) {
    await fits(page);
    if (!process.env.PHOTO_SHOTS) return;
    await page.evaluate(() => document.fonts.ready);
    mkdirSync(process.env.PHOTO_SHOTS, {recursive: true});
    await page.screenshot({path: resolve(process.env.PHOTO_SHOTS, 'Live-' + page.viewportSize().width + '-' + key + '.png')});
}

async function workspace(t, width = 1200) {
    const result = await environment(t, {viewport: {width, height: width < 600 ? 850 : 960},
        colorScheme: width < 600 ? 'dark' : 'light', deviceScaleFactor: width === 390 ? 2 : 1});
    const {page, origin} = result;
    const errors = [];
    page.on('pageerror', error => errors.push(error.message));
    const modules = watchFixtureModules(page, origin);
    t.after(async () => {
        if (errors.length) t.diagnostic('Photo queue fixture modules: ' + JSON.stringify(await modules.report()));
        assert.deepEqual(errors, []);
    });
    const dialog = page.locator('.media-batch-dialog[open]');
    const open = page.locator('[data-batch-open]');
    const rows = dialog.locator('.queue-row');
    const apply = dialog.locator('[data-batch-apply]');
    const choose = dialog.locator('input[type=file]');
    const receipt = page.locator('.media-batch-receipt');
    await page.goto(origin + media);
    await open.press('Enter');
    await choose.waitFor();
    assert.equal(await choose.evaluate(el => el === document.activeElement), true);
    return {...result, open, dialog, rows, apply, choose, receipt, modules};
}

test('Photo queue reviews local files and descriptions, then opens each confirmed photo in Media', {timeout: 60000}, async t => {
    const {page, control, dialog, rows, apply, choose, receipt, modules} = await workspace(t);
    const before = await control({op: 'state'});
    await choose.setInputFiles(photos);
    await rows.last().locator('.queue-meta').filter({hasText: 'px'}).waitFor();
    for (const [index, sample] of samples.entries()) await rows.nth(index).locator('input').fill(sample[2]);
    await rows.nth(1).locator('[data-queue-earlier]').press('Enter');
    const ordered = [samples[1], samples[0], samples[2]];
    assert.deepEqual(await rows.locator('.queue-name').allTextContents(), ordered.map(photo => photo[1]));
    assert.equal(await rows.first().locator('[data-queue-earlier]').isDisabled(), true);
    assert.deepEqual(await control({op: 'state'}), before);
    for (const width of [320, 390, 768, 1440, 1200]) {
        await page.setViewportSize({width, height: width < 600 ? 850 : 960});
        await page.emulateMedia({colorScheme: width < 600 ? 'dark' : 'light'});
        await dialog.locator('.photo-queue').evaluate(el => el.scrollTop = 0);
        await capture(page, 'queue');
        assert.deepEqual(await dialog.locator('.photo-queue, .queue-row, .media-batch-footer').evaluateAll(items =>
            items.filter(item => item.scrollWidth > item.clientWidth + 1).map(item => item.className)), []);
        await rows.last().locator('input').focus();
        assert.equal(await apply.evaluate(el => el.getBoundingClientRect().bottom <= innerHeight), true);
    }
    await apply.press('Enter');
    await dialog.getByRole('button', {name: 'Done'}).waitFor();
    assert.equal(await rows.locator('input:enabled').count(), 0);
    await capture(page, 'confirmed');
    await apply.press('Enter');
    const after = await control({op: 'state'});
    assert.deepEqual(after.assets.map(image => [image.original_name, image.alt_text]), ordered.map(photo => photo.slice(1)));
    for (const key of ['audits', 'events']) assert.equal(after[key] - before[key], 3);
    for (const key of ['jobs', 'published', 'revisions']) assert.deepEqual(after[key], before[key]);
    assert.equal(await receipt.locator('img').count(), 3);
    assert.equal(await page.locator('details.media-upload').evaluate(el => el.open), false);
    for (const [index, image] of (await receipt.locator('img').all()).entries()) {
        assert.equal(await image.getAttribute('src'), media + '/' + after.assets[index].id + '/image');
        await image.evaluate(el => el.decode());
    }
    await capture(page, 'library');
    modules.openingReceipt();
    await receipt.getByRole('link', {name: 'View Market morning.webp in Media'}).click();
    await page.locator('#media-image-' + after.assets[1].id).waitFor();
    // The selected image is server-rendered. Keep the fixture alive until the
    // new library has loaded its queue and can accept another keyboard upload.
    await page.getByRole('button', {name: 'Upload photos', exact: true}).press('Enter');
    await choose.waitFor();
    assert.equal(await choose.evaluate(el => el === document.activeElement), true);
    assert.equal(await rows.count(), 0);
});

// Replaying multipart requests through route.fetch() can omit the file in
// WebKit. Let the browser send the original FormData. Observe the real receipt
// before the queue sees it, so a second file cannot race a fixture change.
async function afterPickerResponse(page, origin, observe) {
    await page.exposeFunction('observePickerResponse', observe);
    await page.evaluate(endpoint => {
        const send = window.fetch.bind(window);
        window.fetch = async (resource, options) => {
            const response = await send(resource, options);
            if (options?.method === 'POST' && response.url === endpoint) {
                const receipt = await response.clone().json();
                if (await window.observePickerResponse(response.status, receipt) === 'interrupt') {
                    throw new TypeError('Synthetic response lost after upload');
                }
            }
            return response;
        };
    }, origin + media + '/picker');
}

test('Photo queue stops on a lost response and retries only the unconfirmed files without duplicating storage', async t => {
    const {page, control, origin, dialog, rows, apply, choose, receipt} = await workspace(t, 390);
    const sent = [];
    const statuses = [];
    await afterPickerResponse(page, origin, (status, data) => {
        statuses.push(status);
        sent.push([data.asset?.original_name, data.reused]);
        if (sent.length === 2) return 'interrupt';
    });
    await choose.setInputFiles(photos);
    await apply.click();
    await dialog.getByText('Retry and continue').waitFor();
    assert.equal(await rows.first().getAttribute('data-state'), 'saved');
    assert.equal(await rows.nth(1).getAttribute('data-state'), 'error');
    assert.equal(await rows.last().getAttribute('data-state'), 'ready');
    assert.equal((await control({op: 'state'})).assets.length, 2);
    await capture(page, 'retry');
    await apply.press('Enter');
    await dialog.getByText('Done').waitFor();
    assert.deepEqual(statuses, [200, 200, 200, 200]);
    assert.deepEqual(sent, [[samples[0][1], false], [samples[1][1], false], [samples[1][1], true], [samples[2][1], false]]);
    const state = await control({op: 'state'});
    for (const count of [state.assets.length, state.files.length, state.audits, state.events]) assert.equal(count, 3);
    assert.match(await receipt.innerText(), /1 already in Media/);
});

registerCameraCases({workspace, photos, samples, media, capture});

for (const camera of [false, true]) test(camera
    ? 'Camera queue takes a local copy through gallery placement, undo, save and exact visitor delivery'
    : 'Gallery upload mixes saved and new images, preserves undo and freezes the checked release', {timeout: 60000}, async t => {
    const {page, context, control, origin, csrf, upload} = await environment(t, {viewport: {width: 1440, height: 960}});
    const files = snapshotUiAssets(fileURLToPath(new URL('../../', import.meta.url)));
    await page.route('**/assets/**', route => {
        const req = route.request();
        const result = localUiResponse(files, origin, new URL(req.url()), req.resourceType());
        return result ? route.fulfill(result) : route.fallback();
    });
    const errors = [];
    page.on('pageerror', error => errors.push(error.message));
    t.after(() => assert.deepEqual(errors, []));
    const path = origin + '/services/10/builder/pages/1';
    const original = {type: 'gallery', heading: 'In the studio', items: ['/assets/builder-demos/studio-hero.webp'],
        photo_settings: [{caption: 'The work table'}]};
    await control({op: 'gallery-checked'});
    assert.equal((await upload({name: 'Summer house.webp', mimeType: photos[2].mimeType,
        bytes: photos[2].buffer, description: samples[2][2]})).status(), 303);
    const edit = await context.request.get(path);
    const revision = (await edit.text()).match(/name="access_revision" value="(\d+)"/)?.[1];
    assert.ok(revision);
    const response = await context.request.post(path, {maxRedirects: 0, form: {
        _csrf: await csrf(), title: 'Photo journal', slug: '/', is_homepage: '1',
        access_revision: revision,
        content_mode: 'blocks', block_stack_json: JSON.stringify([original]),
    }});
    assert.equal(response.status(), 302);
    await page.goto(path + '#design');
    const editor = page.locator('.visual-editor[open]');
    const ready = () => editor.locator('[data-canvas-preview][aria-busy=false] iframe:visible').waitFor();
    const command = name => editor.getByRole('button', {name, exact: true}).press('Enter');
    const stack = async () => JSON.parse(await page.locator('#block-studio [data-stack-input]').inputValue());
    await ready();
    const start = await stack();
    assert.equal(start[0].heading, original.heading);
    const before = await control({op: 'state'});
    await command('Add photos');
    await command('Upload');
    const picker = editor.locator('.visual-media[open]');
    const choose = picker.locator('.photo-queue input[type=file]');
    if (camera) {
        await cameraPhoto(choose);
        await choose.setInputFiles(photos[1]);
        await inspectGallery('builder-resize');
        await command('Prepare 1 copy');
        await picker.locator('.queue-meta').first().filter({hasText: '2400 × 1600'}).waitFor();
        assert.deepEqual(await control({op: 'state'}), before);
        assert.deepEqual(await stack(), start);
    } else {
        await choose.setInputFiles(photos.slice(0, 2));
    }
    for (let n = 0; n < 2; n++) await picker.locator('.queue-description input').nth(n).fill(samples[n][2]);
    await picker.locator('.queue-meta').last().filter({hasText: 'px'}).waitFor();
    async function inspectGallery(step) {
        for (const width of [320, 390, 768, 1200, 1440]) {
            await page.setViewportSize({width, height: width < 600 ? 850 : 960});
            await page.emulateMedia({colorScheme: width < 600 ? 'dark' : 'light'});
            await picker.locator('.media-content, .photo-queue').evaluateAll(els => els.forEach(el => el.scrollTop = 0));
            await capture(page, step);
            const overflow = await picker.locator('.media-content, .queue-row, .gallery-choice, footer').evaluateAll(els =>
                els.filter(el => el.scrollWidth > el.clientWidth + 1).map(el => el.className || el.tagName));
            assert.deepEqual(overflow, [], step + ' at ' + width);
        }
    }
    await inspectGallery('builder-upload');
    await command('Upload 2 photos');
    await picker.locator('.gallery-choice').last().waitFor();
    await command('Summer house.webp');
    await command('Move selection 3 earlier, Summer house.webp');
    const after = await control({op: 'state'});
    assert.deepEqual(await stack(), start);
    assert.equal(after.revisions, before.revisions);
    let copy;
    if (camera) {
        assert.equal(after.assets[1].original_name, 'Workshop-web.jpg');
        const image = await context.request.get(origin + media + '/' + after.assets[1].id + '/image');
        assert.equal(image.status(), 200);
        copy = await image.body();
        assert.ok(copy.length && copy.length <= 2 * 1024 * 1024);
        assert.ok(!copy.includes('Only in original camera file'));
    }
    await inspectGallery('builder-select');
    await command('Add 3 photos');
    await ready();
    const current = await stack();
    const [garden, market, detail] = after.assets.map(photo => photo.public_path);
    assert.deepEqual(current[0].items, [...original.items, market, garden, detail]);
    assert.equal(current[0].photo_settings[0].caption, original.photo_settings[0].caption);
    await command('Undo block change');
    await ready();
    assert.deepEqual(await stack(), start);
    await command('Redo block change');
    await ready();
    assert.deepEqual(await stack(), current);
    await capture(page, 'gallery');
    await editor.locator('[data-canvas-save]').click();
    await editor.locator('[data-state=saved]').waitFor();
    await page.reload();
    await ready();
    assert.deepEqual(await stack(), current);
    await page.goto(origin + '/services/10/builder/releases');
    await page.getByRole('checkbox', {name: 'I approve selecting this reviewed release.'}).check();
    await page.getByRole('button', {name: 'Publish checked release'}).click();
    await page.getByRole('status').filter({hasText: /^Checked release selected\b/}).waitFor();

    // Resolve the synthetic host in-process through the actual checked release
    // responder. Require its frozen media, independent of the signed-in editor.
    const publicSite = 'https://gallery.example.invalid';
    const requests = new Map();
    await page.route(publicSite + '/**', async route => {
        const {pathname} = new URL(route.request().url());
        const response = await control({op: 'gallery-public', path: pathname});
        const bytes = Buffer.from(response.body, 'base64');
        requests.set(pathname, bytes);
        await route.fulfill({status: response.status, headers: response.headers, body: bytes});
    });
    await page.goto(publicSite + '/');
    const cards = page.locator('.gallery-card img');
    assert.equal(await cards.count(), 4);
    assert.doesNotMatch(requests.get('/').toString(), /data-queue-|data-canvas-block|media-batch|data-media-dialog|\/uploads\/service-/);
    for (const [index, source] of [0, 2, 1].entries()) {
        const card = cards.nth(index + 1);
        await card.scrollIntoViewIfNeeded();
        await card.evaluate(img => img.decode());
        assert.equal(await card.getAttribute('alt'), samples[source][2]);
        const src = await card.getAttribute('src');
        if (camera && source === 0) {
            assert.match(src, /^\/media\/[a-f0-9]{64}\.jpg$/);
            assert.ok(requests.get(src).equals(copy));
            assert.deepEqual(await card.evaluate(img => [img.naturalWidth, img.naturalHeight]), [2400, 1600]);
        } else {
            assert.match(src, /^\/media\/[a-f0-9]{64}\.webp$/);
            assert.ok(requests.get(src).equals(photos[source].buffer));
        }
    }
    await page.evaluate(() => window.scrollTo(0, 0));
    await capture(page, 'published-gallery');
});

test('Photo queue stops at a real storage limit and keeps later files local', async t => {
    const {page, control, origin, dialog, rows, apply, choose} = await workspace(t, 390);
    const responses = [];
    await afterPickerResponse(page, origin, async status => {
        responses.push(status);
        if (responses.length === 1) await control({op: 'quota', full: true});
    });
    await choose.setInputFiles(photos);
    await apply.press('Enter');
    await dialog.getByText('Retry and continue').waitFor();
    assert.equal(responses.length, 2);
    assert.deepEqual(responses, [200, 422]);
    assert.equal((await control({op: 'state'})).assets.length, 1);
    assert.match(await rows.nth(1).locator('.queue-state').innerText(), /storage|limit|space/i);
    assert.equal(await rows.nth(1).locator('[data-queue-earlier]').isDisabled(), true);
    await rows.last().locator('input').fill('The garden house');
    await dialog.getByText('Clear remaining').press('Enter');
    assert.equal(await apply.innerText(), 'Done');
    assert.equal(await apply.isEnabled(), true);
    assert.equal(await rows.count(), 1);
    assert.equal((await control({op: 'state'})).assets.length, 1);
});

test('Photo queue closes safely mid-request, resumes just the pending files and prevents double submissions', async t => {
    const {page, origin, control, dialog, rows, open, apply, choose} = await workspace(t, 390);
    let unblock;
    const hold = new Promise(resolve => { unblock = resolve; });
    t.after(() => unblock());
    let posts = 0;
    await page.route(origin + media + '/picker', async route => {
        if (++posts === 1) await hold;
        await route.continue();
    });
    await choose.setInputFiles(photos);
    await rows.last().locator('input').fill('An evening in the garden.');
    await apply.evaluate(el => { el.click(); el.click(); });
    await dialog.locator('[data-queue-stop]').waitFor();
    assert.equal(await apply.isDisabled(), true);
    assert.equal(await page.evaluate(() => window.dispatchEvent(new Event('beforeunload', {cancelable: true}))), false);
    await page.keyboard.press('Escape');
    await dialog.waitFor({state: 'hidden'});
    unblock();
    await page.getByText('2 files still on this device.', {exact: false}).waitFor();
    assert.equal(posts, 1);
    assert.equal((await control({op: 'state'})).assets.length, 1);
    await capture(page, 'paused');
    await open.press('Enter');
    assert.equal(await rows.last().locator('input').inputValue(), 'An evening in the garden.');
    assert.equal(await rows.nth(1).locator('input').evaluate(el => el === document.activeElement), true);
    await apply.press('Enter');
    await dialog.getByText('Done').waitFor();
    assert.equal(posts, 3);
    assert.equal((await control({op: 'state'})).assets.length, 3);
    assert.equal(await page.evaluate(() => window.dispatchEvent(new Event('beforeunload', {cancelable: true}))), true);
});

test('Photo queue keyboard upload offers Stop immediately and keeps it focused until the confirmed pause', async t=>{
    const {page,origin,control,dialog,rows,apply,choose}=await workspace(t,320);
    let release;
    const hold=new Promise(resolve=>release=resolve);
    let posts=0;
    await page.route(origin+media+'/picker',async route=>{
        if(++posts===1) await hold;
        await route.continue();
    });
    await choose.setInputFiles(photos);
    const stop=dialog.getByRole('button',{name:'Stop after this photo',exact:true});
    try {
        await apply.press('Enter');
        await stop.waitFor();
        assert.equal(await stop.evaluate(el=>document.activeElement===el),true,'Keyboard upload hands focus to Stop.');
        assert.notEqual(await stop.evaluate(el=>getComputedStyle(el).outlineWidth),'0px');
        await page.keyboard.press('Enter');
        assert.equal(await stop.evaluate(el=>document.activeElement===el),true);
        assert.equal(await stop.getAttribute('aria-disabled'),'true');
        assert.equal(await stop.isDisabled(),true);
        assert.match(await dialog.locator('.queue-notice').innerText(),/Finishing this photo/);
        await page.keyboard.press('Enter');
        assert.equal(posts,1);
    } finally {release();}
    await dialog.locator('.queue-notice').filter({hasText:'Paused.'}).waitFor();
    assert.equal(await apply.evaluate(el=>document.activeElement===el),true);
    assert.equal(posts,1);
    assert.equal((await control({op:'state'})).assets.length,1);
    assert.equal(await rows.count(),3);
    assert.equal(await dialog.locator('.queue-row[data-state=saved]').count(),1);
    await apply.press('Enter');
    await dialog.getByText('Done').waitFor();
    assert.equal(posts,3);
    assert.equal((await control({op:'state'})).assets.length,3);
});

test('Photo queue checks the whole drop, validates descriptions in bytes and recovers from rejected image data', async t => {
    const {page, control, dialog, rows, apply, choose} = await workspace(t, 320);
    const valid = {name: 'Lily.png', mimeType: 'image/png', buffer: png};
    await choose.setInputFiles(Array.from({length: 13}, () => valid));
    assert.equal(await rows.count(), 0);
    assert.match(await dialog.locator('.queue-notice').innerText(), /Only 12 photos/);
    await dialog.locator('.queue-drop').evaluate(el => {
        const files = new DataTransfer();
        files.items.add(new File(['x'], 'notes.txt', {type: 'text/plain'}));
        files.items.add(new File([], 'empty.webp', {type: 'image/webp'}));
        files.items.add(new File([new Uint8Array(2 * 1024 * 1024 + 1)], 'large.jpg', {type: 'image/jpeg'}));
        el.dispatchEvent(new DragEvent('drop', {dataTransfer: files, bubbles: true, cancelable: true}));
    });
    assert.equal(await rows.count(), 3);
    assert.equal(await dialog.locator('[data-state=error]').count(), 3);
    assert.equal(await apply.isDisabled(), true);
    await dialog.getByText('Clear queue').click();
    await choose.setInputFiles([{...valid, name: 'Broken.png', buffer: Buffer.from('broken')}, valid]);
    const field = rows.last().locator('input');
    await field.fill('é'.repeat(128));
    assert.equal(await field.getAttribute('aria-invalid'), 'true');
    assert.equal(await apply.isDisabled(), true);
    await field.fill('é'.repeat(127) + '!');
    assert.equal(await apply.isEnabled(), true);
    assert.equal((await control({op: 'state'})).assets.length, 0);
    await apply.press('Enter');
    await dialog.getByText('Retry and continue').waitFor();
    assert.equal((await control({op: 'state'})).assets.length, 0);
    await rows.first().locator('[data-queue-remove]').press('Enter');
    await page.evaluate(() => document.documentElement.style.fontSize = '200%');
    await fits(page);
    await apply.press('Enter');
    await dialog.getByText('Done').waitFor();
    assert.equal((await control({op: 'state'})).assets[0].alt_text, 'é'.repeat(127) + '!');
});

test('Photo queue fills all 12 slots in order and keeps the current search separate from new receipts', {timeout: 60000}, async t => {
    const {page, origin, dialog, apply, open, choose, rows, control, receipt} = await workspace(t, 320);
    await page.keyboard.press('Escape');
    await page.goto(origin + media + '?q=orchid');
    await page.getByRole('heading', {name: 'No matching images'}).waitFor();
    await open.press('Enter');
    const files = Array.from({length: 12}, (_, n) => ({name: 'Flower ' + (n + 1) + '.png', mimeType: 'image/png', buffer: png}));
    await choose.setInputFiles(files);
    assert.equal(await rows.count(), 12);
    assert.equal(await choose.isVisible(), false);
    for (let n = 0; n < 12; n++) await rows.nth(n).locator('input').fill('Specimen ' + (n + 1));
    await apply.press('Enter');
    await dialog.getByText('Done').waitFor({timeout: 20000});
    await apply.press('Enter');
    await fits(page);
    const saved = await control({op: 'state'});
    assert.deepEqual(saved.assets.map(asset => asset.original_name), files.map(file => file.name));
    assert.equal(saved.audits, 12);
    assert.equal(saved.events, 12);
    assert.equal(await receipt.locator('img').count(), 12);
    assert.equal(await page.locator('#media-search').inputValue(), 'orchid');
    assert.equal(await page.locator('.media-empty').isVisible(), true);
    assert.equal(await page.locator('.media-card').count(), 0);

    await open.press('Enter');
    assert.equal(await rows.count(), 0);
    await choose.setInputFiles(files[0]);
    await rows.first().locator('input').fill('Specimen 1');
    await apply.press('Enter');
    await dialog.getByText('Done').waitFor();
    await apply.press('Enter');
    assert.equal(await receipt.locator('img').count(), 1);
    assert.match(await receipt.innerText(), /1 already in Media/);
    assert.deepEqual(await control({op: 'state'}), saved);
});

test('Photo queue rechecks access between files and leaves unfinished single uploads intact', {timeout: 60000}, async t => {
    const {page, origin, control, dialog, apply, open, choose} = await workspace(t, 390);
    await page.keyboard.press('Escape');
    const nativeFile = page.locator('#media-file');
    const description = page.locator('#media-description');
    await nativeFile.setInputFiles({name: 'Archive.png', mimeType: 'image/png', buffer: png});
    await description.fill('Keep my single upload.');
    await open.press('Enter');
    const responses = [];
    await afterPickerResponse(page, origin, async status => {
        responses.push(status);
        if (responses.length === 1) await control({op: 'enrollment', enabled: false});
    });
    await choose.setInputFiles(photos);
    await apply.press('Enter');
    await dialog.getByText('Retry and continue').waitFor();
    assert.equal(responses.length, 2);
    assert.ok(responses[1] >= 400);
    assert.equal((await control({op: 'state'})).assets.length, 1);
    await control({op: 'enrollment', enabled: true});
    await apply.press('Enter');
    await dialog.getByText('Done').waitFor();
    await apply.press('Enter');
    assert.equal(responses.length, 4);
    const after = await control({op: 'state'});
    assert.equal(after.assets.length, 3);
    assert.equal(after.events, 3);
    assert.equal(await nativeFile.evaluate(el => el.files[0].name), 'Archive.png');
    assert.equal(await description.inputValue(), 'Keep my single upload.');
    assert.equal(await description.isVisible(), true);
});

for(const moved of [false,true])test('Standalone photo queue retains meaningful focus across pause and receipt, moved='+moved,async t=>{
    const {page,origin,control,dialog,apply,choose}=await workspace(t,390);
    let first,second;
    const gates=[new Promise(resolve=>first=resolve),new Promise(resolve=>second=resolve)];t.after(()=>{first();second();});
    let posts=0;
    await page.route(origin+media+'/picker',async route=>{const i=posts++;assert.ok(i<gates.length);await gates[i];await route.continue();});
    await choose.setInputFiles(photos.slice(0,2));await apply.press('Enter');
    const stop=dialog.locator('[data-queue-stop]'),close=dialog.getByRole('button',{name:'Close',exact:true});
    assert.ok(await stop.evaluate(el=>el===document.activeElement));
    assert.equal(await apply.isDisabled(),true);
    await page.keyboard.press('Enter');
    assert.ok(await stop.evaluate(el=>el===document.activeElement&&!el.disabled&&el.getAttribute('aria-disabled')==='true'));
    const pending=await dialog.locator('.queue-notice').innerText();
    await page.keyboard.press('Enter');assert.equal(await dialog.locator('.queue-notice').innerText(),pending);assert.equal(posts,1);
    if(moved)await close.focus();
    first();await dialog.locator('.queue-notice').filter({hasText:'Paused.'}).waitFor();
    assert.equal(posts,1);assert.ok(await (moved?close:apply).evaluate(el=>el===document.activeElement));
    await apply.press('Enter');assert.ok(await stop.evaluate(el=>el===document.activeElement&&!el.disabled&&el.getAttribute('aria-disabled')===null));
    if(moved)await close.focus();
    second();await dialog.getByText('Done',{exact:true}).waitFor();
    assert.equal(posts,2);assert.ok(await (moved?close:apply).evaluate(el=>el===document.activeElement));
    assert.equal((await control({op:'state'})).assets.length,2);
});

test('Page images makes one smaller Media copy and publishes its exact bytes with independent crops and captions', async t => {
    const {page: review, ready: fixture, context, control, origin, csrf, upload} = await environment(t, {viewport: {width: 1440, height: 960}});
    const files = snapshotUiAssets(fileURLToPath(new URL('../../', import.meta.url)));
    await context.route('**/assets/**', route => {
        const request = route.request();
        const result = localUiResponse(files, origin, new URL(request.url()), request.resourceType());
        return result ? route.fulfill(result) : route.fallback();
    });
    const errors = [];
    review.on('pageerror', error => errors.push(error.message));
    t.after(() => assert.deepEqual(errors, []));
    await control({op: 'gallery-checked'});
    const photo = readFileSync(new URL('../../public/assets/builder-demos/gardens-hero.webp', import.meta.url));
    assert.equal((await upload({name: 'Arbor.webp', mimeType: 'image/webp', bytes: photo})).status(), 303);
    const {public_path: src} = (await control({op: 'state'})).assets[0];
    const blocks = [
        {type: 'hero', heading: 'Make room for shade', body: 'See how we shape a courtyard.',
            image_url: src, image_focus: [36, 27], image_alt: 'The garden entrance'},
        {type: 'gallery', heading: 'Walk the garden', items: ['/assets/builder-demos/gardens-detail.webp', src],
            photo_settings: [null, {alt: 'Paving beneath the arch', caption: 'The west path', focus: [23, 75]}]},
        {type: 'content', heading: 'A closer look', body: 'Shelter through the seasons.', image_url: src, image_alt: ''},
    ];
    const path = origin + '/services/10/builder/pages/1';
    const edit = await context.request.get(path);
    const revision = (await edit.text()).match(/name="access_revision" value="(\d+)"/)?.[1];
    assert.ok(revision);
    const response = await context.request.post(path, {maxRedirects: 0, form: {
        _csrf: await csrf(), title: 'A garden walk', slug: '/', is_homepage: '1', access_revision: revision,
        content_mode: 'blocks', block_stack_json: JSON.stringify(blocks),
    }});
    assert.equal(response.status(), 302);
    const releases = origin + '/services/10/builder/releases';
    const approval = review.getByRole('checkbox', {name: 'I approve selecting this reviewed release.'});
    async function selectRelease() {
        assert.ok(!await approval.isChecked());
        await approval.check();
        await review.getByRole('button', {name: 'Publish checked release'}).press('Enter');
        await review.getByRole('status').filter({hasText: /^Checked release selected\b/}).waitFor();
    }
    await review.goto(releases);
    await selectRelease();
    const visitorHome = () => control({op: 'gallery-public', path: '/'});
    const original = await visitorHome();
    assert.equal(original.status, 200);

    // Fill the second page with real, distinct library photos. Together with
    // the repeated original this exceeds the fixed release size, even after deduplication.
    const others = [
        'courtyard-hero', 'bakery-detail', 'flowers-detail', 'courtyard-detail', 'vinyl-hero',
        'surf-hero', 'bakery-hero', 'stoneware-hero', 'surf-detail', 'pilates-detail',
        'vinyl-detail', 'flowers-hero', 'stay-hero', 'stoneware-detail', 'portraits-detail',
        'portraits-hero', 'advisory-hero',
    ].map(name => '/assets/builder-demos/' + name + '.webp');
    const second = origin + '/services/10/builder/pages/' + fixture.page;
    const other = await context.request.get(second);
    const version = (await other.text()).match(/name="access_revision" value="(\d+)"/)?.[1];
    assert.ok(version);
    assert.equal((await context.request.post(second, {maxRedirects: 0, form: {
        _csrf: await csrf(), title: 'The collection', slug: '/contact', access_revision: version,
        content_mode: 'blocks', block_stack_json: JSON.stringify([
            {type: 'gallery', heading: 'Places', items: others.slice(0, 9)},
            {type: 'gallery', heading: 'Details', items: others.slice(9)},
        ]),
    }})).status(), 302);
    await review.goto(releases);
    const report = review.getByRole('region', {name: 'Largest images in this release'});
    await review.getByRole('link', {name: 'Review large photos'}).press('Enter');
    assert.equal(await approval.count(), 0);
    assert.equal((await visitorHome()).body, original.body);
    await report.getByText('3 locations', {exact: true}).waitFor();
    await report.getByText(/Make a smaller copy/).waitFor();
    const before = await control({op: 'state'});
    const [page] = await Promise.all([review.waitForEvent('popup'),
        report.getByRole('link', {name: /A garden walk Block 1 · Image 1/}).press('Enter')]);
    page.on('pageerror', error => errors.push(error.message));
    const editor = page.locator('.visual-editor[open]');
    const ready = () => editor.locator('[data-canvas-preview][aria-busy=false] iframe:visible').waitFor();
    const stack = async () => JSON.parse(await page.locator('[data-stack-input]').inputValue());
    await ready();
    const start = await stack();
    assert.equal(await page.evaluate(() => window.opener), null);
    const pinned = page.url();
    assert.match(pinned, /#design-1-review-\d+-photo-1$/);
    const panel = editor.locator('dialog.image-review[open]');
    const opener = panel.getByRole('button', {name: 'Make a smaller copy'});
    const modal = panel.locator('dialog.web-photo[open]');
    const use = modal.getByRole('button', {name: 'Upload & use copy'});
    await panel.locator('[data-images-text]').fill('A shaded garden entrance');
    await opener.press('Enter');
    const size = modal.getByLabel('Longest side');
    await size.selectOption('800');
    await modal.locator('[data-web-save]:enabled').waitFor();
    const image = modal.locator('img');
    const pixels = () => image.evaluate(async el => { await el.decode(); return [el.naturalWidth, el.naturalHeight]; });
    assert.deepEqual(await pixels(), [800, 533]);
    assert.match(await modal.locator('[data-web-before]').textContent(), /^662\.5 KB/);
    await modal.getByRole('button', {name: /Original/}).press('Space');
    assert.deepEqual(await pixels(), [1536, 1024]);
    await modal.getByRole('button', {name: /JPG copy/}).press('Enter');
    const all = modal.getByRole('checkbox', {name: /all 3 visible/});
    assert.ok(!await all.isChecked());
    await all.press('Space');
    for (const width of [320, 390, 768, 1440]) {
        await page.setViewportSize({width, height: 900});
        await page.emulateMedia({colorScheme: width < 600 ? 'dark' : 'light'});
        await page.evaluate(value => document.documentElement.style.fontSize = value, width === 320 ? '200%' : '100%');
        await modal.evaluate(el => { el.scrollTop = 0; });
        await capture(page, 'smaller-copy');
        assert.deepEqual(await modal.evaluate(el => [el, ...el.querySelectorAll('section, select, button, footer')]
            .filter(node => node.scrollWidth > node.clientWidth + 1).map(node => node.tagName)), [], 'width ' + width);
    }
    assert.deepEqual(await control({op: 'state'}), before);
    await use.press('Enter');
    await modal.waitFor({state: 'detached'});
    const saved = await control({op: 'state'});
    assert.equal(saved.assets.length, 2);
    assert.equal(saved.events, before.events + 1);
    assert.equal(saved.revisions, before.revisions);
    assert.equal(saved.assets[1].alt_text, null);
    assert.deepEqual(await stack(), start);
    const copy = saved.assets[1].public_path;
    const bytes = await (await context.request.get(origin + copy)).body();
    assert.ok(bytes.length > 0 && bytes.length < photo.length);
    assert.deepEqual(await (await context.request.get(origin + src)).body(), photo);
    await panel.getByRole('button', {name: 'Apply 3 changes'}).press('Enter');
    await panel.waitFor({state: 'detached'});
    await ready();
    const expected = structuredClone(start);
    expected[0].image_url = expected[1].items[1] = expected[2].image_url = copy;
    expected[0].image_alt = 'A shaded garden entrance';
    assert.deepEqual(await stack(), expected);
    await editor.locator('[data-canvas-undo]').press('Enter');
    await ready();
    assert.deepEqual(await stack(), start);
    await editor.locator('[data-canvas-redo]').press('Enter');
    await ready();
    assert.deepEqual(await stack(), expected);
    assert.equal(page.url(), pinned);
    await editor.locator('[data-canvas-save]').press('Enter');
    await editor.locator('[data-canvas-save-state][data-state=saved]').waitFor();
    assert.equal(page.url(), path + '#design');
    await page.reload();
    await ready();
    assert.deepEqual(await stack(), expected);
    await report.getByRole('button', {name: 'Recheck release size'}).press('Enter');
    await approval.waitFor();
    assert.equal(await report.count(), 0);
    assert.equal((await visitorHome()).body, original.body);
    const meter = review.locator('meter[aria-label="Space used in this release"]');
    assert.equal(await meter.getAttribute('max'), '6291456');
    const total = Number(await meter.getAttribute('value'));
    assert.ok(total > 0 && total < 6291456);
    const unique = [blocks[1].items[0], ...others].reduce((sum, file) =>
        sum + readFileSync(new URL('../../public' + file, import.meta.url)).length, bytes.length);
    assert.ok(total > unique);
    assert.equal(await review.getByText('19 image files', {exact: true}).count(), 1);
    assert.equal(await review.getByText(unique.toLocaleString('en-US') + ' bytes', {exact: true}).count(), 1);
    t.diagnostic('Original ' + photo.length + ', copy ' + bytes.length + ', unique photos ' + unique + ', release ' + total);
    await selectRelease();
    assert.notEqual((await visitorHome()).body, original.body);

    const site = 'https://gallery.example.invalid';
    const guest = await context.browser().newPage({javaScriptEnabled: false, viewport: {width: 390, height: 840}});
    t.after(() => guest.close());
    const traffic = [];
    await guest.route('**/*', async route => {
        const request = route.request();
        if (new URL(request.url()).origin !== site || request.method() !== 'GET') {
            traffic.push(request.url());
            return route.abort();
        }
        const result = await control({op: 'gallery-public', path: new URL(route.request().url()).pathname});
        await route.fulfill({status: result.status, headers: result.headers, body: Buffer.from(result.body, 'base64')});
    });
    await guest.goto(site + '/');
    const images = guest.locator('main [data-builder-block] img');
    assert.equal(await images.count(), 4);
    const frozen = await images.first().getAttribute('src');
    assert.match(frozen, /^\/media\/[a-f0-9]{64}\.jpg$/);
    const asset = await control({op: 'gallery-public', path: frozen});
    assert.deepEqual(Buffer.from(asset.body, 'base64'), bytes);
    for (const [i, alt, focus] of [[0, 'A shaded garden entrance', '36% 27%'], [2, 'Paving beneath the arch', '23% 75%'], [3, '', '']]) {
        assert.equal(await images.nth(i).getAttribute('src'), frozen);
        assert.equal(await images.nth(i).getAttribute('alt'), alt);
        assert.equal(await images.nth(i).evaluate(img => img.style.objectPosition), focus);
    }
    assert.equal(await guest.locator('.gallery-caption').textContent(), 'The west path');
    assert.deepEqual(traffic, []);
    await capture(guest, 'published-copy');
});
