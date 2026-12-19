import assert from 'node:assert/strict';

export function registerOrderProgressCases({ test, environment, origin, fit }) {
    const ordered = origin + '/dashboard?invoice_search=%23204#invoice-204';
    const returned = state => origin + '/dashboard?checkout_invoice=204&payment=' + state + '#invoice-204';

    test('Order progress opens the single saved checkout with the right invoice and unchanged charge links', async t => {
        const { page } = await environment(t, { width: 1440, order: true });
        await page.goto(ordered);
        const order = page.locator('#invoice-204');
        assert.equal(await order.count(), 1);
        assert.equal(await order.getAttribute('data-order-stage'), 'payment');
        assert.equal(await page.locator(':focus').getAttribute('id'), 'invoice-204');
        assert.match(await order.innerText(), /12.00 USD/);
        assert.deepEqual(await order.locator('li[aria-current] strong').allTextContents(), ['Payment']);
        const pay = page.getByRole('button', { name: 'Pay with Stripe' });
        assert.equal(await pay.count(), 1);
        assert.deepEqual(await pay.evaluate(el => [el.form.method, el.form.getAttribute('action'),
            el.form.elements.invoice_id.value, el.form.elements._csrf.value]),
            ['post', '/billing/checkout', '204', 'synthetic-order-token']);
        assert.equal(await order.getByRole('link', { name: 'Review charges for invoice #204' }).getAttribute('href'), '/billing/invoices/204');
        await page.locator('.order-jump').press('Enter');
        assert.equal(await page.locator(':focus').getAttribute('id'), 'invoice-204');
        await fit(page);
    });

    test('Order progress follows the original invoice from a return link to active Builder without a second checkout', async t => {
        const { page, fixture } = await environment(t, { width: 390, theme: 'dark', order: true });
        await page.goto(returned('success'));
        const order = page.locator('#invoice-204');
        assert.match(await order.innerText(), /Payment has not been confirmed yet/);
        assert.doesNotMatch(await order.innerText(), /Payment confirmed|Open Builder/);
        assert.equal(await order.locator('form[action="/billing/checkout"]').isVisible(), false);
        assert.equal(await page.locator('#invoice-205 form[action="/billing/checkout"]').count(), 1);
        await order.locator('.order-retry summary').press('Enter');
        assert.equal(await order.getByRole('button', {name: 'Pay with Stripe'}).isVisible(), true);
        await order.locator('.order-retry summary').press('Enter');

        for (const [scenario, expected] of [['queued', 'Queued'], ['preparing', 'In progress'], ['active', 'Active']]) {
            await fixture({ scenario });
            const checked = page.waitForResponse(response => response.request().isNavigationRequest());
            await order.getByRole('button', {name: 'Check for updates'}).press('Enter');
            const request = (await checked).request();
            assert.equal(request.method(), 'GET');
            assert.equal(request.postData(), null);
            assert.equal(new URL(request.url()).pathname, '/dashboard');
            await order.locator('.order-steps li').last().getByText(expected, {exact: true}).waitFor();
            assert.equal(await page.locator(':focus').getAttribute('id'), 'invoice-204');
            assert.equal(await order.locator('[action="/billing/checkout"]').count(), 0);
            assert.equal(await order.locator('a[href="/services/15/builder"]').count(), Number(scenario === 'active'));
            assert.equal(await order.locator('a[download],a[href$="/summary"]').count(), 1);
            await fit(page);
        }
        assert.equal(await order.locator('li[data-complete]').count(), 3);
        assert.equal(await order.getByRole('link', {name: 'Open Builder'}).getAttribute('href'), '/services/15/builder');
        assert.doesNotMatch(await order.innerText(), /site is live|published successfully/i);
    });

    test('Order progress tracks an existing order by keyboard and keeps charges on their exact services without script', async t => {
        const { page, fixture } = await environment(t, { width: 320, order: true, javascript: false });
        await fixture({ scenario: 'evidence' });
        await page.goto(origin + '/dashboard#invoices');
        assert.equal(await page.locator('.dashboard-order').count(), 0);
        const track = page.getByRole('link', {name: 'Track order for invoice #204'});
        assert.equal(await track.getAttribute('href'), '/dashboard?invoice_search=%23204#invoice-204');
        assert.equal(await page.locator('#invoice-205').getByText('Track order').count(), 0);
        await track.press('Enter');
        await page.waitForURL(ordered);
        const order = page.locator('.dashboard-order');
        assert.match(await order.innerText(), /Payment information is already recorded/);
        assert.equal(await page.locator('form[action="/billing/checkout"]').count(), 0);
        await order.locator('.order-support summary').press('Enter');
        const text = order.getByRole('textbox');
        assert.ok(await text.evaluate(el => el.readOnly));
        assert.match(await text.inputValue(), /^Invoice #204 /);
        assert.equal(await order.getByRole('button', {name:'Copy message'}).count(), 0);
        await fit(page);
        await fixture({ scenario: 'waived' });
        await order.getByRole('button', {name:'Check for updates'}).press('Enter');
        await order.getByText('Waived', {exact:true}).waitFor();
        assert.match(await order.innerText(), /No payment was collected/);
        assert.equal(await order.getByRole('link', { name: 'Download summary for invoice #204' }).getAttribute('href'),
            '/billing/invoices/204/summary');
        await fit(page);
    });

    test('Order progress exposes only the support message on request and falls back to manual copy', async t => {
        const { page, fixture } = await environment(t, {width: 768, order: true});
        await page.addInitScript(() => {
            window.copies = [];
            Object.defineProperty(navigator, 'clipboard', {value: {
                async writeText(value) {
                    if (window.copies.length) throw new Error('Clipboard unavailable');
                    window.copies.push(value);
                },
            }});
        });
        await fixture({ scenario: 'review' });
        await page.goto(returned('success'));
        const order = page.locator('.dashboard-order');
        assert.match(await order.innerText(), /Checkout needs review/);
        assert.equal(await order.locator('form[action="/billing/checkout"]').count(), 0);
        const help = order.locator('.order-support');
        await help.locator('summary').press('Enter');
        assert.deepEqual(await page.evaluate(() => window.copies), []);
        const copy = help.getByRole('button', { name: 'Copy message' });
        await copy.press('Space');
        const text = await help.locator('textarea').inputValue();
        assert.equal(text, 'Invoice #204 — Please check the payment status before I try again.');
        assert.deepEqual(await page.evaluate(() => window.copies), [text]);
        assert.match(await help.getByRole('status').innerText(), /Copied/);
        await copy.press('Enter');
        await help.locator('textarea:focus').waitFor();
        assert.equal(await help.locator('textarea').evaluate(el => el.value.slice(el.selectionStart, el.selectionEnd)), text);
        assert.match(await help.getByRole('status').innerText(), /selected text/);
    });

    test('Order progress fits narrow screens, long service names, doubled text and both themes', async t => {
        const { page, fixture } = await environment(t, {width: 1440, order: true, theme: 'dark'});
        for (const scenario of ['long', 'offline', 'active', 'hold']) {
            await fixture({ scenario });
            if (page.url() === ordered) await page.reload();
            else await page.goto(ordered);
            const order = page.locator('.dashboard-order');
            const { width, height } = await order.locator('img').evaluate(async img => {
                await img.decode();
                return {width:img.naturalWidth, height:img.naturalHeight};
            });
            assert.ok(width >= 512 && height >= 300);
            assert.equal(await order.locator('.order-service img').count(), 0);
            if (scenario === 'long') assert.match(await order.innerText(), /Studio <img> & Bluebell/);
            for (const [w,h,z] of [[320,568,1],[390,844,1],[768,950,1],[1200,820,1],[1440,920,1],[320,650,2],[667,375,2]]) {
                await page.setViewportSize({width:w, height:h});
                await page.evaluate(zoom => { document.documentElement.style.fontSize = 100 * zoom + '%'; }, z);
                await fit(page);
                const bad = await order.evaluate(root => {
                    const visible = [...root.querySelectorAll('h2, li, .order-service, .order-summary, .btn, summary, .order-invoice, .order-total')]
                        .filter(el => el.clientWidth > 0);
                    return [root, ...visible].filter(el => el.scrollWidth > el.clientWidth + 1 ||
                        (el.matches('a,button,summary') && el.getBoundingClientRect().height < 44))
                        .map(el => [el.className || el.tagName, el.clientWidth, el.scrollWidth]);
                });
                assert.deepEqual(bad, [], [scenario,w,h,z].join(' '));
            }
        }
    });
}
