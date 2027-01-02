import {test} from 'node:test';
import assert from 'node:assert/strict';

export function registerCatalogBudgetCases({environment, origin, register, checkFit}) {
    async function signup(t, options = {}, controls = []) {
        const env = await environment(t, options);
        const {page, fixture} = env;
        await page.goto(origin + '/register?plan=22');
        for (const control of controls) await fixture({control});
        await register(page);
        await page.waitForURL(origin + '/catalog?plan=22#plan-22');
        const panel = page.getByRole('region', {name:'Monthly estimate'});
        const open = () => page.getByRole('button', {name:'Estimate costs', exact:true}).press('Enter');
        const jump = () => page.getByRole('button', {name:'Check my budget', exact:true}).press('Enter');
        const status = panel.getByRole('status');
        const amount = panel.getByRole('textbox', {name:/Budget/});
        const mail = panel.getByRole('combobox', {name:'Business email', exact:true});
        const seats = panel.getByRole('spinbutton', {name:'Inboxes'});
        const results = page.locator('.budget-result:visible');
        const totals = () => results.locator('.budget-total').allInnerTexts();
        const balances = () => results.locator('.budget-balance:visible').allInnerTexts();
        const forms = () => page.locator('.site-catalog form').evaluateAll(forms =>
            forms.map(form => [form.action, ...new FormData(form)]));
        return {...env, panel, open, jump, mail, seats, amount, status, totals, balances, forms};
    }

    for (const [width, theme] of [[320,'dark'], [768,'light'], [1280,'dark']]) {
        test('Catalog budget follows signup, compares exact monthly costs and keeps orders separate at ' + width, async t => {
            const {page, requests, panel, jump, open, mail, seats, amount, status, totals, balances, forms} =
                await signup(t, {width, theme});
            const before = await forms();
            const visits = requests.length;
            assert.deepEqual(await totals(), []);
            await jump();
            assert.equal(await mail.evaluate(el => el === document.activeElement), true);
            assert.ok(await page.locator('#plan-22 .catalog-review').evaluate(el => el.open));
            assert.deepEqual(await totals(), ['$12.00 / month', '$20.00 / month']);
            assert.equal(await panel.locator('[name], form, [type=submit]').count(), 0);
            await mail.selectOption('24');
            await page.keyboard.press('Tab');
            assert.ok(await seats.evaluate(el => el === document.activeElement));
            await seats.fill('3');
            await page.keyboard.press('Tab');
            assert.ok(await amount.evaluate(el => el === document.activeElement));
            await amount.fill('30');
            await amount.press('Enter');
            assert.match(await status.innerText(), /3 × \$4\.17 = \$12\.51.*1 of 2 plans within budget/);
            assert.deepEqual(await totals(), ['$24.51 / month', '$32.51 / month']);
            assert.deepEqual(await balances(), ['$5.49 under budget', '$2.51 over budget']);
            assert.match(await panel.innerText(), /Order email separately after hosting is active/);
            assert.ok(await page.locator('#plan-24 [name=inbox_quantity]').isDisabled(),
                'An estimate cannot enable email ordering without active hosting');
            await checkFit(page);
            if (width >= 1280) {
                const tops = await panel.locator('select, input').evaluateAll(els => els.map(el => el.getBoundingClientRect().top));
                assert.ok(Math.max(...tops) - Math.min(...tops) < 2);
            }
            await page.keyboard.press('Escape');
            assert.equal(await panel.isVisible(), false);
            assert.equal(await page.locator('.budget-trigger:focus').count(), 1);
            assert.deepEqual(await totals(), []);
            await open();
            assert.equal(await seats.inputValue(), '3');
            await amount.fill('24.51');
            assert.deepEqual(await balances(), ['Exactly on budget', '$8.00 over budget']);
            await amount.fill('24.50');
            assert.match(await status.innerText(), /0 of 2 plans within budget/);
            assert.deepEqual(await balances(), ['$0.01 over budget', '$8.01 over budget']);
            await panel.getByRole('button', {name:'Reset'}).press('Enter');
            assert.equal(await mail.inputValue(), '');
            assert.equal(await seats.isVisible(), false);
            assert.equal(await amount.inputValue(), '');
            assert.deepEqual(await balances(), []);
            assert.equal(requests.length, visits, 'Planning is entirely local');
            assert.equal(page.url(), origin + '/catalog?plan=22#plan-22');
            assert.deepEqual(await forms(), before);
            assert.deepEqual(requests.filter(r => r.method === 'POST').map(r => r.path), ['/register']);
        });
    }

    test('Catalog budget never alters an existing email quantity, order key or chosen hosting plan', async t => {
        const {page, requests} = await environment(t, {width:390});
        await page.goto(origin + '/login?plan=22');
        await page.getByLabel('Email', {exact:true}).fill('existing@example.invalid');
        await page.getByLabel('Password', {exact:true}).fill('SYNTHETIC-FUNNEL-PASSWORD');
        await page.getByRole('button', {name:'Sign in', exact:true}).click();
        await page.waitForURL(origin + '/catalog?plan=22#plan-22');
        const quantity = page.getByLabel('Number of inboxes', {exact:true});
        await quantity.fill('2');
        const expected = await page.locator('#plan-22 form').evaluate(form => [...new FormData(form)]);
        await page.getByRole('button', {name:'Estimate costs'}).press('Enter');
        await page.locator('#budget-mail').selectOption('24');
        await page.locator('#budget-inboxes').fill('7');
        assert.equal(await page.locator('#plan-22 .budget-total').innerText(), '$41.19 / month');
        assert.equal(await quantity.inputValue(), '2');
        assert.match(await page.locator('[data-inbox-monthly-estimate]').innerText(), /\$8\.34/);
        assert.deepEqual(requests.filter(r => r.method !== 'GET').map(r => r.path), ['/login']);
        // Observe the actual native request without forwarding an order.
        await page.route(origin + '/orders', route => route.fulfill({status:204}));
        const [request] = await Promise.all([
            page.waitForRequest(origin + '/orders'),
            page.getByRole('button', {name:'Create order for Starter'}).press('Enter'),
        ]);
        assert.equal(request.method(), 'POST');
        assert.deepEqual([...new URLSearchParams(request.postData())], expected);
        assert.deepEqual(expected.map(([key]) => key), ['_csrf', 'plan_id', 'purchase_request_key', 'reviewed_offer']);
        assert.match(expected[3][1], /^[a-f0-9]{64}$/);
        assert.equal(expected[1][1], '22');
    });

    test('Catalog budget handles invalid edits, exact boundaries and restored browser values', async t => {
        const {page, open, status, mail, seats, amount, totals, balances} = await signup(t);
        await open();
        await mail.selectOption('24');
        for (const bad of ['', '0', '-1', '1.5', '1e1', '11', '0001']) {
            await seats.fill(bad);
            assert.equal(await seats.getAttribute('aria-invalid'), 'true');
            assert.deepEqual(await totals(), []);
            assert.match(await status.innerText(), /1 to 10/);
        }
        await seats.fill('10');
        assert.deepEqual(await totals(), ['$53.70 / month', '$61.70 / month']);
        for (const bad of ['.', '12.345', '-4', '1e2', '1,500', '$45', '10000000']) {
            await amount.fill(bad);
            assert.equal(await amount.getAttribute('aria-invalid'), 'true');
            assert.deepEqual(await totals(), []);
            assert.match(await status.innerText(), /Use a budget/);
        }
        await amount.fill('0');
        assert.deepEqual(await balances(), ['$53.70 over budget', '$61.70 over budget']);
        await amount.fill('9999999.99');
        assert.deepEqual(await balances(), ['$9,999,946.29 under budget', '$9,999,938.29 under budget']);
        await checkFit(page);
        await amount.fill('.01');
        await seats.evaluate(el => {
            el.value = '2';
            window.dispatchEvent(new PageTransitionEvent('pageshow', {persisted:true}));
        });
        assert.deepEqual(await balances(), ['$20.33 over budget', '$28.33 over budget']);
        await seats.fill('');
        await mail.selectOption('');
        assert.deepEqual(await totals(), ['$12.00 / month', '$20.00 / month']);
        assert.equal(await page.locator('#budget-inboxes').isDisabled(), true);
        await amount.fill('');
        assert.deepEqual(await balances(), []);
    });

    test('Catalog budget rechecks changed prices, flat fees and retired plans after signup', async t => {
        const {page, fixture, open, mail, seats, totals, amount, status} = await signup(t, {}, ['price', 'flat-mail']);
        await open();
        await mail.selectOption('24');
        assert.equal(await seats.count(), 0);
        assert.deepEqual(await totals(), ['$31.25 / month', '$32.00 / month']);
        await fixture({control:'remove-plan'});
        // Validate the fresh catalog document and its remaining plan, rather
        // than waiting on unrelated decorative image loads in this fixture.
        const refreshed = await page.reload({waitUntil:'domcontentloaded'});
        assert.ok(refreshed?.ok(), 'The reloaded catalog must return a successful document');
        await page.locator('#plan-23').waitFor({state:'visible'});
        assert.equal(await page.locator('[data-signup-choice]').count(), 0);
        assert.equal(await page.locator('#plan-22').count(), 0);
        await open();
        await mail.selectOption('24');
        await amount.fill('32');
        assert.deepEqual(await totals(), ['$32.00 / month']);
        assert.match(await status.innerText(), /This plan fits/);
        assert.ok(await page.getByRole('button', {name:'Create order', exact:true}).first().isEnabled());
        await page.goto(origin + '/catalog?category=websites');
        assert.equal(await page.locator('#catalog-budget').count(), 0);
        await fixture({control:'remove-all-plans'});
        await page.goto(origin + '/catalog');
        assert.equal(await page.locator('.budget-trigger').count(), 0);
    });

    test('Catalog budget reflows large type and keeps text labels in forced colors', async t => {
        const {page, jump, mail, amount, seats, panel, totals} = await signup(t, {width:320,theme:'dark'}, ['long-name']);
        await jump();
        await mail.selectOption('24');
        await seats.fill('10');
        await amount.fill('1234.56');
        for (const [width, zoom] of [[320, 200], [390, 100], [568, 100], [768, 200], [1440, 100]]) {
            await page.setViewportSize({width, height:width === 568 ? 320 : 850});
            await page.evaluate(value => document.documentElement.style.fontSize = value + '%', zoom);
            if (width === 1440) await page.emulateMedia({forcedColors:'active'});
            await checkFit(page);
            const issues = await page.evaluate(() => [...document.querySelectorAll(
                '#catalog-budget, .budget-fields, .budget-result, .budget-balance, .budget-total, .budget-trigger, #catalog-budget :is(select, input, button)'
            )].filter(el => el.getClientRects().length && (el.scrollWidth > el.clientWidth + 2 ||
                (el.matches('input, select, button') && el.getBoundingClientRect().height < 44))).map(el => el.id || el.className));
            assert.deepEqual(issues, []);
            assert.deepEqual(await totals(), ['$53.70 / month', '$61.70 / month']);
            assert.equal(await page.locator('#plan-22 h3 script').count(), 0);
            assert.match(await panel.innerText(), /2 of 2 plans within budget/);
        }
    });

    test('Catalog budget stays dormant without JavaScript and leaves reviews usable', async t => {
        const {page, requests} = await signup(t, {width:320, javascript:false});
        assert.equal(await page.locator('.budget-trigger, #catalog-budget, .budget-jump').count(), 3);
        assert.equal(await page.locator('.budget-trigger:visible, #catalog-budget:visible, .budget-jump:visible').count(), 0);
        assert.ok(await page.getByRole('button', {name:'Create order for Starter'}).isVisible());
        await page.locator('#plan-23 summary').press('Enter');
        assert.ok(await page.getByRole('button', {name:'Create order for Your own site'}).isVisible());
        assert.equal(requests.filter(r => r.path === '/orders').length, 0);
        await checkFit(page);
    });

    test('Catalog budget keeps approval and pilot rows out of ordinary price estimates', async t => {
        const {page, fixture, open, totals, mail, requests} = await signup(t, {}, ['approval-plan']);
        await fixture({control:'approve-raw'});
        await page.goto(origin + '/catalog?plan=28#plan-28');
        assert.equal(await page.locator('#plan-28 .budget-jump').count(), 0);
        assert.match(await page.locator('#plan-28').innerText(), /Private hosting pilot/);
        assert.match(await page.locator('#plan-29').innerText(), /Approval required/);
        await open();
        await mail.selectOption('24');
        assert.deepEqual(await totals(), ['$16.17 / month', '$24.17 / month']);
        assert.equal(await page.locator(':is(#plan-28, #plan-29) .budget-result').count(), 0);
        await fixture({control:'revoke-raw'});
        await page.reload();
        assert.equal(await page.locator('#plan-28').count(), 0);
        await page.goto(origin + '/catalog?category=websites');
        await open();
        assert.equal(await mail.count(), 0);
        assert.deepEqual(await totals(), ['$12.00 / month', '$20.00 / month']);
        assert.equal(requests.filter(r => r.path === '/orders').length, 0);
    });
}
