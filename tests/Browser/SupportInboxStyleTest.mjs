import { test } from 'node:test';
import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { pathToFileURL } from 'node:url';

const { chromium } = await import(process.env.PLAYWRIGHT_MODULE
    ? pathToFileURL(resolve(process.env.PLAYWRIGHT_MODULE)).href : 'playwright-core');
const root = new URL('../../public/support/', import.meta.url);
const assets = new Map([
    ['/support/', ['text/html', 'index.html']],
    ['/support/support.css', ['text/css', 'support.css']],
    ['/support/inbox.css', ['text/css', 'inbox.css']],
    ['/assets/app.css', ['text/css', '../assets/app.css']],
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
    const panel = process.env.SUPPORT_ADMIN_FIXTURE
        ? readFileSync(process.env.SUPPORT_ADMIN_FIXTURE)
        : execFileSync('php', [new URL('../Fixtures/RenderAdminSupportInbox.php', import.meta.url).pathname]);
    for (const embedded of [false, true]) {
        for (const width of [390, 1280]) {
            for (const colorScheme of ['light', 'dark']) {
                await t.test((embedded ? 'admin panel ' : 'standalone ') + width + ' px ' + colorScheme, async () => {
                    const context = await browser.newContext({ colorScheme, viewport: { width, height: 900 }, serviceWorkers: 'block' });
                    try {
                        await context.route('**/*', route => {
                            const { pathname, origin: requestOrigin, searchParams } = new URL(route.request().url());
                            if (requestOrigin !== origin) return route.abort();
                            if (pathname === '/admin/support') return route.fulfill({ contentType: 'text/html', body: panel });
                            if (pathname === '/support-api.php') {
                                assert.equal(route.request().headers()['x-sitecritter-support-surface'], embedded ? 'admin-panel' : undefined);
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
                        await page.addInitScript(() => {
                            window.supportWorkerCalls = [];
                            Object.defineProperty(navigator.serviceWorker, 'register', { value: (...args) => {
                                window.supportWorkerCalls.push(args);
                                return Promise.resolve();
                            } });
                        });
                        await page.goto(origin + (embedded ? '/admin/support' : '/support/') + '?workspace=1');
                        const ticket = page.getByRole('button', { name: /^Ticket / });
                        await ticket.waitFor();
                        assert.deepEqual(await page.evaluate(() => window.supportWorkerCalls),
                            embedded ? [] : [['/support/sw.js', { scope: '/support/' }]]);
                        assert.equal(await page.locator('main').count(), 1);
                        assert.equal(await page.locator('link[rel="manifest"]').count(), embedded ? 0 : 1);
                        if (embedded) {
                            assert.equal(await page.title(), 'Support inbox | Synthetic SiteCritter Brand');
                            const nav = page.getByRole('navigation', { name: 'Main navigation' });
                            assert.equal(await nav.getByRole('link', { name: 'Support inbox' }).getAttribute('aria-current'), 'page');
                            assert.equal(await page.getByRole('link', { name: 'Open standalone support app' }).getAttribute('href'), '/support/');
                            assert.equal(await page.locator('iframe').count(), 0);
                        }
                        await page.keyboard.press('Tab');
                        const skip = page.getByRole('link', { name: embedded ? 'Skip to main content' : 'Skip to support' });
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
                        assert.match(await page.locator('link[href*="inbox.css"]').getAttribute('href'), /[?]v=contrast-1$/);
                        const contrast = await page.evaluate(() => {
                            const luminance = value => {
                                const channels = value.match(/[\d.]+/g).slice(0, 3).map(n => Number(n) / 255)
                                    .map(n => n <= 0.04045 ? n / 12.92 : ((n + 0.055) / 1.055) ** 2.4);
                                return 0.2126 * channels[0] + 0.7152 * channels[1] + 0.0722 * channels[2];
                            };
                            return Object.fromEntries([
                                ['.support-intro h1', 'body'], ['.support-kicker', 'body'],
                                ['.support-intro p:last-child', 'body'],
                                ['label[for="workspace"]', '.support-panel'],
                                ['.support-tickets h2', '.support-tickets'], ['.support-thread h2', '.support-thread'],
                                ['label[for="body"]', '.support-thread'],
                                ['#status', '#status'], ['.message .meta', '.message'],
                            ].map(([fg, bg]) => {
                                const values = [luminance(getComputedStyle(document.querySelector(fg)).color),
                                    luminance(getComputedStyle(document.querySelector(bg)).backgroundColor)];
                                return [fg, (Math.max(...values) + .05) / (Math.min(...values) + .05)];
                            }));
                        });
                        for (const [selector, ratio] of Object.entries(contrast)) {
                            assert.ok(ratio >= 4.5, `inbox contrast for ${selector}: ${ratio.toFixed(2)}`);
                        }
                        for (const target of [ticket, workspace, reply, page.getByRole('button', { name: 'Open workspace' })]) {
                            assert.ok((await target.boundingBox()).height >= 44, 'action must have a comfortable touch target');
                        }
                        await page.getByRole('button', { name: 'Manage remembered devices' }).click();
                        assert.ok(await page.getByRole('heading', { name: 'Your remembered support devices' }).evaluate(el => el === document.activeElement));
                        await page.getByRole('button', { name: 'Close device controls' }).click();
                        assert.ok(await page.getByRole('button', { name: 'Manage remembered devices' }).evaluate(el => el === document.activeElement));
                        assert.ok(await page.locator('#support-signin').isHidden());
                        if (process.env.SUPPORT_SCREENSHOT_DIR) await page.screenshot({
                            path: resolve(process.env.SUPPORT_SCREENSHOT_DIR, 'support-inbox-' + (embedded ? 'panel-' : 'standalone-') + width + '-' + colorScheme + '.png'),
                            fullPage: true,
                        });
                    } finally {
                        await context.close();
                    }
                });
            }
        }
    }
});
