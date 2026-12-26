import { test } from 'node:test';
import { localUiResponse, snapshotUiAssets } from './screenshot-local-assets.mjs';
import { registerStatisticsDayCases } from './statistics-day-cases.mjs';
import assert from 'node:assert/strict';
import { spawnSync } from 'node:child_process';
import { fileURLToPath, pathToFileURL } from 'node:url';
import { resolve } from 'node:path';
import { readFileSync, writeFileSync, mkdirSync } from 'node:fs';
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
             '.site-navigation a','.site-navigation summary','.stats-periods a','.stats-periods span','.stats-state a'] : ['h1','p','a'];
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

for (const [width,colorScheme] of [[320,'dark'],[390,'light'],[1280,'dark']]) {
    test(`Custom hosting discovers Statistics without a Builder record at ${width}px in ${colorScheme}`, async t => {
        const browser=await chromium.launch({executablePath:process.env.CHROMIUM_BIN || '/usr/bin/chromium'});
        t.after(()=>browser.close());
        const context=await browser.newContext({viewport:{width,height:950},javaScriptEnabled:false,colorScheme,reducedMotion:'reduce'});
        t.after(()=>context.close());
        const requests=[]; const contrastEvidence=[];
        let fixture='custom-hosting';
        let fromReport;
        await context.route('**/*',async route=>{
            const url=new URL(route.request().url());
            assert.equal(route.request().method(),'GET','The custom-site journey must never submit a hosting, connection or collection action.');
            if(url.href==='https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css') {
                return route.fulfill({contentType:'text/css',body:readFileSync(process.env.FORMS_BOOTSTRAP_CSS)});
            }
            assert.equal(url.origin,'https://statistics.example.test');
            if(url.pathname==='/favicon.ico')return route.fulfill({status:204});
            if(url.pathname.startsWith('/assets/')) {
                assert.match(url.pathname,/^\/assets\/[a-zA-Z0-9_./-]+\.(css|js|webp|svg|png)$/);
                const file=new URL('../../public'+url.pathname,import.meta.url);
                return route.fulfill({body:readFileSync(file),contentType:url.pathname.endsWith('.css')?'text/css':url.pathname.endsWith('.js')?'text/javascript':url.pathname.endsWith('.svg')?'image/svg+xml':url.pathname.endsWith('.png')?'image/png':'image/webp'});
            }
            const result=spawnSync(process.env.PHP_BINARY || 'php',[fileURLToPath(new URL('./statistics-fixture.php',import.meta.url)),url.pathname+url.search,fixture],{encoding:'utf8'});
            assert.equal(result.status,0,result.stderr); assert.equal(result.stderr,'');
            const value=JSON.parse(result.stdout);
            assert.equal(value.noWebsiteRecord,true); assert.equal(value.writes,0); assert.equal(value.observations,0);
            requests.push(url.pathname+url.search);
            if (url.pathname.endsWith('/statistics')) {
                assert.equal(value.headers?.['Cache-Control'],'private, no-store');
                assert.equal(value.headers?.['Referrer-Policy'],'no-referrer');
                assert.equal(value.headers?.['X-Robots-Tag'],'noindex, nofollow');
                assert.equal(value.headers?.['X-Content-Type-Options'],'nosniff');
            }
            if (url.pathname.endsWith('/connection')) fromReport=await route.request().allHeaders();
            return route.fulfill({status:value.status,headers:value.headers??{},contentType:value.headers?.['Content-Type']??'text/html',body:value.html});
        });
        const page=await context.newPage();
        const activate=async (link,target)=>{
            assert.equal(await link.count(),1);
            for(let i=0;i<100 && !await link.evaluate(el=>el===document.activeElement);i++)await page.keyboard.press('Tab');
            assert.equal(await link.evaluate(el=>el===document.activeElement),true,'Reach the actual link by native keyboard order');
            assert.ok((await link.boundingBox()).height>=44);
            await Promise.all([page.waitForURL(target),page.keyboard.press('Enter')]);
            await page.waitForLoadState('networkidle');
        };
        const openWebsiteMenu=async()=>{
            const nav=page.getByRole('navigation',{name:'Website navigation'});
            if(width<768) {
                const summary=nav.locator('summary');
                if(!await summary.locator('..').evaluate(el=>el.open)) {
                    for(let i=0;i<100 && !await summary.evaluate(el=>el===document.activeElement);i++)await page.keyboard.press('Tab');
                    assert.equal(await summary.evaluate(el=>el===document.activeElement),true);
                    await page.keyboard.press('Enter');
                }
            }
            return nav;
        };
        await page.goto('https://statistics.example.test/services/10');
        assert.equal(await page.getByRole('heading',{name:'Custom PHP site',exact:true}).count(),1);
        let nav=await openWebsiteMenu();
        assert.equal(await nav.getByRole('link',{name:'Edit website',exact:true}).count(),0);
        assert.equal(await nav.getByRole('link',{name:'Messages',exact:true}).count(),0);
        await activate(nav.getByRole('link',{name:'Statistics',exact:true}).filter({visible:true}),'https://statistics.example.test/services/10/statistics');
        assert.match(await page.locator('#statistics-custom-hosting').innerText(),/using Builder is not required/);
        assert.match(await page.locator('#statistics-status').innerText(),/Collection not connected/);
        assert.deepEqual(await page.locator('.stats-value').allTextContents(),['—','—']);
        const guide=page.locator('.stats-state--illustrated .stats-state-scene img');
        assert.equal(await guide.count(),1);
        assert.equal(await guide.getAttribute('alt'),'','The optional scene adds no essential report information');
        await guide.evaluate(image=>image.decode());
        assert.ok(await guide.evaluate(image=>image.naturalWidth>0),'A local scene is available');
        assert.match(await guide.getAttribute('srcset'),/sitecritter-statistics-guide-v1-1536\.webp 1536w/);
        assert.equal(await page.locator('.stats-warning').count(),0,'No synthetic traffic is presented in the real unavailable path');
        assert.equal(await page.locator('.stats-head .stats-sub').innerText(),'Custom PHP site');
        await assertTextContrast(page,'#statistics','custom-hosting-unavailable',contrastEvidence);
        await page.getByLabel('Period',{exact:true}).selectOption('custom');
        await page.getByLabel('Start (custom only)').fill('2026-10-01');
        await page.getByLabel('End (custom only)').fill('2026-10-03');
        await page.getByLabel('Reporting timezone',{exact:true}).fill('America/New_York');
        await activate(page.getByRole('button',{name:'Apply dates'}),url=>url.searchParams.get('start')==='2026-10-01');
        await activate(page.getByRole('link',{name:'Previous period',exact:true}),url=>url.searchParams.get('start')==='2026-09-28');
        assert.equal(new URL(page.url()).searchParams.get('end'),'2026-09-30');
        assert.equal(new URL(page.url()).searchParams.get('timezone'),'America/New_York');
        assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);
        const connection=page.locator('#statistics-custom-hosting').getByRole('link',{name:'Check website connection',exact:true});
        await connection.focus(); await page.keyboard.press('Tab'); await page.keyboard.press('Shift+Tab');
        await assertTextContrast(page,'#statistics','custom-connection-focus',contrastEvidence);
        if(process.env.STATISTICS_SCREENSHOT_DIR)await page.screenshot({path:resolve(process.env.STATISTICS_SCREENSHOT_DIR,`statistics-custom-hosting-${width}-${colorScheme}.png`),fullPage:true});
        await activate(connection,'https://statistics.example.test/services/10/connection');
        assert.ok(fromReport,'The actual connection navigation was observed');
        assert.equal(fromReport.referer,undefined,'Do not send the exact report dates or timezone to another page');
        assert.equal(await page.getByRole('heading',{name:'Website connection',exact:true}).count(),1);
        nav=await openWebsiteMenu();
        await activate(nav.getByRole('link',{name:'Statistics',exact:true}).filter({visible:true}),'https://statistics.example.test/services/10/statistics');
        await activate(page.locator('#statistics-custom-hosting').getByRole('link',{name:'Review hosting setup',exact:true}),'https://statistics.example.test/services/10#site-health');
        assert.equal(await page.locator('#site-health').count(),1);
        nav=await openWebsiteMenu();
        await activate(nav.getByRole('link',{name:'Statistics',exact:true}).filter({visible:true}),'https://statistics.example.test/services/10/statistics');
        await activate(page.locator('.stats-head').getByRole('link',{name:'Website overview',exact:false}),'https://statistics.example.test/services/10');
        assert.ok(requests.includes('/services/10/connection'));
        fixture='saved-pilot';
        await page.goto('https://statistics.example.test/services/10/statistics?period=custom&start=2026-10-01&end=2026-10-02');
        assert.equal(await page.locator('#statistics-status').textContent(),'Historical saved totals');
        assert.deepEqual(await page.locator('.stats-value').allTextContents(),['12','18']);
        assert.equal(await page.locator('.stats-state-scene').count(),0,'The empty-state guide does not accompany saved figures');
        const summaryComparison=page.locator('.stats-cards .stats-card p:first-of-type');
        const unavailableBoth='Neither period has a verified total for comparison';
        const unavailableSelected='Selected period unavailable; previous total is available';
        assert.deepEqual(await summaryComparison.allTextContents(),Array(2).fill('Previous period unavailable'));
        const traffic=page.getByRole('region',{name:'Traffic over time',exact:true});
        await activate(traffic.getByRole('link',{name:'See exact daily page views',exact:true}),url=>url.hash==='#statistics-traffic-table');
        const trafficTable=page.locator('#statistics-traffic-table');
        assert.equal(await trafficTable.evaluate(el=>el===document.activeElement),true);
        assert.match(await trafficTable.locator('caption').textContent(),/Selected period: 01 Oct 2026 – 02 Oct 2026 · UTC[.] — means unavailable, not zero[.]/);
        const visitorChart=page.getByRole('region',{name:'Estimated visitors by day',exact:true});
        await activate(page.getByRole('link',{name:'See the daily visitor chart',exact:true}),url=>url.hash==='#statistics-estimated-visitors');
        assert.equal(await visitorChart.evaluate(el=>document.activeElement===el),true);
        assert.match(await visitorChart.innerText(),/0 to 12 estimated visitors/);
        assert.equal(await visitorChart.locator('.stats-estimate-zero').count(),1);
        assert.equal(await visitorChart.locator('.stats-estimate-bar').evaluate(el=>el.style.height),'100%');
        assert.equal(await visitorChart.locator('.stats-estimate-missing').count(),0);
        await activate(visitorChart.getByRole('link',{name:'Go to the Traffic data table',exact:true}),url=>url.hash==='#statistics-traffic-table');
        assert.equal(await page.locator('#statistics-traffic-table').evaluate(el=>el===document.activeElement),true);
        assert.deepEqual(await page.getByRole('table').locator('tbody td').allTextContents(),['0','0','12','18']);
        const finalized=page.locator('#statistics-traffic-table tbody th small time');
        assert.equal(await finalized.count(),2);
        assert.match(await finalized.first().getAttribute('datetime'),/^2026-10-02T/);
        assert.match(await finalized.last().getAttribute('datetime'),/^2026-10-03T/);
        assert.match(await finalized.first().innerText(),/UTC$/);
        assert.equal(await page.locator('.stats-chart .stats-zero').count(),1);
        assert.equal(await page.locator('.stats-chart-prior').count(),0,'Missing prior history is not a chart of zeros');
        assert.equal(await page.locator('#statistics-visitor-comparison').count(),0,'No visitor comparison with missing previous dates');
        assert.match(await page.locator('.stats-dates').innerText(),/Sampling: Not supplied/);
        assert.match(await page.locator('#statistics').innerText(),/Page rankings need a complete, currently verified public-page breakdown/);
        await assertTextContrast(page,'#statistics','saved-pilot',contrastEvidence);
        const csv=page.getByRole('link',{name:'Download daily totals (CSV)',exact:true});
        assert.ok((await csv.boundingBox()).height>=44);
        const csvUrl=new URL(await csv.getAttribute('href'),'https://statistics.example.test');
        assert.equal(csvUrl.pathname,'/services/10/statistics');
        assert.equal(csvUrl.searchParams.get('start'),'2026-10-01');
        assert.equal(csvUrl.searchParams.get('end'),'2026-10-02');
        await csv.focus();
        const [download]=await Promise.all([page.waitForEvent('download'),csv.press('Enter')]);
        assert.equal(download.suggestedFilename(),'sitecritter-saved-daily-statistics.csv');
        assert.match(readFileSync(await download.path(),'utf8'),/2026-10-01,UTC,0,0\r\n2026-10-02,UTC,12,18/);
        await activate(page.getByRole('link',{name:'Previous period',exact:true}),url=>url.searchParams.get('start')==='2026-09-29');
        assert.equal(await page.locator('#statistics-status').textContent(),'No saved totals for these dates');
        assert.equal(await page.locator('#statistics-traffic-table tbody th small time').count(),0);
        assert.equal(await page.getByRole('link',{name:'Download daily totals (CSV)',exact:true}).count(),0);
        assert.deepEqual(await page.locator('.stats-value').allTextContents(),['—','—']);
        assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);
        assert.deepEqual(await summaryComparison.allTextContents(),Array(2).fill(unavailableBoth));
        const completeRange = page.getByRole('link',{name:/^Show complete dates:/});
        assert.equal(await completeRange.count(),0);
        await page.goto('https://statistics.example.test/services/10/statistics?period=custom&start=2026-09-30&end=2026-10-03');
        assert.equal(await page.locator('#statistics-status').textContent(),'History incomplete');
        assert.deepEqual(await page.locator('.stats-value').allTextContents(),['—','—']);
        assert.equal(await completeRange.textContent(),'Show complete dates: 1 Oct 2026 to 2 Oct 2026');
        assert.ok((await completeRange.boundingBox()).height>=44);
        const completeUrl='https://statistics.example.test/services/10/statistics?period=custom&start=2026-10-01&end=2026-10-02&timezone=UTC';
        await activate(completeRange,completeUrl);
        assert.deepEqual(await page.locator('.stats-value').allTextContents(),['12','18']);
        assert.equal(await completeRange.count(),0);
        assert.equal(await page.getByRole('link',{name:'Download daily totals (CSV)',exact:true}).count(),1);
        await page.goto('https://statistics.example.test/services/10/statistics?period=custom&start=2026-10-04&end=2026-10-06');
        assert.equal(await page.locator('#statistics-status').textContent(),'No saved totals for the selected dates');
        assert.deepEqual(await page.locator('.stats-value').allTextContents(),['—','—']);
        assert.equal(await page.getByRole('link',{name:'Download daily totals (CSV)',exact:true}).count(),0);
        const earlier = page.getByRole('link',{name:'Show earlier complete dates: 1 Oct 2026 to 2 Oct 2026',exact:true});
        assert.ok((await earlier.boundingBox()).height>=44);
        await activate(earlier,completeUrl);
        assert.deepEqual(await page.locator('.stats-value').allTextContents(),['12','18']);
        for(const [kind,expected] of [['saved-pilot',['12','18']],['saved-prior-zero',['0','0']]]) {
            fixture=kind;
            await page.goto('https://statistics.example.test/services/10/statistics?period=custom&start=2026-10-03&end=2026-10-03');
            assert.deepEqual(await page.locator('.stats-value').allTextContents(),['—','—']);
            assert.deepEqual(await summaryComparison.allTextContents(),Array(2).fill(unavailableSelected));
            assert.equal(await page.locator('#statistics-paired-days,#statistics-visitor-comparison').count(),0);
            await assertTextContrast(page,'#statistics',kind+'-selected-unavailable',contrastEvidence);
            await activate(page.getByRole('link',{name:'Previous period',exact:true}),url=>url.searchParams.get('start')==='2026-10-02'&&url.searchParams.get('end')==='2026-10-02');
            assert.deepEqual(await page.locator('.stats-value').allTextContents(),expected);
        }
        fixture='saved-compare';
        await page.goto('https://statistics.example.test/services/10/statistics?period=custom&start=2026-10-01&end=2026-10-03');
        const gaps=page.locator('details').filter({has:page.getByText('See dates without verified totals',{exact:true})});
        const openGaps=gaps.getByText('See dates without verified totals',{exact:true});
        const beforeGapRequests=requests.length;
        assert.equal(await gaps.locator('ul').first().isVisible(),false);
        assert.ok((await openGaps.boundingBox()).height>=44);
        await openGaps.press('Enter');
        assert.equal(await openGaps.evaluate(el=>el===document.activeElement),true);
        assert.match(await gaps.innerText(),/These dates use UTC[.] A missing total does not mean zero traffic[.]/);
        assert.deepEqual(await gaps.getByRole('list',{name:'Selected period dates without verified totals',exact:true}).locator('time').allTextContents(),['2026-10-03']);
        assert.deepEqual(await gaps.getByRole('list',{name:'Previous period dates without verified totals',exact:true}).locator('time').allTextContents(),['2026-09-28']);
        assert.deepEqual(await page.locator('.stats-value').allTextContents(),['—','—']);
        assert.equal(requests.length,beforeGapRequests,'Opening coverage does not make a request');
        await page.goto('https://statistics.example.test/services/10/statistics?period=custom&start=2026-10-01&end=2026-10-02');
        assert.equal(await page.getByText('See dates without verified totals',{exact:true}).count(),0);
        const visitorComparison=page.locator('#statistics-visitor-comparison');
        const compareVisitors=visitorComparison.getByText('Compare visitor estimates day by day',{exact:true});
        assert.equal(await visitorComparison.getAttribute('open'),null);
        await compareVisitors.focus();
        assert.ok((await compareVisitors.boundingBox()).height>=44);
        await page.keyboard.press('Enter');
        assert.equal(await compareVisitors.evaluate(el=>el===document.activeElement),true);
        const visitorRows=visitorComparison.getByRole('table').locator('tbody tr');
        assert.equal(await visitorRows.count(),2);
        assert.deepEqual(await visitorRows.first().locator('time').allTextContents(),['2026-10-01','2026-09-29']);
        assert.match(await visitorRows.first().innerText(),/0 estimated[\s\S]*4 estimated/);
        assert.deepEqual(await visitorRows.locator('td:last-child').allTextContents(),['4 fewer','12 more']);
        assert.match(await visitorComparison.locator('caption').textContent(),/not unique people/);
        assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);
        const compareCsv=page.getByRole('link',{name:'Download both periods (CSV)',exact:true});
        assert.match(await compareCsv.getAttribute('href'),/download_daily=comparison&/);
        await compareCsv.focus();
        assert.equal(await compareCsv.evaluate(el=>el===document.activeElement),true);
        const [comparisonDownload]=await Promise.all([page.waitForEvent('download'),compareCsv.press('Enter')]);
        assert.equal(comparisonDownload.suggestedFilename(),'sitecritter-daily-statistics-comparison.csv');
        assert.match(readFileSync(await comparisonDownload.path(),'utf8'),/Selected,2026-10-01,UTC,0,0\r\nSelected,2026-10-02,UTC,12,18\r\nPrevious,2026-09-29,UTC,4,6\r\nPrevious,2026-09-30,UTC,0,0/);
        // Start from the same focused report table after the download's browser focus path.
        await page.goto('https://statistics.example.test/services/10/statistics?period=custom&start=2026-10-01&end=2026-10-02&timezone=UTC#statistics-traffic-table');
        const originalReport = page.locator('#statistics-traffic-table');
        await originalReport.and(page.locator(':focus')).waitFor({state:'attached'});
        await activate(originalReport.getByRole('link',{name:/2026-10-02.*open day report/}), url =>
            url.searchParams.get('start')==='2026-10-02' && url.searchParams.get('end')==='2026-10-02'
            && url.searchParams.get('range_start')==='2026-10-01' && url.searchParams.get('range_end')==='2026-10-02');
        assert.deepEqual(await page.locator('.stats-value').allTextContents(),['12','18']);
        await activate(page.getByRole('link',{name:'Back to the original date range',exact:true}), url =>
            url.searchParams.get('start')==='2026-10-01' && url.searchParams.get('end')==='2026-10-02'
            && url.searchParams.get('timezone')==='UTC' && !url.searchParams.has('range_start')
            && url.hash==='#statistics-traffic-table');
        assert.equal(await originalReport.evaluate(node=>node===document.activeElement),true);
        assert.equal(await originalReport.locator('tbody tr').count(),2);
        await page.goto('https://statistics.example.test/services/10/statistics?period=custom&start=2026-10-02&end=2026-10-02&range_start=%2F%2Fexample.net&range_end=2026-10-02');
        assert.equal(await page.getByRole('link',{name:'Back to the original date range',exact:true}).count(),0);
        assert.deepEqual(await page.locator('.stats-value').allTextContents(),['12','18']);
        fixture='saved-pacific';
        const plain=await page.goto('https://statistics.example.test/services/10/statistics');
        assert.equal(plain.status(),200);
        assert.deepEqual(await page.locator('.stats-value').allTextContents(),['1','2']);
        assert.match(await page.locator('.stats-dates').innerText(),/America\/Los_Angeles calendar days/);
        await page.getByLabel('Reporting timezone',{exact:true}).fill('UTC');
        await activate(page.getByRole('button',{name:'Apply dates'}),url=>url.searchParams.get('timezone')==='UTC');
        assert.equal(await page.locator('#statistics-status').textContent(),'Choose the source reporting timezone');
        assert.deepEqual(await page.locator('.stats-value').allTextContents(),['—','—']);
        await activate(page.getByRole('link',{name:'Show the last 7 days in America/Los_Angeles'}),url=>url.searchParams.get('timezone')==='America/Los_Angeles');
        assert.deepEqual(await page.locator('.stats-value').allTextContents(),['1','2']);
        const savedDate=await page.getByLabel('End (custom only)',{exact:true}).inputValue();
        const wrongZone=await page.goto('https://statistics.example.test/services/10/statistics?'+new URLSearchParams({
            period:'custom',start:savedDate,end:savedDate,timezone:'Pacific/Kiritimati',
        }));
        assert.equal(wrongZone.status(),422);
        const recoverCustom=page.getByRole('link',{name:'Show the selected dates in America/Los_Angeles',exact:true});
        await activate(recoverCustom,url=>url.searchParams.get('timezone')==='America/Los_Angeles');
        const recovered=new URL(page.url()).searchParams;
        assert.deepEqual([recovered.get('period'),recovered.get('start'),recovered.get('end')],['custom',savedDate,savedDate]);
        assert.deepEqual(await page.locator('.stats-value').allTextContents(),['1','2']);
        assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);
        if(process.env.STATISTICS_CONTRAST_DIR)writeFileSync(resolve(process.env.STATISTICS_CONTRAST_DIR,`custom-${width}-${colorScheme}.json`),JSON.stringify({requests,contrastEvidence},null,2)+'\n');
    });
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
        if(width>=768){
            const menu=await page.locator('#statistics .site-navigation-wide').boundingBox();
            assert.ok(menu&&menu.height<430,'desktop website navigation stays a compact grouped menu');
        }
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
                accent:value('.stats-filters button','backgroundColor'),
            };
        });
        assert.deepEqual(colors,colorScheme==='dark'
            ? {panel:'rgb(246, 241, 243)',card:'rgb(41, 37, 43)',metric:'rgb(246, 241, 243)',filter:'rgb(34, 30, 35)',help:'rgb(209, 197, 205)',accent:'rgb(255, 155, 170)'}
            : {panel:'rgb(41, 35, 41)',card:'rgb(255, 255, 255)',metric:'rgb(41, 35, 41)',filter:'rgb(255, 255, 255)',help:'rgb(41, 35, 41)',accent:'rgb(165, 29, 46)'});

        const tableDetails = page.locator('details').filter({has:page.getByText('Traffic data table',{exact:true})});
        assert.equal(await tableDetails.getAttribute('open'),null);
        await page.getByText('Traffic data table',{exact:true}).click();
        await page.getByRole('table').waitFor();
        assert.equal(await page.locator('tbody tr').count(),7);
        assert.equal(await page.locator('.stats-chart,.stats-missing,#statistics-previous-daily').count(),0);
        assert.match(await page.locator('.stats-empty-chart').innerText(),/No traffic history to chart/);
        assert.equal(await page.getByRole('link',{name:'See exact daily page views',exact:true}).count(),0);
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
            if(state==='empty') {
                assert.equal(await page.locator('.stats-estimate-zero').count(),7);
                assert.equal(await page.locator('.stats-estimate-bar').count(),0);
            }
            if(state==='partial') {
                assert.equal(await page.locator('.stats-estimate-missing').count(),1);
                assert.equal(await page.locator('.stats-estimate-day').count(),7);
            }
            if(state==='ready') {
                assert.deepEqual(await page.locator('.stats-value').allTextContents(),['20','40']);
                assert.equal(await page.locator('ol li').count(),2);
                assert.equal(await page.getByRole('table').getByRole('row').count(),8);
                const prior=page.locator('#statistics-previous-daily');
                assert.equal(await prior.getAttribute('open'),null);
                await prior.locator('summary').press('Enter');
                const values=await prior.getByRole('table').locator('tbody tr td:last-child').allTextContents();
                assert.equal(values.length,7);
                assert.equal(values.reduce((sum,value)=>sum+Number(value),0),7);
                assert.match(await prior.locator('caption').textContent(),/unavailable, not zero/);
                const charts = page.locator('.stats-chart');
                assert.equal(await charts.count(),2);
                assert.equal(await charts.nth(1).getAttribute('aria-label'), 'Previous period page views by day, on the same scale as the selected period. Exact values and missing days are in the Previous period daily totals table below.');
                const largest = async chart => Math.max(...await chart.locator('.stats-bar').evaluateAll(bars => bars.map(bar => parseInt(bar.style.height,10))));
                assert.equal(await largest(charts.nth(0)),100);
                assert.ok(await largest(charts.nth(1)) < 100);
                assert.equal(await charts.nth(0).locator('.stats-day').count(),7);
                assert.equal(await charts.nth(1).locator('.stats-day').count(),7);
                const paired=page.locator('#statistics-paired-days');
                assert.equal(await paired.getAttribute('open'),null);
                const pairedToggle=paired.locator('summary');
                await pairedToggle.focus();
                assert.ok((await pairedToggle.boundingBox()).height>=44);
                await pairedToggle.press('Enter');
                const pairedRows=paired.getByRole('table').locator('tbody tr');
                assert.equal(await pairedRows.count(),7);
                assert.deepEqual(await pairedRows.first().locator('time').allTextContents(),['2026-11-01','2026-10-25']);
                assert.deepEqual(await pairedRows.locator('td:last-child').allTextContents(),
                    ['1 more','3 more','2 more','6 more','5 more','9 more','7 more']);

            }
            if(state==='empty') {assert.deepEqual(await page.locator('.stats-value').allTextContents(),['0','0']);assert.match(await page.locator('#statistics-pages + p').innerText(),/Ranked/);assert.match(await page.locator('#statistics').innerText(),/No eligible page views/);}
            if(state==='partial') {assert.equal(await page.locator('.stats-chart:not(.stats-chart-prior) .stats-missing').count(),1);assert.match(await page.locator('#statistics-status').innerText(),/History incomplete/);assert.equal(await page.locator('#statistics-paired-days').count(),0,'Do not compare when a source day is unavailable.');}
            if(state==='empty') {
                const paired=page.locator('#statistics-paired-days');
                await paired.locator('summary').press('Enter');
                assert.deepEqual(await paired.locator('tbody tr td:last-child').allTextContents(),Array(7).fill('No change'));
                const visitors=page.locator('#statistics-visitor-comparison');
                await visitors.locator('summary').press('Enter');
                assert.deepEqual(await visitors.getByRole('table').locator('tbody tr td:last-child').allTextContents(),Array(7).fill('No change'));
            }
            if(state==='stale') assert.match(await page.locator('#statistics-status').innerText(),/Update overdue/);
            assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true,state+' should fit the viewport');
            await assertTextContrast(page,'#statistics',state,contrastEvidence);
            // The local date form and chart share one progressive enhancement.
            // No provider or collector is loaded into the report.
            assert.equal(await page.locator('form[method="post"]').count(),0);
            assert.deepEqual(await page.locator('script[src]').evaluateAll(scripts => scripts.map(script => script.getAttribute('src'))),
                ['/assets/statistics-filters.js?v=traffic-focus-20261225']);
            assert.equal(await page.locator('script:not([data-workspace-navigation]):not([src])').count(),0);
            assert.equal(await page.locator('script[data-workspace-navigation]').count(),1);
            if(process.env.STATISTICS_SCREENSHOT_DIR) await page.screenshot({path:resolve(process.env.STATISTICS_SCREENSHOT_DIR,`statistics-${state}-${width}-${colorScheme}.png`),fullPage:true});
        }
        const comparisons = page.locator('.stats-cards .stats-card p:first-of-type');
        for (const [scenario, expected] of [
            ['tiny-change', ['1 more vs previous period (less than 0.1% increase)', '10 fewer vs previous period (1% decrease)']],
            ['zero-baseline', ['2 more vs previous period (which was zero)', 'No change vs previous period']],
            ['unavailable', ['Neither period has a verified total for comparison', 'Neither period has a verified total for comparison']],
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

test('empty Statistics periods link to the nearest older or newer owned saved day at 390px',async t=>{
    const browser=await chromium.launch({executablePath:process.env.CHROMIUM_BIN||'/usr/bin/chromium'});
    t.after(()=>browser.close());
    const page=await browser.newPage({viewport:{width:390,height:900},javaScriptEnabled:false});
    await page.route('**/*',async route=>{
        const url=new URL(route.request().url());
        assert.equal(route.request().method(),'GET');
        if(url.href==='https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css')
            return route.fulfill({contentType:'text/css',body:readFileSync(process.env.FORMS_BOOTSTRAP_CSS)});
        assert.equal(url.origin,'https://statistics.example.test');
        if(url.pathname==='/favicon.ico') return route.fulfill({status:204});
        if(url.pathname.startsWith('/assets/')){
            assert.match(url.pathname,/^\/assets\/[a-zA-Z0-9_./-]+\.(css|js|webp|svg|png)$/);
            const type={css:'text/css',js:'text/javascript',svg:'image/svg+xml',png:'image/png',webp:'image/webp'}[url.pathname.split('.').at(-1)];
            return route.fulfill({contentType:type,body:readFileSync(new URL('../../public'+url.pathname,import.meta.url))});
        }
        assert.equal(url.pathname,'/services/10/statistics');
        const result=spawnSync(process.env.PHP_BINARY||'php',[
            fileURLToPath(new URL('./statistics-fixture.php',import.meta.url)),url.pathname+url.search,'saved-pilot',
        ],{encoding:'utf8'});
        assert.equal(result.status,0,result.stderr);
        assert.equal(result.stderr,'');
        const value=JSON.parse(result.stdout);
        assert.equal(value.writes,0);
        assert.equal(value.observations,0);
        return route.fulfill({status:value.status,headers:value.headers??{},contentType:'text/html',body:value.html});
    });
    const base='https://statistics.example.test/services/10/statistics';
    await page.goto(base+'?period=custom&start=2026-10-15&end=2026-10-17');
    assert.equal(await page.locator('#statistics-status').textContent(),'No saved totals for these dates');
    assert.deepEqual(await page.locator('.stats-value').allTextContents(),['—','—']);
    const oldDay=page.getByRole('link',{name:'Open an older saved day: 2026-10-02',exact:true});
    assert.ok((await oldDay.boundingBox()).height>=44);
    await oldDay.focus();
    await Promise.all([page.waitForURL(base+'?period=custom&start=2026-10-02&end=2026-10-02&timezone=UTC'),page.keyboard.press('Enter')]);
    assert.deepEqual(await page.locator('.stats-value').allTextContents(),['12','18']);
    assert.equal(await oldDay.count(),0);
    await page.goto(base+'?period=custom&start=2026-09-10&end=2026-09-12');
    assert.equal(await page.locator('#statistics-status').textContent(),'No saved totals for these dates');
    assert.deepEqual(await page.locator('.stats-value').allTextContents(),['—','—']);
    const newerDay=page.getByRole('link',{name:'Open a newer saved day: 2026-10-01',exact:true});
    assert.equal(await oldDay.count(),0);
    assert.ok((await newerDay.boundingBox()).height>=44);
    await newerDay.focus();
    await Promise.all([page.waitForURL(base+'?period=custom&start=2026-10-01&end=2026-10-01&timezone=UTC'),page.keyboard.press('Enter')]);
    assert.deepEqual(await page.locator('.stats-value').allTextContents(),['0','0']);
    assert.equal(await newerDay.count(),0);
    assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);
});

test('Saved page attribution reconciles counts and disappears when coverage is withdrawn',async t=>{
    const browser=await chromium.launch({executablePath:process.env.CHROMIUM_BIN || '/usr/bin/chromium'});
    t.after(()=>browser.close());
    const page=await browser.newPage({viewport:{width:320,height:950},javaScriptEnabled:false});
    for(const [mode,expected] of [['saved-pages',['10','0','5']],['withdrawn-page',null]]){
        const result=spawnSync(process.env.PHP_BINARY || 'php',[fileURLToPath(new URL('./statistics-fixture.php',import.meta.url)),
            '/services/10/statistics?period=custom&start=2026-10-01&end=2026-10-02&timezone=UTC',mode],{encoding:'utf8'});
        assert.equal(result.status,0,result.stderr);assert.equal(result.stderr,'');
        const fixture=JSON.parse(result.stdout);
        assert.equal(fixture.status,200);
        await page.setContent(fixture.html);
        const summary=page.locator('summary').filter({hasText:'Where the selected period’s page views went'});
        const region=page.locator('details').filter({has:summary});
        const site=page.locator('article.stats-card').filter({has:page.getByRole('heading',{name:'Page views',exact:true})});
        assert.equal((await site.locator('.stats-value').innerText()).trim(),'15');
        if(expected===null) {
            assert.equal(await region.count(),0);
        } else {
            await summary.focus();
            await page.keyboard.press('Enter');
            assert.equal(await region.evaluate(node=>node.open),true);
            assert.deepEqual(await region.locator('dd').allTextContents(),expected);
            assert.match(await region.innerText(),/These counts add up to the selected period’s saved page views/);
            assert.doesNotMatch(await region.innerText(),/UnshownFixturePageTitle|unshown-fixture-path/);
        }
        const layout=await page.evaluate(()=>({width:innerWidth,full:document.documentElement.scrollWidth,
            items:[...document.querySelectorAll('#statistics *')].filter(x=>x.getBoundingClientRect().right>innerWidth+1 && x.checkVisibility())
                .map(x=>[x.tagName,x.className,x.id,x.getBoundingClientRect().right]).slice(0,20)}));
        assert.ok(layout.full<=layout.width,JSON.stringify(layout));
    }
});

for (const width of [390,1280]) {
    test(`Saved page ranking keeps site totals after withdrawal at ${width}px without JavaScript`, async t=>{
        const browser=await chromium.launch({executablePath:process.env.CHROMIUM_BIN || '/usr/bin/chromium'});
        t.after(()=>browser.close());
        const context=await browser.newContext({viewport:{width,height:950},javaScriptEnabled:false});
        t.after(()=>context.close());
        const page=await context.newPage();
        for (const [mode,ranked] of [['saved-pages',true],['saved-no-ranked-pages',false],['withdrawn-page',false]]) {
            const result=spawnSync(process.env.PHP_BINARY || 'php',[fileURLToPath(new URL('./statistics-fixture.php',import.meta.url)),
                '/services/10/statistics?period=custom&start=2026-10-01&end=2026-10-02&timezone=UTC',mode],{encoding:'utf8'});
            assert.equal(result.status,0,result.stderr); assert.equal(result.stderr,'');
            const fixture=JSON.parse(result.stdout);
            assert.equal(fixture.status,200);
            await page.setContent(fixture.html);
            const section=page.locator('section[aria-labelledby="statistics-pages"]');
            assert.equal(await section.getByRole('heading',{name:'Popular pages'}).count(),1);
            const pageViews=page.locator('article.stats-card').filter({has:page.getByRole('heading',{name:'Page views',exact:true})});
            assert.equal((await pageViews.locator('.stats-value').innerText()).trim(),'15');
            assert.doesNotMatch(await section.innerText(),/UnshownFixturePageTitle|unshown-fixture-path/);
            assert.equal(await section.getByRole('listitem').count(),ranked?1:0);
            const coverage=section.locator('#statistics-rank-coverage');
            if (ranked) {
                assert.match(await section.innerText(), /Public page [0-9]+[\s\S]*10 views/);
                assert.match(await coverage.innerText(), /10 of 15 page views.*The other 5 are included in the site total/s);
            } else if (mode === 'saved-no-ranked-pages') {
                assert.match(await section.innerText(), /No eligible public page views/);
                assert.match(await coverage.innerText(), /0 of 15 page views.*The other 15 are included in the site total/s);
            } else {
                assert.match(await section.innerText(), /currently verified public-page breakdown/);
                assert.equal(await coverage.count(),0);
            }
            assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth));
        }
    });
}

