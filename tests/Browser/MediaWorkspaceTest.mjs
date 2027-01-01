import './blog-source-import-cases.mjs';
import assert from 'node:assert/strict';
import {test} from 'node:test';
import {mkdirSync, readFileSync} from 'node:fs';
import {resolve} from 'node:path';
import {environment, png, webp, browser, fits} from './media-workspace-environment.mjs';
import './builder-import-cancel-cases.mjs';
import './media-library-cases.mjs';
import './media-capacity-cases.mjs';
import './media-photo-page-cases.mjs';
import './media-batch-cases.mjs';

test('a chooser rejects controls replaced by a Builder redraw without changing the draft', {timeout:30000},async t=>{
    const {page,context,control,origin}=await environment(t);
    await control({op:'seed',service:10});await page.goto(origin+'/services/10/builder/pages/1');
    const studio=page.locator('#block-studio'),controls=studio.locator('.studio-media-controls').first();
    await controls.locator('summary').click();
    const [picker]=await Promise.all([context.waitForEvent('page'),controls.getByRole('link',{name:'Choose or upload an image (new tab)',exact:true}).click()]);
    await picker.waitForLoadState();
    await studio.getByRole('button',{name:'Duplicate',exact:true}).first().click();
    const draft=await studio.locator('[data-stack-input]').inputValue();
    await picker.getByRole('button',{name:/^Choose this image/}).first().click();
    await picker.getByRole('status').filter({hasText:'The editor could not accept this image'}).waitFor();
    assert.equal(await studio.locator('[data-stack-input]').inputValue(),draft);
});

test('Media navigation pairs readable dark surfaces and keyboard outlines at both widths',{timeout:30000},async t=>{
    const {page,origin}=await environment(t);await page.emulateMedia({colorScheme:'dark'});
    for(const width of [390,1280]){
        await page.setViewportSize({width,height:950});await page.goto(origin+'/services/10/media');
        const nav=page.getByRole('navigation',{name:'Website navigation'});
        if(width===390)await nav.locator('summary').click();
        const link=nav.getByRole('link',{name:'Media',exact:true}).filter({visible:true});await page.keyboard.press('Tab');await link.focus();
        assert.deepEqual(await link.evaluate(el=>{const s=getComputedStyle(el);return[s.color,s.backgroundColor,s.outlineColor]}),['rgb(255, 155, 168)','rgb(53, 36, 42)','rgb(255, 155, 168)']);
    }
});

test('real multipart upload records actual image bytes and reuses the existing collection', {timeout: 30000}, async t => {
    const {page, context, control, origin, upload} = await environment(t);
    const before = await control({op: 'state'});
    assert.equal((await page.goto(origin + '/services/10/media')).status(), 200);
    await page.getByRole('heading', {name: 'No images here yet'}).waitFor();
    await page.getByText('Website images are public files.', {exact: true}).waitFor();
    const result = await upload({name: 'Photo.php', mimeType: 'application/x-php', extra: {customer_id: '2', website_id: '22'}});
    assert.equal(result.status(), 303);
    assert.equal(result.headers().location, '/services/10/media');
    const state = await control({op: 'state'});
    assert.equal(state.assets.length, 1); assert.equal(state.assets[0].website_id, 20);
    assert.equal(state.assets[0].original_name, 'Photo.php');
    assert.match(state.assets[0].public_path, /^\/uploads\/service-10\/[a-f0-9]{40}\.png$/);
    assert.equal(state.events, 1); assert.equal(state.audits, 1); assert.equal(state.jobs, before.jobs);
    assert.equal(state.revisions, before.revisions); assert.deepEqual(state.published, before.published);
    await page.reload();
    await page.getByRole('status').filter({hasText: 'Image added to this website’s media library.'}).waitFor();
    await page.getByRole('heading', {name: 'Photo.php', exact: true}).waitFor();
    const image = await context.request.get(origin + '/services/10/media/' + state.assets[0].id + '/image');
    assert.equal(image.status(), 200); assert.equal(image.headers()['content-type'], 'image/png');
    assert.match(image.headers()['cache-control'], /private, no-store/);
    assert.equal(image.headers()['x-content-type-options'], 'nosniff');
    assert.equal(image.headers()['cross-origin-resource-policy'], 'same-origin');
    assert.deepEqual(await image.body(), png);
    await page.goto(origin + '/services/10/articles/new');
    assert.equal(await page.getByLabel('Photo from this website', {exact: true}).getByRole('option', {name: 'Photo.php'}).count(), 1);
    await fits(page);
});

test('Builder image picker returns the exact stored upload and reuses it beyond the first result page at quota', {timeout: 30000}, async t => {
    const {context, origin, control, csrf} = await environment(t);
    const picker = service => origin + '/services/' + service + '/media/picker';
    const headers = {Accept: 'application/json'};
    const token = await csrf();
    const upload = (description, service = 10) => context.request.post(picker(service), {
        headers, maxRedirects: 0,
        multipart: {_csrf: token, alt_text: description, asset: {name: 'Garden.png', mimeType: 'image/png', buffer: png}},
    });
    const before = await control({op: 'state'});
    const created = await upload('  Bay garden.  ');
    assert.equal(created.status(), 200);
    assert.match(created.headers()['cache-control'], /private, no-store/);
    const saved = await control({op: 'state'});
    assert.equal(saved.assets.length, 1);
    assert.equal(saved.events, before.events + 1);
    assert.equal(saved.audits, before.audits + 1);
    assert.equal(saved.revisions, before.revisions);
    assert.deepEqual(saved.published, before.published);
    const {id, public_path: path} = saved.assets[0];
    const asset = {id, public_path: path, original_name: 'Garden.png', alt_text: 'Bay garden.'};
    assert.deepEqual(await created.json(), {service: 10, asset, reused: false});
    assert.deepEqual(await (await context.request.get(origin + '/services/10/media/' + id + '/image')).body(), png);

    assert.equal((await upload('Bay garden.', 12)).status(), 404);
    assert.deepEqual(await control({op: 'state'}), saved);
    for (let i = 0; i < 24; i++) await control({op: 'seed', service: 10});
    const page = await (await context.request.get(picker(10), {headers})).json();
    assert.equal(page.assets.length, 24);
    assert.ok(page.nextBefore > id && !page.assets.some(row => row.id === id));
    await control({op: 'quota', full: true});
    const full = await control({op: 'state'});
    const repeated = await upload('Bay garden.');
    assert.equal(repeated.status(), 200);
    assert.deepEqual(await repeated.json(), {service: 10, asset, reused: true});
    const changed = await upload('A different description.');
    assert.equal(changed.status(), 422);
    assert.match((await changed.json()).error, /storage allowance/);
    assert.deepEqual(await control({op: 'state'}), full);
});

test('identical uploads reuse an available image without new storage or an audit event, even at quota', {timeout: 30000}, async t => {
    const {page, context, control, origin, upload} = await environment(t);
    const first = await upload({description: '  A garden in spring.  '});
    assert.equal(first.status(), 303);
    const state = await control({op: 'state'});
    assert.equal(state.assets.length, 1);
    await control({op: 'quota', full: true});
    assert.equal((await upload()).status(), 303);
    assert.deepEqual(await control({op: 'state'}), state);
    await page.goto(origin + '/services/10/media');
    await page.getByRole('status').filter({hasText: 'This image is already in this website’s media library.'}).waitFor();
    assert.equal(await page.getByRole('heading', {name: 'Garden.png', exact: true}).count(), 1);
    const image = await context.request.get(origin + '/services/10/media/' + state.assets[0].id + '/image');
    assert.equal(image.status(), 200);
    assert.deepEqual(await image.body(), png);
    assert.equal((await upload({description: 'Different description.'})).status(), 422);
    assert.deepEqual(await control({op: 'state'}), state);
});

