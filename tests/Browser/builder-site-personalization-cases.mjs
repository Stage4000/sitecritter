import assert from 'node:assert/strict';
import {test} from 'node:test';
import {listingDeskCases} from './builder-listing-desk-cases.mjs';
import {serviceStarterCases} from './builder-service-starter-cases.mjs';
import {publish, registerBuilderOwner} from './builder-starter-journey.mjs';

async function reveal(locator) {
    for (const group of await locator.locator('xpath=ancestor::details').all()) {
        if (!await group.evaluate(el => el.open)) await group.locator(':scope > summary').press('Enter');
    }
}

async function install(page, name) {
    const card = page.locator('.site-builder-inset, .starter-design').filter({has: page.getByText(name, {exact: true})}).last();
    const confirm = card.locator('[name=confirm_replace]');
    await reveal(confirm);
    await confirm.press('Space');
    await card.locator('form[action$="/templates/apply"] button[type=submit]').press('Enter');
    await page.getByText(/Template applied/).first().waitFor();
}

export function sitePersonalizationCases({getBrowser, root, origin}) {
    listingDeskCases({getBrowser, root, origin, install});
    serviceStarterCases({getBrowser, root, origin, install, reveal});
    test('Site personalization follows the installed florist through checked publication', {timeout: 60000}, async t => {
        const {page, call, base} = await registerBuilderOwner(t, getBrowser(), root, origin, 'Hedgerow');
        await install(page, 'Seasonal Florist');
        const checklist = page.locator('.site-examples');
        const rows = checklist.getByRole('listitem');
        assert.equal(await rows.count(), 3);
        const brief = rows.filter({hasText: 'Your brief'});
        assert.match(await brief.innerText(), /FAQ answers, form confirmation/);
        const launch = brief.getByRole('link', {name: 'Personalize on Your brief'});
        const href = await launch.getAttribute('href');
        assert.match(href, /\/pages\/3#design-1-samples-3$/);
        const writes = [];
        page.on('request', request => {
            if (request.method() !== 'GET' && !request.url().endsWith('/canvas')) writes.push(request.url());
        });
        await launch.press('Enter');
        const review = page.getByRole('dialog', {name: 'Personalize text'});
        const loaded = () => review.locator('[data-sample-frame][aria-busy=false] iframe:visible').waitFor();
        await loaded();
        assert.equal(await review.locator('[data-sample-origin]').innerText(), 'Seasonal Florist · Your brief');
        const menu = review.locator('[data-sample-block]');
        assert.equal(await menu.locator('option').count(), 3);
        const heading = 'Flowers for your open house';
        const question = 'Tell us the date and the number of tables for your event.';
        const confirmation = 'Thank you. Your floral brief is with Hedgerow.';
        const original = await page.locator('[data-stack-input]').inputValue();
        await menu.selectOption('0');
        await review.getByLabel('Heading', {exact: true}).fill(heading);
        await menu.selectOption('1');
        await review.getByLabel('FAQ 1 · Answer', {exact: true}).fill(question);
        await menu.selectOption('2');
        await review.getByLabel('After-submit message', {exact: true}).fill(confirmation);
        await loaded();
        const preview = review.frameLocator('[data-sample-frame] iframe:visible');
        await preview.getByText(confirmation, {exact: true}).waitFor();
        await menu.selectOption('0');
        await preview.getByRole('heading', {name: heading}).waitFor();
        await review.locator('[data-sample-apply]:enabled').press('Enter');
        await review.waitFor({state: 'detached'});
        const stack = () => page.locator('[data-stack-input]').inputValue();
        const expected = JSON.parse(original);
        expected[0].heading = heading;
        expected[1].entries[0].answer = question;
        expected[2].success_message = confirmation;
        assert.deepEqual(JSON.parse(await stack()), expected);
        await page.locator('[data-canvas-undo]').press('Enter');
        assert.deepEqual(JSON.parse(await stack()), JSON.parse(original));
        await page.locator('[data-canvas-redo]').press('Enter');
        assert.deepEqual(JSON.parse(await stack()), expected);
        assert.deepEqual(writes, []);
        await page.locator('[data-canvas-save]').press('Enter');
        await page.locator('[data-canvas-save-state][data-state=saved]').waitFor();
        assert.deepEqual(writes, [origin + base + '/pages/3']);

        await page.goto(origin + base);
        await page.goto(origin + href);
        await page.locator('[data-canvas-error]').filter({hasText: /page changed/}).waitFor();
        assert.equal(await review.count(), 0);
        await page.goto(origin + base + '/releases');
        const hints = page.locator('.release-starter-review');
        assert.equal(await hints.count(), 3);
        const current = hints.filter({has: page.getByRole('link', {name: /Personalize text on Your brief/})});
        assert.match(await current.innerText(), /form instructions/);
        assert.doesNotMatch(await current.innerText(), /form confirmation|headline/);
        const opening = page.context().waitForEvent('page');
        await current.getByRole('link', {name: /Review search listing/}).press('Enter');
        const search = await opening;
        search.setDefaultTimeout(8500);
        const title = search.locator('#builder-page-seo-title');
        await title.waitFor();
        assert.equal(await search.evaluate(() => window.opener), null);
        assert.equal(await title.inputValue(), 'Tell us about the occasion');
        const description = 'Describe the flowers you need for your space.';
        await title.fill(heading);
        await search.locator('#builder-page-seo-description').fill(description);
        await Promise.all([search.waitForResponse(r => r.request().method() === 'POST' && r.url() === origin + base + '/pages/3'),
            search.locator('#builder-save-button').press('Enter')]);
        await search.close();

        await page.reload();
        assert.equal(await current.count(), 1);
        assert.equal(await current.getByRole('link', {name: /Review search listing/}).count(), 0);
        await page.goto(origin + base + '/pages/3/preview');
        assert.equal(await page.locator('h1').innerText(), heading);
        await publish(page, call, origin);
        const response = await call({public: true, path: '/brief/'});
        assert.equal(response.status, 200);
        const html = Buffer.from(response.body, 'base64').toString();
        assert.ok(html.includes(heading) && html.includes(description) && html.includes(question));
        assert.doesNotMatch(html, /Tell us about the occasion|Mention it in your note|release-starter-review|site-examples/);
        await page.goto(origin + base);
        assert.equal(await checklist.count(), 0);
        await page.goto(origin + base + '/releases');
        assert.equal(await hints.count(), 0);
    });


    test('Search defaults follow page titles through the editor, link card and checked visitor HTML', {timeout: 60000}, async t => {
        const {page, call, base} = await registerBuilderOwner(t, getBrowser(), root, origin, 'Seasonal studio');
        await install(page, 'Seasonal Florist');
        const manager = page.locator('#builder-search-listings');
        const settings = page.locator('#builder-site-settings');
        const first = manager.locator('[data-listing-row]').filter({hasText: '/arrangements'});
        const address = origin + base;
        const saveDefaults = async (title, description) => {
            await manager.locator('[data-listing-defaults]').press('Enter');
            await settings.locator('[name=default_seo_title]').fill(title);
            await settings.locator('[name=default_seo_description]').fill(description);
            const saving = page.waitForResponse(r => r.url().endsWith('/settings') && r.request().method() === 'POST');
            await settings.getByRole('button', {name: 'Save settings'}).press('Enter');
            assert.equal((await saving).status(), 200);
            await page.locator('#builder-settings-status').filter({hasText: /Settings saved/}).waitFor();
        };
        await page.locator('[data-open-listings]').press('Enter');
        assert.equal(await manager.locator('[data-listing-row]').count(), 3);
        const viewport = page.viewportSize();
        for (const [width, scale] of [[1440, 100], [768, 200], [390, 100], [320, 100], [320, 200]]) {
            await page.setViewportSize({width, height: 800});
            const clipped = await page.evaluate(async size => {
                document.documentElement.style.fontSize = size + '%';
                await document.fonts.ready;
                const errors = [];
                for (const panel of document.querySelectorAll('.site-examples, #builder-search-listings')) {
                    const bounds = panel.getBoundingClientRect();
                    if (bounds.width === 0 || bounds.left < -1 || bounds.right > innerWidth + 1
                        || panel.scrollWidth > panel.clientWidth + 1) errors.push(panel.className);
                    for (const node of panel.querySelectorAll('summary, button, a, input, select')) {
                        const box = node.getBoundingClientRect();
                        if (box.width === 0) continue;
                        if (box.left < bounds.left - 1 || box.right > bounds.right + 1
                            || (node.matches('summary, button, a') && node.scrollWidth > node.clientWidth + 1)) {
                            errors.push(node.className || node.tagName);
                        }
                    }
                }
                return errors;
            }, scale);
            assert.deepEqual(clipped, [], 'Starter guidance and search controls at ' + width + 'px / ' + scale + '%');
        }
        await page.evaluate(() => { document.documentElement.style.fontSize = ''; });
        await page.setViewportSize(viewport);
        const find = manager.getByRole('searchbox', {name: 'Find a listing'});
        await find.fill('nonexistent');
        await manager.getByRole('button', {name: 'Clear filters'}).press('Enter');
        assert.ok(await find.evaluate(el => el.matches(':focus')));
        await find.fill('arrangements');
        assert.equal(await manager.locator('li:visible').count(), 2);
        await find.fill('/arrangements');
        assert.equal(await manager.locator('li:visible').count(), 1);
        const suffix = 'Hedgerow & Finch';
        const expected = 'Arrangements | ' + suffix;
        const description = 'Flowers by the stem or the room.';
        await saveDefaults(suffix, description);
        assert.equal(await first.locator('[data-listing-title]').textContent(), 'Start with a palette');

        await page.goto(address + '/pages/2#design');
        const editor = page.getByRole('dialog', {name: 'Visual editor'});
        await editor.locator('[data-canvas-setup]').press('Enter');
        await editor.locator('.visual-page-search summary').press('Enter');
        const field = name => editor.locator('[data-page-field="' + name + '"]');
        await field('seo_title').fill('');
        await field('seo_description').fill('');
        const result = editor.locator('[data-page-result-title]');
        assert.equal(await result.textContent(), expected);
        assert.equal(await editor.locator('[data-page-result-description]').textContent(), description);
        await field('title').fill('Bouquets');
        assert.equal(await result.textContent(), 'Bouquets | ' + suffix);
        await field('title').fill('Arrangements');
        await editor.locator('[data-share-open]').press('Enter');
        const card = editor.locator('.share-editor[open]');
        await card.locator('[data-share-mode="text"]').press('Enter');
        assert.equal(await card.locator('[data-share-heading]').first().textContent(), expected);
        await card.locator('[data-share-apply]').press('Enter');
        await editor.locator('[data-canvas-save]').press('Enter');
        await editor.locator('[data-canvas-save-state][data-state=saved]').waitFor();
        assert.equal(await field('seo_title').inputValue(), '', 'Saving should keep the site default');
        await page.goto(address + '/pages/2/preview');
        assert.equal(await page.title(), expected);
        assert.equal(await page.locator('meta[name=description]').getAttribute('content'), description);

        await page.goto(address + '#builder-search-listings');
        await manager.waitFor();
        assert.equal(await first.locator('[data-listing-title]').textContent(), expected);
        assert.equal(await first.locator('[data-listing-description]').textContent(), description);
        const brand = 'Aster & Reed';
        const finalTitle = 'Arrangements | ' + brand;
        const finalDescription = 'Match the flowers to the room.';
        await saveDefaults(brand, finalDescription);
        assert.equal(await first.locator('[data-listing-title]').textContent(), finalTitle);
        assert.equal(await first.locator('[data-listing-description]').textContent(), finalDescription);
        await publish(page, call, origin);
        const response = await call({public: true, path: '/arrangements/'});
        assert.equal(response.status, 200);
        const html = Buffer.from(response.body, 'base64').toString();
        const saved = await page.evaluate(markup => {
            const doc = new DOMParser().parseFromString(markup, 'text/html');
            return [doc.title, ...['name="description"', 'property="og:title"', 'property="og:description"']
                .map(attr => doc.querySelector('meta[' + attr + ']')?.content)];
        }, html);
        assert.deepEqual(saved, [finalTitle, finalDescription, finalTitle, finalDescription]);
        assert.doesNotMatch(html, /Hedgerow|Start with a palette<\/title>/);
    });

    test('Search listings protect edits on rejection, filter by owner action and distrust incomplete saves', {timeout: 60000}, async t => {
        const {page, call, base} = await registerBuilderOwner(t, getBrowser(), root, origin, 'Hedgerow');
        await install(page, 'Seasonal Florist');
        await page.setViewportSize({width: 320, height: 735});
        const listings = page.locator('#builder-search-listings');
        const back = page.getByRole('link', {name: 'All saved listings'});
        const searchTitle = page.locator('#builder-page-seo-title');
        const description = page.locator('#builder-page-seo-description');
        const save = page.locator('#builder-save-button');
        const revision = page.locator('[name=access_revision]');
        const draft = page.locator('#builder-editor-form');
        const saved = async () => {
            const previous = await revision.inputValue();
            await save.press('Enter');
            await page.waitForFunction(id => document.querySelector('[name=access_revision]').value !== id, previous);
            assert.equal(await draft.getAttribute('data-unsaved'), 'false');
        };
        await page.locator('[data-open-listings]').press('Enter');
        await page.waitForURL(origin + base + '#builder-search-listings');
        const editListing = listings.getByRole('link', {name: 'Edit listing for Arrangements'});
        await editListing.waitFor({state: 'visible'});
        await editListing.focus();
        // A queued fragment event must not steal the next keystroke from a listing.
        await page.evaluate(() => window.dispatchEvent(new HashChangeEvent('hashchange')));
        assert.ok(await editListing.evaluate(link => link === document.activeElement));
        await page.keyboard.press('Enter');
        await page.waitForURL(origin + base + '/pages/2#builder-page-seo-title');
        await searchTitle.waitFor();
        assert.equal(await searchTitle.inputValue(), 'Start with a palette');
        const card = page.locator('[data-search-edit]');
        const fallback = card.locator('[data-default-title]');
        await fallback.press('Enter');
        assert.equal(await searchTitle.inputValue(), '');
        assert.equal(await card.locator('[data-listing-heading]').textContent(), 'Arrangements');
        await fallback.press('Enter');
        assert.equal(await searchTitle.inputValue(), 'Start with a palette');

        const unchanged = await revision.inputValue();
        const over = '🌱'.repeat(256);
        await searchTitle.fill(over);
        await description.fill('Seasonal stems for a table');
        const denied = page.waitForResponse(r => r.request().method() === 'POST' && r.url().endsWith('/pages/2'));
        await save.press('Enter');
        assert.equal((await denied).status(), 422);
        await page.locator('[data-draft-errors]').getByText(/255 characters/).first().waitFor();
        assert.equal(await searchTitle.getAttribute('aria-invalid'), 'true');
        assert.equal(await searchTitle.inputValue(), over);
        assert.equal(await revision.inputValue(), unchanged);
        assert.equal(await description.inputValue(), 'Seasonal stems for a table');
        await searchTitle.fill('Let the season pick the flowers');
        await description.fill('');
        await saved();
        await back.press('Enter');
        await listings.getByRole('button', {name: 'To review 2'}).press('Enter');
        assert.equal(await listings.locator('li:visible').count(), 2);
        assert.equal(await listings.locator('[data-listing-duplicate]:visible').count(), 2);
        assert.equal(await listings.locator('[data-listing-missing]:visible').count(), 1);
        await listings.getByRole('link', {name: 'Edit listing for Arrangements'}).press('Enter');
        // The listing link targets the title inside a disclosure. Chromium can
        // find the checkbox before fragment navigation has opened that section.
        await page.waitForURL(origin + base + '/pages/2#builder-page-seo-title');
        const exclude = page.locator('#builder-page-exclude-search');
        await exclude.waitFor({state: 'visible'});
        await exclude.press('Space');
        assert.equal(await exclude.isChecked(), true);
        await card.locator('[data-listing-skip]').waitFor();
        await saved();
        await back.press('Enter');
        await listings.getByRole('button', {name: 'Skip requested 1'}).press('Enter');
        assert.equal(await listings.locator('li:visible').count(), 1);
        assert.equal(await listings.getByRole('button', {name: 'To review 0'}).count(), 1);
        await listings.getByRole('link', {name: 'Edit listing for Arrangements'}).press('Enter');
        await page.waitForURL('**/pages/2#builder-page-exclude-search');
        assert.ok(await page.locator('#builder-page-exclude-search').isChecked());

        // An empty search title on a response to a custom title cannot
        // acknowledge that write, even with matching request and revision IDs.
        await page.route('**/pages/2', async route => {
            const req = route.request();
            assert.equal(req.method(), 'POST');
            const form = Object.fromEntries(new URLSearchParams(req.postData()));
            const response = await call({method: 'POST', path: base + '/pages/2', form, headers: {HTTP_ACCEPT: 'application/json'}});
            assert.equal(response.status, 200);
            const body = JSON.parse(Buffer.from(response.body, 'base64').toString());
            body.receipt.metadata.seo_title = '';
            body.receipt.metadata.inherits_site_title = true;
            await route.fulfill({status: 200, contentType: 'application/json', json: body});
        }, {times: 1});
        const starting = await revision.inputValue();
        await searchTitle.fill('A different, custom title');
        await save.press('Enter');
        await page.locator('[data-draft-paused=true]').waitFor();
        assert.equal(await revision.inputValue(), starting);
        assert.equal(await searchTitle.inputValue(), 'A different, custom title');
        assert.ok(await save.isDisabled());
    });

    test('Search listings keep keyboard editing available without JavaScript on a phone', {timeout: 45000}, async t => {
        const native = {newPage: options => getBrowser().newPage({...options, javaScriptEnabled: false})};
        const {page, base} = await registerBuilderOwner(t, native, root, origin, 'Seasonal studio');
        await page.setViewportSize({width: 320, height: 780});
        await install(page, 'Seasonal Florist');
        const manager = page.locator('#builder-search-listings');
        await reveal(manager);
        assert.equal(await manager.locator('[data-listing-row]').count(), 3);
        assert.equal(await manager.locator('.listing-tools').isVisible(), false);
        assert.equal(await manager.getByRole('button', {name: /Quick edit/}).count(), 0);
        const target = manager.getByRole('link', {name: 'Edit listing for Arrangements'});
        await target.press('Enter');
        const title = page.getByLabel('SEO title', {exact: true});
        await reveal(title);
        assert.equal(await title.inputValue(), 'Start with a palette');
        const edited = 'Arrangements for a small ceremony';
        await title.fill(edited);
        await page.getByLabel('SEO description', {exact: true}).fill('Choose a season, then build a palette together.');
        const save = page.locator('#builder-save-button');
        await reveal(save);
        const response = page.waitForResponse(r => r.request().method() === 'POST' && r.url().endsWith('/pages/2'));
        await save.press('Enter');
        assert.ok((await response).ok());
        await page.goto(origin + base);
        await reveal(manager);
        const listing = manager.locator('[data-listing-row]').filter({hasText: '/arrangements'});
        assert.equal(await listing.locator('[data-listing-title]').textContent(), edited);
        assert.equal(await listing.locator('[data-listing-description]').textContent(), 'Choose a season, then build a palette together.');
    });
}