for (const [width,colorScheme] of [[320,'dark'],[768,'light'],[1200,'dark']]) {
    test(`Popular-page ranking and coverage stay readable at ${width}px (${colorScheme})`, async t=>{
        const browser=await chromium.launch({executablePath:process.env.CHROMIUM_BIN || '/usr/bin/chromium'});
        t.after(()=>browser.close());
        const page=await browser.newPage({viewport:{width,height:900},colorScheme,javaScriptEnabled:false});
        for(const mode of ['saved-pages','withdrawn-page']) {
            const result=spawnSync(process.env.PHP_BINARY || 'php',[fileURLToPath(new URL('./statistics-fixture.php',import.meta.url)),
                '/services/10/statistics?period=custom&start=2026-10-01&end=2026-10-02&timezone=UTC',mode],{encoding:'utf8'});
            assert.equal(result.status,0,result.stderr);
            const fixture=JSON.parse(result.stdout);
            assert.equal(fixture.status,200);
            await page.setContent(fixture.html);
            const ranking=page.locator('.stats-page-ranking');
            const coverage=page.locator('#statistics-page-coverage');
            if(mode==='withdrawn-page') {
                assert.equal(await ranking.count(),0);
                assert.equal(await coverage.count(),0);
            } else {
                assert.equal(await ranking.getByRole('listitem').count(),1);
                assert.equal(await ranking.locator('.stats-page-fill').getAttribute('style'),'width:100%');
                await coverage.locator('summary').focus();
                await page.keyboard.press('Enter');
                assert.equal(await coverage.evaluate(node=>node.open),true);
                assert.deepEqual((await coverage.locator('dd').allTextContents()).map(v=>v.trim()),['10','0','5']);
                assert.deepEqual(await coverage.locator('.stats-coverage-track span').evaluateAll(nodes=>nodes.map(node=>node.style.width)),['66.7%','0%','33.3%']);
                assert.doesNotMatch(await coverage.innerText(),/UnshownFixturePageTitle|unshown-fixture-path/);
                if(process.env.STATISTICS_SCREENSHOT_DIR) {
                    mkdirSync(process.env.STATISTICS_SCREENSHOT_DIR,{recursive:true});
                    await page.screenshot({path:resolve(process.env.STATISTICS_SCREENSHOT_DIR,`statistics-page-coverage-${width}-${colorScheme}.png`),fullPage:true});
                }
            }
            assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth));
        }
    });
}

