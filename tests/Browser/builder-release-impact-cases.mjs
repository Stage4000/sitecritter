import assert from 'node:assert/strict';
import {siteDesignHarness} from './builder-site-design-harness.mjs';

export function registerReleaseImpactCases(options) {
    const {test, session, fixture, mount, origin, base, save, review, endpoint, token} = options;
    const {original, send} = siteDesignHarness(options, 'footer');
    const focused = locator => locator.evaluate(el => el === document.activeElement);
    const candidate = result => result.body.match(/name="candidate" value="([a-f0-9]{64})"/)[1];

    async function footer(call, headline) {
        const {design, version} = JSON.parse((await send(call)).body).snapshot;
        const snapshot = JSON.stringify({...design, layout: 'card', headline});
        const result = await send(call, {...original, operation: 'save', version, design: snapshot});
        assert.equal(result.status, 200);
        return result;
    }
    async function publish(call) {
        const before = await call({path: review});
        const result = await call({path: review, method: 'POST', form: {
            _csrf: token, action: 'publish', confirm: '1', revision: String(before.revision), candidate: candidate(before),
        }});
        assert.equal(result.selectedId, candidate(before));
        return result;
    }
    async function sharedChange(call) {
        await save(call);
        await footer(call, 'Previous studio schedule');
        const selected = await publish(call);
        const saved = await footer(call, 'Join us on Sundays');
        assert.deepEqual(saved.pages, selected.pages);
        return saved;
    }

    for (const width of [320, 768, 1200]) {
        test('Release impact at ' + width + 'px previews a shared edit on every affected page by keyboard', async t => {
            const {call, page, dialog, control, frame, requests, ready, start} = await session(t, width);
            const saved = await sharedChange(call);
            await page.goto(origin + review);
            const section = page.getByRole('region', {name: '2 pages differ from the selected release'});
            const changes = section.getByRole('button', {name: 'Preview changes'});
            const menu = dialog.getByRole('combobox', {name: 'Jump to change'});
            const next = dialog.getByRole('button', {name: 'Next change'});
            const back = dialog.getByRole('button', {name: 'Previous change'});
            const inView = () => frame.locator('footer').evaluate(el => {
                const rect = el.getBoundingClientRect();
                return rect.bottom > 0 && rect.top < el.ownerDocument.defaultView.innerHeight;
            });
            await changes.waitFor();
            assert.deepEqual(await page.locator('.release-page-tag').allTextContents(), ['Output changed', 'Output changed']);
            assert.equal(await page.locator('[data-page-change], [data-release-page-state=matches]').count(), 0);
            assert.equal(await page.locator('[data-release-page-state=output]').count(), 2);
            assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1));
            assert.equal(requests.filter(r => r.path === endpoint).length, 0);
            await changes.press('Enter');
            await ready('/');
            assert.equal(await menu.inputValue(), '1');
            assert.equal(await menu.locator('option:checked').innerText(), '1 of 2 · Footer');
            assert.equal(await frame.locator('footer h2').textContent(), 'Join us on Sundays');
            await control('pick').press('Enter');
            assert.ok(await menu.isHidden());
            assert.equal(await frame.locator('footer').evaluate(el => getComputedStyle(el).outlineStyle), 'none');
            await control('block').selectOption('1');
            assert.ok(await dialog.locator('.wpv-viewport').evaluate(el => el.clientHeight > 90));
            await page.keyboard.press('Escape');
            assert.ok(await menu.isVisible());
            assert.equal(await frame.locator('footer').evaluate(el => getComputedStyle(el).outlineStyle), 'dashed');
            assert.equal(await menu.inputValue(), '1');
            assert.ok(await inView());
            assert.equal(await dialog.locator('iframe').getAttribute('sandbox'), 'allow-same-origin');
            assert.equal(await frame.locator('script, form, a[href]').count(), 0);
            await dialog.locator('[data-website-size="390"]').press('Enter');
            await page.waitForFunction(() => document.querySelector('.wpv-viewport iframe').contentWindow.innerWidth === 390);
            assert.ok(await inView());
            await next.press('Enter');
            await ready('/contact');
            assert.ok(await focused(next));
            assert.equal(await menu.inputValue(), '2');
            await back.press('Enter');
            await ready('/');
            assert.ok(await focused(back));
            await menu.press('End');
            await ready('/contact');
            await frame.locator('header .brand').press('Enter');
            await ready('/');
            assert.equal(await menu.inputValue(), '');
            await control('back').press('Enter');
            await ready('/contact');
            assert.equal(await menu.inputValue(), '2');
            await page.keyboard.press('Escape');
            await dialog.waitFor({state: 'hidden'});
            assert.ok(await focused(changes));
            const fetched = requests.filter(r => r.path === endpoint);
            assert.equal(fetched.length, 1);
            assert.ok(!fetched[0].result.body.includes('Previous studio schedule'));
            assert.equal(fetched[0].result.selectedId, saved.selectedId);
            assert.equal(fetched[0].result.audits, saved.audits);
            const shortcut = page.getByRole('button', {name: 'Inspect footer on Contact'});
            await shortcut.press('Enter');
            await ready('/contact');
            assert.equal(await menu.inputValue(), '2');
            assert.ok(await inView());
            await page.keyboard.press('Escape');
            await dialog.waitFor({state: 'hidden'});
            assert.ok(await focused(shortcut));
            await start.press('Enter');
            await ready('/');
            assert.equal(await menu.count(), 0);
            await control('continue').press('Enter');
            assert.ok(await focused(page.locator('#saved-link-checks')));
            assert.equal(await page.locator('.release-review-select [name=confirm]').isChecked(), false);
        });
    }

    test('Release impact jumps to an edited section inside a long page and keeps the original selection', async t => {
        const {call, page, frame, dialog, ready, requests} = await session(t, 390);
        const headings = ['Our studio', 'This season', 'About our team', 'Workshop schedule', 'Travel and parking'];
        const saveSections = async () => {
            const home = (await call({path: base})).pages.find(item => Number(item.id) === 1);
            const stack = headings.map(heading => ({type: 'content', heading,
                body: 'Bring your own tools or borrow ours at the studio. Doors open at nine each Saturday. '.repeat(3)}));
            const response = await call({path: base + '/pages/1', method: 'POST', form: {
                _csrf: token, title: 'Design studio', slug: '/', is_homepage: '1', content_mode: 'blocks',
                access_revision: String(home.current_revision_id), block_stack_json: JSON.stringify(stack),
            }});
            assert.equal(response.status, 302);
        };
        await saveSections();
        const selected = await publish(call);
        headings[3] = 'Studio dates & open houses';
        await saveSections();
        await page.goto(origin + review);
        assert.ok(await page.getByRole('button', {name: 'Inspect section 4 on Design studio'}).isVisible());
        await page.getByRole('button', {name: 'Preview changes'}).press('Enter');
        await ready('/');
        assert.equal(await dialog.locator('.wpv-changes option:checked').innerText(), '1 of 1 · Section 4');
        assert.equal(await dialog.locator('.wpv-changes button:visible').count(), 0);
        assert.ok(await frame.getByRole('heading', {name: headings[3]}).evaluate(el => {
            const box = el.getBoundingClientRect();
            return el.ownerDocument.defaultView.scrollY > 0 && box.top >= 0 && box.bottom < el.ownerDocument.defaultView.innerHeight;
        }));
        const result = requests.find(r => r.path === endpoint).result;
        assert.ok(!result.body.includes('Workshop schedule'));
        assert.equal(result.selectedId, selected.selectedId);
        assert.equal(result.releaseCount, 1);
    });

    test('Release impact shows changed search details as inert text even when the visible page is unchanged', async t => {
        const {call, page, dialog, ready, frame} = await session(t, 320);
        const change = async description => {
            const home = (await call({path: base})).pages.find(item => Number(item.id) === 1);
            const result = await call({path: base + '/pages/1', method: 'POST', form: {
                _csrf: token, title: 'Workshop', slug: '/', is_homepage: '1', seo_title: 'Visit the workshop',
                seo_description: description, access_revision: String(home.current_revision_id), content_mode: 'blocks',
                block_stack_json: JSON.stringify([{type: 'content', heading: 'Make a stool', body: 'Join a session.'}]),
            }});
            assert.equal(result.status, 302);
        };
        await change('Old workshop details');
        await publish(call);
        await change('Small groups & evening classes at the studio.');
        await page.goto(origin + review);
        await page.getByRole('button', {name: 'Inspect page details on Workshop'}).press('Enter');
        await ready('/');
        const details = dialog.getByRole('region', {name: 'Reviewed page details'});
        assert.equal(await details.locator('h3').innerText(), 'Visit the workshop');
        assert.equal(await details.locator('p').innerText(), 'Small groups & evening classes at the studio.');
        assert.equal(await details.locator('a, img, script').count(), 0);
        assert.ok(await dialog.locator('.wpv-viewport').evaluate(el => el.clientHeight > 200));
        await frame.getByRole('link', {name: 'Contact', exact: true}).press('Enter');
        await ready('/contact');
        assert.ok(await details.isHidden());
    });

    test('Release impact reaches the last page of a 100-page site with one read in forced colors', async t => {
        const {call, page, dialog, requests, ready, frame} = await session(t, 320);
        for (let i = 3; i <= 100; i++) {
            const title = 'Workshop ' + String(i).padStart(3, '0');
            const result = await call({path: base + '/pages', method: 'POST', form: {
                _csrf: token, title, slug: '/class-' + i, content_mode: 'blocks', access_revision: '',
                block_stack_json: JSON.stringify([{type: 'content', heading: title, body: 'Book a studio session.'}]),
            }});
            assert.equal(result.status, 302);
        }
        const saved = await sharedChange(call);
        await page.emulateMedia({forcedColors: 'active'});
        await page.goto(origin + review);
        assert.equal(await page.locator('[data-output-change]').count(), 100);
        await page.getByRole('searchbox', {name: 'Find a page or path'}).fill('Workshop 100');
        assert.equal(await page.locator('#release-page-list > li:visible').count(), 1);
        await page.getByRole('button', {name: 'Inspect footer on Workshop 100'}).press('Enter');
        await ready('/class-100');
        const menu = dialog.getByRole('combobox', {name: 'Jump to change'});
        assert.equal(await menu.locator('optgroup').count(), 100);
        assert.equal(await frame.locator('footer h2').textContent(), 'Join us on Sundays');
        await menu.press('Home');
        await ready('/');
        assert.equal(await menu.inputValue(), '1');
        await menu.press('End');
        await dialog.locator('.wpv-viewport[aria-busy=false] iframe').waitFor();
        assert.equal(await menu.inputValue(), '100');
        await dialog.getByRole('button', {name: 'Next change'}).press('Enter');
        await ready('/');
        assert.equal(await menu.inputValue(), '1');
        await page.keyboard.press('Escape');
        const previews = requests.filter(r => r.path === endpoint);
        assert.equal(previews.length, 1);
        assert.equal(previews[0].result.audits, saved.audits);
        assert.ok(!previews[0].result.body.includes('Previous studio schedule'));
        assert.equal(await page.locator('iframe').count(), 0);
    });

    test('Release impact rejects a rollback beneath an unchanged candidate and clears stale thumbnails', async t => {
        const {call, page, dialog, control, requests} = await session(t);
        const first = await sharedChange(call);
        const second = await publish(call);
        await footer(call, 'Walk-ins welcome');
        await page.goto(origin + review);
        const changes = page.getByRole('button', {name: 'Preview changes'});
        const gallery = page.locator('#release-page-list');
        await page.locator('[data-release-view="1200"]').click();
        await gallery.locator('iframe').first().waitFor();
        const before = JSON.parse(requests.find(r => r.path === endpoint).result.body);
        const rolled = await call({path: review, method: 'POST', form: {
            _csrf: token, action: 'rollback', confirm: '1', revision: String(second.revision), release: first.selectedId,
        }});
        assert.equal(rolled.selectedId, first.selectedId);
        assert.equal(candidate(rolled), before.id);
        await changes.press('Enter');
        await dialog.getByText('Check the saved version').waitFor();
        assert.equal(await page.locator('.website-preview iframe, #release-page-list iframe, .wpv-changes').count(), 0);
        const after = JSON.parse(requests.filter(r => r.path === endpoint).at(-1).result.body);
        assert.equal(after.id, before.id);
        assert.notEqual(after.comparison, before.comparison);
        assert.ok(await control('retry').isHidden());
        await page.keyboard.press('Escape');
        assert.ok(await focused(changes));
    });

    test('Release impact keeps area summaries and exact approval without JavaScript', async t => {
        const call = fixture(t);
        await sharedChange(call);
        const {context, unexpected} = await mount(t, call, {width: 320, js: false, dark: false});
        const page = await context.newPage();
        await page.goto(origin + review);
        assert.equal(await page.getByText('Changed · Footer', {exact: true}).count(), 2);
        assert.ok(await page.locator('[data-review-changes]').isHidden());
        assert.equal(await page.locator('.release-review-select [name=confirm]').isChecked(), false);
        assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1));
        assert.deepEqual(unexpected, []);
    });
}
