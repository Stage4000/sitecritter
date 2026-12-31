import assert from 'node:assert/strict';
import {mkdirSync} from 'node:fs';
import {resolve} from 'node:path';
import {registerSampleStyles, registerBuilderStyles} from './design-style-cases.mjs';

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

async function checkSectionPictures(dialog, key, roles) {
    // CSS is loaded after the dialog is constructed. Check the actual cascade
    // and decoded asset, including the mapping after rows move.
    const tiles = await dialog.locator('li [data-swatch]').evaluateAll(nodes => nodes.map(node => {
        const style = getComputedStyle(node);
        return [node.dataset.swatch, style.backgroundPositionX, style.backgroundSize, style.backgroundImage];
    }));
    const src = new URL('/assets/builder-demos/start-' + key + '-sections.webp?v=1', dialog.page().url()).href;
    assert.deepEqual(tiles, roles.map((role, index) => [
        key + '.' + role, index * 25 + '%', '500% 100%', 'url("' + src + '")',
    ]));
    assert.deepEqual(await dialog.evaluate(async (_, url) => {
        const image = new Image();
        image.src = url;
        await image.decode();
        return [image.naturalWidth, image.naturalHeight];
    }, src), [1440, 180]);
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
    assert.deepEqual(await options.locator('[data-swatch]').evaluateAll(items => items.map(item => item.dataset.swatch)),
        ['surf.pricing', 'rooms.pricing', 'bakery.pricing', 'stoneware.pricing']);
    await options.filter({has: dialog.page().locator('[data-swatch="surf.pricing"]')}).press('Enter');
    await dialog.locator('[data-apply]:enabled').waitFor();
    const page = await ready(dialog, 6);
    assert.match(await page.locator('[data-current-layout]').textContent(), /Who’s coming with you/);
    await shot(dialog.page(), 'pricing');
}

