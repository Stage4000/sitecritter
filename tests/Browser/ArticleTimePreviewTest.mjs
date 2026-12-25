import { test } from 'node:test';
import assert from 'node:assert/strict';
import { execFileSync, spawn } from 'node:child_process';
import { once } from 'node:events';
import { readFileSync } from 'node:fs';
import { createInterface } from 'node:readline';
import { fileURLToPath, pathToFileURL } from 'node:url';
import { resolve } from 'node:path';

const { chromium } = await import(process.env.PLAYWRIGHT_MODULE
    ? pathToFileURL(resolve(process.env.PLAYWRIGHT_MODULE)).href : 'playwright-core');
const fixture = fileURLToPath(new URL('./article-time-preview-fixture.php', import.meta.url));
const script = readFileSync(new URL('../../public/assets/article-draft.js', import.meta.url), 'utf8');
const css = readFileSync(new URL('../../public/assets/app.css', import.meta.url), 'utf8');
const render = (mode, query = {}) => execFileSync(process.env.PHP_BINARY || 'php',
    [fixture, mode, JSON.stringify(query)], { encoding: 'utf8' });

for (const [width, javaScriptEnabled] of [[390, true], [1440, true], [390, false]]) {
    test(`article time checks recover without changing original edits at ${width}px (JavaScript ${javaScriptEnabled})`, { timeout: 45000 }, async t => {
        const browser = await chromium.launch({ executablePath: process.env.CHROMIUM_BIN || '/usr/bin/chromium' });
        t.after(() => browser.close());
        const context = await browser.newContext({ viewport: { width, height: 900 }, javaScriptEnabled });
        let interrupted = false;
        let writes = 0;
        await context.route('**/*', async route => {
            const req = route.request();
            assert.equal(req.method(), 'GET', 'Time checks must never send a save or scheduling request');
            if (req.method() !== 'GET') writes++;
            const url = new URL(req.url());
            assert.equal(url.origin, 'https://time.example.test');
            if (url.pathname === '/assets/media-picker.js') return route.fulfill({contentType:'text/javascript',body:readFileSync(new URL('../../public/assets/media-picker.js',import.meta.url),'utf8')});
            if (url.pathname === '/assets/article-text-limits.js') return route.fulfill({contentType:'text/javascript',body:readFileSync(new URL('../../public/assets/article-text-limits.js',import.meta.url),'utf8')});
            if (url.pathname === '/assets/article-draft.js') return route.fulfill({ contentType: 'text/javascript', body: script });
            const preview = url.pathname === '/services/10/articles/time-preview';
            assert.ok(preview || url.pathname === '/services/10/articles/1');
            if (preview && interrupted) { interrupted = false; return route.abort('failed'); }
            const html = render(preview ? 'preview' : 'editor', Object.fromEntries(url.searchParams));
            return route.fulfill({ contentType: 'text/html', body: html.replace('</head>', '<style>' + css + '</style></head>') });
        });
        const editor = await context.newPage();
        editor.setDefaultTimeout(5000);
        await editor.goto('https://time.example.test/services/10/articles/1');
        await editor.locator('#article-title').fill('My unsaved title');
        await editor.locator('#article-body').fill('My unsaved article body');
        const popup = editor.waitForEvent('popup');
        await editor.getByRole('link', { name: 'Check a publication time (new tab)', exact: true }).click();
        const preview = await popup;
        preview.setDefaultTimeout(5000);
        await preview.getByRole('heading', { name: 'Check a publication time', exact: true }).waitFor();
        assert.equal(await preview.locator('#publication-timezone').inputValue(), '');
        assert.equal(await preview.locator('form[method="post"]').count(), 0);
        const check = async (time, zone, expected) => {
            await preview.locator('#publication-local-time').fill(time);
            await preview.locator('#publication-timezone').selectOption(zone);
            await Promise.all([preview.waitForNavigation(), preview.getByRole('button', { name: 'Check time', exact: true }).press('Enter')]);
            await preview.locator('#time-result-heading').waitFor();
            assert.match(await preview.locator('[role="status"]').innerText(), expected);
            assert.equal(await preview.locator('#publication-local-time').inputValue(), time);
            assert.equal(await preview.locator('#publication-timezone').inputValue(), zone);
        };
        await check('2026-03-08T02:30', 'America/New_York', /does not exist/);
        assert.equal(await preview.locator('[data-time-offset]').count(),0);
        await check('2026-11-01T01:30', 'America/New_York', /happens more than once/);
        assert.equal(await preview.locator('[role="status"] time').count(), 2);
        assert.deepEqual(await preview.locator('[data-time-offset]').allTextContents(),['UTC-04:00','UTC-05:00']);
        assert.deepEqual(await preview.locator('[role="status"] time').evaluateAll(rows=>rows.map(row=>row.dateTime)),['2026-11-01T05:30:00Z','2026-11-01T06:30:00Z']);
        assert.match(await preview.locator('[role="status"]').innerText(),/Occurrence 1.*?UTC-04:00/s);
        assert.match(await preview.locator('[role="status"]').innerText(),/Occurrence 2.*?UTC-05:00/s);
        await preview.evaluate(()=>document.documentElement.style.fontSize='200%');
        assert.equal(await preview.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);
        await preview.evaluate(()=>document.documentElement.style.fontSize='');
        await check('2026-04-05T01:45','Australia/Lord_Howe',/happens more than once/);
        assert.deepEqual(await preview.locator('[data-time-offset]').allTextContents(),['UTC+11:00','UTC+10:30']);
        assert.equal(await preview.locator('form[method="post"]').count(),0);

        await check('2099-12-01T17:00', 'UTC', /2099-12-01T17:00:00Z/);
        assert.equal(await preview.locator('[data-time-offset]').innerText(),'UTC+00:00');
        await check('1890-01-01T12:00','Europe/Paris',/1890-01-01T11:50:39Z/);
        assert.equal(await preview.locator('[data-time-offset]').innerText(),'UTC+00:09:21');

        await check('2099-12-01T17:00', 'Asia/Kathmandu', /2099-12-01T11:15:00Z/);
        assert.equal(await preview.locator('[data-time-offset]').innerText(),'UTC+05:45');
        await Promise.all([preview.waitForNavigation(), preview.getByRole('link', { name: 'Cancel time check', exact: true }).press('Enter')]);
        await preview.waitForFunction(() => !location.search.includes('check='));
        assert.equal(await preview.locator('[role="status"]').count(), 0);
        assert.equal(await preview.locator('#publication-local-time').inputValue(), '');
        await preview.goBack();
        await preview.locator('#time-result-heading').waitFor();
        assert.equal(await preview.locator('#publication-timezone').inputValue(), 'Asia/Kathmandu');

        // Invalid server values are retained and can be corrected, even if a client bypasses native constraints.
        await preview.goto('https://time.example.test/services/10/articles/time-preview?article=1&check=1&local_time=2099-12-01T17%3A00&timezone=EST');
        assert.match(await preview.locator('[role="alert"]').innerText(), /named timezone/);
        assert.equal(await preview.locator('#publication-timezone').inputValue(), 'EST');
        await check('2099-12-01T17:00', 'UTC', /one UTC interpretation/);
        interrupted = true;
        await preview.locator('#publication-local-time').fill('2099-12-02T12:00');
        const failedRequest = preview.waitForEvent('requestfailed', request => request.url().includes('2099-12-02'));
        await preview.getByRole('button', { name: 'Check time', exact: true }).press('Enter').catch(() => {});
        assert.match((await failedRequest).failure().errorText, /ERR_FAILED/);
        await preview.waitForURL('chrome-error://chromewebdata/', { waitUntil: 'domcontentloaded' });
        await preview.goBack();
        await preview.locator('#publication-local-time').waitFor();
        await check('2099-12-03T12:00', 'UTC', /one UTC interpretation/);
        for (const control of ['#publication-local-time', '#publication-timezone', 'form[method="get"] button[type="submit"]']) {
            await preview.keyboard.press('Tab');
            await preview.locator(control).focus();
            assert.ok((await preview.locator(control).boundingBox()).height >= 44);
            assert.equal(await preview.locator(control).evaluate(el => getComputedStyle(el).outlineStyle), 'solid');
        }
        assert.equal(await preview.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true);
        await preview.close();
        assert.equal(await editor.locator('#article-title').inputValue(), 'My unsaved title');
        assert.equal(await editor.locator('#article-body').inputValue(), 'My unsaved article body');
        if (javaScriptEnabled) assert.match(await editor.locator('#article-save-status').innerText(), /unsaved changes/);
        if (javaScriptEnabled) assert.equal(await editor.evaluate(() => {
            const event = new Event('beforeunload', { cancelable: true });
            window.dispatchEvent(event); return event.defaultPrevented;
        }), true);
        assert.equal(writes, 0);
    });
}

