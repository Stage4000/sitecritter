import { test } from 'node:test';
import assert from 'node:assert/strict';
import { createServer } from 'node:http';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { pathToFileURL } from 'node:url';

const { chromium } = await import(process.env.PLAYWRIGHT_MODULE
    ? pathToFileURL(resolve(process.env.PLAYWRIGHT_MODULE)).href : 'playwright-core');
const directory = process.env.SIGNUP_TRIAL_HTML_DIR;
assert.ok(directory, 'Render real integration HTML with SIGNUP_TRIAL_HTML_DIR first.');
const css = readFileSync(new URL('../../public/assets/app.css',import.meta.url),'utf8');
const panel = readFileSync(new URL('../../public/assets/panel-product.css', import.meta.url), 'utf8');
const bootstrap = process.env.FORMS_BOOTSTRAP_CSS ? readFileSync(process.env.FORMS_BOOTSTRAP_CSS,'utf8') : '';
for (const [width, javaScriptEnabled] of [[320,false],[1280,true]]) {
    test(`explicit native trial acceptance and recorded dates at ${width}px`,{timeout:30000},async t=>{
        const browser=await chromium.launch({executablePath:process.env.CHROMIUM_BIN || '/usr/bin/chromium'});
        t.after(()=>browser.close());
        const context=await browser.newContext({viewport:{width,height:900},javaScriptEnabled});
        let posts = 0;
        let state = 'review';
        let accepted;
        // Use native POST/303/GET for each transition, including with scripting off.
        // The server only serves the documents rendered by the MariaDB journey.
        const server = createServer(async (request, response) => {
            if (request.method === 'POST') {
                posts++;
                let raw = '';
                for await (const chunk of request) raw += chunk;
                const body = new URLSearchParams(raw);
                if (state === 'review' && request.url === '/trials/1' && body.get('accept_paid_conversion') === '1') {
                    accepted = body;
                    state = 'confirmed';
                } else if (state === 'confirmed' && request.url === '/trials/1/cancel' && body.get('cancel_trial') === '1'
                    && ['terms_sha256', 'trial_identity'].every(field => body.get(field) === accepted.get(field))) {
                    state = 'canceled';
                } else {
                    return response.writeHead(422).end();
                }
                return response.writeHead(303, {Location: '/trials/1'}).end();
            }
            if (request.method !== 'GET' || request.url !== '/trials/1') return response.writeHead(404).end();
            response.writeHead(200, {
                'Content-Type': 'text/html; charset=utf-8',
                'Cache-Control': 'no-store',
                'Content-Security-Policy': "script-src 'none'",
            });
            response.end(readFileSync(resolve(directory, state + '.html')));
        });
        await new Promise((ready, reject) => server.once('error', reject).listen(0, '127.0.0.1', ready));
        t.after(() => server.close());
        const origin = 'http://127.0.0.1:' + server.address().port;
        await context.route('**/*', async route => {
            const url = new URL(route.request().url());
            if (url.origin === origin && ['/trials/1', '/trials/1/cancel'].includes(url.pathname)) return route.continue();
            if (url.pathname === '/assets/panel-product.css') {
                return route.fulfill({ contentType: 'text/css', body: panel });
            }
            if(url.pathname.endsWith('.css')){return route.fulfill({contentType:'text/css',body:url.href.includes('bootstrap')?bootstrap:css});}
            return route.abort();
        });
        const page=await context.newPage();page.setDefaultTimeout(5000);
        await page.goto(origin + '/trials/1');
        const summary = await page.locator('main .site-trial-heading').innerText();
        assert.match(summary, /14-day trial[\s\S]*invoice is created for \$12\.70 USD per month\. No automatic charge\./);
        const stages = page.getByRole('region', { name: 'What happens at trial end' }).getByRole('listitem');
        assert.equal(await stages.count(), 3);
        assert.equal(await stages.nth(1).getByText('$12.70 USD per month.').isVisible(), true);
        assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), true);
        const form=page.locator('form[action="/trials/1"]');
        const consent=form.getByRole('checkbox');
        assert.equal(await consent.isChecked(),false);
        assert.equal(await form.evaluate(f=>f.checkValidity()),false);
        await form.getByRole('button',{name:'Accept terms and request trial'}).click();
        assert.equal(posts,0);
        assert.match(await form.innerText(),/14-day trial and the automatic unpaid invoice at \$12\.70 USD per month/);
        assert.match(await page.locator('main').innerText(), /unpaid invoice[\s\S]*not be charged automatically[\s\S]*paid service period starts only after/);
        await consent.check();assert.equal(await form.evaluate(f=>f.checkValidity()),true);
        const [confirmation] = await Promise.all([
            page.waitForResponse(r => r.request().method() === 'POST' && r.url().endsWith('/trials/1')),
            form.getByRole('button', { name: 'Accept terms and request trial' }).click(),
        ]);
        assert.equal(confirmation.status(), 303);
        await page.getByRole('status').filter({hasText: 'request is recorded'}).waitFor();
        assert.equal(posts, 1);
        assert.match(accepted.get('terms_sha256'), /^[a-f0-9]{64}$/);
        assert.ok(accepted.get('trial_identity'));
        assert.equal(await page.locator('form[action="/trials/1"]').count(),0);
        assert.match(await page.locator('main').innerText(),/\$12\.70 USD per month/);
        assert.match(await page.getByRole('status').innerText(),/request is recorded.*setup has not started/);
        assert.equal(await page.locator('dl time[datetime$="Z"]').count(),2);
        assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=window.innerWidth+1),true);
        assert.equal(posts,1);
        const sections = page.getByRole('navigation', { name: 'Trial sections' });
        await sections.getByRole('link', { name: 'Cancellation' }).press('Enter');
        await page.locator('#trial-cancel-heading:focus').waitFor();
        await page.keyboard.press('Tab');
        const cancelForm=page.locator('form[action="/trials/1/cancel"]');
        assert.equal(await cancelForm.getByRole('checkbox').evaluate(el => el === document.activeElement), true);
        await cancelForm.getByRole('link', { name: 'Back to overview' }).press('Enter');
        await page.locator('#trial-overview:focus').waitFor();
        assert.equal(posts, 1);
        assert.equal(await cancelForm.getByRole('checkbox').isChecked(),false);
        assert.equal(await cancelForm.evaluate(f=>f.checkValidity()),false);
        await cancelForm.getByRole('button').click();assert.equal(posts,1);
        await cancelForm.getByRole('checkbox').check();
        const [cancellation] = await Promise.all([
            page.waitForResponse(r => r.request().method() === 'POST' && r.url().endsWith('/cancel')),
            cancelForm.getByRole('button').click(),
        ]);
        assert.equal(cancellation.status(), 303);
        await page.getByRole('status').filter({hasText: 'No invoice will be created'}).waitFor();
        assert.equal(posts, 2);
        assert.equal(await page.locator('form[action="/trials/1/cancel"]').count(),0);
        assert.match(await page.getByRole('status').innerText(),/No invoice will be created from this trial/);
        assert.match(await page.locator('main').innerText(),/Original trial end/);
        assert.equal(await page.locator('dl time[datetime$="Z"], p > time[datetime$="Z"]').count(),3);
        assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=window.innerWidth+1),true);
    });
}
