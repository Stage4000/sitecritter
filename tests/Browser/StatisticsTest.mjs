import { test } from 'node:test';
import assert from 'node:assert/strict';
import { spawnSync } from 'node:child_process';
import { fileURLToPath, pathToFileURL } from 'node:url';
import { resolve } from 'node:path';
import { writeFileSync } from 'node:fs';
const { chromium } = await import(process.env.PLAYWRIGHT_MODULE ? pathToFileURL(resolve(process.env.PLAYWRIGHT_MODULE)).href : 'playwright-core');
assert.ok(process.env.FORMS_BOOTSTRAP_CSS, 'Supply the real Bootstrap stylesheet used by the app.');

async function assertTextContrast(page, root, state, evidence) {
    const samples = await page.locator(root).evaluate(root => {
        const rgb = value => {
            const parts = value.match(/[\d.]+/g).map(Number);
            return [parts[0], parts[1], parts[2], parts[3] ?? 1];
        };
        const over = (front, back) => [...front.slice(0,3).map((v,i) => v*front[3]+back[i]*(1-front[3])), 1];
        const luminance = color => color.slice(0,3).map(v => v/255).map(v => v <= 0.04045 ? v/12.92 : ((v+0.055)/1.055)**2.4)
            .reduce((sum,v,i) => sum+v*[0.2126,0.7152,0.0722][i],0);
        const contrast = (a,b) => (Math.max(luminance(a),luminance(b))+0.05)/(Math.min(luminance(a),luminance(b))+0.05);
        const selectors = root.id === 'statistics' ?
            ['h1','.stats-kicker','.stats-sub','.stats-head > a','.stats-dates','.stats-method > summary','.stats-method p',
             '.stats-state h2','.stats-state p','.stats-card h2','.stats-value','.stats-card p',
             '.stats-warning','.stats-filters label > span','.stats-filters input','.stats-filters select',
             '.stats-filters button','caption','th','td','.stats-page span','.stats-page strong',
             '.site-navigation a','.site-navigation summary','.stats-periods a','.stats-periods span'] : ['h1','p','a'];
        return selectors.flatMap(selector => [...root.querySelectorAll(selector)].filter(el => el.getClientRects().length)
            .map(el => {
                const ancestors=[];
                for(let p=el;p;p=p.parentElement) ancestors.unshift(p);
                let background=[255,255,255,1];
                for(const p of ancestors) {
                    const style=getComputedStyle(p);
                    if(style.backgroundImage!=='none' || style.opacity!=='1') throw new Error('Contrast sample needs explicit image/opacity handling.');
                    background=over(rgb(style.backgroundColor),background);
                }
                const foreground=over(rgb(getComputedStyle(el).color),background);
                const sample={selector,text:el.textContent.trim().slice(0,80),foreground,background,ratio:contrast(foreground,background)};
                if(el.matches(':focus-visible')) {
                    const style=getComputedStyle(el);
                    let outside=[255,255,255,1];
                    for(const p of ancestors.slice(0,-1)) outside=over(rgb(getComputedStyle(p).backgroundColor),outside);
                    sample.focus={style:style.outlineStyle,width:parseFloat(style.outlineWidth),ratio:contrast(over(rgb(style.outlineColor),outside),outside)};
                }
                return sample;
            }));
    });
    assert.ok(samples.length>0, 'Contrast scope must contain visible text.');
    evidence.push({state,samples});
    for(const sample of samples) {
        assert.ok(sample.ratio>=4.5, `${state}: ${sample.selector} ${sample.text}: ${sample.ratio.toFixed(3)}:1`);
        if(sample.focus) assert.ok(sample.focus.style==='solid' && sample.focus.width>=3 && sample.focus.ratio>=3, `${state}: ${sample.selector} focus ring: ${JSON.stringify(sample.focus)}`);
    }
}

