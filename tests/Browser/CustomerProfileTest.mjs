import { test, before, after } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { pathToFileURL } from 'node:url';
const { chromium } = await import(process.env.PLAYWRIGHT_MODULE
    ? pathToFileURL(resolve(process.env.PLAYWRIGHT_MODULE)).href : 'playwright-core');
let browser;
before(async () => { browser = await chromium.launch({ executablePath: process.env.CHROMIUM_BIN || '/usr/bin/chromium', headless: true }); });
after(async () => { await browser?.close(); });
async function profile(t, mode = 'profile') {
    const context = await browser.newContext(); t.after(() => context.close());
    const page = await context.newPage(); page.setDefaultTimeout(5000);
    const posts = [];
    await context.route('**/*', route => {
        const request = route.request(); const url = new URL(request.url());
        assert.equal(url.origin, 'http://profile.test');
        if (request.method() === 'POST') {
            posts.push(new URLSearchParams(request.postData()));
            return route.fulfill({ contentType: 'text/html', body: '<p>Saved synthetic account</p>' });
        }
        return route.fulfill({ contentType: 'text/html', body: readFileSync(resolve(process.env.BUILDER_TEST_HTML_DIR, mode + '.html'), 'utf8') });
    });
    await page.goto('http://profile.test/account');
    return { page, posts };
}
test('profile native validation and Enter submit send only scoped names and form tokens', { timeout: 20000 }, async t => {
    const { page, posts } = await profile(t);
    await page.locator('[name=full_name]').fill('');
    await page.getByRole('button', { name: 'Save names', exact: true }).click();
    assert.equal(posts.length, 0);
    await page.locator('[name=full_name]').fill('Edited Owner');
    await page.locator('[name=company_name]').press('Enter');
    await page.getByText('Saved synthetic account').waitFor();
    assert.equal(posts.length, 1);
    assert.deepEqual([...posts[0].keys()].sort(), ['_csrf', 'company_name', 'full_name', 'profile_identity', 'profile_version'].sort());
    assert.equal(posts[0].get('full_name'), 'Edited Owner');
    assert.equal(posts[0].get('profile_identity'), '1:1');
});
for (const mode of ['profile', 'profile-failed']) {
    test(`${mode} canceled navigation preserves edits and explicit save suppresses the leave prompt`, { timeout: 20000 }, async t => {
        const { page, posts } = await profile(t, mode);
        if (mode === 'profile') await page.locator('[name=full_name]').fill('Unsaved Owner');
        else await page.locator('[name=full_name]').click();
        const dialogs = [];
        const canceled = new Promise(resolve => page.once('dialog', async dialog => { dialogs.push(dialog.type()); await dialog.dismiss(); resolve(); }));
        await page.getByRole('link', { name: 'Reload saved names' }).click({ noWaitAfter: true });
        await canceled;
        await page.waitForFunction(() => document.getElementById('profile-save-status').textContent.includes('Unsaved'));
        assert.equal(await page.locator('[name=full_name]').inputValue(), mode === 'profile' ? 'Unsaved Owner' : 'Synthetic Owner');
        assert.deepEqual(dialogs, ['beforeunload']);
        page.on('dialog', async dialog => { dialogs.push(dialog.type()); await dialog.dismiss(); });
        await page.getByRole('button', { name: 'Save names', exact: true }).click();
        await page.getByText('Saved synthetic account').waitFor();
        assert.equal(posts.length, 1); assert.equal(dialogs.length, 1);
    });
}
