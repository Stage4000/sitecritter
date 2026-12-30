import assert from 'node:assert/strict';
import {test} from 'node:test';
import {fileURLToPath} from 'node:url';
import {readFileSync} from 'node:fs';
import {localUiResponse, snapshotUiAssets} from './screenshot-local-assets.mjs';
import {environment, fits} from './media-workspace-environment.mjs';

const library = '/services/10/media';
const compose = library + '/photo-page';
const builder = '/services/10/builder';
const button = (page, name) => page.getByRole('button', {name, exact: true});
const choose = (page, name) => page.getByRole('checkbox', {name, exact: true});
const selected = page => page.locator('[data-filename]').allTextContents();
const order = page => page.locator('[data-stack-input]').inputValue().then(JSON.parse);
const start = page => page.getByRole('link', {name: /^Create a photo page/});
const caption = (page, name) => page.getByRole('textbox', {name: 'Caption for ' + name, exact: true});
async function follow(target, expected = 200) {
    const [response] = await Promise.all([target.page().waitForNavigation(), target.press('Enter')]);
    assert.equal(response.status(), expected, response.url());
    return response;
}

async function workspace(t, options = {}) {
    const env = await environment(t, options);
    const files = snapshotUiAssets(fileURLToPath(new URL('../../', import.meta.url)));
    await env.page.route('**/assets/**', route => {
        const request = route.request();
        const result = localUiResponse(files, env.origin, new URL(request.url()), request.resourceType());
        return result ? route.fulfill(result) : route.fallback();
    });
    const errors = [];
    env.page.on('pageerror', error => errors.push(error.message));
    t.after(() => assert.deepEqual(errors, []));
    return env;
}

async function photos(upload) {
    for (const [file, name, description] of [
        ['bakery-hero', 'Bread.webp', 'Loaves cooling on the counter'],
        ['bakery-detail', 'Crumb.webp', 'A fresh loaf cut open'],
    ]) {
        const bytes = readFileSync(new URL('../../public/assets/builder-demos/' + file + '.webp', import.meta.url));
        assert.equal((await upload({name, description, mimeType: 'image/webp', bytes})).status(), 303);
    }
}

