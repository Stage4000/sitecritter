import { test, before, after } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync, writeFileSync, mkdirSync } from 'node:fs';
import { resolve } from 'node:path';
import { pathToFileURL } from 'node:url';
import { loadFixtureImages } from './screenshot-owned-images.mjs';
const { chromium } = await import(process.env.PLAYWRIGHT_MODULE ? pathToFileURL(resolve(process.env.PLAYWRIGHT_MODULE)).href : 'playwright-core');
const directory = process.env.PANEL_FIELD_LABELS_HTML_DIR;
assert.ok(directory, 'Generate the real panel view fixtures first.');
const manifest = JSON.parse(readFileSync(resolve(directory, 'manifest.json'), 'utf8'));
const fixtureImages = loadFixtureImages(manifest, directory);
const entries = manifest.entries.filter(e => ['customer', 'admin'].includes(e.role) && readFileSync(resolve(directory, e.file), 'utf8').includes('id="sitecritter-app-main"'));
assert.ok(entries.length >= 83, 'Retain coverage of every signed-in panel fixture.');
const css = readFileSync(new URL('../../public/assets/app.css', import.meta.url));
const bootstrap = readFileSync(process.env.FORMS_BOOTSTRAP_CSS);
let browser; const reports = [];
before(async () => { browser = await chromium.launch({ executablePath: process.env.CHROMIUM_BIN || '/usr/bin/chromium' }); });
after(async () => {
    await browser?.close();
    if (process.env.PANEL_FIELD_LABELS_REPORT) writeFileSync(resolve(process.env.PANEL_FIELD_LABELS_REPORT), JSON.stringify({ scope: 'synthetic native panel names/references; not screen-reader or login acceptance', inputs: entries.length, reports }, null, 2) + '\n');
});
async function open(t, entry, width = 390, { javaScriptEnabled = false, expandDetails = !javaScriptEnabled } = {}) {
    const context = await browser.newContext({ javaScriptEnabled, viewport: { width, height: 950 } });
    t.after(() => context.close());
    await context.route('**/*', route => {
        const req = route.request(), url = new URL(req.url()); assert.equal(req.method(), 'GET', 'Label checks do not submit any action');
        if (url.href === 'https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css') return route.fulfill({ contentType: 'text/css', body: bootstrap });
        if (fixtureImages.has(url.href)) return route.fulfill(fixtureImages.get(url.href));
        assert.equal(url.origin, 'https://labels.example.test');
        if (fixtureImages.has(url.pathname + url.search)) return route.fulfill(fixtureImages.get(url.pathname + url.search));
        if (url.pathname === '/' + entry.file) return route.fulfill({ contentType: 'text/html', body: entry.html ?? readFileSync(resolve(directory, entry.file)) });
        if (/^\/assets\/scenes\/sitecritter-(?:builder|guide|workshop)-red-v2-(?:512|1024|1536)\.webp$/.test(url.pathname)) return route.fulfill({contentType:'image/webp',body:readFileSync(new URL('../../public' + url.pathname, import.meta.url))});
        if (url.pathname === '/assets/app.css') return route.fulfill({ contentType: 'text/css', body: css });
        if (url.pathname === '/assets/panel-product.css') return route.fulfill({contentType:'text/css', body:readFileSync(new URL('../../public/assets/panel-product.css', import.meta.url))});
        if (url.pathname === '/assets/store-variant-batch.css') return route.fulfill({contentType:'text/css', body:readFileSync(new URL('../../public/assets/store-variant-batch.css', import.meta.url))});
        if (url.pathname === '/assets/forum-publication.css') return route.fulfill({contentType:'text/css', body:readFileSync(new URL('../../public/assets/forum-publication.css', import.meta.url))});
        if (url.pathname === '/assets/operator-alerts.css') return route.fulfill({contentType:'text/css', body:readFileSync(new URL('../../public/assets/operator-alerts.css', import.meta.url))});
        if (url.pathname === '/assets/store-quote-options.css') return route.fulfill({contentType:'text/css', body:readFileSync(new URL('../../public/assets/store-quote-options.css', import.meta.url))});
        if (url.pathname === '/assets/store-catalog-publication.css') return route.fulfill({contentType:'text/css', body:readFileSync(new URL('../../public/assets/store-catalog-publication.css', import.meta.url))});
        if (url.pathname === '/assets/media-descriptions.css') return route.fulfill({contentType:'text/css', body:readFileSync(new URL('../../public/assets/media-descriptions.css', import.meta.url))});
        if (url.pathname === '/assets/site-connection.css') return route.fulfill({contentType:'text/css', body:readFileSync(new URL('../../public/assets/site-connection.css', import.meta.url))});
        if (url.pathname === '/assets/article-body.css') return route.fulfill({contentType:'text/css', body:readFileSync(new URL('../../public/assets/article-body.css', import.meta.url))});
        if (url.pathname === '/assets/member-downloads.css') return route.fulfill({contentType:'text/css', body:readFileSync(new URL('../../public/assets/member-downloads.css', import.meta.url))});
        if (url.pathname === '/assets/paid-member-workspace.css') return route.fulfill({contentType:'text/css', body:readFileSync(new URL('../../public/assets/paid-member-workspace.css', import.meta.url))});
        if (url.pathname === '/assets/builder-sections.css') return route.fulfill({contentType:'text/css', body:readFileSync(new URL('../../public/assets/builder-sections.css', import.meta.url))});
        if (['/assets/website-directory.css', '/assets/saved-page-preview.css', '/assets/block-studio.css', '/assets/media-library.css', '/assets/customer-directory.css',
            '/support/inbox.css', '/assets/staff-support-inbox.css', '/support/batch-triage.css',
            '/assets/builder-starters.css', '/assets/paid-access-workspace.css'].includes(url.pathname)) {
            return route.fulfill({ contentType: 'text/css', body: readFileSync(new URL('../../public' + url.pathname, import.meta.url)) });
        }
        if (['/assets/scenes/sitecritter-builder-scene-v1-640.webp', '/assets/scenes/sitecritter-media-scene-v1-640.webp', '/assets/scenes/sitecritter-release-scene-v1-640.webp'].includes(url.pathname)) return route.fulfill({contentType:'image/webp', body:readFileSync(new URL('../../public' + url.pathname, import.meta.url))});
        return route.abort();
    });
    const page = await context.newPage(); await page.goto('https://labels.example.test/' + entry.file);
    if (expandDetails) await page.locator('details').evaluateAll(items => { for (const item of items) item.open = true; });
    return page;
}

