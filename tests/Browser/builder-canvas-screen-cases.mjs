import assert from 'node:assert/strict';
import {checkResponsiveDeviceFocus} from './builder-website-device-cases.mjs';

export function registerDraftScreenCases({test, editor, base}) {
    const area = (frame, index) => frame.locator('main > section[data-builder-block]').nth(index);
    const top = (frame, index) => area(frame, index).evaluate(el => el.getBoundingClientRect().top);
    const focused = item => item.evaluate(el => el === document.activeElement);
    const widthOf = frame => frame.locator('html').evaluate(el => el.clientWidth);

    async function start(t, width = 1440, setup = null) {
        const session = await editor(t, setup ? '1' : 'create?design=stay', width, setup);
        const {dialog, review, command, loaded, page} = session;
        const desktop = review.frameLocator('.wpv-viewport iframe');
        const phone = review.frameLocator('.wpv-phone iframe');
        const control = name => review.locator('[data-website-' + name + ']');
        const open = async () => {
            await command('review');
            await loaded();
        };
        const compare = async () => {
            await control('compare').press('Enter');
            await review.locator('.wpv-phone[aria-busy=false] iframe').waitFor({state: 'attached'});
        };
        const stack = async () => JSON.parse(await page.locator('[data-stack-input]').inputValue());
        return {...session, desktop, phone, control, open, compare, stack,
            picker: dialog.locator('#visual-section'), heading: dialog.locator('.visual-fields .studio-heading-field input')};
    }

    test('Canvas draft preview preserves keyboard focus when the comparison changes width', async t => {
        const {page, review, control, open, compare, previews, noWrites, stack} = await start(t);
        const before = await stack();
        await open();
        await compare();
        await checkResponsiveDeviceFocus(page, review, control);
        assert.equal(previews.length, 1);
        assert.deepEqual(await stack(), before);
        await noWrites();
    });

    test('Canvas draft preview follows the same section across widths, including section scroll margins', async t => {
        const {open, compare, review, desktop, phone, control, previews, noWrites} = await start(t);
        await open();
        await review.locator('[data-review-size="1200"]').press('Enter');
        await area(desktop, 3).evaluate(el => el.scrollIntoView({block: 'start', behavior: 'instant'}));
        await review.locator('[data-review-size="390"]').press('Enter');
        assert.equal(await widthOf(desktop), 390);
        assert.ok(Math.abs(await top(desktop, 3)) < 24);
        assert.match(await control('section').locator('option:checked').innerText(), /Before you pack/);
        await compare();
        assert.ok(await focused(control('section')));
        await control('section').selectOption({label: 'Settle in by the window'});
        for (const frame of [desktop, phone]) assert.ok(Math.abs(await top(frame, 1)) < 2);
        await control('phone-width').selectOption('320');
        await control('desktop-width').selectOption('1440');
        assert.equal(await widthOf(desktop), 1440);
        assert.equal(await widthOf(phone), 320);
        await control('down').press('Enter');
        assert.ok(await control('down').evaluate(el => parseFloat(getComputedStyle(el).outlineOffset) < 0));
        for (const frame of [desktop, phone]) assert.ok(Math.abs(await top(frame, 2)) < 2);
        await control('compare').press('Enter');
        assert.equal(await widthOf(desktop), 390);
        assert.equal(await review.locator('iframe').count(), 1);
        await control('up').press('Enter');
        assert.ok(Math.abs(await top(desktop, 1)) < 2);
        assert.equal(previews.length, 1);
        await noWrites();
    });

    test('Canvas draft preview compares unsaved edits with no active links, forms or editor markers', async t => {
        const {open, compare, dialog, page, review, desktop, phone, control, command, ready, heading, previews, stack, noWrites} = await start(t);
        const before = await stack();
        const text = 'A weekend at Larch Lake';
        await dialog.locator('[data-device="768"]').click();
        await heading.fill(text);
        await open();
        assert.equal(await widthOf(desktop), 768);
        await compare();
        for (const frame of [desktop, phone]) {
            assert.equal(await frame.locator('h1').textContent(), text);
            assert.equal(await frame.locator('script, a[href], form[action], [data-canvas-block], [data-selected], [contenteditable]').count(), 0);
            assert.equal(await frame.locator('form').count(), 0);
            assert.equal(await frame.locator('#contact input[inert][name=email]').count(), 1);
            assert.equal(await frame.locator('input:not([inert]), button:not([inert]), textarea:not([inert])').count(), 0);
        }
        for (const el of await review.locator('iframe').all()) {
            assert.equal(await el.getAttribute('sandbox'), 'allow-same-origin');
            assert.equal(await el.getAttribute('referrerpolicy'), 'no-referrer');
        }
        await control('sync').press('Space');
        assert.equal(await control('sync').getAttribute('aria-pressed'), 'false');
        await area(phone, 1).evaluate(el => el.scrollIntoView());
        await page.waitForFunction(() => document.querySelector('[data-page-review] [data-website-section]').selectedIndex === 2);
        assert.ok(await top(desktop, 1) > 200);
        const previous = await top(phone, 1);
        // Comparison can render before the editor catches up with the heading edit.
        await control('pick').waitFor({state: 'visible'});
        await control('pick').press('Enter');
        await control('block').selectOption('3');
        await page.keyboard.press('Escape');
        assert.ok(await focused(control('pick')));
        assert.ok(await top(desktop, 1) > 200);
        assert.ok(Math.abs(await top(phone, 1) - previous) <= 1);
        await control('sync').press('Enter');
        assert.ok(Math.abs(await top(desktop, 1) - previous) <= 1);
        await page.keyboard.press('Control+s');
        await page.keyboard.press('Escape');
        assert.equal(await review.count(), 0);
        assert.equal(await heading.inputValue(), text);
        assert.equal(await dialog.locator('[data-device="768"]').getAttribute('aria-pressed'), 'true');
        assert.equal(previews.length, 1);
        await command('undo');
        await ready();
        assert.deepEqual(await stack(), before);
        await noWrites();
    });

    for (const width of [320, 1200]) {
        test('Canvas draft preview targets the right duplicate past private and incomplete blocks at ' + width, async t => {
            const setup = async call => {
                const path = base + '/pages/1';
                const before = await call({path});
                const result = await call({path, method: 'POST', form: {
                    _csrf: 'authoring-release-token', title: 'Workshop weekends', slug: '/', is_homepage: '1',
                    access_revision: String(before.pages.find(p => Number(p.id) === 1).current_revision_id),
                    content_mode: 'blocks', block_stack_json: JSON.stringify([
                        {type: 'hero', heading: 'Print studio'}, {type: 'content', heading: 'Dates', body: 'Morning session'},
                        {type: 'content', heading: 'Private rates', draft_only: true}, {type: 'form', enabled: false},
                        {type: 'content', heading: 'Dates', body: 'Afternoon session'},
                    ]),
                }});
                assert.equal(result.status, 302);
            };
            const {open, compare, page, command, phone, control, noWrites, stack, heading, ready, picker, review} = await start(t, width, setup);
            await heading.fill('First edition');
            await ready();
            const edited = await stack();
            await command('setup');
            await open();
            await compare();
            if (width === 320) await control('side="phone"').tap();
            await control('pick').press('Enter');
            assert.ok(await focused(control('block')));
            assert.deepEqual(await control('block').locator('option').evaluateAll(list => list.map(item => item.value)), ['1', '2', '5']);
            assert.equal(await phone.getByText('Private rates').count(), 0);
            if (width === 320) await phone.getByText('Afternoon session').tap();
            else await control('block').press('End');
            assert.equal(await control('block').inputValue(), '5');
            assert.ok(await review.locator('[data-review-next]').isHidden());
            assert.equal(await review.locator('a').count(), 0);
            await control('resume').press('Enter');
            assert.equal(await picker.inputValue(), '4');
            assert.ok(await focused(picker));
            assert.deepEqual(await stack(), edited);
            await heading.fill('Afternoon dates');
            await ready();
            assert.equal((await stack())[1].heading, 'Dates');
            assert.equal((await stack())[4].heading, 'Afternoon dates');
            await command('undo');
            await ready();
            assert.deepEqual(await stack(), edited);
            await open();
            assert.equal(await review.locator('iframe').count(), 1);
            await page.keyboard.press('Escape');
            await noWrites();
        });
    }

    test('Canvas draft preview waits for matching editor positions without blocking comparison', async t => {
        const {page, heading, desktop, control, open, compare, picker, noWrites, ready} = await start(t);
        let release;
        const hold = new Promise(resolve => { release = resolve; });
        await page.route('**/builder/canvas', async route => {
            if (new URLSearchParams(route.request().postData()).get('view') !== 'page') await hold;
            return route.fallback();
        });
        try {
            await heading.fill('A long weekend');
            await open();
            await compare();
            assert.equal(await desktop.locator('h1').textContent(), 'A long weekend');
            assert.ok(await control('pick').isHidden(), 'old canvas positions cannot identify newer content');
        } finally {
            release();
        }
        await ready();
        await control('pick').press('Enter');
        await control('block').selectOption('2');
        await control('resume').press('Enter');
        assert.equal(await picker.inputValue(), '1');
        await noWrites();
    });

    test('Canvas draft preview stays read-only when editor positions cannot identify draft blocks', async t => {
        const {dialog, ready, open, control, noWrites, review, compare} = await start(t);
        const editor = dialog.frameLocator('[data-canvas-preview] iframe:visible');
        await ready();
        for (const value of ['', '29']) {
            const block = value ? editor.locator('main > section[data-builder-block]').last() : area(editor, 0);
            const original = await block.getAttribute('data-canvas-block');
            await block.evaluate((el, value) => { el.dataset.canvasBlock = value; }, value);
            await open();
            await compare();
            assert.ok(await control('pick').isHidden());
            await review.locator('[data-review-back]').press('Enter');
            await block.evaluate((el, value) => { el.dataset.canvasBlock = value; }, original);
        }
        await noWrites();
    });

    test('Canvas draft preview refuses a stale choice and lets the owner return to the editor', async t => {
        const {page, open, control, review, picker, noWrites} = await start(t);
        const initial = await picker.inputValue();
        await open();
        await control('pick').press('Enter');
        await control('block').selectOption('2');
        const source = page.locator('[data-stack-input]');
        const previous = await source.inputValue();
        await source.evaluate(el => { el.value = JSON.stringify(JSON.parse(el.value).reverse()); });
        await control('resume').press('Enter');
        assert.ok(await control('pick').isHidden());
        assert.match(await control('note').innerText(), /draft changed/);
        assert.ok(await focused(review.locator('[data-review-back]')));
        await source.evaluate((el, value) => { el.value = value; }, previous);
        await page.keyboard.press('Escape');
        assert.equal(await picker.inputValue(), initial);
        await noWrites();
    });

    test('Canvas draft preview reuses the one snapshot after a failed phone frame and returns to publish review', async t => {
        const {open, page, dialog, review, compare, control, desktop, previews, noWrites} = await start(t);
        await open();
        await control('section').selectOption({label: 'Plan a weekend away'});
        await page.evaluate(() => {
            const proto = HTMLIFrameElement.prototype;
            const srcdoc = Object.getOwnPropertyDescriptor(proto, 'srcdoc');
            Object.defineProperty(proto, 'srcdoc', {...srcdoc, set() {
                Object.defineProperty(proto, 'srcdoc', srcdoc);
                srcdoc.set.call(this, '<!doctype html><title>Failed</title>');
            }});
        });
        await control('compare').press('Enter');
        await control('note').getByText(/Phone preview unavailable/).waitFor();
        assert.ok(await focused(control('compare')));
        assert.equal(await review.locator('iframe').count(), 1);
        assert.ok(Math.abs(await top(desktop, 2)) < 2);
        await compare();
        assert.equal(await control('note').textContent(), '');
        assert.equal(previews.length, 1);
        await review.locator('[data-review-next]').press('Enter');
        assert.ok(await dialog.locator('[data-release-panel]').isVisible());
        assert.ok(await dialog.locator('[data-release-website]').isHidden());
        assert.equal(await review.count(), 0);
        await noWrites();
    });

    test('Canvas draft preview keeps FAQ answers open between screens, including a newly opened comparison', async t => {
        const {open, compare, page, desktop, phone, control, noWrites} = await start(t, 390);
        const first = frame => frame.locator('main .builder-faq-entries details').first();
        await open();
        await control('section').selectOption({label: 'Before you pack'});
        await first(desktop).locator('summary').tap();
        assert.ok(await first(desktop).evaluate(el => el.open));
        await compare();
        await control('side="phone"').tap();
        assert.ok(await first(phone).evaluate(el => el.open));
        await first(phone).locator('summary').press('Enter');
        await page.waitForFunction(() => !document.querySelector('[data-page-review] .wpv-viewport iframe')
            .contentDocument.querySelector('.builder-faq-entries details').open);
        await control('side="desktop"').tap();
        assert.equal(await first(desktop).evaluate(el => el.open), false);
        await noWrites();
    });

    test('Canvas draft preview keeps comparison, editing and keyboard focus usable at narrow and enlarged widths', async t => {
        const {page, open, review, control, compare, noWrites} = await start(t, 320);
        await open();
        const failures = [];
        for (const comparing of [false, true]) {
            if (comparing) await compare();
            for (const selecting of [false, true]) {
                if (selecting) await control('pick').press('Enter');
                for (const scale of [100, 200]) {
                    await page.emulateMedia({forcedColors: scale === 200 ? 'active' : 'none'});
                    await page.evaluate(scale => { document.documentElement.style.fontSize = scale + '%'; }, scale);
                    for (const [width, height] of [[320, 568], [390, 844], [568, 320], [768, 640], [1200, 800], [1440, 900]]) {
                        await page.setViewportSize({width, height});
                        const result = await review.evaluate(el => {
                            const clipped = [...el.querySelectorAll('button, select')].filter(item => {
                                const r = item.getBoundingClientRect();
                                return item.getClientRects().length && (r.width < 44 || r.height < 44
                                    || r.left < -1 || r.top < -1 || r.right > innerWidth + 1 || r.bottom > innerHeight + 1);
                            }).map(item => item.getAttribute('aria-label') || item.textContent.trim());
                            return {clipped, fits: el.scrollWidth <= el.clientWidth + 1 && el.scrollHeight <= el.clientHeight + 1,
                                height: el.querySelector('.wpv-viewport').clientHeight};
                        });
                        if (result.clipped.length || !result.fits || result.height < 90) {
                            failures.push({comparing, selecting, scale, width, ...result});
                        }
                    }
                }
                if (selecting) {
                    await page.keyboard.press('Escape');
                    assert.ok(await focused(control('pick')));
                }
            }
        }
        assert.deepEqual(failures, []);
        await noWrites();
    });

    if (process.env.BUILDER_VERIFY_ALL_PREVIEWS === '1') {
        test('Canvas draft preview maps the entire authored catalog to the same blocks on both screens', {timeout: 900000}, async t => {
            const {page, call, review, desktop, phone, open, compare, control, picker, ready, stack, previews, noWrites} = await start(t);
            const path = base + '/pages/1';
            const edit = new URL(path + '#design', page.url()).href;
            const catalog = await page.locator('[data-builder-authored-catalog]').evaluate(el =>
                JSON.parse(el.textContent).map(entry => entry.content));
            const remaining = new Set(catalog.map(block => block.style.layout));
            assert.equal(remaining.size, catalog.length);

            // Spread the designs across real drafts with at most one form and 30 blocks per page.
            const forms = catalog.filter(block => block.type === 'form');
            const count = Math.max(forms.length, Math.ceil(catalog.length / 30));
            const pages = Array.from({length: count}, (_, i) => forms[i] ? [forms[i]] : []);
            catalog.filter(block => block.type !== 'form').forEach((block, i) => pages[i % count].push(block));
            assert.ok(pages.length);

            async function inspect(frame, width, layouts) {
                const result = await frame.locator('html').evaluate(async root => {
                    await root.ownerDocument.fonts.ready;
                    const blocks = [...root.querySelectorAll('main > section[data-builder-block]')];
                    return {
                        width: root.clientWidth,
                        overflow: root.scrollWidth > root.clientWidth + 1,
                        visible: blocks.filter(node => node.offsetWidth && node.offsetHeight).map(node => node.dataset.layout),
                        active: root.querySelectorAll('script, a[href], form, [contenteditable], [data-canvas-block]').length,
                    };
                });
                assert.deepEqual(result, {width, overflow: false, visible: layouts, active: 0});
            }

            for (const blocks of pages) {
                await page.goto('about:blank');
                const current = (await call({path})).pages.find(p => Number(p.id) === 1);
                const saved = await call({path, method: 'POST', form: {
                    _csrf: 'authoring-release-token', title: 'Bay House', slug: '/', is_homepage: '1',
                    access_revision: String(current.current_revision_id), content_mode: 'blocks',
                    block_stack_json: JSON.stringify(blocks),
                }});
                const layouts = blocks.map(block => block.style.layout);
                assert.equal(saved.status, 302, layouts[0]);
                const snapshot = await call({path: base});
                await page.goto(edit);
                await ready();
                const before = await stack();
                await open();
                await review.locator('[data-review-size="768"]').press('Enter');
                await inspect(desktop, 768, layouts);
                await compare();
                await control('desktop-width').selectOption('1200');
                await control('phone-width').selectOption('320');
                await inspect(desktop, 1200, layouts);
                await inspect(phone, 320, layouts);

                await control('pick').press('Enter');
                const choices = control('block');
                assert.equal(await choices.locator('option').count(), layouts.length);
                for (const [i, layout] of layouts.entries()) {
                    await choices.selectOption(String(i + 1));
                    for (const frame of [desktop, phone]) {
                        assert.equal(await frame.locator('section[data-picked]').getAttribute('data-layout'), layout);
                    }
                    assert.ok(remaining.delete(layout), layout);
                }
                await control('resume').press('Enter');
                assert.equal(await picker.inputValue(), String(layouts.length - 1));
                assert.deepEqual(await stack(), before);
                await noWrites(snapshot);
            }
            assert.equal(previews.length, pages.length);
            assert.equal(remaining.size, 0);
            t.diagnostic(catalog.length + ' authored layouts compared in ' + pages.length + ' drafts at 320, 768 and 1200 px');
        });
    }
}
