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

    for (const [key, labels] of [
        ['pilates', ['Room to move.', 'Find your class', 'We’ll set out a mat.', 'Your first visit', 'Which class caught your eye?']],
        ['gardens', ['A garden to linger in.', 'A path through the border', 'How much help do you need?', 'Before we break ground', 'Tell us about your garden']],
    ]) {
        test('Studio and garden starter keeps the full journey readable without scripts: ' + key, async t => {
            const {page, requests} = await environment(t, {width: 1200, javascript: false});
            await page.goto(origin + '/designs/' + key + '/preview');
            const blocks = page.locator('main > [data-builder-block]');
            assert.deepEqual(await blocks.evaluateAll(rows => rows.map(row =>
                row.querySelector('h1,h2').textContent.trim())), labels);
            assert.equal(await blocks.locator('img').count(), 2);
            for (const photo of await blocks.locator('img').all()) {
                await photo.scrollIntoViewIfNeeded();
                assert.ok((await photo.getAttribute('alt'))?.trim());
                assert.ok(await photo.evaluate(img => img.complete && img.naturalWidth > 0 && img.naturalHeight > 0));
            }
            for (const [width, px] of [[1200, 16], [768, 16], [390, 16], [320, 16], [320, 32], [1200, 32]]) {
                await page.setViewportSize({width, height: 900});
                await page.locator('html').evaluate((el, size) => { el.style.fontSize = size + 'px'; }, px);
                await noOverflow(page);
                const boxes = await blocks.evaluateAll(rows => rows.map(row => row.getBoundingClientRect().toJSON()));
                for (const [i, box] of boxes.entries()) {
                    assert.ok(box.height > 0 && (!i || boxes[i - 1].bottom <= box.top + 1));
                }
                if (key === 'pilates') {
                    const [photo, title, lead, copy, action] = await blocks.first().evaluate(hero =>
                        ['img', 'h1', '.lead', '.content-copy', '.button'].map(name => hero.querySelector(name).getBoundingClientRect().toJSON()));
                    assert.ok(title.bottom <= photo.top + 1 && lead.bottom <= copy.top + 1 && copy.bottom <= action.top + 1);
                    assert.ok(action.top - copy.bottom <= 3 * px, 'Keep the booking action next to its explanation');
                    if (width < 768) assert.ok(photo.bottom <= lead.top + 1);
                    else assert.ok(photo.right <= lead.left && photo.right <= action.left);
                }
            }
            assert.ok(requests.every(request => request.method === 'GET'));
        });
    }

    test('Bakery keeps each unit with its price and pickup answers accessible without scripts', async t => {
        const {page, requests} = await environment(t, {width: 1200, javascript: false});
        await page.goto(origin + '/designs/bakery/preview');
        const items = page.locator('[data-layout="section-pricing-cafe-counter-menu-folio"] article');
        const questions = page.locator('main .builder-faq-entries > details');
        assert.deepEqual(await items.locator('.builder-price-value').allTextContents(), ['$9', '$5', '$16']);
        assert.deepEqual(await items.locator('.builder-price-unit').allTextContents(), ['per loaf', 'each', 'for four']);
        assert.equal(await questions.count(), 4);
        for (const [width, size] of [[1200, 16], [768, 16], [320, 16], [320, 32], [1200, 32]]) {
            await page.setViewportSize({width, height: 900});
            await page.locator('html').evaluate((root, px) => { root.style.fontSize = px + 'px'; }, size);
            const rows = await items.evaluateAll(cards => cards.map(item => {
                const box = selector => item.querySelector(selector).getBoundingClientRect().toJSON();
                return {name: box('h3'), price: box('.builder-price-value'), unit: box('.builder-price-unit'),
                    copy: box('.content-copy'), row: item.getBoundingClientRect().toJSON()};
            }));
            for (const [i, {name, price, unit, copy, row}] of rows.entries()) {
                // Adjacent grid rows share a painted edge. Firefox serializes
                // bottom and top separately (a 1/8192 px difference at 1200).
                if (i) assert.ok(Math.round(rows[i - 1].row.bottom * 64) <= Math.round(row.top * 64));
                assert.ok(name.bottom <= copy.top && price.top >= row.top && unit.bottom <= row.bottom);
                if (width >= 768 && size === 16) {
                    assert.ok(name.right <= price.left && name.top < price.bottom && price.top < name.bottom);
                    assert.ok(price.bottom <= unit.top && Math.abs(price.right - unit.right) < 1);
                } else if (width === 320) {
                    assert.ok(name.bottom <= price.top && unit.bottom <= copy.top);
                }
            }
            const summary = questions.first().locator('summary');
            const hit = await summary.boundingBox();
            assert.ok(hit.height >= 44 && hit.width >= (await questions.first().boundingBox()).width - 4);
            await summary.click({position: {x: hit.width - 6, y: hit.height / 2}});
            assert.ok(await questions.first().locator('.content-copy').isVisible());
            await summary.press('Space');
            assert.equal(await questions.first().locator('.content-copy').isVisible(), false);
            await page.keyboard.press('Tab');
            assert.ok(await focused(questions.nth(1).locator('summary')));
            await page.keyboard.press('Enter');
            assert.ok(await questions.nth(1).locator('.content-copy').isVisible());
            await noOverflow(page);
            await page.keyboard.press('Space');
        }
        assert.ok(requests.every(request => request.method === 'GET'));
    });

    test('Stoneware prices keep their unit alongside the amount and align the three labels', async t => {
        const {page, requests} = await environment(t, {width: 1200, javascript: false});
        await page.goto(origin + '/designs/stoneware/preview');
        const labels = page.locator('[data-layout="section-pricing-photo-print-edition-three-labels"]');
        assert.deepEqual(await labels.locator('.builder-price-value').allTextContents(), ['$32', '$86', '$144']);
        assert.deepEqual(await labels.locator('.builder-price-unit').allTextContents(), ['each', 'each', 'per set']);
        for (const [width, size] of [[1200, 16], [768, 16], [320, 16], [320, 32], [1200, 32]]) {
            await page.setViewportSize({width, height: 900});
            await page.locator('html').evaluate((root, px) => { root.style.fontSize = px + 'px'; }, size);
            const cards = await labels.locator('article').evaluateAll(items => items.map(item => {
                const box = selector => item.querySelector(selector).getBoundingClientRect().toJSON();
                return {
                    card: item.getBoundingClientRect().toJSON(), amount: box('.builder-price-value'),
                    unit: box('.builder-price-unit'), body: box('.content-copy'),
                };
            }));
            for (const [index, {card, amount, unit, body}] of cards.entries()) {
                assert.ok(amount.right <= unit.left && amount.top < unit.bottom && unit.top < amount.bottom);
                assert.ok(Math.max(amount.bottom, unit.bottom) <= body.top && unit.right <= card.right);
                if (width >= 768 && size === 16) {
                    assert.equal(card.top, cards[0].card.top);
                    assert.equal(card.bottom, cards[0].card.bottom);
                    if (index) assert.ok(cards[index - 1].card.right <= card.left);
                } else if (index) assert.ok(cards[index - 1].card.bottom <= card.top);
            }
            await noOverflow(page);
        }
        assert.ok(requests.every(request => request.method === 'GET'));
    });

    test('Portrait sessions keep all three choices aligned and readable at double type', async t => {
        const {page, requests} = await environment(t, {width: 1200, javascript: false});
        await page.goto(origin + '/designs/portraits/preview');
        const sessions = page.locator('[data-layout="section-cards-photo-session-brief-service-docket"]');
        assert.deepEqual(await sessions.locator('h3').allTextContents(), ['The quick sit', 'Room to roam', 'A pair of pals']);
        for (const [width, size] of [[1200, 16], [768, 16], [320, 16], [320, 32], [1200, 32]]) {
            await page.setViewportSize({width, height: 900});
            await page.locator('html').evaluate((root, px) => { root.style.fontSize = px + 'px'; }, size);
            const layout = await sessions.evaluate(section => {
                const box = el => {
                    const {left, right, top, bottom, width} = el.getBoundingClientRect();
                    return {left, right, top, bottom, width};
                };
                return {
                    title: box(section.querySelector('h2')),
                    rows: [...section.querySelectorAll('article')].map(row => ({
                        row: box(row), title: box(row.querySelector('h3')), body: box(row.querySelector('.content-copy')),
                    })),
                };
            });
            assert.equal(layout.rows.length, 3);
            const first = layout.rows[0];
            if (width >= 768 && size === 16) assert.ok(layout.title.right <= first.row.left);
            else assert.ok(layout.title.bottom <= first.row.top);
            for (const [index, item] of layout.rows.entries()) {
                if (index) assert.ok(layout.rows[index - 1].row.bottom <= item.row.top);
                assert.equal(item.title.left, first.title.left);
                assert.equal(item.body.left, item.title.left);
                assert.ok(item.title.bottom <= item.body.top && item.body.bottom <= item.row.bottom + 1);
                if (size === 32 && width === 320) assert.ok(item.body.width > 240);
            }
            await noOverflow(page);
        }
        assert.ok(requests.every(request => request.method === 'GET'));
    });

    test('Dog portrait questions use the whole row and stay in reading order without scripts', async t => {
        const {page, requests} = await environment(t, {width: 1200, javascript: false});
        await page.goto(origin + '/designs/portraits/preview');
        const questions = page.locator('main .builder-faq-entries > details');
        const prompts = questions.locator('summary');
        assert.deepEqual(await prompts.allTextContents(), [
            'Does my dog need to sit on cue?', 'Can we have the studio to ourselves?', 'What should I pack?'
        ]);
        for (const width of [1200, 768, 320]) {
            await page.setViewportSize({width, height: 810});
            const rows = await questions.evaluateAll(items => items.map(item => {
                const row = item.getBoundingClientRect();
                const prompt = item.querySelector('summary').getBoundingClientRect();
                return {left: row.left, top: row.top, right: row.right, bottom: row.bottom,
                    hitWidth: prompt.width, hitHeight: prompt.height};
            }));
            for (const row of rows) {
                assert.ok(row.hitHeight >= 44);
                assert.ok(row.hitWidth >= row.right - row.left - 4, 'Full prompt at ' + width);
            }
            assert.equal(rows[1].left, rows[2].left);
            assert.equal(rows[1].right, rows[2].right);
            assert.ok(rows[1].bottom <= rows[2].top);
            if (width === 320) assert.ok(rows[0].bottom <= rows[1].top);
            else assert.ok(rows[0].right <= rows[1].left);
            await prompts.first().focus();
            for (let i = 0; i < rows.length; i++) {
                if (i) await page.keyboard.press('Tab');
                assert.ok(await focused(prompts.nth(i)));
                await page.keyboard.press('Enter');
                assert.ok(await questions.nth(i).locator('.content-copy').isVisible());
                await noOverflow(page);
                await page.keyboard.press('Space');
                assert.equal(await questions.nth(i).locator('.content-copy').isVisible(), false);
            }
        }
        assert.ok(requests.every(request => request.method === 'GET'));
    });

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

    test('Shared layout does not allow a dismissed copy to overwrite a newly opened design', async t => {
        const {page, requests} = await environment(t, {width: 390});
        await page.addInitScript(() => {
            window.pendingDesignCopies = [];
            Object.defineProperty(navigator, 'clipboard', {value: {writeText: value => new Promise((resolve, reject) => {
                window.pendingDesignCopies.push({
                    value,
                    finish: () => { window.copiedDesign = value; resolve(); },
                    deny: () => reject(new DOMException('Denied')),
                });
            })}});
        });
        await page.goto(origin);
        await page.locator('[data-start-design=flowers]').press('Enter');
        const viewer = page.locator('.gallery-viewer');
        const opener = viewer.locator('[data-design-review-link]:enabled');
        await opener.press('Enter');
        let share = page.getByRole('dialog', {name: 'Share this layout'});
        await share.locator('[data-copy]').press('Enter');
        await share.getByText('Copying…').waitFor();
        await page.keyboard.press('Escape');
        await share.waitFor({state: 'hidden'});
        await viewer.getByRole('button', {name: 'Next design'}).press('Enter');
        await opener.press('Enter');
        share = page.getByRole('dialog', {name: 'Share this layout'});
        const target = await share.getByRole('textbox').inputValue();
        assert.notEqual(target, flowers);
        const copy = share.locator('[data-copy]');
        await copy.press('Enter');
        assert.equal(await page.evaluate(() => window.pendingDesignCopies.length), 1, 'only one clipboard write across reopened dialogs');
        assert.match(await share.locator('[role=status]').innerText(), /previous copy.*progress/i);
        assert.ok(await focused(copy));
        await page.evaluate(() => window.pendingDesignCopies[0].finish());
        await copy.press('Enter');
        await share.getByText('Copying…').waitFor();
        assert.equal(await page.evaluate(() => window.pendingDesignCopies.length), 2);
        const open = share.getByRole('link', {name: 'Open review'});
        await open.focus();
        await page.evaluate(() => window.pendingDesignCopies[1].deny());
        await share.getByText('Copy unavailable. Select the link to copy it.').waitFor();
        assert.ok(await focused(open), 'late denial must not move focus from the visitor’s chosen action');
        assert.equal(await share.getByRole('textbox').inputValue(), target);
        await copy.press('Enter');
        await page.evaluate(() => window.pendingDesignCopies[2].finish());
        await share.getByText('Layout link copied.').waitFor();
        assert.equal(await page.evaluate(() => window.copiedDesign), target);
        assert.ok(await focused(copy));
        assert.ok(requests.every(r => r.method === 'GET'));
        await noOverflow(page);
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

    test('Shared layout compares the same sample at two widths and follows either screen without another request', async t => {
        const {page, requests} = await environment(t, {width: 1440});
        await page.goto(mixed(botanical));
        await ready(page);
        const outline = page.locator('[data-review-section]');
        const toggle = page.getByRole('button', {name: 'Compare desktop and phone'});
        await outline.nth(1).press('Enter');
        const count = requests.length;
        await toggle.press('Enter');
        const wide = page.locator('iframe[title="Desktop sample"]');
        const phone = page.locator('.review-phone[aria-busy=false] iframe');
        await phone.waitFor();
        assert.equal(await phone.getAttribute('sandbox'), 'allow-same-origin');
        assert.equal(await phone.getAttribute('referrerpolicy'), 'no-referrer');
        assert.equal(await phone.getAttribute('src'), null);
        const content = page.frameLocator('.review-phone iframe');
        assert.equal(await content.locator('script,form,iframe,object,embed,a[href],.preview-banner').count(), 0);
        assert.deepEqual(await content.locator('main [data-builder-block] :is(h1,h2)').allTextContents(),
            await outline.locator('span:last-child').allTextContents());
        const screenWidth = el => el.contentWindow.innerWidth;
        const offset = el => el.contentWindow.scrollY;
        assert.equal(await wide.evaluate(screenWidth), 1200);
        assert.equal(await phone.evaluate(screenWidth), 390);
        assert.ok(await phone.evaluate(offset) > 0);
        assert.equal(await outline.nth(1).getAttribute('aria-current'), 'location');
        await page.getByLabel('Desktop width').selectOption('1440');
        await page.getByLabel('Phone width').selectOption('320');
        assert.equal(await wide.evaluate(screenWidth), 1440);
        assert.equal(await phone.evaluate(screenWidth), 320);
        await phone.evaluate(el => el.contentWindow.scrollTo(0, 0));
        await page.waitForFunction(() => document.querySelector('.review-screen iframe').contentWindow.scrollY === 0);
        assert.equal(await outline.first().getAttribute('aria-current'), 'location');
        await wide.evaluate(el => el.contentWindow.scrollTo(0, el.contentDocument.documentElement.scrollHeight));
        await page.waitForFunction(() => {
            const root = document.querySelector('.review-phone iframe').contentDocument.scrollingElement;
            return root.scrollHeight - root.scrollTop - root.clientHeight <= 1;
        });
        assert.equal(await outline.last().getAttribute('aria-current'), 'location');
        await outline.nth(2).press('Enter');
        await toggle.press('Enter');
        assert.equal(await outline.nth(2).getAttribute('aria-current'), 'location');
        assert.equal(await page.locator('iframe').count(), 1);
        assert.equal(await stored(page), null);
        assert.equal(requests.length, count);
        await page.locator('[data-use-sample]').press('Enter');
        assert.equal(await stored(page), 'bakery:' + ids + '~' + botanical);
    });

    test('Stoneware ordering stays in sequence across the desktop fold and phone view', async t => {
        const {page, requests} = await environment(t, {width: 1440});
        await page.goto(origin + '/designs/stoneware/review');
        await ready(page);
        const frame = page.frameLocator('iframe[title="Sample website"]');
        const steps = frame.locator('#section-stoneware-process ol > li');
        assert.deepEqual(await steps.locator('h3').allTextContents(),
            ['Make a wish list', 'See the actual pieces', 'Collect at the workshop']);
        for (const width of [1200, 390, 768]) {
            await page.locator('[data-view="' + width + '"]').press('Enter');
            const positions = await steps.evaluateAll(items => items.map(item => {
                const {top, left, bottom, right} = item.getBoundingClientRect();
                return {top, left, bottom, right, overflow: item.scrollWidth - item.clientWidth};
            }));
            assert.ok(positions.every(p => p.left >= 0 && p.right <= width && p.overflow <= 1));
            for (const [i, current] of positions.slice(1).entries()) {
                const previous = positions[i];
                if (width === 390) {
                    assert.ok(current.top >= previous.bottom);
                    assert.equal(current.left, previous.left);
                } else {
                    assert.equal(current.top, previous.top);
                    assert.ok(current.left >= previous.right);
                }
            }
        }
        assert.ok(requests.every(request => request.method === 'GET'));
    });

    test('Shared layout comparison changes screens on phones, keeps the outline and fits enlarged text', async t => {
        const {page} = await environment(t, {width: 390, theme: 'dark'});
        await page.goto(mixed(journal));
        await ready(page);
        await page.getByLabel('Jump to section').selectOption('2');
        await page.locator('[data-view="390"]').press('Enter');
        const toggle = page.locator('[data-compare-sizes]');
        await toggle.press('Enter');
        await page.locator('.review-phone[aria-busy=false] iframe').waitFor();
        for (const [width, height, scale] of [[320, 650, 1], [390, 770, 2], [535, 320, 2], [768, 950, 1], [640, 360, 1], [320, 600, 2]]) {
            await page.setViewportSize({width, height});
            await page.evaluate(s => { document.documentElement.style.fontSize = s * 100 + '%'; }, scale);
            await page.emulateMedia({forcedColors: height === 360 ? 'active' : 'none'});
            for (const side of ['wide','phone']) {
                await page.locator('[data-screen-choice=' + side + ']').press('Enter');
                const frame = page.locator('.review-screen iframe:visible');
                assert.equal(await frame.count(), 1);
                assert.equal(await frame.evaluate(el => el.contentWindow.innerWidth), side === 'phone' ? 390 : 1200);
                assert.equal(await page.locator('.review-jump select').inputValue(), '2');
                assert.ok(await frame.evaluate(el => el.contentWindow.scrollY > 0));
                assert.ok(await frame.evaluate(el => el.getBoundingClientRect().height >= 110), 'Visible sample at ' + width);
                await noOverflow(page);
                assert.deepEqual(await page.locator('.review-comparison,.review-switch,.review-stage,.review-bar').evaluateAll(
                    list => list.filter(el => el.scrollWidth > el.clientWidth + 1).map(el => el.className)), []);
            }
        }
        await toggle.press('Enter');
        assert.equal(await page.locator('[data-view="390"]').getAttribute('aria-pressed'), 'true');
        assert.equal(await stored(page), null);
    });

    for (const direction of ['wide to compact','compact to wide']) {
        test('Shared layout comparison preserves keyboard context resizing ' + direction, async t => {
            const compact = direction === 'compact to wide';
            const {page, requests} = await environment(t,{width:compact?390:1440,theme:'dark'});
            await page.goto(mixed(botanical));
            await ready(page);
            await pick(page,'surf');
            const outline=page.locator('[data-review-section]');
            const compare=page.locator('[data-compare-sizes]');
            const phoneWidth=page.locator('[data-sample-width=phone]');
            const phoneSwitch=page.locator('[data-screen-choice=phone]');
            const wideWidth=page.locator('[data-sample-width=wide]');
            const stage=page.locator('.review-stage');
            if(compact) await page.getByLabel('Jump to section').selectOption('2');
            else await outline.nth(2).press('Enter');
            await compare.press('Enter');
            await page.locator('.review-phone[aria-busy=false] iframe').waitFor({state:'attached'});
            if(compact) await phoneSwitch.press('Enter');
            else await phoneWidth.selectOption('320');
            const disappearing=compact?phoneSwitch:phoneWidth;
            const replacement=compact?phoneWidth:phoneSwitch;
            const count=requests.length;
            const side=await stage.getAttribute('data-side');
            await disappearing.focus();assert.ok(await focused(disappearing));
            await page.setViewportSize({width:compact?1440:390,height:850});
            await disappearing.waitFor({state:'hidden'});await replacement.waitFor({state:'visible'});
            await page.evaluate(()=>new Promise(resolve=>requestAnimationFrame(()=>requestAnimationFrame(resolve))));
            assert.equal(await replacement.evaluate(node=>document.activeElement===node),true,
                'Focus follows the visible corresponding control instead of '+await page.evaluate(()=>document.activeElement?.tagName));
            assert.equal(await stage.getAttribute('data-side'),side);
            assert.equal(await outline.nth(2).getAttribute('aria-current'),'location');
            assert.equal(await page.locator('iframe').count(),2);
            assert.equal(await phoneWidth.inputValue(),compact?'390':'320');
            if(!compact) {
                await wideWidth.waitFor({state:'visible'});
                await wideWidth.focus();
                await page.setViewportSize({width:1440,height:850});
                await page.evaluate(()=>new Promise(resolve=>requestAnimationFrame(()=>requestAnimationFrame(resolve))));
                assert.ok(await focused(wideWidth),'A control that stays visible keeps focus');
                await phoneWidth.focus();
                await page.evaluate(()=>document.activeElement.blur());
                await page.setViewportSize({width:390,height:850});
                await page.evaluate(()=>new Promise(resolve=>requestAnimationFrame(()=>requestAnimationFrame(resolve))));
                assert.equal(await page.evaluate(()=>document.activeElement===document.body),true,
                    'An intentional blur does not become a focus restoration request');
                await page.setViewportSize({width:1440,height:850});

            }
            await compare.focus();
            await page.setViewportSize({width:390,height:850});
            await page.evaluate(()=>new Promise(resolve=>requestAnimationFrame(()=>requestAnimationFrame(resolve))));
            assert.ok(await focused(compare),'Resizing never steals focus from a visible toolbar control');
            assert.equal(await compare.getAttribute('aria-pressed'),'true');
            assert.equal(await stored(page),'surf');
            assert.equal(requests.length,count);
            await noOverflow(page);
        });
    }

    test('Shared layout abandons an unavailable phone preview and can compare again without changing a prior pick', async t => {
        const {page} = await environment(t, {width: 1440});
        await page.goto(flowers);
        await ready(page);
        await pick(page, 'surf');
        await page.evaluate(() => {
            const setter = Object.getOwnPropertyDescriptor(HTMLIFrameElement.prototype, 'srcdoc');
            Object.defineProperty(HTMLIFrameElement.prototype, 'srcdoc', {...setter, set() {
                Object.defineProperty(HTMLIFrameElement.prototype, 'srcdoc', setter);
                setter.set.call(this, '<main>Unavailable</main>');
            }});
        });
        const toggle = page.locator('[data-compare-sizes]');
        await toggle.press('Enter');
        await page.getByText(/Phone preview unavailable/).waitFor();
        assert.ok(await focused(toggle));
        assert.equal(await page.locator('.review-screen iframe').count(), 1);
        assert.equal(await toggle.getAttribute('aria-pressed'), 'false');
        await toggle.press('Enter');
        await page.locator('.review-phone[aria-busy=false] iframe').waitFor();
        assert.doesNotMatch(await page.locator('#review-guidance').innerText(), /unavailable/);
        await page.locator('[data-view=fit]').press('Enter');
        assert.equal(await stored(page), 'surf');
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

    test('Shared layout keeps a full sample and reachable exit when resized without scripts', async t => {
        const {page, requests} = await environment(t, {width: 1440, javascript: false});
        await page.goto(flowers);
        const frame = page.locator('.review-screen iframe');
        const exit = page.locator('.review-browse');
        assert.equal(await frame.getAttribute('sandbox'), 'allow-same-origin');
        const count = requests.length;
        for (const [width, height] of [[390, 850], [850, 390], [320, 640], [1440, 900]]) {
            await page.setViewportSize({width, height});
            await page.waitForFunction(() => {
                const frame = document.querySelector('.review-screen iframe').getBoundingClientRect();
                const info = document.querySelector('.review-info').getBoundingClientRect();
                return frame.height > 120 && (innerWidth < 535
                    ? frame.width >= innerWidth - 40 && info.top >= frame.bottom
                    : frame.width > 320 && info.left >= frame.right);
            });
            await noOverflow(page);
            await exit.focus();
            assert.ok(await focused(exit));
            assert.ok(await exit.evaluate(link => {
                const box = link.getBoundingClientRect();
                return box.left >= 0 && box.right <= innerWidth && box.top >= 0 && box.bottom <= innerHeight;
            }));
        }
        assert.equal(requests.length, count);
        await exit.press('Enter');
        await page.waitForURL(origin + '/#page-designs');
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
