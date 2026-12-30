import assert from 'node:assert/strict';
import {siteDesignHarness} from './builder-site-design-harness.mjs';

export function registerResponsiveMenuCases(options) {
    const {test, base, mount, origin, publicOrigin} = options;
    const {open, original, send} = siteDesignHarness(options, 'header');

    async function grow(call, labels) {
        for (const [index, title] of labels.entries()) {
            const result = await call({method: 'POST', path: base + '/pages', form: {
                _csrf: original._csrf, title, slug: '/studio-' + (index + 3), content_mode: 'blocks',
                block_stack_json: JSON.stringify([{type: 'hero', heading: title, body: 'Visit the studio.'}]),
            }});
            assert.equal(result.status, 302);
        }
    }

    async function publish(t, page, call) {
        await page.goto(origin + base + '/releases');
        await page.getByRole('checkbox', {name: 'I approve selecting this reviewed release.'}).check();
        await page.getByRole('button', {name: 'Publish checked release'}).press('Enter');
        await page.getByRole('status').waitFor();
        const {context, unexpected} = await mount(t, call, {width: 320, js: false, touch: true});
        const visitor = await context.newPage();
        t.after(() => assert.deepEqual(unexpected, []));
        visitor.setDefaultTimeout(5000);
        assert.equal((await visitor.goto(publicOrigin + '/')).status(), 200);
        assert.equal(await visitor.locator('script').count(), 0);
        return visitor;
    }

    async function checkFit(visitor) {
        assert.deepEqual(await visitor.locator('header,nav,.links,nav a:visible,nav summary:visible,.sc-submenu:visible')
            .evaluateAll(nodes => nodes.filter(el => el.scrollWidth > el.clientWidth + 1 ||
                (el.matches('a,summary') && el.offsetHeight < 44)).map(el => el.outerHTML.slice(0, 100))), []);
        assert.ok(await visitor.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
    }

    for (const part of ['styles', 'footer']) test('Shared design widths fit a narrow ' + part + ' editor without altering the draft', async t => {
        const {panel, page, launch, frame, call, before} = await siteDesignHarness(options, part).open(t, 320, '1');
        await launch();
        const buttons = panel.locator('[data-design-size]');
        assert.deepEqual(await buttons.evaluateAll(nodes => nodes.map(node => node.dataset.designSize)),
            ['fit', '1200', '768', '390', '320']);
        for (const [width, size] of [[320, 100], [320, 200], [768, 200], [1440, 100]]) {
            await page.setViewportSize({width, height: 850});
            await page.evaluate(scale => document.documentElement.style.fontSize = scale + '%', size);
            for (const value of ['768', '320']) {
                const control = panel.locator('[data-design-size="' + value + '"]');
                await control.press('Enter');
                assert.equal(await control.getAttribute('aria-pressed'), 'true');
                assert.equal(await frame.locator('html').evaluate(() => innerWidth), Number(value));
                assert.equal(await panel.locator('[data-design-size][aria-pressed=true]').count(), 1);
                assert.ok(await control.evaluate(el => document.activeElement === el));
            }
            assert.deepEqual(await buttons.evaluateAll(nodes => nodes.filter(el =>
                el.offsetWidth < 44 || el.offsetHeight < 44 || el.getBoundingClientRect().right > innerWidth + 1 ||
                el.getBoundingClientRect().left < -1).map(el => el.title)), []);
            assert.ok(await panel.evaluate(el => el.scrollWidth <= el.clientWidth + 1));
        }
        assert.ok(await panel.locator('[data-design-save]').isDisabled());
        const after = await call({path: base});
        assert.deepEqual(after.pages, before.pages);
        assert.equal(after.audits, before.audits);
    });

    test('Site header switches between direct links and a keyboard menu in the draft and checked site', async t => {
        const {page, panel, launch, frame, call} = await open(t, 390, '1');
        await grow(call, ['Visit']);
        const before = await send(call);
        await launch();
        const widths = panel.getByRole('group', {name: 'Header preview size'});
        for (const [device, width] of [['Small phone', 320], ['Tablet', 768], ['Desktop', 1200], ['Phone', 390]]) {
            const button = widths.getByRole('button', {name: device, exact: true});
            await button.press('Enter');
            assert.equal(await button.getAttribute('aria-pressed'), 'true');
            assert.equal(await frame.locator('html').evaluate(() => innerWidth), width);
            assert.equal(await frame.locator('nav summary').isVisible(), width <= 768);
            assert.equal(await frame.locator('header a[href],form,script').count(), 0);
        }
        assert.ok(await panel.locator('[data-design-save]').isDisabled());
        assert.equal((await send(call)).audits, before.audits);
        await panel.locator('[data-design-close]').press('Enter');
        const visitor = await publish(t, page, call);
        const menu = visitor.locator('nav > details > summary');
        const links = visitor.locator('nav .links a');
        assert.deepEqual(await links.allTextContents(), ['Home', 'Contact', 'Visit']);
        assert.ok(await links.first().isHidden());
        await menu.press('Enter');
        await visitor.keyboard.press('Tab');
        assert.ok(await links.first().evaluate(el => el === document.activeElement));
        await visitor.setViewportSize({width: 1200, height: 820});
        assert.ok(await menu.isHidden());
        assert.ok(await links.last().isVisible());
        await visitor.setViewportSize({width: 320, height: 740});
        await menu.press('Space');
        assert.ok(await links.last().isHidden());
        await visitor.setViewportSize({width: 1200, height: 820});
        await links.last().press('Enter');
        await visitor.waitForURL(publicOrigin + '/studio-3/');
        assert.equal(await visitor.locator('nav [aria-current=page]').textContent(), 'Visit');
    });

    test('Site header keeps one highlighted action outside a closed directory and grouped pages in keyboard order', async t => {
        const {page, panel, frame, call, launch, ready, save} = await open(t, 1440, '1');
        await grow(call, ['Sessions', 'Pet portraits', 'Prints', 'Our team', 'Hours', 'Where to park', 'Reserve']);
        await launch();
        await panel.locator('[data-design-layout=island]').press('Enter');
        await panel.locator('[data-design-tone=ink]').press('Enter');
        await panel.locator('[data-design-tab=menu]').press('Enter');
        await panel.locator('[data-header-action]').selectOption('9');
        const group = panel.getByRole('combobox', {name: 'Menu position for Pet portraits'});
        await group.focus();
        await group.selectOption('3');
        await ready();
        await save();
        assert.equal(await frame.locator('nav .sc-action').textContent(), 'Reserve');
        await panel.locator('[data-design-close]').press('Enter');
        const visitor = await publish(t, page, call);
        const menu = visitor.locator('nav > details > summary');
        const primary = visitor.locator('nav .sc-action');
        assert.equal(await visitor.locator('nav .links a').count(), 9);
        assert.equal(await primary.getAttribute('href'), '/studio-9/');
        for (const width of [320, 390, 768, 1200, 1440]) {
            await visitor.setViewportSize({width, height: 780});
            for (const size of [100, 200]) {
                await visitor.evaluate(value => document.documentElement.style.fontSize = value + '%', size);
                assert.deepEqual(await visitor.locator('nav .links a:visible').allTextContents(), ['Reserve']);
                await checkFit(visitor);
                await menu.press('Space');
                const child = visitor.locator('.sc-submenu a');
                assert.ok(await child.isHidden());
                const toggle = visitor.locator('nav .sc-parent summary');
                await toggle.press('Enter');
                assert.equal(await child.textContent(), 'Pet portraits');
                assert.ok(await child.isVisible());
                await checkFit(visitor);
                await toggle.press('Space');
                await menu.press('Enter');
            }
        }
        await menu.press('Tab');
        assert.ok(await primary.evaluate(el => el === document.activeElement));
        await visitor.keyboard.press('Enter');
        await visitor.waitForURL(publicOrigin + '/studio-9/');
        assert.equal(await primary.getAttribute('aria-current'), 'page');
    });
}
