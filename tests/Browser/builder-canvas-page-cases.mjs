import assert from 'node:assert/strict';
import {registerCanvasFindCases} from './builder-canvas-find-cases.mjs';

export function registerCanvasPageCases({test, fixture, mount, origin, publicOrigin, base}) {
    registerCanvasFindCases({test, fixture, mount, origin, publicOrigin, base});

    async function session(t, {path = '2', hold, keepPages = false} = {}) {
        const first = path.startsWith('create');
        const call = fixture(t);
        if (first && !keepPages) await call({path: base, control: 'empty_pages'});
        const serve = async input => {
            const result = await call(input);
            if (input.method === 'POST' && input.path === base + '/pages/2' && result.status === 200) await hold;
            return result;
        };
        const {context, requests, unexpected} = await mount(t, serve, {width: first ? 320 : 1440, js: true, dark: first});
        const page = await context.newPage();
        page.setDefaultTimeout(9000);
        const errors = [];
        page.on('pageerror', error => errors.push(error.message));
        t.after(() => {
            assert.deepEqual(errors, []);
            assert.deepEqual(unexpected, []);
        });
        const dialog = page.locator('dialog.visual-editor');
        const panel = dialog.locator('[data-visual-page]');
        const field = name => panel.locator('[data-page-field="' + name + '"]');
        const ready = () => dialog.locator('[data-canvas-preview][aria-busy=false] iframe:visible').waitFor();
        const state = value => dialog.locator('[data-canvas-save-state][data-state="' + value + '"]').waitFor({state: 'attached'});
        const open = () => dialog.locator('[data-canvas-setup]').press('Enter');
        const writes = () => requests.filter(r => r.method === 'POST' && r.path !== base + '/canvas').map(r => r.result.status);
        const previews = () => requests.filter(r => r.path === base + '/canvas').length;
        await page.goto(origin + base + '/pages/' + path + '#design');
        if (path === 'create') {
            await dialog.locator('.visual-blank').waitFor();
            assert.ok(await panel.isVisible());
            assert.ok(await dialog.locator('[data-canvas-add]').evaluate(el => el.matches(':focus')));
        } else {
            await ready();
            await open();
        }
        return {page, dialog, panel, field, ready, state, open, writes, previews};
    }

    test('Canvas page settings edit the same draft, update the canvas and reconcile saved metadata', async t => {
        const {page, dialog, panel, field, ready, state, open, writes, previews} = await session(t);
        const title = field('title');
        const slug = field('slug');
        assert.ok(await title.evaluate(el => el.matches(':focus')));
        assert.equal(await slug.inputValue(), '/contact');
        assert.ok(await field('is_homepage').isDisabled());
        assert.equal(await panel.locator('[name]').count(), 0);
        assert.ok(await dialog.locator('#visual-section').isHidden());
        await state('clean');
        await slug.fill('/Visit The Studio');
        await field('hide_from_navigation').press('Space');
        await panel.getByText('Search listing', {exact: true}).press('Enter');
        assert.ok(await field('seo_title').isVisible());
        assert.equal(await panel.locator('[data-website-tools][open]').count(), 0);
        await field('seo_title').fill('');
        await field('seo_description').fill('See our studio hours and directions.');
        assert.equal(await panel.locator('[data-page-result-title]').innerText(), 'Contact');
        assert.equal(await panel.locator('[data-page-result-description]').innerText(), 'See our studio hours and directions.');
        await field('exclude_from_search').press('Space');
        assert.ok(await panel.locator('.visual-page-result').isHidden());
        await state('dirty');
        assert.equal(previews(), 1);
        assert.ok(await page.locator('#builder-page-hide-navigation').isChecked());
        assert.ok(await page.locator('#builder-page-exclude-search').isChecked());
        await title.fill('  Plan a visit  ');
        await title.press('Enter');
        await field('accent_color').fill('#803355');
        await ready();
        assert.equal(await dialog.locator('[data-canvas-page]').textContent(), 'Plan a visit');
        assert.equal(await dialog.frameLocator('[data-canvas-preview] iframe:visible').locator('html')
            .evaluate(el => getComputedStyle(el).getPropertyValue('--accent').trim()), '#803355');
        assert.deepEqual(writes(), []);
        await title.press('Control+s');
        await state('saved');
        assert.equal(await title.inputValue(), 'Plan a visit');
        assert.equal(await slug.inputValue(), '/visit-the-studio');
        assert.equal(await field('seo_title').inputValue(), 'Plan a visit');
        assert.equal(await panel.locator('[data-page-result-path]').textContent(), '/visit-the-studio');
        await panel.locator('[data-page-back]').press('Enter');
        await dialog.locator('#visual-section:focus').waitFor();
        await open();
        assert.ok(!await field('hide_from_navigation').isChecked());
        await field('hide_from_navigation').press('Space');
        await field('exclude_from_search').press('Space');
        await panel.locator('[data-page-advanced]').press('Enter');
        await page.locator('#builder-page-title:focus').waitFor();
        assert.equal(await page.locator('#page-accent').inputValue(), '#803355');
        const flags = await page.locator('#builder-editor-form').evaluate(form => {
            const draft = new FormData(form);
            return [draft.getAll('hide_from_navigation'), draft.getAll('exclude_from_search')];
        });
        assert.deepEqual(flags, [['0'], ['0']]);
        assert.deepEqual(writes(), [200]);
    });

    test('Canvas page settings return to Add block on an empty page without requesting a preview', async t => {
        const {page, dialog, panel, field, open, previews, writes} = await session(t, {path: 'create'});
        await page.setViewportSize({width: 320, height: 568});
        await page.evaluate(() => document.documentElement.style.fontSize = '200%');
        const title = field('title');
        await title.fill('Workshop');
        await title.press('Escape');
        await dialog.locator('[data-canvas-setup]:focus').waitFor();
        await open();
        assert.equal(await title.inputValue(), 'Workshop');
        const box = await title.boundingBox();
        assert.ok(box.x >= 0 && box.y >= 0 && box.x + box.width <= 320 && box.y + box.height <= 568);
        await panel.locator('[data-page-back]').press('Enter');
        await dialog.locator('[data-canvas-add]:focus').waitFor();
        assert.equal(previews(), 0);
        assert.deepEqual(writes(), []);
    });

    test('Canvas page settings keep the focused field in view on short phones and after a rejected save', async t => {
        const {page, dialog, field, state, open, writes} = await session(t);
        const visibleFocus = name => page.waitForFunction(key => {
            const field = document.activeElement;
            if (field?.dataset.pageField !== key) return false;
            const panel = field.closest('[data-visual-page]').getBoundingClientRect();
            const box = field.getBoundingClientRect();
            return box.top >= Math.max(0, panel.top) - 1 && box.bottom <= Math.min(innerHeight, panel.bottom) + 1;
        }, name);

        // In landscape the editor itself can scroll as well as its inspector.
        await dialog.locator('[data-page-back]').press('Enter');
        await page.setViewportSize({width: 568, height: 320});
        await open();
        await visibleFocus('title');

        await page.setViewportSize({width: 320, height: 568});
        const slug = field('slug');
        for (const size of ['100%', '200%']) {
            await dialog.locator('[data-page-back]').press('Enter');
            await page.evaluate(font => document.documentElement.style.fontSize = font, size);
            await open();
            await slug.fill('/');
            await visibleFocus('slug');
            await slug.press('Control+s');
            await state('error');
            assert.equal(await slug.getAttribute('aria-invalid'), 'true');
            await visibleFocus('slug');
            await slug.fill('/visit');
            await state('dirty');
        }
        await slug.press('Control+s');
        await state('saved');
        await visibleFocus('slug');
        assert.equal(await slug.inputValue(), '/visit');
        assert.deepEqual(writes(), [422, 422, 200]);
    });

    test('Canvas page settings catches missing new-page details without leaving the selected block', async t => {
        const {page, dialog, field, ready, writes} = await session(t, {path: 'create?design=studio', keepPages: true});
        const save = dialog.locator('[data-canvas-save]');
        await field('title').fill('');
        await field('slug').fill('');
        await dialog.locator('[data-page-back]').press('Enter');
        await dialog.locator('#visual-section').selectOption('1');
        await save.press('Enter');
        await dialog.locator('[data-page-field=title]:focus:invalid').waitFor();
        await field('title').fill('The pottery studio');
        await save.press('Enter');
        await dialog.locator('[data-page-field=slug]:focus:invalid').waitFor();
        assert.deepEqual(writes(), []);
        await field('slug').fill('/pottery');
        await save.press('Enter');
        await page.waitForURL(/\/pages\/\d+#design-2$/);
        await ready();
        assert.equal(await dialog.locator('#visual-section').inputValue(), '1');
        assert.equal(await dialog.locator('[data-canvas-page]').textContent(), 'The pottery studio');
        assert.deepEqual(writes(), [302]);
    });

    test('Canvas page settings preserve the first homepage and its search preferences through checked release', async t => {
        const {page, dialog, panel, field, ready, open, writes} = await session(t, {path: 'create?design=studio'});
        const home = field('is_homepage');
        const menu = field('hide_from_navigation');
        const slug = field('slug');
        assert.ok(await home.isChecked());
        assert.ok(await menu.isChecked() && await menu.isDisabled());
        assert.equal(await slug.inputValue(), '/');
        await home.press('Space');
        await slug.fill('/our-studio');
        await home.press('Space');
        assert.equal(await slug.inputValue(), '/');
        await home.press('Space');
        assert.equal(await slug.inputValue(), '/our-studio');
        await home.press('Space');
        await panel.getByText('Search listing', {exact: true}).press('Enter');
        assert.ok(await field('seo_title').isVisible());
        assert.equal(await panel.locator('[data-website-tools][open]').count(), 0);
        for (const [width, height, font] of [[320, 568, 200], [768, 900, 100], [1200, 800, 200]]) {
            await page.setViewportSize({width, height});
            await page.evaluate(value => document.documentElement.style.fontSize = value + '%', font);
            assert.ok(await panel.evaluate(el => el.scrollWidth <= el.clientWidth + 1 && el.clientHeight > 0));
            assert.ok(await dialog.evaluate(el => el.scrollWidth <= el.clientWidth + 1));
            await field('seo_title').press('Tab');
            assert.ok(await field('seo_description').evaluate(el => {
                const view = el.closest('[data-visual-page]').getBoundingClientRect();
                const box = el.getBoundingClientRect();
                return el.matches(':focus') && box.top >= view.top - 1 && box.bottom <= view.bottom + 1;
            }));
        }
        await field('seo_title').fill('Studio visits');
        await field('seo_description').fill('A guided tour of our workshop.');
        assert.equal(await panel.locator('[data-page-result-title]').innerText(), 'Studio visits');
        await field('exclude_from_search').press('Space');
        assert.deepEqual(writes(), []);
        await dialog.locator('[data-canvas-save]').press('Enter');
        await page.waitForURL(/\/builder\/pages\/\d+#design-1$/);
        await ready();
        await open();
        assert.ok(await home.isChecked() && await home.isDisabled());
        assert.ok(await field('exclude_from_search').isChecked());
        assert.deepEqual(writes(), [302]);
        await page.goto(origin + base + '/releases');
        await page.getByRole('checkbox', {name: 'I approve selecting this reviewed release.'}).check();
        await page.getByRole('button', {name: 'Publish checked release'}).click();
        await page.getByRole('status').waitFor();
        await page.goto(publicOrigin + '/');
        assert.equal(await page.title(), 'Studio visits');
        assert.equal(await page.locator('meta[name=description]').getAttribute('content'), 'A guided tour of our workshop.');
        assert.equal(await page.locator('meta[name=robots]').getAttribute('content'), 'noindex');
        assert.equal(await page.locator('[data-visual-page]').count(), 0);
    });

    test('Canvas page settings retain corrections and newer edits across error and success responses', async t => {
        let release;
        const hold = new Promise(resolve => { release = resolve; });
        t.after(() => release());
        const {page, dialog, field, state, writes} = await session(t, {hold});
        const slug = field('slug');
        await slug.fill('/');
        await slug.press('Control+s');
        await state('error');
        assert.match(await dialog.locator('[data-canvas-save-message]').textContent(), /already uses/);
        assert.equal(await slug.getAttribute('aria-invalid'), 'true');
        await slug.fill('/Visiting Hours');
        await slug.press('Control+s');
        await state('saving');
        await slug.fill('/typed-during-save');
        release();
        await state('dirty');
        assert.equal(await slug.getAttribute('aria-invalid'), null);
        assert.equal(await slug.inputValue(), '/typed-during-save');
        assert.equal(await page.locator('#builder-page-slug').inputValue(), '/typed-during-save');
        await field('title').fill('');
        await field('title').press('Control+s');
        await dialog.locator('[data-page-field=title]:focus:invalid').waitFor();
        assert.ok(await page.locator('#builder-page-title').evaluate(el => el.validity.valueMissing));
        assert.equal(await slug.inputValue(), '/typed-during-save');
        assert.deepEqual(writes(), [422, 200]);
    });
}
