import assert from 'node:assert/strict';
import {mkdirSync} from 'node:fs';
import {resolve} from 'node:path';

const customize = page => page.locator('.design-layout[open]');
const arranged = 'flowers.hero,surf.pricing,flowers.content,flowers.process,flowers.faq,flowers.form';
const row = (dialog, id) => dialog.locator('li').filter({has: dialog.page().locator('[data-swatch="' + id + '"]')});

async function shot(page, name) {
    const dir = process.env.DESIGN_LAYOUT_SCREENSHOTS;
    if (dir) {
        mkdirSync(dir, {recursive: true});
        await page.screenshot({path: resolve(dir, 'Layout-' + page.viewportSize().width + '-' + name + '.png')});
    }
}

async function fits(dialog) {
    const issues = await dialog.evaluate(node => [node, ...node.querySelectorAll('.layout-top, .layout-panel, .layout-scroll, .layout-options, .layout-label, footer, button, li')]
        .filter(el => el.clientWidth && (el.scrollWidth > el.clientWidth + 1 ||
            (el.matches('button,li') && el.scrollHeight > el.clientHeight + 1)))
        .map(el => [el.className, el.getAttribute('aria-label'), el.clientWidth, el.scrollWidth, el.clientHeight, el.scrollHeight]));
    assert.deepEqual(issues, []);
}

async function ready(dialog, expected) {
    const frame = dialog.locator('[data-screen][aria-busy="false"] iframe:visible');
    await frame.waitFor();
    assert.equal(await frame.getAttribute('sandbox'), 'allow-same-origin');
    const page = frame.contentFrame();
    assert.equal(await page.locator('a[href], form, script, iframe').count(), 0);
    assert.equal(await page.locator('main > [data-builder-block]').count(), expected);
    assert.equal(await page.locator('main [data-current-layout]').count(), 1);
    await fits(dialog);
    return page;
}

async function insertPricing(dialog) {
    await dialog.locator('[data-add]').press('Enter');
    await dialog.getByLabel('Filter by section type').selectOption('pricing');
    const options = dialog.locator('.layout-options button');
    assert.equal(await options.count(), 2);
    await options.filter({has: dialog.page().locator('[data-swatch="surf.pricing"]')}).press('Enter');
    await dialog.locator('[data-apply]:enabled').waitFor();
    const page = await ready(dialog, 6);
    assert.match(await page.locator('[data-current-layout]').textContent(), /Who’s coming with you/);
    await shot(dialog.page(), 'pricing');
}

