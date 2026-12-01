import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { pathToFileURL } from 'node:url';

const { chromium } = await import(process.env.PLAYWRIGHT_MODULE
    ? pathToFileURL(resolve(process.env.PLAYWRIGHT_MODULE)).href : 'playwright-core');
const root = new URL('../../public/support/', import.meta.url);
const assets = new Map([
    ['/support/', ['text/html', 'index.html']],
    ['/support/support.css', ['text/css', 'support.css']],
    ['/support/inbox.js', ['application/javascript', 'inbox.js']],
    ['/support/manifest.webmanifest', ['application/manifest+json', 'manifest.webmanifest']],
]);
const origin = 'https://support-inbox.test';
const longWork = 'Workspace ' + 'ClientDivisionWithoutASpace'.repeat(10);
const longAgent = 'Agent ' + 'CustomerOperationsWithoutASpace'.repeat(10);
const longSubject = 'Ticket ' + 'RequestIdentifierWithoutASpace'.repeat(10);
const responseInfo = {
    user_id: 1, csrf: 'synthetic', persistent: false, remember_enabled: false,
    workspaces: [{ id: 1, name: longWork }], agents: [{ id: 1, name: longAgent }],
    tickets: [{ id: 1, subject: longSubject, status: 'open', unread: 0 }],
};
const history = {
    ticket: { subject: longSubject, status: 'open', assigned_user_id: 1, version: 1 }, cursor: 1,
    messages: [
        { id: 1, visibility: 'public', author_kind: 'agent', body: 'Public reply for the customer.' },
        { id: 2, visibility: 'internal', author_kind: 'agent', body: 'A'.repeat(320) },
    ],
};

test('staff support uses the shared SiteCritter palette and accessible responsive layout', { timeout: 45000 }, async t => {
    const browser = await chromium.launch({ executablePath: process.env.CHROMIUM_BIN || '/usr/bin/chromium' });
    t.after(() => browser.close());
    for (const width of [390, 1280]) {
        for (const colorScheme of ['light', 'dark']) {
            await t.test(width + ' px ' + colorScheme, async () => {
                const context = await browser.newContext({ colorScheme, viewport: { width, height: 900 }, serviceWorkers: 'block' });
                try {
                    await context.route('**/*', route => {
                        const { pathname, origin: requestOrigin, searchParams } = new URL(route.request().url());
                        if (requestOrigin !== origin) return route.abort();
                        if (pathname === '/support-api.php') {
                            const action = searchParams.get('action') ?? route.request().postDataJSON()?.action;
                            const json = { workspaces: responseInfo, inbox: responseInfo, history, read: {},
                                devices: { user_id: 1, devices: [], cursor: '', has_more: false } }[action];
                            assert.ok(json, 'unexpected API activity in synthetic render');
                            return route.fulfill({ json });
                        }
                        const asset = assets.get(pathname);
                        return asset
                            ? route.fulfill({ contentType: asset[0], body: readFileSync(new URL(asset[1], root)) })
                            : route.fulfill({ status: 404 });
                    });
                    const page = await context.newPage();
                    await page.goto(origin + '/support/?workspace=1');
                    const ticket = page.getByRole('button', { name: /^Ticket / });
                    await ticket.waitFor();
                    await page.keyboard.press('Tab');
                    const skip = page.getByRole('link', { name: 'Skip to support' });
                    assert.ok(await skip.evaluate(el => el === document.activeElement));
                    await page.keyboard.press('Enter');
                    const main = page.getByRole('main');
                    assert.ok(await main.evaluate(el => el === document.activeElement));
                    for (let count = 0; count < 20 && !await ticket.evaluate(el => el === document.activeElement); count++) {
                        await page.keyboard.press('Tab');
                    }
                    assert.ok(await ticket.evaluate(el => el === document.activeElement && getComputedStyle(el).outlineStyle === 'solid'));
                    await page.keyboard.press('Enter');
                    await page.getByRole('heading', { name: longSubject, exact: true }).waitFor();
                    await page.getByRole('log').getByText(/aaaa/i).waitFor();
                    await page.locator('.message:not(.internal)').getByText('Public reply for the customer.').waitFor();
                    await page.locator('.message.internal').getByText('agent · Internal note', { exact: true }).waitFor();
                    assert.ok(await page.locator('.message.internal').evaluate(el => parseFloat(getComputedStyle(el).borderInlineStartWidth) >= 4));
                    const workspace = page.getByLabel('Support workspace', { exact: true });
                    assert.equal(await workspace.locator('option').last().textContent(), longWork);
                    const reply = page.getByLabel('Reply', { exact: true });
                    const locations = await page.evaluate(() => {
                        const tickets = document.querySelector('.support-tickets').getBoundingClientRect();
                        const thread = document.querySelector('.support-thread').getBoundingClientRect();
                        return { width: document.documentElement.scrollWidth, viewport: window.innerWidth,
                            canvas: getComputedStyle(document.body).backgroundColor,
                            panel: getComputedStyle(document.querySelector('.support-thread')).backgroundColor,
                            alignment: tickets.top === thread.top ? 'adjacent' : 'stacked',
                        };
                    });
                    assert.ok(locations.width <= locations.viewport, 'long synthetic names and messages must fit viewport');
                    assert.equal(locations.alignment, width === 390 ? 'stacked' : 'adjacent');
                    assert.equal(locations.canvas, colorScheme === 'dark' ? 'rgb(17, 35, 46)' : 'rgb(238, 244, 248)');
                    assert.equal(locations.panel, colorScheme === 'dark' ? 'rgb(25, 47, 58)' : 'rgb(255, 255, 255)');
                    for (const target of [ticket, workspace, reply, page.getByRole('button', { name: 'Open workspace' })]) {
                        assert.ok((await target.boundingBox()).height >= 44, 'action must have a comfortable touch target');
                    }
                    await page.getByRole('button', { name: 'Manage remembered devices' }).click();
                    assert.ok(await page.getByRole('heading', { name: 'Your remembered support devices' }).evaluate(el => el === document.activeElement));
                    await page.getByRole('button', { name: 'Close device controls' }).click();
                    assert.ok(await page.getByRole('button', { name: 'Manage remembered devices' }).evaluate(el => el === document.activeElement));
                    assert.ok(await page.locator('#support-signin').isHidden());
                    if (process.env.SUPPORT_SCREENSHOT_DIR) await page.screenshot({
                        path: resolve(process.env.SUPPORT_SCREENSHOT_DIR, 'support-inbox-' + width + '-' + colorScheme + '.png'),
                        fullPage: true,
                    });
                } finally {
                    await context.close();
                }
            });
        }
    }
});
