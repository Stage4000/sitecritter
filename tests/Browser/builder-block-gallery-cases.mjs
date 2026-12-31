import assert from 'node:assert/strict';
import {test} from 'node:test';
import {mkdirSync} from 'node:fs';
import {resolve} from 'node:path';

async function previewMenu(page, gallery) {
    const row = gallery.locator('li[data-starter-page="/menu"]');
    const preview = row.getByRole('link', {name: /^Preview Menu from Restaurant/});
    const edit = row.getByRole('link', {name: /^Menu —/});
    const [tab] = await Promise.all([page.waitForEvent('popup'), preview.press('Enter')]);
    await tab.waitForLoadState();
    const target = new URL(await edit.getAttribute('href'), page.url());
    assert.equal(new URL(tab.url()).searchParams.get('page'), target.searchParams.get('template_page_id'));
    assert.equal(await tab.locator('h1').first().innerText(), 'The lunch menu');
    assert.equal(await tab.locator('form, [type="submit"]').count(), 0);
    assert.equal(await tab.evaluate(() => window.opener === null), true);
    await tab.close();
}

export function registerBlockGalleryCases({environment, origin, base}) {
    for (const [width, scripts] of [[320, false], [390, true], [1440, true]]) {
        test('Published pages keep their address and offer additive starter choices at ' + width + 'px', async t => {
            const {page, posts, fixture} = await environment(t, width, width === 390 ? 'dark' : 'light', scripts);
            const initial = await fixture({control: 'template_catalog', path: base});
            await page.goto(origin + base + '/releases');
            await page.getByRole('checkbox', {name: 'I approve selecting this reviewed release.'}).press('Space');
            await page.getByRole('button', {name: 'Publish checked release', exact: true}).press('Enter');
            await page.getByText(/Checked release selected/).first().waitFor();
            const selected = await fixture({path: base});
            assert.ok(selected.selectedId);
            assert.equal(selected.pages.length, initial.pages.length);
            await page.goto(origin + base);
            const gallery = page.locator('[data-starter-gallery]');
            await gallery.locator(':scope > summary').press('Enter');
            const note = gallery.locator('[data-starter-history]');
            assert.match(await note.innerText(), /keep.*(forms|form)/i);
            assert.equal(await gallery.locator('.starter-replace, [name="confirm_replace"], form[action$="/templates/apply"]').count(), 0);
            const cafe = gallery.getByRole('article', {name: 'Restaurant and Cafe Launch'});
            const add = cafe.getByRole('link', {name: /^Choose pages to add/});
            await page.evaluate(() => { document.documentElement.style.fontSize = '200%'; });
            for (const part of [note, add]) {
                assert.ok(await part.evaluate(el => {
                    const rect = el.getBoundingClientRect();
                    return rect.width > 0 && rect.left >= -1 && rect.right <= innerWidth + 1 && el.scrollWidth <= el.clientWidth + 1;
                }));
            }
            assert.ok(await cafe.getByRole('link', {name: /^Menu —/}).isVisible());
            const switcher = note.getByRole('link', {name: 'Change the saved homepage'});
            const contrast = await note.evaluate(el => {
                function luminance(color) {
                    return color.match(/[\d.]+/g).slice(0, 3).reduce((sum, value, i) => {
                        const c = Number(value) / 255;
                        return sum + [.2126, .7152, .0722][i] * (c <= .04045 ? c / 12.92 : ((c + .055) / 1.055) ** 2.4);
                    }, 0);
                }
                const surface = luminance(getComputedStyle(el).backgroundColor);
                return Array.from(el.querySelectorAll('strong, p, a'), item => {
                    const ink = luminance(getComputedStyle(item).color);
                    return (Math.max(ink, surface) + .05) / (Math.min(ink, surface) + .05);
                });
            });
            assert.equal(contrast.length, 3);
            assert.ok(Math.min(...contrast) >= 4.5, 'Replacement guidance and action contrast ' + contrast.join(', '));
            assert.ok((await switcher.boundingBox()).height >= 44);
            await switcher.press('Enter');
            await page.waitForURL(origin + base + '#builder-homepage-switch');
            await page.locator('#builder-homepage-switch > summary').waitFor();
            if (scripts) {
                const search = gallery.getByRole('searchbox');
                await search.fill('Restaurant');
                await cafe.getByRole('button', {name: /^Shortlist /}).press('Enter');
                await gallery.locator('[data-show-shortlist]').press('Enter');
                assert.ok(await cafe.isVisible());
            }
            await add.press('Enter');
            await page.getByRole('heading', {name: 'Choose pages to add'}).waitFor();
            const after = await fixture({path: base});
            assert.equal(after.selectedId, selected.selectedId);
            assert.deepEqual(after.pages, selected.pages);
            assert.equal(after.audits, selected.audits);
            assert.deepEqual(posts.map(post => post.form.action), ['publish']);
        });
    }

    for (const [width, theme] of [[320, 'dark'], [768, 'light'], [1440, 'light']]) {
        test('Page shortlist compares across searches and clears replacement consent at ' + width + 'px', {timeout: 45000}, async t => {
            const {page, fixture, posts} = await environment(t, width, theme);
            const before = await fixture({control: 'template_catalog', path: base});
            await page.goto(origin + base + '#builder-starters');
            const gallery = page.locator('[data-starter-gallery]');
            const search = gallery.getByRole('searchbox');
            const cafe = gallery.getByRole('article', {name: 'Restaurant and Cafe Launch'});
            const cafeMark = cafe.getByRole('button', {name: /^Shortlist /});
            const fitness = gallery.getByRole('article', {name: 'Fitness Studio Membership'});
            const gymMark = fitness.getByRole('button', {name: /^Shortlist /});
            const focused = locator => locator.evaluate(el => document.activeElement === el);
            const clipping = () => gallery.evaluate(el => {
                const issues = document.documentElement.scrollWidth > innerWidth ? ['document'] : [];
                for (const node of el.querySelectorAll('a, button, input, summary')) {
                    const rect = node.getBoundingClientRect();
                    if (!rect.width) continue;
                    if (rect.left < 0 || rect.right > innerWidth + 1 || node.scrollWidth > node.clientWidth + 1) {
                        issues.push([node.id || node.className, rect.x, rect.right, node.clientWidth, node.scrollWidth]);
                    }
                }
                return issues;
            });
            await search.fill('menu CAFÉ');
            assert.equal(await gallery.getByRole('article').count(), 1);
            assert.equal(await cafe.locator('[data-starter-match]').getAttribute('data-starter-page'), '/menu');
            await cafeMark.press('Space');
            assert.equal(await cafeMark.getAttribute('aria-pressed'), 'true');
            await previewMenu(page, gallery);
            assert.equal(await search.inputValue(), 'menu CAFÉ');
            await search.fill('fitness');
            await gymMark.press('Space');
            await fitness.locator('.starter-replace summary').press('Enter');
            await fitness.getByRole('checkbox').press('Space');
            await fitness.getByRole('button', {name: 'View shortlist'}).press('Enter');
            const back = gallery.getByRole('button', {name: 'Back to results'});
            assert.equal(await focused(back), true);
            assert.equal(await gallery.getByRole('article').count(), 2);
            assert.equal(await gallery.locator('.starter-replace[open], input:checked').count(), 0);
            assert.deepEqual(await clipping(), []);
            if (process.env.BUILDER_PRODUCT_SCREENSHOTS) {
                mkdirSync(process.env.BUILDER_PRODUCT_SCREENSHOTS, {recursive: true});
                await gallery.evaluate(el => el.scrollIntoView({block: 'start'}));
                await page.screenshot({path: resolve(process.env.BUILDER_PRODUCT_SCREENSHOTS, 'shortlist-' + width + '.png')});
            }
            await page.evaluate(() => document.documentElement.style.fontSize = '200%');
            assert.deepEqual(await clipping(), [], 'shortlist controls reflow at double text size');
            await back.press('Enter');
            assert.equal(await search.inputValue(), 'fitness');
            assert.equal(await focused(search), true);
            assert.equal(await gallery.getByRole('article').count(), 1);
            await gallery.getByRole('button', {name: 'View shortlist (2)'}).press('Enter');
            await gymMark.press('Enter');
            assert.equal(await focused(cafeMark), true);
            await cafeMark.press('Enter');
            assert.equal(await focused(search), true);
            assert.equal(await gallery.getByRole('article').count(), 1);
            assert.equal(await gymMark.getAttribute('aria-pressed'), 'false');
            assert.deepEqual(await clipping(), []);
            assert.deepEqual(posts, []);
            const after = await fixture({path: base});
            assert.deepEqual(after.pages, before.pages);
            assert.equal(after.audits, before.audits);
            assert.equal(after.releaseCount, before.releaseCount);
        });
    }

    for (const [width, javascript] of [[320, false], [1200, true]]) {
        test('Create page offers individual designs without a replace-site action at ' + width + 'px', async t => {
            const {page, fixture, posts} = await environment(t, width, 'light', javascript);
            await fixture({control: 'template_catalog', path: base});
            await page.goto(origin + base + '/pages/create');
            const gallery = page.locator('[data-starter-gallery]');
            assert.equal(await gallery.locator('form, .starter-replace').count(), 0);
            await gallery.locator('summary').press('Enter');
            assert.equal(await gallery.locator('.starter-design').count(), 10);
            const search = gallery.getByLabel('Find a design or page');
            if (javascript) {
                await search.fill('menu cafe');
                assert.equal(await gallery.locator('.starter-design:visible').count(), 1);
                assert.equal(await page.locator('#builder-editor-form').getAttribute('data-unsaved'), 'false');
            } else {
                assert.equal(await search.isHidden(), true);
            }
            assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true);
            await previewMenu(page, gallery);
            await gallery.getByRole('link', {name: /^Menu —/}).press('Enter');
            await page.waitForURL(url => url.searchParams.has('template_page_id'));
            assert.equal(await page.getByLabel('Title', {exact: true}).inputValue(), 'Menu');
            assert.match(await page.locator('.starter-loaded').innerText(), /Menu/);
            assert.equal(await gallery.evaluate(element => element.open), false);
            await page.getByRole('link', {name: 'Start blank'}).press('Enter');
            await page.waitForURL(origin + base + '/pages/create');
            assert.equal(await page.locator('.starter-loaded').count(), 0);
            assert.equal(posts.length, 0);
        });
    }

    for (const [width, theme] of [[320, 'dark'], [768, 'light'], [1200, 'dark']]) {
        test('Starter gallery keeps browsing private and previews before inserting at ' + width + 'px', {timeout: 45000}, async t => {
            const {page, posts} = await environment(t, width, theme);
            const assets = [];
            page.on('request', request => {
                if (request.url().includes('/block-layouts-')) assets.push(new URL(request.url()));
            });
            await page.goto(origin + base + '/pages/create');
            const form = page.locator('#builder-editor-form');
            const gallery = page.locator('[data-palette]');
            const stack = page.locator('[data-stack-input]');
            const draft = await stack.inputValue();
            const design = await page.locator('[data-builder-authored-catalog]').evaluate(element =>
                JSON.parse(element.textContent).find(d => d.id === 'hero-invitation-running-start'));
            assert.deepEqual(assets, [], 'the closed palette never fetches a sheet');
            await page.locator('[data-open-palette]').first().press('Enter');
            await gallery.locator('[data-palette-category]').selectOption({index: 1});
            await gallery.locator('[data-palette-reset]').press('Enter');
            const search = gallery.getByRole('searchbox', {name: 'Search blocks', exact: true});
            await search.fill(design.name);
            await search.press('Enter');
            await search.press('ArrowDown');
            const item = gallery.locator('[data-insert]').filter({has: page.getByText(design.name, {exact: true})});
            assert.equal(await item.evaluate(element => element === document.activeElement), true);
            const image = item.locator('.studio-layout-sheet');
            await image.waitFor();
            const [sheet, slot, version] = design.preview_tile;
            assert.equal(await image.getAttribute('src'), '/assets/builder-demos/block-layouts-' + sheet + '.webp?v=' + version);
            assert.ok(assets.every(url => url.origin === origin));
            assert.ok(new Set(assets.map(url => url.href)).size <= 3, 'the gallery loads only nearby sheets');
            assert.deepEqual(await image.evaluate(img => {
                const tile = img.parentElement.getBoundingClientRect();
                const size = img.getBoundingClientRect();
                return [Math.round(size.width / tile.width), Math.round(size.height / tile.height),
                    Math.round((tile.left - size.left) / tile.width), Math.round((tile.top - size.top) / tile.height)];
            }), [6, 8, slot % 6, Math.floor(slot / 6)]);
            await page.keyboard.press('Tab');
            const preview = gallery.getByRole('button', {name: 'Preview', exact: true});
            assert.equal(await preview.evaluate(element => element === document.activeElement), true);
            await page.keyboard.press('Enter');
            const dialog = page.getByRole('dialog', {name: design.name});
            const layout = dialog.frameLocator('iframe').locator('[data-builder-block]');
            await layout.waitFor();
            assert.equal(await layout.getAttribute('data-layout'), design.id);
            assert.match(await layout.innerText(), /Make room for the way you live/);
            assert.equal(await dialog.locator('iframe').getAttribute('sandbox'), 'allow-same-origin');
            assert.equal(await dialog.evaluate(element => element.scrollWidth <= element.clientWidth), true);
            if (width >= 768) {
                const full = (await layout.boundingBox()).width;
                await dialog.getByRole('button', {name: 'Phone width'}).press('Enter');
                assert.equal((await layout.boundingBox()).width, 390);
                assert.ok(full > 390);
                await dialog.getByRole('button', {name: 'Phone width'}).press('Enter');
                assert.equal((await layout.boundingBox()).width, full);
            }
            await page.keyboard.press('Escape');
            await dialog.waitFor({state: 'detached'});
            assert.equal(await preview.evaluate(element => element === document.activeElement), true);
            assert.equal(await search.inputValue(), design.name);
            await gallery.getByRole('button', {name: 'Favorite block', exact: true}).press('Space');
            assert.equal(await form.getAttribute('data-unsaved'), 'false');
            assert.equal(await stack.inputValue(), draft);
            await preview.press('Enter');
            await layout.waitFor();
            await dialog.getByRole('button', {name: 'Add to draft'}).press('Enter');
            assert.deepEqual(JSON.parse(await stack.inputValue()), [...JSON.parse(draft), design.content]);
            assert.equal(await form.getAttribute('data-unsaved'), 'true');
            assert.equal(await gallery.isHidden(), true);
            assert.equal(await page.locator('[data-card-focus]').last().evaluate(el => el === document.activeElement), true);
            assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true);
            assert.equal(posts.length, 0, 'previews and insertion never submit the draft');
            await page.getByLabel('Title', {exact: true}).fill('Studio visit');
            await page.getByLabel('Page address', {exact: true}).fill('/studio-visit');
            await page.locator('#builder-save-button').press('Enter');
            await page.waitForURL(new RegExp(base + '/pages/[0-9]+$'));
            assert.equal(posts.length, 1);
            assert.equal(posts[0].selectedId, null);
            await page.getByRole('navigation', {name: 'Page editing steps'}).getByRole('link', {name: '3. Saved preview'}).click();
            const saved = page.frameLocator('iframe[title="Page preview"]').locator('[data-layout="' + design.id + '"]');
            await saved.waitFor();
            assert.match(await saved.innerText(), /Make room for the way you live/);
        });
    }

    test('Missing artwork and an expired preview leave keyboard insertion and the draft intact', async t => {
        const {page, posts} = await environment(t, 320, 'light');
        await page.route('**/assets/builder-demos/block-layouts-*', route => route.abort());
        await page.route('**/sections/examples/**', route => route.fulfill({status: 403, body: 'Unavailable'}));
        await page.goto(origin + base + '/pages/create');
        await page.addStyleTag({content: 'html { font-size: 200% !important }'});
        await page.locator('[data-open-palette]').first().press('Enter');
        const search = page.locator('[data-palette-search]');
        await search.fill('Studio project spotlight');
        const item = page.locator('[data-palette-options] [data-insert]');
        await item.locator('.studio-composition-row').first().waitFor();
        assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true);
        await page.locator('.studio-layout-view').press('Enter');
        await page.getByText(/Preview unavailable\. Your draft/).waitFor();
        assert.equal(await page.locator('dialog').evaluate(el => el.scrollWidth <= el.clientWidth), true);
        await page.keyboard.press('Escape');
        await page.locator('dialog').waitFor({state: 'detached'});
        assert.equal(await item.locator('img').count(), 0);
        assert.equal(await page.locator('#builder-editor-form').getAttribute('data-unsaved'), 'false');
        await search.press('ArrowDown');
        await page.keyboard.press('Enter');
        const inserted = JSON.parse(await page.locator('[data-stack-input]').inputValue());
        assert.equal(inserted.at(-1).style.layout, 'hero-invitation-running-start');
        assert.deepEqual(posts, []);
    });

    // Optional full inventory walk. A tall viewport puts all 24 results in view at once
    // without turning off lazy loading or changing the responsive column layout.
    if (process.env.BUILDER_VERIFY_ALL_PREVIEWS === '1') for (const width of [320, 768, 1200]) {
        test('Every authored tile in the real picker at ' + width + 'px', {timeout: 180000}, async t => {
            const {page, posts} = await environment(t, width, 'light');
            await page.setViewportSize({width, height: 14000});
            await page.goto(origin + base + '/pages/create');
            const catalog = await page.locator('[data-builder-authored-catalog]').evaluate(node =>
                JSON.parse(node.textContent).filter(d => d.preview_tile).map(d => [d.preview_tile, d.name]));
            const pending = new Map(catalog.map(([tile, name]) => [tile.join('/'), name]));
            assert.equal(pending.size, catalog.length);
            assert.ok(pending.size > 0);
            await page.locator('[data-open-palette]').first().press('Enter');
            const results = page.locator('[data-palette-options]');
            const next = page.locator('[data-palette-next]');
            let pageCount = 0;
            do {
                const count = await results.locator('.studio-layout-view').count();
                await page.waitForFunction(total => document.querySelectorAll('.studio-layout-sheet').length === total, count);
                const tiles = await results.evaluate(grid => Array.from(grid.querySelectorAll('.studio-layout-sheet'), img => {
                    const card = img.closest('button');
                    const [file, sheet, version] = img.src.match(/block-layouts-(\d+)\.webp\?v=([a-f0-9]{12})$/);
                    const tile = img.parentElement.getBoundingClientRect();
                    const size = img.getBoundingClientRect();
                    const x = Math.round((tile.left - size.left) / tile.width);
                    const y = Math.round((tile.top - size.top) / tile.height);
                    return {key: [sheet, y * 6 + x, version].join('/'), title: card.querySelector('strong').textContent,
                        fits: card.scrollWidth <= card.clientWidth + 1 && tile.left >= 0 && tile.right <= innerWidth};
                }));
                for (const tile of tiles) {
                    assert.equal(pending.get(tile.key), tile.title, 'correct sample and no duplicates at ' + tile.key);
                    assert.ok(tile.fits, tile.title);
                    pending.delete(tile.key);
                }
                assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true);
                pageCount++;
                if (await next.isDisabled() || await next.isHidden()) break;
                await next.press('Enter');
            } while (pageCount < 1000);
            assert.equal(pending.size, 0);
            assert.deepEqual(posts, []);
            t.diagnostic(catalog.length + ' distinct sample images, ' + pageCount + ' pages, ' + width + 'px');
        });
    }
}
