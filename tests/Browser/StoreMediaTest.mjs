import assert from 'node:assert/strict';
import {test} from 'node:test';
import {mkdirSync} from 'node:fs';
import {resolve} from 'node:path';
import {environment, png, webp, fits} from './media-workspace-environment.mjs';

const products = '/services/10/store/products';
const fields = {name: 'A ceramic mug', sku: 'PHOTO-MUG', description: 'Keep this authored product description.', price: '12.00', available: '0', revision: '0', image_asset_id: '', image_alt_text: ''};
async function save(env, values = {}, path = products + '/new') {
    const form = await env.context.request.get(env.origin + path);
    assert.equal(form.status(), 200);
    const token = (await form.text()).match(/name="_csrf" value="([a-f0-9]+)"/)[1];
    return env.context.request.post(env.origin + path, {form: {...fields, _csrf: token, ...values}, maxRedirects: 0});
}
function stableContent(before, after) {
    for (const key of ['jobs', 'revisions', 'articles', 'article_revisions', 'published']) assert.deepEqual(after[key], before[key], key);
}

for (const width of [320, 390, 768, 1440]) for (const colorScheme of ['light', 'dark']) {
    test(`product Media choice keeps unsaved fields and saved preview uses the image at ${width}px (${colorScheme})`, {timeout: 40000}, async t => {
        const env = await environment(t, {viewport: {width, height: 950}, colorScheme});
        const {page, context, control, origin} = env;
        const before = await control({op: 'state'});
        await page.goto(origin + products + '/new');
        await page.getByLabel('Product name', {exact: true}).fill(fields.name);
        await page.getByLabel('SKU', {exact: true}).fill(fields.sku);
        await page.getByLabel('Description (optional)', {exact: true}).fill(fields.description);
        await page.getByLabel('Price in USD', {exact: true}).fill(fields.price);
        await page.getByText('Product photo (optional)', {exact: true}).press('Enter');
        const [picker] = await Promise.all([context.waitForEvent('page'), page.getByRole('link', {name: 'Choose or upload a photo (new tab)', exact: true}).press('Enter')]);
        await picker.waitForLoadState();
        await picker.getByLabel('Image file', {exact: true}).setInputFiles({name: 'New product photo.webp', mimeType: 'image/webp', buffer: webp});
        await picker.getByLabel('Image description (optional)', {exact: true}).fill('A ceramic mug on a wooden table.');
        await picker.getByRole('button', {name: 'Upload image', exact: true}).press('Enter');
        await picker.getByRole('heading', {name: 'New product photo.webp', exact: true}).waitFor();
        const asset = (await control({op: 'state'})).assets[0];
        // The uploaded image heading can appear before the deferred picker connects to its opener.
        const choose = picker.getByRole('button', {name: /^Choose this image/});
        await choose.and(picker.locator('[data-media-select]:enabled')).waitFor();
        await choose.press('Enter');
        await picker.getByRole('status').filter({hasText: 'Image selected.'}).waitFor();
        assert.equal(await page.getByLabel('Photo from this website', {exact: true}).inputValue(), String(asset.id));
        assert.equal(await page.getByLabel('Photo description (optional)', {exact: true}).inputValue(), 'A ceramic mug on a wooden table.');
        assert.equal(await page.getByLabel('Product name', {exact: true}).inputValue(), fields.name);
        assert.equal(await page.getByLabel('Description (optional)', {exact: true}).inputValue(), fields.description);
        assert.equal(await page.getByLabel('Price in USD', {exact: true}).inputValue(), fields.price);
        await page.locator('[data-product-photo-preview]').waitFor({state: 'visible'});
        assert.ok(await page.locator('[data-product-photo-preview]').evaluate(image => image.complete && image.naturalWidth > 0));
        const card = page.locator('[data-product-card]');
        const draftImage = card.locator('[data-product-photo-preview]');
        if (!await card.evaluate(el => el.open)) await card.locator('summary').press('Enter');
        await draftImage.waitFor({state: 'visible'});
        assert.equal(await draftImage.getAttribute('alt'), 'A ceramic mug on a wooden table.');
        const source = await draftImage.getAttribute('src');
        const imageRequests = [];
        page.on('request', request => { if (request.url() === origin + source) imageRequests.push(source); });
        await card.locator('summary').press('Enter');
        await page.locator('[data-store-product-media] [data-product-photo-preview]').waitFor();
        await card.locator('summary').press('Enter');
        await draftImage.waitFor();
        assert.equal(await page.locator('[data-product-photo-preview]').count(), 1);
        assert.equal(await draftImage.getAttribute('src'), source);
        assert.deepEqual(imageRequests, []);
        await fits(page);
        const chosen = await control({op: 'state'});
        assert.deepEqual(chosen.products, before.products); assert.equal(chosen.product_audits, before.product_audits); stableContent(before, chosen);
        const description = 'Blue "glaze" & <img src=x onerror="window.storePhotoInjected=true">';
        await page.getByLabel('Photo description (optional)', {exact: true}).fill(description);
        assert.equal(await draftImage.getAttribute('alt'), description);
        assert.equal(await card.locator('img').count(), 1);
        await page.getByRole('button', {name: 'Save draft', exact: true}).press('Enter');
        await page.waitForURL(origin + products + '/2');
        const after = await control({op: 'state'});
        assert.equal(after.products.length, before.products.length + 1);
        const product = after.products.find(row => Number(row.id) === 2);
        assert.equal(Number(product.image_asset_id), Number(asset.id)); assert.equal(product.image_alt_text, description);
        assert.equal(product.price_usd, fields.price); assert.equal(Number(product.available), 0);
        assert.equal(after.product_audits, before.product_audits + 1); stableContent(before, after);
        const preview = await context.newPage(); await preview.goto(origin + products + '/2/preview');
        const image = preview.locator('.store-product-preview__card img');
        assert.equal(await image.getAttribute('alt'), description);
        assert.ok(await image.evaluate(image => image.complete && image.naturalWidth > 0));
        assert.equal(await preview.locator('img[src=x]').count(), 0);
        assert.equal(await preview.evaluate(() => window.storePhotoInjected), undefined);
        assert.ok((await preview.getByText('Checkout is not enabled.', {exact: false}).count()) > 0);
        const draftList = await context.newPage(); await draftList.goto(origin + products);
        const row = draftList.locator('.store-draft-list li').filter({has: draftList.getByRole('link', {name: fields.name, exact: true})});
        const thumbnail = row.locator('.store-draft-row__photo img');
        assert.equal(await thumbnail.getAttribute('src'), `/services/10/media/${asset.id}/image`);
        assert.equal(await thumbnail.getAttribute('alt'), '', 'Product name beside the photo supplies its accessible label.');
        await thumbnail.scrollIntoViewIfNeeded();
        // This lazy image can start loading after the row comes into view.
        await draftList.waitForFunction(
            image => image.complete && image.naturalWidth > 0,
            await thumbnail.elementHandle(),
            {timeout: 7000},
        );
        assert.ok(await thumbnail.evaluate(image => image.complete && image.naturalWidth > 0));
        assert.equal(await draftList.locator('.store-draft-list li').filter({has: draftList.getByRole('link', {name: 'Synthetic mug', exact: true})}).locator('img').count(), 0);
        assert.equal(await row.evaluate(element => getComputedStyle(element.querySelector('.store-draft-row')).display), 'grid');
        if (process.env.STORE_MEDIA_SCREENSHOT_DIR) {
            mkdirSync(process.env.STORE_MEDIA_SCREENSHOT_DIR, {recursive: true});
            await page.screenshot({path: resolve(process.env.STORE_MEDIA_SCREENSHOT_DIR, `product-editor-${colorScheme}-${width}.png`), fullPage: true});
            await preview.screenshot({path: resolve(process.env.STORE_MEDIA_SCREENSHOT_DIR, `product-preview-${colorScheme}-${width}.png`), fullPage: true});
            await draftList.screenshot({path: resolve(process.env.STORE_MEDIA_SCREENSHOT_DIR, `product-drafts-${colorScheme}-${width}.png`), fullPage: true});
        }
        await fits(page); await fits(preview); await fits(draftList);
    });
}

