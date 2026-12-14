import { test } from 'node:test';
import assert from 'node:assert/strict';

export function registerPlanChoiceCases({ environment, origin }) {
    const account = (t, javascript = true) => environment(t, { width: 320, theme: 'dark', javascript });

    for (const entry of ['/register', '/login']) {
        test(entry + ' switches the hint and terms together while preserving typed fields until explicit submission', async t => {
            const { page, requests, fixture } = await account(t);
            await page.goto(origin + entry + '?plan=23');
            if (entry === '/register') {
                await page.getByLabel('Business name').fill('Synthetic Business');
                await page.getByLabel('Full name').fill('Synthetic Owner');
            }
            const email = entry === '/register' ? 'new@example.invalid' : 'existing@example.invalid';
            await page.getByLabel('Email', { exact: true }).fill(email);
            const password = page.getByLabel('Password', { exact: true });
            await password.fill('SYNTHETIC-FUNNEL-PASSWORD');
            const picker = page.locator('.site-auth-plan summary');
            for (const id of ['22', '23', '22']) {
                await picker.press('Enter');
                const option = page.getByRole('button', { name: /Choose .*Website Hosting/ });
                assert.ok((await option.boundingBox()).height >= 44);
                await option.press('Space');
                assert.equal(await picker.evaluate(el => el === document.activeElement), true);
                const terms = await page.locator('[data-current-plan]').innerText();
                assert.match(terms, id === '22' ? /Starter.*\$12\.00 USD \/ month.*10 GB storage · Builder included/s
                                              : /Your own site.*\$20\.00 USD \/ month.*25 GB storage · No Builder/s);
                assert.equal(await page.locator('.site-auth-plan-name').innerText(), id === '22' ? 'Starter' : 'Your own site');
                assert.equal(page.url(), origin + entry + '?plan=' + id);
                assert.equal(await page.locator('form [name=plan]').inputValue(), id);
                const links = page.locator('.site-header-actions a, .site-auth-alternate a:not([href="/forgot-password"])');
                for (const link of await links.all()) {
                    const path = await link.evaluate(el => el.pathname);
                    assert.equal(await link.getAttribute('href'), path + '?plan=' + id);
                }
                assert.equal(await page.getByLabel('Email', { exact: true }).inputValue(), email);
                assert.equal(await password.inputValue(), 'SYNTHETIC-FUNNEL-PASSWORD');
                assert.equal(requests.length, 1);
            }
            await fixture({ control: 'price' });
            await page.locator('.site-auth-submit').click();
            await page.waitForURL(origin + '/catalog?plan=22#plan-22');
            assert.deepEqual(requests.filter(r => r.method === 'POST').map(({ method, path, form }) => ({ method, path, plan: form.plan })), [{ method: 'POST', path: entry, plan: '22' }]);
            assert.match(await page.locator('#plan-22[data-signup-choice]').innerText(), /\$19\.25/);
        });

        test(entry + ' without scripts opens only the public choice in a fresh tab and leaves input in place', async t => {
            const { page, requests, fixture } = await account(t, false);
            await fixture({ control: 'approval-plan' });
            await page.goto(origin + entry + '?plan=29');
            assert.doesNotMatch(await page.content(), /Private team name|\$0\.00|Raw web hosting/);
            await page.getByText('Free website plans require account approval.').waitFor();
            await page.getByLabel('Password', { exact: true }).fill('SYNTHETIC-FUNNEL-PASSWORD');
            await page.locator('.site-auth-plan summary').press('Enter');
            const popup = page.waitForEvent('popup');
            await page.getByRole('link', { name: /Starter.*new tab/ }).press('Enter');
            const other = await popup;
            await other.waitForURL(origin + entry + '?plan=22');
            assert.equal(await other.evaluate(() => window.opener), null);
            assert.equal(await other.getByLabel('Password', { exact: true }).inputValue(), '');
            assert.equal(await page.getByLabel('Password', { exact: true }).inputValue(), 'SYNTHETIC-FUNNEL-PASSWORD');
            assert.equal(page.url(), origin + entry + '?plan=29');
            assert.deepEqual(requests.map(r => r.method + ' ' + r.path), ['GET ' + entry, 'GET ' + entry]);
        });
    }

    test('failed sign-in after changing the plan clears the password and rechecks the selected price', async t => {
        const { page, fixture } = await account(t);
        await page.goto(origin + '/login?plan=23');
        await page.getByLabel('Email', { exact: true }).fill('existing@example.invalid');
        await page.getByLabel('Password', { exact: true }).fill('wrong');
        await page.locator('.site-auth-plan summary').click();
        await page.getByRole('button', { name: /Starter/ }).click();
        await fixture({ control: 'price' });
        await page.locator('.site-auth-submit').click();
        await page.getByRole('alert').filter({ hasText: 'Invalid email or password.' }).waitFor();
        assert.equal(await page.getByLabel('Email', { exact: true }).inputValue(), 'existing@example.invalid');
        assert.equal(await page.getByLabel('Password', { exact: true }).inputValue(), '');
        assert.equal(await page.locator('form [name=plan]').inputValue(), '22');
        assert.match(await page.locator('[data-current-plan]').innerText(), /Starter.*\$19\.25/s);
        assert.equal(await page.getByRole('link', { name: 'Forgot your password?' }).getAttribute('href'), '/forgot-password');
    });

    test('unavailable choice recovers at double text size and withdrawal never leaves a stale rate', async t => {
        const { page, fixture } = await account(t);
        await fixture({ control: 'long-name' });
        await page.goto(origin + '/register?plan=999');
        await page.locator('html').evaluate(el => el.style.fontSize = '200%');
        await page.locator('.site-auth-plan summary').press('Enter');
        assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true);
        await page.getByRole('button', { name: /A very long/ }).press('Enter');
        assert.equal(await page.evaluate(() => !window.badPlan && document.documentElement.scrollWidth <= innerWidth), true);
        await fixture({ control: 'remove-plan' });
        await page.reload();
        await page.getByText('That plan can’t be confirmed right now.').waitFor();
        assert.doesNotMatch(await page.locator('.site-auth-plan').textContent(), /\$12\.00|A very long/);
        await page.locator('.site-auth-plan summary').press('Enter');
        await page.getByRole('button', { name: /Your own site/ }).press('Enter');
        assert.equal(await page.locator('form [name=plan]').inputValue(), '23');
        assert.equal(await page.locator('[data-current-plan]').evaluate(el => el === document.activeElement), true);
        assert.equal(await page.locator('.site-auth-plan summary').isVisible(), false);
    });
}
