import assert from 'node:assert/strict';
import {test} from 'node:test';
import {environment, fits} from './media-workspace-environment.mjs';

// A camera-sized JPEG with source-only metadata and two visibly different
// halves. Generate it locally so this suite carries no large binary fixture.
export async function cameraPhoto(choose, names = ['Workshop.jpg']) {
    const size = await choose.evaluate(async (input, names) => {
        const canvas = document.createElement('canvas');
        canvas.width = 2880;
        canvas.height = 1920;
        const context = canvas.getContext('2d');
        const pixels = context.createImageData(canvas.width, canvas.height);
        let next = 2244;
        for (let i = 0; i < pixels.data.length; i += 4) {
            next = (Math.imul(1664525, next) + 1013904223) >>> 0;
            const grain = next >>> 26;
            const warm = i % (canvas.width * 4) < canvas.width * 2;
            pixels.data[i] = (warm ? 168 : 12) + grain;
            pixels.data[i + 1] = 60 + grain;
            pixels.data[i + 2] = (warm ? 12 : 168) + grain;
            pixels.data[i + 3] = 255;
        }
        context.putImageData(pixels, 0, 0);
        const jpeg = await new Promise(resolve => canvas.toBlob(resolve, 'image/jpeg', 1));
        const marker = new Uint8Array(128);
        marker.set([255, 254, 0, 126]);
        marker.set(new TextEncoder().encode('Only in original camera file'), 4);
        // A real selection supplies one file. Firefox cannot decode a synthetic
        // composite of a sliced Blob, a typed array and a second sliced Blob.
        const bytes = await new Blob([jpeg.slice(0, 2), marker, jpeg.slice(2)]).arrayBuffer();
        const files = new DataTransfer();
        for (const name of names) {
            files.items.add(new File([bytes], name, {type: 'image/jpeg'}));
        }
        input.files = files.files;
        input.dispatchEvent(new Event('change', {bubbles: true}));
        return jpeg.size + marker.length;
    }, names);
    assert.ok(size > 2 * 1024 * 1024 && size <= 16 * 1024 * 1024, 'Expected a large JPG, got ' + size);
    return size;
}

