import {test} from 'node:test';
import assert from 'node:assert/strict';
import {spawnSync} from 'node:child_process';
import {resolve} from 'node:path';
import {fileURLToPath, pathToFileURL} from 'node:url';

const {chromium} = await import(process.env.PLAYWRIGHT_MODULE
    ? pathToFileURL(resolve(process.env.PLAYWRIGHT_MODULE)).href : 'playwright-core');

test('persisted page-load motion renders for every block in preview and publication, unless reduced motion is set', async t => {
    const fixture = fileURLToPath(new URL('./builder-block-motion-fixture.php', import.meta.url));
    const php = spawnSync(process.env.PHP_BINARY || 'php', [fixture], {encoding:'utf8'});
    assert.equal(php.status, 0, php.stderr);
    const html = JSON.parse(php.stdout);
    const browser = await chromium.launch({executablePath:process.env.CHROMIUM_BIN || '/usr/bin/chromium'});
    t.after(() => browser.close());
    for (const reducedMotion of ['no-preference', 'reduce']) {
        const context = await browser.newContext({reducedMotion, javaScriptEnabled:false});
        await context.route('**/*', route => route.abort());
        try {
            const page = await context.newPage();
            for (const document of html) {
                await page.setContent(document);
                const blocks = page.locator('[data-builder-block]');
                assert.equal(await blocks.count(), 13);
                assert.deepEqual(await blocks.evaluateAll(nodes => nodes.map(node => getComputedStyle(node).animationName)),
                    Array.from({length:13}, (_, i) => reducedMotion === 'reduce' || i === 12
                        ? 'none' : i % 2 === 0 ? 'sc-block-rise' : 'sc-block-soft-fade'));
                assert.equal(await page.getByRole('heading', {name:'No motion', exact:true}).isVisible(), true);
            }
        } finally {
            await context.close();
        }
    }
});