test('Photo page from Media opens real editable blocks and publishes only the saved selection', {timeout: 45000}, async t => {
    const {page, control, origin, upload} = await workspace(t, {viewport: {width: 1440, height: 980}});
    await control({op: 'gallery-checked'});
    await photos(upload);
    const [bread, crumb] = (await control({op: 'state'})).assets;
    await control({op: 'save-photo-layout', id: bread.id});
    const before = await control({op: 'state'});
    const visit = path => control({op: 'gallery-public', path});
    const read = async path => {
        const response = await visit(path);
        assert.equal(response.status, 200);
        return Buffer.from(response.body, 'base64').toString();
    };
    const publish = async () => {
        await page.goto(origin + builder + '/releases');
        await page.getByRole('checkbox', {name: 'I approve selecting this reviewed release.'}).check();
        await button(page, 'Publish checked release').press('Enter');
        await page.getByRole('status').filter({hasText: /^Checked release selected\b/}).waitFor();
    };
    await page.goto(origin + library + '?q=loaf&default_description=written');
    const entry = await follow(start(page));
    assert.match(entry.headers()['cache-control'], /private.*no-store/);
    assert.equal(await page.getByLabel('Find photos').inputValue(), 'loaf');
    assert.equal(await choose(page, 'Bread.webp').count(), 0);
    const leaves = () => page.evaluate(() => window.dispatchEvent(new Event('beforeunload', {cancelable: true})));
    assert.equal(await leaves(), true);
    await choose(page, 'Crumb.webp').press('Space');
    assert.equal(await leaves(), false);
    assert.deepEqual(await selected(page), ['Crumb.webp']);
    await page.getByLabel('Page title').fill('Morning bakes');
    await page.locator('.photo-intro summary').press('Enter');
    await page.getByLabel('Page introduction').fill('Our first batch of the day.');
    await page.locator('.photo-next summary').press('Enter');
    const destinations = page.getByRole('combobox', {name: 'Button destination', exact: true});
    const contact = destinations.getByRole('option', {name: /^Contact · /});
    const path = await contact.getAttribute('value');
    assert.equal(path, '/contact');
    await destinations.selectOption(path);
    await page.getByLabel('Button text').fill('Ask about the bake');
    await page.locator('[data-selection] summary').press('Enter');
    const text = 'Flour & water <24 hours>';
    await caption(page, 'Crumb.webp').fill(text);
    const description = page.getByRole('textbox', {name: 'Alt text for Crumb.webp'});
    await description.fill('A sourdough slice with an open crumb');
    await page.getByRole('radio', {name: /Photo grid/}).press('ArrowRight');
    await follow(button(page, 'Show all photos'));
    assert.equal(await caption(page, 'Crumb.webp').inputValue(), text);
    assert.equal(await description.inputValue(), 'A sourdough slice with an open crumb');
    assert.equal(await page.getByRole('radio', {name: /Spotlight/}).isChecked(), true);
    await choose(page, 'Bread.webp').press('Space');
    await button(page, 'Move earlier Bread.webp').press('Enter');
    assert.deepEqual(await selected(page), ['Bread.webp', 'Crumb.webp']);
    assert.equal(await button(page, 'Move later Bread.webp').evaluate(el => el === document.activeElement), true);
    await button(page, 'Remove Crumb.webp').press('Enter');
    assert.deepEqual(await selected(page), ['Bread.webp']);
    await button(page, 'Undo removal').press('Enter');
    assert.deepEqual(await selected(page), ['Bread.webp', 'Crumb.webp']);
    assert.equal(await caption(page, 'Crumb.webp').inputValue(), text);
    assert.equal(await description.inputValue(), 'A sourdough slice with an open crumb');
    await follow(button(page, 'Open in Builder'));
    const preview = page.locator('[data-canvas-preview][aria-busy=false] iframe:visible').contentFrame();
    await preview.getByRole('heading', {name: 'Morning bakes'}).waitFor();
    await preview.getByText(text, {exact: true}).waitFor();
    const [heading, gallery, next] = await order(page);
    assert.equal(next.type, 'cta');
    assert.deepEqual(next.button, {label: 'Ask about the bake', url: '/contact'});
    assert.equal(heading.body, 'Our first batch of the day.');
    assert.equal(gallery.style.layout, 'split');
    assert.equal(gallery.style.expand_photos, true);
    assert.deepEqual(gallery.items, [bread.public_path, crumb.public_path]);
    assert.deepEqual(gallery.photo_settings, [null, {caption: text, alt: 'A sourdough slice with an open crumb'}]);
    assert.deepEqual(await control({op: 'state'}), before);
    // Closing the canvas clears #design before the server redirects to the saved page.
    const [saved] = await Promise.all([
        page.waitForResponse(r => r.request().isNavigationRequest() && r.request().method() === 'GET'
            && /\/builder\/pages\/\d+$/.test(new URL(r.url()).pathname)),
        page.locator('[data-canvas-save]').press('Enter'),
    ]);
    assert.equal(saved.status(), 200);
    await page.waitForURL(/\/builder\/pages\/\d+/);
    assert.match(page.url(), /\/builder\/pages\/\d+/);
    await page.reload();
    assert.deepEqual(await order(page), [heading, gallery, next]);
    const after = await control({op: 'state'});
    assert.deepEqual(after, {...before, revisions: before.revisions + 1});
    assert.notEqual((await visit('/morning-bakes/')).status, 200);
    await publish();
    const canonical = await visit('/morning-bakes');
    assert.equal(canonical.status, 308);
    assert.equal(canonical.headers.Location, 'https://gallery.example.invalid/morning-bakes/');
    const html = await read('/morning-bakes/');
    assert.ok(html.includes('Morning bakes') && html.includes('Our first batch of the day.'));
    assert.match(html, /Flour &amp; water &lt;24 hours&gt;/);
    const first = html.indexOf('alt="Loaves cooling on the counter"');
    assert.ok(first > 0 && first < html.indexOf('alt="A sourdough slice with an open crumb"'));
    assert.ok(!html.includes('A fresh loaf cut open'));
    assert.deepEqual((await control({op: 'state'})).assets, before.assets);
    assert.ok((await read('/')).includes('Inside the studio'));
    assert.match(html, /href="\/contact\/?"[^>]*>Ask about the bake<\/a>/);
    assert.ok((await read('/contact/')).includes('Visit the studio'));
});

