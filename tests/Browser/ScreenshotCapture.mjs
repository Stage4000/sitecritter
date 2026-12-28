import assert from 'node:assert/strict';
import { readFileSync, writeFileSync, mkdirSync, existsSync } from 'node:fs';
import { resolve, dirname } from 'node:path';
import { fileURLToPath, pathToFileURL } from 'node:url';
import { sourceInventory, validateCoverage, sha256, viewSourcePaths } from './screenshot-inventory.mjs';
import { loadFixtureImages } from './screenshot-owned-images.mjs';
import { inspectRenderedPage, localUiResponse, snapshotUiAssets, supportRead } from './screenshot-local-assets.mjs';

const root = resolve(dirname(fileURLToPath(import.meta.url)), '../..');
const fixtureDir = process.env.SCREENSHOT_FIXTURE_DIR;
const output = process.env.SCREENSHOT_OUTPUT_DIR;
const revision = process.env.SCREENSHOT_SOURCE_REVISION;
assert.ok(fixtureDir && output, 'Set SCREENSHOT_FIXTURE_DIR and a new SCREENSHOT_OUTPUT_DIR');
assert.match(revision || '', /^[a-f0-9]{40}$/, 'Source revision must be explicit; working-tree input hashes are also recorded');
assert.ok(!existsSync(output), 'Never overwrite a prior capture or silently approve a baseline');
const bootstrap = readFileSync(process.env.SCREENSHOT_BOOTSTRAP_CSS || '');
assert.match(bootstrap.toString('utf8', 0, 256), /Bootstrap[ \t]+v5\.3\.3\b/, 'Use the Bootstrap 5.3.3 style dependency');
const manifest = JSON.parse(readFileSync(resolve(fixtureDir, 'manifest.json'), 'utf8'));
const fixtureImages = loadFixtureImages(manifest, fixtureDir);
const ownedSources = manifest.owned_fixture_sources ?? [];
assert.ok(Array.isArray(ownedSources) && ownedSources.length <= 16 && ownedSources.every(path => typeof path === 'string' && /^(?:tests\/Browser\/screenshot-[a-z0-9-]+\.(php|mjs)|public\/assets\/[a-z0-9-]+\.css)$/.test(path)), 'Require bounded repository fixture sources');
const inventory = sourceInventory(root);
const exclusions = validateCoverage(inventory, manifest);
const pages = new Map(manifest.entries.map(e => [e.id, readFileSync(resolve(fixtureDir, e.file))]));
for (const entry of manifest.entries) assert.equal(sha256(pages.get(entry.id)), entry.sha256, 'Rendered input drift');
const fixtureOrigin = 'http://screenshots.invalid';
const uiAssets = snapshotUiAssets(root);
const designPreview = manifest.entries.find(e => e.kind === 'route' && e.route === '/designs/{key}/preview');
const previewFixture = manifest.entries.find(entry => entry.kind === 'route' && entry.route === '/services/{id}/builder/pages/{pageId}/preview');
if (previewFixture) {
    assert.match(previewFixture.preview_path ?? '', /^\/services\/[1-9][0-9]*\/builder\/pages\/[1-9][0-9]*\/preview$/, 'The editor preview requires a concrete local fixture path');
}
const sectionPreviewFixture = manifest.entries.find(entry => entry.kind === 'route' && entry.route === '/services/{id}/builder/sections/{sectionId}/preview');
if (sectionPreviewFixture) {
    assert.match(sectionPreviewFixture.preview_path ?? '', /^\/services\/[1-9][0-9]*\/builder\/sections\/[1-9][0-9]*\/preview\?revision=[1-9][0-9]*$/);
    assert.match(sectionPreviewFixture.capture_preview_path ?? '', /^\/services\/[1-9][0-9]*\/builder\/sections\/capture\?/);
    const capture = new URL(sectionPreviewFixture.capture_preview_path, fixtureOrigin);
    assert.equal(capture.origin, fixtureOrigin);
    assert.deepEqual([...capture.searchParams.keys()].sort(), ['format', 'page', 'position', 'source_hash', 'source_revision']);
    assert.equal(capture.searchParams.get('format'), 'preview');
    assert.match(capture.searchParams.get('source_hash') ?? '', /^[a-f0-9]{64}$/);
}
const inputs = ['bootstrap/app.php', 'src/Database/Database.php', 'src/Services/TemplateService.php', 'src/Services/BuilderService.php', 'src/View/StoreSavedQuoteView.php', 'src/View/SiteNavigationView.php', 'tests/Support/BuilderSocialLinksFixture.php', 'tests/Browser/render-screenshot-fixtures.php', 'tests/Browser/screenshot-workspace-contexts.php', 'tests/Browser/screenshot-store-catalog-contexts.php', 'tests/Browser/screenshot-builder-section-contexts.php', 'tests/Browser/screenshot-fixture-images.mjs', 'tests/Browser/ScreenshotCapture.mjs', 'tests/Browser/screenshot-inventory.mjs', 'public/assets/app.css', 'public/assets/customer-directory.css', 'public/assets/forum-home.css', 'public/assets/scenes/sitecritter-forum-conversations-v1-1536.webp', 'public/assets/scenes/sitecritter-statistics-guide-v1-512.webp', 'public/assets/scenes/sitecritter-statistics-guide-v1-1024.webp', 'public/assets/scenes/sitecritter-statistics-guide-v1-1536.webp', 'public/assets/store-estimates.css', 'public/assets/builder-sections.css', 'views/layouts/app.php', 'src/View/DefaultLayout.php', 'src/View/ArticleSourceImportView.php', 'src/View/StoreWorksheetRecoveryView.php', ...viewSourcePaths(inventory)]
    .map(path => ({ path, sha256: sha256(readFileSync(resolve(root, path))) }));
