import assert from 'node:assert/strict';
import {test} from 'node:test';
import {registerBuilderOwner, publish} from './builder-starter-journey.mjs';

export function homepageEntryCases({getBrowser, root, origin}) {
    test('Full design confirmation survives a delayed welcome image and clears on return', async t => {
        const {page, base} = await registerBuilderOwner(t, getBrowser(), root, origin, 'Berry Street',
            {entry: 'dashboard', withoutDomain: true});
        let release;
        const image = new Promise(resolve => { release = resolve; });
        const writes = [];
        page.on('request', request => {
            if (request.method() === 'POST') writes.push(request.url());
        });
        await page.route('**/scenes/sitecritter-builder-red-v2-512.webp', async route => {
            await image;
            await route.fallback();
        });
        const card = page.getByRole('article', {name: 'Seasonal Florist', exact: true});
        const panel = card.locator('.starter-replace');
        const confirm = panel.getByRole('checkbox', {name: /Seasonal Florist/});
        try {
            await page.goto(origin + base + '#builder-starters', {waitUntil: 'domcontentloaded'});
            await panel.locator('summary').press('Enter');
            assert.equal(await confirm.isChecked(), false);
            await confirm.press('Space');
            assert.equal(await confirm.isChecked(), true);
            assert.equal(await page.evaluate(() => document.readyState), 'interactive');
        } finally {
            release();
        }
        await page.waitForLoadState('load');
        assert.ok(await confirm.isVisible());
        assert.ok(await confirm.isChecked());
        assert.ok(await confirm.evaluate(el => document.activeElement === el));

        await page.goto(origin + '/dashboard');
        await page.goBack();
        await card.waitFor();
        assert.equal(await panel.evaluate(el => el.open), false);
        assert.equal(await panel.locator('[name="confirm_replace"]').isChecked(), false);
        await panel.locator('summary').press('Enter');
        await confirm.press('Space');
        await page.evaluate(() => window.dispatchEvent(new PageTransitionEvent('pageshow', {persisted: true})));
        assert.equal(await panel.evaluate(el => el.open), false);
        assert.equal(await panel.locator('[name="confirm_replace"]').isChecked(), false);
        assert.deepEqual(writes, []);
    });

    test('Homepage setup keeps blank creation available when the guide fails at double text size', async t => {
        const {page, base} = await registerBuilderOwner(t, getBrowser(), root, origin, 'Maple',
            {entry: 'dashboard', withoutDomain: true});
        await page.setViewportSize({width: 320, height: 800});
        await page.emulateMedia({forcedColors: 'active'});
        await page.evaluate(() => { document.documentElement.style.fontSize = '200%'; });
        await page.route('**/builder-homepage-guide.css*', route => route.abort());
        await page.getByRole('button', {name: 'Guided setup'}).press('Enter');
        const home = page.getByRole('region', {name: 'Design your homepage'});
        await home.getByText('Setup could not load.', {exact: false}).waitFor();
        assert.ok(await home.evaluate(node => [node, ...node.querySelectorAll('button:not([hidden])')]
            .every(el => el.scrollWidth <= el.clientWidth + 1)));
        await home.getByRole('button', {name: 'Open editor'}).press('Enter');
        await page.waitForURL(url => url.pathname === base + '/pages/create' && url.hash === '#design');
        await page.locator('dialog.visual-editor[open]').waitFor();
        assert.equal(await page.locator('#is_homepage').isChecked(), true);
    });

    for (const [entry, withoutDomain, width, colorScheme] of [
        ['website', true, 320, 'dark'],
        ['dashboard', true, 1280, 'light'],
        ['dashboard', false, 390, 'dark'],
    ]) {
        test(`Homepage setup from ${entry} at ${width} keeps only chosen writing through release review`, {timeout: 60000}, async t => {
            const {page, call, base} = await registerBuilderOwner(t, getBrowser(), root, origin, 'Oak & Ash', {entry, withoutDomain});
            await page.setViewportSize({width, height: 850});
            await page.emulateMedia({colorScheme});
            const entryUrl = origin + (entry === 'website' ? '/services/10' : '/dashboard');
            assert.equal(page.url(), entryUrl);
            const start = page.getByRole('button', {name: 'Guided setup', exact: true});
            const requests = [];
            page.on('request', r => { if (r.method() !== 'GET') requests.push(new URL(r.url()).pathname); });
            await start.waitFor();
            assert.equal(await start.count(), 1);
            if (entry === 'dashboard' && !withoutDomain) {
                const previews = page.locator('.dashboard-design-stills img');
                assert.equal(await previews.count(), 3);
                await previews.evaluateAll(images => Promise.all(images.map(image => image.decode())));
                const browse = page.getByRole('link', {name: /Browse \d+ one-page designs/});
                const fill = el => getComputedStyle(el).backgroundColor;
                await page.mouse.move(1, 1);
                const secondary = await browse.evaluate(fill);
                assert.notEqual(secondary, await start.evaluate(fill),
                    'the optional design directory should be secondary to guided setup');
            }
            assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
            await start.press('Enter');
            const setup = page.getByRole('dialog', {name: 'Homepage setup'});
            const next = setup.locator('[data-next]:enabled');
            const back = setup.locator('[data-back]');
            const sample = setup.frameLocator('iframe:visible');
            const headline = setup.getByLabel('Headline');
            const design = name => setup.locator('[data-design="' + name + '"]').press('Enter');
            await next.waitFor();
            await page.keyboard.press('Escape');
            await setup.waitFor({state: 'detached'});
            assert.ok(await start.evaluate(el => el === document.activeElement));
            await start.press('Enter');
            await design('bakery');
            await next.press('Enter');
            const words = 'A table of your own & room to grow';
            await headline.fill(words);
            await setup.getByLabel('Page title').fill('Oak & Ash');
            await setup.getByLabel('Button action').selectOption('email');
            await setup.locator('[data-field=address]').fill('bakery@example.invalid');
            await next.waitFor();
            await back.press('Enter');
            await design('flowers');
            await next.press('Enter');
            const copy = setup.getByRole('button', {name: 'Copy here'});
            const original = await headline.inputValue();
            assert.notEqual(original, words);
            await copy.press('Enter');
            await next.waitFor();
            await sample.getByRole('heading', {name: words}).waitFor();
            assert.equal(await setup.getByLabel('Button action').inputValue(), 'contact');
            assert.equal(await setup.locator('[data-field=address]').inputValue(), '');
            assert.equal(await setup.getByLabel('Page title').inputValue(), 'Oak & Ash');
            await setup.getByRole('button', {name: 'Undo copy'}).press('Enter');
            await next.waitFor();
            assert.equal(await headline.inputValue(), original);
            assert.equal(await setup.getByLabel('Page title').inputValue(), 'Home');
            await copy.press('Enter');
            await next.waitFor();
            await headline.fill(words + '.');
            await next.waitFor();
            assert.equal(await setup.getByRole('button', {name: 'Undo copy'}).count(), 0);
            await back.press('Enter');
            await design('bakery');
            await next.press('Enter');
            assert.equal(await headline.inputValue(), words);
            assert.equal(await copy.count(), 0, 'never overwrite existing edits in the other design');
            assert.equal(await setup.locator('[data-field=address]').inputValue(), 'bakery@example.invalid');
            await back.press('Enter');
            await design('flowers');
            await next.press('Enter');
            assert.equal(await headline.inputValue(), words + '.');
            assert.equal(await copy.count(), 0);
            await next.press('Enter');
            await setup.getByLabel('Form heading').fill('Talk to our studio');
            assert.ok(requests.length && requests.every(p => p === base + '/homepage/prepare'));
            assert.doesNotMatch(await page.evaluate(() => JSON.stringify([localStorage, sessionStorage])), /bakery@example|room to grow/);
            await next.press('Enter');
            const editor = page.locator('dialog.visual-editor[open]');
            await editor.frameLocator('[data-canvas-preview][aria-busy=false] iframe:visible')
                .getByRole('heading', {name: words + '.'}).waitFor();
            assert.equal(await page.locator('#builder-editor-form').getAttribute('data-unsaved'), 'true');
            assert.equal(await page.locator('#is_homepage').isChecked(), true);
            await editor.locator('[data-canvas-save]').press('Enter');
            await page.waitForURL(/\/builder\/pages\/\d+#design/);
            await page.goto(entryUrl);
            assert.equal(await page.locator('[data-start-guide]').count(), 0);
            if (withoutDomain) {
                await page.goto(origin + base + '/releases');
                await page.getByRole('heading', {name: 'No domain connected', exact: true}).waitFor();
                const review = page.getByRole('link', {name: 'Review domain setup', exact: true});
                assert.equal(await review.getAttribute('href'), '#release-domain-help');
                await review.press('Enter');
                const guide = page.locator('#release-domain-help:target');
                await guide.waitFor();
                assert.match(await guide.innerText(), /Your saved pages are still here/);
                const action = guide.getByRole('link', {name: 'Connect a domain (new tab)', exact: true});
                assert.equal(await action.getAttribute('href'), '/services/10#primary-domain');
                assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
                assert.equal(await page.getByRole('button', {name: 'Publish checked release'}).count(), 0);
                const [detail] = await Promise.all([page.waitForEvent('popup'), action.press('Enter')]);
                await detail.locator('#primary-domain:target').waitFor();
                await detail.close();
                assert.notEqual((await call({public: true, path: '/'})).status, 200);
                return;
            }
            await publish(page, call, origin);
            assert.equal(await page.getByRole('link', {name: 'Connect a domain (new tab)'}).count(), 0);
            const result = await call({public: true, path: '/'});
            assert.equal(result.status, 200);
            const html = Buffer.from(result.body, 'base64').toString();
            assert.match(html, /A table of your own &amp; room to grow\./);
            assert.match(html, /Talk to our studio/);
            assert.doesNotMatch(html, /bakery@example|data-reuse-opening|hg-reuse/);
        });
    }
}