test('native Media returns to a saved product without JavaScript and No photo removes only the reference', {timeout: 40000}, async t => {
    const env = await environment(t, {javaScriptEnabled: false});
    const {page, context, control, origin} = env;
    const path = products + '/1';
    await page.goto(origin + path);
    // A native POST redirects back to this same path. Observe it before pressing Enter,
    // then wait for the new form instead of polling the outgoing document's animation frames.
    async function saveRevision(tab, revision) {
        const [response] = await Promise.all([
            tab.waitForResponse(result => result.request().isNavigationRequest()
                && result.request().method() === 'POST' && result.url() === origin + path),
            tab.getByRole('button', {name: 'Save draft', exact: true}).press('Enter'),
        ]);
        assert.equal(response.status(), 302);
        assert.equal(new URL(response.headers().location, origin).href, origin + path);
        await tab.locator(`[data-store-product-form] input[name="revision"][value="${revision}"]`).waitFor({state: 'attached'});
        const saved = await control({op: 'state'});
        assert.equal(Number(saved.products[0].revision), revision);
        return saved;
    }
    const description = 'Saved before opening the native library.';
    await page.getByLabel('Description (optional)', {exact: true}).fill(description);
    const initial = await saveRevision(page, 2);
    assert.equal(initial.products[0].description, description);
    await page.getByText('Product photo (optional)', {exact: true}).press('Enter');
    const [library] = await Promise.all([context.waitForEvent('page'), page.getByRole('link', {name: 'Choose or upload a photo (new tab)', exact: true}).press('Enter')]);
    await library.waitForLoadState(); assert.equal(new URL(library.url()).searchParams.get('native_product'), '1');
    await library.getByLabel('Image file', {exact: true}).setInputFiles({name: 'Native product.webp', mimeType: 'image/webp', buffer: webp});
    await library.getByLabel('Image description (optional)', {exact: true}).fill('A saved native product photo.');
    await library.getByRole('button', {name: 'Upload image', exact: true}).press('Enter');
    await library.getByRole('heading', {name: 'Native product.webp', exact: true}).waitFor();
    assert.equal(new URL(library.url()).searchParams.get('native_product'), '1');
    await library.getByLabel('Search image names and descriptions', {exact: true}).fill('Native product');
    await library.getByRole('button', {name: 'Search images', exact: true}).press('Enter');
    await library.getByRole('heading', {name: 'Native product.webp', exact: true}).waitFor();
    assert.equal(new URL(library.url()).searchParams.get('native_product'), '1');
    const beforeChoice = await control({op: 'state'});
    const asset = beforeChoice.assets[0];
    await library.getByRole('button', {name: /^Use this photo/}).press('Enter');
    await library.getByText('Photo selected. Save the product draft to keep this change.', {exact: true}).waitFor();
    assert.equal(await library.getByLabel('Photo from this website', {exact: true}).inputValue(), String(asset.id));
    assert.equal(await library.getByLabel('Description (optional)', {exact: true}).inputValue(), 'Saved before opening the native library.');
    if (process.env.STORE_MEDIA_SCREENSHOT_DIR) {
        mkdirSync(process.env.STORE_MEDIA_SCREENSHOT_DIR, {recursive: true});
        await library.screenshot({path: resolve(process.env.STORE_MEDIA_SCREENSHOT_DIR, 'product-native-prefill-390.png'), fullPage: true});
    }
    assert.deepEqual(await control({op: 'state'}), beforeChoice, 'Native choice must only prefill; it must not save.');
    const withPhoto = await saveRevision(library, 3);
    assert.equal(Number(withPhoto.products[0].image_asset_id), Number(asset.id));
    assert.equal(new URL(library.url()).search, '');
    await library.getByLabel('Photo from this website', {exact: true}).selectOption('');
    const after = await saveRevision(library, 4);
    assert.equal(after.products[0].description, description);
    assert.equal(after.product_audits, initial.product_audits + 2);
    assert.equal(after.products[0].image_asset_id, null); assert.equal(after.products[0].image_alt_text, '');
    assert.equal(after.assets.length, 1); assert.equal(after.files.length, 1); stableContent(beforeChoice, after);
    await fits(library);
});

