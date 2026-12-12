import assert from 'node:assert/strict';
import { readFileSync, writeFileSync, existsSync } from 'node:fs';
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import { sourceInventory, validateCoverage, sha256 } from './screenshot-inventory.mjs';
import { loadFixtureImages } from './screenshot-owned-images.mjs';

// Deliberately runs without a browser, socket, network, CSS download or login.
const root = resolve(dirname(fileURLToPath(import.meta.url)), '../..');
const fixtureDir = process.env.SCREENSHOT_FIXTURE_DIR;
assert.ok(fixtureDir, 'Set SCREENSHOT_FIXTURE_DIR to generated synthetic HTML inputs');
const report = { version: 1, revision: process.env.SCREENSHOT_SOURCE_REVISION, timestamp: new Date().toISOString(),
    stage: 'synthetic-html-inventory', captures: 0, capture_stage: 'unrun', errors: [], screens: [], exclusions: [], templates: [] };
assert.match(report.revision || '', /^[a-f0-9]{40}$/, 'Explicit source revision required');
const reportPath = resolve(fixtureDir, 'coverage.json');
assert.ok(!existsSync(reportPath), 'Never overwrite a previous inventory report');
try {
    const inventory = sourceInventory(root);
    const manifest = JSON.parse(readFileSync(resolve(fixtureDir, 'manifest.json'), 'utf8'));
    loadFixtureImages(manifest, fixtureDir);
    report.image_assets = manifest.image_assets ?? [];
    report.exclusions = validateCoverage(inventory, manifest);
    for (const entry of manifest.entries) {
        const html = readFileSync(resolve(fixtureDir, entry.file));
        assert.equal(sha256(html), entry.sha256, `Rendered input drift: ${entry.id}`);
        assert.ok(html.length > 100, `Empty rendered input: ${entry.id}`);
    }
    report.templates = manifest.templates;report.screens = manifest.entries;
    report.expected_capture_count = manifest.entries.length * 2;
    const ownedSources = manifest.owned_fixture_sources ?? [];
    assert.ok(Array.isArray(ownedSources) && ownedSources.length <= 16 && ownedSources.every(path => typeof path === 'string' && /^(?:tests\/Browser\/screenshot-[a-z0-9-]+\.(php|mjs)|public\/assets\/[a-z0-9-]+\.css)$/.test(path)), 'Require bounded repository fixture sources');
    report.source_inputs = [...ownedSources, 'bootstrap/app.php', 'src/Database/Database.php', 'src/Services/TemplateService.php', 'src/Services/BuilderService.php', 'src/View/StoreSavedQuoteView.php', 'src/View/SiteNavigationView.php',
        'tests/Support/BuilderSocialLinksFixture.php', 'tests/Browser/render-screenshot-fixtures.php', 'tests/Browser/screenshot-workspace-contexts.php', 'tests/Browser/screenshot-store-catalog-contexts.php', 'tests/Browser/screenshot-site-connection-contexts.php', 'tests/Browser/screenshot-store-stock-count-contexts.php', 'tests/Browser/screenshot-forum-thread-version-contexts.php', 'tests/Browser/screenshot-fixture-images.mjs', ...[...inventory.views, ...(inventory.partials || [])].map(v => `views/${v}.php`)]
        .map(path => ({ path, sha256: sha256(readFileSync(resolve(root, path))) }));
    const sectionSource = 'tests/Browser/screenshot-builder-section-contexts.php';
    report.source_inputs.push({ path: sectionSource, sha256: sha256(readFileSync(resolve(root, sectionSource))) });
} catch (error) { report.errors.push(error.message); }
finally { writeFileSync(reportPath, JSON.stringify(report, null, 2) + '\n', { flag: 'wx' }); }
assert.equal(report.errors.length, 0, `Screenshot input coverage failed; see ${reportPath}`);
console.log(JSON.stringify({ stage: report.stage, screens: report.screens.length, templates: report.templates.length,
    template_pages: report.screens.filter(e => e.kind === 'template').length, excluded_actions: report.exclusions.length,
    expected_captures: report.expected_capture_count, actual_captures: 0, capture_stage: 'unrun' }));