for (const [width,colorScheme] of [[390,"light"],[1280,"light"],[390,"dark"],[1280,"dark"]]) {
    test(`Statistics routed filter recovery and labelled synthetic states at ${width}px in ${colorScheme}`, async t => {
        const browser=await chromium.launch({executablePath:process.env.CHROMIUM_BIN || '/usr/bin/chromium'});
        t.after(()=>browser.close());
        const context=await browser.newContext({viewport:{width,height:950},javaScriptEnabled:false,reducedMotion:'reduce',colorScheme});
        let page=await context.newPage();
        let mode='unavailable'; let interrupt=false;
        const contrastEvidence=[];
        t.after(() => {
            if(process.env.STATISTICS_CONTRAST_DIR) writeFileSync(resolve(process.env.STATISTICS_CONTRAST_DIR,`contrast-${width}-${colorScheme}.json`),JSON.stringify(contrastEvidence,null,2)+'\n');
        });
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
        assert.deepEqual(await page.locator('.stats-value').allTextContents(),['—','—']);
        await assertTextContrast(page,'#statistics','unavailable',contrastEvidence);
        await page.keyboard.press('Tab');
        const navTarget=page.locator(width<768 ? '.site-navigation summary' : '.site-navigation-wide a').first();
        await navTarget.focus();
        assert.equal(await navTarget.evaluate(el=>el.matches(':focus-visible')),true);
        await assertTextContrast(page,'#statistics','navigation-focus',contrastEvidence);
        await page.locator('.stats-method > summary').click();
        await assertTextContrast(page,'#statistics','method-expanded',contrastEvidence);
        await page.locator('.stats-method > summary').click();
        const colors = await page.locator('#statistics').evaluate(root=>{
            const value = (selector,property) => getComputedStyle(root.querySelector(selector))[property];
            return {
                panel:getComputedStyle(root).color,
                card:value('.stats-card','backgroundColor'),
                metric:value('.stats-value','color'),
                filter:value('input','backgroundColor'),
                help:value('.stats-empty-chart p','color'),
            };
        });
        assert.deepEqual(colors,colorScheme==='dark'
            ? {panel:'rgb(226, 234, 244)',card:'rgb(24, 38, 55)',metric:'rgb(214, 239, 255)',filter:'rgb(16, 28, 44)',help:'rgb(200, 223, 237)'}
            : {panel:'rgb(24, 43, 67)',card:'rgb(255, 255, 255)',metric:'rgb(21, 60, 89)',filter:'rgb(255, 255, 255)',help:'rgb(73, 96, 117)'});

        const tableDetails = page.locator('details').filter({has:page.getByText('Traffic data table',{exact:true})});
        assert.equal(await tableDetails.getAttribute('open'),null);
        await page.getByText('Traffic data table',{exact:true}).click();
        await page.getByRole('table').waitFor();
        assert.equal(await page.locator('tbody tr').count(),7);
        assert.equal(await page.locator('.stats-chart,.stats-missing').count(),0);
        assert.match(await page.locator('.stats-empty-chart').innerText(),/No traffic history to chart/);
        assert.match(await page.locator('table caption').innerText(),/means unavailable/);
        assert.equal(await page.getByText('Synthetic preview — not real traffic.',{exact:false}).count(),0);
        if(process.env.STATISTICS_SCREENSHOT_DIR) await page.screenshot({path:resolve(process.env.STATISTICS_SCREENSHOT_DIR,`statistics-unavailable-${width}-${colorScheme}.png`),fullPage:true});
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
        await page.getByText('Traffic data table',{exact:true}).click();
        await page.getByRole('table').waitFor();
        assert.equal(await page.locator('tbody tr').count(),3);
        assert.match(await page.locator('.stats-dates').innerText(),/America\/New_York/);
        const periods=page.getByRole('navigation',{name:'Report periods'});
        const previous=periods.getByRole('link',{name:'Previous period',exact:true});
        await page.keyboard.press('Tab');
        await previous.focus();
        assert.equal(await previous.evaluate(el=>getComputedStyle(el).outlineStyle),'solid');
        assert.ok((await previous.boundingBox()).height>=44);
        await assertTextContrast(page,'#statistics','period-navigation-focus',contrastEvidence);
        await Promise.all([page.waitForURL(url=>url.searchParams.get('start')==='2026-09-28'),previous.press('Enter')]);
        assert.equal(new URL(page.url()).searchParams.get('end'),'2026-09-30');
        assert.equal(new URL(page.url()).searchParams.get('timezone'),'America/New_York');
        const next=periods.getByRole('link',{name:'Next period',exact:true});
        await next.focus();
        await Promise.all([page.waitForURL(url=>url.searchParams.get('start')==='2026-10-01'),next.press('Enter')]);
        assert.equal(new URL(page.url()).searchParams.get('end'),'2026-10-03');
        assert.equal(new URL(page.url()).searchParams.get('timezone'),'America/New_York');
        const invalid=await page.goto('https://statistics.example.test/services/10/statistics?timezone[]=bad');
        assert.equal(invalid.status(),422);
        assert.match(await page.getByRole('alert').innerText(),/Showing the default last 7 completed days in UTC/);
        await assertTextContrast(page,'#statistics','invalid-filter',contrastEvidence);
        await page.getByText('Traffic data table',{exact:true}).click();
        await page.getByRole('table').waitFor();
        assert.equal(await page.locator('tbody tr').count(),7);
        assert.equal(await periods.getByRole('link',{name:'Next period',exact:true}).count(),0);
        assert.match(await periods.innerText(),/No later completed period/);
        for(const state of ['ready','empty','partial','stale']) {
            mode=state;
            await page.goto('https://statistics.example.test/services/10/statistics');
            assert.match(await page.locator('#statistics').innerText(),/Synthetic preview — not real traffic/);
            if(state==='ready') {
                assert.deepEqual(await page.locator('.stats-value').allTextContents(),['20','40']);
                assert.equal(await page.locator('ol li').count(),2);
                assert.equal(await page.locator('tbody tr').count(),7);
            }
            if(state==='empty') {assert.deepEqual(await page.locator('.stats-value').allTextContents(),['0','0']);assert.match(await page.locator('#statistics-pages + p').innerText(),/Ranked/);assert.match(await page.locator('#statistics').innerText(),/No eligible page views/);}
            if(state==='partial') {assert.equal(await page.locator('.stats-missing').count(),1);assert.match(await page.locator('#statistics-status').innerText(),/History incomplete/);}
            if(state==='stale') assert.match(await page.locator('#statistics-status').innerText(),/Update overdue/);
            assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);
            await assertTextContrast(page,'#statistics',state,contrastEvidence);
            // Shared navigation supplies its inline leave guard; statistics must
            // still introduce no writes, collection scripts or script downloads.
            assert.equal(await page.locator('form[method="post"],script:not([data-workspace-navigation]),script[src]').count(),0);
            assert.equal(await page.locator('script[data-workspace-navigation]').count(),1);
            if(process.env.STATISTICS_SCREENSHOT_DIR) await page.screenshot({path:resolve(process.env.STATISTICS_SCREENSHOT_DIR,`statistics-${state}-${width}-${colorScheme}.png`),fullPage:true});
        }
        const comparisons = page.locator('.stats-cards .stats-card p:first-of-type');
        for (const [scenario, expected] of [
            ['tiny-change', ['1 more vs previous period (less than 0.1% increase)', '10 fewer vs previous period (1% decrease)']],
            ['zero-baseline', ['2 more vs previous period (which was zero)', 'No change vs previous period']],
            ['unavailable', ['Previous period unavailable', 'Previous period unavailable']],
        ]) {
            mode=scenario;
            await page.goto('https://statistics.example.test/services/10/statistics');
            assert.deepEqual(await comparisons.allTextContents(),expected);
        }
        mode='error';
        assert.equal((await page.goto('https://statistics.example.test/services/10/statistics')).status(),503);
        assert.match(await page.locator('#statistics-error').innerText(),/Try opening it again/);
        await assertTextContrast(page,'#statistics-error','storage-error',contrastEvidence);
        await page.getByRole('link',{name:'Back to my websites'}).focus();
        assert.equal(await page.getByRole('link',{name:'Back to my websites'}).evaluate(el=>el.matches(':focus-visible')),true);
        await assertTextContrast(page,'#statistics-error','recovery-focus',contrastEvidence);
        if(process.env.STATISTICS_SCREENSHOT_DIR) await page.screenshot({path:resolve(process.env.STATISTICS_SCREENSHOT_DIR,`statistics-error-${width}-${colorScheme}.png`),fullPage:true});
        mode='unavailable';
        assert.equal((await page.goto('https://statistics.example.test/services/999/statistics')).status(),404);
        assert.doesNotMatch(await page.locator('body').innerText(),/Synthetic Site/);
        await assertTextContrast(page,'#statistics-error','unavailable-site',contrastEvidence);
        await context.unrouteAll({behavior:'wait'});
    });
}