test('a mobile keyboard owner can save and cancel a private publication plan without JavaScript', { timeout: 45000 }, async t => {
    const child = spawn(process.env.PHP_BINARY || 'php', ['-d', 'display_errors=stderr', fixture, 'plan-journey']);
    const lines = createInterface({ input: child.stdout, crlfDelay: Infinity })[Symbol.asyncIterator]();
    const completion = once(child, 'exit');
    let stderr = '';
    child.stderr.setEncoding('utf8').on('data', data => { stderr += data; });
    let browser;
    t.after(async () => {
        await browser?.close();
        child.stdin.end();
        const [code] = await completion;
        assert.equal(code, 0, stderr);
    });
    browser = await chromium.launch({ executablePath: process.env.CHROMIUM_BIN || '/usr/bin/chromium' });
    const context = await browser.newContext({ viewport: { width: 390, height: 900 }, javaScriptEnabled: false });
    const origin = 'https://time.example.test';
    const base = '/services/10/articles';
    const checkPath = `${base}/time-preview`;
    const writePath = `${base}/1/publication-plan`;
    const previewPath = `${base}/1/preview`;
    const checkedTime = '2099-12-01T11:15:00Z';
    const posts = [];
    await context.route('**/*', async route => {
        const request = route.request();
        const url = new URL(request.url());
        if (url.origin !== origin) return route.abort();
        if (url.pathname === '/favicon.ico') return route.fulfill({ status: 204 });
        const method = request.method();
        assert.ok(method === 'GET' && [checkPath, previewPath].includes(url.pathname)
            || method === 'POST' && url.pathname === writePath);
        const form = Object.fromEntries(new URLSearchParams(request.postData() || ''));
        child.stdin.write(JSON.stringify({ method, path: url.pathname, query: Object.fromEntries(url.searchParams), form }) + '\n');
        const line = await lines.next();
        assert.equal(line.done, false, stderr);
        const result = JSON.parse(line.value);
        if (method === 'POST') posts.push({ action: form.action, status: result.status, location: result.location });
        if (result.location) {
            assert.equal(result.status, 303);
            assert.equal(result.location, `${checkPath}?article=1`);
            // The fixture observes the real redirect. Navigate separately so the GET is intercepted.
            return route.fulfill({ status: 200, contentType: 'text/html', headers: { refresh: `0; url=${origin}${result.location}` }, body: '' });
        }
        return route.fulfill({ status: result.status, contentType: 'text/html', body: result.body.replace('</head>', '<style>' + css + '</style></head>') });
    });
    const page = await context.newPage();
    page.setDefaultTimeout(8000);
    const activateControl = async (control, name) => {
        await control.waitFor();
        // Native date/time inputs have several internal Tab stops per DOM node.
        // Retain the existing physical-key budget rather than counting DOM controls.
        for (let i = 0; i < 24; i++) {
            await page.keyboard.press('Tab');
            if (await control.evaluate(element => document.activeElement === element)) {
                await page.keyboard.press('Enter');
                return;
            }
        }
        assert.fail(`Could not reach ${name} by Tab`);
    };
    const activate = (role,name) => activateControl(page.getByRole(role,{name,exact:true}),name);
    await page.goto(origin + previewPath);
    await activateControl(page.locator('summary').filter({hasText:'Plan and review publication'}),'Plan and review publication');
    await activate('link', 'Plan a publication time');
    await page.locator('#publication-local-time').fill('2099-12-01T17:00');
    await page.locator('#publication-timezone').selectOption('Asia/Kathmandu');
    await activate('button', 'Check time');
    const timeResult = page.getByRole('status').locator('time');
    await timeResult.waitFor();
    assert.equal(await timeResult.getAttribute('datetime'), checkedTime);
    await activate('button', 'Save planned time');
    const saved = page.getByRole('region', { name: 'Saved publication plan' });
    await saved.waitFor();
    assert.equal(await saved.locator('time').innerText(), checkedTime);
    assert.equal(await saved.locator('[data-recorded-time-offset]').innerText(), 'UTC+05:45');
    assert.match(await saved.innerText(), /Clock offset when checked/);
    assert.match(await saved.innerText(), /2099-12-01 17:00.*Asia\/Kathmandu.*article version 1/s);
    await activate('button', 'Cancel saved plan');
    const cancelled = page.getByRole('region', { name: 'Cancelled publication plan' });
    await cancelled.waitFor();
    assert.equal(await cancelled.locator('time').innerText(), checkedTime);
    assert.equal(await cancelled.locator('[data-recorded-time-offset]').innerText(), 'UTC+05:45');
    assert.equal(await page.getByRole('button', { name: 'Cancel saved plan', exact: true }).count(), 0);
    assert.deepEqual(posts, ['save', 'cancel'].map(action => ({ action, status: 303, location: `${checkPath}?article=1` })));
});