test('Photo page without scripts preserves captions and order through paging, search and removal', {timeout: 30000}, async t => {
    const {page, origin, control} = await workspace(t, {javaScriptEnabled: false});
    for (let i = 1; i <= 26; i++) await control({op: 'seed', service: 10, name: 'Studio ' + i + '.png'});
    const before = await control({op: 'state'});
    await page.goto(origin + builder + '/pages/create');
    await follow(start(page));
    await choose(page, 'Studio 26.png').press('Space');
    await follow(button(page, 'Older photos'));
    assert.deepEqual(await selected(page), ['Studio 26.png']);
    await choose(page, 'Studio 1.png').press('Space');
    await choose(page, 'Studio 2.png').press('Space');
    await follow(button(page, 'Add checked photos'));
    await page.locator('[data-selection] summary').last().press('Enter');
    await caption(page, 'Studio 1.png').fill('First kiln');
    await follow(button(page, 'Move earlier Studio 1.png'));
    await follow(button(page, 'Remove Studio 2.png'));
    await follow(button(page, 'Newer photos'));
    assert.deepEqual(await selected(page), ['Studio 26.png', 'Studio 1.png']);
    assert.equal(await caption(page, 'Studio 1.png').inputValue(), 'First kiln');
    await page.getByLabel('Find photos').fill('no results');
    await follow(button(page, 'Search'));
    await page.getByRole('heading', {name: 'No photos found'}).waitFor();
    await page.getByRole('radio', {name: /Full frame/}).press('Space');
    await follow(button(page, 'Open in Builder'));
    const [, gallery] = await order(page);
    assert.equal(gallery.style.fit_photos, true);
    assert.deepEqual(gallery.items, [before.assets[25].public_path, before.assets[0].public_path]);
    assert.equal(gallery.photo_settings[1].caption, 'First kiln');
    assert.deepEqual(await control({op: 'state'}), before);
    await follow(page.locator('#builder-save-button'));
    assert.equal((await control({op: 'state'})).revisions, before.revisions + 1);
});