for (const [view, field, aside] of [
    ['customer/profile', '#profile-full_name', '.site-account-aside'],
    ['admin/customer-new', '#customer-name', '.site-customer-create-next'],
    ['customer/email-alert-settings', '#alert-recipient', '.email-alert-help'],
]) {
    for (const javaScriptEnabled of [false, true]) test(`${view}: field, help and navigation fit at 200% text, JS ${javaScriptEnabled}`, { timeout: 30000 }, async t => {
        const entry = entries.find(item => item.view === view);
        assert.ok(entry, 'Exercise the actual form fixture');
        const page = await open(t, entry, 1024, { javaScriptEnabled });
        const input = page.locator(field);
        const help = page.locator(aside);
        const home = page.getByRole('navigation', { name: 'Breadcrumbs' }).getByRole('link');
        const finder = page.getByRole('button', { name: 'Find a tool', exact: true });
        await page.evaluate(() => document.documentElement.style.fontSize = '200%');
        // The global sidebar and the site navigation use different breakpoints.
        for (const width of [1024, 1200, 1280, 1440]) {
            await page.setViewportSize({ width, height: 950 });
            const box = await input.boundingBox();
            const note = await help.boundingBox();
            assert.ok(box && box.width >= 160 && box.x >= 0 && box.x + box.width <= width, `Usable field at ${width}px`);
            assert.ok(note && note.y > box.y + box.height && note.x + note.width <= width, `Stack guidance at ${width}px`);
            assert.equal(await page.evaluate(() => document.documentElement.scrollWidth), width);
            const link = await home.boundingBox();
            assert.ok(link && link.height >= 44);
            if (javaScriptEnabled) {
                const tool = await finder.boundingBox();
                assert.ok(tool && tool.width >= 44 && tool.height >= 44);
                assert.ok(link.x + link.width <= tool.x, `Separate click targets at ${width}px`);
                assert.ok(tool.x + tool.width <= width);
            } else {
                assert.equal(await finder.count(), 0);
            }
        }
        if (javaScriptEnabled) {
            await page.setViewportSize({ width: 1024, height: 950 });
            await home.focus();
            await page.keyboard.press('Tab');
            assert.ok(await finder.evaluate(el => el.matches(':focus')));
            await page.keyboard.press('Enter');
            await page.locator('#panel-tool-query:focus').waitFor();
            await page.keyboard.press('Escape');
            assert.ok(await finder.evaluate(el => el.matches(':focus')));
        }
        await page.evaluate(() => document.documentElement.style.removeProperty('font-size'));
        await page.setViewportSize({ width: 1600, height: 950 });
        const box = await input.boundingBox();
        const note = await help.boundingBox();
        assert.ok(box && note && note.x > box.x + box.width, 'Room for parallel guidance on desktop');
    });
}
for (const view of ['customer/builder-page-form', 'customer/paid-access-index']) {
    const forms = entries.filter(entry => entry.view === view && entry.id.startsWith('page-'));
    assert.ok(forms.length >= (view === 'customer/builder-page-form' ? 2 : 1));
    for (const entry of forms) test(`${entry.id}: large text keeps every site tool reachable without scripts`, { timeout: 30000 }, async t => {
        const page = await open(t, entry, 1280, { expandDetails: false });
        const nav = page.locator('.site-navigation');
        const wide = nav.locator('.site-navigation-wide');
        const summary = nav.locator('summary');
        assert.ok(await wide.isVisible());
        const links = await wide.locator('a').evaluateAll(items => items.map(a => a.href));
        assert.ok(links.length > 0);
        await page.evaluate(() => document.documentElement.style.fontSize = '200%');
        assert.equal(await wide.isVisible(), false);
        assert.equal(await page.evaluate(() => document.documentElement.scrollWidth), 1280);
        await summary.press('Enter');
        await page.keyboard.press('Tab');
        const tools = nav.locator('.site-navigation-compact a:visible');
        assert.ok(await tools.first().evaluate(el => el.matches(':focus')));
        assert.deepEqual(await tools.evaluateAll(items => items.map(a => a.href)), links);
        assert.equal(await page.evaluate(() => document.documentElement.scrollWidth), 1280);
    });
}

