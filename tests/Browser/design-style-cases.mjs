import assert from 'node:assert/strict';

const botanical = 'pine.bands.editorial.roomy';
const custom = 'plum.frame.editorial.compact';
const show = dialog => dialog.getByRole('button', {name: 'Styles', exact: true}).press('Enter');
const choose = (dialog, name) => dialog.getByRole('button', {name, exact: true}).press('Space');
const query = (dialog, name) => dialog.locator('[data-screen] iframe:visible').evaluate(
    (frame, param) => new URL(frame.src).searchParams.get(param), name);

async function verify(target, accent, tones, spacing, roles) {
    assert.equal(await target.locator('html').evaluate(el => getComputedStyle(el).getPropertyValue('--accent').trim()), accent);
    const blocks = await target.locator('main > [data-builder-block]').evaluateAll(nodes => nodes.map(el => [
        el.dataset.tone, el.dataset.spacing, el.querySelector('h1,h2')?.dataset.textStyle ?? null,
    ]));
    assert.deepEqual(blocks, tones.map((tone, i) => [tone, spacing, roles[i]]));
}

export function registerSampleStyles({test, environment, origin, register, storageKey, sample, ready, arranged, insertPricing}) {
    test('Design styles combine with sections, survive signup and stay out of account and plan requests', async t => {
        const {page, requests} = await environment(t, {width: 390, theme: 'dark'});
        const stored = () => page.evaluate(k => sessionStorage.getItem(k), storageKey);
        const dialog = await sample(page);
        const outside = [];
        page.on('request', r => {
            if (!new URL(r.url()).pathname.startsWith('/designs/')) outside.push([r.url(), r.postData()]);
        });
        await show(dialog);
        await choose(dialog, 'Botanical');
        const preview = await ready(dialog, 5);
        await verify(preview, '#10644c', ['light', 'tint', 'light', 'tint', 'light'], 'roomy',
            ['display', 'heading', 'heading', 'heading', 'heading']);
        assert.equal(await query(dialog, 'design_style'), botanical);
        assert.equal(await query(dialog, 'design_sections'), null);
        assert.equal(await stored(), null);
        await choose(dialog, 'Sections');
        await insertPricing(dialog);
        await dialog.locator('[data-apply]').press('Enter');
        await ready(dialog, 6);
        await show(dialog);
        await choose(dialog, 'Preview original style');
        await ready(dialog, 6);
        assert.equal(await query(dialog, 'design_style'), null);
        assert.equal(await query(dialog, 'design_sections'), arranged);
        assert.ok(await dialog.locator('[data-keep]').isHidden());
        await choose(dialog, 'Back to my style');
        await ready(dialog, 6);
        await dialog.locator('[data-keep]:enabled').press('Enter');
        await page.waitForURL(origin + '/#website-plans');
        const kept = 'flowers:' + arranged + '~' + botanical;
        assert.equal(await stored(), kept);
        await page.getByRole('link', {name: 'Choose Starter'}).press('Enter');
        await page.waitForURL(origin + '/register?plan=22');
        assert.equal(await page.locator('.kept-style').textContent(), 'Botanical style');
        const cover = page.locator('.kept-photo');
        assert.equal(await cover.getAttribute('src'), '/assets/builder-demos/flowers-hero.webp');
        await cover.evaluate(img => img.decode());
        await page.getByRole('button', {name: 'Review layout'}).press('Enter');
        await ready(dialog, 6);
        await show(dialog);
        await choose(dialog, 'Plum');
        await dialog.getByLabel('Backgrounds', {exact: true}).selectOption('frame');
        await dialog.getByLabel('Spacing', {exact: true}).selectOption('compact');
        await ready(dialog, 6);
        assert.equal(await query(dialog, 'design_style'), custom);
        assert.equal(await stored(), kept);
        await choose(dialog, 'Update layout');
        assert.equal(await stored(), 'flowers:' + arranged + '~' + custom);
        await register(page);
        await page.waitForURL(origin + '/catalog?plan=22#plan-22');
        assert.equal(await page.locator('[data-signup-choice] .kept-style').textContent(), 'Custom style');
        assert.doesNotMatch(JSON.stringify(outside), /design_style|design_sections|pine\.bands|plum\.frame|surf\.pricing/);
        assert.equal(requests.filter(r => r.method !== 'GET').length, 1);
        await page.getByRole('button', {name: 'Forget design'}).press('Enter');
        assert.equal(await stored(), null);
    });

    test('Design styles render every preset on every starter at phone, tablet and desktop widths', {timeout: 180000}, async t => {
        const {page, requests} = await environment(t, {width: 320});
        const dialog = await sample(page);
        const designs = await page.locator('[data-start-design]').evaluateAll(items => items.map(el => el.dataset.startDesign));
        const presets = await dialog.locator('[data-preset]').evaluateAll(items => items.map(el => el.dataset.preset));
        assert.ok(designs.length >= 16 && presets.length >= 6);
        const starters = new Set(designs);
        const widths = [320, 768, 1200];
        let progress = '';
        let checked = 0;
        try {
            for (const key of starters) {
                for (const style of presets) {
                    const example = key + ' • ' + style;
                    progress = example + ' navigation';
                    const response = await page.goto(origin + '/designs/' + key + '/preview?design_style=' + style);
                    assert.equal(response.status(), 200, example);
                    assert.equal(await page.locator('.preview-banner').getAttribute('data-design-style'), style);
                    assert.equal(await page.locator('form, script, iframe, object, embed').count(), 0);
                    // A lazy image may not have a selected resource when navigation
                    // completes. Start every load first, then require actual decoding
                    // within the fixture's normal action timeout for this preview.
                    progress = example + ' image loading and decode';
                    const decoded = await page.waitForFunction(async () => {
                        const images = [...document.querySelectorAll('main img')];
                        for (const image of images) image.loading = 'eager';
                        await Promise.all(images.map(image => image.decode()));
                        return images.every(image => image.complete && image.naturalWidth > 0 && image.naturalHeight > 0);
                    });
                    assert.equal(await decoded.jsonValue(), true);
                    // Start the next preview at the current edge to avoid resizing
                    // from desktop straight back to phone between every pair.
                    for (const width of widths) {
                        progress = example + ' at ' + width;
                        if (page.viewportSize().width !== width || page.viewportSize().height !== 850) {
                            await page.setViewportSize({width, height: 850});
                        }
                        const fits = await page.evaluate(expected => {
                            const sections = [...document.querySelectorAll('main > [data-builder-block]')];
                            return innerWidth === expected && document.documentElement.scrollWidth <= innerWidth
                                && sections.length >= 2 && sections.every(el => el.scrollWidth <= el.clientWidth + 1);
                        }, width);
                        assert.ok(fits, progress);
                        checked++;
                    }
                    widths.reverse();
                }
            }
        } catch (error) {
            throw new Error(progress + ' failed after ' + checked + ' viewport checks', {cause: error});
        }
        assert.equal(checked, starters.size * presets.length * widths.length);
        t.diagnostic(checked + ' viewport checks completed');
        assert.ok(requests.every(r => r.method === 'GET'));
    });

    test('Design styles reject damaged tab data, cancel cleanly and guard a newer selection', async t => {
        const {page, requests} = await environment(t, {width: 320});
        await page.goto(origin + '/register?plan=22');
        const hint = page.locator('[data-design-memory]');
        const keep = async value => hint.evaluate((el, text) => {
            sessionStorage.setItem(el.dataset.designMemory, text);
            el.dispatchEvent(new Event('change'));
        }, value);
        for (const bad of ['', 'base.base.base.base', 'url(x).light.quiet.roomy', 'pine.light.quiet',
            'pine.light.quiet.roomy~', 'pine.light.quiet.roomy:flowers.hero,flowers.form', 'x'.repeat(1100)]) {
            await keep('flowers~' + bad);
            assert.ok(await hint.isHidden());
            assert.equal(await hint.locator('[data-mix-design]').getAttribute('data-preview'), null);
        }
        const value = 'flowers~' + botanical;
        await keep(value);
        const dialog = page.locator('.design-layout[open]');
        const review = hint.getByRole('button', {name: 'Review layout'});
        await review.press('Enter');
        await ready(dialog, 5);
        await show(dialog);
        await choose(dialog, 'Journal');
        await ready(dialog, 5);
        await page.keyboard.press('Escape');
        assert.equal(await page.evaluate(k => sessionStorage.getItem(k), storageKey), value);
        await review.press('Enter');
        await ready(dialog, 5);
        await show(dialog);
        await choose(dialog, 'Reset style');
        await ready(dialog, 5);
        assert.equal(await query(dialog, 'design_style'), null);
        await page.evaluate(k => sessionStorage.setItem(k, 'vinyl'), storageKey);
        await choose(dialog, 'Update layout');
        assert.match(await dialog.locator('[data-note]').innerText(), /pick has changed/);
        assert.equal(await page.evaluate(k => sessionStorage.getItem(k), storageKey), 'vinyl');
        assert.ok(requests.every(r => r.method === 'GET'));
    });
}

