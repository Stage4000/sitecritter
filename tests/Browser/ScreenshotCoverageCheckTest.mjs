import { test } from 'node:test';
import assert from 'node:assert/strict';
import { mkdtempSync, writeFileSync, readFileSync, rmSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { dirname, resolve, join } from 'node:path';
import { fileURLToPath } from 'node:url';
import { spawnSync } from 'node:child_process';
import { sourceInventory, sha256 } from './screenshot-inventory.mjs';

const root = resolve(dirname(fileURLToPath(import.meta.url)), '../..');
const actual = sourceInventory(root);
function fixture(directory) {
    const entries = [], templates = [];
    const save = metadata => {
        const id = `fixture-${entries.length}`, html = '<!doctype html><html><body><h1>Synthetic inventory test input</h1><p>This is not a rendered PHP screen or screenshot.</p></body></html>';
        writeFileSync(join(directory, `${id}.html`), html);
        entries.push({ id, file: `${id}.html`, sha256: sha256(html), status: 'synthetic-rendered-fixture', role: 'public', ...metadata });
    };
    actual.routes.filter(r => r.method === 'GET').forEach(r => save({ kind: 'route', route: r.route }));
    actual.views.forEach(view => save({ kind: 'error', view }));
    actual.templateNames.forEach((name, index) => {
        templates.push({ id: index + 1, name, page_count: 1 });
        save({ kind: 'template', template_id: index + 1, template_name: name, slug: 'home' });
    });
    const manifest = { version: 1, routes: actual.routes.filter(r => r.method === 'GET').map(r => r.route), templates, entries };
    writeFileSync(join(directory, 'manifest.json'), JSON.stringify(manifest));return manifest;
}
function run(directory) {
    return spawnSync(process.execPath, [resolve(root, 'tests/Browser/ScreenshotCoverageCheck.mjs')], {
        env: { ...process.env, SCREENSHOT_FIXTURE_DIR: directory, SCREENSHOT_SOURCE_REVISION: 'a'.repeat(40) }, encoding: 'utf8', timeout: 10000,
    });
}
test('Inventory-only report explicitly records zero captures and refuses overwriting its evidence', () => {
    const directory = mkdtempSync(join(tmpdir(), 'sc-coverage-'));
    try {
        fixture(directory);const result = run(directory);assert.equal(result.status, 0, result.stderr);
        const before = readFileSync(join(directory, 'coverage.json'), 'utf8'), report = JSON.parse(before);
        assert.equal(report.captures, 0);assert.equal(report.capture_stage, 'unrun');assert.equal(report.errors.length, 0);
        assert.equal(report.templates.length, 8);assert.equal(report.exclusions.length, 43);assert.equal(report.revision, 'a'.repeat(40));
        assert.notEqual(run(directory).status, 0);assert.equal(readFileSync(join(directory, 'coverage.json'), 'utf8'), before);
    } finally { rmSync(directory, { recursive: true, force: true }); }
});
test('Omitted source coverage and tampered input bytes produce a durable failing report', () => {
    for (const kind of ['missing-page', 'changed-html', 'missing-file', 'malformed-manifest']) {
        const directory = mkdtempSync(join(tmpdir(), 'sc-coverage-'));
        try {
            const manifest = fixture(directory);
            if (kind === 'missing-page') { manifest.entries.shift();writeFileSync(join(directory, 'manifest.json'), JSON.stringify(manifest)); }
            else if (kind === 'changed-html') writeFileSync(join(directory, manifest.entries[0].file), 'tampered');
            else if (kind === 'missing-file') rmSync(join(directory, manifest.entries[0].file));
            else writeFileSync(join(directory, 'manifest.json'), '{');
            assert.notEqual(run(directory).status, 0);
            const report = JSON.parse(readFileSync(join(directory, 'coverage.json'), 'utf8'));
            assert.equal(report.errors.length, 1);assert.equal(report.captures, 0);assert.equal(report.capture_stage, 'unrun');
        } finally { rmSync(directory, { recursive: true, force: true }); }
    }
});

test('Fake launch and cleanup failures retain diagnostic manifests without running a browser', () => {
    for (const failure of ['launch', 'cleanup']) {
        const directory = mkdtempSync(join(tmpdir(), 'sc-capture-diagnostics-'));
        try {
            fixture(directory);
            const css = join(directory, 'fixture.css'), module = join(directory, 'fake-playwright.mjs'), output = join(directory, 'capture');
            // Synthetic module and marker exercise failure reporting only; these are
            // never used for image capture or presented as real asset/browser acceptance.
            writeFileSync(css, '/* Bootstrap v5.3.3 synthetic diagnostic marker, no actual stylesheet */');
            writeFileSync(module, failure === 'launch'
                ? "export const chromium={launch:async()=>{throw new Error('synthetic launch failure')}};"
                : "export const chromium={launch:async()=>({version:()=> 'synthetic-no-browser',newContext:async()=>{throw new Error('synthetic session failure')},close:async()=>{throw new Error('synthetic cleanup failure')}})};");
            const result = spawnSync(process.execPath, [resolve(root, 'tests/Browser/ScreenshotCapture.mjs')], {
                env: { ...process.env, SCREENSHOT_FIXTURE_DIR: directory, SCREENSHOT_SOURCE_REVISION: 'a'.repeat(40),
                    SCREENSHOT_OUTPUT_DIR: output, SCREENSHOT_BOOTSTRAP_CSS: css, PLAYWRIGHT_MODULE: module }, encoding: 'utf8', timeout: 10000,
            });
            assert.notEqual(result.status, 0);
            const report = JSON.parse(readFileSync(join(output, 'manifest.json'), 'utf8'));
            assert.equal(report.screenshots.length, 0);assert.equal(report.errors.length, failure === 'launch' ? 1 : 2);
            assert.equal(report.errors[0].stage, 'browser-launch-or-session');
            if (failure === 'cleanup') assert.equal(report.errors[1].stage, 'browser-cleanup');
            assert.match(readFileSync(join(output, 'README.md'), 'utf8'), /0 images/);
        } finally { rmSync(directory, { recursive: true, force: true }); }
    }
});