const catalogAssets = ['/assets/staff-template-library.css', '/assets/staff-template-library.js', '/assets/admin-catalog.js'];
inputs.push(...[...ownedSources, ...catalogAssets.map(asset => 'public' + asset)]
    .map(path => ({ path, sha256: sha256(readFileSync(resolve(root, path))) })));
const { chromium } = await import(process.env.PLAYWRIGHT_MODULE ? pathToFileURL(resolve(process.env.PLAYWRIGHT_MODULE)).href : 'playwright-core');
mkdirSync(output, { recursive: true });
const assetSource = 'tests/Browser/screenshot-local-assets.mjs';
inputs.push({ path: assetSource, sha256: sha256(readFileSync(resolve(root, assetSource))) });
const recorded = new Set(inputs.map(input => input.path));
for (const [pathname, asset] of uiAssets) {
    const path = 'public' + pathname;
    if (!recorded.has(path)) inputs.push({ path, sha256: sha256(asset.body) });
}
const result = { version: 1, revision, timestamp: new Date().toISOString(), scope: manifest.scope,
    source_inputs: inputs, source_manifest_sha256: sha256(JSON.stringify(inputs)), bootstrap_sha256: sha256(bootstrap),
    authentication: 'Explicit synthetic view roles; controller authorization/login are not exercised by this capture.',
    exclusions, templates: manifest.templates, screenshots: [], errors: [], limitations: [
        'No live NameSilo, billing, mail, hosting, TLS, DNS or control transport acceptance.',
        'Screen captures do not prove functional correctness; existing controller/browser tests remain separate.',
        'Seeded source templates only. Private administrator-created runtime templates are not loaded.',
        'One deterministic default state per GET route and PHP view; not every possible conditional/error/permission state.',
        'No visual baseline is accepted or updated automatically.',
        'Support screens use an unassigned staff inbox and an unconfigured Builder widget. No support API is contacted.',
    ] };
