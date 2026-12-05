import { test } from 'node:test';
import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { readFileSync } from 'node:fs';
import { createServer } from 'node:http';
import { fileURLToPath, pathToFileURL } from 'node:url';
import { resolve } from 'node:path';

const { chromium } = await import(process.env.PLAYWRIGHT_MODULE
    ? pathToFileURL(resolve(process.env.PLAYWRIGHT_MODULE)).href : 'playwright-core');
const html = execFileSync(process.env.PHP_BINARY || 'php', [fileURLToPath(new URL('./article-history-fixture.php', import.meta.url))], { encoding: 'utf8' });
const script = readFileSync(new URL('../../public/assets/article-draft.js', import.meta.url), 'utf8');

// A local HTTP fixture permits real history restoration. POST is a synthetic
// acknowledgement; no account, database, publication or external request exists.
for (const cache of [true, false]) {
    test(`restored article edits retain leave protection (history cache ${cache})`, { timeout: 20000 }, async t => {
        const server = createServer((req, res) => {
            if (req.url === '/assets/media-picker.js') { res.setHeader('Content-Type','text/javascript'); return res.end(readFileSync(new URL('../../public/assets/media-picker.js',import.meta.url),'utf8')); }
            if (new URL(req.url,'http://127.0.0.1').pathname === '/assets/article-draft.js') { res.setHeader('Content-Type', 'text/javascript'); return res.end(script); }
            if (req.method === 'POST') { req.resume(); res.writeHead(303, { Location: '/saved' }); return res.end(); }
            res.setHeader('Content-Type', 'text/html');
            res.end(req.url === '/services/10/articles/1' ? html : '<h1>Synthetic saved response</h1>');
        });
        await new Promise(resolve => server.listen(0, '127.0.0.1', resolve));
        let browser;
        t.after(async () => {
            // Stop the browser before waiting for its HTTP connections to close.
            // Separate FIFO hooks can otherwise leave cleanup waiting forever.
            try { await browser?.close(); }
            finally {
                server.closeAllConnections();
                await new Promise(resolve => server.close(resolve));
            }
        }, { timeout: 10000 });
        const origin = `http://127.0.0.1:${server.address().port}`;
        browser = await chromium.launch({ executablePath: process.env.CHROMIUM_BIN || '/usr/bin/chromium',
            ...(cache ? { ignoreDefaultArgs: ['--disable-back-forward-cache'] } : {}) });
        const page = await browser.newPage({ viewport: { width: cache ? 390 : 1440, height: 850 } });
        // History and dirty-state assertions need only this loopback fixture.
        // A CDN outage must not turn an isolated browser test into a network wait.
        await page.route('**/*', route => new URL(route.request().url()).origin === origin ? route.continue() : route.abort());
        page.setDefaultTimeout(5000);
        page.setDefaultNavigationTimeout(5000);
        await page.goto(origin + '/services/10/articles/1');
        await page.getByRole('textbox', { name: 'Article title', exact: true }).fill('Restored edited title');
        await page.getByRole('button', { name: 'Save draft', exact: true }).press('Enter');
        await page.waitForURL(origin + '/saved');
        await page.evaluate(() => history.back());
        await page.waitForFunction(() => location.pathname === "/services/10/articles/1"
            && document.querySelector("#article-title")?.value === "Restored edited title");
        await page.getByRole('textbox', { name: 'Article title', exact: true }).waitFor();
        assert.equal(await page.getByRole('textbox', { name: 'Article title', exact: true }).inputValue(), 'Restored edited title');
        const blocked = await page.evaluate(() => {
            const event = new Event('beforeunload', { cancelable: true });
            window.dispatchEvent(event);
            return event.defaultPrevented;
        });
        assert.equal(blocked, true, 'History-restored edits must warn before leaving');
        assert.match(await page.locator('#article-save-status').innerText(), /restored|unsaved/);
        await page.locator('#article-title').click();
        const dialog = page.waitForEvent('dialog').then(async prompt => {
            assert.equal(prompt.type(), 'beforeunload'); await prompt.dismiss();
        });
        await Promise.all([dialog, page.goto(origin + '/away').catch(error => {
            assert.match(error.message, /ERR_ABORTED/);
        })]);
        assert.equal(page.url(), origin + '/services/10/articles/1');
    });
}
