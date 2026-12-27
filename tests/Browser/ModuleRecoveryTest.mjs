import { test, before, after } from 'node:test';
import assert from 'node:assert/strict';
import { spawnSync } from 'node:child_process';
import { readFileSync, mkdirSync, writeFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { fileURLToPath, pathToFileURL } from 'node:url';

const { chromium } = await import(process.env.PLAYWRIGHT_MODULE ? pathToFileURL(resolve(process.env.PLAYWRIGHT_MODULE)).href : 'playwright-core');
const generated = spawnSync('php', [fileURLToPath(new URL('./module-recovery-fixture.php', import.meta.url))], { encoding: 'utf8', maxBuffer: 8 * 1024 * 1024 });
assert.equal(generated.status, 0, generated.stderr);
assert.equal(generated.stderr, '', 'Recovery fixtures must not emit PHP warnings.');
const entries = JSON.parse(generated.stdout);
assert.equal(entries.length, 21);
const css = readFileSync(new URL('../../public/assets/app.css', import.meta.url));
const bootstrap = readFileSync(process.env.FORMS_BOOTSTRAP_CSS);
const reports = [];
let browser;
before(async () => { browser = await chromium.launch({ executablePath: process.env.CHROMIUM_BIN || '/usr/bin/chromium' }); });
after(async () => {
    await browser?.close();
    if (process.env.MODULE_RECOVERY_REPORT) writeFileSync(process.env.MODULE_RECOVERY_REPORT, JSON.stringify({ scope: 'synthetic actual application views; no live tenant/provider acceptance', renders: reports }, null, 2) + '\n');
});

for (const view of new Set(entries.map(e => e.view))) for (const options of [
    { width: 390, theme: 'light' }, { width: 1440, theme: 'dark' },
    { width: 320, theme: 'dark', native: true, scale: 2 }, { width: 390, theme: 'dark', forced: true },
    ...['light', 'dark'].flatMap(theme =>
        [[320,1], [320,2], [390,2], [768,2], [1024,2], [1440,1]]
            .filter(([width, scale]) => !(theme === 'dark' && width === 320 && scale === 2))
            .map(([width, scale]) => ({ width, theme, scale, native: true }))),
]) test(`${view} ${options.width}px ${options.theme}${options.native ? ' ' + (options.scale || 1) * 100 + '% no JavaScript' : ''}${options.forced ? ' forced colors' : ''}`, { timeout: 30000 }, async t => {
    const context = await browser.newContext({ viewport: { width: options.width, height: 950 }, javaScriptEnabled: !options.native,
        colorScheme: options.native ? options.theme : (options.theme === 'light' ? 'dark' : 'light'), forcedColors: options.forced ? 'active' : 'none', reducedMotion: 'reduce' });
    t.after(() => context.close());
    await context.addInitScript(theme => localStorage.setItem('sitecritter:appearance', theme), options.theme);
    let entry;
    const requests = [];
    await context.route('**/*', async route => {
        const req = route.request(), url = new URL(req.url());
        requests.push({ method: req.method(), path: url.pathname });
        assert.equal(req.method(), 'GET', 'An error screen must not resubmit a command.');
        if (url.hostname === 'cdn.jsdelivr.net' && url.pathname.endsWith('/bootstrap.min.css')) return route.fulfill({ contentType: 'text/css', body: bootstrap });
        assert.equal(url.origin, 'https://recovery.example.test');
        if (url.pathname === '/assets/app.css') return route.fulfill({ contentType: 'text/css', body: Buffer.concat([css, Buffer.from(`\nhtml{font-size:${(options.scale || 1) * 100}%}`)]) });
        if (url.pathname === '/assets/panel-product.css') return route.fulfill({ contentType: 'text/css', body: readFileSync(new URL('../../public/assets/panel-product.css', import.meta.url)) });
        if (url.pathname === '/error') return route.fulfill({ status: entry.status, contentType: 'text/html', body: entry.html });
        if (url.pathname === '/dashboard') return route.fulfill({ contentType: 'text/html', body: '<h1>Your websites</h1>' });
        return route.abort();
    });
    const page = await context.newPage();
    for (entry of entries.filter(e => e.view === view)) {
        assert.equal((await page.goto('https://recovery.example.test/error')).status(), entry.status);
        const root = page.locator('#' + view);
        assert.equal(await root.getByRole('heading', { level: 1 }).count(), 1);
        assert.equal(await root.getByRole('link', { name: 'Back to my websites', exact: true }).count(), 1);
        assert.equal(await root.locator('form,button').count(), 0);
        assert.match(await page.title(), /unavailable \|/);
        const text = await root.innerText();
        assert.equal(text.includes('Temporarily unavailable'), entry.status === 503);
        assert.equal(text.includes('permissions may have changed'), entry.status === 403);
        assert.equal(text.includes('not available to your account'), entry.status === 404);
        const link = root.getByRole('link', { name: 'Back to my websites', exact: true });
        await link.focus(); await page.keyboard.press('Shift+Tab'); await page.keyboard.press('Tab');
        assert.equal(await link.evaluate(el => el === document.activeElement), true);
        const issues = await root.evaluate((root, forced) => {
            const issues = [];
            const rgb = s => s.match(/[\d.]+/g).map(Number);
            const bg = el => { if (!el) return [255, 255, 255]; const c = rgb(getComputedStyle(el).backgroundColor), a = c[3] ?? 1; if (a === 1) return c.slice(0, 3); const parent = bg(el.parentElement); return c.slice(0, 3).map((v, i) => v * a + parent[i] * (1 - a)); };
            const lum = c => c.map(v => v / 255).map(v => v <= .04045 ? v / 12.92 : ((v + .055) / 1.055) ** 2.4).reduce((v, n, i) => v + n * [.2126, .7152, .0722][i], 0);
            const ratio = (a, b) => (Math.max(lum(a), lum(b)) + .05) / (Math.min(lum(a), lum(b)) + .05);
            for (const el of root.querySelectorAll('h1,p,a')) if (!forced && ratio(rgb(getComputedStyle(el).color).slice(0, 3), bg(el)) < 4.5) issues.push('Low text contrast: ' + el.textContent);
            const link = root.querySelector('a'), style = getComputedStyle(link);
            if (link.getBoundingClientRect().height < 44) issues.push('Recovery target below 44px');
            if (style.outlineStyle === 'none' || parseFloat(style.outlineWidth) < 2) issues.push('Keyboard focus missing');
            if (!forced && ratio(rgb(style.outlineColor).slice(0, 3), bg(link.parentElement)) < 3) issues.push('Low keyboard focus contrast');
            if (document.documentElement.scrollWidth > innerWidth) issues.push('Horizontal overflow');
            // A page can have no horizontal scrollbar while ordinary words
            // wrap mid-word. Inspect actual rendered text rather than scrollWidth.
            for (const el of root.querySelectorAll('h1,p,a')) {
                const box = el.getBoundingClientRect();
                const walker = document.createTreeWalker(el, NodeFilter.SHOW_TEXT);
                for (let node = walker.nextNode(); node; node = walker.nextNode()) {
                    for (const word of node.textContent.matchAll(/[A-Za-z]{5,}/g)) {
                        const range = document.createRange();
                        range.setStart(node, word.index);
                        range.setEnd(node, word.index + word[0].length);
                        const rects = [...range.getClientRects()].filter(r => r.width > 0 && r.height > 0);
                        if (!rects.length) continue;
                        if (rects.some(r => Math.abs(r.top - rects[0].top) > 1)) issues.push('Fragmented word: ' + word[0]);
                        if (rects.some(r => r.left < box.left - 1 || r.right > box.right + 1 || r.left < 0 || r.right > innerWidth + 1)) issues.push('Clipped word: ' + word[0]);
                    }
                }
            }
            return issues;
        }, !!options.forced);
        reports.push({ view, status: entry.status, ...options, issues });
        assert.deepEqual(issues, []);
        if (entry.status === 503 && view === 'messages-unavailable' && !options.native && !options.forced && process.env.MODULE_RECOVERY_SCREENSHOTS) {
            mkdirSync(process.env.MODULE_RECOVERY_SCREENSHOTS, { recursive: true });
            await page.screenshot({ path: resolve(process.env.MODULE_RECOVERY_SCREENSHOTS, `messages-${options.width}-${options.theme}.png`), fullPage: true });
        }
        await link.click();
        await page.waitForURL('https://recovery.example.test/dashboard');
    }
    assert.ok(requests.length > 0);
});
