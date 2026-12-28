import assert from 'node:assert/strict';

export function registerImageInspection({test, setup, button, asset, endpoint, studio, cabin, hero, desk}) {
    const view = picker => picker.locator('.inspect-window[open]');
    const focused = el => el.evaluate(node => node === document.activeElement);
    async function ready(viewer, name) {
        await viewer.getByRole('heading', {name, exact:true}).waitFor();
        await viewer.locator('img:visible').evaluate(image => image.decode());
        assert.match(await viewer.locator('[data-inspect-size]').innerText(), /^\d+ × \d+ px$/);
    }

    test('Image inspection keeps search, customized text and focus through zoom, navigation and Escape', async t => {
        const {page, picker, browse, choose, search, stack, writes} = await setup(t);
        const before = await stack();
        await browse();
        await choose(asset.original_name);
        const description = picker.getByLabel('Description on this page');
        await description.fill('These words only belong on this page');
        await search.fill('metadata');
        await search.press('Enter');
        await button(picker, asset.original_name).waitFor();
        await page.keyboard.press('p');
        const viewer = view(picker);
        await ready(viewer, asset.original_name);
        assert.equal(await viewer.locator('[data-inspect-description]').innerText(), asset.alt_text);
        assert.ok(await button(viewer, 'Selected').isDisabled());
        assert.ok(await focused(button(viewer, 'Close image preview')));
        await page.keyboard.press('Control+s');
        await page.keyboard.press('Escape');
        assert.ok(await focused(button(picker, asset.original_name)));
        assert.equal(await search.inputValue(), 'metadata');
        await choose('Illustrations');
        await button(picker, 'Design studio').press('ArrowRight');
        const adjacent = await picker.locator('.media-grid button:focus').getAttribute('aria-label');
        await page.keyboard.press('Tab');
        assert.ok(await focused(button(picker, 'Preview ' + adjacent)));
        await page.keyboard.press('Enter');
        await ready(viewer, adjacent);
        await page.keyboard.press('Home');
        await ready(viewer, 'Design studio');
        assert.equal(await button(viewer, 'Previous image').getAttribute('aria-disabled'), 'true');
        assert.ok(await button(viewer, 'In use').isDisabled());
        await page.keyboard.press('ArrowRight');
        await ready(viewer, adjacent);
        await page.keyboard.press('End');
        assert.equal(await button(viewer, 'Next image').getAttribute('aria-disabled'), 'true');
        await button(viewer, 'Previous image').press('Enter');
        await button(viewer, 'Close image preview').press('Enter');
        assert.ok(await focused(button(picker, 'Preview ' + adjacent)));
        assert.equal(await description.inputValue(), 'These words only belong on this page');
        await choose('Cancel');
        assert.deepEqual(await stack(), before);
        assert.deepEqual(writes(), []);
    });

    test('Image inspection moves through a gallery without reordering, deselecting or applying a photo twice', async t => {
        const gallery = {type:'gallery', heading:'Rooms', items:[studio]};
        const {picker, browse, choose, stack, writes, ready:canvasReady, command} = await setup(t, [gallery], 390);
        const before = await stack();
        await browse('Add photos');
        await choose(asset.original_name);
        await choose('Illustrations');
        await choose('Planning desk');
        await choose('Preview Planning desk');
        const viewer = view(picker);
        await ready(viewer, 'Planning desk');
        assert.ok(await button(viewer, 'Selected').isDisabled());
        await button(viewer, 'Close image preview').press('Enter');
        await choose('Preview Forest cabin');
        await ready(viewer, 'Forest cabin');
        await button(viewer, 'Select image').click();
        assert.ok(await focused(button(picker, 'Forest cabin')));
        assert.deepEqual(await stack(), before);
        assert.equal(await picker.locator('.gallery-choice').count(), 3);
        await choose('Add 3 photos');
        await canvasReady();
        assert.deepEqual((await stack())[0].items, [studio, asset.public_path, desk, cabin]);
        await command('Undo block change');
        await canvasReady();
        assert.deepEqual(await stack(), before);
        assert.deepEqual(writes(), []);
    });

    for (const [width, height, size] of [[320,568,100], [390,844,200], [568,320,100], [768,900,100], [1440,950,100]]) {
        test(`Image inspection fits at ${width}×${height} with ${size}% text and pans at natural resolution`, async t => {
            const {page, picker, browse, choose, stack, writes} = await setup(t, [hero], width);
            const before = await stack();
            await page.setViewportSize({width,height});
            await browse();
            await choose('Illustrations');
            await page.evaluate(zoom => document.documentElement.style.fontSize = zoom + '%', size);
            if (width === 1440) await page.emulateMedia({forcedColors:'active',reducedMotion:'reduce'});
            const opener = button(picker, 'Preview Forest cabin');
            await opener.click();
            const viewer = view(picker);
            await ready(viewer, 'Forest cabin');
            const fit = async () => {
                const overflow = await viewer.evaluate(root => [root,...root.querySelectorAll(
                    '.inspect-stage, .inspect-top, .inspect-actions, .inspect-info, button'
                )].filter(el => el.scrollWidth > el.clientWidth + 2 || el.matches('button') &&
                    Math.min(el.getBoundingClientRect().width, el.getBoundingClientRect().height) < 44).map(el => el.className));
                assert.deepEqual(overflow, []);
            };
            await fit();
            const region = viewer.getByRole('region', {name:'Full image'});
            const image = region.locator('img');
            assert.equal(await image.getAttribute('src'), cabin);
            assert.ok(await image.evaluate(img => getComputedStyle(img).objectFit === 'contain' &&
                img.offsetWidth <= img.parentElement.clientWidth && img.offsetHeight <= img.parentElement.clientHeight));
            await button(viewer, 'Actual size').press('Enter');
            assert.ok(await focused(region));
            assert.ok(await image.evaluate(img => img.offsetWidth === img.naturalWidth && img.offsetHeight === img.naturalHeight));
            if (width <= 768) assert.ok(await region.evaluate(el => el.scrollLeft > 0));
            if (width === 320) {
                const start = await region.evaluate(el => el.scrollLeft);
                const box = await region.boundingBox();
                await page.mouse.move(box.x + 140, box.y + 60);
                await page.mouse.down();
                await page.mouse.move(box.x + 60, box.y + 60, {steps:4});
                await page.mouse.up();
                assert.ok(await region.evaluate(el => el.scrollLeft) > start);
                await region.focus();
            }
            await page.keyboard.press('ArrowLeft');
            assert.equal(await image.getAttribute('src'), cabin, 'Arrow keys pan the original while zoomed');
            await fit();
            await button(viewer, 'Fit image').press('Enter');
            assert.ok(await region.evaluate(el => el.scrollLeft === 0 && el.scrollTop === 0));
            if (width === 320) {
                const box = await region.boundingBox();
                await page.mouse.move(box.x + 210, box.y + 85);
                await page.mouse.down();
                await page.mouse.move(box.x + 110, box.y + 85);
                await page.mouse.up();
                assert.notEqual(await image.getAttribute('src'), cabin);
                await button(viewer, 'Previous image').click();
                await ready(viewer, 'Forest cabin');
            }
            await page.keyboard.press('Escape');
            assert.equal(await viewer.count(), 0);
            assert.ok(await focused(opener));
            await choose('Cancel');
            assert.deepEqual(await stack(), before);
            assert.deepEqual(writes(), []);
        });
    }

    test('Image inspection accepts a zoom tap immediately after a swipe and pans without changing photos', async t => {
        const {page, picker, browse, choose, stack, writes} = await setup(t, [hero], 390);
        const before = await stack();
        await page.setViewportSize({width:390, height:844});
        await browse();
        await choose('Illustrations');
        await choose('Preview Forest cabin');
        const viewer = view(picker);
        await ready(viewer, 'Forest cabin');
        const region = viewer.getByRole('region', {name:'Full image'});
        const image = region.locator('img:visible');
        // A mouse drag does not exercise Chromium's native touch fling handling.
        const session = await page.context().newCDPSession(page);
        await session.send('Emulation.setTouchEmulationEnabled', {enabled:true});
        async function gesture(target, distance) {
            const box = await target.boundingBox();
            const start = box.x + box.width * (distance ? .75 : .5);
            const touch = (type, x) => session.send('Input.dispatchTouchEvent', {
                type, touchPoints: x === undefined ? [] : [{id:1, x, y:box.y + box.height / 2}],
            });
            await touch('touchStart', start);
            if (distance) for (let step = 1; step <= 10; ++step) await touch('touchMove', start - step * distance / 10);
            await touch('touchEnd');
        }
        await gesture(region, 160);
        await viewer.getByRole('heading', {name:'Forest cabin'}).waitFor({state:'hidden'});
        await image.evaluate(img => img.decode());
        const second = await image.getAttribute('src');
        assert.notEqual(second, cabin);
        await gesture(button(viewer, 'Actual size'), 0);
        await button(viewer, 'Fit image').waitFor();
        const left = await region.evaluate(el => el.scrollLeft);
        await gesture(region, 160);
        await page.waitForFunction(start => document.querySelector('.inspect-scroller').scrollLeft > start, left);
        assert.equal(await image.getAttribute('src'), second);
        assert.deepEqual(await stack(), before);
        assert.deepEqual(writes(), []);
    });

    test('Image inspection refuses a missing image and keeps a filename as plain text', async t => {
        const {page, picker, browse, choose, stack, writes} = await setup(t);
        const before = await stack();
        const original_name = '<img src=x onerror=BAD()> & morning.png';
        await page.route(endpoint, route => route.fulfill({json:{
            service:10, assets:[{...asset, original_name, available:true}], nextBefore:null,
        }}));
        await page.route('**' + asset.public_path, route => route.abort());
        await browse();
        await choose('Preview ' + original_name);
        const viewer = view(picker);
        await viewer.getByText(/Image unavailable/).waitFor();
        assert.equal(await viewer.getByRole('heading').innerText(), original_name);
        assert.equal(await viewer.locator('h3 img,script').count(), 0);
        assert.ok(await button(viewer, 'Unavailable').isDisabled());
        assert.ok(await button(viewer, 'Actual size').isDisabled());
        await page.keyboard.press('Escape');
        assert.ok(await button(picker, 'Use image').isDisabled());
        await choose('Cancel');
        assert.deepEqual(await stack(), before);
        assert.deepEqual(writes(), []);
    });
}
