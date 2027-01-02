import assert from 'node:assert/strict';

export function registerAccountReviewCases({ test, environment, origin, fit, capture }) {
    for (const [width, theme, javascript] of [[320, 'dark', false], [390, 'light', true], [768, 'dark', true], [1440, 'light', true]]) {
        test(`Account review follows the linked service and invoice records at ${width}`, async t => {
            const { page } = await environment(t, { width, theme, javascript });
            const follow = async (name, path) => {
                const link = page.getByRole('link', { name, exact: true });
                assert.equal(await link.count(), 1, name);
                await link.focus();
                assert.ok(await link.evaluate(node => node === document.activeElement));
                await Promise.all([page.waitForURL(origin + path), page.keyboard.press('Enter')]);
            };
            await page.goto(origin + '/account');
            await follow('Review services and data', '/account/review');
            const panel = page.locator('.account-review');
            await panel.waitFor();
            assert.equal(await panel.locator('form,button').count(), 0);
            assert.ok(await panel.evaluate(node => getComputedStyle(node).getPropertyValue('--dash-ink').trim()));
            assert.match(await panel.innerText(), /Overdue · 10 Dec 2026/);
            assert.equal(await panel.getByText('Private neighboring site').count(), 0);
            assert.match(await panel.innerText(), /2 inboxes depend on this website/i);
            assert.match(await panel.innerText(), /Coverage unconfirmed/);
            const service = id => panel.locator('article[aria-labelledby="review-service-' + id + '"]');
            assert.match(await service(10).innerText(), /2 saved forwarding rules/);
            assert.match(await service(11).innerText(), /2 linked inboxes · 2 saved forwarding rules/);
            assert.match(await service(11).innerText(), /3 inboxes × USD 1\.25 each/);
            assert.match(await service(13).innerText(), /1 linked email service/);
            assert.match(await service(13).innerText(), /No inboxes are linked yet/);
            assert.match(await service(13).innerText(), /1 saved forwarding rule/);
            assert.equal(await panel.getByRole('link', { name: 'Backup history for First website' }).getAttribute('href'), '/services/10#backups');
            await fit(page);
            await capture(page, 'account-review', width, theme);
            if (width <= 390) {
                await page.evaluate(() => { document.documentElement.style.fontSize = '200%'; });
                await fit(page);
                await capture(page, 'account-review-large', width, theme);
                // A page can fit its viewport and still split ordinary labels in half.
                const split = await panel.evaluate(root => {
                    const words = new Set();
                    const range = document.createRange();
                    const nodes = document.createTreeWalker(root, NodeFilter.SHOW_TEXT);
                    while (nodes.nextNode()) {
                        const node = nodes.currentNode;
                        if (!node.parentElement.closest('h1,h2,dt,.review-impact,.review-links')
                            || node.parentElement.closest('.visually-hidden')) continue;
                        for (const part of node.data.matchAll(/[A-Za-z]+/g)) {
                            range.setStart(node, part.index);
                            range.setEnd(node, part.index + part[0].length);
                            if (new Set([...range.getClientRects()].map(box => box.top)).size > 1) words.add(part[0]);
                        }
                    }
                    return [...words];
                });
                assert.deepEqual(split, []);
            }
            await follow('Billing (2 open)', '/account/review#review-billing');
            assert.ok(await page.locator('#review-billing').evaluate(node => node === document.activeElement));
            await follow('Next services', '/account/review?page=2#review-services');
            assert.match(await panel.innerText(), /Ink & Clay/);
            assert.match(await service(28).innerText(), /Saved monthly rate · USD 3\.75/);
            assert.match(await service(28).innerText(), /0 linked inboxes · 1 saved forwarding rule/);
            assert.equal(await service(28).getByRole('link', { name: 'Website #13 · Harbor Studio' }).getAttribute('href'), '/services/13#business-email');
            await fit(page);
            await follow('Previous services', '/account/review?page=1#review-services');
            await follow('Invoice #130', '/billing/invoices/130');
            await page.locator('.site-invoice').waitFor();
            assert.match(await page.locator('.site-invoice').innerText(), /Website hosting <North>/);
            await page.goto(origin + '/account/review');
            await follow('Backup history for First website', '/services/10#backups');
            await page.locator('#backups').waitFor();
            await page.goto(origin + '/account/review');
            await follow('Review linked email for website #10', '/services/10#business-email');
            await page.locator('#business-email:target').waitFor();
            await page.goto(origin + '/account/review');
            await follow('Review forwarding for service #11', '/services/11#forwarders');
            await page.locator('#forwarders:target').waitFor();
            await page.goto(origin + '/account/review');
            await follow('Review email service Studio email', '/services/11#email-setup');
            await page.locator('#email-setup').waitFor();
            await page.goto(origin + '/account/review');
            await follow('Check linked domains', '/websites?view=domains');
            assert.match(await page.locator('main').innerText(), /first\.example\.invalid/);
            assert.doesNotMatch(await page.locator('main').innerText(), /other-owner\.example\.invalid/);
        });
    }
}