test('saved page views reconcile to the site total without exposing paths or requiring JavaScript', async t=>{
    const browser=await chromium.launch({executablePath:process.env.CHROMIUM_BIN || '/usr/bin/chromium'});
    t.after(()=>browser.close());
    const context=await browser.newContext({viewport:{width:390,height:950},javaScriptEnabled:false});
    t.after(()=>context.close());
    const page=await context.newPage();
    for (const mode of ['saved-pages','withdrawn-page']) {
        const result=spawnSync(process.env.PHP_BINARY || 'php',[fileURLToPath(new URL('./statistics-fixture.php',import.meta.url)),
            '/services/10/statistics?period=custom&start=2026-10-01&end=2026-10-02&timezone=UTC',mode],{encoding:'utf8'});
        assert.equal(result.status,0,result.stderr);
        assert.equal(result.stderr,'');
        const fixture=JSON.parse(result.stdout);
        assert.equal(fixture.status,200);
        await page.setContent(fixture.html);
        const summary=page.getByText('Where the selected period’s page views went',{exact:true});
        if (mode==='withdrawn-page') {
            assert.equal(await summary.count(),0);
            continue;
        }
        await summary.press('Enter');
        const detail=summary.locator('..');
        assert.deepEqual((await detail.locator('dd').allTextContents()).map(v=>v.trim()),['10','0','5']);
        assert.doesNotMatch(await detail.innerText(),/UnshownFixturePageTitle|unshown-fixture-path/);
        assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth));
    }
});

