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
        const device = async name => {
            await dialog.getByRole('button', {name, exact: true}).press('Space');
            await dialog.locator('.directory-stage[aria-busy=true]').waitFor({state: 'detached'});
        };
        const zoom = key => controls.locator('[data-zoom=' + key + ']');
        const guide = stage.locator('.directory-highlight');
        return {...session, open, switcher, frame, controls, stage, jump, device, zoom, guide};
    }

    test('Saved review selects the visible block on scaled paper without following a visitor link or turning a pan into a click', async t => {
        const {page, dialog, jump, frame, stage, zoom, device, guide, previews} = await inspect(t, 390);
        const before = previews.slice();
        const edit = dialog.getByRole('link', {name: /Edit section/});
        await device('Desktop');
        await zoom('fit').press('Enter');
        const button = frame.contentFrame().locator('main > section[data-builder-block] a[href="#contact"]').first();
        const box = await button.boundingBox();
        assert.ok(box && box.height > 0);
        await page.mouse.click(box.x + box.width / 2, box.y + box.height / 2);
        await guide.waitFor();
        assert.equal(await jump.inputValue(), '0');
        assert.equal(await edit.getAttribute('href'), '/services/9/builder/pages/3#design-1-review-4');
        assert.equal(page.url(), origin + '/dashboard');
        await jump.selectOption('');
        await zoom('actual').press('Enter');
        await dialog.locator('.directory-stage[data-pan]').waitFor();
        const bounds = await stage.boundingBox();
        await page.mouse.move(bounds.x + 250, bounds.y + 90);
        await page.mouse.down();
        await page.mouse.move(bounds.x + 110, bounds.y + 90, {steps: 5});
        await page.mouse.up();
        assert.ok(await stage.evaluate(el => el.scrollLeft > 80));
        assert.ok(await edit.isHidden());
        assert.deepEqual(previews, before);
    });

    test('Saved review finds body text, prices and photo descriptions locally and drops the query on close', async t => {
        const {page, dialog, jump, previews, switcher, open, guide} = await inspect(t, 320);
        const before = previews.slice();
        const toggle = dialog.getByRole('button', {name: 'Find on saved page'});
        const input = dialog.getByRole('searchbox');
        const edit = dialog.getByRole('link', {name: /Edit section/});
        await toggle.press('Enter');
        assert.ok(await input.evaluate(el => el.matches(':focus')));
        await input.fill('  WETSUIT  ');
        assert.equal(await jump.inputValue(), '1');
        assert.equal(await dialog.locator('#section-find span').innerText(), '1 of 2');
        await input.press('Enter');
        assert.equal(await jump.inputValue(), '2');
        assert.equal(await edit.getAttribute('href'), '/services/9/builder/pages/3#design-3-review-4');
        await input.press('Shift+Enter');
        assert.equal(await jump.inputValue(), '1');
        await dialog.getByRole('button', {name: 'Next matching section'}).press('Space');
        assert.equal(await jump.inputValue(), '2');
        await input.fill('turquoise wave');
        assert.equal(await jump.inputValue(), '0');
        await input.fill('$160');
        assert.equal(await jump.inputValue(), '1');
        await input.fill('cafe\u0301');
        assert.equal(await jump.inputValue(), '2');
        for (const size of ['100%', '200%']) {
            await page.evaluate(size => document.documentElement.style.fontSize = size, size);
            await page.waitForFunction(() => {
                const stage = document.querySelector('.directory-stage');
                return stage.firstElementChild.offsetWidth === stage.clientWidth;
            });
            await fits(page);
            assert.ok(await edit.evaluate(el => el.offsetHeight >= 44 && el.scrollWidth <= el.clientWidth + 1));
        }
        await input.fill('Missing <heading>');
        assert.ok(await edit.isHidden());
        assert.ok(await guide.isHidden());
        assert.equal(await dialog.locator('#section-find span').innerText(), 'No sections found');
        await input.press('Escape');
        assert.ok(await toggle.evaluate(el => el.matches(':focus')));
        await toggle.press('Enter');
        await input.fill('yellow boards');
        assert.deepEqual(previews, before);
        await dialog.getByRole('button', {name: 'Close', exact: true}).press('Enter');
        await page.locator('.directory-dialog iframe').waitFor({state: 'detached'});
        await switcher.selectOption('2');
        await page.locator('.dashboard-recent-cover').scrollIntoViewIfNeeded();
        await open.press('Enter');
        await toggle.press('Enter');
        assert.equal(await input.inputValue(), '');
        assert.ok(await edit.isHidden());
        await input.fill('yellow boards');
        assert.equal(await dialog.locator('#section-find span').innerText(), 'No sections found');
    });

    test('Saved review limits editing positions to direct customers on current, unrestricted previews', async t => {
        const {fixture} = await directory(t, browser());
        const path = '/services/10/builder/pages/1/preview?embedded=1&reviewed_revision=3&preview_from=websites';
        for (const url of [path.replace('embedded=1&', ''), path.replace('reviewed_revision=3&', ''), path.replace('websites', 'other')]) {
            const response = await fixture({path: url});
            assert.equal(response.status, 200);
            assert.doesNotMatch(response.body, /data-edit-position/);
        }
        await fixture({control: 'members'});
        const gated = await fixture({path});
        assert.equal(gated.status, 200);
        assert.match(gated.body, /Join the flower club/);
        assert.doesNotMatch(gated.body, /data-edit-position/);
        await fixture({control: 'revoke'});
        const withdrawn = await fixture({path});
        assert.equal(withdrawn.status, 404);
        assert.doesNotMatch(withdrawn.body, /Join the flower club|data-edit-position/);
        assert.equal(withdrawn.writes, 0);
    });

    test('Saved review opens the selected dashboard section on the exact page and revision with the keyboard', async t => {
        const {page, dialog, jump, frame, device, guide} = await inspect(t);
        const edit = dialog.getByRole('link', {name: /Edit section/});
        assert.ok(await edit.isHidden());
        await jump.selectOption('1');
        await device('Tablet');
        await guide.waitFor();
        assert.ok(await frame.evaluate(el => el.inert));
        assert.equal(await edit.getAttribute('href'), '/services/9/builder/pages/3#design-2-review-4');
        await jump.press('Tab');
        assert.ok(await edit.evaluate(el => document.activeElement === el));
        await edit.press('Enter');
        const picker = page.locator('#visual-section');
        await picker.waitFor();
        assert.equal(await picker.inputValue(), '1');
        assert.match(await picker.locator('option:checked').textContent(), /coming with you/i);
        await page.locator('[data-canvas-preview][aria-busy=false] iframe:visible').waitFor();
    });

    test('Saved review skips a private block and opens the original position from a narrow page preview', async t => {
        const {page, cards, dialog, fixture} = await directory(t, browser(), {width: 320, theme: 'dark'});
        await fixture({control: 'private-block'});
        await page.goto(origin + '/websites?view=pages');
        const card = cards.getByRole('article', {name: 'Home Fern & Field #10'});
        await card.scrollIntoViewIfNeeded();
        await card.getByRole('button', {name: /Preview/}).press('Enter');
        const jump = dialog.getByRole('combobox');
        await jump.waitFor();
        const blocks = dialog.frameLocator('iframe').locator('main > section[data-builder-block]');
        assert.doesNotMatch(await dialog.frameLocator('iframe').locator('body').innerText(), /Hidden plans|Not for the visitor/);
        assert.equal(await blocks.nth(1).getAttribute('data-edit-position'), '3');
        await jump.selectOption('1');
        const edit = dialog.getByRole('link', {name: /Edit section/});
        assert.equal(await edit.getAttribute('href'), '/services/10/builder/pages/1#design-3-review-5');
        await fits(page);
        await edit.press('Enter');
        const picker = page.locator('#visual-section');
        await picker.waitFor();
        assert.equal(await picker.inputValue(), '2');
        await page.locator('[data-canvas-preview][aria-busy=false] iframe:visible').waitFor();
    });

    test('Saved review refuses stale positions after a peer save and ordinary previews omit editing metadata', async t => {
        const {page, dialog, open, fern, fixture} = await directory(t, browser());
        const path = '/services/10/builder/pages/1/preview?embedded=1&reviewed_revision=3';
        const plain = await fixture({path});
        assert.equal(plain.status, 200);
        assert.doesNotMatch(plain.body, /data-edit-position/);
        await page.goto(origin + '/websites');
        await fern.scrollIntoViewIfNeeded();
        await open.press('Enter');
        await dialog.getByRole('combobox').selectOption('0');
        const edit = dialog.getByRole('link', {name: /Edit section/});
        assert.equal(await edit.getAttribute('href'), '/services/10/builder/pages/1#design-1-review-3');
        await fixture({control: 'peer'});
        await edit.press('Enter');
        const stale = page.locator('[data-canvas-error]:visible');
        await stale.waitFor();
        assert.match(await stale.innerText(), /page changed after this preview/);
        assert.ok(await page.locator('#visual-section').isHidden());
    });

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
