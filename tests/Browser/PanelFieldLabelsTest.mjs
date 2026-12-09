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
async function open(t, entry, width = 390) {
    const context = await browser.newContext({ javaScriptEnabled: false, viewport: { width, height: 950 } });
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
        if (url.pathname === '/assets/store-catalog-publication.css') return route.fulfill({contentType:'text/css', body:readFileSync(new URL('../../public/assets/store-catalog-publication.css', import.meta.url))});
        if (url.pathname === '/assets/media-descriptions.css') return route.fulfill({contentType:'text/css', body:readFileSync(new URL('../../public/assets/media-descriptions.css', import.meta.url))});
        if (url.pathname === '/assets/site-connection.css') return route.fulfill({contentType:'text/css', body:readFileSync(new URL('../../public/assets/site-connection.css', import.meta.url))});
        if (url.pathname === '/assets/article-body.css') return route.fulfill({contentType:'text/css', body:readFileSync(new URL('../../public/assets/article-body.css', import.meta.url))});
        if (url.pathname === '/assets/paid-member-workspace.css') return route.fulfill({contentType:'text/css', body:readFileSync(new URL('../../public/assets/paid-member-workspace.css', import.meta.url))});
        if (url.pathname === '/assets/builder-sections.css') return route.fulfill({contentType:'text/css', body:readFileSync(new URL('../../public/assets/builder-sections.css', import.meta.url))});
        if (['/assets/block-studio.css', '/assets/media-library.css'].includes(url.pathname)) return route.fulfill({contentType:'text/css', body:readFileSync(new URL('../../public' + url.pathname, import.meta.url))});
        if (['/assets/scenes/sitecritter-builder-scene-v1-640.webp', '/assets/scenes/sitecritter-media-scene-v1-640.webp', '/assets/scenes/sitecritter-release-scene-v1-640.webp'].includes(url.pathname)) return route.fulfill({contentType:'image/webp', body:readFileSync(new URL('../../public' + url.pathname, import.meta.url))});
        return route.abort();
    });
    const page = await context.newPage(); await page.goto('https://labels.example.test/' + entry.file);
    await page.locator('details').evaluateAll(items => { for (const item of items) item.open = true; });
    return page;
}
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
