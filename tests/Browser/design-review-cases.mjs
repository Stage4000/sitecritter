import assert from 'node:assert/strict';

const stored = page => page.evaluate(() => sessionStorage.getItem('sitecritter.start-design'));
const pick = (page, value) => page.evaluate(v => sessionStorage.setItem('sitecritter.start-design', v), value);
const ids = 'bakery.hero,surf.pricing,vinyl.facts,stay.content,flowers.form';
const botanical = 'pine.bands.editorial.roomy';
const journal = 'clay.light.editorial.roomy';
const ready = page => page.locator('main[data-review][data-ready]').waitFor();
const loaded = editor => editor.locator('[data-screen][aria-busy=false] iframe:visible').waitFor();
const focused = target => target.evaluate(el => el === document.activeElement);

export function registerDesignReviewCases({test, environment, origin, register, noOverflow}) {
    const flowers = origin + '/designs/flowers/review';
    const mixed = style => origin + '/designs/bakery/review?' + new URLSearchParams({design_sections: ids, design_style: style});

    test('Shared layout opens by keyboard in an independent tab and needs an explicit selection', async t => {
        const {page, requests} = await environment(t);
        await page.goto(origin);
        await pick(page, 'surf');
        await page.evaluate(() => Object.defineProperty(navigator, 'clipboard', {
            value: {writeText: async value => { window.lastCopied = value; }},
        }));
        await page.locator('[data-start-design=flowers]').press('Enter');
        const opener = page.locator('.gallery-nav [data-design-review-link]:enabled');
        await opener.press('Enter');
        const share = page.getByRole('dialog', {name: 'Share this layout'});
        assert.equal(await share.getByRole('textbox').inputValue(), flowers);
        assert.ok(await focused(share.locator('[data-copy]')));
        await page.keyboard.press('Enter');
        await share.getByText('Layout link copied.').waitFor();
        assert.equal(await page.evaluate(() => window.lastCopied), flowers);
        const [visitor] = await Promise.all([
            page.context().waitForEvent('page', {timeout: 5000}),
            share.getByRole('link', {name: 'Open review'}).press('Enter'),
        ]);
        visitor.setDefaultTimeout(5000);
        await ready(visitor);
        assert.equal(visitor.url(), flowers);
        assert.ok(await visitor.evaluate(() => window.opener === null && !document.referrer));
        assert.equal(await stored(visitor), null);
        await visitor.locator('[data-use-sample]').press('Enter');
        assert.equal(await stored(visitor), 'flowers');
        assert.ok(await focused(visitor.locator('.review-continue')));
        await visitor.close();
        await page.keyboard.press('Escape');
        assert.ok(await focused(opener));
        assert.equal(await stored(page), 'surf');
        assert.ok(requests.every(r => r.method === 'GET'));
    });

    test('Shared layout keeps a mixed page through signup and shares no private signup state', async t => {
        const {page} = await environment(t, {width: 390});
        const outside = [];
        page.on('request', request => {
            if (!new URL(request.url()).pathname.startsWith('/designs/')) {
                outside.push([request.url(), request.postData(), request.headers().referer]);
            }
        });
        await page.goto(mixed(botanical));
        await ready(page);
        const sample = page.frameLocator('.review-screen iframe');
        assert.equal(await sample.locator('a[href], form, script, iframe, .preview-banner').count(), 0);
        assert.deepEqual(await sample.locator('main [data-builder-block] :is(h1,h2)').allTextContents(),
            await page.locator('[data-review-section] span:last-child').allTextContents());
        assert.equal(await sample.locator('html').evaluate(el => getComputedStyle(el).getPropertyValue('--accent').trim()), '#10644c');
        await page.locator('[data-use-sample]').press('Space');
        assert.equal(await stored(page), 'bakery:' + ids + '~' + botanical);
        await page.locator('.review-continue').press('Enter');
        await page.waitForURL(origin + '/#website-plans');
        await page.getByRole('link', {name: 'Choose Starter'}).press('Enter');
        await page.waitForURL(origin + '/register?plan=22');
        const name = page.getByLabel('Business name', {exact: true});
        await name.fill('Private business');
        await page.getByRole('button', {name: 'Review layout'}).press('Enter');
        const editor = page.locator('.design-layout[open]');
        await editor.locator('[data-design-review-link]:enabled').press('Enter');
        assert.equal(await page.locator('.layout-link input').inputValue(), mixed(botanical));
        await page.keyboard.press('Escape');
        await page.keyboard.press('Escape');
        assert.equal(await name.inputValue(), 'Private business');
        assert.equal(page.url(), origin + '/register?plan=22');
        await register(page);
        await page.waitForURL(origin + '/catalog?plan=22#plan-22');
        assert.match(await page.locator('[data-signup-choice] .kept-design strong').innerText(), /5 custom sections/);
        assert.doesNotMatch(JSON.stringify(outside), /design_sections|design_style|bakery\.hero|pine\.bands/);
    });

    test('Shared layout distinguishes previewing, changing and replacing a suggestion', async t => {
        const {page, requests} = await environment(t, {width: 1200});
        await page.goto(mixed(botanical));
        await ready(page);
        await pick(page, 'surf');
        await page.locator('[data-mix-design=review]').press('Enter');
        const dialog = page.locator('.design-layout[open]');
        const share = dialog.locator('[data-design-review-link]');
        await loaded(dialog);
        await dialog.locator('[data-show-styles]').press('Enter');
        await dialog.locator('[data-compare-style]').press('Enter');
        await loaded(dialog);
        assert.ok(await share.isDisabled());
        assert.equal(await share.getAttribute('data-design-review-link'), '');
        await dialog.locator('[data-end-comparison]').press('Enter');
        await loaded(dialog);
        await dialog.getByRole('button', {name: 'Journal', exact: true}).press('Space');
        await loaded(dialog);
        assert.ok(await dialog.locator('[data-keep]').isHidden());
        await share.press('Enter');
        assert.equal(await page.locator('.layout-link input').inputValue(), mixed(journal));
        await page.keyboard.press('Escape');
        assert.ok(await focused(share));
        await dialog.getByRole('link', {name: 'Review changes'}).press('Enter');
        await page.waitForURL(mixed(journal));
        await ready(page);
        assert.equal(await stored(page), 'surf');
        const keep = page.locator('[data-use-sample]');
        await keep.press('Enter');
        assert.ok(await focused(page.locator('[data-back]')));
        await page.keyboard.press('Escape');
        assert.equal(await stored(page), 'surf');
        await keep.press('Enter');
        await pick(page, 'stay');
        await page.locator('[data-replace]').press('Enter');
        assert.equal(await stored(page), 'stay');
        assert.match(await page.locator('#review-guidance').innerText(), /changed/);
        await keep.press('Enter');
        await page.locator('[data-replace]').press('Enter');
        assert.equal(await stored(page), 'bakery:' + ids + '~' + journal);
        assert.ok(requests.every(r => r.method === 'GET'));
    });

    test('Shared layout allows manual copying if clipboard and tab storage are blocked', async t => {
        const {page} = await environment(t, {width: 320});
        await page.addInitScript(() => {
            Object.defineProperty(window, 'sessionStorage', {get() { throw new DOMException('Denied'); }});
            Object.defineProperty(navigator, 'clipboard', {value: {writeText: async () => { throw new DOMException('Denied'); }}});
        });
        await page.goto(mixed(journal));
        await ready(page);
        assert.ok(await page.locator('[data-use-sample]').isHidden());
        assert.match(await page.locator('#review-guidance').innerText(), /storage is off/);
        assert.ok(await page.locator('.review-continue').isVisible());
        await page.locator('.review-share').press('Enter');
        await page.locator('.layout-link [data-copy]').press('Enter');
        await page.getByText('Link selected. Use Copy on your device.').waitFor();
        const input = page.locator('.layout-link input');
        assert.ok(await focused(input));
        assert.equal(await input.evaluate(el => el.value.slice(el.selectionStart, el.selectionEnd)), mixed(journal));
        await noOverflow(page);
    });

    test('Shared layout rejects an unrelated sample, allows a retry and preserves the prior pick on a failed write', async t => {
        const {page, fixture} = await environment(t);
        const wrong = await fixture({method: 'GET', path: '/designs/flowers/preview', form: {}});
        await page.route('**/designs/bakery/preview*', route => route.fulfill({
            contentType: 'text/html', body: wrong.body,
        }), {times: 1});
        await page.goto(mixed(journal));
        const retry = page.locator('[data-retry-review]');
        await retry.waitFor();
        assert.equal(await page.locator('.review-screen iframe, [data-use-sample]:visible, .review-share:visible, [data-mix-design]:visible').count(), 0);
        await retry.press('Enter');
        await ready(page);
        await pick(page, 'flowers');
        await page.evaluate(() => { Storage.prototype.setItem = () => { throw new DOMException('Full'); }; });
        await page.locator('[data-use-sample]').press('Enter');
        await page.locator('[data-replace]').press('Enter');
        assert.match(await page.locator('#review-guidance').innerText(), /couldn’t keep/);
        assert.equal(await stored(page), 'flowers');
        assert.ok(await page.locator('.review-continue').isHidden());
    });

    test('Shared layout supports section navigation, phone to desktop previews and enlarged text', async t => {
        const {page} = await environment(t, {width: 1200});
        await page.goto(mixed(botanical));
        await ready(page);
        const frame = page.locator('.review-screen iframe');
        const outline = page.locator('[data-review-section]');
        await outline.nth(3).press('Enter');
        assert.ok(await frame.evaluate(el => el.contentWindow.scrollY > 0));
        for (const width of [390, 768, 1200]) {
            await page.locator('[data-view="' + width + '"]').press('Enter');
            assert.equal(await frame.evaluate(el => el.contentWindow.innerWidth), width);
            assert.equal(await outline.nth(3).getAttribute('aria-current'), 'location');
        }
        for (const [width, height, scale] of [[1200, 820, 1], [768, 880, 1.5], [640, 360, 1], [390, 780, 2], [320, 560, 2]]) {
            await page.setViewportSize({width, height});
            await page.emulateMedia({colorScheme: width === 390 ? 'dark' : 'light'});
            await page.evaluate(n => { document.documentElement.style.fontSize = n * 100 + '%'; }, scale);
            await page.waitForFunction(() => {
                const r = document.querySelector('.review-screen').getBoundingClientRect();
                const f = document.querySelector('.review-screen iframe').getBoundingClientRect();
                return f.height > 120 && f.right <= r.right + 1 && Math.abs(f.width - r.width) < 1;
            });
            await noOverflow(page);
            assert.ok(await page.locator('.review-bar,.review-info,.review-actions').evaluateAll(nodes =>
                nodes.every(el => el.scrollWidth <= el.clientWidth + 1)));
        }
        const select = page.getByLabel('Jump to section');
        await select.selectOption('0');
        assert.equal(await frame.evaluate(el => el.contentWindow.scrollY), 0);
        await select.selectOption('2');
        assert.equal(await outline.nth(2).getAttribute('aria-current'), 'location');
    });

    test('Shared layout follows browser appearance, keyboard shortcuts and a long mixed outline', async t => {
        // The OS appearance in this fixture is deliberately opposite to the saved preference.
        const {page} = await environment(t, {width: 1200, theme: 'dark'});
        await page.goto(flowers);
        await ready(page);
        assert.equal(await page.locator('html').getAttribute('data-bs-theme'), 'dark');
        await page.keyboard.press('Tab');
        assert.ok(await focused(page.getByRole('link', {name: 'Skip to layout actions'})));
        await page.keyboard.press('Enter');
        assert.ok(await focused(page.locator('#review-actions')));
        await page.keyboard.press('Tab');
        assert.ok(await focused(page.locator('[data-mix-design=review]')));
        await page.keyboard.press('Enter');
        const editor = page.locator('.design-layout[open]');
        await loaded(editor);
        await editor.locator('[data-add]').press('Enter');
        const middle = await editor.locator('.layout-options [data-swatch]').evaluateAll(nodes =>
            nodes.map(n => n.dataset.swatch).filter(id => !/\.(hero|form)$/.test(id)).slice(0, 28));
        assert.equal(middle.length, 28);
        const selection = ['flowers.hero', ...middle, 'flowers.form'].join(',');
        await page.goto(flowers + '?' + new URLSearchParams({design_sections: selection}));
        await ready(page);
        const outline = page.locator('[data-review-section]');
        assert.equal(await outline.count(), 30);
        await outline.last().press('Enter');
        assert.equal(await outline.last().getAttribute('aria-current'), 'location');
        assert.ok(await page.locator('.review-jump ol').evaluate(el => el.scrollTop > 0));
        await page.setViewportSize({width: 320, height: 650});
        assert.equal(await page.getByLabel('Jump to section').inputValue(), '29');
        await noOverflow(page);
        await page.locator('[data-use-sample]').press('Enter');
        assert.equal(await stored(page), 'flowers:' + selection);
    });

    test('Shared layout offers a readable sample and a working exit without JavaScript', async t => {
        const {page} = await environment(t, {javascript: false});
        await page.goto(flowers);
        assert.ok(await page.frameLocator('.review-screen iframe').locator('h1').isVisible());
        assert.ok(await page.locator('.review-browse').isVisible());
        assert.equal(await page.locator('.review-actions button:visible,.review-share:visible').count(), 0);
        const missing = await page.goto(flowers + '?design_sections=removed');
        assert.equal(missing.status(), 404);
        assert.equal(await page.locator('iframe').count(), 0);
        await page.getByRole('link', {name: 'Browse designs'}).press('Enter');
        await page.waitForURL(origin + '/#page-designs');
    });
}
