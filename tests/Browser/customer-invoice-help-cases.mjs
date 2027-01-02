import assert from 'node:assert/strict';

export function registerInvoiceHelpCases({ test, environment, origin, fit, capture }) {
    const message = page => page.getByRole('textbox', { name: 'Message for support' });
    const history = page => page.getByRole('link', { name: 'View invoices for this service' });
    const copy = page => page.getByRole('button', { name: 'Copy message' });
    const dashboard = origin + '/dashboard#invoices';

    for (const [width, theme, javascript] of [[320, 'dark', false], [390, 'light', true], [768, 'dark', true], [1440, 'light', false]]) {
        test(`Open renewal stays reachable beside a paid subscription reference at ${width}px`, async t => {
            const { page, requests } = await environment(t, { width, theme, javascript, invoiceRecords: true });
            await page.goto(origin + '/dashboard?subscription_fixture=renewal&invoice_search=%23125#subscriptions');
            const subscription = page.locator('.site-billing-subscription');
            await subscription.getByRole('link', { name: 'Review invoice #125' }).waitFor();
            assert.equal(await page.locator('#invoice-132').count(), 0);
            if (width === 320) await page.evaluate(() => document.documentElement.style.fontSize = '200%');
            await capture(page, 'subscription-renewal', width, theme);
            const link = subscription.getByRole('link', { name: '1 open invoice for service #10', exact: true });
            assert.equal(await link.count(), 1);
            assert.equal(await link.getAttribute('href'), '/dashboard?invoice_service=10#invoices');
            assert.ok(await link.evaluate(el => el.getBoundingClientRect().height >= 44));
            await fit(page);
            await link.press('Enter');
            await page.waitForURL(origin + '/dashboard?invoice_service=10#invoices');
            await page.locator('#invoice-132').waitFor();
            await page.locator('#invoice-125').waitFor();
            assert.equal(await page.locator('#invoice-130,#invoice-131').count(), 0);
            await page.getByRole('link', { name: 'Review charges for invoice #132' }).press('Enter');
            await page.waitForURL(origin + '/billing/invoices/132');
            await page.getByRole('region', { name: 'Service on this invoice' }).waitFor();
            assert.ok(requests.every(request => request.method === 'GET'));
        });

        test(`Renewal grace connects the dashboard, access dates and service history at ${width}px`, async t => {
            const { page } = await environment(t, { width, theme, javascript, invoiceRecords: true });
            await page.goto(dashboard);
            await page.getByRole('link', { name: 'Review charges for invoice #132', exact: true }).press('Enter');
            await page.waitForURL(origin + '/billing/invoices/132');
            if (width === 320) {
                await page.evaluate(() => document.documentElement.style.setProperty('font-size', '200%', 'important'));
                assert.equal(await page.locator('html').evaluate(el => getComputedStyle(el).fontSize), '32px');
            }
            const window = page.getByRole('region', { name: 'When access could change' });
            assert.match(await window.innerText(), /7-day grace period/);
            assert.equal(await window.locator('time').getAttribute('datetime'), '2026-12-17');
            assert.match(await window.innerText(), /Website access and any linked inboxes/);
            assert.equal(await page.locator('main form').count(), 0);
            await fit(page);
            await capture(page, 'invoice-grace', width, theme);
            await history(page).press('Enter');
            await page.waitForURL(origin + '/dashboard?invoice_service=10#invoices');
            await page.locator('#invoice-132').waitFor();
            for (const path of ['132?invoice_fixture=held', '132?payment_review=record', '131']) {
                await page.goto(origin + '/billing/invoices/' + path);
                await page.getByRole('heading', { name: 'Invoice #' + path.slice(0,3), exact: true }).waitFor();
                assert.equal(await window.count(), 0);
            }
        });
    }

    for (const [width, theme] of [[320, 'dark'], [1440, 'light']]) {
        test(`Invoice help keeps an unconfirmed checkout on hold through review at ${width}px`, async t => {
            const { page, requests } = await environment(t, {
                width, theme, javascript: width !== 320, invoiceRecords: true, interruptedCheckout: true,
            });
            await page.goto(dashboard);
            const reminder = page.getByRole('region', { name: 'Payment reminder' });
            assert.match(await reminder.innerText(), /2 open invoices.*1 needs review/s);
            assert.doesNotMatch(await reminder.innerText(), /2 invoices need payment/);
            await page.getByRole('heading', { name: 'Open invoices', exact: true }).waitFor();
            const card = page.locator('#invoice-130');
            await card.getByText('Checkout needs review.', { exact: true }).waitFor();
            assert.equal(await card.locator('form[action="/billing/checkout"]').count(), 0);
            await card.getByRole('link', { name: 'Review charges for invoice #130' }).press('Enter');
            await page.waitForURL(origin + '/billing/invoices/130');
            if (width === 320) await page.evaluate(() => document.documentElement.style.setProperty('font-size', '200%', 'important'));
            const overview = page.getByRole('region', { name: 'Saved invoice' });
            assert.match(await overview.innerText(), /couldn’t confirm an earlier checkout/);
            assert.doesNotMatch(await overview.innerText(), /available payment options|payment information is already recorded/);
            assert.equal(await page.locator('main form').count(), 0);
            await overview.getByRole('link', { name: 'Go to invoice help' }).press('Enter');
            await page.locator('#invoice-help-heading:focus').waitFor();
            assert.equal(await message(page).inputValue(), 'Invoice #130 — Please check the earlier checkout before I try again.');
            await fit(page);
            await page.emulateMedia({ media: 'print' });
            assert.match(await page.locator('body').innerText(), /couldn’t confirm an earlier checkout/);
            await page.emulateMedia({ media: 'screen' });
            await page.getByRole('link', { name: 'Back to this invoice on the dashboard' }).press('Enter');
            await page.waitForURL(origin + '/dashboard?invoice_search=%23130#invoice-130');
            await card.getByText('Checkout needs review.', { exact: true }).waitFor();
            assert.ok(requests.every(request => request.method === 'GET'));
        });

        test(`Invoice help copies only the displayed reference and question on request at ${width}px`, async t => {
            const { page, requests } = await environment(t, { width, theme, invoiceRecords: true });
            await page.addInitScript(() => {
                window.copies = [];
                Object.defineProperty(navigator, 'clipboard', { value: {
                    writeText: async text => { window.copies.push(text); },
                } });
            });
            await page.goto(dashboard);
            await page.getByRole('link', { name: 'Review charges for invoice #130' }).press('Enter');
            await page.waitForURL(origin + '/billing/invoices/130');
            assert.match(await page.locator('main').innerText(), /available payment options/);
            assert.equal(await history(page).count(), 0, 'No verified service for this invoice');
            assert.equal(await message(page).count(), 0, 'Ordinary invoices leave help collapsed');
            await page.getByText('Prepare a support message', { exact: true }).press('Enter');
            const question = 'Invoice #130 — Could you help me understand the charges on this invoice?';
            assert.equal(await message(page).inputValue(), question);
            assert.equal(await message(page).isEditable(), false);
            assert.deepEqual(await page.evaluate(() => window.copies), []);
            await page.keyboard.press('Tab');
            assert.equal(await message(page).evaluate(el => el === document.activeElement), true);
            await page.keyboard.press('Tab');
            assert.equal(await copy(page).evaluate(el => el === document.activeElement), true);
            const count = requests.length;
            await page.keyboard.press('Enter');
            await page.getByText('Copied. Paste this message when you contact support.').waitFor();
            assert.deepEqual(await page.evaluate(() => window.copies), [question]);
            // Scrolling into view may also request the guide's lazy-loaded mascot.
            assert.deepEqual(requests.slice(count).filter(request => request.path !== '/assets/sitecritter-guide-mascot.webp'), []);
            assert.equal(page.url(), origin + '/billing/invoices/130');
            assert.equal(await page.locator('main form').count(), 0);
            await fit(page);
            await page.getByRole('link', { name: 'Back to this invoice on the dashboard' }).press('Enter');
            await page.waitForURL(origin + '/dashboard?invoice_search=%23130#invoice-130');
            assert.deepEqual(await page.locator('.site-dashboard-record[id^="invoice-"]').evaluateAll(rows =>
                rows.map(row => row.id)), ['invoice-130']);
        });

        test(`Invoice help prioritizes review and retains warnings on print at ${width}px`, async t => {
            const { page } = await environment(t, { width, theme, invoiceRecords: true });
            for (const [path, warning, question] of [
                ['130?payment_review=record&invoice_fixture=difference', /payment information is already recorded/, /check the payment status/],
                ['130?invoice_fixture=difference', /charge breakdown needs review/, /complete breakdown/],
                ['132?invoice_fixture=held', /Service access may be restricted/, /check access to the service/],
            ]) {
                await page.goto(origin + '/billing/invoices/' + path);
                const overview = page.getByRole('region', { name: 'Saved invoice' });
                assert.match(await overview.innerText(), warning);
                assert.doesNotMatch(await overview.innerText(), /available payment options/);
                assert.match(await message(page).inputValue(), question);
                assert.doesNotMatch(await message(page).inputValue(), /USD|North|PRIVATE|#900|Synthetic Owner/);
                await overview.getByRole('link', { name: 'Go to invoice help' }).press('Enter');
                await page.locator('#invoice-help-heading:focus').waitFor();
                await fit(page);
                if (path.includes('payment_review')) await capture(page, 'invoice-review', width, theme);
                await page.emulateMedia({ media: 'print' });
                const printed = await page.locator('body').innerText();
                assert.match(printed, warning);
                assert.doesNotMatch(printed, /support message|Go to invoice help|Copy message|View invoices for this service/);
                if (path.includes('difference')) assert.match(printed, /0.01 USD less/);
                await page.emulateMedia({ media: 'screen' });
                if (width === 320) {
                    await page.evaluate(() => document.documentElement.style.setProperty('font-size', '200%', 'important'));
                    await fit(page);
                    const splitWords = await page.locator('.site-invoice').evaluate(root => {
                        const words = [];
                        const walker = document.createTreeWalker(root, NodeFilter.SHOW_TEXT);
                        for (let node = walker.nextNode(); node; node = walker.nextNode()) {
                            for (const word of node.textContent.matchAll(/[A-Za-z]+/g)) {
                                const range = document.createRange();
                                range.setStart(node, word.index);
                                range.setEnd(node, word.index + word[0].length);
                                const rows = [...range.getClientRects()].filter(box => box.width).map(box => Math.round(box.top));
                                if (new Set(rows).size > 1) words.push(word[0]);
                            }
                        }
                        return words;
                    });
                    assert.deepEqual(splitWords, []);
                }
            }
        });
    }

    test('Invoice help falls back to manual selection without taking focus on a late failure', async t => {
        const { page } = await environment(t, { width: 320, theme: 'dark' });
        await page.addInitScript(() => {
            Object.defineProperty(navigator, 'clipboard', { value: {
                writeText: () => new Promise((_, reject) => { window.deny = reject; }),
            } });
        });
        await page.goto(origin + '/billing/invoices/132?payment_review=date');
        await page.setViewportSize({ width: 320, height: 850 });
        await page.emulateMedia({ forcedColors: 'active', reducedMotion: 'reduce' });
        await page.evaluate(() => document.documentElement.style.setProperty('font-size', '200%', 'important'));
        await fit(page);
        await page.getByRole('link', { name: 'Go to invoice help' }).press('Enter');
        await page.locator('#invoice-help-heading:focus').waitFor();
        await page.keyboard.press('Tab');
        await page.keyboard.press('Tab');
        assert.ok(await message(page).evaluate(el => {
            const box = el.getBoundingClientRect();
            return document.activeElement === el && document.elementFromPoint(box.x + box.width / 2, box.y + box.height / 2) === el;
        }), 'The question should be in view when focus reaches it at double text size');
        await copy(page).press('Enter');
        await page.evaluate(() => window.deny());
        assert.deepEqual(await message(page).evaluate(el =>
            [el === document.activeElement, el.selectionStart, el.selectionEnd === el.value.length]), [true, 0, true]);
        await copy(page).press('Enter');
        const summary = page.getByText('Prepare a support message', { exact: true });
        await summary.press('Enter');
        await page.evaluate(() => window.deny());
        assert.equal(await summary.evaluate(el => el === document.activeElement), true);
        assert.equal(await message(page).count(), 0);
        await summary.press('Enter');
        await page.getByText(/Could not copy automatically/).waitFor();
        await fit(page);
    });

    test('Invoice help shows related service invoices and printable records without scripts', async t => {
        const { page } = await environment(t, { width: 320, javascript: false, invoiceRecords: true });
        await page.goto(dashboard);
        await page.getByRole('link', { name: 'Review charges for invoice #125' }).press('Enter');
        await page.waitForURL(origin + '/billing/invoices/125');
        await page.getByText('Prepare a support message', { exact: true }).press('Enter');
        assert.match(await message(page).inputValue(), /^Invoice #125 .*complete breakdown/);
        assert.equal(await copy(page).count(), 0);
        await fit(page);
        await page.emulateMedia({ media: 'print' });
        assert.equal(await history(page).count(), 0);
        assert.match(await page.locator('body').innerText(), /Open service #10/);
        assert.equal((await page.pdf({ format: 'A4' })).subarray(0, 5).toString(), '%PDF-');
        await page.emulateMedia({ media: 'screen' });
        await history(page).press('Enter');
        await page.waitForURL(origin + '/dashboard?invoice_service=10#invoices');
        assert.deepEqual(await page.locator('.site-dashboard-record[id^="invoice-"]').evaluateAll(rows =>
            rows.map(row => row.id)), ['invoice-132', 'invoice-125', 'invoice-101']);
        await page.getByRole('link', { name: 'Clear service filter' }).press('Enter');
        await page.waitForURL(dashboard);
        assert.equal(await page.getByRole('link', { name: 'Review charges for invoice #131' }).count(), 1);
    });
}
