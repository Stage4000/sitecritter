import assert from 'node:assert/strict';
import {mkdirSync} from 'node:fs';
import {resolve} from 'node:path';

const focused = item => item.evaluate(el => document.activeElement === el);
const capture = async (page, name) => {
    if (!process.env.SAMPLE_REVIEW_SCREENS) return;
    const dir = resolve(process.env.SAMPLE_REVIEW_SCREENS);
    mkdirSync(dir, {recursive: true});
    await page.screenshot({path: resolve(dir, 'Text-' + page.viewportSize().width + '-' + name + '.png')});
};

export function registerStarterTextCases({test, fixture, mount, origin, publicOrigin, base}) {
    async function start(t, width = 1440, key = 'rooms') {
        const call = fixture(t);
        const before = await call({path: base, control: 'empty_pages'});
        const {context, requests, unexpected} = await mount(t, call, {width, touch: width < 600, dark: width < 500, js: true});
        const page = await context.newPage();
        const errors = [];
        page.setDefaultTimeout(9500);
        page.on('pageerror', error => errors.push(error.message));
        t.after(() => assert.deepEqual([...errors, ...unexpected], []));
        const editor = page.locator('dialog.visual-editor[open]');
        const ready = () => editor.locator('[data-canvas-preview][aria-busy=false] iframe:visible').waitFor();
        const stack = async () => JSON.parse(await page.locator('[data-stack-input]').inputValue());
        const writes = () => requests.filter(r => r.method !== 'GET' && r.path !== base + '/canvas');
        const trigger = source => editor.locator('[data-sample-open="' + source + '"]');
        const dialog = editor.locator('.sample-review[open]');
        const find = name => dialog.locator('[data-sample-' + name + ']');
        const loaded = () => dialog.locator('[data-sample-frame][aria-busy=false] iframe:visible').waitFor();
        const preview = dialog.frameLocator('[data-sample-frame] iframe:visible');
        const open = async (source = 'stage') => {
            await trigger(source).press('Enter');
            await loaded();
        };
        const review = editor.locator('[data-release-panel]');
        const publish = () => editor.locator('[data-canvas-publish]').press('Enter');
        await page.goto(origin + base + '/pages/create?design=' + key + '#design');
        await ready();
        return {page, context, call, before, editor, ready, requests, stack, writes, trigger, dialog,
            find, loaded, preview, open, review, publish};
    }

    test('Personalize protects checked and unchecked edits until the owner applies or discards them', async t => {
        const {page, editor, ready, stack, writes, dialog, find, loaded, open} = await start(t, 390);
        await editor.locator('[data-canvas-save]').press('Enter');
        await page.waitForURL(/\/builder\/pages\/\d+#design-\d+$/);
        await ready();
        const original = await stack();
        const canLeave = () => page.evaluate(() => window.dispatchEvent(new Event('beforeunload', {cancelable: true})));
        await open();
        const heading = dialog.getByLabel('Heading', {exact: true});
        assert.ok(await canLeave(), 'opening a saved page is clean');
        await heading.fill('Riverside hideaway');
        assert.equal(await canLeave(), false, 'unapplied text must survive a canceled navigation');
        await loaded();
        await heading.press('Control+s');
        assert.ok(await focused(find('apply')));
        assert.match(await find('note').innerText(), /apply.*save/i);
        await find('review').press('Enter');
        const included = find('items').getByRole('checkbox');
        await included.press('Space');
        await loaded();
        assert.ok(await find('apply').isDisabled());
        assert.equal(await canLeave(), false, 'unchecked suggestions are still recoverable here');
        await included.press('Meta+s');
        assert.ok(await focused(included));
        await included.press('Space');
        await loaded();
        await page.keyboard.press('Escape');
        assert.equal(await heading.inputValue(), 'Riverside hideaway');
        await heading.press('Meta+s');
        assert.ok(await focused(find('apply')));
        await page.keyboard.press('Escape');
        await find('continue').press('Control+s');
        assert.ok(await focused(find('continue')));
        await find('continue').press('Enter');
        await dialog.getByRole('button', {name: 'Restore · Heading'}).press('Enter');
        assert.ok(await canLeave(), 'restoring the last original field removes the warning');
        await heading.fill('A second idea');
        await heading.press('Escape');
        await find('leave').press('Enter');
        await dialog.waitFor({state: 'detached'});
        assert.ok(await canLeave(), 'closing the review removes its warning');
        assert.deepEqual(await stack(), original);
        assert.equal(writes().length, 1, 'Save shortcuts in this dialog never write a page');
    });

    test('First release opens the remaining sample prices and confirmation on just the reviewed revision', async t => {
        const {page, context, editor, ready, dialog, loaded, open, find, writes, call} = await start(t, 390);
        await open();
        await dialog.getByLabel('Heading', {exact: true}).fill('A weekend in the forest');
        await loaded();
        await find('apply').press('Enter');
        await dialog.waitFor({state: 'detached'});
        await ready();
        await editor.locator('[data-canvas-save]').press('Enter');
        await page.waitForURL(/\/builder\/pages\/\d+#design-\d+$/);
        await ready();
        const saved = new URL(page.url()).pathname;
        const revision = await page.locator('[name=access_revision]').inputValue();
        await page.goto(origin + base + '/releases');
        const hint = page.locator('.release-starter-review');
        assert.equal(await hint.count(), 1, 'The first review should point to unedited prices and the form reply');
        assert.match(await hint.innerText(), /prices.*form confirmation/is);
        assert.doesNotMatch(await hint.innerText(), /\$145|A weekend in the forest/);
        const shortcut = hint.getByRole('link', {name: /Personalize text/});
        const url = await shortcut.getAttribute('href');
        assert.equal(url, saved + '#design-1-samples-' + revision);
        for (const [width, scale] of [[1440, 100], [768, 100], [390, 100], [320, 200]]) {
            await page.setViewportSize({width, height: 760});
            await page.evaluate(value => document.documentElement.style.fontSize = value + '%', scale);
            await shortcut.focus();
            assert.ok(await focused(shortcut));
            assert.ok(await hint.evaluate(el => el.scrollWidth <= el.clientWidth + 1 &&
                el.querySelector('a').getBoundingClientRect().height >= 44), 'guidance at ' + width);
            assert.ok(await hint.evaluate(el => {
                const range = document.createRange();
                for (const item of el.querySelectorAll('strong,p,a')) {
                    const text = item.firstChild;
                    for (const word of text.data.matchAll(/\S+/g)) {
                        range.setStart(text, word.index);
                        range.setEnd(text, word.index + word[0].length);
                        if (range.getClientRects().length !== 1) return false;
                    }
                }
                return true;
            }), 'no split words in release guidance at ' + width);
        }
        assert.equal(writes().length, 1);
        const plain = await mount(t, call, {width: 320, js: false, dark: false});
        const native = await plain.context.newPage();
        await native.goto(origin + base + '/releases');
        const link = native.locator('.release-starter-review a');
        assert.equal(await link.getAttribute('href'), url);
        const fallback = plain.context.waitForEvent('page');
        await link.press('Enter');
        const settings = await fallback;
        await settings.locator('[data-builder-stack-fallback]').waitFor();
        assert.match(await settings.locator('[data-builder-stack-fallback]').innerText(), /block content is preserved/);
        assert.equal(new URL(settings.url()).pathname, saved);
        assert.deepEqual(plain.unexpected, []);
        assert.ok(plain.requests.every(request => request.method === 'GET'));
        await settings.close();
        await native.close();

        const opening = context.waitForEvent('page');
        await page.keyboard.press('Enter');
        const tab = await opening;
        tab.setDefaultTimeout(9500);
        const review = tab.locator('.sample-review[open]');
        const preview = review.locator('[data-sample-frame][aria-busy=false] iframe:visible');
        await preview.waitFor();
        assert.equal(await tab.evaluate(() => window.opener), null);
        assert.equal(writes().length, 1);
        await review.locator('[data-sample-priority]').press('Enter');
        await review.getByLabel('Package 1 · Price', {exact: true}).fill('$180');
        await review.getByLabel('Package 2 · Price', {exact: true}).fill('$240');
        await review.locator('[data-sample-block]').selectOption('4');
        const reply = 'We received your request. A stay is not confirmed yet.';
        await review.getByLabel('After-submit message', {exact: true}).fill(reply);
        await preview.waitFor();
        await review.locator('[data-sample-apply]').press('Enter');
        await review.waitFor({state: 'detached'});
        await tab.locator('[data-canvas-save]').press('Enter');
        await tab.locator('[data-canvas-save-state][data-state=saved]').waitFor();
        assert.equal(writes().length, 2);
        await tab.close();

        // The original review is still open. Its shortcut must not redirect an
        // edit into whatever has since taken the place of that saved draft.
        await page.goto(origin + url);
        const stale = page.locator('[data-canvas-error]').filter({hasText: /page changed/});
        await stale.waitFor();
        assert.equal(await editor.count(), 0);
        await stale.getByRole('link', {name: 'Review the latest saved website'}).press('Enter');
        await page.waitForURL(origin + base + '/releases');
        assert.equal(await hint.count(), 0, 'No price or reply example remains');
        await page.getByRole('checkbox', {name: 'I approve selecting this reviewed release.'}).check();
        await page.getByRole('button', {name: 'Publish checked release'}).press('Enter');
        await page.getByRole('status').waitFor();
        await page.goto(publicOrigin + '/');
        await page.getByRole('heading', {name: 'A weekend in the forest'}).waitFor();
        assert.match(await page.locator('main').innerText(), /\$180[\s\S]*\$240/);
        assert.doesNotMatch(await page.content(), /\$145|\$195|release-starter-review/);
        const contact = page.locator('#contact');
        await contact.locator('[name=name]').fill('Cedar Visitor');
        await contact.locator('[name=email]').fill('visitor@example.test');
        await contact.locator('[name=message]').fill('Is there space for two on Friday?');
        await contact.locator('button').press('Enter');
        await page.waitForURL(/forms\/submit/);
        await page.getByText(reply, {exact: true}).waitFor();
        assert.doesNotMatch(await page.content(), /send a quote and booking instructions/);
        await page.goto(origin + '/services/10/forms');
        await page.getByText('Cedar Visitor', {exact: true}).first().waitFor();
    });

    test('Personalize starter text across opening, pricing and form with one undo, then publish exactly those edits', async t => {
        const {page, editor, call, before, ready, stack, writes, dialog, find, loaded, preview, open, review, trigger, publish} = await start(t);
        const initial = await stack();
        await capture(page, 'canvas');
        await open();
        await capture(page, 'start');
        assert.equal(await find('block').locator('option').count(), 5);
        assert.equal(await preview.locator('form,script,a[href],iframe').count(), 0);
        assert.equal(await dialog.locator('iframe').getAttribute('sandbox'), 'allow-same-origin');
        assert.equal(await dialog.locator('iframe').getAttribute('referrerpolicy'), 'no-referrer');
        const headline = 'Your weekend at Red Oak Lodge';
        await dialog.getByLabel('Heading', {exact: true}).fill(headline);
        assert.ok(await find('apply').isDisabled());
        await loaded();
        await preview.getByRole('heading', {name: headline}).waitFor();
        await capture(page, 'edited');
        await find('priority').press('Enter');
        const rate = dialog.getByLabel('Package 1 · Price', {exact: true});
        assert.ok(await focused(rate));
        await rate.fill('$165');
        await loaded();
        await preview.getByText('$165', {exact: true}).waitFor();
        await capture(page, 'rates');
        await dialog.locator('[data-sample-mode=before]').press('Enter');
        await loaded();
        await preview.getByText('$145', {exact: true}).waitFor();
        assert.ok(await find('apply').isDisabled());
        await dialog.locator('[data-sample-mode=after]').press('Enter');
        await loaded();
        await find('block').selectOption('4');
        const confirmation = 'Thanks for writing. We will reply with room availability.';
        await dialog.getByLabel('After-submit message', {exact: true}).fill(confirmation);
        await loaded();
        await preview.getByText(confirmation, {exact: true}).waitFor();
        assert.equal(await preview.locator('script,form,a[href]').count(), 0);
        assert.match(await find('context').innerText(), /No message sent/);
        await capture(page, 'form');
        assert.equal(await find('apply').innerText(), 'Apply 3 edits');
        await find('block').selectOption('1');
        await dialog.getByLabel('Package 2 · Price', {exact: true}).fill('$225');
        await find('review').press('Enter');
        const rows = find('items').getByRole('listitem');
        assert.equal(await rows.count(), 4);
        assert.deepEqual(await rows.nth(2).locator('dd').allTextContents(), ['$195', '$225']);
        await rows.nth(2).getByRole('checkbox').press('Space');
        assert.ok(await find('apply').isDisabled());
        await loaded();
        await preview.getByText('$195', {exact: true}).waitFor();
        assert.equal(await preview.getByText('$225', {exact: true}).count(), 0);
        assert.equal(await find('apply').innerText(), 'Apply 3 edits');
        assert.deepEqual(await stack(), initial);
        assert.deepEqual(writes(), []);
        await find('apply').press('Enter');
        await dialog.waitFor({state: 'detached'});
        await ready();
        const expected = structuredClone(initial);
        expected[0].heading = headline;
        expected[1].plans[0].price = '$165';
        expected[4].success_message = confirmation;
        assert.deepEqual(await stack(), expected);
        await editor.locator('[data-canvas-undo]').press('Enter');
        await ready();
        assert.deepEqual(await stack(), initial);
        await editor.locator('[data-canvas-redo]').press('Enter');
        await ready();
        assert.deepEqual(await stack(), expected);
        await publish();
        await review.waitFor();
        assert.match(await trigger('release').textContent(), /1 sample price\s*$/);
        await capture(page, 'publish');
        await open('release');
        await find('priority').press('Enter');
        assert.ok(await focused(dialog.getByLabel('Package 2 · Price', {exact: true})));
        assert.ok(await rate.isHidden());
        await page.keyboard.press('Escape');
        assert.ok(await focused(trigger('release')));
        await review.locator('[data-release-close]').press('Enter');
        assert.equal((await call({path: base})).audits, before.audits);
        assert.deepEqual(writes(), []);
        await editor.locator('[data-canvas-save]').press('Enter');
        await page.waitForURL(/\/builder\/pages\/\d+#design-\d+$/);
        await ready();
        const savedPath = new URL(page.url()).pathname;
        assert.equal(writes().length, 1);
        assert.equal(writes()[0].result.selectedId, null);
        await page.goto(origin + savedPath + '/preview');
        await page.getByRole('heading', {name: headline}).waitFor();
        assert.equal(await page.locator('form').count(), 0);
        await page.goto(origin + base + '/releases');
        await page.getByRole('checkbox', {name: 'I approve selecting this reviewed release.'}).check();
        await page.getByRole('button', {name: 'Publish checked release'}).press('Enter');
        await page.getByRole('status').waitFor();
        await page.goto(publicOrigin + '/');
        await page.getByRole('heading', {name: headline}).waitFor();
        await page.getByText('$165', {exact: true}).waitFor();
        await page.getByText('$195', {exact: true}).waitFor();
        assert.equal(await page.getByText('$145', {exact: true}).count(), 0);
        assert.equal(await page.locator('.sample-review,[data-sample-open],[data-sample-current]').count(), 0);
        assert.equal((await call({path: base + '/releases'})).releaseCount, 1);
    });

    async function fits(dialog) {
        const problems = await dialog.evaluate(el => [el, ...el.querySelectorAll(
            '.sample-bar,.sample-title,.sample-caption,.sample-switch,.sample-stage,.sample-inspector,.sample-navigation,.sample-scroll,footer,button,.sample-field,.sample-edits,.sample-edits li'
        )].filter(node => node.clientWidth && (node.scrollWidth > node.clientWidth + 1
            || (node.tagName === 'BUTTON' && node.scrollHeight > node.clientHeight + 1)))
            .map(node => [node.className, node.innerText.slice(0, 42), node.scrollWidth, node.clientWidth]));
        assert.deepEqual(problems, []);
    }

    for (const [width, height, zoom] of [[320, 568, 100], [390, 844, 100], [768, 950, 100], [1200, 820, 100],
        [768, 360, 100], [1200, 860, 200], [320, 650, 200]]) {
        test('Personalize layout at ' + width + ' × ' + height + ' and ' + zoom + '% text', async t => {
            const {page, editor, stack, writes, dialog, find, loaded, open, trigger, preview} = await start(t, width);
            const initial = await stack();
            const name = height + '-' + zoom;
            await page.setViewportSize({width, height});
            await page.evaluate(scale => document.documentElement.style.fontSize = scale + '%', zoom);
            if (zoom === 200) await page.emulateMedia({forcedColors: 'active'});
            const visible = control => control.evaluate(el => {
                const box = el.getBoundingClientRect();
                return el.contains(document.elementFromPoint(box.x + box.width / 2, box.y + box.height / 2));
            });
            await capture(page, 'canvas-' + name);
            assert.ok(await visible(trigger('stage')), 'the entry point is visible on the page');
            await open();
            await capture(page, 'opening-' + name);
            await fits(dialog);
            for (const [size, pixels] of [['1200', 1200], ['768', 768], ['390', 390]]) {
                await dialog.locator('[data-sample-size="' + size + '"]').press('Enter');
                assert.equal(await preview.locator('html').evaluate(el => el.clientWidth), pixels);
            }
            await dialog.locator('[data-sample-size=fit]').press('Enter');
            await find('next').press('Enter');
            const first = dialog.getByLabel('Heading', {exact: true});
            assert.ok(await focused(first) && await visible(first));
            await find('next').press('Enter');
            assert.ok(await focused(dialog.getByLabel('Subheading', {exact: true})));
            await find('priority').press('Enter');
            const price = dialog.getByLabel('Package 1 · Price', {exact: true});
            assert.ok(await focused(price));
            await capture(page, 'priority-' + name);
            assert.ok(await visible(price), 'priority field is visible above the action bar');
            await price.fill('$182');
            await loaded();
            await capture(page, 'price-' + name);
            await fits(dialog);
            await find('review').press('Enter');
            assert.ok(await focused(find('edits').getByRole('heading', {name: 'Review edits'})));
            await page.keyboard.press('Tab');
            const checkbox = find('items').getByRole('checkbox');
            assert.ok(await focused(checkbox));
            assert.ok(await visible(checkbox), 'Edit selection is reachable at ' + name);
            await fits(dialog);
            await capture(page, 'changes-' + name);
            await page.keyboard.press('Escape');
            assert.ok(await focused(find('review')));
            await page.keyboard.press('Escape');
            await find('discard').waitFor();
            await capture(page, 'discard-' + name);
            assert.ok(await focused(find('continue')));
            await fits(dialog);
            await page.keyboard.press('Escape');
            assert.equal(await price.inputValue(), '$182');
            assert.ok(await focused(price));
            await find('close').press('Enter');
            await find('leave').press('Enter');
            assert.ok(await focused(trigger('stage')));
            assert.deepEqual(await stack(), initial);
            assert.deepEqual(writes(), []);
            assert.ok(await editor.evaluate(el => el.scrollWidth <= el.clientWidth + 1));
        });
    }

    for (const width of [568, 320]) {
        test('Personalize keeps the entire active field usable in a short viewport at ' + width, async t => {
            const {page, stack, writes, dialog, find, loaded, open} = await start(t, 390);
            const initial = await stack();
            await open();
            await page.setViewportSize({width, height: 320});
            await find('next').press('Enter');
            await find('next').press('Enter');
            const field = dialog.getByLabel('Subheading', {exact: true});
            const reachable = control => control.evaluate(el => {
                const r = el.getBoundingClientRect();
                return el === document.activeElement && r.height >= 40 && [r.top + 3, r.bottom - 3].every(y =>
                    el.contains(document.elementFromPoint(r.left + r.width / 2, y)));
            });
            assert.ok(await reachable(field), 'the active textarea fits above the footer');
            await page.keyboard.press('Control+a');
            await page.keyboard.type('Stay a little longer.');
            await loaded();
            await fits(dialog);
            await capture(page, 'short-edit');
            assert.ok(await reachable(field), 'showing Review edits must not cover the last line');
            await find('review').press('Enter');
            await page.keyboard.press('Tab');
            const include = find('items').getByRole('checkbox');
            assert.ok(await focused(include));
            await capture(page, 'short-check');
            await page.keyboard.press('Escape');
            await page.keyboard.press('Escape');
            assert.ok(await reachable(find('continue')), 'keep editing remains reachable');
            await page.keyboard.press('Escape');
            assert.ok(await reachable(field));
            assert.equal(await field.inputValue(), 'Stay a little longer.');
            await find('close').press('Enter');
            await find('leave').press('Enter');
            assert.deepEqual(await stack(), initial);
            assert.deepEqual(writes(), []);
        });
    }

    test('Personalize recognizes the authored library and one-page examples without treating arbitrary site text as a match', async t => {
        const {page, writes} = await start(t);
        const report = await page.evaluate(async () => {
            const {sampleIndex, sampleChanges} = await import('/assets/builder-canvas-sample-text.js?v=1');
            const {textFields} = await import('/assets/builder-canvas-find-text.js?v=2');
            const json = name => JSON.parse(document.querySelector(name).textContent);
            const designs = json('[data-starter-samples]');
            const catalog = json('[data-builder-authored-catalog]').map(({name, content}) =>
                ({title: name, type: content.type, content}));
            const samples = sampleIndex(catalog, designs);
            const bad = [];
            let count = 0;
            for (const blocks of [catalog.map(entry => entry.content), ...designs.map(design => design.blocks)]) {
                const fields = samples.matches(blocks);
                const expected = textFields(blocks).filter(item => !item.description && !item.draft);
                const ids = new Set(fields.map(field => field.id));
                for (const field of expected) {
                    if (!ids.has(field.index + '/' + field.path.join('/'))) {
                        bad.push([blocks[field.index].style?.layout, field.label]);
                    }
                }
                count += fields.length;
                if (ids.size !== expected.length || ids.size !== fields.length) bad.push('duplicate or extra path');
            }
            const pricing = designs.flatMap(item => item.blocks).find(block => block.plans?.length >= 2);
            const reordered = structuredClone(pricing);
            reordered.plans.reverse();
            reordered.heading = pricing.plans[0].price;
            reordered.plans[0].heading = 'A rate written only by this customer';
            const blocks = [
                {...pricing, draft_only: true}, {...pricing, style: {}},
                {...pricing, style: {layout: 'unrelated-layout'}}, reordered, structuredClone(reordered),
            ];
            const match = samples.matches(blocks);
            const price = match.find(item => item.price);
            const next = sampleChanges(blocks, match, new Map([[price.id, '  $178  ']]));
            const changed = JSON.parse(JSON.stringify(blocks));
            changed[3].plans[0].price = '$178';
            return {
                designs: designs.length, catalog: catalog.length, count, bad: bad.slice(0, 6),
                extra: match.filter(field => field.index < 3 || field.label === 'Heading'
                    || field.label === 'Package 1 · Name').map(f => f.id),
                price: price.id, editedOne: JSON.stringify(changed) === next.value,
            };
        });
        t.diagnostic(JSON.stringify(report));
        assert.ok(report.catalog >= 1000 && report.designs >= 13);
        assert.deepEqual(report.bad, []);
        assert.deepEqual(report.extra, []);
        assert.equal(report.price, '3/plans/0/price');
        assert.ok(report.editedOne);
        assert.deepEqual(writes(), []);
    });

    test('Personalize a block added from the keyboard picker alongside a different starter design', async t => {
        const {page, editor, ready, stack, writes, dialog, find, preview, loaded, open} = await start(t, 390);
        const initial = await stack();
        await editor.locator('[data-canvas-add]').press('Enter');
        const search = editor.locator('.visual-library').getByRole('searchbox', {name: 'Search blocks'});
        await search.fill('Studio project spotlight');
        await search.press('ArrowDown');
        await page.keyboard.press('Enter');
        await ready();
        const inserted = await stack();
        assert.equal(inserted[1].style.layout, 'hero-invitation-running-start');
        assert.deepEqual([inserted[0], ...inserted.slice(2)], initial);
        await open();
        assert.equal(await find('block').inputValue(), '1');
        assert.equal(await find('origin').textContent(), 'Studio project spotlight');
        const title = 'Artists in residence at the lodge';
        await dialog.getByLabel('Heading', {exact: true}).fill(title);
        await loaded();
        await preview.getByRole('heading', {name: title}).waitFor();
        await find('apply').press('Enter');
        await ready();
        inserted[1].heading = title;
        assert.deepEqual(await stack(), inserted);
        assert.deepEqual(writes(), []);
    });

    test('Personalize checks can be finished without a draft change and never follow a different page version', async t => {
        const {page, editor, ready, stack, writes, trigger, dialog, find, loaded, open, publish, review} = await start(t);
        const initial = await stack();
        await open();
        const heading = dialog.getByLabel('Heading', {exact: true});
        const keep = dialog.getByRole('button', {name: 'Keep · Heading', exact: true});
        await keep.press('Space');
        assert.equal(await dialog.getByRole('button', {name: 'Kept · Heading'}).getAttribute('aria-pressed'), 'true');
        await find('next').press('Enter');
        assert.ok(await focused(dialog.getByLabel('Subheading', {exact: true})));
        await heading.fill('Forest view');
        await dialog.getByRole('button', {name: 'Restore · Heading'}).press('Enter');
        await loaded();
        assert.equal(await heading.inputValue(), initial[0].heading);
        assert.equal(await keep.getAttribute('aria-pressed'), 'false');
        for (let i = 0; i < initial.length; i++) {
            assert.equal(await find('block').inputValue(), String(i));
            await find('keep-block').press('Enter');
        }
        assert.ok(await find('next').isDisabled());
        assert.ok(await find('priority').isHidden());
        assert.equal(await find('apply').innerText(), 'Done');
        await find('apply').press('Enter');
        await dialog.waitFor({state: 'detached'});
        assert.ok(await trigger('stage').isHidden());
        assert.ok(await editor.locator('[data-canvas-undo]').isDisabled());
        assert.deepEqual(await stack(), initial);
        await publish();
        assert.match(await trigger('release').textContent(), /Checked in this editor/);
        await review.locator('[data-sample-title]').waitFor();
        await review.locator('[data-release-setup]').press('Enter');
        await editor.locator('[data-page-field=title]').fill('Walks from Fern Lodge');
        await open('setup');
        assert.ok(await find('next').isDisabled());
        await page.keyboard.press('Escape');
        assert.ok(await focused(trigger('setup')));
        await editor.locator('[data-page-back]').press('Enter');
        await publish();
        assert.ok(await review.locator('[data-sample-title]').isHidden());
        await open('release');
        await heading.fill('Morning in the woods');
        await loaded();
        await find('apply').press('Enter');
        await review.locator('[data-release-close]:visible').waitFor();
        await ready();
        assert.ok(await review.evaluate(el => el.matches(':modal')));
        assert.equal((await stack())[0].heading, 'Morning in the woods');
        await review.locator('[data-release-close]').press('Enter');
        await editor.locator('[data-canvas-undo]').press('Enter');
        await ready();
        assert.deepEqual(await stack(), initial);
        await open();
        assert.match(await find('count').innerText(), /^0 of/);
        assert.deepEqual(writes(), []);
    });

    test('Personalize lets owners revise selections across blocks and recheck invalid proposals without losing other edits', async t => {
        const {page, stack, writes, open, dialog, find, loaded, preview} = await start(t, 390);
        const initial = await stack();
        await open();
        const heading = dialog.getByLabel('Heading', {exact: true});
        await heading.fill('  Winter at Pine Hill  ');
        await find('priority').press('Enter');
        const price = dialog.getByLabel('Package 1 · Price', {exact: true});
        await price.fill('  ');
        await find('review').press('Enter');
        const items = find('items');
        const first = items.getByRole('checkbox', {name: 'Include Block 1 · Heading'});
        const second = items.getByRole('checkbox', {name: 'Include Block 2 · Package 1 · Price'});
        assert.equal(await items.locator('dd').nth(1).innerText(), 'Winter at Pine Hill');
        assert.match(await items.innerText(), /Empty field/);
        assert.ok(await find('apply').isDisabled());
        await second.uncheck();
        await loaded();
        await preview.getByRole('heading', {name: 'Winter at Pine Hill'}).waitFor();
        assert.ok(await find('apply').isEnabled());
        await first.uncheck();
        await loaded();
        assert.ok(await find('apply').isDisabled());
        assert.match(await find('note').innerText(), /Select an edit/);
        await page.keyboard.press('Escape');
        assert.equal(await heading.inputValue(), initial[0].heading);
        await find('review').press('Enter');
        assert.equal(await first.isChecked(), false);
        await first.check();
        await loaded();
        await dialog.locator('[data-sample-mode=before]').press('Enter');
        await loaded();
        assert.ok(await find('apply').isDisabled());
        await second.check();
        assert.ok(await find('apply').isDisabled());
        await items.getByRole('button', {name: /Edit Block 2/}).press('Enter');
        assert.ok(await focused(price));
        assert.equal(await price.inputValue(), '  ');
        await price.fill('$175');
        await loaded();
        assert.equal(await find('apply').innerText(), 'Apply 2 edits');
        await find('review').press('Enter');
        await second.uncheck();
        await first.uncheck();
        await page.keyboard.press('Escape');
        await page.keyboard.press('Escape');
        assert.ok(await focused(find('continue')));
        await find('leave').press('Enter');
        assert.deepEqual(await stack(), initial);
        assert.deepEqual(writes(), []);
    });

    test('Personalize keeps excluded copy as plain text and drops it when the field is rewritten', async t => {
        const {stack, writes, dialog, find, loaded, open, preview, ready} = await start(t, 768);
        const initial = await stack();
        await open();
        const markup = '<b>private sample</b>';
        const heading = dialog.getByLabel('Heading', {exact: true});
        await heading.fill(markup);
        await loaded();
        await find('review').press('Enter');
        assert.equal(await find('items').locator('dd').last().textContent(), markup);
        assert.equal(await find('items').locator('b').count(), 0);
        await find('items').getByRole('checkbox').uncheck();
        await loaded();
        assert.equal(await preview.getByText(markup).count(), 0);
        await find('review').press('Enter');
        assert.equal(await heading.inputValue(), initial[0].heading);
        await heading.fill('A quiet break by the lake');
        await loaded();
        await find('review').press('Enter');
        assert.doesNotMatch(await find('items').innerText(), /private sample/);
        assert.ok(await find('items').getByRole('checkbox').isChecked());
        await find('apply').press('Enter');
        await ready();
        initial[0].heading = 'A quiet break by the lake';
        assert.deepEqual(await stack(), initial);
        assert.deepEqual(writes(), []);
    });

    test('Personalize flags empty and over-budget text and returns to the issue without losing other edits', async t => {
        const {page, stack, writes, dialog, find, loaded, open} = await start(t, 320);
        await page.setViewportSize({width: 320, height: 568});
        const initial = await stack();
        await open();
        const title = 'A private porch by the forest';
        await dialog.getByLabel('Heading', {exact: true}).fill(title);
        await find('priority').press('Enter');
        const price = dialog.getByLabel('Package 1 · Price', {exact: true});
        await price.fill('  ');
        assert.equal(await price.getAttribute('aria-invalid'), 'true');
        assert.ok(await find('apply').isDisabled());
        assert.match(await find('count').innerText(), /^1 of/);
        assert.equal(await dialog.locator('iframe').count(), 0);
        await price.fill('茶'.repeat(41));
        assert.match(await dialog.locator('.sample-field [role=alert]:visible').innerText(), /more space/);
        await capture(page, 'invalid');
        await fits(dialog);
        await find('next-block').press('Enter');
        await find('problem').press('Enter');
        assert.ok(await focused(price));
        await price.fill('$176');
        await loaded();
        await find('prev-block').press('Enter');
        assert.equal(await dialog.getByLabel('Heading', {exact: true}).inputValue(), title);
        assert.ok(await focused(find('block')));
        await page.keyboard.press('Control+s');
        // Simulate focus loss while a modal control is being replaced.
        await find('block').evaluate(el => el.blur());
        await page.keyboard.press('Meta+s');
        await find('block').focus();
        assert.ok(await find('apply').isEnabled());
        assert.deepEqual(await stack(), initial);
        assert.deepEqual(writes(), []);
    });

    test('Personalize requires the right package and a current page even after a retry or a silent revision change', async t => {
        const {page, editor, ready, stack, writes, requests, dialog, find, loaded, open, preview} = await start(t);
        await editor.locator('[data-canvas-save]').press('Enter');
        await page.waitForURL(/\/builder\/pages\/\d+#design-\d+$/);
        await ready();
        const initial = await stack();
        await open();
        const original = requests.filter(r => r.path === base + '/canvas').at(-1).result.bytes;
        await find('priority').press('Enter');
        const price = dialog.getByLabel('Package 1 · Price', {exact: true});
        const once = handler => page.route('**/builder/canvas', handler, {times: 1});
        // The requested price already appears on the next card. A page-wide
        // substring match would accept this old response as the new proposal.
        await once(route => route.fulfill({contentType: 'application/json', body: original}));
        await price.fill('$195');
        await find('retry').waitFor();
        assert.match(await dialog.locator('.sample-unavailable').innerText(), /did not match/);
        assert.ok(await find('apply').isDisabled());
        assert.equal(await dialog.locator('iframe').count(), 0);
        await once(route => route.fulfill({json: {html: '<main><form></form></main>'}}));
        await find('retry').press('Enter');
        await dialog.getByText(/could not be verified/).waitFor();
        await once(route => route.fulfill({status: 403, json: {}}));
        await find('retry').press('Enter');
        await dialog.getByText(/Check your session/).waitFor();
        assert.equal(await price.inputValue(), '$195');
        assert.ok(await find('apply').isDisabled());
        await find('retry').press('Enter');
        await loaded();
        await preview.locator('.builder-price-card[data-canvas-entry="0"]').getByText('$195', {exact: true}).waitFor();
        assert.equal(await preview.getByText('$195', {exact: true}).count(), 2);
        await dialog.getByLabel('Package 2 · Price', {exact: true}).focus();
        assert.equal(await preview.locator('main').evaluate(main => {
            const highlight = main.ownerDocument.defaultView.CSS.highlights.get('sample');
            const [range] = highlight;
            return range.startContainer.parentElement.closest('[data-canvas-entry]').dataset.canvasEntry;
        }), '1', 'the second identical rate is highlighted on its own card');
        await preview.getByRole('heading', {name: initial[0].heading}).click();
        assert.equal(await find('block').inputValue(), '0');
        const form = page.locator('#builder-editor-form');
        await form.evaluate(el => el.setAttribute('aria-busy', 'true'));
        assert.ok(await find('apply').isDisabled());
        assert.match(await find('note').innerText(), /finish saving/);
        await form.evaluate(el => el.removeAttribute('aria-busy'));
        assert.ok(await find('apply').isEnabled());
        await page.locator('[name=access_revision]').evaluate(el => { el.value = '900001'; });
        await find('apply').press('Enter');
        assert.match(await find('note').innerText(), /page changed/);
        assert.ok(await find('apply').isDisabled());
        assert.deepEqual(await stack(), initial);
        assert.equal(writes().length, 1, 'only the initial Create page was submitted');
    });

    test('Personalize supersedes a slow preview and leaves a switched or paused draft alone', async t => {
        const {page, stack, writes, dialog, find, loaded, open, preview} = await start(t);
        const initial = await stack();
        await open();
        const heading = dialog.getByLabel('Heading', {exact: true});
        const held = Promise.withResolvers();
        const pending = Promise.withResolvers();
        await page.route('**/builder/canvas', async route => {
            pending.resolve();
            await held.promise;
            await route.fulfill({status: 503, body: '{}'});
        }, {times: 1});
        try {
            await heading.fill('Interrupted');
            await pending.promise;
            assert.ok(await find('apply').isDisabled());
            assert.ok(await dialog.locator('iframe:visible').evaluate(el => el.inert));
            await heading.fill('Back by the lake');
            await loaded();
            await preview.getByRole('heading', {name: 'Back by the lake'}).waitFor();
        } finally {
            held.resolve();
            await page.unrouteAll({behavior: 'wait'});
        }
        assert.ok(await find('apply').isEnabled());
        assert.ok(await find('retry').isHidden());
        await page.locator('#builder-editor-form').evaluate(el => { el.dataset.draftPaused = 'true'; });
        assert.ok(await find('apply').isDisabled());
        await page.locator('#builder-editor-form').evaluate(el => { delete el.dataset.draftPaused; });
        const changed = structuredClone(initial);
        changed[0].heading = 'Another session';
        await page.locator('[data-stack-input]').evaluate((el, value) => { el.value = JSON.stringify(value); }, changed);
        await find('apply').press('Enter');
        assert.match(await find('note').innerText(), /page changed/);
        assert.deepEqual(await stack(), changed);
        assert.deepEqual(writes(), []);
    });

    test('Personalize never sends typed confirmation markup to the preview document as HTML', async t => {
        const {page, stack, writes, find, dialog, preview, open, loaded} = await start(t);
        const initial = await stack();
        await open();
        await find('block').selectOption('4');
        const message = dialog.getByLabel('After-submit message', {exact: true});
        const text = 'We’ll send the map. <a href="/edited">Look for the trail.</a>';
        await message.fill(text);
        await loaded();
        await preview.getByText(text, {exact: true}).waitFor();
        assert.equal(await preview.locator('a,script,form').count(), 0);
        assert.equal(await dialog.locator('iframe:visible').getAttribute('sandbox'), 'allow-same-origin');
        await dialog.locator('[data-sample-mode=before]').press('Enter');
        await loaded();
        await preview.getByText(initial[4].success_message, {exact: true}).waitFor();
        await dialog.locator('[data-sample-mode=after]').press('Enter');
        await loaded();
        await preview.getByText(text, {exact: true}).waitFor();
        await dialog.getByLabel('Heading', {exact: true}).focus();
        assert.equal(await find('receipt').count(), 0);
        await preview.getByRole('heading', {name: initial[4].heading}).waitFor();
        await page.keyboard.press('Escape');
        await find('leave').press('Enter');
        assert.deepEqual(await stack(), initial);
        assert.deepEqual(writes(), []);
    });

    test('Personalize keeps member drafts out of all three review entry points', async t => {
        const {page, editor, ready, trigger, publish, review, stack, writes} = await start(t);
        await editor.locator('[data-canvas-save]').press('Enter');
        await page.waitForURL(/\/builder\/pages\/\d+#design-\d+$/);
        await ready();
        const initial = await stack();
        await editor.locator('[data-canvas-done]').click();
        await page.locator('[name=access_visibility]').selectOption('members');
        await page.locator('[data-builder-content-link]').click();
        await ready();
        assert.ok(await trigger('stage').isHidden());
        await editor.locator('[data-canvas-setup]').press('Enter');
        assert.ok(await trigger('setup').isHidden());
        await publish();
        assert.ok(await trigger('release').isHidden());
        assert.ok(await review.locator('[data-sample-title]').isHidden());
        assert.deepEqual(await stack(), initial);
        assert.equal(writes().length, 1);
    });

    test('Personalize renders proposed edits to every matching field in the real library and starter designs', {timeout: 120000}, async t => {
        const {page, writes} = await start(t);
        const report = await page.evaluate(async () => {
            const {sampleIndex, sampleChanges} = await import('/assets/builder-canvas-sample-text.js?v=1');
            const {samplePreview} = await import('/assets/builder-canvas-sample-preview.js?v=photo-contact-checked-20261231');
            const {createRenderer} = await import('/assets/builder-canvas-preview.js?v=photo-contact-checked-20261231');
            const json = name => JSON.parse(document.querySelector(name).textContent);
            const designs = json('[data-starter-samples]');
            const catalog = json('[data-builder-authored-catalog]').map(({name, content}) =>
                ({title: name, type: content.type, content}));
            const samples = sampleIndex(catalog, designs);
            const render = createRenderer(document.querySelector('#builder-editor-form'), document.querySelector('[data-stack-input]'));
            const editor = document.querySelector('dialog.visual-editor');
            // Keep each request within the page limit and use at most one form per page.
            const groups = [];
            const ordinary = catalog.filter(entry => entry.type !== 'form');
            for (let i = 0; i < ordinary.length; i += 16) {
                groups.push(ordinary.slice(i, i + 16).map(entry => entry.content));
            }
            catalog.filter(entry => entry.type === 'form').forEach(({content}, i) => (groups[i] ??= []).push(content));
            groups.push(...designs.map(design => design.blocks));

            let count = 0;
            for (const blocks of groups) {
                const fields = samples.matches(blocks);
                const edits = new Map(fields.map((field, i) => [field.id, field.price ? '$' + (104 + i) : 'Proof' + i + 'x']));
                const proposed = sampleChanges(blocks, fields, edits);
                if (proposed.issue) throw new Error(proposed.issue);
                const panel = editor.querySelector('[data-sample-dialog]').content.firstElementChild.cloneNode(true);
                const controller = new AbortController();
                editor.append(panel);
                panel.showModal();
                const done = Promise.withResolvers();
                try {
                    const review = samplePreview({
                        panel, render, fields, edits, signal: controller.signal, shortcuts() {}, pick() {},
                        update() { done.resolve(); },
                    });
                    review.show(proposed.value);
                    await done.promise;
                    if (review.issue || review.verified !== proposed.value) {
                        throw new Error('Could not preview ' + blocks.map(b => b.style.layout).join(', ') + ' — ' + review.issue);
                    }
                    count += edits.size;
                } finally {
                    controller.abort();
                    panel.close();
                    panel.remove();
                }
            }
            return {blocks: catalog.length, designs: designs.length, requests: groups.length, edits: count};
        });
        t.diagnostic(JSON.stringify(report));
        assert.ok(report.blocks >= 1000 && report.designs >= 13);
        assert.deepEqual(writes(), []);
    });

    test('Personalize follows a renamed page into a checked release and preserves an explicit search title', async t => {
        const {page, editor, ready, review, publish, writes} = await start(t);
        const title = editor.locator('[data-page-field=title]');
        const search = editor.locator('[data-page-field=seo_title]');
        const hint = review.locator('[data-sample-title]');
        await editor.locator('[data-canvas-setup]').press('Enter');
        assert.equal(await search.inputValue(), '');
        await title.fill('Rooms at Fern Lodge');
        assert.equal(await search.getAttribute('placeholder'), 'Rooms at Fern Lodge');
        await editor.locator('[data-canvas-save]').press('Enter');
        await page.waitForURL(/\/builder\/pages\/\d+#design-\d+$/);
        await ready();
        const savedPath = new URL(page.url()).pathname;
        assert.equal(await page.locator('#builder-page-seo-title').inputValue(), 'Rooms at Fern Lodge');
        await publish();
        assert.ok(await hint.isHidden());
        await review.locator('[data-release-close]').press('Enter');
        await page.goto(origin + savedPath + '/preview');
        assert.match(await page.title(), /Rooms at Fern Lodge/);
        await page.goto(origin + base + '/releases');
        await page.getByRole('checkbox', {name: 'I approve selecting this reviewed release.'}).check();
        await page.getByRole('button', {name: 'Publish checked release'}).press('Enter');
        await page.getByRole('status').waitFor();
        await page.goto(publicOrigin + '/');
        assert.match(await page.title(), /Rooms at Fern Lodge/);

        // A previously saved design can retain the starter name as a separate
        // search title. Offer a shortcut, and keep the owner's final choice.
        await page.goto(origin + savedPath + '#design');
        await ready();
        await editor.locator('[data-canvas-setup]').press('Enter');
        await editor.locator('.visual-page-search summary').press('Enter');
        await search.fill('Rooms and rates');
        await editor.locator('[data-page-back]').press('Enter');
        await publish();
        assert.match(await hint.innerText(), /starter search title/);
        await review.locator('[data-release-setup]').press('Enter');
        assert.ok(await focused(search));
        await search.fill('Forest breaks in North County');
        await title.fill('Stay with us');
        await publish();
        assert.ok(await hint.isHidden());
        await review.locator('[data-release-close]').press('Enter');
        await editor.locator('[data-canvas-save]').press('Enter');
        await page.waitForFunction(() => document.getElementById('builder-editor-form').getAttribute('aria-busy') !== 'true');
        assert.equal(writes().filter(item => item.path === savedPath).length, 1);
        await page.goto(origin + savedPath + '/preview');
        assert.match(await page.title(), /Forest breaks in North County/);
        await page.goto(publicOrigin + '/');
        assert.match(await page.title(), /Rooms at Fern Lodge/);
    });

    async function checkAccommodation(page) {
        const arrival = page.locator('main [data-layout="section-content-guesthouse-stay-overview-room-window"]');
        const arrivals = page.locator('main .builder-faq-entries');
        const first = arrivals.locator('details').first();
        const question = first.locator('summary');
        for (const [width, scale] of [[320, 200], [390, 100], [768, 100], [1200, 100]]) {
            await page.setViewportSize({width, height: 900});
            await page.evaluate(n => { document.documentElement.style.fontSize = n + '%'; }, scale);
            const placement = await arrival.evaluate(root => {
                const bounds = selector => root.querySelector(selector).getBoundingClientRect();
                const image = bounds('.hero-image');
                const heading = bounds('h2');
                const before = bounds('.builder-reading-before');
                const after = bounds('.builder-reading-after');
                return {
                    side: image.right <= heading.left && image.right <= before.left && image.right <= after.left,
                    stack: image.top >= heading.bottom - 1 && before.top >= image.bottom - 1,
                    ordered: before.top >= heading.bottom - 1 && after.top >= before.bottom - 1,
                };
            });
            assert.ok(placement.ordered);
            assert.ok(width >= 768 ? placement.side : placement.stack, JSON.stringify({width, placement}));
            await question.press('Space');
            await first.locator('.content-copy').waitFor();
            assert.ok(await question.evaluate(el => el.matches(':focus') && el.getBoundingClientRect().height >= 44));
            assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
            await question.press('Enter');
            await first.locator('.content-copy').waitFor({state: 'hidden'});
        }
        const links = page.locator('main a[href="#contact"]');
        assert.deepEqual(await links.allTextContents(), ['Check your dates', 'Ask about the garden', 'Ask about the suite']);
        assert.equal(await page.locator('#contact form').count(), 1);
        for (const link of await links.all()) {
            await link.press('Enter');
            await page.waitForURL(url => url.hash === '#contact');
            assert.equal(await page.locator('#contact input:checked').count(), 0);
        }
        const photos = await page.locator('main img').evaluateAll(async images => {
            await Promise.all(images.map(image => image.decode()));
            return images.map(image => image.getAttribute('src'));
        });
        assert.equal(new Set(photos).size, 2);
        for (const path of photos) assert.match(path, /^\/media\/[a-f0-9]{64}\.webp$/);
        await page.setViewportSize({width: 768, height: 900});
        await page.evaluate(() => { document.documentElement.style.fontSize = ''; });
    }

    for (const [key, width, question, initial, updated] of [
        ['residency', 320, 'What kind of work are you planning?', 'Writing', 'Poetry and prose'],
        ['rooms', 768, 'Room preference', 'The canopy suite', 'The oak suite'],
        ['office-hours', 1280, 'Where would you like feedback?', 'The long middle', 'Middle chapters'],
    ]) {
        test('Personalize carries a starter preference to the owner inbox for ' + key, async t => {
            const {page, editor, ready, stack, writes, dialog, find, loaded, open} = await start(t, width, key);
            const original = await stack();
            const contact = original.findIndex(block => block.type === 'form');
            assert.equal(original[contact].choice.required, false);
            await open();
            await find('block').selectOption(String(contact));
            const label = name => dialog.getByLabel(name, {exact: true});
            assert.equal(await label('Choice question').inputValue(), question);
            assert.equal(await label('Answer 2').inputValue(), initial);
            await label('Answer 2').fill(updated);
            await loaded();
            await find('apply').press('Enter');
            await dialog.waitFor({state: 'detached'});
            await ready();
            assert.equal((await stack())[contact].choice.options[1], updated);
            assert.deepEqual(writes(), []);
            await editor.locator('[data-canvas-save]').press('Enter');
            await page.waitForURL(/\/builder\/pages\/\d+#design-\d+$/);
            await ready();
            assert.equal((await stack())[contact].choice.options[1], updated);
            await page.goto(origin + base + '/releases');
            await page.getByRole('checkbox', {name: 'I approve selecting this reviewed release.'}).check();
            await page.getByRole('button', {name: 'Publish checked release'}).press('Enter');
            assert.match(await page.getByRole('status').innerText(), /Checked release selected/);
            await page.goto(publicOrigin + '/');
            if (key === 'rooms') await checkAccommodation(page);
            const live = page.locator('#contact');
            const option = live.getByRole('radio', {name: updated, exact: true});
            await option.waitFor();
            assert.equal(await live.getByRole('radio', {name: initial, exact: true}).count(), 0);
            for (const scale of [200, 100]) {
                const fits = await page.evaluate(n => {
                    document.documentElement.style.fontSize = n === 100 ? '' : n + '%';
                    return document.documentElement.scrollWidth <= innerWidth &&
                        [...document.querySelectorAll('#contact fieldset, #contact label')].every(el =>
                            el.scrollWidth <= el.clientWidth + 1 && el.scrollHeight <= el.clientHeight + 1);
                }, scale);
                assert.ok(fits, key + ' form at ' + scale + '%');
            }
            await live.locator('[name=name]').fill('Rae Archer');
            await live.locator('[name=email]').fill('rae@example.test');
            await option.press('Space');
            assert.ok(await option.isChecked());
            await live.locator('[name=message]').fill('Is Friday available?');
            await live.locator('button').press('Enter');
            await page.waitForURL(/forms\/submit/);
            await page.getByText(original[contact].success_message, {exact: true}).waitFor();
            await page.goto(origin + '/services/10/forms?q=' + encodeURIComponent(updated));
            const message = page.getByRole('link', {name: /Rae Archer.*Read message/});
            assert.equal(await message.count(), 1);
            await message.press('Enter');
            assert.equal(await page.locator('.message-choice dt').innerText(), question);
            assert.equal(await page.locator('.message-choice dd').innerText(), updated);
            assert.equal(await page.locator('.message-body').textContent(), 'Is Friday available?');
        });
    }
}
