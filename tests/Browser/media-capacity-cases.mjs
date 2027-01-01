import assert from 'node:assert/strict';
import {test} from 'node:test';
import {mkdirSync} from 'node:fs';
import {environment, fits, png, webp} from './media-workspace-environment.mjs';

const media = '/services/10/media';
const file = {name: 'Spring.png', mimeType: 'image/png', buffer: png};
const capture = async (page, name) => {
    const root = process.env.SC_STORAGE_SCREENSHOTS;
    if (!root) return;
    mkdirSync(root, {recursive: true});
    await page.screenshot({path: root + '/' + name + '.png'});
};

test('Media capacity shows room for one photo even with no matching results and supports native reuse at the limit', async t => {
    const {page, origin, control} = await environment(t, {javaScriptEnabled: false});
    await control({op: 'seed', service: 10});
    await control({op: 'near-quota'});
    const before = await control({op: 'state'});
    const response = await page.goto(origin + media + '?q=no-matching-image');
    assert.equal(response.status(), 200);
    assert.match(response.headers()['cache-control'], /no-store/);
    await capture(page, 'near-limit');
    const capacity = page.locator('#image-storage');
    assert.equal(await capacity.count(), 1, 'Check the space for this site before uploading');
    assert.equal(await capacity.getAttribute('data-space-left'), String(png.length));
    assert.match(await capacity.innerText(), new RegExp(png.length + ' bytes left'));
    assert.deepEqual(await control({op: 'state'}), before);
    const submit = async image => {
        const details = page.locator('.media-upload');
        if (!(await details.evaluate(node => node.open))) await details.locator('summary').press('Enter');
        await page.locator('#media-file').setInputFiles(image);
        const [result] = await Promise.all([page.waitForNavigation(), page.getByRole('button', {name: 'Upload image', exact: true}).press('Enter')]);
        return result.status();
    };
    assert.equal(await submit({name: 'Large.webp', mimeType: 'image/webp', buffer: webp}), 422);
    const message = await page.locator('body').innerText();
    assert.match(message, /more than the remaining image storage allowance/);
    assert.doesNotMatch(message, /storage allowance is full/);
    assert.deepEqual(await control({op: 'state'}), before);
    assert.equal(await submit(file), 200);
    const saved = await control({op: 'state'});
    assert.equal(saved.assets.length, 2);
    assert.equal(await capacity.getAttribute('data-space-left'), '0');
    assert.match(await capacity.innerText(), /No space for new images/);
    assert.equal(await submit(file), 200);
    assert.match(await page.locator('body').innerText(), /already in this website/);
    assert.equal(await submit({...file, name: 'Different.png'}), 422);
    assert.match(await page.locator('body').innerText(), /storage allowance is full/);
    assert.deepEqual(await control({op: 'state'}), saved);
    await fits(page);
});

test('Media capacity stays on the selected website and never guesses after losing private project records', {timeout: 45000}, async t => {
    const {page, origin, context, control, upload} = await environment(t);
    await control({op: 'storage-breakdown'});
    const before = await control({op: 'state'});
    await page.goto(origin + media);
    const card = page.locator('#image-storage');
    const toggle = card.locator('summary');
    await page.keyboard.press('Tab');
    await toggle.focus();
    await page.keyboard.press('Enter');
    assert.equal(await card.evaluate(el => el.open), true);
    assert.equal(await card.getAttribute('data-space-left'), String(1073741824 - 335544320 - 32768));
    const totals = await card.innerText();
    for (const label of ['320 MiB', '32 KiB', '1 GiB', '738,164,736 bytes']) assert.ok(totals.includes(label), totals);
    assert.doesNotMatch(await page.content(), /Private project fixture|Website 11.png|Website 12.png/);
    for (const [width, colorScheme] of [[1440, 'light'], [768, 'dark'], [390, 'light'], [320, 'dark']]) {
        await page.setViewportSize({width, height: 960});
        await page.emulateMedia({colorScheme});
        for (const zoom of [100, 200]) {
            await page.evaluate(value => { document.documentElement.style.fontSize = value + '%'; }, zoom);
            await fits(page);
            assert.ok(await card.evaluate(el => el.scrollWidth <= el.clientWidth + 1));
            assert.ok(await toggle.evaluate(el => {
                const title = el.querySelector('.media-space-title').getBoundingClientRect();
                const arrow = el.lastElementChild.getBoundingClientRect();
                return arrow.left >= title.right - 1 && arrow.top < title.bottom;
            }));
            if (((width === 1440 || width === 390) && zoom === 100) || (width === 320 && zoom === 200)) {
                await toggle.scrollIntoViewIfNeeded();
                await capture(page, 'breakdown-' + width + '-' + zoom);
            }
        }
    }
    await page.keyboard.press('Tab');
    const latest = card.getByRole('link', {name: 'Check latest space (new tab)'});
    assert.ok(await latest.evaluate(el => el.matches(':focus')));
    assert.equal(await latest.getAttribute('href'), media + '#image-storage');
    assert.equal(await latest.getAttribute('target'), '_blank');
    const [opened] = await Promise.all([context.waitForEvent('page'), latest.press('Enter')]);
    await opened.waitForLoadState();
    assert.equal(opened.url(), origin + media + '#image-storage');
    assert.equal(await opened.locator('#image-storage').getAttribute('data-space-left'), '738164736');
    await opened.close();
    await page.goto(origin + '/services/11/media');
    assert.equal(await card.getAttribute('data-space-left'), String(1073741824 - 73400320 - 4096));
    const denied = await context.request.get(origin + '/services/12/media');
    assert.equal(denied.status(), 404);
    assert.doesNotMatch(await denied.text(), /data-space-left|Website 12.png/);
    await control({op: 'project-hide-private-storage', hidden: true});
    assert.equal((await page.goto(origin + media)).status(), 200);
    assert.match(await card.innerText(), /Image storage unavailable/);
    assert.equal(await card.getAttribute('data-space-left'), null);
    await page.getByRole('heading', {name: 'Website 10.png', exact: true}).waitFor();
    assert.equal((await upload()).status(), 503);
    assert.deepEqual(await control({op: 'state'}), before);
    await control({op: 'project-hide-private-storage', hidden: false});
    await page.reload();
    assert.equal(await card.getAttribute('data-space-left'), String(1073741824 - 335544320 - 32768));
    await control({op: 'actor', change: 'customer'});
    const lost = await context.request.get(origin + media, {maxRedirects: 0});
    assert.ok([302, 404].includes(lost.status()));
    assert.doesNotMatch(await lost.text(), /data-space-left|Website 10.png/);
});

