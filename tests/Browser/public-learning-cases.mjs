import {test} from 'node:test';
import assert from 'node:assert/strict';
import {mkdirSync} from 'node:fs';
import {resolve} from 'node:path';

async function capture(page, name) {
    const directory = process.env.PUBLIC_LEARNING_SCREENSHOT_DIR;
    if (directory) {
        mkdirSync(directory, {recursive:true});
        await page.screenshot({path:resolve(directory, name + '.jpg'), type:'jpeg', quality:80});
    }
}

async function verifyContrast(page) {
    const ratios = await page.locator('.learning-page').evaluate(root => {
        const rgb = color => color.match(/[\d.]+/g).slice(0,3).map(Number);
        const lum = values => values.map(n => n/255).map(n=>n<=.04045?n/12.92:((n+.055)/1.055)**2.4).reduce((n,v,i)=>n+v*[.2126,.7152,.0722][i],0);
        const ratio=(a,b)=>{const v=[lum(rgb(a)),lum(rgb(b))].sort((x,y)=>y-x);return (v[0]+.05)/(v[1]+.05)};
        const bg=getComputedStyle(root).backgroundColor;
        const samples=[root.querySelector('h1'), root.querySelector('.learning-meta'), root.querySelector('.learning-meta span'), root.querySelector('.learning-reading > section > p:not(.learning-kicker)')].filter(Boolean);
        const result=samples.map(el=>ratio(getComputedStyle(el).color,bg));
        const cta=getComputedStyle(root.querySelector('.learning-primary'));
        result.push(ratio(cta.color,cta.backgroundColor));
        return result;
    });
    assert.ok(ratios.every(ratio => ratio >= 4.5), JSON.stringify(ratios));
}