export function registerSampleLayoutCases({test, environment, origin, register, storageKey}) {
    registerSampleStyles({test, environment, origin, register, storageKey, sample, ready, arranged, insertPricing});

    test('Section pictures match the editorial page in the public picker', async t => {
        const {page, requests} = await environment(t, {width: 320, theme: 'dark'});
        await page.goto(origin);
        await page.locator('[data-gallery-toggle]').press('Space');
        await page.getByRole('searchbox', {name: 'Search designs'}).fill('writer chapter');
        await page.locator('[data-start-design="office-hours"]').press('Enter');
        await page.locator('[data-gallery-keep]:enabled').waitFor();
        await page.locator('[data-mix-design="sample"]').press('Enter');
        const dialog = customize(page);
        await ready(dialog, 5);
        await checkSectionPictures(dialog, 'office-hours', ['hero', 'cards', 'content', 'features', 'form']);
        await shot(page, 'editorial');
        await dialog.locator('[data-add]').press('Enter');
        const search = dialog.getByRole('searchbox', {name: 'Search sections by heading, type or business'});
        const before = requests.length;
        await search.fill('printmaking process');
        const matches = dialog.locator('[data-section-option]:visible');
        assert.deepEqual(await matches.evaluateAll(rows => rows.map(row => row.dataset.sectionOption)), ['residency.process']);
        assert.equal(requests.length, before);
        assert.deepEqual(requests.filter(r => r.method !== 'GET'), []);
    });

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

    for (const width of [320, 768, 1200]) {
        test('Review layout switches a starter without leaving signup or changing checkout at ' + width, async t => {
            const {page, requests} = await environment(t, {width, theme: width === 320 ? 'dark' : 'light'});
            const stored = () => page.evaluate(k => sessionStorage.getItem(k), storageKey);
            const hint = page.locator('.kept-sample');
            const open = hint.getByRole('button', {name: 'Review layout'});
            const dialog = customize(page);
            const original = 'flowers:' + arranged;
            const previews = [];
            page.on('request', request => {
                if (new URL(request.url()).pathname.startsWith('/designs/')) previews.push(request);
            });
            await page.goto(origin);
            await page.evaluate(([k, value]) => sessionStorage.setItem(k, value), [storageKey, original]);
            await page.goto(origin + '/register?plan=22');
            const form = page.locator('form[action="/register"]');
            const entries = () => form.evaluate(el => [...new FormData(el)]);
            await form.locator('[name=company_name]').fill('Private studio');
            await form.locator('[name=email]').fill('owner@example.invalid');
            await form.locator('[name=password]').fill('SYNTHETIC-FUNNEL-PASSWORD');
            const filled = await entries();
            assert.deepEqual(previews, [], 'no full preview until requested');
            await open.press('Enter');
            await ready(dialog, 6);
            await dialog.getByRole('button', {name: 'Switch design'}).press('Space');
            const search = dialog.getByRole('searchbox');
            const matches = dialog.locator('[data-design-option]:visible');
            const pending = previews.length;
            await search.fill('pricing');
            assert.deepEqual(await matches.evaluateAll(nodes => nodes.map(el => el.dataset.designOption).sort()),
                ['bakery', 'rooms', 'stoneware', 'surf']);
            await search.fill('HÔSPITALITY faq');
            assert.equal(await matches.count(), 1);
            assert.equal(previews.length, pending, 'typing is local');
            await search.press('Enter');
            await ready(dialog, 5);
            assert.equal(await dialog.locator('h2').innerText(), 'Woodland stays');
            await search.fill('no matching business');
            assert.ok(await dialog.locator('[data-apply]').isDisabled());
            await dialog.getByRole('button', {name: 'Clear search'}).press('Space');
            assert.ok(await search.evaluate(el => el === document.activeElement));
            assert.equal(await stored(), original);
            await dialog.locator('[data-apply]').press('Space');
            await dialog.locator('[data-undo]').press('Enter');
            await ready(dialog, 6);
            assert.equal(await dialog.locator('h2').innerText(), 'Flowers in season');
            await dialog.locator('[data-redo]').press('Enter');
            await ready(dialog, 5);
            await row(dialog, 'stay.faq').locator('button').first().press('Enter');
            await dialog.getByRole('button', {name: 'Remove section'}).press('Space');
            await ready(dialog, 4);
            assert.equal(await stored(), original);
            await dialog.getByRole('button', {name: 'Update layout'}).press('Enter');
            const value = 'stay:stay.hero,stay.content,stay.process,stay.form';
            assert.equal(await stored(), value);
            assert.equal(page.url(), origin + '/register?plan=22');
            assert.deepEqual(await entries(), filled);
            assert.ok(await open.evaluate(el => document.activeElement === el));
            assert.match(await hint.innerText(), /Updated in this tab/);
            assert.doesNotMatch(await page.evaluate(() => JSON.stringify([sessionStorage, localStorage])), /Private studio|owner@|PASSWORD/);
            await register(page);
            await page.waitForURL(origin + '/catalog?plan=22#plan-22');
            const order = page.locator('[data-signup-choice] form[action="/orders"]');
            const details = () => order.evaluate(el => [...new FormData(el)]);
            const before = await details();
            await open.press('Enter');
            await ready(dialog, 4);
            await dialog.locator('[data-reset]').press('Enter');
            await ready(dialog, 5);
            await page.keyboard.press('Escape');
            assert.equal(await stored(), value, 'Back discards the preview');
            await open.press('Enter');
            await ready(dialog, 4);
            await dialog.locator('[data-reset]').press('Enter');
            await ready(dialog, 5);
            await dialog.locator('[data-keep]').press('Enter');
            assert.equal(await stored(), 'stay');
            assert.equal(await hint.locator('strong').innerText(), 'Woodland stays');
            assert.equal(page.url(), origin + '/catalog?plan=22#plan-22');
            assert.deepEqual(await details(), before);
            assert.ok(await hint.evaluate(el => el.scrollWidth <= el.clientWidth));
            assert.deepEqual(requests.filter(r => r.method !== 'GET').map(r => r.path), ['/register']);
            assert.doesNotMatch(JSON.stringify(requests.filter(r => !r.path.startsWith('/designs/'))), /flowers|stay\.|design_sections/);
            for (const request of previews) {
                const url = new URL(request.url());
                assert.equal(request.method(), 'GET');
                assert.equal(request.headers().referer, undefined);
                assert.ok([...url.searchParams.keys()].every(k => k === 'design_sections'));
                assert.doesNotMatch(url.href, /Private|owner|PASSWORD|plan=|hospitality|matching/i);
            }
        });
    }

    test('Review layout refuses to overwrite a newer pick or restore a forgotten one', async t => {
        const {page, requests} = await environment(t, {width: 390});
        await page.goto(origin);
        const store = value => page.evaluate(([key, item]) => {
            if (item === null) sessionStorage.removeItem(key);
            else sessionStorage.setItem(key, item);
        }, [storageKey, value]);
        await store('flowers:' + arranged);
        await page.goto(origin + '/register?plan=22');
        const open = page.getByRole('button', {name: 'Review layout'});
        const dialog = customize(page);
        for (const value of ['vinyl', null]) {
            await open.press('Enter');
            await ready(dialog, value === null ? 5 : 6);
            await dialog.locator('[data-switch]').press('Enter');
            await dialog.locator('[data-design-option="stay"]').press('Enter');
            await ready(dialog, 5);
            await dialog.locator('[data-apply]').press('Enter');
            await store(value);
            await dialog.locator('[data-keep]').press('Enter');
            assert.match(await dialog.locator('[data-note]').innerText(), /pick has changed/);
            assert.equal(await page.evaluate(k => sessionStorage.getItem(k), storageKey), value);
            await page.keyboard.press('Escape');
            await dialog.waitFor({state: 'detached'});
            if (value) assert.equal(await page.locator('.kept-sample strong').innerText(), 'The listening room');
        }
        assert.ok(await open.isHidden());
        assert.ok(await page.locator('[data-current-plan]').evaluate(el => el === document.activeElement));
        assert.ok(requests.every(r => r.method === 'GET'));
    });

    test('Review layout supports pointer and keyboard access with large text and narrow or short screens', async t => {
        const {page, requests} = await environment(t, {width: 320});
        await page.goto(origin);
        await page.evaluate(([k, value]) => sessionStorage.setItem(k, value), [storageKey, 'flowers:' + arranged]);
        await page.goto(origin + '/register?plan=22');
        const hint = page.locator('.kept-sample');
        const open = hint.getByRole('button', {name: 'Review layout'});
        const dialog = customize(page);
        for (const [width, height, scale] of [[320, 640, 1], [320, 640, 2], [568, 320, 1], [667, 375, 2], [768, 900, 2], [1200, 760, 2]]) {
            await page.setViewportSize({width, height});
            await page.evaluate(size => { document.documentElement.style.fontSize = size * 100 + '%'; }, scale);
            await page.emulateMedia({forcedColors: scale === 2 ? 'active' : 'none', reducedMotion: 'reduce'});
            assert.ok(await hint.evaluate(el => el.scrollWidth <= el.clientWidth && document.documentElement.scrollWidth <= innerWidth));
            // The miniature and the labelled action should open the same editor.
            const cover = hint.locator('img');
            await cover.scrollIntoViewIfNeeded();
            const box = await cover.boundingBox();
            await page.mouse.click(box.x + box.width / 2, box.y + box.height / 2);
            await ready(dialog, 6);
            await dialog.locator('[data-switch]').press('Space');
            const search = dialog.getByRole('searchbox');
            await search.fill('cabins');
            await search.press('Escape');
            assert.equal(await search.inputValue(), '');
            await dialog.locator('[data-design-option="stay"]').press('Enter');
            await ready(dialog, 5);
            await dialog.locator('[data-discard]').press('Space');
            await ready(dialog, 6);
            assert.ok(await dialog.locator('[data-switch]').evaluate(el => el === document.activeElement));
            await page.keyboard.press('Escape');
            assert.ok(await open.evaluate(el => el === document.activeElement));
        }
        assert.ok(requests.every(r => r.method === 'GET'));
    });

    test('Review layout keeps sign-in usable when a preview or writing the updated pick fails', async t => {
        const {page, requests} = await environment(t, {width: 320, theme: 'dark'});
        await page.goto(origin);
        await page.evaluate(k => sessionStorage.setItem(k, 'vinyl'), storageKey);
        await page.goto(origin + '/login?plan=22');
        await page.locator('[name=email]').fill('existing@example.invalid');
        await page.locator('[name=password]').fill('SYNTHETIC-FUNNEL-PASSWORD');
        const open = page.getByRole('button', {name: 'Review layout'});
        const dialog = customize(page);
        await open.press('Space');
        await ready(dialog, 5);
        await dialog.locator('[data-switch]').press('Enter');
        await page.route('**/designs/stay/preview', route => route.fulfill({status: 404, body: 'Unavailable'}), {times: 1});
        await dialog.locator('[data-design-option="stay"]').press('Space');
        await dialog.locator('[data-retry]').waitFor();
        assert.ok(await dialog.locator('[data-apply]').isDisabled());
        await dialog.locator('[data-retry]').press('Enter');
        await ready(dialog, 5);
        await dialog.locator('[data-apply]').press('Enter');
        await page.evaluate(() => {
            Storage.prototype.setItem = () => { throw new DOMException('Full', 'QuotaExceededError'); };
        });
        await dialog.locator('[data-keep]').press('Enter');
        const error = dialog.locator('[data-note]');
        assert.match(await error.innerText(), /couldn’t keep/);
        for (const [width, height, zoom] of [[320, 568, 1], [320, 640, 2], [568, 320, 1], [667, 375, 2]]) {
            await page.setViewportSize({width, height});
            await page.evaluate(scale => { document.documentElement.style.fontSize = scale * 100 + '%'; }, zoom);
            await fits(dialog);
            const bounds = await dialog.evaluate(el => ['[data-note]', '[data-keep]'].map(selector => {
                const {width, top, bottom} = el.querySelector(selector).getBoundingClientRect();
                return {width, top, bottom};
            }));
            assert.ok(bounds.every(box => box.width > 100 && box.top >= 0 && box.bottom <= height + 1),
                JSON.stringify({width, height, zoom, bounds}));
        }
        await page.keyboard.press('Escape');
        assert.ok(await open.evaluate(el => el === document.activeElement));
        assert.equal(await page.evaluate(k => sessionStorage.getItem(k), storageKey), 'vinyl');
        await page.getByRole('button', {name: 'Sign in', exact: true}).press('Enter');
        await page.waitForURL(origin + '/catalog?plan=22#plan-22');
        assert.deepEqual(requests.filter(r => r.method !== 'GET').map(r => r.path), ['/login']);
    });

    test('Section search matches headings, types and industries locally and keeps private words out of signup', async t => {
        const {page, requests} = await environment(t, {width: 390, theme: 'dark'});
        const dialog = await sample(page);
        const search = dialog.getByRole('searchbox', {name: 'Search sections by heading, type or business'});
        const apply = dialog.locator('[data-apply]');
        const active = () => page.evaluate(() => document.activeElement.dataset.sectionOption);
        const matches = () => dialog.locator('[data-section-option]:visible')
            .evaluateAll(buttons => buttons.map(button => button.dataset.sectionOption));
        await dialog.locator('[data-add]').press('Enter');
        const initial = await matches();
        assert.ok(initial.length > 30);
        const before = requests.length;
        await search.fill('OUTDOOR who’s coming');
        assert.deepEqual(await matches(), ['surf.pricing']);
        await search.fill('whos coming');
        assert.deepEqual(await matches(), ['surf.pricing']);
        await search.fill('bákery rates');
        assert.deepEqual(await matches(), ['bakery.pricing']);
        await search.fill('pricing');
        const prices = initial.filter(id => id.endsWith('.pricing'));
        assert.deepEqual(prices.slice(0, 3), ['surf.pricing', 'rooms.pricing', 'bakery.pricing']);
        assert.deepEqual(await matches(), prices);
        await search.press('ArrowDown');
        assert.equal(await active(), 'surf.pricing');
        await page.keyboard.press('End');
        assert.equal(await active(), prices.at(-1));
        await page.keyboard.press('ArrowUp');
        assert.equal(await active(), prices.at(-2));
        await page.keyboard.press('Home');
        await page.keyboard.press('ArrowUp');
        assert.ok(await search.evaluate(el => el === document.activeElement));
        await search.fill('my-private-idea');
        await dialog.getByText('No matching sections.').waitFor();
        await search.press('Enter');
        assert.ok(await apply.isDisabled());
        await search.press('Escape');
        assert.equal(await search.inputValue(), '');
        assert.deepEqual(await matches(), initial);
        assert.equal(requests.length, before, 'Typing and focus must not request previews');
        await search.fill('lessons');
        await dialog.locator('[data-kind-filter]').selectOption('pricing');
        assert.deepEqual(await matches(), ['surf.pricing']);
        await search.press('Enter');
        await apply.waitFor();
        await ready(dialog, 6);
        await search.fill('studio');
        assert.ok(await apply.isDisabled());
        await dialog.getByRole('button', {name: 'Clear search'}).press('Enter');
        assert.equal(await dialog.locator('[data-kind-filter]').inputValue(), 'pricing');
        assert.equal(await dialog.locator('[aria-pressed=true][data-section-option]').getAttribute('data-section-option'), 'surf.pricing');
        assert.equal(await page.evaluate(key => sessionStorage.getItem(key), storageKey), null);
        await apply.press('Enter');
        await dialog.locator('[data-keep]:enabled').press('Enter');
        await page.waitForURL(origin + '/#website-plans');
        assert.equal(await page.evaluate(key => sessionStorage.getItem(key), storageKey), 'flowers:' + arranged);
        await page.getByRole('link', {name: 'Choose Starter'}).press('Enter');
        await page.waitForURL(origin + '/register?plan=22');
        assert.doesNotMatch(JSON.stringify(requests), /my-private-idea|lessons/);
    });

    test('Section search previews only matching replacements on a short phone and returns to the untouched outline', async t => {
        const {page} = await environment(t, {width: 390, theme: 'dark'});
        const dialog = await sample(page);
        await page.setViewportSize({width: 390, height: 568});
        const next = dialog.getByRole('button', {name: 'Preview next section'});
        const replace = row(dialog, 'flowers.hero').locator('[data-action=swap]');
        await replace.press('Enter');
        const search = dialog.locator('.layout-search input');
        await search.fill('opening');
        assert.ok(await dialog.locator('[data-kind-filter]').isHidden());
        await next.press('Enter');
        await ready(dialog, 5);
        const selected = dialog.locator('[aria-pressed=true][data-section-option]');
        assert.ok((await selected.getAttribute('data-section-option')).endsWith('.hero'));
        assert.ok(await next.evaluate(el => document.activeElement === el));
        await search.fill('lessons');
        assert.ok(await next.isHidden());
        await search.press('Enter');
        await ready(dialog, 5);
        assert.equal(await selected.getAttribute('data-section-option'), 'surf.hero');
        await page.keyboard.press('Escape');
        await ready(dialog, 5);
        assert.ok(await replace.evaluate(el => document.activeElement === el));
        await dialog.locator('[data-add]').press('Enter');
        assert.equal(await search.inputValue(), '');
        await fits(dialog);
        const visibleCard = await dialog.locator('[data-section-option]').first().evaluate(el => {
            const card = el.getBoundingClientRect();
            const panel = el.closest('.layout-browser').getBoundingClientRect();
            return card.top >= panel.top && card.bottom <= panel.bottom + 1;
        });
        assert.ok(visibleCard);
        await search.fill('questions');
        const faqs = await dialog.locator('[data-section-option]:visible').evaluateAll(nodes => nodes.map(n => n.dataset.sectionOption));
        assert.ok(faqs.length > 0 && faqs.every(id => id.endsWith('.faq')));
        await page.keyboard.press('Escape');
        await page.keyboard.press('Escape');
        assert.ok(await dialog.locator('[data-undo]').isDisabled());
    });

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
        assert.ok(seen.size >= 94);
        assert.ok(seen.has('supper.faq') && seen.has('workshop.cards'));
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
    registerBuilderStyles({test, open, ready, fits, arranged, editAndPublish});

    async function open(t, width, kept = '', design = 'flowers') {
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
        if (kept) await page.addInitScript(value => sessionStorage.setItem('sitecritter.start-design', value), kept);
        await page.goto(origin + base);
        const opener = page.locator(kept ? '[data-mix-design="kept"]' : '[data-page-design="' + design + '"] [data-mix-design]');
        await opener.press('Enter');
        const dialog = customize(page);
        await ready(dialog, kept.includes(':') ? 6 : 5);
        const edit = dialog.locator('[data-edit]');
        const ids = () => edit.evaluate(a => new URL(a.href).searchParams.get('design_sections'));
        return {dialog, opener, edit, ids, page, context, before, call, requests, unexpected, errors};
    }

    test('Section pictures match the residency page in the signed-in picker', async t => {
        const {page, dialog, requests} = await open(t, 1200, '', 'residency');
        await checkSectionPictures(dialog, 'residency', ['hero', 'content', 'process', 'faq', 'form']);
        await shot(page, 'residency');
        await row(dialog, 'residency.content').locator('button').first().press('Alt+ArrowDown');
        await ready(dialog, 5);
        const moved = await dialog.locator('li [data-swatch]').evaluateAll(nodes => nodes.map(node => [
            node.dataset.swatch, getComputedStyle(node).backgroundPositionX,
        ]));
        assert.deepEqual(moved.slice(1, 3), [['residency.process', '50%'], ['residency.content', '25%']]);
        assert.deepEqual(requests.filter(r => r.method !== 'GET'), []);
    });

    test('Shared layout from the signed-in Builder publishes only catalog choices to the link', async t => {
        const {page, dialog, edit, requests} = await open(t, 390, 'flowers:' + arranged + '~pine.bands.editorial.roomy');
        const share = dialog.locator('[data-design-review-link]');
        const target = await edit.getAttribute('href');
        assert.ok(target.startsWith(origin + base + '/pages/create?'));
        const query = new URLSearchParams({design_sections: arranged, design_style: 'pine.bands.editorial.roomy'});
        const publicLink = origin + '/designs/flowers/review?' + query;
        await share.press('Enter');
        const panel = page.locator('.layout-link[open]');
        assert.equal(await panel.locator('input').inputValue(), publicLink);
        assert.equal(await panel.locator('a').getAttribute('href'), publicLink);
        assert.equal(await panel.locator('a').getAttribute('rel'), 'noopener noreferrer');
        await panel.locator('[data-dismiss]').press('Enter');
        assert.ok(await share.evaluate(el => el === document.activeElement));
        assert.equal(await edit.getAttribute('href'), target);
        await dialog.locator('[data-add]').press('Enter');
        assert.ok(await share.isDisabled());
        assert.equal(await share.getAttribute('data-design-review-link'), '');
        await page.keyboard.press('Escape');
        await ready(dialog, 6);
        assert.equal(await share.getAttribute('data-design-review-link'), publicLink);
        assert.equal(page.url(), origin + base);
        assert.ok(requests.every(r => r.method === 'GET'));
    });

    test('Design layout reopens an unmodified pick in the current website before the first draft', async t => {
        const {page, dialog, opener, edit, ids, requests} = await open(t, 320, 'flowers');
        assert.equal(await ids(), null);
        assert.equal(await edit.getAttribute('href'), origin + base + '/pages/create?design=flowers#design');
        assert.ok(await dialog.locator('[data-switch]').isHidden());
        await page.keyboard.press('Escape');
        assert.ok(await opener.evaluate(el => el === document.activeElement));
        assert.ok(await page.getByRole('button', {name: 'Compare with another'}).isVisible());
        assert.ok(requests.every(r => r.method === 'GET'));
    });

    test('Section search steps across matching previews and hands the reviewed page through Builder to publication', async t => {
        const data = await open(t, 1440);
        const {page, dialog, ids, edit, requests} = data;
        const apply = dialog.locator('[data-apply]');
        const step = async (offset, expected) => {
            const button = dialog.locator('[data-step="' + offset + '"]');
            await button.press('Enter');
            await dialog.locator('[data-apply]:enabled').waitFor();
            assert.ok(await button.evaluate(el => document.activeElement === el));
            assert.equal(await dialog.locator('[aria-pressed=true][data-section-option]').getAttribute('data-section-option'), expected);
            const frame = await ready(dialog, 6);
            const address = await dialog.locator('[data-screen] iframe:visible').getAttribute('src');
            assert.equal(new URL(address).searchParams.get('design_sections').split(',')[1], expected);
            assert.equal(await frame.locator('[data-current-layout]').count(), 1);
        };
        await dialog.locator('[data-add]').press('Enter');
        const search = dialog.locator('.layout-search input');
        const prices = await dialog.locator('[data-section-option$=".pricing"]:visible')
            .evaluateAll(buttons => buttons.map(button => button.dataset.sectionOption));
        assert.deepEqual(prices.slice(0, 3), ['surf.pricing', 'rooms.pricing', 'bakery.pricing']);
        await search.fill('pricing');
        await step(-1, prices.at(-1));
        await step(1, 'surf.pricing');
        await step(1, 'rooms.pricing');
        await search.fill('outdoor lessons');
        assert.ok(await apply.isDisabled());
        assert.equal(await edit.getAttribute('href'), null);
        await search.fill('pricing');
        await step(-1, 'surf.pricing');
        const previews = await dialog.frameLocator('iframe:visible').locator('[data-builder-block]').evaluateAll(nodes => nodes.map(el => el.dataset.layout));
        const count = requests.length;
        await apply.press('Enter');
        assert.equal(requests.length, count);
        assert.equal(await ids(), arranged);
        assert.deepEqual(requests.filter(r => r.method !== 'GET'), []);
        await edit.press('Enter');
        await page.waitForURL(url => url.pathname === base + '/pages/create' && url.searchParams.get('design_sections') === arranged);
        await editAndPublish(data, 'Seaside stems', '#923635', 'flowers');
        assert.deepEqual(await page.locator('main > [data-builder-block]').evaluateAll(nodes => nodes.map(el => el.dataset.layout)), previews);
        assert.equal(await page.locator('.layout-cycle, .layout-search').count(), 0);
    });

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
        const {page, dialog, opener, edit, ids, requests} = await open(t, 390, 'flowers:' + arranged);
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
            await dialog.locator('.layout-options button:has([data-swatch="surf.pricing"])').click();
            await entered;
            assert.equal(await edit.getAttribute('href'), null);
            assert.ok(await dialog.locator('[data-apply]').isDisabled());
            await dialog.locator('.layout-options button:has([data-swatch="rooms.pricing"])').click();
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