test('Staff ticket controls leave room for both status and assignment at 200% text', { timeout: 30000 }, async t => {
    const page = await open(t, entries.find(entry => entry.view === 'admin/support-inbox'), 1280);
    await page.evaluate(() => document.documentElement.style.fontSize = '200%');
    for (const width of [1200, 1201, 1280, 1440, 1600]) {
        await page.setViewportSize({ width, height: 950 });
        for (const control of [page.locator('#ticket-status'), page.locator('#assigned'), page.getByRole('button', { name: 'Update ticket' })]) {
            const box = await control.boundingBox();
            assert.ok(box && box.width >= 150 && box.x + box.width <= width, `${control} at ${width}px`);
        }
        assert.equal(await page.evaluate(() => document.documentElement.scrollWidth), width);
    }
});

for (const entry of entries) test(`${entry.id} ${entry.view}: native controls have names and valid references`, { timeout: 30000 }, async t => {
    const page = await open(t, entry);
    const result = await page.evaluate(() => {
        const controls = [...document.querySelectorAll('main input:not([type=hidden]),main select,main textarea')].filter(el => !el.closest('[hidden]'));
        const issues = [], ids = [...document.querySelectorAll('[id]')];
        const text = el => el?.textContent?.trim() || '';
        for (const el of controls) {
            const key = el.tagName.toLowerCase() + '[' + el.name + ']';
            const refs = (el.getAttribute('aria-labelledby') || '').split(/\s+/).filter(Boolean);
            if (!el.getAttribute('aria-label')?.trim() && !refs.some(id => text(document.getElementById(id))) && ![...el.labels].some(label => text(label))) issues.push('Unnamed ' + key);
            if (el.id && ids.filter(node => node.id === el.id).length !== 1) issues.push('Duplicate control ID: ' + el.id);
            for (const attr of ['aria-labelledby', 'aria-describedby']) for (const id of (el.getAttribute(attr) || '').split(/\s+/).filter(Boolean)) {
                const matches = ids.filter(node => node.id === id);
                // Empty error/live regions are valid before a validation message exists.
                if (matches.length !== 1 || (attr === 'aria-labelledby' && !text(matches[0]))) issues.push(attr + ' is missing, duplicated or unnamed for ' + key + ': ' + id);
            }
        }
        for (const label of document.querySelectorAll('main label[for]')) {
            if (label.closest('[hidden]')) continue;
            const target = document.getElementById(label.htmlFor);
            if (!target || !('labels' in target) || ![...target.labels].includes(label)) issues.push('Label has no control: ' + label.htmlFor);
        }
        return { controls: controls.length, issues };
    });
    reports.push({ id: entry.id, view: entry.view, ...result }); assert.deepEqual(result.issues, []);
});
for (const view of ['customer/builder-page-form', 'admin/templates', 'admin/service-detail']) test(`${view}: a visible label focuses its named field`, async t => {
    const entry = entries.find(e => e.view === view); const page = await open(t, entry, view === 'admin/templates' ? 1440 : 390);
    const name = { 'customer/builder-page-form': 'Title', 'admin/templates': 'Template name', 'admin/service-detail': 'Suspension reason' }[view];
    const input = page.getByRole('textbox', { name, exact: true }); assert.equal(await input.count(), 1);
    const id = await input.getAttribute('id'); await page.locator('label[for="' + id + '"]').click();
    assert.equal(await input.evaluate(el => el === document.activeElement), true);
    await input.fill('Synthetic retained text'); assert.equal(await input.inputValue(), 'Synthetic retained text');
    if (process.env.PANEL_FIELD_LABELS_SCREENSHOTS) {
        mkdirSync(process.env.PANEL_FIELD_LABELS_SCREENSHOTS, { recursive: true });
        await page.screenshot({ path: resolve(process.env.PANEL_FIELD_LABELS_SCREENSHOTS, view.replaceAll('/', '-') + '.png'), fullPage: true });
    }
});
test('Site import label activates the native file chooser and keeps its format help', async t => {
    const page = await open(t, entries.find(e => e.view === 'customer/builder-index'));
    const input = page.getByLabel('Upload site export', { exact: true }); assert.equal(await input.getAttribute('type'), 'file');
    const help = await page.locator('#' + await input.getAttribute('aria-describedby')).textContent();
    assert.match(help, /HTML ZIP:[\s\S]*index\.html or index\.htm/);
    assert.match(help, /Compatible Builder JSON[\s\S]*single HTML files/);
    assert.match(help, /Site\.pro Backup\/Restore archives are not HTML exports/);
    assert.match(help, /Editable \.sitecritter project files need a separate importer/);
    const chooserEvent = page.waitForEvent('filechooser'); await page.locator('label[for="' + await input.getAttribute('id') + '"]').click();
    const chooser = await chooserEvent; assert.equal(chooser.isMultiple(), false); await chooser.setFiles([]);
});
test('Builder distinguishes body fields and associates existing writing guidance', async t => {
    const page = await open(t, entries.find(e => e.view === 'customer/builder-page-form'));
    for (const [name, field] of [['Hero body', 'hero_body'], ['Content body', 'content_body']]) assert.equal(await page.getByRole('textbox', { name, exact: true }).getAttribute('name'), field);
    for (const name of ['Page address', 'Feature items', 'Gallery image URLs']) {
        const input = page.getByRole('textbox', { name, exact: true }), refs = (await input.getAttribute('aria-describedby')).split(/\s+/);
        for (const id of refs) assert.ok((await page.locator('#' + id).textContent()).trim());
    }
});
assert.ok(process.env.BUILDER_TEST_HTML_DIR, 'Generate the native Builder failure fixtures too.');
for (const mode of ['create', 'edit']) test(`Builder ${mode} failure retains the slug hint, server error and typed values`, async t => {
    const page = await open(t, { file: 'builder-' + mode + '-failed.html', html: readFileSync(resolve(process.env.BUILDER_TEST_HTML_DIR, mode + '-failed.html')) });
    const slug = page.getByRole('textbox', { name: 'Page address', exact: true });
    assert.equal(await slug.getAttribute('name'), 'slug'); assert.equal(await slug.inputValue(), '/'); assert.equal(await slug.getAttribute('aria-invalid'), 'true');
    assert.deepEqual((await slug.getAttribute('aria-describedby')).split(/\s+/), ['builder-page-slug-help', 'draft-slug-error']);
    assert.match(await page.locator('#builder-page-slug-help').textContent(), /homepage/); assert.ok((await page.locator('#draft-slug-error').textContent()).trim());
    assert.equal(await page.getByRole('textbox', { name: 'Title', exact: true }).inputValue(), 'Retained ' + mode);
});
