import assert from 'node:assert/strict';
import {test} from 'node:test';

export function registerCatalogRenewalCases({environment, origin, register, checkFit}) {
    for (const [width, theme, javascript] of [[320,'dark',false], [768,'light',true], [1440,'dark',true]]) {
        test('First renewal examples compare signup prices without editing an order at ' + width, async t => {
            const {page, requests, fixture} = await environment(t, {width, theme, javascript});
            await page.goto(origin + '/register?plan=22');
            await register(page);
            await page.waitForURL(origin + '/catalog?plan=22#plan-22');
            const forms = () => page.locator('.site-catalog form').evaluateAll(nodes =>
                nodes.map(form => [form.action, ...new FormData(form)]));
            const before = await forms();
            assert.ok(before.length > 1);

            const guide = page.locator('.catalog-renewal');
            const summary = guide.locator('summary');
            const example = guide.locator('.renewal-sample:visible');
            const charges = () => example.locator('dd').evaluateAll(cells =>
                cells.map(cell => cell.textContent.trim().replace(/\s+/g, ' ')));
            const middle = guide.getByRole('radio', {name:'May 16'});
            await summary.press('Enter');
            await page.keyboard.press('Tab');
            assert.ok(await middle.evaluate(el => el === document.activeElement && el.checked && !el.form));
            assert.deepEqual(await charges(), ['$12.00', '$6.00', '$12.00', '$20.00', '$10.00', '$20.00']);
            assert.equal(await example.locator('.partial-day').count(), 15);
            await checkFit(page);
            await page.keyboard.press('ArrowRight');
            assert.ok(await guide.getByRole('radio', {name:'May 31'}).isChecked());
            assert.deepEqual(await charges(), ['$12.00', '$0.00 $0.40 waived', '$12.00', '$20.00', '$0.67', '$20.00']);
            assert.equal(await example.locator('.partial-day').count(), 1);
            assert.match(await example.innerText(), /June 30.*July 1/s);
            assert.equal(await example.getByRole('link').count(), 2);
            await checkFit(page);
            await page.evaluate(() => document.documentElement.style.setProperty('font-size', '200%', 'important'));
            assert.equal(await page.evaluate(() => getComputedStyle(document.documentElement).fontSize), '32px');
            await checkFit(page);
            await page.keyboard.press('ArrowLeft');
            await page.keyboard.press('ArrowLeft');
            assert.ok(await guide.getByRole('radio', {name:'May 1', exact:true}).isChecked());
            assert.equal(await example.locator('.partial-day').count(), 0);
            assert.match(await example.innerText(), /no gap to cover/);
            assert.deepEqual(await charges(), ['$12.00', '$12.00', '$20.00', '$20.00']);
            assert.deepEqual(await forms(), before);
            await checkFit(page);
            await example.getByRole('link', {name:'Your own site'}).press('Enter');
            await page.waitForURL(origin + '/catalog?plan=22#plan-23');
            assert.ok(await page.locator('#plan-22').evaluate(el => el.hasAttribute('data-signup-choice')));
            assert.deepEqual(await forms(), before);

            await fixture({control:'price'});
            await page.goto(origin + '/catalog');
            await summary.press('Enter');
            assert.deepEqual((await charges()).slice(0,3), ['$19.25', '$9.63', '$19.25']);
            await fixture({control:'long-name'});
            await fixture({control:'approval-plan'});
            await page.goto(origin + '/catalog');
            await summary.press('Enter');
            assert.equal(await guide.locator('script').count(), 0);
            assert.equal(await example.getByRole('link').count(), 2);
            assert.equal(await guide.getByText('Private team name').count(), 0);
            await checkFit(page);
            await fixture({control:'remove-all-plans'});
            await page.goto(origin + '/catalog');
            assert.equal(await guide.count(), 0);
            assert.equal(requests.filter(r => r.path === '/orders').length, 0);
        });
    }
}
