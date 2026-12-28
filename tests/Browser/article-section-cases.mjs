import assert from 'node:assert/strict';
import {test} from 'node:test';

export function registerArticleSectionCases({environment, fits, origin, base}) {
    async function open(t, width = 1280, theme = 'light', setup) {
        const env = await environment(t, width, true, theme);
        const {page, fixture, requests} = env;
        const path = base + '/1';
        const before = await fixture({path, seed:true});
        if (setup) await setup(env);
        await page.goto(origin + path);
        const button = name => page.getByRole('button', {name, exact:true});
        const press = name => button(name).press('Enter');
        const input = name => page.getByLabel(name, {exact:true});
        const row = n => page.locator('[data-body-section="' + (n - 1) + '"]');
        const menu = n => press('Section ' + n + ' actions');
        const writes = () => requests.filter(r => r.method !== 'GET');
        const warns = () => page.evaluate(() => !window.dispatchEvent(new Event('beforeunload', {cancelable:true})));
        return {...env, path, before, button, press, input, row, menu, writes, warns};
    }

    for (const [width, theme] of [[390,'dark'],[1280,'light']]) {
        test(`Article outline reorders live fields, reads unsaved edits and publishes only a checked revision at ${width}`, async t => {
            const {page, fixture, path, before, press, row, menu, input, warns, writes} = await open(t, width, theme);
            const headline = 'A revised plan';
            const copy = 'Early café <script>private()</script> & lanterns';
            assert.equal(await warns(), false);
            await press('Outline');
            assert.equal(await page.locator('.article-body-fields:visible').count(), 0);
            assert.equal(await warns(), false, 'Folding a section cannot dirty the form');
            await menu(6);
            await input('Move to position').selectOption('1');
            await press('Move');
            const status = page.locator('.story-status[role=status]');
            assert.equal(await status.innerText(), 'Inline photo moved to section 2.');
            assert.equal(await warns(), true, 'Reordering alone must arm the leave guard');
            await row(2).locator('.story-toggle').press('Enter');
            await input('Caption for section 2 (optional)').fill('At the studio');
            await menu(2);
            await press('Insert after');
            await press('Subheading');
            assert.equal(await status.innerText(), 'Subheading added at section 3.');
            assert.ok(await input('Subheading text for section 3').evaluate(field => field.matches(':focus')));
            await page.keyboard.type(headline);
            await menu(3);
            await press('Duplicate');
            assert.equal(await status.innerText(), 'Subheading duplicated at section 4.');
            assert.equal(await input('Subheading text for section 4').inputValue(), headline);
            await input('Subheading text for section 4').fill('Additional notes');
            await input('Article title').fill('A guide to the studio');
            await input('Short introduction (optional)').fill('What to bring next week');
            await press('Read');
            const reader = page.getByRole('dialog', {name:'Read draft'});
            assert.equal(await reader.locator('h1').innerText(), 'A guide to the studio');
            assert.equal(await reader.locator('.story-intro').innerText(), 'What to bring next week');
            assert.deepEqual(await reader.locator('h3').allTextContents(), [headline, 'Additional notes', 'Next steps']);
            assert.equal(await reader.locator('script, form, a[href]').count(), 0);
            assert.equal(await reader.locator('figure img').getAttribute('alt'), 'Authored planning photo');
            await reader.locator('figure img').evaluate(image => image.decode());
            assert.equal(await reader.locator('figcaption').innerText(), 'At the studio');
            assert.equal(await reader.locator('ol > li,ul > li').count(), 4);
            await fits(page);
            await press('Edit section 5');
            const paragraph = input('Paragraph text for section 5');
            assert.ok(await paragraph.evaluate(el => el.matches(':focus')));
            await paragraph.fill(copy);
            await press('Read');
            assert.equal(await reader.getByText(copy,{exact:true}).count(), 1);
            assert.equal(await reader.locator('script').count(), 0);
            await page.keyboard.press('Escape');
            assert.ok(await page.locator('.story-tools :focus').count());
            assert.deepEqual(writes(), []);
            assert.deepEqual((await fixture({path})).state, before.state);
            await press('Save article draft');
            await page.locator('[name=revision][value="2"]').waitFor({state:'attached'});
            assert.equal(writes().length, 1);
            const source = JSON.parse((await fixture({path:path + '/download?format=json'})).body);
            const blocks = source.content.body.blocks;
            assert.equal(blocks.length, 9);
            assert.deepEqual(blocks[1], {type:'image',asset_id:1,alt_text:'Authored planning photo',caption:'At the studio'});
            assert.deepEqual(blocks.slice(2,5).map(b => b.text), [headline, 'Additional notes', copy]);
            assert.equal(source.content.summary, 'What to bring next week');
            assert.equal((await fixture({path})).selected, null);
            await page.goto(origin + path + '/preview');
            await page.getByRole('link', {name:'Review Blog release'}).press('Enter');
            await page.getByRole('checkbox', {name:/I reviewed the layout/}).check();
            await press('Select checked release');
            await page.getByText('This release is already selected.', {exact:true}).waitFor();
            const {selected} = await fixture({path});
            const html = Buffer.from(selected.files['blog/planning-guide/index.html'], 'base64').toString('utf8');
            assert.match(html, /<figcaption>At the studio<\/figcaption>[\s\S]*<h3>A revised plan<\/h3><h3>Additional notes<\/h3>/);
            assert.match(html, /Early café &lt;script&gt;private\(\)&lt;\/script&gt; &amp; lanterns/);
            assert.doesNotMatch(html, /story-toggle|story-reader|data-body-section|<script>private/);
        });
    }

    test('Article reader only uses supported section elements for unsaved text', async t => {
        const {page, press, input, row, writes} = await open(t, 320);
        const copy = 'An aside <em>as plain words</em>';
        await input('Paragraph text for section 2').fill(copy);
        // A changed native type must never choose a new HTML element.
        await row(2).locator('input[name$="[type]"]').evaluate(field => { field.value = 'aside'; });
        await press('Read');
        const reader = page.getByRole('dialog', {name:'Read draft'});
        assert.equal(await reader.locator('aside, em').count(), 0);
        assert.equal(await reader.locator('p').and(reader.getByText(copy, {exact:true})).count(), 1);
        await page.keyboard.press('Escape');
        assert.equal(await input('Paragraph text for section 2').inputValue(), copy);
        assert.deepEqual(writes(), []);
    });

    test('Article outline keeps undo, byte limits, labels and native validation on the right fields after moves', async t => {
        const {page, press, menu, input, row, writes, warns} = await open(t);
        const limits = page.locator('.story-limits summary');
        assert.equal(await limits.innerText(), 'Writing limits · 7 sections');
        await input('Paragraph text for section 2').fill('\nText to restore');
        await menu(2);
        await press('Remove section 2');
        assert.equal(await limits.innerText(), 'Writing limits · 6 sections');
        await input('Section heading text for section 1').fill('Changed after removing');
        await press('Undo last section removal');
        assert.equal(await page.locator('.story-status').innerText(), 'Paragraph restored to section 2.');
        assert.equal(await limits.innerText(), 'Writing limits · 7 sections');
        assert.equal(await input('Paragraph text for section 2').inputValue(), '\nText to restore');
        assert.equal(await input('Section heading text for section 1').inputValue(), 'Changed after removing');
        await press('Move section 1 down');
        await press('Move section 3 up');
        assert.equal(await input('Section heading text for section 3').inputValue(), 'Changed after removing');
        await press('Add');
        await press('Section heading');
        assert.equal(await page.locator('.story-status').innerText(), 'Section heading added at section 8.');
        const heading = input('Section heading text for section 8');
        await heading.fill('é'.repeat(151));
        await press('Move section 8 up');
        assert.equal(await page.locator('.story-status').innerText(), 'Section heading moved to section 7.');
        const shifted = input('Section heading text for section 7');
        assert.match(await shifted.evaluate(el => el.validationMessage), /section 7.*302 of 300 bytes/);
        assert.equal(await row(7).locator('[data-article-text-size]').count(), 1);
        await press('Outline');
        await press('Save article draft');
        assert.ok(await shifted.evaluate(el => el.matches(':focus')));
        await shifted.fill('Within limits');
        await press('Add');
        await press('Bullet list');
        const list = input('Bullet list text for section 9');
        await list.fill(Array(21).fill('A line').join('\n'));
        await press('Save article draft');
        assert.match(await list.evaluate(el => el.validationMessage), /20 items/);
        await list.fill('é'.repeat(1001));
        assert.match(await list.evaluate(el => el.validationMessage), /2,000 bytes/);
        await list.fill('One\nTwo');
        await row(1).locator('.story-toggle').press('Enter');
        await input('Paragraph text for section 1').fill('B'.repeat(50000));
        await press('Save article draft');
        assert.equal(await page.locator('[data-body-budget]:focus').count(), 1);
        assert.equal(await warns(), true);
        assert.deepEqual(writes(), []);
        assert.equal(await page.locator('.article-body-fields').evaluateAll(items => {
            const ids = items.flatMap(el => [...el.querySelectorAll('[id]')].map(field => field.id));
            return new Set(ids).size === ids.length && items.every(item =>
                [...item.querySelectorAll('label')].every(label => item.contains(label.control)));
        }), true);
    });

    test('Article outline enforces capacity across new, copied and restored sections', async t => {
        const {page, press, menu, row, button, writes} = await open(t, 320, 'dark');
        for (let i = 1; i < 8; i++) {
            await menu(6);
            await press('Duplicate');
        }
        await press('Add');
        assert.equal(await button('Inline photo').isDisabled(), true);
        assert.equal(await button('Paragraph').isEnabled(), true);
        await page.keyboard.press('Escape');
        await menu(6);
        await press('Duplicate');
        assert.match(await page.locator('.story-status').innerText(), /eight inline photos/);
        await menu(6);
        await press('Remove section 6');
        await press('Add');
        await press('Inline photo');
        await press('Undo last section removal');
        assert.equal(await button('Undo last section removal').isVisible(), true);
        assert.equal(await page.locator('[data-body-section] select').count(), 8);
        for (let i = 14; i < 30; i++) {
            await menu(2);
            await press('Duplicate');
        }
        assert.equal(await row(30).count(), 1);
        await press('Add');
        assert.equal(await page.locator('.story-choices button:disabled').count(), 6);
        assert.match(await page.getByRole('dialog').innerText(), /30 sections/);
        await page.keyboard.press('Escape');
        await menu(2);
        await press('Duplicate');
        assert.match(await page.locator('.story-status').innerText(), /30 sections/);
        assert.equal(await row(31).count(), 0);
        await press('Outline');
        await fits(page);
        assert.deepEqual(writes(), []);
    });

    test('Article outline keeps unsendable edits on the page through refresh and save attempts', async t => {
        const {page, press, input, warns, writes} = await open(t);
        const paragraph = input('Paragraph text for section 2');
        const source = ('é'.repeat(64) + '\n').repeat(1000);
        const paste = value => paragraph.evaluate((field, text) => {
            field.value = text;
            field.dispatchEvent(new InputEvent('input', {bubbles:true, inputType:'insertFromPaste'}));
        }, value);
        await paste(source);
        await press('Refresh photo choices');
        const status = page.locator('.story-status');
        assert.match(await status.innerText(), /too large to send safely/);
        assert.equal(await paragraph.inputValue(), source);
        await paste('Pasted\u0007text');
        await press('Save article draft');
        assert.match(await status.innerText(), /control characters from section 2/);
        assert.equal(await warns(), true);
        assert.deepEqual(writes(), []);
        await paragraph.fill('Ready for another look');
        await Promise.all([page.waitForEvent('domcontentloaded'), press('Refresh photo choices')]);
        assert.equal(writes().length, 1);
        assert.equal(await paragraph.inputValue(), 'Ready for another look');
    });

    test('Article outline retains undo through native refresh and refuses to save over peer content', async t => {
        const {page, fixture, path, press, menu, input, writes} = await open(t, 390, 'dark');
        await input('Paragraph text for section 2').fill('My copy before refresh');
        await menu(2);
        await press('Remove section 2');
        await press('Refresh photo choices');
        await page.locator('[name="body_undo"]:not([value=""])').waitFor({state:'attached'});
        assert.equal(writes().length, 1);
        await press('Undo last section removal');
        await page.locator('[name="body_undo"][value=""]').waitFor({state:'attached'});
        assert.equal(await input('Paragraph text for section 2').inputValue(), 'My copy before refresh');
        assert.equal(await page.locator('[name=revision]').inputValue(), '1');
        await fixture({path, peer:true});
        await menu(2);
        await press('Duplicate');
        await press('Save article draft');
        await page.getByRole('alert').waitFor();
        assert.equal(writes().at(-1).response.status, 409);
        assert.equal(await input('Paragraph text for section 3').inputValue(), 'My copy before refresh');
        assert.equal(await page.locator('.story-tools,form[data-article-draft]').count(), 0);
        const {state} = await fixture({path});
        assert.equal(state.website_articles[0].revision, 2);
        assert.match(state.website_article_revisions[1].content_json, /Peer saved words/);
        await fits(page);
    });

    for (const missing of [false,true]) {
        test('Article outline keeps the description when a photo is ' + (missing ? 'missing' : 'outside this website'), async t => {
            const {page, requests, press, writes} = await open(t, 320, 'dark', async ({page, fixture}) => {
                if (missing) await fixture({path:base + '/1', missingPhoto:true});
                else await page.addInitScript(() => {
                    document.addEventListener('readystatechange', () => {
                        if (document.readyState !== 'interactive') return;
                        document.querySelector('template[data-article-photos]').content.querySelector('span').dataset.path = '/uploads/service-11/other.png';
                    });
                });
            });
            await press('Read');
            const message = page.locator('.story-reader .story-missing');
            await message.waitFor();
            assert.match(await message.innerText(), /Authored planning photo/);
            assert.equal(await page.locator('.story-reader img').count(), 0);
            assert.ok(!requests.some(request => request.path.includes('service-11')));
            assert.deepEqual(writes(), []);
        });
    }

    for (const [width, height, zoom] of [[320,568,200],[568,320,100],[768,920,100],[1440,980,100]]) {
        test(`Article outline fits at ${width}×${height} with ${zoom}% text`, async t => {
            const {page, input, press, menu, writes, warns} = await open(t, width, width < 768 ? 'dark' : 'light');
            await page.setViewportSize({width,height});
            if (width === 1440) await page.emulateMedia({forcedColors:'active',reducedMotion:'reduce'});
            await page.evaluate(size => document.documentElement.style.fontSize = size + '%',zoom);
            await input('Paragraph text for section 2').fill('S'.repeat(200));
            const check = async () => {
                await fits(page);
                const failures = await page.evaluate(() => {
                    const root = document.querySelector('.story-dialog[open]') || document.querySelector('.story-editor');
                    return [root, ...root.querySelectorAll('.story-tools, .story-row-top, .story-dialog-content, .story-button, .story-page-section, .article-body-fields')]
                        .filter(el => el.getClientRects().length && (el.scrollWidth > el.clientWidth + 2
                            || (el.matches('button') && el.getBoundingClientRect().height < 44)))
                        .map(el => el.className);
                });
                assert.deepEqual(failures, []);
            };
            await press('Outline'); await check();
            await menu(2); await check();
            await press('Insert after'); await check();
            await page.keyboard.press('Escape');
            await press('Read'); await check();
            await press('Edit section 2'); await check();
            await menu(1); await press('Remove section 1'); await check();
            await page.evaluate(() => window.dispatchEvent(new PageTransitionEvent('pageshow', {persisted:true})));
            assert.equal(await warns(), true);
            assert.deepEqual(writes(), []);
        });
    }
}