test('new metadata, different bytes, missing originals and another tenant never reuse the same entry', {timeout: 35000}, async t => {
    const {context, control, origin, upload, login} = await environment(t);
    assert.equal((await upload()).status(), 303);
    const original = (await control({op: 'state'})).assets[0];
    for (const input of [{name: 'garden.png'}, {description: 'a Garden in spring.'},
        {bytes: Buffer.concat([png, Buffer.from([1])])}, {bytes: Buffer.concat([png, Buffer.from([2])])}]) {
        assert.equal((await upload(input)).status(), 303);
    }
    const before = await control({op: 'state'});
    assert.equal(before.assets.length, 5);
    assert.equal(before.files.length, 5);
    await control({op: 'remove-image', id: original.id});
    assert.equal((await upload()).status(), 303);
    const repaired = await control({op: 'state'});
    assert.equal(repaired.assets.length, 6);
    assert.equal(repaired.files.length, 5);
    assert.ok(repaired.assets.some(asset => asset.id !== original.id && asset.public_path !== original.public_path
        && asset.original_name === original.original_name));
    assert.equal((await context.request.get(origin + '/services/10/media/' + original.id + '/image')).status(), 404);
    await login('other-media-owner@example.test');
    const media = await context.request.get(origin + '/services/12/media');
    assert.equal(media.status(), 200);
    const token = (await media.text()).match(/name="_csrf" value="([a-f0-9]+)"/)[1];
    const response = await context.request.post(origin + '/services/12/media', {multipart: {_csrf: token,
        alt_text: 'A garden in spring.', asset: {name: 'Garden.png', mimeType: 'image/png', buffer: png}}, maxRedirects: 0});
    assert.equal(response.status(), 303);
    const after = await control({op: 'state'});
    assert.equal(after.assets.length, 7);
    assert.equal(after.files.length, 6);
    assert.equal(after.audits, before.audits + 2);
    assert.equal(after.events, before.events + 2);
    const foreign = after.assets.find(asset => asset.website_id === 22);
    assert.match(foreign.public_path, /^\/uploads\/service-12\//);
    assert.equal((await context.request.get(origin + '/services/10/media/' + original.id + '/image')).status(), 404);
});

test('invalid image content size and CSRF leave no asset file or success receipt', {timeout: 30000}, async t => {
    const {control, upload, csrf} = await environment(t);
    const before = await control({op: 'state'});
    for (const input of [
        {name: 'looks-like.png', mimeType: 'image/png', bytes: Buffer.from('<?php echo "not an image";')},
        {name: 'vector.png', mimeType: 'image/png', bytes: Buffer.from('<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>')},
        {bytes: Buffer.alloc(2097153, 65)}, {token: ''}, {token: 'wrong-token'},
    ]) {
        const result = await upload(input); assert.equal(result.status(), 422);
        assert.ok(!(await result.text()).includes('Image added to this website'));
        assert.deepEqual(await control({op: 'state'}), before);
    }
    assert.ok(await csrf());
});

test('a late audit fault rolls back metadata and cleans only the new file', {timeout: 30000}, async t => {
    const {page, control, origin, upload} = await environment(t);
    await control({op: 'seed', service: 10, name: 'Keep this image.png'});
    const before = await control({op: 'state'});
    await control({op: 'audit-fault', enabled: true});
    const result = await upload({description: 'Keep this description after a failed save.'});
    assert.equal(result.status(), 503);
    const html = await result.text();
    assert.ok(!html.includes('synthetic-media-audit-fault') && !html.includes('sitecritter-social-links-'));
    assert.deepEqual(await control({op: 'state'}), before);
    await control({op: 'audit-fault', enabled: false});
    await page.goto(origin + '/services/10/media');
    assert.equal(await page.getByRole('heading', {name: 'Keep this image.png', exact: true}).count(), 1);
});

test('an uncertain commit preserves an acknowledged database image for manual checking', {timeout: 30000}, async t => {
    const {control, context, origin, upload} = await environment(t);
    await control({op: 'commit-fault', enabled: true});
    const result = await upload(); assert.equal(result.status(), 503);
    const html = await result.text(); assert.ok(!html.includes('Synthetic post-commit'));
    const state = await control({op: 'state'});
    assert.equal(state.assets.length, 1); assert.equal(state.events, 1); assert.equal(state.audits, 1); assert.equal(state.files.length, 1);
    await control({op: 'commit-fault', enabled: false});
    assert.equal((await context.request.get(origin + '/services/10/media/' + state.assets[0].id + '/image')).status(), 200);
    assert.equal((await control({op: 'state'})).assets.length, 1, 'Checking must not retry the upload.');
});

test('fresh actor enrollment and site ownership protect list image and upload endpoints', {timeout: 40000}, async t => {
    const {control, context, origin, upload, login, csrf} = await environment(t);
    const asset = await control({op: 'seed', service: 10});
    const foreign = await control({op: 'seed', service: 12, name: 'Foreign image.png'});
    assert.equal((await context.request.get(origin + '/services/10/media/' + foreign.id + '/image')).status(), 404);
    assert.equal((await context.request.get(origin + '/services/12/media')).status(), 404);
    const before = await control({op: 'state'});
    for (const change of ['inactive', 'role', 'admin', 'customer']) {
        await control({op: 'actor', change: 'reset'}); await login(); const token = await csrf();
        await control({op: 'actor', change});
        for (const path of ['/services/10/media', '/services/10/media/' + asset.id + '/image']) {
            assert.ok([302, 404].includes((await context.request.get(origin + path, {maxRedirects: 0})).status()));
        }
        assert.ok([302, 404].includes((await upload({token})).status()));
        assert.deepEqual(await control({op: 'state'}), before);
    }
    await control({op: 'actor', change: 'reset'}); await login(); const token = await csrf();
    await control({op: 'enrollment', enabled: false});
    assert.equal((await context.request.get(origin + '/services/10/media')).status(), 404);
    assert.equal((await upload({token})).status(), 404);
    assert.deepEqual(await control({op: 'state'}), before);
});

test('the library searches literal names paginates and keeps two same-owner sites separate without JavaScript', {timeout: 35000}, async t => {
    const {page, control, origin} = await environment(t, {javaScriptEnabled: false});
    for (let n = 0; n < 27; n++) await control({op: 'seed', service: 10, name: 'Sample ' + String(n).padStart(2, '0') + '.png'});
    await control({op: 'seed', service: 10, name: '100%_literal.png'});
    await control({op: 'seed', service: 11, name: 'Only the second website.png'});
    const before = await control({op: 'state'});
    await page.goto(origin + '/services/10/media');
    assert.equal(await page.locator('.media-card').count(), 24);
    assert.equal(await page.getByText('Only the second website.png', {exact: true}).count(), 0);
    await page.getByRole('link', {name: 'Older images', exact: true}).press('Enter');
    await page.waitForURL(url => url.searchParams.has('before'), {waitUntil: 'load'});
    assert.equal(await page.locator('.media-card').count(), 4);
    await page.getByRole('link', {name: 'Newest images', exact: true}).press('Enter');
    await page.waitForURL(origin + '/services/10/media', {waitUntil: 'load'});
    await page.getByLabel('Search image names and descriptions', {exact: true}).fill('100%_');
    await page.getByRole('button', {name: 'Search images', exact: true}).press('Enter');
    await page.waitForURL(url => url.searchParams.get('q') === '100%_', {waitUntil: 'load'});
    await page.getByRole('heading', {name: '100%_literal.png', exact: true}).waitFor();
    assert.equal(await page.locator('.media-card').count(), 1);
    await page.getByLabel('Search image names and descriptions', {exact: true}).fill('not found');
    await page.getByRole('button', {name: 'Search images', exact: true}).press('Enter');
    await page.getByRole('heading', {name: 'No matching images'}).waitFor();
    await Promise.all([
        page.waitForURL(origin + '/services/10/media', {waitUntil: 'load'}),
        page.getByRole('link', {name: 'Clear search', exact: true}).press('Enter'),
    ]);
    // Prove the unfiltered first page is rendered before measuring its layout.
    await page.locator('.media-card').nth(23).waitFor();
    assert.equal(await page.locator('.media-card').count(), 24);
    await fits(page);
    await page.goto(origin + '/services/11/media');
    assert.equal(await page.locator('.media-card').count(), 1);
    await page.getByRole('heading', {name: 'Only the second website.png', exact: true}).waitFor();
    assert.deepEqual(await control({op: 'state'}), before);
});


test('newest matching images keep the exact search and chooser context without JavaScript', {timeout: 35000}, async t => {
    const {page, control, origin} = await environment(t, {javaScriptEnabled: false});
    for (let n = 0; n < 25; n++) {
        await control({op: 'seed', service: 10, name: 'Garden & porch ' + n + '.png'});
    }
    await control({op: 'seed', service: 10, name: 'Unrelated image.png'});
    const before = await control({op: 'state'});
    const search = 'Garden & porch';
    for (const [mode, value] of [['pick', '1'], ['native_product', '1']]) {
        const url = new URL('/services/10/media', origin);
        url.searchParams.set(mode, value);
        await page.goto(url.href);
        const field = page.getByLabel('Search image names and descriptions', {exact: true});
        await field.fill(search);
        await page.getByRole('button', {name: 'Search images', exact: true}).press('Enter');
        await page.getByRole('link', {name: 'Older images', exact: true}).press('Enter');
        assert.equal(await page.locator('.media-card').count(), 1);
        assert.equal(new URL(page.url()).searchParams.get(mode), value);
        assert.ok(new URL(page.url()).searchParams.has('before'));
        const newest = page.getByRole('link', {name: 'Newest images', exact: true});
        assert.ok((await newest.boundingBox()).height >= 44);
        await newest.press('Enter');
        assert.equal(await field.inputValue(), search);
        assert.equal(new URL(page.url()).searchParams.get(mode), value);
        assert.ok(!new URL(page.url()).searchParams.has('before'));
        assert.equal(await page.locator('.media-card').count(), 24);
        assert.equal(await page.getByRole('heading', {name: 'Unrelated image.png'}).count(), 0);
        await page.getByRole('link', {name: 'Clear search', exact: true}).press('Enter');
        assert.equal(await field.inputValue(), '');
        assert.equal(new URL(page.url()).searchParams.get(mode), value);
        await page.getByRole('heading', {name: 'Unrelated image.png'}).waitFor();
        await fits(page);
    }
    assert.deepEqual(await control({op: 'state'}), before);
});

test('storage allowance and a replaced upload directory refuse before any file or database effects', {timeout: 30000}, async t => {
    const {control, upload} = await environment(t);
    const before = await control({op: 'state'});
    await control({op: 'quota', full: true});
    const full = await upload(); assert.equal(full.status(), 422);
    assert.match(await full.text(), /image storage allowance is full/);
    assert.deepEqual(await control({op: 'state'}), before);
    await control({op: 'quota', full: false});
    await control({op: 'symlink'});
    const linked = await control({op: 'state'});
    const result = await upload(); assert.equal(result.status(), 503);
    assert.deepEqual(await control({op: 'state'}), linked);
});

for (const width of [390, 1440]) {
    test(`native file form and image previews work without JavaScript at ${width}px`, {timeout: 30000}, async t => {
        const {page, control, origin} = await environment(t, {javaScriptEnabled: false, colorScheme: 'dark', viewport: {width, height: 950}});
        // Keep the preview pending after its heading appears, as a slow native image response can.
        await page.route('**/services/10/media/*/image', async route => {
            await new Promise(resolve => setTimeout(resolve, 600));
            await route.continue();
        });
        const before = await control({op: 'state'});
        await page.goto(origin + '/services/10/media');
        await page.getByLabel('Image file', {exact: true}).setInputFiles({name: 'Native image.webp', mimeType: 'image/webp', buffer: webp});
        await page.getByLabel('Image description (optional)', {exact: true}).fill('The image description stays readable.');
        const button = page.getByRole('button', {name: 'Upload image', exact: true});
        for (let n = 0; n < 12 && !(await button.evaluate(el => el === document.activeElement)); n++) await page.keyboard.press('Tab');
        assert.ok(await button.evaluate(el => el === document.activeElement && el.getBoundingClientRect().height >= 44 && getComputedStyle(el).outlineStyle !== 'none'));
        await page.keyboard.press('Enter');
        await page.getByRole('heading', {name: 'Native image.webp', exact: true}).waitFor();
        await page.locator('.media-card img').scrollIntoViewIfNeeded();
        await page.locator('.media-card img').evaluate(image => image.decode());
        assert.equal(await page.locator('.media-card img').evaluate(img => img.complete && img.naturalWidth > 0), true);
        await fits(page);
        assert.equal(await page.locator('.media-workspace').evaluate(el => getComputedStyle(el).backgroundColor), 'rgb(36, 34, 39)');
        if (process.env.MEDIA_SCREENSHOT_DIR) {
            mkdirSync(process.env.MEDIA_SCREENSHOT_DIR, {recursive: true});
            await page.screenshot({path: resolve(process.env.MEDIA_SCREENSHOT_DIR, `media-dark-${width}.png`), fullPage: true});
            await page.emulateMedia({colorScheme: 'light'});
            await page.screenshot({path: resolve(process.env.MEDIA_SCREENSHOT_DIR, `media-light-${width}.png`), fullPage: true});
        }
        const after = await control({op: 'state'});
        assert.equal(after.assets.length, 1); assert.equal(after.audits, 1); assert.equal(after.events, 1);
        assert.equal(after.jobs, before.jobs); assert.equal(after.revisions, before.revisions); assert.deepEqual(after.published, before.published);
    });
}

for (const width of [320, 390, 1440]) {
    test(`a populated Media library opens an accessible upload dialog at ${width}px`, {timeout: 35000}, async t => {
        const {page, control, origin} = await environment(t, {viewport: {width, height: 950}});
        await control({op: 'seed', service: 10, name: 'Existing image.png'});
        const before = await control({op: 'state'});
        await page.goto(origin + '/services/10/media');
        if (width === 320) await page.evaluate(() => { document.documentElement.style.fontSize = '200%'; });
        const trigger = page.locator('.media-upload > summary');
        assert.equal(await page.getByRole('dialog').count(), 0);
        await trigger.focus(); await trigger.press('Enter');
        const dialog = page.getByRole('dialog', {name: 'Upload an image'});
        await dialog.waitFor();
        assert.ok((await dialog.getByRole('button', {name: 'Close upload'}).boundingBox()).height >= 44);
        await fits(page);
        if (process.env.MEDIA_SCREENSHOT_DIR) {
            mkdirSync(process.env.MEDIA_SCREENSHOT_DIR, {recursive: true});
            await page.screenshot({path: resolve(process.env.MEDIA_SCREENSHOT_DIR, `upload-dialog-light-${width}.png`), fullPage: true});
            await page.emulateMedia({colorScheme: 'dark'});
            await page.screenshot({path: resolve(process.env.MEDIA_SCREENSHOT_DIR, `upload-dialog-dark-${width}.png`), fullPage: true});
            await page.emulateMedia({colorScheme: 'light'});
        }
        assert.equal(await dialog.getByLabel('Image file', {exact: true}).evaluate(el => el === document.activeElement), true);
        await dialog.getByLabel('Image description (optional)', {exact: true}).fill('Keep this description while closing.');
        await page.keyboard.press('Escape');
        assert.equal(await dialog.isVisible(), false);
        assert.equal(await trigger.evaluate(el => el === document.activeElement), true);
        await trigger.press('Enter');
        assert.equal(await dialog.getByLabel('Image description (optional)', {exact: true}).inputValue(), 'Keep this description while closing.');
        await dialog.getByLabel('Image file', {exact: true}).setInputFiles({name: 'Added photo.png', mimeType: 'image/png', buffer: png});
        await dialog.getByRole('button', {name: 'Upload image', exact: true}).press('Enter');
        await page.getByRole('heading', {name: 'Added photo.png', exact: true}).waitFor();
        assert.equal(await page.getByRole('dialog').count(), 0);
        assert.equal((await control({op: 'state'})).assets.length, before.assets.length + 1);
        await fits(page);
    });
}

test('Media upload previews the chosen image and catches size or type mistakes before submit', {timeout: 35000}, async t => {
    const {page, control, origin} = await environment(t, {viewport: {width: 320, height: 950}});
    await control({op: 'seed', service: 10});
    const before = await control({op: 'state'});
    await page.goto(origin + '/services/10/media');
    await page.locator('.media-upload > summary').press('Enter');
    const dialog = page.getByRole('dialog', {name: 'Upload an image'});
    const file = dialog.getByLabel('Image file', {exact: true});
    const preview = dialog.locator('[data-media-upload-preview]');
    const feedback = dialog.locator('[data-media-upload-feedback]');
    await file.setInputFiles({name: 'Too large.png', mimeType: 'image/png', buffer: Buffer.alloc(2097153, 65)});
    assert.equal(await file.evaluate(el => el.validity.customError), true);
    assert.equal(await preview.isVisible(), false);
    await feedback.getByText('This image is over 2 MB. Choose a smaller image before uploading.').waitFor();
    await file.setInputFiles({name: 'Notes.txt', mimeType: 'text/plain', buffer: Buffer.from('not a photo')});
    assert.equal(await file.evaluate(el => el.validity.customError), true);
    await feedback.getByText('Choose a JPG, PNG, GIF or WebP image before uploading.').waitFor();
    await file.setInputFiles({name: 'Empty.png', mimeType: 'image/png', buffer: Buffer.alloc(0)});
    assert.equal(await file.evaluate(el => el.validity.customError), true);
    await feedback.getByText('This image is empty. Choose another image before uploading.').waitFor();
    assert.deepEqual(await control({op: 'state'}), before);
    await file.setInputFiles({name: 'Our visit.webp', mimeType: 'image/webp', buffer: webp});
    const canvas = preview.locator('canvas');
    await canvas.waitFor({state: 'visible'});
    assert.ok(await canvas.evaluate(el => el.width > 0 && el.height > 0));
    assert.equal(await preview.locator('figcaption').textContent(), 'Our visit.webp');
    assert.equal(await file.evaluate(el => el.validity.customError), false);
    await fits(page);
    if (process.env.MEDIA_SCREENSHOT_DIR) {
        mkdirSync(process.env.MEDIA_SCREENSHOT_DIR, {recursive: true});
        await page.screenshot({path: resolve(process.env.MEDIA_SCREENSHOT_DIR, 'upload-preview-320.png'), fullPage: true});
    }
    await dialog.getByRole('button', {name: 'Upload image', exact: true}).press('Enter');
    await page.getByRole('heading', {name: 'Our visit.webp', exact: true}).waitFor();
    assert.equal((await control({op: 'state'})).assets.length, before.assets.length + 1);
});

for (const invalid of [false,true]) test(`Media upload reviews a ${invalid?'rejected':'valid'} native file selected before enhancement loads`, {timeout:30000}, async t=>{
    const {page,control,origin}=await environment(t,{viewport:{width:320,height:950}});
    const before=await control({op:'state'});
    let arrived,release;
    const started=new Promise(resolve=>arrived=resolve);
    const hold=new Promise(resolve=>release=resolve);
    await page.route(url=>url.pathname==='/assets/media-picker.js',async route=>{arrived();await hold;await route.continue();});
    const form=page.locator('[data-media-upload]');
    const file=form.getByLabel('Image file',{exact:true});
    const feedback=form.locator('[data-media-upload-feedback]');
    const preview=form.locator('[data-media-upload-preview]');
    try{
        await page.goto(origin+'/services/10/media',{waitUntil:'commit'});
        await started;
        await file.waitFor();
        await file.setInputFiles(invalid?{name:'Not a photo.txt',mimeType:'text/plain',buffer:Buffer.from('text')}: {name:'First native choice.webp',mimeType:'image/webp',buffer:webp});
        assert.equal(await file.evaluate(el=>el.files.length),1);
    }finally{release();}
    await page.waitForLoadState('load');
    if(invalid){
        await feedback.getByText('Choose a JPG, PNG, GIF or WebP image before uploading.').waitFor();
        assert.equal(await file.evaluate(el=>el.validity.customError),true);
        assert.equal(await preview.isHidden(),true);
    }else{
        const canvas=preview.locator('canvas');
        await canvas.waitFor({state:'visible'});
        assert.ok(await canvas.evaluate(el=>el.width>0&&el.height>0));
        assert.equal(await preview.locator('figcaption').textContent(),'First native choice.webp');
        assert.equal(await file.evaluate(el=>el.validity.customError),false);
    }
    assert.deepEqual(await control({op:'state'}),before,'Reading a local selection must not upload.');
    await fits(page);
});

test('a populated Media library keeps its native upload fallback without JavaScript', {timeout: 30000}, async t => {
    const {page, control, origin} = await environment(t, {javaScriptEnabled: false});
    await control({op: 'seed', service: 10});
    await page.goto(origin + '/services/10/media');
    const trigger = page.locator('.media-upload > summary');
    await trigger.press('Enter');
    assert.equal(await page.locator('.media-upload').evaluate(el => el.open), true);
    assert.equal(await page.getByRole('dialog').count(), 0);
    await page.getByLabel('Image file', {exact: true}).setInputFiles({name: 'Native follow-up.png', mimeType: 'image/png', buffer: png});
    await page.getByRole('button', {name: 'Upload image', exact: true}).press('Enter');
    await page.getByRole('heading', {name: 'Native follow-up.png', exact: true}).waitFor();
    await fits(page);
});

test('a rejected dialog upload returns to a visible native form with its description', {timeout: 30000}, async t => {
    const {page, control, origin} = await environment(t);
    await control({op: 'seed', service: 10});
    await page.goto(origin + '/services/10/media');
    await page.locator('.media-upload > summary').press('Enter');
    const dialog = page.getByRole('dialog', {name: 'Upload an image'});
    await dialog.getByLabel('Image file', {exact: true}).setInputFiles({name: 'Broken.png', mimeType: 'image/png', buffer: Buffer.from('invalid image bytes')});
    await dialog.getByLabel('Image description (optional)', {exact: true}).fill('Description to keep');
    const rejected = page.waitForResponse(response => response.request().method() === 'POST');
    await dialog.getByRole('button', {name: 'Upload image', exact: true}).press('Enter');
    assert.equal((await rejected).status(), 422);
    await page.getByRole('alert').waitFor();
    assert.equal(await page.locator('.media-upload').evaluate(el => el.open), true);
    assert.equal(await page.getByLabel('Image description (optional)', {exact: true}).inputValue(), 'Description to keep');
    assert.equal(await page.getByRole('dialog').count(), 0);
});

for (const width of [390, 1440]) {
    test(`article image selection retains edits and saves only on explicit submit at ${width}px`, {timeout: 40000}, async t => {
        const {page, context, control, origin} = await environment(t, {viewport: {width, height: 950}});
        const before = await control({op: 'state'});
        await page.goto(origin + '/services/10/articles/new');
        await page.getByLabel('Article title', {exact: true}).fill('Keep my unfinished article');
        await page.getByLabel('Your article', {exact: true}).fill('These edits must stay in this tab.');
        await page.getByText('Photo and article details', {exact: true}).press('Enter');
        const [picker] = await Promise.all([context.waitForEvent('page'), page.getByRole('link', {name: 'Choose or upload an image (new tab)', exact: true}).press('Enter')]);
        await picker.waitForLoadState();
        await picker.getByLabel('Image file', {exact: true}).setInputFiles({name:'Invalid.png',mimeType:'image/png',buffer:Buffer.from('invalid image bytes')});
        const rejected=picker.waitForResponse(r=>r.request().method()==='POST');
        await picker.getByRole('button',{name:'Upload image',exact:true}).press('Enter');
        assert.equal((await rejected).status(),422);
        assert.match(new URL(picker.url()).hash,/^#request=[a-f0-9]{32}$/);
        await picker.locator('input[name="picker_token"]').waitFor({state:'attached'});
        await picker.getByLabel('Image file', {exact: true}).setInputFiles({name: 'Garden image.png', mimeType: 'image/png', buffer: png});
        await picker.getByLabel('Image description (optional)', {exact: true}).fill('A spring garden.');
        await picker.getByRole('button', {name: 'Upload image', exact: true}).press('Enter');
        await picker.getByRole('heading', {name: 'Garden image.png', exact: true}).waitFor();
        const asset = (await control({op: 'state'})).assets[0];
        const choose = picker.getByRole('button', {name: /^Choose this image\s*:\s*Garden image[.]png$/});
        assert.ok((await choose.boundingBox()).height >= 44);
        await choose.press('Enter');
        await picker.getByRole('status').filter({hasText: 'Image selected. Return to your editor and save the draft'}).waitFor();
        assert.equal(await page.getByLabel('Photo from this website', {exact: true}).inputValue(), String(asset.id));
        assert.equal(await page.getByLabel('Article title', {exact: true}).inputValue(), 'Keep my unfinished article');
        assert.equal(await page.getByLabel('Your article', {exact: true}).inputValue(), 'These edits must stay in this tab.');
        assert.equal(await page.getByLabel('Describe the photo for someone who cannot see it', {exact: true}).inputValue(), 'A spring garden.');
        const chosen = await control({op: 'state'});
        assert.equal(chosen.assets.length, 1); assert.equal(chosen.articles, before.articles);
        assert.equal(chosen.article_revisions, before.article_revisions); assert.equal(chosen.revisions, before.revisions);
        assert.equal(chosen.jobs, before.jobs); assert.deepEqual(chosen.published, before.published);
        await fits(page); await fits(picker);
        if (width < 768) await page.getByRole('navigation', {name: 'Website navigation'}).locator('summary').press('Enter');
        const dialog = page.waitForEvent('dialog').then(d => d.dismiss());
        await page.getByRole('navigation', {name: 'Website navigation'}).getByRole('link', {name: 'Overview', exact: true}).filter({visible: true}).press('Enter');
        await dialog;
        await page.getByRole('button', {name: 'Save draft', exact: true}).press('Enter');
        await page.waitForURL(/\/services\/10\/articles\/[1-9][0-9]*$/);
        await page.getByRole('status').filter({hasText: 'Article draft saved.'}).waitFor();
        assert.equal(await page.getByLabel('Photo from this website', {exact: true}).inputValue(), String(asset.id));
        const after = await control({op: 'state'});
        assert.equal(after.assets.length, 1); assert.equal(after.jobs, before.jobs); assert.deepEqual(after.published, before.published);
    });
}


test('untrusted image names and descriptions render as literal text', {timeout: 30000}, async t => {
    const {page, origin, upload} = await environment(t);
    const name = '<img src=x onerror=window.mediaInjected=true>.png';
    const description = '</script><script>window.mediaInjected=true</script>';
    assert.equal((await upload({name, description})).status(), 303);
    await page.goto(origin + '/services/10/media');
    await page.getByRole('heading', {name, exact: true}).waitFor();
    assert.equal(await page.getByText(description, {exact: true}).count(), 1);
    assert.equal(await page.evaluate(() => window.mediaInjected), undefined);
    assert.equal(await page.locator('img[src=x]').count(), 0);
});

test('picker messages require the actual window origin nonce and website; saves still enforce asset ownership', {timeout: 30000}, async t => {
    const {page, context, control, origin} = await environment(t);
    const asset = await control({op: 'seed', service: 10});
    const foreign = await control({op: 'seed', service: 11});
    await page.addInitScript(() => {
        const open = window.open;
        window.open = function (...args) { const popup = open.apply(window, args); window.fixtureMediaPopup = popup; return popup; };
    });
    await page.goto(origin + '/services/10/articles/new');
    await page.getByLabel('Article title', {exact: true}).fill('An unsaved article');
    await page.getByLabel('Your article', {exact: true}).fill('Keep this draft.');
    await page.getByText('Photo and article details', {exact: true}).press('Enter');
    const [picker] = await Promise.all([context.waitForEvent('page'), page.getByRole('link', {name: 'Choose or upload an image (new tab)', exact: true}).press('Enter')]);
    await picker.waitForLoadState();
    await page.evaluate(asset => {
        const token = new URLSearchParams(window.fixtureMediaPopup.location.hash.slice(1)).get('request');
        const data = {type: 'sitecritter:media-selected', token, service: 10,
            asset: {...asset, original_name: 'Sample image.png', alt_text: 'A sample image.'}};
        for (const message of [
            {origin: 'https://foreign.example.test', source: window.fixtureMediaPopup, data},
            {origin: location.origin, source: window, data},
            {origin: location.origin, source: window.fixtureMediaPopup, data: {...data, token: '0'.repeat(32)}},
            {origin: location.origin, source: window.fixtureMediaPopup, data: {...data, service: 11}},
            {origin: location.origin, source: window.fixtureMediaPopup, data: {...data, asset: {...data.asset, public_path: '/uploads/service-11/foreign.png'}}},
        ]) window.dispatchEvent(new MessageEvent('message', message));
    }, asset);
    assert.equal(await page.getByLabel('Photo from this website', {exact: true}).inputValue(), '');
    const fields = await page.locator('form.article-form').evaluate(form => Object.fromEntries(new FormData(form)));
    const denied = await context.request.post(origin + '/services/10/articles/new', {form: {...fields, asset_id: String(foreign.id)}, maxRedirects: 0});
    assert.equal(denied.status(), 422);
    assert.equal((await control({op: 'state'})).articles, 0);
    await picker.getByRole('button', {name: /^Choose this image/}).press('Enter');
    await picker.getByRole('status').filter({hasText: 'Image selected.'}).waitFor();
    assert.equal(await page.getByLabel('Photo from this website', {exact: true}).inputValue(), String(asset.id));
});

if (process.env.SITECRITTER_MEDIA_MYSQL === '1') {
    test('MyISAM storage refuses an upload before creating any file or receipt', {timeout: 30000}, async t => {
        const {control, upload} = await environment(t);
        const before = await control({op: 'state'});
        await control({op: 'unsafe-storage', enabled: true});
        assert.equal((await upload()).status(), 503);
        assert.deepEqual(await control({op: 'state'}), before);
        await control({op: 'unsafe-storage', enabled: false});
    });

    test('a real held actor lock serializes revocation and prevents a cached private error response', {timeout: 30000}, async t => {
        const {control, upload, csrf} = await environment(t);
        await control({op: 'seed', service: 10, name: 'Private image before revocation.png'});
        const token = await csrf(); const before = await control({op: 'state'});
        await control({op: 'hold-actor'});
        const posting = upload({token});
        assert.equal(await control({op: 'wait-actor'}), true);
        await control({op: 'revoke-held'});
        const result = await posting;
        assert.equal(result.status(), 404);
        assert.ok(!(await result.text()).includes('Private image before revocation.png'));
        assert.deepEqual(await control({op: 'state'}), before);
    });

    for (const identical of [false, true]) test(identical
        ? 'two MariaDB HTTP workers reuse identical uploads when only one storage slot remains'
        : 'two real HTTP workers serialize the last image-storage slot', {timeout: 30000}, async t => {
        const {context, control, origin, ready, csrf, upload} = await environment(t);
        assert.equal(ready.database, 'mysql'); assert.ok(ready.secondaryOrigin);
        await control({op: 'seed', service: 10}); await control({op: 'near-quota'});
        const colleague = await browser.newContext(); t.after(() => colleague.close());
        const loginPage = await colleague.request.get(ready.secondaryOrigin + '/login');
        const token = (await loginPage.text()).match(/name="_csrf" value="([a-f0-9]+)"/)[1];
        assert.equal((await colleague.request.post(ready.secondaryOrigin + '/login', {form: {_csrf: token, email: 'media-colleague@example.test', password: 'media-fixture-password'}, maxRedirects: 0})).status(), 302);
        const otherMedia = await colleague.request.get(ready.secondaryOrigin + '/services/10/media');
        const otherToken = (await otherMedia.text()).match(/name="_csrf" value="([a-f0-9]+)"/)[1];
        const ownerToken = await csrf(); const before = await control({op: 'state'});
        const results = await Promise.all([upload({token: ownerToken}), colleague.request.post(ready.secondaryOrigin + '/services/10/media', {
            multipart: {_csrf: otherToken, alt_text: identical ? 'A garden in spring.' : 'Concurrent image',
            asset: {name: identical ? 'Garden.png' : 'Concurrent.png', mimeType: 'image/png', buffer: png}}, maxRedirects: 0,
        })]);
        assert.deepEqual(results.map(result => result.status()).sort(), identical ? [303, 303] : [303, 422]);
        const after = await control({op: 'state'});
        assert.equal(after.assets.length, before.assets.length + 1); assert.equal(after.files.length, before.files.length + 1);
        assert.equal(after.audits, before.audits + 1); assert.equal(after.events, before.events + 1);
        assert.equal(after.jobs, before.jobs); assert.deepEqual(after.published, before.published);
    });
}


for (const width of [390, 1440]) {
    test(`enhanced Builder accepts a newly uploaded image while keeping page edits at ${width}px`, {timeout: 35000}, async t => {
        const {page, context, control, origin} = await environment(t, {viewport: {width, height: 950}});
        const editor = origin + '/services/10/builder/pages/1';
        const before = await control({op: 'state'});
        await page.goto(editor);
        await page.locator('#builder-editor-form input[name="title"]').fill('Keep my page title');
        const studio = page.locator('#block-studio'); await studio.waitFor({state: 'visible'});
        const imageControls = studio.locator('.studio-media-controls').first();
        await imageControls.locator('summary').press('Enter');
        const [picker] = await Promise.all([context.waitForEvent('page'), imageControls.getByRole('link', {name: 'Choose or upload an image (new tab)', exact: true}).press('Enter')]);
        await picker.waitForLoadState();
        await picker.getByLabel('Image file', {exact: true}).setInputFiles({name: 'New page photo.png', mimeType: 'image/png', buffer: png});
        await picker.getByLabel('Image description (optional)', {exact: true}).fill('An authored page image description.');
        await picker.getByRole('button', {name: 'Upload image', exact: true}).press('Enter');
        await picker.getByRole('heading', {name: 'New page photo.png', exact: true}).waitFor();
        const asset = (await control({op: 'state'})).assets[0];
        await picker.getByRole('button', {name: /^Choose this image/}).press('Enter');
        await picker.getByRole('status').filter({hasText: 'Image selected.'}).waitFor();
        assert.equal(await page.locator('#builder-editor-form input[name="title"]').inputValue(), 'Keep my page title');
        const stack = JSON.parse(await studio.locator('[data-stack-input]').inputValue());
        assert.ok(stack.some(block => block.image_url === asset.public_path && block.image_alt === 'An authored page image description.'));
        const chosen = await control({op: 'state'});
        assert.equal(chosen.revisions, before.revisions); assert.equal(chosen.jobs, before.jobs); assert.deepEqual(chosen.published, before.published);
        const saved = page.waitForResponse(r => r.url() === editor && r.request().method() === 'GET');
        await page.locator('#builder-save-button').press('Enter'); await saved;
        assert.equal(await page.locator('#builder-editor-form input[name="title"]').inputValue(), 'Keep my page title');
        assert.ok(JSON.parse(await studio.locator('[data-stack-input]').inputValue()).some(block => block.image_url === asset.public_path));
        const after = await control({op: 'state'});
        assert.equal(after.revisions, before.revisions + 1); assert.equal(after.assets.length, 1); assert.equal(after.jobs, before.jobs);
        assert.deepEqual(after.published, before.published);
        const preview = await context.request.get(editor + '/preview'); assert.equal(preview.status(), 200);
        const html = await preview.text();
        assert.ok(html.includes(asset.public_path)); assert.ok(html.includes('alt="An authored page image description."'));
        await fits(page); await fits(picker);
    });
}

test('a Builder gallery keeps image order and avoids duplicates across repeated Media choices', {timeout: 35000}, async t => {
    const {page, context, control, origin} = await environment(t);
    const first = await control({op: 'seed', service: 10, name: 'First gallery image.png'});
    const third = await control({op: 'seed', service: 10, name: 'Extra gallery image.png'});
    const editor = origin + '/services/10/builder/pages/1';
    const before = await control({op: 'state'});
    await page.goto(editor);
    await page.locator('#builder-editor-form input[name="title"]').fill('Keep this gallery title');
    const studio = page.locator('#block-studio'); await studio.waitFor({state: 'visible'});
    await studio.locator('[data-open-palette]').first().press('Enter');
    await studio.getByRole('button', {name: /^Photo grid/}).press('Enter');
    const gallery = studio.locator('.studio-card').filter({has: page.getByRole('heading', {name: /\. Gallery$/})}).last();
    const controls = gallery.locator('.studio-media-controls');
    await controls.locator('summary').press('Enter');
    const urls = controls.getByLabel('Image URLs, one per line (up to 12)', {exact: true});
    await urls.fill(first.public_path);
    const stackInput = studio.locator('[data-stack-input]');
    const form = page.locator('#builder-editor-form');
    await form.evaluate(el => {
        el.dataset.galleryChanges = '0';
        el.addEventListener('builder:block-change', () => el.dataset.galleryChanges = String(Number(el.dataset.galleryChanges) + 1));
    });
    const browse = controls.getByRole('link', {name: 'Choose or upload an image (new tab)', exact: true});
    const [picker] = await Promise.all([context.waitForEvent('page'), browse.press('Enter')]);
    await picker.waitForLoadState();
    await picker.getByText('Add an image', {exact: true}).press('Enter');
    await picker.getByLabel('Image file', {exact: true}).setInputFiles({name: 'Second gallery image.png', mimeType: 'image/png', buffer: png});
    await picker.getByRole('button', {name: 'Upload image', exact: true}).press('Enter');
    await picker.getByRole('heading', {name: 'Second gallery image.png', exact: true}).waitFor();
    const second = (await control({op: 'state'})).assets.find(asset => asset.original_name === 'Second gallery image.png');
    await picker.getByRole('button', {name: /^Choose this image.*Second gallery image/}).press('Enter');
    await picker.getByRole('status').filter({hasText: 'Image selected.'}).waitFor();
    assert.equal(await form.getAttribute('data-gallery-changes'), '1');
    assert.equal(await urls.evaluate(node => node === document.activeElement), true);
    const afterFirstChoice = await stackInput.inputValue();
    const [again] = await Promise.all([context.waitForEvent('page'), browse.press('Enter')]);
    await again.waitForLoadState();
    const duplicate = again.getByRole('button', {name: /^Choose this image.*Second gallery image/});
    await duplicate.press('Enter');
    await again.getByRole('status').filter({hasText: 'This image is already in the gallery.'}).waitFor();
    assert.equal(await duplicate.evaluate(node => node === document.activeElement), true);
    assert.equal(await stackInput.inputValue(), afterFirstChoice);
    assert.equal(await form.getAttribute('data-gallery-changes'), '1');
    const extra = again.getByRole('button', {name: /^Choose this image.*Extra gallery image/});
    await extra.press('Enter'); // Retrying within the same popup session still works.
    await again.getByRole('status').filter({hasText: 'Image selected.'}).waitFor();
    assert.deepEqual(JSON.parse(await stackInput.inputValue()).at(-1).items, [first.public_path, second.public_path, third.public_path]);
    assert.equal(await form.getAttribute('data-gallery-changes'), '2');
    assert.equal(await urls.evaluate(node => node === document.activeElement), true);
    const full = [first.public_path, second.public_path, ...Array.from({length: 10}, (_, i) => '/uploads/service-10/fixture-' + i + '.png')];
    await urls.fill(full.join('\n'));
    const beforeRejection = await stackInput.inputValue();
    const changesBeforeRejection = await form.getAttribute('data-gallery-changes');
    const [capacity] = await Promise.all([context.waitForEvent('page'), browse.press('Enter')]);
    await capacity.waitForLoadState();
    const capacityChoice = capacity.getByRole('button', {name: /^Choose this image.*Extra gallery image/});
    await capacityChoice.press('Enter');
    await capacity.getByRole('status').filter({hasText: 'This gallery already has 12 images.'}).waitFor();
    assert.equal(await capacityChoice.evaluate(node => node === document.activeElement), true);
    assert.equal(await stackInput.inputValue(), beforeRejection);
    assert.equal(await form.getAttribute('data-gallery-changes'), changesBeforeRejection);
    await urls.fill([first.public_path, second.public_path].join('\n'));
    const stack = () => stackInput.inputValue().then(JSON.parse);
    assert.deepEqual((await stack()).filter(block => block.type === 'gallery').at(-1).items, [first.public_path, second.public_path]);
    const chosen = await control({op: 'state'});
    assert.equal(chosen.revisions, before.revisions); assert.equal(chosen.jobs, before.jobs); assert.deepEqual(chosen.published, before.published);
    const saved = page.waitForResponse(r => r.url() === editor && r.request().method() === 'GET');
    await page.locator('#builder-save-button').press('Enter'); await saved;
    assert.equal(await page.locator('#builder-editor-form input[name="title"]').inputValue(), 'Keep this gallery title');
    assert.deepEqual((await stack()).filter(block => block.type === 'gallery').at(-1).items, [first.public_path, second.public_path]);
    const after = await control({op: 'state'});
    assert.equal(after.revisions, before.revisions + 1); assert.equal(after.jobs, before.jobs); assert.deepEqual(after.published, before.published);
    await fits(page); await fits(again);
});

test('unavailable authentication storage still returns a safe usable 503 page', {timeout: 30000}, async t => {
    const {page, context, control, origin} = await environment(t);
    await control({op: 'seed', service: 10, name: 'Private filename must stay hidden.png'});
    await control({op: 'auth-storage-fault'});
    const result = await context.request.get(origin + '/services/10/media');
    assert.equal(result.status(), 503);
    const html = await result.text();
    assert.ok(!/SQLSTATE|sitecritter-social-links-|Uncaught|Private filename/.test(html));
    assert.equal((await page.goto(origin + '/services/10/media')).status(), 503);
    await page.getByRole('heading', {name: 'Media unavailable', exact: true}).waitFor();
    assert.equal(await page.getByRole('main').count(), 1);
    assert.ok((await page.getByRole('link', {name: 'Back to my websites', exact: true}).boundingBox()).height >= 44);
    await fits(page);
});

test('private library and previews reauthorize after logout and restored history', {timeout: 30000}, async t => {
    const {page, context, control, origin, csrf} = await environment(t);
    const image = await control({op: 'seed', service: 10, name: 'Private media before logout.png'});
    await page.goto(origin + '/services/10/media');
    await page.getByRole('heading', {name: 'Private media before logout.png', exact: true}).waitFor();
    const token = await csrf();
    assert.equal((await context.request.post(origin + '/logout', {form: {_csrf: token}, maxRedirects: 0})).status(), 302);
    const preview = await context.request.get(origin + '/services/10/media/' + image.id + '/image', {maxRedirects: 0});
    assert.equal(preview.status(), 302); assert.equal(preview.headers().location, '/login');
    await page.goto(origin + '/login'); await page.goBack();
    await page.getByRole('heading', {name: /Sign in/i}).waitFor();
    assert.equal(await page.getByRole('heading', {name: 'Private media before logout.png', exact: true}).count(), 0);
});

test('Media copies only the chosen displayed address by keyboard and waits for clipboard acknowledgement', {timeout:30000}, async t => {
    const {page,context,control,origin}=await environment(t);
    await control({op:'seed',service:10,name:'Chosen.png'});
    await control({op:'seed',service:10,name:'Other.png'});
    const before=await control({op:'state'});
    await context.addInitScript(() => {
        window.copyCalls=[];
        Object.defineProperty(navigator,'clipboard',{value:{writeText: value => {
            window.copyCalls.push(value);
            return new Promise(resolve=>window.finishCopy=resolve);
        }}});
    });
    let posts=0;page.on('request',r=>{if(r.method()==='POST')posts++;});
    await page.setViewportSize({width:390,height:950});
    await page.goto(origin+'/services/10/media');
    const card=page.locator('.media-card').filter({has:page.getByRole('heading',{name:'Chosen.png',exact:true})});
    await card.getByText('Image address',{exact:true}).click();
    const copy=card.getByRole('button',{name:/^Copy image address/});
    const input=card.getByRole('textbox',{name:'Image address for Chosen.png',exact:true});
    const value=await input.inputValue();
    assert.equal(await page.evaluate(()=>window.copyCalls.length),0);
    await page.keyboard.press('Tab');await copy.focus();
    assert.equal(await copy.evaluate(el=>getComputedStyle(el).outlineStyle),'solid');
    assert.ok((await copy.boundingBox()).height>=44);
    await copy.press('Enter');
    await card.getByRole('status').filter({hasText:'Copying image address...'}).waitFor();
    assert.equal(await copy.isDisabled(),true);
    assert.equal(await copy.evaluate(el=>el===document.activeElement),true);
    await copy.evaluate(el=>el.click());
    assert.deepEqual(await page.evaluate(()=>window.copyCalls),[value]);
    assert.equal(await card.getByRole('status').innerText(),'Copying image address...');
    await page.evaluate(()=>window.finishCopy());
    await card.getByRole('status').filter({hasText:'Image address copied. Your drafts have not changed.'}).waitFor();
    assert.equal(await copy.isEnabled(),true);
    assert.equal(await copy.evaluate(el=>el===document.activeElement),true);
    assert.deepEqual(await page.locator('.media-card').filter({has:page.getByRole('heading',{name:'Other.png',exact:true})}).locator('[data-media-copy-status]').allTextContents(),['']);
    assert.equal(posts,0);assert.deepEqual(await control({op:'state'}),before);await fits(page);
});

test('Media address copying cannot overlap different visible images or steal focus after a disclosure closes',{timeout:30000},async t=>{
    const {page,context,control,origin}=await environment(t);
    await control({op:'seed',service:10,name:'First.png'});
    await control({op:'seed',service:10,name:'Second.png'});
    const before=await control({op:'state'});
    await context.addInitScript(()=>{
        Object.defineProperty(navigator,'clipboard',{configurable:true,value:{
            writeText:value=>new Promise((resolve,reject)=>(window.addressCopies??=[]).push({value,resolve,reject}))
        }});
    });
    let posts=0;page.on('request',r=>{if(r.method()==='POST')posts++;});
    await page.setViewportSize({width:320,height:950});
    await page.goto(origin+'/services/10/media');
    const first=page.locator('.media-card').filter({has:page.getByRole('heading',{name:'First.png',exact:true})});
    const second=page.locator('.media-card').filter({has:page.getByRole('heading',{name:'Second.png',exact:true})});
    await first.getByText('Image address',{exact:true}).press('Enter');
    await second.getByText('Image address',{exact:true}).press('Enter');
    const firstCopy=first.getByRole('button',{name:/^Copy image address/});
    const secondCopy=second.getByRole('button',{name:/^Copy image address/});
    const firstValue=await first.getByRole('textbox',{name:'Image address for First.png'}).inputValue();
    const secondValue=await second.getByRole('textbox',{name:'Image address for Second.png'}).inputValue();
    assert.notEqual(firstValue,secondValue);
    await firstCopy.press('Enter');
    await page.waitForFunction(()=>window.addressCopies?.length===1);
    await secondCopy.press('Enter');
    assert.equal(await page.evaluate(()=>window.addressCopies.length),1);
    assert.match(await second.locator('[data-media-copy-status]').innerText(),/Copy not started/);
    await page.evaluate(()=>window.addressCopies[0].resolve());
    await first.locator('[data-media-copy-status]').filter({hasText:'Image address copied.'}).waitFor();
    assert.equal(await page.evaluate(()=>window.addressCopies[0].value),firstValue);
    assert.equal(await secondCopy.evaluate(el=>el===document.activeElement),true);
    await secondCopy.press('Enter');
    await page.waitForFunction(()=>window.addressCopies?.length===2);
    assert.equal(await first.locator('[data-media-copy-status]').innerText(),'');
    assert.equal(await page.evaluate(()=>window.addressCopies[1].value),secondValue);
    const summary=second.getByText('Image address',{exact:true});
    await summary.press('Enter');
    await page.evaluate(()=>window.addressCopies[1].reject(new DOMException('denied','NotAllowedError')));
    assert.equal(await summary.evaluate(el=>el===document.activeElement),true);
    await summary.press('Enter');
    assert.match(await second.locator('[data-media-copy-status]').innerText(),/Select the address above/);
    assert.equal(await secondCopy.isEnabled(),true);
    assert.equal(posts,0);assert.deepEqual(await control({op:'state'}),before);await fits(page);
});

test('Media selects the exact address for manual copying after clipboard denial and allows retry', {timeout:30000}, async t => {
    const {page,context,control,origin}=await environment(t);
    await control({op:'seed',service:10,name:'Retry.png'});
    await context.addInitScript(() => {
        window.copyAllowed=false;
        Object.defineProperty(navigator,'clipboard',{value:{writeText:async value=>{
            if(!window.copyAllowed)throw new DOMException('Denied','NotAllowedError');
            window.copiedAddress=value;
        }}});
    });
    await page.emulateMedia({colorScheme:'dark'});
    await page.goto(origin+'/services/10/media');
    await page.getByText('Image address',{exact:true}).click();
    const copy=page.getByRole('button',{name:/^Copy image address/});
    const input=page.getByRole('textbox',{name:'Image address for Retry.png',exact:true});
    await copy.click();
    await page.locator('[data-media-copy-status]').filter({hasText:'Could not copy automatically.'}).waitFor();
    assert.deepEqual(await input.evaluate(el=>({focused:el===document.activeElement,start:el.selectionStart,end:el.selectionEnd,length:el.value.length})),
        {focused:true,start:0,end:(await input.inputValue()).length,length:(await input.inputValue()).length});
    assert.equal(await copy.isEnabled(),true);
    await page.evaluate(()=>window.copyAllowed=true);
    await copy.click();
    await page.locator('[data-media-copy-status]').filter({hasText:'Image address copied.'}).waitFor();
    assert.equal(await page.evaluate(()=>window.copiedAddress),await input.inputValue());
    await page.evaluate(()=>navigator.clipboard.writeText=()=>new Promise((resolve,reject)=>window.rejectCopy=reject));
    await copy.click();
    await page.locator('[data-media-copy-status]').filter({hasText:'Copying image address...'}).waitFor();
    await page.getByText('Add an image',{exact:true}).click();
    const description=page.getByLabel('Image description (optional)',{exact:true});
    await description.fill('Keep my newer upload description');
    await page.evaluate(()=>window.rejectCopy(new DOMException('Denied','NotAllowedError')));
    await page.locator('[data-media-copy-status]').filter({hasText:'Select the address above'}).waitFor();
    assert.equal(await description.evaluate(el=>el===document.activeElement),true);
    assert.equal(await description.inputValue(),'Keep my newer upload description');

    await fits(page);
});

for(const javascript of [false,true])test('Media keeps manual image addresses with '+(javascript?'no clipboard API':'JavaScript disabled'),{timeout:30000},async t=>{
    const {page,context,control,origin}=await environment(t,{javaScriptEnabled:javascript});
    await control({op:'seed',service:10,name:'Manual.png'});
    if(javascript)await context.addInitScript(()=>Object.defineProperty(navigator,'clipboard',{value:undefined}));
    const before=await control({op:'state'});
    await page.goto(origin+'/services/10/media');
    await page.getByText('Image address',{exact:true}).click();
    assert.equal(await page.getByRole('button',{name:/^Copy image address/}).count(),0);
    const input=page.getByRole('textbox',{name:'Image address for Manual.png',exact:true});
    await input.focus();await input.press('Control+A');
    assert.equal(await input.getAttribute('readonly'),'');
    assert.equal(await input.evaluate(el=>el.value.slice(el.selectionStart,el.selectionEnd)),await input.inputValue());
    assert.ok((await input.inputValue()).startsWith('/uploads/service-10/'));
    assert.deepEqual(await control({op:'state'}),before);
});


test('owners can download exact managed image bytes safely by keyboard without changing inline previews', {timeout: 35000}, async t => {
    const {page, context, control, origin, upload, login} = await environment(t, {
        javaScriptEnabled: false, acceptDownloads: true, viewport: {width: 320, height: 760},
    });
    const name = 'Cafés 2026.html';
    assert.equal((await upload({name, mimeType: 'text/html'})).status(), 303);
    const before = await control({op: 'state'});
    const asset = before.assets[0];
    const path = '/services/10/media/' + asset.id + '/image';
    const downloadPath = path + '?download=1';
    const preview = await context.request.get(origin + path);
    assert.equal(preview.status(), 200);
    assert.equal(preview.headers()['content-disposition'], undefined);
    assert.deepEqual(await preview.body(), png);

    const attachment = await context.request.get(origin + downloadPath);
    assert.equal(attachment.status(), 200);
    assert.equal(attachment.headers()['content-type'], 'image/png');
    assert.match(attachment.headers()['cache-control'], /private, no-store/);
    assert.equal(attachment.headers()['x-content-type-options'], 'nosniff');
    assert.equal(attachment.headers()['cross-origin-resource-policy'], 'same-origin');
    assert.equal(attachment.headers()['content-security-policy'], "default-src 'none'; sandbox");
    assert.equal(attachment.headers()['content-disposition'],
        "attachment; filename=\"site-image.png\"; filename*=UTF-8''Site%20image%20-%20Caf%C3%A9s%202026.png");
    assert.deepEqual(await attachment.body(), png);

    await page.goto(origin + '/services/10/media');
    const link = page.getByRole('link', {name: 'Download image: ' + name, exact: true});
    await link.focus();
    assert.equal(await link.evaluate(element => document.activeElement === element), true);
    assert.equal(await link.getAttribute('href'), downloadPath);
    const [file] = await Promise.all([page.waitForEvent('download'), link.press('Enter')]);
    assert.equal(file.suggestedFilename(), 'Site image - Cafés 2026.png');
    assert.deepEqual(readFileSync(await file.path()), png);
    await fits(page);
    assert.deepEqual(await control({op: 'state'}), before);

    await page.goto(origin + '/services/10/media?pick=1');
    assert.equal(await page.getByRole('link', {name: /Download image/}).count(), 0);
    await control({op: 'remove-image', id: asset.id});
    await page.goto(origin + '/services/10/media');
    assert.equal(await page.getByRole('link', {name: /Download image/}).count(), 0);
    const unavailable = await context.request.get(origin + downloadPath);
    assert.equal(unavailable.status(), 404);
    assert.equal(unavailable.headers()['content-disposition'], undefined);

    await login('other-media-owner@example.test');
    for (const service of [10, 12]) {
        const denied = await context.request.get(origin + '/services/' + service + '/media/' + asset.id + '/image?download=1');
        assert.equal(denied.status(), 404);
        assert.equal(denied.headers()['content-disposition'], undefined);
    }
    await context.clearCookies();
    const unauthenticated = await context.request.get(origin + downloadPath, {maxRedirects: 0});
    assert.equal(unauthenticated.status(), 302);
    assert.match(unauthenticated.headers().location, /^\/login/);
    assert.equal(unauthenticated.headers()['content-disposition'], undefined);
});

test('an owner finds exact saved Builder image uses on a phone without broadening ownership or changing any drafts',{timeout:30000},async t=>{
    const {page,context,control,origin}=await environment(t,{javaScriptEnabled:false,colorScheme:'dark',viewport:{width:320,height:950}});
    const shared=await control({op:'seed',service:10,name:'Shared trail photo.png'});
    const unused=await control({op:'seed',service:10,name:'Unplaced trail photo.png'});
    const other=await control({op:'seed',service:11,name:'Other website photo.png'});
    const foreign=await control({op:'seed',service:12,name:'Foreign library photo.png'});
    await control({op:'seed-builder-placements',id:shared.id});
    const initial=await control({op:'state'});
    const base=origin+'/services/10/media';
    const response=await page.goto(base+'?q=trail');
    assert.equal(response.status(),200);
    const unusedLink=page.getByRole('link',{name:'Saved Builder uses: Unplaced trail photo.png'});
    assert.ok((await unusedLink.boundingBox()).height>=44);
    await unusedLink.press('Enter');
    await page.getByRole('region',{name:'Saved Builder uses: Unplaced trail photo.png'}).getByText('No uses found in current saved Builder pages.',{exact:true}).waitFor();
    await page.getByRole('link',{name:'Close saved Builder uses',exact:true}).press('Enter');
    assert.equal(new URL(page.url()).searchParams.get('q'),'trail');
    assert.equal(new URL(page.url()).searchParams.has('used_in_builder'),false);
    assert.deepEqual(await control({op:'state'}),initial);
    await control({op:'seed-builder-placements',id:shared.id,protect_contact:true});
    const protectedState=await control({op:'state'});
    await page.getByRole('link',{name:'Saved Builder uses: Shared trail photo.png',exact:true}).press('Enter');
    const report=page.getByRole('region',{name:'Saved Builder uses: Shared trail photo.png'});
    await report.waitFor();
    const edit=report.getByRole('link',{name:'Edit Home',exact:true});
    assert.match(await edit.getAttribute('href'),/^\/services\/10\/builder\/pages\/\d+$/);
    assert.ok((await edit.boundingBox()).height>=44);
    assert.match(await report.innerText(),/2 uses/);
    assert.equal(await report.getByText('Block 1: Hero · 1 use',{exact:true}).count(),1);
    assert.equal(await report.getByText('Block 2: Gallery · 1 use · Draft only',{exact:true}).count(),1);
    assert.equal(await report.getByText(/Block 3:/).count(),0,'A text mention is not an image placement');
    assert.match(await report.innerText(),/Some saved pages could not be checked/);
    assert.doesNotMatch(await report.innerText(),/Secret schedule fixture|secret-schedule-fixture|Synthetic members only/i);
    await fits(page);
    for(const asset of [other,foreign]) {
        const denied=await context.request.get(base+'?used_in_builder='+asset.id);
        assert.equal(denied.status(),404);
        assert.doesNotMatch(await denied.text(),/Other website photo|Foreign library photo|Saved Builder uses/);
    }
    const uncertain=await page.goto(base+'?used_in_builder='+unused.id);
    assert.equal(uncertain.status(),200);
    assert.match(uncertain.headers()['cache-control'],/private, no-store/);
    assert.equal(uncertain.headers()['referrer-policy'],'no-referrer');
    await page.getByText('No uses could be verified in the pages checked. Other saved pages might still use this image.',{exact:true}).waitFor();
    assert.deepEqual(await control({op:'state'}),protectedState);
});
