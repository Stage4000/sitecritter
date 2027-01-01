import {after, before, test} from 'node:test';
import assert from 'node:assert/strict';
import {once} from 'node:events';
import {spawn} from 'node:child_process';
import {createInterface} from 'node:readline';
import {fileURLToPath, pathToFileURL} from 'node:url';
import {randomUUID} from 'node:crypto';

import {createServer} from 'node:http';
const {chromium} = await import(process.env.PLAYWRIGHT_MODULE ? pathToFileURL(process.env.PLAYWRIGHT_MODULE).href : 'playwright-core');
let browser, child, responses, completion;
let pending = Promise.resolve();
const allowedPath = /^\/(?:register|catalog|dashboard|services\/\d+|domains(?:\/(?:search|order|\d+(?:\/(?:website|renewal))?))?)$/;
const exchange = input => {
    const result = pending.then(async () => {
        if (input) child.stdin.write(JSON.stringify(input) + '\n');
        const row = await responses.next();
        assert.equal(row.done, false, 'The local checkout fixture ended unexpectedly');
        return JSON.parse(row.value);
    });
    pending = result.catch(() => {});
    return result;
};

before(async () => {
    child = spawn(process.env.PHP_BINARY || 'php', [fileURLToPath(new URL('./domain-order-fixture.php', import.meta.url))],
        {stdio: ['pipe', 'pipe', 'inherit']});
    completion = once(child, 'close');
    responses = createInterface({input: child.stdout, crlfDelay: Infinity})[Symbol.asyncIterator]();
    assert.ok((await exchange()).ready);
    browser = await chromium.launch({executablePath: process.env.CHROMIUM_BIN || '/usr/bin/chromium'});
});
after(async () => {
    try {
        await browser?.close();
    } finally {
        await pending;
        child.stdin.end();
        assert.equal((await completion)[0], 0);
    }
});

