import assert from 'node:assert/strict';
import {test} from 'node:test';
import {mkdirSync} from 'node:fs';
import {resolve} from 'node:path';

export function registerWebmailFolderCases({browser, visit, unlock, fixture, route, origin, address}) {
    test('Webmail folders resolve only current selectable mailboxes before EXAMINE', async t => {
        const call = fixture(t);
        const request = (extra, control) => call({method:'POST', path:route, control,
            headers:{HTTP_ORIGIN:origin, HTTP_X_SITECRITTER_WEBMAIL:'read'},
            form:{_csrf:'site-connection-fixture-token', address, password:'fictional-inbox', view:'folders', ...extra},
        });
        for (const invalid of [{before:'1'}, {uid:'12'}, {search:'private'}, {validity:'1903'}, {folder:'Archive'},
            {view:'inbox', folder:'Studio Archive'}, {view:'inbox', folder:['Archive']}, {view:'inbox', folder:'x'.repeat(64)}]) {
            assert.equal((await request(invalid)).status, 400);
        }
        const directory = await request({});
        assert.equal(directory.status, 200);
        assert.match(directory.headers['Cache-Control'], /no-store/);
        const {folders, partial} = JSON.parse(directory.body);
        assert.deepEqual(folders.map(row => row.label), ['Studio Archive', '日本語', 'Wood & Stone', 'x <img>']);
        assert.equal(partial, true);
        assert.doesNotMatch(directory.body, /Hidden child|Bad|Private container|Gone|fictional-|<img>/);
        const folder = folders[0].key;
        assert.match(folder, /^[0-9a-f]{64}$/);
        const list = {view:'inbox', folder};
        assert.equal((await request({...list, folder:'0'.repeat(64)})).status, 409);
        assert.equal((await request({...list, uid:'28', validity:'1902'})).status, 409);
        assert.equal((await request({...list, uid:'28'})).status, 400);
        const read = await request({...list, uid:'28', validity:'1903'});
        assert.equal(read.status, 200);
        assert.match(read.body, /Filed at the studio/);
        assert.doesNotMatch(read.body, /Courtyard photos/);
        assert.equal((await request(list, 'hold')).status, 404);
        assert.equal((await request({})).status, 404);
    });

    test('Webmail folders keep Inbox reachable through a directory outage', async t => {
        const {page} = await visit(t, browser(), 390);
        await unlock(page);
        const open = page.getByRole('button', {name:'Browse folders'});
        const picker = page.getByRole('dialog', {name:'Mail folders'});
        await open.press('Enter');
        await picker.getByRole('button', {name:'Studio Archive'}).press('Enter');
        await page.locator('#view-label').filter({hasText:'Studio Archive'}).waitFor();
        await page.route(origin + route, intercept => {
            const data = new URLSearchParams(intercept.request().postData() || '');
            return data.get('view') === 'folders'
                ? intercept.fulfill({status:503, json:{state:'offline'}})
                : intercept.fallback();
        });
        await open.press('Enter');
        await picker.getByText(/temporarily unavailable/).waitFor();
        assert.equal(await picker.getByRole('button', {name:'Studio Archive'}).count(), 0);
        await picker.getByRole('button', {name:'Inbox', exact:true}).press('Enter');
        await page.locator('#letters button').first().filter({hasText:'Courtyard photos'}).waitFor();
        assert.equal(await page.locator('#view-label').innerText(), 'Inbox');
    });

    for (const width of [320, 390, 768, 1440]) {
        test('Webmail folders switch using the keyboard and clear on lock at ' + width, {timeout:30000}, async t => {
            const {page, requests} = await visit(t, browser(), width, width === 390 || width === 1440 ? 'dark' : 'light');
            await unlock(page);
            const open = page.getByRole('button', {name:'Browse folders'});
            const picker = page.getByRole('dialog', {name:'Mail folders'});
            const archive = picker.getByRole('button', {name:'Studio Archive'});
            const title = page.locator('#view-label');
            const first = page.locator('#letters button').first();
            await open.press('Enter');
            await archive.waitFor();
            assert.equal(await picker.locator('img').count(), 0);
            assert.equal(await picker.locator('[aria-current]').textContent(), 'Inbox');
            for (const scale of [100, 200]) {
                await page.evaluate(size => {document.documentElement.style.fontSize = size + '%';}, scale);
                assert.ok(await picker.evaluate(el => el.scrollWidth <= el.clientWidth + 1
                    && document.documentElement.scrollWidth <= innerWidth + 1
                    && [...el.querySelectorAll('button')].every(b => b.getBoundingClientRect().height >= 44)), String(scale));
                if (process.env.WEBMAIL_FOLDER_SHOTS) {
                    const dir = process.env.WEBMAIL_FOLDER_SHOTS;
                    mkdirSync(dir, {recursive:true});
                    await picker.screenshot({path:resolve(dir, 'folders-' + width + '-' + scale + '.png')});
                }
            }
            await page.keyboard.press('Escape');
            await picker.waitFor({state:'hidden'});
            assert.ok(await open.evaluate(el => el === document.activeElement));
            await open.press('Enter');
            await archive.press('Enter');
            await title.filter({hasText:'Studio Archive'}).waitFor();
            assert.ok(await title.evaluate(el => el === document.activeElement));
            assert.match(await first.textContent(), /Archive proof 28/);
            const toolbar = page.locator('#messages > .tools');
            assert.ok(await toolbar.evaluate(el => el.scrollWidth <= el.clientWidth + 1
                && document.documentElement.scrollWidth <= innerWidth + 1
                && [...el.querySelectorAll('button')].every(button => button.getBoundingClientRect().width >= 44)));
            if (process.env.WEBMAIL_FOLDER_SHOTS) {
                await toolbar.screenshot({path:resolve(process.env.WEBMAIL_FOLDER_SHOTS, 'toolbar-' + width + '-200.png')});
            }
            await page.evaluate(() => {document.documentElement.style.fontSize = '';});
            await page.locator('#older').press('Enter');
            await first.filter({hasText:'Archive proof 3'}).waitFor();
            await page.locator('[data-view=starred]').press('Enter');
            await first.filter({hasText:'Archive proof 27'}).waitFor();
            await page.locator('[data-view=inbox]').press('Enter');
            await first.filter({hasText:'Archive proof 28'}).waitFor();
            const search = page.locator('#query');
            await search.fill('proof 28');
            await search.press('Enter');
            await page.locator('#active-search').waitFor();
            assert.equal(await page.locator('#letters button').count(), 1);
            await first.press('Enter');
            await page.locator('#copy').filter({hasText:'Filed at the studio'}).waitFor();
            await page.locator('#reply').press('Enter');
            await page.locator('#body').fill('Keep this archive reply separate');
            await page.locator('#minimize').press('Enter');
            await page.locator('#close-letter').press('Enter');
            await open.press('Enter');
            await archive.waitFor();
            assert.equal(await archive.getAttribute('aria-current'), 'true');
            await picker.getByRole('button', {name:'Inbox', exact:true}).press('Enter');
            await title.filter({hasText:'Inbox'}).waitFor();
            assert.equal(await search.inputValue(), '');
            assert.ok(await page.locator('#active-search').isHidden());
            // Same UID, validity, address and Message-ID as the archive. Never resume its draft.
            await first.press('Enter');
            await page.locator('#copy').filter({hasText:'photographs'}).waitFor();
            await page.locator('#reply').press('Enter');
            await page.locator('#body').waitFor();
            assert.equal(await page.locator('#body').inputValue(), '');
            await page.locator('#discard').press('Enter');
            await page.getByRole('button', {name:'Confirm discard'}).press('Enter');
            await page.locator('#close-letter').press('Enter');
            await open.press('Enter');
            await archive.press('Enter');
            await title.filter({hasText:'Studio Archive'}).waitFor();
            await page.locator('#lock-mail').press('Enter');
            assert.equal(await page.locator('#folder-rows').textContent(), '');
            assert.doesNotMatch(await page.locator('body').textContent(), /Studio Archive|Archive proof|Keep this archive/);
            assert.ok(requests.every(request => request.status === 200));
        });
    }
}