test('saved plan shows the persisted offset even when it differs from current zone rules',async t=>{
    const browser=await chromium.launch({executablePath:process.env.CHROMIUM_BIN||'/usr/bin/chromium'});
    t.after(()=>browser.close());
    const context=await browser.newContext({viewport:{width:320,height:950},javaScriptEnabled:false,colorScheme:'dark'});
    const page=await context.newPage();
    const origin='https://saved-offset.example.test';
    let mode='saved-pair-drift';
    await context.route('**/*',route=>{
        const request=route.request(),url=new URL(request.url());
        assert.equal(request.method(),'GET');
        assert.equal(url.origin,origin);
        if (url.pathname==='/favicon.ico') return route.fulfill({status:204});
        assert.equal(url.pathname,'/services/10/articles/time-preview');
        return route.fulfill({contentType:'text/html',body:render(mode,{article:'1'}).replace('</head>','<style>'+css+'</style></head>')});
    });
    await page.goto(origin+'/services/10/articles/time-preview?article=1');
    const saved=page.getByRole('region',{name:'Saved publication plan'});
    assert.equal(await saved.locator('time').getAttribute('datetime'),'2099-12-01T11:30:00Z');
    assert.equal(await saved.locator('[data-recorded-time-offset]').innerText(),'UTC+05:30');
    assert.doesNotMatch(await saved.innerText(),/UTC\+05:45/);
    await page.evaluate(()=>document.documentElement.style.fontSize='200%');
    assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);
    mode='saved-pair-invalid';
    await page.reload();
    assert.equal(await saved.locator('[data-recorded-time-offset]').count(),0);
    assert.equal(await saved.locator('time').getAttribute('datetime'),'2099-12-01T11:30:00Z');
});