test('Photo page selection stays private and checks current actor, service and each photo before handoff', {timeout: 30000}, async t => {
    const {origin, context, control, login, csrf} = await workspace(t);
    const uri = origin + compose;
    const owned = await control({op: 'seed', service: 10, name: 'Studio.png'});
    const sibling = await control({op: 'seed', service: 11, name: 'Other website.png'});
    const foreign = await control({op: 'seed', service: 12, name: 'Other owner.png'});
    const before = await control({op: 'state'});
    const form = {_csrf: await csrf(), website_service: '10', action: 'open', title: 'Portfolio', layout: 'grid', 'photos[]': String(owned.id)};
    const post = extra => context.request.post(uri, {form: {...form, ...extra}, maxRedirects: 0});
    const denied = async (response, status) => {
        assert.equal(response.status(), status);
        assert.match(response.headers()['cache-control'], /no-store/);
        const body = await response.text();
        assert.doesNotMatch(body, /Other owner|Other website\.png|data-stack-input|Studio\.png/);
        for (const file of [owned, sibling, foreign]) assert.ok(!body.includes(file.public_path));
    };
    await denied(await post({_csrf: 'expired'}), 403);
    await denied(await post({website_service: '11'}), 404);
    await denied(await post({'photos[]': sibling.id}), 404);
    await denied(await post({'photos[]': foreign.id}), 404);
    await denied(await post({'add[]': owned.id}), 404);
    await denied(await post({'photos[]': owned.public_path}), 404);
    await denied(await post({layout: 'unknown'}), 422);
    await denied(await post({action: 'remove:0'}), 404);
    const refused = await post({destination: '/another-site', button_label: 'See more'});
    assert.equal(refused.status(), 422);
    const feedback = await refused.text();
    assert.match(feedback, /Choose a current page/);
    assert.doesNotMatch(feedback, /another-site|data-stack-input/);
    const path = await post({public_path: foreign.public_path, 'caption[99999]': 'Wrong caption'});
    assert.equal(path.status(), 200);
    const body = await path.text();
    assert.ok(body.includes(owned.public_path));
    assert.ok(!body.includes(foreign.public_path) && !body.includes('Wrong caption'));
    for (const state of ['pending', 'held']) {
        await control({op: 'gallery-service-state', state});
        await denied(await context.request.get(uri), 404);
        await denied(await post({}), 404);
        const view = await context.request.get(origin + library);
        assert.equal(view.status(), 200);
        assert.doesNotMatch(await view.text(), /Create a photo page/);
    }
    await control({op: 'gallery-service-state', state: 'active'});
    await control({op: 'enrollment', enabled: false});
    await denied(await post({}), 404);
    await control({op: 'enrollment', enabled: true});
    await login('other-media-owner@example.test');
    await denied(await context.request.get(uri), 404);
    const otherForm = await context.request.get(origin + '/services/12/media');
    const token = (await otherForm.text()).match(/name="_csrf" value="([a-f0-9]+)"/)?.[1];
    assert.ok(token);
    await denied(await post({_csrf: token}), 404);
    await login('media-admin@example.test');
    const admin = await context.request.get(uri, {maxRedirects: 0});
    assert.equal(admin.headers().location, '/admin');
    await context.clearCookies();
    const anonymous = await context.request.get(uri, {maxRedirects: 0});
    assert.equal(anonymous.headers().location, '/login');
    assert.deepEqual(await control({op: 'state'}), before);
});

test('Photo page explains a vanished file and holds the other edits for an explicit retry', {timeout: 30000}, async t => {
    const {page, origin, control} = await workspace(t);
    const first = await control({op: 'seed', service: 10, name: 'Blue vase.png'});
    const lost = await control({op: 'seed', service: 10, name: 'White vase.png'});
    const before = await control({op: 'state'});
    await page.goto(origin + compose);
    await choose(page, 'Blue vase.png').press('Space');
    await choose(page, 'White vase.png').press('Space');
    await page.getByLabel('Page title').fill('Glazes');
    await page.locator('[data-selection] summary').first().press('Enter');
    await caption(page, 'Blue vase.png').fill('青'.repeat(145));
    await follow(button(page, 'Open in Builder'), 422);
    await page.getByRole('alert').filter({hasText: 'Shorten'}).waitFor();
    assert.equal(await caption(page, 'Blue vase.png').getAttribute('aria-invalid'), 'true');
    await caption(page, 'Blue vase.png').fill('Cobalt');
    assert.deepEqual(await control({op: 'state'}), before);
    await control({op: 'remove-image', id: lost.id});
    const remaining = {...before, files: before.files.filter(name => name !== lost.public_path.split('/').at(-1))};
    assert.equal(remaining.files.length, before.files.length - 1);
    await follow(button(page, 'Open in Builder'), 422);
    await page.getByRole('alert').filter({hasText: 'unavailable'}).waitFor();
    assert.deepEqual(await selected(page), ['Blue vase.png']);
    assert.equal(await caption(page, 'Blue vase.png').inputValue(), 'Cobalt');
    assert.equal(await page.getByLabel('Page title').inputValue(), 'Glazes');
    await follow(button(page, 'Open in Builder'));
    const [, gallery] = await order(page);
    assert.deepEqual(gallery.items, [first.public_path]);
    assert.deepEqual(gallery.photo_settings, [{caption: 'Cobalt'}]);
    assert.deepEqual(await control({op: 'state'}), remaining);
});

