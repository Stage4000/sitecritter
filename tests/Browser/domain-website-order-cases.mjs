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
const allowedPath = /^\/(?:register|catalog|domains(?:\/(?:\d+|website(?:\/(?:review|order|\d+(?:\/retry)?))?))?|billing\/invoices\/\d+)$/;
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
    child = spawn(process.env.PHP_BINARY || 'php', [fileURLToPath(new URL('./domain-order-fixture.php', import.meta.url)), '--paired'],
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
    test('Paired domain and website from signup through independent recovery at ' + width + 'px ' + theme, {timeout: 60000}, async t => {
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
        page.setDefaultTimeout(9000);
        await page.goto(origin + '/register');
        await page.locator('[name="company_name"]').fill('Silver Pine');
        await page.locator('[name="full_name"]').fill('Devon Dale');
        await page.locator('[name="email"]').fill('orders' + width + '@example.invalid');
        await page.locator('[name="password"]').fill(randomUUID());
        await enter(button('Create account'), /\/catalog(?:\?|$)/);
        await enter(link('Find a domain ending in .com'), origin + '/domains?ending=com');
        const path = origin + '/domains/website';
        await enter(link('Domain and website orders'), path);
        await shot('choose');
        const name = 'studio' + width + '.com';
        await page.getByLabel('Domain name', {exact:true}).fill(name);
        const plan = page.getByRole('radio', {name:/Portfolio/});
        await plan.press('Space');
        assert.ok(await plan.isChecked());
        const choices = await page.locator('[name="website"]').evaluateAll(options => options.map(o => o.value));
        assert.deepEqual(choices.sort(), ['101', '60']);
        await enter(button('Review both items'), path + '/review');
        await shot('review');
        const view = page.locator('.paired-order');
        assert.equal(await view.locator('h1').innerText(), name);
        for (const amount of ['$18.99', '$22.49', '$12.50', '$31.49']) {
            assert.ok((await view.innerText()).includes(amount), amount);
        }
        assert.equal(await view.locator('input:checked').count(), 0);
        const choice = js ? 'Automatically' : 'Manually';
        await page.getByRole('radio', {name:choice, exact:true}).press('Space');
        await page.getByRole('checkbox', {name:/I confirm the contact/}).press('Space');
        const failure = js ? 'domain' : 'website';
        assert.ok((await exchange({fail:failure})).ready);
        await enter(button('Place test order'), /\/domains\/website\/\d+$/);
        const receipt = page.url();
        await shot('partial');
        const retry = button(js ? 'Retry registration only' : 'Retry hosting only');
        assert.ok(await retry.isVisible());
        assert.equal(await view.getByRole('button').count(), 1);
        assert.ok((await view.innerText()).includes(js ? 'Hosting invoice created' : 'Registration simulated'));
        assert.ok((await exchange({fail:'none'})).ready);
        await retry.focus();
        await Promise.all([
            page.waitForResponse(response => response.url() === receipt + '/retry' && response.status() === 303),
            retry.press('Enter'),
        ]);
        await view.getByText('Both items recorded').waitFor();
        assert.equal(page.url(), receipt);
        await page.reload();
        assert.equal(await view.getByRole('button').count(), 0);
        await shot('saved');
        await enter(link('Domain and website orders'), path);
        await enter(view.getByRole('link', {name:new RegExp(name)}), receipt);
        await enter(link('View domain and current renewal choice'), /\/domains\/\d+$/);
        assert.ok((await page.locator('.domain-shop').innerText()).includes(name));
        await page.goBack();
        await enter(view.getByRole('link', {name:/Review invoice #/}), /\/billing\/invoices\/\d+$/);
        const invoice = await page.locator('body').innerText();
        assert.match(invoice, /Saved invoice total\s+12\.50 USD/);
        assert.match(invoice, /Studio \/ Portfolio/);
        assert.deepEqual(requests.filter(([method, path]) => method === 'POST' && path.startsWith('/domains')), [
            ['POST', '/domains/website/review', 200], ['POST', '/domains/website/order', 303],
            ['POST', new URL(receipt).pathname + '/retry', 303],
        ]);
        assert.deepEqual(requests.filter(([, , status]) => status >= 400), []);
        assert.deepEqual(problems, []);
    });
}
