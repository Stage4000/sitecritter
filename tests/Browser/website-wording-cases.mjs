import {test} from 'node:test';
import assert from 'node:assert/strict';

const library = '/websites?view=pages';

export function registerWordingCases({browser, directory, origin, fits}) {
    for (const [width, script] of [[320, true], [390, false], [1280, true]]) {
        test('Saved pages compare directly from the dashboard at ' + width, async t => {
            const {page, fixture, shot, previews} = await directory(t, browser(), {width, script});
            await fixture({control: 'wording'});
            await page.goto(origin + '/dashboard#dashboard-recent-heading');
            const region = page.getByRole('region', {name: 'Recently updated pages'});
            if (script) await region.getByRole('button', {name: /Inspect saved page/}).waitFor();
            const open = region.getByRole('link', {name: /Compare wording Home Fern & Field/});
            await open.waitFor();
            assert.equal(await region.getByRole('link', {name: /Compare wording/}).count(), 1);
            if (!script) assert.equal(previews.length, 0);
            assert.doesNotMatch(await page.content(), /Friday afternoon|autumn weddings|city weddings/);
            await fits(page);
            await shot('dashboard-compare');
            if (script) {
                await page.evaluate(() => document.documentElement.style.fontSize = '200%');
                await fits(page);
            }
            await open.press('Enter');
            await page.getByRole('heading', {name: 'Compare wording'}).waitFor();
            assert.equal(new URL(page.url()).searchParams.get('site'), '10');
            await page.getByRole('link', {name: 'Back to dashboard'}).press('Enter');
            await page.waitForURL(origin + '/dashboard#dashboard-recent-heading');
            await open.waitFor();
        });
    }

    for (const [width, theme, script] of [[320, 'dark', true], [390, 'light', false], [768, 'light', true], [1440, 'dark', true]]) {
        test('Saved pages compare the exact publication and return to the filtered page at ' + width, async t => {
            const {page, cards, fixture, previews, shot} = await directory(t, browser(), {width, theme, script, saveData: true});
            await fixture({control: 'wording'});
            const list = library + '&layout=list&site=10&q=Home&version=changed';
            await page.goto(origin + list);
            const open = cards.getByRole('link', {name: /Compare wording · Home/});
            assert.equal(await open.count(), 1);
            await fits(page);
            await open.press('Enter');
            await page.getByRole('heading', {name: 'Compare wording'}).waitFor();
            const params = new URL(page.url()).searchParams;
            assert.equal(params.get('published'), '3');
            assert.equal(params.get('compare'), '1');
            assert.match(params.get('saved'), /^[1-9]\d*$/);
            assert.equal(previews.length, 0);
            const changes = page.locator('.wording-section');
            assert.equal(await changes.count(), 2);
            assert.deepEqual(await changes.first().locator('mark').allTextContents(), ['city', 'autumn']);
            assert.deepEqual(await changes.first().locator('dd').allTextContents(),
                ['Garden flowers for city weddings', 'Garden flowers for autumn weddings']);
            const faq = changes.last();
            assert.equal(await faq.locator('h3').textContent(), 'FAQ 1 · Answer');
            assert.match(await faq.locator('dd').last().innerText(), /Friday afternoon/);
            assert.equal(await faq.getByRole('link', {name: /Edit section 4/}).getAttribute('href'),
                '/services/10/builder/pages/1#design-4-review-' + params.get('saved'));
            assert.equal(await page.getByRole('link', {name: 'Publish review'}).getAttribute('href'), '/services/10/builder/releases');
            assert.doesNotMatch(await page.content(), /burgundy silk|wedding date|flowers-hero\.webp|Hidden studio|not-yours\.example/);
            await fits(page);
            await shot('wording');
            if (script) {
                await page.evaluate(() => document.documentElement.style.fontSize = '200%');
                await fits(page);
            }
            await page.getByRole('link', {name: 'Back to saved pages'}).press('Enter');
            await page.waitForURL(origin + list + '#saved-page-1');
            await open.waitFor();
        });
    }

    test('Saved pages compare a thirty-block rewrite with a keyboard index and no JavaScript', async t => {
        const {page, cards, fixture, shot} = await directory(t, browser(), {script: false, width: 320});
        await fixture({control: 'rewrite'});
        await fixture({control: 'page-batch'});
        await page.goto(origin + library + '&layout=list&site=10');
        await page.getByRole('link', {name: 'Older pages'}).press('Enter');
        const compare = cards.getByRole('link', {name: /Compare wording/});
        await compare.waitFor();
        const back = page.url().split('#')[0];
        await compare.press('Enter');
        const menu = page.getByRole('navigation', {name: 'Sections to review'});
        await menu.locator('summary').press('Enter');
        assert.equal(await menu.locator('a').count(), 34);
        assert.equal(await page.locator('.wording-section').count(), 1);
        assert.doesNotMatch(await page.content(), /Paper &amp; ink for studio 29/);
        await menu.getByRole('link', {name: /Studio 30 · 上海/}).press('Enter');
        await page.waitForURL(url => url.searchParams.get('part') === '30');
        await page.getByText('多'.repeat(180)).waitFor();
        await fits(page);
        await shot('wording-long');
        await page.getByRole('link', {name: 'Next change'}).press('Enter');
        const only = page.locator('.wording-section');
        await only.getByText(/Published section 1 only/).waitFor();
        assert.equal(await only.getByRole('link').count(), 0);
        await page.getByRole('link', {name: 'Previous change'}).press('Enter');
        await page.waitForURL(url => url.searchParams.get('part') === '30');
        await page.getByRole('link', {name: 'Back to saved pages'}).press('Enter');
        await page.waitForURL(back + '#saved-page-1');
        await compare.waitFor();
    });

    test('Saved pages compare both real private previews using the same revision numbers as history', async t => {
        const {page, cards, fixture, previews} = await directory(t, browser(), {script: false});
        await fixture({control: 'wording'});
        await page.goto(origin + library);
        await cards.getByRole('link', {name: /Compare wording/}).press('Enter');
        for (const [label, expected, excluded] of [
            ['Published · Revision 2', 'Garden flowers for city weddings', 'Friday afternoon'],
            ['Saved · Revision 3', 'Friday afternoon', 'Garden flowers for city weddings'],
        ]) {
            const preview = page.getByRole('link', {name: 'Preview ' + label});
            assert.equal(await preview.getAttribute('rel'), 'noopener noreferrer');
            const [tab] = await Promise.all([page.context().waitForEvent('page', {timeout: 7000}), preview.press('Enter')]);
            await tab.getByText(expected, {exact: false}).first().waitFor({state: 'attached', timeout: 7000});
            assert.equal((await tab.content()).includes(excluded), false);
            assert.equal(previews.at(-1).headers['Cache-Control'], 'private, no-store');
            assert.match(previews.at(-1).headers['Content-Security-Policy'], /form-action 'none'/);
            assert.equal(previews.at(-1).referrer, undefined);
            await tab.close();
        }
        await page.getByRole('link', {name: 'Revision history'}).press('Enter');
        await page.locator('#builder-revision-history').waitFor();
        for (const number of [2, 3]) {
            await page.locator('[data-revision-actions]').getByText('Revision ' + number, {exact: true}).waitFor();
        }
    });

    test('Saved pages compare wording through to the reviewed section in the real editor', async t => {
        const {page, cards, fixture} = await directory(t, browser(), {saveData: true});
        await fixture({control: 'wording'});
        await page.goto(origin + library);
        const open = cards.getByRole('link', {name: /Compare wording/});
        assert.equal(await open.count(), 1);
        await open.press('Enter');
        await page.getByRole('link', {name: /Edit section 4/}).press('Enter');
        await page.locator('dialog[open] #visual-section option:checked').waitFor({state: 'attached'});
        assert.equal(await page.locator('#visual-section').evaluate(el => el.selectedIndex), 3);
        assert.ok(await page.locator('.visual-fields textarea').evaluateAll(nodes =>
            nodes.some(el => el.value.includes('Friday afternoon'))));
    });

    for (const width of [390, 1280]) {
        test('Saved pages compare, edit the exact phrase, undo, redo and save a new draft at ' + width, async t => {
            const {page, cards, fixture, saves} = await directory(t, browser(), {width, saveData: true, allowSave: true});
            await fixture({control: 'wording'});
            await page.goto(origin + library);
            const open = cards.getByRole('link', {name: /Compare wording/});
            await open.press('Enter');
            const edit = page.getByRole('link', {name: /Edit text · Subheading/});
            await edit.waitFor();
            const oldReport = page.url();
            assert.match(await edit.getAttribute('href'), /#design-1-find-\d+-subheading-19-25$/);
            await edit.press('Enter');
            const canvas = page.locator('dialog[open]');
            const field = canvas.locator('.studio-subheading-field input');
            await field.and(page.locator(':focus')).waitFor();
            assert.equal(await field.evaluate(node => node.value.slice(node.selectionStart, node.selectionEnd)), 'autumn');
            await page.keyboard.insertText('winter');
            const changed = 'Garden flowers for winter weddings';
            assert.equal(await field.inputValue(), changed);
            await canvas.locator('[data-canvas-undo]').press('Enter');
            assert.equal(await field.inputValue(), 'Garden flowers for autumn weddings');
            await canvas.locator('[data-canvas-redo]').press('Enter');
            assert.equal(await field.inputValue(), changed);
            assert.equal(saves.length, 0);
            await canvas.locator('[data-canvas-save]').press('Enter');
            await canvas.locator('[data-canvas-save-state][data-state=saved]').waitFor();
            assert.deepEqual(saves.map(save => save.status), [200]);
            assert.ok(saves[0].writes > 0);
            await page.goto(oldReport);
            await page.getByRole('heading', {name: 'Comparison unavailable'}).waitFor();
            await page.getByRole('link', {name: 'Refresh results'}).press('Enter');
            await open.press('Enter');
            await edit.waitFor();
            assert.notEqual(page.url(), oldReport);
            assert.deepEqual(await page.locator('.wording-section').first().locator('dd').allTextContents(),
                ['Garden flowers for city weddings', changed]);
            assert.doesNotMatch(await page.content(), /autumn weddings/);
            assert.equal(saves.length, 1);
        });
    }

    test('Saved pages compare links never focus or write a replacement after another editor saves', async t => {
        const {page, fixture, cards} = await directory(t, browser(), {saveData: true});
        await fixture({control: 'wording'});
        await page.goto(origin + library);
        await cards.getByRole('link', {name: /Compare wording/}).press('Enter');
        const target = page.getByRole('link', {name: /Edit text · FAQ 1 · Answer/});
        await target.waitFor();
        await fixture({control: 'peer'});
        await target.press('Enter');
        const warning = page.locator('[data-canvas-error]:visible');
        await warning.waitFor();
        assert.match(await warning.innerText(), /out of date/);
        assert.equal(await page.locator('dialog[open]').count(), 0);
        assert.equal(await warning.getByRole('link', {name: 'Back to search'}).getAttribute('href'),
            '/services/10/builder#builder-word-query');
    });

    test('Saved pages compare wording without implying a style-only revision is published', async t => {
        const {page, cards, fixture} = await directory(t, browser(), {script: false});
        await fixture({control: 'appearance-only'});
        await page.goto(origin + library);
        await cards.getByRole('link', {name: /Compare wording/}).press('Enter');
        await page.getByText('No wording changes found').waitFor();
        assert.equal(await page.locator('.wording-section').count(), 0);
        await page.getByRole('link', {name: 'Publish review'}).waitFor();
    });

    for (const control of ['peer', 'members', 'withdraw', 'revoke', 'pause', 'hold', 'actor-moved', 'mixed-role']) {
        test('Saved pages compare no copy after ' + control, async t => {
            const {page, cards, fixture} = await directory(t, browser(), {script: false, width: 320});
            await fixture({control: 'wording'});
            await page.goto(origin + library);
            const link = cards.getByRole('link', {name: /Compare wording/});
            await fixture({control});
            await link.press('Enter');
            await page.getByRole('heading', {name: 'Comparison unavailable'}).waitFor();
            assert.doesNotMatch(await page.content(), /Garden flowers|Friday afternoon|Join the flower club|#design-/);
            await fits(page);
            await page.getByRole('link', {name: 'Refresh results'}).press('Enter');
            await page.waitForURL(origin + library);
        });
    }
}
