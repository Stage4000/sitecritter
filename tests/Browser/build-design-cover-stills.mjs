// Generate local review thumbnails only for originals over the inline cover budget.
// Copy the printed cover_sha256 pins into BuilderLibraryMedia after inspecting the stills.
import assert from 'node:assert/strict';
import {execFileSync} from 'node:child_process';
import {createHash} from 'node:crypto';
import {readFileSync, writeFileSync} from 'node:fs';
import {resolve} from 'node:path';
import {fileURLToPath, pathToFileURL} from 'node:url';

const {chromium} = await import(process.env.PLAYWRIGHT_MODULE
    ? pathToFileURL(resolve(process.env.PLAYWRIGHT_MODULE)).href : 'playwright-core');
const root = new URL('../../', import.meta.url);
const {limit, paths} = JSON.parse(execFileSync(process.env.PHP_BINARY || 'php', ['-r', String.raw`
    use App\Services\BuilderLibraryMedia;
    require 'tests/bootstrap.php';
    $paths = [];
    foreach (BuilderLibraryMedia::paths() as $path) {
        $bytes = BuilderLibraryMedia::read($path);
        if (strlen($bytes) > BuilderLibraryMedia::COVER_LIMIT) $paths[$path] = hash('sha256', $bytes);
    }
    echo json_encode(['limit' => BuilderLibraryMedia::COVER_LIMIT, 'paths' => $paths], JSON_THROW_ON_ERROR);
`], {cwd: fileURLToPath(root), encoding: 'utf8'}));

const browser = await chromium.launch({executablePath: process.env.CHROMIUM_BIN || '/usr/bin/chromium'});
try {
    const page = await browser.newPage({offline: true});
    for (const [path, digest] of Object.entries(paths)) {
        assert.match(path, /^\/assets\/builder-demos\/[a-z-]+\.webp$/);
        const source = new URL('public' + path, root);
        const bytes = readFileSync(source);
        assert.equal(createHash('sha256').update(bytes).digest('hex'), digest);
        const encoded = await page.evaluate(async data => {
            const photo = new Image();
            photo.src = 'data:image/webp;base64,' + data;
            await photo.decode();
            const canvas = document.createElement('canvas');
            canvas.width = Math.min(720, photo.naturalWidth);
            canvas.height = Math.round(canvas.width * photo.naturalHeight / photo.naturalWidth);
            const context = canvas.getContext('2d');
            context.imageSmoothingQuality = 'high';
            context.drawImage(photo, 0, 0, canvas.width, canvas.height);
            return canvas.toDataURL('image/webp', .84).split(',')[1];
        }, bytes.toString('base64'));
        const still = Buffer.from(encoded, 'base64');
        assert.ok(still.length <= limit, path + ' exceeds the review cover budget');
        writeFileSync(new URL('cover-' + path.split('/').pop(), source), still);
        console.log(path, createHash('sha256').update(still).digest('hex'));
    }
} finally {
    await browser.close();
}