export function registerBuilderStyles({test, open, ready, fits, arranged, editAndPublish}) {
    test('Design styles travel with a kept mix through editing, first save, preview and publication', async t => {
        const data = await open(t, 1200, 'flowers:' + arranged + '~' + custom);
        const {page, dialog, edit, ids} = data;
        await show(dialog);
        const check = target => verify(target, '#693596', ['dark', 'light', 'tint', 'light', 'tint', 'dark'],
            'compact', ['display', 'heading', 'heading', 'heading', 'heading', 'heading']);
        const checkRestoredPreview = async () => {
            // Style-only Undo can leave the old six-block frame visible while the restored preview loads.
            await dialog.locator('[data-screen][aria-busy="false"] iframe:visible[src*="design_style=' + custom + '"]').waitFor();
            assert.equal(await query(dialog, 'design_style'), custom);
            await check(await ready(dialog, 6));
        };
        await checkRestoredPreview();
        assert.equal(await dialog.locator('[data-color][aria-pressed=true]').getAttribute('aria-label'), 'Plum');
        const reset = dialog.locator('[data-reset-style]');
        await reset.evaluate(button => {
            button.addEventListener('blur', () => {
                button.dataset.disabledAtBlur = String(button.disabled);
            }, {once: true});
        });
        await choose(dialog, 'Reset style');
        await ready(dialog, 6);
        assert.equal(await reset.getAttribute('data-disabled-at-blur'), 'false', 'move focus before disabling Reset');
        assert.ok(await reset.isDisabled());
        assert.ok(await dialog.locator('[data-show-styles]').evaluate(el => el === document.activeElement));
        assert.equal(await ids(), arranged);
        assert.equal(await query(dialog, 'design_style'), null);
        await page.keyboard.press('Control+z');
        await checkRestoredPreview();
        await choose(dialog, 'Sections');
        await dialog.locator('[data-reset]').press('Enter');
        await ready(dialog, 5);
        assert.equal(await ids(), null);
        assert.equal(await query(dialog, 'design_style'), custom);
        await page.keyboard.press('Control+z');
        await checkRestoredPreview();
        await edit.press('Enter');
        await page.waitForURL(u => u.searchParams.get('design_style') === custom && u.searchParams.get('design_sections') === arranged);
        await editAndPublish(data, 'A garden in bloom', '#693596', 'flowers');
        await check(page);
        assert.equal(await page.locator('[data-design-style], [data-site-accent]').count(), 0);
    });

    test('Style history keeps keyboard focus as actions become unavailable', async t => {
        const {dialog, page} = await open(t, 390);
        const styles = dialog.locator('[data-show-styles]');
        const assertStyleFocus = async expected => {
            await ready(dialog, 5);
            assert.equal(await query(dialog, 'design_style'), expected);
            assert.ok(await styles.evaluate(el => el === document.activeElement));
        };
        await show(dialog);
        await choose(dialog, 'Botanical');
        await ready(dialog, 5);
        await choose(dialog, 'Undo change');
        await assertStyleFocus(null);
        await choose(dialog, 'Redo change');
        await assertStyleFocus(botanical);
        await choose(dialog, 'Preview original style');
        await ready(dialog, 5);
        await page.keyboard.press('Control+z');
        await assertStyleFocus(null);
        await page.keyboard.press('Control+Shift+z');
        await assertStyleFocus(botanical);
        await choose(dialog, 'Preview original style');
        await ready(dialog, 5);
        await dialog.locator('[data-end-comparison]').focus();
        await page.keyboard.press('Control+z');
        await assertStyleFocus(null);
    });

    test('Design styles block a matching layout with stale styling, then retry the exact selection', async t => {
        const {dialog, context, edit, requests, page} = await open(t, 390, 'flowers~' + botanical);
        const old = await dialog.frameLocator('[data-screen] iframe:visible').locator('main > [data-builder-block]')
            .evaluateAll(nodes => nodes.map(el => el.dataset.layout));
        await context.route('**/pages/create?**', route => route.fulfill({
            contentType: 'text/html',
            body: '<div class="preview-banner" data-design-style="' + botanical + '"></div><main>'
                + old.map(id => '<section data-builder-block data-layout="' + id + '"></section>').join('') + '</main>',
        }), {times: 1});
        await show(dialog);
        await choose(dialog, 'Midnight');
        await dialog.locator('[data-retry]').waitFor();
        assert.equal(await edit.getAttribute('href'), null);
        await dialog.locator('[data-retry]').press('Enter');
        await verify(await ready(dialog, 5), '#005d84', Array(5).fill('dark'), 'normal', ['display', null, null, null, null]);
        assert.equal(new URL(await edit.getAttribute('href')).searchParams.get('design_style'), 'ocean.night.feature.base');
        await choose(dialog, 'Preview original style');
        await ready(dialog, 5);
        assert.equal(await edit.getAttribute('href'), null);
        await page.keyboard.press('Escape');
        await ready(dialog, 5);
        await page.keyboard.press('Escape');
        assert.ok(await page.locator('[data-compare-kept]').isHidden());
        assert.ok(requests.every(r => r.method === 'GET'));
    });

    test('Design styles let keyboard users browse both toolbars without changing the page on focus', async t => {
        const {dialog, page, requests} = await open(t, 1200);
        await show(dialog);
        const keyboard = page.keyboard;
        const focused = () => dialog.locator('button:focus').evaluate(button =>
            button.dataset.look || button.dataset.color);
        const start = requests.length;
        await keyboard.press('Tab');
        assert.equal(await focused(), 'Journal');
        await keyboard.press('ArrowDown');
        assert.equal(await focused(), 'Botanical');
        await keyboard.press('ArrowRight');
        assert.equal(await focused(), 'Gallery');
        await keyboard.press('Home');
        await keyboard.press('ArrowLeft');
        assert.equal(await focused(), 'Letterpress');
        assert.equal(requests.length, start);
        assert.ok(await dialog.locator('[data-undo]').isDisabled());
        await keyboard.press('Enter');
        await ready(dialog, 5);
        await keyboard.press('Tab');
        assert.equal(await focused(), 'plum');
        await keyboard.press('End');
        assert.equal(await focused(), 'slate');
        await keyboard.press('ArrowRight');
        assert.equal(await focused(), 'base');
        await keyboard.press('ArrowRight');
        assert.equal(await focused(), 'ruby');
        await keyboard.press('Space');
        await ready(dialog, 5);
        assert.equal(await query(dialog, 'design_style'), 'ruby.light.quiet.compact');
        await keyboard.press('Tab');
        assert.ok(await dialog.getByLabel('Backgrounds', {exact: true}).evaluate(el => el === document.activeElement));
        await keyboard.press('Control+z');
        await ready(dialog, 5);
        assert.equal(await query(dialog, 'design_style'), 'plum.light.quiet.compact');
    });

    test('Design styles retain the place being reviewed across reflow, comparison and undo', async t => {
        const {dialog, page} = await open(t, 390);
        await show(dialog);
        const preview = await ready(dialog, 5);
        const inside = () => preview.locator('main > [data-builder-block]').nth(2).evaluate(block => {
            const view = block.ownerDocument.defaultView;
            const rect = block.getBoundingClientRect();
            return (view.innerHeight / 4 - rect.top) / rect.height;
        });
        await preview.locator('main > [data-builder-block]').nth(2).evaluate(block => {
            const view = block.ownerDocument.defaultView;
            const rect = block.getBoundingClientRect();
            view.scrollBy({top: rect.top + rect.height / 3 - view.innerHeight / 4, behavior: 'instant'});
        });
        const before = await inside();
        assert.ok(Math.abs(before - 1 / 3) < .01);
        for (const name of ['Botanical', 'Preview original style', 'Back to my style', 'Studio']) {
            await choose(dialog, name);
            await ready(dialog, 5);
            assert.ok(Math.abs(await inside() - before) < .02, name + ' keeps the same part of the section in view');
        }
        await page.keyboard.press('Control+z');
        await ready(dialog, 5);
        assert.ok(Math.abs(await inside() - before) < .02);
        assert.equal(await query(dialog, 'design_style'), botanical);
    });

    test('Design styles fit phone, landscape, tablet, desktop, forced colors and doubled text', async t => {
        const {page, dialog} = await open(t, 390);
        await show(dialog);
        const presets = dialog.locator('[data-preset]');
        const count = await presets.count();
        assert.equal(count, 6);
        for (const [i, [width, height, scale]] of [
            [320, 568, 1], [568, 320, 1], [768, 950, 1], [1200, 760, 1], [1200, 760, 2], [320, 640, 2],
            [480, 320, 1], [320, 320, 1], [667, 375, 2], [390, 844, 1],
        ].entries()) {
            await page.setViewportSize({width, height});
            await page.emulateMedia({forcedColors: scale === 2 ? 'active' : 'none', reducedMotion: 'reduce'});
            await page.evaluate(v => document.documentElement.style.fontSize = v * 100 + '%', scale);
            const preset = presets.nth(i % count);
            await preset.press('Enter');
            await ready(dialog, 5);
            assert.equal(await preset.getAttribute('aria-pressed'), 'true');
            assert.equal(await query(dialog, 'design_style'), await preset.getAttribute('data-preset'));
            await fits(dialog);
            const dimensions = await dialog.locator('.layout-styles').evaluate(el => ({
                height: el.clientHeight, width: el.clientWidth, contentWidth: el.scrollWidth,
            }));
            assert.ok(dimensions.height > 40 && dimensions.contentWidth <= dimensions.width + 1,
                JSON.stringify({width, height, scale, dimensions}));
            assert.deepEqual(await dialog.locator('.layout-views button').evaluateAll(buttons => buttons.map(button => {
                const range = document.createRange();
                range.selectNodeContents([...button.childNodes].find(node => node.nodeType === 3 && node.textContent.trim()));
                return range.getClientRects().length;
            })), [1, 1], 'single-line switcher at ' + width + ' and ' + scale + 'x text');
            await dialog.getByLabel('Headings', {exact: true}).selectOption('quiet');
            await ready(dialog, 5);
            await dialog.locator('[data-expand]').press('Enter');
            await choose(dialog, 'Show styles');
        }
    });
}
