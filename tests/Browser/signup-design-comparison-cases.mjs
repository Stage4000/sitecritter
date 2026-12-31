import { test } from 'node:test';
import assert from 'node:assert/strict';

const ready = dialog => dialog.locator('[data-compare-jump]:enabled').waitFor({state: 'attached'});
const focused = control => control.evaluate(el => el === document.activeElement);
const fits = dialog => dialog.evaluate(el => el.scrollWidth <= el.clientWidth);

async function checkPages(dialog, width) {
    const pages = await dialog.locator('iframe').evaluateAll(frames => frames.map(frame => {
        const doc = frame.contentDocument;
        const root = doc.documentElement;
        return {
            layout: root.clientWidth,
            fits: root.scrollWidth <= root.clientWidth && frame.getBoundingClientRect().width <= frame.parentElement.clientWidth + 1,
            pricing: Math.abs(doc.querySelectorAll('main [data-builder-block]')[1].getBoundingClientRect().top) < 1,
            readOnly: !doc.querySelector('form, script, a[href]:not([href^="#"]), input:enabled, textarea:enabled, button:enabled'),
            sandbox: frame.getAttribute('sandbox'),
            referrer: frame.referrerPolicy
        };
    }));
    assert.equal(pages.length, 2);
    for (const {layout, ...page} of pages) {
        assert.ok(layout >= 320);
        if (width) assert.equal(layout, width);
        assert.deepEqual(page, {
            fits: true, pricing: true, readOnly: true,
            sandbox: 'allow-same-origin', referrer: 'no-referrer'
        });
    }
}

