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