test('foreign and malformed photo references cannot be saved and invalid input retains the other fields', {timeout: 35000}, async t => {
    const env = await environment(t);
    const {control, context, origin} = env;
    const owned = await control({op: 'seed', service: 10});
    const sameOwner = await control({op: 'seed', service: 11, name: 'Private second-site photo.png'});
    const foreign = await control({op: 'seed', service: 12, name: 'Foreign account photo.png'});
    const before = await control({op: 'state'});
    for (const id of [String(sameOwner.id), String(foreign.id), '999999', '-1', '1.2', '01', '[]', '1e2']) {
        const denied = await save(env, {image_asset_id: id}); assert.equal(denied.status(), 422);
        const html = await denied.text();
        assert.ok(html.includes(fields.description) && !html.includes('Private second-site photo') && !html.includes('Foreign account photo'));
        assert.deepEqual(await control({op: 'state'}), before);
    }
    for (const description of ['x'.repeat(256), 'bad\u0001description', 'two\nlines']) {
        assert.equal((await save(env, {image_asset_id: String(owned.id), image_alt_text: description})).status(), 422);
        assert.deepEqual(await control({op: 'state'}), before);
    }
    assert.equal((await save(env, {image_asset_id: String(owned.id), _csrf: ''})).status(), 422);
    assert.deepEqual(await control({op: 'state'}), before);
    assert.equal((await context.request.get(origin + products + '/1?photo=' + foreign.id)).status(), 422);
    assert.equal((await context.request.get(origin + '/services/11/media?native_product=1')).status(), 404);
    assert.equal((await env.upload({extra: {native_product: '999999'}})).status(), 404);
    assert.deepEqual(await control({op: 'state'}), before);
});

