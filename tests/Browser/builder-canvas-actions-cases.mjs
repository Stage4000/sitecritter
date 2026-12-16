import assert from 'node:assert/strict';

export function registerCanvasActionCases({test, fixture, mount, origin, base}) {
    async function setup(t, {count, width = 1440} = {}) {
        const call = fixture(t);
        const path = count ? '1' : 'create?design=studio';
        if (count) {
            const home = base + '/pages/1';
            const {pages} = await call({path: home});
            const blocks = Array.from({length: count}, (_, index) => ({
                type: 'content', heading: 'Chapter ' + (index + 1), style: {spacing: 'compact'},
            }));
            const saved = await call({method: 'POST', path: home, form: {
                _csrf: 'authoring-release-token', title: 'Chapters', slug: '/', is_homepage: '1',
                access_revision: String(pages.find(page => Number(page.id) === 1).current_revision_id),
                content_mode: 'blocks', block_stack_json: JSON.stringify(blocks),
            }});
            assert.equal(saved.status, 302);
        }
        const {context, requests, unexpected} = await mount(t, call, {width, js: true, dark: width < 500});
        const page = await context.newPage();
        if (width === 320) await page.setViewportSize({width, height: 568});
        const errors = [];
        page.setDefaultTimeout(9000);
        page.on('pageerror', error => errors.push(error.message));
        t.after(() => {
            assert.deepEqual(errors, []);
            assert.deepEqual(unexpected, []);
            assert.deepEqual(requests.filter(r => r.method === 'POST' && r.path !== base + '/canvas'), []);
        });
        const editor = page.locator('dialog.visual-editor');
        const ready = () => editor.locator('[data-canvas-preview][aria-busy=false] iframe:visible').waitFor();
        const frame = editor.frameLocator('[data-canvas-preview] iframe:visible');
        const action = name => frame.locator('[data-canvas-action="' + name + '"]');
        const stack = async () => JSON.parse(await page.locator('[data-stack-input]').inputValue());
        const picker = editor.locator('#visual-section');
        await page.goto(origin + base + '/pages/' + path + '#design');
        await ready();
        return {page, editor, frame, ready, action, stack, picker};
    }

    test('Canvas block actions open Design and insert before a single section without a drag target', async t => {
        const {page, editor, frame, ready, action, stack, picker} = await setup(t, {count: 1, width: 320});
        const original = await stack();
        assert.equal(original.length, 1);
        assert.equal(await frame.locator('[data-canvas-move]').count(), 0);
        await editor.locator('[data-canvas-setup]').press('Enter');
        await action('design').click();
        await editor.locator('[data-panel=design][aria-pressed=true]:focus').waitFor();
        assert.ok(await editor.locator('[data-visual-page]').isHidden());
        assert.deepEqual(await stack(), original);

        await action('before').click();
        const search = editor.locator('[data-palette-search]');
        assert.equal(await editor.locator('[data-place=before]').getAttribute('aria-pressed'), 'true');
        await search.fill('Frequently asked questions');
        await search.press('ArrowDown');
        await page.keyboard.press('Enter');
        await ready();
        const inserted = await stack();
        assert.equal(inserted[0].type, 'faq');
        assert.deepEqual(inserted.slice(1), original);
        assert.equal(await picker.inputValue(), '0');
        assert.ok(await frame.locator('[data-canvas-toolbar]').isHidden(), 'unfinished FAQ only shows a setup guide');
        await picker.selectOption('1');
        assert.ok(await action('design').isVisible());
        assert.equal(await frame.locator('[data-canvas-move]').count(), 0, 'only one rendered section');
        await frame.locator('[data-visual-add]').click();
        assert.equal(await editor.locator('[data-place=after]').getAttribute('aria-pressed'), 'true');
        await search.fill('Brief islands');
        await search.press('ArrowDown');
        await page.keyboard.press('Enter');
        await ready();
        assert.equal((await stack())[2].style.layout, 'hero-brief-islands');
        // This hero places a photograph behind the entire section, including its padding.
        const photo = await frame.locator('[data-selected] img').boundingBox();
        const bar = await frame.locator('[data-canvas-toolbar]').boundingBox();
        assert.ok(bar.y + bar.height <= photo.y);

        // On short phones the whole inspector scrolls, including the tabs.
        await editor.locator('.studio-link-field input').click();
        await action('design').click();
        assert.ok(await editor.locator('[data-panel=design]').evaluate(tab => {
            const bounds = tab.getBoundingClientRect();
            const panel = tab.closest('.visual-inspector').getBoundingClientRect();
            return tab.matches(':focus') && bounds.top >= panel.top - 1 && bounds.bottom <= panel.bottom + 1;
        }));
    });

    test('Canvas block actions duplicate the latest inline text but respect form and drag restrictions', async t => {
        const {page, editor, frame, ready, action, stack, picker} = await setup(t);
        const original = await stack();
        await picker.selectOption(String(original.findIndex(block => block.type === 'form')));
        assert.ok(await action('duplicate').isDisabled());
        await picker.selectOption('0');
        const title = 'Built for the way you live';
        await frame.locator('[data-selected] h1').click();
        await frame.locator('[data-canvas-text]').fill(title);
        await action('duplicate').click();
        await ready();
        const updated = {...original[0], heading: title};
        assert.deepEqual(await stack(), [updated, updated, ...original.slice(1)]);
        assert.equal(await picker.inputValue(), '1');
        await editor.locator('[data-canvas-undo]').press('Enter');
        await ready();
        const expected = [updated, ...original.slice(1)];
        assert.deepEqual(await stack(), expected);
        const grip = await frame.locator('[data-canvas-move]').boundingBox();
        const copy = await action('duplicate').boundingBox();
        await page.mouse.move(grip.x + grip.width / 2, grip.y + grip.height / 2);
        await page.mouse.down();
        await page.mouse.move(copy.x + 8, copy.y + copy.height - 2);
        assert.ok(await action('duplicate').isHidden());
        await page.keyboard.press('Escape');
        await page.mouse.up();
        assert.ok(await action('duplicate').isVisible());
        assert.deepEqual(await stack(), expected);
        await editor.locator('[data-canvas-review]:visible').press('Enter');
        const review = editor.frameLocator('[data-page-review] iframe:visible');
        await review.locator('h1').waitFor();
        assert.equal(await review.locator('[data-canvas-toolbar],[data-canvas-action]').count(), 0);
    });

    test('Canvas block actions fit compact sections at desktop and phone scales and honor the block limit', async t => {
        const {page, editor, frame, action, picker} = await setup(t, {count: 30});
        assert.ok(await action('duplicate').isDisabled());
        assert.ok(await action('before').isDisabled());
        assert.ok(await frame.locator('[data-visual-add]').isHidden());
        for (const [width, height, size, font] of [[1200, 800, 'fit', 100], [768, 900, '1200', 200],
            [320, 568, 'fit', 100], [320, 568, '1200', 100]]) {
            await page.setViewportSize({width, height});
            await page.evaluate(value => document.documentElement.style.fontSize = value + '%', font);
            await editor.locator('[data-device="' + size + '"]').press('Enter');
            await picker.selectOption('0');
            await page.waitForFunction(() => {
                const iframe = document.querySelector('[data-canvas-preview] iframe');
                const view = iframe.getBoundingClientRect();
                const scale = view.width / iframe.clientWidth;
                const doc = iframe.contentDocument;
                const strip = doc.querySelector('[data-canvas-toolbar]').getBoundingClientRect();
                const heading = doc.querySelector('[data-selected] h2').getBoundingClientRect();
                return strip.left >= 0 && strip.right <= iframe.clientWidth && strip.top >= 0
                    && strip.bottom <= heading.top && [...doc.querySelectorAll('[data-canvas-action]')].every(button => {
                        const bounds = button.getBoundingClientRect();
                        return bounds.width * scale >= 32 && bounds.height * scale >= 32;
                    });
            });
        }
    });
}
