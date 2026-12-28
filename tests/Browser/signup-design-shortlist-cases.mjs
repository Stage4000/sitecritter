import assert from 'node:assert/strict';
import { test } from 'node:test';

const shortlistKey = 'sitecritter.design-shortlist';
const pick = (page, key) => page.locator('.gallery-card:has([data-start-design="' + key + '"]) [data-gallery-pick]');
const shown = page => page.locator('[data-start-design]:visible').evaluateAll(cards => cards.map(card => card.dataset.startDesign));
const stored = (page, key = shortlistKey) => page.evaluate(id => sessionStorage.getItem(id), key);
const focused = control => control.evaluate(el => {
    const {x, y, width, height} = el.getBoundingClientRect();
    return el === document.activeElement && el.contains(document.elementFromPoint(x + width / 2, y + height / 2));
});
const ready = dialog => dialog.locator('[data-compare-jump]:enabled').waitFor({state: 'attached'});

export function registerShortlistCases({ environment, origin, register, noOverflow, storageKey }) {
    for (const width of [320, 768, 1200]) {
        test('Design shortlist preserves search, preview order and keyboard focus at ' + width, async t => {
            const {page, requests, responses} = await environment(t, {width, theme: width === 768 ? 'dark' : 'light'});
            await page.goto(origin);
            const bar = page.locator('.gallery-shortlist');
            const review = bar.locator('[data-show-picks]');
            const compare = bar.locator('[data-compare-picks]');
            const search = page.getByRole('searchbox', {name: 'Search designs'});
            const viewer = page.locator('.gallery-viewer');
            const bookmark = viewer.locator('[data-gallery-pick]');
            await page.locator('[data-gallery-toggle]').press('Enter');
            assert.ok(await bar.isHidden());
            await search.fill('landscaping');
            await page.getByRole('button', {name: 'Shortlist Gardens to live in'}).press('Space');
            assert.ok(await compare.isHidden());
            assert.equal(await stored(page, storageKey), null);
            await search.fill('bakery');
            await page.getByLabel('Artwork', {exact: true}).selectOption('photo');
            await page.getByLabel('Includes', {exact: true}).selectOption('pricing');
            assert.deepEqual(await shown(page), ['bakery']);
            assert.equal(requests.length, 1);
            await page.locator('[data-start-design=bakery]').press('Enter');
            await viewer.locator('[data-gallery-keep]:enabled').waitFor();
            await bookmark.press('Space');
            assert.equal(await bookmark.getAttribute('aria-pressed'), 'true');
            await page.keyboard.press('Escape');
            await viewer.waitFor({state: 'hidden'});
            assert.equal(await pick(page, 'bakery').getAttribute('aria-pressed'), 'true');
            assert.equal(await stored(page), 'gardens bakery');
            assert.equal(await bar.locator('[data-pick-count]').innerText(), '2 shortlisted');
            assert.equal(await bar.locator('img').count(), 2);
            await noOverflow(page);

            await search.fill('private search that cannot match');
            assert.deepEqual(await shown(page), []);
            await compare.press('Enter');
            const dialog = page.locator('.gallery-comparison');
            await ready(dialog);
            assert.deepEqual(await dialog.locator('.compare-picker select').evaluateAll(els => els.map(el => el.value)),
                ['gardens', 'bakery']);
            await page.keyboard.press('Escape');
            await dialog.waitFor({state: 'hidden'});
            assert.ok(await focused(compare));
            await review.press('Enter');
            assert.deepEqual(await shown(page), ['bakery', 'gardens']);
            assert.ok(await page.locator('.gallery-empty').isHidden());
            const [first, second] = await page.locator('.gallery-card:visible').evaluateAll(cards =>
                cards.map(card => card.getBoundingClientRect().top));
            assert.equal(first === second, width >= 768);
            await review.press('Enter');
            assert.equal(await search.inputValue(), 'private search that cannot match');
            assert.equal(await page.locator('#design-artwork').inputValue(), 'photo');
            assert.equal(await page.locator('#design-section').inputValue(), 'pricing');
            assert.deepEqual(await shown(page), []);

            await review.press('Space');
            await page.locator('[data-start-design=bakery]').press('Enter');
            assert.equal(await bookmark.getAttribute('aria-pressed'), 'true');
            await bookmark.press('Space');
            await viewer.getByRole('button', {name: 'Next design'}).press('Enter');
            await viewer.locator('[data-gallery-keep]:enabled').waitFor();
            assert.equal(await viewer.locator('h3').textContent(), 'Gardens to live in');
            assert.equal(await bookmark.getAttribute('aria-pressed'), 'true');
            await page.keyboard.press('Escape');
            await page.locator('[data-start-design=bakery]').waitFor({state: 'hidden'});
            assert.ok(await focused(pick(page, 'gardens')));
            await pick(page, 'gardens').press('Space');
            assert.ok(await focused(search));
            assert.ok(await bar.isHidden());
            assert.ok(await page.locator('.gallery-empty').isVisible());
            assert.equal(await stored(page), null);
            assert.equal(await stored(page, storageKey), null);
            assert.doesNotMatch(await page.evaluate(() => JSON.stringify([localStorage, sessionStorage])), /private search/);
            for (const response of responses) assert.deepEqual(response.state, responses[0].state);
            await noOverflow(page);
        });
    }

    test('Design shortlist reopens from plans without replacing the kept layout or clearing the search', async t => {
        const {page} = await environment(t, {width: 320, theme: 'dark'});
        await page.goto(origin);
        await pick(page, 'flowers').press('Space');
        await page.locator('[data-gallery-toggle]').press('Enter');
        const search = page.getByRole('searchbox', {name: 'Search designs'});
        await search.fill('pilates');
        await pick(page, 'pilates').press('Space');
        await page.locator('[data-start-design=pilates]').press('Enter');
        await page.locator('[data-gallery-keep]:enabled').press('Enter');
        await page.waitForURL(origin + '/#website-plans');
        const resume = page.getByRole('link', {name: 'View shortlist'});
        await noOverflow(page);
        await resume.click();
        await page.waitForURL(origin + '/#page-designs');
        assert.deepEqual(await shown(page), ['flowers', 'pilates']);
        assert.equal(await stored(page, storageKey), 'pilates');
        await page.getByRole('button', {name: 'Back to list'}).press('Enter');
        assert.equal(await search.inputValue(), 'pilates');
        assert.deepEqual(await shown(page), ['pilates']);
        await page.getByRole('button', {name: 'Clear filters'}).press('Enter');
        await resume.press('Enter');
        await pick(page, 'flowers').press('Space');
        await pick(page, 'pilates').press('Space');
        assert.ok(await focused(search), 'the final pick is far down the restored full list');
        assert.ok(await resume.isHidden());
        assert.ok(await page.locator('.kept-design [data-mix-design]').isVisible());
        assert.equal(await stored(page, storageKey), 'pilates');
    });

    test('Design shortlist groups additional picks and keeps only the explicit choice through signup', async t => {
        const {page, requests} = await environment(t, {width: 390, theme: 'dark'});
        await page.goto(origin);
        await page.locator('[data-gallery-toggle]').press('Enter');
        for (const key of ['surf', 'rooms', 'bakery']) await pick(page, key).click();
        await page.reload();
        await page.locator('[data-compare-picks]').press('Enter');
        const dialog = page.locator('.gallery-comparison');
        await ready(dialog);
        await dialog.locator('[data-compare-switch=B]').press('Enter');
        const select = dialog.getByLabel('Choose design B');
        assert.equal(await select.inputValue(), 'rooms');
        assert.deepEqual(await select.locator('optgroup[label="Your shortlist"] option').evaluateAll(list => list.map(o => o.value)),
            ['surf', 'rooms', 'bakery']);
        assert.deepEqual(await select.locator('option:disabled').evaluateAll(items => items.map(option => option.value)), ['surf']);
        await select.selectOption('bakery');
        await ready(dialog);
        assert.equal(await stored(page, storageKey), null);
        await dialog.getByRole('button', {name: 'Keep & see plans · The morning bake'}).press('Enter');
        await page.waitForURL(origin + '/#website-plans');
        assert.equal(await stored(page, storageKey), 'bakery');
        await page.getByRole('link', {name: 'Choose Starter'}).press('Enter');
        await page.waitForURL(origin + '/register?plan=22');
        await register(page);
        await page.waitForURL(origin + '/catalog?plan=22#plan-22');
        assert.equal(await page.locator('[data-signup-choice] .kept-design strong').innerText(), 'The morning bake');
        assert.doesNotMatch(JSON.stringify(requests.filter(req => !req.path.startsWith('/designs/'))), /shortlist|surf|rooms|bakery/);
        assert.doesNotMatch(await page.evaluate(() => JSON.stringify(localStorage)), /shortlist|surf|rooms|bakery/);
        await page.getByRole('button', {name: 'Forget design'}).press('Space');
        assert.equal(await stored(page, storageKey), null);
        assert.equal(await stored(page), 'surf rooms bakery');
    });

    test('Design shortlist ignores unknown and repeated IDs and restores focus when the final pick returns to featured designs', async t => {
        const {page, requests} = await environment(t, {width: 320});
        await page.goto(origin);
        await page.evaluate(([key, kept]) => {
            sessionStorage.setItem(key, 'https://invalid.test/ retired gardens gardens <script> __proto__');
            sessionStorage.setItem(kept, 'flowers');
        }, [shortlistKey, storageKey]);
        await page.reload();
        await page.addStyleTag({content: 'html { font-size: 200%; }'});
        await page.locator('[data-show-picks]').press('Enter');
        assert.deepEqual(await shown(page), ['gardens']);
        assert.equal(await page.locator('.gallery-shortlist img').getAttribute('src'), '/assets/builder-demos/start-gardens.webp');
        assert.ok(await page.locator('#page-designs').evaluate(el => el.scrollWidth <= el.clientWidth));
        await pick(page, 'gardens').press('Space');
        assert.ok(await focused(page.locator('[data-gallery-toggle]')));
        assert.equal(await stored(page), null);
        assert.equal(await stored(page, storageKey), 'flowers');
        assert.deepEqual(requests.map(r => r.path), ['/', '/']);
    });

    for (const denied of ['read', 'write']) {
        test('Design shortlist still works on this page when storage blocks a ' + denied, async t => {
            const {page} = await environment(t);
            await page.addInitScript(({denied, key}) => {
                if (denied === 'read') {
                    Object.defineProperty(window, 'sessionStorage', {get() { throw new DOMException('Blocked', 'SecurityError'); }});
                } else {
                    const set = Storage.prototype.setItem;
                    Storage.prototype.setItem = function (id, value) {
                        if (id === key) throw new DOMException('Full', 'QuotaExceededError');
                        return set.call(this, id, value);
                    };
                }
            }, {denied, key: shortlistKey});
            await page.goto(origin);
            await pick(page, 'flowers').press('Space');
            assert.equal(await page.locator('[data-pick-storage]').innerText(), 'On this page');
            await page.locator('[data-gallery-toggle]').press('Enter');
            await page.getByRole('searchbox', {name: 'Search designs'}).fill('bakery');
            await page.getByRole('button', {name: 'Compare The morning bake'}).press('Enter');
            const dialog = page.locator('.gallery-comparison');
            await ready(dialog);
            assert.equal(await dialog.getByLabel('Choose design B').inputValue(), 'flowers');
            await page.keyboard.press('Escape');
            await page.reload();
            await page.locator('[data-gallery-toggle]').waitFor();
            assert.ok(await page.locator('.gallery-shortlist').isHidden());
        });
    }
}
