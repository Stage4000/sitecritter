import {test} from 'node:test';
import assert from 'node:assert/strict';

async function fill(page, email = 'new@example.invalid') {
    await page.getByLabel('Business name', {exact:true}).fill('River Studio');
    await page.getByLabel('Full name', {exact:true}).fill('River Brooks');
    await page.getByLabel('Email', {exact:true}).fill(email);
    await page.getByLabel('Password', {exact:true}).fill('SYNTHETIC-FUNNEL-PASSWORD');
}

async function fits(page) {
    const issues = await page.locator('.register-guide').evaluate(root => {
        const errors = [];
        if (document.documentElement.scrollWidth > innerWidth) errors.push('page');
        for (const el of root.querySelectorAll('button, summary, a, label, select, dialog, h2, .guide-name, .guide-action')) {
            const box = el.getBoundingClientRect();
            if (!box.width || !box.height) continue;
            if (box.left < -1 || box.right > innerWidth + 1 || el.scrollWidth > el.clientWidth + 1) errors.push(el.className || el.tagName);
            if (el.matches('button, summary, a, label, select, .guide-action') && box.height < 44) errors.push('short ' + el.className);
        }
        return errors;
    });
    assert.deepEqual(issues, []);
}

export function registerPlanGuideCases({environment, origin, register}) {
    async function start(t, width, javascript = true) {
        const {page, requests, responses, fixture} = await environment(t, {
            width, javascript, theme:width === 320 ? 'dark' : 'light',
        });
        await page.setViewportSize({width, height:width > 768 ? 960 : 844});
        return {
            page, requests, state:() => responses.at(-1).state, control:control => fixture({control}),
            trigger:page.locator('.guide-trigger'), dialog:page.getByRole('dialog', {name:/Website plan/}),
        };
    }

    test('Direct signup preserves the next focus and filters across a delayed dialog close', async t => {
        const {page, trigger, dialog} = await start(t, 320);
        await page.goto(origin + '/register');
        await trigger.press('Enter');
        const result = await dialog.getByRole('button', {name:/Starter/}).evaluate(async offer => {
            const panel = offer.closest('dialog');
            const create = document.querySelector('.site-auth-submit');
            const closed = () => new Promise(resolve => panel.addEventListener('close', resolve, {once: true}));
            const selected = closed();
            offer.click();
            create.focus();
            await selected;
            const focused = document.activeElement === create;
            const start = document.querySelector('.guide-trigger');
            start.click();
            const dismissed = closed();
            panel.close();
            start.click();
            const budget = panel.querySelector('select');
            budget.value = '1200';
            budget.dispatchEvent(new Event('change', {bubbles: true}));
            await dismissed;
            return [focused, panel.open, budget.value, panel.contains(document.activeElement)];
        });
        assert.deepEqual(result, [true, true, '1200', true]);
        await page.keyboard.press('Escape');
        await page.locator('.guide-trigger:focus').waitFor();
    });

    for (const width of [320, 1366]) {
        test('Direct signup by keyboard at ' + width + 'px preserves a filled signup and reviews the current price', async t => {
            const {page, trigger, dialog, requests, control, state} = await start(t, width);
            await page.goto(origin + '/register');
            assert.match(await trigger.innerText(), /From \$12\.00 USD \/ month/);
            assert.ok(await page.locator('.site-auth-submit').evaluate(el => el.getBoundingClientRect().bottom <= innerHeight));
            await fill(page);
            await page.evaluate(() => sessionStorage.setItem('sitecritter.start-design', 'vinyl'));
            const open = () => trigger.press('Enter');
            await open();
            await fits(page);
            assert.equal(await dialog.getByRole('status').innerText(), '2 plans');
            await page.keyboard.press('Tab');
            const all = dialog.getByRole('radio', {name:'All plans'});
            assert.ok(await all.evaluate(el => el === document.activeElement));
            await page.keyboard.press('ArrowRight');
            assert.ok(await dialog.getByRole('radio', {name:'Lowest price'}).isChecked());
            assert.equal(await dialog.getByRole('status').innerText(), '1 plan');
            assert.equal(await dialog.getByRole('button', {name:/Your own site/}).count(), 0);
            await page.keyboard.press('ArrowRight');
            assert.equal(await dialog.getByRole('button', {name:/Starter/}).count(), 0);
            assert.match(await dialog.getByRole('button', {name:/Your own site/}).innerText(), /\$20\.00 USD \/ month.*Builder included.*25 GB storage/s);
            await page.keyboard.press('Tab');
            await page.keyboard.press('End');
            assert.match(await dialog.getByRole('status').innerText(), /No plans match.*Plans with the most storage start at \$20\.00 USD \/ month/);
            await dialog.getByRole('button', {name:'Remove budget limit'}).press('Enter');
            assert.ok(await dialog.getByRole('combobox').evaluate(el => el.value === '' && el === document.activeElement));
            assert.ok(await dialog.getByRole('radio', {name:'Most storage'}).isChecked());
            assert.equal(await dialog.getByRole('status').innerText(), '1 plan');
            await dialog.getByRole('button', {name:'Show all plans'}).press('Space');
            assert.ok(await all.evaluate(el => el.checked && el === document.activeElement));
            assert.equal(await dialog.getByRole('status').innerText(), '2 plans');
            await page.keyboard.press('Tab');
            await page.keyboard.press('Tab');
            await page.keyboard.press('Space');
            await page.locator('.guide-trigger:focus').waitFor();
            const check = async id => {
                const query = id ? '?plan=' + id : '';
                assert.equal(page.url(), origin + '/register' + query);
                assert.deepEqual(await page.locator('form [name=plan]').evaluateAll(inputs => inputs.map(input => input.value)), id ? [id] : []);
                for (const link of await page.locator('.site-header-actions a, .site-auth-alternate a').all()) {
                    assert.equal(await link.getAttribute('href'), await link.evaluate(el => el.pathname) + query);
                }
                assert.equal(await page.locator('#register-email').inputValue(), 'new@example.invalid');
                assert.equal(await page.locator('#register-password').inputValue(), 'SYNTHETIC-FUNNEL-PASSWORD');
                assert.equal(requests.length, 1);
            };
            await check('22');
            await open();
            assert.match(await dialog.locator('[aria-current]').innerText(), /Starter.*Builder included.*10 GB storage/s);
            await page.keyboard.press('Escape');
            await page.locator('.guide-trigger:focus').waitFor();
            await check('22');
            await open();
            await dialog.getByRole('button', {name:/Your own site/}).press('Enter');
            await check('23');
            await open();
            await dialog.getByRole('button', {name:'Continue without a plan'}).press('Enter');
            await check(null);
            await open();
            await dialog.getByRole('button', {name:/Starter/}).press('Enter');
            await check('22');
            await control('price');
            await page.locator('.site-auth-submit').press('Enter');
            await page.waitForURL(origin + '/catalog?plan=22#plan-22');
            const selected = await page.locator('#plan-22[data-signup-choice]').innerText();
            assert.match(selected, /\$19\.25/);
            assert.doesNotMatch(selected, /\$12\.00/);
            assert.equal(await page.locator('#plan-22 .kept-design strong').innerText(), 'The listening room');
            assert.deepEqual(requests.filter(req => req.method === 'POST').map(({method,path,form}) => ({
                method, path, fields:Object.keys(form).sort(), plan:form.plan,
            })), [{
                path:'/register', method:'POST', fields:['_csrf','company_name','email','full_name','password','plan'], plan:'22',
            }]);
            assert.deepEqual([state().users, state().customers], [2, 2]);
        });
    }

    for (const javascript of [true, false]) {
        test('Direct signup clears a plan after a server rejection at 320px with scripts ' + javascript, async t => {
            const {page, trigger, dialog, requests, state} = await start(t, 320, javascript);
            await page.goto(origin + '/register');
            await trigger.press('Enter');
            let signup = page;
            if (javascript) {
                await dialog.getByRole('button', {name:/Starter/}).press('Enter');
            } else {
                const popup = page.waitForEvent('popup');
                await page.getByRole('link', {name:/Starter.*new tab/}).press('Enter');
                signup = await popup;
            }
            await signup.waitForURL(origin + '/register?plan=22');
            // Consecutive dots pass the browser's email check but fail server validation.
            await fill(signup, 'river..studio@example.invalid');
            const create = signup.getByRole('button', {name:'Create account', exact:true});
            await create.press('Enter');
            await signup.getByRole('alert').filter({hasText:'Enter a complete email address'}).waitFor();
            const email = signup.getByLabel('Email', {exact:true});
            const password = signup.getByLabel('Password', {exact:true});
            assert.equal(await signup.getByLabel('Business name').inputValue(), 'River Studio');
            assert.equal(await signup.getByLabel('Full name').inputValue(), 'River Brooks');
            assert.equal(await email.inputValue(), 'river..studio@example.invalid');
            assert.equal(await password.inputValue(), '');
            assert.deepEqual([state().users, state().customers], [1, 1]);
            const keep = signup.getByRole('checkbox', {name:'Keep this plan for review'});
            assert.equal(await keep.count(), 1);
            assert.ok(await keep.isChecked());
            await keep.press('Space');
            assert.equal(await keep.isChecked(), false);
            if (javascript) {
                // A deliberate replacement must opt back in, with the new plan.
                await signup.locator('.site-auth-plan summary').press('Enter');
                await signup.getByRole('button', {name:/Your own site/}).press('Enter');
                assert.ok(await keep.isChecked());
                assert.equal(await keep.inputValue(), '23');
                await keep.press('Space');
            }
            assert.ok(await keep.evaluate(el => el === document.activeElement));
            assert.equal(await keep.evaluate(el => new FormData(el.form).has('plan')), false);
            assert.ok(await signup.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
            if (javascript) {
                assert.equal(signup.url(), origin + '/register');
                assert.equal(await signup.locator('.site-auth-alternate a').getAttribute('href'), '/login');
            }
            await email.fill('river.studio@example.invalid');
            await password.fill('SYNTHETIC-RETRY-PASSWORD');
            await create.press('Enter');
            await signup.waitForURL(origin + '/catalog');
            assert.equal(await signup.locator('[data-signup-choice]').count(), 0);
            assert.deepEqual(requests.filter(r => r.method === 'POST').map(r => [r.path, r.form.plan]),
                [['/register', '22'], ['/register', undefined]]);
            assert.deepEqual([state().users, state().customers], [2, 2]);
        });
    }

    test('Direct signup for a duplicate email returns to the chosen plan after sign-in and clears the password', async t => {
        const {page, trigger, dialog, state} = await start(t, 390);
        await page.goto(origin + '/register');
        await trigger.click();
        await dialog.getByRole('button', {name:/Your own site/}).click();
        await register(page, 'existing@example.invalid');
        await page.locator('.entry-notices [role=alert]:focus').waitFor();
        assert.equal(await page.locator('#register-password').inputValue(), '');
        await page.getByRole('link', {name:'Sign in'}).last().click();
        await page.waitForURL(origin + '/login?plan=23');
        await page.locator('#login-password').fill('SYNTHETIC-FUNNEL-PASSWORD');
        await page.locator('.site-auth-submit').click();
        await page.waitForURL(origin + '/catalog?plan=23#plan-23');
        assert.equal(await page.locator('[data-signup-choice]').getAttribute('id'), 'plan-23');
        assert.equal(state().users, 1);
    });

    test('Direct signup reflows at double text in forced colors and handles withdrawal', async t => {
        const {page, trigger, dialog, control} = await start(t, 320);
        await control('long-name');
        await page.goto(origin + '/register');
        await page.emulateMedia({forcedColors:'active'});
        await page.evaluate(() => document.documentElement.style.fontSize = '200%');
        await trigger.press('Enter');
        await fits(page);
        await dialog.getByRole('button', {name:/A very long/}).press('Space');
        await fits(page);
        assert.equal(await page.evaluate(() => window.badPlan), undefined);
        await control('remove-plan');
        await register(page);
        await page.waitForURL(origin + '/catalog?plan=22#plan-22');
        await page.getByText('Your earlier plan choice is no longer available.', {exact:false}).waitFor();
        assert.equal(await page.locator('[data-signup-choice]').count(), 0);
    });

    test('Direct signup keeps approval-only and pilot offers private even with no public Builder plans', async t => {
        const {page, trigger, dialog, control} = await start(t, 320);
        await control('approval-plan');
        await control('no-builder');
        await page.goto(origin + '/register');
        assert.doesNotMatch(await page.content(), /Private team name|Raw web hosting|Team email|Your own site|Starter|\?plan=2[2-9]/);
        assert.match(await page.locator('main').innerText(), /Free website plans require account approval/);
        assert.equal(await trigger.count(), 0);
        assert.equal(await dialog.count(), 0);
        assert.equal(await page.locator('input[name=plan]').count(), 0);
        const create = page.getByRole('button', {name: 'Create account', exact: true});
        assert.ok(await create.isEnabled());
        assert.ok((await create.boundingBox()).height >= 44);
        assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
    });

    test('Direct signup links without scripts open a fresh signup tab without transferring credentials', async t => {
        const {page, trigger, requests} = await start(t, 320, false);
        await page.goto(origin + '/register');
        await fill(page);
        await page.evaluate(() => document.documentElement.style.fontSize = '200%');
        await trigger.press('Enter');
        await fits(page);
        const popup = page.waitForEvent('popup');
        await page.getByRole('link', {name:/Starter.*new tab/}).press('Enter');
        const other = await popup;
        await other.waitForURL(origin + '/register?plan=22');
        assert.equal(await other.evaluate(() => window.opener), null);
        assert.equal(await other.locator('#register-password').inputValue(), '');
        assert.equal(await page.locator('#register-password').inputValue(), 'SYNTHETIC-FUNNEL-PASSWORD');
        assert.deepEqual(requests.map(req => req.path), ['/register', '/register']);
        await register(other);
        await other.waitForURL(origin + '/catalog?plan=22#plan-22');
        assert.equal(await other.locator('[data-signup-choice]').getAttribute('id'), 'plan-22');
    });

    test('Direct signup continues with no plan selected as offers change', async t => {
        const {page, trigger, dialog, requests, control} = await start(t, 320);
        await control('remove-plan');
        await page.goto(origin + '/register');
        await trigger.press('Enter');
        assert.equal(await dialog.getByRole('radio').count(), 0);
        assert.equal(await dialog.getByRole('combobox').count(), 0);
        await dialog.getByRole('button', {name:'Decide later'}).press('Enter');
        assert.equal(await page.locator('[name=plan]').count(), 0);
        await control('remove-all-plans');
        await page.reload();
        assert.equal(await trigger.count(), 0);
        await page.getByText('Website plans are unavailable right now.', {exact:false}).waitFor();
        await register(page);
        await page.waitForURL(origin + '/catalog');
        assert.equal(requests.find(req => req.method === 'POST').form.plan, undefined);
    });
}
