import {homepageSectionCases} from './builder-homepage-section-cases.mjs';
import assert from 'node:assert/strict';
import {test} from 'node:test';
import {sitePersonalizationCases} from './builder-site-personalization-cases.mjs';
import {homepageEntryCases} from './homepage-setup-entry-cases.mjs';
import {publish, registerBuilderOwner} from './builder-starter-journey.mjs';

const headline = 'Saturday letters & pastry';
const mix = 'bakery:bakery.hero,rooms.pricing,gardens.content,pilates.form~pine.frame.feature.roomy';

async function checkLayout(guide) {
    assert.ok(await guide.evaluate(el => [el, ...el.querySelectorAll('.hg-bar, .hg-scroll, .hg-tools, footer')]
        .every(node => node.scrollWidth <= node.clientWidth + 1)));
    assert.equal(await guide.locator('[data-expand]').evaluate(button => {
        const label = document.createRange();
        label.selectNodeContents(button);
        return label.getClientRects().length;
    }), 1, 'Expand fits on one line at the selected text size');
    const preview = guide.frameLocator('iframe:visible');
    assert.ok(await preview.locator('html').evaluate(el => el.scrollWidth <= el.clientWidth + 1));
    assert.equal(await preview.locator('script, form, a[href], [contenteditable]').count(), 0);
}

