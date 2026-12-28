import assert from 'node:assert/strict';
import {registerDesignFit} from './builder-design-fit-cases.mjs';

const memory = 'sitecritter.start-design';
const fits = node => node.evaluate(el => el.scrollWidth <= el.clientWidth);
const focused = node => node.evaluate(el => el.matches(':focus'));

export function registerBuilderComparison({test, fixture, mount, origin, base, editAndPublish}) {
    registerDesignFit({test, open, origin, base, editAndPublish});

    async function open(t, width, kept = '') {
        const call = fixture(t);
        const before = await call({path: base, control: 'empty_pages'});
        const {context, requests, unexpected} = await mount(t, call, {width, js: true, dark: width < 500});
        const page = await context.newPage();
        const errors = [];
        page.setDefaultTimeout(8000);
        page.on('pageerror', error => errors.push(error.message));
        t.after(() => {
            assert.deepEqual(errors, []);
            assert.deepEqual(unexpected, []);
        });
        if (kept) await page.addInitScript(([key, value]) => sessionStorage.setItem(key, value), [memory, kept]);
        await page.goto(origin + base);
        const gallery = page.locator('.page-designs');
        const dialog = page.getByRole('dialog', {name: 'Compare designs'});
        const ready = () => dialog.locator('[data-compare-jump]:enabled').waitFor({state: 'attached'});
        const compare = gallery.locator('[data-compare-designs]');
        const choose = side => dialog.getByLabel('Choose design ' + side);
        const pick = key => gallery.locator('[data-page-design="' + key + '"] [data-pick]');
        const search = gallery.getByRole('searchbox', {name: 'Search designs'});
        const shown = () => gallery.locator('article:visible').evaluateAll(items => items.map(item => item.dataset.pageDesign));
        const unchanged = async () => {
            const after = await call({path: base});
            for (const key of ['pages', 'audits', 'revision', 'releaseCount', 'selectedId']) assert.deepEqual(after[key], before[key]);
            assert.ok(requests.every(r => r.method === 'GET'));
            assert.equal(await page.evaluate(key => sessionStorage.getItem(key), memory), kept || null);
        };
        return {page, gallery, dialog, compare, choose, pick, search, shown, ready, unchanged, requests, unexpected, errors, before, call};
    }

    for (const width of [320, 768, 1200]) {
        test('Builder comparison searches across artwork, aligns shared sections and leaves the site unchanged at ' + width, async t => {
            const {gallery, dialog, pick, search, shown, compare, choose, ready, unchanged, requests, page} = await open(t, width);
            const section = gallery.getByRole('combobox', {name: 'Includes section'});
            await section.selectOption('pricing');
            await search.fill('  ScHoÓl    lessons ');
            assert.deepEqual(await shown(), ['surf']);
            await pick('surf').press('Space');
            await search.fill('rates');
            assert.deepEqual(await shown(), ['rooms']);
            await pick('rooms').press('Enter');
            await gallery.getByRole('button', {name: 'Clear filters'}).press('Enter');
            assert.ok(await focused(search));
            await gallery.locator('[data-show=picks]').press('Enter');
            assert.deepEqual(await shown(), ['surf', 'rooms']);
            assert.equal(requests.filter(r => r.path.endsWith('/create')).length, 0);
            await gallery.locator('summary').evaluate(el => el.scrollIntoView());
            await compare.press('Enter');
            await ready();
            assert.equal(await choose('A').inputValue(), 'surf');
            assert.equal(await choose('B').inputValue(), 'rooms');
            assert.ok(await choose('B').locator('[value=surf]').evaluate(option => option.disabled));
            const jump = dialog.getByLabel('Jump to a shared section');
            await jump.selectOption('pricing');
            for (const frame of await dialog.locator('iframe').all()) {
                assert.equal(await frame.getAttribute('sandbox'), 'allow-same-origin');
                assert.equal(await frame.getAttribute('referrerpolicy'), 'no-referrer');
                assert.ok(await frame.evaluate(el => {
                    const doc = el.contentDocument;
                    return doc.URL.startsWith(location.origin + '/services/10/builder/pages/create?design=') &&
                        !doc.querySelector('form, script, a[href], input:enabled, button:enabled, textarea:enabled') &&
                        Math.abs(doc.querySelector('.builder-pricing').getBoundingClientRect().top) <= 1 &&
                        doc.documentElement.scrollWidth <= doc.documentElement.clientWidth;
                }));
            }
            if (width < 768) await dialog.locator('[data-compare-switch=B]').press('Space');
            else await dialog.locator('[data-compare-size="390"]').press('Enter');
            assert.ok(await fits(dialog));
            await page.keyboard.press('Escape');
            await page.locator('.gallery-comparison iframe').first().waitFor({state: 'detached'});
            assert.equal(await page.locator('.gallery-comparison iframe').count(), 0);
            assert.ok(await focused(compare));
            await search.fill('<b>missing</b>');
            assert.deepEqual(await shown(), []);
            await gallery.getByRole('button', {name: 'Show all designs'}).press('Enter');
            assert.ok(await focused(search));
            assert.equal((await shown()).length, 19);
            assert.equal(await pick('surf').getAttribute('aria-pressed'), 'true');
            await unchanged();
        });
    }


    test('Builder comparison follows the previewed design through shortlist, editing and publication', async t => {
        const env = await open(t, 320, 'vinyl');
        const {page, gallery, pick, compare, choose, ready, dialog, shown, unchanged} = env;
        const preview = page.getByRole('dialog', {name: 'Design preview'});
        const action = preview.getByRole('button', {name: 'Shortlist Courtyard house'});
        await gallery.locator('[data-page-design=flowers] .design-preview').press('Enter');
        await preview.locator('.quick-pick').waitFor();
        await preview.getByLabel('Design to preview').press('End');
        await action.press('Space');
        assert.equal(await action.getAttribute('aria-pressed'), 'true');
        assert.equal(await pick('courtyard').getAttribute('aria-pressed'), 'true');
        assert.equal(await pick('flowers').getAttribute('aria-pressed'), 'false');
        assert.ok(await focused(action));
        assert.ok(await fits(preview));
        await page.evaluate(() => document.documentElement.style.fontSize = '200%');
        assert.ok(await fits(preview));
        assert.ok(await fits(preview.locator('.quick-page-choice')));
        await page.evaluate(() => document.documentElement.style.fontSize = '');
        await preview.getByLabel('Design to preview').press('Home');
        await preview.getByRole('button', {name: /^Shortlist /}).press('Enter');
        await preview.getByRole('button', {name: 'View shortlist on this page (2)'}).press('Enter');
        await preview.waitFor({state: 'hidden'});
        assert.ok(await focused(gallery.locator('[data-show=picks]')));
        assert.deepEqual(await shown(), ['flowers', 'courtyard']);
        await compare.press('Space');
        await ready();
        assert.equal(await choose('A').inputValue(), 'courtyard');
        assert.equal(await choose('B').inputValue(), 'flowers');
        await unchanged();
        await dialog.getByRole('link', {name: 'Use design · Courtyard house'}).press('Enter');
        await page.waitForURL(origin + base + '/pages/create?design=courtyard#design');
        await page.locator('#builder-editor-form').waitFor();
        await editAndPublish(env, 'An afternoon in our garden', '#a23d20', 'courtyard');
    });

    test('Builder comparison keeps preview picks local and restores focus if the opener disappears', async t => {
        const {page, gallery, pick, search, shown, unchanged} = await open(t, 768);
        const preview = page.getByRole('dialog', {name: 'Design preview'});
        const button = preview.getByRole('button', {name: /^Shortlist /});
        const opener = gallery.locator('[data-page-design=studio] .design-preview');
        await pick('rooms').press('Enter');
        await search.fill('studio');
        await opener.press('Enter');
        await button.press('Space');
        await preview.locator('.quick-shortlist').press('Enter');
        assert.equal(await search.inputValue(), '');
        assert.deepEqual(await shown(), ['studio', 'rooms']);
        await opener.press('Enter');
        await button.waitFor();
        assert.equal(await button.getAttribute('aria-pressed'), 'true');
        await button.press('Enter');
        assert.equal(await button.getAttribute('aria-pressed'), 'false');
        await page.keyboard.press('Escape');
        await search.waitFor({state: 'visible'});
        await page.waitForFunction(() => document.activeElement?.matches('.design-search input'));
        assert.deepEqual(await shown(), ['rooms']);
        await page.reload();
        await pick('rooms').waitFor();
        assert.equal(await pick('rooms').getAttribute('aria-pressed'), 'false');
        await unchanged();
    });

    test('Builder comparison never shortlists a previous design while the next preview is unavailable', async t => {
        const {page, gallery, pick, unchanged} = await open(t, 1200);
        const preview = page.getByRole('dialog', {name: 'Design preview'});
        const button = preview.getByRole('button', {name: /^Shortlist /});
        await gallery.locator('[data-page-design=flowers] .design-preview').press('Enter');
        await button.press('Space');
        await page.route(origin + base + '/pages/create?design=vinyl&design_preview=1', route => route.fulfill({
            contentType: 'text/html', body: '<main><form>Sign in</form></main>',
        }), {times: 1});
        await preview.getByRole('button', {name: 'Next page'}).press('Enter');
        const retry = preview.getByRole('button', {name: 'Try again'});
        await retry.waitFor();
        assert.ok(await button.isHidden());
        assert.ok(await preview.locator('.quick-shortlist').isHidden());
        assert.equal(await preview.locator('a[href]').count(), 0);
        await retry.press('Enter');
        await button.waitFor();
        assert.equal(await button.getAttribute('aria-pressed'), 'false');
        await button.press('Space');
        assert.equal(await pick('vinyl').getAttribute('aria-pressed'), 'true');
        assert.equal(await pick('flowers').getAttribute('aria-pressed'), 'true');
        await unchanged();
    });

    test('Builder comparison opens a kept design, swaps to another and publishes only the edited choice', async t => {
        const env = await open(t, 1440, 'flowers');
        const {page, dialog, ready, choose, unchanged} = env;
        const opener = page.getByRole('button', {name: 'Compare with another'});
        await opener.waitFor();
        await opener.press('Enter');
        await ready();
        assert.equal(await choose('A').inputValue(), 'flowers');
        await choose('B').selectOption('studio');
        await ready();
        assert.ok(await dialog.frameLocator('[data-compare-side=B] iframe').getByText('Synthetic Site', {exact: true}).first().isVisible());
        await dialog.locator('[data-compare-close]').press('Enter');
        await dialog.waitFor({state: 'hidden'});
        assert.ok(await focused(opener));
        await page.setViewportSize({width: 320, height: 844});
        await opener.press('Space');
        await ready();
        await dialog.locator('[data-compare-switch=B]').press('Enter');
        await choose('B').selectOption('studio');
        await ready();
        const use = dialog.getByRole('link', {name: 'Use design · Inside the studio'});
        const target = origin + base + '/pages/create?design=studio#design';
        assert.equal(await use.getAttribute('href'), target);
        await unchanged();
        await use.press('Enter');
        await page.waitForURL(target);
        await page.locator('#builder-editor-form').waitFor();
        await editAndPublish(env, 'Open house at our studio', '#315842', 'studio');
    });

    test('Builder comparison discards late frames, withholds the unavailable action and retries only that side', async t => {
        const {page, dialog, compare, ready, choose, unchanged} = await open(t, 1200);
        await compare.press('Enter');
        await ready();
        const left = dialog.locator('[data-compare-side=A]');
        const right = dialog.locator('[data-compare-side=B]');
        const current = await left.locator('iframe').elementHandle();
        const use = right.locator('[data-compare-keep]');
        const target = origin + base + '/pages/create?design=studio&design_preview=1';
        let release;
        const hold = new Promise(resolve => { release = resolve; });
        await page.route(target, async route => {
            await hold;
            await route.fulfill({contentType: 'text/html', body: '<main>Earlier preview</main>'}).catch(() => {});
        }, {times: 1});
        try {
            const started = page.waitForRequest(target);
            await choose('B').selectOption('studio');
            await started;
            assert.equal(await use.getAttribute('href'), null);
            assert.ok(await dialog.locator('[data-compare-jump]').isDisabled());
            await choose('B').selectOption('rooms');
            await ready();
        } finally {
            release();
        }
        assert.match(await use.getAttribute('href'), /design=rooms#design$/);
        await page.route(target, route => route.fulfill({
            contentType: 'text/html', body: '<main><form>Sign in</form></main>',
        }), {times: 1});
        await choose('B').selectOption('studio');
        const retry = right.getByRole('button', {name: 'Retry preview'});
        await retry.waitFor();
        assert.equal(await right.locator('iframe, a[href]').count(), 0);
        assert.equal(await left.getByRole('link').count(), 1);
        await retry.press('Enter');
        await ready();
        assert.match(await use.getAttribute('href'), /design=studio#design$/);
        assert.ok(await current.evaluate(frame => frame.isConnected));
        await right.frameLocator('iframe').locator('body').press('Escape');
        await dialog.waitFor({state: 'hidden'});
        assert.ok(await focused(compare));
        await unchanged();
    });

    test('Builder comparison keeps the first action in view and releases the tab suggestion when dismissed', async t => {
        const {page, gallery, dialog} = await open(t, 320, 'flowers');
        const start = page.locator('[data-use-kept]');
        const standard = page.locator('.site-builder-overview-header a.btn-primary');
        assert.ok(await start.evaluate(el => el.getBoundingClientRect().bottom < innerHeight));
        assert.ok(await standard.isHidden());
        assert.ok(await page.getByRole('link', {name: 'Start from scratch'}).isVisible());
        await page.evaluate(() => document.documentElement.style.setProperty('font-size', '200%', 'important'));
        await page.emulateMedia({forcedColors: 'active'});
        await page.getByRole('button', {name: 'Compare with another'}).press('Enter');
        await dialog.locator('[data-compare-jump]:enabled').waitFor({state: 'attached'});
        assert.ok(await fits(dialog));
        await page.keyboard.press('Escape');
        await dialog.waitFor({state: 'hidden'});
        await page.getByRole('button', {name: 'Forget design'}).press('Enter');
        assert.ok(await focused(standard));
        assert.equal(await page.evaluate(key => sessionStorage.getItem(key), memory), null);
        assert.equal(await start.getAttribute('href'), null);
        assert.ok(await page.getByRole('link', {name: 'Create your first page'}).isVisible());
        assert.ok(await fits(gallery));
        assert.ok(await fits(page.locator('html')));
    });

    test('Builder comparison leaves the shortlist, preview and ordinary links available if the shared module fails', async t => {
        const {page, gallery, compare, pick, unchanged} = await open(t, 390, 'studio');
        await page.route('**/assets/design-comparison.js*', route => route.abort());
        await page.reload();
        await pick('flowers').press('Enter');
        await gallery.locator('[data-show=picks]').press('Enter');
        assert.ok(await compare.isHidden());
        assert.ok(await page.locator('[data-compare-kept]').isHidden());
        const card = gallery.locator('article:visible');
        await card.locator('.design-preview').press('Enter');
        const single = page.getByRole('dialog', {name: 'Design preview'});
        await single.frameLocator('iframe').getByRole('heading', {name: 'Let it grow wild.'}).waitFor();
        await page.keyboard.press('Escape');
        assert.match(await card.locator('[data-use-design]').getAttribute('href'), /design=flowers#design$/);
        await unchanged();
    });

    test('Builder comparison defers artwork and its module until an existing site opens the gallery', async t => {
        const call = fixture(t);
        const {context, requests, unexpected} = await mount(t, call, {width: 1200, js: true});
        const page = await context.newPage();
        page.setDefaultTimeout(8000);
        const module = '/assets/design-comparison.js';
        const assets = [];
        page.on('request', request => {
            const path = new URL(request.url()).pathname;
            if (['/assets/builder-design-picker.js', '/assets/design-comparison.css', module].includes(path) ||
                path.startsWith('/assets/builder-demos/start-')) assets.push(path);
        });
        await page.goto(origin + base);
        const gallery = page.locator('.page-designs');
        assert.equal(await gallery.evaluate(el => el.open), false);
        assert.deepEqual(assets, []);
        const summary = gallery.locator('summary');
        await summary.press('Enter');
        const open = gallery.locator('[data-compare-designs]');
        await open.waitFor();
        await summary.press('Enter');
        await summary.press('Enter');
        await open.press('Enter');
        await page.locator('[data-compare-jump]:enabled').waitFor({state: 'attached'});
        assert.equal(assets.filter(path => path === module).length, 1);
        assert.equal(requests.filter(r => r.path.endsWith('/create')).length, 2);
        assert.ok(requests.every(r => r.method === 'GET'));
        assert.deepEqual(unexpected, []);
    });

    // Full catalog exercise for changes to the designs or comparison viewer.
    if (process.env.DESIGN_GALLERY_ALL_PAIRS !== '1') return;
    for (const width of [320, 768, 1200]) {
        test('Builder comparison checks every pair and scoped action at ' + width, async t => {
            const {dialog, gallery, compare, choose, ready, unchanged} = await open(t, width);
            const designs = await gallery.locator('article').evaluateAll(items => items.map(card => ({
                id: card.dataset.pageDesign, sections: card.dataset.sections.split(' '),
                edit: card.querySelector('[data-use-design]').href,
            })));
            const jump = dialog.locator('[data-compare-jump]');
            let pairs = 0;
            let jumps = 0;
            await compare.press('Enter');
            await ready();
            for (const [i, first] of designs.slice(0, -1).entries()) {
                if (width < 768) await dialog.locator('[data-compare-switch=A]').press('Enter');
                if (i) await choose('A').selectOption(first.id);
                await ready();
                if (width < 768) await dialog.locator('[data-compare-switch=B]').press('Enter');
                for (const second of designs.slice(i + 1)) {
                    if (await choose('B').inputValue() !== second.id) await choose('B').selectOption(second.id);
                    await ready();
                    const label = first.id + ' / ' + second.id;
                    const actions = await dialog.locator('[data-compare-keep]').evaluateAll(links => links.map(a => a.href));
                    assert.deepEqual(actions, [first.edit, second.edit], label);
                    const shared = first.sections.filter(type => second.sections.includes(type));
                    const sections = await jump.evaluate(el => Array.from(el.options)
                        .filter(option => option.value && !option.disabled && !option.hidden).map(option => option.value));
                    assert.deepEqual(sections.sort(), [...new Set(shared)].sort(), label);
                    for (const type of sections) {
                        await jump.selectOption(type);
                        const indices = [first, second].map(design => design.sections.indexOf(type));
                        const visible = await dialog.locator('iframe').evaluateAll((frames, positions) =>
                            frames.map((frame, side) => {
                                const doc = frame.contentDocument;
                                const target = doc.querySelectorAll('main [data-builder-block]')[positions[side]];
                                const box = target.getBoundingClientRect();
                                return box.bottom > 0 && box.top < doc.documentElement.clientHeight &&
                                    doc.documentElement.scrollWidth <= doc.documentElement.clientWidth &&
                                    !doc.querySelector('form, script, a[href]') &&
                                    [...doc.images].every(img => img.complete && img.naturalWidth > 0);
                            }), indices);
                        assert.deepEqual(visible, [true, true], label + ' / ' + type);
                        ++jumps;
                    }
                    ++pairs;
                }
            }
            assert.equal(pairs, designs.length * (designs.length - 1) / 2);
            t.diagnostic(pairs + ' pairs and ' + jumps + ' section jumps at ' + width + 'px');
            await unchanged();
        });
    }
}