export function registerSampleLayoutCases({test, environment, origin, register, storageKey}) {
    async function sample(page) {
        await page.goto(origin);
        await page.locator('[data-start-design="flowers"]').press('Enter');
        await page.locator('[data-gallery-keep]:enabled').waitFor();
        await page.locator('[data-mix-design="sample"]').press('Enter');
        const dialog = customize(page);
        await ready(dialog, 5);
        return dialog;
    }

    for (const width of [320, 768, 1200]) {
        test('Design layout carries only the selected section keys to signup at ' + width, async t => {
            const {page, requests} = await environment(t, {width, theme: width === 320 ? 'dark' : 'light'});
            const dialog = await sample(page);
            await shot(page, 'sample');
            await insertPricing(dialog);
            assert.equal(await page.evaluate(key => sessionStorage.getItem(key), storageKey), null);
            await dialog.locator('[data-apply]').press('Enter');
            await ready(dialog, 6);
            await dialog.locator('[data-keep]:enabled').press('Enter');
            await page.waitForURL(origin + '/#website-plans');
            assert.equal(await page.evaluate(key => sessionStorage.getItem(key), storageKey), 'flowers:' + arranged);
            assert.equal(await page.locator('.kept-design strong').innerText(), 'Flowers in season · 6 custom sections');
            await page.getByRole('link', {name: 'Choose Starter'}).press('Enter');
            await page.waitForURL(origin + '/register?plan=22');
            await shot(page, 'signup');
            await register(page);
            await page.waitForURL(origin + '/catalog?plan=22#plan-22');
            assert.match(await page.locator('[data-signup-choice] .kept-design strong').innerText(), /6 custom sections/);
            assert.doesNotMatch(JSON.stringify(requests.filter(r => !r.path.startsWith('/designs/'))), /flowers|surf\.pricing|design_sections/);
            await page.getByRole('button', {name: 'Forget design'}).press('Enter');
            assert.equal(await page.evaluate(key => sessionStorage.getItem(key), storageKey), null);
        });
    }
    test('Design layout renders every offered section in place at phone, tablet and desktop widths', {timeout: 120000}, async t => {
        const {page, requests} = await environment(t, {width: 320, theme: 'light'});
        const dialog = await sample(page);
        const ids = await dialog.locator('li [data-swatch]').evaluateAll(items => items.map(item => item.dataset.swatch));
        const seen = new Set(ids);
        const inspect = async id => {
            const widths = await dialog.evaluate(node => {
                const frame = node.querySelector('[data-screen] iframe');
                const doc = frame.contentDocument;
                const block = doc.querySelector('main [data-current-layout]');
                return ['fit', '768', '1200'].map(size => {
                    node.querySelector('[data-size="' + size + '"]').click();
                    const html = doc.documentElement;
                    return [html.clientWidth, html.scrollWidth, block.scrollWidth <= block.clientWidth + 1];
                });
            });
            assert.deepEqual(widths, [[320, 320, true], [768, 768, true], [1200, 1200, true]], id);
        };
        for (const id of ids) {
            await row(dialog, id).locator('button').first().press('Enter');
            await inspect(id);
        }
        // Opening, end and insert expose the three disjoint sets of remaining choices.
        for (const trigger of [row(dialog, ids[0]).locator('[data-action=swap]'),
            row(dialog, ids.at(-1)).locator('[data-action=swap]'), dialog.locator('[data-add]')]) {
            await trigger.press('Enter');
            for (const button of await dialog.locator('.layout-options button').all()) {
                const id = await button.locator('[data-swatch]').getAttribute('data-swatch');
                assert.ok(id && !seen.has(id), id);
                seen.add(id);
                await button.press('Enter');
                await dialog.locator('[data-apply]:enabled').waitFor();
                const frame = dialog.locator('[data-screen] iframe');
                const proposal = new URL(await frame.getAttribute('src')).searchParams.get('design_sections').split(',');
                assert.ok(proposal.includes(id));
                await inspect(id);
            }
            await page.keyboard.press('Escape');
            await ready(dialog, ids.length);
        }
        assert.ok(seen.size >= 62);
        assert.deepEqual(requests.filter(r => r.method !== 'GET'), []);
    });

    test('Design layout keeps pre-sales usable without session storage and never claims the layout was kept', async t => {
        const {page, requests} = await environment(t, {width: 320, theme: 'light'});
        await page.addInitScript(() => Object.defineProperty(window, 'sessionStorage', {
            get() { throw new DOMException('No storage', 'SecurityError'); },
        }));
        const dialog = await sample(page);
        await insertPricing(dialog);
        await dialog.locator('[data-apply]').press('Enter');
        await dialog.locator('[data-keep]:enabled').press('Enter');
        const fallback = dialog.getByRole('button', {name: 'See plans without keeping'});
        assert.ok(await fallback.evaluate(el => el === document.activeElement));
        await fits(dialog);
        await fallback.press('Enter');
        await page.waitForURL(origin + '/#website-plans');
        assert.ok(await page.locator('.kept-design').isHidden());
        assert.deepEqual(requests.filter(r => r.method !== 'GET'), []);
    });
}

