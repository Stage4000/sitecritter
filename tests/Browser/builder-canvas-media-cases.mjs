import assert from 'node:assert/strict';
import {registerImageInspection} from './builder-canvas-inspect-cases.mjs';

export function registerCanvasMediaCases({test, open, origin, publicOrigin, base}) {
    const endpoint = origin + '/services/10/media/picker';
    const studio = '/assets/builder-demos/studio-hero.webp';
    const cabin = '/assets/builder-demos/stay-hero.webp';
    const desk = '/assets/builder-demos/advisory-detail.webp';
    const sample = '/uploads/service-10/sample.png';
    const hero = {type: 'hero', heading: 'Among the trees', image_url: studio, image_alt: 'Studio', image_focus: [39, 64]};
    const asset = {id: 1, original_name: 'Synthetic sample.png', alt_text: 'Private library metadata', public_path: sample};
    const button = (parent, name) => parent.getByRole('button', {name, exact: true});
    const uploadFile = async (call, picker) => {
        const {bytes} = await call({photo: true});
        await picker.locator('input[type="file"]').setInputFiles({name: asset.original_name, mimeType: 'image/png', buffer: bytes});
        await picker.getByLabel('Library description (optional)').fill(asset.alt_text);
        return bytes;
    };
    async function setup(t, blocks = [hero], width = 1440) {
        const ctx = await open(t, blocks, width);
        const {editor, command} = ctx;
        const picker = editor.locator('.visual-media[open]');
        const search = picker.getByRole('searchbox', {name: 'Find images'});
        const browse = async (entry = 'Replace image', upload = false) => {
            await command(entry);
            await command(upload ? 'Upload' : 'Browse images');
            await picker.waitFor();
        };
        return {...ctx, picker, search, browse, choose: name => button(picker, name).press('Enter')};
    }

    registerImageInspection({test, setup, button, asset, endpoint, studio, cabin, hero, desk});

    test('Canvas image library keeps browsing separate from placement, undo and checked publication', async t => {
        const {page, frame, stack, ready, writes, command, browse, choose, picker, search} = await setup(t);
        const original = await stack();
        const toolStyles = [];
        page.on('request', request => {
            const path = new URL(request.url()).pathname;
            if (['/assets/media-photo-queue.css', '/assets/builder-canvas-inspect.css'].includes(path)) toolStyles.push(path);
        });
        await browse();
        await page.waitForFunction(() => {
            const styles = document.querySelectorAll('.visual-media[open] link[rel="stylesheet"]');
            return styles.length === 2 && [...styles].every(link => link.sheet);
        });
        assert.deepEqual(toolStyles.sort(), ['/assets/builder-canvas-inspect.css', '/assets/media-photo-queue.css']);
        await search.fill('metadata');
        await search.press('ArrowDown');
        await button(picker, asset.original_name).waitFor();
        assert.ok(await button(picker, asset.original_name).evaluate(el => el === document.activeElement));
        await page.keyboard.press('Enter');
        const alt = picker.getByLabel('Description on this page');
        assert.equal(await alt.inputValue(), asset.alt_text);
        await page.keyboard.press('Control+s');
        await page.keyboard.press('Control+z');
        await choose('Cancel');
        assert.ok(await button(page, 'Browse images').evaluate(el => el === document.activeElement));
        assert.deepEqual(await stack(), original);
        assert.deepEqual(writes(), []);

        await command('Browse images');
        await choose('Illustrations');
        assert.equal(await button(picker, 'Design studio').getAttribute('aria-disabled'), 'true');
        await search.fill('forest cabin');
        await search.press('Enter');
        await button(picker, 'Forest cabin').waitFor();
        await page.keyboard.press('p');
        const viewer = picker.getByRole('dialog', {name:'Forest cabin'});
        // Preview selection is disabled until the image loads; Space must reach it,
        // not the preview's initially focused Close button.
        const select = button(viewer, 'Select image').and(viewer.locator('button:enabled'));
        await select.waitFor();
        await select.focus();
        assert.ok(await select.evaluate(el => el === document.activeElement));
        await page.keyboard.press('Space');
        assert.equal(await viewer.count(), 0);
        assert.deepEqual(await stack(), original);
        assert.deepEqual(writes(), []);
        assert.match(await alt.inputValue(), /^Illustrated timber cabin/);
        const description = 'A cabin facing the forest';
        await alt.fill(description);
        await choose('Use image');
        await ready();
        assert.equal(await picker.count(), 0);
        assert.equal((await stack())[0].image_focus, undefined);
        assert.equal((await stack())[0].image_url, cabin);
        assert.equal(await frame.getByAltText(description).count(), 1);
        await command('Undo block change');
        await ready();
        assert.deepEqual(await stack(), original);
        await command('Redo block change');
        await ready();
        assert.equal((await stack())[0].image_alt, description);
        assert.deepEqual(writes(), []);
        await page.locator('[data-canvas-save]').click();
        await page.locator('[data-canvas-save-state][data-state=saved]').waitFor();
        await page.reload();
        await ready();
        assert.equal((await stack())[0].image_url, cabin);
        assert.equal(writes().length, 1);
        await page.goto(origin + base + '/releases');
        await page.getByRole('checkbox', {name: 'I approve selecting this reviewed release.'}).check();
        await button(page, 'Publish checked release').click();
        await page.getByRole('status').waitFor();
        await page.goto(publicOrigin + '/');
        const visitor = page.getByAltText(description);
        assert.match(await visitor.getAttribute('src'), /media\/[0-9a-f]{64}\.webp$/);
        assert.ok(await visitor.evaluate(async img => { await img.decode(); return img.naturalWidth > 0; }));
        assert.doesNotMatch(await page.content(), /Private library metadata|media\/picker|visual-media|inspect-window|builder-canvas-inspect|authoring-release-token/);
    });

    test('Canvas image library adds an ordered mix of site photos and illustrations as one gallery edit', async t => {
        const gallery = {type: 'gallery', heading: 'Rooms', items: [studio], photo_settings: [{caption: 'Original', focus: [35, 59]}]};
        const {page, editor, stack, ready, writes, command, browse, choose, picker, photo} = await setup(t, [gallery], 390);
        const before = await stack();
        await browse('Add photos');
        await choose(asset.original_name);
        await choose('Illustrations');
        await choose('Design studio');
        await choose('Planning desk');
        await choose('Forest cabin');
        await choose('Remove selection 2, Planning desk');
        await choose('Planning desk');
        assert.deepEqual(await stack(), before);
        await choose('Add 3 photos');
        await ready();
        assert.deepEqual((await stack())[0].items, [studio, sample, cabin, desk]);
        assert.deepEqual((await stack())[0].photo_settings, [...before[0].photo_settings, null, null, null]);
        assert.equal(await photo(2).getAttribute('aria-pressed'), 'true');
        await command('Undo block change');
        await ready();
        assert.deepEqual(await stack(), before);
        await command('Redo block change');
        await ready();
        await photo(1).press('Enter');
        await browse('Replace image 1');
        assert.equal(await button(picker, asset.original_name).getAttribute('aria-disabled'), 'true');
        await choose('Illustrations');
        await choose('Dining room');
        await choose('Replace photo');
        await ready();
        assert.deepEqual((await stack())[0].items, ['/assets/builder-demos/table-hero.webp', sample, cabin, desk]);
        assert.equal((await stack())[0].photo_settings, undefined);
        assert.equal(await photo(1).getAttribute('aria-pressed'), 'true');
        assert.ok(await editor.evaluate(el => el.scrollWidth <= el.clientWidth + 1));
        assert.equal(await page.locator('.visual-media').count(), 0);
        assert.deepEqual(writes(), []);
    });

    test('Canvas image library waits for the actual current photo rather than showing an incomplete preview', {timeout:30000}, async t=>{
        const {page,stack,writes,browse,picker,choose}=await setup(t,[hero],320);
        const before=await stack();
        await browse();
        await choose(asset.original_name);
        const preview=picker.locator('.media-preview img');
        const dimensions=picker.locator('[data-media-size]');
        await preview.waitFor({state:'visible'});
        await preview.evaluate(image=>image.decode());
        assert.equal(new URL(await preview.evaluate(image=>image.currentSrc)).pathname,sample);
        let arrived,release;
        const started=new Promise(resolve=>arrived=resolve);
        const hold=new Promise(resolve=>release=resolve);
        await page.route(url=>url.pathname===cabin,async route=>{arrived();await hold;await route.fallback();});
        try {
            await choose('Illustrations');
            await choose('Forest cabin');
            await started;
            assert.equal(await preview.getAttribute('src'),cabin);
            assert.equal(await preview.evaluate(image=>image.complete),false);
            assert.equal(await preview.isHidden(),true,'Do not show an incomplete or previous preview while the latest selection is loading.');
            assert.match(await dimensions.innerText(),/Loading preview/);
        }finally{release();}
        await preview.waitFor({state:'visible'});
        assert.ok(await preview.evaluate(image=>image.complete&&image.naturalWidth>0));
        assert.equal(new URL(await preview.evaluate(image=>image.currentSrc)).pathname,cabin);
        assert.match(await picker.locator('[data-media-name]').innerText(),/Forest cabin/);
        assert.match(await dimensions.innerText(),/px/);
        await choose('Cancel');
        assert.deepEqual(await stack(),before);
        assert.deepEqual(writes(),[]);
    });

    test('Canvas image library keeps a newer ready photo when an earlier preview fails, and recovers a current error', {timeout:30000}, async t=>{
        const {page,stack,writes,browse,picker,choose}=await setup(t,[hero],390);
        const before=await stack();
        await browse();
        const unavailable='/assets/builder-demos/table-hero.webp';
        // A tile and its preview may share the browser's decoded image or
        // pending HTTP request. Hold the actual first requests before the
        // grid exists, rather than expecting a second fetch after tile decode.
        const holdFailure=async path=>{
            let arrived,release,settled;
            const started=new Promise(resolve=>arrived=resolve);
            const hold=new Promise(resolve=>release=resolve);
            const finished=new Promise(resolve=>settled=resolve);
            await page.route(url=>url.pathname===path,async route=>{
                arrived();await hold;
                try {await route.fulfill({status:404,body:'Photo unavailable'});}
                catch { /* The browser may cancel the stale request. */ }
                finally {settled();}
            });
            return {started,release,finished};
        };
        const stale=await holdFailure(cabin);
        const current=await holdFailure(unavailable);
        const preview=picker.locator('.media-preview img');
        const dimensions=picker.locator('[data-media-size]');
        try{
            await choose('Illustrations');
            await choose('Forest cabin');
            await stale.started;
            assert.equal(await preview.getAttribute('src'),cabin);
            assert.equal(await preview.evaluate(image=>image.complete),false);
            assert.equal(await preview.isHidden(),true);
            await choose('Planning desk');
            await preview.waitFor({state:'visible'});
            assert.equal(new URL(await preview.evaluate(image=>image.currentSrc)).pathname,desk);
            stale.release();
            await stale.finished;
            assert.equal(await preview.isVisible(),true);
            assert.equal(new URL(await preview.evaluate(image=>image.currentSrc)).pathname,desk);
            assert.match(await dimensions.innerText(),/px/);
            await choose('Dining room');
            await current.started;
            assert.equal(await preview.getAttribute('src'),unavailable);
            assert.equal(await preview.isHidden(),true);
            current.release();
            await current.finished;
            await dimensions.filter({hasText:'Preview unavailable'}).waitFor();
            assert.equal(await preview.isHidden(),true);
            await choose('Planning desk');
            await preview.waitFor({state:'visible'});
            assert.equal(new URL(await preview.evaluate(image=>image.currentSrc)).pathname,desk);
        }finally{stale.release();current.release();}
        await choose('Cancel');
        assert.deepEqual(await stack(),before);
        assert.deepEqual(writes(),[]);
    });

    test('Gallery upload stops at a wrong-site receipt and retains only confirmed photos for explicit placement', async t => {
        const gallery = {type: 'gallery', heading: 'Workshops', items: [studio]};
        const {page, call, stack, ready, writes, browse, picker, choose} = await setup(t, [gallery], 390);
        const before = await stack();
        const {bytes} = await call({photo: true});
        const file = {name: asset.original_name, mimeType: 'image/png', buffer: bytes};
        const calls = [];
        await page.route(endpoint, route => {
            if (route.request().method() !== 'POST') return route.fallback();
            calls.push(route.request());
            if (calls.length === 1) return route.fulfill({json: {service: 10, asset, reused: true}});
            return route.fulfill({json: {service: 11, reused: false,
                asset: {...asset, public_path: '/uploads/service-11/foreign.png', original_name: 'Other tenant.png'}}});
        });
        await browse('Add photos', true);
        const input = picker.locator('input[type=file]');
        await input.setInputFiles(Array.from({length: 12}, () => file));
        assert.match(await picker.locator('.queue-notice').innerText(), /Only 11 photos/);
        assert.equal(await picker.locator('.queue-row').count(), 0);
        await input.setInputFiles([file, {...file, name: 'Second.png'}, {...file, name: 'Third.png'}]);
        assert.equal(await button(picker, 'Site images').isDisabled(), true);
        assert.equal(calls.length, 0);
        await choose('Upload 3 photos');
        await button(picker, 'Retry and continue').waitFor();
        assert.equal(calls.length, 2);
        assert.doesNotMatch(await picker.innerText(), /Other tenant/);
        const check = picker.getByRole('link', {name: /Check Media/});
        assert.equal(await check.getAttribute('href'), '/services/10/media');
        assert.equal(await check.getAttribute('target'), '_blank');
        assert.deepEqual(await stack(), before);
        await choose('Clear remaining');
        await button(picker, 'Add 1 photo').waitFor();
        assert.equal(await picker.locator('.gallery-choice').count(), 1);
        await choose('Add 1 photo');
        await ready();
        assert.deepEqual((await stack())[0].items, [studio, sample]);
        assert.deepEqual(writes(), []);
    });

    test('Gallery upload pauses after one request and duplicate receipts never add a second copy', async t => {
        const gallery = {type: 'gallery', heading: 'Workshops', items: [studio]};
        const {page, call, stack, writes, browse, picker, choose} = await setup(t, [gallery], 320);
        const before = await stack();
        const {bytes} = await call({photo: true});
        const file = {name: asset.original_name, mimeType: 'image/png', buffer: bytes};
        let finish;
        const gate = new Promise(resolve => { finish = resolve; });
        let sent = 0;
        await page.route(endpoint, async route => {
            if (route.request().method() !== 'POST') return route.fallback();
            if (++sent === 1) await gate;
            return route.fulfill({json: {service: 10, asset, reused: true}});
        });
        await browse('Add photos', true);
        await picker.locator('input[type=file]').setInputFiles([file, file]);
        const stop = button(picker, 'Stop after this photo');
        try {
            await choose('Upload 2 photos');
            await stop.waitFor();
            assert.equal(await stop.evaluate(el=>document.activeElement===el),true,'Keyboard upload hands focus to the actionable Stop control.');
            await picker.locator('.queue-row').last().scrollIntoViewIfNeeded();
            assert.ok(await stop.evaluate(el => {
                const bounds = el.getBoundingClientRect();
                return bounds.top >= 0 && document.elementFromPoint(bounds.x + 8, bounds.y + 8) === el;
            }));
            await page.keyboard.press('Enter');
            assert.equal(await stop.evaluate(el=>document.activeElement===el),true);
            assert.equal(await stop.getAttribute('aria-disabled'),'true');
            assert.equal(await stop.isDisabled(),true);
            await page.keyboard.press('Enter');
            assert.equal(sent,1);
        } finally {finish();}

        await picker.locator('.queue-notice').filter({hasText: 'Paused.'}).waitFor();
        assert.equal(sent, 1);
        assert.equal(await button(picker,'Upload 1 photo').evaluate(el=>document.activeElement===el),true);
        await choose('Upload 1 photo');
        await button(picker, 'Add 1 photo').waitFor();
        assert.equal(sent, 2);
        assert.equal(await picker.locator('.gallery-choice').count(), 1);
        await page.keyboard.press('Escape');
        await picker.waitFor({state: 'hidden'});
        assert.deepEqual(await stack(), before);
        assert.deepEqual(writes(), []);
    });

    test('Canvas image library sends just the picked file, description and CSRF, then waits for a placement decision', async t => {
        const cards = [{type: 'cards', heading: 'Visits', items: [
            {heading: 'Workshop', body: 'One afternoon.', image_url: cabin, image_alt: 'Keep me'},
            {heading: 'Studio', body: 'One evening.', image_url: studio, image_alt: 'Old description', image_focus: [71, 16]},
        ]}];
        const {call, page, editor, stack, ready, writes, frame, command, picker, choose} = await setup(t, cards);
        const original = await stack();
        const uploads = [];
        let finish;
        const held = new Promise(resolve => { finish = resolve; });
        await page.route(endpoint, async route => {
            const request = route.request();
            if (request.method() !== 'POST') return route.fallback();
            uploads.push(request);
            await held;
            return route.fulfill({json: {service: 10, asset, reused: true}});
        });
        await frame.locator('.builder-entry-image').nth(1).click();
        await command('Upload');
        const file = picker.locator('[type=file]');
        const submit = button(picker, 'Upload image');
        const notice = picker.locator('[data-media-message]');
        await file.setInputFiles({name: 'file.svg', mimeType: 'image/svg+xml', buffer: Buffer.from('<svg/>')});
        assert.match(await notice.textContent(), /WebP/);
        assert.ok(await submit.isDisabled());
        await file.setInputFiles({name: 'huge.jpg', mimeType: 'image/jpeg', buffer: Buffer.alloc(2097153)});
        assert.ok(await submit.isDisabled());
        const bytes = await uploadFile(call, picker);
        assert.ok(await picker.locator('.media-preview img').evaluate(async img => {
            await img.decode();
            return img.src.startsWith('blob:') && img.naturalWidth === 160
                && !img.nextElementSibling.getClientRects().length;
        }));
        assert.equal(uploads.length, 0);
        await choose('Upload image');
        await button(picker, 'Uploading…').waitFor();
        assert.ok(await button(picker, 'Upload').isDisabled());
        assert.deepEqual(await stack(), original);
        finish();
        await button(picker, 'Use image').waitFor();
        assert.equal(uploads.length, 1);
        const request = uploads[0], body = request.postDataBuffer();
        assert.equal(request.headers().accept, 'application/json');
        assert.match(request.headers()['content-type'], /^multipart\/form-data; boundary=/);
        assert.ok(body.includes(bytes));
        const parts = body.toString('latin1');
        assert.deepEqual([...parts.matchAll(/form-data; name="([^"]+)"/g)].map(m => m[1]), ['_csrf', 'asset', 'alt_text']);
        assert.match(parts, /authoring-release-token/);
        assert.match(parts, /Private library metadata/);
        assert.match(await notice.textContent(), /No extra storage/);
        assert.deepEqual(await stack(), original);
        await picker.getByLabel('Description on this page').fill('Two trees in a clearing');
        await choose('Use image');
        await ready();
        const updated = (await stack())[0].items;
        assert.deepEqual(updated[0], original[0].items[0]);
        assert.equal(updated[1].image_url, sample);
        assert.equal(updated[1].image_alt, 'Two trees in a clearing');
        assert.equal(updated[1].image_focus, undefined);
        await command('Undo block change');
        await ready();
        assert.deepEqual(await stack(), original);
        assert.equal(await editor.locator('.visual-media').count(), 0);
        assert.deepEqual(writes(), []);
    });

    test('Canvas image library rejects wrong-site uploads and ignores a late receipt after dismissal', async t => {
        const {page, stack, writes, call, browse, choose, command, picker} = await setup(t);
        const original = await stack();
        const foreign = '/uploads/service-100/secret.png';
        const received = [];
        let finish;
        const held = new Promise(resolve => { finish = resolve; });
        const responses = [
            {status: 422, json: {error: 'File is unreadable.'}},
            {json: {service: 10, asset: {...asset, public_path: foreign}, reused: false}},
            {status: 200, contentType: 'text/html', body: 'Sign in to see private state.'},
        ];
        await page.route(endpoint, async route => {
            if (route.request().method() !== 'POST') return route.fallback();
            received.push(route.request().method());
            if (responses.length) return route.fulfill(responses.shift());
            await held;
            return route.fulfill({json: {service: 10, asset, reused: true}});
        });
        await browse('Replace image', true);
        await uploadFile(call, picker);
        const message = picker.locator('[data-media-message]');
        for (const pattern of [/File is unreadable/, /not confirmed/, /not confirmed/]) {
            await choose('Upload image');
            await message.filter({hasText: pattern}).waitFor();
            assert.equal(await picker.getByLabel('Library description (optional)').inputValue(), asset.alt_text);
            assert.deepEqual(await stack(), original);
        }
        const uploading = page.waitForRequest(req => req.url() === endpoint && req.method() === 'POST');
        await choose('Upload image');
        await uploading;
        await page.keyboard.press('Escape');
        await command('Browse images');
        finish();
        await button(picker, asset.original_name).waitFor();
        assert.ok(await button(picker, 'Use image').isDisabled());
        await choose('Cancel');
        assert.equal(received.length, 4);
        assert.deepEqual(await stack(), original);
        assert.deepEqual(writes(), []);
    });

    test('Canvas image library pages by cursor, drops stale searches and refuses untrusted or unavailable results', async t => {
        const {page, stack, writes, browse, choose, picker, search} = await setup(t, [hero], 768);
        const original = await stack();
        const result = {...asset, available: true};
        let finish;
        const held = new Promise(resolve => { finish = resolve; });
        const queries = [];
        await page.route(endpoint + '**', async route => {
            const params = new URL(route.request().url()).searchParams;
            const q = params.get('q');
            queries.push(params.toString());
            if (q === 'first') await held;
            if (q === 'next' && params.has('before')) return route.fulfill({json: {service: 10, assets: [result], nextBefore: null}});
            const entry = {...result, id: 91, original_name: (q || 'Latest') + ' photo'};
            if (q === 'other') entry.public_path = 'https://untrusted.invalid/image.webp';
            if (q === 'absent') entry.available = false;
            await route.fulfill({json: {service: q === 'wrong' ? 99 : 10, assets: [entry], nextBefore: q === 'next' ? 91 : null}});
        });
        await browse();
        await button(picker, 'Latest photo').waitFor();
        const waiting = page.waitForRequest(endpoint + '?q=first');
        await search.fill('first');
        await waiting;
        await search.fill('next');
        await search.press('Enter');
        await button(picker, 'next photo').waitFor();
        finish();
        await page.keyboard.press('PageDown');
        await button(picker, asset.original_name).waitFor();
        assert.equal(queries.at(-1), 'q=next&before=91');
        await page.keyboard.press('PageUp');
        await button(picker, 'next photo').waitFor();
        assert.equal(queries.at(-1), 'q=next');
        for (const q of ['other', 'wrong', 'absent']) {
            await search.fill(q);
            await search.press('Enter');
            await button(picker, q === 'absent' ? 'Clear search' : 'Try again').waitFor();
            assert.equal(await picker.locator('.media-grid img, .inspect-open, .inspect-window').count(), 0);
        }
        await search.press('Escape');
        assert.equal(await search.inputValue(), '');
        await button(picker, 'Latest photo').waitFor();
        await choose('Cancel');
        assert.deepEqual(await stack(), original);
        assert.deepEqual(writes(), []);
    });

    test('Canvas image library stages file drops on the exact card, gallery photo or inspector without automatic uploads', async t => {
        const gallery = {type: 'gallery', heading: 'Places', items: [cabin, desk],
            photo_settings: [{caption: 'First'}, {caption: 'Second', focus: [71, 53]}]};
        const cards = {type: 'cards', heading: 'Tours', items: [
            {heading: 'Incomplete', body: ''}, {heading: 'Visit our studio', body: 'Take a walk.', image_url: studio},
        ]};
        const {frame, page, picker, stack, editor, command, choose, ready, writes, call} = await setup(t, [hero, cards, gallery]);
        const original = await stack();
        const {bytes} = await call({photo: true});
        const sent = [];
        await page.route(endpoint, async route => {
            if (route.request().method() !== 'POST') return route.fallback();
            sent.push(route.request().postDataBuffer().includes(bytes));
            return route.fulfill({json: {service: 10, asset, reused: true}});
        });
        const drop = target => target.evaluate((el, data) => {
            const view = el.ownerDocument.defaultView;
            const transfer = new view.DataTransfer();
            transfer.items.add(new view.File([Uint8Array.from(data)], 'Sunrise.png', {type: 'image/png'}));
            const dispatch = type => !el.dispatchEvent(new view.DragEvent(type, {dataTransfer: transfer, bubbles: true, cancelable: true}));
            const over = dispatch('dragover');
            const indicated = !!el.closest('[data-image-drop]');
            const dropped = dispatch('drop');
            return over && dropped && indicated && !el.closest('[data-image-drop]');
        }, Array.from(bytes));
        assert.ok(await drop(editor.locator('.photo-change')));
        await picker.getByText('Sunrise.png').waitFor();
        await choose('Cancel');
        assert.ok(await drop(frame.locator('.builder-entry-image')));
        assert.equal(await editor.locator('#visual-section').inputValue(), '1');
        assert.deepEqual(sent, []);
        await choose('Upload image');
        await choose('Use image');
        await ready();
        const after = await stack();
        assert.equal(after[1].items[1].image_url, sample);
        assert.deepEqual(after[1].items[0], original[1].items[0]);
        assert.deepEqual(after[0], original[0]);
        assert.ok(await drop(frame.locator('.gallery-card img').last()));
        assert.deepEqual(sent, [true]);
        await choose('Upload image');
        await choose('Replace photo');
        await ready();
        assert.deepEqual(sent, [true, true]);
        const changed = (await stack())[2];
        assert.deepEqual(changed.items, [cabin, sample]);
        assert.deepEqual(changed.photo_settings, [original[2].photo_settings[0], null]);
        await command('Undo block change');
        await ready();
        assert.deepEqual(await stack(), after);
        assert.deepEqual(writes(), []);
    });

    for (const moved of [false, true]) test('Gallery upload retains meaningful focus across pause and receipt, moved=' + moved, async t => {
        const {page, call, stack, writes, browse, picker, choose} = await setup(t, [{type:'gallery',heading:'Workshops',items:[studio]}], 320);
        const before = await stack(), {bytes} = await call({photo:true});
        const file = {name:asset.original_name,mimeType:'image/png',buffer:bytes};
        let first, second;
        const gates = [new Promise(resolve=>first=resolve),new Promise(resolve=>second=resolve)];
        t.after(()=>{first();second();});
        let sent=0;
        await page.route(endpoint,async route=>{
            if(route.request().method()!=='POST')return route.fallback();
            const i=sent++;assert.ok(i<gates.length);
            await gates[i];return route.fulfill({json:{service:10,asset,reused:true}});
        });
        await browse('Add photos',true);
        await picker.locator('input[type=file]').setInputFiles([file,file]);
        await choose('Upload 2 photos');
        const stop=button(picker,'Stop after this photo'),apply=picker.locator('[data-media-apply]');
        assert.ok(await stop.evaluate(el=>el===document.activeElement));
        assert.equal(await apply.isDisabled(),true);
        await page.keyboard.press('Enter');
        assert.ok(await stop.evaluate(el=>el===document.activeElement&&!el.disabled&&el.getAttribute('aria-disabled')==='true'));
        const pending=await picker.locator('.queue-notice').innerText();
        await page.keyboard.press('Enter');assert.equal(await picker.locator('.queue-notice').innerText(),pending);
        assert.equal(sent,1);
        const cancel=picker.locator('[data-media-cancel]');
        if(moved)await cancel.focus();
        first();await picker.locator('.queue-notice').filter({hasText:'Paused.'}).waitFor();
        assert.equal(sent,1);
        assert.ok(await (moved?cancel:apply).evaluate(el=>el===document.activeElement));
        await choose('Upload 1 photo');
        assert.ok(await stop.evaluate(el=>el===document.activeElement&&!el.disabled&&el.getAttribute('aria-disabled')===null));
        if(moved)await cancel.focus();
        second();await button(picker,'Add 1 photo').waitFor();
        assert.ok(await (moved?cancel:apply).evaluate(el=>el===document.activeElement));
        assert.equal(sent,2);assert.equal(await picker.locator('.gallery-choice').count(),1);
        await page.keyboard.press('Escape');await picker.waitFor({state:'hidden'});
        assert.deepEqual(await stack(),before);assert.deepEqual(writes(),[]);
    });
}
