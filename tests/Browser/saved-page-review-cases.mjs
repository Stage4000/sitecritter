import {test} from 'node:test';
import assert from 'node:assert/strict';

export function registerSavedReviewCases({browser, directory, origin, fits}) {
    async function inspect(t, width = 1440) {
        const session = await directory(t, browser(), {width, theme: width <= 390 ? 'dark' : 'light'});
        const {page, dialog} = session;
        await page.goto(origin + '/dashboard');
        const recent = page.getByRole('region', {name: 'Recently updated pages'});
        await recent.scrollIntoViewIfNeeded();
        const open = recent.getByRole('button', {name: /Inspect saved page/});
        const switcher = recent.getByRole('combobox', {name: 'Choose a recent page'});
        await open.waitFor();
        await switcher.selectOption('1');
        await open.press('Enter');
        const jump = dialog.getByRole('combobox', {name: 'Jump to a section in the saved preview'});
        await jump.waitFor();
        const frame = dialog.locator('iframe');
        const controls = dialog.locator('.directory-lens');
        const stage = dialog.getByRole('region', {name: 'Scroll saved page'});
        const device = name => dialog.getByRole('button', {name, exact: true}).press('Space');
        const zoom = key => controls.locator('[data-zoom=' + key + ']');
        const guide = stage.locator('.directory-highlight');
        return {...session, open, switcher, frame, controls, stage, jump, device, zoom, guide};
    }

    test('Saved review holds the exact section across device switches, resizing and zoom on a single revision', async t => {
        const {page, dialog, previews, frame, controls, stage, jump, device, zoom, guide} = await inspect(t);
        assert.equal(await dialog.locator('h2').innerText(), 'Home · West Pier Surf');
        assert.equal(await jump.locator('option').count(), 6);
        const before = previews.slice();
        const original = await frame.elementHandle();
        await jump.focus();
        await jump.press('ArrowDown');
        await jump.press('ArrowDown');
        assert.match(await jump.locator('option:checked').textContent(), /coming with you/);
        for (const [label, pixels] of [['Phone', 390], ['Tablet', 768], ['Desktop', 1200]]) {
            await device(label);
            assert.equal(await controls.locator('[data-preview-width]').textContent(), pixels + ' px');
            assert.equal(await frame.contentFrame().locator('html').evaluate(el => el.clientWidth), pixels);
            assert.ok(await guide.isVisible());
            assert.ok(await stage.evaluate(el => Math.abs(el.scrollTop - el.querySelector('.directory-highlight').offsetTop) <= 1));
            const position = await frame.contentFrame().locator('.builder-pricing').evaluate(el => el.getBoundingClientRect().top);
            assert.ok(Math.abs(await guide.evaluate(el => el.offsetTop) - position) < 2);
        }
        await zoom('in').press('Enter');
        assert.equal(await zoom('actual').textContent(), '125%');
        await page.setViewportSize({width: 390, height: 844});
        await zoom('fit').press('Enter');
        assert.equal(await zoom('fit').getAttribute('aria-pressed'), 'true');
        assert.equal(await zoom('out').getAttribute('aria-disabled'), 'true');
        assert.equal(await jump.inputValue(), '1');
        await device('Phone');
        assert.equal(await jump.inputValue(), '1');
        await fits(page);
        assert.ok(await original.evaluate(el => el.isConnected && el.inert));
        assert.deepEqual(previews, before);
        assert.equal(await dialog.locator('footer .btn').getAttribute('href'), '/services/9/builder/pages/3#design');
    });

    test('Saved review follows manual reading inside a reflowing section and permits native keyboard scroll', async t => {
        const {page, frame, stage, jump, device, guide} = await inspect(t);
        const pricing = frame.contentFrame().locator('.builder-pricing');
        const point = () => pricing.evaluate(el => {
            const bounds = el.getBoundingClientRect();
            return bounds.top + bounds.height / 3;
        });
        await jump.selectOption('3');
        await stage.evaluate((el, y) => el.scrollTop = y, await point());
        await guide.waitFor({state: 'hidden'});
        assert.equal(await jump.inputValue(), '1');
        for (const name of ['Phone', 'Tablet', 'Desktop']) {
            await device(name);
            const top = await stage.evaluate(el => el.scrollTop);
            assert.ok(Math.abs(top - await point()) <= 3, name);
            assert.ok(await guide.isHidden());
        }
        await stage.focus();
        await stage.press('Home');
        await page.waitForFunction(() => document.querySelector('.directory-stage').scrollTop === 0);
        await device('Phone');
        assert.equal(await jump.inputValue(), '');
        assert.equal(await stage.evaluate(el => el.scrollTop), 0);
    });

    test('Saved review pans with a mouse, caps magnification and drops the prior site on close', async t => {
        const {page, dialog, open, frame, stage, controls, switcher, jump, zoom, device} = await inspect(t, 390);
        await jump.selectOption('1');
        await device('Desktop');
        await zoom('actual').click();
        assert.equal(await zoom('actual').innerText(), '100%');
        const bounds = await stage.boundingBox();
        const y = bounds.y + bounds.height / 2;
        await page.mouse.move(bounds.x + 190, y);
        await page.mouse.down();
        await page.mouse.move(bounds.x + 70, y - 60, {steps: 3});
        await page.mouse.up();
        assert.ok(await stage.evaluate(el => el.scrollLeft >= 115));
        assert.equal(await frame.getAttribute('width'), '1200');
        for (let i = 0; i < 5; i++) await zoom('in').press('Space');
        assert.equal(await zoom('actual').innerText(), '200%');
        assert.equal(await zoom('in').getAttribute('aria-disabled'), 'true');
        await zoom('out').press('Space');
        assert.equal(await zoom('actual').innerText(), '175%');
        await page.keyboard.press('Escape');
        await page.locator('.directory-dialog iframe').waitFor({state: 'detached'});
        assert.ok(await open.evaluate(el => el.matches(':focus')));
        assert.equal(await page.locator('.directory-dialog option,.directory-highlight').count(), 0);
        await switcher.selectOption('2');
        await open.press('Enter');
        await controls.waitFor();
        assert.match(await dialog.locator('h2').innerText(), /Fern & Field/);
        assert.doesNotMatch(await jump.textContent(), /coming with you/);
        assert.equal(await jump.inputValue(), '');
        assert.equal(await zoom('fit').getAttribute('aria-pressed'), 'true');
        assert.deepEqual(await stage.evaluate(el => [el.scrollTop, el.scrollLeft]), [0, 0]);
    });

    test('Saved review remembers a device chosen during loading and never shows the previous selection on failure', async t => {
        const {page, open, dialog, device, jump, zoom, frame, fixture, controls} = await inspect(t);
        await jump.selectOption('2');
        await zoom('in').press('Enter');
        await page.keyboard.press('Escape');
        await page.locator('.directory-dialog iframe').waitFor({state: 'detached'});
        let resume;
        const delay = new Promise(resolve => { resume = resolve; });
        const url = '**/preview?*preview_from=dashboard';
        await page.route(url, async route => {
            await delay;
            const path = new URL(route.request().url());
            assert.equal(path.origin, origin);
            const result = await fixture({path: path.pathname + path.search});
            assert.equal(result.writes, 0);
            await route.fulfill({body: result.body, headers: result.headers, status: result.status, contentType: 'text/html'});
        }, {times: 1});
        const pending = page.waitForRequest(url);
        try {
            await open.press('Enter');
            await pending;
            await device('Phone');
            assert.ok(await controls.isHidden());
            assert.equal(await dialog.getByRole('link').count(), 0);
        } finally { resume(); }
        await jump.waitFor();
        assert.equal(await frame.getAttribute('width'), '390');
        assert.equal(await jump.inputValue(), '');
        await page.keyboard.press('Escape');
        await page.locator('.directory-dialog iframe').waitFor({state: 'detached'});
        await fixture({control: 'signed-out'});
        await open.press('Enter');
        await dialog.getByText(/Preview unavailable/).waitFor();
        assert.ok(await controls.isHidden());
        assert.equal(await dialog.locator('.directory-lens option, iframe, .directory-highlight').count(), 0);
        assert.equal(await dialog.getByRole('link').count(), 0);
    });

    test('Saved review fits a narrow toolbar, landscape, enlarged text and forced colors', async t => {
        const {page, controls, zoom, jump} = await inspect(t, 320);
        for (const [width, height, scale] of [[320,568,1], [768,540,1], [320,680,2], [390,840,2], [1200,840,1]]) {
            await page.setViewportSize({width,height});
            await page.emulateMedia({forcedColors: width === 1200 ? 'active' : 'none'});
            await page.evaluate(scale => document.documentElement.style.fontSize = scale * 100 + '%', scale);
            await zoom('fit').press('Enter');
            await fits(page);
            assert.ok(await jump.evaluate(el => el.clientHeight >= 40));
            assert.deepEqual(await controls.locator('button').evaluateAll(nodes => nodes
                .filter(el => el.scrollWidth > el.clientWidth + 1 || el.getBoundingClientRect().height < 44)
                .map(el => el.dataset.zoom)), []);
            if (scale === 1) assert.ok(await controls.locator('[role=group]').evaluate(el => el.clientHeight <= 46));
        }
    });
}