export function registerCameraCases({workspace, photos, samples, media, capture}) {
    test('Camera photo keeps its description through the native form, then verifies the stored copy and site boundary', async t => {
        const {page, origin, control, context} = await environment(t, {viewport: {width: 320, height: 920}, colorScheme: 'dark'});
        const before = await control({op: 'state'});
        await page.goto(origin + media);
        const selected = page.locator('#media-file');
        const description = page.locator('#media-description');
        await description.fill('Limited edition print');
        const requests = [];
        page.on('request', r => { if (r.method() === 'POST') requests.push(r.url()); });
        await cameraPhoto(selected);
        const prepare = page.getByRole('button', {name: 'Prepare copy'});
        assert.equal(await selected.evaluate(el => el.validity.customError), true);
        await page.getByLabel('Longest side').selectOption('1600');
        await capture(page, 'one-photo');
        await page.evaluate(() => document.documentElement.style.fontSize = '200%');
        await fits(page);
        await prepare.press('Enter');
        await page.locator('[data-media-upload-preview]:visible').waitFor();
        assert.ok(await description.evaluate(el => el.matches(':focus')));
        assert.match(await page.locator('[data-media-upload-caption]').innerText(), /1600 × 1067 px · \d+ KB/);
        assert.equal(await description.inputValue(), 'Limited edition print');
        assert.ok(await selected.evaluate(el => !el.validity.customError && el.files.length === 1
            && el.files[0].name === 'Workshop-web.jpg' && el.files[0].size <= 2097152));
        assert.deepEqual(await control({op: 'state'}), before);
        assert.deepEqual(requests, []);
        await page.getByRole('button', {name: 'Upload image', exact: true}).press('Enter');
        await page.getByRole('heading', {name: 'Workshop-web.jpg'}).waitFor();
        assert.deepEqual(requests, [origin + media]);
        const after = await control({op: 'state'});
        assert.equal(after.assets.length, 1);
        assert.equal(after.assets[0].alt_text, 'Limited edition print');
        const stored = '/' + after.assets[0].id + '/image';
        const bytes = await (await context.request.get(origin + media + stored)).body();
        assert.ok(bytes.length && bytes.length <= 2097152 && !bytes.includes('Only in original camera file'));
        assert.equal((await context.request.get(origin + '/services/12/media' + stored)).status(), 404);
        for (const key of ['jobs', 'published', 'revisions']) assert.deepEqual(after[key], before[key]);
    });

    test('Camera photo never replaces a later selection, even if the previous copy finishes after the dialog closes', async t => {
        const {page, origin, control} = await environment(t);
        await control({op: 'seed', service: 10});
        await page.goto(origin + media);
        const open = page.locator('.media-upload > summary');
        await open.press('Enter');
        const selected = page.locator('#media-file');
        const before = await control({op: 'state'});
        await page.evaluate(() => {
            const encode = HTMLCanvasElement.prototype.toBlob;
            HTMLCanvasElement.prototype.toBlob = function (done, type, quality) {
                if (type === 'image/jpeg' && quality !== 1) {
                    window.finishEncode = () => new Promise(resolve => encode.call(this, blob => {
                        done(blob);
                        resolve();
                    }, type, quality));
                } else encode.call(this, done, type, quality);
            };
        });
        for (const close of [true, false]) {
            await cameraPhoto(selected);
            await page.getByRole('button', {name: 'Prepare copy'}).press('Enter');
            await page.waitForFunction(() => Boolean(window.finishEncode));
            if (close) {
                await page.getByRole('button', {name: 'Close upload'}).press('Enter');
                await page.locator('.media-upload-dialog').waitFor({state: 'hidden'});
            } else await selected.setInputFiles(photos[1]);
            await page.evaluate(async () => {
                await window.finishEncode();
                delete window.finishEncode;
            });
            if (close) await open.press('Enter');
            assert.equal(await selected.evaluate(el => el.files[0].name), close ? 'Workshop.jpg' : photos[1].name);
            assert.equal(await selected.evaluate(el => el.validity.customError), close);
        }
        assert.deepEqual(await control({op: 'state'}), before);
    });

    test('Camera queue rechecks eligibility at upload time and never sends a second photo after revocation', async t => {
        const {page, origin, control, dialog, apply, choose} = await workspace(t, 390);
        await cameraPhoto(choose);
        await choose.setInputFiles(photos[2]);
        await dialog.getByRole('button', {name: 'Prepare 1 copy'}).press('Enter');
        await dialog.getByText('Workshop-web.jpg', {exact: true}).waitFor();
        await dialog.locator('.queue-meta').first().filter({hasText: 'px'}).waitFor();
        await control({op: 'enrollment', enabled: false});
        const before = await control({op: 'state'});
        const attempts = [];
        page.on('response', r => { if (r.url() === origin + media + '/picker' && r.request().method() === 'POST') attempts.push(r.status()); });
        await apply.press('Enter');
        await dialog.getByText('Retry and continue', {exact: true}).waitFor();
        assert.equal(attempts.length, 1);
        assert.ok(attempts[0] >= 400);
        assert.deepEqual(await control({op: 'state'}), before);
        assert.equal(await dialog.locator('.queue-row[data-state=saved]').count(), 0);
    });

    test('A prepared camera copy retains verified dimensions when its optional thumbnail cannot decode', async t => {
        const {page, origin, control, dialog, rows, apply, choose} = await workspace(t, 1440);
        const graph = await page.evaluate(() => performance.getEntriesByType('resource').map(entry => {
            const url = new URL(entry.name);
            return url.pathname + url.search;
        }));
        // The photo-page feature and copy repair must arrive in one cache generation.
        for (const expected of ['/assets/media-batch-upload.js?v=pause-before-close-20261230', '/assets/media-photo-queue.js?v=5']) {
            assert.deepEqual([...new Set(graph.filter(url => url.split('?')[0] === expected.split('?')[0]))], [expected]);
        }
        const before = await control({op: 'state'});
        await page.evaluate(() => {
            const decode = window.createImageBitmap.bind(window);
            window.createImageBitmap = (file, ...options) => file instanceof File && file.name === 'Workshop-web.jpg'
                ? Promise.reject(new Error('Synthetic optional thumbnail failure')) : decode(file, ...options);
        });
        await cameraPhoto(choose);
        await dialog.getByLabel('Longest side').selectOption('2400');
        await dialog.getByRole('button', {name: 'Prepare 1 copy'}).press('Enter');
        const row = rows.first();
        await row.locator('.queue-meta').filter({hasText: 'No local preview'}).waitFor();
        assert.match(await row.locator('.queue-meta').innerText(), /2400 × 1600 px · Copy ·/);
        assert.equal(await row.locator('.queue-name').innerText(), 'Workshop-web.jpg');
        assert.equal(await row.locator('.queue-camera').isHidden(), true);
        assert.deepEqual(await control({op: 'state'}), before);
        await apply.press('Enter');
        await dialog.getByRole('button', {name: 'Done'}).waitFor();
        const after = await control({op: 'state'});
        assert.equal(after.assets.length, before.assets.length + 1);
        assert.equal(after.assets.at(-1).original_name, 'Workshop-web.jpg');
    });

    for (const [width, side, pixels] of [[320, '1600', '1600 × 1067'], [1440, '2400', '2400 × 1600']]) {
        test('Camera queue makes a local copy beside the original-size upload at ' + width, async t => {
            const {page, context, origin, control, dialog, rows, apply, choose, receipt, modules} = await workspace(t, width);
            const before = await control({op: 'state'});
            const sent = [];
            await page.evaluate(() => {
                const append = FormData.prototype.append;
                window.reviewedPhotos = [];
                FormData.prototype.append = function (...args) {
                    if (args[0] === 'asset' && args[1] instanceof File) window.reviewedPhotos.push(args[1]);
                    return append.apply(this, args);
                };
            });
            page.on('request', request => {
                if (request.method() === 'POST') sent.push(request);
            });
            await choose.setInputFiles(photos[0]);
            await rows.first().locator('input').fill(samples[0][2]);
            const sourceSize = await cameraPhoto(choose);
            const action = dialog.getByRole('button', {name: 'Prepare 1 copy'});
            const pick = dialog.getByLabel('Longest side');
            await action.waitFor();
            assert.ok(await rows.last().locator('.queue-camera').isVisible());
            assert.ok(await apply.isDisabled());
            assert.ok(await rows.last().locator('input').isDisabled());
            await pick.selectOption(side);
            await capture(page, 'resize-choice');
            for (const zoom of [1, 2]) {
                await page.evaluate(scale => document.documentElement.style.fontSize = scale * 100 + '%', zoom);
                await fits(page);
                const overflow = await dialog.locator('.photo-queue, .queue-row, .queue-copies, .queue-copies > *, .media-batch-footer')
                    .evaluateAll(items => items.filter(el => el.scrollWidth > el.clientWidth + 1).map(el => el.className || el.tagName));
                assert.deepEqual(overflow, [], 'Resize controls fit at ' + zoom * 100 + '%');
            }
            // The encoded dimensions are available before the optional thumbnail.
            // Keep that decode pending explicitly so this case exercises the real
            // preparation boundary, not a coincidental fast image decode.
            await page.evaluate(() => {
                const decode = window.createImageBitmap;
                window.createImageBitmap = async function (source, ...args) {
                    if (source instanceof File && source.name === 'Workshop-web.jpg') {
                        await new Promise(resolve => { window.releaseCopyThumbnail = resolve; });
                    }
                    return decode.call(this, source, ...args);
                };
            });
            await action.press('Enter');
            const name = 'Workshop-web.jpg';
            const row = rows.last();
            await row.locator('.queue-meta').filter({hasText: pixels}).waitFor();
            await page.waitForFunction(() => typeof window.releaseCopyThumbnail === 'function');
            assert.match(await dialog.locator('.queue-notice').innerText(), /Preparing copy/);
            assert.ok(await row.locator('.queue-camera').isVisible());
            assert.ok(await row.locator('input').isDisabled());
            assert.equal(sent.length, 0);
            assert.deepEqual(await control({op: 'state'}), before);
            await page.evaluate(() => window.releaseCopyThumbnail());
            // The prepare button is already hidden while preparing. The live
            // completion announcement identifies the actual completed state.
            await dialog.locator('.queue-notice').filter({hasText: 'Review the copies and descriptions before uploading.'}).waitFor();
            await action.waitFor({state: 'hidden'});
            assert.equal(await row.locator('.queue-name').innerText(), name);
            assert.ok(await row.locator('.queue-camera').isHidden());
            const caption = row.getByRole('textbox', {name: 'Description for 2, ' + name});
            assert.ok(await caption.evaluate(el => el.matches(':focus')));
            await caption.fill('Blue and red workshop print');
            await row.locator('[data-queue-earlier]').press('Enter');
            assert.equal(sent.length, 0);
            assert.deepEqual(await control({op: 'state'}), before);
            await capture(page, 'resize-review');
            await rows.last().locator('[data-queue-remove]').focus();
            await page.keyboard.press('Tab');
            await page.waitForFunction(() => {
                const button = document.querySelector('.media-batch-dialog [data-batch-apply]');
                const bounds = button.getBoundingClientRect();
                return button.matches(':focus') && bounds.top >= 0 && bounds.bottom <= innerHeight + 1;
            });
            await page.keyboard.press('Enter');
            await dialog.getByRole('button', {name: 'Done'}).waitFor();
            assert.equal(sent.length, 2);
            for (const request of sent) assert.equal(request.url(), origin + media + '/picker');
            await apply.press('Enter');
            const after = await control({op: 'state'});
            assert.deepEqual(after.assets.map(image => [image.original_name, image.alt_text]), [
                [name, 'Blue and red workshop print'], samples[0].slice(1),
            ]);
            for (const key of ['jobs', 'published', 'revisions']) assert.deepEqual(after[key], before[key]);
            const url = origin + media + '/' + after.assets[0].id + '/image';
            const response = await context.request.get(url, {maxRedirects: 0});
            assert.equal(response.status(), 200);
            const bytes = await response.body();
            assert.ok(bytes.length && bytes.length <= 2 * 1024 * 1024 && bytes.length < sourceSize);
            assert.ok(!bytes.includes('Only in original camera file'));
            // Browser request instrumentation can omit the file part in WebKit.
            // Compare the complete server file with what the user selected.
            const unchanged = await context.request.get(origin + media + '/' + after.assets[1].id + '/image');
            assert.equal(unchanged.status(), 200);
            assert.ok((await unchanged.body()).equals(photos[0].buffer));
            assert.deepEqual(await page.evaluate(async urls => {
                const [copy, original] = window.reviewedPhotos;
                const checks = await Promise.all([copy, original].map(async (file, index) => {
                    const posted = new Uint8Array(await file.arrayBuffer());
                    const stored = new Uint8Array(await (await fetch(urls[index])).arrayBuffer());
                    return [file.name, posted.length === stored.length && posted.every((v, i) => v === stored[i])];
                }));
                return checks;
            }, [url, unchanged.url()]), [[name, true], [photos[0].name, true]]);
            // The confirmation is lazy-loaded and can be below the fold at 200%.
            // Navigate to the actual thumbnail before asking the decoder for it.
            const link = receipt.getByRole('link', {name: 'View Workshop-web.jpg in Media'});
            await link.focus();
            const thumbnail = link.locator('img');
            await thumbnail.scrollIntoViewIfNeeded();
            await page.waitForFunction(image => image.complete && image.naturalWidth > 0, await thumbnail.elementHandle());
            const dimensions = await thumbnail.evaluate(async image => {
                await image.decode();
                return image.naturalWidth + ' × ' + image.naturalHeight;
            });
            assert.equal(dimensions, pixels);
            modules.openingReceipt();
            await link.press('Enter');
            await page.locator('#media-image-' + after.assets[0].id).waitFor();
            // The receipt target is server-rendered before its module graph is ready.
            // Exercise the newly loaded queue before the fixture server is stopped.
            await page.getByRole('button', {name: 'Upload photos', exact: true}).press('Enter');
            await choose.waitFor();
            assert.equal(await choose.evaluate(el => el === document.activeElement), true);
            assert.equal(await rows.count(), 0);
            assert.deepEqual(await control({op: 'state'}), after);
        });
    }

    test('Camera queue prepares files serially and discards an unfinished copy on stop, clear or close', async t => {
        const {page, control, dialog, rows, apply, choose, open} = await workspace(t, 390);
        const before = await control({op: 'state'});
        await page.evaluate(() => {
            const encode = HTMLCanvasElement.prototype.toBlob;
            window.pendingEncodes = [];
            HTMLCanvasElement.prototype.toBlob = function (done, type, quality) {
                if (type === 'image/jpeg' && quality !== 1) {
                    window.pendingEncodes.push(() => encode.call(this, done, type, quality));
                } else encode.call(this, done, type, quality);
            };
        });
        await cameraPhoto(choose, ['One.jpg', 'Two.jpg']);
        const prepare = dialog.locator('[data-queue-prepare]');
        const stop = dialog.getByRole('button', {name: 'Stop preparing'});
        const begin = async () => {
            await prepare.press('Enter');
            await page.waitForFunction(() => window.pendingEncodes.length === 1);
            assert.ok(await stop.evaluate(el => el.matches(':focus')));
            assert.ok(await apply.isDisabled());
        };
        const finish = () => page.evaluate(() => window.pendingEncodes.shift()());
        await begin();
        await finish();
        await page.waitForFunction(() => window.pendingEncodes.length === 1);
        await stop.press('Enter');
        await finish();
        assert.deepEqual(await rows.locator('.queue-name').allTextContents(), ['One-web.jpg', 'Two.jpg']);
        assert.ok(await prepare.evaluate(el => el.matches(':focus')));
        await begin();
        // A real close must stop the unfinished copy immediately; the browser's
        // close event may not run until after the user has reopened the queue.
        await page.evaluate(() => {
            document.querySelector('.media-batch-dialog[open] [data-batch-close]').click();
            document.querySelector('[data-batch-open]').click();
        });
        await finish();
        await prepare.waitFor();
        assert.deepEqual(await rows.locator('.queue-name').allTextContents(), ['One-web.jpg', 'Two.jpg']);
        await begin();
        await dialog.getByRole('button', {name: 'Close', exact: true}).press('Enter');
        await dialog.waitFor({state: 'hidden'});
        await open.press('Enter');
        await finish();
        await prepare.waitFor();
        assert.deepEqual(await rows.locator('.queue-name').allTextContents(), ['One-web.jpg', 'Two.jpg']);
        await begin();
        await page.keyboard.press('Escape');
        await dialog.waitFor({state: 'hidden'});
        await open.press('Enter');
        await finish();
        await prepare.waitFor();
        assert.deepEqual(await rows.locator('.queue-name').allTextContents(), ['One-web.jpg', 'Two.jpg']);
        await begin();
        await dialog.getByRole('button', {name: 'Clear queue'}).press('Enter');
        await finish();
        await choose.setInputFiles(photos[0]);
        await rows.first().locator('.queue-meta').filter({hasText: 'px'}).waitFor();
        assert.deepEqual(await rows.locator('.queue-name').allTextContents(), [photos[0].name]);
        assert.equal(await apply.isEnabled(), true);
        assert.deepEqual(await control({op: 'state'}), before);
    });

    test('Camera queue never sends invalid, oversized or unsupported originals and keeps other files available', async t => {
        const {page, control, dialog, rows, apply, choose} = await workspace(t, 390);
        const before = await control({op: 'state'});
        await choose.evaluate(input => {
            const data = new DataTransfer();
            const large = new Uint8Array(2 * 1024 * 1024 + 1);
            data.items.add(new File([large], 'Unreadable.jpg', {type: 'image/jpeg'}));
            data.items.add(new File([large], 'Transparent.png', {type: 'image/png'}));
            data.items.add(new File([new Uint8Array(16 * 1024 * 1024 + 1)], 'Above.jpg', {type: 'image/jpeg'}));
            input.files = data.files;
            input.dispatchEvent(new Event('change', {bubbles: true}));
        });
        const prepare = dialog.getByRole('button', {name: 'Prepare 1 copy'});
        await prepare.press('Enter');
        await rows.first().getByText(/Could not prepare this JPG/).waitFor();
        assert.equal(await rows.locator('input:disabled').count(), 3);
        assert.ok(await apply.isDisabled());
        await rows.first().locator('[data-queue-remove]').press('Enter');
        assert.equal(await dialog.locator('.queue-copies').isVisible(), false);
        assert.equal(await dialog.locator('[data-state=error]').count(), 2);
        assert.ok(await apply.isDisabled());
        assert.deepEqual(await control({op: 'state'}), before);
    });
}
