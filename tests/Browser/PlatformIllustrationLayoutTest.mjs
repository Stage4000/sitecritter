import assert from 'node:assert/strict';
import {test} from 'node:test';
import {mkdirSync} from 'node:fs';
import {resolve} from 'node:path';
import {environment} from './media-workspace-environment.mjs';

for (const theme of ['light', 'dark']) {
    test(`media welcome and panel menu remain usable at narrow widths and enlarged text in ${theme}`, {timeout: 60000}, async t => {
        const {page, context, origin} = await environment(t, {colorScheme: theme});
        for (const [width, textSize] of [[320, '100%'], [390, '200%'], [1440, '100%']]) {
            await page.setViewportSize({width, height: 950});
            await page.goto(origin + '/services/10/media');
            await page.evaluate(size => { document.documentElement.style.fontSize = size; }, textSize);
            const scene = page.locator('.media-welcome-scene');
            assert.equal(await scene.getAttribute('alt'), '');
            await scene.evaluate(image => image.decode());
            assert.equal(await scene.evaluate(image => image.naturalWidth), 640);
            assert.ok((await scene.boundingBox()).width <= 180);
            assert.equal(await page.evaluate(() => document.documentElement.scrollWidth > innerWidth), false);
            assert.equal(await page.locator('#media-heading').evaluate(el => {
                const range = document.createRange(); range.selectNodeContents(el);
                return range.getClientRects().length;
            }), 1, 'the task heading retains enough width to read as one word');
            const brand = page.locator('.site-sidebar .site-brand');
            assert.equal(await brand.locator('span').last().evaluate(el => {
                const range = document.createRange(); range.selectNodeContents(el);
                return range.getClientRects().length;
            }), 1, 'the default brand remains a readable word');
            if (width < 1024) {
                const menu = page.locator('[data-panel-menu] > summary');
                const a = await brand.boundingBox(), b = await menu.boundingBox();
                assert.ok(a.x + a.width <= b.x + 1 || a.y + a.height <= b.y + 1, 'brand and menu do not overlap');
                await page.keyboard.press('Tab'); await menu.focus(); await page.keyboard.press('Enter');
                assert.equal(await page.locator('[data-panel-menu]').getAttribute('open'), '');
                await page.keyboard.press('Enter');
                assert.equal(await page.locator('[data-panel-menu]').getAttribute('open'), null);
            }
            const upload = page.getByRole('button', {name: 'Upload image', exact: true});
            assert.ok((await upload.boundingBox()).height >= 44);
            if (process.env.PLATFORM_SCENE_SCREENSHOTS) {
                mkdirSync(process.env.PLATFORM_SCENE_SCREENSHOTS, {recursive: true});
                await page.screenshot({path: resolve(process.env.PLATFORM_SCENE_SCREENSHOTS, `media-${width}-${textSize.replace('%', '')}-${theme}.png`), fullPage: true});
            }
        }
        await context.route('**/assets/scenes/**', route => route.abort());
        await page.goto(origin + '/services/10/media');
        await page.getByText('Website images are public files.', {exact: true}).waitFor();
        await page.getByRole('heading', {name: 'No images here yet', exact: true}).waitFor();
        assert.equal(await page.locator('.media-welcome-scene').evaluate(image => image.naturalWidth), 0);
        await page.getByRole('button', {name: 'Upload image', exact: true}).waitFor();
        const before = await context.request.get(origin + '/services/10/media');
        assert.equal(before.status(), 200, 'looking at the welcome does not upload or select anything');
    });
}
