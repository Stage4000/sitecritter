// Offline build. Run from the repository root with the same Chromium as the
// Builder browser suite. Only --write replaces the checked-in preview assets.
import assert from 'node:assert/strict';
import {execFileSync} from 'node:child_process';
import {createHash} from 'node:crypto';
import {copyFileSync, mkdirSync, mkdtempSync, readFileSync, rmSync, writeFileSync} from 'node:fs';
import {tmpdir} from 'node:os';
import {join, resolve} from 'node:path';
import {fileURLToPath, pathToFileURL} from 'node:url';

const {chromium} = await import(process.env.PLAYWRIGHT_MODULE
    ? pathToFileURL(resolve(process.env.PLAYWRIGHT_MODULE)).href : 'playwright-core');
const root = fileURLToPath(new URL('../../', import.meta.url));
const images = join(root, 'public/assets/builder-demos');
const scratch = mkdtempSync(join(tmpdir(), 'sc-block-preview-'));
const columns = 6, rows = 8, width = 384, height = 240;
const count = columns * rows;
const inputs = join(scratch, 'documents');
const manifest = {version: 1, columns, rows, width, height, sheets: []};
const write = process.argv.includes('--write');
let browser;

async function capture(page, [id, entry]) {
    const html = readFileSync(join(inputs, entry.index + '.html'), 'utf8');
    await page.setContent(html);
    const block = page.locator('[data-builder-block]');
    assert.equal(await block.count(), 1, id);
    assert.equal(await block.getAttribute('data-layout'), id);
    await block.evaluate(async element => {
        const photos = [...element.querySelectorAll('img')];
        for (const photo of photos) photo.loading = 'eager';
        await document.fonts.ready;
        await Promise.all(photos.map(photo => photo.decode()));
    });
    const png = await block.screenshot({animations: 'disabled', timeout: 10000});
    return png.toString('base64');
}

try {
    mkdirSync(inputs);
    const entries = Object.entries(JSON.parse(execFileSync(process.env.PHP_BINARY || 'php', [
        'tests/Browser/render-block-previews.php', inputs,
    ], {cwd: root, encoding: 'utf8', maxBuffer: 4 * 1024 * 1024})));
    assert.ok(entries.length > 0);
    browser = await chromium.launch({executablePath: process.env.CHROMIUM_BIN || '/usr/bin/chromium'});
    const context = await browser.newContext({
        viewport: {width: 1200, height: 1600}, deviceScaleFactor: width / 1200,
        locale: 'en-US', colorScheme: 'light', reducedMotion: 'reduce',
        javaScriptEnabled: false, serviceWorkers: 'block',
    });
    const blocked = [];
    await context.route('**/*', route => {
        const request = route.request();
        const match = /^https:\/\/platform\.example\.test\/assets\/builder-demos\/([a-z0-9-]+\.webp)$/.exec(request.url());
        if (!match || request.method() !== 'GET' || request.resourceType() !== 'image') {
            blocked.push(request.url());
            return route.abort();
        }
        return route.fulfill({path: join(images, match[1]), contentType: 'image/webp'});
    });
    const pages = await Promise.all(Array.from({length: 4}, () => context.newPage()));
    const composer = await context.newPage();
    for (let start = 0; start < entries.length; start += count) {
        const group = entries.slice(start, start + count);
        const tiles = [];
        for (let i = 0; i < group.length; i += pages.length) {
            tiles.push(...await Promise.all(group.slice(i, i + pages.length)
                .map((entry, index) => capture(pages[index], entry))));
        }
        assert.deepEqual(blocked, [], 'All preview resources must be bundled');
        const result = await composer.evaluate(async ({tiles, width, height, columns, rows}) => {
            const sheet = document.createElement('canvas');
            sheet.width = columns * width;
            sheet.height = rows * height;
            const ctx = sheet.getContext('2d');
            ctx.fillStyle = '#fff';
            ctx.fillRect(0, 0, sheet.width, sheet.height);
            ctx.imageSmoothingQuality = 'high';
            for (const [index, data] of tiles.entries()) {
                const image = new Image();
                image.src = 'data:image/png;base64,' + data;
                await image.decode();
                const scale = Math.min(width / image.width, height / image.height);
                const w = Math.round(image.width * scale), h = Math.round(image.height * scale);
                const x = (index % columns) * width + Math.floor((width - w) / 2);
                const y = Math.floor(index / columns) * height + Math.floor((height - h) / 2);
                ctx.drawImage(image, x, y, w, h);
            }
            return sheet.toDataURL('image/webp', .88);
        }, {tiles, width, height, columns, rows});
        assert.ok(result.startsWith('data:image/webp;base64,'));
        const bytes = Buffer.from(result.split(',')[1], 'base64');
        const file = 'block-layouts-' + (manifest.sheets.length + 1) + '.webp';
        writeFileSync(join(scratch, file), bytes);
        const sha256 = createHash('sha256').update(bytes).digest('hex');
        manifest.sheets.push({file, sha256, designs: group.map(([id, entry]) => [id, entry.fingerprint])});
        console.log(file, group.length, bytes.length);
    }
    if (write) {
        for (const {file} of manifest.sheets) copyFileSync(join(scratch, file), join(images, file));
        writeFileSync(join(root, 'config/builder-block-previews.json'), JSON.stringify(manifest, null, 2) + '\n');
    }
    console.log(entries.length, 'authored block previews', write ? 'written' : 'checked');
} finally {
    await browser?.close();
    rmSync(scratch, {recursive: true, force: true});
}