registerStatisticsDayCases(chromium);

const geometryRoot=fileURLToPath(new URL('../../',import.meta.url)),assets=snapshotUiAssets(geometryRoot),origin='https://statistics.example.test',path='/services/10/statistics';
const bootstrap=readFileSync(process.env.FORMS_BOOTSTRAP_CSS);
for(const colorScheme of ['light','dark'])test('Responsive saved statistics rows keep exact values and whole labels ('+colorScheme+')',{timeout:120000},async t=>{
 const browser=await chromium.launch({executablePath:process.env.CHROMIUM_BIN || '/usr/bin/chromium'});t.after(()=>browser.close());
 for(const [width,scale] of [[320,2],[390,2],[768,2],[1024,2],[320,1],[390,1],[1440,1]]){
  const context=await browser.newContext({viewport:{width,height:950},javaScriptEnabled:false,colorScheme,serviceWorkers:'block'});
  const unexpected=[],requests=[];
  t.after(async()=>{await context.close();assert.deepEqual(unexpected,[]);});
  let mode='custom-hosting';
  await context.route('**/*',async route=>{
   const request=route.request(),url=new URL(request.url());
   if(request.method()==='GET'){
    if(url.href==='https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css')return route.fulfill({contentType:'text/css',body:bootstrap});
    if(url.origin===origin&&url.pathname==='/favicon.ico')return route.fulfill({status:204});
    if(url.origin===origin&&url.pathname===path){
     const result=spawnSync(process.env.PHP_BINARY||'php',[fileURLToPath(new URL('./statistics-fixture.php',import.meta.url)),url.pathname+url.search,mode],{encoding:'utf8'});
     assert.equal(result.status,0,result.stderr);assert.equal(result.stderr,'');
     const value=JSON.parse(result.stdout);
     assert.equal(value.writes,0);assert.equal(value.observations,0);
     requests.push([mode,url.search]);
     return route.fulfill({status:value.status,headers:value.headers??{},contentType:value.headers?.['Content-Type']??'text/html',body:value.html});
    }
    const asset=localUiResponse(assets,origin,url,request.resourceType());
    if(asset)return route.fulfill(asset);
   }
   unexpected.push([request.method(),url.href]);return route.abort();
  });
  const page=await context.newPage();
  for(const [stage,fixture,query,expected] of [
   ['not-connected','custom-hosting','',['—','—']],
   ['complete','saved-compare','?period=custom&start=2026-10-01&end=2026-10-02&timezone=UTC',['12','18']],
   ['gap','saved-compare','?period=custom&start=2026-10-01&end=2026-10-03&timezone=UTC',['—','—']],
   ['zero','saved-prior-zero','?period=custom&start=2026-10-01&end=2026-10-02&timezone=UTC',['0','0']],
   ['zone','saved-pacific','?timezone=UTC',['—','—']],
   ['invalid','custom-hosting','?timezone[]=bad',['—','—']]
  ]){
   mode=fixture;assert.equal((await page.goto(origin+path+query)).status(),stage==='invalid'||stage==='zone'?422:200,stage);
   await page.evaluate(scale=>document.documentElement.style.fontSize=scale*100+'%',scale);
   assert.deepEqual(await page.locator('.stats-value').allTextContents(),expected);
   for(const summary of await page.locator('#statistics details > summary').all()){
    if(!await summary.isVisible()||await summary.locator('..').evaluate(el=>el.open))continue;
    await summary.press('Enter');
    assert.equal(await summary.evaluate(el=>el===document.activeElement),true);
   }
   const data=await page.locator('#statistics').evaluate(root=>{
    const words=[],outside=[],walker=document.createTreeWalker(root,NodeFilter.SHOW_TEXT);let node;
    while(node=walker.nextNode()){
     const p=node.parentElement;if(!p?.getClientRects().length||p.closest('[hidden],script,style,option,.visually-hidden,nav,svg')||p.closest('thead')?.getBoundingClientRect().width<=1)continue;
     for(const m of node.textContent.matchAll(/[A-Za-z]{5,}/g)){
      const token=node.textContent.slice(0,m.index).match(/\S*$/)[0]+node.textContent.slice(m.index).match(/^\S*/)[0];if(token.includes('/')||token.includes('@'))continue;
      const range=document.createRange();range.setStart(node,m.index);range.setEnd(node,m.index+m[0].length);
      const rects=[...range.getClientRects()].filter(r=>r.width>0&&r.height>0);
      const edge=(p.closest('h1,h2,h3,button,a,.stats-card,.stats-state,label')||root).getBoundingClientRect();
      if(new Set(rects.map(r=>Math.round(r.y))).size>1||rects.some(r=>r.left<edge.left-1||r.right>edge.right+1||r.left<0||r.right>innerWidth))words.push([m[0],p.tagName,p.className,Math.round(p.getBoundingClientRect().width),parseFloat(getComputedStyle(p).fontSize),Math.round(edge.width)]);
     }
    }
    for(const el of root.querySelectorAll('input:not([type=hidden]),select,button,a,summary')){
     if(el.closest('nav'))continue;
     const r=el.getBoundingClientRect(),edge=root.getBoundingClientRect();
     if(r.width&&(r.left<edge.left-1||r.right>edge.right+1||r.right>innerWidth+1))outside.push([el.id||el.className,Math.round(r.width),Math.round(edge.width)]);
    }
    const pseudo=[];
    for(const cell of root.querySelectorAll('td')){
     if(!cell.getClientRects().length)continue;
     const style=getComputedStyle(cell,'::before');
     if(style.content==='none'||style.content==='normal')continue;
     const canvas=document.createElement('canvas').getContext('2d');
     canvas.font=style.font;
     const inner=cell.clientWidth-parseFloat(getComputedStyle(cell).paddingInlineStart)-parseFloat(getComputedStyle(cell).paddingInlineEnd);
     for(const word of style.content.replace(/^"|"$/g,'').matchAll(/[A-Za-z]{5,}/g)){
      if(canvas.measureText(word[0]).width>inner+1)pseudo.push([word[0],canvas.measureText(word[0]).width,inner]);
     }
    }
    const rowWidths=[...root.querySelectorAll('table tbody tr')].filter(row=>row.getClientRects().length && getComputedStyle(row).display==='grid').map(row=>{
     const header=row.querySelector('th[scope=row]');
     return header?{row:row.getBoundingClientRect().width,header:header.getBoundingClientRect().width}:null;
    }).filter(Boolean);
    return {words,outside,pseudo,rowWidths,overflow:document.documentElement.scrollWidth-innerWidth};
   });
   assert.deepEqual(data.words,[],JSON.stringify({stage,width,scale,colorScheme}));
   assert.deepEqual(data.outside,[]);
   assert.deepEqual(data.pseudo,[]);
   assert.equal(data.overflow,0);
   for(const row of data.rowWidths)assert.ok(Math.abs(row.row-row.header)<=1,'Responsive row header must use its full width: '+JSON.stringify(row));
   if(stage==='zone'){
    const recover=page.getByRole('link',{name:'Show the last 7 days in America/Los_Angeles',exact:true});
    await recover.focus();assert.equal(await recover.evaluate(el=>el===document.activeElement),true);
    await Promise.all([page.waitForURL(url=>url.searchParams.get('timezone')==='America/Los_Angeles'),page.keyboard.press('Enter')]);
    assert.deepEqual(await page.locator('.stats-value').allTextContents(),['1','2']);
   }
  }
  assert.equal(requests.length,7);
  await context.close();
 }
});