export function registerBuilderLayoutCases({test, fixture, mount, origin, base, editAndPublish}) {
    async function open(t, width, kept = false) {
        const call = fixture(t);
        const before = await call({path: base, control: 'empty_pages'});
        const {context, requests, unexpected} = await mount(t, call, {width, js: true, dark: width === 390});
        const page = await context.newPage();
        const errors = [];
        page.on('pageerror', e => errors.push(e.message));
        page.setDefaultTimeout(7000);
        t.after(() => {
            assert.deepEqual(unexpected, []);
            assert.deepEqual(errors, []);
        });
        if (kept) await page.addInitScript(value => sessionStorage.setItem('sitecritter.start-design', value), 'flowers:' + arranged);
        await page.goto(origin + base);
        const opener = page.locator(kept ? '[data-mix-design="kept"]' : '[data-page-design="flowers"] [data-mix-design]');
        await opener.press('Enter');
        const dialog = customize(page);
        await ready(dialog, kept ? 6 : 5);
        const edit = dialog.locator('[data-edit]');
        const ids = () => edit.evaluate(a => new URL(a.href).searchParams.get('design_sections'));
        return {dialog, opener, edit, ids, page, context, before, call, requests, unexpected, errors};
    }

    test('Design layout previews a mixed page, creates one draft and publishes the edited selection', async t => {
        const data = await open(t, 1440);
        const {page, dialog, edit, ids, requests} = data;
        assert.equal(await ids(), null);
        await shot(page, 'original');
        await insertPricing(dialog);
        assert.equal(await edit.getAttribute('href'), null);
        await dialog.locator('[data-apply]').press('Enter');
        await ready(dialog, 6);
        assert.equal(await ids(), arranged);
        await shot(page, 'added');
        assert.deepEqual(requests.filter(r => r.method !== 'GET'), []);
        const previews = await dialog.frameLocator('iframe:visible').locator('[data-builder-block]').evaluateAll(nodes => nodes.map(el => el.dataset.layout));
        await edit.press('Enter');
        await page.waitForURL(url => url.pathname === base + '/pages/create' && url.searchParams.get('design_sections') === arranged);
        const stack = JSON.parse(await page.locator('[data-stack-input]').inputValue());
        assert.deepEqual(stack.map(block => block.style?.layout ?? block.layout), previews);
        await editAndPublish(data, 'Flowers from the coast', '#923635', 'flowers');
        assert.deepEqual(await page.locator('main > [data-builder-block]').evaluateAll(nodes => nodes.map(el => el.dataset.layout)), previews);
        await shot(page, 'published');
    });

    test('Design layout reopens a kept layout and lets the owner reset, remove, reorder and undo', async t => {
        const {page, dialog, opener, edit, ids, requests} = await open(t, 390, true);
        assert.equal(await ids(), arranged);
        await shot(page, 'kept');
        await dialog.locator('[data-reset]').press('Enter');
        await ready(dialog, 5);
        assert.equal(await ids(), null);
        await dialog.locator('[data-undo]').press('Enter');
        await ready(dialog, 6);
        const pricing = row(dialog, 'surf.pricing').locator('button').first();
        await pricing.press('Alt+ArrowDown');
        await ready(dialog, 6);
        assert.equal(await ids(), arranged.replace('surf.pricing,flowers.content', 'flowers.content,surf.pricing'));
        await shot(page, 'moved');
        assert.ok(await pricing.evaluate(el => document.activeElement === el));
        await page.keyboard.press('Alt+ArrowUp');
        await ready(dialog, 6);
        assert.equal(await ids(), arranged);
        await page.keyboard.press('Alt+ArrowDown');
        await ready(dialog, 6);
        assert.ok(await pricing.evaluate(el => document.activeElement === el));
        await dialog.getByRole('button', {name: 'Remove section'}).press('Enter');
        await ready(dialog, 5);
        assert.equal(await ids(), null);
        await page.keyboard.press('Control+z');
        await ready(dialog, 6);
        await dialog.locator('[data-redo]').press('Enter');
        await ready(dialog, 5);
        await row(dialog, 'flowers.hero').locator('[data-action=swap]').press('Enter');
        const original = await ready(dialog, 5);
        assert.match(await original.locator('[data-current-layout]').textContent(), /Let it grow wild/);
        await dialog.locator('.layout-options button:has([data-swatch="surf.hero"])').press('Enter');
        await dialog.locator('[data-apply]:enabled').waitFor();
        await ready(dialog, 5);
        await shot(page, 'replace');
        await page.keyboard.press('Escape');
        await ready(dialog, 5);
        assert.equal(await edit.getAttribute('href'), origin + base + '/pages/create?design=flowers#design');
        await page.keyboard.press('Escape');
        assert.ok(await opener.evaluate(el => el === document.activeElement));
        assert.deepEqual(requests.filter(r => r.method !== 'GET'), []);
    });

    test('Design layout fits short screens, keyboard zoom, forced colors and each preview width', async t => {
        const {page, dialog} = await open(t, 1440);
        const preview = dialog.frameLocator('[data-screen] iframe:visible');
        await preview.locator('[data-builder-block]').nth(1).click();
        assert.equal(await dialog.locator('li [aria-current=true] [data-swatch]').getAttribute('data-swatch'), 'flowers.content');
        for (const width of [390, 768, 1200]) {
            await dialog.locator('[data-size="' + width + '"]').press('Enter');
            assert.equal(await preview.locator('body').evaluate(doc => doc.ownerDocument.defaultView.innerWidth), width);
            await fits(dialog);
        }
        await dialog.locator('[data-expand]').press('Enter');
        assert.ok(await dialog.locator('.layout-panel').isHidden());
        assert.equal(await preview.locator('[data-current-layout]').evaluate(el => getComputedStyle(el).outlineStyle), 'none');
        await page.keyboard.press('Escape');
        await dialog.locator('[data-size=fit]').press('Enter');
        await page.emulateMedia({forcedColors: 'active'});
        for (const [width, height, scale] of [[320, 568, 100], [768, 365, 100], [1200, 860, 200], [320, 650, 200]]) {
            await page.setViewportSize({width, height});
            await page.evaluate(percent => document.documentElement.style.fontSize = percent + '%', scale);
            await fits(dialog);
            await dialog.locator('[data-add]').press('Enter');
            await fits(dialog);
            const last = dialog.locator('.layout-options button').last();
            await last.press('Enter');
            await dialog.locator('[data-apply]:enabled').waitFor();
            await fits(dialog);
            await shot(page, 'zoom-' + scale);
            const button = dialog.locator('[data-apply]');
            assert.ok(await button.evaluate(el => el.offsetHeight <= parseFloat(getComputedStyle(el).lineHeight) * 2 + 20),
                'primary action stays readable at ' + width + ' × ' + height + ' and ' + scale + '% text');
            await page.keyboard.press('Escape');
            await ready(dialog, 5);
        }
    });

    test('Design layout discards stale choices, blocks mismatched responses and retries without another draft', async t => {
        const {dialog, context, edit, ids, requests, page} = await open(t, 1200);
        let release, start;
        const gate = new Promise(resolve => { release = resolve; });
        const entered = new Promise(resolve => { start = resolve; });
        let wrong = false;
        await context.route('**/pages/create?**', async route => {
            const query = new URL(route.request().url()).searchParams;
            if (query.get('design_sections')?.includes('surf.pricing')) {
                start();
                await gate;
                await route.abort().catch(() => {});
            } else if (wrong) {
                await route.fulfill({contentType: 'text/html', body: '<div class="preview-banner">Wrong</div><main>'
                    + '<section data-builder-block data-layout="other"></section>'.repeat(6) + '</main>'});
            } else await route.fallback();
        });
        try {
            await dialog.locator('[data-add]').click();
            await dialog.locator('[data-kind-filter]').selectOption('pricing');
            await dialog.locator('.layout-options button').first().click();
            await entered;
            assert.equal(await edit.getAttribute('href'), null);
            assert.ok(await dialog.locator('[data-apply]').isDisabled());
            await dialog.locator('.layout-options button').last().click();
            await dialog.locator('[data-apply]:enabled').waitFor();
            release();
            const stage = await ready(dialog, 6);
            assert.match(await stage.locator('[data-current-layout]').textContent(), /Find your room/);
            wrong = true;
            await dialog.locator('[data-insert-after]').selectOption('2');
            await dialog.locator('[data-retry]').waitFor();
            assert.ok(await dialog.locator('[data-apply]').isDisabled());
            assert.equal(await dialog.locator('iframe').count(), 0);
            await shot(page, 'retry');
            wrong = false;
            await dialog.locator('[data-retry]').press('Enter');
            await ready(dialog, 6);
            const count = requests.length;
            await dialog.locator('[data-apply]').press('Enter');
            await ready(dialog, 6);
            assert.equal(requests.length, count, 'Apply reuses the verified preview');
            assert.equal(await ids(), 'flowers.hero,flowers.content,rooms.pricing,flowers.process,flowers.faq,flowers.form');
            assert.deepEqual(requests.filter(r => r.method !== 'GET'), []);
        } finally {
            release();
        }
    });

    test('Design layout honors the block limit and reopens space after removing a section', async t => {
        const {page, dialog, requests} = await open(t, 320);
        await dialog.locator('[data-add]').press('Enter');
        const options = await dialog.locator('.layout-options [data-swatch]').evaluateAll(nodes => nodes.map(el => el.dataset.swatch));
        const ids = ['flowers.hero', ...options.slice(0, 28), 'flowers.form'];
        await page.evaluate(value => sessionStorage.setItem('sitecritter.start-design', value), 'flowers:' + ids.join(','));
        await page.reload();
        await page.locator('[data-mix-design="kept"]').press('Enter');
        await ready(dialog, 30);
        const add = dialog.locator('[data-add]');
        assert.ok(await add.isDisabled());
        assert.match(await dialog.locator('[data-help]').innerText(), /limit of 30/);
        const last = row(dialog, ids.at(-2));
        await last.locator('button').first().press('Enter');
        assert.ok(await last.locator('[data-action=down]').isDisabled());
        await last.getByRole('button', {name: 'Remove section'}).press('Enter');
        await ready(dialog, 29);
        assert.ok(await add.isEnabled());
        await add.press('Enter');
        assert.equal(await dialog.locator('[data-insert-after]').inputValue(), '28');
        await dialog.locator('.layout-options button').first().press('Enter');
        await dialog.locator('[data-apply]:enabled').press('Enter');
        await ready(dialog, 30);
        assert.ok(await add.isDisabled());
        const selection = new URL(await dialog.locator('[data-edit]').getAttribute('href')).searchParams.get('design_sections');
        assert.equal(selection.split(',').at(-1), 'flowers.form');
        assert.equal(new Set(selection.split(',')).size, 30);
        assert.deepEqual(requests.filter(r => r.method !== 'GET'), []);
    });

    test('Design layout moves across multiple sections by drag, preserving both ends and Undo', async t => {
        const {dialog, ids} = await open(t, 1440);
        const start = row(dialog, 'flowers.content').locator('button').first();
        const end = row(dialog, 'flowers.faq').locator('button').first();
        await start.dragTo(end);
        await ready(dialog, 5);
        assert.equal(await ids(), 'flowers.hero,flowers.process,flowers.faq,flowers.content,flowers.form');
        await dialog.locator('[data-undo]').press('Enter');
        await ready(dialog, 5);
        assert.equal(await ids(), null);
        await start.dragTo(row(dialog, 'flowers.form'));
        assert.equal(await ids(), null);
    });
}
