import {test} from 'node:test';
import assert from 'node:assert/strict';

export function registerCatalogHistory({environment, keyboard, fits, origin}) {
    for (const [width, scale, scripts] of [[320,2,false], [390,1,true], [768,1,false], [1440,1,true]]) {
        test('Catalog rate history from Products at ' + width + 'px', async t => {
            const {page, fixture, responses} = await environment(t, width, scripts);
            const before = (await fixture({control:'rate-history'})).state;
            await page.goto(origin + '/admin/products');
            const history = page.getByRole('link', {name:'Catalog history', exact:true});
            await fits(page);
            await Promise.all([page.waitForURL(origin + '/admin/audit?q=catalog.product#audit-results'), keyboard(history)]);
            await page.waitForLoadState('load');
            // Native fragment focus can occur after load in WebKit with scripts disabled.
            await page.locator('#audit-results:focus').waitFor({state:'visible'});
            assert.equal(await page.evaluate(() => document.activeElement.id), 'audit-results');
            assert.ok(await page.getByRole('heading', {name:'Catalog history', exact:true}).isVisible());
            const entries = page.locator('.site-audit-event');
            assert.equal(await entries.count(), 3);
            assert.match(await entries.nth(2).innerText(), /Website hosting · per month/);
            assert.match(await entries.nth(2).innerText(), /\$19\.00/);
            const rates = entries.first().locator('.site-audit-rate');
            assert.match(await rates.innerText(), /Business email · per inbox per month/);
            assert.deepEqual(await rates.locator('dd').allTextContents(),
                ['Business email · per inbox per month', '$4.17', '$6.43']);
            const difference = entries.first().locator('.site-audit-difference');
            assert.equal(await difference.innerText(), 'Up $2.26');
            assert.equal(await entries.nth(2).locator('.site-audit-difference').count(), 0);
            await page.evaluate(size => document.documentElement.style.fontSize = size * 100 + '%', scale);
            await fits(page);
            assert.ok(await difference.evaluate(el => el.scrollWidth <= el.clientWidth + 1));
            assert.deepEqual(await rates.locator('dt,dd').evaluateAll(items => items.filter(el =>
                el.scrollWidth > el.clientWidth + 1 || el.getBoundingClientRect().right > innerWidth + 1
            ).map(el => el.textContent)), []);
            if (process.env.ADMIN_CATALOG_SCREENSHOTS) await entries.first().screenshot({
                path:process.env.ADMIN_CATALOG_SCREENSHOTS + '/history-' + width + '.png'});
            await keyboard(entries.first().locator('summary'));
            assert.doesNotMatch(await page.content(), /PRIVATE_NOTE/);
            const product = entries.first().getByRole('link', {name:'All events for Product #2'});
            await Promise.all([page.waitForURL(/entity=product&entity_id=2#audit-results$/), keyboard(product)]);
            await page.waitForLoadState('load');
            assert.equal(await entries.count(), 2);
            assert.doesNotMatch(await page.content(), /PRIVATE_NOTE|\$19\.00/);
            assert.ok(responses.every(r => r.method === 'GET' && r.status === 200));
            assert.deepEqual((await fixture({})).state, before);
            await fixture({actor:3});
            await page.goto(origin + '/admin/products');
            assert.equal(await history.count(), 0);
            assert.equal((await page.goto(origin + '/admin/audit?q=catalog.product')).status(), 403);
            assert.doesNotMatch(await page.content(), /PRIVATE_NOTE|\$6\.43/);
        });
    }
}
