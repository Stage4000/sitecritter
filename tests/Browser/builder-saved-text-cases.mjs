import assert from 'node:assert/strict';
import {registerSavedPhotoCases} from './builder-saved-photo-cases.mjs';

export function registerSavedTextCases({test, fixture, mount, origin, base, publicOrigin}) {
    const home = base + '/pages/1';
    const route = base + '/find';
    const token = 'authoring-release-token';
    const original = [
        {type: 'hero', heading: 'Print workshop', body: 'A new idea every week.'},
        {type: 'faq', heading: 'Before you visit', entries: [
            {question: 'Do I need supplies?', answer: 'All materials included.'},
            {question: 'What time?', answer: '🖐 Doors open at 9:30 on Saturday.'},
        ]},
        {type: 'cta', body: 'Join the studio', button: {label: 'Contact us', url: '/contact'}},
        {type: 'content', heading: 'Saturday rehearsal', draft_only: true},
    ];
    const ready = page => page.locator('dialog.visual-editor[open] [data-canvas-preview][aria-busy=false] iframe:visible').waitFor();
    const stack = page => page.locator('[data-stack-input]').evaluate(input => JSON.parse(input.value));
    const field = page => page.getByRole('searchbox', {name: 'Find text across pages'});
    const rows = page => page.locator('.builder-words article li a');
    const selected = page => page.evaluate(() => {
        const control = document.activeElement;
        return [control.value, control.value?.slice(control.selectionStart, control.selectionEnd)];
    });
    async function seed(call, blocks = original) {
        const state = await call({path: home});
        const revision = state.pages.find(p => Number(p.id) === 1).current_revision_id;
        const result = await call({path: home, method: 'POST', form: {
            _csrf: token, title: 'Print workshop', slug: '/', is_homepage: '1', access_revision: String(revision),
            content_mode: 'blocks', block_stack_json: JSON.stringify(blocks),
        }});
        assert.equal(result.status, 302, result.body);
        return result;
    }
    async function start(t, {width = 1440, js = true, blocks} = {}) {
        const call = fixture(t);
        const saved = await seed(call, blocks);
        const searches = [];
        const {context, requests, unexpected} = await mount(t, input => {
            if (input.path === route) searches.push(input.form);
            return call(input);
        }, {width, dark: width < 500, js});
        const errors = [];
        context.on('weberror', e => errors.push(e.error().message));
        const page = await context.newPage();
        context.setDefaultTimeout(9000);
        t.after(() => {
            assert.deepEqual(errors, []);
            assert.deepEqual(unexpected, []);
        });
        await page.goto(origin + base);
        return {call, saved, page, requests, searches};
    }
    const review = async (page, name = 'Review prices') => {
        if (name === 'Review prices') {
            const button = await page.getByRole('button', {name, exact: true}).boundingBox();
            const find = await page.getByRole('button', {name: 'Find', exact: true}).boundingBox();
            assert.ok(button.height >= 44 && button.y >= find.y + find.height + 6, 'Separate the price shortcut from text search.');
        }
        const [response] = await Promise.all([
            page.waitForResponse(r => r.request().method() === 'POST' && r.url() === origin + route),
            page.waitForEvent('domcontentloaded'),
            page.getByRole('button', {name, exact: true}).press('Enter'),
        ]);
        assert.equal(response.status(), 200);
        assert.match(response.headers()['cache-control'], /private, no-store/);
        assert.equal(response.headers()['referrer-policy'], 'no-referrer');
        await page.getByRole('heading', {name: 'Review prices', exact: true}).waitFor();
        assert.equal(await page.locator('[data-find-on-page]').count(), 0);
        assert.equal(new URL(page.url()).search, '');
    };

    test('Price review selects the exact repeated price, retains its terms and keeps saving separate from release', async t => {
        const plans = [
            {heading: 'Studio tour', price: '€40', unit: 'per group'},
            {heading: 'Printing class', price: '🎨 €40', unit: 'per person', badge: 'Saturday', features: ['Materials included']},
        ];
        const {page, call, searches} = await start(t, {blocks: [
            {type: 'pricing', heading: 'Staff only', plans: [{heading: 'Private price', price: '¥2600'}], draft_only: true},
            {type: 'pricing', heading: 'Workshop', plans},
            {type: 'content', heading: 'Another €40 in prose'},
        ]});
        await review(page);
        assert.deepEqual(Object.keys(searches[0]).sort(), ['_csrf', 'identity', 'review']);
        assert.equal(await rows(page).count(), 2);
        assert.doesNotMatch(await page.locator('body').innerText(), /Private price|¥2600|Another €40|Materials included/);
        const second = rows(page).nth(1);
        assert.match(await second.innerText(), /Printing class.*🎨 €40.*per person/s);
        assert.match(await second.getAttribute('href'), /#design-2-find-\d+-plans\.1\.price-0-6$/);
        const tab = await newTab(page, second);
        await ready(tab);
        assert.deepEqual(await selected(tab), ['🎨 €40', '🎨 €40']);
        await tab.keyboard.insertText('€48');
        await tab.keyboard.press('Tab');
        const prices = async () => (await stack(tab))[1].plans.map(p => p.price);
        assert.deepEqual(await prices(), ['€40', '€48']);
        await tab.locator('[data-canvas-undo]').press('Enter');
        assert.deepEqual(await prices(), ['€40', '🎨 €40']);
        await tab.locator('[data-canvas-redo]').press('Enter');
        await review(page, 'Refresh prices');
        assert.match(await second.innerText(), /🎨 €40/);
        await tab.locator('[data-canvas-save]').press('Enter');
        await tab.locator('[data-canvas-save-state][data-state=saved]').waitFor();
        await review(page, 'Refresh prices');
        assert.match(await second.innerText(), /€48.*per person/s);
        await tab.reload();
        assert.deepEqual(await prices(), ['€40', '€48']);
        const saved = (await stack(tab))[1].plans[1];
        for (const key of ['heading', 'badge', 'unit', 'features']) assert.deepEqual(saved[key], plans[1][key]);
        assert.equal((await call({path: base})).selectedId, null);
    });

    test('Price review works without scripts, keeps zero and incomplete cards legible, and never posts the search field', async t => {
        const {page, requests} = await start(t, {width: 320, js: false, blocks: [
            {type: 'pricing', plans: [
                {heading: '0', price: '0'},
                {heading: 'Garden <em>tour</em>', price: ''},
                {heading: '', price: 'Request a quote'},
                {heading: 'Garden'.repeat(20), price: 'X'.repeat(60)},
            ]},
        ]});
        await field(page).fill('unsubmitted');
        await review(page);
        assert.equal(await rows(page).count(), 4);
        assert.deepEqual(await rows(page).first().locator('bdi').allTextContents(), ['0', '0']);
        assert.equal(await rows(page).locator('em').count(), 0);
        assert.match(await rows(page).nth(1).innerText(), /Garden <em>tour<\/em>.*Add a price/s);
        assert.match(await rows(page).nth(1).getAttribute('href'), /plans\.1\.heading-0-20$/);
        assert.match(await rows(page).nth(2).innerText(), /Request a quote.*Add a name/s);
        const issue = page.getByRole('link', {name: '2 incomplete cards · Go to first'});
        await issue.press('Enter');
        await page.waitForURL(/#first-incomplete-price$/);
        assert.ok(await rows(page).nth(1).evaluate(el => el.matches(':target')));
        assert.doesNotMatch(await page.locator('body').innerText(), /unsubmitted/);
        for (const scale of [100, 200]) {
            await page.evaluate(size => {document.documentElement.style.fontSize = size + '%';}, scale);
            assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1));
        }
        const tab = await newTab(page, rows(page).first());
        assert.ok(await tab.locator('#builder-editor-form').isVisible());
        assert.deepEqual(requests.filter(r => r.method === 'POST').map(r => r.path), [route]);
    });

    test('Price review continues past a full group without losing the next price or reading a new revision', async t => {
        const blocks = Array.from({length: 5}, (_, i) => ({
            type: 'pricing',
            plans: Array.from({length: 6}, (_, j) => ({heading: 'Course ' + (6 * i + j + 1), price: '$15'})),
        }));
        const {page, call, searches} = await start(t, {blocks, width: 768, js: false});
        await review(page);
        assert.equal(await rows(page).count(), 24);
        await review(page, 'Continue review');
        assert.equal(await rows(page).count(), 6);
        assert.equal(await rows(page).first().locator('strong bdi').innerText(), 'Course 25');
        assert.equal(await rows(page).last().locator('strong bdi').innerText(), 'Course 30');
        assert.equal(await page.getByRole('button', {name: 'Continue review'}).count(), 0);
        const continuation = searches[1];
        assert.match(continuation.cursor, /^prices:1:\d+:24$/);
        await seed(call);
        const stale = await call({path: route, method: 'POST', form: continuation});
        assert.equal(stale.status, 409);
        assert.doesNotMatch(stale.body, /Course 25|Doors open/);
    });

    test('Price review protects empty, stale and unauthorized saved drafts', async t => {
        const {page, call, searches} = await start(t, {width: 390});
        await review(page);
        assert.ok(await page.getByText('No saved pricing cards').isVisible());
        assert.equal(await page.getByRole('link', {name: 'Go to pages'}).getAttribute('href'), base + '#builder-pages-heading');
        await seed(call, [{type: 'pricing', plans: [{heading: 'Private lesson', price: 'CHF 110'}]}]);
        await review(page, 'Refresh prices');
        assert.match(await rows(page).innerText(), /CHF 110/);
        await seed(call);
        const stale = await newTab(page, rows(page));
        await stale.locator('[data-canvas-error]').waitFor();
        assert.equal(await stale.locator('dialog.visual-editor[open]').count(), 0);
        await seed(call, [{type: 'pricing', plans: [{heading: 'Private lesson', price: 'CHF 110'}]}]);
        const form = searches[0];
        for (const [override, status] of [[{identity: '1:1:10:21'}, 404], [{_csrf: 'expired'}, 403],
            [{review: 'private'}, 404], [{photos: 'all'}, 404], [{cursor: ['invalid']}, 404],
            [{cursor: '1:1:1'}, 422], [{cursor: 'prices:1:1:1'}, 409]]) {
            const answer = await call({path: route, method: 'POST', form: {...form, ...override}});
            assert.equal(answer.status, status);
            assert.doesNotMatch(answer.body, /CHF 110|Private lesson/);
            assert.match(answer.headers['Cache-Control'], /no-store/);
        }
        for (const state of [{control: 'revoke_role'}, {actor: null}]) {
            const denied = await call({...state, path: route, method: 'POST', form});
            assert.equal(denied.status, 403);
            assert.doesNotMatch(denied.body, /CHF 110|Private lesson/);
        }
    });

    async function search(page, phrase) {
        await field(page).fill(phrase);
        const [response] = await Promise.all([
            page.waitForResponse(r => r.url() === origin + route && r.request().method() === 'POST'),
            page.waitForEvent('domcontentloaded'),
            field(page).press('Enter'),
        ]);
        assert.equal(response.status(), 200);
        await page.locator('.builder-words-summary').waitFor();
        assert.match(response.headers()['cache-control'], /private, no-store/);
        assert.equal(response.headers()['referrer-policy'], 'no-referrer');
        assert.equal(page.url(), origin + route);
    }
    async function newTab(from, control) {
        const [tab] = await Promise.all([from.context().waitForEvent('page'), control.press('Enter')]);
        await tab.waitForLoadState();
        assert.ok(await tab.evaluate(() => window.opener === null));
        return tab;
    }

    registerSavedPhotoCases({test, start, newTab, seed, ready, stack, origin, publicOrigin, route, home, base});

    test('Saved website text and design shortcuts reopen real site editors without saving a page', async t => {
        const {page, call, saved} = await start(t, {width: 390});
        const button = page.getByRole('button', {name: 'Site design', exact: true});
        const panel = page.getByRole('region', {name: 'Edit the whole website'});
        await button.press('Enter');
        assert.equal(await button.getAttribute('aria-expanded'), 'true');
        await page.keyboard.press('Tab');
        const first = panel.getByRole('link', {name: 'Header & menu'});
        assert.ok(await first.evaluate(a => a.matches(':focus')));
        await page.keyboard.press('Escape');
        assert.equal(await button.getAttribute('aria-expanded'), 'false');
        assert.ok(await button.evaluate(el => el.matches(':focus')));
        for (const part of ['header', 'styles', 'footer', 'icon']) {
            await button.press('Enter');
            await panel.locator('a[href$="#design-site-' + part + '"]').press('Enter');
            const design = page.locator('.site-' + (part === 'icon' ? 'styles' : part) + '-editor[open]');
            const preview = design.locator('[data-design-preview][aria-busy=false] iframe:visible');
            await preview.waitFor();
            if (part === 'header') {
                await design.locator('[data-design-layout=journal]').press('Enter');
                await design.locator('[data-header-brand]').fill('Wharf & Pine');
                await design.locator('[data-design-save]:enabled').press('Enter');
                await design.getByText(/Header saved/).waitFor();
                await preview.waitFor();
            }
            if (part === 'icon') assert.ok(await design.locator('[data-design-content=icon]').isVisible());
            await page.keyboard.press('Escape');
            await design.waitFor({state: 'hidden'});
            const opener = page.locator('[data-visual-page] [data-site-' + part + ']');
            assert.ok(await opener.evaluate(el => el.matches(':focus')), part);
            await page.locator('[data-canvas-done]').press('Enter');
            await page.locator('dialog.visual-editor[open]').waitFor({state: 'detached'});
            assert.equal(page.url(), origin + home);
            await page.goto(origin + base);
        }
        const after = await call({path: home});
        assert.deepEqual(after.pages, saved.pages);
        assert.equal(after.selectedId, null);
        assert.match((await call({path: base + '/pages/2/preview'})).body, /Wharf &amp; Pine/);
    });

    test('Saved website text locates copy in classic pages and consumes the bookmark on exit', async t => {
        const call = fixture(t);
        const before = await call({path: home});
        const {context, unexpected} = await mount(t, call, {width: 1200, js: true});
        const page = await context.newPage();
        context.setDefaultTimeout(9000);
        await page.goto(origin + base);
        await search(page, 'sample');
        assert.equal(await rows(page).count(), 2);
        const result = page.getByRole('link', {name: /Public sample home/});
        const tab = await newTab(page, result);
        await ready(tab);
        assert.deepEqual(await selected(tab), ['Public sample home.', 'sample']);
        await tab.locator('[data-canvas-done]').press('Enter');
        await tab.locator('dialog.visual-editor[open]').waitFor({state: 'detached'});
        assert.equal(tab.url(), origin + home);
        await tab.reload();
        await tab.locator('#block-studio').waitFor();
        assert.equal(await tab.locator('dialog.visual-editor[open]').count(), 0);
        assert.deepEqual((await call({path: home})).pages, before.pages);
        assert.deepEqual(unexpected, []);
    });

    test('Saved website text opens the exact FAQ answer, supports undo and publishes through checked review', async t => {
        const {page, call, requests} = await start(t);
        await search(page, '9:30');
        assert.equal(await rows(page).count(), 1);
        assert.equal(await rows(page).locator('mark').innerText(), '9:30');
        assert.match(await rows(page).innerText(), /FAQ 2 · Answer/);
        assert.match(await rows(page).getAttribute('href'), /\/pages\/1#design-2-find-\d+-entries\.1\.answer-17-21$/);
        const tab = await newTab(page, rows(page));
        await ready(tab);
        assert.deepEqual(await selected(tab), [original[1].entries[1].answer, '9:30']);
        assert.ok(await tab.locator('[data-canvas-undo]').isDisabled());
        await tab.keyboard.insertText('10:15');
        await tab.keyboard.press('Tab');
        const answer = async () => (await stack(tab))[1].entries[1].answer;
        const revised = '🖐 Doors open at 10:15 on Saturday.';
        assert.equal(await answer(), revised);
        await tab.locator('[data-canvas-undo]').press('Enter');
        assert.equal(await answer(), original[1].entries[1].answer);
        await tab.locator('[data-canvas-redo]').press('Enter');
        assert.equal(await answer(), revised);
        await ready(tab);
        await tab.locator('[data-canvas-publish]').press('Enter');
        await tab.locator('[data-release-action]').press('Enter');
        await tab.locator('[data-release-state][data-confirmed]').waitFor();
        await tab.locator('[data-release-review]').press('Enter');
        await tab.waitForURL(origin + base + '/releases');
        assert.equal((await call({path: base})).selectedId, null);
        const confirm = tab.getByRole('checkbox', {name: 'I approve selecting this reviewed release.'});
        assert.ok(!await confirm.isChecked());
        await confirm.check();
        await tab.getByRole('button', {name: 'Publish checked release'}).click();
        await tab.getByRole('status').waitFor();
        await tab.goto(publicOrigin + '/');
        const copy = await tab.locator('main').textContent();
        assert.ok(copy.includes(revised));
        assert.doesNotMatch(copy, /9:30|Saturday rehearsal|Search saved pages/);
        await search(page, '9:30');
        assert.equal(await rows(page).count(), 0);
        assert.equal(await page.getByRole('link', {name: 'Find a page'}).getAttribute('href'), base + '#builder-page-filter');
        assert.deepEqual(requests.filter(r => r.method === 'POST' && r.path !== base + '/canvas')
            .map(r => [r.path, r.result.status]), [[route, 200], [home, 200], [base + '/releases', 200], [route, 200]]);
    });

    test('Saved website text keeps the unsaved editor open and sends only the chosen search from Find and replace', async t => {
        const {page, saved, call, searches} = await start(t, {width: 390});
        const resume = page.getByRole('link', {name: /Recently updated.*Print workshop.*Edit now/i});
        assert.ok((await resume.boundingBox()).y < 700);
        await resume.press('Enter');
        await ready(page);
        const canvas = page.locator('dialog.visual-editor[open]');
        const heading = canvas.locator('.visual-fields .studio-heading-field input');
        await heading.fill('Local only');
        await canvas.locator('[data-canvas-layers]').press('Enter');
        const layers = canvas.locator('.visual-layers');
        await layers.locator('[data-layer-search]').fill('Contact');
        await layers.locator('[data-find-open]').press('Enter');
        const panel = canvas.locator('dialog.visual-find[open]');
        const query = panel.locator('[data-find-query]');
        const site = panel.getByRole('button', {name: /Search saved pages/});
        await query.fill('a'.repeat(121));
        assert.ok(await site.isDisabled());
        assert.ok(await panel.locator('[data-find-length]').isVisible());
        await query.fill('Contact');
        await panel.locator('[data-find-whole]').check();
        await panel.locator('[data-find-replacement]').fill('Replacement only');
        const results = await newTab(page, site);
        await results.locator('.builder-words-summary').waitFor();
        assert.equal(results.url(), origin + route);
        assert.equal(await results.locator('article').count(), 2);
        assert.ok(await results.getByRole('checkbox', {name: 'Whole words'}).isChecked());
        assert.deepEqual(searches, [{_csrf: token, identity: '1:1:10:20', phrase: 'Contact', sensitive: '0', whole: '1'}]);
        await results.close();
        assert.equal(await panel.locator('[data-find-replacement]').inputValue(), 'Replacement only');
        await panel.press('Escape');
        assert.equal((await stack(page))[0].heading, 'Local only');
        const after = await call({path: home});
        assert.deepEqual(after.pages, saved.pages);
        assert.equal(after.selectedId, null);
    });

    test('Saved website text can review a whole page without sharing replacement words or changing another draft', async t => {
        const blocks = [
            {type: 'hero', heading: 'Print at the pier', body: 'Print cards. Print books.'},
            {type: 'content', heading: 'Printing', body: 'A print shop. Print posters.'},
            {type: 'content', heading: 'Print later', draft_only: true},
        ];
        const {page, call, saved} = await start(t, {width: 390, blocks});
        await search(page, 'Print');
        await page.getByRole('checkbox', {name: 'Match case'}).check();
        await page.getByRole('checkbox', {name: 'Whole words'}).check();
        await search(page, 'Print');
        assert.equal(await rows(page).count(), 3);
        const tab = await newTab(page, page.getByRole('link', {name: /Find & replace on Print workshop/}));
        assert.ok(!tab.url().includes('Print'));
        const panel = tab.locator('dialog.visual-find[open]');
        const replacement = panel.locator('[data-find-replacement]');
        assert.equal(await panel.locator('[data-find-query]').inputValue(), 'Print');
        assert.equal(await replacement.inputValue(), '');
        assert.equal(await panel.locator('[data-hit]').count(), 4);
        assert.ok(await panel.locator('[data-find-sensitive]').isChecked());
        assert.ok(await panel.locator('[data-find-whole]').isChecked());
        assert.ok(await panel.locator('[data-find-apply]').isDisabled());
        await replacement.fill('Make');
        await panel.locator('[data-find-apply]:enabled').waitFor();
        assert.match(await panel.locator('[data-find-note]').innerText(), /2 blocks/);
        await panel.locator('[data-find-apply]').press('Enter');
        await ready(tab);
        const next = await stack(tab);
        assert.equal(next[0].heading, 'Make at the pier');
        assert.equal(next[0].body, 'Make cards. Make books.');
        assert.equal(next[1].heading, 'Printing');
        assert.equal(next[1].body, 'A print shop. Make posters.');
        assert.equal(next[2].heading, 'Print later');
        assert.deepEqual((await call({path: home})).pages, saved.pages);
        await tab.locator('[data-canvas-save]').press('Enter');
        await tab.locator('[data-canvas-save-state][data-state="saved"]').waitFor({state: 'attached'});
        const updated = await call({path: home});
        assert.equal(updated.selectedId, null);
        const contact = state => state.pages.find(p => Number(p.id) === 2);
        assert.deepEqual(contact(updated), contact(saved));
        await search(page, 'Print');
        assert.equal(await rows(page).count(), 0);
    });

    test('Saved website text finds business details and focuses the active setting without changing pages', async t => {
        const {page, call, saved} = await start(t, {width: 768});
        const save = async tab => {
            const savedResponse = tab.waitForResponse(r => r.url() === origin + base + '/settings');
            await tab.getByRole('button', {name: 'Save settings', exact: true}).press('Enter');
            const response = await savedResponse;
            assert.equal(response.status(), 200, await response.text());
            assert.equal((await response.json()).ok, true);
            await tab.locator('#builder-site-settings:not([aria-busy=true])').waitFor();
        };
        await page.getByRole('link', {name: 'Site tools', exact: true}).press('Enter');
        await page.locator('#settings-business_address').fill('16 South Wharf');
        await save(page);
        await search(page, 'south wharf');
        const link = page.getByRole('link', {name: /Address.*South Wharf.*Edit site setting/});
        assert.equal(await link.getAttribute('href'), base + '#settings-business_address');
        const tab = await newTab(page, link);
        const address = tab.locator('#settings-business_address');
        await address.waitFor();
        assert.ok(await address.evaluate(input => input.matches(':focus')));
        assert.equal(await address.inputValue(), '16 South Wharf');
        await address.fill('12 East Quay');
        await save(tab);
        await search(page, 'south wharf');
        assert.equal(await rows(page).count(), 0);
        await search(page, 'East Quay');
        assert.equal(await rows(page).locator('mark').textContent(), 'East Quay');
        const after = await call({path: home});
        assert.deepEqual(after.pages, saved.pages);
        assert.equal(after.selectedId, null);
    });

    test('Saved website text serves native search and escaped excerpts at 320px, including later fields', async t => {
        const blocks = Array.from({length: 26}, (_, i) => ({
            type: 'content', heading: 'Workshop ' + (i + 1), body: 'Studio <em> & “Craft” ' + 'W'.repeat(160),
        }));
        const {page, requests} = await start(t, {width: 320, js: false, blocks});
        const fits = async () => assert.ok(await page.evaluate(() =>
            document.documentElement.scrollWidth <= innerWidth + 1));
        await fits();
        await search(page, '<em>');
        await fits();
        assert.equal(await rows(page).count(), 24);
        assert.equal(await page.locator('article em').count(), 0);
        assert.equal(await rows(page).first().locator('mark').textContent(), '<em>');
        await page.getByRole('button', {name: 'Continue search'}).press('Enter');
        await page.getByRole('heading', {name: '2 fields on 1 page'}).waitFor();
        await fits();
        assert.equal(await rows(page).count(), 2);
        const tab = await newTab(page, rows(page).last());
        assert.match(tab.url(), /#design-26-find-\d+-body-7-11$/);
        assert.ok(await tab.locator('#builder-editor-form').isVisible());
        assert.ok(await tab.locator('[data-builder-stack-fallback]').isVisible());
        assert.deepEqual(requests.filter(r => r.method === 'POST').map(r => r.path), [route, route]);
    });

    test('Saved website text refuses stale matches, revoked access and mismatched site identities without leaking copy', async t => {
        const {page, call, searches} = await start(t, {width: 768});
        await search(page, 'Saturday');
        assert.equal(await rows(page).count(), 1, 'draft-only text stays out');
        await seed(call, [original[1], original[0]]);
        const tab = await newTab(page, rows(page));
        const alert = tab.locator('[data-canvas-error]');
        await alert.waitFor();
        assert.match(await alert.textContent(), /result is out of date/);
        assert.equal(await tab.locator('dialog.visual-editor[open]').count(), 0);
        await alert.getByRole('link', {name: 'Back to search'}).press('Enter');
        await tab.waitForURL(origin + base + '#builder-word-query');
        const form = searches[0];
        for (const [override, status] of [[{identity: '1:1:10:21'}, 404], [{_csrf: 'expired'}, 403],
            [{phrase: ' '}, 422], [{cursor: '1:1:1'}, 409]]) {
            const answer = await call({path: route, method: 'POST', form: {...form, ...override}});
            assert.equal(answer.status, status);
            assert.doesNotMatch(answer.body, /9:30|Saturday/);
            assert.match(answer.headers['Cache-Control'], /no-store/);
        }
        const deny = await call({control: 'revoke_role', path: route, method: 'POST', form});
        assert.equal(deny.status, 403);
        assert.doesNotMatch(deny.body, /9:30|Saturday/);
        const expired = await call({actor: null, path: route, method: 'POST', form});
        assert.equal(expired.status, 403);
        assert.doesNotMatch(expired.body, /9:30|Saturday/);
    });
}
