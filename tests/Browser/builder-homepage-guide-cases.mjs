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
