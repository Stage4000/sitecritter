import {readFileSync} from 'node:fs';
import assert from 'node:assert/strict';
import {siteDesignHarness} from './builder-site-design-harness.mjs';
import {colorsFromAccent, readableColors, validPalette, weakestPair} from '../../public/assets/builder-palette.js';

const visibleTarget = locator => locator.evaluate(element => {
    const r = element.getBoundingClientRect();
    return element.matches(':focus') && r.height >= 44 && [r.top + 4, r.bottom - 4].every(y =>
        element.contains(document.elementFromPoint(r.left + r.width / 2, y)));
});

const appearance = frame => frame.locator('html').evaluate(el => {
    const sheet = getComputedStyle(el);
    return ['--bg', '--ink', '--muted', '--accent'].map(name => sheet.getPropertyValue(name).trim());
});

export function registerPaletteCases(options) {
    const {test, fixture, origin, publicOrigin, base, mount} = options;
    const {open, original, send, endpoint} = siteDesignHarness(options, 'styles');

    test('Brand palette validates actual hex colors, repairs the offending roles and leaves valid values intact', () => {
        const threshold = {paper: '#ffffff', tint: '#fefefe', ink: '#111111', muted: '#767676'};
        assert.equal(validPalette(threshold), true);
        assert.deepEqual(readableColors(threshold), threshold);
        const fails = {...threshold, tint: '#fdfdfd'};
        assert.equal(weakestPair(fails).ratio.toFixed(1), '4.5');
        assert.equal(validPalette(fails), false);
        const corrected = readableColors(fails);
        assert.ok(validPalette(corrected));
        assert.deepEqual({...corrected, muted: fails.muted}, fails);
        for (const value of [null, false, [], {}, {...threshold, ink: '#a00'}, {...threshold, tint: '#000000;'},
            {...threshold, paper: 'var(--ink)'}, {...threshold, other: 2}, {...threshold, ink: '#000000\n'}]) {
            assert.equal(validPalette(value), false);
        }
        for (let i = 0; i < 4096; i++) {
            const color = '#' + i.toString(16).padStart(3, '0').split('').map(c => c + c).join('');
            const palette = colorsFromAccent(color);
            assert.ok(validPalette(palette), color);
            assert.notEqual(palette.paper, palette.tint, color);
            assert.deepEqual(readableColors(palette), palette);
            assert.ok(validPalette(readableColors({...palette, paper: color, muted: color})));
        }
    });

    test('Brand palette on a small phone keeps contrast repair, keyboard undo and a separate saved preview reachable', async t => {
        const {page, panel, frame, launch, call, before, ready} = await open(t, 320);
        await page.setViewportSize({width: 320, height: 768});
        await launch();
        await page.evaluate(() => { document.documentElement.style.fontSize = '32px'; });
        const colors = panel.locator('[data-design-tab=colors]');
        const undo = panel.getByRole('button', {name: 'Undo style change'});
        const redo = panel.getByRole('button', {name: 'Redo style change'});
        await colors.press('Enter');
        const initial = await appearance(frame);
        assert.equal(await undo.getAttribute('aria-disabled'), 'true');
        await panel.locator('[data-palette-build]').press('Enter');
        await ready();
        const built = await appearance(frame);
        assert.notDeepEqual(built, initial);
        assert.equal(built[3], initial[3]);
        await panel.locator('[data-palette-edit]').press('Enter');
        const input = panel.locator('#palette-ink');
        await input.fill('#ee');
        assert.equal(await input.getAttribute('aria-invalid'), 'true');
        await input.press('Escape');
        assert.equal(await input.inputValue(), built[1].toUpperCase());
        const bad = '#fffdfa';
        const submitted = [];
        page.on('request', request => {
            if (request.method() === 'POST') submitted.push(new URLSearchParams(request.postData()).toString().toLowerCase());
        });
        await input.fill(bad);
        const fix = panel.locator('[data-palette-apply]');
        await fix.waitFor();
        await fix.focus();
        assert.ok(await visibleTarget(fix));
        assert.ok(await panel.locator('[data-design-save]').isDisabled());
        assert.match(await panel.locator('[data-design-message]').innerText(), /contrast between headings/);
        await fix.press('Enter');
        await ready();
        const fixed = await appearance(frame);
        assert.notEqual(fixed[1], bad);
        assert.ok(await visibleTarget(input));
        await undo.press('Enter');
        await fix.waitFor();
        await undo.press('Control+Shift+z');
        await ready();
        assert.deepEqual(await appearance(frame), fixed);
        await redo.press('Control+z');
        await fix.waitFor();
        await undo.press('Enter');
        await ready();
        assert.deepEqual(await appearance(frame), built);
        await panel.locator('[data-design-compare]').press('Enter');
        await ready();
        assert.deepEqual(await appearance(frame), initial);
        assert.ok(await panel.locator('[data-design-save]').isDisabled());
        await panel.locator('[data-style-palette=coast]').press('Enter');
        await ready();
        assert.equal(await redo.getAttribute('aria-disabled'), 'true');
        assert.ok(!submitted.some(body => body.includes('fffdfa')));
        assert.deepEqual(await panel.evaluate(p => [p, ...p.querySelectorAll('aside,fieldset,.style-palette,.site-design-bar')]
            .filter(el => el.scrollWidth > el.clientWidth + 1).map(el => el.className)), []);
        assert.equal(await panel.evaluate(p => p.scrollHeight - p.clientHeight), 0);
        const result = await call({path: base});
        assert.equal(result.audits, before.audits);
        assert.deepEqual(result.pages, before.pages);
    });

    // The refreshed gathering design deliberately keeps four local color pairs.
    // Keep the original three-result cycling coverage on another real design,
    // and independently verify the one-result behavior of the refreshed design.
    for (const [design, matching] of [['stay', [0, 2, 4]], ['gather', [4]]])
    test('Brand palette follows matching blocks in the read-only preview without moving the editor or writing a draft (' + design + ')', async t => {
        const {panel, launch, frame, ready, requests, before, call} = await open(t, 390, 'create?design=' + design);
        await launch();
        await panel.locator('[data-design-tab=colors]').press('Enter');
        const jump = panel.locator('[data-palette-show]');
        assert.ok(await jump.isHidden());
        const blocks = frame.locator('main [data-builder-block][data-tone]');
        assert.equal(await blocks.count(), 5);
        const backgrounds = () => blocks.evaluateAll(nodes => nodes.map(node => getComputedStyle(node).backgroundColor));
        const originalBackgrounds = await backgrounds();
        await panel.locator('[data-palette-build]').press('Enter');
        await ready();
        assert.equal(await panel.locator('[data-palette-help]').textContent(), matching.length + ' of 5 block backgrounds match here. Some designs keep their own color pairs.');
        const expected = await blocks.evaluateAll((nodes, palette) => {
            const color = document.createElement('span');
            return nodes.flatMap((node, index) => {
                const tone = node.dataset.tone;
                color.style.color = {light: palette.paper, tint: palette.tint, dark: palette.ink}[tone];
                return getComputedStyle(node).backgroundColor === color.style.color ? [{index, tone}] : [];
            });
        }, colorsFromAccent((await appearance(frame))[3]));
        assert.deepEqual(expected.map(item => item.index), matching);
        const updatedBackgrounds = await backgrounds();
        for (let i = 0; i < 5; i++) if (!matching.includes(i)) assert.equal(updatedBackgrounds[i], originalBackgrounds[i], 'Local color pair stays unchanged at ' + i);
        const count = requests.length;
        await jump.focus();
        const top = () => jump.evaluate(button => button.getBoundingClientRect().top);
        const start = await top();
        for (const i of [...matching.keys(), 0]) {
            await jump.press('Enter');
            assert.ok(await visibleTarget(jump));
            assert.ok(Math.abs(await top() - start) <= 1);
            const {index, tone} = expected[i];
            const label = {light: 'Light', tint: 'Tinted', dark: 'Dark'}[tone];
            assert.equal(await panel.locator('#palette-position').textContent(), label + ' · ' + (i + 1) + ' of ' + matching.length);
            assert.ok(await blocks.nth(index).evaluate(el => {
                const rect = el.getBoundingClientRect();
                return rect.top >= -1 && rect.top < innerHeight && rect.bottom > 0;
            }));
        }
        assert.equal(requests.length, count);
        await panel.locator('[data-design-compare]').press('Enter');
        await ready();
        assert.ok(await jump.isHidden());
        await panel.locator('[data-design-compare]').press('Enter');
        await ready();
        assert.equal(await panel.locator('#palette-position').textContent(), '');
        assert.equal((await jump.innerText()).trim(), 'Show on page');
        assert.deepEqual((await send(call)).pages, before.pages);
    });

    test('Brand palette from an actual preview photo keeps the page accent by default and groups an explicit site accent with undo', async t => {
        const {page, frame, panel, launch, ready, call, before, requests} = await open(t, 390);
        await launch();
        await panel.locator('[data-design-tab=colors]').press('Enter');
        const choice = panel.locator('[data-swatch]').nth(1);
        const photo = panel.locator('#palette-source');
        const initial = await appearance(frame);
        const names = await frame.locator('main img').evaluateAll(async images => {
            await Promise.all(images.map(image => image.decode()));
            return images.map(image => image.alt);
        });
        const count = requests.length;
        await panel.locator('.palette-photos summary').press('Enter');
        await choice.waitFor();
        assert.deepEqual(await photo.locator('option').allTextContents(), names.map((name, i) => (i + 1) + '. ' + name));
        await photo.selectOption('1');
        const color = await choice.getAttribute('data-swatch');
        const generated = colorsFromAccent(color);
        assert.equal(requests.length, count);
        await choice.press('Enter');
        await ready();
        assert.deepEqual(await appearance(frame), [generated.paper, generated.ink, generated.muted, initial[3]]);
        assert.ok(await visibleTarget(choice));
        assert.equal(await choice.getAttribute('aria-pressed'), 'true');
        await panel.locator('[data-palette-include]').press('Space');
        await choice.press('Enter');
        await ready();
        assert.equal((await appearance(frame))[3], color);
        assert.equal(await panel.locator('[data-style-source=site]').getAttribute('aria-pressed'), 'true');
        assert.equal(await photo.inputValue(), '1');
        assert.ok(await visibleTarget(choice));
        const undo = panel.locator('[data-style-step=undo]');
        await undo.press('Enter');
        await ready();
        assert.equal((await appearance(frame))[3], initial[3]);
        await undo.press('Enter');
        await ready();
        assert.deepEqual(await appearance(frame), initial);
        assert.ok(await panel.locator('[data-design-save]').isDisabled());
        assert.equal((await send(call)).audits, before.audits);
        await page.evaluate(() => { document.documentElement.style.fontSize = '32px'; });
        await choice.press('Enter');
        await ready();
        assert.ok(await visibleTarget(choice));
    });

    test('Brand palette cannot sample other sites or a replaced photo and pauses during a different page preview', async t => {
        const {frame, panel, ready, launch, requests} = await open(t, 768);
        await launch();
        await panel.locator('[data-design-tab=colors]').press('Enter');
        const picture = frame.locator('main img').first();
        const initial = await appearance(frame);
        await picture.evaluate(async node => {
            await node.decode();
            const foreign = node.cloneNode();
            foreign.alt = 'Different service';
            Object.defineProperty(foreign, 'currentSrc', {value: new URL('/uploads/service-99/image.jpg', node.ownerDocument.baseURI).href});
            node.after(foreign);
            await foreign.decode();
            if (!foreign.naturalWidth || !foreign.getClientRects().length) throw new Error('Unloaded control photo');
        });
        await panel.locator('.palette-photos summary').press('Enter');
        const choice = panel.locator('[data-swatch]').first();
        await choice.waitFor();
        const options = await panel.locator('#palette-source option').allTextContents();
        assert.equal(options.length, 2);
        assert.ok(options.every(label => !label.includes('Different service')));
        await picture.evaluate(node => node.remove());
        const count = requests.length;
        await choice.press('Enter');
        assert.match(await panel.locator('[data-palette-empty]').innerText(), /photo changed/);
        assert.equal(requests.length, count);
        assert.deepEqual(await appearance(frame), initial);
        await panel.locator('[data-palette-refresh]').press('Enter');
        await choice.waitFor();
        await panel.locator('[data-design-next]').press('Enter');
        await ready();
        assert.equal(await panel.locator('[data-swatch]').count(), 0);
        assert.match(await panel.locator('[data-palette-empty]').innerText(), /No loaded photos/);
        assert.ok(await panel.locator('[data-design-save]').isDisabled());
    });

    test('Brand palette saves once through a lost reply and reaches two visitor pages with no script or page write', async t => {
        const {page, launch, panel, ready, frame, before, call} = await open(t, 1440, '1');
        await launch();
        await panel.locator('[data-design-tab=colors]').press('Enter');
        await panel.locator('[data-style-source=site]').press('Enter');
        await panel.locator('[data-page-hex]').fill('#FFEFB2');
        await panel.locator('[data-palette-build]').press('Enter');
        await ready();
        const palette = {...colorsFromAccent('#ffefb2'), ink: '#382236', tint: '#fce5d1'};
        await panel.locator('[data-palette-edit]').press('Enter');
        await panel.locator('#palette-ink').fill(palette.ink);
        await panel.locator('#palette-tint').fill(palette.tint);
        await ready();
        const style = [palette.paper, palette.ink, palette.muted, '#ffefb2'];
        assert.deepEqual(await appearance(frame), style);
        await panel.locator('[data-design-next]').press('Enter');
        await ready();
        assert.equal(await frame.locator('main h1').textContent(), 'Contact');
        assert.deepEqual(await appearance(frame), style);

        const save = panel.locator('[data-design-save]');
        await page.route(origin + endpoint, async route => {
            const result = await send(call, Object.fromEntries(new URLSearchParams(route.request().postData())));
            assert.equal(result.status, 200);
            await route.abort();
        }, {times: 1});
        await save.press('Enter');
        await panel.getByText(/could not be confirmed/).waitFor();
        assert.equal(await panel.locator('[data-style-step=undo]').getAttribute('aria-disabled'), 'true');
        await save.press('Enter');
        await panel.getByText(/Site styles saved/).waitFor();
        await ready();
        const receipt = await send(call);
        assert.equal(receipt.audits, before.audits + 1);
        assert.deepEqual(receipt.pages, before.pages);
        assert.deepEqual(JSON.parse(receipt.body).snapshot.design.palette, palette);
        assert.equal(await panel.locator('[data-style-step=undo]').getAttribute('aria-disabled'), 'true');
        await page.reload();
        await launch();
        assert.deepEqual(await appearance(frame), style);
        await panel.locator('[data-design-close]').press('Enter');
        await page.goto(origin + base + '/releases');
        await page.getByRole('checkbox', {name: 'I approve selecting this reviewed release.'}).check();
        await page.getByRole('button', {name: 'Publish checked release'}).press('Enter');
        await page.getByRole('status').waitFor();
        const {context, unexpected} = await mount(t, call, {width: 320, js: false});
        const visitor = await context.newPage();
        for (const path of ['/', '/contact/']) {
            const response = await visitor.goto(publicOrigin + path);
            assert.equal(response.status(), 200);
            assert.deepEqual(await appearance(visitor), style);
            assert.ok((await visitor.content()).includes(palette.tint));
            assert.equal(await visitor.locator('script,.style-palette,.site-style-history').count(), 0);
        }
        assert.deepEqual(unexpected, []);
    });

    test('Brand palette keeps the original footer readable and actionable after switching back from a custom design', async t => {
        const footer = siteDesignHarness(options, 'footer');
        const {panel, frame, launch, ready, save, page, call, before} = await footer.open(t, 768, '1');
        const email = 'reservations+corporate+events@thesaffronstudio.invalid';
        const phone = '+1 (555) 010-1212';
        const journal = 'https://studio.invalid/news';
        await launch();
        await panel.locator('[data-design-layout=card]').press('Enter');
        await panel.locator('[data-design-tab=details]').press('Enter');
        await panel.locator('[data-footer-detail=business_email]').fill(email);
        await panel.locator('[data-footer-detail=business_phone]').fill(phone);
        await panel.locator('[data-design-tab=links]').press('Enter');
        await panel.locator('[data-footer-add-profile]').press('Enter');
        await panel.getByRole('textbox', {name: 'Profile 1 name'}).fill('News');
        await panel.getByRole('textbox', {name: 'Profile 1 URL'}).fill(journal);
        await ready();
        await save();
        await panel.locator('[data-design-tab=design]').press('Enter');
        await panel.locator('[data-design-layout=original]').press('Enter');
        await ready();
        const contacts = 'footer .business-list a';
        assert.deepEqual(await frame.locator(contacts).allTextContents(), [phone, email, 'News']);
        assert.equal(await frame.locator('footer a[href]').count(), 0);
        await save();
        await panel.locator('[data-design-close]').press('Enter');

        // Try a pale brand accent on the real saved page. Its footer links
        // sit on white, independent of the current page background.
        const editor = page.locator('.visual-editor[open]');
        assert.ok(await editor.locator('#visual-pages [data-site-footer]').evaluate(el => el.matches(':focus')));
        await page.keyboard.press('Tab');
        assert.ok(await editor.locator('#visual-pages [data-site-styles]').evaluate(el => el.matches(':focus')));
        await page.keyboard.press('Enter');
        const styles = editor.locator('.site-styles-editor[open]');
        await styles.locator('[data-design-preview][aria-busy=false] iframe:visible').waitFor();
        await styles.locator('[data-design-tab=colors]').press('Enter');
        await styles.locator('[data-style-source=site]').press('Enter');
        await styles.locator('[data-page-hex]').fill('#FFEFB2');
        await styles.locator('[data-palette-build]').press('Enter');
        await styles.locator('[data-design-save]:enabled').press('Enter');
        await styles.getByText(/Site styles saved/).waitFor();
        await styles.locator('[data-design-close]').press('Enter');
        assert.deepEqual((await send(call)).pages, before.pages);
        await page.goto(origin + base + '/releases');
        await page.getByRole('checkbox', {name: 'I approve selecting this reviewed release.'}).check();
        await page.getByRole('button', {name: 'Publish checked release'}).press('Enter');
        await page.getByRole('status').waitFor();

        const {context, unexpected} = await mount(t, call, {width: 320, js: false});
        const visitor = await context.newPage();
        await visitor.goto(publicOrigin + '/contact/');
        const links = visitor.locator(contacts);
        const palette = colorsFromAccent('#ffefb2');
        assert.deepEqual(await appearance(visitor), [palette.paper, palette.ink, palette.muted, '#ffefb2']);
        assert.deepEqual(await links.allTextContents(), [phone, email, 'News']);
        assert.deepEqual(await links.evaluateAll(nodes => nodes.map(a => a.getAttribute('href'))),
            ['tel:+15550101212', 'mailto:reservations%2Bcorporate%2Bevents@thesaffronstudio.invalid', journal]);
        for (const [width, scale] of [[320, 200], [768, 100], [1440, 100]]) {
            await visitor.setViewportSize({width, height: 820});
            await visitor.evaluate(value => { document.documentElement.style.fontSize = value + '%'; }, scale);
            const errors = await links.evaluateAll((nodes, ink) => {
                const swatch = document.createElement('span');
                swatch.style.color = ink;
                return nodes.filter(a => {
                    const box = a.getBoundingClientRect();
                    const card = a.closest('.business-card,.social-card');
                    return box.left < 0 || box.right > innerWidth + 1 || box.height < 44 || box.width < 44 ||
                        a.scrollWidth > a.clientWidth + 1 || getComputedStyle(a).color !== swatch.style.color ||
                        getComputedStyle(card).backgroundColor !== 'rgb(255, 255, 255)';
                }).map(a => a.textContent);
            }, palette.ink);
            assert.deepEqual(errors, []);
        }
        assert.deepEqual(unexpected, []);
    });

    test('Brand palette actions stay fully visible when tabbing both ways through published participation cards', async t => {
        const layout = 'section-cards-participation-choice-rail';
        const seeds = new URL('../../config/builder-section-contributions/decision-and-journey-expansion.json', import.meta.url);
        const {content} = JSON.parse(readFileSync(seeds, 'utf8')).designs.find(item => item.id === layout);
        const call = fixture(t);
        const state = await call({path: base + '/pages/1'});
        const revision = state.pages.find(page => Number(page.id) === 1).current_revision_id;
        const draft = await call({path: base + '/pages/1', method: 'POST', form: {
            _csrf: original._csrf, title: 'Ways to help', slug: '/', is_homepage: '1',
            access_revision: String(revision), content_mode: 'blocks', block_stack_json: JSON.stringify([content]),
        }});
        assert.equal(draft.status, 302);
        const {context, unexpected} = await mount(t, call, {width: 768, js: false});
        const page = await context.newPage();
        await page.goto(origin + base + '/releases');
        await page.getByRole('checkbox', {name: 'I approve selecting this reviewed release.'}).check();
        await page.getByRole('button', {name: 'Publish checked release'}).press('Enter');
        await page.getByRole('status').first().waitFor();

        for (const [width, scale] of [[320, 200], [768, 100], [1200, 100], [768, 200]]) {
            await page.setViewportSize({width, height: 850});
            assert.equal((await page.goto(publicOrigin + '/')).status(), 200);
            await page.evaluate(size => { document.documentElement.style.fontSize = size + '%'; }, scale);
            const actions = page.locator('main [data-layout="' + layout + '"] .builder-entry-action');
            assert.equal(await actions.count(), 4);
            await actions.first().focus();
            for (const [step, index] of [0, 1, 2, 3, 2, 1, 0].entries()) {
                if (step) await page.keyboard.press(step > 3 ? 'Shift+Tab' : 'Tab');
                assert.ok(await actions.nth(index).evaluate(link => {
                    const bounds = link.getBoundingClientRect();
                    const list = link.closest('.builder-structured-list').getBoundingClientRect();
                    return link === document.activeElement && link.getAttribute('href') === '/contact/' &&
                        bounds.width >= 44 && bounds.height >= 44 && bounds.left >= list.left - 1 &&
                        bounds.right <= list.right + 1 && document.documentElement.scrollWidth <= innerWidth;
                }), 'Action ' + index + ' at ' + width + ' and ' + scale + '% text');
            }
        }
        assert.deepEqual(unexpected, []);
    });

    test('Brand palette rejects invalid roles, stale colors, foreign users and malformed receipts', async t => {
        const call = fixture(t);
        const originalRead = await send(call);
        const {snapshot} = JSON.parse(originalRead.body);
        const design = {...snapshot.design, palette: colorsFromAccent('#216448')};
        const form = {...original, version: snapshot.version, operation: 'save', design: JSON.stringify(design)};
        for (const item of [{ink: '#ffffff'}, {muted: 'red'}, {paper: 'url(#none)'}, {tint: false}, {css: 'body {}'}]) {
            const invalid = JSON.stringify({...design, palette: {...design.palette, ...item}});
            assert.equal((await send(call, {...form, design: invalid})).status, 422);
            const response = await call({method: 'POST', path: base + '/canvas', form: {
                _csrf: original._csrf, page_id: '1', title: 'Site test', block_stack_json: '[]',
                accent_color: '#123456', path: '/', menu: 'visible', styles: invalid, view: 'page',
            }});
            assert.equal(response.status, 422);
        }
        for (const actor of [2, 3, null]) {
            const denied = await call({method: 'POST', path: endpoint, form, actor});
            assert.equal(denied.status, 403);
            assert.ok(!denied.body.includes(design.palette.tint));
        }
        await call({path: base, actor: 1});
        assert.equal((await send(call)).audits, originalRead.audits);
        assert.equal((await send(call, form)).status, 200);
        const conflict = await send(call, {...form, design: JSON.stringify({...design, palette: 'original'})});
        assert.equal(conflict.status, 409);
        assert.deepEqual(JSON.parse((await send(call)).body).snapshot.design.palette, design.palette);

        const editor = await open(t, 390);
        await editor.launch();
        const {panel, page} = editor;
        await panel.locator('[data-style-look=iris]').press('Enter');
        await editor.ready();
        await page.route(origin + endpoint, route => route.fulfill({json: {conflict: false,
            snapshot: {...snapshot, version: 'b'.repeat(64), design: {...design, palette: {...design.palette, ink: '#eeeeee'}}},
        }}), {times: 1});
        await panel.locator('[data-design-save]').press('Enter');
        await panel.getByText(/could not be confirmed/).waitFor();
        assert.equal((await send(editor.call)).audits, editor.before.audits);
        assert.equal(await panel.locator('[data-style-look=iris]').getAttribute('aria-pressed'), 'true');
    });

    test('Brand palette keeps direct controls and reversible icon changes when the photo tool fails to load', async t => {
        const {page, panel, frame, launch, ready, call, before} = await open(t, 768);
        let attempts = 0;
        await page.route('**/assets/builder-canvas-palette-photos.js*', route => {
            attempts++;
            return route.abort();
        });
        await launch();
        const colors = panel.locator('[data-design-tab=colors]');
        await colors.press('Enter');
        const initial = await appearance(frame);
        assert.equal(attempts, 0);
        await panel.locator('.palette-photos summary').press('Enter');
        await panel.getByText(/Photo palettes did not load/).waitFor();
        assert.equal(attempts, 1);
        await panel.locator('[data-palette-build]').press('Enter');
        await ready();
        const palette = await appearance(frame);
        assert.notDeepEqual(palette, initial);
        const undo = panel.locator('[data-style-step=undo]');
        const redo = panel.locator('[data-style-step=redo]');
        await panel.locator('[data-design-tab=icon]').press('Enter');
        await panel.locator('[data-icon-mode=symbol]').press('Enter');
        await panel.locator('[data-icon-symbol=bread]').press('Enter');
        await ready();
        const icon = frame.locator('link[rel=icon]');
        const source = await icon.getAttribute('href');
        assert.match(source, /^data:image\/svg\+xml;base64,/);
        await undo.press('Enter');
        await ready();
        assert.equal(await icon.count(), 0);
        assert.deepEqual(await appearance(frame), palette);
        await undo.press('Enter');
        await ready();
        assert.deepEqual(await appearance(frame), initial);
        assert.ok(await panel.locator('[data-design-save]').isDisabled());
        await redo.press('Enter');
        await ready();
        await redo.press('Enter');
        await ready();
        assert.equal(await icon.getAttribute('href'), source);
        assert.equal(await panel.locator('[data-icon-symbol=bread]').getAttribute('aria-pressed'), 'true');
        await colors.press('Enter');
        assert.deepEqual(await appearance(frame), palette);
        assert.equal((await send(call)).audits, before.audits);
    });

    test('Brand palette uses a device image privately and discards the file, errors and late decodes on close', async t => {
        const {page, panel, launch, ready, frame, before, call} = await open(t, 320, 'create');
        await launch();
        await panel.locator('[data-design-tab=colors]').press('Enter');
        const initial = await appearance(frame);
        const toggle = panel.locator('.palette-photos summary');
        await toggle.press('Enter');
        const choose = panel.locator('[data-palette-photo-file]');
        await choose.waitFor();
        const status = panel.locator('[data-palette-file-status]');
        const source = panel.locator('#palette-source');
        const image = readFileSync(new URL('../../public/assets/builder-demos/table-hero.webp', import.meta.url));
        const file = {name: 'private-studio-example.webp', mimeType: 'image/webp', buffer: image};
        const chooseFile = async upload => {
            const selected = page.waitForEvent('filechooser');
            await choose.press('Enter');
            await (await selected).setFiles(upload);
        };
        const traffic = [];
        page.on('request', request => traffic.push(request));
        await chooseFile({...file, buffer: Buffer.from('<svg></svg>')});
        await panel.getByText(/Choose a readable JPG/).waitFor();
        assert.ok(await source.isHidden());
        await chooseFile(file);
        await source.waitFor();
        assert.equal(await source.locator('option').count(), 1);
        assert.equal(await source.evaluate(select => select.selectedOptions[0].label), '1. On this device');
        const choice = panel.locator('[data-swatch]').first();
        const seed = await choice.getAttribute('data-swatch');
        assert.deepEqual(traffic, []);
        await choice.press('Enter');
        await ready();
        const colors = colorsFromAccent(seed);
        assert.deepEqual(await appearance(frame), [colors.paper, colors.ink, colors.muted, initial[3]]);
        assert.deepEqual(traffic.filter(r => r.method() !== 'GET').map(r => new URL(r.url()).pathname), [base + '/canvas']);
        assert.ok(traffic.every(request => !(request.postData() || '').includes(file.name)));
        assert.ok(!await page.evaluate(name => [document.body.innerHTML, JSON.stringify(localStorage),
            JSON.stringify(sessionStorage)].some(text => text.includes(name)), file.name));
        await toggle.press('Enter');
        await source.locator('option').waitFor({state: 'detached'});
        await toggle.press('Enter');
        await choose.waitFor();
        assert.ok(await source.isHidden());
        assert.equal(await panel.locator('[data-palette-local] input[type=file]')
            .first().evaluate(element => element.files.length), 0);
        await page.evaluate(() => {
            const decode = window.createImageBitmap;
            window.createImageBitmap = file => new Promise(resolve => {
                window.finishDecode = async () => resolve(await decode(file));
            });
        });
        await chooseFile(file);
        await page.waitForFunction(() => !!window.finishDecode);
        await toggle.press('Enter');
        await choose.waitFor({state: 'hidden'});
        await status.getByText(/Reading photo/).waitFor({state: 'detached'});
        await toggle.press('Enter');
        await page.evaluate(() => window.finishDecode());
        assert.equal(await source.locator('option').count(), 0);
        assert.equal(await panel.locator('[data-swatch]').count(), 0);
        assert.deepEqual((await send(call)).pages, before.pages);
    });
}
