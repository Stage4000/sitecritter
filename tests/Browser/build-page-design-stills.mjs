// Render unsaved fixture pages with the suite's local PHP and Chromium.
// Pass design keys to rebuild selected stills, or omit them for the full catalog.
import assert from 'node:assert/strict';
import {execFileSync} from 'node:child_process';
import {readFileSync, writeFileSync} from 'node:fs';
import {resolve} from 'node:path';
import {fileURLToPath, pathToFileURL} from 'node:url';

const {chromium} = await import(process.env.PLAYWRIGHT_MODULE
    ? pathToFileURL(resolve(process.env.PLAYWRIGHT_MODULE)).href : 'playwright-core');
const root = new URL('../../', import.meta.url);
const documents = JSON.parse(execFileSync(process.env.PHP_BINARY || 'php', ['-r', String.raw`
    require 'tests/bootstrap.php';
    require 'tests/Support/BuilderPublicationFixture.php';
    $fixture = new Tests\Support\BuilderPublicationFixture();
    try {
        $documents = [];
        foreach (App\Services\BuilderPageDesigns::directory() as $key => $_) {
            $documents[$key] = $fixture->app->builder()->previewPageDesign(1, 10, $key);
        }
        echo json_encode($documents, JSON_THROW_ON_ERROR);
    } finally {
        $fixture->cleanup();
    }
`], {cwd: fileURLToPath(root), maxBuffer: 8 * 1024 * 1024, encoding: 'utf8'}));

const selected = process.argv.slice(2);
for (const key of selected) assert.ok(Object.hasOwn(documents, key), 'Unknown page design: ' + key);
const browser = await chromium.launch({executablePath: process.env.CHROMIUM_BIN || '/usr/bin/chromium'});
try {
    const origin = 'https://platform.example.test';
    const page = await browser.newPage({viewport: {width: 1200, height: 1400}, reducedMotion: 'reduce'});
    await page.route('**/*', route => {
        const url = new URL(route.request().url());
        if (url.origin !== origin) return route.abort();
        if (/^\/assets\/builder-demos\/[a-z-]+\.webp$/.test(url.pathname)) {
            return route.fulfill({contentType: 'image/webp', body: readFileSync(new URL('public' + url.pathname, root))});
        }
        const key = url.pathname.slice(1);
        if (!Object.hasOwn(documents, key)) return route.abort();
        return route.fulfill({contentType: 'text/html', body: documents[key]});
    });
    for (const key of selected.length ? selected : Object.keys(documents)) {
        assert.match(key, /^[a-z-]+$/);
        await page.goto(origin + '/' + key);
        const hero = page.locator('main > section').first();
        await hero.locator('img').first().evaluate(image => image.decode());
        const {y} = await hero.boundingBox();
        const png = await page.screenshot({clip: {x: 0, y, width: 1200, height: 750}});
        const encoded = await page.evaluate(async data => {
            const image = new Image();
            image.src = 'data:image/png;base64,' + data;
            await image.decode();
            const canvas = document.createElement('canvas');
            canvas.width = 800;
            canvas.height = 500;
            const context = canvas.getContext('2d');
            context.imageSmoothingQuality = 'high';
            context.drawImage(image, 0, 0, 800, 500);
            return canvas.toDataURL('image/webp', .92).split(',')[1];
        }, png.toString('base64'));
        writeFileSync(new URL('public/assets/builder-demos/start-' + key + '.webp', root), Buffer.from(encoded, 'base64'));
    }
} finally {
    await browser.close();
}
