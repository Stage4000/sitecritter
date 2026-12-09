import { test } from 'node:test';
import assert from 'node:assert/strict';
import { mkdtempSync, writeFileSync, readFileSync, rmSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { dirname, resolve, join } from 'node:path';
import { fileURLToPath } from 'node:url';
import { spawnSync } from 'node:child_process';
import { sourceInventory, sha256, isHtmlRoute } from './screenshot-inventory.mjs';

const root = resolve(dirname(fileURLToPath(import.meta.url)), '../..');
const actual = sourceInventory(root);
function fixture(directory) {
    const entries = [], templates = [];
    const save = metadata => {
        const id = `fixture-${entries.length}`, html = '<!doctype html><html><body><h1>Synthetic inventory test input</h1><p>This is not a rendered PHP screen or screenshot.</p></body></html>';
        writeFileSync(join(directory, `${id}.html`), html);
        entries.push({ id, file: `${id}.html`, sha256: sha256(html), status: 'synthetic-rendered-fixture', role: 'public', ...metadata });
    };
    actual.routes.filter(isHtmlRoute).forEach(({ route }) => {
        const metadata = { kind: 'route', route };
        if (route === '/services/{id}/builder/pages/{pageId}/preview') {
            metadata.preview_path = '/services/10/builder/pages/1/preview';
        }
        if (route === '/services/{id}/builder/sections/{sectionId}/preview') {
            metadata.preview_path = '/services/10/builder/sections/1/preview?revision=1';
            metadata.capture_preview_path = '/services/10/builder/sections/capture?page=1&position=0&source_revision=1&source_hash=' + 'a'.repeat(64) + '&format=preview';
        }
        save(metadata);
    });
    actual.views.forEach(view => save({ kind: 'error', view }));
    actual.templateNames.forEach((name, index) => {
        templates.push({ id: index + 1, name, page_count: 1 });
        save({ kind: 'template', template_id: index + 1, template_name: name, slug: 'home' });
    });
    const manifest = { version: 1, rendered_partials: actual.partials, routes: actual.routes.filter(isHtmlRoute).map(r => r.route), templates, entries };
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
        const manifest = fixture(directory);const result = run(directory);assert.equal(result.status, 0, result.stderr);
        const before = readFileSync(join(directory, 'coverage.json'), 'utf8'), report = JSON.parse(before);
        assert.equal(report.captures, 0);assert.equal(report.capture_stage, 'unrun');assert.equal(report.errors.length, 0);
        assert.deepEqual(report.templates, manifest.templates);assert.equal(report.exclusions.length, actual.routes.filter(r => !isHtmlRoute(r)).length);assert.equal(report.revision, 'a'.repeat(40));
        assert.deepEqual(report.exclusions.filter(r => r.status === 'excluded-binary-download').map(r => r.route).sort(), [
            '/my-access/{portalKey}/downloads/{assetId}',
            '/my-access/{portalKey}/pages/{pageId}/attachments/{generation}',
            '/services/{id}/builder/published-zip',
        ]);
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
            writeFileSync(css, '/* Bootstrap  v5.3.3 synthetic diagnostic marker, no actual stylesheet */');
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

// These adapters do not import Playwright, launch a browser or produce images.
// Temporary byte files test successful write/hash accounting only, then are deleted.
const fakeCaptureModule = `
import { writeFileSync } from 'node:fs';
const mode = process.env.FAKE_CAPTURE_MODE;
const events = { contexts: 0, closed: 0, browserClosed: false };
export const chromium = { launch: async () => ({
    version: () => 'synthetic-no-browser',
    newContext: async () => {
        events.contexts++;
        return {
            addInitScript: async () => {}, route: async () => {},
            newPage: async () => ({
                setDefaultTimeout() {}, on() {},
                goto: async () => ({ status: () => 200 }), addStyleTag: async () => {},
                evaluate: async () => ({ body_height: 100, body_width: 100, headings: 1, broken_images: 0, text_length: 100 }),
                screenshot: async ({ path }) => {
                    if (mode === 'missing-file') return;
                    writeFileSync(path, 'synthetic diagnostic bytes; not a PNG or screenshot');
                    if (mode === 'partial-write' || mode === 'capture-and-close') throw new Error('synthetic screenshot failure');
                },
            }),
            close: async () => { events.closed++;if (mode === 'context-close' || mode === 'capture-and-close') throw new Error('synthetic context close failure'); },
        };
    },
    close: async () => { events.browserClosed = true;writeFileSync(process.env.FAKE_CAPTURE_EVENTS, JSON.stringify(events)); },
}) };
`;
function fakeCapture(mode, inspect) {
    const directory = mkdtempSync(join(tmpdir(), 'sc-capture-accounting-'));
    try {
        const inputs = fixture(directory), css = join(directory, 'fixture.css'), module = join(directory, 'fake-playwright.mjs'), output = join(directory, 'capture'), events = join(directory, 'events.json');
        writeFileSync(css, '/* Bootstrap  v5.3.3 synthetic diagnostic marker, not actual styling */');
        writeFileSync(module, fakeCaptureModule);
        const result = spawnSync(process.execPath, [resolve(root, 'tests/Browser/ScreenshotCapture.mjs')], {
            env: { ...process.env, SCREENSHOT_FIXTURE_DIR: directory, SCREENSHOT_SOURCE_REVISION: 'a'.repeat(40),
                SCREENSHOT_OUTPUT_DIR: output, SCREENSHOT_BOOTSTRAP_CSS: css, PLAYWRIGHT_MODULE: module,
                FAKE_CAPTURE_MODE: mode, FAKE_CAPTURE_EVENTS: events }, encoding: 'utf8', timeout: 10000,
        });
        inspect({ result, expected: inputs.entries.length * 2, report: JSON.parse(readFileSync(join(output, 'manifest.json'), 'utf8')),
            index: readFileSync(join(output, 'README.md'), 'utf8'), events: JSON.parse(readFileSync(events, 'utf8')), output });
    } finally { rmSync(directory, { recursive: true, force: true }); }
}
test('Rejected screenshots and missing hash inputs never count or link partial files as captures', () => {
    for (const mode of ['partial-write', 'missing-file']) fakeCapture(mode, ({ result, expected, report, index, events }) => {
        assert.notEqual(result.status, 0);assert.equal(report.screenshots.length, expected);assert.equal(report.errors.length, expected);
        assert.ok(report.screenshots.every(s => !s.png && !s.png_sha256 && s.errors.length === 1));
        assert.match(index, /0 images/);assert.ok(!index.includes('[PNG]('));
        assert.equal(events.contexts, expected);assert.equal(events.closed, expected);assert.equal(events.browserClosed, true);
    });
});
test('Context cleanup errors retain every screen and both capture and cleanup diagnostics', () => {
    fakeCapture('capture-and-close', ({ result, expected, report, index, events }) => {
        assert.notEqual(result.status, 0);assert.equal(report.screenshots.length, expected);assert.equal(report.errors.length, expected);
        for (const record of report.screenshots) {
            assert.equal(record.errors.length, 2);assert.match(record.errors[0], /synthetic screenshot failure/);
            assert.match(record.errors[1], /context-cleanup: synthetic context close failure/);assert.equal(record.png, undefined);
        }
        assert.ok(report.errors.every(e => e.errors.length === 2));assert.match(index, /0 images/);assert.ok(!index.includes('[PNG]('));
        assert.match(index, /context-cleanup/);assert.equal(events.closed, expected);assert.equal(events.browserClosed, true);
    });
});
test('Verified byte output retains its link but cleanup failure stays visible and the run fails', () => {
    fakeCapture('context-close', ({ result, expected, report, index, output }) => {
        assert.notEqual(result.status, 0);assert.equal(report.screenshots.length, expected);assert.equal(report.errors.length, expected);
        for (const record of report.screenshots) {
            assert.equal(record.png_sha256, sha256(readFileSync(join(output, record.png))));
            assert.equal(record.errors.length, 1);assert.match(record.errors[0], /context-cleanup/);
        }
        assert.ok(index.includes(`${expected} images`));assert.equal((index.match(/\[PNG\]/g) || []).length, expected);
        assert.equal((index.match(/; FAILED: context-cleanup/g) || []).length, expected);
    });
});
test('Successful fake byte writes are counted only after screenshot and hash reads complete', () => {
    fakeCapture('success', ({ result, expected, report, index, output }) => {
        assert.equal(result.status, 0, result.stderr);assert.equal(report.screenshots.length, expected);assert.equal(report.errors.length, 0);
        for (const record of report.screenshots) assert.equal(record.png_sha256, sha256(readFileSync(join(output, record.png))));
        assert.ok(index.includes(`${expected} images, 0 failures`));assert.ok(!index.includes('FAILED:'));
    });
});

