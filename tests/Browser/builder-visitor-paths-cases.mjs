import assert from 'node:assert/strict';

export function registerVisitorPathsCases({test, fixture, mount, origin, publicOrigin, base}) {
    const token = 'authoring-release-token';

    async function garden(call) {
        for (const [title, slug, link, hidden] of [
            ['Dining', '/dining', '/chef', false],
            ['Meet the chef', '/chef', '/events', true],
            ['Events', '/events', '/contact', true],
            ['Private dining', '/reserve', '/policy/', true],
            ['Cancellation policy', '/policy', '/reserve', true],
            ['Thank you', '/thank-you', '/contact', true],
        ]) {
            const result = await call({path: base + '/pages', method: 'POST', form: {
                _csrf: token, title, slug, hide_from_navigation: hidden ? '1' : '0', content_mode: 'blocks',
                block_stack_json: JSON.stringify([
                    {type: 'hero', heading: title, body: 'Available by arrangement.', button: {label: 'Continue', url: link}},
                    {type: 'cta', draft_only: true, button: {label: 'Private link', url: '/thank-you'}},
                ]),
            }});
            assert.equal(result.status, 302);
        }
    }

    for (const [width, js] of [[320, false], [1440, true]]) {
        test('Visitor paths find a disconnected cycle, guide the owner through menu repair and preserve a separate campaign page at ' + width, async t => {
            const call = fixture(t);
            await garden(call);
            const before = await call({path: base});
            // A browser redirect after route.fulfill can escape Playwright interception.
            // Keep the original save receipt and resolve just this same-page redirect
            // through the same offline PHP router. Never follow arbitrary destinations.
            const receipts = [];
            const request = async input => {
                const result = await call(input);
                if (input.method === 'POST' && input.path === base + '/pages/6') {
                    receipts.push(result);
                    if (!js && result.status === 302 && result.headers.Location === input.path) {
                        return call({path: input.path});
                    }
                }
                return result;
            };
            const {context, unexpected} = await mount(t, request, {width, js, dark: js});
            const page = await context.newPage();
            page.setDefaultTimeout(6500);
            await page.goto(origin + base);
            await page.getByRole('link', {name: 'Review links', exact: true}).press('Enter');
            const [response] = await Promise.all([
                page.waitForResponse(r => r.request().method() === 'POST' && new URL(r.url()).pathname === base),
                page.getByRole('button', {name: 'Check links', exact: true}).press('Enter'),
            ]);
            assert.equal(response.status(), 200);
            assert.match(response.headers()['cache-control'], /no-store/);
            const card = page.getByRole('region', {name: 'From the homepage'});
            await card.getByText('3 pages without a path', {exact: true}).press('Enter');
            await card.getByText('Explore 4 paths', {exact: true}).press('Space');
            assert.deepEqual(await card.locator('ul bdi').allTextContents(), ['/reserve', '/policy', '/thank-you']);
            const steps = card.locator('ol li').filter({hasText: 'Events'});
            assert.match(await steps.textContent(), /3 links\s+From \/chef/);
            for (const scale of [100, 200]) {
                await page.evaluate(size => document.documentElement.style.fontSize = size + '%', scale);
                assert.ok(await card.evaluate(el => el.scrollWidth <= el.clientWidth + 1));
                assert.ok(await card.locator('h3').evaluate(el => {
                    const label = el.getBoundingClientRect();
                    return label.height <= 2 * parseFloat(getComputedStyle(el).lineHeight) + 1;
                }));
                assert.ok(await card.locator('a,summary').evaluateAll(els => els.every(el => el.offsetHeight >= 44)));
            }
            assert.equal((await call({path: base})).audits, before.audits);
            const shortcut = card.getByRole('link', {name: 'Menu setting for /reserve (new tab)'});
            assert.equal(await shortcut.getAttribute('href'), base + '/pages/6#builder-page-hide-navigation');
            const [edit] = await Promise.all([context.waitForEvent('page'), shortcut.press('Enter')]);
            edit.setDefaultTimeout(6500);
            const hidden = edit.getByRole('checkbox', {name: 'Hide this page from the site menu'});
            await hidden.waitFor();
            assert.ok(await hidden.isChecked());
            await hidden.press('Space');
            assert.ok(!await hidden.isChecked());
            const [save] = await Promise.all([
                edit.waitForResponse(r => r.request().method() === 'POST' && new URL(r.url()).pathname === base + '/pages/6'),
                edit.locator('#builder-save-button').press('Enter'),
            ]);
            assert.equal(receipts.length, 1);
            assert.equal(save.status(), 200);
            if (js) {
                const result = await save.json();
                assert.equal(result.ok, true);
                assert.equal(String(result.receipt.page_id), '6');
                assert.equal(result.receipt.previous_revision, String(before.pages.find(p => Number(p.id) === 6).current_revision_id));
            } else {
                assert.equal(receipts[0].status, 302);
                assert.equal(receipts[0].headers.Location, base + '/pages/6');
                await edit.waitForLoadState();
                assert.ok(!await hidden.isChecked());
            }
            await edit.close();
            const changed = await call({path: base});
            assert.deepEqual(changed.pages.filter(p => Number(p.id) !== 6), before.pages.filter(p => Number(p.id) !== 6));
            assert.equal(changed.releaseCount, before.releaseCount);
            await page.goto(origin + base + '/releases');
            await card.getByText('1 page without a path', {exact: true}).press('Enter');
            assert.deepEqual(await card.locator('ul bdi').allTextContents(), ['/thank-you']);
            await card.getByText('Explore 6 paths', {exact: true}).press('Enter');
            assert.match(await card.locator('ol li').filter({hasText: 'Cancellation policy'}).textContent(), /2 links\s+From \/reserve/);
            await page.getByRole('checkbox', {name: 'I approve selecting this reviewed release.'}).check();
            await page.getByRole('button', {name: 'Publish checked release'}).press('Enter');
            await page.getByRole('status').first().waitFor();
            await page.goto(publicOrigin + '/');
            assert.equal(await page.locator('.visitor-paths').count(), 0);
            assert.equal(await page.locator('nav a[href="/thank-you/"]').count(), 0);
            const menu = page.locator('nav > details > summary');
            if (await menu.isVisible()) await menu.press('Enter');
            await page.getByRole('link', {name: 'Private dining', exact: true}).press('Enter');
            await page.waitForURL(publicOrigin + '/reserve/');
            await page.getByRole('link', {name: 'Continue', exact: true}).press('Enter');
            await page.waitForURL(publicOrigin + '/policy/');
            assert.equal(await page.locator('h1').textContent(), 'Cancellation policy');
            const canonical = await call({public: true, path: '/policy'});
            assert.equal(canonical.status, 308);
            assert.equal(canonical.headers.Location, publicOrigin + '/policy/');
            assert.equal((await page.goto(publicOrigin + '/thank-you/')).status(), 200);
            assert.deepEqual(unexpected, []);

            for (const [actor, csrf] of [[1, 'invalid'], [2, token], [3, token], [null, token]]) {
                const denied = await call({actor, path: base, method: 'POST', form: {_csrf: csrf}});
                assert.notEqual(denied.status, 200);
                assert.doesNotMatch(denied.body, /visitor-paths-title|Private dining|Cancellation policy/);
            }
        });
    }
}
