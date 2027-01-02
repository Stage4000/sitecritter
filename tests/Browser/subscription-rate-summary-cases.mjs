import assert from 'node:assert/strict';

export function registerSubscriptionRateCases({test, environment, origin, fits}) {
    const region = page => page.getByRole('region', {name:'Active plan rates'});
    const start = origin + '/dashboard?subscription_fixture=';
    for (const [width, scale, theme, javascript] of [
        [320, '200%', 'dark', false], [390, '100%', 'light', true],
        [768, '200%', 'light', true], [1440, '100%', 'dark', false],
    ]) {
        test('Active subscription rates separate saved cycles and open the billed service at ' + width, async t => {
            const {page} = await environment(t, {width, theme, javascript});
            await page.goto(start + 'rates#subscriptions');
            await page.evaluate(size => document.documentElement.style.setProperty('font-size', size, 'important'), scale);
            const rates = region(page);
            const summaries = rates.locator('summary');
            assert.equal(await summaries.count(), 2);
            assert.match(await summaries.first().innerText(), /\$31\.51\s+each month\s+2 services/);
            assert.match(await summaries.last().innerText(), /\$46\.35\s+each year\s+1 service/);
            await summaries.first().press('Enter');
            await summaries.last().press('Space');
            const text = await rates.innerText();
            assert.match(text, /Front desk & inquiries\s+3 inboxes\s+\$12\.51/);
            assert.match(text, /Annual <account>/);
            assert.doesNotMatch(text, /987\.65|57\.15|Old website/);
            await fits(page);
            assert.ok(await rates.locator('strong').evaluateAll(prices => prices.every(price => {
                const text = document.createRange();
                text.selectNodeContents(price);
                return text.getClientRects().length === 1;
            })), 'Every amount fits on a single line, including cents');
            for (const control of await rates.locator('summary, a').all()) {
                assert.ok(await control.evaluate(node => {
                    const b = node.getBoundingClientRect();
                    return b.height >= 44 && b.left >= -1 && b.right <= innerWidth + 1
                        && node.scrollWidth <= node.clientWidth + 1;
                }));
            }
            if (process.env.SC_RATE_SHOTS) {
                await rates.screenshot({path:process.env.SC_RATE_SHOTS + '/cycles-' + width + '.png'});
            }
            await rates.getByRole('link', {name:'Front desk & inquiries'}).press('Enter');
            await page.waitForURL(origin + '/services/11');
            assert.match(await page.locator('main').innerText(), /First email service/);
            for (const invalid of ['mismatch', 'allocation']) {
                await page.goto(start + invalid + '#subscriptions');
                assert.equal(await summaries.count(), 0);
                assert.match(await rates.innerText(), /couldn’t verify every active subscription/);
                assert.match(await page.locator('.site-billing-subscription').nth(1).innerText(), /Check this rate/);
                assert.doesNotMatch(await page.locator('.site-billing-subscriptions').innerText(), /\$31\.51|\$12\.51|\$987\.65/);
            }
        });
    }

    test('Active subscription rates stay off assisted sessions and single-record dashboards', async t => {
        const {page} = await environment(t, {width:390, javascript:false});
        for (const query of ['rates&assistance_review_fixture=read-only', 'rates&assistance_review_fixture=full', '1']) {
            await page.goto(start + query);
            assert.equal(await region(page).count(), 0);
            assert.equal(await page.locator('.site-billing-subscription').count(), query === '1' ? 1 : 0);
        }
    });
}
