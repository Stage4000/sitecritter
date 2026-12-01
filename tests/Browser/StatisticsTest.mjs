import { test } from 'node:test';
import assert from 'node:assert/strict';
import { spawnSync } from 'node:child_process';
import { fileURLToPath, pathToFileURL } from 'node:url';
import { resolve } from 'node:path';
const { chromium } = await import(process.env.PLAYWRIGHT_MODULE ? pathToFileURL(resolve(process.env.PLAYWRIGHT_MODULE)).href : 'playwright-core');

for (const width of [390,1280]) {
    test(`Statistics routed filter recovery and labelled synthetic states at ${width}px`, async t => {
        const browser=await chromium.launch({executablePath:process.env.CHROMIUM_BIN || '/usr/bin/chromium'});
        t.after(()=>browser.close());
        const context=await browser.newContext({viewport:{width,height:950},javaScriptEnabled:false,reducedMotion:'reduce'});
        let page=await context.newPage();
        let mode='unavailable'; let interrupt=false;
        await context.route('**/*',async route=>{
            const url=new URL(route.request().url());
            assert.equal(url.origin,'https://statistics.example.test');
            assert.equal(route.request().method(),'GET');
            if(interrupt) {interrupt=false; await route.abort('failed'); return;}
            const result=spawnSync(process.env.PHP_BINARY || 'php',[fileURLToPath(new URL('./statistics-fixture.php',import.meta.url)),url.pathname+url.search,mode],{encoding:'utf8'});
            assert.equal(result.status,0,result.stderr);assert.equal(result.stderr,'');
            const {html,status}=JSON.parse(result.stdout);
            await route.fulfill({status,contentType:'text/html',body:html});
        });
        await page.goto('https://statistics.example.test/services/10/statistics');
        assert.match(await page.locator('#statistics').innerText(),/Collection not connected/);
        assert.match(await page.locator('#statistics-coverage').innerText(),/0 of 7 selected days have verified data/);
        assert.deepEqual(await page.locator('.stats-value').allTextContents(),['—','—']);
        assert.equal(await page.locator('tbody tr').count(),7);
        assert.equal(await page.locator('.stats-missing,.stats-chart').count(),0);
        assert.equal(await page.getByText('No traffic history to chart', {exact:true}).isVisible(),true);
        const trafficTable=page.getByText('Traffic data table',{exact:true});
        assert.equal(await page.locator('tbody').isVisible(),false);
        await trafficTable.click();
        assert.equal(await page.locator('tbody').isVisible(),true);
        assert.match(await page.locator('table caption').innerText(),/means unavailable/);
        assert.equal(await page.getByText('Synthetic preview — not real traffic.',{exact:false}).count(),0);
        if(process.env.STATISTICS_SCREENSHOT_DIR) await page.screenshot({path:resolve(process.env.STATISTICS_SCREENSHOT_DIR,`statistics-unavailable-${width}.png`),fullPage:true});
        interrupt=true;
        await assert.rejects(page.goto('https://statistics.example.test/services/10/statistics?period=30'));
        // A browser error document can still be committing after goto rejects.
        // Reopen deliberately, rather than racing that browser-owned navigation.
        await page.close();
        page=await context.newPage();
        await page.goto('https://statistics.example.test/services/10/statistics');
        assert.deepEqual(await page.locator('.stats-value').allTextContents(),['—','—']);
        const select=page.getByLabel('Period',{exact:true});
        await select.selectOption('custom');
        await page.getByLabel('Start (custom only)').fill('2026-10-01');
        await page.getByLabel('End (custom only)').fill('2026-10-03');
        await page.getByLabel('Reporting timezone',{exact:true}).fill('America/New_York');
        const apply=page.getByRole('button',{name:'Apply dates'});
        for(let i=0;i<20 && !await apply.evaluate(el=>el===document.activeElement);i++) await page.keyboard.press('Tab');
        assert.equal(await apply.evaluate(el=>el===document.activeElement),true);
        assert.equal(await apply.evaluate(el=>getComputedStyle(el).outlineStyle),'solid');
        await Promise.all([page.waitForURL('**/statistics?**'),page.keyboard.press('Enter')]);
        assert.equal(await page.locator('tbody tr').count(),3);
        assert.match(await page.locator('.stats-dates').innerText(),/America\/New_York/);
        assert.match(await page.locator('#statistics-coverage').innerText(),/0 of 3 selected days have verified data/);
        const invalid=await page.goto('https://statistics.example.test/services/10/statistics?timezone[]=bad');
        assert.equal(invalid.status(),422);
        assert.match(await page.getByRole('alert').innerText(),/Showing the default last 7 completed days in UTC/);
        assert.equal(await page.locator('tbody tr').count(),7);
        for(const state of ['ready','empty','partial','stale']) {
            mode=state;
            await page.goto('https://statistics.example.test/services/10/statistics');
            assert.match(await page.locator('#statistics').innerText(),/Synthetic preview — not real traffic/);
            const coverage = state === 'partial' ? '6 of 7 selected days' : '7 of 7 selected days';
            assert.match(await page.locator('#statistics-coverage').innerText(),new RegExp(coverage + ' have verified data'));
            if(state==='ready') {
                assert.deepEqual(await page.locator('.stats-value').allTextContents(),['20','40']);
                assert.equal(await page.locator('ol li').count(),2);
                assert.equal(await page.locator('tbody tr').count(),7);
            }
            if(state==='empty') {assert.deepEqual(await page.locator('.stats-value').allTextContents(),['0','0']);assert.match(await page.locator('#statistics-pages + p').innerText(),/Ranked/);assert.match(await page.locator('#statistics').innerText(),/No eligible page views/);}
            if(state==='partial') {assert.equal(await page.locator('.stats-missing').count(),1);assert.match(await page.locator('#statistics-status').innerText(),/History incomplete/);}
            if(state==='stale') assert.match(await page.locator('#statistics-status').innerText(),/Update overdue/);
            assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);
            // Shared navigation supplies its inline leave guard; statistics must
            // still introduce no writes, collection scripts or script downloads.
            assert.equal(await page.locator('form[method="post"],script:not([data-workspace-navigation]),script[src]').count(),0);
            assert.equal(await page.locator('script[data-workspace-navigation]').count(),1);
            if(process.env.STATISTICS_SCREENSHOT_DIR) await page.screenshot({path:resolve(process.env.STATISTICS_SCREENSHOT_DIR,`statistics-${state}-${width}.png`),fullPage:true});
        }
        mode='error';
        assert.equal((await page.goto('https://statistics.example.test/services/10/statistics')).status(),503);
        assert.match(await page.locator('#statistics-error').innerText(),/Try opening it again/);
        mode='unavailable';
        assert.equal((await page.goto('https://statistics.example.test/services/999/statistics')).status(),404);
        assert.doesNotMatch(await page.locator('body').innerText(),/Synthetic Site/);
        await context.unrouteAll({behavior:'wait'});
    });
}
