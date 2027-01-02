import assert from 'node:assert/strict';
import {test} from 'node:test';
import {environment, fits} from './media-workspace-environment.mjs';

const builder = '/services/10/builder';
const cancel = (id, service = 10) => '/services/' + service + '/builder/imports/' + id + '/cancel';
const pullState = (control, record) => control({op: 'import-state', ...record});
const post = (context, origin, record, token, service = 10, extra = {}) =>
    context.request.post(origin + cancel(record.id, service), {form: {_csrf: token, ...extra}, maxRedirects: 0});

test('cancel Builder import by keyboard before a worker and retain the synthetic source and history', {timeout: 40000}, async t => {
    const {page, context, control, origin, csrf} = await environment(t, {
        javaScriptEnabled: false, viewport: {width: 320, height: 760},
    });
    const record = await control({op: 'import-seed'});
    const before = await pullState(control, record);
    assert.equal(before.import.status, 'queued');
    assert.equal(before.queue.status, 'queued');
    const token = await csrf();
    const invalid = await post(context, origin, record, 'no-route-csrf');
    assert.equal(invalid.status(), 403, (await invalid.text()).slice(0, 240));
    assert.deepEqual(await pullState(control, record), before);
    const wrong = await post(context, origin, record, token, 11);
    assert.equal(wrong.status(), 404);
    assert.deepEqual(await pullState(control, record), before);
    assert.equal((await page.goto(origin + builder)).status(), 200);
    const tools = page.getByText('Site tools: settings, media and starters', {exact: true});
    await tools.focus();
    await tools.press('Enter');
    const button = page.getByRole('button', {name: 'Cancel queued import: Synthetic builder export.html', exact: true});
    await button.focus();
    assert.equal(await button.evaluate(x => document.activeElement === x), true);
    const [confirmed] = await Promise.all([
        page.waitForResponse(r => new URL(r.url()).pathname === cancel(record.id) && r.request().method() === 'POST'),
        button.press('Enter'),
    ]);
    assert.equal(confirmed.status(), 303);
    await page.getByText('This upload was cancelled before processing.', {exact: false}).waitFor();
    assert.equal(await button.count(), 0);
    await fits(page);
    const after = await pullState(control, record);
    assert.equal(after.import.status, 'cancelled');
    assert.equal(after.import.stage, 'cancelled');
    assert.equal(after.import.started_at, null);
    assert.equal(after.queue.status, 'cancelled');
    assert.equal(Number(after.queue.attempts), 0);
    assert.equal(Number(after.import.imported_pages), 0);
    assert.equal(after.source, before.source);
    assert.equal(after.cancelAudits, before.cancelAudits + 1);
    assert.equal(after.cancelEvents, before.cancelEvents + 1);
    assert.deepEqual(after.ambient, before.ambient);
    assert.equal(await control({op: 'import-claim'}), null);
    assert.equal(await control({op: 'import-late-callback', id: record.id}), true);
    assert.equal((await post(context, origin, record, token)).status(), 303);
    assert.deepEqual(await pullState(control, record), after);
});

test('cancel Builder import refuses foreign, swapped, collating, duplicate and retried queue claims; rollback is atomic', {timeout: 40000}, async t => {
    const {context, control, origin, login, csrf} = await environment(t);
    const token = await csrf();
    const foreign = await control({op: 'import-seed', service: 12});
    const foreignBefore = await pullState(control, foreign);
    const blocked = await post(context, origin, foreign, token, 12, {customer_id: '2', website_id: '22'});
    assert.equal(blocked.status(), 404, (await blocked.text()).slice(0, 240));
    assert.deepEqual(await pullState(control, foreign), foreignBefore);
    for (const variant of ['swapped', 'case-forged', 'type-forged', 'duplicate', 'retry']) {
        const record = await control({op: 'import-seed', variant});
        const before = await pullState(control, record);
        const refused = await post(context, origin, record, token, 10, {job_id: String(foreign.job)});
        assert.equal(refused.status(), 303);
        assert.deepEqual(await pullState(control, record), before, variant);
    }
    const record = await control({op: 'import-seed'});
    const before = await pullState(control, record);
    await control({op: 'audit-fault', enabled: true});
    const failed = await post(context, origin, record, token);
    assert.equal(failed.status(), 503);
    assert.deepEqual(await pullState(control, record), before);
    await control({op: 'audit-fault', enabled: false});
    await login('media-admin@example.test');
    assert.equal((await post(context, origin, record, token)).status(), 403);
    assert.deepEqual(await pullState(control, record), before);
    await context.clearCookies();
    assert.equal((await post(context, origin, record, token)).status(), 302);
    assert.deepEqual(await pullState(control, record), before);
});

