import { test } from 'node:test';
import assert from 'node:assert/strict';
import { spawnSync } from 'node:child_process';
import { readFileSync } from 'node:fs';
import { fileURLToPath, pathToFileURL } from 'node:url';
import { resolve } from 'node:path';

const { chromium } = await import(process.env.PLAYWRIGHT_MODULE
    ? pathToFileURL(resolve(process.env.PLAYWRIGHT_MODULE)).href : 'playwright-core');
assert.ok(process.env.FORMS_BOOTSTRAP_CSS, 'Provide the Bootstrap 5.3.3 stylesheet.');
const css = [readFileSync(process.env.FORMS_BOOTSTRAP_CSS,'utf8'),
    ...['app.css','panel-product.css'].map(name=>readFileSync(new URL('../../public/assets/'+name,import.meta.url),'utf8'))].join('\n');
const fixture = fileURLToPath(new URL('./site-health-connection-evidence-fixture.php', import.meta.url));
const origin = 'https://health.example.test';
const cases = new Map([[30,true],[31,false],[40,true],[41,false],[42,false],[43,false],[44,false],[45,true],[46,false],[47,false],[48,false],[49,false],[50,false],[51,false],[52,true]]);

for (const width of [390,1280]) {
    test(`Only recent DNS or HTTPS problems for this exact domain replace the public visit at ${width}px`, async t=>{
        const browser = await chromium.launch({executablePath:process.env.CHROMIUM_BIN || '/usr/bin/chromium'});
        t.after(()=>browser.close());
        const page = await browser.newPage({viewport:{width,height:900},javaScriptEnabled:false});
        const requests = [];
        const unexpected = [];
        await page.route('**/*', async route=>{
            const { origin: source, pathname } = new URL(route.request().url());
            if(source === origin && route.request().method()==='GET'
                && /^\/assets\/scenes\/sitecritter-workshop-red-v2-(512|1024|1536)\.webp$/.test(pathname)) {
                return route.fulfill({contentType:'image/webp',body:readFileSync(new URL('../../public'+pathname,import.meta.url))});
            }
            const id = Number(pathname.split('/').at(-1));
            if(source !== origin || route.request().method() !== 'GET' || pathname !== '/services/'+id || !cases.has(id)) {
                unexpected.push(route.request().url());
                return route.abort();
            }
            requests.push(id);
            const response=spawnSync(process.env.PHP_BINARY || 'php',[fixture,String(id)],{encoding:'utf8'});
            assert.equal(response.status,0,response.stderr);
            assert.equal(response.stderr,'');
            await route.fulfill({contentType:'text/html',body:`<!doctype html><html><meta name="viewport" content="width=device-width,initial-scale=1"><style>${css}</style><main>${response.stdout}</main></html>`});
        });
        for (const [id,blocked] of cases) {
            await page.goto(origin+'/services/'+id+'#site-health');
            const panel=page.locator('#site-health');
            await panel.waitFor({state:'visible'});
            const guide=panel.locator('details').filter({has:page.getByText('Check your site before sharing it',{exact:true})});
            if ([41,43].includes(id)) {
                // Neither a prior hostname nor a replaced primary row may supply an action or a warning.
                assert.equal(await panel.getByRole('region',{name:'Last saved connection check'}).count(),0);
                assert.equal(await panel.locator('a[href*="review_check="]').count(),0);
                assert.equal(await panel.getByRole('heading',{name:'Check public access'}).count(),1);
            }
            if ([31,41,43,44,46,47,49,50,51].includes(id)) {
                const action=panel.getByRole('link',{name:'Open connection checks'});
                assert.equal(await action.getAttribute('href'),'/services/'+id+'/connection');
                assert.ok((await action.boundingBox()).height>=44);
                const message=await panel.locator('.site-health-priority').innerText();
                if (id===31) assert.match(message,/15 minutes/);
                if (id===44) assert.match(message,/new verification file/);
                if (id===47) assert.match(message,/certificate/);
                if (id===49) assert.match(message,/Public DNS did not pass/);
                if (id===50) assert.match(message,/HTTPS did not pass/);
                if (id===51) assert.match(message,/verification file did not pass/);
                if ([49,50,51].includes(id)) assert.doesNotMatch(message,/Recorded status: Failed/);
            }
            if ([30,31,41,44].includes(id)) {
                const share=panel.getByText('Copy a launch summary',{exact:true});
                await share.press('Enter');
                const summary=await panel.getByRole('textbox',{name:'Launch summary'}).inputValue();
                const stale=/Saved website check: It was already more than 15 minutes old when this checklist loaded[.]/;
                const expired=/Saved verification file: The file used for the saved check has expired[.]/;
                if (id===31) assert.match(summary,stale);
                else assert.doesNotMatch(summary,stale);
                if (id===44) assert.match(summary,expired);
                else assert.doesNotMatch(summary,expired);
                assert.doesNotMatch(summary,/https?:\/\/|custom[.]example[.]test|\/services\/|review_check|#[0-9]+/i);
                await share.press('Enter');
            }
            if (id===52) {
                assert.match(await panel.locator('.site-health-priority').innerText(), /Backup record and coverage/);
                const share=panel.getByText('Copy a launch summary',{exact:true});
                await share.press('Enter');
                const summary=await panel.getByRole('textbox',{name:'Launch summary'}).inputValue();
                assert.match(summary,/Review first: Backup record and coverage \(Failed\)/);
                assert.match(summary,/Saved connection check needs review: Public DNS[.]/);
                assert.doesNotMatch(summary,/https?:\/\/|custom[.]example[.]test|\/services\/|review_check|#952|synthetic private backup error/i);
                await share.press('Enter');
            }
            if (id===48) {
                const priority=panel.getByRole('region',{name:'Make a separate backup before sharing'});
                assert.equal(await priority.count(),1);
                assert.match(await priority.innerText(),/do not protect this custom website.*restore it before launch/s);
                assert.equal(await priority.getByRole('link',{name:'Review backups',exact:true}).getAttribute('href'),'/services/48#backups');
                assert.equal(await panel.getByRole('region',{name:'Also check before launch: custom-site backups'}).count(),0);
                const share=panel.getByText('Copy a launch summary',{exact:true});
                await share.press('Enter');
                const summary=await panel.getByRole('textbox',{name:'Launch summary'}).inputValue();
                assert.match(summary,/Next step in SiteCritter: Review backups and coverage[.]/);
                assert.doesNotMatch(summary,/https?:\/\/|\/services\/|#948/i);
                const action=priority.getByRole('link',{name:'See manual checks'});
                assert.equal(await guide.evaluate(el=>el.open),false);
                await action.press('Enter');
                const instructions=guide.locator('#site-health-manual-steps');
                await instructions.waitFor({state:'visible'});
                assert.equal(await instructions.evaluate(el=>el===document.activeElement),true);
                assert.match(await instructions.innerText(),/does not run them or record the results/);
            } else {
                await guide.locator('summary').press('Enter');
            }
            const visit=guide.getByRole('link',{name:'open in a new tab',exact:true});
            const review=guide.getByRole('link',{name:'Review the connection check',exact:true});
            if(blocked) {
                assert.equal(await visit.count(),0);
                assert.match(await guide.innerText(),id === 45 ? /certificate seen during the recent check has since expired/ : /recent check of this address found a DNS or HTTPS problem/);
                assert.equal(await review.getAttribute('href'),'/services/'+id+'/connection?review_check='+(900+id));
                await review.focus();
                assert.ok((await review.boundingBox()).height>=44);
            } else {
                assert.equal(await visit.getAttribute('href'),'https://custom.example.test/');
                assert.equal(await review.count(),0);
            }
            assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);
        }
        assert.deepEqual(requests,[...cases.keys()]);
        assert.deepEqual(unexpected,[]);
    });
}