export function registerComparisonCases({ environment, origin, register, noOverflow, storageKey }) {
    if (process.env.DESIGN_GALLERY_ALL_PAIRS === '1') registerAllPairs({environment, origin, storageKey});
    for (const width of [320, 768, 1200]) {
        test('Public design comparison finds sections and aligns both pages by keyboard at ' + width, async t => {
            const {page, requests, responses} = await environment(t, {width, theme: width === 320 ? 'dark' : 'light'});
            await page.goto(origin);
            await page.locator('[data-gallery-toggle]').press('Space');
            const search = page.getByRole('searchbox', {name: 'Search designs'});
            const section = page.getByLabel('Includes', {exact: true});
            const artwork = page.getByLabel('Artwork', {exact: true});
            const shown = () => page.locator('[data-start-design]:visible').evaluateAll(cards => cards.map(c => c.dataset.startDesign));
            const all = await shown();
            await section.selectOption('pricing');
            await search.fill(' Arríval    ROOMS ');
            assert.deepEqual(await shown(), ['rooms']);
            await artwork.selectOption('photo');
            assert.ok(await page.locator('.gallery-empty').isVisible());
            await page.getByRole('button', {name: 'Clear filters'}).press('Enter');
            assert.ok(await focused(search));
            assert.deepEqual(await shown(), all);
            await section.selectOption('pricing');
            assert.deepEqual(await shown(), ['surf', 'rooms', 'bakery', 'stoneware']);
            assert.equal(requests.length, 1, 'filtering is local');
            await noOverflow(page);

            const trigger = page.getByRole('button', {name: 'Compare Surf school'});
            await trigger.press('Enter');
            const dialog = page.locator('.gallery-comparison');
            await ready(dialog);
            assert.ok(await focused(dialog.getByRole('button', {name: 'Close comparison'})));
            assert.ok(await fits(dialog));
            assert.deepEqual(await dialog.locator('.compare-picker select').evaluateAll(list => list.map(s => s.value)), ['surf', 'rooms']);
            assert.equal(await dialog.locator('.compare-picker option:disabled').count(), 2);
            const jump = dialog.getByLabel('Jump to a shared section');
            assert.ok(await jump.locator('[value=process]').evaluate(option => option.disabled && option.hidden));
            await jump.selectOption('pricing');
            await checkPages(dialog);
            if (width < 768) {
                const a = dialog.locator('[data-compare-side=A]');
                const b = dialog.locator('[data-compare-side=B]');
                assert.equal(await b.isVisible(), false);
                await dialog.locator('[data-compare-switch=B]').press('Space');
                assert.ok(await a.evaluate(el => el.inert));
                assert.ok(await b.isVisible());
                await checkPages(dialog);
                await page.setViewportSize({width: 568, height: 320});
                assert.ok(await fits(dialog));
                assert.ok((await b.locator('iframe').boundingBox()).height >= 140);
                await page.setViewportSize({width: 320, height: 640});
                await page.addStyleTag({content: 'html { font-size: 200%; }'});
                assert.ok(await fits(dialog));
                const buttons = dialog.locator('[data-compare-switch]');
                assert.ok(await buttons.evaluateAll(([first, second]) => first.offsetTop + first.offsetHeight <= second.offsetTop),
                    'stack the design names instead of breaking them into single letters');
            } else {
                for (const size of [1200, 390]) {
                    await dialog.locator('[data-compare-size="' + size + '"]').press('Enter');
                    await checkPages(dialog, size);
                }
            }
            await jump.selectOption('hero');
            assert.deepEqual(await dialog.locator('iframe').evaluateAll(frames => frames.map(f => f.contentWindow.scrollY)), [0, 0]);
            assert.deepEqual(await dialog.locator('iframe').evaluateAll(frames => frames.map(f => f.contentDocument.querySelectorAll('[data-compare-scroll-room]').length)), [0, 0], 'returning to the hero removes temporary scroll room');
            await dialog.locator('[data-compare-side=B]').frameLocator('iframe').locator('body').press('Escape');
            await dialog.waitFor({state: 'hidden'});
            await dialog.locator('iframe').first().waitFor({state: 'detached'});
            assert.ok(await focused(trigger));
            assert.equal(await page.evaluate(k => sessionStorage.getItem(k), storageKey), null);
            assert.equal(requests.length, 3, 'switching sides, resizing and jumping never reload the pages');
            for (const response of responses) assert.deepEqual(response.state, responses[0].state);
        });
    }

    test('Public design comparison keeps only the chosen page through registration and preserves the single preview on Escape', async t => {
        const {page, requests} = await environment(t, {width: 390, theme: 'dark'});
        await page.goto(origin);
        await page.locator('[data-gallery-toggle]').press('Enter');
        await page.getByRole('searchbox', {name: 'Search designs'}).fill('Wedding florist');
        await page.locator('[data-start-design=flowers]').press('Enter');
        const single = page.locator('.gallery-viewer');
        const compare = single.locator('[data-compare-open]');
        const dialog = page.locator('.gallery-comparison');
        await single.locator('[data-gallery-keep]:enabled').waitFor();
        const original = await single.locator('iframe').elementHandle();
        await compare.press('Enter');
        await ready(dialog);
        await page.keyboard.press('Escape');
        await dialog.waitFor({state: 'hidden'});
        assert.ok(await focused(compare));
        assert.ok(await original.evaluate(node => node.isConnected));
        await compare.press('Enter');
        await ready(dialog);
        await dialog.locator('[data-compare-switch=B]').press('Enter');
        const picker = dialog.getByLabel('Choose design B');
        await picker.selectOption('rooms');
        await ready(dialog);
        assert.equal(await page.evaluate(k => sessionStorage.getItem(k), storageKey), null);
        await dialog.getByRole('button', {name: 'Keep & see plans · Rooms and rates'}).press('Enter');
        await page.waitForURL(origin + '/#website-plans');
        assert.equal(await page.locator('#page-designs dialog[open]').count(), 0);
        assert.equal(await page.evaluate(k => sessionStorage.getItem(k), storageKey), 'rooms');
        await page.getByRole('link', {name: 'Choose Starter'}).press('Enter');
        await page.waitForURL(origin + '/register?plan=22');
        await register(page);
        await page.waitForURL(origin + '/catalog?plan=22#plan-22');
        assert.equal(await page.locator('[data-signup-choice] .kept-design strong').innerText(), 'Rooms and rates');
        assert.doesNotMatch(JSON.stringify(requests.filter(r => !r.path.startsWith('/designs/'))), /rooms|flowers|Wedding florist/);
        assert.doesNotMatch(await page.evaluate(() => JSON.stringify([localStorage, sessionStorage])), /flowers|Wedding florist/);
        await noOverflow(page);
    });

    test('Public design comparison ignores superseded previews and returns focus after a resize', async t => {
        const {page} = await environment(t, {width: 1200});
        const slow = Promise.withResolvers();
        await page.route('**/designs/supper/preview', async route => {
            await slow.promise;
            await route.fulfill({contentType: 'text/html', body: '<main>Old preview</main>'});
        }, {times: 1});
        await page.goto(origin);
        const trigger = page.getByRole('button', {name: 'Compare Surf school'});
        const arrived = page.waitForRequest('**/designs/supper/preview');
        await trigger.press('Enter');
        const dialog = page.locator('.gallery-comparison');
        const b = dialog.locator('[data-compare-side=B]');
        const select = b.locator('select');
        try {
            await arrived;
            assert.ok(await b.locator('[data-compare-keep]').isDisabled());
            await select.selectOption('flowers');
            await ready(dialog);
        } finally {
            slow.resolve();
        }
        await select.focus();
        await page.setViewportSize({width: 390, height: 760});
        await dialog.locator('[data-compare-switch=B][aria-pressed=true]').waitFor();
        assert.ok(await focused(select));
        assert.ok(await b.getByRole('button', {name: 'Keep & see plans · Flowers in season'}).isEnabled());
        await dialog.locator('[data-compare-close]').press('Space');
        await dialog.waitFor({state: 'hidden'});
        assert.ok(await focused(trigger));
    });

    test('Public design comparison isolates a failed preview, rejects duplicate selections and explains each storage failure', async t => {
        const {page} = await environment(t, {width: 1200});
        await page.addInitScript(() => Object.defineProperty(window, 'sessionStorage', {
            get() { throw new DOMException('Storage disabled', 'SecurityError'); }
        }));
        await page.route('**/designs/vinyl/preview', route => route.fulfill({
            contentType: 'text/html', body: '<main>Session expired</main>'
        }), {times: 1});
        await page.goto(origin);
        await page.getByRole('button', {name: 'Compare Flowers in season'}).press('Enter');
        const dialog = page.locator('.gallery-comparison');
        const a = dialog.locator('[data-compare-side=A]');
        const b = dialog.locator('[data-compare-side=B]');
        const retry = b.getByRole('button', {name: 'Retry preview'});
        await retry.waitFor();
        await a.locator('[data-compare-keep]:enabled').waitFor();
        const original = await a.locator('iframe').elementHandle();
        assert.ok(await b.locator('[data-compare-keep]').isDisabled());
        assert.ok(await dialog.locator('[data-compare-jump]').isDisabled());
        await retry.press('Enter');
        await ready(dialog);
        assert.ok(await original.evaluate(node => node.isConnected));
        const select = b.locator('select');
        assert.ok(await focused(select));
        await select.evaluate(el => {
            el.value = 'flowers';
            el.dispatchEvent(new Event('change'));
        });
        assert.equal(await select.inputValue(), 'vinyl');
        const note = dialog.locator('[data-compare-note]');
        await a.locator('[data-compare-keep]').press('Enter');
        assert.match(await note.innerText(), /Storage is off.*Flowers in season/);
        await b.locator('[data-compare-keep]').press('Enter');
        assert.match(await note.innerText(), /Storage is off.*The listening room/);
        await select.selectOption('surf');
        await ready(dialog);
        assert.doesNotMatch(await note.innerText(), /listening room/);
        await b.locator('[data-compare-keep]').press('Enter');
        assert.match(await note.innerText(), /Storage is off.*Surf school/);
        await note.getByRole('button', {name: 'See plans'}).press('Enter');
        await page.waitForURL(origin + '/#website-plans');
        assert.equal(await page.locator('.kept-design').isVisible(), false);
    });
}