if (process.env.SITECRITTER_MEDIA_MYSQL === '1') for (const first of ['worker', 'cancel']) {
    test('cancel Builder import competes with a real MariaDB worker claim, ' + first + ' waiting first', {timeout: 40000}, async t => {
        const {context, control, origin, csrf, ready} = await environment(t);
        assert.equal(ready.database, 'mysql');
        const record = await control({op: 'import-seed'});
        const before = await pullState(control, record);
        const token = await csrf();
        assert.equal(await control({op: 'import-hold-queue', id: record.job}), true);
        let pending;
        for (const side of first === 'worker' ? ['worker', 'cancel'] : ['cancel', 'worker']) {
            if (side === 'worker') assert.equal(await control({op: 'import-start-worker'}), true);
            else pending = post(context, origin, record, token);
            assert.equal(await control({op: 'import-wait', side}), true);
        }
        assert.equal(await control({op: 'import-release-queue'}), true);
        const response = await pending;
        const claimed = await control({op: 'import-finish-worker'});
        const after = await pullState(control, record);
        assert.ok([303,503].includes(response.status()), 'unexpected cancellation response: ' + response.status());
        assert.equal(after.source, before.source);
        assert.deepEqual(after.ambient, before.ambient);
        if (claimed === record.job) {
            assert.equal(after.queue.status, 'running');
            assert.equal(Number(after.queue.attempts), 1);
            assert.equal(after.import.status, 'queued');
            assert.equal(after.cancelAudits, before.cancelAudits);
            assert.equal(after.cancelEvents, before.cancelEvents);
        } else {
            assert.equal(claimed, null);
            assert.equal(response.status(), 303);
            assert.equal(after.queue.status, 'cancelled');
            assert.equal(after.import.status, 'cancelled');
            assert.equal(after.cancelAudits, before.cancelAudits + 1);
            assert.equal(after.cancelEvents, before.cancelEvents + 1);
        }
        assert.equal((await post(context, origin, record, token)).status(), 303);
        assert.deepEqual(await pullState(control, record), after);
    });
}

test('Builder import labels supported HTML exports and refuses backup archives without touching drafts', {timeout: 40000}, async t => {
    const {page, control, origin} = await environment(t, {
        javaScriptEnabled: false, viewport: {width: 320, height: 760}, colorScheme: 'dark',
    });
    const archive = Buffer.from(await control({op: 'import-prepare-format'}), 'base64');
    const snapshot = () => control({op: 'import-format-state'});
    const before = await snapshot();
    assert.equal(before.imports.length, 0);
    assert.ok(before.pages.length > 0 && before.revisions.length > 0);
    const openTools = async () => {
        const tools = page.getByText('Site tools: settings, media and starters', {exact: true});
        await tools.focus();
        await tools.press('Enter');
    };
    const file = page.getByLabel('Upload site export');
    assert.equal((await page.goto(origin + builder)).status(), 200);
    await openTools();
    for (const needle of [/index\.html or index\.htm/, /empty, unpublished Builder site/, /Site\.pro Backup\/Restore archives are not HTML exports/, /\.sitecritter project files need a separate importer/]) {
        assert.match(await page.locator('#builder-import-file-help').innerText(), needle);
    }
    assert.equal(await file.getAttribute('aria-describedby'), 'builder-import-file-help');
    await fits(page);
    const submit = async (name, mimeType) => {
        await file.setInputFiles({name, mimeType, buffer: archive});
        const approval = page.getByRole('checkbox', {name: 'Replace my saved drafts with this import'});
        assert.equal(await approval.isChecked(), false);
        assert.equal(await approval.evaluate(control => control.validity.valueMissing), true);
        await approval.press('Space');
        assert.ok(await approval.isChecked());
        const button = page.getByRole('button', {name: 'Queue import', exact: true});
        await button.focus();
        assert.equal(await button.evaluate(x => document.activeElement === x), true);
        const [response] = await Promise.all([
            page.waitForResponse(r => new URL(r.url()).pathname === builder + '/imports' && r.request().method() === 'POST'),
            button.press('Enter'),
        ]);
        assert.equal(response.status(), 302);
        await page.waitForLoadState();
    };
    await submit('synthetic-project.sitecritter', 'application/zip');
    await page.getByText('This form cannot import editable .sitecritter project files. They need a separate importer.', {exact: false}).waitFor();
    assert.deepEqual(await snapshot(), before);
    await openTools();
    await submit('synthetic-vendor-backup.zip', 'application/zip');
    const queued = await snapshot();
    assert.equal(queued.imports.length, 1);
    assert.equal(queued.imports[0].status, 'queued');
    assert.match(await control({op: 'import-process-format'}), /No importable pages were found.*index\.html or index\.htm.*Site\.pro Backup\/Restore/);
    await page.reload();
    await openTools();
    await page.getByText('No importable pages were found in this ZIP.', {exact: false}).waitFor();
    const after = await snapshot();
    assert.equal(after.imports[0].status, 'failed');
    assert.equal(Number(after.imports[0].imported_pages), 0);
    assert.deepEqual(after.pages, before.pages);
    assert.deepEqual(after.revisions, before.revisions);
    assert.deepEqual(after.sites, before.sites);
    await fits(page);
});

