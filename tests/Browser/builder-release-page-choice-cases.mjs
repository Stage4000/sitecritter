import assert from 'node:assert/strict';
import {openRelease} from './builder-release-repair-cases.mjs';

const pages = '/services/10/builder';
const release = pages + '/releases';
const fixture = {fixtureMovedDestination: false, fixtureVisualPages: true, selectInitialFixtureRelease: true};
const visitor = (call, target) => call({admittedRequest: {method: 'GET', host: 'site.customer-1.invalid', target}});
const focused = locator => locator.evaluate(node => node === document.activeElement);
const press = async locator => {
    await locator.focus();
    assert.ok(await focused(locator));
    await locator.press('Enter');
};
const fits = async page => {
    assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
    assert.ok(await page.locator('#release-page-choices').evaluate(el => el.scrollWidth <= el.clientWidth + 1));
};

export function registerReleasePageChoiceCases(dependencies) {
    for (const [width, scripts] of [[320, false], [390, true], [768, true], [1440, true]]) {
        dependencies.test('Release page choices from saved pages through visitor selection and rollback at ' + width, async t => {
            const {page, call, initial, requests, unchanged, button, submit} =
                await openRelease(t, dependencies, width, scripts, fixture, pages);
            const index = page.url();
            const hidden = initial.pages.find(row => row.slug === '/work-1');
            const choice = page.getByRole('checkbox', {name: 'Leave out Study 2 (/work-1)', exact: true});
            const before = await visitor(call, '/work-1/');
            assert.equal(before.status, 200);
            assert.match(Buffer.from(before.body, 'base64').toString(), /Study 2/);
            assert.match(await page.locator('[data-page-plan]').innerText(), /No pages left out/);
            const entry = page.getByRole('link', {name: /Still in the release draft.*Study 2/});
            await Promise.all([page.waitForNavigation(), press(entry)]);
            await choice.waitFor();
            assert.equal(new URL(page.url()).hash, '#release-choice-page-' + hidden.id);
            if (scripts) assert.ok(await focused(choice));
            assert.match(await choice.locator('..').innerText(), /Hidden from menu/);
            assert.match(await choice.locator('..').innerText(), /Selected release/);
            const home = page.getByRole('checkbox', {name: 'Leave out Home (/)', exact: true});
            assert.ok(await home.isDisabled(), 'A required homepage cannot be left out');
            assert.equal(await page.getByRole('searchbox', {name: 'Search page choices', exact: true}).isVisible(), scripts);
            await fits(page);
            const approve = page.getByLabel('I approve selecting this reviewed release.');
            if (scripts) await approve.press('Space');
            await choice.press('Space');
            assert.equal(await choice.isChecked(), true);
            if (scripts) {
                assert.ok(await approve.isDisabled());
                assert.equal(await approve.isChecked(), false);
                await page.getByRole('combobox', {name: 'Filter choices', exact: true}).selectOption('in');
                assert.equal(await choice.isVisible(), false, 'Filtering must not drop a checked page from the form');
            }
            const check = await submit('Check page choices');
            unchanged(check);
            assert.deepEqual(requests.at(-1).form.omitted, [String(hidden.id)]);
            assert.equal(await button('Publish checked release').count(), 0);
            const report = page.locator('#release-page-review');
            assert.match(await report.innerText(), /No broken internal links found/);
            assert.match(await report.innerText(), /6 of 6 remaining pages scanned/);
            if (scripts) assert.ok(await focused(report));
            assert.equal((await visitor(call, '/work-1/')).body, before.body);
            await fits(page);
            const saved = await submit('Save redirect draft');
            assert.equal(saved.revision, initial.revision + 1);
            assert.equal(saved.selected.id, initial.selected.id);
            assert.equal((await visitor(call, '/work-1/')).body, before.body);
            await page.goto(index);
            assert.match(await page.locator('[data-page-plan]').innerText(), /1 page left out/);
            const leftOut = page.getByRole('link', {name: /Left out of the next release.*Study 2/});
            if (scripts) {
                const filters = page.locator('#builder-page-refine');
                if (await filters.isVisible()) await press(filters);
                const feature = page.getByRole('combobox', {name: 'Pages with'});
                assert.ok(await feature.isVisible());
                assert.equal(await feature.locator('option[value="excluded"]').innerText(), 'Left out of next release (1)');
                await feature.selectOption('excluded');
                assert.equal(await page.locator('.builder-page-row:visible').count(), 1);
                assert.ok(await leftOut.isVisible());
            }
            await Promise.all([page.waitForNavigation(), press(leftOut)]);
            assert.ok(await choice.isChecked());
            await approve.press('Space');
            const published = await submit('Publish checked release');
            assert.notEqual(published.selected.id, initial.selected.id);
            assert.equal((await visitor(call, '/work-1/')).status, 404);
            assert.equal((await visitor(call, '/work-0/')).status, 200);
            assert.ok(!published.selected.files['sitemap.xml'].includes('/work-1'));
            assert.deepEqual(published.pages.map(p => p.current_revision_id), initial.pages.map(p => p.current_revision_id));
            await press(page.getByText('Previous releases and withdrawal', {exact: true}));
            await page.getByLabel('Release', {exact: true}).selectOption(initial.selected.id);
            await page.getByLabel('I approve selecting this previous release.').press('Space');
            const restored = await submit('Select previous release');
            assert.equal(restored.selected.id, initial.selected.id);
            assert.equal((await visitor(call, '/work-1/')).body, before.body);
            await page.goto(index);
            assert.ok(await leftOut.isVisible(), 'Rollback leaves the saved draft alone');
        });
    }

    for (const [script, enhanced] of [['choices', false], ['pages', true]]) {
        dependencies.test('Release page choices preserve an in-progress selection while loading ' + script, async t => {
            const {page} = await openRelease(t, dependencies, 390, true, fixture, pages);
            // Owners can interact with the native form before a deferred script arrives.
            let resume;
            const blocked = new Promise(resolve => { resume = resolve; });
            const asset = '/assets/builder-release-' + script + '.js';
            await page.route('**' + asset + '*', async route => {
                await blocked;
                await route.fallback();
            });
            const request = page.waitForRequest(r => new URL(r.url()).pathname === asset);
            const opening = page.getByRole('link', {name: 'Choose pages', exact: true}).press('Enter');
            const choice = page.getByLabel('Leave out Contact (/contact)', {exact: true});
            try {
                await request;
                await choice.waitFor();
                if (enhanced) await page.locator('.choice-tools').waitFor();
                await choice.focus();
                await page.keyboard.down('Space');
                assert.ok(await focused(choice));
                assert.equal(await page.locator('.choice-tools').isVisible(), enhanced);
            } finally {
                resume();
            }
            await opening;
            await page.waitForLoadState('load');
            await page.locator('.choice-tools').waitFor();
            await page.keyboard.up('Space');
            assert.ok(await focused(choice));
            assert.ok(await choice.isChecked());
            assert.match(await page.locator('[data-choice-count]').innerText(), /1 left out · 1 unsaved/);
        });
    }

    dependencies.test('Release page choices filter, undo and recheck keep the typed redirects and real keyboard focus', async t => {
        const {page, button, link, unchanged, submit, initial} = await openRelease(t, dependencies, 320, true, fixture);
        await press(link('Choose pages'));
        const search = page.getByRole('searchbox', {name: 'Search page choices', exact: true});
        const filter = page.getByRole('combobox', {name: 'Filter choices', exact: true});
        const hidden = page.getByLabel('Leave out Study 2 (/work-1)');
        const rules = page.getByLabel('Same-site redirects');
        const report = page.locator('#release-page-review');
        const results = page.locator('.choice-list li:visible');
        const clear = button('Clear choice filters');
        await page.evaluate(() => document.documentElement.style.setProperty('font-size', '200%', 'important'));
        await fits(page);
        const included = hidden.locator('..').locator('.choice-keep');
        assert.equal(await included.evaluate(el => {
            const word = document.createRange();
            word.selectNodeContents(el);
            return word.getClientRects().length;
        }), 1, 'At double text size keep the short status together');
        await search.fill('/work-1');
        await search.press('Enter');
        assert.ok(await focused(hidden));
        await hidden.press('Space');
        await filter.selectOption('changes');
        assert.equal(await results.count(), 1);
        await hidden.press('Space');
        assert.ok(await focused(clear));
        assert.ok(await page.getByText('No pages match these filters.').isVisible());
        await press(clear);
        assert.ok(await focused(search));
        await filter.selectOption('hidden');
        assert.equal(await results.count(), 1);
        await search.fill('sTUDY');
        await search.press('ArrowDown');
        await hidden.press('Space');
        await rules.fill('/arrive -> /work-0');
        await press(button('Undo page choices'));
        assert.ok(await focused(hidden));
        assert.equal(await results.count(), initial.pages.length);
        assert.equal(await hidden.isChecked(), false);
        assert.equal(await rules.inputValue(), '/arrive -> /work-0');
        assert.ok(await button('Publish checked release').isDisabled());
        unchanged(await submit('Check page choices'));
        assert.ok(await report.isVisible());
        await hidden.press('Space');
        assert.ok(await report.isHidden());
        assert.ok(await page.locator('[data-choice-outdated]').isVisible());
        await press(button('Undo page choices'));
        assert.ok(await report.isVisible());
        await rules.fill('/arrive -> /work-1');
        assert.ok(await report.isHidden());
        unchanged(await submit('Check page choices'));
        assert.ok(await report.isVisible());
        assert.equal(await rules.inputValue(), '/arrive -> /work-1');
    });

    dependencies.test('Release page choices check all inbound links, editable errors and redirect advice without saving', async t => {
        const {page, submit, unchanged} = await openRelease(t, dependencies, 390, false);
        const report = page.locator('#release-page-review');
        const suites = page.getByLabel('Leave out Guest suites (/suites)');
        await suites.press('Space');
        unchanged(await submit('Check page choices'));
        assert.match(await report.innerText(), /2 links need attention/);
        assert.equal(await report.locator('li').count(), 2);
        assert.match(await report.innerText(), /Explore our rooms/);
        assert.match(await report.innerText(), /Plan your stay/);
        assert.equal(await report.locator('a[target="_blank"][rel="noopener noreferrer"]').count(), 2);
        assert.equal(await suites.isChecked(), true);
        await fits(page);
        const rules = page.getByLabel('Same-site redirects');
        await rules.fill('/rooms -> /');
        unchanged(await submit('Check page choices'));
        assert.match(await report.innerText(), /No broken internal links found/);
        assert.match(await report.innerText(), /This address uses a proposed redirect/);
        assert.equal(await rules.inputValue(), '/rooms -> /');
    });

    dependencies.test('Release page choices locate the exact affected block and recover a filtered-out destination', async t => {
        const {page, initial, unchanged, submit, button} = await openRelease(t, dependencies, 768, true,
            {...fixture, fixtureAppointmentLink: true});
        const home = initial.pages.find(p => p.slug === '/');
        const contact = page.getByLabel('Leave out Contact (/contact)', {exact: true});
        await press(page.getByRole('link', {name: 'Choose pages', exact: true}));
        await contact.press('Space');
        assert.ok(await focused(contact));
        assert.ok(await contact.isChecked());
        unchanged(await submit('Check page choices'));
        const report = page.locator('#release-page-review');
        assert.match(await report.innerText(), /1 link needs attention/);
        assert.match(await report.innerText(), /Request a sitting/);
        const edit = report.getByRole('link', {name: 'Edit Studio in a new tab'});
        assert.equal(await edit.getAttribute('href'), pages + '/pages/' + home.id + '#design-2-link-' + home.current_revision_id);
        const search = page.getByRole('searchbox', {name: 'Search page choices'});
        await search.fill('prices');
        assert.equal(await contact.isVisible(), false);
        await press(report.getByRole('link', {name: 'Review left-out page /contact'}));
        assert.ok(await focused(contact));
        assert.ok(await contact.isChecked());
        assert.equal(await search.inputValue(), '');
        await contact.press('Space');
        assert.ok(await report.isHidden());
        unchanged(await submit('Check page choices'));
        assert.match(await report.innerText(), /No broken internal links found/);
        assert.equal(await button('Publish checked release').count(), 0);
    });

    dependencies.test('Release page choices never treat protected or unreadable drafts as a successful full scan', async t => {
        const call = dependencies.bridge(t);
        const before = await call({fixtureProtectedDrafts: true});
        const members = String(before.pages.find(p => p.slug === '/members').id);
        const unknown = String(before.pages.find(p => p.slug === '/incomplete').id);
        for (const omitted of [[], [members], [unknown], [members, unknown]]) {
            const result = await call({method: 'POST', path: release, form: {
                action: 'check_pages', revision: before.revision, _csrf: 'publication-fixture-token', redirects: '', omitted,
            }});
            assert.equal(result.status, 200);
            assert.doesNotMatch(result.body, /Private contents|Subscription prompt/);
            const report = result.body.split('id="release-page-review"')[1].split('</section>')[0];
            assert.ok(report.includes('2 of ' + (4 - omitted.length) + ' remaining pages scanned in full'));
            assert.equal(report.includes('Review Members'), !omitted.includes(members));
            assert.equal(report.includes('Review Incomplete'), !omitted.includes(unknown));
            assert.equal(report.includes('No broken internal links found'), omitted.length === 2);
            assert.equal(report.includes('Some pages could not be checked'), omitted.length < 2);
            assert.equal(result.audits, before.audits);
            assert.equal(result.revision, before.revision);
            assert.equal(result.selected, null);
        }
    });

    dependencies.test('Release page choices enforce owner, session, revision and page membership before returning results', async t => {
        const call = dependencies.bridge(t);
        const initial = await call(fixture);
        const check = async (form, data = {}, status = 409) => {
            const result = await call({method: 'POST', path: release, ...data, form: {
                _csrf: 'publication-fixture-token', action: 'check_pages', revision: initial.revision, redirects: '', ...form,
            }});
            assert.equal(result.status, status);
            assert.equal(result.selected.id, initial.selected.id);
            assert.equal(result.revision, initial.revision);
            assert.equal(result.audits, initial.audits);
            assert.doesNotMatch(result.body, /No broken internal links found/);
            return result.body;
        };
        const id = String(initial.pages.find(p => p.slug === '/work-1').id);
        assert.doesNotMatch(await check({}, {customer: 2}, 404), /Study 2|work-1|page-review/);
        assert.doesNotMatch(await check({}, {customer: null}, 302), /Study 2|work-1|page-review/);
        assert.match(await check({_csrf: 'expired'}), /Your session changed/);
        assert.match(await check({omitted: ['999']}), /Choose pages belonging to this website/);
        assert.match(await check({omitted: [id, id]}), /listed page choices/);
        assert.match(await check({omitted: [id], redirects: '/old -> /work-1'}), /does not end at a saved Builder page/);
        const stale = await check({revision: initial.revision - 1, omitted: [id]});
        assert.match(stale, /Another save changed this draft/);
        assert.doesNotMatch(stale, /value="(?:publish|save|check_pages)"/);
        const home = String(initial.pages.find(p => p.slug === '/').id);
        assert.match(await check({omitted: [home]}, {}, 200), /A homepage is required/);
        const inactive = await check({}, {active: false}, 403);
        assert.match(inactive, /Your website permissions changed/);
        assert.doesNotMatch(inactive, /Study 2|page-review/);
    });
}
