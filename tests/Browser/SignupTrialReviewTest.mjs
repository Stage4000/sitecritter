import { test } from 'node:test';
import assert from 'node:assert/strict';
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
        let posts=0;
        let acknowledgePost;
        const posted=new Promise(resolve=>{acknowledgePost=resolve;});
        await context.route('**/*',async route=>{
            if(route.request().method()==='POST'){posts++;acknowledgePost();return route.fulfill({status:204,body:''});}
            const url=new URL(route.request().url());
            if(url.pathname==='/trials/1'){
                const html=readFileSync(resolve(directory,url.searchParams.has('canceled')?'canceled.html':url.searchParams.has('recorded')?'confirmed.html':'review.html'),'utf8');
                // Exercise native navigation and forms without rewriting the rendered HTML.
                return route.fulfill({
                    contentType: 'text/html',
                    headers: { 'content-security-policy': "script-src 'none'" },
                    body: html,
                });
            }
            if (url.pathname === '/assets/panel-product.css') {
                return route.fulfill({ contentType: 'text/css', body: panel });
            }
            if(url.pathname.endsWith('.css')){return route.fulfill({contentType:'text/css',body:url.href.includes('bootstrap')?bootstrap:css});}
            return route.abort();
        });
        const page=await context.newPage();page.setDefaultTimeout(5000);
        await page.goto('https://trial.example.test/trials/1');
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
        await form.getByRole('button',{name:'Accept terms and request trial'}).click();
        await posted;assert.equal(posts,1);
        await page.goto('https://trial.example.test/trials/1?recorded');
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
        await Promise.all([page.waitForResponse(r=>r.url().endsWith('/cancel')),cancelForm.getByRole('button').click()]);
        assert.equal(posts,2);
        await page.goto('https://trial.example.test/trials/1?canceled');
        assert.equal(await page.locator('form[action="/trials/1/cancel"]').count(),0);
        assert.match(await page.getByRole('status').innerText(),/No invoice will be created from this trial/);
        assert.match(await page.locator('main').innerText(),/Original trial end/);
        assert.equal(await page.locator('dl time[datetime$="Z"], p > time[datetime$="Z"]').count(),3);
        assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=window.innerWidth+1),true);
    });
}
