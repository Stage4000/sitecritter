import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';

export function registerReleaseOverviewCases({test, session, fixture, mount, origin, base, save, review, endpoint, token}) {
    const checked = page => page.locator('.release-review-select [name=confirm]');
    const fits = async page => {
        assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
        const tooSmall = await page.locator('.site-builder-release-summary :is(button,a):visible, .release-approval button')
            .evaluateAll(elements => elements.filter(element => {
                const rect = element.getBoundingClientRect();
                return rect.height < 44 || rect.width < 44 || rect.left < -1 || rect.right > innerWidth + 1
                    || element.scrollWidth > element.clientWidth + 1;
            }).map(element => element.textContent.trim()));
        assert.deepEqual(tooSmall, []);
    };

    for (const width of [320, 768, 1200]) {
        test('Release overview resumes the next included page and continues to checks at ' + width + 'px', async t => {
            const {call, page, requests, ready, dialog, control} = await session(t, width);
            const draft = await call({path: review});
            const home = draft.pages.find(page => page.slug === '/');
            const image = width === 320 ? 'gardens-hero.webp' : 'studio-hero.webp';
            const update = await call({path: base + '/pages/' + home.id, method: 'POST', form: {
                _csrf: token, title: 'Studio visits', slug: '/', is_homepage: '1',
                access_revision: String(home.current_revision_id), content_mode: 'blocks',
                block_stack_json: JSON.stringify([{type: 'gallery', heading: 'Inside the studio',
                    items: ['/assets/builder-demos/' + image]}]),
            }});
            assert.equal(update.status, 302);
            const extra = await call({path: base + '/pages', method: 'POST', form: {
                _csrf: token, title: 'Summer hours', slug: '/hours', content_mode: 'blocks',
                block_stack_json: JSON.stringify([{type: 'content', heading: 'Opening soon', body: 'Closed for now.'}]),
            }});
            const exclude = extra.pages.find(page => page.slug === '/hours');
            const omit = await call({path: review, method: 'POST', form: {
                _csrf: token, action: 'save', revision: String(draft.revision), redirects: '', omitted: [String(exclude.id)],
            }});
            assert.equal(omit.status, 200);
            await page.goto(origin + review);
            const walk = page.locator('[data-review-walk]');
            const photo = page.locator('.release-cover img');
            await photo.evaluate(el => el.decode());
            const cover = width === 320 ? 'cover-' + image : image;
            const bytes = readFileSync(new URL('../../public/assets/builder-demos/' + cover, import.meta.url));
            assert.ok(bytes.length <= 192 * 1024);
            assert.equal(await photo.getAttribute('src') === 'data:image/webp;base64,' + bytes.toString('base64'), true);
            assert.equal(await page.locator('iframe').count(), 0);
            const reads = () => requests.filter(r => r.path === endpoint).length;
            assert.equal(reads(), 0);
            assert.equal(await walk.innerText(), 'Open site preview');
            await fits(page);
            await walk.press('Enter');
            await ready('/');
            await page.keyboard.press('Escape');
            await dialog.waitFor({state: 'detached'});
            assert.ok(await walk.evaluate(el => el === document.activeElement));
            assert.equal(await walk.innerText(), 'Resume preview');
            assert.equal(await page.locator('.release-cover-progress').innerText(), '1 of 2 viewed');
            assert.equal(reads(), 1);
            await walk.press('Enter');
            await ready('/contact');
            assert.ok(await control('next').isHidden());
            await control('close').press('Enter');
            assert.equal(reads(), 2, 'Resuming checks the snapshot again');
            assert.equal(await page.locator('[data-finish-review]').innerText(), '2 of 2 viewed');
            assert.equal(await walk.innerText(), 'Preview again');
            const next = page.getByRole('link', {name: 'Continue to link checks'});
            await next.press('Enter');
            assert.equal(await page.evaluate(() => document.activeElement.id), 'saved-link-checks');
            assert.equal(reads(), 2, 'The new target does not trigger another gallery read');
            assert.equal(await checked(page).isChecked(), false);
            assert.equal((await call({path: review})).releaseCount, 0);
            await page.evaluate(() => document.documentElement.style.fontSize = '200%');
            await fits(page);
            await page.reload();
            assert.equal(await walk.innerText(), 'Open site preview');
            assert.ok(await page.locator('.release-cover-progress').isHidden());
            assert.equal(await page.locator('[data-preview-pages]').getAttribute('href'), '#release-saved-pages');
        });
    }

    for (const reason of ['edit', 'hold']) {
        test('Release overview clears approval and private progress after a site ' + reason, async t => {
            const {call, page, ready, control} = await session(t, 390);
            await page.goto(origin + review);
            const walk = page.locator('[data-review-walk]');
            assert.ok(await page.locator('.release-cover-art').isVisible());
            await walk.press('Enter');
            await ready('/');
            await control('close').press('Enter');
            await checked(page).check();
            if (reason === 'edit') await save(call);
            else await call({control: 'hold'});
            await walk.press('Enter');
            await control('return').waitFor();
            await control('return').press('Enter');
            const recheck = page.locator('[data-review-hold] a');
            assert.ok(await recheck.evaluate(el => el === document.activeElement));
            assert.equal(await recheck.getAttribute('href'), '#saved-link-checks');
            assert.ok(await walk.isHidden());
            assert.ok(await page.locator('[data-finish-review]').isHidden());
            assert.ok(await checked(page).isDisabled());
            assert.equal(await checked(page).isChecked(), false);
            assert.ok(await page.getByRole('button', {name: 'Publish checked release'}).isDisabled());
            await page.locator('#redirect-draft-options > summary').press('Enter');
            const rules = page.locator('#redirect-rules');
            await rules.fill('/old -> /');
            assert.equal(await recheck.getAttribute('href'), '#redirect-draft');
            await rules.fill('');
            assert.equal(await recheck.getAttribute('href'), '#saved-link-checks');
            assert.ok(await checked(page).isDisabled(), 'Undoing a local change cannot dismiss a stale review');
        });
    }

    for (const [width, js, concurrent] of [[320, false, false], [1200, true, false], [390, true, true]]) {
        test('Redirect restore compares saved settings and ' + (concurrent ? 'protects a concurrent edit' : 'requires fresh consent') + ' at ' + width, async t => {
            const call = fixture(t);
            const {context, unexpected} = await mount(t, call, {width, js, dark: js});
            const page = await context.newPage();
            page.setDefaultTimeout(8000);
            const get = () => call({path: review});
            const post = (state, action, fields) => call({path: review, method: 'POST', form: {
                _csrf: token, action, revision: String(state.revision), ...fields,
            }});
            const original = '/old  ->  /';
            const first = await post(await get(), 'save', {redirects: original});
            const selected = await post(first, 'publish', {
                confirm: '1', candidate: first.body.match(/name="candidate" value="([a-f0-9]{64})"/)[1],
            });
            assert.ok(selected.selectedId);
            const saved = await post(selected, 'save', {redirects: '/draft -> /', omitted: ['2']});
            assert.equal(saved.status, 200);
            await page.goto(origin + review);
            const editor = page.locator('#redirect-draft-options');
            if (await editor.getAttribute('open') === null) await editor.locator(':scope > summary').press('Enter');
            const rules = page.locator('#redirect-rules');
            const omit = page.locator('input[name="omitted[]"][value="2"]');
            assert.ok(await omit.isChecked());
            await rules.fill('/unsaved -> /');
            await omit.press('Space');
            const panel = page.locator('#redirect-restore-options');
            await panel.locator('summary').press('Enter');
            const before = panel.getByRole('region', {name: 'Saved draft', exact: true});
            const after = panel.getByRole('region', {name: 'After restore', exact: true});
            assert.equal(await before.locator('pre').textContent(), '/draft -> /');
            assert.match(await before.locator('li').innerText(), /Contact/);
            assert.equal(await after.locator('pre').textContent(), original);
            assert.match(await after.innerText(), /No exclusions/);
            const confirm = panel.getByRole('checkbox');
            const submit = async expected => {
                const [response] = await Promise.all([
                    page.waitForNavigation(), panel.getByRole('button').press('Enter'),
                ]);
                assert.equal(response.status(), expected);
                assert.equal(response.request().method(), 'POST');
                await fits(page);
            };
            await submit(409);
            const error = panel.getByRole('alert');
            assert.ok(await error.isVisible());
            assert.ok(await error.evaluate(el => el.getBoundingClientRect().top >= 0 && el.getBoundingClientRect().bottom <= innerHeight));
            assert.equal(await confirm.getAttribute('aria-invalid'), 'true');
            assert.equal(await confirm.isChecked(), false);
            assert.equal(await rules.inputValue(), '/unsaved -> /');
            assert.equal(await omit.isChecked(), false);
            const unchanged = await get();
            for (const field of ['revision', 'selectedId', 'audits', 'releaseCount']) {
                assert.equal(unchanged[field], saved[field], field);
            }
            await confirm.press('Space');
            if (concurrent) {
                const latest = await post(saved, 'save', {redirects: '/another-tab -> /'});
                await submit(409);
                assert.equal(await panel.count(), 0);
                assert.equal(await rules.inputValue(), '/unsaved -> /');
                assert.ok(await rules.evaluate(el => el.readOnly));
                assert.equal((await get()).revision, latest.revision);
                assert.equal((await get()).audits, latest.audits);
            } else {
                await submit(200);
                assert.match(await panel.getByRole('status').innerText(), /draft restored/);
                assert.equal(await rules.inputValue(), original);
                assert.equal(await omit.isChecked(), false);
                assert.equal(await confirm.isChecked(), false);
                assert.equal((await get()).revision, saved.revision + 1);
            }
            const final = await get();
            assert.equal(final.selectedId, selected.selectedId);
            assert.equal(final.releaseCount, selected.releaseCount);
            assert.deepEqual(unexpected, []);
        });
    }

    for (const field of ['redirect', 'exclusion']) {
        test('Release overview without script retains a changed ' + field + ' and refuses the old approval', async t => {
            const call = fixture(t);
            const {context, unexpected} = await mount(t, call, {width: 320, js: false});
            const page = await context.newPage();
            page.setDefaultTimeout(8000);
            if (field === 'exclusion') {
                const initial = await call({path: review});
                const selected = await call({path: review, method: 'POST', form: {
                    _csrf: token, action: 'publish', confirm: '1', revision: String(initial.revision),
                    candidate: initial.body.match(/name="candidate" value="([a-f0-9]{64})"/)[1],
                }});
                assert.ok(selected.selectedId);
            }
            const before = await call({path: review});
            await page.goto(origin + review);
            assert.ok(await page.locator('[data-review-walk]').isHidden());
            await page.locator('#redirect-draft-options > summary').press('Enter');
            const rules = page.locator('#redirect-rules');
            const omit = page.locator('input[name="omitted[]"][value="2"]');
            const text = field === 'redirect' ? '\n/visit -> /\n/book -> /' : '';
            if (field === 'redirect') await rules.fill(text);
            else await omit.press('Space');
            const submit = async (name, code) => {
                const [response] = await Promise.all([
                    page.waitForNavigation(), page.getByRole('button', {name, exact: true}).press('Enter'),
                ]);
                assert.equal(response.status(), code);
                assert.equal(response.request().method(), 'POST');
            };
            const publish = async code => {
                await checked(page).press('Space');
                await submit('Publish checked release', code);
            };
            await publish(409);
            assert.match(await page.getByRole('alert').innerText(), /redirects or page exclusions/);
            assert.equal(await page.locator('[value=publish]').count(), 0);
            assert.equal(await rules.inputValue(), text);
            assert.equal(await omit.isChecked(), field === 'exclusion');
            const unchanged = await call({path: review});
            assert.equal(unchanged.revision, before.revision);
            assert.equal(unchanged.audits, before.audits);
            assert.equal(unchanged.selectedId, before.selectedId);
            assert.equal(unchanged.releaseCount, before.releaseCount);
            await submit('Save redirect draft', 200);
            assert.equal(await rules.inputValue(), text);
            assert.equal(await omit.isChecked(), field === 'exclusion');
            assert.equal(await checked(page).isChecked(), false);
            await submit('Recheck saved pages', 200);
            await publish(200);
            assert.equal(await page.getByRole('status').innerText(), 'Checked release selected');
            const saved = await call({path: review});
            assert.equal(saved.releaseCount, before.releaseCount + 1);
            assert.notEqual(saved.selectedId, before.selectedId);
            assert.deepEqual(unexpected, []);
        });
    }

    test('Release overview holds approval when a gallery read detects an edit in another tab', async t => {
        const {page, call} = await session(t);
        await page.goto(origin + review);
        await checked(page).check();
        await save(call);
        await page.locator('[data-release-view="390"]').press('Enter');
        await page.locator('[data-review-hold]').waitFor();
        assert.ok(await checked(page).isDisabled());
        assert.equal(await checked(page).isChecked(), false);
        assert.equal(await page.locator('iframe').count(), 0);
        assert.equal(await page.locator('[data-review-walk]').isVisible(), false);
        assert.ok(await page.getByRole('button', {name: 'Recheck saved pages'}).isEnabled());
        assert.equal((await call({path: review})).releaseCount, 0);
    });

    test('Release overview drops consent on every unsaved redirect or exclusion change', async t => {
        const {page, call} = await session(t, 320);
        await page.goto(origin + review);
        const consent = checked(page);
        const publish = page.locator('.release-approval button');
        const rules = page.locator('#redirect-rules');
        const omit = page.locator('input[name="omitted[]"][value="2"]');
        await consent.press('Space');
        assert.ok(await consent.isChecked());
        await page.locator('#redirect-draft-options > summary').press('Enter');
        await rules.fill('/open -> /');
        assert.ok(await consent.isDisabled());
        assert.equal(await consent.isChecked(), false);
        await rules.fill('');
        await consent.check();
        await omit.press('Space');
        assert.ok(await consent.isDisabled());
        assert.equal(await consent.isChecked(), false);
        assert.ok(await publish.isDisabled(), 'Omission is still unsaved');
        await page.locator('#redirect-draft-options > summary').press('Enter');
        await page.locator('[data-approval-hold] a').press('Enter');
        assert.equal(await page.evaluate(() => document.activeElement.id), 'redirect-draft');
        assert.ok(await omit.isChecked());
        await omit.press('Space');
        assert.ok(await page.locator('[data-approval-hold]').isHidden());
        assert.ok(await consent.isEnabled());
        assert.ok(await publish.isEnabled());
        assert.equal(await consent.isChecked(), false);
        assert.equal((await call({path: review})).releaseCount, 0);
    });
}
