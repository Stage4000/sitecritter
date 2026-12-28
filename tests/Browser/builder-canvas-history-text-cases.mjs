import assert from 'node:assert/strict';

export function registerHistoryTextCases({test, open, save, hero, text, form, base, endpoint, origin, publicOrigin}) {
    const earlier = {...hero, subheading: 'Plan a winter retreat'};
    const recent = {
        ...hero, heading: 'A slower weekend', subheading: 'Plan a spring retreat', body: 'Walk by the lake.',
        image_alt: 'New description', button: {label: 'See rooms', url: '/rooms'},
        style: {layout: 'split', tone: 'light', spacing: 'roomy'}, anchor: 'section-welcome',
    };

    async function setup(t, options = {}) {
        const session = await open(t, {first: [earlier, text], last: [recent, text], ...options});
        const {panel, ready, start} = session;
        const control = key => panel.locator('[data-text-' + key + ']');
        const field = name => panel.getByRole('checkbox', {name, exact: true});
        const trigger = panel.getByRole('button', {name: 'Recover text', exact: true});
        const begin = async () => {
            await start();
            await ready();
            await trigger.press('Enter');
            await ready();
        };
        const toggle = async name => {
            await field(name).press('Space');
            await ready();
        };
        return {...session, control, field, trigger, begin, toggle};
    }

    test('Recover text compares an unsaved heading with the last save and keeps every other edit through undo and save', async t => {
        const {page, editor, panel, frame, canvas, begin, ready, blocks, editorReady, saves, field, toggle, control,
            lastId, requests} = await setup(t);
        const edited = 'A title still being drafted';
        await canvas.locator('main h1').click();
        await canvas.locator('[data-canvas-text]').fill(edited);
        await canvas.locator('[data-canvas-text]').press('Enter');
        const unsaved = await blocks();
        await begin();
        assert.equal(await panel.locator('#history-version').inputValue(), lastId);
        assert.equal(await frame.locator('main h1').textContent(), edited);
        assert.equal(await control('fields').locator('input').count(), 1);
        assert.ok(await field('Heading').evaluate(node => node === document.activeElement));
        assert.ok(await control('apply').isDisabled());
        await toggle('Heading');
        assert.equal(await frame.locator('main h1').textContent(), recent.heading);
        assert.equal(await frame.locator('script, form, a[href], [contenteditable]').count(), 0);
        await panel.locator('[data-text-view=editor]').press('Enter');
        await ready();
        assert.equal(await frame.locator('main h1').textContent(), edited);
        assert.ok(await control('apply').isDisabled());
        await panel.locator('[data-text-view=proposed]').press('Enter');
        await ready();
        await field('Heading').press('Control+s');
        assert.deepEqual(await blocks(), unsaved);
        assert.equal(saves().length, 0);
        await control('apply').press('Enter');
        await panel.waitFor({state: 'detached'});
        await editorReady();
        const expected = [{...unsaved[0], heading: recent.heading}, unsaved[1]];
        assert.deepEqual(await blocks(), expected);
        assert.equal(await page.locator('[name=access_revision]').inputValue(), lastId);
        assert.equal(requests.filter(r => r.path === endpoint).length, 3);
        await editor.locator('[data-canvas-undo]').press('Enter');
        assert.deepEqual(await blocks(), unsaved);
        await editor.locator('[data-canvas-redo]').press('Enter');
        assert.deepEqual(await blocks(), expected);
        assert.equal(saves().length, 0);
        await editor.locator('[data-canvas-save]').press('Enter');
        await editor.locator('[data-canvas-save-state][data-state=saved]').waitFor({state: 'attached'});
        assert.equal(saves().length, 1);
        assert.equal(JSON.parse(saves()[0].result.body).receipt.previous_revision, lastId);
    });

    test('Recover text applies multiple fields together without moving links, photos, styles, anchors or adjacent blocks', async t => {
        const {editor, panel, frame, begin, blocks, field, toggle, saves, control, ready} = await setup(t);
        const original = await blocks();
        await begin();
        assert.equal(await field('Button').count(), 0);
        assert.equal(await field('Image description').count(), 0);
        assert.deepEqual(await control('fields').locator('label').filter({hasText: 'Subheading'}).locator('mark').allTextContents(), ['spring', 'winter']);
        await toggle('Heading');
        await toggle('Body text');
        assert.equal(await control('apply').textContent(), 'Apply 2 fields');
        await control('reset').press('Enter');
        await ready();
        assert.ok(await control('apply').isDisabled());
        assert.equal(await frame.locator('main h1').textContent(), recent.heading);
        await toggle('Heading');
        await toggle('Subheading');
        assert.equal(await frame.locator('main h1').textContent(), earlier.heading);
        await frame.getByText(earlier.subheading).waitFor();
        await frame.getByText(recent.body).waitFor();
        await control('apply').press('Enter');
        await panel.waitFor({state: 'detached'});
        assert.deepEqual(await blocks(), [{...original[0], heading: earlier.heading, subheading: earlier.subheading}, original[1]]);
        await editor.locator('[data-canvas-undo]').press('Enter');
        assert.deepEqual(await blocks(), original);
        assert.equal(saves().length, 0);
    });

    test('Recover text asks which repeated block to update and never recreates a missing FAQ item', async t => {
        const intro = {question: 'Where is check-in?', answer: 'In the lodge.'};
        const entry = {question: 'When is breakfast?', answer: 'Every morning at 8.'};
        const faq = {type: 'faq', heading: 'Your stay', entries: [intro, entry]};
        const last = [text, {...faq, entries: [{...intro, answer: 'At reception.'}]}, hero,
            {...faq, entries: [intro, {...entry, answer: 'Every morning at 9.'}]}];
        const {panel, frame, editor, begin, blocks, control, toggle, field, ready, saves} = await setup(t, {first: [faq], last});
        const original = await blocks();
        await begin();
        const select = panel.locator('#history-text-target');
        assert.equal(await select.inputValue(), '');
        assert.equal(await select.locator('option').count(), 3);
        assert.equal(await control('fields').locator('input').count(), 0);
        await select.selectOption('1');
        await ready();
        assert.equal(await field('FAQ 2 · Answer').count(), 0);
        await toggle('FAQ 1 · Answer');
        await select.selectOption('3');
        await ready();
        assert.ok(await control('apply').isDisabled());
        assert.match(await control('guide').innerText(), /by position/);
        await toggle('FAQ 2 · Answer');
        const focus = frame.locator('[data-history-chosen]');
        assert.equal(await focus.getAttribute('data-canvas-block'), '3');
        await focus.getByText(entry.answer, {exact: true}).waitFor();
        await control('apply').press('Enter');
        await panel.waitFor({state: 'detached'});
        const expected = structuredClone(original);
        expected[3].entries[1].answer = entry.answer;
        assert.deepEqual(await blocks(), expected);
        assert.equal(await editor.locator('#visual-section').evaluate(el => el.selectedIndex), 3);
        assert.equal(saves().length, 0);
    });

    test('Recover text keeps the editor intact when another tab saves before the final check', async t => {
        const {panel, begin, blocks, control, toggle, lastId, call, saves} = await setup(t);
        const original = await blocks();
        await begin();
        await toggle('Heading');
        await save(call, [text], lastId);
        await control('apply').press('Enter');
        await panel.locator('[data-history-fresh]').waitFor();
        assert.equal(await panel.locator('iframe, [data-text-fields] input, #history-text-target option').count(), 0);
        assert.ok(await control('apply').isDisabled());
        assert.ok(await panel.locator('[data-history-text]').isHidden());
        assert.ok(await panel.locator('[data-history-apply]').isDisabled());
        assert.deepEqual(await blocks(), original);
        assert.equal(saves().length, 0);
    });

    test('Recover text lets Escape cancel an in-flight recheck and returns focus without applying its late response', {timeout: 30000}, async t => {
        let seen, release;
        const entered = new Promise(resolve => { seen = resolve; });
        const gate = new Promise(resolve => { release = resolve; });
        let delay = false;
        const {panel, page, begin, blocks, control, toggle, trigger, ready, saves} = await setup(t, {
            serve: call => async input => {
                const result = await call(input);
                if (delay && input.path === endpoint && input.form.source) {
                    seen();
                    await gate;
                }
                return result;
            },
        });
        const original = await blocks();
        await begin();
        await toggle('Subheading');
        delay = true;
        await control('apply').press('Enter');
        try {
            await entered;
            await page.keyboard.press('Escape');
        } finally { release(); }
        await ready();
        assert.ok(await trigger.evaluate(node => node === document.activeElement));
        assert.equal(await control('fields').locator('input').count(), 0);
        await panel.locator('[data-history-newer]').press('Enter');
        await ready();
        assert.ok(await trigger.isHidden());
        assert.deepEqual(await blocks(), original);
        assert.equal(saves().length, 0);
    });

    test('Recover text rejects combinations that would overflow one bullet list and clears its old preview', async t => {
        const points = {type: 'features', heading: 'Getting here'};
        const first = [{...points, items: ['x'.repeat(495), 'Short']}];
        const last = [{...points, items: ['Short', ...Array(4).fill('y'.repeat(425))]}];
        const {begin, frame, toggle, blocks, control, saves} = await setup(t, {first, last});
        const original = await blocks();
        await begin();
        await toggle('Point 2 · Text');
        assert.ok(await control('apply').isEnabled());
        await toggle('Point 1 · Text');
        // Replacing the second long bullet still leaves enough room.
        assert.ok(await control('apply').isEnabled());
        await toggle('Point 2 · Text');
        assert.ok(await control('apply').isDisabled());
        assert.match(await control('status').innerText(), /2,000 characters/);
        assert.ok(!(await frame.locator('main').textContent()).includes(first[0].items[0]));
        assert.deepEqual(await blocks(), original);
        assert.equal(saves().length, 0);
    });

    test('Recover text excludes image details, questions, missing rows and incompatible button actions', async t => {
        const gallery = {type: 'gallery', heading: 'Inside', items: [hero.image_url]};
        const first = [
            {...hero, button: {label: 'Book now', url: '/old'}},
            {...gallery, photo_settings: [{caption: 'The bedroom', alt: 'Room'}]},
            {...form, choice: {label: 'How many guests?', options: ['One', 'Two'], required: false}},
        ];
        const last = [
            {...hero, image_alt: 'The lodge'},
            {...gallery, photo_settings: [{caption: 'The kitchen', alt: 'Kitchen'}]},
            {...form, choice: {label: 'Which room?', options: ['East', 'West'], required: true}},
        ];
        const {panel, start, ready, blocks, trigger, saves} = await setup(t, {first, last});
        const original = await blocks();
        await start();
        await ready();
        for (const button of await panel.locator('[data-history-list] button').all()) {
            await button.press('Enter');
            assert.ok(await trigger.isHidden());
        }
        assert.deepEqual(await blocks(), original);
        assert.equal(saves().length, 0);
    });

    test('Recover text never enables an unverified proposal after an outdated preview or unsafe rendering', {timeout: 30000}, async t => {
        let delay = false, invalid = false, seen, release;
        const waiting = new Promise(resolve => { seen = resolve; });
        const gate = new Promise(resolve => { release = resolve; });
        const {panel, begin, frame, ready, blocks, field, toggle, control, saves} = await setup(t, {
            serve: call => async input => {
                const result = await call(input);
                if (input.path !== base + '/canvas' || input.form?.view !== 'editor') return result;
                if (delay) {
                    delay = false;
                    seen();
                    await gate;
                } else if (invalid) {
                    return {...result, bytes: Buffer.from(JSON.stringify({html: '<main><form></form></main>'}))};
                }
                return result;
            },
        });
        const original = await blocks();
        await begin();
        delay = true;
        try {
            await field('Heading').press('Space');
            await waiting;
            assert.ok(await control('apply').isDisabled());
            await toggle('Heading');
        } finally { release(); }
        assert.equal(await frame.locator('main h1').textContent(), recent.heading);
        assert.ok(await control('apply').isDisabled());
        invalid = true;
        await field('Subheading').press('Space');
        await panel.locator('[data-history-retry]').waitFor();
        assert.equal(await panel.locator('iframe, [data-text-fields] input').count(), 0);
        assert.ok(await control('apply').isDisabled());
        invalid = false;
        await panel.locator('[data-history-retry]').press('Enter');
        await ready();
        assert.equal(await frame.locator('main h1').textContent(), earlier.heading);
        assert.deepEqual(await blocks(), original);
        assert.equal(saves().length, 0);
    });

    test('Recover text keeps long multilingual copy literal, reflows and leaves the original intact on Back', async t => {
        const intro = 'Find your way through the trees on the south side of the lake. '.repeat(5);
        const end = ' Bring your own lunch and water for a day on the trail.'.repeat(5);
        const old = intro + 'Café 🌲 <strong>湖</strong>' + end;
        const now = intro + 'Overlook 🎒' + end;
        const {page, panel, begin, trigger, ready, blocks, toggle, control, saves} = await setup(t, {
            width: 390, first: [{...text, body: old}], last: [{...text, body: now}],
        });
        const original = await blocks();
        await begin();
        const fields = control('fields');
        const full = fields.getByRole('button', {name: 'Show full text'});
        assert.deepEqual(await fields.locator('mark').allTextContents(), ['Overlook 🎒', 'Café 🌲 <strong>湖</strong>']);
        assert.equal(await fields.locator('bdi strong').count(), 0);
        await full.press('Enter');
        assert.deepEqual(await fields.locator('bdi').allTextContents(), [now, old]);
        await fields.getByRole('button', {name: 'Show changes only'}).press('Enter');
        assert.equal(await fields.locator('input:checked').count(), 0);
        await toggle('Body text');
        const apply = control('apply');
        for (let step = 0; step < 4; step++) {
            await page.keyboard.press('Tab');
            if (await apply.evaluate(button => document.activeElement === button)) break;
        }
        assert.ok(await apply.evaluate(button => button.matches(':focus-visible')));
        for (const [width, height, zoom] of [[1440, 900, 1], [1200, 800, 1], [768, 950, 1], [390, 844, 1],
            [320, 680, 1], [844, 390, 1], [736, 520, 2], [320, 680, 2], [320, 680, 1], [1440, 900, 1]]) {
            await page.setViewportSize({width, height});
            await page.evaluate(scale => { document.documentElement.style.fontSize = 100 * scale + '%'; }, zoom);
            // A user rotating a phone does not refocus or scroll the button into view.
            await page.waitForFunction(() => {
                const button = document.querySelector('.page-history [data-text-apply]');
                if (!button || document.activeElement !== button) return false;
                const box = button.getBoundingClientRect();
                const hit = document.elementFromPoint(box.left + box.width / 2, box.top + box.height / 2);
                return box.top >= 0 && box.bottom <= innerHeight + 1 && button.contains(hit);
            });
            assert.ok(await apply.evaluate(button => button === document.activeElement && !button.disabled));
            const fits = await panel.evaluate(el => {
                const clip = el.querySelector('[data-text-apply]').getBoundingClientRect();
                const nodes = el.querySelectorAll('aside, .history-text, .history-text *, .site-design-caption, button');
                return clip.top >= 0 && clip.bottom <= innerHeight + 1 && [el, ...nodes]
                    .every(node => !node.clientWidth || node.scrollWidth <= node.clientWidth + 1);
            });
            assert.ok(fits, width + ' at text scale ' + zoom);
        }
        await control('back').press('Enter');
        await ready();
        assert.ok(await trigger.evaluate(node => node === document.activeElement));
        assert.deepEqual(await blocks(), original);
        assert.equal(saves().length, 0);
    });

    test('Recover text publishes only the chosen words and the current design after explicit release approval', async t => {
        const button = {label: 'Check dates', url: '#contact'};
        const {page, editor, panel, call, begin, toggle, editorReady, control, saves} = await setup(t, {
            first: [earlier, form], last: [{...recent, button}, form],
        });
        await begin();
        await toggle('Heading');
        await control('apply').press('Enter');
        await panel.waitFor({state: 'detached'});
        await editorReady();
        assert.equal(saves().length, 0);
        await editor.locator('[data-canvas-publish]').press('Enter');
        await editor.locator('[data-release-action]').press('Enter');
        await editor.locator('[data-release-state][data-confirmed]').waitFor();
        assert.equal(saves().length, 1);
        await editor.locator('[data-release-review]').press('Enter');
        await page.waitForURL(origin + base + '/releases');
        assert.equal((await call({path: base})).selectedId, null);
        const approval = page.getByRole('checkbox', {name: 'I approve selecting this reviewed release.'});
        assert.ok(!await approval.isChecked());
        await approval.check();
        await page.getByRole('button', {name: 'Publish checked release'}).press('Enter');
        await page.getByRole('status').waitFor();
        await page.goto(publicOrigin + '/');
        assert.equal(await page.locator('main h1').textContent(), earlier.heading);
        await page.getByText(recent.subheading, {exact: true}).waitFor();
        await page.getByText(recent.body, {exact: true}).waitFor();
        assert.equal(await page.getByRole('link', {name: button.label}).getAttribute('href'), button.url);
        assert.equal(await page.locator('main img').getAttribute('alt'), recent.image_alt);
        assert.ok(!(await page.content()).includes(earlier.body));
        assert.equal(await page.locator('dialog.page-history, [data-history-text], [data-canvas-block]').count(), 0);
    });

    test('Recover text identifies draft-only content, keeps visibility and offers no cross-type copy', async t => {
        const privateText = {...text, heading: 'Internal schedule', draft_only: true};
        const first = [privateText, hero];
        const last = [text, {...text, draft_only: true}];
        const {panel, begin, ready, trigger, toggle, control, blocks, saves} = await setup(t, {first, last});
        const original = await blocks();
        await begin();
        const target = panel.locator('#history-text-target');
        await target.selectOption('0');
        await ready();
        assert.match(await control('guide').innerText(), /draft only/);
        await target.selectOption('1');
        await ready();
        assert.match(await target.locator('option:checked').textContent(), /Draft only/);
        await toggle('Heading');
        await control('back').press('Enter');
        await ready();
        await panel.locator('[data-history-list] button').last().press('Enter');
        assert.ok(await trigger.isHidden());
        await panel.locator('[data-history-list] button').first().press('Enter');
        await trigger.press('Enter');
        await ready();
        await target.selectOption('1');
        await ready();
        await toggle('Heading');
        await control('apply').press('Enter');
        await panel.waitFor({state: 'detached'});
        assert.deepEqual(await blocks(), [original[0], {...original[1], heading: privateText.heading}]);
        assert.equal(saves().length, 0);
    });

    test('Recover text reaches a late block on a full phone page, fills empty copy and keeps the button address', async t => {
        const other = Array.from({length: 29}, (_, i) => ({...text, heading: 'Stop ' + (i + 1)}));
        const edited = {...recent, body: '', button: {label: 'Choose dates', url: earlier.button.url}};
        const {page, panel, frame, start, ready, trigger, blocks, toggle, control, saves} = await setup(t, {
            width: 390, first: [...other, earlier], last: [...other, edited],
        });
        await page.setViewportSize({width: 390, height: 844});
        const original = await blocks();
        await start();
        await ready();
        const last = panel.locator('[data-history-list] button').last();
        await last.scrollIntoViewIfNeeded();
        await last.press('Enter');
        assert.ok(await panel.locator('[data-history-apply]').isDisabled());
        assert.ok(await trigger.evaluate(button => {
            const {top, bottom} = button.getBoundingClientRect();
            return top >= button.closest('aside').getBoundingClientRect().top && bottom <= innerHeight;
        }));
        await trigger.press('Enter');
        await ready();
        await toggle('Body text');
        await toggle('Button');
        assert.equal(await frame.locator('[data-history-chosen]').getAttribute('data-canvas-block'), '29');
        assert.ok(await control('apply').evaluate(button => button.getBoundingClientRect().bottom <= innerHeight));
        await control('apply').press('Enter');
        await panel.waitFor({state: 'detached'});
        assert.deepEqual(await blocks(), [
            ...original.slice(0, -1), {...original[29], body: earlier.body, button: earlier.button},
        ]);
        assert.equal(saves().length, 0);
    });

    test('Recover text keeps the touch selection when expanding the preview and returning to the controls', async t => {
        const {page, editorReady, panel, ready, begin, frame, blocks, saves, control} = await setup(t, {
            width: 390, touch: true,
        });
        await page.setViewportSize({width: 390, height: 844});
        const original = await blocks();
        await begin();
        await control('fields').locator('label').first().tap();
        await ready();
        const expand = panel.locator('[data-history-expand]');
        await expand.tap();
        assert.equal(await expand.getAttribute('aria-pressed'), 'true');
        assert.ok(await panel.locator('.site-design-controls').isHidden());
        await panel.locator('[data-text-view=editor]').tap();
        await ready();
        assert.equal(await frame.locator('main h1').textContent(), recent.heading);
        await panel.locator('[data-text-view=proposed]').tap();
        await ready();
        assert.equal(await frame.locator('main h1').textContent(), earlier.heading);
        await expand.tap();
        assert.ok(await panel.locator('.site-design-controls').isVisible());
        await control('apply').tap();
        await panel.waitFor({state: 'detached'});
        await editorReady();
        assert.deepEqual(await blocks(), [{...original[0], heading: earlier.heading}, original[1]]);
        assert.equal(saves().length, 0);
    });
}