// The full matrix grows quadratically. Run it when the gallery or catalog
// changes with DESIGN_GALLERY_ALL_PAIRS=1 node --test tests/Browser/SignupFunnelTest.mjs.
function registerAllPairs({ environment, origin, storageKey }) {
    for (const width of [320, 768, 1200]) {
        test('Public design comparison checks every design pair at ' + width, async t => {
            const {page, responses} = await environment(t, {width, theme: width === 320 ? 'dark' : 'light'});
            await page.goto(origin);
            await page.locator('[data-gallery-toggle]').press('Enter');
            const cards = await page.locator('[data-start-design]').evaluateAll(list => list.map(el => ({
                key: el.dataset.startDesign,
                title: el.querySelector('strong').textContent,
                sections: el.dataset.sections.split(' ')
            })));
            const dialog = page.locator('.gallery-comparison');
            const jump = dialog.locator('[data-compare-jump]');
            const second = dialog.locator('[data-compare-side=B] select');
            let pairs = 0;
            let jumps = 0;
            for (const [i, a] of cards.slice(0, -1).entries()) {
                await page.getByRole('button', {name: 'Compare ' + a.title, exact: true}).press('Enter');
                await ready(dialog);
                if (width < 768) await dialog.locator('[data-compare-switch=B]').press('Enter');
                for (const b of cards.slice(i + 1)) {
                    const label = a.key + ' / ' + b.key;
                    if (await second.inputValue() !== b.key) {
                        await second.selectOption(b.key);
                        await ready(dialog);
                    }
                    const names = await dialog.locator('iframe').evaluateAll(frames =>
                        frames.map(f => f.contentDocument.querySelector('.brand').textContent));
                    assert.deepEqual(names, [a.title, b.title], label);
                    const shared = a.sections.filter(type => b.sections.includes(type));
                    const options = await jump.evaluate(el => [...el.options]
                        .filter(o => o.value && !o.hidden && !o.disabled).map(o => o.value));
                    assert.deepEqual(options.sort(), [...new Set(shared)].sort(), label);
                    for (const type of options) {
                        await jump.selectOption(type);
                        const positions = [a, b].map(card => card.sections.indexOf(type));
                        const visible = await dialog.locator('iframe').evaluateAll((frames, indices) =>
                            frames.map((frame, index) => {
                                const doc = frame.contentDocument;
                                const root = doc.documentElement;
                                const rect = doc.querySelectorAll('main [data-builder-block]')[indices[index]].getBoundingClientRect();
                                return rect.bottom > 0 && rect.top < root.clientHeight
                                    && root.scrollWidth <= root.clientWidth && !doc.referrer
                                    && [...doc.images].every(image => image.naturalWidth > 0);
                            }), positions);
                        assert.deepEqual(visible, [true, true], label + ' / ' + type);
                        jumps++;
                    }
                    assert.ok(await fits(dialog), label);
                    pairs++;
                }
                await dialog.locator('[data-compare-close]').press('Enter');
                await dialog.waitFor({state: 'hidden'});
            }
            assert.ok(cards.length >= 16);
            assert.equal(pairs, cards.length * (cards.length - 1) / 2);
            assert.equal(await page.evaluate(key => sessionStorage.getItem(key), storageKey), null);
            for (const response of responses) assert.deepEqual(response.state, responses[0].state);
            t.diagnostic(pairs + ' pairs and ' + jumps + ' section jumps at ' + width + 'px');
        });
    }
}