test('Media capacity previews the unsent queue, keeps duplicates available and stops estimates after an uncertain upload', async t => {
    const {page, origin, control} = await environment(t);
    await control({op: 'seed', service: 10});
    await control({op: 'near-quota'});
    const before = await control({op: 'state'});
    await page.goto(origin + media);
    const bigger = {name: 'Studio.webp', mimeType: 'image/webp', buffer: webp};
    await page.locator('.media-upload summary').press('Enter');
    const single = page.locator('#media-space-file');
    await page.locator('#media-file').setInputFiles(bigger);
    await single.filter({hasText: 'may not fit'}).waitFor();
    assert.ok(await page.getByRole('button', {name: 'Upload image', exact: true}).isEnabled());
    await page.locator('#media-file').setInputFiles(file);
    assert.ok(await single.isHidden());
    await page.getByRole('button', {name: 'Close upload'}).press('Enter');
    const open = page.locator('[data-batch-open]');
    await open.press('Enter');
    const dialog = page.locator('.media-batch-dialog');
    const choose = dialog.locator('input[type=file]');
    const hint = dialog.locator('[data-queue-space]');
    const apply = dialog.locator('[data-batch-apply]');
    await choose.setInputFiles([file, bigger]);
    await hint.filter({hasText: 'may not fit'}).waitFor();
    await capture(page, 'queue');
    assert.ok(await apply.isEnabled());
    await dialog.getByRole('button', {name: /Remove .*Studio.webp/}).press('Enter');
    assert.ok(await hint.isHidden());
    assert.deepEqual(await control({op: 'state'}), before);
    await apply.press('Enter');
    await apply.filter({hasText: 'Done'}).waitFor();
    await apply.press('Enter');
    await page.locator('[data-space-earlier]').waitFor();
    const saved = await control({op: 'state'});
    assert.equal(saved.assets.length, 2);
    await open.press('Enter');
    await choose.setInputFiles(file);
    await hint.filter({hasText: 'may not fit'}).waitFor();
    await apply.press('Enter');
    await dialog.getByText('Already in Media', {exact: true}).waitFor();
    await apply.press('Enter');
    await open.press('Enter');
    await choose.setInputFiles(bigger);
    await page.route('**/media/picker', route => route.abort(), {times: 1});
    await apply.press('Enter');
    await hint.filter({hasText: 'Check the latest space'}).waitFor();
    await dialog.getByRole('button', {name: 'Clear queue'}).press('Enter');
    await dialog.getByRole('button', {name: 'Close', exact: true}).press('Enter');
    assert.deepEqual(await control({op: 'state'}), saved);
});

test('Media capacity review can move from a single image straight to the batch picker without losing focus', async t => {
    const {page, origin, control} = await environment(t);
    await control({op: 'seed', service: 10});
    await page.goto(origin + media);
    await page.locator('.media-upload summary').press('Enter');
    // Native close events run later. Model an immediate keyboard handoff
    // without relying on the speed of the runner between two key presses.
    const moved = await page.locator('.media-upload-dialog[open]').evaluate(dialog => {
        const next = document.querySelector('[data-batch-open]');
        const retained = new Promise(resolve => {
            dialog.addEventListener('close', () => resolve(document.activeElement === next), {once: true});
        });
        dialog.close();
        next.focus();
        return retained;
    });
    assert.equal(moved, true, 'Late close must not return focus to single upload');
    await page.keyboard.press('Enter');
    await page.locator('.media-batch-dialog[open] input[type=file]').waitFor();
});