test('a late product audit failure rolls back its image reference and keeps the library file', {timeout: 30000}, async t => {
    const env = await environment(t);
    const owned = await env.control({op: 'seed', service: 10});
    const before = await env.control({op: 'state'});
    await env.control({op: 'audit-fault', enabled: true});
    const failed = await save(env, {image_asset_id: String(owned.id)}); assert.equal(failed.status(), 503);
    assert.ok(!(await failed.text()).includes('synthetic-media-audit-fault'));
    assert.deepEqual(await env.control({op: 'state'}), before);
    await env.control({op: 'audit-fault', enabled: false});
    assert.equal((await env.context.request.get(env.origin + '/services/10/media/' + owned.id + '/image')).status(), 200);
});

test('an acknowledged product image survives a lost commit response without an automatic retry', {timeout: 30000}, async t => {
    const env = await environment(t);
    const owned = await env.control({op: 'seed', service: 10});
    const before = await env.control({op: 'state'});
    await env.control({op: 'commit-fault', enabled: true});
    const result = await save(env, {image_asset_id: String(owned.id)}); assert.equal(result.status(), 503);
    const html = await result.text(); assert.ok(!html.includes('Synthetic post-commit') && !html.includes('>Save draft<'));
    await env.control({op: 'commit-fault', enabled: false});
    const after = await env.control({op: 'state'});
    assert.equal(after.products.length, before.products.length + 1); assert.equal(after.product_audits, before.product_audits + 1);
    assert.equal(Number(after.products.at(-1).image_asset_id), Number(owned.id));
    assert.equal(after.files.length, before.files.length); stableContent(before, after);
    assert.equal((await env.context.request.get(env.origin + products + '/2/preview')).status(), 200);
    assert.deepEqual(await env.control({op: 'state'}), after);
});

test('missing saved image bytes are reported and explicit removal does not delete the library record', {timeout: 30000}, async t => {
    const env = await environment(t);
    const owned = await env.control({op: 'seed', service: 10});
    assert.equal((await save(env, {image_asset_id: String(owned.id), image_alt_text: 'Authored photo description.'})).status(), 302);
    await env.control({op: 'remove-image', id: owned.id});
    const before = await env.control({op: 'state'});
    const preview = await env.context.request.get(env.origin + products + '/2/preview'); assert.equal(preview.status(), 200);
    assert.ok((await preview.text()).includes('Saved photo unavailable.'));
    const failed = await save(env, {revision: '1', name: 'Keep these later edits', image_asset_id: String(owned.id)}, products + '/2');
    assert.equal(failed.status(), 422); assert.ok((await failed.text()).includes('Keep these later edits'));
    assert.deepEqual(await env.control({op: 'state'}), before);
    const removed = await save(env, {revision: '1', image_asset_id: ''}, products + '/2'); assert.equal(removed.status(), 302);
    const after = await env.control({op: 'state'});
    assert.equal(after.products.at(-1).image_asset_id, null); assert.equal(after.products.at(-1).image_alt_text, '');
    assert.equal(after.assets.length, 1); stableContent(before, after);
});

