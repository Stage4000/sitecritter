import assert from 'node:assert/strict';

const servers = ['ns1.example.invalid', 'ns2.example.invalid'];
const section = page => page.getByRole('region', {name: 'Delegation instructions', exact: true});

export function registerDelegationCases({test, environment, origin, fits}) {
    const url = origin + '/services/10#site-dns-nameservers';
    for (const [width, theme] of [[320, 'dark'], [390, 'light'], [768, 'dark'], [1440, 'light']]) {
        test('Nameserver comparison is local, complete and separate from the saved DNS check at ' + width, async t => {
            const {page} = await environment(t, {width, theme});
            await page.goto(url);
            const panel = section(page);
            const domain = page.locator('#connected-domain-21');
            const saved = await domain.innerText();
            const requests = [];
            page.on('request', request => requests.push(request.url()));
            assert.equal(await panel.locator('form, [name]').count(), 0);
            assert.equal(await panel.locator('details').evaluate(el => el.open), false);
            assert.deepEqual(await panel.locator('code').allTextContents(), servers);
            assert.equal(await domain.locator('.status-pill').textContent(), 'DNS pending');
            const summary = panel.locator('summary');
            await summary.press('Enter');
            await page.keyboard.press('Tab');
            const input = panel.getByLabel('Nameservers at your registrar');
            const check = panel.getByRole('button', {name: 'Compare lists'});
            const result = panel.locator('.delegation-result');
            assert.ok(await input.evaluate(el => el.matches(':focus') && el.form === null));
            await input.fill(' NS2.EXAMPLE.invalid. \n\n ns1.example.invalid ');
            await page.keyboard.press('Tab');
            assert.ok(await check.evaluate(el => el.matches(':focus')));
            await page.keyboard.press('Enter');
            assert.equal(await result.getAttribute('data-outcome'), 'same');
            assert.match(await result.innerText(), /Run a delegation check/);
            assert.doesNotMatch(await result.innerText(), /verified|DNS ready|successful/i);

            await input.fill('ns2.example.invalid\nold.example.invalid\nNS2.example.invalid.');
            assert.equal(await result.textContent(), '', 'Editing invalidates an earlier match immediately');
            await check.press('Enter');
            assert.equal(await result.getAttribute('data-outcome'), 'review');
            assert.deepEqual(await result.locator('li').allTextContents(), [servers[0], 'old.example.invalid', servers[1]]);
            assert.deepEqual(await result.locator('p').allTextContents(),
                ['Missing from your list', 'Not on the expected list', 'Listed more than once']);
            await input.fill(servers.join('\n') + '\nold.example.invalid');
            await check.press('Enter');
            assert.equal(await result.getAttribute('data-outcome'), 'review', 'An extra authority cannot pass');
            assert.deepEqual(await result.locator('li').allTextContents(), ['old.example.invalid']);
            for (const button of await panel.locator('button:visible, summary').all()) {
                const box = await button.boundingBox();
                assert.ok(box.width >= 44 && box.height >= 44);
            }
            if (width === 320) await page.evaluate(() => { document.documentElement.style.fontSize = '200%'; });
            await fits(page);
            await panel.getByRole('button', {name: 'Clear', exact: true}).press('Enter');
            assert.ok(await input.evaluate(el => el.matches(':focus') && el.value === ''));
            assert.equal(await result.textContent(), '');
            assert.equal(await domain.innerText(), saved);
            assert.deepEqual(requests, []);
            assert.equal(page.url(), url);
            await panel.getByRole('link', {name: 'Review connected domains'}).press('Enter');
            await page.locator('#domains:focus').waitFor();
            assert.deepEqual(requests, []);
        });
    }

    test('Nameserver comparison rejects partial and oversized pastes without reflecting invalid input', async t => {
        const {page} = await environment(t, {width: 390});
        await page.goto(url);
        const panel = section(page);
        await panel.locator('summary').click();
        const input = panel.locator('#delegation-observed');
        const result = panel.locator('.delegation-result');
        for (const value of ['https://ns1.example.invalid', 'ns1.example.invalid..', 'ns1..example.invalid',
            '192.0.2.3', 'ns2.example.invalid:53', 'ns1.example.invalid,ns2.example.invalid', '-test.example',
            'a'.repeat(64) + '.example', 'münchen.example', '<img src=/private>', 'x'.repeat(8192)]) {
            await input.fill(servers.join('\n') + '\n' + value);
            await panel.locator('[data-compare]').click();
            assert.equal(await result.getAttribute('data-outcome'), 'invalid');
            assert.equal(await input.getAttribute('aria-invalid'), 'true');
            assert.equal(await result.locator('img, a, script').count(), 0);
            assert.ok(!(await result.innerText()).includes(value));
            assert.match(await result.innerText(), /Check line 3|too long/);
        }
        await input.fill('');
        await panel.locator('[data-compare]').press('Enter');
        assert.match(await result.innerText(), /Paste the nameservers/);
        await input.fill(servers.join('\n'));
        assert.equal(await input.getAttribute('aria-invalid'), null);
        await panel.locator('[data-compare]').press('Enter');
        await page.evaluate(() => dispatchEvent(new PageTransitionEvent('pagehide', {persisted: true})));
        assert.equal(await input.inputValue(), '');
        assert.equal(await result.textContent(), '');
    });

    test('Nameserver copy needs intent, uses visible values only and falls back to manual selection', async t => {
        const {page} = await environment(t, {width: 320});
        await page.addInitScript(() => {
            window.copies = [];
            Object.defineProperty(navigator, 'clipboard', {value: {writeText: async text => {
                window.copies.push(text);
                if (window.copies.length === 3) throw new Error('permission denied');
            }}});
        });
        await page.goto(url);
        const panel = section(page);
        const copyList = panel.getByRole('button', {name: 'Copy list of expected nameservers'});
        const feedback = panel.locator('[data-copy-feedback]');
        assert.deepEqual(await page.evaluate(() => window.copies), []);
        await panel.getByRole('button', {name: 'Copy ' + servers[1]}).press('Enter');
        assert.equal(await feedback.textContent(), servers[1] + ' copied.');
        await copyList.press('Enter');
        assert.deepEqual(await page.evaluate(() => window.copies), [servers[1], servers.join('\n')]);
        await copyList.press('Enter');
        const fallback = panel.locator('#delegation-copy');
        assert.ok(await fallback.evaluate(el => el.matches(':focus') && el.readOnly &&
            el.selectionStart === 0 && el.selectionEnd === el.value.length));
        assert.equal(await fallback.inputValue(), servers.join('\n'));
        assert.match(await feedback.innerText(), /Copy command/);
        await fits(page);
        await copyList.press('Enter');
        assert.ok(await fallback.isHidden());
        assert.equal(await feedback.textContent(), 'Nameserver list copied.');
    });

    test('Nameserver copy never steals focus after a delayed clipboard denial', async t => {
        const {page} = await environment(t);
        await page.addInitScript(() => {
            Object.defineProperty(navigator, 'clipboard', {value: {writeText: () =>
                new Promise((resolve, reject) => { window.deny = () => reject(new Error('denied')); })}});
        });
        await page.goto(url);
        const panel = section(page);
        await panel.locator('[data-copy-list]').click();
        await panel.locator('summary').press('Enter');
        const input = panel.locator('#delegation-observed');
        await input.fill('ns3.example.invalid');
        await page.evaluate(() => window.deny());
        await panel.locator('#delegation-copy').waitFor();
        assert.ok(await input.evaluate(el => el.matches(':focus')));
        assert.equal(await input.inputValue(), 'ns3.example.invalid');
        assert.match(await panel.locator('[data-copy-feedback]').innerText(), /Select and copy/);
    });

    test('Nameserver instructions keep manual values and domain navigation without JavaScript', async t => {
        const {page} = await environment(t, {width: 320, javascript: false});
        await page.goto(url);
        const panel = section(page);
        assert.deepEqual(await panel.locator('code').allTextContents(), servers);
        assert.equal(await panel.locator('button:visible, textarea:visible, details:visible').count(), 0);
        assert.deepEqual(await panel.getByRole('link').evaluateAll(nodes => nodes.map(link => link.hash)), ['#domains', '#ssl']);
        await fits(page);
        await page.goto(origin + '/services/11');
        assert.equal(await page.locator('#site-dns-nameservers, [data-domain-delegation]').count(), 0);
    });
}