test('Photo page works at phone widths and double text size and announces the selection limit', {timeout: 30000}, async t => {
    const {page, origin, control, upload} = await workspace(t);
    await photos(upload);
    for (let i = 1; i <= 11; i++) await control({op: 'seed', service: 10, name: 'Batch ' + i + '.png'});
    const before = await control({op: 'state'});
    await page.goto(origin + compose);
    const open = button(page, 'Open in Builder');
    assert.equal(await open.isDisabled(), true);
    for (let i = 1; i <= 11; i++) await choose(page, 'Batch ' + i + '.png').press('Space');
    await choose(page, 'Bread.webp').press('Space');
    assert.equal(await choose(page, 'Crumb.webp').isDisabled(), true);
    assert.match(await page.locator('[data-status]').textContent(), /12 of 12 selected/);
    for (const width of [320, 390, 768, 1440]) {
        await page.setViewportSize({width, height: 900});
        await page.emulateMedia({colorScheme: width === 320 || width === 1440 ? 'dark' : 'light'});
        for (const size of ['100%', '200%']) {
            await page.evaluate(size => { document.documentElement.style.fontSize = size; }, size);
            await fits(page);
            const overflow = await page.locator('.photo-page').evaluate(root =>
                [...root.querySelectorAll('button, label, a, summary, p, h1, h2, legend, li, .photo-review, .photo-library')]
                    .filter(el => el.clientWidth && el.scrollWidth > el.clientWidth + 2)
                    .map(el => [el.tagName, el.className, el.clientWidth, el.scrollWidth]));
            assert.deepEqual(overflow, [], width + 'px at ' + size + ' text: ' + JSON.stringify(overflow));
        }
    }
    await button(page, 'Remove Bread.webp').press('Enter');
    assert.equal(await choose(page, 'Crumb.webp').isEnabled(), true);
    assert.ok(await button(page, 'Remove Batch 11.png').evaluate(el => el === document.activeElement));
    await choose(page, 'Crumb.webp').press('Space');
    await choose(page, 'Batch 1.png').press('Space');
    assert.equal((await selected(page)).length, 11);
    assert.equal((await selected(page)).at(-1), 'Crumb.webp');
    assert.deepEqual(await control({op: 'state'}), before);
});