for (const [width, scripts] of [[320, false], [1200, true]]) {
    test('Review a site import and keep a later page edit at ' + width + 'px', {timeout: 40000}, async t => {
        const {page, context, control, origin, csrf} = await environment(t, {
            javaScriptEnabled: scripts, viewport: {width, height: 850}, colorScheme: scripts ? 'light' : 'dark',
        });
        await control({op: 'import-prepare-format'});
        const snapshot = () => control({op: 'import-format-state'});
        const before = await snapshot();
        const upload = {
            name: 'studio.json', mimeType: 'application/json',
            buffer: Buffer.from(JSON.stringify({pages: [{title: 'New studio', slug: '/', content: 'Studio introduction'}]})),
        };
        const review = page.getByRole('checkbox', {name: 'Replace my saved drafts with this import'});
        const tools = () => page.locator('#builder-tools').press('Enter');
        const file = page.getByLabel('Upload site export');
        const open = async () => {
            assert.equal((await page.goto(origin + builder)).status(), 200);
            await tools();
            await review.waitFor();
            assert.equal(await review.isChecked(), false);
        };
        await open();
        const project = page.getByRole('link', {name: 'Check a .sitecritter project'});
        assert.equal(await project.count(), 0);
        const token = await csrf();
        for (const approval of ['', 'a'.repeat(64)]) {
            const refused = await context.request.post(origin + builder + '/imports', {
                multipart: {_csrf: token, replace_drafts: approval, import_file: upload}, maxRedirects: 0,
            });
            assert.equal(refused.status(), 302);
            assert.deepEqual(await snapshot(), before);
        }
        await open();
        await page.getByText('Review the current drafts and confirm replacement', {exact: false}).waitFor();
        await page.getByText('The saved pages or site settings changed', {exact: false}).waitFor();
        await review.evaluate(el => el.scrollIntoView({block: 'center'}));
        await page.evaluate(() => {document.documentElement.style.fontSize = '200%';});
        for (const item of [review.locator('..'), file, page.getByRole('button', {name: 'Queue import'})]) {
            const bounds = await item.evaluate(el => {
                const {left, right, width} = el.getBoundingClientRect();
                return {tag: el.tagName, left, right, width, viewport: innerWidth, content: el.scrollWidth, box: el.clientWidth};
            });
            assert.ok(bounds.left >= -1 && bounds.right <= bounds.viewport + 1 && bounds.width > 0
                && bounds.content <= bounds.box + 1, JSON.stringify(bounds));
        }
        await fits(page);
        // Overflow wrapping can hide a two-letter column without causing horizontal scroll.
        if (width === 320) {
            for (const label of [review.locator('..').locator('span'), page.getByRole('link', {name: 'Download options'})]) {
                const fragments = await label.evaluate(el => {
                    const text = el.firstChild;
                    const range = document.createRange();
                    return [...text.textContent.matchAll(/\S+/g)].filter(word => {
                        range.setStart(text, word.index);
                        range.setEnd(text, word.index + word[0].length);
                        return range.getClientRects().length > 1;
                    }).map(word => word[0]);
                });
                assert.deepEqual(fragments, []);
            }
        }
        const font = page.locator('#settings-font_pair');
        assert.ok(await font.evaluate(el => el.parentElement.scrollWidth <= el.parentElement.clientWidth + 1));
        const chooserEvent = page.waitForEvent('filechooser');
        await file.focus();
        assert.ok(await file.evaluate(el => el === document.activeElement));
        await file.press('Enter');
        const chooser = await chooserEvent;
        assert.equal(chooser.isMultiple(), false);
        await chooser.setFiles(upload);
        assert.equal(await file.evaluate(el => el.files[0].name), 'studio.json');
        assert.ok(await file.evaluate(el => {
            const rect = el.getBoundingClientRect();
            return rect.left >= 0 && rect.right <= innerWidth + 1 && rect.height >= 44
                && parseFloat(getComputedStyle(el).fontSize) >= 28 && el.parentElement.scrollWidth <= el.parentElement.clientWidth + 1;
        }));
        await review.press('Space');
        assert.ok(await review.isChecked());
        const response = page.waitForResponse(r => r.url() === origin + builder + '/imports' && r.request().method() === 'POST');
        await page.getByRole('button', {name: 'Queue import', exact: true}).press('Enter');
        assert.equal((await response).status(), 302);
        await page.getByText('Import source uploaded and queued for processing.', {exact: false}).waitFor();
        await page.getByRole('link', {name: 'Import history · Queued'}).press('Enter');
        const history = page.getByRole('region', {name: 'Import history'});
        await history.getByText('Waiting to start').waitFor();
        assert.ok(await page.locator('.builder-tools-panel').evaluate(el => el.open));
        assert.ok(await history.getByRole('button', {name: 'Cancel queued import: studio.json'}).isVisible());
        assert.equal(new URL(page.url()).hash, '#builder-import-history');
        const queued = await snapshot();
        assert.equal(queued.imports.length, 1);
        assert.equal(queued.imports[0].status, 'queued');
        assert.deepEqual(queued.pages, before.pages);
        assert.equal(await control({op: 'import-edit-while-waiting'}), true);
        const edited = await snapshot();
        assert.notDeepEqual(edited.revisions, before.revisions);
        assert.match(await control({op: 'import-process-format'}), /saved pages or site settings changed/);
        const held = await snapshot();
        assert.equal(held.imports[0].status, 'failed');
        assert.equal(Number(held.imports[0].imported_pages), 0);
        assert.deepEqual(held.pages, edited.pages);
        assert.deepEqual(held.revisions, edited.revisions);
        const reloaded = page.waitForResponse(r => new URL(r.url()).pathname === builder
            && new URL(r.url()).searchParams.get('imports') === 'history' && r.request().method() === 'GET');
        await history.getByRole('button', {name: 'Refresh status'}).press('Enter');
        assert.equal((await reloaded).status(), 200);
        await history.getByText('No pages were replaced.', {exact: false}).waitFor();
        await page.waitForFunction(() => document.activeElement?.id === 'builder-import-history');
        const refreshed = page.waitForResponse(r => new URL(r.url()).pathname === builder
            && new URL(r.url()).searchParams.get('imports') === 'history' && r.request().method() === 'GET');
        await history.getByRole('button', {name: 'Refresh status'}).press('Enter');
        assert.equal((await refreshed).status(), 200);
        await history.getByText('No pages were replaced.', {exact: false}).waitFor();
        await page.waitForFunction(() => document.activeElement?.id === 'builder-import-history');
        await page.evaluate(() => {document.documentElement.style.fontSize = '200%';});
        await fits(page);
        assert.ok(await history.evaluate(el => el.scrollWidth <= el.clientWidth + 1));
        assert.ok(await page.getByRole('link', {name: 'Import history · Needs attention'}).isVisible());
        assert.equal(await history.getByRole('button', {name: /^Cancel queued/}).count(), 0);
        await history.getByRole('link', {name: 'Review import options'}).press('Enter');
        await page.waitForURL(origin + builder + '?imports=history#builder-import');
        assert.equal(await review.isChecked(), false);
        await page.getByRole('link', {name: 'Review pages', exact: true}).press('Enter');
        await page.waitForURL(origin + builder + '?imports=history#builder-pages');
        assert.ok(await page.locator('#builder-pages').getByText('Hours revised after upload', {exact: false}).first().isVisible());
    });
}

