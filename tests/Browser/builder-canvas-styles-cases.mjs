import {registerPaletteCases} from './builder-palette-cases.mjs';
import assert from 'node:assert/strict';
import {siteDesignHarness} from './builder-site-design-harness.mjs';
import {registerDesignPageCases} from './builder-canvas-preview-pages-cases.mjs';

export function registerCanvasStyleCases(options) {
    registerDesignPageCases(options);
    registerPaletteCases(options);
    const {test, fixture, origin, publicOrigin, base} = options;
    const {open, endpoint, original, send} = siteDesignHarness(options, 'styles');
    const accent = frame => frame.locator('html').evaluate(el => getComputedStyle(el).getPropertyValue('--accent').trim());

    test('Site styles keep an inline edit, compare on the same page and save independently by keyboard', async t => {
        const {panel, editor, frame, page, ready, before, call, requests} = await open(t);
        const canvas = editor.frameLocator('[data-canvas-preview] iframe:visible');
        await canvas.locator('h1').click();
        await canvas.locator('[data-canvas-text]').fill('Dinner at the orchard');
        await canvas.locator('[data-canvas-text]').press('Enter');
        const pageColor = await page.locator('#page-accent').inputValue();
        const opener = editor.locator('.visual-tools [data-site-styles]');
        await opener.press('Enter');
        await ready();
        assert.ok(await panel.locator('[data-design-save]').isDisabled());
        assert.equal(await frame.locator('script,form,a[href]').count(), 0);
        assert.equal(await frame.locator('main h1').textContent(), 'Dinner at the orchard');
        const initial = await accent(frame);
        await panel.locator('[data-style-look=grove]').press('Enter');
        await ready();
        assert.equal(await accent(frame), '#21634e');
        assert.match(await frame.locator('h1').evaluate(el => getComputedStyle(el).fontFamily), /Georgia/);
        assert.equal(await frame.locator('main .button').first().evaluate(el => getComputedStyle(el).borderRadius), '999px');
        const y = await frame.locator('body').evaluate(el => {
            el.ownerDocument.defaultView.scrollTo(0, 400);
            return el.ownerDocument.defaultView.scrollY;
        });
        assert.ok(y > 0);
        await panel.locator('[data-design-compare]').press('Enter');
        await ready();
        assert.equal(await accent(frame), initial);
        assert.ok(await panel.locator('[data-design-save]').isDisabled());
        assert.equal(await frame.locator('body').evaluate(el => el.ownerDocument.defaultView.scrollY), y);
        await panel.locator('[data-design-compare]').press('Enter');
        await ready();
        await panel.locator('[data-design-tab=colors]').press('Enter');
        const hex = panel.getByRole('textbox', {name: 'Brand hex color'});
        await hex.fill('#fc');
        assert.equal(await hex.getAttribute('aria-invalid'), 'true');
        assert.equal(await accent(frame), '#21634e');
        await hex.fill('F3BF47');
        await ready();
        assert.equal(await accent(frame), '#f3bf47');
        assert.equal(await frame.locator('main .button').first().evaluate(el => getComputedStyle(el).color), 'rgb(0, 0, 0)');
        await panel.locator('[data-style-source=page]').press('Enter');
        await ready();
        assert.equal(await accent(frame), pageColor);
        await panel.locator('[data-style-source=site]').press('Enter');
        await ready();
        assert.equal(await hex.inputValue(), '#F3BF47');
        assert.equal(await accent(frame), '#f3bf47');
        await hex.press('Control+s');
        await panel.getByText(/Site styles saved/).waitFor();
        await ready();
        await panel.locator('[data-design-close]').press('Enter');
        assert.ok(await opener.evaluate(el => document.activeElement === el));
        await editor.locator('[data-canvas-preview][aria-busy=false] iframe:visible').waitFor();
        assert.equal(await canvas.locator('h1').textContent(), 'Dinner at the orchard');
        assert.equal(await accent(canvas), '#f3bf47');
        assert.equal(await page.locator('#page-accent').inputValue(), pageColor);
        await editor.locator('[data-canvas-setup]').press('Enter');
        assert.match(await editor.locator('[data-site-color-note]').innerText(), /#F3BF47/);
        await editor.locator('[data-visual-page] [data-site-styles]').press('Enter');
        await ready();
        await panel.locator('[data-design-tab=colors]').press('Enter');
        await panel.locator('[data-style-source=page]').press('Enter');
        await ready();
        assert.equal(await accent(frame), pageColor);
        await panel.locator('[data-design-close]').press('Enter');
        await panel.locator('[data-design-discard]').press('Enter');
        const after = await call({path: base});
        assert.deepEqual(before.pages, after.pages);
        assert.equal(after.audits, before.audits + 1);
        assert.equal(after.selectedId, before.selectedId);
        assert.ok(requests.every(r => r.method === 'GET' || [endpoint, base + '/canvas'].includes(r.path)));
    });

    test('Site styles preview a sample on an empty phone canvas without creating a page', async t => {
        const {panel, editor, launch, frame, ready, call, before, page, save} = await open(t, 320, 'create');
        const payload = page.locator('[data-stack-input]');
        const empty = await payload.inputValue();
        await launch();
        assert.ok(await panel.locator('[data-style-example]').isVisible());
        assert.equal(await frame.locator('main h1').textContent(), 'A place to make things.');
        assert.equal(await panel.locator('[data-style-look]').count(), 6);
        for (const [width, height, font] of [[320, 568, 100], [320, 568, 200], [667, 375, 200], [768, 900, 100], [1200, 790, 100]]) {
            await page.setViewportSize({width, height});
            await page.evaluate(size => { document.documentElement.style.fontSize = size + '%'; }, font);
            for (const tab of ['looks', 'colors', 'details']) {
                await panel.locator('[data-design-tab=' + tab + ']').press('Enter');
                if (tab === 'looks') {
                    await panel.locator('[data-style-look=iris]').press('Enter');
                    await ready();
                }
                assert.ok(await panel.evaluate(el => [el, ...el.querySelectorAll('fieldset,[data-design-content]:not([hidden])')]
                    .every(node => node.scrollWidth <= node.clientWidth + 1)));
                assert.ok(await panel.locator('[data-design-close],[data-design-save]').evaluateAll(buttons => buttons.every(button => {
                    const rect = button.getBoundingClientRect();
                    return button.contains(document.elementFromPoint(rect.x + rect.width / 2, rect.y + rect.height / 2));
                })), 'Back and Save at ' + width + 'px and ' + font + '% text');
            }
        }
        await panel.locator('[data-style-font=editorial]').press('Enter');
        await panel.locator('[data-style-width=narrow]').press('Enter');
        await panel.locator('[data-style-buttons=square]').press('Enter');
        await ready();
        await panel.locator('[data-design-size="1200"]').press('Enter');
        assert.equal(await frame.locator('main .shell').first().evaluate(el => getComputedStyle(el).maxWidth), '920px');
        assert.equal(await frame.locator('main .button').first().evaluate(el => getComputedStyle(el).borderRadius), '0px');
        await save();
        await panel.locator('[data-design-close]').press('Enter');
        assert.equal(await payload.inputValue(), empty);
        assert.equal(await editor.locator('[data-canvas-preview] iframe').count(), 0);
        const result = await call({path: base});
        assert.deepEqual(result.pages, before.pages);
        assert.equal(result.selectedId, before.selectedId);
    });

    test('Site styles preserve the contrast and enlarged text of mixed authored blocks for all six looks', async t => {
        const {panel, frame, page, launch, ready, call, before} = await open(t, 320, '1');
        const blocks = [
            {type: 'hero', heading: 'Open studio', image_url: '/assets/builder-demos/studio-hero.webp', image_alt: 'The workshop',
                style: {layout: 'hero-invitation-running-start', tone: 'light'}, button: {label: 'Visit', url: '/contact/'}},
            {type: 'facts', heading: 'Screening notes', style: {layout: 'section-facts-screening-copy-tech-check-spine', tone: 'light'},
                facts: [{value: 'Copy name', label: 'Archive print'}, {value: 'Sound', label: 'Stereo'}, {value: 'Screen', label: 'One'}]},
            {type: 'cta', heading: 'Plan your visit', body: 'Tell us about your arrangements.',
                style: {layout: 'section-cta-occasion-centre-stage', tone: 'light'}, button: {label: 'Ask us', url: '/contact/'}},
            {type: 'cta', heading: 'Meet the neighborhood', body: 'Community screenings begin at dusk.',
                style: {layout: 'section-cta-community-evening-open-envelope', tone: 'tint'}, button: {label: 'Join us', url: '/contact/'}},
        ];
        const path = base + '/pages/1';
        const result = await call({path, method: 'POST', form: {
            _csrf: original._csrf, title: 'Open studio', slug: '/', is_homepage: '1',
            access_revision: String(before.pages.find(p => Number(p.id) === 1).current_revision_id),
            content_mode: 'blocks', block_stack_json: JSON.stringify(blocks),
        }});
        assert.equal(result.status, 302);
        await page.reload();
        await launch();
        for (const button of await panel.locator('[data-style-look]').all()) {
            await button.press('Enter');
            await ready();
            assert.equal(await button.getAttribute('aria-pressed'), 'true');
            assert.deepEqual(await frame.locator('main section').evaluateAll(nodes => nodes.map(n => n.dataset.layout)),
                blocks.map(b => b.style.layout));
            const contrast = await frame.locator('.builder-fact-list strong').first().evaluate(el => {
                function light(color) {
                    const rgb = color.match(/\d+/g).slice(0, 3).map(n => Number(n) / 255);
                    const [r, g, b] = rgb.map(c => c <= .04045 ? c / 12.92 : ((c + .055) / 1.055) ** 2.4);
                    return .2126 * r + .7152 * g + .0722 * b;
                }
                let background = el;
                while (getComputedStyle(background).backgroundColor === 'rgba(0, 0, 0, 0)') background = background.parentElement;
                const ink = light(getComputedStyle(el).color);
                const paper = light(getComputedStyle(background).backgroundColor);
                return (Math.max(ink, paper) + .05) / (Math.min(ink, paper) + .05);
            });
            assert.ok(contrast >= 4.5);
            const fits = await frame.locator('main').evaluate(main => {
                const doc = main.ownerDocument;
                doc.documentElement.style.fontSize = '32px';
                const wholeWord = (selector, word) => {
                    const text = main.querySelector(selector).firstChild;
                    const range = doc.createRange();
                    const pos = text.textContent.indexOf(word);
                    range.setStart(text, pos);
                    range.setEnd(text, pos + word.length);
                    return range.getClientRects().length === 1;
                };
                return wholeWord('.builder-cta .content-copy', 'arrangements') &&
                    wholeWord('.builder-cta:last-child h2', 'neighborhood') &&
                    doc.documentElement.scrollWidth <= doc.documentElement.clientWidth;
            });
            assert.ok(fits, await button.getAttribute('data-style-look'));
        }
        await panel.locator('[data-design-size="1200"]').press('Enter');
        await panel.locator('[data-design-tab=details]').press('Enter');
        await panel.locator('[data-style-width=narrow]').press('Enter');
        await panel.locator('[data-style-buttons=soft]').press('Enter');
        await ready();
        assert.equal(await frame.locator('main .hero .shell').evaluate(el => getComputedStyle(el).maxWidth), '920px');
        assert.equal(await frame.locator('main .hero .button').evaluate(el => getComputedStyle(el).borderRadius), '10px');
        assert.ok(await frame.locator('main .hero .button').evaluate(el => {
            const box = el.getBoundingClientRect();
            return box.top >= 0 && box.bottom <= el.ownerDocument.defaultView.innerHeight;
        }));
        const after = await call({path: base});
        assert.deepEqual(result.pages, after.pages);
        assert.equal(result.audits, after.audits);
    });

    test('Site styles keep a stale look until reload and retry a lost acknowledgement once', async t => {
        const {page, panel, launch, ready, save, before, call} = await open(t, 390);
        await launch();
        const snapshot = JSON.parse((await send(call)).body).snapshot;
        const design = JSON.stringify({...snapshot.design, width: 'wide'});
        assert.equal((await send(call, {...original, operation: 'save', version: snapshot.version, design})).status, 200);
        const look = panel.locator('[data-style-look=linen]');
        const submit = panel.locator('[data-design-save]');
        await look.press('Enter');
        await ready();
        await submit.press('Enter');
        await panel.locator('[data-design-conflict]').waitFor();
        assert.equal(await look.getAttribute('aria-pressed'), 'true');
        assert.ok(await submit.isDisabled());
        await panel.locator('[data-design-reload]').press('Enter');
        await panel.locator('[data-design-conflict]').waitFor({state: 'hidden'});
        await ready();
        assert.equal(await panel.locator('[data-style-width=wide]').getAttribute('aria-pressed'), 'true');
        await look.press('Enter');
        await ready();
        await page.route(origin + endpoint, async route => {
            const result = await send(call, Object.fromEntries(new URLSearchParams(route.request().postData())));
            assert.equal(result.status, 200);
            await route.abort();
        }, {times: 1});
        await submit.press('Enter');
        await panel.getByText(/could not be confirmed/).waitFor();
        assert.ok(await submit.isEnabled());
        await save();
        const result = await send(call);
        assert.equal(JSON.parse(result.body).snapshot.design.palette, 'linen');
        assert.equal(result.audits, before.audits + 2);
        assert.deepEqual(result.pages, before.pages);
    });

    test('Site styles reject foreign sessions, unsupported values and mixed preview operations without writing', async t => {
        const call = fixture(t);
        const before = await send(call);
        const snapshot = JSON.parse(before.body).snapshot;
        assert.deepEqual(snapshot.pages, []);
        const design = {...snapshot.design, palette: 'slate'};
        const form = {...original, operation: 'save', version: snapshot.version, design: JSON.stringify(design)};
        for (const [status, change] of [[403, {_csrf: ''}], [403, {identity: '1:1:10:21'}],
            [422, {version: 'bad'}], [422, {design: {}}], [422, {design: ' '.repeat(1025)}],
            [422, {design: JSON.stringify({...design, css: 'body{}'})}]]) {
            const response = await send(call, {...form, ...change});
            assert.equal(response.status, status);
            assert.match(response.headers['Cache-Control'], /private.*no-store/);
            assert.ok(!response.body.includes('Synthetic Site'));
        }
        const preview = {_csrf: original._csrf, page_id: '1', title: 'Test', block_stack_json: '[]', accent_color: '#123456',
            path: '/', menu: 'visible', styles: form.design, view: 'page'};
        const header = JSON.parse((await call({path: base + '/header', method: 'POST', form: original})).body).snapshot.design;
        for (const change of [{view: 'blocks'}, {view: 'editor'}, {header: JSON.stringify(header)}, {styles: '{}'}]) {
            const response = await call({method: 'POST', path: base + '/canvas', form: {...preview, ...change}});
            assert.equal(response.status, 422);
        }
        for (const actor of [null, 2, 3]) {
            assert.equal((await call({method: 'POST', path: endpoint, form, actor})).status, 403);
        }
        await call({path: base, actor: 1});
        const after = await send(call);
        assert.deepEqual(JSON.parse(after.body).snapshot, snapshot);
        assert.deepEqual(after.pages, before.pages);
        assert.equal(after.audits, before.audits);
    });

    test('Site styles reach both checked visitor pages and survive a subsequent change to the draft', async t => {
        const {page, panel, launch, ready, save, frame} = await open(t, 1440, '1');
        await launch();
        await panel.locator('[data-style-look=linen]').press('Enter');
        await ready();
        await panel.locator('[data-design-next]').press('Enter');
        await ready();
        assert.equal(await frame.locator('main h1').textContent(), 'Contact');
        assert.equal(await accent(frame), '#815329');
        await save();
        await panel.locator('[data-design-close]').press('Enter');
        await page.goto(origin + base + '/releases');
        await page.getByRole('checkbox', {name: 'I approve selecting this reviewed release.'}).check();
        await page.getByRole('button', {name: 'Publish checked release'}).press('Enter');
        await page.getByRole('status').waitFor();
        await page.goto(origin + base + '/pages/1#design');
        await launch();
        await panel.locator('[data-style-reset]').press('Enter');
        await ready();
        assert.equal(await frame.locator('body').getAttribute('data-builder-typography'), null);
        await save();
        await panel.locator('[data-design-close]').press('Enter');
        for (const path of ['/', '/contact/']) {
            await page.goto(publicOrigin + path);
            assert.equal(await accent(page), '#815329');
            assert.equal(await page.locator('body').getAttribute('data-builder-typography'), 'editorial');
            assert.equal(await page.locator('script,[data-style-look],[data-design-page],[data-preview-page]').count(), 0);
        }
    });
}