test('Photo page uses the confirmed upload order after retry, excluding duplicate receipts and unsent files', {timeout: 40000}, async t => {
    const {page, origin, control} = await workspace(t, {viewport: {width: 390, height: 900}});
    const before = await control({op: 'state'});
    const files = ['flowers-hero', 'flowers-detail', 'table-detail'].map(file => ({
        name: file + '.webp', mimeType: 'image/webp',
        buffer: readFileSync(new URL('../../public/assets/builder-demos/' + file + '.webp', import.meta.url)),
    }));
    const responses = [];
    const picker = origin + library + '/picker';
    page.on('response', response => {
        if (response.url() === picker && response.request().method() === 'POST') responses.push(response);
    });
    // Keep multipart transfer native in every engine. Lose the second acknowledgement
    // after commit in the disposable fixture, without replaying a browser request.
    let attempts = 0;
    await page.route(picker, async route => {
        if (++attempts === 2) await control({op: 'commit-fault', enabled: true});
        if (attempts === 3) {
            // A previous native close notification may arrive after the dialog reopens
            // and a retry is already in flight. Deliver that observed ordering explicitly.
            await page.locator('.media-batch-dialog[open]').evaluate(el => {
                if (el.dataset.delayedClose !== 'true') throw new Error('Previous close was not captured');
                delete el.dataset.delayedClose;
                el.dispatchEvent(new Event('close'));
            });
        }
        await route.continue();
    });
    await page.goto(origin + library);
    await button(page, 'Upload photos').press('Enter');
    const dialog = page.locator('.media-batch-dialog[open]');
    const submit = dialog.locator('[data-batch-apply]');
    await dialog.locator('input[type=file]').setInputFiles([files[0], files[1], files[0], files[2]]);
    await dialog.locator('.queue-row').nth(1).locator('[data-queue-earlier]').press('Enter');
    await submit.press('Enter');
    await dialog.getByText('Retry and continue').waitFor();
    await control({op: 'commit-fault', enabled: false});
    assert.deepEqual(responses.map(r => r.status()), [200, 503]);
    assert.deepEqual((await control({op: 'state'})).assets.map(asset => asset.original_name), [files[1].name, files[0].name]);
    const create = button(page, 'Create a page with these photos');
    assert.equal(await create.isVisible(), false);
    await dialog.evaluate(el => {
        el.addEventListener('close', event => {
            event.stopImmediatePropagation();
            el.dataset.delayedClose = 'true';
        }, {capture: true, once: true});
    });
    await button(dialog, 'Close').press('Enter');
    await page.locator('.media-batch-dialog[data-delayed-close="true"]').waitFor({state: 'attached'});
    assert.equal(await create.isVisible(), false);
    await button(page, 'Review queue').press('Enter');
    await submit.press('Enter');
    await button(dialog, 'Done').waitFor();
    await create.waitFor();
    assert.equal(attempts, 5);
    assert.deepEqual(responses.map(r => r.status()), [200, 503, 200, 200, 200]);
    const confirmed = await Promise.all(responses.filter(r => r.ok()).map(r => r.json()));
    assert.deepEqual(confirmed.map(result => [result.asset.original_name, result.reused]), [
        [files[1].name, false], [files[0].name, true], [files[0].name, true], [files[2].name, false],
    ]);
    for (const width of [320, 390, 1280]) {
        await page.setViewportSize({width, height: 900});
        await fits(page);
        assert.ok(await create.evaluate(el => el.offsetWidth > 0 && el.scrollWidth <= el.clientWidth + 1));
    }
    await button(dialog, 'Done').press('Enter');
    await page.locator('.media-batch-receipt').getByRole('button', {name: 'Create a page with these photos'}).waitFor();
    const uploaded = await control({op: 'state'});
    assert.equal(uploaded.assets.length, 3);
    assert.equal(uploaded.revisions, before.revisions);
    await follow(create);
    assert.deepEqual(await selected(page), [files[1].name, files[0].name, files[2].name]);
    await page.locator('[data-sample="story"]:visible').waitFor();
    assert.equal(await page.locator('[data-sample]:visible').count(), 4);
    const sample = () => page.locator('[data-sample="story"]').evaluate(canvas => canvas.toDataURL());
    const initial = await sample();
    await button(page, 'Move earlier ' + files[0].name).press('Enter');
    assert.notEqual(await sample(), initial);
    await button(page, 'Move later ' + files[0].name).press('Enter');
    assert.equal(await sample(), initial);
    await page.getByRole('radio', {name: /Storyboard/}).press('Space');
    await follow(button(page, 'Open in Builder'));
    const [, gallery] = await order(page);
    assert.equal(gallery.style.layout, 'archive-storyboard');
    assert.deepEqual(gallery.items, uploaded.assets.map(file => file.public_path));
    assert.deepEqual(await control({op: 'state'}), uploaded);
});

test('Photo page starts with the exact reused upload even beyond the first 24 results', {timeout: 30000}, async t => {
    const {page, origin, control, upload} = await workspace(t, {javaScriptEnabled: false});
    const input = {name: 'Blue gate.png', description: 'Around the garden'};
    assert.equal((await upload(input)).status(), 303);
    for (let i = 1; i <= 24; i++) await control({op: 'seed', service: 10, name: 'More ' + i + '.png'});
    const before = await control({op: 'state'});
    const reused = await upload(input);
    assert.equal(reused.status(), 303);
    const entry = new URL(reused.headers().location, origin);
    assert.equal(entry.origin, origin);
    assert.equal(entry.searchParams.get('image'), String(before.assets[0].id));
    await page.goto(entry.href);
    await follow(button(page, 'Create a page with this photo'));
    assert.deepEqual(await selected(page), [input.name]);
    assert.equal(await choose(page, input.name).count(), 0, 'selection is independent of the newest results');
    await follow(button(page, 'Open in Builder'));
    assert.deepEqual((await order(page))[1].items, [before.assets[0].public_path]);
    assert.deepEqual(await control({op: 'state'}), before);
});
