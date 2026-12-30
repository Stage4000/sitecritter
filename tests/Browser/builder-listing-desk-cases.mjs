import assert from 'node:assert/strict';
import {test} from 'node:test';
import {publish, registerBuilderOwner} from './builder-starter-journey.mjs';

const focused = locator => locator.evaluate(el => el === document.activeElement);
const listingRow = (manager, name) => manager.locator('[data-listing-row]').filter({
    has: manager.page().getByRole('heading', {name, exact: true}),
});
const searchTitle = desk => desk.getByRole('textbox', {name: 'Search title', exact: true});
const summary = desk => desk.getByRole('textbox', {name: 'Description', exact: true});

async function open(row, desk) {
    await row.getByRole('button', {name: /Quick edit for/}).press('Enter');
    await searchTitle(desk).waitFor();
    await desk.page().waitForFunction(() => !document.querySelector('#quick-seo-title').readOnly);
}

async function fit(page, desk, width, scale) {
    await page.setViewportSize({width, height: width < 500 ? 740 : 960});
    await page.evaluate(percent => {
        document.documentElement.style.fontSize = percent + '%';
    }, scale);
    assert.ok(await desk.evaluate(el => el.scrollWidth <= el.clientWidth + 1 &&
        el.getBoundingClientRect().left >= 0 && el.getBoundingClientRect().right <= innerWidth + 1 &&
        document.documentElement.scrollWidth <= innerWidth + 1), 'listing fit ' + width + ' at ' + scale + '%');
    if (process.env.BUILDER_TEMPLATE_PREVIEW_SCREENSHOTS) {
        await page.screenshot({path: process.env.BUILDER_TEMPLATE_PREVIEW_SCREENSHOTS + '/listing-' + width + '-' + scale + '.png'});
    }
}