test('A new Builder owner checks an editable project from Site import without approving a replacement', {timeout: 40000}, async t => {
    const {page, control, origin} = await environment(t, {
        javaScriptEnabled: false, viewport: {width: 320, height: 840}, colorScheme: 'dark',
    });
    const bytes = Buffer.from(await control({op: 'project-setup'}), 'base64');
    const root = origin + '/services/13/builder';
    const before = await control({op: 'project-target-state'});
    assert.equal((await page.goto(root)).status(), 200);
    await page.locator('#builder-tools').press('Enter');
    assert.equal(await page.locator('[name="replace_drafts"]').count(), 0);
    const project = page.getByRole('link', {name: 'Check a .sitecritter project'});
    await project.press('Enter');
    await page.waitForURL(root + '/project-preview');
    await page.getByLabel('SiteCritter project file', {exact: true}).setInputFiles({
        name: 'studio.sitecritter', mimeType: 'application/zip', buffer: bytes,
    });
    const response = page.waitForResponse(r => r.url() === root + '/project-preview' && r.request().method() === 'POST');
    await page.getByRole('button', {name: 'Check project', exact: true}).press('Enter');
    assert.equal((await response).status(), 200);
    await page.getByRole('heading', {name: 'Check another file'}).waitFor();
    await page.getByRole('region', {name: 'Project checked', exact: true})
        .getByText('Nothing was imported or published.', {exact: false}).waitFor();
    assert.deepEqual(await control({op: 'project-target-state'}), before);
});

