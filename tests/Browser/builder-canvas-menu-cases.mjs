import assert from 'node:assert/strict';
import {siteDesignHarness} from './builder-site-design-harness.mjs';

export function registerMenuCases(options) {
    const {test, base, mount, origin, publicOrigin} = options;
    const {open, original, send} = siteDesignHarness(options, 'header');

    async function menu(t, width = 1440, titles = ['Visit', 'Workshops', 'Shop']) {
        const editor = await open(t, width, '1');
        const {call, panel, ready, launch} = editor;
        for (const [index, title] of titles.entries()) {
            const result = await call({method: 'POST', path: base + '/pages', form: {
                _csrf: original._csrf, title, slug: '/page-' + (index + 3),
                content_mode: 'blocks', block_stack_json: JSON.stringify([
                    {type: 'hero', heading: title, body: 'Open every Saturday'},
                ]),
            }});
            assert.equal(result.status, 302);
        }
        const before = await call({path: base});
        await launch();
        await panel.locator('[data-design-layout=journal]').press('Enter');
        await ready();
        await panel.locator('[data-design-tab=menu]').press('Enter');
        const row = id => panel.locator('[data-menu-id="' + id + '"]');
        const label = id => row(id).locator('input');
        const parent = id => row(id).locator('[data-menu-parent]');
        const order = () => panel.locator('[data-menu-id]').evaluateAll(rows => rows.map(row => row.dataset.menuId));
        return {...editor, before, row, label, parent, order};
    }

    test('Site submenu can undo the first edit back to Original and reopen a saved group without rewriting the draft', async t => {
        const {page, panel, frame, launch, ready, save, opener, call, before} = await open(t, 390, '1');
        const name = panel.getByRole('textbox', {name: 'Menu label for Contact'});
        const tab = panel.locator('[data-design-tab=menu]');
        const undo = panel.locator('[data-menu-undo]');
        await launch();
        await tab.press('Enter');
        await name.press('Alt+ArrowRight');
        await ready();
        assert.equal(await frame.locator('.sc-studio .sc-submenu a').textContent(), 'Contact');
        await undo.press('Enter');
        await ready();
        assert.equal(await frame.locator('.sc-header').count(), 0);
        assert.ok(await panel.locator('[data-design-save]').isDisabled());
        assert.ok(await name.evaluate(el => el === document.activeElement));
        await name.press('Alt+ArrowRight');
        await name.fill('Enquiries');
        await ready();
        await save();
        await page.keyboard.press('Escape');
        await opener.press('Enter');
        await ready();
        await tab.press('Enter');
        await name.focus();
        assert.equal(await panel.locator('.menu-child select').inputValue(), '1');
        assert.equal(await name.inputValue(), 'Enquiries');
        assert.ok(await frame.locator('.sc-submenu a').isVisible());
        assert.ok(await undo.isHidden());
        assert.ok(await panel.locator('[data-design-save]').isDisabled());
        const after = await send(call);
        assert.deepEqual(after.pages, before.pages);
        assert.equal(after.audits, before.audits + 1);
    });

    test('Site submenu keeps groups together, retains labels through undo and saves only header placement', async t => {
        const {panel, page, frame, row, label, parent, order, ready, save, before, call} = await menu(t);
        const action = panel.locator('[data-header-action]');
        await action.selectOption('5');
        await label(3).press('Alt+ArrowRight');
        await ready();
        assert.equal(await parent(3).inputValue(), '2');
        assert.ok(await label(3).evaluate(el => el === document.activeElement));
        await parent(4).selectOption('2');
        await ready();
        assert.ok(await parent(4).evaluate(el => el === document.activeElement));
        assert.equal(await panel.locator('[data-menu-nested]').innerText(), '2 nested');
        assert.ok(await parent(2).isHidden());
        assert.ok(await parent(5).isHidden());
        assert.deepEqual(await action.locator('option:disabled').evaluateAll(opts => opts.map(o => o.value)), ['2','3','4']);
        assert.equal(await parent(3).locator('option[value="5"]').count(), 0);
        await label(4).press('Alt+ArrowUp');
        await label(2).press('Alt+ArrowUp');
        await ready();
        assert.deepEqual(await order(), ['2','4','3','1','5']);
        const branches = frame.locator('nav .sc-branch');
        assert.deepEqual(await branches.locator('.sc-submenu a').allTextContents(), ['Workshops','Visit']);
        assert.ok(await branches.locator('details').evaluate(el => el.open));
        await label(4).press('Alt+ArrowLeft');
        await ready();
        assert.deepEqual(await order(), ['2','3','4','1','5']);
        assert.equal(await parent(4).inputValue(), '');
        await row(2).locator('[data-menu-ungroup]').press('Enter');
        await ready();
        assert.equal(await branches.count(), 0);
        const title = 'Custom "hours" & <b>days</b>';
        await label(3).fill(title);
        const undo = panel.locator('[data-menu-undo]');
        await undo.press('Enter');
        await undo.press('Enter');
        await ready();
        assert.deepEqual(await order(), ['2','4','3','1','5']);
        assert.equal(await label(3).inputValue(), title);
        assert.deepEqual(await branches.locator('.sc-submenu a').allTextContents(), ['Workshops',title]);
        assert.equal(await branches.locator('b, a[href]').count(), 0);
        await panel.locator('[data-design-compare]').press('Enter');
        await ready();
        assert.equal(await branches.count(), 0);
        assert.ok(await panel.locator('[data-design-save]').isDisabled());
        await panel.locator('[data-design-compare]').press('Enter');
        await ready();
        await save();
        assert.ok(await undo.isHidden());
        const response = await send(call);
        assert.deepEqual(response.pages, before.pages);
        assert.equal(response.audits, before.audits + 1);
        assert.equal(response.selectedId, null);
        const {design} = JSON.parse(response.body).snapshot;
        assert.equal(design.action, '5');
        assert.deepEqual(design.items, [
            {id: '2', label: ''}, {id: '4', label: '', parent: '2'}, {id: '3', label: title, parent: '2'},
            {id: '1', label: ''}, {id: '5', label: ''},
        ]);
        await page.keyboard.press('Escape');
        await panel.waitFor({state: 'hidden'});
    });

    test('Site submenu works without scripts on the checked visitor release with touch, keyboard and a featured button', async t => {
        const {page, panel, parent, call, ready, save, frame} = await menu(t);
        await panel.locator('[data-header-action]').selectOption('5');
        await parent(2).selectOption('1');
        await parent(4).selectOption('3');
        await ready();
        const toggle = 'nav .sc-parent summary';
        const child = 'nav .sc-submenu a';
        assert.ok(await frame.locator(child).last().isVisible());
        await frame.locator(child).last().press('Enter');
        await ready();
        assert.equal(await frame.locator('main h1').textContent(), 'Workshops');
        assert.equal(await frame.locator('header a[href]').count(), 0);
        await save();
        await panel.locator('[data-design-close]').press('Enter');
        await page.goto(origin + base + '/releases');
        await page.getByRole('checkbox', {name: 'I approve selecting this reviewed release.'}).check();
        await page.getByRole('button', {name: 'Publish checked release'}).press('Enter');
        await page.getByRole('status').waitFor();
        const {context, unexpected} = await mount(t, call, {width: 320, touch: true, js: false});
        const visitor = await context.newPage();
        visitor.setDefaultTimeout(5000);
        await visitor.goto(publicOrigin + '/');
        const menuButton = visitor.locator('nav > details > summary');
        const buttons = visitor.locator(toggle);
        const children = visitor.locator(child);
        assert.equal(await visitor.locator('nav .links a').count(), 5);
        assert.equal(await visitor.locator('nav .sc-action').textContent(), 'Shop');
        assert.equal(await buttons.last().getAttribute('aria-label'), 'Menu · Visit');
        assert.equal(await buttons.first().getAttribute('aria-controls'), await visitor.locator('nav .sc-submenu').first().getAttribute('id'));
        await menuButton.tap();
        await buttons.last().tap();
        assert.ok(await children.last().isVisible());
        await buttons.first().press('Enter');
        assert.ok(await children.first().isVisible());
        assert.ok(await children.last().isHidden());
        await menuButton.press('Space');
        assert.ok(await children.first().isHidden());
        for (const width of [1200, 1440, 768, 390, 320]) {
            await visitor.setViewportSize({width, height: 820});
            assert.equal(await menuButton.isVisible(), width <= 768);
            if (width <= 768 && !await buttons.first().isVisible()) await menuButton.press('Enter');
            assert.ok(await children.first().isVisible());
            assert.deepEqual(await visitor.locator('header,nav,.links,.sc-parent,.sc-submenu:visible').evaluateAll(nodes =>
                nodes.filter(n => n.scrollWidth > n.clientWidth + 1).map(n => n.className)), []);
            assert.ok(await buttons.first().evaluate(el => el.offsetWidth >= 44 && el.offsetHeight >= 44));
            if (width > 768) {
                const position = () => buttons.first().evaluate(el => el.getBoundingClientRect().left);
                const open = await position();
                await buttons.first().press('Enter');
                assert.ok(Math.abs(await position() - open) <= 1);
                await buttons.first().press('Space');
            }
        }
        await buttons.first().press('Space');
        assert.ok(await children.first().isHidden());
        await buttons.last().press('Enter');
        await buttons.last().press('Tab');
        assert.ok(await children.last().evaluate(el => el === document.activeElement));
        await visitor.keyboard.press('Enter');
        await visitor.waitForURL(publicOrigin + '/page-4/');
        assert.equal(await visitor.locator('nav [aria-current]').textContent(), 'Workshops');
        await menuButton.press('Enter');
        await visitor.locator('nav .sc-parent a').last().press('Enter');
        await visitor.waitForURL(publicOrigin + '/page-3/');
        assert.equal(await visitor.locator('nav [aria-current]').textContent(), 'Visit');
        assert.deepEqual(unexpected, []);
    });

    test('Site submenu jump distinguishes repeated labels, reveals the focused link and fits a narrow inspector', async t => {
        const titles = Array.from({length: 9}, (_, i) => 'Studio ' + (i + 1));
        const {page, panel, frame, row, parent, label, ready, requests} = await menu(t, 320, titles);
        const jump = panel.getByRole('combobox', {name: 'Jump to a link'});
        await label(10).fill('Studio 1');
        await ready();
        const choices = panel.locator('[data-menu-parent] option');
        assert.equal(await choices.count(), 11);
        await parent(11).focus();
        assert.equal(await choices.count(), 21);
        assert.deepEqual(await parent(11).locator('option').allTextContents().then(list => list.filter(name => name.includes('Studio 1'))),
            ['Under Studio 1 · /page-3', 'Under Studio 1 · /page-10']);
        await parent(11).selectOption('10');
        await ready();
        await label(10).fill('W'.repeat(48));
        await label(11).fill('É'.repeat(48));
        await ready();
        assert.equal(await parent(11).locator('option:checked').textContent(), 'Under ' + 'W'.repeat(48));
        await parent(11).focus();
        assert.equal(await parent(11).locator('option[value="3"]').textContent(), 'Under Studio 1');
        assert.equal(await frame.locator('.sc-header.sc-many').count(), 1);
        const reads = requests.length;
        for (const [width, height] of [[320,568], [390,844], [768,980], [1200,740], [1440,950], [568,320]]) {
            await page.setViewportSize({width, height});
            await page.emulateMedia({forcedColors: width === 768 ? 'active' : 'none'});
            await jump.selectOption('1');
            await jump.selectOption('11');
            assert.ok(await label(11).evaluate(el => el === document.activeElement));
            assert.equal(await jump.inputValue(), '');
            assert.ok(await frame.locator('nav .sc-submenu a').evaluate(el => {
                const box = el.getBoundingClientRect();
                return box.height > 0 && box.top >= 0 && box.bottom <= innerHeight + 1;
            }));
            assert.equal(await frame.locator('nav .sc-submenu a').textContent(), 'É'.repeat(48));
            assert.deepEqual(await frame.locator('header,nav,.links,.sc-parent,.sc-submenu').evaluateAll(nodes =>
                nodes.filter(n => n.scrollWidth > n.clientWidth + 1).map(n => n.className)), []);
            assert.deepEqual(await panel.locator('fieldset,.menu-overview,.header-move,[data-menu-id]').evaluateAll(nodes =>
                nodes.filter(n => n.scrollWidth > n.clientWidth + 1).map(n => n.className)), []);
            assert.ok(await row(11).locator('[data-menu-parent]').evaluate(el => el.offsetHeight >= 44));
            assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
        }
        // Crossing the desktop breakpoint can warm the separate saved-page
        // preview outside the dialog. Jumping must never fetch a new design.
        for (const {path, method} of requests.slice(reads)) {
            assert.equal(method, 'GET');
            assert.equal(path, base + '/pages/1/preview');
        }
    });

    test('Site submenu rejects invalid structure, a hidden destination and stale versions without changing the header', async t => {
        const call = options.fixture(t);
        const before = await send(call);
        const {design, version} = JSON.parse(before.body).snapshot;
        const save = (items, action = '', expected = version) => send(call, {
            ...original, operation: 'save', version: expected,
            design: JSON.stringify({...design, layout: 'studio', items, action}),
        });
        const [home, contact] = design.items;
        const group = [home, {...contact, parent: '1'}];
        for (const [items, action] of [
            [group, '1'], [group, '2'], [[home, {...contact, parent: '2'}]],
            [[home, {...contact, parent: 1}]], [[home, {...contact, parent: '1', href: '/x'}]],
            [[{...home, id: '333'}, {...contact, parent: '333'}]],
        ]) {
            const result = await save(items, action);
            assert.equal(result.status, 422);
            assert.match(result.headers['Cache-Control'], /private.*no-store/);
            assert.deepEqual(result.pages, before.pages);
            assert.equal(result.audits, before.audits);
        }
        const changed = await call({path: base + '/pages/2', method: 'POST', form: {
            _csrf: original._csrf, title: 'Contact', slug: '/contact', hide_from_navigation: '1',
            access_revision: String(before.pages.find(p => Number(p.id) === 2).current_revision_id),
            content_mode: 'blocks', block_stack_json: JSON.stringify([{type: 'hero', heading: 'Contact us', body: 'Call today'}]),
        }});
        assert.equal(changed.status, 302);
        const newer = await send(call);
        const snapshot = JSON.parse(newer.body).snapshot;
        assert.deepEqual(snapshot.design.items, [home]);
        assert.equal((await save(group)).status, 409);
        assert.equal((await save(group, '', snapshot.version)).status, 422);
        const after = await send(call);
        assert.deepEqual(JSON.parse(after.body).snapshot, snapshot);
        assert.equal(after.audits, newer.audits);
        assert.deepEqual(after.pages, newer.pages);
    });
}
