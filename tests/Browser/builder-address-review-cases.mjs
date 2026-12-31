import assert from 'node:assert/strict';
import { test } from 'node:test';

export function registerAddressReviewCases({ environment, origin, base }) {
    for (const [width, scripts] of [[320, false], [1200, true]]) {
        test(`Review a moved page and stage its redirect before saving ${width}px`, async t => {
            const {page, fixture, posts} = await environment(t, width, scripts ? 'dark' : 'light', scripts);
            const path = base + '/releases';
            const button = name => page.getByRole('button', {name, exact: true});
            const request = async (target, status = 200) => {
                const [response] = await Promise.all([
                    page.waitForNavigation({waitUntil: 'domcontentloaded'}), target.press('Enter'),
                ]);
                assert.equal(response.status(), status);
                assert.equal(response.request().method(), 'POST');
                return posts.at(-1);
            };
            const fits = async () => assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
            const publish = async () => {
                await page.getByLabel('I approve selecting this reviewed release.').press('Space');
                return request(button('Publish checked release'));
            };
            const rules = page.getByLabel('Same-site redirects', {exact: true});
            await page.goto(origin + path);
            assert.equal(await page.getByRole('link', {name: /Compare wording/}).count(), 0);
            const selected = await publish();
            assert.ok(selected.selectedId);
            assert.equal(await page.getByRole('link', {name: 'View launch checklist'}).getAttribute('href'), '/services/10#site-health');

            await page.goto(origin + base + '/pages/2');
            await page.locator('[name="slug"]').fill('/visit');
            const previousRevision = await page.locator('[name=access_revision]').inputValue();
            const pageUrl = origin + base + '/pages/2';
            const changesSaved = page.waitForResponse(response =>
                response.request().method() === 'POST' && response.url() === pageUrl);
            const save = () => page.locator('#builder-save-button').press('Enter');
            if (scripts) {
                const [response] = await Promise.all([changesSaved, save()]);
                assert.ok([200, 302, 303].includes(response.status()));
                await page.waitForFunction(previous => {
                    const input = document.querySelector('[name=access_revision]');
                    return input && input.value !== previous;
                }, previousRevision);
            } else {
                // The fixture exposes the PHP redirect as an empty POST page with a Refresh header.
                // Wait for the resulting GET and the revision in its rendered form, not the POST page.
                const [transport, editor] = await Promise.all([
                    changesSaved, page.waitForResponse(response =>
                        response.request().isNavigationRequest() && response.request().method() === 'GET'
                        && response.url() === pageUrl), save(),
                ]);
                assert.equal(transport.status(), 200);
                const write = posts.at(-1);
                assert.ok([302, 303].includes(write.status), 'native save returns a PHP redirect');
                assert.equal(new URL(write.headers.Location, pageUrl).href, pageUrl);
                assert.equal(editor.status(), 200);
                assert.match(previousRevision, /^\d+$/);
                const revision = page.locator('input[name="access_revision"]:not([value="' + previousRevision + '"])');
                await revision.waitFor({state: 'attached'});
                assert.notEqual(await revision.inputValue(), previousRevision);
            }
            assert.equal(await page.locator('[name="slug"]').inputValue(), '/visit');
            await page.goto(origin + path);
            await page.getByText('1 previous address has no destination').waitFor();
            const rows = page.locator('#release-page-list li');
            assert.equal(await rows.count(), 2);
            const wording = rows.getByRole('link', {name: 'Compare wording for Contact (new tab)'});
            assert.equal(await rows.getByRole('link', {name: /Compare wording/}).count(), 1);
            assert.equal(await wording.getAttribute('rel'), 'noopener noreferrer');
            const writes = posts.length;
            const [comparison] = await Promise.all([page.waitForEvent('popup'), wording.press('Enter')]);
            await comparison.getByRole('heading', {name: 'Compare wording', exact: true}).waitFor();
            assert.equal(new URL(comparison.url()).searchParams.get('compare'), '2');
            const back = comparison.getByRole('link', {name: 'Back to publish review'});
            assert.equal(await back.getAttribute('href'), path + '#release-page-2');
            assert.equal(await comparison.getByRole('navigation', {name: 'Private previews'}).getByRole('link').count(), 2);
            assert.ok(await comparison.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
            await comparison.close();
            assert.equal(posts.length, writes);
            await fits();
            await page.getByRole('checkbox', {name: 'Show changed pages only'}).press('Space');
            assert.deepEqual(await rows.locator('strong:visible').allTextContents(), ['Contact']);
            await page.getByRole('link', {name: 'Review address changes'}).press('Enter');
            assert.equal(await page.evaluate(() => document.activeElement.id), 'release-addresses');
            const before = await fixture({path});
            const move = button('Draft redirect from /contact to /visit');
            await fits();
            await rules.fill('/earlier -> /');
            const staged = await request(move);
            assert.equal(staged.revision, before.revision);
            assert.equal(staged.audits, before.audits);
            assert.equal(staged.selectedId, selected.selectedId);
            assert.equal(await rules.inputValue(), '/earlier -> /\n/contact -> /visit');
            assert.equal(await button('Publish checked release').count(), 0);
            const redirected = await request(button('Save redirect draft'));
            assert.equal(redirected.revision, before.revision + 1);
            assert.equal(redirected.selectedId, selected.selectedId);
            assert.equal(await move.count(), 0);
            assert.match(await page.locator('.release-address-list').innerText(), /Redirects to \/visit/);
            const next = await publish();
            assert.notEqual(next.selectedId, selected.selectedId);
            assert.equal(await rows.getByRole('link', {name: /Compare wording/}).count(), 0);
            await page.getByRole('link', {name: 'Edit redirect draft'}).press('Enter');
            await rules.fill('/contact -> /visit');
            const missing = await request(button('Save redirect draft'));
            assert.equal(missing.selectedId, next.selectedId);
            assert.match(await page.locator('.release-address-list').innerText(), /\/earlier\s+Previously redirected to \/\s+No destination/);
            assert.equal(await page.locator('.release-review-select .release-impact').count(), 1);
            assert.equal(await page.getByText('Show changed pages only').count(), 0);
            await fits();
        });

        test(`A redirect conflict preserves both copies without upgrading the old form ${width}px`, async t => {
            const {page, fixture, posts} = await environment(t, width, scripts ? 'dark' : 'light', scripts);
            const path = base + '/releases';
            await page.goto(origin + path);
            const editor = page.locator('#release-edit');
            const revision = await editor.locator('input[name=revision]').inputValue();
            await page.locator('#redirect-draft-options > summary').press('Enter');
            await page.locator('#redirect-rules').fill('/older -> /');
            const saved = await fixture({path, method:'POST', form:{
                _csrf:'authoring-release-token', action:'save', revision, redirects:'/newer -> /contact',
            }});
            assert.equal(saved.status, 200);
            const [conflict] = await Promise.all([page.waitForNavigation(), page.getByRole('button', {name:'Save redirect draft'}).press('Enter')]);
            assert.equal(conflict.status(), 409);
            assert.equal(await editor.locator('input[name=revision]').inputValue(), revision);
            const retained = page.getByLabel('Your unsaved redirects');
            assert.equal(await retained.inputValue(), '/older -> /');
            assert.equal(await retained.isEditable(), false);
            assert.equal(await editor.locator('pre').innerText(), '/newer -> /contact');
            assert.equal(await editor.getByRole('button').count(), 0);
            assert.equal(await page.locator('.release-review-select').count(), 0);
            const reopened = page.waitForEvent('popup');
            await editor.getByRole('link', {name: 'Open latest draft in a new tab'}).press('Enter');
            const latest = await reopened;
            // A popup can expose an attached textarea before its text has
            // been parsed. Read the actual saved form, not the partial document.
            await latest.waitForURL(origin + path + '#redirect-draft', {waitUntil: 'domcontentloaded'});
            assert.equal(await latest.locator('#release-edit input[name=revision]').inputValue(), String(saved.revision));
            assert.equal(await latest.getByLabel('Same-site redirects').inputValue(), '/newer -> /contact');
            assert.equal(await retained.inputValue(), '/older -> /');
            assert.equal(posts.length, 1);
            const after = await fixture({path});
            assert.equal(after.audits, saved.audits);
            assert.equal(after.revision, saved.revision);
            assert.equal(after.selectedId, null);
            assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
        });
    }
}