for (const [width, theme, js, scale] of [[320,'dark',false,2], [390,'light',true,1], [768,'dark',true,1], [1440,'light',false,1]]) {
    test('Annual domain from registration to saved terms at ' + width + 'px ' + theme, {timeout: 60000}, async t => {
        assert.ok((await exchange({newAccount:true})).ready);
        const context = await browser.newContext({viewport: {width, height: 960}, javaScriptEnabled: js, colorScheme: theme});
        t.after(() => context.close());
        if (js) await context.addInitScript(mode => localStorage.setItem('sitecritter:appearance', mode), theme);
        const page = await context.newPage();
        const problems = [], requests = [];
        page.on('pageerror', error => problems.push(error.message));
        // A browser may follow a 303 outside interception. Serve both legs on
        // loopback so the real Location header, method change and body are exercised.
        const local = createServer(async (req, res) => {
            try {
                const url = new URL(req.url, origin);
                assert.equal(url.origin, origin);
                if (url.pathname === '/favicon.ico') return res.writeHead(204).end();
                assert.match(url.pathname, allowedPath);
                let body = '';
                for await (const chunk of req) body += chunk;
                const form = Object.fromEntries(new URLSearchParams(body));
                const result = await exchange({path: url.pathname + url.search, form});
                requests.push([req.method, url.pathname, result.status]);
                if (result.headers.Location) assert.equal(new URL(result.headers.Location, origin).origin, origin);
                if (url.pathname.startsWith('/domains')) assert.match(result.headers['Cache-Control'], /no-store/);
                res.writeHead(result.status, result.headers).end(result.html);
            } catch (error) {
                problems.push(error.message);
                res.writeHead(500).end();
            }
        });
        local.listen(0, '127.0.0.1');
        await once(local, 'listening');
        const origin = 'http://127.0.0.1:' + local.address().port;
        t.after(async () => {
            local.closeAllConnections();
            await new Promise(resolve => local.close(resolve));
        });
        await context.route('**/*', async route => {
            const req = route.request(), url = new URL(req.url());
            if (url.href === 'https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css') {
                return route.fulfill({path: process.env.FORMS_BOOTSTRAP_CSS, contentType: 'text/css'});
            }
            if (url.origin === origin && /^\/assets\/(?:scenes\/)?[a-zA-Z0-9._-]+\.(?:css|js|webp|svg)$/.test(url.pathname)) {
                return route.fulfill({path:fileURLToPath(new URL('../../public' + url.pathname, import.meta.url))});
            }
            if (url.origin !== origin || !allowedPath.test(url.pathname)) {
                problems.push(url.origin + url.pathname);
                return route.abort();
            }
            return route.continue();
        });
        const shot = async label => {
            if (scale > 1) await page.evaluate(size => document.documentElement.style.fontSize = size * 100 + '%', scale);
            if (process.env.SC_ORDER_SHOTS) await page.screenshot({fullPage:true,
                path:process.env.SC_ORDER_SHOTS + '/' + width + '-' + label + '.png'});
            const fit = await page.evaluate(() => {
                const left = [], root = document.documentElement;
                for (const target of document.querySelectorAll('.domain-shop :is(input,button,a,h1,legend,dd,summary)')) {
                    const box = target.getBoundingClientRect();
                    if (box.width && (box.left < -1 || box.right > root.clientWidth + 1 || target.clientWidth + 1 < target.scrollWidth)) {
                        left.push([target.tagName, target.className, Math.floor(box.right)]);
                    }
                }
                return [root.scrollWidth <= root.clientWidth + 1, left];
            });
            assert.deepEqual(fit, [true, []], label + ' at ' + width + 'px ' + JSON.stringify(fit));
        };
        const enter = async (control, target) => {
            await control.focus();
            await Promise.all([page.waitForURL(target), control.press('Enter')]);
            await page.waitForLoadState('load');
        };
        const link = name => page.getByRole('link', {name, exact:true});
        const button = name => page.getByRole('button', {name, exact:true});
        await page.goto(origin + '/register');
        await page.locator('[name="company_name"]').fill('Silver Pine');
        await page.locator('[name="full_name"]').fill('Devon Dale');
        await page.locator('[name="email"]').fill('orders' + width + '@example.invalid');
        await page.locator('[name="password"]').fill(randomUUID());
        await enter(button('Create account'), /\/catalog(?:\?|$)/);
        await shot('catalog');
        for (const [id, suffix, registration, renewal] of [[94, 'com', '18.99', '22.49'], [95, 'net', '21.50', '24.95']]) {
            const card = page.locator('#plan-' + id);
            const copy = (await card.innerText()).replace(/\s+/g, ' ');
            assert.ok(copy.includes('First year $' + registration + ' USD'), copy);
            assert.ok(copy.includes('Annual renewal $' + renewal + ' USD'), copy);
            assert.ok(!copy.includes('$' + registration + ' / year'), copy);
            assert.equal(await card.locator('form').count(), 0);
            const find = card.getByRole('link', {name:'Find a domain ending in .' + suffix, exact:true});
            assert.ok((await find.boundingBox()).height >= 44);
            assert.ok(await card.locator('dt, dd, a').evaluateAll(cells => cells.every(cell => {
                const box = cell.getBoundingClientRect();
                return box.left >= 0 && box.right <= document.documentElement.clientWidth + 1
                    && cell.scrollWidth <= cell.clientWidth + 1;
            })));
        }
        assert.match(await page.locator('#plan-94').innerText(), /\$22\.49 USD/);
        await enter(link('Find a domain ending in .net'), origin + '/domains?ending=net');
        const example = page.getByLabel('Domain name', {exact:true});
        assert.equal(await example.getAttribute('placeholder'), 'studio.net');
        assert.equal(await example.inputValue(), '');
        assert.match(await page.locator('#ds-ending').innerText(), /ending in .net/);
        await shot('net');
        await enter(page.locator('.domain-shop').getByRole('link', {name:'Plans', exact:true}), origin + '/catalog');
        await enter(page.locator('#plan-94').getByRole('link',{name:'Find a domain'}), origin + '/domains?ending=com');
        await shot('search');
        const input = page.getByLabel('Domain name', {exact:true});
        await input.fill('taken.com');
        await enter(button('Check name'), origin + '/domains/search');
        assert.match(await page.getByRole('alert').innerText(), /unavailable/);
        assert.equal(await input.inputValue(), 'taken.com');
        const unavailable = await page.getByRole('alert').innerText();
        await input.fill('evergreen.com');
        await Promise.all([
            page.waitForResponse(r => r.url() === origin + '/domains/search' && r.status() === 422),
            button('Check name').press('Enter'),
        ]);
        await page.waitForLoadState('load');
        assert.equal(await input.inputValue(), 'evergreen.com');
        assert.equal(await page.getByRole('alert').innerText(), unavailable);
        assert.equal(await button('Place test order').count(), 0);
        assert.doesNotMatch(await page.locator('body').innerText(), /fixture-private-id|custody@example\.invalid|Existing owner/);
        const name = width === 1440 ? 'silverpinestudio.com' : 'studio-' + 'a'.repeat(48) + width + '.com';
        await input.fill(name);
        await button('Check name').press('Enter');
        await page.getByRole('heading', {name,exact:true}).waitFor();
        await page.waitForLoadState('load');
        assert.equal(await page.locator('.ds-review input:checked').count(), 0);
        await shot('review');
        await button('Place test order').press('Enter');
        assert.equal(requests.some(([,path]) => path === '/domains/order'), false);
        const automatic = width === 768;
        const renewal = page.getByRole('radio', {name: automatic ? /Automatic renewal/ : /Renew manually/});
        await renewal.press('Space');
        assert.equal(await renewal.isChecked(), true);
        await button('Place test order').press('Enter');
        assert.equal(requests.some(([,path]) => path === '/domains/order'), false);
        await page.getByRole('checkbox', {name:/I confirm/}).press('Space');
        await enter(button('Place test order'), /\/domains\/\d+$/);
        const receipt = page.url();
        await shot('receipt');
        assert.match(await page.locator('.domain-shop').innerText(), /No hosting linked/);
        assert.match(await page.locator('.domain-shop').innerText(), automatic ? /Automatic/ : /Manual/);
        assert.match(await page.locator('.domain-shop').innerText(), /No renewal or payment is scheduled/);
        await enter(link('View saved domains'), origin + '/domains');
        await shot('saved');
        await enter(page.locator('a.ds-domain').filter({hasText:name}), receipt);
        await page.goto(origin + '/dashboard?service_search=nomatch');
        const details = link('View registration and renewal for ' + name);
        assert.equal(await details.count(), 0);
        await page.goto(origin + '/dashboard?service_search=' + name.slice(0, 6));
        assert.equal(await details.count(), 1);
        await enter(details, receipt);
        await page.goto(origin + '/dashboard');
        if (process.env.SC_ORDER_SHOTS) await page.locator('[aria-labelledby="domains"]').screenshot({
            path:process.env.SC_ORDER_SHOTS + '/' + width + '-dashboard.png'});
        await enter(link('Manage standalone domains'), origin + '/domains');
        assert.equal(await page.locator('a.ds-domain').count(), 1);
        // Only now supply an independently provisioned, same-account website.
        const {host, owner} = await exchange({existingWebsite:true});
        await enter(page.locator('a.ds-domain').filter({hasText:name}), receipt);
        const radio = page.getByRole('radio', {name:new RegExp('Silver Pine ' + owner + ' ')});
        assert.equal(await page.locator('#website-link input[type="radio"]').count(), 1);
        await shot('choose-site');
        await radio.press('Space');
        await page.getByRole('checkbox', {name:/No new purchase/}).press('Space');
        const saved = receipt + '#website-link';
        await enter(button('Save website link'), saved);
        await page.locator('#website-link:focus').waitFor({state:'visible'});
        await shot('linked');
        await enter(link('Review website domains'), origin + '/services/' + host + '#domains');
        await enter(link('Review ' + name), saved);
        const remove = button('Remove website link');
        await remove.press('Enter');
        const association = new URL(receipt).pathname + '/website';
        assert.deepEqual(requests.filter(([,path]) => path === association), [['POST',association,303]]);
        await page.getByRole('checkbox', {name:/Remove only/}).press('Space');
        await Promise.all([page.waitForResponse(r => r.url() === origin + association && r.status() === 303),
            remove.press('Enter')]);
        await radio.waitFor({state:'visible'});
        assert.match(await page.locator('.domain-shop').innerText(), /No hosting linked/);
        assert.match(await page.locator('.domain-shop').innerText(), automatic ? /Automatic/ : /Manual/);
        assert.deepEqual(requests.filter(([,path]) => path === association), [['POST',association,303],['POST',association,303]]);
        const panel = page.locator('#renewal');
        const status = panel.locator('.ds-current strong');
        const original = automatic ? 'Automatic' : 'Manual';
        const current = automatic ? 'Manual' : 'Automatic';
        const preference = new URL(receipt).pathname + '/renewal';
        assert.equal(await status.innerText(), original);
        await enter(link('Review current choice'), receipt + '#renewal');
        await page.locator('#renewal:focus').waitFor({state:'visible'});
        await panel.locator('summary').press('Enter');
        await shot('renewal-review');
        const confirm = panel.getByRole('checkbox');
        assert.equal(await confirm.isChecked(), false);
        const save = button('Save renewal choice');
        await save.press('Enter');
        assert.equal(requests.some(([,path]) => path === preference), false);
        await confirm.press('Space');
        await Promise.all([page.waitForResponse(r => r.url() === origin + preference && r.status() === 303),
            save.press('Enter')]);
        await status.filter({hasText:current}).waitFor();
        await page.locator('#renewal:focus').waitFor({state:'visible'});
        await shot('renewal-saved');
        assert.equal(page.url(), receipt + '#renewal');
        await page.reload();
        assert.equal(await status.innerText(), current);
        assert.equal(await page.locator('.ds-summary div').filter({hasText:'Renewal at checkout'}).locator('dd').innerText(), original);
        assert.deepEqual(requests.filter(([,path]) => path === preference), [['POST',preference,303]]);
        assert.deepEqual(requests.filter(([,path]) => path === '/domains/order'), [['POST','/domains/order',303]]);
        assert.deepEqual(problems, []);
    });
}
