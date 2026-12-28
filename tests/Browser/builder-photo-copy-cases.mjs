import assert from 'node:assert/strict';
import {spawnSync} from 'node:child_process';

export function registerPhotoCopyCases({test, open, origin}) {
    const hero = {type: 'hero', heading: 'Studio weekends', image_url: '/assets/builder-demos/studio-hero.webp', image_alt: 'Studio'};
    const endpoint = origin + '/services/10/media/picker';
    const asset = {id: 1, original_name: 'Pine-lodge-web.jpg', alt_text: 'Timber lodge among the pines', public_path: '/uploads/service-10/sample.png'};
    async function start(t, width) {
        const tools = await open(t, [hero], width);
        const {page, editor, command} = tools;
        const uploads = [];
        await page.route(endpoint + '*', async route => {
            if (route.request().method() === 'POST') {
                uploads.push(route.request());
                return route.fulfill({json: {service: 10, asset, reused: false}});
            }
            return route.fallback();
        });
        await command('Replace image');
        await command('Upload');
        const panel = editor.locator('.visual-media[open]');
        const choose = panel.locator('[type=file]');
        const prepare = panel.getByRole('button', {name: 'Prepare copy'});
        const upload = panel.getByRole('button', {name: 'Upload image'});
        const status = panel.locator('.media-copy [role=status]');
        return {...tools, panel, choose, prepare, upload, status, uploads};
    }

    // Make a real large JPEG from a bundled fixture with identifiable metadata.
    // Dropping a local file into the control does not make any network request.
    async function largePhoto(choose) {
        const size = await choose.evaluate(async input => {
            const img = new Image();
            img.src = '/assets/builder-demos/stay-hero.webp';
            await img.decode();
            const canvas = document.createElement('canvas');
            canvas.width = 3000;
            canvas.height = 2000;
            canvas.getContext('2d').drawImage(img, 0, 0, canvas.width, canvas.height);
            const jpeg = await new Promise(resolve => canvas.toBlob(resolve, 'image/jpeg', 1));
            const comment = new Uint8Array(65002);
            comment.set([255, 254, 253, 232]); // COM marker and 65,000-byte segment.
            comment.set(new TextEncoder().encode('Source-only fixture metadata'), 4);
            const file = new File([jpeg.slice(0, 2), ...Array(6).fill(comment), jpeg.slice(2)], 'Pine-lodge.jpg', {type: 'image/jpeg'});
            const data = new DataTransfer();
            data.items.add(file);
            input.files = data.files;
            input.dispatchEvent(new Event('change', {bubbles: true}));
            return file.size;
        });
        assert.ok(size > 2097152, 'fixture must exceed the upload limit, got ' + size);
    }

    for (const width of [320, 1440]) test('Large photo prepares a local JPEG and uploads only the reviewed copy at ' + width, async t => {
        const {panel, choose, prepare, upload, status, uploads, writes, stack, command, ready} = await start(t, width);
        const before = await stack();
        await largePhoto(choose);
        assert.ok(await upload.isDisabled());
        assert.match(await status.innerText(), /exceeds the 2 MB/);
        const size = panel.getByLabel('Longest side');
        await panel.getByLabel('Library description').fill(asset.alt_text);
        await prepare.press('Enter');
        await panel.getByText(/Copy ready/).waitFor();
        assert.match(await status.innerText(), /2400 × 1600/);
        assert.ok(await upload.isEnabled());
        await size.selectOption('1600');
        assert.ok(await upload.isDisabled());
        assert.ok(await panel.locator('.media-preview img').isHidden());
        await prepare.press('Enter');
        await panel.getByText(/Copy ready/).waitFor();
        assert.match(await status.innerText(), /1600 × 1067/);
        assert.deepEqual(await panel.locator('.media-preview img').evaluate(async image => {
            await image.decode();
            return [image.src.startsWith('blob:'), image.naturalWidth, image.naturalHeight];
        }), [true, 1600, 1067]);
        assert.ok(await panel.evaluate(el => [el, ...el.querySelectorAll('.media-upload,.media-copy, .media-copy button, .media-selection')]
            .every(node => node.scrollWidth <= node.clientWidth + 1)));
        assert.equal(uploads.length, 0);
        await upload.press('Enter');
        await panel.getByRole('button', {name: 'Use image'}).waitFor();
        assert.equal(uploads.length, 1);
        const data = uploads[0].postDataBuffer();
        assert.ok(!data.includes('Source-only fixture metadata'));
        assert.ok(data.includes(asset.alt_text));
        assert.ok(data.includes('filename="Pine-lodge-web.jpg"'));
        const offset = data.indexOf(Buffer.from([255, 216, 255]));
        const end = data.indexOf(Buffer.from([255, 217]), offset);
        assert.ok(offset > 0 && end > offset);
        const bytes = data.subarray(offset, end + 2);
        assert.ok(bytes.length <= 2097152);
        const checked = spawnSync(process.env.PHP_BINARY || 'php', ['-r',
            'require "tests/bootstrap.php"; $b=stream_get_contents(STDIN); echo App\\Services\\WebsiteMedia::imageMime($b), " ", implode("x", array_slice(getimagesizefromstring($b),0,2));'
        ], {input: bytes});
        assert.equal(checked.status, 0, checked.stderr.toString());
        assert.equal(checked.stdout.toString(), 'image/jpeg 1600x1067');
        assert.deepEqual(await stack(), before);
        await command('Use image');
        await ready();
        assert.equal((await stack())[0].image_url, asset.public_path);
        assert.deepEqual(writes(), []);
    });

    test('Large photo rejects unreadable and excessive input without sending a file to Media', async t => {
        const {panel, prepare, status, upload, choose, uploads, writes} = await start(t, 390);
        const buffer = Buffer.alloc(2097153);
        await choose.setInputFiles({name: 'broken.jpg', mimeType: 'image/jpeg', buffer});
        await prepare.press('Enter');
        await panel.getByText(/Could not read this photo/).waitFor();
        assert.ok(await upload.isDisabled());
        // The source dimensions are checked before any full bitmap is decoded.
        buffer.set([0xff, 0xd8, 0xff, 0xc0, 0, 8, 8, 0x1f, 0x40, 0x1f, 0x40, 3]);
        await choose.setInputFiles({name: 'huge.jpg', mimeType: 'image/jpeg', buffer});
        await prepare.press('Enter');
        await panel.getByText(/too large to prepare/).waitFor();
        assert.ok(await upload.isDisabled());
        await choose.setInputFiles({name: 'animation.gif', mimeType: 'image/gif', buffer});
        assert.ok(await status.isHidden());
        assert.ok(await upload.isDisabled());
        assert.match(await panel.locator('[data-media-message]').innerText(), /up to 2 MB/);
        await panel.getByRole('button', {name: 'Cancel'}).press('Enter');
        assert.equal(uploads.length, 0);
        assert.deepEqual(writes(), []);
    });

    test('Large photo discards late copies on replacement and closing, then revokes the local preview', async t => {
        const {panel, choose, prepare, upload, uploads, stack, page, call, writes} = await start(t, 1440);
        const before = await stack();
        await page.evaluate(() => {
            const encode = HTMLCanvasElement.prototype.toBlob;
            HTMLCanvasElement.prototype.toBlob = function (callback, ...args) {
                encode.call(this, blob => {
                    if (this.width !== 2400) return callback(blob);
                    window.finishCopy = () => { window.finishCopy = null; callback(blob); };
                }, ...args);
            };
        });
        await largePhoto(choose);
        await prepare.press('Enter');
        await page.waitForFunction(() => !!window.finishCopy);
        assert.ok(await upload.isDisabled());
        const {bytes} = await call({photo: true});
        await choose.setInputFiles({name: 'New photo.png', mimeType: 'image/png', buffer: bytes});
        const local = await panel.locator('.media-preview img').evaluate(async img => { await img.decode(); return img.src; });
        await page.evaluate(() => window.finishCopy());
        assert.equal(await panel.locator('.media-preview img').getAttribute('src'), local);
        assert.equal(await panel.locator('[data-media-name]').innerText(), 'New photo.png');
        assert.ok(await upload.isEnabled());
        await largePhoto(choose);
        assert.ok(await page.evaluate(async url => {
            const img = new Image();
            img.src = url;
            return img.decode().then(() => false, () => true);
        }, local));
        await prepare.press('Enter');
        await page.waitForFunction(() => !!window.finishCopy);
        await page.keyboard.press('Escape');
        await panel.waitFor({state: 'detached'});
        await page.evaluate(() => window.finishCopy());
        assert.equal(uploads.length, 0);
        assert.deepEqual(await stack(), before);
        assert.deepEqual(writes(), []);
    });
}