for (const outcome of ['failed image','cleared selection']) test(`Product photo preview reconciles ${outcome} before deferred enhancement is available`, {timeout:30000}, async t=>{
    const env=await environment(t,{viewport:{width:320,height:950}});
    const {page,control,origin}=env;
    const asset=await control({op:'seed',service:10});
    const saved=await save(env,{image_asset_id:String(asset.id),image_alt_text:'Authored image description'});
    assert.equal(saved.status(),302);
    const before=await control({op:'state'});
    let arrived,release;
    const started=new Promise(resolve=>arrived=resolve);
    const hold=new Promise(resolve=>release=resolve);
    await page.route(url=>url.pathname==='/assets/store-product-media.js',async route=>{arrived();await hold;await route.continue();});
    if(outcome==='failed image') await page.route(url=>url.pathname===`/services/10/media/${asset.id}/image`,route=>route.fulfill({status:404,body:'Not available'}));
    const image=page.locator('[data-product-photo-preview]');
    const status=page.locator('[data-product-photo-status]');
    const select=page.getByLabel('Photo from this website',{exact:true});
    try{
        await page.goto(origin+products+'/2',{waitUntil:'commit'});
        await started;
        await select.waitFor();
        assert.equal(await select.inputValue(),String(asset.id));
        if(outcome==='failed image'){
            await page.waitForFunction(()=>{const image=document.querySelector('[data-product-photo-preview]');return image?.complete&&image.naturalWidth===0;});
            assert.equal(await image.isVisible(),true,'Saved markup loaded before enhancement.');
        } else {
            await select.selectOption('');
            assert.equal(await select.inputValue(),'');
        }
    } finally {release();}
    await page.waitForLoadState('load');
    if(outcome==='failed image'){
        await status.filter({hasText:'Photo preview unavailable'}).waitFor();
        assert.equal(await select.inputValue(),String(asset.id),'Preview failure does not silently remove the saved selection.');
    } else {
        await status.filter({hasText:'No photo selected. Save the draft to keep this change.'}).waitFor();
        assert.equal(await image.getAttribute('src'),null);
        assert.equal(await select.inputValue(),'');
    }
    assert.equal(await image.isHidden(),true);
    assert.equal(await page.getByLabel('Product name',{exact:true}).inputValue(),fields.name);
    assert.equal(await page.getByLabel('Description (optional)',{exact:true}).inputValue(),fields.description);
    assert.deepEqual(await control({op:'state'}),before,'Preview and selection remain unsaved.');
    await fits(page);
});

if (process.env.SITECRITTER_MEDIA_MYSQL === '1') {
    test('the native schema itself denies a photo bound across two same-owner websites', {timeout: 30000}, async t => {
        const env = await environment(t);
        const foreign = await env.control({op: 'seed', service: 11}); const before = await env.control({op: 'state'});
        assert.equal(await env.control({op: 'foreign-photo-constraint', id: foreign.id}), true);
        assert.deepEqual(await env.control({op: 'state'}), before);
    });
    test('a product save waits for the real image row and rejects bytes made unavailable during the wait', {timeout: 30000}, async t => {
        const env = await environment(t);
        const owned = await env.control({op: 'seed', service: 10}); const before = await env.control({op: 'state'});
        await env.control({op: 'hold-image', id: owned.id});
        const saving = save(env, {image_asset_id: String(owned.id)});
        assert.equal(await env.control({op: 'wait-image'}), true);
        await env.control({op: 'break-held-image', id: owned.id});
        const failed = await saving; assert.equal(failed.status(), 422);
        const after = await env.control({op: 'state'});
        assert.deepEqual(after.products, before.products); assert.equal(after.product_audits, before.product_audits);
        assert.deepEqual(after.files, before.files); stableContent(before, after);
    });
}
test('Product photo preview waits for the actual initially saved image before showing it', {timeout:30000}, async t=>{
    const env=await environment(t,{viewport:{width:320,height:950}});
    const {page,control,origin}=env;
    const asset=await control({op:'seed',service:10});
    assert.equal((await save(env,{image_asset_id:String(asset.id),image_alt_text:'Authored image description'})).status(),302);
    const before=await control({op:'state'});
    let arrived,release;
    const started=new Promise(resolve=>arrived=resolve);
    const hold=new Promise(resolve=>release=resolve);
    await page.route(url=>url.pathname===`/services/10/media/${asset.id}/image`,async route=>{arrived();await hold;await route.continue();});
    const image=page.locator('[data-product-photo-preview]');
    const status=page.locator('[data-product-photo-status]');
    try{
        await page.goto(origin+products+'/2',{waitUntil:'domcontentloaded'});
        await started;
        assert.equal(await image.evaluate(el=>el.complete),false);
        assert.equal(await image.isHidden(),true,'The saved photo is not shown before its actual response.');
        assert.match(await status.innerText(),/Loading the selected photo/);
    } finally {release();}
    await image.waitFor({state:'visible'});
    assert.ok(await image.evaluate(el=>el.complete&&el.naturalWidth>0));
    assert.equal(await image.getAttribute('alt'),'Authored image description');
    assert.equal(await status.innerText(),'');
    assert.deepEqual(await control({op:'state'}),before);
    await fits(page);
});