export function registerPublicLearningCases({ environment, origin, noOverflow }) {
    const guideTitles = [
        'Give the first screen one job.',
        'Make one photo work twice.',
        'Walk the page like a visitor.',
        'Plan a small website that can grow.',
        'Keep your existing site safe before moving.',
    ];
    for (const width of [320, 768, 1440]) for (const theme of ['light', 'dark']) {
        test(`public learning library and complete guide work at ${width}px ${theme}`, async t => {
            const {page, requests, responses} = await environment(t, {width, theme});
            await page.goto(origin);
            await page.getByRole('link', {name:'Browse all guides'}).click();
            await page.waitForURL(origin + '/learn');
            assert.equal(await page.getByRole('heading', {level:1}).innerText(), 'Make your next page better.');
            assert.equal(await page.title(), 'Field notes | SiteCritter');
            for (const title of guideTitles) assert.equal(await page.getByRole('heading', {name:title, exact:true}).count(), 1);
            await noOverflow(page);
            await verifyContrast(page);
            await capture(page, 'index-' + width + '-' + theme);
            await page.getByRole('link', {name:'Read guide: Give the first screen one job.'}).click();
            await page.waitForURL(origin + '/learn/first-screen');
            assert.equal(await page.getByRole('heading', {level:1}).innerText(), guideTitles[0]);
            assert.equal(await page.title(), guideTitles[0] + ' | SiteCritter');
            assert.equal(await page.locator('.learning-reading > section[id^=lesson-]').count(), 3);
            assert.equal(await page.locator('.learning-checklist li').count(), 4);
            assert.equal(await page.locator('.learning-page').evaluate(el => getComputedStyle(el).getPropertyValue('--learning-paper').trim()), theme === 'dark' ? '#202027' : '#fff');
            await verifyContrast(page);
            await capture(page, 'article-' + width + '-' + theme);
            const checklistLink = page.getByRole('navigation', {name:'On this page'}).getByRole('link', {name:'Your checklist'});
            assert.equal(await checklistLink.getAttribute('href'), '#guide-checklist');
            await checklistLink.focus();
            assert.ok(await checklistLink.evaluate(el => document.activeElement === el));
            await page.keyboard.press('Enter');
            // Native fragment navigation can finish after the keyboard action
            // returns. Wait for this exact destination, not an arbitrary delay.
            await page.waitForURL(origin + '/learn/first-screen#guide-checklist');
            assert.match(page.url(), /#guide-checklist$/);
            assert.equal(await page.locator('#guide-checklist:target').count(), 1);
            await page.evaluate(() => document.documentElement.style.fontSize = '200%');
            await noOverflow(page);
            await page.getByRole('navigation', {name:'Breadcrumb'}).getByRole('link', {name:'Field notes'}).click();
            await page.waitForURL(origin + '/learn');
            assert.ok(requests.every(r => r.method === 'GET'));
            assert.ok(responses.every(r => r.status === 200));
        });
    }
    for (const theme of ['light','dark']) test('public learning links work without JavaScript, include all authored guides and reject unknown articles in '+theme, async t => {
        const {page, requests, responses} = await environment(t, {width:390, javascript:false,theme});
        await page.goto(origin);
        await page.getByRole('link', {name:'Read the full guide: Make one photo work twice.'}).click();
        await page.waitForURL(origin + '/learn/phone-friendly-photos');
        for (const [slug, title] of [['first-screen',guideTitles[0]],['phone-friendly-photos',guideTitles[1]],['visitor-preflight',guideTitles[2]],['plan-your-first-website',guideTitles[3]],['moving-an-existing-website',guideTitles[4]]]) {
            await page.goto(origin + '/learn/' + slug);
            assert.equal(await page.getByRole('heading', {level:1}).innerText(), title);
            assert.equal(await page.locator('.learning-reading > section[id^=lesson-]').count(),3);
            assert.equal(await page.locator('.learning-example').count(),3);
            assert.equal(await page.locator('.learning-checklist li').count(),4);
            await noOverflow(page);
            await verifyContrast(page);
            assert.equal(await page.locator('.learning-page').evaluate(el => getComputedStyle(el).getPropertyValue('--learning-paper').trim()),theme === 'dark' ? '#202027' : '#fff');
        }
        await page.goto(origin);
        await page.getByText('What if I already have a website?', {exact:true}).click();
        await page.getByRole('link', {name:'Read the existing website checklist'}).click();
        await page.waitForURL(origin + '/learn/moving-an-existing-website');
        assert.equal(await page.getByRole('heading', {level:1}).innerText(), guideTitles[4]);
        assert.match(await page.locator('.learning-reading').innerText(), /Save your current DNS records privately/);
        assert.match(await page.locator('.learning-reading').innerText(), /does not automatically require moving email/);
        assert.match(await page.locator('.learning-checklist').innerText(), /retrievable backup/);
        assert.ok(requests.every(r => r.method === 'GET'));
        await page.goto(origin + '/learn/unknown-guide');
        assert.equal(responses.at(-1).status,404);
        assert.equal(await page.locator('.learning-page').count(),0);
        assert.ok(requests.every(r => r.method === 'GET'));
    });
    test('public learning remains available to a signed-in customer and returns to the workspace without creating an order', async t => {
        const {page, requests, responses} = await environment(t, {width:1440});
        await page.goto(origin + '/login');
        await page.getByLabel('Email',{exact:true}).fill('existing@example.invalid');
        await page.getByLabel('Password',{exact:true}).fill('SYNTHETIC-FUNNEL-PASSWORD');
        await page.getByRole('button',{name:'Sign in',exact:true}).click();
        await page.waitForURL(origin + '/dashboard');
        await page.goto(origin + '/learn/plan-your-first-website');
        assert.equal(await page.getByRole('heading',{level:1}).innerText(),guideTitles[3]);
        await noOverflow(page);
        await page.getByRole('link',{name:'Return to your workspace'}).click();
        await page.waitForURL(origin + '/dashboard');
        assert.equal(requests.filter(r=>r.method==='POST').length,1);
        assert.ok(responses.every(r=>r.state.invoices===0 && r.state.jobs===0));
    });
}