test('Review a site import in the page editor and retire its shortcut after saving', {timeout: 40000}, async t => {
    const {page, context, control, origin, login} = await environment(t, {
        javaScriptEnabled: false, viewport: {width: 390, height: 844}, colorScheme: 'dark',
    });
    await control({op: 'import-prepare-format'});
    assert.equal((await page.goto(origin + builder)).status(), 200);
    await page.locator('#builder-tools').press('Enter');
    const details = page.getByText('File limits and what transfers', {exact: true});
    await details.press('Enter');
    assert.match(await details.locator('..').innerText(), /32 MB for ZIP/);
    await page.getByLabel('Upload site export').setInputFiles({
        name: 'workshop.json', mimeType: 'application/json',
        buffer: Buffer.from(JSON.stringify({pages: [
            {title: 'Winter workshop', slug: '/', content: 'Learn to throw your first bowl.'},
            {title: 'Schedule', slug: '/classes', content: 'See upcoming sessions.'},
        ]})),
    });
    await page.getByRole('checkbox', {name: 'Replace my saved drafts with this import'}).press('Space');
    await page.getByRole('button', {name: 'Queue import', exact: true}).press('Enter');
    await page.getByRole('link', {name: 'Import history · Queued'}).press('Enter');
    const history = page.getByRole('region', {name: 'Import history'});
    await history.getByText('Waiting to start').waitFor();
    assert.equal(await control({op: 'import-process-format'}), null);
    const imported = await control({op: 'import-format-state'});
    const current = imported.pages.filter(row => Number(row.website_id) === 20);
    assert.equal(current.length, 2);
    const front = current.find(row => row.title === 'Winter workshop');
    assert.ok(front && Number(front.is_homepage) === 1 && !front.published_revision_id);
    assert.equal(imported.imports[0].status, 'completed');
    await history.getByRole('button', {name: 'Refresh status'}).press('Enter');
    await history.getByText('Pages imported: 2').waitFor({timeout: 4500});
    const links = history.getByRole('link', {name: /Edit imported draft/});
    assert.equal(await links.count(), 2, await history.innerText());
    const first = links.filter({hasText: 'Winter workshop'});
    const edit = builder + '/pages/' + front.id;
    assert.equal(await first.getAttribute('href'), edit);
    await fits(page);
    const opened = page.waitForResponse(r => r.url() === origin + edit && r.request().method() === 'GET');
    await first.press('Enter');
    assert.equal((await opened).status(), 200);
    const title = page.locator('#builder-editor-form [name="title"]');
    assert.equal(await title.inputValue({timeout: 4000}), 'Winter workshop');
    await title.fill('Winter pottery workshop', {timeout: 4000});
    const saved = page.waitForResponse(r => r.request().method() === 'POST' && r.url().includes('/builder/pages/'));
    await page.locator('#builder-save-button').press('Enter');
    const response = await saved;
    assert.equal(response.status(), 302);
    assert.equal(response.headers().location, edit);
    await page.locator('#builder-editor-form [name="title"][value="Winter pottery workshop"]').waitFor({state: 'attached'});
    const after = await control({op: 'import-format-state'});
    const updated = after.pages.find(row => row.id === front.id);
    assert.equal(updated.title, 'Winter pottery workshop');
    assert.notEqual(updated.current_revision_id, front.current_revision_id);
    assert.equal(updated.published_revision_id, null);
    assert.equal((await page.goto(origin + builder + '?imports=history')).status(), 200);
    assert.equal(await links.count(), 1);
    assert.match(await links.innerText(), /Schedule/);
    assert.equal(await first.count(), 0);
    await login('other-media-owner@example.test');
    const service = '/services/10';
    for (const [path, target] of [[edit, builder], [builder + '?imports=history', service], [service, '/dashboard']]) {
        const denied = await context.request.get(origin + path, {maxRedirects: 0});
        assert.equal(denied.status(), 302);
        assert.equal(denied.headers().location, target);
        assert.doesNotMatch(await denied.text(), /Winter pottery|workshop\.json|upcoming sessions/);
    }
    assert.deepEqual(await control({op: 'import-format-state'}), after);
});

