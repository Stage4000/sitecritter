// Rebuild the section picker from local, public samples. The generated CSS
// keys the positions by section ID so a reorder cannot swap the thumbnails.
import assert from 'node:assert/strict';
import {execFileSync} from 'node:child_process';
import {readFileSync, writeFileSync} from 'node:fs';
import {resolve} from 'node:path';
import {fileURLToPath, pathToFileURL} from 'node:url';

// Pass --strip <key> to refresh one starter independently of the shared
// sheet. Keep the printed order in the matching design-layout.php rules.
const args = process.argv.slice(2);
assert.ok(!args.length || (args.length === 2 && args[0] === '--strip' && /^[a-z-]+$/.test(args[1])));
const strip = args[1];
const {chromium} = await import(process.env.PLAYWRIGHT_MODULE
    ? pathToFileURL(resolve(process.env.PLAYWRIGHT_MODULE)).href : 'playwright-core');
const root = new URL('../../', import.meta.url);
const origin = 'https://platform.example.test';
const documents = JSON.parse(execFileSync(process.env.PHP_BINARY || 'php', ['-r', String.raw`
    require 'tests/bootstrap.php';
    $builder = (new App\Application(['url' => 'https://platform.example.test']))->builder();
    $pages = [];
    foreach (App\Services\BuilderPageDesigns::directory(true) as $key => $design) {
        $pages[$key] = [$builder->publicDesignPreview($key), $design['sections']];
    }
    echo json_encode($pages, JSON_THROW_ON_ERROR);
`], {cwd: fileURLToPath(root), maxBuffer: 8 * 1024 * 1024, encoding: 'utf8'}));

if (strip) assert.ok(Object.hasOwn(documents, strip), 'Unknown design');
const browser = await chromium.launch({executablePath: process.env.CHROMIUM_BIN || '/usr/bin/chromium'});
try {
    await render();
} finally {
    await browser.close();
}

async function render() {
    const page = await browser.newPage({viewport: {width: 1152, height: 1280}, reducedMotion: 'reduce'});
    await page.route('**/*', route => {
        const url = new URL(route.request().url());
        if (url.origin !== origin) return route.abort();
        if (/^\/assets\/builder-demos\/[a-z-]+\.webp$/.test(url.pathname)) {
            return route.fulfill({contentType: 'image/webp', body: readFileSync(new URL('public' + url.pathname, root))});
        }
        const key = url.pathname.slice(1);
        if (!Object.hasOwn(documents, key)) return route.abort();
        return route.fulfill({contentType: 'text/html', body: documents[key][0]});
    });
    const tiles = new Map();
    for (const [key, [, roles]] of Object.entries(documents)) {
        if (strip && key !== strip) continue;
        await page.goto(origin + '/' + key);
        const blocks = await page.locator('main > [data-builder-block]').all();
        assert.equal(blocks.length, roles.length);
        for (const [i, block] of blocks.entries()) {
            const id = key + '.' + roles[i];
            assert.match(id, /^[a-z-]+\.[a-z]+$/);
            assert.ok(!tiles.has(id));
            await block.scrollIntoViewIfNeeded();
            await block.locator('img').evaluateAll(images => Promise.all(images.map(image => image.decode())));
            tiles.set(id, (await block.screenshot({animations: 'disabled'})).toString('base64'));
        }
    }
    const columns = strip ? tiles.size : 4;
    const rows = Math.ceil(tiles.size / columns);
    const image = await page.evaluate(async ({columns, rows, shots}) => {
        const canvas = document.createElement('canvas');
        const width = 288, height = 180;
        canvas.width = width * columns;
        canvas.height = height * rows;
        const context = canvas.getContext('2d');
        context.imageSmoothingQuality = 'high';
        for (const [i, shot] of shots.entries()) {
            const source = new Image();
            source.src = 'data:image/png;base64,' + shot;
            await source.decode();
            const x = (i % columns) * width, y = Math.floor(i / columns) * height;
            const scale = Math.min(width / source.width, height / source.height);
            const w = Math.round(source.width * scale), h = Math.round(source.height * scale);
            context.drawImage(source, 0, 0, 1, 1, x, y, width, height);
            context.drawImage(source, x + Math.round((width - w) / 2), y + Math.round((height - h) / 2), w, h);
        }
        return canvas.toDataURL('image/webp', .86).split(',')[1];
    }, {columns, rows, shots: [...tiles.values()]});
    if (strip) {
        const path = 'public/assets/builder-demos/start-' + strip + '-sections.webp';
        writeFileSync(new URL(path, root), Buffer.from(image, 'base64'));
        console.log('Rendered', path, [...tiles.keys()]);
        return;
    }
    const rules = [
        '/* Generated with tests/Browser/build-design-section-stills.mjs */',
        '.design-layout [data-swatch] { background: #fff url("./design-sections.webp?v=4") no-repeat 0 0 / ' + columns * 100 + '% ' + rows * 100 + '%; }',
    ];
    for (const [i, id] of [...tiles.keys()].entries()) {
        const x = (i % columns) * 100 / (columns - 1), y = Math.floor(i / columns) * 100 / (rows - 1);
        rules.push('.design-layout [data-swatch="' + id + '"] { background-position: ' + x.toFixed(5) + '% ' + y.toFixed(5) + '%; }');
    }
    writeFileSync(new URL('public/assets/design-sections.webp', root), Buffer.from(image, 'base64'));
    writeFileSync(new URL('public/assets/design-sections.css', root), rules.join('\n') + '\n');
    console.log('Rendered', tiles.size, 'section previews');
}