let browser;
try {
    browser = await chromium.launch({ executablePath: process.env.CHROMIUM_BIN || '/usr/bin/chromium', headless: true });
    result.browser = browser.version();
    for (const entry of manifest.entries) for (const [viewport, size] of Object.entries({ desktop: { width: 1440, height: 1000 }, mobile: { width: 390, height: 844 } })) {
        const record = { ...entry, viewport, ...size, revision, timestamp: new Date().toISOString(), errors: [], missing_assets: [] };
        const context = await browser.newContext({ viewport: size, deviceScaleFactor: 1, locale: 'en-US', timezoneId: 'UTC', reducedMotion: 'reduce', serviceWorkers: 'block' });
        try {
            await context.addInitScript(() => {
                const OriginalDate = Date;
                globalThis.Date = class extends OriginalDate {
                    constructor(...args) { super(...(args.length ? args : ['2026-10-27T00:00:00Z'])); }
                    static now() { return new OriginalDate('2026-10-27T00:00:00Z').getTime(); }
                };
            });
            const page = await context.newPage();page.setDefaultTimeout(10000);
            page.on('pageerror', e => record.errors.push(`pageerror: ${e.message}`));
            page.on('console', m => { if (m.type() === 'error') record.errors.push(`console: ${m.text()}`); });
            await context.route('**/*', async route => {
                const request = route.request(), url = new URL(request.url());
                if (request.method() !== 'GET') { record.errors.push('Blocked non-GET request');return route.abort(); }
                if (fixtureImages.has(url.href)) return route.fulfill(fixtureImages.get(url.href));
                if (url.origin === fixtureOrigin && fixtureImages.has(url.pathname + url.search)) return route.fulfill(fixtureImages.get(url.pathname + url.search));
                const asset = localUiResponse(uiAssets, fixtureOrigin, url, request.resourceType());
                if (asset) return route.fulfill(asset);
                if (uiAssets.has(url.pathname)) {
                    record.errors.push('Unexpected asset origin or request type for ' + url.pathname);
                    return route.abort();
                }
                const support = supportRead(entry, request, fixtureOrigin);
                if (support) return route.fulfill({json: support});
                if (url.href === `${fixtureOrigin}/screen/${entry.id}`) return route.fulfill({ contentType: 'text/html', body: pages.get(entry.id) });
                if (entry.route === '/designs/{key}/review' && designPreview && request.resourceType() === 'document'
                    && url.href === fixtureOrigin + '/designs/flowers/preview') {
                    return route.fulfill({contentType: 'text/html', body: pages.get(designPreview.id)});
                }
                if (previewFixture && request.resourceType() === 'document') {
                    const preview = fixtureOrigin + previewFixture.preview_path;
                    const editor = entry.route === '/services/{id}/builder/pages/{pageId}';
                    const dashboard = entry.route === '/dashboard' && url.href === preview
                        + '?embedded=1&reviewed_revision=' + previewFixture.reviewed_revision + '&preview_from=dashboard';
                    const savedPage = entry.id === 'state-saved-pages-cards' && url.href === preview
                        + '?embedded=1&reviewed_revision=' + previewFixture.reviewed_revision + '&preview_from=pages';
                    if (url.href === preview || (editor && url.href === preview + '?embedded=1') || dashboard || savedPage) {
                        return route.fulfill({ contentType: 'text/html', body: pages.get(previewFixture.id) });
                    }
                }
                if (sectionPreviewFixture && request.resourceType() === 'document' &&
                    [sectionPreviewFixture.preview_path, sectionPreviewFixture.capture_preview_path].some(path => url.href === `${fixtureOrigin}${path}`)) {
                    return route.fulfill({ contentType: 'text/html', body: pages.get(sectionPreviewFixture.id) });
                }
                if (url.origin === fixtureOrigin && url.pathname === '/assets/store-variant-batch.css') return route.fulfill({ contentType: 'text/css', body: readFileSync(resolve(root, 'public/assets/store-variant-batch.css')) });
                if (url.origin === fixtureOrigin && url.pathname === '/assets/admin-overview.css') return route.fulfill({contentType:'text/css', body:readFileSync(resolve(root, 'public' + url.pathname))});
                if (url.origin === fixtureOrigin && url.pathname === '/assets/customer-directory.css') return route.fulfill({ contentType: 'text/css', body: readFileSync(resolve(root, 'public/assets/customer-directory.css')) });
                if (url.origin === fixtureOrigin && catalogAssets.includes(url.pathname)) {
                    return route.fulfill({
                        contentType: url.pathname.endsWith('.css') ? 'text/css' : 'text/javascript',
                        body: readFileSync(resolve(root, 'public' + url.pathname)),
                    });
                }
                if (url.origin === fixtureOrigin && url.pathname === '/assets/store-estimates.css') return route.fulfill({ contentType: 'text/css', body: readFileSync(resolve(root, 'public/assets/store-estimates.css')) });
                if (url.origin === fixtureOrigin && url.pathname === '/assets/store-quote-options.css') return route.fulfill({ contentType: 'text/css', body: readFileSync(resolve(root, 'public/assets/store-quote-options.css')) });
                if (url.origin === fixtureOrigin && url.pathname === '/assets/store-catalog-publication.css') return route.fulfill({ contentType: 'text/css', body: readFileSync(resolve(root, 'public/assets/store-catalog-publication.css')) });
                if (url.origin === fixtureOrigin && url.pathname === '/assets/dashboard-order-progress.css') return route.fulfill({contentType:'text/css', body:readFileSync(resolve(root, 'public' + url.pathname))});
                if (url.origin === fixtureOrigin && url.pathname === '/assets/dashboard-order-progress.js') return route.fulfill({contentType:'text/javascript', body:readFileSync(resolve(root, 'public' + url.pathname))});
                if (url.origin === fixtureOrigin && url.pathname === '/assets/dashboard-recent-pages.css') return route.fulfill({contentType:'text/css', body:readFileSync(resolve(root, 'public' + url.pathname))});
                if (url.origin === fixtureOrigin && url.pathname === '/assets/dashboard-billing.css') return route.fulfill({contentType:'text/css', body:readFileSync(new URL('../../public/assets/dashboard-billing.css', import.meta.url))});
                if (url.origin === fixtureOrigin && url.pathname === '/assets/first-homepage.css') return route.fulfill({contentType:'text/css', body:readFileSync(resolve(root, 'public' + url.pathname))});
                if (url.origin === fixtureOrigin && url.pathname === '/assets/media-descriptions.css') return route.fulfill({ contentType: 'text/css', body: readFileSync(resolve(root, 'public/assets/media-descriptions.css')) });
                if (url.origin === fixtureOrigin && url.pathname === '/assets/site-connection.css') return route.fulfill({ contentType: 'text/css', body: readFileSync(resolve(root, 'public/assets/site-connection.css')) });
                if (url.origin === fixtureOrigin && url.pathname === '/assets/article-body.css') return route.fulfill({ contentType: 'text/css', body: readFileSync(resolve(root, 'public/assets/article-body.css')) });
                if (url.origin === fixtureOrigin && url.pathname === '/assets/member-downloads.css') return route.fulfill({ contentType: 'text/css', body: readFileSync(resolve(root, 'public/assets/member-downloads.css')) });
                if (url.origin === fixtureOrigin && url.pathname === '/assets/paid-member-workspace.css') return route.fulfill({ contentType: 'text/css', body: readFileSync(resolve(root, 'public/assets/paid-member-workspace.css')) });
                if (url.origin === fixtureOrigin && url.pathname === '/assets/forum-home.css') return route.fulfill({ contentType: 'text/css', body: readFileSync(resolve(root, 'public/assets/forum-home.css')) });
                if (url.origin === fixtureOrigin && url.pathname === '/assets/public-showcase.css') return route.fulfill({contentType:'text/css', body:readFileSync(resolve(root, 'public' + url.pathname))});
                if (url.origin === fixtureOrigin && url.pathname === '/assets/public-showcase.js') return route.fulfill({contentType:'text/javascript', body:readFileSync(resolve(root, 'public' + url.pathname))});
                if (url.origin === fixtureOrigin && url.pathname === '/assets/builder-sections.css') return route.fulfill({ contentType: 'text/css', body: readFileSync(resolve(root, 'public/assets/builder-sections.css')) });
                if (url.origin === fixtureOrigin && ['/assets/panel-product.css', '/assets/block-studio.css', '/assets/media-library.css'].includes(url.pathname)) return route.fulfill({ contentType: 'text/css', body: readFileSync(resolve(root, 'public' + url.pathname)) });
                if (url.origin === fixtureOrigin && ['/assets/sitecritter-guide-mascot.webp', '/assets/scenes/sitecritter-builder-scene-v1-640.webp', '/assets/scenes/sitecritter-media-scene-v1-640.webp', '/assets/scenes/sitecritter-release-scene-v1-640.webp'].includes(url.pathname)) return route.fulfill({ contentType: 'image/webp', body: readFileSync(resolve(root, 'public' + url.pathname)) });
                if (url.origin === fixtureOrigin && /^\/assets\/scenes\/sitecritter-(?:builder|guide|workshop)-red-v2-(?:512|1024|1536)\.webp$/.test(url.pathname)) return route.fulfill({contentType:'image/webp',body:readFileSync(resolve(root, 'public' + url.pathname))});
                if (url.origin === fixtureOrigin && url.pathname === '/assets/scenes/sitecritter-forum-conversations-v1-1536.webp') return route.fulfill({contentType:'image/webp',body:readFileSync(resolve(root, 'public' + url.pathname))});
                if (url.origin === fixtureOrigin && /^\/assets\/scenes\/sitecritter-statistics-guide-v1-(?:512|1024|1536)\.webp$/.test(url.pathname)) return route.fulfill({contentType:'image/webp',body:readFileSync(resolve(root, 'public' + url.pathname))});
                if (url.origin === fixtureOrigin && url.pathname === '/assets/app.css') return route.fulfill({ contentType: 'text/css', body: readFileSync(resolve(root, 'public/assets/app.css')) });
                if (url.href === 'https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css') return route.fulfill({ contentType: 'text/css', body: bootstrap });
                if (url.href === `${fixtureOrigin}/favicon.ico`) return route.fulfill({ status: 204 });
                if (url.origin === fixtureOrigin && (/^\/assets\/builder-demos\/(stay|table|studio)-hero\.webp$/.test(url.pathname)
                    || /^\/assets\/scenes\/sitecritter-breakthrough-red-v1-(512|1024|1536)\.webp$/.test(url.pathname))) {
                    return route.fulfill({contentType:'image/webp', body:readFileSync(resolve(root, 'public' + url.pathname))});
                }
                record.missing_assets.push(url.href);return route.abort();
            });
            const response = await page.goto(`${fixtureOrigin}/screen/${entry.id}`, { waitUntil: 'networkidle', timeout: 15000 });
            assert.equal(response.status(), 200);
            if (entry.route === '/designs/{key}/review') await page.waitForSelector('main[data-ready]');
            await page.addStyleTag({ content: '*,*::before,*::after{animation:none!important;transition:none!important;caret-color:transparent!important;scroll-behavior:auto!important}' });
            if (entry.route === '/dashboard' && previewFixture?.reviewed_revision) {
                // The cover loads only when visible. A full-page screenshot must not capture its loading state.
                await page.locator('.dashboard-recent-cover').scrollIntoViewIfNeeded();
                await page.locator('.dashboard-recent-expand').waitFor({state: 'visible', timeout: 10000});
                await page.evaluate(() => window.scrollTo(0, 0));
            }
            if (entry.id === 'state-saved-pages-cards') {
                await page.locator('.directory-cover').scrollIntoViewIfNeeded();
                await page.locator('button.directory-preview').waitFor({state: 'visible', timeout: 10000});
                await page.evaluate(() => window.scrollTo(0, 0));
            }
            record.layout = await inspectRenderedPage(page);
            assert.ok(record.layout.text_length > 20 && record.layout.body_height > 50 && record.layout.headings > 0, 'Blank or visibly broken load');
            assert.equal(record.layout.broken_images, 0);
            assert.equal(record.errors.length, 0, 'Browser page/console error');assert.equal(record.missing_assets.length, 0, 'Missing or unexpected external asset');
            const png = `${entry.id}-${viewport}.png`;
            await page.screenshot({ path: resolve(output, png), fullPage: true, animations: 'disabled', timeout: 15000 });
            const digest = sha256(readFileSync(resolve(output, png)));
            record.png = png;record.png_sha256 = digest;
        } catch (error) { record.errors.push(error.message); }
        finally {
            try { await context.close(); }
            catch (error) { record.errors.push(`context-cleanup: ${error.message}`); }
            result.screenshots.push(record);
            if (record.errors.length) result.errors.push({ id: entry.id, viewport, errors: record.errors, missing_assets: record.missing_assets });
        }
    }
} catch (error) {
    result.errors.push({ stage: 'browser-launch-or-session', error: error.message });
} finally {
    if (browser) {
        try { await browser.close(); }
        catch (error) { result.errors.push({ stage: 'browser-cleanup', error: error.message }); }
    }
    writeFileSync(resolve(output, 'manifest.json'), JSON.stringify(result, null, 2) + '\n');
    const lines = ['# SiteCritter screenshot run', '', `Revision: \`${revision}\`; capture started ${result.timestamp}.`, '',
        `Actual browser rendering of synthetic fixtures; ${result.screenshots.filter(s => s.png && s.png_sha256).length} images, ${result.errors.length} failures.`, '',
        ...result.limitations.map(s => `- ${s}`), '', '| Screen / route / template | Viewport | Result |', '| --- | --- | --- |',
        ...result.screenshots.map(s => `| ${s.id}: ${s.template_name || s.route} ${s.slug || ''} | ${s.viewport} | ${s.png && s.png_sha256 ? `[PNG](${s.png})${s.errors.length ? `; FAILED: ${s.errors.join('; ')}` : ''}` : `FAILED: ${s.errors.join('; ')}`} |`), '',
        'Action routes excluded from navigation:', '', ...exclusions.map(e => `- ${e.method} \`${e.route}\`: ${e.reason}`)];
    writeFileSync(resolve(output, 'README.md'), lines.join('\n') + '\n');
}
assert.equal(result.errors.length, 0, `Screenshot capture failed; see ${output}/manifest.json`);
assert.equal(result.screenshots.length, manifest.entries.length * 2);
console.log(JSON.stringify({ screenshots: result.screenshots.length, routes: manifest.routes.length, templates: manifest.templates.length, excluded_actions: exclusions.length, revision, failures: result.errors.length }));