for (const [width, scripts] of [[320, false], [1200, true]]) {
    test('Review a site import without changing any drafts or queueing files at ' + width + 'px', {timeout: 40000}, async t => {
        const {page, context, control, origin, csrf} = await environment(t, {
            javaScriptEnabled: scripts, viewport: {width, height: 840}, colorScheme: scripts ? 'light' : 'dark',
        });
        const archive = Buffer.from(await control({op: 'import-prepare-format'}), 'base64');
        const snapshot = () => control({op: 'import-format-state'});
        const before = await snapshot();
        const start = origin + builder;
        const endpoint = start + '/imports/check';
        const upload = {
            name: 'studio.json', mimeType: 'application/json',
            buffer: Buffer.from(JSON.stringify({pages: [
                {title: 'Ceramics studio', slug: '/', content: 'Private copy stays out of this report.'},
                {title: 'Throwing classes', slug: '/classes', content: 'Call the studio.'},
            ]})),
        };
        const token = await csrf();
        const form = {import_file: upload, _csrf: token};
        for (const [destination, data, status] of [
            [endpoint, {...form, _csrf: 'invalid'}, 403],
            [endpoint.replace('/10/', '/12/'), form, 404],
        ]) {
            const denied = await context.request.post(destination, {multipart: data, maxRedirects: 0});
            assert.equal(denied.status(), status);
            assert.doesNotMatch(await denied.text(), /studio|Throwing|Private copy/);
        }
        const fallback = await context.request.post(start + '/imports', {multipart: {...form, check_file: '1'}, maxRedirects: 0});
        assert.equal(fallback.status(), 200);
        assert.match(await fallback.text(), /2 pages found/);
        const backup = await context.request.post(endpoint, {multipart: {
            ...form, import_file: {name: 'archive.zip', mimeType: 'application/zip', buffer: archive},
        }});
        assert.equal(backup.status(), 200);
        assert.match(await backup.text(), /ZIP contents unverified/);
        assert.match(await backup.text(), /Site.pro backups cannot be imported/);
        assert.doesNotMatch(await backup.text(), /pages found|restore\.json|synthetic-vendor/);
        const malformed = await context.request.post(endpoint, {multipart: {
            ...form, import_file: {name: 'bad.zip', mimeType: 'application/zip', buffer: Buffer.from('Invalid ZIP')},
        }});
        assert.equal(malformed.status(), 422);
        assert.match(await malformed.text(), /Unable to open ZIP import source/);
        assert.equal((await page.goto(start)).status(), 200);
        await page.locator('#builder-tools').press('Enter');
        const file = page.getByLabel('Upload site export');
        const review = page.getByRole('checkbox', {name: 'Replace my saved drafts with this import'});
        const check = page.getByRole('button', {name: 'Check file', exact: true});
        await file.setInputFiles(upload);
        assert.equal(await review.isChecked(), false);
        const checked = page.waitForResponse(r => r.url() === endpoint && r.request().method() === 'POST');
        await check.press('Enter');
        const reply = await checked;
        assert.equal(reply.status(), 200);
        assert.match(reply.headers()['cache-control'], /private, no-store/);
        assert.doesNotMatch(await reply.text(), /Private copy stays/);
        await page.getByText('2 pages found', {exact: true}).waitFor({timeout: 4000});
        await page.getByText('Throwing classes · /classes', {exact: true}).waitFor();
        await page.evaluate(() => {document.documentElement.style.fontSize = '200%';});
        await fits(page);
        if (scripts) {
            const result = page.locator('[data-check-result]');
            assert.equal(page.url(), start);
            assert.equal(await file.evaluate(el => el.files[0].name), 'studio.json');
            assert.ok(await check.evaluate(el => el === document.activeElement));
            await review.press('Space');
            assert.ok(await review.isChecked());
            await file.setInputFiles({...upload, name: 'saved.json', buffer: Buffer.from(JSON.stringify({
                format: 'sitecritter-builder-content', version: 1, pages: [],
            }))});
            assert.equal(await result.innerText(), '');
            assert.equal(await review.isChecked(), false);
            await check.press('Enter');
            await result.getByText('Saved content JSON is a reference copy.', {exact: false}).waitFor();
            assert.equal(await review.isChecked(), false);
            await fits(page);

            // A delayed response for a prior selection must not describe the new file.
            let resume;
            const delayed = new Promise(resolve => {resume = resolve;});
            await page.route(endpoint, async route => {
                await delayed;
                await route.fulfill({json: {heading: 'Old report', note: 'Wrong upload', paths: []}});
            }, {times: 1});
            await file.setInputFiles(upload);
            const started = page.waitForRequest(endpoint);
            await check.press('Enter');
            await started;
            const queue = page.getByRole('button', {name: 'Queue import', exact: true});
            try {
                assert.equal(await queue.isEnabled(), false);
                assert.match(await result.innerText(), /Checking your file/);
                await file.setInputFiles({...upload, name: 'changed.json'});
                assert.equal(await result.innerText(), '');
                assert.equal(await queue.isEnabled(), true);
            } finally {
                resume();
            }
            await check.press('Enter');
            await result.getByText('2 pages found', {exact: true}).waitFor({timeout: 4000});
            assert.doesNotMatch(await result.innerText(), /Old report|Wrong upload/);
        } else {
            assert.equal(page.url(), endpoint);
            await page.getByRole('link', {name: 'Back to site import'}).press('Enter');
            await page.waitForURL(start + '?imports=check#builder-import');
            assert.ok(await file.isVisible());
            assert.equal(await review.isChecked(), false);
        }
        assert.deepEqual(await snapshot(), before);
    });
}