export function listingDeskCases({getBrowser, root, origin, install}) {
    test('Search listing quick edits retain the filtered directory through a checked visitor release', {timeout: 60000}, async t => {
        const {page, call, base} = await registerBuilderOwner(t, getBrowser(), root, origin, 'River Studio', {entry: 'dashboard'});
        await page.getByRole('link', {name: /Browse \d+ one-page designs/}).press('Enter');
        await page.waitForURL(origin + base + '*');
        await install(page, 'Seasonal Florist');
        const manager = page.locator('#builder-search-listings');
        const desk = manager.getByRole('dialog');
        const find = manager.getByRole('searchbox');
        const arrangements = listingRow(manager, 'Arrangements');
        await page.locator('[data-open-listings]').press('Enter');
        // Link cards are opt-in. Enable the real page preference first so a
        // search-only edit must preserve it through checked publication.
        await arrangements.getByRole('link', {name: 'Edit listing for Arrangements'}).press('Enter');
        await page.waitForURL(origin + base + '/pages/2#builder-page-seo-title');
        const sharing = page.locator('#builder-page-share');
        for (const details of await sharing.locator('xpath=ancestor::details').all()) {
            if (!await details.evaluate(el => el.open)) await details.locator(':scope > summary').press('Enter');
        }
        await sharing.selectOption('text');
        const prior = await page.locator('[name=access_revision]').inputValue();
        await page.locator('#builder-save-button').press('Enter');
        await page.waitForFunction(id => document.querySelector('[name=access_revision]').value !== id, prior);
        await page.getByRole('link', {name: 'All saved listings'}).press('Enter');
        await page.waitForURL(origin + base + '#builder-search-listings');
        await find.fill('Arrangements');
        assert.equal(await manager.locator('li:visible').count(), 2);
        await open(arrangements, desk);
        assert.ok(await focused(desk.getByRole('heading', {name: 'Arrangements'})));
        await page.keyboard.press('Tab');
        assert.ok(await focused(desk.getByRole('button', {name: 'Close quick edit'})));
        await page.keyboard.press('Tab');
        assert.ok(await focused(searchTitle(desk)));
        const title = 'Garden arrangements · River Studio';
        const description = 'Browse seasonal flowers, choose a palette and request a design for your table.';
        await searchTitle(desk).fill(title);
        await summary(desk).fill(description);
        assert.equal(await desk.locator('[data-desk-title]').textContent(), title);
        assert.equal(await desk.locator('[data-desk-description]').textContent(), description);
        for (const width of [320, 390, 768, 1440]) await fit(page, desk, width, 100);
        await page.evaluate(() => document.documentElement.setAttribute('data-bs-theme', 'dark'));
        for (const width of [1440, 768, 390, 320]) await fit(page, desk, width, 200);
        await fit(page, desk, 1200, 100);
        await desk.getByRole('button', {name: 'Save draft', exact: true}).press('Enter');
        await desk.waitFor({state: 'hidden'});
        assert.ok(await focused(arrangements.getByRole('button', {name: /Quick edit/})));
        assert.equal(await find.inputValue(), 'Arrangements');
        assert.equal(await manager.locator('li:visible').count(), 2);
        assert.equal(await arrangements.locator('[data-listing-title]').textContent(), title);
        assert.equal(await arrangements.locator('[data-listing-description]').textContent(), description);
        assert.equal(page.url(), origin + base + '#builder-search-listings');
        assert.notEqual((await call({public: true, path: '/arrangements/'})).status, 200);
        const refresh = page.waitForResponse(r => r.request().isNavigationRequest() && r.url() === origin + base);
        await manager.getByRole('link', {name: 'Refresh page checks'}).press('Enter');
        assert.equal((await refresh).status(), 200);
        await page.waitForURL(origin + base);
        await page.locator('[data-open-listings]').press('Enter');
        await open(arrangements, desk);
        assert.equal(await searchTitle(desk).inputValue(), title);
        assert.equal(await summary(desk).inputValue(), description);
        await page.keyboard.press('Escape');
        await desk.waitFor({state: 'hidden'});
        await publish(page, call, origin);
        const visitor = await call({public: true, path: '/arrangements/'});
        assert.equal(visitor.status, 200);
        const metadata = await page.evaluate(html => {
            const doc = new DOMParser().parseFromString(html, 'text/html');
            return [doc.title, doc.querySelector('meta[name="description"]').content,
                doc.querySelector('meta[property="og:title"]').content, doc.querySelector('meta[property="og:description"]').content];
        }, Buffer.from(visitor.body, 'base64').toString());
        assert.deepEqual(metadata, [title, description, title, description]);
    });

    test('Search listing quick review works through just the matching drafts with defaults and keyboard recovery', {timeout: 50000}, async t => {
        const {page} = await registerBuilderOwner(t, getBrowser(), root, origin, 'Studio Fern');
        await install(page, 'Seasonal Florist');
        const manager = page.locator('#builder-search-listings');
        const desk = manager.getByRole('dialog');
        const arrangements = listingRow(manager, 'Arrangements');
        const home = listingRow(manager, 'Flowers');
        await page.locator('[data-open-listings]').press('Enter');
        await open(arrangements, desk);
        const duplicate = await home.locator('[data-listing-title]').textContent();
        await searchTitle(desk).fill(duplicate);
        await desk.getByRole('button', {name: 'Use default description'}).press('Enter');
        assert.ok(await focused(summary(desk)));
        assert.equal(await summary(desk).inputValue(), '');
        await desk.getByText(/Another page uses this title/).waitFor();
        await page.keyboard.press('Escape');
        const keep = desk.getByRole('button', {name: 'Keep editing'});
        await keep.waitFor();
        assert.ok(await focused(keep));
        await keep.press('Enter');
        assert.equal(await searchTitle(desk).inputValue(), duplicate);
        await desk.locator('[data-desk-save]').press('Enter');
        await desk.waitFor({state: 'hidden'});
        await manager.getByRole('button', {name: 'To review 2'}).press('Enter');
        assert.equal(await manager.locator('[data-listing-duplicate]:visible').count(), 2);
        assert.equal(await manager.locator('[data-listing-missing]:visible').count(), 1);
        await open(home, desk);
        assert.equal(await desk.locator('[data-desk-position]').textContent(), '1 of 2');
        await desk.getByRole('button', {name: 'Use default search title'}).press('Enter');
        const inherited = await desk.locator('[data-desk-title]').textContent();
        assert.match(inherited, /^Flowers/);
        await desk.getByRole('button', {name: 'Save and next'}).press('Enter');
        await desk.getByRole('heading', {name: 'Arrangements'}).waitFor();
        await searchTitle(desk).waitFor();
        assert.equal(await searchTitle(desk).inputValue(), duplicate);
        assert.equal(await summary(desk).inputValue(), '');
        assert.equal(await desk.locator('[data-desk-position]').textContent(), '2 of 2');
        assert.ok(await desk.locator('[data-desk-next]').isHidden());
        await summary(desk).fill('Seasonal arrangements for your table.');
        await desk.locator('[data-desk-save]').press('Enter');
        await desk.waitFor({state: 'hidden'});
        await manager.locator('.listing-empty').getByText('No matching listings').waitFor();
        assert.ok(await focused(manager.getByRole('searchbox')));
        assert.equal(await manager.getByRole('button', {name: 'To review 0'}).getAttribute('aria-pressed'), 'true');
        await manager.getByRole('button', {name: 'Clear filters'}).press('Enter');
        assert.equal(await manager.locator('li:visible').count(), 3);
        assert.equal(await home.locator('[data-listing-title]').textContent(), inherited);
        assert.ok(await home.locator('[data-listing-title]').evaluate(el => el.hasAttribute('data-use-default')));
        await open(home, desk);
        assert.equal(await searchTitle(desk).inputValue(), '');
        await searchTitle(desk).fill('Discard me');
        await page.keyboard.press('Escape');
        await desk.getByRole('button', {name: 'Discard edits'}).press('Enter');
        await desk.waitFor({state: 'hidden'});
        assert.equal(await home.locator('[data-listing-title]').textContent(), inherited);
    });

    test('Search listing quick edit preserves typing through rejection, a competing save and an unconfirmed reply', {timeout: 50000}, async t => {
        const {page, call, base} = await registerBuilderOwner(t, getBrowser(), root, origin, 'Solstice');
        await install(page, 'Seasonal Florist');
        const manager = page.locator('#builder-search-listings');
        const desk = manager.getByRole('dialog');
        const row = listingRow(manager, 'Arrangements');
        const endpoint = base + '/listings/2';
        const save = desk.locator('[data-desk-save]');
        await page.locator('[data-open-listings]').press('Enter');
        await page.route(origin + endpoint, route => route.abort(), {times: 1});
        await row.getByRole('button', {name: /Quick edit/}).press('Enter');
        await desk.getByRole('button', {name: 'Try again'}).press('Enter');
        await searchTitle(desk).waitFor();
        const initial = await searchTitle(desk).inputValue();
        await page.setViewportSize({width: 320, height: 740});
        await searchTitle(desk).fill('x'.repeat(256));
        await summary(desk).fill('y'.repeat(700));
        assert.ok(await desk.evaluate(el => el.scrollWidth <= el.clientWidth + 1));
        await searchTitle(desk).fill('花'.repeat(256));
        await summary(desk).fill('The first draft');
        await save.press('Enter');
        await desk.getByRole('alert').filter({hasText: /255 characters/}).waitFor();
        assert.equal(await searchTitle(desk).getAttribute('aria-invalid'), 'true');
        assert.equal(await summary(desk).inputValue(), 'The first draft');
        const myTitle = '<b>Orchids</b> & ferns';
        await searchTitle(desk).fill(myTitle);
        assert.ok(await desk.getByRole('alert').isHidden());

        const submit = async form => {
            const response = await call({method: 'POST', path: endpoint, form, headers: {HTTP_ACCEPT: 'application/json'}});
            assert.equal(response.status, 200);
            return JSON.parse(Buffer.from(response.body, 'base64').toString());
        };
        const fields = route => Object.fromEntries(new URLSearchParams(route.request().postData()));
        await page.route(origin + endpoint, async route => {
            const first = await submit({...fields(route), attempt: 'c'.repeat(32),
                seo_title: 'Another title', seo_description: 'Saved elsewhere'});
            assert.equal(first.outcome, 'saved');
            const response = await call({method: 'POST', path: endpoint, form: fields(route), headers: {HTTP_ACCEPT: 'application/json'}});
            assert.equal(response.status, 409);
            await route.fulfill({status: response.status, headers: response.headers, body: Buffer.from(response.body, 'base64')});
        }, {times: 1});
        await save.press('Enter');
        await desk.getByText('Saved elsewhere', {exact: true}).waitFor();
        assert.ok(await save.isDisabled());
        assert.equal(await searchTitle(desk).inputValue(), myTitle);
        await desk.getByRole('button', {name: 'Use saved description'}).press('Enter');
        assert.ok(await save.isDisabled());
        assert.equal(await summary(desk).inputValue(), 'Saved elsewhere');
        await desk.getByRole('button', {name: 'Keep mine for search title'}).press('Enter');
        assert.ok(await save.isEnabled());
        assert.equal(await searchTitle(desk).inputValue(), myTitle);
        assert.equal(await desk.locator('[data-desk-title] b').count(), 0);

        // The DB commits, but the browser receives an unrelated receipt.
        let committed;
        await page.route(origin + endpoint, async route => {
            committed = await submit(fields(route));
            assert.equal(committed.outcome, 'saved');
            await route.fulfill({status: 200, contentType: 'application/json',
                json: {...committed, listing: {...committed.listing, page: '3'}}});
        }, {times: 1});
        await save.press('Enter');
        await desk.getByRole('alert').filter({hasText: /Save unconfirmed/}).waitFor();
        assert.equal(await row.locator('[data-listing-title]').textContent(), initial);
        assert.equal(await searchTitle(desk).inputValue(), myTitle);
        await save.press('Enter');
        await desk.getByRole('alert').filter({hasText: /Review the latest preview/}).waitFor();
        const retry = page.waitForResponse(response => response.url() === origin + endpoint);
        await save.press('Enter');
        const known = await (await retry).json();
        assert.equal(known.outcome, 'unchanged');
        assert.deepEqual(known.listing, committed.listing);
        await desk.waitFor({state: 'hidden'});
        assert.equal(await row.locator('[data-listing-title]').textContent(), myTitle);
        assert.equal(await row.locator('[data-listing-description]').textContent(), 'Saved elsewhere');
        assert.equal(await row.locator('[data-listing-title] b').count(), 0);
        assert.equal(page.url(), origin + base + '#builder-search-listings');
    });

    test('Search listing quick compare restores individual fields without changing the selected release', {timeout: 60000}, async t => {
        const {page, call, base} = await registerBuilderOwner(t, getBrowser(), root, origin, 'River Studio');
        await install(page, 'Seasonal Florist');
        const desk = page.locator('.listing-desk');
        const row = listingRow(page.locator('#builder-search-listings'), 'Arrangements');
        const save = async () => {
            await desk.locator('[data-desk-save]').press('Enter');
            await desk.waitFor({state: 'hidden'});
        };
        await page.locator('[data-open-listings]').press('Enter');
        await open(row, desk);
        assert.ok(await desk.locator('[data-compare]').isHidden());
        const title = 'Pétales & 葉 · A studio visit';
        const description = 'Class dates for new florists & returning guests.';
        await searchTitle(desk).fill(title);
        await summary(desk).fill(description);
        await save();
        await publish(page, call, origin);
        const selected = await call({public: true, path: '/arrangements/'});
        assert.equal(selected.status, 200);
        assert.doesNotMatch(Buffer.from(selected.body, 'base64').toString(), /property="og:title"/);
        await page.goto(origin + base + '#builder-search-listings');
        let requests = 0;
        page.on('request', req => {
            if (req.url().endsWith('/listings/2') && new URLSearchParams(req.postData()).get('operation') === 'compare') requests++;
        });
        await open(row, desk);
        const changed = 'Studio classes · Summer';
        await searchTitle(desk).fill(changed);
        await summary(desk).fill('Fresh dates to come.');
        await save();
        await open(row, desk);
        assert.equal(requests, 0);
        const unsaved = 'Bookings open on Tuesday.';
        await summary(desk).fill(unsaved);
        await desk.getByRole('button', {name: 'Compare with published'}).press('Enter');
        await desk.getByRole('heading', {name: 'Published listing'}).waitFor();
        assert.equal(requests, 1);
        assert.equal(await desk.locator('[data-published=title] p').textContent(), title);
        assert.equal(await desk.locator('[data-published=description] p').textContent(), description);
        await page.setViewportSize({width: 1200, height: 1120});
        if (process.env.BUILDER_TEMPLATE_PREVIEW_SCREENSHOTS) {
            await page.screenshot({path: process.env.BUILDER_TEMPLATE_PREVIEW_SCREENSHOTS + '/listing-compare.png'});
        }
        await desk.getByRole('button', {name: 'Use published description'}).press('Enter');
        assert.equal(await summary(desk).inputValue(), description);
        await desk.getByRole('button', {name: 'Undo description copy'}).press('Enter');
        assert.equal(await summary(desk).inputValue(), unsaved);
        await desk.getByRole('button', {name: 'Use published title'}).press('Enter');
        assert.ok(await focused(searchTitle(desk)));
        assert.equal(await searchTitle(desk).inputValue(), title);
        assert.equal(await summary(desk).inputValue(), unsaved);
        await save();
        await page.reload();
        await open(row, desk);
        assert.equal(await searchTitle(desk).inputValue(), title);
        assert.equal(await summary(desk).inputValue(), unsaved);
        assert.equal(requests, 1);
        assert.equal((await call({public: true, path: '/arrangements/'})).body, selected.body);
    });
}