export function homepageGuideCases({getBrowser, root, origin}) {
    homepageSectionCases({getBrowser, root, origin, checkLayout});
    test('Guided setup cancels a late handoff check and can retry a failed one without losing contact edits',
        {timeout: 45000}, async t => {
            const {page} = await registerBuilderOwner(t, getBrowser(), root, origin, 'Studio Editions');
            await page.getByRole('button', {name: 'Guided setup'}).press('Enter');
            const guide = page.getByRole('dialog', {name: 'Homepage setup'});
            const next = guide.locator('[data-next]:enabled');
            await next.press('Enter');
            await next.press('Enter');
            const thanks = guide.getByLabel('Thank you message');
            await thanks.fill('First version');
            await next.waitFor();
            // Delay the parsed reply, after the request completed, so aborting transport is not sufficient.
            await page.evaluate(() => {
                const send = window.fetch;
                window.fetch = async (...args) => {
                    const response = await send(...args);
                    if (args[1]?.body?.get?.('operation') !== 'check') return response;
                    window.fetch = send;
                    const data = await response.json();
                    response.json = () => new Promise(resolve => { window.releaseCheck = () => resolve(data); });
                    return response;
                };
            });
            await next.press('Enter');
            await page.waitForFunction(() => Boolean(window.releaseCheck));
            await thanks.fill('Please keep this version');
            await page.evaluate(() => window.releaseCheck());
            await next.waitFor();
            assert.equal(await thanks.inputValue(), 'Please keep this version');
            await page.route('**/homepage/prepare', route => route.abort(), {times: 1});
            await next.press('Enter');
            const retry = guide.getByRole('button', {name: 'Try again'});
            await retry.waitFor();
            assert.ok(await retry.evaluate(el => el === document.activeElement));
            assert.ok(await guide.getByRole('link', {name: 'Review pages in a new tab'}).isHidden());
            assert.equal(await thanks.inputValue(), 'Please keep this version');
            await retry.press('Enter');
            await next.press('Enter');
            await page.locator('dialog.visual-editor[open]').waitFor();
            const blocks = JSON.parse(await page.locator('[data-stack-input]').inputValue());
            assert.equal(blocks.at(-1).success_message, 'Please keep this version');
        });

    test('Guided setup collects only the current edits after a lost preview at 320px',
        {timeout: 45000}, async t => {
            const {page} = await registerBuilderOwner(t, getBrowser(), root, origin, 'River Studio');
            await page.setViewportSize({width: 320, height: 844});
            await page.emulateMedia({colorScheme: 'dark'});
            await page.evaluate(() => { document.documentElement.style.fontSize = '200%'; });
            await page.getByRole('button', {name: 'Guided setup'}).press('Enter');
            const guide = page.getByRole('dialog', {name: 'Homepage setup'});
            const next = guide.locator('[data-next]:enabled');
            await next.press('Enter');
            await guide.getByLabel('Headline', {exact: true}).fill('Other opening');
            await next.waitFor();
            await guide.locator('[data-back]').press('Enter');
            await guide.locator('[data-design="rooms"]').press('Enter');
            await next.press('Enter');
            await guide.getByLabel('Headline', {exact: true}).fill('Our river cottage');
            const action = guide.locator('[data-field="destination"]');
            await action.selectOption('email');
            await guide.getByLabel('Public email address').fill('previous@example.invalid');
            await action.selectOption('contact');
            await guide.getByRole('button', {name: /Edit sample sections/}).press('Enter');
            const price = guide.getByRole('group', {name: 'Package 1'}).getByLabel('Price', {exact: true});
            await next.waitFor();
            await page.route('**/homepage/prepare', route => route.abort(), {times: 1});
            await price.fill('$193');
            const collect = guide.getByRole('button', {name: 'Collect edits'});
            await collect.press('Enter');
            const dialog = page.getByRole('dialog', {name: 'Your edits'});
            const text = dialog.getByLabel('Text to keep');
            assert.match(await text.inputValue(), /^Headline\nOur river cottage\n\n[^·\n]+ · Package 1 · Price\n\$193$/);
            assert.ok(await dialog.evaluate(el => el.scrollWidth <= el.clientWidth + 1));
            const done = dialog.getByRole('button', {name: 'Done'});
            assert.equal(await done.evaluate(button => {
                const label = document.createRange();
                label.selectNodeContents(button);
                return label.getClientRects().length;
            }), 1);
            const captures = process.env.BUILDER_TEMPLATE_PREVIEW_SCREENSHOTS;
            if (captures) await page.screenshot({path: captures + '/collect-edits-320.png'});
            await text.press('ArrowLeft');
            await dialog.getByRole('button', {name: 'Select all text'}).press('Enter');
            assert.ok(await text.evaluate(el => document.activeElement === el
                && el.selectionStart === 0 && el.selectionEnd === el.value.length));
            await text.press('Escape');
            await dialog.waitFor({state: 'hidden'});
            assert.ok(await collect.evaluate(el => el === document.activeElement));
            assert.equal(await guide.locator('.hg-recovery textarea').inputValue(), '');
            await page.keyboard.press('Enter');
            assert.match(await text.inputValue(), /Package 1 · Price\n\$193$/);

            // Take the next keyboard focus stop between Done and the queued
            // close event, even on a browser that normally processes it first.
            const retry = guide.getByRole('button', {name: 'Try again'});
            const closing = await done.evaluateHandle(button => {
                const panel = button.closest('dialog');
                const control = panel.parentElement.querySelector('[data-retry]');
                button.addEventListener('click', () => {
                    if (!panel.open) control.focus();
                }, {once: true});
                return {closed: new Promise(resolve => panel.addEventListener('close', () => resolve(), {once: true}))};
            });
            await done.press('Enter');
            await dialog.waitFor({state: 'hidden'});
            await closing.evaluate(state => state.closed);
            await closing.dispose();
            assert.ok(await retry.evaluate(el => el === document.activeElement), 'Keep focus on retry after Done');
            assert.equal(await guide.locator('.hg-recovery textarea').inputValue(), '');
            await retry.press('Enter');
            await next.waitFor();
            assert.equal(await price.inputValue(), '$193');
            assert.ok(await collect.isHidden());
        });

    test('Guided setup keeps writing after another tab saves the first homepage', {timeout: 45000}, async t => {
        const {page, base} = await registerBuilderOwner(t, getBrowser(), root, origin, 'Manuscript Studio');
        await page.setViewportSize({width: 390, height: 844});
        await page.getByRole('button', {name: 'Guided setup'}).press('Enter');
        const guide = page.getByRole('dialog', {name: 'Homepage setup'});
        const next = guide.locator('[data-next]:enabled');
        await next.press('Enter');
        await guide.getByLabel('Headline', {exact: true}).fill('Paper and pencil studio');
        await next.press('Enter');
        const phone = guide.getByRole('checkbox', {name: 'Include an optional phone number'});
        const includePhone = !(await phone.isChecked());
        await phone.press('Space');
        assert.equal(await phone.isChecked(), includePhone);
        await guide.getByLabel('Thank you message').fill('We received your writing.');
        await next.waitFor();
        const collect = guide.getByRole('button', {name: 'Collect edits'});
        await collect.press('Enter');
        const recovery = page.getByRole('dialog', {name: 'Your edits'});
        const text = recovery.getByLabel('Text to keep');
        const earlier = await text.inputValue();
        assert.match(earlier, /Paper and pencil studio/);
        await recovery.getByRole('button', {name: 'Done'}).press('Enter');
        await recovery.waitFor({state: 'hidden'});
        assert.ok(await collect.evaluate(el => document.activeElement === el));
        const tab = page.context().waitForEvent('page');
        await page.evaluate(() => { window.open(location.href, '_blank', 'noopener'); });
        const another = await tab;
        another.setDefaultTimeout(6500);
        try {
            await another.waitForURL(origin + base);
            const start = another.locator('[data-page-design="vinyl"] [data-use-design]');
            await start.press('Enter');
            const editor = another.locator('dialog.visual-editor[open]');
            await editor.frameLocator('[data-canvas-preview][aria-busy=false] iframe:visible').locator('.hero').waitFor();
            await editor.locator('[data-canvas-save]').press('Enter');
            await another.waitForURL(/\/builder\/pages\/\d+#design/);
            await another.locator('dialog.visual-editor[open]').waitFor();
        } finally {
            await another.close();
        }
        const attempts = [];
        page.on('request', req => {
            if (req.url().includes('/homepage/prepare')) attempts.push(new URLSearchParams(req.postData()).get('operation'));
        });
        const blocked = page.waitForResponse(r => r.url().includes('/homepage/prepare') && r.status() === 409);
        await next.press('Enter');
        await blocked;
        const link = guide.getByRole('link', {name: 'Review pages in a new tab'});
        await link.waitFor();
        assert.equal(page.url(), origin + base);
        assert.ok(await link.evaluate(el => document.activeElement === el));
        assert.match(await guide.getByRole('alert').textContent(), /copy your writing/);
        assert.equal(await guide.getByLabel('Thank you message').inputValue(), 'We received your writing.');
        assert.deepEqual(attempts, ['check']);
        await collect.press('Enter');
        assert.equal(await text.inputValue(), earlier);
        assert.equal(await text.inputValue(), 'Headline\nPaper and pencil studio\n\nInclude an optional phone number\n'
            + (includePhone ? 'Yes' : 'No') + '\n\nThank you message\nWe received your writing.');
        assert.ok(await text.evaluate(el => document.activeElement === el && el.readOnly
            && el.selectionStart === 0 && el.selectionEnd === el.value.length));
        await text.press('Escape');
        await recovery.waitFor({state: 'hidden'});
        assert.ok(await collect.evaluate(el => document.activeElement === el));
        assert.equal(await page.locator('.hg-recovery textarea').inputValue(), '');
        const review = page.context().waitForEvent('page');
        await link.press('Enter');
        const pages = await review;
        try {
            await pages.waitForURL(origin + base);
            assert.equal(await pages.evaluate(() => window.opener), null);
            assert.equal(await pages.getByRole('button', {name: 'Guided setup'}).count(), 0);
        } finally {
            await pages.close();
        }
        await guide.locator('[data-back]').press('Enter');
        assert.equal(await guide.getByLabel('Headline', {exact: true}).inputValue(), 'Paper and pencil studio');
        await next.press('Enter');
        assert.equal(await guide.getByLabel('Thank you message').inputValue(), 'We received your writing.');
        assert.equal(await guide.locator('[data-next]').isDisabled(), true);
        assert.deepEqual(attempts, ['check']);
        assert.doesNotMatch(await page.evaluate(() => JSON.stringify([sessionStorage, localStorage])), /Paper and pencil studio/);
        assert.equal(await page.evaluate(() => !window.dispatchEvent(new Event('beforeunload', {cancelable: true}))), true);
    });
    for (const width of [320, 1440]) test('Homepage search never advances a hidden design and recovers writing at ' + width,
        {timeout: 45000}, async t => {
            const {page} = await registerBuilderOwner(t, getBrowser(), root, origin, 'Paper Studio');
            await page.setViewportSize({width, height: 820});
            await page.emulateMedia({colorScheme: width === 320 ? 'dark' : 'light'});
            if (width === 320) await page.evaluate(() => { document.documentElement.style.fontSize = '200%'; });
            await page.getByRole('button', {name: 'Guided setup'}).press('Enter');
            const guide = page.getByRole('dialog', {name: 'Homepage setup'});
            const search = guide.getByRole('searchbox');
            const advance = guide.locator('[data-next]:enabled');
            const selected = guide.locator('[data-design][aria-checked=true]');
            const visible = guide.locator('[data-design]:visible');
            const results = () => visible.evaluateAll(buttons => buttons.map(button => button.dataset.design));
            const headline = guide.getByLabel('Headline', {exact: true});
            await advance.press('Enter');
            await headline.fill('Our first arrangement');
            await advance.waitFor();
            await guide.locator('[data-back]').press('Enter');
            const initial = await selected.getAttribute('data-design');
            for (const [words, key] of [['hotel rates', 'rooms'], ['mechanic', 'workshop'], ['ÉDITOR office', 'office-hours']]) {
                await search.fill(words);
                assert.deepEqual(await results(), [key]);
                assert.equal(await selected.getAttribute('data-design'), initial);
                assert.equal(await selected.isHidden(), true);
                assert.match(await guide.locator('.hg-results').textContent(), /Still previewing/);
            }
            await checkLayout(guide);
            const inView = await visible.evaluate(button => {
                const pane = button.closest('.hg-scroll').getBoundingClientRect();
                const card = button.getBoundingClientRect();
                return card.top >= pane.top && card.top + 44 <= pane.bottom;
            });
            assert.ok(inView, 'the first matching card has a visible tap target while the search is focused');
            const captures = process.env.BUILDER_TEMPLATE_PREVIEW_SCREENSHOTS;
            if (captures) await page.screenshot({path: captures + '/filtered-designs-' + width + '.png'});
            await search.fill('unlikely no such xxyyzz');
            assert.deepEqual(await results(), []);
            await search.press('Enter');
            assert.equal(await search.isVisible(), true);
            await checkLayout(guide);
            await guide.getByRole('button', {name: 'Show my pick'}).press('Enter');
            assert.equal(await search.inputValue(), '');
            assert.ok(await selected.evaluate(el => el === document.activeElement));
            await advance.press('Enter');
            assert.equal(await headline.inputValue(), 'Our first arrangement');
            await guide.locator('[data-back]').press('Enter');
            await search.fill('writer chapter');
            await search.press('Escape');
            assert.equal(await search.inputValue(), '');
            assert.ok(await selected.evaluate(el => el === document.activeElement));
            await search.fill('office hours');
            await guide.getByRole('button', {name: 'Preview match'}).press('Enter');
            assert.ok(await selected.evaluate(el => el === document.activeElement));
            assert.equal(await search.isVisible(), true);
            assert.equal(await selected.getAttribute('data-design'), 'office-hours');
            await advance.press('Enter');
            assert.equal(await headline.inputValue(), 'Read it with an editor.');
            if (captures) await page.screenshot({path: captures + '/editorial-opening-' + width + '.png'});
            await guide.locator('[data-back]').press('Enter');
            await search.fill('florist');
            await search.press('Tab');
            await page.keyboard.press('Space');
            await advance.press('Enter');
            assert.equal(await headline.inputValue(), 'Our first arrangement');
            assert.doesNotMatch(await page.evaluate(() => JSON.stringify([sessionStorage, localStorage])), /xxyyzz|Our first arrangement/);
        });

    homepageEntryCases({getBrowser, root, origin});
    sitePersonalizationCases({getBrowser, root, origin});
    for (const [width, colorScheme] of [[320, 'dark'], [768, 'light'], [1200, 'light']]) {
        test('Homepage guide keeps a mixed design from registration to checked output at ' + width, {timeout: 60000}, async t => {
            const {page, call, base} = await registerBuilderOwner(t, getBrowser(), root, origin, 'Mill Studio');
            await page.setViewportSize({width, height: 800});
            await page.emulateMedia({colorScheme});
            await page.evaluate(value => sessionStorage.setItem('sitecritter.start-design', value), mix);
            await page.reload();
            const requests = [];
            page.on('request', request => requests.push([request.method(), request.url()]));
            const start = page.getByRole('button', {name: 'Guided setup'});
            const shortcut = page.locator('[data-use-kept]');
            const direct = await shortcut.getAttribute('href');
            assert.ok(direct.includes('design_sections='));
            await start.press('Enter');
            const guide = page.getByRole('dialog', {name: 'Homepage setup'});
            const ready = () => guide.locator('[data-next]:enabled').waitFor();
            const advance = async () => {
                await ready();
                await guide.locator('[data-next]').press('Enter');
            };
            const preview = guide.frameLocator('iframe:visible');
            await ready();
            assert.equal(await guide.locator('[data-kept][aria-checked=true]').getAttribute('data-design'), 'bakery');
            assert.equal(await preview.locator('[data-builder-block]').count(), 4);
            await checkLayout(guide);
            await guide.getByRole('button', {name: 'Expand', exact: true}).press('Enter');
            await page.keyboard.press('Escape');
            await guide.getByRole('button', {name: 'Expand', exact: true}).waitFor();
            await advance();
            const heading = guide.getByLabel('Headline');
            await heading.fill(headline);
            await guide.getByLabel('Button text', {exact: true}).fill('Find a class');
            await ready();
            await preview.getByRole('heading', {name: headline}).waitFor();
            await guide.locator('[data-back]').press('Enter');
            const search = guide.getByRole('searchbox');
            await search.fill('florist');
            await search.press('Enter');
            await ready();
            assert.equal(await guide.locator('[data-design][aria-checked=true]').getAttribute('data-design'), 'flowers');
            await search.fill('');
            await search.press('Tab');
            assert.equal(await page.evaluate(() => document.activeElement.dataset.design), 'flowers');
            await page.keyboard.press('ArrowLeft');
            assert.ok(await guide.locator('[data-kept]').evaluate(el => document.activeElement === el));
            await advance();
            assert.equal(await heading.inputValue(), headline);
            await advance();
            await guide.getByLabel('Form heading').fill('Choose your workshop');
            await guide.getByLabel('Include an optional phone number').press('Space');
            await guide.getByLabel('Thank you message').fill('Thank you for making time for art.');
            await ready();
            await checkLayout(guide);
            assert.equal(await preview.locator('#contact').evaluate(node => node.getBoundingClientRect().top < innerHeight), true);
            assert.equal(await shortcut.getAttribute('href'), direct);
            assert.ok(requests.filter(([method]) => method === 'POST').every(([, url]) => url === origin + base + '/homepage/prepare'));
            assert.doesNotMatch(await page.evaluate(() => JSON.stringify([sessionStorage, localStorage])), /Saturday letters|making time for art/);
            await advance();
            const editor = page.locator('dialog.visual-editor[open]');
            await editor.frameLocator('[data-canvas-preview][aria-busy=false] iframe:visible').getByRole('heading', {name: headline}).waitFor();
            assert.equal(page.url(), origin + base + '/homepage/prepare#design');
            assert.equal(await page.locator('#builder-editor-form').getAttribute('data-unsaved'), 'true');
            assert.equal(await page.evaluate(() => !window.dispatchEvent(new Event('beforeunload', {cancelable: true}))), true);
            const stack = JSON.parse(await page.locator('[data-stack-input]').inputValue());
            assert.deepEqual(stack.map(block => block.type), ['hero', 'pricing', 'content', 'form']);
            assert.equal(stack[3].collect_phone, true);
            assert.equal(stack[3].choice.options[1], 'Morning flow');
            assert.equal(stack[3].success_message, 'Thank you for making time for art.');
            assert.equal(await page.locator('#is_homepage').isChecked(), true);
            assert.equal(await page.locator('#builder-page-slug').inputValue(), '/');
            await editor.locator('[data-canvas-save]').press('Enter');
            await page.waitForURL(/\/builder\/pages\/\d+#design/);
            await page.goto(origin + base);
            assert.equal(await start.count(), 0, 'setup is only available for the first page');
            await publish(page, call, origin);
            const response = await call({public: true, path: '/'});
            assert.equal(response.status, 200);
            const html = Buffer.from(response.body, 'base64').toString();
            assert.match(html, /Saturday letters &amp; pastry/);
            assert.match(html, /Find a class/);
            assert.match(html, /Choose your workshop/);
            assert.match(html, /name="phone"/);
            assert.doesNotMatch(html, /homepage-guide|data-guide-preview|data-canvas-save/);
        });
    }

    test('Homepage guide ignores delayed previews and protects unsaved text at double text size', {timeout: 45000}, async t => {
        const {page} = await registerBuilderOwner(t, getBrowser(), root, origin, 'Mill Studio');
        await page.setViewportSize({width: 320, height: 680});
        await page.evaluate(() => { document.documentElement.style.fontSize = '200%'; });
        await page.getByRole('button', {name: 'Guided setup'}).press('Enter');
        const guide = page.getByRole('dialog', {name: 'Homepage setup'});
        const ready = () => guide.locator('[data-next]:enabled').waitFor();
        await ready();
        await checkLayout(guide);
        await guide.locator('[data-next]').press('Enter');
        // Hold a genuine response after the transport finished, so aborting the request
        // alone cannot protect the editor from this late reply.
        await page.evaluate(() => {
            const send = window.fetch;
            window.fetch = async (...args) => {
                const response = await send(...args);
                if (String(args[0]).includes('/homepage/prepare')) {
                    window.fetch = send;
                    const data = await response.json();
                    await new Promise(resolve => { window.releasePreview = resolve; });
                    return {ok: true, json: async () => data};
                }
                return response;
            };
        });
        const heading = guide.getByLabel('Headline');
        await heading.fill('Earlier edit');
        await page.waitForFunction(() => Boolean(window.releasePreview));
        assert.ok(await guide.locator('[data-next]').isDisabled());
        await heading.fill('Latest edit');
        await ready();
        const version = await guide.locator('[name=version]').inputValue();
        await page.evaluate(() => window.releasePreview());
        await guide.frameLocator('iframe:visible').getByRole('heading', {name: 'Latest edit'}).waitFor();
        assert.equal(await guide.locator('[name=version]').inputValue(), version);
        await checkLayout(guide);
        assert.equal(await page.evaluate(() => !window.dispatchEvent(new Event('beforeunload', {cancelable: true}))), true);
        await guide.locator('[data-next]').press('Enter');
        await checkLayout(guide);
        // The native close event runs after close() changes open, and before
        // the guide's cleanup listener removes beforeunload and the dialog.
        // Discarding edits must immediately unblock navigation in that interval.
        await page.evaluate(() => {
            const actual = document.querySelector('dialog.homepage-guide');
            actual.addEventListener('close', () => {
                window.guideDiscardUnblocked = !actual.open && actual.isConnected
                    && window.dispatchEvent(new Event('beforeunload', {cancelable: true}));
            }, {capture: true, once: true});
        });
        page.once('dialog', prompt => prompt.accept());
        await page.keyboard.press('Escape');
        await page.locator('dialog.homepage-guide').waitFor({state: 'detached'});
        assert.equal(await page.evaluate(() => window.guideDiscardUnblocked), true,
            'confirmed discard unblocks navigation before native close cleanup');
        assert.equal(await page.evaluate(() => window.dispatchEvent(new Event('beforeunload', {cancelable: true}))), true);
    });

    test('Homepage guide recovers invalid fields and network errors and keeps direct creation available', {timeout: 45000}, async t => {
        const {page, base} = await registerBuilderOwner(t, getBrowser(), root, origin, 'Mill Studio');
        const start = page.getByRole('button', {name: 'Guided setup'});
        const guide = page.locator('dialog.homepage-guide');
        await page.route('**/homepage/prepare', route => route.abort(), {times: 1});
        await start.press('Enter');
        await guide.getByText(/Couldn’t load the preview/).waitFor();
        assert.ok(await guide.locator('[data-next]').isDisabled());
        await guide.getByRole('button', {name: 'Try again'}).press('Enter');
        await guide.locator('[data-next]:enabled').press('Enter');
        const destination = guide.getByLabel('Button action');
        await destination.selectOption('web');
        const address = guide.locator('[data-field=address]');
        await address.fill('http://insecure.invalid');
        await guide.locator('[aria-invalid=true]').waitFor();
        assert.ok(await guide.locator('[data-next]').isDisabled());
        await guide.locator('[data-back]').press('Enter');
        await guide.locator('[data-design="bakery"]').press('Enter');
        await guide.locator('[data-next]:enabled').waitFor();
        await guide.locator('[data-design="flowers"]').press('Enter');
        await guide.getByRole('button', {name: 'Return to field'}).press('Enter');
        assert.ok(await address.evaluate(input => input === document.activeElement));
        assert.equal(await address.inputValue(), 'http://insecure.invalid');
        await address.fill('https://studio.example.org/classes');
        await guide.locator('[data-next]:enabled').waitFor();
        await destination.selectOption('phone');
        assert.equal(await address.inputValue(), '');
        await destination.selectOption('web');
        assert.equal(await address.inputValue(), 'https://studio.example.org/classes');
        page.once('dialog', prompt => prompt.dismiss());
        await page.keyboard.press('Escape');
        assert.ok(await guide.isVisible());
        page.once('dialog', prompt => prompt.accept());
        await page.keyboard.press('Escape');
        await guide.waitFor({state: 'detached'});
        assert.ok(await start.evaluate(el => document.activeElement === el));
        assert.equal(await page.locator('[data-start-blank]').getAttribute('href'), base + '/pages/create#design');
        assert.equal(page.url(), origin + base);
    });
}