test('Review a site import for a fresh website and follow the same nested addresses into draft pages', {timeout: 40000}, async t => {
    const {page, control, origin} = await environment(t, {
        viewport: {width: 320, height: 844}, colorScheme: 'dark',
    });
    await control({op: 'project-setup'});
    await control({op: 'import-prepare-format'});
    const file = {name: 'winter.zip', mimeType: 'application/zip',
        buffer: Buffer.from(await control({op: 'import-prepare-pages'}), 'base64')};
    const snapshot = () => control({op: 'import-format-state'});
    const before = await snapshot();
    const select = async path => {
        assert.equal((await page.goto(origin + path)).status(), 200);
        await page.locator('#builder-tools').press('Enter');
        await page.getByLabel('Upload site export').setInputFiles(file);
        await page.getByRole('button', {name: 'Check file', exact: true}).press('Enter');
    };
    const result = page.locator('[data-check-result]');
    await select(builder);
    await result.getByText('Import an HTML ZIP into an empty Builder website.', {exact: false}).waitFor();
    const fresh = '/services/13/builder';
    await select(fresh);
    await result.getByText('2 pages found', {exact: true}).waitFor();
    assert.deepEqual(await result.locator('li').allTextContents(), ['/', '/classes']);
    assert.doesNotMatch(await result.innerText(), /Winter studio|First bowl|winter\//);
    assert.equal(await page.locator('[name="replace_drafts"]').count(), 0);
    assert.deepEqual(await snapshot(), before);
    await fits(page);
    await page.getByRole('button', {name: 'Queue import', exact: true}).press('Enter');
    await page.getByRole('link', {name: 'Import history · Queued'}).press('Enter');
    const history = page.getByRole('region', {name: 'Import history'});
    await history.getByText('Waiting to start').waitFor();
    assert.equal(await control({op: 'import-process-format'}), null);
    await history.getByRole('button', {name: 'Refresh status'}).press('Enter');
    await history.getByText('Pages imported: 2').waitFor();
    const after = await snapshot();
    assert.equal(after.imports[0].status, 'partial');
    const drafts = after.pages.filter(row => Number(row.website_id) === 23);
    assert.deepEqual(drafts.map(row => row.slug).sort(), ['/', '/classes']);
    assert.ok(drafts.every(row => !row.published_revision_id && Number(row.is_published) === 0));
    assert.deepEqual(after.pages.filter(row => Number(row.website_id) !== 23), before.pages);
    const home = drafts.find(row => row.slug === '/');
    const revision = after.revisions.find(row => row.id === home.current_revision_id);
    assert.match(JSON.stringify(JSON.parse(revision.content_json)), /\/classes/);
    assert.match(await history.innerText(), /text-first sections/);
    await fits(page);
    await history.getByRole('link', {name: /Studio classes.*Edit imported draft/}).press('Enter');
    assert.equal(await page.locator('#builder-editor-form [name="title"]').inputValue(), 'Studio classes');
    assert.equal(await page.locator('#builder-editor-form [name="slug"]').inputValue(), '/classes');
});

for (const scripts of [true, false]) {
    test('Review every draft before import from filtered pages, scripts ' + scripts, {timeout: 40000}, async t => {
        const {page, context, control, origin} = await environment(t, {
            javaScriptEnabled: scripts, viewport: {width: 320, height: 800}, colorScheme: scripts ? 'light' : 'dark',
        });
        await control({op: 'import-prepare-format'});
        const snapshot = () => control({op: 'import-format-state'});
        const before = await snapshot();
        assert.equal(before.pages.length, 2);
        const filtered = origin + builder + '?page_search=absent&page_changes=1';
        assert.equal((await page.goto(filtered)).status(), 200);
        const rows = '.builder-page-row:visible';
        assert.equal(await page.locator(rows).count(), 0);
        await page.locator('#builder-tools').press('Enter');
        const file = page.getByLabel('Upload site export');
        await file.setInputFiles({name: 'studio.html', mimeType: 'text/html', buffer: Buffer.from('<h1>Studio</h1>')});
        const website = page.getByLabel('Website name', {exact: true});
        await website.fill('Unsaved studio');
        const approval = page.getByRole('checkbox', {name: 'Replace my saved drafts with this import'});
        const version = await approval.inputValue();
        assert.match(version, /^[0-9a-f]{64}$/);
        const description = await approval.evaluate(el => el.getAttribute('aria-describedby')
            .split(/\s+/).map(id => document.getElementById(id).textContent).join(' '));
        assert.match(description, /^2 drafts will be replaced .*revision history/);
        await page.evaluate(() => { document.documentElement.style.fontSize = '200%'; });
        await fits(page);

        const review = page.getByRole('link', {name: scripts ? 'Review pages' : 'Review pages in a new tab', exact: true});
        const destination = scripts ? page : context.waitForEvent('page');
        await review.press('Enter');
        const all = await destination;
        await all.waitForURL(origin + builder + '#builder-pages');
        assert.equal(await all.locator(rows).count(), before.pages.length);
        assert.equal(await all.getByLabel('Find by title or slug', {exact: true}).inputValue(), '');
        assert.equal(await all.locator('#builder-changes-only').isChecked(), false);
        if (scripts) {
            assert.ok(await all.locator('#builder-pages').evaluate(el => el === document.activeElement));
        } else {
            assert.equal(page.url(), filtered);
            assert.equal(await all.evaluate(() => window.opener), null);
        }
        assert.equal(await website.inputValue(), 'Unsaved studio');
        assert.equal(await file.evaluate(el => el.files[0].name), 'studio.html');
        assert.equal(await approval.inputValue(), version);
        assert.equal(await approval.isChecked(), false);
        assert.deepEqual(await snapshot(), before);
    });
}
