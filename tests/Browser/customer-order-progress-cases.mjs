import assert from 'node:assert/strict';

export function registerOrderProgressCases({ test, environment, origin, fit }) {
    const ordered = origin + '/dashboard?invoice_search=%23204#invoice-204';
    const returned = state => origin + '/dashboard?checkout_invoice=204&payment=' + state + '#invoice-204';

    for (const width of [320, 390, 768, 1440]) {
        test('Initial checkout explains the saved month before payment at ' + width, async t => {
            const {page, fixture} = await environment(t, {
                width, order: true, javascript: width !== 320, theme: width === 390 || width === 768 ? 'dark' : 'light',
            });
            await fixture({scenario: 'builder-order'});
            await page.goto(ordered);
            const invoice = page.locator('#invoice-204');
            if (width === 320) await page.evaluate(() => document.documentElement.style.fontSize = '200%');
            assert.match(await invoice.innerText(), /Your first month starts when you can edit your site in Builder/);
            const terms = invoice.locator('details').filter({hasText: 'How renewals work'});
            await terms.locator('summary').press('Enter');
            const copy = await terms.innerText();
            assert.match(copy, /last day/);
            assert.match(copy, /UTC/);
            assert.match(copy, /under \$0\.50 is free/i);
            assert.match(copy, /never carries over/);
            assert.match(copy, /\$0\.50 or more/);
            assert.match(copy, /\$12\.00.*first of each month/);
            await fit(page);
            assert.ok(await terms.evaluate(el => el.scrollWidth <= el.clientWidth));
            await page.keyboard.press('Tab');
            const pay = invoice.getByRole('button', {name: 'Pay with Stripe'});
            assert.ok(await pay.evaluate(el => el === document.activeElement && el.form.elements.invoice_id.value === '204'));
            if (process.env.SC_PAYMENT_REVIEW) await invoice.screenshot({path: process.env.SC_PAYMENT_REVIEW + '/' + width + '.png'});
            await page.goto(origin + '/dashboard');
            assert.equal(await terms.count(), 1);
            assert.equal(await page.locator('#invoice-205').getByText('How renewals work').count(), 0);
            await fixture({scenario: 'credited-order'});
            await page.goto(ordered);
            assert.match(await invoice.innerText(), /10\.00 USD/);
            assert.match(await invoice.innerText(), /regular price is \$12\.00 a month/);
            assert.ok(await pay.isVisible());
            await fit(page);
            await fixture({scenario: 'inbox-order'});
            // Both fixtures use the same invoice fragment. Fetch the new server state.
            await page.reload();
            assert.match(await invoice.innerText(), /4 inboxes at \$3\.00 each/);
            assert.match(await invoice.innerText(), /\$12\.00 a month/);
            assert.equal(await terms.count(), 0);
            await fit(page);
        });
    }

    for (const [width, theme] of [[320, 'dark'], [768, 'light'], [1440, 'dark']]) {
        test('Renewal checkout routes a quantity mismatch to the affected invoice at ' + width, async t => {
            const {page, fixture} = await environment(t, {width, theme, order: true, javascript: width !== 320});
            await fixture({scenario: 'renewal-review'});
            await page.goto(origin + '/dashboard');
            const card = page.locator('#invoice-204');
            const hold = card.getByRole('status').filter({hasText: 'Payment paused'});
            assert.match(await hold.innerText(), /quantity or rate on invoice #204/);
            assert.equal(await card.locator('form[action="/billing/checkout"]').count(), 0);
            assert.equal(await page.locator('#invoice-205 form[action="/billing/checkout"]').count(), 1);
            const help = hold.getByRole('link', {name: 'Get help with renewal terms for invoice #204'});
            assert.equal(await help.getAttribute('href'), '/billing/invoices/204#invoice-help-heading');
            await help.focus();
            assert.ok(await help.evaluate(el => document.activeElement === el && el.offsetHeight >= 44));
            await fit(page);
            await page.evaluate(() => document.documentElement.style.fontSize = '200%');
            await fit(page);
            assert.ok(await hold.evaluate(el => el.scrollWidth <= el.clientWidth));
        });

        test('Initial checkout holds unconfirmed terms on just the affected invoice at ' + width, async t => {
            const {page, fixture} = await environment(t, {width, theme, order: true, javascript: width !== 320});
            await fixture({scenario: 'terms-review'});
            await page.goto(ordered);
            const card = page.locator('#invoice-204');
            assert.match(await page.locator('body').innerText(), /Confirm your rate/);
            assert.match(await card.locator('.order-steps').innerText(), /Paused/);
            assert.match(await card.locator('.order-support textarea').inputValue(), /Invoice #204 .*confirm my monthly price/);
            assert.doesNotMatch(await page.locator('body').innerText(), /continue to Stripe to pay/);
            assert.equal(await card.locator('form[action="/billing/checkout"]').count(), 0);
            const help = card.getByRole('link', {name: 'Get help with renewal terms for invoice #204'});
            assert.equal(await help.innerText(), 'Get help with renewal terms');
            assert.equal(await help.getAttribute('href'), '/billing/invoices/204#invoice-help-heading');
            await help.focus();
            assert.ok(await help.evaluate(el => document.activeElement === el && el.offsetHeight >= 44));
            await fit(page);
            await page.evaluate(() => document.documentElement.style.fontSize = '200%');
            await fit(page);
            assert.ok(await card.getByRole('status').filter({hasText: 'Payment paused'}).evaluate(
                el => el.scrollWidth <= el.clientWidth && el.getBoundingClientRect().width <= innerWidth
            ));
            await page.goto(origin + '/dashboard');
            assert.match(await card.innerText(), /Payment paused/);
            assert.equal(await page.locator('#invoice-205 form[action="/billing/checkout"]').count(), 1);
        });
    }

    test('Initial checkout omits unverified or outdated schedules without changing the payment decision', async t => {
        const {page, fixture} = await environment(t, {width: 390, order: true});
        await page.goto(ordered);
        for (const scenario of ['due', 'foreign', 'wrong-rate', 'duplicate', 'review', 'evidence', 'offline', 'waived']) {
            await fixture({scenario});
            await page.reload();
            const invoice = page.locator('#invoice-204');
            assert.doesNotMatch(await invoice.innerText(), /How renewals work|Your first month starts/);
            const payable = ['due', 'foreign', 'wrong-rate', 'duplicate'].includes(scenario);
            assert.equal(await invoice.locator('form[action="/billing/checkout"]').count(), Number(payable), scenario);
        }
    });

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

    test('Order progress distinguishes a paid receipt from permission to share a held site', async t => {
        const { page, fixture } = await environment(t, { width: 320, order: true, javascript: false });
        await fixture({ scenario: 'recorded-hold' });
        await page.goto(returned('success'));
        const order = page.locator('#invoice-204');
        assert.equal(await order.getAttribute('data-order-stage'), 'hold');
        assert.match(await order.innerText(), /Service access is on hold/);
        assert.equal(await order.getByRole('link', {name: 'Review service'}).getAttribute('href'), '/services/15');
        assert.equal(await order.locator('a[href*="/builder"]').count(), 0);
        assert.equal(await order.locator('form').count(), 1);
        assert.equal(await order.locator('form[method="get"][action="/dashboard"] input[name="invoice_search"]').inputValue(), '#204');
        await order.getByRole('button', {name: 'Check for updates'}).press('Enter');
        await page.waitForURL(origin + '/dashboard?invoice_search=%23204');
        assert.equal(await page.locator('.dashboard-order').getAttribute('data-order-stage'), 'hold');
        assert.doesNotMatch(await page.content(), /PRIVATE_HOLD_REASON/);
        const card = page.locator('article[aria-labelledby="dashboard-service-15"]');
        const filter = page.getByRole('navigation', {name: 'Website status'});
        assert.equal(await card.locator('.site-dashboard-service-head > span').textContent(), 'On hold');
        assert.equal(await card.getByRole('link', {name: 'Review hold'}).getAttribute('href'), '/services/15#service-hold');
        assert.equal(await card.getByRole('link', {name: 'Edit design'}).getAttribute('href'), '/services/15/builder');
        await filter.getByRole('link', {name: 'Active', exact: true}).press('Enter');
        await page.waitForURL(/website_status=active#websites/);
        assert.equal(await card.count(), 0);
        await filter.getByRole('link', {name: 'Needs attention'}).press('Enter');
        await page.waitForURL(/website_status=attention#websites/);
        assert.equal(await card.count(), 1);
        assert.doesNotMatch(await page.content(), /PRIVATE_HOLD_REASON/);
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

    test('Order progress lets a new owner choose a layout during setup without starting a second order', async t => {
        const {page, fixture, requests} = await environment(t, {width: 390, order: true, theme: 'dark'});
        const order = page.locator('#invoice-204');
        const choose = order.locator('[data-mix-design="pick"]');
        const review = order.locator('[data-mix-design="resume"]');
        const value = () => page.evaluate(() => sessionStorage.getItem('sitecritter.start-design'));
        const dialog = page.locator('.design-layout[open]');
        const frame = dialog.locator('[data-screen][aria-busy=false] iframe:visible');
        await page.goto(ordered);
        assert.equal(await choose.count(), 0);
        assert.ok(await review.isHidden());
        await fixture({scenario: 'queued'});
        await page.reload();
        await choose.press('Enter');
        await frame.waitFor();
        assert.equal(await value(), null);
        await page.keyboard.press('Escape');
        assert.ok(await choose.evaluate(el => el === document.activeElement));
        assert.equal(await value(), null);
        const advertised = Number((await choose.innerText()).match(/\d+/)[0]);
        await choose.press('Enter');
        await frame.waitFor();
        assert.equal(await dialog.locator('[data-design-option]').count(), advertised);
        await dialog.locator('[data-design-option="stay"]').press('Enter');
        await frame.waitFor();
        assert.equal(await frame.getAttribute('src'), origin + '/designs/stay/preview');
        assert.equal(await frame.contentFrame().locator('a[href], form, script').count(), 0);
        await dialog.locator('[data-apply]').press('Enter');
        assert.ok(await dialog.locator('[data-undo]').isDisabled());
        assert.equal(await value(), null);
        await dialog.getByRole('button', {name: 'Keep layout'}).press('Enter');
        assert.ok(await review.evaluate(el => el === document.activeElement));
        assert.equal(await value(), 'stay');
        assert.equal(page.url(), ordered);
        assert.equal(await order.locator('a[href*="/builder"]').count(), 0);
        await fixture({scenario: 'preparing'});
        await order.getByRole('button', {name: 'Check for updates'}).press('Enter');
        await order.getByText('In progress', {exact: true}).waitFor();
        await review.press('Space');
        await frame.waitFor();
        await dialog.getByRole('button', {name: 'Done'}).press('Enter');
        await fixture({scenario: 'active'});
        await order.getByRole('button', {name: 'Check for updates'}).press('Enter');
        await order.locator('[href="/services/15/builder"]').waitFor();
        assert.equal(await order.locator('.kept-design strong').innerText(), 'Woodland stays');
        assert.ok(requests.every(r => r.method === 'GET' && !r.path.startsWith('/services/')));
        assert.equal(await order.locator('form').count(), 0);
        await fit(page);
    });

    test('Order progress isolates layout review from payment, existing content and non-Builder services', async t => {
        const {page, fixture} = await environment(t, {width: 1200, order: true});
        await page.goto(ordered);
        await page.evaluate(() => sessionStorage.setItem('sitecritter.start-design', 'flowers'));
        await page.reload();
        const order = page.locator('#invoice-204');
        const pay = order.locator('form[action="/billing/checkout"]');
        const details = () => pay.evaluate(el => [el.action, el.method, ...new FormData(el)]);
        const original = await details();
        await order.getByRole('button', {name: 'Review layout'}).click();
        const dialog = page.locator('.design-layout[open]');
        await dialog.locator('[data-show-styles]').press('Enter');
        await dialog.getByRole('button', {name: 'Midnight'}).press('Enter');
        await dialog.locator('[data-show-sections]').press('Enter');
        await dialog.locator('[data-switch]').press('Enter');
        await dialog.locator('[data-design-option="vinyl"]').press('Enter');
        await dialog.locator('[data-apply]:enabled').press('Enter');
        await dialog.locator('[data-keep]').press('Enter');
        assert.equal(await order.locator('.kept-design strong').innerText(), 'The listening room');
        assert.equal(await order.locator('.kept-style').innerText(), 'Midnight style');
        assert.equal(await page.evaluate(() => sessionStorage.getItem('sitecritter.start-design')), 'vinyl~ocean.night.feature.base');
        await order.getByRole('button', {name: 'Review layout'}).press('Enter');
        const frame = dialog.locator('[data-screen][aria-busy=false] iframe:visible');
        await frame.waitFor();
        assert.equal(await frame.contentFrame().locator('main > [data-tone=dark]').count(), 5);
        await dialog.getByRole('button', {name: 'Done'}).press('Enter');
        assert.deepEqual(await details(), original);
        assert.equal(await order.locator('a[href*="/builder"]').count(), 0);
        await order.getByRole('button', {name: 'Forget design'}).click();
        assert.ok(await order.evaluate(el => el === document.activeElement));
        assert.deepEqual(await details(), original);
        await page.evaluate(() => sessionStorage.setItem('sitecritter.start-design', 'vinyl'));
        for (const scenario of ['custom', 'email', 'existing', 'hold', 'failed', 'review', 'evidence']) {
            await fixture({scenario});
            await page.reload();
            assert.equal(await order.locator('[data-design-memory], [data-mix-design]').count(), 0, scenario);
        }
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

    test('Order progress support copy retains keyboard focus and does not interrupt another action after denial', async t => {
        const {page,fixture,requests}=await environment(t,{width:390,theme:'dark',order:true});
        await page.addInitScript(()=>{
            Object.defineProperty(navigator,'clipboard',{configurable:true,value:{
                writeText:value=>new Promise((resolve,reject)=>(window.orderCopies??=[]).push({value,resolve,reject}))
            }});
        });
        await fixture({scenario:'review'});
        await page.goto(returned('success'));
        const order=page.locator('.dashboard-order');
        const help=order.locator('.order-support');
        await help.locator('summary').press('Enter');
        const copy=help.getByRole('button',{name:'Copy message'});
        const status=help.getByRole('status');
        const text=help.locator('textarea');
        await copy.press('Enter');
        await page.waitForFunction(()=>window.orderCopies?.length===1);
        assert.equal(await copy.evaluate(el=>el===document.activeElement),true);
        await page.keyboard.press('Enter');
        assert.equal(await page.evaluate(()=>window.orderCopies.length),1);
        assert.match(await status.innerText(),/Copying message/);
        await page.evaluate(()=>window.orderCopies[0].resolve());
        await status.filter({hasText:'Copied.'}).waitFor();
        assert.equal(await copy.evaluate(el=>el===document.activeElement),true);
        assert.equal(await page.evaluate(()=>window.orderCopies[0].value),await text.inputValue());
        await copy.press('Enter');
        await page.waitForFunction(()=>window.orderCopies?.length===2);
        const updates=order.getByRole('button',{name:'Check for updates'});
        await updates.focus();
        await page.evaluate(()=>window.orderCopies[1].reject(new DOMException('denied','NotAllowedError')));
        await status.filter({hasText:'Could not copy automatically'}).waitFor();
        assert.equal(await updates.evaluate(el=>el===document.activeElement),true);
        await copy.press('Enter');
        await page.waitForFunction(()=>window.orderCopies?.length===3);
        await help.locator('summary').press('Enter');
        await page.evaluate(()=>window.orderCopies[2].reject(new DOMException('denied','NotAllowedError')));
        assert.equal(await help.locator('summary').evaluate(el=>el===document.activeElement),true);
        await help.locator('summary').press('Enter');
        assert.match(await status.innerText(),/Could not copy automatically/);
        assert.equal(await order.locator('form[action="/billing/checkout"]').count(),0);
        assert.ok(requests.every(request=>request.method==='GET'));
        await fit(page);
    });

    test('Pending support copy preserves keyboard focus and a late rejection never steals it', async t => {
        const { page, fixture } = await environment(t, {width: 390, order: true});
        await page.addInitScript(() => {
            window.copies = [];
            Object.defineProperty(navigator, 'clipboard', {value: {
                writeText(value) {
                    window.copies.push(value);
                    return new Promise((resolve, reject) => {
                        window.resolveCopy = resolve;
                        window.rejectCopy = () => reject(new Error('Clipboard unavailable'));
                    });
                },
            }});
        });
        await fixture({scenario: 'review'});
        await page.goto(returned('success'));
        const order = page.locator('.dashboard-order');
        const help = order.locator('.order-support');
        await help.locator('summary').press('Enter');
        const copy = help.getByRole('button', {name: 'Copy message'});
        const text = await help.locator('textarea').inputValue();
        await copy.press('Space');
        await page.waitForFunction(() => window.copies.length === 1);
        assert.equal(await copy.evaluate(el => el === document.activeElement), true);
        assert.equal(await copy.getAttribute('aria-disabled'), 'true');
        await page.keyboard.press('Enter');
        assert.deepEqual(await page.evaluate(() => window.copies), [text]);
        await page.keyboard.press('Shift+Tab');
        assert.equal(await help.locator('textarea').evaluate(el => el === document.activeElement), true);
        await page.keyboard.press('Shift+Tab');
        assert.equal(await help.locator('summary').evaluate(el => el === document.activeElement), true);
        await page.evaluate(() => window.rejectCopy());
        await help.getByRole('status').filter({hasText: /could not copy automatically/i}).waitFor();
        assert.equal(await help.locator('summary').evaluate(el => el === document.activeElement), true);
        assert.match(await help.getByRole('status').innerText(), /select.*message/i);
        assert.equal(await copy.getAttribute('aria-disabled'), null);
        await copy.press('Enter');
        await page.waitForFunction(() => window.copies.length === 2);
        await page.evaluate(() => window.resolveCopy());
        await help.getByRole('status').filter({hasText:'Copied.'}).waitFor();
        assert.equal(await copy.evaluate(el => el === document.activeElement), true);
        assert.deepEqual(await page.evaluate(() => window.copies), [text,text]);
        assert.equal(await copy.getAttribute('aria-disabled'), null);
        await copy.press('Enter');
        await page.waitForFunction(() => window.copies.length === 3);
        await page.evaluate(() => window.rejectCopy());
        await help.locator('textarea:focus').waitFor();
        assert.equal(await help.locator('textarea').evaluate(el => el.value.slice(el.selectionStart, el.selectionEnd)), text);
        assert.match(await help.getByRole('status').innerText(), /selected text/);
        assert.deepEqual(await page.evaluate(() => window.copies), [text,text,text]);
        await copy.press('Enter');
        await page.waitForFunction(() => window.copies.length === 4);
        await page.keyboard.press('Shift+Tab');
        await page.keyboard.press('Shift+Tab');
        await page.keyboard.press('Enter');
        assert.equal(await help.getAttribute('open'), null);
        await page.evaluate(() => window.rejectCopy());
        await page.waitForFunction(() => !document.querySelector('.order-support button').hasAttribute('aria-disabled'));
        assert.equal(await help.locator('summary').evaluate(el => el === document.activeElement), true);
        await page.keyboard.press('Enter');
        assert.match(await help.getByRole('status').innerText(), /select.*message/i);
        assert.deepEqual(await page.evaluate(() => window.copies), [text,text,text,text]);
    });

    for (const outcome of ['copied','denied after leaving the control']) test(`Order support message keeps keyboard focus through delayed clipboard ${outcome}`, async t=>{
        const {page,fixture}=await environment(t,{width:320,order:true});
        await page.addInitScript(()=>{
            window.copies=[];
            Object.defineProperty(navigator,'clipboard',{value:{writeText(value){
                window.copies.push(value);
                return new Promise((resolve,reject)=>{window.finishCopy=resolve;window.rejectCopy=reject;});
            }}});
        });
        await fixture({scenario:'review'});
        const writes=[];
        page.on('request',request=>{if(request.method()!=='GET')writes.push(request.url());});
        await page.goto(returned('success'));
        const help=page.locator('.dashboard-order .order-support');
        const summary=help.locator('summary');
        await summary.press('Enter');
        const copy=help.getByRole('button',{name:'Copy message'});
        const text=await help.locator('textarea').inputValue();
        assert.equal(text,'Invoice #204 — Please check the payment status before I try again.');
        await copy.press('Enter');
        await page.waitForFunction(()=>window.copies.length===1);
        assert.equal(await copy.evaluate(el=>document.activeElement===el),true,'Pending clipboard acknowledgement retains keyboard focus.');
        assert.equal(await copy.getAttribute('aria-disabled'),'true');
        assert.equal(await copy.isDisabled(),true);
        assert.match(await help.getByRole('status').innerText(),/Copying message/);
        await page.keyboard.press('Enter');
        await copy.evaluate(el=>el.click());
        assert.deepEqual(await page.evaluate(()=>window.copies),[text]);
        if(outcome==='copied'){
            await page.evaluate(()=>window.finishCopy());
            await help.getByRole('status').filter({hasText:'Copied.'}).waitFor();
            assert.equal(await copy.evaluate(el=>document.activeElement===el),true);
        }else{
            await summary.focus();
            await page.evaluate(()=>window.rejectCopy(new DOMException('Denied','NotAllowedError')));
            await help.getByRole('status').filter({hasText:'Select the message'}).waitFor();
            assert.equal(await summary.evaluate(el=>document.activeElement===el),true,'A denied clipboard cannot steal newer keyboard focus.');
        }
        assert.equal(await copy.isEnabled(),true);
        assert.equal(await copy.getAttribute('aria-disabled'),null);
        assert.equal(await help.locator('textarea').inputValue(),text);
        assert.deepEqual(writes,[]);
        assert.equal(page.url(),returned('success'));
        await fit(page);
    });

    for(const moved of [false,true])test('A pointer copy without focus selects the message only if focus stayed unchanged: '+moved,async t=>{
        const {page,fixture,requests}=await environment(t,{width:390,order:true});
        await page.addInitScript(()=>{
            window.pointerCopies=[];
            Object.defineProperty(navigator,'clipboard',{value:{writeText(text){
                window.pointerCopies.push(text);
                return new Promise((resolve,reject)=>{window.rejectPointer=()=>reject(new Error('denied'));});
            }}});
        });
        await fixture({scenario:'review'});
        await page.goto(returned('success'));
        const help=page.locator('.dashboard-order .order-support');
        const summary=help.locator('summary');
        const copy=help.getByRole('button',{name:'Copy message'});
        const text=help.locator('textarea');
        await summary.press('Enter');
        // Model a native pointer control that does not receive focus.
        await page.evaluate(()=>document.activeElement.blur());
        assert.equal(await page.evaluate(()=>document.activeElement===document.body),true);
        await copy.evaluate(el=>el.addEventListener('mousedown',event=>event.preventDefault(),{once:true}));
        await copy.click();
        assert.equal(await page.evaluate(()=>document.activeElement===document.body),true);
        await page.waitForFunction(()=>window.pointerCopies.length===1);
        if(moved){
            await summary.focus();
            await summary.evaluate(el=>el.blur());
            assert.equal(await page.evaluate(()=>document.activeElement===document.body),true);
        }
        await page.evaluate(()=>window.rejectPointer());
        await help.getByRole('status').filter({hasText:/Copy command/}).waitFor();
        if(moved){
            assert.equal(await page.evaluate(()=>document.activeElement===document.body),true);
            assert.match(await help.getByRole('status').innerText(),/Select the message/);
        }else{
            assert.equal(await text.evaluate(el=>el===document.activeElement),true);
            assert.equal(await text.evaluate(el=>el.value.slice(el.selectionStart,el.selectionEnd)),await text.inputValue());
            assert.match(await help.getByRole('status').innerText(),/selected text/);
        }
        assert.deepEqual(await page.evaluate(()=>window.pointerCopies),[await text.inputValue()]);
        assert.ok(requests.every(request=>request.method==='GET'));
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
