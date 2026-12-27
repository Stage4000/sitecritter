import assert from 'node:assert/strict';
import {randomBytes} from 'node:crypto';

const source = [
    {type: 'content', heading: 'Travel by train', body: 'Free shuttle from Alder station.', anchor: 'section-travel'},
    {type: 'cta', heading: 'Ready for a weekend away?', button: {label: 'Plan a visit', url: '/contact'}},
    {type: 'form', heading: 'Send a question', enabled: true, submit_label: 'Ask us'},
    {type: 'hero', heading: 'Welcome to the forest', image_url: '/assets/builder-demos/stay-hero.webp', image_alt: 'Our cabin'},
];
const names = ['Guest arrival', 'Weekend invitation', 'Guest enquiry', 'Cabin banner'];
const csrf = 'authoring-release-token';

export function registerSavedSectionCases({test, start, origin, publicOrigin, base, home, article, story}) {
    const path = base + '/pages/1';
    const sections = base + '/sections';

    // Use the capture review's own pins. A fixture-only block would miss
    // revision, media, hash and scope checks on real library entries.
    async function capture(call, index, name) {
        const path = sections + '/capture';
        const review = await call({path, query: {page: '2', position: String(index)}});
        assert.equal(review.status, 200);
        const form = {_csrf: csrf, name, confirm: '1'};
        for (const field of ['source_page', 'source_revision', 'source_hash', 'position', 'operation_key']) {
            form[field] = review.body.match(new RegExp('name="' + field + '" value="([^"]+)"'))?.[1];
            assert.ok(form[field], field);
        }
        const receipt = await call({method: 'POST', path, form});
        assert.equal(receipt.status, 303, receipt.body.slice(0, 200));
    }

    async function saveSource(call, blocks) {
        const path = base + '/pages/2';
        const before = await call({path});
        const saved = await call({method: 'POST', path, form: {
            _csrf: csrf, title: 'Contact', slug: '/contact', is_homepage: '0',
            access_revision: String(before.pages.find(p => Number(p.id) === 2).current_revision_id),
            content_mode: 'blocks', block_stack_json: JSON.stringify(blocks),
        }});
        assert.equal(saved.status, 302);
    }

    async function prepare(call, blocks = source) {
        await saveSource(call, blocks);
        for (const [index, name] of names.entries()) await capture(call, index, name);
    }

    async function change(call, id, action, name = '') {
        const response = await call({method: 'POST', path: sections + '/' + id, form: {
            _csrf: csrf, operation_key: randomBytes(32).toString('hex'), revision: '1', action, name, confirm: '1',
        }});
        assert.equal(response.status, 303);
        return response;
    }

    function library({panel}) {
        const root = panel.locator('.selection-saved');
        const list = root.locator('[data-saved-list]');
        const search = root.getByRole('searchbox');
        const card = id => list.locator('[data-saved-id="' + id + '"]');
        const choose = async id => {
            await card(id).press('Enter');
            await list.locator('[data-saved-id="' + id + '"][aria-pressed=true][aria-busy=false]').waitFor();
        };
        return {root, list, search, card, choose};
    }

    test('Saved sections mix with starters and page copies through keyboard preview, undo and a checked release', async t => {
        const reads = [];
        const historyRead = [base + '/pages/2/history', 200];
        const ui = await start(t, {
            blocks: [home], prepare, writes: [historyRead, historyRead, [path, 200], [base + '/releases', 200]],
            serve: call => async input => {
                const result = await call(input);
                if (input.path === sections) reads.push({query: input.query, result});
                return result;
            },
        });
        const {editor, call, page, stack, open, panel, rows, pick, view, frame, loaded, apply} = ui;
        const {search, list, card, choose} = library(ui);
        const before = await call({path});
        const canvas = editor.frameLocator('[data-canvas-preview] iframe:visible');
        await canvas.locator('h1').click();
        await canvas.locator('[data-canvas-text]').fill('Unsaved weekend plans');
        await canvas.locator('[data-canvas-text]').press('Enter');
        const draft = await stack();
        assert.equal(draft[0].heading, 'Unsaved weekend plans');
        await open();
        await pick(article);
        assert.equal(reads.length, 0);
        await view('saved');
        await card(1).waitFor();
        assert.equal(reads.length, 1);
        assert.doesNotMatch(reads[0].result.body, /Free shuttle|stay-hero\.webp|Plan a visit|"block":/);
        assert.match(reads[0].result.headers['Cache-Control'], /private, no-store/);
        assert.equal(await list.locator('img,iframe,script,form').count(), 0);
        await search.fill('Travel by train');
        await search.press('ArrowDown');
        await page.waitForFunction(() => document.activeElement?.dataset.savedId === '1');
        await page.keyboard.press('Space');
        await list.locator('[aria-pressed=true][aria-busy=false]').waitFor();
        await search.fill('invitation');
        await choose(2);
        await search.press('Control+Enter');
        assert.ok(await rows.last().evaluate(n => n === document.activeElement));
        await page.keyboard.press('Alt+ArrowUp');
        await view('pages');
        await panel.locator('[data-source-list] button').filter({hasText: source[3].heading}).press('Enter');
        await view('saved');
        assert.equal(await search.inputValue(), 'invitation');
        await card(2).waitFor();
        assert.equal(await card(2).getAttribute('aria-pressed'), 'true');
        assert.deepEqual(await rows.locator('strong').allTextContents(), [article, names[1], names[0], source[3].heading]);
        await view('preview');
        await loaded();
        assert.equal(await frame.locator('[data-selection-target]').count(), 4);
        assert.match(await frame.locator('main').innerText(), /Unsaved weekend plans/);
        assert.match(await frame.locator('main').innerText(), /Free shuttle from Alder station/);
        assert.equal(await frame.locator('script,form,a[href]').count(), 0);
        assert.deepEqual(await stack(), draft);
        await apply();
        assert.deepEqual(reads.filter(r => r.query.picks).map(r => r.query.picks), ['1:1', '2:1', '2:1,1:1']);
        const next = await stack();
        assert.equal(next[1].style.layout, story);
        assert.deepEqual(next.slice(2).map(block => block.heading), [source[1].heading, source[0].heading, source[3].heading]);
        assert.equal(next[3].anchor, 'section-travel');
        assert.equal((await call({path})).audits, before.audits);
        assert.doesNotMatch(await page.evaluate(() => JSON.stringify([localStorage, sessionStorage])), /Guest arrival|Free shuttle|Weekend invitation/);
        await editor.locator('[data-canvas-undo]').press('Enter');
        assert.deepEqual(await stack(), draft);
        await editor.locator('[data-canvas-redo]').press('Enter');
        assert.deepEqual(await stack(), next);
        await editor.locator('[data-canvas-publish]').press('Enter');
        await editor.locator('[data-release-action]').press('Enter');
        await editor.locator('[data-release-state][data-confirmed]').waitFor();
        await editor.locator('[data-release-review]').press('Enter');
        await page.waitForURL(origin + base + '/releases');
        const approval = page.getByRole('checkbox', {name: 'I approve selecting this reviewed release.'});
        assert.ok(!await approval.isChecked());
        assert.equal((await call({path: base})).selectedId, null);
        await approval.check();
        await page.getByRole('button', {name: 'Publish checked release'}).click();
        await page.getByRole('status').waitFor();
        await page.goto(publicOrigin + '/');
        const output = page.locator('main [data-builder-block]');
        assert.equal(await output.count(), next.length);
        assert.equal(await output.nth(1).getAttribute('data-layout'), story);
        assert.match(await output.nth(2).innerText(), /Ready for a weekend away/);
        assert.equal(new URL(await output.nth(2).locator('a').getAttribute('href'), origin).pathname.replace(/\/$/, ''), '/contact');
        assert.match(await output.nth(3).innerText(), /Free shuttle from Alder station/);
        assert.doesNotMatch(await page.locator('body').innerText(), /Guest arrival|Weekend invitation/);
        assert.equal(await page.locator('[data-selection-target],.selection-saved').count(), 0);
        const originalSource = before.pages.find(p => Number(p.id) === 2);
        const publishedSource = (await call({path})).pages.find(p => Number(p.id) === 2);
        assert.equal(publishedSource.current_revision_id, originalSource.current_revision_id);
        assert.equal(publishedSource.published_content_json, originalSource.current_content_json);
    });

    test('Saved sections retain choices across paging, literal search and responsive views', async t => {
        const ui = await start(t, {blocks: [home], prepare, width: 320});
        const {page, open, view, stack, call, panel, rows, apply} = ui;
        for (let i = 0; i < 23; i++) await capture(call, i % 2, i === 22 ? '100%_quiet <img>' : 'Site guide ' + i);
        const {root, search, card, choose, list} = library(ui);
        await open();
        await view('saved');
        await card(27).waitFor();
        assert.equal(await list.locator('button').count(), 25);
        await choose(27);
        await root.locator('[data-saved-older]').press('Enter');
        await card(1).waitFor();
        assert.equal(await list.locator('button').count(), 2);
        assert.ok(await card(2).evaluate(el => document.activeElement === el));
        await choose(2);
        await root.locator('[data-saved-newer]').press('Enter');
        await card(27).waitFor();
        assert.equal(await card(27).getAttribute('aria-pressed'), 'true');
        await search.fill('%_');
        await search.press('Enter');
        await card(27).waitFor();
        assert.equal(await list.locator('button').count(), 1);
        assert.equal(await list.locator('img').count(), 0);
        await search.fill('does not exist');
        await root.getByText(/No matches/).waitFor();
        await root.locator('[data-saved-clear]').press('Space');
        await card(27).waitFor();
        for (const [width, height, zoom] of [[320,568,1], [390,844,1], [667,375,2], [320,568,2],
            [768,900,1], [1200,850,1], [1440,900,1]]) {
            await page.setViewportSize({width, height});
            await page.evaluate(z => { document.documentElement.style.fontSize = 100 * z + '%'; }, zoom);
            const overflow = await panel.evaluate(el => [el, ...el.querySelectorAll(
                '.selection-bar,.selection-views,.selection-saved,.selection-saved header,.saved-page,.saved-grid,.saved-grid button,.selection-panel,.selection-item'
            )].filter(node => node.clientWidth && node.scrollWidth > node.clientWidth + 1)
                .map(node => [node.className, node.scrollWidth, node.clientWidth]));
            assert.deepEqual(overflow, [], [width,height,zoom].join(' '));
        }
        assert.equal(await rows.count(), 2);
        await page.setViewportSize({width: 320, height: 568});
        await view('order');
        await apply();
        assert.equal((await stack()).length, 3);
    });

    test('Saved sections recover from a changed name and a removed entry without partial edits', async t => {
        const ui = await start(t, {blocks: [home], prepare});
        const {open, view, call, stack, panel, rows, pick, apply} = ui;
        const {card, choose, root} = library(ui);
        const original = await stack();
        await open();
        await pick(article);
        await view('saved');
        await choose(1);
        await choose(2);
        const add = panel.locator('[data-selection-add]');
        const warning = panel.locator('[data-selection-help][data-issue]');
        await change(call, 2, 'rename', 'New invitation');
        await add.press('Enter');
        await warning.waitFor();
        assert.match(await warning.innerText(), /changed or was removed/);
        assert.equal(await rows.count(), 3);
        assert.deepEqual(await stack(), original);
        await root.locator('[data-saved-refresh]').click();
        await card(2).getByText('Changed · remove old copy').waitFor();
        await card(2).press('Space');
        await choose(2);
        const after = await change(call, 1, 'delete');
        await add.press('Enter');
        await warning.waitFor();
        assert.match(await warning.innerText(), /changed or was removed/);
        assert.deepEqual(await stack(), original);
        assert.equal((await call({path})).audits, after.audits);
        await panel.getByRole('button', {name: 'Remove · Guest arrival'}).press('Enter');
        await apply();
        const next = await stack();
        assert.equal(next.length, 3);
        assert.equal(next[1].style.layout, story);
        assert.equal(next[2].heading, source[1].heading);
    });

    test('Saved sections open from a single search, return focus and retain the independent single-insert flow', async t => {
        const ui = await start(t, {blocks: [home], prepare});
        const {page, editor, stack, tray, button, panel, view, rows} = ui;
        const {search, card, list, choose} = library(ui);
        const draft = await stack();
        await editor.locator('[data-canvas-add]').press('Enter');
        await button('My sections').press('Enter');
        const initial = tray.locator('[data-section-search]');
        await initial.fill('invitation');
        await initial.press('Enter');
        const shortcut = button('Select multiple sections');
        await shortcut.press('Enter');
        await card(2).waitFor();
        assert.equal(await list.locator('button').count(), 1);
        assert.equal(await search.inputValue(), 'invitation');
        assert.ok(await search.evaluate(el => document.activeElement === el));
        await choose(2);
        await view('browse');
        await tray.locator('[data-insert]').first().press('Enter');
        assert.equal(await rows.count(), 2);
        await page.keyboard.press('Escape');
        await panel.locator('[data-selection-leave]').press('Enter');
        await panel.waitFor({state: 'detached'});
        assert.ok(await shortcut.evaluate(el => document.activeElement === el));
        assert.equal(await initial.inputValue(), 'invitation');
        await tray.locator('[data-section-results] button').filter({hasText: names[1]}).waitFor();
        assert.equal(await tray.locator('[data-section-results] button').count(), 1);
        assert.deepEqual(await stack(), draft);
    });

    test('Saved sections explain empty libraries, honor draft visibility and make no member-page reads', async t => {
        let reads = 0;
        const ui = await start(t, {blocks: [home], serve: call => input => {
            if (input.path === sections) reads++;
            return call(input);
        }});
        const {page, editor, ready, panel, open, view, stack} = ui;
        const {root, list} = library(ui);
        await open();
        await view('saved');
        await root.locator('[data-saved-empty]').waitFor();
        for (const [name, target] of [['Manage library', sections], ['Save a section', sections + '/capture']]) {
            const link = root.getByRole('link', {name: name + ' in another tab'});
            assert.equal(await link.getAttribute('href'), target);
            assert.equal(await link.getAttribute('rel'), 'noopener noreferrer');
        }
        await page.keyboard.press('Escape');
        await panel.waitFor({state: 'detached'});
        await page.keyboard.press('Escape');
        await editor.locator('[data-canvas-done]').press('Enter');
        await page.locator('[name=access_visibility]').selectOption('members');
        await page.locator('[data-builder-content-link]').click();
        await ready();
        const draft = await stack();
        await open();
        await view('saved');
        await root.getByText(/Choose a public draft/).waitFor();
        assert.equal(await list.locator('button').count(), 0);
        assert.equal(reads, 1);
        assert.deepEqual(await stack(), draft);
    });

    test('Saved sections respect shared capacity, forms and link names already in use', async t => {
        const blocks = [home, ...Array.from({length: 27}, (_, i) => ({type: 'content', heading: 'Entry ' + i, body: 'Notes.'}))];
        blocks[1].anchor = 'section-travel';
        const ui = await start(t, {blocks, prepare});
        const {open, button, items, stack, view, panel, apply} = ui;
        const {card, choose} = library(ui);
        await open();
        await button('Forms').press('Enter');
        await items.first().press('Enter');
        await view('saved');
        await card(3).waitFor();
        assert.ok(await card(3).isDisabled());
        assert.match(await card(3).innerText(), /already selected/);
        await choose(1);
        assert.ok(await card(2).isDisabled());
        assert.match(await card(2).innerText(), /30 spaces/);
        assert.equal(await panel.locator('[data-selection-limit]').innerText(), '2 of 2 selected');
        await apply();
        const result = await stack();
        assert.equal(result.length, 30);
        assert.equal(result.filter(b => b.type === 'form').length, 1);
        assert.deepEqual(result.filter(b => b.anchor).map(b => b.heading), ['Entry 0']);
    });

    test('Saved sections refuse revoked access, cancel held checks and reject mismatched or late reads', async t => {
        let intercept = '';
        const started = Promise.withResolvers();
        const release = Promise.withResolvers();
        const ui = await start(t, {blocks: [home], prepare, serve: call => async input => {
            const result = await call(input);
            if (input.path !== sections || !input.query.picks || result.status !== 200) return result;
            const data = JSON.parse(result.body);
            if (intercept === 'scope') data.picker = '2:1:10:20';
            if (intercept === 'changed') data.sections[0].block.body = 'Stale block body';
            if (intercept === 'hold') {
                started.resolve();
                await release.promise;
            }
            return {...result, bytes: Buffer.from(JSON.stringify(data))};
        }});
        const {page, open, stack, view, panel, rows, call, apply} = ui;
        const {choose, card, root} = library(ui);
        const original = await stack();
        const add = panel.locator('[data-selection-add]');
        const issue = panel.locator('[data-selection-help][data-issue]');
        await open();
        await view('saved');
        intercept = 'scope';
        await card(1).press('Enter');
        await root.getByText(/Check your session/).waitFor();
        assert.equal(await rows.count(), 0);
        intercept = '';
        await root.locator('[data-saved-retry]').press('Enter');
        await choose(1);
        try {
            intercept = 'hold';
            await add.press('Enter');
            await started.promise;
            await page.keyboard.press('Escape');
            assert.ok(await add.isEnabled());
        } finally {
            release.resolve();
        }
        intercept = 'changed';
        await add.press('Enter');
        await issue.waitFor();
        assert.match(await issue.textContent(), /changed or was removed/);
        intercept = '';
        for (const change of [{actor: 3}, {actor: 2}, {actor: 1, control: 'hold'}]) {
            await call({path: base, ...change});
            await add.press('Enter');
            await issue.waitFor();
            assert.equal(await rows.count(), 1);
            assert.deepEqual(await stack(), original);
        }
        await call({path: base, actor: 1, control: 'unhold'});
        await apply();
        assert.equal((await stack())[1].body, source[0].body);
    });

    async function linkSource(call) {
        await prepare(call, [...source,
            {type: 'cta', heading: 'Contact the team', button: {label: 'Ask about dates', url: '#contact'}},
            {type: 'cta', heading: 'Our shuttle', button: {label: 'Train details', url: '#section-travel'}},
        ]);
        await capture(call, 4, 'Booking button');
        await capture(call, 5, 'Travel button');
    }

    test('Saved sections use a local form or section when present and otherwise keep a checked path to the original', async t => {
        const ui = await start(t, {blocks: [home], prepare: linkSource});
        const {open, view, panel, stack, rows, apply} = ui;
        const {choose, card} = library(ui);
        const help = panel.locator('[data-selection-help]');
        await open();
        await view('saved');
        await choose(5);
        assert.match(await help.innerText(), /\/contact\/#contact/);
        await choose(3);
        assert.doesNotMatch(await help.innerText(), /\/contact/);
        await choose(6);
        assert.match(await help.innerText(), /\/contact\/#section-travel/);
        await choose(1);
        assert.doesNotMatch(await help.innerText(), /\/contact/);
        await card(3).press('Enter');
        assert.equal(await rows.count(), 3);
        await apply();
        const after = await stack();
        assert.equal(after[1].button.url, '/contact/#contact');
        assert.equal(after[2].button.url, '#section-travel');
        assert.equal(after[3].anchor, 'section-travel');
    });

    test('Saved sections recheck the source destination and flag an unavailable form before adding', async t => {
        const ui = await start(t, {blocks: [home], prepare: linkSource});
        const {open, view, panel, call, stack, apply} = ui;
        const {choose, card} = library(ui);
        const original = await stack();
        await open();
        await view('saved');
        await choose(5);
        await saveSource(call, [source[0]]);
        await panel.locator('[data-selection-add]').press('Enter');
        await panel.locator('[data-selection-help][data-issue]').waitFor();
        assert.deepEqual(await stack(), original);
        await card(5).press('Enter');
        await choose(5);
        assert.match(await panel.locator('[data-selection-help]').innerText(), /needs #contact/);
        await choose(3);
        await apply();
        const after = await stack();
        assert.equal(after[1].button.url, '#contact');
        assert.equal(after[2].type, 'form');
    });
}
